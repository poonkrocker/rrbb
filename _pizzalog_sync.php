<?php
/**
 * _pizzalog_sync.php — Sincronización automática de catálogo (Carta Web -> Pizzalog API).
 *
 * Usa los endpoints oficiales de https://api.pizzalog.net:
 *   - POST /auth/login
 *   - GET  /categories, POST /categories
 *   - GET  /products, POST /products, PUT /products/{id}, PUT /products/{id}/availability, DELETE /products/{id}
 *   - PUT  /products/{id}/combo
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

        if ($isReady && (getenv('RRBB_DISABLE_EXTERNAL_SYNC') === '1' || !empty($cfg['disable_external_sync']))) {
            $host = strtolower((string)(parse_url($apiUrl, PHP_URL_HOST) ?? ''));
            $isLoopback = in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
            if (!$isLoopback) {
                $isReady = false;
            }
        }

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

if (!function_exists('rrbbPizzalogGetSettingMap')) {
    function rrbbPizzalogGetSettingMap(PDO $pdo, string $settingKey): array {
        try {
            $st = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ? LIMIT 1");
            $st->execute([$settingKey]);
            $raw = $st->fetchColumn();
            if ($raw === false) return [];
            $arr = json_decode((string)$raw, true);
            return is_array($arr) ? $arr : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    function rrbbPizzalogSaveSettingMap(PDO $pdo, string $settingKey, array $map): void {
        try {
            $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $st = $pdo->prepare("
                    INSERT INTO site_settings (setting_key, setting_value)
                    VALUES (?, ?)
                    ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value
                ");
            } else {
                $st = $pdo->prepare("
                    INSERT INTO site_settings (setting_key, setting_value)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                ");
            }
            $st->execute([$settingKey, json_encode($map)]);
        } catch (Throwable $e) {
            error_log($settingKey . ' save: ' . $e->getMessage());
        }
    }
}

if (!function_exists('rrbbPizzalogGetProductMap')) {
    function rrbbPizzalogGetProductMap(PDO $pdo): array {
        return rrbbPizzalogGetSettingMap($pdo, 'pizzalog_product_map');
    }

    function rrbbPizzalogSaveProductMap(PDO $pdo, array $map): void {
        rrbbPizzalogSaveSettingMap($pdo, 'pizzalog_product_map', $map);
    }
}

if (!function_exists('rrbbPizzalogGetComboMap')) {
    function rrbbPizzalogGetComboMap(PDO $pdo): array {
        return rrbbPizzalogGetSettingMap($pdo, 'pizzalog_combo_map');
    }

    function rrbbPizzalogSaveComboMap(PDO $pdo, array $map): void {
        rrbbPizzalogSaveSettingMap($pdo, 'pizzalog_combo_map', $map);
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
                if (isset($rp['is_active']) && (int)$rp['is_active'] === 0) {
                    continue;
                }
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
            $updated = $res['data']['product'] ?? $res['data']['data']['product'] ?? null;
            $isDeletedRemotely = ($res['code'] === 404)
                || ($res['ok'] && is_array($updated) && isset($updated['is_active']) && (int)$updated['is_active'] === 0);
            if ($isDeletedRemotely) {
                // Fue borrado en Pizzalog; recreamos
                $remoteId = 0;
            } elseif (!$res['ok']) {
                return ['ok' => false, 'error' => 'Error actualizando en Pizzalog: ' . ($res['error'] ?: 'HTTP ' . $res['code'])];
            } else {
                $map[(string)$localId] = $remoteId;
                rrbbPizzalogSaveProductMap($pdo, $map);
                if (is_array($cachedProds)) {
                    $foundInCache = false;
                    foreach ($cachedProds as &$cp) {
                        if ((int)($cp['id'] ?? 0) === $remoteId) {
                            $cp['name'] = $name;
                            $cp['is_active'] = 1;
                            $cp['category_id'] = $plCatId;
                            $foundInCache = true;
                            break;
                        }
                    }
                    unset($cp);
                    if (!$foundInCache) {
                        $cachedProds[] = ['id' => $remoteId, 'name' => $name, 'is_active' => 1, 'category_id' => $plCatId];
                    }
                }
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
                $cachedProds[] = ['id' => $newRemoteId, 'name' => $name, 'is_active' => 1, 'category_id' => $plCatId];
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

if (!function_exists('rrbbPizzalogLoadArchivedMap')) {
    function rrbbPizzalogLoadArchivedMap(PDO $pdo): array {
        if (function_exists('getArchivedItemIds')) {
            $res = getArchivedItemIds($pdo);
            return is_array($res) ? $res : [];
        }
        try {
            $st = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'archived_items' LIMIT 1");
            $st->execute();
            $raw = $st->fetchColumn();
            if ($raw === false || trim((string)$raw) === '') {
                return [];
            }
            $decoded = json_decode((string)$raw, true);
            if (!is_array($decoded)) {
                return [];
            }
            $map = [];
            foreach ($decoded as $k => $v) {
                if (is_int($k) && is_numeric($v)) {
                    $map[(int)$v] = true;
                } elseif (!empty($v)) {
                    $map[(int)$k] = true;
                }
            }
            return $map;
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('rrbbBuildCombosPizzalogCatalogContext')) {
    /**
     * Construye el snapshot editorial del catálogo para resolver combos hacia Pizzalog.
     * Ignora franjas horarias del reloj para que editar combos fuera de horario no los
     * marque como agotados ni en $0.
     */
    function rrbbBuildCombosPizzalogCatalogContext(PDO $pdo): array {
        if (!function_exists('rrbbResolveSingleCombo')) {
            require_once __DIR__ . '/_combos_helpers.php';
        }
        rrbbEnsureCombosSchema($pdo);
        $cfg     = rrbbGetCombosConfig($pdo);
        $archMap = rrbbPizzalogLoadArchivedMap($pdo);

        $categories            = [];
        $visibleCatNames       = [];
        $editorialVisibleMap   = [];
        $editorialVisibleByCat = [];
        $allCatalogMap         = [];
        $allItemsMeta          = [];
        $variantsByItem        = [];

        $catsStmt = $pdo->query("SELECT * FROM categories ORDER BY display_order ASC, id ASC");
        foreach ($catsStmt ? $catsStmt->fetchAll(PDO::FETCH_ASSOC) : [] as $cat) {
            $cid    = (int)($cat['id'] ?? 0);
            $cname  = (string)($cat['name'] ?? '');
            $cLower = mb_strtolower(trim($cname), 'UTF-8');
            if ($cid <= 0 || $cLower === 'extras' || $cLower === 'carta secreta' || strpos($cLower, 'tienda') !== false) {
                continue;
            }
            $categories[] = $cat;
            $visibleCatNames[$cid] = $cname;
            $editorialVisibleByCat[$cid] = [];
        }

        if (!empty($visibleCatNames)) {
            $itemStmt = $pdo->prepare("
                SELECT *
                FROM menu_items
                WHERE category_id = ?
                ORDER BY display_order ASC, id ASC
            ");
            foreach ($categories as $cat) {
                $cid   = (int)$cat['id'];
                $cname = (string)$cat['name'];
                $itemStmt->execute([$cid]);
                $rows = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $it) {
                    $iid = (int)($it['id'] ?? 0);
                    if ($iid <= 0) continue;
                    $itWithCat = $it + ['_category_name' => $cname];
                    $allItemsMeta[$iid] = $itWithCat;
                    if (!empty($it['is_secret_menu'])) {
                        continue;
                    }
                    $allCatalogMap[$iid] = $itWithCat;
                    if (!empty($it['is_visible']) && empty($archMap[$iid])) {
                        $editorialVisibleMap[$iid] = $itWithCat;
                        $editorialVisibleByCat[$cid][] = $itWithCat;
                    }
                }
            }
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

        $weeklyPizza = rrbbDetectCurrentWeeklyPizza($categories, $editorialVisibleByCat);

        return [
            'cfg'                   => $cfg,
            'categories'            => $categories,
            'visible_cat_names'     => $visibleCatNames,
            'editorial_visible_map' => $editorialVisibleMap,
            'all_catalog_map'       => $allCatalogMap,
            'variants_by_item'      => $variantsByItem,
            'weekly_pizza'          => $weeklyPizza,
            'all_items_meta'        => $allItemsMeta,
        ];
    }
}

