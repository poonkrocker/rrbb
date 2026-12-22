<?php
/**
 * _combos_helpers.php — Motor central de Combos promocionales para la Carta de Arrabbiata.
 *
 * Incluye:
 *   - Esquema idempotente (`carta_combos`) y configuración global (`site_settings`).
 *   - Cálculo de precios con descuento, redondeo y ahorro real (siempre server-side).
 *   - CRUD completo de combos (alta, edición, activar/pausar, reordenar, eliminar).
 *   - Resolución en vivo con auto-rotación de Pizza de la Semana y auto-ocultado
 *     cuando un producto o variante deja de estar visible / en horario.
 *   - Validación server-side para checkout de Mercado Pago.
 *   - Minería de ventas (`order_events` últimos N días) + generador automático de
 *     propuestas con DeepSeek IA (reutilizando `_weekly_pizza_helpers.php`) y respaldo
 *     heurístico local.
 */

declare(strict_types=1);

require_once __DIR__ . '/_visibility.php';
require_once __DIR__ . '/_seo_helpers.php';
require_once __DIR__ . '/_weekly_pizza_helpers.php';

if (!function_exists('rrbbCombosDefaultConfig')) {
    function rrbbCombosDefaultConfig(): array {
        return [
            'enabled'                  => true,
            'section_title'            => 'Combos Arrabbiata',
            'section_subtitle'         => 'Combinaciones pensadas para compartir y ahorrar',
            'default_discount_percent' => 10.0,
            'max_discount_percent'     => 35.0,
            'auto_hide_unavailable'    => true,
            'auto_rotate_weekly'       => true,
            'show_cart_suggestions'    => true,
            'price_rounding_step'      => 100,
        ];
    }
}

