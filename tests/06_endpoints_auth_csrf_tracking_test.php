<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once RRBB_ROOT . '/_mp_store_helpers.php';

$cfg    = rrbb_test_load_config();
$pdo    = rrbb_test_pdo($cfg);
$secret = rrbbTrackSecretKey($cfg);
rrbb_test_assert($secret !== null && strlen($secret) >= 12, 'Tracking secret missing for endpoint tests');

$orderCode = 'CI-P27-' . strtoupper(bin2hex(random_bytes(3)));
$sid       = 's_ci_p27_' . bin2hex(random_bytes(4));
$testSessId = 'ci' . bin2hex(random_bytes(12));

try {
    // 1. Unauthenticated access to protected marketing API endpoints -> 401
    foreach (['api/marketing/save.php', 'api/marketing/delete.php', 'api/marketing/proxy_image.php'] as $ep) {
        $res = rrbb_http_request('POST', '/' . $ep, [
            'headers' => ['Content-Type: application/x-www-form-urlencoded'],
            'body'    => 'entry_key=2026-01-01_test',
        ]);
        rrbb_test_assert(
            in_array($res['status'], [401, 403], true),
            "Protected endpoint {$ep} must reject unauthenticated access (got {$res['status']})"
        );
    }

    // 2. Unauthenticated editor.php -> 302 redirect to login.php
    $edUnauth = rrbb_http_request('POST', '/editor.php', [
        'follow' => false,
        'body'   => 'action=save_home_config',
    ]);
    rrbb_test_assert_equals(302, $edUnauth['status'], 'Unauthenticated POST /editor.php must redirect');
    rrbb_test_assert(
        strpos((string)($edUnauth['headers']['location'] ?? ''), 'login.php') !== false,
        'Unauthenticated /editor.php must redirect to login.php'
    );

    // 3. Authenticated session + invalid CSRF token -> 403 on both editor.php and api/marketing/save.php
    $sessCmd = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg(
        'session_id("' . $testSessId . '"); session_start(); $_SESSION["admin_id"] = 1; $_SESSION["csrf_token"] = "valid-ci-csrf-token-123"; session_write_close();'
    );
    exec($sessCmd, $outSess, $ecSess);
    rrbb_test_assert_equals(0, $ecSess, 'Failed creating temporary PHP session for CSRF check');

    $edCsrf = rrbb_http_request('POST', '/editor.php', [
        'follow'  => false,
        'cookie'  => 'PHPSESSID=' . $testSessId,
        'headers' => ['Content-Type: application/x-www-form-urlencoded'],
        'body'    => 'action=deploy_github&csrf_token=wrong-token',
    ]);
    rrbb_test_assert_equals(403, $edCsrf['status'], 'editor.php must reject invalid CSRF token with 403');

    $mktCsrf = rrbb_http_request('POST', '/api/marketing/save.php', [
        'follow'  => false,
        'cookie'  => 'PHPSESSID=' . $testSessId,
        'headers' => ['Content-Type: application/x-www-form-urlencoded'],
        'body'    => 'entry_key=2026-01-01_test&csrf_token=wrong-token',
    ]);
    rrbb_test_assert_equals(403, $mktCsrf['status'], 'api/marketing/save.php must reject invalid CSRF token with 403');

    // 4. archivo_vote.php validation (GET -> 405, bad JSON -> 400)
    $voteGet = rrbb_http_request('GET', '/archivo_vote.php');
    rrbb_test_assert_equals(405, $voteGet['status'], 'GET /archivo_vote.php must return 405');

    $voteBad = rrbb_http_request('POST', '/archivo_vote.php', [
        'headers' => ['Content-Type: application/json'],
        'body'    => '{invalid-json',
    ]);
    rrbb_test_assert_equals(400, $voteBad['status'], 'Malformed JSON to /archivo_vote.php must return 400');

    // 5. carta/track.php guards (GET -> 405, foreign Origin -> 403, spoofed headers, order dedup)
    $trGet = rrbb_http_request('GET', '/carta/track.php');
    rrbb_test_assert_equals(405, $trGet['status'], 'GET /carta/track.php must return 405');

    $trOrigin = rrbb_http_request('POST', '/carta/track.php', [
        'headers' => [
            'Content-Type: application/json',
            'Origin: https://attacker.example',
        ],
        'body'    => '{"type":"view","path":"/"}',
    ]);
    rrbb_test_assert_equals(403, $trOrigin['status'], 'Foreign Origin to /carta/track.php must return 403');

    $uaHeader = 'Mozilla/5.0 (Linux; Android 14) Chrome/130.0 Mobile Safari/537.36';
    $viewRes  = rrbb_http_request('POST', '/carta/track.php', [
        'headers' => [
            'Content-Type: application/json',
            'User-Agent: ' . $uaHeader,
            'X-Forwarded-For: 1.2.3.4',
            'CF-Connecting-IP: 5.6.7.8',
        ],
        'body' => json_encode([
            'type'         => 'view',
            'source'       => 'home',
            'session_id'   => $sid,
            'utm_source'   => 'ci_suite',
            'utm_campaign' => 'p27_verify',
            'path'         => '/?utm_source=ci_suite',
        ]),
    ]);
    rrbb_test_assert_equals(200, $viewRes['status'], 'POST /carta/track.php view failed');
    $stVis = $pdo->prepare('SELECT ip_hash, utm_source FROM site_visits WHERE session_id = ? ORDER BY id DESC LIMIT 1');
    $stVis->execute([$sid]);
    $vRow = $stVis->fetch();
    rrbb_test_assert($vRow !== false, 'site_visits row missing');
    rrbb_test_assert_equals(hash_hmac('sha256', '127.0.0.1', $secret), $vRow['ip_hash'], 'Spoofed proxy headers must not alter hashed IP');

    for ($attempt = 1; $attempt <= 2; $attempt++) {
        $ordRes = rrbb_http_request('POST', '/carta/track.php', [
            'headers' => [
                'Content-Type: application/json',
                'User-Agent: ' . $uaHeader,
            ],
            'body' => json_encode([
                'type'           => 'order',
                'source'         => 'carta',
                'order_code'     => $orderCode,
                'session_id'     => $sid,
                'delivery_type'  => 'retiro',
                'payment_method' => 'efectivo',
                'total'          => 12000,
                'customer_phone' => '3515559999',
                'items'          => [['name' => 'Margherita CI', 'qty' => 1, 'price' => 12000]],
            ]),
        ]);
        rrbb_test_assert_equals(200, $ordRes['status'], 'POST /carta/track.php order failed');
        $ordJson = json_decode($ordRes['body'], true);
        if ($attempt === 1) {
            rrbb_test_assert(!empty($ordJson['ok']) && empty($ordJson['duplicate']), 'First order tracking should succeed without duplicate flag');
        } else {
            rrbb_test_assert(!empty($ordJson['ok']) && !empty($ordJson['duplicate']), 'Second order tracking with same order_code must be deduplicated');
        }
    }
    $cntSt = $pdo->prepare('SELECT COUNT(*) FROM order_events WHERE order_code = ?');
    $cntSt->execute([$orderCode]);
    rrbb_test_assert_equals(1, (int)$cntSt->fetchColumn(), 'order_events must contain exactly 1 row for deduplicated order_code');

    echo "06_endpoints_auth_csrf_tracking_test: OK\n";
} finally {
    $pdo->prepare('DELETE FROM site_visits WHERE session_id = ?')->execute([$sid]);
    $pdo->prepare('DELETE FROM order_events WHERE order_code = ?')->execute([$orderCode]);
    $savePath = rtrim((string)(session_save_path() ?: sys_get_temp_dir()), '/\\');
    @unlink($savePath . '/sess_' . $testSessId);
}