if (!function_exists('rrbbResolveComboForPizzalog')) {
    /**
     * Resuelve un registro de `carta_combos` al payload lógico que se envía a Pizzalog.
     */
    function rrbbResolveComboForPizzalog(PDO $pdo, array $comboRow, ?array $ctx = null): array {
        if (!function_exists('rrbbResolveSingleCombo')) {
            require_once __DIR__ . '/_combos_helpers.php';
        }
        $ctx = $ctx ?? rrbbBuildCombosPizzalogCatalogContext($pdo);
        $cfg = is_array($ctx['cfg'] ?? null) ? $ctx['cfg'] : rrbbCombosDefaultConfig();

        $resolved = rrbbResolveSingleCombo(
            $comboRow,
            $cfg,
            $ctx['editorial_visible_map'],
            $ctx['visible_cat_names'],
            $ctx['variants_by_item'],
            $ctx['weekly_pizza'],
            $ctx['all_items_meta']
        );

        $fallback = null;
        if (empty($resolved['available']) || (float)($resolved['combo_price'] ?? 0.0) <= 0.0) {
            $fallback = rrbbResolveSingleCombo(
                $comboRow,
                $cfg,
                $ctx['all_catalog_map'],
                $ctx['visible_cat_names'],
                $ctx['variants_by_item'],
                $ctx['weekly_pizza'],
                $ctx['all_items_meta']
            );
        }

        $combosEnabled = !empty($cfg['enabled']);
        $autoHide      = !empty($cfg['auto_hide_unavailable']);
        $isActive      = !empty($resolved['is_active']);
        $compAvailable = !empty($resolved['available']);
        $livePrice     = (float)($resolved['combo_price'] ?? 0.0);

        $isAvailable = $combosEnabled
            && $isActive
            && $livePrice > 0.0
            && (!$autoHide || $compAvailable);

        $effectivePrice = $livePrice > 0.0
            ? $livePrice
            : (float)($fallback['combo_price'] ?? 0.0);

        $itemsSummary = ($compAvailable && trim((string)($resolved['items_summary'] ?? '')) !== '')
            ? trim((string)$resolved['items_summary'])
            : trim((string)($fallback['items_summary'] ?? $resolved['items_summary'] ?? ''));

        $userDesc = trim((string)($resolved['description'] ?? ''));
        if ($itemsSummary !== '' && $userDesc !== '') {
            $description = (mb_stripos($userDesc, $itemsSummary, 0, 'UTF-8') !== false)
                ? $userDesc
                : ($itemsSummary . ' — ' . $userDesc);
        } elseif ($itemsSummary !== '') {
            $description = $itemsSummary;
        } else {
            $description = $userDesc;
        }

        $rawBadge = trim((string)($resolved['badge_text'] ?? ''));
        if ($rawBadge === '') {
            $effPct = (int)($resolved['effective_discount_percent'] ?? 0);
            if ($effPct <= 0 && is_array($fallback)) {
                $effPct = (int)($fallback['effective_discount_percent'] ?? 0);
            }
            if ($effPct > 0) {
                $rawBadge = '-' . $effPct . '% OFF';
            }
        }
        $badgeText = $rawBadge !== '' ? mb_substr($rawBadge, 0, 40, 'UTF-8') : '';

        $primaryImg = trim((string)($resolved['primary_image'] ?? ''));
        if ($primaryImg === '' && is_array($fallback)) {
            $primaryImg = trim((string)($fallback['primary_image'] ?? ''));
        }
        $imageUrl = rrbbPizzalogAbsImageUrl($primaryImg);

        $components = ($compAvailable || !is_array($fallback))
            ? (array)($resolved['components'] ?? [])
            : (array)($fallback['components'] ?? []);

        return [
            'resolved'     => $resolved,
            'fallback'     => $fallback,
            'is_available' => $isAvailable,
            'price'        => round(max(0.0, $effectivePrice), 2),
            'description'  => $description,
            'badge_text'   => $badgeText,
            'image_url'    => $imageUrl,
            'components'   => $components,
        ];
    }
}

