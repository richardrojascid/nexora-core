<?php
declare(strict_types=1);

/** @var string $cafeName */
$cafeName = $cafeName ?? (defined('APP_NAME') ? APP_NAME : 'Menú');
$cssUrl = root_asset_url('assets/modules/public-menu/public-menu.css');
$jsUrl = root_asset_url('assets/modules/public-menu/public-menu.js');
$logoUrl = root_asset_url(BRAND_LOGO_CENTRAL);
$welcomeBgUrl = root_brand_public_asset_url('carta-welcome-background.webp');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#faf8f4">
    <title><?= htmlspecialchars($cafeName, ENT_QUOTES, 'UTF-8') ?> — Carta</title>
    <link rel="icon" type="image/png" sizes="32x32" href="<?= htmlspecialchars(root_brand_favicon_url('favicon-32x32.png'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="icon" type="image/png" sizes="48x48" href="<?= htmlspecialchars(root_brand_favicon_url('favicon-48x48.png'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= htmlspecialchars(root_brand_favicon_url('favicon-180x180.png'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($cssUrl, ENT_QUOTES, 'UTF-8') ?>">
    <?php if ($welcomeBgUrl !== ''): ?>
    <link rel="preload" as="image" href="<?= htmlspecialchars($welcomeBgUrl, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>
</head>
<body
    class="public-menu-page is-welcome"
    data-pm-fallback="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>"
    <?php if ($welcomeBgUrl !== ''): ?>
    data-pm-welcome-bg="<?= htmlspecialchars($welcomeBgUrl, ENT_QUOTES, 'UTF-8') ?>"
    <?php endif; ?>
>
    <div
        id="pmWelcome"
        class="pm-welcome"
        role="dialog"
        aria-modal="true"
        aria-labelledby="pmWelcomeTitle"
    >
        <div class="pm-welcome-bg" aria-hidden="true"></div>
        <div class="pm-welcome-veil" aria-hidden="true"></div>
        <div class="pm-welcome-content">
            <img
                class="pm-welcome-logo"
                src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>"
                alt=""
                width="256"
                height="256"
                decoding="async"
                fetchpriority="high"
            >
            <h1 id="pmWelcomeTitle" class="pm-welcome-name"><?= htmlspecialchars($cafeName, ENT_QUOTES, 'UTF-8') ?></h1>
            <p class="pm-welcome-tagline">Bienvenidos a la carta virtual</p>
            <button type="button" id="pmWelcomeEnter" class="pm-welcome-enter">ENTRAR</button>
        </div>
    </div>

    <div id="pmShell" class="pm-shell" aria-hidden="true">
        <header class="pm-header">
            <img
                class="pm-logo"
                src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>"
                alt="<?= htmlspecialchars($cafeName, ENT_QUOTES, 'UTF-8') ?>"
                width="72"
                height="72"
                decoding="async"
            >
            <div class="pm-header-text">
                <h1 class="pm-title"><?= htmlspecialchars($cafeName, ENT_QUOTES, 'UTF-8') ?></h1>
                <p class="pm-subtitle">Carta digital</p>
            </div>
        </header>

        <nav class="pm-nav" id="pmNav" aria-label="Categorías" hidden></nav>

        <main class="pm-main">
            <p class="pm-status" id="pmStatus" role="status">Cargando carta…</p>
            <div class="pm-grid" id="pmGrid" hidden></div>
        </main>

        <footer class="pm-footer">
            <p>Solo consulta · Precios sujetos a cambio</p>
        </footer>

        <button type="button" class="pm-top" id="pmTop" aria-label="Volver arriba" hidden>↑</button>
    </div>

    <script src="<?= htmlspecialchars($jsUrl, ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
