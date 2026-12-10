<?php
session_start();
require_once dirname(__DIR__) . '/db_connect.php';
require_once dirname(__DIR__) . '/_visibility.php';

date_default_timezone_set('America/Argentina/Cordoba');
$current_time = date('H:i:s');
$current_day  = date('l');
$day_map = [
    'Monday'=>'Lunes','Tuesday'=>'Martes','Wednesday'=>'Miércoles','Thursday'=>'Jueves',
    'Friday'=>'Viernes','Saturday'=>'Sábado','Sunday'=>'Domingo',
];
$current_day_es = $day_map[$current_day] ?? 'Lunes';
$is_open = true;

require dirname(__DIR__) . '/_store_data.php';
require_once dirname(__DIR__) . '/_seo_helpers.php';

$store_schema = rrbbBuildStoreSchema(
    $store_categories,
    $store_items_by_cat,
    $variants_by_item ?? [],
    'https://tienda.arrabbiata.com.ar/'
);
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
            'name'     => 'Tienda Online',
            'item'     => 'https://tienda.arrabbiata.com.ar/',
        ],
    ],
];
$json_flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;

$analytics_source = 'tienda';
$track_endpoint   = 'track.php';
?>
<!DOCTYPE html>
<html lang="es-AR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tienda Online — Merch y Productos | Pizzería Arrabbiata Córdoba</title>
    <meta name="description" content="Tienda oficial de Pizzería Arrabbiata en Córdoba. Comprá merch oficial, productos seleccionados y regalos con Mercado Pago, retiro en Alberdi (27 de Abril 798) o envío a domicilio.">
    <link rel="canonical" href="https://tienda.arrabbiata.com.ar/">
    <link rel="icon" type="image/png" href="favicon.png"/>
<?php $analytics_defer_third_party = true; require dirname(__DIR__) . '/_analytics.php'; ?>
    <!-- Open Graph -->
    <meta property="og:type" content="website">
    <meta property="og:locale" content="es_AR">
    <meta property="og:site_name" content="Pizzería Arrabbiata">
    <meta property="og:title" content="Tienda Online — Pizzería Arrabbiata Córdoba">
    <meta property="og:description" content="Merch y productos oficiales de Pizzería Arrabbiata. Pagá con Mercado Pago y retirá en Alberdi o recibilo en tu casa.">
    <meta property="og:url" content="https://tienda.arrabbiata.com.ar/">
    <meta property="og:image" content="https://arrabbiata.com.ar/Uploads/Img005.webp">
    <meta property="og:image:alt" content="Tienda Online de Pizzería Arrabbiata, Córdoba">
    <!-- Twitter -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Tienda Online — Pizzería Arrabbiata Córdoba">
    <meta name="twitter:description" content="Merch y productos oficiales de Pizzería Arrabbiata con retiro en local o envío a domicilio.">
    <meta name="twitter:image" content="https://arrabbiata.com.ar/Uploads/Img005.webp">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" href="rrbb.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="arrabbiata.css?v=<?php echo (int)(@filemtime(__DIR__ . '/arrabbiata.css') ?: 2); ?>">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap"></noscript>
    <script type="application/ld+json">
<?php echo json_encode($store_schema, $json_flags); ?>
    </script>
    <script type="application/ld+json">
<?php echo json_encode($breadcrumb_schema, $json_flags); ?>
    </script>
    <?php include dirname(__DIR__) . '/_store_styles.php'; ?>
</head>
<body>
<?php renderAnalyticsBodyNoscript(); ?>
    <nav class="nav-menu">
        <ul>
            <li><a href="https://arrabbiata.com.ar/#home">Home</a></li>
            <li><a href="https://carta.arrabbiata.com.ar/">Carta</a></li>
            <li><a href="./">Tienda</a></li>
            <li><a href="https://arrabbiata.com.ar/#ubicacion">Ubicación</a></li>
        </ul>
    </nav>

    <section class="section" style="align-items:flex-start; padding-top:96px;">
        <div class="menu-container">
            <?php
            $store_is_standalone = true;
            include dirname(__DIR__) . '/_store_section.php';
            ?>
        </div>
    </section>

    <?php include dirname(__DIR__) . '/_store_cart.php'; ?>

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
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        function syncNav() {
            var nav = document.querySelector('.nav-menu');
            if (nav) {
                document.documentElement.style.setProperty('--sticky-submenu-top', Math.ceil(nav.getBoundingClientRect().bottom + 6) + 'px');
            }
        }
        syncNav();
        window.addEventListener('resize', syncNav);
    });
    </script>
</body>
</html>
