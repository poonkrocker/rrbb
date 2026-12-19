<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once RRBB_ROOT . '/_marketing_helpers.php';
require_once RRBB_ROOT . '/_archivo_votes_helpers.php';
require_once RRBB_ROOT . '/_deploy_helpers.php';
require_once RRBB_ROOT . '/_home_config.php';

$cfg = rrbb_test_load_config();
$pdo = rrbb_test_pdo($cfg);

// 1. SSRF URL / IP protections (_marketing_helpers.php)
$unsafeUrls = [
    'http://arrabbiata.com.ar/Uploads/a.webp',
    'file:///etc/passwd',
    'gopher://127.0.0.1:80/',
    'https://127.0.0.1/test.jpg',
    'https://localhost/test.jpg',
    'https://169.254.169.254/latest/meta-data/',
    'https://10.0.0.1/test.jpg',
    'https://[::1]/test.jpg',
    'https://evil.example.org/test.jpg',
    'https://user:pass@arrabbiata.com.ar/test.jpg',
    'https://arrabbiata.com.ar:8443/test.jpg',
];
foreach ($unsafeUrls as $badUrl) {
    $threw = false;
    try {
        rrbbMarketingValidateRemoteUrl($badUrl, $cfg);
    } catch (Throwable $e) {
        $threw = true;
    }
    rrbb_test_assert($threw, "Unsafe marketing URL was not rejected: {$badUrl}");
}

$validParsed = rrbbMarketingValidateRemoteUrl('https://arrabbiata.com.ar/Uploads/Img005.webp', $cfg);
rrbb_test_assert_equals('arrabbiata.com.ar', $validParsed['host'], 'Valid image host mismatch');

foreach (['127.0.0.1', '10.0.0.5', '172.16.0.1', '192.168.1.10', '169.254.169.254', '::1', 'fe80::1', 'fc00::1', '100.64.0.1'] as $privIp) {
    rrbb_test_assert(!rrbbMarketingIsSafePublicIp($privIp), "Private/special IP allowed: {$privIp}");
}
rrbb_test_assert(rrbbMarketingIsSafePublicIp('142.250.190.46'), 'Public IPv4 unexpectedly rejected');

// Verify redirect to private/unapproved host raises exception
$threwRedir = false;
try {
    $next = rrbbMarketingResolveRedirectUrl('https://lh3.googleusercontent.com/photo.jpg', 'https://169.254.169.254/latest');
    rrbbMarketingValidateRemoteUrl($next, $cfg);
} catch (Throwable $e) {
    $threwRedir = true;
}
rrbb_test_assert($threwRedir, 'Redirect to metadata IP was not blocked');

// 2. Votes secret fail-closed & trusted proxy IP resolution (_archivo_votes_helpers.php)
$savedEnvVoteSecret = getenv('RRBB_VOTES_SECRET');
putenv('RRBB_VOTES_SECRET');
try {
    rrbb_test_assert(!rrbbVotesIsConfigured([]), 'Votes must fail closed when secret is absent');
    rrbb_test_assert(!rrbbVotesIsConfigured(['votes_secret' => 'rrbb-votes-2026']), 'Known placeholder votes secret must be rejected');
    rrbb_test_assert(rrbbVotesIsConfigured(['votes_secret' => 'strong-ci-secret-key-at-least-32-chars']), 'Strong votes secret rejected');
} finally {
    if ($savedEnvVoteSecret !== false) {
        putenv('RRBB_VOTES_SECRET=' . $savedEnvVoteSecret);
    }
}

$spoofIp = rrbbResolveClientIp([], [
    'REMOTE_ADDR'             => '198.51.100.25',
    'HTTP_X_FORWARDED_FOR'    => '203.0.113.99',
    'HTTP_CF_CONNECTING_IP'   => '203.0.113.88',
]);
rrbb_test_assert_equals('198.51.100.25', $spoofIp, 'Untrusted proxy headers must be ignored');

$cfIp = rrbbResolveClientIp([], [
    'REMOTE_ADDR'           => '104.16.10.5', // Cloudflare CIDR
    'HTTP_CF_CONNECTING_IP' => '203.0.113.77',
]);
rrbb_test_assert_equals('203.0.113.77', $cfIp, 'CF-Connecting-IP should apply when REMOTE_ADDR is a trusted Cloudflare proxy');

