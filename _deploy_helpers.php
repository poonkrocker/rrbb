<?php
/**
 * _deploy_helpers.php — Motor seguro de publicación desde /github hacia producción,
 * con autorización DB, lista blanca estricta, snapshot previo, rollback automático/manual y auditoría.
 */

if (!defined('RRBB_DEPLOY_MAX_BACKUPS')) {
    define('RRBB_DEPLOY_MAX_BACKUPS', 10);
}
if (!defined('RRBB_DEPLOY_MAX_LOG_ENTRIES')) {
    define('RRBB_DEPLOY_MAX_LOG_ENTRIES', 30);
}

/**
 * Resuelve rutas origen/destino de publicación permitiendo override de raíz y origen para tests.
 */
function rrbbResolveDeployPaths(?string $baseDir = null, ?string $sourcePreference = null): array {
    $here = $baseDir !== null
        ? rtrim(str_replace('\\', '/', $baseDir), '/')
        : rtrim(str_replace('\\', '/', __DIR__), '/');

    $pref = ($sourcePreference !== null) ? strtolower(trim($sourcePreference)) : null;
    if ($pref === '') {
        $pref = null;
    }

    $baseLower    = strtolower(basename($here));
    $parentDir    = dirname($here);
    $parentIsProd = ($parentDir !== $here) && is_file($parentDir . '/index.php') && !is_link($parentDir);
    $hereIsRepoSubdir = in_array($baseLower, ['github', 'rdi'], true)
        || ($parentIsProd && is_dir($here . '/.git') && !is_link($here . '/.git') && is_file($here . '/index.php'));

    $availableSources = [];
    if ($hereIsRepoSubdir) {
        $dst = $parentDir;
        foreach (['rdi', 'github'] as $candKey) {
            $candDir = $dst . '/' . $candKey;
            if (is_dir($candDir) && !is_link($candDir) && is_file($candDir . '/index.php')) {
                $availableSources[$candKey] = $candDir;
            }
        }
        if (!in_array($baseLower, ['rdi', 'github'], true) && is_file($here . '/index.php') && !is_link($here)) {
            $availableSources[$baseLower] = $here;
        }

        if ($pref !== null && isset($availableSources[$pref])) {
            $sourceKey = $pref;
        } elseif (isset($availableSources[$baseLower])) {
            $sourceKey = $baseLower;
        } elseif (!empty($availableSources)) {
            $keys      = array_keys($availableSources);
            $sourceKey = (string)$keys[0];
        } else {
            $sourceKey = $baseLower;
        }
        $src = $availableSources[$sourceKey] ?? $here;
    } else {
        $dst = $here;
        foreach (['github', 'rdi'] as $candKey) {
            $candDir = $dst . '/' . $candKey;
            if (is_dir($candDir) && !is_link($candDir) && is_file($candDir . '/index.php')) {
                $availableSources[$candKey] = $candDir;
            }
        }

        if ($pref !== null && isset($availableSources[$pref])) {
            $sourceKey = $pref;
        } elseif (isset($availableSources['github'])) {
            $sourceKey = 'github';
        } elseif (isset($availableSources['rdi'])) {
            $sourceKey = 'rdi';
        } else {
            $sourceKey = 'github';
        }
        $src = $availableSources[$sourceKey] ?? ($here . '/github');
    }

    return [
        'is_running_in_github' => ($baseLower === 'github'),
        'is_running_in_rdi'    => ($baseLower === 'rdi'),
        'source_key'           => $sourceKey,
        'source_label'         => '/' . $sourceKey,
        'available_sources'    => $availableSources,
        'src'                  => $src,
        'dst'                  => $dst,
    ];
}

/**
 * Verifica que el usuario en sesión exista en la tabla admins y esté autorizado para publicar.
 */
