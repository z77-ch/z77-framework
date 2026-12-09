<?php
namespace Z77\Module\Contact\Ui;

use Z77\Module\Contact\Services\ContactGroupTree,
    Z77\Shared\Listing\Column,
    Z77\Shared\Listing\ListDefinition,
    Z77\Shared\Listing\ListState,
    Z77\Shared\Listing\Parsers,
    Z77\Shared\Listing\TreeSearch
;

/**
 * The contact groups as a HIERARCHY that searches like a list (backend-screen.md §4, the addendum
 * «hierarchies search like a list», owner 2026-12-09 — the chart of accounts' pattern, financial.md
 * «The chart screen»): the tree stays a tree — no sort, no paging, no «Spalten» —, but its state
 * is a standard list's state ({@see ListDefinition}):
 *
 *   - the head (⋮) · «Name» · «Kürzel» · «Kontakte»; «Name» and «Kürzel» search, each through the
 *     column-search popup of the standard list (`partials/listFindPop`, opened by its magnifier or
 *     by a click on a group's name or Kürzel);
 *   - no extras: a group has no active state (plan D3) and the tree has no tabs.
 *
 * The matching is the shared {@see TreeSearch}: both fields by word parts, case-insensitive — a hit
 * shows its path, a hit group its sub-groups; server-side, the script never filters (Rule 7).
 */
final class ContactGroupListing
{
    /** The list's id — its form, its inputs (`contact-group-f_name`), its region `contact-group-list` = {@see ContactGroupLayout::REGION}. */
    public const ID = 'contact-group';

    /** Every group is shown — a tree is not paged; the bound only satisfies the definition. */
    private const PAGE_SIZE = 100000;

    public static function definition(): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::slot('Aktionen', '2rem'),
            // The sort key only satisfies the definition (a list names its default order): the head
            // renders no sort link (`sortable: false`), the tree keeps its order.
            Column::search('f_name', 'Name', 'minmax(0, 1fr)', 'name', Parsers::text(), fixed: true),
            Column::search('f_code', 'Kürzel', '7rem', null, Parsers::text(), fixed: true),
            Column::plain('Kontakte', '6rem', numeric: true),
        ], 'name', self::PAGE_SIZE);
    }

    /**
     * What the tree shows under the list's state: «Name» and «Kürzel» by word parts
     * ({@see TreeSearch::containsWords()}) — both given, both must hit. Counted: the groups.
     */
    public static function search(ContactGroupTree $tree, ListState $state): TreeSearch
    {
        $name   = trim((string) $state->parsed('f_name'));
        $code   = trim((string) $state->parsed('f_code'));
        $search = $name !== '' || $code !== '';

        $parents = $kept = $hits = [];
        foreach ($tree->rows() as $row) {
            $group  = $row['group'];
            $id     = (int) $group->getId();
            $parent = $group->getParentId();
            $parents[$id] = $parent !== null && $tree->find($parent) !== null ? (int) $parent : null;
            $kept[$id]    = true;
            if ($search) {
                $hits[$id] = ($name === '' || TreeSearch::containsWords($group->getName(), $name))
                    && ($code === '' || TreeSearch::containsWords((string) $group->getCode(), $code));
            }
        }

        return new TreeSearch($parents, $kept, $search ? $hits : null, $kept);
    }
}
