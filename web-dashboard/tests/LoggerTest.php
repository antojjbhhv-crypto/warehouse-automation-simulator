<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use WarehouseDashboard\Support\Logger;

final class LoggerTest extends TestCase
{
    /** @var list<string> */
    private array $lines = [];

    private string|false $previousLogLevel = false;

    protected function setUp(): void
    {
        $this->previousLogLevel = getenv('LOG_LEVEL');
        putenv('LOG_LEVEL');
        $this->lines = [];
    }

    protected function tearDown(): void
    {
        if ($this->previousLogLevel === false) {
            putenv('LOG_LEVEL');
        } else {
            putenv('LOG_LEVEL=' . $this->previousLogLevel);
        }
    }

    public function testRecordIsValidJsonAndDecodesBack(): void
    {
        $this->logger()->info('http_request', [
            'request_id' => 'abc-123',
            'method' => 'GET',
            'path' => '/index.php',
            'status' => 200,
            'duration_ms' => 12,
        ]);

        self::assertCount(1, $this->lines);
        $record = $this->decode();

        self::assertSame('http_request', $record['event']);
        self::assertSame('abc-123', $record['request_id']);
        self::assertSame(200, $record['status']);
    }

    public function testAllFifteenRequiredFieldsArePresent(): void
    {
        $this->logger()->info('http_request');

        self::assertSame(
            [
                'ts',
                'level',
                'service',
                'event',
                'request_id',
                'method',
                'path',
                'status',
                'duration_ms',
                'item_id',
                'operation_id',
                'error_code',
                'detail',
                'assigned_zone',
                'state',
            ],
            array_keys($this->decode()),
        );
    }

    public function testServiceIsAlwaysDashboardAndCannotBeOverridden(): void
    {
        $this->logger()->info('http_request', [
            'service' => 'other-service',
            'level' => 'ERROR',
            'ts' => '1970-01-01T00:00:00.000Z',
        ]);

        $record = $this->decode();

        self::assertSame('dashboard', $record['service']);
        self::assertSame('INFO', $record['level']);
        self::assertNotSame('1970-01-01T00:00:00.000Z', $record['ts']);
    }

    public function testMissingContextFieldsAreNull(): void
    {
        $this->logger()->info('http_request');
        $record = $this->decode();

        foreach (
            [
                'request_id',
                'method',
                'path',
                'status',
                'duration_ms',
                'item_id',
                'operation_id',
                'error_code',
                'detail',
                'assigned_zone',
                'state',
            ] as $field
        ) {
            self::assertArrayHasKey($field, $record);
            self::assertNull($record[$field], $field);
        }
    }

    public function testContextValueTypesAreEnforced(): void
    {
        $this->logger()->info('item_sorted', [
            'status' => '200',
            'duration_ms' => '1.5',
            'operation_id' => 42,
            'item_id' => 123,
            'detail' => null,
        ]);

        $record = $this->decode();

        self::assertNull($record['status']);
        self::assertNull($record['duration_ms']);
        self::assertSame(42, $record['operation_id']);
        self::assertNull($record['item_id']);
        self::assertNull($record['detail']);
    }

    public function testTimestampIsUtcIso8601WithMillisecondsAndZ(): void
    {
        $this->logger()->info('http_request');
        $timestamp = $this->decode()['ts'];

        self::assertIsString($timestamp);
        self::assertMatchesRegularExpression(
            '/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z\z/',
            $timestamp,
        );

        $parsed = DateTimeImmutable::createFromFormat(
            'Y-m-d\TH:i:s.v\Z',
            $timestamp,
            new DateTimeZone('UTC'),
        );

        self::assertInstanceOf(DateTimeImmutable::class, $parsed);
        self::assertSame('UTC', $parsed->getTimezone()->getName());
    }

    public function testAllFourLevelsAreSupported(): void
    {
        $logger = $this->logger('DEBUG');

        $logger->debug('debug_event');
        $logger->info('info_event');
        $logger->warning('warning_event');
        $logger->error('error_event');

        self::assertSame(
            ['DEBUG', 'INFO', 'WARNING', 'ERROR'],
            array_map(
                fn (int $index): string => (string) $this->decode($index)['level'],
                [0, 1, 2, 3],
            ),
        );
    }

    public function testDefaultLogLevelIsInfo(): void
    {
        $logger = $this->logger(null);

        $logger->debug('debug_event');
        $logger->info('info_event');

        self::assertCount(1, $this->lines);
        self::assertSame('info_event', $this->decode()['event']);
    }

    public function testDebugIsSuppressedAtInfo(): void
    {
        $this->logger('INFO')->debug('debug_event');

        self::assertSame([], $this->lines);
    }

    public function testInfoPassesAtInfo(): void
    {
        $this->logger('INFO')->info('info_event');

        self::assertCount(1, $this->lines);
        self::assertSame('info_event', $this->decode()['event']);
    }

