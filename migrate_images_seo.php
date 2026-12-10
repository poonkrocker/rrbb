<?php
/**
 * migrate_images_seo.php — Herramienta temporal (borrar después de usar) para:
 *   1) Migrar imágenes externas de menu_items (ej. pedidoslink / Firebase) al servidor (/Uploads)
 *   2) Convertir JPG/PNG/GIF y WebP sin optimizar al formato SEO del editor:
 *      <slug-producto>-arrabbiata-<hash>.webp (800×800) + miniatura móvil -400.webp (400×400)
 *   3) Completar títulos/ALT SEO (menu_items.image_alt) con la misma convención de _seo_helpers.php
 *   4) Optimizar las imágenes del Home (poster, logo y galería en home_config) a WebP liviano
 *      conservando relación de aspecto y transparencia.
 *
 * Protegido por sesión de administrador (login.php) + CSRF. Guarda respaldo JSON antes de modificar.
 */

session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
header('X-Robots-Tag: noindex, nofollow');

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/_seo_helpers.php';
require_once __DIR__ . '/_home_config.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = (string)$_SESSION['csrf_token'];

$docRoot   = rtrim(str_replace('\\', '/', (string)($_SERVER['DOCUMENT_ROOT'] ?? __DIR__)), '/');
$uploadDir = $docRoot . '/Uploads/';
$uploadUrl = '/Uploads/';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

// Garantizar columna menu_items.image_alt (igual que editor.php)
try {
    $col = $pdo->query("SHOW COLUMNS FROM menu_items LIKE 'image_alt'")->fetch(PDO::FETCH_ASSOC);
    if (!$col) {
        $pdo->exec("ALTER TABLE menu_items ADD COLUMN image_alt VARCHAR(220) NULL DEFAULT NULL AFTER image_url");
    }
} catch (Throwable $e) {
    // Si falla ALTER, seguimos informando
}

// ── Helpers de análisis, descarga y conversión WebP ─────────────────────────
function migResolveLocalPath(string $url, string $docRoot): ?string {
    $u = trim($url);
    if ($u === '') return null;
    if (preg_match('#^https?://(?:www\.|carta\.|tienda\.)?arrabbiata\.com\.ar(/.*)$#i', $u, $m)) {
        $rel = rawurldecode(parse_url($m[1], PHP_URL_PATH) ?: $m[1]);
    } elseif ($u[0] === '/') {
        $rel = rawurldecode(parse_url($u, PHP_URL_PATH) ?: $u);
    } elseif (!preg_match('#^https?://#i', $u)) {
        $rel = '/' . ltrim(rawurldecode($u), '/');
    } else {
        return null; // Externa
    }
    if (strpos($rel, '..') !== false) return null;
    $full = $docRoot . $rel;
    if (is_file($full)) return $full;
    // Probar mayúscula/minúscula en /Uploads vs /uploads
    $alt = preg_replace('#^/uploads/#i', '/Uploads/', $rel);
    if (is_file($docRoot . $alt)) return $docRoot . $alt;
    return null;
}

function migIsExternalUrl(string $url): bool {
    $u = trim($url);
    if ($u === '' || !preg_match('#^https?://#i', $u)) return false;
    return !preg_match('#^https?://(?:www\.|carta\.|tienda\.)?arrabbiata\.com\.ar/#i', $u);
}

function migFetchRemoteBytes(string $url): array {
    $candidates = [$url];
    // Si tiene proxy /cdn-cgi/image/.../https://..., agregar la URL interna como respaldo
    if (preg_match('#/cdn-cgi/image/[^/]+/(https?://.+)$#i', $url, $m)) {
        $candidates[] = $m[1];
    }

    $lastErr = 'Sin respuesta';
    foreach ($candidates as $tryUrl) {
        if (function_exists('curl_init')) {
            $ch = curl_init($tryUrl);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 5,
                CURLOPT_TIMEOUT        => 20,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; ArrabbiataSEO/1.0)',
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $cerr = curl_error($ch);
            curl_close($ch);
            if ($body !== false && $code >= 200 && $code < 300 && strlen($body) > 200) {
                return ['ok' => true, 'bytes' => $body, 'source' => $tryUrl];
            }
            $lastErr = "HTTP {$code}" . ($cerr !== '' ? " ({$cerr})" : '');
        } else {
            $ctx = stream_context_create(['http' => ['timeout' => 20, 'user_agent' => 'ArrabbiataSEO/1.0']]);
            $body = @file_get_contents($tryUrl, false, $ctx);
            if ($body !== false && strlen($body) > 200) {
                return ['ok' => true, 'bytes' => $body, 'source' => $tryUrl];
            }
            $lastErr = 'file_get_contents falló';
        }
    }
    return ['ok' => false, 'error' => "No se pudo descargar ({$lastErr})"];
}

