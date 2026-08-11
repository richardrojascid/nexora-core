<?php
declare(strict_types=1);

/**
 * Sirve fotografías de producto desde uploads/products/ de forma controlada.
 * No expone el árbol /uploads/ completo.
 *
 * Uso: /product-image.php?f=<slug>.webp[&v=filemtime]
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/branding.php';
require_once __DIR__ . '/includes/ProductImage.php';

send_security_headers('public');
PublicHostGuard::enforcePublicAllowlist();

if (PublicHostGuard::isPublicHost()) {
    PublicHostGuard::assertPublicMenuAccess();
}

$parsed = ProductImage::parseSafeFilename((string) ($_GET['f'] ?? ''));
if ($parsed === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    echo 'Not Found';
    exit;
}

$dir = ProductImage::productsDir();
if ($dir === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    echo 'Not Found';
    exit;
}

$realDir = realpath($dir);
if ($realDir === false) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    echo 'Not Found';
    exit;
}

$candidate = $realDir . DIRECTORY_SEPARATOR . $parsed['filename'];
if (!is_file($candidate)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    echo 'Not Found';
    exit;
}

$realFile = realpath($candidate);
if ($realFile === false || !str_starts_with($realFile, $realDir . DIRECTORY_SEPARATOR)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    echo 'Not Found';
    exit;
}

$mtime = filemtime($realFile) ?: time();
$etag = '"' . hash('sha256', $realFile . '|' . $mtime) . '"';
$contentType = ProductImage::contentTypeForExt($parsed['ext']);

header('Content-Type: ' . $contentType);
header('Cache-Control: public, max-age=31536000, immutable');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
header('ETag: ' . $etag);
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

if (
    (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string) $_SERVER['HTTP_IF_NONE_MATCH']) === $etag)
    || (
        isset($_SERVER['HTTP_IF_MODIFIED_SINCE'])
        && strtotime((string) $_SERVER['HTTP_IF_MODIFIED_SINCE']) >= $mtime
    )
) {
    http_response_code(304);
    exit;
}

header('Content-Length: ' . (string) filesize($realFile));
readfile($realFile);
