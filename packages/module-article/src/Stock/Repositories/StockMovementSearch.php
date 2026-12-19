<?php

namespace Z77\Module\Article\Stock\Repositories;

/**
 * What Lager › Bewegungen asks the journal for (P7b stage 2, board «Lager · 2»): the movements of
 * the articles that keep stock («führt Bestand» — what is shown, ADR-043 addendum 2026-12-18 point
 * 3), newest first, narrowed by the column searches (part of the article number, part of the name,
 * the period of «Zeitpunkt» — `[from, to]` as `Y-m-d`, inclusive), the filter «Art» (a kind, or a
 * source type for the movements of one source) and the product groups (a group WITH its
 * sub-groups). Every value is bound. Plain data, built by `Ui\StockMovementListing`.
 */
final class StockMovementSearch
{
    public function __construct(
        public readonly ?string $number = null,
        public readonly ?string $name = null,
        /** @var array{0: string, 1: string}|null */
        public readonly ?array $period = null,
        public readonly ?string $kind = null,        // a non-source kind (`receipt` …); null = any
        public readonly ?string $sourceType = null,  // the movements of one source (`order`); null = any
        /** @var list<int>|null */
        public readonly ?array $groupIds = null,
        public readonly bool $descending = true,
    ) {
    }
}
