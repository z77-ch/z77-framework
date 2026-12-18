<?php
/**
 * Lager › Bewegungen — the toolbar (hc2; board «Lager · 2» B2): the filters «Art» (the shared
 * `partials/listFilter` over the extra `kind` — «Alle», each source by its word, the manual kinds) and
 * «Warengruppe» (the module's shared tree picker over `group`, a group WITH its sub-groups). Article
 * and period are searched in their column (Art.-Nr., Zeitpunkt), not filtered. The help closes the
 * row on its own (HELP-003). Added by `listAction()` for the page only.
 *
 * @var array<string, string> $kinds  the filter's options
 * @var \Z77\Module\Article\Services\ProductGroupTree $tree
 * @var \Z77\Shared\Listing\ListState $state
 * @var int|null $group
 * @var string $actionBase
 */
if (!isset($tree, $state, $kinds)) { return; }
$listUrl = ($actionBase ?? \Z77\Module\Article\Ui\StockLayout::MOVEMENTS_BASE) . '/list';
?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'kind', 'label' => 'Art', 'options' => $kinds, 'action' => $listUrl], 'Z77\\Shared') ?>
<?= $this->partial('partials/productGroupPicker', [
    'tree'  => $tree,
    'id'    => 'stock-movement-group-picker',
    'group' => $group ?? null,
    'href'  => static fn(int|string|null $id): string => rtrim($listUrl . '?' . $state->query(['group' => $id]), '?'),
], 'Z77\Module\Article') ?>
