<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once RRBB_ROOT . '/_combos_helpers.php';
require_once RRBB_ROOT . '/_pizzalog_sync.php';

$pickFreePort = static function (): int {
    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!$sock) {
        return 8893;
    }
    $name = stream_socket_get_name($sock, false);
    fclose($sock);
    if (is_string($name) && preg_match('/:(\d+)$/', $name, $m)) {
        return (int)$m[1];
    }
    return 8893;
};

$port      = $pickFreePort();
$tmpDir    = rtrim(sys_get_temp_dir(), '/\\');
$stateFile = $tmpDir . '/rrbb_mock_pl_state_' . getmypid() . '_' . $port . '.json';
$routerPhp = $tmpDir . '/rrbb_mock_pl_router_' . getmypid() . '_' . $port . '.php';
$logFile   = $tmpDir . '/rrbb_mock_pl_srv_' . getmypid() . '_' . $port . '.log';

$initState = [
    'next_cat_id'  => 10,
    'next_prod_id' => 100,
    'categories'   => [
        ['id' => 1, 'name' => 'Pizzas'],
        ['id' => 2, 'name' => 'Bebidas'],
    ],
    'products'     => [],
    'combos'       => [],
    'requests'     => [],
];
file_put_contents($stateFile, json_encode($initState, JSON_PRETTY_PRINT));

$routerCode = <<<'PHP'
<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');

$stateFile = getenv('MOCK_PL_STATE_FILE');
$state = json_decode((string)file_get_contents($stateFile), true) ?: [];
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$rawBody = (string)file_get_contents('php://input');
$body = $rawBody !== '' ? (json_decode($rawBody, true) ?: []) : [];

$state['requests'][] = ['method' => $method, 'path' => $path];

$save = static function (array $s) use ($stateFile): void {
    file_put_contents($stateFile, json_encode($s, JSON_UNESCAPED_UNICODE));
};

$fail = static function (int $code, string $msg) use ($save, &$state): void {
    $save($state);
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
};

if ($method === 'POST' && $path === '/auth/login') {
    $save($state);
    echo json_encode(['ok' => true, 'token' => 'mock-jwt-token']);
    exit;
}

if ($method === 'GET' && $path === '/categories') {
    $save($state);
    echo json_encode(['ok' => true, 'categories' => array_values($state['categories'])]);
    exit;
}

if ($method === 'POST' && $path === '/categories') {
    $name = trim((string)($body['name'] ?? ''));
    if ($name === '') $fail(422, 'El nombre de la categoría es obligatorio');
    $cat = ['id' => (int)$state['next_cat_id']++, 'name' => $name];
    $state['categories'][] = $cat;
    $save($state);
    http_response_code(201);
    echo json_encode(['ok' => true, 'category' => $cat]);
    exit;
}

if ($method === 'GET' && $path === '/products') {
    $save($state);
    echo json_encode(['ok' => true, 'products' => array_values($state['products'])]);
    exit;
}

if ($method === 'POST' && $path === '/products') {
    $name = trim((string)($body['name'] ?? ''));
    if ($name === '') $fail(422, 'El nombre es obligatorio');
    if (!isset($body['price']) || !is_numeric($body['price'])) $fail(422, 'Precio inválido');
    $badge = trim((string)($body['badge_text'] ?? ''));
    if (mb_strlen($badge, 'UTF-8') > 40) $fail(422, 'El badge no puede superar los 40 caracteres');

    $id = (int)$state['next_prod_id']++;
    $prod = [
        'id'            => $id,
        'name'          => $name,
        'description'   => (string)($body['description'] ?? ''),
        'price'         => (float)$body['price'],
        'category_id'   => $body['category_id'] ?? null,
        'image_url'     => $body['image_url'] ?? null,
        'is_active'     => 1,
        'is_combo'      => 0,
        'is_combinable' => !empty($body['is_combinable']) ? 1 : 0,
        'show_online'   => !empty($body['show_online']) ? 1 : 0,
        'show_in_salon' => !empty($body['show_in_salon']) ? 1 : 0,
        'is_available'  => !empty($body['is_available']) ? 1 : 0,
        'is_secret'     => !empty($body['is_secret']) ? 1 : 0,
        'is_vegan_opt'  => !empty($body['is_vegan_opt']) ? 1 : 0,
        'badge_text'    => $badge !== '' ? $badge : null,
    ];
    $state['products'][(string)$id] = $prod;
    $save($state);
    http_response_code(201);
    echo json_encode(['ok' => true, 'product' => $prod]);
    exit;
}

