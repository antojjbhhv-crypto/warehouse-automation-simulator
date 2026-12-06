<?php

declare(strict_types=1);

namespace WarehouseDashboard\Support;

final class SubmissionToken
{
    private const SESSION_KEY = 'warehouse_dashboard_submission';

    public function issue(): string
    {
        $token = $_SESSION[self::SESSION_KEY] ?? null;

        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $_SESSION[self::SESSION_KEY] = $token;
        }

        return $token;
    }

    public function consume(?string $token): bool
    {
        $stored = $_SESSION[self::SESSION_KEY] ?? null;

        if (
            !is_string($token)
            || !is_string($stored)
            || $stored === ''
            || !hash_equals($stored, $token)
        ) {
            return false;
        }

        unset($_SESSION[self::SESSION_KEY]);

        return true;
    }
}