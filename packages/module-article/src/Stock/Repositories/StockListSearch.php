<?php

namespace Z77\Module\Article\Stock\Repositories;

/**
 * What Lager › Bestand asks the journal for (P7b stage 2, board «Lager · 1»): the variants of the
 * articles that keep stock («führt Bestand» — the flag decides what is SHOWN, ADR-043 addendum
 * 2026-12-18 point 3), narrowed by the column searches (part of the number, part of the name), the
 * product groups (a group WITH its sub-groups — ids from `ProductGroupTree::subtreeIds()`), the
 * filter «Bestand» (only a negative stock on hand) and «Status» (active / all / inactive). Every
 * value is bound; the sort key selects from a fixed map ({@see StockMovementRepository::stockList()}),
 * never from input. Plain data, built by `Ui\StockListing`.
 */
final class StockListSearch
{
    public const SORTS  = ['number', 'name', 'on_hand', 'reserved', 'available'];
    public const ACTIVE = ['active', 'all', 'inactive'];

    public function __construct(
        public readonly ?string $number = null,     // part of the article number
        public readonly ?string $name = null,       // part of the name
        /** @var list<int>|null the groups the product must hang in; null = any */
        public readonly ?array $groupIds = null,
        public readonly bool $negativeOnly = false, // only a stock on hand below zero
        public readonly string $active = 'active',
        public readonly string $sort = 'number',
        public readonly bool $descending = false,
    ) {
        if (!in_array($sort, self::SORTS, true)) {
            throw new \InvalidArgumentException("Unknown stock sort '{$sort}'");
        }
        if (!in_array($active, self::ACTIVE, true)) {
            throw new \InvalidArgumentException("Unknown active state '{$active}'");
        }
    }

    /** Whether the page needs the figures of EVERY variant (a sort or filter by a figure). */
    public function needsAllFigures(): bool
    {
        return $this->negativeOnly || !in_array($this->sort, ['number', 'name'], true);
    }
}