if (!function_exists('rrbbBuildPizzalogComboGroups')) {
    /**
     * Traduce los componentes resueltos de un combo al formato nativo de Pizzalog:
     *   [ ['name' => string, 'select_count' => int, 'item_product_ids' => int[]], ... ]
     * Retorna null si algún componente no se puede resolver a productos activos en Pizzalog.
     */
    function rrbbBuildPizzalogComboGroups(
        array $components,
        array $productMap,
        array $cachedProds,
        int $comboRemoteId,
        array $allItemsMeta = []
    ): ?array {
        $activeById   = [];
        $activeByName = [];
        foreach ($cachedProds as $rp) {
            if (!is_array($rp)) continue;
            $rid = (int)($rp['id'] ?? 0);
            if ($rid <= 0) continue;
            if (isset($rp['is_active']) && (int)$rp['is_active'] === 0) continue;
            $activeById[$rid] = $rp;
            $norm = rrbbPizzalogNormName((string)($rp['name'] ?? ''));
            if ($norm !== '' && !isset($activeByName[$norm])) {
                $activeByName[$norm] = $rid;
            }
        }

        $resolveRemotePid = static function (int $localItemId, string $fallbackName = '') use ($productMap, $activeById, $activeByName, $comboRemoteId, $allItemsMeta): int {
            if ($localItemId > 0 && isset($productMap[(string)$localItemId])) {
                $mapped = (int)$productMap[(string)$localItemId];
                if ($mapped > 0 && $mapped !== $comboRemoteId && (empty($activeById) || isset($activeById[$mapped]))) {
                    return $mapped;
                }
            }
            $candidates = [];
            if ($localItemId > 0 && !empty($allItemsMeta[$localItemId]['name'])) {
                $candidates[] = (string)$allItemsMeta[$localItemId]['name'];
            }
            if ($fallbackName !== '') {
                $candidates[] = $fallbackName;
                if (strpos($fallbackName, ' — ') !== false) {
                    $candidates[] = trim((string)explode(' — ', $fallbackName, 2)[0]);
                }
            }
            foreach ($candidates as $cand) {
                $norm = rrbbPizzalogNormName($cand);
                if ($norm !== '' && isset($activeByName[$norm])) {
                    $rid = (int)$activeByName[$norm];
                    if ($rid > 0 && $rid !== $comboRemoteId) {
                        return $rid;
                    }
                }
            }
            return 0;
        };

        $truncateGroupName = static function (string $base, string $suffix = ''): string {
            $base = trim($base);
            if ($base === '') $base = 'Opción';
            if ($suffix === '') {
                return mb_substr($base, 0, 80, 'UTF-8');
            }
            $maxBase = max(1, 80 - mb_strlen($suffix, 'UTF-8'));
            return mb_substr($base, 0, $maxBase, 'UTF-8') . $suffix;
        };

        $groups = [];
        foreach ($components as $comp) {
            if (!is_array($comp)) continue;
            $role  = (string)($comp['role'] ?? 'fixed');
            $qty   = max(1, (int)($comp['qty'] ?? 1));
            $label = trim((string)($comp['label'] ?? $comp['name'] ?? ''));

            if ($role === 'category_choice') {
                $options = is_array($comp['options'] ?? null) ? $comp['options'] : [];
                $remoteIds = [];
                $seenLocal = [];
                foreach ($options as $opt) {
                    if (!is_array($opt)) continue;
                    $oid = (int)($opt['item_id'] ?? 0);
                    if ($oid <= 0 || isset($seenLocal[$oid])) continue;
                    $seenLocal[$oid] = true;
                    $rid = $resolveRemotePid($oid, (string)($opt['name'] ?? ''));
                    if ($rid > 0 && $rid !== $comboRemoteId) {
                        $remoteIds[$rid] = $rid;
                    }
                }
                $remoteIds = array_values($remoteIds);
                if (empty($remoteIds)) {
                    return null;
                }
                $baseLabel = $label !== '' ? $label : 'Opción a elección';
                if (count($remoteIds) >= $qty) {
                    $groups[] = [
                        'name'             => $truncateGroupName($baseLabel),
                        'select_count'     => $qty,
                        'item_product_ids' => $remoteIds,
                    ];
                } else {
                    for ($i = 1; $i <= $qty; $i++) {
                        $groups[] = [
                            'name'             => $truncateGroupName($baseLabel, " ({$i}/{$qty})"),
                            'select_count'     => 1,
                            'item_product_ids' => $remoteIds,
                        ];
                    }
                }
                continue;
            }

            $localId = (int)($comp['item_id'] ?? 0);
            $fbName  = (string)($comp['name'] ?? $label);
            $rid     = $resolveRemotePid($localId, $fbName);
            if ($rid <= 0) {
                return null;
            }
            $baseLabel = $label !== '' ? $label : ($fbName !== '' ? $fbName : 'Producto');
            if ($qty === 1) {
                $groups[] = [
                    'name'             => $truncateGroupName($baseLabel),
                    'select_count'     => 1,
                    'item_product_ids' => [$rid],
                ];
            } else {
                for ($i = 1; $i <= $qty; $i++) {
                    $groups[] = [
                        'name'             => $truncateGroupName($baseLabel, " ({$i}/{$qty})"),
                        'select_count'     => 1,
                        'item_product_ids' => [$rid],
                    ];
                }
            }
        }

        return empty($groups) ? null : $groups;
    }
}

