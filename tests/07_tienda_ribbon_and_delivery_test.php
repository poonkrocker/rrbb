<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once RRBB_ROOT . '/_mp_store_helpers.php';
require_once RRBB_ROOT . '/_shipping_helpers.php';

$cfg = rrbb_test_load_config();
$pdo = rrbb_test_pdo($cfg);

rrbb_test_assert(rrbbHasMenuNoDeliveryColumn($pdo), 'menu_items.no_delivery column must exist after migration 005');

// ── 1. Render checks for _store_item_card.php (featured ribbon c089edf + no_delivery bec75fe) ──
$renderCard = static function (array $item, array $category = ['name' => 'Tienda']): string {
    $variants_by_item        = [];
    $store_is_standalone     = true;
    $store_item_heading_tag  = 'h3';
    $__store_card_idx        = 0;
    ob_start();
    include RRBB_ROOT . '/_store_item_card.php';
    return (string)ob_get_clean();
};

$featuredAvailableHtml = $renderCard([
    'id'                  => 999001,
    'name'                => 'Buzo Arrabbiata Ribbon Test',
    'description'         => 'Edición limitada algodón.',
    'price'               => 35000,
    'secondary_price'     => 10,
    'image_url'           => 'https://arrabbiata.com.ar/Uploads/Img005.webp',
    'is_weekly_special'   => 1,
    'weekly_special_text' => '¡Destacado de la semana!',
    'no_delivery'         => 0,
]);
rrbb_test_assert(strpos($featuredAvailableHtml, 'is-pizza-semana') !== false, 'Featured store card must include is-pizza-semana class');
rrbb_test_assert(strpos($featuredAvailableHtml, 'pizza-semana-ribbon') !== false, 'Featured store card must render pizza-semana-ribbon');
rrbb_test_assert(strpos($featuredAvailableHtml, '¡Destacado de la semana!') !== false, 'Featured ribbon must show custom text');
rrbb_test_assert(strpos($featuredAvailableHtml, 'weekly-special-label') === false, 'Image overlay label must be hidden when featured ribbon is shown');
rrbb_test_assert(strpos($featuredAvailableHtml, 'data-no-delivery="false"') !== false, 'Physical item must have data-no-delivery="false"');

$featuredSoldoutHtml = $renderCard([
    'id'                  => 999002,
    'name'                => 'Buzo Agotado Test',
    'description'         => 'Agotado.',
    'price'               => 35000,
    'secondary_price'     => 0,
    'image_url'           => '',
    'is_weekly_special'   => 1,
    'weekly_special_text' => '¡Destacado!',
    'no_delivery'         => 0,
]);
rrbb_test_assert(strpos($featuredSoldoutHtml, 'store-soldout-label') !== false, 'Soldout item must render Agotado label');
rrbb_test_assert(strpos($featuredSoldoutHtml, 'pizza-semana-ribbon') === false, 'Soldout featured item must not render featured ribbon');

$noDelivHtml = $renderCard([
    'id'                => 999003,
    'name'              => 'Preventa Evento Fiesta',
    'description'       => 'Entrada anticipada.',
    'price'             => 15000,
    'secondary_price'   => null,
    'image_url'         => '',
    'is_weekly_special' => 0,
    'no_delivery'       => 1,
]);
rrbb_test_assert(strpos($noDelivHtml, 'data-no-delivery="true"') !== false, 'no_delivery item must emit data-no-delivery="true"');
rrbb_test_assert(strpos($noDelivHtml, 'store-nodelivery-note') !== false, 'no_delivery item must render pill note');
rrbb_test_assert(strpos($noDelivHtml, 'No requiere retiro ni envío') !== false, 'no_delivery item note copy missing');

// 1b. Full product detail payload, trigger button, explicit + Agregar handler, and native dialog markup
$longDesc = "Primera línea con detalle completo.\nSegunda línea con medidas, materiales y cuidado.\nTercera línea que supera el clamp visual de la tarjeta.";
$detailCardHtml = $renderCard([
    'id'                => 999004,
    'name'              => 'Camiseta Edición Limitada',
    'description'       => $longDesc,
    'price'             => 28000,
    'secondary_price'   => 3,
    'image_url'         => 'https://arrabbiata.com.ar/Uploads/Img005.webp',
    'is_weekly_special' => 0,
    'no_delivery'       => 0,
]);
rrbb_test_assert(strpos($detailCardHtml, 'store-detail-trigger') !== false, 'Store card must render .store-detail-trigger button');
rrbb_test_assert(strpos($detailCardHtml, 'incrementStoreCardItem(this.closest(\'.store-card\'));">+ Agregar</button>') !== false, '+ Agregar button must invoke incrementStoreCardItem explicitly');
rrbb_test_assert(preg_match('/data-store-product="([^"]+)"/', $detailCardHtml, $mProd) === 1, 'Store card must emit data-store-product attribute');
$decodedProd = json_decode(html_entity_decode($mProd[1], ENT_QUOTES, 'UTF-8'), true);
rrbb_test_assert(is_array($decodedProd), 'data-store-product must be valid JSON');
rrbb_test_assert_equals($longDesc, $decodedProd['description'] ?? null, 'data-store-product must preserve full untruncated description');
rrbb_test_assert_equals(3, $decodedProd['stockLeft'] ?? null, 'data-store-product must include stockLeft');

