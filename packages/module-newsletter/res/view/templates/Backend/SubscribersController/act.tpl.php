<?php
/**
 * Newsletter › Marketing-Datensätze — the action cell (hc1): the SPLIT picker «+ Datensatz | ▾»
 * (board `MarketingDatensaetze`, backend-screen.md §2 — one of several kinds is the everyday one). The main
 * part opens the record WINDOW (ADR-047, `data-window-open`) and names what it does; the narrow
 * chevron part opens the menu with both kinds, the default first: «Marketing-Datensatz», «Adressen einfügen /
 * CSV importieren …». On a phone the cell is ONE square with the chevron — the menu carries the
 * default. The origin names the list region of the page, so a save reloads it.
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
<div class="be-shell-add be-shell-add--split" data-panel-root>
    <div class="be-shell-add__main">
        <a class="be-btn be-btn--primary" href="<?= e($add) ?>" data-window-open="<?= e($add) ?>" data-origin="<?= e($origin) ?>" title="Marketing-Datensatz hinzufügen">
            <svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-plus"/></svg>
            <span class="be-btn__label">Datensatz</span>
        </a>
    </div>
    <button type="button" class="be-btn be-btn--primary be-shell-add__toggle" data-panel-trigger
            aria-haspopup="true" aria-expanded="false" aria-label="Weitere Arten" title="Weitere Arten">
        <svg class="be-icon be-shell-add__chevron" width="10" height="10" aria-hidden="true"><use href="#icon-chevron-down"/></svg>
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
