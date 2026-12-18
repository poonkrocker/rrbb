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

        $pickFirst = static function (array $candidates, string $default = ''): string {
            foreach ($candidates as $c) {
                if (is_string($c) || is_numeric($c)) {
                    $v = trim((string)$c);
                    if ($v !== '') return $v;
                }
            }
            return $default;
        };

        $apiKey = $pickFirst([
            $ds['api_key'] ?? null,
            $ds['key'] ?? null,
            $cfg['deepseek_api_key'] ?? null,
            $cfg['deepseek_key'] ?? null,
            $cfg['DEEPSEEK_API_KEY'] ?? null,
            getenv('DEEPSEEK_API_KEY') ?: null,
        ], '');

        $model = $pickFirst([
            $ds['model'] ?? null,
            $cfg['deepseek_model'] ?? null,
        ], 'deepseek-chat');

        $apiUrl = $pickFirst([
            $ds['api_url'] ?? null,
            $cfg['deepseek_api_url'] ?? null,
        ], 'https://api.deepseek.com/chat/completions');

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

if (!function_exists('rrbbArchivoIsImmutablePizzaId')) {
    function rrbbArchivoIsImmutablePizzaId(string $key): bool {
        return (bool)preg_match('/^pz_\d{4}_[a-f0-9]{8,16}$/', strtolower(trim($key)));
    }
}

if (!function_exists('rrbbArchivoIsValidPizzaKey')) {
    function rrbbArchivoIsValidPizzaKey(string $key): bool {
        $k = strtolower(trim($key));
        if ($k === '' || strlen($k) > 96) {
            return false;
        }
        return rrbbArchivoIsImmutablePizzaId($k)
            || (bool)preg_match('/^\d{4}-\d{2}-\d{2}_[a-z0-9][a-z0-9\-_]{0,108}$/', $k);
    }
}

if (!function_exists('rrbbArchivoGeneratePizzaId')) {
    function rrbbArchivoGeneratePizzaId(string $weekStart, ?string $deterministicSeed = null, array $usedIds = []): string {
        $year = preg_match('/^(\d{4})-\d{2}-\d{2}$/', trim($weekStart), $m) ? $m[1] : date('Y');
        if ($deterministicSeed !== null && $deterministicSeed !== '') {
            $salt = 0;
            do {
                $payload   = 'rrbb-pizza-v1|' . $deterministicSeed . ($salt > 0 ? ('|' . $salt) : '');
                $candidate = 'pz_' . $year . '_' . substr(hash('sha256', $payload), 0, 10);
                $salt++;
            } while (isset($usedIds[$candidate]));
            return $candidate;
        }
        do {
            $candidate = 'pz_' . $year . '_' . bin2hex(random_bytes(5));
        } while (isset($usedIds[$candidate]));
        return $candidate;
    }
}

