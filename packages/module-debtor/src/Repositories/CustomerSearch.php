<?php

namespace Z77\Module\Debtor\Repositories;

/**
 * What a list of contacts with their debtor data searches for (owner 2026-10-15: «bei x tausend
 * Kontakten — die Suche serverseitig, wie im Journal»): one value per column search, each
 * optional, all combined (AND). Two lists ask with it — one search, one SQL:
 *
 *   - the customer picker ({@see \Z77\Module\Debtor\Ui\CustomerPicker::search()}): the DEFAULTS
 *     below, i.e. only the parties a new document may be written to (`active` = 'active');
 *   - the debtor master data ({@see \Z77\Module\Debtor\Ui\DebtorProfileListing::search()}, owner
 *     2026-12-19): every contact, narrowed by its two filters, plus the payment terms.
 *
 * Read by {@see DebtorProfileRepository::searchCustomers()} / `countCustomers()`. The values are
 * already parsed — the repository binds them and never interprets input.
 */
final class CustomerSearch
{
    /** The columns a list can sort by — the key is the URL value, the order the repository's. */
    public const SORTS = ['name', 'city', 'number', 'email', 'terms', 'dunning'];

    /**
     * 'active' = a new document may be written to it: an active contact that is an active debtor or
     * no debtor yet; 'inactive' = exactly the others (the contact or its debtor is switched off).
     */
    public const ACTIVE = ['active', 'inactive', 'all'];

    /** '' = every contact, 'with' = only debtors, 'without' = only contacts without a debtor profile. */
    public const DEBTOR = ['', 'with', 'without'];

    /**
     * @param string|null       $name       contained in the company, the last or the first name (either order)
     * @param string|null       $city       contained in the city of any of the contact's addresses
     * @param int|null          $number     the exact customer number
     * @param string|null       $email      contained in the e-mail address
     * @param string            $active     one of {@see ACTIVE}
     * @param string            $debtor     one of {@see DEBTOR}
     * @param list<string>|null $termsCodes only debtors with one of these payment terms (`[]` = none matches); null = all
     * @param list<string>      $termsOrder every payment-terms code in the order the sort 'terms' takes —
     *                                      the labels live in a file, so the database cannot sort by them
     */
    public function __construct(
        public readonly ?string $name = null,
        public readonly ?string $city = null,
        public readonly ?int $number = null,
        public readonly ?string $email = null,
        public readonly string $sort = 'name',
        public readonly bool $descending = false,
        public readonly string $active = 'active',
        public readonly string $debtor = '',
        public readonly ?array $termsCodes = null,
        public readonly array $termsOrder = [],
    ) {
        if (!in_array($sort, self::SORTS, true)) {
            throw new \InvalidArgumentException("Unknown customer sort '{$sort}'");
        }
        if (!in_array($active, self::ACTIVE, true)) {
            throw new \InvalidArgumentException("Unknown active filter '{$active}'");
        }
        if (!in_array($debtor, self::DEBTOR, true)) {
            throw new \InvalidArgumentException("Unknown debtor filter '{$debtor}'");
        }
    }
}
