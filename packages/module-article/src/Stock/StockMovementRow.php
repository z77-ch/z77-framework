<?php

namespace Z77\Module\Article\Stock;

/**
 * ONE row of Lager › Bewegungen (P7b stage 2): a journal movement with its article — read-only,
 * the movement is never changed ({@see Repositories\StockMovementRepository::movements()}).
 * Deltas in thousandths; the source's references opaque — the screen asks the source's
 * {@see StockSourceLink} for their words.
 */
final class StockMovementRow
{
    public function __construct(
        public readonly int $id,
        public readonly \DateTimeImmutable $effectiveAt,
        public readonly int $variantId,
        public readonly string $number,
        public readonly string $name,
        public readonly string $unit,
        public readonly string $kind,
        public readonly string $sourceType,
        public readonly string $sourceRef,
        public readonly string $trigger,
        public readonly ?string $reason,
        public readonly string $actor,
        public readonly int $quantityDelta,
        public readonly int $reservedDelta,
    ) {}
}
