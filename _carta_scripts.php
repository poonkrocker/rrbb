<?php
/**
 * _carta_scripts.php — Lógica JS unificada de Carta, Filtros, ScrollSpy de Categorías,
 *                      Carrito con Stepper y Upsell, Envío Google Maps, Pagos
 *                      (incluyendo Mercado Pago solo con local abierto -> WhatsApp post-pago)
 *                      y Tracking completo de micro-eventos + Analytics / Pizzalog.
 */
?>
<script>
    const isOpen     = <?php echo json_encode((bool)$is_open); ?>;
    const isPreorder = !isOpen;

    const SHIFT_START     = <?php echo $shift_start_iso ? json_encode($shift_start_iso) : 'null'; ?>;
    const SHIFT_END       = <?php echo $shift_end_iso   ? json_encode($shift_end_iso)   : 'null'; ?>;
    const PREP_BUFFER_MIN = 15;
    const SLOT_MIN        = 15;
    let selectedPickupTime = null;
    let deliveryType       = 'retiro';
    let showImageInterval  = null;
    let currentCartaFilter = 'all';
    let lastComputedTotal  = 0;

    const TRANSFER_ALIAS         = <?php echo json_encode($transfer_alias); ?>;
    const TRANSFER_HOLDER        = <?php echo json_encode($transfer_holder); ?>;
    const CARTA_DYNAMIC_SHIPPING = <?php echo json_encode(!empty($carta_dynamic_shipping)); ?>;
    let cartaShippingQuote       = null;

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function fmtArs(amount) {
        const n = Math.round((Number(amount) || 0) * 100) / 100;
        const digits = Number.isInteger(n) ? 0 : 2;
        return n.toLocaleString('es-AR', { minimumFractionDigits: digits, maximumFractionDigits: digits });
    }
    window.fmtArs = fmtArs;

    // Helper centralizado de micro-eventos (dataLayer + funnel_events en BD)
    function rrbbTrackCartaEvent(step, label, value) {
        try {
            window.dataLayer = window.dataLayer || [];
            const dlObj = { event: 'carta_' + step, carta_step: step };
            if (label !== undefined && label !== null && label !== '') dlObj.event_label = String(label);
            if (typeof value === 'number' && !isNaN(value)) dlObj.value = Number(value.toFixed(2));
            window.dataLayer.push(dlObj);

            if (typeof window.rrbbTrackBeacon === 'function') {
                const payload = { type: 'funnel', step: step };
                if (label !== undefined && label !== null && label !== '') payload.item_name = String(label).slice(0, 160);
                if (typeof value === 'number' && !isNaN(value)) payload.value = Number(value.toFixed(2));
                window.rrbbTrackBeacon(payload);
            }
        } catch (e) {}
    }
    window.rrbbTrackCartaEvent = rrbbTrackCartaEvent;

    function normalizePay(str) {
        return String(str || '')
            .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .trim().toLowerCase();
    }

    function showCartError(msg, focusEl) {
        const box = document.getElementById('cartInlineError');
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

    function clearCartError() {
        const box = document.getElementById('cartInlineError');
        if (box) {
            box.textContent = '';
            box.classList.remove('show');
        }
    }

    function restoreSavedCustomerData() {
        try {
            const savedName  = localStorage.getItem('rrbb_customer_name')    || '';
            const savedPhone = localStorage.getItem('rrbb_customer_phone')   || '';
            const savedAddr  = localStorage.getItem('rrbb_customer_address') || '';
            const savedFloor = localStorage.getItem('rrbb_customer_floor')   || '';
            const savedDeliv = localStorage.getItem('rrbb_delivery_type')    || '';

            const nameEl  = document.getElementById('customerName');
            const phoneEl = document.getElementById('customerPhone');
            const addrEl  = document.getElementById('deliveryAddress');
            const floorEl = document.getElementById('deliveryFloor');
            const notice  = document.getElementById('savedCustomerNotice');

            let restoredAny = false;
            if (nameEl && !nameEl.value && savedName)    { nameEl.value = savedName; restoredAny = true; }
            if (phoneEl && !phoneEl.value && savedPhone) { phoneEl.value = savedPhone; restoredAny = true; }
            if (addrEl && !addrEl.value && savedAddr)    { addrEl.value = savedAddr; }
            if (floorEl && !floorEl.value && savedFloor) { floorEl.value = savedFloor; }

            if (savedDeliv === 'envio' && savedAddr) {
                setDelivery('envio', true);
                if (typeof window.applyEnvioPaymentRestriction === 'function') {
                    window.applyEnvioPaymentRestriction();
                }
            }
            if (notice && restoredAny) {
                notice.style.display = 'block';
            }
        } catch (e) {}
    }

    // ── ScrollSpy para resaltar categoría activa en la barra sticky ──
    function initCategoryScrollSpy() {
        const sections = document.querySelectorAll('.category-section[data-cat-anchor]');
        if (!sections.length || !('IntersectionObserver' in window)) return;

        const linksMap = {};
        document.querySelectorAll('.category-submenu a[data-cat-target]').forEach(a => {
            linksMap[a.dataset.catTarget] = a;
        });

        const setActiveLink = (anchor) => {
            Object.keys(linksMap).forEach(k => {
                linksMap[k].classList.toggle('is-active', k === anchor);
            });
            const activeEl = linksMap[anchor];
            if (activeEl && typeof activeEl.scrollIntoView === 'function') {
                activeEl.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
            }
        };

        const io = new IntersectionObserver((entries) => {
            let topCandidate = null;
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    if (!topCandidate || entry.boundingClientRect.top < topCandidate.boundingClientRect.top) {
                        topCandidate = entry;
                    }
                }
            });
            if (topCandidate) {
                const anchor = topCandidate.target.dataset.catAnchor;
                if (anchor && linksMap[anchor]) setActiveLink(anchor);
            }
        }, { rootMargin: '-18% 0px -68% 0px', threshold: 0.01 });

        sections.forEach(sec => io.observe(sec));
    }

    // ── Filtros rápidos (Todas / Veganas / Destacadas) ──
    function setCartaFilter(mode, btn) {
        currentCartaFilter = mode || 'all';
        document.querySelectorAll('.carta-filter-pill').forEach(p => {
            p.classList.toggle('is-active', p === btn || p.dataset.filter === currentCartaFilter);
        });

        document.querySelectorAll('.category-section').forEach(sec => {
            if (sec.classList.contains('secret-category') && !document.body.classList.contains('secret-mode')) {
                return;
            }
            let visibleInCat = 0;
            sec.querySelectorAll('.pizza-item').forEach(card => {
                if (card.classList.contains('secret-item') && !document.body.classList.contains('secret-mode')) {
                    return;
                }
                let match = true;
                if (currentCartaFilter === 'vegan') {
                    match = card.dataset.hasVegan === 'true';
                } else if (currentCartaFilter === 'featured') {
                    match = card.dataset.isFeatured === 'true';
                }
                card.classList.toggle('is-filtered-out', !match);
                if (match) visibleInCat++;
            });
            sec.classList.toggle('is-filtered-empty', visibleInCat === 0);
        });

        if (currentCartaFilter !== 'all') {
            rrbbTrackCartaEvent('filter_use', currentCartaFilter);
        }
    }

    // ── Carrusel horizontal de Combos (botones ‹ / › en desktop según overflow) ──
    function initCombosCarousel() {
        const wrap = document.querySelector('[data-combos-carousel]');
        if (!wrap) return;
        const track = wrap.querySelector('.combos-list');
        const prevBtn = wrap.querySelector('.combos-nav-btn--prev');
        const nextBtn = wrap.querySelector('.combos-nav-btn--next');
        if (!track || (!prevBtn && !nextBtn)) return;

        const updateArrows = () => {
            const maxScroll = Math.max(0, track.scrollWidth - track.clientWidth);
            const hasOverflow = maxScroll > 4;
            if (prevBtn) {
                prevBtn.classList.toggle('is-visible', hasOverflow && track.scrollLeft > 4);
            }
            if (nextBtn) {
                nextBtn.classList.toggle('is-visible', hasOverflow && track.scrollLeft < maxScroll - 4);
            }
        };

        const getStep = () => {
            const card = track.querySelector('.combo-card');
            if (!card) return 320;
            const styles = window.getComputedStyle(track);
            const gap = parseFloat(styles.columnGap || styles.gap || '12') || 12;
            return Math.max(240, card.getBoundingClientRect().width + gap);
        };

        [prevBtn, nextBtn].forEach(btn => {
            if (!btn) return;
            btn.addEventListener('click', (ev) => {
                ev.preventDefault();
                ev.stopPropagation();
                const dir = Number(btn.dataset.combosDir || 1);
                track.scrollBy({ left: dir * getStep(), behavior: 'smooth' });
            });
        });

        track.addEventListener('scroll', updateArrows, { passive: true });
        window.addEventListener('resize', updateArrows);
        setTimeout(updateArrows, 60);
    }

    document.addEventListener('DOMContentLoaded', function() {
        restoreSavedCustomerData();
        updateCartUI();
        initCategoryScrollSpy();
        initCombosCarousel();

        const paymentMethodSelect = document.getElementById('paymentMethod');
        if (paymentMethodSelect) {
            paymentMethodSelect.addEventListener('change', function() {
                clearCartError();
                updateCartUI();
            });
        }

        const addrEl = document.getElementById('deliveryAddress');
        const calcBtn = document.getElementById('cartaCalcShipBtn');
        if (addrEl && CARTA_DYNAMIC_SHIPPING) {
            addrEl.addEventListener('input', function() {
                const val = addrEl.value.trim();
                if (cartaShippingQuote && cartaShippingQuote.address !== val) {
                    cartaShippingQuote = null;
                    const box = document.getElementById('cartaShippingQuoteBox');
                    if (box) { box.className = 'carta-ship-box'; box.innerHTML = ''; }
                    updateCartUI();
                }
                if (calcBtn) {
                    calcBtn.classList.toggle('needs-calc', val.length >= 4 && (!cartaShippingQuote || !cartaShippingQuote.ok));
                }
            });
            addrEl.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    quoteCartaShipping();
                }
            });
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') onOverlayClick();
        });

        const secretStage = document.getElementById('secretPeekStage');
        const secretImage = document.getElementById('secret-image');
        const secretStill = document.getElementById('secret-still');
        if (secretStage && secretImage) {
            const captureStillFrame = function() {
                if (!secretStill || !secretImage.naturalWidth || !secretImage.naturalHeight) return;
                try {
                    secretStill.width  = secretImage.naturalWidth;
                    secretStill.height = secretImage.naturalHeight;
                    const ctx = secretStill.getContext('2d');
                    if (ctx) {
                        ctx.clearRect(0, 0, secretStill.width, secretStill.height);
                        ctx.drawImage(secretImage, 0, 0);
                        secretStage.classList.add('has-still');
                    }
                } catch (e) {}
            };
            if (secretImage.complete && secretImage.naturalWidth > 0) {
                captureStillFrame();
            } else {
                secretImage.addEventListener('load', captureStillFrame, { once: true });
            }

            let secretPeekTimeout = null;
            window.__triggerSecretPeek = function(durationMs, fullReveal) {
                if (document.body.classList.contains('secret-mode')) return;
                secretStage.classList.add('is-resting');
                secretStage.classList.toggle('is-open-peek', Boolean(fullReveal));
                secretStage.classList.toggle('is-peeking', !fullReveal);
                if (secretPeekTimeout) clearTimeout(secretPeekTimeout);
                secretPeekTimeout = setTimeout(function() {
                    secretStage.classList.remove('is-peeking', 'is-open-peek');
                }, durationMs || 3800);
            };

            // Aparece rápido al cargar (~2.2s), se asoma un instante y queda solapado quieto abajo
            setTimeout(function() {
                window.__triggerSecretPeek(3800, false);
            }, 2200);

            // Luego vuelve a asomarse de forma sutil cada 35 segundos
            showImageInterval = setInterval(function() {
                window.__triggerSecretPeek(3800, false);
            }, 35000);
        }
    });

    function toggleSecretMode(ev) {
        if (ev && ev.preventDefault) ev.preventDefault();
        if (ev && ev.stopPropagation) ev.stopPropagation();
        const secretStage = document.getElementById('secretPeekStage');
        const isDesktopHover = window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;

        // En celular/táctil: 1er tap sube para mostrarse completo (baja solo en 3.8s si no vuelve a tocar); 2do tap abre la Carta Secreta
        if (!isDesktopHover && secretStage && !secretStage.classList.contains('is-open-peek')) {
            if (typeof window.__triggerSecretPeek === 'function') {
                window.__triggerSecretPeek(3800, true);
            } else {
                secretStage.classList.add('is-resting', 'is-open-peek');
            }
            return;
        }

        document.body.classList.add('secret-mode');
        if (showImageInterval) {
            clearInterval(showImageInterval);
            showImageInterval = null;
        }
        const dock = document.getElementById('secretPeekDock');
        if (dock) dock.style.display = 'none';

        const unlockToast = document.getElementById('secretUnlockToast');
        if (unlockToast) {
            unlockToast.classList.add('show');
            setTimeout(() => unlockToast.classList.remove('show'), 3200);
        }
        const secretSec = document.querySelector('.secret-category') || document.querySelector('.secret-item');
        if (secretSec) secretSec.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function scrollToCategory(categoryId, ev, linkEl) {
        if (ev && ev.preventDefault) ev.preventDefault();
        if (currentCartaFilter !== 'all') {
            setCartaFilter('all', document.querySelector('.carta-filter-pill[data-filter="all"]'));
        }
        const element = document.getElementById(categoryId);
        if (element) {
            const sticky = document.querySelector('.carta-nav-sticky');
            const offset = (sticky ? sticky.offsetHeight : 0) + 12;
            const y = element.getBoundingClientRect().top + window.pageYOffset - offset;
            window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' });
        }
        if (linkEl) {
            document.querySelectorAll('.category-submenu a').forEach(a => a.classList.remove('is-active'));
            linkEl.classList.add('is-active');
            rrbbTrackCartaEvent('category_click', linkEl.dataset.catName || categoryId);
        }
    }

    // ── Variantes inline (1 a 3) y Extras ──
    function syncCardDiscountUI(card, basePrice, baseCompare, extrasTotal) {
        if (!card) return;
        const saleBase = Math.max(0, Number(basePrice) || 0);
        const cmpBase  = Number(baseCompare) || 0;
        const extraSum = Math.max(0, Number(extrasTotal) || 0);
        const finalPrice = saleBase + extraSum;

        const priceEl = card.querySelector('.variant-current-price') || card.querySelector('.item-price');
        if (priceEl) {
            priceEl.dataset.price = finalPrice;
            priceEl.textContent = fmtArs(finalPrice);
        }

        const hasDisc = cmpBase > saleBase && saleBase > 0;
        const cmpWrap = card.querySelector('.price-compare');
        const cmpVal  = card.querySelector('.item-compare-price');
        const priceMain = card.querySelector('.price-main');
        const ribbon  = card.querySelector('.item-discount-ribbon');

        if (cmpWrap) {
            if (hasDisc) {
                if (cmpVal) cmpVal.textContent = fmtArs(cmpBase + extraSum);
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
            const pct = hasDisc ? Math.round(((cmpBase - saleBase) / cmpBase) * 100) : 0;
            if (hasDisc && pct > 0) {
                ribbon.textContent = '-' + pct + '% OFF';
                ribbon.hidden = false;
            } else {
                ribbon.textContent = '';
                ribbon.hidden = true;
            }
        }
    }

    function selectVariant(pill) {
        const picker = pill.closest('.variant-picker');
        if (!picker) return;
        picker.querySelectorAll('.variant-pill').forEach(p => p.classList.remove('active'));
        pill.classList.add('active');

        const variantPrice   = parseFloat(pill.dataset.variantPrice) || 0;
        const variantCompare = parseFloat(pill.dataset.variantComparePrice) || 0;
        const desc = pill.dataset.variantDesc || '';

        const descEl = picker.querySelector('.variant-desc');
        if (descEl) descEl.textContent = desc;

        const card = pill.closest('.pizza-item');
        let extrasTotal = 0;
        if (card) {
            card.querySelectorAll('.extra-pill.active').forEach(ep => {
                extrasTotal += parseFloat(ep.dataset.extraPrice) || 0;
            });
        }

        syncCardDiscountUI(card, variantPrice, variantCompare, extrasTotal);
    }

    function toggleItemExtra(btn, ev) {
        if (ev) {
            ev.stopPropagation();
            ev.preventDefault();
        }
        btn.classList.toggle('active');
        const isNowActive = btn.classList.contains('active');
        const plusSpan = btn.querySelector('.extra-plus');
        if (plusSpan) {
            plusSpan.textContent = isNowActive ? '✓' : '+';
        }

        if (isNowActive) {
            rrbbTrackCartaEvent('extra_add', btn.dataset.extraName || '', parseFloat(btn.dataset.extraPrice) || 0);
        }

        const card = btn.closest('.pizza-item');
        if (!card) return;

        const activeVariant = card.querySelector('.variant-pill.active') || card.querySelector('.variant-pill');
        const basePrice = activeVariant
            ? (parseFloat(activeVariant.dataset.variantPrice) || 0)
            : (parseFloat(card.dataset.itemPrice) || 0);
        const baseCompare = activeVariant
            ? (parseFloat(activeVariant.dataset.variantComparePrice) || 0)
            : (parseFloat(card.dataset.itemComparePrice) || 0);

        let extrasTotal = 0;
        card.querySelectorAll('.extra-pill.active').forEach(pill => {
            extrasTotal += parseFloat(pill.dataset.extraPrice) || 0;
        });

        syncCardDiscountUI(card, basePrice, baseCompare, extrasTotal);
    }

    function addCardItemToCart(card, isVegan = false) {
        if (!card) return;
        const baseName = card.dataset.itemName || '';
        const itemId   = card.dataset.itemId || '';

        const activeVariant = card.querySelector('.variant-pill.active') || card.querySelector('.variant-pill');
        let basePrice = 0;
        let baseCompare = 0;
        let itemDisplayName = baseName;
        let variantId = null;

        if (activeVariant) {
            basePrice = parseFloat(activeVariant.dataset.variantPrice) || 0;
            baseCompare = parseFloat(activeVariant.dataset.variantComparePrice) || 0;
            const vName = activeVariant.dataset.variantName || '';
            variantId = activeVariant.dataset.variantId ? ('v' + activeVariant.dataset.variantId) : null;
            itemDisplayName = `${baseName} — ${vName}`;
        } else {
            basePrice = parseFloat(card.dataset.itemPrice) || 0;
            baseCompare = parseFloat(card.dataset.itemComparePrice) || 0;
        }

        const activePills = card.querySelectorAll('.extra-pill.active');
        const selectedExtras = [];
        const selectedExtraIds = [];
        let extrasTotal = 0;
        activePills.forEach(pill => {
            const extraId    = parseInt(pill.dataset.extraId || '0', 10);
            const extraName  = pill.dataset.extraName || '';
            const extraPrice = parseFloat(pill.dataset.extraPrice) || 0;
            if (extraName) selectedExtras.push(extraName);
            if (extraId > 0) selectedExtraIds.push(extraId);
            extrasTotal += extraPrice;
        });

        if (isVegan) {
            rrbbTrackCartaEvent('vegan_toggle', itemDisplayName);
        }

        let displayName = isVegan ? `${itemDisplayName} (Vegana)` : itemDisplayName;
        if (selectedExtras.length > 0) {
            displayName += ` (+ ${selectedExtras.join(', + ')})`;
        }

        const finalPrice = basePrice + extrasTotal;
        addToCart(displayName, finalPrice, String(itemId), Boolean(isVegan), variantId, selectedExtraIds);

        const toast = card.querySelector('.added-toast');
        if (toast) {
            toast.classList.add('show');
            setTimeout(() => toast.classList.remove('show'), 1200);
        }

        if (activePills.length > 0) {
            activePills.forEach(pill => {
                pill.classList.remove('active');
                const plusSpan = pill.querySelector('.extra-plus');
                if (plusSpan) plusSpan.textContent = '+';
            });
            syncCardDiscountUI(card, basePrice, baseCompare, 0);
        }
    }

    function decrementCardItem(card) {
        if (!card) return;
        const itemId = String(card.dataset.itemId || '');
        const cart = getCleanCart();
        // Busca desde el final la última línea de este producto (preferencia por la línea simple sin extras)
        let idx = -1;
        for (let i = cart.length - 1; i >= 0; i--) {
            if (String(cart[i].id) === itemId) {
                idx = i;
                break;
            }
        }
        if (idx !== -1) {
            changeCartItemQty(idx, -1);
        }
    }

    function getCleanCart() {
        try {
            const raw = JSON.parse(localStorage.getItem('cart')) || [];
            if (!Array.isArray(raw)) return [];
            return raw.filter(it => it && typeof it.name === 'string' && Number(it.price) >= 0);
        } catch (e) {
            return [];
        }
    }

    function findCartaCombo(comboId) {
        const list = Array.isArray(window.__cartaCombosCatalog) ? window.__cartaCombosCatalog : [];
        return list.find(c => Number(c.id) === Number(comboId)) || null;
    }

    let comboChoiceState = null;

    function calcCartaComboPrice(originalPrice, discountPercent) {
        const roundStep = Number(window.__cartaCombosRoundingStep);
        const step = Number.isFinite(roundStep) && roundStep >= 0 ? roundStep : 100;
        const maxPctRaw = Number(window.__cartaCombosMaxDiscount);
        const maxPct = Number.isFinite(maxPctRaw) && maxPctRaw > 0 ? maxPctRaw : 70;
        const orig = Math.max(0, Math.round((Number(originalPrice) || 0) * 100) / 100);
        const pct = Math.max(0, Math.min(maxPct, Number(discountPercent) || 0));
        if (orig <= 0) return { original: 0, final: 0, savings: 0, effPct: 0 };
        const raw = Math.round(orig * (1 - pct / 100) * 100) / 100;
        let final = raw;
        if (pct > 0 && step > 0 && orig > step) {
            let rounded = Math.round(raw / step) * step;
            if (rounded >= orig) {
                const floored = Math.floor(raw / step) * step;
                rounded = (floored > 0 && floored < orig) ? floored : raw;
            }
            final = Math.max(1, rounded);
        }
        if (final > orig) final = orig;
        const savings = Math.max(0, Math.round((orig - final) * 100) / 100);
        const effPct = (orig > 0 && savings > 0) ? Math.round((savings / orig) * 100) : 0;
        return { original: orig, final: final, savings: savings, effPct: effPct };
    }

    function buildComboChoiceKey(comboId, selectedChoices) {
        if (!Array.isArray(selectedChoices) || !selectedChoices.length) return '';
        return comboId + '|' + selectedChoices
            .map(c => `${c.slot_index}:${c.item_id}:${c.variant_id || 0}x${c.qty}`)
            .sort()
            .join(',');
    }

    function openComboChoiceModal(comboId, upgradeMode = false) {
        const combo = findCartaCombo(comboId);
        if (!combo) return;
        const modal = document.getElementById('comboChoiceModal');
        const body = document.getElementById('comboChoiceBody');
        const titleEl = document.getElementById('comboChoiceTitle');
        const badgeEl = document.getElementById('comboChoicePctBadge');
        if (!modal || !body) return;

        const selections = {};
        const choiceComps = (combo.components || []).filter(c => c.is_choice && Array.isArray(c.options) && c.options.length > 0);
        choiceComps.forEach(c => {
            selections[c.slot_index] = {};
        });

        // En modo upgrade desde el carrito, pre-seleccionar opciones individuales ya presentes
        if (upgradeMode) {
            const cart = getCleanCart();
            const availPool = {};
            cart.forEach(it => {
                if (it.isCombo) return;
                if (Array.isArray(it.extraIds) && it.extraIds.length > 0) return;
                const vClean = it.variantId ? Number(String(it.variantId).replace(/^[vV]/, '')) : 0;
                const key = `${Number(it.id)}:${vClean}`;
                availPool[key] = (availPool[key] || 0) + Math.max(1, Number(it.quantity) || 1);
            });
            choiceComps.forEach(c => {
                let remaining = Math.max(1, Number(c.qty) || 1);
                (c.options || []).forEach(opt => {
                    if (remaining <= 0) return;
                    const key = `${Number(opt.item_id)}:${opt.variant_id ? Number(opt.variant_id) : 0}`;
                    const have = availPool[key] || 0;
                    if (have > 0) {
                        const take = Math.min(remaining, have);
                        selections[c.slot_index][key] = (selections[c.slot_index][key] || 0) + take;
                        availPool[key] = have - take;
                        remaining -= take;
                    }
                });
            });
        }

        comboChoiceState = { combo, selections, upgradeMode: Boolean(upgradeMode) };
        if (titleEl) titleEl.textContent = combo.name || 'Armá tu combo';
        if (badgeEl) {
            if (Number(combo.effective_discount_percent) > 0) {
                badgeEl.textContent = '-' + Number(combo.effective_discount_percent) + '% OFF en combo';
                badgeEl.style.display = 'inline-flex';
            } else {
                badgeEl.style.display = 'none';
            }
        }

        renderComboChoiceModalBody();

        const cartModal = document.getElementById('cartModal');
        if (cartModal && cartModal.classList.contains('active')) {
            cartModal.style.display = 'none';
            cartModal.classList.remove('active');
            comboChoiceState.returnToCart = true;
        }
        modal.style.display = 'flex';
        modal.classList.add('active');
        const ov = document.getElementById('overlay');
        if (ov) { ov.style.display = 'block'; ov.classList.add('active'); }
        document.body.classList.add('modal-open');
    }

    function closeComboChoiceModal() {
        const modal = document.getElementById('comboChoiceModal');
        if (modal) {
            modal.style.display = 'none';
            modal.classList.remove('active');
        }
        const shouldReturn = Boolean(comboChoiceState && comboChoiceState.returnToCart);
        comboChoiceState = null;
        if (shouldReturn) {
            const cartModal = document.getElementById('cartModal');
            if (cartModal) {
                cartModal.style.display = 'flex';
                cartModal.classList.add('active');
                return;
            }
        }
        const ov = document.getElementById('overlay');
        const cartOpen = document.getElementById('cartModal')?.classList.contains('active');
        const pickupOpen = document.getElementById('pickupTimeModal')?.classList.contains('active');
        const varOpen = document.getElementById('variantModal')?.classList.contains('active');
        if (!cartOpen && !pickupOpen && !varOpen) {
            if (ov) { ov.style.display = 'none'; ov.classList.remove('active'); }
            document.body.classList.remove('modal-open');
        }
    }

    function renderComboChoiceModalBody() {
        if (!comboChoiceState) return;
        const { combo, selections } = comboChoiceState;
        const body = document.getElementById('comboChoiceBody');
        const confirmBtn = document.getElementById('comboChoiceConfirmBtn');
        const oldPriceEl = document.getElementById('comboChoiceOldPrice');
        const finalPriceEl = document.getElementById('comboChoiceFinalPrice');
        const saveEl = document.getElementById('comboChoiceSavings');
        if (!body) return;

        body.innerHTML = '';

        const fixedComps = (combo.components || []).filter(c => !c.is_choice);
        if (fixedComps.length) {
            const incBox = document.createElement('div');
            incBox.className = 'combo-choice-included';
            incBox.innerHTML = '<div class="combo-choice-slot-title">Ya incluye:</div>' +
                fixedComps.map(fc => `<div>✓ <strong>${Number(fc.qty)}×</strong> ${escHtml(fc.name)}</div>`).join('');
            body.appendChild(incBox);
        }

        let allDone = true;
        let origTotal = fixedComps.reduce((s, fc) => s + (Number(fc.unit_price) || 0) * Math.max(1, Number(fc.qty) || 1), 0);

        (combo.components || []).filter(c => c.is_choice).forEach(comp => {
            const slotIdx = comp.slot_index;
            const need = Math.max(1, Number(comp.qty) || 1);
            const pickedMap = selections[slotIdx] || {};
            const pickedSum = Object.values(pickedMap).reduce((a, b) => a + Number(b || 0), 0);
            const slotDone = pickedSum === need;
            if (!slotDone) allDone = false;

            const slotBox = document.createElement('div');
            slotBox.className = 'combo-choice-slot';
            slotBox.innerHTML = `
                <div class="combo-choice-slot-head">
                    <span class="combo-choice-slot-title">${escHtml(comp.label || comp.name)} (elegí ${need})</span>
                    <span class="combo-choice-counter${slotDone ? ' is-done' : ''}">${slotDone ? '✓ ' : ''}${pickedSum}/${need}</span>
                </div>
                <div class="combo-choice-options"></div>
            `;
            const optsWrap = slotBox.querySelector('.combo-choice-options');

            (comp.options || []).forEach(opt => {
                const key = `${Number(opt.item_id)}:${opt.variant_id ? Number(opt.variant_id) : 0}`;
                const qtyHere = Number(pickedMap[key] || 0);
                origTotal += (Number(opt.price) || 0) * qtyHere;

                const row = document.createElement('div');
                row.className = 'combo-choice-option' + (qtyHere > 0 ? ' is-selected' : '');

                if (need === 1) {
                    row.innerHTML = `
                        <button type="button" class="combo-choice-radio-btn">
                            <span class="combo-choice-opt-name">${qtyHere > 0 ? '● ' : '○ '}${escHtml(opt.name)}</span>
                            <span class="combo-choice-opt-price">$${fmtArs(opt.price)}</span>
                        </button>
                    `;
                    row.querySelector('button').addEventListener('click', () => {
                        selections[slotIdx] = {};
                        selections[slotIdx][key] = 1;
                        renderComboChoiceModalBody();
                    });
                } else {
                    row.innerHTML = `
                        <div class="combo-choice-opt-info">
                            <span class="combo-choice-opt-name">${escHtml(opt.name)}</span>
                            <span class="combo-choice-opt-price">$${fmtArs(opt.price)} c/u</span>
                        </div>
                        <div class="cart-qty-ctrl">
                            <button type="button" class="cart-qty-btn" ${qtyHere <= 0 ? 'disabled' : ''} aria-label="Quitar ${escHtml(opt.name)}">−</button>
                            <span class="cart-qty-num">${qtyHere}</span>
                            <button type="button" class="cart-qty-btn" ${pickedSum >= need ? 'disabled' : ''} aria-label="Sumar ${escHtml(opt.name)}">+</button>
                        </div>
                    `;
                    const btns = row.querySelectorAll('.cart-qty-btn');
                    btns[0].addEventListener('click', () => {
                        const next = Math.max(0, qtyHere - 1);
                        if (next === 0) delete selections[slotIdx][key];
                        else selections[slotIdx][key] = next;
                        renderComboChoiceModalBody();
                    });
                    btns[1].addEventListener('click', () => {
                        if (pickedSum >= need) return;
                        selections[slotIdx][key] = qtyHere + 1;
                        renderComboChoiceModalBody();
                    });
                }
                optsWrap.appendChild(row);
            });

            body.appendChild(slotBox);
        });

        // Estimación de precio mientras se completan elecciones
        const calcBase = allDone ? origTotal : Number(combo.original_price) || origTotal;
        const pricing = calcCartaComboPrice(calcBase, combo.discount_percent);

        if (oldPriceEl) {
            if (pricing.savings > 0) {
                oldPriceEl.textContent = (allDone ? '' : 'Desde ') + '$' + fmtArs(pricing.original);
                oldPriceEl.style.display = 'inline';
            } else {
                oldPriceEl.style.display = 'none';
            }
        }
        if (finalPriceEl) {
            finalPriceEl.textContent = (allDone ? '' : 'Desde ') + '$' + fmtArs(pricing.final);
        }
        if (saveEl) {
            if (pricing.savings > 0) {
                saveEl.textContent = 'Ahorrás ' + (allDone ? '' : 'desde ') + '$' + fmtArs(pricing.savings);
                saveEl.style.display = 'inline-flex';
            } else {
                saveEl.style.display = 'none';
            }
        }
        if (confirmBtn) {
            confirmBtn.disabled = !allDone;
            confirmBtn.textContent = allDone
                ? `Agregar combo · $${fmtArs(pricing.final)}`
                : 'Completá tu elección';
        }
    }

    function confirmComboChoiceSelection() {
        if (!comboChoiceState) return;
        const { combo, selections, upgradeMode } = comboChoiceState;
        const selectedChoices = [];
        const summaryParts = [];
        let origTotal = 0;

        for (const comp of (combo.components || [])) {
            if (!comp.is_choice) {
                const fq = Math.max(1, Number(comp.qty) || 1);
                origTotal += (Number(comp.unit_price) || 0) * fq;
                summaryParts.push(`${fq}× ${comp.name}`);
                continue;
            }
            const pickedMap = selections[comp.slot_index] || {};
            let sumHere = 0;
            for (const [k, qRaw] of Object.entries(pickedMap)) {
                const q = Number(qRaw) || 0;
                if (q <= 0) continue;
                const [iidStr, vidStr] = k.split(':');
                const iid = Number(iidStr);
                const vid = Number(vidStr) > 0 ? Number(vidStr) : null;
                const opt = (comp.options || []).find(o => Number(o.item_id) === iid && (o.variant_id ? Number(o.variant_id) : null) === vid);
                if (!opt) continue;
                sumHere += q;
                origTotal += (Number(opt.price) || 0) * q;
                summaryParts.push(`${q}× ${opt.name}`);
                selectedChoices.push({
                    slot_index: Number(comp.slot_index),
                    item_id: iid,
                    variant_id: vid,
                    qty: q
                });
            }
            if (sumHere !== Math.max(1, Number(comp.qty) || 1)) {
                return;
            }
        }

        const displayName = `${combo.name} (${summaryParts.join(' + ')})`;
        if (upgradeMode) {
            removeMatchingSinglesForCombo(combo, selectedChoices);
        }
        addComboToCart(combo.id, selectedChoices, displayName, origTotal);
        if (upgradeMode) {
            rrbbTrackCartaEvent('combo_cart_upgrade', combo.name, Number(combo.savings) || 0);
        }
        closeComboChoiceModal();
    }

    function addComboToCart(comboId, selectedChoices = null, customDisplayName = null, customOrigPrice = null) {
        const combo = findCartaCombo(comboId);
        if (!combo) return;
        if (combo.has_choices && !Array.isArray(selectedChoices)) {
            openComboChoiceModal(comboId, false);
            return;
        }
        const origBase = (customOrigPrice !== null && Number(customOrigPrice) > 0)
            ? Number(customOrigPrice)
            : (Number(combo.original_price) || 0);
        const pricing = Array.isArray(selectedChoices)
            ? calcCartaComboPrice(origBase, combo.discount_percent)
            : {
                original: Number(combo.original_price) || 0,
                final: Number(combo.combo_price) || 0,
                effPct: Number(combo.effective_discount_percent) || 0
            };
        const itemKey = 'combo_' + combo.id;
        const choiceKey = buildComboChoiceKey(combo.id, selectedChoices);
        addToCart(
            customDisplayName || combo.cart_display_name || combo.name,
            pricing.final,
            itemKey,
            false,
            null,
            [],
            {
                isCombo: true,
                comboId: Number(combo.id),
                originalPrice: pricing.original,
                discountPercent: pricing.effPct,
                comboChoices: Array.isArray(selectedChoices) ? selectedChoices : null,
                choiceKey: choiceKey
            }
        );
        const card = document.querySelector(`.combo-card[data-combo-id="${combo.id}"]`);
        if (card) {
            const toast = card.querySelector('.added-toast');
            if (toast) {
                toast.classList.add('show');
                setTimeout(() => toast.classList.remove('show'), 1200);
            }
        }
        rrbbTrackCartaEvent('combo_add', combo.name, pricing.final);
    }

    function decrementComboCard(comboId) {
        const itemKey = 'combo_' + Number(comboId);
        const cart = getCleanCart();
        for (let i = cart.length - 1; i >= 0; i--) {
            if (String(cart[i].id) === itemKey || Number(cart[i].comboId || 0) === Number(comboId)) {
                changeCartItemQty(i, -1);
                break;
            }
        }
    }

    function addToCart(name, price, itemId, isVegan = false, variantId = null, extraIds = [], comboMeta = null) {
        const cart = getCleanCart();
        const unitPrice = Number(price) || 0;
        const normExtraIds = Array.isArray(extraIds)
            ? extraIds.map(Number).filter(n => n > 0).sort((a, b) => a - b)
            : [];
        const extraKey = normExtraIds.join(',');
        const isCombo = Boolean(comboMeta && comboMeta.isCombo);
        const comboId = isCombo ? Number(comboMeta.comboId || 0) : null;
        const choiceKey = isCombo ? String(comboMeta.choiceKey || '') : '';

        const existingItem = cart.find(cartItem => {
            if (isCombo) {
                return Boolean(cartItem.isCombo)
                    && Number(cartItem.comboId || 0) === comboId
                    && String(cartItem.choiceKey || '') === choiceKey;
            }
            const cEx = Array.isArray(cartItem.extraIds) ? cartItem.extraIds.slice().sort((a, b) => a - b).join(',') : '';
            return !cartItem.isCombo &&
                String(cartItem.id) === String(itemId) &&
                cartItem.name === name &&
                Boolean(cartItem.isVegan) === Boolean(isVegan) &&
                (cartItem.variantId ?? null) === (variantId ?? null) &&
                cEx === extraKey;
        });

        if (existingItem) {
            existingItem.quantity = (Number(existingItem.quantity) || 1) + 1;
        } else {
            const entry = {
                id: String(itemId),
                variantId: variantId,
                extraIds: normExtraIds,
                name: name,
                price: unitPrice,
                quantity: 1,
                isVegan: Boolean(isVegan)
            };
            if (isCombo) {
                entry.isCombo = true;
                entry.comboId = comboId;
                entry.originalPrice = Number(comboMeta.originalPrice) || unitPrice;
                entry.discountPercent = Number(comboMeta.discountPercent) || 0;
                if (Array.isArray(comboMeta.comboChoices) && comboMeta.comboChoices.length) {
                    entry.comboChoices = comboMeta.comboChoices;
                    entry.choiceKey = choiceKey;
                }
            }
            cart.push(entry);
        }

        localStorage.setItem('cart', JSON.stringify(cart));
        updateCartUI();
        showCartButton();

        if (typeof window.rrbbTrack === 'function') {
            window.rrbbTrack('add_to_cart', {
                id: variantId ? `${itemId}_${variantId}` : String(itemId),
                name: name,
                price: unitPrice,
                quantity: 1
            });
        }
    }

    function changeCartItemQty(index, delta) {
        const cart = getCleanCart();
        if (index < 0 || index >= cart.length) return;
        const item = cart[index];
        const nextQty = (Number(item.quantity) || 1) + delta;
        if (nextQty <= 0) {
            const removed = cart.splice(index, 1)[0];
            rrbbTrackCartaEvent('remove_from_cart', removed ? removed.name : '', removed ? Number(removed.price) : 0);
        } else {
            item.quantity = nextQty;
            if (delta < 0) {
                rrbbTrackCartaEvent('remove_from_cart', item.name, Number(item.price) || 0);
            }
        }
        localStorage.setItem('cart', JSON.stringify(cart));
        updateCartUI();
        if (cart.length === 0) {
            closeCart();
        }
    }

    function removeCartItem(index) {
        const cart = getCleanCart();
        if (index >= 0 && index < cart.length) {
            const removed = cart.splice(index, 1)[0];
            rrbbTrackCartaEvent('remove_from_cart', removed ? removed.name : '', removed ? Number(removed.price) : 0);
            localStorage.setItem('cart', JSON.stringify(cart));
            updateCartUI();
            if (cart.length === 0) {
                closeCart();
            }
        }
    }

    function syncCardBadgesFromCart(cart) {
        const qtyById = {};
        cart.forEach(it => {
            const k = String(it.id || '');
            qtyById[k] = (qtyById[k] || 0) + (Number(it.quantity) || 1);
        });

        document.querySelectorAll('.pizza-item[data-item-id]').forEach(card => {
            const id = String(card.dataset.itemId || '');
            const q = qtyById[id] || 0;
            card.classList.toggle('in-cart', q > 0);
            const pill = card.querySelector('.card-qty-pill');
            if (pill) pill.textContent = q > 0 ? ('×' + q) : '';

            const stepper = card.querySelector('.card-stepper');
            const addBtn  = card.querySelector('.card-add-btn');
            if (stepper && addBtn) {
                const hasActiveExtras = card.querySelectorAll('.extra-pill.active').length > 0;
                const showStepper = (q > 0 && !hasActiveExtras);
                stepper.classList.toggle('is-visible', showStepper);
                addBtn.style.display = showStepper ? 'none' : 'inline-flex';
                const numEl = stepper.querySelector('.card-step-qty');
                if (numEl) numEl.textContent = String(q);
            }
        });
    }

    // ── Upsell inteligente de bebidas y postres ──
    function renderCartUpsell(cart) {
        const box   = document.getElementById('cartUpsell');
        const strip = document.getElementById('cartUpsellStrip');
        const catalog = Array.isArray(window.__cartaUpsellCatalog) ? window.__cartaUpsellCatalog : [];
        if (!box || !strip) return;

        const inCartIds = new Set(cart.map(it => String(it.id)));
        const suggestions = catalog.filter(u => !inCartIds.has(String(u.id))).slice(0, 6);

        if (!suggestions.length || !cart.length) {
            box.style.display = 'none';
            return;
        }

        box.style.display = 'block';
        strip.innerHTML = '';
        suggestions.forEach(u => {
            const card = document.createElement('div');
            card.className = 'upsell-card';
            card.innerHTML = `
                <img src="${escHtml(u.image)}" alt="${escHtml(u.name)}" width="48" height="48" loading="lazy">
                <div class="upsell-info">
                    <div class="upsell-name">${escHtml(u.name)}</div>
                    <div class="upsell-bottom">
                        <span class="upsell-price">$${fmtArs(u.price)}</span>
                        <button type="button" class="upsell-add-btn">+ Sumar</button>
                    </div>
                </div>
            `;
            card.querySelector('.upsell-add-btn').addEventListener('click', function() {
                addToCart(u.name, u.price, String(u.id), false, u.variantId || null, []);
                rrbbTrackCartaEvent('upsell_add', u.name, Number(u.price) || 0);
            });
            strip.appendChild(card);
        });
    }

    function removeMatchingSinglesForCombo(combo, selectedChoices) {
        const cart = getCleanCart();
        const needs = [];
        (combo.components || []).forEach(comp => {
            if (!comp.is_choice) {
                needs.push({ item_id: Number(comp.item_id), variant_id: comp.variant_id ? Number(comp.variant_id) : null, qty: Math.max(1, Number(comp.qty) || 1) });
            }
        });
        if (Array.isArray(selectedChoices)) {
            selectedChoices.forEach(sc => {
                needs.push({ item_id: Number(sc.item_id), variant_id: sc.variant_id ? Number(sc.variant_id) : null, qty: Math.max(1, Number(sc.qty) || 1) });
            });
        }
        needs.forEach(nd => {
            let need = nd.qty;
            for (let i = cart.length - 1; i >= 0 && need > 0; i--) {
                const it = cart[i];
                if (it.isCombo) continue;
                const hasExtras = Array.isArray(it.extraIds) && it.extraIds.length > 0;
                if (hasExtras) continue;
                if (String(it.id) !== String(nd.item_id)) continue;
                if (nd.variant_id !== null) {
                    const itVid = it.variantId ? Number(String(it.variantId).replace(/^[vV]/, '')) : null;
                    if (itVid !== nd.variant_id) continue;
                }
                const have = Math.max(1, Number(it.quantity) || 1);
                if (have <= need) {
                    need -= have;
                    cart.splice(i, 1);
                } else {
                    it.quantity = have - need;
                    need = 0;
                }
            }
        });
        localStorage.setItem('cart', JSON.stringify(cart));
    }

    function upgradeCartToCombo(comboId) {
        const combo = findCartaCombo(comboId);
        if (!combo || !Array.isArray(combo.components)) return;
        if (combo.has_choices) {
            openComboChoiceModal(comboId, true);
            return;
        }
        removeMatchingSinglesForCombo(combo, null);
        addComboToCart(combo.id);
        rrbbTrackCartaEvent('combo_cart_upgrade', combo.name, Number(combo.savings) || 0);
    }

    function renderCartComboSuggestions(cart) {
        const box = document.getElementById('cartComboUpsell');
        const listEl = document.getElementById('cartComboUpsellList');
        const titleEl = document.getElementById('cartComboUpsellTitle');
        const catalog = Array.isArray(window.__cartaCombosCatalog) ? window.__cartaCombosCatalog : [];
        const enabled = Boolean(window.__cartaCombosShowCartUpsell);
        if (!box || !listEl) return;

        if (!enabled || !cart.length || !catalog.length) {
            box.style.display = 'none';
            listEl.innerHTML = '';
            return;
        }

        const inCartComboIds = new Set(
            cart.filter(it => it.isCombo || String(it.id).startsWith('combo_'))
                .map(it => Number(it.comboId || String(it.id).replace('combo_', '') || 0))
        );

        const availableSingleQty = {};
        cart.forEach(it => {
            if (it.isCombo) return;
            if (Array.isArray(it.extraIds) && it.extraIds.length > 0) return;
            const k = String(it.id);
            availableSingleQty[k] = (availableSingleQty[k] || 0) + (Number(it.quantity) || 1);
        });

        const eligible = catalog.filter(c => c.show_in_cart_upsell !== false && !inCartComboIds.has(Number(c.id)));
        if (!eligible.length) {
            box.style.display = 'none';
            listEl.innerHTML = '';
            return;
        }

        const scored = eligible.map(c => {
            let matchedUnits = 0;
            let totalUnits = 0;
            (Array.isArray(c.components) ? c.components : []).forEach(comp => {
                const need = Math.max(1, Number(comp.qty) || 1);
                totalUnits += need;
                if (comp.is_choice && Array.isArray(comp.options) && comp.options.length) {
                    const optIds = new Set(comp.options.map(o => String(o.item_id)));
                    let havePool = 0;
                    optIds.forEach(oid => { havePool += (availableSingleQty[oid] || 0); });
                    matchedUnits += Math.min(need, havePool);
                } else {
                    const have = availableSingleQty[String(comp.item_id)] || 0;
                    matchedUnits += Math.min(need, have);
                }
            });
            return { combo: c, matchedUnits, totalUnits };
        });

        const partial = scored
            .filter(s => s.matchedUnits > 0)
            .sort((a, b) => (b.matchedUnits - a.matchedUnits) || ((Number(b.combo.savings) || 0) - (Number(a.combo.savings) || 0)));

        const isUpgradeMode = partial.length > 0;
        const picks = (isUpgradeMode ? partial : scored).slice(0, 2);

        if (titleEl) {
            titleEl.textContent = isUpgradeMode
                ? '⚡ ¡Ya tenés parte de un combo! Cambiá y ahorrá'
                : '🎁 Ahorrá sumando un combo';
        }

        listEl.innerHTML = '';
        picks.forEach(p => {
            const c = p.combo;
            const saveNum = Number(c.savings) || 0;
            const pctNum = Number(c.effective_discount_percent) || 0;
            const card = document.createElement('div');
            card.className = 'combo-upsell-card' + (isUpgradeMode ? ' is-upgrade' : '');
            const btnLabel = isUpgradeMode
                ? (saveNum > 0 ? `Cambiar y ahorrar $${fmtArs(saveNum)}` : 'Convertir en combo')
                : (pctNum > 0 ? `+ Sumar (-${pctNum}%)` : '+ Sumar combo');
            card.innerHTML = `
                <div class="combo-upsell-info">
                    <div class="combo-upsell-name">${escHtml(c.name)}${pctNum > 0 ? ` <span class="combo-mini-pct">-${pctNum}%</span>` : ''}</div>
                    <div class="combo-upsell-items">${escHtml(c.items_summary || '')}</div>
                    <div class="combo-upsell-prices">
                        ${saveNum > 0 ? `<del>$${fmtArs(c.original_price)}</del>` : ''}
                        <strong>$${fmtArs(c.combo_price)}</strong>
                    </div>
                </div>
                <button type="button" class="combo-upgrade-btn">${escHtml(btnLabel)}</button>
            `;
            card.querySelector('.combo-upgrade-btn').addEventListener('click', () => {
                if (isUpgradeMode) {
                    upgradeCartToCombo(c.id);
                } else {
                    addComboToCart(c.id);
                    rrbbTrackCartaEvent('combo_cart_upsell_add', c.name, Number(c.combo_price) || 0);
                }
            });
            listEl.appendChild(card);
        });

        box.style.display = 'block';
    }

    function copyTransferAlias() {
        const alias = TRANSFER_ALIAS || 'RRBBPIZZA';
        const btn = document.getElementById('copyAliasBtn');
        const onCopied = () => {
            if (btn) {
                btn.textContent = '✓ Alias copiado';
                setTimeout(() => { btn.textContent = '📋 Copiar alias'; }, 1800);
            }
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(alias).then(onCopied).catch(() => fallbackCopy(alias, onCopied));
        } else {
            fallbackCopy(alias, onCopied);
        }
    }

    function fallbackCopy(text, cb) {
        try {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
            if (cb) cb();
        } catch (e) {}
    }

    function updateCartUI() {
        const cart = getCleanCart();
        const cartCount       = document.getElementById('cartCount');
        const cartBarTotal    = document.getElementById('cartBarTotal');
        const cartTotal       = document.getElementById('cartTotal');
        const cartItems       = document.getElementById('cartItems');
        const cartContainer   = document.getElementById('cartContainer');
        const countLabel      = document.getElementById('cartItemCountLabel');
        const continueBtn     = document.getElementById('cartContinueBtn');
        const paymentMethodEl = document.getElementById('paymentMethod');
        const creditWarning   = document.getElementById('creditWarning');
        const transferWarning = document.getElementById('transferWarning');
        if (!cartCount || !cartTotal || !cartItems || !cartContainer) return;

        syncCardBadgesFromCart(cart);
        renderCartComboSuggestions(cart);
        renderCartUpsell(cart);

        const paymentMethod = paymentMethodEl ? paymentMethodEl.value : '';
        let total = 0;
        let itemCount = 0;
        let totalComboSavings = 0;

        cartItems.innerHTML = '';
        cart.forEach((item, index) => {
            const qty       = Math.max(1, Number(item.quantity) || 1);
            const unitPrice = Number(item.price) || 0;
            const itemTotal = unitPrice * qty;
            itemCount += qty;
            total += itemTotal;

            const isCombo = Boolean(item.isCombo);
            const origUnit = isCombo ? (Number(item.originalPrice) || unitPrice) : unitPrice;
            const origTotal = origUnit * qty;
            if (isCombo && origUnit > unitPrice) {
                totalComboSavings += (origUnit - unitPrice) * qty;
            }
            const pctBadge = (isCombo && Number(item.discountPercent) > 0)
                ? ` <span class="combo-mini-pct">-${Number(item.discountPercent)}%</span>`
                : '';

            const safeLabel = escHtml(item.name);
            const cartItem = document.createElement('div');
            cartItem.className = 'cart-item' + (isCombo ? ' is-combo-line' : '');
            cartItem.innerHTML = `
                <div class="cart-item-info">
                    <div class="cart-qty-ctrl">
                        <button type="button" class="cart-qty-btn" onclick="changeCartItemQty(${index}, -1)" aria-label="Quitar uno de ${safeLabel}">−</button>
                        <span class="cart-qty-num">${qty}</span>
                        <button type="button" class="cart-qty-btn" onclick="changeCartItemQty(${index}, 1)" aria-label="Sumar uno de ${safeLabel}">+</button>
                    </div>
                    <span class="cart-item-name">${isCombo ? '🎁 ' : ''}${safeLabel}${pctBadge}</span>
                </div>
                <span class="cart-item-price">${(isCombo && origTotal > itemTotal) ? `<del class="combo-cart-old">$${fmtArs(origTotal)}</del> ` : ''}$${fmtArs(itemTotal)}</span>
            `;
            cartItems.appendChild(cartItem);
        });

        if (totalComboSavings > 0) {
            const saveRow = document.createElement('div');
            saveRow.className = 'cart-item cart-combo-savings-row';
            saveRow.innerHTML = `<span class="cart-item-name">✓ Tu ahorro en combos</span><span class="cart-item-price">−$${fmtArs(totalComboSavings)}</span>`;
            cartItems.appendChild(saveRow);
        }

        const mpWarning = document.getElementById('mpWarning');
        if (creditWarning) creditWarning.classList.remove('active');
        if (mpWarning) mpWarning.classList.remove('active');
        if (transferWarning) transferWarning.classList.remove('active');

        if (
            deliveryType === 'envio'
            && CARTA_DYNAMIC_SHIPPING
            && cartaShippingQuote
            && cartaShippingQuote.ok
            && cartaShippingQuote.mode === 'distance'
        ) {
            const shipCost = Math.max(0, Number(cartaShippingQuote.cost) || 0);
            const kmTxt = Number(cartaShippingQuote.distance_km || 0).toFixed(1).replace('.', ',');
            const shipRow = document.createElement('div');
            shipRow.className = 'cart-item';
            shipRow.innerHTML = `<span class="cart-item-name">🛵 Envío a domicilio (${kmTxt} km)</span><span class="cart-item-price">${shipCost > 0 ? '$' + fmtArs(shipCost) : 'Gratis'}</span>`;
            cartItems.appendChild(shipRow);
            total += shipCost;
        }

        const pm = normalizePay(paymentMethod);
        if (pm === 'transferencia' && transferWarning) {
            transferWarning.classList.add('active');
        } else if (pm === 'credito') {
            if (creditWarning) creditWarning.classList.add('active');
            const surcharge = Number((total * 0.10).toFixed(2));
            const surchargeRow = document.createElement('div');
            surchargeRow.className = 'cart-item cart-surcharge';
            surchargeRow.innerHTML = `<span class="cart-item-name">Recargo Tarjeta Crédito (10%)</span><span class="cart-item-price">$${fmtArs(surcharge)}</span>`;
            cartItems.appendChild(surchargeRow);
            total += surcharge;
        } else if (pm === 'mercado pago' && isOpen) {
            if (mpWarning) mpWarning.classList.add('active');
            const surcharge = Number((total * 0.10).toFixed(2));
            const surchargeRow = document.createElement('div');
            surchargeRow.className = 'cart-item cart-surcharge';
            surchargeRow.innerHTML = `<span class="cart-item-name">Recargo Mercado Pago (10%)</span><span class="cart-item-price">$${fmtArs(surcharge)}</span>`;
            cartItems.appendChild(surchargeRow);
            total += surcharge;
        }

        lastComputedTotal = Number(total.toFixed(2));
        const formattedTotal = fmtArs(lastComputedTotal);

        cartCount.textContent = itemCount;
        if (cartBarTotal) cartBarTotal.textContent = formattedTotal;
        cartTotal.textContent = formattedTotal;
        if (countLabel) {
            countLabel.textContent = itemCount === 1 ? '1 producto' : `${itemCount} productos`;
        }
        if (continueBtn) {
            continueBtn.textContent = pm === 'mercado pago' && isOpen
                ? `Elegir horario y pagar · $${formattedTotal} →`
                : `Elegir horario · $${formattedTotal} →`;
        }

        const hasItems = itemCount > 0;
        cartContainer.style.display = hasItems ? 'block' : 'none';
        document.body.classList.toggle('has-cart-bar', hasItems);
    }

    function showCartButton() {
        const cartContainer = document.getElementById('cartContainer');
        if (!cartContainer) return;
        cartContainer.style.display = 'block';
        cartContainer.classList.add('active');
    }

    function toggleCart(ev) {
        if (ev && ev.preventDefault) ev.preventDefault();
        if (ev && ev.stopPropagation) ev.stopPropagation();
        const modal   = document.getElementById('cartModal');
        const overlay = document.getElementById('overlay');
        if (!modal || !overlay) return;

        const isVisible = modal.classList.contains('active');
        if (isVisible) {
            closeCart();
            return;
        }
        clearCartError();
        modal.style.display   = 'flex';
        overlay.style.display = 'block';
        modal.classList.add('active');
        overlay.classList.add('active');
        document.body.classList.add('modal-open');
        updateCartUI();

        if (typeof window.rrbbTrack === 'function') {
            const cart = getCleanCart();
            if (cart.length > 0) {
                const total = cart.reduce((s, i) => s + (Number(i.price) || 0) * (Number(i.quantity) || 1), 0);
                const count = cart.reduce((s, i) => s + (Number(i.quantity) || 1), 0);
                window.rrbbTrack('begin_checkout', {
                    total: total,
                    itemCount: count,
                    items: cart.map(i => ({ item_id: String(i.id), item_name: i.name, price: Number(i.price) || 0, quantity: Number(i.quantity) || 1 }))
                });
            }
        }
    }

    function closeCart(ev) {
        if (ev && ev.preventDefault) ev.preventDefault();
        if (ev && ev.stopPropagation) ev.stopPropagation();
        const modal   = document.getElementById('cartModal');
        const overlay = document.getElementById('overlay');
        if (modal)   { modal.style.display = 'none'; modal.classList.remove('active'); }
        if (overlay) { overlay.style.display = 'none'; overlay.classList.remove('active'); }
        document.body.classList.remove('modal-open');
    }

    function clearCart(silent = false) {
        if (!silent) {
            const prev = getCleanCart();
            if (prev.length > 0) {
                rrbbTrackCartaEvent('clear_cart', prev.length + ' items', lastComputedTotal);
            }
        }
        localStorage.removeItem('cart');
        cartaShippingQuote = null;
        const box = document.getElementById('cartaShippingQuoteBox');
        if (box) { box.className = 'carta-ship-box'; box.innerHTML = ''; }
        updateCartUI();
        closeCart();
    }

    function setDelivery(type, isSilent = false) {
        const nextType = (type === 'envio') ? 'envio' : 'retiro';
        const changed = (nextType !== deliveryType);
        deliveryType = nextType;
        const btnRetiro = document.getElementById('btnRetiro');
        const btnEnvio  = document.getElementById('btnEnvio');
        const addrGroup = document.getElementById('addressGroup');
        if (btnRetiro) btnRetiro.classList.toggle('active', deliveryType === 'retiro');
        if (btnEnvio)  btnEnvio.classList.toggle('active', deliveryType === 'envio');
        if (addrGroup) addrGroup.style.display = deliveryType === 'envio' ? 'block' : 'none';
        try { localStorage.setItem('rrbb_delivery_type', deliveryType); } catch (e) {}
        if (!isSilent && changed) {
            rrbbTrackCartaEvent('delivery_mode', deliveryType);
        }
        clearCartError();
        updateCartUI();
    }

    async function quoteCartaShipping() {
        if (!CARTA_DYNAMIC_SHIPPING) return null;
        const addrEl = document.getElementById('deliveryAddress');
        const box    = document.getElementById('cartaShippingQuoteBox');
        const btn    = document.getElementById('cartaCalcShipBtn');
        const address = addrEl ? addrEl.value.trim() : '';

        if (address.length < 4) {
            cartaShippingQuote = null;
            if (box) {
                box.className = 'carta-ship-box err';
                box.textContent = 'Ingresá calle y altura para calcular el costo de envío.';
            }
            rrbbTrackCartaEvent('shipping_quote_fail', 'short_address');
            updateCartUI();
            return null;
        }

        if (btn) { btn.disabled = true; btn.classList.remove('needs-calc'); btn.textContent = '...'; }
        if (box) {
            box.className = 'carta-ship-box loading';
            box.textContent = 'Calculando distancia y tarifa del cadete...';
        }

        try {
            const res = await fetch('shipping_quote.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ address: address, channel: 'carta' })
            });
            const data = await res.json();

            if (!res.ok || !data || !data.ok) {
                cartaShippingQuote = null;
                const errMsg = (data && data.error) ? data.error : 'No pudimos calcular el envío para esa dirección.';
                if (box) {
                    box.className = 'carta-ship-box err';
                    box.textContent = errMsg;
                }
                rrbbTrackCartaEvent('shipping_quote_fail', (data && data.code ? data.code + ': ' : '') + address.slice(0, 80));
                updateCartUI();
                return null;
            }

            cartaShippingQuote = Object.assign({}, data, { address: address });

            if (box) {
                if (data.mode === 'distance') {
                    const kmTxt = Number(data.distance_km || 0).toFixed(1).replace('.', ',');
                    const costTxt = Number(data.cost) > 0 ? `$${fmtArs(data.cost)}` : 'Sin cargo';
                    const tierTxt = data.tier_label ? ` (${escHtml(data.tier_label)})` : '';
                    const durTxt  = data.duration_min ? ` · ~${data.duration_min} min` : '';
                    box.className = 'carta-ship-box ok';
                    box.innerHTML = `<strong>🛵 Envío: ${costTxt}</strong> — ${kmTxt} km${durTxt}${tierTxt}<br><span style="font-size:0.78rem;opacity:0.9;">📍 ${escHtml(data.formatted_address || address)}</span>`;
                    rrbbTrackCartaEvent('shipping_quote_ok', kmTxt + ' km', Number(data.cost) || 0);
                } else {
                    box.className = 'carta-ship-box ok';
                    box.textContent = data.message || 'Envío a coordinar por WhatsApp.';
                    rrbbTrackCartaEvent('shipping_quote_ok', 'manual', 0);
                }
            }

            const notice = document.getElementById('shippingCostNotice');
            if (notice && data.mode === 'distance') {
                notice.style.display = 'none';
            }

            updateCartUI();
            return cartaShippingQuote;
        } catch (err) {
            cartaShippingQuote = null;
            if (box) {
                box.className = 'carta-ship-box err';
                box.textContent = 'Error de conexión al calcular el envío. Intentá nuevamente.';
            }
            rrbbTrackCartaEvent('shipping_quote_fail', 'network_error');
            updateCartUI();
            return null;
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = '📍 Calcular'; }
        }
    }

    // ── Selector de Horario ("Ahora" + turnos de 15') ──
    function ceilToSlot(date, minutes) {
        const d = new Date(date);
        d.setSeconds(0, 0);
        const rem = d.getMinutes() % minutes;
        if (rem !== 0) d.setMinutes(d.getMinutes() + (minutes - rem));
        return d;
    }

    function fmtHM(date, includeDay = false) {
        const hh = String(date.getHours()).padStart(2, '0');
        const mm = String(date.getMinutes()).padStart(2, '0');
        if (!includeDay) return `${hh}:${mm}`;
        const dias = ['domingo','lunes','martes','miércoles','jueves','viernes','sábado'];
        const isToday = date.toDateString() === new Date().toDateString();
        const dayLabel = isToday ? 'hoy' : dias[date.getDay()];
        return `${dayLabel} ${hh}:${mm}`;
    }

    function createPickupSlotBtn(label, value, isAsap = false, preselect = false) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'pickup-slot' + (isAsap ? ' pickup-slot-asap' : '');
        btn.textContent = label;
        btn.dataset.time = value;
        btn.onclick = () => selectPickupSlot(btn);
        if (preselect) {
            btn.classList.add('selected');
            selectedPickupTime = value;
        }
        return btn;
    }

    function refreshPickupConfirmButton() {
        const confirmBtn = document.getElementById('pickupConfirmBtn');
        if (!confirmBtn) return;
        const pm = normalizePay(document.getElementById('paymentMethod')?.value || '');
        const isMp = (pm === 'mercado pago' && isOpen);
        confirmBtn.classList.toggle('is-mp', isMp);
        const totalTxt = fmtArs(lastComputedTotal);
        confirmBtn.textContent = isMp
            ? `💳 Pagar con Mercado Pago · $${totalTxt}`
            : `📲 Enviar por WhatsApp · $${totalTxt}`;
        confirmBtn.disabled = !selectedPickupTime;
    }

    function buildTimeSlots() {
        const slotsWrap  = document.getElementById('pickupTimeSlots');
        const sub        = document.getElementById('pickupTimeSub');
        const fallbackEl = document.getElementById('pickupMpFallback');
        if (fallbackEl) fallbackEl.classList.remove('show');
        if (!slotsWrap || !sub) return;

        slotsWrap.innerHTML = '';
        selectedPickupTime = null;

        if (isOpen) {
            const asapBtn = createPickupSlotBtn('⚡ Ahora (lo antes posible)', 'Ahora', true, true);
            slotsWrap.appendChild(asapBtn);
        }

        if (!SHIFT_END) {
            if (!isOpen) {
                const coordBtn = createPickupSlotBtn('Apenas abran (coordinar horario)', 'Apenas abran', true, true);
                slotsWrap.appendChild(coordBtn);
                sub.textContent = 'Estamos cerrados ahora. Dejanos tu pedido y coordinamos el horario:';
            } else {
                sub.textContent = 'Pedilo para ahora o coordinamos por WhatsApp:';
            }
            refreshPickupConfirmButton();
            return;
        }

        const now        = new Date();
        const shiftStart = SHIFT_START ? new Date(SHIFT_START) : now;
        const shiftEnd   = new Date(SHIFT_END);

        let earliest = new Date(now.getTime() + PREP_BUFFER_MIN * 60000);
        if (earliest < shiftStart) earliest = new Date(shiftStart.getTime());
        earliest = ceilToSlot(earliest, SLOT_MIN);

        const slots = [];
        for (let t = new Date(earliest); t <= shiftEnd; t = new Date(t.getTime() + SLOT_MIN * 60000)) {
            slots.push(new Date(t));
        }

        if (slots.length === 0) {
            if (!isOpen) {
                const coordBtn = createPickupSlotBtn('Apenas abran (coordinar horario)', 'Apenas abran', true, true);
                slotsWrap.appendChild(coordBtn);
                sub.textContent = 'Estamos cerrados ahora. Dejanos tu pedido y coordinamos el horario:';
            } else {
                sub.textContent = 'Estamos en el último tramo del turno; pedilo para ahora mismo:';
            }
            refreshPickupConfirmButton();
            return;
        }

        const showDay = isPreorder && earliest.toDateString() !== now.toDateString();
        sub.textContent = isPreorder
            ? 'Estamos cerrados ahora. Elegí para qué horario del próximo turno querés tu pedido:'
            : 'Elegí «Ahora» o seleccioná un horario específico de este turno:';

        slots.forEach(slot => {
            const formatted = fmtHM(slot, showDay);
            slotsWrap.appendChild(createPickupSlotBtn(formatted, formatted, false, false));
        });
        refreshPickupConfirmButton();
    }

    function selectPickupSlot(btn) {
        document.querySelectorAll('#pickupTimeSlots .pickup-slot')
            .forEach(b => b.classList.remove('selected'));
        btn.classList.add('selected');
        selectedPickupTime = btn.dataset.time;
        rrbbTrackCartaEvent('slot_select', selectedPickupTime);
        refreshPickupConfirmButton();
    }

    function openPickupTimeModal() {
        buildTimeSlots();
        const cartModal = document.getElementById('cartModal');
        const modal     = document.getElementById('pickupTimeModal');
        const overlay   = document.getElementById('overlay');
        if (cartModal) { cartModal.style.display = 'none'; cartModal.classList.remove('active'); }
        if (modal)     { modal.style.display = 'flex'; modal.classList.add('active'); }
        if (overlay)   { overlay.style.display = 'block'; overlay.classList.add('active'); }
        document.body.classList.add('modal-open');
    }

    function closePickupTimeModal(returnToCart = true) {
        const modal = document.getElementById('pickupTimeModal');
        if (modal) { modal.style.display = 'none'; modal.classList.remove('active'); }
        if (returnToCart) {
            const cartModal = document.getElementById('cartModal');
            if (cartModal) { cartModal.style.display = 'flex'; cartModal.classList.add('active'); }
        } else {
            const overlay = document.getElementById('overlay');
            if (overlay) { overlay.style.display = 'none'; overlay.classList.remove('active'); }
            document.body.classList.remove('modal-open');
        }
    }

    function onOverlayClick() {
        const comboModal = document.getElementById('comboChoiceModal');
        if (comboModal && comboModal.classList.contains('active')) {
            closeComboChoiceModal();
            return;
        }
        const varModal = document.getElementById('variantModal');
        if (varModal && varModal.classList.contains('active')) {
            closeVariantModal();
            return;
        }
        const pickup = document.getElementById('pickupTimeModal');
        if (pickup && pickup.classList.contains('active')) {
            closePickupTimeModal(true);
            return;
        }
        closeCart();
    }

    function confirmPickupAndSend() {
        if (!selectedPickupTime) {
            alert('Elegí un horario para tu pedido');
            return;
        }
        const pm = normalizePay(document.getElementById('paymentMethod')?.value || '');
        if (pm === 'mercado pago' && isOpen) {
            submitOrderMercadoPago(selectedPickupTime);
            return;
        }
        closePickupTimeModal(false);
        submitOrder(selectedPickupTime);
    }

    async function sendOrder() {
        clearCartError();
        const cart          = getCleanCart();
        const nameEl        = document.getElementById('customerName');
        const phoneEl       = document.getElementById('customerPhone');
        const addrEl        = document.getElementById('deliveryAddress');
        const floorEl       = document.getElementById('deliveryFloor');
        const payEl         = document.getElementById('paymentMethod');

        const customerName  = nameEl ? nameEl.value.trim() : '';
        const customerPhone = phoneEl ? phoneEl.value.trim() : '';
        const paymentMethod = payEl ? payEl.value : '';
        const address       = addrEl ? addrEl.value.trim() : '';
        const floor         = floorEl ? floorEl.value.trim() : '';

        if (cart.length === 0) {
            rrbbTrackCartaEvent('checkout_error', 'empty_cart');
            showCartError('Tu carrito está vacío.');
            return;
        }
        if (deliveryType === 'envio' && !address) {
            rrbbTrackCartaEvent('checkout_error', 'missing_address');
            showCartError('Ingresá la calle y altura para el envío.', addrEl);
            return;
        }
        if (!customerName) {
            rrbbTrackCartaEvent('checkout_error', 'missing_name');
            showCartError('Ingresá tu nombre para el pedido.', nameEl);
            return;
        }
        if (!customerPhone) {
            rrbbTrackCartaEvent('checkout_error', 'missing_phone');
            showCartError('Ingresá tu teléfono o WhatsApp para confirmar el pedido.', phoneEl);
            return;
        }
        if (!paymentMethod) {
            rrbbTrackCartaEvent('checkout_error', 'missing_payment');
            showCartError('Elegí una forma de pago para continuar.');
            return;
        }
        if (normalizePay(paymentMethod) === 'mercado pago' && !isOpen) {
            rrbbTrackCartaEvent('checkout_error', 'mp_while_closed');
            showCartError('Mercado Pago solo está disponible mientras el local está abierto. Elegí Transferencia o Efectivo.');
            return;
        }

        if (deliveryType === 'envio' && CARTA_DYNAMIC_SHIPPING) {
            if (!cartaShippingQuote || !cartaShippingQuote.ok || cartaShippingQuote.address !== address) {
                const q = await quoteCartaShipping();
                if (!q || !q.ok) {
                    rrbbTrackCartaEvent('checkout_error', 'shipping_not_quoted');
                    showCartError('Calculá tu dirección de envío antes de continuar.', addrEl);
                    return;
                }
            }
        }

        try {
            localStorage.setItem('rrbb_customer_name', customerName);
            localStorage.setItem('rrbb_customer_phone', customerPhone);
            localStorage.setItem('rrbb_delivery_type', deliveryType);
            if (address) localStorage.setItem('rrbb_customer_address', address);
            localStorage.setItem('rrbb_customer_floor', floor);
        } catch (e) {}

        if (typeof window.rrbbTrack === 'function') {
            window.rrbbTrack('open_pickup_slot', {
                total: lastComputedTotal,
                deliveryType: deliveryType,
                paymentMethod: paymentMethod
            });
        }

        openPickupTimeModal();
    }

    // ── Flujo Mercado Pago en Carta (solo con local abierto): paga directo y luego envía WhatsApp ──
    async function submitOrderMercadoPago(pickupTime) {
        const confirmBtn = document.getElementById('pickupConfirmBtn');
        const fallbackEl = document.getElementById('pickupMpFallback');
        const fallbackLink = document.getElementById('pickupMpFallbackLink');

        const cart          = getCleanCart();
        const customerName  = document.getElementById('customerName').value.trim();
        const customerPhone = document.getElementById('customerPhone')?.value.trim() || '';
        const extraComments = document.getElementById('extraComments')?.value.trim() || '';
        const address       = document.getElementById('deliveryAddress')?.value.trim() || '';
        const floor         = document.getElementById('deliveryFloor')?.value.trim() || '';

        if (!isOpen || !customerName || !customerPhone || !cart.length) return;

        if (confirmBtn) {
            confirmBtn.disabled = true;
            confirmBtn.textContent = 'Conectando con Mercado Pago...';
        }
        rrbbTrackCartaEvent('mp_checkout_start', deliveryType, lastComputedTotal);

        const attr = (typeof window.rrbbGetAttribution === 'function') ? (window.rrbbGetAttribution() || {}) : {};
        const sid  = (typeof window.rrbbGetSessionId === 'function') ? window.rrbbGetSessionId() : '';

        try {
            const res = await fetch('carta_mp_checkout.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    items: cart,
                    customer_name: customerName,
                    customer_phone: customerPhone,
                    delivery_type: deliveryType,
                    address: address,
                    floor: floor,
                    pickup_time: pickupTime,
                    extra_comments: extraComments,
                    session_id: sid,
                    utm_source: attr.utm_source || (attr.fbclid ? 'facebook_ads' : (attr.gclid ? 'google_ads' : '')),
                    utm_campaign: attr.utm_campaign || ''
                })
            });
            const data = await res.json();

            if (!res.ok || !data || !data.ok || !data.checkout_url) {
                const errMsg = (data && data.error) ? data.error : 'No pudimos iniciar el pago con Mercado Pago. Intentá nuevamente o elegí otro medio de pago.';
                rrbbTrackCartaEvent('mp_payment_fail', 'checkout_init_error');
                closePickupTimeModal(true);
                showCartError(errMsg);
                return;
            }

            if (fallbackLink) fallbackLink.href = data.checkout_url;
            if (fallbackEl) fallbackEl.classList.add('show');
            if (confirmBtn) confirmBtn.textContent = 'Redirigiendo a Mercado Pago...';

            // Redirige directo a pagar en Mercado Pago (sin limpiar el carrito todavía: se limpia al confirmar el pago en carta_gracias.php)
            window.location.href = data.checkout_url;
        } catch (err) {
            rrbbTrackCartaEvent('mp_payment_fail', 'network_error');
            closePickupTimeModal(true);
            showCartError('Error de conexión con Mercado Pago. Intentá nuevamente o elegí otro medio de pago.');
        } finally {
            if (confirmBtn && (!fallbackEl || !fallbackEl.classList.contains('show'))) {
                refreshPickupConfirmButton();
            }
        }
    }

    function generateOrderCode() {
        const d = new Date();
        const mm = String(d.getMonth() + 1).padStart(2, '0');
        const dd = String(d.getDate()).padStart(2, '0');
        const rnd = Math.random().toString(36).substring(2, 6).toUpperCase();
        return `RB-${mm}${dd}-${rnd}`;
    }

    function submitOrder(pickupTime) {
        const cart          = getCleanCart();
        const customerName  = document.getElementById('customerName').value.trim();
        const customerPhone = document.getElementById('customerPhone')?.value.trim() || '';
        const extraComments = document.getElementById('extraComments')?.value.trim() || '';
        const paymentMethod = document.getElementById('paymentMethod').value;
        const address       = document.getElementById('deliveryAddress')?.value.trim() || '';
        const floor         = document.getElementById('deliveryFloor')?.value.trim() || '';

        if (!customerName || !paymentMethod || cart.length === 0) return;

        const hasDynamicShip = (
            deliveryType === 'envio'
            && CARTA_DYNAMIC_SHIPPING
            && cartaShippingQuote
            && cartaShippingQuote.ok
            && cartaShippingQuote.mode === 'distance'
        );
        const shipCost = hasDynamicShip ? Math.max(0, Number(cartaShippingQuote.cost) || 0) : 0;
        const shipKmTxt = hasDynamicShip ? Number(cartaShippingQuote.distance_km || 0).toFixed(1).replace('.', ',') : '';
        const baseAddr = floor ? `${address} — Piso/Depto: ${floor}` : address;
        const resolvedAddress = hasDynamicShip
            ? `${baseAddr} (${shipKmTxt} km${cartaShippingQuote.formatted_address ? ' · ' + cartaShippingQuote.formatted_address : ''})`
            : baseAddr;

        const orderCode = generateOrderCode();
        const entrega = deliveryType === 'envio'
            ? `🛵 *Envío a domicilio*\nDirección: ${resolvedAddress}`
            : `🏪 *Retiro en local* (27 de abril 798)`;

        let message = `Hola, soy *${customerName}*`;
        if (customerPhone) message += ` (${customerPhone})`;
        message += ` y quisiera hacer el pedido *#${orderCode}*:\n\n`;

        let total = 0;
        let totalUnits = 0;
        const pizzalogItems = [];
        const gaItems = [];

        cart.forEach(item => {
            const qty       = Math.max(1, Number(item.quantity) || 1);
            const unitPrice = Number(item.price) || 0;
            const itemTotal = unitPrice * qty;
            if (item.isCombo) {
                const discTag = Number(item.discountPercent) > 0 ? ` [-${Number(item.discountPercent)}%]` : '';
                message += `- 🎁 ${item.name}${discTag} x${qty}: $${fmtArs(itemTotal)}\n`;
            } else {
                message += `- ${item.name} x${qty}: $${fmtArs(itemTotal)}\n`;
            }
            total += itemTotal;
            totalUnits += qty;

            pizzalogItems.push({ name: item.name, qty: qty, price: unitPrice });
            gaItems.push({ item_id: String(item.id || item.name), item_name: item.name, price: unitPrice, quantity: qty });
        });

        if (hasDynamicShip) {
            total += shipCost;
            const shipLabel = `Envío a domicilio (${shipKmTxt} km)`;
            message += shipCost > 0
                ? `- ${shipLabel}: $${fmtArs(shipCost)}\n`
                : `- ${shipLabel}: Sin cargo\n`;
            if (shipCost > 0) {
                pizzalogItems.push({ name: shipLabel, qty: 1, price: shipCost });
                gaItems.push({ item_id: 'ENVIO', item_name: shipLabel, price: shipCost, quantity: 1 });
            }
        }

        const pm = normalizePay(paymentMethod);
        if (pm === 'credito') {
            const surcharge = Number((total * 0.10).toFixed(2));
            total += surcharge;
            message += `- Recargo TC x1: $${fmtArs(surcharge)}\n`;
            pizzalogItems.push({ name: 'Recargo Tarjeta Crédito (10%)', qty: 1, price: surcharge });
        }

        if (pm === 'transferencia') {
            message += `\nDatos para la transferencia: Alias: ${TRANSFER_ALIAS}, Nombre: ${TRANSFER_HOLDER}`;
        }

        if (extraComments) {
            message += `\n\n*Comentarios:* ${extraComments}`;
        }

        const horarioLabel = deliveryType === 'envio' ? 'Horario de entrega' : 'Horario de retiro';
        const horarioDisplay = (pickupTime === 'Ahora') ? 'Ahora (lo antes posible)' : pickupTime;
        const preorderTag = isPreorder ? '\n📅 *Pedido programado (local cerrado al momento de pedir)*' : '';
        message += `\n\n${entrega}\n🕒 *${horarioLabel}:* ${horarioDisplay}${preorderTag}\nTotal: $${fmtArs(total)}\nForma de pago: ${paymentMethod}`;

        const finalTotal = Number(total.toFixed(2));

        if (typeof window.rrbbTrack === 'function') {
            window.rrbbTrack('purchase', {
                orderCode: orderCode,
                total: finalTotal,
                itemCount: totalUnits,
                deliveryType: deliveryType,
                paymentMethod: paymentMethod,
                isPreorder: isPreorder,
                items: gaItems
            });
        }

        if (typeof window.rrbbTrackBeacon === 'function') {
            window.rrbbTrackBeacon({
                type: 'order',
                order_code: orderCode,
                is_preorder: isPreorder ? 1 : 0,
                customer_name: customerName,
                customer_phone: customerPhone,
                address: deliveryType === 'envio' ? resolvedAddress : '',
                notes: extraComments,
                delivery_type: deliveryType,
                payment_method: paymentMethod,
                total: finalTotal,
                pickup_time: pickupTime,
                item_count: totalUnits,
                items: pizzalogItems
            });
        }

        const waUrl = `https://wa.me/5493517548030?text=${encodeURIComponent(message)}`;
        clearCart(true);

        setTimeout(function() {
            window.location.href = waUrl;
        }, 160);
    }
</script>
