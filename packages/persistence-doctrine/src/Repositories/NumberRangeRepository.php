<?php

namespace Z77\Persistence\Doctrine\Repositories;

use Z77\Persistence\Doctrine\Entities\NumberRange,
    Z77\Persistence\Doctrine\Repository\DoctrineRepository
;

/**
 * Gapless numbering under a row lock (ADR-039 decisions 10 and 15) — the
 * convention repository of `NumberRange`, obtained like any other:
 *
 *   $uem->getTransaction(Invoice::class)->run(function () use ($uem) {
 *       $number = $uem->getRepository(NumberRange::class)->next('invoice');   // FIRST
 *       …
 *   });
 *
 * `next()` is a driver-specific method outside `RepositoryInterface` — SQL on
 * the driver's own connection, the documented deviation of decision 8:
 *
 *   1. `INSERT … ON DUPLICATE KEY UPDATE` creates the row on the first draw
 *      and takes an EXCLUSIVE lock on an existing one. Insert-first, because a
 *      `SELECT … FOR UPDATE` that finds no row leaves a gap lock, and two
 *      transactions that then both insert deadlock; and ON DUPLICATE KEY
 *      UPDATE rather than INSERT IGNORE, because the latter takes only a
 *      SHARED lock on the duplicate — two holders that both want the
 *      exclusive lock next would deadlock as well.
 *   2. `SELECT … FOR UPDATE` reads the last number under the lock — a locking
 *      read sees the latest COMMITTED value, not the snapshot.
 *   3. `UPDATE` writes the next one.
 *
 * The lock lives until the caller's transaction ends, which is why the
 * method refuses to run outside one: released early, the number would be
 * handed out twice. A rolled-back unit of work releases the lock with the
 * old value — the number was never consumed, the next caller gets it. So the
 * sequence is gapless under concurrency AND on rollback, at the price of
 * serialising every writer of one range for the length of its transaction:
 * draw the number FIRST and keep the unit of work short (decision 10, lock
 * order — `NumberRange` is always locked first, so two use cases never hold
 * their locks in opposite order; several ranges in one unit of work are
 * drawn in a fixed order, sorted by name).
 *
 * One case is NOT deadlock-free, verified against MariaDB 10.6 (DOCTRINE-NR-003):
 * the very first draw of a NEW range under contention. While the creating
 * transaction holds its fresh row, waiters queue in the INSERT's duplicate
 * check; if the creator then ROLLS BACK, the row vanishes and the waiters
 * race to insert it — all but one get a deadlock (1213). Gaplessness holds
 * (nothing was consumed), the losers see the driver's exception and the
 * unit of work is marked rollback-only. An existing row never deadlocks
 * here. Hence a range is CREATED ahead of concurrent use with `create()` —
 * for the ledger at the opening of a fiscal year (P2, module-financial) —
 * which inserts the row without consuming a number. Its counterpart
 * `dropUnused()` removes a range that never handed out a number (the ledger:
 * a wrongly opened, still empty fiscal year is deleted).
 *
 * Any failure of one of the statements — a deadlock, a lock wait timeout —
 * marks the open unit of work rollback-only before the exception leaves:
 * even a caller that swallows it cannot commit half a unit of work. And once
 * the unit of work is rollback-only — whatever failed in it — `next()`,
 * `lock()`, `raiseTo()`, `create()` and `dropUnused()` refuse before any statement (DOCTRINE-TX-008):
 * after a swallowed deadlock MariaDB 11.4 runs the next statement in
 * autocommit, and a number drawn there would be committed at once.
 *
 * The number is a bare integer starting at 1. Prefixes, year segments or
 * zero padding belong to the DOCUMENT (a column there, if stored at all),
 * never to `number_range`.
 */
