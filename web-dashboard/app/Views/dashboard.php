<?php

declare(strict_types=1);

use WarehouseDashboard\Support\Html;

/** @var \WarehouseDashboard\Services\DashboardData $data */
/** @var string $csrfToken */
/** @var string $submissionToken */
/** @var array{type: string, message: string}|null $flash */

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
    'running' => 'Läuft',
    'stopped' => 'Angehalten',
    'jammed' => 'Förderstau',
    'emergency_stop' => 'Not-Halt',
    default => 'Unbekannt',
};
$stateDescription = match ($state) {
    'running' => 'Die Linie läuft im Normalbetrieb.',
    'stopped' => 'Die Linie ist angehalten. Starten Sie sie, um die Verarbeitung fortzusetzen.',
    'jammed' => 'Förderstau erkannt. Eine Störungsrücksetzung ist erforderlich.',
    'emergency_stop' => 'Not-Halt ausgelöst. Eine Störungsrücksetzung ist erforderlich.',
    default => 'Der Linienstatus ist nicht verfügbar.',
};

$apiOnline = $data->isApiAvailable();
$apiLabel = $apiOnline ? 'API verbunden' : 'API nicht erreichbar';
$apiClass = $apiOnline ? 'is-online' : 'is-offline';

$healthStatus = is_array($data->health)
    ? (string) ($data->health['status'] ?? 'unknown')
    : 'unavailable';
$healthStatusLabel = match ($healthStatus) {
    'ok' => 'Betriebsbereit',
    'unknown', 'unavailable' => 'Nicht verfügbar',
    default => 'Unbekannter Status',
};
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
$zonesDisplay = $zones === [] ? '—' : implode(', ', $zones);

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
$faultLabel = match (true) {
    !$statusAvailable => 'Unbekannt',
    $state === 'emergency_stop' => 'Not-Halt',
    $state === 'jammed' => 'Förderstau',
    default => 'Keine',
};
$faultClass = !$statusAvailable
    ? 'metric-unknown'
    : ($hasFault ? 'metric-alert' : '');

$eventCount = is_array($data->events) ? count($data->events) : 0;
$eventCountLabel = $eventCount === 1 ? '1 Eintrag' : $eventCount . ' Einträge';
$lineActiveClass = in_array($state, ['running', 'jammed', 'emergency_stop'], true)
    ? ' is-active'
    : '';

$eventTone = static function (string $eventType): string {
    return match ($eventType) {
        'item_sorted', 'fault_reset' => 'is-normal',
        'sensor_triggered', 'item_scanned' => 'is-teal',
        'jam_detected' => 'is-warning',
        'emergency_stop', 'item_rejected' => 'is-emergency',
        default => '',
    };
};

$eventMessage = static function (array $event): string {
    $eventType = (string) ($event['event_type'] ?? '');
    $itemId = (string) ($event['item_id'] ?? '—');
    $message = trim((string) ($event['message'] ?? ''));
    $details = is_array($event['details'] ?? null) ? $event['details'] : [];
    $zone = (string) ($details['assigned_zone'] ?? $details['destination_zone'] ?? '—');

    return match ($eventType) {
        'conveyor_started' => 'Förderband gestartet',
        'conveyor_stopped' => 'Förderband angehalten',
        'emergency_stop' => $message !== '' && $message !== 'Emergency stop activated'
            ? 'Not-Halt ausgelöst: ' . $message
            : 'Not-Halt ausgelöst',
        'fault_reset' => 'Störung zurückgesetzt; Förderband angehalten',
        'jam_detected' => 'Warteschlangenkapazität überschritten; Förderband im Zustand Förderstau',
        'item_added' => 'Artikel wurde hinzugefügt',
        'item_queued' => sprintf('Artikel %s in die Warteschlange eingereiht', $itemId),
        'sensor_triggered' => 'Lichtschranke hat einen Artikel am Scanpunkt erkannt',
        'item_scanned' => !empty($details['barcode_valid'])
            ? 'Barcode gescannt'
            : 'Barcode-Scan fehlgeschlagen',
        'item_sorted' => sprintf('Artikel in Sortierbahn %s geleitet', $zone),
        'item_rejected' => 'Artikel in die Ausschleusbahn geleitet: Barcode oder Zielzone ungültig',
        default => 'Unbekanntes Ereignis',
    };
};