if (!function_exists('rrbbSyncComboToPizzalog')) {
    /**
     * Crea o actualiza un combo de `carta_combos` en Pizzalog (categoría "Combos").
     * Mantiene show_online = true y refleja la disponibilidad real en is_available y show_in_salon.
     */
    function rrbbSyncComboToPizzalog(
        PDO $pdo,
        ?array $config,
        array $comboRow,
        ?array $catalogCtx = null,
        ?array &$cachedCats = null,
        ?array &$cachedProds = null
    ): array {
        $plCfg = rrbbGetPizzalogConfig($config);
        if (!$plCfg['is_ready']) {
            return ['ok' => false, 'skipped' => true, 'reason' => 'not_configured'];
        }

        $comboId = (int)($comboRow['id'] ?? 0);
        $name    = trim((string)($comboRow['name'] ?? ''));
        if ($comboId <= 0 || $name === '') {
            return ['ok' => false, 'error' => 'Combo inválido para sincronizar.'];
        }

        $catalogCtx = $catalogCtx ?? rrbbBuildCombosPizzalogCatalogContext($pdo);
        $pkg        = rrbbResolveComboForPizzalog($pdo, $comboRow, $catalogCtx);

        $comboMap   = rrbbPizzalogGetComboMap($pdo);
        $productMap = rrbbPizzalogGetProductMap($pdo);
        $remoteId   = isset($comboMap[(string)$comboId]) ? (int)$comboMap[(string)$comboId] : 0;

        $plCatId = rrbbPizzalogResolveCategoryId($plCfg, 'Combos', $cachedCats);

        if ($remoteId <= 0) {
            if ($cachedProds === null) {
                $pRes = rrbbPizzalogAuthedRequest($plCfg, 'GET', '/products');
                if (!$pRes['ok']) {
                    return ['ok' => false, 'error' => 'No se pudo leer catálogo de Pizzalog: ' . ($pRes['error'] ?: 'HTTP ' . $pRes['code'])];
                }
                $cachedProds = $pRes['data']['products'] ?? $pRes['data']['data']['products'] ?? [];
                if (!is_array($cachedProds)) $cachedProds = [];
            }

            $claimedProductIds = [];
            foreach ($productMap as $mappedPid) {
                $mpid = (int)$mappedPid;
                if ($mpid > 0) $claimedProductIds[$mpid] = true;
            }

            $normTarget = rrbbPizzalogNormName($name);
            $fallbackMatchId = 0;
            foreach ($cachedProds as $rp) {
                if (!is_array($rp)) continue;
                $rid = (int)($rp['id'] ?? 0);
                if ($rid <= 0 || isset($claimedProductIds[$rid])) continue;
                if (isset($rp['is_active']) && (int)$rp['is_active'] === 0) continue;
                if (rrbbPizzalogNormName((string)($rp['name'] ?? '')) !== $normTarget) continue;

                $isComboMatch = !empty($rp['is_combo']) || ($plCatId !== null && (int)($rp['category_id'] ?? 0) === $plCatId);
                if ($isComboMatch) {
                    $remoteId = $rid;
                    break;
                }
                if ($fallbackMatchId <= 0) {
                    $fallbackMatchId = $rid;
                }
            }
            if ($remoteId <= 0 && $fallbackMatchId > 0) {
                $remoteId = $fallbackMatchId;
            }
        }

        $isAvailable = (bool)$pkg['is_available'];
        $body = [
            'name'          => $name,
            'description'   => (string)$pkg['description'],
            'price'         => round((float)$pkg['price'], 2),
            'category_id'   => $plCatId,
            'image_url'     => $pkg['image_url'],
            'ingredients'   => [],
            'is_combinable' => false,
            'show_online'   => true,
            'show_in_salon' => $isAvailable,
            'is_available'  => $isAvailable,
            'is_secret'     => false,
            'is_vegan_opt'  => false,
            'badge_text'    => (string)$pkg['badge_text'],
        ];

        $action = '';
        if ($remoteId > 0) {
            $res = rrbbPizzalogAuthedRequest($plCfg, 'PUT', '/products/' . $remoteId, $body);
            $updated = $res['data']['product'] ?? $res['data']['data']['product'] ?? null;
            $isDeletedRemotely = ($res['code'] === 404)
                || ($res['ok'] && is_array($updated) && isset($updated['is_active']) && (int)$updated['is_active'] === 0);
            if ($isDeletedRemotely) {
                $remoteId = 0;
            } elseif (!$res['ok']) {
                return ['ok' => false, 'error' => 'Error actualizando combo en Pizzalog: ' . ($res['error'] ?: 'HTTP ' . $res['code'])];
            } else {
                $action = 'updated';
            }
        }

        if ($remoteId <= 0) {
            $res = rrbbPizzalogAuthedRequest($plCfg, 'POST', '/products', $body);
            if (!$res['ok']) {
                return ['ok' => false, 'error' => 'Error creando combo en Pizzalog: ' . ($res['error'] ?: 'HTTP ' . $res['code'])];
            }
            $created  = $res['data']['product'] ?? $res['data']['data']['product'] ?? [];
            $remoteId = (int)($created['id'] ?? 0);
            $action   = 'created';
        }

        if ($remoteId > 0) {
            $comboMap[(string)$comboId] = $remoteId;
            rrbbPizzalogSaveComboMap($pdo, $comboMap);

            if (is_array($cachedProds)) {
                $foundInCache = false;
                foreach ($cachedProds as &$cp) {
                    if ((int)($cp['id'] ?? 0) === $remoteId) {
                        $cp['name']        = $name;
                        $cp['is_active']   = 1;
                        $cp['category_id'] = $plCatId;
                        $foundInCache = true;
                        break;
                    }
                }
                unset($cp);
                if (!$foundInCache) {
                    $cachedProds[] = [
                        'id'          => $remoteId,
                        'name'        => $name,
                        'is_active'   => 1,
                        'category_id' => $plCatId,
                        'is_combo'    => 0,
                    ];
                }
            }
        }

        $groupsSynced = false;
        if ($remoteId > 0) {
            if ($cachedProds === null) {
                $pRes = rrbbPizzalogAuthedRequest($plCfg, 'GET', '/products');
                if ($pRes['ok']) {
                    $cachedProds = $pRes['data']['products'] ?? $pRes['data']['data']['products'] ?? [];
                    if (!is_array($cachedProds)) $cachedProds = [];
                }
            }
            if (is_array($cachedProds)) {
                $groups = rrbbBuildPizzalogComboGroups(
                    $pkg['components'],
                    $productMap,
                    $cachedProds,
                    $remoteId,
                    $catalogCtx['all_items_meta'] ?? []
                );
                if (is_array($groups) && !empty($groups)) {
                    $gRes = rrbbPizzalogAuthedRequest($plCfg, 'PUT', '/products/' . $remoteId . '/combo', [
                        'groups' => $groups,
                    ]);
                    if ($gRes['ok']) {
                        $groupsSynced = true;
                        foreach ($cachedProds as &$cp) {
                            if ((int)($cp['id'] ?? 0) === $remoteId) {
                                $cp['is_combo'] = 1;
                                break;
                            }
                        }
                        unset($cp);
                    } else {
                        error_log('pizzalog combo groups sync #' . $comboId . ': ' . ($gRes['error'] ?: 'HTTP ' . $gRes['code']));
                    }
                }
            }
        }

        return [
            'ok'            => true,
            'action'        => $action,
            'pizzalog_id'   => $remoteId,
            'is_available'  => $isAvailable,
            'groups_synced' => $groupsSynced,
        ];
    }
}

