<?php

declare(strict_types=1);

namespace WarehouseDashboard\Support;

final class CsrfToken
{
    private const SESSION_KEY = 'warehouse_dashboard_csrf';

    public function get(): string
    {
        $token = $_SESSION[self::SESSION_KEY] ?? null;

        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $_SESSION[self::SESSION_KEY] = $token;
        }

        return $token;
    }

    public function isValid(?string $token): bool
    {
        $stored = $_SESSION[self::SESSION_KEY] ?? null;

        return is_string($token)
            && is_string($stored)
            && $stored !== ''
            && hash_equals($stored, $token);
    }
}