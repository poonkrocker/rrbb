<?php
/**
 * _item_card.php — Tarjeta unificada de producto de la CARTA (mobile horizontal,
 *                  desktop grilla, CTA explícito + Agregar, stepper vivo en carrito,
 *                  variantes, vegana, extras y carta secreta).
 */

if (!function_exists('fmtArs')) {
    function fmtArs($amount): string {
        $n = round((float)$amount, 2);
        return (floor($n) == $n)
            ? number_format($n, 0, ',', '.')
            : number_format($n, 2, ',', '.');
    }
}

$item_variants      = (isset($variants_by_item) && !empty($variants_by_item[$item['id']]))
    ? $variants_by_item[$item['id']]
    : [];
$has_variants       = !empty($item_variants);
$variant_count      = count($item_variants);
$variant_min        = $has_variants ? min(array_column($item_variants, 'price')) : null;
$variants_use_modal = $variant_count > 3;

$enable_extras     = $enable_extras ?? true;
$cat_name_lower    = mb_strtolower((string)($category['name'] ?? ''), 'UTF-8');
$is_pizza_category = (strpos($cat_name_lower, 'pizza') !== false || strpos($cat_name_lower, 'secreta') !== false);

$item_extras = [];
if ($enable_extras && $is_pizza_category && !$variants_use_modal && !empty($available_extras)) {
    $__exMap  = (isset($excluded_extras_by_item) && is_array($excluded_extras_by_item)) ? $excluded_extras_by_item : [];
    $__exRule = $__exMap[(int)$item['id']] ?? null;
    if ($__exRule === null) {
        $item_extras = $available_extras;
    } elseif (empty($__exRule['all'])) {
        $__exIds = is_array($__exRule['ids'] ?? null) ? $__exRule['ids'] : [];
        foreach ($available_extras as $__ext) {
            if (empty($__exIds[(int)$__ext['id']])) {
                $item_extras[] = $__ext;
            }
        }
    }
}
$show_extras = !empty($item_extras);

$badge_text = '';
if (!empty($item['is_weekly_special'])) {
    $badge_text = trim((string)($item['weekly_special_text'] ?? '')) ?: '¡Destacado!';
} elseif (!empty($item['is_secret_menu'])) {
    $badge_text = '¡Carta Secreta!';
}
$__badge_norm = mb_strtolower($badge_text, 'UTF-8');
$is_pizza_semana_ribbon = ($badge_text !== '' && strpos($__badge_norm, 'pizza de la semana') !== false);

require_once __DIR__ . '/_seo_helpers.php';
require_once __DIR__ . '/_pricing_helpers.php';

$item_discount      = rrbbGetItemDiscountSummary($item, $item_variants);
$item_base_cmp_meta = rrbbComputeDiscountMeta((float)($item['price'] ?? 0), $item['compare_at_price'] ?? null);
$item_base_compare  = $item_base_cmp_meta['has_discount'] ? $item_base_cmp_meta['compare_at_price'] : null;

$__item_htag = (isset($item_heading_tag) && in_array($item_heading_tag, ['h2', 'h3', 'h4'], true))
    ? $item_heading_tag
    : 'h3';

