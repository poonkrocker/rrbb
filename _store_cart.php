<?php
/**
 * _store_cart.php — Barra sticky inferior y Bottom-Sheet de TIENDA (separado del carrito de Carta).
 *
 * Flujo en 2 pasos optimizado para abrir la app de Mercado Pago en iPhone / Android:
 *   Paso 1: Resumen + entrega (Retiro / Envío Google Maps) + datos del comprador -> genera orden y preferencia Wallet.
 *   Paso 2: Resumen + enlace `<a href="init_point">` directo (Universal Link iOS/Android).
 *
 * El carrito NO se borra antes de pagar; se limpia en `tienda_gracias.php` al confirmarse.
 */
$__store_ship_cost = isset($store_shipping_cost) ? (float)$store_shipping_cost : 0.0;
$__store_dyn_ship  = !empty($store_dynamic_shipping);
$__mp_cfg          = (isset($mp_store_cfg) && is_array($mp_store_cfg)) ? $mp_store_cfg : [];
$__mp_sandbox      = !empty($__mp_cfg['is_sandbox']);
?>
<!-- Barra inferior sticky carrito de tienda -->
<div class="cart-container" id="storeCartContainer" style="display:none;">
    <button type="button" class="cart-button" onclick="toggleStoreCart()" aria-label="Abrir tu compra">
        <span class="cart-bar-left">
            <span class="cart-badge" id="storeCartCount">0</span>
            <span class="cart-bar-label">Ver tu compra</span>
        </span>
        <span class="cart-bar-right">
            <span>$<span id="storeCartBarTotal">0</span></span>
            <span aria-hidden="true">→</span>
        </span>
    </button>
</div>

<div class="overlay" id="storeOverlay" onclick="closeStoreCart()"></div>

