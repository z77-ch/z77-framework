<?php
namespace Z77\Module\Debtor\Ui;

use Z77\Module\Debtor\Entities\TransactionState;
use Z77\Module\Debtor\Repositories\BankMessageSearch;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * The imported camt.054 messages of «Zahlungseingänge» as a standard list (listing.md, owner
 * 2026-12-19/20: every long list is searched, sorted and paged the same way — until then the
 * newest 50 per tab, an older message could not be reached): the tab (`?view=open|done`) as an
 * extra, every column searched and sorted in the database, the newest import first, 50 per page.
 *
 * «Spalten» (table rule 7): the message id identifies the row and is FIXED, everything else is
 * choosable — one choice for both tabs. The controller renders with
 * `ColumnChoice::apply(definition())`; this method stays pure.
 */
final class BankMessageListing
{
    public const ID = 'bank-message-find';

    public const LIMIT = 50;

    /** The count columns: search key → the state counted. */
    private const COUNTS = [
        'f_unmatched' => TransactionState::Unmatched,
        'f_matched'   => TransactionState::Matched,
        'f_booked'    => TransactionState::Booked,
        'f_ignored'   => TransactionState::Ignored,
    ];

    public static function definition(): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::slot('Öffnen', '1.6rem'),
            Column::search('f_imported', 'Importiert', '8.5rem', 'imported', Parsers::dateRange(), descendingFirst: true),
            Column::search('f_message', 'Meldung', 'minmax(9rem, 2fr)', 'message', Parsers::text(), fixed: true),
            Column::search('f_file', 'Datei', 'minmax(8rem, 2fr)', 'file', Parsers::text(), priority: '3'),
            Column::search('f_created', 'Erstellt', '6.5rem', 'created', Parsers::dateRange(), priority: '3', descendingFirst: true),
            Column::search('f_account', 'Konto', '5.5rem', 'account', Parsers::text(), priority: '2'),
            Column::search('f_unmatched', 'Offen', '4.5rem', TransactionState::Unmatched->value, Parsers::integer(6), numeric: true, descendingFirst: true, inputMode: 'numeric'),
            Column::search('f_matched', 'Zugeordnet', '6.5rem', TransactionState::Matched->value, Parsers::integer(6), numeric: true, priority: '2', descendingFirst: true, inputMode: 'numeric'),
            Column::search('f_booked', 'Verbucht', '5.5rem', TransactionState::Booked->value, Parsers::integer(6), numeric: true, priority: '3', descendingFirst: true, inputMode: 'numeric'),
            Column::search('f_ignored', 'Ignoriert', '5.5rem', TransactionState::Ignored->value, Parsers::integer(6), numeric: true, priority: '3', descendingFirst: true, inputMode: 'numeric'),
        ], 'imported', self::LIMIT, ['view' => BankMessageSearch::VIEWS]);
    }

    public static function search(ListState $state): BankMessageSearch
    {
        $imported = $state->parsed('f_imported');
        $created  = $state->parsed('f_created');
        $counts   = [];
        foreach (self::COUNTS as $key => $of) {
            if ($state->parsed($key) !== null) {
                $counts[$of->value] = (int) $state->parsed($key);
            }
        }

        return new BankMessageSearch(
            $state->extra('view'),
            $imported[0] ?? null,
            $imported[1] ?? null,
            $state->parsed('f_message'),
            $state->parsed('f_file'),
            $created[0] ?? null,
            $created[1] ?? null,
            $state->parsed('f_account'),
            $counts,
            $state->sort,
            $state->descending,
        );
    }
}
