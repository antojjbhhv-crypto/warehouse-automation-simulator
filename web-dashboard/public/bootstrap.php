<?php

declare(strict_types=1);

use WarehouseDashboard\Support\Logger;
use WarehouseDashboard\Support\RequestId;

require_once dirname(__DIR__) . '/app/Support/RequestId.php';
require_once dirname(__DIR__) . '/app/Support/Logger.php';

function warehouse_request_method(?string $method): string
{
    $normalized = is_string($method) ? strtoupper($method) : '';

    return match ($normalized) {
        'GET' => 'GET',
        'HEAD' => 'HEAD',
        'POST' => 'POST',
        default => 'OTHER',
    };
}

function warehouse_request_path(?string $scriptName): string
{
    $basename = is_string($scriptName) ? basename($scriptName) : '';

    return match ($basename) {
        'index.php' => '/index.php',
        'inventory.php' => '/inventory.php',
        default => '/unknown',
    };
}

function warehouse_render_fatal_error(
    Throwable $exception,
    Logger $logger,
    RequestId $requestId,
    string $method,
    string $path,
): void {
    // The exception object is intentionally not logged: no message, class,
    // traceback or response body may reach the log.
    http_response_code(500);

    $logger->error('unhandled_error', [
        'request_id' => $requestId->value(),
        'method' => $method,
        'path' => $path,
        'error_code' => 'unhandled_error',
        'detail' => 'Unhandled application error',
    ]);

    ?>
    <!doctype html>
    <html lang="de">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Warehouse Operations — Vorübergehender Fehler</title>
        <link rel="stylesheet" href="assets/css/dashboard.css">
    </head>
    <body>
    <main>
        <section class="alert" role="alert">
            <h2>Anwendung vorübergehend nicht verfügbar</h2>
            <p>
                Prüfen Sie die Einstellungen von <code>WAREHOUSE_API_BASE_URL</code> und
                versuchen Sie es erneut.
            </p>
        </section>
    </main>
    </body>
    </html>
    <?php
}

$requestStartedAt = hrtime(true);
$requestId = new RequestId();
$logger = new Logger();
$requestMethod = warehouse_request_method($_SERVER['REQUEST_METHOD'] ?? null);
$requestPath = warehouse_request_path($_SERVER['SCRIPT_NAME'] ?? null);

header('X-Request-ID: ' . $requestId->value());

$requestLogged = false;

register_shutdown_function(
    static function () use (
        $requestStartedAt,
        $requestId,
        $logger,
        $requestMethod,
        $requestPath,
        &$requestLogged,
    ): void {
        if ($requestLogged) {
            return;
        }

        $requestLogged = true;

        $status = http_response_code();

        if (!is_int($status)) {
            $status = 200;
        }

        $level = 'INFO';

        if ($status >= 500) {
            $level = 'ERROR';
        } elseif ($status >= 400) {
            $level = 'WARNING';
        }

        $logger->log($level, 'http_request', [
            'request_id' => $requestId->value(),
            'method' => $requestMethod,
            'path' => $requestPath,
            'status' => $status,
            'duration_ms' => intdiv(hrtime(true) - $requestStartedAt, 1_000_000),
        ]);
    },
);

$autoload = dirname(__DIR__) . '/vendor/autoload.php';

if (!is_file($autoload)) {
    http_response_code(500);
    header('Content-Type: text/html; charset=UTF-8');
    echo 'Composer-Abhängigkeiten sind nicht installiert. Bitte ausführen: composer install';
    exit;
}

require $autoload;

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $secure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    session_set_cookie_params([
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $secure,
    ]);
    session_start();
}

header('Content-Type: text/html; charset=UTF-8');

if (!in_array($requestMethod, ['GET', 'HEAD', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD, POST');
    ?>
    <!doctype html>
    <html lang="de">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Warehouse Operations — Methode nicht unterstützt</title>
    </head>
    <body>
    <main>
        <h1>Methode nicht unterstützt</h1>
        <p>Verfügbar sind GET, HEAD und POST.</p>
    </main>
    </body>
    </html>
    <?php
    exit;
}

$baseUrl = getenv('WAREHOUSE_API_BASE_URL') ?: 'http://127.0.0.1:8000';
$connectTimeout = (int) (getenv('WAREHOUSE_API_CONNECT_TIMEOUT_MS') ?: 2000);
$timeout = (int) (getenv('WAREHOUSE_API_TIMEOUT_MS') ?: 5000);