$__img_meta = rrbbBuildImageSrcset((string)($item['image_url'] ?? ''));
$imgUrl     = $__img_meta['src'];
$imgAlt     = rrbbBuildItemAlt($item, (string)($category['name'] ?? ''));
$itemAnchor = 'plato-' . rrbbSlugify((string)($item['name'] ?? ''), 'item') . '-' . (int)$item['id'];
$__is_eager = (isset($__carta_card_idx) && $__carta_card_idx < 2 && empty($item['is_secret_menu']));
$__has_vegan = !empty($item['has_vegan_option']);
$__is_featured = !empty($item['is_weekly_special']);
$__ribbon_txt = (string)($item_discount['ribbon_text'] ?? '');
?>
<article id="<?php echo htmlspecialchars($itemAnchor, ENT_QUOTES, 'UTF-8'); ?>"
         class="pizza-item <?php echo !empty($item['is_secret_menu']) ? 'secret-item' : ''; ?> <?php echo $has_variants ? 'has-variants' : ''; ?> <?php echo $is_pizza_semana_ribbon ? 'is-pizza-semana' : ''; ?> <?php echo $__has_vegan ? 'has-vegan' : ''; ?>"
         data-item-id="<?php echo (int)$item['id']; ?>"
         data-item-name="<?php echo htmlspecialchars((string)$item['name'], ENT_QUOTES, 'UTF-8'); ?>"
         data-item-price="<?php echo (float)$item['price']; ?>"
         data-item-compare-price="<?php echo $item_base_compare !== null ? (float)$item_base_compare : ''; ?>"
         data-has-vegan="<?php echo $__has_vegan ? 'true' : 'false'; ?>"
         data-is-featured="<?php echo $__is_featured ? 'true' : 'false'; ?>"
         data-has-variants="<?php echo $has_variants ? 'true' : 'false'; ?>"
         data-variants-modal="<?php echo $variants_use_modal ? 'true' : 'false'; ?>"
         <?php if ($has_variants && $variants_use_modal): ?>
             onclick="openVariantModal(this.dataset.itemId)"
         <?php else: ?>
             onclick="addCardItemToCart(this, false)"
         <?php endif; ?>>

    <div class="added-toast" aria-live="polite">✓ Agregado</div>

    <div class="card-main-row">
        <div class="img-wrapper">
            <?php if ($badge_text !== '' && !$is_pizza_semana_ribbon): ?>
                <span class="weekly-special-label"><?php echo htmlspecialchars($badge_text, ENT_QUOTES, 'UTF-8'); ?></span>
            <?php endif; ?>
            <?php if ($__ribbon_txt !== '' || ($has_variants && !$variants_use_modal)): ?>
                <span class="item-discount-ribbon"<?php echo $__ribbon_txt === '' ? ' hidden' : ''; ?>><?php echo htmlspecialchars($__ribbon_txt, ENT_QUOTES, 'UTF-8'); ?></span>
            <?php endif; ?>
            <img src="<?php echo htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8'); ?>"
                 <?php if ($__img_meta['srcset'] !== ''): ?>
                 srcset="<?php echo htmlspecialchars($__img_meta['srcset'], ENT_QUOTES, 'UTF-8'); ?>"
                 sizes="<?php echo htmlspecialchars($__img_meta['sizes'], ENT_QUOTES, 'UTF-8'); ?>"
                 <?php endif; ?>
                 alt="<?php echo htmlspecialchars($imgAlt, ENT_QUOTES, 'UTF-8'); ?>"
                 width="400"
                 height="400"
                 loading="<?php echo $__is_eager ? 'eager' : 'lazy'; ?>"
                 decoding="async">
            <span class="card-qty-pill" aria-hidden="true"></span>
        </div>

        <div class="card-info-col">
            <?php if ($is_pizza_semana_ribbon): ?>
                <div class="pizza-semana-ribbon">
                    <span class="psr-star" aria-hidden="true">★</span>
                    <span><?php echo htmlspecialchars($badge_text, ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="psr-star" aria-hidden="true">★</span>
                </div>
            <?php endif; ?>
            <div class="item-title-row">
                <<?php echo $__item_htag; ?>><?php echo htmlspecialchars((string)$item['name'], ENT_QUOTES, 'UTF-8'); ?></<?php echo $__item_htag; ?>>
            </div>
            <?php if (trim((string)($item['description'] ?? '')) !== ''): ?>
                <p class="item-desc"><?php echo nl2br(htmlspecialchars((string)$item['description'], ENT_QUOTES, 'UTF-8')); ?></p>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($has_variants && !$variants_use_modal): ?>
        <?php
            $__default     = $item_variants[0];
            $__defaultCmp  = rrbbResolveVariantComparePrice($__default, $item, $item_variants);
            $__defaultMeta = rrbbComputeDiscountMeta((float)$__default['price'], $__defaultCmp);
            $__variants_json = htmlspecialchars((string)json_encode($item_variants, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
        ?>
        <div class="card-body-extras variant-picker" data-variants="<?php echo $__variants_json; ?>" onclick="event.stopPropagation()">
            <div class="variant-pills">
                <?php foreach ($item_variants as $vi => $v):
                    $__vCmp = rrbbResolveVariantComparePrice($v, $item, $item_variants);
                ?>
                    <button type="button"
                            class="variant-pill <?php echo $vi === 0 ? 'active' : ''; ?>"
                            data-variant-id="<?php echo (int)$v['id']; ?>"
                            data-variant-name="<?php echo htmlspecialchars((string)$v['name'], ENT_QUOTES, 'UTF-8'); ?>"
                            data-variant-price="<?php echo (float)$v['price']; ?>"
                            data-variant-compare-price="<?php echo $__vCmp !== null ? (float)$__vCmp : ''; ?>"
                            data-variant-desc="<?php echo htmlspecialchars((string)($v['description'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                            onclick="event.stopPropagation(); selectVariant(this);">
                        <?php echo htmlspecialchars((string)$v['name'], ENT_QUOTES, 'UTF-8'); ?>
                    </button>
                <?php endforeach; ?>
            </div>
            <p class="variant-desc"><?php echo htmlspecialchars((string)($__default['description'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
            <?php if ($show_extras): ?>
                <div class="pizza-extras-container" onclick="event.stopPropagation()">
                    <span class="extras-label">Sumale a tu pizza:</span>
                    <div class="extras-pills">
                        <?php foreach ($item_extras as $extra): ?>
                            <button type="button"
                                    class="extra-pill"
                                    data-extra-id="<?php echo (int)$extra['id']; ?>"
                                    data-extra-name="<?php echo htmlspecialchars((string)$extra['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-extra-price="<?php echo (float)$extra['price']; ?>"
                                    onclick="toggleItemExtra(this, event)">
                                <span class="extra-plus">+</span> <?php echo htmlspecialchars((string)$extra['name'], ENT_QUOTES, 'UTF-8'); ?>
                                <span class="extra-price-tag">(+$<?php echo fmtArs($extra['price']); ?>)</span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <div class="price-container" onclick="event.stopPropagation()">
            <div class="price-block">
                <div class="price-row-promo">
                    <del class="price-compare"<?php echo !$__defaultMeta['has_discount'] ? ' hidden' : ''; ?>><span class="visually-hidden">Antes </span>$<span class="item-compare-price"><?php echo $__defaultMeta['has_discount'] ? fmtArs($__defaultMeta['compare_at_price']) : ''; ?></span></del>
                    <p class="price-main<?php echo $__defaultMeta['has_discount'] ? ' is-sale-price' : ''; ?>">$<span class="item-price variant-current-price" data-price="<?php echo (float)$__default['price']; ?>"><?php echo fmtArs($__default['price']); ?></span></p>
                </div>
            </div>
            <div class="card-cta-group">
                <button type="button" class="card-add-btn" onclick="event.stopPropagation(); addCardItemToCart(this.closest('.pizza-item'), false)">+ Agregar</button>
                <?php if ($__has_vegan): ?>
                    <button type="button" class="vegan-badge-btn card-vegan-btn" onclick="event.stopPropagation(); addCardItemToCart(this.closest('.pizza-item'), true)" title="Pedir en versión vegana">🌿 Vegana</button>
                <?php endif; ?>
            </div>
        </div>

    <?php elseif ($has_variants && $variants_use_modal):
        $__modalHasCmp = ($item_discount['compare_at_price'] !== null && $item_discount['compare_at_price'] > $variant_min);
    ?>
        <div class="price-container variant-price-container" onclick="event.stopPropagation()">
            <div class="price-block">
                <div class="price-row-promo">
                    <?php if ($__modalHasCmp): ?>
                        <del class="price-compare"><span class="visually-hidden">Antes </span>$<span class="item-compare-price"><?php echo fmtArs($item_discount['compare_at_price']); ?></span></del>
                    <?php endif; ?>
                    <p class="variant-from<?php echo $__modalHasCmp ? ' is-sale-price' : ''; ?>">Desde $<span class="item-price" data-price="<?php echo (float)$variant_min; ?>"><?php echo fmtArs($variant_min); ?></span></p>
                </div>
                <span class="variant-hint"><?php echo (int)$variant_count; ?> opciones disponibles</span>
            </div>
            <div class="card-cta-group">
                <button type="button" class="card-add-btn is-choose" onclick="event.stopPropagation(); openVariantModal(this.closest('.pizza-item').dataset.itemId)">Elegir</button>
                <?php if ($__has_vegan): ?>
                    <button type="button" class="vegan-badge-btn card-vegan-btn" onclick="event.stopPropagation(); openVariantModal(this.closest('.pizza-item').dataset.itemId, true)" title="Elegir variante en versión vegana">🌿 Vegana</button>
                <?php endif; ?>
            </div>
        </div>

    <?php else: ?>
        <?php if ($show_extras): ?>
            <div class="card-body-extras" onclick="event.stopPropagation()">
                <div class="pizza-extras-container">
                    <span class="extras-label">Sumale a tu pizza:</span>
                    <div class="extras-pills">
                        <?php foreach ($item_extras as $extra): ?>
                            <button type="button"
                                    class="extra-pill"
                                    data-extra-id="<?php echo (int)$extra['id']; ?>"
                                    data-extra-name="<?php echo htmlspecialchars((string)$extra['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-extra-price="<?php echo (float)$extra['price']; ?>"
                                    onclick="toggleItemExtra(this, event)">
                                <span class="extra-plus">+</span> <?php echo htmlspecialchars((string)$extra['name'], ENT_QUOTES, 'UTF-8'); ?>
                                <span class="extra-price-tag">(+$<?php echo fmtArs($extra['price']); ?>)</span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        <div class="price-container" onclick="event.stopPropagation()">
            <div class="price-block">
                <div class="price-row-promo">
                    <del class="price-compare"<?php echo !$item_discount['has_discount'] ? ' hidden' : ''; ?>><span class="visually-hidden">Antes </span>$<span class="item-compare-price"><?php echo $item_discount['has_discount'] ? fmtArs($item_discount['compare_at_price']) : ''; ?></span></del>
                    <p class="price-main<?php echo $item_discount['has_discount'] ? ' is-sale-price' : ''; ?>">$<span class="item-price" data-price="<?php echo (float)$item['price']; ?>"><?php echo fmtArs($item['price']); ?></span></p>
                </div>
            </div>
            <div class="card-cta-group">
                <div class="card-stepper" data-stepper-for="<?php echo (int)$item['id']; ?>">
                    <button type="button" class="card-step-btn" onclick="event.stopPropagation(); decrementCardItem(this.closest('.pizza-item'))" aria-label="Quitar una unidad">−</button>
                    <span class="card-step-qty">0</span>
                    <button type="button" class="card-step-btn" onclick="event.stopPropagation(); addCardItemToCart(this.closest('.pizza-item'), false)" aria-label="Agregar otra unidad">+</button>
                </div>
                <button type="button" class="card-add-btn" onclick="event.stopPropagation(); addCardItemToCart(this.closest('.pizza-item'), false)">+ Agregar</button>
                <?php if ($__has_vegan): ?>
                    <button type="button" class="vegan-badge-btn card-vegan-btn" onclick="event.stopPropagation(); addCardItemToCart(this.closest('.pizza-item'), true)" title="Pedir en versión vegana">🌿 Vegana</button>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</article>
