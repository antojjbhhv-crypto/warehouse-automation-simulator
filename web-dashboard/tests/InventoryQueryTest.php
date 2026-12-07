<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Services\InventoryQuery;

final class InventoryQueryTest extends TestCase
{
    public function testNormalizesFiltersAndPagination(): void
    {
        $query = InventoryQuery::fromArray([
            'q' => '  ITEM-001  ',
            'status' => 'sorted',
            'requested_zone' => 'A',
            'assigned_zone' => 'REJECT',
            'limit' => '2',
            'offset' => '50',
        ]);

        self::assertSame('ITEM-001', $query->q);
        self::assertSame('sorted', $query->status);
        self::assertSame('A', $query->requestedZone);
        self::assertSame('REJECT', $query->assignedZone);
        self::assertSame(2, $query->limit);
        self::assertSame(50, $query->offset);
    }

    public function testDropsInvalidValuesAndClampsPagination(): void
    {
        $query = InventoryQuery::fromArray([
            'q' => str_repeat('x', 129),
            'status' => 'unknown',
            'requested_zone' => str_repeat('Z', 33),
            'assigned_zone' => str_repeat('A', 33),
            'limit' => '500',
            'offset' => '-1',
        ]);

        self::assertSame(128, mb_strlen((string) $query->q, 'UTF-8'));
        self::assertNull($query->status);
        self::assertSame(32, mb_strlen((string) $query->requestedZone, 'UTF-8'));
        self::assertSame(32, mb_strlen((string) $query->assignedZone, 'UTF-8'));
        self::assertSame(InventoryQuery::DEFAULT_LIMIT, $query->limit);
        self::assertSame(0, $query->offset);
    }

    public function testBuildsOnlyConfiguredFilters(): void
    {
        $query = new InventoryQuery(
            q: 'ITEM-001',
            status: 'waiting',
            assignedZone: 'REJECT',
        );

        self::assertSame(
            [
                'q' => 'ITEM-001',
                'status' => 'waiting',
                'assigned_zone' => 'REJECT',
            ],
            $query->filtersToArray(),
        );
        self::assertSame(
            [
                'q' => 'ITEM-001',
                'status' => 'waiting',
                'assigned_zone' => 'REJECT',
                'limit' => 50,
                'offset' => 0,
            ],
            $query->toApiQuery(),
        );
        self::assertTrue($query->hasFilters());

        $empty = new InventoryQuery();
        self::assertSame([], $empty->filtersToArray());
        self::assertFalse($empty->hasFilters());
        self::assertSame(
            ['limit' => 50, 'offset' => 0],
            $empty->toApiQuery(),
        );
    }

    public function testWithOffsetPreservesFilters(): void
    {
        $query = new InventoryQuery(
            q: 'ITEM',
            status: 'sorted',
            requestedZone: 'A',
            assignedZone: 'REJECT',
            limit: 25,
            offset: 10,
        );

        $next = $query->withOffset(35);

        self::assertSame('ITEM', $next->q);
        self::assertSame('sorted', $next->status);
        self::assertSame('A', $next->requestedZone);
        self::assertSame('REJECT', $next->assignedZone);
        self::assertSame(25, $next->limit);
        self::assertSame(35, $next->offset);
        self::assertSame(10, $query->offset);
    }
}
