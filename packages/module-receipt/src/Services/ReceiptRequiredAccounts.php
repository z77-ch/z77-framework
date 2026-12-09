<?php

namespace Z77\Module\Receipt\Services;

use Z77\Module\Financial\Ledger\RequiredAccountProviderInterface;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * «Belege» — the credit accounts of the ACTIVE payment methods («Bezahlt mit»: Kasse, Firmenkarte,
 * privat ausgelegt; owner decision 2026-12-09, «Weg 2»: financial refuses to switch them off). A
 * receipt captured with the method and a creditor invoice paid with it are credited there. Read
 * through {@see PaymentMethodService::active()}, so a bank-bound method answers its bank account's
 * ledger account. An inactive method locks nothing. Declared under `requiredAccounts` in the
 * receipt config.
 *
 * NOT here: the debit account of a receipt template — a proposal at capture, correctable on the
 * receipt and in the journal (left out as not firm; owner to decide).
 */
final class ReceiptRequiredAccounts implements RequiredAccountProviderInterface
{
    public function label(): string
    {
        return 'Belege';
    }

    public function accountNumbers(UnifiedEntityManager $em): array
    {
        $numbers = [];
        foreach ((new PaymentMethodService($em))->active() as $method) {
            if ($method->getCreditAccount() !== '') {
                $numbers[] = $method->getCreditAccount();
            }
        }

        return array_values(array_unique($numbers));
    }
}