function rrbbAuthorizeDeployAdmin(PDO $pdo, array $session, ?array $config = null): array {
    if (is_array($config) && isset($config['deploy']['enabled']) && $config['deploy']['enabled'] === false) {
        throw new RuntimeException('La publicación desde el panel está deshabilitada por configuración.');
    }

    $adminId = (int)($session['admin_id'] ?? 0);
    if ($adminId <= 0) {
        throw new RuntimeException('Sesión de administrador requerida para publicar.');
    }

    $st = $pdo->prepare("SELECT id, username FROM admins WHERE id = ? LIMIT 1");
    $st->execute([$adminId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new RuntimeException('Administrador no encontrado o sin autorización.');
    }

    $username = (string)$row['username'];
    if (is_array($config) && !empty($config['deploy']['allowed_usernames']) && is_array($config['deploy']['allowed_usernames'])) {
        if (!in_array($username, $config['deploy']['allowed_usernames'], true)) {
            throw new RuntimeException('Tu usuario no tiene permisos para ejecutar publicaciones a producción.');
        }
    }

    return [
        'admin_id'       => (int)$row['id'],
        'admin_username' => $username,
    ];
}

/**
 * Lee metadata básica de .git en origen (rama, commit hash, fecha, mensaje).
 */
function rrbbGetGitRepoMeta(string $srcDir): ?array {
    $gitDir = $srcDir . '/.git';
    if (!is_dir($gitDir) || is_link($gitDir)) {
        return null;
    }

    $hash   = '';
    $msg    = '';
    $date   = '';
    $branch = '';

    $headFile = $gitDir . '/HEAD';
    if (is_readable($headFile) && !is_link($headFile)) {
        $headRaw = trim((string)@file_get_contents($headFile));
        if (strpos($headRaw, 'ref: refs/heads/') === 0) {
            $branch = trim(substr($headRaw, strlen('ref: refs/heads/')));
        }
    }

    $logFile = $gitDir . '/logs/HEAD';
    if (is_readable($logFile) && !is_link($logFile)) {
        $lines = @file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!empty($lines)) {
            $last = end($lines);
            if (preg_match('/^[0-9a-f]{40}\s+([0-9a-f]{40})\s+.*?\s+(\d{9,12})\s+[+\-]\d{4}\t(.*)$/i', (string)$last, $m)) {
                $hash = substr($m[1], 0, 7);
                $ts   = (int)$m[2];
                $dt   = (new DateTime('@' . $ts))->setTimezone(new DateTimeZone('America/Argentina/Cordoba'));
                $date = $dt->format('d/m/Y H:i');
                $msg  = trim($m[3]);
            }
        }
    }

    if ($hash === '' && is_readable($headFile) && !is_link($headFile)) {
        $head = trim((string)@file_get_contents($headFile));
        if (strpos($head, 'ref: ') === 0) {
            $refName = trim(substr($head, 5));
            if (strpos($refName, '..') === false && preg_match('#^refs/[a-zA-Z0-9/_.-]+$#', $refName)) {
                $refPath = $gitDir . '/' . $refName;
                if (is_readable($refPath) && !is_link($refPath)) {
                    $hash = substr(trim((string)@file_get_contents($refPath)), 0, 7);
                }
            }
        } else {
            $hash = substr($head, 0, 7);
        }
    }

    return [
        'branch' => $branch,
        'hash'   => $hash ?: 'sin-hash',
        'date'   => $date,
        'msg'    => $msg,
    ];
}

/**
 * Directorios desplegables permitidos por lista blanca.
 */
function rrbbDeployAllowedSubdirs(): array {
    return [
        '',
        'carta',
        'tienda',
        'api/marketing',
        'assets/marketing/css',
        'assets/marketing/js',
        'migrations',
    ];
}

/**
 * Valida si una ruta relativa dentro del origen pertenece a la lista blanca segura.
 */
function rrbbDeployValidateRelativePath(string $relPath): ?string {
    $relPath = str_replace('\\', '/', trim($relPath));
    if ($relPath === '' || strpos($relPath, "\0") !== false) {
        return null;
    }
    if ($relPath[0] === '/' || strpos($relPath, '..') !== false || strpos($relPath, '//') !== false) {
        return null;
    }

    $dir  = dirname($relPath);
    $dir  = ($dir === '.' ? '' : $dir);
    $base = basename($relPath);

    if (!in_array($dir, rrbbDeployAllowedSubdirs(), true)) {
        return null;
    }
    if ($base === '' || $base === '.' || $base === '..') {
        return null;
    }
    if (!preg_match('/^[a-zA-Z0-9._-]+$/', $base)) {
        return null;
    }

    // Permitir .htaccess solo en raíz, carta/ y tienda/
    if ($base === '.htaccess') {
        return in_array($dir, ['', 'carta', 'tienda'], true) ? $relPath : null;
    }
    if ($base[0] === '.') {
        return null;
    }

    $lower = strtolower($base);
    if ($lower === 'robots.txt') {
        return ($dir === '') ? $relPath : null;
    }

    $never = [
        'readme.md',
        'config.php',
        'error_log',
        'error_log.txt',
        'bib.html',
        'csv.html',
        'dni.html',
        'rena.html',
        'tools.html',
    ];
    if ($dir !== 'migrations' && in_array($lower, $never, true)) {
        return null;
    }
    if (preg_match('/(\.tmp_deploy|\-old\.|\.(log|bak|env|zip|tar|gz|bkp|lk|phar|phtml|cgi|pl|py|sh|exe|svg))$/i', $base)) {
        return null;
    }

    $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
    if ($dir === 'migrations') {
        return in_array($ext, ['php', 'sql', 'md'], true) ? $relPath : null;
    }
    if ($dir === 'assets/marketing/css') {
        return ($ext === 'css') ? $relPath : null;
    }
    if ($dir === 'assets/marketing/js') {
        return ($ext === 'js') ? $relPath : null;
    }

    $allowedExts = ['php', 'css', 'js', 'html', 'woff', 'woff2', 'png', 'webp', 'gif', 'ico', 'json'];
    return in_array($ext, $allowedExts, true) ? $relPath : null;
}

