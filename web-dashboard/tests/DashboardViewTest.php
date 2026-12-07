<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Services\DashboardData;
use WarehouseDashboard\Views\DashboardView;

final class DashboardViewTest extends TestCase
{
    public function testRendersOperatorDashboardData(): void
    {
        $data = new DashboardData(
            [
                'status' => 'ok',
                'service' => 'warehouse',
                'version' => '0.3.0',
            ],
            [
                'valid_zones' => ['A', 'B', 'C'],
                'max_queue_size' => 3,
                'barcode_prefix' => 'SKU-',
            ],
            [
                'conveyor_state' => 'running',
                'tick' => 7,
                'queue_size' => 2,
                'pending_item_ids' => ['ITEM-001', 'ITEM-002'],
                'processed_items' => 5,
            ],
            [
                [
                    'sequence' => 1,
                    'tick' => 3,
                    'event_type' => 'item_queued',
                    'message' => 'Item ITEM-001 entered the queue',
                    'item_id' => 'ITEM-001',
                    'details' => ['destination_zone' => 'A'],
                ],
            ],
            [],
            '12:34:56',
        );

        $html = (new DashboardView())->render($data, 'test-token', 'submission-token-456');

        self::assertStringContainsString('API verbunden', $html);
        self::assertStringContainsString('Betriebsbereit', $html);
        self::assertStringContainsString('Läuft', $html);
        self::assertStringContainsString('Takt 7', $html);
        self::assertStringContainsString('ITEM-001', $html);
        self::assertStringContainsString('ITEM-002', $html);
        self::assertStringContainsString('item_queued', $html);
        self::assertStringContainsString('Artikel ITEM-001 in die Warteschlange eingereiht', $html);
        self::assertStringContainsString('A, B, C', $html);
        self::assertStringContainsString('SKU-', $html);
        self::assertStringContainsString('href="inventory.php"', $html);
        self::assertStringContainsString('12:34:56', $html);
        self::assertStringNotContainsString('Warteschlange ist leer', $html);
        self::assertStringNotContainsString('Noch keine Ereignisse.', $html);
    }

    public function testRendersEmptyQueueAndEmptyEventsState(): void
    {
        $data = new DashboardData(
            ['status' => 'ok', 'service' => 'warehouse', 'version' => '0.3.0'],
            ['valid_zones' => [], 'max_queue_size' => 0, 'barcode_prefix' => ''],
            [
                'conveyor_state' => 'stopped',
                'tick' => 0,
                'queue_size' => 0,
                'pending_item_ids' => [],
                'processed_items' => 0,
            ],
            [],
            [],
            '09:00:00',
        );

        $html = (new DashboardView())->render($data, 'test-token', 'submission-token-456');

        self::assertStringContainsString('Warteschlange ist leer', $html);
        self::assertStringContainsString('Noch keine Ereignisse.', $html);
        self::assertStringContainsString('Angehalten', $html);
        self::assertStringContainsString('API verbunden', $html);
    }

    public function testEscapesHtmlFromApiValuesAndErrors(): void
    {
        $data = new DashboardData(
            [
                'status' => 'ok',
                'service' => '<b>warehouse</b>',
                'version' => '0.3.0',
            ],
            ['valid_zones' => ['A'], 'max_queue_size' => 3, 'barcode_prefix' => ''],
            [
                'conveyor_state' => 'jammed',
                'tick' => 4,
                'queue_size' => 1,
                'pending_item_ids' => ['"><img src=x onerror=alert(1)>'],
                'processed_items' => 1,
            ],
            [
                [
                    'sequence' => 2,
                    'tick' => 4,
                    'event_type' => '"><svg onload=alert(1)>',
                    'message' => '<script>alert("event")</script>',
                    'item_id' => '"><img src=x onerror=alert(1)>',
                    'details' => [],
                ],
            ],
            ['<script>alert("error")</script>'],
            '10:00:00',
        );

        $html = (new DashboardView())->render($data, 'test-token', 'submission-token-456');

        self::assertStringContainsString('Betriebsbereit', $html);
        self::assertStringContainsString('Unbekanntes Ereignis', $html);
        self::assertStringContainsString(
            '&lt;b&gt;warehouse&lt;/b&gt;',
            $html,
        );
        self::assertStringContainsString(
            '&lt;script&gt;alert(&quot;error&quot;)&lt;/script&gt;',
            $html,
        );
        self::assertStringContainsString('&quot;&gt;&lt;img', $html);
        self::assertStringNotContainsString(
            '&lt;script&gt;alert(&quot;event&quot;)&lt;/script&gt;',
            $html,
        );
        self::assertStringNotContainsString(
            '<script>alert("event")</script>',
            $html,
        );
        self::assertStringNotContainsString('<b>warehouse</b>', $html);
        self::assertStringNotContainsString(
            '<script>alert("error")</script>',
            $html,
        );
        self::assertStringNotContainsString('"><img', $html);
        self::assertStringNotContainsString('"><svg', $html);
    }

