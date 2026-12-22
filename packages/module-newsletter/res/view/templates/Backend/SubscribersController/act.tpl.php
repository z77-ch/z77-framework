<?php
/**
 * Newsletter › Marketing-Datensätze — the action cell (hc1): a PICKER «+ Datensatz ▾»
 * (backend-screen.md §2, ACTION-PICKER-001, owner 2026-12-22). A click opens the menu with both
 * kinds, the everyday one first: «Datensatz» (the record WINDOW, ADR-047, `data-window-open`) and
 * «Adressen einfügen / CSV importieren …». The origin names the list region of the page, so a save
 * reloads it.
 *
 * Uses the shared panel-toggle contract (data-panel-root / -trigger / -panel). Part of the fragment:
 * added by the trait on a page load.
 *
 * @var string $listRegion
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Newsletter\Ui\Subscribers\SubscribersLayout::BASE;
$add        = $actionBase . '/add';
$import     = $actionBase . '/import';
$origin     = 'region:' . ($listRegion ?? \Z77\Module\Newsletter\Ui\Subscribers\SubscriberListing::definition()->region());
?>
<div class="be-shell-add" data-panel-root>
    <button type="button" class="be-btn be-btn--primary" data-panel-trigger
            aria-haspopup="true" aria-expanded="false" aria-label="Datensatz: Art wählen" title="Datensatz: Art wählen">
        <svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-plus"/></svg>
        <span class="be-btn__label">Datensatz</span>
        <span class="be-caret be-shell-add__chevron" aria-hidden="true"></span>
    </button>
    <div class="be-shell-add__panel" hidden data-panel role="menu" aria-label="Marketing-Datensätze hinzufügen">
        <a class="be-shell-add__item" role="menuitem" href="<?= e($add) ?>" data-window-open="<?= e($add) ?>" data-origin="<?= e($origin) ?>">
            <svg class="be-icon" width="13" height="13" aria-hidden="true"><use href="#icon-plus"/></svg> Datensatz
        </a>
        <a class="be-shell-add__item" role="menuitem" href="<?= e($import) ?>" data-window-open="<?= e($import) ?>" data-origin="<?= e($origin) ?>">
            <svg class="be-icon" width="13" height="13" aria-hidden="true"><use href="#icon-upload"/></svg> Adressen einfügen / CSV importieren …
        </a>
    </div>
</div>
