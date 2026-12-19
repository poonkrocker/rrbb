<?php
/**
 * api/marketing/save.php — Guarda una publicación generada de forma transaccional y atómica.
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
if (empty($_FILES['output_file']) || !is_uploaded_file($_FILES['output_file']['tmp_name'])) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Falta la imagen exportada.'], 400);
}
$outFile = $_FILES['output_file'];
if ((int)$outFile['error'] !== UPLOAD_ERR_OK || (int)$outFile['size'] <= 0 || (int)$outFile['size'] > $maxOutputBytes) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Archivo de imagen exportada inválido o demasiado grande (máx. 12 MB).'], 400);
}
$outBytes = (string)file_get_contents($outFile['tmp_name']);
$outMime  = rrbbMarketingDetectMimeFromBytes($outBytes);
$outInfo  = @getimagesizefromstring($outBytes);
if (!in_array($outMime, ['image/png', 'image/jpeg'], true) || !is_array($outInfo) || ($outInfo[0] ?? 0) <= 0) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'El resultado exportado debe ser PNG o JPG válido.'], 400);
}
$outExt = rrbbMarketingMimeToExt($outMime);

try {
    $res = rrbbMarketingSaveCreative(
        $pdo,
        [
            'entry_key'            => $entryKey,
            'source_year'          => $sourceYear,
            'source_week_start'    => $weekStart,
            'source_name'          => $sourceName,
            'template_id'          => $templateId,
            'format'               => $formatId,
            'config_arr'           => $configArr,
            'creative_id'          => $creativeId,
            'confirm_overwrite'    => $overwrite,
            'output_bytes'         => $outBytes,
            'output_mime'          => $outMime,
            'output_ext'           => $outExt,
            'source_upload'        => $_FILES['source_photo_file'] ?? null,
            'source_photo_url'     => $sourceUrl,
            'replace_source_photo' => !empty($_POST['replace_source_photo']),
        ],
        isset($config) && is_array($config) ? $config : null
    );

    $status = (int)($res['status'] ?? 200);
    unset($res['status']);
    rrbbMarketingJsonResponse($res, $status);
} catch (PDOException $e) {
    error_log('marketing save db: ' . $e->getMessage());
    $isMissingTbl = ($e->getCode() === '42S02' || stripos($e->getMessage(), '1146') !== false || stripos($e->getMessage(), 'no such table') !== false);
    rrbbMarketingJsonResponse([
        'ok'    => false,
        'error' => $isMissingTbl ? 'Tabla de publicaciones pendiente de migración.' : 'No se pudo guardar la publicación.',
    ], $isMissingTbl ? 503 : 500);
} catch (InvalidArgumentException $e) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    error_log('marketing save: ' . $e->getMessage());
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'No se pudo guardar la publicación.'], 500);
}
