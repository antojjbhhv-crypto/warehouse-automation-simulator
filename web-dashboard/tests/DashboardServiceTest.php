<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Http\ApiException;
use WarehouseDashboard\Http\HttpResponse;
use WarehouseDashboard\Services\DashboardService;
use WarehouseDashboard\Tests\Support\FakeHttpClient;

final class DashboardServiceTest extends TestCase
{
    public function testLoadFetchesAllSectionsAndUsesEventLimit(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '{"status":"ok","service":"warehouse","version":"0.3.0"}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"valid_zones":["A","B","C"],"max_queue_size":3,"barcode_prefix":"SKU-"}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"conveyor_state":"running","tick":7,"queue_size":2,'
            . '"pending_item_ids":["ITEM-001","ITEM-002"],"processed_items":5}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '[{"sequence":1,"tick":3,"event_type":"item_added",'
            . '"message":"Item added","item_id":"ITEM-001","details":{}}]',
        ));

        $data = (new DashboardService(
            new ApiClient('http://api.test', $http),
        ))->load();

        self::assertTrue($data->isApiAvailable());
        self::assertSame('ok', $data->health['status'] ?? null);
        self::assertSame('warehouse', $data->health['service'] ?? null);
        self::assertSame(['A', 'B', 'C'], $data->config['valid_zones'] ?? null);
        self::assertSame(3, $data->config['max_queue_size'] ?? null);
        self::assertSame('running', $data->status['conveyor_state'] ?? null);
        self::assertSame(7, $data->status['tick'] ?? null);
        self::assertSame('ITEM-001', $data->events[0]['item_id'] ?? null);
        self::assertSame([], $data->errors);
        self::assertMatchesRegularExpression(
            '/^\d{2}:\d{2}:\d{2}$/',
            $data->lastUpdated,
        );
        self::assertSame(
            [
                'http://api.test/health',
                'http://api.test/api/v1/config',
                'http://api.test/api/v1/status',
                'http://api.test/api/v1/events?limit=20&since_sequence=0',
            ],
            array_column($http->requests, 'url'),
        );
    }

    public function testTransportErrorStopsFurtherRequestsAndIsSafe(): void
    {
        $http = new FakeHttpClient();
        $http->queueException(new ApiException(
            'API request failed: connection refused',
        ));

        $data = (new DashboardService(
            new ApiClient('http://api.test', $http),
        ))->load();

        self::assertFalse($data->isApiAvailable());
        self::assertNull($data->config);
        self::assertNull($data->status);
        self::assertNull($data->events);
        self::assertCount(1, $data->errors);
        self::assertSame(
            'API-Prüfung: API nicht erreichbar. Prüfen Sie, ob FastAPI läuft.',
            $data->errors[0],
        );
        self::assertCount(1, $http->requests);
        self::assertStringNotContainsString(
            'connection refused',
            implode(' ', $data->errors),
        );
    }

    public function testOneSectionErrorDoesNotHideOtherSections(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '{"status":"ok","service":"warehouse","version":"0.3.0"}',
        ));
        $http->queueResponse(new HttpResponse(
            500,
            '{"detail":"database unavailable"}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"conveyor_state":"jammed","tick":12,"queue_size":1,'
            . '"pending_item_ids":["ITEM-009"],"processed_items":8}',
        ));
        $http->queueResponse(new HttpResponse(200, '[]'));

        $data = (new DashboardService(
            new ApiClient('http://api.test', $http),
        ))->load();

        self::assertTrue($data->isApiAvailable());
        self::assertNull($data->config);
        self::assertSame('jammed', $data->status['conveyor_state'] ?? null);
        self::assertSame([], $data->events);
        self::assertCount(1, $data->errors);
        self::assertSame(
            'Konfiguration: API hat einen Serverfehler zurückgegeben (HTTP 500).',
            $data->errors[0],
        );
        self::assertStringNotContainsString(
            'database unavailable',
            implode(' ', $data->errors),
        );
        self::assertCount(4, $http->requests);
    }

    public function testEventsErrorReturnsEmptyListWithoutBreakingStatus(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '{"status":"ok","service":"warehouse","version":"0.3.0"}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"valid_zones":["A","B","C"],"max_queue_size":3,"barcode_prefix":"SKU-"}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"conveyor_state":"stopped","tick":0,"queue_size":0,'
            . '"pending_item_ids":[],"processed_items":0}',
        ));
        $http->queueResponse(new HttpResponse(503, '{"detail":"events down"}'));

        $data = (new DashboardService(
            new ApiClient('http://api.test', $http),
        ))->load();

        self::assertSame('stopped', $data->status['conveyor_state'] ?? null);
        self::assertNull($data->events);
        self::assertCount(1, $data->errors);
        self::assertSame(
            'Ereignisse: API hat einen Serverfehler zurückgegeben (HTTP 503).',
            $data->errors[0],
        );
    }

    public function testClientErrorDetailIsNotExposed(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(200, '{}'));
        $http->queueResponse(new HttpResponse(
            422,
            '{"detail":"invalid zone: <script>alert(1)</script>"}',
        ));
        $http->queueResponse(new HttpResponse(200, '{}'));
        $http->queueResponse(new HttpResponse(200, '[]'));

        $data = (new DashboardService(
            new ApiClient('http://api.test', $http),
        ))->load();

        self::assertSame(
            'Konfiguration: API hat die Anfrage abgelehnt (HTTP 422).',
            $data->errors[0],
        );
        self::assertStringNotContainsString(
            'invalid zone',
            $data->errors[0],
        );
        self::assertStringNotContainsString(
            '<script>',
            $data->errors[0],
        );
    }
}