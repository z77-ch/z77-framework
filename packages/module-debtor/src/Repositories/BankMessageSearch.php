<?php

namespace Z77\Module\Debtor\Repositories;

/**
 * What the list «Zahlungseingänge» asks the database for: one VIEW over the imported camt.054
 * messages — `open` (at least one transaction `unmatched` or `matched`) or `done` (every
 * transaction `booked` or `ignored`, a message without a transaction too) — and the column
 * criteria, AND-ed: the days of import and of the bank's message as ranges, the message id, the
 * file name and the payment target's code as a part, the counts per state exact. Every value is
 * bound; the sort key selects from a fixed map ({@see BankMessageRepository::search()}), never
 * from input. Built by the screen's listing (`Ui\BankMessageListing`), plain data.
 */
final class BankMessageSearch
{
    public const VIEW_OPEN = 'open';
    public const VIEW_DONE = 'done';

    public const VIEWS = [self::VIEW_OPEN, self::VIEW_DONE];
    public const SORTS = ['imported', 'message', 'file', 'created', 'account', 'unmatched', 'matched', 'booked', 'ignored'];

    /** @param array<string, int> $counts a {@see \Z77\Module\Debtor\Entities\TransactionState} value → how many transactions the message has in it */
    public function __construct(
        public readonly string $view = self::VIEW_OPEN,
        public readonly ?string $importedFrom = null,   // Y-m-d, inclusive
        public readonly ?string $importedTo = null,
        public readonly ?string $message = null,
        public readonly ?string $file = null,
        public readonly ?string $createdFrom = null,
        public readonly ?string $createdTo = null,
        public readonly ?string $account = null,
        public readonly array $counts = [],
        public readonly string $sort = 'imported',
        public readonly bool $descending = true,
    ) {
        if (!in_array($view, self::VIEWS, true) || !in_array($sort, self::SORTS, true)) {
            throw new \InvalidArgumentException("Unknown bank message view '{$view}' or sort '{$sort}'");
        }
    }
}
