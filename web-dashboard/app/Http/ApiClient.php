<?php

declare(strict_types=1);

namespace WarehouseDashboard\Http;

use InvalidArgumentException;
use JsonException;
use WarehouseDashboard\Support\Logger;
use WarehouseDashboard\Support\RequestId;

final class ApiClient
{
    private const ERROR_CODE_HTTP = 'http_error';
    private const ERROR_CODE_INVALID_REQUEST = 'invalid_request';
    private const ERROR_CODE_INVALID_RESPONSE = 'invalid_response';
    private const ERROR_CODE_TRANSPORT = 'transport_error';

    /** @var list<string> */
    private const API_ERROR_CODES = [
        'duplicate_item_id',
        'queue_capacity_exceeded',
        'invalid_state_transition',
        'item_not_found',
        'invalid_barcode',
        'validation_error',
        'invalid_request',
    ];

    /** @var array<string, string> */
    private const SAFE_PATHS = [
        '/health' => '/health',
        '/api/v1/config' => '/api/v1/config',
        '/api/v1/status' => '/api/v1/status',
        '/api/v1/events' => '/api/v1/events',
        '/api/v1/items' => '/api/v1/items',
        '/api/v1/sorting-operations' => '/api/v1/sorting-operations',
        '/api/v1/start' => '/api/v1/start',
        '/api/v1/stop' => '/api/v1/stop',
        '/api/v1/reset-fault' => '/api/v1/reset-fault',
        '/api/v1/emergency-stop' => '/api/v1/emergency-stop',
        '/api/v1/step' => '/api/v1/step',
    ];

    private const ITEM_OPERATIONS_PATTERN = '#\A/api/v1/items/[^/]+/operations\z#';

    private readonly string $baseUrl;
    private readonly HttpClientInterface $httpClient;
    private readonly int $connectTimeoutMs;
    private readonly int $timeoutMs;
    private readonly RequestId $requestId;
    private readonly Logger $logger;

    public function __construct(
        string $baseUrl,
        ?HttpClientInterface $httpClient = null,
        int $connectTimeoutMs = 2000,
        int $timeoutMs = 5000,
        ?RequestId $requestId = null,
        ?Logger $logger = null,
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
        $this->requestId = $requestId ?? new RequestId();
        $this->logger = $logger ?? new Logger();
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
     * @param array<string, scalar> $query
     * @return array<string, mixed>
     */
    public function sortingOperations(array $query = []): array
    {
        return $this->get('/api/v1/sorting-operations', $query);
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
        $startedAt = hrtime(true);
        $safePath = self::safePath($path);

        $headers = ['Accept: application/json'];
        $body = null;

        if ($payload !== null) {
            try {
                $body = $payload === []
                    ? '{}'
                    : json_encode($payload, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                $this->logApiRequest(
                    $method,
                    $safePath,
                    null,
                    self::ERROR_CODE_INVALID_REQUEST,
                    'ERROR',
                    $startedAt,
                );

                throw new ApiException(
                    'Unable to encode request payload',
                    0,
                    '',
                    $exception,
                );
            }
            $headers[] = 'Content-Type: application/json';
        }

        $headers[] = 'X-Request-ID: ' . $this->requestId->value();

        try {
            $response = $this->httpClient->request(
                $method,
                $this->buildUrl($path, $query),
                $headers,
                $body,
                $this->connectTimeoutMs,
                $this->timeoutMs,
            );
        } catch (ApiException $exception) {
            if ($exception->getStatusCode() === 0) {
                $this->logApiRequest(
                    $method,
                    $safePath,
                    null,
                    self::ERROR_CODE_TRANSPORT,
                    'ERROR',
                    $startedAt,
                );
            } else {
                $status = $exception->getStatusCode();
                $this->logApiRequest(
                    $method,
                    $safePath,
                    $status,
                    self::ERROR_CODE_HTTP,
                    self::levelForStatus($status),
                    $startedAt,
                );
            }

            throw $exception;
        }

        $status = $response->statusCode;

        if ($status < 200 || $status >= 300) {
            $errorPayload = self::parseErrorPayload($response->body);

            if ($errorPayload === null) {
                $this->logApiRequest(
                    $method,
                    $safePath,
                    $status,
                    self::ERROR_CODE_INVALID_RESPONSE,
                    'ERROR',
                    $startedAt,
                );

                throw new ApiException(
                    sprintf('API request failed with HTTP %d', $status),
                    $status,
                    $response->body,
                );
            }

            $errorCode = self::safeErrorCode($errorPayload['code']);

            $this->logApiRequest(
                $method,
                $safePath,
                $status,
                $errorCode,
                self::levelForStatus($status),
                $startedAt,
            );

            throw new ApiException(
                $errorPayload['detail'],
                $status,
                $response->body,
            );
        }

        if (trim($response->body) === '') {
            $this->logApiRequest(
                $method,
                $safePath,
                $status,
                self::ERROR_CODE_INVALID_RESPONSE,
                'ERROR',
                $startedAt,
            );

            throw new ApiException(
                'API returned an empty response',
                $status,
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
            $this->logApiRequest(
                $method,
                $safePath,
                $status,
                self::ERROR_CODE_INVALID_RESPONSE,
                'ERROR',
                $startedAt,
            );

            throw new ApiException(
                'API returned invalid JSON',
                $status,
                $response->body,
                $exception,
            );
        }

        if (!is_array($decoded)) {
            $this->logApiRequest(
                $method,
                $safePath,
                $status,
                self::ERROR_CODE_INVALID_RESPONSE,
                'ERROR',
                $startedAt,
            );

            throw new ApiException(
                'API returned an unexpected JSON value',
                $status,
                $response->body,
            );
        }

        $this->logApiRequest(
            $method,
            $safePath,
            $status,
            null,
            'INFO',
            $startedAt,
        );

        return $decoded;
    }

    private function logApiRequest(
        string $method,
        string $safePath,
        ?int $status,
        ?string $errorCode,
        string $level,
        int $startedAt,
    ): void {
        $durationMs = intdiv(hrtime(true) - $startedAt, 1_000_000);

        $this->logger->log($level, 'api_request', [
            'request_id' => $this->requestId->value(),
            'method' => $method,
            'path' => $safePath,
            'status' => $status,
            'duration_ms' => max(0, $durationMs),
            'error_code' => $errorCode,
        ]);
    }

    private static function safePath(string $path): string
    {
        if (isset(self::SAFE_PATHS[$path])) {
            return self::SAFE_PATHS[$path];
        }

        if (preg_match(self::ITEM_OPERATIONS_PATTERN, $path) === 1) {
            return '/api/v1/items/{item_id}/operations';
        }

        return '/unknown';
    }

    /**
     * @return array{detail: string, code: ?string, field: ?string}|null
     */
    private static function parseErrorPayload(string $responseBody): ?array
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

        if (
            !is_array($payload)
            || !isset($payload['detail'])
            || !is_string($payload['detail'])
        ) {
            return null;
        }

        $code = $payload['code'] ?? null;

        if ($code !== null && !is_string($code)) {
            return null;
        }

        $field = $payload['field'] ?? null;

        if ($field !== null && !is_string($field)) {
            return null;
        }

        return [
            'detail' => $payload['detail'],
            'code' => $code,
            'field' => $field,
        ];
    }

    private static function safeErrorCode(?string $code): string
    {
        if ($code !== null && in_array($code, self::API_ERROR_CODES, true)) {
            return $code;
        }

        return self::ERROR_CODE_HTTP;
    }

    private static function levelForStatus(int $status): string
    {
        return $status >= 400 && $status < 500 ? 'WARNING' : 'ERROR';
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
}
