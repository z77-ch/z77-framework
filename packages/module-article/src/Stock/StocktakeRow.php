<?php

namespace Z77\Module\Article\Stock;

use Z77\Shared\Money\Money;

/**
 * ONE article of a stocktake's list (P7b stage 5): while the stocktake is open read live from the
 * article master and the journal, afterwards from the frozen line ({@see StocktakeReader}).
 * Quantities in thousandths.
 */
final class StocktakeRow
{
    public function __construct(
        public readonly int $variantId,
        public readonly string $number,
        public readonly string $name,
        public readonly string $unit,
        /** The stock at the count time — what the system says. */
        public readonly int $expected,
        /** null = not counted. */
        public readonly ?int $counted,
        public readonly ?Money $costPrice,
    ) {}

    public function isCounted(): bool
    {
        return $this->counted !== null;
    }

    /** Counted − expected; null while not counted. */
    public function difference(): ?int
    {
        return $this->counted === null ? null : $this->counted - $this->expected;
    }

    /** What the valued list carries: the counted quantity, uncounted the stock at the count time. */
    public function quantity(): int
    {
        return $this->counted ?? $this->expected;
    }

    /** Quantity × cost price, rounded half away from zero to the centime; null without a cost price. */
    public function value(): ?Money
    {
        return $this->costPrice?->multiplyByRatio($this->quantity(), 1000);
    }
}
