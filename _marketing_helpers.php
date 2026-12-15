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

if (!function_exists('rrbbMarketingIsSafePublicIp')) {
    function rrbbMarketingIsSafePublicIp(string $ip): bool {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }
}

if (!function_exists('rrbbMarketingFetchRemoteImage')) {
    /**
     * Descarga segura de imagen remota con protección SSRF, límite de tamaño y validación MIME real.
     * Devuelve ['bytes' => string, 'mime' => string, 'ext' => string].
     */
    function rrbbMarketingFetchRemoteImage(string $url, int $maxBytes = 8388608): array {
        $url = trim($url);
        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new InvalidArgumentException('URL de imagen inválida.');
        }
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host   = strtolower((string)($parts['host'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new InvalidArgumentException('Protocolo o dominio de imagen no permitido.');
        }
        if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            throw new InvalidArgumentException('Host local no permitido.');
        }

        $ips = @gethostbynamel($host);
        if (!$ips || empty($ips)) {
            throw new RuntimeException('No se pudo resolver el dominio de la imagen.');
        }
        foreach ($ips as $ip) {
            if (!rrbbMarketingIsSafePublicIp($ip)) {
                throw new InvalidArgumentException('Dirección IP no permitida para imagen remota.');
            }
        }

        $bytes = '';
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_TIMEOUT        => 12,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERAGENT      => 'ArrabbiataMarketingGenerator/1.0',
                CURLOPT_NOPROGRESS     => false,
                CURLOPT_PROGRESSFUNCTION => static function ($res, $dlTotal, $dlNow) use ($maxBytes): int {
                    return ($dlNow > $maxBytes || $dlTotal > $maxBytes) ? 1 : 0;
                },
            ]);
            $res  = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err  = curl_error($ch);
            curl_close($ch);
            if ($res === false || $code < 200 || $code >= 300) {
                throw new RuntimeException('No se pudo obtener la imagen remota' . ($err ? ': ' . $err : ' (HTTP ' . $code . ').'));
            }
            $bytes = (string)$res;
        } else {
            $ctx = stream_context_create([
                'http' => [
                    'method'          => 'GET',
                    'timeout'         => 12,
                    'follow_location' => 1,
                    'max_redirects'   => 3,
                    'header'          => "User-Agent: ArrabbiataMarketingGenerator/1.0\r\n",
                ],
                'ssl' => [
                    'verify_peer'      => true,
                    'verify_peer_name' => true,
                ],
            ]);
            $res = @file_get_contents($url, false, $ctx, 0, $maxBytes + 1);
            if ($res === false) {
                throw new RuntimeException('No se pudo descargar la imagen remota.');
            }
            $bytes = $res;
        }

        if (strlen($bytes) > $maxBytes) {
            throw new RuntimeException('La imagen remota excede el límite máximo permitido (8 MB).');
        }

        $mime = rrbbMarketingDetectMimeFromBytes($bytes);
        $ext  = rrbbMarketingMimeToExt($mime);
        if ($ext === '') {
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
