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
        if (preg_match('/^pz_\d{4}_[a-f0-9]{8,16}$/', $key)) {
            return $key;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}_[a-z0-9][a-z0-9\-_]{0,108}$/', $key)) {
            return $key;
        }
        return '';
    }
}

if (!function_exists('rrbbMarketingExtractYearFromKey')) {
    function rrbbMarketingExtractYearFromKey(string $entryKey): int {
        $key = strtolower(trim($entryKey));
        if (preg_match('/^pz_(\d{4})_[a-f0-9]{8,16}$/', $key, $m)) {
            return (int)$m[1];
        }
        if (preg_match('/^(\d{4})-\d{2}-\d{2}_/', $key, $m)) {
            return (int)$m[1];
        }
        return 0;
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
        if (!is_dir($base) && !@mkdir($base, 0755, true) && !is_dir($base)) {
            throw new RuntimeException('No se pudo crear la carpeta base de marketing.');
        }
        $ht = $base . '/.htaccess';
        if (is_dir($base)) {
            $rules = implode("\n", [
                'Options -Indexes',
                '<FilesMatch "\.(json|lock|php\d?|phtml|phar|shtml|cgi|pl|svg)$">',
                '  Require all denied',
                '</FilesMatch>',
                '',
            ]);
            if (!is_file($ht) || strpos((string)@file_get_contents($ht), 'lock') === false) {
                if (@file_put_contents($ht, $rules) === false) {
                    throw new RuntimeException('No se pudo proteger la carpeta de marketing (.htaccess).');
                }
            }
        }
        $weekly = $base . '/weekly-pizzas';
        if (!is_dir($weekly) && !@mkdir($weekly, 0755, true) && !is_dir($weekly)) {
            throw new RuntimeException('No se pudo crear la carpeta weekly-pizzas.');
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
    /**
     * Verifica de forma pasiva (sin DDL) que exista weekly_pizza_creatives.
     * La creación y actualización del esquema se realiza mediante migrations/migrate.php.
     */
    function rrbbMarketingEnsureSchema(PDO $pdo, bool $force = false): void {
        try {
            $pdo->query("SELECT 1 FROM weekly_pizza_creatives LIMIT 1");
        } catch (PDOException $e) {
            throw new RuntimeException('La tabla weekly_pizza_creatives no existe. Ejecutá migrations/migrate.php up.', 0, $e);
        }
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

if (!function_exists('rrbbMarketingWriteFileAtomic')) {
    function rrbbMarketingWriteFileAtomic(string $destAbs, string $bytes): void {
        $dir = dirname($destAbs);
        if (!is_dir($dir) || !is_writable($dir)) {
            throw new RuntimeException('La carpeta de destino no tiene permisos de escritura.');
        }
        $tmpAbs = $dir . '/.tmp-' . bin2hex(random_bytes(6)) . '-' . basename($destAbs);
        $written = @file_put_contents($tmpAbs, $bytes, LOCK_EX);
        if ($written === false || $written !== strlen($bytes) || @filesize($tmpAbs) !== strlen($bytes)) {
            if (is_file($tmpAbs)) {
                @unlink($tmpAbs);
            }
            throw new RuntimeException('Error al escribir archivo de forma íntegra.');
        }
        @chmod($tmpAbs, 0644);
        if (!@rename($tmpAbs, $destAbs)) {
            if (is_file($tmpAbs)) {
                @unlink($tmpAbs);
            }
            throw new RuntimeException('No se pudo confirmar la escritura atómica del archivo.');
        }
    }
}

if (!function_exists('rrbbMarketingAcquireEntryLock')) {
    function rrbbMarketingAcquireEntryLock(string $absDir) {
        $lockPath = rtrim(str_replace('\\', '/', $absDir), '/') . '/.entry.lock';
        $fp = @fopen($lockPath, 'c+');
        if ($fp === false) {
            throw new RuntimeException('No se pudo obtener bloqueo de concurrencia para la edición.');
        }
        if (!@flock($fp, LOCK_EX)) {
            @fclose($fp);
            throw new RuntimeException('No se pudo bloquear la edición para escritura segura.');
        }
        return $fp;
    }
}

if (!function_exists('rrbbMarketingReleaseLock')) {
    function rrbbMarketingReleaseLock($fp): void {
        if (is_resource($fp)) {
            @flock($fp, LOCK_UN);
            @fclose($fp);
        }
    }
}

if (!function_exists('rrbbMarketingSelectForUpdateClause')) {
    function rrbbMarketingSelectForUpdateClause(PDO $pdo): string {
        $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        return ($driver === 'sqlite') ? '' : ' FOR UPDATE';
    }
}

if (!function_exists('rrbbMarketingCreativeJsonFromOutput')) {
    function rrbbMarketingCreativeJsonFromOutput(string $outputRel): string {
        $jsonPath = preg_replace('#/[^/]+-([0-9]{8}-[0-9]{6}-[a-f0-9]{6})\.(png|jpg)$#i', '/creative-$1.json', $outputRel);
        return (is_string($jsonPath) && $jsonPath !== $outputRel) ? $jsonPath : '';
    }
}

if (!function_exists('rrbbMarketingSaveCreative')) {
    /**
     * Persiste atómicamente una creatividad de Instagram (fuente congelada, imagen exportada,
     * JSON de metadatos validado y registro SQL en transacción) con rollback completo ante fallos.
     */
    function rrbbMarketingSaveCreative(PDO $pdo, array $params, ?array $config = null, ?array $hooks = null): array {
        $entryKey   = rrbbMarketingValidateEntryKey((string)($params['entry_key'] ?? ''));
        $sourceYear = (int)($params['source_year'] ?? 0);
        $weekStart  = trim((string)($params['source_week_start'] ?? ''));
        $sourceName = trim((string)($params['source_name'] ?? ''));
        $templateId = trim((string)($params['template_id'] ?? ''));
        $formatId   = trim((string)($params['format'] ?? ''));
        $configArr  = $params['config_arr'] ?? null;
        $creativeId = (int)($params['creative_id'] ?? 0);
        $overwrite  = !empty($params['confirm_overwrite']);
        $outBytes   = (string)($params['output_bytes'] ?? '');
        $outMime    = (string)($params['output_mime'] ?? '');
        $outExt     = (string)($params['output_ext'] ?? '');
        $srcUpload  = $params['source_upload'] ?? null;
        $sourceUrl  = trim((string)($params['source_photo_url'] ?? ''));
        $replaceSrc = !empty($params['replace_source_photo']);
        $maxSrcBytes = 10 * 1024 * 1024;

        $templates = rrbbMarketingGetTemplates();
        $formats   = rrbbMarketingGetFormats();
        if ($entryKey === '') {
            throw new InvalidArgumentException('Clave histórica de edición inválida.');
        }
        if ($sourceYear < 2022 || $sourceYear > 2100) {
            throw new InvalidArgumentException('Año de edición inválido.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart)) {
            throw new InvalidArgumentException('Fecha de inicio de semana inválida.');
        }
        if ($sourceName === '' || mb_strlen($sourceName, 'UTF-8') > 200) {
            throw new InvalidArgumentException('Nombre de pizza inválido.');
        }
        if (!isset($templates[$templateId]) || !isset($formats[$formatId])) {
            throw new InvalidArgumentException('Plantilla o formato no válido.');
        }
        if (!is_array($configArr)) {
            throw new InvalidArgumentException('Configuración de diseño inválida.');
        }
        if ($outBytes === '' || !in_array($outMime, ['image/png', 'image/jpeg'], true) || !in_array($outExt, ['png', 'jpg'], true)) {
            throw new InvalidArgumentException('Imagen exportada inválida.');
        }

        $dirInfo    = rrbbMarketingEnsureEntryDir($sourceYear, $entryKey);
        $absDir     = $dirInfo['abs'];
        $relDir     = $dirInfo['rel'];
        $lockHandle = rrbbMarketingAcquireEntryLock($absDir);

        $createdTempArtifacts = [];
        $createdSourceAbs     = null;
        $forUpdate            = rrbbMarketingSelectForUpdateClause($pdo);

        try {
            $pdo->beginTransaction();

            $existingRow = null;
            if ($creativeId > 0) {
                $st = $pdo->prepare("SELECT * FROM weekly_pizza_creatives WHERE id = ? AND entry_key = ? LIMIT 1{$forUpdate}");
                $st->execute([$creativeId, $entryKey]);
                $existingRow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
                if (!$existingRow) {
                    $pdo->rollBack();
                    return ['ok' => false, 'status' => 404, 'error' => 'La publicación a actualizar no existe.'];
                }
                if (!$overwrite) {
                    $pdo->rollBack();
                    return [
                        'ok'            => false,
                        'status'        => 409,
                        'needs_confirm' => true,
                        'error'         => 'Ya existe esta versión guardada. Confirmá si querés sobrescribirla o guardala como una nueva versión.',
                    ];
                }
            }

            $oldSourcePhotoRel = $existingRow ? (string)$existingRow['source_photo_path'] : '';
            $oldOutputRel      = $existingRow ? (string)$existingRow['output_path'] : '';
            $sourcePhotoRel    = $oldSourcePhotoRel;

            $hasUploadedSource = is_array($srcUpload) && !empty($srcUpload['tmp_name']) && (
                !empty($srcUpload['_allow_local_test']) || is_uploaded_file((string)$srcUpload['tmp_name'])
            );
            $needNewSource = $hasUploadedSource || $sourcePhotoRel === '' || $replaceSrc;

            if ($needNewSource) {
                $srcBytes = '';
                $srcExt   = '';

                if ($hasUploadedSource) {
                    if ((int)($srcUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        throw new InvalidArgumentException('Error al recibir la fotografía original.');
                    }
                    $sz = (int)($srcUpload['size'] ?? 0);
                    if ($sz <= 0 || $sz > $maxSrcBytes) {
                        throw new InvalidArgumentException('La fotografía original supera el límite permitido (10 MB).');
                    }
                    $srcBytes = (string)file_get_contents((string)$srcUpload['tmp_name']);
                    $srcMime  = rrbbMarketingDetectMimeFromBytes($srcBytes);
                    $srcExt   = rrbbMarketingMimeToExt($srcMime);
                    $srcInfo  = @getimagesizefromstring($srcBytes);
                    if ($srcExt === '' || !is_array($srcInfo) || ($srcInfo[0] ?? 0) <= 0) {
                        throw new InvalidArgumentException('La fotografía original debe ser JPG, PNG, WEBP o GIF válido.');
                    }
                } elseif ($sourceUrl !== '') {
                    if (stripos($sourceUrl, '/Uploads/') === 0) {
                        $localAbs = rrbbMarketingResolveLocalUploadFile($sourceUrl);
                        if ($localAbs === null || filesize($localAbs) > $maxSrcBytes) {
                            throw new InvalidArgumentException('Fotografía local no encontrada o demasiado grande.');
                        }
                        $srcBytes = (string)file_get_contents($localAbs);
                        $srcMime  = rrbbMarketingDetectMimeFromBytes($srcBytes);
                        $srcExt   = rrbbMarketingMimeToExt($srcMime);
                        if ($srcExt === '') {
                            throw new InvalidArgumentException('La fotografía local no tiene un formato de imagen válido.');
                        }
                    } elseif (preg_match('#^https://#i', $sourceUrl)) {
                        $fetched  = rrbbMarketingFetchRemoteImage($sourceUrl, $maxSrcBytes, $config, $hooks);
                        $srcBytes = $fetched['bytes'];
                        $srcExt   = $fetched['ext'];
                    } else {
                        throw new InvalidArgumentException('URL de fotografía fuente no permitida (solo rutas locales /Uploads/ o HTTPS autorizado).');
                    }
                }

                if ($srcBytes !== '' && $srcExt !== '') {
                    $srcHash = substr(sha1($srcBytes), 0, 10);
                    $srcName = 'source-' . $srcHash . '.' . $srcExt;
                    $srcAbs  = $absDir . '/' . $srcName;
                    if (!is_file($srcAbs)) {
                        rrbbMarketingWriteFileAtomic($srcAbs, $srcBytes);
                        $createdSourceAbs = $srcAbs;
                    }
                    $sourcePhotoRel = $relDir . '/' . $srcName;
                }
            }

            // Imagen exportada con nombre único
            $versionTag = date('Ymd-His') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
            $fmtSlug    = $formats[$formatId]['file'];
            $outName    = $fmtSlug . '-' . $versionTag . '.' . $outExt;
            $outAbs     = $absDir . '/' . $outName;
            rrbbMarketingWriteFileAtomic($outAbs, $outBytes);
            $createdTempArtifacts[] = $outAbs;
            $outRel                 = $relDir . '/' . $outName;

            // Validar y escribir JSON de metadatos
            $metaPayload = [
                'entry_key'         => $entryKey,
                'source_year'       => $sourceYear,
                'source_week_start' => $weekStart,
                'source_name'       => $sourceName,
                'template_id'       => $templateId,
                'format'            => $formatId,
                'source_photo_path' => $sourcePhotoRel,
                'output_path'       => $outRel,
                'output_mime'       => $outMime,
                'config'            => $configArr,
                'saved_at'          => date('c'),
            ];
            $metaJson = json_encode($metaPayload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
            if (!is_string($metaJson) || $metaJson === '' || !is_array(json_decode($metaJson, true))) {
                throw new RuntimeException('El JSON de metadatos generado no es válido.');
            }
            if (is_array($hooks) && isset($hooks['before_json_write']) && is_callable($hooks['before_json_write'])) {
                ($hooks['before_json_write'])($metaPayload);
            }
            $jsonName = 'creative-' . $versionTag . '.json';
            $jsonAbs  = $absDir . '/' . $jsonName;
            rrbbMarketingWriteFileAtomic($jsonAbs, $metaJson);
            $createdTempArtifacts[] = $jsonAbs;

            $cleanCfgJson = json_encode($configArr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (strlen($cleanCfgJson) > 65536) {
                throw new InvalidArgumentException('Configuración de diseño excede el máximo permitido.');
            }

            if (is_array($hooks) && isset($hooks['before_db_write']) && is_callable($hooks['before_db_write'])) {
                ($hooks['before_db_write'])($outRel, $metaJson);
            }

            $now = date('Y-m-d H:i:s');
            if ($existingRow && $overwrite) {
                $upd = $pdo->prepare("
                    UPDATE weekly_pizza_creatives
                    SET template_id = ?, format = ?, config_json = ?, source_photo_path = ?,
                        output_path = ?, output_mime = ?, updated_at = ?
                    WHERE id = ? AND entry_key = ?
                ");
                $upd->execute([
                    $templateId, $formatId, $cleanCfgJson, $sourcePhotoRel,
                    $outRel, $outMime, $now, $creativeId, $entryKey,
                ]);
                $savedId = $creativeId;
            } else {
                $ins = $pdo->prepare("
                    INSERT INTO weekly_pizza_creatives
                        (entry_key, source_year, source_week_start, source_name,
                         template_id, format, config_json, source_photo_path,
                         output_path, output_mime, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $ins->execute([
                    $entryKey, $sourceYear, $weekStart, $sourceName,
                    $templateId, $formatId, $cleanCfgJson, $sourcePhotoRel,
                    $outRel, $outMime, $now, $now,
                ]);
                $savedId = (int)$pdo->lastInsertId();
            }

            $pdo->commit();

            // Solo después de confirmar el commit en BD, limpiar versión previa si se sobrescribió
            if ($existingRow && $overwrite) {
                if ($oldOutputRel !== '' && $oldOutputRel !== $outRel) {
                    rrbbMarketingSafeDeleteManagedFile($oldOutputRel);
                    $oldJsonRel = rrbbMarketingCreativeJsonFromOutput($oldOutputRel);
                    if ($oldJsonRel !== '') {
                        rrbbMarketingSafeDeleteManagedFile($oldJsonRel);
                    }
                }
                if ($oldSourcePhotoRel !== '' && $oldSourcePhotoRel !== $sourcePhotoRel) {
                    $chkOldSrc = $pdo->prepare("SELECT COUNT(*) FROM weekly_pizza_creatives WHERE source_photo_path = ?");
                    $chkOldSrc->execute([$oldSourcePhotoRel]);
                    if ((int)$chkOldSrc->fetchColumn() === 0) {
                        rrbbMarketingSafeDeleteManagedFile($oldSourcePhotoRel);
                    }
                }
            }

            return [
                'ok'     => true,
                'status' => 200,
                'item'   => [
                    'id'                => $savedId,
                    'entry_key'         => $entryKey,
                    'source_year'       => $sourceYear,
                    'source_week_start' => $weekStart,
                    'source_name'       => $sourceName,
                    'template_id'       => $templateId,
                    'format'            => $formatId,
                    'config'            => $configArr,
                    'source_photo_path' => $sourcePhotoRel,
                    'output_path'       => $outRel,
                    'output_mime'       => $outMime,
                    'created_at'        => $existingRow ? (string)$existingRow['created_at'] : $now,
                    'updated_at'        => $now,
                ],
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach ($createdTempArtifacts as $fp) {
                if (is_file($fp)) {
                    @unlink($fp);
                }
            }
            if ($createdSourceAbs !== null && is_file($createdSourceAbs)) {
                $createdSourceRel = $relDir . '/' . basename($createdSourceAbs);
                try {
                    $chkSrc = $pdo->prepare("SELECT COUNT(*) FROM weekly_pizza_creatives WHERE source_photo_path = ?");
                    $chkSrc->execute([$createdSourceRel]);
                    if ((int)$chkSrc->fetchColumn() === 0) {
                        @unlink($createdSourceAbs);
                    }
                } catch (Throwable $ignore) {
                    @unlink($createdSourceAbs);
                }
            }
            throw $e;
        } finally {
            rrbbMarketingReleaseLock($lockHandle);
        }
    }
}

if (!function_exists('rrbbMarketingDeleteCreative')) {
    /**
     * Elimina transaccionalmente una versión guardada asegurando consistencia SQL/archivos
     * y preservando la fotografía fuente compartida mientras otra versión la utilice.
     */
    function rrbbMarketingDeleteCreative(PDO $pdo, int $id, string $entryKey): array {
        $entryKey = rrbbMarketingValidateEntryKey($entryKey);
        if ($id <= 0 || $entryKey === '') {
            throw new InvalidArgumentException('Identificador o clave de edición inválidos.');
        }

        $sourceYear = rrbbMarketingExtractYearFromKey($entryKey);
        $stYear     = $pdo->prepare("SELECT source_year FROM weekly_pizza_creatives WHERE id = ? AND entry_key = ? LIMIT 1");
        $stYear->execute([$id, $entryKey]);
        $dbSourceYear = (int)($stYear->fetchColumn() ?: 0);
        if ($dbSourceYear >= 2022 && $dbSourceYear <= 2100) {
            $sourceYear = $dbSourceYear;
        }
        $dirInfo    = rrbbMarketingEnsureEntryDir($sourceYear, $entryKey);
        $lockHandle = rrbbMarketingAcquireEntryLock($dirInfo['abs']);
        $forUpdate  = rrbbMarketingSelectForUpdateClause($pdo);

        try {
            $pdo->beginTransaction();

            $st = $pdo->prepare("SELECT * FROM weekly_pizza_creatives WHERE id = ? AND entry_key = ? LIMIT 1{$forUpdate}");
            $st->execute([$id, $entryKey]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 404, 'error' => 'Publicación no encontrada.'];
            }

            $outputPath = (string)($row['output_path'] ?? '');
            $sourcePath = (string)($row['source_photo_path'] ?? '');

            $del = $pdo->prepare("DELETE FROM weekly_pizza_creatives WHERE id = ? AND entry_key = ?");
            $del->execute([$id, $entryKey]);
            if ($del->rowCount() < 1) {
                $pdo->rollBack();
                return ['ok' => false, 'status' => 404, 'error' => 'Publicación no encontrada.'];
            }

            $remainingSourceRefs = 0;
            if ($sourcePath !== '') {
                $chk = $pdo->prepare("SELECT COUNT(*) FROM weekly_pizza_creatives WHERE source_photo_path = ?");
                $chk->execute([$sourcePath]);
                $remainingSourceRefs = (int)$chk->fetchColumn();
            }

            $pdo->commit();

            if ($outputPath !== '') {
                rrbbMarketingSafeDeleteManagedFile($outputPath);
                $jsonPath = rrbbMarketingCreativeJsonFromOutput($outputPath);
                if ($jsonPath !== '') {
                    rrbbMarketingSafeDeleteManagedFile($jsonPath);
                }
            }
            if ($sourcePath !== '' && $remainingSourceRefs === 0) {
                rrbbMarketingSafeDeleteManagedFile($sourcePath);
            }

            return ['ok' => true, 'status' => 200, 'deleted_id' => $id];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        } finally {
            rrbbMarketingReleaseLock($lockHandle);
        }
    }
}
