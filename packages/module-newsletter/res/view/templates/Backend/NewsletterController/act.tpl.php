<?php
/**
 * Action cell (hc1) of Newsletter › Newsletter — the entry's most frequent action as a SPLIT
 * picker (backend-screen.md §2, board «Newsletter · 1»): «+ Wie letzter Newsletter | ▾». The
 * everyday case is the main part — content, source and parameters of the newest newsletter copied,
 * title and date new. The menu: the default first («Wie letzter Newsletter · Standard»), «Leer»,
 * «Aus Vorlage …» and «Aus Newsletter …» (a chooser window over the list).
 *
 * The POSTs answer by opening the new draft as a window over the list (`open-window`) and reloading
 * the list. Added by the trait.
 *
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Newsletter\Ui\NewsletterLayout::BASE;
$create     = $actionBase . '/create';
?>
<div class="be-shell-add be-shell-add--split" data-panel-root>
    <form class="be-shell-add__main" data-fetch-post="<?= e($create) ?>">
        <input type="hidden" name="from" value="last">
        <button type="submit" class="be-btn be-btn--primary" title="Neuer Newsletter wie der letzte — Inhalt, Empfänger und Parameter kopiert, Titel neu">
            <svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-plus"/></svg>
            <span class="be-btn__label">Wie letzter Newsletter</span>
        </button>
    </form>
    <button type="button" class="be-btn be-btn--primary be-shell-add__toggle" data-panel-trigger
            aria-haspopup="true" aria-expanded="false" aria-label="Neuer Newsletter — wählen" title="Neuer Newsletter — wählen">
        <svg class="be-icon be-shell-add__chevron" width="10" height="10" aria-hidden="true"><use href="#icon-chevron-down"/></svg>
    </button>
    <div class="be-shell-add__panel" hidden data-panel role="menu" aria-label="Neuer Newsletter">
        <form data-fetch-post="<?= e($create) ?>">
            <input type="hidden" name="from" value="last">
            <button type="submit" class="be-shell-add__item" role="menuitem">Wie letzter Newsletter · Standard</button>
        </form>
        <form data-fetch-post="<?= e($create) ?>">
            <input type="hidden" name="from" value="empty">
            <button type="submit" class="be-shell-add__item" role="menuitem">Leer</button>
        </form>
        <a class="be-shell-add__item" role="menuitem" href="<?= e($actionBase) ?>/choose?kind=template" data-window-open="<?= e($actionBase) ?>/choose?kind=template">Aus Vorlage …</a>
        <a class="be-shell-add__item" role="menuitem" href="<?= e($actionBase) ?>/choose?kind=newsletter" data-window-open="<?= e($actionBase) ?>/choose?kind=newsletter">Aus Newsletter …</a>
    </div>
</div>
