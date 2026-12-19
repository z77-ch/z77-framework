<?php

namespace Z77\Module\Article\Stock;

/**
 * What one run of {@see StockSource::resync()} did: how many documents are in the journal now, the
 * ones that failed (each with a German sentence for the user, nothing of it written) and how many
 * were not reached because the run's time was up. Both are simply still missing in the journal —
 * the next run takes them.
 */
final class StockResyncResult
{
    /** @param list<array{ref: string, message: string}> $failures */
    public function __construct(
        public readonly int $taken,
        public readonly int $movements = 0,
        public readonly array $failures = [],
        public readonly int $left = 0,
    ) {
    }

    public function isComplete(): bool
    {
        return $this->failures === [] && $this->left === 0;
    }
}
