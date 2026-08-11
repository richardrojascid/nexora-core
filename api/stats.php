<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/Database.php';
require_once dirname(__DIR__) . '/includes/Settings.php';
require_once dirname(__DIR__) . '/includes/Auth.php';
require_once dirname(__DIR__) . '/includes/StatsService.php';
require_once dirname(__DIR__) . '/includes/SimpleXlsxWriter.php';

PublicHostGuard::denyIfPublicHost();

Auth::requireAuth();
Auth::requirePermission('analytics.view');

try {
    Database::initialize();
    $db = Database::getConnection();
    $settings = new Settings($db);
    $stats = new StatsService($db);
    $cafeName = $settings->getCafeName();

    $from = $_GET['from'] ?? date('Y-m-01');
    $to = $_GET['to'] ?? date('Y-m-d');
    $format = (string) ($_GET['format'] ?? '');

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($format === 'xlsx' || $format === 'excel')) {
        // Excel: solo reports.export_excel (admin NO tiene wildcard).
        Auth::requirePermission('reports.export_excel');
        $summary = $stats->summary((string) $from, (string) $to);
        $sheets = $stats->buildExcelSheets($summary);

        $filename = 'fuente-cabrina-ventas-' . $summary['from'] . '_' . $summary['to'] . '.xlsx';
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        if ($tmp === false) {
            throw new RuntimeException('No se pudo crear archivo temporal.');
        }
        $xlsxPath = $tmp . '.xlsx';
        rename($tmp, $xlsxPath);

        try {
            SimpleXlsxWriter::write($xlsxPath, $sheets);
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . (string) filesize($xlsxPath));
            header('Cache-Control: no-store');
            readfile($xlsxPath);
        } finally {
            @unlink($xlsxPath);
        }
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Método no permitido.']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
    if (!Auth::validateCsrf(isset($input['_csrf']) ? (string) $input['_csrf'] : null)) {
        http_response_code(419);
        echo json_encode(['error' => 'Token CSRF inválido o ausente.']);
        exit;
    }

    $action = $input['action'] ?? 'summary';
    $from = (string) ($input['from'] ?? $from);
    $to = (string) ($input['to'] ?? $to);

    if ($action === 'summary') {
        echo json_encode([
            'success' => true,
            'cafe_name' => $cafeName,
            'summary' => $stats->summary($from, $to),
            'csrf' => Auth::csrfToken(),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    throw new InvalidArgumentException('Acción no reconocida.');
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Error de estadísticas.']);
}
