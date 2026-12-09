<?php
/**
 * Kontenplan — the action cell (hc1, ADR-033 rev. 2026-10-08): «+ Konto», the entry's most
 * frequent action. Create = `.be-btn--primary` with the plus glyph; the word in `.be-btn__label`
 * (on a phone the cell shows the glyph alone, the word stays the accessible name). It opens the
 * account WINDOW «Konto anlegen» (`data-window-open`, ADR-047; the href stays for a page without
 * the script). Part of the fragment: the trait's `listAction()` adds it to the shell slot with
 * `addPartials()` — the fragment owns its header slots, so they come along wherever it is mounted
 * (ADR-018, Rule 8; financial.md). «KMU-Kontenrahmen übernehmen» is not here: it is offered in the
 * list body, and only while the chart is empty.
 *
 * @var string $actionBase
 */
$addUrl = ($actionBase ?? '/backend/finance/account') . '/add';
?>
<a class="be-btn be-btn--primary" href="<?= e($addUrl) ?>" data-window-open="<?= e($addUrl) ?>">
    <svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-plus"/></svg>
    <span class="be-btn__label">Konto</span>
</a>
