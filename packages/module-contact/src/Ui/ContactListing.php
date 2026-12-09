<?php
namespace Z77\Module\Contact\Ui;

use Z77\Module\Contact\Columns\ContactColumns;
use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Contact\Entities\ContactAddress;
use Z77\Module\Contact\Repositories\ContactSearch;
use Z77\Module\Contact\Services\ContactGroupTree;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * «Kontakte» as a standard list (listing.md; backend-screen.md §4 «The table rule»;
 * ui-patterns-bauplan K1, owner 2026-12-08): «Aktiv» switch · the pencil (the row's one action, it
 * opens the contact dialog — K3) · Name (search, sort; the contact person / the company muted
 * beside it) · Ort (search over the MAIN address — not sorted: a contact may hold several main
 * addresses, owner open point 7) · E-Mail (search) · Telefon (search). Sorted by name, 50 per
 * page. No search field: searching is per column (table rule 4).
 *
 * Three toolbar filters (table rule 6), list extras: `active` — «Aktive» (the default) ·
 * «Inaktive» · «Alle»; `role` — «Alle» ('') · one option per registered role that can list its
 * holders (`Roles\ListsContacts`, its `label()` in the singular — open point 1) · «ohne Rolle»
 * ({@see NO_ROLE}); `group` — «Alle» ('') or a contact group's id, a PATTERN extra
 * ({@see GROUP_PATTERN}: the tree is read by the trait, which resolves the id into the group's
 * subtree — an id that is no group (any more) filters nothing, ui-patterns K4). The role keys come from the registry at request time, so the definition takes
 * them; a row (`_row`) needs only the id and the input names — {@see definition()} without roles.
 *
 * The column chooser «Spalten» (table rule 7, list-columns-bauplan stage C4, 2026-12-09): «Name»
 * identifies the contact — FIXED; «Aktiv» and the pencil are leading cells (table rule 5b) — no
 * column of the chooser. «Ort», «E-Mail» and «Telefon» are choosable (their ids are their search
 * keys). The list action and the row answer of a save or the switch render with
 * `ColumnChoice::apply(definition())`; this method stays pure.
 *
 * Two columns OFF by default (owner 2026-12-09 — offered in «Spalten», shown only when ticked):
 *   - the columns OTHER modules contribute ({@see ContactColumns} — «Kundennr.» from module-debtor),
 *     right after «Name», each searched and sorted in the database over its SQL expression; without
 *     a contributing module there is none;
 *   - «Gruppen» (`f_groups`) last: the contact's DIRECTLY assigned groups by their «Kürzel»
 *     ({@see groupCell()}: «VIP · CH-DE», a group without one by its shortened name), the full paths
 *     on hover; searched over the code (a group without one: its name), not sorted. The toolbar
 *     filter «Gruppe ▾» stays — it narrows by a group and its sub-groups.
 */
final class ContactListing
{
    public const ID    = 'contact-find';
    public const LIMIT = 50;

    /** @var array<string, string> the filter «Aktive ▾»: value → label, the first is the default */
    public const ACTIVE_FILTER = ['active' => 'Aktive', 'inactive' => 'Inaktive', 'all' => 'Alle'];

    /** The role filter's «ohne Rolle» — a value no role key can take (a key starts with a letter, ContactRoles::KEY_PATTERN). */
    public const NO_ROLE = '_none';

    /** The group filter's values: a group id ('' = «Alle», the default — the pattern does not match it). */
    public const GROUP_PATTERN = '/^[1-9][0-9]{0,9}$/';

    /** The search key of the column «Gruppen» — its chooser id too. */
    public const GROUPS = 'f_groups';

    /** Between the groups of the «Gruppen» cell. */
    public const GROUP_SEPARATOR = ' · ';

