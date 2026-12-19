<?php

namespace Z77\Module\Order\Stock;

use Z77\Module\Article\Stock\StockGoLive;
use Z77\Module\Article\Stock\StockSourceLink;
use Z77\Module\Order\Entities\OrderStatus;
use Z77\Module\Order\Entities\SalesOrder;
use Z77\Module\Order\Repositories\OrderStatusRepository;
use Z77\Module\Order\Ui\OrderLayout;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * What the stock screens show of an ORDER's movements (P7b stage 2, owner board answer 3,
 * 2026-12-18: «the lock of an order movement opens the order») — declared under
 * `stockSourceLinks` in `orderConfig.inc.php`; article's Lager › Bewegungen asks it, never names it.
 *
 *   - the kind: «Auftrag»;
 *   - a reference (the order id `OrderService::syncStock()` sends) → «Auftrag <number>» and the
 *     order window `/backend/order/order/edit?id=<id>` — a deleted order too (its window shows it
 *     read-only); an id no longer in the table shows as stored;
 *   - a trigger → the step: `status:<from>><to>` → «<from label> → <to label>» (the codes when a
 *     status is gone), `create` → «Erfasst», `lines` → «Positionen geändert», `delete` → «Gelöscht»,
 *     `resync` → «Lager in Betrieb genommen» (stage 4).
 *
 * Read-only, two queries for a page of movements.
 */
final class OrderStockSourceLink implements StockSourceLink
{
    public const SOURCE_TYPE = 'order';

    private const STEPS = [
        'create' => 'Erfasst',
        'lines'  => 'Positionen geändert',
        'delete' => 'Gelöscht',
        StockGoLive::TRIGGER => 'Lager in Betrieb genommen',
    ];

    public function sourceType(): string
    {
        return self::SOURCE_TYPE;
    }

    public function kindLabel(): string
    {
        return 'Auftrag';
    }

    public function documents(UnifiedEntityManager $em, array $refs): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $refs), static fn(int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $documents = [];
        /** @var SalesOrder $order */
        foreach ($em->getRepository(SalesOrder::class)->findBy(['id' => $ids]) as $order) {
            $documents[(string) $order->getId()] = [
                'label' => 'Auftrag ' . $order->documentNumber(),
                'href'  => OrderLayout::BASE . '/edit?id=' . (int) $order->getId(),
            ];
        }

        return $documents;
    }

    public function steps(UnifiedEntityManager $em, array $triggers): array
    {
        $labels = null;
        $steps  = [];
        foreach (array_unique($triggers) as $trigger) {
            if (isset(self::STEPS[$trigger])) {
                $steps[$trigger] = self::STEPS[$trigger];
                continue;
            }
            if (preg_match('/^status:([^>]*)>(.*)$/', $trigger, $m) !== 1) {
                continue;
            }
            $labels ??= $this->statusLabels($em);
            $steps[$trigger] = ($labels[$m[1]] ?? $m[1]) . ' → ' . ($labels[$m[2]] ?? $m[2]);
        }

        return $steps;
    }

    /** @return array<string, string> status code → label */
    private function statusLabels(UnifiedEntityManager $em): array
    {
        /** @var OrderStatusRepository $repo */
        $repo   = $em->getRepository(OrderStatus::class);
        $labels = [];
        foreach ($repo->allInOrder() as $status) {
            $labels[$status->getCode()] = $status->getLabel();
        }

        return $labels;
    }
}