function migCreateGdFromBytes(string $bytes): array {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_buffer($finfo, $bytes);
    finfo_close($finfo);
    $allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    if (!in_array($mime, $allowed, true)) {
        return ['ok' => false, 'error' => "MIME no soportado: {$mime}"];
    }
    $img = @imagecreatefromstring($bytes);
    if (!$img) {
        return ['ok' => false, 'error' => "GD no pudo decodificar la imagen ({$mime})"];
    }
    return ['ok' => true, 'img' => $img, 'mime' => $mime];
}

// Convierte a 800×800 WebP + 400×400 WebP con nombre SEO (idéntico a editor.php)
function migSaveProductWebp(string $bytes, string $productName, string $uploadDir, string $uploadUrl): array {
    $gd = migCreateGdFromBytes($bytes);
    if (!$gd['ok']) return $gd;
    $src = $gd['img'];

    $origW = imagesx($src);
    $origH = imagesy($src);
    $outSize = 800;
    $dst = imagecreatetruecolor($outSize, $outSize);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $tr = imagecolorallocatealpha($dst, 0, 0, 0, 127);
    imagefill($dst, 0, 0, $tr);

    $scale   = min($outSize / max(1, $origW), $outSize / max(1, $origH));
    $scaledW = (int)round($origW * $scale);
    $scaledH = (int)round($origH * $scale);
    $offX    = (int)(($outSize - $scaledW) / 2);
    $offY    = (int)(($outSize - $scaledH) / 2);
    imagecopyresampled($dst, $src, $offX, $offY, 0, 0, $scaledW, $scaledH, $origW, $origH);

    $slug      = substr(rrbbSlugify($productName, 'producto'), 0, 52);
    $shortHash = substr(bin2hex(random_bytes(3)), 0, 6);
    $baseName  = $slug . '-arrabbiata-' . $shortHash;
    $mainFile  = $baseName . '.webp';
    $thumbFile = $baseName . '-400.webp';

    $okMain = @imagewebp($dst, $uploadDir . $mainFile, 82);
    $thumbSize = 400;
    $tDst = imagecreatetruecolor($thumbSize, $thumbSize);
    if ($tDst) {
        imagealphablending($tDst, false);
        imagesavealpha($tDst, true);
        $tTr = imagecolorallocatealpha($tDst, 0, 0, 0, 127);
        imagefill($tDst, 0, 0, $tTr);
        imagecopyresampled($tDst, $dst, 0, 0, 0, 0, $thumbSize, $thumbSize, $outSize, $outSize);
        @imagewebp($tDst, $uploadDir . $thumbFile, 80);
        imagedestroy($tDst);
    }

    imagedestroy($src);
    imagedestroy($dst);

    if (!$okMain) {
        return ['ok' => false, 'error' => 'Error al escribir WebP en /Uploads'];
    }
    return [
        'ok'         => true,
        'url'        => $uploadUrl . $mainFile,
        'bytes_in'   => strlen($bytes),
        'bytes_out'  => (int)(@filesize($uploadDir . $mainFile) ?: 0),
        'thumb_out'  => (int)(@filesize($uploadDir . $thumbFile) ?: 0),
    ];
}

// Convierte imagen del Home conservando proporción horizontal y transparencia (WebP liviano)
function migSaveHomeWebp(string $bytes, string $label, bool $isLogo, string $uploadDir, string $uploadUrl): array {
    $gd = migCreateGdFromBytes($bytes);
    if (!$gd['ok']) return $gd;
    $src = $gd['img'];

    $origW = imagesx($src);
    $origH = imagesy($src);
    $maxW  = $isLogo ? 600 : 1200;
    if ($origW > $maxW) {
        $dstW = $maxW;
        $dstH = max(1, (int)round($origH * ($maxW / $origW)));
    } else {
        $dstW = $origW;
        $dstH = $origH;
    }

    $dst = imagecreatetruecolor($dstW, $dstH);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $tr = imagecolorallocatealpha($dst, 0, 0, 0, 127);
    imagefill($dst, 0, 0, $tr);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $origW, $origH);

    $slug = substr(rrbbSlugify($label, 'home'), 0, 40);
    $hash = substr(bin2hex(random_bytes(3)), 0, 6);
    $file = 'home-' . $slug . '-arrabbiata-' . $hash . '.webp';
    $q    = $isLogo ? 86 : 80;
    $ok   = @imagewebp($dst, $uploadDir . $file, $q);

    imagedestroy($src);
    imagedestroy($dst);

    if (!$ok) {
        return ['ok' => false, 'error' => 'No se pudo guardar WebP del Home en /Uploads'];
    }
    return [
        'ok'        => true,
        'url'       => $uploadUrl . $file,
        'bytes_in'  => strlen($bytes),
        'bytes_out' => (int)(@filesize($uploadDir . $file) ?: 0),
        'dims'      => "{$dstW}×{$dstH}",
    ];
}

