<?php

namespace Z77\Module\Newsletter\Repositories;

/**
 * What the subscriber list (Newsletter › Abonnenten) searches for — one value per column
 * magnifier, each optional, all combined (AND). Built from the list state by
 * {@see \Z77\Module\Newsletter\Ui\Subscribers\SubscriberListing::search()}; read by
 * {@see NewsletterSubscriberRepository::search()} / {@see NewsletterSubscriberRepository::countSearch()}.
 * Every criterion is already PARSED, so the repository binds values and never interprets input.
 *
 * The list shows the ACTIVE subscribers only — an unsubscribed one leaves it and stands on the
 * suppression list (board `NewsletterAbonnenten`). Its status is read from the suppression list.
 */
final class SubscriberSearch
{
    /** The status of an active subscriber, from its suppression row: none, `undeliverable`, `unsubscribed`. */
    public const STATUS_ACTIVE        = 'active';
    public const STATUS_UNDELIVERABLE = 'undeliverable';
    public const STATUS_UNSUBSCRIBED  = 'unsubscribed';

    public const STATUSES = [self::STATUS_ACTIVE, self::STATUS_UNDELIVERABLE, self::STATUS_UNSUBSCRIBED];

    /** Columns the list can sort by — the key is the URL value, the ORDER BY is the repository's. */
    public const SORTS = ['email', 'name', 'consent'];

    /**
     * @param string|null $email    contained in the address
     * @param string|null $name     contained in the name
     * @param string|null $status   one of {@see STATUSES}
     * @param string|null $consent  contained in the consent source
     */
    public function __construct(
        public readonly ?string $email = null,
        public readonly ?string $name = null,
        public readonly ?string $status = null,
        public readonly ?string $consent = null,
        public readonly string $sort = 'email',
        public readonly bool $descending = false,
    ) {
        if ($status !== null && !in_array($status, self::STATUSES, true)) {
            throw new \InvalidArgumentException("Unknown subscriber status '{$status}'");
        }
        if (!in_array($sort, self::SORTS, true)) {
            throw new \InvalidArgumentException("Unknown subscriber sort '{$sort}'");
        }
    }
}