if (!function_exists('rrbbSyncComboByIdToPizzalog')) {
    function rrbbSyncComboByIdToPizzalog(
        PDO $pdo,
        ?array $config,
        int $comboId,
        ?array &$cachedCats = null,
        ?array &$cachedProds = null
    ): array {
        $plCfg = rrbbGetPizzalogConfig($config);
        if (!$plCfg['is_ready']) {
            return ['ok' => false, 'skipped' => true, 'reason' => 'not_configured'];
        }
        if (!function_exists('rrbbGetComboById')) {
            require_once __DIR__ . '/_combos_helpers.php';
        }
        $row = rrbbGetComboById($pdo, $comboId);
        if (!is_array($row)) {
            return ['ok' => false, 'error' => 'Combo no encontrado para sincronizar.'];
        }
        return rrbbSyncComboToPizzalog($pdo, $config, $row, null, $cachedCats, $cachedProds);
    }
}

if (!function_exists('rrbbDeleteComboFromPizzalog')) {
    function rrbbDeleteComboFromPizzalog(PDO $pdo, ?array $config, int $comboId): array {
        $plCfg = rrbbGetPizzalogConfig($config);
        if (!$plCfg['is_ready']) {
            return ['ok' => false, 'skipped' => true, 'reason' => 'not_configured'];
        }
        $map = rrbbPizzalogGetComboMap($pdo);
        $remoteId = (int)($map[(string)$comboId] ?? 0);
        if ($remoteId <= 0) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'not_linked'];
        }

        $res = rrbbPizzalogAuthedRequest($plCfg, 'DELETE', '/products/' . $remoteId);
        if ($res['ok'] || $res['code'] === 404) {
            unset($map[(string)$comboId]);
            rrbbPizzalogSaveComboMap($pdo, $map);
            return ['ok' => true, 'action' => 'deleted', 'pizzalog_id' => $remoteId];
        }
        return ['ok' => false, 'error' => 'Error eliminando combo en Pizzalog: ' . ($res['error'] ?: 'HTTP ' . $res['code'])];
    }
}

