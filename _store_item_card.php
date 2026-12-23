<?php
/**
 * _store_item_card.php — Tarjeta mobile-first de producto de la TIENDA
 *                        (soporte de talles/variantes, stock, badge ×N y stepper vivo).
 *
 * Partial compartido por tienda/index.php e index.php.
 */

if (!function_exists('fmtArs')) {
    function fmtArs($amount): string {
        $n = round((float)$amount, 2);
        return (floor($n) == $n)
            ? number_format($n, 0, ',', '.')
            : number_format($n, 2, ',', '.');
    }
}

$item_variants = (isset($variants_by_item) && !empty($variants_by_item[$item['id']]))
    ? $variants_by_item[$item['id']]
    : [];
$has_variants  = !empty($item_variants);
$soldout       = !$has_variants && ($item['secondary_price'] !== null && (float)$item['secondary_price'] <= 0);
$stock_left    = (!$has_variants && $item['secondary_price'] !== null && (float)$item['secondary_price'] > 0)
    ? (int)$item['secondary_price']
    : null;

require_once __DIR__ . '/_seo_helpers.php';
require_once __DIR__ . '/_pricing_helpers.php';

$store_discount       = rrbbGetItemDiscountSummary($item, $item_variants);
$store_base_cmp_meta  = rrbbComputeDiscountMeta((float)($item['price'] ?? 0), $item['compare_at_price'] ?? null);
$store_base_compare   = $store_base_cmp_meta['has_discount'] ? $store_base_cmp_meta['compare_at_price'] : null;

$__store_htag = (isset($store_item_heading_tag) && in_array($store_item_heading_tag, ['h2', 'h3', 'h4'], true))
    ? $store_item_heading_tag
    : 'h3';

$__img_meta = rrbbBuildImageSrcset((string)($item['image_url'] ?? ''));
$imgUrl     = $__img_meta['src'];
$imgAlt     = rrbbBuildItemAlt($item, (string)($category['name'] ?? 'Tienda'));
$prodAnchor = 'producto-' . rrbbSlugify((string)($item['name'] ?? ''), 'item') . '-' . (int)$item['id'];
$__is_eager = (!empty($store_is_standalone) && isset($__store_card_idx) && $__store_card_idx < 2);

$no_delivery          = !empty($item['no_delivery']);
$has_featured_ribbon  = (!$soldout && !empty($item['is_weekly_special']));
$featured_ribbon_text = $has_featured_ribbon
    ? (trim((string)($item['weekly_special_text'] ?? '')) ?: '¡Destacado!')
    : '';
$__store_ribbon_txt   = !$soldout ? (string)($store_discount['ribbon_text'] ?? '') : '';

