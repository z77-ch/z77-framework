<?php
/**
 * Stammdaten › Kontakte › Kontaktgruppen (contact-groups-bauplan.md §6.2, ui-patterns K4) — the
 * contact-group TREE in tree order, each level indented one step. Built on the backend's ONE tree
 * UI (`.be-tree--hub`, `--node-depth`, the Warengruppen shape) with the lead slot it has — the ⋮
 * alone (`be-tree--lead-menu`: a group has no switch, plan D3; no empty slot reserved). A tree,
 * not a table: indented levels, nothing to search per column — the exception to the table rule
 * contact.md names. One row = `_row`.
 *
 * The tree is a FETCH REGION ({@see \Z77\Module\Contact\Ui\ContactGroupLayout::REGION}): every
 * write (dialog, delete) reloads it. No CSS and no JavaScript of its own; no hint text.
 *
 * @var \Z77\Module\Contact\Services\ContactGroupTree $tree
 * @var array<int, int> $totals  group id → DISTINCT contacts incl. sub-groups (memberTotals())
 * @var string $actionBase
 * @var string $contactList  the contact list URL (the count links there, filtered by the group)
 */
use Z77\Module\Contact\Ui\ContactGroupLayout;

$actionBase = $actionBase ?? ContactGroupLayout::BASE;
$rows       = $tree->rows();
?>
<div class="be-list" data-fetch-region="<?= e(ContactGroupLayout::REGION) ?>" data-fetch-region-src="<?= e($actionBase . '/list') ?>">
    <div class="be-list__section">
        <div class="be-list__section-header">
            <h2 class="be-list__section-title">Kontaktgruppen</h2>
            <span class="be-list__section-badge" title="Kontaktgruppen"><?= count($rows) ?></span>
        </div>
        <div class="be-tree be-tree--hub be-tree--lead-menu" data-entity-list="contactGroup">
            <?php if ($rows === []): ?>
            <p class="be-list__empty">Noch keine Kontaktgruppe.</p>
            <?php endif; ?>
            <?php foreach ($rows as $row): $id = (int) $row['group']->getId(); ?>
            <?= raw($this->partial('Backend/ContactGroupController/_row', [
                'group'       => $row['group'],
                'depth'       => $row['depth'],
                'hasChildren' => count($tree->subtreeIds($id)) > 1,
                'members'     => (int) ($totals[$id] ?? 0),
                'actionBase'  => $actionBase,
                'contactList' => $contactList ?? '/backend/contact/contact/list',
            ], 'Z77\\Module\\Contact')) ?>
            <?php endforeach; ?>
        </div>
    </div>
</div>
