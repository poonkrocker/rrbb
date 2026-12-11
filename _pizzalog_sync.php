<?php
/**
 * _pizzalog_sync.php — Sincronización automática de catálogo (Carta Web -> Pizzalog API).
 *
 * Usa los endpoints oficiales de https://api.pizzalog.net:
 *   - POST /auth/login
 *   - GET  /categories, POST /categories
 *   - GET  /products, POST /products, PUT /products/{id}, PUT /products/{id}/availability
 *
 * Configuración en config.php (fuera del repo):
 *   'pizzalog' => [
 *       'api_url'       => 'https://api.pizzalog.net', // opcional
 *       'business_slug' => 'arrabbiata',               // opcional
 *       'username'      => 'tu_usuario_o_email',
 *       'password'      => 'tu_password',
 *   ],
 */

declare(strict_types=1);

if (!function_exists('rrbbGetPizzalogConfig')) {
    function rrbbGetPizzalogConfig(?array $config = null): array {
        $cfg = is_array($config) ? $config : [];
        $pl  = (isset($cfg['pizzalog']) && is_array($cfg['pizzalog'])) ? $cfg['pizzalog'] : [];

        $apiUrl = rtrim(trim((string)(
            $pl['api_url']
            ?? $cfg['pizzalog_api_url']
            ?? getenv('PIZZALOG_API_URL')
            ?: 'https://api.pizzalog.net'
        )), '/');

        $slug = trim((string)(
            $pl['business_slug']
            ?? $pl['slug']
            ?? $cfg['pizzalog_business_slug']
            ?? getenv('PIZZALOG_BUSINESS_SLUG')
            ?: 'arrabbiata'
        ));

        $username = trim((string)(
            $pl['username']
            ?? $pl['email']
            ?? $cfg['pizzalog_username']
            ?? $cfg['pizzalog_email']
            ?? getenv('PIZZALOG_USERNAME')
            ?: ''
        ));

        $password = (string)(
            $pl['password']
            ?? $cfg['pizzalog_password']
            ?? getenv('PIZZALOG_PASSWORD')
            ?: ''
        );

        $staticToken = trim((string)(
            $pl['token']
            ?? $pl['api_token']
            ?? $cfg['pizzalog_token']
            ?? getenv('PIZZALOG_TOKEN')
            ?: ''
        ));

        $isReady = ($staticToken !== '') || ($username !== '' && $password !== '');

        return [
            'api_url'       => $apiUrl,
            'business_slug' => $slug,
            'username'      => $username,
            'password'      => $password,
            'static_token'  => $staticToken,
            'is_ready'      => $isReady,
        ];
    }
}

if (!function_exists('rrbbPizzalogHttp')) {
    function rrbbPizzalogHttp(string $method, string $url, ?array $body = null, ?string $token = null, int $timeout = 8): array {
        $headers = ['Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        if ($token !== null && $token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        $payload = ($body !== null) ? json_encode($body, JSON_UNESCAPED_UNICODE) : null;

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST  => strtoupper($method),
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => 4,
            ];
            if ($payload !== null) {
                $opts[CURLOPT_POSTFIELDS] = $payload;
            }
            curl_setopt_array($ch, $opts);
            $raw  = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err  = curl_error($ch);
            curl_close($ch);
            if ($raw === false) {
                return ['ok' => false, 'code' => 0, 'error' => 'Conexión fallida con Pizzalog: ' . $err, 'data' => null];
            }
            $json = json_decode((string)$raw, true);
            return [
                'ok'    => ($code >= 200 && $code < 300),
                'code'  => $code,
                'error' => is_array($json) ? (string)($json['error'] ?? $json['message'] ?? '') : '',
                'data'  => is_array($json) ? $json : null,
                'raw'   => (string)$raw,
            ];
        }

        $ctxOpts = [
            'http' => [
                'method'        => strtoupper($method),
                'header'        => implode("\r\n", $headers) . "\r\n",
                'timeout'       => $timeout,
                'ignore_errors' => true,
            ],
        ];
        if ($payload !== null) {
            $ctxOpts['http']['content'] = $payload;
        }
        $raw = @file_get_contents($url, false, stream_context_create($ctxOpts));
        $code = 0;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $code = (int)$m[1];
        }
        if ($raw === false) {
            return ['ok' => false, 'code' => $code, 'error' => 'No se pudo conectar con Pizzalog', 'data' => null];
        }
        $json = json_decode((string)$raw, true);
        return [
            'ok'    => ($code >= 200 && $code < 300),
            'code'  => $code,
            'error' => is_array($json) ? (string)($json['error'] ?? $json['message'] ?? '') : '',
            'data'  => is_array($json) ? $json : null,
            'raw'   => (string)$raw,
        ];
    }
}

