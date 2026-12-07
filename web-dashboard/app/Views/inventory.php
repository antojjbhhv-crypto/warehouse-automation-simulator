<?php

declare(strict_types=1);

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
$barcodePlaceholder = $configAvailable
    ? $barcodePrefix . '123456'
    : 'Barcode';
$barcodeHint = $configAvailable
    ? 'Format: ' . $barcodePrefix . ' plus mindestens 4 Zeichen; '
        . 'erlaubt sind Großbuchstaben, Ziffern und einzelne Bindestriche.'
    : 'Das Barcode-Präfix ist erst nach erfolgreicher Konfiguration verfügbar.';
$barcodeDescribedBy = 'barcode-hint'
    . ($barcodeError !== null ? ' barcode-error' : '');
$zonesDisplay = $zones === [] ? '—' : implode(', ', $zones);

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
                <span class="api-badge <?= $configAvailable ? 'is-online' : 'is-offline' ?>">
                    <span class="dot" aria-hidden="true"></span>
                    <?= $configAvailable ? 'Konfiguration geladen' : 'API nicht erreichbar' ?>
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

            <footer class="footer">
                <span>Warehouse Operations · Warenbestand</span>
                <span>Demonstrationsumgebung</span>
            </footer>
        </main>
    </div>
</div>
</body>
</html>