$storeCartSrc = (string)file_get_contents(RRBB_ROOT . '/_store_cart.php');
rrbb_test_assert(preg_match('/<dialog\s+id="storeProductDialog"[^>]*>/', $storeCartSrc, $mDlg) === 1, '_store_cart.php must define native <dialog id="storeProductDialog">');
rrbb_test_assert(strpos($mDlg[0], 'closedby="any"') !== false, 'storeProductDialog must declare closedby="any"');
rrbb_test_assert(strpos($mDlg[0], 'role="dialog"') === false, 'Native <dialog> must not duplicate role="dialog"');
rrbb_test_assert(strpos($mDlg[0], 'aria-modal') === false, 'Native <dialog> must not duplicate aria-modal');
rrbb_test_assert(strpos($storeCartSrc, 'openStoreProductDetail(card);') !== false, 'Store card click handler must open product detail dialog');
rrbb_test_assert(strpos($storeCartSrc, "const card = e.target.closest('.store-card');\n        if (!card) return;\n        openStoreProductDetail(card);") !== false, 'Store card tap must open detail instead of adding directly to cart');

// ── 2. End-to-end checkout scenarios: retiro, envio, sin_entrega, and mixed cart ──
$tiendaCatId   = (int)$pdo->query("SELECT id FROM categories WHERE LOWER(name) LIKE '%tienda%' LIMIT 1")->fetchColumn();
$createdCatId  = 0;
$physItemId    = 0;
$noDelivItemId = 0;
$createdRefs   = [];

$prevShipRow = $pdo->query("SELECT setting_value FROM site_settings WHERE setting_key = 'store_shipping_cost' LIMIT 1")->fetch(PDO::FETCH_ASSOC);

