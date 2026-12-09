<?php
/**
 * _store_section.php — Marcado de la sección TIENDA (grid de productos).
 *
 * Compartido por tienda.php (página propia) e index.php (sección integrada).
 * Editá una vez, cambia en los dos lados.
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
?>
<<?php echo $__store_main_htag; ?>>Tienda</<?php echo $__store_main_htag; ?>>

<?php if ($__has_multi_cats): ?>
<nav class="category-submenu" aria-label="Categorías de la tienda">
    <ul>
        <?php foreach ($store_categories as $category): ?>
            <?php
            $__scid = (int)$category['id'];
            $__sAnchor = $__store_cat_anchors[$__scid];
            if (count($store_items_by_cat[$__scid] ?? []) > 0):
            ?>
                <li>
                    <a href="#<?php echo htmlspecialchars($__sAnchor, ENT_QUOTES, 'UTF-8'); ?>"
                       onclick="scrollToCategory('<?php echo htmlspecialchars($__sAnchor, ENT_QUOTES, 'UTF-8'); ?>', event)"
                       aria-label="Navegar a la categoría <?php echo htmlspecialchars((string)$category['name'], ENT_QUOTES, 'UTF-8'); ?>">
                       <?php echo htmlspecialchars((string)$category['name'], ENT_QUOTES, 'UTF-8'); ?>
                    </a>
                </li>
            <?php endif; ?>
        <?php endforeach; ?>
    </ul>
</nav>
<?php endif; ?>

<?php if ($store_total_items === 0): ?>
    <div class="store-empty-note">
        Todavía no hay productos en la tienda.<br>
        <strong>Volvé pronto</strong> para ver las novedades.
    </div>
<?php endif; ?>

<?php foreach ($store_categories as $category): ?>
    <?php
    $__scid    = (int)$category['id'];
    $items     = $store_items_by_cat[$__scid] ?? [];
    $__sAnchor = $__store_cat_anchors[$__scid];
    if (count($items) > 0):
    ?>
        <div id="<?php echo htmlspecialchars($__sAnchor, ENT_QUOTES, 'UTF-8'); ?>" class="category-section">
            <?php if ($__has_multi_cats): ?>
                <<?php echo $__store_cat_htag; ?> class="menu-category"><?php echo htmlspecialchars((string)$category['name'], ENT_QUOTES, 'UTF-8'); ?></<?php echo $__store_cat_htag; ?>>
            <?php endif; ?>
            <div class="pizza-list">
                <?php foreach ($items as $item): ?>
                    <?php include __DIR__ . '/_store_item_card.php'; ?>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
<?php endforeach; ?>
