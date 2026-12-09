<?php

namespace Z77\Module\Financial\Services;

use Z77\Module\Financial\Ledger\RequiredAccountProviderInterface;
use Z77\Module\Mandator\Services\MandatorUnavailableException;
use Z77\Module\Mandator\Services\VatSettings;
use Z77\Module\Vat\CountryPack\FormMappingException;
use Z77\Module\Vat\CountryPack\UnmappedTaxCodeException;
use Z77\Module\Vat\Entities\TaxCode;
use Z77\Module\Vat\Services\UnknownTaxCodeException;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * «MWST» — the VAT accounts the bookkeeping posts to by itself (owner decision 2026-12-09, «Weg 2»:
 * they cannot be switched off). Declared under `requiredAccounts` in the financial config.
 *
 * Only while the mandator is LIABLE to VAT (a mandator that is not posts no tax line and has no
 * return — `VatAccountsCheck`'s stance); nothing when the record cannot be read:
 *
 *   - the tax accounts of the ACTIVE tax codes — per code the accounts `VatAccountMap::taxLines()`
 *     maps it to (owed for an output code, its input account for an input code or a correction,
 *     both for reverse charge — its input field read in the form edition of today). An inactive
 *     code locks nothing; a code the map cannot resolve is skipped;
 *   - the accounts of the VAT return's generated entries: «Abrechnungskonto MWST» (`vat-settlement`
 *     — the settlement entry, the counter of a creditor's reverse-charge pair), «Rundungsdifferenzen
 *     MWST» (`vat-rounding`) and the transit account «Vorsteuer, noch nicht abgerechnet»
 *     (`vat-input-pending` — catching up input tax, `GrossEntryBuilder`).
 *
 * NOT here: «MWST-Korrektur, noch nicht abgerechnet» (`vat-correction-pending`, KMU 2209) — posted
 * by hand only (`VatCorrectionTransit`), no module posting fails on it.
 */
final class VatRequiredAccounts implements RequiredAccountProviderInterface
{
    /** @param VatSettings|null $settings the mandator's VAT settings — the harness seam; null = read through `LedgerService::vatSettings()` */
    public function __construct(private readonly ?VatSettings $settings = null) {}

    public function label(): string
    {
        return 'MWST';
    }

    public function accountNumbers(UnifiedEntityManager $em): array
    {
        $ledger   = new LedgerService($em);
        $settings = $this->settings ?? $ledger->vatSettings();
        if ($settings === null || !$settings->liable) {
            return [];
        }

        $numbers = [];
        $map     = new VatAccountMap($em, $ledger, $settings);
        $today   = new \DateTimeImmutable('today');
        try {
            foreach ($em->getRepository(TaxCode::class)->findAll() as $code) {
                if (!$code instanceof TaxCode || !$code->isActive()) {
                    continue;
                }
                try {
                    foreach ($map->taxLines($code->getCode(), $today) as $line) {
                        if ($line['account'] !== null) {
                            $numbers[] = $line['account'];
                        }
                    }
                } catch (UnknownTaxCodeException | FormMappingException | UnmappedTaxCodeException) {
                    continue;
                }
            }
            foreach ([LedgerService::VAT_SETTLEMENT_ACCOUNT, LedgerService::VAT_ROUNDING_ACCOUNT, LedgerService::VAT_INPUT_PENDING_ACCOUNT] as $key) {
                $number = $ledger->vatReturnAccount($key);
                if ($number !== null) {
                    $numbers[] = $number;
                }
            }
        } catch (VatAccountUnavailableException | MandatorUnavailableException) {
            return [];
        }

        return array_values(array_unique($numbers));
    }
}
