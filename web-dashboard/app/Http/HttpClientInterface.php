<?php

declare(strict_types=1);

namespace WarehouseDashboard\Http;

interface HttpClientInterface
{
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
    ): HttpResponse;
}