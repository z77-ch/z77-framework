<?php

namespace Z77\Module\Article\Ui;

use Z77\Module\Article\Services\ProductGroupTree;
use Z77\Module\Article\Stock\Repositories\StockMovementSearch;
use Z77\Module\Article\Stock\StockKind;
use Z77\Module\Article\Stock\StockSourceLink;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * Auftragswesen › Lager › Bewegungen as a standard list (P7b stage 2, board «Lager · 2» B2 — owner
 * 2026-12-18): the journal, READ ONLY, newest first — every movement a row, never changed. Leading
 * cell the lock (opens the document behind the movement — the source's window, board answer 3),
 * then Zeitpunkt · Art.-Nr. · Bezeichnung · Art · Menge · Reserviert · Beleg · Grund · Von.
 * Zeitpunkt (a day, a month «11.2026», a year), Art.-Nr. and Bezeichnung (a part) search — «Artikel
 * und Zeitraum sucht man in der Spalte»; only Zeitpunkt sorts.
 *
 * The filters (toolbar): «Art» (the extra `kind` — `all`, one `source:<type>` per registered source
 * link, then the manual kinds of {@see StockKind::LABELS}) and «Warengruppe» (`group`, the shared tree
 * picker, a group WITH its sub-groups).
 */
final class StockMovementListing
{
    public const ID = 'stock-movement';

    public const LIMIT = 50;

    /** The prefix of a kind filter value that names a SOURCE type (`source:order`). */
    public const SOURCE_PREFIX = 'source:';

    /**
     * @param list<int> $groupIds the tree's ids
     * @param array<string, string> $kinds the filter's options ({@see kindOptions()})
     */
    public static function definition(array $groupIds = [], array $kinds = ['all' => 'Alle']): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::slot('Beleg öffnen'),
            Column::search('f_time', 'Zeitpunkt', '9.5rem', 'time', Parsers::dateRange(), descendingFirst: true, fixed: true),
            Column::search('f_number', 'Art.-Nr.', '7rem', null, Parsers::text(), fixed: true),
            Column::search('f_name', 'Bezeichnung', 'minmax(9rem, 1.5fr)', null, Parsers::text(), fixed: true),
            Column::plain('Art', '8rem', priority: '2', id: 'kind_label'),
            Column::plain('Menge', '5.5rem', numeric: true, id: 'quantity'),
            Column::plain('Reserviert', '5.5rem', numeric: true, priority: '2', id: 'reserved'),
            Column::plain('Beleg', '8rem', id: 'document'),
            Column::plain('Grund', 'minmax(8rem, 1.5fr)', priority: '3', id: 'reason'),
            Column::plain('Von', '6rem', priority: '3', id: 'actor'),
        ], 'time', self::LIMIT, [
            'group' => array_merge([''], array_map('strval', $groupIds)),
            'kind'  => array_map('strval', array_keys($kinds)),
        ]);
    }

    /**
     * The options of the filter «Art»: «Alle», each registered source by its word («Auftrag»), the
     * manual kinds and the stocktake.
     *
     * @param array<string, StockSourceLink> $links source type → link
     * @return array<string, string> value → label
     */
    public static function kindOptions(array $links): array
    {
        $options = ['all' => 'Alle'];
        foreach ($links as $type => $link) {
            $options[self::SOURCE_PREFIX . $type] = $link->kindLabel();
        }

        return $options + StockKind::LABELS;
    }

    /** The group the list is filtered by, or null (all). */
    public static function groupOf(ListState $state): ?int
    {
        $group = $state->extra('group');

        return $group === '' ? null : (int) $group;
    }

    /** What the journal is asked for. */
    public static function search(ListState $state, ProductGroupTree $tree): StockMovementSearch
    {
        $text  = static fn(?string $v): ?string => $v === null || trim($v) === '' ? null : trim($v);
        $group = self::groupOf($state);
        $kind  = $state->extra('kind');
        $isSrc = str_starts_with($kind, self::SOURCE_PREFIX);
        $time  = $state->parsed('f_time');

        return new StockMovementSearch(
            $text($state->parsed('f_number')),
            $text($state->parsed('f_name')),
            is_array($time) ? $time : null,
            $kind !== 'all' && !$isSrc ? $kind : null,
            $isSrc ? substr($kind, strlen(self::SOURCE_PREFIX)) : null,
            $group !== null ? $tree->subtreeIds($group) : null,
            $state->sort === 'time' ? $state->descending : true,
        );
    }
}
