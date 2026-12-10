<?php
session_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/_carta_data.php';
require_once __DIR__ . '/_seo_helpers.php';

if (!defined('CARTA_URL')) {
    define('CARTA_URL', 'https://carta.arrabbiata.com.ar/');
}

// ===========================================================
// Construcción del Schema.org (JSON-LD) — DINÁMICO Y COMPLETO
// ===========================================================
$opening_hours_schema = buildOpeningHoursSchema($all_hours);
$schema_menu_sections = rrbbBuildMenuSchemaSections(
    $pdo,
    $categories,
    $secret_category_ids,
    $variants_by_item ?? []
);
$restaurant_schema = rrbbBuildRestaurantSchema($opening_hours_schema, $schema_menu_sections);

$website_schema = [
    '@context'   => 'https://schema.org',
    '@type'      => 'WebSite',
    '@id'        => 'https://arrabbiata.com.ar/#website',
    'name'       => 'Pizzería Arrabbiata',
    'url'        => 'https://arrabbiata.com.ar/',
    'inLanguage' => 'es-AR',
    'publisher'  => ['@id' => 'https://arrabbiata.com.ar/#restaurant'],
];

$json_flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;

// ---- Datos de la TIENDA (compartido con tienda/index.php) ----
require __DIR__ . '/_store_data.php';

$analytics_source = 'home';
$track_endpoint   = 'carta/track.php';
?>
<!DOCTYPE html>
<html lang="es-AR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pizzería Arrabbiata — La mejor pizza de Alberdi, Córdoba Capital</title>
    <meta name="description" content="Pizzería Arrabbiata, la mejor pizza de Alberdi. Estilo napolitano con ingredientes locales en 27 de Abril 798, barrio Alberdi, Córdoba Capital. Retiro y envíos a domicilio.">
    <link rel="canonical" href="https://arrabbiata.com.ar/">
<?php require __DIR__ . '/_analytics.php'; ?>
    <!-- Open Graph -->
    <meta property="og:type" content="restaurant.restaurant">
    <meta property="og:locale" content="es_AR">
    <meta property="og:site_name" content="Pizzería Arrabbiata">
    <meta property="og:title" content="Pizzería Arrabbiata — La mejor pizza de Alberdi, Córdoba">
    <meta property="og:description" content="Pizzas auténticas de inspiración napolitana con ingredientes locales de Córdoba. 27 de Abril 798, Alberdi. Pedí online con retiro o envío.">
    <meta property="og:url" content="https://arrabbiata.com.ar/">
    <meta property="og:image" content="https://arrabbiata.com.ar/Uploads/Img005.webp">
    <meta property="og:image:alt" content="Pizzas artesanales estilo napolitano en Pizzería Arrabbiata, Alberdi, Córdoba">
    <!-- Twitter -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Pizzería Arrabbiata — La mejor pizza de Alberdi, Córdoba">
    <meta name="twitter:description" content="Pizzas estilo napolitano con ingredientes locales en 27 de Abril 798, barrio Alberdi, Córdoba Capital.">
    <meta name="twitter:image" content="https://arrabbiata.com.ar/Uploads/Img005.webp">

    <link rel="preload" href="rrbb.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="arrabbiata.css?v=<?php echo (int)(@filemtime(__DIR__ . '/arrabbiata.css') ?: 2); ?>">
    <link rel="icon" type="image/png" href="/favicon.png"/>

    <!-- Schema JSON-LD: Restaurant + Menu (dinámico desde BD) -->
    <script type="application/ld+json">
<?php echo json_encode($restaurant_schema, $json_flags); ?>
    </script>
    <!-- Schema JSON-LD: WebSite -->
    <script type="application/ld+json">
<?php echo json_encode($website_schema, $json_flags); ?>
    </script>

    <?php include __DIR__ . '/_store_styles.php'; ?>
