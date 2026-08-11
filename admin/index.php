<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/Database.php';
require_once dirname(__DIR__) . '/includes/Settings.php';
require_once dirname(__DIR__) . '/includes/Auth.php';
require_once dirname(__DIR__) . '/includes/branding.php';
require_once dirname(__DIR__) . '/includes/ThemeRepository.php';

PublicHostGuard::denyIfPublicHost();

if (!file_exists(DB_PATH)) {
    header('Location: ../install.php');
    exit;
}

Database::initialize();
Auth::requireAuth();
if (!Auth::canAccessAdminPanel()) {
    header('Location: ../index.php');
    exit;
}

$db = Database::getConnection();
$settings = new Settings($db);
$cafeName = $settings->getCafeName();
$uiTheme = ThemeRepository::getTheme($db);
$themeMode = htmlspecialchars((string) ($uiTheme['mode'] ?? 'light'), ENT_QUOTES, 'UTF-8');
$isAdmin = Auth::isAdmin();
$role = Auth::role();
$canInventory = Auth::can('inventory.manage');
$canStats = Auth::can('analytics.view');
$canTheme = Auth::can('theme.manage');
$canExcel = Auth::can('reports.export_excel');
$displayName = Auth::userName();
$loginUser = Auth::loginUsername();
?>
<!DOCTYPE html>
<html lang="es" data-theme="<?= $themeMode ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="<?= htmlspecialchars((string) ($uiTheme['colors']['header'] ?? '#1a1a1a'), ENT_QUOTES, 'UTF-8') ?>">
    <meta name="csrf-token" content="<?= htmlspecialchars(Auth::csrfToken()) ?>">
    <title>Administración — <?= htmlspecialchars($cafeName) ?></title>
    <link rel="icon" type="image/png" sizes="32x32" href="<?= brand_favicon_url('favicon-32x32.png', '..') ?>">
    <link rel="stylesheet" href="../assets/css/app.css">
    <link rel="stylesheet" href="../assets/css/admin-panel.css?v=<?= (string) @filemtime(__DIR__ . '/../assets/css/admin-panel.css') ?>">
    <?= ThemeRepository::renderStyleTag($uiTheme) ?>
