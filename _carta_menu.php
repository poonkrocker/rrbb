<?php
/**
 * _carta_menu.php — Renderizado mobile-first de la Carta (header compacto con estado
 *                   abierto/cerrado, barra sticky de categorías y filtros, grilla de
 *                   productos y preparación de sugerencias de upsell para el carrito).
 *
 * Variables opcionales antes del include:
 *   - $carta_show_brand_header (bool) true en carta/index.php standalone
 *   - $carta_status_text       (string) etiqueta abierta/cerrada con próxima apertura
 *   - $carta_hours_html        (string) horarios agrupados HTML
 */
require_once __DIR__ . '/_seo_helpers.php';
$__show_header      = !empty($carta_show_brand_header);
$__main_heading_tag = $__show_header ? 'h1' : 'h2';
$__cat_heading_tag  = $__show_header ? 'h2' : 'h3';
$item_heading_tag   = $__show_header ? 'h3' : 'h4';

$__cat_anchors   = [];
$__used_cat_slugs = [];
$__has_any_vegan    = false;
$__has_any_featured = false;
$carta_upsell_items = [];

foreach ($categories as $__c) {
    $__cid  = (int)$__c['id'];
    $__base = 'cat-' . rrbbSlugify((string)$__c['name'], 'categoria-' . $__cid);
    if (isset($__used_cat_slugs[$__base])) {
        $__base .= '-' . $__cid;
    }
    $__used_cat_slugs[$__base] = true;
    $__cat_anchors[$__cid] = $__base;

    $__is_sec = !empty($secret_category_ids[$__cid]);
    $__cLower = mb_strtolower((string)$__c['name'], 'UTF-8');
    $__is_upsell_cat = !$__is_sec && (
        strpos($__cLower, 'bebida') !== false
        || strpos($__cLower, 'postre') !== false
        || strpos($__cLower, 'cerveza') !== false
        || strpos($__cLower, 'trago') !== false
    );

    foreach ($items_by_category[$__cid] ?? [] as $__it) {
        if (!$__is_sec && empty($__it['is_secret_menu'])) {
            if (!empty($__it['has_vegan_option'])) $__has_any_vegan = true;
            if (!empty($__it['is_weekly_special'])) $__has_any_featured = true;

            if ($__is_upsell_cat && count($carta_upsell_items) < 8) {
                $__itId = (int)$__it['id'];
                $__itVars = $variants_by_item[$__itId] ?? [];
                if (count($__itVars) <= 3) {
                    $__uPrice = !empty($__itVars) ? (float)$__itVars[0]['price'] : (float)$__it['price'];
                    $__uName  = !empty($__itVars) ? ((string)$__it['name'] . ' — ' . (string)$__itVars[0]['name']) : (string)$__it['name'];
                    $__uVarId = !empty($__itVars) ? ('v' . (int)$__itVars[0]['id']) : null;
                    if ($__uPrice > 0) {
                        $__imgMeta = rrbbBuildImageSrcset((string)($__it['image_url'] ?? ''));
                        $carta_upsell_items[] = [
                            'id'        => $__itId,
                            'variantId' => $__uVarId,
                            'name'      => $__uName,
                            'price'     => round($__uPrice, 2),
                            'image'     => $__imgMeta['src'],
                            'category'  => (string)$__c['name'],
                        ];
                    }
                }
            }
        }
    }
}

$__status_text = isset($carta_status_text) && $carta_status_text !== ''
    ? (string)$carta_status_text
    : ($is_open ? 'Abierto ahora · Pedí para ahora o programá' : 'Cerrado ahora · Podés dejar tu pedido programado');
$__hours_html = isset($carta_hours_html) && $carta_hours_html !== ''
    ? (string)$carta_hours_html
    : (!empty($all_hours) ? formatGroupedHours($all_hours) : '');
