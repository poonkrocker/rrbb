<?php
/**
 * _marketing_helpers.php — Helpers de persistencia, seguridad, validación y almacenamiento
 *                          para el generador de publicaciones de Instagram de Arrabbiata.
 *
 * Reutiliza la sesión de administración, CSRF y convenciones de esquema del proyecto.
 * No modifica JSON históricos ni menu_items ni weekly_pizza_meta.
 */

declare(strict_types=1);

require_once __DIR__ . '/_archivo_data.php';
require_once __DIR__ . '/_marketing_templates.php';

if (!function_exists('rrbbMarketingStartSession')) {
    function rrbbMarketingStartSession(): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

if (!function_exists('rrbbMarketingJsonResponse')) {
    function rrbbMarketingJsonResponse(array $payload, int $statusCode = 200): void {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('rrbbMarketingRequireAdmin')) {
    function rrbbMarketingRequireAdmin(): void {
        rrbbMarketingStartSession();
        if (empty($_SESSION['admin_id'])) {
            rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Sesión no iniciada o expirada.'], 401);
        }
    }
}

if (!function_exists('rrbbMarketingVerifyCsrf')) {
    function rrbbMarketingVerifyCsrf(?string $token = null): void {
        $expected = (string)($_SESSION['csrf_token'] ?? '');
        if ($token === null) {
            $token = (string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        }
        if ($expected === '' || $token === '' || !hash_equals($expected, $token)) {
            rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Token de seguridad (CSRF) inválido.'], 403);
        }
    }
}

if (!function_exists('rrbbMarketingValidateEntryKey')) {
    function rrbbMarketingValidateEntryKey(string $raw): string {
        $key = strtolower(trim($raw));
        if ($key === '' || strlen($key) > 120) {
            return '';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}_[a-z0-9][a-z0-9\-_]{0,108}$/', $key)) {
            return '';
        }
        return $key;
    }
}

if (!function_exists('rrbbMarketingUploadsRoot')) {
    function rrbbMarketingUploadsRoot(): string {
        $docRoot = rtrim(str_replace('\\', '/', (string)($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
        if ($docRoot !== '' && is_dir($docRoot)) {
            return $docRoot . '/Uploads';
        }
        return rtrim(str_replace('\\', '/', __DIR__), '/') . '/Uploads';
    }
}

if (!function_exists('rrbbMarketingEnsureBaseDir')) {
    function rrbbMarketingEnsureBaseDir(): string {
        $base = rrbbMarketingUploadsRoot() . '/marketing';
        if (!is_dir($base)) {
            @mkdir($base, 0755, true);
        }
        $ht = $base . '/.htaccess';
        if (is_dir($base) && !is_file($ht)) {
            $rules = implode("\n", [
                'Options -Indexes',
                '<FilesMatch "\.(json|php\d?|phtml|phar|shtml|cgi|pl|svg)$">',
                '  Require all denied',
                '</FilesMatch>',
                '',
            ]);
            @file_put_contents($ht, $rules);
        }
        $weekly = $base . '/weekly-pizzas';
        if (!is_dir($weekly)) {
            @mkdir($weekly, 0755, true);
        }
        return $weekly;
    }
}

if (!function_exists('rrbbMarketingEnsureEntryDir')) {
    function rrbbMarketingEnsureEntryDir(int $year, string $entryKey): array {
        if ($year < 2022 || $year > 2100) {
            throw new InvalidArgumentException('Año inválido.');
        }
        $safeKey = rrbbMarketingValidateEntryKey($entryKey);
        if ($safeKey === '') {
            throw new InvalidArgumentException('Clave histórica de edición inválida.');
        }
        $weeklyBase = rrbbMarketingEnsureBaseDir();
        $relDir     = '/Uploads/marketing/weekly-pizzas/' . $year . '/' . $safeKey;
        $absDir     = $weeklyBase . '/' . $year . '/' . $safeKey;

        if (!is_dir($absDir) && !@mkdir($absDir, 0755, true) && !is_dir($absDir)) {
            throw new RuntimeException('No se pudo crear la carpeta de almacenamiento.');
        }

        $realBase = realpath($weeklyBase);
        $realDir  = realpath($absDir);
        if ($realBase === false || $realDir === false || strpos($realDir, $realBase) !== 0) {
            throw new RuntimeException('Ruta de almacenamiento no autorizada.');
        }

        return [
            'abs' => str_replace('\\', '/', $realDir),
            'rel' => $relDir,
            'key' => $safeKey,
        ];
    }
}

if (!function_exists('rrbbMarketingEnsureSchema')) {
    function rrbbMarketingEnsureSchema(PDO $pdo, bool $force = false): void {
        $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS weekly_pizza_creatives (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    entry_key VARCHAR(120) NOT NULL,
                    source_year SMALLINT NOT NULL,
                    source_week_start DATE NOT NULL,
                    source_name VARCHAR(200) NOT NULL,
                    template_id VARCHAR(64) NOT NULL,
                    format VARCHAR(20) NOT NULL,
                    config_json TEXT NOT NULL,
                    source_photo_path VARCHAR(500) NOT NULL DEFAULT '',
                    output_path VARCHAR(500) NOT NULL DEFAULT '',
                    output_mime VARCHAR(50) NOT NULL DEFAULT 'image/png',
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )
            ");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_wpc_entry_key ON weekly_pizza_creatives (entry_key)");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_wpc_year ON weekly_pizza_creatives (source_year)");
            return;
        }

        $flagFile = rtrim(sys_get_temp_dir(), '/\\') . '/rrbb_marketing_creatives_schema_v1.ok';
        if (!$force && @is_file($flagFile) && (time() - (int)@filemtime($flagFile) < 86400)) {
            return;
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS weekly_pizza_creatives (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                entry_key VARCHAR(120) NOT NULL,
                source_year SMALLINT NOT NULL,
                source_week_start DATE NOT NULL,
                source_name VARCHAR(200) NOT NULL,
                template_id VARCHAR(64) NOT NULL,
                format VARCHAR(20) NOT NULL,
                config_json LONGTEXT NOT NULL,
                source_photo_path VARCHAR(500) NOT NULL DEFAULT '',
                output_path VARCHAR(500) NOT NULL DEFAULT '',
                output_mime VARCHAR(50) NOT NULL DEFAULT 'image/png',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_wpc_entry_key (entry_key),
                INDEX idx_wpc_year_week (source_year, source_week_start)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        @file_put_contents($flagFile, (string)time());
    }
}

if (!function_exists('rrbbMarketingMimeToExt')) {
    function rrbbMarketingMimeToExt(string $mime): string {
        $map = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
        ];
        return $map[strtolower(trim($mime))] ?? '';
    }
}

if (!function_exists('rrbbMarketingDetectMimeFromBytes')) {
    function rrbbMarketingDetectMimeFromBytes(string $bytes): string {
        if ($bytes === '') return '';
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi) {
                $mime = (string)finfo_buffer($fi, $bytes);
                finfo_close($fi);
                return strtolower(trim($mime));
            }
        }
        $info = @getimagesizefromstring($bytes);
        return is_array($info) && !empty($info['mime']) ? strtolower(trim((string)$info['mime'])) : '';
    }
}

if (!function_exists('rrbbMarketingAllowedImageHosts')) {
    function rrbbMarketingAllowedImageHosts(?array $config = null): array {
        $exact = [
            'arrabbiata.com.ar',
            'carta.arrabbiata.com.ar',
            'tienda.arrabbiata.com.ar',
            'lafamosa.com.ar',
            'lh3.googleusercontent.com',
            'lh4.googleusercontent.com',
            'lh5.googleusercontent.com',
            'lh6.googleusercontent.com',
            'drive.google.com',
            'storage.googleapis.com',
        ];
        $suffixes = [
            '.googleusercontent.com',
            '.arrabbiata.com.ar',
            '.lafamosa.com.ar',
            '.pizzalog.net',
        ];

        $extra = $config['marketing']['allowed_image_hosts'] ?? [];
        if (is_array($extra)) {
            foreach ($extra as $item) {
                if (!is_string($item)) continue;
                $h = strtolower(rtrim(trim($item), '.'));
                if ($h === '' || strpos($h, '*') !== false || preg_match('/[\s\/:@\\\\]/', $h)) {
                    continue;
                }
                if ($h[0] === '.') {
                    if (substr_count($h, '.') >= 2 && !preg_match('/\.(localhost|local|internal|lan|arpa)$/i', $h)) {
                        $suffixes[] = $h;
                    }
                } elseif (strpos($h, '.') !== false && !preg_match('/(^|\.)(localhost|local|internal|lan|arpa)$/i', $h)) {
                    $exact[] = $h;
                }
            }
        }

        return [
            'exact'    => array_values(array_unique($exact)),
            'suffixes' => array_values(array_unique($suffixes)),
        ];
    }
}

if (!function_exists('rrbbMarketingIsHostAllowed')) {
    function rrbbMarketingIsHostAllowed(string $host, ?array $config = null): bool {
        $host = strtolower(rtrim(trim($host), '.'));
        if ($host === '' || strlen($host) > 253) {
            return false;
        }
        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return false;
        }
        if ($host === 'localhost' || preg_match('/\.(localhost|local|internal|lan|home\.arpa|arpa)$/i', $host)) {
            return false;
        }
        if (!preg_match('/^[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?)+$/', $host)) {
            return false;
        }

        $allowed = rrbbMarketingAllowedImageHosts($config);
        if (in_array($host, $allowed['exact'], true)) {
            return true;
        }
        foreach ($allowed['suffixes'] as $suf) {
            if (strlen($host) > strlen($suf) && substr($host, -strlen($suf)) === $suf) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('rrbbMarketingIpInCidr')) {
    function rrbbMarketingIpInCidr(string $ip, string $cidr): bool {
        $parts = explode('/', $cidr, 2);
        if (count($parts) !== 2) {
            return false;
        }
        [$net, $maskStr] = $parts;
        $ipBin  = @inet_pton($ip);
        $netBin = @inet_pton($net);
        if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin)) {
            return false;
        }
        $maxBits = strlen($ipBin) * 8;
        $mask    = (int)$maskStr;
        if ($mask < 0 || $mask > $maxBits) {
            return false;
        }

        $fullBytes = intdiv($mask, 8);
        $remBits   = $mask % 8;
        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($netBin, 0, $fullBytes)) {
            return false;
        }
        if ($remBits > 0) {
            $byteMask = (0xFF << (8 - $remBits)) & 0xFF;
            if ((ord($ipBin[$fullBytes]) & $byteMask) !== (ord($netBin[$fullBytes]) & $byteMask)) {
                return false;
            }
        }
        return true;
    }
}

