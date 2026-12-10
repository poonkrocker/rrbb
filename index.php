<?php
session_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/_carta_data.php';
require_once __DIR__ . '/_seo_helpers.php';

if (!defined('CARTA_URL')) {
    define('CARTA_URL', 'https://carta.arrabbiata.com.ar/');
}

// ===========================================================
// Construcción del Schema.org (JSON-LD) — Referencia liviana a /carta/#menu
// ===========================================================
$opening_hours_schema = buildOpeningHoursSchema($all_hours);
$restaurant_schema    = rrbbBuildRestaurantSchema($opening_hours_schema, [], true);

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
$has_store_products = ($store_total_items > 0);

// ---- Datos de negocio derivados de la misma fuente del JSON-LD (sin hardcodear) ----
$biz_phone_raw = (string)($restaurant_schema['telephone'] ?? '');
$biz_wa_digits = preg_replace('/\D+/', '', $biz_phone_raw) ?? '';
$biz_phone_fmt = $biz_phone_raw;
if (preg_match('/^549(\d{3})(\d{3})(\d{4})$/', $biz_wa_digits, $pm)) {
    $biz_phone_fmt = "+549 {$pm[1]} {$pm[2]}-{$pm[3]}";
}
$biz_email    = (string)($restaurant_schema['email'] ?? '');
$biz_maps_url = (string)($restaurant_schema['hasMap'] ?? '');
$biz_ig_url   = (string)($restaurant_schema['sameAs'][0] ?? '');
$biz_addr     = $restaurant_schema['address'] ?? [];
$biz_addr_txt = trim(
    (string)($biz_addr['streetAddress'] ?? '')
    . ', barrio Alberdi, '
    . (string)($biz_addr['addressLocality'] ?? '') . ' Capital'
);
$home_rating  = rrbbGetAggregateRating();

// ---- Chip de estado abierto/cerrado (usa lógica y zona horaria de _carta_data.php) ----
$hero_status_text = $is_open ? 'Abierto ahora' : 'Cerrado ahora';
try {
    $tzCba = new DateTimeZone('America/Argentina/Cordoba');
    $nowCba = new DateTime('now', $tzCba);
    $diasEs = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    if ($is_open && !empty($shift_end_iso)) {
        $endDt = (new DateTime($shift_end_iso))->setTimezone($tzCba);
        $hero_status_text = 'Abierto ahora · Hasta las ' . $endDt->format('H:i');
    } elseif (!$is_open && !empty($shift_start_iso)) {
        $startDt  = (new DateTime($shift_start_iso))->setTimezone($tzCba);
        $todayYmd = $nowCba->format('Y-m-d');
        $tomYmd   = (clone $nowCba)->modify('+1 day')->format('Y-m-d');
        $startYmd = $startDt->format('Y-m-d');
        if ($startYmd === $todayYmd) {
            $dayLbl = 'hoy';
        } elseif ($startYmd === $tomYmd) {
            $dayLbl = 'mañana';
        } else {
            $dayLbl = 'el ' . $diasEs[(int)$startDt->format('w')];
        }
        $hero_status_text = 'Cerrado ahora · Abrimos ' . $dayLbl . ' a las ' . $startDt->format('H:i') . ' (podés programar tu pedido)';
    }
} catch (Throwable $e) {
    // Mantiene etiqueta base si falla parseo
}

// ---- Horarios en filas claras (rotula Mediodía / Noche solo cuando se deriva de la hora) ----
$home_hours_rows = [];
if (!empty($all_hours)) {
    $horarios_raw = formatGroupedHours($all_hours);
    foreach (explode('<br>', $horarios_raw) as $linea) {
        $linea = trim($linea);
        if ($linea === '') continue;
        $turno = '';
        if (preg_match('/:\s*(\d{2}):\d{2}\s*-/', $linea, $hm)) {
            $hStart = (int)$hm[1];
            $turno  = ($hStart < 16) ? 'Mediodía' : 'Noche';
        }
        $home_hours_rows[] = ['turno' => $turno, 'text' => $linea];
    }
}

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

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" href="rrbb.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="https://arrabbiata.com.ar/Uploads/Img005.webp" as="image" fetchpriority="high">
    <link rel="stylesheet" href="arrabbiata.css?v=<?php echo (int)(@filemtime(__DIR__ . '/arrabbiata.css') ?: 2); ?>">
    <link rel="stylesheet" href="home.css?v=<?php echo (int)(@filemtime(__DIR__ . '/home.css') ?: 1); ?>">
    <link rel="icon" type="image/png" href="/favicon.png"/>

    <!-- Schema JSON-LD: Restaurant + referencia a Menu -->
    <script type="application/ld+json">
<?php echo json_encode($restaurant_schema, $json_flags); ?>
    </script>
    <!-- Schema JSON-LD: WebSite -->
    <script type="application/ld+json">
