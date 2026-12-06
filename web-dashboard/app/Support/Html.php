<?php

declare(strict_types=1);

namespace WarehouseDashboard\Support;

final class Html
{
    public static function escape(mixed $value): string
    {
        if (is_array($value) || is_object($value)) {
            $encoded = json_encode(
                $value,
                JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                    | JSON_INVALID_UTF8_SUBSTITUTE,
            );
            $value = $encoded === false ? '' : $encoded;
        }

        return htmlspecialchars(
            (string) $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8',
        );
    }
}