    public function testTranslatesItemAddedEventMessage(): void
    {
        $data = new DashboardData(
            ['status' => 'ok', 'service' => 'warehouse', 'version' => '0.3.0'],
            ['valid_zones' => ['A'], 'max_queue_size' => 3, 'barcode_prefix' => 'SKU-'],
            [
                'conveyor_state' => 'running',
                'tick' => 1,
                'queue_size' => 0,
                'pending_item_ids' => [],
                'processed_items' => 0,
            ],
            [
                [
                    'sequence' => 1,
                    'tick' => 1,
                    'event_type' => 'item_added',
                    'message' => 'Item added',
                    'item_id' => 'ITEM-001',
                    'details' => [],
                ],
            ],
            [],
            '10:00:00',
        );

        $html = (new DashboardView())->render($data, 'test-token', 'submission-token-456');

        self::assertStringContainsString('item_added', $html);
        self::assertStringContainsString('Artikel wurde hinzugefügt', $html);
        self::assertStringNotContainsString('Item added', $html);
    }

    public function testTranslatesUnknownHealthStatus(): void
    {
        $data = new DashboardData(
            ['status' => 'unknown', 'service' => 'warehouse', 'version' => '0.3.0'],
            ['valid_zones' => [], 'max_queue_size' => 0, 'barcode_prefix' => ''],
            [
                'conveyor_state' => 'stopped',
                'tick' => 0,
                'queue_size' => 0,
                'pending_item_ids' => [],
                'processed_items' => 0,
            ],
            [],
            [],
            '09:00:00',
        );

        $html = (new DashboardView())->render($data, 'test-token', 'submission-token-456');

        self::assertStringContainsString('Nicht verfügbar', $html);
    }

    public function testTranslatesUnknownFutureHealthStatus(): void
    {
        $data = new DashboardData(
            ['status' => 'degraded', 'service' => 'warehouse', 'version' => '0.3.0'],
            ['valid_zones' => [], 'max_queue_size' => 0, 'barcode_prefix' => ''],
            [
                'conveyor_state' => 'stopped',
                'tick' => 0,
                'queue_size' => 0,
                'pending_item_ids' => [],
                'processed_items' => 0,
            ],
            [],
            [],
            '09:00:00',
        );

        $html = (new DashboardView())->render($data, 'test-token', 'submission-token-456');

        self::assertStringContainsString('Unbekannter Status', $html);
    }

    public function testShowsEventsLoadErrorWhenEventsAreNull(): void
    {
        $data = new DashboardData(
            ['status' => 'ok', 'service' => 'warehouse', 'version' => '0.3.0'],
            ['valid_zones' => ['A'], 'max_queue_size' => 5, 'barcode_prefix' => 'SKU-'],
            [
                'conveyor_state' => 'running',
                'tick' => 1,
                'queue_size' => 0,
                'pending_item_ids' => [],
                'processed_items' => 0,
            ],
            null,
            ['Ereignisse: API hat einen Serverfehler zurückgegeben (HTTP 503).'],
            '12:00:00',
        );

        $html = (new DashboardView())->render($data, 'test-token', 'submission-token-456');

        self::assertStringContainsString('Ereignisse konnten nicht geladen werden.', $html);
        self::assertStringContainsString('empty-error', $html);
        self::assertStringNotContainsString('Noch keine Ereignisse.', $html);
    }

    public function testUnknownStatusDoesNotReportNoFault(): void
    {
        $data = new DashboardData(
            ['status' => 'ok', 'service' => 'warehouse', 'version' => '0.3.0'],
            ['valid_zones' => ['A'], 'max_queue_size' => 5, 'barcode_prefix' => 'SKU-'],
            null,
            [],
            ['Status: API hat einen Serverfehler zurückgegeben (HTTP 500).'],
            '13:00:00',
        );

        $html = (new DashboardView())->render($data, 'test-token', 'submission-token-456');

        self::assertStringContainsString('Unbekannt', $html);
        self::assertStringContainsString('metric-unknown', $html);
        self::assertStringNotContainsString('metric-alert', $html);
        self::assertStringNotContainsString('<strong>Keine</strong>', $html);
    }

