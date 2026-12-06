<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Controllers\ControlController;
use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Http\HttpResponse;
use WarehouseDashboard\Services\ControlService;
use WarehouseDashboard\Support\CsrfToken;
use WarehouseDashboard\Support\SubmissionToken;
use WarehouseDashboard\Tests\Support\FakeHttpClient;

final class ControlControllerTest extends TestCase
{
    private CsrfToken $csrf;
    private string $csrfToken;
    private SubmissionToken $submission;
    private string $submissionToken;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->csrf = new CsrfToken();
        $this->csrfToken = $this->csrf->get();
        $this->submission = new SubmissionToken();
        $this->submissionToken = $this->submission->issue();
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testValidTokenDelegatesStart(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(200, '{}'));

        $result = $this->controller($http)->handle(
            'start',
            null,
            false,
            $this->csrfToken,
            $this->submissionToken,
        );

        self::assertTrue($result->success);
        self::assertSame('Förderband gestartet.', $result->message);
        self::assertCount(1, $http->requests);
        self::assertSame(
            'http://api.test/api/v1/start',
            $http->requests[0]['url'],
        );
    }

    public function testMissingCsrfTokenIsRejectedWithoutApiCall(): void
    {
        $http = new FakeHttpClient();

        $result = $this->controller($http)->handle(
            'start',
            null,
            false,
            null,
            $this->submissionToken,
        );

        self::assertFalse($result->success);
        self::assertSame(
            'Sitzung abgelaufen. Aktualisieren Sie die Seite und wiederholen Sie die Aktion.',
            $result->message,
        );
        self::assertCount(0, $http->requests);
        self::assertTrue($this->submission->consume($this->submissionToken));
    }

    public function testWrongCsrfTokenIsRejectedWithoutApiCall(): void
    {
        $http = new FakeHttpClient();

        $result = $this->controller($http)->handle(
            'start',
            null,
            false,
            'wrong-token',
            $this->submissionToken,
        );

        self::assertFalse($result->success);
        self::assertCount(0, $http->requests);
    }

    public function testMissingSubmissionTokenIsRejectedWithoutApiCall(): void
    {
        $http = new FakeHttpClient();

        $result = $this->controller($http)->handle(
            'start',
            null,
            false,
            $this->csrfToken,
            null,
        );

        self::assertFalse($result->success);
        self::assertSame(
            'Das Formular ist abgelaufen oder der Befehl wurde bereits gesendet. '
            . 'Aktualisieren Sie die Seite und wiederholen Sie den Befehl.',
            $result->message,
        );
        self::assertCount(0, $http->requests);
    }

    public function testReusedSubmissionTokenDoesNotCallApiAgain(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(200, '{}'));
        $controller = $this->controller($http);

        $first = $controller->handle(
            'start',
            null,
            false,
            $this->csrfToken,
            $this->submissionToken,
        );
        $second = $controller->handle(
            'start',
            null,
            false,
            $this->csrfToken,
            $this->submissionToken,
        );

        self::assertTrue($first->success);
        self::assertFalse($second->success);
        self::assertSame(
            'Das Formular ist abgelaufen oder der Befehl wurde bereits gesendet. '
            . 'Aktualisieren Sie die Seite und wiederholen Sie den Befehl.',
            $second->message,
        );
        self::assertCount(1, $http->requests);
    }

    public function testInvalidActionIsRejectedWithoutApiCall(): void
    {
        $http = new FakeHttpClient();

        $result = $this->controller($http)->handle(
            'delete_everything',
            null,
            false,
            $this->csrfToken,
            $this->submissionToken,
        );

        self::assertFalse($result->success);
        self::assertSame('Unbekannte Aktion.', $result->message);
        self::assertCount(0, $http->requests);
    }

    public function testEmergencyStopPassesReasonAndConfirmation(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(200, '{}'));

        $result = $this->controller($http)->handle(
            'emergency_stop',
            'Fire',
            true,
            $this->csrfToken,
            $this->submissionToken,
        );

        self::assertTrue($result->success);
        self::assertSame(
            'Not-Halt ausgelöst.',
            $result->message,
        );
        self::assertSame(
            '{"reason":"Fire"}',
            $http->requests[0]['body'],
        );
    }

    private function controller(FakeHttpClient $http): ControlController
    {
        return new ControlController(
            new ControlService(new ApiClient('http://api.test', $http)),
            $this->csrf,
            $this->submission,
        );
    }
}