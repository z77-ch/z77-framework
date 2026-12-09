<?php

namespace Z77\Module\Debtor\Services;

use Z77\Module\Debtor\Entities\PaymentTarget;
use Z77\Module\Financial\Ledger\RequiredAccountProviderInterface;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * «Debitoren» — the accounts the receivables side posts to by itself (owner decision 2026-12-09,
 * «Weg 2»: financial refuses to switch them off). Declared under `requiredAccounts` in the debtor
 * config; loaded only when module-financial is installed and asks.
 *
 *   - the six accounts of {@see DebtorAccounts} as stored on the mandator (receivables collective
 *     account, Skonto, Debitorenverlust, Gebühren Zahlungsverkehr, Rundungsdifferenz Rechnung,
 *     Mahngebühr) — every finalised invoice, payment allocation and fee document posts to them;
 *   - the account of every ACTIVE payment target — a payment received on it posts there
 *     (`PaymentService::moneyAccount()`); an inactive target locks nothing.
 *
 * NOT here: the revenue account of a document line — the user picks it per line.
 */
final class DebtorRequiredAccounts implements RequiredAccountProviderInterface
{
    public function label(): string
    {
        return 'Debitoren';
    }

    public function accountNumbers(UnifiedEntityManager $em): array
    {
        $numbers = array_values((new DebtorAccounts($em))->configured());
        foreach ($em->getRepository(PaymentTarget::class)->allInOrder() as $target) {
            if ($target->isActive() && trim($target->getAccountNumber()) !== '') {
                $numbers[] = trim($target->getAccountNumber());
            }
        }

        return array_values(array_unique($numbers));
    }
}
