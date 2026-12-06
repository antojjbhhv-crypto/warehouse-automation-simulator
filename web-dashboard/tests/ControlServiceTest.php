<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use PHPUnit\Framework\TestCase;
use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Http\ApiException;
use WarehouseDashboard\Http\HttpResponse;
use WarehouseDashboard\Services\ControlService;
use WarehouseDashboard\Tests\Support\FakeHttpClient;

final class ControlServiceTest extends TestCase
{
    public function testStartAndStopCallExpectedEndpoints(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(200, '{}'));
        $http->queueResponse(new HttpResponse(200, '{}'));
        $service = $this->service($http);

        $start = $service->execute('start', null, false);
        $stop = $service->execute('stop', null, false);

        self::assertTrue($start->success);
        self::assertSame('Förderband gestartet.', $start->message);
        self::assertTrue($stop->success);
        self::assertSame('Förderband angehalten.', $stop->message);
        self::assertSame(
            [
                'http://api.test/api/v1/start',
                'http://api.test/api/v1/stop',
            ],
            array_column($http->requests, 'url'),
        );
        self::assertSame(['POST', 'POST'], array_column($http->requests, 'method'));
    }

    public function testStepCallsStepEndpointOnce(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(200, '{}'));
        $service = $this->service($http);

        $result = $service->execute('step', null, false);

        self::assertTrue($result->success);
        self::assertSame('Ein Verarbeitungszyklus wurde ausgeführt.', $result->message);
        self::assertCount(1, $http->requests);
        self::assertSame('POST', $http->requests[0]['method']);
        self::assertSame('http://api.test/api/v1/step', $http->requests[0]['url']);
        self::assertSame('{}', $http->requests[0]['body']);
    }

    public function testEmergencyStopSendsReason(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(200, '{}'));
        $service = $this->service($http);

        $result = $service->execute('emergency_stop', ' Fire ', true);

        self::assertTrue($result->success);
        self::assertSame(
            'Not-Halt ausgelöst.',
            $result->message,
        );
        self::assertSame(
            'http://api.test/api/v1/emergency-stop',
            $http->requests[0]['url'],
        );
        self::assertSame('{"reason":"Fire"}', $http->requests[0]['body']);
    }

    public function testEmergencyStopRequiresConfirmationAndReason(): void
    {
        $http = new FakeHttpClient();
        $service = $this->service($http);

        $unconfirmed = $service->execute('emergency_stop', 'Fire', false);
        $emptyReason = $service->execute('emergency_stop', '   ', true);

        self::assertFalse($unconfirmed->success);
        self::assertSame(
            'Bitte bestätigen Sie den Not-Halt.',
            $unconfirmed->message,
        );
        self::assertFalse($emptyReason->success);
        self::assertSame(
            'Bitte geben Sie einen Grund für den Not-Halt an.',
            $emptyReason->message,
        );
        self::assertCount(0, $http->requests);
    }

    public function testEmergencyStopAccepts200Utf8Characters(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(200, '{}'));
        $service = $this->service($http);

        $result = $service->execute(
            'emergency_stop',
            str_repeat('ä', 200),
            true,
        );

        self::assertTrue($result->success);
        self::assertCount(1, $http->requests);
        self::assertSame(
            'http://api.test/api/v1/emergency-stop',
            $http->requests[0]['url'],
        );
    }

    public function testEmergencyStopRejects201Utf8CharactersWithoutApiCall(): void
    {
        $http = new FakeHttpClient();
        $service = $this->service($http);

        $result = $service->execute(
            'emergency_stop',
            str_repeat('ä', 201),
            true,
        );

        self::assertFalse($result->success);
        self::assertSame(
            'Der Grund darf höchstens 200 Zeichen enthalten.',
            $result->message,
        );
        self::assertCount(0, $http->requests);
    }

    public function testResetFaultCallsExpectedEndpoint(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(200, '{}'));
        $service = $this->service($http);

        $result = $service->execute('reset_fault', null, false);

        self::assertTrue($result->success);
        self::assertSame('Störung zurückgesetzt.', $result->message);
        self::assertSame(
            'http://api.test/api/v1/reset-fault',
            $http->requests[0]['url'],
        );
    }

    public function testUnknownActionIsRejectedWithoutApiCall(): void
    {
        $http = new FakeHttpClient();
        $service = $this->service($http);

        $result = $service->execute('delete_everything', null, false);

        self::assertFalse($result->success);
        self::assertSame('Unbekannte Aktion.', $result->message);
        self::assertCount(0, $http->requests);
    }

    public function testApiErrorIsSafe(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            500,
            '{"detail":"secret internal database error"}',
        ));
        $service = $this->service($http);

        $result = $service->execute('start', null, false);

        self::assertFalse($result->success);
        self::assertStringContainsString('HTTP 500', $result->message);
        self::assertStringNotContainsString(
            'secret internal',
            $result->message,
        );
        self::assertStringNotContainsString('database', $result->message);
    }

    public function testStepWithoutItemsUsesSafeMessage(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            404,
            '{"detail":"No items in queue"}',
        ));
        $service = $this->service($http);

        $result = $service->execute('step', null, false);

        self::assertFalse($result->success);
        self::assertSame(
            'Keine Artikel in der Warteschlange.',
            $result->message,
        );
        self::assertStringNotContainsString(
            'No items in queue',
            $result->message,
        );
    }

    public function testResetFaultConflictUsesSafeMessage(): void
    {
        $http = new FakeHttpClient();
        $http->queueResponse(new HttpResponse(
            409,
            '{"detail":"Conveyor is not in a fault state"}',
        ));
        $service = $this->service($http);

        $result = $service->execute('reset_fault', null, false);

        self::assertFalse($result->success);
        self::assertSame(
            'Störung kann nicht zurückgesetzt werden: Das Förderband ist nicht im Störungszustand.',
            $result->message,
        );
        self::assertStringNotContainsString(
            'not in a fault state',
            $result->message,
        );
    }

    public function testTransportErrorUsesSafeMessage(): void
    {
        $http = new FakeHttpClient();
        $http->queueException(new ApiException(
            'API request failed: connection refused',
        ));
        $service = $this->service($http);

        $result = $service->execute('start', null, false);

        self::assertFalse($result->success);
        self::assertSame(
            'API nicht erreichbar. Prüfen Sie, ob FastAPI läuft.',
            $result->message,
        );
        self::assertStringNotContainsString(
            'connection refused',
            $result->message,
        );
    }

    private function service(FakeHttpClient $http): ControlService
    {
        return new ControlService(new ApiClient('http://api.test', $http));
    }
}