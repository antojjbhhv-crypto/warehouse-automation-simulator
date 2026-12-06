<?php

declare(strict_types=1);

use WarehouseDashboard\Http\ApiClient;
use WarehouseDashboard\Http\ApiException;

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    http_response_code(500);
    echo 'Composer dependencies are not installed. Run: composer install';
    exit;
}
require $autoload;

function e(mixed $value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8',
    );
}

function formatJson(mixed $value): string
{
    $json = json_encode(
        $value,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
    );

    return e($json === false ? '' : $json);
}

$baseUrl = getenv('WAREHOUSE_API_BASE_URL') ?: 'http://127.0.0.1:8000';
$connectTimeout = (int) (getenv('WAREHOUSE_API_CONNECT_TIMEOUT_MS') ?: 2000);
$timeout = (int) (getenv('WAREHOUSE_API_TIMEOUT_MS') ?: 5000);

$health = null;
$config = null;
$status = null;
$events = [];
$error = null;
$errorStatus = null;

try {
    $api = new ApiClient($baseUrl, null, $connectTimeout, $timeout);
    $health = $api->health();
    $config = $api->config();
    $status = $api->status();
    $events = $api->events(limit: 10);
} catch (ApiException $exception) {
    http_response_code($exception->isTransportError() ? 503 : 502);
    $error = $exception->getErrorDetail() ?? $exception->getMessage();
    $errorStatus = $exception->getStatusCode();
} catch (Throwable) {
    http_response_code(500);
    $error = 'Unexpected dashboard error';
}

$zones = is_array($config['valid_zones'] ?? null)
    ? array_map('strval', $config['valid_zones'])
    : [];
$pending = is_array($status['pending_item_ids'] ?? null)
    ? array_map('strval', $status['pending_item_ids'])
    : [];

?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Warehouse Automation Dashboard</title>
    <link rel="stylesheet" href="assets/css/dashboard.css">
</head>
<body>
<header class="topbar">
    <div>
        <p class="eyebrow">Warehouse Automation Simulator</p>
        <h1>Operator Dashboard</h1>
    </div>
    <span class="badge <?= $health !== null ? 'badge-ok' : 'badge-error' ?>">
        API: <?= $health !== null ? 'online' : 'offline' ?>
    </span>
</header>

<main>
    <p class="api-url">API endpoint: <code><?= e($baseUrl) ?></code></p>

    <?php if ($error !== null): ?>
        <section class="alert" role="alert">
            <h2>API недоступен</h2>
            <p><?= e($error) ?></p>
            <?php if ($errorStatus !== null && $errorStatus > 0): ?>
                <p class="muted">HTTP <?= e((string) $errorStatus) ?></p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($health !== null): ?>
        <section class="cards">
            <article class="card">
                <h2>Health</h2>
                <dl>
                    <dt>Статус</dt>
                    <dd><?= e($health['status'] ?? '—') ?></dd>
                    <dt>Сервис</dt>
                    <dd><?= e($health['service'] ?? '—') ?></dd>
                    <dt>Версия</dt>
                    <dd><?= e($health['version'] ?? '—') ?></dd>
                </dl>
            </article>

            <article class="card">
                <h2>Configuration</h2>
                <dl>
                    <dt>Зоны</dt>
                    <dd><?= e($zones === [] ? '—' : implode(', ', $zones)) ?></dd>
                    <dt>Вместимость очереди</dt>
                    <dd><?= e($config['max_queue_size'] ?? '—') ?></dd>
                    <dt>Префикс штрихкода</dt>
                    <dd><?= e($config['barcode_prefix'] ?? '—') ?></dd>
                </dl>
            </article>

            <article class="card">
                <h2>Conveyor</h2>
                <dl>
                    <dt>Состояние</dt>
                    <dd><?= e($status['conveyor_state'] ?? '—') ?></dd>
                    <dt>Tick</dt>
                    <dd><?= e($status['tick'] ?? '—') ?></dd>
                    <dt>Очередь</dt>
                    <dd><?= e($status['queue_size'] ?? '—') ?></dd>
                    <dt>Обработано</dt>
                    <dd><?= e($status['processed_items'] ?? '—') ?></dd>
                </dl>
                <?php if ($pending !== []): ?>
                    <p class="muted">В очереди: <?= e(implode(', ', $pending)) ?></p>
                <?php endif; ?>
            </article>
        </section>

        <section class="panel">
            <h2>Последние события</h2>
            <?php if ($events === []): ?>
                <p class="muted">Событий пока нет.</p>
            <?php else: ?>
                <table>
                    <thead>
                    <tr>
                        <th>#</th>
                        <th>Tick</th>
                        <th>Тип</th>
                        <th>Сообщение</th>
                        <th>Товар</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($events as $event): ?>
                        <?php if (!is_array($event)) {
                            continue;
                        } ?>
                        <tr>
                            <td><?= e($event['sequence'] ?? '—') ?></td>
                            <td><?= e($event['tick'] ?? '—') ?></td>
                            <td><code><?= e($event['event_type'] ?? '—') ?></code></td>
                            <td><?= e($event['message'] ?? '—') ?></td>
                            <td><?= e($event['item_id'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="panel muted">
        <p>
            Это read-only диагностическая страница этапа 4.1.
            Команды управления и CSRF-защищённые формы будут добавлены на следующем подэтапе.
        </p>
    </section>
</main>
</body>
</html>