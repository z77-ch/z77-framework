<?php

namespace Z77\Module\Article\Ui;

use Z77\Module\Article\Stock\Repositories\StocktakeSearch;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * Auftragswesen › Lager › Inventur as standard lists (P7b stage 5, board «Lager · 3» B4 — owner
 * 2026-12-18).
 *
 *   - {@see definition()} — the stocktakes, newest first, in two view tabs: «Offen» (at most one) and
 *     «Abgeschlossen» (closed, replaced and discarded ones; two more columns, Wert and Status);
 *   - {@see sheet()} — the articles of ONE stocktake inside its window, by article number,
 *     {@see SHEET_LIMIT} per page. Paged because a form posts one field per article: PHP drops every
 *     field beyond `max_input_vars` (default 1000) without a word, so a list of 2 000 articles on one
 *     page would lose half of what was counted.
 */
final class StocktakeListing
{
    public const ID       = 'stocktake';
    public const SHEET_ID = 'stocktake-sheet';

    public const LIMIT       = 50;
    public const SHEET_LIMIT = 100;

    public const VIEW_OPEN    = 'open';
    public const VIEW_SETTLED = 'settled';

    /** View → tab label; the first is the plain `/list`. */
    public const VIEWS = [
        self::VIEW_OPEN    => 'Offen',
        self::VIEW_SETTLED => 'Abgeschlossen',
    ];

    public static function viewOf(mixed $asked): string
    {
        return is_string($asked) && isset(self::VIEWS[$asked]) ? $asked : self::VIEW_OPEN;
    }

    public static function definition(string $view = self::VIEW_OPEN): ListDefinition
    {
        $columns = [
            Column::slot('Öffnen', '1.6rem'),
            Column::search('f_number', 'Nr.', '4rem', 'number', Parsers::integer(), numeric: true, descendingFirst: true, inputMode: 'numeric', fixed: true),
            Column::search('f_time', 'Zeitpunkt', '9.5rem', 'time', Parsers::dateRange(), descendingFirst: true, fixed: true),
            Column::search('f_scope', 'Umfang', 'minmax(10rem, 1.5fr)', null, Parsers::text(), fixed: true),
            Column::plain('Gezählt', '7rem', numeric: true, id: 'counted'),
            Column::plain('Differenzen', '7rem', numeric: true, priority: '2', id: 'differences'),
        ];
        if ($view === self::VIEW_SETTLED) {
            $columns[] = Column::plain('Wert', '7.5rem', numeric: true, id: 'value');
            $columns[] = Column::plain('Status', '14rem', id: 'state');
        }
        $columns[] = Column::search('f_actor', 'Von', '6rem', null, Parsers::text(), priority: '3');

        return new ListDefinition(self::ID, $columns, 'number', self::LIMIT, ['view' => array_keys(self::VIEWS)]);
    }

    public static function search(ListState $state): StocktakeSearch
    {
        $number = $state->parsed('f_number');
        $time   = $state->parsed('f_time');

        return new StocktakeSearch(
            $state->extra('view') === self::VIEW_OPEN,
            $number === null ? null : (int) $number,
            is_array($time) ? $time : null,
            self::text($state->parsed('f_scope')),
            self::text($state->parsed('f_actor')),
            $state->sort,
            $state->descending,
        );
    }

    /** The articles of one stocktake — a search per text column, no sort (the number is the order). */
    public static function sheet(): ListDefinition
    {
        return new ListDefinition(self::SHEET_ID, [
            Column::search('f_number', 'Art.-Nr.', '5.6rem', 'number', Parsers::text()),
            Column::search('f_name', 'Bezeichnung', 'minmax(9rem, 1fr)', null, Parsers::text()),
            Column::plain('Einheit', '4.2rem', priority: '3'),
            Column::plain('Soll', '4.4rem', numeric: true),
            Column::plain('Gezählt', '6.4rem', numeric: true),
            Column::plain('Differenz', '5.4rem', numeric: true),
            Column::plain('Einstandswert', '7.8rem', numeric: true, priority: '2'),
            Column::plain('Wert', '6.8rem', numeric: true),
        ], 'number', self::SHEET_LIMIT);
    }

    public static function text(mixed $value): ?string
    {
        return !is_string($value) || trim($value) === '' ? null : trim($value);
    }
}
