<?php
/**
 * Stammdaten › Auftragswesen › Warengruppen (plan §4b A1) — a HIERARCHY that searches like a list
 * (backend-screen.md §4, the addendum of 2026-12-09; the chart of accounts' pattern, financial.md
 * «The chart screen»): the tree table of the standard list (`.be-list__table--tree`, LIST-TREE-001)
 * with the head «Aktiv» · (⋮) · «Name» · «Vorgabe» · «Artikel» — the kernel's
 * `partials/listHead` without sort links (a tree keeps its order) and `partials/listFind`: a click
 * on a group's name, or the magnifier of the head, opens the search «Name». No search field, no
 * «Spalten».
 *
 * Every group is a HEADING in the chart's sense (a group of groups; the articles are not rows of
 * this tree): always open (`be-list__item--open`), no chevron, no «Alle öffnen». A group with
 * sub-groups carries the heading's weight (`--group --l1`); the levels are indented one step each
 * (`be-list__cell--depth`, LIST-TREE-001). What is shown is decided on the server
 * ({@see \Z77\Module\Article\Ui\ProductGroupListing::search()}, the shared `TreeSearch`): the filter
 * «Aktive ▾» (toolbar) and the column search — the hits with their path, a hit group with its
 * sub-groups. The table states its active-state filter (`data-active-filter`,
 * LIST-INACTIVE-STRIKE-001): under «Alle» an inactive row is muted and its name struck through.
 *
 * The tree is a FETCH REGION (`product-group-list`): a search reloads only this part, and a save in
 * the group window, a switch and a delete reload it from its own address — the filter and the
 * search stay. No CSS and no JavaScript of its own. One row = `_row`.
 *
 * @var \Z77\Module\Article\Services\ProductGroupTree $tree
 * @var array<int, int> $counts  group id → articles hanging DIRECTLY on it
 * @var \Z77\Shared\Listing\ListState $state     optional — default: the list at rest
 * @var \Z77\Shared\Listing\TreeSearch $search   optional — default: `ProductGroupListing::search()` of $state
 * @var string $actionBase
 * @var string $articleList  the article list URL (the count links there, `?group=`)
 */
use Z77\Module\Article\Ui\ProductGroupLayout;
use Z77\Module\Article\Ui\ProductGroupListing;

$actionBase  = $actionBase ?? ProductGroupLayout::BASE;
$articleList = $articleList ?? \Z77\Module\Article\Ui\ArticleLayout::BASE . '/list';
$counts      = $counts ?? [];
$state       = $state ?? ProductGroupListing::definition()->read([]);
$definition  = $state->definition;
$search      = $search ?? ProductGroupListing::search($tree, $state);
$filter      = $state->extra('active');
$listUrl     = $actionBase . '/list';
// A write reloads the region from its own address — the page's filter and search ride along.
$regionSrc   = rtrim($listUrl . '?' . $state->query(), '?');
$total       = $search->total();
$unit        = $search->isSearching() ? 'Treffer' : 'Warengruppen';

// The children of each group in tree order (rows() is tree order: a parent before its children).
$children = [];
$roots    = [];
foreach ($tree->rows() as $row) {
    $id     = (int) $row['group']->getId();
    $parent = $row['group']->getParentId();
    $children[$id] ??= [];
    if ($parent !== null && $tree->find($parent) !== null) {
        $children[$parent][] = $id;
    } else {
        $roots[] = $id;
    }
}

/** One group and, below it, its shown sub-groups — the item holds its row and its child items. */
$renderItems = function (array $ids, int $depth) use (&$renderItems, $tree, $search, $children, $counts, $definition, $actionBase, $articleList): string {
    $html = '';
    foreach ($ids as $id) {
        if (!$search->shows($id)) {
            continue;
        }
        $shown = array_values(array_filter($children[$id] ?? [], $search->shows(...)));
        $html .= '<div class="be-list__item' . ($shown !== [] ? ' be-list__item--open' : '') . '">';
        $html .= $this->partial('Backend/ProductGroupController/_row', [
            'group'       => $tree->find($id),
            'depth'       => $depth,
            'children'    => count($children[$id] ?? []),
            'products'    => (int) ($counts[$id] ?? 0),
            'within'      => array_sum(array_map(static fn(int $g) => (int) ($counts[$g] ?? 0), $tree->subtreeIds($id))),
            'definition'  => $definition,
            'actionBase'  => $actionBase,
            'articleList' => $articleList,
        ], 'Z77\\Module\\Article');
        $html .= $renderItems($shown, $depth + 1);
        $html .= '</div>';
    }

    return $html;
};
$rows = $renderItems($roots, 0);
?>
<div class="be-list" data-fetch-region="<?= e(ProductGroupLayout::REGION) ?>" data-fetch-region-src="<?= e($regionSrc) ?>">
    <div class="be-list__section">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <h2 class="be-list__section-title">Warengruppen</h2>
            <span class="be-list__section-badge" title="<?= e($unit) ?>"><?= $search->isSearching() ? $total . ' Treffer' : $total ?></span>
        </div>
        <?php if ($tree->isEmpty()): ?>
        <p class="be-list__empty">Noch keine Warengruppe.</p>
        <?php else: ?>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--tree" style="<?= e($definition->style()) ?>" data-entity-list="product-group" data-active-filter="<?= e($filter) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl, 'sortable' => false], 'Z77\\Shared') ?>
                <?= $rows ?>
            </div>
        </div>
        <?php if ($rows === ''): ?>
        <p class="be-list__empty"><?= e($search->isSearching() ? 'Keine Warengruppe gefunden.' : 'Keine Warengruppe in dieser Auswahl.') ?></p>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