// 3. Deploy permissions & path/syntax validation (_deploy_helpers.php)
$unauth = false;
try {
    rrbbAuthorizeDeployAdmin($pdo, [], $cfg);
} catch (RuntimeException $e) {
    $unauth = true;
}
rrbb_test_assert($unauth, 'Deploy authorization must reject empty session');

rrbb_test_assert(rrbbDeployValidateRelativePath('config.php') === null, 'config.php must never be deployable');
rrbb_test_assert(rrbbDeployValidateRelativePath('../outside.php') === null, 'Path traversal must be rejected');
rrbb_test_assert(rrbbDeployValidateRelativePath('.env') === null, '.env must be rejected');
rrbb_test_assert(rrbbDeployValidateRelativePath('api/marketing/.htaccess') === null, 'Nested .htaccess outside allowlist must be rejected');
rrbb_test_assert(rrbbDeployValidateRelativePath('shell.phar') === null, '.phar must be rejected');
rrbb_test_assert(rrbbDeployValidateRelativePath('index.php') === 'index.php', 'index.php should be deployable');

$tmpBadRoot = sys_get_temp_dir() . '/rrbb_deploy_test_' . bin2hex(random_bytes(4));
@mkdir($tmpBadRoot, 0755, true);
try {
    file_put_contents($tmpBadRoot . '/index.php', "<?php echo 'broken'; \$x = ;");
    $syntaxRejected = false;
    try {
        rrbbDeployValidateSourceFile($tmpBadRoot, 'index.php');
    } catch (RuntimeException $e) {
        $syntaxRejected = true;
    }
    rrbb_test_assert($syntaxRejected, 'Broken PHP file syntax must fail deploy preflight');
} finally {
    @unlink($tmpBadRoot . '/index.php');
    @rmdir($tmpBadRoot);
}

// 4. Home config validation & partial POST preservation (_home_config.php)
rrbb_test_assert_equals('https://arrabbiata.com.ar/Uploads/Img005.webp', rrbbSanitizeHomeUrl('javascript:alert(1)', 'https://arrabbiata.com.ar/Uploads/Img005.webp', 'image'), 'javascript: URL must fall back');
rrbb_test_assert_equals('https://arrabbiata.com.ar/Uploads/Img005.webp', rrbbSanitizeHomeUrl('https://evil.example/x.png', 'https://arrabbiata.com.ar/Uploads/Img005.webp', 'image'), 'Unauthorized external URL must fall back');

$existingCfg = rrbbDefaultHomeConfig();
$mergedCfg   = rrbbMergeHomeConfigFromPost($existingCfg, ['home_form_sections' => ['hero'], 'hero_h1' => 'TITULO PARCIAL TEST'], $pdo);
rrbb_test_assert_equals('TITULO PARCIAL TEST', $mergedCfg['hero']['h1'], 'Submitted hero_h1 must update');
rrbb_test_assert_equals($existingCfg['nosotros']['title'], $mergedCfg['nosotros']['title'], 'Omitted nosotros section must be preserved');
rrbb_test_assert_equals($existingCfg['ubicacion']['title'], $mergedCfg['ubicacion']['title'], 'Omitted ubicacion section must be preserved');

// 5. Static scan guaranteeing zero legacy hardcoded secret literals across repo PHP files
$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator(RRBB_ROOT, RecursiveDirectoryIterator::SKIP_DOTS)
);
foreach ($it as $file) {
    /** @var SplFileInfo $file */
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') continue;
    $p = str_replace('\\', '/', $file->getPathname());
    if (preg_match('#/(\.git|vendor|tests)/#', $p)) continue;
    $contents = (string)file_get_contents($p);
    rrbb_test_assert(
        strpos($contents, 'rrbb-votes-2026') === false && strpos($contents, 'rrbb-track-2026') === false,
        "Legacy hardcoded secret string found in {$p}"
    );
}

echo "03_security_ssrf_votes_deploy_home_test: OK\n";
