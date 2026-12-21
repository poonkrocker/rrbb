<?php
/**
 * _home_carta_resumen.php — Carta resumida editorial para el Home (index.php).
 *
 * Muestra únicamente:
 *   1) Pizza de la semana (is_weekly_special = 1 cuyo texto no sea "¡Nuevo!")
 *   2) Clásicas de la casa (por ID dentro de la categoría Pizzas, según HOME_FEATURED_IDS)
 *   3) Novedades (hasta 3 ítems marcados "¡Nuevo!", sin repetir)
 *   + CTA principal y chips de categorías hacia CARTA_URL.
 *
 * Sin carrito, sin botón de agregar y sin modales: cada tarjeta lleva a la carta completa.
 */

// IDs de las pizzas insignia dentro de la categoría Pizzas (en orden de aparición).
// Editá esta lista si algún ID cambia en editor.php:
// 4 = Margherita, 6 = Genovesa, 10 = Especial, 12 = Pucheta, 11 = Arrabbiata
if (!defined('HOME_FEATURED_IDS')) {
    define('HOME_FEATURED_IDS', [4, 6, 10, 12, 11]);
}

require_once __DIR__ . '/_seo_helpers.php';
require_once __DIR__ . '/_pricing_helpers.php';

$__carta_url   = defined('CARTA_URL') ? CARTA_URL : 'https://carta.arrabbiata.com.ar/';
$__categories  = isset($categories) && is_array($categories) ? $categories : [];
$__by_cat      = isset($items_by_category) && is_array($items_by_category) ? $items_by_category : [];
$__secret_cats = isset($secret_category_ids) && is_array($secret_category_ids) ? $secret_category_ids : [];
$__variants    = isset($variants_by_item) && is_array($variants_by_item) ? $variants_by_item : [];

// 1. Generar anclas de categoría con la misma regla exacta que _carta_menu.php
$__cat_anchors   = [];
$__cat_names     = [];
$__used_slugs    = [];
$__pizza_cat_ids = [];
$__visible_cats  = [];

foreach ($__categories as $__cat) {
    $__cid   = (int)$__cat['id'];
    $__cname = (string)($__cat['name'] ?? '');
    $__base  = 'cat-' . rrbbSlugify($__cname, 'categoria-' . $__cid);
    if (isset($__used_slugs[$__base])) {
        $__base .= '-' . $__cid;
    }
    $__used_slugs[$__base] = true;
    $__cat_anchors[$__cid] = $__base;
    $__cat_names[$__cid]   = $__cname;

    if (!empty($__secret_cats[$__cid])) continue;

    $__public_items = array_values(array_filter(
        $__by_cat[$__cid] ?? [],
        static fn(array $it): bool => empty($it['is_secret_menu'])
    ));
    if (empty($__public_items)) continue;

    $__visible_cats[] = [
        'id'     => $__cid,
        'name'   => $__cname,
        'anchor' => $__base,
        'slug'   => rrbbSlugify($__cname, 'cat-' . $__cid),
        'items'  => $__public_items,
    ];

    $__cname_low = mb_strtolower(trim($__cname), 'UTF-8');
    if ($__cname_low === 'pizzas' || strpos($__cname_low, 'pizza') !== false) {
        $__pizza_cat_ids[$__cid] = true;
    }
}

$__is_new_label = static function (string $txt): bool {
    return (bool)preg_match('/\bnuev[oa]s?\b/iu', $txt);
};

$__shown_ids     = [];
$__weekly_items  = [];
$__featured_list = [];
$__new_items     = [];

// 2. Bloque 1 — Pizza de la semana (is_weekly_special = 1 cuyo texto NO es "¡Nuevo!")
foreach ($__visible_cats as $__vc) {
    foreach ($__vc['items'] as $__it) {
        $__iid = (int)$__it['id'];
        if (empty($__it['is_weekly_special'])) continue;
        $__wtxt = trim((string)($__it['weekly_special_text'] ?? ''));
        if ($__wtxt !== '' && $__is_new_label($__wtxt)) continue;
        $__weekly_items[] = [
            'item'      => $__it,
            'cat_name'  => $__vc['name'],
            'anchor'    => $__vc['anchor'],
            'badge'     => $__wtxt !== '' ? $__wtxt : '¡Destacado!',
            'group_key' => 'semana',
        ];
        $__shown_ids[$__iid] = true;
    }
}

