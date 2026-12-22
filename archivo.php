<?php
/**
 * archivo.php — Galería pública de Pizzas de la Semana (arrabbiata.com.ar/archivo).
 *
 * Muestra las pizzas históricas de 2022 en adelante, permite filtrar por año,
 * búsqueda e ingredientes múltiples, ver ficha completa y votar de 1 a 5 estrellas
 * revelando el puntaje únicamente después de emitir el voto.
 */

declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/_archivo_data.php';
require_once __DIR__ . '/_archivo_votes_helpers.php';

date_default_timezone_set('America/Argentina/Cordoba');

header('X-Content-Type-Options: nosniff');

$votesConfig     = (isset($config) && is_array($config)) ? $config : null;
$votesConfigured = rrbbVotesIsConfigured($votesConfig);
$voterCtx        = rrbbGetVoterContext($votesConfig, false);

$catalog = rrbbArchivoLoadCatalog($pdo);
$pizzas  = $catalog['pizzas'];
$allKeys = array_column($pizzas, 'key');

// Normalizar basePrefix incluso bajo rutas amigables /archivo/{año}/{slug}
$scriptName = (string)($_SERVER['SCRIPT_NAME'] ?? '/archivo.php');
$scriptDir  = (basename($scriptName) === 'archivo.php')
    ? rtrim(str_replace('\\', '/', dirname($scriptName)), '/')
    : '';
$basePath   = ($scriptDir === '' || $scriptDir === '.') ? '' : $scriptDir;
$basePrefix = $basePath . '/';

// Detectar modo de vista (/archivo, /archivo/{año}/{slug}, ?pizza= legado, o 404)
$reqPath    = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
$relReqPath = ($basePath !== '' && strpos($reqPath, $basePath . '/') === 0)
    ? substr($reqPath, strlen($basePath))
    : $reqPath;
$archYear   = (int)($_GET['arch_year'] ?? 0);
$archSlug   = strtolower(trim((string)($_GET['arch_slug'] ?? '')));
$legacyKey  = trim((string)($_GET['pizza'] ?? ''));

if ($archYear === 0 && $archSlug === '' && preg_match('#^/archivo/(\d{4})/([a-zA-Z0-9_-]+)(/?)$#i', $relReqPath, $mPath)) {
    if ($mPath[3] === '/') {
        header('HTTP/1.1 301 Moved Permanently');
        header('Location: ' . $basePrefix . 'archivo/' . $mPath[1] . '/' . strtolower($mPath[2]));
        exit;
    }
    $archYear = (int)$mPath[1];
    $archSlug = strtolower($mPath[2]);
}

$viewMode        = 'gallery'; // 'gallery' | 'detail' | 'not_found'
$detailPizza     = null;
$detailNeighbors = ['prev' => null, 'next' => null, 'related' => []];

if ($legacyKey !== '') {
    $routeRes = rrbbArchivoResolvePizzaRoute($catalog, 0, '', $pdo, $legacyKey);
    if ($routeRes['status'] === 'redirect' && !empty($routeRes['target'])) {
        header('HTTP/1.1 301 Moved Permanently');
        header('Location: ' . $basePrefix . ltrim((string)$routeRes['target'], '/'));
        exit;
    }
    $viewMode = 'not_found';
} elseif ($archYear > 0 || $archSlug !== '' || preg_match('#^/archivo/.+#i', $relReqPath)) {
    $routeRes = rrbbArchivoResolvePizzaRoute($catalog, $archYear, $archSlug, $pdo);
    if ($routeRes['status'] === 'redirect' && !empty($routeRes['target'])) {
        header('HTTP/1.1 301 Moved Permanently');
        header('Location: ' . $basePrefix . ltrim((string)$routeRes['target'], '/'));
        exit;
    }
    if ($routeRes['status'] === 'found' && is_array($routeRes['pizza'])) {
        $viewMode        = 'detail';
        $detailPizza     = $routeRes['pizza'];
        $detailNeighbors = rrbbArchivoRelatedPizzas($catalog, $detailPizza, 4);
    } else {
        $viewMode = 'not_found';
    }
}

if ($viewMode === 'not_found') {
    http_response_code(404);
}

