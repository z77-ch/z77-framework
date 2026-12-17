<?php

namespace Z77\Module\Newsletter\Repositories;

use Z77\Module\Newsletter\Entities\NewsletterSuppression;

/**
 * What the suppression list (Newsletter › Marketing-Datensätze › Sperrliste) searches for — the address
 * and the reason, each optional, combined (AND). Built by
 * {@see \Z77\Module\Newsletter\Ui\Subscribers\SuppressionListing::search()}; read by
 * {@see NewsletterSuppressionRepository::search()} / {@see NewsletterSuppressionRepository::countSearch()}.
 */
final class SuppressionSearch
{
    /** Columns the list can sort by — the key is the URL value, the ORDER BY is the repository's. */
    public const SORTS = ['email', 'since'];

    /**
     * @param string|null $email   contained in the address
     * @param string|null $reason  one of {@see NewsletterSuppression::REASONS}
     */
    public function __construct(
        public readonly ?string $email = null,
        public readonly ?string $reason = null,
        public readonly string $sort = 'since',
        public readonly bool $descending = true,
    ) {
        if ($reason !== null && !in_array($reason, NewsletterSuppression::REASONS, true)) {
            throw new \InvalidArgumentException("Unknown suppression reason '{$reason}'");
        }
        if (!in_array($sort, self::SORTS, true)) {
            throw new \InvalidArgumentException("Unknown suppression sort '{$sort}'");
        }
    }
}
