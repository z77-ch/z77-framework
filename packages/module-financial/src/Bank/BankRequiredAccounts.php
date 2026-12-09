<?php

namespace Z77\Module\Financial\Bank;

use Z77\Module\Financial\Ledger\RequiredAccountProviderInterface;
use Z77\Module\Financial\Services\LedgerService;
use Z77\Module\Mandator\Services\MandatorUnavailableException;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * «Bankkonten» — the accounts the bank's postings need (owner decision 2026-12-09, «Weg 2»: they
 * cannot be switched off). Declared under `requiredAccounts` in the financial config.
 *
 *   - the ledger account of every ACTIVE bank account (master data «Bankkonten», ADR-060) — the
 *     bank-driven postings, debtor's and creditor's payments through it; an inactive bank account
 *     locks nothing;
 *   - while at least one bank account is active: the mandator's «Privat» (`private`) and the
 *     transfer clearing account «Übertrag eigene Bankkonten» (`bank-transfer`) — «Geschäftlich
 *     buchen …» posts to them (ADR-061 decision 17), read through `LedgerService::bankPostingAccount()`;
 *     not set → nothing, an unreadable record → nothing.
 */
final class BankRequiredAccounts implements RequiredAccountProviderInterface
{
    public function label(): string
    {
        return 'Bankkonten';
    }

    public function accountNumbers(UnifiedEntityManager $em): array
    {
        $numbers = [];
        $active  = false;
        foreach ((new BankAccountService($em))->all() as $account) {
            if (!$account->isActive()) {
                continue;
            }
            $active    = true;
            $numbers[] = $account->getLedgerAccount();
        }
        if ($active) {
            $ledger = new LedgerService($em);
            try {
                foreach ([LedgerService::BANK_PRIVATE_ACCOUNT, LedgerService::BANK_TRANSFER_ACCOUNT] as $key) {
                    $numbers[] = (string) $ledger->bankPostingAccount($key);
                }
            } catch (MandatorUnavailableException) {
                // the record cannot be read: nothing is told about its accounts
            }
        }

        return array_values(array_unique(array_filter($numbers, static fn(string $n): bool => $n !== '')));
    }
}
