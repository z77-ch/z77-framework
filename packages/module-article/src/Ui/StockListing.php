<?php

namespace Z77\Module\Article\Ui;

use Z77\Module\Article\Services\ProductGroupTree;
use Z77\Module\Article\Stock\Repositories\StockListSearch;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * Auftragswesen › Lager › Bestand as a standard list (P7b stage 2, board «Lager · 1» B1 — owner
 * 2026-12-18): one row per VARIANT of an article that keeps stock (today: per article). Leading
 * cell the ⋮ (several row actions — table rule 5c, board answer 1), then Nr. · Bezeichnung ·
 * Warengruppe · Einheit · Bestand · Reserviert · Verfügbar; «Einstandswert» and «Wert» (on hand
 * × cost price) are choosable and OFF by default. Nr. and Bezeichnung search (a part) and sort;
 * the three figures sort (largest first, the rule for numbers); default by number A–Z, 50 per page.
 *
 * The filters (toolbar, table rule 6 — three single selects): «Warengruppe» (the extra `group`,
 * the shared tree picker, a group WITH its sub-groups), «Bestand» (`stock`: Alle · negativ) and
 * «Status» (`active`: starts on «Aktive»).
 */
final class StockListing
{
    public const ID = 'stock';

    public const LIMIT = 50;

    public const STOCK_FILTER  = ['all' => 'Alle', 'negative' => 'negativ'];
    public const ACTIVE_FILTER = ['active' => 'Aktive', 'all' => 'Alle', 'inactive' => 'Inaktive'];

    /** @param list<int> $groupIds the tree's ids — the values the `group` filter may take */
    public static function definition(array $groupIds = []): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::slot('Aktionen'),
            Column::search('f_number', 'Nr.', '7rem', 'number', Parsers::text(), fixed: true),
            Column::search('f_name', 'Bezeichnung', 'minmax(10rem, 2fr)', 'name', Parsers::text(), fixed: true),
            Column::plain('Warengruppe', 'minmax(8rem, 1fr)', priority: '3', id: 'group_path'),
            Column::plain('Einheit', '4.5rem', priority: '2', id: 'unit'),
            Column::plain('Bestand', '6rem', 'on_hand', numeric: true, descendingFirst: true, id: 'on_hand'),
            Column::plain('Reserviert', '6rem', 'reserved', numeric: true, priority: '2', descendingFirst: true, id: 'reserved'),
            Column::plain('Verfügbar', '6rem', 'available', numeric: true, descendingFirst: true, id: 'available'),
            Column::plain('Einstandswert', '7rem', numeric: true, id: 'cost_price', offByDefault: true),
            Column::plain('Wert', '8rem', numeric: true, id: 'value', offByDefault: true),
        ], 'number', self::LIMIT, [
            'group'  => array_merge([''], array_map('strval', $groupIds)),
            'stock'  => array_keys(self::STOCK_FILTER),
            'active' => array_keys(self::ACTIVE_FILTER),
        ]);
    }

    /** The group the list is filtered by, or null (all). */
    public static function groupOf(ListState $state): ?int
    {
        $group = $state->extra('group');

        return $group === '' ? null : (int) $group;
    }

    /** What the journal is asked for. */
    public static function search(ListState $state, ProductGroupTree $tree): StockListSearch
    {
        $text  = static fn(?string $v): ?string => $v === null || trim($v) === '' ? null : trim($v);
        $group = self::groupOf($state);

        return new StockListSearch(
            $text($state->parsed('f_number')),
            $text($state->parsed('f_name')),
            $group !== null ? $tree->subtreeIds($group) : null,
            $state->extra('stock') === 'negative',
            $state->extra('active'),
            $state->sort,
            $state->descending,
        );
    }
}