$store_product_variants_payload = [];
foreach ($item_variants as $__sv) {
    $__svCmp = rrbbResolveVariantComparePrice($__sv, $item, $item_variants);
    $store_product_variants_payload[] = [
        'id'           => (int)$__sv['id'],
        'name'         => (string)($__sv['name'] ?? ''),
        'description'  => (string)($__sv['description'] ?? ''),
        'price'        => (float)($__sv['price'] ?? 0),
        'comparePrice' => $__svCmp !== null ? (float)$__svCmp : null,
    ];
}
$store_product_payload = [
    'id'           => (int)$item['id'],
    'anchor'       => $prodAnchor,
    'category'     => trim((string)($category['name'] ?? 'Tienda')),
    'name'         => (string)($item['name'] ?? ''),
    'description'  => (string)($item['description'] ?? ''),
    'image'        => $imgUrl,
    'srcset'       => (string)($__img_meta['srcset'] ?? ''),
    'alt'          => $imgAlt,
    'price'        => (float)($item['price'] ?? 0),
    'comparePrice' => $store_base_compare !== null ? (float)$store_base_compare : null,
    'soldout'      => $soldout,
    'stockLeft'    => $stock_left,
    'noDelivery'   => $no_delivery,
    'featuredText' => $has_featured_ribbon ? $featured_ribbon_text : '',
    'variants'     => $store_product_variants_payload,
];
$store_product_json = (string)json_encode($store_product_payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>
<article id="<?php echo htmlspecialchars($prodAnchor, ENT_QUOTES, 'UTF-8'); ?>"
         class="pizza-item store-card <?php echo $soldout ? 'store-soldout' : ''; ?> <?php echo $has_variants ? 'has-variants' : ''; ?> <?php echo $has_featured_ribbon ? 'is-pizza-semana' : ''; ?>"
         data-item-id="<?php echo (int)$item['id']; ?>"
         data-item-name="<?php echo htmlspecialchars((string)$item['name'], ENT_QUOTES, 'UTF-8'); ?>"
         data-item-price="<?php echo (float)$item['price']; ?>"
         data-item-compare-price="<?php echo $store_base_compare !== null ? (float)$store_base_compare : ''; ?>"
         data-item-image="<?php echo htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8'); ?>"
         data-has-variants="<?php echo $has_variants ? 'true' : 'false'; ?>"
         data-no-delivery="<?php echo $no_delivery ? 'true' : 'false'; ?>"
         data-store-product="<?php echo htmlspecialchars($store_product_json, ENT_QUOTES, 'UTF-8'); ?>">

    <div class="added-toast" aria-live="polite">✓ Agregado</div>

    <div class="card-main-row">
        <div class="img-wrapper">
            <?php if ($soldout): ?>
                <span class="store-soldout-label">Agotado</span>
            <?php elseif (!$has_featured_ribbon && $stock_left !== null && $stock_left <= 5): ?>
                <span class="weekly-special-label">¡Últimas <?php echo $stock_left; ?>!</span>
            <?php endif; ?>
            <?php if (!$soldout && ($__store_ribbon_txt !== '' || $has_variants)): ?>
                <span class="item-discount-ribbon"<?php echo $__store_ribbon_txt === '' ? ' hidden' : ''; ?>><?php echo htmlspecialchars($__store_ribbon_txt, ENT_QUOTES, 'UTF-8'); ?></span>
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
            <?php if ($has_featured_ribbon): ?>
                <div class="pizza-semana-ribbon">
                    <span class="psr-star" aria-hidden="true">★</span>
                    <span><?php echo htmlspecialchars($featured_ribbon_text, ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="psr-star" aria-hidden="true">★</span>
                </div>
            <?php endif; ?>
            <<?php echo $__store_htag; ?>><?php echo htmlspecialchars((string)$item['name'], ENT_QUOTES, 'UTF-8'); ?></<?php echo $__store_htag; ?>>
            <?php if (trim((string)($item['description'] ?? '')) !== ''): ?>
                <p class="item-desc"><?php echo nl2br(htmlspecialchars((string)$item['description'], ENT_QUOTES, 'UTF-8')); ?></p>
            <?php endif; ?>
            <?php if ($no_delivery): ?>
                <span class="store-nodelivery-note">🎟️ No requiere retiro ni envío</span>
            <?php endif; ?>
            <?php if ($stock_left !== null && $stock_left <= 5): ?>
                <span class="store-stock-note">Quedan <?php echo $stock_left; ?> en stock</span>
            <?php endif; ?>
            <button type="button"
                    class="store-detail-trigger"
                    onclick="event.stopPropagation(); openStoreProductDetail(this.closest('.store-card'));"
                    aria-label="Ver ficha completa de <?php echo htmlspecialchars((string)$item['name'], ENT_QUOTES, 'UTF-8'); ?>">
                Ver ficha <span aria-hidden="true">→</span>
            </button>
        </div>
    </div>

    <?php if ($has_variants):
        $__default     = $item_variants[0];
        $__defaultCmp  = rrbbResolveVariantComparePrice($__default, $item, $item_variants);
        $__defaultMeta = rrbbComputeDiscountMeta((float)$__default['price'], $__defaultCmp);
    ?>
        <div class="card-body-extras variant-picker store-variant-picker" onclick="event.stopPropagation()">
            <div class="variant-pills">
                <?php foreach ($item_variants as $vi => $v):
                    $__vCmp = rrbbResolveVariantComparePrice($v, $item, $item_variants);
                ?>
                    <button type="button"
                            class="variant-pill store-variant-pill <?php echo $vi === 0 ? 'active' : ''; ?>"
                            data-variant-id="<?php echo (int)$v['id']; ?>"
                            data-variant-name="<?php echo htmlspecialchars((string)$v['name'], ENT_QUOTES, 'UTF-8'); ?>"
                            data-variant-price="<?php echo (float)$v['price']; ?>"
                            data-variant-compare-price="<?php echo $__vCmp !== null ? (float)$__vCmp : ''; ?>"
                            data-variant-desc="<?php echo htmlspecialchars((string)($v['description'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                            onclick="event.stopPropagation(); selectStoreVariant(this);">
                        <?php echo htmlspecialchars((string)$v['name'], ENT_QUOTES, 'UTF-8'); ?>
                    </button>
                <?php endforeach; ?>
            </div>
            <p class="variant-desc"><?php echo htmlspecialchars((string)($__default['description'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
        <div class="price-container">
            <div class="price-block">
                <div class="price-row-promo">
                    <del class="price-compare"<?php echo (!$__defaultMeta['has_discount'] || $soldout) ? ' hidden' : ''; ?>><span class="visually-hidden">Antes </span>$<span class="item-compare-price"><?php echo ($__defaultMeta['has_discount'] && !$soldout) ? fmtArs($__defaultMeta['compare_at_price']) : ''; ?></span></del>
                    <p class="price-main<?php echo ($__defaultMeta['has_discount'] && !$soldout) ? ' is-sale-price' : ''; ?>">$<span class="item-price variant-current-price" data-price="<?php echo (float)$__default['price']; ?>"><?php echo fmtArs($__default['price']); ?></span></p>
                </div>
            </div>
            <div class="card-cta-group">
                <?php if (!$soldout): ?>
                    <button type="button" class="store-add-btn" onclick="event.stopPropagation(); incrementStoreCardItem(this.closest('.store-card'));">+ Agregar</button>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="price-container">
            <div class="price-block">
                <div class="price-row-promo">
                    <del class="price-compare"<?php echo (!$store_discount['has_discount'] || $soldout) ? ' hidden' : ''; ?>><span class="visually-hidden">Antes </span>$<span class="item-compare-price"><?php echo ($store_discount['has_discount'] && !$soldout) ? fmtArs($store_discount['compare_at_price']) : ''; ?></span></del>
                    <p class="price-main<?php echo ($store_discount['has_discount'] && !$soldout) ? ' is-sale-price' : ''; ?>">$<span class="item-price" data-price="<?php echo (float)$item['price']; ?>"><?php echo fmtArs($item['price']); ?></span></p>
                </div>
            </div>
            <div class="card-cta-group">
                <?php if (!$soldout): ?>
                    <div class="card-stepper" data-store-stepper-for="<?php echo (int)$item['id']; ?>" onclick="event.stopPropagation()">
                        <button type="button" class="card-step-btn" onclick="event.stopPropagation(); decrementStoreCardItem(this.closest('.store-card'))" aria-label="Quitar una unidad">−</button>
                        <span class="card-step-qty">0</span>
                        <button type="button" class="card-step-btn" onclick="event.stopPropagation(); incrementStoreCardItem(this.closest('.store-card'))" aria-label="Agregar otra unidad">+</button>
                    </div>
                    <button type="button" class="store-add-btn" onclick="event.stopPropagation(); incrementStoreCardItem(this.closest('.store-card'));">+ Agregar</button>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</article>