if (!function_exists('rrbbSyncAllCombosToPizzalog')) {
    function rrbbSyncAllCombosToPizzalog(
        PDO $pdo,
        ?array $config,
        ?array &$cachedCats = null,
        ?array &$cachedProds = null
    ): array {
        $plCfg = rrbbGetPizzalogConfig($config);
        if (!$plCfg['is_ready']) {
            return ['ok' => false, 'skipped' => true, 'reason' => 'not_configured', 'created' => 0, 'updated' => 0, 'failed' => 0, 'total' => 0];
        }
        if (!function_exists('rrbbListCombos')) {
            require_once __DIR__ . '/_combos_helpers.php';
        }
        $combos = rrbbListCombos($pdo);
        if (empty($combos)) {
            return ['ok' => true, 'skipped' => false, 'created' => 0, 'updated' => 0, 'failed' => 0, 'total' => 0];
        }

        $catalogCtx = rrbbBuildCombosPizzalogCatalogContext($pdo);
        $created = 0; $updated = 0; $failed = 0;
        foreach ($combos as $row) {
            $res = rrbbSyncComboToPizzalog($pdo, $config, $row, $catalogCtx, $cachedCats, $cachedProds);
            if (!empty($res['skipped'])) continue;
            if (!empty($res['ok'])) {
                if (($res['action'] ?? '') === 'created') $created++; else $updated++;
            } else {
                $failed++;
            }
        }
        return [
            'ok'      => ($failed === 0),
            'skipped' => false,
            'created' => $created,
            'updated' => $updated,
            'failed'  => $failed,
            'total'   => count($combos),
        ];
    }
}

