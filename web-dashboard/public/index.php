<?php

declare(strict_types=1);

use WarehouseDashboard\Controllers\DashboardController;
use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Services\DashboardService;
use WarehouseDashboard\Views\DashboardView;

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    http_response_code(500);
    header('Content-Type: text/html; charset=UTF-8');
    echo 'Composer dependencies are not installed. Run: composer install';
    exit;
}

require $autoload;
header('Content-Type: text/html; charset=UTF-8');

$baseUrl = getenv('WAREHOUSE_API_BASE_URL') ?: 'http://127.0.0.1:8000';
$connectTimeout = (int) (getenv('WAREHOUSE_API_CONNECT_TIMEOUT_MS') ?: 2000);
$timeout = (int) (getenv('WAREHOUSE_API_TIMEOUT_MS') ?: 5000);

try {
    $api = new ApiClient($baseUrl, null, $connectTimeout, $timeout);
    $controller = new DashboardController(
        new DashboardService($api),
        new DashboardView(),
    );
    $controller->handle();
} catch (Throwable) {
    http_response_code(500);
    ?>
    <!doctype html>
    <html lang="ru">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Warehouse Control — временная ошибка</title>
        <link rel="stylesheet" href="assets/css/dashboard.css">
    </head>
    <body>
    <main>
        <section class="alert" role="alert">
            <h2>Панель временно недоступна</h2>
            <p>
                Проверьте настройки <code>WAREHOUSE_API_BASE_URL</code> и
                повторите попытку.
            </p>
        </section>
    </main>
    </body>
    </html>
    <?php
}