/**
 * Mantiene compatibilidad de nombre heredado para validar archivos individuales.
 */
function rrbbIsDeployableRepoFile(string $filename): bool {
    return rrbbDeployValidateRelativePath($filename) !== null;
}

/**
 * Valida que ningún componente de una ruta real bajo $rootDir sea un symlink ni escape de $rootDir.
 */
function rrbbDeployVerifyNoSymlinkEscape(string $rootReal, string $relPath, bool $mustExist): bool {
    $segments = explode('/', $relPath);
    $cur      = $rootReal;
    $lastIdx  = count($segments) - 1;

    foreach ($segments as $i => $seg) {
        if ($seg === '' || $seg === '.' || $seg === '..') {
            return false;
        }
        $cur .= '/' . $seg;
        if (is_link($cur)) {
            return false;
        }
        if ($i === $lastIdx && $mustExist && !is_file($cur)) {
            return false;
        }
    }

    if ($mustExist) {
        $realFile = realpath($cur);
        if ($realFile === false || strpos($realFile, $rootReal . '/') !== 0) {
            return false;
        }
    }
    return true;
}

/**
 * Inspecciona contenido de archivo antes de desplegarlo (incluye sintaxis PHP sin subprocesos).
 */
function rrbbDeployValidateSourceFile(string $srcReal, string $relPath): void {
    if (!rrbbDeployVerifyNoSymlinkEscape($srcReal, $relPath, true)) {
        throw new RuntimeException("Ruta de origen inválida o symlink no permitido: {$relPath}");
    }
    $abs = $srcReal . '/' . $relPath;
    if (!is_readable($abs)) {
        throw new RuntimeException("No se puede leer el archivo de origen: {$relPath}");
    }

    $ext = strtolower(pathinfo($relPath, PATHINFO_EXTENSION));
    if ($ext === 'php') {
        $code = (string)@file_get_contents($abs);
        if ($code === '') {
            throw new RuntimeException("Archivo PHP vacío rechazado: {$relPath}");
        }
        if (defined('TOKEN_PARSE')) {
            try {
                token_get_all($code, TOKEN_PARSE);
            } catch (ParseError $pe) {
                throw new RuntimeException("Error de sintaxis PHP en {$relPath}: " . $pe->getMessage());
            }
        }
    }
}

/**
 * Compara archivos desplegables entre /github y destino sin modificar nada.
 */
