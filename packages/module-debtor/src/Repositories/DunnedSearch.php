<?php

namespace Z77\Module\Debtor\Repositories;

/**
 * What the dunning screen's tabs «Gemahnt» and «Erledigt» ask the database for (owner 2026-12-09):
 * the TAB — the dunned invoices with something open on the invoice or its fees (`dunned`, F5) or
 * with nothing open (`settled`) — and the column criteria and the toolbar filters, AND-ed: the
 * invoice number exact, the addressee's name as a part, the notice date and the settled date as
 * ranges, the open amount exact; the filters «Mahnlauf» (a run id), «Stufe» (a level code),
 * «Versand» (the notice ids the outbox covers, kept or left out), «Zeitraum» (settled on or after)
 * and «Wie» (the settlement). Every value is bound; the sort key selects from a fixed map
 * ({@see DunningNoticeRepository::dunnedInvoices()}), never from input. Built by
 * `Ui\DunningListing`, plain data.
 */
final class DunnedSearch
{
    public const TAB_DUNNED  = 'dunned';
    public const TAB_SETTLED = 'settled';

    public const SORTS = ['number', 'name', 'level', 'date', 'open', 'fee', 'settled'];

    /**
     * @param list<int>|null $noticeIds  null = not narrowed; with $excludeNotices the ids are left OUT
     */
    public function __construct(
        public readonly string $tab = self::TAB_DUNNED,
        public readonly ?int $number = null,
        public readonly ?string $name = null,       // part of the addressee's name
        public readonly ?string $dateFrom = null,   // the notice date, Y-m-d, inclusive
        public readonly ?string $dateTo = null,
        public readonly ?string $open = null,       // the invoice's open amount today, a decimal string
        public readonly ?string $settledFrom = null,
        public readonly ?string $settledTo = null,
        public readonly ?int $runId = null,
        public readonly ?string $levelCode = null,
        public readonly ?array $noticeIds = null,
        public readonly bool $excludeNotices = false,
        public readonly ?string $since = null,      // «Zeitraum»: settled on or after, Y-m-d
        public readonly ?string $settlement = null, // «Wie»: DunnedInvoice::PAID | CREDITED | WRITTEN_OFF
        public readonly string $sort = 'date',
        public readonly bool $descending = true,
    ) {
        if (!in_array($tab, [self::TAB_DUNNED, self::TAB_SETTLED], true) || !in_array($sort, self::SORTS, true)
            || ($settlement !== null && !isset(DunnedInvoice::SETTLEMENTS[$settlement]))) {
            throw new \InvalidArgumentException("Unknown dunned-invoice tab '{$tab}', sort '{$sort}' or settlement");
        }
    }
}
