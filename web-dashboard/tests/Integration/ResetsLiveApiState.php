<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests\Integration;

use WarehouseDashboard\Http\ApiClient;

trait ResetsLiveApiState
{
    private function settleLiveApiState(ApiClient $api): void
    {
        $state = $api->status()['conveyor_state'] ?? null;

        if ($state === 'emergency_stop' || $state === 'jammed') {
            $api->resetFault();
        } elseif ($state === 'running') {
            $api->stop();
        }

        self::assertSame(
            'stopped',
            $api->status()['conveyor_state'] ?? null,
            'Live API must finish in the stopped state',
        );
    }
}
