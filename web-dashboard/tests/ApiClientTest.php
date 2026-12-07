<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Http\ApiException;
use WarehouseDashboard\Http\HttpResponse;
use WarehouseDashboard\Tests\Support\FakeHttpClient;

final class ApiClientTest extends TestCase
{
    public function testGetReturnsDecodedJsonAndSendsExpectedRequest(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '{"status":"ok","service":"warehouse","version":"0.3.0"}',
        ));
        $api = new ApiClient('http://api.test', $http, 1500, 4000);

        $result = $api->health();

        self::assertSame('ok', $result['status']);
        self::assertCount(1, $http->requests);
        $request = $http->requests[0];
        self::assertSame('GET', $request['method']);
        self::assertSame('http://api.test/health', $request['url']);
        self::assertSame(['Accept: application/json'], $request['headers']);
        self::assertNull($request['body']);
        self::assertSame(1500, $request['connectTimeoutMs']);
        self::assertSame(4000, $request['timeoutMs']);
    }

    public function testGetAppendsQueryString(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(200, '[]'));
        $api = new ApiClient('http://api.test', $http);

        $result = $api->events(limit: 5, sinceSequence: 3);

        self::assertSame([], $result);
        self::assertSame(
            'http://api.test/api/v1/events?limit=5&since_sequence=3',
            $http->requests[0]['url'],
        );
    }

    public function testItemsSendsQueryAndDecodesPage(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '{"items":[],"total":0,"limit":50,"offset":0}',
        ));
        $api = new ApiClient('http://api.test', $http);

        $result = $api->items([
            'q' => 'ITEM',
            'status' => 'waiting',
            'limit' => 50,
            'offset' => 0,
        ]);

        self::assertSame([], $result['items']);
        self::assertSame(0, $result['total']);
        self::assertSame(
            'http://api.test/api/v1/items?q=ITEM&status=waiting&limit=50&offset=0',
            $http->requests[0]['url'],
        );
    }

    public function testSortingOperationsSendsLimitAndDecodesPage(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '{"operations":[],"total":0,"limit":25}',
        ));
        $api = new ApiClient('http://api.test', $http);

        $result = $api->sortingOperations(limit: 25);

        self::assertSame([], $result['operations']);
        self::assertSame(0, $result['total']);
        self::assertSame(
            'http://api.test/api/v1/sorting-operations?limit=25',
            $http->requests[0]['url'],
        );
    }

    public function testItemOperationsEncodesItemIdAndDecodesList(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '[{"id":1,"item_id":"ITEM-001"}]',
        ));
        $api = new ApiClient('http://api.test', $http);

        $result = $api->itemOperations('ITEM 001');

        self::assertSame('ITEM-001', $result[0]['item_id']);
        self::assertSame(
            'http://api.test/api/v1/items/ITEM%20001/operations',
            $http->requests[0]['url'],
        );
    }

    public function testSortingOperationLimitIsValidated(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new ApiClient('http://api.test', new FakeHttpClient()))
            ->sortingOperations(limit: 0);
    }

    public function testPostEncodesJsonAndContentType(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            201,
            '{"item_id":"ITEM-001","barcode":"SKU-123456",'
            . '"requested_zone":"A","status":"waiting","assigned_zone":null}',
        ));
        $api = new ApiClient('http://api.test', $http);

        $result = $api->addItem('ITEM-001', 'SKU-123456', 'A');

        self::assertSame('ITEM-001', $result['item_id']);
        $request = $http->requests[0];
        self::assertSame('POST', $request['method']);
        self::assertSame('http://api.test/api/v1/items', $request['url']);
        self::assertSame(
            '{"item_id":"ITEM-001","barcode":"SKU-123456","destination_zone":"A"}',
            $request['body'],
        );
        self::assertContains('Content-Type: application/json', $request['headers']);
    }

    public function testPostWithoutPayloadSendsEmptyJsonObject(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(200, '{}'));
        $api = new ApiClient('http://api.test', $http);

        $api->start();

        self::assertSame('{}', $http->requests[0]['body']);
        self::assertSame(
            'http://api.test/api/v1/start',
            $http->requests[0]['url'],
        );
    }

    public function testEmergencyStopSendsReason(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(200, '{}'));
        $api = new ApiClient('http://api.test', $http);

        $api->emergencyStop('Fire');

        self::assertSame('{"reason":"Fire"}', $http->requests[0]['body']);
    }

    public function testHttpConflictIsExposedAsApiException(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            409,
            '{"detail":"Duplicate item_id"}',
        ));
        $api = new ApiClient('http://api.test', $http);

        try {
            $api->addItem('ITEM-001', 'SKU-123456', 'A');
            self::fail('Expected ApiException');
        } catch (ApiException $exception) {
            self::assertSame(409, $exception->getStatusCode());
            self::assertSame('Duplicate item_id', $exception->getMessage());
            self::assertSame('Duplicate item_id', $exception->getErrorDetail());
            self::assertNull($exception->getErrorCode());
            self::assertNull($exception->getErrorField());
            self::assertTrue($exception->isConflict());
            self::assertTrue($exception->isClientError());
            self::assertFalse($exception->isServerError());
        }
    }

    public function testStructuredValidationErrorExposesCodeAndField(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            422,
            '{"detail":"Barcode format is invalid",'
            . '"code":"invalid_barcode","field":"barcode"}',
        ));
        $api = new ApiClient('http://api.test', $http);

        try {
            $api->addItem('ITEM-001', 'SKU-!!!!', 'A');
            self::fail('Expected ApiException');
        } catch (ApiException $exception) {
            self::assertSame(422, $exception->getStatusCode());
            self::assertSame(
                'Barcode format is invalid',
                $exception->getMessage(),
            );
            self::assertSame(
                'Barcode format is invalid',
                $exception->getErrorDetail(),
            );
            self::assertSame('invalid_barcode', $exception->getErrorCode());
            self::assertSame('barcode', $exception->getErrorField());
        }
    }

    public function testServerErrorIsExposedAsApiException(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            500,
            '{"detail":"database unavailable"}',
        ));
        $api = new ApiClient('http://api.test', $http);

        try {
            $api->status();
            self::fail('Expected ApiException');
        } catch (ApiException $exception) {
            self::assertSame(500, $exception->getStatusCode());
            self::assertTrue($exception->isServerError());
            self::assertFalse($exception->isClientError());
        }
    }

    public function testHttpErrorWithoutDetailUsesStatusCode(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(404, '{"unexpected":"shape"}'));
        $api = new ApiClient('http://api.test', $http);

        try {
            $api->status();
            self::fail('Expected ApiException');
        } catch (ApiException $exception) {
            self::assertSame(
                'API request failed with HTTP 404',
                $exception->getMessage(),
            );
            self::assertNull($exception->getErrorDetail());
        }
    }

    public function testInvalidJsonIsAControlledError(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(200, 'not-json'));
        $api = new ApiClient('http://api.test', $http);

        try {
            $api->health();
            self::fail('Expected ApiException');
        } catch (ApiException $exception) {
            self::assertSame('API returned invalid JSON', $exception->getMessage());
            self::assertSame(200, $exception->getStatusCode());
        }
    }

    public function testEmptyResponseIsAControlledError(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(200, ''));
        $api = new ApiClient('http://api.test', $http);

        try {
            $api->health();
            self::fail('Expected ApiException');
        } catch (ApiException $exception) {
            self::assertSame(
                'API returned an empty response',
                $exception->getMessage(),
            );
        }
    }

    public function testTransportExceptionPropagates(): void
    {
        $http = new FakeHttpClient();
        $http->queueException(new ApiException(
            'API request failed: connection refused',
        ));
        $api = new ApiClient('http://api.test', $http);

        try {
            $api->health();
            self::fail('Expected ApiException');
        } catch (ApiException $exception) {
            self::assertTrue($exception->isTransportError());
            self::assertSame(0, $exception->getStatusCode());
        }
    }

    public function testInvalidBaseUrlIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ApiClient('ftp://api.test', new FakeHttpClient());
    }

    public function testTimeoutsMustBePositive(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ApiClient('http://api.test', new FakeHttpClient(), 0, 5000);
    }

    public function testConnectTimeoutCannotExceedRequestTimeout(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ApiClient('http://api.test', new FakeHttpClient(), 6000, 5000);
    }

    public function testEventLimitsAreValidated(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new ApiClient('http://api.test', new FakeHttpClient()))->events(
            limit: 0,
        );
    }
}