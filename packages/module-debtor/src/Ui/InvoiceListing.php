<?php
namespace Z77\Module\Debtor\Ui;

use Z77\Module\Debtor\Repositories\InvoiceSearch;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * The document list as a standard list (listing.md; P3 part 3, on the
 * shared block since 2026-10-08): the VIEW (`?view=invoicing|final|credit`)
 * as an extra, the columns Nr. · Datum · Kunde · Fällig · Betrag — four of
 * them searched in the database, strictly parsed — sorted by number newest
 * first, 50 per page. The invoicing view leads with the selection checkbox
 * of «Fakturieren …» (owner 2026-10-23; «Buchungsdruck …» since 2026-10-10); a draft shows «Entwurf» in «Nr.»
 * — it has no number until it is booked.
 *
 * The column chooser «Spalten» (table rule 7, list-columns-bauplan stage C2, owner 2026-12-08):
 * «Nr.» and «Kunde» identify the document and are FIXED; «Datum», «Fällig» (`due`), «Betrag» and
 * the three payment columns of «Verbucht» (`paid_on`, `paid`, `target`) are choosable. ONE choice
 * for every view tab (Q4): a column hidden in «Verbucht» is hidden wherever it exists. The
 * controller renders with `ColumnChoice::apply(definition())`; this method stays pure.
 */
final class InvoiceListing
{
    public const ID = 'invoice-find';

    public const LIMIT = 50;

    /** @param bool $payments the view of BOOKED documents: three more columns say when, how much and through which payment target each was paid (owner 2026-11-19) */
    public static function definition(string $currency, bool $selectable, bool $payments = false): ListDefinition
    {
        $columns = $selectable ? [Column::slot('Auswahl')] : [];
        $columns = array_merge($columns, [
            Column::slot('Status'),
            Column::search('f_nr', 'Nr.', '6rem', 'number', Parsers::integer(9), numeric: true, descendingFirst: true, fixed: true),
            Column::search('f_date', 'Datum', '6.5rem', 'date', Parsers::dateRange(), priority: '3', descendingFirst: true),
            Column::search('f_name', 'Kunde', 'minmax(10rem, 2fr)', 'name', Parsers::text(), fixed: true),
            Column::plain('Fällig', '6.5rem', priority: '2', id: 'due'),
            Column::search('f_amount', 'Betrag', '8rem', 'amount', Parsers::amount($currency), numeric: true, descendingFirst: true, inputMode: 'decimal'),
        ]);
        if ($payments) {
            // Shown, not searched (read per page — `InvoiceRepository::paymentFactsOf()`); the open-item list «Debitoren» searches «Bezahlt am».
            $columns = array_merge($columns, [
                Column::plain('Bezahlt am', '9.5rem', id: 'paid_on'),
                Column::plain('Zahlbetrag', '7rem', numeric: true, priority: '2', id: 'paid'),
                Column::plain('Zahlziel', '5rem', priority: '3', id: 'target'),
            ]);
        }

        return new ListDefinition(self::ID, $columns, 'number', self::LIMIT, ['view' => InvoiceSearch::VIEWS]);
    }

    /** What the repository is asked for. */
    public static function search(ListState $state): InvoiceSearch
    {
        $date = $state->parsed('f_date');

        return new InvoiceSearch($state->extra('view'), $state->parsed('f_nr'), $date[0] ?? null, $date[1] ?? null, $state->parsed('f_name'), $state->parsed('f_amount'), $state->sort, $state->descending);
    }
}
