<?php

namespace Z77\Module\Article\Stock\Repositories;

use Z77\Module\Article\Stock\Thousandths;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Reads of the stock journal (`stock_movement`, p7b-stock-plan.md §4). Report SQL on the
 * connection of the same EntityManager (ADR-039 decision 8) — it sees the movements the current
 * unit of work wrote; a Doctrine-only deviation from `RepositoryInterface`, like every report.
 * No locking read: the journal of one source is protected by the SOURCE's own row lock (§6.1).
 */
class StockMovementRepository extends DoctrineRepository
{
    /**
     * What the journal holds for ONE source: per key (line ref, variant, place) the reserved sum
     * and the consumed sum (= −Σ `quantity_delta`), in thousandths — the state the difference is
     * taken against (§5.1 step 1). Keys whose sums are both zero are returned too (harmless).
     *
     * @return list<array{line_ref: string, variant_id: int, place_code: string, reserved: int, consumed: int}>
     */
    public function heldBy(string $sourceType, string $sourceRef): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT line_ref, variant_id, place_code, SUM(reserved_delta) AS reserved_sum, SUM(quantity_delta) AS quantity_sum'
            . ' FROM stock_movement WHERE source_type = ? AND source_ref = ?'
            . ' GROUP BY line_ref, variant_id, place_code ORDER BY MIN(id)',
            [$sourceType, $sourceRef]
        );

        return array_map(static fn(array $row): array => [
            'line_ref'   => (string) $row['line_ref'],
            'variant_id' => (int) $row['variant_id'],
            'place_code' => (string) $row['place_code'],
            'reserved'   => Thousandths::of((string) $row['reserved_sum']),
            'consumed'   => -Thousandths::of((string) $row['quantity_sum']),
        ], $rows);
    }
}
