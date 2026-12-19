<?php

namespace Z77\Module\Newsletter\Repositories;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see NewsletterSuppression}. Its deviation: the suppression reasons of
 * many addresses in one query (the live list, the freeze, the re-check of a chunk at render); since
 * stage 5 the Sperrliste's search ({@see search()}). Doctrine-only.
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

    /**
     * The suppression list's page (Newsletter › Marketing-Datensätze › Sperrliste). Doctrine-only.
     *
     * @return list<array{id: int, email: string, reason: string, origin: string, createdAt: \DateTimeImmutable}>
     */
    public function search(SuppressionSearch $search, int $offset, int $limit): array
    {
        [$where, $params, $types] = $this->searchWhere($search);
        $dir   = $search->descending ? 'DESC' : 'ASC';
        $order = match ($search->sort) {
            'email' => "email {$dir}",
            default => "created_at {$dir}, id {$dir}",
        };
        $rows = $this->connection()->fetchAllAssociative(
            "SELECT id, email, reason, origin, created_at FROM newsletter_suppression{$where} ORDER BY {$order} LIMIT ? OFFSET ?",
            array_merge($params, [max(1, $limit), max(0, $offset)]),
            array_merge($types, [ParameterType::INTEGER, ParameterType::INTEGER])
        );

        return array_map(static fn(array $r): array => [
            'id'        => (int) $r['id'],
            'email'     => (string) $r['email'],
            'reason'    => (string) $r['reason'],
            'origin'    => (string) $r['origin'],
            'createdAt' => new \DateTimeImmutable((string) $r['created_at']),
        ], $rows);
    }

    /** How many rows match — the pager and the badge. Doctrine-only. */
    public function countSearch(SuppressionSearch $search): int
    {
        [$where, $params, $types] = $this->searchWhere($search);

        return (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM newsletter_suppression{$where}", $params, $types);
    }

    /** @return array{0: string, 1: list<mixed>, 2: list<mixed>} WHERE ('' = none), its values, their types */
    private function searchWhere(SuppressionSearch $search): array
    {
        $parts  = [];
        $params = [];
        $types  = [];
        if ($search->email !== null && $search->email !== '') {
            $parts[]  = 'email LIKE ?';
            $params[] = '%' . addcslashes($search->email, '%_\\') . '%';
            $types[]  = ParameterType::STRING;
        }
        if ($search->reason !== null) {
            $parts[]  = 'reason = ?';
            $params[] = $search->reason;
            $types[]  = ParameterType::STRING;
        }

        return [$parts === [] ? '' : ' WHERE ' . implode(' AND ', $parts), $params, $types];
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

    /** Whether the address is blocked: no mail of any kind goes there, and nobody can switch advertising on. */
    public function isUndeliverable(string $email): bool
    {
        return in_array(NewsletterSuppression::REASON_UNDELIVERABLE, $this->reasonsFor([$email]), true);
    }

    /**
     * Whether the list holds the address's «no» to advertising: the reason `unsubscribed`, or an
     * `undeliverable` row with the flag `unsubscribed`. Read on the DBAL connection — an entity
     * loaded before {@see addUnsubscribed()} would still carry the old flag.
     */
    public function holdsRefusal(string $email): bool
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM newsletter_suppression WHERE email = ? AND (reason = ? OR unsubscribed = 1)',
            [mb_strtolower(trim($email)), NewsletterSuppression::REASON_UNSUBSCRIBED]
        ) > 0;
    }

    /** When an `unsubscribed` row came onto the list, as stored (`Y-m-d H:i:s`); null = the address has none. */
    public function unsubscribedAt(string $email): ?string
    {
        $at = $this->connection()->fetchOne(
            'SELECT created_at FROM newsletter_suppression WHERE email = ? AND reason = ?',
            [mb_strtolower(trim($email)), NewsletterSuppression::REASON_UNSUBSCRIBED]
        );

        return $at === false ? null : (string) $at;
    }

    /**
     * The unsubscribe link (stage 4): the address goes onto the list as `unsubscribed` — unless it
     * is there already (either reason; `undeliverable` is the wider one and stays, but the row is
     * flagged `unsubscribed`, so a later release narrows it instead of freeing it — stage 5). ONE
     * statement on the DBAL connection, so two one-click POSTs at the same moment cannot both
     * insert: the unique key decides, the loser only sets the flag (`ON DUPLICATE KEY UPDATE
     * unsubscribed = 1` — MariaDB reports 0 or 2 affected rows then, never 1). The values are cut
     * and lower-cased as the entity does.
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
                'INSERT INTO newsletter_suppression (email, reason, origin, created_at, unsubscribed) VALUES (?, ?, ?, ?, 1) ON DUPLICATE KEY UPDATE unsubscribed = 1',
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

    /**
     * The person takes the «no» back: the address's row goes, only while its reason is `unsubscribed` —
     * an `undeliverable` one stays with its flag. Called by
     * {@see \Z77\Module\Newsletter\Marketing\MarketingRecords::consentByPerson()} only, which writes the
     * yes in the same unit of work.
     *
     * @return bool whether there was one
     * @throws \LogicException inside a unit of work already marked rollback-only (DOCTRINE-TX-008)
     */
    public function removeUnsubscribed(string $email): bool
    {
        if ($this->isTransactionRollbackOnly()) {
            throw new \LogicException('Newsletter suppression: refused to write — the unit of work is already marked rollback-only (DOCTRINE-TX-008). Nothing was written.');
        }
        try {
            return (int) $this->connection()->executeStatement(
                'DELETE FROM newsletter_suppression WHERE email = ? AND reason = ?',
                [mb_strtolower(trim($email)), NewsletterSuppression::REASON_UNSUBSCRIBED]
            ) > 0;
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }
    }
}
