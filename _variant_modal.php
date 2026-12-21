<?php
/**
 * _variant_modal.php — Modal bottom-sheet para elegir VARIANTES (>3 opciones) con precio propio.
 */
$variants_by_item = $variants_by_item ?? [];
?>
<div id="variantModal" class="variant-modal" role="dialog" aria-modal="true" aria-labelledby="variantModalTitle">
    <div class="variant-modal-header">
        <h3 id="variantModalTitle">Elegí tu variante</h3>
        <button type="button" class="variant-modal-close" onclick="closeVariantModal()" aria-label="Cerrar">&times;</button>
    </div>
    <div class="variant-modal-body">
        <div id="variantModalVeganWrap" style="display:none; margin-bottom:12px;">
            <label style="display:inline-flex; align-items:center; gap:8px; font-size:0.9rem; font-weight:700; color:#15803d; cursor:pointer; background:#ECFDF3; border:1px solid #BBF7D0; padding:8px 12px; border-radius:10px; width:100%;">
                <input type="checkbox" id="variantModalVeganCheck" style="width:18px;height:18px;"> 🌿 Pedir en versión vegana
            </label>
        </div>
        <div id="variantModalOptions" class="variant-modal-options"></div>
    </div>
</div>

<script>
    window.__variantsByItem = <?php echo json_encode($variants_by_item, JSON_UNESCAPED_UNICODE); ?> || {};

    function openVariantModal(itemId, forceVegan) {
        const variants = window.__variantsByItem[itemId] || [];
        if (!variants.length) return;

        const card = document.querySelector('.pizza-item[data-item-id="' + itemId + '"]');
        const baseName = card ? (card.dataset.itemName || '') : '';
        const hasVegan = card ? (card.dataset.hasVegan === 'true') : false;

        if (typeof window.rrbbTrackCartaEvent === 'function') {
            window.rrbbTrackCartaEvent('variant_open', baseName || String(itemId));
        }

        document.getElementById('variantModalTitle').textContent = baseName || 'Elegí tu variante';

        const veganWrap  = document.getElementById('variantModalVeganWrap');
        const veganCheck = document.getElementById('variantModalVeganCheck');
        if (veganWrap && veganCheck) {
            veganWrap.style.display = hasVegan ? 'block' : 'none';
            veganCheck.checked = Boolean(hasVegan && forceVegan);
        }

        const baseItemPrice   = card ? (parseFloat(card.dataset.itemPrice) || 0) : 0;
        const baseItemCompare = card ? (parseFloat(card.dataset.itemComparePrice) || 0) : 0;
        const anyVarHasCmp    = variants.some(function(vv) {
            return vv && vv.compare_at_price !== null && vv.compare_at_price !== undefined && vv.compare_at_price !== '' && (parseFloat(vv.compare_at_price) || 0) > 0;
        });

        const opts = document.getElementById('variantModalOptions');
        opts.innerHTML = '';
        variants.forEach(function(v) {
            const price = Math.round((Number(v.price) || 0) * 100) / 100;
            const digits = Number.isInteger(price) ? 0 : 2;
            let effCmp = 0;
            if (v.compare_at_price !== null && v.compare_at_price !== undefined && v.compare_at_price !== '') {
                const vc = Math.round((Number(v.compare_at_price) || 0) * 100) / 100;
                if (vc > price) effCmp = vc;
            } else if (!anyVarHasCmp && baseItemCompare > price && Math.abs(price - baseItemPrice) < 0.01) {
                effCmp = Math.round(baseItemCompare * 100) / 100;
            }
            const hasDisc = effCmp > price && price > 0;
            const pct = hasDisc ? Math.round(((effCmp - price) / effCmp) * 100) : 0;
            const cmpDigits = Number.isInteger(effCmp) ? 0 : 2;

            const priceHtml = hasDisc
                ? '<span class="variant-option-price-wrap">' +
                    (pct > 0 ? '<span class="variant-option-pct">-' + pct + '%</span>' : '') +
                    '<del class="variant-option-old"><span class="visually-hidden">Antes </span>$' +
                        effCmp.toLocaleString('es-AR', { minimumFractionDigits: cmpDigits, maximumFractionDigits: cmpDigits }) +
                    '</del>' +
                    '<span class="variant-option-price is-sale-price">$' +
                        price.toLocaleString('es-AR', { minimumFractionDigits: digits, maximumFractionDigits: digits }) +
                    '</span>' +
                  '</span>'
                : '<span class="variant-option-price">$' +
                    price.toLocaleString('es-AR', { minimumFractionDigits: digits, maximumFractionDigits: digits }) +
                  '</span>';

            const row = document.createElement('button');
            row.type = 'button';
            row.className = 'variant-option';
            row.innerHTML =
                '<span class="variant-option-main">' +
                    '<span class="variant-option-name"></span>' +
                    (v.description ? '<span class="variant-option-desc"></span>' : '') +
                '</span>' +
                priceHtml;
            row.querySelector('.variant-option-name').textContent = v.name;
            if (v.description) row.querySelector('.variant-option-desc').textContent = v.description;

            row.addEventListener('click', function() {
                const isVeg = Boolean(hasVegan && veganCheck && veganCheck.checked);
                if (isVeg && typeof window.rrbbTrackCartaEvent === 'function') {
                    window.rrbbTrackCartaEvent('vegan_toggle', baseName + ' — ' + v.name);
                }
                let displayName = baseName + ' — ' + v.name;
                if (isVeg) displayName += ' (Vegana)';
                addToCart(displayName, price, String(itemId), isVeg, 'v' + v.id, []);
                if (card) {
                    const toast = card.querySelector('.added-toast');
                    if (toast) {
                        toast.classList.add('show');
                        setTimeout(function() { toast.classList.remove('show'); }, 1200);
                    }
                }
                closeVariantModal();
            });
            opts.appendChild(row);
        });

        const modal = document.getElementById('variantModal');
        modal.style.display = 'flex';
        modal.classList.add('active');
        const ov = document.getElementById('overlay');
        if (ov) { ov.style.display = 'block'; ov.classList.add('active'); }
        document.body.classList.add('modal-open');
    }

    function closeVariantModal() {
        const modal = document.getElementById('variantModal');
        if (!modal) return;
        modal.style.display = 'none';
        modal.classList.remove('active');
        const cartModal = document.getElementById('cartModal');
        const pickupModal = document.getElementById('pickupTimeModal');
        const anyOtherOpen = (cartModal && cartModal.classList.contains('active')) ||
                             (pickupModal && pickupModal.classList.contains('active'));
        if (!anyOtherOpen) {
            const ov = document.getElementById('overlay');
            if (ov) { ov.style.display = 'none'; ov.classList.remove('active'); }
            document.body.classList.remove('modal-open');
        }
    }
</script>