if (!function_exists('rrbbMarketingIsSafePublicIp')) {
    function rrbbMarketingIsSafePublicIp(string $ip): bool {
        $ip = trim($ip);
        if ($ip === '' || strpos($ip, '%') !== false) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        $isV4 = (strpos($ip, ':') === false);
        $blocked = $isV4
            ? [
                '0.0.0.0/8',
                '10.0.0.0/8',
                '100.64.0.0/10',
                '127.0.0.0/8',
                '169.254.0.0/16',
                '172.16.0.0/12',
                '192.0.0.0/24',
                '192.0.2.0/24',
                '192.88.99.0/24',
                '192.168.0.0/16',
                '198.18.0.0/15',
                '198.51.100.0/24',
                '203.0.113.0/24',
                '224.0.0.0/4',
                '240.0.0.0/4',
                '255.255.255.255/32',
            ]
            : [
                '::/96',
                '::1/128',
                '::ffff:0:0/96',
                '64:ff9b::/96',
                '64:ff9b:1::/48',
                '100::/64',
                '2001::/23',
                '2001:db8::/32',
                'fc00::/7',
                'fe80::/10',
                'ff00::/8',
            ];

        foreach ($blocked as $cidr) {
            if (rrbbMarketingIpInCidr($ip, $cidr)) {
                return false;
            }
        }
        return true;
    }
}