function migInspectMenuItem(array $it, string $docRoot): array {
    $url = trim((string)($it['image_url'] ?? ''));
    $alt = trim((string)($it['image_alt'] ?? ''));
    $reasons = [];

    if ($url !== '') {
        if (migIsExternalUrl($url)) {
            $reasons[] = 'external';
        } else {
            $local = migResolveLocalPath($url, $docRoot);
            if (!$local) {
                $reasons[] = 'missing_local';
            } else {
                $ext = strtolower(pathinfo($local, PATHINFO_EXTENSION));
                $size = (int)(@filesize($local) ?: 0);
                if ($ext !== 'webp') {
                    $reasons[] = 'not_webp';
                } else {
                    $thumb = preg_replace('/\.webp$/i', '-400.webp', $local);
                    if (!is_file($thumb)) {
                        $reasons[] = 'missing_thumb';
                    }
                    if (stripos(basename($local), '-arrabbiata-') === false) {
                        $reasons[] = 'non_seo_name';
                    }
                    if ($size > 220 * 1024) {
                        $reasons[] = 'heavy_webp';
                    }
                }
            }
        }
    }
    if ($alt === '') {
        $reasons[] = 'missing_alt';
    }

    $localPath = ($url !== '' && !migIsExternalUrl($url)) ? migResolveLocalPath($url, $docRoot) : null;
    $sizeKb    = $localPath ? max(1, (int)round((@filesize($localPath) ?: 0) / 1024)) : null;

    return [
        'needs_image' => (bool)array_intersect($reasons, ['external', 'not_webp', 'missing_thumb', 'non_seo_name', 'heavy_webp']),
        'needs_alt'   => in_array('missing_alt', $reasons, true),
        'reasons'     => $reasons,
        'size_kb'     => $sizeKb,
        'proposed_alt'=> rrbbBuildItemAlt(['name' => $it['name'], 'description' => $it['description'] ?? '', 'image_alt' => ''], (string)($it['category_name'] ?? '')),
    ];
}

