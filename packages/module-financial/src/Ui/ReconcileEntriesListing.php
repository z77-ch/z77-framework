<?php

namespace Z77\Module\Financial\Ui;

use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * «Buchungen ohne Bewegung» of the window «Abgleich …» (bank.md) as a standard list in a fetch
 * region of that window (owner 2026-12-20, «every list follows the standard»: until then the first
 * 50 and «… und n weitere»): the eye that opens the entry · Nr. · Datum · Text · Betrag · Hinweis,
 * every column searched — number exact, date as a day / month / year, text and hint as a part, the
 * amount without its sign (as in «Bewegungen») —, all but the hint sorted; by date, 50 per page.
 *
 * Searched and sorted HERE, not in the database: which postings have no movement is computed
 * ({@see \Z77\Module\Financial\Bank\BankReconciliation::check()} joins the links through the owning
 * modules), so there is nothing stored to search. The list narrows only what is shown; the figures
 * of the window come from the check and count every posting.
 *
 * A list inside a window: no «Spalten» (table rule 7, a named exception).
 */
final class ReconcileEntriesListing
{
    public const LIMIT = 50;

    /** @param int $accountId the bank account — two «Abgleich» windows may stand side by side, each with its own inputs and region */
    public static function definition(string $currency, int $accountId): ListDefinition
    {
        return new ListDefinition('bank-reconcile-' . $accountId, [
            Column::slot('Buchung öffnen'),
            Column::search('f_nr', 'Nr.', '7rem', 'number', Parsers::integer(9), numeric: true, inputMode: 'numeric', fixed: true),
            Column::search('f_date', 'Datum', '7.5rem', 'date', Parsers::dateRange()),
            Column::search('f_text', 'Text', 'minmax(10rem, 1fr)', 'text', Parsers::text(), fixed: true),
            Column::search('f_amount', 'Betrag', '7rem', 'amount', Parsers::amount($currency), numeric: true, descendingFirst: true, inputMode: 'decimal'),
            Column::search('f_note', 'Hinweis', '11.5rem', null, Parsers::text(), priority: '2'),
        ], 'date', self::LIMIT);
    }

    /**
     * The postings of the check the list shows, narrowed and sorted as $state asks; within one value
     * the check's own order (date, number), reversed with a descending sort.
     *
     * @param list<array{ref: string, number: int, date: string, text: string, amount: string, note: string}> $entries
     * @return list<array{ref: string, number: int, date: string, text: string, amount: string, note: string}>
     */
    public static function rows(ListState $state, array $entries): array
    {
        $number = $state->parsed('f_nr');
        $date   = $state->parsed('f_date');
        $text   = mb_strtolower((string) $state->parsed('f_text'));
        $amount = $state->parsed('f_amount');
        $note   = mb_strtolower((string) $state->parsed('f_note'));
        $minor  = static fn(string $decimal): int => (int) str_replace('.', '', $decimal);   // DECIMAL(15,2): always two digits

        $rows = array_values(array_filter($entries, static fn(array $e): bool =>
            ($number === null || $e['number'] === $number)
            && ($date === null || ($e['date'] >= $date[0] && $e['date'] <= $date[1]))
            && ($text === '' || str_contains(mb_strtolower($e['text']), $text))
            && ($amount === null || ltrim($e['amount'], '-') === ltrim($amount, '-'))
            && ($note === '' || str_contains(mb_strtolower($e['note']), $note))
        ));
        usort($rows, match ($state->sort) {
            'number' => static fn(array $a, array $b): int => $a['number'] <=> $b['number'],
            'text'   => static fn(array $a, array $b): int => mb_strtolower($a['text']) <=> mb_strtolower($b['text']),
            'amount' => static fn(array $a, array $b): int => $minor($a['amount']) <=> $minor($b['amount']),
            default  => static fn(array $a, array $b): int => $a['date'] <=> $b['date'],
        });

        return $state->descending ? array_reverse($rows) : $rows;
    }
}
