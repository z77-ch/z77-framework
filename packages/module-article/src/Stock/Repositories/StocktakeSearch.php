<?php

namespace Z77\Module\Article\Stock\Repositories;

/** What Lager › Inventur asks for: the tab (open or not), the column searches, the order. */
final class StocktakeSearch
{
    public const SORTS = ['number', 'time'];

    public function __construct(
        public readonly bool $open,
        public readonly ?int $number = null,
        /** @var array{0: string, 1: string}|null count time, first and last day (Y-m-d) */
        public readonly ?array $period = null,
        public readonly ?string $scope = null,       // part of «Alle Lagerartikel» or the group's path
        public readonly ?string $actor = null,       // part of who closed it, while open who opened it
        public readonly string $sort = 'number',
        public readonly bool $descending = true,
    ) {
        if (!in_array($sort, self::SORTS, true)) {
            throw new \InvalidArgumentException("Unknown stocktake sort '{$sort}'");
        }
    }
}
