<?php
namespace Z77\Module\Debtor\Ui;

use Z77\Module\Debtor\Repositories\OpenItemSearch;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * The open-item list «Debitoren» as a standard list (listing.md; built
 * 2026-10-07 after wdv-630, on the shared block since 2026-10-08): the
 * VIEW (`?view=open|overdue|paid`) as an extra, the columns Status · Re-Nr.
 * · Kd-Nr. · Kunde · Fakturiert · Bezahlt · Offen · Re-Datum · Fällig ·
 * Bezahlt am · Zahlziel (the last two since 2026-11-19, owner) —
 * eight of them searched in the database, strictly parsed — sorted by the
 * due date oldest first, 50 per page.
 *
 * The views (owner 2026-12-08, backend-screen.md §4 table rule 6 — settled items are never
 * mixed with open ones): «Offen» (the default) and «Überfällig» show open documents only, the
 * LAST tab «Bezahlt» (`paid`) the settled ones only — so each tab has one kind of row (⋮ on an
 * open one, the lock on a settled one, table rule 5c). The former view `all` is gone: a
 * bookmark or a stored return path with `view=all` lands on «Offen» (an extra outside its
 * values falls back to its default, `ListDefinition::read()`).
 *
 * The widths (owner 2026-12-08, the list overflowed at 1440px): a searched
 * head holds its label, the sort arrow and the magnifier (which keeps its
 * place while invisible); «Status» the badge with its sign AND «M2»; «Re-Nr.»
 * eight digits (`YYMMnnnn`) with «Geb.». The list is too wide for the shared
 * drop stages: it drops through `be-list__table--drop-wide` (css-backend.md
 * LIST-DROP-WIDE-001) — all tracks 83rem ≤ 84, without priority 3 63.5rem
 * ≤ 64; at 1440px priority 3 is gone, at 1280px priority 2 too. «Bezahlt» (no «Offen», «Status»
 * 12rem for «gutgeschrieben» / «abgeschrieben» with «M2», 2026-12-09): 78.5rem, without priority 3
 * 59rem. No trailing action column: the row's actions lead the row (table rule 5c).
 *
 * The column chooser «Spalten» (table rule 7, list-columns-bauplan stage C1, owner
 * 2026-12-08): every titled column carries an id (a search column its key; «Status»
 * `status`, «Bezahlt» `settled`, «Zahlziel» `target` — the cells' `data-field`); «Re-Nr.»
 * and «Kunde» identify the row and are FIXED (Q2). While the user's choice is stored the
 * template leaves `--drop-wide` out: what he ticked is there, a list wider than the pane
 * scrolls sideways (Q3). The controller renders with `ColumnChoice::apply(definition())`;
 * this method stays pure.
 */
final class OpenItemListing
{
    public const ID = 'debtor-find';

    public const LIMIT = 50;

    /**
     * @param bool $settled the tab «Bezahlt» (`view=paid`, owner 2026-12-09): no column «Offen» (it
     *        would read 0.00 on every row), «Status» wider (its words are the longest) and sorted by
     *        «Bezahlt am», newest first; the other tabs unchanged. The view is read from the raw request BEFORE the definition (as
     *        `InvoiceListing`'s «Verbucht»); the column choice stays ONE for every tab (Q4) — «Offen»
     *        is simply not offered in «Bezahlt», so `ColumnChoice::merge()` keeps its stored state.
     */
    public static function definition(string $currency, bool $settled = false): ListDefinition
    {
        $columns = [
            // The row action (table rule 5c): the ⋮ of an open document, the lock of a settled one.
            Column::slot('Aktionen', '2.5rem'),
            // The width holds the tab's longest status word with its sign AND «M9» (DEBTOR-STATUS-WIDTH-001,
            // 2026-12-09): the row's gap (.6rem) lies INSIDE a subgrid track, so the badge gets the
            // track minus .6rem and is clipped without an ellipsis (an inline-flex box). «Offen» /
            // «Überfällig»: «teilbezahlt M9» ≈ 9.0rem of track; «Bezahlt»: «gutgeschrieben M9»
            // ≈ 11.5rem («gutgeschrieben» alone ≈ 9.8rem — it was clipped at 9.5rem). «Bezahlt» has
            // the room: it has no «Offen» (7rem).
            Column::plain('Status', $settled ? '12rem' : '9.5rem', id: 'status'),
            Column::search('f_nr', 'Re-Nr.', '7.5rem', 'number', Parsers::integer(10), numeric: true, descendingFirst: true, fixed: true),
            Column::search('f_customer', 'Kd-Nr.', '5.5rem', 'customer', Parsers::integer(6), numeric: true, priority: '2'),
            Column::search('f_name', 'Kunde', 'minmax(10rem, 2fr)', 'name', Parsers::text(), fixed: true),
            Column::search('f_gross', 'Fakturiert', '7rem', 'gross', Parsers::amount($currency), numeric: true, priority: '2', descendingFirst: true, inputMode: 'decimal'),
            Column::plain('Bezahlt', '7rem', numeric: true, priority: '3', id: 'settled'),
            Column::search('f_open', 'Offen', '7rem', 'open', Parsers::amount($currency), numeric: true, descendingFirst: true, inputMode: 'decimal'),
            Column::search('f_date', 'Re-Datum', '7.5rem', 'date', Parsers::dateRange(), priority: '3', descendingFirst: true),
            Column::search('f_due', 'Fällig', '6.5rem', 'due', Parsers::dateRange()),
            // When the money came and through which payment target (owner 2026-11-19) — the last payment; «(2)» = several.
            Column::search('f_paid', 'Bezahlt am', '8rem', 'paid', Parsers::dateRange(), priority: '2', descendingFirst: true),
            Column::plain('Zahlziel', '5rem', priority: '3', id: 'target'),
        ];
        if ($settled) {
            $columns = array_values(array_filter($columns, static fn(Column $c) => $c->key !== 'f_open'));
        }

        // «Bezahlt am» is descending first: the newest payment leads in «Bezahlt».
        return new ListDefinition(self::ID, $columns, $settled ? 'paid' : 'due', self::LIMIT, ['view' => OpenItemSearch::VIEWS]);
    }

    /** What the repository is asked for, as of $today (the overdue line). */
    public static function search(ListState $state, \DateTimeImmutable $today): OpenItemSearch
    {
        $date = $state->parsed('f_date');
        $due  = $state->parsed('f_due');
        $paid = $state->parsed('f_paid');

        return new OpenItemSearch(
            $today,
            $state->extra('view'),
            $state->parsed('f_nr'),
            $state->parsed('f_customer'),
            $state->parsed('f_name'),
            $state->parsed('f_gross'),
            $state->parsed('f_open'),
            $date[0] ?? null,
            $date[1] ?? null,
            $due[0] ?? null,
            $due[1] ?? null,
            $state->sort,
            $state->descending,
            $paid[0] ?? null,
            $paid[1] ?? null,
        );
    }
}
