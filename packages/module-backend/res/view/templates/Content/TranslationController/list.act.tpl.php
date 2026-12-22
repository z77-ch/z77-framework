<?php
/**
 * Action cell (hc1, `{action}.act`) of `content/translation/list` — ADR-033 rev. 2026-10-08: a
 * PICKER «+ Eintrag ▾» (backend-screen.md §2, ACTION-PICKER-001, owner 2026-12-22), rendered inset
 * in the island accent by the shell. A click opens the menu with both add kinds, the everyday one
 * (the UI text) first; it never opens a dialog by itself.
 *
 * Uses the shared panel-toggle contract (data-panel-root / -trigger / -panel — panel-toggle.js is
 * loaded globally, binds automatically). Auto-loaded by BackendAbstractController::loadHeaderSlots().
 */
?>
<div class="be-shell-add" data-panel-root>
    <button type="button" class="be-btn be-btn--primary" data-panel-trigger
            aria-haspopup="true" aria-expanded="false" aria-label="Eintragsart wählen" title="Eintragsart wählen">
        <svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-plus"/></svg>
        <span class="be-btn__label">Eintrag</span>
        <span class="be-caret be-shell-add__chevron" aria-hidden="true"></span>
    </button>
    <div class="be-shell-add__panel" hidden data-panel role="menu" aria-label="Eintrag hinzufügen">
        <button type="button" class="be-shell-add__item" role="menuitem" data-fetch-get="/backend/content/translation/add?kind=ui">
            <svg class="be-icon" width="13" height="13" aria-hidden="true"><use href="#icon-type"/></svg> Texteintrag
        </button>
        <button type="button" class="be-shell-add__item" role="menuitem" data-fetch-get="/backend/content/translation/add?kind=slug">
            <svg class="be-icon" width="13" height="13" aria-hidden="true"><use href="#icon-link"/></svg> Slug-Eintrag
        </button>
    </div>
</div>
