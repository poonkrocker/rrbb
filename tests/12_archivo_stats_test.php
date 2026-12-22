<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once RRBB_ROOT . '/_archivo_data.php';
require_once RRBB_ROOT . '/_archivo_stats_helpers.php';

date_default_timezone_set('America/Argentina/Cordoba');

$cfg        = rrbb_test_load_config();
$pdo        = rrbb_test_pdo($cfg);
$rand       = bin2hex(random_bytes(4));
$sid1       = 's_ci_arch1_' . $rand;
$sid2       = 's_ci_arch2_' . $rand;
$sidBot     = 's_ci_archb_' . $rand;
$sids       = [$sid1, $sid2, $sidBot];
$testSessId = 'ciarch' . bin2hex(random_bytes(12));

try {
    // 1. Unauthenticated access to panel_archivo.php -> 302 redirect to login.php
    $unauth = rrbb_http_request('GET', '/panel_archivo.php', ['follow' => false]);
    rrbb_test_assert_equals(302, $unauth['status'], 'Unauthenticated GET /panel_archivo.php must redirect');
    rrbb_test_assert(
        strpos((string)($unauth['headers']['location'] ?? ''), 'login.php') !== false,
        'Unauthenticated /panel_archivo.php must redirect to login.php'
    );

    // 2. Load real catalog and pick two pizzas
    $catalog = rrbbArchivoLoadCatalog($pdo);
    rrbb_test_assert(count($catalog['pizzas']) >= 2, 'Expected at least 2 pizzas in archive catalog');
    $pz1 = $catalog['pizzas'][0];
    $pz2 = $catalog['pizzas'][1];

    $uaHuman = 'Mozilla/5.0 (Linux; Android 14) Chrome/130.0 Mobile Safari/537.36';
    $uaBot   = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

    // Helper to send beacon to carta/track.php
    $sendBeacon = static function (array $payload, string $ua): void {
        $res = rrbb_http_request('POST', '/carta/track.php', [
            'headers' => [
                'Content-Type: application/json',
                'User-Agent: ' . $ua,
            ],
            'body' => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);
        rrbb_test_assert_equals(200, $res['status'], 'POST /carta/track.php failed for ' . ($payload['type'] ?? ''));
    };

    // 3. Emit synthetic beacons for gallery, detail (root + /rdi/ prefix), quick views, and bot
    $sendBeacon([
        'type'       => 'view',
        'source'     => 'archivo',
        'session_id' => $sid1,
        'path'       => '/archivo',
    ], $uaHuman);

    $sendBeacon([
        'type'       => 'view',
        'source'     => 'archivo',
        'session_id' => $sid1,
        'path'       => (string)$pz1['url_path'],
    ], $uaHuman);

    $sendBeacon([
        'type'       => 'view',
        'source'     => 'archivo',
        'session_id' => $sid2,
        'utm_source' => 'instagram',
        'path'       => '/rdi' . (string)$pz1['url_path'] . '?utm_source=instagram',
    ], $uaHuman);

    // Quick view for pz1 using sid1 (shared session with detail view -> must deduplicate unique_visitors)
    $sendBeacon([
        'type'       => 'funnel',
        'source'     => 'archivo',
        'step'       => 'archivo_quick_view',
        'session_id' => $sid1,
        'item_name'  => (string)$pz1['key'],
    ], $uaHuman);

    // Quick view for pz2 using sid2
    $sendBeacon([
        'type'       => 'funnel',
        'source'     => 'archivo',
        'step'       => 'archivo_quick_view',
        'session_id' => $sid2,
        'item_name'  => (string)$pz2['key'],
    ], $uaHuman);

    // Bot view (should be excluded when hideBots=true)
    $sendBeacon([
        'type'       => 'view',
        'source'     => 'archivo',
        'session_id' => $sidBot,
        'path'       => (string)$pz2['url_path'],
    ], $uaBot);

    // 4. Verify path classification helpers directly (staging prefix + legacy ?pizza=)
    $index = rrbbArchivoBuildLookupIndex($catalog, $pdo);

    $clsStaging = rrbbArchivoClassifyVisitPath('/rdi' . $pz1['url_path'] . '?utm_source=instagram', $index);
    rrbb_test_assert_equals('pizza_detail', $clsStaging['kind'], 'Staging prefix path must classify as pizza_detail');
    rrbb_test_assert_equals((string)$pz1['key'], $clsStaging['pizza_key'], 'Staging prefix path must resolve canonical key');

    $clsLegacy = rrbbArchivoClassifyVisitPath('/archivo?pizza=' . rawurlencode((string)$pz1['key']), $index);
    rrbb_test_assert_equals('pizza_detail', $clsLegacy['kind'], 'Legacy ?pizza= query must classify as pizza_detail');
    rrbb_test_assert_equals((string)$pz1['key'], $clsLegacy['pizza_key'], 'Legacy ?pizza= query must resolve canonical key');

    $clsGallery = rrbbArchivoClassifyVisitPath('/archivo?anio=' . (int)$pz1['year'], $index);
    rrbb_test_assert_equals('gallery', $clsGallery['kind'], 'Filtered gallery URL must classify as gallery');

    // 5. Compute stats for today and assert ranking, deduplication, and bot filtering
    $since = date('Y-m-d 00:00:00');
    $until = date('Y-m-d 23:59:59');
    $stats = rrbbArchivoComputeStats($pdo, $catalog, $since, $until, true);

    rrbb_test_assert($stats['kpis']['bots_filtered'] >= 1, 'Expected at least 1 bot view filtered');
    rrbb_test_assert($stats['kpis']['gallery_visits'] >= 1, 'Expected at least 1 gallery visit');
    rrbb_test_assert($stats['kpis']['detail_visits'] >= 2, 'Expected at least 2 detail visits');
    rrbb_test_assert($stats['kpis']['quick_views_total'] >= 2, 'Expected at least 2 quick views');

    $byKey = [];
    foreach ($stats['pizzas_ranking'] as $row) {
        $byKey[$row['key']] = $row;
    }
    rrbb_test_assert(isset($byKey[$pz1['key']], $byKey[$pz2['key']]), 'Both test pizzas must appear in ranking');
    $r1 = $byKey[$pz1['key']];
    $r2 = $byKey[$pz2['key']];
    rrbb_test_assert($r1['detail_views'] >= 2, 'pz1 should have >= 2 detail views');
    rrbb_test_assert($r1['quick_views'] >= 1, 'pz1 should have >= 1 quick view');
    rrbb_test_assert($r1['total_views'] > $r2['total_views'], 'pz1 should outrank pz2 in total_views');
    rrbb_test_assert_equals(2, $r1['unique_visitors'], 'pz1 unique_visitors must deduplicate shared session sid1 across detail + quick view');

    $statsWithBots = rrbbArchivoComputeStats($pdo, $catalog, $since, $until, false);
    rrbb_test_assert(
        $statsWithBots['kpis']['total_visits'] > $stats['kpis']['total_visits'],
        'Including bots must increase total_visits'
    );

    // 6. Authenticated GET /panel_archivo.php?range=today -> 200 OK with expected content and no PHP errors
    $sessCmd = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg(
        'session_id("' . $testSessId . '"); session_start(); $_SESSION["admin_id"] = 1; session_write_close();'
    );
    exec($sessCmd, $outSess, $ecSess);
    rrbb_test_assert_equals(0, $ecSess, 'Failed creating temporary PHP session for panel_archivo check');

    $page = rrbb_http_request('GET', '/panel_archivo.php?range=today', [
        'cookie' => 'PHPSESSID=' . $testSessId,
    ]);
    rrbb_test_assert_equals(200, $page['status'], 'Authenticated GET /panel_archivo.php must return 200');
    rrbb_test_assert(strpos($page['body'], 'Estadísticas del Archivo') !== false, 'panel_archivo.php must render heading');
    rrbb_test_assert(
        strpos($page['body'], htmlspecialchars((string)$pz1['name'], ENT_QUOTES, 'UTF-8')) !== false,
        'panel_archivo.php must render top pizza name in ranking'
    );
    foreach (['Fatal error:', 'Parse error:', 'Warning:', 'Notice:'] as $errNeedle) {
        rrbb_test_assert(strpos($page['body'], $errNeedle) === false, "panel_archivo.php HTML contains PHP error: {$errNeedle}");
    }

    echo "12_archivo_stats_test: OK\n";
} finally {
    $ph = implode(',', array_fill(0, count($sids), '?'));
    $pdo->prepare("DELETE FROM site_visits WHERE session_id IN ({$ph})")->execute($sids);
    $pdo->prepare("DELETE FROM funnel_events WHERE session_id IN ({$ph})")->execute($sids);
    $savePath = rtrim((string)(session_save_path() ?: sys_get_temp_dir()), '/\\');
    @unlink($savePath . '/sess_' . $testSessId);
}
