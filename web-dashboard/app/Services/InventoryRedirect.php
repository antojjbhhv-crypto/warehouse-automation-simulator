<?php

declare(strict_types=1);

namespace WarehouseDashboard\Services;

final class InventoryRedirect
{
    public static function location(
        string $path,
        InventoryQuery $query,
        bool $success,
    ): string {
        if ($success) {
            $query = $query->withOffset(0);
        }

        $queryString = http_build_query(
            $query->toUrlQuery(),
            '',
            '&',
            PHP_QUERY_RFC3986,
        );

        return $queryString === '' ? $path : $path . '?' . $queryString;
    }
}
