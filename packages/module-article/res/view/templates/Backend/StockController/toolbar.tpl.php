<?php
/**
 * Lager › Bestand — the toolbar (hc2, backend-screen.md §0; board «Lager · 1» B1): three filters as
 * single selects side by side (table rule 6) — «Warengruppe» (the module's shared tree picker over
 * the extra `group`, a group WITH its sub-groups, as the article list), «Bestand» (Alle · negativ) and
 * «Status» (starts on «Aktive»), the shared `partials/listFilter`. The help closes the row on its own
 * (HELP-003). Added by `listAction()` for the page only. After the filters the tool «Bestand per
 * Stichtag …» (plan §8 B7, stage 6): a window, preset with the product group of the filter.
 *
 * @var \Z77\Module\Article\Services\ProductGroupTree $tree
 * @var \Z77\Shared\Listing\ListState $state
 * @var int|null $group
 * @var string $actionBase
 */
use Z77\Module\Article\Ui\StockListing;

if (!isset($tree, $state)) { return; }
$listUrl = ($actionBase ?? \Z77\Module\Article\Ui\StockLayout::BASE) . '/list';
?>
<?= $this->partial('partials/productGroupPicker', [
    'tree'  => $tree,
    'id'    => 'stock-group-picker',
    'group' => $group ?? null,
    'href'  => static fn(int|string|null $id): string => rtrim($listUrl . '?' . $state->query(['group' => $id]), '?'),
], 'Z77\Module\Article') ?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'stock', 'label' => 'Bestand', 'options' => StockListing::STOCK_FILTER, 'action' => $listUrl], 'Z77\\Shared') ?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'active', 'label' => 'Status', 'options' => StockListing::ACTIVE_FILTER, 'action' => $listUrl], 'Z77\\Shared') ?>
<?php $atDateUrl = ($actionBase ?? \Z77\Module\Article\Ui\StockLayout::BASE) . '/at-date' . (($group ?? null) !== null ? '?group=' . (int) $group : ''); ?>
<a class="be-btn be-btn--ghost be-btn--sm" href="<?= e($atDateUrl) ?>" data-window-open="<?= e($atDateUrl) ?>">Bestand per Stichtag …</a>
