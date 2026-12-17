<?php

namespace Z77\Module\Newsletter\Repositories;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Marketing\MarketingAddress;
use Z77\Persistence\Doctrine\EntityManagerFactory;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see NewsletterSubscriber}. The deviation of this repository is the
 * read the built-in source makes: the active subscribers as plain rows, in a stable order, on
 * the DBAL connection of the same EntityManager (a list of hundreds is read, never edited, so
 * nothing is hydrated); since stage 4, the «no» of an address as one conditional
 * UPDATE ({@see refuse()}); since stage 5, the subscriber list's search with the status
 * from the suppression list ({@see search()}) and the import's classification ({@see statesOf()});
 * since the marketing record, the yes of an address ({@see recordConsent()} by the operator,
 * {@see consentByPerson()} by the person) and the statements of
 * {@see \Z77\Module\Newsletter\Marketing\MarketingRecords::reconcile()}. Doctrine-only.
 */
class NewsletterSubscriberRepository extends DoctrineRepository
{
    private const TABLE = 'newsletter_subscriber';

    /** Addresses per query of {@see statesOf()}. */
    private const CHUNK = 1000;

    /** Rows per statement of the reconciliation (an INSERT, a DELETE, a comparison). */
    private const WRITE_CHUNK = 500;

    /** The name of the writers' lock ({@see lockWriters()}); the server shares names between its schemas. */
    private const LOCK_NAME = "CONCAT('z77-newsletter-records-', MD5(DATABASE()))";
    private const LOCK_SECONDS = 10;

    /** A suppression row `p` that holds a «no» (ADR-063 decision 15). */
    private const HOLDS_REFUSAL = "(p.reason = '" . NewsletterSuppression::REASON_UNSUBSCRIBED . "' OR p.unsubscribed = 1)";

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

    /** The record of an address as the database holds it now, or null. */
    public function ofEmail(string $email): ?NewsletterSubscriber
    {
        $record = $this->findOneBy(['email' => mb_strtolower(trim($email))]);
        if (!$record instanceof NewsletterSubscriber) {
            return null;
        }
        $this->em()->refresh($record);   // the statements here pass an entity loaded before by

        return $record;
    }

    /**
     * The yes of an address, recorded by the operator: a new `active` row, or its `never_asked` row
     * becomes `active` with this origin and time and the name, language and Briefanrede given. ONE
     * statement — an `active` or `unsubscribed` row, also one written a moment ago, stays as it is.
     * Called by {@see \Z77\Module\Newsletter\Marketing\MarketingRecords::recordConsent()} only.
     *
     * @return bool whether the yes was recorded
     * @throws \LogicException inside a unit of work already marked rollback-only (DOCTRINE-TX-008)
     */
    public function recordConsent(string $email, string $name, string $language, string $letterSalutation, string $consentSource, \DateTimeImmutable $consentAt, string $actor, \DateTimeImmutable $now): bool
    {
        return $this->writeYes("state = '" . NewsletterSubscriber::STATE_NEVER_ASKED . "'", ['name', 'language', 'letter_salutation'], $email, $name, $language, $letterSalutation, $consentSource, $consentAt, $actor, $now);
    }

    /**
     * The yes of an address, given by the person: its record, whatever it answered before → `active` with
     * this origin and time. Its name, language and Briefanrede stay; an address without a record gets one
     * with the name and language given. The last «no» stays in `refused_source` / `unsubscribed_at`. ONE
     * statement; a record that is `active` already keeps its first yes, unless $again.
     * Called by {@see \Z77\Module\Newsletter\Marketing\MarketingRecords::consentByPerson()} only, which takes
     * the «no» off the suppression list in the same unit of work.
     *
     * @param bool $again the address carried a «no» beside its `active` record: this yes is the one that counts
     * @return bool whether the yes was recorded
     * @throws \LogicException inside a unit of work already marked rollback-only (DOCTRINE-TX-008)
     */
    public function consentByPerson(string $email, string $name, string $language, string $origin, \DateTimeImmutable $now, bool $again): bool
    {
        return $this->writeYes($again ? 'TRUE' : "state <> '" . NewsletterSubscriber::STATE_ACTIVE . "'", [], $email, $name, $language, '', $origin, $now, $origin, $now) || $again;
    }

    /**
     * A new `active` row, or the address's row takes the consent and the given columns where $when holds.
     *
     * @param string $when a condition on the existing row
     * @param list<string> $taken the columns beside the consent an existing row takes over
     */
    private function writeYes(string $when, array $taken, string $email, string $name, string $language, string $letterSalutation, string $consentSource, \DateTimeImmutable $consentAt, string $actor, \DateTimeImmutable $now): bool
    {
        // `state` last: MariaDB assigns from left to right, the conditions before it read the old one.
        $set = [];
        foreach ([...$taken, 'consent_source', 'consent_at', 'updated_at', 'state'] as $column) {
            $set[] = "{$column} = IF({$when}, VALUES({$column}), {$column})";
        }
        $at = $now->format('Y-m-d H:i:s');

        return $this->write(
            'INSERT INTO ' . self::TABLE . ' (email, name, language, letter_salutation, state, consent_source, consent_at, created_at, created_by, updated_at)'
                . " VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE " . implode(', ', $set),
            [
                self::email($email),
                self::cut($name, NewsletterSubscriber::NAME_LENGTH),
                self::cut($language, NewsletterSubscriber::LANGUAGE_LENGTH),
                self::cut($letterSalutation, NewsletterSubscriber::LETTER_LENGTH),
                NewsletterSubscriber::STATE_ACTIVE,
                self::cut($consentSource, NewsletterSubscriber::CONSENT_LENGTH),
                $consentAt->format('Y-m-d H:i:s'),
                $at,
                self::cut($actor, NewsletterSubscriber::ACTOR_LENGTH),
                $at,
            ]
        ) > 0;
    }

