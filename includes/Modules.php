<?php
declare(strict_types=1);

/**
 * Lectura genérica de flags MODULE_* por tenant.
 * Independiente de branding; default false si la variable no existe.
 */

/** @var list<string> */
const MODULE_NAMES = [
    'CORE',
    'PRINTING',
    'REPORTS',
    'EMAIL_REPORTS',
    'PUBLIC_MENU',
    'PROMOTIONS',
    'CONTESTS',
    'INVENTORY',
    'LOYALTY',
];

if (!function_exists('env_string')) {
    function env_string(string $name, string $default = ''): string
    {
        $value = getenv($name);
        if ($value === false || trim($value) === '') {
            return $default;
        }
        return trim($value);
    }
}

if (!function_exists('env_bool')) {
    function env_bool(string $name, bool $default = false): bool
    {
        $value = getenv($name);
        if ($value === false || trim($value) === '') {
            return $default;
        }
        return in_array(
            strtolower(trim($value)),
            ['1', 'true', 'yes', 'on'],
            true
        );
    }
}

if (!function_exists('env_int')) {
    function env_int(string $name, int $default = 0): int
    {
        $value = getenv($name);
        if ($value === false || !is_numeric($value)) {
            return $default;
        }
        return (int) $value;
    }
}

/**
 * @param string $name Nombre corto del módulo, p.ej. 'PUBLIC_MENU'
 */
function module_enabled(string $name): bool
{
    $name = strtoupper(trim($name));
    if ($name === '' || !in_array($name, MODULE_NAMES, true)) {
        return false;
    }

    $constant = 'MODULE_' . $name;
    if (defined($constant)) {
        return (bool) constant($constant);
    }

    return env_bool($constant, false);
}
