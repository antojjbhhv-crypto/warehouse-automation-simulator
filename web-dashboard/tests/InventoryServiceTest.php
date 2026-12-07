<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Http\ApiException;
use WarehouseDashboard\Http\HttpResponse;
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
