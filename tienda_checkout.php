<?php
/**
 * tienda_checkout.php — Crea la orden en `store_orders` y genera la preferencia de
 *                       Mercado Pago Wallet (`purpose = 'wallet_purchase'`) para pagar
 *                       con cuenta / app de Mercado Pago (sin pago como invitado).
 *
 * Seguridad y trazabilidad:
 *   1. Re-valida productos, variantes, stock acumulado y costo de envío contra la BD.
 *   2. Guarda el pedido en `store_orders` (si falla la BD, aborta sin generar pago).
 *   3. Devuelve `checkout_url` (`init_point`) para que el modal muestre un enlace `<a>`
 *      directo (en iPhone Safari dispara el Universal Link hacia la app de Mercado Pago).
 */

declare(strict_types=1);
session_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/_mp_store_helpers.php';
require_once __DIR__ . '/_shipping_helpers.php';
require_once __DIR__ . '/_visibility.php';
date_default_timezone_set('America/Argentina/Cordoba');
$current_time = date('H:i:s');
$__day_map = [
    'Monday'    => 'Lunes',
    'Tuesday'   => 'Martes',
    'Wednesday' => 'Miércoles',
    'Thursday'  => 'Jueves',
    'Friday'    => 'Viernes',
    'Saturday'  => 'Sábado',
    'Sunday'    => 'Domingo',
];
$current_day_es = $__day_map[date('l')] ?? 'Lunes';

header('Content-Type: application/json; charset=utf-8');

function fail(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('Método no permitido.', 405);
}

$mpCfg           = rrbbGetMpConfig(isset($config) && is_array($config) ? $config : null);
$MP_ACCESS_TOKEN = $mpCfg['access_token'];

// URL base dinámica (soporta arrabbiata.com.ar, tienda.arrabbiata.com.ar y pruebas en /github)
$rawHost = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? 'arrabbiata.com.ar')));
if (!preg_match('/^(www\.|tienda\.)?(arrabbiata|lafamosa)\.com\.ar$/i', $rawHost)) {
    $rawHost = 'arrabbiata.com.ar';
}
$dirPath  = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
$BASE_URL = 'https://' . $rawHost . ($dirPath !== '' ? $dirPath : '');

// Webhook unificado hacia el dominio principal (salvo staging en /github)
$WEBHOOK_URL = (strpos($dirPath, '/github') === 0)
    ? ($BASE_URL . '/tienda_webhook.php?source_news=webhooks')
    : 'https://arrabbiata.com.ar/tienda_webhook.php?source_news=webhooks';

try {
    ensureStoreOrdersSchema($pdo);
} catch (Throwable $e) {
    error_log('store_orders schema error: ' . $e->getMessage());
    fail('Error interno de configuración de la tienda.', 500);
}

$raw  = (string)file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) fail('Solicitud inválida.');

$attrPayload = is_array($data['attribution'] ?? null) ? $data['attribution'] : [];
$cookieAttr  = [];
if (!empty($_COOKIE['rrbb_attr']) && is_string($_COOKIE['rrbb_attr'])) {
    $decAttr = json_decode($_COOKIE['rrbb_attr'], true);
    if (is_array($decAttr)) {
        $cookieAttr = $decAttr;
    }
}

$items    = $data['items']    ?? [];
$customer = $data['customer'] ?? [];
$delivery = $data['delivery'] ?? [];