$isPersonalized = ($votesConfigured && !empty($voterCtx['has_cookie']));
if ($viewMode === 'not_found' || $isPersonalized) {
    header('Cache-Control: private, no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
} else {
    header('Cache-Control: public, max-age=300, stale-while-revalidate=60');
}

$revealedRatings = [];
if ($votesConfigured) {
    try {
        $targetPizzas = ($viewMode === 'detail' && $detailPizza) ? [$detailPizza] : $pizzas;
        $keysToLoad   = [];
        $aliasToCanon = [];
        foreach ($targetPizzas as $tpz) {
            $pk = (string)($tpz['key'] ?? '');
            if ($pk === '') continue;
            $keysToLoad[] = $pk;
            $aliasToCanon[$pk] = $pk;
            foreach ($tpz['legacy_keys'] ?? [] as $lk) {
                $lks = (string)$lk;
                if ($lks !== '') {
                    $keysToLoad[] = $lks;
                    $aliasToCanon[$lks] ??= $pk;
                }
            }
        }
        $keysToLoad = array_values(array_unique($keysToLoad));
        $rawRevealed = rrbbGetRevealedRatingsForVoter($pdo, $voterCtx, $keysToLoad);
        foreach ($rawRevealed as $rk => $rv) {
            $ck = $aliasToCanon[$rk] ?? $rk;
            if (!isset($revealedRatings[$ck])) {
                $revealedRatings[$ck] = $rv;
            }
        }
    } catch (Throwable $e) {
        error_log('archivo votes load: ' . $e->getMessage());
        $revealedRatings = [];
    }
}

$cssVer       = (int)(@filemtime(__DIR__ . '/archivo.css') ?: 1);
$cartaUrl     = 'https://carta.arrabbiata.com.ar/';
$tiendaUrl    = 'https://tienda.arrabbiata.com.ar/';
$voteEndpoint = $basePrefix . 'archivo_vote.php';

// Imagen destacada fallback para Open Graph / Twitter
$defaultOgImage = 'https://arrabbiata.com.ar/Uploads/Img005.webp';
foreach ($pizzas as $pz) {
    if (!empty($pz['has_photo']) && !empty($pz['img'])) {
        $defaultOgImage = rrbbNormalizeAbsUrl((string)$pz['img']);
        break;
    }
}

$stats     = $catalog['stats'];
$years     = $catalog['years'];
$yearRange = '';
if (!empty($stats['year_min']) && !empty($stats['year_max'])) {
    $yearRange = ($stats['year_min'] === $stats['year_max'])
        ? (string)$stats['year_min']
        : ($stats['year_min'] . '–' . $stats['year_max']);
}

// Payload público para JS (NUNCA incluye promedios ni conteos de pizzas no votadas)
$clientPizzas = [];
if ($viewMode === 'detail' && $detailPizza) {
    $pk = $detailPizza['key'];
    $clientPizzas[] = [
        'key'                => $pk,
        'slug'               => $detailPizza['slug'],
        'url_path'           => $detailPizza['url_path'],
        'name'               => $detailPizza['name'],
        'year'               => $detailPizza['year'],
        'week_start'         => $detailPizza['week_start'],
        'week_short'         => $detailPizza['week_short'],
        'week_label'         => $detailPizza['week_label'],
        'description'        => $detailPizza['description'],
        'ingredients'        => $detailPizza['ingredients'],
        'ingredients_detail' => $detailPizza['ingredients_detail'] ?? [],
        'img'                => $detailPizza['img'],
        'img_srcset'         => $detailPizza['img_srcset'],
        'img_alt'            => $detailPizza['img_alt'],
        'has_photo'          => $detailPizza['has_photo'],
        'has_vegan'          => $detailPizza['has_vegan'],
        'is_vegetarian'      => !empty($detailPizza['is_vegetarian']),
        'is_current'         => $detailPizza['is_current'],
        'rating'             => $revealedRatings[$pk] ?? null,
    ];
} else {
    foreach ($pizzas as $pz) {
        $pk = $pz['key'];
        $clientPizzas[] = [
            'key'                => $pk,
            'slug'               => $pz['slug'],
            'url_path'           => $pz['url_path'],
            'name'               => $pz['name'],
            'year'               => $pz['year'],
            'week_start'         => $pz['week_start'],
            'week_short'         => $pz['week_short'],
            'week_label'         => $pz['week_label'],
            'description'        => $pz['description'],
            'ingredients'        => $pz['ingredients'],
            'ingredients_detail' => $pz['ingredients_detail'] ?? [],
            'img'                => $pz['img'],
            'img_srcset'         => $pz['img_srcset'],
            'img_alt'            => $pz['img_alt'],
            'has_photo'          => $pz['has_photo'],
            'has_vegan'          => $pz['has_vegan'],
            'is_vegetarian'      => !empty($pz['is_vegetarian']),
            'is_current'         => $pz['is_current'],
            'rating'             => $revealedRatings[$pk] ?? null,
        ];
    }
}

$clientPayload = [
    'view_mode'     => $viewMode,
    'detail_key'    => $detailPizza['key'] ?? null,
    'pizzas'        => $clientPizzas,
    'ingredients'   => $catalog['ingredients'],
    'years'         => $years,
    'stats'         => $stats,
    'vote_endpoint' => $voteEndpoint,
    'votes_enabled' => $votesConfigured,
    'carta_url'     => $cartaUrl,
    'base_prefix'   => $basePrefix,
];

// Metadatos SEO según modo de vista
$hasFilterParams = false;
foreach (['q', 'anio', 'year', 'ing', 'foto', 'photo', 'veg', 'orden', 'sort', 'page'] as $fpKey) {
    if (isset($_GET[$fpKey]) && trim((string)$_GET[$fpKey]) !== '') {
        $hasFilterParams = true;
        break;
    }
}

if ($viewMode === 'detail' && $detailPizza) {
    $isIndexable   = rrbbArchivoIsIndexablePizza($detailPizza);
    $canonicalUrl  = 'https://arrabbiata.com.ar' . $detailPizza['url_path'];
    $metaRobots    = $isIndexable ? 'index, follow' : 'noindex, follow';
    $pageTitle     = $detailPizza['name'] . ' (' . $detailPizza['year'] . ') — Pizza de la Semana | Pizzería Arrabbiata';
    $ingLabelsList = array_column($detailPizza['ingredients'] ?? [], 'label');
    $descBase      = trim((string)$detailPizza['description']);
    if ($descBase === '') {
        $descBase = 'Edición limitada ' . $detailPizza['week_label'] . ($ingLabelsList ? ' con ' . implode(', ', array_slice($ingLabelsList, 0, 5)) : '') . ' en Pizzería Arrabbiata, Alberdi, Córdoba.';
    } else {
        $descBase = $detailPizza['week_label'] . ' · ' . $descBase;
    }
    $pageDesc    = mb_strlen($descBase, 'UTF-8') > 158 ? (mb_substr($descBase, 0, 155, 'UTF-8') . '...') : $descBase;
    $ogTitle     = $detailPizza['name'] . ' — Pizzería Arrabbiata';
    $ogDesc      = $pageDesc;
    $ogUrl       = $canonicalUrl;
    $ogImage     = (!empty($detailPizza['has_photo']) && !empty($detailPizza['img']))
        ? rrbbNormalizeAbsUrl((string)$detailPizza['img'])
        : $defaultOgImage;
    $ogImageAlt  = (string)$detailPizza['img_alt'];
} elseif ($viewMode === 'not_found') {
    $canonicalUrl = '';
    $metaRobots   = 'noindex, follow';
    $pageTitle    = 'Pizza no encontrada | Archivo — Pizzería Arrabbiata';
    $pageDesc     = 'La ficha de pizza solicitada no existe o fue movida. Explorá todas las pizzas de la semana de Pizzería Arrabbiata.';
    $ogTitle      = $pageTitle;
    $ogDesc       = $pageDesc;
    $ogUrl        = 'https://arrabbiata.com.ar/archivo';
    $ogImage      = $defaultOgImage;
    $ogImageAlt   = 'Archivo de Pizzas de la Semana de Pizzería Arrabbiata';
} else {
    $canonicalUrl = 'https://arrabbiata.com.ar/archivo';
    $metaRobots   = $hasFilterParams ? 'noindex, follow' : 'index, follow';
    $pageTitle    = 'Archivo de Pizzas de la Semana | Pizzería Arrabbiata Córdoba';
    $pageDesc     = 'Explorá el archivo histórico de las pizzas de la semana de Pizzería Arrabbiata en Alberdi, Córdoba. Filtrá por ingredientes, mirá las fotos y puntuá tus favoritas.';
    $ogTitle      = 'Archivo de Pizzas de la Semana — Pizzería Arrabbiata';
    $ogDesc       = 'Todas las ediciones especiales de jueves a domingo en Alberdi, Córdoba. Filtrá por ingredientes y dejá tu puntaje.';
    $ogUrl        = $canonicalUrl;
    $ogImage      = $defaultOgImage;
    $ogImageAlt   = 'Archivo de Pizzas de la Semana de Pizzería Arrabbiata';
}

$headSchemas = [];
if ($viewMode === 'gallery') {
    $headSchemas = rrbbBuildArchivoCollectionSchemas($pizzas);
} elseif ($viewMode === 'detail' && $detailPizza) {
    $headSchemas = rrbbBuildArchivoPizzaSchemas($detailPizza);
}

$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

$analytics_source            = 'archivo';
$track_endpoint              = $basePrefix . 'carta/track.php';
$analytics_defer_third_party = true;

$h = static fn($s): string => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es-AR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $h($pageTitle); ?></title>
    <meta name="description" content="<?php echo $h($pageDesc); ?>">
    <meta name="robots" content="<?php echo $h($metaRobots); ?>">
<?php if ($canonicalUrl !== ''): ?>
    <link rel="canonical" href="<?php echo $h($canonicalUrl); ?>">
<?php endif; ?>
    <link rel="icon" type="image/png" href="<?php echo $h($basePrefix . 'favicon.png'); ?>">
<?php require __DIR__ . '/_analytics.php'; ?>
    <!-- Open Graph -->
    <meta property="og:type" content="<?php echo $viewMode === 'detail' ? 'article' : 'website'; ?>">
    <meta property="og:locale" content="es_AR">
    <meta property="og:site_name" content="Pizzería Arrabbiata">
    <meta property="og:title" content="<?php echo $h($ogTitle); ?>">
    <meta property="og:description" content="<?php echo $h($ogDesc); ?>">
    <meta property="og:url" content="<?php echo $h($ogUrl); ?>">
    <meta property="og:image" content="<?php echo $h($ogImage); ?>">
    <meta property="og:image:alt" content="<?php echo $h($ogImageAlt); ?>">
    <!-- Twitter -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo $h($ogTitle); ?>">
    <meta name="twitter:description" content="<?php echo $h($ogDesc); ?>">
    <meta name="twitter:image" content="<?php echo $h($ogImage); ?>">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" href="<?php echo $h($basePrefix . 'rrbb.woff2'); ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?php echo $h($basePrefix . 'archivo.css?v=' . $cssVer); ?>">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap"></noscript>

<?php foreach ($headSchemas as $schemaObj): ?>
    <script type="application/ld+json"><?php echo json_encode($schemaObj, $jsonFlags); ?></script>
<?php endforeach; ?>
</head>
<body class="archivo-page">
<?php renderAnalyticsBodyNoscript(); ?>
    <a class="arch-skip-link" href="#arch-main">Saltar al contenido principal</a>
    <div id="arch-sr-announce" class="arch-sr-only" aria-live="polite" aria-atomic="true"></div>

    <nav class="arch-nav" aria-label="Navegación principal">
        <ul>
            <li><a href="<?php echo $h($basePrefix); ?>">Inicio</a></li>
            <li><a href="<?php echo $h($basePrefix . 'archivo'); ?>" class="is-active" aria-current="page">Archivo</a></li>
            <li><a href="<?php echo $h($tiendaUrl); ?>">Tienda</a></li>
            <li><a href="<?php echo $h($cartaUrl); ?>" class="arch-nav-cta" data-cta="pedir-archivo-nav">Pedir</a></li>
        </ul>
    </nav>

<?php if ($viewMode === 'detail' && $detailPizza):
    $__dp      = $detailPizza;
    $__dpIngs  = is_array($__dp['ingredients'] ?? null) ? $__dp['ingredients'] : [];
    $__dpDet   = is_array($__dp['ingredients_detail'] ?? null) ? $__dp['ingredients_detail'] : [];
    $__dpUrl   = $basePrefix . ltrim((string)$__dp['url_path'], '/');
    $__relPrev = $detailNeighbors['prev'] ?? null;
    $__relNext = $detailNeighbors['next'] ?? null;
    $__related = is_array($detailNeighbors['related'] ?? null) ? $detailNeighbors['related'] : [];
?>
    <header class="arch-hero arch-detail-hero">
        <div class="arch-hero-inner">
            <nav class="arch-breadcrumb" aria-label="Migas de pan">
                <a href="<?php echo $h($basePrefix); ?>">Inicio</a>
                <span aria-hidden="true">/</span>
                <a href="<?php echo $h($basePrefix . 'archivo'); ?>">Archivo</a>
                <span aria-hidden="true">/</span>
                <a href="<?php echo $h($basePrefix . 'archivo?anio=' . (int)$__dp['year']); ?>"><?php echo (int)$__dp['year']; ?></a>
                <span aria-hidden="true">/</span>
                <span aria-current="page"><?php echo $h($__dp['name']); ?></span>
            </nav>
            <p class="arch-kicker">Pizza de la Semana · Edición <?php echo (int)$__dp['year']; ?></p>
        </div>
    </header>

    <main id="arch-main" class="arch-main">
        <article class="arch-detail-card">
            <div class="arch-detail-media">
                <?php if (!empty($__dp['has_photo']) && !empty($__dp['img'])): ?>
                <img src="<?php echo $h($__dp['img']); ?>"
                     <?php if (!empty($__dp['img_srcset'])): ?>
                     srcset="<?php echo $h($__dp['img_srcset']); ?>"
                     sizes="(max-width: 820px) 94vw, 460px"
                     <?php endif; ?>
                     alt="<?php echo $h($__dp['img_alt']); ?>"
                     width="800"
                     height="800">
                <?php else: ?>
                <div class="arch-no-photo">
                    <span class="arch-no-photo-label"><?php echo $h($__dp['name']); ?></span>
                    <span class="arch-no-photo-sub">Edición de archivo · <?php echo $h($__dp['week_label']); ?></span>
                </div>
                <?php endif; ?>
            </div>

            <div class="arch-detail-body">
                <div class="arch-detail-meta">
                    <time class="arch-detail-date" datetime="<?php echo $h($__dp['week_start']); ?>"><?php echo $h($__dp['week_label']); ?></time>
                    <?php if (!empty($__dp['is_current'])): ?>
                    <span class="arch-detail-badge arch-detail-badge--current">¡En carta esta semana!</span>
                    <?php endif; ?>
                    <?php if (!empty($__dp['is_vegetarian'])): ?>
                    <span class="arch-detail-badge">🥬 Vegetariana</span>
                    <?php endif; ?>
                    <?php if (!empty($__dp['has_vegan'])): ?>
                    <span class="arch-detail-badge">🌱 Opción vegana</span>
                    <?php endif; ?>
                </div>

                <h1 class="arch-detail-title"><?php echo $h($__dp['name']); ?></h1>

                <p class="arch-detail-desc">
                    <?php echo $h($__dp['description'] !== '' ? $__dp['description'] : 'Pizza especial semanal de Pizzería Arrabbiata en Alberdi, Córdoba.'); ?>
                </p>

                <?php if (!empty($__dpIngs)): ?>
                <div class="arch-detail-ings">
                    <h2>Ingredientes principales</h2>
                    <div class="arch-detail-ing-links">
                        <?php foreach ($__dpIngs as $__ing): ?>
                        <a class="arch-detail-ing-link" href="<?php echo $h($basePrefix . 'archivo?ing=' . rawurlencode((string)$__ing['slug'])); ?>">
                            <?php echo $h($__ing['label']); ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <?php if (!empty($__dpDet)): ?>
                    <p class="arch-modal-desc" style="font-size:.9rem;margin-top:10px;">
                        Detalle completo: <?php echo $h(implode(', ', $__dpDet)); ?>
                    </p>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <div class="arch-rating" id="arch-detail-rating" data-rating-key="<?php echo $h($__dp['key']); ?>">
                    <noscript>
                        <p class="arch-rating-hint">Activá JavaScript para puntuar esta pizza del 1 al 5.</p>
                    </noscript>
                </div>

                <div class="arch-detail-actions">
                    <?php if (!empty($__dp['is_current'])): ?>
                    <a href="<?php echo $h($cartaUrl); ?>" class="arch-btn-primary" data-cta="pedir-archivo-ficha">Pedirla ahora en la carta →</a>
                    <?php endif; ?>
                    <a href="<?php echo $h($basePrefix . 'archivo'); ?>" class="arch-btn-secondary">← Explorar todo el Archivo</a>
                    <a href="<?php echo $h($basePrefix . 'archivo?anio=' . (int)$__dp['year']); ?>" class="arch-btn-secondary">Ver pizzas <?php echo (int)$__dp['year']; ?></a>
                </div>
            </div>
        </article>

        <?php if ($__relPrev || $__relNext): ?>
        <nav class="arch-detail-pager" aria-label="Ediciones cercanas">
            <?php if ($__relPrev): ?>
            <a class="arch-pager-link" href="<?php echo $h($basePrefix . ltrim((string)$__relPrev['url_path'], '/')); ?>">
                <span class="arch-pager-label">← Edición anterior</span>
                <strong><?php echo $h($__relPrev['name']); ?></strong>
                <small><?php echo $h($__relPrev['week_short']); ?></small>
            </a>
            <?php endif; ?>
            <?php if ($__relNext): ?>
            <a class="arch-pager-link" href="<?php echo $h($basePrefix . ltrim((string)$__relNext['url_path'], '/')); ?>">
                <span class="arch-pager-label">Edición posterior →</span>
                <strong><?php echo $h($__relNext['name']); ?></strong>
                <small><?php echo $h($__relNext['week_short']); ?></small>
            </a>
            <?php endif; ?>
        </nav>
        <?php endif; ?>

        <?php if (!empty($__related)): ?>
        <section class="arch-related" aria-label="Pizzas relacionadas">
            <h2>Otras pizzas semanales relacionadas</h2>
            <div class="arch-grid">
                <?php foreach ($__related as $__rp):
                    $__rpUrl = $basePrefix . ltrim((string)$__rp['url_path'], '/');
                ?>
                <article class="arch-card">
                    <a class="arch-card-media" href="<?php echo $h($__rpUrl); ?>">
                        <?php if (!empty($__rp['has_photo']) && !empty($__rp['img'])): ?>
                        <img src="<?php echo $h($__rp['img']); ?>"
                             <?php if (!empty($__rp['img_srcset'])): ?>srcset="<?php echo $h($__rp['img_srcset']); ?>" sizes="(max-width: 640px) 92vw, 320px"<?php endif; ?>
                             alt="<?php echo $h($__rp['img_alt']); ?>"
                             width="640" height="640" loading="lazy" decoding="async">
                        <?php else: ?>
                        <div class="arch-no-photo"><span class="arch-no-photo-label"><?php echo $h($__rp['name']); ?></span></div>
                        <?php endif; ?>
                    </a>
                    <div class="arch-card-body">
                        <a class="arch-card-title-link" href="<?php echo $h($__rpUrl); ?>">
                            <h3 class="arch-card-title"><?php echo $h($__rp['name']); ?></h3>
                        </a>
                        <div class="arch-card-week"><?php echo $h($__rp['week_label']); ?></div>
                        <?php if ($__rp['description'] !== ''): ?>
                        <p class="arch-card-desc"><?php echo $h($__rp['description']); ?></p>
                        <?php endif; ?>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
    </main>

<?php elseif ($viewMode === 'not_found'): ?>
    <header class="arch-hero arch-detail-hero">
        <div class="arch-hero-inner">
            <nav class="arch-breadcrumb" aria-label="Migas de pan">
                <a href="<?php echo $h($basePrefix); ?>">Inicio</a>
                <span aria-hidden="true">/</span>
                <a href="<?php echo $h($basePrefix . 'archivo'); ?>">Archivo</a>
                <span aria-hidden="true">/</span>
                <span aria-current="page">No encontrada</span>
            </nav>
            <p class="arch-kicker">Archivo histórico · 404</p>
        </div>
    </header>

    <main id="arch-main" class="arch-main">
        <div class="arch-404-card">
            <h1>Esta pizza no está en el archivo</h1>
            <p>La URL solicitada no corresponde a ninguna pizza semanal registrada o fue dada de baja.</p>
            <p style="margin-top:16px;">
                <a href="<?php echo $h($basePrefix . 'archivo'); ?>" class="arch-btn-primary">Volver al Archivo completo</a>
            </p>
        </div>
    </main>

<?php else: ?>
    <header class="arch-hero">
        <div class="arch-hero-inner">
            <p class="arch-kicker">Pizzería Arrabbiata · Alberdi, Córdoba</p>
            <h1>Archivo de Pizzas de la Semana</h1>
            <p class="arch-hero-sub">Cada jueves a domingo encendemos el horno con una pizza especial fuera de carta. Recorré las ediciones pasadas, filtrá por ingrediente y dejá tu puntaje.</p>
            <?php if ($stats['total_pizzas'] > 0): ?>
            <p class="arch-hero-meta">
                <span><?php echo (int)$stats['total_pizzas']; ?> pizzas registradas</span>
                <span class="arch-hero-sep" aria-hidden="true">·</span>
                <span><?php echo (int)$stats['total_ingredients']; ?> ingredientes</span>
                <?php if ($yearRange !== ''): ?>
                <span class="arch-hero-sep" aria-hidden="true">·</span>
                <span>Temporadas <?php echo $h($yearRange); ?></span>
                <?php endif; ?>
            </p>
            <?php endif; ?>
        </div>
    </header>

    <main id="arch-main" class="arch-main">
        <section class="arch-controls" aria-label="Filtros de búsqueda">
            <div class="arch-controls-top">
                <div class="arch-search-box">
                    <svg class="arch-search-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                        <circle cx="11" cy="11" r="7.5"></circle>
                        <path d="M20 20l-4.2-4.2" stroke-linecap="round"></path>
                    </svg>
                    <label for="arch-search" class="arch-sr-only">Buscar pizza o ingrediente</label>
                    <input type="search" id="arch-search" class="arch-search-input" placeholder="Buscar por nombre, descripción o ingrediente..." autocomplete="off">
                    <button type="button" id="arch-search-clear" class="arch-search-clear" aria-label="Limpiar búsqueda" hidden>×</button>
                </div>

                <div class="arch-years" id="arch-year-pills" role="group" aria-label="Filtrar por año"></div>

                <button type="button" id="arch-only-photo" class="arch-pill arch-pill--photo" aria-pressed="false">Solo con foto</button>

                <button type="button" id="arch-only-veg" class="arch-pill arch-pill--veg" aria-pressed="false" title="Pizzas sin carnes (pueden incluir quesos, huevo o miel)">🥬 Solo vegetarianas</button>

                <div class="arch-sort-wrap">
                    <label for="arch-sort" class="arch-sr-only">Ordenar resultados</label>
                    <select id="arch-sort" class="arch-sort-select">
                        <option value="newest">Más recientes</option>
                        <option value="oldest">Más antiguas</option>
                        <option value="alpha">Nombre A–Z</option>
                    </select>
                </div>
            </div>

            <div class="arch-ing-section">
                <div class="arch-ing-head">
                    <span class="arch-ing-title">Filtrar por ingredientes</span>
                    <button type="button" id="arch-ing-drawer-btn" class="arch-ing-toggle" aria-expanded="false" aria-controls="arch-ing-drawer">
                        Todos los ingredientes (<?php echo (int)$stats['total_ingredients']; ?>)
                    </button>
                </div>
                <div class="arch-ing-chips" id="arch-quick-ings"></div>
                <div class="arch-ing-drawer" id="arch-ing-drawer" hidden>
                    <div class="arch-ing-drawer-top">
                        <label for="arch-ing-search" class="arch-sr-only">Buscar en la lista de ingredientes</label>
                        <input type="search" id="arch-ing-search" class="arch-ing-filter-input" placeholder="Buscar ingrediente (ej. burrata, gorgonzola, miel...)" autocomplete="off">
                        <span id="arch-ing-drawer-count" class="arch-rating-count"></span>
                    </div>
                    <div class="arch-ing-drawer-list" id="arch-all-ings"></div>
                </div>
            </div>

            <div class="arch-active-bar">
                <span id="arch-results-count" class="arch-results-count" aria-live="polite"></span>
                <div id="arch-active-chips" class="arch-active-chips"></div>
                <button type="button" id="arch-clear-all" class="arch-clear-btn" hidden>Limpiar filtros</button>
            </div>
        </section>

        <section aria-label="Galería de pizzas">
            <div class="arch-grid" id="arch-grid">
                <?php foreach (array_slice($pizzas, 0, 24) as $pz):
                    $__pzUrl = $basePrefix . ltrim((string)$pz['url_path'], '/');
                ?>
                <article class="arch-card arch-card--ssr">
                    <a class="arch-card-media" href="<?php echo $h($__pzUrl); ?>">
                        <?php if (!empty($pz['has_photo']) && !empty($pz['img'])): ?>
                        <img src="<?php echo $h($pz['img']); ?>"
                             <?php if (!empty($pz['img_srcset'])): ?>srcset="<?php echo $h($pz['img_srcset']); ?>" sizes="(max-width: 640px) 92vw, 360px"<?php endif; ?>
                             alt="<?php echo $h($pz['img_alt']); ?>"
                             width="640" height="640" loading="lazy" decoding="async">
                        <?php else: ?>
                        <div class="arch-no-photo">
                            <span class="arch-no-photo-label"><?php echo $h($pz['name']); ?></span>
                            <span class="arch-no-photo-sub">Edición de archivo</span>
                        </div>
                        <?php endif; ?>
                    </a>
                    <div class="arch-card-body">
                        <a class="arch-card-title-link" href="<?php echo $h($__pzUrl); ?>">
                            <h2 class="arch-card-title"><?php echo $h($pz['name']); ?></h2>
                        </a>
                        <div class="arch-card-week"><?php echo $h($pz['week_label']); ?></div>
                        <?php if ($pz['description'] !== ''): ?>
                        <p class="arch-card-desc"><?php echo $h($pz['description']); ?></p>
                        <?php endif; ?>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>

            <div class="arch-empty" id="arch-empty" hidden>
                <h2>No encontramos pizzas con esos filtros</h2>
                <p>Probá quitando alguno de los filtros seleccionados o cambiando el año.</p>
                <button type="button" id="arch-empty-clear" class="arch-btn-primary">Limpiar todos los filtros</button>
            </div>

            <div class="arch-load-more-wrap" id="arch-load-more-wrap" hidden>
                <span id="arch-load-more-info" class="arch-rating-count"></span>
                <button type="button" id="arch-load-more-btn" class="arch-load-more-btn"></button>
            </div>
        </section>

        <noscript>
            <p>Podés abrir cualquier pizza en su página individual para ver ingredientes y detalles completos.</p>
        </noscript>
    </main>

    <div class="arch-modal" id="arch-modal" role="dialog" aria-modal="true" aria-labelledby="arch-modal-title" hidden>
        <div class="arch-modal-dialog">
            <div class="arch-modal-topbar">
                <div class="arch-modal-nav">
                    <button type="button" id="arch-modal-prev" class="arch-icon-btn" aria-label="Pizza anterior">←</button>
                    <button type="button" id="arch-modal-next" class="arch-icon-btn" aria-label="Siguiente pizza">→</button>
                </div>
                <button type="button" id="arch-modal-close" class="arch-icon-btn" aria-label="Cerrar ficha">✕</button>
            </div>
            <div class="arch-modal-media" id="arch-modal-media"></div>
            <div class="arch-modal-body">
                <span class="arch-modal-week" id="arch-modal-week"></span>
                <h2 class="arch-modal-title" id="arch-modal-title"></h2>
                <p class="arch-modal-desc" id="arch-modal-desc"></p>
                <div id="arch-modal-ings-wrap">
                    <div class="arch-modal-subhead">Ingredientes (tocá uno para filtrar)</div>
                    <div class="arch-card-ings" id="arch-modal-ings"></div>
                    <p class="arch-modal-desc" id="arch-modal-ings-detail" style="font-size:.85rem;margin-top:8px" hidden></p>
                </div>
                <div class="arch-rating" id="arch-modal-rating"></div>
                <div class="arch-detail-actions">
                    <a id="arch-modal-permalink" href="<?php echo $h($basePrefix . 'archivo'); ?>" class="arch-btn-secondary">Abrir página permanente →</a>
                    <div class="arch-modal-cta" id="arch-modal-cta" hidden>
                        <a href="<?php echo $h($cartaUrl); ?>" class="arch-btn-primary" data-cta="pedir-archivo-modal">Pedirla ahora en la carta →</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

    <footer class="arch-footer">
        <div class="arch-footer-inner">
            <p>Pizzería Arrabbiata · 27 de Abril 798, Alberdi, Córdoba</p>
            <div class="arch-footer-links">
                <a href="<?php echo $h($basePrefix); ?>">Inicio</a>
                <a href="<?php echo $h($cartaUrl); ?>">Nuestra Carta</a>
                <a href="<?php echo $h($tiendaUrl); ?>">Tienda</a>
            </div>
            <div class="arch-footer-social">
                <a href="https://www.instagram.com/arrabbiata.pizza" target="_blank" rel="noopener" aria-label="Instagram de Pizzería Arrabbiata">
                    <img src="<?php echo $h($basePrefix . 'ig50.png'); ?>" alt="Instagram Arrabbiata" width="24" height="24" loading="lazy">
                </a>
                <a href="https://maps.app.goo.gl/8QyHubKUr5CT2bC68" target="_blank" rel="noopener" aria-label="Ubicación en Google Maps">
                    <img src="<?php echo $h($basePrefix . 'gmaps50.png'); ?>" alt="Google Maps Arrabbiata" width="24" height="24" loading="lazy">
                </a>
                <a href="https://wa.me/5493517548030?text=Hola%20Arrabbiata%2C%20te%20consulto%20por%20el%20archivo%20de%20pizzas%20" target="_blank" rel="noopener" aria-label="WhatsApp de Pizzería Arrabbiata">
                    <img src="<?php echo $h($basePrefix . 'wp50.png'); ?>" alt="WhatsApp Arrabbiata" width="24" height="24" loading="lazy">
                </a>
            </div>
        </div>
    </footer>

    <script id="arch-data" type="application/json"><?php echo json_encode($clientPayload, $jsonFlags); ?></script>
    <script>
    (function() {
        'use strict';

        var dataEl = document.getElementById('arch-data');
        if (!dataEl) return;
        var DATA = JSON.parse(dataEl.textContent || '{}');
        var ALL_PIZZAS = Array.isArray(DATA.pizzas) ? DATA.pizzas : [];
        var ALL_INGS = Array.isArray(DATA.ingredients) ? DATA.ingredients : [];
        var ALL_YEARS = Array.isArray(DATA.years) ? DATA.years : [];
        var VOTE_ENDPOINT = DATA.vote_endpoint || 'archivo_vote.php';

        var PAGE_SIZE = 24;
        var RATING_LABELS = ['', '1/5 · Floja', '2/5 · Zafa', '3/5 · Buena', '4/5 · Muy buena', '5/5 · Tremenda'];

        var pizzaByKey = {};
        var ingLabelBySlug = {};
        ALL_INGS.forEach(function(ing) {
            ingLabelBySlug[ing.slug] = ing.label;
        });

        function normText(str) {
            var s = String(str || '').toLowerCase();
            if (s.normalize) {
                s = s.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            }
            return s.replace(/\s+/g, ' ').trim();
        }

        ALL_PIZZAS.forEach(function(pz) {
            pizzaByKey[pz.key] = pz;
            pz._ingSet = {};
            var ingSearchParts = [];
            (pz.ingredients || []).forEach(function(ing) {
                pz._ingSet[ing.slug] = true;
                ingSearchParts.push(ing.label);
            });
            (pz.ingredients_detail || []).forEach(function(t) { ingSearchParts.push(t); });
            pz._searchText = normText([pz.name, pz.description, pz.week_label, ingSearchParts.join(' ')].join(' '));
        });

        var state = {
            q: '',
            year: 'all',
            ings: [],
            onlyPhoto: false,
            onlyVeg: false,
            sort: 'newest',
            limit: PAGE_SIZE,
            filtered: [],
            modalKey: null
        };

        var pendingVotes = {};
        var gradSeq = 0;
        var lastTriggerEl = null;

        // DOM refs
        var elSearch        = document.getElementById('arch-search');
        var elSearchClear   = document.getElementById('arch-search-clear');
        var elYearPills     = document.getElementById('arch-year-pills');
        var elOnlyPhoto     = document.getElementById('arch-only-photo');
        var elOnlyVeg       = document.getElementById('arch-only-veg');
        var elSort          = document.getElementById('arch-sort');
        var elQuickIngs     = document.getElementById('arch-quick-ings');
        var elIngDrawerBtn  = document.getElementById('arch-ing-drawer-btn');
        var elIngDrawer     = document.getElementById('arch-ing-drawer');
        var elIngSearch     = document.getElementById('arch-ing-search');
        var elIngDrawerCnt  = document.getElementById('arch-ing-drawer-count');
        var elAllIngs       = document.getElementById('arch-all-ings');
        var elResultsCount  = document.getElementById('arch-results-count');
        var elActiveChips   = document.getElementById('arch-active-chips');
        var elClearAll      = document.getElementById('arch-clear-all');
        var elGrid          = document.getElementById('arch-grid');
        var elEmpty         = document.getElementById('arch-empty');
        var elEmptyClear    = document.getElementById('arch-empty-clear');
        var elLoadMoreWrap  = document.getElementById('arch-load-more-wrap');
        var elLoadMoreInfo  = document.getElementById('arch-load-more-info');
        var elLoadMoreBtn   = document.getElementById('arch-load-more-btn');

        var elModal         = document.getElementById('arch-modal');
        var elModalClose    = document.getElementById('arch-modal-close');
        var elModalPrev     = document.getElementById('arch-modal-prev');
        var elModalNext     = document.getElementById('arch-modal-next');
        var elModalMedia    = document.getElementById('arch-modal-media');
        var elModalWeek     = document.getElementById('arch-modal-week');
        var elModalTitle    = document.getElementById('arch-modal-title');
        var elModalDesc     = document.getElementById('arch-modal-desc');
        var elModalIngsWrap = document.getElementById('arch-modal-ings-wrap');
        var elModalIngs     = document.getElementById('arch-modal-ings');
        var elModalRating   = document.getElementById('arch-modal-rating');
        var elModalCta      = document.getElementById('arch-modal-cta');
        var elModalPermalink = document.getElementById('arch-modal-permalink');

        function buildPizzaHref(pz) {
            var bp = (DATA.base_prefix || '/').replace(/\/+$/, '/');
            var path = String((pz && pz.url_path) || ('archivo?pizza=' + encodeURIComponent(pz ? pz.key : '')));
            return bp + path.replace(/^\/+/, '');
        }

        function readUrlParams() {
            if (!window.URLSearchParams) return;
            var sp = new URLSearchParams(window.location.search);
            var q = sp.get('q');
            if (q) state.q = q;
            var yr = sp.get('anio') || sp.get('year');
            if (yr && ALL_YEARS.indexOf(Number(yr)) !== -1) state.year = Number(yr);
            var ing = sp.get('ing');
            if (ing) {
                ing.split(',').forEach(function(slug) {
                    slug = slug.trim();
                    if (slug && ingLabelBySlug[slug] && state.ings.indexOf(slug) === -1) {
                        state.ings.push(slug);
                    }
                });
            }
            if (sp.get('foto') === '1' || sp.get('photo') === '1') state.onlyPhoto = true;
            if (sp.get('veg') === '1') state.onlyVeg = true;
            var ord = sp.get('orden') || sp.get('sort');
            if (ord === 'oldest' || ord === 'alpha' || ord === 'newest') state.sort = ord;
        }

        function syncUrlParams() {
            if (DATA.view_mode !== 'gallery') return;
            if (!window.history || !window.history.replaceState || !window.URLSearchParams) return;
            var sp = new URLSearchParams();
            if (state.q.trim() !== '') sp.set('q', state.q.trim());
            if (state.year !== 'all') sp.set('anio', String(state.year));
            if (state.ings.length) sp.set('ing', state.ings.join(','));
            if (state.onlyPhoto) sp.set('foto', '1');
            if (state.onlyVeg) sp.set('veg', '1');
            if (state.sort !== 'newest') sp.set('orden', state.sort);
            var qs = sp.toString();
            var nextUrl = window.location.pathname + (qs ? '?' + qs : '') + window.location.hash;
            window.history.replaceState(null, '', nextUrl);
        }

        function createSvgEl(tag, attrs) {
            var el = document.createElementNS('http://www.w3.org/2000/svg', tag);
            Object.keys(attrs || {}).forEach(function(k) {
                el.setAttribute(k, String(attrs[k]));
            });
            return el;
        }

        function buildStarSvg(fillPct, sizeClass) {
            var svg = createSvgEl('svg', { viewBox: '0 0 24 24', 'aria-hidden': 'true', class: sizeClass || 'arch-star-svg' });
            var pathD = 'M12 2.4l2.92 5.92 6.53.95-4.72 4.6 1.11 6.5L12 17.3l-5.84 3.07 1.11-6.5-4.72-4.6 6.53-.95L12 2.4z';
            if (fillPct >= 1) {
                svg.appendChild(createSvgEl('path', { d: pathD, fill: '#F59E0B' }));
            } else if (fillPct <= 0) {
                svg.appendChild(createSvgEl('path', { d: pathD, fill: '#DDD0B8' }));
            } else {
                var gid = 'arch-sg-' + (++gradSeq);
                var defs = createSvgEl('defs');
                var lg = createSvgEl('linearGradient', { id: gid, x1: '0%', y1: '0%', x2: '100%', y2: '0%' });
                var pct = Math.round(fillPct * 100) + '%';
                lg.appendChild(createSvgEl('stop', { offset: pct, 'stop-color': '#F59E0B' }));
                lg.appendChild(createSvgEl('stop', { offset: pct, 'stop-color': '#DDD0B8' }));
                defs.appendChild(lg);
                svg.appendChild(defs);
                svg.appendChild(createSvgEl('path', { d: pathD, fill: 'url(#' + gid + ')' }));
            }
            return svg;
        }

        function buildNoPhotoPlaceholder(pz) {
            var box = document.createElement('div');
            box.className = 'arch-no-photo';
            var svg = createSvgEl('svg', { viewBox: '0 0 48 48', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'aria-hidden': 'true' });
            svg.appendChild(createSvgEl('path', { d: 'M24 6L41 37C30.5 42 17.5 42 7 37L24 6Z', 'stroke-linejoin': 'round' }));
            svg.appendChild(createSvgEl('path', { d: 'M11 31C19 35 29 35 37 31', 'stroke-linecap': 'round' }));
            svg.appendChild(createSvgEl('circle', { cx: '22', cy: '22', r: '2.3' }));
            svg.appendChild(createSvgEl('circle', { cx: '28', cy: '26', r: '2.3' }));
            svg.appendChild(createSvgEl('circle', { cx: '18', cy: '27', r: '1.8' }));
            box.appendChild(svg);

            var lbl = document.createElement('span');
            lbl.className = 'arch-no-photo-label';
            lbl.textContent = pz.name;
            box.appendChild(lbl);

            var sub = document.createElement('span');
            sub.className = 'arch-no-photo-sub';
            sub.textContent = 'Edición de archivo';
            box.appendChild(sub);
            return box;
        }

        function populateMediaContainer(container, pz, includeOverlayBadges) {
            container.innerHTML = '';
            if (pz.has_photo && pz.img) {
                var img = document.createElement('img');
                img.src = pz.img;
                if (pz.img_srcset) {
                    img.srcset = pz.img_srcset;
                    img.sizes = includeOverlayBadges ? '(max-width: 640px) 92vw, 360px' : '(max-width: 640px) 94vw, 600px';
                }
                img.alt = pz.img_alt || pz.name;
                img.loading = 'lazy';
                img.decoding = 'async';
                img.addEventListener('error', function() {
                    if (img.parentNode) {
                        img.parentNode.replaceChild(buildNoPhotoPlaceholder(pz), img);
                    }
                });
                container.appendChild(img);
            } else {
                container.appendChild(buildNoPhotoPlaceholder(pz));
            }

            if (includeOverlayBadges) {
                var dateBadge = document.createElement('span');
                dateBadge.className = 'arch-date-badge';
                dateBadge.textContent = pz.week_short;
                container.appendChild(dateBadge);

                if (pz.is_current) {
                    var curBadge = document.createElement('span');
                    curBadge.className = 'arch-current-badge';
                    curBadge.textContent = '¡Esta semana!';
                    container.appendChild(curBadge);
                }

                if (pz.is_vegetarian || pz.has_vegan) {
                    var btmBadges = document.createElement('div');
                    btmBadges.className = 'arch-media-badges-bottom';
                    if (pz.is_vegetarian) {
                        var vegetarianBadge = document.createElement('span');
                        vegetarianBadge.className = 'arch-veg-badge';
                        vegetarianBadge.title = 'Sin carnes';
                        vegetarianBadge.textContent = '🥬 Vegetariana';
                        btmBadges.appendChild(vegetarianBadge);
                    }
                    if (pz.has_vegan) {
                        var vegBadge = document.createElement('span');
                        vegBadge.className = 'arch-vegan-badge';
                        vegBadge.textContent = '🌿 Opción vegana';
                        btmBadges.appendChild(vegBadge);
                    }
                    container.appendChild(btmBadges);
                }
            }
        }

        function renderRatingSlot(container, pz) {
            container.innerHTML = '';
            container.dataset.ratingKey = pz.key;

            if (pz.rating && typeof pz.rating.avg === 'number') {
                container.className = 'arch-rating arch-rating--revealed' + (pz.rating.fresh ? ' is-fresh' : '');

                var row = document.createElement('div');
                row.className = 'arch-rating-row arch-rating-revealed';

                var starsDisp = document.createElement('div');
                starsDisp.className = 'arch-stars-display';
                starsDisp.setAttribute('aria-label', 'Puntaje promedio: ' + pz.rating.avg.toFixed(1).replace('.', ',') + ' de 5');
                for (var s = 1; s <= 5; s++) {
                    var fill = Math.max(0, Math.min(1, pz.rating.avg - (s - 1)));
                    starsDisp.appendChild(buildStarSvg(fill, 'arch-star-svg'));
                }
                row.appendChild(starsDisp);

                var statsEl = document.createElement('div');
                statsEl.className = 'arch-rating-stats';
                var avgEl = document.createElement('strong');
                avgEl.className = 'arch-rating-avg';
                avgEl.textContent = pz.rating.avg.toFixed(1).replace('.', ',');
                var cntEl = document.createElement('span');
                cntEl.className = 'arch-rating-count';
                var vCount = Number(pz.rating.votes || 0);
                cntEl.textContent = '(' + vCount + (vCount === 1 ? ' voto)' : ' votos)');
                statsEl.appendChild(avgEl);
                statsEl.appendChild(cntEl);
                row.appendChild(statsEl);
                container.appendChild(row);

                var mine = document.createElement('div');
                mine.className = 'arch-rating-mine';
                mine.textContent = 'Tu voto: ' + pz.rating.my_vote + ' ★' + (pz.rating.already_voted ? ' · Ya habías votado esta pizza' : '');
                container.appendChild(mine);
                return;
            }

            container.className = 'arch-rating';
            if (DATA.votes_enabled === false) {
                var disabledHint = document.createElement('span');
                disabledHint.className = 'arch-rating-hint';
                disabledHint.textContent = 'Votaciones temporalmente deshabilitadas.';
                container.appendChild(disabledHint);
                return;
            }
            var inputRow = document.createElement('div');
            inputRow.className = 'arch-rating-row';

            var starsWrap = document.createElement('div');
            starsWrap.className = 'arch-stars-input';
            starsWrap.setAttribute('role', 'group');
            starsWrap.setAttribute('aria-label', 'Puntuar ' + pz.name + ' de 1 a 5 estrellas');

            var hint = document.createElement('span');
            hint.className = 'arch-rating-hint';
            hint.textContent = 'Puntuá para ver el puntaje';

            var starBtns = [];
            function setHoverPreview(n) {
                starBtns.forEach(function(b, idx) {
                    b.classList.toggle('is-hover', idx < n);
                    b.classList.toggle('is-active-hover', idx + 1 === n);
                });
                if (n > 0) {
                    hint.className = 'arch-rating-hint';
                    hint.textContent = RATING_LABELS[n] || (n + '/5');
                } else if (!pendingVotes[pz.key]) {
                    hint.className = 'arch-rating-hint';
                    hint.textContent = 'Puntuá para ver el puntaje';
                }
            }

            for (var r = 1; r <= 5; r++) {
                (function(val) {
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'arch-star-btn';
                    btn.dataset.rating = String(val);
                    btn.setAttribute('aria-label', val + (val === 1 ? ' estrella' : ' estrellas') + ' (' + (RATING_LABELS[val] || val) + ')');
                    var starIcon = createSvgEl('svg', { viewBox: '0 0 24 24', 'aria-hidden': 'true' });
                    starIcon.appendChild(createSvgEl('path', { d: 'M12 2.4l2.92 5.92 6.53.95-4.72 4.6 1.11 6.5L12 17.3l-5.84 3.07 1.11-6.5-4.72-4.6 6.53-.95L12 2.4z' }));
                    btn.appendChild(starIcon);

                    btn.addEventListener('mouseenter', function() { setHoverPreview(val); });
                    btn.addEventListener('focus', function() { setHoverPreview(val); });
                    btn.addEventListener('mouseleave', function() { setHoverPreview(0); });
                    btn.addEventListener('blur', function() { setHoverPreview(0); });
                    btn.addEventListener('keydown', function(ev) {
                        var nextIdx = -1;
                        if (ev.key === 'ArrowRight' || ev.key === 'ArrowUp') {
                            ev.preventDefault();
                            nextIdx = Math.min(4, val);
                        } else if (ev.key === 'ArrowLeft' || ev.key === 'ArrowDown') {
                            ev.preventDefault();
                            nextIdx = Math.max(0, val - 2);
                        } else if (ev.key === 'Home') {
                            ev.preventDefault();
                            nextIdx = 0;
                        } else if (ev.key === 'End') {
                            ev.preventDefault();
                            nextIdx = 4;
                        }
                        if (nextIdx >= 0 && starBtns[nextIdx]) {
                            starBtns[nextIdx].focus();
                        }
                    });
                    btn.addEventListener('click', function(ev) {
                        ev.stopPropagation();
                        submitVote(pz, val, starBtns, hint);
                    });

                    starBtns.push(btn);
                    starsWrap.appendChild(btn);
                })(r);
            }

            inputRow.appendChild(starsWrap);
            container.appendChild(inputRow);
            container.appendChild(hint);
        }

        function syncAllRatingSlotsForKey(key) {
            document.querySelectorAll('.arch-rating').forEach(function(slot) {
                if (slot.dataset.ratingKey === key && pizzaByKey[key]) {
                    renderRatingSlot(slot, pizzaByKey[key]);
                }
            });
            if (pizzaByKey[key] && pizzaByKey[key].rating) {
                pizzaByKey[key].rating.fresh = false;
            }
        }

        function submitVote(pz, rating, starBtns, hintEl) {
            if (pendingVotes[pz.key] || pz.rating) return;
            pendingVotes[pz.key] = true;
            starBtns.forEach(function(b) { b.disabled = true; });
            hintEl.className = 'arch-rating-hint';
            hintEl.textContent = 'Guardando tu voto...';

            fetch(VOTE_ENDPOINT, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ pizza_key: pz.key, rating: rating })
            })
            .then(function(res) {
                return res.json().catch(function() { return { ok: false, error: 'Respuesta inválida.' }; }).then(function(body) {
                    return { status: res.status, body: body };
                });
            })
            .then(function(out) {
                delete pendingVotes[pz.key];
                if (!out.body || !out.body.ok) {
                    starBtns.forEach(function(b) { b.disabled = false; });
                    hintEl.className = 'arch-rating-hint is-error';
                    hintEl.textContent = (out.body && out.body.error) ? out.body.error : 'No se pudo guardar. Probá de nuevo.';
                    return;
                }
                pz.rating = {
                    my_vote: Number(out.body.my_vote),
                    avg: Number(out.body.avg),
                    votes: Number(out.body.votes),
                    already_voted: !!out.body.already_voted,
                    fresh: true
                };
                syncAllRatingSlotsForKey(pz.key);
                window.dataLayer = window.dataLayer || [];
                window.dataLayer.push({
                    event: 'archivo_vote',
                    pizza_name: pz.name,
                    rating: pz.rating.my_vote
                });
            })
            .catch(function() {
                delete pendingVotes[pz.key];
                starBtns.forEach(function(b) { b.disabled = false; });
                hintEl.className = 'arch-rating-hint is-error';
                hintEl.textContent = 'Sin conexión. Probá de nuevo.';
            });
        }

        function matchesBaseFilters(pz) {
            if (state.year !== 'all' && Number(pz.year) !== Number(state.year)) return false;
            if (state.onlyPhoto && !pz.has_photo) return false;
            if (state.onlyVeg && !pz.is_vegetarian) return false;
            var qNorm = normText(state.q);
            if (qNorm !== '') {
                var words = qNorm.split(' ');
                for (var i = 0; i < words.length; i++) {
                    if (words[i] && pz._searchText.indexOf(words[i]) === -1) return false;
                }
            }
            return true;
        }

        function matchesAllFilters(pz) {
            if (!matchesBaseFilters(pz)) return false;
            for (var i = 0; i < state.ings.length; i++) {
                if (!pz._ingSet[state.ings[i]]) return false;
            }
            return true;
        }

        function toggleIngredient(slug) {
            var idx = state.ings.indexOf(slug);
            if (idx === -1) {
                state.ings.push(slug);
            } else {
                state.ings.splice(idx, 1);
            }
            state.limit = PAGE_SIZE;
            applyAndRender();
        }

        function clearAllFilters() {
            state.q = '';
            state.year = 'all';
            state.ings = [];
            state.onlyPhoto = false;
            state.onlyVeg = false;
            state.limit = PAGE_SIZE;
            elSearch.value = '';
            applyAndRender();
        }

        function renderYearPills() {
            elYearPills.innerHTML = '';
            var opts = ['all'].concat(ALL_YEARS);
            opts.forEach(function(yr) {
                var btn = document.createElement('button');
                btn.type = 'button';
                var active = (yr === 'all' && state.year === 'all') || (Number(yr) === Number(state.year));
                btn.className = 'arch-pill' + (active ? ' is-active' : '');
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                btn.textContent = yr === 'all' ? 'Todos' : String(yr);
                btn.addEventListener('click', function() {
                    state.year = yr === 'all' ? 'all' : Number(yr);
                    state.limit = PAGE_SIZE;
                    applyAndRender();
                });
                elYearPills.appendChild(btn);
            });
        }

        function computeDynamicIngCounts() {
            var counts = {};
            state.filtered.forEach(function(pz) {
                (pz.ingredients || []).forEach(function(ing) {
                    counts[ing.slug] = (counts[ing.slug] || 0) + 1;
                });
            });
            return counts;
        }

        function renderIngredientControls() {
            var dynCounts = computeDynamicIngCounts();

            function buildChip(ing) {
                var selected = state.ings.indexOf(ing.slug) !== -1;
                var cnt = dynCounts[ing.slug] || 0;
                var chip = document.createElement('button');
                chip.type = 'button';
                chip.className = 'arch-ing-chip' + (selected ? ' is-selected' : (cnt === 0 ? ' is-dim' : ''));
                chip.setAttribute('aria-pressed', selected ? 'true' : 'false');
                chip.textContent = ing.label + ' ';
                var badge = document.createElement('span');
                badge.className = 'arch-ing-cnt';
                badge.textContent = '(' + cnt + ')';
                chip.appendChild(badge);
                chip.addEventListener('click', function() {
                    toggleIngredient(ing.slug);
                });
                return chip;
            }

            elQuickIngs.innerHTML = '';
            ALL_INGS.slice(0, 14).forEach(function(ing) {
                elQuickIngs.appendChild(buildChip(ing));
            });

            // También mostrar seleccionados que no estén entre los 14 rápidos
            state.ings.forEach(function(slug) {
                var inQuick = false;
                for (var i = 0; i < Math.min(14, ALL_INGS.length); i++) {
                    if (ALL_INGS[i].slug === slug) { inQuick = true; break; }
                }
                if (!inQuick && ingLabelBySlug[slug]) {
                    elQuickIngs.appendChild(buildChip({ slug: slug, label: ingLabelBySlug[slug], count: dynCounts[slug] || 0 }));
                }
            });

            renderDrawerIngredients(dynCounts);
        }

        function renderDrawerIngredients(dynCounts) {
            if (!dynCounts) dynCounts = computeDynamicIngCounts();
            var qIng = normText(elIngSearch.value || '');
            elAllIngs.innerHTML = '';
            var shown = 0;
            ALL_INGS.forEach(function(ing) {
                if (qIng !== '' && normText(ing.label).indexOf(qIng) === -1) return;
                shown++;
                var selected = state.ings.indexOf(ing.slug) !== -1;
                var cnt = dynCounts[ing.slug] || 0;
                var chip = document.createElement('button');
                chip.type = 'button';
                chip.className = 'arch-ing-chip' + (selected ? ' is-selected' : (cnt === 0 ? ' is-dim' : ''));
                chip.setAttribute('aria-pressed', selected ? 'true' : 'false');
                chip.textContent = ing.label + ' ';
                var badge = document.createElement('span');
                badge.className = 'arch-ing-cnt';
                badge.textContent = '(' + cnt + ')';
                chip.appendChild(badge);
                chip.addEventListener('click', function() {
                    toggleIngredient(ing.slug);
                });
                elAllIngs.appendChild(chip);
            });
            elIngDrawerCnt.textContent = shown + ' de ' + ALL_INGS.length + ' ingredientes';
        }

        function renderActiveBar() {
            var total = ALL_PIZZAS.length;
            var matched = state.filtered.length;
            elResultsCount.textContent = 'Mostrando ' + matched + ' de ' + total + (total === 1 ? ' pizza' : ' pizzas');

            elActiveChips.innerHTML = '';
            var hasAny = false;

            function addRemovableTag(label, onRemove) {
                hasAny = true;
                var tag = document.createElement('button');
                tag.type = 'button';
                tag.className = 'arch-active-tag';
                tag.textContent = label + ' ×';
                tag.addEventListener('click', onRemove);
                elActiveChips.appendChild(tag);
            }

            if (state.year !== 'all') {
                addRemovableTag('Año ' + state.year, function() {
                    state.year = 'all';
                    state.limit = PAGE_SIZE;
                    applyAndRender();
                });
            }
            if (state.onlyPhoto) {
                addRemovableTag('Solo con foto', function() {
                    state.onlyPhoto = false;
                    state.limit = PAGE_SIZE;
                    applyAndRender();
                });
            }
            if (state.onlyVeg) {
                addRemovableTag('Solo vegetarianas (sin carnes)', function() {
                    state.onlyVeg = false;
                    state.limit = PAGE_SIZE;
                    applyAndRender();
                });
            }
            if (state.q.trim() !== '') {
                addRemovableTag('“' + state.q.trim() + '”', function() {
                    state.q = '';
                    elSearch.value = '';
                    state.limit = PAGE_SIZE;
                    applyAndRender();
                });
            }
            state.ings.forEach(function(slug) {
                addRemovableTag(ingLabelBySlug[slug] || slug, function() {
                    toggleIngredient(slug);
                });
            });

            elClearAll.hidden = !hasAny;
        }

        function renderGrid() {
            if (!elGrid) return;
            elGrid.innerHTML = '';
            var list = state.filtered;

            if (!list.length) {
                elEmpty.hidden = false;
                elLoadMoreWrap.hidden = true;
                return;
            }

            elEmpty.hidden = true;
            var visible = list.slice(0, state.limit);

            var frag = document.createDocumentFragment();
            visible.forEach(function(pz) {
                var card = document.createElement('article');
                card.className = 'arch-card';
                var pizzaHref = buildPizzaHref(pz);

                var mediaLink = document.createElement('a');
                mediaLink.className = 'arch-card-media';
                mediaLink.href = pizzaHref;
                mediaLink.setAttribute('aria-label', 'Ver página de ' + pz.name);
                populateMediaContainer(mediaLink, pz, true);
                card.appendChild(mediaLink);

                var body = document.createElement('div');
                body.className = 'arch-card-body';

                var titleLink = document.createElement('a');
                titleLink.className = 'arch-card-title-link';
                titleLink.href = pizzaHref;
                var h2 = document.createElement('h2');
                h2.className = 'arch-card-title';
                h2.textContent = pz.name;
                titleLink.appendChild(h2);
                body.appendChild(titleLink);

                var weekEl = document.createElement('div');
                weekEl.className = 'arch-card-week';
                weekEl.textContent = pz.week_label;
                body.appendChild(weekEl);

                if (pz.description) {
                    var descEl = document.createElement('p');
                    descEl.className = 'arch-card-desc';
                    descEl.textContent = pz.description;
                    body.appendChild(descEl);
                }

                if (pz.ingredients && pz.ingredients.length) {
                    var ingsWrap = document.createElement('div');
                    ingsWrap.className = 'arch-card-ings';
                    var maxChips = 6;
                    pz.ingredients.slice(0, maxChips).forEach(function(ing) {
                        var ib = document.createElement('button');
                        ib.type = 'button';
                        var isSel = state.ings.indexOf(ing.slug) !== -1;
                        ib.className = 'arch-card-ing' + (isSel ? ' is-active' : '');
                        ib.textContent = ing.label;
                        ib.setAttribute('aria-pressed', isSel ? 'true' : 'false');
                        ib.addEventListener('click', function(ev) {
                            ev.stopPropagation();
                            toggleIngredient(ing.slug);
                        });
                        ingsWrap.appendChild(ib);
                    });
                    if (pz.ingredients.length > maxChips) {
                        var moreBtn = document.createElement('button');
                        moreBtn.type = 'button';
                        moreBtn.className = 'arch-card-ing arch-card-ing--more';
                        moreBtn.textContent = '+' + (pz.ingredients.length - maxChips) + ' más';
                        moreBtn.addEventListener('click', function() {
                            openModal(pz.key, moreBtn);
                        });
                        ingsWrap.appendChild(moreBtn);
                    }
                    body.appendChild(ingsWrap);
                }

                var quickRow = document.createElement('div');
                quickRow.className = 'arch-card-quick-row';
                var perma = document.createElement('a');
                perma.className = 'arch-card-permalink';
                perma.href = pizzaHref;
                perma.textContent = 'Ver ficha →';
                var quickBtn = document.createElement('button');
                quickBtn.type = 'button';
                quickBtn.className = 'arch-card-quickbtn';
                quickBtn.textContent = 'Vista rápida';
                quickBtn.setAttribute('aria-label', 'Vista rápida de ' + pz.name);
                quickBtn.addEventListener('click', function() {
                    openModal(pz.key, quickBtn);
                });
                quickRow.appendChild(perma);
                quickRow.appendChild(quickBtn);
                body.appendChild(quickRow);

                card.appendChild(body);

                var ratingSlot = document.createElement('div');
                renderRatingSlot(ratingSlot, pz);
                card.appendChild(ratingSlot);

                frag.appendChild(card);
            });
            elGrid.appendChild(frag);

            if (visible.length < list.length) {
                var rem = list.length - visible.length;
                elLoadMoreWrap.hidden = false;
                elLoadMoreInfo.textContent = 'Viendo ' + visible.length + ' de ' + list.length + ' pizzas';
                elLoadMoreBtn.textContent = 'Ver más pizzas (quedan ' + rem + ')';
            } else {
                elLoadMoreWrap.hidden = true;
            }
        }

        function applyAndRender() {
            var matched = ALL_PIZZAS.filter(matchesAllFilters);
            if (state.sort === 'oldest') {
                matched.sort(function(a, b) {
                    return a.week_start.localeCompare(b.week_start) || a.name.localeCompare(b.name, 'es');
                });
            } else if (state.sort === 'alpha') {
                matched.sort(function(a, b) {
                    return a.name.localeCompare(b.name, 'es') || b.week_start.localeCompare(a.week_start);
                });
            } else {
                matched.sort(function(a, b) {
                    return b.week_start.localeCompare(a.week_start) || a.name.localeCompare(b.name, 'es');
                });
            }
            state.filtered = matched;

            elSearchClear.hidden = (state.q.trim() === '');
            elOnlyPhoto.setAttribute('aria-pressed', state.onlyPhoto ? 'true' : 'false');
            if (elOnlyVeg) elOnlyVeg.setAttribute('aria-pressed', state.onlyVeg ? 'true' : 'false');
            elSort.value = state.sort;

            renderYearPills();
            renderIngredientControls();
            renderActiveBar();
            renderGrid();
            syncUrlParams();
        }

        var elSrAnnounce = document.getElementById('arch-sr-announce');
        function announceSr(msg) {
            if (!elSrAnnounce) return;
            elSrAnnounce.textContent = '';
            window.requestAnimationFrame(function() {
                elSrAnnounce.textContent = String(msg || '');
            });
        }

        function setBackgroundInert(active) {
            document.querySelectorAll('.arch-nav, .arch-hero, #arch-main, .arch-footer').forEach(function(el) {
                if (!el) return;
                if (active) {
                    el.setAttribute('aria-hidden', 'true');
                    try { el.inert = true; } catch (_) {}
                } else {
                    el.removeAttribute('aria-hidden');
                    try { el.inert = false; } catch (_) {}
                }
            });
        }

        function getModalFocusables() {
            if (!elModal || elModal.hidden) return [];
            var nodes = elModal.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])');
            var list = [];
            for (var i = 0; i < nodes.length; i++) {
                var el = nodes[i];
                if (el.closest('[hidden]')) continue;
                var style = window.getComputedStyle(el);
                if (style.display === 'none' || style.visibility === 'hidden') continue;
                list.push(el);
            }
            return list;
        }

        var lastTrackedQuickKey = '';
        var lastTrackedQuickAt  = 0;

        function openModal(key, triggerEl) {
            if (!elModal) return;
            var pz = pizzaByKey[key];
            if (!pz) return;
            if (triggerEl) {
                lastTriggerEl = triggerEl;
            } else if (!state.modalKey && document.activeElement instanceof HTMLElement) {
                lastTriggerEl = document.activeElement;
            }
            state.modalKey = key;

            var nowQv = Date.now();
            if (typeof window.rrbbTrackBeacon === 'function' && (lastTrackedQuickKey !== pz.key || (nowQv - lastTrackedQuickAt) >= 2500)) {
                lastTrackedQuickKey = pz.key;
                lastTrackedQuickAt  = nowQv;
                window.rrbbTrackBeacon({
                    type: 'funnel',
                    step: 'archivo_quick_view',
                    item_name: pz.key
                });
            }

            populateMediaContainer(elModalMedia, pz, false);
            elModalWeek.textContent = pz.week_label
                + (pz.is_current ? ' · ¡En carta esta semana!' : '')
                + (pz.is_vegetarian ? ' · Vegetariana (sin carnes)' : '')
                + (pz.has_vegan ? ' · Opción vegana' : '');
            elModalTitle.textContent = pz.name;
            elModalDesc.textContent = pz.description || 'Pizza especial semanal de Pizzería Arrabbiata.';

            elModalIngs.innerHTML = '';
            var elIngDetail = document.getElementById('arch-modal-ings-detail');
            if (elIngDetail) {
                var det = pz.ingredients_detail || [];
                elIngDetail.hidden = !det.length;
                elIngDetail.textContent = det.length ? 'Lleva: ' + det.join(', ') : '';
            }
            if (pz.ingredients && pz.ingredients.length) {
                elModalIngsWrap.hidden = false;
                pz.ingredients.forEach(function(ing) {
                    var chip = document.createElement('button');
                    chip.type = 'button';
                    var isSel = state.ings.indexOf(ing.slug) !== -1;
                    chip.className = 'arch-card-ing' + (isSel ? ' is-active' : '');
                    chip.textContent = ing.label;
                    chip.setAttribute('aria-pressed', isSel ? 'true' : 'false');
                    chip.addEventListener('click', function() {
                        closeModal();
                        toggleIngredient(ing.slug);
                    });
                    elModalIngs.appendChild(chip);
                });
            } else {
                elModalIngsWrap.hidden = true;
            }

            renderRatingSlot(elModalRating, pz);
            if (elModalPermalink) {
                elModalPermalink.href = buildPizzaHref(pz);
            }
            elModalCta.hidden = !pz.is_current;

            var idx = -1;
            for (var i = 0; i < state.filtered.length; i++) {
                if (state.filtered[i].key === key) { idx = i; break; }
            }
            elModalPrev.disabled = (idx <= 0);
            elModalNext.disabled = (idx === -1 || idx >= state.filtered.length - 1);

            elModal.hidden = false;
            setBackgroundInert(true);
            document.body.style.overflow = 'hidden';
            elModalClose.focus();
            announceSr('Ficha rápida abierta: ' + pz.name);
        }

        function closeModal() {
            if (!elModal || elModal.hidden) return;
            var prevTrigger = lastTriggerEl;
            elModal.hidden = true;
            state.modalKey = null;
            lastTriggerEl = null;
            setBackgroundInert(false);
            document.body.style.overflow = '';
            if (prevTrigger && document.contains(prevTrigger) && typeof prevTrigger.focus === 'function') {
                prevTrigger.focus();
            } else if (elSearch && typeof elSearch.focus === 'function') {
                elSearch.focus();
            }
            announceSr('Ficha cerrada');
        }

        function stepModal(delta) {
            if (!state.modalKey) return;
            var idx = -1;
            for (var i = 0; i < state.filtered.length; i++) {
                if (state.filtered[i].key === state.modalKey) { idx = i; break; }
            }
            if (idx === -1) return;
            var next = state.filtered[idx + delta];
            if (next) openModal(next.key);
        }

        // Inicialización para ficha individual (/archivo/{año}/{slug}) o 404
        if (DATA.view_mode === 'detail') {
            var detailSlot = document.getElementById('arch-detail-rating');
            var detailPz = DATA.detail_key ? pizzaByKey[DATA.detail_key] : ALL_PIZZAS[0];
            if (detailSlot && detailPz) {
                renderRatingSlot(detailSlot, detailPz);
            }
            return;
        }
        if (DATA.view_mode !== 'gallery' || !elGrid) {
            return;
        }

        // Event bindings (modo galería)
        var searchTimer = null;
        elSearch.addEventListener('input', function() {
            state.q = elSearch.value;
            state.limit = PAGE_SIZE;
            clearTimeout(searchTimer);
            searchTimer = setTimeout(applyAndRender, 120);
        });
        elSearchClear.addEventListener('click', function() {
            state.q = '';
            elSearch.value = '';
            state.limit = PAGE_SIZE;
            applyAndRender();
            elSearch.focus();
            announceSr('Búsqueda limpiada');
        });
        elOnlyPhoto.addEventListener('click', function() {
            state.onlyPhoto = !state.onlyPhoto;
            state.limit = PAGE_SIZE;
            applyAndRender();
        });
        if (elOnlyVeg) {
            elOnlyVeg.addEventListener('click', function() {
                state.onlyVeg = !state.onlyVeg;
                state.limit = PAGE_SIZE;
                applyAndRender();
            });
        }
        elSort.addEventListener('change', function() {
            state.sort = elSort.value;
            applyAndRender();
        });
        elIngDrawerBtn.addEventListener('click', function() {
            var opening = elIngDrawer.hidden;
            elIngDrawer.hidden = !opening;
            elIngDrawerBtn.setAttribute('aria-expanded', opening ? 'true' : 'false');
            if (opening) {
                renderDrawerIngredients();
                elIngSearch.focus();
                announceSr('Lista de ingredientes expandida');
            } else {
                announceSr('Lista de ingredientes contraída');
            }
        });
        elIngSearch.addEventListener('input', function() {
            renderDrawerIngredients();
        });
        elClearAll.addEventListener('click', function() {
            clearAllFilters();
            announceSr('Todos los filtros limpiados');
        });
        elEmptyClear.addEventListener('click', function() {
            clearAllFilters();
            announceSr('Todos los filtros limpiados');
        });
        elLoadMoreBtn.addEventListener('click', function() {
            state.limit += PAGE_SIZE;
            renderGrid();
            announceSr('Mostrando más pizzas del archivo');
        });

        elModalClose.addEventListener('click', closeModal);
        elModalPrev.addEventListener('click', function() { stepModal(-1); });
        elModalNext.addEventListener('click', function() { stepModal(1); });
        elModal.addEventListener('click', function(ev) {
            if (ev.target === elModal) closeModal();
        });
        document.addEventListener('focusin', function(ev) {
            if (!elModal || elModal.hidden) return;
            if (!elModal.contains(ev.target)) {
                var focusables = getModalFocusables();
                (focusables[0] || elModalClose).focus();
            }
        });
        document.addEventListener('keydown', function(ev) {
            if (!elModal || elModal.hidden) return;
            if (ev.key === 'Tab') {
                var focusables = getModalFocusables();
                if (!focusables.length) {
                    ev.preventDefault();
                    elModalClose.focus();
                    return;
                }
                var first = focusables[0];
                var last  = focusables[focusables.length - 1];
                if (ev.shiftKey) {
                    if (document.activeElement === first || !elModal.contains(document.activeElement)) {
                        ev.preventDefault();
                        last.focus();
                    }
                } else {
                    if (document.activeElement === last || !elModal.contains(document.activeElement)) {
                        ev.preventDefault();
                        first.focus();
                    }
                }
            } else if (ev.key === 'Escape') {
                ev.preventDefault();
                closeModal();
            } else if (ev.key === 'ArrowLeft' && !elModalPrev.disabled && document.activeElement && !document.activeElement.classList.contains('arch-star-btn')) {
                stepModal(-1);
            } else if (ev.key === 'ArrowRight' && !elModalNext.disabled && document.activeElement && !document.activeElement.classList.contains('arch-star-btn')) {
                stepModal(1);
            }
        });

        // Inicializar galería
        readUrlParams();
        elSearch.value = state.q;
        applyAndRender();
    })();
    </script>
</body>
</html>
