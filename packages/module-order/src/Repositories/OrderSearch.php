<?php

namespace Z77\Module\Order\Repositories;

use Z77\Module\Contact\Columns\ContactColumnSearch;

/**
 * What the order list asks the database for (plan §9.3): the status CODES of the chosen view tab
 * (derived from the PHASES and a searched status label by the screen — `Ui\OrderListing::codesOf()`, so a new status
 * lands in a tab without code; null = every order, «Alle») and the column criteria, AND-ed. Every
 * value is bound; the sort key selects from a fixed map ({@see SalesOrderRepository::search()}),
 * never from input. Plain data.
 *
 * The columns other modules contribute about the customer (owner 2026-12-09, «Kundennr.») arrive as
 * `$contactColumns` (module-contact's {@see ContactColumnSearch}): their searches, and the sort when
 * the list is sorted by one of them — the only sort besides {@see SORTS} accepted.
 */
final class OrderSearch
{
    public const SORTS = ['number', 'date', 'service', 'name', 'amount', 'invoice'];

    /** @param list<string>|null $statusCodes null = no status filter; [] = a view no status falls into (nothing) */
    public function __construct(
        public readonly ?array $statusCodes = null,
        public readonly ?int $number = null,
        public readonly ?string $dateFrom = null,   // Y-m-d, inclusive
        public readonly ?string $dateTo = null,     // Y-m-d, inclusive
        public readonly ?string $name = null,       // part of the customer's name (company, last or first name)
        public readonly ?string $subject = null,    // part of the subject
        public readonly ?string $amount = null,     // the gross total, a decimal string
        public readonly ?string $serviceFrom = null, // Y-m-d: «Leistung» overlaps this day range (owner 2026-10-16)
        public readonly ?string $serviceTo = null,   // Y-m-d, inclusive
        public readonly string $sort = 'number',
        public readonly bool $descending = true,
        public readonly ?int $invoiceNumber = null,
        // true = the DELETED orders only (the tab «Gelöscht», ADR-054 decision 14); false = every list hides them.
        public readonly bool $deleted = false,   // the booked invoice's number (owner 2026-10-22: its own column)
        public readonly ?ContactColumnSearch $contactColumns = null,
    ) {
        if (!in_array($sort, self::SORTS, true) && !($contactColumns?->sorts($sort) ?? false)) {
            throw new \InvalidArgumentException("Unknown order sort '{$sort}'");
        }
    }
}
