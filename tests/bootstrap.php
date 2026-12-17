<?php
declare(strict_types=1);

define('RRBB_ROOT', dirname(__DIR__));

function rrbb_test_assert(bool $cond, string $message): void {
    if (!$cond) {
        throw new RuntimeException('Assertion failed: ' . $message);
    }
}

function rrbb_test_assert_equals($expected, $actual, string $message = ''): void {
    if ($expected !== $actual) {
        $expStr = var_export($expected, true);
        $actStr = var_export($actual, true);
        $prefix = $message !== '' ? ($message . ': ') : '';
        throw new RuntimeException("{$prefix}expected {$expStr}, got {$actStr}");
    }
}

function rrbb_test_load_config(): array {
    $candidates = ['/home/c2652217/config.php'];
    $dir = RRBB_ROOT;
    for ($i = 0; $i < 5; $i++) {
        $candidates[] = $dir . '/config.php';
        $parent = dirname($dir);
        if ($parent === $dir) break;
        $dir = $parent;
    }
    foreach (array_unique($candidates) as $p) {
        if (is_readable($p)) {
            $cfg = require $p;
            if (is_array($cfg) && !empty($cfg['db'])) {
                return $cfg;
            }
        }
    }
    throw new RuntimeException('config.php not found for tests.');
}

function rrbb_test_pdo(?array $cfg = null): PDO {
    $cfg = $cfg ?? rrbb_test_load_config();
    $db  = $cfg['db'];
    return new PDO(
        "mysql:host={$db['host']};dbname={$db['name']};charset=utf8mb4",
        $db['user'],
        $db['password'],
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
}

function rrbb_test_base_url(): string {
    $u = getenv('RRBB_TEST_BASE_URL');
    if (is_string($u) && $u !== '') {
        return rtrim($u, '/');
    }
    return 'http://127.0.0.1:8791';
}

/**
 * HTTP helper returning status code, lowercased response headers (first values + set-cookies), and body.
 */
function rrbb_http_request(string $method, string $urlOrPath, array $opts = []): array {
    $url = (strpos($urlOrPath, 'http://') === 0 || strpos($urlOrPath, 'https://') === 0)
        ? $urlOrPath
        : (rrbb_test_base_url() . '/' . ltrim($urlOrPath, '/'));

    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('Failed to initialize curl for ' . $url);
    }

    $respHeaders = [];
    $headers     = $opts['headers'] ?? [];
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => !empty($opts['follow']),
        CURLOPT_TIMEOUT        => (int)($opts['timeout'] ?? 15),
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$respHeaders): int {
            $trim = trim($line);
            if ($trim === '' || strpos($trim, ':') === false) {
                return strlen($line);
            }
            [$k, $v] = explode(':', $trim, 2);
            $lk = strtolower(trim($k));
            $val = trim($v);
            if (!isset($respHeaders[$lk])) {
                $respHeaders[$lk] = $val;
            }
            if ($lk === 'set-cookie') {
                $respHeaders['set-cookie-all'][] = $val;
            }
            return strlen($line);
        },
    ]);

    if (array_key_exists('body', $opts)) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $opts['body']);
    }
    if (!empty($opts['cookie'])) {
        curl_setopt($ch, CURLOPT_COOKIE, (string)$opts['cookie']);
    }

    $body = curl_exec($ch);
    if ($body === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException("HTTP error for {$method} {$url}: {$err}");
    }
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'status'  => $status,
        'headers' => $respHeaders,
        'body'    => (string)$body,
    ];
}
