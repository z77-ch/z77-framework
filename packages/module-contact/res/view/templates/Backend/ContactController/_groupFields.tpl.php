<?php
/**
 * The block «Gruppen» of the contact dialog (contact-groups-bauplan.md §6.3, ui-patterns K4) — in
 * the RIGHT column under «Rollen». ALWAYS COLLAPSED when the dialog opens, on «add» and «edit»,
 * with or without groups (owner 2026-12-08, board «Kontaktgruppen» — a long tree would make the
 * dialog scroll forever). Its head line shows the assignment as text: «Gruppen · keine» or the
 * PATHS of the ticked groups in tree order («Kunden › Schweiz › Deutsch, Partner» — plan D8);
 * the server renders it, so it follows the ticks after a save, not while ticking.
 *
 * The disclosure is the form's checkbox mechanism `.be-reveal` (css-backend.md — no `<details>`,
 * no script): a toggle WITHOUT a name (it opens the panel, it is no field — nothing posts, the
 * dirty check skips it), the head as its `<label>`, the panel a sibling. Inside: one `.be-choice`
 * per group in tree order, indented by depth (`--node-depth`), `groups[<id>]` with a hidden `0`
 * before the box `1` — so a plain form posts every group too, and the trait knows the section was
 * there ({@see \Z77\Module\Contact\Ui\ContactControllerTrait} `chosenGroups()`). The ticks are
 * FIELDS of the ONE form: saved with «Speichern», discarded by closing the dialog (×, Esc). No hint text — the
 * explanation is the help section `groups` of `list.help`. Not rendered while no group exists.
 *
 * @var \Z77\Module\Contact\Services\ContactGroupTree $tree
 * @var list<int> $checked  the ticks shown (stored, or posted after a refusal)
 */
if (!isset($tree) || $tree->isEmpty()) {
    return;
}
$checked = array_flip(array_map('intval', $checked ?? []));
$paths   = [];
foreach ($tree->rows() as $row) {
    $id = (int) $row['group']->getId();
    if (isset($checked[$id])) {
        $paths[] = $tree->path($id);
    }
}
?>
<div class="be-form__block be-reveal">
    <input class="be-reveal__toggle" type="checkbox" id="contact-groups-toggle" aria-controls="contact-groups-panel" data-help-key="groups">
    <label class="be-form__reveal-head" for="contact-groups-toggle">
        <span class="be-list__section-title">Gruppen</span>
        <span class="be-form__reveal-summary"><?= $paths === [] ? 'keine' : e(implode(', ', $paths)) ?></span>
    </label>
    <div class="be-reveal__panel" id="contact-groups-panel" role="group" aria-label="Gruppen">
        <?php foreach ($tree->rows() as $row): $id = (int) $row['group']->getId(); ?>
        <div class="be-form__tree-choice" style="--node-depth: <?= (int) $row['depth'] ?>">
            <input type="hidden" name="groups[<?= $id ?>]" value="0">
            <label class="be-choice">
                <input type="checkbox" class="be-choice__input" name="groups[<?= $id ?>]" value="1" data-help-key="groups"<?= isset($checked[$id]) ? ' checked' : '' ?>>
                <span class="be-choice__label"><?= e($row['group']->getName()) ?></span>
            </label>
        </div>
        <?php endforeach; ?>
    </div>
</div>
