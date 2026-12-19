<?php

namespace Z77\Module\Article\Stock;

use Z77\Module\Article\Entities\Variant;
use Z77\Module\Article\Stock\Entities\StockMovement;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * THE one place that inserts stock movements (p7b-stock-plan.md §2 P4, ADR-040 «one write path»):
 * the journal ledger today, the manual movements and the stocktake with their stages. Nothing else
 * creates a {@see StockMovement} (harness N greps for it). Inserts only; it joins the caller's
 * unit of work and flushes, so a second call in the same unit of work reads what this one wrote.
 *
 * @internal module-article's stock services only
 */
final class MovementWriter
{
    public function __construct(private readonly UnifiedEntityManager $em)
    {
    }

    /**
     * The movements of one source request (§5.1 step 6): kind `source`, the request's origin,
     * trigger and actor; the confirmation's reason on the rows that bring consumed stock back.
     *
     * @param list<StockDelta> $deltas
     * @return int the number of movements written
     * @throws \LogicException a variant that does not exist
     */
    public function forSource(StockRequest $request, array $deltas, \DateTimeImmutable $now): int
    {
        $variants = $this->em->getRepository(Variant::class);
        foreach ($deltas as $delta) {
            /** @var Variant|null $variant */
            $variant = $variants->find($delta->variantId);
            if ($variant === null) {
                throw new \LogicException("Stock line '{$delta->lineRef}' names variant {$delta->variantId}, which does not exist");
            }
            $this->em->persist(new StockMovement(
                $variant,
                $delta->place,
                $delta->quantityDelta,
                $delta->reservedDelta,
                StockMovement::KIND_SOURCE,
                $request->sourceType,
                $request->sourceRef,
                $delta->lineRef,
                $request->trigger,
                $delta->bringsBack ? $request->confirmation?->reason : null,
                $request->actor,
                $now,
                $now,
            ));
        }
        if ($deltas !== []) {
            $this->em->flush();
        }

        return count($deltas);
    }

    /**
     * The differences of one stocktake (§6.3, ADR-043 decision 17): kind `stocktake`, one movement
     * per counted article that differs, EFFECTIVE at the count time and booked now. No reservation
     * moves, there is no reason — the document is the stocktake itself.
     *
     * @param list<StockDelta> $deltas
     * @return int the number of movements written
     */
    public function forStocktake(int $stocktakeId, \DateTimeImmutable $countTime, string $actor, array $deltas, \DateTimeImmutable $now): int
    {
        $variants = $this->em->getRepository(Variant::class);
        foreach ($deltas as $delta) {
            /** @var Variant $variant */
            $variant = $variants->find($delta->variantId) ?? throw new \LogicException("Stocktake {$stocktakeId} names variant {$delta->variantId}, which does not exist");
            $this->em->persist(new StockMovement(
                $variant,
                $delta->place,
                $delta->quantityDelta,
                0,
                StocktakeService::SOURCE,
                StocktakeService::SOURCE,
                (string) $stocktakeId,
                $delta->lineRef,
                StocktakeService::SOURCE,
                null,
                $actor,
                $now,
                $countTime,
            ));
        }
        if ($deltas !== []) {
            $this->em->flush();
        }

        return count($deltas);
    }
}
