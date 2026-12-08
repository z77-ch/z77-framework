<?php

namespace Z77\Module\Contact\Repositories;

/**
 * What the contact list («Kontakte», ui-patterns K1) asks the database for: the column criteria,
 * the active-state filter, the role filter and the group filter (ui-patterns K4), AND-ed. Every value is bound; the sort key selects
 * from a fixed map ({@see ContactRepository::findBySearch()}), never from input. Built by the
 * screen's listing (`Ui\ContactListing`), plain data.
 *
 * The role filter arrives as ids — the trait asks the role ({@see \Z77\Module\Contact\Roles\ListsContacts::contactIds()}),
 * this module names none: `$onlyIds` narrows to those contacts (`[]` = none matches), `$exceptIds`
 * leaves those out («ohne Rolle»); null = not narrowed. The group filter arrives as the chosen
 * group's SUBTREE (`ContactGroupTree::subtreeIds()` — a group includes its sub-groups wherever it
 * is chosen): `$groupIds` keeps the contacts in ANY of them (`[]` = none matches); null = not
 * narrowed.
 */
final class ContactSearch
{
    public const SORTS  = ['name'];
    public const ACTIVE = ['active', 'inactive', 'all'];

    /** The address type whose town the column «Ort» shows and searches (seed code, fixed meaning). */
    public const MAIN_TYPE = 'main';

    /**
     * @param list<int>|null $onlyIds    only these contacts (the holders of a role); null = all
     * @param list<int>      $exceptIds  never these contacts (the holders of any role — «ohne Rolle»)
     * @param list<int>|null $groupIds   only members of these groups (a group and its sub-groups); null = all
     */
    public function __construct(
        public readonly ?string $name = null,    // part of company, last name, first name (either order)
        public readonly ?string $city = null,    // part of the town or the zip of a MAIN address
        public readonly ?string $email = null,   // part of the contact's own e-mail
        public readonly ?string $phone = null,   // part of the contact's own phone
        public readonly string $active = 'active',
        public readonly ?array $onlyIds = null,
        public readonly array $exceptIds = [],
        public readonly ?array $groupIds = null,
        public readonly string $sort = 'name',
        public readonly bool $descending = false,
    ) {
        if (!in_array($sort, self::SORTS, true)) {
            throw new \InvalidArgumentException("Unknown contact sort '{$sort}'");
        }
        if (!in_array($active, self::ACTIVE, true)) {
            throw new \InvalidArgumentException("Unknown active filter '{$active}'");
        }
    }
}
