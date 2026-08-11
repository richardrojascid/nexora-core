<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/Database.php';
require_once dirname(__DIR__) . '/includes/Auth.php';
require_once dirname(__DIR__) . '/includes/InventoryRepository.php';

PublicHostGuard::denyIfPublicHost();

header('Content-Type: application/json; charset=utf-8');
Auth::requireAuth();
Auth::requirePermission('inventory.manage');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido.']);
    exit;
}

try {
    Database::initialize();
    $db = Database::getConnection();
    InventoryRepository::ensureSchema($db);
    $repo = new InventoryRepository($db);

    $input = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($input)) {
        throw new InvalidArgumentException('Datos inválidos.');
    }
    if (!Auth::validateCsrf(isset($input['_csrf']) ? (string) $input['_csrf'] : null)) {
        http_response_code(419);
        echo json_encode(['error' => 'Token CSRF inválido o ausente.']);
        exit;
    }

    $action = $input['action'] ?? 'list';

    switch ($action) {
        case 'list':
            $movesToday = 0;
            try {
                $movesToday = (int) Database::getConnection()->query(
                    "SELECT COUNT(*) FROM inventory_movements WHERE date(created_at) = date('now', 'localtime')"
                )->fetchColumn();
            } catch (Throwable) {
                $movesToday = 0;
            }
            echo json_encode([
                'success' => true,
                'items' => $repo->listItems(true),
                'units' => InventoryRepository::UNITS,
                'control_types' => InventoryRepository::CONTROL_TYPES,
                'move_types' => InventoryRepository::MOVE_TYPES,
                'alerts' => $repo->lowStock(),
                'moves_today' => $movesToday,
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'create':
            $id = $repo->create(
                (string) ($input['name'] ?? ''),
                (string) ($input['unit'] ?? 'unidad'),
                (float) ($input['quantity'] ?? 0),
                (float) ($input['min_stock'] ?? 0),
                isset($input['notes']) ? (string) $input['notes'] : null,
                isset($input['control_type']) ? (string) $input['control_type'] : null
            );
            echo json_encode(['success' => true, 'id' => $id]);
            break;

        case 'update':
            $repo->update((int) ($input['id'] ?? 0), $input);
            echo json_encode(['success' => true]);
            break;

        case 'delete':
            $repo->delete((int) ($input['id'] ?? 0));
            echo json_encode(['success' => true]);
            break;

        case 'move':
            $repo->move(
                (int) ($input['id'] ?? 0),
                (string) ($input['type'] ?? ''),
                (float) ($input['quantity'] ?? 0),
                isset($input['note']) ? (string) $input['note'] : null,
                Auth::userId() ?: null,
                Auth::userName() ?: null
            );
            echo json_encode(['success' => true]);
            break;

        case 'history':
            echo json_encode([
                'success' => true,
                'history' => $repo->history((int) ($input['id'] ?? 0)),
            ], JSON_UNESCAPED_UNICODE);
            break;

        default:
            throw new InvalidArgumentException('Acción no reconocida.');
    }
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error de inventario.']);
}
