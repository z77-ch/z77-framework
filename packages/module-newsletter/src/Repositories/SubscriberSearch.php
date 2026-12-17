<?php
namespace Z77\Module\Newsletter\Repositories;

/**
 * What the list Newsletter › Marketing-Datensätze searches for — one value per column magnifier and
 * the toolbar filter «Werbung», each optional, all combined (AND). Built from the list state by
 * {@see \Z77\Module\Newsletter\Ui\Subscribers\SubscriberListing::search()}; read by
 * {@see NewsletterSubscriberRepository::search()} / {@see NewsletterSubscriberRepository::countSearch()}.
 * Every criterion is already PARSED, so the repository binds values and never interprets input.
 *
 * Without a criterion it is every record, whatever it answered. The answer is the one of
 * {@see \Z77\Module\Newsletter\Marketing\MarketingRecords::answer()}: a «no» on the suppression list
 * counts as well (ADR-063 decision 15).
 */
final class SubscriberSearch
{
    /** The answers — the values of {@see \Z77\Module\Newsletter\Marketing\MarketingRecords}. */
    public const YES         = 'yes';
    public const NO          = 'no';
    public const NEVER_ASKED = 'never_asked';

    public const ANSWERS = [self::YES, self::NO, self::NEVER_ASKED];

    /** Columns the list can sort by — the key is the URL value, the ORDER BY is the repository's. */
    public const SORTS = ['email', 'name', 'origin', 'at'];

    /**
     * @param string|null $email   contained in the address
     * @param string|null $name    contained in the name
     * @param string|null $answer  one of {@see ANSWERS}
     * @param string|null $origin  contained in the origin of the answer AS SHOWN («Newsletter «Herbst»»)
     */
    public function __construct(
        public readonly ?string $email = null,
        public readonly ?string $name = null,
        public readonly ?string $answer = null,
        public readonly ?string $origin = null,
        public readonly string $sort = 'email',
        public readonly bool $descending = false,
    ) {
        if ($answer !== null && !in_array($answer, self::ANSWERS, true)) {
            throw new \InvalidArgumentException("Unknown answer '{$answer}'");
        }
        if (!in_array($sort, self::SORTS, true)) {
            throw new \InvalidArgumentException("Unknown subscriber sort '{$sort}'");
        }
    }
}
