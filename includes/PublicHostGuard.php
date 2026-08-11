<?php
declare(strict_types=1);

/**
 * Aislamiento por Host para el subdominio de carta pública.
 * Defense-in-depth: no sustituye la allowlist de Nginx.
 */
final class PublicHostGuard
{
    public static function currentHost(): string
    {
        $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
        return $host;
    }

    /** @return list<string> */
    public static function publicHosts(): array
    {
        $raw = defined('PUBLIC_MENU_HOSTS')
            ? (string) PUBLIC_MENU_HOSTS
            : env_string('PUBLIC_MENU_HOSTS', '');
        if ($raw === '') {
            return [];
        }
        $hosts = [];
        foreach (explode(',', $raw) as $part) {
            $h = strtolower(trim($part));
            if ($h !== '') {
                $hosts[] = $h;
            }
        }
        return array_values(array_unique($hosts));
    }

    public static function isPublicHost(?string $host = null): bool
    {
        $host = strtolower(trim($host ?? self::currentHost()));
        if ($host === '') {
            return false;
        }
        return in_array($host, self::publicHosts(), true);
    }

    public static function isLocalDevHost(?string $host = null): bool
    {
        if (!env_bool('PUBLIC_MENU_ALLOW_LOCAL', false) && !(defined('PUBLIC_MENU_ALLOW_LOCAL') && PUBLIC_MENU_ALLOW_LOCAL)) {
            return false;
        }
        $host = strtolower(trim($host ?? self::currentHost()));
        $name = explode(':', $host)[0];
        return in_array($name, ['localhost', '127.0.0.1', '::1'], true);
    }

    public static function requestPath(): string
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            $path = (string) ($_SERVER['SCRIPT_NAME'] ?? '/');
        }
        return $path;
    }

    public static function isAllowedOnPublicHost(string $path): bool
    {
        if ($path === '/carta' || str_starts_with($path, '/carta/')) {
            return true;
        }
        if ($path === '/api/public-menu.php') {
            return true;
        }
        if (str_starts_with($path, '/assets/modules/public-menu/')) {
            return true;
        }
        // Branding / favicons necesarios para la carta
        if ($path === '/branding-asset.php') {
            return true;
        }
        if ($path === '/product-image.php') {
            return true;
        }
        if (str_starts_with($path, '/assets/images/')) {
            $base = basename($path);
            $allowed = [
                'favicon-32x32.png',
                'favicon-48x48.png',
                'favicon-180x180.png',
            ];
            if (in_array($base, $allowed, true)) {
                return true;
            }
            // logos SVG/PNG de branding embebidos en assets
            if (preg_match('/\.(svg|png|jpg|jpeg|webp)$/i', $base) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * En host público: 404 si la ruta no está en la allowlist.
     */
    public static function enforcePublicAllowlist(): void
    {
        if (!self::isPublicHost()) {
            return;
        }
        $path = self::requestPath();
        if (self::isAllowedOnPublicHost($path)) {
            return;
        }
        self::notFound();
    }

    /**
     * En entries staff/API privadas: 404 si el Host es el de carta pública.
     */
    public static function denyIfPublicHost(): void
    {
        if (self::isPublicHost()) {
            self::notFound();
        }
    }

    /**
     * /carta/ y /api/public-menu.php exigen módulo activo Y Host autorizado.
     *
     * Autorizado =
     *   - HTTP_HOST ∈ PUBLIC_MENU_HOSTS, o
     *   - excepción local: PUBLIC_MENU_ALLOW_LOCAL=1 + Host localhost/127.0.0.1
     *     + APP_ENV distinto de production.
     *
     * denyIfPublicHost() sigue bloqueando rutas staff solo cuando el Host es público.
     */
    public static function assertPublicMenuAccess(): void
    {
        if (!module_enabled('PUBLIC_MENU')) {
            self::notFound();
        }

        if (self::isPublicHost()) {
            return;
        }

        $appEnv = defined('APP_ENV') ? (string) APP_ENV : 'production';
        if (self::isLocalDevHost() && $appEnv !== 'production') {
            return;
        }

        self::notFound();
    }

    public static function notFound(): void
    {
        if (!headers_sent()) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=UTF-8');
            header('Cache-Control: no-store');
        }
        echo 'Not Found';
        exit;
    }
}
