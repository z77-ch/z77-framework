<?php

namespace Z77\Module\Article\Stock;

/**
 * The stock figures of ONE variant at the moment they were read (P7b stage 2, p7b-stock-plan.md
 * §4.2) — sums of the journal over all places, in thousandths:
 *
 *   - on hand («Bestand») = Σ `quantity_delta`
 *   - reserved («Reserviert») = Σ `reserved_delta`
 *   - available («Verfügbar») = on hand − reserved
 *
 * A figure of the moment, never a promise (plan §6.4): nothing refuses on stock (owner Q2 —
 * negative stock is allowed and shown red).
 */
final class StockFigure
{
    public function __construct(
        public readonly int $variantId,
        public readonly int $onHand,
        public readonly int $reserved,
    ) {}

    /** No movement at all — the figures of a variant the journal does not know yet. */
    public static function none(int $variantId): self
    {
        return new self($variantId, 0, 0);
    }

    /** Thousandths: on hand − reserved. */
    public function available(): int
    {
        return $this->onHand - $this->reserved;
    }
}
