<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once RRBB_ROOT . '/migrations/migrate.php';
require_once RRBB_ROOT . '/_visibility.php';
require_once RRBB_ROOT . '/_combos_helpers.php';

rrbb_test_assert(
    in_array('sqlite', PDO::getAvailableDrivers(), true),
    'SQLite PDO driver is required for isolated calendar visibility tests'
);

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// Base schema WITHOUT visible_from/visible_until so migration 008 adds them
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

// 1. Migration 008 applies cleanly & is idempotent
rrbb_test_assert_equals(false, rrbbHasMenuVisibleDatesColumns($pdo), 'Columns must not exist before migration 008');
$m1 = rrbbRunMigrations($pdo, ['dry_run' => false]);
rrbb_test_assert(in_array('008_add_menu_item_visible_dates', $m1['applied'], true), 'Migration 008_add_menu_item_visible_dates must be applied');
rrbb_test_assert_equals(true, rrbbHasMenuVisibleDatesColumns($pdo), 'visible_from and visible_until must exist after migration 008');
$m2 = rrbbRunMigrations($pdo, ['dry_run' => false]);
rrbb_test_assert_equals([], $m2['applied'], 'Second migration run must be idempotent');

// 2. Date normalization helper
rrbb_test_assert_equals('2026-12-24', rrbbNormalizeVisibleDate('2026-12-24'), 'Valid YYYY-MM-DD must be preserved');
rrbb_test_assert_equals('2026-12-24', rrbbNormalizeVisibleDate(' 2026-12-24 '), 'Trimmed valid date must be preserved');
rrbb_test_assert_equals(null, rrbbNormalizeVisibleDate(''), 'Empty string must normalize to null');
rrbb_test_assert_equals(null, rrbbNormalizeVisibleDate('0000-00-00'), 'Zero date must normalize to null');
rrbb_test_assert_equals(null, rrbbNormalizeVisibleDate('2026-02-30'), 'Nonexistent calendar date must return null');
rrbb_test_assert_equals(null, rrbbNormalizeVisibleDate('24/12/2026'), 'Non-ISO format must return null');

// 3. Thu-Sun date range: 2026-12-24 (Jue) .. 2026-12-27 (Dom)
$thuSunItem = [
    'visible_from'  => '2026-12-24',
    'visible_until' => '2026-12-27',
    'visible_days'  => null,
];
rrbb_test_assert_equals(false, isItemVisibleNow($thuSunItem, 'Miércoles', '21:00:00', '2026-12-23'), 'Wednesday before range must be hidden');
rrbb_test_assert_equals(true,  isItemVisibleNow($thuSunItem, 'Jueves',    '20:00:00', '2026-12-24'), 'Thursday start date must be visible');
rrbb_test_assert_equals(true,  isItemVisibleNow($thuSunItem, 'Viernes',   '21:30:00', '2026-12-25'), 'Friday inside range must be visible');
rrbb_test_assert_equals(true,  isItemVisibleNow($thuSunItem, 'Sábado',    '22:00:00', '2026-12-26'), 'Saturday inside range must be visible');
rrbb_test_assert_equals(true,  isItemVisibleNow($thuSunItem, 'Domingo',   '23:59:00', '2026-12-27'), 'Sunday end date must be visible');
rrbb_test_assert_equals(false, isItemVisibleNow($thuSunItem, 'Lunes',     '12:00:00', '2026-12-28'), 'Monday after range must auto-hide');

// 4. Midnight-crossing schedule on Sunday night (20:00 -> 00:30) with visible_until = Sunday 2026-12-27
$midnightItem = [
    'visible_from'  => '2026-12-24',
    'visible_until' => '2026-12-27',
    'visible_days'  => json_encode([
        ['days' => ['Jueves', 'Viernes', 'Sábado', 'Domingo'], 'start' => '20:00', 'end' => '00:30'],
    ], JSON_UNESCAPED_UNICODE),
];
rrbb_test_assert_equals(true,  isItemVisibleNow($midnightItem, 'Lunes', '00:15:00', '2026-12-28'), 'Monday 00:15 continuation of Sunday night shift must stay visible');
rrbb_test_assert_equals(false, isItemVisibleNow($midnightItem, 'Lunes', '00:45:00', '2026-12-28'), 'Monday 00:45 past shift end must hide');
rrbb_test_assert_equals(false, isItemVisibleNow($midnightItem, 'Lunes', '21:00:00', '2026-12-28'), 'Monday 21:00 after visible_until must hide');
rrbb_test_assert_equals(false, isItemVisibleNow($midnightItem, 'Jueves', '00:15:00', '2026-12-24'), 'Thursday 00:15 before start date must hide (Wed was outside window)');

