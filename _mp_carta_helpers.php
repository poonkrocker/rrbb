<?php
/**
 * _mp_carta_helpers.php — Helpers de Mercado Pago para pedidos de la CARTA
 *                         (solo disponible con el local abierto).
 *
 * Crea y sincroniza `carta_mp_orders` de forma atómica e idempotente con
 * `order_events` y Pizzalog, y construye el link de WhatsApp post-pago.
 */

declare(strict_types=1);

require_once __DIR__ . '/_mp_store_helpers.php';

if (!function_exists('ensureCartaMpOrdersSchema')) {
    function ensureCartaMpOrdersSchema(PDO $pdo): void {
        try {
            $pdo->query("SELECT 1 FROM carta_mp_orders LIMIT 0");
            return;
        } catch (Throwable $e) {
            // Intentar crear solo si aún no existe
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS carta_mp_orders (
                id               BIGINT AUTO_INCREMENT PRIMARY KEY,
                reference        VARCHAR(24) NOT NULL UNIQUE,
                customer_name    VARCHAR(140) NOT NULL,
                customer_phone   VARCHAR(48) NOT NULL,
                delivery_type    VARCHAR(16) NOT NULL DEFAULT 'retiro',
                address          VARCHAR(255) NULL,
                pickup_time      VARCHAR(48) NULL,
                extra_comments   TEXT NULL,
                items_json       TEXT NOT NULL,
                wa_message       TEXT NOT NULL,
                subtotal         DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                shipping_cost    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                surcharge        DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                total            DECIMAL(10,2) NOT NULL,
                mp_preference_id VARCHAR(96) NULL,
                mp_payment_id    VARCHAR(64) NULL,
                mp_status_detail VARCHAR(64) NULL,
                status           VARCHAR(24) NOT NULL DEFAULT 'pending',
                pizzalog_synced  TINYINT(1) NOT NULL DEFAULT 0,
                session_id       VARCHAR(40) NULL,
                utm_source       VARCHAR(64) NULL,
                utm_campaign     VARCHAR(96) NULL,
                ip_hash          CHAR(64) NULL,
                created_at       DATETIME NOT NULL,
                updated_at       DATETIME NOT NULL,
                INDEX idx_created (created_at),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('rrbbBuildCartaMpWaUrl')) {
    function rrbbBuildCartaMpWaUrl(array $order, bool $includeApprovedStamp = true): string {
        $msg = trim((string)($order['wa_message'] ?? ''));
        $status = strtolower((string)($order['status'] ?? 'pending'));
        $payId  = trim((string)($order['mp_payment_id'] ?? ''));

        if ($includeApprovedStamp && in_array($status, ['approved', 'demo'], true)) {
            $stamp = ($status === 'demo')
                ? "\n\n🧪 *PAGO DEMO DE PRUEBA (sin cobro real)*"
                : ("\n\n✅ *PAGO APROBADO POR MERCADO PAGO*" . ($payId !== '' ? " (Comprobante #{$payId})" : ''));
            if (strpos($msg, 'PAGO APROBADO POR MERCADO PAGO') === false && strpos($msg, 'PAGO DEMO DE PRUEBA') === false) {
                $msg .= $stamp;
            }
        } elseif ($status === 'pending' || $status === 'in_process') {
            if (strpos($msg, 'PENDIENTE EN MERCADO PAGO') === false) {
                $msg .= "\n\n⏳ *PAGO PENDIENTE EN MERCADO PAGO*" . ($payId !== '' ? " (Op. #{$payId})" : '');
            }
        }

        return 'https://wa.me/5493517548030?text=' . rawurlencode($msg);
    }
}

if (!function_exists('rrbbSyncCartaMpOrderPayment')) {
    /**
     * Sincroniza atómicamente el estado de un pago de Mercado Pago sobre `carta_mp_orders`,
     * registra la venta en `order_events` (idempotente) y la envía a Pizzalog una sola vez.
     */
    function rrbbSyncCartaMpOrderPayment(
        PDO $pdo,
        ?array $config,
        string $externalRef,
        string $paymentId,
        string $mpStatus,
        string $statusDetail,
        float $paidAmount,
        string $currencyId = 'ARS'
    ): array {
        $mpStatus     = strtolower(trim($mpStatus ?: 'pending'));
        $statusDetail = substr(trim($statusDetail), 0, 64);
        $currencyId   = strtoupper(trim($currencyId ?: 'ARS'));
        $paidAmount   = round($paidAmount, 2);

        $order           = null;
        $effectiveStatus = $mpStatus;
        $shouldSyncPlog  = false;

        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT * FROM carta_mp_orders WHERE reference = ? FOR UPDATE");
            $st->execute([$externalRef]);
            $order = $st->fetch(PDO::FETCH_ASSOC);

            if (!$order) {
                $pdo->commit();
                return ['found' => false, 'status' => $mpStatus];
            }

            $expectedTotal = round((float)$order['total'], 2);
            if ($mpStatus === 'approved') {
                if ($currencyId !== '' && $currencyId !== 'ARS') {
                    error_log("Carta MP currency mismatch en {$externalRef}: esperada ARS, recibida {$currencyId}");
                    $effectiveStatus = 'amount_mismatch';
                } elseif ($paidAmount > 0 && ($paidAmount + 0.01) < $expectedTotal) {
                    error_log("Carta MP amount mismatch en {$externalRef}: esperado {$expectedTotal}, pagado {$paidAmount}");
                    $effectiveStatus = 'amount_mismatch';
                }
            }

            $alreadySynced  = !empty($order['pizzalog_synced']);
            $shouldSyncPlog = ($effectiveStatus === 'approved' && !$alreadySynced);
            $nextSynced     = ($alreadySynced || $shouldSyncPlog) ? 1 : 0;

            $nowStr = date('Y-m-d H:i:s');
            $up = $pdo->prepare("
                UPDATE carta_mp_orders
                SET status = ?, mp_payment_id = ?, mp_status_detail = ?, pizzalog_synced = ?, updated_at = ?
                WHERE id = ?
            ");
            $up->execute([
                $effectiveStatus,
                $paymentId !== '' ? $paymentId : $order['mp_payment_id'],
                $statusDetail !== '' ? $statusDetail : $order['mp_status_detail'],
                $nextSynced,
                $nowStr,
                (int)$order['id'],
            ]);

            $order['status']           = $effectiveStatus;
            $order['mp_payment_id']    = $paymentId !== '' ? $paymentId : $order['mp_payment_id'];
            $order['mp_status_detail'] = $statusDetail !== '' ? $statusDetail : $order['mp_status_detail'];
            $order['pizzalog_synced']  = $nextSynced;

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        if ($effectiveStatus === 'approved' && $order) {
            $itemsList = json_decode((string)$order['items_json'], true) ?: [];
            $itemCount = 0;
            $cleanItems = [];
            foreach ($itemsList as $it) {
                $q = max(1, (int)($it['qty'] ?? 1));
                $itemCount += $q;
                $cleanItems[] = [
                    'name'  => (string)($it['name'] ?? ''),
                    'qty'   => $q,
                    'price' => (float)($it['price'] ?? 0),
                ];
            }

            // 1. Registrar en order_events (idempotente por order_code)
            try {
                ensureOrderEventsTableForStore($pdo);
                $orderCode = substr((string)$order['reference'], 0, 24);
                $chk = $pdo->prepare("SELECT id FROM order_events WHERE order_code = ? LIMIT 1");
                $chk->execute([$orderCode]);
                if (!$chk->fetchColumn()) {
                    $rawDigits = preg_replace('/\D+/', '', (string)($order['customer_phone'] ?? ''));
                    $secretKey = rrbbTrackSecretKey($config);
                    $phoneHash = ($secretKey !== null && strlen($rawDigits) >= 7)
                        ? hash_hmac('sha256', substr($rawDigits, -10), $secretKey)
                        : null;

                    $insEv = $pdo->prepare("
                        INSERT INTO order_events
                            (created_at, source, order_code, delivery_type, payment_method, total,
                             pickup_time, item_count, items_json, ip_hash, phone_hash, session_id,
                             is_preorder, utm_source, utm_campaign, status)
                        VALUES (?, 'carta', ?, ?, 'Mercado Pago', ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, 'confirmed')
                    ");
                    $insEv->execute([
                        date('Y-m-d H:i:s'),
                        $orderCode,
                        (string)$order['delivery_type'],
                        $paidAmount > 0 ? $paidAmount : (float)$order['total'],
                        substr((string)($order['pickup_time'] ?? 'Ahora'), 0, 32),
                        max(1, $itemCount),
                        json_encode($cleanItems, JSON_UNESCAPED_UNICODE),
                        $order['ip_hash'] ?: null,
                        $phoneHash,
                        $order['session_id'] ?: null,
                        $order['utm_source'] ?: null,
                        $order['utm_campaign'] ?: null,
                    ]);
                }
            } catch (Throwable $evErr) {
                error_log('rrbbSyncCartaMpOrderPayment order_events error: ' . $evErr->getMessage());
            }

            // 2. Sincronizar con Pizzalog (una sola vez por pedido aprobado)
            $__extDisabled = !empty($config['disable_external_sync']) || getenv('RRBB_DISABLE_EXTERNAL_SYNC') === '1';
            if ($shouldSyncPlog && !$__extDisabled) {
                try {
                    $pizzalogUrl = 'https://api.pizzalog.net/public/arrabbiata/external-order';
                    $notes = trim((string)($order['extra_comments'] ?? ''));
                    $mpTag = '[#' . $order['reference'] . ' · PAGADO MP' . ($order['mp_payment_id'] ? ' #' . $order['mp_payment_id'] : '') . ']';
                    $notes = $notes !== '' ? ($mpTag . ' ' . $notes) : $mpTag;

                    $payload = json_encode([
                        'order_code'     => (string)$order['reference'],
                        'customer_name'  => (string)$order['customer_name'],
                        'customer_phone' => (string)$order['customer_phone'],
                        'address'        => (string)($order['address'] ?? ''),
                        'notes'          => $notes,
                        'delivery_type'  => (string)$order['delivery_type'],
                        'payment_method' => 'Mercado Pago',
                        'pickup_time'    => (string)($order['pickup_time'] ?? 'Ahora'),
                        'is_preorder'    => false,
                        'total'          => $paidAmount > 0 ? $paidAmount : (float)$order['total'],
                        'items'          => $cleanItems,
                    ], JSON_UNESCAPED_UNICODE);

                    if (function_exists('curl_init')) {
                        $ch = curl_init($pizzalogUrl);
                        curl_setopt_array($ch, [
                            CURLOPT_POST           => true,
                            CURLOPT_POSTFIELDS     => $payload,
                            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                            CURLOPT_RETURNTRANSFER => true,
                            CURLOPT_TIMEOUT        => 5,
                            CURLOPT_CONNECTTIMEOUT => 3,
                        ]);
                        curl_exec($ch);
                        curl_close($ch);
                    } else {
                        $ctx = stream_context_create([
                            'http' => [
                                'method'  => 'POST',
                                'header'  => "Content-Type: application/json\r\n",
                                'content' => $payload,
                                'timeout' => 5,
                            ],
                        ]);
                        @file_get_contents($pizzalogUrl, false, $ctx);
                    }
                } catch (Throwable $syncErr) {
                    error_log('carta_mp Pizzalog sync: ' . $syncErr->getMessage());
                }
            }
        }

        return [
            'found'  => true,
            'status' => $effectiveStatus,
            'order'  => $order,
        ];
    }
}