?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#26343A">
    <title>Warehouse Operations — Linienübersicht</title>
    <link rel="stylesheet" href="assets/css/dashboard.css">
</head>
<body>
<a class="skip-link" href="#main-content">Zum Inhalt springen</a>

<div class="app-shell">
    <aside class="sidebar" aria-label="Systemnavigation">
        <a class="brand" href="#overview">
            <span class="brand-mark" aria-hidden="true">WO</span>
            <span class="brand-copy">
                <span class="brand-name">Warehouse Operations</span>
                <span class="brand-meta">Steuerungssystem</span>
            </span>
        </a>

        <nav class="sidebar-nav" aria-label="Hauptnavigation">
            <a class="nav-item is-active" href="#overview" aria-current="page">
                <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <rect x="4" y="4" width="6" height="6" rx="1"></rect>
                    <rect x="14" y="4" width="6" height="6" rx="1"></rect>
                    <rect x="4" y="14" width="6" height="6" rx="1"></rect>
                    <rect x="14" y="14" width="6" height="6" rx="1"></rect>
                </svg>
                <span>Übersicht</span>
            </a>
            <a class="nav-item" href="inventory.php">
                <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <path d="M4 7l8-3 8 3-8 3-8-3z"></path>
                    <path d="M4 7v10l8 3 8-3V7"></path>
                    <path d="M12 10v10"></path>
                </svg>
                <span>Warenbestand</span>
            </a>
            <a class="nav-item" href="#events">
                <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <path d="M5 7h14M5 12h14M5 17h9"></path>
                </svg>
                <span>Ereignisprotokoll</span>
            </a>
            <a class="nav-item" href="#controls">
                <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <path d="M4 7h16M4 17h16"></path>
                    <circle cx="9" cy="7" r="2"></circle>
                    <circle cx="15" cy="17" r="2"></circle>
                </svg>
                <span>Steuerung</span>
            </a>
            <a class="nav-item" href="#config">
                <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <circle cx="12" cy="12" r="3"></circle>
                    <path d="M12 3v2M12 19v2M3 12h2M19 12h2M5.6 5.6l1.4 1.4M17 17l1.4 1.4M18.4 5.6L17 7M7 17l-1.4 1.4"></path>
                </svg>
                <span>Konfiguration</span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <span class="sidebar-label">Umgebung</span>
            <span class="sidebar-value">Übungssimulator</span>
            <span class="sidebar-status">
                <span class="status-dot" aria-hidden="true"></span>
                API <?= Html::escape($version) ?>
            </span>
        </div>
    </aside>

    <div class="app-content">
        <header class="topbar">
            <div class="topbar-title">
                <p class="eyebrow">Warehouse Operations / Linie 01</p>
                <h1>Linienübersicht</h1>
            </div>
            <div class="topbar-actions">
                <span class="api-badge <?= $apiClass ?>">
                    <span class="dot" aria-hidden="true"></span>
                    <?= Html::escape($apiLabel) ?>
                </span>
                <span class="last-updated">
                    Aktualisiert <span class="mono"><?= Html::escape($data->lastUpdated) ?></span>
                </span>
                <a class="refresh" href="" aria-label="Daten aktualisieren">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M20 11a8 8 0 1 0-2.3 6.7"></path>
                        <path d="M20 4v7h-7"></path>
                    </svg>
                    <span>Aktualisieren</span>
                </a>
            </div>
        </header>

        <main class="main" id="main-content">
            <?php if ($flash !== null): ?>
                <section class="alert alert-<?= Html::escape($flash['type']) ?>"
                         role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>">
                    <p><?= Html::escape($flash['message']) ?></p>
                </section>
            <?php endif; ?>

            <?php if ($data->errors !== []): ?>
                <section class="alert alert-error" role="alert">
                    <div>
                        <h2>API-Probleme</h2>
                        <ul>
                            <?php foreach ($data->errors as $error): ?>
                                <li><?= Html::escape($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </section>
            <?php endif; ?>

            <section class="hero <?= $stateClass ?>" id="overview" aria-labelledby="line-state-title">
                <div class="hero-main">
                    <p class="eyebrow">Status der Sortierlinie</p>
                    <div class="hero-title-row">
                        <h2 id="line-state-title"><?= Html::escape($stateLabel) ?></h2>
                    </div>
                    <p class="hero-description"><?= Html::escape($stateDescription) ?></p>
                    <div class="hero-meta">
                        <span class="hero-tick">Takt <?= Html::escape($tick) ?></span>
                        <span class="meta-item">
                            <span class="meta-label">Aktualisiert</span>
                            <span class="meta-value"><?= Html::escape($data->lastUpdated) ?></span>
                        </span>
                        <span class="meta-item">
                            <span class="meta-label">Linie</span>
                            <span class="meta-value">L-01</span>
                        </span>
                    </div>
                </div>

                <div class="line-map" aria-hidden="true">
                    <div class="line-map-head">
                        <span class="line-map-title">Linienverlauf</span>
                        <span class="line-map-state">L-01</span>
                    </div>
                    <div class="line-flow">
                        <span class="line-node">Eingang</span>
                        <span class="line-connector"></span>
                        <span class="line-node<?= $lineActiveClass ?>">Scanner</span>
                        <span class="line-connector"></span>
                        <span class="line-node">Sortierung</span>
                        <span class="line-connector"></span>
                        <span class="line-node">Ausgang</span>
                    </div>
                    <div class="line-map-foot">
                        <span>In der Warteschlange</span>
                        <span class="line-map-count"><?= Html::escape($queueSize) ?> / <?= Html::escape($maxQueueSize) ?></span>
                    </div>
                </div>
            </section>

            <section class="metrics" aria-label="Kennzahlen">
                <article class="metric">
                    <div class="metric-head">
                        <span class="metric-label">System</span>
                        <span class="metric-mark" aria-hidden="true"></span>
                    </div>
                    <strong class="metric-value"><?= Html::escape($healthStatusLabel) ?></strong>
                    <span class="metric-meta"><?= Html::escape($serviceName) ?></span>
                </article>
                <article class="metric">
                    <div class="metric-head">
                        <span class="metric-label">Warteschlange</span>
                        <span class="metric-mark" aria-hidden="true"></span>
                    </div>
                    <strong class="metric-value"><?= Html::escape($queueSize) ?></strong>
                    <span class="metric-meta">
                        <?php if ($pending === []): ?>
                            Warteschlange ist leer
                        <?php else: ?>
                            <?php foreach ($pending as $index => $itemId): ?>
                                <span class="mono"><?= Html::escape($itemId) ?></span><?= $index < count($pending) - 1 ? ', ' : '' ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </span>
                </article>
                <article class="metric">
                    <div class="metric-head">
                        <span class="metric-label">Bearbeitete Artikel</span>
                        <span class="metric-mark" aria-hidden="true"></span>
                    </div>
                    <strong class="metric-value"><?= Html::escape($processedItems) ?></strong>
                    <span class="metric-meta">Artikel in dieser Simulation</span>
                </article>
                <article class="metric <?= $faultClass ?>">
                    <div class="metric-head">
                        <span class="metric-label">Störungen</span>
                        <span class="metric-mark" aria-hidden="true"></span>
                    </div>
                    <strong class="metric-value"><?= Html::escape($faultLabel) ?></strong>
                    <span class="metric-meta"><?= Html::escape($stateLabel) ?></span>
                </article>
            </section>

            <div class="workspace">
                <section class="panel events-panel" id="events" aria-labelledby="events-title">
                    <div class="panel-heading">
                        <div class="panel-heading-copy">
                            <h2 id="events-title">Ereignisprotokoll</h2>
                            <p class="panel-kicker"><?= Html::escape($eventCountLabel) ?></p>
                        </div>
                        <span class="panel-heading-meta">Takt / Sequenz</span>
                    </div>

                    <?php if ($data->events === null): ?>
                        <p class="empty empty-error">Ereignisse konnten nicht geladen werden.</p>
                    <?php elseif ($data->events === []): ?>
                        <p class="empty">Noch keine Ereignisse.</p>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table>
                                <caption class="sr-only">Ereignisprotokoll des Simulators</caption>
                                <thead>
                                <tr>
                                    <th scope="col" class="table-index">#</th>
                                    <th scope="col">Takt</th>
                                    <th scope="col">Ereignis</th>
                                    <th scope="col">Meldung</th>
                                    <th scope="col">Artikel</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($data->events as $event): ?>
                                    <?php if (!is_array($event)) {
                                        continue;
                                    } ?>
                                    <?php
                                    $eventType = (string) ($event['event_type'] ?? '—');
                                    $eventToneClass = $eventTone($eventType);
                                    ?>
                                    <tr>
                                        <td class="table-index"><?= Html::escape($event['sequence'] ?? '—') ?></td>
                                        <td class="table-tick"><?= Html::escape($event['tick'] ?? '—') ?></td>
                                        <td>
                                            <span class="event-type <?= $eventToneClass ?>">
                                                <?= Html::escape($eventType) ?>
                                            </span>
                                        </td>
                                        <td class="event-message">
                                            <?= Html::escape($eventMessage($event)) ?>
                                            <span class="event-item-mobile"><?= Html::escape($event['item_id'] ?? '—') ?></span>
                                        </td>
                                        <td class="event-item"><?= Html::escape($event['item_id'] ?? '—') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <aside class="side-stack" aria-label="Steuerung und Konfiguration">
                    <section class="panel controls-panel" id="controls" aria-labelledby="controls-title">
                        <div class="panel-heading">
                            <div class="panel-heading-copy">
                                <h2 id="controls-title">Liniensteuerung</h2>
                                <p class="panel-kicker">Bedienbefehle</p>
                            </div>
                            <span class="post-badge">POST</span>
                        </div>

                        <div class="control-section">
                            <p class="control-label">Betriebsart</p>
                            <div class="control-pair">
                                <form class="control-form" method="post" action="">
                                    <input type="hidden" name="csrf_token" value="<?= Html::escape($csrfToken) ?>">
                                    <input type="hidden" name="submission_token" value="<?= Html::escape($submissionToken) ?>">
                                    <input type="hidden" name="action" value="start">
                                    <button class="button button-primary" type="submit">
                                        <svg class="button-icon" viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M8 5l10 7-10 7V5z" fill="currentColor"></path>
                                        </svg>
                                        Starten
                                    </button>
                                </form>
                                <form class="control-form" method="post" action="">
                                    <input type="hidden" name="csrf_token" value="<?= Html::escape($csrfToken) ?>">
                                    <input type="hidden" name="submission_token" value="<?= Html::escape($submissionToken) ?>">
                                    <input type="hidden" name="action" value="stop">
                                    <button class="button" type="submit">
                                        <svg class="button-icon" viewBox="0 0 24 24" aria-hidden="true">
                                            <rect x="6" y="6" width="12" height="12" rx="1.5" fill="currentColor"></rect>
                                        </svg>
                                        Stoppen
                                    </button>
                                </form>
                            </div>
                        </div>

                        <div class="control-section">
                            <p class="control-label">Verarbeitung</p>
                            <form class="control-form" method="post" action="">
                                <input type="hidden" name="csrf_token" value="<?= Html::escape($csrfToken) ?>">
                                <input type="hidden" name="submission_token" value="<?= Html::escape($submissionToken) ?>">
                                <input type="hidden" name="action" value="step">
                                <button class="button button-step" type="submit">
                                    <span>Einzelschritt</span>
                                    <span class="button-hint">1 Artikel</span>
                                </button>
                            </form>
                        </div>

                        <div class="control-section">
                            <p class="control-label">Wiederherstellung</p>
                            <p class="control-help">Verfügbar nach einem Förderstau oder Not-Halt.</p>
                            <form class="control-form" method="post" action="">
                                <input type="hidden" name="csrf_token" value="<?= Html::escape($csrfToken) ?>">
                                <input type="hidden" name="submission_token" value="<?= Html::escape($submissionToken) ?>">
                                <input type="hidden" name="action" value="reset_fault">
                                <button class="button button-reset" type="submit">
                                    <svg class="button-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path d="M5 8a8 8 0 1 1-1 7"></path>
                                        <path d="M5 4v4h4"></path>
                                    </svg>
                                    Störung zurücksetzen
                                </button>
                            </form>
                        </div>

                        <form class="control-form control-emergency" method="post" action="">
                            <input type="hidden" name="csrf_token" value="<?= Html::escape($csrfToken) ?>">
                            <input type="hidden" name="submission_token" value="<?= Html::escape($submissionToken) ?>">
                            <input type="hidden" name="action" value="emergency_stop">
                            <div class="emergency-heading">
                                <span class="emergency-icon" aria-hidden="true">!</span>
                                <div>
                                    <p class="control-label">Not-Halt</p>
                                    <p class="control-help">Die Übungslinie sofort anhalten.</p>
                                </div>
                            </div>
                            <div class="control-reason">
                                <label for="emergency-reason">Grund für Not-Halt</label>
                                <input id="emergency-reason"
                                       type="text"
                                       name="reason"
                                       maxlength="200"
                                       required
                                       autocomplete="off"
                                       aria-describedby="emergency-note"
                                       placeholder="z. B. Übungsprüfung der Anlage">
                            </div>
                            <label class="control-confirm">
                                <input type="checkbox" name="confirm" value="1" required>
                                Not-Halt bestätigen
                            </label>
                            <button class="button button-danger" type="submit">
                                <svg class="button-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path d="M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3z"></path>
                                    <path d="M12 8v5M12 16.5v.5"></path>
                                </svg>
                                Not-Halt auslösen
                            </button>
                            <p class="control-note" id="emergency-note">
                                Gilt nur für den Software-Simulator.
                            </p>
                        </form>
                    </section>

                    <section class="panel config-panel" id="config" aria-labelledby="config-title">
                        <div class="panel-heading">
                            <div class="panel-heading-copy">
                                <h2 id="config-title">Konfiguration</h2>
                                <p class="panel-kicker">Anlagenparameter</p>
                            </div>
                        </div>
                        <dl class="config-list">
                            <div class="config-item">
                                <dt>Sortierzonen</dt>
                                <dd><span class="zone-list"><?= Html::escape($zonesDisplay) ?></span></dd>
                            </div>
                            <div class="config-item">
                                <dt>Warteschlangenkapazität</dt>
                                <dd><?= Html::escape($maxQueueSize) ?></dd>
                            </div>
                            <div class="config-item">
                                <dt>Barcode-Präfix</dt>
                                <dd><span class="mono"><?= Html::escape($barcodePrefix) ?></span></dd>
                            </div>
                        </dl>
                        <div class="config-version">API <?= Html::escape($version) ?></div>
                    </section>
                </aside>
            </div>

            <footer class="footer">
                <span>Warehouse Operations · Demonstrationsumgebung</span>
                <span>Aktualisiert <?= Html::escape($data->lastUpdated) ?></span>
            </footer>
        </main>
    </div>
</div>
</body>
</html>