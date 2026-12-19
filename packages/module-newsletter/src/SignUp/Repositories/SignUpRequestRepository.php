<?php

namespace Z77\Module\Newsletter\SignUp\Repositories;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\Query;
use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest;
use Z77\Module\Newsletter\SignUp\Jobs\SignUpRetentionJob;
use Z77\Module\Newsletter\SignUp\SignUpStatus;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see SignUpRequest}. Its deviations are the statements on the DBAL connection
 * where two requests can meet — each checks its own condition again, so a click, a release or a second
 * submit in between makes it a no-op:
 *
 *   - stage 3 (the request service): the named lock per address, the look-up of an identical open request
 *     and the renewal of its link, the mail note of a new request, the resend's claim of an open one;
 *   - stage 4 (the confirmation): the click ({@see claimClick()}) and the two ends of a hand-over run —
 *     {@see finish()} (the result, the payload emptied) and {@see fail()};
 *   - stage 5 (the operator's list): the claims of a release and a repeat — both end with the same
 *     `finish()` / `fail()` —, the discard, and the list's search;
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

    /**
     * The open request an IDENTICAL submit belongs to (decision 2): same `payload_hash`, `pending`, the link not
     * expired; the newest. Not a locking read — a `FOR UPDATE` over the hash would lock the gap beside it
     * and stop the sign-ups of strangers; {@see lockOpen()} takes the row by its id.
     */
    public function openIdentical(string $payloadHash, \DateTimeImmutable $now): ?int
    {
        $id = $this->connection()->fetchOne(
            'SELECT id FROM signup_request WHERE payload_hash = ? AND state = ? AND expires_at > ? ORDER BY id DESC LIMIT 1',
            [$payloadHash, SignUpRequest::STATE_PENDING, $now->format(self::DATETIME)]
        );

        return $id === false ? null : (int) $id;
    }

    /**
     * Locks a request that is `pending` with a valid link (`FOR UPDATE`) until the caller's unit of work ends:
     * a click or a release of the same moment waits for it. Must run inside a unit of work.
     *
     * @return bool false: gone, confirmed or expired — nothing is locked for the caller's purpose
     */
    public function lockOpen(int $id, \DateTimeImmutable $now): bool
    {
        return $this->connection()->fetchOne(
            'SELECT id FROM signup_request WHERE id = ? AND state = ? AND expires_at > ? FOR UPDATE',
            [$id, SignUpRequest::STATE_PENDING, $now->format(self::DATETIME)]
        ) !== false;
    }

    /**
     * The link of an open request is valid until $until and a mail is on its way (the note is cleared) — the
     * identical submit that got its mail again (decision 2, addendum 2026-12-19). The caller holds the row
     * ({@see lockOpen()}) in the same unit of work.
     */
    public function renewLink(int $id, \DateTimeImmutable $until, \DateTimeImmutable $now): void
    {
        $this->connection()->executeStatement(
            "UPDATE signup_request SET expires_at = ?, mail_note = '', updated_at = ? WHERE id = ?",
            [$until->format(self::DATETIME), $now->format(self::DATETIME), $id]
        );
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
     * is cleared («a mail is on its way»). {@see lockOpen()} and not the UPDATE's count: MariaDB
     * counts CHANGED rows, and a row whose note is already '' in the same second would read as «not open».
     * Must run inside a unit of work.
     *
     * @return bool true: the request is open and claimed; false: gone, confirmed or expired
     */
    public function claimResend(int $id, \DateTimeImmutable $now): bool
    {
        $open = $this->lockOpen($id, $now);
        if ($open) {
            $this->connection()->executeStatement(
                "UPDATE signup_request SET mail_note = '', updated_at = ? WHERE id = ?",
                [$now->format(self::DATETIME), $id]
            );
        }

        return $open;
    }

    /**
     * The CLICK (ADR-064 decision 3): `pending` → `confirmed` by the person, only while the link is valid.
     * One conditional statement — of two POSTs of one link exactly one gets true and owns the hand-over; the
     * row lock lets the other wait and find the request no longer pending. Call it OUTSIDE a unit of work:
     * the click must be committed before the hand-over runs (decision 18).
     *
     * `attempts` rises with every claim of a hand-over run (here the first); its number names the run in
     * {@see finish()} and {@see fail()}.
     *
     * @param string $actor the row's `actor` for a click
     * @return bool true: this call recorded the click; false: gone, expired, or confirmed before
     */
    public function claimClick(int $id, string $actor, \DateTimeImmutable $now): bool
    {
        return $this->connection()->executeStatement(
            'UPDATE signup_request SET state = ?, confirmed_at = ?, confirmed_by = ?, actor = ?, attempts = attempts + 1, updated_at = ?'
            . ' WHERE id = ? AND state = ? AND expires_at > ?',
            [
                SignUpRequest::STATE_CONFIRMED, $now->format(self::DATETIME), SignUpRequest::CONFIRMED_BY_PERSON, $actor, $now->format(self::DATETIME),
                $id, SignUpRequest::STATE_PENDING, $now->format(self::DATETIME),
            ]
        ) > 0;
    }

    /**
     * The operator's RELEASE (stage 5): `pending` → `confirmed` by the operator with the origin he typed — a
     * link that expired too (decision 8). As {@see claimClick()}: one conditional statement outside a unit
     * of work; of a click and a release at once exactly one gets true.
     *
     * @return bool true: this call recorded the release; false: gone, or confirmed before
     */
    public function claimRelease(int $id, string $origin, string $actor, \DateTimeImmutable $now): bool
    {
        return $this->connection()->executeStatement(
            'UPDATE signup_request SET state = ?, confirmed_at = ?, confirmed_by = ?, release_origin = ?, actor = ?, attempts = attempts + 1, updated_at = ?'
            . ' WHERE id = ? AND state = ?',
            [
                SignUpRequest::STATE_CONFIRMED, $now->format(self::DATETIME), SignUpRequest::CONFIRMED_BY_OPERATOR, $origin, $actor, $now->format(self::DATETIME),
                $id, SignUpRequest::STATE_PENDING,
            ]
        ) > 0;
    }

    /**
     * The REPEAT's claim (stage 5): a request with the status {@see SignUpStatus::ERROR} → `confirmed` for a new
     * run. Who confirmed, when and from where stays. Outside a unit of work; of two operators at once exactly
     * one gets true — the other finds the request `confirmed` this moment.
     *
     * @return bool false: gone, done, not confirmed at all, or a run is under way
     */
    public function claimRepeat(int $id, \DateTimeImmutable $now): bool
    {
        [$error, $params] = SignUpStatus::condition(SignUpStatus::ERROR, $now);

        return $this->connection()->executeStatement(
            "UPDATE signup_request SET state = ?, error = '', attempts = attempts + 1, updated_at = ? WHERE id = ? AND {$error}",
            [SignUpRequest::STATE_CONFIRMED, $now->format(self::DATETIME), $id, ...$params]
        ) > 0;
    }

    /**
     * The DISCARD (stage 5): deletes a request with the status {@see SignUpStatus::ERROR}. Its mail rows are the
     * caller's, in the same unit of work. A slow run that ends later finds no row and rolls back.
     *
     * @return bool false: gone, or no longer an error
     */
    public function discard(int $id, \DateTimeImmutable $now): bool
    {
        [$error, $params] = SignUpStatus::condition(SignUpStatus::ERROR, $now);

        return $this->connection()->executeStatement("DELETE FROM signup_request WHERE id = ? AND {$error}", [$id, ...$params]) > 0;
    }

    /**
     * A page of the operator's list: the requests of the search with the number of their confirmation mails.
     *
     * @return list<array{request: SignUpRequest, mails: int}>
     */
    public function search(SignUpSearch $search, \DateTimeImmutable $now, int $offset, int $limit): array
    {
        [$where, $params] = self::searchWhere($search, $now);
        $dir   = $search->descending ? 'DESC' : 'ASC';
        $order = match ($search->sort) {
            'email'     => "email {$dir}, id {$dir}",
            'confirmed' => "confirmed_at {$dir}, id {$dir}",
            default     => "created_at {$dir}, id {$dir}",
        };
        $mails = $this->connection()->fetchAllKeyValue(
            'SELECT id, (SELECT COUNT(*) FROM signup_mail m WHERE m.request_id = signup_request.id)'
            . " FROM signup_request WHERE {$where} ORDER BY {$order} LIMIT ? OFFSET ?",
            [...$params, max(1, $limit), max(0, $offset)],
            [...array_fill(0, count($params), ParameterType::STRING), ParameterType::INTEGER, ParameterType::INTEGER]
        );
        if ($mails === []) {
            return [];
        }
        // HINT_REFRESH: a copy in memory is stale after a conditional statement ({@see fresh()}).
        $byId = [];
        foreach ($this->em()->createQuery('SELECT r FROM ' . SignUpRequest::class . ' r WHERE r.id IN (:ids)')
            ->setParameter('ids', array_keys($mails))->setHint(Query::HINT_REFRESH, true)->getResult() as $request) {
            $byId[(int) $request->getId()] = $request;
        }
        $rows = [];
        foreach ($mails as $id => $count) {
            if (isset($byId[$id])) {
                $rows[] = ['request' => $byId[$id], 'mails' => (int) $count];
            }
        }

        return $rows;
    }

    /** How many requests match — the pager and the badge. */
    public function countSearch(SignUpSearch $search, \DateTimeImmutable $now): int
    {
        [$where, $params] = self::searchWhere($search, $now);

        return (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM signup_request WHERE {$where}", $params);
    }

    /** How many requests have the status {@see SignUpStatus::ERROR} — the dashboard's row (owner 2026-12-18: every one). */
    public function countErrors(\DateTimeImmutable $now): int
    {
        return $this->countSearch(new SignUpSearch(status: SignUpStatus::ERROR), $now);
    }

    /** @return array{0: string, 1: list<string>} the condition and its values */
    private static function searchWhere(SignUpSearch $search, \DateTimeImmutable $now): array
    {
        if ($search->status !== null) {
            [$sql, $params] = SignUpStatus::condition($search->status, $now);
        } else {
            [$sql, $params] = ['state ' . ($search->done ? '=' : '<>') . ' ?', [SignUpRequest::STATE_HANDED_OVER]];
        }
        if ($search->email !== null && $search->email !== '') {
            $sql     .= ' AND email LIKE ?';
            $params[] = '%' . addcslashes($search->email, '%_\\') . '%';
        }
        if ($search->handOverKey !== null) {
            $sql     .= ' AND handover_key = ?';
            $params[] = $search->handOverKey;
        }

        return [$sql, $params];
    }

    /**
     * The hand-over answered (done or refused, plan S4): `confirmed` → `handed_over` with its result, the
     * payload emptied (decision 19), an earlier run's error cleared. Belongs into the unit of work of the
     * hand-over, so that its writes and this row commit together.
     *
     * @param int    $attempt the run's number ({@see SignUpRequest::getAttempts()} after the claim)
     * @param string $result  {@see SignUpRequest::RESULT_DONE} | {@see SignUpRequest::RESULT_REFUSED}
     * @return bool false: the request is gone or another run claimed it meanwhile — the caller must roll back
     */
    public function finish(int $id, int $attempt, string $result, string $text, \DateTimeImmutable $now): bool
    {
        return $this->connection()->executeStatement(
            "UPDATE signup_request SET state = ?, result = ?, result_text = ?, payload = '', error = '', updated_at = ? WHERE id = ? AND state = ? AND attempts = ?",
            [SignUpRequest::STATE_HANDED_OVER, $result, $text, $now->format(self::DATETIME), $id, SignUpRequest::STATE_CONFIRMED, $attempt]
        ) > 0;
    }

    /**
     * The hand-over failed: `confirmed` → `failed` with the error for the operator. The click and the payload
     * stay, so it can be repeated (decision 18).
     *
     * @param int $attempt as {@see finish()}
     * @return bool false: the request is gone or another run claimed it meanwhile — its state is that run's
     */
    public function fail(int $id, int $attempt, string $error, \DateTimeImmutable $now): bool
    {
        return $this->connection()->executeStatement(
            'UPDATE signup_request SET state = ?, error = ?, updated_at = ? WHERE id = ? AND state = ? AND attempts = ?',
            [SignUpRequest::STATE_FAILED, mb_substr(mb_scrub($error, 'UTF-8'), 0, SignUpRequest::ERROR_LENGTH), $now->format(self::DATETIME), $id, SignUpRequest::STATE_CONFIRMED, $attempt]
        ) > 0;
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
     *   - `pending`: {@see SignUpRetentionJob::PENDING_DAYS} days after the submit, but never while its link
     *     is valid — the same sign-up sent again renews the link ({@see renewLink()});
     *   - `handed_over` (done or refused): {@see SignUpRetentionJob::PROOF_MONTHS} months after the
     *     confirmation. Without a confirmation time no end is known: such a row stays (NULL is never <=).
     *     `created_at` adds nothing to the rule — nobody confirms before the submit —, it lets the
     *     look-up use the index (state, created_at) instead of reading every proof row.
     *
     * The database subtracts the months: it stops at the end of a shorter month (29.2. → 28.2.), where
     * PHP's `-12 months` runs on to the 1.3. and would delete a proof one day early.
     */
    private const OVERDUE = [
        SignUpRequest::STATE_PENDING     => 'r.created_at <= DATE_SUB(CAST(? AS DATETIME), INTERVAL ' . SignUpRetentionJob::PENDING_DAYS . ' DAY)'
            . ' AND r.expires_at <= ?',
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
