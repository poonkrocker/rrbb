<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once RRBB_ROOT . '/migrations/migrate.php';
require_once RRBB_ROOT . '/_pricing_helpers.php';

rrbb_test_assert(
    in_array('sqlite', PDO::getAvailableDrivers(), true),
    'SQLite PDO driver is required for isolated discount ribbon tests'
);

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// Base schema WITHOUT compare_at_price so migration 009 adds them
$pdo->exec('
    CREATE TABLE menu_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        price REAL NOT NULL DEFAULT 0,
        secondary_price REAL NULL,
        category_id INTEGER NOT NULL DEFAULT 1,
        image_url TEXT DEFAULT ""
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
$pdo->exec('CREATE TABLE store_orders (id INTEGER PRIMARY KEY AUTOINCREMENT, reference TEXT NOT NULL UNIQUE, status TEXT NOT NULL DEFAULT "pending")');
$pdo->exec('CREATE TABLE site_settings (setting_key TEXT PRIMARY KEY, setting_value TEXT NOT NULL)');

// 1. Migration 009 applies cleanly & is idempotent on both menu_items and menu_item_variants
rrbb_test_assert_equals(false, rrbbHasCompareAtPriceColumns($pdo), 'compare_at_price columns must not exist before migration 009');
$m1 = rrbbRunMigrations($pdo, ['dry_run' => false]);
rrbb_test_assert(in_array('009_add_menu_item_compare_price', $m1['applied'], true), 'Migration 009_add_menu_item_compare_price must be applied');
rrbb_test_assert_equals(true, rrbbHasCompareAtPriceColumns($pdo), 'compare_at_price columns must exist after migration 009');
$m2 = rrbbRunMigrations($pdo, ['dry_run' => false]);
rrbb_test_assert_equals([], $m2['applied'], 'Second migration run must be idempotent');

// 2. rrbbParseOptionalComparePrice
rrbb_test_assert_equals(['valid' => true, 'value' => null], rrbbParseOptionalComparePrice(null), 'null must parse as optional empty');
rrbb_test_assert_equals(['valid' => true, 'value' => null], rrbbParseOptionalComparePrice(''), 'empty string must parse as optional empty');
rrbb_test_assert_equals(['valid' => true, 'value' => null], rrbbParseOptionalComparePrice('   '), 'whitespace must parse as optional empty');
rrbb_test_assert_equals(['valid' => true, 'value' => 15000.0], rrbbParseOptionalComparePrice('15000'), 'integer string must parse');
rrbb_test_assert_equals(['valid' => true, 'value' => 15000.5], rrbbParseOptionalComparePrice('15000,50'), 'comma decimal must parse');
rrbb_test_assert_equals(false, rrbbParseOptionalComparePrice('abc')['valid'], 'non-numeric must fail');
rrbb_test_assert_equals(false, rrbbParseOptionalComparePrice('0')['valid'], 'zero must fail');
rrbb_test_assert_equals(false, rrbbParseOptionalComparePrice('-500')['valid'], 'negative must fail');

// 3. rrbbComputeDiscountMeta (exact parity with combo formula)
$d20 = rrbbComputeDiscountMeta(12000.0, 15000.0);
rrbb_test_assert_equals(true, $d20['has_discount'], '15000 -> 12000 must have discount');
rrbb_test_assert_equals(3000.0, $d20['savings'], 'Savings must be 3000');
rrbb_test_assert_equals(20, $d20['discount_percent'], 'Percent must be 20');
rrbb_test_assert_equals('-20% OFF', $d20['ribbon_text'], 'Ribbon text must be -20% OFF');

$dRound = rrbbComputeDiscountMeta(10000.0, 14999.0);
rrbb_test_assert_equals(33, $dRound['discount_percent'], 'Rounding must yield 33%');
rrbb_test_assert_equals('-33% OFF', $dRound['ribbon_text'], 'Ribbon text must be -33% OFF');

$dTiny = rrbbComputeDiscountMeta(9999.0, 10000.0);
rrbb_test_assert_equals(true, $dTiny['has_discount'], 'Tiny discount still shows strikethrough');
rrbb_test_assert_equals(0, $dTiny['discount_percent'], 'Tiny discount rounds to 0%');
rrbb_test_assert_equals('', $dTiny['ribbon_text'], '0% rounded discount must hide ribbon');

$dEqual = rrbbComputeDiscountMeta(12000.0, 12000.0);
rrbb_test_assert_equals(false, $dEqual['has_discount'], 'Equal compare price must not discount');
$dLower = rrbbComputeDiscountMeta(12000.0, 10000.0);
rrbb_test_assert_equals(false, $dLower['has_discount'], 'Lower compare price must not discount');
$dNull = rrbbComputeDiscountMeta(12000.0, null);
rrbb_test_assert_equals(false, $dNull['has_discount'], 'Null compare price must not discount');

// 4. Variant inheritance and modal range summaries
$parentItem = ['id' => 10, 'price' => 20000, 'compare_at_price' => 25000];
$uniformVars = [
    ['id' => 1, 'name' => 'S', 'price' => 20000, 'compare_at_price' => null],
    ['id' => 2, 'name' => 'M', 'price' => 20000, 'compare_at_price' => null],
];
rrbb_test_assert_equals(25000.0, rrbbResolveVariantComparePrice($uniformVars[0], $parentItem, $uniformVars), 'Uniform variant must inherit parent compare_at_price');
$sumUniform = rrbbGetItemDiscountSummary($parentItem, $uniformVars);
rrbb_test_assert_equals('-20% OFF', $sumUniform['ribbon_text'], 'Uniform variants summary must be -20% OFF');

$diffPriceVars = [
    ['id' => 1, 'name' => 'Chica', 'price' => 15000, 'compare_at_price' => null],
    ['id' => 2, 'name' => 'Grande', 'price' => 20000, 'compare_at_price' => null],
];
rrbb_test_assert_equals(null, rrbbResolveVariantComparePrice($diffPriceVars[0], $parentItem, $diffPriceVars), 'Variant with different price must NOT inherit parent compare_at_price');

$explicitVars = [
    ['id' => 1, 'name' => 'A', 'price' => 20000, 'compare_at_price' => 25000],
    ['id' => 2, 'name' => 'B', 'price' => 20000, 'compare_at_price' => null],
];
rrbb_test_assert_equals(null, rrbbResolveVariantComparePrice($explicitVars[1], $parentItem, $explicitVars), 'When any variant defines compare_at_price, others must NOT inherit parent');

$modalVars = [
    ['id' => 1, 'name' => 'Op1', 'price' => 10000, 'compare_at_price' => 12500], // -20%
    ['id' => 2, 'name' => 'Op2', 'price' => 15000, 'compare_at_price' => 20000], // -25%
    ['id' => 3, 'name' => 'Op3', 'price' => 18000, 'compare_at_price' => null],  // no disc
    ['id' => 4, 'name' => 'Op4', 'price' => 20000, 'compare_at_price' => 25000], // -20%
];
$sumModal = rrbbGetItemDiscountSummary(['id' => 20, 'price' => 10000], $modalVars);
rrbb_test_assert_equals(true, $sumModal['is_range'], 'Mixed modal variants must set is_range=true');
rrbb_test_assert_equals(25, $sumModal['max_discount_percent'], 'Max discount percent must be 25');
rrbb_test_assert_equals('Hasta -25% OFF', $sumModal['ribbon_text'], 'Mixed modal ribbon must be Hasta -25% OFF');
rrbb_test_assert_equals(12500.0, $sumModal['compare_at_price'], 'Cheapest variant compare price must be 12500');

// 5. Render tests for _item_card.php
$renderCartaCard = static function (array $item, array $variants = []): string {
    $category                = ['name' => 'Pizzas'];
    $variants_by_item        = $variants ? [$item['id'] => $variants] : [];
    $available_extras        = [];
    $excluded_extras_by_item = [];
    $enable_extras           = false;
    $item_heading_tag        = 'h3';
    $__carta_card_idx        = 0;
    ob_start();
    include RRBB_ROOT . '/_item_card.php';
    return (string)ob_get_clean();
};

$simpleDiscHtml = $renderCartaCard([
    'id'               => 501,
    'name'             => 'Fugazzeta Promo',
    'description'      => 'Mucha cebolla.',
    'price'            => 12000,
    'compare_at_price' => 15000,
    'image_url'        => '',
]);
rrbb_test_assert(strpos($simpleDiscHtml, 'item-discount-ribbon') !== false && strpos($simpleDiscHtml, '-20% OFF') !== false, 'Simple discounted Carta card must render -20% OFF ribbon');
rrbb_test_assert(strpos($simpleDiscHtml, '<del class="price-compare"><span class="visually-hidden">Antes </span>$<span class="item-compare-price">15.000</span></del>') !== false, 'Simple discounted Carta card must render accessible <del> price');
rrbb_test_assert(strpos($simpleDiscHtml, 'is-sale-price') !== false, 'Simple discounted Carta card must mark sale price');
rrbb_test_assert(strpos($simpleDiscHtml, 'data-item-compare-price="15000"') !== false, 'Simple discounted Carta card must emit data-item-compare-price');

$plainHtml = $renderCartaCard([
    'id'               => 502,
    'name'             => 'Margherita Normal',
    'description'      => 'Clásica.',
    'price'            => 12000,
    'compare_at_price' => null,
    'image_url'        => '',
]);
rrbb_test_assert(strpos($plainHtml, 'item-discount-ribbon') === false, 'Non-discounted simple card must not render ribbon');
rrbb_test_assert(strpos($plainHtml, 'price-compare" hidden>') !== false, 'Non-discounted simple card must hide <del>');

$inlineMixHtml = $renderCartaCard(
    ['id' => 503, 'name' => 'Fuga Mix', 'description' => 'Variantes.', 'price' => 12000, 'image_url' => ''],
    [
        ['id' => 1, 'name' => 'Común', 'price' => 12000, 'compare_at_price' => null, 'description' => ''],
        ['id' => 2, 'name' => 'Azul',  'price' => 14000, 'compare_at_price' => 17500, 'description' => ''],
    ]
);
rrbb_test_assert(strpos($inlineMixHtml, 'class="item-discount-ribbon" hidden') !== false, 'Inline variant card with non-discounted default must emit hidden ribbon for dynamic switching');
rrbb_test_assert(strpos($inlineMixHtml, 'data-variant-compare-price="17500"') !== false, 'Discounted inline variant pill must expose data-variant-compare-price');

$modalCardHtml = $renderCartaCard(
    ['id' => 504, 'name' => 'Empanadas Pack', 'description' => 'Varias.', 'price' => 10000, 'image_url' => ''],
    $modalVars
);
rrbb_test_assert(strpos($modalCardHtml, 'Hasta -25% OFF') !== false, 'Modal variant card must render Hasta -25% OFF ribbon');
rrbb_test_assert(strpos($modalCardHtml, '12.500') !== false, 'Modal variant card must render cheapest compare price');

$comboBadgeHtml = $renderCartaCard([
    'id'                  => 505,
    'name'                => 'Pizza Nueva Promo',
    'description'         => 'Test coexistencia.',
    'price'               => 15000,
    'compare_at_price'    => 20000,
    'is_weekly_special'   => 1,
    'weekly_special_text' => '¡Nuevo!',
    'image_url'           => '',
]);
rrbb_test_assert(strpos($comboBadgeHtml, 'weekly-special-label') !== false, 'New badge must remain alongside discount ribbon');
rrbb_test_assert(strpos($comboBadgeHtml, '-25% OFF') !== false, 'Discount ribbon must coexist with ¡Nuevo! badge');

$weeklyPromoHtml = $renderCartaCard([
    'id'                  => 506,
    'name'                => 'Pizza de la Semana Promo',
    'description'         => 'Test coexistencia.',
    'price'               => 14000,
    'compare_at_price'    => 17500,
    'is_weekly_special'   => 1,
    'weekly_special_text' => '¡Pizza de la semana!',
    'image_url'           => '',
]);
rrbb_test_assert(strpos($weeklyPromoHtml, 'pizza-semana-ribbon') !== false, 'Pizza de la semana ribbon must coexist with discount ribbon');
rrbb_test_assert(strpos($weeklyPromoHtml, '-20% OFF') !== false, 'Discount ribbon must render on Pizza de la semana');

// 6. Render tests for _store_item_card.php
$renderStoreCard = static function (array $item, array $variants = []): string {
    $category               = ['name' => 'Tienda'];
    $variants_by_item       = $variants ? [$item['id'] => $variants] : [];
    $store_is_standalone    = true;
    $store_item_heading_tag = 'h3';
    $__store_card_idx       = 0;
    ob_start();
    include RRBB_ROOT . '/_store_item_card.php';
    return (string)ob_get_clean();
};

$storeAvailHtml = $renderStoreCard([
    'id'               => 601,
    'name'             => 'Remera Sale',
    'description'      => 'Algodón.',
    'price'            => 18000,
    'compare_at_price' => 24000,
    'secondary_price'  => 5,
    'image_url'        => '',
]);
rrbb_test_assert(strpos($storeAvailHtml, '-25% OFF') !== false, 'Available discounted store card must render -25% OFF ribbon');
rrbb_test_assert(strpos($storeAvailHtml, '24.000') !== false, 'Available discounted store card must render strikethrough price');

$storeSoldoutHtml = $renderStoreCard([
    'id'               => 602,
    'name'             => 'Remera Agotada',
    'description'      => 'Sin stock.',
    'price'            => 18000,
    'compare_at_price' => 24000,
    'secondary_price'  => 0,
    'image_url'        => '',
]);
rrbb_test_assert(strpos($storeSoldoutHtml, 'store-soldout-label') !== false, 'Soldout discounted store card must show Agotado');
rrbb_test_assert(strpos($storeSoldoutHtml, 'item-discount-ribbon') === false, 'Soldout discounted store card must NOT show discount ribbon');
rrbb_test_assert(strpos($storeSoldoutHtml, 'price-compare" hidden>') !== false, 'Soldout discounted store card must hide strikethrough price');

// 7. Render test for _home_carta_resumen.php
$categories          = [['id' => 1, 'name' => 'Pizzas']];
$items_by_category   = [
    1 => [
        [
            'id'                  => 4,
            'name'                => 'Margherita Promo Home',
            'description'         => 'Salsa y muzza.',
            'price'               => 12000,
            'compare_at_price'    => 15000,
            'is_weekly_special'   => 1,
            'weekly_special_text' => '¡Pizza de la semana!',
            'image_url'           => '',
        ],
    ],
];
$secret_category_ids = [];
$variants_by_item    = [];
$home_cfg            = ['carta' => ['featured_ids' => [4], 'new_limit' => 0]];
ob_start();
include RRBB_ROOT . '/_home_carta_resumen.php';
$homeHtml = (string)ob_get_clean();
rrbb_test_assert(strpos($homeHtml, 'home-card-discount-ribbon') !== false && strpos($homeHtml, '-20% OFF') !== false, 'Home summary card must render discount ribbon');
rrbb_test_assert(strpos($homeHtml, 'home-card-price-old') !== false && strpos($homeHtml, '15.000') !== false, 'Home summary card must render old strikethrough price');

// 8. Static wiring assertions in editor.php
$editorSrc = (string)file_get_contents(RRBB_ROOT . '/editor.php');
foreach ([
    'name="compare_at_price"',
    'name="variant_compare_prices[]"',
    'compare_prices[',
    'initPricePromoBox',
    'discount-preview-bar',
    'rrbbEnsureCompareAtPriceColumns',
    'rrbbParseOptionalComparePrice',
] as $needle) {
    rrbb_test_assert(strpos($editorSrc, $needle) !== false, "editor.php missing expected discount wiring: {$needle}");
}

echo "11_product_discount_ribbon_test: OK\n";
