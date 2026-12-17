<?php
/**
 * api/marketing/proxy_image.php — Proxy autenticado y protegido contra SSRF para servir
 *                                 fotografías externas históricas desde el mismo origen y
 *                                 evitar bloqueos CORS al exportar el canvas.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../_marketing_helpers.php';

rrbbMarketingRequireAdmin();

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'Método no permitido.'], 405);
}

$url = trim((string)($_GET['url'] ?? ''));
if ($url === '' || !preg_match('#^https://#i', $url)) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'URL de imagen inválida (solo HTTPS permitido).'], 400);
}

try {
    $img = rrbbMarketingFetchRemoteImage($url, 8 * 1024 * 1024);
    header('Content-Type: ' . $img['mime']);
    header('Content-Length: ' . strlen($img['bytes']));
    header('Cache-Control: private, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    echo $img['bytes'];
    exit;
} catch (InvalidArgumentException $e) {
    rrbbMarketingJsonResponse(['ok' => false, 'error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    error_log('marketing proxy_image: ' . $e->getMessage());
    rrbbMarketingJsonResponse(['ok' => false, 'error' => 'No se pudo cargar la imagen remota.'], 502);
}
