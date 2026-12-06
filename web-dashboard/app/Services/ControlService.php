<?php

declare(strict_types=1);

namespace WarehouseDashboard\Services;

use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Http\ApiException;

final class ControlService
{
    private const ACTIONS = [
        'start',
        'stop',
        'step',
        'emergency_stop',
        'reset_fault',
    ];

    private const MAX_REASON_LENGTH = 200;

    public function __construct(private readonly ApiClient $api)
    {
    }

    public function execute(
        string $action,
        ?string $reason,
        bool $confirmed,
    ): ControlResult {
        if (!in_array($action, self::ACTIONS, true)) {
            return ControlResult::failure('Unbekannte Aktion.');
        }

        if ($action === 'emergency_stop') {
            return $this->emergencyStop($reason, $confirmed);
        }

        return match ($action) {
            'start' => $this->perform(
                'start',
                fn (): array => $this->api->start(),
                'Förderband gestartet.',
            ),
            'stop' => $this->perform(
                'stop',
                fn (): array => $this->api->stop(),
                'Förderband angehalten.',
            ),
            'step' => $this->perform(
                'step',
                fn (): array => $this->api->step(),
                'Ein Verarbeitungszyklus wurde ausgeführt.',
            ),
            'reset_fault' => $this->perform(
                'reset_fault',
                fn (): array => $this->api->resetFault(),
                'Störung zurückgesetzt.',
            ),
            default => ControlResult::failure('Unbekannte Aktion.'),
        };
    }

    private function emergencyStop(
        ?string $reason,
        bool $confirmed,
    ): ControlResult {
        if (!$confirmed) {
            return ControlResult::failure(
                'Bitte bestätigen Sie den Not-Halt.',
            );
        }

        $reason = trim((string) $reason);

        if ($reason === '') {
            return ControlResult::failure(
                'Bitte geben Sie einen Grund für den Not-Halt an.',
            );
        }
        if (mb_strlen($reason, 'UTF-8') > self::MAX_REASON_LENGTH) {
            return ControlResult::failure(sprintf(
                'Der Grund darf höchstens %d Zeichen enthalten.',
                self::MAX_REASON_LENGTH,
            ));
        }

        return $this->perform(
            'emergency_stop',
            fn (): array => $this->api->emergencyStop($reason),
            'Not-Halt ausgelöst.',
        );
    }

    /**
     * @param callable(): array<string, mixed> $operation
     */
    private function perform(
        string $action,
        callable $operation,
        string $successMessage,
    ): ControlResult {
        try {
            $operation();

            return ControlResult::success($successMessage);
        } catch (ApiException $exception) {
            $this->logFailure($action, $exception);

            return ControlResult::failure(
                $this->errorMessage($action, $exception),
            );
        }
    }

    private function errorMessage(
        string $action,
        ApiException $exception,
    ): string {
        if ($exception->isTransportError()) {
            return 'API nicht erreichbar. Prüfen Sie, ob FastAPI läuft.';
        }

        $status = $exception->getStatusCode();

        if ($action === 'step' && $status === 404) {
            return 'Keine Artikel in der Warteschlange.';
        }
        if ($action === 'reset_fault' && $status === 409) {
            return 'Störung kann nicht zurückgesetzt werden: Das Förderband ist nicht im Störungszustand.';
        }
        if ($status === 409) {
            return 'Die Aktion ist im aktuellen Zustand des Förderbands nicht verfügbar.';
        }
        if ($exception->isClientError()) {
            return 'API hat die Aktion abgelehnt (HTTP ' . $status . ').';
        }
        if ($exception->isServerError()) {
            return 'API ist vorübergehend nicht verfügbar (HTTP '
                . $status . '). Bitte versuchen Sie es später erneut.';
        }

        return 'Aktion konnte nicht ausgeführt werden.';
    }

    private function logFailure(
        string $action,
        ApiException $exception,
    ): void {
        error_log(sprintf(
            '[warehouse-control] %s failed: HTTP %d: %s',
            $action,
            $exception->getStatusCode(),
            $exception->getMessage(),
        ));
    }
}