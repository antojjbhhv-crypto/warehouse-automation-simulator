<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Controllers\InventoryController;
use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Http\HttpResponse;
use WarehouseDashboard\Services\InventoryService;
use WarehouseDashboard\Support\CsrfToken;
use WarehouseDashboard\Support\Flash;
use WarehouseDashboard\Support\FormState;
use WarehouseDashboard\Support\SubmissionToken;
use WarehouseDashboard\Tests\Support\FakeHttpClient;
use WarehouseDashboard\Views\InventoryView;

final class InventoryControllerTest extends TestCase
{
    private CsrfToken $csrf;
    private string $csrfToken;
    private SubmissionToken $submission;
    private string $submissionToken;
    private FormState $formState;
    private Flash $flash;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->csrf = new CsrfToken();
        $this->csrfToken = $this->csrf->get();
        $this->submission = new SubmissionToken();
        $this->submissionToken = $this->submission->issue();
        $this->formState = new FormState();
        $this->flash = new Flash();
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testValidSubmissionCallsApiAndReturnsSuccess(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(201, '{"item_id":"ITEM-001"}'));
        $controller = $this->controller($http);

        $result = $controller->submit($this->payload());

        self::assertTrue($result->success);
        self::assertSame('Artikel wurde hinzugefügt.', $result->message);
        self::assertSame('ITEM-001', $result->values['item_id']);
        self::assertCount(1, $http->requests);
        self::assertSame(
            'http://api.test/api/v1/items',
            $http->requests[0]['url'],
        );
    }

    public function testMissingCsrfDoesNotCallApiOrConsumeSubmissionToken(): void
    {
        $http = new FakeHttpClient();
        $controller = $this->controller($http);

        $result = $controller->submit($this->payload(['csrf_token' => null]));

        self::assertFalse($result->success);
        self::assertSame(
            'Sitzung abgelaufen. Aktualisieren Sie die Seite und wiederholen Sie die Aktion.',
            $result->message,
        );
        self::assertCount(0, $http->requests);
        self::assertTrue($this->submission->consume($this->submissionToken));
        self::assertSame('ITEM-001', $result->values['item_id']);
    }

    public function testReusedSubmissionTokenDoesNotCallApiAgain(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(201, '{"item_id":"ITEM-001"}'));
        $controller = $this->controller($http);

        $first = $controller->submit($this->payload());
        $second = $controller->submit($this->payload());

        self::assertTrue($first->success);
        self::assertFalse($second->success);
        self::assertStringContainsString(
            'bereits gesendet',
            $second->message,
        );
        self::assertCount(1, $http->requests);
    }

    public function testInvalidBarcodeIsAcceptedForProcessing(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            201,
            '{"item_id":"ITEM-001","barcode":"SKU-!!!!",'
            . '"requested_zone":"A","status":"waiting","assigned_zone":null}',
        ));
        $controller = $this->controller($http);

        $result = $controller->submit($this->payload([
            'barcode' => 'SKU-!!!!',
        ]));

        self::assertTrue($result->success);
        self::assertSame('Artikel wurde hinzugefügt.', $result->message);
        self::assertSame('SKU-!!!!', $result->values['barcode']);
        self::assertSame([], $result->fieldErrors);
    }

    public function testQueueCapacityReturnsGeneralError(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            409,
            '{"detail":"Queue capacity exceeded",'
            . '"code":"queue_capacity_exceeded"}',
        ));
        $controller = $this->controller($http);

        $result = $controller->submit($this->payload());

        self::assertFalse($result->success);
        self::assertStringContainsString('Warteschlange', $result->message);
        self::assertSame([], $result->fieldErrors);
    }

    public function testRenderLoadsConfigAndListAndIssuesTokens(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '{"valid_zones":["A","B"],"max_queue_size":5,'
            . '"barcode_prefix":"SKU-"}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"items":[],"total":0,"limit":50,"offset":0}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"operations":[],"total":0,"limit":50,"offset":0}',
        ));
        $controller = $this->controller($http);

        $html = $this->renderHtml($controller);

        self::assertStringContainsString('Artikel hinzufügen', $html);
        self::assertStringContainsString('Artikelbestand', $html);
        self::assertStringContainsString('Noch keine Artikel vorhanden.', $html);
        self::assertStringContainsString('Sortierhistorie', $html);
        self::assertStringContainsString(
            'Noch keine Sortieroperationen vorhanden.',
            $html,
        );
        self::assertStringContainsString('value="A"', $html);
        self::assertStringContainsString('value="B"', $html);
        self::assertStringContainsString(
            'name="submission_token" value="' . $this->submissionToken . '"',
            $html,
        );
        self::assertCount(3, $http->requests);
        self::assertSame(
            'http://api.test/api/v1/config',
            $http->requests[0]['url'],
        );
        self::assertSame(
            'http://api.test/api/v1/items?limit=50&offset=0',
            $http->requests[1]['url'],
        );
        self::assertSame(
            'http://api.test/api/v1/sorting-operations?limit=50&offset=0',
            $http->requests[2]['url'],
        );
    }

    public function testRenderPassesFiltersToItemsRequest(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '{"valid_zones":["A"],"max_queue_size":5,'
            . '"barcode_prefix":"SKU-"}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"items":[],"total":0,"limit":50,"offset":50}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"operations":[],"total":0,"limit":50,"offset":0}',
        ));
        $controller = $this->controller($http);

        $html = $this->renderHtml($controller, [
            'q' => 'ITEM',
            'status' => 'waiting',
            'requested_zone' => 'A',
            'assigned_zone' => 'REJECT',
            'offset' => '50',
        ]);

        self::assertStringContainsString('value="ITEM"', $html);
        self::assertSame(
            'http://api.test/api/v1/items'
            . '?q=ITEM&status=waiting&requested_zone=A'
            . '&assigned_zone=REJECT&limit=50&offset=50',
            $http->requests[1]['url'],
        );
        self::assertCount(3, $http->requests);
        self::assertSame(
            'http://api.test/api/v1/sorting-operations?limit=50&offset=0',
            $http->requests[2]['url'],
        );
    }

    public function testRenderShowsListErrorWithoutHidingAddForm(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '{"valid_zones":["A"],"max_queue_size":5,'
            . '"barcode_prefix":"SKU-"}',
        ));
        $http->queueResponse(new HttpResponse(
            500,
            '{"detail":"secret internal database error",'
            . '"code":"internal_error"}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"operations":[],"total":0,"limit":50,"offset":0}',
        ));
        $controller = $this->controller($http);

        $html = $this->renderHtml($controller);

        self::assertStringContainsString('Artikel hinzufügen', $html);
        self::assertStringContainsString(
            'Artikel konnten nicht geladen werden.',
            $html,
        );
        self::assertStringContainsString('Sortierhistorie', $html);
        self::assertStringNotContainsString('secret internal', $html);
        self::assertCount(3, $http->requests);
    }

    public function testRenderShowsConfigErrorButKeepsList(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            500,
            '{"detail":"config unavailable","code":"internal_error"}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"items":[{"item_id":"ITEM-001","barcode":"SKU-1234",'
            . '"requested_zone":"A","status":"sorted","assigned_zone":"A",'
            . '"created_at":"2026-12-07T10:00:00Z"}],'
            . '"total":1,"limit":50,"offset":0}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"operations":[],"total":0,"limit":50,"offset":0}',
        ));
        $controller = $this->controller($http);

        $html = $this->renderHtml($controller);

        self::assertStringContainsString(
            'Konfiguration konnte nicht geladen werden.',
            $html,
        );
        self::assertStringContainsString('ITEM-001', $html);
        self::assertStringContainsString('Sortiert', $html);
        self::assertStringContainsString('Sortierhistorie', $html);
        self::assertCount(3, $http->requests);
    }

    public function testRenderShowsHistoryErrorWithoutHidingContent(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '{"valid_zones":["A"],"max_queue_size":5,'
            . '"barcode_prefix":"SKU-"}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"items":[{"item_id":"ITEM-001","barcode":"SKU-1234",'
            . '"requested_zone":"A","status":"sorted","assigned_zone":"A"}],'
            . '"total":1,"limit":50,"offset":0}',
        ));
        $http->queueResponse(new HttpResponse(
            500,
            '{"detail":"secret history error","code":"internal_error"}',
        ));
        $controller = $this->controller($http);

        $html = $this->renderHtml($controller);

        self::assertStringContainsString('Artikel hinzufügen', $html);
        self::assertStringContainsString('ITEM-001', $html);
        self::assertStringContainsString(
            'Sortierhistorie konnte nicht geladen werden.',
            $html,
        );
        self::assertStringNotContainsString('secret history', $html);
        self::assertCount(3, $http->requests);
    }

    public function testRenderShowsHistoryWhenConfigAndListFail(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            500,
            '{"detail":"config unavailable","code":"internal_error"}',
        ));
        $http->queueResponse(new HttpResponse(
            500,
            '{"detail":"list unavailable","code":"internal_error"}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"operations":[{"id":7,"item_id":"ITEM-002",'
            . '"barcode":"SKU-222222","requested_zone":"Z",'
            . '"assigned_zone":"REJECT","result":"rejected",'
            . '"processed_at":"2026-12-07T10:15:00+00:00"}],'
            . '"total":1,"limit":50,"offset":0}',
        ));
        $controller = $this->controller($http);

        $html = $this->renderHtml($controller);

        self::assertStringContainsString(
            'Konfiguration konnte nicht geladen werden.',
            $html,
        );
        self::assertStringContainsString(
            'Artikel konnten nicht geladen werden.',
            $html,
        );
        self::assertStringContainsString('Sortierhistorie', $html);
        self::assertStringContainsString('ITEM-002', $html);
        self::assertStringContainsString('SKU-222222', $html);
        self::assertStringContainsString('Abgewiesen', $html);
        self::assertCount(3, $http->requests);
    }

    public function testRenderPassesHistoryFiltersToHistoryRequest(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '{"valid_zones":["A"],"max_queue_size":5,'
            . '"barcode_prefix":"SKU-"}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"items":[],"total":0,"limit":50,"offset":0}',
        ));
        $http->queueResponse(new HttpResponse(
            200,
            '{"operations":[],"total":0,"limit":25,"offset":50}',
        ));
        $controller = $this->controller($http);

        $html = $this->renderHtml($controller, [
            'q' => 'ITEM',
            'history_item_id' => 'ITEM-001',
            'history_barcode' => 'SKU-100%',
            'history_result' => 'sorted',
            'history_requested_zone' => 'A',
            'history_assigned_zone' => 'REJECT',
            'history_processed_from' => '2026-12-07',
            'history_processed_to' => '2026-12-08',
            'history_limit' => '25',
            'history_offset' => '50',
        ]);

        self::assertStringContainsString('value="ITEM-001"', $html);
        self::assertStringContainsString('value="SKU-100%"', $html);
        self::assertSame(
            'http://api.test/api/v1/items?q=ITEM&limit=50&offset=0',
            $http->requests[1]['url'],
        );

        $historyUrl = $http->requests[2]['url'];
        self::assertStringContainsString('item_id=ITEM-001', $historyUrl);
        self::assertStringContainsString('barcode=SKU-100%25', $historyUrl);
        self::assertStringContainsString('result=sorted', $historyUrl);
        self::assertStringContainsString('requested_zone=A', $historyUrl);
        self::assertStringContainsString('assigned_zone=REJECT', $historyUrl);
        self::assertStringContainsString(
            'processed_from=2026-12-07T00%3A00%3A00%2B00%3A00',
            $historyUrl,
        );
        self::assertStringContainsString(
            'processed_to=2026-12-09T00%3A00%3A00%2B00%3A00',
            $historyUrl,
        );
        self::assertStringContainsString('limit=25', $historyUrl);
        self::assertStringContainsString('offset=50', $historyUrl);
        self::assertCount(3, $http->requests);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'csrf_token' => $this->csrfToken,
            'submission_token' => $this->submissionToken,
            'item_id' => 'ITEM-001',
            'barcode' => 'SKU-123456',
            'destination_zone' => 'A',
        ], $overrides);
    }

    private function controller(FakeHttpClient $http): InventoryController
    {
        return new InventoryController(
            new InventoryService(new ApiClient('http://api.test', $http)),
            new InventoryView(),
            $this->csrf,
            $this->submission,
            $this->flash,
            $this->formState,
        );
    }

    private function renderHtml(
        InventoryController $controller,
        array $query = [],
    ): string {
        ob_start();

        try {
            $controller->render($query);

            return (string) ob_get_clean();
        } catch (\Throwable $exception) {
            ob_end_clean();

            throw $exception;
        }
    }
}
