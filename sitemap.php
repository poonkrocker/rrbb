<?php
/**
 * sitemap.php — Sitemap XML dinámico (servido en /sitemap.xml vía .htaccess).
 * Lista las URLs canónicas principales de Pizzería Arrabbiata y detecta si la Tienda tiene productos activos.
 */

declare(strict_types=1);
require_once __DIR__ . '/db_connect.php';

date_default_timezone_set('America/Argentina/Cordoba');
header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');

$lastmod     = date('Y-m-d');
$hasStore    = false;

try {
    $stMod = $pdo->query("SELECT DATE_FORMAT(MAX(updated_at), '%Y-%m-%d') FROM site_settings");
    $dbDate = $stMod ? $stMod->fetchColumn() : false;
    if (is_string($dbDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dbDate)) {
        $lastmod = $dbDate;
    }
} catch (Throwable $e) {
    // Usa fecha actual si site_settings no responde
}

try {
    $stStore = $pdo->query("
        SELECT COUNT(*)
        FROM menu_items mi
        JOIN categories c ON mi.category_id = c.id
        WHERE mi.is_visible = 1
          AND LOWER(c.name) LIKE '%tienda%'
    ");
    $hasStore = ((int)($stStore ? $stStore->fetchColumn() : 0)) > 0;
} catch (Throwable $e) {
    $hasStore = false;
}

$urls = [
    [
        'loc'        => 'https://arrabbiata.com.ar/',
        'lastmod'    => $lastmod,
        'changefreq' => 'weekly',
        'priority'   => '1.0',
    ],
    [
        'loc'        => 'https://carta.arrabbiata.com.ar/',
        'lastmod'    => $lastmod,
        'changefreq' => 'daily',
        'priority'   => '0.9',
    ],
];

if ($hasStore) {
    $urls[] = [
        'loc'        => 'https://tienda.arrabbiata.com.ar/',
        'lastmod'    => $lastmod,
        'changefreq' => 'weekly',
        'priority'   => '0.8',
    ];
}

if (is_file(__DIR__ . '/archivo.php')) {
    $urls[] = [
        'loc'        => 'https://arrabbiata.com.ar/archivo',
        'lastmod'    => $lastmod,
        'changefreq' => 'weekly',
        'priority'   => '0.8',
    ];
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($urls as $u): ?>
  <url>
    <loc><?php echo htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8'); ?></loc>
    <lastmod><?php echo htmlspecialchars($u['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8'); ?></lastmod>
    <changefreq><?php echo htmlspecialchars($u['changefreq'], ENT_XML1 | ENT_QUOTES, 'UTF-8'); ?></changefreq>
    <priority><?php echo htmlspecialchars($u['priority'], ENT_XML1 | ENT_QUOTES, 'UTF-8'); ?></priority>
  </url>
<?php endforeach; ?>
</urlset>
