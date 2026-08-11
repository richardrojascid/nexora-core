<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/Database.php';
require_once __DIR__ . '/includes/Settings.php';
require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/branding.php';
require_once __DIR__ . '/includes/ThemeRepository.php';

PublicHostGuard::denyIfPublicHost();

Auth::startSession();

if (!file_exists(DB_PATH)) {
    header('Location: install.php');
    exit;
}

Database::initialize();
$db = Database::getConnection();
$settings = new Settings($db);

if (Auth::check()) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (Auth::isLockedOut($db)) {
        $error = 'Demasiados intentos. Espera 15 minutos e intenta de nuevo.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $csrf = $_POST['_csrf'] ?? '';
        if (!Auth::validateCsrf(is_string($csrf) ? $csrf : null)) {
            $error = 'Sesión de seguridad expirada. Recarga la página.';
        } elseif ($username === '' || $password === '') {
            $error = 'Ingresa usuario y contraseña.';
        } elseif (Auth::loginWithPassword($username, $password, $db)) {
            Auth::clearLoginAttempts($db);
            header('Location: index.php');
            exit;
        } else {
            Auth::registerFailedLogin($db);
            $error = 'Usuario o contraseña incorrectos.';
        }
    }
}

$cafeName = $settings->getCafeName();
$csrf = Auth::csrfToken();
$uiTheme = ThemeRepository::getTheme($db);
$themeMode = htmlspecialchars((string) ($uiTheme['mode'] ?? 'light'), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es" data-theme="<?= $themeMode ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="<?= htmlspecialchars((string) ($uiTheme['colors']['header'] ?? '#0a1628'), ENT_QUOTES, 'UTF-8') ?>">
    <title>Acceso — <?= htmlspecialchars($cafeName) ?></title>
    <link rel="icon" type="image/png" sizes="32x32" href="<?= brand_favicon_url('favicon-32x32.png') ?>">
    <link rel="icon" type="image/png" sizes="48x48" href="<?= brand_favicon_url('favicon-48x48.png') ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= brand_favicon_url('favicon-180x180.png') ?>">
    <link rel="stylesheet" href="assets/css/app.css">
    <?= ThemeRepository::renderStyleTag($uiTheme) ?>
</head>
<body class="login-page" data-theme="<?= $themeMode ?>">
    <main class="login-card">
        <div class="login-brand">
            <img src="<?= BRAND_LOGO_CIRCULAR ?>" alt="<?= htmlspecialchars($cafeName) ?>" class="login-logo-circular" width="200" height="200">
            <p class="login-subtitle">Acceso para personal</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post" class="pin-form" id="loginForm" autocomplete="username">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>">
            <div class="form-group">
                <label for="username" class="sr-only">Usuario</label>
                <input type="text" id="username" name="username" autocomplete="username"
                       maxlength="32" placeholder="USUARIO" required autofocus>
            </div>
            <div class="form-group">
                <label for="password" class="sr-only">Contraseña</label>
                <input type="password" id="password" name="password" autocomplete="current-password"
                       maxlength="128" placeholder="CONTRASEÑA" required>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Entrar</button>
        </form>
    </main>
</body>
</html>
