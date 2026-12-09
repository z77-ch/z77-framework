<?php
namespace Z77\Module\Backend\Ui\Content;

use Z77\Shared\Content\ContentPreview;
use Z77\Shared\Entities\Content;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * Webseiten › Inhalte as a standard list (listing.md; backend-screen.md §4 «The table rule»;
 * owner 2026-12-09: board «Inhalte», variant B WITHOUT the column «Sprachen»). One row per content
 * in the editing language ({@see ContentEntry}): «Aktiv» switch · ⋮ (several actions, table rule
 * 5c) · Titel (search, sort; fixed) · Gruppe (search, sort — a COLUMN, not a filter: F5) ·
 * Schlüssel (search, sort) · Versionen (how many; they open in the window «Versionen», F2) ·
 * Variante (the open variants by key, F3) · Blöcke (off by default) · Geändert (sort) · von
 * (search, sort). Sorted by Gruppe ↑, within a group by Titel ↑ (F8); a content without a group
 * sorts LAST in both directions («—»). No search field: searching is per column (table rule 4).
 *
 * The extra `active` is the toolbar filter «Status: Aktive ▾» (table rule 6, F4): `active` (the
 * default) · `inactive` · `all`; under «Alle» an inactive row is muted and its title struck through
 * (LIST-INACTIVE-STRIKE-001).
 *
 * «Spalten» (table rule 7): «Titel» identifies the row — FIXED; «Aktiv» and ⋮ are leading cells.
 * The list action and the row answer of the switch render with `ColumnChoice::apply(definition())`;
 * this method stays pure.
 *
 * The rows live in the DOCUMENT store (one file per slug, language, variant — content.md), so the
 * search runs here over the whole set, not in SQL — the contract of every list: strictly parsed
 * values, the sort from a fixed `match`, never from input (the address types' pattern).
 *
 * {@see versionsDefinition()} is the list in the window «Versionen» of one content.
 */
final class ContentListing
{
    public const ID = 'content-find';

    public const LIMIT = 50;

    public const LIST_URL = '/backend/content/content/list';

    public const VERSIONS_URL = '/backend/content/content/versions';

    /** @var array<string, string> the filter «Status»: value → label, the first is the default */
    public const ACTIVE_FILTER = ['active' => 'Aktive', 'inactive' => 'Inaktive', 'all' => 'Alle'];

    /** The list in the window «Versionen». */
    public const VERSIONS_ID = 'content-version-find';

    /** The shape of a slug in the window's address (SlugFilter: a-z 0-9 _ - /). */
    public const SLUG_PATTERN = '#^[a-z0-9_/-]{1,120}$#';

    /** The shape of a language code in the window's address. */
    public const LANGUAGE_PATTERN = '/^[A-Za-z0-9_-]{1,16}$/';

    /** The shape of a group key (`ContentGroup::$group`, IdentFilter). */
    private const GROUP_KEY = '/^[A-Za-z0-9_-]{1,40}$/';

    public static function definition(): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::plain('Aktiv', '3.5rem'),
            Column::slot('Aktionen', '1.6rem'),
            Column::search('f_title', 'Titel', 'minmax(12rem, 2fr)', 'title', Parsers::text(), fixed: true),
            Column::search('f_group', 'Gruppe', 'minmax(7rem, 0.8fr)', 'group', Parsers::text()),
            Column::search('f_slug', 'Schlüssel', 'minmax(8rem, 1fr)', 'slug', Parsers::text(), priority: '2'),
            Column::plain('Versionen', '5.5rem', 'versions', numeric: true, priority: '3', descendingFirst: true, id: 'versions'),
            Column::plain('Variante', 'minmax(7rem, 0.9fr)', priority: '3', id: 'variant'),
            Column::plain('Blöcke', '4.5rem', numeric: true, id: 'blocks', offByDefault: true),
            Column::plain('Geändert', '9rem', 'changed', descendingFirst: true, id: 'changed'),
            Column::search('f_by', 'von', 'minmax(6rem, 0.7fr)', 'by', Parsers::text(), priority: '2'),
        ], 'group', self::LIMIT, ['active' => array_keys(self::ACTIVE_FILTER)]);
    }

    /**
     * The configured groups (`backendConfig['contentGroups']`, key → label) — the entries with a
     * key of the stored shape and a label; anything else is dropped (a broken project config must
     * not break the list).
     *
     * @param array<mixed, mixed> $configured
     * @return array<string, string>
     */
    public static function groups(array $configured): array
    {
        $groups = [];
        foreach ($configured as $key => $label) {
            if (is_string($key) && preg_match(self::GROUP_KEY, $key) && is_string($label) && trim($label) !== '') {
                $groups[$key] = trim($label);
            }
        }

        return $groups;
    }

    /** The label a row shows for its group: the configured label, a key no longer configured as it is, '' for none. */
    public static function groupLabel(string $key, array $groups): string
    {
        return $key === '' ? '' : ($groups[$key] ?? $key);
    }

    /**
     * The rows of one language: every document of that language gathered per slug — the live
     * copy, the open variants by key, the versions newest first — and the content's group from
     * the per-slug store (one value for every language). In slug order (the list sorts).
     *
     * @param iterable<Content> $documents
     * @param array<string, string> $groupsBySlug slug → group key ({@see \Z77\Shared\Services\ContentGroupService::all()})
     * @return list<ContentEntry>
     */
    public static function entries(iterable $documents, string $language, array $groupsBySlug = []): array
    {
        $bySlug = [];
        foreach ($documents as $doc) {
            if (!$doc instanceof Content || $doc->getLanguage() !== $language) {
                continue;
            }
            $slot = $doc->isLive() ? 'live' : ($doc->isVersion() ? 'versions' : 'variants');
            if ($slot === 'live') {
                $bySlug[$doc->getSlug()]['live'] = $doc;
            } else {
                $bySlug[$doc->getSlug()][$slot][] = $doc;
            }
        }
        ksort($bySlug, SORT_STRING);

        $entries = [];
        foreach ($bySlug as $slug => $docs) {
            $variants = $docs['variants'] ?? [];
            $versions = $docs['versions'] ?? [];
            usort($variants, static fn(Content $a, Content $b): int => strcmp($a->getVariant(), $b->getVariant()));
            usort($versions, static fn(Content $a, Content $b): int => strcmp($b->getVariant(), $a->getVariant()));
            $entries[] = new ContentEntry((string) $slug, $language, $docs['live'] ?? null, $variants, $versions,
                (string) ($groupsBySlug[(string) $slug] ?? ''));
        }

        return $entries;
    }

    /**
     * The rows the state asks for: the active filter, the column searches (case-insensitive, a
     * part of the text), then the sort — the primary key in the chosen direction, ties by title
     * and slug A–Z. «Gruppe»: a row without a group stays LAST in both directions.
     *
     * @param list<ContentEntry> $entries
     * @param array<string, string> $groups key → label
     * @return list<ContentEntry>
     */
    public static function apply(array $entries, ListState $state, array $groups): array
    {
        $title  = self::needle($state->parsed('f_title'));
        $group  = self::needle($state->parsed('f_group'));
        $slug   = self::needle($state->parsed('f_slug'));
        $by     = self::needle($state->parsed('f_by'));
        $active = $state->extra('active');

        $rows = array_values(array_filter($entries, static fn(ContentEntry $e): bool =>
            match ($active) {
                'inactive' => !$e->isActive(),
                'all'      => true,
                default    => $e->isActive(),
            }
            && ($title === '' || str_contains(mb_strtolower($e->title()), $title))
            && ($group === '' || str_contains(mb_strtolower(self::groupLabel($e->group(), $groups)), $group))
            && ($slug === '' || str_contains(mb_strtolower($e->slug), $slug))
            && ($by === '' || str_contains(mb_strtolower($e->changedBy()), $by))));

        $tie = static fn(ContentEntry $a, ContentEntry $b): int =>
            mb_strtolower($a->title()) <=> mb_strtolower($b->title()) ?: strcmp($a->slug, $b->slug);
        $sign = $state->descending ? -1 : 1;

        usort($rows, static function (ContentEntry $a, ContentEntry $b) use ($state, $groups, $tie, $sign): int {
            if ($state->sort === 'group') {
                $ga = mb_strtolower(self::groupLabel($a->group(), $groups));
                $gb = mb_strtolower(self::groupLabel($b->group(), $groups));
                if (($ga === '') !== ($gb === '')) {
                    return $ga === '' ? 1 : -1;
                }
                return $sign * ($ga <=> $gb) ?: $tie($a, $b);
            }
            $order = match ($state->sort) {
                'slug'     => strcmp($a->slug, $b->slug),
                'versions' => count($a->versions) <=> count($b->versions),
                'changed'  => self::stamp($a->changedAt()) <=> self::stamp($b->changedAt()),
                'by'       => mb_strtolower($a->changedBy()) <=> mb_strtolower($b->changedBy()),
                default    => 0,
            };

            return $sign * ($order ?: ($state->sort === 'title' ? $tie($a, $b) : 0)) ?: $tie($a, $b);
        });

        return $rows;
    }

    /**
     * The list in the window «Versionen» of one content (board «Inhalte» 5b): ⋮ (the version's
     * actions) · Gespeichert (sort, newest first) · von (search, sort) · Blöcke. The content is
     * named by two PATTERN extras `slug` and `language`, so every link and the search form of the
     * window carry it. A list inside a window: no «Spalten» (table rule 7, a named exception).
     */
    public static function versionsDefinition(): ListDefinition
    {
        return new ListDefinition(self::VERSIONS_ID, [
            Column::slot('Aktionen', '1.6rem'),
            Column::plain('Gespeichert', '10rem', 'saved', descendingFirst: true),
            Column::search('f_by', 'von', 'minmax(8rem, 1fr)', 'by', Parsers::text()),
            Column::plain('Blöcke', '5rem', numeric: true),
        ], 'saved', self::LIMIT, ['slug' => self::SLUG_PATTERN, 'language' => self::LANGUAGE_PATTERN]);
    }

    /**
     * The versions the window's state asks for: the «von» search, then the sort — «Gespeichert» by
     * the version key (the archiving time, so a version without a stamp has its place too), «von»
     * by the user, ties newest first.
     *
     * @param list<Content> $versions
     * @return list<Content>
     */
    public static function applyVersions(array $versions, ListState $state): array
    {
        $by   = self::needle($state->parsed('f_by'));
        $rows = array_values(array_filter($versions, static fn(Content $v): bool =>
            $by === '' || str_contains(mb_strtolower($v->getChangedBy()), $by)));

        $sign = $state->descending ? -1 : 1;
        usort($rows, static function (Content $a, Content $b) use ($state, $sign): int {
            $order = $state->sort === 'by' ? mb_strtolower($a->getChangedBy()) <=> mb_strtolower($b->getChangedBy()) : 0;

            return $order !== 0 ? $sign * $order
                : ($state->sort === 'by' ? strcmp($b->getVariant(), $a->getVariant()) : $sign * strcmp($a->getVariant(), $b->getVariant()));
        });

        return $rows;
    }

    /** «22.09.2026 15:30» from an ISO-8601 time; '' when empty or unreadable. */
    public static function when(string $iso): string
    {
        try {
            return $iso !== '' ? (new \DateTimeImmutable($iso))->format('d.m.Y H:i') : '';
        } catch (\Exception) {
            return '';
        }
    }

    /**
     * When a version's state was saved: its stamp, else (archived before ADR-045 stamped
     * documents) the archiving time its key carries; '' when neither is readable.
     */
    public static function versionSaved(Content $version): string
    {
        $at = self::when($version->getChangedAt());
        if ($at !== '' || !ContentPreview::isVersionKey($version->getVariant())) {
            return $at;
        }
        $archived = \DateTimeImmutable::createFromFormat('Ymd-His', substr($version->getVariant(), 2, 15));

        return $archived ? $archived->format('d.m.Y H:i') : '';
    }

    private static function stamp(string $iso): int
    {
        $time = $iso !== '' ? strtotime($iso) : false;

        return $time === false ? 0 : $time;
    }

    private static function needle(mixed $parsed): string
    {
        return is_string($parsed) ? mb_strtolower(trim($parsed)) : '';
    }
}
