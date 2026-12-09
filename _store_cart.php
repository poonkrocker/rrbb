<?php
/**
 * _store_cart.php — Carrito de TIENDA (modal + JS), separado del carrito de pizzas.
 *
 * Flujo en 2 pasos optimizado para abrir la app de Mercado Pago en iPhone / Android:
 *   Paso 1: Carrito + datos del comprador -> genera la orden y la preferencia Wallet.
 *   Paso 2: Resumen + botón `<a href="init_point">` directo (gesto de usuario real que
 *           dispara Universal Links en iOS Safari para abrir la app de Mercado Pago).
 *
 * El carrito NO se borra antes de pagar; se limpia en `tienda_gracias.php` al confirmarse.
 */
$__store_ship_cost = isset($store_shipping_cost) ? (float)$store_shipping_cost : 0.0;
$__store_dyn_ship  = !empty($store_dynamic_shipping);
$__mp_cfg          = (isset($mp_store_cfg) && is_array($mp_store_cfg)) ? $mp_store_cfg : [];
$__mp_sandbox      = !empty($__mp_cfg['is_sandbox']);
?>
<!-- Botón flotante carrito de tienda -->
<div class="cart-container" id="storeCartContainer" style="display:none;">
    <div class="cart-button" onclick="toggleStoreCart()">
        🛍️
        <div class="cart-badge" id="storeCartCount">0</div>
    </div>
</div>

<div class="overlay" id="storeOverlay" onclick="closeStoreCart()"></div>

<div class="cart-modal store-cart-modal" id="storeCartModal">
    <div class="cart-modal-header">
        <h3 id="storeModalTitle">Tu Compra</h3>
        <button type="button" class="cart-modal-close" onclick="closeStoreCart()" aria-label="Cerrar ventana">✕</button>
    </div>

    <!-- PASO 1: Carrito + Datos del comprador -->
    <div id="storeStepCart">
        <div class="cart-items" id="storeCartItems"></div>

        <div class="cart-total">
            Total: $<span id="storeCartTotal">0</span>
        </div>

        <div class="checkout-section">
            <div class="input-group">
                <input type="text" id="storeName" placeholder="Nombre y apellido" required autocomplete="name">
            </div>
            <div class="input-group">
                <input type="email" id="storeEmail" placeholder="Email (para el comprobante)" required autocomplete="email">
            </div>
            <div class="input-group">
                <input type="tel" id="storePhone" placeholder="Teléfono / WhatsApp" required autocomplete="tel">
            </div>
            <div class="input-group">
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
                        <input type="text" id="storeFloor" placeholder="Piso / Depto (opcional)" maxlength="80" style="margin-top:6px;">
                        <div id="storeShippingQuoteBox" class="shipping-quote-box"></div>
                    <?php else: ?>
                        <input type="text" id="storeAddress" placeholder="Dirección completa de entrega" autocomplete="street-address">
                        <input type="text" id="storeFloor" placeholder="Piso / Depto (opcional)" maxlength="80" style="margin-top:6px;">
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
        </div>

        <div class="cart-actions">
            <button type="button" class="clear-cart" onclick="clearStoreCart()">Vaciar</button>
            <button type="button" class="send-order" id="storeContinueBtn" onclick="checkoutStore()">Continuar al pago</button>
        </div>
    </div>

    <!-- PASO 2: Confirmación + Enlace <a> directo hacia Mercado Pago (Universal Link iOS/Android) -->
    <div id="storeStepPay" style="display:none;">
        <?php if ($__mp_sandbox): ?>
            <div class="store-sandbox-pill">🧪 Modo Prueba (Sandbox) — No se realizan cobros reales</div>
        <?php endif; ?>
        <div class="store-pay-summary">
            <div>
                <div style="font-size:.82rem;color:#6b5a45;">Pedido <strong id="storePayRef" style="color:var(--azul-elec);font-size:.9rem;"></strong></div>
                <div id="storePaySummaryMeta" style="font-size:.82rem;color:#6b5a45;margin-top:2px;"></div>
                <div style="margin-top:6px;">Total a pagar: <strong>$<span id="storePayTotal">0</span></strong></div>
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

        <div style="text-align:center;margin-top:10px;">
            <button type="button" class="store-back-link" onclick="backToStoreCartStep()">← Editar datos o productos</button>
        </div>
    </div>