if (!function_exists('rrbbMarketingValidateRemoteUrl')) {
    function rrbbMarketingValidateRemoteUrl(string $url, ?array $config = null): array {
        $url = trim($url);
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            throw new InvalidArgumentException('URL de imagen inválida.');
        }
        if (preg_match('#^[a-z][a-z0-9+\-.]*://[^/?\#]*@#i', $url)) {
            throw new InvalidArgumentException('No se permiten credenciales en la URL.');
        }

        $parts = @parse_url($url);
        if (!is_array($parts)) {
            throw new InvalidArgumentException('URL de imagen inválida.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('No se permiten credenciales en la URL.');
        }

        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if ($scheme !== 'https') {
            throw new InvalidArgumentException('Solo se permiten URLs HTTPS seguras.');
        }

        if (isset($parts['port']) && (int)$parts['port'] !== 443) {
            throw new InvalidArgumentException('Puerto de imagen no permitido.');
        }

        $host = strtolower(rtrim((string)($parts['host'] ?? ''), '.'));
        if (!rrbbMarketingIsHostAllowed($host, $config)) {
            throw new InvalidArgumentException('Dominio de imagen no autorizado.');
        }

        $path  = (string)($parts['path'] ?? '/');
        if ($path === '') {
            $path = '/';
        }
        $query = isset($parts['query']) && $parts['query'] !== '' ? ('?' . $parts['query']) : '';

        return [
            'url'   => 'https://' . $host . $path . $query,
            'host'  => $host,
            'port'  => 443,
            'path'  => $path,
            'query' => $query,
        ];
    }
}

