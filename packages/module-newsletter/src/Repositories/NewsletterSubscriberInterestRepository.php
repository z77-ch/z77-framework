<?php

namespace Z77\Module\Newsletter\Repositories;

use Doctrine\DBAL\ArrayParameterType;
use Z77\Module\Newsletter\Entities\NewsletterSubscriberInterest;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see NewsletterSubscriberInterest}. Its deviation: the interests of one
 * marketing record as plain keys, replaced and removed on the DBAL connection of the same
 * EntityManager — inside the caller's unit of work, after it took the record's row (see
 * {@see NewsletterSubscriberDateRepository}). Doctrine-only.
 */
class NewsletterSubscriberInterestRepository extends DoctrineRepository
{
    private const TABLE = 'newsletter_subscriber_interest';

    /** @return list<string> the interest keys, sorted */
    public function of(int $subscriberId): array
    {
        return $this->connection()->fetchFirstColumn(
            'SELECT interest_key FROM ' . self::TABLE . ' WHERE subscriber_id = ? ORDER BY interest_key',
            [$subscriberId]
        );
    }

    /**
     * The interests of several records — one page of the list.
     *
     * @param list<int> $subscriberIds
     * @return array<int, list<string>> record id => interest keys, sorted; a record without one is left out
     */
    public function ofMany(array $subscriberIds): array
    {
        $out = [];
        if ($subscriberIds !== []) {
            foreach ($this->connection()->fetchAllNumeric(
                'SELECT subscriber_id, interest_key FROM ' . self::TABLE . ' WHERE subscriber_id IN (?) ORDER BY subscriber_id, interest_key',
                [$subscriberIds],
                [ArrayParameterType::INTEGER]
            ) as [$id, $interest]) {
                $out[(int) $id][] = (string) $interest;
            }
        }

        return $out;
    }

    /**
     * The record holds exactly these interests afterwards; one that stays keeps its row. Each
     * statement names its row by the whole unique key, not by a range of the record.
     *
     * @param list<string> $interests each key once
     * @return bool whether a row changed
     * @throws \LogicException inside a unit of work already marked rollback-only (DOCTRINE-TX-008)
     */
    public function replace(int $subscriberId, array $interests): bool
    {
        $this->assertWritable();
        $stored = $this->of($subscriberId);
        $gone   = array_diff($stored, $interests);
        $new    = array_diff($interests, $stored);
        try {
            foreach ($gone as $interest) {
                $this->connection()->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE subscriber_id = ? AND interest_key = ?', [$subscriberId, $interest]);
            }
            foreach ($new as $interest) {
                $this->connection()->executeStatement(
                    'INSERT INTO ' . self::TABLE . ' (subscriber_id, interest_key) VALUES (?, ?) ON DUPLICATE KEY UPDATE id = id',
                    [$subscriberId, $interest]
                );
            }
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }

        return $gone !== [] || $new !== [];
    }

    /**
     * Every interest of a deleted record goes.
     *
     * @throws \LogicException inside a unit of work already marked rollback-only (DOCTRINE-TX-008)
     */
    public function removeOf(int $subscriberId): void
    {
        $this->assertWritable();
        try {
            $this->connection()->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE subscriber_id = ?', [$subscriberId]);
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }
    }

    private function assertWritable(): void
    {
        if ($this->isTransactionRollbackOnly()) {
            throw new \LogicException('Marketing record interests: refused to write — the unit of work is already marked rollback-only (DOCTRINE-TX-008). Nothing was written.');
        }
    }
}