function rrbbInspectDeployStatus(?string $baseDir = null, ?string $sourcePreference = null): array {
    $paths  = rrbbResolveDeployPaths($baseDir, $sourcePreference);
    $srcDir = $paths['src'];
    $dstDir = $paths['dst'];

    if (!is_dir($srcDir) || is_link($srcDir) || !is_file($srcDir . '/index.php')) {
        return [
            'available'         => false,
            'in_github'         => $paths['is_running_in_github'],
            'in_rdi'            => $paths['is_running_in_rdi'],
            'source_key'        => $paths['source_key'],
            'source_label'      => $paths['source_label'],
            'available_sources' => $paths['available_sources'],
            'src'               => $srcDir,
            'dst'               => $dstDir,
            'git'               => null,
            'candidates'        => [],
            'pending'           => [],
            'obsolete'          => [],
            'rejected'          => [],
            'total_files'       => 0,
        ];
    }

    $srcReal    = realpath($srcDir) ?: $srcDir;
    $candidates = [];
    $rejected   = [];

    foreach (rrbbDeployAllowedSubdirs() as $subDir) {
        $scanPath = ($subDir === '') ? $srcDir : ($srcDir . '/' . $subDir);
        if (!is_dir($scanPath) || is_link($scanPath)) {
            continue;
        }
        foreach (@scandir($scanPath) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $rel = ($subDir === '') ? $entry : ($subDir . '/' . $entry);
            $full = $srcDir . '/' . $rel;
            if (is_link($full)) {
                $rejected[] = $rel . ' (symlink)';
                continue;
            }
            if (!is_file($full)) {
                continue;
            }
            if (rrbbDeployValidateRelativePath($rel) === null) {
                continue;
            }
            // No pisar caché viva de reseñas en producción si ya existe
            if ($rel === 'cache_google_reviews.json' && is_file($dstDir . '/' . $rel)) {
                continue;
            }
            if (!rrbbDeployVerifyNoSymlinkEscape($srcReal, $rel, true)) {
                $rejected[] = $rel . ' (fuera de raíz)';
                continue;
            }
            $candidates[] = $rel;
        }
    }
    sort($candidates);

    $pending = [];
    foreach ($candidates as $rel) {
        $sFile = $srcDir . '/' . $rel;
        $dFile = $dstDir . '/' . $rel;
        if (!is_file($dFile)) {
            $pending[] = ['file' => $rel, 'status' => 'nuevo'];
        } elseif (@hash_file('sha256', $sFile) !== @hash_file('sha256', $dFile)) {
            $pending[] = ['file' => $rel, 'status' => 'modificado'];
        }
    }

    // Detectar archivos obsoletos / inseguros solo en raíz, /carta y /tienda
    $obsolete = [];
    foreach (@scandir($dstDir) ?: [] as $df) {
        $full = $dstDir . '/' . $df;
        if (is_link($full) || !is_file($full)) continue;
        if (in_array($df, ['carta.php', 'info.php', 'genhash.php', 'error_log.txt'], true)
            || preg_match('/^(diag.*|.*\-old)\.(php|css|html)$/i', $df)
            || preg_match('/\.(zip|tar\.gz|BKP)$/i', $df)
        ) {
            $obsolete[] = $df;
        }
    }
    foreach (['carta', 'tienda'] as $subDir) {
        $subPath = $dstDir . '/' . $subDir;
        if (is_dir($subPath) && !is_link($subPath)) {
            foreach (@scandir($subPath) ?: [] as $cdf) {
                $full = $subPath . '/' . $cdf;
                if (is_link($full) || !is_file($full)) continue;
                if (in_array($cdf, ['index_old.php', 'test.php'], true)
                    || preg_match('/^(diag.*|.*\-old)\.(php|css|html)$/i', $cdf)
                    || preg_match('/\.zip$/i', $cdf)
                ) {
                    $obsolete[] = $subDir . '/' . $cdf;
                }
            }
        }
    }
    sort($obsolete);

    return [
        'available'         => true,
        'in_github'         => $paths['is_running_in_github'],
        'in_rdi'            => $paths['is_running_in_rdi'],
        'source_key'        => $paths['source_key'],
        'source_label'      => $paths['source_label'],
        'available_sources' => $paths['available_sources'],
        'src'               => $srcDir,
        'dst'               => $dstDir,
        'git'               => rrbbGetGitRepoMeta($srcDir),
        'candidates'        => $candidates,
        'pending'           => $pending,
        'obsolete'          => $obsolete,
        'rejected'          => $rejected,
        'total_files'       => count($candidates),
    ];
}

/**
 * Asegura la carpeta protegida .deploy_backups/.
 */
function rrbbDeployEnsureBackupRoot(string $dstReal): string {
    $backupRoot = $dstReal . '/.deploy_backups';
    if (is_link($backupRoot)) {
        throw new RuntimeException('El directorio .deploy_backups no puede ser un symlink.');
    }
    if (!is_dir($backupRoot) && !@mkdir($backupRoot, 0750, true)) {
        throw new RuntimeException('No se pudo crear el directorio de respaldos .deploy_backups.');
    }
    $htaccess = $backupRoot . '/.htaccess';
    if (!is_file($htaccess)) {
        $rules = "Options -Indexes\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n";
        @file_put_contents($htaccess, $rules);
    }
    return $backupRoot;
}

/**
 * Adquiere bloqueo exclusivo para serializar publicaciones y rollbacks.
 */