class NumberRangeRepository extends DoctrineRepository
{
    /**
     * The next number of the range, consumed only if the caller commits.
     *
     * Doctrine-only (ADR-039 decision 8): SQL on the driver's connection,
     * inside the caller's open transaction.
     *
     * @throws \InvalidArgumentException for an empty, padded or over-long name
     * @throws \LogicException           outside an open transaction, or inside
     *                                   one already marked rollback-only
     */
    public function next(string $range): int
    {
        $this->assertName($range);

        $connection = $this->connection();
        if (!$connection->isTransactionActive()) {
            throw new \LogicException(
                "NumberRange '{$range}': a number can only be drawn inside an open transaction — the row lock "
                . 'holds until commit and is what keeps the sequence gapless. Run the unit of work through '
                . 'UnifiedEntityManager::getTransaction() (ADR-039 decision 10) and draw the number first.'
            );
        }
        $this->refuseWhenRollbackOnly($range, 'draw a number');

        $table = NumberRange::TABLE;
        try {
            $connection->executeStatement(
                "INSERT INTO {$table} (name, last_number) VALUES (?, 0) ON DUPLICATE KEY UPDATE last_number = last_number",
                [$range]
            );
            $last = $connection->fetchOne("SELECT last_number FROM {$table} WHERE name = ? FOR UPDATE", [$range]);
            if ($last === false) {
                throw new \RuntimeException("NumberRange '{$range}': row vanished between insert and lock.");
            }

            $next = (int)$last + 1;
            $connection->executeStatement("UPDATE {$table} SET last_number = ? WHERE name = ?", [$next, $range]);
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }

        return $next;
    }

    /**
     * Takes the EXCLUSIVE row lock of the range WITHOUT drawing a number —
     * the SQL of {@see next()} without the increment. For a unit of work that
     * must queue behind every writer of the range before it reads anything,
     * and may or may not draw from it afterwards (financial's VAT return:
     * `vat-return` serialises every return writer, the journal range of the
     * year serialises the return against every posting of that year). A later
     * `next()` of the same range in the same unit of work finds the lock held
     * and does not wait. Insert-first like `next()`: a missing row is created
     * at 0 (no number consumed), so the creation case of DOCTRINE-NR-003
     * applies to a range locked for the first time under contention.
     *
     * Doctrine-only (ADR-039 decision 8): SQL on the driver's connection,
     * inside the caller's open transaction — a locking read, it does not start
     * the REPEATABLE READ snapshot of the unit of work.
     *
     * @throws \InvalidArgumentException for an empty, padded or over-long name
     * @throws \LogicException           outside an open transaction, or inside
     *                                   one already marked rollback-only
     */
    public function lock(string $range): void
    {
        $this->assertName($range);

        $connection = $this->connection();
        if (!$connection->isTransactionActive()) {
            throw new \LogicException(
                "NumberRange '{$range}': a range can only be locked inside an open transaction — the row lock "
                . 'holds until commit. Run the unit of work through UnifiedEntityManager::getTransaction().'
            );
        }
        $this->refuseWhenRollbackOnly($range, 'lock the range');

        $table = NumberRange::TABLE;
        try {
            $connection->executeStatement(
                "INSERT INTO {$table} (name, last_number) VALUES (?, 0) ON DUPLICATE KEY UPDATE last_number = last_number",
                [$range]
            );
            if ($connection->fetchOne("SELECT last_number FROM {$table} WHERE name = ? FOR UPDATE", [$range]) === false) {
                throw new \RuntimeException("NumberRange '{$range}': row vanished between insert and lock.");
            }
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }
    }

