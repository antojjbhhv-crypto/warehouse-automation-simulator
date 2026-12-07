<?php

declare(strict_types=1);

namespace WarehouseDashboard\Views;

use Throwable;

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
