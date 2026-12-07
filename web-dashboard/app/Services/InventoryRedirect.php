<?php

declare(strict_types=1);

namespace WarehouseDashboard\Services;

final class InventoryRedirect
{
    /**
     * @param array<string, scalar> $historyQuery
     */
    public static function location(
        string $path,
        InventoryQuery $query,
        bool $success,
        array $historyQuery = [],
    ): string {
        if ($success) {
            $query = $query->withOffset(0);
        }

        $queryString = http_build_query(
            $query->toUrlQuery() + $historyQuery,
            '',
            '&',
            PHP_QUERY_RFC3986,
        );

        return $queryString === '' ? $path : $path . '?' . $queryString;
    }
}
