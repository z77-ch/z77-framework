<?php
/**
 * Action cell (hc1, `{action}.act`) of `service/backup/list` — ADR-033 rev. 2026-10-08: a
 * PICKER «↓ Sicherung ▾» (backend-screen.md §2, ACTION-PICKER-001, owner 2026-12-22: «man weiss
 * gar nicht, welches Backup gestartet wird»). A click only opens the menu with the three kinds
 * (Daten / Datenbank / Gesamtprojekt), «Daten» first; a backup starts from a menu item only.
 * Rendered inset in the island accent by the shell.
 *
 * Every item POSTs `type` to the same `/backend/service/backup/run` endpoint — same contract,
 * one place. The database item stays VISIBLE but disabled when no database is configured; its
 * `title` names the reason.
 *
 * Auto-loaded by BackendAbstractController::loadHeaderSlots().
 *
 * @var bool $dbConfigured
 */

$kinds = [
    'data' => ['Daten',         'icon-database'],
    'db'   => ['Datenbank',     'icon-hard-drive'],
    'full' => ['Gesamtprojekt', 'icon-grid'],
];
?>
<div class="be-shell-add" data-panel-root>
    <button type="button" class="be-btn be-btn--primary" data-panel-trigger
            aria-haspopup="true" aria-expanded="false" aria-label="Sicherung wählen" title="Sicherung wählen">
        <svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-download"/></svg>
        <span class="be-btn__label">Sicherung</span>
        <span class="be-caret be-shell-add__chevron" aria-hidden="true"></span>
    </button>
    <div class="be-shell-add__panel" hidden data-panel role="menu" aria-label="Sicherung starten">
        <?php foreach ($kinds as $type => [$label, $icon]):
            $blocked = $type === 'db' && !$dbConfigured;
        ?>
        <form data-fetch-post="/backend/service/backup/run">
            <input type="hidden" name="type" value="<?= e($type) ?>">
            <button type="submit" class="be-shell-add__item" role="menuitem"
                    <?= $blocked ? 'disabled title="Keine Datenbank konfiguriert (config/client/database.inc.php)"' : '' ?>>
                <svg class="be-icon" width="13" height="13" aria-hidden="true"><use href="#<?= e($icon) ?>"/></svg>
                <?= e($label) ?>
            </button>
        </form>
        <?php endforeach; ?>
    </div>
</div>
