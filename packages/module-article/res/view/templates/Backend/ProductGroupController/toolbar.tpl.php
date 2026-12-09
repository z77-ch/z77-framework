<?php
/**
 * Warengruppen — the toolbar (hc2, the module fragment convention of backend-screen.md §0): the
 * filter «Aktive ▾» (the shared `partials/listFilter` over the extra `active`, table rule 6 — it
 * starts on «Aktive»), as the chart of accounts has it (owner 2026-12-09, hierarchies search like
 * a list; the contact list's toolbar shape). No search field: searching is per field in the tree's
 * head. The help closes the row on its own (HELP-003). Added by `listAction()` for the page only,
 * and not on an empty tree.
 *
 * @var \Z77\Module\Article\Services\ProductGroupTree $tree
 * @var \Z77\Shared\Listing\ListState $state
 * @var string $actionBase
 */
use Z77\Module\Article\Ui\ProductGroupListing;

if (!isset($state, $tree) || $tree->isEmpty()) { return; }
$listUrl = ($actionBase ?? \Z77\Module\Article\Ui\ProductGroupLayout::BASE) . '/list';
?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'active', 'label' => 'Status', 'options' => ProductGroupListing::ACTIVE_FILTER, 'action' => $listUrl], 'Z77\\Shared') ?>