function rrbbDeployAcquireLock(string $backupRoot) {
    $lockPath = $backupRoot . '/.deploy.lock';
    $fh       = @fopen($lockPath, 'c+');
    if ($fh === false) {
        throw new RuntimeException('No se pudo abrir el lock de publicación.');
    }
    if (!@flock($fh, LOCK_EX | LOCK_NB)) {
        @fclose($fh);
        throw new RuntimeException('Ya hay una publicación o rollback en curso. Esperá unos segundos y reintentá.');
    }
    return $fh;
}

function rrbbDeployReleaseLock($fh): void {
    if (is_resource($fh)) {
        @flock($fh, LOCK_UN);
        @fclose($fh);
    }
}

/**
 * Copia atómicamente verificando integridad SHA-256 sin dejar archivos parciales.
 */
function rrbbDeployAtomicCopyVerified(string $srcAbs, string $dstAbs, ?string $expectedSha256 = null): void {
    $dstDir = dirname($dstAbs);
    if (!is_dir($dstDir) && !@mkdir($dstDir, 0755, true)) {
        throw new RuntimeException("No se pudo crear directorio destino: {$dstDir}");
    }
    $expected = $expectedSha256 ?? @hash_file('sha256', $srcAbs);
    if (!is_string($expected) || $expected === '') {
        throw new RuntimeException("No se pudo calcular hash de origen: {$srcAbs}");
    }

    $tmpAbs = $dstAbs . '.tmp_deploy.' . bin2hex(random_bytes(4));
    if (!@copy($srcAbs, $tmpAbs)) {
        @unlink($tmpAbs);
        throw new RuntimeException("Error al escribir archivo temporal para " . basename($dstAbs));
    }
    $actual = @hash_file('sha256', $tmpAbs);
    if ($actual !== $expected) {
        @unlink($tmpAbs);
        throw new RuntimeException("Verificación de integridad fallida al copiar " . basename($dstAbs));
    }
    if (!@rename($tmpAbs, $dstAbs)) {
        @unlink($tmpAbs);
        throw new RuntimeException("No se pudo reemplazar atómicamente " . basename($dstAbs));
    }
    @chmod($dstAbs, 0644);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($dstAbs, true);
    }
}

/**
 * Lee el registro histórico de publicaciones y rollbacks desde site_settings.
 */
