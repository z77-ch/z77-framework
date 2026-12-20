<?php

namespace Z77\Module\Debtor\Repositories;

use Z77\Module\Debtor\Entities\TransactionState;

/**
 * What the list of ONE camt.054 message asks the database for: its transactions, narrowed by the
 * state (the toolbar's filter) and the column criteria, AND-ed: the number within the message and
 * the amount exact, the value date as a range, the payer (or the reference or the message text —
 * one cell of the list) and the matched invoice as a part. Every value is bound; the sort key selects from a fixed map
 * ({@see BankTransactionRepository::search()}), never from input. Built by the screen's listing
 * (`Ui\BankTransactionListing`), plain data. READING ONLY: what «Verbuchen» books is every matched
 * transaction of the message (`BankImportService::book()`), never the result of a search.
 */
final class BankTransactionSearch
{
    public const SORTS = ['position', 'date', 'amount', 'payer', 'invoice', 'state'];

    public function __construct(
        public readonly int $messageId,
        public readonly ?TransactionState $state = null,   // null = every state
        public readonly ?int $position = null,
        public readonly ?string $dateFrom = null,          // the value date, Y-m-d, inclusive
        public readonly ?string $dateTo = null,
        public readonly ?string $amount = null,            // a decimal string
        public readonly ?string $payer = null,             // part of the payer, the reference or the message text
        public readonly ?string $invoice = null,           // part of the number or of the addressee's name
        public readonly string $sort = 'position',
        public readonly bool $descending = false,
    ) {
        if (!in_array($sort, self::SORTS, true)) {
            throw new \InvalidArgumentException("Unknown bank transaction sort '{$sort}'");
        }
    }
}
