<?php

namespace Z77\Module\Newsletter\Repositories;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see NewsletterSubscriber}. The deviation of this repository is the
 * read the built-in source makes: the active subscribers as plain rows, in a stable order, on
 * the DBAL connection of the same EntityManager (a list of hundreds is read, never edited, so
 * nothing is hydrated); since stage 4, the «no» of an address as one conditional
 * UPDATE ({@see refuse()}); since stage 5, the subscriber list's search with the status
 * from the suppression list ({@see search()}) and the import's classification ({@see statesOf()}).
 * Doctrine-only.
 */
class NewsletterSubscriberRepository extends DoctrineRepository
{
    private const TABLE = 'newsletter_subscriber';

    /** Addresses per query of {@see statesOf()}. */
    private const CHUNK = 1000;

    /** The subscriber list's row: the subscriber and the reason of its suppression row ('' = none). */
    private const LIST_SELECT = "SELECT s.id, s.email, s.name, s.language, s.letter_salutation, s.consent_source, s.consent_at, COALESCE(p.reason, '') AS suppression"
        . ' FROM ' . self::TABLE . ' s LEFT JOIN newsletter_suppression p ON p.email = s.email';

    /** @return list<array{id: int, email: string, name: string, language: string, letterSalutation: string}> the active subscribers, oldest first */
    public function activeRows(): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT id, email, name, language, letter_salutation FROM ' . self::TABLE . ' WHERE state = ? ORDER BY id',
            [NewsletterSubscriber::STATE_ACTIVE]
        );

        return array_map(static fn(array $r): array => [
            'id'               => (int) $r['id'],
            'email'            => (string) $r['email'],
            'name'             => (string) $r['name'],
            'language'         => (string) $r['language'],
            'letterSalutation' => (string) $r['letter_salutation'],
        ], $rows);
    }

    /**
     * The subscriber list's page (Newsletter › Abonnenten, stage 5): the ACTIVE subscribers that
     * match, each with the reason of its suppression row ('' = none) — the status the list shows
     * («aktiv», «unzustellbar»). Doctrine-only.
     *
     * @return list<array{id: int, email: string, name: string, language: string, letterSalutation: string, consentSource: string, consentAt: ?\DateTimeImmutable, suppression: string}>
     */
    public function search(SubscriberSearch $search, int $offset, int $limit): array
    {
        [$where, $params, $types] = $this->searchWhere($search);
        $dir   = $search->descending ? 'DESC' : 'ASC';
        $order = match ($search->sort) {
            'name'    => "s.name {$dir}, s.email {$dir}",
            'consent' => "s.consent_at {$dir}, s.id {$dir}",
            default   => "s.email {$dir}",
        };
        $rows = $this->connection()->fetchAllAssociative(
            self::LIST_SELECT . "{$where} ORDER BY {$order} LIMIT ? OFFSET ?",
            array_merge($params, [max(1, $limit), max(0, $offset)]),
            array_merge($types, [ParameterType::INTEGER, ParameterType::INTEGER])
        );

        return array_map(self::listRow(...), $rows);
    }

    /** How many rows match — the pager and the badge. Doctrine-only. */
    public function countSearch(SubscriberSearch $search): int
    {
        [$where, $params, $types] = $this->searchWhere($search);

        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' s LEFT JOIN newsletter_suppression p ON p.email = s.email' . $where,
            $params,
            $types
        );
    }

    /**
     * The state of each address that has a subscriber row — what the import classifies against
     * (one query per {@see CHUNK} addresses, never a hydrated entity).
     *
     * @param list<string> $emails
     * @return array<string, string> lower-cased e-mail => `active` | `unsubscribed` | `never_asked`
     */
    public function statesOf(array $emails): array
    {
        $emails = array_values(array_unique(array_filter(array_map(static fn($e): string => mb_strtolower(trim((string) $e)), $emails), static fn(string $e): bool => $e !== '')));
        $out    = [];
        foreach (array_chunk($emails, self::CHUNK) as $chunk) {
            foreach ($this->connection()->fetchAllKeyValue(
                'SELECT email, state FROM ' . self::TABLE . ' WHERE email IN (?)',
                [$chunk],
                [ArrayParameterType::STRING]
            ) as $email => $state) {
                $out[mb_strtolower((string) $email)] = (string) $state;
            }
        }

        return $out;
    }

    /** @return array{0: string, 1: list<mixed>, 2: list<mixed>} WHERE, its values, their types */
    private function searchWhere(SubscriberSearch $search): array
    {
        $parts  = ['s.state = ?'];
        $params = [NewsletterSubscriber::STATE_ACTIVE];
        $types  = [ParameterType::STRING];
        foreach (['s.email' => $search->email, 's.name' => $search->name, 's.consent_source' => $search->consent] as $column => $value) {
            if ($value !== null && $value !== '') {
                $parts[]  = "{$column} LIKE ?";
                $params[] = '%' . addcslashes($value, '%_\\') . '%';
                $types[]  = ParameterType::STRING;
            }
        }
        if ($search->status === SubscriberSearch::STATUS_ACTIVE) {
            $parts[] = 'p.id IS NULL';
        } elseif ($search->status !== null) {
            $parts[]  = 'p.reason = ?';
            $params[] = $search->status;
            $types[]  = ParameterType::STRING;
        }

        return [' WHERE ' . implode(' AND ', $parts), $params, $types];
    }

    /** @param array<string, mixed> $r */
    private static function listRow(array $r): array
    {
        return [
            'id'            => (int) $r['id'],
            'email'         => (string) $r['email'],
            'name'          => (string) $r['name'],
            'language'      => (string) $r['language'],
            'letterSalutation' => (string) $r['letter_salutation'],
            'consentSource' => (string) $r['consent_source'],
            'consentAt'     => $r['consent_at'] !== null ? new \DateTimeImmutable((string) $r['consent_at']) : null,
            'suppression'   => (string) $r['suppression'],
        ];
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
     * The «no» of an address: its record, whatever it answered before → `unsubscribed` with time
     * and origin — the rule of {@see NewsletterSubscriber::unsubscribe()} as ONE conditional
     * UPDATE, so a repeated or a parallel POST changes nothing (the first time and origin stay).
     * Called by {@see \Z77\Module\Newsletter\Marketing\MarketingRecords::refuse()} only, which
     * writes the suppression row in the same unit of work.
     *
     * @return bool whether a row changed (false: no such record, or unsubscribed already)
     * @throws \LogicException inside a unit of work already marked rollback-only (DOCTRINE-TX-008)
     */
    public function refuse(string $email, string $origin, \DateTimeImmutable $now): bool
    {
        if ($this->isTransactionRollbackOnly()) {
            throw new \LogicException('Newsletter subscribers: refused to write — the unit of work is already marked rollback-only (DOCTRINE-TX-008). Nothing was written.');
        }
        $at = $now->format('Y-m-d H:i:s');
        try {
            return (int) $this->connection()->executeStatement(
                'UPDATE ' . self::TABLE . ' SET state = ?, unsubscribed_at = ?, refused_source = ?, updated_at = ? WHERE email = ? AND state <> ?',
                [
                    NewsletterSubscriber::STATE_UNSUBSCRIBED,
                    $at,
                    mb_substr($origin, 0, NewsletterSubscriber::REFUSED_LENGTH),
                    $at,
                    mb_strtolower(trim($email)),
                    NewsletterSubscriber::STATE_UNSUBSCRIBED,
                ]
            ) > 0;
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }
    }

    /**
     * The periodicity of a marketing record ('' = not set); null = no such record.
     *
     * @param bool $lock takes the record's row (`SELECT … FOR UPDATE`) until the unit of work ends:
     *                   two writers of one record's fields, or a writer and a deletion, wait for each
     *                   other. MUST be the unit of work's first read, so that the reads after it see
     *                   what the other one committed
     */
    public function periodicityOf(int $id, bool $lock = false): ?string
    {
        $periodicity = $this->connection()->fetchOne(
            'SELECT periodicity FROM ' . self::TABLE . ' WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''),
            [$id],
            [ParameterType::INTEGER]
        );

        return $periodicity === false ? null : (string) $periodicity;
    }

    /**
     * The record's fields changed: its periodicity and `updated_at`. Called by
     * {@see \Z77\Module\Newsletter\Marketing\MarketingRecords::setFields()} only, which checked the
     * key and writes the dates and interests in the same unit of work.
     *
     * @throws \LogicException inside a unit of work already marked rollback-only (DOCTRINE-TX-008)
     */
    public function writePeriodicity(int $id, string $periodicity, \DateTimeImmutable $now): void
    {
        if ($this->isTransactionRollbackOnly()) {
            throw new \LogicException('Newsletter subscribers: refused to write — the unit of work is already marked rollback-only (DOCTRINE-TX-008). Nothing was written.');
        }
        try {
            $this->connection()->executeStatement(
                'UPDATE ' . self::TABLE . ' SET periodicity = ?, updated_at = ? WHERE id = ?',
                [$periodicity, $now->format('Y-m-d H:i:s'), $id]
            );
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }
    }
}
