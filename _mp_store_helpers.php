<?php
/**
 * _mp_store_helpers.php — Helpers compartidos de Mercado Pago (Checkout API / Bricks)
 *                         y sincronización transaccional de `store_orders` + `order_events`.
 */

declare(strict_types=1);

if (!function_exists('rrbbGetMpConfig')) {
    function rrbbGetMpConfig(?array $config = null): array {
        $cfg = is_array($config) ? $config : [];

        $accessToken = trim((string)(
            $cfg['mercadopago']['access_token']
            ?? $cfg['mercadopago']['mp_access_token']
            ?? $cfg['mp_access_token']
            ?? getenv('MP_ACCESS_TOKEN')
            ?: ''
        ));

        $publicKey = trim((string)(
            $cfg['mercadopago']['public_key']
            ?? $cfg['mercadopago']['mp_public_key']
            ?? $cfg['mp_public_key']
            ?? getenv('MP_PUBLIC_KEY')
            ?: ''
        ));

        $webhookSecret = trim((string)(
            $cfg['mercadopago']['webhook_secret']
            ?? $cfg['mercadopago']['mp_webhook_secret']
            ?? $cfg['mp_webhook_secret']
            ?? getenv('MP_WEBHOOK_SECRET')
            ?: ''
        ));

        $isSandbox = ($accessToken !== '' && stripos($accessToken, 'TEST-') === 0)
                  || ($publicKey   !== '' && stripos($publicKey,   'TEST-') === 0);

        return [
            'access_token'   => $accessToken,
            'public_key'     => $publicKey,
            'webhook_secret' => $webhookSecret,
            'has_token'      => ($accessToken !== ''),
            'has_public_key' => ($publicKey !== ''),
            'has_secret'     => ($webhookSecret !== ''),
            'is_ready'       => ($accessToken !== ''),
            'is_sandbox'     => $isSandbox,
        ];
    }
}

if (!function_exists('rrbbTrackSecretKey')) {
    /**
     * Obtiene la clave privada para HMAC de tracking/analytics sin secretos hardcodeados.
     */
    function rrbbTrackSecretKey(?array $config = null): ?string {
        $cfg = is_array($config) ? $config : [];
        $candidates = [
            $cfg['track_salt'] ?? null,
            $cfg['votes_secret'] ?? null,
            getenv('RRBB_TRACK_SALT') ?: null,
            $cfg['db']['password'] ?? null,
        ];
        $forbidden = [
            'cambia-esto',
            'changeme',
        ];
        foreach ($candidates as $cand) {
            if (!is_string($cand)) continue;
            $val = trim($cand);
            if ($val === '' || strlen($val) < 12) continue;
            if (in_array(strtolower($val), $forbidden, true)) continue;
            if (preg_match('/^rrbb-(track|votes)-/i', $val)) continue;
            return $val;
        }
        return null;
    }
}