</div>

<script>
    const STORE_CART_KEY         = 'store_cart';
    const STORE_SHIPPING_COST    = <?php echo json_encode(round($__store_ship_cost, 2)); ?>;
    const STORE_DYNAMIC_SHIPPING = <?php echo json_encode($__store_dyn_ship); ?>;
    let storeDeliveryType        = 'retiro';
    let storeShippingQuote       = null;

    function fmtStoreArs(amount) {
        if (typeof window.fmtArs === 'function') return window.fmtArs(amount);
        const n = Math.round((Number(amount) || 0) * 100) / 100;
        const digits = Number.isInteger(n) ? 0 : 2;
        return n.toLocaleString('es-AR', { minimumFractionDigits: digits, maximumFractionDigits: digits });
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
        window.scrollToCategory = function (id, event) {
            if (event) event.preventDefault();
            const el = document.getElementById(id);
            if (el) {
                const navMenu = document.querySelector('.nav-menu');
                const section = el.closest('.menu-container') || document;
                const submenu = section.querySelector('.category-submenu');
                const offset  = (submenu ? submenu.offsetHeight : 0) + (navMenu ? navMenu.offsetHeight + 16 : 8);
                const y = el.getBoundingClientRect().top + window.pageYOffset - offset;
                window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' });
            }
        };
    }

    function selectStoreVariant(pill) {
        const picker = pill.closest('.store-variant-picker');
        if (!picker) return;
        picker.querySelectorAll('.store-variant-pill').forEach(p => p.classList.remove('active'));
        pill.classList.add('active');

        const price  = parseFloat(pill.dataset.variantPrice) || 0;
        const desc   = pill.dataset.variantDesc || '';
        const descEl = picker.querySelector('.variant-desc');
        if (descEl) descEl.textContent = desc;

        const card = pill.closest('.store-card');
        const priceEl = card ? (card.querySelector('.variant-current-price') || card.querySelector('.item-price')) : null;
        if (priceEl) {
            priceEl.dataset.price = price;
            priceEl.textContent = fmtStoreArs(price);
        }
    }

    function addStoreItem(id, name, price, image, variantId = '') {
        const cart = getStoreCart();
        const key  = String(id) + '::' + String(variantId || '');
        const existing = cart.find(i => storeCartLineKey(i) === key);
        if (existing) {
            existing.quantity = (Number(existing.quantity) || 1) + 1;
        } else {
            cart.push({
                id: String(id),
                variantId: variantId || '',
                name: name,
                price: Number(price) || 0,
                image: image || '',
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

    document.addEventListener('click', function (e) {
        const pill = e.target.closest('.store-variant-pill');
        if (pill) return;

        const card = e.target.closest('.store-card');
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

        addStoreItem(card.dataset.itemId, itemName, itemPrice, card.dataset.itemImage || '', variantId);

        const toast = card.querySelector('.added-toast');
        if (toast) {
            toast.classList.add('show');
            setTimeout(() => toast.classList.remove('show'), 1200);
        }
    });

    function changeStoreQty(lineKey, delta) {
        let cart = getStoreCart();
        const item = cart.find(i => storeCartLineKey(i) === lineKey);
        if (!item) return;
        item.quantity = (Number(item.quantity) || 1) + delta;
        if (item.quantity <= 0) {
            cart = cart.filter(i => storeCartLineKey(i) !== lineKey);
        }
        setStoreCart(cart);
        updateStoreCartUI();
        if (cart.length === 0) closeStoreCart();
    }

    function updateStoreCartUI() {
        const cart      = getStoreCart();
        const count     = document.getElementById('storeCartCount');
        const totalEl   = document.getElementById('storeCartTotal');
        const itemsEl   = document.getElementById('storeCartItems');
        const container = document.getElementById('storeCartContainer');
        if (!count || !totalEl || !itemsEl || !container) return;

        let total = 0, itemCount = 0;
        itemsEl.innerHTML = '';

        if (cart.length === 0) {
            itemsEl.innerHTML = '<p style="text-align:center; padding:14px 0;">Tu carrito está vacío.</p>';
        }

        cart.forEach(item => {
            const qty       = Math.max(1, Number(item.quantity) || 1);
            const lineTotal = (Number(item.price) || 0) * qty;
            const lineKey   = storeCartLineKey(item);
            total += lineTotal;
            itemCount += qty;

            const row = document.createElement('div');
            row.className = 'store-cart-item';

            const sciName = document.createElement('span');
            sciName.className = 'sci-name';
            sciName.textContent = item.name;

            const qtyWrap = document.createElement('span');
            qtyWrap.className = 'qty-controls';
            const btnMinus = document.createElement('button');
            btnMinus.type = 'button';
            btnMinus.textContent = '−';
            btnMinus.onclick = () => changeStoreQty(lineKey, -1);
            const qtySpan = document.createElement('span');
            qtySpan.textContent = String(qty);
            const btnPlus = document.createElement('button');
            btnPlus.type = 'button';
            btnPlus.textContent = '+';
            btnPlus.onclick = () => changeStoreQty(lineKey, 1);
            qtyWrap.append(btnMinus, qtySpan, btnPlus);

            const priceSpan = document.createElement('span');
            priceSpan.style.fontWeight = '700';
            priceSpan.textContent = '$' + fmtStoreArs(lineTotal);

            row.append(sciName, qtyWrap, priceSpan);
            itemsEl.appendChild(row);
        });

        if (cart.length > 0 && storeDeliveryType === 'envio') {
            const effShip = STORE_DYNAMIC_SHIPPING
                ? (storeShippingQuote && storeShippingQuote.ok ? Number(storeShippingQuote.cost || 0) : 0)
                : STORE_SHIPPING_COST;
            if (effShip > 0) {
                const kmTxt = (STORE_DYNAMIC_SHIPPING && storeShippingQuote && storeShippingQuote.distance_km != null)
                    ? (' (' + Number(storeShippingQuote.distance_km).toLocaleString('es-AR', { maximumFractionDigits: 1 }) + ' km)')
                    : '';
                const shipRow = document.createElement('div');
                shipRow.className = 'store-cart-item store-shipping-row';
                shipRow.innerHTML = '<span class="sci-name">🛵 Envío a domicilio' + kmTxt + '</span><span>$' + fmtStoreArs(effShip) + '</span>';
                itemsEl.appendChild(shipRow);
                total += effShip;
            }
        }

        count.textContent = itemCount;
        totalEl.textContent = fmtStoreArs(total);
        container.style.display = itemCount > 0 ? 'block' : 'none';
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
        if (stepCart) stepCart.style.display = (step === 'cart') ? 'block' : 'none';
        if (stepPay)  stepPay.style.display  = (step === 'pay')  ? 'block' : 'none';
        if (titleEl)  titleEl.textContent    = (step === 'pay')  ? 'Confirmar y Pagar' : 'Tu Compra';
    }

    function backToStoreCartStep() {
        showStoreStep('cart');
    }

    function toggleStoreCart() {
        const modal   = document.getElementById('storeCartModal');
        const overlay = document.getElementById('storeOverlay');
        if (!modal || !overlay) return;
        const isVisible = modal.classList.contains('active') || modal.style.display === 'block';
        if (isVisible) {
            closeStoreCart();
            return;
        }
        showStoreStep('cart');
        modal.style.display   = 'block';
        overlay.style.display = 'block';
        modal.classList.add('active');
        overlay.classList.add('active');
        updateStoreCartUI();

        if (typeof window.rrbbTrack === 'function') {
            const cart = getStoreCart();
            if (cart.length > 0) {
                const sub   = cart.reduce((s, i) => s + (Number(i.price) || 0) * (Number(i.quantity) || 1), 0);
                const ship  = (storeDeliveryType === 'envio')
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
        showStoreStep('cart');
    }

    function clearStoreCart() {
        localStorage.removeItem(STORE_CART_KEY);
        updateStoreCartUI();
        closeStoreCart();
    }

    function setStoreDelivery(type) {
        storeDeliveryType = (type === 'envio') ? 'envio' : 'retiro';
        const btnR = document.getElementById('storeBtnRetiro');
        const btnE = document.getElementById('storeBtnEnvio');
        const addr = document.getElementById('storeAddressGroup');
        const note = document.getElementById('storeShippingNotice');
        if (btnR) btnR.classList.toggle('active', storeDeliveryType === 'retiro');
        if (btnE) btnE.classList.toggle('active', storeDeliveryType === 'envio');
        if (addr) addr.style.display = storeDeliveryType === 'envio' ? 'block' : 'none';
        if (note) note.style.display = storeDeliveryType === 'envio' ? 'block' : 'none';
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
            } else {
                storeShippingQuote = null;
                if (box) {
                    box.className = 'shipping-quote-box err';
                    box.textContent = (data && data.error) ? data.error : 'No pudimos calcular el envío para esa dirección.';
                }
            }
        } catch (err) {
            storeShippingQuote = null;
            if (box) {
                box.className = 'shipping-quote-box err';
                box.textContent = 'Error de conexión al calcular el envío. Intentá nuevamente.';
            }
        }
        if (btn) { btn.disabled = false; btn.textContent = '📍 Calcular'; }
        updateStoreCartUI();
        return storeShippingQuote;
    }

    async function checkoutStore() {
        const cart = getStoreCart();
        if (cart.length === 0) { alert('Tu carrito está vacío.'); return; }

        const name    = document.getElementById('storeName').value.trim();
        const email   = document.getElementById('storeEmail').value.trim();
        const phone   = document.getElementById('storePhone').value.trim();
        const address = document.getElementById('storeAddress')?.value.trim() || '';
        const floor   = document.getElementById('storeFloor')?.value.trim() || '';

        if (!name)  { alert('Ingresá tu nombre y apellido.'); return; }
        if (!email) { alert('Ingresá tu email.'); return; }
        if (!phone) { alert('Ingresá tu teléfono o WhatsApp.'); return; }
        if (storeDeliveryType === 'envio' && !address) { alert('Ingresá la dirección completa de entrega.'); return; }

        if (storeDeliveryType === 'envio' && STORE_DYNAMIC_SHIPPING) {
            if (!storeShippingQuote || !storeShippingQuote.ok || storeShippingQuote.address !== address) {
                const q = await quoteStoreShipping();
                if (!q || !q.ok) {
                    alert('Verificá tu dirección de envío antes de continuar.');
                    return;
                }
            }
        }

        try {
            localStorage.setItem('rrbb_customer_name', name);
            localStorage.setItem('rrbb_customer_email', email);
            localStorage.setItem('rrbb_customer_phone', phone);
            if (address) localStorage.setItem('rrbb_customer_address', address);
            localStorage.setItem('rrbb_customer_floor', floor);
        } catch (e) {}

        const payload = {
            items: cart.map(i => ({
                id: i.id,
                variantId: i.variantId || '',
                name: i.name,
                price: i.price,
                quantity: i.quantity
            })),
            customer: { name, email, phone },
            delivery: { type: storeDeliveryType, address, floor }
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
                    const addrDisplay = floor ? (address + ' — ' + floor) : address;
                    metaEl.textContent = storeDeliveryType === 'envio'
                        ? ('🛵 Envío a ' + addrDisplay)
                        : '🏪 Retiro en local (27 de abril 798)';
                }
                if (linkEl) linkEl.href = data.checkout_url;

                if (btn) { btn.disabled = false; btn.textContent = prevText; }
                showStoreStep('pay');
            } else {
                alert(data.error || 'No se pudo iniciar el pago. Intentá de nuevo.');
                if (btn) { btn.disabled = false; btn.textContent = prevText; }
            }
        } catch (err) {
            console.error(err);
            alert('Error de conexión al iniciar el pago.');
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

        updateStoreCartUI();
    });
</script>
