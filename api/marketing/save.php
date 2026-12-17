<?php
/**
 * api/marketing/save.php — Guarda una publicación generada, congela copia independiente
 *                          de la fotografía original, persiste el archivo exportado y su JSON.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../_marketing_helpers.php';

rrbbMarketingRequireAdmin();

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

rrbbMarketingVerifyCsrf();

$entryKey    = rrbbMarketingValidateEntryKey((string)($_POST['entry_key'] ?? ''));
$sourceYear  = (int)($_POST['source_year'] ?? 0);
$weekStart   = trim((string)($_POST['source_week_start'] ?? ''));
$sourceName  = trim((string)($_POST['source_name'] ?? ''));
$templateId  = trim((string)($_POST['template_id'] ?? ''));
$formatId    = trim((string)($_POST['format'] ?? ''));
$configRaw   = (string)($_POST['config_json'] ?? '');
$creativeId  = (int)($_POST['creative_id'] ?? 0);
$overwrite   = !empty($_POST['confirm_overwrite']);
$sourceUrl   = trim((string)($_POST['source_photo_url'] ?? ''));

$templates = rrbbMarketingGetTemplates();
$formats   = rrbbMarketingGetFormats();

if ($entryKey === '') {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Clave histórica de edición inválida.'], 400);
}
if ($sourceYear < 2022 || $sourceYear > 2100) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Año de edición inválido.'], 400);
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart)) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Fecha de inicio de semana inválida.'], 400);
}
if ($sourceName === '' || mb_strlen($sourceName, 'UTF-8') > 200) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Nombre de pizza inválido.'], 400);
}
if (!isset($templates[$templateId])) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Plantilla no válida.'], 400);
}
if (!isset($formats[$formatId])) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Formato no válido.'], 400);
}

$configArr = json_decode($configRaw, true);
if (!is_array($configArr) || strlen($configRaw) > 65536) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Configuración de diseño inválida.'], 400);
}

$maxOutputBytes = 12 * 1024 * 1024;
$maxSourceBytes = 10 * 1024 * 1024;

if (empty($_FILES['output_file']) || !is_uploaded_file($_FILES['output_file']['tmp_name'])) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Falta la imagen exportada.'], 400);
}
$outFile = $_FILES['output_file'];
if ((int)$outFile['error'] !== UPLOAD_ERR_OK || (int)$outFile['size'] <= 0 || (int)$outFile['size'] > $maxOutputBytes) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Archivo de imagen exportada inválido o demasiado grande (máx. 12 MB).'], 400);
}
$outBytes = (string)file_get_contents($outFile['tmp_name']);
$outMime  = rrbbMarketingDetectMimeFromBytes($outBytes);
if (!in_array($outMime, ['image/png', 'image/jpeg'], true)) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'El resultado exportado debe ser PNG o JPG.'], 400);
}
$outExt = rrbbMarketingMimeToExt($outMime);

$createdFiles = [];

try {
    $existingRow = null;
    if ($creativeId > 0) {
        $st = $pdo->prepare("SELECT * FROM weekly_pizza_creatives WHERE id = ? AND entry_key = ? LIMIT 1");
        $st->execute([$creativeId, $entryKey]);
        $existingRow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$existingRow) {
            rrbbMarketingJsonResponse(['ok' => false, 'error' => 'La publicación a actualizar no existe.'], 404);
        }
        if (!$overwrite) {
            rrbbMarketingJsonResponse([
                'ok'               => false,
                'needs_confirm'    => true,
                'error'            => 'Ya existe esta versión guardada. Confirmá si querés sobrescribirla o guardala como una nueva versión.',
            ], 409);
        }
    }

    $dirInfo = rrbbMarketingEnsureEntryDir($sourceYear, $entryKey);
    $absDir  = $dirInfo['abs'];
    $relDir  = $dirInfo['rel'];

    // 1. Congelar fotografía fuente independiente
    $sourcePhotoRel = $existingRow ? (string)$existingRow['source_photo_path'] : '';

    $hasUploadedSource = !empty($_FILES['source_photo_file']) && is_uploaded_file($_FILES['source_photo_file']['tmp_name']);
    $needNewSource     = $hasUploadedSource || $sourcePhotoRel === '' || !empty($_POST['replace_source_photo']);

    if ($needNewSource) {
        $srcBytes = '';
        $srcExt   = '';

        if ($hasUploadedSource) {
            $sf = $_FILES['source_photo_file'];
            if ((int)$sf['error'] === UPLOAD_ERR_OK && (int)$sf['size'] > 0 && (int)$sf['size'] <= $maxSourceBytes) {
                $srcBytes = (string)file_get_contents($sf['tmp_name']);
                $srcMime  = rrbbMarketingDetectMimeFromBytes($srcBytes);
                $srcExt   = rrbbMarketingMimeToExt($srcMime);
                if ($srcExt === '') {
                    throw new InvalidArgumentException('La fotografía original debe ser JPG, PNG, WEBP o GIF.');
                }
            }
        } elseif ($sourceUrl !== '') {
            if (stripos($sourceUrl, '/Uploads/') === 0) {
                $localAbs = rrbbMarketingResolveLocalUploadFile($sourceUrl);
                if ($localAbs !== null && filesize($localAbs) <= $maxSourceBytes) {
                    $srcBytes = (string)file_get_contents($localAbs);
                    $srcMime  = rrbbMarketingDetectMimeFromBytes($srcBytes);
                    $srcExt   = rrbbMarketingMimeToExt($srcMime);
                }
            } elseif (preg_match('#^https://#i', $sourceUrl)) {
                $fetched  = rrbbMarketingFetchRemoteImage($sourceUrl, $maxSourceBytes, isset($config) && is_array($config) ? $config : null);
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
                if (@file_put_contents($srcAbs, $srcBytes) === false) {
                    throw new RuntimeException('No se pudo congelar la copia de la fotografía.');
                }
                $createdFiles[] = $srcAbs;
            }
            $sourcePhotoRel = $relDir . '/' . $srcName;
        }
    }

    // 2. Guardar imagen exportada con nombre seguro y único
    $versionTag = date('Ymd-His') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
    $fmtSlug    = $formats[$formatId]['file'];
    $outName    = $fmtSlug . '-' . $versionTag . '.' . $outExt;
    $outAbs     = $absDir . '/' . $outName;
    if (@file_put_contents($outAbs, $outBytes) === false) {
        throw new RuntimeException('No se pudo guardar la imagen exportada.');
    }
    $createdFiles[] = $outAbs;
    $outRel         = $relDir . '/' . $outName;

    // 3. Guardar JSON de metadata junto a los archivos (bloqueado por .htaccess)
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
    $jsonName = 'creative-' . $versionTag . '.json';
    $jsonAbs  = $absDir . '/' . $jsonName;
    @file_put_contents($jsonAbs, json_encode($metaPayload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    if (is_file($jsonAbs)) {
        $createdFiles[] = $jsonAbs;
    }

    // 4. Persistir en base de datos
    $now = date('Y-m-d H:i:s');
    $cleanCfgJson = json_encode($configArr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if ($existingRow && $overwrite) {
        $oldOutput = (string)$existingRow['output_path'];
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
        if ($oldOutput !== '' && $oldOutput !== $outRel) {
            rrbbMarketingSafeDeleteManagedFile($oldOutput);
            $oldJson = preg_replace('#/[^/]+-([0-9]{8}-[0-9]{6}-[a-f0-9]{6})\.(png|jpg)$#i', '/creative-$1.json', $oldOutput);
            if (is_string($oldJson) && $oldJson !== $oldOutput) {
                rrbbMarketingSafeDeleteManagedFile($oldJson);
            }
        }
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

    rrbbMarketingJsonResponse([
        'ok'   => true,
        'item' => [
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
    ]);
} catch (PDOException $e) {
    foreach ($createdFiles as $fp) {
        if (is_file($fp)) {
            @unlink($fp);
        }
    }
    error_log('marketing save db: ' . $e->getMessage());
    $isMissingTbl = ($e->getCode() === '42S02' || stripos($e->getMessage(), '1146') !== false || stripos($e->getMessage(), 'no such table') !== false);
    rrbbMarketingJsonResponse([
        'ok'    => false,
        'error' => $isMissingTbl ? 'Tabla de publicaciones pendiente de migración.' : 'No se pudo guardar la publicación.',
    ], $isMissingTbl ? 503 : 500);
} catch (Throwable $e) {
    foreach ($createdFiles as $fp) {
        if (is_file($fp)) {
            @unlink($fp);
        }
    }
    error_log('marketing save: ' . $e->getMessage());
    $isBadInput = ($e instanceof InvalidArgumentException);
    $msg = $isBadInput ? $e->getMessage() : 'No se pudo guardar la publicación.';
    rrbbMarketingJsonResponse(['ok' => false, 'error' => $msg], $isBadInput ? 400 : 500);
}
