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
                    'event_type' => 'item_added',
                    'message' => 'Item added',
                    'item_id' => 'ITEM-001',
                    'details' => [],
                ],
            ],
            [],
            '12:34:56',
        );

        $html = (new DashboardView())->render($data);

        self::assertStringContainsString('API Connected', $html);
        self::assertStringContainsString('Running', $html);
        self::assertStringContainsString('Tick 7', $html);
        self::assertStringContainsString('ITEM-001', $html);
        self::assertStringContainsString('ITEM-002', $html);
        self::assertStringContainsString('item_added', $html);
        self::assertStringContainsString('Item added', $html);
        self::assertStringContainsString('A, B, C', $html);
        self::assertStringContainsString('SKU-', $html);
        self::assertStringContainsString('12:34:56', $html);
        self::assertStringNotContainsString('Очередь пуста', $html);
        self::assertStringNotContainsString('Событий пока нет.', $html);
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

        $html = (new DashboardView())->render($data);

        self::assertStringContainsString('Очередь пуста', $html);
        self::assertStringContainsString('Событий пока нет.', $html);
        self::assertStringContainsString('Stopped', $html);
        self::assertStringContainsString('API Connected', $html);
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

        $html = (new DashboardView())->render($data);

        self::assertStringContainsString(
            '&lt;script&gt;alert(&quot;event&quot;)&lt;/script&gt;',
            $html,
        );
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
            ['События: API вернул ошибку сервера (HTTP 503).'],
            '12:00:00',
        );

        $html = (new DashboardView())->render($data);

        self::assertStringContainsString('Не удалось загрузить события.', $html);
        self::assertStringContainsString('empty-error', $html);
        self::assertStringNotContainsString('Событий пока нет.', $html);
    }

    public function testUnknownStatusDoesNotReportNoFault(): void
    {
        $data = new DashboardData(
            ['status' => 'ok', 'service' => 'warehouse', 'version' => '0.3.0'],
            ['valid_zones' => ['A'], 'max_queue_size' => 5, 'barcode_prefix' => 'SKU-'],
            null,
            [],
            ['Состояние: API вернул ошибку сервера (HTTP 500).'],
            '13:00:00',
        );

        $html = (new DashboardView())->render($data);

        self::assertStringContainsString('Неизвестно', $html);
        self::assertStringContainsString('metric-unknown', $html);
        self::assertStringNotContainsString('metric-alert', $html);
        self::assertStringNotContainsString('<strong>Нет</strong>', $html);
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

        $html = (new DashboardView())->render($data);

        self::assertStringContainsString('Авария', $html);
        self::assertStringContainsString('metric-alert', $html);
        self::assertStringNotContainsString('metric-unknown', $html);
    }

    public function testRendersOfflineStateWithoutFatalError(): void
    {
        $data = new DashboardData(
            null,
            null,
            null,
            null,
            ['Проверка API: API недоступен. Проверьте, что FastAPI запущен.'],
            '11:11:11',
        );

        $html = (new DashboardView())->render($data);

        self::assertStringContainsString('API Offline', $html);
        self::assertStringContainsString(
            'Проверка API: API недоступен',
            $html,
        );
        self::assertStringContainsString('Unknown', $html);
        self::assertStringContainsString('Неизвестно', $html);
        self::assertStringContainsString('metric-unknown', $html);
        self::assertStringContainsString('Не удалось загрузить события.', $html);
        self::assertStringContainsString('empty-error', $html);
        self::assertStringNotContainsString('Событий пока нет.', $html);
        self::assertStringNotContainsString('Fatal error', $html);
        self::assertStringNotContainsString('Stack trace', $html);
    }
}