<?php
namespace Z77\Module\Newsletter\Ui\Subscribers;

use Z77\Module\Newsletter\Repositories\SubscriberSearch;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * Newsletter › Abonnenten as a standard list (listing.md; board `NewsletterAbonnenten`, owner
 * 2026-12-04): one row per ACTIVE subscriber. Columns: the state icon (opens the subscriber as a
 * window) · ⋮ (the row's context menu) · E-Mail · Name · Briefanrede · Sprache · Status · Einwilligung — Quelle ·
 * Zeit. Four of them searched in the database; the status strictly parsed («aktiv»,
 * «unzustellbar», «abgemeldet» — a beginning is enough). E-Mail A–Z first, 50 per page.
 *
 * The column chooser «Spalten» (table rule 7, list-columns-bauplan stage C4, 2026-12-09):
 * «E-Mail» identifies the subscriber — FIXED; the state icon and ⋮ are leading cells. «Name»,
 * «Briefanrede» (`letter`), «Sprache» (`language`), «Status» and «Einwilligung» are choosable. The list action renders with
 * `ColumnChoice::apply(definition())`; this method stays pure.
 */
final class SubscriberListing
{
    public const ID = 'newsletter-subscribers';

    public const LIMIT = 50;

    /** The status in words — PRESENTATION ONLY; the keys are {@see SubscriberSearch::STATUSES}. */
    public const STATUS_LABELS = [
        SubscriberSearch::STATUS_ACTIVE        => 'aktiv',
        SubscriberSearch::STATUS_UNDELIVERABLE => 'unzustellbar',
        SubscriberSearch::STATUS_UNSUBSCRIBED  => 'abgemeldet',
    ];

    public static function definition(): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::slot('Abonnent öffnen'),
            Column::slot('Aktionen', '1.6rem'),
            Column::search('f_email', 'E-Mail', 'minmax(12rem, 1.3fr)', 'email', Parsers::text(), fixed: true),
            Column::search('f_name', 'Name', 'minmax(9rem, 1fr)', 'name', Parsers::text()),
            Column::plain('Briefanrede', 'minmax(8rem, 1fr)', priority: '3', id: 'letter'),
            Column::plain('Sprache', '4.5rem', priority: '2', id: 'language'),
            Column::search('f_status', 'Status', '8.5rem', null, self::statusParser()),
            Column::search('f_consent', 'Einwilligung — Quelle · Zeit', 'minmax(12rem, 1.5fr)', 'consent', Parsers::text(), priority: '3', descendingFirst: true),
        ], 'email', self::LIMIT);
    }

    /** What the repository is asked for. */
    public static function search(ListState $state): SubscriberSearch
    {
        return new SubscriberSearch(
            $state->parsed('f_email'),
            $state->parsed('f_name'),
            $state->parsed('f_status'),
            $state->parsed('f_consent'),
            $state->sort,
            $state->descending,
        );
    }

    /** The status word as typed → its key; null = not a status (the field is marked invalid, the list not narrowed). */
    public static function statusParser(): \Closure
    {
        return static function (string $value): ?string {
            $typed = mb_strtolower(trim($value));
            if ($typed === '') {
                return null;
            }
            foreach (self::STATUS_LABELS as $key => $label) {
                if (str_starts_with($label, $typed)) {
                    return $key;
                }
            }

            return null;
        };
    }
}
