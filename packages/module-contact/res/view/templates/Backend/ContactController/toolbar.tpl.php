<?php
/**
 * Kontakte — the toolbar (hc2): the filters «Aktive ▾» and «Rolle ▾» (backend-screen.md §4 table
 * rule 6, ui-patterns K1) — the shared `Z77\Shared` `partials/listFilter`, links over the list's
 * extras `active` and `role` ({@see \Z77\Module\Contact\Ui\ContactListing}). «Rolle ▾» only when
 * a registered role can list its holders. No search field: searching is per column (rule 4). The
 * list's help closes the row on its own (HELP-003). Added by `listAction()` for the page only.
 *
 * @var \Z77\Shared\Listing\ListState $state
 * @var array<string, string> $roleOptions  value → label, [] = no role filter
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
