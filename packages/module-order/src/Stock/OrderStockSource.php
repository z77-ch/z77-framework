<?php

namespace Z77\Module\Order\Stock;

use Z77\Module\Article\Stock\StockResyncResult;
use Z77\Module\Article\Stock\StockSource;
use Z77\Module\Article\Stock\StockSourceDocument;
use Z77\Module\Debtor\Entities\LineType;
use Z77\Module\Order\Entities\OrderStatus;
use Z77\Module\Order\Entities\SalesOrder;
use Z77\Module\Order\Repositories\OrderStatusRepository;
use Z77\Module\Order\Repositories\SalesOrderRepository;
use Z77\Module\Order\Services\OrderService;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The orders as a SOURCE of the go-live step «Lager in Betrieb nehmen» (P7b stage 4,
 * p7b-stock-plan.md §6.5 point 1) — declared under `stockSources` in `orderConfig.inc.php`;
 * module-article's `StockGoLive` asks it, never names it.
 *
 *   - the documents: every order in Termin or Geliefert (`OrderPhase::holdsOpenStock()`), neither
 *     deleted nor `stock_exempt`, with the targets of its article lines ({@see OrderStockTargets},
 *     the rule every order write sends by), grouped by the PHASE's name;
 *   - the resync: {@see OrderService::resyncStock()} — the one write path, the one stock call.
 */
final class OrderStockSource implements StockSource
{
    public function sourceType(): string
    {
        return OrderStockSourceLink::SOURCE_TYPE;
    }

    public function documents(UnifiedEntityManager $em): array
    {
        /** @var OrderStatusRepository $statuses */
        $statuses = $em->getRepository(OrderStatus::class);
        $phases   = [];
        foreach ($statuses->allInOrder() as $status) {
            if ($status->getPhase()->holdsOpenStock()) {
                $phases[$status->getCode()] = $status->getPhase();
            }
        }
        /** @var SalesOrderRepository $orders */
        $orders  = $em->getRepository(SalesOrder::class);
        $targets = [];
        $phaseOf = [];
        foreach ($orders->stockLines(array_map('strval', array_keys($phases))) as $row) {
            $phase = $phases[$row['status_code']];
            $phaseOf[$row['order_id']]   = $phase;
            $targets[$row['order_id']][] = OrderStockTargets::target($row['line_id'], $row['variant_id'], LineType::from($row['type']), $row['quantity'], $phase);
        }
        // Along the ladder — Termin before Geliefert —, then by order.
        uksort($targets, static fn(int $a, int $b): int => [$phaseOf[$a]->rank(), $a] <=> [$phaseOf[$b]->rank(), $b]);
        $documents = [];
        foreach ($targets as $id => $lines) {
            $documents[] = new StockSourceDocument((string) $id, $phaseOf[$id]->label(), $lines);
        }

        return $documents;
    }

    public function noun(int $count): string
    {
        return $count === 1 ? 'Auftrag' : 'Aufträge';
    }

    public function resync(UnifiedEntityManager $em, string $actor, array $refs, \Closure $goOn): StockResyncResult
    {
        return (new OrderService($em, $actor))->resyncStock(array_map('intval', $refs), $goOn);
    }
}
