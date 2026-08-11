<?php
declare(strict_types=1);

/**
 * Cabeceras de seguridad por contexto (staff | public).
 */
function send_security_headers(string $context = 'staff'): void
{
    if (headers_sent()) {
        return;
    }

    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');

    if ($context === 'public') {
        header('X-Frame-Options: DENY');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=()');

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self'",
            "style-src 'self'",
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
        header('Content-Security-Policy: ' . $csp);

        $noindex = env_bool('PUBLIC_MENU_NOINDEX', false)
            || (defined('APP_ENV') && APP_ENV === 'testing');
        if ($noindex) {
            header('X-Robots-Tag: noindex, nofollow');
        }
        return;
    }

    header('X-Frame-Options: SAMEORIGIN');
}