</head>
<body class="admin-page admin-shell" data-theme="<?= $themeMode ?>">
    <div class="admin-app" id="adminApp">
        <aside class="admin-sidebar" id="adminSidebar" aria-label="Navegación del panel">
            <div class="sidebar-brand">
                <img src="<?= brand_path(BRAND_LOGO_BANNER, '..') ?>" alt="<?= htmlspecialchars($cafeName) ?>" class="sidebar-logo">
                <div class="sidebar-brand-text">
                    <strong>Fuente Cabrina</strong>
                    <span><?= $isAdmin ? 'Administración' : 'Supervisión' ?></span>
                </div>
                <button type="button" class="sidebar-collapse-btn" id="btnCollapseSidebar" title="Colapsar menú" aria-label="Colapsar menú">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
                </button>
            </div>

            <nav class="sidebar-nav" id="adminNav">
                <div class="nav-group">
                    <p class="nav-group-label">Principal</p>
                    <button type="button" class="nav-item active" data-tab="dashboard" title="Dashboard">
                        <span class="nav-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg></span>
                        <span class="nav-label">Dashboard</span>
                    </button>
                    <button type="button" class="nav-item" data-tab="menu" title="Carta / Productos">
                        <span class="nav-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h10"/></svg></span>
                        <span class="nav-label">Carta / Productos</span>
                    </button>
                    <button type="button" class="nav-item" data-tab="users" title="<?= $isAdmin ? 'Usuarios' : 'Equipo' ?>">
                        <span class="nav-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></span>
                        <span class="nav-label"><?= $isAdmin ? 'Usuarios' : 'Equipo' ?></span>
                    </button>
                    <?php if ($canInventory): ?>
                    <button type="button" class="nav-item" data-tab="inventory" title="Inventario">
                        <span class="nav-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg></span>
                        <span class="nav-label">Inventario</span>
                    </button>
                    <?php endif; ?>
                    <?php if ($canStats): ?>
                    <button type="button" class="nav-item" data-tab="stats" title="Estadísticas">
                        <span class="nav-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="M7 14l4-4 4 4 5-6"/></svg></span>
                        <span class="nav-label">Estadísticas</span>
                    </button>
                    <?php endif; ?>
                </div>

                <div class="nav-group">
                    <p class="nav-group-label">Configuración</p>
                    <?php if ($canTheme): ?>
                    <button type="button" class="nav-item" data-tab="theme" title="Apariencia">
                        <span class="nav-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg></span>
                        <span class="nav-label">Apariencia</span>
                    </button>
                    <?php endif; ?>
                    <?php if ($isAdmin): ?>
                    <button type="button" class="nav-item" data-tab="system" title="Sistema">
                        <span class="nav-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg></span>
                        <span class="nav-label">Sistema</span>
                    </button>
                    <?php endif; ?>
                </div>

                <div class="nav-group nav-group-bottom">
                    <p class="nav-group-label">Cuenta</p>
                    <button type="button" class="nav-item" data-tab="account" title="Mi cuenta">
                        <span class="nav-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></span>
                        <span class="nav-label">Mi cuenta</span>
                    </button>
                    <a class="nav-item nav-link" href="../logout.php" title="Cerrar sesión">
                        <span class="nav-ico" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg></span>
                        <span class="nav-label">Cerrar sesión</span>
                    </a>
                </div>
            </nav>
        </aside>

        <div class="admin-overlay" id="sidebarOverlay" hidden></div>

        <div class="admin-workspace">
            <header class="admin-topbar">
                <div class="topbar-left">
                    <button type="button" class="btn-icon topbar-menu-btn" id="btnOpenSidebar" title="Abrir menú" aria-label="Abrir menú">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>
                    <div class="topbar-title-block">
                        <h1 id="topbarTitle">Dashboard</h1>
                        <p id="topbarSubtitle">Resumen del local</p>
                    </div>
                </div>
                <div class="topbar-right">
                    <span class="topbar-user" title="<?= htmlspecialchars($loginUser) ?>">
                        <?= htmlspecialchars($displayName) ?>
                        <em><?= htmlspecialchars($role) ?></em>
                    </span>
                    <a href="../index.php" class="btn btn-secondary btn-sm" title="Ir al POS">POS</a>
                </div>
            </header>

            <main class="admin-content" id="adminContent">
                <!-- DASHBOARD -->
                <section class="admin-panel" data-panel="dashboard">
                    <div class="panel-header">
                        <div>
                            <h2>Dashboard</h2>
                            <p class="panel-desc">Ventas, stock y acceso rápido</p>
                        </div>
                        <button type="button" class="btn btn-secondary btn-sm" id="btnRefreshDashboard">Actualizar</button>
                    </div>
                    <div class="kpi-grid" id="dashKpis"></div>
                    <div class="dash-grid">
                        <div class="surface-card chart-card">
                            <h3>Ventas del período</h3>
                            <canvas id="dashChartLine" width="640" height="220"></canvas>
                        </div>
                        <div class="surface-card">
                            <h3>Ranking productos</h3>
                            <ul class="rank-list" id="dashRanking"></ul>
                        </div>
                    </div>
                    <div class="surface-card">
                        <h3>Accesos rápidos</h3>
                        <div class="quick-links" id="dashQuickLinks">
                            <button type="button" class="quick-link" data-goto="menu">Carta</button>
                            <button type="button" class="quick-link" data-goto="users"><?= $isAdmin ? 'Usuarios' : 'Equipo' ?></button>
                            <?php if ($canInventory): ?><button type="button" class="quick-link" data-goto="inventory">Inventario</button><?php endif; ?>
                            <?php if ($canStats): ?><button type="button" class="quick-link" data-goto="stats">Estadísticas</button><?php endif; ?>
                            <?php if ($canTheme): ?><button type="button" class="quick-link" data-goto="theme">Apariencia</button><?php endif; ?>
                        </div>
                    </div>
                </section>

                <!-- CARTA -->
                <section class="admin-panel" data-panel="menu" hidden>
                    <div class="panel-header">
                        <div>
                            <h2>Carta / Productos</h2>
                            <p class="panel-desc">Mantenedor Carta QR: fotos, publicación y precios POS</p>
                        </div>
                        <div class="panel-actions">
                            <button type="button" class="btn btn-secondary btn-sm" id="btnNewCategory">+ Categoría</button>
                            <button type="button" class="btn btn-primary btn-sm" id="btnNewProduct">+ Nuevo producto</button>
                            <?php if ($isAdmin): ?>
                            <button type="button" class="btn btn-secondary btn-sm" id="btnBulkPhotos">Carga inicial de fotografías</button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if ($isAdmin): ?>
                    <div class="surface-card bulk-photos-panel" id="bulkPhotosPanel" hidden>
                        <div class="panel-header compact">
                            <div>
                                <h3>Carga inicial de fotografías</h3>
                                <p class="panel-desc">Nombres comerciales de Carta QR. La foto se asocia al producto por ID (no por nombre de archivo). JPG / PNG / WEBP → WebP automático.</p>
                            </div>
                            <button type="button" class="btn btn-primary btn-sm" id="btnBulkUpload">Subir fotografías</button>
                        </div>
                        <div class="table-wrap">
                            <table class="data-table" id="bulkPhotosTable">
                                <thead>
                                    <tr>
                                        <th>Producto</th>
                                        <th>Foto actual</th>
                                        <th>Seleccionar archivo</th>
                                        <th>Estado</th>
                                    </tr>
                                </thead>
                                <tbody id="bulkPhotosBody"></tbody>
                            </table>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="menu-layout">
                        <aside class="menu-cats surface-card" id="menuCats"></aside>
                        <div class="menu-products surface-card">
                            <div class="toolbar">
                                <input type="search" id="menuSearch" placeholder="Buscar producto…" autocomplete="off">
                                <div class="filter-chips" id="menuStatusFilter" role="group" aria-label="Filtro de estado">
                                    <button type="button" class="filter-chip is-active" data-status="all">Todos</button>
                                    <button type="button" class="filter-chip" data-status="active">Activos</button>
                                    <button type="button" class="filter-chip" data-status="inactive">Desactivados</button>
                                </div>
                                <span class="toolbar-meta" id="menuMeta"></span>
                            </div>
                            <div class="table-wrap">
                                <table class="data-table" id="menuTable">
                                    <thead>
                                        <tr>
                                            <th>Foto</th>
                                            <th>Producto</th>
                                            <th>Precio POS</th>
                                            <th>POS</th>
                                            <th>Carta QR</th>
                                            <th>Orden</th>
                                            <th>Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody id="menuTableBody"></tbody>
                                </table>
                            </div>
                            <div id="adminMenu" class="sr-only" aria-hidden="true"></div>
                        </div>
                    </div>
                </section>

                <!-- USUARIOS / EQUIPO -->
                <section class="admin-panel" data-panel="users" hidden>
                    <div class="panel-header">
                        <div>
                            <h2><?= $isAdmin ? 'Usuarios' : 'Equipo' ?></h2>
                            <p class="panel-desc"><?= $isAdmin ? 'Gestión de cuentas del sistema' : 'Administra meseras y cajeras' ?></p>
                        </div>
                        <div class="panel-actions">
                            <button type="button" class="btn btn-primary btn-sm" id="btnNewUser">+ <?= $isAdmin ? 'Usuario' : 'Nueva Mesera/Cajera' ?></button>
                        </div>
                    </div>
                    <div class="toolbar">
                        <input type="search" id="teamSearch" placeholder="<?= $isAdmin ? 'Buscar usuario…' : 'Buscar mesera/cajera…' ?>" autocomplete="off">
                        <button type="button" class="btn btn-secondary btn-sm" id="btnTeamSearch">Buscar</button>
                    </div>
                    <div class="surface-card table-wrap">
                        <table class="data-table" id="usersTable">
                            <thead>
                                <tr>
                                    <th>Nombre</th>
                                    <th>Usuario</th>
                                    <th>Rol operativo</th>
                                    <th>Estado</th>
                                    <th>Último acceso</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="usersList"></tbody>
                        </table>
                    </div>
                </section>

                <!-- INVENTARIO -->
                <?php if ($canInventory): ?>
                <section class="admin-panel" data-panel="inventory" hidden>
                    <div class="panel-header">
                        <div>
                            <h2>Inventario</h2>
                            <p class="panel-desc">Control de stock y movimientos</p>
                        </div>
                        <div class="panel-actions">
                            <button type="button" class="btn btn-primary btn-sm" id="btnNewInventory">+ Nuevo</button>
                            <button type="button" class="btn btn-secondary btn-sm" id="btnInvEntrada">+ Entrada</button>
                            <button type="button" class="btn btn-secondary btn-sm" id="btnInvSalida">− Salida</button>
                            <button type="button" class="btn btn-secondary btn-sm" id="btnInvAjuste">Ajuste</button>
                        </div>
                    </div>
                    <div class="kpi-grid kpi-grid-3" id="inventoryKpis"></div>
                    <div id="inventoryAlerts" class="alert-banner" hidden></div>
                    <div class="surface-card table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Producto</th>
                                    <th>Tipo</th>
                                    <th>Unidad</th>
                                    <th>Stock actual</th>
                                    <th>Stock mínimo</th>
                                    <th>Estado</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="inventoryList"></tbody>
                        </table>
                    </div>
                </section>
                <?php endif; ?>

                <!-- ESTADÍSTICAS -->
                <?php if ($canStats): ?>
                <section class="admin-panel" data-panel="stats" hidden>
                    <div class="panel-header">
                        <div>
                            <h2>Estadísticas</h2>
                            <p class="panel-desc">Ventas, productos y tendencias</p>
                        </div>
                        <div class="panel-actions">
                            <?php if ($canExcel): ?>
                            <button type="button" class="btn btn-primary btn-sm" id="btnStatsExcel">Descargar Excel</button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="stats-filters">
                        <button type="button" class="chip-btn" data-range="today">Hoy</button>
                        <button type="button" class="chip-btn" data-range="week">Semana</button>
                        <button type="button" class="chip-btn" data-range="month">Mes</button>
                        <button type="button" class="chip-btn" data-range="year">Año</button>
                        <label class="filter-date">Desde <input type="date" id="statsFrom" value="<?= date('Y-m-01') ?>"></label>
                        <label class="filter-date">Hasta <input type="date" id="statsTo" value="<?= date('Y-m-d') ?>"></label>
                        <button type="button" class="btn btn-secondary btn-sm" id="btnLoadStats">Actualizar</button>
                    </div>
                    <p class="stats-period-label" id="statsPeriodLabel">Período: —</p>
                    <div class="kpi-grid" id="statsPeriodKpis"></div>
                    <div class="kpi-grid kpi-grid-3" id="statsKpis"></div>
                    <div id="statsEmpty" class="empty-state surface-card" hidden>No hay ventas registradas para este período.</div>
                    <div id="statsChartsWrap">
                        <div class="dash-grid">
                            <div class="surface-card chart-card chart-wide-card">
                                <h3>Ventas en el tiempo</h3>
                                <p class="chart-help">Monto vendido por día (eje Y = $ · eje X = fecha)</p>
                                <div class="chart-canvas-wrap">
                                    <canvas id="chartLine" width="720" height="260" aria-label="Gráfico de ventas en el tiempo"></canvas>
                                    <div class="chart-tooltip" id="chartLineTip" hidden></div>
                                </div>
                                <ul class="chart-legend" id="chartLineLegend"></ul>
                            </div>
                        </div>
                        <div class="dash-grid">
                            <div class="surface-card">
                                <h3>Productos más vendidos</h3>
                                <p class="chart-help">Top 10 por monto · barras = unidades · etiquetas = $</p>
                                <div id="chartBarsHtml" class="hbar-chart"></div>
                            </div>
                            <div class="surface-card">
                                <h3>Participación</h3>
                                <p class="chart-help">Top productos + Otros · % sobre monto vendido</p>
                                <div class="donut-layout">
                                    <canvas id="chartDonut" width="240" height="240" aria-label="Gráfico de participación"></canvas>
                                    <ul class="chart-legend" id="chartDonutLegend"></ul>
                                </div>
                            </div>
                        </div>
                        <div class="surface-card">
                            <h3>Ranking mejores días</h3>
                            <p class="chart-help">Solo días con ventas · total y cantidad de pedidos</p>
                            <ol class="rank-list rank-list-ol" id="statsRanking"></ol>
                        </div>
                    </div>
                    <div id="statsPanel" class="hint-line"></div>
                </section>
                <?php endif; ?>

                <!-- APARIENCIA -->
                <?php if ($canTheme): ?>
                <section class="admin-panel" data-panel="theme" hidden>
                    <div class="panel-header">
                        <div>
                            <h2>Apariencia</h2>
                            <p class="panel-desc">Tema claro/oscuro y colores del POS</p>
                        </div>
                    </div>
                    <div class="theme-layout">
                        <div class="surface-card theme-controls">
                            <form id="themeForm">
                                <div class="form-group">
                                    <label for="themeMode">Modo</label>
                                    <div class="segmented" id="themeModeSeg">
                                        <button type="button" class="seg-btn" data-mode="light">Claro</button>
                                        <button type="button" class="seg-btn" data-mode="dark">Dark</button>
                                    </div>
                                    <select id="themeMode" class="sr-only" aria-hidden="true">
                                        <option value="light">Claro</option>
                                        <option value="dark">Oscuro</option>
                                    </select>
                                </div>
                                <div class="theme-colors" id="themeColors"></div>
                                <div class="panel-actions theme-actions">
                                    <button type="button" class="btn btn-secondary" id="btnThemeCancel">Cancelar</button>
                                    <button type="button" class="btn btn-secondary" id="btnThemeRestore">Restaurar</button>
                                    <button type="submit" class="btn btn-primary">Guardar cambios</button>
                                </div>
                            </form>
                        </div>
                        <div class="surface-card theme-preview-wrap">
                            <h3>Previsualización</h3>
                            <div class="theme-preview" id="themePreview">
                                <div class="tp-header">Fuente Cabrina</div>
                                <div class="tp-cats">
                                    <span class="tp-cat">Cafés</span>
                                    <span class="tp-cat">Matcha</span>
                                    <span class="tp-cat">Waffles</span>
                                </div>
                                <div class="tp-products">
                                    <button type="button" class="tp-btn">Espresso <span class="tp-badge">NUEVO</span></button>
                                    <button type="button" class="tp-btn">Latte</button>
                                    <button type="button" class="tp-btn">Capuccino</button>
                                </div>
                                <p class="tp-text">Vista previa en tiempo real · no se guarda hasta confirmar</p>
                            </div>
                        </div>
                    </div>
                </section>
                <?php endif; ?>

                <!-- SISTEMA (solo admin) -->
                <?php if ($isAdmin): ?>
                <section class="admin-panel" data-panel="system" hidden>
                    <div class="panel-header">
                        <div>
                            <h2>Sistema</h2>
                            <p class="panel-desc">Configuración técnica del local</p>
                        </div>
                    </div>
                    <div class="form-grid-2">
                        <form id="settingsForm" class="surface-card admin-form">
                            <h3>Identidad</h3>
                            <div class="form-group">
                                <label for="adminCafeName">Nombre del local</label>
                                <input type="text" id="adminCafeName" value="<?= htmlspecialchars($cafeName) ?>" required>
                            </div>
                            <button type="submit" class="btn btn-primary">Guardar nombre</button>
                        </form>
                        <form id="reportSettingsForm" class="surface-card admin-form">
                            <h3>Reportes y propina</h3>
                            <div class="form-group">
                                <label for="reportEmail">Correo reportes</label>
                                <input type="email" id="reportEmail" value="<?= htmlspecialchars($settings->getReportEmail()) ?>" required>
                            </div>
                            <div class="form-group">
                                <label for="tipPercentSetting">Propina %</label>
                                <input type="number" id="tipPercentSetting" value="<?= htmlspecialchars((string) $settings->getTipPercent()) ?>" min="0" max="100">
                            </div>
                            <button type="submit" class="btn btn-secondary">Guardar</button>
                        </form>
                    </div>
                    <div class="admin-danger-zone surface-card">
                        <h3>Zona sensible</h3>
                        <p>Restaura la carta original. Reemplaza categorías y productos actuales.</p>
                        <button type="button" class="btn btn-secondary" id="btnReseed">Restaurar carta de fábrica</button>
                    </div>
                </section>
                <?php endif; ?>

                <!-- MI CUENTA -->
                <section class="admin-panel" data-panel="account" hidden>
                    <div class="panel-header">
                        <div>
                            <h2>Mi cuenta</h2>
                            <p class="panel-desc">Perfil y contraseña</p>
                        </div>
                    </div>
                    <div class="form-grid-2">
                        <form id="ownProfileForm" class="surface-card admin-form">
                            <h3>Perfil</h3>
                            <p class="hint"><?= htmlspecialchars($displayName) ?> · <?= htmlspecialchars($loginUser) ?> · <?= htmlspecialchars($role) ?></p>
                            <div class="form-group">
                                <label for="ownDisplayName">Nombre visible</label>
                                <input type="text" id="ownDisplayName" value="<?= htmlspecialchars($displayName) ?>" required>
                            </div>
                            <p class="hint">El rol no se puede cambiar desde aquí.</p>
                            <button type="submit" class="btn btn-secondary">Guardar nombre</button>
                        </form>
                        <form id="passwordForm" class="surface-card admin-form">
                            <h3>Cambiar contraseña</h3>
                            <div class="form-group">
                                <label for="currentPassword">Contraseña actual</label>
                                <input type="password" id="currentPassword" required autocomplete="current-password">
                            </div>
                            <div class="form-group">
                                <label for="newPassword">Nueva contraseña</label>
                                <input type="password" id="newPassword" required autocomplete="new-password" minlength="8">
                            </div>
                            <button type="submit" class="btn btn-secondary">Guardar contraseña</button>
                        </form>
                    </div>
                </section>
            </main>
        </div>
    </div>

    <!-- Modales -->
    <dialog class="modal admin-modal" id="categoryModal">
        <form id="categoryForm">
            <div class="modal-header"><h2 id="categoryModalTitle">Categoría</h2><button type="button" class="btn-icon modal-close" data-close aria-label="Cerrar">✕</button></div>
            <div class="modal-body">
                <input type="hidden" id="categoryId">
                <div class="form-group"><label for="categoryName">Nombre</label><input type="text" id="categoryName" required></div>
                <div class="form-group"><label for="categoryOrder">Orden</label><input type="number" id="categoryOrder" value="0" min="0"></div>
                <label class="checkbox-label"><input type="checkbox" id="categoryActive" checked> Activa en POS</label>
                <label class="checkbox-label"><input type="checkbox" id="categoryPublished" checked> Publicada en Carta QR</label>
                <p class="form-hint">Desactivar no elimina la categoría ni su historial. Solo deja de venderse / publicarse.</p>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" data-close>Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar</button>
            </div>
        </form>
    </dialog>

    <dialog class="modal admin-modal" id="itemModal">
        <form id="itemForm">
            <div class="modal-header"><h2 id="itemModalTitle">Producto</h2><button type="button" class="btn-icon modal-close" data-close aria-label="Cerrar">✕</button></div>
            <div class="modal-body">
                <input type="hidden" id="itemId"><input type="hidden" id="itemCategoryId">
                <div class="form-group"><label for="itemName">Nombre</label><input type="text" id="itemName" required></div>
                <div class="form-group"><label for="itemDescription">Descripción</label><textarea id="itemDescription" rows="2"></textarea></div>
                <div class="form-row">
                    <div class="form-group"><label for="itemPrice">Precio</label><input type="number" id="itemPrice" min="0" step="1" required></div>
                    <div class="form-group"><label for="itemPriceDouble">Precio doble</label><input type="number" id="itemPriceDouble" min="0" step="1"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label for="itemOrder">Orden</label><input type="number" id="itemOrder" value="0" min="0"></div>
                    <div class="form-group"><label for="itemBadge">Badge</label><input type="text" id="itemBadge" placeholder="OFERTA, NUEVO…"></div>
                </div>
                <label class="checkbox-label"><input type="checkbox" id="itemActive" checked> Activo en POS</label>
                <label class="checkbox-label"><input type="checkbox" id="itemPublished" checked> Publicado en Carta QR</label>
                <p class="form-hint">Desactivar no elimina el producto ni sus ventas históricas.</p>
                <div class="item-photo-block">
                    <div class="item-photo-preview-wrap">
                        <img id="itemPhotoPreview" class="item-photo-preview" alt="" hidden>
                        <span id="itemPhotoFallbackLabel" class="form-hint">Sin foto → logo Fuente Cabrina</span>
                    </div>
                    <div class="item-photo-actions">
                        <label class="btn btn-secondary btn-sm" for="itemPhotoFile">Cambiar foto</label>
                        <input type="file" id="itemPhotoFile" accept="image/webp,image/jpeg,image/png,.webp,.jpg,.jpeg,.png" hidden>
                        <button type="button" class="btn btn-secondary btn-sm" id="btnClearItemPhoto">Quitar foto</button>
                    </div>
                </div>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" data-close>Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar</button>
            </div>
        </form>
    </dialog>

    <dialog class="modal admin-modal" id="userModal">
        <form id="userForm">
            <div class="modal-header"><h2 id="userModalTitle">Nueva mesera/cajera</h2><button type="button" class="btn-icon modal-close" data-close aria-label="Cerrar">✕</button></div>
            <div class="modal-body">
                <input type="hidden" id="userEditId">
                <div class="form-group"><label for="userUsername">Usuario</label><input type="text" id="userUsername" required pattern="[A-Za-z0-9._-]{3,32}"></div>
                <div class="form-group"><label for="userDisplayName">Nombre visible</label><input type="text" id="userDisplayName" required></div>
                <?php if ($isAdmin): ?>
                <div class="form-group">
                    <label for="userRole">Rol</label>
                    <select id="userRole">
                        <option value="supervisora">Supervisora</option>
                        <option value="mesera" selected>Mesera / Cajera</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
                <?php else: ?>
                <input type="hidden" id="userRole" value="mesera">
                <?php endif; ?>
                <div class="form-group" id="userPasswordGroup">
                    <label for="userPassword">Contraseña</label>
                    <input type="password" id="userPassword" minlength="8">
                </div>
                <p class="hint" id="userPasswordHint">Mín. 8 caracteres, letras y números. No PIN corto.</p>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" data-close>Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar</button>
            </div>
        </form>
    </dialog>

    <dialog class="modal admin-modal" id="resetPassModal">
        <form id="resetPassForm">
            <div class="modal-header"><h2>Resetear contraseña</h2><button type="button" class="btn-icon modal-close" data-close aria-label="Cerrar">✕</button></div>
            <div class="modal-body">
                <input type="hidden" id="resetPassUserId">
                <p class="hint" id="resetPassLabel"></p>
                <div class="form-group">
                    <label for="resetPassValue">Nueva contraseña</label>
                    <input type="password" id="resetPassValue" required minlength="8" autocomplete="new-password">
                </div>
                <div class="form-group">
                    <label for="resetPassConfirm">Confirmar</label>
                    <input type="password" id="resetPassConfirm" required minlength="8" autocomplete="new-password">
                </div>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" data-close>Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar</button>
            </div>
        </form>
    </dialog>

    <dialog class="modal admin-modal" id="confirmModal">
        <div class="modal-header"><h2 id="confirmTitle">Confirmar</h2><button type="button" class="btn-icon modal-close" data-close aria-label="Cerrar">✕</button></div>
        <div class="modal-body"><p id="confirmMessage"></p></div>
        <div class="modal-actions">
            <button type="button" class="btn btn-secondary" data-close>Cancelar</button>
            <button type="button" class="btn btn-danger" id="confirmOk">Confirmar</button>
        </div>
    </dialog>

    <dialog class="modal admin-modal" id="inventoryModal">
        <form id="inventoryForm">
            <div class="modal-header"><h2 id="inventoryModalTitle">Ítem inventario</h2><button type="button" class="btn-icon modal-close" data-close aria-label="Cerrar">✕</button></div>
            <div class="modal-body">
                <input type="hidden" id="invId">
                <div class="form-group"><label for="invName">Nombre</label><input type="text" id="invName" required></div>
                <div class="form-group">
                    <label for="invControlType">Tipo de control</label>
                    <select id="invControlType">
                        <option value="cantidad">Cantidad</option>
                        <option value="peso">Peso</option>
                        <option value="volumen">Volumen</option>
                    </select>
                </div>
                <div class="form-group"><label for="invUnit">Unidad</label><select id="invUnit"></select></div>
                <div class="form-row">
                    <div class="form-group"><label for="invQty">Stock actual</label><input type="number" id="invQty" step="0.01" value="0"></div>
                    <div class="form-group"><label for="invMin">Stock mínimo</label><input type="number" id="invMin" step="0.01" value="0"></div>
                </div>
                <label class="checkbox-label"><input type="checkbox" id="invActive" checked> Activo</label>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" data-close>Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar</button>
            </div>
        </form>
    </dialog>

    <dialog class="modal admin-modal" id="inventoryMoveModal">
        <form id="inventoryMoveForm">
            <div class="modal-header"><h2 id="moveModalTitle">Movimiento</h2><button type="button" class="btn-icon modal-close" data-close aria-label="Cerrar">✕</button></div>
            <div class="modal-body">
                <input type="hidden" id="moveItemId">
                <div class="form-group">
                    <label for="moveItemSelect">Producto</label>
                    <select id="moveItemSelect"></select>
                </div>
                <p id="moveItemLabel" class="hint"></p>
                <div class="form-group">
                    <label for="moveType">Tipo</label>
                    <select id="moveType">
                        <option value="entrada">Entrada</option>
                        <option value="salida">Salida</option>
                        <option value="ajuste">Ajuste (stock absoluto)</option>
                    </select>
                </div>
                <div class="form-group"><label for="moveQty">Cantidad</label><input type="number" id="moveQty" step="0.01" min="0" required></div>
                <div class="form-group"><label for="moveNote">Observación</label><input type="text" id="moveNote"></div>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" data-close>Cancelar</button>
                <button type="submit" class="btn btn-primary">Registrar</button>
            </div>
        </form>
    </dialog>

    <dialog class="modal admin-modal" id="inventoryHistoryModal">
        <div class="modal-header"><h2>Historial</h2><button type="button" class="btn-icon modal-close" data-close aria-label="Cerrar">✕</button></div>
        <div class="modal-body" id="inventoryHistory"></div>
        <div class="modal-actions"><button type="button" class="btn btn-secondary" data-close>Cerrar</button></div>
    </dialog>

    <script>
        window.APP_CSRF = <?= json_encode(Auth::csrfToken(), JSON_UNESCAPED_UNICODE) ?>;
        window.APP_IS_ADMIN = <?= $isAdmin ? 'true' : 'false' ?>;
        window.APP_USER_ROLE = <?= json_encode($role, JSON_UNESCAPED_UNICODE) ?>;
        window.APP_CAN = {
            inventory: <?= $canInventory ? 'true' : 'false' ?>,
            stats: <?= $canStats ? 'true' : 'false' ?>,
            excel: <?= $canExcel ? 'true' : 'false' ?>,
            theme: <?= $canTheme ? 'true' : 'false' ?>
        };
    </script>
    <script src="../assets/js/admin.js?v=<?= (string) @filemtime(__DIR__ . '/../assets/js/admin.js') ?>"></script>
</body>
</html>