if (!function_exists('rrbbPizzalogGetToken')) {
    function rrbbPizzalogGetToken(array $plCfg, bool $forceRefresh = false): array {
        if (!$plCfg['is_ready']) {
            return ['ok' => false, 'error' => 'Faltan credenciales de Pizzalog en config.php.'];
        }
        if ($plCfg['static_token'] !== '') {
            return ['ok' => true, 'token' => $plCfg['static_token']];
        }

        $cacheFile = rtrim(sys_get_temp_dir(), '/\\') . '/rrbb_pl_jwt_' . substr(sha1($plCfg['api_url'] . '|' . $plCfg['username']), 0, 12) . '.json';
        if (!$forceRefresh && @is_file($cacheFile)) {
            $cached = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($cached) && !empty($cached['token']) && (int)($cached['exp'] ?? 0) > (time() + 120)) {
                return ['ok' => true, 'token' => (string)$cached['token']];
            }
        }

        $loginBody = [
            'username'      => $plCfg['username'],
            'password'      => $plCfg['password'],
            'business_slug' => $plCfg['business_slug'],
        ];
        $res = rrbbPizzalogHttp('POST', $plCfg['api_url'] . '/auth/login', $loginBody, null, 8);
        $tok = (string)($res['data']['token'] ?? $res['data']['data']['token'] ?? '');
        if (!$res['ok'] || $tok === '') {
            $msg = $res['error'] !== '' ? $res['error'] : ('HTTP ' . $res['code']);
            return ['ok' => false, 'error' => 'Login Pizzalog falló: ' . $msg];
        }

        // TTL conservador de 6 horas (Pizzalog emite 8h por defecto)
        @file_put_contents($cacheFile, json_encode(['token' => $tok, 'exp' => time() + 21600]));
        return ['ok' => true, 'token' => $tok];
    }
}

if (!function_exists('rrbbPizzalogAuthedRequest')) {
    function rrbbPizzalogAuthedRequest(array $plCfg, string $method, string $path, ?array $body = null): array {
        $auth = rrbbPizzalogGetToken($plCfg, false);
        if (!$auth['ok']) return $auth;

        $res = rrbbPizzalogHttp($method, $plCfg['api_url'] . $path, $body, $auth['token']);
        if ($res['code'] === 401 && $plCfg['static_token'] === '') {
            $auth = rrbbPizzalogGetToken($plCfg, true);
            if (!$auth['ok']) return $auth;
            $res = rrbbPizzalogHttp($method, $plCfg['api_url'] . $path, $body, $auth['token']);
        }
        return $res;
    }
}

