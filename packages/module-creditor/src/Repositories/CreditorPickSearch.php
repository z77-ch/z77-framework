<?php

namespace Z77\Module\Creditor\Repositories;

/**
 * What the window «Kreditor wählen» searches for (owner 2026-12-20): one value per column search,
 * each optional, all combined (AND). Built by {@see \Z77\Module\Creditor\Ui\CreditorPicker::search()};
 * read by {@see CreditorProfileRepository::searchChoosable()}. Every value is bound; the sort key
 * selects from a fixed map, never from input.
 */
final class CreditorPickSearch
{
    public const SORTS = ['name', 'city', 'uid', 'iban'];

    /**
     * @param string|null $name contained in the company, the last or the first name (either order)
     * @param string|null $city contained in the postcode or town of any of the contact's addresses
     * @param string|null $uid  part of the UID, as typed
     * @param string|null $iban part of one of its IBANs, spaces ignored
     */
    public function __construct(
        public readonly ?string $name = null,
        public readonly ?string $city = null,
        public readonly ?string $uid = null,
        public readonly ?string $iban = null,
        public readonly string $sort = 'name',
        public readonly bool $descending = false,
    ) {
        if (!in_array($sort, self::SORTS, true)) {
            throw new \InvalidArgumentException("Unknown creditor pick sort '{$sort}'");
        }
    }
}
