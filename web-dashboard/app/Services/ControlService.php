<?php

declare(strict_types=1);

namespace WarehouseDashboard\Services;

use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Http\ApiException;

final class ControlService
{
    private const ACTIONS = [
        'start',
        'stop',
        'step',
        'emergency_stop',
        'reset_fault',
    ];

    private const MAX_REASON_LENGTH = 200;

    public function __construct(private readonly ApiClient $api)
    {
    }

    public function execute(
        string $action,
        ?string $reason,
        bool $confirmed,
    ): ControlResult {
        if (!in_array($action, self::ACTIONS, true)) {
            return ControlResult::failure('Неизвестное действие.');
        }

        if ($action === 'emergency_stop') {
            return $this->emergencyStop($reason, $confirmed);
        }

        return match ($action) {
            'start' => $this->perform(
                'start',
                fn (): array => $this->api->start(),
                'Конвейер запущен.',
            ),
            'stop' => $this->perform(
                'stop',
                fn (): array => $this->api->stop(),
                'Конвейер остановлен.',
            ),
            'step' => $this->perform(
                'step',
                fn (): array => $this->api->step(),
                'Выполнен один цикл обработки.',
            ),
            'reset_fault' => $this->perform(
                'reset_fault',
                fn (): array => $this->api->resetFault(),
                'Авария сброшена.',
            ),
            default => ControlResult::failure('Неизвестное действие.'),
        };
    }

    private function emergencyStop(
        ?string $reason,
        bool $confirmed,
    ): ControlResult {
        if (!$confirmed) {
            return ControlResult::failure(
                'Подтвердите аварийную остановку.',
            );
        }

        $reason = trim((string) $reason);

        if ($reason === '') {
            return ControlResult::failure(
                'Укажите причину аварийной остановки.',
            );
        }
        if (mb_strlen($reason, 'UTF-8') > self::MAX_REASON_LENGTH) {
            return ControlResult::failure(sprintf(
                'Причина не должна превышать %d символов.',
                self::MAX_REASON_LENGTH,
            ));
        }

        return $this->perform(
            'emergency_stop',
            fn (): array => $this->api->emergencyStop($reason),
            'Аварийная остановка активирована.',
        );
    }

    /**
     * @param callable(): array<string, mixed> $operation
     */
    private function perform(
        string $action,
        callable $operation,
        string $successMessage,
    ): ControlResult {
        try {
            $operation();

            return ControlResult::success($successMessage);
        } catch (ApiException $exception) {
            $this->logFailure($action, $exception);

            return ControlResult::failure(
                $this->errorMessage($action, $exception),
            );
        }
    }

    private function errorMessage(
        string $action,
        ApiException $exception,
    ): string {
        if ($exception->isTransportError()) {
            return 'API недоступен. Проверьте, что FastAPI запущен.';
        }

        $status = $exception->getStatusCode();

        if ($action === 'step' && $status === 404) {
            return 'В очереди нет товаров для обработки.';
        }
        if ($action === 'reset_fault' && $status === 409) {
            return 'Сброс аварии недоступен: конвейер не в состоянии аварии.';
        }
        if ($status === 409) {
            return 'Действие недоступно в текущем состоянии конвейера.';
        }
        if ($exception->isClientError()) {
            return 'API отклонил действие (HTTP ' . $status . ').';
        }
        if ($exception->isServerError()) {
            return 'API временно недоступен (HTTP '
                . $status . '). Попробуйте позже.';
        }

        return 'Не удалось выполнить действие.';
    }

    private function logFailure(
        string $action,
        ApiException $exception,
    ): void {
        error_log(sprintf(
            '[warehouse-control] %s failed: HTTP %d: %s',
            $action,
            $exception->getStatusCode(),
            $exception->getMessage(),
        ));
    }
}