<?php
declare(strict_types=1);

/**
 * Entry público estable: /carta/
 * La lógica vive en modules/public-menu/ (URL desacoplada del path interno).
 */
require_once dirname(__DIR__) . '/modules/public-menu/bootstrap.php';

header('Cache-Control: no-store');

$cafeName = APP_NAME;
if (is_file(DB_PATH)) {
    try {
        Database::initialize();
        $settings = new Settings(Database::getConnection());
        $cafeName = $settings->getCafeName();
    } catch (Throwable $e) {
        $cafeName = APP_NAME;
    }
}

require dirname(__DIR__) . '/modules/public-menu/views/index.php';
