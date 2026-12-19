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
        if ($cap === []) {
            return false;
        }
        $since  = $now->modify('-' . max(array_keys($cap)) . ' seconds');
        $queued = array_map(
            static fn(string $at): int => (new \DateTimeImmutable($at))->getTimestamp(),
            $this->connection()->fetchFirstColumn(
                'SELECT queued_at FROM signup_mail WHERE email = ? AND handover_key = ? AND queued_at > ?',
                [$email, $handOverKey, $since->format(self::DATETIME)]
            )
        );
        foreach ($cap as $seconds => $mails) {
            $from = $now->getTimestamp() - $seconds;
            if (count(array_filter($queued, static fn(int $at): bool => $at > $from)) >= $mails) {
                return true;
            }
        }

        return false;
    }

    /** How many confirmation mails this request has had — the next one is number + 1 in its outbox source. */
    public function countOf(int $requestId): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM signup_mail WHERE request_id = ?', [$requestId]);
    }
}
