<?php
namespace Z77\Module\Article\Ui;

use Z77\Module\Article\Repositories\ArticleSearch;
use Z77\Module\Article\Services\ProductGroupTree;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * The article list as a standard list (listing.md, plan §9.5): «Aktiv» (the switch, a leading cell —
 * table rule 5b, owner 2026-12-08) · state icon · Nr. · Name · Warengruppe · Einheit · Preis · MWST ·
 * Konto · Bestand. Nr., Name, MWST and Konto search in the database (number and name as a part,
 * code and account exact); Nr. and Name sort; sorted by number A–Z, 50 per page. The price shown is the one valid today — a column of
 * the price HISTORY, so it neither sorts nor searches. The «Warengruppe» column shows the path of
 * the article's group.
 *
 * The product-group FILTER is the extra `group` (owner 2026-10-14: «clicking a group shows its
 * articles including sub-groups»): its allowed values are the ids of the tree — '' (all) first —,
 * chosen in the toolbar (`groupPicker`, the shared tree picker — owner 2026-10-18); the repository gets
 * the group WITH its sub-groups ({@see ProductGroupTree::subtreeIds()}).
 *
 * The filter «Aktive ▾» (table rule 6, owner 2026-12-20) is the extra `active`: «Aktive» (the default —
 * an inactive article is not shown at rest) · «Inaktive» · «Alle», as the contact list; the two
 * filters work together.
 *
 * The column chooser «Spalten» (table rule 7, list-columns-bauplan stage C2, owner 2026-12-08):
 * «Nr.» and «Bezeichnung» identify the article — both FIXED; «Aktiv» is the row's switch, a leading
 * cell (table rule 5b) — no column of the chooser at all (no id, not fixed). «Warengruppe»
 * (`group_path` — never `group`: that is the filter's key, which hiding the column would drop from
 * the address), «Einheit», «Preis», «MWST», «Konto» and «Bestand» are choosable. The list action and the row answer of a save or a switch render with
 * `ColumnChoice::apply(definition())`; this method stays pure.
 *
 * Stock (P7b stage 2, board «Lager · 4» B5): «Bestand» shows the stock on hand of the default
 * variant — a number, right-aligned, negative red; a muted «–» for an article without «führt
 * Bestand» (it was «ja / nein»). «Reserviert», «Verfügbar» and «Einstandswert» are choosable and
 * OFF by default. None of them sorts or searches here — that is Lager › Bestand.
 */
final class ArticleListing
{
    public const ID = 'article-find';

    public const LIMIT = 50;

    /** @var array<string, string> the filter «Aktive ▾»: value → label, the first is the default */
    public const ACTIVE_FILTER = ['active' => 'Aktive', 'inactive' => 'Inaktive', 'all' => 'Alle'];

    /** @param list<int> $groupIds the tree's ids — the values the `group` filter may take */
    public static function definition(array $groupIds = []): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::plain('Aktiv', '3.5rem'),
            Column::slot('Bearbeiten'),
            Column::search('f_number', 'Nr.', '7rem', 'number', Parsers::text(), fixed: true),
            Column::search('f_name', 'Bezeichnung', 'minmax(10rem, 2fr)', 'name', Parsers::text(), fixed: true),
            Column::plain('Warengruppe', 'minmax(8rem, 1fr)', priority: '3', id: 'group_path'),
            Column::plain('Einheit', '4.5rem', priority: '2', id: 'unit'),
            Column::plain('Preis', '8rem', numeric: true, id: 'price'),
            Column::search('f_tax', 'MWST', '4.5rem', null, Parsers::text(), priority: '3'),
            Column::search('f_account', 'Konto', '5rem', null, Parsers::text(), priority: '3'),
            Column::plain('Bestand', '5.5rem', numeric: true, priority: '2', id: 'stock'),
            Column::plain('Reserviert', '5.5rem', numeric: true, priority: '2', id: 'reserved', offByDefault: true),
            Column::plain('Verfügbar', '5.5rem', numeric: true, priority: '2', id: 'available', offByDefault: true),
            Column::plain('Einstandswert', '7rem', numeric: true, priority: '3', id: 'cost_price', offByDefault: true),
        ], 'number', self::LIMIT, [
            'group'  => array_merge([''], array_map('strval', $groupIds)),
            'active' => array_keys(self::ACTIVE_FILTER),
        ]);
    }

    /** The group the list is filtered by, or null (all). */
    public static function groupOf(ListState $state): ?int
    {
        $group = $state->extra('group');

        return $group === '' ? null : (int) $group;
    }

    /** What the repository is asked for — the chosen group WITH its sub-groups. */
    public static function search(ListState $state, ProductGroupTree $tree): ArticleSearch
    {
        $text  = static fn(?string $v): ?string => $v === null || trim($v) === '' ? null : trim($v);
        $group = self::groupOf($state);

        return new ArticleSearch(
            $text($state->parsed('f_number')),
            $text($state->parsed('f_name')),
            ($code = $text($state->parsed('f_tax'))) !== null ? mb_strtoupper($code) : null,
            $text($state->parsed('f_account')),
            $state->sort,
            $state->descending,
            $group !== null ? $tree->subtreeIds($group) : null,
            active: $state->extra('active'),
        );
    }
}
