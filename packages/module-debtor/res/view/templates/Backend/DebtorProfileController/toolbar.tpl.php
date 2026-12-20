<?php
/**
 * Debtor master data — the toolbar (hc2): the filters «Status ▾» (the active state) and «Kontakte ▾»
 * (only debtors · only contacts without a debtor · all), the shared `Z77\Shared`
 * `partials/listFilter` over the list's extras `active` and `debtor`
 * ({@see \Z77\Module\Debtor\Ui\DebtorProfileListing}; «Status» rests on «Alle», «Kontakte» on «nur Debitoren»). No search field:
 * searching is per column (backend-screen.md §4 table rule 4). The list's help closes the row on its
 * own (HELP-003). Added by `listAction()` for the page only.
 *
 * @var \Z77\Shared\Listing\ListState $state
 * @var string $actionBase
 */
use Z77\Module\Debtor\Ui\DebtorProfileListing;

if (!isset($state)) { return; }
$listUrl = ($actionBase ?? \Z77\Module\Debtor\Ui\DebtorProfileLayout::BASE) . '/list';
?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'active', 'label' => 'Status', 'options' => DebtorProfileListing::ACTIVE_FILTER, 'action' => $listUrl], 'Z77\\Shared') ?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'debtor', 'label' => 'Kontakte', 'options' => DebtorProfileListing::DEBTOR_FILTER, 'action' => $listUrl], 'Z77\\Shared') ?>
