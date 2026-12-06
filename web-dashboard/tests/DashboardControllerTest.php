<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Controllers\DashboardController;
use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Http\HttpResponse;
use WarehouseDashboard\Services\DashboardService;
use WarehouseDashboard\Support\CsrfToken;
use WarehouseDashboard\Support\Flash;
use WarehouseDashboard\Support\SubmissionToken;
use WarehouseDashboard\Tests\Support\FakeHttpClient;
use WarehouseDashboard\Views\DashboardView;

final class DashboardControllerTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testHandlePassesIssuedSubmissionTokenToView(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '{"status":"ok","service":"warehouse","version":"0.3.0"}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"valid_zones":["A"],"max_queue_size":5,"barcode_prefix":"SKU-"}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"conveyor_state":"running","tick":1,"queue_size":0,'
            . '"pending_item_ids":[],"processed_items":0}',
        ));
        $http->queueResponse(new HttpResponse(200, '[]'));

        $submission = new SubmissionToken();
        $flash = new Flash();
        $flash->set('success', 'Förderband gestartet.');

        $controller = new DashboardController(
            new DashboardService(new ApiClient('http://api.test', $http)),
            new DashboardView(),
            new CsrfToken(),
            $submission,
            $flash,
        );

        ob_start();
        try {
            $controller->handle();
            $html = (string) ob_get_clean();
        } catch (\Throwable $exception) {
            ob_end_clean();

            throw $exception;
        }

        self::assertSame(5, substr_count($html, 'name="submission_token"'));
        self::assertStringContainsString('Förderband gestartet.', $html);
        self::assertMatchesRegularExpression(
            '/name="submission_token" value="([a-f0-9]{64})"/',
            $html,
        );

        preg_match(
            '/name="submission_token" value="([a-f0-9]{64})"/',
            $html,
            $matches,
        );

        self::assertTrue($submission->consume($matches[1]));
    }
}