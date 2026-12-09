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

    /** The exclusion of one candidate (e-mail case-insensitive + reference), or null. */
    public function ofKey(int $newsletterId, string $email, string $reference): ?NewsletterExclusion
    {
        $row = $this->findOneBy(['newsletterId' => $newsletterId, 'email' => mb_strtolower(trim($email)), 'reference' => $reference]);

        return $row instanceof NewsletterExclusion ? $row : null;
    }

    /**
     * The exclusions of a DELETED source record go (module-contact's delete of a contact, owner
     * 2026-12-09): they only steer the live list of a draft, whose candidate is gone with the record;
     * a frozen list keeps the reason on its recipient row. Inside the caller's unit of work: refused
     * once it is rollback-only, a failure marks it (DOCTRINE-TX-006 / -008). Returns the rows removed.
     */
    public function removeByReference(string $reference): int
    {
        if ($reference === '') {
            throw new \InvalidArgumentException('removeByReference() needs a reference — \'\' would remove every subscriber\'s exclusion.');
        }
        if ($this->isTransactionRollbackOnly()) {
            throw new \LogicException(
                'Newsletter exclusions: refused to remove by reference — the unit of work is already marked rollback-only (DOCTRINE-TX-008). Nothing was written.'
            );
        }
        try {
            return (int) $this->connection()->executeStatement('DELETE FROM newsletter_exclusion WHERE reference = ?', [$reference]);
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }
    }

    /** Every exclusion of a newsletter goes (a deleted draft — stage 5). */
    public function removeOf(int $newsletterId): int
    {
        return (int) $this->connection()->executeStatement('DELETE FROM newsletter_exclusion WHERE newsletter_id = ?', [$newsletterId]);
    }
}
