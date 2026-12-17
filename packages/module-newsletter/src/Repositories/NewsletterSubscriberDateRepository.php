<?php

namespace Z77\Module\Newsletter\Repositories;

use Z77\Module\Newsletter\Entities\NewsletterSubscriberDate;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see NewsletterSubscriberDate}. Its deviation: the dates of one
 * marketing record as plain values, replaced and removed on the DBAL connection of the same
 * EntityManager. The writes belong into the caller's unit of work, after it took the record's row
 * ({@see NewsletterSubscriberRepository::periodicityOf()} with `$lock`, or its deletion) — that
 * lock keeps two writers of one record apart. Doctrine-only.
 */
class NewsletterSubscriberDateRepository extends DoctrineRepository
{
    private const TABLE = 'newsletter_subscriber_date';

    /** @return array<string, string> label key => day (Y-m-d), sorted by label key */
    public function of(int $subscriberId): array
    {
        return $this->connection()->fetchAllKeyValue(
            'SELECT label_key, date_value FROM ' . self::TABLE . ' WHERE subscriber_id = ? ORDER BY label_key',
            [$subscriberId]
        );
    }

    /**
     * The record holds exactly these dates afterwards; a date that stays as it is keeps its row. Each
     * statement names its row by the whole unique key, not by a range of the record.
     *
     * @param array<string, string> $days label key => day (Y-m-d)
     * @return bool whether a row changed
     * @throws \LogicException inside a unit of work already marked rollback-only (DOCTRINE-TX-008)
     */
    public function replace(int $subscriberId, array $days): bool
    {
        $this->assertWritable();
        $stored = $this->of($subscriberId);
        $gone   = array_keys(array_diff_key($stored, $days));
        $new    = array_diff_assoc($days, $stored);
        try {
            foreach ($gone as $label) {
                $this->connection()->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE subscriber_id = ? AND label_key = ?', [$subscriberId, $label]);
            }
            foreach ($new as $label => $day) {
                $this->connection()->executeStatement(
                    'INSERT INTO ' . self::TABLE . ' (subscriber_id, label_key, date_value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE date_value = VALUES(date_value)',
                    [$subscriberId, $label, $day]
                );
            }
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }

        return $gone !== [] || $new !== [];
    }

    /**
     * Every date of a deleted record goes.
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
            throw new \LogicException('Marketing record dates: refused to write — the unit of work is already marked rollback-only (DOCTRINE-TX-008). Nothing was written.');
        }
    }
}
