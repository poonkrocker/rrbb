<?php
session_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/_mp_store_helpers.php';
date_default_timezone_set('America/Argentina/Cordoba');

$isDemo    = !empty($_GET['demo']);
$ref       = trim((string)($_GET['ref'] ?? ($_GET['external_reference'] ?? '')));
$paymentId = trim((string)($_GET['payment_id'] ?? ($_GET['collection_id'] ?? '')));
$total     = '';
$status    = '';
$order     = null;

if ($ref !== '') {
    try {
        ensureStoreOrdersSchema($pdo);
        $st = $pdo->prepare("SELECT * FROM store_orders WHERE reference = ? LIMIT 1");
        $st->execute([$ref]);
        $order = $st->fetch(PDO::FETCH_ASSOC) ?: null;

        // Respaldo inmediato: si el usuario vuelve desde Mercado Pago con payment_id
        // antes de que llegue el webhook, consultamos directo a la API de MP para sincronizar.
        $mpCfg = rrbbGetMpConfig(isset($config) && is_array($config) ? $config : null);
        if (
            $order
            && $order['status'] === 'pending'
            && $paymentId !== ''
            && preg_match('/^\d+$/', $paymentId)
            && $mpCfg['access_token'] !== ''
        ) {
            $ch = curl_init('https://api.mercadopago.com/v1/payments/' . rawurlencode($paymentId));
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $mpCfg['access_token']],
                CURLOPT_TIMEOUT        => 10,
            ]);
            $resBody  = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($resBody !== false && $httpCode >= 200 && $httpCode < 300) {
                $pay = json_decode((string)$resBody, true);
                if (is_array($pay) && trim((string)($pay['external_reference'] ?? '')) === $order['reference']) {
                    rrbbSyncStoreOrderPayment(
                        $pdo,
                        isset($config) && is_array($config) ? $config : null,
                        (string)$order['reference'],
                        $paymentId,
                        strtolower(trim((string)($pay['status'] ?? 'pending'))),
                        trim((string)($pay['status_detail'] ?? '')),
                        round((float)($pay['transaction_amount'] ?? 0), 2),
                        strtoupper(trim((string)($pay['currency_id'] ?? 'ARS')))
                    );
                    $st->execute([$ref]);
                    $order = $st->fetch(PDO::FETCH_ASSOC) ?: $order;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('tienda_gracias sync error: ' . $e->getMessage());
    }
}

if ($order) {
    $total  = number_format((float)$order['total'], 2, '.', '');
    $status = strtolower((string)$order['status']);
    if ($status === 'demo') $isDemo = true;
} elseif ($isDemo) {
    $total  = trim((string)($_GET['total'] ?? ''));
    $status = 'demo';
}

if ($isDemo) {
    $title     = 'Pedido de prueba registrado (Modo Demo)';
    $msg       = 'Todavía no hay un Access Token de Mercado Pago configurado en el servidor, por lo que no se realizó ningún cobro real.';
    $isSuccess = false;
    $clearCart = true;
} else {
    $titles = [
        'approved'   => '¡Gracias por tu compra!',
        'pending'    => 'Tu pago está pendiente',
        'in_process' => 'Tu pago está en revisión',
        'rejected'   => 'El pago no se completó',
        'cancelled'  => 'El pago fue cancelado',
        ''           => 'Estado de tu pedido',
    ];
    $messages = [
        'approved'   => 'Recibimos tu pago y ya estamos preparando tu pedido. Nos comunicaremos con vos a los datos que dejaste.',
        'pending'    => 'Cuando se acredite el pago, vamos a preparar tu pedido. Si tenés dudas, escribinos por WhatsApp.',
        'in_process' => 'Mercado Pago está revisando el pago. Te avisamos apenas se acredite.',
        'rejected'   => 'No pudimos procesar el pago. Tu carrito sigue guardado para que puedas intentarlo de nuevo.',
        'cancelled'  => 'El pago fue cancelado. Tu carrito sigue guardado por si querés volver a intentarlo.',
        ''           => 'No encontramos el comprobante de ese pedido. Si ya pagaste, escribinos por WhatsApp.',
    ];
    $title     = $titles[$status] ?? $titles[''];
    $msg       = $messages[$status] ?? $messages[''];
    $isSuccess = ($status === 'approved');
    $clearCart = in_array($status, ['approved', 'pending', 'in_process'], true);
}

