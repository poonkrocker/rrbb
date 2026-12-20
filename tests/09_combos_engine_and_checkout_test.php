<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once RRBB_ROOT . '/migrations/migrate.php';
require_once RRBB_ROOT . '/_combos_helpers.php';

rrbb_test_assert(
    in_array('sqlite', PDO::getAvailableDrivers(), true),
    'SQLite PDO driver is required for isolated combo engine tests'
);

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// Base minimal schema compatible with Carta + order_events + migrations 001..007
$pdo->exec('CREATE TABLE categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, display_order INTEGER NOT NULL DEFAULT 0)');
$pdo->exec('
    CREATE TABLE menu_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        price REAL NOT NULL DEFAULT 0,
        secondary_price REAL NULL,
        category_id INTEGER NOT NULL,
        image_url TEXT DEFAULT "",
        image_alt TEXT DEFAULT NULL,
        description TEXT DEFAULT "",
        is_visible INTEGER NOT NULL DEFAULT 1,
        has_vegan_option INTEGER NOT NULL DEFAULT 0,
        requires_pizza INTEGER NOT NULL DEFAULT 0,
        is_weekly_special INTEGER NOT NULL DEFAULT 0,
        weekly_special_text TEXT DEFAULT NULL,
        visible_start_time TEXT DEFAULT NULL,
        visible_end_time TEXT DEFAULT NULL,
        visible_days TEXT DEFAULT NULL,
        display_order INTEGER NOT NULL DEFAULT 0,
        required_selections INTEGER DEFAULT NULL,
        is_secret_menu INTEGER NOT NULL DEFAULT 0
    )
