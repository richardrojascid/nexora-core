<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/Database.php';
require_once dirname(__DIR__) . '/includes/Settings.php';
require_once dirname(__DIR__) . '/includes/Auth.php';
require_once dirname(__DIR__) . '/includes/ThemeRepository.php';

PublicHostGuard::denyIfPublicHost();

header('Content-Type: application/json; charset=utf-8');
Auth::requireAuth();
Auth::requirePermission('theme.manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido.']);
    exit;
}

try {
    Database::initialize();
    $db = Database::getConnection();
    ThemeRepository::ensureSchema($db);

    $input = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($input)) {
        throw new InvalidArgumentException('Datos inválidos.');
    }
    if (!Auth::validateCsrf(isset($input['_csrf']) ? (string) $input['_csrf'] : null)) {
        http_response_code(419);
        echo json_encode(['error' => 'Token CSRF inválido o ausente.']);
        exit;
    }

    $action = (string) ($input['action'] ?? 'get');

    switch ($action) {
        case 'get':
            echo json_encode([
                'success' => true,
                'theme' => ThemeRepository::getTheme($db),
                'defaults' => ThemeRepository::defaultPalettes(),
                'csrf' => Auth::csrfToken(),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'save':
            $theme = ThemeRepository::saveTheme($db, [
                'mode' => $input['mode'] ?? ($input['theme']['mode'] ?? 'light'),
                'colors' => $input['colors'] ?? ($input['theme']['colors'] ?? []),
            ]);
            echo json_encode([
                'success' => true,
                'theme' => $theme,
                'csrf' => Auth::csrfToken(),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'restore':
            $mode = isset($input['mode']) ? (string) $input['mode'] : null;
            $theme = ThemeRepository::restoreDefaults($db, $mode);
            echo json_encode([
                'success' => true,
                'theme' => $theme,
                'csrf' => Auth::csrfToken(),
            ], JSON_UNESCAPED_UNICODE);
            break;

        default:
            throw new InvalidArgumentException('Acción no reconocida (get|save|restore).');
    }
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error de tema.']);
}