    /**
     * Raises the range so its next `next()` returns at least `$atLeast + 1` —
     * for numbers ASSIGNED from outside the range (debtor's import of legacy
     * customer numbers, `DebtorProfileService::adopt()`): the import raises
     * the range to the number it assigns, in the same unit of work and BEFORE
     * the row carrying the number is written, so a later draw can never hand
     * out that number again — even after an aborted import.
     *
     * Never lowers: `last_number` becomes the larger of the two (GREATEST, the
     * migration precedent `Version20261006100000`); a second call with the same
     * or a lower value changes nothing (idempotent). Returns the counter after
     * the call — the number the range last handed out or was raised to.
     *
     * The lock semantics of {@see next()}: insert-first (a missing row is
     * created, DOCTRINE-NR-003 applies to its first raise under contention),
     * then the EXCLUSIVE row lock with `SELECT … FOR UPDATE`, held until the
     * caller's transaction ends — so a raise and a draw of the same range
     * serialise and cannot deadlock against each other; take it FIRST in the
     * unit of work (lock order: `NumberRange` first). Refused outside an open
     * transaction and inside one already marked rollback-only, like `next()`.
     *
     * Doctrine-only (ADR-039 decision 8): SQL on the driver's connection.
     *
     * @return int the counter (`last_number`) after the call
     * @throws \InvalidArgumentException for an empty, padded or over-long name, or a negative $atLeast
     * @throws \LogicException           outside an open transaction, or inside
     *                                   one already marked rollback-only
     */
    public function raiseTo(string $range, int $atLeast): int
    {
        $this->assertName($range);
        if ($atLeast < 0) {
            throw new \InvalidArgumentException("NumberRange '{$range}': cannot raise to a negative number, got {$atLeast}.");
        }

        $connection = $this->connection();
        if (!$connection->isTransactionActive()) {
            throw new \LogicException(
                "NumberRange '{$range}': a range can only be raised inside an open transaction — the row lock "
                . 'holds until commit, together with the row that carries the assigned number. Run the unit of work '
                . 'through UnifiedEntityManager::getTransaction() (ADR-039 decision 10) and raise the range first.'
            );
        }
        $this->refuseWhenRollbackOnly($range, 'raise the range');

        $table = NumberRange::TABLE;
        try {
            $connection->executeStatement(
                "INSERT INTO {$table} (name, last_number) VALUES (?, 0) ON DUPLICATE KEY UPDATE last_number = last_number",
                [$range]
            );
            $last = $connection->fetchOne("SELECT last_number FROM {$table} WHERE name = ? FOR UPDATE", [$range]);
            if ($last === false) {
                throw new \RuntimeException("NumberRange '{$range}': row vanished between insert and lock.");
            }

            $last = (int) $last;
            if ($atLeast > $last) {
                $connection->executeStatement("UPDATE {$table} SET last_number = ? WHERE name = ?", [$atLeast, $range]);
                $last = $atLeast;
            }
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }

        return $last;
    }

    /**
     * Creates the range if it does not exist yet — idempotent, consumes no
     * number (the first `next()` still returns 1). The explicit creation step
     * against DOCTRINE-NR-003: a range created and COMMITTED before anyone
     * draws from it never takes the new-row path under contention. Called by
     * the module that owns the range when the range becomes valid (the ledger:
     * at the opening of a fiscal year), not before every draw.
     *
     * Works inside or outside an open transaction. Outside, the row is
     * committed at once; inside, it is committed (or rolled back) with the
     * caller's unit of work — and until then an existing row stays locked,
     * exactly as after `next()`. `ON DUPLICATE KEY UPDATE` rather than
     * `INSERT IGNORE` for the reason given in the class docblock: an exclusive
     * lock, so a later `next()` in the same unit of work does not have to
     * upgrade a shared one.
     *
     * Answers whether the row was NEW: `true` = inserted at 0, `false` = the
     * range already existed (left untouched, its `last_number` unchanged). A
     * caller for whom an existing range means a conflict — the ledger opening
     * a fiscal year whose range is left over — refuses on `false` instead of
     * silently continuing an old sequence. Read from the affected rows of the
     * statement: MariaDB reports 1 for an insert and 0 for a duplicate whose
     * update changed nothing (the connection does not set `FOUND_ROWS`).
     *
     * Doctrine-only (ADR-039 decision 8): SQL on the driver's connection.
     *
     * @return bool true = the range was created now, false = it existed already
     * @throws \InvalidArgumentException for an empty, padded or over-long name
     * @throws \LogicException           inside a unit of work already marked rollback-only
     */
    public function create(string $range): bool
    {
        $this->assertName($range);
        $this->refuseWhenRollbackOnly($range, 'create the range');

        $table = NumberRange::TABLE;
        try {
            $affected = $this->connection()->executeStatement(
                "INSERT INTO {$table} (name, last_number) VALUES (?, 0) ON DUPLICATE KEY UPDATE last_number = last_number",
                [$range]
            );
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }

        return (int) $affected === 1;
    }