if (!function_exists('rrbbMarketingResolveSafeIps')) {
    function rrbbMarketingResolveSafeIps(string $host, ?callable $dnsResolver = null): array {
        $ips = [];
        if ($dnsResolver !== null) {
            $raw = $dnsResolver($host);
            if (is_array($raw)) {
                foreach ($raw as $ip) {
                    if (is_string($ip) && trim($ip) !== '') {
                        $ips[] = trim($ip);
                    }
                }
            }
        } else {
            if (function_exists('dns_get_record')) {
                $recs = @dns_get_record($host, DNS_A | DNS_AAAA);
                if (is_array($recs)) {
                    foreach ($recs as $r) {
                        if (!empty($r['ip'])) {
                            $ips[] = (string)$r['ip'];
                        }
                        if (!empty($r['ipv6'])) {
                            $ips[] = (string)$r['ipv6'];
                        }
                    }
                }
            }
            if (empty($ips)) {
                $v4 = @gethostbynamel($host);
                if (is_array($v4)) {
                    foreach ($v4 as $ip) {
                        $ips[] = (string)$ip;
                    }
                }
            }
        }

        $ips = array_values(array_unique($ips));
        if (empty($ips)) {
            throw new RuntimeException('No se pudo resolver el dominio de la imagen.');
        }

        $v4List = [];
        $v6List = [];
        foreach ($ips as $ip) {
            if (!rrbbMarketingIsSafePublicIp($ip)) {
                throw new InvalidArgumentException('Dirección IP no permitida para imagen remota.');
            }
            if (strpos($ip, ':') === false) {
                $v4List[] = $ip;
            } else {
                $v6List[] = $ip;
            }
        }

        return array_merge($v4List, $v6List);
    }
}

if (!function_exists('rrbbMarketingResolveRedirectUrl')) {
    function rrbbMarketingResolveRedirectUrl(string $baseUrl, string $location): string {
        $loc = trim($location);
        if ($loc === '' || preg_match('/[\x00-\x1f\x7f\\\\]/', $loc)) {
            throw new InvalidArgumentException('Destino de redirección inválido.');
        }
        if (preg_match('#^[a-z][a-z0-9+\-.]*://#i', $loc)) {
            return $loc;
        }
        $base = @parse_url($baseUrl);
        if (!is_array($base) || empty($base['host'])) {
            throw new InvalidArgumentException('URL base inválida.');
        }
        $scheme = strtolower((string)($base['scheme'] ?? 'https'));
        $host   = (string)$base['host'];
        if (strpos($loc, '//') === 0) {
            return $scheme . ':' . $loc;
        }
        if ($loc[0] === '/') {
            return $scheme . '://' . $host . $loc;
        }
        $basePath = (string)($base['path'] ?? '/');
        $dirPath  = substr($basePath, -1) === '/' ? $basePath : (rtrim(dirname($basePath), '/') . '/');
        if ($dirPath === '//') {
            $dirPath = '/';
        }
        return $scheme . '://' . $host . $dirPath . $loc;
    }
}

