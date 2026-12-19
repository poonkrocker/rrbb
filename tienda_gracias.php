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

$isNoDelivery = ($order && ($order['delivery_type'] ?? '') === 'sin_entrega');

if ($isDemo) {
    $badge     = '🧪 MODO DEMO';
    $badgeCls  = 'is-pending';
    $title     = 'Pedido de prueba registrado';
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
        'approved'   => $isNoDelivery
            ? 'Recibimos tu pago y tu compra ya quedó registrada a tu nombre. No requiere retiro ni envío; ante cualquier duda nos comunicamos a los datos que dejaste.'
            : 'Recibimos tu pago y ya estamos preparando tu pedido. Nos comunicaremos con vos a los datos que dejaste.',
        'pending'    => $isNoDelivery
            ? 'Cuando se acredite el pago, tu compra quedará confirmada a tu nombre. Si tenés dudas, escribinos por WhatsApp.'
            : 'Cuando se acredite el pago, vamos a preparar tu pedido. Si tenés dudas, escribinos por WhatsApp.',
        'in_process' => 'Mercado Pago está revisando el pago. Te avisamos apenas se acredite.',
        'rejected'   => 'No pudimos procesar el pago. Tu carrito sigue guardado para que puedas intentarlo de nuevo.',
        'cancelled'  => 'El pago fue cancelado. Tu carrito sigue guardado por si querés volver a intentarlo.',
        ''           => 'No encontramos el comprobante de ese pedido. Si ya pagaste, escribinos por WhatsApp.',
    ];
    $title     = $titles[$status] ?? $titles[''];
    $msg       = $messages[$status] ?? $messages[''];
    $isSuccess = ($status === 'approved');
    $clearCart = in_array($status, ['approved', 'pending', 'in_process'], true);
    $badge     = $isSuccess ? '✓ PAGO APROBADO' : (in_array($status, ['rejected', 'cancelled'], true) ? '✕ NO COMPLETADO' : '⏳ ESTADO DEL PAGO');
    $badgeCls  = $isSuccess ? 'is-ok' : (in_array($status, ['rejected', 'cancelled'], true) ? 'is-err' : 'is-pending');
}

$totalFmt = '';
if ($total !== '' && is_numeric($total)) {
    $n = round((float)$total, 2);
    $totalFmt = (floor($n) == $n) ? number_format($n, 0, ',', '.') : number_format($n, 2, ',', '.');
}

$__in_tienda_dir  = (basename(dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? ''))) === 'tienda');
$__store_home_url = $__in_tienda_dir ? './' : 'tienda/';
$analytics_source            = 'tienda';
$track_endpoint              = $__in_tienda_dir ? 'track.php' : 'carta/track.php';
$analytics_skip_auto_view    = true;
$analytics_defer_third_party = false;
?>
<!DOCTYPE html>
<html lang="es-AR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?> — Pizzería Arrabbiata</title>
    <link rel="icon" type="image/png" href="favicon.png"/>
