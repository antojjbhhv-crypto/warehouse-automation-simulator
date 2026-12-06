<?php

declare(strict_types=1);

namespace WarehouseDashboard\Controllers;

use WarehouseDashboard\Services\DashboardService;
use WarehouseDashboard\Views\DashboardView;

final class DashboardController
{
    public function __construct(
        private readonly DashboardService $service,
        private readonly DashboardView $view,
    ) {
    }

    public function handle(): void
    {
        $data = $this->service->load();

        http_response_code($data->isApiAvailable() ? 200 : 503);
        echo $this->view->render($data);
    }
}