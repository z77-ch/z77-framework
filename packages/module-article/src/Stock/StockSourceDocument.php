<?php

namespace Z77\Module\Article\Stock;

/**
 * One document of a {@see StockSource} that holds stock now: its reference, the group the go-live
 * step counts it under («Termin») and its targets — what a {@see StockRequest} of it would carry.
 */
final class StockSourceDocument
{
    /** @param list<StockLineTarget> $targets */
    public function __construct(
        public readonly string $ref,
        public readonly string $group,
        public readonly array $targets,
    ) {
    }

    /** Whether the document reserves (else it consumes) — how the confirmation words its group. */
    public function reserves(): bool
    {
        foreach ($this->targets as $target) {
            if ($target->reserved !== StockLineTarget::ZERO) {
                return true;
            }
        }

        return false;
    }
}
