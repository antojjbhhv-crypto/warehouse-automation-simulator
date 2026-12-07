<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Services\InventoryPage;
use WarehouseDashboard\Services\InventoryQuery;

final class InventoryPageTest extends TestCase
{
    public function testBuildsPaginationMetadataFromApiPage(): void
    {
        $query = InventoryQuery::fromArray(['limit' => '2', 'offset' => '2']);
        $page = InventoryPage::fromApi(
            [
                'items' => [['item_id' => 'ITEM-003'], ['item_id' => 'ITEM-004']],
                'total' => 5,
                'limit' => 2,
                'offset' => 2,
            ],
            $query,
        );

        self::assertSame(5, $page->total);
        self::assertSame(2, $page->limit);
        self::assertSame(2, $page->offset);
        self::assertCount(2, $page->items);
        self::assertSame(2, $page->pageNumber());
        self::assertSame(3, $page->totalPages());
        self::assertTrue($page->hasPrevious());
        self::assertTrue($page->hasNext());
        self::assertSame(0, $page->previousOffset());
        self::assertSame(4, $page->nextOffset());
        self::assertSame(3, $page->rangeStart());
        self::assertSame(4, $page->rangeEnd());
    }

    public function testBuildsEmptyPageMetadata(): void
    {
        $page = InventoryPage::fromApi(
            [
                'items' => [],
                'total' => 0,
                'limit' => 50,
                'offset' => 0,
            ],
            new InventoryQuery(),
        );

        self::assertSame(0, $page->total);
        self::assertSame(1, $page->pageNumber());
        self::assertSame(1, $page->totalPages());
        self::assertFalse($page->hasPrevious());
        self::assertFalse($page->hasNext());
        self::assertSame(0, $page->rangeStart());
        self::assertSame(0, $page->rangeEnd());
    }
}