<div class="cart-modal store-cart-modal" id="storeCartModal" role="dialog" aria-modal="true" aria-labelledby="storeModalTitle">
    <div class="cart-modal-header">
        <h3 id="storeModalTitle">Tu Compra</h3>
        <button type="button" class="cart-modal-close" onclick="closeStoreCart()" aria-label="Cerrar ventana">✕</button>
    </div>

    <!-- PASO 1: Carrito + Entrega + Datos del comprador -->
    <div id="storeStepCart" class="store-step-wrap">
        <div class="cart-modal-body">
            <!-- 1. Resumen -->
            <div class="cart-section-card">
                <div class="cart-section-label">
                    <span>Resumen</span>
                    <span id="storeItemCountLabel"></span>
                </div>
                <div class="cart-items" id="storeCartItems"></div>
            </div>

            <!-- 2. Modo de entrega -->
            <div class="cart-section-card" id="storeDeliverySection">
                <div class="cart-section-label"><span>¿Cómo lo recibís?</span></div>
                <div id="storeMixedDeliveryHint" class="store-mixed-delivery-hint" style="display:none;">ℹ️ Elegí la entrega solo para los productos físicos; los ítems marcados «Sin retiro ni envío» quedan registrados sin entrega.</div>
                <div class="delivery-toggle">
                    <button type="button" class="delivery-btn active" id="storeBtnRetiro" onclick="setStoreDelivery('retiro')">🏪 Retiro en local</button>
                    <button type="button" class="delivery-btn" id="storeBtnEnvio" onclick="setStoreDelivery('envio')">🛵 Envío a domicilio</button>
                </div>
                <div id="storeAddressGroup" style="display:none">
                    <?php if ($__store_dyn_ship): ?>
                        <div class="shipping-addr-row">
                            <input type="text" id="storeAddress" placeholder="Calle y altura (ej. Av. Colón 2500)" autocomplete="street-address">
                            <button type="button" class="btn-calc-ship" id="storeCalcShipBtn" onclick="quoteStoreShipping()">📍 Calcular</button>
                        </div>
                        <input type="text" id="storeFloor" placeholder="Piso / Depto" maxlength="80" style="margin-top:8px;">
                        <div id="storeShippingQuoteBox" class="shipping-quote-box"></div>
                    <?php else: ?>
                        <input type="text" id="storeAddress" placeholder="Dirección completa de entrega" autocomplete="street-address">
                        <input type="text" id="storeFloor" placeholder="Piso / Depto" maxlength="80" style="margin-top:8px;">
                    <?php endif; ?>
                </div>
                <div id="storeShippingNotice" class="store-shipping-note">
                    <?php if ($__store_dyn_ship): ?>
                        🛵 Ingresá calle y altura y tocá <strong>Calcular</strong> para ver el costo del cadete según la distancia.
                    <?php elseif ($__store_ship_cost > 0): ?>
                        🛵 Costo de envío a domicilio: <strong>$<?php echo fmtArs($__store_ship_cost); ?></strong> (sumado al total).
                    <?php else: ?>
                        🛵 El costo del envío no está incluido en este total y se coordina por WhatsApp luego de la compra.
                    <?php endif; ?>
                </div>
            </div>

            <div class="cart-section-card" id="storeNoDeliverySection" style="display:none;">
                <div class="cart-section-label"><span>Entrega</span></div>
                <div class="store-nodelivery-banner">
                    🎟️ <strong>No requiere retiro ni envío.</strong> Tu compra queda registrada a tu nombre con los datos que completes abajo.
                </div>
            </div>

            <!-- 3. Datos del comprador -->
            <div class="cart-section-card">
                <div class="cart-section-label"><span>Tus datos</span></div>
                <div class="input-group">
                    <input type="text" id="storeName" placeholder="Nombre y apellido" required autocomplete="name">
                </div>
                <div class="input-row-2">
                    <div class="input-group">
                        <input type="email" id="storeEmail" placeholder="Email (comprobante)" required autocomplete="email">
                    </div>
                    <div class="input-group">
                        <input type="tel" id="storePhone" placeholder="Teléfono / WhatsApp" required autocomplete="tel">
                    </div>
                </div>
            </div>

            <div id="storeInlineError" class="cart-inline-error" role="alert"></div>
        </div>

        <div class="cart-modal-footer">
            <div class="cart-total-row">
                <span>Total</span>
                <span class="cart-total-amount">$<span id="storeCartTotal">0</span></span>
            </div>
            <div class="cart-actions">
                <button type="button" class="clear-cart" onclick="clearStoreCart()">Vaciar</button>
                <button type="button" class="send-order" id="storeContinueBtn" onclick="checkoutStore()">Continuar al pago →</button>
            </div>
        </div>
    </div>

    <!-- PASO 2: Confirmación + Enlace <a> directo hacia Mercado Pago (Universal Link iOS/Android) -->
    <div id="storeStepPay" class="store-step-wrap" style="display:none;">
        <div class="cart-modal-body">
            <?php if ($__mp_sandbox): ?>
                <div class="store-sandbox-pill">🧪 Modo Prueba (Sandbox) — No se realizan cobros reales</div>
            <?php endif; ?>
            <div class="store-pay-summary">
                <div style="font-size:.82rem;color:#654F38;">Pedido <strong id="storePayRef" style="color:var(--azul-elec);font-size:.94rem;"></strong></div>
                <div id="storePaySummaryMeta" style="font-size:.86rem;color:#654F38;margin-top:4px;"></div>
                <div style="margin-top:8px;padding-top:8px;border-top:1px dashed #E2D6BE;display:flex;justify-content:space-between;align-items:baseline;">
                    <span>Total a pagar</span>
                    <strong>$<span id="storePayTotal">0</span></strong>
                </div>
            </div>

            <div class="store-mp-app-wrap">
                <a id="storeMpAppLink" class="store-mp-app-btn" href="#">
                    💳 Pagar con Mercado Pago
                </a>
                <p class="store-mp-hint">
                    Tocá el botón para abrir Mercado Pago y confirmar tu compra de forma segura.
                </p>
            </div>

            <div style="text-align:center;">
                <button type="button" class="store-back-link" onclick="backToStoreCartStep()">← Editar datos o productos</button>
            </div>
        </div>
    </div>
</div>

