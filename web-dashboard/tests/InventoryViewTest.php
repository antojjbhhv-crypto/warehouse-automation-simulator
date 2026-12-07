<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Services\InventoryOperationPage;
use WarehouseDashboard\Services\InventoryPage;
use WarehouseDashboard\Services\InventoryQuery;
use WarehouseDashboard\Views\InventoryView;

final class InventoryViewTest extends TestCase
{
    public function testRendersFormValuesErrorsAndTokens(): void
    {
        $config = [
            'valid_zones' => ['A', 'B'],
            'max_queue_size' => 5,
            'barcode_prefix' => 'SKU-',
        ];

        $html = (new InventoryView())->render(
            $config,
            'csrf-token',
            'submission-token',
            ['type' => 'success', 'message' => 'Artikel wurde hinzugefügt.'],
            [
                'item_id' => 'ITEM-001',
                'barcode' => 'SKU-1234',
                'destination_zone' => 'B',
            ],
            ['barcode' => 'Barcode ungültig.'],
            'Allgemeiner Fehler.',
        );

        self::assertStringContainsString('Warenbestand', $html);
        self::assertStringContainsString(
            'name="csrf_token" value="csrf-token"',
            $html,
        );
        self::assertStringContainsString(
            'name="submission_token" value="submission-token"',
            $html,
        );
        self::assertStringContainsString(
            'name="action" value="add_item"',
            $html,
        );
        self::assertStringContainsString('value="ITEM-001"', $html);
        self::assertStringContainsString('value="SKU-1234"', $html);
        self::assertMatchesRegularExpression(
            '/<option value="B"\\s+selected>/',
            $html,
        );
        self::assertStringContainsString('id="barcode-error"', $html);
        self::assertStringContainsString('Allgemeiner Fehler.', $html);
        self::assertStringContainsString('alert-success', $html);
        self::assertStringContainsString('Artikel wurde hinzugefügt.', $html);
    }

    public function testEscapesValuesAndFieldErrors(): void
    {
        $config = [
            'valid_zones' => ['A'],
            'max_queue_size' => 5,
            'barcode_prefix' => 'SKU-',
        ];

        $html = (new InventoryView())->render(
            $config,
            'csrf-token',
            'submission-token',
            null,
            [
                'item_id' => '<script>alert(1)</script>',
                'barcode' => '"><img src=x onerror=alert(1)>',
                'destination_zone' => 'A',
            ],
            ['item_id' => '<b>ungültig</b>'],
        );

        self::assertStringContainsString(
            '&lt;script&gt;alert(1)&lt;/script&gt;',
            $html,
        );
        self::assertStringNotContainsString(
            '<script>alert(1)</script>',
            $html,
        );
        self::assertStringContainsString('&lt;b&gt;ungültig&lt;/b&gt;', $html);
        self::assertStringContainsString('&quot;&gt;&lt;img', $html);
        self::assertStringNotContainsString('"><img', $html);
    }

    public function testDisablesFormWhenConfigIsUnavailable(): void
    {
        $html = (new InventoryView())->render(
            null,
            'csrf-token',
            'submission-token',
            null,
            [],
            [],
            null,
            'Konfiguration konnte nicht geladen werden.',
        );

        self::assertStringContainsString('disabled', $html);
        self::assertStringContainsString(
            'Artikel können erst erfasst werden',
            $html,
        );
        self::assertStringContainsString(
            'Konfiguration konnte nicht geladen werden.',
            $html,
        );
        self::assertStringContainsString('API nicht erreichbar', $html);
    }

    public function testRendersFilteredTableAndPagination(): void
    {
        $config = [
            'valid_zones' => ['A'],
            'max_queue_size' => 5,
            'barcode_prefix' => 'SKU-',
        ];
        $query = InventoryQuery::fromArray([
            'q' => 'ITEM',
            'status' => 'sorted',
            'requested_zone' => 'A',
            'assigned_zone' => 'REJECT',
            'limit' => '25',
            'offset' => '25',
        ]);
        $page = new InventoryPage(
            [
                [
                    'item_id' => 'ITEM-003',
                    'barcode' => 'SKU-3333',
                    'requested_zone' => 'Z',
                    'status' => 'rejected',
                    'assigned_zone' => 'REJECT',
                    'queue_sequence' => 26,
                ],
                [
                    'item_id' => 'ITEM-004',
                    'barcode' => 'SKU-4444',
                    'requested_zone' => 'A',
                    'status' => 'waiting',
                    'assigned_zone' => null,
                    'queue_sequence' => 27,
                ],
            ],
            60,
            25,
            25,
        );

        $html = (new InventoryView())->render(
            $config,
            'csrf-token',
            'submission-token',
            null,
            [],
            [],
            null,
            null,
            $page,
            $query,
        );

        self::assertSame(6, substr_count($html, '<th scope="col">'));
        self::assertStringContainsString('Nr.', $html);
        self::assertStringContainsString('Sortierzone', $html);
        self::assertStringNotContainsString('Erstellt', $html);
        self::assertStringContainsString('ITEM-003', $html);
        self::assertStringContainsString('ITEM-004', $html);
        self::assertStringContainsString('Abgewiesen', $html);
        self::assertStringContainsString('Wartend', $html);
        self::assertStringContainsString('REJECT', $html);
        self::assertStringContainsString('<td class="mono">26</td>', $html);
        self::assertStringContainsString('<td class="mono">27</td>', $html);
        self::assertStringContainsString('Seite 2 von 3', $html);
        self::assertStringContainsString('q=ITEM&amp;status=sorted', $html);
        self::assertStringContainsString('offset=0', $html);
        self::assertStringContainsString('offset=50', $html);
        self::assertStringContainsString('limit=25', $html);
    }

