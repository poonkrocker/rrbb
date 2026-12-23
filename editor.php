<?php
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/_mp_store_helpers.php';
require_once __DIR__ . '/_shipping_helpers.php';
require_once __DIR__ . '/_seo_helpers.php';
require_once __DIR__ . '/_home_config.php';
require_once __DIR__ . '/_pizzalog_sync.php';
require_once __DIR__ . '/_weekly_pizza_helpers.php';
require_once __DIR__ . '/_archivo_data.php';
require_once __DIR__ . '/_editor_maintenance.php';
require_once __DIR__ . '/_deploy_helpers.php';
require_once __DIR__ . '/_combos_helpers.php';
require_once __DIR__ . '/_visibility.php';
require_once __DIR__ . '/_pricing_helpers.php';

define('UPLOAD_DIR', $_SERVER['DOCUMENT_ROOT'] . '/Uploads/');
define('UPLOAD_URL', '/Uploads/');

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$errors  = [];
$success = [];

// ── Token CSRF (definido ANTES de cualquier acción POST) ────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
function verifyCsrf(): void {
    $token = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(403);
        die('Petición no válida (CSRF).');
    }
}

// ── Ajustes del sitio (site_settings): lectura pasiva (esquema gestionado por migrations/) ───────
function rrbbCheckSiteSettingsTable(PDO $pdo): bool {
    try {
        $pdo->query("SELECT 1 FROM site_settings LIMIT 1");
        return true;
    } catch (Throwable $e) {
        error_log('site_settings check: ' . $e->getMessage());
        return false;
    }
}
function rrbbTouchSectionLastmod(PDO $pdo, string $section): void {
    $allowed = ['home', 'carta', 'tienda', 'archivo'];
    if (!in_array($section, $allowed, true)) return;
    try {
        $today = date('Y-m-d');
        $key   = $section . '_last_modified';
        $st = $pdo->prepare("
            INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = CURRENT_TIMESTAMP
        ");
        $st->execute([$key, $today]);
    } catch (Throwable $e) {}
}
function rrbbCategorySection(PDO $pdo, int $categoryId): string {
    if ($categoryId <= 0) return 'carta';
    try {
        $st = $pdo->prepare("SELECT name FROM categories WHERE id = ? LIMIT 1");
        $st->execute([$categoryId]);
        $name = (string)($st->fetchColumn() ?: '');
        return (stripos($name, 'tienda') !== false) ? 'tienda' : 'carta';
    } catch (Throwable $e) {
        return 'carta';
    }
}
function rrbbItemSection(PDO $pdo, int $itemId): string {
    if ($itemId <= 0) return 'carta';
    try {
        $st = $pdo->prepare("
            SELECT c.name
            FROM menu_items mi
            JOIN categories c ON mi.category_id = c.id
            WHERE mi.id = ?
            LIMIT 1
        ");
        $st->execute([$itemId]);
        $name = (string)($st->fetchColumn() ?: '');
        return (stripos($name, 'tienda') !== false) ? 'tienda' : 'carta';
    } catch (Throwable $e) {
        return 'carta';
    }
}
function touchSeoLastmod(PDO $pdo, ?string $section = null): void {
    try {
        $today = date('Y-m-d');
        $st = $pdo->prepare("
            INSERT INTO site_settings (setting_key, setting_value) VALUES ('seo_last_modified', ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = CURRENT_TIMESTAMP
        ");
        $st->execute([$today]);
    } catch (Throwable $e) {}
    if ($section !== null) {
        rrbbTouchSectionLastmod($pdo, $section);
    }
}
function rrbbHasMenuImageAltColumn(PDO $pdo): bool {
    try {
        $col = $pdo->query("SHOW COLUMNS FROM menu_items LIKE 'image_alt'")->fetch(PDO::FETCH_ASSOC);
        return (bool)$col;
    } catch (Throwable $e) {
        error_log('menu_items.image_alt check: ' . $e->getMessage());
        return false;
    }
}
function getSetting(PDO $pdo, string $key, string $default = ''): string {
    try {
        $st = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ?");
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return ($v === false) ? $default : (string)$v;
    } catch (Throwable $e) {
        return $default;
    }
}
function getArchivedItemIds(PDO $pdo): array {
    $raw = getSetting($pdo, 'archived_item_ids', '[]');
    $arr = json_decode($raw, true);
    if (!is_array($arr)) return [];
    $map = [];
    foreach ($arr as $v) {
        $id = (int)$v;
        if ($id > 0) $map[$id] = true;
    }
    return $map;
}
function saveArchivedItemIds(PDO $pdo, array $idMap): void {
    $ids = array_values(array_unique(array_filter(array_map('intval', array_keys($idMap)), static fn($x) => $x > 0)));
    sort($ids);
    $st = $pdo->prepare("
        INSERT INTO site_settings (setting_key, setting_value)
        VALUES ('archived_item_ids', ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ");
    $st->execute([json_encode($ids)]);
}
function getItemExcludedExtrasMap(PDO $pdo): array {
    $raw = getSetting($pdo, 'item_excluded_extras', '{}');
    $arr = json_decode($raw, true);
    if (!is_array($arr)) return [];
    $clean = [];
    foreach ($arr as $k => $vals) {
        $iid = (int)$k;
        if ($iid <= 0 || !is_array($vals) || empty($vals)) continue;
        if (in_array('*', $vals, true) || in_array('all', $vals, true)) {
            $clean[(string)$iid] = ['*'];
            continue;
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $vals), static fn($x) => $x > 0)));
        if (!empty($ids)) {
            sort($ids);
            $clean[(string)$iid] = $ids;
        }
    }
    return $clean;
}
function saveItemExcludedExtrasMap(PDO $pdo, array $map): void {
    $st = $pdo->prepare("
        INSERT INTO site_settings (setting_key, setting_value)
        VALUES ('item_excluded_extras', ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ");
    $st->execute([json_encode($map, JSON_UNESCAPED_UNICODE)]);
}
function getAvailableExtrasForEditor(PDO $pdo): array {
    try {
        $st = $pdo->query("
            SELECT mi.id, mi.name, mi.price
            FROM menu_items mi
            JOIN categories c ON mi.category_id = c.id
            WHERE LOWER(TRIM(c.name)) = 'extras'
              AND mi.is_visible = 1
            ORDER BY mi.display_order ASC, mi.price ASC
        ");
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}
function applyItemExcludedExtrasFromPost(PDO $pdo, int $itemId): void {
    if ($itemId <= 0 || empty($_POST['extras_config_present'])) return;
    $allExtras = getAvailableExtrasForEditor($pdo);
    $allIds    = array_values(array_filter(array_map(static fn($e) => (int)$e['id'], $allExtras), static fn($x) => $x > 0));
    $map       = getItemExcludedExtrasMap($pdo);
    $key       = (string)$itemId;

    if (!empty($_POST['disable_all_extras'])) {
        $map[$key] = ['*'];
        saveItemExcludedExtrasMap($pdo, $map);
        return;
    }

    $allowedRaw = isset($_POST['allowed_extra_ids']) && is_array($_POST['allowed_extra_ids'])
        ? $_POST['allowed_extra_ids']
        : [];
    $allowedIds = array_values(array_unique(array_filter(array_map('intval', $allowedRaw), static fn($x) => $x > 0)));
    $excluded   = array_values(array_diff($allIds, $allowedIds));
    sort($excluded);

    if (empty($excluded)) {
        if (isset($map[$key])) {
            unset($map[$key]);
            saveItemExcludedExtrasMap($pdo, $map);
        }
    } else {
        $map[$key] = $excluded;
        saveItemExcludedExtrasMap($pdo, $map);
    }
}
function cleanupItemExcludedExtras(PDO $pdo, array $deletedIds): void {
    if (empty($deletedIds)) return;
    $map     = getItemExcludedExtrasMap($pdo);
    $changed = false;
    foreach ($deletedIds as $did) {
        $k = (string)(int)$did;
        if (isset($map[$k])) {
            unset($map[$k]);
            $changed = true;
        }
    }
    if ($changed) {
        saveItemExcludedExtrasMap($pdo, $map);
    }
}
rrbbCheckSiteSettingsTable($pdo);
$has_image_alt_col      = rrbbHasMenuImageAltColumn($pdo);
$has_no_delivery_col    = rrbbHasMenuNoDeliveryColumn($pdo);
$has_visible_dates_cols = rrbbEnsureMenuVisibleDatesColumns($pdo);
$has_compare_price_cols = rrbbEnsureCompareAtPriceColumns($pdo);
$editor_today_ymd       = rrbbCurrentDateYmdCordoba();

// Nota: la detección y limpieza de registros huérfanos en menu_item_variants y
// menu_item_subproducts se gestiona de forma explícita y confirmada desde Ajustes.

// ── Motor de Publicación 1-Click desde /github hacia public_html (implementado en _deploy_helpers.php) ───
function resolveDeployPaths(?string $baseDir = null): array {
    return rrbbResolveDeployPaths($baseDir);
}

function getGitRepoMeta(string $srcDir): ?array {
    return rrbbGetGitRepoMeta($srcDir);
}

function isDeployableRepoFile(string $filename): bool {
    return rrbbIsDeployableRepoFile($filename);
}

function inspectDeployStatus(?string $baseDir = null): array {
    return rrbbInspectDeployStatus($baseDir);
}

function executeDeployFromGithub(bool $cleanObsolete, bool $forceAll = false, ?PDO $db = null, ?array $cfg = null, ?string $baseDir = null): array {
    $db  = $db  ?? ($GLOBALS['pdo'] ?? null);
    $cfg = $cfg ?? (isset($GLOBALS['config']) && is_array($GLOBALS['config']) ? $GLOBALS['config'] : null);
    if (!$db instanceof PDO) {
        throw new RuntimeException('Conexión a base de datos requerida para publicar.');
    }
    $adminInfo = rrbbAuthorizeDeployAdmin($db, $_SESSION ?? [], $cfg);
    return rrbbExecuteDeploy($db, $adminInfo, $cleanObsolete, $forceAll, $baseDir);
}

// ── Horarios de Atención (unificados en una sola fila aunque crucen medianoche) ──
function normTime(?string $t): string {
    $t = trim((string)$t);
    if ($t === '') return '';
    $parts = explode(':', $t);
    $h = max(0, min(23, (int)($parts[0] ?? 0)));
    $m = max(0, min(59, (int)($parts[1] ?? 0)));
    return str_pad((string)$h, 2, '0', STR_PAD_LEFT) . ':' . str_pad((string)$m, 2, '0', STR_PAD_LEFT) . ':00';
}

function nextDayOfWeek(string $day): string {
    $days = ['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'];
    $i = array_search($day, $days, true);
    if ($i === false) throw new Exception("Día inválido: $day");
    return $days[($i + 1) % 7];
}

function hhmmToMinutes(string $hms): int {
    $parts = explode(':', $hms);
    return ((int)($parts[0] ?? 0)) * 60 + ((int)($parts[1] ?? 0));
}

/**
 * Convierte un turno (día + inicio + fin) en 1 o 2 intervalos [startMin, endMin)
 * sobre el círculo semanal de 0..10080 minutos, soportando cruces de medianoche
 * (ej. Viernes 20:30 a 00:30, o Domingo 20:30 a Lunes 00:30).
 */
function shiftToWeekIntervals(string $day, string $startHms, string $endHms): array {
    $days = ['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'];
    $dayIdx = array_search($day, $days, true);
    if ($dayIdx === false) throw new Exception("Día inválido: $day");

    $sMin = hhmmToMinutes($startHms);
    $eMin = hhmmToMinutes($endHms);
    if ($sMin === $eMin) {
        throw new Exception("La hora de inicio y la de fin no pueden ser iguales.");
    }

    // Si end_time era legado 23:59:59, equivale al cierre 00:00 (24:00 del mismo día)
    if (preg_match('/^23:59(?::\d{2})?$/', $endHms)) {
        $absStart = $dayIdx * 1440 + $sMin;
        $absEnd   = ($dayIdx + 1) * 1440;
    } elseif ($eMin > $sMin) {
        $absStart = $dayIdx * 1440 + $sMin;
        $absEnd   = $dayIdx * 1440 + $eMin;
    } else {
        // Cruza medianoche hacia la madrugada del día siguiente (ej. 20:30 -> 00:30 o 20:00 -> 00:00)
        $absStart = $dayIdx * 1440 + $sMin;
        $absEnd   = ($dayIdx + 1) * 1440 + $eMin;
    }

    $weekTotal = 7 * 1440; // 10080
    if ($absEnd <= $weekTotal) {
        return [[$absStart, $absEnd]];
    }
    return [
        [$absStart, $weekTotal],
        [0, $absEnd - $weekTotal],
    ];
}

function hasShiftOverlapWeek(PDO $pdo, string $day, string $startHms, string $endHms, ?int $excludeId = null): ?string {
    $candidateSegs = shiftToWeekIntervals($day, $startHms, $endHms);
    $rows = $pdo->query("SELECT id, day_of_week, start_time, end_time FROM business_hours")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $r) {
        if ($excludeId !== null && (int)$r['id'] === $excludeId) continue;
        try {
            $existingSegs = shiftToWeekIntervals((string)$r['day_of_week'], (string)$r['start_time'], (string)$r['end_time']);
        } catch (Throwable $e) {
            continue;
        }
        foreach ($candidateSegs as [$a1, $b1]) {
            foreach ($existingSegs as [$a2, $b2]) {
                if (max($a1, $a2) < min($b1, $b2)) {
                    return "{$r['day_of_week']} (" . substr((string)$r['start_time'], 0, 5) . " a " . substr((string)$r['end_time'], 0, 5) . ")";
                }
            }
        }
    }
    return null;
}

/**
 * Fusiona automáticamente cualquier par legado partido en dos filas
 * (ej. Viernes 20:30 - 23:59:59 + Sábado 00:00:00 - 00:30:00) en una única fila
 * limpia: Viernes 20:30:00 - 00:30:00.
 */
function consolidateLegacyMidnightHours(PDO $pdo): void {
    $days = ['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'];
    $rows = $pdo->query("
        SELECT id, day_of_week, start_time, end_time
        FROM business_hours
        ORDER BY FIELD(day_of_week,'Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'), start_time
    ")->fetchAll(PDO::FETCH_ASSOC);

    $byDay = [];
    foreach ($days as $d) $byDay[$d] = [];
    foreach ($rows as $r) {
        if (isset($byDay[$r['day_of_week']])) {
            $byDay[$r['day_of_week']][] = $r;
        }
    }

    $consumedIds = [];
    for ($i = 0; $i < 7; $i++) {
        $d     = $days[$i];
        $nextD = $days[($i + 1) % 7];
        foreach ($byDay[$d] as $row) {
            $rid = (int)$row['id'];
            if (isset($consumedIds[$rid])) continue;
            $e = trim((string)$row['end_time']);
            if (!preg_match('/^23:59(?::\d{2})?$/', $e)) continue;

            $merged = false;
            foreach ($byDay[$nextD] as $nextRow) {
                $nid = (int)$nextRow['id'];
                if (isset($consumedIds[$nid])) continue;
                $ns = trim((string)$nextRow['start_time']);
                $ne = trim((string)$nextRow['end_time']);
                if (preg_match('/^00:00(?::\d{2})?$/', $ns) && $ne <= '06:00:00') {
                    $pdo->beginTransaction();
                    try {
                        $pdo->prepare("UPDATE business_hours SET end_time = ? WHERE id = ?")->execute([$ne, $rid]);
                        $pdo->prepare("DELETE FROM business_hours WHERE id = ?")->execute([$nid]);
                        $pdo->commit();
                        $consumedIds[$nid] = true;
                        $merged = true;
                    } catch (Throwable $ex) {
                        $pdo->rollBack();
                    }
                    break;
                }
            }
            if (!$merged && $e === '23:59:59') {
                $pdo->prepare("UPDATE business_hours SET end_time = '00:00:00' WHERE id = ?")->execute([$rid]);
            }
        }
    }
}

// ── Upload seguro de imágenes con nombre SEO en WebP (800×800 + miniatura móvil 400×400) ──
function rrbbEnsureUploadsHtaccess(string $saveDir): void {
    $saveDir = rtrim($saveDir, '/\\') . '/';
    if (!is_dir($saveDir)) {
        @mkdir($saveDir, 0755, true);
    }
    $htPath = $saveDir . '.htaccess';
    if (!is_file($htPath)) {
        $rules = "Options -Indexes\n"
            . "<FilesMatch \"\\.(php\\d?|phtml|phar|shtml|cgi|pl|py|sh|svg|html?|xhtml)$\">\n"
            . "  <IfModule mod_authz_core.c>\n"
            . "    Require all denied\n"
            . "  </IfModule>\n"
            . "  <IfModule !mod_authz_core.c>\n"
            . "    Order allow,deny\n"
            . "    Deny from all\n"
            . "  </IfModule>\n"
            . "</FilesMatch>\n";
        @file_put_contents($htPath, $rules);
    }
}

function uploadImageSecure(array $file, string $target_dir, string $product_name = '', bool $requireUploadedFile = true): string {
    $allowed_mime = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new Exception("Error al recibir el archivo (código " . (int)($file['error'] ?? -1) . ").");
    }
    $tmpPath = (string)($file['tmp_name'] ?? '');
    if ($tmpPath === '' || ($requireUploadedFile ? !is_uploaded_file($tmpPath) : !is_file($tmpPath))) {
        throw new Exception("Archivo temporal de subida inválido.");
    }
    $sizeBytes = (int)(@filesize($tmpPath) ?: ($file['size'] ?? 0));
    if ($sizeBytes <= 0 || $sizeBytes > 10 * 1024 * 1024) {
        throw new Exception("El archivo está vacío o supera el máximo permitido (10 MB).");
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = $finfo ? (string)finfo_file($finfo, $tmpPath) : '';
    if ($finfo) finfo_close($finfo);
    if (!in_array($mime, $allowed_mime, true)) {
        throw new Exception("Tipo de archivo no permitido. Solo se aceptan imágenes (JPG, PNG, WEBP, GIF).");
    }

    $imgInfo = @getimagesize($tmpPath);
    if (!is_array($imgInfo) || empty($imgInfo[0]) || empty($imgInfo[1]) || $imgInfo[0] > 8000 || $imgInfo[1] > 8000) {
        throw new Exception("Dimensiones o estructura de imagen inválidas (máx. 8000×8000 px).");
    }
    if (!in_array((string)($imgInfo['mime'] ?? ''), $allowed_mime, true)) {
        throw new Exception("El contenido real no coincide con un formato de imagen permitido.");
    }

    $save_dir  = rtrim(defined('UPLOAD_DIR') ? UPLOAD_DIR : $target_dir, '/\\') . '/';
    $pub_dir   = rtrim(defined('UPLOAD_URL') ? UPLOAD_URL : $target_dir, '/') . '/';
    rrbbEnsureUploadsHtaccess($save_dir);
    $realSave  = realpath($save_dir);
    if ($realSave === false || is_link(rtrim($save_dir, '/'))) {
        throw new Exception("Directorio de subidas inválido.");
    }

    $slug      = substr(rrbbSlugify($product_name, 'producto'), 0, 52);
    $shortHash = substr(bin2hex(random_bytes(3)), 0, 6);
    $base_name = preg_replace('/[^a-z0-9_-]/', '', $slug . '-arrabbiata-' . $shortHash);
    $image_name = $base_name . '.webp';
    $thumb_name = $base_name . '-400.webp';

    switch ($mime) {
        case 'image/jpeg': $src = @imagecreatefromjpeg($tmpPath); break;
        case 'image/png':  $src = @imagecreatefrompng($tmpPath);  break;
        case 'image/webp': $src = @imagecreatefromwebp($tmpPath); break;
        case 'image/gif':  $src = @imagecreatefromgif($tmpPath);  break;
        default: throw new Exception("No se pudo procesar la imagen.");
    }
    if (!$src) {
        throw new Exception("No se pudo leer la imagen subida.");
    }

    $orig_w   = imagesx($src);
    $orig_h   = imagesy($src);
    $out_size = 800;
    $dst      = imagecreatetruecolor($out_size, $out_size);

    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
    imagefill($dst, 0, 0, $transparent);

    $scale    = min($out_size / $orig_w, $out_size / $orig_h);
    $scaled_w = (int)round($orig_w * $scale);
    $scaled_h = (int)round($orig_h * $scale);
    $offset_x = (int)(($out_size - $scaled_w) / 2);
    $offset_y = (int)(($out_size - $scaled_h) / 2);

    imagecopyresampled($dst, $src, $offset_x, $offset_y, 0, 0, $scaled_w, $scaled_h, $orig_w, $orig_h);

    $dest = $realSave . '/' . $image_name;
    if (!imagewebp($dst, $dest, 82)) {
        imagedestroy($src);
        imagedestroy($dst);
        throw new Exception("Error al guardar la imagen procesada en el servidor.");
    }
    @chmod($dest, 0644);

    // Generar miniatura 400×400 para srcset móvil (ahorra ~65% de peso en celulares)
    $thumb_size = 400;
    $thumb_dst  = imagecreatetruecolor($thumb_size, $thumb_size);
    if ($thumb_dst) {
        imagealphablending($thumb_dst, false);
        imagesavealpha($thumb_dst, true);
        $thumb_tr = imagecolorallocatealpha($thumb_dst, 0, 0, 0, 127);
        imagefill($thumb_dst, 0, 0, $thumb_tr);
        imagecopyresampled($thumb_dst, $dst, 0, 0, 0, 0, $thumb_size, $thumb_size, $out_size, $out_size);
        @imagewebp($thumb_dst, $realSave . '/' . $thumb_name, 80);
        @chmod($realSave . '/' . $thumb_name, 0644);
        imagedestroy($thumb_dst);
    }

    imagedestroy($src);
    imagedestroy($dst);

    return $pub_dir . $image_name;
}

function uploadImageFromBase64(string $base64data, string $target_dir, string $product_name = ''): string {
    if (!preg_match('/^data:(image\/(?:jpeg|png|webp|gif));base64,(.+)$/s', $base64data, $m)) {
        throw new Exception("Formato de imagen recortada inválido.");
    }
    $mime = $m[1];
    $raw  = base64_decode($m[2], true);
    if ($raw === false || strlen($raw) < 32 || strlen($raw) > 10 * 1024 * 1024) {
        throw new Exception("Datos de imagen recortada corruptos o fuera de tamaño.");
    }

    $allowed_mime = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    if (!in_array($mime, $allowed_mime, true)) {
        throw new Exception("Tipo MIME de imagen recortada no permitido.");
    }

    $tmp = tempnam(sys_get_temp_dir(), 'crop_');
    file_put_contents($tmp, $raw);
    try {
        $fake_file = ['error' => UPLOAD_ERR_OK, 'tmp_name' => $tmp, 'size' => strlen($raw)];
        return uploadImageSecure($fake_file, $target_dir, $product_name, false);
    } finally {
        @unlink($tmp);
    }
}

// ── Respaldo previo de data/pizzas_semana_AAAA.json (tab Pizzas semana) ──
function rrbbWeeklyBackupFile(int $year): ?string {
    $f = __DIR__ . '/data/pizzas_semana_' . $year . '.json';
    if (!is_file($f)) return null;
    $bd = __DIR__ . '/data/backups';
    if (!is_dir($bd)) @mkdir($bd, 0755, true);
    @file_put_contents($bd . '/.htaccess', "Require all denied\n");
    $dest = $bd . '/pizzas_semana_' . $year . '_' . date('Ymd_His') . '.json';
    return @copy($f, $dest) ? basename($dest) : null;
}
// Respaldo de asignaciones de semana en BD (weekly_pizza_meta) antes de modificarlas masivamente
function rrbbWeeklyMetaSnapshot(PDO $pdo, string $why): void {
    $snap = json_encode(['ts' => date('Y-m-d H:i:s'), 'why' => $why, 'meta' => rrbbGetWeeklyPizzaMeta($pdo)], JSON_UNESCAPED_UNICODE);
    try {
        $pdo->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES ('weekly_pizza_meta_backup', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute([$snap]);
    } catch (Throwable $e) { error_log('weekly meta snapshot: ' . $e->getMessage()); }
}

// ── Copia una imagen remota (https) al hosting (Uploads/, WebP). Devuelve URL local, o '' si falla ──
function rrbbLocalizeImage(string $url, string $name, array &$fail, ?array $cfg = null): string {
    $url = trim($url);
    if ($url === '') return '';
    if ($url[0] === '/') return $url;
    require_once __DIR__ . '/_marketing_helpers.php';
    global $config;
    $effectiveCfg = $cfg ?? (isset($config) && is_array($config) ? $config : null);
    try {
        $fetched = rrbbMarketingFetchRemoteImage($url, 10 * 1024 * 1024, $effectiveCfg);
    } catch (Throwable $e) {
        error_log('rrbbLocalizeImage blocked/failed (' . $name . '): ' . $e->getMessage());
        $fail[] = $name;
        return '';
    }
    $tmp = tempnam(sys_get_temp_dir(), 'rimg_');
    if ($tmp === false) {
        $fail[] = $name;
        return '';
    }
    file_put_contents($tmp, $fetched['bytes']);
    try {
        return uploadImageSecure(['error' => UPLOAD_ERR_OK, 'tmp_name' => $tmp], 'Uploads/', $name);
    } catch (Throwable $e) {
        $fail[] = $name;
        return '';
    } finally {
        @unlink($tmp);
    }
}

// ── Upload de fotos del Home (conserva proporción horizontal, máx 1600px, WebP) ──
function uploadHomeImageSecure(array $file, string $label = 'home', bool $is_logo = false, bool $requireUploadedFile = true): array {
    $allowed_mime = ['image/jpeg', 'image/png', 'image/webp'];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new Exception("Error al recibir la imagen (código " . (int)($file['error'] ?? -1) . ").");
    }
    $tmpPath = (string)($file['tmp_name'] ?? '');
    if ($tmpPath === '' || ($requireUploadedFile ? !is_uploaded_file($tmpPath) : !is_file($tmpPath))) {
        throw new Exception("Archivo temporal de imagen inválido.");
    }
    $maxBytes  = 10 * 1024 * 1024;
    $sizeBytes = (int)(@filesize($tmpPath) ?: ($file['size'] ?? 0));
    if ($sizeBytes <= 0 || $sizeBytes > $maxBytes) {
        throw new Exception("La imagen está vacía o supera el máximo permitido (10 MB).");
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = $finfo ? (string)finfo_file($finfo, $tmpPath) : '';
    if ($finfo) finfo_close($finfo);
    if (!in_array($mime, $allowed_mime, true)) {
        throw new Exception("Formato no permitido. Subí JPG, PNG o WEBP.");
    }

    $imgInfo = @getimagesize($tmpPath);
    if (!is_array($imgInfo) || empty($imgInfo[0]) || empty($imgInfo[1]) || $imgInfo[0] > 8000 || $imgInfo[1] > 8000) {
        throw new Exception("Contenido o dimensiones de imagen inválidas (máx. 8000×8000 px).");
    }
    if (!in_array((string)($imgInfo['mime'] ?? ''), $allowed_mime, true)) {
        throw new Exception("El archivo no es una imagen JPG, PNG o WEBP auténtica.");
    }

    $save_dir = rtrim(defined('UPLOAD_DIR') ? UPLOAD_DIR : ($_SERVER['DOCUMENT_ROOT'] . '/Uploads/'), '/\\') . '/';
    $pub_dir  = rtrim(defined('UPLOAD_URL') ? UPLOAD_URL : '/Uploads/', '/') . '/';
    rrbbEnsureUploadsHtaccess($save_dir);
    $realSave = realpath($save_dir);
    if ($realSave === false || is_link(rtrim($save_dir, '/'))) {
        throw new Exception("Directorio /Uploads inválido.");
    }

    $slug = substr(rrbbSlugify($label, 'home'), 0, 36);
    $hash = substr(bin2hex(random_bytes(3)), 0, 6);

    switch ($mime) {
        case 'image/jpeg': $src = @imagecreatefromjpeg($tmpPath); break;
        case 'image/png':  $src = @imagecreatefrompng($tmpPath);  break;
        case 'image/webp': $src = @imagecreatefromwebp($tmpPath); break;
        default: $src = false;
    }
    if (!$src) {
        throw new Exception("No se pudo leer la imagen subida.");
    }

    $orig_w = imagesx($src);
    $orig_h = imagesy($src);
    $max_w  = $is_logo ? 800 : 1600;
    if ($orig_w > $max_w) {
        $dst_w = $max_w;
        $dst_h = max(1, (int)round($orig_h * ($max_w / $orig_w)));
    } else {
        $dst_w = $orig_w;
        $dst_h = $orig_h;
    }

    $dst = imagecreatetruecolor($dst_w, $dst_h);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $tr = imagecolorallocatealpha($dst, 0, 0, 0, 127);
    imagefill($dst, 0, 0, $tr);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $dst_w, $dst_h, $orig_w, $orig_h);

    $ext      = ($is_logo && $mime === 'image/png') ? 'png' : 'webp';
    $filename = preg_replace('/[^a-z0-9._-]/', '', 'home-' . $slug . '-' . $hash . '.' . $ext);
    $dest     = $realSave . '/' . $filename;
    $ok = ($ext === 'png') ? @imagepng($dst, $dest, 7) : @imagewebp($dst, $dest, 82);

    imagedestroy($src);
    imagedestroy($dst);

    if (!$ok) {
        throw new Exception("Error al guardar la imagen en /Uploads.");
    }
    @chmod($dest, 0644);
    $bytes = (int)(@filesize($dest) ?: 0);
    return [
        'url'        => $pub_dir . $filename,
        'filename'   => $filename,
        'bytes'      => $bytes,
        'size_label' => max(1, (int)round($bytes / 1024)) . ' KB',
        'warning'    => ($bytes > 500 * 1024) ? 'Imagen pesada para móvil (>500 KB).' : '',
    ];
}

// ── Upload de video de fondo del Home (.mp4 / .webm) ──
function uploadHomeVideoSecure(array $file, bool $requireUploadedFile = true): array {
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        throw new Exception("El video supera el límite de subida de PHP (" . ini_get('upload_max_filesize') . "). Comprimilo o subilo por FTP a /Uploads y elegilo desde la Biblioteca.");
    }
    if ($err !== UPLOAD_ERR_OK) {
        throw new Exception("Error al recibir el video (código {$err}).");
    }
    $tmpPath = (string)($file['tmp_name'] ?? '');
    if ($tmpPath === '' || ($requireUploadedFile ? !is_uploaded_file($tmpPath) : !is_file($tmpPath))) {
        throw new Exception("Archivo temporal de video inválido.");
    }
    $maxBytes  = 20 * 1024 * 1024;
    $sizeBytes = (int)(@filesize($tmpPath) ?: ($file['size'] ?? 0));
    if ($sizeBytes < 16 || $sizeBytes > $maxBytes) {
        throw new Exception("El video está vacío, dañado o supera los 20 MB máximos recomendados.");
    }

    $head = (string)@file_get_contents($tmpPath, false, null, 0, 512);
    if (stripos($head, '<?php') !== false || stripos($head, '<script') !== false || stripos($head, '<svg') !== false) {
        throw new Exception("Contenido sospechoso rechazado en archivo de video.");
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = $finfo ? (string)finfo_file($finfo, $tmpPath) : '';
    if ($finfo) finfo_close($finfo);
    $extMap = [
        'video/mp4'  => 'mp4',
        'video/webm' => 'webm',
    ];

    $isMp4Sig  = (strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp');
    $isWebmSig = (strlen($head) >= 4 && substr($head, 0, 4) === "\x1A\x45\xDF\xA3");

    if (!isset($extMap[$mime])) {
        throw new Exception("Formato de video no permitido ({$mime}). Solo se aceptan MP4 o WebM.");
    }
    if ($mime === 'video/mp4' && !$isMp4Sig) {
        throw new Exception("Cabecera MP4 inválida (se esperaba átomo ftyp).");
    }
    if ($mime === 'video/webm' && !$isWebmSig) {
        throw new Exception("Cabecera WebM inválida (se esperaba contenedor EBML).");
    }

    $save_dir = rtrim(defined('UPLOAD_DIR') ? UPLOAD_DIR : ($_SERVER['DOCUMENT_ROOT'] . '/Uploads/'), '/\\') . '/';
    $pub_dir  = rtrim(defined('UPLOAD_URL') ? UPLOAD_URL : '/Uploads/', '/') . '/';
    rrbbEnsureUploadsHtaccess($save_dir);
    $realSave = realpath($save_dir);
    if ($realSave === false || is_link(rtrim($save_dir, '/'))) {
        throw new Exception("Directorio /Uploads inválido.");
    }

    $hash     = substr(bin2hex(random_bytes(3)), 0, 6);
    $filename = 'home-video-arrabbiata-' . $hash . '.' . $extMap[$mime];
    $dest     = $realSave . '/' . $filename;
    $moved    = $requireUploadedFile ? @move_uploaded_file($tmpPath, $dest) : @copy($tmpPath, $dest);
    if (!$moved) {
        throw new Exception("No se pudo guardar el video en /Uploads.");
    }
    @chmod($dest, 0644);

    $bytes = (int)(@filesize($dest) ?: 0);
    $mb    = $bytes / 1048576;
    $label = $bytes >= 1048576 ? number_format($mb, 1, ',', '.') . ' MB' : max(1, (int)round($bytes / 1024)) . ' KB';
    return [
        'url'        => $pub_dir . $filename,
        'filename'   => $filename,
        'bytes'      => $bytes,
        'size_label' => $label,
        'warning'    => ($mb > 2.5) ? 'Pesa más de 2,5 MB: puede tardar en datos móviles.' : '',
    ];
}

// ── Procesamiento de TODAS las acciones POST (protegidas por CSRF) ──────────
// ── Exportar el JSON actual de un año (tab Pizzas semana) ──
if (isset($_GET['weekly_export'])) {
    $ey = (int)$_GET['weekly_export'];
    $ef = __DIR__ . '/data/pizzas_semana_' . $ey . '.json';
    if ($ey < 2022 || $ey > 2100 || !is_file($ef)) {
        http_response_code(404);
        echo 'No hay JSON para el año ' . $ey;
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="pizzas_semana_' . $ey . '_' . date('Ymd') . '.json"');
    header('Content-Length: ' . filesize($ef));
    readfile($ef);
    exit;
}

// ── Plantilla JSON descargable para un año (tab Pizzas semana) ──
if (isset($_GET['weekly_template'])) {
    $ty = max(2022, (int)$_GET['weekly_template']);
    $d = new DateTimeImmutable($ty . ($ty === 2022 ? '-09-01' : '-01-01'));
    while ((int)$d->format('N') !== 4) $d = $d->modify('+1 day');
    $rows = [];
    for ($n = 1; (int)$d->format('Y') === $ty; $n++, $d = $d->modify('+7 days')) {
        $rows[] = ['semana_inicio' => $d->format('Y-m-d'), 'semana_fin' => $d->modify('+3 days')->format('Y-m-d'), 'nombre' => '',
            'ingredientes' => [], 'ingredientes_filtro' => [], 'vegetariana' => null, 'descripcion' => '', 'precio' => null, 'image_url' => null, 'notas' => ''];
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="pizzas_semana_' . $ty . '_plantilla.json"');
    echo json_encode(['anio' => $ty, 'criterio_semana' => 'Jueves a Domingo', 'pizzas_de_la_semana' => $rows], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verifyCsrf();
    $action = (string)$_POST['action'];

    try {
        if ($action === 'add_business_hours') {
            $day        = trim((string)($_POST['day_of_week'] ?? ''));
            $start_time = normTime($_POST['start_time'] ?? '');
            $end_time   = normTime($_POST['end_time']   ?? '');
            if ($day === '' || $start_time === '' || $end_time === '') {
                throw new Exception("Día, hora de inicio y hora de fin son obligatorios.");
            }
            $conflict = hasShiftOverlapWeek($pdo, $day, $start_time, $end_time, null);
            if ($conflict !== null) {
                throw new Exception("El horario se superpone con otro turno existente: $conflict.");
            }
            $pdo->prepare("INSERT INTO business_hours (day_of_week, start_time, end_time) VALUES (?, ?, ?)")
                ->execute([$day, $start_time, $end_time]);
            $crosses = ($end_time <= $start_time);
            $success[] = $crosses
                ? "Horario agregado en un solo paso ({$day} de " . substr($start_time,0,5) . " a " . substr($end_time,0,5) . " del " . nextDayOfWeek($day) . ")."
                : "Horario agregado correctamente.";

        } elseif ($action === 'update_business_hours') {
            $id         = (int)($_POST['id'] ?? 0);
            $day        = trim((string)($_POST['day_of_week'] ?? ''));
            $start_time = normTime($_POST['start_time'] ?? '');
            $end_time   = normTime($_POST['end_time']   ?? '');
            if ($id <= 0) throw new Exception("ID de horario inválido.");
            if ($day === '' || $start_time === '' || $end_time === '') {
                throw new Exception("Día, hora de inicio y hora de fin son obligatorios.");
            }
            $conflict = hasShiftOverlapWeek($pdo, $day, $start_time, $end_time, $id);
            if ($conflict !== null) {
                throw new Exception("El horario se superpone con otro turno existente: $conflict.");
            }
            $pdo->prepare("UPDATE business_hours SET day_of_week = ?, start_time = ?, end_time = ? WHERE id = ?")
                ->execute([$day, $start_time, $end_time, $id]);
            $success[] = "Horario actualizado correctamente.";

        } elseif ($action === 'delete_business_hours') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) throw new Exception("ID de horario inválido.");
            $pdo->prepare("DELETE FROM business_hours WHERE id = ?")->execute([$id]);
            $success[] = "Horario eliminado correctamente.";

        } elseif ($action === 'add_item') {
            $name               = trim((string)($_POST['name'] ?? ''));
            $price              = (float)($_POST['price'] ?? 0);
            $category_id        = (int)($_POST['category_id'] ?? 0);
            $description        = trim((string)($_POST['description'] ?? ''));
            $image_alt_raw      = substr(trim((string)($_POST['image_alt'] ?? '')), 0, 220);
            $image_alt          = ($image_alt_raw !== '') ? $image_alt_raw : null;
            $is_visible         = isset($_POST['is_visible']) ? 1 : 0;
            $has_vegan_option   = isset($_POST['has_vegan_option']) ? 1 : 0;
            $is_weekly_special  = isset($_POST['is_weekly_special']) ? 1 : 0;
            $is_secret_menu     = isset($_POST['is_secret_menu']) ? 1 : 0;
            $no_delivery        = (!empty($_POST['no_delivery']) && rrbbCategorySection($pdo, $category_id) === 'tienda') ? 1 : 0;
            $weekly_special_text = trim((string)($_POST['weekly_special_text'] ?? ''));
            if ($weekly_special_text === '') {
                $weekly_special_text = $is_secret_menu && !$is_weekly_special ? '¡Carta Secreta!' : '¡Pizza de la semana!';
            }

            $visible_days = null;
            if (!empty($_POST['schedule_days']) && is_array($_POST['schedule_days'])) {
                $schedules = [];
                foreach ($_POST['schedule_days'] as $idx => $days) {
                    if (empty($days)) continue;
                    $start = trim((string)($_POST['schedule_start'][$idx] ?? ''));
                    $end   = trim((string)($_POST['schedule_end'][$idx]   ?? ''));
                    $schedules[] = [
                        'days'  => array_values(array_filter((array)$days)),
                        'start' => $start,
                        'end'   => $end,
                    ];
                }
                if (!empty($schedules)) {
                    $visible_days = json_encode($schedules, JSON_UNESCAPED_UNICODE);
                }
            }
            $raw_visible_from  = trim((string)($_POST['visible_from'] ?? ''));
            $raw_visible_until = trim((string)($_POST['visible_until'] ?? ''));
            $visible_from      = rrbbNormalizeVisibleDate($raw_visible_from);
            $visible_until     = rrbbNormalizeVisibleDate($raw_visible_until);
            if (($raw_visible_from !== '' && $visible_from === null) || ($raw_visible_until !== '' && $visible_until === null)) {
                throw new Exception("La fecha de visibilidad ingresada no es válida.");
            }
            if ($visible_from !== null && $visible_until !== null && $visible_from > $visible_until) {
                throw new Exception("La fecha 'Visible desde' no puede ser posterior a 'Visible hasta'.");
            }
            $display_order = (int)($_POST['display_order'] ?? 0);

            if ($name === '' || $price <= 0 || $category_id <= 0) {
                throw new Exception("Nombre, precio y categoría son obligatorios y deben ser válidos.");
            }

            $raw_compare_at     = $_POST['compare_at_price'] ?? '';
            $cmp_parsed         = rrbbParseOptionalComparePrice($raw_compare_at);
            if (!$cmp_parsed['valid']) {
                throw new Exception("El precio anterior (tachado) ingresado no es válido.");
            }
            $compare_at_price   = $cmp_parsed['value'];
            if ($compare_at_price !== null && $compare_at_price <= $price) {
                throw new Exception("El precio anterior (tachado) debe ser mayor al precio de venta.");
            }

            $image_url = '';
            if (!empty($_POST['cropped_image_data'])) {
                $image_url = uploadImageFromBase64((string)$_POST['cropped_image_data'], "Uploads/", $name);
            } elseif (!empty($_POST['image_url'])) {
                $candidate = filter_var((string)$_POST['image_url'], FILTER_SANITIZE_URL);
                if (!preg_match('/^https?:\/\//i', $candidate) || !filter_var($candidate, FILTER_VALIDATE_URL)) {
                    throw new Exception("La URL de la imagen no es válida.");
                }
                $image_url = $candidate;
            } elseif (!empty($_FILES['image']['name'])) {
                $image_url = uploadImageSecure($_FILES['image'], "Uploads/", $name);
            }

            $insCols         = ['name', 'price', 'secondary_price', 'category_id', 'image_url'];
            $insPlaceholders = ['?', '?', 'NULL', '?', '?'];
            $insVals         = [$name, $price, $category_id, $image_url];
            if ($has_compare_price_cols) {
                $insCols[]         = 'compare_at_price';
                $insPlaceholders[] = '?';
                $insVals[]         = $compare_at_price;
            }
            if ($has_image_alt_col) {
                $insCols[]         = 'image_alt';
                $insPlaceholders[] = '?';
                $insVals[]         = $image_alt;
            }
            array_push(
                $insCols,
                'description', 'is_visible', 'has_vegan_option', 'requires_pizza',
                'is_weekly_special', 'weekly_special_text',
                'visible_start_time', 'visible_end_time', 'visible_days',
                'display_order', 'required_selections', 'is_secret_menu'
            );
            array_push(
                $insPlaceholders,
                '?', '?', '?', '0',
                '?', '?',
                'NULL', 'NULL', '?',
                '?', 'NULL', '?'
            );
            array_push(
                $insVals,
                $description, $is_visible, $has_vegan_option,
                $is_weekly_special, $weekly_special_text,
                $visible_days,
                $display_order, $is_secret_menu
            );
            if ($has_visible_dates_cols) {
                array_push($insCols, 'visible_from', 'visible_until');
                array_push($insPlaceholders, '?', '?');
                array_push($insVals, $visible_from, $visible_until);
            }
            if ($has_no_delivery_col) {
                $insCols[]         = 'no_delivery';
                $insPlaceholders[] = '?';
                $insVals[]         = $no_delivery;
            }
            $stmt = $pdo->prepare(
                "INSERT INTO menu_items (" . implode(', ', $insCols) . ") VALUES (" . implode(', ', $insPlaceholders) . ")"
            );
            $stmt->execute($insVals);

            $item_id = (int)$pdo->lastInsertId();

            if (!empty($_POST['variant_names']) && is_array($_POST['variant_names'])) {
                $vSql = $has_compare_price_cols
                    ? "INSERT INTO menu_item_variants (item_id, name, description, price, compare_at_price, display_order) VALUES (?, ?, ?, ?, ?, ?)"
                    : "INSERT INTO menu_item_variants (item_id, name, description, price, display_order) VALUES (?, ?, ?, ?, ?)";
                $vstmt = $pdo->prepare($vSql);
                foreach ($_POST['variant_names'] as $vi => $vname) {
                    $vname  = trim((string)$vname);
                    $vprice = isset($_POST['variant_prices'][$vi]) ? (float)$_POST['variant_prices'][$vi] : 0;
                    $vdesc  = trim((string)($_POST['variant_descriptions'][$vi] ?? ''));
                    if ($vname === '' || $vprice <= 0) continue;
                    $vCmpParsed = rrbbParseOptionalComparePrice($_POST['variant_compare_prices'][$vi] ?? '');
                    if (!$vCmpParsed['valid']) {
                        throw new Exception("El precio tachado de la variante «{$vname}» no es válido.");
                    }
                    $vCmp = $vCmpParsed['value'];
                    if ($vCmp !== null && $vCmp <= $vprice) {
                        throw new Exception("El precio tachado de la variante «{$vname}» debe ser mayor al precio de venta.");
                    }
                    if ($has_compare_price_cols) {
                        $vstmt->execute([$item_id, $vname, ($vdesc !== '' ? $vdesc : null), $vprice, $vCmp, (int)$vi]);
                    } else {
                        $vstmt->execute([$item_id, $vname, ($vdesc !== '' ? $vdesc : null), $vprice, (int)$vi]);
                    }
                }
            }

            // Guardar exclusiones de extras para este producto (ej. sin anchoas o sin ningún extra)
            applyItemExcludedExtrasFromPost($pdo, $item_id);

            // Si es Pizza de la semana, registrar su ventana Jue-Dom automáticamente
            $isWeeklyPizzaItem = ($is_weekly_special && stripos(mb_strtolower($weekly_special_text, 'UTF-8'), 'semana') !== false);
            if ($isWeeklyPizzaItem) {
                if ($visible_from !== null) {
                    rrbbRecordWeeklyPizzaWeek($pdo, $item_id, $visible_from, true);
                } else {
                    rrbbRecordWeeklyPizzaWeek($pdo, $item_id, null, false);
                }
            }

            // Guardar ingredientes simplificados para filtros del Archivo público
            $rawArchivoFilt     = (string)($_POST['archivo_filter_ingredients'] ?? '');
            $touchedArchivoFilt = !empty($_POST['archivo_filter_ingredients_touched']);
            $parsedArchivoFilt  = array_values(array_filter(array_map('trim', preg_split('/[,;\r\n]+/', $rawArchivoFilt) ?: [])));
            if (!empty($parsedArchivoFilt)) {
                rrbbSaveWeeklyFilterIngredientsForItem($pdo, $item_id, $parsedArchivoFilt);
                touchSeoLastmod($pdo, 'archivo');
            } elseif (!$touchedArchivoFilt && $isWeeklyPizzaItem && $description !== '') {
                $aiFiltRes = rrbbExtractFilterIngredientsWithDeepSeek($pdo, $config ?? null, $name, $description);
                if (!empty($aiFiltRes['ingredients'])) {
                    rrbbSaveWeeklyFilterIngredientsForItem($pdo, $item_id, $aiFiltRes['ingredients']);
                    touchSeoLastmod($pdo, 'archivo');
                }
            }

            // Sincronización automática con Pizzalog (crea el producto si aún no existe)
            $plNote = '';
            try {
                $catNameStmt = $pdo->prepare("SELECT name FROM categories WHERE id = ? LIMIT 1");
                $catNameStmt->execute([$category_id]);
                $catName = (string)($catNameStmt->fetchColumn() ?: '');
                $ingCache = rrbbLoadIngredientCache($pdo);
                $ingList  = ($description !== '') ? rrbbExtractIngredientsWithDeepSeek($pdo, $config ?? null, $name, $description, $ingCache) : [];
                if (!empty($ingList)) rrbbSaveIngredientCache($pdo, $ingCache);
                $plSync = rrbbSyncItemToPizzalog($pdo, $config ?? null, [
                    'id'                  => $item_id,
                    'name'                => $name,
                    'price'               => $price,
                    'description'         => $description,
                    'image_url'           => $image_url,
                    'is_visible'          => $is_visible,
                    'has_vegan_option'    => $has_vegan_option,
                    'is_weekly_special'   => $is_weekly_special,
                    'weekly_special_text' => $weekly_special_text,
                    'is_secret_menu'      => $is_secret_menu,
                ], $catName, $ingList, false);
                if (!empty($plSync['ok']) && empty($plSync['skipped'])) {
                    $plNote = ($plSync['action'] === 'created')
                        ? ' ✓ Creado automáticamente en Pizzalog.'
                        : ' ✓ Sincronizado con Pizzalog.';
                } elseif (empty($plSync['skipped']) && !empty($plSync['error'])) {
                    $plNote = ' (Aviso Pizzalog: ' . $plSync['error'] . ')';
                }
            } catch (Throwable $plErr) {
                error_log('editor add_item pizzalog sync: ' . $plErr->getMessage());
            }

            touchSeoLastmod($pdo, rrbbCategorySection($pdo, $category_id));
            $success[] = "Producto agregado correctamente." . $plNote;

        } elseif ($action === 'delete_item') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $itemSec = rrbbItemSection($pdo, $id);
                $delCatId = 0;
                $delWasWeekly = false;
                try {
                    $stDelMeta = $pdo->prepare("SELECT category_id, is_weekly_special FROM menu_items WHERE id = ? LIMIT 1");
                    $stDelMeta->execute([$id]);
                    $delMetaRow = $stDelMeta->fetch(PDO::FETCH_ASSOC);
                    if (is_array($delMetaRow)) {
                        $delCatId = (int)($delMetaRow['category_id'] ?? 0);
                        $delWasWeekly = !empty($delMetaRow['is_weekly_special']);
                    }
                } catch (Throwable $e) {}
                $pdo->prepare("DELETE FROM menu_item_subproducts WHERE parent_item_id = ? OR sub_item_id = ?")->execute([$id, $id]);
                $pdo->prepare("DELETE FROM menu_item_variants WHERE item_id = ?")->execute([$id]);
                $pdo->prepare("DELETE FROM menu_items WHERE id = ?")->execute([$id]);
                $arch = getArchivedItemIds($pdo);
                if (isset($arch[$id])) {
                    unset($arch[$id]);
                    saveArchivedItemIds($pdo, $arch);
                }
                cleanupItemExcludedExtras($pdo, [$id]);
                try {
                    rrbbSetPizzalogAvailability($pdo, $config ?? null, $id, false);
                    rrbbSyncCombosAffectedByItemsToPizzalog(
                        $pdo,
                        $config ?? null,
                        [$id],
                        $delWasWeekly,
                        $delCatId > 0 ? [$delCatId] : []
                    );
                } catch (Throwable $plErr) {
                    error_log('editor delete_item pizzalog sync: ' . $plErr->getMessage());
                }
                touchSeoLastmod($pdo, $itemSec);
                $success[] = "Producto eliminado correctamente.";
            }

        } elseif ($action === 'archive_item') {
            $id = (int)($_POST['id'] ?? 0);
            $isAjax = !empty($_POST['ajax']);
            if ($id > 0) {
                $itemSec = rrbbItemSection($pdo, $id);
                $archCatId = 0;
                $archWasWeekly = false;
                // Conservar registro de semana Jue-Dom si era Pizza de la semana
                try {
                    $stPrev = $pdo->prepare("SELECT category_id, is_weekly_special, weekly_special_text FROM menu_items WHERE id = ? LIMIT 1");
                    $stPrev->execute([$id]);
                    $prevRow = $stPrev->fetch(PDO::FETCH_ASSOC);
                    if ($prevRow) {
                        $archCatId = (int)($prevRow['category_id'] ?? 0);
                        $archWasWeekly = !empty($prevRow['is_weekly_special']);
                        $wt = mb_strtolower((string)($prevRow['weekly_special_text'] ?? ''), 'UTF-8');
                        if (!empty($prevRow['is_weekly_special']) && strpos($wt, 'semana') !== false) {
                            rrbbRecordWeeklyPizzaWeek($pdo, $id, null, false);
                        }
                    }
                } catch (Throwable $e) {}

                $arch = getArchivedItemIds($pdo);
                $arch[$id] = true;
                saveArchivedItemIds($pdo, $arch);
                $pdo->prepare("UPDATE menu_items SET is_visible = 0, is_weekly_special = 0 WHERE id = ?")->execute([$id]);
                try {
                    rrbbSetPizzalogAvailability($pdo, $config ?? null, $id, false);
                    rrbbSyncCombosAffectedByItemsToPizzalog(
                        $pdo,
                        $config ?? null,
                        [$id],
                        $archWasWeekly,
                        $archCatId > 0 ? [$archCatId] : []
                    );
                } catch (Throwable $e) {}
                touchSeoLastmod($pdo, $itemSec);
                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => true, 'archived' => true, 'archived_count' => count($arch)]);
                    exit;
                }
                $success[] = "Producto archivado correctamente. Lo encontrás en «📦 Archivo de productos» cuando quieras volver a usarlo.";
            } elseif ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'ID inválido']);
                exit;
            }

        } elseif ($action === 'unarchive_item') {
            $id = (int)($_POST['id'] ?? 0);
            $makeVisible = !empty($_POST['make_visible']) ? 1 : 0;
            if ($id > 0) {
                $arch = getArchivedItemIds($pdo);
                unset($arch[$id]);
                saveArchivedItemIds($pdo, $arch);
                $clearedExpiredDates = false;
                if ($makeVisible) {
                    if ($has_visible_dates_cols) {
                        $stDates = $pdo->prepare("SELECT visible_until FROM menu_items WHERE id = ? LIMIT 1");
                        $stDates->execute([$id]);
                        $uDate = rrbbNormalizeVisibleDate($stDates->fetchColumn());
                        if ($uDate !== null && $uDate < $editor_today_ymd) {
                            $pdo->prepare("UPDATE menu_items SET is_visible = 1, visible_from = NULL, visible_until = NULL WHERE id = ?")->execute([$id]);
                            $clearedExpiredDates = true;
                        } else {
                            $pdo->prepare("UPDATE menu_items SET is_visible = 1 WHERE id = ?")->execute([$id]);
                        }
                    } else {
                        $pdo->prepare("UPDATE menu_items SET is_visible = 1 WHERE id = ?")->execute([$id]);
                    }
                    try {
                        $unarchCatId = 0;
                        $unarchWeekly = false;
                        $stUnMeta = $pdo->prepare("SELECT category_id, is_weekly_special FROM menu_items WHERE id = ? LIMIT 1");
                        $stUnMeta->execute([$id]);
                        $unMetaRow = $stUnMeta->fetch(PDO::FETCH_ASSOC);
                        if (is_array($unMetaRow)) {
                            $unarchCatId = (int)($unMetaRow['category_id'] ?? 0);
                            $unarchWeekly = !empty($unMetaRow['is_weekly_special']);
                        }
                        rrbbSetPizzalogAvailability($pdo, $config ?? null, $id, true);
                        rrbbSyncCombosAffectedByItemsToPizzalog(
                            $pdo,
                            $config ?? null,
                            [$id],
                            $unarchWeekly,
                            $unarchCatId > 0 ? [$unarchCatId] : []
                        );
                    } catch (Throwable $e) {}
                }
                touchSeoLastmod($pdo, rrbbItemSection($pdo, $id));
                $success[] = $makeVisible
                    ? ($clearedExpiredDates
                        ? "Producto restaurado y visible nuevamente en la carta (se limpiaron las fechas vencidas del calendario)."
                        : "Producto restaurado y visible nuevamente en la carta.")
                    : "Producto restaurado a tu lista activa (oculto al público por ahora).";
            }

        } elseif ($action === 'weekly_board_clear_year') {
            $y = (int)($_POST['year'] ?? 0);
            $f = __DIR__ . '/data/pizzas_semana_' . $y . '.json';
            if ($y >= 2022 && is_file($f)) {
                $bk = rrbbWeeklyBackupFile($y);
                $cur = json_decode((string)file_get_contents($f), true) ?: [];
                $cur['pizzas_de_la_semana'] = [];
                file_put_contents($f, json_encode($cur, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
                $success[] = "Año $y vaciado (respaldo: " . ($bk ?: 'no disponible') . ').';
            } else { $errors[] = 'No hay datos para vaciar.'; }

        } elseif ($action === 'weekly_board_save_filter') {
            $y      = (int)($_POST['year'] ?? 0);
            $idx    = isset($_POST['idx']) ? (int)$_POST['idx'] : -1;
            $dbId   = (int)($_POST['db_id'] ?? 0);
            $isAjax = !empty($_POST['ajax']);
            $raw    = (string)($_POST['ingredientes_filtro'] ?? '');
            $f      = __DIR__ . '/data/pizzas_semana_' . $y . '.json';

            $sendJson = static function (array $payload, int $status = 200): void {
                http_response_code($status);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($payload, JSON_UNESCAPED_UNICODE);
                exit;
            };

            $parts = preg_split('/[,;\r\n]+/', $raw) ?: [];
            $vocab = rrbbCollectArchiveFilterVocabulary($pdo);
            $clean = rrbbNormalizeFilterIngredientsList($parts, $vocab);

            if ($idx >= 0) {
                if ($y < 2022 || $y > 2100 || !is_file($f)) {
                    if ($isAjax) $sendJson(['ok' => false, 'error' => 'No existe el JSON para el año ' . $y . '.'], 404);
                    $errors[] = 'No existe el JSON para el año ' . $y . '.';
                } else {
                    $cur = json_decode((string)file_get_contents($f), true);
                    if (!is_array($cur) || !is_array($cur['pizzas_de_la_semana'] ?? null) || !isset($cur['pizzas_de_la_semana'][$idx]) || !is_array($cur['pizzas_de_la_semana'][$idx])) {
                        if ($isAjax) $sendJson(['ok' => false, 'error' => 'No se encontró la pizza en el JSON.'], 404);
                        $errors[] = 'No se encontró la pizza en el JSON.';
                    } else {
                        $cur['pizzas_de_la_semana'][$idx]['ingredientes_filtro'] = $clean;
                        $encoded = json_encode($cur, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
                        $tmpJson = $f . '.tmp.' . bin2hex(random_bytes(4));
                        $written = (@file_put_contents($tmpJson, $encoded, LOCK_EX) !== false) && @rename($tmpJson, $f);
                        if (!$written) {
                            @unlink($tmpJson);
                            $written = @file_put_contents($f, $encoded, LOCK_EX) !== false;
                        }
                        if (!$written) {
                            if ($isAjax) $sendJson(['ok' => false, 'error' => 'No se pudo escribir el archivo JSON (permisos).'], 500);
                            $errors[] = 'No se pudo escribir el archivo JSON (permisos).';
                        } else {
                            $entry   = $cur['pizzas_de_la_semana'][$idx];
                            $syncDbId = (int)($entry['db_id'] ?? $dbId);
                            if ($syncDbId > 0) {
                                rrbbSaveWeeklyFilterIngredientsForItem($pdo, $syncDbId, $clean, null, false);
                            }
                            touchSeoLastmod($pdo, 'archivo');
                            $pName   = (string)($entry['nombre'] ?? '');
                            $manVeg  = (array_key_exists('vegetariana', $entry) && is_bool($entry['vegetariana'])) ? $entry['vegetariana'] : null;
                            $vegInfo = rrbbClassifyPizzaVegetarian(
                                is_array($entry['ingredientes'] ?? null) ? $entry['ingredientes'] : [],
                                $clean,
                                (string)($entry['descripcion'] ?? ''),
                                $pName,
                                $manVeg
                            );
                            if ($isAjax) {
                                $sendJson([
                                    'ok'         => true,
                                    'filtros'    => $clean,
                                    'nombre'     => $pName,
                                    'veg'        => $vegInfo['is_vegetarian'],
                                    'veg_source' => $vegInfo['source'],
                                    'veg_manual' => $vegInfo['manual'],
                                    'veg_auto'   => $vegInfo['auto_value'],
                                    'veg_meat'   => $vegInfo['matched_meat'],
                                ]);
                            }
                            $success[] = "Filtros de «$pName» guardados (" . count($clean) . ').';
                        }
                    }
                }
            } elseif ($dbId > 0) {
                $stDb = $pdo->prepare("SELECT id, name, description FROM menu_items WHERE id = ? LIMIT 1");
                $stDb->execute([$dbId]);
                $dbRow = $stDb->fetch(PDO::FETCH_ASSOC);
                if (!$dbRow) {
                    if ($isAjax) $sendJson(['ok' => false, 'error' => 'No se encontró la pizza en la base de datos.'], 404);
                    $errors[] = 'No se encontró la pizza en la base de datos.';
                } else {
                    $clean = rrbbSaveWeeklyFilterIngredientsForItem($pdo, $dbId, $clean, null, true);
                    touchSeoLastmod($pdo, 'archivo');
                    $pName   = (string)$dbRow['name'];
                    $vegInfo = rrbbClassifyPizzaVegetarian([], $clean, (string)($dbRow['description'] ?? ''), $pName, null);
                    if ($isAjax) {
                        $sendJson([
                            'ok'         => true,
                            'filtros'    => $clean,
                            'nombre'     => $pName,
                            'veg'        => $vegInfo['is_vegetarian'],
                            'veg_source' => $vegInfo['source'],
                            'veg_manual' => $vegInfo['manual'],
                            'veg_auto'   => $vegInfo['auto_value'],
                            'veg_meat'   => $vegInfo['matched_meat'],
                        ]);
                    }
                    $success[] = "Filtros de «$pName» guardados (" . count($clean) . ').';
                }
            } else {
                if ($isAjax) $sendJson(['ok' => false, 'error' => 'Falta identificar la pizza a guardar.'], 400);
                $errors[] = 'Falta identificar la pizza a guardar.';
            }

        } elseif ($action === 'extract_filter_ingredients_ai') {
            $name         = trim((string)($_POST['name'] ?? ''));
            $description  = trim((string)($_POST['description'] ?? ''));
            $forceRefresh = !empty($_POST['force']);
            // Liberar lock de sesión antes de realizar una eventual llamada externa a DeepSeek
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            $res = rrbbExtractFilterIngredientsWithDeepSeek($pdo, $config ?? null, $name, $description, [], $forceRefresh);
            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($res, JSON_UNESCAPED_UNICODE);
            exit;

        } elseif ($action === 'combos_save_settings') {
            rrbbSaveCombosConfig($pdo, [
                'enabled'                  => !empty($_POST['enabled']),
                'section_title'            => (string)($_POST['section_title'] ?? 'Combos Arrabbiata'),
                'section_subtitle'         => (string)($_POST['section_subtitle'] ?? ''),
                'default_discount_percent' => (float)($_POST['default_discount_percent'] ?? 10),
                'max_discount_percent'     => (float)($_POST['max_discount_percent'] ?? 35),
                'auto_hide_unavailable'    => !empty($_POST['auto_hide_unavailable']),
                'auto_rotate_weekly'       => !empty($_POST['auto_rotate_weekly']),
                'show_cart_suggestions'    => !empty($_POST['show_cart_suggestions']),
                'price_rounding_step'      => (int)($_POST['price_rounding_step'] ?? 100),
            ]);
            $plNote = '';
            try {
                $plAll = rrbbSyncAllCombosToPizzalog($pdo, $config ?? null);
                if (empty($plAll['skipped']) && (int)($plAll['total'] ?? 0) > 0) {
                    $plNote = " ✓ Pizzalog actualizado ({$plAll['created']} creados, {$plAll['updated']} actualizados" . ((int)($plAll['failed'] ?? 0) > 0 ? ", {$plAll['failed']} con error)." : ").");
                }
            } catch (Throwable $plErr) {
                error_log('editor combos_save_settings pizzalog sync: ' . $plErr->getMessage());
                $plNote = ' (Aviso Pizzalog: no se pudieron sincronizar los combos.)';
            }
            $success[] = 'Configuración de combos guardada correctamente.' . $plNote;

        } elseif ($action === 'combos_generate_ai') {
            $opts = [
                'goal'             => (string)($_POST['goal'] ?? 'mixto'),
                'count'            => (int)($_POST['count'] ?? 4),
                'discount_percent' => (float)($_POST['discount_percent'] ?? 10),
                'use_ai'           => !empty($_POST['use_ai']),
                'custom_prompt'    => (string)($_POST['custom_prompt'] ?? ''),
            ];
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            $genRes = rrbbGenerateCombosWithDeepSeek($pdo, $config ?? null, $opts);
            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($genRes, JSON_UNESCAPED_UNICODE);
            exit;

        } elseif ($action === 'combos_save') {
            $isAjax = !empty($_POST['ajax']);
            $rawItems = $_POST['items_json'] ?? '[]';
            $saveRes = rrbbSaveCombo($pdo, [
                'id'                  => (int)($_POST['id'] ?? 0),
                'name'                => (string)($_POST['name'] ?? ''),
                'description'         => (string)($_POST['description'] ?? ''),
                'badge_text'          => (string)($_POST['badge_text'] ?? ''),
                'discount_percent'    => (float)($_POST['discount_percent'] ?? 10),
                'items_json'          => $rawItems,
                'image_url'           => (string)($_POST['image_url'] ?? ''),
                'is_active'           => !empty($_POST['is_active']) ? 1 : 0,
                'auto_sync_weekly'    => !empty($_POST['auto_sync_weekly']) ? 1 : 0,
                'show_in_cart_upsell' => array_key_exists('show_in_cart_upsell', $_POST)
                    ? (!empty($_POST['show_in_cart_upsell']) ? 1 : 0)
                    : 0,
                'source'              => (string)($_POST['source'] ?? 'manual'),
                'ai_reason'           => (string)($_POST['ai_reason'] ?? ''),
            ]);
            $plSync = ['ok' => false, 'skipped' => true];
            if (!empty($saveRes['ok']) && !empty($saveRes['id'])) {
                try {
                    $plSync = rrbbSyncComboByIdToPizzalog($pdo, $config ?? null, (int)$saveRes['id']);
                } catch (Throwable $plErr) {
                    error_log('editor combos_save pizzalog sync: ' . $plErr->getMessage());
                    $plSync = ['ok' => false, 'error' => $plErr->getMessage()];
                }
            }
            if ($isAjax) {
                $payload = $saveRes;
                $payload['pizzalog_sync'] = $plSync;
                if (!empty($saveRes['ok']) && !empty($saveRes['id'])) {
                    $tzCba = new DateTimeZone('America/Argentina/Cordoba');
                    $nowCba = new DateTimeImmutable('now', $tzCba);
                    $dayMap = [
                        'Monday' => 'Lunes', 'Tuesday' => 'Martes', 'Wednesday' => 'Miércoles',
                        'Thursday' => 'Jueves', 'Friday' => 'Viernes', 'Saturday' => 'Sábado', 'Sunday' => 'Domingo',
                    ];
                    $snapC = rrbbLoadCartaCatalogSnapshot($pdo, $dayMap[$nowCba->format('l')] ?? 'Lunes', $nowCba->format('H:i:s'));
                    $allResolved = rrbbResolveActiveCartaCombos(
                        $pdo,
                        $snapC['categories'],
                        $snapC['items_by_cat'],
                        $snapC['variants_by_item'],
                        $dayMap[$nowCba->format('l')] ?? 'Lunes',
                        $nowCba->format('H:i:s'),
                        true
                    );
                    foreach ($allResolved as $rc) {
                        if ((int)$rc['id'] === (int)$saveRes['id']) {
                            $payload['resolved'] = $rc;
                            break;
                        }
                    }
                }
                http_response_code(!empty($saveRes['ok']) ? 200 : 400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($payload, JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (!empty($saveRes['ok'])) {
                $plNote = '';
                if (!empty($plSync['ok']) && empty($plSync['skipped'])) {
                    $actTxt = (($plSync['action'] ?? '') === 'created') ? 'Creado' : 'Actualizado';
                    $avlTxt = !empty($plSync['is_available']) ? 'disponible' : 'no disponible';
                    $plNote = " ✓ {$actTxt} en Pizzalog ({$avlTxt}).";
                } elseif (empty($plSync['skipped']) && !empty($plSync['error'])) {
                    $plNote = ' (Aviso Pizzalog: ' . $plSync['error'] . ')';
                }
                $success[] = (!empty($_POST['is_active'])
                    ? 'Combo guardado y publicado en la Carta.'
                    : 'Combo guardado como borrador.') . $plNote;
            } else {
                $errors[] = (string)($saveRes['error'] ?? 'No se pudo guardar el combo.');
            }

        } elseif ($action === 'combos_toggle') {
            $isAjax = !empty($_POST['ajax']);
            $cid    = (int)($_POST['id'] ?? 0);
            $active = !empty($_POST['is_active']);
            $ok     = rrbbToggleComboActive($pdo, $cid, $active);
            $plSync = ['ok' => false, 'skipped' => true];
            if ($ok) {
                try {
                    $plSync = rrbbSyncComboByIdToPizzalog($pdo, $config ?? null, $cid);
                } catch (Throwable $plErr) {
                    error_log('editor combos_toggle pizzalog sync: ' . $plErr->getMessage());
                    $plSync = ['ok' => false, 'error' => $plErr->getMessage()];
                }
            }
            if ($isAjax) {
                http_response_code($ok ? 200 : 404);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => $ok, 'id' => $cid, 'is_active' => $active ? 1 : 0, 'pizzalog_sync' => $plSync], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ($ok) {
                $plNote = '';
                if (!empty($plSync['ok']) && empty($plSync['skipped'])) {
                    $plNote = !empty($plSync['is_available'])
                        ? ' ✓ Disponible en Pizzalog.'
                        : ' ✓ No disponible en Pizzalog.';
                } elseif (empty($plSync['skipped']) && !empty($plSync['error'])) {
                    $plNote = ' (Aviso Pizzalog: ' . $plSync['error'] . ')';
                }
                $success[] = ($active ? 'Combo publicado en la Carta.' : 'Combo pausado.') . $plNote;
            } else {
                $errors[] = 'No se pudo cambiar el estado del combo.';
            }

        } elseif ($action === 'combos_delete') {
            $cid = (int)($_POST['id'] ?? 0);
            if (rrbbDeleteCombo($pdo, $cid)) {
                $plNote = '';
                try {
                    $plDel = rrbbDeleteComboFromPizzalog($pdo, $config ?? null, $cid);
                    if (!empty($plDel['ok']) && empty($plDel['skipped'])) {
                        $plNote = ' ✓ Eliminado en Pizzalog.';
                    } elseif (empty($plDel['skipped']) && !empty($plDel['error'])) {
                        $plNote = ' (Aviso Pizzalog: ' . $plDel['error'] . ')';
                    }
                } catch (Throwable $plErr) {
                    error_log('editor combos_delete pizzalog sync: ' . $plErr->getMessage());
                }
                $success[] = 'Combo eliminado.' . $plNote;
            } else {
                $errors[] = 'No se encontró el combo a eliminar.';
            }

        } elseif ($action === 'combos_reorder') {
            $cid = (int)($_POST['id'] ?? 0);
            $dir = ((string)($_POST['dir'] ?? '') === 'up') ? 'up' : 'down';
            if (rrbbReorderCombo($pdo, $cid, $dir)) {
                $success[] = 'Orden de combos actualizado.';
            }

        } elseif ($action === 'combos_sync_pizzalog') {
            $plCfg = rrbbGetPizzalogConfig($config ?? null);
            if (!$plCfg['is_ready']) {
                $errors[] = "Faltan las credenciales de Pizzalog en config.php.";
            } else {
                try {
                    $cRes = rrbbSyncAllCombosToPizzalog($pdo, $config ?? null);
                    if (!empty($cRes['ok'])) {
                        $success[] = "Sincronización de combos con Pizzalog finalizada: {$cRes['created']} creados, {$cRes['updated']} actualizados.";
                    } else {
                        $errors[] = "Sincronización de combos con errores: {$cRes['created']} creados, {$cRes['updated']} actualizados, {$cRes['failed']} con error.";
                    }
                } catch (Throwable $plErr) {
                    error_log('editor combos_sync_pizzalog: ' . $plErr->getMessage());
                    $errors[] = 'No se pudieron sincronizar los combos en Pizzalog: ' . $plErr->getMessage();
                }
            }

        } elseif ($action === 'weekly_board_save_vegetarian') {
            $y      = (int)($_POST['year'] ?? 0);
            $idx    = isset($_POST['idx']) ? (int)$_POST['idx'] : -1;
            $isAjax = !empty($_POST['ajax']);
            $mode   = strtolower(trim((string)($_POST['vegetariana'] ?? 'auto')));
            $f      = __DIR__ . '/data/pizzas_semana_' . $y . '.json';

            $sendJson = static function (array $payload, int $status = 200): void {
                http_response_code($status);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($payload, JSON_UNESCAPED_UNICODE);
                exit;
            };

            if ($y < 2022 || $y > 2100 || !is_file($f)) {
                if ($isAjax) $sendJson(['ok' => false, 'error' => 'No existe el JSON para el año ' . $y . '.'], 404);
                $errors[] = 'No existe el JSON para el año ' . $y . '.';
            } else {
                $cur = json_decode((string)file_get_contents($f), true);
                if (!is_array($cur) || !is_array($cur['pizzas_de_la_semana'] ?? null) || !isset($cur['pizzas_de_la_semana'][$idx]) || !is_array($cur['pizzas_de_la_semana'][$idx])) {
                    if ($isAjax) $sendJson(['ok' => false, 'error' => 'No se encontró la pizza en el JSON.'], 404);
                    $errors[] = 'No se encontró la pizza en el JSON.';
                } elseif (!in_array($mode, ['1', 'true', '0', 'false', 'auto', ''], true)) {
                    if ($isAjax) $sendJson(['ok' => false, 'error' => 'Valor inválido para vegetariana.'], 400);
                    $errors[] = 'Valor inválido para vegetariana.';
                } else {
                    if ($mode === '1' || $mode === 'true') {
                        $cur['pizzas_de_la_semana'][$idx]['vegetariana'] = true;
                        $manualVal = true;
                    } elseif ($mode === '0' || $mode === 'false') {
                        $cur['pizzas_de_la_semana'][$idx]['vegetariana'] = false;
                        $manualVal = false;
                    } else {
                        unset($cur['pizzas_de_la_semana'][$idx]['vegetariana']);
                        $manualVal = null;
                    }
                    $written = @file_put_contents($f, json_encode($cur, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                    if ($written === false) {
                        if ($isAjax) $sendJson(['ok' => false, 'error' => 'No se pudo escribir el archivo JSON (permisos).'], 500);
                        $errors[] = 'No se pudo escribir el archivo JSON (permisos).';
                    } else {
                        $entry   = $cur['pizzas_de_la_semana'][$idx];
                        $pName   = (string)($entry['nombre'] ?? '');
                        $vegInfo = rrbbClassifyPizzaVegetarian(
                            is_array($entry['ingredientes'] ?? null) ? $entry['ingredientes'] : [],
                            is_array($entry['ingredientes_filtro'] ?? null) ? $entry['ingredientes_filtro'] : [],
                            (string)($entry['descripcion'] ?? ''),
                            $pName,
                            $manualVal
                        );
                        if ($isAjax) {
                            $sendJson([
                                'ok'         => true,
                                'nombre'     => $pName,
                                'veg'        => $vegInfo['is_vegetarian'],
                                'veg_source' => $vegInfo['source'],
                                'veg_manual' => $vegInfo['manual'],
                                'veg_auto'   => $vegInfo['auto_value'],
                                'veg_meat'   => $vegInfo['matched_meat'],
                            ]);
                        }
                        $success[] = "Clasificación vegetariana de «$pName» actualizada.";
                    }
                }
            }

        } elseif ($action === 'weekly_board_toggle_home_carousel') {
            $isAjax      = !empty($_POST['ajax']);
            $rawPizzaKey = strtolower(trim((string)($_POST['pizza_key'] ?? '')));
            $pizzaKey    = rrbbArchivoIsValidPizzaKey($rawPizzaKey) ? $rawPizzaKey : '';
            $inHome      = !empty($_POST['in_home']) && (string)$_POST['in_home'] !== '0';

            $sendJson = static function (array $payload, int $status = 200): void {
                http_response_code($status);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($payload, JSON_UNESCAPED_UNICODE);
                exit;
            };

            if ($pizzaKey === '' || strlen($pizzaKey) > 96) {
                if ($isAjax) $sendJson(['ok' => false, 'error' => 'Clave de pizza inválida.'], 400);
                $errors[] = 'Clave de pizza inválida.';
            } else {
                $cat = rrbbArchivoLoadCatalog($pdo);
                $aliases = [$pizzaKey => true];
                $canonKey = $cat['key_map'][$pizzaKey] ?? $pizzaKey;
                foreach ($cat['pizzas'] ?? [] as $pz) {
                    if (strtolower((string)($pz['key'] ?? '')) === strtolower($canonKey)) {
                        $canonKey = (string)$pz['key'];
                        $aliases[strtolower($canonKey)] = true;
                        foreach ($pz['legacy_keys'] ?? [] as $la) {
                            $lal = strtolower(trim((string)$la));
                            if ($lal !== '') $aliases[$lal] = true;
                        }
                        break;
                    }
                }

                $cfg  = rrbbGetHomeConfig($pdo);
                $keys = is_array($cfg['semanales']['pizza_keys'] ?? null) ? $cfg['semanales']['pizza_keys'] : [];
                $keys = array_values(array_filter($keys, static fn(string $k): bool => !isset($aliases[strtolower(trim($k))])));
                if ($inHome) {
                    $keys[] = $canonKey;
                }
                $cfg['semanales']['pizza_keys'] = array_values(array_unique($keys));
                rrbbSaveHomeConfig($pdo, $cfg);
                touchSeoLastmod($pdo, 'home');
                if ($isAjax) {
                    $sendJson([
                        'ok'        => true,
                        'pizza_key' => $canonKey,
                        'in_home'   => $inHome,
                        'count'     => count($cfg['semanales']['pizza_keys']),
                    ]);
                }
                $success[] = $inHome
                    ? 'Pizza agregada al carrusel del Home.'
                    : 'Pizza quitada del carrusel del Home.';
            }

        } elseif ($action === 'weekly_board_restore') {
            $y  = (int)($_POST['year'] ?? 0);
            $bn = basename((string)($_POST['backup'] ?? ''));
            $src = __DIR__ . '/data/backups/' . $bn;
            if ($y >= 2022 && preg_match('/^pizzas_semana_' . $y . '_\d{8}_\d{6}\.json$/', $bn) && is_file($src)) {
                $bk = rrbbWeeklyBackupFile($y); // respaldar el estado actual antes de restaurar
                copy($src, __DIR__ . '/data/pizzas_semana_' . $y . '.json');
                $success[] = "Restaurado $bn" . ($bk ? " (estado anterior guardado como $bk)" : '') . '.';
            } else { $errors[] = 'Respaldo inválido.'; }

        } elseif ($action === 'weekly_board_clear_meta_year') {
            // Quita SOLO la semana asignada (week_start) de las pizzas cuyo jueves cae en ese año. No borra productos.
            $y = (int)($_POST['year'] ?? 0);
            if ($y >= 2022) {
                rrbbWeeklyMetaSnapshot($pdo, 'limpiar semanas ' . $y);
                $meta = rrbbGetWeeklyPizzaMeta($pdo); $n = 0;
                foreach ($meta as $k => $m) {
                    if (strpos((string)($m['week_start'] ?? ''), $y . '-') === 0) { unset($meta[$k]['week_start']); $n++; }
                }
                rrbbSaveWeeklyPizzaMeta($pdo, $meta);
                $success[] = "Se quitó la semana asignada a $n productos del $y (los productos no se borraron). Podés deshacerlo con «Restaurar asignaciones».";
            }

        } elseif ($action === 'weekly_board_meta_restore') {
            $snap = json_decode(getSetting($pdo, 'weekly_pizza_meta_backup', ''), true);
            if (is_array($snap['meta'] ?? null)) {
                rrbbWeeklyMetaSnapshot($pdo, 'antes de restaurar');
                rrbbSaveWeeklyPizzaMeta($pdo, $snap['meta']);
                $success[] = 'Asignaciones de semana restauradas al estado del ' . ($snap['ts'] ?? '?') . ' (' . ($snap['why'] ?? '') . ').';
            } else { $errors[] = 'No hay respaldo de asignaciones.'; }

        } elseif ($action === 'weekly_board_upload_json') {
            // Importador por año: JSON (+ ZIP opcional de fotos). Modo: merge (por semana_inicio) o replace.
            $impYear = (int)($_POST['year'] ?? 0);
            $mode    = (($_POST['mode'] ?? 'merge') === 'replace') ? 'replace' : 'merge';
            $tmp = $_FILES['json_file']['tmp_name'] ?? '';
            $dec = ($tmp !== '' && is_uploaded_file($tmp)) ? json_decode((string)file_get_contents($tmp), true) : null;
            if ($impYear < 2022) {
                $errors[] = 'Año inválido.';
            } elseif (!is_array($dec) || !is_array($dec['pizzas_de_la_semana'] ?? null)) {
                $errors[] = 'JSON inválido: falta "pizzas_de_la_semana".';
            } else {
                $valid = []; $skipped = 0; $warn = [];
                foreach ($dec['pizzas_de_la_semana'] as $p) {
                    $thu = (string)($p['semana_inicio'] ?? '');
                    $nm  = trim((string)($p['nombre'] ?? ''));
                    if ($nm === '') { $skipped++; continue; } // filas vacías de la plantilla
                    $ts  = preg_match('/^\d{4}-\d{2}-\d{2}$/', $thu) ? strtotime($thu . ' 12:00:00 UTC') : false;
                    if (!$ts || (int)gmdate('Y', $ts) !== $impYear) { $warn[] = "«$nm» (semana_inicio inválida o de otro año: $thu)"; continue; }
                    if ((int)gmdate('N', $ts) !== 4) { $warn[] = "«$nm» ($thu no es jueves)"; continue; }
                    if (empty($p['semana_fin'])) $p['semana_fin'] = gmdate('Y-m-d', $ts + 3 * 86400);
                    $valid[$thu . '|' . mb_strtolower($nm, 'UTF-8')] = $p;
                }
                $perWeek = [];
                foreach ($valid as $p) $perWeek[$p['semana_inicio']] = ($perWeek[$p['semana_inicio']] ?? 0) + 1;
                if ($perWeek && max($perWeek) > 4 && empty($_POST['force'])) {
                    $errors[] = 'Importación CANCELADA: hay semanas con más de 4 pizzas (máx. ' . max($perWeek) . ' en una semana, ' . count($valid) . ' en total). Parece un volcado histórico y no pizzas de la semana. Si es correcto, marcá «Forzar importación».';
                    $valid = null;
                }
            }
            if (is_array($valid ?? null)) {
                $dir = __DIR__ . '/data';
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $dest = $dir . '/pizzas_semana_' . $impYear . '.json';
                $cur  = is_file($dest) ? json_decode((string)file_get_contents($dest), true) : null;
                $bk   = rrbbWeeklyBackupFile($impYear);
                if ($bk) $success[] = "Respaldo previo guardado: $bk (podés restaurarlo desde «Recuperación»).";
                $final        = [];
                $existingById = [];
                $usedUploadIds = [];
                if (is_array($cur['pizzas_de_la_semana'] ?? null)) {
                    foreach ($cur['pizzas_de_la_semana'] as $cp) {
                        if (!is_array($cp)) continue;
                        $cpid = strtolower(trim((string)($cp['pizza_id'] ?? '')));
                        if ($cpid !== '' && rrbbArchivoIsImmutablePizzaId($cpid)) {
                            $usedUploadIds[$cpid] = true;
                            $existingById[$cpid]  = $cp;
                        }
                        if ($mode === 'merge') {
                            $final[(string)($cp['semana_inicio'] ?? '') . '|' . mb_strtolower(trim((string)($cp['nombre'] ?? '')), 'UTF-8')] = $cp;
                        }
                    }
                }
                foreach ($valid as $k => $p) {
                    $prev = $final[$k] ?? null;
                    $incPid = strtolower(trim((string)($p['pizza_id'] ?? '')));
                    if (!is_array($prev) && $incPid !== '' && isset($existingById[$incPid])) {
                        $prev = $existingById[$incPid];
                    }
                    $thu = (string)($p['semana_inicio'] ?? '');
                    $nm  = trim((string)($p['nombre'] ?? ''));
                    if (is_array($prev) && !empty($prev['pizza_id']) && rrbbArchivoIsImmutablePizzaId((string)$prev['pizza_id']) && $incPid === '') {
                        $p['pizza_id'] = (string)$prev['pizza_id'];
                    } elseif ($incPid === '' || !rrbbArchivoIsImmutablePizzaId($incPid)) {
                        $p['pizza_id'] = rrbbArchivoGeneratePizzaId($thu, $thu . '|' . rrbbArchivoNormName($nm), $usedUploadIds);
                    } else {
                        $p['pizza_id'] = $incPid;
                    }
                    $usedUploadIds[$p['pizza_id']] = true;
                    $lks = array_merge(
                        is_array($prev['legacy_keys'] ?? null) ? $prev['legacy_keys'] : [],
                        is_array($p['legacy_keys'] ?? null) ? $p['legacy_keys'] : [],
                        [strtolower(rrbbArchivoBuildPizzaKey($thu, $nm))]
                    );
                    $cleanLks = [];
                    foreach ($lks as $lk) {
                        $lksLow = strtolower(trim((string)$lk));
                        if ($lksLow !== '' && $lksLow !== $p['pizza_id'] && !in_array($lksLow, $cleanLks, true)) {
                            $cleanLks[] = $lksLow;
                        }
                    }
                    $p['legacy_keys'] = $cleanLks;
                    if (is_array($prev) && empty($p['previous_slugs']) && !empty($prev['previous_slugs']) && is_array($prev['previous_slugs'])) {
                        $p['previous_slugs'] = $prev['previous_slugs'];
                    }
                    $final[$k] = $p;
                }
                $list = array_values($final);
                usort($list, fn($x, $y) => strcmp((string)$x['semana_inicio'], (string)$y['semana_inicio']));
                $out = is_array($cur) && $mode === 'merge' ? $cur : [];
                $out = array_merge($out, array_diff_key($dec, ['pizzas_de_la_semana' => 1]));
                $out['anio'] = $impYear;
                $out['pizzas_de_la_semana'] = $list;
                file_put_contents($dest, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                $success[] = "Año $impYear ($mode): " . count($valid) . ' pizzas válidas importadas, ' . count($list) . ' en total' . ($skipped ? ", $skipped filas vacías ignoradas" : '') . '.';
                if ($warn) $errors[] = 'Ignoradas: ' . implode('; ', array_slice($warn, 0, 8)) . (count($warn) > 8 ? '…' : '');

                // ZIP opcional de fotos → Uploads/ (mismo nombre que referencia el JSON)
                $ztmp = $_FILES['zip_file']['tmp_name'] ?? '';
                if ($ztmp !== '' && is_uploaded_file($ztmp)) {
                    if (!class_exists('ZipArchive')) {
                        $errors[] = 'Este hosting no tiene ZipArchive: subí las fotos por FTP a /Uploads/.';
                    } else {
                        $zip = new ZipArchive();
                        if ($zip->open($ztmp) === true) {
                            $upDir = rtrim(UPLOAD_DIR, '/\\') . '/';
                            rrbbEnsureUploadsHtaccess($upDir);
                            $realUp = realpath($upDir);
                            $allowedZipMime = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
                            $saved = 0; $kept = 0; $bad = 0;
                            for ($i = 0; $i < $zip->numFiles; $i++) {
                                $en = (string)$zip->getNameIndex($i);
                                if (strpos($en, "\0") !== false || strpos($en, '..') !== false || strpos($en, '\\') !== false) { $bad++; continue; }
                                $bn = basename($en);
                                if ($bn === '' || substr($en, -1) === '/' || $bn[0] === '.' || strpos($en, '__MACOSX') !== false) continue;
                                if (!preg_match('/^[A-Za-z0-9._-]+\.(webp|jpe?g|png|gif)$/i', $bn)) { $bad++; continue; }
                                $data = $zip->getFromIndex($i);
                                if (!is_string($data) || strlen($data) < 32 || strlen($data) > 10 * 1024 * 1024) { $bad++; continue; }
                                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                                $zMime = $finfo ? (string)finfo_buffer($finfo, $data) : '';
                                if ($finfo) finfo_close($finfo);
                                $imgInfo = @getimagesizefromstring($data);
                                if (!in_array($zMime, $allowedZipMime, true)
                                    || !is_array($imgInfo)
                                    || !in_array((string)($imgInfo['mime'] ?? ''), $allowedZipMime, true)
                                    || ($imgInfo[0] ?? 0) <= 0 || ($imgInfo[1] ?? 0) <= 0
                                    || $imgInfo[0] > 8000 || $imgInfo[1] > 8000) {
                                    $bad++;
                                    continue;
                                }
                                if ($realUp === false || is_link(rtrim($upDir, '/'))) { $bad++; continue; }
                                $targetFile = $realUp . '/' . $bn;
                                if (is_file($targetFile) || is_link($targetFile)) { $kept++; continue; } // no pisar fotos existentes
                                if (@file_put_contents($targetFile, $data, LOCK_EX) !== false) {
                                    @chmod($targetFile, 0644);
                                    $saved++;
                                } else {
                                    $bad++;
                                }
                            }
                            $zip->close();
                            $success[] = "Fotos del ZIP: $saved copiadas a /Uploads/" . ($kept ? ", $kept ya existían (no se pisaron)" : '') . ($bad ? ", $bad descartadas" : '') . '.';
                        } else { $errors[] = 'No se pudo abrir el ZIP.'; }
                    }
                }
            }

        } elseif ($action === 'weekly_board_load') {
            $wkYear = max(2022, (int)($_POST['year'] ?? date('Y')));
            $wkFile = __DIR__ . '/data/pizzas_semana_' . $wkYear . '.json';
            $wk     = is_file($wkFile) ? json_decode((string)file_get_contents($wkFile), true) : null;
            $list   = is_array($wk['pizzas_de_la_semana'] ?? null) ? $wk['pizzas_de_la_semana'] : [];
            $idxRaw = (string)($_POST['idx'] ?? '');
            $catId  = (int)($_POST['category_id'] ?? 0);
            $targets = ($idxRaw === 'all') ? array_keys($list) : (isset($list[(int)$idxRaw]) ? [(int)$idxRaw] : []);
            $normF = function (string $s): string {
                $s = mb_strtolower(preg_replace('/\([^)]*\)/u', '', $s), 'UTF-8');
                $s = strtr($s, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n']);
                return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
            };
            $existing = $pdo->query("SELECT id, name, image_url FROM menu_items")->fetchAll(PDO::FETCH_ASSOC);
            $byName = []; $ids = []; $curImg = [];
            foreach ($existing as $r) { $curImg[(int)$r['id']] = (string)$r['image_url']; $byName[$normF((string)$r['name'])] ??= (int)$r['id']; $ids[(int)$r['id']] = true; }
            $created = 0; $linked = 0; $imgOk = 0; $imgFail = [];
            if ($catId <= 0 || !$targets) {
                $errors[] = 'Categoría o pizza inválida.';
            } else {
                rrbbWeeklyMetaSnapshot($pdo, 'carga ' . $wkYear . ' idx=' . $idxRaw);
                $arch = getArchivedItemIds($pdo);
                foreach ($targets as $t) {
                    $p = $list[$t];
                    $thu = (string)($p['semana_inicio'] ?? '');
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $thu)) continue;
                    $id = (!empty($p['db_id']) && isset($ids[(int)$p['db_id']])) ? (int)$p['db_id'] : ($byName[$normF((string)$p['nombre'])] ?? 0);
                    if (!$id) {
                        $name = trim(preg_replace('/\s*\([^)]*\)\s*$/u', '', (string)$p['nombre']));
                        $price = (float)($p['precio'] ?? 0);
                        $img = rrbbLocalizeImage((string)($p['image_url'] ?? ''), $name, $imgFail);
                        $st = $pdo->prepare("INSERT INTO menu_items (name, price, secondary_price, category_id, image_url, description, is_visible, has_vegan_option, requires_pizza, is_weekly_special, weekly_special_text, visible_start_time, visible_end_time, visible_days, display_order, required_selections, is_secret_menu) VALUES (?, ?, NULL, ?, ?, ?, 0, 0, 0, 0, '¡Pizza de la semana!', NULL, NULL, NULL, 0, NULL, 0)");
                        $st->execute([$name, $price, $catId, $img, (string)($p['descripcion'] ?? '')]);
                        $id = (int)$pdo->lastInsertId();
                        $ids[$id] = true; $byName[$normF($name)] = $id;
                        $arch[$id] = true; // queda archivada/oculta: es histórica
                        $created++;
                    }
                    // Foto: si la BD no tiene una local y el JSON trae una, copiarla al hosting
                    $cur = $curImg[$id] ?? '';
                    $jimg = (string)($p['image_url'] ?? '');
                    if ($jimg !== '' && ($cur === '' || preg_match('#^https?://#i', $cur))) {
                        $local = rrbbLocalizeImage($jimg, (string)$p['nombre'], $imgFail);
                        if ($local !== '' && $local !== $cur) {
                            $pdo->prepare("UPDATE menu_items SET image_url = ? WHERE id = ?")->execute([$local, $id]);
                            $curImg[$id] = $local; $imgOk++;
                        }
                    }
                    rrbbRecordWeeklyPizzaWeek($pdo, $id, $thu, true);
                    $linked++;
                }
                saveArchivedItemIds($pdo, $arch);
                touchSeoLastmod($pdo, 'archivo');
                $success[] = "Panel semanal: $created pizzas creadas (archivadas), $linked semanas asignadas, $imgOk fotos copiadas al hosting.";
                if ($imgFail) $errors[] = 'No se pudo copiar la foto de: ' . implode(', ', array_slice(array_unique($imgFail), 0, 10)) . '.';
            }

        } elseif ($action === 'save_weekly_pizza_week') {
            $id        = (int)($_POST['id'] ?? 0);
            $weekDate  = trim((string)($_POST['week_date'] ?? ''));
            if ($id > 0 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekDate)) {
                $thu = rrbbRecordWeeklyPizzaWeek($pdo, $id, $weekDate, true);
                touchSeoLastmod($pdo, 'archivo');
                $success[] = "Semana actualizada: " . rrbbFormatWeekFromThursday($thu);
            } else {
                $errors[] = "Fecha inválida para asignar la semana.";
            }

        } elseif ($action === 'export_weekly_pizzas_csv') {
            @set_time_limit(90);
            $isAjaxCsv          = !empty($_POST['ajax_csv']);
            $includeActive      = !empty($_POST['include_active']);
            $includeAllArchived = !empty($_POST['include_all_archived']);

            // Liberar lock de sesión antes de llamar a DeepSeek
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $archMap    = getArchivedItemIds($pdo);
            $weeklyMeta = rrbbGetWeeklyPizzaMeta($pdo);
            $allRows    = $pdo->query("
                SELECT mi.*, c.name AS category_name
                FROM menu_items mi
                JOIN categories c ON mi.category_id = c.id
                ORDER BY mi.id DESC
            ")->fetchAll(PDO::FETCH_ASSOC);

            $selected = [];
            foreach ($allRows as $row) {
                $rid    = (int)$row['id'];
                $isArch = !empty($archMap[$rid]);
                $wtxt   = mb_strtolower(trim((string)($row['weekly_special_text'] ?? '')), 'UTF-8');
                $isActWeekly = !$isArch && !empty($row['is_weekly_special']) && strpos($wtxt, 'semana') !== false;
                if (
                    ($isArch && ($includeAllArchived || rrbbIsWeeklyPizzaCandidate($row, $weeklyMeta, true)))
                    || ($includeActive && $isActWeekly)
                ) {
                    $selected[] = $row;
                }
            }

            if (empty($selected)) {
                $msgEmpty = 'No se encontraron pizzas de la semana para exportar. Archivá al menos una pizza o marcá «Incluir Pizza de la semana activa» / «Incluir todos los archivados».';
                if ($isAjaxCsv) {
                    while (ob_get_level() > 0) { @ob_end_clean(); }
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => false, 'error' => $msgEmpty], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $errors[] = $msgEmpty;
            } else {
                $inferredWeeks = rrbbInferWeeklyPizzaWeeksFromOrders($pdo, $selected);
                $ingCache      = rrbbLoadIngredientCache($pdo);
                $dsStats       = [];
                $ingsById      = rrbbExtractIngredientsBatchWithDeepSeek($pdo, $config ?? null, $selected, $ingCache, $dsStats);

                $exportRows = [];
                foreach ($selected as $row) {
                    $rid   = (int)$row['id'];
                    $thu   = (string)($weeklyMeta[(string)$rid]['week_start'] ?? ($inferredWeeks[$rid] ?? ''));
                    $wkLbl = $thu !== '' ? rrbbFormatWeekFromThursday($thu) : 'Sin fecha asignada';
                    $img   = trim((string)($row['image_url'] ?? ''));
                    if ($img !== '' && !preg_match('#^https?://#i', $img)) {
                        $img = 'https://arrabbiata.com.ar/' . ltrim($img, '/');
                    }
                    $desc = trim((string)($row['description'] ?? ''));
                    $ings = $ingsById[$rid] ?? [];
                    $exportRows[] = [
                        'sort_key' => $thu !== '' ? $thu : '0000-00-00',
                        'csv'      => [
                            $wkLbl,
                            (string)$row['name'],
                            $img,
                            number_format((float)$row['price'], 2, '.', ''),
                            $desc,
                            implode(', ', $ings),
                            '', // Unidades vendidas (vacío para completar desde otro origen)
                        ],
                    ];
                }

                usort($exportRows, static fn($a, $b) => strcmp($b['sort_key'], $a['sort_key']));

                $tmp = fopen('php://temp', 'r+');
                fwrite($tmp, "\xEF\xBB\xBF");
                fputcsv($tmp, ['Semana (Jue-Dom)', 'Nombre', 'Enlace a la foto', 'Precio', 'Descripción', 'Ingredientes', 'Unidades vendidas'], ',', '"', '');
                foreach ($exportRows as $er) {
                    fputcsv($tmp, $er['csv'], ',', '"', '');
                }
                rewind($tmp);
                $csvBytes = (string)stream_get_contents($tmp);
                fclose($tmp);

                $filename = 'pizzas-de-la-semana-' . date('Y-m-d') . '.csv';
                while (ob_get_level() > 0) { @ob_end_clean(); }
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                header('Content-Length: ' . strlen($csvBytes));
                header('X-Content-Type-Options: nosniff');
                header('X-RRBB-Export-Count: ' . count($exportRows));
                header('X-RRBB-Export-Filename: ' . $filename);
                header('X-RRBB-DeepSeek-Stats: ' . json_encode([
                    'deepseek_ok'    => (int)($dsStats['deepseek_ok'] ?? 0),
                    'cached'         => (int)($dsStats['cached'] ?? 0),
                    'fallback'       => (int)($dsStats['fallback'] ?? 0),
                    'deepseek_error' => (string)($dsStats['deepseek_error'] ?? ''),
                ], JSON_UNESCAPED_UNICODE));
                header('Cache-Control: no-store, no-cache, must-revalidate');
                header('Pragma: no-cache');
                header('Expires: 0');
                echo $csvBytes;
                exit;
            }

        } elseif ($action === 'test_pizzalog_connection') {
            $plCfg = rrbbGetPizzalogConfig($config ?? null);
            if (!$plCfg['is_ready']) {
                $errors[] = "Faltan las credenciales de Pizzalog en config.php (bloque 'pizzalog').";
            } else {
                $auth = rrbbPizzalogGetToken($plCfg, true);
                if (!$auth['ok']) {
                    $errors[] = (string)($auth['error'] ?? 'Error al autenticar con Pizzalog.');
                } else {
                    $pRes = rrbbPizzalogAuthedRequest($plCfg, 'GET', '/products');
                    $cnt  = is_array($pRes['data']['products'] ?? null) ? count($pRes['data']['products']) : 0;
                    $success[] = "✓ Conexión exitosa con Pizzalog ({$plCfg['api_url']} · negocio {$plCfg['business_slug']}). Catálogo actual en Pizzalog: {$cnt} productos.";
                }
            }

        } elseif ($action === 'sync_all_to_pizzalog') {
            @set_time_limit(90);
            $plCfg = rrbbGetPizzalogConfig($config ?? null);
            if (!$plCfg['is_ready']) {
                $errors[] = "Faltan las credenciales de Pizzalog en config.php.";
            } else {
                $archMap     = getArchivedItemIds($pdo);
                $ingCache    = rrbbLoadIngredientCache($pdo);
                $cachedCats  = null;
                $cachedProds = null;
                $created = 0; $updated = 0; $failed = 0;
                $rows = $pdo->query("
                    SELECT mi.*, c.name AS category_name
                    FROM menu_items mi
                    JOIN categories c ON mi.category_id = c.id
                    ORDER BY c.display_order, mi.display_order
                ")->fetchAll(PDO::FETCH_ASSOC);
                $toSync = [];
                foreach ($rows as $row) {
                    $rid = (int)$row['id'];
                    if (!empty($archMap[$rid])) continue;
                    if (stripos((string)$row['category_name'], 'tienda') !== false) continue;
                    $toSync[] = $row;
                }
                $dsStats  = [];
                $ingsById = !empty($toSync)
                    ? rrbbExtractIngredientsBatchWithDeepSeek($pdo, $config ?? null, $toSync, $ingCache, $dsStats)
                    : [];
                foreach ($toSync as $row) {
                    $rid     = (int)$row['id'];
                    $catName = (string)$row['category_name'];
                    $ings    = $ingsById[$rid] ?? [];
                    $res     = rrbbSyncItemToPizzalog($pdo, $config ?? null, $row, $catName, $ings, false, $cachedCats, $cachedProds);
                    if (!empty($res['skipped'])) continue;
                    if (!empty($res['ok'])) {
                        if (($res['action'] ?? '') === 'created') $created++; else $updated++;
                    } else {
                        $failed++;
                    }
                }
                $comboSummary = '';
                try {
                    $cRes = rrbbSyncAllCombosToPizzalog($pdo, $config ?? null, $cachedCats, $cachedProds);
                    if (empty($cRes['skipped']) && (int)($cRes['total'] ?? 0) > 0) {
                        $comboSummary = " Combos: {$cRes['created']} creados, {$cRes['updated']} actualizados" . ((int)($cRes['failed'] ?? 0) > 0 ? ", {$cRes['failed']} con error." : ".");
                    }
                } catch (Throwable $plErr) {
                    error_log('editor sync_all_to_pizzalog combos: ' . $plErr->getMessage());
                    $comboSummary = ' (Aviso combos: no se pudieron sincronizar.)';
                }
                $success[] = "Sincronización con Pizzalog finalizada: {$created} productos creados, {$updated} actualizados" . ($failed > 0 ? ", {$failed} con error." : ".") . $comboSummary;
            }

        } elseif ($action === 'update_item') {
            $id                 = (int)($_POST['id'] ?? 0);
            $name               = trim((string)($_POST['name'] ?? ''));
            $price              = (float)($_POST['price'] ?? 0);
            $category_id        = (int)($_POST['category_id'] ?? 0);
            $description        = trim((string)($_POST['description'] ?? ''));
            $image_alt_raw      = substr(trim((string)($_POST['image_alt'] ?? '')), 0, 220);
            $image_alt          = ($image_alt_raw !== '') ? $image_alt_raw : null;
            $is_visible         = isset($_POST['is_visible']) ? 1 : 0;
            $has_vegan_option   = isset($_POST['has_vegan_option']) ? 1 : 0;
            $is_weekly_special  = isset($_POST['is_weekly_special']) ? 1 : 0;
            $is_secret_menu     = isset($_POST['is_secret_menu']) ? 1 : 0;
            $no_delivery        = (!empty($_POST['no_delivery']) && rrbbCategorySection($pdo, $category_id) === 'tienda') ? 1 : 0;
            $weekly_special_text = trim((string)($_POST['weekly_special_text'] ?? ''));
            if ($weekly_special_text === '') {
                $weekly_special_text = $is_secret_menu && !$is_weekly_special ? '¡Carta Secreta!' : '¡Pizza de la semana!';
            }

            $visible_days = null;
            if (!empty($_POST['schedule_days']) && is_array($_POST['schedule_days'])) {
                $schedules = [];
                foreach ($_POST['schedule_days'] as $idx => $days) {
                    if (empty($days)) continue;
                    $start = trim((string)($_POST['schedule_start'][$idx] ?? ''));
                    $end   = trim((string)($_POST['schedule_end'][$idx]   ?? ''));
                    $schedules[] = [
                        'days'  => array_values(array_filter((array)$days)),
                        'start' => $start,
                        'end'   => $end,
                    ];
                }
                if (!empty($schedules)) {
                    $visible_days = json_encode($schedules, JSON_UNESCAPED_UNICODE);
                }
            }
            $raw_visible_from  = trim((string)($_POST['visible_from'] ?? ''));
            $raw_visible_until = trim((string)($_POST['visible_until'] ?? ''));
            $visible_from      = rrbbNormalizeVisibleDate($raw_visible_from);
            $visible_until     = rrbbNormalizeVisibleDate($raw_visible_until);
            if (($raw_visible_from !== '' && $visible_from === null) || ($raw_visible_until !== '' && $visible_until === null)) {
                throw new Exception("La fecha de visibilidad ingresada no es válida.");
            }
            if ($visible_from !== null && $visible_until !== null && $visible_from > $visible_until) {
                throw new Exception("La fecha 'Visible desde' no puede ser posterior a 'Visible hasta'.");
            }
            $display_order = (int)($_POST['display_order'] ?? 0);

            if ($id <= 0 || $name === '' || $price <= 0 || $category_id <= 0) {
                throw new Exception("Nombre, precio y categoría son obligatorios y deben ser válidos.");
            }

            $raw_compare_at     = $_POST['compare_at_price'] ?? '';
            $cmp_parsed         = rrbbParseOptionalComparePrice($raw_compare_at);
            if (!$cmp_parsed['valid']) {
                throw new Exception("El precio anterior (tachado) ingresado no es válido.");
            }
            $compare_at_price   = $cmp_parsed['value'];
            if ($compare_at_price !== null && $compare_at_price <= $price) {
                throw new Exception("El precio anterior (tachado) debe ser mayor al precio de venta.");
            }

            $image_url = (string)($_POST['existing_image'] ?? '');
            if (!empty($_POST['cropped_image_data'])) {
                $image_url = uploadImageFromBase64((string)$_POST['cropped_image_data'], "Uploads/", $name);
            } elseif (!empty($_POST['image_url'])) {
                $candidate = filter_var((string)$_POST['image_url'], FILTER_SANITIZE_URL);
                if (!preg_match('/^https?:\/\//i', $candidate) || !filter_var($candidate, FILTER_VALIDATE_URL)) {
                    throw new Exception("La URL de la imagen no es válida.");
                }
                $image_url = $candidate;
            } elseif (!empty($_FILES['image']['name'])) {
                $image_url = uploadImageSecure($_FILES['image'], "Uploads/", $name);
            }

            $updSets = ['name = ?', 'price = ?', 'category_id = ?', 'image_url = ?'];
            $updVals = [$name, $price, $category_id, $image_url];
            if ($has_compare_price_cols) {
                $updSets[] = 'compare_at_price = ?';
                $updVals[] = $compare_at_price;
            }
            if ($has_image_alt_col) {
                $updSets[] = 'image_alt = ?';
                $updVals[] = $image_alt;
            }
            array_push(
                $updSets,
                'description = ?',
                'is_visible = ?',
                'has_vegan_option = ?',
                'requires_pizza = 0',
                'is_weekly_special = ?',
                'weekly_special_text = ?',
                'visible_start_time = NULL',
                'visible_end_time = NULL',
                'visible_days = ?',
                'display_order = ?',
                'required_selections = NULL',
                'is_secret_menu = ?'
            );
            array_push(
                $updVals,
                $description,
                $is_visible,
                $has_vegan_option,
                $is_weekly_special,
                $weekly_special_text,
                $visible_days,
                $display_order,
                $is_secret_menu
            );
            if ($has_visible_dates_cols) {
                $updSets[] = 'visible_from = ?';
                $updSets[] = 'visible_until = ?';
                $updVals[] = $visible_from;
                $updVals[] = $visible_until;
            }
            if ($has_no_delivery_col) {
                $updSets[] = 'no_delivery = ?';
                $updVals[] = $no_delivery;
            }
            $prevCatId = 0;
            $prevWasWeekly = false;
            try {
                $stPrevItem = $pdo->prepare("SELECT category_id, is_weekly_special FROM menu_items WHERE id = ? LIMIT 1");
                $stPrevItem->execute([$id]);
                $prevItemRow = $stPrevItem->fetch(PDO::FETCH_ASSOC);
                if (is_array($prevItemRow)) {
                    $prevCatId = (int)($prevItemRow['category_id'] ?? 0);
                    $prevWasWeekly = !empty($prevItemRow['is_weekly_special']);
                }
            } catch (Throwable $e) {}

            $updVals[] = $id;
            $stmt = $pdo->prepare("UPDATE menu_items SET " . implode(', ', $updSets) . " WHERE id = ?");
            $stmt->execute($updVals);

            // Limpiar cualquier subproducto legado y regenerar variantes
            $pdo->prepare("DELETE FROM menu_item_subproducts WHERE parent_item_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM menu_item_variants WHERE item_id = ?")->execute([$id]);
            if (!empty($_POST['variant_names']) && is_array($_POST['variant_names'])) {
                $vSql = $has_compare_price_cols
                    ? "INSERT INTO menu_item_variants (item_id, name, description, price, compare_at_price, display_order) VALUES (?, ?, ?, ?, ?, ?)"
                    : "INSERT INTO menu_item_variants (item_id, name, description, price, display_order) VALUES (?, ?, ?, ?, ?)";
                $vstmt = $pdo->prepare($vSql);
                foreach ($_POST['variant_names'] as $vi => $vname) {
                    $vname  = trim((string)$vname);
                    $vprice = isset($_POST['variant_prices'][$vi]) ? (float)$_POST['variant_prices'][$vi] : 0;
                    $vdesc  = trim((string)($_POST['variant_descriptions'][$vi] ?? ''));
                    if ($vname === '' || $vprice <= 0) continue;
                    $vCmpParsed = rrbbParseOptionalComparePrice($_POST['variant_compare_prices'][$vi] ?? '');
                    if (!$vCmpParsed['valid']) {
                        throw new Exception("El precio tachado de la variante «{$vname}» no es válido.");
                    }
                    $vCmp = $vCmpParsed['value'];
                    if ($vCmp !== null && $vCmp <= $vprice) {
                        throw new Exception("El precio tachado de la variante «{$vname}» debe ser mayor al precio de venta.");
                    }
                    if ($has_compare_price_cols) {
                        $vstmt->execute([$id, $vname, ($vdesc !== '' ? $vdesc : null), $vprice, $vCmp, (int)$vi]);
                    } else {
                        $vstmt->execute([$id, $vname, ($vdesc !== '' ? $vdesc : null), $vprice, (int)$vi]);
                    }
                }
            }

            // Guardar exclusiones de extras para este producto
            applyItemExcludedExtrasFromPost($pdo, $id);

            if ($is_visible) {
                $arch = getArchivedItemIds($pdo);
                if (isset($arch[$id])) {
                    unset($arch[$id]);
                    saveArchivedItemIds($pdo, $arch);
                }
            }
            $isWeeklyPizzaItem = ($is_weekly_special && stripos(mb_strtolower($weekly_special_text, 'UTF-8'), 'semana') !== false);
            if ($isWeeklyPizzaItem) {
                if ($visible_from !== null) {
                    rrbbRecordWeeklyPizzaWeek($pdo, $id, $visible_from, true);
                } else {
                    rrbbRecordWeeklyPizzaWeek($pdo, $id, null, false);
                }
            }

            // Guardar o reconocer ingredientes simplificados para el Archivo público
            $rawArchivoFilt     = (string)($_POST['archivo_filter_ingredients'] ?? '');
            $touchedArchivoFilt = !empty($_POST['archivo_filter_ingredients_touched']);
            $parsedArchivoFilt  = array_values(array_filter(array_map('trim', preg_split('/[,;\r\n]+/', $rawArchivoFilt) ?: [])));
            if (!empty($parsedArchivoFilt)) {
                rrbbSaveWeeklyFilterIngredientsForItem($pdo, $id, $parsedArchivoFilt);
                touchSeoLastmod($pdo, 'archivo');
            } elseif ($touchedArchivoFilt) {
                rrbbSaveWeeklyFilterIngredientsForItem($pdo, $id, []);
                touchSeoLastmod($pdo, 'archivo');
            } elseif ($isWeeklyPizzaItem && $description !== '') {
                $existingMetaNow = rrbbGetWeeklyPizzaMeta($pdo);
                $hasSavedFiltNow = !empty($existingMetaNow[(string)$id]['ingredientes_filtro']);
                if (!$hasSavedFiltNow) {
                    $aiFiltRes = rrbbExtractFilterIngredientsWithDeepSeek($pdo, $config ?? null, $name, $description);
                    if (!empty($aiFiltRes['ingredients'])) {
                        rrbbSaveWeeklyFilterIngredientsForItem($pdo, $id, $aiFiltRes['ingredients']);
                        touchSeoLastmod($pdo, 'archivo');
                    }
                }
            }

            $plNote = '';
            try {
                $archNow = getArchivedItemIds($pdo);
                $catNameStmt = $pdo->prepare("SELECT name FROM categories WHERE id = ? LIMIT 1");
                $catNameStmt->execute([$category_id]);
                $catName = (string)($catNameStmt->fetchColumn() ?: '');
                $ingCache = rrbbLoadIngredientCache($pdo);
                $ingList  = ($description !== '') ? rrbbExtractIngredientsWithDeepSeek($pdo, $config ?? null, $name, $description, $ingCache) : [];
                if (!empty($ingList)) rrbbSaveIngredientCache($pdo, $ingCache);
                $plSync = rrbbSyncItemToPizzalog($pdo, $config ?? null, [
                    'id'                  => $id,
                    'name'                => $name,
                    'price'               => $price,
                    'description'         => $description,
                    'image_url'           => $image_url,
                    'is_visible'          => $is_visible,
                    'has_vegan_option'    => $has_vegan_option,
                    'is_weekly_special'   => $is_weekly_special,
                    'weekly_special_text' => $weekly_special_text,
                    'is_secret_menu'      => $is_secret_menu,
                ], $catName, $ingList, !empty($archNow[$id]));
                if (!empty($plSync['ok']) && empty($plSync['skipped'])) {
                    $plNote = ($plSync['action'] === 'created')
                        ? ' ✓ Creado automáticamente en Pizzalog.'
                        : ' ✓ Actualizado en Pizzalog.';
                } elseif (empty($plSync['skipped']) && !empty($plSync['error'])) {
                    $plNote = ' (Aviso Pizzalog: ' . $plSync['error'] . ')';
                }
                rrbbSyncCombosAffectedByItemsToPizzalog(
                    $pdo,
                    $config ?? null,
                    [$id],
                    $prevWasWeekly || !empty($is_weekly_special),
                    array_values(array_unique(array_filter([$prevCatId, $category_id])))
                );
            } catch (Throwable $plErr) {
                error_log('editor update_item pizzalog sync: ' . $plErr->getMessage());
            }

            touchSeoLastmod($pdo, rrbbCategorySection($pdo, $category_id));
            $success[] = "Producto actualizado correctamente." . $plNote;

        } elseif ($action === 'add_category') {
            $name = trim((string)($_POST['category_name'] ?? ''));
            if ($name === '') throw new Exception("El nombre de la categoría es obligatorio.");
            $maxOrd = (int)$pdo->query("SELECT COALESCE(MAX(display_order), 0) FROM categories")->fetchColumn();
            $display_order = isset($_POST['category_display_order']) && (int)$_POST['category_display_order'] > 0
                ? (int)$_POST['category_display_order']
                : ($maxOrd + 1);
            $pdo->prepare("INSERT INTO categories (name, display_order) VALUES (?, ?)")->execute([$name, $display_order]);
            touchSeoLastmod($pdo, (stripos($name, 'tienda') !== false) ? 'tienda' : 'carta');
            $success[] = "Categoría agregada correctamente.";

        } elseif ($action === 'add_category_ajax') {
            header('Content-Type: application/json; charset=utf-8');
            $name = trim((string)($_POST['category_name'] ?? ''));
            if ($name === '') {
                echo json_encode(['ok' => false, 'error' => 'El nombre de la categoría es obligatorio.']);
                exit;
            }
            $maxOrd = (int)$pdo->query("SELECT COALESCE(MAX(display_order), 0) FROM categories")->fetchColumn();
            $nextOrd = $maxOrd + 1;
            $pdo->prepare("INSERT INTO categories (name, display_order) VALUES (?, ?)")->execute([$name, $nextOrd]);
            $newId = (int)$pdo->lastInsertId();
            touchSeoLastmod($pdo, (stripos($name, 'tienda') !== false) ? 'tienda' : 'carta');
            echo json_encode([
                'ok'       => true,
                'category' => ['id' => $newId, 'name' => $name, 'display_order' => $nextOrd],
            ], JSON_UNESCAPED_UNICODE);
            exit;

        } elseif ($action === 'rename_category_ajax') {
            header('Content-Type: application/json; charset=utf-8');
            $id   = (int)($_POST['category_id'] ?? 0);
            $name = trim((string)($_POST['category_name'] ?? ''));
            if ($id <= 0 || $name === '') {
                echo json_encode(['ok' => false, 'error' => 'Datos de categoría inválidos.']);
                exit;
            }
            $pdo->prepare("UPDATE categories SET name = ? WHERE id = ?")->execute([$name, $id]);
            echo json_encode(['ok' => true, 'id' => $id, 'name' => $name], JSON_UNESCAPED_UNICODE);
            exit;

        } elseif ($action === 'delete_category_ajax') {
            header('Content-Type: application/json; charset=utf-8');
            $id          = (int)($_POST['category_id'] ?? 0);
            $confirmWith = !empty($_POST['confirm_with_items']);
            if ($id <= 0) {
                echo json_encode(['ok' => false, 'error' => 'Categoría inválida.']);
                exit;
            }
            $idStmt = $pdo->prepare("SELECT id FROM menu_items WHERE category_id = ?");
            $idStmt->execute([$id]);
            $itemIds = array_map('intval', $idStmt->fetchAll(PDO::FETCH_COLUMN));
            $count   = count($itemIds);

            if ($count > 0 && !$confirmWith) {
                echo json_encode(['ok' => false, 'needs_confirm' => true, 'count' => $count]);
                exit;
            }

            $pdo->beginTransaction();
            try {
                if ($count > 0) {
                    $ph = implode(',', array_fill(0, $count, '?'));
                    $pdo->prepare("DELETE FROM menu_item_subproducts WHERE parent_item_id IN ($ph) OR sub_item_id IN ($ph)")
                        ->execute(array_merge($itemIds, $itemIds));
                    $pdo->prepare("DELETE FROM menu_item_variants WHERE item_id IN ($ph)")
                        ->execute($itemIds);
                    $pdo->prepare("DELETE FROM menu_items WHERE category_id = ?")->execute([$id]);
                }
                $pdo->prepare("DELETE FROM categories WHERE id = ?")->execute([$id]);
                $pdo->commit();
                if ($count > 0) {
                    cleanupItemExcludedExtras($pdo, $itemIds);
                }
                echo json_encode([
                    'ok'               => true,
                    'deleted_items'    => $count,
                    'deleted_item_ids' => $itemIds,
                ]);
            } catch (Throwable $e) {
                $pdo->rollBack();
                echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
            }
            exit;

        } elseif ($action === 'update_category') {
            $id            = (int)($_POST['category_id'] ?? 0);
            $name          = trim((string)($_POST['category_name'] ?? ''));
            $display_order = (int)($_POST['category_display_order'] ?? 0);
            if ($id <= 0 || $name === '') throw new Exception("El nombre de la categoría es obligatorio.");
            $pdo->prepare("UPDATE categories SET name = ?, display_order = ? WHERE id = ?")->execute([$name, $display_order, $id]);
            $success[] = "Categoría actualizada correctamente.";

        } elseif ($action === 'delete_category') {
            $id   = (int)($_POST['category_id'] ?? 0);
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM menu_items WHERE category_id = ?");
            $stmt->execute([$id]);
            if ((int)$stmt->fetchColumn() === 0) {
                $pdo->prepare("DELETE FROM categories WHERE id = ?")->execute([$id]);
                $success[] = "Categoría eliminada correctamente.";
            } else {
                $errors[] = "No se puede eliminar una categoría con productos asociados.";
            }

        } elseif ($action === 'bulk_update_prices') {
            if (!empty($_POST['prices']) && is_array($_POST['prices'])) {
                $changedItemIds = [];
                $changedCatIds  = [];
                if (!empty($_POST['delete_ids']) && is_array($_POST['delete_ids'])) {
                    $del_meta = $pdo->prepare("SELECT category_id FROM menu_items WHERE id = ? LIMIT 1");
                    $del_sub  = $pdo->prepare("DELETE FROM menu_item_subproducts WHERE parent_item_id = ? OR sub_item_id = ?");
                    $del_var  = $pdo->prepare("DELETE FROM menu_item_variants WHERE item_id = ?");
                    $del_item = $pdo->prepare("DELETE FROM menu_items WHERE id = ?");
                    $deletedCount = 0;
                    foreach ($_POST['delete_ids'] as $del_id) {
                        $del_id = (int)$del_id;
                        if ($del_id > 0) {
                            $del_meta->execute([$del_id]);
                            $delCatId = (int)($del_meta->fetchColumn() ?: 0);
                            if ($delCatId > 0) $changedCatIds[] = $delCatId;
                            $changedItemIds[] = $del_id;
                            $del_sub->execute([$del_id, $del_id]);
                            $del_var->execute([$del_id]);
                            $del_item->execute([$del_id]);
                            unset($_POST['prices'][$del_id]);
                            $deletedCount++;
                        }
                    }
                    if ($deletedCount > 0) {
                        $success[] = "{$deletedCount} producto(s) eliminado(s) junto con sus variantes.";
                    }
                }
                $stmt      = $pdo->prepare("UPDATE menu_items SET price = ? WHERE id = ?");
                $stmtPromo = $has_compare_price_cols
                    ? $pdo->prepare("UPDATE menu_items SET price = ?, compare_at_price = ? WHERE id = ?")
                    : null;
                $cmpMap        = (isset($_POST['compare_prices']) && is_array($_POST['compare_prices'])) ? $_POST['compare_prices'] : [];
                $updated       = 0;
                $clearedOffers = 0;
                foreach ($_POST['prices'] as $item_id => $price_val) {
                    $item_id   = (int)$item_id;
                    $price_val = (float)$price_val;
                    if ($item_id <= 0 || $price_val <= 0) continue;
                    if ($stmtPromo !== null && array_key_exists($item_id, $cmpMap)) {
                        $parsedCmp = rrbbParseOptionalComparePrice($cmpMap[$item_id]);
                        $cmpVal    = $parsedCmp['valid'] ? $parsedCmp['value'] : null;
                        if ($cmpVal !== null && $cmpVal <= $price_val) {
                            $cmpVal = null;
                            $clearedOffers++;
                        }
                        $stmtPromo->execute([$price_val, $cmpVal, $item_id]);
                    } else {
                        $stmt->execute([$price_val, $item_id]);
                    }
                    $changedItemIds[] = $item_id;
                    $updated++;
                }
                if (!empty($changedItemIds)) {
                    try {
                        rrbbSyncCombosAffectedByItemsToPizzalog(
                            $pdo,
                            $config ?? null,
                            array_values(array_unique($changedItemIds)),
                            true,
                            array_values(array_unique($changedCatIds))
                        );
                    } catch (Throwable $plErr) {
                        error_log('editor bulk_update_prices pizzalog combos sync: ' . $plErr->getMessage());
                    }
                }
                $msg = "Precios actualizados correctamente ({$updated} productos).";
                if ($clearedOffers > 0) {
                    $msg .= " Se quitaron {$clearedOffers} oferta(s) porque el precio de venta igualó o superó al precio tachado.";
                }
                $success[] = $msg;
            } else {
                $errors[] = "No se recibieron precios para actualizar.";
            }

        } elseif ($action === 'toggle_visibility') {
            header('Content-Type: application/json; charset=utf-8');
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) { echo json_encode(['ok' => false, 'error' => 'ID inválido']); exit; }
            $pdo->prepare("UPDATE menu_items SET is_visible = NOT is_visible WHERE id = ?")->execute([$id]);
            $stVis = $pdo->prepare("SELECT is_visible, category_id, is_weekly_special FROM menu_items WHERE id = ?");
            $stVis->execute([$id]);
            $visRow = $stVis->fetch(PDO::FETCH_ASSOC) ?: [];
            $newVisible = !empty($visRow['is_visible']);
            $visCatId   = (int)($visRow['category_id'] ?? 0);
            $visWeekly  = !empty($visRow['is_weekly_special']);
            try {
                rrbbSetPizzalogAvailability($pdo, $config ?? null, $id, $newVisible);
                rrbbSyncCombosAffectedByItemsToPizzalog(
                    $pdo,
                    $config ?? null,
                    [$id],
                    $visWeekly,
                    $visCatId > 0 ? [$visCatId] : []
                );
            } catch (Throwable $plErr) {
                error_log('editor toggle_visibility pizzalog sync: ' . $plErr->getMessage());
            }
            touchSeoLastmod($pdo, rrbbItemSection($pdo, $id));
            echo json_encode(['ok' => true, 'is_visible' => $newVisible]);
            exit;

        } elseif ($action === 'reorder_items' || $action === 'update_order') {
            header('Content-Type: application/json; charset=utf-8');
            $rawOrder = $_POST['order'] ?? '[]';
            $order = is_array($rawOrder) ? $rawOrder : json_decode((string)$rawOrder, true);
            if (!is_array($order) || empty($order)) {
                echo json_encode(['ok' => false, 'error' => 'Datos inválidos']);
                exit;
            }
            $stmt = $pdo->prepare("UPDATE menu_items SET display_order = ? WHERE id = ?");
            $pdo->beginTransaction();
            try {
                foreach (array_values($order) as $idx => $itemId) {
                    $stmt->execute([$idx + 1, (int)$itemId]);
                }
                $pdo->commit();
                echo json_encode(['ok' => true]);
            } catch (Throwable $e) {
                $pdo->rollBack();
                echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
            }
            exit;

        } elseif ($action === 'reorder_categories') {
            header('Content-Type: application/json; charset=utf-8');
            $order = json_decode((string)($_POST['order'] ?? '[]'), true);
            if (!is_array($order) || empty($order)) {
                echo json_encode(['ok' => false, 'error' => 'Datos inválidos']);
                exit;
            }
            $stmt = $pdo->prepare("UPDATE categories SET display_order = ? WHERE id = ?");
            $pdo->beginTransaction();
            try {
                foreach (array_values($order) as $idx => $catId) {
                    $stmt->execute([$idx + 1, (int)$catId]);
                }
                $pdo->commit();
                echo json_encode(['ok' => true]);
            } catch (Throwable $e) {
                $pdo->rollBack();
                echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
            }
            exit;

        } elseif ($action === 'update_payments_and_store') {
            $alias   = trim((string)($_POST['transfer_alias']  ?? ''));
            $holder  = trim((string)($_POST['transfer_holder'] ?? ''));
            $rawShip = str_replace(',', '.', trim((string)($_POST['store_shipping_cost'] ?? '0')));
            if ($rawShip === '') $rawShip = '0';

            if ($alias === '' || $holder === '') {
                throw new Exception("El alias y el titular de transferencia no pueden quedar vacíos.");
            }
            if (!is_numeric($rawShip) || (float)$rawShip < 0) {
                throw new Exception("El costo de envío de Tienda debe ser 0 o un monto positivo.");
            }

            $a         = substr($alias,  0, 190);
            $h         = substr($holder, 0, 190);
            $shipClean = (string)round((float)$rawShip, 2);

            $up = $pdo->prepare("
                INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE setting_value = ?
            ");
            $up->execute(['transfer_alias',      $a,         $a]);
            $up->execute(['transfer_holder',     $h,         $h]);
            $up->execute(['store_shipping_cost', $shipClean, $shipClean]);
            touchSeoLastmod($pdo, 'tienda');
            $success[] = "Datos de transferencia y configuración de Tienda actualizados.";

        } elseif ($action === 'update_transfer_settings') {
            $alias  = trim((string)($_POST['transfer_alias']  ?? ''));
            $holder = trim((string)($_POST['transfer_holder'] ?? ''));
            if ($alias === '' || $holder === '') {
                $errors[] = "El alias y el titular no pueden quedar vacíos.";
            } else {
                $up = $pdo->prepare("
                    INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE setting_value = ?
                ");
                $a = substr($alias,  0, 190);
                $h = substr($holder, 0, 190);
                $up->execute(['transfer_alias',  $a, $a]);
                $up->execute(['transfer_holder', $h, $h]);
                $success[] = "Datos de transferencia actualizados.";
            }

        } elseif ($action === 'update_tracking_settings') {
            $gtmId   = strtoupper(trim((string)($_POST['gtm_id'] ?? '')));
            $pixelId = trim((string)($_POST['meta_pixel_id'] ?? ''));
            $ga4Id   = strtoupper(trim((string)($_POST['ga4_id'] ?? '')));

            if ($gtmId !== '' && !preg_match('/^GTM-[A-Z0-9]+$/', $gtmId)) {
                throw new Exception("El ID de Google Tag Manager debe tener formato GTM-XXXXXXX (o quedar vacío).");
            }
            if ($pixelId !== '' && !preg_match('/^\d{8,24}$/', $pixelId)) {
                throw new Exception("El ID del Pixel de Meta debe contener solo números (ej. 313442609878673).");
            }
            if ($ga4Id !== '' && !preg_match('/^G-[A-Z0-9]+$/', $ga4Id)) {
                throw new Exception("El ID de Google Analytics 4 debe tener formato G-XXXXXXXXXX (o quedar vacío si ya se carga vía GTM).");
            }

            $up = $pdo->prepare("
                INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE setting_value = ?
            ");
            $up->execute(['gtm_id',        $gtmId,   $gtmId]);
            $up->execute(['meta_pixel_id', $pixelId, $pixelId]);
            $up->execute(['ga4_id',        $ga4Id,   $ga4Id]);
            $success[] = "Configuración de Meta Pixel y Google Analytics actualizada.";

        } elseif ($action === 'update_store_settings') {
            $rawShip = str_replace(',', '.', trim((string)($_POST['store_shipping_cost'] ?? '0')));
            if ($rawShip === '') $rawShip = '0';
            if (!is_numeric($rawShip) || (float)$rawShip < 0) {
                throw new Exception("El costo de envío debe ser 0 o un monto positivo.");
            }
            $shipClean = (string)round((float)$rawShip, 2);
            $up = $pdo->prepare("
                INSERT INTO site_settings (setting_key, setting_value) VALUES ('store_shipping_cost', ?)
                ON DUPLICATE KEY UPDATE setting_value = ?
            ");
            $up->execute([$shipClean, $shipClean]);
            $success[] = "Configuración de envío de Tienda actualizada.";

        } elseif ($action === 'update_shipping_settings') {
            $prevSettings = rrbbGetShippingSettings($pdo);

            $originAddr = substr(trim((string)($_POST['shipping_origin_address'] ?? '')), 0, 250);
            if ($originAddr === '') {
                $originAddr = '27 de Abril 798, Alberdi, Córdoba, Argentina';
            }
            $originLatRaw = str_replace(',', '.', trim((string)($_POST['shipping_origin_lat'] ?? '-31.413920')));
            $originLngRaw = str_replace(',', '.', trim((string)($_POST['shipping_origin_lng'] ?? '-64.197666')));
            if (!is_numeric($originLatRaw) || (float)$originLatRaw < -90 || (float)$originLatRaw > 90) {
                throw new Exception("La latitud de origen debe ser un número válido (ej. -31.413920).");
            }
            if (!is_numeric($originLngRaw) || (float)$originLngRaw < -180 || (float)$originLngRaw > 180) {
                throw new Exception("La longitud de origen debe ser un número válido (ej. -64.197666).");
            }
            $originLat = number_format((float)$originLatRaw, 6, '.', '');
            $originLng = number_format((float)$originLngRaw, 6, '.', '');

            $cityBias = substr(trim((string)($_POST['shipping_city_bias'] ?? 'Córdoba, Argentina')), 0, 120);
            if ($cityBias === '') $cityBias = 'Córdoba, Argentina';

            $travelMode = trim((string)($_POST['shipping_travel_mode'] ?? 'DRIVE'));
            if (!in_array($travelMode, ['DRIVE', 'TWO_WHEELER'], true)) {
                $travelMode = 'DRIVE';
            }
            $applyTienda = !empty($_POST['shipping_apply_tienda']) ? '1' : '0';
            $applyCarta  = !empty($_POST['shipping_apply_carta'])  ? '1' : '0';

            $kmList    = is_array($_POST['rate_max_km'] ?? null) ? $_POST['rate_max_km'] : [];
            $priceList = is_array($_POST['rate_price']  ?? null) ? $_POST['rate_price']  : [];
            $labelList = is_array($_POST['rate_label']  ?? null) ? $_POST['rate_label']  : [];

            $tiers = [];
            $seenKm = [];
            $rowCount = max(count($kmList), count($priceList), count($labelList));
            for ($i = 0; $i < $rowCount; $i++) {
                $rawKm    = str_replace(',', '.', trim((string)($kmList[$i] ?? '')));
                $rawPrice = str_replace(',', '.', trim((string)($priceList[$i] ?? '')));
                $rawLabel = substr(trim((string)($labelList[$i] ?? '')), 0, 100);
                if ($rawKm === '' && $rawPrice === '' && $rawLabel === '') continue;

                if (!is_numeric($rawKm) || (float)$rawKm <= 0) {
                    throw new Exception("Cada tramo de la tabla de cadetes debe tener una distancia (km) mayor a 0.");
                }
                if ($rawPrice === '' || !is_numeric($rawPrice) || (float)$rawPrice < 0) {
                    throw new Exception("Cada tramo de la tabla de cadetes debe tener un costo en pesos mayor o igual a 0.");
                }
                $kmVal    = round((float)$rawKm, 2);
                $priceVal = round((float)$rawPrice, 2);
                $kmKey    = number_format($kmVal, 2, '.', '');
                if (isset($seenKm[$kmKey])) {
                    throw new Exception("Hay dos tramos repetidos con el mismo límite ({$kmVal} km). Dejá un solo valor por distancia.");
                }
                $seenKm[$kmKey] = true;
                $tiers[] = ['max_km' => $kmVal, 'price' => $priceVal, 'label' => $rawLabel];
            }
            usort($tiers, static fn(array $a, array $b): int => $a['max_km'] <=> $b['max_km']);

            $pdo->beginTransaction();
            try {
                $pdo->exec("DELETE FROM shipping_rates");
                if (!empty($tiers)) {
                    $insTier = $pdo->prepare("INSERT INTO shipping_rates (max_km, price, label) VALUES (?, ?, ?)");
                    foreach ($tiers as $t) {
                        $insTier->execute([$t['max_km'], $t['price'], $t['label'] !== '' ? $t['label'] : null]);
                    }
                }

                $up = $pdo->prepare("
                    INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE setting_value = ?
                ");
                $pairs = [
                    'shipping_origin_address' => $originAddr,
                    'shipping_origin_lat'     => $originLat,
                    'shipping_origin_lng'     => $originLng,
                    'shipping_city_bias'      => $cityBias,
                    'shipping_travel_mode'    => $travelMode,
                    'shipping_apply_tienda'   => $applyTienda,
                    'shipping_apply_carta'    => $applyCarta,
                ];
                foreach ($pairs as $k => $v) {
                    $up->execute([$k, $v, $v]);
                }

                $originChanged = (
                    abs((float)$originLat - (float)$prevSettings['origin_lat']) > 0.00001
                    || abs((float)$originLng - (float)$prevSettings['origin_lng']) > 0.00001
                    || $travelMode !== $prevSettings['travel_mode']
                );
                if ($originChanged) {
                    $pdo->exec("DELETE FROM shipping_quote_cache");
                }

                $pdo->commit();
                $success[] = "Tabla de costos de cadetes (" . count($tiers) . " tramos) y configuración de envíos guardadas.";
            } catch (Throwable $txErr) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw new Exception("Error al guardar tabla de envíos: " . $txErr->getMessage());
            }

        } elseif ($action === 'clear_shipping_cache') {
            $pdo->exec("DELETE FROM shipping_quote_cache");
            $success[] = "Caché de direcciones de Google Maps limpiada.";

        } elseif ($action === 'cleanup_orphan_records') {
            if (empty($_POST['confirm_orphan_cleanup'])) {
                throw new Exception("Marcá la casilla de confirmación antes de ejecutar la limpieza.");
            }
            $adminIdentity = rrbbResolveCurrentAdminIdentity($pdo, $_SESSION);
            $phrase        = (string)($_POST['confirm_phrase'] ?? '');
            $previewToken  = (string)($_POST['preview_token'] ?? '');
            $cleanRes      = rrbbExecuteOrphanCleanup($pdo, $adminIdentity, $phrase, $previewToken);
            if ($cleanRes['total_deleted'] === 0) {
                $success[] = "No había registros huérfanos pendientes para eliminar.";
            } else {
                $success[] = sprintf(
                    "Limpieza completada por %s: %d variante(s) y %d subproducto(s) huérfanos eliminados.",
                    $adminIdentity['admin_username'],
                    $cleanRes['deleted_variants'],
                    $cleanRes['deleted_subproducts']
                );
            }

        } elseif ($action === 'deploy_from_github') {
            if (empty($_POST['confirm_deploy'])) {
                throw new Exception("Marcá la casilla de confirmación antes de publicar cambios a producción.");
            }
            $deployAdmin = rrbbAuthorizeDeployAdmin($pdo, $_SESSION, isset($config) && is_array($config) ? $config : null);
            $cleanObs    = !empty($_POST['clean_obsolete']);
            $forceAll    = !empty($_POST['force_all']);
            $res         = rrbbExecuteDeploy($pdo, $deployAdmin, $cleanObs, $forceAll);
            $msgParts = ["¡Publicación completada por {$deployAdmin['admin_username']}! {$res['copied']} archivo(s) sincronizados (snapshot {$res['backup_id']})"];
            if ($res['deleted'] > 0) {
                $msgParts[] = "{$res['deleted']} archivo(s) obsoleto(s) eliminado(s)";
            }
            $success[] = implode(' · ', $msgParts) . ". Tus fotos (/Uploads), config.php y demás subcarpetas no fueron tocadas.";

        } elseif ($action === 'rollback_deploy') {
            if (empty($_POST['confirm_rollback'])) {
                throw new Exception("Marcá la casilla de confirmación antes de ejecutar un rollback.");
            }
            $deployAdmin = rrbbAuthorizeDeployAdmin($pdo, $_SESSION, isset($config) && is_array($config) ? $config : null);
            $backupId    = trim((string)($_POST['backup_id'] ?? ''));
            $rbRes       = rrbbExecuteDeployRollback($pdo, $deployAdmin, $backupId);
            $success[]   = sprintf(
                "Rollback completado por %s hacia %s: %d archivo(s) restaurado(s) y %d archivo(s) nuevo(s) removido(s).",
                $deployAdmin['admin_username'],
                $rbRes['backup_id'],
                $rbRes['restored'],
                $rbRes['removed']
            );
        } elseif ($action === 'upload_home_media') {
            header('Content-Type: application/json; charset=utf-8');
            try {
                if (empty($_FILES['file'])) {
                    throw new Exception('No se recibió ningún archivo.');
                }
                $kind  = (string)($_POST['media_kind'] ?? 'image');
                $label = (string)($_POST['media_label'] ?? 'home');
                if ($kind === 'video') {
                    $res = uploadHomeVideoSecure($_FILES['file']);
                } else {
                    $res = uploadHomeImageSecure($_FILES['file'], $label, $kind === 'logo');
                }
                echo json_encode(['ok' => true] + $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } catch (Throwable $upErr) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => $upErr->getMessage()], JSON_UNESCAPED_UNICODE);
            }
            exit;
        } elseif ($action === 'save_home_config') {
            $existingHome = rrbbGetHomeConfig($pdo);
            $mergedHome   = rrbbMergeHomeConfigFromPost($existingHome, $_POST, $pdo);
            $savedHome    = rrbbSaveHomeConfig($pdo, $mergedHome);
            if (json_encode($existingHome) !== json_encode($savedHome)) {
                touchSeoLastmod($pdo, 'home');
            }
            $success[] = 'Cambios del Home guardados correctamente. Abrí el Home para verlos en vivo.';
        } elseif ($action === 'reset_home_config') {
            rrbbResetHomeConfig($pdo);
            touchSeoLastmod($pdo, 'home');
            $success[] = 'Se restauraron todos los textos, fotos, video y orden del Home a los valores originales.';
        }
    } catch (Throwable $e) {
        error_log('editor.php error: ' . $e->getMessage());
        if (!empty($_POST['ajax_csv'])) {
            while (ob_get_level() > 0) { @ob_end_clean(); }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Error al generar el CSV: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $errors[] = $e->getMessage();
    }
}

// ── Sembrar categoría 'Extras' solo si todavía no existe en absoluto ─────────
try {
    $stmtExt = $pdo->query("SELECT id FROM categories WHERE LOWER(TRIM(name)) = 'extras' LIMIT 1");
    if (!$stmtExt->fetchColumn()) {
        $maxOrder = (int)$pdo->query("SELECT COALESCE(MAX(display_order), 0) FROM categories")->fetchColumn();
        $insCat   = $pdo->prepare("INSERT INTO categories (name, display_order) VALUES ('Extras', ?)");
        $insCat->execute([$maxOrder + 1]);
        $catId = (int)$pdo->lastInsertId();
        $insItem = $pdo->prepare("
            INSERT INTO menu_items (name, price, category_id, is_visible, display_order, description)
            VALUES (?, ?, ?, 1, ?, 'Extra para sumar a tu pizza')
        ");
        $insItem->execute(['Stracciatella',   5000.00, $catId, 1]);
        $insItem->execute(['Anchoas',         3000.00, $catId, 2]);
        $insItem->execute(['Dip aceite oliva', 1500.00, $catId, 3]);
    }
} catch (Throwable $e) {
    error_log("Extras seed check: " . $e->getMessage());
}

// ── Consultas de lectura para renderizar el editor ──────────────────────────
$categories = $pdo->query("SELECT * FROM categories ORDER BY display_order")->fetchAll(PDO::FETCH_ASSOC);

$archived_item_ids        = getArchivedItemIds($pdo);
$editor_available_extras  = getAvailableExtrasForEditor($pdo);
$item_excluded_extras_map = getItemExcludedExtrasMap($pdo);
$editor_extras_by_id      = [];
foreach ($editor_available_extras as $__exRow) {
    $editor_extras_by_id[(int)$__exRow['id']] = (string)$__exRow['name'];
}

$menu_items_by_category     = [];
$archived_items_by_category = [];
$archived_items_count       = 0;
$menu_items = $pdo->query("
    SELECT mi.*, c.name AS category_name
    FROM menu_items mi
    JOIN categories c ON mi.category_id = c.id
    ORDER BY c.display_order, mi.display_order
")->fetchAll(PDO::FETCH_ASSOC);
foreach ($menu_items as &$itemRef) {
    $iid = (int)$itemRef['id'];
    $isArch = !empty($archived_item_ids[$iid]);
    $itemRef['is_archived'] = $isArch ? 1 : 0;
    if ($isArch) {
        $archived_items_by_category[$itemRef['category_id']][] = $itemRef;
        $archived_items_count++;
    } else {
        $menu_items_by_category[$itemRef['category_id']][] = $itemRef;
    }
}
unset($itemRef);

$variants = [];
if (!empty($menu_items)) {
    $ids = array_column($menu_items, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("
        SELECT *
        FROM menu_item_variants
        WHERE item_id IN ($placeholders)
        ORDER BY item_id, display_order, id
    ");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $variants[$row['item_id']][] = $row;
    }
}

$business_hours = $pdo->query("
    SELECT * FROM business_hours
    ORDER BY FIELD(day_of_week, 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'), start_time
")->fetchAll(PDO::FETCH_ASSOC);

$transfer_alias      = getSetting($pdo, 'transfer_alias',      'RRBBPIZZA');
$transfer_holder     = getSetting($pdo, 'transfer_holder',     'Ezequiel Urquidi');
$gtm_id              = getSetting($pdo, 'gtm_id',              'GTM-5JWLLKC7');
$meta_pixel_id       = getSetting($pdo, 'meta_pixel_id',       '313442609878673');
$ga4_id              = getSetting($pdo, 'ga4_id',              '');
$store_shipping_cost = getSetting($pdo, 'store_shipping_cost', '0');

$deploy_status = inspectDeployStatus();

$mp_cfg              = rrbbGetMpConfig(isset($config) && is_array($config) ? $config : null);
$mp_token_configured = $mp_cfg['is_ready'];
$mp_is_sandbox       = $mp_cfg['is_sandbox'];
$mp_token_preview    = $mp_cfg['has_token']      ? (substr($mp_cfg['access_token'], 0, 12) . '••••••••') : '';
$mp_pubkey_preview   = $mp_cfg['has_public_key'] ? (substr($mp_cfg['public_key'],   0, 12) . '••••••••') : '';

$deepseek_cfg  = rrbbGetDeepSeekConfig(isset($config) && is_array($config) ? $config : null);
$pizzalog_cfg       = rrbbGetPizzalogConfig(isset($config) && is_array($config) ? $config : null);
$pizzalog_map       = rrbbPizzalogGetProductMap($pdo);
$pizzalog_combo_map = rrbbPizzalogGetComboMap($pdo);
$ing_cache_cnt = count(rrbbLoadIngredientCache($pdo));

$weekly_pizza_meta = rrbbGetWeeklyPizzaMeta($pdo);
$archive_filter_vocab = rrbbCollectArchiveFilterVocabulary($pdo);
$item_filter_ingredients_map = [];
foreach (glob(__DIR__ . '/data/pizzas_semana_*.json') ?: [] as $__jfMap) {
    $__jdMap = json_decode((string)@file_get_contents($__jfMap), true);
    foreach (($__jdMap['pizzas_de_la_semana'] ?? []) as $__jpMap) {
        if (!is_array($__jpMap)) continue;
        $__jpDbId = (int)($__jpMap['db_id'] ?? 0);
        if ($__jpDbId > 0 && is_array($__jpMap['ingredientes_filtro'] ?? null)) {
            $item_filter_ingredients_map[(string)$__jpDbId] = array_values($__jpMap['ingredientes_filtro']);
        }
    }
}
foreach ($weekly_pizza_meta as $__mIdStr => $__mInfo) {
    if (!is_array($__mInfo) || !is_array($__mInfo['ingredientes_filtro'] ?? null)) continue;
    $item_filter_ingredients_map[(string)$__mIdStr] = array_values($__mInfo['ingredientes_filtro']);
}
$archived_flat     = [];
foreach ($archived_items_by_category as $__arr) {
    foreach ($__arr as $__row) $archived_flat[] = $__row;
}
$inferred_weekly_weeks      = !empty($archived_flat) ? rrbbInferWeeklyPizzaWeeksFromOrders($pdo, $archived_flat) : [];
$weekly_export_archived_cnt = 0;
$weekly_export_active_cnt   = 0;
foreach ($menu_items as $__miRow) {
    $__miId   = (int)$__miRow['id'];
    $__miArch = !empty($archived_item_ids[$__miId]);
    if ($__miArch) {
        if (rrbbIsWeeklyPizzaCandidate($__miRow, $weekly_pizza_meta, true)) {
            $weekly_export_archived_cnt++;
        }
    } else {
        $__wtxt = mb_strtolower(trim((string)($__miRow['weekly_special_text'] ?? '')), 'UTF-8');
        if (!empty($__miRow['is_weekly_special']) && strpos($__wtxt, 'semana') !== false) {
            $weekly_export_active_cnt++;
        }
    }
}

$gmaps_api_key        = rrbbGetGoogleMapsApiKey(isset($config) && is_array($config) ? $config : null);
$gmaps_key_configured = ($gmaps_api_key !== '');
$gmaps_key_preview    = $gmaps_key_configured ? (substr($gmaps_api_key, 0, 10) . '••••••••') : '';
$shipping_settings    = rrbbGetShippingSettings($pdo);
$shipping_rates       = rrbbGetShippingRates($pdo);
$shipping_cache_count = 0;
try {
    $chkCache = $pdo->query("SHOW TABLES LIKE 'shipping_quote_cache'")->fetchColumn();
    if ($chkCache) {
        $shipping_cache_count = (int)$pdo->query("SELECT COUNT(*) FROM shipping_quote_cache")->fetchColumn();
    }
} catch (Throwable $e) {
    $shipping_cache_count = 0;
}

$store_orders = [];
try {
    $chkSo = $pdo->query("SHOW TABLES LIKE 'store_orders'")->fetchColumn();
    if ($chkSo) {
        $store_orders = $pdo->query("SELECT * FROM store_orders ORDER BY created_at DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    $store_orders = [];
}

$days_of_week = [
    'Lunes'     => 'L',
    'Martes'    => 'M',
    'Miércoles' => 'X',
    'Jueves'    => 'J',
    'Viernes'   => 'V',
    'Sábado'    => 'S',
    'Domingo'   => 'D',
];

$__raw_tab = (string)($_GET['tab'] ?? $_POST['active_tab'] ?? 'carta');
$active_editor_tab = in_array($__raw_tab, ['carta', 'combos', 'ajustes', 'home', 'semanales'], true) ? $__raw_tab : 'carta';
$combos_cfg            = null;
$combos_admin_resolved = [];
$combos_gen_ctx        = null;
if ($active_editor_tab === 'combos') {
    $tzCbaCombo  = new DateTimeZone('America/Argentina/Cordoba');
    $nowCbaCombo = new DateTimeImmutable('now', $tzCbaCombo);
    $dayMapCombo = [
        'Monday' => 'Lunes', 'Tuesday' => 'Martes', 'Wednesday' => 'Miércoles',
        'Thursday' => 'Jueves', 'Friday' => 'Viernes', 'Saturday' => 'Sábado', 'Sunday' => 'Domingo',
    ];
    $comboDayEs  = $dayMapCombo[$nowCbaCombo->format('l')] ?? 'Lunes';
    $comboTime   = $nowCbaCombo->format('H:i:s');
    $combos_cfg  = rrbbGetCombosConfig($pdo);
    $combos_gen_ctx = rrbbBuildComboGenerationContext($pdo);
    $snapCombo   = rrbbLoadCartaCatalogSnapshot($pdo, $comboDayEs, $comboTime);
    $combos_admin_resolved = rrbbResolveActiveCartaCombos(
        $pdo,
        $snapCombo['categories'],
        $snapCombo['items_by_cat'],
        $snapCombo['variants_by_item'],
        $comboDayEs,
        $comboTime,
        true
    );
}
$home_cfg          = rrbbGetHomeConfig($pdo);
$home_media_lib    = ($active_editor_tab === 'home') ? rrbbListHomeMediaLibrary() : ['images' => [], 'videos' => []];
$home_weekly_catalog = ($active_editor_tab === 'home') ? rrbbArchivoLoadCatalog($pdo) : ['pizzas' => [], 'years' => []];
$orphan_diag       = ($active_editor_tab === 'ajustes') ? rrbbDiagnoseOrphanMenuRecords($pdo) : null;
$maintenance_audit_log = ($active_editor_tab === 'ajustes') ? rrbbGetMaintenanceAuditLog($pdo) : [];
$deploy_backups    = ($active_editor_tab === 'ajustes') ? rrbbListDeployBackups() : [];
$deploy_audit_log  = ($active_editor_tab === 'ajustes') ? rrbbGetDeployAuditLog($pdo) : [];
$weekly_veg_overrides = ($active_editor_tab === 'carta')
    ? rrbbLoadWeeklyVegetarianOverrides(__DIR__ . '/data')
    : ['by_id' => [], 'by_name' => []];
$evalCardVeg = static function (array $it, string $catName, bool $isArch) use ($weekly_pizza_meta, $weekly_veg_overrides): bool {
    $isPizza = rrbbIsPizzaCategoryName($catName)
        || rrbbIsWeeklyPizzaCandidate($it, $weekly_pizza_meta, $isArch);
    if (!$isPizza) {
        return false;
    }
    $iid    = (int)($it['id'] ?? 0);
    $manual = null;
    if ($iid > 0 && array_key_exists($iid, $weekly_veg_overrides['by_id'])) {
        $manual = $weekly_veg_overrides['by_id'][$iid];
    } else {
        $nk = rrbbArchivoNormName((string)($it['name'] ?? ''));
        if ($nk !== '' && array_key_exists($nk, $weekly_veg_overrides['by_name'])) {
            $manual = $weekly_veg_overrides['by_name'][$nk];
        }
    }
    $res = rrbbClassifyPizzaVegetarian([], [], (string)($it['description'] ?? ''), (string)($it['name'] ?? ''), $manual);
    return !empty($res['is_vegetarian']);
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Editor de Menú - Pizzería Arrabbiata</title>
    <link rel="icon" type="image/png" href="/favicon.png"/>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.css">
    <script src="https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.js"></script>
    <style>
        #crop-modal {
            display: none; position: fixed; inset: 0;
            background: rgba(0,0,0,0.75); z-index: 2000;
            justify-content: center; align-items: center;
        }
        #crop-modal.open { display: flex; }
        #crop-modal-inner {
            background: #fff; border-radius: 12px; padding: 20px;
            max-width: 520px; width: 94%; display: flex; flex-direction: column; gap: 14px;
        }
        #crop-modal-inner h4 {
            margin: 0; font-family: 'Alberdini', 'Alberdi', serif;
            font-size: 1.4rem; color: var(--rojo, #CC1414);
        }
        #crop-container { width: 100%; max-height: 380px; overflow: hidden; background: #111; border-radius: 8px; }
        #crop-container img { display: block; max-width: 100%; }
        #crop-modal-actions { display: flex; gap: 10px; justify-content: flex-end; }
        #crop-modal-actions button {
            padding: 9px 22px; border-radius: 25px; border: none;
            cursor: pointer; font-weight: 600; font-size: 0.95rem;
        }
        #btn-crop-confirm { background: #CC1414; color: #fff; }
        #btn-crop-cancel  { background: #ddd; color: #333; }
        #btn-crop-confirm:hover { background: #D73828; }
        #btn-crop-cancel:hover  { background: #bbb; }
        .crop-preview-thumb {
            width: 60px; height: 60px; object-fit: cover; border-radius: 6px;
            border: 2px solid #cc0000; display: inline-block; vertical-align: middle; margin-left: 8px;
        }

        @font-face {
            font-family: 'Alberdini';
            src: url('rrbb.woff2') format('woff2'), url('rrbb.woff') format('woff');
            font-weight: normal; font-style: normal;
        }
        @font-face {
            font-family: 'Alberdi';
            src: url('dk.woff2') format('woff2'), url('dk.woff') format('woff');
            font-weight: normal; font-style: normal;
        }
        @import url('https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,500;0,9..40,700&display=swap');

        :root {
            --ocre: #D4B483; --ocre-d: #B8955A; --azul-elec: #1A5FBF;
            --azul-barra: #2F7BD6; --azul-barra-d: #1A5FAA;
            --rojo: #CC1414; --rojo-d: #A50E0E; --rojo-f: #D73828;
            --blanco: #F8F6F2; --crema: #F0E6D0; --marron: #2b1a0a;
            --amarillo: #FDB740; --verde-wa: #25D366; --verde-wa-d: #128C7E;
            --radius: 10px;
            --font-display: 'Alberdini', 'DM Serif Display', serif;
            --font-body: 'DM Sans', Arial, sans-serif;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        html { scroll-behavior: smooth; overflow-x: hidden; }
        body {
            overflow-x: hidden; background: var(--crema);
            font-family: var(--font-body); color: var(--marron);
            -webkit-font-smoothing: antialiased;
        }

        .nav-menu {
            position: fixed; top: 20px; left: 50%; transform: translateX(-50%);
            z-index: 10000; background: var(--ocre); border: 3px solid var(--azul-elec);
            border-radius: 4px; padding: 8px 22px; box-shadow: 4px 4px 0 var(--azul-elec);
            display: inline-block; transition: all .2s ease;
        }
        .nav-menu ul { list-style: none; display: flex; gap: 4px; margin: 0; }
        .nav-menu a {
            text-decoration: none; color: var(--marron); font-family: var(--font-display);
            font-size: 21px; padding: 6px 14px; border-radius: 2px; letter-spacing: .03em; transition: all .2s ease;
        }
        .nav-menu a:hover { background: var(--rojo); color: #fff; transform: translateY(-1px); }

        .section {
            width: 100%; padding: 110px 20px 40px;
            background: repeating-linear-gradient(45deg, var(--ocre) 0 22px, var(--ocre-d) 22px 44px);
            min-height: 100vh;
        }
        .editor-container {
            max-width: 880px; margin: 0 auto; background: var(--blanco);
            border: 3px solid var(--azul-elec); border-radius: var(--radius);
            padding: 34px 30px; box-shadow: 6px 6px 0 var(--azul-elec);
        }
        .editor-container h2 {
            text-align: center; font-size: 2.6rem; margin-bottom: 28px;
            color: var(--rojo); font-family: var(--font-display); font-weight: normal;
            letter-spacing: .02em; text-shadow: 2px 2px 0 var(--ocre);
        }

        details {
            margin-bottom: 20px; background: var(--crema);
            border: 2px solid var(--azul-elec); border-radius: var(--radius);
            box-shadow: 3px 3px 0 var(--azul-barra); overflow: hidden;
        }
        details summary {
            padding: 15px 18px; font-size: 1.35rem; color: var(--marron);
            font-family: var(--font-display); cursor: pointer;
            border-bottom: 2px solid var(--azul-elec); text-transform: uppercase;
            letter-spacing: 1px; list-style: none;
        }
        details summary::-webkit-details-marker { display: none; }
        details summary:hover, details[open] summary { background-color: var(--rojo); color: #fff; }

        .editor-form { padding: 20px; display: flex; flex-direction: column; gap: 10px; }
        .editor-form input:not([type="url"]):not([type="file"]):not([type="checkbox"]),
        .editor-form select,
        .modal-form input:not([type="url"]):not([type="file"]):not([type="checkbox"]),
        .modal-form select {
            width: 100%; max-width: 340px; padding: 10px 14px; margin: 6px 0;
            border: 2px solid var(--ocre-d); border-radius: 6px; font-size: 15px;
            font-family: var(--font-body); color: var(--marron); background: #fff;
        }
        .editor-form textarea, .editor-form input[type="url"],
        .modal-form textarea, .modal-form input[type="url"] {
            width: 100%; max-width: 560px; padding: 10px 14px; margin: 6px 0;
            border: 2px solid var(--ocre-d); border-radius: 6px; font-size: 15px;
            font-family: var(--font-body); color: var(--marron); background: #fff;
        }
        .editor-form input:focus, .editor-form select:focus, .editor-form textarea:focus,
        .modal-form input:focus, .modal-form select:focus, .modal-form textarea:focus {
            border-color: var(--azul-elec); outline: none; box-shadow: 0 0 0 3px rgba(26, 95, 191, 0.18);
        }
        .editor-form label, .modal-form label {
            font-size: 0.95rem; color: var(--marron); font-weight: 700; margin: 6px 0 2px; display: inline-block;
        }
        .editor-form p.note, .modal-form p.note { font-size: 0.88rem; color: #6b5a45; margin: 4px 0; line-height: 1.4; }

        .toggle-group { display: flex; gap: 20px; align-items: flex-start; flex-wrap: wrap; margin: 10px 0; }
        .toggle-inputs { display: flex; flex-direction: column; gap: 6px; }
        .days-selector, .toggle-selector { display: flex; gap: 10px; flex-wrap: wrap; }
        .day-toggle, .option-toggle {
            width: 40px; height: 40px; border-radius: 50%;
            background-color: var(--crema); color: var(--marron);
            display: flex; align-items: center; justify-content: center;
            font-size: 15px; font-weight: 700; cursor: pointer; user-select: none;
            transition: all 0.18s ease; border: 2px solid var(--ocre-d);
        }
        .day-toggle.active, .option-toggle.active { background-color: var(--rojo); color: #fff; border-color: var(--rojo-d); }
        .day-toggle:hover, .option-toggle:hover { background-color: var(--rojo-f); color: #fff; border-color: var(--rojo-d); }

        .editor-form button, .modal-form button {
            background: var(--rojo); color: #fff; border: 2px solid var(--rojo-d);
            padding: 10px 22px; border-radius: 6px; cursor: pointer;
            font-size: 15px; font-weight: 700; font-family: var(--font-body);
            align-self: flex-start; box-shadow: 3px 3px 0 var(--rojo-d); transition: all 0.15s ease;
        }
        .editor-form button:hover, .modal-form button:hover {
            background: var(--rojo-f); transform: translate(-1px, -1px); box-shadow: 4px 4px 0 var(--rojo-d);
        }

        .item-grid {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
            gap: 16px; padding: 20px;
        }
        .item-card {
            background: #fff; border: 2px solid var(--azul-elec); border-radius: var(--radius);
            overflow: hidden; box-shadow: 3px 3px 0 var(--azul-barra);
            transition: transform 0.15s ease, box-shadow 0.15s ease;
            cursor: pointer; position: relative; display: flex; flex-direction: column;
        }
        .item-card:focus-visible {
            outline: 3px solid var(--rojo); outline-offset: 3px;
        }
        .item-card .item-card-edit-hint {
            display: block; margin: auto 8px 9px; padding: 6px 8px;
            border-radius: 5px; background: #eef4ff; color: var(--azul-elec);
            font-size: .76rem; font-weight: 700; text-align: center;
        }
        .edit-cat-toolbar {
            display: flex; flex-wrap: wrap; gap: 8px; align-items: center;
            padding: 12px 20px 4px;
        }
        .edit-cat-pills {
            display: flex; flex-wrap: wrap; gap: 6px; align-items: center; flex: 1 1 280px;
        }
        .edit-cat-pill {
            padding: 5px 12px; border-radius: 999px; border: 1.5px solid var(--azul-elec);
            background: #fff; color: var(--azul-elec); font-size: .82rem; font-weight: 700;
            cursor: pointer; transition: all .14s ease; box-shadow: none; margin: 0;
        }
        .edit-cat-pill:hover { background: #eef4ff; }
        .edit-cat-pill.active { background: var(--azul-elec); color: #fff; }
        .edit-veg-pill { border-color: #166534; color: #166534; }
        .edit-veg-pill:hover { background: #dcfce7; }
        .edit-veg-pill.active { background: #166534; color: #fff; border-color: #166534; }
        .edit-cat-search {
            flex: 0 1 230px; min-width: 170px; padding: 7px 11px;
            border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: .88rem;
            background: #fff; color: var(--marron);
        }
        .edit-cat-group {
            border-top: 1px dashed #d6c8b0; padding-top: 12px; margin-top: 6px;
        }
        .edit-cat-group:first-of-type { border-top: none; margin-top: 0; }
        .edit-cat-heading {
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            margin: 0 20px; padding: 8px 14px; border-radius: 8px;
            background: #eef4ff; border-left: 4px solid var(--azul-elec);
            color: var(--azul-elec); font-weight: 700; font-size: 1rem;
        }
        .edit-cat-heading .cat-count {
            font-size: .78rem; font-weight: 700; background: #fff; color: var(--azul-elec);
            padding: 2px 9px; border-radius: 999px; border: 1px solid #bfdbfe;
        }
        .edit-cat-group .item-grid { padding-top: 14px; }
        .archive-card-actions {
            display: flex; flex-direction: column; gap: 5px; padding: 0 8px 9px; margin-top: auto;
        }
        .archive-card-actions form { margin: 0; }
        .archive-btn {
            width: 100%; padding: 6px 8px; border-radius: 6px; border: none;
            font-size: .76rem; font-weight: 700; cursor: pointer; text-align: center;
        }
        .archive-btn.restore-vis { background: #16a34a; color: #fff; }
        .archive-btn.restore-vis:hover { background: #15803d; }
        .archive-btn.restore-hid { background: #e2e8f0; color: #1e293b; }
        .archive-btn.restore-hid:hover { background: #cbd5e1; }
        .archive-btn-row { display: flex; gap: 5px; }
        .archive-btn.edit-mini { flex: 1; background: #eef4ff; color: var(--azul-elec); }
        .archive-btn.del-mini { background: #fee2e2; color: #b91c1c; padding: 6px 9px; }
        @media (max-width: 640px) {
            .edit-cat-toolbar { padding: 10px 12px 4px; }
            .edit-cat-heading { margin: 0 12px; }
        }
        .modal { padding: max(10px, env(safe-area-inset-top)) 10px max(10px, env(safe-area-inset-bottom)); }
        .modal-content {
            width: min(100%, 640px); max-height: calc(100dvh - 20px);
            max-height: calc(100vh - 20px); overflow-y: auto;
            -webkit-overflow-scrolling: touch; overscroll-behavior: contain;
        }
        .modal-close {
            position: sticky; top: 0; z-index: 5; float: right;
            display: flex; align-items: center; justify-content: center;
            width: 40px; height: 40px; margin: -12px -12px 4px 8px;
            background: var(--blanco); border-radius: 50%; box-shadow: 0 1px 5px rgba(0,0,0,.18);
        }
        .modal-form { clear: both; }
        .modal-form input, .modal-form select, .modal-form textarea,
        .modal-form button { touch-action: manipulation; }
        @media (max-width: 640px) {
            .item-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; padding: 12px; }
            .item-card img { height: 112px; }
            .item-card h3 { font-size: .96rem; line-height: 1.2; overflow-wrap: anywhere; }
            .modal { align-items: flex-start; }
            .modal-content {
                width: 100%; max-width: none; max-height: calc(100dvh - 20px);
                padding: 16px; margin: auto 0;
            }
            .modal-form input:not([type="url"]):not([type="file"]):not([type="checkbox"]),
            .modal-form select, .modal-form textarea, .modal-form input[type="url"] {
                max-width: none; font-size: 16px; min-height: 44px;
            }
            .modal-form textarea { min-height: 88px; }
            .modal-form button { min-height: 44px; }
            .modal-form .toggle-group { gap: 12px; }
            .modal-form .toggle-inputs { min-width: calc(50% - 8px); }
            .modal-form .schedule-row { padding: 10px !important; }
            .modal-form .schedule-row input[type="time"] { max-width: none !important; flex: 1 1 110px; min-height: 44px; }
            .modal-form .variants-inputs { overflow: hidden; }
            .modal-form .variant-row input { flex: 1 1 100% !important; width: 100% !important; max-width: none !important; }
            .modal-form > form > div[style*="display:flex"] { flex-wrap: wrap; }
            .modal-form > form > div[style*="display:flex"] button { flex: 1 1 100%; }
        }
        .item-card.is-hidden-item { opacity: 0.55; }
        .item-card:hover { transform: translate(-2px, -2px); box-shadow: 5px 5px 0 var(--azul-barra); }
        .item-card img { width: 100%; height: 105px; object-fit: cover; }
        .item-card h3 { font-size: 1rem; color: var(--marron); margin: 8px 8px 4px; font-family: var(--font-display); font-weight: normal; text-align: center; }
        .item-card-badges { display: flex; flex-wrap: wrap; gap: 4px; justify-content: center; padding: 0 6px 8px; }
        .mini-badge { font-size: 0.68rem; font-weight: 700; padding: 2px 6px; border-radius: 99px; }
        .mini-badge.dest { background: #fee2e2; color: #b91c1c; }
        .mini-badge.sec  { background: #ede9fe; color: #6d28d9; }
        .mini-badge.veg  { background: #dcfce7; color: #15803d; }
        .mini-badge.veg-sin-carne { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .mini-badge.hid  { background: #e5e7eb; color: #374151; }
        .mini-badge.cat  { background: #f7efdf; color: #6b5a45; }
        .mini-badge.nodel { background: #e0f2fe; color: #0369a1; }
        .mini-badge.cal-active { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .mini-badge.cal-sched  { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
        .mini-badge.cal-exp    { background: #f3f4f6; color: #6b7280; border: 1px solid #d1d5db; }
        .mini-badge.promo      { background: #fef2f2; color: #991b1b; border: 1px solid #fca5a5; }

        /* Precio y descuento (precio tachado + ribbon automático) */
        .price-promo-box {
            margin: 10px 0 12px;
            padding: 12px 14px;
            border: 1.5px dashed #cc1414;
            border-radius: 10px;
            background: #fff8f8;
            min-width: 0;
        }
        .price-promo-box > legend {
            font-weight: 700;
            font-size: 0.9rem;
            color: #991b1b;
            padding: 0 6px;
        }
        .price-promo-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 10px;
            align-items: end;
        }
        .price-promo-field {
            display: flex;
            flex-direction: column;
            gap: 4px;
            min-width: 0;
        }
        .price-promo-field label {
            margin: 0 !important;
            font-size: 0.82rem !important;
            font-weight: 700;
            color: #374151;
        }
        .price-promo-field input {
            max-width: none !important;
            margin: 0 !important;
        }
        .price-promo-field input[aria-invalid="true"] {
            border-color: #b91c1c !important;
            box-shadow: 0 0 0 2px rgba(185, 28, 28, 0.16);
        }
        .discount-preview-bar {
            margin-top: 9px;
            padding: 7px 10px;
            border-radius: 8px;
            font-size: 0.82rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            background: #f3f4f6;
            color: #4b5563;
            border: 1px solid #e5e7eb;
        }
        .discount-preview-bar.is-active {
            background: #dcfce7;
            color: #166534;
            border-color: #86efac;
        }
        .discount-preview-bar.is-error {
            background: #fee2e2;
            color: #991b1b;
            border-color: #fca5a5;
        }
        .discount-preview-ribbon {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 4px;
            background: #cc1414;
            color: #fff;
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.03em;
            margin-left: 4px;
        }
        .btn-clear-promo {
            background: #fff !important;
            color: #991b1b !important;
            border: 1px solid #fca5a5 !important;
            border-radius: 999px !important;
            box-shadow: none !important;
            padding: 3px 10px !important;
            min-height: 28px !important;
            font-size: 0.74rem !important;
            font-weight: 700 !important;
            cursor: pointer;
            margin: 0 !important;
        }
        .btn-clear-promo:hover { background: #fee2e2 !important; }
        .btn-clear-promo:focus-visible { outline: 3px solid var(--azul-elec); outline-offset: 2px; }

        /* Calendario visual de visibilidad por producto */
        .date-calendar-box {
            margin: 12px 0;
            padding: 12px 14px;
            border: 1.5px dashed #d97706;
            border-radius: 10px;
            background: #fffbeb;
            min-width: 0;
        }
        .date-calendar-box > legend {
            font-weight: 700;
            font-size: 0.92rem;
            color: #92400e;
            padding: 0 6px;
        }
        .cal-presets {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin: 4px 0 10px;
        }
        .cal-preset-btn {
            background: #fff !important;
            color: #78350f !important;
            border: 1px solid #d97706 !important;
            border-radius: 999px !important;
            box-shadow: none !important;
            padding: 6px 11px !important;
            min-height: 36px;
            font-size: 0.8rem !important;
            font-weight: 700 !important;
            cursor: pointer;
            transition: background 0.15s ease, color 0.15s ease;
        }
        .cal-preset-btn:hover { background: #fef3c7 !important; }
        .cal-preset-btn.is-active { background: #b45309 !important; color: #fff !important; border-color: #92400e !important; }
        .cal-preset-btn.is-clear { border-color: #9ca3af !important; color: #4b5563 !important; }
        .cal-preset-btn.is-clear:hover { background: #f3f4f6 !important; }
        .cal-preset-btn:focus-visible,
        .cal-nav-btn:focus-visible,
        .cal-day-btn:focus-visible,
        .cal-inputs-row input:focus-visible {
            outline: 3px solid var(--azul-elec);
            outline-offset: 2px;
        }
        .cal-inputs-row {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: flex-end;
            margin-bottom: 10px;
        }
        .cal-input-group {
            display: flex;
            flex-direction: column;
            gap: 3px;
            flex: 1 1 150px;
            min-width: 140px;
        }
        .cal-input-group label {
            margin: 0 !important;
            font-size: 0.8rem !important;
            font-weight: 700;
            color: #5c4028;
        }
        .cal-input-group input[type="date"] {
            width: 100%;
            box-sizing: border-box;
            min-height: 42px;
            padding: 6px 10px;
            font: inherit;
            font-size: max(1rem, 0.95em);
            border: 1px solid #9ca3af;
            border-radius: 8px;
            background: #fff;
            color: var(--marron);
            margin: 0;
        }
        .cal-widget {
            background: #fff;
            border: 1px solid #e5d5b7;
            border-radius: 10px;
            padding: 10px;
            max-width: 380px;
            width: 100%;
            box-sizing: border-box;
        }
        .cal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 8px;
        }
        .cal-month-label {
            font-weight: 700;
            font-size: 0.92rem;
            color: var(--marron);
            text-transform: capitalize;
        }
        .cal-nav-btn {
            background: #fff7ed !important;
            color: #92400e !important;
            border: 1px solid #f59e0b !important;
            border-radius: 8px !important;
            box-shadow: none !important;
            width: 36px;
            height: 36px;
            padding: 0 !important;
            font-size: 1.1rem !important;
            font-weight: 700 !important;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .cal-nav-btn:hover { background: #fef3c7 !important; }
        .cal-weekdays,
        .cal-grid {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            gap: 3px;
        }
        .cal-weekdays span {
            text-align: center;
            font-size: 0.7rem;
            font-weight: 700;
            color: #78716c;
            padding: 3px 0;
        }
        .cal-weekdays span.is-thu-sun {
            color: #b45309;
        }
        .cal-day-btn {
            position: relative;
            background: #fafafa !important;
            color: #1f2937 !important;
            border: 1px solid transparent !important;
            border-radius: 7px !important;
            box-shadow: none !important;
            min-height: 36px;
            padding: 0 !important;
            font-size: 0.82rem !important;
            font-weight: 600 !important;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .cal-day-btn.is-thu-sun { background: #fff7ed !important; }
        .cal-day-btn.is-other-month { color: #a8a29e !important; background: transparent !important; }
        .cal-day-btn:hover { border-color: #d97706 !important; }
        .cal-day-btn.is-today { border: 2px solid var(--azul-elec) !important; font-weight: 800 !important; }
        .cal-day-btn.is-in-range { background: #fde68a !important; color: #78350f !important; border-radius: 4px !important; }
        .cal-day-btn.is-range-start,
        .cal-day-btn.is-range-end {
            background: var(--rojo) !important;
            color: #fff !important;
            font-weight: 800 !important;
            border-color: var(--rojo-d) !important;
            border-radius: 7px !important;
        }
        .cal-hint {
            margin: 6px 0 0;
            font-size: 0.76rem;
            color: #78716c;
        }
        .cal-status-bar {
            margin-top: 8px;
            padding: 7px 10px;
            border-radius: 8px;
            font-size: 0.82rem;
            font-weight: 600;
            line-height: 1.35;
        }
        .cal-status-bar.is-always { background: #f3f4f6; color: #374151; border: 1px solid #d1d5db; }
        .cal-status-bar.is-active { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .cal-status-bar.is-sched  { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
        .cal-status-bar.is-exp    { background: #f3f4f6; color: #4b5563; border: 1px solid #9ca3af; }
        .cal-status-bar.is-err    { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }

        .modal {
            display: none; position: fixed; inset: 0;
            background: rgba(43, 26, 10, 0.65); z-index: 1000;
            justify-content: center; align-items: center; overflow-y: auto;
        }
        .modal-content {
            background: var(--blanco); border: 3px solid var(--azul-elec);
            border-radius: var(--radius); padding: 24px; max-width: 640px; width: 92%;
            position: relative; box-shadow: 6px 6px 0 var(--azul-elec);
            max-height: 86vh; overflow-y: auto;
        }
        .modal-close {
            position: absolute; top: 10px; right: 14px; font-size: 1.7rem;
            cursor: pointer; color: var(--marron); line-height: 1;
        }
        .modal-close:hover { color: var(--rojo); }
        .modal-content img.current-item-img {
            max-width: 100%; max-height: 180px; object-fit: contain;
            border-radius: 8px; margin-bottom: 12px; display: block;
        }

        .category-list { display: grid; grid-template-columns: 1fr; gap: 16px; padding: 20px; }
        .error {
            color: #fff; background: var(--rojo); border: 2px solid var(--rojo-d);
            border-radius: 6px; font-size: 0.96rem; margin: 10px 0; padding: 10px 14px;
            text-align: center; font-weight: 600;
        }
        .success {
            color: #fff; background: var(--verde-wa-d); border: 2px solid #0e6e5f;
            border-radius: 6px; font-size: 0.96rem; margin: 10px 0; padding: 10px 14px;
            text-align: center; font-weight: 600;
        }

        .hours-table-container { overflow-x: auto; padding: 0 20px 20px; }
        .hours-table {
            width: 100%; border-collapse: collapse; margin: 12px 0;
            background: #fff; border: 2px solid var(--azul-elec); border-radius: var(--radius); overflow: hidden;
        }
        .hours-table th, .hours-table td {
            border: 1px solid var(--ocre-d); padding: 8px; text-align: left; font-size: 13px; vertical-align: middle;
        }
        .hours-table th { background-color: var(--azul-elec); color: #fff; font-family: var(--font-display); font-weight: normal; letter-spacing: .03em; }
        .hours-table td form { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
        .hours-table select, .hours-table input[type="time"] {
            padding: 6px 8px; border-radius: 5px; border: 1px solid var(--ocre-d); font-size: 13px; max-width: 125px;
        }
        .hours-table button { padding: 6px 10px; font-size: 12px; }
        .midnight-badge {
            display: inline-block; background: #dbeafe; color: #1e40af;
            border: 1px solid #93c5fd; border-radius: 99px; font-size: 0.72rem;
            font-weight: 700; padding: 2px 8px; margin-top: 3px;
        }

        .weekly-special-text {
            width: 100%; max-width: 420px; padding: 10px 14px; margin: 4px 0 8px;
            border: 2px solid var(--ocre-d); border-radius: 6px; font-size: 15px; background: #fff;
        }
        .btn-add-schedule {
            background: var(--crema) !important; color: var(--azul-elec) !important;
            border: 1.5px dashed var(--azul-elec) !important; box-shadow: none !important;
            padding: 7px 16px !important; font-size: 0.88rem !important; margin-top: 4px;
        }
        .btn-add-schedule:hover { background: var(--azul-elec) !important; color: #fff !important; border-style: solid !important; }

        .deploy-box {
            padding: 18px 20px; background: #eef6ff;
        }
        .deploy-box.has-changes { background: #fff8eb; }
        .deploy-summary-badge {
            display: inline-block; margin-left: 10px; padding: 2px 10px;
            border-radius: 99px; font-family: var(--font-body); font-size: 0.78rem;
            font-weight: 700; text-transform: none; letter-spacing: 0; vertical-align: middle;
            background: #fef3c7; color: #92400e; border: 1.5px solid #f59e0b;
        }
        .deploy-summary-badge.ok {
            background: #dcfce7; color: #166534; border-color: #86efac;
        }
        .deploy-meta { font-size: 0.85rem; color: #475569; margin-bottom: 10px; line-height: 1.45; }
        .deploy-pill-list { display: flex; flex-wrap: wrap; gap: 6px; margin: 8px 0 12px; }
        .deploy-pill {
            font-size: 0.78rem; font-weight: 700; padding: 3px 9px; border-radius: 99px;
            background: #fff; border: 1px solid #cbd5e1; color: #1e293b; font-family: monospace;
        }
        .deploy-pill.nuevo { background: #dcfce7; border-color: #86efac; color: #166534; }
        .deploy-pill.obs { background: #fee2e2; border-color: #fca5a5; color: #991b1b; }
        .btn-deploy-now {
            background: #16a34a !important; color: #fff !important; border: 2px solid #15803d !important;
            box-shadow: 3px 3px 0 #166534 !important; padding: 11px 22px !important;
            font-size: 1rem !important; font-weight: 700 !important; border-radius: 8px !important; cursor: pointer;
        }
        .btn-deploy-now:hover { background: #15803d !important; transform: translate(-1px,-1px); }

        .bulk-cat-header {
            font-weight: 700; margin: 14px 0 4px; font-size: 0.98rem; color: var(--marron);
            border-bottom: 1.5px solid #d6cbb8; padding-bottom: 6px;
            display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
        }
        .bulk-cat-title {
            cursor: pointer; padding: 2px 7px; border-radius: 5px;
            transition: background 0.15s ease; user-select: none;
        }
        .bulk-cat-title:hover {
            background: #e0ecff; color: var(--azul-elec);
        }
        .cat-inline-edit-input {
            padding: 4px 8px !important; margin: 0 !important; width: 220px !important;
            max-width: 260px !important; font-size: 0.95rem !important; font-weight: 700 !important;
            border: 2px solid var(--azul-elec) !important; border-radius: 5px !important;
        }
        .bulk-cat-del-btn {
            background: #fff !important; color: #cc0000 !important;
            border: 1.5px solid #fca5a5 !important; border-radius: 20px !important;
            padding: 2px 10px !important; font-size: 0.82rem !important; font-weight: 700 !important;
            cursor: pointer !important; box-shadow: none !important; line-height: 1.3 !important;
        }
        .bulk-cat-del-btn:hover {
            background: #cc0000 !important; color: #fff !important; border-color: #991b1b !important;
        }
        .empty-cat-note {
            font-size: 0.84rem; color: #7c6f5b; font-style: italic;
            padding: 8px 12px; background: #faf6ee; border: 1px dashed #d6cbb8;
            border-radius: 6px; margin-bottom: 8px;
        }
        .sub-divider {
            border: none; border-top: 2px dashed var(--ocre-d); margin: 18px 0 12px;
        }

        .status-badge {
            display: inline-block; padding: 3px 10px; border-radius: 99px;
            font-size: 0.76rem; font-weight: 700; text-transform: uppercase;
        }
        .status-badge.approved { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .status-badge.pending  { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
        .status-badge.demo     { background: #e0e7ff; color: #3730a3; border: 1px solid #a5b4fc; }
        .status-badge.rejected { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }

        .editor-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin: -8px 0 14px;
            padding-bottom: 10px;
            border-bottom: 1.5px solid var(--ocre);
        }
        .editor-tab {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 12px;
            border-radius: 6px;
            border: 1.5px solid var(--ocre-d);
            background: var(--crema);
            color: var(--marron);
            font-family: var(--font-body);
            font-size: 13px;
            font-weight: 700;
            letter-spacing: .01em;
            text-decoration: none;
            transition: background-color .15s ease, color .15s ease, border-color .15s ease;
        }
        .editor-tab:hover {
            background: var(--amarillo);
            color: var(--marron);
            border-color: var(--marron);
        }
        .editor-tab.is-active {
            background: var(--rojo);
            color: #fff;
            border-color: var(--rojo-d);
        }

        @media (max-width: 768px) {
            .section { padding: 90px 12px 24px; }
            .editor-container { padding: 18px 14px; }
            .nav-menu a { font-size: 15px; padding: 5px 10px; }
            .editor-tab { font-size: 12.5px; padding: 6px 10px; flex: 1 1 auto; justify-content: center; }
            .editor-form input, .editor-form select, .editor-form textarea,
            .modal-form input, .modal-form select, .modal-form textarea { max-width: 100% !important; }
        }
    </style>
</head>
<body>
    <nav class="nav-menu">
        <ul>
            <li><a href="index.php#home" target="_blank">Ver Home</a></li>
            <li><a href="carta/" target="_blank">Ver Carta</a></li>
            <li><a href="tienda/" target="_blank">Ver Tienda</a></li>
            <li><a href="panel.php">Estadísticas</a></li>
            <li><a href="logout.php">Logout</a></li>
        </ul>
    </nav>

    <section class="section">
        <div class="editor-container">
            <div class="editor-tabs" role="tablist" aria-label="Secciones del editor">
                <a href="editor.php?tab=carta" role="tab" aria-selected="<?php echo $active_editor_tab === 'carta' ? 'true' : 'false'; ?>" class="editor-tab<?php echo $active_editor_tab === 'carta' ? ' is-active' : ''; ?>">🍕 Carta</a>
                <a href="editor.php?tab=combos" role="tab" aria-selected="<?php echo $active_editor_tab === 'combos' ? 'true' : 'false'; ?>" class="editor-tab<?php echo $active_editor_tab === 'combos' ? ' is-active' : ''; ?>">🎁 Combos</a>
                <a href="editor.php?tab=ajustes" role="tab" aria-selected="<?php echo $active_editor_tab === 'ajustes' ? 'true' : 'false'; ?>" class="editor-tab<?php echo $active_editor_tab === 'ajustes' ? ' is-active' : ''; ?>">⚙️ Ajustes y Datos</a>
                <a href="editor.php?tab=home" role="tab" aria-selected="<?php echo $active_editor_tab === 'home' ? 'true' : 'false'; ?>" class="editor-tab<?php echo $active_editor_tab === 'home' ? ' is-active' : ''; ?>">🏠 Home</a>
                <a href="editor.php?tab=semanales" role="tab" aria-selected="<?php echo $active_editor_tab === 'semanales' ? 'true' : 'false'; ?>" class="editor-tab<?php echo $active_editor_tab === 'semanales' ? ' is-active' : ''; ?>">📅 Pizzas semana</a>
            </div>

            <?php foreach ($errors as $error): ?>
                <p class="error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endforeach; ?>
            <?php foreach ($success as $msg): ?>
                <p class="success"><?php echo htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endforeach; ?>

            <?php if ($active_editor_tab === 'semanales'): ?>
                <?php include __DIR__ . '/_editor_semanales_tab.php'; ?>
            <?php elseif ($active_editor_tab === 'combos'): ?>
                <?php include __DIR__ . '/_editor_combos_tab.php'; ?>
            <?php elseif ($active_editor_tab === 'home'): ?>
                <?php include __DIR__ . '/_editor_home_tab.php'; ?>
            <?php elseif ($active_editor_tab === 'ajustes'): ?>
                <?php include __DIR__ . '/_editor_ajustes_tab.php'; ?>
            <?php else: ?>
            <h2>Editor de Menú</h2>

            <!-- 1. Horarios de Atención (un solo paso con cruce de medianoche) -->
            <details>
                <summary>Administrar Horarios de Atención</summary>
                <div class="editor-form">
                    <h3>Agregar Nuevo Horario</h3>
                    <p class="note">
                        Podés cargar horarios nocturnos en <strong>una sola fila</strong>: por ejemplo, si ponés
                        <strong>Viernes de 20:30 a 00:30</strong>, el sistema entiende automáticamente que sigue abierto hasta las 00:30 de la madrugada del Sábado (sin tener que partirlo en 23:59 + 00:00).
                    </p>
                    <form method="POST" onsubmit="return validateBusinessHoursForm(this)" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="action" value="add_business_hours">
                        <select name="day_of_week" required style="max-width:170px;">
                            <option value="">Día de apertura</option>
                            <?php foreach ($days_of_week as $day => $abbr): ?>
                                <option value="<?php echo htmlspecialchars($day, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($day, ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label>Desde:</label>
                        <input type="time" name="start_time" required style="max-width:130px;">
                        <label>Hasta:</label>
                        <input type="time" name="end_time" required style="max-width:130px;">
                        <button type="submit">Agregar Horario</button>
                    </form>
                </div>
                <div class="hours-table-container">
                    <h3>Horarios Existentes</h3>
                    <table class="hours-table">
                        <thead>
                            <tr>
                                <th>Día</th>
                                <th>Franja actual</th>
                                <th>Editar / Eliminar</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($business_hours as $hours):
                                $sFmt = substr((string)$hours['start_time'], 0, 5);
                                $eFmt = substr((string)$hours['end_time'], 0, 5);
                                $crossesMidnight = ($hours['end_time'] <= $hours['start_time']);
                                $nextDayLabel = $crossesMidnight ? nextDayOfWeek((string)$hours['day_of_week']) : '';
                            ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars((string)$hours['day_of_week'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                    <td>
                                        <div><strong><?php echo htmlspecialchars($sFmt . ' — ' . $eFmt, ENT_QUOTES, 'UTF-8'); ?></strong></div>
                                        <?php if ($crossesMidnight): ?>
                                            <span class="midnight-badge">🌙 Termina <?php echo htmlspecialchars($nextDayLabel . ' ' . $eFmt, ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <form method="POST" class="hours-form" onsubmit="return validateBusinessHoursForm(this)">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="action" value="update_business_hours">
                                            <input type="hidden" name="id" value="<?php echo (int)$hours['id']; ?>">
                                            <select name="day_of_week" required>
                                                <?php foreach ($days_of_week as $day => $abbr): ?>
                                                    <option value="<?php echo htmlspecialchars($day, ENT_QUOTES, 'UTF-8'); ?>" <?php if ($hours['day_of_week'] === $day) echo 'selected'; ?>>
                                                        <?php echo htmlspecialchars($day, ENT_QUOTES, 'UTF-8'); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <input type="time" name="start_time" value="<?php echo htmlspecialchars($sFmt, ENT_QUOTES, 'UTF-8'); ?>" required>
                                            <input type="time" name="end_time" value="<?php echo htmlspecialchars($eFmt, ENT_QUOTES, 'UTF-8'); ?>" required>
                                            <button type="submit">Guardar</button>
                                            <button type="submit" name="action" value="delete_business_hours" onclick="return confirm('¿Eliminar este horario?');" style="background:#6b7280;border-color:#4b5563;box-shadow:2px 2px 0 #4b5563;">Eliminar</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>

            <!-- 2. Categorías y Actualización Masiva (Unificado) -->
            <details>
                <summary>Categorías y Actualización Masiva</summary>
                <div class="editor-form">
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                        <h3 style="margin:0;">Categorías, orden, visibilidad y precios</h3>
                        <button type="button" id="btn-toggle-add-cat" style="margin:0;padding:8px 18px;font-size:0.9rem;">
                            + Agregar Categoría
                        </button>
                    </div>

                    <div id="add-cat-inline-bar" style="display:none;background:#fff;border:2px solid var(--azul-elec);border-radius:8px;padding:12px 14px;margin-top:6px;">
                        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                            <input type="text" id="new-cat-name-input" placeholder="Nombre de la nueva categoría (ej: Postres, Tienda...)" maxlength="120" style="flex:1;min-width:200px;max-width:none;margin:0;">
                            <button type="button" id="btn-save-new-cat" style="margin:0;">Crear Categoría</button>
                            <button type="button" id="btn-cancel-new-cat" style="margin:0;background:#6b7280;border-color:#4b5563;box-shadow:2px 2px 0 #4b5563;">Cancelar</button>
                        </div>
                    </div>

                    <p class="note" style="margin:6px 0 10px;">
                        <strong>⠿</strong> = arrastrar categorías o productos &nbsp;|&nbsp;
                        <strong>Doble clic en categoría</strong> = renombrar &nbsp;|&nbsp;
                        <strong>👁 / 🚫</strong> = mostrar / ocultar al instante &nbsp;|&nbsp;
                        <strong>📦</strong> = archivar sin borrar &nbsp;|&nbsp;
                        <strong>✕</strong> = eliminar
                    </p>

                    <form method="POST" id="bulk-price-form">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="action" value="bulk_update_prices">
                        <div style="overflow-x:auto;">
                        <div id="bulk-cat-sortable">
                        <?php
                        foreach ($categories as $cat):
                            $cid         = (int)$cat['id'];
                            $catItems    = $menu_items_by_category[$cid] ?? [];
                            $hasCatItems = !empty($catItems);
                        ?>
                        <div class="bulk-cat-block" data-cat-id="<?php echo $cid; ?>" style="margin-bottom:6px;">
                            <div class="bulk-cat-header">
                                <span class="bulk-cat-handle" title="Arrastrá para reordenar categorías"
                                    style="cursor:grab;color:#888;font-size:1.15rem;user-select:none;flex-shrink:0;">⠿</span>
                                <span class="bulk-cat-title" data-cat-id="<?php echo $cid; ?>" title="Doble clic para cambiar el nombre de la categoría"><?php echo htmlspecialchars((string)$cat['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="bulk-cat-status" style="font-size:0.78rem;color:#16a34a;font-weight:700;"></span>
                                <span style="margin-left:auto;display:flex;align-items:center;gap:6px;">
                                    <?php if ($hasCatItems): ?>
                                        <button type="button" class="bulk-raise-btn" data-category="<?php echo $cid; ?>" data-amount="-1000"
                                            style="background:#e65c00;color:white;border:none;border-radius:20px;padding:3px 12px;font-size:0.8rem;cursor:pointer;font-weight:600;box-shadow:none;">
                                            -$1000
                                        </button>
                                        <button type="button" class="bulk-raise-btn" data-category="<?php echo $cid; ?>" data-amount="1000"
                                            style="background:#007bff;color:white;border:none;border-radius:20px;padding:3px 12px;font-size:0.8rem;cursor:pointer;font-weight:600;box-shadow:none;">
                                            +$1000
                                        </button>
                                    <?php endif; ?>
                                    <button type="button" class="bulk-cat-del-btn"
                                        data-cat-id="<?php echo $cid; ?>"
                                        data-cat-name="<?php echo htmlspecialchars((string)$cat['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                        title="Eliminar categoría">✕</button>
                                </span>
                            </div>
                            <?php if ($hasCatItems): ?>
                            <table class="hours-table" style="width:100%;min-width:595px;margin-bottom:8px;">
                                <thead>
                                    <tr>
                                        <th style="width:28px;"></th>
                                        <th style="text-align:left;">Producto</th>
                                        <th style="width:130px;">Precio ($)</th>
                                        <th style="width:125px;">Tachado ($)</th>
                                        <th style="width:40px;text-align:center;">👁</th>
                                        <th style="width:40px;text-align:center;" title="Archivar sin borrar">📦</th>
                                        <th style="width:40px;text-align:center;">✕</th>
                                    </tr>
                                </thead>
                                <tbody class="bulk-sortable" data-category="<?php echo $cid; ?>">
                                    <?php foreach ($catItems as $item):
                                        $__bulkCal   = rrbbGetItemDateWindowStatus($item, $editor_today_ymd);
                                        $__bulkDim   = (!$item['is_visible'] || $__bulkCal['state'] === 'expired' || $__bulkCal['state'] === 'invalid');
                                        $__bulkVars  = $variants[$item['id']] ?? [];
                                        $__bulkPromo = rrbbGetItemDiscountSummary($item, $__bulkVars);
                                        $__bulkCmpVal = (isset($item['compare_at_price']) && $item['compare_at_price'] !== null && $item['compare_at_price'] !== '' && (float)$item['compare_at_price'] > 0)
                                            ? (string)$item['compare_at_price']
                                            : '';
                                    ?>
                                    <tr data-id="<?php echo (int)$item['id']; ?>" style="<?php echo $__bulkDim ? 'opacity:0.55;' : ''; ?>">
                                        <td style="cursor:grab;color:#aaa;font-size:1.1rem;text-align:center;user-select:none;" class="bulk-drag-handle" title="Arrastrá para reordenar">⠿</td>
                                        <td>
                                            <?php echo htmlspecialchars((string)$item['name'], ENT_QUOTES, 'UTF-8'); ?>
                                            <?php if (!empty($__bulkPromo['ribbon_text'])): ?><span class="mini-badge promo">🏷️ <?php echo htmlspecialchars($__bulkPromo['ribbon_text'], ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
                                            <?php if (!empty($item['is_weekly_special'])): ?><span class="mini-badge dest">⭐ Destacado</span><?php endif; ?>
                                            <?php if (!empty($item['is_secret_menu'])): ?><span class="mini-badge sec">🕵️ Secreta</span><?php endif; ?>
                                            <?php if (!empty($item['no_delivery'])): ?><span class="mini-badge nodel">🎟️ Sin entrega</span><?php endif; ?>
                                            <?php if ($__bulkCal['state'] === 'active'): ?><span class="mini-badge cal-active">📅 <?php echo htmlspecialchars($__bulkCal['badge_text'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php elseif ($__bulkCal['state'] === 'scheduled'): ?><span class="mini-badge cal-sched">⏳ <?php echo htmlspecialchars($__bulkCal['badge_text'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php elseif ($__bulkCal['state'] === 'expired'): ?><span class="mini-badge cal-exp">🔒 <?php echo htmlspecialchars($__bulkCal['badge_text'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <input type="number" step="0.01" min="0.01" required
                                                name="prices[<?php echo (int)$item['id']; ?>]"
                                                value="<?php echo htmlspecialchars((string)$item['price'], ENT_QUOTES, 'UTF-8'); ?>"
                                                style="width:115px;max-width:115px;padding:6px;border:1px solid #ccc;border-radius:5px;text-align:right;">
                                        </td>
                                        <td>
                                            <input type="number" step="0.01" min="0.01"
                                                name="compare_prices[<?php echo (int)$item['id']; ?>]"
                                                value="<?php echo htmlspecialchars($__bulkCmpVal, ENT_QUOTES, 'UTF-8'); ?>"
                                                placeholder="Sin oferta"
                                                style="width:110px;max-width:110px;padding:6px;border:1px solid #ccc;border-radius:5px;text-align:right;">
                                        </td>
                                        <td style="text-align:center;">
                                            <button type="button"
                                                class="bulk-vis-btn"
                                                data-id="<?php echo (int)$item['id']; ?>"
                                                data-csrf="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>"
                                                title="<?php echo $item['is_visible'] ? 'Visible — clic para ocultar' : 'Oculto — clic para mostrar'; ?>"
                                                style="background:none;border:none;box-shadow:none;cursor:pointer;font-size:1.2rem;padding:2px 6px;">
                                                <?php echo $item['is_visible'] ? '👁' : '🚫'; ?>
                                            </button>
                                        </td>
                                        <td style="text-align:center;">
                                            <button type="button"
                                                class="bulk-archive-btn"
                                                data-id="<?php echo (int)$item['id']; ?>"
                                                data-name="<?php echo htmlspecialchars((string)$item['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-csrf="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>"
                                                title="Archivar (ocultar y mover al archivo sin borrar)"
                                                style="background:none;border:none;box-shadow:none;cursor:pointer;font-size:1.1rem;padding:2px 6px;">📦</button>
                                        </td>
                                        <td style="text-align:center;">
                                            <button type="button"
                                                data-name="<?php echo htmlspecialchars((string)$item['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                class="bulk-delete-btn"
                                                style="background:none;border:none;box-shadow:none;cursor:pointer;font-size:1.2rem;color:#cc0000;padding:2px 6px;" title="Eliminar producto">✕</button>
                                            <input type="checkbox" class="bulk-delete-input" name="delete_ids[]" value="<?php echo (int)$item['id']; ?>" style="display:none;">
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php else: ?>
                            <div class="empty-cat-note">Categoría sin productos activos — podés cargar ítems nuevos o restaurar desde «📦 Archivo de productos».</div>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                        </div>
                        </div>
                        <button type="submit" style="margin-top:14px;">Guardar todos los precios</button>
                    </form>
                </div>
            </details>

            <!-- 3. Agregar Nuevo Producto -->
            <details>
                <summary>Agregar Nuevo Producto</summary>
                <div class="editor-form">
                    <form method="POST" enctype="multipart/form-data" onsubmit="return validateItemForm(this)">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="action" value="add_item">
                        <label>Nombre del producto:</label>
                        <input type="text" name="name" placeholder="Ej: Pizza Margherita / L'Arrabbiata" required>
                        <fieldset class="price-promo-box" id="price-promo-add">
                            <legend>💰 Precio y descuento (opcional)</legend>
                            <div class="price-promo-row">
                                <div class="price-promo-field">
                                    <label for="add-price">Precio de venta ($):</label>
                                    <input type="number" id="add-price" step="0.01" name="price" placeholder="Precio" min="0.01" required>
                                </div>
                                <div class="price-promo-field">
                                    <label for="add-compare-price">Precio anterior / tachado ($) <small>(opcional)</small>:</label>
                                    <input type="number" id="add-compare-price" step="0.01" name="compare_at_price" placeholder="Ej: 15000" min="0.01" aria-describedby="add-discount-preview">
                                </div>
                            </div>
                            <div class="discount-preview-bar" id="add-discount-preview" aria-live="polite">Sin descuento configurado: se muestra solo el precio de venta.</div>
                        </fieldset>
                        <label>Categoría:</label>
                        <select name="category_id" id="add-item-cat-select" required>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?php echo (int)$category['id']; ?>"><?php echo htmlspecialchars((string)$category['name'], ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label>Descripción / Ingredientes:</label>
                        <textarea name="description" rows="3" placeholder="Descripción de ingredientes"></textarea>

                        <div id="archivo-filter-box-add" class="archivo-filter-config-box" style="margin:10px 0 12px;padding:10px 12px;border:1px dashed #d97706;border-radius:8px;background:#fffbeb;">
                            <input type="hidden" name="archivo_filter_ingredients_touched" value="0" class="archivo-filter-touched">
                            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
                                <label style="margin:0;font-weight:700;color:#92400e;">🏷️ Ingredientes simplificados para el Archivo (DeepSeek IA)</label>
                                <button type="button" class="btn-ai-extract-filter" style="margin:0;padding:5px 10px;font-size:0.8rem;border-radius:6px;background:#1e40af;color:#fff;border-color:#1e3a8a;box-shadow:none;">🤖 Reconocer con DeepSeek</button>
                            </div>
                            <input type="text" name="archivo_filter_ingredients" class="archivo-filter-input" value="" placeholder="Ej: Muzzarella, Queso azul, Rúcula (separados por coma)">
                            <div class="archivo-filter-chips" style="display:flex;flex-wrap:wrap;gap:5px;margin-top:6px;"></div>
                            <p class="archivo-filter-status note" style="margin:5px 0 0;color:#78350f;">Al salir de la descripción, la IA sugiere los términos genéricos que usa el Archivo.</p>
                        </div>

                        <label>Imagen (Subir archivo y recortar 1:1):</label>
                        <input type="file" name="image" accept="image/*" class="crop-file-input">
                        <input type="hidden" name="cropped_image_data" class="cropped-data-field">
                        <div class="crop-preview-wrap" style="margin:4px 0 8px;min-height:0;"></div>

                        <label>O URL externa de imagen (opcional):</label>
                        <input type="url" name="image_url" placeholder="https://...">

                        <label>Texto alternativo SEO de la foto (opcional):</label>
                        <input type="text" name="image_alt" maxlength="220" placeholder="Si lo dejás vacío se genera solo con nombre, categoría e ingredientes">

                        <div class="toggle-group">
                            <div class="toggle-inputs">
                                <label>Visible en la Web:</label>
                                <div class="toggle-selector">
                                    <div class="option-toggle active" data-option="is_visible" tabindex="0" role="button" aria-label="Visible en la web">V</div>
                                </div>
                                <input type="hidden" name="is_visible" value="1">
                            </div>
                            <div class="toggle-inputs">
                                <label>Opción Vegana:</label>
                                <div class="toggle-selector">
                                    <div class="option-toggle" data-option="has_vegan_option" tabindex="0" role="button" aria-label="Opción vegana">VG</div>
                                </div>
                                <input type="hidden" name="has_vegan_option" value="1" disabled>
                            </div>
                            <div class="toggle-inputs">
                                <label title="Muestra una cinta roja destacada arriba de la foto">Destacado (cinta):</label>
                                <div class="toggle-selector">
                                    <div class="option-toggle" data-option="is_weekly_special" tabindex="0" role="button" aria-label="Destacado">D</div>
                                </div>
                                <input type="hidden" name="is_weekly_special" value="1" disabled>
                            </div>
                            <div class="toggle-inputs">
                                <label title="Oculta el producto hasta que el cliente descubre y toca el personaje secreto">Carta Secreta:</label>
                                <div class="toggle-selector">
                                    <div class="option-toggle" data-option="is_secret_menu" tabindex="0" role="button" aria-label="Carta Secreta">CS</div>
                                </div>
                                <input type="hidden" name="is_secret_menu" value="1" disabled>
                            </div>
                        </div>

                        <div class="weekly-special-text-wrap" style="display: none;">
                            <label>Texto de la cinta destacada:</label>
                            <input type="text" name="weekly_special_text" class="weekly-special-text" placeholder="Ej: ¡Pizza de la semana!" value="¡Pizza de la semana!">
                        </div>

                        <fieldset class="date-calendar-box" id="date-cal-add">
                            <legend>📅 Calendario de visibilidad (opcional)</legend>
                            <div class="cal-presets">
                                <button type="button" class="cal-preset-btn" data-cal-preset="this_week">Esta semana (Jue → Dom)</button>
                                <button type="button" class="cal-preset-btn" data-cal-preset="next_week">Próxima semana (Jue → Dom)</button>
                                <button type="button" class="cal-preset-btn" data-cal-preset="in_two_weeks">En 2 semanas (Jue → Dom)</button>
                                <button type="button" class="cal-preset-btn is-clear" data-cal-preset="clear">✕ Sin fechas</button>
                            </div>
                            <div class="cal-inputs-row">
                                <div class="cal-input-group">
                                    <label for="cal-add-from">Visible desde:</label>
                                    <input type="date" id="cal-add-from" name="visible_from" value="">
                                </div>
                                <div class="cal-input-group">
                                    <label for="cal-add-until">Visible hasta (inclusive):</label>
                                    <input type="date" id="cal-add-until" name="visible_until" value="">
                                </div>
                            </div>
                            <div class="cal-widget-slot"></div>
                            <div class="cal-status-bar is-always" aria-live="polite">Sin límite de fechas: se muestra según el estado Visible y las franjas horarias.</div>
                        </fieldset>

                        <div class="schedules-section" style="margin-top:8px;">
                            <label>Franjas de disponibilidad (dejá todos los días sin horas para mostrar siempre):</label>
                            <div class="schedules-container" id="schedules-add"></div>
                            <button type="button" class="btn-add-schedule" onclick="addScheduleRow(document.getElementById('schedules-add'), null, null, [], '', '')">
                                + Agregar otra franja horaria
                            </button>
                        </div>

                        <div class="variants-inputs" style="margin:12px 0;padding:12px;border:1px dashed #aaa;border-radius:8px;background:#fff;">
                            <label style="margin-top:0;">Variantes con precio propio (opcional):</label>
                            <p class="note">Ej: Fugazzeta → Común / Queso Azul (hasta 3 se ven como botones en la tarjeta; 4 o más abren selector). Funcionan también para pedidos programados fuera de horario.</p>
                            <div id="variants-add"></div>
                            <button type="button" class="btn-add-schedule" onclick="addVariantRow('variants-add')">+ Agregar variante</button>
                        </div>

                        <?php if (!empty($editor_available_extras)): ?>
                        <div class="extras-config-box" id="extras-config-add" style="margin:12px 0;padding:12px;border:1px dashed #93c5fd;border-radius:8px;background:#f8fbff;">
                            <input type="hidden" name="extras_config_present" value="1">
                            <label style="margin-top:0;display:block;">Extras permitidos en esta pizza:</label>
                            <p class="note" style="margin:2px 0 8px;">Destildá un extra para ocultarlo en este producto (ej: Anchoas en la Marinara) o marcá «Sin ningún extra» para pizzas dulces / de postre.</p>
                            <label style="display:inline-flex;align-items:center;gap:7px;font-size:0.86rem;font-weight:700;color:#991b1b;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:6px 10px;cursor:pointer;margin:0 0 10px;">
                                <input type="checkbox" name="disable_all_extras" value="1" class="extras-disable-all" style="width:auto;min-height:auto;margin:0;">
                                🚫 Sin ningún extra (ej. pizza dulce / postre)
                            </label>
                            <div class="extras-check-grid" style="display:flex;flex-wrap:wrap;gap:8px;">
                                <?php foreach ($editor_available_extras as $__ex): ?>
                                    <label style="display:inline-flex;align-items:center;gap:6px;font-size:0.84rem;font-weight:600;color:#1e293b;background:#fff;border:1px solid #cbd5e1;border-radius:999px;padding:5px 11px;cursor:pointer;margin:0;">
                                        <input type="checkbox" name="allowed_extra_ids[]" value="<?php echo (int)$__ex['id']; ?>" class="extras-single-chk" checked style="width:auto;min-height:auto;margin:0;">
                                        <?php echo htmlspecialchars((string)$__ex['name'], ENT_QUOTES, 'UTF-8'); ?>
                                        <span style="color:#64748b;font-weight:500;">(+$<?php echo number_format((float)$__ex['price'], 0, ',', '.'); ?>)</span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>

                        <div class="store-delivery-config-box" id="store-delivery-config-add" style="display:none;margin:12px 0;padding:12px;border:1px dashed #38bdf8;border-radius:8px;background:#f0f9ff;">
                            <label style="margin-top:0;display:block;">Opciones de Tienda — Entrega:</label>
                            <label style="display:inline-flex;align-items:center;gap:7px;font-size:0.86rem;font-weight:700;color:#0369a1;background:#fff;border:1px solid #bae6fd;border-radius:8px;padding:7px 11px;cursor:pointer;margin:4px 0 6px;">
                                <input type="checkbox" name="no_delivery" value="1" class="store-no-delivery-chk" style="width:auto;min-height:auto;margin:0;">
                                🎟️ No requiere retiro ni envío (ej. preventa de evento, entrada o servicio)
                            </label>
                            <p class="note" style="margin:2px 0 0;">En la tienda no pedirá modalidad de entrega ni dirección, salvo que el cliente lo combine con productos físicos.</p>
                        </div>

                        <label>Orden de visualización:</label>
                        <input type="number" name="display_order" placeholder="Orden" value="0" required style="max-width:140px;">
                        <div style="margin-top:10px;"><button type="submit">Agregar Producto</button></div>
                    </form>
                </div>
            </details>

            <!-- 4. Productos Existentes (agrupados por categoría, solo activos; los archivados pasan al Archivo) -->
            <details>
                <summary>Editar productos existentes</summary>
                <p class="note" style="padding:14px 20px 0;">Seleccioná un producto para abrir su ficha. Los productos archivados no aparecen acá: los encontrás abajo en «📦 Archivo de productos».</p>
                <div class="edit-cat-toolbar">
                    <div class="edit-cat-pills" id="edit-cat-pills">
                        <button type="button" class="edit-cat-pill active" data-cat-filter="all">Todas</button>
                        <?php foreach ($categories as $__ec):
                            $__ecid = (int)$__ec['id'];
                            $__ecnt = count($menu_items_by_category[$__ecid] ?? []);
                            if ($__ecnt === 0) continue;
                        ?>
                            <button type="button" class="edit-cat-pill" data-cat-filter="<?php echo $__ecid; ?>">
                                <?php echo htmlspecialchars((string)$__ec['name'], ENT_QUOTES, 'UTF-8'); ?> (<?php echo $__ecnt; ?>)
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="edit-cat-pill edit-veg-pill" id="edit-only-veg" aria-pressed="false" title="Ver solo pizzas sin carnes (pueden incluir queso, huevo o miel)">🥬 Solo vegetarianas</button>
                    <input type="search" id="edit-items-search" class="edit-cat-search" placeholder="🔎 Buscar producto...">
                </div>

                <div id="edit-items-by-cat">
                    <?php $hasActiveAny = false; ?>
                    <?php foreach ($categories as $__ec):
                        $__ecid = (int)$__ec['id'];
                        $items  = $menu_items_by_category[$__ecid] ?? [];
                        if (empty($items)) continue;
                        $hasActiveAny = true;
                    ?>
                        <div class="edit-cat-group" data-cat-group="<?php echo $__ecid; ?>">
                            <div class="edit-cat-heading">
                                <span><?php echo htmlspecialchars((string)$__ec['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="cat-count"><?php echo count($items); ?> <?php echo count($items) === 1 ? 'producto' : 'productos'; ?></span>
                            </div>
                            <div class="item-grid">
                                <?php foreach ($items as $item):
                                    $__exListForCard = $item_excluded_extras_map[(string)(int)$item['id']] ?? [];
                                    $__exBadgeTxt = '';
                                    if (!empty($__exListForCard)) {
                                        if (in_array('*', $__exListForCard, true)) {
                                            $__exBadgeTxt = 'Sin extras';
                                        } else {
                                            $__exNames = [];
                                            foreach ($__exListForCard as $__exId) {
                                                if (isset($editor_extras_by_id[(int)$__exId])) {
                                                    $__exNames[] = $editor_extras_by_id[(int)$__exId];
                                                }
                                            }
                                            if (!empty($__exNames)) {
                                                $__exBadgeTxt = 'Sin: ' . implode(', ', $__exNames);
                                            }
                                        }
                                    }
                                    $__isVegCard = $evalCardVeg($item, (string)$__ec['name'], false);
                                    $__cardCal   = rrbbGetItemDateWindowStatus($item, $editor_today_ymd);
                                    $__cardDim   = (!$item['is_visible'] || $__cardCal['state'] === 'expired' || $__cardCal['state'] === 'invalid');
                                    $__cardPromo = rrbbGetItemDiscountSummary($item, $variants[$item['id']] ?? []);
                                ?>
                                    <div class="item-card <?php echo $__cardDim ? 'is-hidden-item' : ''; ?>"
                                         data-id="<?php echo (int)$item['id']; ?>"
                                         data-cat-id="<?php echo (int)$item['category_id']; ?>"
                                         data-name-lower="<?php echo htmlspecialchars(mb_strtolower((string)$item['name'], 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?>"
                                         data-is-veg-pizza="<?php echo $__isVegCard ? '1' : '0'; ?>"
                                         role="button" tabindex="0"
                                         aria-label="<?php echo htmlspecialchars('Editar ' . (string)$item['name'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <img src="<?php echo htmlspecialchars($item['image_url'] ?: 'https://via.placeholder.com/150?text=Sin+Imagen', ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars((string)$item['name'], ENT_QUOTES, 'UTF-8'); ?>" loading="lazy">
                                        <h3><?php echo htmlspecialchars((string)$item['name'], ENT_QUOTES, 'UTF-8'); ?></h3>
                                        <div class="item-card-badges">
                                            <?php if (!$item['is_visible']): ?><span class="mini-badge hid">🚫 Oculto</span><?php endif; ?>
                                            <?php if (!empty($__cardPromo['ribbon_text'])): ?><span class="mini-badge promo">🏷️ <?php echo htmlspecialchars($__cardPromo['ribbon_text'], ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
                                            <?php if (!empty($item['is_weekly_special'])): ?><span class="mini-badge dest">⭐ <?php echo htmlspecialchars((string)($item['weekly_special_text'] ?: 'Destacado'), ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
                                            <?php if ($__cardCal['state'] === 'active'): ?><span class="mini-badge cal-active">📅 <?php echo htmlspecialchars($__cardCal['badge_text'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php elseif ($__cardCal['state'] === 'scheduled'): ?><span class="mini-badge cal-sched">⏳ <?php echo htmlspecialchars($__cardCal['badge_text'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php elseif ($__cardCal['state'] === 'expired'): ?><span class="mini-badge cal-exp">🔒 <?php echo htmlspecialchars($__cardCal['badge_text'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($item['is_secret_menu'])): ?><span class="mini-badge sec">🕵️ Secreta</span><?php endif; ?>
                                            <?php if ($__isVegCard): ?><span class="mini-badge veg-sin-carne" title="Sin carnes">🥬 Vegetariana</span><?php endif; ?>
                                            <?php if (!empty($item['has_vegan_option'])): ?><span class="mini-badge veg">🌿 Vegana</span><?php endif; ?>
                                            <?php if (!empty($item['no_delivery'])): ?><span class="mini-badge nodel">🎟️ Sin retiro ni envío</span><?php endif; ?>
                                            <?php if ($__exBadgeTxt !== ''): ?><span class="mini-badge hid" title="Extras desactivados en esta pizza">🚫 <?php echo htmlspecialchars($__exBadgeTxt, ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
                                        </div>
                                        <span class="item-card-edit-hint">✎ Tocar para editar</span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$hasActiveAny): ?>
                        <p class="note" style="padding:18px 20px;">No hay productos activos en este momento.</p>
                    <?php endif; ?>
                    <p id="edit-items-empty" class="note" style="display:none;padding:18px 20px;text-align:center;">No hay productos que coincidan con el filtro seleccionado.</p>
                </div>
            </details>

            <!-- 5. Archivo de Productos (pizzas de la semana pasadas o productos discontinuados sin borrar) -->
            <details id="archived-items-details">
                <summary>📦 Archivo de productos (<?php echo (int)$archived_items_count; ?>)</summary>
                <p class="note" style="padding:14px 20px 6px;">
                    Acá se guardan las pizzas de la semana que ya pasaron o productos que no estás trabajando.
                    Quedan ocultos al público y fuera de tu lista activa, pero conservan su foto, descripción, precio y variantes para volver a usarlos cuando quieras.
                </p>

                <!-- Barra de exportación CSV de Pizzas de la semana con DeepSeek IA -->
                <div style="margin:8px 20px 14px;padding:12px 14px;background:#fff7ed;border:1.5px solid #fdba74;border-radius:10px;display:flex;flex-direction:column;gap:10px;">
                    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;">
                        <div style="font-size:0.86rem;color:#7c2d12;line-height:1.45;flex:1 1 260px;">
                            <strong>📥 Exportar historial de Pizzas de la semana (CSV)</strong>
                            <span style="display:inline-block;background:#ffedd5;color:#9a3412;padding:1px 7px;border-radius:999px;font-weight:700;font-size:0.75rem;margin-left:4px;">
                                <?php echo (int)$weekly_export_archived_cnt; ?> archivadas<?php if ($weekly_export_active_cnt > 0): ?> + <?php echo (int)$weekly_export_active_cnt; ?> activa<?php endif; ?>
                            </span><br>
                            Incluye semana <em>(Jue–Dom)</em>, nombre, foto, precio, descripción, ingredientes extraídos
                            <?php if ($deepseek_cfg['is_ready']): ?>
                                <span style="display:inline-block;background:#dcfce7;color:#166534;padding:1px 7px;border-radius:999px;font-weight:700;font-size:0.75rem;">🤖 DeepSeek IA activo</span>
                            <?php else: ?>
                                <span style="display:inline-block;background:#fef3c7;color:#92400e;padding:1px 7px;border-radius:999px;font-weight:700;font-size:0.75rem;">Parser local (sin key DeepSeek)</span>
                            <?php endif; ?>
                            y columna vacía <em>Unidades vendidas</em>.
                        </div>
                        <form method="POST" action="editor.php" id="weekly-csv-export-form" style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:0;">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="action" value="export_weekly_pizzas_csv">
                            <label style="display:inline-flex;align-items:center;gap:6px;font-size:0.82rem;font-weight:600;color:#7c2d12;cursor:pointer;margin:0;">
                                <input type="checkbox" name="include_active" value="1" checked style="width:auto;min-height:auto;margin:0;">
                                Incluir activa
                            </label>
                            <label style="display:inline-flex;align-items:center;gap:6px;font-size:0.82rem;font-weight:600;color:#7c2d12;cursor:pointer;margin:0;">
                                <input type="checkbox" name="include_all_archived" value="1" style="width:auto;min-height:auto;margin:0;">
                                Todos los archivados (<?php echo (int)$archived_items_count; ?>)
                            </label>
                            <button type="submit" id="btn-export-weekly-csv" style="margin:0;background:#c2410c;border-color:#9a3412;box-shadow:2px 2px 0 #9a3412;padding:8px 14px;font-size:0.86rem;">
                                📥 Descargar CSV
                            </button>
                        </form>
                    </div>
                    <div id="weekly-csv-export-status" style="display:none;font-size:0.82rem;font-weight:600;padding:7px 10px;border-radius:7px;"></div>
                </div>

                <?php if ($archived_items_count > 0): ?>
                    <div class="edit-cat-toolbar">
                        <button type="button" class="edit-cat-pill edit-veg-pill" id="arch-items-only-veg" aria-pressed="false" title="Ver solo pizzas archivadas sin carnes (pueden incluir queso, huevo o miel)">🥬 Solo pizzas vegetarianas</button>
                        <input type="search" id="arch-items-search" class="edit-cat-search" placeholder="🔎 Buscar en archivados...">
                    </div>
                    <div id="archived-items-by-cat">
                    <?php foreach ($categories as $__ac):
                        $__acid  = (int)$__ac['id'];
                        $aItems  = $archived_items_by_category[$__acid] ?? [];
                        if (empty($aItems)) continue;
                    ?>
                        <div class="edit-cat-group">
                            <div class="edit-cat-heading" style="background:#f1f5f9;border-left-color:#64748b;color:#334155;">
                                <span><?php echo htmlspecialchars((string)$__ac['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="cat-count" style="color:#475569;border-color:#cbd5e1;"><?php echo count($aItems); ?></span>
                            </div>
                            <div class="item-grid">
                                <?php foreach ($aItems as $ait):
                                    $__aid = (int)$ait['id'];
                                    $__isWkCand = rrbbIsWeeklyPizzaCandidate($ait, $weekly_pizza_meta, true);
                                    $__wkThu    = (string)($weekly_pizza_meta[(string)$__aid]['week_start'] ?? ($inferred_weekly_weeks[$__aid] ?? ''));
                                    $__wkLbl    = $__wkThu !== '' ? rrbbFormatWeekFromThursday($__wkThu) : 'Sin semana';
                                    $__wkIsManual = !empty($weekly_pizza_meta[(string)$__aid]['week_start']);
                                    $__isArchVegCard = $evalCardVeg($ait, (string)$__ac['name'], true);
                                    $__archPromo     = rrbbGetItemDiscountSummary($ait, $variants[$__aid] ?? []);
                                ?>
                                    <div class="item-card is-hidden-item archived-card"
                                         data-id="<?php echo $__aid; ?>"
                                         data-name-lower="<?php echo htmlspecialchars(mb_strtolower((string)$ait['name'], 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?>"
                                         data-is-veg-pizza="<?php echo $__isArchVegCard ? '1' : '0'; ?>"
                                         style="cursor:default;">
                                        <img src="<?php echo htmlspecialchars($ait['image_url'] ?: 'https://via.placeholder.com/150?text=Sin+Imagen', ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars((string)$ait['name'], ENT_QUOTES, 'UTF-8'); ?>" loading="lazy">
                                        <h3><?php echo htmlspecialchars((string)$ait['name'], ENT_QUOTES, 'UTF-8'); ?></h3>
                                        <div class="item-card-badges">
                                            <span class="mini-badge cat">$<?php echo number_format((float)$ait['price'], 0, ',', '.'); ?></span>
                                            <?php if (!empty($__archPromo['ribbon_text'])): ?><span class="mini-badge promo">🏷️ <?php echo htmlspecialchars($__archPromo['ribbon_text'], ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
                                            <span class="mini-badge hid">📦 Archivado</span>
                                            <?php if (!empty($ait['no_delivery'])): ?><span class="mini-badge nodel">🎟️ Sin entrega</span><?php endif; ?>
                                            <?php if ($__isArchVegCard): ?><span class="mini-badge veg-sin-carne" title="Sin carnes">🥬 Vegetariana</span><?php endif; ?>
                                            <?php if (!empty($ait['has_vegan_option'])): ?><span class="mini-badge veg">🌿 Vegana</span><?php endif; ?>
                                        </div>
                                        <?php if ($__isWkCand): ?>
                                            <div style="padding:0 8px 6px;font-size:0.74rem;color:#475569;">
                                                <div title="<?php echo $__wkIsManual ? 'Semana guardada' : 'Semana estimada automáticamente'; ?>">
                                                    📅 <strong><?php echo htmlspecialchars($__wkLbl, ENT_QUOTES, 'UTF-8'); ?></strong>
                                                </div>
                                                <details style="margin-top:4px;border:none;box-shadow:none;background:transparent;">
                                                    <summary style="padding:2px 0;font-size:0.72rem;background:transparent;color:#1A5FBF;border:none;font-family:inherit;font-weight:700;cursor:pointer;">✎ Cambiar semana</summary>
                                                    <form method="POST" style="display:flex;gap:4px;margin-top:4px;align-items:center;">
                                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                        <input type="hidden" name="action" value="save_weekly_pizza_week">
                                                        <input type="hidden" name="id" value="<?php echo $__aid; ?>">
                                                        <input type="date" name="week_date" value="<?php echo htmlspecialchars($__wkThu, ENT_QUOTES, 'UTF-8'); ?>" required style="flex:1;min-width:0;padding:3px 4px;font-size:0.72rem;border:1px solid #cbd5e1;border-radius:4px;">
                                                        <button type="submit" style="padding:3px 7px;font-size:0.72rem;margin:0;border-radius:4px;background:#1A5FBF;color:#fff;border:none;box-shadow:none;cursor:pointer;">OK</button>
                                                    </form>
                                                </details>
                                            </div>
                                        <?php endif; ?>
                                        <div class="archive-card-actions">
                                            <form method="POST">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="action" value="unarchive_item">
                                                <input type="hidden" name="id" value="<?php echo $__aid; ?>">
                                                <input type="hidden" name="make_visible" value="1">
                                                <button type="submit" class="archive-btn restore-vis">♻️ Restaurar (visible)</button>
                                            </form>
                                            <form method="POST">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="action" value="unarchive_item">
                                                <input type="hidden" name="id" value="<?php echo $__aid; ?>">
                                                <input type="hidden" name="make_visible" value="0">
                                                <button type="submit" class="archive-btn restore-hid">↩️ Restaurar (oculto)</button>
                                            </form>
                                            <div class="archive-btn-row">
                                                <button type="button" class="archive-btn edit-mini" onclick="openModal(<?php echo $__aid; ?>)">✎ Editar</button>
                                                <form method="POST" onsubmit="return confirm('¿Eliminar definitivamente «<?php echo htmlspecialchars((string)$ait['name'], ENT_QUOTES, 'UTF-8'); ?>»? Esta acción no se puede deshacer.');">
                                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                                    <input type="hidden" name="action" value="delete_item">
                                                    <input type="hidden" name="id" value="<?php echo $__aid; ?>">
                                                    <button type="submit" class="archive-btn del-mini" title="Eliminar definitivamente">🗑</button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <p id="arch-items-empty" class="note" style="display:none;padding:18px 20px;text-align:center;">No hay productos archivados que coincidan con el filtro.</p>
                    </div>
                <?php else: ?>
                    <p class="note" style="padding:10px 20px 20px;">Todavía no hay productos archivados. Podés archivar cualquier producto con el ícono <strong>📦</strong> en la tabla de categorías o desde el botón <strong>📦 Archivar</strong> dentro de su ficha.</p>
                <?php endif; ?>
            </details>

            <!-- Modal de Edición -->
            <div class="modal" id="edit-item-modal">
                <div class="modal-content">
                    <span class="modal-close" onclick="closeModal()">×</span>
                    <div class="modal-form" id="modal-form-content"></div>
                </div>
            </div>

            <!-- Modal de Confirmación para Eliminar Categoría con Productos -->
            <div class="modal" id="delete-cat-modal">
                <div class="modal-content" style="max-width:460px;">
                    <span class="modal-close" onclick="closeDeleteCatModal()">×</span>
                    <h3 style="margin-bottom:10px;font-family:var(--font-display);color:var(--rojo);font-size:1.5rem;">⚠️ Eliminar Categoría</h3>
                    <p id="delete-cat-modal-msg" style="font-size:0.95rem;line-height:1.5;color:var(--marron);margin-bottom:18px;"></p>
                    <div style="display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap;">
                        <button type="button" onclick="closeDeleteCatModal()" style="background:#6b7280;border-color:#4b5563;box-shadow:2px 2px 0 #4b5563;">Cancelar</button>
                        <button type="button" id="btn-confirm-delete-cat" style="background:var(--rojo);border-color:var(--rojo-d);">Sí, eliminar categoría y productos</button>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($active_editor_tab === 'carta'): ?>
    <!-- Modal de Recorte 1:1 -->
    <div id="crop-modal">
        <div id="crop-modal-inner">
            <h4>Recortar imagen (cuadrado 1:1)</h4>
            <div id="crop-container">
                <img id="crop-image" src="" alt="Recortar">
            </div>
            <div id="crop-modal-actions">
                <button id="btn-crop-cancel" type="button">Cancelar</button>
                <button id="btn-crop-confirm" type="button">✔ Usar imagen recortada</button>
            </div>
        </div>
    </div>

    <script>
        const ALL_ITEMS            = <?php echo json_encode($menu_items, JSON_UNESCAPED_UNICODE); ?> || [];
        const ALL_CATS             = <?php echo json_encode($categories, JSON_UNESCAPED_UNICODE); ?> || [];
        const ALL_VARIANTS         = <?php echo json_encode($variants, JSON_UNESCAPED_UNICODE); ?> || {};
        const ALL_EXTRAS           = <?php echo json_encode($editor_available_extras, JSON_UNESCAPED_UNICODE); ?> || [];
        const ITEM_EXCLUDED_EXTRAS = <?php echo json_encode($item_excluded_extras_map, JSON_UNESCAPED_UNICODE); ?> || {};
        const ITEM_FILTER_INGS     = <?php echo json_encode($item_filter_ingredients_map, JSON_UNESCAPED_UNICODE); ?> || {};
        const ARCHIVE_FILTER_VOCAB = <?php echo json_encode($archive_filter_vocab, JSON_UNESCAPED_UNICODE); ?> || [];
        const DEEPSEEK_READY       = <?php echo !empty($deepseek_cfg['is_ready']) ? 'true' : 'false'; ?>;
        const CSRF_TOKEN           = <?php echo json_encode($_SESSION['csrf_token']); ?>;
        const SERVER_TODAY_YMD     = <?php echo json_encode($editor_today_ymd); ?>;

        var _scheduleAllDays = <?php echo json_encode(array_keys($days_of_week), JSON_UNESCAPED_UNICODE); ?>;
        var _scheduleAllAbbr = <?php echo json_encode(array_values($days_of_week), JSON_UNESCAPED_UNICODE); ?>;

        function escAttr(s) {
            return String(s ?? '')
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
        }

        function isPizzaCategoryId(catId) {
            const c = ALL_CATS.find(x => String(x.id) === String(catId));
            if (!c || !c.name) return false;
            const nm = String(c.name).toLowerCase();
            return nm.indexOf('pizza') !== -1 || nm.indexOf('secreta') !== -1;
        }

        function buildArchivoFilterConfigHtml(initialList) {
            const valStr = Array.isArray(initialList) ? initialList.join(', ') : '';
            return `
                <div class="archivo-filter-config-box" style="margin:10px 0 12px;padding:10px 12px;border:1px dashed #d97706;border-radius:8px;background:#fffbeb;">
                    <input type="hidden" name="archivo_filter_ingredients_touched" value="0" class="archivo-filter-touched">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:6px;">
                        <label style="margin:0;font-weight:700;color:#92400e;">🏷️ Ingredientes simplificados para el Archivo (DeepSeek IA)</label>
                        <button type="button" class="btn-ai-extract-filter" style="margin:0;padding:5px 10px;font-size:0.8rem;border-radius:6px;background:#1e40af;color:#fff;border-color:#1e3a8a;box-shadow:none;">🤖 Reconocer con DeepSeek</button>
                    </div>
                    <input type="text" name="archivo_filter_ingredients" class="archivo-filter-input" value="${escAttr(valStr)}" placeholder="Ej: Muzzarella, Queso azul, Rúcula (separados por coma)">
                    <div class="archivo-filter-chips" style="display:flex;flex-wrap:wrap;gap:5px;margin-top:6px;"></div>
                    <p class="archivo-filter-status note" style="margin:5px 0 0;color:#78350f;">Al salir de la descripción (si está vacío), la IA sugiere los términos genéricos que usa el Archivo.</p>
                </div>`;
        }

        function bindArchivoFilterBox(boxEl, catSelectEl, formEl) {
            if (!boxEl || !formEl) return;
            const inputEl   = boxEl.querySelector('.archivo-filter-input');
            const touchedEl = boxEl.querySelector('.archivo-filter-touched');
            const btnAi     = boxEl.querySelector('.btn-ai-extract-filter');
            const chipsBox  = boxEl.querySelector('.archivo-filter-chips');
            const statusEl  = boxEl.querySelector('.archivo-filter-status');
            const nameEl    = formEl.querySelector('input[name="name"]');
            const descEl    = formEl.querySelector('textarea[name="description"]');

            function parseCsvTags(str) {
                return String(str || '').split(/[,;\r\n]+/).map(s => s.trim()).filter(Boolean);
            }

            function renderChips() {
                if (!chipsBox || !inputEl) return;
                const cur = parseCsvTags(inputEl.value);
                const curLow = new Set(cur.map(x => x.toLowerCase()));
                const pool = [];
                const seenPool = new Set();
                cur.concat(ARCHIVE_FILTER_VOCAB.slice(0, 20)).forEach(t => {
                    const k = String(t).toLowerCase();
                    if (!k || seenPool.has(k)) return;
                    seenPool.add(k);
                    pool.push(t);
                });
                chipsBox.innerHTML = '';
                pool.forEach(tag => {
                    const active = curLow.has(String(tag).toLowerCase());
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.textContent = (active ? '✓ ' : '+ ') + tag;
                    b.style.cssText = active
                        ? 'margin:0;padding:3px 9px;font-size:0.74rem;border-radius:999px;background:#b45309;color:#fff;border:1px solid #92400e;box-shadow:none;cursor:pointer;'
                        : 'margin:0;padding:3px 9px;font-size:0.74rem;border-radius:999px;background:#fff;color:#78350f;border:1px solid #fcd34d;box-shadow:none;cursor:pointer;';
                    b.addEventListener('click', function () {
                        const list = parseCsvTags(inputEl.value);
                        const tl = String(tag).toLowerCase();
                        const idx = list.findIndex(x => x.toLowerCase() === tl);
                        if (idx >= 0) list.splice(idx, 1);
                        else list.push(tag);
                        inputEl.value = list.join(', ');
                        if (touchedEl) touchedEl.value = '1';
                        renderChips();
                    });
                    chipsBox.appendChild(b);
                });
            }

            if (inputEl) {
                inputEl.addEventListener('input', function () {
                    if (touchedEl) touchedEl.value = '1';
                    renderChips();
                });
            }

            let inFlight = false;
            async function runExtract(force) {
                if (inFlight || !btnAi) return;
                const nm = nameEl ? nameEl.value.trim() : '';
                const ds = descEl ? descEl.value.trim() : '';
                if (!ds && !nm) {
                    if (statusEl) {
                        statusEl.textContent = 'Ingresá primero una descripción para reconocer ingredientes.';
                        statusEl.style.color = '#b91c1c';
                    }
                    return;
                }
                inFlight = true;
                btnAi.disabled = true;
                if (statusEl) {
                    statusEl.textContent = DEEPSEEK_READY ? 'Reconociendo ingredientes con DeepSeek…' : 'Simplificando ingredientes…';
                    statusEl.style.color = '#1e40af';
                }
                try {
                    const fd = new FormData();
                    fd.append('csrf_token', CSRF_TOKEN);
                    fd.append('action', 'extract_filter_ingredients_ai');
                    fd.append('name', nm);
                    fd.append('description', ds);
                    if (force) fd.append('force', '1');
                    const res = await fetch('editor.php', { method: 'POST', body: fd, credentials: 'same-origin' });
                    const data = await res.json();
                    if (!res.ok || !data || !data.ok) {
                        throw new Error((data && data.error) || 'No se pudieron reconocer los ingredientes.');
                    }
                    const ings = Array.isArray(data.ingredients) ? data.ingredients : [];
                    if (inputEl) inputEl.value = ings.join(', ');
                    if (touchedEl) touchedEl.value = '1';
                    renderChips();
                    if (statusEl) {
                        if (data.warning) {
                            statusEl.textContent = data.warning;
                            statusEl.style.color = '#b45309';
                        } else {
                            statusEl.textContent = '✓ Reconocidos ' + ings.length + ' ingredientes (' + (data.source === 'cache' ? 'caché' : 'DeepSeek') + '). Guardá el producto para conservarlos.';
                            statusEl.style.color = '#166534';
                        }
                    }
                } catch (err) {
                    if (statusEl) {
                        statusEl.textContent = (err && err.message) ? err.message : 'Error al consultar DeepSeek.';
                        statusEl.style.color = '#b91c1c';
                    }
                } finally {
                    inFlight = false;
                    btnAi.disabled = false;
                }
            }

            if (btnAi) {
                btnAi.addEventListener('click', function () { runExtract(true); });
            }
            if (descEl) {
                descEl.addEventListener('blur', function () {
                    if (catSelectEl && !isPizzaCategoryId(catSelectEl.value)) return;
                    if (touchedEl && touchedEl.value === '1') return;
                    if (inputEl && inputEl.value.trim() !== '') return;
                    if (descEl.value.trim().length < 12) return;
                    runExtract(false);
                });
            }

            function syncVisibility() {
                const isPz = !catSelectEl || isPizzaCategoryId(catSelectEl.value);
                boxEl.style.display = isPz ? '' : 'none';
                if (inputEl) inputEl.disabled = !isPz;
                if (touchedEl) touchedEl.disabled = !isPz;
            }
            if (catSelectEl) {
                catSelectEl.addEventListener('change', syncVisibility);
            }
            syncVisibility();
            renderChips();
        }

        function buildExtrasConfigHtml(itemId) {
            if (!ALL_EXTRAS.length) return '';
            const exList = ITEM_EXCLUDED_EXTRAS[String(itemId)] || [];
            const disableAll = exList.indexOf('*') !== -1 || exList.indexOf('all') !== -1;
            const excludedSet = new Set(exList.map(String));

            const pillsHtml = ALL_EXTRAS.map(ex => {
                const checked = !disableAll && !excludedSet.has(String(ex.id));
                const priceNum = Number(ex.price || 0);
                const priceFmt = priceNum.toLocaleString('es-AR', { maximumFractionDigits: 0 });
                return `
                    <label style="display:inline-flex;align-items:center;gap:6px;font-size:0.84rem;font-weight:600;color:#1e293b;background:#fff;border:1px solid #cbd5e1;border-radius:999px;padding:5px 11px;cursor:pointer;margin:0;">
                        <input type="checkbox" name="allowed_extra_ids[]" value="${Number(ex.id)}" class="extras-single-chk" ${checked ? 'checked' : ''} ${disableAll ? 'disabled' : ''} style="width:auto;min-height:auto;margin:0;">
                        ${escAttr(ex.name)}
                        <span style="color:#64748b;font-weight:500;">(+$${priceFmt})</span>
                    </label>`;
            }).join('');

            return `
                <div class="extras-config-box" style="margin:12px 0;padding:12px;border:1px dashed #93c5fd;border-radius:8px;background:#f8fbff;">
                    <input type="hidden" name="extras_config_present" value="1">
                    <label style="margin-top:0;display:block;">Extras permitidos en esta pizza:</label>
                    <p class="note" style="margin:2px 0 8px;">Destildá un extra para ocultarlo en este producto (ej: Anchoas en la Marinara) o marcá «Sin ningún extra» para pizzas dulces / de postre.</p>
                    <label style="display:inline-flex;align-items:center;gap:7px;font-size:0.86rem;font-weight:700;color:#991b1b;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:6px 10px;cursor:pointer;margin:0 0 10px;">
                        <input type="checkbox" name="disable_all_extras" value="1" class="extras-disable-all" ${disableAll ? 'checked' : ''} style="width:auto;min-height:auto;margin:0;">
                        🚫 Sin ningún extra (ej. pizza dulce / postre)
                    </label>
                    <div class="extras-check-grid" style="display:flex;flex-wrap:wrap;gap:8px;${disableAll ? 'opacity:0.45;' : ''}">
                        ${pillsHtml}
                    </div>
                </div>`;
        }

        function bindExtrasConfigBox(boxEl, catSelectEl) {
            if (!boxEl) return;
            const allChk  = boxEl.querySelector('.extras-disable-all');
            const grid    = boxEl.querySelector('.extras-check-grid');
            const singles = boxEl.querySelectorAll('.extras-single-chk');

            function syncDisableAll() {
                if (!allChk) return;
                const off = allChk.checked;
                singles.forEach(ch => { ch.disabled = off; });
                if (grid) grid.style.opacity = off ? '0.45' : '1';
            }
            if (allChk) {
                allChk.addEventListener('change', syncDisableAll);
                syncDisableAll();
            }

            if (catSelectEl) {
                function syncVisibility() {
                    boxEl.style.display = isPizzaCategoryId(catSelectEl.value) ? '' : 'none';
                }
                catSelectEl.addEventListener('change', syncVisibility);
                syncVisibility();
            }
        }

        function isStoreCategoryId(catId, selectEl) {
            const c = ALL_CATS.find(x => String(x.id) === String(catId));
            let nm = (c && c.name) ? String(c.name) : '';
            if (!nm && selectEl && selectEl.selectedIndex >= 0) {
                const opt = selectEl.options[selectEl.selectedIndex];
                if (opt) nm = String(opt.textContent || '');
            }
            return nm.toLowerCase().indexOf('tienda') !== -1;
        }

        function buildStoreDeliveryConfigHtml(noDelivery) {
            return `
                <div class="store-delivery-config-box" style="margin:12px 0;padding:12px;border:1px dashed #38bdf8;border-radius:8px;background:#f0f9ff;">
                    <label style="margin-top:0;display:block;">Opciones de Tienda — Entrega:</label>
                    <label style="display:inline-flex;align-items:center;gap:7px;font-size:0.86rem;font-weight:700;color:#0369a1;background:#fff;border:1px solid #bae6fd;border-radius:8px;padding:7px 11px;cursor:pointer;margin:4px 0 6px;">
                        <input type="checkbox" name="no_delivery" value="1" class="store-no-delivery-chk" ${noDelivery ? 'checked' : ''} style="width:auto;min-height:auto;margin:0;">
                        🎟️ No requiere retiro ni envío (ej. preventa de evento, entrada o servicio)
                    </label>
                    <p class="note" style="margin:2px 0 0;">En la tienda no pedirá modalidad de entrega ni dirección, salvo que el cliente lo combine con productos físicos.</p>
                </div>`;
        }

        function bindStoreDeliveryBox(boxEl, catSelectEl) {
            if (!boxEl || !catSelectEl) return;
            const chk = boxEl.querySelector('.store-no-delivery-chk');
            function syncVisibility() {
                const isStore = isStoreCategoryId(catSelectEl.value, catSelectEl);
                boxEl.style.display = isStore ? '' : 'none';
                if (chk) chk.disabled = !isStore;
            }
            catSelectEl.addEventListener('change', syncVisibility);
            syncVisibility();
        }

        // ── Toggles de opciones (acotados siempre a SU propio formulario: Add o Modal Edit) ──
        function setupOptionToggle(selector) {
            const toggle = selector.querySelector('.option-toggle');
            const input  = selector.parentNode.querySelector('input[type="hidden"]');
            const form   = selector.closest('form');
            if (!toggle || !input || !form) return;

            toggle.addEventListener('click', () => {
                toggle.classList.toggle('active');
                const isActive = toggle.classList.contains('active');
                input.disabled = !isActive;

                if (toggle.dataset.option === 'is_weekly_special') {
                    const textWrap = form.querySelector('.weekly-special-text-wrap');
                    if (textWrap) {
                        textWrap.style.display = isActive ? 'block' : 'none';
                    }
                }
            });

            toggle.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    toggle.click();
                }
            });
        }
        document.querySelectorAll('.toggle-selector').forEach(setupOptionToggle);

        function setupImageUrlPreview(input) {
            if (!input) return;
            input.addEventListener('input', function(e) {
                const url = e.target.value.trim();
                const existingPreview = input.parentNode.querySelector('img.url-preview-img');
                if (existingPreview) existingPreview.remove();
                if (url && /^https?:\/\//i.test(url)) {
                    const preview = document.createElement('img');
                    preview.className = 'url-preview-img';
                    preview.style.cssText = 'max-width:100%;max-height:160px;object-fit:contain;border-radius:8px;margin:8px 0;display:block;';
                    preview.src = url;
                    input.parentNode.insertBefore(preview, input.nextSibling);
                }
            });
        }
        document.querySelectorAll('input[name="image_url"]').forEach(setupImageUrlPreview);

        // ── Variantes con precio propio ──
        function variantRowHtml(name = '', price = '', desc = '', comparePrice = '') {
            return `
                <div class="variant-row" style="display:flex;gap:6px;margin-bottom:6px;flex-wrap:wrap;align-items:center;">
                    <input type="text"   name="variant_names[]"          placeholder="Nombre (ej. Queso Azul)" value="${escAttr(name)}" style="flex:1;min-width:130px;max-width:none;">
                    <input type="number" name="variant_prices[]"         step="0.01" min="0.01" placeholder="Precio" value="${escAttr(price)}" style="width:105px;max-width:105px;">
                    <input type="number" name="variant_compare_prices[]" step="0.01" min="0.01" placeholder="Tachado (opc.)" value="${escAttr(comparePrice)}" style="width:118px;max-width:118px;">
                    <input type="text"   name="variant_descriptions[]"   placeholder="Descripción (opcional)" value="${escAttr(desc)}" style="flex:2;min-width:140px;max-width:none;">
                    <button type="button" onclick="this.parentElement.remove()" style="padding:7px 12px;font-size:13px;background:#6b7280;border-color:#4b5563;box-shadow:none;">✕</button>
                </div>`;
        }
        function addVariantRow(containerId) {
            const container = document.getElementById(containerId);
            if (!container) return;
            const div = document.createElement('div');
            div.innerHTML = variantRowHtml();
            container.appendChild(div.firstElementChild);
        }

        // ── Vista previa y validación en vivo de precio tachado / descuento ──
        function initPricePromoBox(form) {
            if (!form) return;
            const priceEl   = form.querySelector('input[name="price"]');
            const compareEl = form.querySelector('input[name="compare_at_price"]');
            const previewEl = form.querySelector('.discount-preview-bar');
            if (!priceEl || !compareEl || !previewEl) return;

            const fmtMoney = function(val) {
                const n = Math.round((Number(val) || 0) * 100) / 100;
                const d = Number.isInteger(n) ? 0 : 2;
                return '$' + n.toLocaleString('es-AR', { minimumFractionDigits: d, maximumFractionDigits: d });
            };

            const render = function(showErrorState) {
                const saleVal = parseFloat(priceEl.value);
                const rawCmp  = (compareEl.value || '').trim();
                previewEl.classList.remove('is-active', 'is-error');

                if (rawCmp === '') {
                    compareEl.setCustomValidity('');
                    compareEl.removeAttribute('aria-invalid');
                    previewEl.innerHTML = '<span>Sin descuento configurado: se muestra solo el precio de venta.</span>';
                    return;
                }

                const cmpVal = parseFloat(rawCmp);
                if (isNaN(cmpVal) || cmpVal <= 0) {
                    if (showErrorState) {
                        compareEl.setAttribute('aria-invalid', 'true');
                        previewEl.classList.add('is-error');
                        previewEl.innerHTML = '<span>⚠️ Ingresá un precio anterior válido mayor a $0.</span>';
                    }
                    return;
                }

                if (!isNaN(saleVal) && saleVal > 0 && cmpVal <= saleVal) {
                    if (showErrorState) {
                        compareEl.setAttribute('aria-invalid', 'true');
                        previewEl.classList.add('is-error');
                        previewEl.innerHTML = '<span>⚠️ El precio anterior (' + fmtMoney(cmpVal) + ') debe ser mayor al precio de venta (' + fmtMoney(saleVal) + ').</span><button type="button" class="btn-clear-promo">✕ Quitar oferta</button>';
                        const clr = previewEl.querySelector('.btn-clear-promo');
                        if (clr) clr.addEventListener('click', function() { compareEl.value = ''; render(false); compareEl.focus(); });
                    }
                    return;
                }

                compareEl.setCustomValidity('');
                compareEl.removeAttribute('aria-invalid');

                if (!isNaN(saleVal) && saleVal > 0 && cmpVal > saleVal) {
                    const save = Math.round((cmpVal - saleVal) * 100) / 100;
                    const pct  = Math.round((save / cmpVal) * 100);
                    previewEl.classList.add('is-active');
                    previewEl.innerHTML =
                        '<span>Vista previa: <del style="color:#6b5847;">' + fmtMoney(cmpVal) + '</del> <strong>' + fmtMoney(saleVal) + '</strong>' +
                        (pct > 0 ? ' <span class="discount-preview-ribbon">-' + pct + '% OFF</span>' : '') +
                        ' · Ahorro ' + fmtMoney(save) + '</span>' +
                        '<button type="button" class="btn-clear-promo">✕ Quitar oferta</button>';
                    const clr = previewEl.querySelector('.btn-clear-promo');
                    if (clr) clr.addEventListener('click', function() { compareEl.value = ''; render(false); compareEl.focus(); });
                } else {
                    previewEl.innerHTML = '<span>Completá el precio de venta para calcular el descuento automático.</span>';
                }
            };

            priceEl.addEventListener('input', function() {
                compareEl.setCustomValidity('');
                compareEl.removeAttribute('aria-invalid');
                render(false);
            });
            compareEl.addEventListener('input', function() {
                compareEl.setCustomValidity('');
                compareEl.removeAttribute('aria-invalid');
                render(false);
            });
            priceEl.addEventListener('blur', function() { render(true); });
            compareEl.addEventListener('blur', function() { render(true); });
            render(true);
        }

        // ── Validaciones ──
        function validateItemForm(form) {
            if (form.dataset.skipValidate === '1') {
                delete form.dataset.skipValidate;
                return true;
            }
            const name     = form.querySelector('input[name="name"]').value.trim();
            const price    = parseFloat(form.querySelector('input[name="price"]').value);
            const category = form.querySelector('select[name="category_id"]').value;
            const imageUrl = form.querySelector('input[name="image_url"]').value.trim();

            if (!name) { alert('El nombre del producto es obligatorio.'); return false; }
            if (isNaN(price) || price <= 0) { alert('El precio debe ser mayor que 0.'); return false; }
            if (!category) { alert('Debes seleccionar una categoría.'); return false; }
            if (imageUrl && !/^https?:\/\//i.test(imageUrl)) {
                alert('La URL externa de la imagen debe comenzar con http:// o https://');
                return false;
            }
            const compareEl = form.querySelector('input[name="compare_at_price"]');
            if (compareEl) {
                compareEl.setCustomValidity('');
                compareEl.removeAttribute('aria-invalid');
                const rawCmp = (compareEl.value || '').trim();
                if (rawCmp !== '') {
                    const cmpVal = parseFloat(rawCmp);
                    if (isNaN(cmpVal) || cmpVal <= 0 || cmpVal <= price) {
                        const msg = 'El precio anterior (tachado) debe ser mayor al precio de venta.';
                        compareEl.setCustomValidity(msg);
                        compareEl.setAttribute('aria-invalid', 'true');
                        if (typeof compareEl.reportValidity === 'function') compareEl.reportValidity();
                        else alert(msg);
                        compareEl.focus();
                        return false;
                    }
                }
            }
            const varRows = form.querySelectorAll('.variant-row');
            for (let i = 0; i < varRows.length; i++) {
                const vNameEl  = varRows[i].querySelector('input[name="variant_names[]"]');
                const vPriceEl = varRows[i].querySelector('input[name="variant_prices[]"]');
                const vCmpEl   = varRows[i].querySelector('input[name="variant_compare_prices[]"]');
                if (!vCmpEl || !vPriceEl) continue;
                vCmpEl.setCustomValidity('');
                vCmpEl.removeAttribute('aria-invalid');
                const rawVCmp = (vCmpEl.value || '').trim();
                if (rawVCmp === '') continue;
                const vName  = vNameEl ? vNameEl.value.trim() : '';
                const vPrice = parseFloat(vPriceEl.value);
                if (!vName || isNaN(vPrice) || vPrice <= 0) continue;
                const vCmp = parseFloat(rawVCmp);
                if (isNaN(vCmp) || vCmp <= 0 || vCmp <= vPrice) {
                    const msg = 'El precio tachado de la variante "' + vName + '" debe ser mayor a su precio de venta.';
                    vCmpEl.setCustomValidity(msg);
                    vCmpEl.setAttribute('aria-invalid', 'true');
                    if (typeof vCmpEl.reportValidity === 'function') vCmpEl.reportValidity();
                    else alert(msg);
                    vCmpEl.focus();
                    return false;
                }
            }
            const fromEl  = form.querySelector('input[name="visible_from"]');
            const untilEl = form.querySelector('input[name="visible_until"]');
            if (fromEl && untilEl) {
                fromEl.setCustomValidity('');
                untilEl.setCustomValidity('');
                fromEl.removeAttribute('aria-invalid');
                untilEl.removeAttribute('aria-invalid');
                const fVal = (fromEl.value || '').trim();
                const uVal = (untilEl.value || '').trim();
                if (fVal && uVal && fVal > uVal) {
                    const msg = 'La fecha "Visible hasta" no puede ser anterior a "Visible desde".';
                    untilEl.setCustomValidity(msg);
                    untilEl.setAttribute('aria-invalid', 'true');
                    if (typeof untilEl.reportValidity === 'function') {
                        untilEl.reportValidity();
                    } else {
                        alert(msg);
                    }
                    untilEl.focus();
                    return false;
                }
            }
            return true;
        }

        function validateCategoryForm(form) {
            if (!form.querySelector('input[name="category_name"]').value.trim()) {
                alert('El nombre de la categoría es obligatorio.');
                return false;
            }
            return true;
        }

        function validateBusinessHoursForm(form) {
            const day       = form.querySelector('select[name="day_of_week"]').value;
            const startTime = form.querySelector('input[name="start_time"]').value;
            const endTime   = form.querySelector('input[name="end_time"]').value;
            if (!day || !startTime || !endTime) {
                alert('Día, hora de inicio y hora de fin son obligatorios.');
                return false;
            }
            if (startTime === endTime) {
                alert('La hora de inicio y fin no pueden ser exactamente la misma.');
                return false;
            }
            return true;
        }

        // ── Bulk Editor: -$1000 / +$1000, eliminar, visibilidad y drag & drop ──
        document.querySelectorAll('.bulk-raise-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var catId  = btn.dataset.category;
                var amount = parseFloat(btn.dataset.amount);
                var tbody  = document.querySelector('.bulk-sortable[data-category="' + catId + '"]');
                if (!tbody) return;
                tbody.querySelectorAll('input[name^="prices["]').forEach(function(input) {
                    var current = parseFloat(input.value) || 0;
                    var result  = current + amount;
                    input.value = (result < 0.01 ? 0.01 : result).toFixed(2);
                });
            });
        });

        function syncCategorySelects() {
            const sel = document.getElementById('add-item-cat-select');
            if (!sel) return;
            const prevVal = sel.value;
            sel.innerHTML = ALL_CATS.map(c =>
                `<option value="${Number(c.id)}">${escAttr(c.name)}</option>`
            ).join('');
            if (prevVal && ALL_CATS.some(c => String(c.id) === String(prevVal))) {
                sel.value = prevVal;
            }
            sel.dispatchEvent(new Event('change'));
        }

        (function() {
            var bulkCatContainer = document.getElementById('bulk-cat-sortable');
            if (!bulkCatContainer) return;
            Sortable.create(bulkCatContainer, {
                handle: '.bulk-cat-handle',
                animation: 150,
                onEnd: async function() {
                    var blocks = Array.from(bulkCatContainer.querySelectorAll('.bulk-cat-block[data-cat-id]'));
                    var order  = blocks.map(function(b) { return b.dataset.catId; });
                    // Reordenar también ALL_CATS en memoria
                    ALL_CATS.sort(function(a, b) {
                        return order.indexOf(String(a.id)) - order.indexOf(String(b.id));
                    });
                    syncCategorySelects();

                    var fd = new FormData();
                    fd.append('action',     'reorder_categories');
                    fd.append('order',      JSON.stringify(order));
                    fd.append('csrf_token', CSRF_TOKEN);
                    try {
                        var res  = await fetch('editor.php', { method: 'POST', body: fd });
                        var data = await res.json();
                        if (!data.ok) alert('Error al guardar orden de categorías: ' + (data.error || ''));
                    } catch (e) {
                        alert('Error de conexión al guardar el orden de categorías.');
                    }
                }
            });
        })();

        document.querySelectorAll('.bulk-delete-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var name = btn.dataset.name || 'este producto';
                if (!confirm('¿Marcar "' + name + '" para eliminar al guardar los precios?')) return;
                var row = btn.closest('tr');
                var chk = row.querySelector('.bulk-delete-input');
                chk.disabled = false;
                chk.checked  = true;
                row.style.opacity = '0.35';
                btn.disabled = true;
            });
        });

        document.querySelectorAll('.bulk-vis-btn').forEach(function(btn) {
            btn.addEventListener('click', async function() {
                var fd = new FormData();
                fd.append('action',     'toggle_visibility');
                fd.append('id',         btn.dataset.id);
                fd.append('csrf_token', CSRF_TOKEN);
                try {
                    var res  = await fetch('editor.php', { method: 'POST', body: fd });
                    var data = await res.json();
                    if (data.ok) {
                        var row = btn.closest('tr');
                        btn.textContent = data.is_visible ? '👁' : '🚫';
                        btn.title = data.is_visible ? 'Visible — clic para ocultar' : 'Oculto — clic para mostrar';
                        row.style.opacity = data.is_visible ? '' : '0.5';
                    } else {
                        alert('Error al cambiar visibilidad: ' + (data.error || ''));
                    }
                } catch (e) {
                    alert('Error de conexión al cambiar visibilidad.');
                }
            });
        });

        document.querySelectorAll('.bulk-sortable').forEach(function(tbody) {
            Sortable.create(tbody, {
                handle: '.bulk-drag-handle',
                animation: 150,
                onEnd: async function(evt) {
                    var rows  = Array.from(evt.to.querySelectorAll('tr[data-id]'));
                    var order = rows.map(function(r) { return r.dataset.id; });
                    var fd = new FormData();
                    fd.append('action',     'reorder_items');
                    fd.append('order',      JSON.stringify(order));
                    fd.append('csrf_token', CSRF_TOKEN);
                    try {
                        var res  = await fetch('editor.php', { method: 'POST', body: fd });
                        var data = await res.json();
                        if (!data.ok) alert('Error al guardar orden: ' + (data.error || ''));
                    } catch (e) {
                        alert('Error de conexión al guardar el orden.');
                    }
                }
            });
        });

        // ── Gestión unificada de Categorías: Agregar (+), Doble clic renombrar y Eliminar (✕) ──
        var _pendingDeleteCat = null;

        function closeDeleteCatModal() {
            var m = document.getElementById('delete-cat-modal');
            if (m) m.style.display = 'none';
            _pendingDeleteCat = null;
        }

        async function performDeleteCategory(catId, confirmWithItems, blockEl) {
            var fd = new FormData();
            fd.append('action',             'delete_category_ajax');
            fd.append('category_id',        String(catId));
            fd.append('confirm_with_items', confirmWithItems ? '1' : '');
            fd.append('csrf_token',         CSRF_TOKEN);

            try {
                var res  = await fetch('editor.php', { method: 'POST', body: fd });
                var data = await res.json();

                if (!data.ok && data.needs_confirm) {
                    var catObj  = ALL_CATS.find(function(c) { return String(c.id) === String(catId); });
                    var catName = catObj ? catObj.name : 'esta categoría';
                    openDeleteCatConfirmModal(catId, catName, data.count || 1, blockEl);
                    return;
                }

                if (!data.ok) {
                    alert(data.error || 'No se pudo eliminar la categoría.');
                    return;
                }

                closeDeleteCatModal();
                if (blockEl) blockEl.remove();

                var idx = ALL_CATS.findIndex(function(c) { return String(c.id) === String(catId); });
                if (idx !== -1) ALL_CATS.splice(idx, 1);
                syncCategorySelects();

                if (Array.isArray(data.deleted_item_ids) && data.deleted_item_ids.length > 0) {
                    var delSet = new Set(data.deleted_item_ids.map(String));
                    for (var i = ALL_ITEMS.length - 1; i >= 0; i--) {
                        if (delSet.has(String(ALL_ITEMS[i].id))) ALL_ITEMS.splice(i, 1);
                    }
                    document.querySelectorAll('#item-grid .item-card').forEach(function(card) {
                        if (delSet.has(String(card.dataset.id))) card.remove();
                    });
                }
            } catch (e) {
                alert('Error de conexión al eliminar la categoría.');
            }
        }

        function openDeleteCatConfirmModal(catId, catName, itemCount, blockEl) {
            _pendingDeleteCat = { catId: catId, blockEl: blockEl };
            var msgEl = document.getElementById('delete-cat-modal-msg');
            if (msgEl) {
                msgEl.innerHTML = 'La categoría <strong>«' + escAttr(catName) + '»</strong> contiene <strong>' +
                    Number(itemCount) + ' producto(s)</strong>.<br><br>' +
                    'Si confirmás la eliminación, se borrarán la categoría y todos los productos que están dentro de ella.';
            }
            var modal = document.getElementById('delete-cat-modal');
            if (modal) modal.style.display = 'flex';
        }

        document.getElementById('btn-confirm-delete-cat')?.addEventListener('click', function() {
            if (!_pendingDeleteCat) return;
            performDeleteCategory(_pendingDeleteCat.catId, true, _pendingDeleteCat.blockEl);
        });

        document.getElementById('delete-cat-modal')?.addEventListener('click', function(e) {
            if (e.target === this) closeDeleteCatModal();
        });

        function bindBulkCategoryTitle(titleSpan) {
            if (!titleSpan || titleSpan.dataset.boundDbl === '1') return;
            titleSpan.dataset.boundDbl = '1';

            titleSpan.addEventListener('dblclick', function(e) {
                e.preventDefault();
                e.stopPropagation();
                if (titleSpan.querySelector('input')) return;

                var catId       = titleSpan.dataset.catId;
                var currentName = titleSpan.textContent.trim();
                var block       = titleSpan.closest('.bulk-cat-block');
                var statusEl    = block ? block.querySelector('.bulk-cat-status') : null;

                var input = document.createElement('input');
                input.type      = 'text';
                input.className = 'cat-inline-edit-input';
                input.value     = currentName;
                input.maxLength = 120;

                titleSpan.textContent = '';
                titleSpan.appendChild(input);
                input.focus();
                input.select();

                var finished = false;
                async function commitRename(cancel) {
                    if (finished) return;
                    finished = true;
                    var nextName = input.value.trim();
                    if (cancel || !nextName || nextName === currentName) {
                        titleSpan.textContent = currentName;
                        return;
                    }
                    titleSpan.textContent = nextName;

                    var fd = new FormData();
                    fd.append('action',        'rename_category_ajax');
                    fd.append('category_id',   String(catId));
                    fd.append('category_name', nextName);
                    fd.append('csrf_token',    CSRF_TOKEN);
                    try {
                        var res  = await fetch('editor.php', { method: 'POST', body: fd });
                        var data = await res.json();
                        if (!data.ok) {
                            titleSpan.textContent = currentName;
                            alert(data.error || 'No se pudo renombrar la categoría.');
                            return;
                        }
                        var catObj = ALL_CATS.find(function(c) { return String(c.id) === String(catId); });
                        if (catObj) catObj.name = data.name;
                        syncCategorySelects();

                        var delBtn = block ? block.querySelector('.bulk-cat-del-btn') : null;
                        if (delBtn) delBtn.dataset.catName = data.name;

                        document.querySelectorAll('#item-grid .item-card[data-cat-id="' + catId + '"] .mini-badge.cat').forEach(function(b) {
                            b.textContent = data.name;
                        });

                        if (statusEl) {
                            statusEl.textContent = '✔ Guardado';
                            setTimeout(function() { statusEl.textContent = ''; }, 2000);
                        }
                    } catch (err) {
                        titleSpan.textContent = currentName;
                        alert('Error de conexión al renombrar la categoría.');
                    }
                }

                input.addEventListener('keydown', function(ke) {
                    if (ke.key === 'Enter') {
                        ke.preventDefault();
                        commitRename(false);
                    } else if (ke.key === 'Escape') {
                        ke.preventDefault();
                        commitRename(true);
                    }
                });
                input.addEventListener('blur', function() {
                    commitRename(false);
                });
            });
        }

        function bindBulkCategoryDeleteBtn(btn) {
            if (!btn || btn.dataset.boundDel === '1') return;
            btn.dataset.boundDel = '1';

            btn.addEventListener('click', function() {
                var catId   = btn.dataset.catId;
                var catName = btn.dataset.catName || 'esta categoría';
                var block   = btn.closest('.bulk-cat-block');
                var rowCnt  = block ? block.querySelectorAll('tbody.bulk-sortable tr[data-id]').length : 0;

                if (rowCnt > 0) {
                    openDeleteCatConfirmModal(catId, catName, rowCnt, block);
                } else {
                    performDeleteCategory(catId, false, block);
                }
            });
        }

        document.querySelectorAll('.bulk-cat-title').forEach(bindBulkCategoryTitle);
        document.querySelectorAll('.bulk-cat-del-btn').forEach(bindBulkCategoryDeleteBtn);

        (function() {
            var btnToggle = document.getElementById('btn-toggle-add-cat');
            var inlineBar = document.getElementById('add-cat-inline-bar');
            var nameInput = document.getElementById('new-cat-name-input');
            var btnSave   = document.getElementById('btn-save-new-cat');
            var btnCancel = document.getElementById('btn-cancel-new-cat');
            var container = document.getElementById('bulk-cat-sortable');
            if (!btnToggle || !inlineBar || !nameInput || !btnSave || !btnCancel || !container) return;

            btnToggle.addEventListener('click', function() {
                var show = (inlineBar.style.display === 'none');
                inlineBar.style.display = show ? 'block' : 'none';
                if (show) { nameInput.value = ''; nameInput.focus(); }
            });

            btnCancel.addEventListener('click', function() {
                inlineBar.style.display = 'none';
                nameInput.value = '';
            });

            async function createNewCategory() {
                var name = nameInput.value.trim();
                if (!name) { alert('Ingresá un nombre para la categoría.'); nameInput.focus(); return; }

                btnSave.disabled = true;
                var fd = new FormData();
                fd.append('action',        'add_category_ajax');
                fd.append('category_name', name);
                fd.append('csrf_token',    CSRF_TOKEN);

                try {
                    var res  = await fetch('editor.php', { method: 'POST', body: fd });
                    var data = await res.json();
                    if (!data.ok || !data.category) {
                        alert(data.error || 'No se pudo crear la categoría.');
                        btnSave.disabled = false;
                        return;
                    }

                    var cat = data.category;
                    ALL_CATS.push(cat);
                    syncCategorySelects();

                    var block = document.createElement('div');
                    block.className   = 'bulk-cat-block';
                    block.dataset.catId = String(cat.id);
                    block.style.marginBottom = '6px';
                    block.innerHTML =
                        '<div class="bulk-cat-header">' +
                            '<span class="bulk-cat-handle" title="Arrastrá para reordenar categorías" style="cursor:grab;color:#888;font-size:1.15rem;user-select:none;flex-shrink:0;">⠿</span>' +
                            '<span class="bulk-cat-title" data-cat-id="' + Number(cat.id) + '" title="Doble clic para cambiar el nombre de la categoría">' + escAttr(cat.name) + '</span>' +
                            '<span class="bulk-cat-status" style="font-size:0.78rem;color:#16a34a;font-weight:700;">✔ Creada</span>' +
                            '<span style="margin-left:auto;display:flex;align-items:center;gap:6px;">' +
                                '<button type="button" class="bulk-cat-del-btn" data-cat-id="' + Number(cat.id) + '" data-cat-name="' + escAttr(cat.name) + '" title="Eliminar categoría">✕</button>' +
                            '</span>' +
                        '</div>' +
                        '<div class="empty-cat-note">Categoría sin productos todavía — podés cargarle ítems desde «Agregar Nuevo Producto».</div>';

                    container.appendChild(block);
                    bindBulkCategoryTitle(block.querySelector('.bulk-cat-title'));
                    bindBulkCategoryDeleteBtn(block.querySelector('.bulk-cat-del-btn'));
                    setTimeout(function() {
                        var st = block.querySelector('.bulk-cat-status');
                        if (st) st.textContent = '';
                    }, 2200);

                    nameInput.value = '';
                    inlineBar.style.display = 'none';
                    block.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                } catch (err) {
                    alert('Error de conexión al crear la categoría.');
                }
                btnSave.disabled = false;
            }

            btnSave.addEventListener('click', createNewCategory);
            nameInput.addEventListener('keydown', function(ke) {
                if (ke.key === 'Enter') { ke.preventDefault(); createNewCategory(); }
                else if (ke.key === 'Escape') { ke.preventDefault(); btnCancel.click(); }
            });
        })();

        // El orden de productos se administra en «Categorías y Actualización Masiva».
        // La grilla inferior queda exclusivamente como acceso a las fichas individuales.

        // ── Modal de Edición de Producto (100% escapado contra comillas simples y dobles) ──
        function openModal(itemId) {
            const modal        = document.getElementById('edit-item-modal');
            const modalContent = document.getElementById('modal-form-content');
            const item         = ALL_ITEMS.find(i => String(i.id) === String(itemId));
            const itemVariants = ALL_VARIANTS[itemId] || [];
            if (!item) return;

            const isVis        = Number(item.is_visible) === 1;
            const isVeg        = Number(item.has_vegan_option) === 1;
            const isDest       = Number(item.is_weekly_special) === 1;
            const isSecret     = Number(item.is_secret_menu) === 1;
            const isNoDelivery = Number(item.no_delivery) === 1;
            const externalImgUrl = /^https?:\/\//i.test(item.image_url || '') ? item.image_url : '';
            const catOptionsHtml = ALL_CATS.map(c =>
                `<option value="${Number(c.id)}" ${Number(item.category_id) === Number(c.id) ? 'selected' : ''}>${escAttr(c.name)}</option>`
            ).join('');

            modalContent.innerHTML = `
                <h3 style="margin-bottom:12px;font-family:var(--font-display);color:var(--rojo);font-size:1.5rem;">Editar: ${escAttr(item.name)}</h3>
                <form method="POST" enctype="multipart/form-data" class="modal-form" onsubmit="return validateItemForm(this)">
                    <input type="hidden" name="csrf_token" value="${escAttr(CSRF_TOKEN)}">
                    <input type="hidden" name="action" value="update_item">
                    <input type="hidden" name="id" value="${Number(item.id)}">
                    <input type="hidden" name="existing_image" value="${escAttr(item.image_url || '')}">
                    <img class="current-item-img" src="${escAttr(item.image_url || 'https://via.placeholder.com/150?text=Sin+Imagen')}" alt="${escAttr(item.name)}">

                    <label>Nombre:</label>
                    <input type="text" name="name" value="${escAttr(item.name)}" required>

                    <fieldset class="price-promo-box" id="price-promo-edit-${Number(item.id)}">
                        <legend>💰 Precio y descuento (opcional)</legend>
                        <div class="price-promo-row">
                            <div class="price-promo-field">
                                <label for="edit-price-${Number(item.id)}">Precio de venta ($):</label>
                                <input type="number" id="edit-price-${Number(item.id)}" step="0.01" name="price" value="${escAttr(item.price)}" min="0.01" required>
                            </div>
                            <div class="price-promo-field">
                                <label for="edit-compare-price-${Number(item.id)}">Precio anterior / tachado ($) <small>(opcional)</small>:</label>
                                <input type="number" id="edit-compare-price-${Number(item.id)}" step="0.01" name="compare_at_price" value="${escAttr(item.compare_at_price !== null && item.compare_at_price !== undefined && Number(item.compare_at_price) > 0 ? item.compare_at_price : '')}" placeholder="Ej: 15000" min="0.01" aria-describedby="edit-discount-preview-${Number(item.id)}">
                            </div>
                        </div>
                        <div class="discount-preview-bar" id="edit-discount-preview-${Number(item.id)}" aria-live="polite"></div>
                    </fieldset>

                    <label>Categoría:</label>
                    <select name="category_id" required>${catOptionsHtml}</select>

                    <label>Descripción / Ingredientes:</label>
                    <textarea name="description" rows="3">${escAttr(item.description || '')}</textarea>
                    ${buildArchivoFilterConfigHtml(ITEM_FILTER_INGS[String(item.id)] || [])}

                    <label>Cambiar Imagen (Subir archivo y recortar 1:1):</label>
                    <input type="file" name="image" accept="image/*" class="crop-file-input">
                    <input type="hidden" name="cropped_image_data" class="cropped-data-field">
                    <div class="crop-preview-wrap" style="margin:4px 0 8px;min-height:0;"></div>

                    <label>O URL externa de imagen:</label>
                    <input type="url" name="image_url" value="${escAttr(externalImgUrl)}" placeholder="https://...">

                    <label>Texto alternativo SEO de la foto (opcional):</label>
                    <input type="text" name="image_alt" maxlength="220" value="${escAttr(item.image_alt || '')}" placeholder="Si queda vacío se arma solo con nombre e ingredientes">

                    <div class="toggle-group">
                        <div class="toggle-inputs">
                            <label>Visible:</label>
                            <div class="toggle-selector">
                                <div class="option-toggle ${isVis ? 'active' : ''}" data-option="is_visible" tabindex="0" role="button">V</div>
                            </div>
                            <input type="hidden" name="is_visible" value="1" ${!isVis ? 'disabled' : ''}>
                        </div>
                        <div class="toggle-inputs">
                            <label>Opción Vegana:</label>
                            <div class="toggle-selector">
                                <div class="option-toggle ${isVeg ? 'active' : ''}" data-option="has_vegan_option" tabindex="0" role="button">VG</div>
                            </div>
                            <input type="hidden" name="has_vegan_option" value="1" ${!isVeg ? 'disabled' : ''}>
                        </div>
                        <div class="toggle-inputs">
                            <label>Destacado (cinta):</label>
                            <div class="toggle-selector">
                                <div class="option-toggle ${isDest ? 'active' : ''}" data-option="is_weekly_special" tabindex="0" role="button">D</div>
                            </div>
                            <input type="hidden" name="is_weekly_special" value="1" ${!isDest ? 'disabled' : ''}>
                        </div>
                        <div class="toggle-inputs">
                            <label>Carta Secreta:</label>
                            <div class="toggle-selector">
                                <div class="option-toggle ${isSecret ? 'active' : ''}" data-option="is_secret_menu" tabindex="0" role="button">CS</div>
                            </div>
                            <input type="hidden" name="is_secret_menu" value="1" ${!isSecret ? 'disabled' : ''}>
                        </div>
                    </div>

                    <div class="weekly-special-text-wrap" style="${isDest ? 'display:block;' : 'display:none;'}">
                        <label>Texto de la cinta destacada:</label>
                        <input type="text" name="weekly_special_text" class="weekly-special-text" value="${escAttr(item.weekly_special_text || '¡Pizza de la semana!')}" placeholder="¡Pizza de la semana!">
                    </div>

                    <fieldset class="date-calendar-box" id="date-cal-edit-${Number(item.id)}">
                        <legend>📅 Calendario de visibilidad (opcional)</legend>
                        <div class="cal-presets">
                            <button type="button" class="cal-preset-btn" data-cal-preset="this_week">Esta semana (Jue → Dom)</button>
                            <button type="button" class="cal-preset-btn" data-cal-preset="next_week">Próxima semana (Jue → Dom)</button>
                            <button type="button" class="cal-preset-btn" data-cal-preset="in_two_weeks">En 2 semanas (Jue → Dom)</button>
                            <button type="button" class="cal-preset-btn is-clear" data-cal-preset="clear">✕ Sin fechas</button>
                        </div>
                        <div class="cal-inputs-row">
                            <div class="cal-input-group">
                                <label for="cal-edit-from-${Number(item.id)}">Visible desde:</label>
                                <input type="date" id="cal-edit-from-${Number(item.id)}" name="visible_from" value="${escAttr(/^\d{4}-\d{2}-\d{2}$/.test(String(item.visible_from || '')) ? String(item.visible_from) : '')}">
                            </div>
                            <div class="cal-input-group">
                                <label for="cal-edit-until-${Number(item.id)}">Visible hasta (inclusive):</label>
                                <input type="date" id="cal-edit-until-${Number(item.id)}" name="visible_until" value="${escAttr(/^\d{4}-\d{2}-\d{2}$/.test(String(item.visible_until || '')) ? String(item.visible_until) : '')}">
                            </div>
                        </div>
                        <div class="cal-widget-slot"></div>
                        <div class="cal-status-bar is-always" aria-live="polite"></div>
                    </fieldset>

                    <div class="schedules-section" style="margin-top:8px;">
                        <label>Franjas de disponibilidad:</label>
                        <div class="schedules-container" id="schedules-edit-${Number(item.id)}"></div>
                        <button type="button" class="btn-add-schedule"
                            onclick="addScheduleRow(document.getElementById('schedules-edit-${Number(item.id)}'), null, null, [], '', '')">
                            + Agregar franja horaria
                        </button>
                    </div>

                    <div class="variants-inputs" style="margin:12px 0;padding:12px;border:1px dashed #aaa;border-radius:8px;background:#fff;">
                        <label style="margin-top:0;">Variantes con precio propio (opcional):</label>
                        <div id="variants-${Number(item.id)}">
                            ${itemVariants.map(v => variantRowHtml(v.name, v.price, v.description || '', (v.compare_at_price !== null && v.compare_at_price !== undefined && Number(v.compare_at_price) > 0) ? v.compare_at_price : '')).join('')}
                        </div>
                        <button type="button" class="btn-add-schedule" onclick="addVariantRow('variants-${Number(item.id)}')">+ Agregar variante</button>
                    </div>

                    ${buildExtrasConfigHtml(item.id)}

                    ${buildStoreDeliveryConfigHtml(isNoDelivery)}

                    <label>Orden de visualización:</label>
                    <input type="number" name="display_order" value="${Number(item.display_order || 0)}" required style="max-width:140px;">

                    <div style="display:flex;gap:10px;margin-top:14px;flex-wrap:wrap;">
                        <button type="submit">Guardar cambios</button>
                        ${Number(item.is_archived) === 1
                            ? `<button type="submit" name="action" value="unarchive_item" formnovalidate onclick="this.form.dataset.skipValidate='1';this.form.insertAdjacentHTML('beforeend','<input type=hidden name=make_visible value=1>');" style="background:#16a34a;border-color:#15803d;box-shadow:2px 2px 0 #15803d;">♻️ Restaurar a la carta</button>`
                            : `<button type="submit" name="action" value="archive_item" formnovalidate onclick="if(!confirm('¿Archivar este producto? Se ocultará de la carta y quedará guardado en «📦 Archivo de productos» sin perder sus datos.'))return false;this.form.dataset.skipValidate='1';" style="background:#d97706;border-color:#b45309;box-shadow:2px 2px 0 #b45309;">📦 Archivar</button>`
                        }
                        <button type="submit" name="action" value="delete_item" formnovalidate onclick="if(!confirm('¿Seguro que querés eliminar definitivamente este producto?'))return false;this.form.dataset.skipValidate='1';" style="background:#6b7280;border-color:#4b5563;box-shadow:2px 2px 0 #4b5563;">Eliminar producto</button>
                    </div>
                </form>
            `;
            modal.style.display = 'flex';

            const form = modalContent.querySelector('form');
            if (typeof initPricePromoBox === 'function') {
                initPricePromoBox(form);
            }
            const editCalBox = form.querySelector('.date-calendar-box');
            if (editCalBox && typeof initDateCalendarBox === 'function') {
                initDateCalendarBox(
                    editCalBox,
                    /^\d{4}-\d{2}-\d{2}$/.test(String(item.visible_from || '')) ? String(item.visible_from) : '',
                    /^\d{4}-\d{2}-\d{2}$/.test(String(item.visible_until || '')) ? String(item.visible_until) : ''
                );
            }
            const schedContainer = form.querySelector('.schedules-container');
            if (schedContainer) {
                let rawSchedules = [];
                try {
                    const parsed = JSON.parse(item.visible_days || '[]');
                    if (Array.isArray(parsed) && parsed.length > 0) {
                        if (typeof parsed[0] === 'object' && parsed[0] !== null && 'start' in parsed[0]) {
                            rawSchedules = parsed;
                        } else if (typeof parsed[0] === 'string') {
                            rawSchedules = [{ days: parsed, start: item.visible_start_time || '', end: item.visible_end_time || '' }];
                        }
                    }
                } catch (e) {}
                if (rawSchedules.length === 0) {
                    rawSchedules = [{ days: _scheduleAllDays, start: '', end: '' }];
                }
                rawSchedules.forEach(s => {
                    addScheduleRow(schedContainer, null, null, s.days || [], s.start || '', s.end || '');
                });
            }

            setupImageUrlPreview(form.querySelector('input[name="image_url"]'));
            form.querySelectorAll('.toggle-selector').forEach(setupOptionToggle);
            const editCatSelect = form.querySelector('select[name="category_id"]');
            bindExtrasConfigBox(form.querySelector('.extras-config-box'), editCatSelect);
            bindStoreDeliveryBox(form.querySelector('.store-delivery-config-box'), editCatSelect);
            bindArchivoFilterBox(form.querySelector('.archivo-filter-config-box'), editCatSelect, form);
        }

        // Inicializar caja de extras, entrega de tienda y filtros IA del formulario "Agregar Nuevo Producto"
        const addCatSelect = document.getElementById('add-item-cat-select');
        bindExtrasConfigBox(document.getElementById('extras-config-add'), addCatSelect);
        bindStoreDeliveryBox(document.getElementById('store-delivery-config-add'), addCatSelect);
        const addFiltBox = document.getElementById('archivo-filter-box-add');
        bindArchivoFilterBox(addFiltBox, addCatSelect, addFiltBox ? addFiltBox.closest('form') : null);

        // ── Descarga confiable del CSV de Pizzas de la semana (feedback en vivo + Blob download) ──
        (function() {
            const csvForm = document.getElementById('weekly-csv-export-form');
            const csvBtn  = document.getElementById('btn-export-weekly-csv');
            const csvStat = document.getElementById('weekly-csv-export-status');
            if (!csvForm || !csvBtn) return;

            function setCsvStatus(kind, msg) {
                if (!csvStat) return;
                csvStat.style.display = 'block';
                if (kind === 'loading') {
                    csvStat.style.background = '#eff6ff';
                    csvStat.style.border = '1px solid #93c5fd';
                    csvStat.style.color = '#1e40af';
                } else if (kind === 'ok') {
                    csvStat.style.background = '#dcfce7';
                    csvStat.style.border = '1px solid #86efac';
                    csvStat.style.color = '#166534';
                } else {
                    csvStat.style.background = '#fee2e2';
                    csvStat.style.border = '1px solid #fca5a5';
                    csvStat.style.color = '#991b1b';
                }
                csvStat.textContent = msg;
            }

            csvForm.addEventListener('submit', async function(e) {
                if (typeof window.fetch !== 'function' || typeof window.Blob !== 'function') return;
                e.preventDefault();
                const origTxt = csvBtn.textContent;
                csvBtn.disabled = true;
                csvBtn.textContent = '⏳ Generando CSV...';
                setCsvStatus('loading', 'Extrayendo ingredientes y armando el archivo CSV...');

                try {
                    const fd = new FormData(csvForm);
                    fd.append('ajax_csv', '1');
                    const res = await fetch(csvForm.getAttribute('action') || 'editor.php', {
                        method: 'POST',
                        body: fd,
                        credentials: 'same-origin',
                    });

                    const ctype = (res.headers.get('content-type') || '').toLowerCase();
                    if (ctype.indexOf('application/json') !== -1) {
                        const data = await res.json();
                        setCsvStatus('err', (data && data.error) ? data.error : 'No se pudo generar el CSV.');
                        return;
                    }
                    if (!res.ok || ctype.indexOf('text/csv') === -1) {
                        setCsvStatus('err', 'El servidor devolvió una respuesta inesperada (HTTP ' + res.status + '). Recargá la página e intentá nuevamente.');
                        return;
                    }

                    const blob = await res.blob();
                    if (!blob || blob.size === 0) {
                        setCsvStatus('err', 'El archivo CSV llegó vacío. Verificá que haya pizzas archivadas o una pizza de la semana activa.');
                        return;
                    }

                    const fname = res.headers.get('X-RRBB-Export-Filename') || ('pizzas-de-la-semana-' + new Date().toISOString().slice(0, 10) + '.csv');
                    const cnt   = res.headers.get('X-RRBB-Export-Count') || '';
                    let statsNote = '';
                    try {
                        const rawSt = res.headers.get('X-RRBB-DeepSeek-Stats');
                        if (rawSt) {
                            const st = JSON.parse(rawSt);
                            const parts = [];
                            if (st.deepseek_ok > 0) parts.push('DeepSeek IA: ' + st.deepseek_ok);
                            if (st.cached > 0)      parts.push('caché IA: ' + st.cached);
                            if (st.fallback > 0)    parts.push('parser local: ' + st.fallback);
                            if (st.deepseek_error)  parts.push('aviso DeepSeek: ' + st.deepseek_error);
                            if (parts.length) statsNote = ' (' + parts.join(' · ') + ')';
                        }
                    } catch (ignore) {}

                    const url = URL.createObjectURL(blob);
                    const a   = document.createElement('a');
                    a.href     = url;
                    a.download = fname;
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                    setTimeout(function() { URL.revokeObjectURL(url); }, 4000);

                    setCsvStatus('ok', '✓ Archivo descargado: ' + fname + (cnt ? (' · ' + cnt + ' fila(s)') : '') + statsNote);
                } catch (err) {
                    setCsvStatus('err', 'Error de conexión al exportar el CSV. Intentá nuevamente.');
                } finally {
                    csvBtn.disabled = false;
                    csvBtn.textContent = origTxt;
                }
            });
        })();

        function closeModal() {
            const modal = document.getElementById('edit-item-modal');
            modal.style.display = 'none';
            document.getElementById('modal-form-content').innerHTML = '';
        }

        document.querySelectorAll('#edit-items-by-cat .item-card').forEach(card => {
            card.addEventListener('click', (event) => {
                // Evita activar la ficha cuando el usuario selecciona/copía texto.
                if (window.getSelection && String(window.getSelection())) return;
                openModal(card.dataset.id);
            });
            card.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    openModal(card.dataset.id);
                }
            });
        });

        // Apertura directa de la ficha desde otros paneles (?edit=ID), p. ej. Pizzas semana → ✏️
        (function() {
            const mm = location.search.match(/[?&]edit=(\d+)/);
            if (mm) openModal(mm[1]);
        })();

        // ── Filtro por categoría, vegetarianas y búsqueda en «Editar productos existentes» ──
        (function() {
            const pillsWrap = document.getElementById('edit-cat-pills');
            const vegBtn    = document.getElementById('edit-only-veg');
            const searchEl  = document.getElementById('edit-items-search');
            const container = document.getElementById('edit-items-by-cat');
            const emptyEl   = document.getElementById('edit-items-empty');
            if (!container) return;
            let activeCat = 'all';
            let onlyVeg   = false;

            function applyEditFilter() {
                const q = (searchEl ? searchEl.value : '').trim().toLowerCase();
                const groups = container.querySelectorAll('.edit-cat-group');
                let totalVisible = 0;
                groups.forEach(grp => {
                    const catId = grp.dataset.catGroup || '';
                    const catMatch = (activeCat === 'all' || activeCat === catId);
                    let visibleCards = 0;
                    grp.querySelectorAll('.item-card').forEach(card => {
                        const name = card.dataset.nameLower || '';
                        const vegMatch = !onlyVeg || card.dataset.isVegPizza === '1';
                        const show = catMatch && vegMatch && (!q || name.indexOf(q) !== -1);
                        card.style.display = show ? '' : 'none';
                        if (show) visibleCards++;
                    });
                    grp.style.display = visibleCards > 0 ? '' : 'none';
                    totalVisible += visibleCards;
                });
                if (emptyEl) {
                    emptyEl.style.display = (groups.length > 0 && totalVisible === 0) ? '' : 'none';
                }
            }

            if (pillsWrap) {
                pillsWrap.addEventListener('click', (e) => {
                    const btn = e.target.closest('.edit-cat-pill');
                    if (!btn) return;
                    activeCat = btn.dataset.catFilter || 'all';
                    pillsWrap.querySelectorAll('.edit-cat-pill').forEach(b => b.classList.toggle('active', b === btn));
                    applyEditFilter();
                });
            }
            if (vegBtn) {
                vegBtn.addEventListener('click', () => {
                    onlyVeg = !onlyVeg;
                    vegBtn.classList.toggle('active', onlyVeg);
                    vegBtn.setAttribute('aria-pressed', onlyVeg ? 'true' : 'false');
                    applyEditFilter();
                });
            }
            if (searchEl) {
                searchEl.addEventListener('input', applyEditFilter);
            }
        })();

        // ── Filtro de pizzas vegetarianas y búsqueda en «📦 Archivo de productos» ──
        (function() {
            const vegBtn    = document.getElementById('arch-items-only-veg');
            const searchEl  = document.getElementById('arch-items-search');
            const container = document.getElementById('archived-items-by-cat');
            const emptyEl   = document.getElementById('arch-items-empty');
            if (!container) return;
            let onlyVeg = false;

            function applyArchFilter() {
                const q = (searchEl ? searchEl.value : '').trim().toLowerCase();
                const groups = container.querySelectorAll('.edit-cat-group');
                let totalVisible = 0;
                groups.forEach(grp => {
                    let visibleCards = 0;
                    grp.querySelectorAll('.item-card').forEach(card => {
                        const name = card.dataset.nameLower || '';
                        const vegMatch = !onlyVeg || card.dataset.isVegPizza === '1';
                        const show = vegMatch && (!q || name.indexOf(q) !== -1);
                        card.style.display = show ? '' : 'none';
                        if (show) visibleCards++;
                    });
                    grp.style.display = visibleCards > 0 ? '' : 'none';
                    totalVisible += visibleCards;
                });
                if (emptyEl) {
                    emptyEl.style.display = (groups.length > 0 && totalVisible === 0) ? '' : 'none';
                }
            }

            if (vegBtn) {
                vegBtn.addEventListener('click', () => {
                    onlyVeg = !onlyVeg;
                    vegBtn.classList.toggle('active', onlyVeg);
                    vegBtn.setAttribute('aria-pressed', onlyVeg ? 'true' : 'false');
                    applyArchFilter();
                });
            }
            if (searchEl) {
                searchEl.addEventListener('input', applyArchFilter);
            }
        })();

        // ── Botón rápido 📦 Archivar en «Categorías y Actualización Masiva» ──
        document.querySelectorAll('.bulk-archive-btn').forEach(btn => {
            btn.addEventListener('click', async () => {
                const id   = btn.dataset.id;
                const name = btn.dataset.name || 'este producto';
                const csrf = btn.dataset.csrf || CSRF_TOKEN;
                if (!confirm(`¿Archivar «${name}»? Se ocultará de la carta y quedará guardado en «📦 Archivo de productos» sin perder sus datos.`)) {
                    return;
                }
                btn.disabled = true;
                try {
                    const fd = new FormData();
                    fd.append('csrf_token', csrf);
                    fd.append('action', 'archive_item');
                    fd.append('id', id);
                    fd.append('ajax', '1');
                    const res = await fetch('editor.php', { method: 'POST', body: fd });
                    const data = await res.json();
                    if (data && data.ok) {
                        window.location.reload();
                    } else {
                        alert((data && data.error) || 'No se pudo archivar el producto.');
                        btn.disabled = false;
                    }
                } catch (err) {
                    alert('Error de conexión al archivar el producto.');
                    btn.disabled = false;
                }
            });
        });

        document.getElementById('edit-item-modal').addEventListener('click', (e) => {
            if (e.target === document.getElementById('edit-item-modal')) closeModal();
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeModal();
                closeDeleteCatModal();
            }
        });

        // ── Franjas de disponibilidad por producto ──
        function addScheduleRow(container, allDays, allAbbr, activeDays, startVal, endVal) {
            if (!container) return;
            allDays    = allDays  || _scheduleAllDays;
            allAbbr    = allAbbr  || _scheduleAllAbbr;
            activeDays = activeDays || allDays;
            startVal   = (startVal || '').slice(0, 5);
            endVal     = (endVal   || '').slice(0, 5);

            var idx = container.querySelectorAll('.schedule-row').length;
            var row = document.createElement('div');
            row.className = 'schedule-row';
            row.style.cssText = 'display:flex;flex-wrap:wrap;gap:8px;align-items:center;background:#f9f9f9;border:1px solid #ddd;border-radius:10px;padding:10px 14px;margin-bottom:8px;';

            var daysWrap = document.createElement('div');
            daysWrap.style.cssText = 'display:flex;gap:6px;flex-wrap:wrap;align-items:center;';
            var daysLabel = document.createElement('span');
            daysLabel.textContent = 'Días:';
            daysLabel.style.cssText = 'font-size:0.85rem;font-weight:600;color:#555;margin-right:4px;';
            daysWrap.appendChild(daysLabel);

            allDays.forEach(function(day, di) {
                var isActive = activeDays.length === 0 || activeDays.indexOf(day) !== -1;
                var toggle = document.createElement('div');
                toggle.className = 'day-toggle' + (isActive ? ' active' : '');
                toggle.textContent = allAbbr[di];
                toggle.dataset.day = day;
                toggle.title = day;
                toggle.tabIndex = 0;
                toggle.style.cssText = 'width:32px;height:32px;font-size:13px;';

                var hiddenDay = document.createElement('input');
                hiddenDay.type = 'hidden';
                hiddenDay.name = 'schedule_days[' + idx + '][]';
                hiddenDay.value = day;
                hiddenDay.disabled = !isActive;

                toggle.addEventListener('click', function() {
                    toggle.classList.toggle('active');
                    hiddenDay.disabled = !toggle.classList.contains('active');
                });
                toggle.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle.click(); }
                });

                daysWrap.appendChild(toggle);
                daysWrap.appendChild(hiddenDay);
            });
            row.appendChild(daysWrap);

            var startLabel = document.createElement('label');
            startLabel.textContent = 'Desde:';
            startLabel.style.cssText = 'font-size:0.85rem;font-weight:600;color:#555;margin:0;';
            row.appendChild(startLabel);
            var startInput = document.createElement('input');
            startInput.type = 'time';
            startInput.name = 'schedule_start[' + idx + ']';
            startInput.value = startVal;
            startInput.style.cssText = 'padding:6px 10px;border:1px solid #ddd;border-radius:20px;font-size:0.9rem;max-width:130px;';
            row.appendChild(startInput);

            var endLabel = document.createElement('label');
            endLabel.textContent = 'Hasta:';
            endLabel.style.cssText = 'font-size:0.85rem;font-weight:600;color:#555;margin:0;';
            row.appendChild(endLabel);
            var endInput = document.createElement('input');
            endInput.type = 'time';
            endInput.name = 'schedule_end[' + idx + ']';
            endInput.value = endVal;
            endInput.style.cssText = 'padding:6px 10px;border:1px solid #ddd;border-radius:20px;font-size:0.9rem;max-width:130px;';
            row.appendChild(endInput);

            if (container.querySelectorAll('.schedule-row').length > 0) {
                var removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.textContent = '✕';
                removeBtn.title = 'Eliminar esta franja';
                removeBtn.style.cssText = 'background:none;border:1px solid #cc0000;color:#cc0000;border-radius:50%;width:28px;height:28px;cursor:pointer;font-size:14px;line-height:1;padding:0;flex-shrink:0;box-shadow:none;';
                removeBtn.addEventListener('click', function() { row.remove(); });
                row.appendChild(removeBtn);
            }

            container.appendChild(row);
        }

        addScheduleRow(document.getElementById('schedules-add'), _scheduleAllDays, _scheduleAllAbbr, [], '', '');

        // ── Calendario visual de visibilidad por producto (aritmética UTC sin desfase horario) ──
        var _calMonthNames = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
        var _calShortDow   = ['Lun','Mar','Mié','Jue','Vie','Sáb','Dom'];

        function parseYmd(s) {
            var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(s || '').trim());
            if (!m) return null;
            var y = Number(m[1]), mo = Number(m[2]), d = Number(m[3]);
            var dt = new Date(Date.UTC(y, mo - 1, d));
            if (dt.getUTCFullYear() !== y || dt.getUTCMonth() + 1 !== mo || dt.getUTCDate() !== d) return null;
            return { y: y, m: mo, d: d };
        }
        function formatYmd(y, m, d) {
            return String(y).padStart(4, '0') + '-' + String(m).padStart(2, '0') + '-' + String(d).padStart(2, '0');
        }
        function addDaysYmd(ymd, delta) {
            var p = parseYmd(ymd);
            if (!p) return '';
            var dt = new Date(Date.UTC(p.y, p.m - 1, p.d + Number(delta || 0)));
            return formatYmd(dt.getUTCFullYear(), dt.getUTCMonth() + 1, dt.getUTCDate());
        }
        function dayOfWeekIsoYmd(ymd) {
            var p = parseYmd(ymd);
            if (!p) return 1;
            var d = new Date(Date.UTC(p.y, p.m - 1, p.d)).getUTCDay(); // 0=Dom..6=Sáb
            return d === 0 ? 7 : d; // 1=Lun..7=Dom
        }
        function formatShortDateEs(ymd) {
            var p = parseYmd(ymd);
            if (!p) return '';
            var iso = dayOfWeekIsoYmd(ymd);
            return _calShortDow[iso - 1] + ' ' + String(p.d).padStart(2, '0') + '/' + String(p.m).padStart(2, '0');
        }
        function getThuSunWeek(baseYmd, weekOffset) {
            var dow = dayOfWeekIsoYmd(baseYmd); // 1=Lun..4=Jue..7=Dom
            var delta = dow >= 4 ? -(dow - 4) : (4 - dow);
            var thu = addDaysYmd(baseYmd, delta + Number(weekOffset || 0) * 7);
            var sun = addDaysYmd(thu, 3);
            return { from: thu, until: sun };
        }

        function initDateCalendarBox(boxEl, initialFrom, initialUntil) {
            if (!boxEl) return;
            var fromInput  = boxEl.querySelector('input[name="visible_from"]');
            var untilInput = boxEl.querySelector('input[name="visible_until"]');
            var widgetSlot = boxEl.querySelector('.cal-widget-slot');
            var statusBar  = boxEl.querySelector('.cal-status-bar');
            var todayYmd   = parseYmd(SERVER_TODAY_YMD) ? SERVER_TODAY_YMD : formatYmd(
                new Date().getFullYear(), new Date().getMonth() + 1, new Date().getDate()
            );

            var cleanFrom  = parseYmd(initialFrom)  ? String(initialFrom).trim()  : '';
            var cleanUntil = parseYmd(initialUntil) ? String(initialUntil).trim() : '';
            if (fromInput)  fromInput.value  = cleanFrom;
            if (untilInput) untilInput.value = cleanUntil;

            var focusP = parseYmd(cleanFrom) || parseYmd(cleanUntil) || parseYmd(todayYmd);
            var viewYear  = focusP.y;
            var viewMonth = focusP.m; // 1..12
            var pickStep  = 'from'; // 'from' | 'until'

            function syncValidationAndStatus() {
                var fVal = fromInput ? (fromInput.value || '').trim() : '';
                var uVal = untilInput ? (untilInput.value || '').trim() : '';
                var fOk  = fVal !== '' && !!parseYmd(fVal);
                var uOk  = uVal !== '' && !!parseYmd(uVal);

                if (fromInput)  { fromInput.setCustomValidity('');  fromInput.removeAttribute('aria-invalid'); }
                if (untilInput) { untilInput.setCustomValidity(''); untilInput.removeAttribute('aria-invalid'); }

                // Marcar preset activo
                var w0 = getThuSunWeek(todayYmd, 0);
                var w1 = getThuSunWeek(todayYmd, 1);
                var w2 = getThuSunWeek(todayYmd, 2);
                boxEl.querySelectorAll('.cal-preset-btn').forEach(function(btn) {
                    var pr = btn.dataset.calPreset;
                    var isAct = (pr === 'this_week' && fVal === w0.from && uVal === w0.until)
                        || (pr === 'next_week' && fVal === w1.from && uVal === w1.until)
                        || (pr === 'in_two_weeks' && fVal === w2.from && uVal === w2.until);
                    btn.classList.toggle('is-active', isAct);
                });

                if (!statusBar) return;
                if (!fVal && !uVal) {
                    statusBar.className = 'cal-status-bar is-always';
                    statusBar.textContent = 'Sin límite de fechas: se muestra según el estado Visible y las franjas horarias.';
                    return;
                }
                if ((fVal && !fOk) || (uVal && !uOk)) {
                    statusBar.className = 'cal-status-bar is-err';
                    statusBar.textContent = 'Hay una fecha inválida. Revisá los campos antes de guardar.';
                    return;
                }
                if (fOk && uOk && fVal > uVal) {
                    statusBar.className = 'cal-status-bar is-err';
                    statusBar.textContent = 'Rango inválido: "Visible desde" no puede ser posterior a "Visible hasta".';
                    if (untilInput) {
                        untilInput.setAttribute('aria-invalid', 'true');
                    }
                    return;
                }
                var rangeTxt = (fOk && uOk)
                    ? (formatShortDateEs(fVal) + ' → ' + formatShortDateEs(uVal))
                    : (fOk ? ('Desde ' + formatShortDateEs(fVal)) : ('Hasta ' + formatShortDateEs(uVal)));
                var hideTxt = uOk ? (' Se oculta sola el ' + formatShortDateEs(addDaysYmd(uVal, 1)) + '.') : '';

                if (fOk && todayYmd < fVal) {
                    statusBar.className = 'cal-status-bar is-sched';
                    statusBar.textContent = '⏳ Programado: ' + rangeTxt + '.' + hideTxt;
                } else if (uOk && todayYmd > uVal) {
                    statusBar.className = 'cal-status-bar is-exp';
                    statusBar.textContent = '🔒 Vencido (' + rangeTxt + '): hoy está oculto automáticamente en la carta.';
                } else {
                    statusBar.className = 'cal-status-bar is-active';
                    statusBar.textContent = '📅 Activo hoy (' + rangeTxt + ').' + hideTxt;
                }
            }

            function renderCalendar() {
                if (!widgetSlot) return;
                var fVal = fromInput ? (fromInput.value || '').trim() : '';
                var uVal = untilInput ? (untilInput.value || '').trim() : '';

                var firstYmd = formatYmd(viewYear, viewMonth, 1);
                var firstDow = dayOfWeekIsoYmd(firstYmd); // 1=Lun..7=Dom
                var gridStartYmd = addDaysYmd(firstYmd, -(firstDow - 1));

                var wrap = document.createElement('div');
                wrap.className = 'cal-widget';

                var header = document.createElement('div');
                header.className = 'cal-header';
                var prevBtn = document.createElement('button');
                prevBtn.type = 'button';
                prevBtn.className = 'cal-nav-btn';
                prevBtn.textContent = '‹';
                prevBtn.setAttribute('aria-label', 'Mes anterior');
                prevBtn.addEventListener('click', function() {
                    viewMonth -= 1;
                    if (viewMonth < 1) { viewMonth = 12; viewYear -= 1; }
                    renderCalendar();
                });

                var titleEl = document.createElement('span');
                titleEl.className = 'cal-month-label';
                titleEl.textContent = _calMonthNames[viewMonth - 1] + ' ' + viewYear;

                var nextBtn = document.createElement('button');
                nextBtn.type = 'button';
                nextBtn.className = 'cal-nav-btn';
                nextBtn.textContent = '›';
                nextBtn.setAttribute('aria-label', 'Mes siguiente');
                nextBtn.addEventListener('click', function() {
                    viewMonth += 1;
                    if (viewMonth > 12) { viewMonth = 1; viewYear += 1; }
                    renderCalendar();
                });

                header.appendChild(prevBtn);
                header.appendChild(titleEl);
                header.appendChild(nextBtn);
                wrap.appendChild(header);

                var wdRow = document.createElement('div');
                wdRow.className = 'cal-weekdays';
                ['Lu','Ma','Mi','Ju','Vi','Sá','Do'].forEach(function(lbl, idx) {
                    var sp = document.createElement('span');
                    sp.textContent = lbl;
                    if (idx >= 3) sp.className = 'is-thu-sun';
                    wdRow.appendChild(sp);
                });
                wrap.appendChild(wdRow);

                var grid = document.createElement('div');
                grid.className = 'cal-grid';
                for (var i = 0; i < 42; i++) {
                    var cellYmd = addDaysYmd(gridStartYmd, i);
                    var cp = parseYmd(cellYmd);
                    var cDow = dayOfWeekIsoYmd(cellYmd);
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'cal-day-btn';
                    btn.textContent = String(cp.d);
                    btn.dataset.ymd = cellYmd;
                    btn.setAttribute('aria-label', formatShortDateEs(cellYmd) + '/' + cp.y);

                    if (cp.m !== viewMonth || cp.y !== viewYear) btn.classList.add('is-other-month');
                    if (cDow >= 4) btn.classList.add('is-thu-sun');
                    if (cellYmd === todayYmd) btn.classList.add('is-today');
                    if (fVal && uVal && fVal <= uVal && cellYmd > fVal && cellYmd < uVal) {
                        btn.classList.add('is-in-range');
                    }
                    if (fVal && cellYmd === fVal) btn.classList.add('is-range-start');
                    if (uVal && cellYmd === uVal) btn.classList.add('is-range-end');

                    btn.addEventListener('click', function(ev) {
                        var picked = ev.currentTarget.dataset.ymd;
                        if (!picked) return;
                        var curF = fromInput ? (fromInput.value || '').trim() : '';
                        if (pickStep === 'from' || !curF || picked < curF) {
                            if (fromInput) fromInput.value = picked;
                            if (untilInput && untilInput.value && untilInput.value < picked) {
                                untilInput.value = '';
                            }
                            pickStep = 'until';
                        } else {
                            if (untilInput) untilInput.value = picked;
                            pickStep = 'from';
                        }
                        var pp = parseYmd(picked);
                        if (pp && (pp.y !== viewYear || pp.m !== viewMonth)) {
                            viewYear = pp.y;
                            viewMonth = pp.m;
                        }
                        syncValidationAndStatus();
                        renderCalendar();
                    });
                    grid.appendChild(btn);
                }
                wrap.appendChild(grid);

                var hint = document.createElement('p');
                hint.className = 'cal-hint';
                hint.textContent = pickStep === 'until' && fVal
                    ? 'Ahora tocá la fecha final (hasta inclusive).'
                    : 'Tocá una fecha de inicio y luego una final, o usá un botón rápido de Jue → Dom.';
                wrap.appendChild(hint);

                widgetSlot.innerHTML = '';
                widgetSlot.appendChild(wrap);
            }

            boxEl.querySelectorAll('.cal-preset-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var pr = btn.dataset.calPreset;
                    if (pr === 'clear') {
                        if (fromInput)  fromInput.value  = '';
                        if (untilInput) untilInput.value = '';
                        pickStep = 'from';
                    } else {
                        var off = pr === 'next_week' ? 1 : (pr === 'in_two_weeks' ? 2 : 0);
                        var w = getThuSunWeek(todayYmd, off);
                        if (fromInput)  fromInput.value  = w.from;
                        if (untilInput) untilInput.value = w.until;
                        var wp = parseYmd(w.from);
                        if (wp) { viewYear = wp.y; viewMonth = wp.m; }
                        pickStep = 'from';
                    }
                    syncValidationAndStatus();
                    renderCalendar();
                });
            });

            [fromInput, untilInput].forEach(function(inp) {
                if (!inp) return;
                inp.addEventListener('input', function() {
                    var vp = parseYmd(inp.value);
                    if (vp) { viewYear = vp.y; viewMonth = vp.m; }
                    syncValidationAndStatus();
                    renderCalendar();
                });
                inp.addEventListener('change', function() {
                    var vp = parseYmd(inp.value);
                    if (vp) { viewYear = vp.y; viewMonth = vp.m; }
                    syncValidationAndStatus();
                    renderCalendar();
                });
            });

            syncValidationAndStatus();
            renderCalendar();
        }

        initDateCalendarBox(document.getElementById('date-cal-add'), '', '');
        (function() {
            var addPromoBox = document.getElementById('price-promo-add');
            if (addPromoBox && addPromoBox.closest('form') && typeof initPricePromoBox === 'function') {
                initPricePromoBox(addPromoBox.closest('form'));
            }
        })();
    </script>

    <script>
    // ── Cropper.js 1:1 WebP ──
    (function() {
        var cropModal  = document.getElementById('crop-modal');
        var cropImg    = document.getElementById('crop-image');
        var btnConfirm = document.getElementById('btn-crop-confirm');
        var btnCancel  = document.getElementById('btn-crop-cancel');
        var cropper    = null;

        var activeFileInput    = null;
        var activeCroppedField = null;
        var activePreviewWrap  = null;

        function openCropModal(fileInput, blob) {
            activeFileInput    = fileInput;
            var container      = fileInput.closest('form') || fileInput.parentNode;
            activeCroppedField = container.querySelector('.cropped-data-field');
            activePreviewWrap  = container.querySelector('.crop-preview-wrap');

            cropImg.src = URL.createObjectURL(blob);
            cropModal.classList.add('open');
            if (cropper) { cropper.destroy(); cropper = null; }

            cropImg.onload = function() {
                cropper = new Cropper(cropImg, {
                    aspectRatio: 1,
                    viewMode: 1,
                    dragMode: 'move',
                    autoCropArea: 0.9,
                    responsive: true,
                    restore: false,
                    guides: true,
                    center: true,
                    highlight: false,
                    cropBoxMovable: true,
                    cropBoxResizable: true,
                    toggleDragModeOnDblclick: false,
                });
            };
        }

        function closeCropModal() {
            cropModal.classList.remove('open');
            if (cropper) { cropper.destroy(); cropper = null; }
            cropImg.src = '';
        }

        document.body.addEventListener('change', function(e) {
            var input = e.target;
            if (!input.classList || !input.classList.contains('crop-file-input')) return;
            if (!input.files || !input.files[0]) return;
            var file = input.files[0];
            if (!file.type.startsWith('image/')) return;
            openCropModal(input, file);
        });

        btnConfirm.addEventListener('click', function() {
            if (!cropper || !activeCroppedField) return;
            var canvas  = cropper.getCroppedCanvas({ width: 800, height: 800, imageSmoothingQuality: 'high' });
            var dataUrl = canvas.toDataURL('image/webp', 0.82);

            activeCroppedField.value = dataUrl;
            if (activeFileInput) activeFileInput.disabled = true;

            if (activePreviewWrap) {
                activePreviewWrap.innerHTML = '';
                var thumb = document.createElement('img');
                thumb.src = dataUrl;
                thumb.className = 'crop-preview-thumb';
                var label = document.createElement('span');
                label.textContent = ' Imagen recortada ✔';
                label.style.cssText = 'font-size:0.85rem;color:#28a745;font-weight:600;';
                var reBtn = document.createElement('button');
                reBtn.type = 'button';
                reBtn.textContent = 'Cambiar recorte';
                reBtn.style.cssText = 'margin-left:10px;background:none;border:1px solid #cc0000;color:#cc0000;border-radius:12px;padding:2px 10px;font-size:0.8rem;cursor:pointer;box-shadow:none;';
                reBtn.addEventListener('click', function() {
                    var form = activePreviewWrap.closest('form');
                    activeCroppedField = form.querySelector('.cropped-data-field');
                    var fi = form.querySelector('.crop-file-input');
                    if (fi && fi.files && fi.files[0]) {
                        fi.disabled = false;
                        openCropModal(fi, fi.files[0]);
                    }
                });
                activePreviewWrap.append(thumb, label, reBtn);
            }
            closeCropModal();
        });

        btnCancel.addEventListener('click', function() {
            if (activeFileInput) { activeFileInput.value = ''; activeFileInput.disabled = false; }
            if (activeCroppedField) activeCroppedField.value = '';
            if (activePreviewWrap) activePreviewWrap.innerHTML = '';
            closeCropModal();
        });

        cropModal.addEventListener('click', function(e) {
            if (e.target === cropModal) btnCancel.click();
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && cropModal.classList.contains('open')) btnCancel.click();
        });
    })();
    </script>

    <script>
    function addShippingRateRow(maxKm, price, label) {
        var tbody = document.getElementById('shippingRatesBody');
        if (!tbody) return;
        var tr = document.createElement('tr');
        tr.innerHTML = ''
            + '<td><input type="number" step="0.1" min="0.1" name="rate_max_km[]" placeholder="Ej. 4" style="width:100%;margin:0;"></td>'
            + '<td><input type="number" step="1" min="0" name="rate_price[]" placeholder="Ej. 3500" style="width:100%;margin:0;"></td>'
            + '<td><input type="text" name="rate_label[]" placeholder="Ej. Zona intermedia" maxlength="100" style="width:100%;margin:0;"></td>'
            + '<td style="text-align:center;"><button type="button" onclick="removeShippingRateRow(this)" title="Quitar tramo" style="background:#dc2626;color:#fff;border:none;border-radius:4px;padding:6px 10px;cursor:pointer;font-weight:700;">✕</button></td>';
        var inputs = tr.querySelectorAll('input');
        if (maxKm !== undefined && maxKm !== '') inputs[0].value = maxKm;
        if (price !== undefined && price !== '') inputs[1].value = price;
        if (label !== undefined && label !== '') inputs[2].value = label;
        tbody.appendChild(tr);
    }

    function removeShippingRateRow(btn) {
        var tbody = document.getElementById('shippingRatesBody');
        if (!tbody) return;
        var tr = btn.closest('tr');
        if (!tr) return;
        if (tbody.querySelectorAll('tr').length <= 1) {
            tr.querySelectorAll('input').forEach(function(inp) { inp.value = ''; });
            return;
        }
        tr.remove();
    }

    function loadSampleShippingRates() {
        var tbody = document.getElementById('shippingRatesBody');
        if (!tbody) return;
        tbody.innerHTML = '';
        [
            [2,  2500, 'Zona 1 — Cercana'],
            [4,  3500, 'Zona 2 — Intermedia'],
            [6,  4800, 'Zona 3 — Extendida'],
            [8,  6000, 'Zona 4 — Periférica']
        ].forEach(function(r) { addShippingRateRow(r[0], r[1], r[2]); });
    }

    async function testShippingQuote() {
        var inp = document.getElementById('testShippingAddress');
        var btn = document.getElementById('btnTestShipping');
        var box = document.getElementById('testShippingResult');
        if (!inp || !box) return;
        var addr = inp.value.trim();
        if (addr.length < 4) {
            box.style.display = 'block';
            box.style.background = '#fee2e2';
            box.style.border = '1.5px solid #fca5a5';
            box.style.color = '#991b1b';
            box.textContent = 'Escribí calle y altura para probar (ej. Av. Colón 2500).';
            return;
        }
        if (btn) { btn.disabled = true; btn.textContent = 'Consultando...'; }
        box.style.display = 'block';
        box.style.background = '#eef6ff';
        box.style.border = '1.5px solid #93c5fd';
        box.style.color = '#1e40af';
        box.textContent = 'Consultando Google Maps...';

        try {
            var res = await fetch('shipping_quote.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ address: addr, channel: 'test' })
            });
            var data = await res.json();
            if (!res.ok || !data || !data.ok) {
                box.style.background = '#fee2e2';
                box.style.border = '1.5px solid #fca5a5';
                box.style.color = '#991b1b';
                box.textContent = (data && data.error) ? data.error : 'No pudimos calcular el envío.';
                return;
            }
            box.style.background = '#dcfce7';
            box.style.border = '1.5px solid #86efac';
            box.style.color = '#166534';
            var kmTxt = Number(data.distance_km || 0).toFixed(2).replace('.', ',');
            var costTxt = Number(data.cost || 0).toLocaleString('es-AR');
            var tierTxt = data.tier_label ? (' — ' + data.tier_label) : '';
            var cacheTxt = data.cached ? ' (desde caché)' : ' (consulta en vivo a Google Maps)';
            box.innerHTML = ''
                + '<strong>🛵 Costo calculado: $' + costTxt + '</strong>' + (tierTxt ? ' <span>' + tierTxt.replace(/</g, '&lt;') + '</span>' : '') + '<br>'
                + '📏 Distancia: <strong>' + kmTxt + ' km</strong> (tramo hasta ' + Number(data.tier_max_km || 0) + ' km) · ⏱️ ~' + (data.duration_min || 0) + ' min' + cacheTxt + '<br>'
                + '📍 Dirección resuelta: ' + String(data.formatted_address || addr).replace(/</g, '&lt;');
        } catch (err) {
            box.style.background = '#fee2e2';
            box.style.border = '1.5px solid #fca5a5';
            box.style.color = '#991b1b';
            box.textContent = 'Error de red al consultar shipping_quote.php.';
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = 'Probar cálculo'; }
        }
    }

    (function() {
        var inp = document.getElementById('testShippingAddress');
        if (inp) {
            inp.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    testShippingQuote();
                }
            });
        }
    })();
    </script>
    <?php endif; ?>
</body>
</html>
