<?php
namespace Z77\Module\Contact\Ui;

use Z77\Module\Contact\Entities\AddressType;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * Stammdaten › Kontakte › Adresstypen as a standard list (listing.md; backend-screen.md §4 «The
 * table rule»; ui-patterns-bauplan K7, owner 2026-12-08): «Aktiv» switch · pencil (the one row
 * action — opens the edit dialog) · Bezeichnung (search, sort) · Adressen (how many addresses carry
 * the type). The CODE is out of sight: it is made from the label when a type is created
 * ({@see \Z77\Module\Contact\Services\AddressTypeMasterData::assignCode()}) and never changes.
 *
 * The extra `active` is the toolbar filter «Aktive ▾» (table rule 6): `active` (the default) ·
 * `inactive` · `all`.
 *
 * The rows live in a FILE collection (`framework/contact/address_types.json`, a handful per
 * installation), so the search runs here over the whole set, not in SQL — the same contract as
 * a database list: strictly parsed values, the sort from a fixed `match`, never from input.
 */
final class AddressTypeListing
{
    public const ID = 'address-type-find';

    public const LIMIT = 50;

    /** @var array<string, string> the filter «Aktive ▾»: value → label, the first is the default */
    public const ACTIVE_FILTER = ['active' => 'Aktive', 'inactive' => 'Inaktive', 'all' => 'Alle'];

    public static function definition(): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::plain('Aktiv', '3.5rem'),
            Column::slot('Bearbeiten'),
            Column::search('f_label', 'Bezeichnung', 'minmax(12rem, 1fr)', 'label', Parsers::text()),
            Column::plain('Adressen', '6rem', numeric: true),
        ], 'label', self::LIMIT, ['active' => array_keys(self::ACTIVE_FILTER)]);
    }

    /**
     * The types the state asks for: the active filter, the label search (case-insensitive, a part
     * of the text), then the sort by label (ties by id, so the order is stable).
     *
     * @param list<AddressType> $types
     * @return list<AddressType>
     */
    public static function apply(array $types, ListState $state): array
    {
        $needle = self::needle($state->parsed('f_label'));
        $active = $state->extra('active');

        $rows = array_values(array_filter($types, static fn(AddressType $t): bool =>
            match ($active) {
                'inactive' => !$t->isActive(),
                'all'      => true,
                default    => $t->isActive(),
            }
            && ($needle === '' || str_contains(mb_strtolower($t->getLabel()), $needle))));

        // One sort — the label (the definition's only sort key).
        usort($rows, static function (AddressType $a, AddressType $b) use ($state): int {
            $order = self::byLabel($a, $b);

            return $state->descending ? -$order : $order;
        });

        return $rows;
    }

    /**
     * The type a NEW row is inserted before in the default view (active types, label A–Z) — the
     * in-place answer of «+ Adresstyp» (FETCH-ROW-001); null = append at the end.
     *
     * @param list<AddressType> $types
     */
    public static function nextAfter(AddressType $type, array $types): ?AddressType
    {
        foreach (self::apply($types, self::definition()->read([])) as $candidate) {
            if ($candidate->getId() !== $type->getId() && self::byLabel($type, $candidate) < 0) {
                return $candidate;
            }
        }

        return null;
    }

    private static function byLabel(AddressType $a, AddressType $b): int
    {
        return mb_strtolower($a->getLabel()) <=> mb_strtolower($b->getLabel()) ?: (int) $a->getId() <=> (int) $b->getId();
    }

    private static function needle(mixed $parsed): string
    {
        return is_string($parsed) ? mb_strtolower(trim($parsed)) : '';
    }
}