if (!function_exists('rrbbMarketingFetchRemoteImage')) {
    /**
     * Descarga segura de imagen remota con protección SSRF:
     * - HTTPS estricto, puertos/credenciales bloqueados y allowlist de dominios.
     * - Validación completa de registros DNS (A + AAAA) y rangos especiales IPv4/IPv6.
     * - Redirecciones desactivadas en cURL y seguidas manualmente re-validando cada salto.
     * - Conexión anclada a IP validada (CURLOPT_RESOLVE) contra DNS rebinding.
     * - Límite estricto de tamaño, timeouts y MIME/imagen real.
     *
     * Devuelve ['bytes' => string, 'mime' => string, 'ext' => string].
     */
    function rrbbMarketingFetchRemoteImage(string $url, int $maxBytes = 8388608, ?array $config = null, ?array $hooks = null): array {
        if ($maxBytes < 1024) {
            $maxBytes = 1024;
        }

        $dnsHook  = (is_array($hooks) && isset($hooks['dns']) && is_callable($hooks['dns'])) ? $hooks['dns'] : null;
        $httpHook = (is_array($hooks) && isset($hooks['http']) && is_callable($hooks['http'])) ? $hooks['http'] : null;

        if ($httpHook === null && !function_exists('curl_init')) {
            throw new RuntimeException('La extensión cURL es obligatoria para descargar imágenes de forma segura.');
        }

        $maxRedirects = 3;
        $currentUrl   = trim($url);
        $bytes        = '';

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            $parsed   = rrbbMarketingValidateRemoteUrl($currentUrl, $config);
            $cleanUrl = $parsed['url'];
            $host     = $parsed['host'];
            $safeIps  = rrbbMarketingResolveSafeIps($host, $dnsHook);
            $pinnedIp = $safeIps[0];

            $code     = 0;
            $location = '';
            $body     = '';
            $err      = '';
            $tooLarge = false;

            if ($httpHook !== null) {
                $resp = $httpHook($cleanUrl, $pinnedIp, $maxBytes, $hop);
                if (!is_array($resp)) {
                    throw new RuntimeException('Error en el cliente HTTP.');
                }
                $code     = (int)($resp['code'] ?? 0);
                $location = (string)($resp['location'] ?? '');
                $body     = (string)($resp['body'] ?? '');
                $err      = (string)($resp['error'] ?? '');
                if (strlen($body) > $maxBytes) {
                    $tooLarge = true;
                }
            } else {
                $resolveIp = (strpos($pinnedIp, ':') !== false) ? ('[' . $pinnedIp . ']') : $pinnedIp;
                $ch = curl_init($cleanUrl);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER     => false,
                    CURLOPT_FOLLOWLOCATION     => false,
                    CURLOPT_MAXREDIRS          => 0,
                    CURLOPT_PROTOCOLS          => CURLPROTO_HTTPS,
                    CURLOPT_REDIR_PROTOCOLS    => 0,
                    CURLOPT_RESOLVE            => ["{$host}:443:{$resolveIp}"],
                    CURLOPT_DNS_USE_GLOBAL_CACHE => false,
                    CURLOPT_CONNECTTIMEOUT     => 6,
                    CURLOPT_TIMEOUT            => 12,
                    CURLOPT_SSL_VERIFYPEER     => true,
                    CURLOPT_SSL_VERIFYHOST     => 2,
                    CURLOPT_USERAGENT          => 'ArrabbiataMarketingGenerator/1.0',
                    CURLOPT_HEADERFUNCTION     => static function ($ch, string $headerLine) use (&$location, &$tooLarge, $maxBytes): int {
                        if (preg_match('/^Location:\s*(.+)$/i', trim($headerLine), $m)) {
                            $location = trim($m[1]);
                        }
                        if (preg_match('/^Content-Length:\s*(\d+)$/i', trim($headerLine), $m)) {
                            if ((int)$m[1] > $maxBytes) {
                                $tooLarge = true;
                                return 0;
                            }
                        }
                        return strlen($headerLine);
                    },
                    CURLOPT_WRITEFUNCTION      => static function ($ch, string $chunk) use (&$body, &$tooLarge, $maxBytes): int {
                        if (strlen($body) + strlen($chunk) > $maxBytes) {
                            $tooLarge = true;
                            return 0;
                        }
                        $body .= $chunk;
                        return strlen($chunk);
                    },
                ]);

                $ok        = curl_exec($ch);
                $code      = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $primaryIp = (string)curl_getinfo($ch, CURLINFO_PRIMARY_IP);
                $err       = curl_error($ch);
                curl_close($ch);

                if ($tooLarge) {
                    throw new RuntimeException('La imagen remota excede el límite máximo permitido.');
                }
                if ($primaryIp !== '' && !rrbbMarketingIsSafePublicIp($primaryIp)) {
                    throw new InvalidArgumentException('Conexión bloqueada hacia IP no permitida.');
                }
                if ($ok === false && $code === 0) {
                    throw new RuntimeException('No se pudo obtener la imagen remota' . ($err ? ': ' . $err : '.'));
                }
            }

            if ($tooLarge) {
                throw new RuntimeException('La imagen remota excede el límite máximo permitido.');
            }

            if (in_array($code, [301, 302, 303, 307, 308], true)) {
                if ($hop >= $maxRedirects) {
                    throw new RuntimeException('Demasiadas redirecciones al obtener la imagen remota.');
                }
                if ($location === '') {
                    throw new RuntimeException('Redirección sin destino válido.');
                }
                $currentUrl = rrbbMarketingResolveRedirectUrl($cleanUrl, $location);
                continue;
            }

            if ($code < 200 || $code >= 300) {
                throw new RuntimeException('No se pudo obtener la imagen remota' . ($err ? ': ' . $err : ' (HTTP ' . $code . ').'));
            }

            $bytes = $body;
            break;
        }

        if ($bytes === '') {
            throw new RuntimeException('La imagen remota está vacía.');
        }
        if (strlen($bytes) > $maxBytes) {
            throw new RuntimeException('La imagen remota excede el límite máximo permitido.');
        }

        $mime = rrbbMarketingDetectMimeFromBytes($bytes);
        $ext  = rrbbMarketingMimeToExt($mime);
        $info = @getimagesizefromstring($bytes);
        $imgMime = is_array($info) && !empty($info['mime']) ? strtolower(trim((string)$info['mime'])) : '';
        if ($ext === '' || !is_array($info) || ($info[0] ?? 0) <= 0 || ($info[1] ?? 0) <= 0 || rrbbMarketingMimeToExt($imgMime) === '') {
            throw new RuntimeException('El recurso remoto no es una imagen válida (JPG, PNG, WEBP o GIF).');
        }

        return [
            'bytes' => $bytes,
            'mime'  => $mime,
            'ext'   => $ext,
        ];
    }
}