// 5. Open-ended & inverted ranges
$onlyFrom = ['visible_from' => '2026-12-24', 'visible_until' => null, 'visible_days' => null];
rrbb_test_assert_equals(false, isItemVisibleNow($onlyFrom, 'Miércoles', '21:00:00', '2026-12-23'), 'Open-ended from must hide before start');
rrbb_test_assert_equals(true,  isItemVisibleNow($onlyFrom, 'Martes',    '21:00:00', '2027-01-12'), 'Open-ended from must stay visible after start');

$onlyUntil = ['visible_from' => null, 'visible_until' => '2026-12-27', 'visible_days' => null];
rrbb_test_assert_equals(true,  isItemVisibleNow($onlyUntil, 'Lunes', '21:00:00', '2026-12-01'), 'Open-ended until must be visible before end');
rrbb_test_assert_equals(false, isItemVisibleNow($onlyUntil, 'Lunes', '21:00:00', '2026-12-28'), 'Open-ended until must hide after end');

$inverted = ['visible_from' => '2026-12-27', 'visible_until' => '2026-12-24', 'visible_days' => null];
rrbb_test_assert_equals(false, isItemVisibleNow($inverted, 'Viernes', '21:00:00', '2026-12-25'), 'Inverted range must always be hidden');

// 6. rrbbGetItemDateWindowStatus() states & Spanish labels
$stAlways = rrbbGetItemDateWindowStatus([], '2026-12-24');
rrbb_test_assert_equals('always', $stAlways['state'], 'No dates must report always');
rrbb_test_assert_equals(false, $stAlways['has_window'], 'No dates must set has_window=false');

$stSched = rrbbGetItemDateWindowStatus($thuSunItem, '2026-12-22');
rrbb_test_assert_equals('scheduled', $stSched['state'], 'Future range must report scheduled');
rrbb_test_assert(strpos($stSched['badge_text'], 'Programado:') === 0, 'Scheduled badge must start with Programado:');
rrbb_test_assert(strpos($stSched['short_range'], 'Jue 24/12') !== false, 'Short range must include Jue 24/12');
rrbb_test_assert(strpos($stSched['short_range'], 'Dom 27/12') !== false, 'Short range must include Dom 27/12');

$stAct = rrbbGetItemDateWindowStatus($thuSunItem, '2026-12-25');
rrbb_test_assert_equals('active', $stAct['state'], 'Date inside range must report active');

$stExp = rrbbGetItemDateWindowStatus($thuSunItem, '2026-12-28');
rrbb_test_assert_equals('expired', $stExp['state'], 'Past range must report expired');
rrbb_test_assert(strpos($stExp['badge_text'], 'Vencido') === 0, 'Expired badge must start with Vencido');

$stInv = rrbbGetItemDateWindowStatus($inverted, '2026-12-25');
rrbb_test_assert_equals('invalid', $stInv['state'], 'Inverted range must report invalid');

