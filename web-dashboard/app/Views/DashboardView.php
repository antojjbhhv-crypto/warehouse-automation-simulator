<?php

declare(strict_types=1);

namespace WarehouseDashboard\Views;

use Throwable;
use WarehouseDashboard\Services\DashboardData;

final class DashboardView
{
    /**
     * @param array{type: string, message: string}|null $flash
     */
    public function render(
        DashboardData $data,
        string $csrfToken,
        string $submissionToken,
        ?array $flash = null,
    ): string {
        ob_start();

        try {
            require __DIR__ . '/dashboard.php';

            return (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();

            throw $exception;
        }
    }
}