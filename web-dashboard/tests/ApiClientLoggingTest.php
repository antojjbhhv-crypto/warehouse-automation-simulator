<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use JsonException;
use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Http\ApiException;
use WarehouseDashboard\Http\HttpResponse;
use WarehouseDashboard\Support\Logger;
use WarehouseDashboard\Support\RequestId;
use WarehouseDashboard\Tests\Support\FakeHttpClient;

final class ApiClientLoggingTest extends TestCase
{
    /** @var list<string> */
    private array $lines = [];

    protected function setUp(): void
    {
        $this->lines = [];
    }

    public function testAllRequestsContainRequestIdHeader(): void
    {
        $http = new FakeHttpClient();
        $requestId = new RequestId();
        $api = $this->api($http, $requestId);

        $http->queueResponse(new HttpResponse(200, '{"status":"ok"}'));
        $http->queueResponse(new HttpResponse(200, '{"conveyor_state":"running"}'));

        $api->health();
        $api->start();

        self::assertCount(2, $http->requests);

        foreach ($http->requests as $request) {
            self::assertContains(
                'X-Request-ID: ' . $requestId->value(),
                $request['headers'],
            );
        }
    }

    public function testSeveralCallsShareOneRequestId(): void
    {
        $http = new FakeHttpClient();
        $requestId = new RequestId();
        $api = $this->api($http, $requestId);

        $http->queueResponse(new HttpResponse(200, '{"status":"ok"}'));
        $http->queueResponse(new HttpResponse(200, '{"status":"ok"}'));
        $http->queueResponse(new HttpResponse(200, '{}'));

        $api->health();
        $api->status();
        $api->start();

        $records = $this->records();

        self::assertCount(3, $records);

        foreach ($records as $record) {
            self::assertSame($requestId->value(), $record['request_id']);
        }
    }

    public function testHeaderIdMatchesLoggedRequestId(): void
    {
        $http = new FakeHttpClient();
        $requestId = new RequestId();
        $api = $this->api($http, $requestId);

        $http->queueResponse(new HttpResponse(200, '{"status":"ok"}'));
        $api->health();

        $header = $http->requests[0]['headers'][1];
        self::assertSame('X-Request-ID: ' . $requestId->value(), $header);
        self::assertSame($requestId->value(), $this->record(0)['request_id']);
    }

    public function testSuccessfulRequestCreatesOneApiRequestRecord(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueResponse(new HttpResponse(200, '{"status":"ok"}'));
        $api->health();

        $records = $this->records();

        self::assertCount(1, $records);
        self::assertSame('api_request', $records[0]['event']);
        self::assertSame('INFO', $records[0]['level']);
        self::assertSame(200, $records[0]['status']);
        self::assertNull($records[0]['error_code']);
        self::assertSame('GET', $records[0]['method']);
        self::assertSame('/health', $records[0]['path']);
    }

    public function testSuccessfulPostKeepsActualStatusCode(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueResponse(new HttpResponse(201, '{"item_id":"ITEM-1"}'));
        $api->addItem('ITEM-1', 'SKU-123456', 'A');

        $record = $this->record();

        self::assertSame('INFO', $record['level']);
        self::assertSame(201, $record['status']);
        self::assertSame('POST', $record['method']);
        self::assertSame('/api/v1/items', $record['path']);
    }

    public function testDurationIsNonNegativeInteger(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueResponse(new HttpResponse(200, '{"status":"ok"}'));
        $api->health();

        $duration = $this->record()['duration_ms'];

        self::assertIsInt($duration);
        self::assertGreaterThanOrEqual(0, $duration);
    }

    public function testQueryStringDoesNotReachPathOrLog(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueResponse(new HttpResponse(
            200,
            '{"items":[],"total":0,"limit":50,"offset":0}',
        ));

        $api->items(['q' => 'SECRET-QUERY-42', 'limit' => 50]);

        $record = $this->record();
        self::assertSame('/api/v1/items', $record['path']);
        self::assertStringNotContainsString('SECRET-QUERY-42', $this->lines[0]);
        self::assertStringNotContainsString('?', $this->lines[0]);
    }

