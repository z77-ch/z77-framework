<?php

namespace Z77\Module\Article\Stock;

use Z77\Shared\Money\Money;

/**
 * ONE row of Lager › Bestand (P7b stage 2): a variant of an article that keeps stock, with its
 * figures (thousandths) and its cost price. Read from the journal and the article master in one
 * query ({@see Repositories\StockMovementRepository::stockList()}).
 */
final class StockListRow
{
    public function __construct(
        public readonly int $variantId,
        public readonly int $productId,
        public readonly string $number,
        public readonly string $name,
        public readonly string $unit,
        public readonly int $groupId,
        public readonly bool $active,
        public readonly StockFigure $figure,
        public readonly ?Money $costPrice,
    ) {}

    /** On hand × cost price, rounded half away from zero to the centime; null without a cost price. */
    public function value(): ?Money
    {
        return $this->costPrice?->multiplyByRatio($this->figure->onHand, 1000);
    }
}
