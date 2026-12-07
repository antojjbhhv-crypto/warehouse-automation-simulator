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

    public function testInvalidBarcodeKeepsValuesAndFieldError(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            422,
            '{"detail":"Barcode format is invalid",'
            . '"code":"invalid_barcode","field":"barcode"}',
        ));
        $controller = $this->controller($http);

        $result = $controller->submit($this->payload([
            'barcode' => 'SKU-!!!!',
        ]));

        self::assertFalse($result->success);
        self::assertSame('SKU-!!!!', $result->values['barcode']);
        self::assertArrayHasKey('barcode', $result->fieldErrors);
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

    public function testRenderLoadsConfigAndIssuesTokens(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            200,
            '{"valid_zones":["A","B"],"max_queue_size":5,'
            . '"barcode_prefix":"SKU-"}',
        ));
        $controller = $this->controller($http);

        ob_start();
        try {
            $controller->render();
            $html = (string) ob_get_clean();
        } catch (\Throwable $exception) {
            ob_end_clean();

            throw $exception;
        }

        self::assertStringContainsString('Artikel hinzufügen', $html);
        self::assertStringContainsString('value="A"', $html);
        self::assertStringContainsString('value="B"', $html);
        self::assertStringContainsString(
            'name="submission_token" value="' . $this->submissionToken . '"',
            $html,
        );
        self::assertCount(1, $http->requests);
        self::assertSame(
            'http://api.test/api/v1/config',
            $http->requests[0]['url'],
        );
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
}
