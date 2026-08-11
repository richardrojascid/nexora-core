<?php
declare(strict_types=1);

/**
 * Bootstrap del módulo Carta QR (solo lectura).
 * No inicia sesión ni carga Auth.
 */

if (!defined('NEXORA_PUBLIC_ENTRY')) {
    define('NEXORA_PUBLIC_ENTRY', true);
}

require_once dirname(__DIR__, 2) . '/includes/config.php';
require_once dirname(__DIR__, 2) . '/includes/branding.php';
require_once dirname(__DIR__, 2) . '/includes/ProductImage.php';
require_once dirname(__DIR__, 2) . '/includes/Database.php';
require_once dirname(__DIR__, 2) . '/includes/Settings.php';
require_once __DIR__ . '/PublicMenuService.php';

send_security_headers('public');
PublicHostGuard::enforcePublicAllowlist();
PublicHostGuard::assertPublicMenuAccess();