// 7. Weekly pizza combo auto-rotation driven purely by visible_from / visible_until
$pdo->exec("INSERT INTO categories (id, name, display_order) VALUES (1, 'Pizzas', 1), (2, 'Bebidas', 2)");
$pdo->exec("
    INSERT INTO menu_items (id, name, price, category_id, image_url, description, is_visible, is_weekly_special, weekly_special_text, visible_from, visible_until, display_order)
    VALUES
      (1, 'Semana Navidad', 16000, 1, '/Uploads/nav.webp', 'Especial semana 1.', 1, 1, '¡Pizza de la semana!', '2026-12-24', '2026-12-27', 1),
      (2, 'Semana Año Nuevo', 18000, 1, '/Uploads/anu.webp', 'Especial semana 2.', 1, 1, '¡Pizza de la semana!', '2026-12-31', '2027-01-03', 2),
      (3, 'Birra Artesanal', 4000, 2, '/Uploads/birra.webp', 'Pinta IPA.', 1, 0, NULL, NULL, NULL, 1)
");

rrbbSaveCombosConfig($pdo, [
    'enabled'                  => true,
    'section_title'            => 'Combos',
    'default_discount_percent' => 10,
    'max_discount_percent'     => 35,
    'auto_hide_unavailable'    => true,
    'auto_rotate_weekly'       => true,
    'show_cart_suggestions'    => true,
    'price_rounding_step'      => 100,
]);

$saveCombo = rrbbSaveCombo($pdo, [
    'name'             => 'Combo Semana + Birra',
    'description'      => 'La pizza semanal con birra.',
    'discount_percent' => 10,
    'is_active'        => 1,
    'auto_sync_weekly' => 1,
    'items'            => [
        ['item_id' => 1, 'variant_id' => null, 'qty' => 1, 'role' => 'weekly_pizza'],
        ['item_id' => 3, 'variant_id' => null, 'qty' => 1, 'role' => 'fixed'],
    ],
]);
rrbb_test_assert(!empty($saveCombo['ok']), 'Saving weekly combo must succeed');
$comboId = (int)$saveCombo['id'];

// Week 1 active (Fri 2026-12-25) -> Semana Navidad (16000 + 4000 = 20000 -> 18000)
$snapW1 = rrbbLoadCartaCatalogSnapshot($pdo, 'Viernes', '21:00:00', '2026-12-25');
$resW1 = rrbbResolveActiveCartaCombos($pdo, $snapW1['categories'], $snapW1['items_by_cat'], $snapW1['variants_by_item'], 'Viernes', '21:00:00', false, '2026-12-25');
rrbb_test_assert_equals(1, count($resW1), 'Week 1 combo must be visible');
rrbb_test_assert(strpos($resW1[0]['items_summary'], 'Semana Navidad') !== false, 'Week 1 combo must resolve Semana Navidad');
rrbb_test_assert_equals(18000.0, $resW1[0]['combo_price'], 'Week 1 combo price must be 18000');

// Gap day between weeks (Tue 2026-12-29) -> neither weekly pizza active -> combo auto-hides & checkout rejects
$snapGap = rrbbLoadCartaCatalogSnapshot($pdo, 'Martes', '21:00:00', '2026-12-29');
$resGap = rrbbResolveActiveCartaCombos($pdo, $snapGap['categories'], $snapGap['items_by_cat'], $snapGap['variants_by_item'], 'Martes', '21:00:00', false, '2026-12-29');
rrbb_test_assert_equals(0, count($resGap), 'Combo must auto-hide during gap days between scheduled weekly pizzas');
$chkGap = rrbbResolveComboForCheckout($pdo, $comboId, 'Martes', '21:00:00', null, '2026-12-29');
rrbb_test_assert(empty($chkGap['ok']), 'Checkout must reject combo on gap day when weekly pizza is out of window');

// Week 2 active (Thu 2026-12-31) -> auto-rotates to Semana Año Nuevo (18000 + 4000 = 22000 -> 19800)
$snapW2 = rrbbLoadCartaCatalogSnapshot($pdo, 'Jueves', '21:00:00', '2026-12-31');
$resW2 = rrbbResolveActiveCartaCombos($pdo, $snapW2['categories'], $snapW2['items_by_cat'], $snapW2['variants_by_item'], 'Jueves', '21:00:00', false, '2026-12-31');
rrbb_test_assert_equals(1, count($resW2), 'Week 2 combo must be visible');
rrbb_test_assert(strpos($resW2[0]['items_summary'], 'Semana Año Nuevo') !== false, 'Week 2 combo must auto-rotate to Semana Año Nuevo');
rrbb_test_assert_equals(19800.0, $resW2[0]['combo_price'], 'Week 2 combo price must be 19800');
$chkW2 = rrbbResolveComboForCheckout($pdo, $comboId, 'Jueves', '21:00:00', null, '2026-12-31');
rrbb_test_assert(!empty($chkW2['ok']), 'Checkout must accept combo in Week 2');
rrbb_test_assert_equals(19800.0, $chkW2['combo']['combo_price'], 'Checkout must return Week 2 rotated price');

echo "10_product_calendar_visibility_test: OK\n";
