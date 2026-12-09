<?php

namespace Z77\Module\Debtor\Columns;

use Doctrine\DBAL\ParameterType;
use Z77\Module\Contact\Columns\ContactColumnInterface;
use Z77\Shared\Listing\Parsers;

/**
 * «Kundennr.» — the debtor profile's customer number as a column of every list of contacts (owner
 * 2026-12-09, «Spalten»): the contact list and the order list (its customer). Registered in
 * `debtorConfig` → `contactColumns` → `customer_number`; module-contact renders it without knowing
 * this module ({@see \Z77\Module\Contact\Columns\ContactColumns}) — off by default, offered in
 * «Spalten».
 *
 * The value is the number of the contact's profile — active or deactivated (a deactivated debtor
 * keeps his number, `customer_number` is never given back), empty for a contact that is no debtor.
 * Searched EXACTLY (a number, like «Nr.» of the documents), sorted numerically, contacts without a
 * profile last. One profile per contact (`DebtorProfile::UNIQUE_CONTACT`), so the subquery returns
 * at most one row; its alias `kn` is its own, so an outer query may name the profile `dp`.
 */
final class DebtorCustomerNumberColumn implements ContactColumnInterface
{
    public function label(): string
    {
        return 'Kundennr.';
    }

    public function width(): string
    {
        return '6.5rem';
    }

    public function numeric(): bool
    {
        return true;
    }

    public function parser(): \Closure
    {
        return Parsers::integer(9);
    }

    public function expression(string $contactId): string
    {
        return "(SELECT kn.customer_number FROM debtor_profile kn WHERE kn.contact_id = {$contactId})";
    }

    public function condition(string $expression, mixed $value): array
    {
        return ["{$expression} = ?", [(int) $value], [ParameterType::INTEGER]];
    }
}
