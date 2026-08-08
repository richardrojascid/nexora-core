<?php
declare(strict_types=1);

/**
 * Sirve favicons (y futuros assets de branding) desde el directorio del tenant
 * o el fallback del Core. Solo archivos PNG de la lista blanca.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/branding.php';

$name = brand_favicon_name((string) ($_GET['f'] ?? 'favicon-32x32.png'));
$path = brand_favicon_file($name);

if (!is_file($path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Favicon no encontrado';
    exit;
}

$mtime = filemtime($path) ?: time();
$etag = '"' . md5($path . '|' . $mtime) . '"';

header('Content-Type: image/png');
header('Cache-Control: public, max-age=86400');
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