if (!function_exists('rrbbGetWeeklyPizzaMeta')) {
    /**
     * Mapa en site_settings['weekly_pizza_meta']:
     *   { "<item_id>": { "week_start": "YYYY-MM-DD" (jueves), "is_weekly_pizza": true, "pizza_id": "pz_YYYY_...", "legacy_keys": [...], "ingredientes_filtro": [...] } }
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
            $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            $json   = json_encode($meta, JSON_UNESCAPED_UNICODE);
            if ($driver === 'sqlite') {
                $st = $pdo->prepare("
                    INSERT INTO site_settings (setting_key, setting_value)
                    VALUES ('weekly_pizza_meta', ?)
                    ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value
                ");
            } else {
                $st = $pdo->prepare("
                    INSERT INTO site_settings (setting_key, setting_value)
                    VALUES ('weekly_pizza_meta', ?)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                ");
            }
            $st->execute([$json]);
        } catch (Throwable $e) {
            error_log('weekly_pizza_meta save: ' . $e->getMessage());
        }
    }

    function rrbbRecordWeeklyPizzaWeek(PDO $pdo, int $itemId, ?string $customDateYmd = null, bool $overwrite = false): string {
        if ($itemId <= 0) return '';
        $meta = rrbbGetWeeklyPizzaMeta($pdo);
        $key  = (string)$itemId;
        $existing = is_array($meta[$key] ?? null) ? $meta[$key] : [];

        if (!$overwrite && !empty($existing['week_start'])) {
            $existing['is_weekly_pizza'] = true;
            if (empty($existing['pizza_id']) || !rrbbArchivoIsImmutablePizzaId((string)$existing['pizza_id'])) {
                $existing['pizza_id'] = rrbbArchivoGeneratePizzaId((string)$existing['week_start'], 'db|' . $itemId . '|' . $existing['week_start']);
            }
            $meta[$key] = $existing;
            rrbbSaveWeeklyPizzaMeta($pdo, $meta);
            return (string)$existing['week_start'];
        }

        $tz = new DateTimeZone('America/Argentina/Cordoba');
        $dt = null;
        if ($customDateYmd !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($customDateYmd))) {
            try { $dt = new DateTimeImmutable(trim($customDateYmd) . ' 12:00:00', $tz); } catch (Throwable $e) { $dt = null; }
        }
        $w = rrbbThursdaySundayWeek($dt);
        $pizzaId = (!empty($existing['pizza_id']) && rrbbArchivoIsImmutablePizzaId((string)$existing['pizza_id']))
            ? strtolower(trim((string)$existing['pizza_id']))
            : rrbbArchivoGeneratePizzaId($w['thursday'], 'db|' . $itemId . '|' . $w['thursday']);

        $updated = $existing;
        $updated['week_start']      = $w['thursday'];
        $updated['is_weekly_pizza'] = true;
        $updated['pizza_id']        = $pizzaId;
        $meta[$key]                 = $updated;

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

if (!function_exists('rrbbNormalizeIngredientList')) {
    function rrbbNormalizeIngredientList($raw): array {
        $items = [];
        if (is_array($raw)) {
            $items = $raw;
        } elseif (is_string($raw)) {
            $s = preg_replace('/^ingredientes\s*:\s*/iu', '', trim($raw));
            $s = preg_replace('/\r?\n+/', ', ', (string)$s);
            $items = explode(',', (string)$s);
        }
        $out  = [];
        $seen = [];
        foreach ($items as $x) {
            if (!is_string($x) && !is_numeric($x)) continue;
            $clean = mb_strtolower(trim((string)$x, " \t\n\r\0\x0B.,;•-*\"'"), 'UTF-8');
            $clean = preg_replace('/\s+/', ' ', $clean);
            if ($clean === '' || mb_strlen($clean, 'UTF-8') < 2) continue;
            if (!isset($seen[$clean])) {
                $seen[$clean] = true;
                $out[] = $clean;
            }
        }
        return $out;
    }

    function rrbbDeepSeekChatPost(array $dsCfg, array $payload, int $timeout = 18): array {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if ($body === false) {
            return ['ok' => false, 'code' => 0, 'error' => 'json_encode_error', 'content' => ''];
        }

        $raw     = false;
        $code    = 0;
        $curlErr = '';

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
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => 5,
            ]);
            $raw     = curl_exec($ch);
            $code    = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            curl_close($ch);
        } else {
            $ctx = stream_context_create([
                'http' => [
                    'method'        => 'POST',
                    'header'        => "Content-Type: application/json\r\nAuthorization: Bearer " . $dsCfg['api_key'] . "\r\n",
                    'content'       => $body,
                    'timeout'       => $timeout,
                    'ignore_errors' => true,
                ],
            ]);
            $raw = @file_get_contents($dsCfg['api_url'], false, $ctx);
            if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
                $code = (int)$m[1];
            }
            if ($raw === false) {
                $curlErr = 'stream_request_failed';
            }
        }

        if ($raw === false) {
            return ['ok' => false, 'code' => $code, 'error' => ($curlErr !== '' ? $curlErr : 'network_error'), 'content' => ''];
        }
        if ($code < 200 || $code >= 300) {
            $errMsg = 'HTTP ' . $code;
            $jErr   = json_decode((string)$raw, true);
            if (is_array($jErr) && !empty($jErr['error']['message'])) {
                $errMsg .= ': ' . substr((string)$jErr['error']['message'], 0, 120);
            }
            return ['ok' => false, 'code' => $code, 'error' => $errMsg, 'content' => ''];
        }

        $json    = json_decode((string)$raw, true);
        $content = trim((string)($json['choices'][0]['message']['content'] ?? ''));
        if ($content === '') {
            return ['ok' => false, 'code' => $code, 'error' => 'empty_response', 'content' => ''];
        }

        return ['ok' => true, 'code' => $code, 'error' => '', 'content' => $content];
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

        $res = rrbbDeepSeekChatPost($dsCfg, [
            'model'       => $dsCfg['model'],
            'temperature' => 0,
            'max_tokens'  => 180,
            'messages'    => [
                ['role' => 'system', 'content' => 'Sos un asistente preciso que extrae listas limpias de ingredientes gastronómicos en español rioplatense.'],
                ['role' => 'user',   'content' => $prompt],
            ],
        ], 8);

        if ($res['ok']) {
            $parts = rrbbNormalizeIngredientList($res['content']);
            if (!empty($parts)) {
                $cache[$hash] = $parts;
                return $parts;
            }
        }

        return rrbbExtractIngredientsFallback($desc);
    }
}

