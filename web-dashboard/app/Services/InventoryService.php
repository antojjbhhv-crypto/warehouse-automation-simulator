<?php

declare(strict_types=1);

namespace WarehouseDashboard\Services;

use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Http\ApiException;

final class InventoryService
{
    public function __construct(private readonly ApiClient $api)
    {
    }

    public function config(): array
    {
        return $this->api->config();
    }

    public function items(InventoryQuery $query): InventoryPage
    {
        return InventoryPage::fromApi(
            $this->api->items($query->toApiQuery()),
            $query,
        );
    }

    public function sortingOperations(
        ?InventoryHistoryQuery $query = null,
    ): InventoryOperationPage {
        $query ??= InventoryHistoryQuery::fromArray([]);

        return InventoryOperationPage::fromApi(
            $this->api->sortingOperations($query->toApiQuery()),
            $query->limit,
            $query->offset,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function itemOperations(string $itemId): array
    {
        return $this->api->itemOperations($itemId);
    }

    public function addItem(
        string $itemId,
        string $barcode,
        string $destinationZone,
    ): InventoryResult {
        try {
            $this->api->addItem($itemId, $barcode, $destinationZone);

            return InventoryResult::success('Artikel wurde hinzugefügt.');
        } catch (ApiException $exception) {
            $this->logFailure($exception);

            return $this->mapFailure($exception);
        }
    }

    private function mapFailure(ApiException $exception): InventoryResult
    {
        if ($exception->isTransportError()) {
            return InventoryResult::failure(
                'API nicht erreichbar. Prüfen Sie, ob FastAPI läuft.',
            );
        }

        $status = $exception->getStatusCode();
        $code = $exception->getErrorCode();

        if ($status === 409 && $code === 'duplicate_item_id') {
            return InventoryResult::failure(
                '',
                ['item_id' => 'Diese Artikel-ID ist bereits vorhanden.'],
            );
        }

        if ($status === 409 && $code === 'queue_capacity_exceeded') {
            return InventoryResult::failure(
                'Die Warteschlange ist voll. Der Artikel wurde nicht hinzugefügt; '
                . 'die Linie ist im Förderstau.',
            );
        }

        if ($status === 409 && $code === 'invalid_state_transition') {
            return InventoryResult::failure(
                'Die Aktion ist im aktuellen Zustand der Linie nicht verfügbar.',
            );
        }

        if ($status === 422 && $code === 'invalid_barcode') {
            return InventoryResult::failure(
                '',
                [
                    'barcode' => 'Barcode muss mit SKU- beginnen. Erlaubt sind '
                        . 'Großbuchstaben, Ziffern und einzelne Bindestriche; '
                        . 'mindestens 4 Zeichen nach dem Präfix.',
                ],
            );
        }

        if ($status === 422 && $code === 'validation_error') {
            return $this->validationFailure($exception->getErrorField());
        }

        if ($status === 422) {
            return InventoryResult::failure(
                'Bitte prüfen Sie die Eingaben.',
            );
        }

        if ($exception->isServerError()) {
            return InventoryResult::failure(sprintf(
                'API ist vorübergehend nicht verfügbar (HTTP %d). '
                . 'Bitte versuchen Sie es später erneut.',
                $status,
            ));
        }

        if ($exception->isClientError()) {
            return InventoryResult::failure(sprintf(
                'Artikel konnte nicht hinzugefügt werden (HTTP %d).',
                $status,
            ));
        }

        return InventoryResult::failure(
            'Artikel konnte nicht hinzugefügt werden.',
        );
    }

    private function validationFailure(?string $field): InventoryResult
    {
        return match ($field) {
            'item_id' => InventoryResult::failure(
                '',
                ['item_id' => 'Bitte geben Sie eine gültige Artikel-ID ein.'],
            ),
            'barcode' => InventoryResult::failure(
                '',
                ['barcode' => 'Bitte prüfen Sie den Barcode.'],
            ),
            'destination_zone' => InventoryResult::failure(
                '',
                ['destination_zone' => 'Bitte wählen Sie eine gültige Zielzone.'],
            ),
            default => InventoryResult::failure(
                'Bitte prüfen Sie die Eingaben.',
            ),
        };
    }

    private function logFailure(ApiException $exception): void
    {
        error_log(sprintf(
            '[warehouse-inventory] add_item failed: HTTP %d code=%s: %s',
            $exception->getStatusCode(),
            $exception->getErrorCode() ?? '-',
            $exception->getMessage(),
        ));
    }
}
