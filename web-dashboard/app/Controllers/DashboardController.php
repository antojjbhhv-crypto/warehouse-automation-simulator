<?php

declare(strict_types=1);

namespace WarehouseDashboard\Controllers;

use WarehouseDashboard\Services\DashboardService;
use WarehouseDashboard\Support\CsrfToken;
use WarehouseDashboard\Support\Flash;
use WarehouseDashboard\Support\SubmissionToken;
use WarehouseDashboard\Views\DashboardView;

final class DashboardController
{
    public function __construct(
        private readonly DashboardService $service,
        private readonly DashboardView $view,
        private readonly CsrfToken $csrf,
        private readonly SubmissionToken $submission,
        private readonly Flash $flash,
    ) {
    }

    public function handle(): void
    {
        $data = $this->service->load();
        $flash = $this->flash->pull();

        http_response_code($data->isApiAvailable() ? 200 : 503);
        echo $this->view->render(
            $data,
            $this->csrf->get(),
            $this->submission->issue(),
            $flash,
        );
    }
}