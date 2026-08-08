<?php
declare(strict_types=1);

const BRAND_LOGO_CENTRAL = 'assets/images/fuente-cabrina-logo.svg';
const BRAND_LOGO_CIRCULAR = 'assets/images/fuente-cabrina-logo.svg';
const BRAND_LOGO_BANNER = 'assets/images/fuente-cabrina-logo.svg';

/** Favicons PNG admitidos (pestaña del navegador / apple-touch). */
const BRAND_FAVICON_FILES = [
    'favicon-32x32.png',
    'favicon-48x48.png',
    'favicon-180x180.png',
];

function brand_path(string $asset, string $base = ''): string
{
    $prefix = $base !== '' ? rtrim($base, '/') . '/' : '';
    return $prefix . $asset;
}

/** Evita caché del navegador tras actualizar CSS/JS */
function asset_url(string $asset, string $base = ''): string
{
    $path = brand_path($asset, $base);
    $full = BASE_PATH . '/' . ltrim($asset, '/');
    $version = is_file($full) ? (string) filemtime($full) : APP_VERSION;
    return $path . '?v=' . rawurlencode($version);
}

/**
 * Directorio de branding del tenant (filesystem).
 * Prioridad: BRANDING_PATH → carpeta de BRAND_LOGO → ./branding → /var/www/tenant/branding.
 */
function brand_assets_dir(): string
{
    if (defined('BRANDING_PATH')) {
        $configured = (string) BRANDING_PATH;
        if ($configured !== '' && is_dir($configured)) {
            return rtrim($configured, '/');
        }
    }

    if (defined('BRAND_LOGO_PATH')) {
        $logoPath = (string) BRAND_LOGO_PATH;
        if ($logoPath !== '') {
            $dir = rtrim(str_replace('\\', '/', dirname($logoPath)), '/');
            if (is_dir($dir) && str_ends_with($dir, '/branding')) {
                return $dir;
            }
        }
    }

    $local = BASE_PATH . '/branding';
    if (is_dir($local)) {
        return $local;
    }

    if (is_dir('/var/www/tenant/branding')) {
        return '/var/www/tenant/branding';
    }

    return BASE_PATH . '/assets/images';
}

function brand_favicon_name(string $name): string
{
    $name = basename($name);
    if (!in_array($name, BRAND_FAVICON_FILES, true)) {
        return 'favicon-32x32.png';
    }
    return $name;
}

/**
 * Ruta filesystem del favicon: branding del tenant, o default del Core.
 */
function brand_favicon_file(string $name): string
{
    $name = brand_favicon_name($name);
    $tenantFile = brand_assets_dir() . '/' . $name;
    if (is_file($tenantFile)) {
        return $tenantFile;
    }
    return BASE_PATH . '/assets/images/' . $name;
}

/**
 * URL pública del favicon con ?v=filemtime().
 * Sirve archivos bajo el webroot directamente; si viven fuera (volumen tenant),
 * usa branding-asset.php.
 */
function brand_favicon_url(string $name, string $base = ''): string
{
    $name = brand_favicon_name($name);
    $fs = brand_favicon_file($name);
    $version = is_file($fs)
        ? (string) filemtime($fs)
        : (defined('APP_VERSION') ? (string) APP_VERSION : '1');

    $prefix = $base !== '' ? rtrim($base, '/') . '/' : '';
    $basePath = rtrim(str_replace('\\', '/', BASE_PATH), '/');
    $fsNorm = str_replace('\\', '/', $fs);

    if (str_starts_with($fsNorm, $basePath . '/')) {
        $rel = ltrim(substr($fsNorm, strlen($basePath)), '/');
        return $prefix . $rel . '?v=' . rawurlencode($version);
    }

    return $prefix . 'branding-asset.php?f=' . rawurlencode($name) . '&v=' . rawurlencode($version);
}
