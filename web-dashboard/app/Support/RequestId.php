<?php

declare(strict_types=1);

namespace WarehouseDashboard\Support;

/**
 * Request-scoped correlation id.
 *
 * Each instance creates one fresh id and never changes it. Incoming client
 * headers are intentionally ignored: the id is always generated server-side.
 */
final class RequestId
{
    private const PATTERN = '/\A[0-9A-Za-z-]{1,64}\z/';

    private readonly string $value;

    public function __construct()
    {
        $this->value = bin2hex(random_bytes(16));
    }

    public function value(): string
    {
        return $this->value;
    }

    public static function isValid(string $id): bool
    {
        return preg_match(self::PATTERN, $id) === 1;
    }
}
