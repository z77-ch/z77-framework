<?php

namespace Z77\Module\Newsletter\SignUp\Repositories;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest;
use Z77\Module\Newsletter\SignUp\Jobs\SignUpRetentionJob;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see SignUpRequest}. Its deviations are the statements on the DBAL connection
 * where two requests can meet — each checks its own condition again, so a click, a release or a second
 * submit in between makes it a no-op:
 *
 *   - stage 3 (the request service): the named lock per address, the identical-submit look-up, the
 *     mail note of a new request, the resend's claim of a request that is still open;
 *   - stages 4–5 add the click, the release, the result, a repeat and emptying the payload;
 *   - stage 7 (retention): {@see deleteOverdue()} — the job and the sweep of a new request.
 *
 * Doctrine-only.
 */
class SignUpRequestRepository extends DoctrineRepository
{
    private const DATETIME = 'Y-m-d H:i:s';

    /**
     * The lock per target address (build plan S6): `z77-signup-` + MD5 of the schema and the address, a
     * lock of the database server held by this connection — 43 characters, under MariaDB's 64. Two submits
     * of one address at once must not both see «no mail yet» or «no identical request yet».
     */
    private const LOCK_NAME = "CONCAT('z77-signup-', MD5(CONCAT(DATABASE(), '|', ?)))";

    /** How long a submit waits for another one of the same address — then it goes on without the lock. */
    private const LOCK_SECONDS = 5;

    /**
     * Waits for another submit (or resend) of the same address.
     *
     * @param string $email trimmed and lower-cased
     * @return bool false: not free within {@see LOCK_SECONDS}; the caller goes on — the lock only narrows
     *              the window in which two submits both count «no mail yet», it guards no row
     */
    public function lockAddress(string $email): bool
    {
        return (int) $this->connection()->fetchOne(
            'SELECT GET_LOCK(' . self::LOCK_NAME . ', ?)',
            [$email, self::LOCK_SECONDS],
            [ParameterType::STRING, ParameterType::INTEGER]
        ) === 1;
    }

    /** Never throws: the lock ends with the connection anyway, and the work it guarded is done. */
    public function unlockAddress(string $email): void
    {
        try {
            $this->connection()->fetchOne('SELECT RELEASE_LOCK(' . self::LOCK_NAME . ')', [$email]);
        } catch (\Throwable) {
        }
    }

    /** Whether an IDENTICAL submit is still open: same `payload_hash`, `pending`, the link not expired (decision 2). */
    public function hasOpenIdentical(string $payloadHash, \DateTimeImmutable $now): bool
    {
        return $this->connection()->fetchOne(
            'SELECT 1 FROM signup_request WHERE payload_hash = ? AND state = ? AND expires_at > ? LIMIT 1',
            [$payloadHash, SignUpRequest::STATE_PENDING, $now->format(self::DATETIME)]
        ) !== false;
    }

    /**
     * Why the confirmation mail of a request did not go out ('' = it was queued). One statement on the
     * request's own row, in the caller's unit of work; only while it is `pending` — a request someone
     * confirmed in between keeps what it says.
     *
     * @return bool whether the row was changed (MariaDB counts changed rows: the same note again is false)
     */
    public function noteMail(int $id, string $note, \DateTimeImmutable $now): bool
    {
        return $this->connection()->executeStatement(
            'UPDATE signup_request SET mail_note = ?, updated_at = ? WHERE id = ? AND state = ?',
            [$note, $now->format(self::DATETIME), $id, SignUpRequest::STATE_PENDING]
        ) > 0;
    }

    /**
     * The resend's claim (owner Q6): the request is `pending` and its link not expired — then its mail note
     * is cleared («a mail is on its way»). The row is locked (`FOR UPDATE`) until the caller's unit of work
     * ends, so a click of the same moment waits for it. A locking read and not the UPDATE's count: MariaDB
     * counts CHANGED rows, and a row whose note is already '' in the same second would read as «not open».
     * Must run inside a unit of work.
     *
     * @return bool true: the request is open and claimed; false: gone, confirmed or expired
     */
    public function claimResend(int $id, \DateTimeImmutable $now): bool
    {
        $open = $this->connection()->fetchOne(
            'SELECT id FROM signup_request WHERE id = ? AND state = ? AND expires_at > ? FOR UPDATE',
            [$id, SignUpRequest::STATE_PENDING, $now->format(self::DATETIME)]
        ) !== false;
        if ($open) {
            $this->connection()->executeStatement(
                "UPDATE signup_request SET mail_note = '', updated_at = ? WHERE id = ?",
                [$now->format(self::DATETIME), $id]
            );
        }

        return $open;
    }

