<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests\Integration;

use JsonException;
use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Support\Logger;
use WarehouseDashboard\Support\RequestId;

final class ApiRequestIdCorrelationTest extends TestCase
{
    private string $baseUrl;

    private string $logFile;

    protected function setUp(): void
    {
        $baseUrl = getenv('WAREHOUSE_API_BASE_URL');
        $logFile = getenv('WAREHOUSE_API_LOG_FILE');

        if (!is_string($baseUrl) || trim($baseUrl) === '') {
            self::fail(
                'Set WAREHOUSE_API_BASE_URL to run PHP + FastAPI correlation tests',
            );
        }

        if (!is_string($logFile) || trim($logFile) === '') {
            self::fail(
                'Set WAREHOUSE_API_LOG_FILE to the FastAPI JSON log file',
            );
        }

        $this->baseUrl = rtrim(trim($baseUrl), '/');
        $this->logFile = $logFile;
    }

    public function testPhpApiRequestIdMatchesFastApiHttpRequest(): void
    {
        $requestId = new RequestId();
        $phpLines = [];

        $logger = new Logger(
            'DEBUG',
            function (string $line) use (&$phpLines): void {
                $phpLines[] = $line;
            },
        );

        $api = new ApiClient(
            $this->baseUrl,
            null,
            2000,
            5000,
            $requestId,
            $logger,
        );

        $health = $api->health();

        self::assertSame('ok', $health['status'] ?? null);
        self::assertCount(1, $phpLines);

        $phpRecord = $this->decodeJson($phpLines[0]);

        self::assertSame('api_request', $phpRecord['event'] ?? null);
        self::assertSame('dashboard', $phpRecord['service'] ?? null);
        self::assertSame($requestId->value(), $phpRecord['request_id'] ?? null);
        self::assertSame('GET', $phpRecord['method'] ?? null);
        self::assertSame('/health', $phpRecord['path'] ?? null);
        self::assertSame(200, $phpRecord['status'] ?? null);
        self::assertNull($phpRecord['error_code'] ?? null);

        $fastApiRecord = $this->waitForFastApiRequest($requestId->value());

        self::assertNotNull(
            $fastApiRecord,
            'FastAPI log contains no http_request for request_id '
            . $requestId->value(),
        );
        self::assertSame('http_request', $fastApiRecord['event'] ?? null);
        self::assertSame('api', $fastApiRecord['service'] ?? null);
        self::assertSame($requestId->value(), $fastApiRecord['request_id'] ?? null);
        self::assertSame('GET', $fastApiRecord['method'] ?? null);
        self::assertSame('/health', $fastApiRecord['path'] ?? null);
        self::assertSame(200, $fastApiRecord['status'] ?? null);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function waitForFastApiRequest(string $requestId): ?array
    {
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $lines = @file(
                $this->logFile,
                FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES,
            );

            if (is_array($lines)) {
                foreach ($lines as $line) {
                    $decoded = json_decode($line, true);

                    if (
                        is_array($decoded)
                        && ($decoded['event'] ?? null) === 'http_request'
                        && ($decoded['request_id'] ?? null) === $requestId
                    ) {
                        return $decoded;
                    }
                }
            }

            usleep(20000);
        }

        return null;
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
