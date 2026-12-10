<?php
/**
 * carta_mp_webhook.php — Webhook de Mercado Pago para pedidos de la CARTA.
 *
 * Consulta el pago directo a la API oficial de MP, valida monto/moneda y
 * sincroniza `carta_mp_orders`, `order_events` y Pizzalog de forma idempotente.
 */

declare(strict_types=1);
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/_mp_store_helpers.php';
require_once __DIR__ . '/_mp_carta_helpers.php';
date_default_timezone_set('America/Argentina/Cordoba');

header('Content-Type: application/json; charset=utf-8');

$mpCfg           = rrbbGetMpConfig(isset($config) && is_array($config) ? $config : null);
$MP_ACCESS_TOKEN = $mpCfg['access_token'];
$WEBHOOK_SECRET  = $mpCfg['webhook_secret'];

if ($MP_ACCESS_TOKEN === '') {
    http_response_code(200);
    echo '{"ok":true,"note":"no_token"}';
    exit;
}

$rawBody = (string)file_get_contents('php://input');
$payload = json_decode($rawBody, true);
if (!is_array($payload)) $payload = [];

$topic = strtolower((string)(
    $payload['type']
    ?? $payload['topic']
    ?? $_GET['type']
    ?? $_GET['topic']
    ?? ''
));

$queryDataId = (string)($_GET['data_id'] ?? $_GET['data.id'] ?? '');
$paymentId   = trim((string)(
    $payload['data']['id']
    ?? ($queryDataId !== '' ? $queryDataId : null)
    ?? (($topic === 'payment' && isset($_GET['id'])) ? $_GET['id'] : '')
));

if ($topic !== 'payment' || $paymentId === '' || !preg_match('/^\d+$/', $paymentId)) {
    http_response_code(200);
    echo '{"ok":true,"ignored":true}';
    exit;
}

if ($WEBHOOK_SECRET !== '') {
    $xSignature = trim((string)($_SERVER['HTTP_X_SIGNATURE'] ?? ''));
    $xRequestId = trim((string)($_SERVER['HTTP_X_REQUEST_ID'] ?? ''));
    $ts = '';
    $v1 = '';
    foreach (explode(',', $xSignature) as $part) {
        $kv = explode('=', $part, 2);
        if (count($kv) === 2) {
            $k = trim($kv[0]);
            $v = trim($kv[1]);
            if ($k === 'ts') $ts = $v;
            elseif ($k === 'v1') $v1 = $v;
        }
    }
    $sigDataId = strtolower($queryDataId !== '' ? $queryDataId : $paymentId);
    $manifest  = "id:{$sigDataId};request-id:{$xRequestId};ts:{$ts};";
    $expected  = hash_hmac('sha256', $manifest, $WEBHOOK_SECRET);
    if ($v1 === '' || !hash_equals($expected, $v1)) {
        error_log("carta_mp_webhook: firma x-signature inválida para pago #{$paymentId}");
        http_response_code(401);
        echo '{"ok":false,"error":"invalid_signature"}';
        exit;
    }
}

$ch = curl_init('https://api.mercadopago.com/v1/payments/' . rawurlencode($paymentId));
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $MP_ACCESS_TOKEN],
    CURLOPT_TIMEOUT        => 15,
]);
$resBody  = curl_exec($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($resBody === false || $httpCode < 200 || $httpCode >= 300) {
    error_log("carta_mp_webhook: fallo al consultar pago MP #{$paymentId} (HTTP {$httpCode})");
    http_response_code(502);
    echo '{"ok":false}';
    exit;
}

$payment = json_decode((string)$resBody, true);
if (!is_array($payment)) {
    http_response_code(502);
    echo '{"ok":false}';
    exit;
}

$externalRef  = trim((string)($payment['external_reference'] ?? ''));
$mpStatus     = strtolower(trim((string)($payment['status'] ?? 'pending')));
$statusDetail = trim((string)($payment['status_detail'] ?? ''));
$paidAmount   = round((float)($payment['transaction_amount'] ?? 0), 2);
$currencyId   = strtoupper(trim((string)($payment['currency_id'] ?? 'ARS')));

if ($externalRef === '') {
    http_response_code(200);
    echo '{"ok":true,"note":"no_external_reference"}';
    exit;
}

try {
    ensureCartaMpOrdersSchema($pdo);
    $sync = rrbbSyncCartaMpOrderPayment(
        $pdo,
        isset($config) && is_array($config) ? $config : null,
        $externalRef,
        $paymentId,
        $mpStatus,
        $statusDetail,
        $paidAmount,
        $currencyId
    );
} catch (Throwable $e) {
    error_log('carta_mp_webhook DB error: ' . $e->getMessage());
    http_response_code(500);
    echo '{"ok":false,"error":"db_error"}';
    exit;
}

http_response_code(200);
echo json_encode(['ok' => true, 'status' => $sync['status'] ?? $mpStatus]);