// ── Acciones POST (AJAX JSON o autodestrucción) ─────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $tok = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrf, $tok)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'CSRF inválido']);
        exit;
    }

    $action = (string)$_POST['action'];

    if ($action === 'self_delete') {
        $deleted = @unlink(__FILE__);
        header('Content-Type: text/html; charset=utf-8');
        if ($deleted) {
            echo '<!doctype html><meta charset="utf-8"><body style="font-family:sans-serif;padding:40px;max-width:600px;margin:auto;background:#f8f6f2;color:#2b1a0a;">'
               . '<h2>✅ Script eliminado correctamente</h2>'
               . '<p><code>migrate_images_seo.php</code> ya no existe en el servidor.</p>'
               . '<p><a href="editor.php" style="display:inline-block;padding:10px 16px;background:#CC1414;color:#fff;text-decoration:none;border-radius:6px;font-weight:700;">Volver al Editor</a></p>'
               . '</body>';
        } else {
            echo '<!doctype html><meta charset="utf-8"><body style="font-family:sans-serif;padding:40px;">No se pudo borrar automáticamente. Borrá <code>migrate_images_seo.php</code> manualmente desde el administrador de archivos de Ferozo.</body>';
        }
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');

    try {
        if ($action === 'create_backup') {
            $items = $pdo->query("SELECT id, name, image_url, image_alt FROM menu_items ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
            $home  = rrbbGetHomeConfig($pdo);
            $bFile = 'backup_migracion_seo_' . date('Ymd_His') . '.json';
            $payload = json_encode([
                'created_at'  => date('c'),
                'menu_items'  => $items,
                'home_config' => $home,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            if (@file_put_contents($uploadDir . $bFile, $payload) === false) {
                throw new Exception('No se pudo escribir el archivo de respaldo en /Uploads.');
            }
            echo json_encode(['ok' => true, 'file' => $uploadUrl . $bFile]);
            exit;
        }

        if ($action === 'migrate_item') {
            $itemId       = (int)($_POST['item_id'] ?? 0);
            $overwriteAlt = !empty($_POST['overwrite_alt']);
            $forceReopt   = !empty($_POST['force_reopt']);
            if ($itemId <= 0) throw new Exception('ID de ítem inválido.');

            $st = $pdo->prepare("SELECT mi.*, c.name AS category_name FROM menu_items mi LEFT JOIN categories c ON mi.category_id = c.id WHERE mi.id = ? LIMIT 1");
            $st->execute([$itemId]);
            $it = $st->fetch(PDO::FETCH_ASSOC);
            if (!$it) throw new Exception("Ítem #{$itemId} no encontrado.");

            $info   = migInspectMenuItem($it, $docRoot);
            $newUrl = trim((string)($it['image_url'] ?? ''));
            $newAlt = trim((string)($it['image_alt'] ?? ''));
            $logs   = [];

            if ($newUrl !== '' && ($info['needs_image'] || $forceReopt)) {
                if (migIsExternalUrl($newUrl)) {
                    $fetched = migFetchRemoteBytes($newUrl);
                    if (!$fetched['ok']) throw new Exception($fetched['error']);
                    $rawBytes = $fetched['bytes'];
                } else {
                    $local = migResolveLocalPath($newUrl, $docRoot);
                    if (!$local) throw new Exception("Archivo local no encontrado: {$newUrl}");
                    $rawBytes = (string)@file_get_contents($local);
                    if ($rawBytes === '') throw new Exception("No se pudo leer: {$newUrl}");
                }
                $saved = migSaveProductWebp($rawBytes, (string)$it['name'], $uploadDir, $uploadUrl);
                if (!$saved['ok']) throw new Exception($saved['error']);
                $newUrl = $saved['url'];
                $inKb   = max(1, (int)round($saved['bytes_in'] / 1024));
                $outKb  = max(1, (int)round($saved['bytes_out'] / 1024));
                $thKb   = max(1, (int)round($saved['thumb_out'] / 1024));
                $logs[] = "Imagen → {$newUrl} ({$inKb} KB → {$outKb} KB + thumb {$thKb} KB)";
            }

            if ($newAlt === '' || $overwriteAlt) {
                $newAlt = $info['proposed_alt'];
                $logs[] = "ALT SEO actualizado";
            }

            $upd = $pdo->prepare("UPDATE menu_items SET image_url = ?, image_alt = ? WHERE id = ?");
            $upd->execute([$newUrl, $newAlt, $itemId]);

            echo json_encode([
                'ok'      => true,
                'id'      => $itemId,
                'name'    => $it['name'],
                'new_url' => $newUrl,
                'new_alt' => $newAlt,
                'summary' => empty($logs) ? 'Sin cambios necesarios' : implode(' · ', $logs),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        if ($action === 'optimize_home') {
            $cfg = rrbbGetHomeConfig($pdo);
            $logs = [];

            $optSlot = function (string $url, string $label, bool $isLogo) use ($docRoot, $uploadDir, $uploadUrl, &$logs): string {
                $u = trim($url);
                if ($u === '') return $u;
                $local = migResolveLocalPath($u, $docRoot);
                if ($local) {
                    $ext  = strtolower(pathinfo($local, PATHINFO_EXTENSION));
                    $size = (int)(@filesize($local) ?: 0);
                    $alreadyOpt = ($ext === 'webp' && stripos(basename($local), 'home-') === 0 && stripos(basename($local), '-arrabbiata-') !== false && $size <= ($isLogo ? 60 * 1024 : 180 * 1024));
                    if ($alreadyOpt) {
                        $logs[] = "{$label}: ya optimizada (" . max(1, (int)round($size / 1024)) . " KB)";
                        return $u;
                    }
                    $bytes = (string)@file_get_contents($local);
                } elseif (migIsExternalUrl($u)) {
                    $f = migFetchRemoteBytes($u);
                    if (!$f['ok']) { $logs[] = "{$label}: error ({$f['error']})"; return $u; }
                    $bytes = $f['bytes'];
                } else {
                    $logs[] = "{$label}: archivo no encontrado ({$u})";
                    return $u;
                }
                $res = migSaveHomeWebp($bytes, $label, $isLogo, $uploadDir, $uploadUrl);
                if (!$res['ok']) {
                    $logs[] = "{$label}: error ({$res['error']})";
                    return $u;
                }
                $inKb  = max(1, (int)round($res['bytes_in'] / 1024));
                $outKb = max(1, (int)round($res['bytes_out'] / 1024));
                $logs[] = "{$label}: {$inKb} KB → {$outKb} KB ({$res['dims']} WebP)";
                return $res['url'];
            };

            $cfg['hero']['poster_url'] = $optSlot((string)$cfg['hero']['poster_url'], 'hero-poster-pizza-alberdi', false);
            $cfg['hero']['logo_url']   = $optSlot((string)$cfg['hero']['logo_url'], 'logo', true);

            foreach ($cfg['nosotros']['featured_photos'] as $i => $fp) {
                $cfg['nosotros']['featured_photos'][$i]['url'] = $optSlot((string)$fp['url'], 'nosotros-' . ($i + 1), false);
            }
            foreach ($cfg['nosotros']['gallery_photos'] as $i => $gp) {
                $cfg['nosotros']['gallery_photos'][$i]['url'] = $optSlot((string)$gp['url'], 'galeria-' . ($i + 1), false);
            }

            rrbbSaveHomeConfig($pdo, $cfg);
            try {
                $st = $pdo->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES ('seo_last_modified', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = CURRENT_TIMESTAMP");
                $st->execute([date('Y-m-d')]);
            } catch (Throwable $e) {}

            echo json_encode(['ok' => true, 'logs' => $logs], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        throw new Exception('Acción desconocida.');
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// ── Diagnóstico inicial (GET) ───────────────────────────────────────────────
$rows = $pdo->query("
    SELECT mi.id, mi.name, mi.description, mi.image_url, mi.image_alt, mi.is_visible, c.name AS category_name
    FROM menu_items mi
    LEFT JOIN categories c ON mi.category_id = c.id
    ORDER BY c.display_order, mi.display_order, mi.id
")->fetchAll(PDO::FETCH_ASSOC);

$pendingIds = [];
$stats = ['total' => count($rows), 'external' => 0, 'not_webp' => 0, 'missing_thumb' => 0, 'missing_alt' => 0, 'ok' => 0];
$inspected = [];
foreach ($rows as $r) {
    $info = migInspectMenuItem($r, $docRoot);
    if (in_array('external', $info['reasons'], true)) $stats['external']++;
    if (in_array('not_webp', $info['reasons'], true)) $stats['not_webp']++;
    if (in_array('missing_thumb', $info['reasons'], true)) $stats['missing_thumb']++;
    if ($info['needs_alt']) $stats['missing_alt']++;
    if ($info['needs_image'] || $info['needs_alt']) {
        $pendingIds[] = (int)$r['id'];
    } else {
        $stats['ok']++;
    }
    $inspected[] = ['row' => $r, 'info' => $info];
}

$homeCfg = rrbbGetHomeConfig($pdo);
$homePhotosDiag = [
    ['label' => 'Hero Poster (LCP)', 'url' => $homeCfg['hero']['poster_url']],
    ['label' => 'Hero Logo',         'url' => $homeCfg['hero']['logo_url']],
];
foreach ($homeCfg['nosotros']['featured_photos'] as $i => $fp) {
    $homePhotosDiag[] = ['label' => 'Nosotros foto ' . ($i + 1), 'url' => $fp['url']];
}
foreach ($homeCfg['nosotros']['gallery_photos'] as $i => $gp) {
    $homePhotosDiag[] = ['label' => 'Galería foto ' . ($i + 1), 'url' => $gp['url']];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Migración y Optimización SEO de Imágenes — Arrabbiata</title>
    <style>
        body { font-family: system-ui, -apple-system, 'Segoe UI', Arial, sans-serif; background: #f0e6d0; color: #2b1a0a; margin: 0; padding: 24px 14px 60px; }
        .wrap { max-width: 1020px; margin: 0 auto; background: #f8f6f2; border: 3px solid #1A5FBF; border-radius: 12px; padding: 24px; box-shadow: 6px 6px 0 #1A5FBF; }
        h1 { margin: 0 0 6px; color: #CC1414; font-size: 1.7rem; }
        .sub { color: #6b5340; margin: 0 0 18px; font-size: 14px; line-height: 1.5; }
        .warn-box { background: #fef3c7; border: 1.5px solid #f59e0b; color: #92400e; padding: 12px 14px; border-radius: 8px; margin-bottom: 18px; font-size: 13.5px; }
        .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 10px; margin-bottom: 18px; }
        .stat { background: #fff; border: 1.5px solid #D4B483; border-radius: 8px; padding: 12px; text-align: center; }
        .stat strong { display: block; font-size: 1.5rem; color: #CC1414; }
        .stat span { font-size: 12px; color: #6b5340; }
        .card { background: #fff; border: 2px solid #D4B483; border-radius: 10px; padding: 16px 18px; margin-bottom: 18px; }
        .card h2 { margin: 0 0 10px; font-size: 1.18rem; color: #1A5FBF; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 10px 16px; border-radius: 6px; border: 2px solid transparent; font-weight: 700; font-size: 14px; cursor: pointer; text-decoration: none; }
        .btn-red { background: #CC1414; color: #fff; border-color: #A50E0E; }
        .btn-red:hover { background: #A50E0E; }
        .btn-blue { background: #1A5FBF; color: #fff; border-color: #124ea3; }
        .btn-blue:hover { background: #124ea3; }
        .btn-danger { background: #fee2e2; color: #991b1b; border-color: #fca5a5; }
        .btn-danger:hover { background: #dc2626; color: #fff; }
        .btn:disabled { opacity: .55; cursor: not-allowed; }
        .progress { width: 100%; height: 14px; background: #e5dcc8; border-radius: 99px; overflow: hidden; margin: 10px 0; display: none; }
        .progress-bar { height: 100%; width: 0%; background: #16a34a; transition: width .2s; }
        .log { background: #1e140c; color: #f8f6f2; font-family: monospace; font-size: 12px; padding: 12px; border-radius: 8px; max-height: 240px; overflow-y: auto; display: none; margin-top: 10px; line-height: 1.55; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { border-bottom: 1px solid #e5dcc8; padding: 8px; text-align: left; vertical-align: middle; }
        th { background: #f0e6d0; font-size: 12px; text-transform: uppercase; }
        .badge { display: inline-block; padding: 2px 7px; border-radius: 99px; font-size: 11px; font-weight: 700; margin: 1px 2px; }
        .b-ext { background: #fee2e2; color: #991b1b; }
        .b-warn { background: #fef3c7; color: #92400e; }
        .b-ok { background: #dcfce7; color: #166534; }
        .thumb { width: 48px; height: 48px; object-fit: cover; border-radius: 6px; background: #efe6d6; border: 1px solid #D4B483; }
    </style>
</head>
<body>
<div class="wrap">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:6px;">
        <h1>🛠️ Migración y Optimización SEO de Imágenes</h1>
        <a href="editor.php" class="btn btn-blue" style="padding:7px 12px;font-size:13px;">← Volver al Editor</a>
    </div>
    <p class="sub">Migra fotos externas (PedidosLink / Firebase) a <code>/Uploads/</code>, convierte JPG/PNG y WebP sin optimizar al estándar SEO del editor (<code>800×800</code> + <code>-400.webp</code> con nombre SEO), completa los <code>image_alt</code> y optimiza las imágenes del Home.</p>

    <div class="warn-box">
        <strong>Script temporal de mantenimiento:</strong> antes de ejecutar se guarda un respaldo automático en <code>/Uploads/backup_migracion_seo_*.json</code>. Cuando termines y verifiques Carta + Home, usá el botón rojo de abajo para <strong>borrar este script del servidor</strong>.
    </div>

    <div class="stats">
        <div class="stat"><strong><?php echo $stats['total']; ?></strong><span>Productos en BD</span></div>
        <div class="stat"><strong><?php echo $stats['external']; ?></strong><span>Fotos externas</span></div>
        <div class="stat"><strong><?php echo $stats['not_webp']; ?></strong><span>JPG/PNG sin WebP</span></div>
        <div class="stat"><strong><?php echo $stats['missing_thumb']; ?></strong><span>Sin -400.webp</span></div>
        <div class="stat"><strong><?php echo $stats['missing_alt']; ?></strong><span>Sin ALT SEO</span></div>
        <div class="stat"><strong style="color:#16a34a;"><?php echo $stats['ok']; ?></strong><span>100% al día</span></div>
    </div>

    <!-- BLOQUE 1: OPTIMIZAR IMÁGENES DEL HOME -->
    <div class="card">
        <h2>1. Imágenes del Home (Hero poster, logo y galería)</h2>
        <p class="sub" style="margin-bottom:10px;">Optimiza <code>logolindo.png</code> y las fotos del Home a WebP liviano conservando proporción y transparencia (actualiza <code>home_config</code> automáticamente).</p>
        <table>
            <thead><tr><th>Ubicación</th><th>Archivo actual</th><th>Estado</th></tr></thead>
            <tbody>
            <?php foreach ($homePhotosDiag as $hp):
                $lp = migResolveLocalPath((string)$hp['url'], $docRoot);
                $ext = $lp ? strtolower(pathinfo($lp, PATHINFO_EXTENSION)) : '';
                $kb  = $lp ? max(1, (int)round((@filesize($lp) ?: 0) / 1024)) : null;
            ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($hp['label'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                    <td style="word-break:break-all;font-family:monospace;font-size:12px;"><?php echo htmlspecialchars((string)$hp['url'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <td>
                        <?php if ($lp): ?>
                            <span class="badge <?php echo ($ext === 'webp' && $kb <= 180) ? 'b-ok' : 'b-warn'; ?>"><?php echo strtoupper($ext); ?> · <?php echo $kb; ?> KB</span>
                        <?php elseif (migIsExternalUrl((string)$hp['url'])): ?>
                            <span class="badge b-ext">Externa</span>
                        <?php else: ?>
                            <span class="badge b-warn">No encontrada local</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div style="margin-top:12px;">
            <button type="button" class="btn btn-blue" id="btnOptHome" onclick="runOptimizeHome()">🏠 Optimizar imágenes del Home ahora</button>
        </div>
        <div class="log" id="homeLog"></div>
    </div>

    <!-- BLOQUE 2: MIGRAR PRODUCTOS DE CARTA Y TIENDA -->
    <div class="card">
        <h2>2. Productos de Carta y Tienda (<?php echo count($pendingIds); ?> pendientes de <?php echo $stats['total']; ?>)</h2>
        <div style="display:flex;flex-wrap:wrap;gap:14px;align-items:center;margin-bottom:12px;">
            <label style="display:inline-flex;align-items:center;gap:6px;font-size:13.5px;font-weight:600;cursor:pointer;">
                <input type="checkbox" id="chkOverwriteAlt"> Sobrescribir también los <code>image_alt</code> que ya tenían texto
            </label>
            <label style="display:inline-flex;align-items:center;gap:6px;font-size:13.5px;font-weight:600;cursor:pointer;">
                <input type="checkbox" id="chkForceAll"> Re-procesar TODOS los productos (incluso los ya optimizados)
            </label>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
            <button type="button" class="btn btn-red" id="btnRunAll" onclick="runMenuMigration()">⚡ Migrar y optimizar productos por lotes (con respaldo previo)</button>
            <span id="migCounter" style="font-size:13px;font-weight:700;color:#6b5340;"></span>
        </div>
        <div class="progress" id="migProgress"><div class="progress-bar" id="migBar"></div></div>
        <div class="log" id="migLog"></div>

        <div style="overflow-x:auto;margin-top:14px;max-height:420px;overflow-y:auto;">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Foto</th>
                        <th>Producto</th>
                        <th>Diagnóstico</th>
                        <th>ALT SEO actual / propuesto</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($inspected as $entry):
                    $r = $entry['row'];
                    $in = $entry['info'];
                    $labels = [
                        'external'      => ['🌐 Externa', 'b-ext'],
                        'not_webp'      => ['📦 No WebP', 'b-warn'],
                        'missing_thumb' => ['⚠️ Sin -400.webp', 'b-warn'],
                        'non_seo_name'  => ['🏷️ Nombre sin SEO', 'b-warn'],
                        'heavy_webp'    => ['🐘 Pesada (>220KB)', 'b-warn'],
                        'missing_local' => ['❌ Local faltante', 'b-ext'],
                        'missing_alt'   => ['📝 Sin ALT', 'b-warn'],
                    ];
                ?>
                    <tr id="row-item-<?php echo (int)$r['id']; ?>">
                        <td>#<?php echo (int)$r['id']; ?></td>
                        <td>
                            <?php if (!empty($r['image_url'])): ?>
                                <img class="thumb" loading="lazy" src="<?php echo htmlspecialchars((string)$r['image_url'], ENT_QUOTES, 'UTF-8'); ?>" alt="">
                            <?php else: ?>
                                <span style="font-size:11px;color:#999;">Sin foto</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong><?php echo htmlspecialchars((string)$r['name'], ENT_QUOTES, 'UTF-8'); ?></strong><br>
                            <small style="color:#6b5340;"><?php echo htmlspecialchars((string)$r['category_name'], ENT_QUOTES, 'UTF-8'); ?><?php echo $in['size_kb'] !== null ? " · {$in['size_kb']} KB" : ''; ?></small>
                        </td>
                        <td class="diag-cell">
                            <?php if (empty($in['reasons'])): ?>
                                <span class="badge b-ok">✅ Optimizada</span>
                            <?php else: foreach ($in['reasons'] as $rs): $lb = $labels[$rs] ?? [$rs, 'b-warn']; ?>
                                <span class="badge <?php echo $lb[1]; ?>"><?php echo $lb[0]; ?></span>
                            <?php endforeach; endif; ?>
                        </td>
                        <td style="font-size:12px;color:#533b27;">
                            <?php if (trim((string)$r['image_alt']) !== ''): ?>
                                <strong>Actual:</strong> <?php echo htmlspecialchars((string)$r['image_alt'], ENT_QUOTES, 'UTF-8'); ?>
                            <?php else: ?>
                                <em>Propuesto:</em> <?php echo htmlspecialchars($in['proposed_alt'], ENT_QUOTES, 'UTF-8'); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- BLOQUE 3: BORRAR ESTE SCRIPT -->
    <div class="card" style="border-color:#fca5a5;background:#fff7f7;">
        <h2 style="color:#991b1b;">3. Limpieza final (borrar este script)</h2>
        <p class="sub" style="margin-bottom:10px;">Cuando termines de migrar y verifiques que todas las fotos cargan bien en el Home y en la Carta, eliminá <code>migrate_images_seo.php</code> del servidor.</p>
        <form method="POST" onsubmit="return confirm('¿Seguro que querés borrar migrate_images_seo.php del servidor ahora?');">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="action" value="self_delete">
            <button type="submit" class="btn btn-danger">🗑️ Eliminar migrate_images_seo.php del servidor</button>
        </form>
    </div>
</div>

<script>
const CSRF = <?php echo json_encode($csrf); ?>;
const PENDING_IDS = <?php echo json_encode($pendingIds); ?>;
const ALL_IDS = <?php echo json_encode(array_map(static fn($r) => (int)$r['id'], $rows)); ?>;

function appendLog(el, text, isErr) {
    el.style.display = 'block';
    const div = document.createElement('div');
    if (isErr) div.style.color = '#fca5a5';
    div.textContent = text;
    el.appendChild(div);
    el.scrollTop = el.scrollHeight;
}

async function postAction(params) {
    const fd = new FormData();
    fd.append('csrf_token', CSRF);
    Object.keys(params).forEach(k => fd.append(k, params[k]));
    const res = await fetch('migrate_images_seo.php', { method: 'POST', body: fd });
    return await res.json();
}

async function runOptimizeHome() {
    const btn = document.getElementById('btnOptHome');
    const log = document.getElementById('homeLog');
    btn.disabled = true;
    log.innerHTML = '';
    appendLog(log, 'Creando respaldo previo...');
    try {
        const bk = await postAction({ action: 'create_backup' });
        if (bk.ok) appendLog(log, '✓ Respaldo guardado en ' + bk.file);
        appendLog(log, 'Optimizando imágenes del Home...');
        const r = await postAction({ action: 'optimize_home' });
        if (!r.ok) throw new Error(r.error || 'Error');
        (r.logs || []).forEach(l => appendLog(log, '• ' + l));
        appendLog(log, '✅ Listo. Recargá esta página o abrí el Home para verificar.');
    } catch (e) {
        appendLog(log, '❌ Error: ' + e.message, true);
    } finally {
        btn.disabled = false;
    }
}

async function runMenuMigration() {
    const forceAll = document.getElementById('chkForceAll').checked;
    const overwriteAlt = document.getElementById('chkOverwriteAlt').checked;
    const queue = forceAll ? ALL_IDS : PENDING_IDS;
    if (!queue.length) {
        alert('Todos los productos ya están optimizados. Tildá "Re-procesar TODOS" si querés forzar.');
        return;
    }
    const btn = document.getElementById('btnRunAll');
    const log = document.getElementById('migLog');
    const prog = document.getElementById('migProgress');
    const bar = document.getElementById('migBar');
    const cnt = document.getElementById('migCounter');
    btn.disabled = true;
    prog.style.display = 'block';
    log.innerHTML = '';

    try {
        appendLog(log, 'Creando respaldo previo de BD y home_config...');
        const bk = await postAction({ action: 'create_backup' });
        if (!bk.ok) throw new Error(bk.error || 'No se pudo crear respaldo');
        appendLog(log, '✓ Respaldo guardado: ' + bk.file);

        let okCount = 0, errCount = 0;
        for (let i = 0; i < queue.length; i++) {
            const id = queue[i];
            cnt.textContent = `Procesando ${i + 1} / ${queue.length} (ID #${id})...`;
            bar.style.width = Math.round(((i + 1) / queue.length) * 100) + '%';
            try {
                const r = await postAction({
                    action: 'migrate_item',
                    item_id: id,
                    overwrite_alt: overwriteAlt ? '1' : '',
                    force_reopt: forceAll ? '1' : ''
                });
                if (!r.ok) throw new Error(r.error || 'Error');
                okCount++;
                appendLog(log, `✓ #${id} ${r.name}: ${r.summary}`);
                const tr = document.getElementById('row-item-' + id);
                if (tr) {
                    const cell = tr.querySelector('.diag-cell');
                    if (cell) cell.innerHTML = '<span class="badge b-ok">✅ Migrada</span>';
                }
            } catch (itemErr) {
                errCount++;
                appendLog(log, `❌ #${id}: ${itemErr.message}`, true);
            }
        }
        cnt.textContent = `Finalizado: ${okCount} OK · ${errCount} error(es)`;
        appendLog(log, `=== COMPLETADO: ${okCount} migrado(s), ${errCount} error(es) ===`);
    } catch (e) {
        appendLog(log, '❌ Error general: ' + e.message, true);
    } finally {
        btn.disabled = false;
    }
}
</script>
</body>
</html>