$rawSid     = trim((string)($data['session_id'] ?? ($attrPayload['session_id'] ?? ($_COOKIE['rrbb_sid'] ?? ''))));
$sessionId  = substr(preg_replace('/[^a-zA-Z0-9_\-]/', '', $rawSid), 0, 40) ?: null;
$rawUtmS    = trim((string)($data['utm_source'] ?? ($attrPayload['utm_source'] ?? ($cookieAttr['utm_source'] ?? ''))));
$rawClickId = trim((string)($data['click_id'] ?? ($attrPayload['click_id'] ?? ($cookieAttr['click_id'] ?? ($cookieAttr['fbclid'] ?? ($cookieAttr['gclid'] ?? ($cookieAttr['gbraid'] ?? ($cookieAttr['wbraid'] ?? ($cookieAttr['ttclid'] ?? ($cookieAttr['msclkid'] ?? ''))))))))));
if ($rawUtmS === '') {
    if (!empty($attrPayload['fbclid']) || !empty($cookieAttr['fbclid'])) {
        $rawUtmS = 'facebook_ads';
    } elseif (!empty($attrPayload['gclid']) || !empty($cookieAttr['gclid']) || !empty($cookieAttr['gbraid']) || !empty($cookieAttr['wbraid'])) {
        $rawUtmS = 'google_ads';
    }
}
$utmSource   = substr($rawUtmS, 0, 64) ?: null;
$utmMedium   = substr(trim((string)($data['utm_medium'] ?? ($attrPayload['utm_medium'] ?? ($cookieAttr['utm_medium'] ?? '')))), 0, 64) ?: null;
$utmCampaign = substr(trim((string)($data['utm_campaign'] ?? ($attrPayload['utm_campaign'] ?? ($cookieAttr['utm_campaign'] ?? '')))), 0, 96) ?: null;
$clickId     = substr(preg_replace('/[^a-zA-Z0-9._\-:]/', '', $rawClickId), 0, 120) ?: null;

if (empty($items) || !is_array($items)) fail('El carrito está vacío.');

$name  = substr(trim((string)($customer['name']  ?? '')), 0, 140);
$email = substr(trim((string)($customer['email'] ?? '')), 0, 160);
$phone = substr(trim((string)($customer['phone'] ?? '')), 0, 48);
if ($name === '' || $email === '' || $phone === '') fail('Faltan datos del cliente.');
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Ingresá un email válido.');

$requestedDeliveryType = trim((string)($delivery['type'] ?? 'retiro'));
$address               = substr(trim((string)($delivery['address'] ?? '')), 0, 255);
$floor                 = substr(trim((string)($delivery['floor']   ?? '')), 0, 80);

// ── Re-validar productos, variantes y stock acumulado contra la BD ───────────
$validated     = [];
$storedItems   = [];
$total         = 0.0;
$totalQtyById  = [];
$itemMetaById  = [];
$allNoDelivery = true;

