<?php
/**
 * Content-header middle slot (hc2) of «Anmeldeprotokoll»: the filters «Ergebnis» and «Bereich» over
 * the list's extras `result` and `realm` (backend-screen.md §4 table rule 6: the columns do not
 * change, so filters, not tabs). Loaded by convention (BackendAbstractController::loadHeaderSlots()),
 * page request only.
 *
 * @var \Z77\Shared\Listing\ListState $state
 */
use Z77\Module\Backend\Ui\System\AccessLogListing;

$listUrl = '/backend/system/access-log/list';
?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'result', 'label' => 'Ergebnis', 'options' => AccessLogListing::RESULTS, 'action' => $listUrl], 'Z77\\Shared') ?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'realm', 'label' => 'Bereich', 'options' => AccessLogListing::REALMS, 'action' => $listUrl], 'Z77\\Shared') ?>
