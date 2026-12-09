<?php
namespace Z77\Module\Article\Ui;

use Z77\Module\Article\Services\ProductGroupTree,
    Z77\Shared\Listing\Column,
    Z77\Shared\Listing\ListDefinition,
    Z77\Shared\Listing\ListState,
    Z77\Shared\Listing\Parsers,
    Z77\Shared\Listing\TreeSearch
;

/**
 * The product groups as a HIERARCHY that searches like a list (backend-screen.md §4, the addendum
 * «hierarchies search like a list», owner 2026-12-09 — the chart of accounts' pattern, financial.md
 * «The chart screen»): the tree stays a tree — no sort, no paging, no «Spalten» —, but its state
 * is a standard list's state ({@see ListDefinition}):
 *
 *   - the head «Aktiv» · (⋮) · «Name» · «Vorgabe» · «Artikel»; «Name» searches
 *     through the column-search popup of the standard list (`partials/listFindPop`, opened by its
 *     magnifier or by a click on a group's name);
 *   - the extra `active` — the filter «Aktive ▾» (table rule 6: it starts on «Aktive»).
 *
 * The matching is the shared {@see TreeSearch}: «Name» by word parts, case-insensitive — a hit shows
 * its path, a hit group its sub-groups; server-side, the script never filters (Rule 7).
 */
final class ProductGroupListing
{
    /** The list's id — its form, its inputs (`product-group-f_name`), its region `product-group-list` = {@see ProductGroupLayout::REGION}. */
    public const ID = 'product-group';

    /** The filter «Aktive ▾» (table rule 6): value → label; the first is the default. */
    public const ACTIVE_FILTER = ['active' => 'Aktive', 'all' => 'Alle', 'inactive' => 'Inaktive'];

    /** Every group is shown — a tree is not paged; the bound only satisfies the definition. */
    private const PAGE_SIZE = 100000;

    public static function definition(): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::plain('Aktiv', '3.5rem'),
            Column::slot('Aktionen', '2rem'),
            // The sort key only satisfies the definition (a list names its default order): the head
            // renders no sort link (`sortable: false`), the tree keeps its order.
            Column::search('f_name', 'Name', 'minmax(0, 1fr)', 'name', Parsers::text(), fixed: true),
            Column::plain('Vorgabe', 'minmax(0, 14rem)'),
            Column::plain('Artikel', '6rem', numeric: true),
        ], 'name', self::PAGE_SIZE, [
            'active' => array_keys(self::ACTIVE_FILTER),
        ]);
    }

    /**
     * What the tree shows under the list's state: the filter «Aktive ▾» (kept) and «Name» by word
     * parts ({@see TreeSearch::containsWords()}). An inactive group above a kept one is shown as its
     * path. Counted: the groups.
     */
    public static function search(ProductGroupTree $tree, ListState $state): TreeSearch
    {
        $filter = $state->extra('active');
        $name   = trim((string) $state->parsed('f_name'));
        $search = $name !== '';

        $parents = $kept = $hits = [];
        foreach ($tree->rows() as $row) {
            $group  = $row['group'];
            $id     = (int) $group->getId();
            $parent = $group->getParentId();
            $parents[$id] = $parent !== null && $tree->find($parent) !== null ? (int) $parent : null;
            $kept[$id]    = match ($filter) {
                'inactive' => !$group->isActive(),
                'all'      => true,
                default    => $group->isActive(),
            };
            if ($search) {
                $hits[$id] = TreeSearch::containsWords($group->getName(), $name);
            }
        }

        return new TreeSearch($parents, $kept, $search ? $hits : null, array_fill_keys(array_keys($parents), true));
    }
}
