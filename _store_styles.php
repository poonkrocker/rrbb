<style>
    /* ===== Estilos compartidos de Tienda cuando se embebe en el Home (index.php) ===== */
    #tienda .pizza-list { display: grid; grid-template-columns: 1fr; gap: 12px; }
    @media (min-width: 640px) { #tienda .pizza-list { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; } }
    @media (min-width: 960px) { #tienda .pizza-list { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; } }

    #tienda .store-card {
        position: relative; background: #fff; border: 1.5px solid #E2D6BE; border-radius: 14px;
        box-shadow: 0 2px 10px rgba(43, 26, 10, .06); padding: 12px; display: flex; flex-direction: column;
        gap: 10px; cursor: pointer; text-align: left;
    }
    #tienda .store-card.is-pizza-semana { border-color: #E2A39C; background: #FFFDFB; }
    #tienda .store-card.in-cart { border-color: var(--rojo, #CC1414); }
    #tienda .store-card.store-soldout { opacity: .72; }
    #tienda .card-main-row { display: flex; gap: 12px; align-items: flex-start; }
    #tienda .img-wrapper { position: relative; flex: 0 0 100px; width: 100px; height: 100px; border-radius: 11px; overflow: hidden; background: var(--crema, #F0E6D0); }
    #tienda .img-wrapper img { width: 100%; height: 100%; object-fit: cover; display: block; }
    @media (min-width: 640px) {
        #tienda .store-card { padding: 0; overflow: hidden; gap: 0; }
        #tienda .card-main-row { flex-direction: column; gap: 0; flex: 1; }
        #tienda .img-wrapper { flex: none; width: 100%; height: auto; aspect-ratio: 4 / 3; border-radius: 0; }
        #tienda .card-info-col { padding: 13px 14px 8px; }
        #tienda .card-body-extras { padding: 0 14px 10px; }
        #tienda .price-container { padding: 10px 14px 13px; border-top: 1px solid #F1E9D8; }
    }
    #tienda .card-info-col { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 5px; }
    #tienda .store-card h3, #tienda .store-card h4 { font-family: var(--font-body); font-size: 1rem; font-weight: 700; color: var(--marron, #2B1A0A); margin: 0; }
    #tienda .item-desc { font-size: .82rem; color: #654F38; line-height: 1.4; }
    #tienda .store-nodelivery-note {
        display: inline-flex; align-items: center; gap: 4px; align-self: flex-start; margin-top: 2px;
        padding: 2px 9px; border-radius: 999px; background: #EFF6FF; border: 1px solid #BFDBFE;
        color: #1D4ED8; font-size: .73rem; font-weight: 700; line-height: 1.35;
    }
    #tienda .weekly-special-label, #tienda .store-soldout-label {
        position: absolute; top: 6px; left: 6px; z-index: 2; background: var(--rojo, #CC1414); color: #fff;
        font-size: .66rem; font-weight: 700; padding: 3px 7px; border-radius: 6px;
    }
    #tienda .store-soldout-label { background: #475569; }
    #tienda .pizza-semana-ribbon {
        display: flex; align-items: center; justify-content: center; gap: 6px; width: 100%;
        padding: 5px 10px; margin-bottom: 3px; border-radius: 8px;
        background: linear-gradient(90deg, var(--rojo-d, #A50E0E) 0%, var(--rojo, #CC1414) 50%, #D92B20 100%);
        color: #fff; font-family: var(--font-body); font-size: .76rem; font-weight: 800;
        letter-spacing: .04em; text-transform: uppercase; line-height: 1.2; text-align: center;
        box-shadow: 0 2px 8px rgba(204, 20, 20, .22);
    }
    #tienda .pizza-semana-ribbon .psr-star { color: var(--amarillo, #FDB740); font-size: .82rem; line-height: 1; }
    #tienda .card-qty-pill {
        position: absolute; bottom: 6px; right: 6px; z-index: 2; display: none; min-width: 24px; height: 22px;
        padding: 0 6px; border-radius: 999px; background: var(--rojo, #CC1414); color: #fff; font-size: .72rem; font-weight: 700;
        align-items: center; justify-content: center;
    }
    #tienda .store-card.in-cart .card-qty-pill { display: inline-flex; }
    #tienda .variant-pills { display: flex; flex-wrap: wrap; gap: 6px; }
    #tienda .variant-pill { padding: 5px 10px; border-radius: 8px; border: 1.5px solid #E2D6BE; background: #F8F6F2; font-size: .78rem; font-weight: 700; cursor: pointer; }
    #tienda .variant-pill.active { background: var(--azul-elec, #1A5FBF); border-color: var(--azul-elec, #1A5FBF); color: #fff; }
    #tienda .price-container { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: auto; padding-top: 6px; border-top: 1px dashed #EDE4D3; }
    #tienda .price-main { font-size: 1.08rem; font-weight: 700; color: var(--marron, #2B1A0A); }
    #tienda .price-block { display: flex; flex-direction: column; gap: 1px; min-width: 0; }
    #tienda .price-row-promo { display: flex; align-items: baseline; flex-wrap: wrap; gap: 2px 6px; }
    #tienda .price-compare { color: #6B5847; font-size: .8rem; font-weight: 600; text-decoration: line-through; line-height: 1.15; }
    #tienda .price-main.is-sale-price { color: var(--rojo-d, #A50E0E); }
    #tienda .item-discount-ribbon[hidden], #tienda .price-compare[hidden] { display: none !important; }
    #tienda .item-discount-ribbon {
        position: absolute; top: 7px; right: 0; z-index: 3; display: inline-flex; align-items: center;
        padding: 3px 7px 3px 11px; background: linear-gradient(135deg, var(--rojo-d, #A50E0E) 0%, var(--rojo, #CC1414) 100%);
        color: #fff; font-family: var(--font-body); font-size: .62rem; font-weight: 800; letter-spacing: .03em;
        text-transform: uppercase; line-height: 1.15; white-space: nowrap;
        clip-path: polygon(0 0, 100% 0, 100% 100%, 0 100%, 5px 50%);
        filter: drop-shadow(0 2px 5px rgba(0, 0, 0, .28)); pointer-events: none;
    }
    @media (min-width: 640px) {
        #tienda .item-discount-ribbon { top: 10px; padding: 4px 10px 4px 14px; font-size: .72rem; clip-path: polygon(0 0, 100% 0, 100% 100%, 0 100%, 6px 50%); }
    }
    .visually-hidden:where(:not(:focus-within, :active)) {
        position: absolute !important; clip-path: inset(50%) !important; overflow: hidden !important;
        width: 1px !important; height: 1px !important; margin: -1px !important; padding: 0 !important;
        border: 0 !important; white-space: nowrap !important;
    }
    #tienda .store-add-btn { padding: 7px 14px; min-height: 36px; border-radius: 10px; border: none; background: var(--rojo, #CC1414); color: #fff; font-weight: 700; font-size: .84rem; cursor: pointer; }
    #tienda .card-stepper { display: none; align-items: center; gap: 2px; background: #FFF5F5; border: 1.5px solid var(--rojo, #CC1414); border-radius: 10px; padding: 2px; }
    #tienda .card-stepper.is-visible { display: inline-flex; }
    #tienda .card-step-btn { width: 30px; height: 30px; border: none; background: transparent; color: var(--rojo, #CC1414); font-weight: 700; cursor: pointer; }
    #tienda .card-step-qty { min-width: 22px; text-align: center; font-weight: 700; font-size: .86rem; }
    #tienda .added-toast { position: absolute; top: 8px; right: 8px; background: #166534; color: #fff; font-size: .74rem; font-weight: 700; padding: 4px 9px; border-radius: 999px; opacity: 0; pointer-events: none; transition: opacity .18s ease; }
    #tienda .added-toast.show { opacity: 1; }

    /* Barra inferior y Bottom-sheet del carrito de tienda cuando vive en el Home */
    #storeCartContainer { position: fixed; left: 0; right: 0; bottom: 0; z-index: 120; padding: 10px 12px calc(10px + env(safe-area-inset-bottom, 0px)); pointer-events: none; }
    #storeCartContainer .cart-button { pointer-events: auto; max-width: 540px; margin: 0 auto; width: 100%; min-height: 54px; padding: 10px 16px; border: none; border-radius: 14px; background: var(--rojo, #CC1414); color: #fff; font-family: var(--font-body); display: flex; align-items: center; justify-content: space-between; cursor: pointer; box-shadow: 0 10px 28px rgba(165, 14, 14, .36); }
    #storeCartContainer .cart-bar-left { display: flex; align-items: center; gap: 10px; }
    #storeCartContainer .cart-badge { min-width: 28px; height: 28px; padding: 0 8px; border-radius: 999px; background: #fff; color: var(--rojo, #CC1414); font-weight: 800; display: inline-flex; align-items: center; justify-content: center; }
    #storeCartContainer .cart-bar-label, #storeCartContainer .cart-bar-right { font-weight: 700; font-size: .96rem; }

    #storeOverlay { display: none; position: fixed; inset: 0; z-index: 10010; background: rgba(25, 15, 6, .58); }
    #storeOverlay.active { display: block; }
    #storeCartModal {
        display: none; position: fixed; left: 0; right: 0; bottom: 0; z-index: 10020; background: #F8F6F2; color: #2B1A0A;
        border-radius: 20px 20px 0 0; box-shadow: 0 -10px 36px rgba(0, 0, 0, .28); max-height: 92vh; width: 100%; flex-direction: column; overflow: hidden;
    }
    #storeCartModal.active { display: flex; }
    @media (min-width: 640px) {
        #storeCartModal { left: 50%; right: auto; top: 50%; bottom: auto; transform: translate(-50%, -50%); width: min(94vw, 520px); max-height: 90vh; border-radius: 18px; }
    }
    #storeCartModal .cart-modal-header { display: flex; align-items: center; justify-content: space-between; padding: 14px 18px; background: #fff; border-bottom: 1px solid #E2D6BE; }
    #storeCartModal .cart-modal-header h3 { font-family: var(--font-display); font-weight: normal; font-size: 1.4rem; color: var(--rojo, #CC1414); margin: 0; }
    #storeCartModal .cart-modal-close { width: 36px; height: 36px; border-radius: 999px; border: 1px solid #E2D6BE; background: #F8F6F2; font-weight: 700; cursor: pointer; }
    #storeCartModal .store-step-wrap { display: flex; flex-direction: column; flex: 1; min-height: 0; overflow: hidden; }
    #storeCartModal .cart-modal-body { flex: 1; overflow-y: auto; padding: 14px 16px; display: flex; flex-direction: column; gap: 12px; }
    #storeCartModal .cart-section-card { background: #fff; border: 1px solid #E8DEC9; border-radius: 14px; padding: 12px 13px; }
    #storeCartModal .cart-section-label { font-size: .74rem; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; color: #654F38; margin-bottom: 9px; display: flex; justify-content: space-between; }
    #storeCartModal .store-cart-item { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 7px 0; border-bottom: 1px solid #F2EBDC; font-size: .88rem; }
    #storeCartModal .store-cart-item:last-child { border-bottom: none; }
    #storeCartModal .sci-name { flex: 1; font-weight: 600; }
    #storeCartModal .sci-subtag { display: block; font-size: .72rem; font-weight: 700; color: #1D4ED8; margin-top: 2px; }
    #storeCartModal .qty-controls { display: inline-flex; align-items: center; gap: 2px; background: #F8F6F2; border: 1px solid #E2D6BE; border-radius: 8px; padding: 2px; }
    #storeCartModal .qty-controls button { width: 26px; height: 26px; border: none; background: transparent; font-weight: 700; cursor: pointer; }
    #storeCartModal .input-group { margin-bottom: 8px; }
    #storeCartModal .input-row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    #storeCartModal input { width: 100%; padding: 10px 12px; border: 1.5px solid #D9CCB5; border-radius: 10px; font-family: var(--font-body); font-size: .9rem; min-height: 44px; }
    #storeCartModal .delivery-toggle { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 10px; }
    #storeCartModal .delivery-btn { min-height: 44px; border-radius: 10px; border: 1.5px solid #D9CCB5; background: #F8F6F2; font-weight: 700; cursor: pointer; }
    #storeCartModal .delivery-btn.active { background: var(--azul-elec, #1A5FBF); border-color: var(--azul-elec, #1A5FBF); color: #fff; }
    #storeCartModal .shipping-addr-row { display: flex; gap: 6px; }
    #storeCartModal .btn-calc-ship { background: var(--azul-elec, #1A5FBF); color: #fff; border: none; border-radius: 10px; padding: 0 14px; font-weight: 700; cursor: pointer; white-space: nowrap; }
    #storeCartModal .shipping-quote-box { display: none; margin-top: 8px; padding: 9px 11px; border-radius: 10px; font-size: .82rem; }
    #storeCartModal .shipping-quote-box.ok { display: block; background: #DCFCE7; color: #166534; }
    #storeCartModal .shipping-quote-box.err { display: block; background: #FEE2E2; color: #991B1B; }
    #storeCartModal .shipping-quote-box.loading { display: block; background: #EFF6FF; color: #1E40AF; }
    #storeCartModal .store-shipping-note { display: none; margin-top: 8px; padding: 8px 10px; border-radius: 8px; background: #FFFBEB; color: #92400E; font-size: .8rem; }
    #storeCartModal .store-nodelivery-banner { background: #EFF6FF; border: 1px solid #BFDBFE; color: #1E3A8A; border-radius: 10px; padding: 10px 12px; font-size: .84rem; line-height: 1.45; }
    #storeCartModal .store-mixed-delivery-hint { margin-bottom: 9px; padding: 8px 10px; border-radius: 9px; background: #EFF6FF; border: 1px solid #BFDBFE; color: #1E3A8A; font-size: .79rem; line-height: 1.4; }
    #storeCartModal .cart-inline-error { display: none; padding: 9px 12px; border-radius: 10px; background: #FEE2E2; color: #991B1B; font-size: .84rem; font-weight: 600; }
    #storeCartModal .cart-inline-error.show { display: block; }
    #storeCartModal .cart-modal-footer { background: #fff; border-top: 1px solid #E2D6BE; padding: 12px 16px; display: flex; flex-direction: column; gap: 10px; }
    #storeCartModal .cart-total-row { display: flex; justify-content: space-between; font-weight: 700; }
    #storeCartModal .cart-total-amount { font-size: 1.25rem; font-weight: 800; }
    #storeCartModal .cart-actions { display: flex; gap: 8px; }
    #storeCartModal .clear-cart { min-height: 46px; padding: 0 14px; border-radius: 12px; border: 1.5px solid #D9CCB5; background: #F8F6F2; font-weight: 700; cursor: pointer; }
    #storeCartModal .send-order { flex: 1; min-height: 46px; border-radius: 12px; border: none; background: var(--rojo, #CC1414); color: #fff; font-weight: 700; cursor: pointer; }
    #storeCartModal .store-pay-summary { background: #fff; border: 1px solid #E8DEC9; border-radius: 14px; padding: 14px; }
    #storeCartModal .store-mp-app-btn { display: flex; align-items: center; justify-content: center; width: 100%; min-height: 50px; border-radius: 12px; background: #009EE3; color: #fff !important; font-weight: 700; text-decoration: none; }
    #storeCartModal .store-mp-hint { margin-top: 8px; text-align: center; font-size: .82rem; color: #654F38; }
    #storeCartModal .store-back-link { background: none; border: none; color: var(--azul-elec, #1A5FBF); font-weight: 700; cursor: pointer; }

    /* Trigger "Ver ficha" dentro de las tarjetas de Home */
    #tienda .store-detail-trigger {
        display: inline-flex; align-items: center; gap: 4px; align-self: flex-start;
        margin-top: 2px; padding: 2px 0; border: none; background: none;
        color: var(--azul-elec, #1A5FBF); font-family: var(--font-body);
        font-size: .78rem; font-weight: 700; cursor: pointer; line-height: 1.3;
    }
    #tienda .store-detail-trigger:hover { color: var(--azul-barra-d, #1A5FAA); text-decoration: underline; }

    /* Modal nativo de ficha completa (vive fuera de #tienda en index.php) */
    .store-product-dialog {
        padding: 0; border: none; background: var(--blanco, #F8F6F2); color: var(--marron, #2B1A0A);
        box-shadow: 0 -10px 40px rgba(0, 0, 0, .32);
        margin: auto 0 0 0; width: 100%; max-width: 100%;
        max-height: 92dvh; max-height: 92vh; border-radius: 20px 20px 0 0;
        overflow: hidden; font-family: var(--font-body);
    }
    .store-product-dialog[open] { display: flex; flex-direction: column; }
    .store-product-dialog:modal { overscroll-behavior: contain; }
    .store-product-dialog::backdrop {
        overflow: hidden; overscroll-behavior: contain;
        background: rgba(25, 15, 6, .62); backdrop-filter: blur(3px);
    }
    .store-product-dialog [hidden] { display: none !important; }
    .store-product-dialog .store-detail-shell {
        display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0;
        max-height: 92dvh; max-height: 92vh; overflow: hidden;
    }
    .store-product-dialog .store-detail-media {
        position: relative; background: var(--crema, #F0E6D0); flex-shrink: 0;
        display: flex; align-items: center; justify-content: center; min-height: 140px;
    }
    .store-product-dialog .store-detail-media img {
        width: 100%; max-height: 38dvh; max-height: 38vh; object-fit: contain; display: block;
    }
    .store-product-dialog .store-detail-status-badge {
        position: absolute; top: 12px; left: 12px; z-index: 3; background: #475569; color: #fff;
        font-size: .72rem; font-weight: 700; padding: 4px 9px; border-radius: 7px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, .24);
    }
    .store-product-dialog .store-detail-status-badge.is-low-stock { background: var(--rojo, #CC1414); }
    .store-product-dialog .item-discount-ribbon {
        position: absolute; top: 56px; right: 0; z-index: 3; display: inline-flex; align-items: center;
        padding: 4px 10px 4px 14px;
        background: linear-gradient(135deg, var(--rojo-d, #A50E0E) 0%, var(--rojo, #CC1414) 100%);
        color: #fff; font-family: var(--font-body); font-size: .72rem; font-weight: 800;
        letter-spacing: .03em; text-transform: uppercase; line-height: 1.15; white-space: nowrap;
        clip-path: polygon(0 0, 100% 0, 100% 100%, 0 100%, 6px 50%);
        filter: drop-shadow(0 2px 5px rgba(0, 0, 0, .28)); pointer-events: none;
    }
    .store-product-dialog .store-detail-close-form { position: absolute; top: 10px; right: 10px; z-index: 4; margin: 0; }
    .store-product-dialog .store-detail-close {
        width: 38px; height: 38px; border-radius: 999px; border: 1px solid rgba(43, 26, 10, .14);
        background: rgba(255, 255, 255, .94); color: var(--marron, #2B1A0A); font-size: 1.05rem;
        font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; justify-content: center;
        box-shadow: 0 3px 12px rgba(0, 0, 0, .18);
    }
    .store-product-dialog .store-detail-close:hover { background: #FEE2E2; color: var(--rojo, #CC1414); }
    .store-product-dialog .store-detail-body {
        flex: 1 1 auto; overflow-y: auto; overscroll-behavior: contain; -webkit-overflow-scrolling: touch;
        padding: 16px 18px 18px; display: flex; flex-direction: column; gap: 10px;
    }
    .store-product-dialog .pizza-semana-ribbon {
        display: flex; align-items: center; justify-content: center; gap: 6px; width: 100%;
        padding: 5px 10px; border-radius: 8px;
        background: linear-gradient(90deg, var(--rojo-d, #A50E0E) 0%, var(--rojo, #CC1414) 50%, #D92B20 100%);
        color: #fff; font-family: var(--font-body); font-size: .76rem; font-weight: 800;
        letter-spacing: .04em; text-transform: uppercase; line-height: 1.2; text-align: center;
        box-shadow: 0 2px 8px rgba(204, 20, 20, .22);
    }
    .store-product-dialog .pizza-semana-ribbon .psr-star { color: var(--amarillo, #FDB740); font-size: .82rem; line-height: 1; }
    .store-product-dialog .store-detail-eyebrow-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
    .store-product-dialog .store-detail-cat { font-size: .72rem; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; color: var(--marron-suave, #654F38); }
    .store-product-dialog .store-detail-incart {
        display: inline-flex; align-items: center; gap: 4px; padding: 2px 9px; border-radius: 999px;
        background: #FEE2E2; border: 1px solid #FCA5A5; color: var(--rojo-d, #A50E0E); font-size: .72rem; font-weight: 700;
    }
    .store-product-dialog .store-detail-title { font-family: var(--font-body); font-size: 1.28rem; font-weight: 700; color: var(--marron, #2B1A0A); line-height: 1.22; margin: 0; }
    .store-product-dialog .store-detail-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
    .store-product-dialog .store-nodelivery-note {
        display: inline-flex; align-items: center; gap: 4px; padding: 2px 9px; border-radius: 999px;
        background: #EFF6FF; border: 1px solid #BFDBFE; color: #1D4ED8; font-size: .73rem; font-weight: 700; line-height: 1.35;
    }
    .store-product-dialog .store-stock-note { font-size: .74rem; font-weight: 700; color: #B45309; }
    .store-product-dialog .store-detail-desc { font-size: .92rem; line-height: 1.55; color: var(--marron-suave, #654F38); white-space: pre-line; margin: 0; }
    .store-product-dialog .store-detail-variants { display: flex; flex-direction: column; gap: 7px; padding-top: 8px; border-top: 1px dashed #E2D6BE; }
    .store-product-dialog .store-detail-section-label { font-size: .74rem; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; color: var(--marron-suave, #654F38); }
    .store-product-dialog .variant-pills { display: flex; flex-wrap: wrap; gap: 6px; }
    .store-product-dialog .variant-pill {
        padding: 6px 11px; min-height: 34px; border-radius: 8px; border: 1.5px solid #E2D6BE;
        background: #fff; color: var(--marron, #2B1A0A); font-family: var(--font-body);
        font-size: .78rem; font-weight: 700; cursor: pointer;
    }
    .store-product-dialog .variant-pill:hover { border-color: var(--azul-elec, #1A5FBF); color: var(--azul-elec, #1A5FBF); }
    .store-product-dialog .variant-pill.active { background: var(--azul-elec, #1A5FBF); border-color: var(--azul-elec, #1A5FBF); color: #fff; }
    .store-product-dialog .variant-desc { font-size: .78rem; color: var(--marron-suave, #654F38); margin: 0; }
    .store-product-dialog .variant-desc:empty { display: none; }
    .store-product-dialog .store-detail-footer {
        flex-shrink: 0; display: flex; align-items: center; justify-content: space-between;
        gap: 12px; flex-wrap: wrap; padding: 12px 18px calc(12px + env(safe-area-inset-bottom, 0px));
        background: #fff; border-top: 1px solid #E2D6BE;
    }
    .store-product-dialog .price-block { display: flex; flex-direction: column; gap: 1px; min-width: 0; }
    .store-product-dialog .price-row-promo { display: flex; align-items: baseline; flex-wrap: wrap; gap: 2px 6px; }
    .store-product-dialog .price-compare { color: #6B5847; font-size: .8rem; font-weight: 600; text-decoration: line-through; line-height: 1.15; }
    .store-product-dialog .price-main { font-size: 1.24rem; font-weight: 700; color: var(--marron, #2B1A0A); line-height: 1.15; margin: 0; }
    .store-product-dialog .price-main.is-sale-price { color: var(--rojo-d, #A50E0E); }
    .store-product-dialog .store-detail-actions { display: flex; align-items: center; gap: 8px; flex: 1 1 auto; justify-content: flex-end; min-width: 190px; }
    .store-product-dialog .store-detail-qty {
        display: inline-flex; align-items: center; gap: 2px; background: var(--blanco, #F8F6F2);
        border: 1.5px solid #E2D6BE; border-radius: 12px; padding: 3px; flex-shrink: 0;
    }
    .store-product-dialog .store-detail-qty-btn {
        width: 34px; height: 36px; border: none; border-radius: 8px; background: transparent;
        color: var(--marron, #2B1A0A); font-size: 1.15rem; font-weight: 700; cursor: pointer;
        display: inline-flex; align-items: center; justify-content: center;
    }
    .store-product-dialog .store-detail-qty-btn:hover:not(:disabled) { background: #EFE6D5; color: var(--rojo, #CC1414); }
    .store-product-dialog .store-detail-qty-btn:disabled { opacity: .38; cursor: not-allowed; }
    .store-product-dialog .store-detail-qty-val { min-width: 24px; text-align: center; font-size: .92rem; font-weight: 700; }
    .store-product-dialog .store-detail-add-btn {
        flex: 1 1 auto; min-height: 46px; padding: 10px 16px; border-radius: 12px; border: none;
        background: var(--rojo, #CC1414); color: #fff; font-family: var(--font-body);
        font-size: .92rem; font-weight: 700; cursor: pointer; white-space: nowrap;
        box-shadow: 0 4px 14px rgba(204, 20, 20, .28);
    }
    .store-product-dialog .store-detail-add-btn:hover:not(:disabled) { background: var(--rojo-d, #A50E0E); }
    .store-product-dialog .store-detail-add-btn:disabled { background: #94A3B8; box-shadow: none; cursor: not-allowed; }
    @media (min-width: 640px) {
        .store-product-dialog {
            margin: auto; width: min(94vw, 560px); max-width: min(94vw, 560px);
            max-height: 90dvh; max-height: 90vh; border-radius: 18px;
            box-shadow: 0 20px 56px rgba(0, 0, 0, .34);
        }
        .store-product-dialog .store-detail-shell { max-height: 90dvh; max-height: 90vh; }
        .store-product-dialog .store-detail-media img { max-height: 42vh; }
        .store-product-dialog .store-detail-footer { padding: 14px 20px; }
    }
</style>
