<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests\Support;

use RuntimeException;
use WarehouseDashboard\Http\ApiException;
use WarehouseDashboard\Http\HttpClientInterface;
use WarehouseDashboard\Http\HttpResponse;

final class FakeHttpClient implements HttpClientInterface
{
    /**
     * @var list<array{
     *     method: string,
     *     url: string,
     *     headers: list<string>,
     *     body: ?string,
     *     connectTimeoutMs: int,
     *     timeoutMs: int
     * }>
     */
    public array $requests = [];

    /**
     * @var list<HttpResponse|ApiException>
     */
    private array $responses = [];

    public function queueResponse(HttpResponse $response): void
    {
        $this->responses[] = $response;
    }

    public function queueException(ApiException $exception): void
    {
        $this->responses[] = $exception;
    }

    /**
     * @param list<string> $headers
     */
    public function request(
        string $method,
        string $url,
        array $headers,
        ?string $body,
        int $connectTimeoutMs,
        int $timeoutMs,
    ): HttpResponse {
        $this->requests[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'body' => $body,
            'connectTimeoutMs' => $connectTimeoutMs,
            'timeoutMs' => $timeoutMs,
        ];

        if ($this->responses === []) {
            throw new RuntimeException('No fake HTTP response queued');
        }

        $response = array_shift($this->responses);

        if ($response instanceof ApiException) {
            throw $response;
        }
        if ($response instanceof HttpResponse) {
            return $response;
        }

        throw new RuntimeException('Unexpected fake HTTP response');
    }
}