<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests\Integration;

use JsonException;
use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Http\ApiException;
use WarehouseDashboard\Support\Logger;
use WarehouseDashboard\Support\RequestId;

final class ApiUnavailableTest extends TestCase
{
    public function testUnreachableApiLogsTransportError(): void
    {
        $requestId = new RequestId();
        $lines = [];

        $logger = new Logger(
            'DEBUG',
            function (string $line) use (&$lines): void {
                $lines[] = $line;
            },
        );

        $api = new ApiClient(
            'http://127.0.0.1:1',
            null,
            100,
            200,
            $requestId,
            $logger,
        );

        try {
            $api->health();
            self::fail('Expected ApiException for an unreachable API');
        } catch (ApiException $exception) {
            self::assertTrue($exception->isTransportError());
        }

        self::assertCount(1, $lines);

        $record = $this->decodeJson($lines[0]);

        self::assertSame('api_request', $record['event'] ?? null);
        self::assertSame('dashboard', $record['service'] ?? null);
        self::assertSame($requestId->value(), $record['request_id'] ?? null);
        self::assertSame('GET', $record['method'] ?? null);
        self::assertSame('/health', $record['path'] ?? null);
        self::assertNull($record['status'] ?? null);
        self::assertSame('transport_error', $record['error_code'] ?? null);
        self::assertSame('ERROR', $record['level'] ?? null);
        self::assertIsInt($record['duration_ms'] ?? null);
        self::assertGreaterThanOrEqual(0, $record['duration_ms']);
        self::assertNull($record['detail'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(string $line): array
    {
        try {
            $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            self::fail('Invalid JSON log line: ' . $exception->getMessage());
        }

        self::assertIsArray($decoded);

        return $decoded;
    }
}
