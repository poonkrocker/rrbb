<?php
/**
 * api/marketing/delete.php — Elimina una versión guardada de publicación para Instagram.
 * Nunca elimina la edición histórica ni la fotografía original de la pizza.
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
    $st = $pdo->prepare("SELECT * FROM weekly_pizza_creatives WHERE id = ? AND entry_key = ? LIMIT 1");
    $st->execute([$id, $entryKey]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Publicación no encontrada.'], 404);
    }

    $outputPath = (string)($row['output_path'] ?? '');
    $sourcePath = (string)($row['source_photo_path'] ?? '');

    $del = $pdo->prepare("DELETE FROM weekly_pizza_creatives WHERE id = ? AND entry_key = ?");
    $del->execute([$id, $entryKey]);

    if ($outputPath !== '') {
        rrbbMarketingSafeDeleteManagedFile($outputPath);
        $jsonPath = preg_replace('#/[^/]+-([0-9]{8}-[0-9]{6}-[a-f0-9]{6})\.(png|jpg)$#i', '/creative-$1.json', $outputPath);
        if (is_string($jsonPath) && $jsonPath !== $outputPath) {
            rrbbMarketingSafeDeleteManagedFile($jsonPath);
        }
    }

    // Borrar la copia congelada de la fuente solo si ninguna otra versión la referencia
    if ($sourcePath !== '') {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM weekly_pizza_creatives WHERE source_photo_path = ?");
        $chk->execute([$sourcePath]);
        if ((int)$chk->fetchColumn() === 0) {
            rrbbMarketingSafeDeleteManagedFile($sourcePath);
        }
    }

    rrbbMarketingJsonResponse(['ok' => true, 'deleted_id' => $id]);
} catch (PDOException $e) {
    error_log('marketing delete db: ' . $e->getMessage());
    $isMissingTbl = ($e->getCode() === '42S02' || stripos($e->getMessage(), '1146') !== false || stripos($e->getMessage(), 'no such table') !== false);
    rrbbMarketingJsonResponse([
        'ok'    => false,
        'error' => $isMissingTbl ? 'Tabla de publicaciones pendiente de migración.' : 'No se pudo eliminar la publicación.',
    ], $isMissingTbl ? 503 : 500);
} catch (Throwable $e) {
    error_log('marketing delete: ' . $e->getMessage());
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'No se pudo eliminar la publicación.'], 500);
}
