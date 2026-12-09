<?php
/**
 * Stammdaten › Kontakte › Kontaktgruppen (contact-groups-bauplan.md §6.2, ui-patterns K4) — a
 * HIERARCHY that searches like a list (backend-screen.md §4, the addendum of 2026-12-09; the chart
 * of accounts' pattern, financial.md «The chart screen»): the tree table of the standard list
 * (`.be-list__table--tree`, LIST-TREE-001) with the head (⋮) · «Name» · «Kürzel» · «Kontakte» — the
 * kernel's `partials/listHead` without sort links (a tree keeps its order) and `partials/listFind`:
 * a click on a group's name or Kürzel, or the magnifier of the head, opens the search of that
 * field. No search field, no «Spalten».
 *
 * Every group is a HEADING in the chart's sense (a group of groups; the contacts are not rows of
 * this tree): always open (`be-list__item--open`), no chevron, no «Alle öffnen». A group with
 * sub-groups carries the heading's weight (`--group --l1`); the levels are indented one step each
 * (`be-list__cell--depth`, LIST-TREE-001). What is shown is decided on the server
 * ({@see \Z77\Module\Contact\Ui\ContactGroupListing::search()}, the shared `TreeSearch`): the hits
 * with their path, a hit group with its sub-groups.
 *
 * The tree is a FETCH REGION ({@see \Z77\Module\Contact\Ui\ContactGroupLayout::REGION}): a search
 * reloads only this part, and every write (dialog, delete) reloads it from its own address — the
 * search stays. No CSS and no JavaScript of its own; no hint text. One row = `_row`.
 *
 * @var \Z77\Module\Contact\Services\ContactGroupTree $tree
 * @var array<int, int> $totals  group id → DISTINCT contacts incl. sub-groups (memberTotals())
 * @var \Z77\Shared\Listing\ListState $state       optional — default: the list at rest
 * @var \Z77\Shared\Listing\TreeSearch $search     optional — default: `ContactGroupListing::search()` of $state
 * @var string $actionBase
 * @var string $contactList  the contact list URL (the count links there, filtered by the group)
 */
use Z77\Module\Contact\Ui\ContactGroupLayout;
use Z77\Module\Contact\Ui\ContactGroupListing;

$actionBase  = $actionBase ?? ContactGroupLayout::BASE;
$contactList = $contactList ?? '/backend/contact/contact/list';
$totals      = $totals ?? [];
$state       = $state ?? ContactGroupListing::definition()->read([]);
$definition  = $state->definition;
$search      = $search ?? ContactGroupListing::search($tree, $state);
$listUrl     = $actionBase . '/list';
// A write reloads the region from its own address — the page's search rides along.
$regionSrc   = rtrim($listUrl . '?' . $state->query(), '?');
$total       = $search->total();
$unit        = $search->isSearching() ? 'Treffer' : 'Kontaktgruppen';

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
$renderItems = function (array $ids, int $depth) use (&$renderItems, $tree, $search, $children, $totals, $definition, $actionBase, $contactList): string {
    $html = '';
    foreach ($ids as $id) {
        if (!$search->shows($id)) {
            continue;
        }
        $shown = array_values(array_filter($children[$id] ?? [], $search->shows(...)));
        $html .= '<div class="be-list__item' . ($shown !== [] ? ' be-list__item--open' : '') . '">';
        $html .= $this->partial('Backend/ContactGroupController/_row', [
            'group'       => $tree->find($id),
            'depth'       => $depth,
            'hasChildren' => ($children[$id] ?? []) !== [],
            'members'     => (int) ($totals[$id] ?? 0),
            'definition'  => $definition,
            'actionBase'  => $actionBase,
            'contactList' => $contactList,
        ], 'Z77\\Module\\Contact');
        $html .= $renderItems($shown, $depth + 1);
        $html .= '</div>';
    }

    return $html;
};
$rows = $renderItems($roots, 0);
?>
<div class="be-list" data-fetch-region="<?= e(ContactGroupLayout::REGION) ?>" data-fetch-region-src="<?= e($regionSrc) ?>">
    <div class="be-list__section">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <h2 class="be-list__section-title">Kontaktgruppen</h2>
            <span class="be-list__section-badge" title="<?= e($unit) ?>"><?= $search->isSearching() ? $total . ' Treffer' : $total ?></span>
        </div>
        <?php if ($tree->isEmpty()): ?>
        <p class="be-list__empty">Noch keine Kontaktgruppe.</p>
        <?php else: ?>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--tree" style="<?= e($definition->style()) ?>" data-entity-list="contactGroup">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl, 'sortable' => false], 'Z77\\Shared') ?>
                <?= $rows ?>
            </div>
        </div>
        <?php if ($rows === ''): ?>
        <p class="be-list__empty">Keine Kontaktgruppe gefunden.</p>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
