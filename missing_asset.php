<?php
$request = $_SERVER['REQUEST_URI'];
$path = parse_url($request, PHP_URL_PATH);
$relativePath = ltrim($path, '/');

if (strpos($relativePath, '..') !== false) {
    http_response_code(400);
    exit;
}

$localPath = __DIR__ . '/' . $relativePath;
$ext = strtolower(pathinfo($localPath, PATHINFO_EXTENSION));
$mime = 'application/octet-stream';

switch ($ext) {
    case 'png': $mime = 'image/png'; break;
    case 'jpg':
    case 'jpeg': $mime = 'image/jpeg'; break;
    case 'gif': $mime = 'image/gif'; break;
    case 'svg': $mime = 'image/svg+xml'; break;
    case 'webp': $mime = 'image/webp'; break;
    case 'ico': $mime = 'image/x-icon'; break;
}

if (file_exists($localPath)) {
    header("Content-Type: $mime");
    readfile($localPath);
    exit;
}

$remoteBases = [
    "https://panda99.vip/",
    "https://a89s.com/",
    "https://upload-sys-pics.bcbd123.com/",
    "https://upload-sys-pics.f-1-g-h.com/",
    "https://upload-us.bcbd123.com/",
    "https://upload-us.f-1-g-h.com/"
];

// Map local img_icons back to icons for remote fetch if needed
$remoteRelativePath = $relativePath;
if (strpos($relativePath, 'img_icons/') === 0) {
    $remoteRelativePath = str_replace('img_icons/', 'icons/', $relativePath);
}

function isValidImageContent($content, $ext) {
    if (!$content || strlen($content) < 8) return false;
    $sig = substr($content, 0, 12);
    $head = substr($content, 0, 2);
    if ($head === '<!' || $head === '<h' || $head === '<H' || $head === '<?' || stripos($sig, '<html') !== false || stripos($sig, '<!doc') !== false) {
        return false;
    }
    switch ($ext) {
        case 'png':  return substr($content, 0, 8) === "\x89PNG\r\n\x1a\n";
        case 'jpg':
        case 'jpeg': return substr($content, 0, 3) === "\xFF\xD8\xFF";
        case 'gif':  return substr($content, 0, 6) === 'GIF87a' || substr($content, 0, 6) === 'GIF89a';
        case 'webp': return substr($content, 0, 4) === 'RIFF' && substr($content, 8, 4) === 'WEBP';
        case 'ico':  return substr($content, 0, 4) === "\x00\x00\x01\x00";
        case 'svg':  return stripos($sig, '<svg') !== false || stripos($sig, '<?xml') !== false;
    }
    return false;
}

foreach ($remoteBases as $remoteBase) {
    $remoteUrl = $remoteBase . $remoteRelativePath;
    $ctx = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true]]);
    $content = @file_get_contents($remoteUrl, false, $ctx);
    if ($content === false || empty($content)) continue;

    $responseCode = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $h) {
            if (preg_match('#HTTP/\S+\s+(\d+)#', $h, $m)) { $responseCode = (int)$m[1]; break; }
        }
    }
    if ($responseCode >= 400) continue;
    if (!isValidImageContent($content, $ext)) continue;

    $dir = dirname($localPath);
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    file_put_contents($localPath, $content);
    header("Content-Type: $mime");
    echo $content;
    exit;
}

http_response_code(404);
