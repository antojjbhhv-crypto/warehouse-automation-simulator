<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Http\ApiException;
use WarehouseDashboard\Http\CurlHttpClient;

final class CurlHttpClientTest extends TestCase
{
    public function testCurlTransportFailureIsReported(): void
    {
        $client = new CurlHttpClient();

        try {
            $client->request(
                'GET',
                'http://127.0.0.1:1',
                [],
                null,
                100,
                200,
            );
            self::fail('Expected ApiException');
        } catch (ApiException $exception) {
            self::assertTrue($exception->isTransportError());

            if (function_exists('curl_init')) {
                self::assertStringContainsString(
                    'API request failed',
                    $exception->getMessage(),
                );
            } else {
                self::assertStringContainsString(
                    'cURL extension',
                    $exception->getMessage(),
                );
            }
        }
    }
}