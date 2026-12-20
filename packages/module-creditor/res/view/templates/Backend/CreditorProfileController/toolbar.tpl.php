<?php
/**
 * Kreditoren — the toolbar (hc2): the filter «Aktive ▾» (backend-screen.md §4 table rule 6), the
 * shared `Z77\Shared` `partials/listFilter` over the list's extra `active`
 * ({@see \Z77\Module\Creditor\Ui\CreditorListing::ACTIVE_FILTER}), as on the contact list. No search
 * field: searching is per column (rule 4). The help closes the row on its own (HELP-003). Added by
 * `listAction()` for the page only.
 *
 * @var \Z77\Shared\Listing\ListState $state
 * @var string $actionBase
 */
use Z77\Module\Creditor\Ui\CreditorListing;

if (!isset($state)) { return; }
$listUrl = ($actionBase ?? \Z77\Module\Creditor\Ui\CreditorLayout::BASE) . '/list';
?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'active', 'label' => 'Status', 'options' => CreditorListing::ACTIVE_FILTER, 'action' => $listUrl], 'Z77\\Shared') ?>
