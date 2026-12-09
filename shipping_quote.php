<?php
/**
 * shipping_quote.php — Endpoint JSON para cotizar envíos por distancia (Google Maps + tabla de cadetes).
 * Usado por Carta (index.php / carta/), Tienda (tienda/) y el probador de editor.php.
 */

declare(strict_types=1);
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/_shipping_helpers.php';
date_default_timezone_set('America/Argentina/Cordoba');

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Validación liviana de Origin / Referer para evitar abuso externo de la API de Google
$originHeader = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
if ($originHeader !== '') {
    $host = strtolower((string)(parse_url($originHeader, PHP_URL_HOST) ?? ''));
    if ($host !== '' && !preg_match('/(^|\.)((arrabbiata|lafamosa)\.com\.ar|localhost|127\.0\.0\.1)$/i', $host)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Origen no autorizado.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$raw = (string)file_get_contents('php://input');
if (strlen($raw) > 4000) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Solicitud demasiado grande.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$data = json_decode($raw, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'JSON inválido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$address = trim((string)($data['address'] ?? ''));
$channel = strtolower(trim((string)($data['channel'] ?? 'tienda')));
if (!in_array($channel, ['tienda', 'carta', 'test'], true)) {
    $channel = 'tienda';
}

try {
    $quote = rrbbQuoteShipping($pdo, isset($config) && is_array($config) ? $config : null, $address, $channel);
    echo json_encode($quote, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('shipping_quote.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'No pudimos calcular el envío en este momento.'], JSON_UNESCAPED_UNICODE);
}
