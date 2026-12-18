<?php

namespace Z77\Module\Article\Stock;

/**
 * ONE movement the journal must write for one key of a source — (line ref, variant id, place),
 * p7b-stock-plan.md §2 P3 — as {@see StockDifference} computed it: the change of the stock on hand
 * (`quantityDelta`, negative = goods leave) and of the reservation (`reservedDelta`), in
 * thousandths ({@see Thousandths}); `bringsBack` = consumed stock comes back (the row carries the
 * reversal reason, ADR-043 decision 14). Plain data.
 */
final class StockDelta
{
    public function __construct(
        public readonly string $lineRef,
        public readonly int $variantId,
        public readonly string $place,
        public readonly int $quantityDelta,
        public readonly int $reservedDelta,
        public readonly bool $bringsBack,
    ) {
    }
}
