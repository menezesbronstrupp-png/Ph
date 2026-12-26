<?php
declare(strict_types=1);

header('Content-Type: text/plain; charset=utf-8');

$scheme = 'http';
if (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
    (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
) {
    $scheme = 'https';
}

$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseUrl = $scheme . '://' . $host;

echo "User-agent: *\n";
echo "Allow: /\n";
echo "Disallow: /admin/\n";
echo "Disallow: /api/\n";
echo "Disallow: /callback/\n";
echo "Disallow: /callbackpayment/\n";
echo "Disallow: /webhooks/\n";
echo "\n";
echo "Sitemap: {$baseUrl}/sitemap.xml\n";