if (!function_exists('rrbbSyncCombosAffectedByItemsToPizzalog')) {
    /**
     * Sincroniza únicamente los combos afectados por cambios en los ítems/categorías indicados.
     * Evita llamadas HTTP innecesarias cuando ningún combo depende de los ítems modificados.
     */
    function rrbbSyncCombosAffectedByItemsToPizzalog(
        PDO $pdo,
        ?array $config,
        array $itemIds,
        bool $includeWeekly = false,
        array $extraCategoryIds = [],
        ?array &$cachedCats = null,
        ?array &$cachedProds = null
    ): array {
        $plCfg = rrbbGetPizzalogConfig($config);
        if (!$plCfg['is_ready']) {
            return ['ok' => false, 'skipped' => true, 'reason' => 'not_configured', 'created' => 0, 'updated' => 0, 'failed' => 0, 'total' => 0];
        }
        if (!function_exists('rrbbListCombos')) {
            require_once __DIR__ . '/_combos_helpers.php';
        }
        $combos = rrbbListCombos($pdo);
        if (empty($combos)) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'no_combos', 'created' => 0, 'updated' => 0, 'failed' => 0, 'total' => 0];
        }

        $normItemIds = [];
        foreach ($itemIds as $iid) {
            $n = (int)$iid;
            if ($n > 0) $normItemIds[$n] = true;
        }
        $affectedCatIds = [];
        foreach ($extraCategoryIds as $cid) {
            $n = (int)$cid;
            if ($n > 0) $affectedCatIds[$n] = true;
        }

        if (!empty($normItemIds)) {
            try {
                $idsList = array_keys($normItemIds);
                $ph = implode(',', array_fill(0, count($idsList), '?'));
                $st = $pdo->prepare("SELECT category_id FROM menu_items WHERE id IN ({$ph})");
                $st->execute($idsList);
                foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $catIdVal) {
                    $cInt = (int)$catIdVal;
                    if ($cInt > 0) $affectedCatIds[$cInt] = true;
                }
            } catch (Throwable $e) {
                // Continuar con $extraCategoryIds si la consulta falla
            }
        }

        $affected = [];
        foreach ($combos as $row) {
            $rawItems = rrbbNormalizeComboItemsPayload($row['items_json'] ?? '[]');
            $hit = false;

            if ($includeWeekly && !empty($row['auto_sync_weekly'])) {
                $hit = true;
            }
            if (!$hit) {
                foreach ($rawItems as $slot) {
                    $role = (string)($slot['role'] ?? 'fixed');
                    if ($includeWeekly && $role === 'weekly_pizza') {
                        $hit = true;
                        break;
                    }
                    if ($role === 'category_choice') {
                        $slotCatId = (int)($slot['category_id'] ?? 0);
                        if ($slotCatId > 0 && isset($affectedCatIds[$slotCatId])) {
                            $allowed = is_array($slot['allowed_item_ids'] ?? null) ? array_map('intval', $slot['allowed_item_ids']) : [];
                            if (empty($allowed)) {
                                $hit = true;
                                break;
                            }
                            foreach ($allowed as $aid) {
                                if (isset($normItemIds[$aid])) {
                                    $hit = true;
                                    break 2;
                                }
                            }
                        }
                        continue;
                    }
                    $slotItemId = (int)($slot['item_id'] ?? 0);
                    if ($slotItemId > 0 && isset($normItemIds[$slotItemId])) {
                        $hit = true;
                        break;
                    }
                }
            }

            if ($hit) {
                $affected[] = $row;
            }
        }

        if (empty($affected)) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'none_affected', 'created' => 0, 'updated' => 0, 'failed' => 0, 'total' => 0];
        }

        $catalogCtx = rrbbBuildCombosPizzalogCatalogContext($pdo);
        $created = 0; $updated = 0; $failed = 0;
        foreach ($affected as $row) {
            $res = rrbbSyncComboToPizzalog($pdo, $config, $row, $catalogCtx, $cachedCats, $cachedProds);
            if (!empty($res['skipped'])) continue;
            if (!empty($res['ok'])) {
                if (($res['action'] ?? '') === 'created') $created++; else $updated++;
            } else {
                $failed++;
            }
        }
        return [
            'ok'      => ($failed === 0),
            'skipped' => false,
            'created' => $created,
            'updated' => $updated,
            'failed'  => $failed,
            'total'   => count($affected),
        ];
    }
}

