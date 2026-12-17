<?php
/**
 * api/marketing/delete.php — Elimina de forma transaccional una versión guardada.
 * Nunca elimina la edición histórica ni la fotografía fuente si otra versión la utiliza.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../db_connect.php';
require_once __DIR__ . '/../../_marketing_helpers.php';

rrbbMarketingRequireAdmin();

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

rrbbMarketingVerifyCsrf();

$id       = (int)($_POST['id'] ?? 0);
$entryKey = rrbbMarketingValidateEntryKey((string)($_POST['entry_key'] ?? ''));

if ($id <= 0 || $entryKey === '') {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Identificador o clave de edición inválidos.'], 400);
}

try {
    $res    = rrbbMarketingDeleteCreative($pdo, $id, $entryKey);
    $status = (int)($res['status'] ?? 200);
    unset($res['status']);
    rrbbMarketingJsonResponse($res, $status);
} catch (PDOException $e) {
    error_log('marketing delete db: ' . $e->getMessage());
    $isMissingTbl = ($e->getCode() === '42S02' || stripos($e->getMessage(), '1146') !== false || stripos($e->getMessage(), 'no such table') !== false);
    rrbbMarketingJsonResponse([
        'ok'    => false,
        'error' => $isMissingTbl ? 'Tabla de publicaciones pendiente de migración.' : 'No se pudo eliminar la publicación.',
    ], $isMissingTbl ? 503 : 500);
} catch (InvalidArgumentException $e) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    error_log('marketing delete: ' . $e->getMessage());
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'No se pudo eliminar la publicación.'], 500);
}