try {
    $stmt = $pdo->prepare("
        SELECT mi.*, c.name AS cat_name
        FROM menu_items mi
        JOIN categories c ON mi.category_id = c.id
        WHERE mi.id = ?
        LIMIT 1
    ");

    $variant_stmt = $pdo->prepare("
        SELECT id, item_id, name, price
        FROM menu_item_variants
        WHERE id = ? AND item_id = ?
        LIMIT 1
    ");

    foreach ($items as $line) {
        $id  = (int)($line['id'] ?? 0);
        $qty = (int)($line['quantity'] ?? 0);
        if ($id <= 0 || $qty <= 0 || $qty > 99) continue;

        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) fail('Un producto del carrito ya no existe.');
        if ((int)$row['is_visible'] !== 1 || !isItemVisibleNow($row, $current_day_es, $current_time)) {
            fail('Un producto ya no está disponible: ' . $row['name']);
        }
        if (stripos((string)$row['cat_name'], 'Tienda') === false) fail('Producto no válido para la tienda.');

        $rawVariant  = trim((string)($line['variantId'] ?? ''));
        $variantDbId = null;

        if ($rawVariant !== '') {
            $variantDbId = (int)ltrim($rawVariant, 'v');
            $variant_stmt->execute([$variantDbId, $id]);
            $vrow = $variant_stmt->fetch(PDO::FETCH_ASSOC);
            if (!$vrow) fail('Una variante seleccionada ya no está disponible.');

            $price = (float)$vrow['price'];
            $title = $row['name'] . ' — ' . $vrow['name'];
        } else {
            $totalQtyById[$id] = ($totalQtyById[$id] ?? 0) + $qty;
            $itemMetaById[$id] = $row;
            $price = (float)$row['price'];
            $title = (string)$row['name'];
        }

        if ($price <= 0) fail('Precio inválido en producto: ' . $title);

        $itemNoDelivery = !empty($row['no_delivery']);
        if (!$itemNoDelivery) {
            $allNoDelivery = false;
        }

        $lineTotal = round($price * $qty, 2);
        $total    += $lineTotal;

        $validated[] = [
            'id'          => $variantDbId ? ($row['id'] . '_v' . $variantDbId) : (string)$row['id'],
            'title'       => substr($title, 0, 200),
            'quantity'    => $qty,
            'unit_price'  => round($price, 2),
            'currency_id' => 'ARS',
        ];

        $storedItems[] = [
            'item_id'     => (int)$row['id'],
            'variant_id'  => $variantDbId,
            'name'        => $title,
            'qty'         => $qty,
            'price'       => round($price, 2),
            'no_delivery' => $itemNoDelivery ? 1 : 0,
        ];
    }

    // Validar stock acumulado por producto (evita bypass con líneas repetidas)
    foreach ($totalQtyById as $iid => $sumQty) {
        $row = $itemMetaById[$iid];
        if ($row['secondary_price'] !== null) {
            $avail = (int)$row['secondary_price'];
            if ($avail <= 0) fail('Producto agotado: ' . $row['name']);
            if ($sumQty > $avail) fail("Solo quedan {$avail} unidades disponibles de {$row['name']}.");
        }
    }
} catch (PDOException $e) {
    error_log('Checkout tienda - error BD: ' . $e->getMessage());
    fail('Error interno al validar el pedido.', 500);
}

if (empty($validated) || $total <= 0) {
    fail('No hay productos válidos para pagar.');
}

if ($allNoDelivery) {
    $deliveryType = 'sin_entrega';
    $address      = '';
    $floor        = '';
} else {
    if ($requestedDeliveryType === 'sin_entrega') {
        fail('Este pedido incluye productos que requieren elegir retiro en local o envío a domicilio. Actualizá la página para continuar.');
    }
    $deliveryType = ($requestedDeliveryType === 'envio') ? 'envio' : 'retiro';
    if ($deliveryType === 'envio' && $address === '') {
        fail('Falta la dirección de envío.');
    }
}

// ── Costo de envío: Google Maps por distancia (tabla de cadetes) o costo fijo de respaldo ──
$shippingCost  = 0.0;
$shippingTitle = 'Envío a domicilio';
$shippingQuote = null;
if ($deliveryType === 'envio') {
    $shippingQuote = rrbbQuoteShipping($pdo, isset($config) && is_array($config) ? $config : null, $address, 'tienda');
    if (empty($shippingQuote['ok'])) {
        fail((string)($shippingQuote['error'] ?? 'No pudimos calcular el costo de envío para esa dirección.'));
    }
    $shippingCost = round((float)($shippingQuote['cost'] ?? 0), 2);
    $fullAddr = ($floor !== '') ? ($address . ' — Piso/Depto: ' . $floor) : $address;
    if (($shippingQuote['mode'] ?? '') === 'distance' && isset($shippingQuote['distance_km'])) {
        $kmLabel       = number_format((float)$shippingQuote['distance_km'], 1, ',', '.');
        $shippingTitle = "Envío a domicilio ({$kmLabel} km)";
        if (!empty($shippingQuote['formatted_address'])) {
            $fullAddr .= ' [' . $shippingQuote['formatted_address'] . ' · ' . $kmLabel . ' km]';
        }
    }
    $address = substr($fullAddr, 0, 255);
    if ($shippingCost > 0) {
        $validated[] = [
            'id'          => 'ENVIO',
            'title'       => $shippingTitle,
            'quantity'    => 1,
            'unit_price'  => $shippingCost,
            'currency_id' => 'ARS',
        ];
        $total += $shippingCost;
    }
}

$total              = round($total, 2);
$external_reference = 'TIENDA-' . date('md-Hi') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
$initialStatus      = ($MP_ACCESS_TOKEN === '') ? 'demo' : 'pending';

try {
    $nowStr = date('Y-m-d H:i:s');
    $ins = $pdo->prepare("
        INSERT INTO store_orders
            (reference, customer_name, customer_email, customer_phone, delivery_type, address,
             shipping_cost, total, items_json, status, session_id, utm_source, utm_medium, utm_campaign, click_id,
             created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $ins->execute([
        $external_reference,
        $name,
        $email,
        $phone,
        $deliveryType,
        $deliveryType === 'envio' ? $address : '',
        $shippingCost,
        $total,
        json_encode($storedItems, JSON_UNESCAPED_UNICODE),
        $initialStatus,
        $sessionId,
        $utmSource,
        $utmMedium,
        $utmCampaign,
        $clickId,
        $nowStr,
        $nowStr,
    ]);
} catch (Throwable $e) {
    error_log('No se pudo guardar store_orders: ' . $e->getMessage());
    fail('No pudimos registrar tu pedido en este momento. Intentá nuevamente.', 500);
}

// ── Modo Demo (sin Access Token en config.php) ───────────────────────────────
if ($MP_ACCESS_TOKEN === '') {
    echo json_encode([
        'ok'            => true,
        'demo'          => true,
        'reference'     => $external_reference,
        'delivery_type' => $deliveryType,
        'total'         => $total,
        'checkout_url'  => $BASE_URL . '/tienda_gracias.php?demo=1&ref=' . urlencode($external_reference)
                           . '&total=' . urlencode(number_format($total, 2, '.', '')),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── Crear Preferencia Wallet de Mercado Pago (solo usuarios con cuenta MP) ───
$preference = [
    'items'                => $validated,
    'payer'                => [
        'name'  => $name,
        'email' => $email,
    ],
    'purpose'              => 'wallet_purchase',
    'external_reference'   => $external_reference,
    'statement_descriptor' => 'ARRABBIATA',
    'back_urls'            => [
        'success' => $BASE_URL . '/tienda_gracias.php?ref=' . urlencode($external_reference),
        'pending' => $BASE_URL . '/tienda_gracias.php?ref=' . urlencode($external_reference),
        'failure' => $BASE_URL . '/tienda_gracias.php?ref=' . urlencode($external_reference),
    ],
    'auto_return'          => 'approved',
    'notification_url'     => $WEBHOOK_URL,
    'metadata'             => [
        'reference'     => $external_reference,
        'delivery_type' => $deliveryType,
        'address'       => $deliveryType === 'envio' ? $address : '',
        'phone'         => $phone,
        'session_id'    => $sessionId,
        'utm_source'    => $utmSource,
    ],
];

$ch = curl_init('https://api.mercadopago.com/checkout/preferences');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $MP_ACCESS_TOKEN,
    ],
    CURLOPT_POSTFIELDS     => json_encode($preference, JSON_UNESCAPED_UNICODE),
    CURLOPT_TIMEOUT        => 20,
]);

$response = curl_exec($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr  = curl_error($ch);
curl_close($ch);

if ($response === false) {
    error_log('MP curl error: ' . $curlErr);
    fail('No se pudo conectar con Mercado Pago. Intentá nuevamente.', 502);
}

$mp = json_decode((string)$response, true);
if ($httpCode >= 200 && $httpCode < 300 && !empty($mp['init_point'])) {
    try {
        $upPref = $pdo->prepare("UPDATE store_orders SET mp_preference_id = ?, updated_at = ? WHERE reference = ?");
        $upPref->execute([(string)($mp['id'] ?? ''), date('Y-m-d H:i:s'), $external_reference]);
    } catch (Throwable $e) {}

    echo json_encode([
        'ok'            => true,
        'sandbox'       => $mpCfg['is_sandbox'],
        'checkout_url'  => (string)$mp['init_point'],
        'preference_id' => $mp['id'] ?? null,
        'reference'     => $external_reference,
        'delivery_type' => $deliveryType,
        'total'         => $total,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

error_log('MP error (' . $httpCode . '): ' . $response);
fail('No se pudo generar el pago en Mercado Pago. Revisá las credenciales en config.php.', 502);
