<?php
/**
 * _carta_menu.php — Renderizado compartido de la Carta (aviso de cerrado/preventa,
 *                   submenú de categorías y grilla de productos).
 *
 * Variables opcionales antes del include:
 *   - $carta_show_brand_header (bool) true en carta/index.php standalone, false en index.php
 */
require_once __DIR__ . '/_seo_helpers.php';
$__show_header      = !empty($carta_show_brand_header);
$__main_heading_tag = $__show_header ? 'h1' : 'h2';
$__cat_heading_tag  = $__show_header ? 'h2' : 'h3';
$item_heading_tag   = $__show_header ? 'h3' : 'h4';

$__cat_anchors = [];
$__used_cat_slugs = [];
foreach ($categories as $__c) {
    $__cid  = (int)$__c['id'];
    $__base = 'cat-' . rrbbSlugify((string)$__c['name'], 'categoria-' . $__cid);
    if (isset($__used_cat_slugs[$__base])) {
        $__base .= '-' . $__cid;
    }
    $__used_cat_slugs[$__base] = true;
    $__cat_anchors[$__cid] = $__base;
}
?>
<div class="menu-container">
    <?php if ($__show_header): ?>
        <header class="menu-header">
            <a href="https://arrabbiata.com.ar/"><img class="menu-logo" src="https://arrabbiata.com.ar/Uploads/logoborde.png" alt="Pizzería Arrabbiata — Alberdi, Córdoba" width="340" height="108" fetchpriority="high" decoding="async"></a>
            <div class="menu-header-info">
                <a href="https://maps.app.goo.gl/8QyHubKUr5CT2bC68" target="_blank" rel="noopener">27 de Abril 798</a>
                <span class="sep">·</span>
                <a href="https://wa.me/5493517548030" target="_blank" rel="noopener">3517548030</a>
                <span class="sep">·</span>
                <a href="https://www.instagram.com/arrabbiata.pizza" target="_blank" rel="noopener">@arrabbiata.pizza</a>
            </div>
        </header>
    <?php endif; ?>

    <?php if (!$is_open): ?>
        <div class="closed-notice active"><?php echo $closed_message; ?></div>
    <?php endif; ?>

    <<?php echo $__main_heading_tag; ?>>Nuestra Carta</<?php echo $__main_heading_tag; ?>>

    <nav class="category-submenu" aria-label="Categorías de la carta">
        <ul>
            <?php foreach ($categories as $category): ?>
                <?php
                $cid        = (int)$category['id'];
                $item_count = count($items_by_category[$cid] ?? []);
                $is_sec_cat = !empty($secret_category_ids[$cid]);
                $catAnchor  = $__cat_anchors[$cid];
                if ($item_count > 0):
                ?>
                    <li class="<?php echo $is_sec_cat ? 'secret-link' : ''; ?>">
                        <a href="#<?php echo htmlspecialchars($catAnchor, ENT_QUOTES, 'UTF-8'); ?>"
                           onclick="scrollToCategory('<?php echo htmlspecialchars($catAnchor, ENT_QUOTES, 'UTF-8'); ?>', event)"
                           aria-label="Navegar a la categoría <?php echo htmlspecialchars((string)$category['name'], ENT_QUOTES, 'UTF-8'); ?>">
                           <?php echo htmlspecialchars((string)$category['name'], ENT_QUOTES, 'UTF-8'); ?>
                        </a>
                    </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </nav>

    <?php $__carta_card_idx = 0; ?>
    <?php foreach ($categories as $category): ?>
        <?php
        $cid        = (int)$category['id'];
        $items      = $items_by_category[$cid] ?? [];
        $is_sec_cat = !empty($secret_category_ids[$cid]);
        $catAnchor  = $__cat_anchors[$cid];
        if (count($items) > 0):
        ?>
            <div id="<?php echo htmlspecialchars($catAnchor, ENT_QUOTES, 'UTF-8'); ?>" class="category-section <?php echo $is_sec_cat ? 'secret-category' : ''; ?>">
                <<?php echo $__cat_heading_tag; ?> class="menu-category"><?php echo htmlspecialchars((string)$category['name'], ENT_QUOTES, 'UTF-8'); ?></<?php echo $__cat_heading_tag; ?>>
                <div class="pizza-list">
                    <?php foreach ($items as $item): ?>
                        <?php include __DIR__ . '/_item_card.php'; ?>
                        <?php if (!$is_sec_cat && empty($item['is_secret_menu'])) { $__carta_card_idx++; } ?>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>
</div>

<?php if (!empty($has_any_secret)): ?>
    <img id="secret-image" class="secret-image" src="https://arrabbiata.com.ar/Uploads/csgif.gif" alt="Descubrir Carta Secreta de Arrabbiata" width="120" height="120" loading="lazy" decoding="async" onclick="toggleSecretMode(event)" style="cursor:pointer;">
<?php endif; ?>
