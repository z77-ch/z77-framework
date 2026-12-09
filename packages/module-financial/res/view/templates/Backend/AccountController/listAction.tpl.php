<?php
/**
 * The chart of accounts (plan §5.1; board «Kontenplan», owner 2026-12-09) — a HIERARCHY that
 * searches like a list (backend-screen.md §4, the addendum of 2026-12-09): the tree table of the
 * standard list (`.be-list__table--tree`, LIST-TREE-001) with the standard head «Aktiv» · «Nr.» ·
 * «Bezeichnung» — the kernel's `partials/listHead` without sort links (a tree keeps its number
 * order) and `partials/listFind`: a click on an account's number or name, or the magnifier of the
 * head, opens the search of that field. The whole tree is a FETCH REGION (`account-tree-list`):
 * a search reloads only this part, the address follows.
 *
 * What is shown is decided on the server ({@see \Z77\Module\Financial\Ui\AccountTree::search()},
 * the shared `TreeSearch`): the open TAB (toolbar) — «Alle»: every class, each with its head
 * (number, name, count, its pencil); a class tab: that class's part WITHOUT a head repeating the tab
 * (LIST-TAB-TITLE-001) —, the filter «Aktive ▾», the column search (the hits with their path, the
 * groups above a hit open). A heading (a group of groups) is always open; a block (a group of
 * accounts) opens and closes with its disclosure input — CSS only, no script; «Alle öffnen»
 * (`open=all`) renders every block open.
 *
 * The table states its active-state filter (`data-active-filter`, LIST-INACTIVE-STRIKE-001): under
 * «Alle» an inactive row is muted and its name struck through, under «Inaktive» nothing is.
 *
 * While the chart is EMPTY the list offers «KMU-Kontenrahmen übernehmen» (owner, 2026-09-22) — and
 * only then; no tabs, no tools (board 4g). One row = `_row` (also the in-place answer of a save).
 *
 * @var \Z77\Module\Financial\Ui\AccountTree $tree
 * @var \Z77\Shared\Listing\TreeSearch $search
 * @var \Z77\Module\Financial\Entities\Account|null $class  the open tab's class, null = «Alle»
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var array<int, string> $locks  account id → the module that needs it (`AccountService::activeLocks()`, read once)
 * @var array<string,string> $typeLabels
 * @var string $actionBase  URL root of THIS mount
 * @var list<string> $vatAccounts  the mandator's VAT accounts under the lock today — read once, handed to every row
 * @var \DateTimeImmutable|null $vatFrom  «Abrechnung ab»
 */
use Z77\Module\Financial\Ui\AccountListing;
use Z77\Module\Financial\Ui\AccountTree;

$actionBase  = $actionBase ?? '/backend/finance/account';
$listUrl     = $actionBase . '/list';
$vatAccounts = $vatAccounts ?? [];
$vatFrom     = $vatFrom ?? null;
$locks       = $locks ?? [];
$filter      = $state->extra('active');
$openAll     = $state->extra('open') === AccountListing::OPEN_ALL;
$listQuery   = $state->query(AccountListing::VIEW_ONLY);
// The region reloads (after a save that reshapes the tree, `refresh-region`) from its own address:
// the page's state without «Alle öffnen» — core.js adds the groups open right now
// (`data-fetch-region-keep`), the answer the path to the row saved (owner 2026-12-09).
$regionSrc   = rtrim($listUrl . '?' . $state->query(['open' => ''] + AccountListing::VIEW_ONLY), '?');
$total       = $search->total();
$unit        = $search->isSearching() ? 'Treffer' : ($total === 1 ? 'Konto' : 'Konten');
$roots       = $class !== null ? $tree->children((int) $class->getId()) : $tree->roots();

/** One node and, below it, its shown children — the item holds its disclosure input, its row and its child items. */
$renderItems = function (array $ids) use (&$renderItems, $tree, $search, $openAll, $definition, $listQuery, $locks, $typeLabels, $actionBase, $vatAccounts, $vatFrom): string {
    $html = '';
    foreach ($ids as $id) {
        if (!$search->shows($id)) {
            continue;
        }
        $account    = $tree->account($id);
        $kind       = $tree->kind($id);
        $children   = array_values(array_filter($tree->children($id), $search->shows(...)));
        $expandable = $kind === AccountTree::BLOCK && $children !== [];
        $always     = $kind === AccountTree::CLASS_HEAD || $kind === AccountTree::HEADING;
        $html .= '<div class="be-list__item' . ($always ? ' be-list__item--open' : '') . '">';
        if ($expandable) {
            $html .= '<input class="be-list__disclosure-input" type="checkbox" id="account-open-' . $id . '" data-fetch-region-keep-value="' . $id . '"'
                . ' aria-label="' . e('Gruppe ' . $account->getNumber() . ' — ' . $account->getName() . ' aufklappen') . '"'
                . ($openAll || $search->opens($id) ? ' checked' : '') . '>';
        }
        $html .= $this->partial('Backend/AccountController/_row', [
            'account'     => $account,
            'kind'        => $kind,
            'level'       => $tree->level($id),
            'count'       => $search->count($id),
            'searching'   => $search->isSearching(),
            'expandable'  => $expandable,
            'deviating'   => $tree->deviatingType($id),
            'definition'  => $definition,
            'listQuery'   => $listQuery,
            'lockedBy'    => $locks[$id] ?? null,
            'typeLabels'  => $typeLabels,
            'actionBase'  => $actionBase,
            'vatAccounts' => $vatAccounts,
            'vatFrom'     => $vatFrom,
        ], 'Z77\\Module\\Financial');
        if ($kind !== AccountTree::LEAF) {
            $html .= $renderItems($children);
        }
        $html .= '</div>';
    }

    return $html;
};
$rows = $tree->isEmpty() ? '' : $renderItems($roots);
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>" data-fetch-region-src="<?= e($regionSrc) ?>" data-fetch-region-keep="<?= AccountListing::OPENED ?>">
    <div class="be-list__section" role="region" aria-label="Kontenplan">
        <?php if ($tree->isEmpty()): ?>
        <div data-entity-list="account">
            <p class="be-list__empty">Der Kontenplan ist leer.</p>
            <p>
                <button type="button" class="be-btn be-btn--primary" data-fetch-get="<?= e($actionBase) ?>/confirm-adopt-kmu-chart">KMU-Kontenrahmen übernehmen …</button>
            </p>
        </div>
        <?php else: ?>
        <div class="be-list__section-header">
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <span class="be-list__section-badge" title="<?= e($unit) ?>"><?= $total ?> <?= e($unit) ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--tree" style="<?= e($definition->style()) ?>" data-entity-list="account" data-active-filter="<?= e($filter) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl, 'sortable' => false], 'Z77\\Shared') ?>
                <?= $rows ?>
            </div>
        </div>
        <?php if ($rows === ''): ?>
        <p class="be-list__empty"><?= e($search->isSearching() ? 'Kein Konto gefunden.' : 'Kein Konto in dieser Auswahl.') ?></p>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