<?php echo json_encode($website_schema, $json_flags); ?>
    </script>

    <?php include __DIR__ . '/_store_styles.php'; ?>
</head>
<body class="home-page<?php echo !$has_store_products ? ' home-has-sticky-bar' : ''; ?>">
<?php renderAnalyticsBodyNoscript(); ?>
<div class="container">
    <div class="main-container">
        <!-- Navigation -->
        <nav class="nav-menu home-nav" aria-label="Navegación principal">
            <ul>
                <li><a href="#home">Home</a></li>
                <li><a href="#nosotros">Nosotros</a></li>
                <li><a href="#carta">Carta</a></li>
                <?php if ($has_store_products): ?>
                <li><a href="#tienda">Tienda</a></li>
                <?php endif; ?>
                <li><a href="#ubicacion">Ubicación</a></li>
                <li><a href="<?php echo htmlspecialchars(CARTA_URL, ENT_QUOTES, 'UTF-8'); ?>" class="home-nav-cta" data-cta="pedir-nav">Pedir</a></li>
            </ul>
        </nav>

        <!-- Hero Section -->
        <section id="home" class="section active home-hero">
            <img src="https://arrabbiata.com.ar/Uploads/Img005.webp"
                 alt=""
                 aria-hidden="true"
                 class="home-hero-poster"
                 width="1200"
                 height="800"
                 fetchpriority="high"
                 decoding="async">
            <video class="video-background home-hero-video" autoplay muted loop playsinline preload="metadata" poster="https://arrabbiata.com.ar/Uploads/Img005.webp" aria-hidden="true">
                <source src="https://arrabbiata.com.ar/Uploads/pizzitaloop.mp4" type="video/mp4">
            </video>
            <div class="home-hero-overlay" aria-hidden="true"></div>
            <div class="home-hero-inner">
                <img src="https://arrabbiata.com.ar/Uploads/logolindo.png"
                     alt="Pizzería Arrabbiata — Pizza estilo napolitano en Alberdi, Córdoba"
                     class="floating-logo home-hero-logo"
                     width="560"
                     height="373"
                     fetchpriority="high">
                <h1 class="home-hero-h1">LA MEJOR PIZZA DE ALBERDI</h1>
                <p class="home-hero-sub">Pizzas estilo napolitano con ingredientes de Córdoba · 27 de Abril 798, Alberdi</p>
                <div class="home-status-chip <?php echo $is_open ? 'home-status-chip--open' : 'home-status-chip--closed'; ?>" role="status">
                    <span class="home-status-dot" aria-hidden="true"></span>
                    <span><?php echo htmlspecialchars($hero_status_text, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <div class="home-hero-actions">
                    <a href="<?php echo htmlspecialchars(CARTA_URL, ENT_QUOTES, 'UTF-8'); ?>" class="home-btn home-btn-primary home-btn-lg" data-cta="pedir-hero">Pedir ahora</a>
                    <a href="#ubicacion" class="home-btn home-btn-secondary home-btn-lg">Cómo llegar</a>
                </div>
            </div>
        </section>

        <!-- About Section -->
        <section id="nosotros" class="section home-section home-nosotros" aria-label="Sobre Pizzería Arrabbiata en barrio Alberdi, Córdoba">
            <div class="home-wrap">
                <div class="home-about-grid">
                    <div class="home-about-copy">
                        <h2 class="home-about-title">¿Qué hacemos?</h2>
                        <p>Hacemos pizzas estilo napolitano en un sentido muy amplio del término. Nuestros castigadísimos hornitos eléctricos tuneados nos permiten hacer un estilo propio de inspiración napolitana pero de pizzas auténticas y originales.</p>
                        <p>Somos obsesivos en la búsqueda de los mejores ingredientes y tratamos siempre de usar materias primas locales de la provincia de Córdoba, porque realmente creemos que es importante darle valor a las maravillas que crecen en nuestra tierra.</p>
                        <p>Cada semana proponemos una nueva pizza y estamos constantemente en la búsqueda de mejorar nuestra propuesta con una profunda atención al detalle.</p>
                    </div>
                    <div class="home-about-photos">
                        <div class="home-photo-frame">
                            <img src="https://arrabbiata.com.ar/Uploads/Img005.webp" alt="Pizza artesanal estilo napolitano recién horneada en Pizzería Arrabbiata, Alberdi, Córdoba" width="1200" height="800" loading="lazy" decoding="async">
                        </div>
                        <div class="home-photo-frame">
                            <img src="https://arrabbiata.com.ar/Uploads/Img002.webp" alt="Interior y mostrador de Pizzería Arrabbiata en 27 de Abril 798, barrio Alberdi" width="1200" height="800" loading="lazy" decoding="async">
                        </div>
                    </div>
                </div>

                <div class="home-gallery-block">
                    <h3 class="home-gallery-title">Nuestro local y nuestras pizzas</h3>
                    <div class="home-gallery-track" role="region" aria-label="Galería de fotos de Pizzería Arrabbiata">
                        <div class="home-photo-frame">
                            <img src="https://arrabbiata.com.ar/Uploads/Img003.webp" alt="Pizzas con ingredientes locales de la provincia de Córdoba en Arrabbiata" width="1200" height="800" loading="lazy" decoding="async">
                        </div>
                        <div class="home-photo-frame">
                            <img src="https://arrabbiata.com.ar/Uploads/Img001.webp" alt="Masa de fermentación lenta y borde aireado estilo napolitano en Arrabbiata Córdoba" width="1200" height="800" loading="lazy" decoding="async">
                        </div>
                        <div class="home-photo-frame">
                            <img src="https://arrabbiata.com.ar/Uploads/Img004.webp" alt="Especialidad semanal de pizza en Pizzería Arrabbiata, Córdoba Capital" width="1200" height="800" loading="lazy" decoding="async">
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Menu Section (carta resumida; carta completa y pedidos en CARTA_URL) -->
        <section id="carta" class="section home-section home-carta">
            <?php include __DIR__ . '/_home_carta_resumen.php'; ?>
        </section>

        <!-- Social Proof (misma fuente que JSON-LD; se omite si no existe) -->
        <?php if ($home_rating !== null): ?>
        <section class="home-section home-social-proof" aria-label="Reseñas de clientes en Google">
            <div class="home-social-card">
                <div class="home-social-meta">
                    <span class="home-social-stars" aria-hidden="true">★</span>
                    <span><strong><?php echo htmlspecialchars(str_replace('.', ',', (string)$home_rating['ratingValue']), ENT_QUOTES, 'UTF-8'); ?> en Google</strong> · <?php echo number_format((int)$home_rating['reviewCount'], 0, ',', '.'); ?> reseñas</span>
                </div>
                <?php if ($biz_maps_url !== ''): ?>
                    <a class="home-social-link" href="<?php echo htmlspecialchars($biz_maps_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">Ver reseñas en Google</a>
                <?php endif; ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- Tienda Section (solo cuando hay productos visibles) -->
        <?php if ($has_store_products): ?>
        <section id="tienda" class="section">
            <div class="menu-container">
                <?php
                $store_is_standalone = false;
                include __DIR__ . '/_store_section.php';
                ?>
            </div>
        </section>
        <?php endif; ?>

        <!-- Floating Store Cart (solo cuando hay productos visibles) -->
        <?php if ($has_store_products): ?>
            <?php include __DIR__ . '/_store_cart.php'; ?>
        <?php endif; ?>

        <!-- Location Section -->
        <section id="ubicacion" class="section home-section home-ubicacion">
            <div class="home-wrap">
                <div class="home-section-head">
                    <h2 class="home-section-title">Ubicación y horarios</h2>
                </div>

                <div class="home-loc-grid">
                    <div class="home-loc-map">
                        <iframe title="Ubicación de Pizzería Arrabbiata en Google Maps (27 de Abril 798, Alberdi, Córdoba)" src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3405.0074799324966!2d-64.197666125057!3d-31.413919996130915!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x943299025f8e592f%3A0xa204fab89226789c!2sArrabbiata%20Pizza%20C%C3%B3rdoba!5e0!3m2!1ses!2sar!4v1747767861650!5m2!1ses!2sar" width="600" height="450" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                    </div>

                    <div class="home-loc-card">
                        <div class="home-loc-group">
                            <h3>Dirección</h3>
                            <p><?php echo htmlspecialchars($biz_addr_txt, ENT_QUOTES, 'UTF-8'); ?></p>
                        </div>

                        <div class="home-loc-group">
                            <h3>Horarios</h3>
                            <?php if (!empty($home_hours_rows)): ?>
                                <ul class="home-hours-list">
                                    <?php foreach ($home_hours_rows as $hr): ?>
                                        <li class="home-hours-row">
                                            <?php if ($hr['turno'] !== ''): ?>
                                                <span class="home-hours-badge"><?php echo htmlspecialchars($hr['turno'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php endif; ?>
                                            <span><?php echo htmlspecialchars($hr['text'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <p>Horarios no configurados, contacta al administrador.</p>
                            <?php endif; ?>
                        </div>

                        <div class="home-loc-actions">
                            <?php if ($biz_maps_url !== ''): ?>
                                <a class="home-btn home-btn-secondary" href="<?php echo htmlspecialchars($biz_maps_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">Cómo llegar</a>
                            <?php endif; ?>
                            <?php if ($biz_wa_digits !== ''): ?>
                                <a class="home-btn home-btn-wa" href="https://wa.me/<?php echo htmlspecialchars($biz_wa_digits, ENT_QUOTES, 'UTF-8'); ?>?text=Hola%20Arrabbiata%2C%20me%20comunico%20desde%20su%20web%20para%20" target="_blank" rel="noopener">Escribir por WhatsApp</a>
                            <?php endif; ?>
                        </div>

                        <div class="home-loc-group">
                            <h3>Contacto</h3>
                            <div class="home-contact-links">
                                <?php if ($biz_phone_raw !== ''): ?>
                                    <a href="tel:<?php echo htmlspecialchars($biz_phone_raw, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($biz_phone_fmt, ENT_QUOTES, 'UTF-8'); ?></a>
                                <?php endif; ?>
                                <?php if ($biz_ig_url !== ''): ?>
                                    <a href="<?php echo htmlspecialchars($biz_ig_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">@arrabbiata.pizza</a>
                                <?php endif; ?>
                                <?php if ($biz_email !== ''): ?>
                                    <a href="mailto:<?php echo htmlspecialchars($biz_email, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($biz_email, ENT_QUOTES, 'UTF-8'); ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <footer class="home-footer">
        <div class="footer-content">
            <p>Pizzería Arrabbiata · 27 de Abril 798, Alberdi, Córdoba</p>
            <div class="footer-social-icons">
                <?php if ($biz_ig_url !== ''): ?>
                <a href="<?php echo htmlspecialchars($biz_ig_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" aria-label="Instagram de Pizzería Arrabbiata">
                    <img src="https://arrabbiata.com.ar/ig50.png" alt="Instagram Arrabbiata" width="50" height="50" loading="lazy">
                </a>
                <?php endif; ?>
                <?php if ($biz_maps_url !== ''): ?>
                <a href="<?php echo htmlspecialchars($biz_maps_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" aria-label="Ubicación en Google Maps">
                    <img src="https://arrabbiata.com.ar/gmaps50.png" alt="Google Maps Arrabbiata" width="50" height="50" loading="lazy">
                </a>
                <?php endif; ?>
                <?php if ($biz_wa_digits !== ''): ?>
                <a href="https://wa.me/<?php echo htmlspecialchars($biz_wa_digits, ENT_QUOTES, 'UTF-8'); ?>?text=Hola%20Arrabbiata%2C%20me%20comunico%20desde%20su%20web%20para%20" target="_blank" rel="noopener" aria-label="WhatsApp de Pizzería Arrabbiata">
                    <img src="https://arrabbiata.com.ar/wp50.png" alt="WhatsApp Arrabbiata" width="50" height="50" loading="lazy">
                </a>
                <?php endif; ?>
            </div>
        </div>
    </footer>
</div>

<?php if (!$has_store_products): ?>
<div class="home-mobile-cta" id="homeMobileCta" aria-label="Acceso rápido a la carta">
    <span class="home-mobile-cta-label">Pizzería Arrabbiata</span>
    <a class="home-btn home-btn-primary" href="<?php echo htmlspecialchars(CARTA_URL, ENT_QUOTES, 'UTF-8'); ?>" data-cta="pedir-barra-sticky">Pedir ahora</a>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function syncStickySubmenuOffset() {
        const navMenu = document.querySelector('.nav-menu');
        const topPx = navMenu ? Math.max(0, Math.ceil(navMenu.getBoundingClientRect().bottom + 6)) : 0;
        document.documentElement.style.setProperty('--sticky-submenu-top', topPx + 'px');
    }
    syncStickySubmenuOffset();
    window.addEventListener('resize', syncStickySubmenuOffset);

    const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    document.querySelectorAll('.nav-menu a[href^="#"], .home-hero-actions a[href^="#"]').forEach(function(anchor) {
        anchor.addEventListener('click', function(e) {
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                e.preventDefault();
                target.scrollIntoView({ behavior: prefersReduced ? 'auto' : 'smooth' });
            }
        });
    });

    const heroEl = document.getElementById('home');
    const mobileBar = document.getElementById('homeMobileCta');
    if (heroEl && mobileBar && 'IntersectionObserver' in window) {
        const io = new IntersectionObserver(function(entries) {
            entries.forEach(function(entry) {
                mobileBar.classList.toggle('is-visible', !entry.isIntersecting);
            });
        }, { threshold: 0.1 });
        io.observe(heroEl);
    }

    document.addEventListener('click', function(e) {
        const cta = e.target && e.target.closest ? e.target.closest('[data-cta]') : null;
        if (!cta) return;
        const raw = cta.getAttribute('data-cta') || '';
        const loc = raw.replace(/^pedir-/, '') || raw;
        window.dataLayer = window.dataLayer || [];
        window.dataLayer.push({ event: 'cta_pedir', cta_location: loc });
    });
});
</script>
</body>
</html>