$__in_tienda_dir  = (basename(dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? ''))) === 'tienda');
$__store_home_url = $__in_tienda_dir ? './' : 'tienda/';
$analytics_source = 'tienda';
$track_endpoint   = $__in_tienda_dir ? 'track.php' : 'carta/track.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?> - Arrabbiata</title>
    <link rel="icon" type="image/png" href="favicon.png"/>
<?php require __DIR__ . '/_analytics.php'; ?>
    <link rel="stylesheet" href="arrabbiata.css?v=<?php echo (int)(@filemtime(__DIR__ . '/arrabbiata.css') ?: 2); ?>">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap" media="print" onload="this.media='all'">
    <style>
        .thanks-section {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 20px;
            background: repeating-linear-gradient(45deg, var(--ocre) 0 22px, var(--ocre-d) 22px 44px);
        }
        .thanks-card {
            background: var(--blanco);
            border: 3px solid var(--azul-elec);
            border-radius: var(--radius);
            box-shadow: 6px 6px 0 var(--azul-elec);
            max-width: 520px;
            width: 100%;
            padding: 40px 32px;
            text-align: center;
        }
        .thanks-card h1 {
            font-family: var(--font-display);
            color: var(--rojo);
            font-size: 2.2rem;
            margin-bottom: 16px;
            text-shadow: 2px 2px 0 var(--ocre);
        }
        .thanks-card p { font-family: var(--font-body); color: var(--marron); font-size: 1.05rem; line-height: 1.5; }
        .thanks-ref { margin-top: 18px; font-size: .95rem; color: #6b5a45; }
        .thanks-ref strong { color: var(--azul-elec); }
        .thanks-btn {
            display: inline-block;
            margin-top: 26px;
            background: var(--rojo);
            color: #fff;
            border: 2px solid var(--rojo-d);
            border-radius: 6px;
            padding: 12px 26px;
            font-weight: 700;
            font-family: var(--font-body);
            box-shadow: 3px 3px 0 var(--rojo-d);
            transition: all .15s ease;
        }
        .thanks-btn:hover { background: var(--rojo-f); transform: translate(-1px,-1px); box-shadow: 4px 4px 0 var(--rojo-d); }
    </style>
</head>
<body>
<?php renderAnalyticsBodyNoscript(); ?>
    <section class="thanks-section">
        <div class="thanks-card">
            <h1><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h1>
            <p><?php echo htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php if ($ref): ?>
                <p class="thanks-ref">N° de pedido: <strong><?php echo htmlspecialchars($ref, ENT_QUOTES, 'UTF-8'); ?></strong>
                <?php if ($total !== ''): ?><br>Total: $<?php echo htmlspecialchars($total, ENT_QUOTES, 'UTF-8'); ?><?php endif; ?>
                </p>
            <?php endif; ?>
            <a class="thanks-btn" href="<?php echo htmlspecialchars($__store_home_url, ENT_QUOTES, 'UTF-8'); ?>">Volver a la tienda</a>
        </div>
    </section>

<?php if ($clearCart): ?>
<script>
try { localStorage.removeItem('store_cart'); } catch (e) {}
</script>
<?php endif; ?>

<?php if ($isSuccess && $order): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const orderRef  = <?php echo json_encode((string)$order['reference']); ?>;
    const calcTotal = <?php echo json_encode(round((float)$order['total'], 2)); ?>;
    const dedupKey  = 'rrbb_tracked_' + orderRef;
    try {
        if (sessionStorage.getItem(dedupKey)) return;
        sessionStorage.setItem(dedupKey, '1');
    } catch (e) {}

    const items = <?php echo json_encode(json_decode((string)$order['items_json'], true) ?: [], JSON_UNESCAPED_UNICODE); ?>;
    const itemCount = items.reduce((s, i) => s + (Number(i.qty) || 1), 0) || 1;

    if (calcTotal > 0 && typeof window.rrbbTrack === 'function') {
        window.rrbbTrack('purchase', {
            orderCode: orderRef,
            total: calcTotal,
            itemCount: itemCount,
            deliveryType: <?php echo json_encode((string)$order['delivery_type']); ?>,
            paymentMethod: 'Mercado Pago',
            isPreorder: false,
            items: items.map(i => ({ item_id: String(i.item_id || i.name), item_name: i.name, price: Number(i.price) || 0, quantity: Number(i.qty) || 1 }))
        });
    }
});
</script>
<?php endif; ?>
</body>
</html>
