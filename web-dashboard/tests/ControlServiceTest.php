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
        self::assertSame('Конвейер запущен.', $start->message);
        self::assertTrue($stop->success);
        self::assertSame('Конвейер остановлен.', $stop->message);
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
        self::assertSame('Выполнен один цикл обработки.', $result->message);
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
            'Аварийная остановка активирована.',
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
            'Подтвердите аварийную остановку.',
            $unconfirmed->message,
        );
        self::assertFalse($emptyReason->success);
        self::assertSame(
            'Укажите причину аварийной остановки.',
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
            str_repeat('Ж', 200),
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
            str_repeat('Ж', 201),
            true,
        );

        self::assertFalse($result->success);
        self::assertSame(
            'Причина не должна превышать 200 символов.',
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
        self::assertSame('Авария сброшена.', $result->message);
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
        self::assertSame('Неизвестное действие.', $result->message);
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
            'В очереди нет товаров для обработки.',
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
            'Сброс аварии недоступен: конвейер не в состоянии аварии.',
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
            'API недоступен. Проверьте, что FastAPI запущен.',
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