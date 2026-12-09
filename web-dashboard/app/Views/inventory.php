<?php

declare(strict_types=1);

use WarehouseDashboard\Services\InventoryHistoryQuery;
use WarehouseDashboard\Services\InventoryQuery;
use WarehouseDashboard\Support\Html;

$zones = [];

if (is_array($config) && is_array($config['valid_zones'] ?? null)) {
    $zones = array_values(array_map(
        static fn (mixed $zone): string => (string) $zone,
        $config['valid_zones'],
    ));
}

$barcodePrefix = is_array($config)
    ? (string) ($config['barcode_prefix'] ?? '—')
    : '—';
$itemId = (string) ($values['item_id'] ?? '');
$barcode = (string) ($values['barcode'] ?? '');
$destinationZone = (string) ($values['destination_zone'] ?? '');
$itemIdError = isset($fieldErrors['item_id'])
    ? (string) $fieldErrors['item_id']
    : null;
$barcodeError = isset($fieldErrors['barcode'])
    ? (string) $fieldErrors['barcode']
    : null;
$zoneError = isset($fieldErrors['destination_zone'])
    ? (string) $fieldErrors['destination_zone']
    : null;
$flashType = is_array($flash) ? (string) ($flash['type'] ?? '') : '';
$flashMessage = is_array($flash) ? (string) ($flash['message'] ?? '') : '';
$configError = is_string($configError) && $configError !== ''
    ? $configError
    : null;
$generalError = is_string($generalError) && $generalError !== ''
    ? $generalError
    : null;
$configAvailable = is_array($config);
$zonesAvailable = $zones !== [];
$formDisabled = !$configAvailable || !$zonesAvailable;
$apiAvailable = $configAvailable || $page !== null || $history !== null;
$apiLabel = $apiAvailable ? 'API verbunden' : 'API nicht erreichbar';
$barcodePlaceholder = $configAvailable
    ? $barcodePrefix . '123456'
    : 'Barcode';
$barcodeHint = $configAvailable
    ? 'Empfohlen: ' . $barcodePrefix . ' plus mindestens 4 Zeichen; '
        . 'erlaubt sind Großbuchstaben, Ziffern und einzelne Bindestriche. '
        . 'Ungültige Barcodes werden beim Scannen in die Ausschleuse geleitet.'
    : 'Das Barcode-Präfix ist erst nach erfolgreicher Konfiguration verfügbar.';
$barcodeDescribedBy = 'barcode-hint'
    . ($barcodeError !== null ? ' barcode-error' : '');
$zonesDisplay = $zones === [] ? '—' : implode(', ', $zones);
$query = $query ?? InventoryQuery::fromArray([]);
$listError = is_string($listError) && $listError !== '' ? $listError : null;
$history = $history ?? null;
$historyError = is_string($historyError) && $historyError !== ''
    ? $historyError
    : null;
$historyQuery = $historyQuery ?? InventoryHistoryQuery::fromArray([]);
$statusLabels = [
    'waiting' => 'Wartend',
    'sorted' => 'Sortiert',
    'rejected' => 'Abgewiesen',
];
$statusClasses = [
    'waiting' => 'is-waiting',
    'sorted' => 'is-sorted',
    'rejected' => 'is-rejected',
];
$statusLabel = static function (string $status) use ($statusLabels): string {
    if ($status === '') {
        return '—';
    }

    return $statusLabels[$status] ?? $status;
};
$formatDateTime = static function (mixed $value): string {
    if (!is_string($value) || $value === '') {
        return '—';
    }

    try {
        return (new DateTimeImmutable($value))->format('d.m.Y H:i:s P');
    } catch (Throwable) {
        return $value;
    }
};
$buildUrl = static function (array $params): string {
    $queryString = http_build_query(
        $params,
        '',
        '&',
        PHP_QUERY_RFC3986,
    );

    return $queryString === ''
        ? 'inventory.php'
        : 'inventory.php?' . $queryString;
};
$pageUrl = static function (InventoryQuery $query) use ($historyQuery, $buildUrl): string {
    return $buildUrl($query->toUrlQuery() + $historyQuery->toUrlQuery());
};
$historyPageUrl = static function (InventoryHistoryQuery $historyQuery) use ($query, $buildUrl): string {
    return $buildUrl($historyQuery->toUrlQuery() + $query->toUrlQuery());
};
$itemResetUrl = $buildUrl($historyQuery->toUrlQuery());
$historyResetUrl = $buildUrl($query->toUrlQuery());
$assignedZoneOptions = array_values(array_unique([...$zones, 'REJECT']));
$pageSizes = InventoryQuery::PAGE_SIZES;

