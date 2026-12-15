<?php
namespace Z77\Module\Order\Ui;

use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;

/**
 * The order-status list as a standard list (listing.md, plan §9.5; ADR-043 addendum 2026-10-15):
 * «Aktiv» (the switch, a leading cell — table rule 5b, owner 2026-12-08) · state icon · Code ·
 * Bezeichnung · Phase · Reihenfolge · Wird gesetzt durch. A short fixed
 * list of file rows: no search, one sort — along the ladder (phase, then the position within it),
 * the order every choice offers. All rows on one page. «Wird gesetzt durch» names the ACTION that
 * sets the status when it moves an order into the phase (the default — owner 2026-10-15: «Vorgabe»
 * was understood by no one).
 *
 * The column chooser «Spalten» (table rule 7, list-columns-bauplan stage C2, owner 2026-12-08):
 * «Bezeichnung» names the status — FIXED; «Aktiv» is the row's switch, a leading cell (table rule
 * 5b) — no column of the chooser at all (no id, not fixed); «Code»,
 * «Phase», «Reihenfolge» and «Wird gesetzt durch» are choosable. «Phase» is the default sort: hidden,
 * the list keeps its ladder order (`withHidden()`). The list action and the switch's row answer
 * render with `ColumnChoice::apply(definition())`; this method stays pure.
 */
final class OrderStatusListing
{
    public const ID = 'order-status';

    public static function definition(): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::plain('Aktiv', '3.5rem'),
            Column::slot('Bearbeiten'),
            Column::plain('Code', '8rem', id: 'code'),
            Column::plain('Bezeichnung', 'minmax(10rem, 1.5fr)', fixed: true),
            Column::plain('Phase', 'minmax(8rem, 1fr)', 'phase', id: 'phase'),
            Column::plain('Reihenfolge', '6rem', numeric: true, priority: '2', id: 'position'),
            Column::plain('Wird gesetzt durch', 'minmax(9rem, 1fr)', priority: '2', id: 'set_by'),
        ], 'phase', 500);
    }
}
