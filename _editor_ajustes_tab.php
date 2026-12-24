<?php
/**
 * _editor_ajustes_tab.php — Pestaña "Ajustes y Datos" dentro de editor.php.
 *
 * Diseño armonizado en tarjetas blancas con la pestaña Home.
 * Incluye:
 *   1. Datos de Transferencia y Tienda Online (+ Últimas Compras en Tienda)
 *   2. Envíos por Distancia (Google Maps y Tabla de Cadetes + probador en vivo)
 *   3. Pixel de Meta y Google Analytics
 *   4. Publicar desde GitHub a Producción (Sin FTP)
 */

$__csrf = (string)($_SESSION['csrf_token'] ?? '');
?>
<style>
.ae-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 18px;
    padding-bottom: 14px;
    border-bottom: 2px solid var(--ocre);
}
.ae-header h2 {
    margin: 0 !important;
    text-align: left !important;
    font-size: 2.15rem !important;
    text-shadow: none !important;
}
.ae-sub {
    font-size: 13px;
    color: #6b5340;
    margin: 4px 0 0;
    line-height: 1.45;
}
.ae-links {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.ae-btn-link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 13px;
    border-radius: 6px;
    background: var(--blanco);
    color: var(--azul-elec);
    border: 2px solid var(--azul-elec);
    font-family: var(--font-body);
    font-size: 13px;
    font-weight: 700;
    text-decoration: none;
}
.ae-btn-link:hover { background: var(--azul-elec); color: #fff; }

.ae-card,
.ae-details {
    background: #fff !important;
    border: 2px solid var(--ocre) !important;
    border-radius: 10px !important;
    margin-bottom: 14px !important;
    box-shadow: 0 3px 10px rgba(43, 26, 10, .05) !important;
    overflow: hidden;
}
.ae-details > summary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 14px 18px !important;
    background: #fff !important;
    color: var(--marron) !important;
    font-family: var(--font-display) !important;
    font-size: 1.24rem !important;
    font-weight: normal;
    text-transform: none !important;
    letter-spacing: .02em !important;
    border-bottom: 1px solid transparent !important;
    cursor: pointer;
    list-style: none;
    transition: background-color .15s ease, color .15s ease;
}
.ae-details > summary::-webkit-details-marker { display: none; }
.ae-details > summary::after {
    content: '▾';
    font-family: var(--font-body);
    font-size: 16px;
    color: #7c634d;
    margin-left: auto;
    flex-shrink: 0;
    transition: transform .18s ease, color .15s ease;
}
.ae-details > summary:hover {
    background: var(--crema) !important;
    color: var(--rojo) !important;
}
.ae-details[open] > summary {
    background: var(--crema) !important;
    color: var(--rojo) !important;
    border-bottom: 2px solid rgba(204, 20, 20, .14) !important;
}
.ae-details[open] > summary::after {
    transform: rotate(180deg);
    color: var(--rojo);
}
.ae-details-body {
    padding: 18px 20px;
    background: #fff;
}
.ae-sum-wrap {
    display: inline-flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}
