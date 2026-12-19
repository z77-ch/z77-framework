<?php

namespace Z77\Module\Newsletter\SignUp\Repositories;

use Z77\Module\Newsletter\SignUp\Entities\SignUpMail;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see SignUpMail}. Its deviation: the count of confirmation mails per target
 * address and hand-over in a window — the cap of ADR-064 decision 14 (build plan S5) — and the number of
 * mails of one request (the outbox source `signup:<id>/<n>`). Read on the DBAL connection; the caller
 * holds the address's lock ({@see SignUpRequestRepository::lockAddress()}). Doctrine-only.
 */
class SignUpMailRepository extends DoctrineRepository
{
    private const DATETIME = 'Y-m-d H:i:s';

    /**
     * Whether one more mail to this address for this hand-over would pass any window of its cap: a window
     * of N seconds counts the mails queued in the last N seconds (a mail exactly N seconds old no longer
     * counts). Counted across requests, sessions and resends.
     *
     * @param string          $email trimmed and lower-cased
     * @param array<int, int> $cap   window in seconds => most mails in it ({@see \Z77\Module\Newsletter\SignUp\SignUpHandOver::mailCap()})
     */
    public function capReached(string $email, string $handOverKey, array $cap, \DateTimeImmutable $now): bool
    {
        return $this->reachedCap($email, $handOverKey, $cap, $now) !== null;
    }

    /**
     * The same with what the operator is told: the window that holds back longest, the mails counted in it and
     * when the next one may go.
     *
     * @param array<int, int> $cap as {@see capReached()}
     * @return array{seconds: int, mails: int, free: \DateTimeImmutable}|null null = one more mail may go now
     */
    public function reachedCap(string $email, string $handOverKey, array $cap, \DateTimeImmutable $now): ?array
    {
        if ($cap === []) {
            return null;
        }
        $since  = $now->modify('-' . max(array_keys($cap)) . ' seconds');
        $queued = array_map(
            static fn(string $at): int => (new \DateTimeImmutable($at))->getTimestamp(),
            $this->connection()->fetchFirstColumn(
                'SELECT queued_at FROM signup_mail WHERE email = ? AND handover_key = ? AND queued_at > ? ORDER BY queued_at DESC',
                [$email, $handOverKey, $since->format(self::DATETIME)]
            )
        );
        $reached = null;
        foreach ($cap as $seconds => $mails) {
            $from    = $now->getTimestamp() - $seconds;
            $counted = array_values(array_filter($queued, static fn(int $at): bool => $at > $from));
            if (count($counted) < $mails) {
                continue;
            }
            $free = $now->setTimestamp($counted[$mails - 1] + $seconds);   // newest first: with this one out of the window, fewer than $mails are left
            if ($reached === null || $free > $reached['free']) {
                $reached = ['seconds' => $seconds, 'mails' => count($counted), 'free' => $free];
            }
        }

        return $reached;
    }

    /** How many confirmation mails this request has had — the next one is number + 1 in its outbox source. */
    public function countOf(int $requestId): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM signup_mail WHERE request_id = ?', [$requestId]);
    }

    /**
     * When each confirmation mail of a request was queued, oldest first — the n-th is the outbox source
     * `signup:<id>/<n>` (the window's «Verlauf», stage 5).
     *
     * @return list<\DateTimeImmutable>
     */
    public function timesOf(int $requestId): array
    {
        return array_map(
            static fn(string $at): \DateTimeImmutable => new \DateTimeImmutable($at),
            $this->connection()->fetchFirstColumn('SELECT queued_at FROM signup_mail WHERE request_id = ? ORDER BY id', [$requestId])
        );
    }

    /** Deletes the mail rows of a discarded request — in the caller's unit of work. */
    public function removeOf(int $requestId): void
    {
        $this->connection()->executeStatement('DELETE FROM signup_mail WHERE request_id = ?', [$requestId]);
    }
}
