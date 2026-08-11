<?php
declare(strict_types=1);

$src = $argv[1] ?? '/var/www/html/.carta-welcome-src.png';
$out = $argv[2] ?? '/var/www/html/branding/carta-welcome-background.webp';
$quality = (int) ($argv[3] ?? 85);
$maxLong = (int) ($argv[4] ?? 1920);

if (!is_file($src)) {
    fwrite(STDERR, "source missing: {$src}\n");
    exit(1);
}
if (!function_exists('imagewebp')) {
    fwrite(STDERR, "imagewebp unavailable\n");
    exit(1);
}

$im = @imagecreatefrompng($src);
if (!$im) {
    fwrite(STDERR, "cannot decode png\n");
    exit(1);
}

$w = imagesx($im);
$h = imagesy($im);
$long = max($w, $h);
$nw = $w;
$nh = $h;
$dst = $im;

if ($long > $maxLong) {
    $scale = $maxLong / $long;
    $nw = (int) max(1, round($w * $scale));
    $nh = (int) max(1, round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
    imagefilledrectangle($dst, 0, 0, $nw, $nh, $transparent);
    imagealphablending($dst, true);
    imagecopyresampled($dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($im);
} else {
    imagesavealpha($dst, true);
}

$dir = dirname($out);
if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
    fwrite(STDERR, "cannot create dir: {$dir}\n");
    exit(1);
}

if (!imagewebp($dst, $out, $quality)) {
    imagedestroy($dst);
    fwrite(STDERR, "webp encode failed\n");
    exit(1);
}
imagedestroy($dst);
clearstatcache(true, $out);

echo json_encode([
    'ok' => true,
    'source' => $src,
    'out' => $out,
    'orig' => "{$w}x{$h}",
    'final' => "{$nw}x{$nh}",
    'quality' => $quality,
    'bytes' => filesize($out),
], JSON_UNESCAPED_SLASHES) . "\n";
