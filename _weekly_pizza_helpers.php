<?php
/**
 * _weekly_pizza_helpers.php — Gestión de semanas (Jueves a Domingo) para Pizzas de la semana,
 *                             extracción de ingredientes con DeepSeek (+ caché y respaldo local)
 *                             y exportación CSV compatible con Excel / Google Sheets.
 */

declare(strict_types=1);

if (!function_exists('rrbbGetDeepSeekConfig')) {
    function rrbbGetDeepSeekConfig(?array $config = null): array {
        $cfg = is_array($config) ? $config : [];
        $ds  = (isset($cfg['deepseek']) && is_array($cfg['deepseek'])) ? $cfg['deepseek'] : [];

        $apiKey = trim((string)(
            $ds['api_key']
            ?? $ds['key']
            ?? $cfg['deepseek_api_key']
            ?? $cfg['deepseek_key']
            ?? $cfg['DEEPSEEK_API_KEY']
            ?? getenv('DEEPSEEK_API_KEY')
            ?: ''
        ));

        $model = trim((string)(
            ($ds['model']
            ?? $cfg['deepseek_model']
            ?? '')
            ?: 'deepseek-chat'
        ));

        $apiUrl = trim((string)(
            ($ds['api_url']
            ?? $cfg['deepseek_api_url']
            ?? '')
            ?: 'https://api.deepseek.com/chat/completions'
        ));

        return [
            'api_key'  => $apiKey,
            'model'    => $model,
            'api_url'  => $apiUrl,
            'is_ready' => ($apiKey !== ''),
            'preview'  => $apiKey !== '' ? (substr($apiKey, 0, 7) . '••••••••') : '',
        ];
    }
}

if (!function_exists('rrbbThursdaySundayWeek')) {
    /**
     * Dada una fecha cualquiera, devuelve la ventana Jueves -> Domingo de la Pizza de la semana:
     *   - Jue(4), Vie(5), Sáb(6), Dom(7): Jueves de esa misma semana -> Domingo (+3 días).
     *   - Lun(1), Mar(2), Mié(3): próximo Jueves -> Domingo (cuando se carga anticipada).
     */
    function rrbbThursdaySundayWeek(?DateTimeInterface $dt = null): array {
        $tz = new DateTimeZone('America/Argentina/Cordoba');
        if ($dt === null) {
            $d = new DateTimeImmutable('now', $tz);
        } elseif ($dt instanceof DateTimeImmutable) {
            $d = $dt->setTimezone($tz);
        } else {
            $d = DateTimeImmutable::createFromInterface($dt)->setTimezone($tz);
        }

        $dow = (int)$d->format('N'); // 1=Lun .. 4=Jue .. 7=Dom
        if ($dow >= 4) {
            $thursday = $d->modify('-' . ($dow - 4) . ' days');
        } else {
            $thursday = $d->modify('+' . (4 - $dow) . ' days');
        }
        $sunday = $thursday->modify('+3 days');

        return [
            'thursday' => $thursday->format('Y-m-d'),
            'sunday'   => $sunday->format('Y-m-d'),
            'label'    => 'Jue ' . $thursday->format('d/m/Y') . ' - Dom ' . $sunday->format('d/m/Y'),
        ];
    }

    function rrbbFormatWeekFromThursday(string $thursdayYmd): string {
        $thursdayYmd = trim($thursdayYmd);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $thursdayYmd)) return '';
        try {
            $tz = new DateTimeZone('America/Argentina/Cordoba');
            $d  = new DateTimeImmutable($thursdayYmd . ' 12:00:00', $tz);
            $w  = rrbbThursdaySundayWeek($d);
            return $w['label'];
        } catch (Throwable $e) {
            return '';
        }
    }
}

