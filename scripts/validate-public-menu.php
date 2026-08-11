<?php
declare(strict_types=1);

/**
 * Validación estática del módulo Carta QR.
 * No escribe en bases de datos ni modifica entornos.
 *
 * Uso: php scripts/validate-public-menu.php
 */

$root = dirname(__DIR__);
$errors = [];
$ok = [];

function assert_true(bool $cond, string $msg, array &$errors, array &$ok): void
{
    if ($cond) {
        $ok[] = $msg;
    } else {
        $errors[] = $msg;
    }
}

$requiredFiles = [
    'includes/Modules.php',
    'includes/PublicHostGuard.php',
    'includes/security-headers.php',
    'modules/public-menu/bootstrap.php',
    'modules/public-menu/PublicMenuService.php',
    'modules/public-menu/views/index.php',
    'modules/public-menu/assets/public-menu.css',
    'modules/public-menu/assets/public-menu.js',
    'carta/index.php',
    'api/public-menu.php',
    'assets/modules/public-menu/public-menu.css',
    'assets/modules/public-menu/public-menu.js',
    'docs/nginx-carta-publica.conf.example',
];

foreach ($requiredFiles as $rel) {
    assert_true(is_file($root . '/' . $rel), "exists: {$rel}", $errors, $ok);
}

$publicEntries = [
    $root . '/carta/index.php',
    $root . '/api/public-menu.php',
    $root . '/modules/public-menu/bootstrap.php',
];
foreach ($publicEntries as $file) {
    $src = is_file($file) ? (string) file_get_contents($file) : '';
    $label = str_replace($root . '/', '', $file);
    assert_true(
        $src !== '' && !str_contains($src, 'Auth::startSession') && !str_contains($src, 'session_start('),
        "no session in {$label}",
        $errors,
        $ok
    );
    assert_true(
        $src !== '' && !str_contains($src, 'Auth.php'),
        "no Auth.php in {$label}",
        $errors,
        $ok
    );
}

$api = (string) file_get_contents($root . '/api/public-menu.php');
assert_true(!str_contains($api, 'Auth.php'), 'api/public-menu.php does not load Auth.php', $errors, $ok);
assert_true(str_contains($api, '405'), 'api/public-menu.php handles 405', $errors, $ok);

$install = (string) file_get_contents($root . '/install.php');
assert_true(
    str_contains($install, 'ya está instalada') || str_contains($install, 'ya esta instalada'),
    'install.php blocks reinstall when DB exists',
    $errors,
    $ok
);

$config = (string) file_get_contents($root . '/includes/config.php');
assert_true(str_contains($config, "MODULE_PUBLIC_MENU"), 'config defines MODULE_PUBLIC_MENU', $errors, $ok);
assert_true(
    preg_match("/env_bool\\('MODULE_PUBLIC_MENU',\\s*(true|false)\\)/", $config) === 1,
    'MODULE_PUBLIC_MENU defined via env_bool (Core default false; TEST may default true)',
    $errors,
    $ok
);

require_once $root . '/includes/Modules.php';
assert_true(module_enabled('PUBLIC_MENU') === false, 'module_enabled(PUBLIC_MENU) false by default', $errors, $ok);
assert_true(module_enabled('NOT_A_REAL_MODULE') === false, 'module_enabled rejects unknown names', $errors, $ok);

$staff = [
    'index.php',
    'login.php',
    'logout.php',
    'admin/index.php',
    'api/menu.php',
    'api/orders.php',
    'api/print.php',
    'api/report.php',
    'api/admin.php',
    'api/mail-test.php',
    'install.php',
];
foreach ($staff as $rel) {
    $src = (string) file_get_contents($root . '/' . $rel);
    assert_true(
        str_contains($src, 'PublicHostGuard::denyIfPublicHost'),
        "guard in {$rel}",
        $errors,
        $ok
    );
}

$view = (string) file_get_contents($root . '/modules/public-menu/views/index.php');
assert_true(!str_contains($view, 'login.php'), 'view has no login link', $errors, $ok);
assert_true(!str_contains($view, 'admin/'), 'view has no admin link', $errors, $ok);
assert_true(!str_contains($view, 'app.js'), 'view does not load POS app.js', $errors, $ok);

$js = (string) file_get_contents($root . '/assets/modules/public-menu/public-menu.js');
assert_true(str_contains($js, '/api/public-menu.php'), 'JS calls public-menu API', $errors, $ok);
assert_true(!str_contains($js, 'api/orders.php'), 'JS does not call orders API', $errors, $ok);
assert_true(str_contains($js, "credentials: 'omit'"), 'JS omits credentials', $errors, $ok);

echo "OK (" . count($ok) . " checks)\n";
foreach ($ok as $line) {
    echo "  ✓ {$line}\n";
}
if ($errors) {
    echo "FAIL (" . count($errors) . ")\n";
    foreach ($errors as $line) {
        echo "  ✗ {$line}\n";
    }
    exit(1);
}
echo "ALL PASSED\n";
exit(0);
