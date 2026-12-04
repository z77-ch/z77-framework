<?php

namespace Z77\Module\Newsletter\Repositories;

use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see NewsletterSubscriber}. The deviation of this repository is the
 * read the built-in source makes: the active subscribers as plain rows, in a stable order, on
 * the DBAL connection of the same EntityManager (a list of hundreds is read, never edited, so
 * nothing is hydrated). Doctrine-only.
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
}
