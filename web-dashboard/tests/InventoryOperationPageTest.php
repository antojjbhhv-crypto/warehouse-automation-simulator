<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Services\InventoryOperationPage;

final class InventoryOperationPageTest extends TestCase
{
    public function testBuildsPaginationMetadataFromApiPage(): void
    {
        $page = InventoryOperationPage::fromApi(
            [
                'operations' => [['id' => 1], ['id' => 2]],
                'total' => 5,
                'limit' => 2,
                'offset' => 2,
            ],
            50,
            0,
        );

        self::assertCount(2, $page->operations);
        self::assertSame(5, $page->total);
        self::assertSame(2, $page->limit);
        self::assertSame(2, $page->offset);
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
        $page = InventoryOperationPage::fromApi(
            [
                'operations' => [],
                'total' => 0,
                'limit' => 50,
                'offset' => 0,
            ],
            50,
            0,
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
