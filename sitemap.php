<?php
declare(strict_types=1);

header('Content-Type: application/xml; charset=utf-8');

$scheme = 'http';
if (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
    (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
) {
    $scheme = 'https';
}

$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseUrl = $scheme . '://' . $host;
$lastmod = date('Y-m-d');

$urls = [
    ['loc' => '/', 'priority' => '1.0', 'changefreq' => 'daily'],
    ['loc' => '/main/inicio', 'priority' => '0.9', 'changefreq' => 'daily'],
    ['loc' => '/main/promo', 'priority' => '0.8', 'changefreq' => 'daily'],
    ['loc' => '/activity/vip', 'priority' => '0.7', 'changefreq' => 'weekly'],
    ['loc' => '/Redeem', 'priority' => '0.6', 'changefreq' => 'weekly'],
    ['loc' => '/spread', 'priority' => '0.6', 'changefreq' => 'weekly'],
    ['loc' => '/main/entrar', 'priority' => '0.5', 'changefreq' => 'monthly'],
];

echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($urls as $url): ?>
    <url>
        <loc><?= htmlspecialchars($baseUrl . $url['loc'], ENT_XML1, 'UTF-8') ?></loc>
        <lastmod><?= $lastmod ?></lastmod>
        <changefreq><?= $url['changefreq'] ?></changefreq>
        <priority><?= $url['priority'] ?></priority>
    </url>
<?php endforeach; ?>
</urlset>
