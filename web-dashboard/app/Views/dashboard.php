<?php

declare(strict_types=1);

use WarehouseDashboard\Support\Html;

/** @var \WarehouseDashboard\Services\DashboardData $data */

$state = 'unknown';
if (is_array($data->status) && isset($data->status['conveyor_state'])) {
    $state = (string) $data->status['conveyor_state'];
}

$stateClass = match ($state) {
    'running' => 'is-running',
    'stopped' => 'is-stopped',
    'jammed' => 'is-jammed',
    'emergency_stop' => 'is-emergency',
    default => 'is-unknown',
};
$stateLabel = match ($state) {
    'running' => 'Running',
    'stopped' => 'Stopped',
    'jammed' => 'Jammed',
    'emergency_stop' => 'Emergency Stop',
    default => 'Unknown',
};

$apiOnline = $data->isApiAvailable();
$apiLabel = $apiOnline ? 'API Connected' : 'API Offline';
$apiClass = $apiOnline ? 'is-online' : 'is-offline';

$healthStatus = is_array($data->health)
    ? (string) ($data->health['status'] ?? 'unknown')
    : 'unavailable';
$serviceName = is_array($data->health)
    ? (string) ($data->health['service'] ?? '—')
    : '—';
$version = is_array($data->health)
    ? (string) ($data->health['version'] ?? '—')
    : '—';

$zones = [];
if (is_array($data->config) && is_array($data->config['valid_zones'] ?? null)) {
    $zones = array_map(
        static fn (mixed $zone): string => (string) $zone,
        $data->config['valid_zones'],
    );
}

$pending = [];
if (is_array($data->status) && is_array($data->status['pending_item_ids'] ?? null)) {
    $pending = array_map(
        static fn (mixed $itemId): string => (string) $itemId,
        $data->status['pending_item_ids'],
    );
}

$queueSize = is_array($data->status)
    ? ($data->status['queue_size'] ?? '—')
    : '—';
$processedItems = is_array($data->status)
    ? ($data->status['processed_items'] ?? '—')
    : '—';
$tick = is_array($data->status) ? ($data->status['tick'] ?? '—') : '—';
$maxQueueSize = is_array($data->config)
    ? ($data->config['max_queue_size'] ?? '—')
    : '—';
$barcodePrefix = is_array($data->config)
    ? ($data->config['barcode_prefix'] ?? '—')
    : '—';

$statusAvailable = is_array($data->status);
$hasFault = in_array($state, ['jammed', 'emergency_stop'], true);
$faultLabel = !$statusAvailable
    ? 'Неизвестно'
    : ($hasFault ? 'Авария' : 'Нет');
$faultClass = !$statusAvailable
    ? 'metric-unknown'
    : ($hasFault ? 'metric-alert' : '');

?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Warehouse Control — Operator Dashboard</title>
    <link rel="stylesheet" href="assets/css/dashboard.css">
</head>
<body>
<header class="topbar">
    <div>
        <p class="eyebrow">Warehouse Automation Simulator</p>
        <h1>Warehouse Control</h1>
        <p class="subtitle">Мониторинг склада по данным FastAPI</p>
    </div>
    <div class="topbar-actions">
        <span class="api-badge <?= $apiClass ?>">
            <span class="dot" aria-hidden="true"></span>
            <?= Html::escape($apiLabel) ?>
        </span>
        <a class="refresh" href="">Обновить</a>
    </div>
</header>

<main>
    <?php if ($data->errors !== []): ?>
        <section class="alert" role="alert">
            <h2>Проблемы с API</h2>
            <ul>
                <?php foreach ($data->errors as $error): ?>
                    <li><?= Html::escape($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <section class="hero <?= $stateClass ?>">
        <div>
            <p class="eyebrow">Conveyor state</p>
            <h2><?= Html::escape($stateLabel) ?></h2>
            <p class="muted">
                Tick <?= Html::escape($tick) ?>
                · Последнее обновление: <?= Html::escape($data->lastUpdated) ?>
            </p>
        </div>
        <span class="state-pill <?= $stateClass ?>"><?= Html::escape($stateLabel) ?></span>
    </section>

    <section class="metrics" aria-label="Ключевые показатели">
        <article class="metric">
            <span class="metric-label">Система</span>
            <strong><?= Html::escape($healthStatus) ?></strong>
            <span class="muted"><?= Html::escape($serviceName) ?></span>
        </article>
        <article class="metric">
            <span class="metric-label">В очереди</span>
            <strong><?= Html::escape($queueSize) ?></strong>
            <span class="muted">
                <?= $pending === [] ? 'Очередь пуста' : Html::escape(implode(', ', $pending)) ?>
            </span>
        </article>
        <article class="metric">
            <span class="metric-label">Обработано</span>
            <strong><?= Html::escape($processedItems) ?></strong>
            <span class="muted">товаров за симуляцию</span>
        </article>
        <article class="metric <?= $faultClass ?>">
            <span class="metric-label">Ошибки</span>
            <strong><?= Html::escape($faultLabel) ?></strong>
            <span class="muted"><?= Html::escape($stateLabel) ?></span>
        </article>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <h2>Конфигурация склада</h2>
            <span class="muted">Версия API: <?= Html::escape($version) ?></span>
        </div>
        <dl class="config-grid">
            <div>
                <dt>Зоны сортировки</dt>
                <dd><?= Html::escape($zones === [] ? '—' : implode(', ', $zones)) ?></dd>
            </div>
            <div>
                <dt>Вместимость очереди</dt>
                <dd><?= Html::escape($maxQueueSize) ?></dd>
            </div>
            <div>
                <dt>Префикс штрихкода</dt>
                <dd><?= Html::escape($barcodePrefix) ?></dd>
            </div>
        </dl>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <h2>Последние события</h2>
            <span class="muted">EventResponse: показан tick, времени в API нет</span>
        </div>

        <?php if ($data->events === null): ?>
            <p class="empty empty-error">Не удалось загрузить события.</p>
        <?php elseif ($data->events === []): ?>
            <p class="empty">Событий пока нет.</p>
        <?php else: ?>
            <div class="table-wrap">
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
                    <?php foreach ($data->events as $event): ?>
                        <?php if (!is_array($event)) {
                            continue;
                        } ?>
                        <tr>
                            <td class="mono"><?= Html::escape($event['sequence'] ?? '—') ?></td>
                            <td class="mono"><?= Html::escape($event['tick'] ?? '—') ?></td>
                            <td><span class="event-type"><?= Html::escape($event['event_type'] ?? '—') ?></span></td>
                            <td><?= Html::escape($event['message'] ?? '—') ?></td>
                            <td class="mono"><?= Html::escape($event['item_id'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <footer class="footer">
        <span>Read-only мониторинг. Управление конвейером и добавление товаров появятся на следующем этапе.</span>
        <span>Обновлено: <?= Html::escape($data->lastUpdated) ?></span>
    </footer>
</main>
</body>
</html>