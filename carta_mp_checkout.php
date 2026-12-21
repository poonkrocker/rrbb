<?php
/**
 * carta_mp_checkout.php — Crea un pedido de la CARTA para pago online con Mercado Pago.
 *
 * Reglas:
 *   1. SOLO funciona cuando el local está ABIERTO ($is_open === true).
 *   2. Re-valida precios de productos, variantes, extras, envío dinámico y el +10%
 *      de recargo de Mercado Pago contra la base de datos.
 *   3. Crea la preferencia de Mercado Pago Wallet (`purpose = 'wallet_purchase'`)
 *      para dirigir directamente a pagar y volver a `carta_gracias.php`, desde
 *      donde el cliente envía automáticamente su pedido pagado por WhatsApp.
 */

declare(strict_types=1);
session_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/_archivo_votes_helpers.php';
require_once __DIR__ . '/_carta_data.php';
require_once __DIR__ . '/_mp_store_helpers.php';
require_once __DIR__ . '/_mp_carta_helpers.php';
require_once __DIR__ . '/_shipping_helpers.php';
require_once __DIR__ . '/_combos_helpers.php';
date_default_timezone_set('America/Argentina/Cordoba');

header('Content-Type: application/json; charset=utf-8');

function cartaMpFail(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    cartaMpFail('Método no permitido.', 405);
}

// 1. Mercado Pago en la Carta solo está disponible con el local ABIERTO
if (empty($is_open)) {
    cartaMpFail('El pago con Mercado Pago solo está disponible mientras el local está abierto. Para pedidos programados elegí Transferencia o Efectivo.', 409);
}

$mpCfg           = rrbbGetMpConfig(isset($config) && is_array($config) ? $config : null);
$MP_ACCESS_TOKEN = $mpCfg['access_token'];

// URL base dinámica (soporta carta.arrabbiata.com.ar, arrabbiata.com.ar/carta, /rdi/carta, /github/carta, localhost)
$rawHost = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? 'carta.arrabbiata.com.ar')));
$scheme  = 'https';
if (preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/i', $rawHost)) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
} elseif (!preg_match('/^(www\.|carta\.)?(arrabbiata|lafamosa)\.com\.ar$/i', $rawHost)) {
    $rawHost = 'carta.arrabbiata.com.ar';
}
$dirPath  = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
$BASE_URL = $scheme . '://' . $rawHost . ($dirPath !== '' ? $dirPath : '');

$WEBHOOK_URL = (strpos($dirPath, '/github') === 0 || strpos($dirPath, '/rdi') === 0)
    ? ($BASE_URL . '/carta_mp_webhook.php?source_news=webhooks')
    : 'https://carta.arrabbiata.com.ar/carta_mp_webhook.php?source_news=webhooks';

try {
    ensureCartaMpOrdersSchema($pdo);
} catch (Throwable $e) {
    error_log('carta_mp_orders schema error: ' . $e->getMessage());
    cartaMpFail('Error interno de configuración de pagos.', 500);
}

$raw  = (string)file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) cartaMpFail('Solicitud inválida.');

$cookieAttr = [];
if (!empty($_COOKIE['rrbb_attr']) && is_string($_COOKIE['rrbb_attr'])) {
    $decodedAttr = json_decode($_COOKIE['rrbb_attr'], true);
    if (is_array($decodedAttr)) {
        $cookieAttr = $decodedAttr;
    }
}

$items         = $data['items'] ?? [];
$customerName  = substr(trim((string)($data['customer_name'] ?? '')), 0, 140);
$customerPhone = substr(trim((string)($data['customer_phone'] ?? '')), 0, 48);
$deliveryType  = (($data['delivery_type'] ?? 'retiro') === 'envio') ? 'envio' : 'retiro';
$address       = substr(trim((string)($data['address'] ?? '')), 0, 200);
$floor         = substr(trim((string)($data['floor'] ?? '')), 0, 80);
$pickupTime    = substr(trim((string)($data['pickup_time'] ?? 'Ahora')), 0, 48) ?: 'Ahora';
$extraComments = substr(trim((string)($data['extra_comments'] ?? '')), 0, 600);
$rawSid        = trim((string)($data['session_id'] ?? ($_COOKIE['rrbb_sid'] ?? '')));
$sessionId     = substr(preg_replace('/[^a-zA-Z0-9_\-]/', '', $rawSid), 0, 40) ?: null;
$rawUtmSource  = trim((string)($data['utm_source'] ?? ($cookieAttr['utm_source'] ?? '')));
if ($rawUtmSource === '' && !empty($cookieAttr['fbclid'])) {
    $rawUtmSource = 'facebook_ads';
} elseif ($rawUtmSource === '' && (!empty($cookieAttr['gclid']) || !empty($cookieAttr['gbraid']) || !empty($cookieAttr['wbraid']))) {
    $rawUtmSource = 'google_ads';
}
$utmSource     = substr($rawUtmSource, 0, 64) ?: null;
$utmCampaign   = substr(trim((string)($data['utm_campaign'] ?? ($cookieAttr['utm_campaign'] ?? ''))), 0, 96) ?: null;

