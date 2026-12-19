<?php
declare(strict_types=1);

$docRoot = rtrim(str_replace('\\', '/', (string)($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__))), '/');
$rawUri  = (string)($_SERVER['REQUEST_URI'] ?? '/');
$path    = (string)(parse_url($rawUri, PHP_URL_PATH) ?: '/');
$query   = (string)(parse_url($rawUri, PHP_URL_QUERY) ?: '');

// Block internal / protected directories and files
if (preg_match('#(^|/)\.(git|deploy_backups)(/|$)|^/(migrations|docs|tests|data)(/|$)|^/db_connect\.php$#i', $path)) {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}
if (preg_match('#^/Uploads/.*\.(php\d?|phtml|phar|shtml|cgi|pl|svg)$#i', $path)) {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}
if (preg_match('#^/Uploads/marketing/.*\.json$#i', $path)) {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}

if ($path === '/sitemap.xml') {
    $_SERVER['SCRIPT_NAME']     = '/sitemap.php';
    $_SERVER['SCRIPT_FILENAME'] = $docRoot . '/sitemap.php';
    require $docRoot . '/sitemap.php';
    return true;
}

if (preg_match('#^/archivo/([0-9]{4})/([a-zA-Z0-9_-]+)/$#', $path, $m)) {
    $loc = '/archivo/' . $m[1] . '/' . $m[2] . ($query !== '' ? ('?' . $query) : '');
    header('Location: ' . $loc, true, 301);
    return true;
}

if (preg_match('#^/archivo/([0-9]{4})/([a-zA-Z0-9_-]+)$#', $path, $m)) {
    $_GET['arch_year'] = $m[1];
    $_GET['arch_slug'] = $m[2];
    $_SERVER['SCRIPT_NAME']     = '/archivo.php';
    $_SERVER['SCRIPT_FILENAME'] = $docRoot . '/archivo.php';
    require $docRoot . '/archivo.php';
    return true;
}

if ($path === '/archivo' || $path === '/archivo/') {
    $_SERVER['SCRIPT_NAME']     = '/archivo.php';
    $_SERVER['SCRIPT_FILENAME'] = $docRoot . '/archivo.php';
    require $docRoot . '/archivo.php';
    return true;
}

if ($path === '/carta') {
    $_SERVER['SCRIPT_NAME']     = '/carta/index.php';
    $_SERVER['SCRIPT_FILENAME'] = $docRoot . '/carta/index.php';
    require $docRoot . '/carta/index.php';
    return true;
}

if ($path === '/tienda') {
    $_SERVER['SCRIPT_NAME']     = '/tienda/index.php';
    $_SERVER['SCRIPT_FILENAME'] = $docRoot . '/tienda/index.php';
    require $docRoot . '/tienda/index.php';
    return true;
}

if ($path === '/') {
    $_SERVER['SCRIPT_NAME']     = '/index.php';
    $_SERVER['SCRIPT_FILENAME'] = $docRoot . '/index.php';
    require $docRoot . '/index.php';
    return true;
}

$target = $docRoot . $path;
if (is_dir($target) && is_file(rtrim($target, '/') . '/index.php')) {
    $idx = rtrim($target, '/') . '/index.php';
    $_SERVER['SCRIPT_NAME']     = rtrim($path, '/') . '/index.php';
    $_SERVER['SCRIPT_FILENAME'] = $idx;
    require $idx;
    return true;
}

if (is_file($target)) {
    return false;
}

http_response_code(404);
echo 'Not Found';
return true;
