<?php
session_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/_carta_data.php';
require_once __DIR__ . '/_seo_helpers.php';
require_once __DIR__ . '/_home_config.php';

if (!defined('CARTA_URL')) {
    define('CARTA_URL', 'https://carta.arrabbiata.com.ar/');
}

// ---- Configuración editable del Home (desde la pestaña Home de editor.php) ----
$home_cfg        = rrbbGetHomeConfig($pdo);
$home_hidden_map = array_fill_keys($home_cfg['hidden_sections'] ?? [], true);
$home_sec_defs   = rrbbHomeSectionDefinitions();
$home_weekly_carousel = ['items' => [], 'is_auto_fallback' => false, 'total_catalog' => 0];
if (empty($home_hidden_map['semanales'])) {
    $home_weekly_carousel = rrbbResolveHomeWeeklyCarousel($pdo, $home_cfg['semanales'] ?? []);
}
$has_weekly_carousel = !empty($home_weekly_carousel['items']) && empty($home_hidden_map['semanales']);

// ---- Datos de la TIENDA (compartido con tienda/index.php) ----
require __DIR__ . '/_store_data.php';
$has_store_products   = ($store_total_items > 0) && empty($home_hidden_map['tienda']);
$home_show_sticky_bar = !$has_store_products && !empty($home_cfg['sticky_cta']['enabled']);

// ===========================================================
// Construcción del Schema.org (JSON-LD) alineado al contenido visible
// ===========================================================
$opening_hours_schema = buildOpeningHoursSchema($all_hours);
$home_rating          = rrbbGetAggregateRating();
$include_home_rating  = empty($home_hidden_map['resenas']) && ($home_rating !== null);
$restaurant_schema    = rrbbBuildRestaurantSchema($opening_hours_schema, [], true, $include_home_rating);

$website_schema = [
    '@context'   => 'https://schema.org',
    '@type'      => 'WebSite',
    '@id'        => 'https://arrabbiata.com.ar/#website',
    'name'       => 'Pizzería Arrabbiata',
    'url'        => 'https://arrabbiata.com.ar/',
    'inLanguage' => 'es-AR',
    'publisher'  => ['@id' => 'https://arrabbiata.com.ar/#restaurant'],
];

$json_flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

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

$analytics_source            = 'home';
$track_endpoint              = 'carta/track.php';
$analytics_defer_third_party = true;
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
    <meta property="og:type" content="website">
    <meta property="og:locale" content="es_AR">
    <meta property="og:site_name" content="Pizzería Arrabbiata">
    <meta property="og:title" content="Pizzería Arrabbiata — La mejor pizza de Alberdi, Córdoba">
    <meta property="og:description" content="Pizzas auténticas de inspiración napolitana con ingredientes locales de Córdoba. 27 de Abril 798, Alberdi. Pedí online con retiro o envío.">
    <meta property="og:url" content="https://arrabbiata.com.ar/">
    <?php
    $hero_cfg   = $home_cfg['hero'];
    $hero_poster = (string)$hero_cfg['poster_url'];
    $hero_og_img = (strpos($hero_poster, 'http') === 0) ? $hero_poster : ('https://arrabbiata.com.ar/' . ltrim($hero_poster, '/'));
    $hero_vid_type = (strtolower(pathinfo((string)(parse_url((string)$hero_cfg['video_url'], PHP_URL_PATH) ?? ''), PATHINFO_EXTENSION)) === 'webm') ? 'video/webm' : 'video/mp4';
    ?>
    <meta property="og:image" content="<?php echo htmlspecialchars($hero_og_img, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:image:alt" content="Pizzas artesanales estilo napolitano en Pizzería Arrabbiata, Alberdi, Córdoba">
    <!-- Twitter -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Pizzería Arrabbiata — La mejor pizza de Alberdi, Córdoba">
    <meta name="twitter:description" content="Pizzas estilo napolitano con ingredientes locales en 27 de Abril 798, barrio Alberdi, Córdoba Capital.">
    <meta name="twitter:image" content="<?php echo htmlspecialchars($hero_og_img, ENT_QUOTES, 'UTF-8'); ?>">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" href="rrbb.woff2" as="font" type="font/woff2" crossorigin>
    <?php if ($hero_poster !== ''): ?>
    <link rel="preload" href="<?php echo htmlspecialchars($hero_poster, ENT_QUOTES, 'UTF-8'); ?>" as="image" fetchpriority="high">
    <?php endif; ?>
    <link rel="stylesheet" href="home.css?v=<?php echo (int)(@filemtime(__DIR__ . '/home.css') ?: 1); ?>">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;600;700&display=swap" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;600;700&display=swap"></noscript>
    <?php if ($has_store_products): ?>
    <link rel="stylesheet" href="arrabbiata.css?v=<?php echo (int)(@filemtime(__DIR__ . '/arrabbiata.css') ?: 2); ?>" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="arrabbiata.css?v=<?php echo (int)(@filemtime(__DIR__ . '/arrabbiata.css') ?: 2); ?>"></noscript>
    <?php endif; ?>
    <link rel="icon" type="image/png" href="/favicon.png"/>

    <!-- Schema JSON-LD: Restaurant + referencia a Menu -->
    <script type="application/ld+json">