    public function testFaultStateShowsAlert(): void
    {
        $data = new DashboardData(
            ['status' => 'ok', 'service' => 'warehouse', 'version' => '0.3.0'],
            ['valid_zones' => ['A'], 'max_queue_size' => 5, 'barcode_prefix' => 'SKU-'],
            [
                'conveyor_state' => 'emergency_stop',
                'tick' => 2,
                'queue_size' => 0,
                'pending_item_ids' => [],
                'processed_items' => 1,
            ],
            [],
            [],
            '14:00:00',
        );

        $html = (new DashboardView())->render($data, 'test-token', 'submission-token-456');

        self::assertStringContainsString('Not-Halt', $html);
        self::assertStringContainsString('metric-alert', $html);
        self::assertStringNotContainsString('metric-unknown', $html);
    }

    public function testRendersControlFormsWithCsrfToken(): void
    {
        $data = new DashboardData(
            ['status' => 'ok', 'service' => 'warehouse', 'version' => '0.3.0'],
            ['valid_zones' => ['A'], 'max_queue_size' => 5, 'barcode_prefix' => 'SKU-'],
            [
                'conveyor_state' => 'running',
                'tick' => 0,
                'queue_size' => 0,
                'pending_item_ids' => [],
                'processed_items' => 0,
            ],
            [],
            [],
            '15:00:00',
        );

        $html = (new DashboardView())->render(
            $data,
            'csrf-token-123',
            'submission-token-456',
        );

        self::assertSame(5, substr_count($html, 'name="csrf_token"'));
        self::assertSame(5, substr_count($html, 'name="submission_token"'));
        self::assertSame(5, substr_count($html, 'method="post"'));
        self::assertStringContainsString(
            'value="csrf-token-123"',
            $html,
        );
        self::assertStringContainsString(
            'value="submission-token-456"',
            $html,
        );

        foreach (
            ['start', 'stop', 'step', 'reset_fault', 'emergency_stop']
            as $action
        ) {
            self::assertStringContainsString(
                'name="action" value="' . $action . '"',
                $html,
            );
        }

        self::assertStringContainsString('name="reason"', $html);
        self::assertStringContainsString('maxlength="200"', $html);
        self::assertStringContainsString('name="confirm"', $html);
    }

    public function testRendersFlashMessagesSafely(): void
    {
        $data = new DashboardData(
            ['status' => 'ok', 'service' => 'warehouse', 'version' => '0.3.0'],
            ['valid_zones' => ['A'], 'max_queue_size' => 5, 'barcode_prefix' => 'SKU-'],
            [
                'conveyor_state' => 'running',
                'tick' => 0,
                'queue_size' => 0,
                'pending_item_ids' => [],
                'processed_items' => 0,
            ],
            [],
            [],
            '15:00:00',
        );

        $success = (new DashboardView())->render(
            $data,
            'test-token',
            'submission-token-456',
            ['type' => 'success', 'message' => 'Förderband gestartet.'],
        );

        self::assertStringContainsString('alert-success', $success);
        self::assertStringContainsString('role="status"', $success);
        self::assertStringContainsString('Förderband gestartet.', $success);

        $error = (new DashboardView())->render(
            $data,
            'test-token',
            'submission-token-456',
            ['type' => 'error', 'message' => '<script>alert(1)</script>'],
        );

        self::assertStringContainsString('role="alert"', $error);
        self::assertStringNotContainsString(
            '<script>alert(1)</script>',
            $error,
        );
        self::assertStringContainsString(
            '&lt;script&gt;alert(1)&lt;/script&gt;',
            $error,
        );
    }

    public function testRendersOfflineStateWithoutFatalError(): void
    {
        $data = new DashboardData(
            null,
            null,
            null,
            null,
            ['API-Prüfung: API nicht erreichbar. Prüfen Sie, ob FastAPI läuft.'],
            '11:11:11',
        );

        $html = (new DashboardView())->render($data, 'test-token', 'submission-token-456');

        self::assertStringContainsString('API nicht erreichbar', $html);
        self::assertStringContainsString(
            'API-Prüfung: API nicht erreichbar',
            $html,
        );
        self::assertStringContainsString('Unbekannt', $html);
        self::assertStringContainsString('metric-unknown', $html);
        self::assertStringContainsString('Ereignisse konnten nicht geladen werden.', $html);
        self::assertStringContainsString('empty-error', $html);
        self::assertStringNotContainsString('Noch keine Ereignisse.', $html);
        self::assertStringNotContainsString('Fatal error', $html);
        self::assertStringNotContainsString('Stack trace', $html);
    }
}