<?php
/**
 * One camt.054 message — the toolbar (hc2): the filter «Status» of its transactions (the shared
 * `partials/listFilter` over the extra `state`, backend-screen.md §4 table rule 6). Added by
 * `detailAction()` for the page only.
 *
 * @var \Z77\Shared\Listing\ListState $state
 * @var string $actionBase
 */
use Z77\Module\Debtor\Ui\BankTransactionListing;

$actionBase = $actionBase ?? '/backend/finance/bank-import';
?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'state', 'label' => 'Status', 'options' => BankTransactionListing::stateFilter(), 'action' => $actionBase . '/detail'], 'Z77\Shared') ?>
