<?php
/**
 * Action cell (hc1) of Newsletter › Newsletter — the entry's most frequent action as a SPLIT
 * picker (backend-screen.md §2, board «Newsletter · 1»): «+ Wie letzter Newsletter | ▾». The
 * everyday case is the main part — content, source and parameters of the newest newsletter copied,
 * title and date new. The menu: the default first («Wie letzter Newsletter · Standard»), «Leer»,
 * «Aus Vorlage …» and «Aus Newsletter …» (a chooser window over the list).
 *
 * Each opens the NEW newsletter as a window over the list (`add?from=…`, `data-window-open`) —
 * UNSAVED: nothing is written before its first «Speichern» (owner 2026-12-08, «Weg 1»); × on an
 * untouched window leaves nothing behind. The origin names the list region, so the save reloads
 * it. Without the script the links open the window as a page. Added by the trait.
 *
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Newsletter\Ui\NewsletterLayout::BASE;
$last       = $actionBase . '/add?from=last';
$empty      = $actionBase . '/add?from=empty';
$origin     = 'region:' . \Z77\Module\Newsletter\Ui\NewsletterListing::definition()->region();
?>
<div class="be-shell-add be-shell-add--split" data-panel-root>
    <div class="be-shell-add__main">
        <a class="be-btn be-btn--primary" href="<?= e($last) ?>" data-window-open="<?= e($last) ?>" data-origin="<?= e($origin) ?>" title="Neuer Newsletter wie der letzte — Inhalt, Empfänger und Parameter kopiert, Titel neu">
            <svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-plus"/></svg>
            <span class="be-btn__label">Wie letzter Newsletter</span>
        </a>
    </div>
    <button type="button" class="be-btn be-btn--primary be-shell-add__toggle" data-panel-trigger
            aria-haspopup="true" aria-expanded="false" aria-label="Neuer Newsletter — wählen" title="Neuer Newsletter — wählen">
        <svg class="be-icon be-shell-add__chevron" width="10" height="10" aria-hidden="true"><use href="#icon-chevron-down"/></svg>
    </button>
    <div class="be-shell-add__panel" hidden data-panel role="menu" aria-label="Neuer Newsletter">
        <a class="be-shell-add__item" role="menuitem" href="<?= e($last) ?>" data-window-open="<?= e($last) ?>" data-origin="<?= e($origin) ?>">Wie letzter Newsletter · Standard</a>
        <a class="be-shell-add__item" role="menuitem" href="<?= e($empty) ?>" data-window-open="<?= e($empty) ?>" data-origin="<?= e($origin) ?>">Leer</a>
        <a class="be-shell-add__item" role="menuitem" href="<?= e($actionBase) ?>/choose?kind=template" data-window-open="<?= e($actionBase) ?>/choose?kind=template" data-origin="<?= e($origin) ?>">Aus Vorlage …</a>
        <a class="be-shell-add__item" role="menuitem" href="<?= e($actionBase) ?>/choose?kind=newsletter" data-window-open="<?= e($actionBase) ?>/choose?kind=newsletter" data-origin="<?= e($origin) ?>">Aus Newsletter …</a>
    </div>
</div>
