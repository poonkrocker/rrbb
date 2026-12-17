<?php
/**
 * carta_gracias.php — Retorno post-pago de Mercado Pago para pedidos de la CARTA.
 *
 * Verifica el estado del pago contra la API oficial de Mercado Pago, sincroniza
 * `carta_mp_orders` + `order_events` + Pizzalog, dispara el evento Purchase y
 * redirige / habilita el envío inmediato del pedido ya pagado por WhatsApp.
 */

declare(strict_types=1);
session_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/_mp_store_helpers.php';
require_once __DIR__ . '/_mp_carta_helpers.php';
date_default_timezone_set('America/Argentina/Cordoba');

$isDemo    = !empty($_GET['demo']);
$ref       = trim((string)($_GET['ref'] ?? ($_GET['external_reference'] ?? '')));
$paymentId = trim((string)($_GET['payment_id'] ?? ($_GET['collection_id'] ?? '')));
$qsStatus  = strtolower(trim((string)($_GET['status'] ?? ($_GET['collection_status'] ?? ''))));
$order     = null;
$status    = '';

if ($ref !== '') {
    try {
        ensureCartaMpOrdersSchema($pdo);
        $st = $pdo->prepare("SELECT * FROM carta_mp_orders WHERE reference = ? LIMIT 1");
        $st->execute([$ref]);
        $order = $st->fetch(PDO::FETCH_ASSOC) ?: null;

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
                    $sync = rrbbSyncCartaMpOrderPayment(
                        $pdo,
                        isset($config) && is_array($config) ? $config : null,
                        (string)$order['reference'],
                        $paymentId,
                        strtolower(trim((string)($pay['status'] ?? 'pending'))),
                        trim((string)($pay['status_detail'] ?? '')),
                        round((float)($pay['transaction_amount'] ?? 0), 2),
                        strtoupper(trim((string)($pay['currency_id'] ?? 'ARS')))
                    );
                    if (!empty($sync['order'])) {
                        $order = $sync['order'];
                    } else {
                        $st->execute([$ref]);
                        $order = $st->fetch(PDO::FETCH_ASSOC) ?: $order;
                    }
                }
            }
        } elseif ($order && $order['status'] === 'pending' && in_array($qsStatus, ['rejected', 'cancelled', 'failure'], true)) {
            $status = ($qsStatus === 'failure') ? 'rejected' : $qsStatus;
        }
    } catch (Throwable $e) {
        error_log('carta_gracias sync error: ' . $e->getMessage());
    }
}

if ($order && $status === '') {
    $status = strtolower((string)$order['status']);
    if ($status === 'demo') $isDemo = true;
} elseif (!$order && $isDemo) {
    $status = 'demo';
}

$isApproved = ($status === 'approved');
$isPending  = in_array($status, ['pending', 'in_process'], true);
$canSendWa  = ($order !== null) && ($isApproved || $isDemo || $isPending);
$autoWa     = ($order !== null) && ($isApproved || $isDemo);
$clearCart  = ($isApproved || $isDemo || $isPending);
$waUrl      = $canSendWa ? rrbbBuildCartaMpWaUrl($order, true) : '';

if ($isDemo) {
    $badge    = '🧪 MODO DEMO';
    $badgeCls = 'is-pending';
    $title    = 'Pago de prueba registrado';
    $msg      = 'No hay un Access Token de Mercado Pago configurado en este entorno, así que no se realizó ningún cobro real. Podés probar el envío a WhatsApp desde el botón de abajo.';
} elseif ($isApproved) {
    $badge    = '✓ PAGO APROBADO';
    $badgeCls = 'is-ok';
    $title    = '¡Pago confirmado!';
    $msg      = 'Recibimos tu pago en Mercado Pago. Ahora abrimos WhatsApp para que nos mandes el pedido y lo pongamos en marcha enseguida.';
} elseif ($isPending) {
    $badge    = '⏳ PAGO PENDIENTE';
    $badgeCls = 'is-pending';
    $title    = 'Tu pago está en proceso';
    $msg      = 'Mercado Pago todavía está acreditando tu pago. Podés enviarnos el pedido por WhatsApp ahora y lo confirmamos apenas se acredite.';
} elseif (in_array($status, ['rejected', 'cancelled'], true)) {
    $badge    = '✕ NO COMPLETADO';
    $badgeCls = 'is-err';
    $title    = 'El pago no se completó';
    $msg      = 'No se realizó ningún cobro y tu carrito sigue guardado. Podés volver a la carta para reintentar o elegir otro medio de pago.';
} else {
    $badge    = 'ESTADO DEL PEDIDO';
    $badgeCls = 'is-pending';
    $title    = 'Revisá tu pedido';
    $msg      = 'No pudimos verificar el comprobante automáticamente. Si ya pagaste, escribinos por WhatsApp con el número de pedido.';
}