    // ── one writer at a time ─────────────────────────────────────────────

    /**
     * Waits for the other writers of the records ({@see \Z77\Module\Newsletter\Marketing\MarketingRecords}
     * says who takes it): a named lock of the database server, per schema, held by this connection. An
     * INSERT of many addresses DEADLOCKED with the INSERT of one of them (2026-12-17, harness MR16),
     * and there is no retry (ADR-039 decision 10) — so they queue.
     *
     * @return bool false: not free within {@see LOCK_SECONDS}; the caller goes on — every statement here
     *              checks its own condition, the lock only keeps the server from refusing one
     */
    public function lockWriters(): bool
    {
        return (int) $this->connection()->fetchOne('SELECT GET_LOCK(' . self::LOCK_NAME . ', ?)', [self::LOCK_SECONDS], [ParameterType::INTEGER]) === 1;
    }

    /** Never throws: the lock ends with the connection anyway, and the work it guarded is done. */
    public function unlockWriters(): void
    {
        try {
            $this->connection()->fetchOne('SELECT RELEASE_LOCK(' . self::LOCK_NAME . ')');
        } catch (\Throwable) {
        }
    }

    // ── the reconciliation (MarketingRecords::reconcile()) ───────────────
    //
    // Every write is ONE statement that checks its own condition again, so a second process or a
    // person's click in between makes it a no-op. All of them walk the unique e-mail index upwards,
    // and the suppression row comes before the record, as in `MarketingRecords::refuse()`. The index
    // is FORCED: given ids, MariaDB walked the one of `state` and locked every unanswered record.

    /** @return array<string, array{id: int, state: string, createdBy: string}> every record, by lower-cased e-mail */
    public function overview(): array
    {
        $out = [];
        foreach ($this->connection()->fetchAllNumeric('SELECT email, id, state, created_by FROM ' . self::TABLE) as [$email, $id, $state, $createdBy]) {
            $out[mb_strtolower((string) $email)] = ['id' => (int) $id, 'state' => (string) $state, 'createdBy' => (string) $createdBy];
        }

        return $out;
    }

    /**
     * A `never_asked` record for each of these addresses that has none — by the DATABASE's comparison:
     * the column collation holds `jose@…` and `josé@…` for one address, PHP for two, and the first one
     * given names the record. An address that has a record by now is left as it is.
     *
     * @param array<string, array{address: MarketingAddress, createdBy: string}> $rows by lower-cased e-mail
     * @return list<int> the records that some of the addresses had already
     * @throws \LogicException inside a unit of work already marked rollback-only (DOCTRINE-TX-008)
     */
    public function addUnanswered(array $rows, \DateTimeImmutable $now): array
    {
        $at    = $now->format('Y-m-d H:i:s');
        $found = [];
        foreach (array_chunk(array_values($rows), self::WRITE_CHUNK) as $chunk) {
            $params = [];
            foreach ($this->comparedWith($chunk) as [$nr, $id]) {
                if ($id !== null) {
                    $found[] = $id;
                    continue;
                }
                ['address' => $address, 'createdBy' => $createdBy] = $chunk[$nr];
                array_push(
                    $params,
                    self::email($address->email),
                    self::cut($address->name, NewsletterSubscriber::NAME_LENGTH),
                    self::cut($address->firstName, NewsletterSubscriber::NAME_LENGTH),
                    self::cut($address->language, NewsletterSubscriber::LANGUAGE_LENGTH),
                    self::cut($address->letterSalutation, NewsletterSubscriber::LETTER_LENGTH),
                    $at,
                    self::cut($createdBy, NewsletterSubscriber::ACTOR_LENGTH),
                    $at
                );
            }
            if ($params === []) {
                continue;
            }
            $row = "(?, ?, ?, ?, ?, '" . NewsletterSubscriber::STATE_NEVER_ASKED . "', '', ?, ?, ?)";
            $this->write(
                'INSERT INTO ' . self::TABLE . ' (email, name, first_name, language, letter_salutation, state, consent_source, created_at, created_by, updated_at) VALUES '
                    . $row . str_repeat(', ' . $row, intdiv(count($params), 8) - 1) . ' ON DUPLICATE KEY UPDATE id = id',
                $params
            );
        }

        return $found;
    }

