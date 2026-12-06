<?php

declare(strict_types=1);

namespace WarehouseDashboard\Http;

use JsonException;
use RuntimeException;
use Throwable;

final class ApiException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $statusCode = 0,
        private readonly string $responseBody = '',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getResponseBody(): string
    {
        return $this->responseBody;
    }

    public function isTransportError(): bool
    {
        return $this->statusCode === 0;
    }

    public function isConflict(): bool
    {
        return $this->statusCode === 409;
    }

    public function isClientError(): bool
    {
        return $this->statusCode >= 400 && $this->statusCode < 500;
    }

    public function isServerError(): bool
    {
        return $this->statusCode >= 500;
    }

    public function getErrorDetail(): ?string
    {
        if ($this->responseBody === '') {
            return null;
        }

        try {
            $payload = json_decode(
                $this->responseBody,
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