    public function testRendersPageSizeOptionsAndKeepsCurrentLimit(): void
    {
        $config = [
            'valid_zones' => ['A'],
            'max_queue_size' => 5,
            'barcode_prefix' => 'SKU-',
        ];
        $query = InventoryQuery::fromArray(['limit' => '100']);

        $html = (new InventoryView())->render(
            $config,
            'csrf-token',
            'submission-token',
            null,
            [],
            [],
            null,
            null,
            new InventoryPage([], 0, 100, 0),
            $query,
        );

        self::assertStringContainsString('name="limit"', $html);
        self::assertStringContainsString('value="25"', $html);
        self::assertStringContainsString('value="50"', $html);
        self::assertStringContainsString('value="100"', $html);
        self::assertMatchesRegularExpression(
            '/<option value="100"\\s+selected>/',
            $html,
        );
        self::assertStringContainsString('name="offset" value="0"', $html);
    }

    public function testRendersEmptyFilteredState(): void
    {
        $config = [
            'valid_zones' => ['A'],
            'max_queue_size' => 5,
            'barcode_prefix' => 'SKU-',
        ];
        $query = InventoryQuery::fromArray(['q' => 'missing']);

        $html = (new InventoryView())->render(
            $config,
            'csrf-token',
            'submission-token',
            null,
            [],
            [],
            null,
            null,
            new InventoryPage([], 0, 50, 0),
            $query,
        );

        self::assertStringContainsString(
            'Keine Artikel für diese Filter gefunden.',
            $html,
        );
        self::assertStringContainsString('Zurücksetzen', $html);
        self::assertStringNotContainsString(
            'Noch keine Artikel vorhanden.',
            $html,
        );
    }

    public function testRendersListErrorSafely(): void
    {
        $config = [
            'valid_zones' => ['A'],
            'max_queue_size' => 5,
            'barcode_prefix' => 'SKU-',
        ];

        $html = (new InventoryView())->render(
            $config,
            'csrf-token',
            'submission-token',
            null,
            [],
            [],
            null,
            null,
            null,
            InventoryQuery::fromArray([]),
            '<script>alert(1)</script>',
        );

        self::assertStringContainsString(
            '&lt;script&gt;alert(1)&lt;/script&gt;',
            $html,
        );
        self::assertStringNotContainsString(
            '<script>alert(1)</script>',
            $html,
        );
    }

    public function testEscapesTableValuesAndFilters(): void
    {
        $config = [
            'valid_zones' => ['A'],
            'max_queue_size' => 5,
            'barcode_prefix' => 'SKU-',
        ];
        $query = InventoryQuery::fromArray([
            'q' => '<script>alert("query")</script>',
        ]);
        $page = new InventoryPage(
            [
                [
                    'item_id' => '<script>alert("item")</script>',
                    'barcode' => '"><img src=x onerror=alert(1)>',
                    'requested_zone' => '<b>A</b>',
                    'status' => 'sorted',
                    'assigned_zone' => '<i>B</i>',
                    'queue_sequence' => 7,
                ],
            ],
            1,
            50,
            0,
        );

        $html = (new InventoryView())->render(
            $config,
            'csrf-token',
            'submission-token',
            null,
            [],
            [],
            null,
            null,
            $page,
            $query,
        );

        self::assertStringNotContainsString(
            '<script>alert("query")</script>',
            $html,
        );
        self::assertStringNotContainsString(
            '<script>alert("item")</script>',
            $html,
        );
        self::assertStringContainsString(
            '&lt;script&gt;alert(&quot;item&quot;)&lt;/script&gt;',
            $html,
        );
        self::assertStringContainsString('&lt;b&gt;A&lt;/b&gt;', $html);
        self::assertStringContainsString('&lt;i&gt;B&lt;/i&gt;', $html);
        self::assertStringContainsString('<td class="mono">7</td>', $html);
        self::assertStringContainsString('&quot;&gt;&lt;img', $html);
        self::assertStringNotContainsString('"><img', $html);
    }