if (!function_exists('rrbbExtractIngredientsBatchWithDeepSeek')) {
    /**
     * Extrae ingredientes para múltiples productos en lotes (1 sola llamada HTTP cada 20 pizzas)
     * con presupuesto de tiempo máximo para evitar timeouts de PHP en hosting compartido.
     *
     * @param array<int,array<string,mixed>> $items
     * @return array<int,string[]> Mapa [ item_id => [ing1, ing2, ...] ]
     */
    function rrbbExtractIngredientsBatchWithDeepSeek(PDO $pdo, ?array $config, array $items, array &$cache, array &$stats = []): array {
        $stats = [
            'total'          => count($items),
            'cached'         => 0,
            'deepseek_ok'    => 0,
            'fallback'       => 0,
            'deepseek_error' => '',
        ];

        $resultById    = [];
        $uncachedByHash = []; // hash => ['key' => 'k0', 'name' => ..., 'desc' => ..., 'ids' => [...]]
        $kIdx = 0;

        foreach ($items as $row) {
            $id   = (int)($row['id'] ?? 0);
            $name = trim((string)($row['name'] ?? ''));
            $desc = trim((string)($row['description'] ?? ''));
            if ($desc === '') {
                $resultById[$id] = [];
                continue;
            }
            $hash = sha1(mb_strtolower($desc, 'UTF-8'));
            if (isset($cache[$hash]) && is_array($cache[$hash]) && !empty($cache[$hash])) {
                $resultById[$id] = $cache[$hash];
                $stats['cached']++;
                continue;
            }
            if (!isset($uncachedByHash[$hash])) {
                $uncachedByHash[$hash] = [
                    'key'  => 'k' . ($kIdx++),
                    'hash' => $hash,
                    'name' => $name,
                    'desc' => $desc,
                    'ids'  => [$id],
                ];
            } else {
                $uncachedByHash[$hash]['ids'][] = $id;
            }
        }

        if (empty($uncachedByHash)) {
            return $resultById;
        }

        $dsCfg       = rrbbGetDeepSeekConfig($config);
        $canCallAi   = $dsCfg['is_ready'];
        $startedAt   = microtime(true);
        $maxBudgetS  = 18.0; // Margen amplio respecto al límite de 30s de Ferozo
        $chunks      = array_chunk(array_values($uncachedByHash), 20);

        foreach ($chunks as $chunk) {
            $batchResolved = false;

            if ($canCallAi && (microtime(true) - $startedAt) < $maxBudgetS) {
                $inputMap = [];
                foreach ($chunk as $entry) {
                    $inputMap[$entry['key']] = ($entry['name'] !== '' ? ($entry['name'] . ': ') : '') . $entry['desc'];
                }

                $prompt = "Extraé únicamente la lista de ingredientes culinarios de cada pizza artesanal argentina.\n"
                    . "Reglas estrictas:\n"
                    . "- Devolvé un ÚNICO objeto JSON donde cada clave coincide exactamente con la clave de entrada (ej. \"k0\", \"k1\"...)\n"
                    . "  y su valor es un array de strings con los ingredientes en minúsculas.\n"
                    . "- Quitá frases comerciales o conectores ('terminada con', 'base de', 'súper crocante').\n"
                    . "- Mantené el detalle relevante de cada ingrediente (ej: 'mozzarella fior di latte', 'cebolla caramelizada').\n\n"
                    . "Entrada JSON:\n" . json_encode($inputMap, JSON_UNESCAPED_UNICODE);

                $res = rrbbDeepSeekChatPost($dsCfg, [
                    'model'           => $dsCfg['model'],
                    'temperature'     => 0,
                    'max_tokens'      => 2000,
                    'response_format' => ['type' => 'json_object'],
                    'messages'        => [
                        ['role' => 'system', 'content' => 'Sos un asistente preciso que responde únicamente con JSON válido extrayendo ingredientes gastronómicos en español rioplatense.'],
                        ['role' => 'user',   'content' => $prompt],
                    ],
                ], 18);

                if ($res['ok']) {
                    $content = $res['content'];
                    // Limpiar eventuales bloques ```json ... ``` si el modelo los incluyera
                    $content = preg_replace('/^\s*```(?:json)?\s*|\s*```\s*$/i', '', $content);
                    $parsed  = json_decode((string)$content, true);
                    if (is_array($parsed)) {
                        $batchResolved = true;
                        $dirty = false;
                        foreach ($chunk as $entry) {
                            $k = $entry['key'];
                            $parts = isset($parsed[$k]) ? rrbbNormalizeIngredientList($parsed[$k]) : [];
                            if (!empty($parts)) {
                                $cache[$entry['hash']] = $parts;
                                $dirty = true;
                                foreach ($entry['ids'] as $iid) {
                                    $resultById[$iid] = $parts;
                                    $stats['deepseek_ok']++;
                                }
                            } else {
                                $fb = rrbbExtractIngredientsFallback($entry['desc']);
                                foreach ($entry['ids'] as $iid) {
                                    $resultById[$iid] = $fb;
                                    $stats['fallback']++;
                                }
                            }
                        }
                        if ($dirty) {
                            rrbbSaveIngredientCache($pdo, $cache);
                        }
                    } else {
                        $stats['deepseek_error'] = 'invalid_json';
                        $canCallAi = false;
                    }
                } else {
                    $stats['deepseek_error'] = (string)$res['error'];
                    error_log('DeepSeek batch extract failed: ' . $res['error']);
                    $canCallAi = false; // No reintentar más lotes si falló la API
                }
            }

            if (!$batchResolved) {
                foreach ($chunk as $entry) {
                    $fb = rrbbExtractIngredientsFallback($entry['desc']);
                    foreach ($entry['ids'] as $iid) {
                        $resultById[$iid] = $fb;
                        $stats['fallback']++;
                    }
                }
            }
        }

        return $resultById;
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
        if ($isArchived && (
            strpos($catName, 'pizza') !== false
            || strpos($catName, 'secreta') !== false
            || strpos($catName, 'especial') !== false
        )) {
            return true;
        }
        return false;
    }
}
