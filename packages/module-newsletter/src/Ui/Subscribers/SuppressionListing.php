<?php
namespace Z77\Module\Newsletter\Ui\Subscribers;

use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Repositories\SuppressionSearch;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;

/**
 * Newsletter › Abonnenten › Sperrliste as a standard list (board `NewsletterAbonnenten`): who gets
 * no newsletter. Columns: ⋮ (only on an «unzustellbar» row — «Von der Sperrliste nehmen …») ·
 * E-Mail · Grund · Seit · Herkunft. E-Mail and Grund searched in the database (the reason strictly
 * parsed: «abgemeldet», «unzustellbar»); newest first, 50 per page.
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
            Column::search('f_email', 'E-Mail', 'minmax(12rem, 1.2fr)', 'email', \Z77\Shared\Listing\Parsers::text()),
            Column::search('f_reason', 'Grund', '9rem', null, self::reasonParser()),
            Column::plain('Seit', '9rem', 'since', descendingFirst: true),
            Column::plain('Herkunft', 'minmax(12rem, 2fr)', priority: '2'),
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
