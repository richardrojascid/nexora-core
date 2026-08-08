<?php
declare(strict_types=1);

/**
 * Lee una variable de entorno como texto.
 */
function env_string(string $name, string $default = ''): string
{
    $value = getenv($name);

    if ($value === false || trim($value) === '') {
        return $default;
    }

    return trim($value);
}

/**
 * Lee una variable de entorno como entero.
 */
function env_int(string $name, int $default = 0): int
{
    $value = getenv($name);

    if ($value === false || !is_numeric($value)) {
        return $default;
    }

    return (int) $value;
}

/**
 * Lee una variable de entorno como booleano.
 */
function env_bool(string $name, bool $default = false): bool
{
    $value = getenv($name);

    if ($value === false || trim($value) === '') {
        return $default;
    }

    return in_array(
        strtolower(trim($value)),
        ['1', 'true', 'yes', 'on', 'si', 'sí'],
        true
    );
}

/*
|--------------------------------------------------------------------------
| Identidad de la instancia
|--------------------------------------------------------------------------
*/

define('BASE_PATH', dirname(__DIR__));

define(
    'TENANT_SLUG',
    env_string('TENANT_SLUG', 'default')
);

define(
    'APP_NAME',
    env_string('APP_NAME', 'Nexora')
);

define(
    'APP_ENV',
    env_string('APP_ENV', 'production')
);

define(
    'APP_VERSION',
    env_string('APP_VERSION', '1.0.0')
);

define(
    'APP_DOMAIN',
    env_string('APP_DOMAIN', '')
);

define(
    'TEST_MODE',
    env_bool('TEST_MODE', APP_ENV === 'testing')
);

define(
    'TEST_BANNER_TEXT',
    env_string(
        'TEST_BANNER_TEXT',
        'MODO PRUEBA — Los datos no afectan producción'
    )
);

/*
|--------------------------------------------------------------------------
| Rutas propias de cada cliente
|--------------------------------------------------------------------------
*/

define(
    'DB_PATH',
    env_string(
        'DB_PATH',
        BASE_PATH . '/data/cafe.db'
    )
);

define('DATA_PATH', dirname(DB_PATH));

define(
    'REPORTS_PATH',
    env_string(
        'REPORTS_PATH',
        DATA_PATH . '/reports'
    )
);

define(
    'UPLOADS_PATH',
    env_string(
        'UPLOADS_PATH',
        BASE_PATH . '/uploads'
    )
);

define(
    'BRAND_LOGO_PATH',
    env_string(
        'BRAND_LOGO',
        BASE_PATH . '/assets/images/fuente-cabrina-logo.svg'
    )
);

/*
|--------------------------------------------------------------------------
| Plan y límites
|--------------------------------------------------------------------------
*/

define(
    'USER_LIMIT',
    env_int('USER_LIMIT', 5)
);

/*
|--------------------------------------------------------------------------
| Módulos contratados
|--------------------------------------------------------------------------
*/

define('MODULE_CORE', env_bool('MODULE_CORE', true));
define('MODULE_PRINTING', env_bool('MODULE_PRINTING', true));
define('MODULE_REPORTS', env_bool('MODULE_REPORTS', true));
define('MODULE_EMAIL_REPORTS', env_bool('MODULE_EMAIL_REPORTS', true));

define('MODULE_QR_MENU', env_bool('MODULE_QR_MENU', false));
define('MODULE_PROMOTIONS', env_bool('MODULE_PROMOTIONS', false));
define('MODULE_CONTESTS', env_bool('MODULE_CONTESTS', false));
define('MODULE_INVENTORY', env_bool('MODULE_INVENTORY', false));
define('MODULE_LOYALTY', env_bool('MODULE_LOYALTY', false));

/*
|--------------------------------------------------------------------------
| Impresora
|--------------------------------------------------------------------------
*/

define(
    'PRINTER_ENABLED',
    env_bool('PRINTER_ENABLED', false)
);

define(
    'PRINTER_HOST',
    env_string('PRINTER_HOST', '192.168.1.100')
);

define(
    'PRINTER_PORT',
    env_int('PRINTER_PORT', 9100)
);

define(
    'PRINTER_TIMEOUT',
    env_int('PRINTER_TIMEOUT', 5)
);

/*
|--------------------------------------------------------------------------
| Correo
|--------------------------------------------------------------------------
*/

if (is_readable(__DIR__ . '/mail.config.php')) {
    require_once __DIR__ . '/mail.config.php';
}

if (!defined('MAIL_DRIVER')) {
    define(
        'MAIL_DRIVER',
        env_string('MAIL_DRIVER', 'mail')
    );
}

if (!defined('SMTP_HOST')) {
    define(
        'SMTP_HOST',
        env_string('SMTP_HOST', 'smtp.titan.email')
    );
}

if (!defined('SMTP_PORT')) {
    define(
        'SMTP_PORT',
        env_int('SMTP_PORT', 587)
    );
}

if (!defined('SMTP_ENCRYPTION')) {
    define(
        'SMTP_ENCRYPTION',
        env_string('SMTP_ENCRYPTION', 'tls')
    );
}

if (!defined('SMTP_USER')) {
    define(
        'SMTP_USER',
        env_string(
            'SMTP_USER',
            'rrc.all.services@selfie3dchile.com'
        )
    );
}

if (!defined('SMTP_PASS')) {
    define(
        'SMTP_PASS',
        env_string('SMTP_PASS', '')
    );
}

if (!defined('SMTP_TIMEOUT')) {
    define(
        'SMTP_TIMEOUT',
        env_int('SMTP_TIMEOUT', 20)
    );
}

define(
    'REPORT_EMAIL_DEFAULT',
    env_string(
        'REPORT_EMAIL_DEFAULT',
        'rrc.all.services@selfie3dchile.com'
    )
);

define(
    'ORDER_NOTIFY_EMAIL',
    env_string(
        'ORDER_NOTIFY_EMAIL',
        REPORT_EMAIL_DEFAULT
    )
);

define(
    'MAIL_FROM',
    env_string(
        'MAIL_FROM',
        'rrc.all.services@selfie3dchile.com'
    )
);

define(
    'MAIL_FROM_NAME',
    env_string('MAIL_FROM_NAME', APP_NAME)
);

/*
|--------------------------------------------------------------------------
| Configuración general
|--------------------------------------------------------------------------
*/

define(
    'TIP_PERCENT_DEFAULT',
    env_int('TIP_PERCENT_DEFAULT', 10)
);

date_default_timezone_set(
    env_string('APP_TIMEZONE', 'America/Santiago')
);

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}