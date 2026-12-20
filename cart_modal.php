<?php
/**
 * cart_modal.php — Barra sticky inferior, Bottom-Sheet de carrito optimizado para
 *                  conversión (resumen primero, upsell de bebidas/postres, entrega,
 *                  medios de pago en pills con Mercado Pago SOLO con el local abierto
 *                  y botón 1-tap copiar alias) y modal de horario.
 *
 * Variables del padre:
 *   - $is_open                (bool)
 *   - $transfer_alias         (string, default 'RRBBPIZZA')
 *   - $transfer_holder        (string, default 'Ezequiel Urquidi')
 *   - $carta_dynamic_shipping (bool)
 *   - $carta_upsell_items     (array) bebidas/postres sugeridos
 */
$__carta_dyn_ship  = !empty($carta_dynamic_shipping);
$__carta_mp_open   = !empty($is_open);
$__upsell_list     = isset($carta_upsell_items) && is_array($carta_upsell_items) ? $carta_upsell_items : [];
$__alias_val       = (string)($transfer_alias ?? 'RRBBPIZZA');
$__holder_val      = (string)($transfer_holder ?? 'Ezequiel Urquidi');
?>

<!-- Barra inferior sticky del carrito -->
<div class="cart-container" id="cartContainer">
    <button type="button" class="cart-button" onclick="toggleCart()" aria-label="Abrir tu pedido">
        <span class="cart-bar-left">
            <span class="cart-badge" id="cartCount">0</span>
            <span class="cart-bar-label">Ver tu pedido</span>
        </span>
        <span class="cart-bar-right">
            <span>$<span id="cartBarTotal">0</span></span>
            <span aria-hidden="true">→</span>
        </span>
    </button>
</div>

<!-- Overlay -->
<div class="overlay" id="overlay" onclick="onOverlayClick()"></div>

