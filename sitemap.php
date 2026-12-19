<?php
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/_seo_helpers.php';
require_once __DIR__ . '/_archivo_data.php';

header('Content-Type: application/xml; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=1800');

$urls = rrbbBuildSitemapUrls($pdo, __DIR__);

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($urls as $u): ?>
  <url>
    <loc><?php echo htmlspecialchars((string)$u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8'); ?></loc>
<?php if (!empty($u['lastmod'])): ?>
    <lastmod><?php echo htmlspecialchars((string)$u['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8'); ?></lastmod>
<?php endif; ?>
    <changefreq><?php echo htmlspecialchars((string)$u['changefreq'], ENT_XML1 | ENT_QUOTES, 'UTF-8'); ?></changefreq>
    <priority><?php echo htmlspecialchars((string)$u['priority'], ENT_XML1 | ENT_QUOTES, 'UTF-8'); ?></priority>
  </url>
<?php endforeach; ?>
</urlset>