// 3. Bloque 2 — Pizzas insignia por ID dentro de la categoría Pizzas (en orden HOME_FEATURED_IDS)
$__pizza_by_id = [];
foreach ($__visible_cats as $__vc) {
    if (empty($__pizza_cat_ids[$__vc['id']])) continue;
    foreach ($__vc['items'] as $__it) {
        $__pizza_by_id[(int)$__it['id']] = [
            'item'     => $__it,
            'cat_name' => $__vc['name'],
            'anchor'   => $__vc['anchor'],
        ];
    }
}
$__carta_cfg      = (isset($home_cfg) && is_array($home_cfg) && is_array($home_cfg['carta'] ?? null)) ? $home_cfg['carta'] : [];
$__featured_ids   = (isset($__carta_cfg['featured_ids']) && is_array($__carta_cfg['featured_ids'])) ? $__carta_cfg['featured_ids'] : HOME_FEATURED_IDS;
$__new_limit      = isset($__carta_cfg['new_limit']) ? max(0, min(6, (int)$__carta_cfg['new_limit'])) : 3;
$__sec_title      = trim((string)($__carta_cfg['title'] ?? '')) ?: 'Nuestra Carta';
$__sec_subtitle   = trim((string)($__carta_cfg['subtitle'] ?? '')) ?: 'Un adelanto de lo que sale del horno. Armá tu pedido en la carta completa.';
$__weekly_title   = trim((string)($__carta_cfg['weekly_title'] ?? '')) ?: 'Pizza de la semana';
$__featured_title = trim((string)($__carta_cfg['featured_title'] ?? '')) ?: 'Clásicas de la casa';
$__new_title      = trim((string)($__carta_cfg['new_title'] ?? '')) ?: 'Novedades';
$__cta_text       = trim((string)($__carta_cfg['cta_text'] ?? '')) ?: 'Ver la carta completa y pedir';
$__show_chips     = array_key_exists('show_category_chips', $__carta_cfg) ? (bool)$__carta_cfg['show_category_chips'] : true;

foreach ($__featured_ids as $__fid) {
    $__fid = (int)$__fid;
    if (isset($__shown_ids[$__fid])) continue;
    if (!isset($__pizza_by_id[$__fid])) continue;
    $__entry = $__pizza_by_id[$__fid];
    $__featured_list[] = [
        'item'      => $__entry['item'],
        'cat_name'  => $__entry['cat_name'],
        'anchor'    => $__entry['anchor'],
        'badge'     => '',
        'group_key' => 'insignia',
    ];
    $__shown_ids[$__fid] = true;
}

// 4. Bloque 3 — Novedades (ítems marcados "¡Nuevo!", máx. configurable, sin repetir ni carta secreta)
if ($__new_limit > 0) {
    foreach ($__visible_cats as $__vc) {
        foreach ($__vc['items'] as $__it) {
            if (count($__new_items) >= $__new_limit) break 2;
            $__iid = (int)$__it['id'];
            if (isset($__shown_ids[$__iid])) continue;
            if (empty($__it['is_weekly_special'])) continue;
            $__wtxt = trim((string)($__it['weekly_special_text'] ?? ''));
            if ($__wtxt === '' || !$__is_new_label($__wtxt)) continue;
            $__new_items[] = [
                'item'      => $__it,
                'cat_name'  => $__vc['name'],
                'anchor'    => $__vc['anchor'],
                'badge'     => $__wtxt,
                'group_key' => 'novedades',
            ];
            $__shown_ids[$__iid] = true;
        }
    }
}