    /**
     * The row as the database has it NOW — a copy in memory is stale after a conditional statement, and one
     * deleted in between (a discard, the cleanup) is null, not the copy the entity manager still holds.
     */
    public function fresh(int $id): ?SignUpRequest
    {
        if ($this->connection()->fetchOne('SELECT 1 FROM signup_request WHERE id = ?', [$id]) === false) {
            $held = $this->em()->getUnitOfWork()->tryGetById($id, SignUpRequest::class);
            if ($held instanceof SignUpRequest) {
                $this->em()->detach($held);
            }

            return null;
        }
        $request = $this->find($id);
        if ($request instanceof SignUpRequest) {
            $this->em()->refresh($request);
        }

        return $request instanceof SignUpRequest ? $request : null;
    }

    // ── retention (decision 19) ──────────────────────────────────────────

    /**
     * Which requests are overdue, per state — the states missing here (`failed`, an interrupted
     * `confirmed`) are never deleted by the cleanup. Every `?` is «now».
     *
     *   - `pending`: {@see SignUpRetentionJob::PENDING_DAYS} days after the submit;
     *   - `handed_over` (done or refused): {@see SignUpRetentionJob::PROOF_MONTHS} months after the
     *     confirmation. Without a confirmation time no end is known: such a row stays (NULL is never <=).
     *     `created_at` adds nothing to the rule — nobody confirms before the submit —, it lets the
     *     look-up use the index (state, created_at) instead of reading every proof row.
     *
     * The database subtracts the months: it stops at the end of a shorter month (29.2. → 28.2.), where
     * PHP's `-12 months` runs on to the 1.3. and would delete a proof one day early.
     */
    private const OVERDUE = [
        SignUpRequest::STATE_PENDING     => 'r.created_at <= DATE_SUB(CAST(? AS DATETIME), INTERVAL ' . SignUpRetentionJob::PENDING_DAYS . ' DAY)',
        SignUpRequest::STATE_HANDED_OVER => 'r.confirmed_at <= DATE_SUB(CAST(? AS DATETIME), INTERVAL ' . SignUpRetentionJob::PROOF_MONTHS . ' MONTH)'
            . ' AND r.created_at <= DATE_SUB(CAST(? AS DATETIME), INTERVAL ' . SignUpRetentionJob::PROOF_MONTHS . ' MONTH)',
    ];

    /**
     * Deletes up to $limit overdue requests for good, each with its `signup_mail` rows — the job
     * `signup-retention` and the sweep of a new request. Per state ONE DELETE over both tables that asks the
     * whole condition again: a request the operator released in between stays, with its mail rows.
     *
     * @return int overdue requests taken on (fewer than $limit = none is left); one released in between counts
     */
    public function deleteOverdue(\DateTimeImmutable $now, int $limit): int
    {
        $taken = 0;
        foreach (self::OVERDUE as $state => $overdue) {
            if ($taken >= $limit) {
                break;
            }
            $condition = 'r.state = ? AND ' . $overdue;
            $params    = [$state, ...array_fill(0, substr_count($overdue, '?'), $now->format(self::DATETIME))];
            $types     = array_fill(0, count($params), ParameterType::STRING);
            $ids       = array_map('intval', $this->connection()->fetchFirstColumn(
                'SELECT r.id FROM signup_request r WHERE ' . $condition . ' ORDER BY r.created_at, r.id LIMIT ?',
                [...$params, $limit - $taken],
                [...$types, ParameterType::INTEGER]
            ));
            if ($ids === []) {
                continue;
            }
            if ($this->isTransactionRollbackOnly()) {
                throw new \LogicException(
                    'Sign-up requests: refused to delete — the unit of work is already marked rollback-only (DOCTRINE-TX-008). Nothing was written.'
                );
            }
            try {
                $this->connection()->executeStatement(
                    'DELETE r, m FROM signup_request r LEFT JOIN signup_mail m ON m.request_id = r.id WHERE r.id IN (?) AND ' . $condition,
                    [$ids, ...$params],
                    [ArrayParameterType::INTEGER, ...$types]
                );
            } catch (\Throwable $e) {
                $this->markTransactionRollbackOnly();
                throw $e;
            }
            $taken += count($ids);
        }

        return $taken;
    }
}
