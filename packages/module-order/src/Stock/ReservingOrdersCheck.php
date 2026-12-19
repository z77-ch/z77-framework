<?php

namespace Z77\Module\Order\Stock;

use Z77\Core\DI;
use Z77\Module\Article\Stock\QuantityFormat;
use Z77\Module\Article\Stock\Thousandths;
use Z77\Module\Order\Entities\OrderStatus;
use Z77\Module\Order\Entities\SalesOrder;
use Z77\Module\Order\Repositories\OrderStatusRepository;
use Z77\Module\Order\Repositories\SalesOrderRepository;
use Z77\Module\Order\Services\OrderStatuses;
use Z77\Module\Order\Ui\OrderLayout;
use Z77\Persistence\Doctrine\OpenWork\Finding;
use Z77\Persistence\Doctrine\OpenWork\OpenWorkCheckInterface;

/**
 * order's answer to a stocktake (P7b stage 5, p7b-stock-plan.md §6.5 point 2, owner Q7): the orders
 * whose status RESERVES stock (phase `confirmed`, «Termin» — `OrderPhase::reservesStock()`, no code
 * is named) with a line of a counted article. A WARNING, not a block: its goods lie in the store and
 * are counted; delivered already without the order having moved on, they show up as a difference.
 *
 * Left out: deleted orders, orders exempt from stock (`stock_exempt` — taken over from before the
 * stock), and lines that reserve nothing (a return, quantity below zero). A lump-sum line counts as
 * one unit, as everywhere ({@see OrderStockTargets::quantityOf()}).
 *
 * Registered under the open-work scope `stocktake` in `orderConfig`; the scope, its parameters
 * (`countTime`, `variantIds`) and the facts of a finding are module-article's
 * ({@see \Z77\Module\Article\Stock\StocktakeOpenWork}). One finding per order, by number.
 */
final class ReservingOrdersCheck implements OpenWorkCheckInterface
{
    public function check(string $scope, array $parameters): iterable
    {
        $variantIds = $parameters['variantIds'] ?? null;
        if (!is_array($variantIds)) {
            throw new \InvalidArgumentException("Open-work scope '{$scope}' passes 'variantIds' as a list of ids — got " . get_debug_type($variantIds));
        }
        $em = DI::getUnifiedEntityManager();
        /** @var OrderStatusRepository $statusRepo */
        $statusRepo = $em->getRepository(OrderStatus::class);
        $codes      = [];
        foreach ((new OrderStatuses($statusRepo->allInOrder()))->all() as $status) {
            if ($status->getPhase()->reservesStock()) {
                $codes[] = $status->getCode();
            }
        }
        /** @var SalesOrderRepository $orders */
        $orders = $em->getRepository(SalesOrder::class);
        foreach ($orders->reservingVariants($codes, array_map('intval', array_values($variantIds))) as $order) {
            yield self::finding($order);
        }
    }

    /**
     * Pure, the harness checks it offline.
     *
     * @param array{id: int, number: int, party: string, service_from: ?string, service_to: ?string, articles: list<array{name: string, quantity: string}>} $order
     */
    public static function finding(array $order): Finding
    {
        $day      = static fn(?string $d): string => $d === null || $d === '' ? '' : (new \DateTimeImmutable($d))->format('d.m.Y');
        $from     = $day($order['service_from']);
        $to       = $day($order['service_to']);
        $articles = implode(', ', array_map(static fn(array $a): string => $a['name'] . ' · ' . QuantityFormat::of(Thousandths::of($a['quantity'])), $order['articles']));

        return Finding::warning(
            'Auftrag ' . $order['number'] . ($order['party'] !== '' ? ' an ' . $order['party'] : '') . ' ist noch nicht geliefert: ' . $articles . '.',
            'sales-order:' . $order['id'],
            [
                'number'   => (string) $order['number'],
                'party'    => $order['party'],
                'date'     => $to !== '' && $to !== $from ? $from . ' – ' . $to : $from,
                'articles' => $articles,
                'href'     => OrderLayout::BASE . '/edit?id=' . $order['id'],
            ]
        );
    }
}
