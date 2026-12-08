<?php

declare(strict_types=1);

namespace WarehouseDashboard\Tests;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class BootstrapLoggingTest extends TestCase
{
    private ?string $projectRoot = null;

    /** @var resource|null */
    private $serverProcess = null;

    private int $port = 0;

    protected function tearDown(): void
    {
        $this->stopServer();

        if ($this->projectRoot !== null) {
            $this->removeDirectory($this->projectRoot);
            $this->projectRoot = null;
        }
    }

    public function testNormalRequestCreatesOneHttpRequestRecord(): void
    {
        $logFile = $this->startProject('index.php');

        [, $headers] = $this->request('/index.php');

        self::assertSame(200, $this->statusCode($headers));

        $records = $this->records($logFile);

        self::assertCount(1, $records);
        self::assertSame('http_request', $records[0]['event']);
        self::assertSame('INFO', $records[0]['level']);
        self::assertSame(200, $records[0]['status']);
    }

    public function testPostRedirectKeepsStatus303AndInfoLevel(): void
    {
        $logFile = $this->startProject(
            'index.php',
            "header('Location: /after-post', true, 303);\nexit;",
        );

        [, $headers] = $this->request('/index.php', 'POST');

        self::assertSame(303, $this->statusCode($headers));

        $records = $this->records($logFile);

        self::assertCount(1, $records);
        self::assertSame('INFO', $records[0]['level']);
        self::assertSame(303, $records[0]['status']);
        self::assertSame('POST', $records[0]['method']);
    }

    public function testUnsupportedMethodKeepsStatus405AndWarningLevel(): void
    {
        $logFile = $this->startProject('index.php');

        [, $headers] = $this->request('/index.php', 'PUT');

        self::assertSame(405, $this->statusCode($headers));

        $records = $this->records($logFile);

        self::assertCount(1, $records);
        self::assertSame('WARNING', $records[0]['level']);
        self::assertSame(405, $records[0]['status']);
        self::assertSame('OTHER', $records[0]['method']);
    }

    public function testApplicationErrorKeepsStatus500AndErrorLevel(): void
    {
        $logFile = $this->startProject('index.php', $this->fatalBody());

        [, $headers] = $this->request('/index.php');

        self::assertSame(500, $this->statusCode($headers));

        $records = $this->records($logFile);
        $httpRequest = $this->findEvent($records, 'http_request');

        self::assertNotNull($httpRequest);
        self::assertSame('ERROR', $httpRequest['level']);
        self::assertSame(500, $httpRequest['status']);
    }

    public function testUnhandledErrorAndHttpRequestShareTheSameRequestId(): void
    {
        $logFile = $this->startProject('index.php', $this->fatalBody());

        $this->request('/index.php');

        $records = $this->records($logFile);
        $unhandled = $this->findEvent($records, 'unhandled_error');
        $httpRequest = $this->findEvent($records, 'http_request');

        self::assertNotNull($unhandled);
        self::assertNotNull($httpRequest);
        self::assertSame($unhandled['request_id'], $httpRequest['request_id']);
        self::assertSame('unhandled_error', $unhandled['error_code']);
    }

