<?php

namespace Z77\Module\Article\Stock;

use Z77\Module\Article\Stock\Entities\StockMovement;
use Z77\Module\Article\Stock\Repositories\StockMovementRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * THE read model of stock figures (P7b stage 2, p7b-stock-plan.md §4.2, §12 stage 2): on hand,
 * reserved, available per variant, and the stock on hand at a moment. Every figure is a SUM over
 * the journal `stock_movement` (P1, owner Q1 — no balance row, no counter), summed over all
 * places (§10). Read-only; one query per call, never one per variant.
 *
 * It does not read «führt Bestand»: WHICH variants are shown and counted is the screen's question
 * (ADR-043 addendum 2026-12-18 point 3); a variant asked for gets its figures whatever the flag.
 * The paged stock list and the movement list have their own queries
 * ({@see StockMovementRepository::stockList()}, {@see StockMovementRepository::movements()}).
 */
final class StockFigures
{
    public function __construct(private readonly UnifiedEntityManager $em)
    {
    }

    /**
     * The figures of $variantIds — every id asked for is answered (none booked = zeros).
     *
     * @param list<int> $variantIds
     * @return array<int, StockFigure> variant id → figures
     */
    public function of(array $variantIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $variantIds), static fn(int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $sums    = $this->journal()->sumsOf($ids);
        $figures = [];
        foreach ($ids as $id) {
            $figures[$id] = new StockFigure($id, $sums[$id]['on_hand'] ?? 0, $sums[$id]['reserved'] ?? 0);
        }

        return $figures;
    }

    /** The figures of ONE variant. */
    public function ofVariant(int $variantId): StockFigure
    {
        return $this->of([$variantId])[$variantId] ?? StockFigure::none($variantId);
    }

    /**
     * What is available FOR ONE SOURCE DOCUMENT (P7b stage 6, the hint of the order window): on hand
     * minus what OTHERS reserve — the document's own reservation is not counted against it.
     * $sourceRef null = a document that is not saved yet (it holds nothing).
     *
     * A variant whose stock was NEVER RECORDED is left out ({@see StockMovementRepository::recorded()}):
     * its sum says nothing about the shelf, only what documents took. One brought to 0 by a stocktake
     * is in.
     *
     * @param list<int> $variantIds
     * @return array<int, int> variant id → thousandths, only variants with a recorded stock
     */
    public function availableFor(array $variantIds, string $sourceType, ?string $sourceRef): array
    {
        $recorded  = $this->journal()->recorded(array_values(array_unique($variantIds)));
        $available = array_map(static fn(StockFigure $figure): int => $figure->available(), $this->of($recorded));
        if ($available === [] || $sourceRef === null) {
            return $available;
        }
        foreach ($this->journal()->heldBy($sourceType, $sourceRef) as $held) {
            if (isset($available[$held['variant_id']])) {
                $available[$held['variant_id']] += $held['reserved'];
            }
        }

        return $available;
    }

    /**
     * The stock on hand at $moment («Bestand am Stichtag», §4.2): Σ `quantity_delta` of the
     * movements whose `effective_at` ≤ $moment — a stocktake difference counts at its count time
     * (P6). For a DAY pass its last second (`23:59:59`). $variantIds null = every variant that
     * has a movement until then.
     *
     * @param list<int>|null $variantIds
     * @return array<int, int> variant id → thousandths (asked ids without a movement: 0)
     */
    public function onHandAt(\DateTimeImmutable $moment, ?array $variantIds = null): array
    {
        $ids  = $variantIds === null ? null : array_values(array_unique(array_filter(array_map('intval', $variantIds), static fn(int $id) => $id > 0)));
        $sums = $this->journal()->onHandAt($moment, $ids);
        if ($ids === null) {
            return $sums;
        }
        $result = [];
        foreach ($ids as $id) {
            $result[$id] = $sums[$id] ?? 0;
        }

        return $result;
    }

    private function journal(): StockMovementRepository
    {
        return $this->em->getRepository(StockMovement::class);
    }
}