    /**
     * The addresses of one chunk against the records, in the order of the unique index (equal ones:
     * the earlier one first) — so the INSERT walks it upwards.
     *
     * @param list<array{address: MarketingAddress, createdBy: string}> $chunk
     * @return list<array{0: int, 1: int|null}> [position in $chunk, its record's id or null]
     */
    private function comparedWith(array $chunk): array
    {
        $params = [];
        foreach ($chunk as $nr => $row) {
            array_push($params, $nr, self::email($row['address']->email));
        }
        $asked = 'SELECT ? AS nr, ? AS email' . str_repeat(' UNION ALL SELECT ?, ?', count($chunk) - 1);

        return array_map(static fn(array $r): array => [(int) $r[0], $r[1] === null ? null : (int) $r[1]], $this->connection()->fetchAllNumeric(
            "SELECT a.nr, s.id FROM ({$asked}) a LEFT JOIN " . self::TABLE . ' s ON s.email = a.email COLLATE ' . EntityManagerFactory::COLLATION
                . ' ORDER BY a.email COLLATE ' . EntityManagerFactory::COLLATION . ', a.nr + 0',
            $params
        ));
    }

    /** Whether {@see adoptRefusals()} has something to do. */
    public function hasRefusalsToAdopt(): bool
    {
        return $this->refusalsToAdopt(1) !== [];
    }

    /** @return list<string> the addresses with a «no» on the suppression list and another answer in the record, ascending */
    private function refusalsToAdopt(?int $limit = null): array
    {
        return $this->connection()->fetchFirstColumn(
            'SELECT p.email FROM newsletter_suppression p JOIN ' . self::TABLE . ' s ON s.email = p.email WHERE ' . self::HOLDS_REFUSAL . ' AND s.state <> ? ORDER BY p.email'
                . ($limit !== null ? " LIMIT {$limit}" : ''),
            [NewsletterSubscriber::STATE_UNSUBSCRIBED]
        );
    }

    /**
     * A record whose address carries a «no» on the suppression list becomes `unsubscribed` (ADR-063
     * decision 15) — with the time of the list's row, and its origin only when the row's reason is
     * `unsubscribed`: an `undeliverable` row carries the origin of the blocking.
     *
     * @throws \LogicException inside a unit of work already marked rollback-only (DOCTRINE-TX-008)
     */
    public function adoptRefusals(\DateTimeImmutable $now): void
    {
        foreach (array_chunk($this->refusalsToAdopt(), self::WRITE_CHUNK) as $chunk) {
            $this->write(
                'UPDATE newsletter_suppression p FORCE INDEX (uniq_newsletter_suppression_email) STRAIGHT_JOIN ' . self::TABLE . ' s ON s.email = p.email'
                    . " SET s.state = ?, s.unsubscribed_at = p.created_at, s.refused_source = IF(p.reason = '" . NewsletterSuppression::REASON_UNSUBSCRIBED . "', p.origin, ''), s.updated_at = ?"
                    . ' WHERE p.email IN (?) AND ' . self::HOLDS_REFUSAL . ' AND s.state <> ?',
                [NewsletterSubscriber::STATE_UNSUBSCRIBED, $now->format('Y-m-d H:i:s'), $chunk, NewsletterSubscriber::STATE_UNSUBSCRIBED],
                [ParameterType::STRING, ParameterType::STRING, ArrayParameterType::STRING, ParameterType::STRING]
            );
        }
    }

    /**
     * Removes records with their dates and interests — only those that are still `never_asked`.
     *
     * @param list<string> $emails as {@see overview()} gives them
     * @throws \LogicException inside a unit of work already marked rollback-only (DOCTRINE-TX-008)
     */
    public function removeUnanswered(array $emails): void
    {
        foreach (array_chunk($emails, self::WRITE_CHUNK) as $chunk) {
            $this->write(
                'DELETE s, d, i FROM ' . self::TABLE . ' s FORCE INDEX (uniq_newsletter_subscriber_email) LEFT JOIN newsletter_subscriber_date d ON d.subscriber_id = s.id'
                    . ' LEFT JOIN newsletter_subscriber_interest i ON i.subscriber_id = s.id WHERE s.email IN (?) AND s.state = ?',
                [$chunk, NewsletterSubscriber::STATE_NEVER_ASKED],
                [ArrayParameterType::STRING, ParameterType::STRING]
            );
        }
    }

    /** One writing statement under the rules of DOCTRINE-TX-006 / -008. */
    private function write(string $sql, array $params, array $types = []): int
    {
        if ($this->isTransactionRollbackOnly()) {
            throw new \LogicException('Newsletter subscribers: refused to write — the unit of work is already marked rollback-only (DOCTRINE-TX-008). Nothing was written.');
        }
        try {
            return (int) $this->connection()->executeStatement($sql, $params, $types);
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }
    }

    /** An address as the entity stores it. */
    private static function email(string $email): string
    {
        return mb_substr(mb_strtolower(trim($email)), 0, NewsletterSubscriber::EMAIL_LENGTH);
    }

    private static function cut(string $value, int $length): string
    {
        return mb_substr(trim($value), 0, $length);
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