    /**
     * @param list<string>        $roleKeys       the keys of the roles that list their holders, in registry order
     * @param ContactColumns|null $contactColumns the columns other modules contribute (null = none)
     */
    public static function definition(array $roleKeys = [], ?ContactColumns $contactColumns = null): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::plain('Aktiv', '3.5rem'),
            Column::slot('Bearbeiten'),
            Column::search('f_name', 'Name', 'minmax(12rem, 2fr)', 'name', Parsers::text(), fixed: true),
            ...($contactColumns?->listColumns() ?? []),
            Column::search('f_city', 'Ort', 'minmax(8rem, 1fr)', null, Parsers::text()),
            Column::search('f_email', 'E-Mail', 'minmax(10rem, 1.4fr)', null, Parsers::text(), priority: '2'),
            Column::search('f_phone', 'Telefon', '9rem', null, Parsers::text(), priority: '3'),
            Column::search(self::GROUPS, 'Gruppen', 'minmax(6rem, 1fr)', null, Parsers::text(), priority: '3', offByDefault: true),
        ], 'name', self::LIMIT, [
            'active' => array_keys(self::ACTIVE_FILTER),
            'role'   => array_values(array_unique(array_merge([''], $roleKeys, [self::NO_ROLE]))),
            'group'  => self::GROUP_PATTERN,
        ]);
    }

    /**
     * The options of «Rolle ▾»: «Alle», every listing role by its label, «ohne Rolle». Empty when no
     * role can list its holders — then the filter is not shown.
     *
     * @param array<string, string> $roleLabels key → label of the roles that list their holders
     * @return array<string, string>
     */
    public static function roleOptions(array $roleLabels): array
    {
        return $roleLabels === [] ? [] : ['' => 'Alle'] + $roleLabels + [self::NO_ROLE => 'ohne Rolle'];
    }

    /**
     * The options of «Gruppe ▾»: «Alle», then every group by its NAME in tree order — the tree
     * picker shows the levels from {@see groupParents()}. Empty for an empty tree (the filter is
     * not shown).
     *
     * @return array<string, string>
     */
    public static function groupOptions(ContactGroupTree $tree): array
    {
        $options = [];
        foreach ($tree->rows() as $row) {
            $options[(string) $row['group']->getId()] = $row['group']->getName();
        }

        return $options === [] ? [] : ['' => 'Alle'] + $options;
    }

    /**
     * The parent of each option of «Gruppe ▾» (`partials/listFilter`'s `parents`) — null for a root.
     *
     * @return array<string, string|null>
     */
    public static function groupParents(ContactGroupTree $tree): array
    {
        $parents = [];
        foreach ($tree->rows() as $row) {
            $parent = $row['group']->getParentId();
            $parents[(string) $row['group']->getId()] = $parent !== null && $tree->find($parent) !== null ? (string) $parent : null;
        }

        return $parents;
    }

    /**
     * The group filter as ids for {@see ContactSearch}: the chosen group and every group below it
     * (a group includes its sub-groups wherever it is chosen); null = not narrowed — «Alle», or an
     * id that is no group (any more: a bookmark of a deleted group shows the list unfiltered).
     *
     * @return list<int>|null
     */
    public static function groupIds(ListState $state, ContactGroupTree $tree): ?array
    {
        $value = $state->extra('group');

        return $value === '' || $tree->find((int) $value) === null ? null : $tree->subtreeIds((int) $value);
    }

    /**
     * What the repository is asked for. The role filter is resolved by the caller into ids:
     * $onlyIds the holders of the chosen role, $exceptIds the holders of any listing role
     * («ohne Rolle»); the group filter into the subtree ids ({@see groupIds()}); the contributed
     * columns' searches and sort through $contactColumns ({@see ContactColumns::search()}).
     *
     * @param list<int>|null $onlyIds
     * @param list<int>      $exceptIds
     * @param list<int>|null $groupIds
     */
    public static function search(ListState $state, ?array $onlyIds = null, array $exceptIds = [], ?array $groupIds = null, ?ContactColumns $contactColumns = null): ContactSearch
    {
        return new ContactSearch(
            $state->parsed('f_name'),
            $state->parsed('f_city'),
            $state->parsed('f_email'),
            $state->parsed('f_phone'),
            $state->extra('active'),
            $onlyIds,
            $exceptIds,
            $groupIds,
            $state->sort,
            $state->descending,
            $state->parsed(self::GROUPS),
            $contactColumns?->search($state),
        );
    }

    /**
     * The «Gruppen» cell: the groups the contact is DIRECTLY in (not the parents — the toolbar
     * filter includes sub-groups, the cell does not), in tree order, each by its «Kürzel» or its
     * shortened name (`ContactGroup::shortLabel()`), joined with « · »; the title (hover) their full
     * paths, one per line. An id that is no group (any more) is left out; ['', ''] without groups.
     *
     * @param list<int> $groupIds the contact's groups
     * @return array{0: string, 1: string} [text, title]
     */
    public static function groupCell(array $groupIds, ContactGroupTree $tree): array
    {
        $labels = $paths = [];
        foreach ($tree->rows() as $row) {
            $id = (int) $row['group']->getId();
            if (in_array($id, $groupIds, true)) {
                $labels[] = $row['group']->shortLabel();
                $paths[]  = $tree->path($id);
            }
        }

        return [implode(self::GROUP_SEPARATOR, $labels), implode("\n", $paths)];
    }

    /**
     * The name cell: the name the list sorts by first (the company of an organisation, «Last
     * First» of a person), then the other part, shown muted (the contact person at a company, the
     * company of a person) — '' when there is none.
     *
     * @return array{0: string, 1: string}
     */
    public static function nameParts(Contact $contact): array
    {
        $person = trim($contact->getLastName() . ' ' . $contact->getFirstName());

        return $contact->isOrganisation() ? [$contact->getCompany(), $person] : [$person, $contact->getCompany()];
    }

    /**
     * The «Ort» cell: zip and town of the FIRST main address (link order), '' without one — the
     * same addresses the column searches.
     *
     * @param list<ContactAddress> $links
     */
    public static function place(array $links): string
    {
        foreach ($links as $link) {
            if ($link->getTypeCode() === ContactSearch::MAIN_TYPE) {
                $address = $link->getAddress();

                return trim($address->getZip() . ' ' . $address->getCity());
            }
        }

        return '';
    }
}
