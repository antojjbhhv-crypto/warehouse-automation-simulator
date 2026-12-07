<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Http\ApiException;
use WarehouseDashboard\Http\HttpResponse;
use WarehouseDashboard\Services\InventoryHistoryQuery;
use WarehouseDashboard\Services\InventoryQuery;
use WarehouseDashboard\Services\InventoryService;
use WarehouseDashboard\Tests\Support\FakeHttpClient;

final class InventoryServiceTest extends TestCase
{
    public function testAddItemSendsPayloadAndReturnsSuccess(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            201,
            '{"item_id":"ITEM-001","barcode":"SKU-123456",'
            . '"requested_zone":"A","status":"waiting","assigned_zone":null}',
        ));
        $service = $this->service($http);

        $result = $service->addItem('ITEM-001', 'SKU-123456', 'A');

        self::assertTrue($result->success);
        self::assertSame('Artikel wurde hinzugefügt.', $result->message);
        self::assertSame([], $result->fieldErrors);
        self::assertSame(
            '{"item_id":"ITEM-001","barcode":"SKU-123456","destination_zone":"A"}',
            $http->requests[0]['body'],
        );
    }

    public function testItemsBuildsPageAndSendsOnlyConfiguredFilters(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '{"items":[{"item_id":"ITEM-001","barcode":"SKU-1234",'
            . '"requested_zone":"A","status":"sorted","assigned_zone":"A"}],'
            . '"total":3,"limit":2,"offset":1}',
        ));
        $service = $this->service($http);

        $page = $service->items(InventoryQuery::fromArray([
            'q' => 'ITEM',
            'status' => 'waiting',
            'limit' => '2',
            'offset' => '1',
        ]));

        self::assertSame(3, $page->total);
        self::assertSame(2, $page->limit);
        self::assertSame(1, $page->offset);
        self::assertCount(1, $page->items);
        self::assertSame('ITEM-001', $page->items[0]['item_id']);
        self::assertSame(
            'http://api.test/api/v1/items?q=ITEM&status=waiting&limit=2&offset=1',
            $http->requests[0]['url'],
        );
        self::assertStringNotContainsString(
            'requested_zone',
            $http->requests[0]['url'],
        );
    }

    public function testItemsPreservesRejectAndUnknownZoneFilters(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '{"items":[],"total":0,"limit":50,"offset":0}',
        ));
        $service = $this->service($http);

        $service->items(InventoryQuery::fromArray([
            'requested_zone' => 'UNKNOWN',
            'assigned_zone' => 'REJECT',
        ]));

        self::assertStringContainsString(
            'requested_zone=UNKNOWN',
            $http->requests[0]['url'],
        );
        self::assertStringContainsString(
            'assigned_zone=REJECT',
            $http->requests[0]['url'],
        );
        self::assertStringNotContainsString(
            'q=',
            $http->requests[0]['url'],
        );
    }

    public function testSortingOperationsBuildsPage(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '{"operations":[{"id":1,"item_id":"ITEM-001","barcode":"SKU-1234",'
            . '"requested_zone":"A","assigned_zone":"A","result":"sorted",'
            . '"processed_at":"2026-12-07T10:00:00Z"}],'
            . '"total":3,"limit":25,"offset":50}',
        ));
        $service = $this->service($http);
        $query = InventoryHistoryQuery::fromArray([
            'history_item_id' => 'ITEM-001',
            'history_result' => 'sorted',
            'history_processed_from' => '2026-12-07',
            'history_limit' => '25',
            'history_offset' => '50',
        ]);

        $page = $service->sortingOperations($query);

        self::assertSame(3, $page->total);
        self::assertSame(25, $page->limit);
        self::assertSame(50, $page->offset);
        self::assertCount(1, $page->operations);
        self::assertSame('ITEM-001', $page->operations[0]['item_id']);

        $url = $http->requests[0]['url'];
        self::assertStringContainsString('item_id=ITEM-001', $url);
        self::assertStringContainsString('result=sorted', $url);
        self::assertStringContainsString(
            'processed_from=2026-12-07T00%3A00%3A00%2B00%3A00',
            $url,
        );
        self::assertStringContainsString('limit=25', $url);
        self::assertStringContainsString('offset=50', $url);
    }

    public function testItemOperationsReturnsList(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '[{"id":1,"item_id":"ITEM-001","barcode":"SKU-1234",'
            . '"requested_zone":"A","assigned_zone":"A","result":"sorted",'
            . '"processed_at":"2026-12-07T10:00:00Z"}]',
        ));
        $service = $this->service($http);

        $operations = $service->itemOperations('ITEM-001');

        self::assertCount(1, $operations);
        self::assertSame('ITEM-001', $operations[0]['item_id']);
        self::assertSame(
            'http://api.test/api/v1/items/ITEM-001/operations',
            $http->requests[0]['url'],
        );
    }

    public function testInvalidBarcodeMapsToInlineError(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            422,
            '{"detail":"Barcode format is invalid",'
            . '"code":"invalid_barcode","field":"barcode"}',
        ));
        $service = $this->service($http);

        $result = $service->addItem('ITEM-001', 'SKU-!!!!', 'A');

        self::assertFalse($result->success);
        self::assertSame('', $result->message);
        self::assertArrayHasKey('barcode', $result->fieldErrors);
        self::assertStringContainsString(
            'Barcode muss mit SKU- beginnen',
            $result->fieldErrors['barcode'],
        );
        self::assertStringNotContainsString(
            'Barcode format is invalid',
            $result->fieldErrors['barcode'],
        );
    }

    public function testDuplicateItemIdMapsToInlineError(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            409,
            '{"detail":"Duplicate item_id","code":"duplicate_item_id",'
            . '"field":"item_id"}',
        ));
        $service = $this->service($http);

        $result = $service->addItem('ITEM-001', 'SKU-123456', 'A');

        self::assertFalse($result->success);
        self::assertSame('', $result->message);
        self::assertSame(
            ['item_id' => 'Diese Artikel-ID ist bereits vorhanden.'],
            $result->fieldErrors,
        );
    }

    public function testQueueCapacityMapsToGeneralError(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            409,
            '{"detail":"Queue capacity exceeded",'
            . '"code":"queue_capacity_exceeded"}',
        ));
        $service = $this->service($http);

        $result = $service->addItem('ITEM-001', 'SKU-123456', 'A');

        self::assertFalse($result->success);
        self::assertStringContainsString('Warteschlange', $result->message);
        self::assertSame([], $result->fieldErrors);
    }

    public function testValidationErrorMapsToFieldError(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            422,
            '{"detail":"Request validation failed",'
            . '"code":"validation_error","field":"item_id"}',
        ));
        $service = $this->service($http);

        $result = $service->addItem('', 'SKU-123456', 'A');

        self::assertFalse($result->success);
        self::assertSame('', $result->message);
        self::assertArrayHasKey('item_id', $result->fieldErrors);
    }

    public function testTransportErrorIsSafe(): void
    {
        $http = new FakeHttpClient();
        $http->queueException(new ApiException(
            'API request failed: connection refused',
        ));
        $service = $this->service($http);

        $result = $service->addItem('ITEM-001', 'SKU-123456', 'A');

        self::assertFalse($result->success);
        self::assertSame(
            'API nicht erreichbar. Prüfen Sie, ob FastAPI läuft.',
            $result->message,
        );
        self::assertStringNotContainsString(
            'connection refused',
            $result->message,
        );
    }

    public function testServerErrorDoesNotExposeApiDetail(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            500,
            '{"detail":"secret internal database error",'
            . '"code":"internal_error"}',
        ));
        $service = $this->service($http);

        $result = $service->addItem('ITEM-001', 'SKU-123456', 'A');

        self::assertFalse($result->success);
        self::assertStringContainsString('HTTP 500', $result->message);
        self::assertStringNotContainsString('secret internal', $result->message);
        self::assertStringNotContainsString('database', $result->message);
    }

    private function service(FakeHttpClient $http): InventoryService
    {
        return new InventoryService(new ApiClient('http://api.test', $http));
    }
}
