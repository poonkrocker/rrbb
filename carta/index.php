<?php
session_start();
require_once dirname(__DIR__) . '/db_connect.php';
require_once dirname(__DIR__) . '/_carta_data.php';
require_once dirname(__DIR__) . '/_seo_helpers.php';

$opening_hours_schema = buildOpeningHoursSchema($all_hours);
$schema_menu_sections = rrbbBuildMenuSchemaSections(
    $pdo,
    $categories,
    $secret_category_ids,
    $variants_by_item ?? []
);
$local_schema = rrbbBuildRestaurantSchema($opening_hours_schema, $schema_menu_sections);

$breadcrumb_schema = [
    '@context'        => 'https://schema.org',
    '@type'           => 'BreadcrumbList',
    'itemListElement' => [
        [
            '@type'    => 'ListItem',
            'position' => 1,
            'name'     => 'Pizzería Arrabbiata',
            'item'     => 'https://arrabbiata.com.ar/',
        ],
        [
            '@type'    => 'ListItem',
            'position' => 2,
            'name'     => 'Nuestra Carta',
            'item'     => 'https://carta.arrabbiata.com.ar/',
        ],
    ],
];
$json_flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;

$analytics_source            = 'carta';
$track_endpoint              = 'track.php';
$analytics_defer_third_party = true;
?>
<!DOCTYPE html>
<html lang="es-AR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nuestra Carta y Pedidos Online — Pizzería Arrabbiata | Alberdi, Córdoba</title>
    <meta name="description" content="Mirá la carta actualizada de Pizzería Arrabbiata en barrio Alberdi, Córdoba. Pizzas estilo napolitano, opciones veganas, bebidas y postres. Pedí online con retiro en 27 de Abril 798 o envío a domicilio.">
    <link rel="canonical" href="https://carta.arrabbiata.com.ar/">
    <link rel="icon" type="image/png" href="favicon.png"/>
<?php require dirname(__DIR__) . '/_analytics.php'; ?>
    <!-- Open Graph -->
    <meta property="og:type" content="restaurant.menu">
    <meta property="og:locale" content="es_AR">
    <meta property="og:site_name" content="Pizzería Arrabbiata">
    <meta property="og:title" content="Nuestra Carta — Pizzería Arrabbiata (Alberdi, Córdoba)">
    <meta property="og:description" content="Pizzas estilo napolitano con ingredientes locales de Córdoba. Armá tu pedido online para retiro en local o delivery.">
    <meta property="og:url" content="https://carta.arrabbiata.com.ar/">
    <meta property="og:image" content="https://arrabbiata.com.ar/Uploads/Img005.webp">
    <meta property="og:image:alt" content="Carta de pizzas de Pizzería Arrabbiata, Alberdi, Córdoba">
    <!-- Twitter -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Nuestra Carta — Pizzería Arrabbiata (Alberdi, Córdoba)">
    <meta name="twitter:description" content="Pizzas estilo napolitano con ingredientes locales en 27 de Abril 798, Córdoba. Pedí online.">
    <meta name="twitter:image" content="https://arrabbiata.com.ar/Uploads/Img005.webp">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" href="rrbb.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="https://arrabbiata.com.ar/Uploads/logoborde.png" as="image" fetchpriority="high">
    <link rel="stylesheet" href="arrabbiata.css?v=<?php echo (int)(@filemtime(__DIR__ . '/arrabbiata.css') ?: 2); ?>">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap"></noscript>
    <script type="application/ld+json">
<?php echo json_encode($local_schema, $json_flags); ?>
    </script>
    <script type="application/ld+json">
<?php echo json_encode($breadcrumb_schema, $json_flags); ?>
    </script>
    <style>
        @font-face {
            font-family: 'Alberdini';
            src: url('rrbb.woff2') format('woff2'),
                 url('rrbb.woff') format('woff');
            font-weight: normal;
            font-style: normal;
            font-display: swap;
        }
        .section { padding-top: 30px !important; }
        .menu-header {
            text-align: center;
            padding: 12px 16px 14px;
            border-bottom: 2px solid var(--rojo, #c0392b);
            margin-bottom: 5px;
        }
        .menu-header img.menu-logo {
            width: clamp(200px, 75vw, 340px);
            aspect-ratio: 340 / 108;
            height: auto;
            object-fit: contain;
            display: block;
            margin: 0 auto 4px;
        }
        .menu-header-info {
            display: flex;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            gap: 6px 16px;
            font-family: 'DM Sans', sans-serif;
            font-size: 0.75rem;
            color: var(--marron, #222);
        }
        .menu-header-info a { color: inherit; text-decoration: none; white-space: nowrap; }
        .menu-header-info a:hover { text-decoration: underline; }
        .menu-header-info .sep { color: var(--rojo, #c0392b); font-weight: bold; user-select: none; }
    </style>
</head>
<body>
<?php renderAnalyticsBodyNoscript(); ?>
    <section class="section">
        <?php
        $carta_show_brand_header = true;
        include dirname(__DIR__) . '/_carta_menu.php';
        ?>
    </section>

    <?php include dirname(__DIR__) . '/cart_modal.php'; ?>
    <?php include dirname(__DIR__) . '/_variant_modal.php'; ?>

    <footer>
        <div class="footer-content">
            <p>Arrabbiata - La mejor pizza de Alberdi, Córdoba</p>
            <div class="footer-social-icons">
                <a href="https://www.instagram.com/arrabbiata.pizza" target="_blank" rel="noopener" aria-label="Instagram de Pizzería Arrabbiata">
                    <img src="https://arrabbiata.com.ar/ig50.png" alt="Instagram Arrabbiata" width="50" height="50" loading="lazy">
                </a>
                <a href="https://maps.app.goo.gl/8QyHubKUr5CT2bC68" target="_blank" rel="noopener" aria-label="Ubicación en Google Maps">
                    <img src="https://arrabbiata.com.ar/gmaps50.png" alt="Google Maps Arrabbiata" width="50" height="50" loading="lazy">
                </a>
                <a href="https://wa.me/5493517548030?text=Hola%20Arrabbiata%2C%20me%20comunico%20desde%20su%20web%20para%20" target="_blank" rel="noopener" aria-label="WhatsApp de Pizzería Arrabbiata">
                    <img src="https://arrabbiata.com.ar/wp50.png" alt="WhatsApp Arrabbiata" width="50" height="50" loading="lazy">
                </a>
            </div>
        </div>
    </footer>

<?php include dirname(__DIR__) . '/_carta_scripts.php'; ?>
</body>
</html>
