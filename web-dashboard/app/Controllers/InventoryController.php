<?php

declare(strict_types=1);

namespace WarehouseDashboard\Controllers;

use WarehouseDashboard\Http\ApiException;
use WarehouseDashboard\Services\InventoryHistoryQuery;
use WarehouseDashboard\Services\InventoryQuery;
use WarehouseDashboard\Services\InventoryResult;
use WarehouseDashboard\Services\InventoryService;
use WarehouseDashboard\Support\CsrfToken;
use WarehouseDashboard\Support\Flash;
use WarehouseDashboard\Support\FormState;
use WarehouseDashboard\Support\SubmissionToken;
use WarehouseDashboard\Views\InventoryView;

final class InventoryController
{
    public function __construct(
        private readonly InventoryService $service,
        private readonly InventoryView $view,
        private readonly CsrfToken $csrf,
        private readonly SubmissionToken $submission,
        private readonly Flash $flash,
        private readonly FormState $formState,
    ) {
    }

    public function submit(array $post): InventoryResult
    {
        $values = $this->values($post);
        $csrfToken = $post['csrf_token'] ?? null;

        if (!$this->csrf->isValid(is_string($csrfToken) ? $csrfToken : null)) {
            return InventoryResult::failure(
                'Sitzung abgelaufen. Aktualisieren Sie die Seite und wiederholen Sie die Aktion.',
                [],
                $values,
            );
        }

        $submissionToken = $post['submission_token'] ?? null;

        if (
            !$this->submission->consume(
                is_string($submissionToken) ? $submissionToken : null,
            )
        ) {
            return InventoryResult::failure(
                'Das Formular ist abgelaufen oder der Befehl wurde bereits gesendet. '
                . 'Aktualisieren Sie die Seite und wiederholen Sie den Befehl.',
                [],
                $values,
            );
        }

        return $this->service
            ->addItem(
                $values['item_id'],
                $values['barcode'],
                $values['destination_zone'],
            )
            ->withValues($values);
    }

    public function render(array $query = []): void
    {
        $inventoryQuery = InventoryQuery::fromArray($query);
        $historyQuery = InventoryHistoryQuery::fromArray($query);
        $config = null;
        $configError = null;

        try {
            $config = $this->service->config();
        } catch (ApiException $exception) {
            $this->logConfigFailure($exception);
            $configError = 'Konfiguration konnte nicht geladen werden. '
                . 'Prüfen Sie die Verbindung zur API.';
        }

        $page = null;
        $listError = null;

        try {
            $page = $this->service->items($inventoryQuery);
        } catch (ApiException $exception) {
            $this->logListFailure($exception);
            $listError = 'Artikel konnten nicht geladen werden. '
                . 'Prüfen Sie die Filter und die Verbindung zur API.';
        }

        $history = null;
        $historyError = null;

        try {
            $history = $this->service->sortingOperations($historyQuery);
        } catch (ApiException $exception) {
            $this->logHistoryFailure($exception);
            $historyError = 'Sortierhistorie konnte nicht geladen werden. '
                . 'Prüfen Sie die Verbindung zur API.';
        }

        $state = $this->formState->pull();
        $values = $state['values'] ?? [];
        $errors = $state['errors'] ?? [];
        $generalError = $state['generalError'] ?? null;
        $flash = $this->flash->pull();

        http_response_code(
            $config === null && $page === null && $history === null ? 503 : 200,
        );

        echo $this->view->render(
            $config,
            $this->csrf->get(),
            $this->submission->issue(),
            $flash,
            $values,
            $errors,
            $generalError,
            $configError,
            $page,
            $inventoryQuery,
            $listError,
            $history,
            $historyError,
            $historyQuery,
        );
    }

    private function values(array $post): array
    {
        $values = [];

        foreach (['item_id', 'barcode', 'destination_zone'] as $field) {
            $value = $post[$field] ?? '';
            $values[$field] = is_string($value) ? trim($value) : '';
        }

        return $values;
    }

    private function logConfigFailure(ApiException $exception): void
    {
        error_log(sprintf(
            '[warehouse-inventory] config request failed: HTTP %d code=%s: %s',
            $exception->getStatusCode(),
            $exception->getErrorCode() ?? '-',
            $exception->getMessage(),
        ));
    }

    private function logListFailure(ApiException $exception): void
    {
        error_log(sprintf(
            '[warehouse-inventory] list request failed: HTTP %d code=%s: %s',
            $exception->getStatusCode(),
            $exception->getErrorCode() ?? '-',
            $exception->getMessage(),
        ));
    }

    private function logHistoryFailure(ApiException $exception): void
    {
        error_log(sprintf(
            '[warehouse-inventory] history request failed: HTTP %d code=%s: %s',
            $exception->getStatusCode(),
            $exception->getErrorCode() ?? '-',
            $exception->getMessage(),
        ));
    }
}
