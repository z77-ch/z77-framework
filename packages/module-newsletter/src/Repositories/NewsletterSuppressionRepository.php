<?php

namespace Z77\Module\Newsletter\Repositories;

use Doctrine\DBAL\ArrayParameterType;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see NewsletterSuppression}. Its deviation: the suppression reasons of
 * many addresses in one query (the live list, the freeze, the re-check of a chunk at render).
 * Doctrine-only.
 */
class NewsletterSuppressionRepository extends DoctrineRepository
{
    /** Addresses per query — far below any placeholder limit, one query for a usual newsletter. */
    private const CHUNK = 1000;

    /**
     * @param list<string> $emails
     * @return array<string, string> lower-cased e-mail => reason (`unsubscribed` | `undeliverable`)
     */
    public function reasonsFor(array $emails): array
    {
        $emails = array_values(array_unique(array_filter(array_map(static fn($e): string => mb_strtolower(trim((string) $e)), $emails), static fn(string $e): bool => $e !== '')));
        $out    = [];
        foreach (array_chunk($emails, self::CHUNK) as $chunk) {
            foreach ($this->connection()->fetchAllAssociative(
                'SELECT email, reason FROM newsletter_suppression WHERE email IN (?)',
                [$chunk],
                [ArrayParameterType::STRING]
            ) as $row) {
                $out[mb_strtolower((string) $row['email'])] = (string) $row['reason'];
            }
        }

        return $out;
    }

    /** The row of an address (case-insensitive by the column collation), or null. */
    public function ofEmail(string $email): ?NewsletterSuppression
    {
        $row = $this->findOneBy(['email' => mb_strtolower(trim($email))]);

        return $row instanceof NewsletterSuppression ? $row : null;
    }

    /** Whether the address is on the list at all (either reason). */
    public function has(string $email): bool
    {
        return $this->reasonsFor([$email]) !== [];
    }

    /**
     * The unsubscribe link (stage 4): the address goes onto the list as `unsubscribed` — unless it
     * is there already (either reason; `undeliverable` is the wider one and stays). ONE statement
     * on the DBAL connection, so two one-click POSTs at the same moment cannot both insert: the
     * unique key decides, the loser changes nothing (`ON DUPLICATE KEY UPDATE id = id` — MariaDB
     * reports 0 affected rows then). The values are cut and lower-cased as the entity does.
     *
     * @return bool whether a row was added
     * @throws \LogicException inside a unit of work already marked rollback-only (DOCTRINE-TX-008)
     */
    public function addUnsubscribed(string $email, string $origin, \DateTimeImmutable $now): bool
    {
        if ($this->isTransactionRollbackOnly()) {
            throw new \LogicException('Newsletter suppression: refused to write — the unit of work is already marked rollback-only (DOCTRINE-TX-008). Nothing was written.');
        }
        try {
            return (int) $this->connection()->executeStatement(
                'INSERT INTO newsletter_suppression (email, reason, origin, created_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id',
                [
                    mb_substr(mb_strtolower(trim($email)), 0, NewsletterSuppression::EMAIL_LENGTH),
                    NewsletterSuppression::REASON_UNSUBSCRIBED,
                    mb_substr($origin, 0, NewsletterSuppression::ORIGIN_LENGTH),
                    $now->format('Y-m-d H:i:s'),
                ]
            ) === 1;
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }
    }
}
