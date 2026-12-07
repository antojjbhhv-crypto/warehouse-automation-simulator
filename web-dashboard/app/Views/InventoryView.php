<?php

declare(strict_types=1);

namespace WarehouseDashboard\Views;

use Throwable;
use WarehouseDashboard\Services\InventoryHistoryQuery;
use WarehouseDashboard\Services\InventoryOperationPage;
use WarehouseDashboard\Services\InventoryPage;
use WarehouseDashboard\Services\InventoryQuery;

final class InventoryView
{
    public function render(
        ?array $config,
        string $csrfToken,
        string $submissionToken,
        ?array $flash = null,
        array $values = [],
        array $fieldErrors = [],
        ?string $generalError = null,
        ?string $configError = null,
        ?InventoryPage $page = null,
        ?InventoryQuery $query = null,
        ?string $listError = null,
        ?InventoryOperationPage $history = null,
        ?string $historyError = null,
        ?InventoryHistoryQuery $historyQuery = null,
    ): string {
        ob_start();

        try {
            require __DIR__ . '/inventory.php';

            return (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();

            throw $exception;
        }
    }
}