<?php require __DIR__ . '/_analytics.php'; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap" media="print" onload="this.media='all'">
    <style>
        @font-face {
            font-family: 'Alberdini';
            src: url('rrbb.woff2') format('woff2'), url('rrbb.woff') format('woff');
            font-weight: normal;
            font-style: normal;
            font-display: swap;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
            background: #F0E6D0;
            color: #2B1A0A;
            font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif;
        }
        .tg-card {
            background: #F8F6F2;
            border: 1.5px solid #DFD3BD;
            border-radius: 18px;
            box-shadow: 0 12px 32px rgba(43, 26, 10, .10);
            max-width: 480px;
            width: 100%;
            padding: 32px 24px 28px;
            text-align: center;
        }
        .tg-logo {
            width: 190px;
            aspect-ratio: 340 / 108;
            height: auto;
            display: block;
            margin: 0 auto 14px;
        }
        .tg-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: 999px;
            font-size: .78rem;
            font-weight: 700;
            letter-spacing: .04em;
            margin-bottom: 12px;
        }
        .tg-badge.is-ok      { background: #DCFCE7; color: #166534; border: 1px solid #86EFAC; }
        .tg-badge.is-pending { background: #FEF3C7; color: #92400E; border: 1px solid #FCD34D; }
        .tg-badge.is-err     { background: #FEE2E2; color: #991B1B; border: 1px solid #FCA5A5; }
        h1 {
            font-family: 'Alberdini', Georgia, serif;
            font-weight: normal;
            color: #CC1414;
            font-size: clamp(1.75rem, 6vw, 2.2rem);
            line-height: 1.1;
            margin-bottom: 10px;
        }
        .tg-msg {
            font-size: .98rem;
            line-height: 1.55;
            color: #4A3520;
            margin-bottom: 18px;
        }
        .tg-summary {
            background: #fff;
            border: 1px solid #E6DBC7;
            border-radius: 12px;
            padding: 14px 16px;
            text-align: left;
            margin-bottom: 20px;
            font-size: .9rem;
            line-height: 1.5;
        }
        .tg-summary-row {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            padding: 3px 0;
        }
        .tg-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            min-height: 48px;
            padding: 12px 22px;
            border-radius: 12px;
            background: #CC1414;
            color: #fff;
            text-decoration: none;
            font-weight: 700;
            font-size: .96rem;
            box-shadow: 0 4px 14px rgba(204, 20, 20, .28);
            transition: background .15s ease, transform .15s ease;
        }
        .tg-btn:hover { background: #A50E0E; transform: translateY(-1px); }
        .tg-wa-link {
            display: inline-block;
            margin-top: 14px;
            color: #166534;
            font-weight: 700;
            font-size: .88rem;
            text-decoration: none;
        }
        .tg-wa-link:hover { text-decoration: underline; }
    </style>
</head>
<body>
<?php renderAnalyticsBodyNoscript(); ?>
    <main class="tg-card">
        <img class="tg-logo" src="https://arrabbiata.com.ar/Uploads/logoborde.png" alt="Pizzería Arrabbiata" width="340" height="108">
        <div class="tg-badge <?php echo $badgeCls; ?>"><?php echo htmlspecialchars($badge, ENT_QUOTES, 'UTF-8'); ?></div>
        <h1><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h1>
        <p class="tg-msg"><?php echo htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'); ?></p>

        <?php if ($ref): ?>
            <div class="tg-summary">
                <div class="tg-summary-row"><span>N° de pedido</span><strong>#<?php echo htmlspecialchars($ref, ENT_QUOTES, 'UTF-8'); ?></strong></div>
                <?php if ($order): ?>
                    <div class="tg-summary-row"><span>Entrega</span><strong><?php echo $order['delivery_type'] === 'envio' ? '🛵 Envío a domicilio' : ($order['delivery_type'] === 'sin_entrega' ? '🎟️ Sin retiro ni envío' : '🏪 Retiro en local'); ?></strong></div>
                <?php endif; ?>
                <?php if ($totalFmt !== ''): ?>
                    <div class="tg-summary-row"><span>Total</span><strong>$<?php echo htmlspecialchars($totalFmt, ENT_QUOTES, 'UTF-8'); ?></strong></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <a class="tg-btn" href="<?php echo htmlspecialchars($__store_home_url, ENT_QUOTES, 'UTF-8'); ?>">← Volver a la tienda</a>
        <a class="tg-wa-link" href="https://wa.me/5493517548030?text=<?php echo rawurlencode('Hola Arrabbiata, te escribo por mi pedido de la tienda #' . $ref); ?>" target="_blank" rel="noopener">¿Consultas? Escribinos por WhatsApp</a>
    </main>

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
        if (localStorage.getItem(dedupKey) || sessionStorage.getItem(dedupKey)) return;
        sessionStorage.setItem(dedupKey, '1');
        localStorage.setItem(dedupKey, '1');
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