if (!function_exists('rrbbMarketingResolveLocalUploadFile')) {
    /**
     * Resuelve una ruta relativa /Uploads/... verificando que no exista path traversal.
     */
    function rrbbMarketingResolveLocalUploadFile(string $relUrl): ?string {
        $clean = (string)(strtok(trim($relUrl), '?') ?: '');
        if ($clean === '' || $clean[0] !== '/') {
            return null;
        }
        if (stripos($clean, '/Uploads/') !== 0) {
            return null;
        }
        $uploadsRoot = realpath(rrbbMarketingUploadsRoot());
        if ($uploadsRoot === false) {
            return null;
        }
        $relInside = ltrim(substr($clean, strlen('/Uploads/')), '/');
        if ($relInside === '' || strpos($relInside, '..') !== false) {
            return null;
        }
        $candidate = $uploadsRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relInside);
        $real      = realpath($candidate);
        if ($real === false || !is_file($real)) {
            return null;
        }
        if (strpos($real, $uploadsRoot) !== 0) {
            return null;
        }
        return $real;
    }
}

if (!function_exists('rrbbMarketingSafeDeleteManagedFile')) {
    function rrbbMarketingSafeDeleteManagedFile(string $relPath): bool {
        $clean = trim($relPath);
        if ($clean === '' || stripos($clean, '/Uploads/marketing/weekly-pizzas/') !== 0) {
            return false;
        }
        if (strpos($clean, '..') !== false) {
            return false;
        }
        $weeklyBase = realpath(rrbbMarketingUploadsRoot() . '/marketing/weekly-pizzas');
        if ($weeklyBase === false) {
            return false;
        }
        $abs  = rrbbMarketingUploadsRoot() . substr($clean, strlen('/Uploads'));
        $real = realpath($abs);
        if ($real === false || !is_file($real)) {
            return false;
        }
        if (strpos($real, $weeklyBase) !== 0) {
            return false;
        }
        return @unlink($real);
    }
}
