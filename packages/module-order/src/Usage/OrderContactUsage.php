<?php

namespace Z77\Module\Order\Usage;

use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Contact\Usage\ContactUsageInterface;
use Z77\Module\Order\Entities\SalesOrder;
use Z77\Module\Order\Repositories\SalesOrderRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * Order's answer when a contact is to be DELETED (module-contact's `contactUsage`, owner decision
 * 2026-12-09): a contact that is the customer of an order — any phase and status, an open one
 * included — stays («Hat Aufträge»). Order keeps nothing else per contact, so there is nothing to
 * release. Registered in `orderConfig` → `contactUsage`.
 */
final class OrderContactUsage implements ContactUsageInterface
{
    public const REASON = 'Hat Aufträge';

    public function blockers(UnifiedEntityManager $em, int $contactId): array
    {
        /** @var SalesOrderRepository $orders */
        $orders = $em->getRepository(SalesOrder::class);

        return $orders->countForContact($contactId) > 0 ? [self::REASON] : [];
    }

    public function release(UnifiedEntityManager $em, Contact $contact): void
    {
        // Nothing of order's own points at a contact without an order.
    }
}
