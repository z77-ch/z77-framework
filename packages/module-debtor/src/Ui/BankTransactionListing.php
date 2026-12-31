<?php
namespace Z77\Module\Debtor\Ui;

use Z77\Module\Debtor\Entities\TransactionState;
use Z77\Module\Debtor\Repositories\BankTransactionSearch;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * The transactions of ONE camt.054 message as a standard list (listing.md, owner 2026-12-19/20 —
 * until then all of them on one page): the message (`id`) is a pattern extra, so every link and
 * the search form carry it; the state is an extra too (`state`, the toolbar's filter «Status»);
 * searched and sorted in the database, in the order of the bank's file, 50 per page.
 *
 * «Spalten» (table rule 7): fixed are «Nr.» (identifies the row), «Status» (what blocks or allows
 * the booking) and «Hinweis · Aktion» (the row's forms). The controller renders with
 * `ColumnChoice::apply(definition())`; this method stays pure.
 */
final class BankTransactionListing
{
    public const ID = 'bank-transaction-find';

    public const LIMIT = 50;

    public static function definition(string $currency): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::slot('Rechnung öffnen', '1.6rem'),
            Column::search('f_nr', 'Nr.', '3rem', 'position', Parsers::integer(6), inputMode: 'numeric', fixed: true),
            Column::search('f_date', 'Valuta', '5.8rem', 'date', Parsers::dateRange(), priority: '2', descendingFirst: true),
            Column::search('f_amount', 'Betrag', '7.6rem', 'amount', Parsers::amount($currency), numeric: true, descendingFirst: true, inputMode: 'decimal'),
            Column::search('f_payer', 'Zahler · Referenz', 'minmax(9rem, 2fr)', 'payer', Parsers::text()),
            Column::search('f_invoice', 'Rechnung', 'minmax(6.5rem, 2fr)', 'invoice', Parsers::text(), priority: '3'),
            // The column's id is not `state` — that is the filter's extra.
            // «nicht zugeordnet» with its sign needs 9.75rem, the row gap (.6rem) lies inside the track (BANK-ASSIGN-ROW-001).
            Column::plain('Status', '11rem', 'state', id: 'status', fixed: true),
            Column::plain('Hinweis · Aktion', 'minmax(13rem, 3fr)', id: 'note', fixed: true),
        ], 'position', self::LIMIT, [
            'id'    => '/^[1-9]\d{0,9}$/D',
            'state' => array_merge([''], array_map(static fn(TransactionState $s) => $s->value, TransactionState::cases())),
        ]);
    }

    /** @return array<string, string> the toolbar's filter «Status»: value → label */
    public static function stateFilter(): array
    {
        $options = ['' => 'Alle'];
        foreach (TransactionState::cases() as $state) {
            $options[$state->value] = $state->label();
        }

        return $options;
    }

    public static function search(ListState $state): BankTransactionSearch
    {
        $date = $state->parsed('f_date');

        return new BankTransactionSearch(
            (int) $state->extra('id'),
            TransactionState::tryFrom($state->extra('state')),
            $state->parsed('f_nr'),
            $date[0] ?? null,
            $date[1] ?? null,
            $state->parsed('f_amount'),
            $state->parsed('f_payer'),
            $state->parsed('f_invoice'),
            $state->sort,
            $state->descending,
        );
    }

    /**
     * Whether the list may leave transactions of the message out — a search, the status filter or
     * more than one page of $total. «Verbuchen» takes them all the same, so the bar says it.
     */
    public static function isPartial(ListState $state, int $total): bool
    {
        return $state->isActive() || $state->extra('state') !== '' || $total > self::LIMIT;
    }
}