');
$pdo->exec('
    CREATE TABLE menu_item_variants (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        item_id INTEGER NOT NULL,
        name TEXT NOT NULL,
        description TEXT DEFAULT NULL,
        price REAL NOT NULL DEFAULT 0,
        display_order INTEGER NOT NULL DEFAULT 0
    )
');
$pdo->exec('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT NOT NULL)');
$pdo->exec('CREATE TABLE store_orders (id INTEGER PRIMARY KEY AUTOINCREMENT, reference TEXT NOT NULL UNIQUE, status TEXT NOT NULL DEFAULT "pending")');
$pdo->exec('
    CREATE TABLE order_events (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        created_at DATETIME NOT NULL,
        source VARCHAR(16) NOT NULL DEFAULT "carta",
        order_code VARCHAR(24) NULL,
        total REAL NULL,
        items_json TEXT NULL
    )
');

// 1. Migrations 001..007 + idempotency
$m1 = rrbbRunMigrations($pdo, ['dry_run' => false]);
rrbb_test_assert(in_array('007_create_carta_combos', $m1['applied'], true), 'Migration 007_create_carta_combos must be applied');
$m2 = rrbbRunMigrations($pdo, ['dry_run' => false]);
rrbb_test_assert_equals([], $m2['applied'], 'Second migration run must be idempotent');

$tblChk = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='carta_combos'")->fetchColumn();
rrbb_test_assert_equals('carta_combos', $tblChk, 'carta_combos table must exist');

// 2. Pricing helper tests (0%, 10%, 15%, rounding step $100, max clamp)
$p0 = rrbbComputeComboPricing(20000, 0, 100, 35);
rrbb_test_assert_equals(20000.0, $p0['combo_price'], '0% discount must keep original price');
rrbb_test_assert_equals(0.0, $p0['savings'], '0% discount savings must be 0');

$p10 = rrbbComputeComboPricing(20000, 10, 100, 35);
rrbb_test_assert_equals(18000.0, $p10['combo_price'], '10% off 20000 must be 18000');
rrbb_test_assert_equals(2000.0, $p10['savings'], '10% off 20000 savings must be 2000');
rrbb_test_assert_equals(10, $p10['effective_discount_percent'], 'Effective discount must be 10%');

$p15r = rrbbComputeComboPricing(17550, 15, 100, 35);
rrbb_test_assert_equals(14900.0, $p15r['combo_price'], '15% off 17550 rounded to 100 must be 14900');

$pClamp = rrbbComputeComboPricing(10000, 60, 100, 35);
rrbb_test_assert_equals(35.0, $pClamp['discount_percent'], 'Discount must clamp to max_discount_percent=35');
rrbb_test_assert_equals(6500.0, $pClamp['combo_price'], 'Clamped 35% off 10000 must be 6500');

// Seed catalog: Pizzas, Bebidas, Postres
$pdo->exec("INSERT INTO categories (id, name, display_order) VALUES (1, 'Pizzas', 1), (2, 'Bebidas', 2), (3, 'Postres', 3), (4, 'Tienda', 4)");
$pdo->exec("
    INSERT INTO menu_items (id, name, price, category_id, image_url, description, is_visible, is_weekly_special, weekly_special_text, display_order)
    VALUES
      (1, 'Margherita', 12000, 1, '/Uploads/marg.webp', 'Salsa de tomate, muzzarella y albahaca.', 1, 0, NULL, 1),
      (2, 'Especial', 14000, 1, '/Uploads/esp.webp', 'Jamón, morrón y aceitunas.', 1, 0, NULL, 2),
      (3, 'Semana Fugazzeta', 16000, 1, '/Uploads/sem1.webp', 'Pizza de la semana con cebolla asada.', 1, 1, '¡Pizza de la semana!', 3),
      (4, 'Semana Hongos', 18000, 1, '/Uploads/sem2.webp', 'Nueva pizza de la semana con hongos.', 1, 0, NULL, 4),
      (5, 'Birra Artesanal', 4000, 2, '/Uploads/birra.webp', 'Pinta IPA 500ml.', 1, 0, NULL, 1),
      (6, 'Tiramisú', 6000, 3, '/Uploads/tira.webp', 'Postre clásico italiano.', 1, 0, NULL, 1),
      (7, 'Remera Tienda', 25000, 4, '/Uploads/rem.webp', 'No debe entrar en combos de Carta.', 1, 0, NULL, 1)
");
$pdo->exec("INSERT INTO menu_item_variants (id, item_id, name, price, display_order) VALUES (10, 5, 'Pinta', 4000, 1), (11, 5, 'Lata', 3200, 2)");

// Seed order_events (recent Carta orders)
$recentDt = (new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Cordoba')))->modify('-3 days')->format('Y-m-d H:i:s');
$stmtOrd = $pdo->prepare("INSERT INTO order_events (created_at, source, order_code, total, items_json) VALUES (?, 'carta', ?, ?, ?)");
for ($i = 1; $i <= 4; $i++) {
    $stmtOrd->execute([
        $recentDt,
        'RB-TEST-' . $i,
        20000,
        json_encode([
            ['name' => 'Margherita', 'qty' => 1, 'price' => 12000],
            ['name' => 'Birra Artesanal — Pinta', 'qty' => 2, 'price' => 4000],
        ], JSON_UNESCAPED_UNICODE),
    ]);
}

// Config save/load
$savedCfg = rrbbSaveCombosConfig($pdo, [
    'enabled'                  => true,
    'section_title'            => 'Combos Prueba',
    'default_discount_percent' => 15,
    'max_discount_percent'     => 35,
    'auto_hide_unavailable'    => true,
    'auto_rotate_weekly'       => true,
    'show_cart_suggestions'    => true,
    'price_rounding_step'      => 100,
]);
rrbb_test_assert_equals(15.0, $savedCfg['default_discount_percent'], 'Config default discount must persist');

// 3. Create weekly auto-sync combo & verify live pricing + checkout validation
$saveWeekly = rrbbSaveCombo($pdo, [
    'name'             => 'Combo Semana + 2 Birras',
    'description'      => 'La pizza semanal con 2 pintas.',
    'badge_text'       => 'Edición Semana',
    'discount_percent' => 10,
    'is_active'        => 1,
    'auto_sync_weekly' => 1,
    'items'            => [
        ['item_id' => 3, 'variant_id' => null, 'qty' => 1, 'role' => 'weekly_pizza'],
        ['item_id' => 5, 'variant_id' => 10,   'qty' => 2, 'role' => 'fixed'],
    ],
]);
rrbb_test_assert(!empty($saveWeekly['ok']), 'Saving weekly combo must succeed');
$weeklyComboId = (int)$saveWeekly['id'];

$snap = rrbbLoadCartaCatalogSnapshot($pdo, 'Viernes', '21:00:00');
$resolved1 = rrbbResolveActiveCartaCombos($pdo, $snap['categories'], $snap['items_by_cat'], $snap['variants_by_item'], 'Viernes', '21:00:00', false);
rrbb_test_assert_equals(1, count($resolved1), 'Should resolve 1 active combo');
// 16000 + 2*4000 = 24000; 10% off = 21600
rrbb_test_assert_equals(24000.0, $resolved1[0]['original_price'], 'Initial weekly combo original price mismatch');
rrbb_test_assert_equals(21600.0, $resolved1[0]['combo_price'], 'Initial weekly combo discounted price mismatch');
rrbb_test_assert(strpos($resolved1[0]['items_summary'], 'Semana Fugazzeta') !== false, 'Weekly slot must initially resolve Semana Fugazzeta');

// 4. Auto-rotation when Pizza de la Semana changes to item 4 ('Semana Hongos', 18000)
$pdo->exec("UPDATE menu_items SET is_weekly_special = 0, weekly_special_text = NULL WHERE id = 3");
$pdo->exec("UPDATE menu_items SET is_weekly_special = 1, weekly_special_text = '¡Pizza de la semana!' WHERE id = 4");
$snap2 = rrbbLoadCartaCatalogSnapshot($pdo, 'Viernes', '21:00:00');
$resolved2 = rrbbResolveActiveCartaCombos($pdo, $snap2['categories'], $snap2['items_by_cat'], $snap2['variants_by_item'], 'Viernes', '21:00:00', false);
// 18000 + 2*4000 = 26000; 10% off = 23400
rrbb_test_assert_equals(26000.0, $resolved2[0]['original_price'], 'Rotated weekly combo original price must update automatically');
rrbb_test_assert_equals(23400.0, $resolved2[0]['combo_price'], 'Rotated weekly combo discounted price must update automatically');
rrbb_test_assert(strpos($resolved2[0]['items_summary'], 'Semana Hongos') !== false, 'Weekly slot must auto-rotate to Semana Hongos');

// Server-side checkout validation returns rotated discounted price
$chkOk = rrbbResolveComboForCheckout($pdo, $weeklyComboId, 'Viernes', '21:00:00');
rrbb_test_assert(!empty($chkOk['ok']), 'Checkout resolver must accept active available combo');
rrbb_test_assert_equals(23400.0, $chkOk['combo']['combo_price'], 'Checkout must use server-calculated discounted price');

// 5. Auto-hide when a component becomes hidden (is_visible = 0)
$pdo->exec("UPDATE menu_items SET is_visible = 0 WHERE id = 5");
$snap3 = rrbbLoadCartaCatalogSnapshot($pdo, 'Viernes', '21:00:00');
$publicAfterHide = rrbbResolveActiveCartaCombos($pdo, $snap3['categories'], $snap3['items_by_cat'], $snap3['variants_by_item'], 'Viernes', '21:00:00', false);
rrbb_test_assert_equals(0, count($publicAfterHide), 'Combo must auto-hide in public Carta when a component is hidden');

$adminAfterHide = rrbbResolveActiveCartaCombos($pdo, $snap3['categories'], $snap3['items_by_cat'], $snap3['variants_by_item'], 'Viernes', '21:00:00', true);
rrbb_test_assert_equals(1, count($adminAfterHide), 'Admin mode must still show hidden combo with warning');
rrbb_test_assert_equals(false, $adminAfterHide[0]['available'], 'Admin combo must be marked unavailable');
rrbb_test_assert(!empty($adminAfterHide[0]['unavailable_reasons']), 'Admin combo must include unavailable_reasons');

$chkFail = rrbbResolveComboForCheckout($pdo, $weeklyComboId, 'Viernes', '21:00:00');
rrbb_test_assert(empty($chkFail['ok']), 'Checkout must reject combo when a component is hidden');

// Restore item 5 visibility for generator tests
$pdo->exec("UPDATE menu_items SET is_visible = 1 WHERE id = 5");

// 6. Sales insights mining + Heuristic generator (use_ai = false)
$genRes = rrbbGenerateCombosWithDeepSeek($pdo, null, [
    'count'            => 3,
    'discount_percent' => 15,
    'goal'             => 'mixto',
    'use_ai'           => false,
]);
rrbb_test_assert(!empty($genRes['ok']), 'Heuristic combo generation must succeed');
rrbb_test_assert_equals('heuristico', $genRes['source'], 'Expected heuristico source when use_ai=false');
rrbb_test_assert_equals(4, $genRes['meta']['orders_analyzed'], 'Sales miner must count 4 recent order_events');
rrbb_test_assert(count($genRes['proposals']) >= 2, 'Generator must return at least 2 proposals');

// 7. DeepSeek JSON parser & validator (rejects fake IDs and <2 units, recalculates real prices)
$ctx = rrbbBuildComboGenerationContext($pdo);
$fakeAiJson = '```json
{
  "combos": [
    {
      "name": "Combo Fake Inventado",
      "description": "Producto que no existe",
      "discount_percent": 90,
      "items": [{"item_id": 9999, "qty": 2}]
    },
    {
      "name": "Combo Un Solo Item",
      "description": "No alcanza el mínimo de 2 unidades",
      "discount_percent": 10,
      "items": [{"item_id": 1, "qty": 1}]
    },
    {
      "name": "Combo Tienda Prohibido",
      "description": "No debe incluir productos de Tienda",
      "discount_percent": 10,
      "items": [{"item_id": 7, "qty": 1}, {"item_id": 1, "qty": 1}]
    },
    {
      "name": "Combo Clásico IA",
      "description": "Margherita + Tiramisú para dos.",
      "badge_text": "IA Top",
      "discount_percent": 95,
      "reason": "Sube el ticket agregando postre.",
      "items": [
        {"item_id": 1, "variant_id": null, "qty": 1, "role": "fixed"},
        {"item_id": 6, "variant_id": null, "qty": 1, "role": "fixed"}
      ]
    }
  ]
}
```';
$parsedAi = rrbbParseAndValidateAiCombos($fakeAiJson, $ctx, ['count' => 4, 'discount_percent' => 10]);
rrbb_test_assert_equals(1, count($parsedAi), 'Only valid Carta combo must survive validation');
rrbb_test_assert_equals('Combo Clásico IA', $parsedAi[0]['name'], 'Valid AI combo name mismatch');
// Margherita (12000) + Tiramisu (6000) = 18000; discount_percent=95 clamped to max 35% => 11700
rrbb_test_assert_equals(18000.0, $parsedAi[0]['original_price'], 'AI combo original price must come from DB');
rrbb_test_assert_equals(35.0, $parsedAi[0]['discount_percent'], 'AI combo discount must clamp to max_discount_percent');
rrbb_test_assert_equals(11700.0, $parsedAi[0]['combo_price'], 'AI combo final price must be calculated server-side');
rrbb_test_assert_equals('deepseek', $parsedAi[0]['source'], 'AI combo source must be deepseek');

// 8. DeepSeek model default & legacy alias migration
$dsDef = rrbbGetDeepSeekConfig([]);
rrbb_test_assert_equals('deepseek-flash', $dsDef['model'], 'Default DeepSeek model must be deepseek-flash');
rrbb_test_assert_equals('', $dsDef['migrated_from'], 'Default DeepSeek config must not set migrated_from');

$dsLeg = rrbbGetDeepSeekConfig(['deepseek_api_key' => 'sk-test', 'deepseek_model' => 'deepseek-chat']);
rrbb_test_assert_equals('deepseek-flash', $dsLeg['model'], 'Legacy deepseek-chat must auto-migrate to deepseek-flash');
rrbb_test_assert_equals('deepseek-chat', $dsLeg['migrated_from'], 'migrated_from must retain legacy alias name');

$dsPro = rrbbGetDeepSeekConfig(['deepseek_api_key' => 'sk-test', 'deepseek_model' => 'deepseek-v4-pro']);
rrbb_test_assert_equals('deepseek-v4-pro', $dsPro['model'], 'Explicit deepseek-v4-pro must be preserved');
rrbb_test_assert_equals('', $dsPro['migrated_from'], 'Explicit deepseek-v4-pro must not set migrated_from');

// 9. Tolerant JSON extractor with surrounding prose + Spanish keys + name fallback matching
$proseWrappedJson = "Acá tenés las propuestas ideales para tu pizzería:\n"
    . json_encode([
        'propuestas' => [[
            'nombre' => 'Combo Tiramisú y Birra',
            'discount_percent' => 10,
            'productos' => [
                ['nombre' => 'Margherita', 'cantidad' => 1],
                ['nombre' => 'Tiramisú', 'cantidad' => 1],
            ],
        ]],
    ], JSON_UNESCAPED_UNICODE)
    . "\n¡Espero que te sirvan!";
$extracted = rrbbExtractJsonFromLlmText($proseWrappedJson);
rrbb_test_assert(is_array($extracted) && isset($extracted['propuestas']), 'rrbbExtractJsonFromLlmText must extract JSON from prose');

$parsedEs = rrbbParseAndValidateAiCombos($proseWrappedJson, $ctx, ['count' => 4, 'discount_percent' => 10]);
rrbb_test_assert_equals(1, count($parsedEs), 'Spanish alias + name-fallback combo must validate cleanly');
rrbb_test_assert_equals('Combo Tiramisú y Birra', $parsedEs[0]['name'], 'Spanish nombre alias mismatch');
rrbb_test_assert_equals(18000.0, $parsedEs[0]['original_price'], 'Name-matched combo original price mismatch');

echo "09_combos_engine_and_checkout_test: OK\n";
