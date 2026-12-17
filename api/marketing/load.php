<?php
/**
 * api/marketing/load.php — Recupera las publicaciones guardadas para una edición histórica.
 * Requiere sesión de administrador activa.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../_marketing_helpers.php';

rrbbMarketingRequireAdmin();

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

$rawKey = (string)($_GET['entry_key'] ?? $_POST['entry_key'] ?? '');
$entryKey = rrbbMarketingValidateEntryKey($rawKey);
if ($entryKey === '') {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Clave histórica de edición inválida.'], 400);
}

try {
    $st = $pdo->prepare("
        SELECT id, entry_key, source_year, source_week_start, source_name,
               template_id, format, config_json, source_photo_path,
               output_path, output_mime, created_at, updated_at
        FROM weekly_pizza_creatives
        WHERE entry_key = ?
        ORDER BY updated_at DESC, id DESC
    ");
    $st->execute([$entryKey]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $items = [];
    foreach ($rows as $r) {
        $cfg = json_decode((string)($r['config_json'] ?? '{}'), true);
        $items[] = [
            'id'                => (int)$r['id'],
            'entry_key'         => (string)$r['entry_key'],
            'source_year'       => (int)$r['source_year'],
            'source_week_start' => (string)$r['source_week_start'],
            'source_name'       => (string)$r['source_name'],
            'template_id'       => (string)$r['template_id'],
            'format'            => (string)$r['format'],
            'config'            => is_array($cfg) ? $cfg : [],
            'source_photo_path' => (string)$r['source_photo_path'],
            'output_path'       => (string)$r['output_path'],
            'output_mime'       => (string)$r['output_mime'],
            'created_at'        => (string)$r['created_at'],
            'updated_at'        => (string)$r['updated_at'],
        ];
    }

    rrbbMarketingJsonResponse(['ok' => true, 'entry_key' => $entryKey, 'items' => $items]);
} catch (PDOException $e) {
    error_log('marketing load db: ' . $e->getMessage());
    $isMissingTbl = ($e->getCode() === '42S02' || stripos($e->getMessage(), '1146') !== false || stripos($e->getMessage(), 'no such table') !== false);
    rrbbMarketingJsonResponse([
        'ok'    => false,
        'error' => $isMissingTbl ? 'Tabla de publicaciones pendiente de migración.' : 'No se pudieron cargar las publicaciones guardadas.',
    ], $isMissingTbl ? 503 : 500);
} catch (Throwable $e) {
    error_log('marketing load: ' . $e->getMessage());
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'No se pudieron cargar las publicaciones guardadas.'], 500);
}
