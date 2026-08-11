<?php
declare(strict_types=1);

/**
 * Sirve assets de branding desde el directorio del tenant / branding local.
 * Lista blanca estricta: favicons PNG + fondo portada Carta (webp).
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/branding.php';

$raw = (string) ($_GET['f'] ?? 'favicon-32x32.png');
$publicName = brand_public_asset_name($raw);
$path = '';
$contentType = 'image/png';

if ($publicName !== '') {
    $path = brand_public_asset_file($publicName);
    $ext = strtolower(pathinfo($publicName, PATHINFO_EXTENSION));
    $contentType = match ($ext) {
        'webp' => 'image/webp',
        'svg' => 'image/svg+xml',
        'jpg', 'jpeg' => 'image/jpeg',
        default => 'image/png',
    };
} else {
    $name = brand_favicon_name($raw);
    $path = brand_favicon_file($name);
    $contentType = 'image/png';
}

if ($path === '' || !is_file($path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Asset de branding no encontrado';
    exit;
}

$mtime = filemtime($path) ?: time();
$etag = '"' . md5($path . '|' . $mtime) . '"';

header('Content-Type: ' . $contentType);
header('Cache-Control: public, max-age=31536000, immutable');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
header('ETag: ' . $etag);
header('X-Content-Type-Options: nosniff');

if (
    (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag)
    || (
        isset($_SERVER['HTTP_IF_MODIFIED_SINCE'])
        && strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']) >= $mtime
    )
) {
    http_response_code(304);
    exit;
}

header('Content-Length: ' . (string) filesize($path));
readfile($path);
