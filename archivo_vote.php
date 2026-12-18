<?php
/**
 * archivo_vote.php — Endpoint POST JSON para puntuar pizzas del archivo (1 a 5 estrellas).
 *
 * Un único voto por usuario por pizza; devuelve el puntaje promedio y el conteo
 * recién después de registrar (o confirmar) el voto.
 */

declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/_archivo_data.php';
require_once __DIR__ . '/_archivo_votes_helpers.php';

date_default_timezone_set('America/Argentina/Cordoba');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$originHeader = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
if ($originHeader !== '') {
    $host = strtolower((string)(parse_url($originHeader, PHP_URL_HOST) ?? ''));
    if ($host !== '' && !preg_match('/(^|\.)((arrabbiata|lafamosa)\.com\.ar|localhost|127\.0\.0\.1)$/i', $host)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Origen no autorizado.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$raw = (string)file_get_contents('php://input', false, null, 0, 4097);
if ($raw === '' || strlen($raw) > 4096) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Solicitud inválida.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$body = json_decode($raw, true);
if (!is_array($body)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'JSON inválido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$pizzaKey = trim((string)($body['pizza_key'] ?? ''));
$rating   = filter_var($body['rating'] ?? null, FILTER_VALIDATE_INT);

if ($pizzaKey === '' || strlen($pizzaKey) > 96 || $rating === false || $rating < 1 || $rating > 5) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Datos de puntuación inválidos.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$votesConfig = (isset($config) && is_array($config)) ? $config : null;
if (!rrbbVotesIsConfigured($votesConfig)) {
    error_log('archivo_vote: falta votes_secret/track_salt en config.php');
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'El sistema de votaciones no está disponible temporalmente.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $catalog = rrbbArchivoLoadCatalog($pdo);
    $matched = null;
    $reqNorm = strtolower($pizzaKey);
    $canonKey = $catalog['key_map'][$reqNorm] ?? '';
    foreach ($catalog['pizzas'] as $pz) {
        if (strtolower((string)$pz['key']) === ($canonKey !== '' ? $canonKey : $reqNorm)) {
            $matched = $pz;
            break;
        }
    }

    if ($matched === null) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Pizza no encontrada en el archivo.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $canonicalKey = (string)$matched['key'];
    $voterCtx     = rrbbGetVoterContext($votesConfig, true);

    $res = rrbbCastPizzaVote(
        $pdo,
        $canonicalKey,
        $matched['db_id'] !== null ? (int)$matched['db_id'] : null,
        (int)$rating,
        $voterCtx
    );

    if (empty($res['ok'])) {
        http_response_code((int)($res['code'] ?? 400));
        unset($res['code']);
    }

    echo json_encode($res, JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('archivo_vote db error: ' . $e->getMessage());
    $isMissingTbl = ($e->getCode() === '42S02' || stripos($e->getMessage(), '1146') !== false || stripos($e->getMessage(), 'no such table') !== false);
    http_response_code(503);
    echo json_encode([
        'ok'    => false,
        'error' => $isMissingTbl ? 'Sistema de votaciones pendiente de migración.' : 'No pudimos guardar tu voto en este momento.',
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('archivo_vote error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No pudimos guardar tu voto en este momento.'], JSON_UNESCAPED_UNICODE);
}
