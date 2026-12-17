<?php
namespace Z77\Module\Newsletter\Ui\Subscribers;

use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Repositories\SuppressionSearch;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;

/**
 * Newsletter › Marketing-Datensätze › Sperrliste as a standard list (board `NewsletterAbonnenten`): who gets
 * no newsletter. Columns: ⋮ (only on an «unzustellbar» row — «Von der Sperrliste nehmen …») ·
 * E-Mail · Grund · Seit · Herkunft. E-Mail and Grund searched in the database (the reason strictly
 * parsed: «abgemeldet», «unzustellbar»); newest first, 50 per page.
 *
 * The column chooser «Spalten» (table rule 7, list-columns-bauplan stage C4, 2026-12-09) — its own
 * choice, apart from the list of the records: «E-Mail» identifies the entry — FIXED; ⋮ is a leading
 * cell. «Grund», «Seit» (`since`, the default sort — it stays the sort while hidden) and
 * «Herkunft» (`origin`) are choosable — three, the rule's least. The list action renders with
 * `ColumnChoice::apply(definition())`; this method stays pure.
 */
final class SuppressionListing
{
    public const ID = 'newsletter-suppressions';

    public const LIMIT = 50;

    /** The reason in words — PRESENTATION ONLY; the keys are {@see NewsletterSuppression::REASONS}. */
    public const REASON_LABELS = [
        NewsletterSuppression::REASON_UNSUBSCRIBED  => 'abgemeldet',
        NewsletterSuppression::REASON_UNDELIVERABLE => 'unzustellbar',
    ];

    public static function definition(): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::slot('Aktionen', '1.6rem'),
            Column::search('f_email', 'E-Mail', 'minmax(12rem, 1.2fr)', 'email', \Z77\Shared\Listing\Parsers::text(), fixed: true),
            Column::search('f_reason', 'Grund', '9rem', null, self::reasonParser()),
            Column::plain('Seit', '9.5rem', 'since', descendingFirst: true, id: 'since'),
            Column::plain('Herkunft', 'minmax(12rem, 2fr)', priority: '2', id: 'origin'),
        ], 'since', self::LIMIT);
    }

    /** What the repository is asked for. */
    public static function search(ListState $state): SuppressionSearch
    {
        return new SuppressionSearch(
            $state->parsed('f_email'),
            $state->parsed('f_reason'),
            $state->sort,
            $state->descending,
        );
    }

    /** The reason word as typed → its key; null = not a reason (marked invalid, the list not narrowed). */
    public static function reasonParser(): \Closure
    {
        return static function (string $value): ?string {
            $typed = mb_strtolower(trim($value));
            if ($typed === '') {
                return null;
            }
            foreach (self::REASON_LABELS as $key => $label) {
                if (str_starts_with($label, $typed)) {
                    return $key;
                }
            }

            return null;
        };
    }
}
