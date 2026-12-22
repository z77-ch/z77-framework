<?php
/**
 * Action cell (hc1) of Newsletter › Newsletter — a PICKER «+ Newsletter ▾» (backend-screen.md §2,
 * ACTION-PICKER-001: a click opens the choice, it never starts a kind by itself, owner 2026-12-22).
 * The menu: «Wie letzter Newsletter» first (the everyday case: content, source and parameters of
 * the newest newsletter copied, title and date new), «Leer», «Aus Vorlage …» and «Aus Newsletter …»
 * (a chooser window over the list).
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
<div class="be-shell-add" data-panel-root>
    <button type="button" class="be-btn be-btn--primary" data-panel-trigger
            aria-haspopup="true" aria-expanded="false" aria-label="Neuer Newsletter: wählen" title="Neuer Newsletter: wählen">
        <svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-plus"/></svg>
        <span class="be-btn__label">Newsletter</span>
        <span class="be-caret be-shell-add__chevron" aria-hidden="true"></span>
    </button>
    <div class="be-shell-add__panel" hidden data-panel role="menu" aria-label="Neuer Newsletter">
        <a class="be-shell-add__item" role="menuitem" href="<?= e($last) ?>" data-window-open="<?= e($last) ?>" data-origin="<?= e($origin) ?>">Wie letzter Newsletter</a>
        <a class="be-shell-add__item" role="menuitem" href="<?= e($empty) ?>" data-window-open="<?= e($empty) ?>" data-origin="<?= e($origin) ?>">Leer</a>
        <a class="be-shell-add__item" role="menuitem" href="<?= e($actionBase) ?>/choose?kind=template" data-window-open="<?= e($actionBase) ?>/choose?kind=template" data-origin="<?= e($origin) ?>">Aus Vorlage …</a>
        <a class="be-shell-add__item" role="menuitem" href="<?= e($actionBase) ?>/choose?kind=newsletter" data-window-open="<?= e($actionBase) ?>/choose?kind=newsletter" data-origin="<?= e($origin) ?>">Aus Newsletter …</a>
    </div>
</div>
