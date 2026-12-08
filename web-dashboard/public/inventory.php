<?php

declare(strict_types=1);

use WarehouseDashboard\Controllers\InventoryController;
use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Services\InventoryHistoryQuery;
use WarehouseDashboard\Services\InventoryQuery;
use WarehouseDashboard\Services\InventoryRedirect;
use WarehouseDashboard\Services\InventoryService;
use WarehouseDashboard\Support\CsrfToken;
use WarehouseDashboard\Support\Flash;
use WarehouseDashboard\Support\FormState;
use WarehouseDashboard\Support\SubmissionToken;
use WarehouseDashboard\Views\InventoryView;

require __DIR__ . '/bootstrap.php';

$csrf = new CsrfToken();
$submission = new SubmissionToken();
$flash = new Flash();
$formState = new FormState();

try {
    $api = new ApiClient($baseUrl, null, $connectTimeout, $timeout, $requestId, $logger);
    $controller = new InventoryController(
        new InventoryService($api),
        new InventoryView(),
        $csrf,
        $submission,
        $flash,
        $formState,
    );

    if ($requestMethod === 'POST') {
        $result = $controller->submit($_POST);

        if ($result->success) {
            $flash->set('success', $result->message);
        } else {
            $formState->set(
                $result->values,
                $result->fieldErrors,
                $result->message,
            );
        }

        $location = $_SERVER['SCRIPT_NAME'] ?? '/inventory.php';
        if (!is_string($location) || $location === '') {
            $location = '/inventory.php';
        }
        $location = str_replace(["\r", "\n"], '', $location);
        $location = InventoryRedirect::location(
            $location,
            InventoryQuery::fromArray($_GET),
            $result->success,
            InventoryHistoryQuery::fromArray($_GET)->toUrlQuery(),
        );

        header('Location: ' . $location, true, 303);
        exit;
    }

    $controller->render($_GET);
} catch (Throwable $exception) {
    warehouse_render_fatal_error(
        $exception,
        $logger,
        $requestId,
        $requestMethod,
        $requestPath,
    );
}
