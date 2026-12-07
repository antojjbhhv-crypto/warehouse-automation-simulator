<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Services\InventoryHistoryQuery;

final class InventoryHistoryQueryTest extends TestCase
{
    public function testNormalizesFiltersAndPagination(): void
    {
        $query = InventoryHistoryQuery::fromArray([
            'history_item_id' => '  ITEM-001  ',
            'history_barcode' => '  SKU-100%  ',
            'history_result' => 'sorted',
            'history_requested_zone' => 'A',
            'history_assigned_zone' => 'REJECT',
            'history_processed_from' => '2026-12-07',
            'history_processed_to' => '2026-12-08',
            'history_limit' => '25',
            'history_offset' => '50',
        ]);

        self::assertSame('ITEM-001', $query->itemId);
        self::assertSame('SKU-100%', $query->barcode);
        self::assertSame('sorted', $query->result);
        self::assertSame('A', $query->requestedZone);
        self::assertSame('REJECT', $query->assignedZone);
        self::assertSame('2026-12-07', $query->processedFrom);
        self::assertSame('2026-12-08', $query->processedTo);
        self::assertSame(25, $query->limit);
        self::assertSame(50, $query->offset);
    }

    public function testDropsInvalidValuesAndFallsBackToDefaults(): void
    {
        $query = InventoryHistoryQuery::fromArray([
            'history_result' => 'waiting',
            'history_limit' => '2',
            'history_offset' => '-1',
            'history_processed_from' => '07.12.2026',
            'history_processed_to' => '2026-13-40',
        ]);

        self::assertNull($query->result);
        self::assertSame(InventoryHistoryQuery::DEFAULT_LIMIT, $query->limit);
        self::assertSame(0, $query->offset);
        self::assertNull($query->processedFrom);
        self::assertNull($query->processedTo);
    }

    public function testBuildsApiQueryWithUtcDateBoundaries(): void
    {
        $query = new InventoryHistoryQuery(
            itemId: 'ITEM-001',
            barcode: 'SKU',
            result: 'sorted',
            requestedZone: 'A',
            assignedZone: 'REJECT',
            processedFrom: '2026-12-07',
            processedTo: '2026-12-08',
            limit: 25,
            offset: 50,
        );

        self::assertSame(
            [
                'item_id' => 'ITEM-001',
                'barcode' => 'SKU',
                'result' => 'sorted',
                'requested_zone' => 'A',
                'assigned_zone' => 'REJECT',
                'processed_from' => '2026-12-07T00:00:00+00:00',
                'processed_to' => '2026-12-09T00:00:00+00:00',
                'limit' => 25,
                'offset' => 50,
            ],
            $query->toApiQuery(),
        );
    }

    public function testBuildsNamespacedUrlQuery(): void
    {
        $query = new InventoryHistoryQuery(
            itemId: 'ITEM-001',
            barcode: 'SKU',
            result: 'sorted',
            requestedZone: 'A',
            assignedZone: 'REJECT',
            processedFrom: '2026-12-07',
            processedTo: '2026-12-08',
            limit: 25,
            offset: 50,
        );

        self::assertSame(
            [
                'history_item_id' => 'ITEM-001',
                'history_barcode' => 'SKU',
                'history_result' => 'sorted',
                'history_requested_zone' => 'A',
                'history_assigned_zone' => 'REJECT',
                'history_processed_from' => '2026-12-07',
                'history_processed_to' => '2026-12-08',
                'history_limit' => 25,
                'history_offset' => 50,
            ],
            $query->toUrlQuery(),
        );
    }

    public function testWithOffsetPreservesFilters(): void
    {
        $query = new InventoryHistoryQuery(
            itemId: 'ITEM-001',
            barcode: 'SKU',
            result: 'rejected',
            requestedZone: 'A',
            assignedZone: 'REJECT',
            processedFrom: '2026-12-07',
            processedTo: '2026-12-08',
            limit: 25,
            offset: 50,
        );

        $next = $query->withOffset(75);

        self::assertSame('ITEM-001', $next->itemId);
        self::assertSame('SKU', $next->barcode);
        self::assertSame('rejected', $next->result);
        self::assertSame('A', $next->requestedZone);
        self::assertSame('REJECT', $next->assignedZone);
        self::assertSame('2026-12-07', $next->processedFrom);
        self::assertSame('2026-12-08', $next->processedTo);
        self::assertSame(25, $next->limit);
        self::assertSame(75, $next->offset);
        self::assertSame(50, $query->offset);
    }

    public function testHasFiltersIncludesDates(): void
    {
        self::assertFalse((new InventoryHistoryQuery())->hasFilters());
        self::assertTrue(
            (new InventoryHistoryQuery(itemId: 'ITEM-001'))->hasFilters(),
        );
        self::assertTrue(
            (new InventoryHistoryQuery(processedFrom: '2026-12-07'))->hasFilters(),
        );
        self::assertTrue(
            (new InventoryHistoryQuery(processedTo: '2026-12-08'))->hasFilters(),
        );
    }

    public function testEmptyQueryUsesDefaults(): void
    {
        $query = InventoryHistoryQuery::fromArray([]);

        self::assertSame(
            ['limit' => 50, 'offset' => 0],
            $query->toApiQuery(),
        );
    }
}
