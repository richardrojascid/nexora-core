<?php
declare(strict_types=1);

/**
 * API pública de solo lectura. No inicia sesión ni escribe en SQLite.
 * No reutiliza api/menu.php.
 */
require_once dirname(__DIR__) . '/modules/public-menu/bootstrap.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'GET' && $method !== 'HEAD') {
    http_response_code(405);
    header('Allow: GET, HEAD');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

try {
    if (!is_file(DB_PATH)) {
        http_response_code(503);
        echo json_encode(['error' => 'Servicio no disponible.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    Database::initialize();
    $db = Database::getConnection();
    $settings = new Settings($db);
    $service = new PublicMenuService($db);
    $payload = $service->getPublicMenu($settings->getCafeName());

    $body = json_encode([
        'success' => true,
        'app' => $payload['app'],
        'fallback_logo' => ProductImage::fallbackLogoUrl(),
        'categories' => $payload['categories'],
        'slug_collisions' => $payload['slug_collisions'] ?? [],
    ], JSON_UNESCAPED_UNICODE);

    if ($body === false) {
        throw new RuntimeException('encode_failed');
    }

    $etag = '"' . hash('sha256', $body) . '"';
    header('ETag: ' . $etag);

    if (
        isset($_SERVER['HTTP_IF_NONE_MATCH'])
        && trim((string) $_SERVER['HTTP_IF_NONE_MATCH']) === $etag
    ) {
        http_response_code(304);
        exit;
    }

    if ($method === 'HEAD') {
        header('Content-Length: ' . (string) strlen($body));
        exit;
    }

    echo $body;
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'No se pudo cargar la carta.'], JSON_UNESCAPED_UNICODE);
}