.ae-sum-sub {
    font-family: var(--font-body);
    font-size: 11.5px;
    font-weight: 600;
    color: #6b5340;
    background: var(--crema);
    border: 1px solid var(--ocre);
    border-radius: 999px;
    padding: 2px 9px;
}
.ae-details[open] > summary .ae-sum-sub {
    background: #fff;
    color: var(--rojo);
    border-color: rgba(204, 20, 20, .25);
}
.ae-grid-2 {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 14px;
}
.ae-field {
    display: flex;
    flex-direction: column;
    gap: 5px;
    margin-bottom: 12px;
}
.ae-field label {
    font-size: 13px;
    font-weight: 700;
    color: var(--marron);
}
.ae-field input[type="text"],
.ae-field input[type="number"],
.ae-field select {
    width: 100%;
    max-width: 100%;
    padding: 9px 11px;
    border: 1.5px solid var(--ocre-d);
    border-radius: 6px;
    font-family: var(--font-body);
    font-size: 14px;
    background: var(--blanco);
    color: var(--marron);
}
.ae-field input:focus,
.ae-field select:focus {
    border-color: var(--azul-elec);
    background: #fff;
    outline: none;
    box-shadow: 0 0 0 3px rgba(26, 95, 191, .16);
}
.ae-note {
    font-size: 13px;
    color: #6b5340;
    margin: 0 0 10px;
    line-height: 1.48;
}
.ae-divider {
    border: none;
    border-top: 1.5px dashed var(--ocre);
    margin: 16px 0 14px;
}
.ae-subhead {
    margin: 0 0 8px;
    font-size: 15px;
    font-weight: 700;
    color: var(--azul-elec);
}
.ae-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: var(--rojo);
    color: #fff;
    border: 2px solid var(--rojo-d);
    border-radius: 6px;
    padding: 10px 18px;
    font-family: var(--font-body);
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 2px 2px 0 rgba(0, 0, 0, .18);
    transition: background-color .15s, transform .12s;
}
.ae-btn:hover { background: var(--rojo-d); transform: translate(-1px, -1px); }
.ae-btn--blue { background: var(--azul-elec); border-color: #124ea3; }
.ae-btn--blue:hover { background: #124ea3; }
.ae-btn--teal { background: #0f766e; border-color: #115e59; }
.ae-btn--teal:hover { background: #115e59; }
.ae-btn--muted { background: var(--crema); color: var(--marron); border-color: var(--ocre-d); box-shadow: none; }
.ae-btn--muted:hover { background: var(--amarillo); color: var(--marron); }
.ae-btn--danger { background: #fee2e2; color: #991b1b; border-color: #fca5a5; box-shadow: none; padding: 6px 10px; font-size: 12.5px; }
.ae-btn--danger:hover { background: #fecaca; color: #7f1d1d; }

.ae-table-wrap { overflow-x: auto; margin: 8px 0 10px; }
.ae-table {
    width: 100%;
    border-collapse: collapse;
    background: #fff;
    border: 1.5px solid var(--ocre);
    border-radius: 8px;
    overflow: hidden;
}
.ae-table th, .ae-table td {
    border-bottom: 1px solid var(--ocre);
    border-right: 1px solid rgba(184, 149, 90, .3);
    padding: 8px 10px;
    text-align: left;
    font-size: 13px;
    vertical-align: middle;
}
.ae-table th:last-child, .ae-table td:last-child { border-right: none; }
.ae-table tr:last-child td { border-bottom: none; }
.ae-table th {
    background: var(--crema);
    color: var(--marron);
    font-weight: 700;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: .04em;
}
.ae-table input[type="number"],
.ae-table input[type="text"] {
    width: 100%;
    padding: 7px 9px;
    border: 1.5px solid var(--ocre-d);
    border-radius: 5px;
    font-size: 13.5px;
    background: var(--blanco);
    color: var(--marron);
}
.ae-check {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 13.5px;
    font-weight: 600;
    color: var(--marron);
    cursor: pointer;
}
.ae-check input[type="checkbox"] {
    width: 18px;
    height: 18px;
    accent-color: var(--rojo);
}
.ae-banner {
    padding: 11px 14px;
    border-radius: 8px;
    font-size: 13.5px;
    line-height: 1.5;
    margin: 6px 0 12px;
}
.ae-banner--ok   { background: #dcfce7; border: 1.5px solid #86efac; color: #166534; font-weight: 600; }
.ae-banner--info { background: #dbeafe; border: 1.5px solid #93c5fd; color: #1e40af; font-weight: 600; }
.ae-banner--warn { background: #fef3c7; border: 1.5px solid #fcd34d; color: #92400e; }

@media (max-width: 600px) {
    .ae-card { padding: 14px; }
}
</style>

<div class="ae-header">
    <div>
        <h2>Ajustes y Datos</h2>
        <p class="ae-sub">Transferencia, Mercado Pago, envíos por distancia con Google Maps, trackers y publicación desde GitHub.</p>
    </div>
    <div class="ae-links">
        <a class="ae-btn-link" href="tienda/" target="_blank" rel="noopener">🛍️ Ver Tienda ↗</a>
        <a class="ae-btn-link" href="panel.php">📊 Estadísticas</a>
    </div>
</div>

<!-- 1. TRANSFERENCIA Y TIENDA ONLINE -->
<details class="ae-details">
    <summary><span class="ae-sum-wrap">💳 Datos de Transferencia y Tienda Online <span class="ae-sum-sub"><?php echo ($mp_token_configured && !$mp_is_sandbox) ? 'MP Real activo' : ($mp_token_configured ? 'Sandbox' : 'Demo'); ?></span></span></summary>
    <div class="ae-details-body">
    <form method="POST" action="editor.php?tab=ajustes">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__csrf, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="action" value="update_payments_and_store">
        <input type="hidden" name="active_tab" value="ajustes">

        <h4 class="ae-subhead">Datos de Transferencia (Carta / WhatsApp)</h4>
        <p class="ae-note">Se muestran en el carrito y en el mensaje de WhatsApp cuando el cliente elige pagar por transferencia.</p>
        <div class="ae-grid-2">
            <div class="ae-field">
                <label for="ae_transfer_alias">Alias CBU/CVU</label>
                <input type="text" id="ae_transfer_alias" name="transfer_alias" value="<?php echo htmlspecialchars($transfer_alias, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Alias" maxlength="190" required>
            </div>
            <div class="ae-field">
                <label for="ae_transfer_holder">Titular de la cuenta</label>
                <input type="text" id="ae_transfer_holder" name="transfer_holder" value="<?php echo htmlspecialchars($transfer_holder, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Titular de la cuenta" maxlength="190" required>
            </div>
        </div>

        <hr class="ae-divider">

        <h4 class="ae-subhead">Tienda Online y Pasarela Mercado Pago</h4>
        <?php if ($mp_token_configured && !$mp_is_sandbox): ?>
            <div class="ae-banner ae-banner--ok">
                🟢 Cobro Real Activo (Mercado Pago Wallet) — Access Token: <code><?php echo htmlspecialchars($mp_token_preview, ENT_QUOTES, 'UTF-8'); ?></code><?php if (!empty($mp_cfg['has_secret'])): ?> · Firma Webhook HMAC activa<?php endif; ?>.
            </div>
        <?php elseif ($mp_token_configured && $mp_is_sandbox): ?>
            <div class="ae-banner ae-banner--info">
                🔵 Modo Prueba / Sandbox Activo — Access Token: <code><?php echo htmlspecialchars($mp_token_preview, ENT_QUOTES, 'UTF-8'); ?></code>. No se realizan cobros reales.
            </div>
        <?php else: ?>
            <div class="ae-banner ae-banner--warn">
                <strong>🟡 Modo Demo (Sin cobro real todavía):</strong> Agregá tu <strong>Access Token</strong> de Mercado Pago en <code>/home/c2652217/config.php</code> dentro de <code>'mercadopago'</code>:<br>
                <code style="display:block;margin-top:6px;background:#fff;padding:8px 10px;border-radius:4px;color:#1e293b;white-space:pre-wrap;">'mercadopago' =&gt; [
    'access_token'   =&gt; 'APP_USR-tu-access-token',
    'webhook_secret' =&gt; 'tu-clave-secreta-del-webhook',
],</code>
            </div>
        <?php endif; ?>

        <div class="ae-field" style="max-width:340px;">
            <label for="ae_store_shipping_cost">Costo fijo de envío a domicilio en Tienda (ARS)</label>
            <input type="number" id="ae_store_shipping_cost" step="0.01" min="0" name="store_shipping_cost" value="<?php echo htmlspecialchars($store_shipping_cost, ENT_QUOTES, 'UTF-8'); ?>" placeholder="0" required>
        </div>
        <p class="ae-note">Si ponés <strong>0</strong>, el carrito avisa que el envío se coordina por WhatsApp. Si ponés un monto mayor a 0 (ej. <code>4500</code>), se suma automáticamente al cobro de Mercado Pago.</p>
        <p class="ae-note"><strong>¿Cómo mostrar productos en la Tienda?</strong> Creá una categoría cuyo nombre contenga <strong>Tienda</strong> y cargale productos desde la pestaña Carta. Aparecerá sola en el Home y en <a href="tienda/" target="_blank" style="color:var(--azul-elec);text-decoration:underline;">tienda.arrabbiata.com.ar</a>.</p>

        <button type="submit" class="ae-btn">💾 Guardar Transferencia y Tienda</button>
    </form>

    <?php if (!empty($store_orders)): ?>
    <hr class="ae-divider">
    <h4 class="ae-subhead">Últimas Compras en Tienda</h4>
    <div class="ae-table-wrap">
        <table class="ae-table">
            <thead>
                <tr>
                    <th>Fecha / Ref</th>
                    <th>Cliente</th>
                    <th>Entrega</th>
                    <th>Detalle</th>
                    <th>Total / Estado</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($store_orders as $so):
                    $soItems = json_decode((string)$so['items_json'], true) ?: [];
                    $stClass = in_array($so['status'], ['approved', 'pending', 'in_process', 'demo'], true)
                        ? ($so['status'] === 'in_process' ? 'pending' : $so['status'])
                        : 'rejected';
                    $stLabels = [
                        'approved'        => 'Pagado',
                        'pending'         => 'Pendiente',
                        'in_process'      => 'En revisión',
                        'demo'            => 'Demo',
                        'rejected'        => 'Rechazado',
                        'cancelled'       => 'Cancelado',
                        'refunded'        => 'Reembolsado',
                        'charged_back'    => 'Contracargo',
                        'amount_mismatch' => 'Monto distinto',
                    ];
                    $stLabel = $stLabels[$so['status']] ?? $so['status'];
                    $waDigits = preg_replace('/\D+/', '', (string)$so['customer_phone']);
                    if ($waDigits !== '') {
                        $waDigits = ltrim($waDigits, '0');
                        if (strlen($waDigits) === 10) {
                            $waDigits = '549' . $waDigits;
                        } elseif (strpos($waDigits, '54') === 0 && strpos($waDigits, '549') !== 0 && strlen($waDigits) === 12) {
                            $waDigits = '549' . substr($waDigits, 2);
                        }
                    }
                ?>
                <tr>
                    <td>
                        <strong><?php echo htmlspecialchars((string)$so['reference'], ENT_QUOTES, 'UTF-8'); ?></strong><br>
                        <span style="font-size:11px;color:#666;"><?php echo htmlspecialchars((string)$so['created_at'], ENT_QUOTES, 'UTF-8'); ?></span>
                    </td>
                    <td>
                        <strong><?php echo htmlspecialchars((string)$so['customer_name'], ENT_QUOTES, 'UTF-8'); ?></strong><br>
                        <span style="font-size:12px;"><?php echo htmlspecialchars((string)$so['customer_email'], ENT_QUOTES, 'UTF-8'); ?></span><br>
                        <?php if ($waDigits !== ''): ?>
                            <a href="https://wa.me/<?php echo htmlspecialchars($waDigits, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" style="color:#15803d;font-weight:700;font-size:12px;">📱 <?php echo htmlspecialchars((string)$so['customer_phone'], ENT_QUOTES, 'UTF-8'); ?></a>
                        <?php else: ?>
                            <?php echo htmlspecialchars((string)$so['customer_phone'], ENT_QUOTES, 'UTF-8'); ?>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($so['delivery_type'] === 'envio'): ?>
                            <strong>🛵 Envío</strong><br>
                            <span style="font-size:12px;"><?php echo htmlspecialchars((string)$so['address'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <?php elseif ($so['delivery_type'] === 'sin_entrega'): ?>
                            <strong>🎟️ Sin retiro ni envío</strong>
                        <?php else: ?>
                            <strong>🏪 Retiro en local</strong>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:12px;">
                        <?php foreach ($soItems as $sit): ?>
                            <div>• <?php echo htmlspecialchars((string)($sit['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?> x<?php echo (int)($sit['qty'] ?? 1); ?></div>
                        <?php endforeach; ?>
                    </td>
                    <td>
                        <strong>$<?php echo number_format((float)$so['total'], 0, ',', '.'); ?></strong><br>
                        <span class="status-badge <?php echo htmlspecialchars($stClass, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($stLabel, ENT_QUOTES, 'UTF-8'); ?></span>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
    </div>
</details>

<!-- 2. ENVÍOS POR DISTANCIA (GOOGLE MAPS Y CADETES) -->
<details class="ae-details">
    <summary><span class="ae-sum-wrap">🛵 Envíos por Distancia (Google Maps y Cadetes) <span class="ae-sum-sub"><?php echo count($shipping_rates); ?> tramo(s)</span></span></summary>
    <div class="ae-details-body">
    <p class="ae-note">
        Calcula los kilómetros reales de recorrido desde tu local hasta la dirección del cliente usando <strong>Google Maps (Geocoding + Routes API Essentials)</strong> y aplica el precio de tu tabla de cadetes.
    </p>

    <?php if ($gmaps_key_configured && !empty($shipping_rates)): ?>
        <div class="ae-banner ae-banner--ok">
            🟢 Envíos por Distancia Activos — API Key: <code><?php echo htmlspecialchars($gmaps_key_preview, ENT_QUOTES, 'UTF-8'); ?></code> · <?php echo count($shipping_rates); ?> tramo(s) cargados · Caché: <?php echo (int)$shipping_cache_count; ?> dirección(es).
        </div>
    <?php elseif ($gmaps_key_configured): ?>
        <div class="ae-banner ae-banner--info">
            🔵 API Key de Google Maps conectada (<code><?php echo htmlspecialchars($gmaps_key_preview, ENT_QUOTES, 'UTF-8'); ?></code>), pero todavía no cargaste los tramos de la tabla de cadetes abajo.
        </div>
    <?php else: ?>
        <div class="ae-banner ae-banner--warn">
            <strong>🟡 Falta API Key de Google Maps en <code>/home/c2652217/config.php</code>:</strong> Podés cargar tu tabla acá abajo y sumar este bloque en <code>config.php</code>:<br>
            <code style="display:block;margin-top:6px;background:#fff;padding:8px 10px;border-radius:4px;color:#1e293b;white-space:pre-wrap;">'google_maps' =&gt; [
    'api_key' =&gt; 'AIzaSy-tu-api-key-restringida',
],</code>
        </div>
    <?php endif; ?>

    <form method="POST" action="editor.php?tab=ajustes">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__csrf, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="action" value="update_shipping_settings">
        <input type="hidden" name="active_tab" value="ajustes">

        <h4 class="ae-subhead">Tabla de Costos de Cadetes por Kilómetro</h4>
        <p class="ae-note">Cargá cada tramo en orden ascendente (ej. hasta <strong>2</strong> km → $2500, hasta <strong>4</strong> km → $3500). Si una dirección supera el último tramo, el sistema avisa que está fuera de radio.</p>

        <div class="ae-table-wrap">
            <table class="ae-table" id="shippingRatesTable">
                <thead>
                    <tr>
                        <th style="width:120px;">Hasta (km)</th>
                        <th style="width:140px;">Costo ($ ARS)</th>
                        <th>Zona / Etiqueta (opcional)</th>
                        <th style="width:52px;"></th>
                    </tr>
                </thead>
                <tbody id="shippingRatesBody">
                    <?php
                    $rowsToRender = !empty($shipping_rates)
                        ? $shipping_rates
                        : [['max_km' => '', 'price' => '', 'label' => '']];
                    foreach ($rowsToRender as $rt):
                    ?>
                    <tr>
                        <td><input type="number" step="0.1" min="0.1" name="rate_max_km[]" value="<?php echo htmlspecialchars((string)$rt['max_km'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="Ej. 2"></td>
                        <td><input type="number" step="1" min="0" name="rate_price[]" value="<?php echo htmlspecialchars((string)$rt['price'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="Ej. 2500"></td>
                        <td><input type="text" name="rate_label[]" value="<?php echo htmlspecialchars((string)$rt['label'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="Ej. Alberdi / Centro" maxlength="100"></td>
                        <td style="text-align:center;"><button type="button" class="ae-btn ae-btn--danger" onclick="removeShippingRateRow(this)" title="Quitar tramo">✕</button></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div style="margin:6px 0 14px;display:flex;gap:8px;flex-wrap:wrap;">
            <button type="button" class="ae-btn ae-btn--blue" style="padding:7px 13px;font-size:13px;" onclick="addShippingRateRow()">+ Agregar tramo</button>
            <?php if (empty($shipping_rates)): ?>
                <button type="button" class="ae-btn ae-btn--muted" style="padding:7px 13px;font-size:13px;" onclick="loadSampleShippingRates()">Cargar tabla de ejemplo</button>
            <?php endif; ?>
        </div>

        <hr class="ae-divider">

        <h4 class="ae-subhead">Dónde activar y origen del local</h4>
        <div style="display:flex;gap:12px 18px;flex-wrap:wrap;margin:6px 0 12px;">
            <label class="ae-check">
                <input type="checkbox" name="shipping_apply_tienda" value="1" <?php echo !empty($shipping_settings['apply_tienda']) ? 'checked' : ''; ?>>
                <span>Aplicar en Tienda Online (<code>tienda.arrabbiata.com.ar</code>)</span>
            </label>
            <label class="ae-check">
                <input type="checkbox" name="shipping_apply_carta" value="1" <?php echo !empty($shipping_settings['apply_carta']) ? 'checked' : ''; ?>>
                <span>Aplicar en Carta / Pizzería (<code>carta.arrabbiata.com.ar</code>)</span>
            </label>
        </div>

        <div class="ae-grid-2">
            <div class="ae-field">
                <label>Modo de cálculo de recorrido</label>
                <select name="shipping_travel_mode">
                    <option value="DRIVE" <?php echo ($shipping_settings['travel_mode'] === 'DRIVE') ? 'selected' : ''; ?>>Auto / Ruta vial estándar (DRIVE — recomendado)</option>
                    <option value="TWO_WHEELER" <?php echo ($shipping_settings['travel_mode'] === 'TWO_WHEELER') ? 'selected' : ''; ?>>Moto / Cadete (TWO_WHEELER — con respaldo DRIVE)</option>
                </select>
            </div>
            <div class="ae-field">
                <label>Dirección de salida (Local)</label>
                <input type="text" name="shipping_origin_address" value="<?php echo htmlspecialchars((string)$shipping_settings['origin_address'], ENT_QUOTES, 'UTF-8'); ?>" maxlength="250" required>
            </div>
        </div>

        <div class="ae-grid-2" style="grid-template-columns:repeat(auto-fit,minmax(170px,1fr));">
            <div class="ae-field">
                <label>Latitud origen</label>
                <input type="text" name="shipping_origin_lat" value="<?php echo htmlspecialchars((string)$shipping_settings['origin_lat'], ENT_QUOTES, 'UTF-8'); ?>" required>
            </div>
            <div class="ae-field">
                <label>Longitud origen</label>
                <input type="text" name="shipping_origin_lng" value="<?php echo htmlspecialchars((string)$shipping_settings['origin_lng'], ENT_QUOTES, 'UTF-8'); ?>" required>
            </div>
            <div class="ae-field">
                <label>Ciudad por defecto</label>
                <input type="text" name="shipping_city_bias" value="<?php echo htmlspecialchars((string)$shipping_settings['city_bias'], ENT_QUOTES, 'UTF-8'); ?>" maxlength="120" required>
            </div>
        </div>

        <button type="submit" class="ae-btn">💾 Guardar Tabla y Configuración de Envíos</button>
    </form>

    <hr class="ae-divider">

    <h4 class="ae-subhead">🧪 Probar dirección en vivo</h4>
    <p class="ae-note">Verificá cuántos kilómetros calcula Google Maps y qué tarifa aplica antes de publicarlo.</p>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <input type="text" id="testShippingAddress" placeholder="Ej. Av. Colón 2500 o Plaza España" style="flex:1;min-width:220px;padding:9px 11px;border:1.5px solid var(--ocre-d);border-radius:6px;font-size:14px;background:var(--blanco);">
        <button type="button" id="btnTestShipping" class="ae-btn ae-btn--teal" onclick="testShippingQuote()">Probar cálculo</button>
    </div>
    <div id="testShippingResult" style="display:none;margin-top:10px;padding:10px 14px;border-radius:8px;font-size:13.5px;line-height:1.5;"></div>

    <?php if ($shipping_cache_count > 0): ?>
    <form method="POST" action="editor.php?tab=ajustes" style="margin-top:14px;" onsubmit="return confirm('¿Limpiar las <?php echo (int)$shipping_cache_count; ?> direcciones guardadas en caché?');">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__csrf, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="action" value="clear_shipping_cache">
        <input type="hidden" name="active_tab" value="ajustes">
        <button type="submit" class="ae-btn ae-btn--muted" style="font-size:13px;padding:7px 13px;">Limpiar caché de Google Maps (<?php echo (int)$shipping_cache_count; ?>)</button>
    </form>
    <?php endif; ?>
    </div>
</details>

<!-- 3. PIXEL DE META Y GOOGLE ANALYTICS -->
<details class="ae-details">
    <summary><span class="ae-sum-wrap">📊 Pixel de Meta y Google Analytics <span class="ae-sum-sub">Home, Carta y Tienda</span></span></summary>
    <div class="ae-details-body">
    <p class="ae-note">
        Estos IDs se inyectan automáticamente en <strong>arrabbiata.com.ar</strong>, <strong>carta.arrabbiata.com.ar</strong> y <strong>tienda.arrabbiata.com.ar</strong>, disparando eventos de comercio electrónico (<code>PageView</code>, <code>AddToCart</code>, <code>InitiateCheckout</code>, <code>Purchase</code>, <code>Contact</code> y <code>cta_pedir</code>).
    </p>

    <form method="POST" action="editor.php?tab=ajustes">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__csrf, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="action" value="update_tracking_settings">
        <input type="hidden" name="active_tab" value="ajustes">

        <div class="ae-grid-2">
            <div class="ae-field">
                <label for="ae_gtm_id">Google Tag Manager ID</label>
                <input type="text" id="ae_gtm_id" name="gtm_id" value="<?php echo htmlspecialchars($gtm_id, ENT_QUOTES, 'UTF-8'); ?>" placeholder="GTM-5JWLLKC7" maxlength="32">
            </div>
            <div class="ae-field">
                <label for="ae_pixel_id">Meta Pixel ID (Facebook / Instagram)</label>
                <input type="text" id="ae_pixel_id" name="meta_pixel_id" value="<?php echo htmlspecialchars($meta_pixel_id, ENT_QUOTES, 'UTF-8'); ?>" placeholder="313442609878673" maxlength="32">
            </div>
            <div class="ae-field">
                <label for="ae_ga4_id">Google Analytics 4 ID directo (opcional)</label>
                <input type="text" id="ae_ga4_id" name="ga4_id" value="<?php echo htmlspecialchars($ga4_id, ENT_QUOTES, 'UTF-8'); ?>" placeholder="G-XXXXXXXXXX (opcional)" maxlength="32">
            </div>
        </div>
        <button type="submit" class="ae-btn">💾 Guardar Trackers</button>
    </form>
    </div>
</details>

<!-- 3B. SINCRONIZACIÓN CON PIZZALOG Y DEEPSEEK IA -->
<?php
$__pl_ready         = !empty($pizzalog_cfg['is_ready']);
$__ds_ready         = !empty($deepseek_cfg['is_ready']);
$__pl_linked        = is_array($pizzalog_map ?? null) ? count($pizzalog_map) : 0;
$__pl_combos_linked = is_array($pizzalog_combo_map ?? null) ? count($pizzalog_combo_map) : 0;
?>
<details class="ae-details">
    <summary>
        <span class="ae-sum-wrap">
            🍕 Pizzalog (Sync Automático) &amp; DeepSeek IA
            <span class="ae-sum-sub"><?php echo $__pl_ready ? 'Pizzalog activo' : 'Faltan credenciales'; ?> · <?php echo $__ds_ready ? 'DeepSeek OK' : 'DeepSeek sin key'; ?></span>
        </span>
    </summary>
    <div class="ae-details-body">
        <div class="ae-grid-2" style="margin-bottom:14px;">
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:12px;">
                <div style="font-weight:700;margin-bottom:6px;">🍕 Catálogo automático hacia Pizzalog</div>
                <?php if ($__pl_ready): ?>
                    <div class="ae-badge ae-badge--ok" style="margin-bottom:8px;">✓ Credenciales cargadas (<?php echo htmlspecialchars((string)$pizzalog_cfg['business_slug'], ENT_QUOTES, 'UTF-8'); ?>)</div>
                    <p class="ae-note" style="margin-bottom:10px;">
                        Cada vez que creás, editás, pausás o archivás un producto o combo de la Carta (incluidas las Pizzas de la semana), se sincroniza automáticamente con <code><?php echo htmlspecialchars((string)$pizzalog_cfg['api_url'], ENT_QUOTES, 'UTF-8'); ?></code>. Vínculos guardados: <strong><?php echo $__pl_linked; ?></strong> productos · <strong><?php echo $__pl_combos_linked; ?></strong> combos.
                    </p>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;">
                        <form method="POST" action="editor.php?tab=ajustes" style="margin:0;">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__csrf, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="action" value="test_pizzalog_connection">
                            <input type="hidden" name="active_tab" value="ajustes">
                            <button type="submit" class="ae-btn ae-btn--teal" style="font-size:13px;padding:7px 13px;">🧪 Probar conexión</button>
                        </form>
                        <form method="POST" action="editor.php?tab=ajustes" style="margin:0;" onsubmit="return confirm('¿Sincronizar todos los productos activos y combos de la Carta hacia Pizzalog ahora? (Crea los faltantes y actualiza los existentes, salteando Tienda).');">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__csrf, ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="action" value="sync_all_to_pizzalog">
                            <input type="hidden" name="active_tab" value="ajustes">
                            <button type="submit" class="ae-btn ae-btn--blue" style="font-size:13px;padding:7px 13px;">🔄 Sincronizar catálogo ahora</button>
                        </form>
                    </div>
                <?php else: ?>
                    <div class="ae-badge ae-badge--warn" style="margin-bottom:8px;">⚠ Falta configurar credenciales en config.php</div>
                    <p class="ae-note" style="margin-bottom:8px;">Agregá este bloque en tu <code>config.php</code> del servidor (con tu usuario/contraseña de admin o manager de Pizzalog) para activar el alta automática:</p>
                    <pre style="background:#1e293b;color:#f8fafc;padding:10px 12px;border-radius:8px;font-size:12px;overflow-x:auto;margin:0;">'pizzalog' => [
    'api_url'       => 'https://api.pizzalog.net',
    'business_slug' => 'arrabbiata',
    'username'      => 'TU_USUARIO_O_EMAIL',
    'password'      => 'TU_CONTRASEÑA',
],</pre>
                <?php endif; ?>
            </div>

            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:12px;">
                <div style="font-weight:700;margin-bottom:6px;">🤖 DeepSeek IA (Combos IA, Ingredientes CSV &amp; Sync)</div>
                <?php if ($__ds_ready): ?>
                    <?php $__ds_mig = (string)($deepseek_cfg['migrated_from'] ?? ''); ?>
                    <div class="ae-badge ae-badge--ok" style="margin-bottom:8px;">✓ API Key detectada (<code><?php echo htmlspecialchars((string)$deepseek_cfg['preview'], ENT_QUOTES, 'UTF-8'); ?></code>)</div>
                    <p class="ae-note" style="margin:0;">
                        Modelo efectivo: <code><?php echo htmlspecialchars((string)$deepseek_cfg['model'], ENT_QUOTES, 'UTF-8'); ?></code><?php if ($__ds_mig !== ''): ?> (actualizado automáticamente desde alias legado <code><?php echo htmlspecialchars($__ds_mig, ENT_QUOTES, 'UTF-8'); ?></code>)<?php endif; ?>.<br>
                        Se usa para sugerir combos automáticos (<strong>🎁 Combos</strong>), extraer ingredientes al exportar el CSV de Pizzas de la semana y al crear productos en Pizzalog. Descripciones cacheadas: <strong><?php echo (int)($ing_cache_cnt ?? 0); ?></strong>.
                    </p>
                <?php else: ?>
                    <div class="ae-badge ae-badge--warn" style="margin-bottom:8px;">⚠ API Key no detectada en config.php</div>
                    <p class="ae-note" style="margin:0;">
                        Buscamos <code>$config['deepseek_api_key']</code> o <code>$config['deepseek']['api_key']</code> en <code>config.php</code>. Mientras no esté cargada, el exportador CSV usa el extractor local automático.
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</details>

<!-- 4. PUBLICAR DESDE GITHUB A PRODUCCIÓN (SIN FTP) -->
<?php if (!empty($deploy_status['available'])):
    $pendingCount    = count($deploy_status['pending']);
    $obsCount        = count($deploy_status['obsolete']);
    $hasWork         = ($pendingCount > 0 || $obsCount > 0);
    $__depSrcKey     = (string)($deploy_status['source_key'] ?? 'github');
    $__depSrcLabel   = (string)($deploy_status['source_label'] ?? ('/' . $__depSrcKey));
    $__depAvailSrcs  = is_array($deploy_status['available_sources'] ?? null) ? $deploy_status['available_sources'] : [];
    $__depBranch     = trim((string)($deploy_status['git']['branch'] ?? ''));
    $__depRunningLbl = !empty($deploy_status['in_rdi'])
        ? '/rdi/editor.php'
        : (!empty($deploy_status['in_github']) ? '/github/editor.php' : '');
?>
<details class="ae-details" <?php echo $hasWork ? 'open' : ''; ?>>
    <summary>
        <span class="ae-sum-wrap">
            🚀 Publicar desde GitHub a Producción (Sin FTP)
            <?php if ($pendingCount > 0): ?>
                <span class="deploy-summary-badge"><?php echo $pendingCount; ?> cambio(s)</span>
            <?php elseif ($obsCount > 0): ?>
                <span class="deploy-summary-badge"><?php echo $obsCount; ?> obsoleto(s)</span>
            <?php else: ?>
                <span class="deploy-summary-badge ok">Al día</span>
            <?php endif; ?>
        </span>
    </summary>
    <div class="ae-details-body" style="background:<?php echo $hasWork ? '#fffbf2' : '#f8fbff'; ?>;">
    <?php if (count($__depAvailSrcs) > 1): ?>
        <div class="deploy-source-switch" role="navigation" aria-label="Origen de publicación">
            <span class="deploy-source-lbl">Origen:</span>
            <?php foreach ($__depAvailSrcs as $__sk => $__sp):
                $__isCurSrc = ($__sk === $__depSrcKey);
            ?>
                <a href="editor.php?tab=ajustes&amp;deploy_src=<?php echo urlencode((string)$__sk); ?>"
                   class="deploy-src-pill<?php echo $__isCurSrc ? ' is-active' : ''; ?>"
                   <?php echo $__isCurSrc ? 'aria-current="page"' : ''; ?>>
                    /<?php echo htmlspecialchars((string)$__sk, ENT_QUOTES, 'UTF-8'); ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="deploy-meta">
        <?php if ($__depRunningLbl !== ''): ?>
            <strong>Estás en el editor de pruebas (<code><?php echo htmlspecialchars($__depRunningLbl, ENT_QUOTES, 'UTF-8'); ?></code>).</strong> Al publicar desde <code><?php echo htmlspecialchars($__depSrcLabel, ENT_QUOTES, 'UTF-8'); ?></code>, también se actualizará <code>arrabbiata.com.ar/editor.php</code>.<br>
        <?php endif; ?>
        Origen: <code><?php echo htmlspecialchars((string)$deploy_status['src'], ENT_QUOTES, 'UTF-8'); ?></code> &rarr;
        Destino: <code><?php echo htmlspecialchars((string)$deploy_status['dst'], ENT_QUOTES, 'UTF-8'); ?></code>
        <?php if (!empty($deploy_status['git']['hash'])): ?>
            <br>Última versión en <code><?php echo htmlspecialchars($__depSrcLabel, ENT_QUOTES, 'UTF-8'); ?></code><?php if ($__depBranch !== ''): ?> (rama <strong><code><?php echo htmlspecialchars($__depBranch, ENT_QUOTES, 'UTF-8'); ?></code></strong>)<?php endif; ?>:
            <strong><code><?php echo htmlspecialchars((string)$deploy_status['git']['hash'], ENT_QUOTES, 'UTF-8'); ?></code></strong>
            <?php if (!empty($deploy_status['git']['date'])): ?>(<?php echo htmlspecialchars((string)$deploy_status['git']['date'], ENT_QUOTES, 'UTF-8'); ?>)<?php endif; ?>
            <?php if (!empty($deploy_status['git']['msg'])): ?> — <em><?php echo htmlspecialchars((string)$deploy_status['git']['msg'], ENT_QUOTES, 'UTF-8'); ?></em><?php endif; ?>
        <?php endif; ?>
    </div>

    <?php if ($pendingCount > 0): ?>
        <p style="font-size:0.9rem;font-weight:700;color:#92400e;">Hay <?php echo $pendingCount; ?> archivo(s) con cambios listos para pasar a producción:</p>
        <div class="deploy-pill-list">
            <?php foreach ($deploy_status['pending'] as $pf): ?>
                <span class="deploy-pill <?php echo htmlspecialchars((string)$pf['status'], ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo ($pf['status'] === 'nuevo' ? '+ ' : '↻ ') . htmlspecialchars((string)$pf['file'], ENT_QUOTES, 'UTF-8'); ?>
                </span>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p style="font-size:0.92rem;font-weight:700;color:#166534;margin-bottom:8px;">
            ✓ Producción (<code>public_html</code>, <code>/carta</code> y <code>/tienda</code>) está 100% al día con <code><?php echo htmlspecialchars($__depSrcLabel, ENT_QUOTES, 'UTF-8'); ?></code> (<?php echo (int)$deploy_status['total_files']; ?> archivos verificados).
        </p>
    <?php endif; ?>

    <?php if ($obsCount > 0): ?>
        <p style="font-size:0.86rem;font-weight:700;color:#991b1b;margin-top:6px;">Archivos viejos / inseguros detectados en producción:</p>
        <div class="deploy-pill-list">
            <?php foreach ($deploy_status['obsolete'] as $of): ?>
                <span class="deploy-pill obs">🗑 <?php echo htmlspecialchars((string)$of, ENT_QUOTES, 'UTF-8'); ?></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($deploy_status['rejected'])): ?>
        <p style="font-size:0.84rem;font-weight:700;color:#991b1b;margin-top:6px;">Archivos ignorados por seguridad (symlinks / rutas no permitidas):</p>
        <div class="deploy-pill-list">
            <?php foreach ($deploy_status['rejected'] as $rf): ?>
                <span class="deploy-pill obs">⚠ <?php echo htmlspecialchars((string)$rf, ENT_QUOTES, 'UTF-8'); ?></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="editor.php?tab=ajustes" onsubmit="return confirm('¿Publicar ahora los archivos desde <?php echo htmlspecialchars($__depSrcLabel, ENT_QUOTES, 'UTF-8'); ?> hacia public_html, /carta, /tienda, /api/marketing y /migrations? Se creará un snapshot previo en .deploy_backups/.');" style="display:flex;flex-wrap:wrap;gap:14px;align-items:center;margin-top:8px;">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__csrf, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="action" value="deploy_from_github">
        <input type="hidden" name="active_tab" value="ajustes">
        <input type="hidden" name="deploy_source" value="<?php echo htmlspecialchars($__depSrcKey, ENT_QUOTES, 'UTF-8'); ?>">
        <?php if ($pendingCount === 0 && $obsCount === 0): ?>
            <input type="hidden" name="force_all" value="1">
        <?php endif; ?>
        <?php if ($obsCount > 0): ?>
            <label class="ae-check" style="color:#991b1b;font-size:13px;">
                <input type="checkbox" name="clean_obsolete" value="1" checked>
                <span>Eliminar también los <?php echo $obsCount; ?> archivo(s) viejos/inseguros listados arriba</span>
            </label>
        <?php endif; ?>
        <label class="ae-check" style="font-size:13px;">
            <input type="checkbox" name="confirm_deploy" value="1" required>
            <span>Confirmo publicar desde <code><?php echo htmlspecialchars($__depSrcLabel, ENT_QUOTES, 'UTF-8'); ?></code> generando snapshot de respaldo previo</span>
        </label>
        <button type="submit" class="btn-deploy-now">
            <?php echo ($pendingCount > 0 || $obsCount > 0) ? '🚀 Publicar cambios a Producción ahora' : '🔄 Re-sincronizar todos los archivos'; ?>
        </button>
    </form>

    <?php if (!empty($deploy_backups)): ?>
        <div style="margin-top:16px;padding-top:14px;border-top:1px solid #e2e8f0;">
            <h4 style="margin:0 0 8px;font-size:13.5px;color:#0f172a;">⏪ Recuperación rápida (Snapshots en <code>.deploy_backups/</code>)</h4>
            <form method="POST" action="editor.php?tab=ajustes" onsubmit="return confirm('¿Restaurar los archivos de producción al snapshot seleccionado?');" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__csrf, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="rollback_deploy">
                <input type="hidden" name="active_tab" value="ajustes">
                <select name="backup_id" required style="padding:7px 10px;border-radius:8px;border:1px solid #cbd5e1;font-size:12.5px;background:#fff;">
                    <?php foreach ($deploy_backups as $bk): ?>
                        <option value="<?php echo htmlspecialchars($bk['backup_id'], ENT_QUOTES, 'UTF-8'); ?>">
                            <?php echo htmlspecialchars($bk['timestamp'] . ' · ' . $bk['backup_id'] . ' · ' . $bk['admin_username'] . ' (' . $bk['status'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <label class="ae-check" style="font-size:12.5px;">
                    <input type="checkbox" name="confirm_rollback" value="1" required>
                    <span>Confirmo revertir archivos a este snapshot</span>
                </label>
                <button type="submit" style="padding:8px 14px;border-radius:8px;border:1px solid #b45309;background:#fffbeb;color:#92400e;font-weight:700;font-size:12.5px;cursor:pointer;">
                    ⏪ Ejecutar Rollback
                </button>
            </form>
        </div>
    <?php endif; ?>

    <?php if (!empty($deploy_audit_log)): ?>
        <div style="margin-top:16px;padding-top:14px;border-top:1px solid #e2e8f0;">
            <h4 style="margin:0 0 8px;font-size:13.5px;color:#0f172a;">Historial de publicaciones y recuperaciones</h4>
            <div class="table-scroll" tabindex="0" role="region" aria-label="Historial de publicaciones y recuperaciones">
            <table class="ae-audit-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Acción</th>
                        <th>Usuario</th>
                        <th>Commit</th>
                        <th>Archivos</th>
                        <th>Snapshot / Estado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (array_slice($deploy_audit_log, 0, 10) as $logItem): ?>
                        <tr>
                            <td><?php echo htmlspecialchars((string)($logItem['timestamp'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars((string)($logItem['action'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars((string)($logItem['admin_username'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><code><?php echo htmlspecialchars((string)($logItem['git_hash'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></code></td>
                            <td><?php echo (int)($logItem['copied_count'] ?? 0); ?> / -<?php echo (int)($logItem['deleted_count'] ?? 0); ?></td>
                            <td>
                                <code><?php echo htmlspecialchars((string)($logItem['backup_id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></code>
                                (<?php echo htmlspecialchars((string)($logItem['status'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>)
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
    <?php endif; ?>
    </div>
</details>
<?php else: ?>
<details class="ae-details">
    <summary>
        <span class="ae-sum-wrap">
            🚀 Publicar desde GitHub a Producción (Sin FTP)
            <span class="deploy-summary-badge">No detectado</span>
        </span>
    </summary>
    <div class="ae-details-body">
        <p class="ae-note" style="margin:0 0 6px;">
            No se encontró un repositorio desplegable (ni <code>/github</code> ni <code>/rdi</code> con <code>index.php</code>) en las rutas verificadas:
        </p>
        <div class="deploy-meta" style="margin-bottom:0;">
            Origen buscado: <code><?php echo htmlspecialchars((string)($deploy_status['src'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></code><br>
            Destino buscado: <code><?php echo htmlspecialchars((string)($deploy_status['dst'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></code>
        </div>
    </div>
</details>
<?php endif; ?>

<!-- 5. MANTENIMIENTO EXPLÍCITO DE BASE DE DATOS (REGISTROS HUÉRFANOS) -->
<?php if (is_array($orphan_diag ?? null)):
    $__orphTotal = (int)($orphan_diag['total_orphans'] ?? 0);
    $__fkVars    = $orphan_diag['foreign_keys']['menu_item_variants'] ?? [];
    $__fkSubs    = $orphan_diag['foreign_keys']['menu_item_subproducts'] ?? [];
?>
<details class="ae-details" <?php echo $__orphTotal > 0 ? 'open' : ''; ?>>
    <summary>
        <span class="ae-sum-wrap">
            🧰 Mantenimiento de BD (Registros huérfanos)
            <span class="ae-sum-sub"><?php echo $__orphTotal > 0 ? ($__orphTotal . ' huérfano(s)') : 'Limpia'; ?></span>
        </span>
    </summary>
    <div class="ae-details-body">
        <p class="ae-note">
            El editor ya no ejecuta limpiezas automáticas al abrirse. Acá podés revisar de forma segura si existen variantes o subproductos apuntando a ítems eliminados y eliminarlos solo con confirmación explícita.
        </p>

        <div class="ae-banner <?php echo (!empty($__fkVars) && !empty($__fkSubs)) ? 'ae-banner--ok' : 'ae-banner--info'; ?>">
            <strong>Estado de claves foráneas:</strong>
            <code>menu_item_variants</code>: <?php echo !empty($__fkVars) ? htmlspecialchars(implode(', ', array_map(fn($f) => $f['column'] . '→' . $f['ref_table'] . '(' . ($f['on_delete'] ?: 'RESTRICT') . ')', $__fkVars)), ENT_QUOTES, 'UTF-8') : 'sin FK declarada'; ?>
            ·
            <code>menu_item_subproducts</code>: <?php echo !empty($__fkSubs) ? htmlspecialchars(implode(', ', array_map(fn($f) => $f['column'] . '→' . $f['ref_table'] . '(' . ($f['on_delete'] ?: 'RESTRICT') . ')', $__fkSubs)), ENT_QUOTES, 'UTF-8') : 'sin FK declarada'; ?>.
        </div>

        <?php if ($__orphTotal === 0): ?>
            <div class="ae-banner ae-banner--ok">
                ✓ No se detectaron registros huérfanos en <code>menu_item_variants</code> ni en <code>menu_item_subproducts</code>.
            </div>
        <?php else: ?>
            <div class="ae-banner ae-banner--warn">
                <strong>Atención:</strong> se detectaron <strong><?php echo $__orphTotal; ?></strong> registro(s) huérfano(s) que serían eliminados si confirmás la limpieza:
            </div>

            <?php if (!empty($orphan_diag['variants'])): ?>
                <h4 class="ae-subhead">Variantes huérfanas (<code>menu_item_variants</code>: <?php echo count($orphan_diag['variants']); ?>)</h4>
                <div class="ae-table-wrap">
                    <table class="ae-table">
                        <thead><tr><th>ID</th><th>item_id inexistente</th><th>Nombre</th><th>Precio</th></tr></thead>
                        <tbody>
                            <?php foreach ($orphan_diag['variants'] as $ov): ?>
                            <tr>
                                <td>#<?php echo (int)$ov['id']; ?></td>
                                <td><code><?php echo (int)$ov['item_id']; ?></code></td>
                                <td><?php echo htmlspecialchars((string)$ov['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td>$<?php echo number_format((float)$ov['price'], 2, ',', '.'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <?php if (!empty($orphan_diag['subproducts'])): ?>
                <h4 class="ae-subhead">Subproductos huérfanos (<code>menu_item_subproducts</code>: <?php echo count($orphan_diag['subproducts']); ?>)</h4>
                <div class="ae-table-wrap">
                    <table class="ae-table">
                        <thead><tr><th>ID</th><th>parent_item_id</th><th>sub_item_id</th><th>Motivo</th></tr></thead>
                        <tbody>
                            <?php foreach ($orphan_diag['subproducts'] as $os): ?>
                            <tr>
                                <td>#<?php echo (int)$os['id']; ?></td>
                                <td><code><?php echo (int)$os['parent_item_id']; ?></code></td>
                                <td><code><?php echo (int)$os['sub_item_id']; ?></code></td>
                                <td><?php echo ($os['missing_parent'] ? 'Falta padre ' : '') . ($os['missing_sub'] ? 'Falta hijo' : ''); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <form method="POST" action="editor.php?tab=ajustes" onsubmit="return confirm('¿Confirmás eliminar definitivamente estos <?php echo $__orphTotal; ?> registros huérfanos listados?');" style="margin-top:12px;">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($__csrf, ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="action" value="cleanup_orphan_records">
                <input type="hidden" name="active_tab" value="ajustes">
                <input type="hidden" name="preview_token" value="<?php echo htmlspecialchars((string)$orphan_diag['preview_token'], ENT_QUOTES, 'UTF-8'); ?>">
                <div class="ae-field" style="max-width:320px;">
                    <label for="ae_confirm_orphan_phrase">Escribí <code>ELIMINAR HUERFANOS</code> para confirmar</label>
                    <input type="text" id="ae_confirm_orphan_phrase" name="confirm_phrase" placeholder="ELIMINAR HUERFANOS" autocomplete="off" required>
                </div>
                <label class="ae-check" style="margin-bottom:12px;">
                    <input type="checkbox" name="confirm_orphan_cleanup" value="1" required>
                    <span>Revisé la lista de registros afectados y confirmo su eliminación auditada.</span>
                </label>
                <button type="submit" class="ae-btn ae-btn--danger" style="padding:10px 18px;font-size:14px;">🗑 Ejecutar limpieza confirmada</button>
            </form>
        <?php endif; ?>

        <?php if (!empty($maintenance_audit_log)): ?>
            <hr class="ae-divider">
            <h4 class="ae-subhead">Bitácora de limpiezas ejecutadas</h4>
            <div class="ae-table-wrap">
                <table class="ae-table">
                    <thead><tr><th>Fecha / Hora</th><th>Usuario</th><th>Variantes</th><th>Subproductos</th><th>Total</th></tr></thead>
                    <tbody>
                        <?php foreach (array_slice($maintenance_audit_log, 0, 10) as $logRow): ?>
                        <tr>
                            <td><?php echo htmlspecialchars((string)($logRow['ts'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars((string)($logRow['admin_username'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo (int)($logRow['deleted_variants'] ?? 0); ?></td>
                            <td><?php echo (int)($logRow['deleted_subproducts'] ?? 0); ?></td>
                            <td><strong><?php echo (int)($logRow['total_deleted'] ?? 0); ?></strong></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</details>
<?php endif; ?>

<script>
function addShippingRateRow(maxKm, price, label) {
    var tbody = document.getElementById('shippingRatesBody');
    if (!tbody) return;
    var tr = document.createElement('tr');
    tr.innerHTML = ''
        + '<td><input type="number" step="0.1" min="0.1" name="rate_max_km[]" placeholder="Ej. 4"></td>'
        + '<td><input type="number" step="1" min="0" name="rate_price[]" placeholder="Ej. 3500"></td>'
        + '<td><input type="text" name="rate_label[]" placeholder="Ej. Zona 2" maxlength="100"></td>'
        + '<td style="text-align:center;"><button type="button" class="ae-btn ae-btn--danger" onclick="removeShippingRateRow(this)" title="Quitar tramo">✕</button></td>';
    var inputs = tr.querySelectorAll('input');
    if (maxKm !== undefined && maxKm !== '') inputs[0].value = maxKm;
    if (price !== undefined && price !== '') inputs[1].value = price;
    if (label !== undefined && label !== '') inputs[2].value = label;
    tbody.appendChild(tr);
}

function removeShippingRateRow(btn) {
    var tbody = document.getElementById('shippingRatesBody');
    if (!tbody) return;
    var tr = btn.closest('tr');
    if (!tr) return;
    if (tbody.querySelectorAll('tr').length <= 1) {
        tr.querySelectorAll('input').forEach(function(inp) { inp.value = ''; });
        return;
    }
    tr.remove();
}

function loadSampleShippingRates() {
    var tbody = document.getElementById('shippingRatesBody');
    if (!tbody) return;
    tbody.innerHTML = '';
    [
        [2,  2500, 'Zona 1 — Cercana'],
        [4,  3500, 'Zona 2 — Intermedia'],
        [6,  4800, 'Zona 3 — Extendida'],
        [8,  6000, 'Zona 4 — Periférica']
    ].forEach(function(r) { addShippingRateRow(r[0], r[1], r[2]); });
}

async function testShippingQuote() {
    var inp = document.getElementById('testShippingAddress');
    var btn = document.getElementById('btnTestShipping');
    var box = document.getElementById('testShippingResult');
    if (!inp || !box) return;
    var addr = inp.value.trim();
    if (addr.length < 4) {
        box.style.display = 'block';
        box.style.background = '#fee2e2';
        box.style.border = '1.5px solid #fca5a5';
        box.style.color = '#991b1b';
        box.textContent = 'Escribí calle y altura para probar (ej. Av. Colón 2500).';
        return;
    }
    if (btn) { btn.disabled = true; btn.textContent = 'Consultando...'; }
    box.style.display = 'block';
    box.style.background = '#eef6ff';
    box.style.border = '1.5px solid #93c5fd';
    box.style.color = '#1e40af';
    box.textContent = 'Consultando Google Maps...';

    try {
        var res = await fetch('shipping_quote.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ address: addr, channel: 'test' })
        });
        var data = await res.json();
        if (!res.ok || !data || !data.ok) {
            box.style.background = '#fee2e2';
            box.style.border = '1.5px solid #fca5a5';
            box.style.color = '#991b1b';
            box.textContent = (data && data.error) ? data.error : 'No pudimos calcular el envío.';
            return;
        }
        box.style.background = '#dcfce7';
        box.style.border = '1.5px solid #86efac';
        box.style.color = '#166534';
        var kmTxt = Number(data.distance_km || 0).toFixed(2).replace('.', ',');
        var costTxt = Number(data.cost || 0).toLocaleString('es-AR');
        var tierTxt = data.tier_label ? (' — ' + data.tier_label) : '';
        var cacheTxt = data.cached ? ' (desde caché)' : ' (consulta en vivo a Google Maps)';
        box.innerHTML = ''
            + '<strong>🛵 Costo calculado: $' + costTxt + '</strong>' + (tierTxt ? ' <span>' + tierTxt.replace(/</g, '&lt;') + '</span>' : '') + '<br>'
            + '📏 Distancia: <strong>' + kmTxt + ' km</strong> (tramo hasta ' + Number(data.tier_max_km || 0) + ' km) · ⏱️ ~' + (data.duration_min || 0) + ' min' + cacheTxt + '<br>'
            + '📍 Dirección resuelta: ' + String(data.formatted_address || addr).replace(/</g, '&lt;');
    } catch (err) {
        box.style.background = '#fee2e2';
        box.style.border = '1.5px solid #fca5a5';
        box.style.color = '#991b1b';
        box.textContent = 'Error de red al consultar shipping_quote.php.';
    } finally {
        if (btn) { btn.disabled = false; btn.textContent = 'Probar cálculo'; }
    }
}

(function() {
    var inp = document.getElementById('testShippingAddress');
    if (inp) {
        inp.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                testShippingQuote();
            }
        });
    }
})();
</script>
