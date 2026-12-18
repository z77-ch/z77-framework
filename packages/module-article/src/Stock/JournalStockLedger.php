<?php

namespace Z77\Module\Article\Stock;

use Z77\Module\Article\Stock\Entities\StockMovement;
use Z77\Module\Article\Stock\Repositories\StockMovementRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The stock ledger of P7b (p7b-stock-plan.md §5, ADR-043 decisions 9–15 with the addendum
 * 2026-12-18): it books the DIFFERENCE between the journal and the target state a source sends.
 *
 *   1. reads what the journal holds for the source ({@see StockMovementRepository::heldBy()});
 *   2. computes the difference ({@see StockDifference} — a negative reservation counts as zero,
 *      every article line is booked whatever «führt Bestand» says, consumed stock coming back
 *      needs the request's confirmation, else {@see StockReasonRequiredException} and nothing is
 *      written);
 *   3. inserts one movement per changed key through {@see MovementWriter}.
 *
 * A repeated call finds no difference and books nothing (decision 12). It JOINS the caller's open
 * unit of work (decision 13; outside one it opens its own) and never posts (decision 18). It takes
 * NO lock (addendum point 1, §6.1): it reads only the journal of ONE source, which the source's
 * own row lock already protects, and writes only inserts; nothing refuses on stock — negative
 * stock is allowed (addendum point 2).
 */
final class JournalStockLedger implements StockLedger
{
    public function __construct(private readonly UnifiedEntityManager $em)
    {
    }

    public function bringTo(StockRequest $request): StockResult
    {
        return $this->em->getTransaction(StockMovement::class)->run(function () use ($request): StockResult {
            /** @var StockMovementRepository $journal */
            $journal = $this->em->getRepository(StockMovement::class);
            $deltas  = StockDifference::of($request, $journal->heldBy($request->sourceType, $request->sourceRef));
            if ($deltas === []) {
                return StockResult::none();
            }

            return StockResult::booked((new MovementWriter($this->em))->forSource($request, $deltas, new \DateTimeImmutable()));
        });
    }
}