</head>
<body>
<?php renderAnalyticsBodyNoscript(); ?>
<div class="container">
    <div class="main-container">
        <!-- Navigation -->
        <nav class="nav-menu">
            <ul>
                <li><a href="#home">Home</a></li>
                <li><a href="#nosotros">Nosotros</a></li>
                <li><a href="#carta">Carta</a></li>
                <?php if (!empty($store_categories)): ?>
                <li><a href="#tienda">Tienda</a></li>
                <?php endif; ?>
                <li><a href="#ubicacion">Ubicación</a></li>
            </ul>
        </nav>

        <!-- Home Section -->
        <section id="home" class="section active">
            <video class="video-background" autoplay muted loop playsinline preload="metadata" poster="https://arrabbiata.com.ar/Uploads/Img005.webp">
                <source src="https://arrabbiata.com.ar/Uploads/pizzitaloop.mp4" type="video/mp4">
                Tu navegador no soporta videos HTML5.
            </video>
            <div class="home-content">
                <img src="https://arrabbiata.com.ar/Uploads/logolindo.png"
                     alt="Pizzería Arrabbiata — Pizza estilo napolitano en Alberdi, Córdoba"
                     class="floating-logo"
                     fetchpriority="high">
                <h1 class="hero-tagline">LA MEJOR PIZZA DE ALBERDI</h1>
                <a href="<?php echo htmlspecialchars(CARTA_URL, ENT_QUOTES, 'UTF-8'); ?>" class="hero-cta">🍕 Ver la Carta y Pedir</a>
            </div>
        </section>

        <!-- About Section -->
        <section id="nosotros" class="section" aria-label="Sobre Pizzería Arrabbiata en barrio Alberdi, Córdoba">
            <div class="gallery-container">
                <div class="gallery-slide active">
                    <img src="https://arrabbiata.com.ar/Uploads/Img005.webp" alt="Pizza artesanal estilo napolitano recién horneada en Pizzería Arrabbiata, Alberdi, Córdoba" width="1200" height="800" loading="lazy" decoding="async">
                </div>
                <div class="gallery-slide">
                    <img src="https://arrabbiata.com.ar/Uploads/Img003.webp" alt="Pizzas con ingredientes locales de la provincia de Córdoba en Arrabbiata" width="1200" height="800" loading="lazy" decoding="async">
                </div>
                <div class="gallery-slide">
                    <img src="https://arrabbiata.com.ar/Uploads/Img002.webp" alt="Interior y mostrador de Pizzería Arrabbiata en 27 de Abril 798, barrio Alberdi" width="1200" height="800" loading="lazy" decoding="async">
                </div>
                <div class="gallery-slide">
                    <img src="https://arrabbiata.com.ar/Uploads/Img001.webp" alt="Masa de fermentación lenta y borde aireado estilo napolitano en Arrabbiata Córdoba" width="1200" height="800" loading="lazy" decoding="async">
                </div>
                <div class="gallery-slide">
                    <img src="https://arrabbiata.com.ar/Uploads/Img004.webp" alt="Especialidad semanal de pizza en Pizzería Arrabbiata, Córdoba Capital" width="1200" height="800" loading="lazy" decoding="async">
                </div>
            </div>

            <div class="nosotros-text">
                <h2>¿Qué hacemos?</h2>
                <p>Hacemos pizzas estilo napolitano en un sentido muy amplio del término. Nuestros castigadísimos hornitos eléctricos tuneados nos permiten hacer un estilo propio de inspiración napolitana pero de pizzas auténticas y originales. Somos obsesivos en la búsqueda de los mejores ingredientes y tratamos siempre de usar materias primas locales de la provincia de Córdoba, porque realmente creemos que es importante darle valor a las maravillas que crecen en nuestra tierra. Cada semana proponemos una nueva pizza y estamos constantemente en la búsqueda de mejorar nuestra propuesta con una profunda atención al detalle.<br /><br /></p>
            </div>
        </section>

        <!-- Menu Section (carta completa vive en CARTA_URL) -->
        <section id="carta" class="section">
            <div class="menu-container" style="text-align:center;">
                <h2>Nuestra Carta</h2>
                <p style="margin:12px auto 20px;max-width:520px;">Mirá todos nuestros platos, variantes y promos y armá tu pedido online.</p>
                <a href="<?php echo htmlspecialchars(CARTA_URL, ENT_QUOTES, 'UTF-8'); ?>" class="hero-cta">Ver la carta completa y pedir</a>
            </div>
        </section>

        <!-- Tienda Section -->
        <?php if (!empty($store_categories)): ?>
        <section id="tienda" class="section">
            <div class="menu-container">
                <?php
                $store_is_standalone = false;
                include __DIR__ . '/_store_section.php';
                ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- Floating Store Cart -->
        <?php if (!empty($store_categories)): ?>
            <?php include __DIR__ . '/_store_cart.php'; ?>
        <?php endif; ?>

        <!-- Location Section -->
        <section id="ubicacion" class="section">
            <div class="contact-info">
                <h2>Ubicación</h2>
                <div class="map-container">
                    <iframe title="Ubicación de Pizzería Arrabbiata en Google Maps (27 de Abril 798, Alberdi, Córdoba)" src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3405.0074799324966!2d-64.197666125057!3d-31.413919996130915!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x943299025f8e592f%3A0xa204fab89226789c!2sArrabbiata%20Pizza%20C%C3%B3rdoba!5e0!3m2!1ses!2sar!4v1747767861650!5m2!1ses!2sar" width="600" height="450" style="border:0;" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                </div>
                <h3>Dirección</h3>
                <p>27 de Abril 798, barrio Alberdi, Córdoba Capital</p>

                <h3>Horarios</h3>
                <?php
                if (!empty($all_hours)) {
                    $horarios_formateados = formatGroupedHours($all_hours);
                    foreach (explode('<br>', $horarios_formateados) as $linea) {
                        $linea = trim($linea);
                        if ($linea !== '') {
                            echo '<p>' . htmlspecialchars($linea, ENT_QUOTES, 'UTF-8') . '</p>';
                        }
                    }
                } else {
                    echo '<p>Horarios no configurados, contacta al administrador.</p>';
                }
                ?>

                <h3>Contacto</h3>
                <a href="https://www.instagram.com/arrabbiata.pizza" target="_blank" rel="noopener">@arrabbiata.pizza</a>
                <a href="mailto:prontoarrabbiata@gmail.com">prontoarrabbiata@gmail.com</a>
                <br><br>
            </div>
        </section>
    </div>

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
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function syncStickySubmenuOffset() {
        const navMenu = document.querySelector('.nav-menu');
        const topPx = navMenu ? Math.max(0, Math.ceil(navMenu.getBoundingClientRect().bottom + 6)) : 0;
        document.documentElement.style.setProperty('--sticky-submenu-top', topPx + 'px');
    }
    syncStickySubmenuOffset();
    window.addEventListener('resize', syncStickySubmenuOffset);

    // Rotación de galería en sección Nosotros
    const slides = document.querySelectorAll('.gallery-slide');
    if (slides.length > 0) {
        let currentSlide = 0;
        function showSlide(n) {
            slides.forEach(s => s.classList.remove('active'));
            slides[n].classList.add('active');
        }
        showSlide(0);
        setInterval(function() {
            currentSlide = (currentSlide + 1) % slides.length;
            showSlide(currentSlide);
        }, 5000);
    }

    // Smooth scroll de la barra superior y botón principal
    document.querySelectorAll('.nav-menu a[href^="#"], .hero-cta[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function(e) {
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                e.preventDefault();
                target.scrollIntoView({ behavior: 'smooth' });
            }
        });
    });

    // Animación de secciones al scrollear
    const sections = document.querySelectorAll('.section');
    function checkScroll() {
        sections.forEach(section => {
            const rect = section.getBoundingClientRect();
            if (rect.top < window.innerHeight * 0.7 && rect.top > -section.offsetHeight * 0.7) {
                section.classList.add('active');
            } else {
                section.classList.remove('active');
            }
        });
    }
    window.addEventListener('load', checkScroll);
    window.addEventListener('scroll', checkScroll, { passive: true });
});
</script>
</body>
</html>
