<?php
namespace Z77\Module\Backend\Ui\Content;

use Z77\Shared\Content\ContentPreview;
use Z77\Shared\Entities\Content;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * The data side of Webseiten › Inhalte (content.md): the configured groups, the rows of one editing
 * language ({@see ContentEntry} — one per content: its live copy, open variants and versions), and
 * the window «Versionen» of one content ({@see versionsDefinition()}). The screen itself shows the
 * rows as ONE CARD PER GROUP since 2026-12-10 ({@see ContentCards}, board «Inhalte-Karten»); from
 * 2026-12-09 to 2026-12-10 it was a standard list whose definition lived here.
 *
 * The rows live in the DOCUMENT store (one file per slug, language, variant — content.md), so every
 * search runs in PHP over the whole set, not in SQL — the contract of every list: strictly parsed
 * values, the sort from a fixed `match`, never from input (the address types' pattern).
 */
final class ContentListing
{
    public const LIMIT = 50;

    public const VERSIONS_URL = '/backend/content/content/versions';

    /** The list in the window «Versionen». */
    public const VERSIONS_ID = 'content-version-find';

    /** The shape of a slug in the window's address (SlugFilter: a-z 0-9 _ - /). */
    public const SLUG_PATTERN = '#^[a-z0-9_/-]{1,120}$#';

    /** The shape of a language code in the window's address. */
    public const LANGUAGE_PATTERN = '/^[A-Za-z0-9_-]{1,16}$/';

    /** The shape of a group key (`ContentGroup::$group`, IdentFilter). */
    private const GROUP_KEY = '/^[A-Za-z0-9_-]{1,40}$/';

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
     * the per-slug store (one value for every language). In slug order (the cards order them).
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

    /** «22.09.2026» — the date of {@see when()} alone (the content cards' «Geändert», owner 2026-12-11); '' likewise. */
    public static function day(string $iso): string
    {
        return substr(self::when($iso), 0, 10);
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

    private static function needle(mixed $parsed): string
    {
        return is_string($parsed) ? mb_strtolower(trim($parsed)) : '';
    }
}