try {
    if ($tiendaCatId <= 0) {
        $pdo->exec("INSERT INTO categories (name, display_order) VALUES ('Tienda CI', 99)");
        $tiendaCatId  = (int)$pdo->lastInsertId();
        $createdCatId = $tiendaCatId;
    }

    $insItem = $pdo->prepare("
        INSERT INTO menu_items (name, price, secondary_price, category_id, image_url, description, is_visible, is_weekly_special, weekly_special_text, display_order, no_delivery)
        VALUES (?, ?, ?, ?, '', ?, 1, ?, ?, 99, ?)
    ");
    $insItem->execute(['CI Merch Físico', 10000.00, 10.00, $tiendaCatId, 'Producto físico CI', 1, '¡Destacado CI!', 0]);
    $physItemId = (int)$pdo->lastInsertId();

    $insItem->execute(['CI Preventa Evento', 5000.00, 10.00, $tiendaCatId, 'Entrada digital CI', 0, '', 1]);
    $noDelivItemId = (int)$pdo->lastInsertId();

    $pdo->prepare("
        INSERT INTO site_settings (setting_key, setting_value)
        VALUES ('store_shipping_cost', '1500')
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ")->execute();

    // Verify tienda/index.php renders both ribbon and no_delivery badge on public catalog
    $tiendaPage = rrbb_http_request('GET', '/tienda/');
    rrbb_test_assert_equals(200, $tiendaPage['status'], 'GET /tienda/ HTTP status');
    rrbb_test_assert(strpos($tiendaPage['body'], 'pizza-semana-ribbon') !== false, '/tienda/ must render featured ribbon for featured physical item');
    rrbb_test_assert(strpos($tiendaPage['body'], 'data-no-delivery="true"') !== false, '/tienda/ must mark no_delivery item');
    rrbb_test_assert(strpos($tiendaPage['body'], 'preventas sin entrega') !== false, '/tienda/ trust chip must mention mixed physical + no_delivery options');

    $postCheckout = static function (array $payload): array {
        $res = rrbb_http_request('POST', '/tienda_checkout.php', [
            'headers' => ['Content-Type: application/json'],
            'body'    => json_encode($payload),
        ]);
        $json = json_decode($res['body'], true);
        return ['status' => $res['status'], 'json' => is_array($json) ? $json : []];
    };

    $sid = 's_ci_t07_' . bin2hex(random_bytes(3));
    $baseCust = ['name' => 'Cliente Test CI', 'email' => 'ci@arrabbiata.com.ar', 'phone' => '3515550001'];

    // Scenario A: Physical item + retiro
    $rA = $postCheckout([
        'items'        => [['id' => $physItemId, 'quantity' => 1]],
        'customer'     => $baseCust,
        'delivery'     => ['type' => 'retiro', 'address' => '', 'floor' => ''],
        'session_id'   => $sid,
        'utm_source'   => 'ci_store_test',
        'click_id'     => 'clk_ci_123',
    ]);
    rrbb_test_assert_equals(200, $rA['status'], 'Physical retiro checkout must return 200');
    rrbb_test_assert(!empty($rA['json']['ok']), 'Physical retiro ok');
    rrbb_test_assert_equals('retiro', $rA['json']['delivery_type'] ?? '', 'Scenario A delivery_type');
    rrbb_test_assert_equals(10000.0, (float)($rA['json']['total'] ?? 0), 'Scenario A total without shipping');
    $createdRefs[] = (string)$rA['json']['reference'];

    $ordA = $pdo->prepare('SELECT delivery_type, shipping_cost, address, session_id, utm_source, click_id FROM store_orders WHERE reference = ?');
    $ordA->execute([$rA['json']['reference']]);
    $rowA = $ordA->fetch();
    rrbb_test_assert($rowA !== false, 'Scenario A store_orders row missing');
    rrbb_test_assert_equals('retiro', $rowA['delivery_type'], 'DB delivery_type retiro');
    rrbb_test_assert_equals(0.0, (float)$rowA['shipping_cost'], 'DB shipping_cost retiro');
    rrbb_test_assert_equals($sid, $rowA['session_id'], 'P2.6 session_id must remain persisted on store_orders');
    rrbb_test_assert_equals('ci_store_test', $rowA['utm_source'], 'P2.6 utm_source must remain persisted');
    rrbb_test_assert_equals('clk_ci_123', $rowA['click_id'], 'P2.6 click_id must remain persisted');

    // Scenario B1: Physical item + envio missing address -> 400
    $rB0 = $postCheckout([
        'items'    => [['id' => $physItemId, 'quantity' => 1]],
        'customer' => $baseCust,
        'delivery' => ['type' => 'envio', 'address' => '', 'floor' => ''],
    ]);
    rrbb_test_assert_equals(400, $rB0['status'], 'Physical envio without address must fail 400');

    // Scenario B2: Physical item + envio with valid address -> 200 (shipping charged when dynamic disabled or flat fallback)
    $rB = $postCheckout([
        'items'    => [['id' => $physItemId, 'quantity' => 2]],
        'customer' => $baseCust,
        'delivery' => ['type' => 'envio', 'address' => 'Av. Colón 2500', 'floor' => '3A'],
    ]);
    rrbb_test_assert_equals(200, $rB['status'], 'Physical envio with address must return 200');
    rrbb_test_assert_equals('envio', $rB['json']['delivery_type'] ?? '', 'Scenario B delivery_type');
    $createdRefs[] = (string)$rB['json']['reference'];
    $ordB = $pdo->prepare('SELECT delivery_type, shipping_cost, address FROM store_orders WHERE reference = ?');
    $ordB->execute([$rB['json']['reference']]);
    $rowB = $ordB->fetch();
    rrbb_test_assert_equals('envio', $rowB['delivery_type'], 'DB delivery_type envio');
    rrbb_test_assert(strpos((string)$rowB['address'], 'Av. Colón 2500') !== false, 'DB address must preserve street');

    // Scenario C: Only no_delivery item -> forces sin_entrega, $0 shipping, empty address even if envio requested
    $rC = $postCheckout([
        'items'    => [['id' => $noDelivItemId, 'quantity' => 2]],
        'customer' => $baseCust,
        'delivery' => ['type' => 'envio', 'address' => 'Av. Ignorada 999', 'floor' => 'PB'],
    ]);
    rrbb_test_assert_equals(200, $rC['status'], 'no_delivery checkout must return 200');
    rrbb_test_assert_equals('sin_entrega', $rC['json']['delivery_type'] ?? '', 'Only no_delivery cart must resolve to sin_entrega');
    rrbb_test_assert_equals(10000.0, (float)($rC['json']['total'] ?? 0), 'Only no_delivery cart must never add shipping cost');
    $createdRefs[] = (string)$rC['json']['reference'];

    $ordC = $pdo->prepare('SELECT delivery_type, shipping_cost, address, items_json FROM store_orders WHERE reference = ?');
    $ordC->execute([$rC['json']['reference']]);
    $rowC = $ordC->fetch();
    rrbb_test_assert_equals('sin_entrega', $rowC['delivery_type'], 'DB delivery_type sin_entrega');
    rrbb_test_assert_equals(0.0, (float)$rowC['shipping_cost'], 'DB shipping_cost sin_entrega');
    rrbb_test_assert_equals('', (string)$rowC['address'], 'DB address must be empty for sin_entrega');

    $graciasRes = rrbb_http_request('GET', '/tienda_gracias.php?demo=1&ref=' . rawurlencode((string)$rC['json']['reference']));
    rrbb_test_assert_equals(200, $graciasRes['status'], 'tienda_gracias for sin_entrega must return 200');
    rrbb_test_assert(strpos($graciasRes['body'], 'Sin retiro ni envío') !== false, 'tienda_gracias must render Sin retiro ni envío');

    // Scenario D: Mixed cart (physical + no_delivery)
    // D1: Client attempting sin_entrega must be rejected (400)
    $rD0 = $postCheckout([
        'items'    => [['id' => $physItemId, 'quantity' => 1], ['id' => $noDelivItemId, 'quantity' => 1]],
        'customer' => $baseCust,
        'delivery' => ['type' => 'sin_entrega', 'address' => '', 'floor' => ''],
    ]);
    rrbb_test_assert_equals(400, $rD0['status'], 'Mixed cart must reject sin_entrega');

    // D2: Mixed cart with retiro -> 200, items_json stores accurate per-item no_delivery flags
    $rD1 = $postCheckout([
        'items'    => [['id' => $physItemId, 'quantity' => 1], ['id' => $noDelivItemId, 'quantity' => 1]],
        'customer' => $baseCust,
        'delivery' => ['type' => 'retiro', 'address' => '', 'floor' => ''],
    ]);
    rrbb_test_assert_equals(200, $rD1['status'], 'Mixed cart with retiro must return 200');
    rrbb_test_assert_equals('retiro', $rD1['json']['delivery_type'] ?? '', 'Mixed cart retiro delivery_type');
    rrbb_test_assert_equals(15000.0, (float)($rD1['json']['total'] ?? 0), 'Mixed cart retiro total');
    $createdRefs[] = (string)$rD1['json']['reference'];

    $ordD1 = $pdo->prepare('SELECT items_json FROM store_orders WHERE reference = ?');
    $ordD1->execute([$rD1['json']['reference']]);
    $itemsD1 = json_decode((string)$ordD1->fetchColumn(), true);
    rrbb_test_assert(is_array($itemsD1) && count($itemsD1) === 2, 'Mixed cart items_json must store 2 lines');
    rrbb_test_assert_equals(0, (int)($itemsD1[0]['no_delivery'] ?? -1), 'Physical line must record no_delivery=0');
    rrbb_test_assert_equals(1, (int)($itemsD1[1]['no_delivery'] ?? -1), 'No-delivery line must record no_delivery=1');

    // D3: Mixed cart with envio -> 200
    $rD2 = $postCheckout([
        'items'    => [['id' => $physItemId, 'quantity' => 1], ['id' => $noDelivItemId, 'quantity' => 1]],
        'customer' => $baseCust,
        'delivery' => ['type' => 'envio', 'address' => '27 de Abril 900', 'floor' => ''],
    ]);
    rrbb_test_assert_equals(200, $rD2['status'], 'Mixed cart with envio must return 200');
    rrbb_test_assert_equals('envio', $rD2['json']['delivery_type'] ?? '', 'Mixed cart envio delivery_type');
    $createdRefs[] = (string)$rD2['json']['reference'];

    echo "07_tienda_ribbon_and_delivery_test: OK\n";
} finally {
    foreach ($createdRefs as $ref) {
        if ($ref !== '') {
            $pdo->prepare('DELETE FROM store_orders WHERE reference = ?')->execute([$ref]);
        }
    }
    if ($physItemId > 0) {
        $pdo->prepare('DELETE FROM menu_items WHERE id = ?')->execute([$physItemId]);
    }
    if ($noDelivItemId > 0) {
        $pdo->prepare('DELETE FROM menu_items WHERE id = ?')->execute([$noDelivItemId]);
    }
    if ($createdCatId > 0) {
        $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$createdCatId]);
    }
    if (is_array($prevShipRow)) {
        $pdo->prepare("
            INSERT INTO site_settings (setting_key, setting_value)
            VALUES ('store_shipping_cost', ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ")->execute([$prevShipRow['setting_value']]);
    } else {
        $pdo->prepare("DELETE FROM site_settings WHERE setting_key = 'store_shipping_cost'")->execute();
    }
}