    public function testRequestIdHasThirtyTwoLowercaseHexCharacters(): void
    {
        $logFile = $this->startProject('index.php');

        $this->request('/index.php');

        $requestId = $this->records($logFile)[0]['request_id'];

        self::assertIsString($requestId);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $requestId);
    }

    public function testMissingComposerProducesOneErrorRecord(): void
    {
        $logFile = $this->startProject(
            'index.php',
            '',
            withComposer: false,
        );

        [$body, $headers] = $this->request('/index.php');

        self::assertSame(500, $this->statusCode($headers));
        self::assertIsString($body);
        self::assertStringContainsString('Composer-Abhängigkeiten', $body);

        $records = $this->records($logFile);

        self::assertCount(1, $records);
        self::assertSame('http_request', $records[0]['event']);
        self::assertSame(500, $records[0]['status']);
        self::assertSame('ERROR', $records[0]['level']);
    }

    public function testMissingComposerUsesRequestIdFromResponseHeader(): void
    {
        $logFile = $this->startProject(
            'index.php',
            '',
            withComposer: false,
        );

        [, $headers] = $this->request('/index.php');

        $headerId = $this->headerValue($headers, 'X-Request-ID');
        self::assertNotNull($headerId);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $headerId);

        $records = $this->records($logFile);

        self::assertCount(1, $records);
        self::assertSame($headerId, $records[0]['request_id']);
    }

    public function testIndexPathIsMappedSafely(): void
    {
        $logFile = $this->startProject('index.php');

        $this->request('/index.php');

        self::assertSame('/index.php', $this->records($logFile)[0]['path']);
    }

    public function testInventoryPathIsMappedSafely(): void
    {
        $logFile = $this->startProject('inventory.php');

        $this->request('/inventory.php');

        self::assertSame('/inventory.php', $this->records($logFile)[0]['path']);
    }

    public function testUnknownScriptPathIsMappedToUnknown(): void
    {
        $logFile = $this->startProject('probe.php');

        $this->request('/probe.php');

        self::assertSame('/unknown', $this->records($logFile)[0]['path']);
    }

    public function testRequestUriAndQueryStringNeverReachTheLog(): void
    {
        $logFile = $this->startProject('index.php');

        $this->request('/index.php?secret=SECRET-QUERY-42&q=1');

        $payload = (string) file_get_contents($logFile);

        self::assertStringNotContainsString('SECRET-QUERY-42', $payload);
        self::assertStringNotContainsString('?', $payload);
        self::assertSame('/index.php', $this->records($logFile)[0]['path']);
    }

    public function testHttpRequestIsNotDuplicated(): void
    {
        $logFile = $this->startProject('index.php');

        $this->request('/index.php');

        self::assertCount(1, $this->records($logFile));
    }

    public function testSuccessfulRequestProducesNoPhysicalRecordAtErrorThreshold(): void
    {
        $logFile = $this->startProject(
            'index.php',
            '',
            logLevel: 'ERROR',
        );

        [, $headers] = $this->request('/index.php');

        self::assertSame(200, $this->statusCode($headers));
        self::assertSame([], $this->records($logFile));
    }

    public function testError500PassesErrorThresholdAndIsWritten(): void
    {
        $logFile = $this->startProject(
            'index.php',
            $this->fatalBody(),
            logLevel: 'ERROR',
        );

        $this->request('/index.php');

        $records = $this->records($logFile);
        $httpRequest = $this->findEvent($records, 'http_request');
        $unhandled = $this->findEvent($records, 'unhandled_error');

        self::assertCount(2, $records);
        self::assertNotNull($httpRequest);
        self::assertNotNull($unhandled);
        self::assertSame('ERROR', $httpRequest['level']);
        self::assertSame(500, $httpRequest['status']);
    }

    private function fatalBody(): string
    {
        return <<<'PHP'
warehouse_render_fatal_error(
    new RuntimeException('SECRET-EXCEPTION-TEXT-42'),
    $logger,
    $requestId,
    $requestMethod,
    $requestPath,
);
PHP;
    }

    private function startProject(
        string $scriptName,
        string $bodyAfterBootstrap = '',
        bool $withComposer = true,
        ?string $logLevel = null,
    ): string {
        $base = dirname(__DIR__);
        $root = $this->tempBase()
            . DIRECTORY_SEPARATOR
            . 'warehouse-bootstrap-'
            . bin2hex(random_bytes(8));
        $this->projectRoot = $root;

        mkdir($root . '/app/Support', 0777, true);
        mkdir($root . '/public', 0777, true);
        mkdir($root . '/sessions', 0777, true);

        copy(
            $base . '/app/Support/Logger.php',
            $root . '/app/Support/Logger.php',
        );
        copy(
            $base . '/app/Support/RequestId.php',
            $root . '/app/Support/RequestId.php',
        );
        copy(
            $base . '/public/bootstrap.php',
            $root . '/public/bootstrap.php',
        );

        if ($withComposer) {
            mkdir($root . '/vendor', 0777, true);
            file_put_contents($root . '/vendor/autoload.php', "<?php\n");
        }

        $entrypoint = "<?php\n\ndeclare(strict_types=1);\n\n";
        $entrypoint .= $logLevel === null
            ? "putenv('LOG_LEVEL');\n"
            : "putenv('LOG_LEVEL=" . $logLevel . "');\n";
        $entrypoint .= "require __DIR__ . '/bootstrap.php';\n\n";
        $entrypoint .= $bodyAfterBootstrap . "\n";
        file_put_contents($root . '/public/' . $scriptName, $entrypoint);

        $logFile = $root . '/php-error.log';
        file_put_contents($logFile, '');

        $this->port = $this->freePort();
        $command = [
            PHP_BINARY,
            '-d',
            'error_log=' . $logFile,
            '-d',
            'session.save_path=' . $root . '/sessions',
            '-S',
            '127.0.0.1:' . $this->port,
            '-t',
            $root . '/public',
        ];
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $root . '/server-stdout.log', 'a'],
            2 => ['file', $root . '/server-stderr.log', 'a'],
        ];
        $pipes = [];
        $process = proc_open($command, $descriptors, $pipes, $root);

        self::assertIsResource($process, 'Unable to start PHP built-in server');
        $this->serverProcess = $process;

        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }

        $this->waitForServer($root);

        return $logFile;
    }

    private function waitForServer(string $root): void
    {
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $connection = @fsockopen(
                '127.0.0.1',
                $this->port,
                $errorCode,
                $errorMessage,
                0.05,
            );

            if (is_resource($connection)) {
                fclose($connection);

                return;
            }

            usleep(20000);
        }

        $stderr = is_file($root . '/server-stderr.log')
            ? (string) file_get_contents($root . '/server-stderr.log')
            : '';

        self::fail('PHP built-in server did not start: ' . $stderr);
    }

    private function freePort(): int
    {
        $socket = stream_socket_server(
            'tcp://127.0.0.1:0',
            $errorCode,
            $errorMessage,
        );

        self::assertNotFalse($socket, $errorMessage);
        $name = stream_socket_get_name($socket, false);
        fclose($socket);
        self::assertIsString($name);

        return (int) substr($name, strrpos($name, ':') + 1);
    }

    /**
     * @return array{0: string|false, 1: list<string>}
     */
    private function request(string $path, string $method = 'GET'): array
    {
        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'ignore_errors' => true,
                'follow_location' => 0,
                'timeout' => 5,
                'header' => "Connection: close\r\n",
            ],
        ]);

        $body = @file_get_contents(
            'http://127.0.0.1:' . $this->port . $path,
            false,
            $context,
        );
        $headers = $http_response_header ?? [];

        return [$body, array_values($headers)];
    }

    /**
     * @param list<string> $headers
     */
    private function statusCode(array $headers): int
    {
        foreach ($headers as $header) {
            if (preg_match('#\AHTTP/\d\.\d\s+(\d{3})#', $header, $matches) === 1) {
                return (int) $matches[1];
            }
        }

        return 0;
    }

    /**
     * @param list<string> $headers
     */
    private function headerValue(array $headers, string $name): ?string
    {
        foreach ($headers as $header) {
            if (stripos($header, $name . ':') === 0) {
                return trim(substr($header, strlen($name) + 1));
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function records(string $logFile): array
    {
        if (!is_file($logFile)) {
            return [];
        }

        $lines = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if (!is_array($lines)) {
            return [];
        }

        $records = [];

        foreach ($lines as $line) {
            $jsonStart = strpos($line, '{');

            if ($jsonStart === false) {
                continue;
            }

            $decoded = json_decode(substr($line, $jsonStart), true);

            if (is_array($decoded) && ($decoded['service'] ?? null) === 'dashboard') {
                $records[] = $decoded;
            }
        }

        return $records;
    }

    /**
     * @param list<array<string, mixed>> $records
     * @return array<string, mixed>|null
     */
    private function findEvent(array $records, string $event): ?array
    {
        foreach ($records as $record) {
            if (($record['event'] ?? null) === $event) {
                return $record;
            }
        }

        return null;
    }

    private function tempBase(): string
    {
        $systemRoot = getenv('SystemRoot');
        $candidate = is_string($systemRoot) && $systemRoot !== ''
            ? $systemRoot . DIRECTORY_SEPARATOR . 'Temp'
            : null;

        if ($candidate !== null && is_dir($candidate)) {
            return $candidate;
        }

        return sys_get_temp_dir();
    }

    private function stopServer(): void
    {
        if (is_resource($this->serverProcess)) {
            proc_terminate($this->serverProcess);
            proc_close($this->serverProcess);
            $this->serverProcess = null;
            usleep(100000);
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(
                $directory,
                FilesystemIterator::SKIP_DOTS,
            ),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }

        @rmdir($directory);
    }
}
