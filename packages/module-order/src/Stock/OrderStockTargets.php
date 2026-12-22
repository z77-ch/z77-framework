<?php

namespace Z77\Module\Order\Stock;

use Z77\Module\Article\Stock\StockLineTarget;
use Z77\Module\Debtor\Entities\LineType;
use Z77\Module\Order\Entities\OrderPhase;
use Z77\Module\Order\Entities\SalesOrderLine;

/**
 * The TARGET quantities of an order's lines in a PHASE (plan §8.1, ADR-043 decision 11 with the
 * addenda 2026-10-14 and 2026-10-15 — the phase carries the stock behaviour, a status none) — pure,
 * the harness checks it offline (section T):
 *
 *   - every ARTICLE line (a variant referenced) becomes one {@see StockLineTarget}: `reserved` =
 *     the quantity if the phase reserves (`confirmed`), `consumed` = the quantity if it consumes
 *     (`delivered`, `closed`),
 *     otherwise `0.000`; a NEGATIVE quantity stays negative (an inflow — a return);
 *   - a LUMP-SUM article line has no quantity: it counts as ONE unit (decided at build 2026-10-14 —
 *     a lump-sum article is a valid article, and leaving it out would let a stock-relevant one
 *     drift silently);
 *   - free and text lines and group heads are NOT sent (they move no stock — only a line with an
 *     article is; an article line beneath a group head is sent like any other);
 *   - the line reference is the line ID — stable across saves (`OrderService::update()` rewrites
 *     lines in place), so the journal (keyed by line AND variant) books only real differences.
 *
 * The article's flag «führt Bestand» plays no part, neither here nor in the ledger: every article line is
 * journalled, the flag decides only what is shown and counted (ADR-043 addendum 2026-12-18 point 3).
 */
final class OrderStockTargets
{
    /**
     * @param list<SalesOrderLine> $lines the order's COMPLETE current lines (ids assigned)
     * @return list<StockLineTarget>
     * @throws \LogicException an article line without an id (not flushed yet) or without a variant id
     */
    public static function of(array $lines, OrderPhase $phase): array
    {
        $targets = [];
        foreach ($lines as $line) {
            if (!$line->isArticleLine()) {
                continue;
            }
            if ($line->getId() === null || $line->getVariant()?->getId() === null) {
                throw new \LogicException('An article line reaches the stock seam with its id and its variant id — flush first');
            }
            $targets[] = self::target((int) $line->getId(), (int) $line->getVariant()->getId(), $line->type(), $line->getQuantity(), $phase);
        }

        return $targets;
    }

    /**
     * The target of ONE article line from its stored values — the rule {@see of()} applies, for a
     * reader that has the rows and not the entities ({@see OrderStockSource::documents()}).
     */
    public static function target(int $lineId, int $variantId, LineType $type, ?string $quantity, OrderPhase $phase): StockLineTarget
    {
        // A lump-sum article line counts as one unit.
        $quantity = $type === LineType::LumpSum ? '1.000' : StockLineTarget::quantity((string) $quantity);

        return new StockLineTarget(
            (string) $lineId,
            $variantId,
            $phase->reservesStock() ? $quantity : StockLineTarget::ZERO,
            $phase->consumesStock() ? $quantity : StockLineTarget::ZERO,
        );
    }
}
