<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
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
}
