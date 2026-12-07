<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Services\InventoryQuery;
use WarehouseDashboard\Services\InventoryRedirect;

final class InventoryRedirectTest extends TestCase
{
    public function testSuccessfulSubmissionKeepsFiltersAndLimitButResetsOffset(): void
    {
        $query = InventoryQuery::fromArray([
            'q' => 'ITEM',
            'status' => 'waiting',
            'requested_zone' => 'A',
            'assigned_zone' => 'REJECT',
            'limit' => '25',
            'offset' => '50',
        ]);

        self::assertSame(
            'inventory.php?q=ITEM&status=waiting&requested_zone=A'
            . '&assigned_zone=REJECT&limit=25&offset=0',
            InventoryRedirect::location('inventory.php', $query, true),
        );
    }

    public function testFailedSubmissionKeepsFiltersLimitAndCurrentOffset(): void
    {
        $query = InventoryQuery::fromArray([
            'q' => 'ITEM',
            'status' => 'waiting',
            'limit' => '100',
            'offset' => '200',
        ]);

        self::assertSame(
            'inventory.php?q=ITEM&status=waiting&limit=100&offset=200',
            InventoryRedirect::location('inventory.php', $query, false),
        );
    }

    public function testKeepsScriptPathAndDefaultPagination(): void
    {
        self::assertSame(
            '/warehouse/inventory.php?limit=50&offset=0',
            InventoryRedirect::location(
                '/warehouse/inventory.php',
                InventoryQuery::fromArray([]),
                true,
            ),
        );
    }

    public function testKeepsHistoryParametersForSuccessfulAndFailedSubmission(): void
    {
        $query = InventoryQuery::fromArray([
            'q' => 'ITEM',
            'limit' => '25',
            'offset' => '50',
        ]);
        $history = [
            'history_item_id' => 'ITEM-001',
            'history_limit' => 25,
            'history_offset' => 50,
        ];

        self::assertSame(
            'inventory.php?q=ITEM&limit=25&offset=0'
            . '&history_item_id=ITEM-001&history_limit=25&history_offset=50',
            InventoryRedirect::location('inventory.php', $query, true, $history),
        );
        self::assertSame(
            'inventory.php?q=ITEM&limit=25&offset=50'
            . '&history_item_id=ITEM-001&history_limit=25&history_offset=50',
            InventoryRedirect::location('inventory.php', $query, false, $history),
        );
    }
}
