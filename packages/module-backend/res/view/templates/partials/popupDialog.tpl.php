<?php
/**
 * The popup's dialog — frame, corner controls, empty body (core.js «popup channel»). Both skeletons
 * render it, so a dialog looks the same everywhere:
 *
 *  - html-shell-skeleton: the page's popup itself (`data-z77-popup`);
 *  - html-bare-skeleton: `pattern` — never opened. The popup there is the page body, and core.js
 *    copies this dialog when an answer asks for a popup above a window (the popup stack, ADR-047
 *    addendum 2026-12-30). It must stand AFTER the page body: a command's `[data-z77-popup-body]`
 *    means the first one in the document.
 *
 * @var bool|null $pattern
 */
$pattern = !empty($pattern);
?>
<dialog <?= $pattern ? '' : 'id="z77-popup" ' ?>class="be-modal" <?= $pattern ? 'data-z77-popup-pattern' : 'data-z77-popup' ?>>
    <div class="be-modal__inner">
        <?php /* «?» left of ⤢ (ui-patterns U2, owner 2026-12-07): opens the help ABOVE the dialog, at the
                 section of the field focused last — the shell trigger's ringed «?». `hidden` until
                 core.js finds a help that applies to the dialog's fields (none on a plain question);
                 always the classic help, also with the KI-Assistent configured (no `data-kibot-open`). */ ?>
        <button type="button" class="be-modal__help" data-help-open data-popup-help hidden aria-label="Hilfe (F1)" title="Hilfe (F1)"><span aria-hidden="true">?</span></button>
        <button type="button" class="be-modal__fullscreen" data-popup-fullscreen aria-label="Vollbild umschalten" title="Vollbild">
            <svg class="be-icon be-modal__fs-icon be-modal__fs-icon--expand" width="15" height="15" aria-hidden="true"><use href="#icon-maximize"/></svg>
            <svg class="be-icon be-modal__fs-icon be-modal__fs-icon--compress" width="15" height="15" aria-hidden="true"><use href="#icon-minimize"/></svg>
        </button>
        <?php /* × like a window's title bar (owner 2026-10-22): a dialog closes on × or Esc at once,
                 without a question — only a WINDOW with entered data asks (core.js «windows»). */ ?>
        <button type="button" class="be-modal__close" data-popup-close aria-label="Schliessen" title="Schliessen">
            <svg class="be-icon" width="15" height="15" aria-hidden="true"><use href="#icon-x"/></svg>
        </button>
        <div class="z77-popup__body" data-z77-popup-body></div>
    </div>
</dialog>
