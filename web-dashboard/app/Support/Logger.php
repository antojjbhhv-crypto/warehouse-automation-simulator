<?php

declare(strict_types=1);

namespace WarehouseDashboard\Support;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use JsonException;

/**
 * Structured JSON logger for the PHP dashboard.
 *
 * Every record contains the same 15 fields; values that are not applicable
 * are written as null. Records are filtered by LOG_LEVEL before they are
 * serialized, so a suppressed event is never encoded nor handed to the writer.
 */
final class Logger
{
    private const DEBUG = 10;
    private const INFO = 20;
    private const WARNING = 30;
    private const ERROR = 40;

    /** @var array<string, int> */
    private const LEVELS = [
        'DEBUG' => self::DEBUG,
        'INFO' => self::INFO,
        'WARNING' => self::WARNING,
        'ERROR' => self::ERROR,
    ];

    private const SERVICE = 'dashboard';

    private readonly int $threshold;

    private readonly Closure $writer;

    /**
     * @param string|null $level Explicit log level; when null, the LOG_LEVEL
     *                           environment variable is used (default INFO).
     * @param callable(string): void|null $writer Physical writer; defaults to
     *                                            error_log() in production.
     */
    public function __construct(?string $level = null, ?callable $writer = null)
    {
        $configured = $level ?? self::environmentLevel();
        $this->threshold = self::LEVELS[$configured] ?? self::INFO;
        $this->writer = $writer !== null
            ? Closure::fromCallable($writer)
            : static function (string $line): void {
                error_log($line);
            };
    }

    /**
     * @param array<string, mixed> $context
     */
    public function debug(string $event, array $context = []): void
    {
        $this->log('DEBUG', $event, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(string $event, array $context = []): void
    {
        $this->log('INFO', $event, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $event, array $context = []): void
    {
        $this->log('WARNING', $event, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $event, array $context = []): void
    {
        $this->log('ERROR', $event, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function log(string $level, string $event, array $context = []): void
    {
        $priority = self::LEVELS[$level] ?? null;

        if ($priority === null) {
            throw new InvalidArgumentException('Unknown log level');
        }

        if ($priority < $this->threshold) {
            return;
        }

        try {
            $line = json_encode(
                $this->payload($level, $event, $context),
                JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_INVALID_UTF8_SUBSTITUTE
                | JSON_THROW_ON_ERROR,
            );
        } catch (JsonException) {
            // Fail closed: never fall back to raw user content or secrets.
            return;
        }

        ($this->writer)($line);
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, string|int|null>
     */
    private function payload(string $level, string $event, array $context): array
    {
        $payload = [
            'ts' => $this->timestamp(),
            'level' => $level,
            'service' => self::SERVICE,
            'event' => $event,
        ];

        $payload['request_id'] = self::stringValue($context, 'request_id');
        $payload['method'] = self::stringValue($context, 'method');
        $payload['path'] = self::stringValue($context, 'path');
        $payload['status'] = self::integerValue($context, 'status');
        $payload['duration_ms'] = self::integerValue($context, 'duration_ms');
        $payload['item_id'] = self::stringValue($context, 'item_id');
        $payload['operation_id'] = self::integerValue($context, 'operation_id');
        $payload['error_code'] = self::stringValue($context, 'error_code');
        $payload['detail'] = self::stringValue($context, 'detail');
        $payload['assigned_zone'] = self::stringValue($context, 'assigned_zone');
        $payload['state'] = self::stringValue($context, 'state');

        return $payload;
    }

    private function timestamp(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->format('Y-m-d\TH:i:s.v\Z');
    }

    /**
     * @param array<string, mixed> $context
     */
    private static function stringValue(array $context, string $key): ?string
    {
        $value = $context[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * @param array<string, mixed> $context
     */
    private static function integerValue(array $context, string $key): ?int
    {
        $value = $context[$key] ?? null;

        return is_int($value) ? $value : null;
    }

    private static function environmentLevel(): ?string
    {
        $value = getenv('LOG_LEVEL');

        if (!is_string($value) || $value === '') {
            return null;
        }

        return $value;
    }
}