if (!function_exists('rrbbGetWeeklyPizzaMeta')) {
    /**
     * Mapa en site_settings['weekly_pizza_meta']:
     *   { "<item_id>": { "week_start": "YYYY-MM-DD" (jueves), "is_weekly_pizza": true } }
     */
    function rrbbGetWeeklyPizzaMeta(PDO $pdo): array {
        try {
            $st = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'weekly_pizza_meta' LIMIT 1");
            $st->execute();
            $raw = $st->fetchColumn();
            if ($raw === false) return [];
            $arr = json_decode((string)$raw, true);
            return is_array($arr) ? $arr : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    function rrbbSaveWeeklyPizzaMeta(PDO $pdo, array $meta): void {
        try {
            $st = $pdo->prepare("
                INSERT INTO site_settings (setting_key, setting_value)
                VALUES ('weekly_pizza_meta', ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");
            $st->execute([json_encode($meta, JSON_UNESCAPED_UNICODE)]);
        } catch (Throwable $e) {
            error_log('weekly_pizza_meta save: ' . $e->getMessage());
        }
    }

    function rrbbRecordWeeklyPizzaWeek(PDO $pdo, int $itemId, ?string $customDateYmd = null, bool $overwrite = false): string {
        if ($itemId <= 0) return '';
        $meta = rrbbGetWeeklyPizzaMeta($pdo);
        $key  = (string)$itemId;

        if (!$overwrite && !empty($meta[$key]['week_start'])) {
            $meta[$key]['is_weekly_pizza'] = true;
            rrbbSaveWeeklyPizzaMeta($pdo, $meta);
            return (string)$meta[$key]['week_start'];
        }

        $tz = new DateTimeZone('America/Argentina/Cordoba');
        $dt = null;
        if ($customDateYmd !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($customDateYmd))) {
            try { $dt = new DateTimeImmutable(trim($customDateYmd) . ' 12:00:00', $tz); } catch (Throwable $e) { $dt = null; }
        }
        $w = rrbbThursdaySundayWeek($dt);
        $meta[$key] = [
            'week_start'      => $w['thursday'],
            'is_weekly_pizza' => true,
        ];
        rrbbSaveWeeklyPizzaMeta($pdo, $meta);
        return $w['thursday'];
    }
}

if (!function_exists('rrbbInferWeeklyPizzaWeeksFromOrders')) {
    /**
     * Para pizzas históricas sin semana cargada manualmente, busca en `order_events`
     * las fechas reales de pedidos donde se vendió ese nombre de pizza y calcula la semana Jue-Dom.
     */
    function rrbbInferWeeklyPizzaWeeksFromOrders(PDO $pdo, array $items): array {
        $inferred = [];
        if (empty($items)) return $inferred;

        $targets = [];
        foreach ($items as $it) {
            $id = (int)($it['id'] ?? 0);
            $nm = mb_strtolower(trim((string)($it['name'] ?? '')), 'UTF-8');
            if ($id > 0 && $nm !== '') {
                $targets[$id] = $nm;
            }
        }
        if (empty($targets)) return $inferred;

        try {
            $st = $pdo->query("SELECT created_at, items_json FROM order_events WHERE source = 'carta' ORDER BY created_at DESC LIMIT 3000");
            $datesById = [];
            while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                $created = (string)($row['created_at'] ?? '');
                $jsonStr = (string)($row['items_json'] ?? '');
                if ($created === '' || $jsonStr === '') continue;
                $lowerJson = mb_strtolower($jsonStr, 'UTF-8');
                foreach ($targets as $id => $needle) {
                    if (strpos($lowerJson, $needle) !== false) {
                        $datesById[$id][] = $created;
                    }
                }
            }
            $tz = new DateTimeZone('America/Argentina/Cordoba');
            foreach ($datesById as $id => $dateList) {
                // Tomar la ventana Jue-Dom más frecuente o más reciente donde se vendió
                $weekCounts = [];
                foreach ($dateList as $ds) {
                    try {
                        $w = rrbbThursdaySundayWeek(new DateTimeImmutable($ds, $tz));
                        $wk = $w['thursday'];
                        $weekCounts[$wk] = ($weekCounts[$wk] ?? 0) + 1;
                    } catch (Throwable $e) {}
                }
                if (!empty($weekCounts)) {
                    arsort($weekCounts);
                    $inferred[$id] = (string)array_key_first($weekCounts);
                }
            }
        } catch (Throwable $e) {
            // order_events puede no existir aún en entornos nuevos
        }

        // Respaldo final: fecha del archivo de foto local en /Uploads/
        $docRoot = rtrim(str_replace('\\', '/', (string)($_SERVER['DOCUMENT_ROOT'] ?? __DIR__)), '/');
        $tz = new DateTimeZone('America/Argentina/Cordoba');
        foreach ($items as $it) {
            $id = (int)($it['id'] ?? 0);
            if ($id <= 0 || isset($inferred[$id])) continue;
            $img = trim((string)($it['image_url'] ?? ''));
            if ($img === '') continue;
            $path = parse_url($img, PHP_URL_PATH) ?: $img;
            $candidates = [
                $docRoot . '/' . ltrim($path, '/'),
                __DIR__ . '/' . ltrim($path, '/'),
            ];
            foreach ($candidates as $fp) {
                if (@is_file($fp)) {
                    $mt = @filemtime($fp);
                    if ($mt) {
                        $w = rrbbThursdaySundayWeek((new DateTimeImmutable('@' . $mt))->setTimezone($tz));
                        $inferred[$id] = $w['thursday'];
                    }
                    break;
                }
            }
        }

        return $inferred;
    }
}

if (!function_exists('rrbbExtractIngredientsFallback')) {
    function rrbbExtractIngredientsFallback(string $description): array {
        $text = trim($description);
        if ($text === '') return [];
        $text = preg_replace('/\r?\n+/', ', ', $text);
        // Separar por comas, punto y coma, puntos, "+", " y ", " e ", " con "
        $text = preg_replace('/\b(base de|salsa de base|terminada con|coronada con|acompañada de|acompañada con|sobre|toque de|lluvia de|hilo de)\b/iu', ',', $text);
        $parts = preg_split('/[,;•\|+]|\s+(?:y|e|con)\s+|\.\s+/iu', $text);
        $out = [];
        $seen = [];
        foreach ($parts as $p) {
            $clean = trim((string)$p, " \t\n\r\0\x0B.,;:¡!¿?()\"'");
            $clean = preg_replace('/\s+/', ' ', $clean);
            if ($clean === '' || mb_strlen($clean, 'UTF-8') < 2) continue;
            $k = mb_strtolower($clean, 'UTF-8');
            if (!isset($seen[$k])) {
                $seen[$k] = true;
                $out[] = $k;
            }
        }
        return $out;
    }
}

if (!function_exists('rrbbExtractIngredientsWithDeepSeek')) {
    /**
     * Extrae ingredientes limpios y separados por coma usando DeepSeek (con caché en site_settings).
     * Si no hay API key o falla la red, usa rrbbExtractIngredientsFallback().
     */
    function rrbbExtractIngredientsWithDeepSeek(PDO $pdo, ?array $config, string $name, string $description, array &$cache): array {
        $desc = trim($description);
        if ($desc === '') return [];

        $hash = sha1(mb_strtolower($desc, 'UTF-8'));
        if (isset($cache[$hash]) && is_array($cache[$hash]) && !empty($cache[$hash])) {
            return $cache[$hash];
        }

        $dsCfg = rrbbGetDeepSeekConfig($config);
        if (!$dsCfg['is_ready']) {
            return rrbbExtractIngredientsFallback($desc);
        }

        $prompt = "Extraé únicamente la lista de ingredientes culinarios de esta descripción de pizza artesanal argentina.\n"
            . "Reglas:\n"
            . "- Devolvé SOLO los ingredientes separados por coma en una única línea, en minúsculas.\n"
            . "- Sin numeración, sin viñetas, sin explicaciones ni texto adicional.\n"
            . "- Quitá frases comerciales o conectores (como 'terminada con', 'base de', 'súper crocante').\n"
            . "- Mantené el detalle relevante de cada ingrediente (ej: 'mozzarella fior di latte', 'cebolla caramelizada', 'aceite de oliva').\n\n"
            . "Pizza: {$name}\n"
            . "Descripción: {$desc}";

        $body = json_encode([
            'model'       => $dsCfg['model'],
            'temperature' => 0,
            'max_tokens'  => 180,
            'messages'    => [
                ['role' => 'system', 'content' => 'Sos un asistente preciso que extrae listas limpias de ingredientes gastronómicos en español rioplatense.'],
                ['role' => 'user',   'content' => $prompt],
            ],
        ], JSON_UNESCAPED_UNICODE);

        $raw = false;
        $code = 0;
        if (function_exists('curl_init')) {
            $ch = curl_init($dsCfg['api_url']);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $dsCfg['api_key'],
                ],
                CURLOPT_POSTFIELDS     => $body,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_CONNECTTIMEOUT => 5,
            ]);
            $raw  = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        } else {
            $ctx = stream_context_create([
                'http' => [
                    'method'        => 'POST',
                    'header'        => "Content-Type: application/json\r\nAuthorization: Bearer " . $dsCfg['api_key'] . "\r\n",
                    'content'       => $body,
                    'timeout'       => 15,
                    'ignore_errors' => true,
                ],
            ]);
            $raw = @file_get_contents($dsCfg['api_url'], false, $ctx);
            if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
                $code = (int)$m[1];
            }
        }

        if ($raw !== false && $code >= 200 && $code < 300) {
            $json = json_decode((string)$raw, true);
            $content = trim((string)($json['choices'][0]['message']['content'] ?? ''));
            if ($content !== '') {
                $content = preg_replace('/^ingredientes\s*:\s*/iu', '', $content);
                $content = preg_replace('/\r?\n+/', ', ', $content);
                $parts = array_filter(array_map(static function ($x) {
                    return mb_strtolower(trim((string)$x, " \t\n\r\0\x0B.,;•-*\"'"), 'UTF-8');
                }, explode(',', $content)));
                $parts = array_values(array_unique($parts));
                if (!empty($parts)) {
                    $cache[$hash] = $parts;
                    return $parts;
                }
            }
        }

        return rrbbExtractIngredientsFallback($desc);
    }
}