if (preg_match('#^/products/(\d+)$#', $path, $m)) {
    $id = (int)$m[1];
    $key = (string)$id;
    if (!isset($state['products'][$key])) $fail(404, 'Producto no encontrado');

    if ($method === 'PUT') {
        $name = trim((string)($body['name'] ?? ''));
        if ($name === '') $fail(422, 'El nombre es obligatorio');
        if (!isset($body['price']) || !is_numeric($body['price'])) $fail(422, 'Precio inválido');
        $badge = trim((string)($body['badge_text'] ?? ''));
        if (mb_strlen($badge, 'UTF-8') > 40) $fail(422, 'El badge no puede superar los 40 caracteres');

        $cur = $state['products'][$key];
        $cur['name']          = $name;
        $cur['description']   = (string)($body['description'] ?? '');
        $cur['price']         = (float)$body['price'];
        $cur['category_id']   = $body['category_id'] ?? null;
        $cur['image_url']     = $body['image_url'] ?? null;
        $cur['is_combinable'] = !empty($body['is_combinable']) ? 1 : 0;
        $cur['show_online']   = !empty($body['show_online']) ? 1 : 0;
        $cur['show_in_salon'] = !empty($body['show_in_salon']) ? 1 : 0;
        $cur['is_available']  = !empty($body['is_available']) ? 1 : 0;
        $cur['is_secret']     = !empty($body['is_secret']) ? 1 : 0;
        $cur['is_vegan_opt']  = !empty($body['is_vegan_opt']) ? 1 : 0;
        $cur['badge_text']    = $badge !== '' ? $badge : null;
        $state['products'][$key] = $cur;
        $save($state);
        echo json_encode(['ok' => true, 'product' => $cur]);
        exit;
    }

    if ($method === 'DELETE') {
        $state['products'][$key]['is_active'] = 0;
        $save($state);
        echo json_encode(['ok' => true, 'deleted' => true]);
        exit;
    }
}

if (preg_match('#^/products/(\d+)/availability$#', $path, $m) && $method === 'PUT') {
    $id = (int)$m[1];
    $key = (string)$id;
    if (!isset($state['products'][$key])) $fail(404, 'Producto no encontrado');
    $state['products'][$key]['is_available'] = !empty($body['is_available']) ? 1 : 0;
    $save($state);
    echo json_encode(['ok' => true, 'product' => $state['products'][$key]]);
    exit;
}

if (preg_match('#^/products/(\d+)/combo$#', $path, $m) && $method === 'PUT') {
    $id = (int)$m[1];
    $key = (string)$id;
    if (!isset($state['products'][$key])) $fail(404, 'Producto no encontrado');
    $rawGroups = $body['groups'] ?? null;
    if (!is_array($rawGroups)) $fail(422, 'Mandá el listado de grupos del combo');

    $groups = [];
    foreach ($rawGroups as $g) {
        $gName = trim((string)($g['name'] ?? ''));
        $count = (int)($g['select_count'] ?? 0);
        $items = array_values(array_unique(array_map('intval', (array)($g['item_product_ids'] ?? []))));
        if ($gName === '') $fail(422, 'Cada grupo del combo necesita un nombre');
        if ($count < 1) $fail(422, 'select_count >= 1');
        if (count($items) < $count) $fail(422, "En {$gName} pedís {$count} pero cargaste " . count($items));
        foreach ($items as $pid) {
            if ($pid === $id) $fail(422, 'Un combo no puede incluirse a sí mismo');
            if (!isset($state['products'][(string)$pid])) $fail(404, 'Opción inexistente en carta');
        }
        $groups[] = [
            'name' => mb_substr($gName, 0, 80, 'UTF-8'),
            'select_count' => $count,
            'item_product_ids' => $items,
        ];
    }
    $state['combos'][$key] = $groups;
    $state['products'][$key]['is_combo'] = empty($groups) ? 0 : 1;
    $save($state);
    echo json_encode(['ok' => true, 'groups' => $groups]);
    exit;
}

$fail(404, 'Endpoint mock no encontrado: ' . $method . ' ' . $path);
PHP;

file_put_contents($routerPhp, $routerCode);

$cmd = sprintf(
    'MOCK_PL_STATE_FILE=%s %s -S 127.0.0.1:%d %s',
    escapeshellarg($stateFile),
    escapeshellarg(PHP_BINARY),
    $port,
    escapeshellarg($routerPhp)
);

