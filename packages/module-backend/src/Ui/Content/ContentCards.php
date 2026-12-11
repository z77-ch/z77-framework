<?php
namespace Z77\Module\Backend\Ui\Content;

use Z77\Shared\Listing\CardList;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\ManualOrder;
use Z77\Shared\Listing\Parsers;

/**
 * Webseiten › Inhalte as ONE CARD PER GROUP (owner 2026-12-10, board «Inhalte-Karten», K1–K19 as
 * recommended) — the first user of the shared card list ({@see CardList}). A named exception to
 * the table rule (backend-screen.md §4, content.md): the screen reads the website's order and is
 * ordered by hand.
 *
 *   - the cards follow the CONFIG order of `backendConfig['contentGroups']` (K14), «Ohne Gruppe»
 *     last and only when it has contents (K12) — a content whose group key is no longer configured
 *     stands there too; an empty configured group is a card with «0» (its «+» stays reachable);
 *   - inside a card the contents' own order (K13: one per website, kept per slug next to the group,
 *     `ContentGroup::$position`): those without a position first by Titel ↑, then by position
 *     ({@see ManualOrder::sort()}) — no column sort (K8);
 *   - the columns (K3, changed 2026-12-11 by the owner): «Aktiv» · ⋮ lead (the grip ⠿ before them
 *     while the card can be ordered, K5); Titel (fixed — a click opens «Bearbeiten», K4; a
 *     «Variante» sign when one is open; a long title wraps) · Geändert. No «Schlüssel»: the slug
 *     means nothing to an editor — it stays the row's key and shows, locked, in the dialog. No
 *     «Spalten» (K9), no paging;
 *   - ONE search over every card from a card's column head «Titel» (K7): the cards with hits show
 *     them, the others fold to «0»; no ordering during a search;
 *   - the toolbar filter «Status: Aktive ▾» (`active`, table rule 6) stays, before the search.
 */
final class ContentCards
{
    public const ID = 'content-cards';

    public const LIST_URL = '/backend/content/content/list';

    /** The move endpoint (`ContentController::moveAction()`): POST `{key, to, place}`. */
    public const MOVE_URL = '/backend/content/content/move';

    /** The «+» of a card's head (K10): the dialog «Neuer Inhalt» with `?group=<card key>` preset. */
    public const ADD_URL = '/backend/content/content/add';

    /** @var array<string, string> the filter «Status»: value → label, the first is the default */
    public const ACTIVE_FILTER = ['active' => 'Aktive', 'inactive' => 'Inaktive', 'all' => 'Alle'];

    /** No paging: every content of the language is on the page, in its card. */
    private const PAGE = 10000;

    public static function definition(): ListDefinition
    {
        return new ListDefinition(self::ID, [
            // The widths are measured (the shipped fonts, 1rem): four cards of 22.75rem side by side
            // (owner 2026-12-11) leave a table of 21.125rem; these tracks take 21.1rem. A subgrid
            // row's gap (.6rem) and padding (.5rem) lie INSIDE the tracks. «Aktiv» 3.25rem: its head
            // is 2.49rem + the two half gaps.
            Column::plain('Aktiv', '3.25rem'),
            Column::slot('Aktionen', '1.6rem'),
            // `order` is no sort a head offers (K8) — a ListDefinition names one; it is the cards' own order.
            Column::search('f_title', 'Titel', 'minmax(7.75rem, 2fr)', 'order', Parsers::text(), fixed: true),
            // 7rem: the date «09.12.2026» is 10 mono characters = 6rem, + the half gap and the row's
            // padding of the last track; the time stands in the cell's title.
            Column::plain('Geändert', '7rem', priority: '2', id: 'changed'),
        ], 'order', self::PAGE, ['active' => array_keys(self::ACTIVE_FILTER)]);
    }

    /** The card a content stands in: its configured group, else «Ohne Gruppe» ({@see CardList::NO_GROUP}). */
    public static function cardKey(ContentEntry $entry, array $groups): string
    {
        return $entry->group() !== '' && isset($groups[$entry->group()]) ? $entry->group() : CardList::NO_GROUP;
    }

    /** The group a new record of card $card is written with — '' for «Ohne Gruppe». */
    public static function groupOf(string $card): string
    {
        return $card === CardList::NO_GROUP ? '' : $card;
    }

    /**
     * The contents in their manual order: without a position first, by Titel ↑ (ties by slug), then
     * by position.
     *
     * @param list<ContentEntry> $entries
     * @param array<string, int> $positions slug → position
     * @return list<ContentEntry>
     */
    public static function order(array $entries, array $positions): array
    {
        return ManualOrder::sort(self::byTitle($entries), static fn(ContentEntry $e): string => $e->slug, $positions);
    }

