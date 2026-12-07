<?php

declare(strict_types=1);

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

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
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

function warehouse_render_fatal_error(Throwable $exception): void
{
    error_log(
        '[warehouse-dashboard] '
        . $exception::class
        . ': '
        . $exception->getMessage(),
    );

    http_response_code(500);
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
