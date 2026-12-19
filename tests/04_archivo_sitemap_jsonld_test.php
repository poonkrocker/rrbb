<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once RRBB_ROOT . '/_archivo_data.php';

$cfg     = rrbb_test_load_config();
$pdo     = rrbb_test_pdo($cfg);
$catalog = rrbbArchivoLoadCatalog($pdo, RRBB_ROOT . '/data', RRBB_ROOT);
$entries = $catalog['pizzas'] ?? [];

$indexable = array_values(array_filter($entries, static fn(array $p): bool => rrbbArchivoIsIndexablePizza($p)));
rrbb_test_assert(count($indexable) >= 1, 'Expected at least 1 indexable pizza in catalog');
$sample = $indexable[0];
$sampleUrlPath = (string)$sample['url_path']; // e.g. /archivo/2026/slug
$sampleKey     = (string)$sample['key'];
rrbb_test_assert(
    preg_match('/^pz_\d{4}_[a-f0-9]{10}$/', $sampleKey) === 1,
    'Expected canonical catalog key to be immutable pizza_id, got: ' . $sampleKey
);
$sampleLegacyKeys = array_values((array)($sample['legacy_keys'] ?? []));
rrbb_test_assert(count($sampleLegacyKeys) >= 1, 'Expected sample catalog entry to preserve legacy_keys');
$sampleLegacyKey = (string)$sampleLegacyKeys[0];

// Helper to parse all JSON-LD blocks from HTML
$extractJsonLd = static function (string $html): array {
    $blocks = [];
    if (preg_match_all('~<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>~is', $html, $matches)) {
        foreach ($matches[1] as $rawJson) {
            $decoded = json_decode(trim($rawJson), true);
            rrbb_test_assert(is_array($decoded), 'Invalid JSON-LD block found');
            $blocks[] = $decoded;
        }
    }
    return $blocks;
};

// 1. Archivo general gallery (/archivo)
$archRes = rrbb_http_request('GET', '/archivo');
rrbb_test_assert_equals(200, $archRes['status'], 'GET /archivo HTTP status');
rrbb_test_assert(strpos($archRes['body'], $sampleUrlPath) !== false, 'Archivo gallery must contain crawlable HTML link to sample pizza URL');
$archSchemas = $extractJsonLd($archRes['body']);
rrbb_test_assert(count($archSchemas) >= 1, 'Archivo gallery must output JSON-LD');

// 2. Filtered Archivo search (/archivo?q=test -> noindex, follow)
$archFilt = rrbb_http_request('GET', '/archivo?q=arrabbiata');
rrbb_test_assert_equals(200, $archFilt['status'], 'GET /archivo?q=... HTTP status');
rrbb_test_assert((bool)preg_match('/<meta[^>]+name=["\']robots["\'][^>]+content=["\']noindex,\s*follow["\']/i', $archFilt['body']), 'Filtered Archivo must be noindex, follow');

// 3. Individual pizza detail page (/archivo/{year}/{slug})
$pizzaRes = rrbb_http_request('GET', $sampleUrlPath);
rrbb_test_assert_equals(200, $pizzaRes['status'], 'GET individual pizza HTTP status');
$expectedCanon = 'https://arrabbiata.com.ar' . $sampleUrlPath;
rrbb_test_assert(
    strpos($pizzaRes['body'], '<link rel="canonical" href="' . htmlspecialchars($expectedCanon, ENT_QUOTES, 'UTF-8') . '"') !== false
    || strpos($pizzaRes['body'], '<link rel="canonical" href="' . $expectedCanon . '"') !== false,
    'Individual pizza page must have self-referencing HTTPS canonical'
);
rrbb_test_assert(strpos($pizzaRes['body'], '<meta property="og:title"') !== false, 'Missing Open Graph title');
rrbb_test_assert(strpos($pizzaRes['body'], '<meta name="twitter:card"') !== false, 'Missing Twitter Card');

$pizzaSchemas = $extractJsonLd($pizzaRes['body']);
$pizzaTypes   = [];
$hasMainEntityMenuItem = false;
foreach ($pizzaSchemas as $sc) {
    if (!empty($sc['@type'])) {
        $pizzaTypes[] = (string)$sc['@type'];
    }
    if (is_array($sc['mainEntity'] ?? null)) {
        if (($sc['mainEntity']['@type'] ?? '') === 'MenuItem') {
            $hasMainEntityMenuItem = true;
        }
        rrbb_test_assert(
            !isset($sc['mainEntity']['offers']) && !isset($sc['mainEntity']['aggregateRating']),
            'Historical MenuItem schema must not invent offers or aggregateRating'
        );
    }
    rrbb_test_assert(!isset($sc['offers']) && !isset($sc['aggregateRating']), 'Historical pizza schema must not invent offers or aggregateRating');
}
rrbb_test_assert(in_array('WebPage', $pizzaTypes, true), 'Missing WebPage JSON-LD on pizza page');
rrbb_test_assert($hasMainEntityMenuItem || in_array('MenuItem', $pizzaTypes, true), 'Missing MenuItem JSON-LD on pizza page');
rrbb_test_assert(in_array('BreadcrumbList', $pizzaTypes, true), 'Missing BreadcrumbList JSON-LD on pizza page');

