<?php

declare(strict_types=1);

namespace WarehouseDashboard\Controllers;

use WarehouseDashboard\Services\ControlResult;
use WarehouseDashboard\Services\ControlService;
use WarehouseDashboard\Support\CsrfToken;
use WarehouseDashboard\Support\SubmissionToken;

final class ControlController
{
    public function __construct(
        private readonly ControlService $service,
        private readonly CsrfToken $csrf,
        private readonly SubmissionToken $submission,
    ) {
    }

    public function handle(
        string $action,
        ?string $reason,
        bool $confirmed,
        ?string $csrfToken,
        ?string $submissionToken,
    ): ControlResult {
        if (!$this->csrf->isValid($csrfToken)) {
            return ControlResult::failure(
                'Сессия истекла. Обновите страницу и повторите действие.',
            );
        }

        if (!$this->submission->consume($submissionToken)) {
            return ControlResult::failure(
                'Форма устарела или команда уже была отправлена. '
                . 'Обновите страницу и повторите действие.',
            );
        }

        return $this->service->execute($action, $reason, $confirmed);
    }
}