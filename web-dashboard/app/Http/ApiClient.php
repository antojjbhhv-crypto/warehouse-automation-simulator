<?php

declare(strict_types=1);

namespace WarehouseDashboard\Http;

use InvalidArgumentException;
use JsonException;

final class ApiClient
{
    private readonly string $baseUrl;
    private readonly HttpClientInterface $httpClient;
    private readonly int $connectTimeoutMs;
    private readonly int $timeoutMs;

    public function __construct(
        string $baseUrl,
        ?HttpClientInterface $httpClient = null,
        int $connectTimeoutMs = 2000,
        int $timeoutMs = 5000,
    ) {
        $baseUrl = rtrim(trim($baseUrl), '/');
        $scheme = parse_url($baseUrl, PHP_URL_SCHEME);
        $host = parse_url($baseUrl, PHP_URL_HOST);

        if (
            !is_string($scheme)
            || !in_array(strtolower($scheme), ['http', 'https'], true)
            || !is_string($host)
            || $host === ''
        ) {
            throw new InvalidArgumentException(
                'API base URL must be a valid http or https URL',
            );
        }
        if ($connectTimeoutMs < 1 || $timeoutMs < 1) {
            throw new InvalidArgumentException('API timeouts must be positive');
        }
        if ($connectTimeoutMs > $timeoutMs) {
            throw new InvalidArgumentException(
                'Connect timeout cannot exceed request timeout',
            );
        }

        $this->baseUrl = $baseUrl;
        $this->httpClient = $httpClient ?? new CurlHttpClient();
        $this->connectTimeoutMs = $connectTimeoutMs;
        $this->timeoutMs = $timeoutMs;
    }

    /**
     * @param array<string, scalar> $query
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        return $this->send('GET', $path, $query, null);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function post(string $path, array $payload = []): array
    {
        return $this->send('POST', $path, [], $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function health(): array
    {
        return $this->get('/health');
    }

    /**
     * @return array<string, mixed>
     */
    public function config(): array
    {
        return $this->get('/api/v1/config');
    }

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        return $this->get('/api/v1/status');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function events(int $limit = 100, int $sinceSequence = 0): array
    {
        if ($limit < 1 || $limit > 1000) {
            throw new InvalidArgumentException('Event limit must be between 1 and 1000');
        }
        if ($sinceSequence < 0) {
            throw new InvalidArgumentException('since_sequence must not be negative');
        }

        $events = $this->get('/api/v1/events', [
            'limit' => $limit,
            'since_sequence' => $sinceSequence,
        ]);

        return array_values($events);
    }

    /**
     * @return array<string, mixed>
     */
    public function items(array $query = []): array
    {
        return $this->get('/api/v1/items', $query);
    }

    /**
     * @return array<string, mixed>
     */
    public function sortingOperations(int $limit = 50): array
    {
        if ($limit < 1 || $limit > 200) {
            throw new InvalidArgumentException(
                'Sorting operation limit must be between 1 and 200',
            );
        }

        return $this->get('/api/v1/sorting-operations', [
            'limit' => $limit,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function itemOperations(string $itemId): array
    {
        if ($itemId === '') {
            throw new InvalidArgumentException('item_id must not be empty');
        }

        $operations = $this->get(
            '/api/v1/items/' . rawurlencode($itemId) . '/operations',
        );

        return array_values($operations);
    }

    /**
     * @return array<string, mixed>
     */
    public function addItem(
        string $itemId,
        string $barcode,
        string $destinationZone,
    ): array {
        return $this->post('/api/v1/items', [
            'item_id' => $itemId,
            'barcode' => $barcode,
            'destination_zone' => $destinationZone,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function start(): array
    {
        return $this->post('/api/v1/start');
    }

    /**
     * @return array<string, mixed>
     */
    public function stop(): array
    {
        return $this->post('/api/v1/stop');
    }

    /**
     * @return array<string, mixed>
     */
    public function resetFault(): array
    {
        return $this->post('/api/v1/reset-fault');
    }

    /**
     * @return array<string, mixed>
     */
    public function emergencyStop(?string $reason = null): array
    {
        return $this->post(
            '/api/v1/emergency-stop',
            $reason === null ? [] : ['reason' => $reason],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function step(): array
    {
        return $this->post('/api/v1/step');
    }

    /**
     * @param array<string, scalar> $query
     * @param array<string, mixed>|null $payload
     * @return array<string, mixed>
     */
    private function send(
        string $method,
        string $path,
        array $query,
        ?array $payload,
    ): array {
        $headers = ['Accept: application/json'];
        $body = null;

        if ($payload !== null) {
            try {
                $body = $payload === []
                    ? '{}'
                    : json_encode($payload, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new ApiException(
                    'Unable to encode request payload',
                    0,
                    '',
                    $exception,
                );
            }
            $headers[] = 'Content-Type: application/json';
        }

        $response = $this->httpClient->request(
            $method,
            $this->buildUrl($path, $query),
            $headers,
            $body,
            $this->connectTimeoutMs,
            $this->timeoutMs,
        );

        if ($response->statusCode < 200 || $response->statusCode >= 300) {
            $detail = $this->extractErrorDetail($response->body);
            throw new ApiException(
                $detail ?? sprintf(
                    'API request failed with HTTP %d',
                    $response->statusCode,
                ),
                $response->statusCode,
                $response->body,
            );
        }

        if (trim($response->body) === '') {
            throw new ApiException(
                'API returned an empty response',
                $response->statusCode,
                $response->body,
            );
        }

        try {
            $decoded = json_decode(
                $response->body,
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            throw new ApiException(
                'API returned invalid JSON',
                $response->statusCode,
                $response->body,
                $exception,
            );
        }

        if (!is_array($decoded)) {
            throw new ApiException(
                'API returned an unexpected JSON value',
                $response->statusCode,
                $response->body,
            );
        }

        return $decoded;
    }

    /**
     * @param array<string, scalar> $query
     */
    private function buildUrl(string $path, array $query): string
    {
        $url = $this->baseUrl . '/' . ltrim($path, '/');

        if ($query !== []) {
            $url .= '?' . http_build_query(
                $query,
                '',
                '&',
                PHP_QUERY_RFC3986,
            );
        }

        return $url;
    }

    private function extractErrorDetail(string $responseBody): ?string
    {
        if ($responseBody === '') {
            return null;
        }

        try {
            $payload = json_decode(
                $responseBody,
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
        } catch (JsonException) {
            return null;
        }

        if (!is_array($payload) || !isset($payload['detail'])) {
            return null;
        }

        return is_string($payload['detail']) ? $payload['detail'] : null;
    }
}