<?php

declare(strict_types=1);

use WarehouseDashboard\Controllers\ControlController;
use WarehouseDashboard\Controllers\DashboardController;
use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Services\ControlService;
use WarehouseDashboard\Services\DashboardService;
use WarehouseDashboard\Support\CsrfToken;
use WarehouseDashboard\Support\Flash;
use WarehouseDashboard\Support\SubmissionToken;
use WarehouseDashboard\Views\DashboardView;

require __DIR__ . '/bootstrap.php';

$csrf = new CsrfToken();
$submission = new SubmissionToken();
$flash = new Flash();

try {
    $api = new ApiClient($baseUrl, null, $connectTimeout, $timeout, $requestId, $logger);

    if ($requestMethod === 'POST') {
        $action = $_POST['action'] ?? '';
        $reason = $_POST['reason'] ?? null;
        $csrfToken = $_POST['csrf_token'] ?? null;
        $submissionToken = $_POST['submission_token'] ?? null;
        $confirmed = ($_POST['confirm'] ?? '') === '1';

        $controller = new ControlController(
            new ControlService($api),
            $csrf,
            $submission,
        );
        $result = $controller->handle(
            is_string($action) ? $action : '',
            is_string($reason) ? $reason : null,
            $confirmed,
            is_string($csrfToken) ? $csrfToken : null,
            is_string($submissionToken) ? $submissionToken : null,
        );

        $flash->set(
            $result->success ? 'success' : 'error',
            $result->message,
        );

        $location = $_SERVER['SCRIPT_NAME'] ?? '/';
        if (!is_string($location) || $location === '') {
            $location = '/';
        }
        $location = str_replace(["\r", "\n"], '', $location);

        header('Location: ' . $location, true, 303);
        exit;
    }

    $controller = new DashboardController(
        new DashboardService($api),
        new DashboardView(),
        $csrf,
        $submission,
        $flash,
    );
    $controller->handle();
} catch (Throwable $exception) {
    warehouse_render_fatal_error(
        $exception,
        $logger,
        $requestId,
        $requestMethod,
        $requestPath,
    );
}