    /**
     * Removes the range, but only while it has never handed out a number
     * (`last_number = 0`) — the counterpart of {@see create()} for a range
     * that became valid by mistake. Called by the module that OWNS the range
     * (the ledger: deleting a wrongly opened, still empty fiscal year), never
     * to reset a sequence: a range that has drawn a number is left untouched,
     * because every number it handed out is referenced or documented as a gap.
     *
     * Refused outside an open transaction, like {@see next()}: the row is
     * read with `SELECT … FOR UPDATE` and deleted under that lock, and the
     * lock must hold until the caller's commit — a `next()` waiting on it then
     * sees either the untouched row (the caller rolled back) or no row. Take
     * it FIRST in the unit of work (lock order: `NumberRange` first).
     *
     * Doctrine-only (ADR-039 decision 8): SQL on the driver's connection.
     *
     * @return bool true = the range does not exist any more (deleted now, or
     *              there was no row); false = it has drawn a number and was kept
     * @throws \InvalidArgumentException for an empty, padded or over-long name
     * @throws \LogicException           outside an open transaction, or inside
     *                                   one already marked rollback-only
     */
    public function dropUnused(string $range): bool
    {
        $this->assertName($range);

        $connection = $this->connection();
        if (!$connection->isTransactionActive()) {
            throw new \LogicException(
                "NumberRange '{$range}': a range can only be dropped inside an open transaction — the row lock "
                . 'must hold until commit. Run the unit of work through UnifiedEntityManager::getTransaction().'
            );
        }
        $this->refuseWhenRollbackOnly($range, 'drop the range');

        $table = NumberRange::TABLE;
        try {
            $last = $connection->fetchOne("SELECT last_number FROM {$table} WHERE name = ? FOR UPDATE", [$range]);
            if ($last === false) {
                return true;
            }
            if ((int) $last !== 0) {
                return false;
            }
            $connection->executeStatement("DELETE FROM {$table} WHERE name = ? AND last_number = 0", [$range]);
        } catch (\Throwable $e) {
            $this->markTransactionRollbackOnly();
            throw $e;
        }

        return true;
    }

    /**
     * Refuses a write once the open unit of work is marked rollback-only (a
     * failure inside it was swallowed) — before any statement. The unit of
     * work rolls back anyway, so nothing is lost; what is prevented is a
     * statement that escapes it: after a deadlock the server has rolled the
     * transaction back already while DBAL still reports it open, and MariaDB
     * 11.4 runs the next statement in AUTOCOMMIT — a drawn number would be
     * committed at once and become a gap (DOCTRINE-TX-008; 10.6 opened a new
     * transaction instead, which the port then rolled back).
     *
     * @throws \LogicException when the unit of work is rollback-only
     */
    private function refuseWhenRollbackOnly(string $range, string $action): void
    {
        if ($this->isTransactionRollbackOnly()) {
            throw new \LogicException(
                "NumberRange '{$range}': refused to {$action} — the unit of work is already marked rollback-only "
                . '(a failure inside it was caught and swallowed), and after a deadlock the statement could be '
                . 'committed outside it (DOCTRINE-TX-008). Nothing was written. Let the first exception propagate '
                . '(ADR-039 decision 10).'
            );
        }
    }

    private function assertName(string $range): void
    {
        if ($range === '' || $range !== trim($range) || strlen($range) > NumberRange::NAME_LENGTH) {
            throw new \InvalidArgumentException(
                "Number range name must be 1-" . NumberRange::NAME_LENGTH . " bytes without surrounding whitespace, got "
                . var_export($range, true) . '.'
            );
        }
    }
}