    public function testRealItemIdDoesNotReachPathOrLog(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueResponse(new HttpResponse(200, '[]'));
        $api->itemOperations('ITEM-SECRET-42');

        $record = $this->record();

        self::assertSame('/api/v1/items/{item_id}/operations', $record['path']);
        self::assertStringNotContainsString('ITEM-SECRET-42', $this->lines[0]);
    }

    public function testHttpClientErrorWithKnownCodeIsWarning(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueResponse(new HttpResponse(
            409,
            '{"detail":"Duplicate item_id","code":"duplicate_item_id"}',
        ));

        try {
            $api->addItem('ITEM-1', 'SKU-123456', 'A');
            self::fail('Expected ApiException');
        } catch (ApiException $exception) {
            self::assertSame(409, $exception->getStatusCode());
            self::assertSame('Duplicate item_id', $exception->getMessage());
        }

        $record = $this->record();

        self::assertSame('WARNING', $record['level']);
        self::assertSame('duplicate_item_id', $record['error_code']);
        self::assertSame(409, $record['status']);
    }

    public function testUnknownApiCodeFallsBackToHttpError(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueResponse(new HttpResponse(
            409,
            '{"detail":"Conflict","code":"surprise_code"}',
        ));

        try {
            $api->start();
            self::fail('Expected ApiException');
        } catch (ApiException) {
            // Expected.
        }

        $record = $this->record();

        self::assertSame('http_error', $record['error_code']);
        self::assertStringNotContainsString('surprise_code', $this->lines[0]);
    }

    public function testServerErrorIsError(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueResponse(new HttpResponse(
            500,
            '{"detail":"database unavailable","code":"internal_error"}',
        ));

        try {
            $api->status();
            self::fail('Expected ApiException');
        } catch (ApiException) {
            // Expected.
        }

        $record = $this->record();

        self::assertSame('ERROR', $record['level']);
        self::assertSame('http_error', $record['error_code']);
        self::assertSame(500, $record['status']);
    }

    public function testInvalidErrorResponseOnClientErrorIsInvalidResponse(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueResponse(new HttpResponse(400, 'not-json'));

        try {
            $api->start();
            self::fail('Expected ApiException');
        } catch (ApiException $exception) {
            self::assertSame(
                'API request failed with HTTP 400',
                $exception->getMessage(),
            );
        }

        $record = $this->record();

        self::assertSame('ERROR', $record['level']);
        self::assertSame('invalid_response', $record['error_code']);
        self::assertSame(400, $record['status']);
    }

    public function testErrorResponseWithoutStringDetailIsInvalidResponse(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueResponse(new HttpResponse(
            422,
            '{"detail":{"nested":"value"},"code":"validation_error"}',
        ));

        try {
            $api->addItem('ITEM-1', 'SKU-123456', 'A');
            self::fail('Expected ApiException');
        } catch (ApiException) {
            // Expected.
        }

        $record = $this->record();

        self::assertSame('invalid_response', $record['error_code']);
        self::assertSame('ERROR', $record['level']);
    }

    public function testInvalidSuccessJsonIsInvalidResponse(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueResponse(new HttpResponse(200, 'not-json'));

        try {
            $api->health();
            self::fail('Expected ApiException');
        } catch (ApiException $exception) {
            self::assertSame('API returned invalid JSON', $exception->getMessage());
        }

        $record = $this->record();

        self::assertSame('invalid_response', $record['error_code']);
        self::assertSame('ERROR', $record['level']);
        self::assertSame(200, $record['status']);
    }

    public function testEmptyResponseIsInvalidResponse(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueResponse(new HttpResponse(200, ''));

        try {
            $api->health();
            self::fail('Expected ApiException');
        } catch (ApiException $exception) {
            self::assertSame(
                'API returned an empty response',
                $exception->getMessage(),
            );
        }

        $record = $this->record();

        self::assertSame('invalid_response', $record['error_code']);
        self::assertSame('ERROR', $record['level']);
    }

    public function testTransportErrorUsesTransportCodeAndNullStatus(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueException(new ApiException(
            'API request failed: connection refused',
        ));

        try {
            $api->health();
            self::fail('Expected ApiException');
        } catch (ApiException $exception) {
            self::assertTrue($exception->isTransportError());
        }

        $record = $this->record();

        self::assertSame('transport_error', $record['error_code']);
        self::assertNull($record['status']);
        self::assertSame('ERROR', $record['level']);
        self::assertIsInt($record['duration_ms']);
    }