function rrbbGetDeployAuditLog(PDO $pdo): array {
    try {
        $st = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'deploy_audit_log' LIMIT 1");
        $st->execute();
        $raw = $st->fetchColumn();
        if ($raw === false || trim((string)$raw) === '') {
            return [];
        }
        $arr = json_decode((string)$raw, true);
        return is_array($arr) ? $arr : [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Persiste una entrada en el log de auditoría de deploy en site_settings.
 */
function rrbbAppendDeployAuditLog(PDO $pdo, array $entry): void {
    $history = rrbbGetDeployAuditLog($pdo);
    array_unshift($history, $entry);
    $history = array_slice($history, 0, RRBB_DEPLOY_MAX_LOG_ENTRIES);

    $json = json_encode($history, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) {
        return;
    }

    $st = $pdo->prepare("
        INSERT INTO site_settings (setting_key, setting_value)
        VALUES ('deploy_audit_log', ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = CURRENT_TIMESTAMP
    ");
    $st->execute([$json]);
}

/**
 * Lista los snapshots disponibles en .deploy_backups/.
 */
function rrbbListDeployBackups(?string $baseDir = null): array {
    $paths  = rrbbResolveDeployPaths($baseDir);
    $dstDir = $paths['dst'];
    $root   = realpath($dstDir);
    if ($root === false) {
        return [];
    }
    $backupRoot = $root . '/.deploy_backups';
    if (!is_dir($backupRoot) || is_link($backupRoot)) {
        return [];
    }

    $items = [];
    foreach (@scandir($backupRoot, SCANDIR_SORT_DESCENDING) ?: [] as $dirName) {
        if (!preg_match('/^deploy-\d{8}-\d{6}-[0-9a-f]{6}$/', $dirName)) {
            continue;
        }
        $manifestPath = $backupRoot . '/' . $dirName . '/manifest.json';
        if (!is_file($manifestPath) || is_link($manifestPath)) {
            continue;
        }
        $manifest = json_decode((string)@file_get_contents($manifestPath), true);
        if (!is_array($manifest)) {
            continue;
        }
        $items[] = [
            'backup_id'      => $dirName,
            'timestamp'      => (string)($manifest['timestamp'] ?? ''),
            'admin_username' => (string)($manifest['admin_username'] ?? '?'),
            'git_hash'       => (string)($manifest['git_hash'] ?? ''),
            'overwritten'    => count($manifest['overwritten'] ?? []),
            'created_new'    => count($manifest['created_new'] ?? []),
            'deleted_obs'    => count($manifest['deleted_obsolete'] ?? []),
            'status'         => (string)($manifest['status'] ?? 'unknown'),
        ];
    }
    return $items;
}

/**
 * Poda snapshots antiguos conservando los últimos RRBB_DEPLOY_MAX_BACKUPS.
 */
function rrbbPruneDeployBackups(string $backupRoot): void {
    $dirs = [];
    foreach (@scandir($backupRoot, SCANDIR_SORT_DESCENDING) ?: [] as $d) {
        if (preg_match('/^deploy-\d{8}-\d{6}-[0-9a-f]{6}$/', $d) && is_dir($backupRoot . '/' . $d)) {
            $dirs[] = $d;
        }
    }
    if (count($dirs) <= RRBB_DEPLOY_MAX_BACKUPS) {
        return;
    }
    foreach (array_slice($dirs, RRBB_DEPLOY_MAX_BACKUPS) as $oldDir) {
        $abs = $backupRoot . '/' . $oldDir;
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($abs, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            if ($f->isLink() || $f->isFile()) {
                @unlink($f->getPathname());
            } elseif ($f->isDir()) {
                @rmdir($f->getPathname());
            }
        }
        @rmdir($abs);
    }
}

/**
 * Restaura un snapshot creado por executeDeploy (tanto automático como manual).
 */
function rrbbRestoreBackupFromManifest(string $dstReal, string $snapDir, array $manifest): array {
    $restored = 0;
    $removed  = 0;

    foreach ($manifest['created_new'] ?? [] as $rel) {
        if (rrbbDeployValidateRelativePath((string)$rel) === null) {
            continue;
        }
        $dstFile = $dstReal . '/' . $rel;
        if (is_file($dstFile) && !is_link($dstFile)) {
            if (@unlink($dstFile)) {
                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate($dstFile, true);
                }
                $removed++;
            }
        }
    }

    foreach ($manifest['overwritten'] ?? [] as $item) {
        $rel = (string)($item['file'] ?? '');
        $sha = (string)($item['sha256'] ?? '');
        if (rrbbDeployValidateRelativePath($rel) === null) {
            continue;
        }
        $bakFile = $snapDir . '/files/' . $rel;
        if (is_file($bakFile) && !is_link($bakFile)) {
            rrbbDeployAtomicCopyVerified($bakFile, $dstReal . '/' . $rel, $sha !== '' ? $sha : null);
            $restored++;
        }
    }

    foreach ($manifest['deleted_obsolete'] ?? [] as $item) {
        $rel = (string)($item['file'] ?? '');
        $sha = (string)($item['sha256'] ?? '');
        if (strpos($rel, '..') !== false || !preg_match('#^(?:(?:carta|tienda)/)?[a-zA-Z0-9._-]+$#', $rel)) {
            continue;
        }
        $bakFile = $snapDir . '/obsolete/' . $rel;
        if (is_file($bakFile) && !is_link($bakFile)) {
            rrbbDeployAtomicCopyVerified($bakFile, $dstReal . '/' . $rel, $sha !== '' ? $sha : null);
            $restored++;
        }
    }

    return ['restored' => $restored, 'removed' => $removed];
}

/**
 * Ejecuta una publicación controlada con preflight completo, snapshot, atomicidad y rollback en error.
 */
function rrbbExecuteDeploy(
    PDO $pdo,
    array $adminInfo,
    bool $cleanObsolete,
    bool $forceAll = false,
    ?string $baseDir = null,
    ?array $hooks = null,
    ?string $sourcePreference = null
): array {
    $plan = rrbbInspectDeployStatus($baseDir, $sourcePreference);
    if (!$plan['available']) {
        throw new RuntimeException("No se encontró el directorio del repositorio en {$plan['src']}. Verificá que el clon de Ferozo esté en /public_html/github o /public_html/rdi.");
    }

    $srcReal = realpath($plan['src']);
    $dstReal = realpath($plan['dst']);
    if ($srcReal === false || $dstReal === false || is_link($plan['src']) || is_link($plan['dst'])) {
        throw new RuntimeException('Directorios de origen o destino inválidos.');
    }
    if (!is_writable($dstReal)) {
        throw new RuntimeException("El directorio de destino ({$dstReal}) no tiene permisos de escritura.");
    }

    $filesToCopy = $forceAll
        ? $plan['candidates']
        : array_column($plan['pending'], 'file');

    $validatedFiles = [];
    foreach ($filesToCopy as $rel) {
        if (rrbbDeployValidateRelativePath((string)$rel) === null) {
            throw new RuntimeException("Archivo fuera de lista blanca rechazado: {$rel}");
        }
        rrbbDeployValidateSourceFile($srcReal, (string)$rel);
        if (!rrbbDeployVerifyNoSymlinkEscape($dstReal, (string)$rel, false)) {
            throw new RuntimeException("Ruta de destino inválida o symlink detectado: {$rel}");
        }
        $validatedFiles[] = (string)$rel;
    }

    $obsoleteToClean = [];
    if ($cleanObsolete && !empty($plan['obsolete'])) {
        foreach ($plan['obsolete'] as $obsRel) {
            if (strpos($obsRel, '..') !== false || strpos($obsRel, '\\') !== false) {
                throw new RuntimeException("Ruta obsoleta inválida: {$obsRel}");
            }
            if (!preg_match('#^(?:(?:carta|tienda)/)?[a-zA-Z0-9._-]+$#', $obsRel)) {
                throw new RuntimeException("Ruta obsoleta fuera de alcance permitido: {$obsRel}");
            }
            if (rrbbDeployVerifyNoSymlinkEscape($dstReal, $obsRel, true)) {
                $obsoleteToClean[] = $obsRel;
            }
        }
    }

    $backupRoot = rrbbDeployEnsureBackupRoot($dstReal);
    $lockHandle = rrbbDeployAcquireLock($backupRoot);
    $tz         = new DateTimeZone('America/Argentina/Cordoba');
    $now        = new DateTimeImmutable('now', $tz);
    $backupId   = 'deploy-' . $now->format('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $snapDir    = $backupRoot . '/' . $backupId;

    $manifest = [
        'backup_id'        => $backupId,
        'timestamp'        => $now->format('Y-m-d H:i:s'),
        'admin_id'         => (int)($adminInfo['admin_id'] ?? 0),
        'admin_username'   => (string)($adminInfo['admin_username'] ?? 'admin'),
        'git_hash'         => (string)($plan['git']['hash'] ?? ''),
        'git_msg'          => (string)($plan['git']['msg'] ?? ''),
        'status'           => 'in_progress',
        'overwritten'      => [],
        'created_new'      => [],
        'deleted_obsolete' => [],
    ];

    try {
        if (!@mkdir($snapDir . '/files', 0750, true) || !@mkdir($snapDir . '/obsolete', 0750, true)) {
            throw new RuntimeException('No se pudo inicializar el directorio de snapshot previo.');
        }

        // Fase 1: Respaldar estado previo antes de modificar producción
        foreach ($validatedFiles as $rel) {
            $dAbs = $dstReal . '/' . $rel;
            if (is_file($dAbs)) {
                $sha = @hash_file('sha256', $dAbs) ?: '';
                rrbbDeployAtomicCopyVerified($dAbs, $snapDir . '/files/' . $rel, $sha);
                $manifest['overwritten'][] = ['file' => $rel, 'sha256' => $sha];
            } else {
                $manifest['created_new'][] = $rel;
            }
        }
        foreach ($obsoleteToClean as $obsRel) {
            $dAbs = $dstReal . '/' . $obsRel;
            if (is_file($dAbs)) {
                $sha = @hash_file('sha256', $dAbs) ?: '';
                rrbbDeployAtomicCopyVerified($dAbs, $snapDir . '/obsolete/' . $obsRel, $sha);
                $manifest['deleted_obsolete'][] = ['file' => $obsRel, 'sha256' => $sha];
            }
        }
        @file_put_contents($snapDir . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        // Fase 2: Copiar archivos nuevos/actualizados de manera atómica
        $copied  = 0;
        $deleted = 0;

        foreach ($validatedFiles as $rel) {
            if (is_array($hooks) && isset($hooks['before_copy']) && is_callable($hooks['before_copy'])) {
                ($hooks['before_copy'])($rel, $copied);
            }
            $sAbs = $srcReal . '/' . $rel;
            $dAbs = $dstReal . '/' . $rel;
            rrbbDeployAtomicCopyVerified($sAbs, $dAbs);
            $copied++;
        }

        foreach ($obsoleteToClean as $obsRel) {
            $obsAbs = $dstReal . '/' . $obsRel;
            if (is_file($obsAbs) && !is_link($obsAbs) && @unlink($obsAbs)) {
                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate($obsAbs, true);
                }
                $deleted++;
            }
        }

        $manifest['status'] = 'completed';
        @file_put_contents($snapDir . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $auditEntry = [
            'action'         => 'deploy',
            'timestamp'      => $now->format('Y-m-d H:i:s'),
            'admin_id'       => $manifest['admin_id'],
            'admin_username' => $manifest['admin_username'],
            'git_hash'       => $manifest['git_hash'],
            'git_msg'        => $manifest['git_msg'],
            'copied_count'   => $copied,
            'deleted_count'  => $deleted,
            'backup_id'      => $backupId,
            'status'         => 'ok',
        ];
        rrbbAppendDeployAuditLog($pdo, $auditEntry);
        rrbbPruneDeployBackups($backupRoot);

        return [
            'copied'    => $copied,
            'deleted'   => $deleted,
            'backup_id' => $backupId,
            'audit'     => $auditEntry,
        ];
    } catch (Throwable $e) {
        // Reversión automática ante fallo parcial
        try {
            if (is_dir($snapDir)) {
                rrbbRestoreBackupFromManifest($dstReal, $snapDir, $manifest);
                $manifest['status'] = 'rolled_back';
                $manifest['error']  = $e->getMessage();
                @file_put_contents($snapDir . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
            rrbbAppendDeployAuditLog($pdo, [
                'action'         => 'deploy_failed_rolled_back',
                'timestamp'      => $now->format('Y-m-d H:i:s'),
                'admin_id'       => $manifest['admin_id'],
                'admin_username' => $manifest['admin_username'],
                'git_hash'       => $manifest['git_hash'],
                'git_msg'        => $manifest['git_msg'],
                'copied_count'   => 0,
                'deleted_count'  => 0,
                'backup_id'      => $backupId,
                'status'         => 'rolled_back',
                'error'          => $e->getMessage(),
            ]);
        } catch (Throwable $rollbackErr) {
            error_log('deploy rollback error: ' . $rollbackErr->getMessage());
        }
        throw $e;
    } finally {
        rrbbDeployReleaseLock($lockHandle);
    }
}

/**
 * Ejecuta un rollback manual hacia un snapshot validado en .deploy_backups/.
 */
function rrbbExecuteDeployRollback(PDO $pdo, array $adminInfo, string $backupId, ?string $baseDir = null): array {
    if (!preg_match('/^deploy-\d{8}-\d{6}-[0-9a-f]{6}$/', $backupId)) {
        throw new InvalidArgumentException('Identificador de snapshot inválido.');
    }

    $paths   = rrbbResolveDeployPaths($baseDir);
    $dstReal = realpath($paths['dst']);
    if ($dstReal === false || is_link($paths['dst'])) {
        throw new RuntimeException('Directorio de destino inválido.');
    }

    $backupRoot = rrbbDeployEnsureBackupRoot($dstReal);
    $lockHandle = rrbbDeployAcquireLock($backupRoot);
    $tz         = new DateTimeZone('America/Argentina/Cordoba');
    $now        = new DateTimeImmutable('now', $tz);

    try {
        $snapDir = $backupRoot . '/' . $backupId;
        if (!is_dir($snapDir) || is_link($snapDir)) {
            throw new RuntimeException('Snapshot de respaldo no encontrado.');
        }
        $manifestPath = $snapDir . '/manifest.json';
        $manifest     = json_decode((string)@file_get_contents($manifestPath), true);
        if (!is_array($manifest)) {
            throw new RuntimeException('Manifiesto del respaldo corrupto o ilegible.');
        }

        $res = rrbbRestoreBackupFromManifest($dstReal, $snapDir, $manifest);
        $auditEntry = [
            'action'         => 'rollback',
            'timestamp'      => $now->format('Y-m-d H:i:s'),
            'admin_id'       => (int)($adminInfo['admin_id'] ?? 0),
            'admin_username' => (string)($adminInfo['admin_username'] ?? 'admin'),
            'git_hash'       => (string)($manifest['git_hash'] ?? ''),
            'git_msg'        => 'Rollback hacia snapshot ' . $backupId,
            'copied_count'   => $res['restored'],
            'deleted_count'  => $res['removed'],
            'backup_id'      => $backupId,
            'status'         => 'restored',
        ];
        rrbbAppendDeployAuditLog($pdo, $auditEntry);

        return $res + ['backup_id' => $backupId, 'audit' => $auditEntry];
    } finally {
        rrbbDeployReleaseLock($lockHandle);
    }
}
