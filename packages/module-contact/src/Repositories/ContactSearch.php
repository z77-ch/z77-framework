<?php

namespace Z77\Module\Contact\Repositories;

use Z77\Module\Contact\Columns\ContactColumnSearch;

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
 *
 * The column «Gruppen» (owner 2026-12-09) searches `$groups` — part of the «Kürzel» of a group the
 * contact is DIRECTLY in (a group without one: part of its name, what the cell shows). The columns
 * other modules contribute arrive as `$columns` ({@see ContactColumnSearch}): their searches, and
 * the sort when the list is sorted by one of them — the only sort besides {@see SORTS} accepted.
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
     * @param string|null    $groups     part of the «Kürzel» of a group the contact is directly in (the column «Gruppen»)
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
        public readonly ?string $groups = null,
        public readonly ?ContactColumnSearch $columns = null,
    ) {
        if (!in_array($sort, self::SORTS, true) && !($columns?->sorts($sort) ?? false)) {
            throw new \InvalidArgumentException("Unknown contact sort '{$sort}'");
        }
        if (!in_array($active, self::ACTIVE, true)) {
            throw new \InvalidArgumentException("Unknown active filter '{$active}'");
        }
    }
}
