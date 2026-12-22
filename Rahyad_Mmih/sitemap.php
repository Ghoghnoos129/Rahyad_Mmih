<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Url;
use App\Services\SettingsService;

require __DIR__ . '/app/Bootstrap.php';

header('Content-Type: application/xml; charset=utf-8');

$allSettings = [];
if (APP_INSTALLED) {
    try {
        $allSettings = SettingsService::getAll();
    } catch (\Throwable $e) {
    }
}
$baseUrl = Url::canonicalBase($allSettings);

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
echo "  <url><loc>" . htmlspecialchars($baseUrl . '/index.php', ENT_XML1) . "</loc><changefreq>daily</changefreq><priority>1.0</priority></url>\n";
echo "  <url><loc>" . htmlspecialchars($baseUrl . '/posts.php', ENT_XML1) . "</loc><changefreq>daily</changefreq><priority>0.9</priority></url>\n";

if (APP_INSTALLED) {
    try {
        $pdo = Database::getConnection();
        foreach ($pdo->query('SELECT slug, updated_at FROM courses WHERE is_published = 1') as $c) {
            $loc = htmlspecialchars($baseUrl . '/course.php?slug=' . urlencode($c['slug']), ENT_XML1);
            $mod = date('c', strtotime((string)$c['updated_at']));
            echo "  <url><loc>{$loc}</loc><lastmod>{$mod}</lastmod><priority>0.8</priority></url>\n";
        }
        foreach ($pdo->query('SELECT slug, updated_at FROM posts WHERE is_published = 1') as $p) {
            $loc = htmlspecialchars($baseUrl . '/post.php?slug=' . urlencode($p['slug']), ENT_XML1);
            $mod = date('c', strtotime((string)$p['updated_at']));
            echo "  <url><loc>{$loc}</loc><lastmod>{$mod}</lastmod><priority>0.7</priority></url>\n";
        }
    } catch (\Throwable $e) {
        // نادیده‌گرفتن خطا در نقشه سایت
    }
}

echo '</urlset>';