if (empty($items) || !is_array($items)) cartaMpFail('El carrito está vacío.');
if ($customerName === '') cartaMpFail('Ingresá tu nombre para el pedido.');
if ($customerPhone === '') cartaMpFail('Ingresá tu teléfono o WhatsApp.');
if ($deliveryType === 'envio' && $address === '') cartaMpFail('Ingresá la dirección de entrega.');

// Indexar extras válidos desde BD (por ID y por nombre normalizado para compatibilidad con carritos previos)
$extrasById   = [];
$extrasByName = [];
foreach ($available_extras as $ex) {
    $eid = (int)$ex['id'];
    $extrasById[$eid] = [
        'id'    => $eid,
        'name'  => (string)$ex['name'],
        'price' => round((float)$ex['price'], 2),
    ];
    $extrasByName[mb_strtolower(trim((string)$ex['name']), 'UTF-8')] = $extrasById[$eid];
}

// 2. Re-validar productos, variantes y extras contra la BD
$validatedMpItems = [];
$storedItems      = [];
$subtotal         = 0.0;
$waItemsLines     = '';

try {
    $itemStmt = $pdo->prepare("
        SELECT mi.*, c.name AS cat_name
        FROM menu_items mi
        JOIN categories c ON mi.category_id = c.id
        WHERE mi.id = ?
        LIMIT 1
    ");
    $variantStmt = $pdo->prepare("
        SELECT id, item_id, name, price
        FROM menu_item_variants
        WHERE id = ? AND item_id = ?
        LIMIT 1
    ");

    foreach ($items as $line) {
        $qty = (int)($line['quantity'] ?? 0);
        if ($qty <= 0 || $qty > 99) continue;

        $comboId = 0;
        $rawId   = (string)($line['id'] ?? '');
        if (!empty($line['comboId'])) {
            $comboId = (int)$line['comboId'];
        } elseif (preg_match('/^combo_(\d+)$/', $rawId, $mCombo)) {
            $comboId = (int)$mCombo[1];
        }

        if ($comboId > 0) {
            $selectedChoices = is_array($line['comboChoices'] ?? null) ? $line['comboChoices'] : null;
            $cRes = rrbbResolveComboForCheckout($pdo, $comboId, $current_day_es, $current_time, $selectedChoices);
            if (empty($cRes['ok']) || empty($cRes['combo'])) {
                cartaMpFail((string)($cRes['error'] ?? 'Uno de los combos ya no está disponible.'));
            }
            $combo       = $cRes['combo'];
            $unitPrice   = round((float)$combo['combo_price'], 2);
            $displayName = (string)($combo['cart_display_name'] ?? $combo['name']);
            $discTag     = ((int)($combo['effective_discount_percent'] ?? 0) > 0)
                ? (' [-' . (int)$combo['effective_discount_percent'] . '%]')
                : '';
            if ($unitPrice <= 0) {
                cartaMpFail('Precio inválido en combo: ' . $displayName);
            }

            $lineTotal = round($unitPrice * $qty, 2);
            $subtotal += $lineTotal;

            $validatedMpItems[] = [
                'id'          => 'combo_' . $comboId,
                'title'       => substr('Combo ' . $displayName, 0, 200),
                'quantity'    => $qty,
                'unit_price'  => $unitPrice,
                'currency_id' => 'ARS',
            ];

            $storedEntry = [
                'item_id'    => 0,
                'combo_id'   => $comboId,
                'variant_id' => null,
                'name'       => 'Combo ' . $displayName . $discTag,
                'qty'        => $qty,
                'price'      => $unitPrice,
            ];
            if (!empty($selectedChoices)) {
                $sanitizedChoices = [];
                foreach ($selectedChoices as $sc) {
                    if (!is_array($sc)) continue;
                    $sanitizedChoices[] = [
                        'slot_index' => (int)($sc['slot_index'] ?? 0),
                        'item_id'    => (int)($sc['item_id'] ?? 0),
                        'variant_id' => !empty($sc['variant_id']) ? (int)$sc['variant_id'] : null,
                        'qty'        => (int)($sc['qty'] ?? 0),
                    ];
                }
                if (!empty($sanitizedChoices)) {
                    $storedEntry['combo_choices'] = $sanitizedChoices;
                }
            }
            $storedItems[] = $storedEntry;

            $waItemsLines .= "- 🎁 {$displayName}{$discTag} x{$qty}: $" . fmtArs($lineTotal) . "\n";
            continue;
        }

        $id  = (int)$rawId;
        if ($id <= 0) continue;

        $itemStmt->execute([$id]);
        $row = $itemStmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) cartaMpFail('Un producto del carrito ya no existe.');
        if ((int)$row['is_visible'] !== 1 || !isItemVisibleNow($row, $current_day_es, $current_time)) {
            cartaMpFail('Un producto ya no está disponible: ' . $row['name']);
        }
        if (stripos((string)$row['cat_name'], 'tienda') !== false) {
            cartaMpFail('Producto inválido para la carta.');
        }

        $rawVariant  = trim((string)($line['variantId'] ?? ''));
        $variantDbId = null;
        $basePrice   = (float)$row['price'];
        $displayName = (string)$row['name'];

        if ($rawVariant !== '') {
            $variantDbId = (int)ltrim($rawVariant, 'v');
            $variantStmt->execute([$variantDbId, $id]);
            $vrow = $variantStmt->fetch(PDO::FETCH_ASSOC);
            if (!$vrow) cartaMpFail('Una variante seleccionada ya no está disponible.');
            $basePrice   = (float)$vrow['price'];
            $displayName = $row['name'] . ' — ' . $vrow['name'];
        }

        $isVegan = !empty($line['isVegan']) && !empty($row['has_vegan_option']);
        if ($isVegan) {
            $displayName .= ' (Vegana)';
        }

        // Extras validados contra BD (respetando exclusiones por producto)
        $itemExRule         = (isset($excluded_extras_by_item) && is_array($excluded_extras_by_item))
            ? ($excluded_extras_by_item[$id] ?? null)
            : null;
        $isExtraAllowed = static function (int $exId) use ($itemExRule): bool {
            if ($itemExRule === null) return true;
            if (!empty($itemExRule['all'])) return false;
            return empty($itemExRule['ids'][$exId]);
        };

        $resolvedExtraNames = [];
        $extrasUnitTotal    = 0.0;
        if (!empty($line['extraIds']) && is_array($line['extraIds'])) {
            foreach ($line['extraIds'] as $exIdRaw) {
                $exId = (int)$exIdRaw;
                if (isset($extrasById[$exId]) && $isExtraAllowed($exId)) {
                    $resolvedExtraNames[] = $extrasById[$exId]['name'];
                    $extrasUnitTotal     += $extrasById[$exId]['price'];
                }
            }
        } elseif (!empty($line['name']) && preg_match('/\(\+\s*([^)]+)\)\s*$/u', (string)$line['name'], $mEx)) {
            $parts = preg_split('/,\s*\+?\s*/u', $mEx[1]);
            foreach ($parts as $pName) {
                $k = mb_strtolower(trim((string)$pName), 'UTF-8');
                if ($k !== '' && isset($extrasByName[$k]) && $isExtraAllowed((int)$extrasByName[$k]['id'])) {
                    $resolvedExtraNames[] = $extrasByName[$k]['name'];
                    $extrasUnitTotal     += $extrasByName[$k]['price'];
                }
            }
        }

        if (!empty($resolvedExtraNames)) {
            $displayName .= ' (+ ' . implode(', + ', $resolvedExtraNames) . ')';
        }

        $unitPrice = round($basePrice + $extrasUnitTotal, 2);
        if ($unitPrice <= 0) cartaMpFail('Precio inválido en producto: ' . $displayName);

        $lineTotal = round($unitPrice * $qty, 2);
        $subtotal += $lineTotal;

        $validatedMpItems[] = [
            'id'          => $variantDbId ? ($row['id'] . '_v' . $variantDbId) : (string)$row['id'],
            'title'       => substr($displayName, 0, 200),
            'quantity'    => $qty,
            'unit_price'  => $unitPrice,
            'currency_id' => 'ARS',
        ];

        $storedItems[] = [
            'item_id'    => (int)$row['id'],
            'variant_id' => $variantDbId,
            'name'       => $displayName,
            'qty'        => $qty,
            'price'      => $unitPrice,
        ];

        $waItemsLines .= "- {$displayName} x{$qty}: $" . fmtArs($lineTotal) . "\n";
    }
} catch (PDOException $e) {
    error_log('Carta MP checkout - error BD: ' . $e->getMessage());
    cartaMpFail('Error interno al validar tu pedido.', 500);
}

if (empty($validatedMpItems) || $subtotal <= 0) {
    cartaMpFail('No hay productos válidos en tu pedido.');
}

// 3. Re-validar costo de envío dinámico si corresponde
$shippingCost    = 0.0;
$resolvedAddress = $floor !== '' ? ($address . ' — Piso/Depto: ' . $floor) : $address;
$shipLabel       = '';
if ($deliveryType === 'envio' && !empty($carta_dynamic_shipping)) {
    $q = rrbbQuoteShipping($pdo, isset($config) && is_array($config) ? $config : null, $address, 'carta');
    if (empty($q['ok'])) {
        cartaMpFail((string)($q['error'] ?? 'No pudimos calcular el envío para esa dirección.'));
    }
    if (($q['mode'] ?? '') === 'distance') {
        $shippingCost = max(0.0, round((float)($q['cost'] ?? 0), 2));
        $kmTxt = number_format((float)($q['distance_km'] ?? 0), 1, ',', '.');
        $shipLabel = "Envío a domicilio ({$kmTxt} km)";
        $resolvedAddress .= ' (' . $kmTxt . ' km' . (!empty($q['formatted_address']) ? ' · ' . $q['formatted_address'] : '') . ')';
        if ($shippingCost > 0) {
            $validatedMpItems[] = [
                'id'          => 'ENVIO',
                'title'       => $shipLabel,
                'quantity'    => 1,
                'unit_price'  => $shippingCost,
                'currency_id' => 'ARS',
            ];
            $storedItems[] = [
                'item_id'    => 0,
                'variant_id' => null,
                'name'       => $shipLabel,
                'qty'        => 1,
                'price'      => $shippingCost,
            ];
            $waItemsLines .= "- {$shipLabel}: $" . fmtArs($shippingCost) . "\n";
        } else {
            $waItemsLines .= "- {$shipLabel}: Sin cargo\n";
        }
    }
}
$resolvedAddress = substr($resolvedAddress, 0, 255);

// 4. Recargo del 10% por pago con Mercado Pago
$baseTotal = round($subtotal + $shippingCost, 2);
$surcharge = round($baseTotal * 0.10, 2);
$total     = round($baseTotal + $surcharge, 2);

if ($surcharge > 0) {
    $validatedMpItems[] = [
        'id'          => 'RECARGO_MP',
        'title'       => 'Recargo Mercado Pago (10%)',
        'quantity'    => 1,
        'unit_price'  => $surcharge,
        'currency_id' => 'ARS',
    ];
    $storedItems[] = [
        'item_id'    => 0,
        'variant_id' => null,
        'name'       => 'Recargo Mercado Pago (10%)',
        'qty'        => 1,
        'price'      => $surcharge,
    ];
    $waItemsLines .= "- Recargo Mercado Pago (10%) x1: $" . fmtArs($surcharge) . "\n";
}

// 5. Código de pedido y mensaje de WhatsApp listo para enviar tras aprobar el pago
$orderCode = 'RB-' . date('md') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
$entregaTxt = ($deliveryType === 'envio')
    ? "🛵 *Envío a domicilio*\nDirección: {$resolvedAddress}"
    : "🏪 *Retiro en local* (27 de abril 798)";
$horarioLabel   = ($deliveryType === 'envio') ? 'Horario de entrega' : 'Horario de retiro';
$horarioDisplay = ($pickupTime === 'Ahora') ? 'Ahora (lo antes posible)' : $pickupTime;

$waMessage = "Hola, soy *{$customerName}* ({$customerPhone}) y realicé el pedido *#{$orderCode}*:\n\n{$waItemsLines}";
if ($extraComments !== '') {
    $waMessage .= "\n*Comentarios:* {$extraComments}\n";
}
$waMessage .= "\n{$entregaTxt}\n🕒 *{$horarioLabel}:* {$horarioDisplay}\nTotal: $" . fmtArs($total) . "\nForma de pago: Mercado Pago";

$__cfgArr    = (isset($config) && is_array($config)) ? $config : null;
$ipRaw       = rrbbResolveClientIp($__cfgArr);
$trackSecret = rrbbTrackSecretKey($__cfgArr);
$ipHash      = ($trackSecret !== null && $ipRaw !== '') ? hash_hmac('sha256', $ipRaw, $trackSecret) : null;

$initialStatus = ($MP_ACCESS_TOKEN === '') ? 'demo' : 'pending';
$nowStr        = date('Y-m-d H:i:s');

try {
    $ins = $pdo->prepare("
        INSERT INTO carta_mp_orders
            (reference, customer_name, customer_phone, delivery_type, address, pickup_time,
             extra_comments, items_json, wa_message, subtotal, shipping_cost, surcharge, total,
             status, session_id, utm_source, utm_campaign, ip_hash, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $ins->execute([
        $orderCode,
        $customerName,
        $customerPhone,
        $deliveryType,
        $deliveryType === 'envio' ? $resolvedAddress : '',
        $pickupTime,
        $extraComments,
        json_encode($storedItems, JSON_UNESCAPED_UNICODE),
        $waMessage,
        round($subtotal, 2),
        $shippingCost,
        $surcharge,
        $total,
        $initialStatus,
        $sessionId,
        $utmSource,
        $utmCampaign,
        $ipHash,
        $nowStr,
        $nowStr,
    ]);
} catch (Throwable $e) {
    error_log('No se pudo guardar carta_mp_orders: ' . $e->getMessage());
    cartaMpFail('No pudimos registrar tu pedido en este momento. Intentá nuevamente.', 500);
}

// Modo Demo (si no hay Access Token en config.php)
if ($MP_ACCESS_TOKEN === '') {
    echo json_encode([
        'ok'           => true,
        'demo'         => true,
        'reference'    => $orderCode,
        'total'        => $total,
        'checkout_url' => $BASE_URL . '/carta_gracias.php?demo=1&ref=' . urlencode($orderCode),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 6. Crear Preferencia Wallet de Mercado Pago (sin pago como invitado)
$preference = [
    'items'                => $validatedMpItems,
    'payer'                => [
        'name' => $customerName,
    ],
    'purpose'              => 'wallet_purchase',
    'external_reference'   => $orderCode,
    'statement_descriptor' => 'ARRABBIATA',
    'back_urls'            => [
        'success' => $BASE_URL . '/carta_gracias.php?ref=' . urlencode($orderCode),
        'pending' => $BASE_URL . '/carta_gracias.php?ref=' . urlencode($orderCode),
        'failure' => $BASE_URL . '/carta_gracias.php?ref=' . urlencode($orderCode),
    ],
    'auto_return'          => 'approved',
    'notification_url'     => $WEBHOOK_URL,
    'metadata'             => [
        'channel'       => 'carta',
        'reference'     => $orderCode,
        'delivery_type' => $deliveryType,
        'pickup_time'   => $pickupTime,
        'phone'         => $customerPhone,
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
    error_log('Carta MP curl error: ' . $curlErr);
    cartaMpFail('No se pudo conectar con Mercado Pago. Intentá nuevamente o elegí otro medio de pago.', 502);
}

$mp = json_decode((string)$response, true);
if ($httpCode >= 200 && $httpCode < 300 && !empty($mp['init_point'])) {
    try {
        $upPref = $pdo->prepare("UPDATE carta_mp_orders SET mp_preference_id = ?, updated_at = ? WHERE reference = ?");
        $upPref->execute([(string)($mp['id'] ?? ''), date('Y-m-d H:i:s'), $orderCode]);
    } catch (Throwable $e) {}

    echo json_encode([
        'ok'            => true,
        'sandbox'       => $mpCfg['is_sandbox'],
        'checkout_url'  => (string)$mp['init_point'],
        'preference_id' => $mp['id'] ?? null,
        'reference'     => $orderCode,
        'total'         => $total,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

error_log('Carta MP error (' . $httpCode . '): ' . $response);
cartaMpFail('No se pudo iniciar el pago con Mercado Pago. Intentá nuevamente o elegí otro medio de pago.', 502);