    public function testWarningAndErrorPassAtInfo(): void
    {
        $logger = $this->logger('INFO');

        $logger->warning('warning_event');
        $logger->error('error_event');

        self::assertCount(2, $this->lines);
        self::assertSame('warning_event', $this->decode(0)['event']);
        self::assertSame('error_event', $this->decode(1)['event']);
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function thresholdProvider(): array
    {
        return [
            'DEBUG' => ['DEBUG', ['debug_event', 'info_event', 'warning_event', 'error_event']],
            'INFO' => ['INFO', ['info_event', 'warning_event', 'error_event']],
            'WARNING' => ['WARNING', ['warning_event', 'error_event']],
            'ERROR' => ['ERROR', ['error_event']],
        ];
    }

    /**
     * @param list<string> $expectedEvents
     */
    #[DataProvider('thresholdProvider')]
    public function testFilteringAtEveryThreshold(
        string $threshold,
        array $expectedEvents,
    ): void {
        $logger = $this->logger($threshold);

        $logger->debug('debug_event');
        $logger->info('info_event');
        $logger->warning('warning_event');
        $logger->error('error_event');

        self::assertSame(
            $expectedEvents,
            array_map(
                fn (int $index): string => (string) $this->decode($index)['event'],
                array_keys($this->lines),
            ),
        );
    }

    public function testInvalidLogLevelFallsBackToInfo(): void
    {
        putenv('LOG_LEVEL=verbose');

        $logger = $this->logger(null);
        $logger->debug('debug_event');
        $logger->info('info_event');

        self::assertCount(1, $this->lines);
        self::assertSame('info_event', $this->decode()['event']);
    }

    public function testLogLevelIsCaseSensitive(): void
    {
        putenv('LOG_LEVEL=debug');

        $logger = $this->logger(null);
        $logger->debug('debug_event');

        self::assertSame([], $this->lines);
    }

    public function testSuppressedEventIsNotSerializedAndNotWritten(): void
    {
        $logger = $this->logger('ERROR');

        $logger->info('info_event', [
            'detail' => 'must not reach the writer',
        ]);

        self::assertSame([], $this->lines);
    }

    public function testAllEventsUseTheSameFixedSchema(): void
    {
        $logger = $this->logger('DEBUG');

        $logger->debug('debug_event');
        $logger->info('info_event');
        $logger->warning('warning_event');
        $logger->error('error_event');

        $keys = array_keys($this->decode(0));

        for ($index = 1; $index < 4; $index++) {
            self::assertSame($keys, array_keys($this->decode($index)));
        }
    }

    public function testArbitraryContextKeysAreNotSerialized(): void
    {
        $this->logger()->info('http_request', [
            'password' => 'secret-password',
            'token' => 'secret-token',
            'detail' => 'safe text',
        ]);

        $record = $this->decode();

        self::assertArrayNotHasKey('password', $record);
        self::assertArrayNotHasKey('token', $record);
        self::assertSame('safe text', $record['detail']);
    }

    public function testUnicodeStringsAreHandledCorrectly(): void
    {
        $this->logger()->info('grüße_ereignis', [
            'detail' => 'Überprüfung bestanden ✓',
        ]);

        $record = $this->decode();

        self::assertSame('grüße_ereignis', $record['event']);
        self::assertSame('Überprüfung bestanden ✓', $record['detail']);
    }

    public function testInvalidUtf8IsReplacedSafely(): void
    {
        $this->logger()->info('http_request', [
            'detail' => "bad-\xB1\x31-value",
        ]);

        self::assertCount(1, $this->lines);
        $detail = $this->decode()['detail'];

        self::assertIsString($detail);
        self::assertStringContainsString("\u{FFFD}", $detail);
    }

    public function testNewlinesInsideValuesDoNotCreateExtraLogLines(): void
    {
        $this->logger()->info('http_request', [
            'detail' => "line1\nline2\r\nline3",
        ]);

        self::assertCount(1, $this->lines);
        self::assertStringNotContainsString("\n", $this->lines[0]);
        self::assertStringNotContainsString("\r", $this->lines[0]);
        self::assertSame(
            "line1\nline2\r\nline3",
            $this->decode()['detail'],
        );
    }

    public function testExceptionTextIsNeverSerialized(): void
    {
        $this->logger()->error('http_request', [
            'detail' => new RuntimeException('SECRET-TOKEN-42'),
            'exception' => new RuntimeException('SECRET-TOKEN-42'),
            'message' => 'SECRET-TOKEN-42',
        ]);

        self::assertCount(1, $this->lines);
        self::assertStringNotContainsString('SECRET-TOKEN-42', $this->lines[0]);
        self::assertNull($this->decode()['detail']);
    }

    private function logger(?string $level = 'DEBUG'): Logger
    {
        return new Logger($level, function (string $line): void {
            $this->lines[] = $line;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(int $index = 0): array
    {
        self::assertArrayHasKey($index, $this->lines);
        $decoded = json_decode(
            $this->lines[$index],
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        self::assertIsArray($decoded);

        return $decoded;
    }
}