<!-- Modal carrito (Bottom-Sheet mobile / Centrado desktop) -->
<div class="cart-modal" id="cartModal" role="dialog" aria-modal="true" aria-labelledby="cartModalTitle">
    <div class="cart-modal-header">
        <h3 id="cartModalTitle">Tu Pedido</h3>
        <button type="button" class="cart-modal-close" onclick="closeCart()" aria-label="Cerrar ventana">✕</button>
    </div>

    <div class="cart-modal-body">
        <!-- 1. Resumen de ítems primero (con stepper − / +) -->
        <div class="cart-section-card">
            <div class="cart-section-label">
                <span>Resumen</span>
                <span id="cartItemCountLabel"></span>
            </div>
            <div class="cart-items" id="cartItems"></div>
        </div>

        <!-- 2. Sugerencia inteligente de combos (upgrade 1-tap o combos recomendados) -->
        <div class="cart-combo-upsell" id="cartComboUpsell" style="display:none">
            <div class="cart-upsell-title" id="cartComboUpsellTitle">🎁 Ahorrá armando un combo</div>
            <div class="cart-combo-upsell-list" id="cartComboUpsellList"></div>
        </div>

        <!-- 3. Upsell dinámico de bebidas y postres -->
        <?php if (!empty($__upsell_list)): ?>
            <div class="cart-upsell" id="cartUpsell">
                <div class="cart-upsell-title">🥤 ¿Sumás algo para tomar o un postre?</div>
                <div class="cart-upsell-strip" id="cartUpsellStrip"></div>
            </div>
        <?php endif; ?>

        <!-- 3. Modo de entrega -->
        <div class="cart-section-card">
            <div class="cart-section-label"><span>¿Cómo lo recibís?</span></div>
            <div class="delivery-toggle">
                <button type="button" class="delivery-btn active" id="btnRetiro" onclick="setDelivery('retiro')">🏪 Retiro en local</button>
                <button type="button" class="delivery-btn" id="btnEnvio" onclick="setDelivery('envio')">🛵 Envío a domicilio</button>
            </div>
            <div id="addressGroup" style="display:none">
                <?php if ($__carta_dyn_ship): ?>
                    <div class="carta-ship-row">
                        <input type="text" id="deliveryAddress" placeholder="Calle y altura (ej. Av. Colón 2500)" autocomplete="street-address">
                        <button type="button" class="carta-ship-btn" id="cartaCalcShipBtn" onclick="quoteCartaShipping()">📍 Calcular</button>
                    </div>
                    <input type="text" id="deliveryFloor" placeholder="Piso / Depto" maxlength="80" style="margin-top:8px;">
                    <div id="cartaShippingQuoteBox" class="carta-ship-box"></div>
                <?php else: ?>
                    <input type="text" id="deliveryAddress" placeholder="Dirección de entrega" autocomplete="street-address">
                    <input type="text" id="deliveryFloor" placeholder="Piso / Depto" maxlength="80" style="margin-top:8px;">
                <?php endif; ?>
                <div class="shipping-cost-notice" id="shippingCostNotice" style="display:none;">
                    <?php if ($__carta_dyn_ship): ?>
                        🛵 Ingresá calle y altura y tocá <strong>Calcular</strong> para ver el costo del envío según la distancia.
                    <?php else: ?>
                        🛵 El costo del envío <strong>no está incluido</strong> en este total. Te confirmamos el valor por WhatsApp.
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- 4. Datos del cliente -->
        <div class="cart-section-card">
            <div class="cart-section-label"><span>Tus datos</span></div>
            <div id="savedCustomerNotice" class="saved-customer-notice" style="display:none;">
                ✓ Completamos tus datos de tu último pedido.
            </div>
            <div class="input-row-2">
                <div class="input-group">
                    <input type="text" id="customerName" placeholder="Tu nombre" required autocomplete="name">
                </div>
                <div class="input-group">
                    <input type="tel" id="customerPhone" placeholder="Teléfono / WhatsApp" required autocomplete="tel">
                </div>
            </div>
        </div>

        <!-- 5. Forma de pago (pills visuales + select sincronizado) -->
        <div class="cart-section-card">
            <div class="cart-section-label"><span>Forma de pago</span></div>
            <select id="paymentMethod" class="pay-select-hidden" required aria-hidden="true" tabindex="-1">
                <option value="">Selecciona forma de pago</option>
                <option value="Transferencia">Transferencia</option>
                <option value="Efectivo">Efectivo</option>
                <option value="Débito">Débito</option>
                <option value="Crédito">Crédito</option>
                <?php if ($__carta_mp_open): ?>
                    <option value="Mercado Pago">Mercado Pago</option>
                <?php endif; ?>
            </select>

            <div class="pay-pills-grid" id="paymentPills" role="radiogroup" aria-label="Forma de pago">
                <button type="button" class="pay-pill-btn" data-pay="Transferencia" onclick="selectPaymentPill('Transferencia')">
                    <span>🏦 Transferencia</span>
                    <small>Sin recargo</small>
                </button>
                <button type="button" class="pay-pill-btn" data-pay="Efectivo" onclick="selectPaymentPill('Efectivo')">
                    <span>💵 Efectivo</span>
                    <small>Sin recargo</small>
                </button>
                <button type="button" class="pay-pill-btn" data-pay="Débito" data-retiro-only="1" onclick="selectPaymentPill('Débito')">
                    <span>💳 Débito</span>
                    <small>Solo retiro en local</small>
                </button>
                <button type="button" class="pay-pill-btn" data-pay="Crédito" data-retiro-only="1" onclick="selectPaymentPill('Crédito')">
                    <span>💳 Crédito</span>
                    <small>+10% recargo · Retiro</small>
                </button>
                <?php if ($__carta_mp_open): ?>
                    <button type="button" class="pay-pill-btn is-mp" data-pay="Mercado Pago" onclick="selectPaymentPill('Mercado Pago')">
                        <span>🤝 Mercado Pago</span>
                        <small>+10% · Pago online</small>
                    </button>
                <?php endif; ?>
            </div>

            <div class="credit-warning" id="creditWarning">
                Pago con tarjeta de crédito tiene un recargo del 10%.
            </div>
            <div class="mp-notice-box" id="mpWarning">
                <strong>Mercado Pago (+10% recargo):</strong> al elegir horario te llevamos directo a pagar en Mercado Pago y, una vez aprobado, enviás tu pedido por WhatsApp.
            </div>
            <div class="transfer-warning" id="transferWarning">
                <div>
                    Alias: <strong id="transferAliasText"><?php echo htmlspecialchars($__alias_val, ENT_QUOTES, 'UTF-8'); ?></strong><br>
                    <span>Titular: <?php echo htmlspecialchars($__holder_val, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <button type="button" class="copy-alias-btn" id="copyAliasBtn" onclick="copyTransferAlias()">📋 Copiar alias</button>
            </div>
            <div class="delivery-payment-notice" id="deliveryPaymentNotice" style="display:none;">
                <?php if ($__carta_mp_open): ?>
                    Para envíos a domicilio el pago puede ser por <strong>Transferencia</strong>, <strong>Efectivo</strong> o <strong>Mercado Pago</strong>.
                <?php else: ?>
                    Para envíos a domicilio el pago puede ser por <strong>Transferencia</strong> o <strong>Efectivo</strong>.
                <?php endif; ?>
            </div>
        </div>

        <!-- 6. Comentarios -->
        <div class="cart-section-card">
            <div class="cart-section-label"><span>Comentarios (opcional)</span></div>
            <textarea id="extraComments" rows="2" placeholder="Ej.: sin aceitunas, timbre roto, cambiar billete de $20.000..."></textarea>
        </div>

        <div id="cartInlineError" class="cart-inline-error" role="alert"></div>
    </div>

    <div class="cart-modal-footer">
        <div class="cart-total-row">
            <span>Total</span>
            <span class="cart-total-amount">$<span id="cartTotal">0</span></span>
        </div>
        <div class="cart-actions">
            <button type="button" class="clear-cart" onclick="clearCart()">Vaciar</button>
            <button type="button" class="send-order" id="cartContinueBtn" onclick="sendOrder()">Elegir horario →</button>
        </div>
    </div>
</div>

<!-- Modal: horario del pedido (Ahora + franjas de 15') -->
<div class="pickup-time-modal" id="pickupTimeModal" role="dialog" aria-modal="true" aria-labelledby="pickupModalTitle" style="display: none;">
    <div class="pickup-modal-header">
        <h3 id="pickupModalTitle">¿Para cuándo querés tu pedido?</h3>
        <button type="button" class="cart-modal-close" onclick="closePickupTimeModal(true)" aria-label="Volver al pedido">✕</button>
    </div>
    <div class="pickup-modal-body">
        <p class="pickup-time-sub" id="pickupTimeSub">Elegí cuándo querés recibir o retirar tu pedido:</p>
        <div class="pickup-time-slots" id="pickupTimeSlots"></div>
        <div id="pickupMpFallback" class="pickup-mp-fallback">
            <div>Te estamos redirigiendo a Mercado Pago para completar el pago…</div>
            <a id="pickupMpFallbackLink" href="#" rel="noopener">Ir a pagar en Mercado Pago →</a>
        </div>
    </div>
    <div class="pickup-time-actions">
        <button type="button" class="pickup-time-cancel" onclick="closePickupTimeModal(true)">Volver</button>
        <button type="button" class="pickup-time-confirm" id="pickupConfirmBtn" onclick="confirmPickupAndSend()" disabled>📲 Enviar por WhatsApp</button>
    </div>
</div>

<!-- Modal: selector de opciones para combos "a elección" -->
<div class="combo-choice-modal" id="comboChoiceModal" role="dialog" aria-modal="true" aria-labelledby="comboChoiceTitle" style="display:none;">
    <div class="cart-modal-header">
        <div>
            <h3 id="comboChoiceTitle">Armá tu combo</h3>
            <span id="comboChoicePctBadge" class="combo-choice-pct-badge" style="display:none;"></span>
        </div>
        <button type="button" class="cart-modal-close" onclick="closeComboChoiceModal()" aria-label="Cerrar selector de combo">✕</button>
    </div>
    <div class="cart-modal-body" id="comboChoiceBody"></div>
    <div class="cart-modal-footer combo-choice-footer">
        <div class="combo-choice-price-summary">
            <del id="comboChoiceOldPrice" style="display:none;">$0</del>
            <strong id="comboChoiceFinalPrice">$0</strong>
            <span id="comboChoiceSavings" class="combo-savings-pill" style="display:none;"></span>
        </div>
        <button type="button" class="send-order" id="comboChoiceConfirmBtn" disabled onclick="confirmComboChoiceSelection()">Completá tu elección</button>
    </div>
</div>

<?php
$__combos_js = [];
if (!empty($carta_combos) && is_array($carta_combos)) {
    foreach ($carta_combos as $__cj) {
        $__compsJs = [];
        foreach ($__cj['components'] ?? [] as $__cc) {
            $__optsJs = [];
            if (!empty($__cc['options']) && is_array($__cc['options'])) {
                foreach ($__cc['options'] as $__op) {
                    $__optsJs[] = [
                        'item_id'    => (int)$__op['item_id'],
                        'variant_id' => !empty($__op['variant_id']) ? (int)$__op['variant_id'] : null,
                        'name'       => (string)$__op['name'],
                        'price'      => (float)$__op['price'],
                    ];
                }
            }
            $__compsJs[] = [
                'slot_index'  => (int)($__cc['slot_index'] ?? 0),
                'item_id'     => (int)($__cc['item_id'] ?? 0),
                'category_id' => (int)($__cc['category_id'] ?? 0),
                'variant_id'  => !empty($__cc['variant_id']) ? (int)$__cc['variant_id'] : null,
                'qty'         => (int)$__cc['qty'],
                'name'        => (string)$__cc['name'],
                'label'       => (string)($__cc['label'] ?? $__cc['name']),
                'role'        => (string)($__cc['role'] ?? 'fixed'),
                'is_choice'   => !empty($__cc['is_choice']),
                'unit_price'  => (float)($__cc['unit_price'] ?? 0),
                'options'     => $__optsJs,
            ];
        }
        $__combos_js[] = [
            'id'                         => (int)$__cj['id'],
            'name'                       => (string)$__cj['name'],
            'cart_display_name'          => (string)$__cj['cart_display_name'],
            'description'                => (string)$__cj['description'],
            'badge_text'                 => (string)$__cj['badge_text'],
            'has_choices'                => !empty($__cj['has_choices']),
            'price_varies'               => !empty($__cj['price_varies']),
            'discount_percent'           => (float)$__cj['discount_percent'],
            'effective_discount_percent' => (int)$__cj['effective_discount_percent'],
            'original_price'             => (float)$__cj['original_price'],
            'max_original_price'         => (float)($__cj['max_original_price'] ?? $__cj['original_price']),
            'combo_price'                => (float)$__cj['combo_price'],
            'savings'                    => (float)$__cj['savings'],
            'items_summary'              => (string)$__cj['items_summary'],
            'image_url'                  => (string)$__cj['primary_image'],
            'show_in_cart_upsell'        => !empty($__cj['show_in_cart_upsell']),
            'components'                 => $__compsJs,
        ];
    }
}
$__combos_show_upsell = !isset($carta_combos_cfg) || !is_array($carta_combos_cfg)
    ? true
    : !empty($carta_combos_cfg['show_cart_suggestions']);
$__combos_round_step = (isset($carta_combos_cfg) && is_array($carta_combos_cfg))
    ? (int)($carta_combos_cfg['price_rounding_step'] ?? 100)
    : 100;
$__combos_max_disc = (isset($carta_combos_cfg) && is_array($carta_combos_cfg))
    ? (float)($carta_combos_cfg['max_discount_percent'] ?? 35.0)
    : 35.0;
?>
<script>
window.__cartaUpsellCatalog       = <?php echo json_encode($__upsell_list, JSON_UNESCAPED_UNICODE); ?> || [];
window.__cartaCombosCatalog       = <?php echo json_encode($__combos_js, JSON_UNESCAPED_UNICODE); ?> || [];
window.__cartaCombosShowCartUpsell = <?php echo json_encode($__combos_show_upsell); ?>;
window.__cartaCombosRoundingStep  = <?php echo (int)$__combos_round_step; ?>;
window.__cartaCombosMaxDiscount   = <?php echo json_encode($__combos_max_disc); ?>;
window.__cartaMpAllowed           = <?php echo json_encode($__carta_mp_open); ?>;
(function () {
    var ENVIO_ALLOWED = window.__cartaMpAllowed
        ? ['Transferencia', 'Efectivo', 'Mercado Pago']
        : ['Transferencia', 'Efectivo'];

    function syncPaymentPillsUI(isEnvio) {
        var select = document.getElementById('paymentMethod');
        var current = select ? select.value : '';
        document.querySelectorAll('#paymentPills .pay-pill-btn').forEach(function(btn) {
            var val = btn.dataset.pay || '';
            var isRetiroOnly = btn.dataset.retiroOnly === '1';
            var hide = Boolean(isEnvio && isRetiroOnly);
            btn.classList.toggle('is-hidden', hide);
            btn.classList.toggle('active', !hide && current === val);
            btn.setAttribute('aria-checked', (!hide && current === val) ? 'true' : 'false');
        });
    }

    window.syncPaymentPillsUI = syncPaymentPillsUI;

    window.selectPaymentPill = function(value) {
        var select = document.getElementById('paymentMethod');
        if (!select) return;
        select.value = value;
        syncPaymentPillsUI(typeof deliveryType !== 'undefined' && deliveryType === 'envio');
        select.dispatchEvent(new Event('change', { bubbles: true }));
        if (typeof window.rrbbTrackCartaEvent === 'function') {
            window.rrbbTrackCartaEvent('payment_select', value);
        }
    };

    window.applyEnvioPaymentRestriction = function() {
        var select = document.getElementById('paymentMethod');
        var notice = document.getElementById('deliveryPaymentNotice');
        var shippingNotice = document.getElementById('shippingCostNotice');
        if (!select) return;

        if (!select.dataset.originalOptions) {
            var original = [];
            for (var i = 0; i < select.options.length; i++) {
                original.push({ value: select.options[i].value, text: select.options[i].text });
            }
            select.dataset.originalOptions = JSON.stringify(original);
        }

        var currentValue = select.value;
        select.innerHTML = '';
        var placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.text = 'Selecciona forma de pago';
        select.appendChild(placeholder);

        ENVIO_ALLOWED.forEach(function (value) {
            var opt = document.createElement('option');
            opt.value = value;
            opt.text = value;
            select.appendChild(opt);
        });

        select.value = ENVIO_ALLOWED.indexOf(currentValue) !== -1 ? currentValue : '';
        if (notice) notice.style.display = 'block';
        if (shippingNotice) shippingNotice.style.display = 'block';
        syncPaymentPillsUI(true);
        select.dispatchEvent(new Event('change', { bubbles: true }));
    };

    window.restorePaymentOptions = function() {
        var select = document.getElementById('paymentMethod');
        var notice = document.getElementById('deliveryPaymentNotice');
        var shippingNotice = document.getElementById('shippingCostNotice');
        if (!select) return;

        if (select.dataset.originalOptions) {
            var original = JSON.parse(select.dataset.originalOptions);
            var currentValue = select.value;
            select.innerHTML = '';
            original.forEach(function (o) {
                var opt = document.createElement('option');
                opt.value = o.value;
                opt.text = o.text;
                select.appendChild(opt);
            });
            select.value = currentValue;
            if (select.value !== currentValue) select.value = '';
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }

        if (notice) notice.style.display = 'none';
        if (shippingNotice) shippingNotice.style.display = 'none';
        syncPaymentPillsUI(false);
    };

    function init() {
        var btnEnvio = document.getElementById('btnEnvio');
        var btnRetiro = document.getElementById('btnRetiro');
        if (!btnEnvio || !btnRetiro) return;
        btnEnvio.addEventListener('click', window.applyEnvioPaymentRestriction);
        btnRetiro.addEventListener('click', window.restorePaymentOptions);
        syncPaymentPillsUI(false);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
</script>
