<?php

namespace Z77\Module\Article\Stock;

/**
 * What one {@see StockLedger::bringTo()} did: how many movements it journalled — 0 when the
 * journal already held the target (a repeated call), and always 0 for {@see PendingStockLedger},
 * which journals nothing. The movements themselves are the journal's ({@see JournalStockLedger});
 * a source does not read them back.
 */
final class StockResult
{
    private function __construct(public readonly int $movements)
    {
    }

    /** Nothing was booked — the journal already held the target (or a ledger that journals nothing). */
    public static function none(): self
    {
        return new self(0);
    }

    /** $count movements were journalled. */
    public static function booked(int $count): self
    {
        if ($count < 0) {
            throw new \InvalidArgumentException('A movement count is never negative');
        }

        return new self($count);
    }

    public function hasMovements(): bool
    {
        return $this->movements > 0;
    }
}