if (!function_exists('rrbbEnsureCombosSchema')) {
    function rrbbEnsureCombosSchema(PDO $pdo): void {
        try {
            $pdo->query("SELECT 1 FROM carta_combos LIMIT 0");
            return;
        } catch (Throwable $e) {
            // Crear si aún no existe en entornos nuevos o /rdi antes de migrate.php
        }

        $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS carta_combos (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    slug VARCHAR(120) NOT NULL UNIQUE,
                    name VARCHAR(160) NOT NULL,
                    description TEXT NULL,
                    badge_text VARCHAR(60) NULL,
                    discount_percent DECIMAL(5,2) NOT NULL DEFAULT 10.00,
                    items_json TEXT NOT NULL,
                    image_url VARCHAR(500) NULL,
                    is_active INTEGER NOT NULL DEFAULT 0,
                    auto_sync_weekly INTEGER NOT NULL DEFAULT 0,
                    show_in_cart_upsell INTEGER NOT NULL DEFAULT 1,
                    source VARCHAR(24) NOT NULL DEFAULT 'manual',
                    ai_reason VARCHAR(255) NULL,
                    display_order INTEGER NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )
            ");
            return;
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS carta_combos (
                id INT AUTO_INCREMENT PRIMARY KEY,
                slug VARCHAR(120) NOT NULL UNIQUE,
                name VARCHAR(160) NOT NULL,
                description TEXT NULL,
                badge_text VARCHAR(60) NULL,
                discount_percent DECIMAL(5,2) NOT NULL DEFAULT 10.00,
                items_json TEXT NOT NULL,
                image_url VARCHAR(500) NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 0,
                auto_sync_weekly TINYINT(1) NOT NULL DEFAULT 0,
                show_in_cart_upsell TINYINT(1) NOT NULL DEFAULT 1,
                source VARCHAR(24) NOT NULL DEFAULT 'manual',
                ai_reason VARCHAR(255) NULL,
                display_order INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                INDEX idx_active_order (is_active, display_order)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
}

if (!function_exists('rrbbCombosNow')) {
    function rrbbCombosNow(): string {
        $tz = new DateTimeZone('America/Argentina/Cordoba');
        return (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');
    }
}

if (!function_exists('rrbbSanitizeCombosConfig')) {
    function rrbbSanitizeCombosConfig(array $input, ?array $base = null): array {
        $defaults = $base ?? rrbbCombosDefaultConfig();

        $title = trim((string)($input['section_title'] ?? $defaults['section_title']));
        if ($title === '') $title = 'Combos Arrabbiata';
        $title = mb_substr($title, 0, 80, 'UTF-8');

        $subtitle = trim((string)($input['section_subtitle'] ?? $defaults['section_subtitle']));
        $subtitle = mb_substr($subtitle, 0, 180, 'UTF-8');

        $maxPctRaw = isset($input['max_discount_percent']) ? (float)$input['max_discount_percent'] : (float)$defaults['max_discount_percent'];
        $maxPct    = round(max(5.0, min(70.0, $maxPctRaw)), 2);

        $defPctRaw = isset($input['default_discount_percent']) ? (float)$input['default_discount_percent'] : (float)$defaults['default_discount_percent'];
        $defPct    = round(max(0.0, min(70.0, min($defPctRaw, $maxPct))), 2);

        $stepRaw = isset($input['price_rounding_step']) ? (int)$input['price_rounding_step'] : (int)$defaults['price_rounding_step'];
        $step    = in_array($stepRaw, [0, 50, 100, 500], true) ? $stepRaw : 100;

        $boolVal = static function (array $arr, string $key, bool $fallback): bool {
            if (!array_key_exists($key, $arr)) return $fallback;
            $v = $arr[$key];
            if (is_bool($v)) return $v;
            if (is_numeric($v)) return ((int)$v) !== 0;
            $s = strtolower(trim((string)$v));
            return in_array($s, ['1', 'true', 'on', 'yes', 'si', 'sí'], true);
        };

        return [
            'enabled'                  => $boolVal($input, 'enabled', (bool)$defaults['enabled']),
            'section_title'            => $title,
            'section_subtitle'         => $subtitle,
            'default_discount_percent' => $defPct,
            'max_discount_percent'     => $maxPct,
            'auto_hide_unavailable'    => $boolVal($input, 'auto_hide_unavailable', (bool)$defaults['auto_hide_unavailable']),
            'auto_rotate_weekly'       => $boolVal($input, 'auto_rotate_weekly', (bool)$defaults['auto_rotate_weekly']),
            'show_cart_suggestions'    => $boolVal($input, 'show_cart_suggestions', (bool)$defaults['show_cart_suggestions']),
            'price_rounding_step'      => $step,
        ];
    }
}

if (!function_exists('rrbbGetCombosConfig')) {
    function rrbbGetCombosConfig(PDO $pdo): array {
        $defaults = rrbbCombosDefaultConfig();
        try {
            $st = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'carta_combos_config' LIMIT 1");
            $st->execute();
            $raw = $st->fetchColumn();
            if ($raw === false || trim((string)$raw) === '') {
                return $defaults;
            }
            $decoded = json_decode((string)$raw, true);
            if (!is_array($decoded)) {
                return $defaults;
            }
            return rrbbSanitizeCombosConfig($decoded, $defaults);
        } catch (Throwable $e) {
            return $defaults;
        }
    }
}

if (!function_exists('rrbbSaveCombosConfig')) {
    function rrbbSaveCombosConfig(PDO $pdo, array $input): array {
        $clean  = rrbbSanitizeCombosConfig($input);
        $json   = json_encode($clean, JSON_UNESCAPED_UNICODE);
        $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        if ($driver === 'sqlite') {
            $st = $pdo->prepare("
                INSERT INTO site_settings (setting_key, setting_value)
                VALUES ('carta_combos_config', ?)
                ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value
            ");
        } else {
            $st = $pdo->prepare("
                INSERT INTO site_settings (setting_key, setting_value)
                VALUES ('carta_combos_config', ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");
        }
        $st->execute([$json]);
        return $clean;
    }
}

if (!function_exists('rrbbSanitizeComboImageUrl')) {
    function rrbbSanitizeComboImageUrl(string $raw): string {
        $u = trim($raw);
        if ($u === '') return '';
        if (strpos($u, '//') === 0) return '';
        if ($u[0] === '/') {
            if (preg_match('/^\/[a-zA-Z0-9_\-\/\.%]+$/', $u) && strpos($u, '..') === false) {
                return substr($u, 0, 500);
            }
            return '';
        }
        if (preg_match('/^https:\/\/[^\s"\'<>]+$/i', $u)) {
            $host = strtolower((string)(parse_url($u, PHP_URL_HOST) ?? ''));
            if ($host !== '' && !in_array($host, ['localhost', '127.0.0.1'], true)) {
                return substr($u, 0, 500);
            }
        }
        return '';
    }
}

if (!function_exists('rrbbComputeComboPricing')) {
    function rrbbComputeComboPricing(float $originalPrice, float $discountPercent, int $roundingStep = 100, float $maxDiscountPercent = 70.0): array {
        $orig   = max(0.0, round($originalPrice, 2));
        $maxPct = max(0.0, min(70.0, $maxDiscountPercent));
        $pct    = round(max(0.0, min($maxPct, $discountPercent)), 2);

        if ($orig <= 0.0) {
            return [
                'original_price'             => 0.0,
                'combo_price'                => 0.0,
                'savings'                    => 0.0,
                'discount_percent'           => $pct,
                'effective_discount_percent' => 0,
            ];
        }

        $rawDiscounted = round($orig * (1.0 - ($pct / 100.0)), 2);
        $comboPrice    = $rawDiscounted;

        if ($pct > 0.0 && $roundingStep > 0 && $orig > $roundingStep) {
            $rounded = round($rawDiscounted / $roundingStep) * $roundingStep;
            if ($rounded >= $orig) {
                $floored = floor($rawDiscounted / $roundingStep) * $roundingStep;
                $rounded = ($floored > 0.0 && $floored < $orig) ? $floored : $rawDiscounted;
            }
            if ($rounded < 1.0) {
                $rounded = max(1.0, $rawDiscounted);
            }
            $comboPrice = round($rounded, 2);
        } elseif ($comboPrice <= 0.0 && $orig > 0.0) {
            $comboPrice = max(1.0, $rawDiscounted);
        }

        if ($comboPrice > $orig) {
            $comboPrice = $orig;
        }

        $savings = max(0.0, round($orig - $comboPrice, 2));
        $effPct  = ($orig > 0.0 && $savings > 0.0) ? (int)round(($savings / $orig) * 100.0) : 0;

        return [
            'original_price'             => $orig,
            'combo_price'                => $comboPrice,
            'savings'                    => $savings,
            'discount_percent'           => $pct,
            'effective_discount_percent' => $effPct,
        ];
    }
}

if (!function_exists('rrbbNormalizeComboItemsPayload')) {
    /**
     * Normaliza un array (o JSON string) de componentes del combo.
     * Roles soportados:
     *   - fixed: producto fijo (item_id + variant_id opcional)
     *   - weekly_pizza: slot dinámico que sigue a la Pizza de la Semana visible
     *   - any_variant: el cliente elige qty variantes de item_id
     *   - category_choice: el cliente elige qty productos/variantes de category_id (acotable con allowed_item_ids)
     *
     * @param mixed $rawItems
     * @return array<int,array<string,mixed>>
     */
    function rrbbNormalizeComboItemsPayload($rawItems): array {
        if (is_string($rawItems)) {
            $decoded = json_decode($rawItems, true);
            $rawItems = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($rawItems)) {
            return [];
        }

        $merged = [];
        foreach ($rawItems as $row) {
            if (!is_array($row)) continue;

            $roleRaw = strtolower(trim((string)($row['role'] ?? 'fixed')));
            if (!in_array($roleRaw, ['fixed', 'weekly_pizza', 'any_variant', 'category_choice'], true)) {
                $roleRaw = 'fixed';
            }

            $qty = max(1, min(6, (int)($row['qty'] ?? $row['quantity'] ?? $row['cantidad'] ?? 1)));
            $labelRaw = trim(preg_replace('/\s+/u', ' ', (string)($row['label'] ?? '')) ?? '');
            $label = $labelRaw !== '' ? mb_substr($labelRaw, 0, 80, 'UTF-8') : '';

            if ($roleRaw === 'category_choice') {
                $catId = (int)($row['category_id'] ?? $row['cat_id'] ?? 0);
                if ($catId <= 0) continue;

                $allowed = [];
                $rawAllowed = $row['allowed_item_ids'] ?? [];
                if (is_string($rawAllowed)) {
                    $decA = json_decode($rawAllowed, true);
                    $rawAllowed = is_array($decA) ? $decA : explode(',', $rawAllowed);
                }
                if (is_array($rawAllowed)) {
                    foreach ($rawAllowed as $aid) {
                        $n = (int)$aid;
                        if ($n > 0) $allowed[$n] = $n;
                    }
                    ksort($allowed, SORT_NUMERIC);
                    $allowed = array_values($allowed);
                }

                $key = 'cat:' . $catId . ':' . implode(',', $allowed) . ':' . mb_strtolower($label, 'UTF-8');
                if (isset($merged[$key])) {
                    $merged[$key]['qty'] = min(6, $merged[$key]['qty'] + $qty);
                } else {
                    $entry = [
                        'item_id'     => 0,
                        'variant_id'  => null,
                        'category_id' => $catId,
                        'qty'         => $qty,
                        'role'        => 'category_choice',
                    ];
                    if ($label !== '') $entry['label'] = $label;
                    if (!empty($allowed)) $entry['allowed_item_ids'] = $allowed;
                    $merged[$key] = $entry;
                }
                continue;
            }

            $itemId = (int)($row['item_id'] ?? $row['id'] ?? $row['product_id'] ?? 0);
            if ($itemId <= 0) continue;

            if ($roleRaw === 'any_variant') {
                $key = 'anyv:' . $itemId . ':' . mb_strtolower($label, 'UTF-8');
                if (isset($merged[$key])) {
                    $merged[$key]['qty'] = min(6, $merged[$key]['qty'] + $qty);
                } else {
                    $entry = [
                        'item_id'    => $itemId,
                        'variant_id' => null,
                        'qty'        => $qty,
                        'role'       => 'any_variant',
                    ];
                    if ($label !== '') $entry['label'] = $label;
                    $merged[$key] = $entry;
                }
                continue;
            }

            $varRaw    = $row['variant_id'] ?? null;
            $variantId = null;
            if ($varRaw !== null && $varRaw !== '' && $varRaw !== '0' && $varRaw !== 0) {
                $vClean = (int)ltrim((string)$varRaw, 'vV');
                if ($vClean > 0) $variantId = $vClean;
            }

            $key = $itemId . ':' . ($variantId ?? 0) . ':' . $roleRaw;
            if (isset($merged[$key])) {
                $merged[$key]['qty'] = min(6, $merged[$key]['qty'] + $qty);
            } else {
                $merged[$key] = [
                    'item_id'    => $itemId,
                    'variant_id' => $variantId,
                    'qty'        => $qty,
                    'role'       => $roleRaw,
                ];
            }
        }

        return array_values($merged);
    }
}

if (!function_exists('rrbbListCombos')) {
    function rrbbListCombos(PDO $pdo): array {
        rrbbEnsureCombosSchema($pdo);
        $st = $pdo->query("SELECT * FROM carta_combos ORDER BY display_order ASC, id ASC");
        return $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
    }
}

if (!function_exists('rrbbGetComboById')) {
    function rrbbGetComboById(PDO $pdo, int $id): ?array {
        if ($id <= 0) return null;
        rrbbEnsureCombosSchema($pdo);
        $st = $pdo->prepare("SELECT * FROM carta_combos WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('rrbbGenerateUniqueComboSlug')) {
    function rrbbGenerateUniqueComboSlug(PDO $pdo, string $name, int $excludeId = 0): string {
        $base = rrbbSlugify($name, 'combo');
        $slug = substr($base, 0, 100);
        $idx  = 1;
        while ($idx <= 50) {
            $candidate = ($idx === 1) ? $slug : ($slug . '-' . $idx);
            $st = $pdo->prepare("SELECT id FROM carta_combos WHERE slug = ? AND id <> ? LIMIT 1");
            $st->execute([$candidate, $excludeId]);
            if (!$st->fetchColumn()) {
                return $candidate;
            }
            $idx++;
        }
        return substr($slug, 0, 88) . '-' . bin2hex(random_bytes(3));
    }
}

if (!function_exists('rrbbSaveCombo')) {
    /**
     * Crea o actualiza un combo en `carta_combos`.
     * Devuelve ['ok' => true, 'id' => int, 'combo' => array] o ['ok' => false, 'error' => string].
     */
    function rrbbSaveCombo(PDO $pdo, array $data): array {
        rrbbEnsureCombosSchema($pdo);
        $cfg = rrbbGetCombosConfig($pdo);

        $id   = isset($data['id']) ? max(0, (int)$data['id']) : 0;
        $name = trim(preg_replace('/\s+/u', ' ', (string)($data['name'] ?? '')) ?? '');
        $name = mb_substr($name, 0, 160, 'UTF-8');
        if (mb_strlen($name, 'UTF-8') < 2) {
            return ['ok' => false, 'error' => 'El nombre del combo debe tener al menos 2 caracteres.'];
        }

        $items = rrbbNormalizeComboItemsPayload($data['items'] ?? ($data['items_json'] ?? []));
        $totalUnits = 0;
        $hasWeeklyRole = false;
        foreach ($items as $it) {
            $totalUnits += (int)$it['qty'];
            if ($it['role'] === 'weekly_pizza') $hasWeeklyRole = true;
        }
        if ($totalUnits < 2) {
            return ['ok' => false, 'error' => 'El combo debe incluir al menos 2 productos o unidades.'];
        }

        $desc      = trim((string)($data['description'] ?? ''));
        $desc      = $desc !== '' ? mb_substr($desc, 0, 600, 'UTF-8') : null;
        $badgeText = trim((string)($data['badge_text'] ?? ''));
        $badgeText = $badgeText !== '' ? mb_substr($badgeText, 0, 60, 'UTF-8') : null;

        $maxPct = (float)$cfg['max_discount_percent'];
        $pctRaw = array_key_exists('discount_percent', $data) && $data['discount_percent'] !== ''
            ? (float)$data['discount_percent']
            : (float)$cfg['default_discount_percent'];
        $discountPercent = round(max(0.0, min($maxPct, $pctRaw)), 2);

        $imgUrl = rrbbSanitizeComboImageUrl((string)($data['image_url'] ?? ''));
        $imgUrl = $imgUrl !== '' ? $imgUrl : null;

        $toIntBool = static function ($val, int $default = 0): int {
            if ($val === null) return $default;
            if (is_bool($val)) return $val ? 1 : 0;
            if (is_numeric($val)) return ((int)$val) !== 0 ? 1 : 0;
            $s = strtolower(trim((string)$val));
            return in_array($s, ['1', 'true', 'on', 'yes', 'si', 'sí'], true) ? 1 : 0;
        };

        $isActive         = $toIntBool($data['is_active'] ?? 0, 0);
        $autoSyncWeekly   = $toIntBool($data['auto_sync_weekly'] ?? ($hasWeeklyRole ? 1 : 0), $hasWeeklyRole ? 1 : 0);
        $showInCartUpsell = array_key_exists('show_in_cart_upsell', $data)
            ? $toIntBool($data['show_in_cart_upsell'], 1)
            : 1;

        $srcRaw = strtolower(trim((string)($data['source'] ?? 'manual')));
        $source = in_array($srcRaw, ['manual', 'deepseek', 'heuristico'], true) ? $srcRaw : 'manual';

        $aiReason = trim((string)($data['ai_reason'] ?? ''));
        $aiReason = $aiReason !== '' ? mb_substr($aiReason, 0, 255, 'UTF-8') : null;

        $itemsJson = json_encode($items, JSON_UNESCAPED_UNICODE);
        $now       = rrbbCombosNow();

        if ($id > 0) {
            $existing = rrbbGetComboById($pdo, $id);
            if (!$existing) {
                return ['ok' => false, 'error' => 'No se encontró el combo a actualizar.'];
            }
            $slug  = rrbbGenerateUniqueComboSlug($pdo, $name, $id);
            $order = array_key_exists('display_order', $data) ? (int)$data['display_order'] : (int)$existing['display_order'];
            $st = $pdo->prepare("
                UPDATE carta_combos
                SET slug = ?, name = ?, description = ?, badge_text = ?, discount_percent = ?,
                    items_json = ?, image_url = ?, is_active = ?, auto_sync_weekly = ?,
                    show_in_cart_upsell = ?, source = ?, ai_reason = ?, display_order = ?, updated_at = ?
                WHERE id = ?
            ");
            $st->execute([
                $slug, $name, $desc, $badgeText, $discountPercent,
                $itemsJson, $imgUrl, $isActive, $autoSyncWeekly,
                $showInCartUpsell, $source, $aiReason, $order, $now, $id,
            ]);
        } else {
            $slug = rrbbGenerateUniqueComboSlug($pdo, $name, 0);
            $maxOrder = (int)$pdo->query("SELECT COALESCE(MAX(display_order), 0) FROM carta_combos")->fetchColumn();
            $order = array_key_exists('display_order', $data) ? (int)$data['display_order'] : ($maxOrder + 1);
            $st = $pdo->prepare("
                INSERT INTO carta_combos
                    (slug, name, description, badge_text, discount_percent, items_json, image_url,
                     is_active, auto_sync_weekly, show_in_cart_upsell, source, ai_reason, display_order, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $st->execute([
                $slug, $name, $desc, $badgeText, $discountPercent, $itemsJson, $imgUrl,
                $isActive, $autoSyncWeekly, $showInCartUpsell, $source, $aiReason, $order, $now, $now,
            ]);
            $id = (int)$pdo->lastInsertId();
        }

        $combo = rrbbGetComboById($pdo, $id);
        return ['ok' => true, 'id' => $id, 'combo' => $combo];
    }
}

if (!function_exists('rrbbToggleComboActive')) {
    function rrbbToggleComboActive(PDO $pdo, int $id, bool $active): bool {
        if ($id <= 0) return false;
        rrbbEnsureCombosSchema($pdo);
        $st = $pdo->prepare("UPDATE carta_combos SET is_active = ?, updated_at = ? WHERE id = ?");
        $st->execute([$active ? 1 : 0, rrbbCombosNow(), $id]);
        return $st->rowCount() > 0;
    }
}

if (!function_exists('rrbbDeleteCombo')) {
    function rrbbDeleteCombo(PDO $pdo, int $id): bool {
        if ($id <= 0) return false;
        rrbbEnsureCombosSchema($pdo);
        $st = $pdo->prepare("DELETE FROM carta_combos WHERE id = ?");
        $st->execute([$id]);
        return $st->rowCount() > 0;
    }
}

if (!function_exists('rrbbReorderCombo')) {
    function rrbbReorderCombo(PDO $pdo, int $id, string $dir): bool {
        if ($id <= 0) return false;
        $combos = rrbbListCombos($pdo);
        $count  = count($combos);
        if ($count < 2) return false;

        $idx = -1;
        foreach ($combos as $i => $c) {
            if ((int)$c['id'] === $id) {
                $idx = $i;
                break;
            }
        }
        if ($idx === -1) return false;

        $swapIdx = ($dir === 'up') ? ($idx - 1) : ($idx + 1);
        if ($swapIdx < 0 || $swapIdx >= $count) return false;

        $tmp = $combos[$idx];
        $combos[$idx] = $combos[$swapIdx];
        $combos[$swapIdx] = $tmp;

        $up = $pdo->prepare("UPDATE carta_combos SET display_order = ?, updated_at = ? WHERE id = ?");
        $now = rrbbCombosNow();
        foreach ($combos as $pos => $c) {
            $up->execute([$pos + 1, $now, (int)$c['id']]);
        }
        return true;
    }
}

if (!function_exists('rrbbClassifyComboCategoryRole')) {
    function rrbbClassifyComboCategoryRole(string $catName): string {
        $c = mb_strtolower(trim($catName), 'UTF-8');
        if (strpos($c, 'pizza') !== false || strpos($c, 'faina') !== false || strpos($c, 'fainá') !== false) {
            return 'pizzas';
        }
        if (strpos($c, 'bebida') !== false || strpos($c, 'cerveza') !== false || strpos($c, 'birra') !== false || strpos($c, 'trago') !== false || strpos($c, 'vino') !== false || strpos($c, 'gaseosa') !== false) {
            return 'bebidas';
        }
        if (strpos($c, 'postre') !== false || strpos($c, 'dulce') !== false || strpos($c, 'helado') !== false) {
            return 'postres';
        }
        if (strpos($c, 'entrada') !== false || strpos($c, 'antipast') !== false || strpos($c, 'empanad') !== false || strpos($c, 'acompa') !== false || strpos($c, 'pan') !== false || strpos($c, 'picada') !== false) {
            return 'entradas';
        }
        return 'otros';
    }
}

if (!function_exists('rrbbDetectCurrentWeeklyPizza')) {
    function rrbbDetectCurrentWeeklyPizza(array $categories, array $itemsByCategory): ?array {
        $fallbackSpecial = null;
        foreach ($categories as $cat) {
            $cid = (int)($cat['id'] ?? 0);
            $catName = (string)($cat['name'] ?? '');
            $cLower = mb_strtolower(trim($catName), 'UTF-8');
            if ($cLower === 'carta secreta' || $cLower === 'extras' || strpos($cLower, 'tienda') !== false) {
                continue;
            }
            $isPizzaCat = (strpos($cLower, 'pizza') !== false);
            foreach ($itemsByCategory[$cid] ?? [] as $it) {
                if (!empty($it['is_secret_menu'])) continue;
                if (empty($it['is_visible'])) continue;
                if (empty($it['is_weekly_special'])) continue;
                $wtxt = mb_strtolower(trim((string)($it['weekly_special_text'] ?? '')), 'UTF-8');
                $itWithCat = $it + ['_category_name' => $catName];
                if ($wtxt !== '' && strpos($wtxt, 'semana') !== false) {
                    return $itWithCat;
                }
                if ($fallbackSpecial === null && $isPizzaCat && !preg_match('/\bnuev[oa]s?\b/iu', $wtxt)) {
                    $fallbackSpecial = $itWithCat;
                }
            }
        }
        return $fallbackSpecial;
    }
}

if (!function_exists('rrbbLoadCartaCatalogSnapshot')) {
    /**
     * Carga categorías, ítems visibles y variantes de la Carta desde la BD (para checkout y admin).
     */
    function rrbbLoadCartaCatalogSnapshot(PDO $pdo, string $currentDayEs, string $currentTime, ?string $currentDateYmd = null): array {
        $categories = [];
        $itemsByCat = [];
        $variantsByItem = [];

        $catsStmt = $pdo->query("SELECT * FROM categories ORDER BY display_order ASC, id ASC");
        foreach ($catsStmt ? $catsStmt->fetchAll(PDO::FETCH_ASSOC) : [] as $cat) {
            $cLower = mb_strtolower(trim((string)($cat['name'] ?? '')), 'UTF-8');
            if ($cLower === 'extras' || strpos($cLower, 'tienda') !== false) continue;
            $categories[] = $cat;
        }

        $itemStmt = $pdo->prepare("
            SELECT mi.*
            FROM menu_items mi
            WHERE mi.category_id = ?
              AND mi.is_visible = 1
            ORDER BY mi.display_order ASC, mi.id ASC
        ");
        foreach ($categories as $cat) {
            $cid = (int)$cat['id'];
            $itemStmt->execute([$cid]);
            $rows = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
            $itemsByCat[$cid] = array_values(array_filter(
                $rows,
                static fn(array $it): bool => isItemVisibleNow($it, $currentDayEs, $currentTime, $currentDateYmd)
            ));
        }

        try {
            $vStmt = $pdo->query("SELECT * FROM menu_item_variants ORDER BY item_id ASC, display_order ASC, id ASC");
            foreach ($vStmt ? $vStmt->fetchAll(PDO::FETCH_ASSOC) : [] as $v) {
                $iid = (int)($v['item_id'] ?? 0);
                if ($iid > 0) {
                    $variantsByItem[$iid][] = $v;
                }
            }
        } catch (Throwable $e) {
            $variantsByItem = [];
        }

        return [
            'categories'       => $categories,
            'items_by_cat'     => $itemsByCat,
            'variants_by_item' => $variantsByItem,
        ];
    }
}

if (!function_exists('rrbbResolveSingleCombo')) {
    function rrbbResolveSingleCombo(
        array $row,
        array $cfg,
        array $visibleItemMap,
        array $visibleCatNames,
        array $variantsByItem,
        ?array $weeklyPizza,
        array $allItemsFallbackMap = [],
        ?array $selectedChoices = null
    ): array {
        $comboId         = (int)($row['id'] ?? 0);
        $rawItems        = rrbbNormalizeComboItemsPayload($row['items_json'] ?? '[]');
        $autoSyncWeekly  = !empty($row['auto_sync_weekly']);
        $autoRotateGlob  = !empty($cfg['auto_rotate_weekly']);

        $visibleByCat = [];
        foreach ($visibleItemMap as $viId => $viRow) {
            $vcid = (int)($viRow['category_id'] ?? 0);
            if ($vcid > 0) {
                $visibleByCat[$vcid][$viId] = $viRow;
            }
        }

        $hasSelectedMap = is_array($selectedChoices);
        $choicesBySlot  = [];
        if ($hasSelectedMap) {
            foreach ($selectedChoices as $sc) {
                if (!is_array($sc)) continue;
                $sIdx = isset($sc['slot_index']) ? (int)$sc['slot_index'] : -1;
                if ($sIdx < 0) continue;
                $sItemId = (int)($sc['item_id'] ?? 0);
                $sVarId  = (isset($sc['variant_id']) && $sc['variant_id'] !== null && $sc['variant_id'] !== '' && (int)$sc['variant_id'] > 0)
                    ? (int)$sc['variant_id']
                    : null;
                $sQty = max(0, (int)($sc['qty'] ?? 1));
                if ($sItemId <= 0 || $sQty <= 0) continue;
                $choicesBySlot[$sIdx][] = [
                    'item_id'    => $sItemId,
                    'variant_id' => $sVarId,
                    'qty'        => $sQty,
                ];
            }
        }

        $components       = [];
        $componentIds     = [];
        $summaryParts     = [];
        $thumbImages      = [];
        $unavailable      = [];
        $minOriginalPrice = 0.0;
        $maxOriginalPrice = 0.0;
        $weeklyApplied    = false;
        $hasChoices       = false;

        foreach ($rawItems as $slotIndex => $slot) {
            $slotRole    = (string)$slot['role'];
            $slotItemId  = (int)($slot['item_id'] ?? 0);
            $slotCatId   = (int)($slot['category_id'] ?? 0);
            $slotVarId   = $slot['variant_id'] ?? null;
            $slotLabel   = trim((string)($slot['label'] ?? ''));
            $qty         = max(1, (int)$slot['qty']);

            if ($slotRole === 'any_variant' || $slotRole === 'category_choice') {
                $hasChoices = true;
                $pool = [];

                if ($slotRole === 'any_variant') {
                    $resolvedItem = $visibleItemMap[$slotItemId] ?? null;
                    if ($resolvedItem === null) {
                        $fbName = isset($allItemsFallbackMap[$slotItemId])
                            ? (string)$allItemsFallbackMap[$slotItemId]['name']
                            : ('Producto #' . $slotItemId);
                        $unavailable[] = "«{$fbName}» no está visible o está fuera de horario";
                        $components[] = [
                            'slot_index'  => $slotIndex,
                            'item_id'     => $slotItemId,
                            'category_id' => 0,
                            'variant_id'  => null,
                            'qty'         => $qty,
                            'name'        => $slotLabel !== '' ? $slotLabel : $fbName,
                            'label'       => $slotLabel !== '' ? $slotLabel : ($fbName . ' a elección'),
                            'unit_price'  => 0.0,
                            'line_price'  => 0.0,
                            'image_url'   => '',
                            'role'        => $slotRole,
                            'is_choice'   => true,
                            'options'     => [],
                            'used_weekly' => false,
                            'available'   => false,
                        ];
                        continue;
                    }
                    $baseName = (string)($resolvedItem['name'] ?? '');
                    $imgSrc   = rrbbBuildImageSrcset((string)($resolvedItem['image_url'] ?? ''))['src'];
                    if ($imgSrc !== '' && !in_array($imgSrc, $thumbImages, true) && count($thumbImages) < 2) {
                        $thumbImages[] = $imgSrc;
                    }
                    $itemVars = $variantsByItem[$slotItemId] ?? [];
                    foreach ($itemVars as $v) {
                        $vp = round(max(0.0, (float)($v['price'] ?? 0)), 2);
                        if ($vp <= 0.0) continue;
                        $pool[] = [
                            'item_id'    => $slotItemId,
                            'variant_id' => (int)$v['id'],
                            'name'       => $baseName . ' — ' . (string)$v['name'],
                            'price'      => $vp,
                            'image_url'  => $imgSrc,
                        ];
                    }
                    $displayLabel = $slotLabel !== '' ? $slotLabel : ($baseName . ' a elección');
                    $componentIds[] = $slotItemId;
                } else {
                    // category_choice
                    $catName = $visibleCatNames[$slotCatId] ?? '';
                    $allowedIds = is_array($slot['allowed_item_ids'] ?? null) ? array_map('intval', $slot['allowed_item_ids']) : [];
                    $catItems = $visibleByCat[$slotCatId] ?? [];
                    foreach ($catItems as $ciId => $ciRow) {
                        if (!empty($allowedIds) && !in_array((int)$ciId, $allowedIds, true)) {
                            continue;
                        }
                        $cBaseName = (string)($ciRow['name'] ?? '');
                        $cImgSrc   = rrbbBuildImageSrcset((string)($ciRow['image_url'] ?? ''))['src'];
                        $ciVars    = $variantsByItem[(int)$ciId] ?? [];
                        if (!empty($ciVars)) {
                            $addedVar = false;
                            foreach ($ciVars as $v) {
                                $vp = round(max(0.0, (float)($v['price'] ?? 0)), 2);
                                if ($vp <= 0.0) continue;
                                $pool[] = [
                                    'item_id'    => (int)$ciId,
                                    'variant_id' => (int)$v['id'],
                                    'name'       => $cBaseName . ' — ' . (string)$v['name'],
                                    'price'      => $vp,
                                    'image_url'  => $cImgSrc,
                                ];
                                $addedVar = true;
                            }
                            if ($addedVar) {
                                $componentIds[] = (int)$ciId;
                                if ($cImgSrc !== '' && !in_array($cImgSrc, $thumbImages, true) && count($thumbImages) < 2) {
                                    $thumbImages[] = $cImgSrc;
                                }
                            }
                        } else {
                            $cp = round(max(0.0, (float)($ciRow['price'] ?? 0)), 2);
                            if ($cp <= 0.0) continue;
                            $pool[] = [
                                'item_id'    => (int)$ciId,
                                'variant_id' => null,
                                'name'       => $cBaseName,
                                'price'      => $cp,
                                'image_url'  => $cImgSrc,
                            ];
                            $componentIds[] = (int)$ciId;
                            if ($cImgSrc !== '' && !in_array($cImgSrc, $thumbImages, true) && count($thumbImages) < 2) {
                                $thumbImages[] = $cImgSrc;
                            }
                        }
                    }
                    $displayLabel = $slotLabel !== ''
                        ? $slotLabel
                        : (($catName !== '' ? $catName : 'Opción') . ' a elección');
                }

                if (empty($pool)) {
                    $unavailable[] = "«{$displayLabel}» no tiene opciones disponibles en este horario";
                    $components[] = [
                        'slot_index'  => $slotIndex,
                        'item_id'     => $slotItemId,
                        'category_id' => $slotCatId,
                        'variant_id'  => null,
                        'qty'         => $qty,
                        'name'        => $displayLabel,
                        'label'       => $displayLabel,
                        'unit_price'  => 0.0,
                        'line_price'  => 0.0,
                        'image_url'   => '',
                        'role'        => $slotRole,
                        'is_choice'   => true,
                        'options'     => [],
                        'used_weekly' => false,
                        'available'   => false,
                    ];
                    continue;
                }

                $poolPrices = array_column($pool, 'price');
                $minUnit    = round(min($poolPrices), 2);
                $maxUnit    = round(max($poolPrices), 2);
                $poolImg    = (string)($pool[0]['image_url'] ?? '');

                if ($hasSelectedMap) {
                    $poolMap = [];
                    foreach ($pool as $opt) {
                        $ok = $opt['item_id'] . ':' . ($opt['variant_id'] ?? 0);
                        $poolMap[$ok] = $opt;
                    }
                    $pickedRows = $choicesBySlot[$slotIndex] ?? [];
                    $pickedQty  = 0;
                    $pickedSum  = 0.0;
                    $pickedLbls = [];
                    $validSlot  = true;
                    foreach ($pickedRows as $pr) {
                        $pk = $pr['item_id'] . ':' . ($pr['variant_id'] ?? 0);
                        if (!isset($poolMap[$pk])) {
                            $unavailable[] = "Una opción elegida en «{$displayLabel}» no es válida o ya no está disponible";
                            $validSlot = false;
                            break;
                        }
                        $optObj = $poolMap[$pk];
                        $pq     = (int)$pr['qty'];
                        $pickedQty += $pq;
                        $pickedSum += round($optObj['price'] * $pq, 2);
                        $pickedLbls[] = $pq . '× ' . $optObj['name'];
                    }
                    if ($validSlot && $pickedQty !== $qty) {
                        $unavailable[] = "Faltan elecciones en «{$displayLabel}» (elegiste {$pickedQty} de {$qty})";
                        $validSlot = false;
                    }
                    if ($validSlot) {
                        $minOriginalPrice += round($pickedSum, 2);
                        $maxOriginalPrice += round($pickedSum, 2);
                        $summaryParts[]    = implode(' + ', $pickedLbls);
                    }
                    $components[] = [
                        'slot_index'     => $slotIndex,
                        'item_id'        => $slotItemId,
                        'category_id'    => $slotCatId,
                        'variant_id'     => null,
                        'qty'            => $qty,
                        'name'           => $validSlot ? implode(' + ', $pickedLbls) : $displayLabel,
                        'label'          => $displayLabel,
                        'category_name'  => $visibleCatNames[$slotCatId] ?? '',
                        'unit_price'     => $qty > 0 ? round($pickedSum / $qty, 2) : $minUnit,
                        'line_price'     => round($pickedSum, 2),
                        'min_unit_price' => $minUnit,
                        'max_unit_price' => $maxUnit,
                        'image_url'      => $poolImg,
                        'role'           => $slotRole,
                        'is_choice'      => true,
                        'options'        => $pool,
                        'used_weekly'    => false,
                        'available'      => $validSlot,
                    ];
                } else {
                    $minLine = round($minUnit * $qty, 2);
                    $maxLine = round($maxUnit * $qty, 2);
                    $minOriginalPrice += $minLine;
                    $maxOriginalPrice += $maxLine;
                    $summaryParts[]    = $qty . '× ' . $displayLabel;

                    $components[] = [
                        'slot_index'     => $slotIndex,
                        'item_id'        => $slotItemId,
                        'category_id'    => $slotCatId,
                        'variant_id'     => null,
                        'qty'            => $qty,
                        'name'           => $displayLabel,
                        'label'          => $displayLabel,
                        'category_name'  => $visibleCatNames[$slotCatId] ?? '',
                        'unit_price'     => $minUnit,
                        'line_price'     => $minLine,
                        'min_unit_price' => $minUnit,
                        'max_unit_price' => $maxUnit,
                        'image_url'      => $poolImg,
                        'role'           => $slotRole,
                        'is_choice'      => true,
                        'options'        => $pool,
                        'used_weekly'    => false,
                        'available'      => true,
                    ];
                }
                continue;
            }

            $resolvedItem = null;
            $usedWeekly   = false;
            if ($slotRole === 'weekly_pizza' && $autoSyncWeekly && $autoRotateGlob && $weeklyPizza !== null) {
                $resolvedItem = $weeklyPizza;
                $slotItemId   = (int)$weeklyPizza['id'];
                $slotVarId    = null; // Evitar cruzar variante vieja con la nueva Pizza de la Semana
                $usedWeekly   = true;
                $weeklyApplied = true;
            } elseif (isset($visibleItemMap[$slotItemId])) {
                $resolvedItem = $visibleItemMap[$slotItemId];
            }

            if ($resolvedItem === null) {
                $fbName = isset($allItemsFallbackMap[$slotItemId])
                    ? (string)$allItemsFallbackMap[$slotItemId]['name']
                    : ('Producto #' . $slotItemId);
                $unavailable[] = "«{$fbName}» no está visible o está fuera de horario";
                $components[] = [
                    'slot_index'  => $slotIndex,
                    'item_id'     => $slotItemId,
                    'category_id' => 0,
                    'variant_id'  => $slotVarId,
                    'qty'         => $qty,
                    'name'        => $fbName,
                    'unit_price'  => 0.0,
                    'line_price'  => 0.0,
                    'image_url'   => '',
                    'role'        => $slotRole,
                    'is_choice'   => false,
                    'used_weekly' => false,
                    'available'   => false,
                ];
                continue;
            }

            $itemVars   = $variantsByItem[$slotItemId] ?? [];
            $unitPrice  = (float)($resolvedItem['price'] ?? 0);
            $compName   = (string)($resolvedItem['name'] ?? '');
            $chosenVar  = null;

            if ($slotVarId !== null && $slotVarId > 0) {
                foreach ($itemVars as $v) {
                    if ((int)$v['id'] === $slotVarId) {
                        $chosenVar = $v;
                        break;
                    }
                }
                if ($chosenVar === null) {
                    $unavailable[] = "La variante seleccionada de «{$compName}» ya no existe";
                    $components[] = [
                        'slot_index'  => $slotIndex,
                        'item_id'     => $slotItemId,
                        'category_id' => 0,
                        'variant_id'  => $slotVarId,
                        'qty'         => $qty,
                        'name'        => $compName,
                        'unit_price'  => 0.0,
                        'line_price'  => 0.0,
                        'image_url'   => '',
                        'role'        => $slotRole,
                        'is_choice'   => false,
                        'used_weekly' => $usedWeekly,
                        'available'   => false,
                    ];
                    continue;
                }
                $unitPrice = (float)$chosenVar['price'];
                $compName .= ' — ' . (string)$chosenVar['name'];
            } elseif (!empty($itemVars)) {
                $chosenVar = $itemVars[0];
                $slotVarId = (int)$chosenVar['id'];
                $unitPrice = (float)$chosenVar['price'];
                $compName .= ' — ' . (string)$chosenVar['name'];
            }

            $unitPrice = round(max(0.0, $unitPrice), 2);
            if ($unitPrice <= 0.0) {
                $unavailable[] = "«{$compName}» no tiene precio válido";
            }

            $linePrice         = round($unitPrice * $qty, 2);
            $minOriginalPrice += $linePrice;
            $maxOriginalPrice += $linePrice;
            $componentIds[]    = $slotItemId;

            $imgMeta = rrbbBuildImageSrcset((string)($resolvedItem['image_url'] ?? ''));
            $imgSrc  = $imgMeta['src'];
            if ($imgSrc !== '' && !in_array($imgSrc, $thumbImages, true) && count($thumbImages) < 2) {
                $thumbImages[] = $imgSrc;
            }

            $components[] = [
                'slot_index'    => $slotIndex,
                'item_id'       => $slotItemId,
                'category_id'   => (int)($resolvedItem['category_id'] ?? 0),
                'variant_id'    => $slotVarId,
                'qty'           => $qty,
                'name'          => $compName,
                'category_name' => (string)($resolvedItem['_category_name'] ?? ($visibleCatNames[(int)($resolvedItem['category_id'] ?? 0)] ?? '')),
                'unit_price'    => $unitPrice,
                'line_price'    => $linePrice,
                'image_url'     => $imgSrc,
                'role'          => $slotRole,
                'is_choice'     => false,
                'used_weekly'   => $usedWeekly,
                'available'     => ($unitPrice > 0.0),
            ];
            $summaryParts[] = $qty . '× ' . $compName;
        }

        $roundingStep = (int)($cfg['price_rounding_step'] ?? 100);
        $maxDiscPct   = (float)($cfg['max_discount_percent'] ?? 70.0);
        $discPctCfg   = (float)($row['discount_percent'] ?? 0);

        $pricing    = rrbbComputeComboPricing($minOriginalPrice, $discPctCfg, $roundingStep, $maxDiscPct);
        $maxPricing = rrbbComputeComboPricing($maxOriginalPrice, $discPctCfg, $roundingStep, $maxDiscPct);
        $priceVaries = (!$hasSelectedMap && abs($maxOriginalPrice - $minOriginalPrice) > 0.01);

        $available    = empty($unavailable) && count($components) > 0 && $pricing['combo_price'] > 0.0;
        $itemsSummary = implode(' + ', $summaryParts);
        $customImg    = rrbbSanitizeComboImageUrl((string)($row['image_url'] ?? ''));
        $customMeta   = $customImg !== '' ? rrbbBuildImageSrcset($customImg) : ['src' => '', 'srcset' => '', 'sizes' => ''];
        $primaryImg   = $customMeta['src'] !== '' ? $customMeta['src'] : ($thumbImages[0] ?? '');

        return [
            'id'                         => $comboId,
            'slug'                       => (string)($row['slug'] ?? ''),
            'name'                       => (string)($row['name'] ?? ''),
            'description'                => (string)($row['description'] ?? ''),
            'badge_text'                 => (string)($row['badge_text'] ?? ''),
            'is_active'                  => !empty($row['is_active']),
            'auto_sync_weekly'           => $autoSyncWeekly,
            'weekly_applied'             => $weeklyApplied,
            'has_choices'                => $hasChoices,
            'price_varies'               => $priceVaries,
            'show_in_cart_upsell'        => !empty($row['show_in_cart_upsell']),
            'source'                     => (string)($row['source'] ?? 'manual'),
            'ai_reason'                  => (string)($row['ai_reason'] ?? ''),
            'display_order'              => (int)($row['display_order'] ?? 0),
            'raw_items'                  => $rawItems,
            'components'                 => $components,
            'component_item_ids'         => array_values(array_unique($componentIds)),
            'items_summary'              => $itemsSummary,
            'cart_display_name'          => (string)($row['name'] ?? '') . ($itemsSummary !== '' ? " ({$itemsSummary})" : ''),
            'image_url'                  => $customImg,
            'primary_image'              => $primaryImg,
            'primary_image_meta'         => $customMeta,
            'thumb_images'               => $thumbImages,
            'original_price'             => $pricing['original_price'],
            'max_original_price'         => $maxPricing['original_price'],
            'combo_price'                => $pricing['combo_price'],
            'max_combo_price'            => $maxPricing['combo_price'],
            'savings'                    => $pricing['savings'],
            'discount_percent'           => $pricing['discount_percent'],
            'effective_discount_percent' => $pricing['effective_discount_percent'],
            'available'                  => $available,
            'unavailable_reasons'        => $unavailable,
        ];
    }
}

if (!function_exists('rrbbResolveActiveCartaCombos')) {
    function rrbbResolveActiveCartaCombos(
        PDO $pdo,
        array $categories,
        array $itemsByCategory,
        array $variantsByItem,
        string $currentDayEs,
        string $currentTime,
        bool $includeAllForAdmin = false,
        ?string $currentDateYmd = null
    ): array {
        rrbbEnsureCombosSchema($pdo);
        $cfg    = rrbbGetCombosConfig($pdo);
        $combos = rrbbListCombos($pdo);
        if (empty($combos)) {
            return [];
        }

        $visibleCatNames = [];
        $visibleItemMap  = [];
        foreach ($categories as $cat) {
            $cid = (int)($cat['id'] ?? 0);
            $cname = (string)($cat['name'] ?? '');
            $cLower = mb_strtolower(trim($cname), 'UTF-8');
            if ($cLower === 'extras' || $cLower === 'carta secreta' || strpos($cLower, 'tienda') !== false) {
                continue;
            }
            $visibleCatNames[$cid] = $cname;
            foreach ($itemsByCategory[$cid] ?? [] as $it) {
                if (!empty($it['is_secret_menu'])) continue;
                if (empty($it['is_visible'])) continue;
                if (!isItemVisibleNow($it, $currentDayEs, $currentTime, $currentDateYmd)) continue;
                $visibleItemMap[(int)$it['id']] = $it + ['_category_name' => $cname];
            }
        }

        $allItemsFallbackMap = [];
        if ($includeAllForAdmin) {
            try {
                $stAll = $pdo->query("SELECT id, name, is_visible, is_secret_menu FROM menu_items");
                foreach ($stAll ? $stAll->fetchAll(PDO::FETCH_ASSOC) : [] as $r) {
                    $allItemsFallbackMap[(int)$r['id']] = $r;
                }
            } catch (Throwable $e) {
                $allItemsFallbackMap = [];
            }
        }

        $weeklyPizza = rrbbDetectCurrentWeeklyPizza($categories, $itemsByCategory);
        $resolved    = [];

        foreach ($combos as $row) {
            if (!$includeAllForAdmin && empty($row['is_active'])) {
                continue;
            }
            $item = rrbbResolveSingleCombo(
                $row,
                $cfg,
                $visibleItemMap,
                $visibleCatNames,
                $variantsByItem,
                $weeklyPizza,
                $allItemsFallbackMap
            );
            if (!$includeAllForAdmin && !empty($cfg['auto_hide_unavailable']) && !$item['available']) {
                continue;
            }
            if (!$includeAllForAdmin && $item['combo_price'] <= 0.0) {
                continue;
            }
            $resolved[] = $item;
        }

        return $resolved;
    }
}

if (!function_exists('rrbbResolveComboForCheckout')) {
    /**
     * Valida y recalcula un combo por ID contra la BD para el checkout de Mercado Pago.
     *
     * @return array{ok:bool,combo?:array,error?:string}
     */
    function rrbbResolveComboForCheckout(
        PDO $pdo,
        int $comboId,
        string $currentDayEs,
        string $currentTime,
        ?array $selectedChoices = null,
        ?string $currentDateYmd = null
    ): array {
        if ($comboId <= 0) {
            return ['ok' => false, 'error' => 'Combo inválido.'];
        }
        $cfg = rrbbGetCombosConfig($pdo);
        if (empty($cfg['enabled'])) {
            return ['ok' => false, 'error' => 'Los combos no están habilitados en este momento.'];
        }
        $row = rrbbGetComboById($pdo, $comboId);
        if (!$row || empty($row['is_active'])) {
            return ['ok' => false, 'error' => 'Uno de los combos de tu carrito ya no está activo.'];
        }

        $snap = rrbbLoadCartaCatalogSnapshot($pdo, $currentDayEs, $currentTime, $currentDateYmd);
        $visibleCatNames = [];
        $visibleItemMap  = [];
        foreach ($snap['categories'] as $cat) {
            $cid   = (int)$cat['id'];
            $cname = (string)$cat['name'];
            if (mb_strtolower(trim($cname), 'UTF-8') === 'carta secreta') continue;
            $visibleCatNames[$cid] = $cname;
            foreach ($snap['items_by_cat'][$cid] ?? [] as $it) {
                if (!empty($it['is_secret_menu'])) continue;
                $visibleItemMap[(int)$it['id']] = $it + ['_category_name' => $cname];
            }
        }
        $weeklyPizza = rrbbDetectCurrentWeeklyPizza($snap['categories'], $snap['items_by_cat']);
        $rawItems    = rrbbNormalizeComboItemsPayload($row['items_json'] ?? '[]');
        $needsChoice = false;
        foreach ($rawItems as $sl) {
            if (($sl['role'] ?? '') === 'any_variant' || ($sl['role'] ?? '') === 'category_choice') {
                $needsChoice = true;
                break;
            }
        }
        $choicesArg = $needsChoice ? (is_array($selectedChoices) ? $selectedChoices : []) : null;
        $resolved   = rrbbResolveSingleCombo($row, $cfg, $visibleItemMap, $visibleCatNames, $snap['variants_by_item'], $weeklyPizza, [], $choicesArg);

        if (!$resolved['available'] || $resolved['combo_price'] <= 0.0) {
            $msg = !empty($resolved['unavailable_reasons'][0])
                ? (string)$resolved['unavailable_reasons'][0]
                : ('El combo «' . $resolved['name'] . '» tiene productos no disponibles en este horario.');
            return ['ok' => false, 'error' => $msg];
        }

        return ['ok' => true, 'combo' => $resolved];
    }
}

if (!function_exists('rrbbComboNormOrderItemName')) {
    function rrbbComboNormOrderItemName(string $name): string {
        $s = trim($name);
        // Quitar extras entre paréntesis, variante " — ...", y prefijos emoji
        $s = preg_replace('/\([^)]*\)/u', ' ', $s) ?? $s;
        $s = preg_replace('/\s+[—\-]\s+.*$/u', '', $s) ?? $s;
        return rrbbFilterNormStr($s);
    }
}

if (!function_exists('rrbbCollectComboSalesInsights')) {
    function rrbbCollectComboSalesInsights(PDO $pdo, int $days = 90): array {
        $empty = [
            'days'                => $days,
            'order_count'         => 0,
            'avg_ticket'          => 0.0,
            'top_items'           => [],
            'top_pairs'           => [],
            'item_counts_by_norm' => [],
        ];

        try {
            $tz     = new DateTimeZone('America/Argentina/Cordoba');
            $cutoff = (new DateTimeImmutable('now', $tz))->modify("-{$days} days")->format('Y-m-d H:i:s');
            $st     = $pdo->prepare("
                SELECT total, items_json
                FROM order_events
                WHERE source = 'carta'
                  AND created_at >= ?
                  AND items_json IS NOT NULL
                  AND items_json <> ''
                ORDER BY id DESC
                LIMIT 500
            ");
            $st->execute([$cutoff]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return $empty;
        }

        if (empty($rows)) {
            return $empty;
        }

        $orderCount  = 0;
        $sumTicket   = 0.0;
        $itemCounts  = [];
        $itemLabels  = [];
        $pairCounts  = [];
        $pairLabels  = [];

        foreach ($rows as $row) {
            $items = json_decode((string)($row['items_json'] ?? ''), true);
            if (!is_array($items) || empty($items)) continue;
            $orderCount++;
            $sumTicket += max(0.0, (float)($row['total'] ?? 0));

            $normsInOrder = [];
            foreach ($items as $it) {
                if (!is_array($it)) continue;
                $rawName = trim((string)($it['name'] ?? ''));
                if ($rawName === '') continue;
                $low = mb_strtolower($rawName, 'UTF-8');
                if (strpos($low, 'envío') !== false || strpos($low, 'envio') !== false || strpos($low, 'recargo') !== false) {
                    continue;
                }
                $qty  = max(1, (int)($it['qty'] ?? $it['quantity'] ?? 1));
                $norm = rrbbComboNormOrderItemName($rawName);
                if ($norm === '') continue;
                $itemCounts[$norm] = ($itemCounts[$norm] ?? 0) + $qty;
                if (!isset($itemLabels[$norm])) {
                    $cleanLbl = trim(preg_replace('/\([^)]*\)/u', '', preg_replace('/\s+[—\-]\s+.*$/u', '', $rawName) ?? $rawName) ?? $rawName);
                    $itemLabels[$norm] = $cleanLbl !== '' ? $cleanLbl : $rawName;
                }
                $normsInOrder[$norm] = true;
            }

            $uniqueNorms = array_keys($normsInOrder);
            sort($uniqueNorms, SORT_STRING);
            $n = count($uniqueNorms);
            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $pk = $uniqueNorms[$i] . '||' . $uniqueNorms[$j];
                    $pairCounts[$pk] = ($pairCounts[$pk] ?? 0) + 1;
                    if (!isset($pairLabels[$pk])) {
                        $pairLabels[$pk] = [$itemLabels[$uniqueNorms[$i]], $itemLabels[$uniqueNorms[$j]]];
                    }
                }
            }
        }

        arsort($itemCounts);
        arsort($pairCounts);

        $topItems = [];
        foreach (array_slice($itemCounts, 0, 10, true) as $norm => $cnt) {
            $topItems[] = [
                'norm'  => $norm,
                'name'  => $itemLabels[$norm] ?? $norm,
                'count' => (int)$cnt,
            ];
        }

        $topPairs = [];
        foreach (array_slice($pairCounts, 0, 10, true) as $pk => $cnt) {
            if ($cnt < 2 && $orderCount > 5) continue;
            $lbls = $pairLabels[$pk] ?? ['', ''];
            $topPairs[] = [
                'items' => $lbls,
                'count' => (int)$cnt,
            ];
        }

        return [
            'days'                => $days,
            'order_count'         => $orderCount,
            'avg_ticket'          => $orderCount > 0 ? round($sumTicket / $orderCount, 2) : 0.0,
            'top_items'           => $topItems,
            'top_pairs'           => $topPairs,
            'item_counts_by_norm' => $itemCounts,
        ];
    }
}

if (!function_exists('rrbbBuildComboGenerationContext')) {
    function rrbbBuildComboGenerationContext(PDO $pdo): array {
        $tz = new DateTimeZone('America/Argentina/Cordoba');
        $now = new DateTimeImmutable('now', $tz);
        $dayMap = [
            'Monday' => 'Lunes', 'Tuesday' => 'Martes', 'Wednesday' => 'Miércoles',
            'Thursday' => 'Jueves', 'Friday' => 'Viernes', 'Saturday' => 'Sábado', 'Sunday' => 'Domingo',
        ];
        $dayEs = $dayMap[$now->format('l')] ?? 'Lunes';
        $time  = $now->format('H:i:s');

        $cfg      = rrbbGetCombosConfig($pdo);
        $snap     = rrbbLoadCartaCatalogSnapshot($pdo, $dayEs, $time);
        $sales    = rrbbCollectComboSalesInsights($pdo, 90);
        $existing = rrbbListCombos($pdo);
        $weekly   = rrbbDetectCurrentWeeklyPizza($snap['categories'], $snap['items_by_cat']);
        $weeklyId = $weekly ? (int)$weekly['id'] : 0;

        $catalog     = [];
        $catalogById = [];
        $categoriesMeta = [];
        $byRole      = ['pizzas' => [], 'entradas' => [], 'bebidas' => [], 'postres' => [], 'otros' => []];

        foreach ($snap['categories'] as $cat) {
            $cid   = (int)$cat['id'];
            $cname = (string)$cat['name'];
            if (mb_strtolower(trim($cname), 'UTF-8') === 'carta secreta') continue;
            $role  = rrbbClassifyComboCategoryRole($cname);
            $catCount = 0;

            foreach ($snap['items_by_cat'][$cid] ?? [] as $it) {
                if (!empty($it['is_secret_menu'])) continue;
                $iid   = (int)$it['id'];
                $vars  = $snap['variants_by_item'][$iid] ?? [];
                $price = !empty($vars) ? (float)$vars[0]['price'] : (float)($it['price'] ?? 0);
                if ($price <= 0.0) continue;

                $varId   = !empty($vars) ? (int)$vars[0]['id'] : null;
                $varName = !empty($vars) ? (string)$vars[0]['name'] : '';
                $norm    = rrbbFilterNormStr((string)$it['name']);
                $soldQty = (int)($sales['item_counts_by_norm'][$norm] ?? 0);

                $entry = [
                    'id'              => $iid,
                    'variant_id'      => $varId,
                    'variant_name'    => $varName,
                    'variant_count'   => count($vars),
                    'name'            => (string)$it['name'],
                    'description'     => mb_substr(trim((string)($it['description'] ?? '')), 0, 140, 'UTF-8'),
                    'category_id'     => $cid,
                    'category_name'   => $cname,
                    'cat_role'        => $role,
                    'price'           => round($price, 2),
                    'image_url'       => rrbbBuildImageSrcset((string)($it['image_url'] ?? ''))['src'],
                    'is_weekly_pizza' => ($iid === $weeklyId && $weeklyId > 0),
                    'is_featured'     => !empty($it['is_weekly_special']),
                    'has_vegan'       => !empty($it['has_vegan_option']),
                    'sold_count'      => $soldQty,
                ];
                $catalog[] = $entry;
                $catalogById[$iid] = $entry;
                $byRole[$role][] = $entry;
                $catCount++;
            }

            if ($catCount > 0) {
                $categoriesMeta[] = [
                    'id'    => $cid,
                    'name'  => $cname,
                    'role'  => $role,
                    'count' => $catCount,
                ];
            }
        }

        $variantsByItem = $snap['variants_by_item'];

        return [
            'config'          => $cfg,
            'categories'      => $categoriesMeta,
            'catalog'         => $catalog,
            'catalog_by_id'   => $catalogById,
            'by_role'         => $byRole,
            'variants_by_item'=> $variantsByItem,
            'weekly_pizza_id' => $weeklyId,
            'weekly_pizza'    => ($weeklyId > 0 && isset($catalogById[$weeklyId])) ? $catalogById[$weeklyId] : null,
            'sales_insights'  => $sales,
            'existing_combos' => array_map(static fn(array $c): array => [
                'id'   => (int)$c['id'],
                'name' => (string)$c['name'],
                'items_json' => (string)$c['items_json'],
            ], $existing),
        ];
    }
}

if (!function_exists('rrbbBuildComboProposalSignature')) {
    function rrbbBuildComboProposalSignature(array $items): string {
        $parts = [];
        foreach ($items as $it) {
            $role = (string)($it['role'] ?? 'fixed');
            if ($role === 'category_choice') {
                $parts[] = 'cat' . ((int)($it['category_id'] ?? 0)) . 'x' . ((int)$it['qty']);
            } else {
                $parts[] = ((int)($it['item_id'] ?? 0)) . 'x' . ((int)$it['qty']) . ':' . $role;
            }
        }
        sort($parts, SORT_STRING);
        return implode('|', $parts);
    }
}

if (!function_exists('rrbbHydrateComboProposal')) {
    function rrbbHydrateComboProposal(array $raw, array $ctx, array $opts, string $source): ?array {
        $catalogById = $ctx['catalog_by_id'] ?? [];
        $cfg         = $ctx['config'] ?? rrbbCombosDefaultConfig();
        $maxPct      = (float)($cfg['max_discount_percent'] ?? 35.0);
        $step        = (int)($cfg['price_rounding_step'] ?? 100);

        $name = trim(preg_replace('/\s+/u', ' ', (string)($raw['name'] ?? $raw['nombre'] ?? '')) ?? '');
        $name = mb_substr($name, 0, 160, 'UTF-8');
        if (mb_strlen($name, 'UTF-8') < 2) return null;

        $rawItemsList = $raw['items'] ?? $raw['productos'] ?? $raw['products'] ?? $raw['componentes'] ?? [];
        if (is_string($rawItemsList)) {
            $decItems     = json_decode($rawItemsList, true);
            $rawItemsList = is_array($decItems) ? $decItems : [];
        }
        $catalogByNormName = [];
        foreach ($catalogById as $cid => $cEntry) {
            $normLbl = rrbbFilterNormStr((string)($cEntry['name'] ?? ''));
            if ($normLbl !== '' && !isset($catalogByNormName[$normLbl])) {
                $catalogByNormName[$normLbl] = (int)$cid;
            }
        }
        $resolvedRawItems = [];
        if (is_array($rawItemsList)) {
            foreach ($rawItemsList as $ri) {
                if (!is_array($ri)) continue;
                $roleCand = strtolower(trim((string)($ri['role'] ?? 'fixed')));
                if ($roleCand !== 'category_choice') {
                    $iidCand = (int)($ri['item_id'] ?? $ri['id'] ?? $ri['product_id'] ?? 0);
                    if ($iidCand <= 0 || !isset($catalogById[$iidCand])) {
                        $nmCand = trim((string)($ri['name'] ?? $ri['nombre'] ?? ''));
                        if ($nmCand !== '') {
                            $normCand = rrbbFilterNormStr($nmCand);
                            if ($normCand !== '' && isset($catalogByNormName[$normCand])) {
                                $ri['item_id'] = $catalogByNormName[$normCand];
                            }
                        }
                    }
                }
                $resolvedRawItems[] = $ri;
            }
        }

        $normItems = rrbbNormalizeComboItemsPayload($resolvedRawItems);
        if (empty($normItems)) return null;

        $catsById = [];
        foreach ($ctx['categories'] ?? [] as $cm) {
            $catsById[(int)$cm['id']] = $cm;
        }

        $totalUnits       = 0;
        $minOriginalPrice = 0.0;
        $maxOriginalPrice = 0.0;
        $components       = [];
        $summaryParts     = [];
        $thumbImages      = [];
        $hasWeeklySlot    = false;
        $hasChoices       = false;
        $validatedItems   = [];

        foreach ($normItems as $slot) {
            $role = (string)($slot['role'] ?? 'fixed');
            $qty  = max(1, min(6, (int)$slot['qty']));

            if ($role === 'category_choice') {
                $catId = (int)($slot['category_id'] ?? 0);
                if (!isset($catsById[$catId])) {
                    return null;
                }
                $allowedIds = is_array($slot['allowed_item_ids'] ?? null) ? array_map('intval', $slot['allowed_item_ids']) : [];
                $poolPrices = [];
                foreach ($ctx['catalog'] ?? [] as $ci) {
                    if ((int)$ci['category_id'] !== $catId) continue;
                    if (!empty($allowedIds) && !in_array((int)$ci['id'], $allowedIds, true)) continue;
                    $ciVars = $ctx['variants_by_item'][(int)$ci['id']] ?? [];
                    if (!empty($ciVars)) {
                        foreach ($ciVars as $v) {
                            $vp = (float)($v['price'] ?? 0);
                            if ($vp > 0) $poolPrices[] = $vp;
                        }
                    } elseif ((float)$ci['price'] > 0) {
                        $poolPrices[] = (float)$ci['price'];
                    }
                    if (!empty($ci['image_url']) && !in_array($ci['image_url'], $thumbImages, true) && count($thumbImages) < 2) {
                        $thumbImages[] = $ci['image_url'];
                    }
                }
                if (empty($poolPrices)) {
                    return null;
                }
                $minUnit = round(min($poolPrices), 2);
                $maxUnit = round(max($poolPrices), 2);
                $label   = trim((string)($slot['label'] ?? ''));
                if ($label === '') {
                    $label = $catsById[$catId]['name'] . ' a elección';
                }

                $hasChoices        = true;
                $totalUnits       += $qty;
                $minOriginalPrice += round($minUnit * $qty, 2);
                $maxOriginalPrice += round($maxUnit * $qty, 2);

                $vi = [
                    'item_id'     => 0,
                    'variant_id'  => null,
                    'category_id' => $catId,
                    'qty'         => $qty,
                    'role'        => 'category_choice',
                    'label'       => $label,
                ];
                if (!empty($allowedIds)) $vi['allowed_item_ids'] = $allowedIds;
                $validatedItems[] = $vi;
                $components[] = [
                    'item_id'     => 0,
                    'category_id' => $catId,
                    'variant_id'  => null,
                    'qty'         => $qty,
                    'name'        => $label,
                    'unit_price'  => $minUnit,
                    'role'        => 'category_choice',
                    'is_choice'   => true,
                    'image_url'   => '',
                ];
                $summaryParts[] = $qty . '× ' . $label;
                continue;
            }

            $iid = (int)$slot['item_id'];
            if (!isset($catalogById[$iid])) {
                return null; // Descartar propuestas que referencien productos inexistentes u ocultos
            }
            $catItem = $catalogById[$iid];

            if ($role === 'any_variant') {
                $vars = $ctx['variants_by_item'][$iid] ?? [];
                $vPrices = [];
                foreach ($vars as $v) {
                    $vp = (float)($v['price'] ?? 0);
                    if ($vp > 0) $vPrices[] = $vp;
                }
                if (count($vPrices) < 2) {
                    // Si ya no tiene múltiples variantes, degrada limpiamente a ítem fijo
                    $role = 'fixed';
                } else {
                    $minUnit = round(min($vPrices), 2);
                    $maxUnit = round(max($vPrices), 2);
                    $label   = trim((string)($slot['label'] ?? ''));
                    if ($label === '') {
                        $label = (string)$catItem['name'] . ' a elección';
                    }
                    $hasChoices        = true;
                    $totalUnits       += $qty;
                    $minOriginalPrice += round($minUnit * $qty, 2);
                    $maxOriginalPrice += round($maxUnit * $qty, 2);

                    if ($catItem['image_url'] !== '' && !in_array($catItem['image_url'], $thumbImages, true) && count($thumbImages) < 2) {
                        $thumbImages[] = $catItem['image_url'];
                    }
                    $validatedItems[] = [
                        'item_id'    => $iid,
                        'variant_id' => null,
                        'qty'        => $qty,
                        'role'       => 'any_variant',
                        'label'      => $label,
                    ];
                    $components[] = [
                        'item_id'    => $iid,
                        'variant_id' => null,
                        'qty'        => $qty,
                        'name'       => $label,
                        'unit_price' => $minUnit,
                        'role'       => 'any_variant',
                        'is_choice'  => true,
                        'image_url'  => $catItem['image_url'],
                    ];
                    $summaryParts[] = $qty . '× ' . $label;
                    continue;
                }
            }

            $varId   = $slot['variant_id'];
            $price   = (float)$catItem['price'];
            $cName   = (string)$catItem['name'];

            if ($varId !== null) {
                $foundVar = null;
                foreach ($ctx['variants_by_item'][$iid] ?? [] as $v) {
                    if ((int)$v['id'] === $varId) {
                        $foundVar = $v;
                        break;
                    }
                }
                if ($foundVar === null) {
                    $varId = $catItem['variant_id'];
                } else {
                    $price = (float)$foundVar['price'];
                    $cName .= ' — ' . (string)$foundVar['name'];
                }
            } else {
                $varId = $catItem['variant_id'];
                if ($catItem['variant_name'] !== '') {
                    $cName .= ' — ' . (string)$catItem['variant_name'];
                }
            }

            $effRole = ($role === 'weekly_pizza' && !empty($catItem['is_weekly_pizza'])) ? 'weekly_pizza' : $role;
            if ($effRole === 'weekly_pizza' && empty($ctx['weekly_pizza_id'])) {
                $effRole = 'fixed';
            }
            if ($effRole === 'weekly_pizza') {
                $hasWeeklySlot = true;
            }

            $totalUnits       += $qty;
            $linePrice         = round($price * $qty, 2);
            $minOriginalPrice += $linePrice;
            $maxOriginalPrice += $linePrice;

            if ($catItem['image_url'] !== '' && !in_array($catItem['image_url'], $thumbImages, true) && count($thumbImages) < 2) {
                $thumbImages[] = $catItem['image_url'];
            }

            $validatedItems[] = [
                'item_id'    => $iid,
                'variant_id' => $varId,
                'qty'        => $qty,
                'role'       => $effRole,
            ];
            $components[] = [
                'item_id'    => $iid,
                'variant_id' => $varId,
                'qty'        => $qty,
                'name'       => $cName,
                'unit_price' => round($price, 2),
                'role'       => $effRole,
                'is_choice'  => false,
                'image_url'  => $catItem['image_url'],
            ];
            $summaryParts[] = $qty . '× ' . $cName;
        }

        if ($totalUnits < 2 || $minOriginalPrice <= 0.0) {
            return null;
        }

        $targetPct = isset($opts['discount_percent']) ? (float)$opts['discount_percent'] : (float)($cfg['default_discount_percent'] ?? 10.0);
        $rawPct    = isset($raw['discount_percent']) && is_numeric($raw['discount_percent'])
            ? (float)$raw['discount_percent']
            : $targetPct;
        $pricing   = rrbbComputeComboPricing($minOriginalPrice, $rawPct, $step, $maxPct);
        $priceVaries = abs($maxOriginalPrice - $minOriginalPrice) > 0.01;

        $desc      = mb_substr(trim((string)($raw['description'] ?? '')), 0, 320, 'UTF-8');
        $badgeText = mb_substr(trim((string)($raw['badge_text'] ?? '')), 0, 60, 'UTF-8');
        $reason    = mb_substr(trim((string)($raw['reason'] ?? $raw['ai_reason'] ?? '')), 0, 255, 'UTF-8');

        return [
            'name'                       => $name,
            'description'                => $desc,
            'badge_text'                 => $badgeText,
            'discount_percent'           => $pricing['discount_percent'],
            'effective_discount_percent' => $pricing['effective_discount_percent'],
            'original_price'             => $pricing['original_price'],
            'combo_price'                => $pricing['combo_price'],
            'savings'                    => $pricing['savings'],
            'has_choices'                => $hasChoices,
            'price_varies'               => $priceVaries,
            'items'                      => $validatedItems,
            'components'                 => $components,
            'items_summary'              => implode(' + ', $summaryParts),
            'thumb_images'               => $thumbImages,
            'auto_sync_weekly'           => ($hasWeeklySlot || !empty($raw['auto_sync_weekly'])) ? 1 : 0,
            'show_in_cart_upsell'        => 1,
            'source'                     => $source,
            'ai_reason'                  => $reason,
        ];
    }
}

if (!function_exists('rrbbGenerateHeuristicComboProposals')) {
    function rrbbGenerateHeuristicComboProposals(array $ctx, array $opts = []): array {
        $count = max(1, min(6, (int)($opts['count'] ?? 4)));
        $pct   = (float)($opts['discount_percent'] ?? ($ctx['config']['default_discount_percent'] ?? 10.0));

        $pizzas   = $ctx['by_role']['pizzas'] ?? [];
        $bebidas  = $ctx['by_role']['bebidas'] ?? [];
        $entradas = $ctx['by_role']['entradas'] ?? [];
        $postres  = $ctx['by_role']['postres'] ?? [];
        $otros    = $ctx['by_role']['otros'] ?? [];
        $weekly   = $ctx['weekly_pizza'] ?? null;

        // Ordenar pizzas por ventas descendentes para detectar top y baja rotación
        $pizzasBySales = $pizzas;
        usort($pizzasBySales, static fn(array $a, array $b): int => ($b['sold_count'] <=> $a['sold_count']) ?: ($a['price'] <=> $b['price']));
        $pizzasLowRot  = array_reverse($pizzasBySales);

        $existingSigs = [];
        foreach ($ctx['existing_combos'] ?? [] as $ec) {
            $ni = rrbbNormalizeComboItemsPayload($ec['items_json'] ?? '[]');
            if (!empty($ni)) {
                $existingSigs[rrbbBuildComboProposalSignature($ni)] = true;
            }
        }

        $candidates = [];
        $topPizza   = $pizzasBySales[0] ?? null;
        $altPizza   = $pizzasBySales[1] ?? null;
        $lowPizza   = $pizzasLowRot[0] ?? null;
        $topDrink   = $bebidas[0] ?? null;
        $topStarter = $entradas[0] ?? null;
        $topDessert = $postres[0] ?? null;

        // 1. Combo Pizza de la Semana (auto-sincronizado)
        if ($weekly !== null) {
            if ($topDrink !== null) {
                $candidates[] = [
                    'name'             => 'Combo Semana Arrabbiata',
                    'description'      => 'La Pizza de la Semana acompañada con bebida fría a precio especial. Se actualiza solo cuando cambia la semana.',
                    'badge_text'       => 'Edición Semana',
                    'discount_percent' => $pct,
                    'auto_sync_weekly' => 1,
                    'reason'           => 'Aprovecha la novedad semanal y se actualiza automáticamente al cambiar la Pizza de la Semana.',
                    'items'            => [
                        ['item_id' => $weekly['id'], 'variant_id' => $weekly['variant_id'], 'qty' => 1, 'role' => 'weekly_pizza'],
                        ['item_id' => $topDrink['id'], 'variant_id' => $topDrink['variant_id'], 'qty' => 2, 'role' => 'fixed'],
                    ],
                ];
            } elseif ($topPizza !== null && $topPizza['id'] !== $weekly['id']) {
                $candidates[] = [
                    'name'             => 'Dúo Semana + Clásica',
                    'description'      => 'Probá la Pizza de la Semana junto a un clásico de la casa.',
                    'badge_text'       => 'Edición Semana',
                    'discount_percent' => $pct,
                    'auto_sync_weekly' => 1,
                    'reason'           => 'Combina la novedad semanal con un producto de alta rotación.',
                    'items'            => [
                        ['item_id' => $weekly['id'], 'variant_id' => $weekly['variant_id'], 'qty' => 1, 'role' => 'weekly_pizza'],
                        ['item_id' => $topPizza['id'], 'variant_id' => $topPizza['variant_id'], 'qty' => 1, 'role' => 'fixed'],
                    ],
                ];
            }
        }

        // 2. Combo Pareja / Noche de pizza + bebida (a elección si hay variedades)
        if ($topPizza !== null && $topDrink !== null) {
            $drinkSlot = ['item_id' => $topDrink['id'], 'variant_id' => $topDrink['variant_id'], 'qty' => 2, 'role' => 'fixed'];
            $drinkDesc = '2 bebidas';
            if ((int)($topDrink['variant_count'] ?? 0) >= 2) {
                $drinkSlot = [
                    'item_id' => $topDrink['id'],
                    'qty'     => 2,
                    'role'    => 'any_variant',
                    'label'   => $topDrink['name'] . ' a elección',
                ];
                $drinkDesc = '2 ' . $topDrink['name'] . ' a elección';
            } elseif (count($bebidas) >= 2) {
                $drinkCatId = (int)($topDrink['category_id'] ?? 0);
                if ($drinkCatId > 0) {
                    $drinkSlot = [
                        'category_id' => $drinkCatId,
                        'qty'         => 2,
                        'role'        => 'category_choice',
                        'label'       => ($topDrink['category_name'] ?? 'Bebida') . ' a elección',
                    ];
                    $drinkDesc = '2 bebidas a elección';
                }
            }
            $candidates[] = [
                'name'             => 'Combo Pareja Clásico',
                'description'      => 'Nuestra pizza más elegida + ' . $drinkDesc . ' para resolver la cena en un toque.',
                'badge_text'       => 'Más elegido',
                'discount_percent' => $pct,
                'reason'           => 'Impulsa el adjunto de bebidas dando libertad de elección sobre la pizza de mayor demanda.',
                'items'            => [
                    ['item_id' => $topPizza['id'], 'variant_id' => $topPizza['variant_id'], 'qty' => 1, 'role' => 'fixed'],
                    $drinkSlot,
                ],
            ];
        }

        // 3. Combo Amigos (2 pizzas + bebida o entrada)
        if ($topPizza !== null && $altPizza !== null) {
            $items3 = [
                ['item_id' => $topPizza['id'], 'variant_id' => $topPizza['variant_id'], 'qty' => 1, 'role' => 'fixed'],
                ['item_id' => $altPizza['id'], 'variant_id' => $altPizza['variant_id'], 'qty' => 1, 'role' => 'fixed'],
            ];
            if ($topDrink !== null) {
                $items3[] = ['item_id' => $topDrink['id'], 'variant_id' => $topDrink['variant_id'], 'qty' => 2, 'role' => 'fixed'];
            }
            $candidates[] = [
                'name'             => 'Combo Amigos',
                'description'      => 'Dos pizzas artesanales' . ($topDrink !== null ? ' y 2 bebidas' : '') . ' para compartir.',
                'badge_text'       => 'Para compartir',
                'discount_percent' => min(70.0, $pct + 2.0),
                'reason'           => 'Aumenta el ticket promedio combinando dos pizzas en un solo pedido.',
                'items'            => $items3,
            ];
        }

        // 4. Combo Impulso Ticket (pizza + postre o entrada)
        if ($topPizza !== null && ($topDessert !== null || $topStarter !== null)) {
            $extra = $topDessert ?? $topStarter;
            $candidates[] = [
                'name'             => $topDessert !== null ? 'Combo Cena Completa' : 'Combo Arrabbiata + Entrada',
                'description'      => $topDessert !== null
                    ? 'Pizza artesanal + postre para cerrar la noche como corresponde.'
                    : 'Arrancá con una entrada y seguí con tu pizza favorita.',
                'badge_text'       => 'Ticket ideal',
                'discount_percent' => $pct,
                'reason'           => 'Empuja categorías de mayor margen y complementa la pizza.',
                'items'            => [
                    ['item_id' => $topPizza['id'], 'variant_id' => $topPizza['variant_id'], 'qty' => 1, 'role' => 'fixed'],
                    ['item_id' => $extra['id'], 'variant_id' => $extra['variant_id'], 'qty' => 1, 'role' => 'fixed'],
                ],
            ];
        }

        // 5. Combo Rotación (pizza con menor venta + top pizza)
        if ($topPizza !== null && $lowPizza !== null && $lowPizza['id'] !== $topPizza['id']) {
            $candidates[] = [
                'name'             => 'Dúo Descubrí Arrabbiata',
                'description'      => 'Tu clásica favorita junto a una joya de la carta para probar algo distinto.',
                'badge_text'       => 'Recomendado',
                'discount_percent' => $pct,
                'reason'           => 'Promueve una variedad con menor rotación apoyándola en la más pedida.',
                'items'            => [
                    ['item_id' => $topPizza['id'], 'variant_id' => $topPizza['variant_id'], 'qty' => 1, 'role' => 'fixed'],
                    ['item_id' => $lowPizza['id'], 'variant_id' => $lowPizza['variant_id'], 'qty' => 1, 'role' => 'fixed'],
                ],
            ];
        }

        // 6. Respaldo genérico si el catálogo es pequeño
        $all = $ctx['catalog'] ?? [];
        if (count($candidates) < $count && count($all) >= 2) {
            $candidates[] = [
                'name'             => 'Combo Especial de la Casa',
                'description'      => 'Dos productos seleccionados de nuestra carta con descuento directo.',
                'badge_text'       => 'Promo',
                'discount_percent' => $pct,
                'reason'           => 'Propuesta generada con los productos visibles disponibles.',
                'items'            => [
                    ['item_id' => $all[0]['id'], 'variant_id' => $all[0]['variant_id'], 'qty' => 1, 'role' => 'fixed'],
                    ['item_id' => $all[1]['id'], 'variant_id' => $all[1]['variant_id'], 'qty' => 1, 'role' => 'fixed'],
                ],
            ];
        } elseif (count($candidates) < $count && count($all) === 1) {
            $candidates[] = [
                'name'             => 'Promo x2 ' . $all[0]['name'],
                'description'      => 'Llevá dos unidades y aprovechá el descuento en combo.',
                'badge_text'       => '2× Promo',
                'discount_percent' => $pct,
                'reason'           => 'Incentiva compras por cantidad.',
                'items'            => [
                    ['item_id' => $all[0]['id'], 'variant_id' => $all[0]['variant_id'], 'qty' => 2, 'role' => 'fixed'],
                ],
            ];
        }

        $out = [];
        $seen = $existingSigs;
        foreach ($candidates as $cand) {
            if (count($out) >= $count) break;
            $hyd = rrbbHydrateComboProposal($cand, $ctx, $opts, 'heuristico');
            if ($hyd === null) continue;
            $sig = rrbbBuildComboProposalSignature($hyd['items']);
            if (isset($seen[$sig])) continue;
            $seen[$sig] = true;
            $out[] = $hyd;
        }

        // Si todos chocaban con existentes, permitir devolver sin filtrar duplicados para no dejar vacío
        if (empty($out) && !empty($candidates)) {
            foreach ($candidates as $cand) {
                if (count($out) >= $count) break;
                $hyd = rrbbHydrateComboProposal($cand, $ctx, $opts, 'heuristico');
                if ($hyd !== null) $out[] = $hyd;
            }
        }

        return $out;
    }
}

if (!function_exists('rrbbExtractJsonFromLlmText')) {
    /**
     * Extrae y decodifica JSON devuelto por un LLM aunque incluya BOM, fences ```json o texto alrededor.
     */
    function rrbbExtractJsonFromLlmText(string $raw): ?array {
        $s = trim($raw);
        if ($s === '') return null;
        // Quitar posible BOM UTF-8
        $s = preg_replace('/^\xEF\xBB\xBF/', '', $s) ?? $s;
        // Quitar fences markdown ```json ... ```
        $s = preg_replace('/^\s*```(?:json)?\s*|\s*```\s*$/i', '', trim($s)) ?? trim($s);

        $decoded = json_decode($s, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        // Buscar bloque {...} más externo
        $firstObj = strpos($s, '{');
        $lastObj  = strrpos($s, '}');
        if ($firstObj !== false && $lastObj !== false && $lastObj > $firstObj) {
            $slice   = substr($s, $firstObj, $lastObj - $firstObj + 1);
            $decoded = json_decode($slice, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        // Buscar bloque [...] más externo
        $firstArr = strpos($s, '[');
        $lastArr  = strrpos($s, ']');
        if ($firstArr !== false && $lastArr !== false && $lastArr > $firstArr) {
            $slice   = substr($s, $firstArr, $lastArr - $firstArr + 1);
            $decoded = json_decode($slice, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }
}

if (!function_exists('rrbbParseAndValidateAiCombos')) {
    function rrbbParseAndValidateAiCombos(string $rawContent, array $ctx, array $opts = []): array {
        $decoded = rrbbExtractJsonFromLlmText($rawContent);
        if (!is_array($decoded)) {
            return [];
        }

        $list = $decoded['combos']
            ?? $decoded['propuestas']
            ?? $decoded['proposals']
            ?? $decoded['data']
            ?? (isset($decoded[0]) ? $decoded : []);
        if (!is_array($list)) {
            return [];
        }

        $limit = max(1, min(6, (int)($opts['count'] ?? 4)));
        $out   = [];
        $seen  = [];

        foreach ($list as $entry) {
            if (!is_array($entry)) continue;
            if (count($out) >= $limit) break;
            $hyd = rrbbHydrateComboProposal($entry, $ctx, $opts, 'deepseek');
            if ($hyd === null) continue;
            $sig = rrbbBuildComboProposalSignature($hyd['items']);
            if (isset($seen[$sig])) continue;
            $seen[$sig] = true;
            $out[] = $hyd;
        }

        return $out;
    }
}

if (!function_exists('rrbbBuildCompactComboPromptCatalog')) {
    function rrbbBuildCompactComboPromptCatalog(array $ctx, int $limit = 60): array {
        $picked = [];
        $seen   = [];
        $addItem = static function (array $it) use (&$picked, &$seen, $limit): void {
            $iid = (int)($it['id'] ?? 0);
            if ($iid <= 0 || isset($seen[$iid]) || count($picked) >= $limit) return;
            $seen[$iid] = true;
            $row = [
                'id'  => $iid,
                'n'   => (string)$it['name'],
                'cat' => (string)$it['category_name'],
                'r'   => (string)$it['cat_role'],
                'p'   => $it['price'],
            ];
            if (!empty($it['variant_id']))      $row['v']  = (int)$it['variant_id'];
            if ((int)($it['variant_count'] ?? 0) >= 2) $row['mv'] = 1;
            if (!empty($it['is_weekly_pizza'])) $row['wk'] = 1;
            if (!empty($it['sold_count']))      $row['s']  = (int)$it['sold_count'];
            $picked[] = $row;
        };

        // Priorizar Pizza de la Semana, luego categorías complementarias y pizzas ordenadas por ventas
        if (!empty($ctx['weekly_pizza']) && is_array($ctx['weekly_pizza'])) {
            $addItem($ctx['weekly_pizza']);
        }
        $byRole = $ctx['by_role'] ?? [];
        foreach (['bebidas', 'entradas', 'postres'] as $roleKey) {
            foreach (array_slice($byRole[$roleKey] ?? [], 0, 12) as $it) {
                $addItem($it);
            }
        }
        $pizzas = $byRole['pizzas'] ?? [];
        usort($pizzas, static fn(array $a, array $b): int => ($b['sold_count'] <=> $a['sold_count']) ?: ($a['price'] <=> $b['price']));
        foreach ($pizzas as $it) {
            $addItem($it);
        }
        foreach ($ctx['catalog'] ?? [] as $it) {
            $addItem($it);
        }

        return $picked;
    }
}

if (!function_exists('rrbbGenerateCombosWithDeepSeek')) {
    function rrbbGenerateCombosWithDeepSeek(PDO $pdo, ?array $config = null, array $opts = []): array {
        $startedAt = microtime(true);
        $ctx       = rrbbBuildComboGenerationContext($pdo);
        $cfg       = $ctx['config'];
        $dsCfg     = rrbbGetDeepSeekConfig($config);

        $count        = max(1, min(6, (int)($opts['count'] ?? 4)));
        $maxPct       = (float)($cfg['max_discount_percent'] ?? 35.0);
        $targetPct    = isset($opts['discount_percent']) ? (float)$opts['discount_percent'] : (float)($cfg['default_discount_percent'] ?? 10.0);
        $targetPct    = round(max(0.0, min($maxPct, $targetPct)), 2);
        $goal         = strtolower(trim((string)($opts['goal'] ?? 'mixto')));
        $customPrompt = mb_substr(trim((string)($opts['custom_prompt'] ?? '')), 0, 280, 'UTF-8');
        $useAi        = array_key_exists('use_ai', $opts) ? (bool)$opts['use_ai'] : true;

        $effOpts = [
            'count'            => $count,
            'discount_percent' => $targetPct,
            'goal'             => $goal,
        ];

        $meta = [
            'orders_analyzed' => (int)($ctx['sales_insights']['order_count'] ?? 0),
            'avg_ticket'      => (float)($ctx['sales_insights']['avg_ticket'] ?? 0.0),
            'catalog_count'   => count($ctx['catalog'] ?? []),
            'has_weekly'      => !empty($ctx['weekly_pizza_id']),
            'deepseek_ready'  => !empty($dsCfg['is_ready']),
            'model'           => (string)($dsCfg['model'] ?? 'deepseek-flash'),
            'migrated_from'   => (string)($dsCfg['migrated_from'] ?? ''),
            'attempts'        => 0,
            'elapsed_ms'      => 0,
        ];

        if (empty($ctx['catalog'])) {
            $meta['elapsed_ms'] = (int)round((microtime(true) - $startedAt) * 1000);
            return [
                'ok'        => false,
                'source'    => 'heuristico',
                'proposals' => [],
                'meta'      => $meta,
                'error'     => 'No hay productos visibles en la Carta para armar combos.',
            ];
        }

        $warning   = '';
        $lastError = '';
        if ($useAi && !empty($dsCfg['is_ready'])) {
            $compactCatalog = rrbbBuildCompactComboPromptCatalog($ctx, 60);

            $goalLabels = [
                'mixto'         => 'equilibrio entre subir ticket promedio, rotación y combos para compartir',
                'ticket'        => 'aumentar el ticket promedio combinando pizzas con bebidas, entradas o postres',
                'pareja_amigos' => 'combos irresistibles para 2 o más personas / noches de amigos',
                'semanal'       => 'potenciar la Pizza de la Semana (usando role="weekly_pizza" en ese ítem)',
                'rotacion'      => 'impulsar productos con menos ventas acompañándolos de los más vendidos',
            ];
            $goalDesc = $goalLabels[$goal] ?? $goalLabels['mixto'];

            $salesSummary = [
                'orders_90d' => $ctx['sales_insights']['order_count'],
                'avg_ticket' => $ctx['sales_insights']['avg_ticket'],
                'top_items'  => array_slice($ctx['sales_insights']['top_items'], 0, 6),
                'top_pairs'  => array_slice($ctx['sales_insights']['top_pairs'], 0, 6),
            ];
            $existingNames = array_column($ctx['existing_combos'], 'name');

            $compactCats = array_map(static fn(array $c): array => [
                'id'   => (int)$c['id'],
                'name' => (string)$c['name'],
                'role' => (string)$c['role'],
                'cnt'  => (int)$c['count'],
            ], $ctx['categories'] ?? []);

            $prompt = "Proponé exactamente {$count} combos comerciales distintos para la Carta de Pizzería Arrabbiata (Córdoba, Argentina).\n"
                . "Objetivo principal: {$goalDesc}.\n"
                . "Descuento objetivo sugerido: {$targetPct}% (nunca superar {$maxPct}%).\n"
                . ($customPrompt !== '' ? "Indicación extra del dueño: {$customPrompt}\n" : '')
                . (!empty($existingNames) ? "Combos ya existentes (evitar repetir nombres/combinaciones): " . implode(', ', $existingNames) . "\n" : '')
                . "\nReglas ESTRICTAS:\n"
                . "- Respondé ÚNICAMENTE con un objeto JSON válido con la clave \"combos\" (array).\n"
                . "- Usá EXCLUSIVAMENTE item_id o category_id reales del catálogo/categorías provistos. No inventes productos ni precios.\n"
                . "- Cada combo debe sumar al menos 2 unidades totales.\n"
                . "- Si usás un ítem con \"wk\":1, poné role=\"weekly_pizza\" y auto_sync_weekly=1.\n"
                . "- Podés ofrecer productos A ELECCIÓN del cliente de dos formas:\n"
                . "  1) Ítem con \"mv\":1 (varias variedades): {\"item_id\":ID,\"qty\":2,\"role\":\"any_variant\",\"label\":\"Cerveza a elección\"}.\n"
                . "  2) Categoría entera (ej. Bebidas/Cervezas): {\"category_id\":CAT_ID,\"qty\":2,\"role\":\"category_choice\",\"label\":\"Bebida a elección\"}.\n"
                . "- En español rioplatense tentador, breve y claro.\n"
                . "Formato de cada objeto en \"combos\":\n"
                . "{\"name\":\"...\",\"description\":\"...\",\"badge_text\":\"máx 2 palabras\",\"discount_percent\":{$targetPct},\"auto_sync_weekly\":0,\"reason\":\"por qué impulsa ventas\",\"items\":[{\"item_id\":123,\"variant_id\":null,\"qty\":1,\"role\":\"fixed\"}]}\n\n"
                . "Métricas recientes (90d): " . json_encode($salesSummary, JSON_UNESCAPED_UNICODE) . "\n"
                . "Categorías disponibles: " . json_encode($compactCats, JSON_UNESCAPED_UNICODE) . "\n"
                . "Catálogo (id,n=nombre,cat,r=rol,p=precio,v=variant_id,mv=varias_variantes,wk=semanal,s=ventas): " . json_encode($compactCatalog, JSON_UNESCAPED_UNICODE);

            $messages = [
                ['role' => 'system', 'content' => 'Sos un consultor gastronómico experto en ingeniería de menú y combos rentables para pizzerías artesanales argentinas. Respondés únicamente con JSON válido.'],
                ['role' => 'user',   'content' => $prompt],
            ];

            $useJsonFormat = true;
            for ($attempt = 1; $attempt <= 2; $attempt++) {
                $elapsed = microtime(true) - $startedAt;
                if ($attempt === 2 && $elapsed >= 12.0) {
                    break;
                }
                $meta['attempts'] = $attempt;

                $payload = [
                    'model'       => $dsCfg['model'],
                    'thinking'    => ['type' => 'disabled'],
                    'temperature' => 0.35,
                    'max_tokens'  => 1800,
                    'messages'    => $messages,
                ];
                if ($useJsonFormat) {
                    $payload['response_format'] = ['type' => 'json_object'];
                }

                $timeout = ($attempt === 1) ? 16 : 12;
                $res = rrbbDeepSeekChatPost($dsCfg, $payload, $timeout);

                if ($res['ok']) {
                    $aiProposals = rrbbParseAndValidateAiCombos($res['content'], $ctx, $effOpts);
                    if (!empty($aiProposals)) {
                        $meta['elapsed_ms'] = (int)round((microtime(true) - $startedAt) * 1000);
                        return [
                            'ok'        => true,
                            'source'    => 'deepseek',
                            'proposals' => $aiProposals,
                            'meta'      => $meta,
                            'warning'   => '',
                        ];
                    }
                    $lastError = 'invalid_or_unmatched_combos_json';
                    $useJsonFormat = false;
                } else {
                    $lastError = (string)$res['error'];
                    $errCode   = (int)($res['code'] ?? 0);
                    // Si el intento 1 falló por auth (401/403), no reintentar
                    if ($errCode === 401 || $errCode === 403) {
                        break;
                    }
                    if ($errCode === 400 || stripos($lastError, 'empty_response') !== false) {
                        $useJsonFormat = false;
                    }
                }
            }

            error_log('Combos DeepSeek fallback (model=' . $dsCfg['model'] . ', attempts=' . $meta['attempts'] . '): ' . $lastError);
            if ($lastError === 'invalid_or_unmatched_combos_json') {
                $warning = 'DeepSeek no devolvió combos válidos para el catálogo actual (' . $meta['attempts'] . ' intento/s); se usó el generador automático local.';
            } else {
                $warning = 'No se pudo completar la consulta a DeepSeek (' . $lastError . ', ' . $meta['attempts'] . ' intento/s); se usó el generador automático local.';
            }
        } elseif ($useAi && empty($dsCfg['is_ready'])) {
            $warning = 'API key de DeepSeek no configurada en config.php; se generó la propuesta con reglas inteligentes locales.';
        }

        $proposals = rrbbGenerateHeuristicComboProposals($ctx, $effOpts);
        $meta['elapsed_ms'] = (int)round((microtime(true) - $startedAt) * 1000);
        return [
            'ok'        => true,
            'source'    => 'heuristico',
            'proposals' => $proposals,
            'meta'      => $meta,
            'warning'   => $warning,
        ];
    }
}
