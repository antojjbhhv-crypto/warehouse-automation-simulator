<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests\Integration;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Http\ApiClient;

final class ApiClientLiveTest extends TestCase
{
    private string $baseUrl;

    protected function setUp(): void
    {
        $baseUrl = getenv('WAREHOUSE_API_BASE_URL');
        if (!is_string($baseUrl) || trim($baseUrl) === '') {
            self::markTestSkipped(
                'Set WAREHOUSE_API_BASE_URL to run live integration tests',
            );
        }

        $this->baseUrl = $baseUrl;
    }

    public function testHealthConfigStatusAndEventsAgainstLiveApi(): void
    {
        $api = new ApiClient($this->baseUrl);

        $health = $api->health();
        self::assertSame('ok', $health['status'] ?? null);

        $config = $api->config();
        $zones = $config['valid_zones'] ?? null;
        self::assertIsArray($zones);
        foreach ($zones as $zone) {
            self::assertIsString($zone);
        }
        self::assertIsInt($config['max_queue_size'] ?? null);
        self::assertIsString($config['barcode_prefix'] ?? null);

        $status = $api->status();
        $conveyorState = $status['conveyor_state'] ?? null;
        self::assertIsString($conveyorState);
        self::assertContains(
            $conveyorState,
            ['stopped', 'running', 'jammed', 'emergency_stop'],
        );
        self::assertIsInt($status['queue_size'] ?? null);
        self::assertIsArray($status['pending_item_ids'] ?? null);
        self::assertIsInt($status['processed_items'] ?? null);

        $events = $api->events(limit: 5);
        self::assertIsArray($events);
        foreach ($events as $event) {
            self::assertIsArray($event);
            self::assertArrayHasKey('sequence', $event);
            self::assertArrayHasKey('event_type', $event);
            self::assertArrayHasKey('message', $event);
            self::assertArrayHasKey('item_id', $event);
            self::assertArrayHasKey('details', $event);
        }
    }

    public function testStartStopRoundTripWhenConveyorIsStopped(): void
    {
        $api = new ApiClient($this->baseUrl);
        $status = $api->status();

        if (($status['conveyor_state'] ?? null) !== 'stopped') {
            self::markTestSkipped(
                'Conveyor is not stopped; control round-trip skipped',
            );
        }

        $started = $api->start();
        try {
            self::assertSame('running', $started['conveyor_state'] ?? null);
        } finally {
            $stopped = $api->stop();
        }

        self::assertSame('stopped', $stopped['conveyor_state'] ?? null);
    }

    public function testEmergencyStopAndResetFaultRoundTrip(): void
    {
        $api = new ApiClient($this->baseUrl);
        $status = $api->status();

        if (($status['conveyor_state'] ?? null) !== 'stopped') {
            self::markTestSkipped(
                'Conveyor is not stopped; reset-fault round-trip skipped',
            );
        }

        $api->emergencyStop('Live smoke test');
        try {
            $faulted = $api->status();
            self::assertSame(
                'emergency_stop',
                $faulted['conveyor_state'] ?? null,
            );
        } finally {
            $reset = $api->resetFault();
        }

        self::assertSame('stopped', $reset['conveyor_state'] ?? null);
    }
}