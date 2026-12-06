<?php

declare(strict_types=1);

namespace WarehouseDashboard\Services;

final readonly class DashboardData
{
    /**
     * @param array<string, mixed>|null $health
     * @param array<string, mixed>|null $config
     * @param array<string, mixed>|null $status
     * @param list<array<string, mixed>>|null $events
     * @param list<string> $errors
     */
    public function __construct(
        public ?array $health,
        public ?array $config,
        public ?array $status,
        public ?array $events,
        public array $errors,
        public string $lastUpdated,
    ) {
    }

    public function isApiAvailable(): bool
    {
        return $this->health !== null;
    }
}