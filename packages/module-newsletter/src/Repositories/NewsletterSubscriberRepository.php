<?php

namespace Z77\Module\Newsletter\Repositories;

use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see NewsletterSubscriber}. The deviation of this repository is the
 * read the built-in source makes: the active subscribers as plain rows, in a stable order, on
 * the DBAL connection of the same EntityManager (a list of hundreds is read, never edited, so
 * nothing is hydrated); and, since stage 4, the unsubscribe link's write as one conditional
 * UPDATE ({@see unsubscribe()}). Doctrine-only.
 */
class NewsletterSubscriberRepository extends DoctrineRepository
{
    private const TABLE = 'newsletter_subscriber';

    /** @return list<array{id: int, email: string, name: string, language: string}> the active subscribers, oldest first */
    public function activeRows(): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT id, email, name, language FROM ' . self::TABLE . ' WHERE state = ? ORDER BY id',
            [NewsletterSubscriber::STATE_ACTIVE]
        );

        return array_map(static fn(array $r): array => [
            'id'       => (int) $r['id'],
            'email'    => (string) $r['email'],
            'name'     => (string) $r['name'],
            'language' => (string) $r['language'],
        ], $rows);
    }

    /** Whether the address is an ACTIVE subscriber (case-insensitive by the column collation). */
    public function isActive(string $email): bool
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE email = ? AND state = ?',
            [mb_strtolower(trim($email)), NewsletterSubscriber::STATE_ACTIVE]
        ) > 0;
    }

    /**
     * The unsubscribe link (stage 4): an ACTIVE subscriber row of the address → `unsubscribed`
     * with its time — the rule of {@see NewsletterSubscriber::unsubscribe()} as ONE conditional
     * UPDATE, so a repeated or a parallel POST changes nothing (the first time stays).
     *
     * @return bool whether a row changed (false: no such subscriber, or unsubscribed already)
     * @throws \LogicException inside a unit of work already marked rollback-only (DOCTRINE-TX-008)
     */
    public function unsubscribe(string $email, \DateTimeImmutable $now): bool
    {
        if ($this->isTransactionRollbackOnly()) {
            throw new \LogicException('Newsletter subscribers: refused to write — the unit of work is already marked rollback-only (DOCTRINE-TX-008). Nothing was written.');
        }
        $at = $now->format('Y-m-d H:i:s');
        try {
            return (int) $this->connection()->executeStatement(
                'UPDATE ' . self::TABLE . ' SET state = ?, unsubscribed_at = ?, updated_at = ? WHERE email = ? AND state = ?',
                [NewsletterSubscriber::STATE_UNSUBSCRIBED, $at, $at, mb_strtolower(trim($email)), NewsletterSubscriber::STATE_ACTIVE]
            ) > 0;
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }
    }
}