if (!in_array($query->limit, $pageSizes, true)) {
    $pageSizes[] = $query->limit;
    sort($pageSizes);
}

?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#26343A">
    <title>Warehouse Operations — Warenbestand</title>
    <link rel="stylesheet" href="assets/css/dashboard.css">
</head>
<body>
<a class="skip-link" href="#main-content">Zum Inhalt springen</a>

<div class="app-shell">
    <aside class="sidebar" aria-label="Systemnavigation">
        <a class="brand" href="index.php">
            <span class="brand-mark" aria-hidden="true">WO</span>
            <span class="brand-copy">
                <span class="brand-name">Warehouse Operations</span>
                <span class="brand-meta">Steuerungssystem</span>
            </span>
        </a>

        <nav class="sidebar-nav" aria-label="Hauptnavigation">
            <a class="nav-item" href="index.php">
                <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <rect x="4" y="4" width="6" height="6" rx="1"></rect>
                    <rect x="14" y="4" width="6" height="6" rx="1"></rect>
                    <rect x="4" y="14" width="6" height="6" rx="1"></rect>
                    <rect x="14" y="14" width="6" height="6" rx="1"></rect>
                </svg>
                <span>Übersicht</span>
            </a>
            <a class="nav-item is-active" href="inventory.php" aria-current="page">
                <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <path d="M4 7l8-3 8 3-8 3-8-3z"></path>
                    <path d="M4 7v10l8 3 8-3V7"></path>
                    <path d="M12 10v10"></path>
                </svg>
                <span>Warenbestand</span>
            </a>
            <a class="nav-item" href="index.php#events">
                <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <path d="M5 7h14M5 12h14M5 17h9"></path>
                </svg>
                <span>Ereignisprotokoll</span>
            </a>
            <a class="nav-item" href="index.php#controls">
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
                Warenbestand
            </span>
        </div>
    </aside>

    <div class="app-content">
        <header class="topbar">
            <div class="topbar-title">
                <p class="eyebrow">Warehouse Operations / Warenbestand</p>
                <h1>Warenbestand</h1>
            </div>
            <div class="topbar-actions">
                <span class="api-badge <?= $apiAvailable ? 'is-online' : 'is-offline' ?>">
                    <span class="dot" aria-hidden="true"></span>
                    <?= Html::escape($apiLabel) ?>
                </span>
                <a class="refresh" href="index.php">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M20 11a8 8 0 1 0-2.3 6.7"></path>
                        <path d="M20 4v7h-7"></path>
                    </svg>
                    <span>Zur Übersicht</span>
                </a>
            </div>
        </header>

        <main class="main" id="main-content">
            <?php if ($flashMessage !== ''): ?>
                <section class="alert alert-<?= Html::escape($flashType) ?>"
                         role="<?= $flashType === 'error' ? 'alert' : 'status' ?>">
                    <p><?= Html::escape($flashMessage) ?></p>
                </section>
            <?php endif; ?>

            <?php if ($configError !== null): ?>
                <section class="alert alert-error" role="alert">
                    <p><?= Html::escape($configError) ?></p>
                </section>
            <?php endif; ?>

            <?php if ($generalError !== null): ?>
                <section class="alert alert-error" role="alert">
                    <p><?= Html::escape($generalError) ?></p>
                </section>
            <?php endif; ?>

            <div class="inventory-layout">
                <section class="panel inventory-panel" id="add-item" aria-labelledby="add-item-title">
                    <div class="panel-heading">
                        <div class="panel-heading-copy">
                            <h2 id="add-item-title">Artikel hinzufügen</h2>
                            <p class="panel-kicker">Warenbestand</p>
                        </div>
                        <span class="post-badge">POST</span>
                    </div>

                    <?php if ($formDisabled): ?>
                        <p class="empty empty-error">
                            Artikel können erst erfasst werden, wenn die Konfiguration
                            und mindestens eine Zielzone verfügbar sind.
                        </p>
                    <?php endif; ?>

                    <form class="inventory-form" method="post" action="">
                        <input type="hidden" name="csrf_token" value="<?= Html::escape($csrfToken) ?>">
                        <input type="hidden" name="submission_token" value="<?= Html::escape($submissionToken) ?>">
                        <input type="hidden" name="action" value="add_item">

                        <div class="form-grid">
                            <div class="field">
                                <label for="item-id">Artikel-ID</label>
                                <input id="item-id"
                                       type="text"
                                       name="item_id"
                                       value="<?= Html::escape($itemId) ?>"
                                       maxlength="64"
                                       autocomplete="off"
                                       required
                                       <?= $formDisabled ? 'disabled' : '' ?>
                                       <?= $itemIdError !== null ? 'aria-invalid="true" aria-describedby="item-id-error"' : '' ?>>
                                <?php if ($itemIdError !== null): ?>
                                    <p class="field-error" id="item-id-error"><?= Html::escape($itemIdError) ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="field">
                                <label for="barcode">Barcode</label>
                                <input id="barcode"
                                       type="text"
                                       name="barcode"
                                       value="<?= Html::escape($barcode) ?>"
                                       maxlength="128"
                                       autocomplete="off"
                                       required
                                       placeholder="<?= Html::escape($barcodePlaceholder) ?>"
                                       aria-describedby="<?= Html::escape($barcodeDescribedBy) ?>"
                                       <?= $formDisabled ? 'disabled' : '' ?>
                                       <?= $barcodeError !== null ? 'aria-invalid="true"' : '' ?>>
                                <p class="field-hint" id="barcode-hint"><?= Html::escape($barcodeHint) ?></p>
                                <?php if ($barcodeError !== null): ?>
                                    <p class="field-error" id="barcode-error"><?= Html::escape($barcodeError) ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="field">
                                <label for="destination-zone">Zielzone</label>
                                <select id="destination-zone"
                                        name="destination_zone"
                                        required
                                        <?= $formDisabled ? 'disabled' : '' ?>
                                        <?= $zoneError !== null ? 'aria-invalid="true" aria-describedby="destination-zone-error"' : '' ?>>
                                    <?php if ($zonesAvailable): ?>
                                        <option value="">Bitte wählen</option>
                                        <?php foreach ($zones as $zone): ?>
                                            <option value="<?= Html::escape($zone) ?>"
                                                <?= $zone === $destinationZone ? 'selected' : '' ?>>
                                                <?= Html::escape($zone) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="">Keine Zielzonen verfügbar</option>
                                    <?php endif; ?>
                                </select>
                                <?php if ($zoneError !== null): ?>
                                    <p class="field-error" id="destination-zone-error"><?= Html::escape($zoneError) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="form-actions">
                            <button class="button button-primary" type="submit" <?= $formDisabled ? 'disabled' : '' ?>>
                                Artikel hinzufügen
                            </button>
                        </div>
                    </form>
                </section>

                <aside class="panel config-panel" id="config" aria-labelledby="inventory-config-title">
                    <div class="panel-heading">
                        <div class="panel-heading-copy">
                            <h2 id="inventory-config-title">Konfiguration</h2>
                            <p class="panel-kicker">Anlagenparameter</p>
                        </div>
                    </div>
                    <dl class="config-list">
                        <div class="config-item">
                            <dt>Sortierzonen</dt>
                            <dd><span class="zone-list"><?= Html::escape($zonesDisplay) ?></span></dd>
                        </div>
                        <div class="config-item">
                            <dt>Barcode-Präfix</dt>
                            <dd><span class="mono"><?= Html::escape($barcodePrefix) ?></span></dd>
                        </div>
                    </dl>
                    <p class="config-note">
                        Alle Aktionen werden über die FastAPI-Schnittstelle ausgeführt.
                    </p>
                </aside>
            </div>

            <?php if ($page !== null || $listError !== null): ?>
                <section class="panel inventory-list-panel" id="items" aria-labelledby="inventory-list-title">
                    <div class="panel-heading">
                        <div class="panel-heading-copy">
                            <h2 id="inventory-list-title">Artikelbestand</h2>
                            <p class="panel-kicker">Suchen und filtern</p>
                        </div>
                        <span class="panel-heading-meta">Warenbestand</span>
                    </div>

                    <form class="inventory-filters" method="get" action="inventory.php">
                        <input type="hidden" name="offset" value="0">
                        <?php foreach ($historyQuery->toUrlQuery() as $name => $value): ?>
                            <input type="hidden"
                                   name="<?= Html::escape((string) $name) ?>"
                                   value="<?= Html::escape((string) $value) ?>">
                        <?php endforeach; ?>
                        <div class="filter-grid">
                            <div class="field">
                                <label for="filter-q">Suche</label>
                                <input id="filter-q"
                                       type="search"
                                       name="q"
                                       value="<?= Html::escape($query->q) ?>"
                                       maxlength="<?= InventoryQuery::MAX_Q_LENGTH ?>"
                                       placeholder="Artikel-ID oder Barcode"
                                       autocomplete="off">
                            </div>

                            <div class="field">
                                <label for="filter-status">Status</label>
                                <select id="filter-status" name="status">
                                    <option value="">Alle Status</option>
                                    <?php foreach ($statusLabels as $value => $label): ?>
                                        <option value="<?= Html::escape($value) ?>"
                                            <?= $query->status === $value ? 'selected' : '' ?>>
                                            <?= Html::escape($label) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="field">
                                <label for="filter-requested-zone">Zielzone</label>
                                <input id="filter-requested-zone"
                                       type="text"
                                       name="requested_zone"
                                       value="<?= Html::escape($query->requestedZone) ?>"
                                       maxlength="<?= InventoryQuery::MAX_ZONE_LENGTH ?>"
                                       list="requested-zone-options"
                                       autocomplete="off">
                                <datalist id="requested-zone-options">
                                    <?php foreach ($zones as $zone): ?>
                                        <option value="<?= Html::escape($zone) ?>"></option>
                                    <?php endforeach; ?>
                                </datalist>
                            </div>

                            <div class="field">
                                <label for="filter-assigned-zone">Zugewiesene Zone</label>
                                <input id="filter-assigned-zone"
                                       type="text"
                                       name="assigned_zone"
                                       value="<?= Html::escape($query->assignedZone) ?>"
                                       maxlength="<?= InventoryQuery::MAX_ZONE_LENGTH ?>"
                                       list="assigned-zone-options"
                                       autocomplete="off">
                                <datalist id="assigned-zone-options">
                                    <?php foreach ($assignedZoneOptions as $zone): ?>
                                        <option value="<?= Html::escape($zone) ?>"></option>
                                    <?php endforeach; ?>
                                </datalist>
                            </div>

                            <div class="field">
                                <label for="filter-limit">Pro Seite</label>
                                <select id="filter-limit" name="limit">
                                    <?php foreach ($pageSizes as $pageSize): ?>
                                        <option value="<?= Html::escape((string) $pageSize) ?>"
                                            <?= $query->limit === $pageSize ? 'selected' : '' ?>>
                                            <?= Html::escape((string) $pageSize) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="filter-actions">
                            <button class="button button-primary" type="submit">Filtern</button>
                            <a class="button" href="<?= Html::escape($itemResetUrl) ?>">Zurücksetzen</a>
                        </div>
                    </form>

                    <?php if ($listError !== null): ?>
                        <div class="alert alert-error inventory-list-alert" role="alert">
                            <p><?= Html::escape($listError) ?></p>
                        </div>
                    <?php elseif ($page !== null && $page->total === 0): ?>
                        <p class="empty">
                            <?php if ($query->hasFilters()): ?>
                                Keine Artikel für diese Filter gefunden.
                            <?php else: ?>
                                Noch keine Artikel vorhanden.
                            <?php endif; ?>
                        </p>
                    <?php elseif ($page !== null && $page->items === []): ?>
                        <p class="empty">Keine Artikel auf dieser Seite.</p>
                    <?php elseif ($page !== null): ?>
                        <div class="table-wrap inventory-table-wrap">
                            <table class="inventory-table">
                                <caption class="sr-only">Gefilterte Artikelliste</caption>
                                <thead>
                                <tr>
                                    <th scope="col">Nr.</th>
                                    <th scope="col">Artikel-ID</th>
                                    <th scope="col">Barcode</th>
                                    <th scope="col">Zielzone</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Sortierzone</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($page->items as $item): ?>
                                    <?php if (!is_array($item)) {
                                        continue;
                                    } ?>
                                    <?php
                                    $itemId = (string) ($item['item_id'] ?? '—');
                                    $itemBarcode = (string) ($item['barcode'] ?? '—');
                                    $requestedZone = (string) ($item['requested_zone'] ?? '—');
                                    $itemStatus = (string) ($item['status'] ?? '');
                                    $assignedZone = (string) ($item['assigned_zone'] ?? '—');
                                    $queueSequence = $item['queue_sequence'] ?? null;
                                    $queueSequenceLabel = $queueSequence === null
                                        ? '—'
                                        : (string) $queueSequence;
                                    $statusClass = $statusClasses[$itemStatus] ?? '';
                                    ?>
                                    <tr>
                                        <td class="mono"><?= Html::escape($queueSequenceLabel) ?></td>
                                        <td class="mono"><?= Html::escape($itemId) ?></td>
                                        <td class="mono"><?= Html::escape($itemBarcode) ?></td>
                                        <td><?= Html::escape($requestedZone) ?></td>
                                        <td>
                                            <span class="status-label <?= Html::escape($statusClass) ?>">
                                                <?= Html::escape($statusLabel($itemStatus)) ?>
                                            </span>
                                        </td>
                                        <td><?= Html::escape($assignedZone) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="pagination">
                            <p class="pagination-info">
                                <span class="mono"><?= Html::escape($page->rangeStart()) ?>–<?= Html::escape($page->rangeEnd()) ?></span>
                                von <?= Html::escape($page->total) ?> Artikeln
                            </p>
                            <div class="pagination-links">
                                <?php if ($page->hasPrevious()): ?>
                                    <a class="button"
                                       href="<?= Html::escape($pageUrl($query->withOffset($page->previousOffset()))) ?>">
                                        Zurück
                                    </a>
                                <?php else: ?>
                                    <span class="button is-disabled" aria-disabled="true">Zurück</span>
                                <?php endif; ?>
                                <span class="pagination-page">
                                    Seite <?= Html::escape($page->pageNumber()) ?> von <?= Html::escape($page->totalPages()) ?>
                                </span>
                                <?php if ($page->hasNext()): ?>
                                    <a class="button"
                                       href="<?= Html::escape($pageUrl($query->withOffset($page->nextOffset()))) ?>">
                                        Weiter
                                    </a>
                                <?php else: ?>
                                    <span class="button is-disabled" aria-disabled="true">Weiter</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($history !== null || $historyError !== null): ?>
                <section class="panel inventory-history-panel"
                         id="history"
                         aria-labelledby="inventory-history-title">
                    <div class="panel-heading">
                        <div class="panel-heading-copy">
                            <h2 id="inventory-history-title">Sortierhistorie</h2>
                            <p class="panel-kicker">Sortieroperationen</p>
                        </div>
                        <span class="panel-heading-meta">PostgreSQL</span>
                    </div>

                    <form class="inventory-filters history-filters"
                          method="get"
                          action="inventory.php#history">
                        <input type="hidden" name="history_offset" value="0">
                        <?php foreach ($query->toUrlQuery() as $name => $value): ?>
                            <input type="hidden"
                                   name="<?= Html::escape((string) $name) ?>"
                                   value="<?= Html::escape((string) $value) ?>">
                        <?php endforeach; ?>
                        <div class="filter-grid">
                            <div class="field">
                                <label for="history-filter-item-id">Artikel-ID</label>
                                <input id="history-filter-item-id"
                                       type="text"
                                       name="history_item_id"
                                       value="<?= Html::escape($historyQuery->itemId) ?>"
                                       maxlength="<?= InventoryHistoryQuery::MAX_ITEM_ID_LENGTH ?>"
                                       autocomplete="off">
                            </div>

                            <div class="field">
                                <label for="history-filter-barcode">Barcode</label>
                                <input id="history-filter-barcode"
                                       type="text"
                                       name="history_barcode"
                                       value="<?= Html::escape($historyQuery->barcode) ?>"
                                       maxlength="<?= InventoryHistoryQuery::MAX_BARCODE_LENGTH ?>"
                                       autocomplete="off">
                            </div>

                            <div class="field">
                                <label for="history-filter-result">Ergebnis</label>
                                <select id="history-filter-result" name="history_result">
                                    <option value="">Alle Ergebnisse</option>
                                    <option value="sorted"
                                        <?= $historyQuery->result === 'sorted' ? 'selected' : '' ?>>
                                        Sortiert
                                    </option>
                                    <option value="rejected"
                                        <?= $historyQuery->result === 'rejected' ? 'selected' : '' ?>>
                                        Abgewiesen
                                    </option>
                                </select>
                            </div>

                            <div class="field">
                                <label for="history-filter-requested-zone">Zielzone</label>
                                <input id="history-filter-requested-zone"
                                       type="text"
                                       name="history_requested_zone"
                                       value="<?= Html::escape($historyQuery->requestedZone) ?>"
                                       maxlength="<?= InventoryHistoryQuery::MAX_ZONE_LENGTH ?>"
                                       list="history-requested-zone-options"
                                       autocomplete="off">
                                <datalist id="history-requested-zone-options">
                                    <?php foreach ($zones as $zone): ?>
                                        <option value="<?= Html::escape($zone) ?>"></option>
                                    <?php endforeach; ?>
                                </datalist>
                            </div>

                            <div class="field">
                                <label for="history-filter-assigned-zone">Sortierzone</label>
                                <input id="history-filter-assigned-zone"
                                       type="text"
                                       name="history_assigned_zone"
                                       value="<?= Html::escape($historyQuery->assignedZone) ?>"
                                       maxlength="<?= InventoryHistoryQuery::MAX_ZONE_LENGTH ?>"
                                       list="history-assigned-zone-options"
                                       autocomplete="off">
                                <datalist id="history-assigned-zone-options">
                                    <?php foreach ($assignedZoneOptions as $zone): ?>
                                        <option value="<?= Html::escape($zone) ?>"></option>
                                    <?php endforeach; ?>
                                </datalist>
                            </div>

                            <div class="field">
                                <label for="history-filter-from">Von (UTC)</label>
                                <input id="history-filter-from"
                                       type="date"
                                       name="history_processed_from"
                                       value="<?= Html::escape($historyQuery->processedFrom) ?>">
                            </div>

                            <div class="field">
                                <label for="history-filter-to">Bis einschließlich (UTC)</label>
                                <input id="history-filter-to"
                                       type="date"
                                       name="history_processed_to"
                                       value="<?= Html::escape($historyQuery->processedTo) ?>">
                            </div>

                            <div class="field">
                                <label for="history-filter-limit">Pro Seite</label>
                                <select id="history-filter-limit" name="history_limit">
                                    <?php foreach (InventoryHistoryQuery::PAGE_SIZES as $pageSize): ?>
                                        <option value="<?= Html::escape((string) $pageSize) ?>"
                                            <?= $historyQuery->limit === $pageSize ? 'selected' : '' ?>>
                                            <?= Html::escape((string) $pageSize) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="filter-actions">
                            <button class="button button-primary" type="submit">Filtern</button>
                            <a class="button" href="<?= Html::escape($historyResetUrl) ?>#history">Zurücksetzen</a>
                        </div>
                    </form>

                    <?php if ($historyError !== null): ?>
                        <div class="alert alert-error inventory-list-alert" role="alert">
                            <p><?= Html::escape($historyError) ?></p>
                        </div>
                    <?php elseif ($history !== null && $history->total === 0): ?>
                        <p class="empty">
                            <?php if ($historyQuery->hasFilters()): ?>
                                Keine Sortieroperationen für diese Filter gefunden.
                            <?php else: ?>
                                Noch keine Sortieroperationen vorhanden.
                            <?php endif; ?>
                        </p>
                    <?php elseif ($history !== null && $history->operations === []): ?>
                        <p class="empty">Keine Sortieroperationen auf dieser Seite.</p>
                    <?php elseif ($history !== null): ?>
                        <div class="table-wrap inventory-table-wrap">
                            <table class="inventory-table history-table">
                                <caption class="sr-only">Sortierhistorie</caption>
                                <thead>
                                <tr>
                                    <th scope="col">Zeitpunkt</th>
                                    <th scope="col">Artikel-ID</th>
                                    <th scope="col">Barcode</th>
                                    <th scope="col">Zielzone</th>
                                    <th scope="col">Sortierzone</th>
                                    <th scope="col">Ergebnis</th>
                                </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($history->operations as $operation): ?>
                                    <?php if (!is_array($operation)) {
                                        continue;
                                    } ?>
                                    <?php
                                    $operationItemId = (string) ($operation['item_id'] ?? '—');
                                    $operationBarcode = (string) ($operation['barcode'] ?? '—');
                                    $operationRequestedZone = (string) ($operation['requested_zone'] ?? '—');
                                    $operationAssignedZone = (string) ($operation['assigned_zone'] ?? '—');
                                    $operationResult = (string) ($operation['result'] ?? '');
                                    $operationStatusClass = $statusClasses[$operationResult] ?? '';
                                    ?>
                                    <tr>
                                        <td class="mono"><?= Html::escape($formatDateTime($operation['processed_at'] ?? null)) ?></td>
                                        <td class="mono"><?= Html::escape($operationItemId) ?></td>
                                        <td class="mono"><?= Html::escape($operationBarcode) ?></td>
                                        <td><?= Html::escape($operationRequestedZone) ?></td>
                                        <td><?= Html::escape($operationAssignedZone) ?></td>
                                        <td>
                                            <span class="status-label <?= Html::escape($operationStatusClass) ?>">
                                                <?= Html::escape($statusLabel($operationResult)) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="pagination">
                            <p class="pagination-info">
                                <span class="mono"><?= Html::escape($history->rangeStart()) ?>–<?= Html::escape($history->rangeEnd()) ?></span>
                                von <?= Html::escape($history->total) ?> Operationen
                            </p>
                            <div class="pagination-links">
                                <?php if ($history->hasPrevious()): ?>
                                    <a class="button"
                                       href="<?= Html::escape($historyPageUrl($historyQuery->withOffset($history->previousOffset()))) ?>">
                                        Zurück
                                    </a>
                                <?php else: ?>
                                    <span class="button is-disabled" aria-disabled="true">Zurück</span>
                                <?php endif; ?>
                                <span class="pagination-page">
                                    Seite <?= Html::escape($history->pageNumber()) ?> von <?= Html::escape($history->totalPages()) ?>
                                </span>
                                <?php if ($history->hasNext()): ?>
                                    <a class="button"
                                       href="<?= Html::escape($historyPageUrl($historyQuery->withOffset($history->nextOffset()))) ?>">
                                        Weiter
                                    </a>
                                <?php else: ?>
                                    <span class="button is-disabled" aria-disabled="true">Weiter</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <footer class="footer">
                <span>Warehouse Operations · Warenbestand</span>
                <span>Demonstrationsumgebung</span>
            </footer>
        </main>
    </div>
</div>
</body>
</html>