    public function testRendersSortierhistorie(): void
    {
        $config = [
            'valid_zones' => ['A'],
            'max_queue_size' => 5,
            'barcode_prefix' => 'SKU-',
        ];
        $history = new InventoryOperationPage(
            [
                [
                    'item_id' => 'ITEM-003',
                    'barcode' => 'SKU-3333',
                    'requested_zone' => 'Z',
                    'assigned_zone' => 'REJECT',
                    'result' => 'rejected',
                    'processed_at' => '2026-12-07T10:15:00+00:00',
                ],
            ],
            3,
            50,
        );

        $html = (new InventoryView())->render(
            $config,
            'csrf-token',
            'submission-token',
            null,
            [],
            [],
            null,
            null,
            null,
            InventoryQuery::fromArray([]),
            null,
            $history,
        );

        self::assertStringContainsString('Sortierhistorie', $html);
        self::assertSame(6, substr_count($html, '<th scope="col">'));
        self::assertStringNotContainsString('Nr.', $html);
        self::assertStringContainsString('ITEM-003', $html);
        self::assertStringContainsString('SKU-3333', $html);
        self::assertStringContainsString('Abgewiesen', $html);
        self::assertStringContainsString('07.12.2026 10:15:00 +00:00', $html);
        self::assertStringContainsString('von 3 Operationen', $html);
        self::assertStringContainsString('Neueste 50', $html);
    }

    public function testRendersEmptySortierhistorie(): void
    {
        $config = [
            'valid_zones' => ['A'],
            'max_queue_size' => 5,
            'barcode_prefix' => 'SKU-',
        ];

        $html = (new InventoryView())->render(
            $config,
            'csrf-token',
            'submission-token',
            null,
            [],
            [],
            null,
            null,
            null,
            InventoryQuery::fromArray([]),
            null,
            new InventoryOperationPage([], 0, 50),
        );

        self::assertStringContainsString('Sortierhistorie', $html);
        self::assertStringContainsString(
            'Noch keine Sortieroperationen vorhanden.',
            $html,
        );
        self::assertStringNotContainsString(
            'Keine Sortieroperationen auf dieser Seite.',
            $html,
        );
    }

    public function testRendersHistoryErrorSafely(): void
    {
        $config = [
            'valid_zones' => ['A'],
            'max_queue_size' => 5,
            'barcode_prefix' => 'SKU-',
        ];

        $html = (new InventoryView())->render(
            $config,
            'csrf-token',
            'submission-token',
            null,
            [],
            [],
            null,
            null,
            null,
            InventoryQuery::fromArray([]),
            null,
            null,
            '<script>alert(1)</script>',
        );

        self::assertStringContainsString('Sortierhistorie', $html);
        self::assertStringContainsString(
            '&lt;script&gt;alert(1)&lt;/script&gt;',
            $html,
        );
        self::assertStringNotContainsString(
            '<script>alert(1)</script>',
            $html,
        );
    }

    public function testEscapesHistoryValues(): void
    {
        $config = [
            'valid_zones' => ['A'],
            'max_queue_size' => 5,
            'barcode_prefix' => 'SKU-',
        ];
        $history = new InventoryOperationPage(
            [
                [
                    'item_id' => '<script>alert("item")</script>',
                    'barcode' => '"><img src=x onerror=alert(1)>',
                    'requested_zone' => '<b>A</b>',
                    'assigned_zone' => '<i>B</i>',
                    'result' => 'sorted',
                    'processed_at' => '2026-12-07T10:00:00+00:00',
                ],
            ],
            1,
            50,
        );

        $html = (new InventoryView())->render(
            $config,
            'csrf-token',
            'submission-token',
            null,
            [],
            [],
            null,
            null,
            null,
            InventoryQuery::fromArray([]),
            null,
            $history,
        );

        self::assertStringNotContainsString(
            '<script>alert("item")</script>',
            $html,
        );
        self::assertStringContainsString(
            '&lt;script&gt;alert(&quot;item&quot;)&lt;/script&gt;',
            $html,
        );
        self::assertStringContainsString('&lt;b&gt;A&lt;/b&gt;', $html);
        self::assertStringContainsString('&lt;i&gt;B&lt;/i&gt;', $html);
        self::assertStringContainsString('&quot;&gt;&lt;img', $html);
        self::assertStringNotContainsString('"><img', $html);
    }
}
