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
}
