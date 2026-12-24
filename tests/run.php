<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$pickFreePort = static function (): int {
    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!$sock) {
        return 8791;
    }
    $name = stream_socket_get_name($sock, false);
    fclose($sock);
    if (is_string($name) && preg_match('/:(\d+)$/', $name, $m)) {
        return (int)$m[1];
    }
    return 8791;
};

$port    = $pickFreePort();
$baseUrl = "http://127.0.0.1:{$port}";
putenv("RRBB_TEST_BASE_URL={$baseUrl}");
putenv('RRBB_DISABLE_EXTERNAL_SYNC=1');

$cmd = sprintf(
    'RRBB_DISABLE_EXTERNAL_SYNC=1 %s -S 127.0.0.1:%d -t %s %s',
    escapeshellarg(PHP_BINARY),
    $port,
    escapeshellarg(RRBB_ROOT),
    escapeshellarg(__DIR__ . '/router.php')
);

$logFile = sys_get_temp_dir() . '/rrbb_test_srv_' . $port . '.log';
$proc = proc_open($cmd, [
    0 => ['file', '/dev/null', 'r'],
    1 => ['file', $logFile, 'w'],
    2 => ['file', $logFile, 'a'],
], $pipes, RRBB_ROOT);

if (!is_resource($proc)) {
    fwrite(STDERR, "Failed to start PHP test server\n");
    exit(1);
}

$suites = [
    __DIR__ . '/01_syntax_check.php',
    __DIR__ . '/02_migrations_test.php',
    __DIR__ . '/03_security_ssrf_votes_deploy_home_test.php',
    __DIR__ . '/04_archivo_sitemap_jsonld_test.php',
    __DIR__ . '/05_marketing_persistence_test.php',
    __DIR__ . '/06_endpoints_auth_csrf_tracking_test.php',
    __DIR__ . '/07_tienda_ribbon_and_delivery_test.php',
    __DIR__ . '/08_pizza_identity_and_ai_test.php',
    __DIR__ . '/09_combos_engine_and_checkout_test.php',
    __DIR__ . '/10_product_calendar_visibility_test.php',
    __DIR__ . '/11_product_discount_ribbon_test.php',
    __DIR__ . '/12_archivo_stats_test.php',
    __DIR__ . '/13_pizzalog_combo_sync_test.php',
    __DIR__ . '/14_rdi_deploy_and_admin_harmony_test.php',
];

$passed = 0;
$failed = 0;

try {
    // Wait up to 5 seconds for ephemeral PHP server readiness
    $ready = false;
    for ($i = 0; $i < 50; $i++) {
        $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        if (is_resource($fp)) {
            fclose($fp);
            $ready = true;
            break;
        }
        usleep(100000);
    }
    if (!$ready) {
        $srvLog = @file_get_contents($logFile) ?: '';
        throw new RuntimeException("Test HTTP server on {$baseUrl} did not become ready. Log:\n{$srvLog}");
    }

    echo "Running Arrabbiata PHP test suite against {$baseUrl}\n";
    foreach ($suites as $script) {
        $label = basename($script);
        $subCmd = escapeshellarg(PHP_BINARY) . ' -d zend.assertions=1 -d assert.exception=1 ' . escapeshellarg($script) . ' 2>&1';
        $out = [];
        $ec  = 0;
        exec($subCmd, $out, $ec);
        $outputText = implode("\n", $out);
        if ($ec === 0) {
            $passed++;
            echo "[PASS] {$outputText}\n";
        } else {
            $failed++;
            echo "[FAIL] {$label} (exit {$ec}):\n{$outputText}\n";
        }
    }
} finally {
    $status = proc_get_status($proc);
    if (!empty($status['running']) && !empty($status['pid'])) {
        @exec('kill ' . (int)$status['pid'] . ' 2>/dev/null');
    }
    @proc_terminate($proc);
    @proc_close($proc);
    @unlink($logFile);
}

$total = $passed + $failed;
echo "\nSummary: {$passed}/{$total} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
