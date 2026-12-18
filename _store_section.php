<?php
/**
 * _store_section.php — Marcado mobile-first de la TIENDA (header compacto cuando es
 *                      standalone, barra sticky de categorías y grilla de productos).
 *
 * Compartido por tienda/index.php (standalone) e index.php (sección integrada).
 *
 * Requiere en el scope:
 *   - $store_categories, $store_items_by_cat, $store_total_items (de _store_data.php)
 */
require_once __DIR__ . '/_seo_helpers.php';
$__store_standalone = !empty($store_is_standalone);
$__has_multi_cats   = count($store_categories) > 1;
$__store_main_htag  = $__store_standalone ? 'h1' : 'h2';
$__store_cat_htag   = $__store_standalone ? 'h2' : 'h3';
$store_item_heading_tag = $__store_standalone
    ? ($__has_multi_cats ? 'h3' : 'h2')
    : ($__has_multi_cats ? 'h4' : 'h3');

$__store_cat_anchors = [];
$__used_store_slugs  = [];
foreach ($store_categories as $__sc) {
    $__scid = (int)$__sc['id'];
    $__base = 'tienda-' . rrbbSlugify((string)$__sc['name'], 'categoria-' . $__scid);
    if (isset($__used_store_slugs[$__base])) {
        $__base .= '-' . $__scid;
    }
    $__used_store_slugs[$__base] = true;
    $__store_cat_anchors[$__scid] = $__base;
}

$__store_has_physical = false;
$__store_has_nodeliv  = false;
foreach ($store_items_by_cat as $__catItems) {
    foreach ($__catItems as $__it) {
        if (!empty($__it['no_delivery'])) {
            $__store_has_nodeliv = true;
        } else {
            $__store_has_physical = true;
        }
    }
}
$__store_all_nodeliv = ($store_total_items > 0 && $__store_has_nodeliv && !$__store_has_physical);
$__store_trust_text  = $__store_all_nodeliv
    ? '💳 Pagás con Mercado Pago · Confirmación online (sin retiro ni envío)'
    : ($__store_has_nodeliv
        ? '💳 Pagás con Mercado Pago · Retiro en Alberdi, envío a domicilio o preventas sin entrega'
        : '💳 Pagás con Mercado Pago · Retiro en Alberdi o envío a domicilio');
?>
<?php if ($__store_standalone): ?>
    <header class="store-header">
        <div class="store-header-top">
            <div class="store-top-links">
                <a class="store-pill-link" href="https://arrabbiata.com.ar/">← Inicio</a>
                <a class="store-pill-link" href="https://carta.arrabbiata.com.ar/">🍕 Carta</a>
            </div>
            <a class="store-pill-link is-wa" href="https://wa.me/5493517548030?text=Hola%20Arrabbiata%2C%20te%20consulto%20por%20la%20tienda%20" target="_blank" rel="noopener">WhatsApp</a>
        </div>
        <a class="store-logo-link" href="https://arrabbiata.com.ar/" aria-label="Volver al inicio de Pizzería Arrabbiata">
            <img class="store-logo" src="https://arrabbiata.com.ar/Uploads/logoborde.png" alt="Pizzería Arrabbiata — Tienda Online" width="340" height="108" fetchpriority="high" decoding="async">
        </a>
        <<?php echo $__store_main_htag; ?> class="store-title-h1">Tienda Online</<?php echo $__store_main_htag; ?>>
        <div class="store-header-info">
            <a href="https://maps.app.goo.gl/8QyHubKUr5CT2bC68" target="_blank" rel="noopener">27 de Abril 798</a>
            <span class="sep">·</span>
            <a href="tel:+5493517548030">+549 351 754-8030</a>
            <span class="sep">·</span>
            <a href="https://www.instagram.com/arrabbiata.pizza" target="_blank" rel="noopener">@arrabbiata.pizza</a>
        </div>
        <div class="store-trust-chip"><?php echo htmlspecialchars($__store_trust_text, ENT_QUOTES, 'UTF-8'); ?></div>
    </header>
<?php else: ?>
    <div class="home-section-head">
        <<?php echo $__store_main_htag; ?> class="home-section-title">Tienda</<?php echo $__store_main_htag; ?>>
        <p class="home-section-sub">Merch y productos oficiales con pago online por Mercado Pago.</p>
    </div>
<?php endif; ?>

<?php if ($__has_multi_cats): ?>
<div class="store-nav-sticky">
    <nav class="category-submenu" aria-label="Categorías de la tienda">
        <ul>
            <?php $__first_scat = true; ?>
            <?php foreach ($store_categories as $category): ?>
                <?php
                $__scid = (int)$category['id'];
                $__sAnchor = $__store_cat_anchors[$__scid];
                if (count($store_items_by_cat[$__scid] ?? []) > 0):
                    $__act = $__first_scat;
                    $__first_scat = false;
                ?>
                    <li>
                        <a href="#<?php echo htmlspecialchars($__sAnchor, ENT_QUOTES, 'UTF-8'); ?>"
                           class="<?php echo $__act ? 'is-active' : ''; ?>"
                           data-store-cat-target="<?php echo htmlspecialchars($__sAnchor, ENT_QUOTES, 'UTF-8'); ?>"
                           onclick="scrollToCategory('<?php echo htmlspecialchars($__sAnchor, ENT_QUOTES, 'UTF-8'); ?>', event, this)"
                           aria-label="Navegar a la categoría <?php echo htmlspecialchars((string)$category['name'], ENT_QUOTES, 'UTF-8'); ?>">
                           <?php echo htmlspecialchars((string)$category['name'], ENT_QUOTES, 'UTF-8'); ?>
                        </a>
                    </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </nav>
</div>
<?php endif; ?>

<?php if ($store_total_items === 0): ?>
    <div class="store-empty-note">
        Todavía no hay productos en la tienda.<br>
        <strong>Volvé pronto</strong> para ver las novedades.
    </div>
<?php endif; ?>

<?php $__store_card_idx = 0; ?>
<?php foreach ($store_categories as $category): ?>
    <?php
    $__scid    = (int)$category['id'];
    $items     = $store_items_by_cat[$__scid] ?? [];
    $__sAnchor = $__store_cat_anchors[$__scid];
    $__cnt     = count($items);
    if ($__cnt > 0):
    ?>
        <section id="<?php echo htmlspecialchars($__sAnchor, ENT_QUOTES, 'UTF-8'); ?>"
                 class="category-section"
                 data-store-cat-anchor="<?php echo htmlspecialchars($__sAnchor, ENT_QUOTES, 'UTF-8'); ?>">
            <?php if ($__has_multi_cats): ?>
                <div class="menu-category-head">
                    <<?php echo $__store_cat_htag; ?> class="menu-category"><?php echo htmlspecialchars((string)$category['name'], ENT_QUOTES, 'UTF-8'); ?></<?php echo $__store_cat_htag; ?>>
                    <span class="menu-category-count"><?php echo $__cnt; ?> <?php echo $__cnt === 1 ? 'producto' : 'productos'; ?></span>
                </div>
            <?php endif; ?>
            <div class="pizza-list">
                <?php foreach ($items as $item): ?>
                    <?php include __DIR__ . '/_store_item_card.php'; ?>
                    <?php $__store_card_idx++; ?>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
<?php endforeach; ?>