// 4. Trailing slash 301 & legacy ?pizza= 301
$slashRes = rrbb_http_request('GET', $sampleUrlPath . '/', ['follow' => false]);
rrbb_test_assert_equals(301, $slashRes['status'], 'Trailing slash must redirect 301');
rrbb_test_assert_equals($sampleUrlPath, $slashRes['headers']['location'] ?? '', 'Trailing slash 301 target mismatch');

$legacyRes = rrbb_http_request('GET', '/archivo?pizza=' . rawurlencode($sampleLegacyKey), ['follow' => false]);
rrbb_test_assert_equals(301, $legacyRes['status'], 'Legacy ?pizza=key must redirect 301');
rrbb_test_assert(
    strpos((string)($legacyRes['headers']['location'] ?? ''), $sampleUrlPath) !== false,
    'Legacy ?pizza=key 301 target mismatch'
);

$idRes = rrbb_http_request('GET', '/archivo?pizza=' . rawurlencode($sampleKey), ['follow' => false]);
rrbb_test_assert_equals(301, $idRes['status'], 'Immutable ?pizza=id must redirect 301');
rrbb_test_assert(
    strpos((string)($idRes['headers']['location'] ?? ''), $sampleUrlPath) !== false,
    'Immutable ?pizza=id 301 target mismatch'
);

// 5. Real HTTP 404 for nonexistent pizza + noindex + zero JSON-LD
$notFoundRes = rrbb_http_request('GET', '/archivo/2026/pizza-inexistente-ci-9999');
rrbb_test_assert_equals(404, $notFoundRes['status'], 'Nonexistent pizza URL must return HTTP 404');
rrbb_test_assert((bool)preg_match('/<meta[^>]+name=["\']robots["\'][^>]+content=["\']noindex,\s*follow["\']/i', $notFoundRes['body']), '404 page must emit noindex, follow');
rrbb_test_assert_equals([], $extractJsonLd($notFoundRes['body']), '404 page must not emit JSON-LD');

// 6. XML Sitemap validation (/sitemap.xml)
$smRes = rrbb_http_request('GET', '/sitemap.xml');
rrbb_test_assert_equals(200, $smRes['status'], 'GET /sitemap.xml HTTP status');
$dom = new DOMDocument();
rrbb_test_assert(@$dom->loadXML($smRes['body']), 'sitemap.xml must parse as valid XML');
$urlNodes = $dom->getElementsByTagName('url');
rrbb_test_assert($urlNodes->length >= count($indexable), 'Sitemap must include at least all indexable pizzas');

$seenLocs = [];
foreach ($urlNodes as $node) {
    $locs = $node->getElementsByTagName('loc');
    $lms  = $node->getElementsByTagName('lastmod');
    rrbb_test_assert($locs->length === 1 && $lms->length === 1, 'Each sitemap <url> must have <loc> and <lastmod>');
    $locVal = trim($locs->item(0)->textContent);
    $lmVal  = trim($lms->item(0)->textContent);
    rrbb_test_assert((bool)preg_match('#^https://([a-z0-9-]+\.)?arrabbiata\.com\.ar/#i', $locVal), "Sitemap URL must be absolute HTTPS under arrabbiata.com.ar: {$locVal}");
    rrbb_test_assert(strpos($locVal, '?') === false, "Sitemap URL must not contain query parameters: {$locVal}");
    rrbb_test_assert(!isset($seenLocs[$locVal]), "Duplicate URL in sitemap: {$locVal}");
    $seenLocs[$locVal] = true;
    rrbb_test_assert((bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $lmVal), "Invalid lastmod date '{$lmVal}' for {$locVal}");
}
rrbb_test_assert(isset($seenLocs[$expectedCanon]), 'Sitemap missing sample indexable pizza URL');

// 7. Home JSON-LD validation (/)
$homeRes = rrbb_http_request('GET', '/');
rrbb_test_assert_equals(200, $homeRes['status'], 'GET / HTTP status');
$homeSchemas = $extractJsonLd($homeRes['body']);
rrbb_test_assert(count($homeSchemas) >= 1, 'Home must contain JSON-LD structured data');
$hasRestaurant = false;
foreach ($homeSchemas as $hs) {
    if (($hs['@type'] ?? '') === 'Restaurant') {
        $hasRestaurant = true;
        rrbb_test_assert(!empty($hs['address']) && !empty($hs['openingHoursSpecification']), 'Restaurant schema missing address or hours');
    }
}
rrbb_test_assert($hasRestaurant, 'Home must contain Restaurant JSON-LD');

echo '04_archivo_sitemap_jsonld_test: OK (sitemap_urls=' . count($seenLocs) . ', sample=' . $sampleUrlPath . ")\n";
