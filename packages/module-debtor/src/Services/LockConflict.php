<?php

namespace Z77\Module\Debtor\Services;

use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\RetryableException;

/**
 * Tells a lock conflict of the database (deadlock 1213, lock wait timeout
 * 1205, {@see NOWAIT} 3572) apart from any other failure, so a screen answers
 * it with a German «try again» instead of a 500 (review 2026-10-13 H4).
 *
 * The lock order of the module (debtor.md «Lock order») keeps two of its
 * own writes from deadlocking each other; a conflict can still come from a
 * lock wait that runs out or from a writer outside the module. Nothing was
 * written then — the unit of work rolled back whole — so repeating the
 * action is safe. There is no automatic retry (ADR-039 decision 10).
 *
 * The exception is searched along `getPrevious()`: a deadlock inside
 * Doctrine's `flush()` surfaces as DBAL's «SAVEPOINT … does not exist» with
 * the `DeadlockException` further down the chain (DOCTRINE-TX-005).
 */
final class LockConflict
{
    public const MESSAGE = 'Jemand anderes hat gleichzeitig an denselben Belegen gearbeitet — nichts gespeichert. Bitte die Seite neu laden und nochmals versuchen.';

    /**
     * MySQL 8 answers a row lock refused at once (`FOR UPDATE NOWAIT`) with its own error,
     * ER_LOCK_NOWAIT; MariaDB with 1205. DBAL 4 maps only the latter to a `RetryableException`, so
     * the driver's number is read here.
     */
    private const NOWAIT = 3572;

    public static function is(\Throwable $e): bool
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof RetryableException || ($cause instanceof DriverException && $cause->getCode() === self::NOWAIT)) {
                return true;
            }
        }

        return false;
    }
}
