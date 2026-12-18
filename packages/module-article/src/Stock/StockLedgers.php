<?php

namespace Z77\Module\Article\Stock;

use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * Which {@see StockLedger} a source uses when it is not handed one (plan §8.1). A source's service
 * takes an OPTIONAL ledger in its constructor — the harness injects a spy or a refusing double
 * (the `AccountingGateway` model) — and asks here otherwise.
 *
 * P7b stage 1 (2026-12-18): the {@see JournalStockLedger}, built on $em — it joins the caller's
 * unit of work (ADR-043 decision 13). Always on, no setting (owner Q5, ADR-043 addendum
 * 2026-12-18 point 5). $actor is kept for the signature the sources already call: the movements
 * carry the actor the REQUEST names (`StockRequest::$actor`, mandatory).
 */
final class StockLedgers
{
    public static function default(UnifiedEntityManager $em, string $actor): StockLedger
    {
        return new JournalStockLedger($em);
    }
}
