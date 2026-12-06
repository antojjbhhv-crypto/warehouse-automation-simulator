<?php

declare(strict_types=1);

namespace WarehouseDashboard\Support;

final class Flash
{
    private const SESSION_KEY = 'warehouse_dashboard_flash';

    public function set(string $type, string $message): void
    {
        $_SESSION[self::SESSION_KEY] = [
            'type' => $type,
            'message' => $message,
        ];
    }

    /**
     * @return array{type: string, message: string}|null
     */
    public function pull(): ?array
    {
        $flash = $_SESSION[self::SESSION_KEY] ?? null;
        unset($_SESSION[self::SESSION_KEY]);

        if (!is_array($flash)) {
            return null;
        }

        $type = $flash['type'] ?? null;
        $message = $flash['message'] ?? null;

        if (
            !is_string($type)
            || !in_array($type, ['success', 'error'], true)
            || !is_string($message)
        ) {
            return null;
        }

        return [
            'type' => $type,
            'message' => $message,
        ];
    }
}