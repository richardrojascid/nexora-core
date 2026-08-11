<?php
declare(strict_types=1);

/**
 * Configuración PRODUCCIÓN — Fuente Cabrina.
 * Código alineado a versión validada en TEST.
 * Conserva identidad PROD: cafe.db, APP_ENV=production, dominio staff.
 */

require_once __DIR__ . '/Modules.php';
require_once __DIR__ . '/security-headers.php';
require_once __DIR__ . '/PublicHostGuard.php';

define('BASE_PATH', dirname(__DIR__));

define('APP_NAME', env_string('APP_NAME', 'Fuente Cabrina'));
define('APP_VERSION', env_string('APP_VERSION', '1.2.0-fuente-cabrina'));
define('APP_ENV', env_string('APP_ENV', 'production'));

define('DATA_PATH', env_string('DATA_PATH', BASE_PATH . '/data'));
define('DB_PATH', env_string('DB_PATH', DATA_PATH . '/cafe.db'));
define('UPLOADS_PATH', env_string('UPLOADS_PATH', BASE_PATH . '/uploads'));
define(
    'REPORTS_PATH',
    env_string('REPORTS_PATH', DATA_PATH . '/reports')
);

define('PRINTER_ENABLED', env_bool('PRINTER_ENABLED', false));
define('PRINTER_HOST', env_string('PRINTER_HOST', '192.168.1.100'));
define('PRINTER_PORT', (int) env_string('PRINTER_PORT', '9100'));
define('PRINTER_TIMEOUT', (int) env_string('PRINTER_TIMEOUT', '5'));

if (is_readable(__DIR__ . '/mail.config.php')) {
    require_once __DIR__ . '/mail.config.php';
}

if (!defined('MAIL_DRIVER')) {
    define('MAIL_DRIVER', env_string('MAIL_DRIVER', 'mail'));
}
if (!defined('SMTP_HOST')) {
    define('SMTP_HOST', env_string('SMTP_HOST', 'smtp.titan.email'));
}
if (!defined('SMTP_PORT')) {
    define('SMTP_PORT', env_int('SMTP_PORT', 587));
}
if (!defined('SMTP_ENCRYPTION')) {
    define('SMTP_ENCRYPTION', env_string('SMTP_ENCRYPTION', 'tls'));
}
if (!defined('SMTP_USER')) {
    define('SMTP_USER', env_string('SMTP_USER', 'rrc.all.services@selfie3dchile.com'));
}
if (!defined('SMTP_PASS')) {
    define('SMTP_PASS', env_string('SMTP_PASS', ''));
}
if (!defined('SMTP_TIMEOUT')) {
    define('SMTP_TIMEOUT', env_int('SMTP_TIMEOUT', 20));
}

define('REPORT_EMAIL_DEFAULT', env_string('REPORT_EMAIL_DEFAULT', 'rrc.all.services@selfie3dchile.com'));
define('ORDER_NOTIFY_EMAIL', env_string('ORDER_NOTIFY_EMAIL', REPORT_EMAIL_DEFAULT));
define('MAIL_FROM', env_string('MAIL_FROM', 'rrc.all.services@selfie3dchile.com'));
define('MAIL_FROM_NAME', env_string('MAIL_FROM_NAME', APP_NAME));

define('TIP_PERCENT_DEFAULT', env_int('TIP_PERCENT_DEFAULT', 10));

define('MODULE_CORE', env_bool('MODULE_CORE', true));
define('MODULE_PRINTING', env_bool('MODULE_PRINTING', true));
define('MODULE_REPORTS', env_bool('MODULE_REPORTS', true));
define('MODULE_EMAIL_REPORTS', env_bool('MODULE_EMAIL_REPORTS', true));
define('MODULE_PUBLIC_MENU', env_bool('MODULE_PUBLIC_MENU', false));
define('MODULE_PROMOTIONS', env_bool('MODULE_PROMOTIONS', false));
define('MODULE_CONTESTS', env_bool('MODULE_CONTESTS', false));
define('MODULE_INVENTORY', env_bool('MODULE_INVENTORY', false));
define('MODULE_LOYALTY', env_bool('MODULE_LOYALTY', false));

/** Host público Carta QR PROD (requiere DNS + vhost Nginx). */
define(
    'PUBLIC_MENU_HOSTS',
    env_string('PUBLIC_MENU_HOSTS', 'carta.fuentecabrina.selfie3dchile.com')
);
define('PUBLIC_MENU_ALLOW_LOCAL', env_bool('PUBLIC_MENU_ALLOW_LOCAL', false));
define('PUBLIC_MENU_NOINDEX', env_bool('PUBLIC_MENU_NOINDEX', false));

date_default_timezone_set(env_string('APP_TIMEZONE', 'America/Santiago'));

if (!defined('NEXORA_PUBLIC_ENTRY')) {
    send_security_headers('staff');
}