if (!function_exists('ensureStoreOrdersSchema')) {
    function ensureStoreOrdersSchema(PDO $pdo): void {
        try {
            $cols = [];
            foreach ($pdo->query("SHOW COLUMNS FROM store_orders")->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $cols[$c['Field']] = true;
            }
            $required = ['mp_status_detail', 'session_id', 'utm_source', 'utm_medium', 'utm_campaign', 'click_id'];
            $missing = array_values(array_diff($required, array_keys($cols)));
            if (empty($missing)) {
                return;
            }
            foreach ($missing as $col) {
                if ($col === 'mp_status_detail') {
                    $pdo->exec("ALTER TABLE store_orders ADD COLUMN mp_status_detail VARCHAR(64) NULL AFTER mp_payment_id");
                } elseif ($col === 'session_id') {
                    $pdo->exec("ALTER TABLE store_orders ADD COLUMN session_id VARCHAR(40) NULL AFTER stock_deducted");
                } elseif ($col === 'utm_source') {
                    $pdo->exec("ALTER TABLE store_orders ADD COLUMN utm_source VARCHAR(64) NULL AFTER session_id");
                } elseif ($col === 'utm_medium') {
                    $pdo->exec("ALTER TABLE store_orders ADD COLUMN utm_medium VARCHAR(64) NULL AFTER utm_source");
                } elseif ($col === 'utm_campaign') {
                    $pdo->exec("ALTER TABLE store_orders ADD COLUMN utm_campaign VARCHAR(96) NULL AFTER utm_medium");
                } elseif ($col === 'click_id') {
                    $pdo->exec("ALTER TABLE store_orders ADD COLUMN click_id VARCHAR(120) NULL AFTER utm_campaign");
                }
            }
            return;
        } catch (Throwable $e) {
            // La tabla aún no existe o falta privilegio DDL; intentar CREATE IF NOT EXISTS abajo
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS store_orders (
                id               BIGINT AUTO_INCREMENT PRIMARY KEY,
                reference        VARCHAR(48) NOT NULL UNIQUE,
                customer_name    VARCHAR(140) NOT NULL,
                customer_email   VARCHAR(160) NOT NULL,
                customer_phone   VARCHAR(48) NOT NULL,
                delivery_type    VARCHAR(16) NOT NULL DEFAULT 'retiro',
                address          VARCHAR(255) NULL,
                shipping_cost    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                total            DECIMAL(10,2) NOT NULL,
                items_json       TEXT NOT NULL,
                mp_preference_id VARCHAR(96) NULL,
                mp_payment_id    VARCHAR(64) NULL,
                mp_status_detail VARCHAR(64) NULL,
                status           VARCHAR(24) NOT NULL DEFAULT 'pending',
                stock_deducted   TINYINT(1) NOT NULL DEFAULT 0,
                session_id       VARCHAR(40) NULL,
                utm_source       VARCHAR(64) NULL,
                utm_medium       VARCHAR(64) NULL,
                utm_campaign     VARCHAR(96) NULL,
                click_id         VARCHAR(120) NULL,
                created_at       DATETIME NOT NULL,
                updated_at       DATETIME NOT NULL,
                INDEX idx_created (created_at),
                INDEX idx_status (status),
                INDEX idx_session_id (session_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('rrbbHasMenuNoDeliveryColumn')) {
    /**
     * Comprueba de forma pasiva (sin DDL en runtime) si menu_items.no_delivery existe.
     */
    function rrbbHasMenuNoDeliveryColumn(PDO $pdo): bool {
        try {
            $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'sqlite') {
                $cols = $pdo->query("PRAGMA table_info(menu_items)")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($cols as $c) {
                    if (strtolower((string)($c['name'] ?? '')) === 'no_delivery') {
                        return true;
                    }
                }
                return false;
            }
            $col = $pdo->query("SHOW COLUMNS FROM menu_items LIKE 'no_delivery'")->fetch(PDO::FETCH_ASSOC);
            return (bool)$col;
        } catch (Throwable $e) {
            error_log('menu_items.no_delivery check: ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('ensureMenuItemNoDeliveryColumn')) {
    /**
     * Alias de compatibilidad pasivo: la columna se crea mediante migrations/005_add_menu_item_no_delivery.sql.
     */
    function ensureMenuItemNoDeliveryColumn(PDO $pdo): bool {
        return rrbbHasMenuNoDeliveryColumn($pdo);
    }
}

if (!function_exists('ensureOrderEventsTableForStore')) {
    function ensureOrderEventsTableForStore(PDO $pdo): void {
        try {
            $pdo->query("SELECT 1 FROM order_events LIMIT 0");
            return;
        } catch (Throwable $e) {
            // Intentar crear solo si aún no existe
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS order_events (
                id             BIGINT AUTO_INCREMENT PRIMARY KEY,
                created_at     DATETIME NOT NULL,
                source         VARCHAR(16) NOT NULL DEFAULT 'carta',
                order_code     VARCHAR(24) NULL,
                delivery_type  VARCHAR(16) NULL,
                payment_method VARCHAR(32) NULL,
                total          DECIMAL(10,2) NULL,
                pickup_time    VARCHAR(32) NULL,
                item_count     INT NULL,
                items_json     TEXT NULL,
                ip_hash        CHAR(64) NULL,
                phone_hash     CHAR(64) NULL,
                session_id     VARCHAR(40) NULL,
                is_preorder    TINYINT(1) NOT NULL DEFAULT 0,
                utm_source     VARCHAR(64) NULL,
                utm_campaign   VARCHAR(96) NULL,
                status         VARCHAR(16) NOT NULL DEFAULT 'confirmed',
                INDEX idx_created (created_at),
                INDEX idx_phonehash (phone_hash),
                INDEX idx_ordercode (order_code)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

if (!function_exists('rrbbSyncStoreOrderPayment')) {
    /**
     * Sincroniza de forma atómica e idempotente el estado de un pago de Mercado Pago
     * sobre `store_orders`, stock en `menu_items` y estadísticas en `order_events`.
     */
    function rrbbSyncStoreOrderPayment(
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

        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT * FROM store_orders WHERE reference = ? FOR UPDATE");
            $st->execute([$externalRef]);
            $order = $st->fetch(PDO::FETCH_ASSOC);

            if (!$order) {
                $pdo->commit();
                return ['found' => false, 'status' => $mpStatus];
            }

            $expectedTotal = round((float)$order['total'], 2);
            $effectiveStatus = $mpStatus;

            // Validar moneda y monto antes de marcar como aprobado
            if ($mpStatus === 'approved') {
                if ($currencyId !== '' && $currencyId !== 'ARS') {
                    error_log("MP currency mismatch en {$externalRef}: esperada ARS, recibida {$currencyId}");
                    $effectiveStatus = 'amount_mismatch';
                } elseif ($paidAmount > 0 && ($paidAmount + 0.01) < $expectedTotal) {
                    error_log("MP amount mismatch en {$externalRef}: esperado {$expectedTotal}, pagado {$paidAmount}");
                    $effectiveStatus = 'amount_mismatch';
                }
            }

            $wasDeducted  = !empty($order['stock_deducted']);
            $needDeduct   = ($effectiveStatus === 'approved' && !$wasDeducted);
            $needRestore  = (in_array($effectiveStatus, ['refunded', 'charged_back'], true) && $wasDeducted);
            $nextDeducted = $wasDeducted ? 1 : 0;
            if ($needDeduct)  $nextDeducted = 1;
            if ($needRestore) $nextDeducted = 0;

            $nowStr = date('Y-m-d H:i:s');
            $up = $pdo->prepare("
                UPDATE store_orders
                SET status = ?, mp_payment_id = ?, mp_status_detail = ?, stock_deducted = ?, updated_at = ?
                WHERE id = ?
            ");
            $up->execute([
                $effectiveStatus,
                $paymentId !== '' ? $paymentId : $order['mp_payment_id'],
                $statusDetail !== '' ? $statusDetail : $order['mp_status_detail'],
                $nextDeducted,
                $nowStr,
                (int)$order['id'],
            ]);

            if ($needDeduct || $needRestore) {
                $itemsList = json_decode((string)$order['items_json'], true);
                if (is_array($itemsList)) {
                    $sqlStock = $needDeduct
                        ? "UPDATE menu_items SET secondary_price = GREATEST(0, secondary_price - ?) WHERE id = ? AND secondary_price IS NOT NULL"
                        : "UPDATE menu_items SET secondary_price = secondary_price + ? WHERE id = ? AND secondary_price IS NOT NULL";
                    $stockSt = $pdo->prepare($sqlStock);
                    foreach ($itemsList as $it) {
                        if (empty($it['variant_id']) && !empty($it['item_id']) && !empty($it['qty'])) {
                            $stockSt->execute([(int)$it['qty'], (int)$it['item_id']]);
                        }
                    }
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        // Registrar venta confirmada en order_events (idempotente por order_code de hasta 24 chars)
        if ($effectiveStatus === 'approved') {
            try {
                ensureOrderEventsTableForStore($pdo);
                $orderCode = substr($externalRef, 0, 24);
                $chk = $pdo->prepare("SELECT id FROM order_events WHERE order_code = ? LIMIT 1");
                $chk->execute([$orderCode]);
                if (!$chk->fetchColumn()) {
                    $itemsList  = json_decode((string)$order['items_json'], true) ?: [];
                    $itemCount  = 0;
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

                    $rawDigits = preg_replace('/\D+/', '', (string)($order['customer_phone'] ?? ''));
                    $secretKey = rrbbTrackSecretKey($config);
                    $phoneHash = ($secretKey !== null && strlen($rawDigits) >= 7)
                        ? hash_hmac('sha256', substr($rawDigits, -10), $secretKey)
                        : null;
                    $ordSid  = substr(preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)($order['session_id'] ?? '')), 0, 40) ?: null;
                    $ordUtmS = substr(trim((string)($order['utm_source'] ?? '')), 0, 64) ?: null;
                    $ordUtmC = substr(trim((string)($order['utm_campaign'] ?? '')), 0, 96) ?: null;

                    $insEv = $pdo->prepare("
                        INSERT INTO order_events
                            (created_at, source, order_code, delivery_type, payment_method, total,
                             pickup_time, item_count, items_json, phone_hash, session_id, is_preorder,
                             utm_source, utm_campaign, status)
                        VALUES (?, 'tienda', ?, ?, 'Mercado Pago', ?, 'Tienda Online', ?, ?, ?, ?, 0, ?, ?, 'confirmed')
                    ");
                    $insEv->execute([
                        date('Y-m-d H:i:s'),
                        $orderCode,
                        (string)$order['delivery_type'],
                        $paidAmount > 0 ? $paidAmount : (float)$order['total'],
                        max(1, $itemCount),
                        json_encode($cleanItems, JSON_UNESCAPED_UNICODE),
                        $phoneHash,
                        $ordSid,
                        $ordUtmS,
                        $ordUtmC,
                    ]);
                }
            } catch (Throwable $evErr) {
                error_log('rrbbSyncStoreOrderPayment order_events error: ' . $evErr->getMessage());
            }
        }

        return [
            'found'  => true,
            'status' => $effectiveStatus,
            'order'  => $order,
        ];
    }
}
