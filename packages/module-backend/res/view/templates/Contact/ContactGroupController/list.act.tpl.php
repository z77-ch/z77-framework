<?php
/**
 * Action cell (hc1, `{action}.act`) of `contact/contact-group/list` — ADR-033 rev. 2026-10-08: the
 * most frequent action of the entry, exactly one button: «+ Kontaktgruppe» — a group on the TOP
 * level (a sub-group is started from its parent's ⋮ «Untergruppe anlegen» or by choosing the
 * parent in the dialog). Create = `.be-btn--primary`; opens the MODAL group dialog. Below 767px
 * the cell is a square at the right end of the toolbar showing the icon alone; the word stays in
 * `.be-btn__label` (accessible name).
 *
 * Auto-loaded by BackendAbstractController::loadHeaderSlots().
 *
 * @var string $actionBase
 */
?>
<button type="button" class="be-btn be-btn--primary" data-fetch-get="<?= e(($actionBase ?? \Z77\Module\Contact\Ui\ContactGroupLayout::BASE) . '/add') ?>">
    <svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-plus"/></svg>
    <span class="be-btn__label">Kontaktgruppe</span>
</button>