if (!function_exists('rrbbLoadIngredientCache')) {
    function rrbbLoadIngredientCache(PDO $pdo): array {
        try {
            $st = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'deepseek_ingredient_cache' LIMIT 1");
            $st->execute();
            $raw = $st->fetchColumn();
            if ($raw === false) return [];
            $arr = json_decode((string)$raw, true);
            return is_array($arr) ? $arr : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    function rrbbSaveIngredientCache(PDO $pdo, array $cache): void {
        try {
            // Limitar caché a últimas 400 descripciones para mantenerla liviana
            if (count($cache) > 400) {
                $cache = array_slice($cache, -400, null, true);
            }
            $st = $pdo->prepare("
                INSERT INTO site_settings (setting_key, setting_value)
                VALUES ('deepseek_ingredient_cache', ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");
            $st->execute([json_encode($cache, JSON_UNESCAPED_UNICODE)]);
        } catch (Throwable $e) {
            error_log('deepseek_ingredient_cache save: ' . $e->getMessage());
        }
    }
}

if (!function_exists('rrbbIsWeeklyPizzaCandidate')) {
    function rrbbIsWeeklyPizzaCandidate(array $item, array $weeklyMeta, bool $isArchived): bool {
        $id = (int)($item['id'] ?? 0);
        if (!empty($weeklyMeta[(string)$id]['is_weekly_pizza'])) return true;
        $wtxt = mb_strtolower(trim((string)($item['weekly_special_text'] ?? '')), 'UTF-8');
        if ($wtxt !== '' && strpos($wtxt, 'semana') !== false) return true;
        $catName = mb_strtolower(trim((string)($item['category_name'] ?? '')), 'UTF-8');
        if ($isArchived && strpos($catName, 'pizza') !== false) return true;
        return false;
    }
}