if (!function_exists('rrbbPizzalogGetProductMap')) {
    function rrbbPizzalogGetProductMap(PDO $pdo): array {
        try {
            $st = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'pizzalog_product_map' LIMIT 1");
            $st->execute();
            $raw = $st->fetchColumn();
            if ($raw === false) return [];
            $arr = json_decode((string)$raw, true);
            return is_array($arr) ? $arr : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    function rrbbPizzalogSaveProductMap(PDO $pdo, array $map): void {
        try {
            $st = $pdo->prepare("
                INSERT INTO site_settings (setting_key, setting_value)
                VALUES ('pizzalog_product_map', ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");
            $st->execute([json_encode($map)]);
        } catch (Throwable $e) {
            error_log('pizzalog_product_map save: ' . $e->getMessage());
        }
    }
}

if (!function_exists('rrbbPizzalogNormName')) {
    function rrbbPizzalogNormName(string $s): string {
        $s = mb_strtolower(trim($s), 'UTF-8');
        $s = strtr($s, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n']);
        $s = preg_replace('/\s+/', ' ', $s);
        return (string)$s;
    }
}

if (!function_exists('rrbbPizzalogAbsImageUrl')) {
    function rrbbPizzalogAbsImageUrl(string $rawUrl): ?string {
        $u = trim($rawUrl);
        if ($u === '') return null;
        if (preg_match('#^https?://#i', $u)) return substr($u, 0, 300);
        return substr('https://arrabbiata.com.ar/' . ltrim($u, '/'), 0, 300);
    }
}

if (!function_exists('rrbbPizzalogResolveCategoryId')) {
    function rrbbPizzalogResolveCategoryId(array $plCfg, string $categoryName, ?array &$cachedCats = null): ?int {
        $target = rrbbPizzalogNormName($categoryName);
        if ($target === '') return null;

        if ($cachedCats === null) {
            $res = rrbbPizzalogAuthedRequest($plCfg, 'GET', '/categories');
            if (!$res['ok']) return null;
            $cachedCats = $res['data']['categories'] ?? $res['data']['data']['categories'] ?? [];
            if (!is_array($cachedCats)) $cachedCats = [];
        }

        foreach ($cachedCats as $c) {
            if (rrbbPizzalogNormName((string)($c['name'] ?? '')) === $target) {
                return (int)$c['id'];
            }
        }

        // Si no existe la categoría en Pizzalog, la creamos automáticamente
        $createRes = rrbbPizzalogAuthedRequest($plCfg, 'POST', '/categories', [
            'name' => trim($categoryName),
        ]);
        if ($createRes['ok']) {
            $newCat = $createRes['data']['category'] ?? $createRes['data']['data']['category'] ?? null;
            if (is_array($newCat) && !empty($newCat['id'])) {
                $cachedCats[] = $newCat;
                return (int)$newCat['id'];
            }
        }
        return null;
    }
}

if (!function_exists('rrbbSyncItemToPizzalog')) {
    /**
     * Crea o actualiza un producto de `menu_items` en Pizzalog.
     * Saltea automáticamente la categoría "Tienda" (merchandising).
     */
    function rrbbSyncItemToPizzalog(
        PDO $pdo,
        ?array $config,
        array $item,
        string $categoryName,
        array $ingredients = [],
        bool $isArchived = false,
        ?array &$cachedCats = null,
        ?array &$cachedProds = null
    ): array {
        $plCfg = rrbbGetPizzalogConfig($config);
        if (!$plCfg['is_ready']) {
            return ['ok' => false, 'skipped' => true, 'reason' => 'not_configured'];
        }

        $catLower = rrbbPizzalogNormName($categoryName);
        if (strpos($catLower, 'tienda') !== false) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'store_category'];
        }

        $localId = (int)($item['id'] ?? 0);
        $name    = trim((string)($item['name'] ?? ''));
        if ($localId <= 0 || $name === '') {
            return ['ok' => false, 'error' => 'Ítem inválido para sincronizar.'];
        }

        $map = rrbbPizzalogGetProductMap($pdo);
        $remoteId = isset($map[(string)$localId]) ? (int)$map[(string)$localId] : 0;

        // Si todavía no está vinculado, buscamos por nombre en el catálogo actual de Pizzalog para evitar duplicados
        if ($remoteId <= 0) {
            if ($cachedProds === null) {
                $pRes = rrbbPizzalogAuthedRequest($plCfg, 'GET', '/products');
                if (!$pRes['ok']) {
                    return ['ok' => false, 'error' => 'No se pudo leer catálogo de Pizzalog: ' . ($pRes['error'] ?: 'HTTP ' . $pRes['code'])];
                }
                $cachedProds = $pRes['data']['products'] ?? $pRes['data']['data']['products'] ?? [];
                if (!is_array($cachedProds)) $cachedProds = [];
            }
            $normTarget = rrbbPizzalogNormName($name);
            foreach ($cachedProds as $rp) {
                if (rrbbPizzalogNormName((string)($rp['name'] ?? '')) === $normTarget) {
                    $remoteId = (int)($rp['id'] ?? 0);
                    break;
                }
            }
        }

        $plCatId = rrbbPizzalogResolveCategoryId($plCfg, $categoryName, $cachedCats);
        $isVisible = !$isArchived && !empty($item['is_visible']);
        $isPizza   = (strpos($catLower, 'pizza') !== false);
        $badgeText = (!empty($item['is_weekly_special']) && !$isArchived)
            ? mb_substr(trim((string)($item['weekly_special_text'] ?? '')), 0, 40, 'UTF-8')
            : null;

        // Si no vinieron ingredientes y hay descripción, pedimos extracción al propio Pizzalog si hace falta
        if (empty($ingredients) && trim((string)($item['description'] ?? '')) !== '') {
            $prevRes = rrbbPizzalogAuthedRequest($plCfg, 'POST', '/products/preview-ingredients', [
                'description' => trim((string)$item['description']),
            ]);
            if ($prevRes['ok']) {
                $extracted = $prevRes['data']['ingredients'] ?? $prevRes['data']['data']['ingredients'] ?? [];
                if (is_array($extracted)) {
                    $ingredients = array_values(array_filter(array_map('trim', $extracted)));
                }
            }
        }

        $body = [
            'name'          => $name,
            'description'   => trim((string)($item['description'] ?? '')),
            'price'         => round((float)($item['price'] ?? 0), 2),
            'category_id'   => $plCatId,
            'image_url'     => rrbbPizzalogAbsImageUrl((string)($item['image_url'] ?? '')),
            'ingredients'   => $ingredients,
            'is_combinable' => $isPizza,
            'show_online'   => $isVisible,
            'show_in_salon' => $isVisible,
            'is_available'  => $isVisible,
            'is_secret'     => !empty($item['is_secret_menu']),
            'is_vegan_opt'  => !empty($item['has_vegan_option']),
            'badge_text'    => ($badgeText !== null && $badgeText !== '') ? $badgeText : '',
        ];

        if ($remoteId > 0) {
            $res = rrbbPizzalogAuthedRequest($plCfg, 'PUT', '/products/' . $remoteId, $body);
            if ($res['code'] === 404) {
                // Fue borrado en Pizzalog; recreamos
                $remoteId = 0;
            } elseif (!$res['ok']) {
                return ['ok' => false, 'error' => 'Error actualizando en Pizzalog: ' . ($res['error'] ?: 'HTTP ' . $res['code'])];
            } else {
                $map[(string)$localId] = $remoteId;
                rrbbPizzalogSaveProductMap($pdo, $map);
                return ['ok' => true, 'action' => 'updated', 'pizzalog_id' => $remoteId];
            }
        }

        $res = rrbbPizzalogAuthedRequest($plCfg, 'POST', '/products', $body);
        if (!$res['ok']) {
            return ['ok' => false, 'error' => 'Error creando en Pizzalog: ' . ($res['error'] ?: 'HTTP ' . $res['code'])];
        }
        $created = $res['data']['product'] ?? $res['data']['data']['product'] ?? [];
        $newRemoteId = (int)($created['id'] ?? 0);
        if ($newRemoteId > 0) {
            $map[(string)$localId] = $newRemoteId;
            rrbbPizzalogSaveProductMap($pdo, $map);
            if (is_array($cachedProds)) {
                $cachedProds[] = ['id' => $newRemoteId, 'name' => $name];
            }
        }
        return ['ok' => true, 'action' => 'created', 'pizzalog_id' => $newRemoteId];
    }
}

if (!function_exists('rrbbSetPizzalogAvailability')) {
    function rrbbSetPizzalogAvailability(PDO $pdo, ?array $config, int $localItemId, bool $available): array {
        $plCfg = rrbbGetPizzalogConfig($config);
        if (!$plCfg['is_ready']) return ['ok' => false, 'skipped' => true];
        $map = rrbbPizzalogGetProductMap($pdo);
        $remoteId = (int)($map[(string)$localItemId] ?? 0);
        if ($remoteId <= 0) return ['ok' => false, 'skipped' => true];

        $res = rrbbPizzalogAuthedRequest($plCfg, 'PUT', '/products/' . $remoteId . '/availability', [
            'is_available' => $available,
        ]);
        return ['ok' => $res['ok'], 'code' => $res['code'] ?? 0];
    }
}