    /**
     * The cards the state asks for, in config order: per card its key, label and rows (filtered by
     * «Status» and the search, in the manual order) and whether new contents can be added to it.
     *
     * @param list<ContentEntry> $entries every content of the editing language
     * @param array<string, string> $groups key → label, the config order
     * @param array<string, int> $positions slug → position
     * @return list<array{key: string, label: string, rows: list<ContentEntry>, group: string, new: array{href: string, label: string, short: string}|null}>
     */
    public static function cards(array $entries, ListState $state, array $groups, array $positions): array
    {
        $active = $state->extra('active');
        $title  = self::needle($state->parsed('f_title'));

        $shown = array_values(array_filter($entries, static fn(ContentEntry $e): bool => match ($active) {
            'inactive' => !$e->isActive(),
            'all'      => true,
            default    => $e->isActive(),
        }));

        $byCard = array_fill_keys(array_map('strval', array_keys($groups)), []);
        $byCard[CardList::NO_GROUP] = [];
        foreach ($shown as $entry) {
            $byCard[self::cardKey($entry, $groups)][] = $entry;
        }
        if ($byCard[CardList::NO_GROUP] === []) {
            unset($byCard[CardList::NO_GROUP]);
        }

        $cards = [];
        foreach ($byCard as $key => $members) {
            $hits = array_values(array_filter($members, static fn(ContentEntry $e): bool =>
                $title === '' || str_contains(mb_strtolower($e->title()), $title)));
            $label   = $key === CardList::NO_GROUP ? 'Ohne Gruppe' : $groups[$key];
            $cards[] = [
                'key'   => (string) $key,
                'label' => $label,
                'group' => self::groupOf((string) $key),
                'rows'  => self::order($hits, $positions),
                // The «+» with the group preset (K10) — never in «Ohne Gruppe».
                'new'   => $key === CardList::NO_GROUP ? null : [
                    'href'  => self::ADD_URL . '?group=' . rawurlencode((string) $key),
                    'label' => 'Inhalt in ' . $label . ' anlegen',
                    'short' => 'Inhalt',
                ],
            ];
        }

        return $cards;
    }

    /**
     * The ⋮ «Nach oben» / «Nach unten» of $slug in the cards the state shows: [the content above,
     * the content below] in its card — none during a search (no ordering then).
     *
     * @param list<array{key: string, rows: list<ContentEntry>}> $cards
     * @return array{0: ?string, 1: ?string}
     */
    public static function neighbours(array $cards, ListState $state, string $slug): array
    {
        if ($state->isActive()) {
            return [null, null];
        }
        foreach ($cards as $card) {
            $slugs = array_map(static fn(ContentEntry $e): string => $e->slug, $card['rows']);
            if (in_array($slug, $slugs, true)) {
                return ManualOrder::neighbours($slugs, $slug);
            }
        }

        return [null, null];
    }

    /**
     * The FULL order of one card — what a move rewrites (K13: one order per website, not per
     * language): the card's contents in the editing language (every one, whatever the filter
     * shows) by Titel, then the slugs of the card that exist only in other languages by slug —
     * both as the fallback for contents without a position — then {@see ManualOrder::sort()}.
     *
     * @param list<ContentEntry> $members the card's contents in the editing language
     * @param list<string> $others the card's slugs without a document in the editing language
     * @param array<string, int> $positions slug → position
     * @return list<string>
     */
    public static function fullOrder(array $members, array $others, array $positions): array
    {
        $members = self::byTitle($members);
        $others = array_values(array_unique($others));
        sort($others, SORT_STRING);
        $fallback = array_merge(array_map(static fn(ContentEntry $e): string => $e->slug, $members), $others);

        return ManualOrder::sort($fallback, static fn(string $slug): string => $slug, $positions);
    }

    /**
     * By Titel ↑ (ties by slug) — the order before positions existed, the fallback of every
     * content without one.
     *
     * @param list<ContentEntry> $entries
     * @return list<ContentEntry>
     */
    private static function byTitle(array $entries): array
    {
        usort($entries, static fn(ContentEntry $a, ContentEntry $b): int =>
            mb_strtolower($a->title()) <=> mb_strtolower($b->title()) ?: strcmp($a->slug, $b->slug));

        return $entries;
    }

    private static function needle(mixed $parsed): string
    {
        return is_string($parsed) ? mb_strtolower(trim($parsed)) : '';
    }
}