    public function testJsonEncodingErrorUsesInvalidRequestWithoutHttpCall(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        try {
            $api->addItem('ITEM-1', "bad-\xB1-barcode", 'A');
            self::fail('Expected ApiException');
        } catch (ApiException $exception) {
            self::assertInstanceOf(JsonException::class, $exception->getPrevious());
        }

        self::assertSame([], $http->requests);

        $record = $this->record();

        self::assertSame('invalid_request', $record['error_code']);
        self::assertNull($record['status']);
        self::assertSame('ERROR', $record['level']);
        self::assertSame('/api/v1/items', $record['path']);
    }

    public function testUnsafeContextFieldsStayNull(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueResponse(new HttpResponse(200, '{"status":"ok"}'));
        $api->health();

        $record = $this->record();

        foreach (
            ['item_id', 'operation_id', 'detail', 'assigned_zone', 'state']
            as $field
        ) {
            self::assertArrayHasKey($field, $record);
            self::assertNull($record[$field], $field);
        }
    }

    public function testBarcodeAndEmergencyReasonNeverReachTheLog(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueResponse(new HttpResponse(201, '{"item_id":"ITEM-1"}'));
        $api->addItem('ITEM-1', 'SKU-SECRET-987', 'A');

        $http->queueResponse(new HttpResponse(200, '{}'));
        $api->emergencyStop('SECRET-REASON-42');

        $payload = implode("\n", $this->lines);

        self::assertStringNotContainsString('SKU-SECRET-987', $payload);
        self::assertStringNotContainsString('SECRET-REASON-42', $payload);
        self::assertCount(2, $this->records());
    }

    public function testApiDetailTextNeverReachesTheLog(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueResponse(new HttpResponse(
            422,
            '{"detail":"SECRET-DETAIL-42","code":"invalid_barcode",'
            . '"field":"barcode"}',
        ));

        try {
            $api->addItem('ITEM-1', 'SKU-!!!!', 'A');
            self::fail('Expected ApiException');
        } catch (ApiException) {
            // Expected.
        }

        $record = $this->record();

        self::assertSame('invalid_barcode', $record['error_code']);
        self::assertNull($record['detail']);
        self::assertStringNotContainsString('SECRET-DETAIL-42', $this->lines[0]);
    }

    public function testExistingApiBehaviourIsPreserved(): void
    {
        $http = new FakeHttpClient();
        $api = $this->api($http);

        $http->queueResponse(new HttpResponse(
            200,
            '{"status":"ok","service":"warehouse","version":"0.3.0"}',
        ));
        $health = $api->health();

        self::assertSame('ok', $health['status']);

        $http->queueResponse(new HttpResponse(
            409,
            '{"detail":"Duplicate item_id","code":"duplicate_item_id"}',
        ));

        try {
            $api->addItem('ITEM-1', 'SKU-123456', 'A');
            self::fail('Expected ApiException');
        } catch (ApiException $exception) {
            self::assertSame(409, $exception->getStatusCode());
            self::assertSame('Duplicate item_id', $exception->getMessage());
            self::assertSame('duplicate_item_id', $exception->getErrorCode());
            self::assertTrue($exception->isConflict());
        }
    }

    private function api(
        FakeHttpClient $http,
        ?RequestId $requestId = null,
        ?Logger $logger = null,
    ): ApiClient {
        return new ApiClient(
            'http://api.test',
            $http,
            2000,
            5000,
            $requestId ?? new RequestId(),
            $logger ?? $this->logger(),
        );
    }

    private function logger(string $level = 'DEBUG'): Logger
    {
        return new Logger($level, function (string $line): void {
            $this->lines[] = $line;
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function records(): array
    {
        $records = [];

        foreach ($this->lines as $line) {
            $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($decoded);
            $records[] = $decoded;
        }

        return $records;
    }

    /**
     * @return array<string, mixed>
     */
    private function record(int $index = 0): array
    {
        $records = $this->records();
        self::assertArrayHasKey($index, $records);

        return $records[$index];
    }
}
