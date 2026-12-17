<?php
namespace Z77\Module\Newsletter\Ui\Subscribers;

use Z77\Module\Newsletter\Marketing\MarketingLists;
use Z77\Module\Newsletter\Repositories\SubscriberSearch;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * Newsletter › Marketing-Datensätze as a standard list (listing.md; board `MarketingDatensaetze`, owner
 * 2026-12-17): one row per marketing record, whatever it answered. Columns: ⋮ (the row's context menu) ·
 * E-Mail · Name · Sprache · Werbung (the answer) · Herkunft · Zeitpunkt — of the answer, yes and no alike,
 * empty for a record never asked. E-Mail, Name and Herkunft are searched in the database, the origin as it
 * is shown. E-Mail A–Z first, 50 per page.
 *
 * One toolbar filter (table rule 6), the list extra `answer`: «Alle» ('') · «ja» · «nein» · «nie gefragt».
 *
 * The column chooser «Spalten» (table rule 7): «E-Mail» is the record — FIXED; ⋮ is a leading cell. Off by
 * default: «Briefanrede» (`letter`), «Periodizität» (`periodicity`), «Interessen» (`interests`) — the last
 * two only where the project defines such a list, which is why the definition takes the lists; without them
 * ({@see definition()} for the id and the region alone) they are left out. The list action renders with
 * `ColumnChoice::apply(definition($lists))`; this method stays pure.
 */
final class SubscriberListing
{
    public const ID = 'newsletter-subscribers';

    public const LIMIT = 50;

    /** The answer in words — PRESENTATION ONLY; the keys are {@see SubscriberSearch::ANSWERS}. */
    public const ANSWER_LABELS = [
        SubscriberSearch::YES         => 'ja',
        SubscriberSearch::NO          => 'nein',
        SubscriberSearch::NEVER_ASKED => 'nie gefragt',
    ];

    /** The answer's badge (css-backend.md, the status signs). */
    public const ANSWER_BADGES = [
        SubscriberSearch::YES         => 'badge--success',
        SubscriberSearch::NO          => 'badge--cancelled',
        SubscriberSearch::NEVER_ASKED => 'badge--muted',
    ];

    /** @var array<string, string> the filter «Werbung ▾»: value → label, the first is the default */
    public const ANSWER_FILTER = ['' => 'Alle'] + self::ANSWER_LABELS;

    /** What stands for a stored key its project list no longer holds. */
    public const GONE = '— nicht mehr vorhanden —';

    public static function definition(?MarketingLists $lists = null): ListDefinition
    {
        $columns = [
            Column::slot('Aktionen', '1.6rem'),
            Column::search('f_email', 'E-Mail', 'minmax(12rem, 1fr)', 'email', Parsers::text(), fixed: true),
            Column::search('f_name', 'Name', 'minmax(8rem, .75fr)', 'name', Parsers::text(), priority: '2'),   // a phone shows address and answer
            Column::plain('Briefanrede', 'minmax(8rem, .75fr)', priority: '3', id: 'letter', offByDefault: true),
            Column::plain('Sprache', '5.2rem', priority: '2', id: 'language'),
            Column::plain('Werbung', '11.5rem', id: 'advertising'),
            Column::search('f_origin', 'Herkunft', 'minmax(12rem, 1.45fr)', 'origin', Parsers::text(), priority: '3'),
            Column::plain('Zeitpunkt', '9.5rem', 'at', priority: '3', descendingFirst: true, id: 'at'),
        ];
        if ($lists !== null && $lists->periodicities() !== []) {
            $columns[] = Column::plain('Periodizität', '8.5rem', priority: '3', id: 'periodicity', offByDefault: true);
        }
        if ($lists !== null && $lists->interests() !== []) {
            $columns[] = Column::plain('Interessen', 'minmax(8rem, 1fr)', priority: '3', id: 'interests', offByDefault: true);
        }

        return new ListDefinition(self::ID, $columns, 'email', self::LIMIT, ['answer' => array_map(strval(...), array_keys(self::ANSWER_FILTER))]);
    }

    /** What the repository is asked for. */
    public static function search(ListState $state): SubscriberSearch
    {
        $answer = $state->extra('answer');

        return new SubscriberSearch(
            $state->parsed('f_email'),
            $state->parsed('f_name'),
            $answer === '' ? null : $answer,
            $state->parsed('f_origin'),
            $state->sort,
            $state->descending,
        );
    }

    /**
     * Stored keys → the project's labels, in the order of its list; a key the list no longer holds last.
     *
     * @param list<string> $keys
     * @param array<string, string> $list key => label
     */
    public static function labels(array $keys, array $list): string
    {
        $known = array_intersect_key($list, array_flip($keys));

        return implode(', ', [...array_values($known), ...array_fill(0, count($keys) - count($known), self::GONE)]);
    }
}
