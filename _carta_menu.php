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
                <?php $__has_combos_sec = !empty($carta_combos) && is_array($carta_combos); ?>
                <?php $__first_cat = !$__has_combos_sec; ?>
                <?php if ($__has_combos_sec): ?>
                    <li class="combos-nav-item">
                        <a href="#cat-combos"
                           class="is-active"
                           data-cat-target="cat-combos"
                           data-cat-name="Combos"
                           onclick="scrollToCategory('cat-combos', event, this)"
                           aria-label="Navegar a la sección Combos">🎁 Combos</a>
                    </li>
                <?php endif; ?>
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

    <?php if (!empty($carta_combos) && is_array($carta_combos)):
        $__cb_title = trim((string)($carta_combos_cfg['section_title'] ?? 'Combos Arrabbiata')) ?: 'Combos Arrabbiata';
        $__cb_sub   = trim((string)($carta_combos_cfg['section_subtitle'] ?? ''));
        $__cb_cnt   = count($carta_combos);
    ?>
        <section id="cat-combos"
                 class="category-section combos-section"
                 data-cat-anchor="cat-combos">
            <div class="menu-category-head">
                <<?php echo $__cat_heading_tag; ?> class="menu-category"><?php echo htmlspecialchars($__cb_title, ENT_QUOTES, 'UTF-8'); ?></<?php echo $__cat_heading_tag; ?>>
                <span class="menu-category-count">
                    <?php echo $__cb_cnt; ?> <?php echo $__cb_cnt === 1 ? 'combo' : 'combos'; ?>
                    <?php if ($__cb_cnt > 1): ?>
                        <span class="combos-swipe-hint" aria-hidden="true"> · Deslizá ↔</span>
                    <?php endif; ?>
                </span>
            </div>
            <?php if ($__cb_sub !== ''): ?>
                <p class="combos-section-sub"><?php echo htmlspecialchars($__cb_sub, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <div class="combos-carousel-wrap" data-combos-carousel>
                <?php if ($__cb_cnt > 1): ?>
                    <button type="button" class="combos-nav-btn combos-nav-btn--prev" aria-label="Ver combos anteriores" data-combos-dir="-1">‹</button>
                <?php endif; ?>
                <div class="pizza-list combos-list" role="region" aria-label="<?php echo htmlspecialchars($__cb_title, ENT_QUOTES, 'UTF-8'); ?>">
                <?php foreach ($carta_combos as $__cb):
                    $__cbId    = (int)$__cb['id'];
                    $__cbItemK = 'combo_' . $__cbId;
                    $__cbPct   = (int)($__cb['effective_discount_percent'] ?? 0);
                    $__cbSave       = (float)($__cb['savings'] ?? 0);
                    $__cbHasChoices = !empty($__cb['has_choices']);
                    $__cbPriceVar   = !empty($__cb['price_varies']);
                    $__cbThumbs     = is_array($__cb['thumb_images'] ?? null) ? $__cb['thumb_images'] : [];
                    $__cbMainImg    = (string)($__cb['primary_image'] ?? '');
                    $__cbUseCollage = (empty($__cb['image_url']) && count($__cbThumbs) >= 2);
                    $__cbActionJs   = $__cbHasChoices ? "openComboChoiceModal({$__cbId})" : "addComboToCart({$__cbId})";
                ?>
                    <article id="combo-<?php echo $__cbId; ?>"
                             class="pizza-item combo-card<?php echo $__cbHasChoices ? ' has-choices' : ''; ?>"
                             data-combo-id="<?php echo $__cbId; ?>"
                             data-item-id="<?php echo htmlspecialchars($__cbItemK, ENT_QUOTES, 'UTF-8'); ?>"
                             data-has-choices="<?php echo $__cbHasChoices ? 'true' : 'false'; ?>"
                             data-is-featured="true"
                             data-has-vegan="false"
                             onclick="<?php echo $__cbActionJs; ?>">
                        <div class="added-toast" aria-live="polite">✓ Combo agregado</div>

                        <div class="card-main-row">
                            <div class="img-wrapper<?php echo $__cbUseCollage ? ' combo-collage' : ''; ?>">
                                <?php if ($__cbPct > 0): ?>
                                    <span class="combo-discount-badge">-<?php echo $__cbPct; ?>% OFF</span>
                                <?php endif; ?>
                                <?php if ($__cbUseCollage): ?>
                                    <img src="<?php echo htmlspecialchars($__cbThumbs[0], ENT_QUOTES, 'UTF-8'); ?>" alt="" width="200" height="200" loading="eager" decoding="async">
                                    <img src="<?php echo htmlspecialchars($__cbThumbs[1], ENT_QUOTES, 'UTF-8'); ?>" alt="" width="200" height="200" loading="eager" decoding="async">
                                <?php elseif ($__cbMainImg !== ''): ?>
                                    <img src="<?php echo htmlspecialchars($__cbMainImg, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars((string)$__cb['name'], ENT_QUOTES, 'UTF-8'); ?>" width="400" height="400" loading="eager" decoding="async">
                                <?php else: ?>
                                    <div class="combo-img-placeholder" aria-hidden="true">🎁</div>
                                <?php endif; ?>
                                <span class="card-qty-pill" aria-hidden="true"></span>
                            </div>

                            <div class="card-info-col">
                                <?php if (trim((string)($__cb['badge_text'] ?? '')) !== ''): ?>
                                    <span class="combo-custom-badge"><?php echo htmlspecialchars((string)$__cb['badge_text'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php endif; ?>
                                <div class="item-title-row">
                                    <<?php echo $item_heading_tag; ?>><?php echo htmlspecialchars((string)$__cb['name'], ENT_QUOTES, 'UTF-8'); ?></<?php echo $item_heading_tag; ?>>
                                </div>
                                <?php if (trim((string)($__cb['description'] ?? '')) !== ''): ?>
                                    <p class="item-desc"><?php echo htmlspecialchars((string)$__cb['description'], ENT_QUOTES, 'UTF-8'); ?></p>
                                <?php endif; ?>
                                <?php if (!empty($__cb['components'])): ?>
                                    <ul class="combo-items-list" aria-label="Productos incluidos">
                                        <?php foreach ($__cb['components'] as $__comp): ?>
                                            <li>
                                                <strong><?php echo (int)$__comp['qty']; ?>×</strong>
                                                <?php echo htmlspecialchars((string)$__comp['name'], ENT_QUOTES, 'UTF-8'); ?>
                                                <?php if (!empty($__comp['is_choice'])): ?>
                                                    <span class="combo-choice-tag">a elección</span>
                                                <?php endif; ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="price-container" onclick="event.stopPropagation()">
                            <div class="price-block combo-price-block">
                                <div class="combo-price-row">
                                    <?php if ($__cbSave > 0): ?>
                                        <del class="combo-price-old">$<?php echo fmtArs($__cb['original_price']); ?></del>
                                    <?php endif; ?>
                                    <p class="price-main combo-price-final"><?php if ($__cbPriceVar): ?><span class="combo-from-label">Desde </span><?php endif; ?>$<?php echo fmtArs($__cb['combo_price']); ?></p>
                                </div>
                                <?php if ($__cbSave > 0): ?>
                                    <span class="combo-savings-pill">Ahorrás <?php echo $__cbPriceVar ? 'desde ' : ''; ?>$<?php echo fmtArs($__cbSave); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="card-cta-group">
                                <?php if (!$__cbHasChoices): ?>
                                    <div class="card-stepper" data-stepper-for="<?php echo htmlspecialchars($__cbItemK, ENT_QUOTES, 'UTF-8'); ?>">
                                        <button type="button" class="card-step-btn" onclick="event.stopPropagation(); decrementComboCard(<?php echo $__cbId; ?>)" aria-label="Quitar un combo">−</button>
                                        <span class="card-step-qty">0</span>
                                        <button type="button" class="card-step-btn" onclick="event.stopPropagation(); addComboToCart(<?php echo $__cbId; ?>)" aria-label="Agregar otro combo">+</button>
                                    </div>
                                    <button type="button" class="card-add-btn combo-add-btn" onclick="event.stopPropagation(); addComboToCart(<?php echo $__cbId; ?>)">+ Agregar combo</button>
                                <?php else: ?>
                                    <button type="button" class="card-add-btn combo-add-btn is-choose" onclick="event.stopPropagation(); openComboChoiceModal(<?php echo $__cbId; ?>)">Elegir combo</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
                </div>
                <?php if ($__cb_cnt > 1): ?>
                    <button type="button" class="combos-nav-btn combos-nav-btn--next" aria-label="Ver más combos" data-combos-dir="1">›</button>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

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
