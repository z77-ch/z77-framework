<?php

namespace Z77\Module\Newsletter\Repositories;

use Z77\Module\Newsletter\Entities\NewsletterExclusion;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see NewsletterExclusion}. Its deviation: the manual exclusions of a
 * draft as dedupe keys (lower-cased e-mail + "\n" + reference — `RecipientCandidate::dedupeKey()`),
 * read in one query for the live list and the freeze. Doctrine-only.
 */
class NewsletterExclusionRepository extends DoctrineRepository
{
    /** @return array<string, true> dedupe key => true */
    public function keysOf(int $newsletterId): array
    {
        $keys = [];
        foreach ($this->connection()->fetchAllAssociative(
            'SELECT email, reference FROM newsletter_exclusion WHERE newsletter_id = ?',
            [$newsletterId]
        ) as $row) {
            $keys[mb_strtolower(trim((string) $row['email'])) . "\n" . (string) $row['reference']] = true;
        }

        return $keys;
    }
}