<?php echo json_encode($restaurant_schema, $json_flags); ?>
    </script>
    <!-- Schema JSON-LD: WebSite -->
    <script type="application/ld+json">
<?php echo json_encode($website_schema, $json_flags); ?>
    </script>

    <?php if ($has_store_products) { include __DIR__ . '/_store_styles.php'; } ?>
</head>
<body class="home-page<?php echo $home_show_sticky_bar ? ' home-has-sticky-bar' : ''; ?>">
<?php renderAnalyticsBodyNoscript(); ?>
<div class="container">
    <div class="main-container">
        <!-- Navigation -->
        <nav class="nav-menu home-nav" aria-label="Navegación principal">
            <ul>
                <li><a href="#home">Home</a></li>
                <?php foreach ($home_cfg['section_order'] as $secKey):
                    if (!empty($home_hidden_map[$secKey])) continue;
                    if ($secKey === 'tienda' && !$has_store_products) continue;
                    if ($secKey === 'semanales' && !$has_weekly_carousel) continue;
                    $def = $home_sec_defs[$secKey] ?? null;
                    if (!$def || $def['nav'] === '' || $def['href'] === '') continue;
                ?>
                <li><a href="<?php echo htmlspecialchars($def['href'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($def['nav'], ENT_QUOTES, 'UTF-8'); ?></a></li>
                <?php endforeach; ?>
                <li><a href="<?php echo htmlspecialchars(CARTA_URL, ENT_QUOTES, 'UTF-8'); ?>" class="home-nav-cta" data-cta="pedir-nav">Pedir</a></li>
            </ul>
        </nav>

        <!-- Hero Section -->
        <section id="home" class="section active home-hero">
            <?php if ($hero_poster !== ''):
                $heroPosterMeta = rrbbBuildImageSrcset($hero_poster);
                $heroPosterDims = rrbbGetLocalImageDimensions($hero_poster);
                $hpW = $heroPosterDims ? (int)$heroPosterDims['width'] : 1200;
                $hpH = $heroPosterDims ? (int)$heroPosterDims['height'] : 800;
            ?>
            <img src="<?php echo htmlspecialchars($hero_poster, ENT_QUOTES, 'UTF-8'); ?>"
                 <?php if ($heroPosterMeta['srcset'] !== ''): ?>
                 srcset="<?php echo htmlspecialchars($heroPosterMeta['srcset'], ENT_QUOTES, 'UTF-8'); ?>"
                 sizes="100vw"
                 <?php endif; ?>
                 alt=""
                 aria-hidden="true"
                 class="home-hero-poster"
                 width="<?php echo $hpW; ?>"
                 height="<?php echo $hpH; ?>"
                 loading="eager"
                 fetchpriority="high"
                 decoding="async">
            <?php endif; ?>
            <?php if (!empty($hero_cfg['show_video']) && !empty($hero_cfg['video_url'])): ?>
            <video class="video-background home-hero-video" muted loop playsinline preload="none" poster="<?php echo htmlspecialchars($hero_poster, ENT_QUOTES, 'UTF-8'); ?>" data-src="<?php echo htmlspecialchars((string)$hero_cfg['video_url'], ENT_QUOTES, 'UTF-8'); ?>" data-type="<?php echo $hero_vid_type; ?>" aria-hidden="true"></video>
            <?php endif; ?>
            <div class="home-hero-overlay" aria-hidden="true"></div>
            <div class="home-hero-inner">
                <?php if (!empty($hero_cfg['logo_url'])):
                    $heroLogoDims = rrbbGetLocalImageDimensions((string)$hero_cfg['logo_url']);
                    $hlW = $heroLogoDims ? (int)$heroLogoDims['width'] : 560;
                    $hlH = $heroLogoDims ? (int)$heroLogoDims['height'] : 373;
                ?>
                <img src="<?php echo htmlspecialchars((string)$hero_cfg['logo_url'], ENT_QUOTES, 'UTF-8'); ?>"
                     alt="Pizzería Arrabbiata — Pizza estilo napolitano en Alberdi, Córdoba"
                     class="floating-logo home-hero-logo"
                     width="<?php echo $hlW; ?>"
                     height="<?php echo $hlH; ?>"
                     loading="eager"
                     fetchpriority="high"
                     decoding="async">
                <?php endif; ?>
                <h1 class="home-hero-h1"><?php echo htmlspecialchars((string)$hero_cfg['h1'], ENT_QUOTES, 'UTF-8'); ?></h1>
                <p class="home-hero-sub"><?php echo htmlspecialchars((string)$hero_cfg['subtitle'], ENT_QUOTES, 'UTF-8'); ?></p>
                <?php if (!empty($hero_cfg['show_status_chip'])): ?>
                <div class="home-status-chip <?php echo $is_open ? 'home-status-chip--open' : 'home-status-chip--closed'; ?>" role="status">
                    <span class="home-status-dot" aria-hidden="true"></span>
                    <span><?php echo htmlspecialchars($hero_status_text, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <?php endif; ?>
                <div class="home-hero-actions">
                    <a href="<?php echo htmlspecialchars(CARTA_URL, ENT_QUOTES, 'UTF-8'); ?>" class="home-btn home-btn-primary home-btn-lg" data-cta="pedir-hero"><?php echo htmlspecialchars((string)$hero_cfg['cta_primary_text'], ENT_QUOTES, 'UTF-8'); ?></a>
                    <?php if (empty($home_hidden_map['ubicacion'])): ?>
                    <a href="#ubicacion" class="home-btn home-btn-secondary home-btn-lg"><?php echo htmlspecialchars((string)$hero_cfg['cta_secondary_text'], ENT_QUOTES, 'UTF-8'); ?></a>
                    <?php elseif ($biz_maps_url !== ''): ?>
                    <a href="<?php echo htmlspecialchars($biz_maps_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" class="home-btn home-btn-secondary home-btn-lg"><?php echo htmlspecialchars((string)$hero_cfg['cta_secondary_text'], ENT_QUOTES, 'UTF-8'); ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <?php foreach ($home_cfg['section_order'] as $secKey):
            if (!empty($home_hidden_map[$secKey])) continue;

            if ($secKey === 'nosotros'):
                $nos = $home_cfg['nosotros'];
        ?>
        <!-- About Section -->
        <section id="nosotros" class="section home-section home-nosotros" aria-label="Sobre Pizzería Arrabbiata en barrio Alberdi, Córdoba">
            <div class="home-wrap">
                <div class="home-about-grid">
                    <div class="home-about-copy">
                        <h2 class="home-about-title"><?php echo htmlspecialchars((string)$nos['title'], ENT_QUOTES, 'UTF-8'); ?></h2>
                        <?php foreach ($nos['paragraphs'] as $para): ?>
                        <p><?php echo htmlspecialchars((string)$para, ENT_QUOTES, 'UTF-8'); ?></p>
                        <?php endforeach; ?>
                    </div>
                    <?php if (!empty($nos['featured_photos'])): ?>
                    <div class="home-about-photos">
                        <?php foreach ($nos['featured_photos'] as $fp):
                            $fpUrl  = (string)$fp['url'];
                            $fpMeta = rrbbBuildImageSrcset($fpUrl);
                            $fpDims = rrbbGetLocalImageDimensions($fpUrl);
                            $fpW    = $fpDims ? (int)$fpDims['width'] : 1200;
                            $fpH    = $fpDims ? (int)$fpDims['height'] : 800;
                        ?>
                        <div class="home-photo-frame">
                            <img src="<?php echo htmlspecialchars($fpUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                 <?php if ($fpMeta['srcset'] !== ''): ?>
                                 srcset="<?php echo htmlspecialchars($fpMeta['srcset'], ENT_QUOTES, 'UTF-8'); ?>"
                                 sizes="(max-width: 820px) 94vw, 520px"
                                 <?php endif; ?>
                                 alt="<?php echo htmlspecialchars((string)$fp['alt'], ENT_QUOTES, 'UTF-8'); ?>"
                                 width="<?php echo $fpW; ?>"
                                 height="<?php echo $fpH; ?>"
                                 loading="lazy"
                                 fetchpriority="low"
                                 decoding="async">
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($nos['gallery_photos'])): ?>
                <div class="home-gallery-block">
                    <h3 class="home-gallery-title"><?php echo htmlspecialchars((string)$nos['gallery_title'], ENT_QUOTES, 'UTF-8'); ?></h3>
                    <div class="home-gallery-track" role="region" aria-label="Galería de fotos de Pizzería Arrabbiata">
                        <?php foreach ($nos['gallery_photos'] as $gp):
                            $gpUrl  = (string)$gp['url'];
                            $gpMeta = rrbbBuildImageSrcset($gpUrl);
                            $gpDims = rrbbGetLocalImageDimensions($gpUrl);
                            $gpW    = $gpDims ? (int)$gpDims['width'] : 1200;
                            $gpH    = $gpDims ? (int)$gpDims['height'] : 800;
                        ?>
                        <div class="home-photo-frame">
                            <img src="<?php echo htmlspecialchars($gpUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                 <?php if ($gpMeta['srcset'] !== ''): ?>
                                 srcset="<?php echo htmlspecialchars($gpMeta['srcset'], ENT_QUOTES, 'UTF-8'); ?>"
                                 sizes="(max-width: 820px) 84vw, 360px"
                                 <?php endif; ?>
                                 alt="<?php echo htmlspecialchars((string)$gp['alt'], ENT_QUOTES, 'UTF-8'); ?>"
                                 width="<?php echo $gpW; ?>"
                                 height="<?php echo $gpH; ?>"
                                 loading="lazy"
                                 fetchpriority="low"
                                 decoding="async">
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </section>

        <?php elseif ($secKey === 'semanales' && $has_weekly_carousel):
            $wk_cfg   = $home_cfg['semanales'];
            $wk_items = $home_weekly_carousel['items'];
            $wk_total = count($wk_items);
        ?>
        <!-- Carrusel de Pizzas de la semana -->
        <section id="semanales" class="section home-section home-semanales" aria-label="Carrusel de Pizzas de la semana">
            <div class="home-wrap">
                <div class="home-section-head">
                    <h2 class="home-section-title"><?php echo htmlspecialchars((string)$wk_cfg['title'], ENT_QUOTES, 'UTF-8'); ?></h2>
                    <?php if (trim((string)$wk_cfg['subtitle']) !== ''): ?>
                    <p class="home-section-sub"><?php echo htmlspecialchars((string)$wk_cfg['subtitle'], ENT_QUOTES, 'UTF-8'); ?></p>
                    <?php endif; ?>
                </div>

                <div class="home-wk-carousel"
                     data-autoplay="<?php echo !empty($wk_cfg['autoplay']) ? '1' : '0'; ?>"
                     role="region"
                     aria-roledescription="carrusel"
                     aria-label="Pizzas de la semana destacadas">
                    <?php if ($wk_total > 1): ?>
                    <button type="button" class="home-wk-arrow home-wk-arrow--prev" aria-label="Pizza anterior">‹</button>
                    <?php endif; ?>

                    <div class="home-wk-track<?php echo $wk_total <= 2 ? ' home-wk-track--centered' : ''; ?>" tabindex="0">
                        <?php foreach ($wk_items as $wkIdx => $pz):
                            $pzKey     = (string)($pz['key'] ?? '');
                            $pzUrl     = ltrim((string)($pz['url_path'] ?? ('archivo?pizza=' . rawurlencode($pzKey))), '/');
                            $pzName    = (string)($pz['name'] ?? '');
                            $pzShort   = (string)($pz['week_short'] ?? '');
                            $pzDesc    = trim((string)($pz['description'] ?? ''));
                            $pzImg     = (string)($pz['img'] ?? '');
                            $pzSrcset  = (string)($pz['img_srcset'] ?? '');
                            $pzAlt     = (string)($pz['img_alt'] ?? $pzName);
                            $pzDims    = ($pzImg !== '' && function_exists('rrbbGetLocalImageDimensions')) ? rrbbGetLocalImageDimensions($pzImg) : null;
                            $pzW       = $pzDims ? $pzDims['width'] : 640;
                            $pzH       = $pzDims ? $pzDims['height'] : 800;
                            $pzIngs    = is_array($pz['ingredients'] ?? null) ? $pz['ingredients'] : [];
                            $maxWkIngs = 4;
                        ?>
                        <article class="home-wk-slide" aria-roledescription="diapositiva" aria-label="<?php echo htmlspecialchars(($wkIdx + 1) . ' de ' . $wk_total . ': ' . $pzName, ENT_QUOTES, 'UTF-8'); ?>">
                            <a class="home-wk-card"
                               href="<?php echo htmlspecialchars($pzUrl, ENT_QUOTES, 'UTF-8'); ?>"
                               data-cta="ver-semanal-home">
                                <?php if (!empty($pz['has_photo']) && $pzImg !== ''): ?>
                                <img class="home-wk-img"
                                     src="<?php echo htmlspecialchars($pzImg, ENT_QUOTES, 'UTF-8'); ?>"
                                     <?php if ($pzSrcset !== ''): ?>
                                     srcset="<?php echo htmlspecialchars($pzSrcset, ENT_QUOTES, 'UTF-8'); ?>"
                                     sizes="(max-width: 719px) 86vw, (max-width: 1023px) 46vw, 340px"
                                     <?php endif; ?>
                                     alt="<?php echo htmlspecialchars($pzAlt, ENT_QUOTES, 'UTF-8'); ?>"
                                     width="<?php echo (int)$pzW; ?>"
                                     height="<?php echo (int)$pzH; ?>"
                                     loading="lazy"
                                     decoding="async"
                                     fetchpriority="low"
                                     onerror="this.style.display='none'">
                                <?php else: ?>
                                <div class="home-wk-no-photo" aria-hidden="true">🍕</div>
                                <?php endif; ?>
                                <div class="home-wk-scrim" aria-hidden="true"></div>
                                <div class="home-wk-top">
                                    <span class="home-wk-date"><?php echo htmlspecialchars($pzShort, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <div class="home-wk-top-badges">
                                        <?php if (!empty($pz['is_current'])): ?>
                                        <span class="home-wk-pill home-wk-pill--current">¡Esta semana!</span>
                                        <?php endif; ?>
                                        <?php if (!empty($pz['is_vegetarian'])): ?>
                                        <span class="home-wk-pill home-wk-pill--veg">🥬 Vegetariana</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="home-wk-ficha">
                                    <span class="home-wk-kicker"><?php echo !empty($pz['is_current']) ? 'En carta esta semana' : 'Edición semanal'; ?></span>
                                    <h3 class="home-wk-name"><?php echo htmlspecialchars($pzName, ENT_QUOTES, 'UTF-8'); ?></h3>
                                    <span class="home-wk-rule" aria-hidden="true"></span>
                                    <?php if ($pzDesc !== ''): ?>
                                    <p class="home-wk-desc"><?php echo htmlspecialchars($pzDesc, ENT_QUOTES, 'UTF-8'); ?></p>
                                    <?php endif; ?>
                                    <?php if (!empty($wk_cfg['show_ingredients']) && !empty($pzIngs)): ?>
                                    <div class="home-wk-ings">
                                        <?php foreach (array_slice($pzIngs, 0, $maxWkIngs) as $wkIng): ?>
                                        <span class="home-wk-ing"><?php echo htmlspecialchars((string)($wkIng['label'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endforeach; ?>
                                        <?php if (count($pzIngs) > $maxWkIngs): ?>
                                        <span class="home-wk-ing home-wk-ing--more">+<?php echo count($pzIngs) - $maxWkIngs; ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php endif; ?>
                                    <span class="home-wk-more">Ver ficha en el archivo →</span>
                                </div>
                            </a>
                        </article>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($wk_total > 1): ?>
                    <button type="button" class="home-wk-arrow home-wk-arrow--next" aria-label="Siguiente pizza">›</button>
                    <?php endif; ?>
                </div>

                <?php if ($wk_total > 1): ?>
                <div class="home-wk-controls">
                    <div class="home-wk-dots" role="group" aria-label="Elegir pizza semanal">
                        <?php foreach ($wk_items as $wkIdx => $pz): ?>
                        <button type="button"
                                class="home-wk-dot<?php echo $wkIdx === 0 ? ' is-active' : ''; ?>"
                                data-idx="<?php echo $wkIdx; ?>"
                                aria-label="<?php echo htmlspecialchars('Ir a ' . (string)($pz['name'] ?? ('pizza ' . ($wkIdx + 1))), ENT_QUOTES, 'UTF-8'); ?>"
                                aria-pressed="<?php echo $wkIdx === 0 ? 'true' : 'false'; ?>"></button>
                        <?php endforeach; ?>
                    </div>
                    <span class="home-wk-counter" aria-live="polite">1 / <?php echo $wk_total; ?></span>
                </div>
                <?php endif; ?>

                <?php if (!empty($wk_cfg['show_cta']) && trim((string)$wk_cfg['cta_text']) !== ''): ?>
                <div class="home-wk-footer">
                    <a class="home-btn home-btn-secondary" href="archivo" data-cta="ver-archivo-home"><?php echo htmlspecialchars((string)$wk_cfg['cta_text'], ENT_QUOTES, 'UTF-8'); ?></a>
                </div>
                <?php endif; ?>
            </div>
        </section>

        <?php elseif ($secKey === 'carta'): ?>
        <!-- Menu Section (carta resumida; carta completa y pedidos en CARTA_URL) -->
        <section id="carta" class="section home-section home-carta">
            <?php include __DIR__ . '/_home_carta_resumen.php'; ?>
        </section>

        <?php elseif ($secKey === 'resenas' && $home_rating !== null): ?>
        <!-- Social Proof (misma fuente que JSON-LD; se omite si no existe) -->
        <section class="home-section home-social-proof" aria-label="Reseñas de clientes en Google">
            <div class="home-social-card">
                <div class="home-social-meta">
                    <span class="home-social-stars" aria-hidden="true">★</span>
                    <span><strong><?php echo htmlspecialchars(str_replace('.', ',', (string)$home_rating['ratingValue']), ENT_QUOTES, 'UTF-8'); ?> en Google</strong> · <?php echo number_format((int)($home_rating['ratingCount'] ?? $home_rating['reviewCount'] ?? 0), 0, ',', '.'); ?> reseñas</span>
                </div>
                <?php if ($biz_maps_url !== ''): ?>
                    <a class="home-social-link" href="<?php echo htmlspecialchars($biz_maps_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars((string)$home_cfg['resenas']['cta_text'], ENT_QUOTES, 'UTF-8'); ?></a>
                <?php endif; ?>
            </div>
        </section>

        <?php elseif ($secKey === 'tienda' && $has_store_products): ?>
        <!-- Tienda Section (solo cuando hay productos visibles) -->
        <section id="tienda" class="section">
            <div class="menu-container">
                <?php
                $store_is_standalone = false;
                include __DIR__ . '/_store_section.php';
                ?>
            </div>
        </section>

        <?php elseif ($secKey === 'ubicacion'):
            $ubi = $home_cfg['ubicacion'];
        ?>
        <!-- Location Section -->
        <section id="ubicacion" class="section home-section home-ubicacion">
            <div class="home-wrap">
                <div class="home-section-head">
                    <h2 class="home-section-title"><?php echo htmlspecialchars((string)$ubi['title'], ENT_QUOTES, 'UTF-8'); ?></h2>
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
                                <a class="home-btn home-btn-secondary" href="<?php echo htmlspecialchars($biz_maps_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars((string)$ubi['cta_maps_text'], ENT_QUOTES, 'UTF-8'); ?></a>
                            <?php endif; ?>
                            <?php if ($biz_wa_digits !== ''): ?>
                                <a class="home-btn home-btn-wa" href="https://wa.me/<?php echo htmlspecialchars($biz_wa_digits, ENT_QUOTES, 'UTF-8'); ?>?text=Hola%20Arrabbiata%2C%20me%20comunico%20desde%20su%20web%20para%20" target="_blank" rel="noopener"><?php echo htmlspecialchars((string)$ubi['cta_wa_text'], ENT_QUOTES, 'UTF-8'); ?></a>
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
        <?php endif; endforeach; ?>

        <!-- Floating Store Cart (solo cuando hay productos visibles y Tienda activa) -->
        <?php if ($has_store_products): ?>
            <?php include __DIR__ . '/_store_cart.php'; ?>
        <?php endif; ?>
    </div>

    <footer class="home-footer">
        <div class="footer-content">
            <p>Pizzería Arrabbiata · 27 de Abril 798, Alberdi, Córdoba</p>
            <div class="footer-social-icons">
                <?php if ($biz_ig_url !== ''): ?>
                <a href="<?php echo htmlspecialchars($biz_ig_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" aria-label="Instagram de Pizzería Arrabbiata">
                    <img src="ig50.png" alt="Instagram Arrabbiata" width="24" height="24" loading="lazy" decoding="async" fetchpriority="low">
                </a>
                <?php endif; ?>
                <?php if ($biz_maps_url !== ''): ?>
                <a href="<?php echo htmlspecialchars($biz_maps_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" aria-label="Ubicación en Google Maps">
                    <img src="gmaps50.png" alt="Google Maps Arrabbiata" width="24" height="24" loading="lazy" decoding="async" fetchpriority="low">
                </a>
                <?php endif; ?>
                <?php if ($biz_wa_digits !== ''): ?>
                <a href="https://wa.me/<?php echo htmlspecialchars($biz_wa_digits, ENT_QUOTES, 'UTF-8'); ?>?text=Hola%20Arrabbiata%2C%20me%20comunico%20desde%20su%20web%20para%20" target="_blank" rel="noopener" aria-label="WhatsApp de Pizzería Arrabbiata">
                    <img src="wp50.png" alt="WhatsApp Arrabbiata" width="24" height="24" loading="lazy" decoding="async" fetchpriority="low">
                </a>
                <?php endif; ?>
            </div>
        </div>
    </footer>
</div>

<?php if ($home_show_sticky_bar): ?>
<div class="home-mobile-cta" id="homeMobileCta" aria-label="Acceso rápido a la carta">
    <span class="home-mobile-cta-label"><?php echo htmlspecialchars((string)$home_cfg['sticky_cta']['label'], ENT_QUOTES, 'UTF-8'); ?></span>
    <a class="home-btn home-btn-primary" href="<?php echo htmlspecialchars(CARTA_URL, ENT_QUOTES, 'UTF-8'); ?>" data-cta="pedir-barra-sticky"><?php echo htmlspecialchars((string)$home_cfg['sticky_cta']['button_text'], ENT_QUOTES, 'UTF-8'); ?></a>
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

    const motionQuery = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
    let prefersReduced = Boolean(motionQuery && motionQuery.matches);
    const carouselMotionHandlers = [];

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
        if (typeof window.rrbbSetHomeCta === 'function') {
            window.rrbbSetHomeCta(loc);
        }
    });

    const heroVideo = document.querySelector('.home-hero-video[data-src]');
    if (heroVideo && !prefersReduced) {
        const conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
        const saveData = conn && (conn.saveData || conn.effectiveType === 'slow-2g' || conn.effectiveType === '2g');
        if (!saveData) {
            const startHeroVideo = function() {
                if (prefersReduced || heroVideo.dataset.loaded) return;
                heroVideo.dataset.loaded = '1';
                ['pointerdown', 'touchstart', 'scroll'].forEach(function(ev) {
                    window.removeEventListener(ev, startHeroVideo, { passive: true });
                });
                const srcEl = document.createElement('source');
                srcEl.src = heroVideo.getAttribute('data-src');
                srcEl.type = heroVideo.getAttribute('data-type') || 'video/mp4';
                heroVideo.appendChild(srcEl);
                heroVideo.addEventListener('playing', function() {
                    heroVideo.classList.add('is-playing');
                }, { once: true });
                heroVideo.load();
                const p = heroVideo.play();
                if (p && typeof p.catch === 'function') p.catch(function() {});
            };
            const scheduleDesktopVideo = function() {
                if ('requestIdleCallback' in window) {
                    window.requestIdleCallback(startHeroVideo, { timeout: 2500 });
                } else {
                    setTimeout(startHeroVideo, 1200);
                }
            };
            if (window.innerWidth >= 768) {
                if (document.readyState === 'complete') {
                    scheduleDesktopVideo();
                } else {
                    window.addEventListener('load', scheduleDesktopVideo, { once: true });
                }
            } else {
                ['pointerdown', 'touchstart', 'scroll'].forEach(function(ev) {
                    window.addEventListener(ev, startHeroVideo, { passive: true, once: true });
                });
            }
        }
    }

    if (motionQuery) {
        const onMotionChange = function(ev) {
            prefersReduced = Boolean(ev.matches);
            if (prefersReduced && heroVideo) {
                try { heroVideo.pause(); } catch (e) {}
                heroVideo.classList.remove('is-playing');
            }
            carouselMotionHandlers.forEach(function(fn) { fn(prefersReduced); });
        };
        if (typeof motionQuery.addEventListener === 'function') {
            motionQuery.addEventListener('change', onMotionChange);
        } else if (typeof motionQuery.addListener === 'function') {
            motionQuery.addListener(onMotionChange);
        }
    }

    document.querySelectorAll('.home-wk-carousel').forEach(function(carousel) {
        const track = carousel.querySelector('.home-wk-track');
        if (!track) return;
        const slides = Array.from(track.querySelectorAll('.home-wk-slide'));
        if (!slides.length) return;

        const sec = carousel.closest('.home-semanales') || carousel.parentNode;
        const prevBtn = carousel.querySelector('.home-wk-arrow--prev');
        const nextBtn = carousel.querySelector('.home-wk-arrow--next');
        const controls = sec ? sec.querySelector('.home-wk-controls') : null;
        const dots = controls ? Array.from(controls.querySelectorAll('.home-wk-dot')) : [];
        const counterEl = controls ? controls.querySelector('.home-wk-counter') : null;

        let activeIdx = 0;
        let rafPending = false;
        let measurePending = false;
        let hasOverflow = false;
        let autoplayTimer = null;
        let isPaused = false;
        let isInView = true;
        let slideOffsets = [];
        let maxScrollLeft = 0;
        const baseAutoplay = carousel.getAttribute('data-autoplay') === '1';

        function slideTargetLeft(idx) {
            const clamped = Math.max(0, Math.min(slides.length - 1, idx));
            return slideOffsets[clamped] || 0;
        }

        function updateUi(idx) {
            if (activeIdx === idx && (!dots.length || dots[idx].classList.contains('is-active'))) return;
            activeIdx = idx;
            dots.forEach(function(d, i) {
                const on = (i === idx);
                d.classList.toggle('is-active', on);
                d.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            if (counterEl) {
                counterEl.textContent = (idx + 1) + ' / ' + slides.length;
            }
        }

        function syncActiveFromScroll() {
            const cur = track.scrollLeft;
            let bestIdx = 0;
            let bestDist = Infinity;
            for (let i = 0; i < slideOffsets.length; i++) {
                const d = Math.abs(slideOffsets[i] - cur);
                if (d < bestDist) {
                    bestDist = d;
                    bestIdx = i;
                }
            }
            updateUi(bestIdx);
        }

        function goTo(idx) {
            const clamped = Math.max(0, Math.min(slides.length - 1, idx));
            const left = (clamped === slides.length - 1)
                ? Math.min(slideTargetLeft(clamped), maxScrollLeft)
                : slideTargetLeft(clamped);
            track.scrollTo({ left: left, behavior: prefersReduced ? 'auto' : 'smooth' });
            updateUi(clamped);
        }

        function step(delta) {
            if (!hasOverflow) return;
            const cur = track.scrollLeft;
            const atStart = cur <= 6;
            const atEnd = cur >= maxScrollLeft - 6;
            if (delta > 0) {
                if (atEnd || activeIdx >= slides.length - 1) {
                    goTo(0);
                } else {
                    goTo(activeIdx + 1);
                }
            } else {
                if (atStart || activeIdx <= 0) {
                    goTo(slides.length - 1);
                } else {
                    goTo(activeIdx - 1);
                }
            }
        }

        function stopAutoplay() {
            if (autoplayTimer) {
                clearInterval(autoplayTimer);
                autoplayTimer = null;
            }
        }

        function startAutoplay() {
            stopAutoplay();
            if (!baseAutoplay || prefersReduced || !hasOverflow || isPaused || !isInView || document.hidden) return;
            autoplayTimer = setInterval(function() {
                step(1);
            }, 6000);
        }

        function measureSlides() {
            const baseLeft = slides[0] ? slides[0].offsetLeft : 0;
            slideOffsets = slides.map(function(s) {
                return Math.max(0, s.offsetLeft - baseLeft);
            });
            maxScrollLeft = Math.max(0, track.scrollWidth - track.clientWidth);
            hasOverflow = maxScrollLeft > 4;
            if (prevBtn) prevBtn.hidden = !hasOverflow;
            if (nextBtn) nextBtn.hidden = !hasOverflow;
            if (controls) controls.hidden = !hasOverflow || slides.length <= 1;
            if (hasOverflow) {
                startAutoplay();
            } else {
                stopAutoplay();
            }
            syncActiveFromScroll();
        }

        function scheduleMeasure() {
            if (measurePending) return;
            measurePending = true;
            window.requestAnimationFrame(function() {
                measurePending = false;
                measureSlides();
            });
        }

        carouselMotionHandlers.push(function(reducedNow) {
            if (reducedNow) stopAutoplay();
            else startAutoplay();
        });

        track.addEventListener('scroll', function() {
            if (rafPending) return;
            rafPending = true;
            window.requestAnimationFrame(function() {
                rafPending = false;
                syncActiveFromScroll();
            });
        }, { passive: true });

        if (prevBtn) {
            prevBtn.addEventListener('click', function() {
                step(-1);
                startAutoplay();
            });
        }
        if (nextBtn) {
            nextBtn.addEventListener('click', function() {
                step(1);
                startAutoplay();
            });
        }
        dots.forEach(function(dot) {
            dot.addEventListener('click', function() {
                const target = Number(dot.dataset.idx);
                if (!Number.isNaN(target)) {
                    goTo(target);
                    startAutoplay();
                }
            });
        });

        carousel.addEventListener('keydown', function(e) {
            if (e.key === 'ArrowLeft') {
                e.preventDefault();
                step(-1);
                startAutoplay();
            } else if (e.key === 'ArrowRight') {
                e.preventDefault();
                step(1);
                startAutoplay();
            }
        });

        ['mouseenter', 'focusin', 'pointerdown', 'touchstart'].forEach(function(ev) {
            carousel.addEventListener(ev, function() {
                isPaused = true;
                stopAutoplay();
            }, { passive: true });
        });
        carousel.addEventListener('mouseleave', function() {
            isPaused = false;
            startAutoplay();
        });
        carousel.addEventListener('focusout', function() {
            setTimeout(function() {
                if (!carousel.contains(document.activeElement)) {
                    isPaused = false;
                    startAutoplay();
                }
            }, 0);
        });
        document.addEventListener('visibilitychange', function() {
            if (document.hidden) {
                stopAutoplay();
            } else {
                startAutoplay();
            }
        });

        if ('IntersectionObserver' in window) {
            const carouselIo = new IntersectionObserver(function(entries) {
                entries.forEach(function(entry) {
                    isInView = entry.isIntersecting;
                    if (isInView) startAutoplay();
                    else stopAutoplay();
                });
            }, { threshold: 0.15 });
            carouselIo.observe(carousel);
        }

        if ('ResizeObserver' in window) {
            const ro = new ResizeObserver(scheduleMeasure);
            ro.observe(track);
        } else {
            window.addEventListener('resize', scheduleMeasure, { passive: true });
        }

        measureSlides();
    });
});
</script>
</body>
</html>
