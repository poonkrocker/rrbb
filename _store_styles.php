<style>
    /* ===== Estilos propios de la tienda (heredan la paleta del sitio) ===== */

    /* El BOTÓN flotante del carrito de tienda va en la esquina izquierda para no
       superponerse con el carrito de la carta cuando ambos conviven en index.php. */
    #storeCartContainer { left: 24px; right: auto; }
    @media (max-width: 480px) {
        #storeCartContainer { left: 12px; }
    }

    .store-card { cursor: pointer; }
    .store-cart-modal .checkout-section { margin-top: 12px; }
    .store-cart-modal.brick-mode {
        max-width: 540px;
        width: 94%;
    }

    .store-cart-modal .qty-controls {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .store-cart-modal .qty-controls button {
        width: 26px; height: 26px;
        border: 2px solid var(--azul-elec);
        background: #fff;
        color: var(--azul-elec);
        border-radius: 6px;
        font-weight: 700;
        cursor: pointer;
        line-height: 1;
    }
    .store-cart-modal .qty-controls button:hover {
        background: var(--azul-elec);
        color: #fff;
    }
    .store-cart-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        padding: 8px 0;
        border-bottom: 1px dashed var(--ocre-d);
        font-size: 0.92rem;
    }
    .store-cart-item .sci-name { flex: 1; font-weight: 600; color: var(--marron); }
    .store-cart-item.store-shipping-row {
        color: var(--azul-elec);
        font-size: 0.88rem;
    }
    .store-shipping-note {
        display: none;
        margin-top: 8px;
        padding: 8px 10px;
        background: #fef9e7;
        border: 1.5px solid var(--amarillo);
        border-radius: 6px;
        font-size: 0.84rem;
        color: #7c4a03;
    }
    .store-empty-note {
        text-align: center;
        padding: 60px 20px;
        color: var(--marron);
        font-size: 1.1rem;
    }
    .store-empty-note strong { color: var(--rojo); }

    /* Producto agotado */
    .store-soldout { opacity: .55; pointer-events: none; }
    .store-soldout-label {
        position: absolute;
        top: 8px; left: 8px;
        background: var(--rojo);
        color: #fff;
        font-size: .75rem;
        font-weight: 700;
        padding: 3px 8px;
        border-radius: 4px;
        z-index: 2;
    }

    /* Checkout API embebido (Payment Brick + Status Screen Brick) */
    .store-pay-summary {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
        background: var(--crema);
        border: 2px solid var(--ocre-d);
        border-radius: 6px;
        padding: 10px 12px;
        margin-bottom: 12px;
        font-size: 0.9rem;
    }
    .store-pay-summary strong { color: var(--rojo); font-size: 1.05rem; }
    .store-sandbox-pill {
        background: #dbeafe;
        border: 1.5px solid #60a5fa;
        color: #1e40af;
        border-radius: 6px;
        padding: 7px 10px;
        font-size: 0.82rem;
        font-weight: 700;
        margin-bottom: 10px;
        text-align: center;
    }
    .store-pay-error {
        display: none;
        background: #fee2e2;
        border: 1.5px solid #f87171;
        color: #991b1b;
        border-radius: 6px;
        padding: 9px 11px;
        font-size: 0.86rem;
        font-weight: 600;
        margin-bottom: 10px;
    }
    .store-pay-error.active { display: block; }
    .store-brick-loading {
        text-align: center;
        padding: 24px 10px;
        font-size: 0.92rem;
        color: #6b5a45;
    }
    .store-back-link {
        background: none;
        border: none;
        color: var(--azul-elec);
        font-weight: 700;
        font-size: 0.86rem;
        cursor: pointer;
        padding: 2px 0;
        text-decoration: underline;
    }
    .store-result-ref {
        text-align: center;
        font-size: 0.88rem;
        color: #6b5a45;
        margin-bottom: 10px;
    }
    .store-result-ref strong { color: var(--azul-elec); }
    .store-mp-app-wrap {
        margin-bottom: 12px;
    }
    .store-mp-app-btn {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        width: 100%;
        padding: 13px 16px;
        background: #009EE3;
        color: #fff !important;
        border: 2px solid #007EB5;
        border-radius: 6px;
        font-family: var(--font-body);
        font-weight: 700;
        font-size: 0.96rem;
        text-decoration: none;
        text-align: center;
        box-shadow: 3px 3px 0 #007EB5;
        transition: transform .12s ease, background .12s ease;
    }
    .store-mp-app-btn:hover {
        background: #0089C7;
        transform: translate(-1px, -1px);
    }
    .store-mp-hint {
        margin: 8px 0 0;
        text-align: center;
        font-size: 0.8rem;
        color: #6b5a45;
        line-height: 1.4;
    }
    .shipping-addr-row {
        display: flex;
        gap: 6px;
        align-items: stretch;
        margin-top: 6px;
    }
    .shipping-addr-row input {
        flex: 1;
        margin-bottom: 0 !important;
    }
    .btn-calc-ship {
        background: var(--azul-elec);
        color: #fff;
        border: 2px solid var(--azul-barra-d);
        border-radius: 4px;
        padding: 0 12px;
        font-weight: 700;
        font-size: 0.82rem;
        cursor: pointer;
        white-space: nowrap;
        flex-shrink: 0;
    }
    .btn-calc-ship:hover { background: var(--azul-barra-d); }
    .btn-calc-ship:disabled { opacity: 0.6; cursor: wait; }
    .shipping-quote-box {
        display: none;
        margin-top: 7px;
        padding: 8px 10px;
        border-radius: 6px;
        font-size: 0.82rem;
        line-height: 1.4;
    }
    .shipping-quote-box.ok {
        display: block;
        background: #dcfce7;
        border: 1.5px solid #86efac;
        color: #166534;
    }
    .shipping-quote-box.err {
        display: block;
        background: #fee2e2;
        border: 1.5px solid #fca5a5;
        color: #991b1b;
    }
    .shipping-quote-box.loading {
        display: block;
        background: #eef6ff;
        border: 1.5px solid #93c5fd;
        color: #1e40af;
    }
</style>
