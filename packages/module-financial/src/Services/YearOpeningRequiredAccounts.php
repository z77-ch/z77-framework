<?php

namespace Z77\Module\Financial\Services;

use Z77\Module\Financial\Ledger\RequiredAccountProviderInterface;
use Z77\Module\Mandator\Services\MandatorUnavailableException;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * «Geschäftsjahre» — the two accounts of the year opening (owner decision 2026-12-09: locked, they
 * cannot be switched off): «Eröffnungsbilanz» (`opening-balance`, KMU 9100 — the contra account of
 * every opening entry) and «Jahresgewinn/-verlust» (`annual-result`, KMU 2979 — the carried result),
 * as the mandator names them, read through `LedgerService::yearOpeningAccount()`. The opening posts
 * to them without the user's choice. Not set → nothing; an unreadable record → nothing. Declared
 * under `requiredAccounts` in the financial config.
 */
final class YearOpeningRequiredAccounts implements RequiredAccountProviderInterface
{
    public function label(): string
    {
        return 'Geschäftsjahre';
    }

    public function accountNumbers(UnifiedEntityManager $em): array
    {
        $ledger  = new LedgerService($em);
        $numbers = [];
        try {
            foreach ([LedgerService::OPENING_BALANCE_ACCOUNT, LedgerService::ANNUAL_RESULT_ACCOUNT] as $key) {
                $number = $ledger->yearOpeningAccount($key);
                if ($number !== null) {
                    $numbers[] = $number;
                }
            }
        } catch (MandatorUnavailableException) {
            return [];
        }

        return array_values(array_unique($numbers));
    }
}
