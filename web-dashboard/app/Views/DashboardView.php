<?php

declare(strict_types=1);

namespace WarehouseDashboard\Views;

use Throwable;
use WarehouseDashboard\Services\DashboardData;

final class DashboardView
{
    public function render(DashboardData $data): string
    {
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