<script>
    const STORE_CART_KEY         = 'store_cart';
    const STORE_SHIPPING_COST    = <?php echo json_encode(round($__store_ship_cost, 2)); ?>;
    const STORE_DYNAMIC_SHIPPING = <?php echo json_encode($__store_dyn_ship); ?>;
    let storeDeliveryType        = 'retiro';
    let storeShippingQuote       = null;
    let lastStoreTotal           = 0;

    function fmtStoreArs(amount) {
        if (typeof window.fmtArs === 'function') return window.fmtArs(amount);
        const n = Math.round((Number(amount) || 0) * 100) / 100;
        const digits = Number.isInteger(n) ? 0 : 2;
        return n.toLocaleString('es-AR', { minimumFractionDigits: digits, maximumFractionDigits: digits });
    }

    function rrbbTrackStoreEvent(step, label, value) {
        try {
            window.dataLayer = window.dataLayer || [];
            const ev = { event: 'tienda_' + step, tienda_step: step };
            if (label) ev.event_label = String(label);
            if (typeof value === 'number' && !isNaN(value)) ev.value = Number(value.toFixed(2));
            window.dataLayer.push(ev);
            if (typeof window.rrbbTrackBeacon === 'function') {
                const payload = { type: 'funnel', step: step };
                if (label) payload.item_name = String(label).slice(0, 160);
                if (typeof value === 'number' && !isNaN(value)) payload.value = Number(value.toFixed(2));
                window.rrbbTrackBeacon(payload);
            }
        } catch (e) {}
    }

    function showStoreError(msg, focusEl) {
        const box = document.getElementById('storeInlineError');
        if (box) {
            box.textContent = msg;
            box.classList.add('show');
            box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        } else {
            alert(msg);
        }
        if (focusEl && typeof focusEl.focus === 'function') {
            setTimeout(() => focusEl.focus(), 120);
        }
    }

    function clearStoreError() {
        const box = document.getElementById('storeInlineError');
        if (box) {
            box.textContent = '';
            box.classList.remove('show');
        }
    }

    function storeCartLineKey(item) {
        return String(item.id) + '::' + String(item.variantId || '');
    }

    function getStoreCart() {
        try {
            const raw = JSON.parse(localStorage.getItem(STORE_CART_KEY)) || [];
            return Array.isArray(raw) ? raw.filter(i => i && i.name && Number(i.price) >= 0) : [];
        } catch (e) {
            return [];
        }
    }
    function setStoreCart(cart) {
        localStorage.setItem(STORE_CART_KEY, JSON.stringify(cart));
    }

    if (typeof window.scrollToCategory !== 'function') {
        window.scrollToCategory = function (id, event, linkEl) {
            if (event) event.preventDefault();
            const el = document.getElementById(id);
            if (el) {
                const sticky = document.querySelector('.store-nav-sticky') || document.querySelector('.category-submenu');
                const offset = (sticky ? sticky.offsetHeight : 0) + 12;
                const y = el.getBoundingClientRect().top + window.pageYOffset - offset;
                window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' });
            }
            if (linkEl) {
                document.querySelectorAll('.category-submenu a').forEach(a => a.classList.remove('is-active'));
                linkEl.classList.add('is-active');
            }
        };
    }

    function selectStoreVariant(pill) {
        const picker = pill.closest('.store-variant-picker');
        if (!picker) return;
        picker.querySelectorAll('.store-variant-pill').forEach(p => p.classList.remove('active'));
        pill.classList.add('active');

        const price   = parseFloat(pill.dataset.variantPrice) || 0;
        const cmp     = parseFloat(pill.dataset.variantComparePrice) || 0;
        const desc    = pill.dataset.variantDesc || '';
        const descEl  = picker.querySelector('.variant-desc');
        if (descEl) descEl.textContent = desc;

        const card = pill.closest('.store-card');
        const priceEl = card ? (card.querySelector('.variant-current-price') || card.querySelector('.item-price')) : null;
        if (priceEl) {
            priceEl.dataset.price = price;
            priceEl.textContent = fmtStoreArs(price);
        }
        if (card) {
            const isSoldout = card.classList.contains('store-soldout');
            const hasDisc   = !isSoldout && cmp > price && price > 0;
            const cmpWrap   = card.querySelector('.price-compare');
            const cmpVal    = card.querySelector('.item-compare-price');
            const priceMain = card.querySelector('.price-main');
            const ribbon    = card.querySelector('.item-discount-ribbon');

            if (cmpWrap) {
                if (hasDisc) {
                    if (cmpVal) cmpVal.textContent = fmtStoreArs(cmp);
                    cmpWrap.hidden = false;
                } else {
                    if (cmpVal) cmpVal.textContent = '';
                    cmpWrap.hidden = true;
                }
            }
            if (priceMain) {
                priceMain.classList.toggle('is-sale-price', hasDisc);
            }
            if (ribbon) {
                const pct = hasDisc ? Math.round(((cmp - price) / cmp) * 100) : 0;
                if (hasDisc && pct > 0) {
                    ribbon.textContent = '-' + pct + '% OFF';
                    ribbon.hidden = false;
                } else {
                    ribbon.textContent = '';
                    ribbon.hidden = true;
                }
            }
        }
    }

    function addStoreItem(id, name, price, image, variantId = '', noDelivery = false) {
        const cart = getStoreCart();
        const key  = String(id) + '::' + String(variantId || '');
        const existing = cart.find(i => storeCartLineKey(i) === key);
        if (existing) {
            existing.quantity = (Number(existing.quantity) || 1) + 1;
            existing.noDelivery = Boolean(noDelivery);
        } else {
            cart.push({
                id: String(id),
                variantId: variantId || '',
                name: name,
                price: Number(price) || 0,
                image: image || '',
                noDelivery: Boolean(noDelivery),
                quantity: 1
            });
        }
        setStoreCart(cart);
        updateStoreCartUI();
        showStoreCartButton();

        if (typeof window.rrbbTrack === 'function') {
            window.rrbbTrack('add_to_cart', {
                id: variantId ? `${id}_${variantId}` : String(id),
                name: name,
                price: Number(price) || 0,
                quantity: 1
            });
        }
    }

    function incrementStoreCardItem(card) {
        if (!card || card.classList.contains('store-soldout')) return;
        const activeVar = card.querySelector('.store-variant-pill.active') || card.querySelector('.store-variant-pill');
        let itemName  = card.dataset.itemName || '';
        let itemPrice = parseFloat(card.dataset.itemPrice) || 0;
        let variantId = '';
        if (activeVar) {
            itemPrice = parseFloat(activeVar.dataset.variantPrice) || 0;
            const vName = activeVar.dataset.variantName || '';
            variantId = activeVar.dataset.variantId ? ('v' + activeVar.dataset.variantId) : '';
            if (vName) itemName = `${itemName} — ${vName}`;
        }
        const noDelivery = (card.dataset.noDelivery === 'true');
        addStoreItem(card.dataset.itemId, itemName, itemPrice, card.dataset.itemImage || '', variantId, noDelivery);
        const toast = card.querySelector('.added-toast');
        if (toast) {
            toast.classList.add('show');
            setTimeout(() => toast.classList.remove('show'), 1200);
        }
    }

    function decrementStoreCardItem(card) {
        if (!card) return;
        const id = String(card.dataset.itemId || '');
        const cart = getStoreCart();
        for (let i = cart.length - 1; i >= 0; i--) {
            if (String(cart[i].id) === id) {
                changeStoreQty(storeCartLineKey(cart[i]), -1);
                return;
            }
        }
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest('.store-variant-pill') || e.target.closest('.card-stepper')) return;
        const card = e.target.closest('.store-card');
        if (!card || card.classList.contains('store-soldout')) return;
        incrementStoreCardItem(card);
    });

    function changeStoreQty(lineKey, delta) {
        let cart = getStoreCart();
        const item = cart.find(i => storeCartLineKey(i) === lineKey);
        if (!item) return;
        item.quantity = (Number(item.quantity) || 1) + delta;
        if (delta < 0) {
            rrbbTrackStoreEvent('remove_from_cart', item.name, Number(item.price) || 0);
        }
        if (item.quantity <= 0) {
            cart = cart.filter(i => storeCartLineKey(i) !== lineKey);
        }
        setStoreCart(cart);
        updateStoreCartUI();
        if (cart.length === 0) closeStoreCart();
    }

    function isStoreCartItemNoDelivery(item) {
        if (!item) return false;
        const cards = document.querySelectorAll('.store-card[data-item-id]');
        for (let i = 0; i < cards.length; i++) {
            if (String(cards[i].dataset.itemId) === String(item.id)) {
                return cards[i].dataset.noDelivery === 'true';
            }
        }
        return Boolean(item.noDelivery);
    }

    function getStoreCartDeliveryState(cart) {
        let hasPhysical   = false;
        let hasNoDelivery = false;
        (cart || []).forEach(it => {
            if (isStoreCartItemNoDelivery(it)) {
                hasNoDelivery = true;
            } else {
                hasPhysical = true;
            }
        });
        return {
            hasPhysical: hasPhysical,
            hasNoDelivery: hasNoDelivery,
            needsDelivery: hasPhysical,
            isMixed: hasPhysical && hasNoDelivery,
            isOnlyNoDelivery: (cart || []).length > 0 && !hasPhysical
        };
    }

    function syncStoreDeliveryUI(cart) {
        const state     = getStoreCartDeliveryState(cart);
        const delivSec  = document.getElementById('storeDeliverySection');
        const noDelSec  = document.getElementById('storeNoDeliverySection');
        const mixedHint = document.getElementById('storeMixedDeliveryHint');
        if (state.isOnlyNoDelivery) {
            if (delivSec)  delivSec.style.display  = 'none';
            if (noDelSec)  noDelSec.style.display  = 'block';
            if (mixedHint) mixedHint.style.display = 'none';
        } else {
            if (delivSec)  delivSec.style.display  = 'block';
            if (noDelSec)  noDelSec.style.display  = 'none';
            if (mixedHint) mixedHint.style.display = state.isMixed ? 'block' : 'none';
        }
        return state;
    }

    function syncStoreCardBadges(cart) {
        const qtyById = {};
        cart.forEach(it => {
            const k = String(it.id || '');
            qtyById[k] = (qtyById[k] || 0) + (Number(it.quantity) || 1);
        });
        document.querySelectorAll('.store-card[data-item-id]').forEach(card => {
            const id = String(card.dataset.itemId || '');
            const q = qtyById[id] || 0;
            card.classList.toggle('in-cart', q > 0);
            const pill = card.querySelector('.card-qty-pill');
            if (pill) pill.textContent = q > 0 ? ('×' + q) : '';
            const stepper = card.querySelector('.card-stepper');
            const addBtn  = card.querySelector('.store-add-btn');
            if (stepper && addBtn) {
                stepper.classList.toggle('is-visible', q > 0);
                addBtn.style.display = q > 0 ? 'none' : 'inline-flex';
                const numEl = stepper.querySelector('.card-step-qty');
                if (numEl) numEl.textContent = String(q);
            }
        });
    }

    function updateStoreCartUI() {
        const cart        = getStoreCart();
        const count       = document.getElementById('storeCartCount');
        const barTotal    = document.getElementById('storeCartBarTotal');
        const totalEl     = document.getElementById('storeCartTotal');
        const itemsEl     = document.getElementById('storeCartItems');
        const container   = document.getElementById('storeCartContainer');
        const countLabel  = document.getElementById('storeItemCountLabel');
        const continueBtn = document.getElementById('storeContinueBtn');
        if (!count || !totalEl || !itemsEl || !container) return;

        syncStoreCardBadges(cart);
        const deliveryState = syncStoreDeliveryUI(cart);

        let total = 0, itemCount = 0;
        itemsEl.innerHTML = '';

        if (cart.length === 0) {
            itemsEl.innerHTML = '<p style="text-align:center; padding:12px 0; color:#654F38;">Tu carrito está vacío.</p>';
        }

        cart.forEach(item => {
            const qty       = Math.max(1, Number(item.quantity) || 1);
            const lineTotal = (Number(item.price) || 0) * qty;
            const lineKey   = storeCartLineKey(item);
            const isNoDeliv = isStoreCartItemNoDelivery(item);
            total += lineTotal;
            itemCount += qty;

            const row = document.createElement('div');
            row.className = 'store-cart-item';

            const qtyWrap = document.createElement('span');
            qtyWrap.className = 'qty-controls';
            const btnMinus = document.createElement('button');
            btnMinus.type = 'button';
            btnMinus.textContent = '−';
            btnMinus.setAttribute('aria-label', 'Quitar uno');
            btnMinus.onclick = () => changeStoreQty(lineKey, -1);
            const qtySpan = document.createElement('span');
            qtySpan.textContent = String(qty);
            const btnPlus = document.createElement('button');
            btnPlus.type = 'button';
            btnPlus.textContent = '+';
            btnPlus.setAttribute('aria-label', 'Sumar uno');
            btnPlus.onclick = () => changeStoreQty(lineKey, 1);
            qtyWrap.append(btnMinus, qtySpan, btnPlus);

            const sciName = document.createElement('span');
            sciName.className = 'sci-name';
            sciName.textContent = item.name;
            if (isNoDeliv) {
                const subTag = document.createElement('span');
                subTag.className = 'sci-subtag';
                subTag.textContent = '🎟️ Sin retiro ni envío';
                sciName.appendChild(subTag);
            }

            const priceSpan = document.createElement('span');
            priceSpan.style.fontWeight = '700';
            priceSpan.style.whiteSpace = 'nowrap';
            priceSpan.textContent = '$' + fmtStoreArs(lineTotal);

            row.append(qtyWrap, sciName, priceSpan);
            itemsEl.appendChild(row);
        });

        if (cart.length > 0 && deliveryState.needsDelivery && storeDeliveryType === 'envio') {
            const effShip = STORE_DYNAMIC_SHIPPING
                ? (storeShippingQuote && storeShippingQuote.ok ? Number(storeShippingQuote.cost || 0) : 0)
                : STORE_SHIPPING_COST;
            if (effShip > 0) {
                const kmTxt = (STORE_DYNAMIC_SHIPPING && storeShippingQuote && storeShippingQuote.distance_km != null)
                    ? (' (' + Number(storeShippingQuote.distance_km).toLocaleString('es-AR', { maximumFractionDigits: 1 }) + ' km)')
                    : '';
                const shipRow = document.createElement('div');
                shipRow.className = 'store-cart-item store-shipping-row';
                shipRow.innerHTML = '<span class="sci-name">🛵 Envío a domicilio' + kmTxt + '</span><span style="font-weight:700;white-space:nowrap;">$' + fmtStoreArs(effShip) + '</span>';
                itemsEl.appendChild(shipRow);
                total += effShip;
            }
        }

        lastStoreTotal = Number(total.toFixed(2));
        const fmtTot = fmtStoreArs(lastStoreTotal);

        count.textContent = itemCount;
        if (barTotal) barTotal.textContent = fmtTot;
        totalEl.textContent = fmtTot;
        if (countLabel) {
            countLabel.textContent = deliveryState.isOnlyNoDelivery
                ? (itemCount === 1 ? '1 ítem' : `${itemCount} ítems`)
                : (itemCount === 1 ? '1 producto' : `${itemCount} productos`);
        }
        if (continueBtn && !continueBtn.disabled) {
            continueBtn.textContent = `Continuar al pago · $${fmtTot} →`;
        }

        const hasItems = itemCount > 0;
        container.style.display = hasItems ? 'block' : 'none';
        document.body.classList.toggle('has-store-cart-bar', hasItems);
    }

    function showStoreCartButton() {
        const container = document.getElementById('storeCartContainer');
        if (!container) return;
        container.style.display = 'block';
        container.classList.add('active');
    }

    function showStoreStep(step) {
        const titleEl  = document.getElementById('storeModalTitle');
        const stepCart = document.getElementById('storeStepCart');
        const stepPay  = document.getElementById('storeStepPay');
        if (stepCart) stepCart.style.display = (step === 'cart') ? 'flex' : 'none';
        if (stepPay)  stepPay.style.display  = (step === 'pay')  ? 'flex' : 'none';
        if (titleEl)  titleEl.textContent    = (step === 'pay')  ? 'Confirmar y Pagar' : 'Tu Compra';
    }

    function backToStoreCartStep() {
        showStoreStep('cart');
    }

    function toggleStoreCart() {
        const modal   = document.getElementById('storeCartModal');
        const overlay = document.getElementById('storeOverlay');
        if (!modal || !overlay) return;
        const isVisible = modal.classList.contains('active');
        if (isVisible) {
            closeStoreCart();
            return;
        }
        clearStoreError();
        showStoreStep('cart');
        modal.style.display   = 'flex';
        overlay.style.display = 'block';
        modal.classList.add('active');
        overlay.classList.add('active');
        document.body.classList.add('modal-open');
        updateStoreCartUI();

        if (typeof window.rrbbTrack === 'function') {
            const cart = getStoreCart();
            if (cart.length > 0) {
                const { needsDelivery } = getStoreCartDeliveryState(cart);
                const sub   = cart.reduce((s, i) => s + (Number(i.price) || 0) * (Number(i.quantity) || 1), 0);
                const ship  = (needsDelivery && storeDeliveryType === 'envio')
                    ? (STORE_DYNAMIC_SHIPPING ? (storeShippingQuote && storeShippingQuote.ok ? Number(storeShippingQuote.cost || 0) : 0) : STORE_SHIPPING_COST)
                    : 0;
                const count = cart.reduce((s, i) => s + (Number(i.quantity) || 1), 0);
                window.rrbbTrack('begin_checkout', {
                    total: sub + ship,
                    itemCount: count,
                    items: cart.map(i => ({ item_id: String(i.id), item_name: i.name, price: Number(i.price) || 0, quantity: Number(i.quantity) || 1 }))
                });
            }
        }
    }

    function closeStoreCart() {
        const modal   = document.getElementById('storeCartModal');
        const overlay = document.getElementById('storeOverlay');
        if (modal)   { modal.style.display = 'none'; modal.classList.remove('active'); }
        if (overlay) { overlay.style.display = 'none'; overlay.classList.remove('active'); }
        document.body.classList.remove('modal-open');
        showStoreStep('cart');
    }

    function clearStoreCart() {
        const prev = getStoreCart();
        if (prev.length > 0) rrbbTrackStoreEvent('clear_cart', prev.length + ' items', lastStoreTotal);
        localStorage.removeItem(STORE_CART_KEY);
        storeShippingQuote = null;
        updateStoreCartUI();
        closeStoreCart();
    }

    function setStoreDelivery(type) {
        const nextType = (type === 'envio') ? 'envio' : 'retiro';
        const changed = (nextType !== storeDeliveryType);
        storeDeliveryType = nextType;
        const btnR = document.getElementById('storeBtnRetiro');
        const btnE = document.getElementById('storeBtnEnvio');
        const addr = document.getElementById('storeAddressGroup');
        const note = document.getElementById('storeShippingNotice');
        if (btnR) btnR.classList.toggle('active', storeDeliveryType === 'retiro');
        if (btnE) btnE.classList.toggle('active', storeDeliveryType === 'envio');
        if (addr) addr.style.display = storeDeliveryType === 'envio' ? 'block' : 'none';
        if (note) note.style.display = storeDeliveryType === 'envio' ? 'block' : 'none';
        if (changed) rrbbTrackStoreEvent('delivery_mode', storeDeliveryType);
        clearStoreError();
        updateStoreCartUI();
    }

    async function quoteStoreShipping() {
        if (!STORE_DYNAMIC_SHIPPING) return null;
        const addrInput = document.getElementById('storeAddress');
        const box       = document.getElementById('storeShippingQuoteBox');
        const btn       = document.getElementById('storeCalcShipBtn');
        const address   = (addrInput ? addrInput.value : '').trim();

        if (!address || address.length < 4) {
            storeShippingQuote = null;
            if (box) {
                box.className = 'shipping-quote-box err';
                box.textContent = 'Ingresá calle y altura (ej. Av. Colón 2500) para calcular el envío.';
            }
            rrbbTrackStoreEvent('shipping_quote_fail', 'short_address');
            updateStoreCartUI();
            return null;
        }

        if (btn) { btn.disabled = true; btn.textContent = '...'; }
        if (box) {
            box.className = 'shipping-quote-box loading';
            box.textContent = 'Calculando distancia con Google Maps...';
        }

        try {
            const res  = await fetch('shipping_quote.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ address: address, channel: 'tienda' })
            });
            const data = await res.json();
            if (data && data.ok && data.mode === 'distance') {
                storeShippingQuote = Object.assign({ address: address }, data);
                if (box) {
                    const kmTxt = Number(data.distance_km).toLocaleString('es-AR', { maximumFractionDigits: 1 });
                    box.className = 'shipping-quote-box ok';
                    box.textContent = `📍 ${data.formatted_address} (${kmTxt} km) — Envío: $${fmtStoreArs(data.cost)}`;
                }
                const note = document.getElementById('storeShippingNotice');
                if (note) note.style.display = 'none';
                rrbbTrackStoreEvent('shipping_quote_ok', Number(data.distance_km || 0).toFixed(1) + ' km', Number(data.cost) || 0);
            } else {
                storeShippingQuote = null;
                if (box) {
                    box.className = 'shipping-quote-box err';
                    box.textContent = (data && data.error) ? data.error : 'No pudimos calcular el envío para esa dirección.';
                }
                rrbbTrackStoreEvent('shipping_quote_fail', address.slice(0, 80));
            }
        } catch (err) {
            storeShippingQuote = null;
            if (box) {
                box.className = 'shipping-quote-box err';
                box.textContent = 'Error de conexión al calcular el envío. Intentá nuevamente.';
            }
            rrbbTrackStoreEvent('shipping_quote_fail', 'network_error');
        }
        if (btn) { btn.disabled = false; btn.textContent = '📍 Calcular'; }
        updateStoreCartUI();
        return storeShippingQuote;
    }

    async function checkoutStore() {
        clearStoreError();
        const cart = getStoreCart();
        if (cart.length === 0) {
            rrbbTrackStoreEvent('checkout_error', 'empty_cart');
            showStoreError('Tu carrito está vacío.');
            return;
        }

        const { needsDelivery } = getStoreCartDeliveryState(cart);
        const effectiveDeliveryType = needsDelivery ? storeDeliveryType : 'sin_entrega';

        const nameEl  = document.getElementById('storeName');
        const emailEl = document.getElementById('storeEmail');
        const phoneEl = document.getElementById('storePhone');
        const addrEl  = document.getElementById('storeAddress');
        const floorEl = document.getElementById('storeFloor');

        const name    = nameEl ? nameEl.value.trim() : '';
        const email   = emailEl ? emailEl.value.trim() : '';
        const phone   = phoneEl ? phoneEl.value.trim() : '';
        const address = (effectiveDeliveryType === 'envio' && addrEl) ? addrEl.value.trim() : '';
        const floor   = (effectiveDeliveryType === 'envio' && floorEl) ? floorEl.value.trim() : '';

        if (effectiveDeliveryType === 'envio' && !address) {
            rrbbTrackStoreEvent('checkout_error', 'missing_address');
            showStoreError('Ingresá la dirección completa de entrega.', addrEl);
            return;
        }
        if (!name) {
            rrbbTrackStoreEvent('checkout_error', 'missing_name');
            showStoreError('Ingresá tu nombre y apellido.', nameEl);
            return;
        }
        if (!email) {
            rrbbTrackStoreEvent('checkout_error', 'missing_email');
            showStoreError('Ingresá tu email para enviarte el comprobante.', emailEl);
            return;
        }
        if (!phone) {
            rrbbTrackStoreEvent('checkout_error', 'missing_phone');
            showStoreError('Ingresá tu teléfono o WhatsApp.', phoneEl);
            return;
        }

        if (effectiveDeliveryType === 'envio' && STORE_DYNAMIC_SHIPPING) {
            if (!storeShippingQuote || !storeShippingQuote.ok || storeShippingQuote.address !== address) {
                const q = await quoteStoreShipping();
                if (!q || !q.ok) {
                    rrbbTrackStoreEvent('checkout_error', 'shipping_not_quoted');
                    showStoreError('Calculá tu dirección de envío antes de continuar.', addrEl);
                    return;
                }
            }
        }

        try {
            localStorage.setItem('rrbb_customer_name', name);
            localStorage.setItem('rrbb_customer_email', email);
            localStorage.setItem('rrbb_customer_phone', phone);
            if (effectiveDeliveryType === 'envio') {
                if (address) localStorage.setItem('rrbb_customer_address', address);
                localStorage.setItem('rrbb_customer_floor', floor);
            }
        } catch (e) {}

        const __attr = (typeof window.rrbbGetAttribution === 'function') ? (window.rrbbGetAttribution() || {}) : {};
        const __sid  = (typeof window.rrbbGetSessionId === 'function') ? String(window.rrbbGetSessionId() || '') : '';
        const __clickId = String(__attr.click_id || __attr.fbclid || __attr.gclid || __attr.gbraid || __attr.wbraid || __attr.ttclid || __attr.msclkid || '');
        const payload = {
            items: cart.map(i => ({
                id: i.id,
                variantId: i.variantId || '',
                name: i.name,
                price: i.price,
                quantity: i.quantity
            })),
            customer: { name, email, phone },
            delivery: {
                type: effectiveDeliveryType,
                address: effectiveDeliveryType === 'envio' ? address : '',
                floor: effectiveDeliveryType === 'envio' ? floor : ''
            },
            session_id: __sid,
            utm_source: String(__attr.utm_source || (__attr.fbclid ? 'facebook_ads' : ((__attr.gclid || __attr.gbraid || __attr.wbraid) ? 'google_ads' : ''))),
            utm_medium: String(__attr.utm_medium || ''),
            utm_campaign: String(__attr.utm_campaign || ''),
            click_id: __clickId
        };

        const btn = document.getElementById('storeContinueBtn');
        const prevText = btn ? btn.textContent : '';
        if (btn) { btn.disabled = true; btn.textContent = 'Preparando pago...'; }

        try {
            const res = await fetch('tienda_checkout.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const data = await res.json();

            if (data.ok && data.demo && data.checkout_url) {
                localStorage.removeItem(STORE_CART_KEY);
                window.location.href = data.checkout_url;
                return;
            }

            if (data.ok && data.checkout_url) {
                const refEl  = document.getElementById('storePayRef');
                const totEl  = document.getElementById('storePayTotal');
                const metaEl = document.getElementById('storePaySummaryMeta');
                const linkEl = document.getElementById('storeMpAppLink');

                if (refEl)  refEl.textContent  = '#' + (data.reference || '');
                if (totEl)  totEl.textContent  = fmtStoreArs(data.total || 0);
                if (metaEl) {
                    const resolvedType = data.delivery_type || effectiveDeliveryType;
                    const addrDisplay  = floor ? (address + ' — ' + floor) : address;
                    if (resolvedType === 'sin_entrega') {
                        metaEl.textContent = '🎟️ Sin retiro ni envío · Confirmación a tu nombre';
                    } else if (resolvedType === 'envio') {
                        metaEl.textContent = '🛵 Envío a ' + addrDisplay;
                    } else {
                        metaEl.textContent = '🏪 Retiro en local (27 de abril 798)';
                    }
                }
                if (linkEl) linkEl.href = data.checkout_url;

                if (btn) { btn.disabled = false; btn.textContent = prevText; }
                showStoreStep('pay');
            } else {
                rrbbTrackStoreEvent('checkout_error', 'mp_pref_error');
                showStoreError(data.error || 'No se pudo iniciar el pago. Intentá de nuevo.');
                if (btn) { btn.disabled = false; btn.textContent = prevText; }
            }
        } catch (err) {
            console.error(err);
            rrbbTrackStoreEvent('checkout_error', 'network_error');
            showStoreError('Error de conexión al iniciar el pago.');
            if (btn) { btn.disabled = false; btn.textContent = prevText; }
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        try {
            const sName  = localStorage.getItem('rrbb_customer_name')    || '';
            const sEmail = localStorage.getItem('rrbb_customer_email')   || '';
            const sPhone = localStorage.getItem('rrbb_customer_phone')   || '';
            const sAddr  = localStorage.getItem('rrbb_customer_address') || '';
            const sFloor = localStorage.getItem('rrbb_customer_floor')   || '';
            if (sName  && document.getElementById('storeName'))    document.getElementById('storeName').value    = sName;
            if (sEmail && document.getElementById('storeEmail'))   document.getElementById('storeEmail').value   = sEmail;
            if (sPhone && document.getElementById('storePhone'))   document.getElementById('storePhone').value   = sPhone;
            if (sAddr  && document.getElementById('storeAddress')) document.getElementById('storeAddress').value = sAddr;
            if (sFloor && document.getElementById('storeFloor'))   document.getElementById('storeFloor').value   = sFloor;
        } catch (e) {}

        const addrEl = document.getElementById('storeAddress');
        if (addrEl && STORE_DYNAMIC_SHIPPING) {
            addrEl.addEventListener('input', function() {
                if (storeShippingQuote && storeShippingQuote.address !== addrEl.value.trim()) {
                    storeShippingQuote = null;
                    const box = document.getElementById('storeShippingQuoteBox');
                    if (box) { box.className = 'shipping-quote-box'; box.textContent = ''; }
                    updateStoreCartUI();
                }
            });
            addrEl.addEventListener('keydown', function(ev) {
                if (ev.key === 'Enter') { ev.preventDefault(); quoteStoreShipping(); }
            });
        }

        document.addEventListener('keydown', function(ev) {
            if (ev.key === 'Escape') {
                const modal = document.getElementById('storeCartModal');
                if (modal && modal.classList.contains('active')) closeStoreCart();
            }
        });

        updateStoreCartUI();
    });
</script>
