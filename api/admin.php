<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/Database.php';
require_once dirname(__DIR__) . '/includes/MenuRepository.php';
require_once dirname(__DIR__) . '/includes/AdminRepository.php';
require_once dirname(__DIR__) . '/includes/Settings.php';
require_once dirname(__DIR__) . '/includes/Auth.php';
require_once dirname(__DIR__) . '/includes/UserRepository.php';
require_once dirname(__DIR__) . '/includes/Permissions.php';
require_once dirname(__DIR__) . '/includes/ProductImage.php';
require_once dirname(__DIR__) . '/includes/ProductImageProcessor.php';
require_once dirname(__DIR__) . '/includes/CartaQrCatalog.php';

PublicHostGuard::denyIfPublicHost();

header('Content-Type: application/json; charset=utf-8');
Auth::requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido.']);
    exit;
}

try {
    Database::initialize();
    $db = Database::getConnection();
    $menu = new MenuRepository($db);
    $admin = new AdminRepository($db);
    $settings = new Settings($db);
    $users = new UserRepository($db);

    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''));
    $isMultipart = str_contains($contentType, 'multipart/form-data') || !empty($_FILES);

    if ($isMultipart) {
        $input = [
            'action' => (string) ($_POST['action'] ?? ''),
            '_csrf' => (string) ($_POST['_csrf'] ?? ''),
            'id' => isset($_POST['id']) ? (int) $_POST['id'] : 0,
        ];
    } else {
        $raw = file_get_contents('php://input');
        $input = json_decode($raw ?: '', true);
        if (!is_array($input)) {
            throw new InvalidArgumentException('Datos inválidos.');
        }
    }

    if (!Auth::validateCsrf(isset($input['_csrf']) ? (string) $input['_csrf'] : null)) {
        http_response_code(419);
        echo json_encode(['error' => 'Token CSRF inválido o ausente.']);
        exit;
    }

    $action = $input['action'] ?? '';

    $menuActions = [
        'get_menu', 'save_category', 'save_item',
        'deactivate_category', 'activate_category',
        'deactivate_item', 'activate_item',
        'clear_item_image', 'set_item_image',
        // legacy: se traducen a desactivar (nunca DELETE físico)
        'delete_category', 'delete_item',
    ];
    $userActions = [
        'list_users', 'create_user', 'delete_user', 'set_user_active',
        'change_user_password', 'change_own_password', 'update_user', 'update_own_profile',
    ];
    $adminOnly = ['reseed_menu', 'change_cafe_name', 'save_report_settings', 'get_bulk_photo_targets'];

    if ($action === 'me') {
        // cualquier autenticado
    } elseif (in_array($action, $menuActions, true)) {
        Auth::requirePermission('menu.manage');
    } elseif (in_array($action, $userActions, true)) {
        Auth::requirePermission('admin.panel');
    } elseif (in_array($action, $adminOnly, true)) {
        Auth::requireRoleAdmin();
    } else {
        Auth::requirePermission('admin.panel');
    }

    /**
     * Resuelve usuario objetivo para Supervisora/Admin.
     * Si el objetivo es ADMIN y el actor no es ADMIN → 403 genérico (sin filtrar existencia).
     */
    $resolveManagedUser = static function (int $id) use ($users): array {
        $target = $users->findById($id);
        if ($target === null) {
            // Supervisora no debe poder sondear ids: misma respuesta opaca para admin oculto.
            if (!Auth::isAdmin()) {
                throw new RuntimeException('No tienes permiso para esta acción.');
            }
            throw new InvalidArgumentException('Usuario no encontrado.');
        }
        $role = Permissions::normalizeStaffRole((string) $target['role']);
        if (!Auth::isAdmin() && Permissions::isHiddenFromSupervisora($role)) {
            throw new RuntimeException('No tienes permiso para esta acción.');
        }
        if ((int) $target['id'] === Auth::userId()) {
            return $target; // propia cuenta: reglas por acción
        }
        if (!Permissions::canManageRole(Auth::role(), $role)) {
            throw new RuntimeException('No tienes permiso para esta acción.');
        }
        return $target;
    };

    switch ($action) {
        case 'me':
            echo json_encode([
                'success' => true,
                'user' => [
                    'id' => Auth::userId(),
                    'username' => Auth::loginUsername(),
                    'name' => Auth::userName(),
                    'role' => Auth::role(),
                    'permissions' => [
                        'menu' => Auth::can('menu.manage'),
                        'inventory' => Auth::can('inventory.manage'),
                        'stats' => Auth::can('analytics.view'),
                        'excel' => Auth::can('reports.export_excel'),
                        'theme' => Auth::can('theme.manage'),
                        'users_meseras' => Auth::can('users.manage_meseras'),
                        'admin_panel' => Auth::canAccessAdminPanel(),
                        'is_admin' => Auth::isAdmin(),
                    ],
                ],
                'csrf' => Auth::csrfToken(),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'get_bulk_photo_targets':
            // Solo ADMIN (carga inicial). Relación por ID.
            echo json_encode([
                'success' => true,
                'targets' => CartaQrCatalog::resolveBulkTargets($db),
                'csrf' => Auth::csrfToken(),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'get_menu':
            $categories = $menu->getFullMenu(true);
            foreach ($categories as &$cat) {
                foreach ($cat['items'] as &$item) {
                    $resolved = ProductImage::resolve(
                        (string) $item['name'],
                        $item['image_key'] !== null ? (string) $item['image_key'] : null
                    );
                    $item['image_url'] = $resolved['url'];
                    $item['image_fallback'] = $resolved['is_fallback'];
                }
                unset($item);
            }
            unset($cat);
            echo json_encode([
                'success' => true,
                'categories' => $categories,
                'cafe_name' => $settings->getCafeName(),
                'report_email' => $settings->getReportEmail(),
                'tip_percent' => $settings->getTipPercent(),
                'csrf' => Auth::csrfToken(),
                'image_upload' => [
                    'gd' => extension_loaded('gd') && function_exists('imagewebp'),
                    'max_bytes' => ProductImageProcessor::MAX_BYTES,
                    'accept' => 'image/jpeg,image/png,image/webp',
                ],
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'save_category':
            $id = $admin->saveCategory($input['category'] ?? []);
            echo json_encode(['success' => true, 'id' => $id]);
            break;

        case 'deactivate_category':
        case 'delete_category': // legacy → soft deactivate (sin DELETE)
            $admin->deactivateCategory((int) ($input['id'] ?? 0));
            echo json_encode(['success' => true, 'active' => 0, 'soft' => true]);
            break;

        case 'activate_category':
            $admin->activateCategory((int) ($input['id'] ?? 0));
            echo json_encode(['success' => true, 'active' => 1]);
            break;

        case 'save_item':
            $id = $admin->saveItem($input['item'] ?? []);
            echo json_encode(['success' => true, 'id' => $id]);
            break;

        case 'deactivate_item':
        case 'delete_item': // legacy → soft deactivate (sin DELETE)
            $admin->deactivateItem((int) ($input['id'] ?? 0));
            echo json_encode(['success' => true, 'active' => 0, 'soft' => true]);
            break;

        case 'activate_item':
            $admin->activateItem((int) ($input['id'] ?? 0));
            echo json_encode(['success' => true, 'active' => 1]);
            break;

        case 'clear_item_image':
            $itemId = (int) ($input['id'] ?? 0);
            $itemRow = $menu->getItemById($itemId, true);
            if ($itemRow === null) {
                throw new InvalidArgumentException('Producto no encontrado.');
            }
            $oldKey = $admin->getItemImageKey($itemId);
            $admin->clearItemImage($itemId);
            ProductImageProcessor::deleteKeyFiles($oldKey);
            // Evitar que el slug legacy vuelva a mostrar una foto “quitada”
            ProductImageProcessor::deleteKeyFiles(ProductImage::slug((string) $itemRow['name']));
            $resolved = ProductImage::resolve((string) $itemRow['name'], null);
            echo json_encode([
                'success' => true,
                'image_key' => null,
                'image_url' => $resolved['url'],
                'image_fallback' => true,
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'set_item_image':
            // ADMIN + SUPERVISORA (menu.manage). MESERA no llega aquí.
            $itemId = (int) ($input['id'] ?? 0);
            if ($itemId <= 0) {
                throw new InvalidArgumentException('Producto inválido.');
            }
            $itemRow = $menu->getItemById($itemId, true);
            if ($itemRow === null) {
                throw new InvalidArgumentException('Producto no encontrado.');
            }

            $binary = null;
            if ($isMultipart) {
                if (empty($_FILES['file']) || !is_array($_FILES['file'])) {
                    throw new InvalidArgumentException('Seleccione un archivo de imagen.');
                }
                $file = $_FILES['file'];
                if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    throw new InvalidArgumentException('Error al subir el archivo.');
                }
                $tmp = (string) ($file['tmp_name'] ?? '');
                $origName = (string) ($file['name'] ?? '');
                if ($tmp === '' || !is_uploaded_file($tmp)) {
                    throw new InvalidArgumentException('Upload inválido.');
                }
                // Bloquear dobles extensiones peligrosas en el nombre original (informativo)
                if (preg_match('/\.(php|phtml|phar|cgi|js|html|htm)(\.|$)/i', $origName)) {
                    throw new InvalidArgumentException('Nombre de archivo no permitido.');
                }
                $binary = file_get_contents($tmp);
            } else {
                $dataUrl = (string) ($input['data_url'] ?? '');
                if (!preg_match('#^data:image/(webp|jpeg|jpg|png);base64,#i', $dataUrl)) {
                    throw new InvalidArgumentException('Imagen inválida. Use JPG, PNG o WEBP.');
                }
                $binary = base64_decode(substr($dataUrl, strpos($dataUrl, ',') + 1), true);
            }
            if (!is_string($binary) || $binary === '') {
                throw new InvalidArgumentException('No se pudo leer la imagen.');
            }

            // 1) procesar nueva  2) guardar nueva  3) DB  4) borrar antigua
            $webp = ProductImageProcessor::toOptimizedWebp($binary);
            $stored = ProductImageProcessor::storeNewWebp($itemId, $webp);
            $oldKey = $admin->getItemImageKey($itemId);
            $admin->setItemImageKey($itemId, $stored['image_key']);
            if ($oldKey !== null && $oldKey !== $stored['image_key']) {
                ProductImageProcessor::deleteKeyFiles($oldKey);
            }

            $resolved = ProductImage::resolve((string) $itemRow['name'], $stored['image_key']);
            echo json_encode([
                'success' => true,
                'image_key' => $stored['image_key'],
                'image_url' => $resolved['url'],
                'image_fallback' => $resolved['is_fallback'],
                'bytes' => $stored['bytes'],
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'list_users':
            if (!Auth::isAdmin() && !Auth::can('users.manage_meseras')) {
                throw new RuntimeException('No tienes permiso para esta acción.');
            }
            $q = isset($input['q']) ? trim((string) $input['q']) : null;
            if (Auth::isAdmin()) {
                $list = $users->listUsers();
                if ($q !== null && $q !== '') {
                    $list = array_values(array_filter(
                        $list,
                        static function (array $u) use ($q): bool {
                            $hay = strtolower(($u['username'] ?? '') . ' ' . ($u['display_name'] ?? '') . ' ' . ($u['name'] ?? ''));
                            return str_contains($hay, strtolower($q));
                        }
                    ));
                }
            } else {
                // Supervisora: solo meseras/cajeras. ADMIN nunca aparece (tampoco por búsqueda).
                $list = $users->listTeamForSupervisora($q);
            }
            echo json_encode(['success' => true, 'users' => $list], JSON_UNESCAPED_UNICODE);
            break;

        case 'create_user':
            $role = Permissions::normalizeStaffRole((string) ($input['role'] ?? Permissions::ROLE_MESERA));
            $username = trim((string) ($input['username'] ?? ''));
            $displayName = trim((string) ($input['display_name'] ?? $input['name'] ?? ''));
            $password = (string) ($input['password'] ?? '');
            if ($username === '' || $displayName === '') {
                throw new InvalidArgumentException('Usuario y nombre visibles son requeridos.');
            }
            if (!Permissions::canManageRole(Auth::role(), $role)) {
                throw new RuntimeException('No tienes permiso para esta acción.');
            }
            // Defensa explícita: Supervisora nunca crea admin/supervisora.
            if (!Auth::isAdmin() && $role !== Permissions::ROLE_MESERA) {
                throw new RuntimeException('No tienes permiso para esta acción.');
            }
            $id = $users->create($username, $displayName, $role, $password, Auth::userId() ?: null);
            echo json_encode(['success' => true, 'id' => $id]);
            break;

        case 'update_user':
            $id = (int) ($input['id'] ?? 0);
            $target = $resolveManagedUser($id);
            if ((int) $target['id'] === Auth::userId() && !Auth::isAdmin()) {
                throw new RuntimeException('Usa "Mi cuenta" para tu propio perfil.');
            }
            // No permitir cambio de rol (elevación).
            if (isset($input['role'])) {
                $newRole = Permissions::normalizeStaffRole((string) $input['role']);
                $curRole = Permissions::normalizeStaffRole((string) $target['role']);
                if ($newRole !== $curRole) {
                    throw new RuntimeException('No tienes permiso para esta acción.');
                }
            }
            $displayName = trim((string) ($input['display_name'] ?? $input['name'] ?? $target['display_name'] ?? ''));
            $username = array_key_exists('username', $input)
                ? trim((string) $input['username'])
                : null;
            $users->updateProfile($id, $displayName, $username);
            echo json_encode(['success' => true]);
            break;

        case 'update_own_profile':
            $displayName = trim((string) ($input['display_name'] ?? $input['name'] ?? ''));
            if ($displayName === '') {
                throw new InvalidArgumentException('El nombre no puede estar vacío.');
            }
            // Supervisora/Admin: solo nombre visible; sin cambio de rol ni username forzado.
            $users->updateProfile(Auth::userId(), $displayName, null);
            $_SESSION['user_name'] = $displayName;
            echo json_encode(['success' => true, 'display_name' => $displayName]);
            break;

        case 'delete_user':
            $id = (int) ($input['id'] ?? 0);
            $target = $resolveManagedUser($id);
            if ((int) $target['id'] === Auth::userId()) {
                throw new InvalidArgumentException('No puedes eliminarte a ti mismo.');
            }
            if ($users->hasActivity($id)) {
                $users->setActive($id, false);
                echo json_encode([
                    'success' => true,
                    'deactivated' => true,
                    'deleted' => false,
                    'message' => 'El usuario tiene actividad registrada: se desactivó en lugar de eliminarse.',
                ], JSON_UNESCAPED_UNICODE);
                break;
            }
            $users->delete($id);
            echo json_encode(['success' => true, 'deleted' => true, 'deactivated' => false]);
            break;

        case 'set_user_active':
            $id = (int) ($input['id'] ?? 0);
            $target = $resolveManagedUser($id);
            if ((int) $target['id'] === Auth::userId()) {
                throw new InvalidArgumentException('No puedes desactivar tu propia cuenta.');
            }
            $users->setActive($id, !empty($input['active']));
            echo json_encode(['success' => true]);
            break;

        case 'change_user_password':
            $id = (int) ($input['id'] ?? 0);
            $target = $resolveManagedUser($id);
            // Reset de terceros: solo si puede gestionar ese rol (no "own" por este endpoint).
            if ((int) $target['id'] === Auth::userId()) {
                throw new RuntimeException('Usa el cambio de contraseña de Mi cuenta.');
            }
            $users->changePassword($id, (string) ($input['password'] ?? ''));
            echo json_encode(['success' => true]);
            break;

        case 'change_own_password':
            $current = (string) ($input['current_password'] ?? '');
            $newPass = (string) ($input['new_password'] ?? '');
            $me = $users->verifyLogin(Auth::loginUsername(), $current);
            if ($me === null || (int) $me['id'] !== Auth::userId()) {
                throw new InvalidArgumentException('Contraseña actual incorrecta.');
            }
            $users->changePassword(Auth::userId(), $newPass);
            Auth::clearMustChangePasswordFlag();
            echo json_encode(['success' => true]);
            break;

        case 'change_cafe_name':
            $name = trim($input['cafe_name'] ?? '');
            if ($name === '') {
                throw new InvalidArgumentException('El nombre no puede estar vacío.');
            }
            $settings->set('cafe_name', $name);
            echo json_encode(['success' => true]);
            break;

        case 'reseed_menu':
            Database::reseedMenu();
            echo json_encode(['success' => true, 'message' => 'Carta original restaurada.']);
            break;

        case 'save_report_settings':
            $email = trim($input['report_email'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Correo de reportes inválido.');
            }
            $tipPercent = (float) ($input['tip_percent'] ?? TIP_PERCENT_DEFAULT);
            if ($tipPercent < 0 || $tipPercent > 100) {
                throw new InvalidArgumentException('La propina debe estar entre 0 y 100%.');
            }
            $settings->set('report_email', $email);
            $settings->set('tip_percent', (string) $tipPercent);
            echo json_encode(['success' => true]);
            break;

        default:
            throw new InvalidArgumentException('Acción no reconocida.');
    }
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (RuntimeException $e) {
    http_response_code(403);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error en el panel de administración.']);
}
