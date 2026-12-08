<?php
/**
 * Adresstypen — the toolbar (hc2): the filter «Aktive ▾» (backend-screen.md §4 table rule 6 —
 * types can be inactive, so the active-state filter is there and starts on «Aktive»). The shared
 * `Z77\Shared` `partials/listFilter` (ui-patterns K1): links over the list's extra `active`
 * ({@see \Z77\Module\Contact\Ui\AddressTypeListing::ACTIVE_FILTER}), no form, no script of its own.
 * The list's help closes the row on its own (HELP-003). Added by `listAction()` for the page only.
 *
 * @var \Z77\Shared\Listing\ListState $state
 * @var string $actionBase
 */
use Z77\Module\Contact\Ui\AddressTypeListing;

if (!isset($state)) { return; }
$listUrl = ($actionBase ?? '/backend/contact/address-type') . '/list';
?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'active', 'label' => 'Status', 'options' => AddressTypeListing::ACTIVE_FILTER, 'action' => $listUrl], 'Z77\\Shared') ?>
