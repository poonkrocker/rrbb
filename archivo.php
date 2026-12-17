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

header('Cache-Control: private, no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

$votesConfig    = (isset($config) && is_array($config)) ? $config : null;
$votesConfigured = rrbbVotesIsConfigured($votesConfig);
$voterCtx       = rrbbGetVoterContext($votesConfig, false);

$catalog = rrbbArchivoLoadCatalog($pdo);
$pizzas  = $catalog['pizzas'];
$allKeys = array_column($pizzas, 'key');

$revealedRatings = [];
if ($votesConfigured) {
    try {
        rrbbEnsureVotesSchema($pdo, false);
        $revealedRatings = rrbbGetRevealedRatingsForVoter($pdo, $voterCtx, $allKeys);
    } catch (Throwable $e) {
        error_log('archivo votes load: ' . $e->getMessage());
        $revealedRatings = [];
    }
}

$scriptDir  = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/archivo.php'))), '/');
$basePath   = ($scriptDir === '' || $scriptDir === '.') ? '' : $scriptDir;
$basePrefix = $basePath . '/';

$cssVer        = (int)(@filemtime(__DIR__ . '/archivo.css') ?: 1);
$cartaUrl      = 'https://carta.arrabbiata.com.ar/';
$tiendaUrl     = 'https://tienda.arrabbiata.com.ar/';
$canonicalUrl  = 'https://arrabbiata.com.ar/archivo';
$voteEndpoint  = $basePrefix . 'archivo_vote.php';

// Imagen destacada para Open Graph / Twitter
$ogImage = 'https://arrabbiata.com.ar/Uploads/Img005.webp';
foreach ($pizzas as $pz) {
    if (!empty($pz['has_photo']) && !empty($pz['img'])) {
        $ogImage = rrbbNormalizeAbsUrl((string)$pz['img']);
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
foreach ($pizzas as $pz) {
    $pk = $pz['key'];
    $clientPizzas[] = [
        'key'         => $pk,
        'name'        => $pz['name'],
        'year'        => $pz['year'],
        'week_start'  => $pz['week_start'],
        'week_short'  => $pz['week_short'],
        'week_label'  => $pz['week_label'],
        'description' => $pz['description'],
        'ingredients' => $pz['ingredients'],
        'ingredients_detail' => $pz['ingredients_detail'] ?? [],
        'img'         => $pz['img'],
        'img_srcset'  => $pz['img_srcset'],
        'img_alt'     => $pz['img_alt'],
        'has_photo'     => $pz['has_photo'],
        'has_vegan'     => $pz['has_vegan'],
        'is_vegetarian' => !empty($pz['is_vegetarian']),
        'is_current'    => $pz['is_current'],
        'rating'        => $revealedRatings[$pk] ?? null,
    ];
}

$clientPayload = [
    'pizzas'        => $clientPizzas,
    'ingredients'   => $catalog['ingredients'],
    'years'         => $years,
    'stats'         => $stats,
    'vote_endpoint' => $voteEndpoint,
    'votes_enabled' => $votesConfigured,
    'carta_url'     => $cartaUrl,
];

$collectionSchema = [
    '@context'    => 'https://schema.org',
    '@type'       => 'CollectionPage',
    'name'        => 'Archivo de Pizzas de la Semana — Pizzería Arrabbiata',
    'description' => 'Galería histórica de las pizzas especiales de cada semana en Pizzería Arrabbiata (Alberdi, Córdoba). Filtrá por ingredientes y puntuá tus favoritas.',
    'url'         => $canonicalUrl,
    'inLanguage'  => 'es-AR',
    'isPartOf'    => [
        '@type' => 'WebSite',
        'name'  => 'Pizzería Arrabbiata',
        'url'   => 'https://arrabbiata.com.ar/',
    ],
];

$breadcrumbSchema = [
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
            'name'     => 'Archivo de Pizzas',
            'item'     => $canonicalUrl,
        ],
    ],
];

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
    <title>Archivo de Pizzas de la Semana | Pizzería Arrabbiata Córdoba</title>
    <meta name="description" content="Explorá el archivo histórico de las pizzas de la semana de Pizzería Arrabbiata en Alberdi, Córdoba. Filtrá por ingredientes, mirá las fotos y puntuá tus favoritas.">
    <link rel="canonical" href="<?php echo $h($canonicalUrl); ?>">
    <link rel="icon" type="image/png" href="<?php echo $h($basePrefix . 'favicon.png'); ?>">
<?php require __DIR__ . '/_analytics.php'; ?>
    <!-- Open Graph -->
    <meta property="og:type" content="website">
    <meta property="og:locale" content="es_AR">
    <meta property="og:site_name" content="Pizzería Arrabbiata">
    <meta property="og:title" content="Archivo de Pizzas de la Semana — Pizzería Arrabbiata">
    <meta property="og:description" content="Todas las ediciones especiales de jueves a domingo en Alberdi, Córdoba. Filtrá por ingredientes y dejá tu puntaje.">
    <meta property="og:url" content="<?php echo $h($canonicalUrl); ?>">
    <meta property="og:image" content="<?php echo $h($ogImage); ?>">
    <meta property="og:image:alt" content="Archivo de Pizzas de la Semana de Pizzería Arrabbiata">
    <!-- Twitter -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Archivo de Pizzas de la Semana — Pizzería Arrabbiata">
    <meta name="twitter:description" content="Galería histórica de las pizzas especiales de jueves a domingo en Pizzería Arrabbiata, Córdoba.">
    <meta name="twitter:image" content="<?php echo $h($ogImage); ?>">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" href="<?php echo $h($basePrefix . 'rrbb.woff2'); ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?php echo $h($basePrefix . 'archivo.css?v=' . $cssVer); ?>">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&display=swap" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&display=swap"></noscript>

    <script type="application/ld+json"><?php echo json_encode($collectionSchema, $jsonFlags); ?></script>
    <script type="application/ld+json"><?php echo json_encode($breadcrumbSchema, $jsonFlags); ?></script>
</head>
<body class="archivo-page">
<?php renderAnalyticsBodyNoscript(); ?>

    <nav class="arch-nav" aria-label="Navegación principal">
        <ul>
            <li><a href="<?php echo $h($basePrefix); ?>">Inicio</a></li>
            <li><a href="<?php echo $h($basePrefix . 'archivo'); ?>" class="is-active" aria-current="page">Archivo</a></li>
            <li><a href="<?php echo $h($tiendaUrl); ?>">Tienda</a></li>
            <li><a href="<?php echo $h($cartaUrl); ?>" class="arch-nav-cta" data-cta="pedir-archivo-nav">Pedir</a></li>
        </ul>
    </nav>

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

    <main class="arch-main">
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
            <div class="arch-grid" id="arch-grid"></div>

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
            <p>Activá JavaScript para filtrar por ingredientes, ver la galería interactiva y puntuar las pizzas.</p>
            <div class="arch-noscript-grid">
                <?php foreach (array_slice($pizzas, 0, 60) as $pz): ?>
                <article class="arch-noscript-card">
                    <h2><?php echo $h($pz['name']); ?></h2>
                    <p><small><?php echo $h($pz['week_label']); ?></small></p>
                    <?php if ($pz['description'] !== ''): ?>
                    <p><?php echo $h($pz['description']); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($pz['ingredients'])): ?>
                    <p><small>Ingredientes: <?php echo $h(implode(', ', array_column($pz['ingredients'], 'label'))); ?></small></p>
                    <?php endif; ?>
                </article>
                <?php endforeach; ?>
            </div>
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
                <div class="arch-modal-cta" id="arch-modal-cta" hidden>
                    <a href="<?php echo $h($cartaUrl); ?>" class="arch-btn-primary" data-cta="pedir-archivo-modal">Pedirla ahora en la carta →</a>
                </div>
            </div>
        </div>
    </div>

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

        function readUrlParams() {
            if (!window.URLSearchParams) return;
            var sp = new URLSearchParams(window.location.search);
            var q = sp.get('q');
            if (q) state.q = q;
            var yr = sp.get('anio');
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
            if (sp.get('foto') === '1') state.onlyPhoto = true;
            if (sp.get('veg') === '1') state.onlyVeg = true;
            var ord = sp.get('orden');
            if (ord === 'oldest' || ord === 'alpha' || ord === 'newest') state.sort = ord;
        }

        function syncUrlParams() {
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
                    btn.setAttribute('aria-label', val + (val === 1 ? ' estrella' : ' estrellas'));
                    var starIcon = createSvgEl('svg', { viewBox: '0 0 24 24', 'aria-hidden': 'true' });
                    starIcon.appendChild(createSvgEl('path', { d: 'M12 2.4l2.92 5.92 6.53.95-4.72 4.6 1.11 6.5L12 17.3l-5.84 3.07 1.11-6.5-4.72-4.6 6.53-.95L12 2.4z' }));
                    btn.appendChild(starIcon);

                    btn.addEventListener('mouseenter', function() { setHoverPreview(val); });
                    btn.addEventListener('focus', function() { setHoverPreview(val); });
                    btn.addEventListener('mouseleave', function() { setHoverPreview(0); });
                    btn.addEventListener('blur', function() { setHoverPreview(0); });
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

                var mediaBtn = document.createElement('button');
                mediaBtn.type = 'button';
                mediaBtn.className = 'arch-card-media';
                mediaBtn.setAttribute('aria-label', 'Ver ficha de ' + pz.name);
                populateMediaContainer(mediaBtn, pz, true);
                mediaBtn.addEventListener('click', function() {
                    openModal(pz.key, mediaBtn);
                });
                card.appendChild(mediaBtn);

                var body = document.createElement('div');
                body.className = 'arch-card-body';

                var titleBtn = document.createElement('button');
                titleBtn.type = 'button';
                titleBtn.className = 'arch-card-title-btn';
                titleBtn.addEventListener('click', function() {
                    openModal(pz.key, titleBtn);
                });
                var h2 = document.createElement('h2');
                h2.className = 'arch-card-title';
                h2.textContent = pz.name;
                titleBtn.appendChild(h2);
                body.appendChild(titleBtn);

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

        function openModal(key, triggerEl) {
            var pz = pizzaByKey[key];
            if (!pz) return;
            if (triggerEl) lastTriggerEl = triggerEl;
            state.modalKey = key;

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
            elModalCta.hidden = !pz.is_current;

            var idx = -1;
            for (var i = 0; i < state.filtered.length; i++) {
                if (state.filtered[i].key === key) { idx = i; break; }
            }
            elModalPrev.disabled = (idx <= 0);
            elModalNext.disabled = (idx === -1 || idx >= state.filtered.length - 1);

            elModal.hidden = false;
            document.body.style.overflow = 'hidden';
            elModalClose.focus();
        }

        function closeModal() {
            if (elModal.hidden) return;
            elModal.hidden = true;
            state.modalKey = null;
            document.body.style.overflow = '';
            if (lastTriggerEl && typeof lastTriggerEl.focus === 'function') {
                lastTriggerEl.focus();
            }
            lastTriggerEl = null;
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

        // Event bindings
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
            }
        });
        elIngSearch.addEventListener('input', function() {
            renderDrawerIngredients();
        });
        elClearAll.addEventListener('click', clearAllFilters);
        elEmptyClear.addEventListener('click', clearAllFilters);
        elLoadMoreBtn.addEventListener('click', function() {
            state.limit += PAGE_SIZE;
            renderGrid();
        });

        elModalClose.addEventListener('click', closeModal);
        elModalPrev.addEventListener('click', function() { stepModal(-1); });
        elModalNext.addEventListener('click', function() { stepModal(1); });
        elModal.addEventListener('click', function(ev) {
            if (ev.target === elModal) closeModal();
        });
        document.addEventListener('keydown', function(ev) {
            if (elModal.hidden) return;
            if (ev.key === 'Escape') {
                ev.preventDefault();
                closeModal();
            } else if (ev.key === 'ArrowLeft' && !elModalPrev.disabled) {
                stepModal(-1);
            } else if (ev.key === 'ArrowRight' && !elModalNext.disabled) {
                stepModal(1);
            }
        });

        // Inicializar
        var initialPizzaKey = window.URLSearchParams
            ? (new URLSearchParams(window.location.search)).get('pizza')
            : null;
        readUrlParams();
        elSearch.value = state.q;
        applyAndRender();
        if (initialPizzaKey && pizzaByKey[initialPizzaKey]) {
            openModal(initialPizzaKey);
        }
    })();
    </script>
</body>
</html>