$proc = proc_open($cmd, [
    0 => ['file', '/dev/null', 'r'],
    1 => ['file', $logFile, 'w'],
    2 => ['file', $logFile, 'a'],
], $pipes);

if (!is_resource($proc)) {
    throw new RuntimeException('No se pudo iniciar el servidor mock de Pizzalog.');
}

$readState = static function () use ($stateFile): array {
    return json_decode((string)file_get_contents($stateFile), true) ?: [];
};

$resetRequests = static function () use ($stateFile, $readState): void {
    $s = $readState();
    $s['requests'] = [];
    file_put_contents($stateFile, json_encode($s, JSON_UNESCAPED_UNICODE));
};

try {
    $ready = false;
    for ($i = 0; $i < 50; $i++) {
        $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if (is_resource($fp)) {
            fclose($fp);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    rrbb_test_assert($ready, 'El servidor mock de Pizzalog no inició a tiempo');

    // Verificar guardia de RRBB_DISABLE_EXTERNAL_SYNC (loopback permitido, remoto bloqueado)
    $prevEnv = getenv('RRBB_DISABLE_EXTERNAL_SYNC');
    putenv('RRBB_DISABLE_EXTERNAL_SYNC=1');
    $remoteCfg = rrbbGetPizzalogConfig([
        'pizzalog' => ['api_url' => 'https://api.pizzalog.net', 'token' => 'abc'],
    ]);
    rrbb_test_assert($remoteCfg['is_ready'] === false, 'Host externo debe bloquearse cuando RRBB_DISABLE_EXTERNAL_SYNC=1');
    $loopCfg = rrbbGetPizzalogConfig([
        'pizzalog' => ['api_url' => "http://127.0.0.1:{$port}", 'token' => 'abc'],
    ]);
    rrbb_test_assert($loopCfg['is_ready'] === true, 'Host loopback debe permitirse con RRBB_DISABLE_EXTERNAL_SYNC=1');
    if ($prevEnv === false) {
        putenv('RRBB_DISABLE_EXTERNAL_SYNC');
    } else {
        putenv('RRBB_DISABLE_EXTERNAL_SYNC=' . $prevEnv);
    }

    $cfg = [
        'pizzalog' => [
            'api_url'       => "http://127.0.0.1:{$port}",
            'business_slug' => 'arrabbiata',
            'token'         => 'mock-static-token',
        ],
    ];

    // Setup SQLite en memoria
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT)");
    $pdo->exec("CREATE TABLE categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, display_order INTEGER NOT NULL DEFAULT 0)");
    $pdo->exec("CREATE TABLE menu_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        category_id INTEGER NOT NULL,
        name TEXT NOT NULL,
        description TEXT NULL,
        price REAL NOT NULL DEFAULT 0,
        image_url TEXT NULL,
        is_visible INTEGER NOT NULL DEFAULT 1,
        is_secret_menu INTEGER NOT NULL DEFAULT 0,
        is_weekly_special INTEGER NOT NULL DEFAULT 0,
        weekly_special_text TEXT NULL,
        has_vegan_option INTEGER NOT NULL DEFAULT 0,
        display_order INTEGER NOT NULL DEFAULT 0
    )");
    $pdo->exec("CREATE TABLE menu_item_variants (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        item_id INTEGER NOT NULL,
        name TEXT NOT NULL,
        price REAL NOT NULL DEFAULT 0,
        display_order INTEGER NOT NULL DEFAULT 0
    )");
    rrbbEnsureCombosSchema($pdo);
    rrbbSaveCombosConfig($pdo, rrbbCombosDefaultConfig());

    // Categorías y productos base
    $pdo->exec("INSERT INTO categories (id, name, display_order) VALUES (1, 'Pizzas', 1), (2, 'Bebidas', 2)");
    $pdo->exec("INSERT INTO menu_items (id, category_id, name, description, price, image_url, is_visible, display_order) VALUES
        (1, 1, 'Margherita', 'Salsa y mozzarella', 10000, '/Uploads/margherita.webp', 1, 1),
        (2, 1, 'Fugazzeta', 'Cebolla y queso', 12000, '/Uploads/fugazzeta.webp', 1, 2),
        (3, 2, 'Coca Cola 500ml', 'Bebida fría', 3000, '/Uploads/coca.webp', 1, 1),
        (4, 2, 'Agua 500ml', 'Sin gas', 2000, '/Uploads/agua.webp', 1, 2)
    ");

    // Sincronizar productos base al mock de Pizzalog
    $cachedCats = null;
    $cachedProds = null;
    foreach ([
        [1, 'Margherita', 'Salsa y mozzarella', 10000, 'Pizzas'],
        [2, 'Fugazzeta', 'Cebolla y queso', 12000, 'Pizzas'],
        [3, 'Coca Cola 500ml', 'Bebida fría', 3000, 'Bebidas'],
        [4, 'Agua 500ml', 'Sin gas', 2000, 'Bebidas'],
    ] as [$lid, $lname, $ldesc, $lprice, $lcat]) {
        $pRes = rrbbSyncItemToPizzalog($pdo, $cfg, [
            'id' => $lid, 'name' => $lname, 'description' => $ldesc, 'price' => $lprice, 'is_visible' => 1,
        ], $lcat, [], false, $cachedCats, $cachedProds);
        rrbb_test_assert(!empty($pRes['ok']), "Fallo sync producto base {$lname}");
    }

    // 1. Alta de combo fijo publicado con qty = 2 y badge largo (> 40 chars)
    $longBadge = str_repeat('Promo imperdible del finde ', 3);
    $save1 = rrbbSaveCombo($pdo, [
        'name'             => 'Combo Dúo Clásico',
        'description'      => 'Ideal para compartir',
        'badge_text'       => $longBadge,
        'discount_percent' => 10,
        'is_active'        => 1,
        'items'            => [
            ['item_id' => 1, 'qty' => 1, 'role' => 'fixed'],
            ['item_id' => 3, 'qty' => 2, 'role' => 'fixed'],
        ],
    ]);
    rrbb_test_assert(!empty($save1['ok']), 'Debe guardar Combo Dúo Clásico');
    $combo1Id = (int)$save1['id'];
    $sync1 = rrbbSyncComboByIdToPizzalog($pdo, $cfg, $combo1Id);
    rrbb_test_assert(!empty($sync1['ok']) && $sync1['action'] === 'created', 'Combo 1 debe crearse en Pizzalog');
    rrbb_test_assert($sync1['is_available'] === true, 'Combo 1 debe quedar disponible');
    rrbb_test_assert($sync1['groups_synced'] === true, 'Combo 1 debe sincronizar grupos nativos');

    $st1 = $readState();
    $combo1RemoteId = (int)$sync1['pizzalog_id'];
    $c1Map = rrbbPizzalogGetComboMap($pdo);
    rrbb_test_assert_equals($combo1RemoteId, (int)($c1Map[(string)$combo1Id] ?? 0), 'pizzalog_combo_map debe guardar el vínculo');
    $remoteC1 = $st1['products'][(string)$combo1RemoteId];
    rrbb_test_assert_equals(1, (int)$remoteC1['show_online'], 'show_online debe mantenerse en 1');
    rrbb_test_assert_equals(1, (int)$remoteC1['show_in_salon'], 'show_in_salon debe ser 1 cuando disponible');
    rrbb_test_assert_equals(1, (int)$remoteC1['is_available'], 'is_available debe ser 1 cuando disponible');
    rrbb_test_assert_equals(1, (int)$remoteC1['is_combo'], 'is_combo debe quedar en 1');
    rrbb_test_assert(mb_strlen((string)$remoteC1['badge_text'], 'UTF-8') <= 40, 'badge_text debe truncarse a 40 chars');
    // Precio lista: 10000 + 2*3000 = 16000; -10% = 14400
    rrbb_test_assert_equals(14400.0, (float)$remoteC1['price'], 'Precio combo 1 debe ser 14400');
    // qty=2 en Coca debe generar 2 grupos de select_count=1 + 1 grupo de Margherita = 3 grupos
    rrbb_test_assert_equals(3, count($st1['combos'][(string)$combo1RemoteId] ?? []), 'Combo 1 debe dividir qty=2 en grupos individuales');
    $combosCat = array_filter($st1['categories'], static fn($c) => ($c['name'] ?? '') === 'Combos');
    rrbb_test_assert(!empty($combosCat), 'Debe crearse la categoría Combos en Pizzalog');

    // 2. Alta de combo category_choice (Pizza a elección + bebida fija)
    $save2 = rrbbSaveCombo($pdo, [
        'name'             => 'Combo Elegí Tu Pizza',
        'description'      => 'Elegí la pizza que más te guste',
        'discount_percent' => 15,
        'is_active'        => 1,
        'items'            => [
            ['category_id' => 1, 'qty' => 1, 'role' => 'category_choice', 'label' => 'Tu pizza'],
            ['item_id' => 4, 'qty' => 1, 'role' => 'fixed'],
        ],
    ]);
    rrbb_test_assert(!empty($save2['ok']), 'Debe guardar Combo Elegí Tu Pizza');
    $combo2Id = (int)$save2['id'];
    $sync2 = rrbbSyncComboByIdToPizzalog($pdo, $cfg, $combo2Id);
    rrbb_test_assert(!empty($sync2['ok']) && $sync2['groups_synced'] === true, 'Combo 2 category_choice debe sincronizar grupos');
    $combo2RemoteId = (int)$sync2['pizzalog_id'];
    $st2 = $readState();
    $c2Groups = $st2['combos'][(string)$combo2RemoteId] ?? [];
    rrbb_test_assert_equals(2, count($c2Groups), 'Combo 2 debe tener 2 grupos');
    rrbb_test_assert_equals(2, count($c2Groups[0]['item_product_ids']), 'Grupo category_choice debe incluir ambas pizzas');

    // 3. Pausar combo 1 -> is_available = 0, show_in_salon = 0, show_online = 1, precio conservado
    rrbbToggleComboActive($pdo, $combo1Id, false);
    $sync3 = rrbbSyncComboByIdToPizzalog($pdo, $cfg, $combo1Id);
    rrbb_test_assert(!empty($sync3['ok']) && $sync3['is_available'] === false, 'Combo 1 pausado debe reportar no disponible');
    $st3 = $readState();
    $remoteC1 = $st3['products'][(string)$combo1RemoteId];
    rrbb_test_assert_equals(0, (int)$remoteC1['is_available'], 'is_available debe ser 0 al pausar');
    rrbb_test_assert_equals(0, (int)$remoteC1['show_in_salon'], 'show_in_salon debe ser 0 al pausar');
    rrbb_test_assert_equals(1, (int)$remoteC1['show_online'], 'show_online debe seguir en 1 al pausar');
    rrbb_test_assert((float)$remoteC1['price'] > 0, 'Debe conservar precio > 0 al pausar');

    // 4. Republicar combo 1 -> vuelve a disponible
    rrbbToggleComboActive($pdo, $combo1Id, true);
    $sync4 = rrbbSyncComboByIdToPizzalog($pdo, $cfg, $combo1Id);
    rrbb_test_assert(!empty($sync4['ok']) && $sync4['is_available'] === true, 'Combo 1 republicado debe volver a disponible');
    $st4 = $readState();
    rrbb_test_assert_equals(1, (int)$st4['products'][(string)$combo1RemoteId]['is_available'], 'is_available vuelve a 1');
    rrbb_test_assert_equals(1, (int)$st4['products'][(string)$combo1RemoteId]['show_in_salon'], 'show_in_salon vuelve a 1');

    // 5. Ocultar Coca Cola (id=3) -> solo combo 1 debe marcarse no disponible; combo 2 sigue disponible
    $pdo->exec("UPDATE menu_items SET is_visible = 0 WHERE id = 3");
    $resetRequests();
    $aff5 = rrbbSyncCombosAffectedByItemsToPizzalog($pdo, $cfg, [3], false, [2]);
    rrbb_test_assert_equals(1, (int)$aff5['total'], 'Solo combo 1 debe verse afectado al ocultar ítem 3');
    $st5 = $readState();
    rrbb_test_assert_equals(0, (int)$st5['products'][(string)$combo1RemoteId]['is_available'], 'Combo 1 debe quedar no disponible');
    rrbb_test_assert_equals(0, (int)$st5['products'][(string)$combo1RemoteId]['show_in_salon'], 'Combo 1 debe ocultarse de salón');
    rrbb_test_assert((float)$st5['products'][(string)$combo1RemoteId]['price'] > 0, 'Combo 1 debe conservar precio > 0');
    rrbb_test_assert_equals(1, (int)$st5['products'][(string)$combo2RemoteId]['is_available'], 'Combo 2 no afectado debe seguir disponible');

    // 6. Restaurar Coca Cola (id=3) -> combo 1 vuelve a disponible
    $pdo->exec("UPDATE menu_items SET is_visible = 1 WHERE id = 3");
    $aff6 = rrbbSyncCombosAffectedByItemsToPizzalog($pdo, $cfg, [3], false, [2]);
    rrbb_test_assert_equals(1, (int)$aff6['total'], 'Solo combo 1 debe resincronizarse al restaurar ítem 3');
    $st6 = $readState();
    rrbb_test_assert_equals(1, (int)$st6['products'][(string)$combo1RemoteId]['is_available'], 'Combo 1 debe volver a disponible');
    rrbb_test_assert_equals(1, (int)$st6['products'][(string)$combo1RemoteId]['show_in_salon'], 'Combo 1 debe volver a salón');

    // 7. Desactivar global enabled=false -> todos los combos pasan a no disponible; reactivar restaura
    rrbbSaveCombosConfig($pdo, array_merge(rrbbCombosDefaultConfig(), ['enabled' => false]));
    $allOff = rrbbSyncAllCombosToPizzalog($pdo, $cfg);
    rrbb_test_assert_equals(2, (int)$allOff['updated'], 'Ambos combos deben actualizarse al desactivar sección global');
    $st7a = $readState();
    rrbb_test_assert_equals(0, (int)$st7a['products'][(string)$combo1RemoteId]['is_available'], 'Combo 1 no disponible con enabled=false');
    rrbb_test_assert_equals(0, (int)$st7a['products'][(string)$combo2RemoteId]['is_available'], 'Combo 2 no disponible con enabled=false');

    rrbbSaveCombosConfig($pdo, array_merge(rrbbCombosDefaultConfig(), ['enabled' => true]));
    $allOn = rrbbSyncAllCombosToPizzalog($pdo, $cfg);
    rrbb_test_assert_equals(2, (int)$allOn['updated'], 'Ambos combos deben restaurarse al reactivar sección global');
    $st7b = $readState();
    rrbb_test_assert_equals(1, (int)$st7b['products'][(string)$combo1RemoteId]['is_available'], 'Combo 1 disponible con enabled=true');
    rrbb_test_assert_equals(1, (int)$st7b['products'][(string)$combo2RemoteId]['is_available'], 'Combo 2 disponible con enabled=true');

    // 8. Si el combo remoto fue borrado lógicamente (is_active=0), el siguiente sync lo recrea
    $stMut = $readState();
    $stMut['products'][(string)$combo1RemoteId]['is_active'] = 0;
    file_put_contents($stateFile, json_encode($stMut, JSON_UNESCAPED_UNICODE));
    $sync8 = rrbbSyncComboByIdToPizzalog($pdo, $cfg, $combo1Id);
    rrbb_test_assert(!empty($sync8['ok']) && $sync8['action'] === 'created', 'Combo borrado lógicamente debe recrearse');
    $newCombo1RemoteId = (int)$sync8['pizzalog_id'];
    rrbb_test_assert($newCombo1RemoteId !== $combo1RemoteId, 'Debe asignarse un nuevo ID remoto activo');
    $st8 = $readState();
    rrbb_test_assert_equals(1, (int)$st8['products'][(string)$newCombo1RemoteId]['is_active'], 'Nuevo producto debe estar activo');
    rrbb_test_assert_equals($newCombo1RemoteId, (int)(rrbbPizzalogGetComboMap($pdo)[(string)$combo1Id] ?? 0), 'Mapa debe actualizarse al nuevo ID');

    // 9. Eliminar combo -> DELETE en Pizzalog y limpieza de pizzalog_combo_map
    rrbbDeleteCombo($pdo, $combo2Id);
    $delRes = rrbbDeleteComboFromPizzalog($pdo, $cfg, $combo2Id);
    rrbb_test_assert(!empty($delRes['ok']) && $delRes['action'] === 'deleted', 'Debe eliminar combo en Pizzalog');
    $st9 = $readState();
    rrbb_test_assert_equals(0, (int)$st9['products'][(string)$combo2RemoteId]['is_active'], 'Combo 2 debe quedar is_active=0 en Pizzalog');
    rrbb_test_assert(!isset(rrbbPizzalogGetComboMap($pdo)[(string)$combo2Id]), 'Combo 2 debe quitarse de pizzalog_combo_map');

    echo "13_pizzalog_combo_sync_test: OK (9 escenarios verificados)\n";
} finally {
    $status = proc_get_status($proc);
    if (!empty($status['running']) && !empty($status['pid'])) {
        @exec('kill ' . (int)$status['pid'] . ' 2>/dev/null');
    }
    @proc_terminate($proc);
    @proc_close($proc);
    @unlink($stateFile);
    @unlink($routerPhp);
    @unlink($logFile);
}
