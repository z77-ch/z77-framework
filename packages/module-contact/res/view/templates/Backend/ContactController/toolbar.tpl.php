<?php
/**
 * Kontakte — the toolbar (hc2): the filters «Aktive ▾», «Rolle ▾» and «Gruppe ▾» (backend-screen.md
 * §4 table rule 6, ui-patterns K1 / K4) — the shared `Z77\Shared` `partials/listFilter`, links over
 * the list's extras `active`, `role` and `group` ({@see \Z77\Module\Contact\Ui\ContactListing}).
 * «Rolle ▾» only when a registered role can list its holders; «Gruppe ▾» only while a contact group
 * exists — a TREE (`parents`): the picker shows the levels, a chosen group includes its sub-groups.
 * No search field: searching is per column (rule 4). The list's help closes the row on its own
 * (HELP-003). Added by `listAction()` for the page only.
 *
 * @var \Z77\Shared\Listing\ListState $state
 * @var array<string, string> $roleOptions  value → label, [] = no role filter
 * @var array<string, string> $groupOptions  value → group name in tree order, [] = no group filter
 * @var array<string, string|null> $groupParents  value → its parent's value (null = a root)
 * @var string $actionBase
 */
use Z77\Module\Contact\Ui\ContactListing;

if (!isset($state)) { return; }
$listUrl = ($actionBase ?? '/backend/contact/contact') . '/list';
?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'active', 'label' => 'Status', 'options' => ContactListing::ACTIVE_FILTER, 'action' => $listUrl], 'Z77\\Shared') ?>
<?php if (($roleOptions ?? []) !== []): ?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'role', 'label' => 'Rolle', 'options' => $roleOptions, 'action' => $listUrl], 'Z77\\Shared') ?>
<?php endif; ?>
<?php if (($groupOptions ?? []) !== []): ?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'group', 'label' => 'Gruppe', 'options' => $groupOptions, 'parents' => $groupParents ?? [], 'action' => $listUrl], 'Z77\\Shared') ?>
<?php endif; ?>
