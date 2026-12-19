<?php

namespace Z77\Module\Newsletter\SignUp;

use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest as SignUpRequestRow;

/**
 * The FOUR statuses the operator sees (owner 2026-12-18, build plan §5 answer 3), read from what is stored:
 *
 *   - `waiting` «wartet» — the link is valid and not clicked; also a request whose confirmation is being
 *     carried out at this moment (`confirmed`, younger than {@see STALE_MINUTES});
 *   - `unconfirmed` «nicht bestätigt» — `pending`, the link's validity over;
 *   - `error` «Fehler» — `failed`, or `confirmed` for longer than {@see STALE_MINUTES}: the process died. For
 *     the operator both mean the same: try again;
 *   - `done` «erledigt» — `handed_over`, whether signed up or refused on purpose.
 *
 * The one place of the rule: {@see of()} for a row, {@see condition()} for the list's and the dashboard's SQL.
 */
final class SignUpStatus
{
    public const WAITING     = 'waiting';
    public const UNCONFIRMED = 'unconfirmed';
    public const ERROR       = 'error';
    public const DONE        = 'done';

    /** The statuses of a request that is not done. */
    public const OPEN = [self::WAITING, self::UNCONFIRMED, self::ERROR];

    /** A confirmation without a result after this many minutes was broken off — it may be repeated (build plan §2.1). */
    public const STALE_MINUTES = 10;

    private const DATETIME = 'Y-m-d H:i:s';

    public static function of(SignUpRequestRow $row, \DateTimeImmutable $now): string
    {
        return match ($row->getState()) {
            SignUpRequestRow::STATE_HANDED_OVER => self::DONE,
            SignUpRequestRow::STATE_FAILED      => self::ERROR,
            SignUpRequestRow::STATE_CONFIRMED   => $row->getUpdatedAt() <= self::staleBefore($now) ? self::ERROR : self::WAITING,
            default                             => $row->getExpiresAt() > $now ? self::WAITING : self::UNCONFIRMED,
        };
    }

    /**
     * The same rule as a condition on `signup_request`, in brackets.
     *
     * @return array{0: string, 1: list<string>} the SQL and its values
     */
    public static function condition(string $status, \DateTimeImmutable $now): array
    {
        $at    = $now->format(self::DATETIME);
        $stale = self::staleBefore($now)->format(self::DATETIME);

        return match ($status) {
            self::WAITING     => ['((state = ? AND expires_at > ?) OR (state = ? AND updated_at > ?))', [SignUpRequestRow::STATE_PENDING, $at, SignUpRequestRow::STATE_CONFIRMED, $stale]],
            self::UNCONFIRMED => ['(state = ? AND expires_at <= ?)', [SignUpRequestRow::STATE_PENDING, $at]],
            self::ERROR       => ['(state = ? OR (state = ? AND updated_at <= ?))', [SignUpRequestRow::STATE_FAILED, SignUpRequestRow::STATE_CONFIRMED, $stale]],
            self::DONE        => ['(state = ?)', [SignUpRequestRow::STATE_HANDED_OVER]],
            default           => throw new \InvalidArgumentException("Unknown sign-up status '{$status}'"),
        };
    }

    private static function staleBefore(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->modify('-' . self::STALE_MINUTES . ' minutes');
    }
}