$__render_home_card = static function (array $entry) use ($__carta_url, $__variants): void {
    $it       = $entry['item'];
    $iid      = (int)$it['id'];
    $catName  = (string)$entry['cat_name'];
    $href     = $__carta_url . '#' . $entry['anchor'];
    $badge    = (string)$entry['badge'];

    // Replicar normalización de _item_card.php (cálculo local de dimensiones en caché estático)
    $imgMeta  = rrbbBuildImageSrcset((string)($it['image_url'] ?? ''));
    $imgUrl   = $imgMeta['src'];
    $imgDims  = ($imgUrl !== '') ? rrbbGetLocalImageDimensions($imgUrl) : null;
    $imgW     = $imgDims ? (int)$imgDims['width'] : 640;
    $imgH     = $imgDims ? (int)$imgDims['height'] : 480;
    $imgAlt   = rrbbBuildItemAlt($it, $catName);

    $itemVars = !empty($__variants[$iid]) ? $__variants[$iid] : [];
    $hasVars  = !empty($itemVars);
    $minPrice = $hasVars ? min(array_column($itemVars, 'price')) : (float)$it['price'];
    $priceTxt = ($hasVars ? 'Desde $' : '$') . fmtArs($minPrice);
    $disc     = rrbbGetItemDiscountSummary($it, $itemVars);
    $hasDisc  = !empty($disc['has_discount']) && $disc['compare_at_price'] !== null && (float)$disc['compare_at_price'] > $minPrice;
    $ribbon   = (string)($disc['ribbon_text'] ?? '');
    $desc     = trim((string)($it['description'] ?? ''));
    $ctaAttr  = 'pedir-' . (string)($entry['group_key'] ?? 'resumen');
    ?>
    <a class="home-card"
       href="<?php echo htmlspecialchars($href, ENT_QUOTES, 'UTF-8'); ?>"
       data-cta="<?php echo htmlspecialchars($ctaAttr, ENT_QUOTES, 'UTF-8'); ?>">
        <div class="home-card-media">
            <?php if ($ribbon !== ''): ?>
                <span class="home-card-discount-ribbon"><?php echo htmlspecialchars($ribbon, ENT_QUOTES, 'UTF-8'); ?></span>
            <?php endif; ?>
            <?php if ($badge !== ''): ?>
                <span class="home-card-badge"><?php echo htmlspecialchars($badge, ENT_QUOTES, 'UTF-8'); ?></span>
            <?php endif; ?>
            <?php if ($imgUrl !== ''): ?>
                <img src="<?php echo htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8'); ?>"
                     <?php if ($imgMeta['srcset'] !== ''): ?>
                     srcset="<?php echo htmlspecialchars($imgMeta['srcset'], ENT_QUOTES, 'UTF-8'); ?>"
                     sizes="(max-width: 640px) 78vw, (max-width: 1024px) 33vw, 260px"
                     <?php endif; ?>
                     alt="<?php echo htmlspecialchars($imgAlt, ENT_QUOTES, 'UTF-8'); ?>"
                     width="<?php echo $imgW; ?>"
                     height="<?php echo $imgH; ?>"
                     loading="lazy"
                     decoding="async"
                     fetchpriority="low">
            <?php endif; ?>
        </div>
        <div class="home-card-body">
            <h3 class="home-card-title"><?php echo htmlspecialchars((string)$it['name'], ENT_QUOTES, 'UTF-8'); ?></h3>
            <?php if ($desc !== ''): ?>
                <p class="home-card-desc"><?php echo htmlspecialchars($desc, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <div class="home-card-foot">
                <div class="home-card-price-wrap">
                    <?php if ($hasDisc): ?>
                        <del class="home-card-price-old"><span class="visually-hidden">Antes </span>$<?php echo fmtArs($disc['compare_at_price']); ?></del>
                    <?php endif; ?>
                    <span class="home-card-price<?php echo $hasDisc ? ' is-sale' : ''; ?>"><?php echo htmlspecialchars($priceTxt, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <?php if (!empty($it['has_vegan_option'])): ?>
                    <span class="home-card-vegan">🌿 Vegana</span>
                <?php endif; ?>
            </div>
        </div>
    </a>
    <?php
};
?>
<div class="home-wrap home-carta-wrap">
    <div class="home-section-head">
        <h2 class="home-section-title"><?php echo htmlspecialchars($__sec_title, ENT_QUOTES, 'UTF-8'); ?></h2>
        <p class="home-section-sub"><?php echo htmlspecialchars($__sec_subtitle, ENT_QUOTES, 'UTF-8'); ?></p>
    </div>

    <?php if (!empty($__weekly_items)): ?>
        <div class="home-carta-group">
            <p class="home-subhead"><?php echo htmlspecialchars($__weekly_title, ENT_QUOTES, 'UTF-8'); ?></p>
            <div class="home-cards-track home-cards-track--featured" role="region" aria-label="<?php echo htmlspecialchars($__weekly_title, ENT_QUOTES, 'UTF-8'); ?>">
                <?php foreach ($__weekly_items as $__e) { $__render_home_card($__e); } ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($__featured_list)): ?>
        <div class="home-carta-group">
            <p class="home-subhead"><?php echo htmlspecialchars($__featured_title, ENT_QUOTES, 'UTF-8'); ?></p>
            <div class="home-cards-track" role="region" aria-label="<?php echo htmlspecialchars($__featured_title, ENT_QUOTES, 'UTF-8'); ?>">
                <?php foreach ($__featured_list as $__e) { $__render_home_card($__e); } ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($__new_items)): ?>
        <div class="home-carta-group">
            <p class="home-subhead"><?php echo htmlspecialchars($__new_title, ENT_QUOTES, 'UTF-8'); ?></p>
            <div class="home-cards-track" role="region" aria-label="<?php echo htmlspecialchars($__new_title, ENT_QUOTES, 'UTF-8'); ?>">
                <?php foreach ($__new_items as $__e) { $__render_home_card($__e); } ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="home-carta-footer">
        <a class="home-btn home-btn-primary home-btn-lg"
           href="<?php echo htmlspecialchars($__carta_url, ENT_QUOTES, 'UTF-8'); ?>"
           data-cta="pedir-resumen-cta">
            <?php echo htmlspecialchars($__cta_text, ENT_QUOTES, 'UTF-8'); ?>
        </a>

        <?php if ($__show_chips && !empty($__visible_cats)): ?>
            <div class="home-cat-chips" role="navigation" aria-label="Ir a categorías de la carta">
                <?php foreach ($__visible_cats as $__vc): ?>
                    <a class="home-chip"
                       href="<?php echo htmlspecialchars($__carta_url . '#' . $__vc['anchor'], ENT_QUOTES, 'UTF-8'); ?>"
                       data-cta="pedir-chip-<?php echo htmlspecialchars($__vc['slug'], ENT_QUOTES, 'UTF-8'); ?>">
                        <?php echo htmlspecialchars($__vc['name'], ENT_QUOTES, 'UTF-8'); ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
