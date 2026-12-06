<?php

declare(strict_types=1);

namespace WarehouseDashboard\Services;

use DateTimeImmutable;
use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Http\ApiException;

final class DashboardService
{
    public function __construct(private readonly ApiClient $api)
    {
    }

    public function load(): DashboardData
    {
        $errors = [];
        $health = $this->fetch('health', fn (): array => $this->api->health(), $errors);

        if ($health === null) {
            return new DashboardData(
                health: null,
                config: null,
                status: null,
                events: null,
                errors: $errors,
                lastUpdated: $this->lastUpdated(),
            );
        }

        $config = $this->fetch('config', fn (): array => $this->api->config(), $errors);
        $status = $this->fetch('status', fn (): array => $this->api->status(), $errors);
        $events = $this->fetch('events', fn (): array => $this->api->events(20), $errors);

        return new DashboardData(
            health: $health,
            config: $config,
            status: $status,
            events: $events,
            errors: $errors,
            lastUpdated: $this->lastUpdated(),
        );
    }

    /**
     * @param callable(): array<string, mixed> $request
     * @param list<string> $errors
     * @return array<string, mixed>|null
     */
    private function fetch(
        string $section,
        callable $request,
        array &$errors,
    ): ?array {
        try {
            return $request();
        } catch (ApiException $exception) {
            $this->logFailure($section, $exception);
            $errors[] = $this->safeErrorMessage($section, $exception);

            return null;
        }
    }

    private function safeErrorMessage(
        string $section,
        ApiException $exception,
    ): string {
        $label = match ($section) {
            'health' => 'API-Prüfung',
            'config' => 'Konfiguration',
            'status' => 'Status',
            'events' => 'Ereignisse',
            default => 'API',
        };

        if ($exception->isTransportError()) {
            return $label . ': API nicht erreichbar. Prüfen Sie, ob FastAPI läuft.';
        }
        if ($exception->isServerError()) {
            return $label . ': API hat einen Serverfehler zurückgegeben (HTTP '
                . $exception->getStatusCode() . ').';
        }
        if ($exception->isClientError()) {
            return $label . ': API hat die Anfrage abgelehnt (HTTP '
                . $exception->getStatusCode() . ').';
        }

        return $label . ': API hat eine ungültige Antwort zurückgegeben.';
    }

    private function logFailure(string $section, ApiException $exception): void
    {
        error_log(sprintf(
            '[warehouse-dashboard] %s request failed: HTTP %d: %s',
            $section,
            $exception->getStatusCode(),
            $exception->getMessage(),
        ));
    }

    private function lastUpdated(): string
    {
        return (new DateTimeImmutable())->format('H:i:s');
    }
}