?>
<div class="menu-container">
    <?php if ($__show_header): ?>
        <header class="menu-header">
            <div class="menu-header-top">
                <a class="carta-back-home" href="https://arrabbiata.com.ar/">← Inicio</a>
                <a class="carta-top-wa" href="https://wa.me/5493517548030?text=Hola%20Arrabbiata%2C%20te%20consulto%20por%20un%20pedido%20" target="_blank" rel="noopener">WhatsApp</a>
            </div>
            <a class="menu-logo-link" href="https://arrabbiata.com.ar/" aria-label="Volver al inicio de Pizzería Arrabbiata">
                <img class="menu-logo" src="https://arrabbiata.com.ar/Uploads/logoborde.png" alt="Pizzería Arrabbiata — Alberdi, Córdoba" width="340" height="108" fetchpriority="high" decoding="async">
            </a>
            <<?php echo $__main_heading_tag; ?> class="carta-title-h1">Nuestra Carta</<?php echo $__main_heading_tag; ?>>
            <div class="menu-header-info">
                <a href="https://maps.app.goo.gl/8QyHubKUr5CT2bC68" target="_blank" rel="noopener">27 de Abril 798</a>
                <span class="sep">·</span>
                <a href="tel:+5493517548030">+549 351 754-8030</a>
                <span class="sep">·</span>
                <a href="https://www.instagram.com/arrabbiata.pizza" target="_blank" rel="noopener">@arrabbiata.pizza</a>
            </div>
            <div class="carta-status-wrap">
                <div class="carta-status-chip <?php echo $is_open ? 'is-open' : 'is-closed'; ?>">
                    <span class="carta-status-dot" aria-hidden="true"></span>
                    <span><?php echo htmlspecialchars($__status_text, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <?php if ($__hours_html !== ''): ?>
                    <details class="carta-hours-details">
                        <summary>Ver horarios de atención</summary>
                        <div class="carta-hours-box"><?php echo $__hours_html; ?></div>
                    </details>
                <?php endif; ?>
            </div>
        </header>
    <?php else: ?>
        <<?php echo $__main_heading_tag; ?> class="carta-title-h1">Nuestra Carta</<?php echo $__main_heading_tag; ?>>
    <?php endif; ?>

    <div class="carta-nav-sticky">
        <nav class="category-submenu" aria-label="Categorías de la carta">
            <ul>
                <?php $__first_cat = true; ?>
                <?php foreach ($categories as $category): ?>
                    <?php
                    $cid        = (int)$category['id'];
                    $item_count = count($items_by_category[$cid] ?? []);
                    $is_sec_cat = !empty($secret_category_ids[$cid]);
                    $catAnchor  = $__cat_anchors[$cid];
                    if ($item_count > 0):
                        $isActiveFirst = (!$is_sec_cat && $__first_cat);
                        if (!$is_sec_cat) $__first_cat = false;
                    ?>
                        <li class="<?php echo $is_sec_cat ? 'secret-link' : ''; ?>">
                            <a href="#<?php echo htmlspecialchars($catAnchor, ENT_QUOTES, 'UTF-8'); ?>"
                               class="<?php echo $isActiveFirst ? 'is-active' : ''; ?>"
                               data-cat-target="<?php echo htmlspecialchars($catAnchor, ENT_QUOTES, 'UTF-8'); ?>"
                               data-cat-name="<?php echo htmlspecialchars((string)$category['name'], ENT_QUOTES, 'UTF-8'); ?>"
                               onclick="scrollToCategory('<?php echo htmlspecialchars($catAnchor, ENT_QUOTES, 'UTF-8'); ?>', event, this)"
                               aria-label="Navegar a la categoría <?php echo htmlspecialchars((string)$category['name'], ENT_QUOTES, 'UTF-8'); ?>">
                               <?php echo htmlspecialchars((string)$category['name'], ENT_QUOTES, 'UTF-8'); ?>
                            </a>
                        </li>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ul>
        </nav>

        <?php if ($__has_any_vegan || $__has_any_featured): ?>
            <div class="carta-filters" role="group" aria-label="Filtros rápidos">
                <button type="button" class="carta-filter-pill is-active" data-filter="all" onclick="setCartaFilter('all', this)">Todas</button>
                <?php if ($__has_any_vegan): ?>
                    <button type="button" class="carta-filter-pill is-vegan" data-filter="vegan" onclick="setCartaFilter('vegan', this)">🌿 Con opción vegana</button>
                <?php endif; ?>
                <?php if ($__has_any_featured): ?>
                    <button type="button" class="carta-filter-pill" data-filter="featured" onclick="setCartaFilter('featured', this)">⭐ Destacadas</button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php $__carta_card_idx = 0; ?>
    <?php foreach ($categories as $category): ?>
        <?php
        $cid        = (int)$category['id'];
        $items      = $items_by_category[$cid] ?? [];
        $is_sec_cat = !empty($secret_category_ids[$cid]);
        $catAnchor  = $__cat_anchors[$cid];
        $visibleCount = 0;
        foreach ($items as $__cntIt) {
            if ($is_sec_cat || empty($__cntIt['is_secret_menu'])) $visibleCount++;
        }
        if (count($items) > 0):
        ?>
            <section id="<?php echo htmlspecialchars($catAnchor, ENT_QUOTES, 'UTF-8'); ?>"
                     class="category-section <?php echo $is_sec_cat ? 'secret-category' : ''; ?>"
                     data-cat-anchor="<?php echo htmlspecialchars($catAnchor, ENT_QUOTES, 'UTF-8'); ?>">
                <div class="menu-category-head">
                    <<?php echo $__cat_heading_tag; ?> class="menu-category"><?php echo htmlspecialchars((string)$category['name'], ENT_QUOTES, 'UTF-8'); ?></<?php echo $__cat_heading_tag; ?>>
                    <?php if ($visibleCount > 0): ?>
                        <span class="menu-category-count"><?php echo $visibleCount; ?> <?php echo $visibleCount === 1 ? 'opción' : 'opciones'; ?></span>
                    <?php endif; ?>
                </div>
                <div class="pizza-list">
                    <?php foreach ($items as $item): ?>
                        <?php include __DIR__ . '/_item_card.php'; ?>
                        <?php if (!$is_sec_cat && empty($item['is_secret_menu'])) { $__carta_card_idx++; } ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    <?php endforeach; ?>
</div>

<?php if (!empty($has_any_secret)): ?>
    <div class="secret-peek-dock" id="secretPeekDock">
        <div class="secret-peek-stage" id="secretPeekStage" onclick="toggleSecretMode(event)">
            <img id="secret-image" class="secret-image" src="https://arrabbiata.com.ar/Uploads/csgif.gif" alt="Descubrir Carta Secreta de Arrabbiata" loading="lazy" decoding="async">
            <canvas id="secret-still" class="secret-still" aria-hidden="true"></canvas>
        </div>
    </div>
    <div id="secretUnlockToast" class="secret-unlock-toast" role="status" aria-live="polite">🔓 ¡Desbloqueaste la Carta Secreta!</div>
<?php endif; ?>
