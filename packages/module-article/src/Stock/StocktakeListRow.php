<?php

namespace Z77\Module\Article\Stock;

use Z77\Module\Article\Stock\Entities\Stocktake;
use Z77\Shared\Money\Money;

/** ONE row of Lager › Inventur (P7b stage 5): a stocktake and the figures of its list. */
final class StocktakeListRow
{
    public function __construct(
        public readonly Stocktake $stocktake,
        public readonly int $total,
        public readonly int $counted,
        public readonly int $differences,
        /** null = no article of the list carries a cost price. */
        public readonly ?Money $value,
    ) {}
}
