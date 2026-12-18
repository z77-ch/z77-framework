<?php

namespace Z77\Module\Article\Stock;

/**
 * A stock ledger that books NOTHING and NEVER refuses — the ledger of P7 slim, kept as a harness
 * double (tests/module-debtor.php wraps it where only the order's invoicing is under test). It
 * accepts every valid {@see StockRequest} — the request validated itself on construction.
 *
 * Production code never uses it: since P7b stage 1 {@see StockLedgers::default()} returns the
 * {@see JournalStockLedger} (article.md rules).
 */
final class PendingStockLedger implements StockLedger
{
    public function bringTo(StockRequest $request): StockResult
    {
        return StockResult::none();
    }
}