$__in_carta_dir = (basename(dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? ''))) === 'carta');
$__carta_url    = $__in_carta_dir ? './' : 'carta/';
$analytics_source            = 'carta';
$track_endpoint              = $__in_carta_dir ? 'track.php' : 'carta/track.php';
$analytics_skip_auto_view    = true;
$analytics_defer_third_party = false;

$totalFmt = '';
if ($order) {
    $n = round((float)$order['total'], 2);
    $totalFmt = (floor($n) == $n) ? number_format($n, 0, ',', '.') : number_format($n, 2, ',', '.');
}
?>
<!DOCTYPE html>
<html lang="es-AR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?> — Pizzería Arrabbiata</title>
    <link rel="icon" type="image/png" href="favicon.png">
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
            color: #2b1a0a;
            font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif;
        }
        .cg-card {
            background: #F8F6F2;
            border: 1.5px solid #dfd3bd;
            border-radius: 18px;
            box-shadow: 0 12px 32px rgba(43, 26, 10, .10);
            max-width: 480px;
            width: 100%;
            padding: 32px 24px 28px;
            text-align: center;
        }
        .cg-logo {
            width: 190px;
            aspect-ratio: 340 / 108;
            height: auto;
            display: block;
            margin: 0 auto 14px;
        }
        .cg-badge {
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
        .cg-badge.is-ok      { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .cg-badge.is-pending { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
        .cg-badge.is-err     { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        h1 {
            font-family: 'Alberdini', Georgia, serif;
            font-weight: normal;
            color: #CC1414;
            font-size: clamp(1.75rem, 6vw, 2.2rem);
            line-height: 1.1;
            margin-bottom: 10px;
        }
        .cg-msg {
            font-size: .98rem;
            line-height: 1.55;
            color: #4a3520;
            margin-bottom: 18px;
        }
        .cg-summary {
            background: #fff;
            border: 1px solid #e6dbc7;
            border-radius: 12px;
            padding: 14px 16px;
            text-align: left;
            margin-bottom: 20px;
            font-size: .9rem;
            line-height: 1.5;
        }
        .cg-summary-row {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            padding: 3px 0;
        }
        .cg-summary-row strong { color: #2b1a0a; }
        .cg-wa-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            min-height: 50px;
            padding: 13px 20px;
            border-radius: 12px;
            background: #25D366;
            color: #fff;
            text-decoration: none;
            font-weight: 700;
            font-size: 1rem;
            box-shadow: 0 4px 14px rgba(37, 211, 102, .32);
            transition: transform .15s ease, background .15s ease;
        }
        .cg-wa-btn:hover { background: #1db954; transform: translateY(-1px); }
        .cg-hint {
            margin-top: 10px;
            font-size: .82rem;
            color: #6b543c;
        }
        .cg-back {
            display: inline-block;
            margin-top: 18px;
            color: #1A5FBF;
            font-weight: 700;
            font-size: .92rem;
            text-decoration: none;
            padding: 8px 14px;
            border-radius: 8px;
        }
        .cg-back:hover { background: rgba(26, 95, 191, .08); text-decoration: underline; }
    </style>
</head>
<body>
<?php renderAnalyticsBodyNoscript(); ?>
    <main class="cg-card">
        <img class="cg-logo" src="https://arrabbiata.com.ar/Uploads/logoborde.png" alt="Pizzería Arrabbiata" width="340" height="108">
        <div class="cg-badge <?php echo $badgeCls; ?>"><?php echo htmlspecialchars($badge, ENT_QUOTES, 'UTF-8'); ?></div>
        <h1><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h1>
        <p class="cg-msg"><?php echo htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'); ?></p>

        <?php if ($order): ?>
            <div class="cg-summary">
                <div class="cg-summary-row"><span>Pedido</span><strong>#<?php echo htmlspecialchars((string)$order['reference'], ENT_QUOTES, 'UTF-8'); ?></strong></div>
                <div class="cg-summary-row"><span>Cliente</span><strong><?php echo htmlspecialchars((string)$order['customer_name'], ENT_QUOTES, 'UTF-8'); ?></strong></div>
                <div class="cg-summary-row"><span>Entrega</span><strong><?php echo $order['delivery_type'] === 'envio' ? '🛵 Envío a domicilio' : '🏪 Retiro en local'; ?></strong></div>
                <div class="cg-summary-row"><span>Horario</span><strong><?php echo htmlspecialchars((string)($order['pickup_time'] ?: 'Ahora'), ENT_QUOTES, 'UTF-8'); ?></strong></div>
                <div class="cg-summary-row"><span>Total pagado</span><strong>$<?php echo htmlspecialchars($totalFmt, ENT_QUOTES, 'UTF-8'); ?></strong></div>
            </div>
        <?php endif; ?>

        <?php if ($canSendWa && $waUrl !== ''): ?>
            <a id="cgWaLink" class="cg-wa-btn" href="<?php echo htmlspecialchars($waUrl, ENT_QUOTES, 'UTF-8'); ?>">
                📲 Enviar pedido por WhatsApp ahora
            </a>
            <?php if ($autoWa): ?>
                <p class="cg-hint" id="cgAutoHint">Abriendo WhatsApp automáticamente en unos instantes… Si no se abre solo, tocá el botón verde.</p>
            <?php endif; ?>
        <?php endif; ?>

        <a class="cg-back" href="<?php echo htmlspecialchars($__carta_url, ENT_QUOTES, 'UTF-8'); ?>">← Volver a la carta</a>
    </main>

<?php if ($clearCart): ?>
<script>
try { localStorage.removeItem('cart'); } catch (e) {}
</script>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var orderRef   = <?php echo json_encode($order ? (string)$order['reference'] : $ref); ?>;
    var isApproved = <?php echo json_encode($isApproved); ?>;
    var isFailed   = <?php echo json_encode(in_array($status, ['rejected', 'cancelled'], true)); ?>;
    var autoWa     = <?php echo json_encode($autoWa); ?>;
    var waUrl      = <?php echo json_encode($waUrl); ?>;

    if (isApproved && orderRef) {
        var dedupKey = 'rrbb_carta_mp_tracked_' + orderRef;
        var already = false;
        try {
            if (localStorage.getItem(dedupKey) || sessionStorage.getItem(dedupKey)) already = true;
            else {
                sessionStorage.setItem(dedupKey, '1');
                localStorage.setItem(dedupKey, '1');
            }
        } catch (e) {}

        if (!already) {
            var calcTotal = <?php echo json_encode($order ? round((float)$order['total'], 2) : 0); ?>;
            var rawItems  = <?php echo json_encode($order ? (json_decode((string)$order['items_json'], true) ?: []) : [], JSON_UNESCAPED_UNICODE); ?>;
            var itemCount = rawItems.reduce(function(s, i) { return s + (Number(i.qty) || 1); }, 0) || 1;
            if (calcTotal > 0 && typeof window.rrbbTrack === 'function') {
                window.rrbbTrack('purchase', {
                    orderCode: orderRef,
                    total: calcTotal,
                    itemCount: itemCount,
                    deliveryType: <?php echo json_encode($order ? (string)$order['delivery_type'] : ''); ?>,
                    paymentMethod: 'Mercado Pago',
                    isPreorder: false,
                    items: rawItems.map(function(i) {
                        return { item_id: String(i.item_id || i.name), item_name: i.name, price: Number(i.price) || 0, quantity: Number(i.qty) || 1 };
                    })
                });
            }
            if (typeof window.rrbbTrackBeacon === 'function') {
                window.rrbbTrackBeacon({ type: 'funnel', step: 'mp_payment_ok', item_name: orderRef, value: calcTotal });
            }
        }
    } else if (isFailed && typeof window.rrbbTrackBeacon === 'function') {
        window.rrbbTrackBeacon({ type: 'funnel', step: 'mp_payment_fail', item_name: <?php echo json_encode($status . ($ref ? ':' . $ref : '')); ?> });
    }

    if (autoWa && waUrl) {
        setTimeout(function() {
            window.location.href = waUrl;
        }, 1200);
    }
});
</script>
</body>
</html>
