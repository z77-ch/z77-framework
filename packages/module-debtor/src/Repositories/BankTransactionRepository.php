<?php

namespace Z77\Module\Debtor\Repositories;

use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\Query;
use Z77\Module\Debtor\Entities\BankTransaction;
use Z77\Module\Debtor\Entities\TransactionState;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see \Z77\Module\Debtor\Entities\BankTransaction}
 * — the reading the close check needs, and the fresh re-reads of the
 * writes after their message lock. Doctrine-only (SQL and DQL, ADR-039
 * decision 8).
 */
class BankTransactionRepository extends DoctrineRepository
{
    /**
     * The transactions of message $messageId in position order, RE-READ
     * from the database even when the EntityManager already holds them
     * (`HINT_REFRESH`): what the booking judges after it locked the message
     * — a copy loaded before the lock (the screen's, the pre-read of the
     * booking) would show the state before a concurrent booking or
     * assignment. Doctrine-only (DQL).
     *
     * @return list<BankTransaction>
     */
    public function freshOfMessage(int $messageId): array
    {
        return $this->em()->createQueryBuilder()
            ->select('t')
            ->from(BankTransaction::class, 't')
            ->where('t.message = :message')
            ->setParameter('message', $messageId)
            ->orderBy('t.position', 'ASC')
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    /** One transaction RE-READ (`HINT_REFRESH`), or null — {@see freshOfMessage()} for one row. Doctrine-only (DQL). */
    public function fresh(int $id): ?BankTransaction
    {
        return $this->em()->createQueryBuilder()
            ->select('t')
            ->from(BankTransaction::class, 't')
            ->where('t.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
    }

    /**
     * One page of a message's transactions ({@see BankTransactionSearch}), in its order, with their
     * invoice, suggestion and payment loaded along. The search runs in the database; every value is
     * bound, the ORDER BY comes from a fixed map. Reading only — the booking takes
     * {@see freshOfMessage()}. Doctrine-only (SQL + DQL).
     *
     * @return list<BankTransaction>
     */
    public function search(BankTransactionSearch $search, int $offset, int $limit): array
    {
        [$where, $params, $types] = self::searchWhere($search);
        $dir   = $search->descending ? 'DESC' : 'ASC';
        $order = match ($search->sort) {
            'date'      => "t.value_date {$dir}, t.position",
            'amount'    => "t.amount {$dir}, t.position",
            'payer'     => "t.debtor_name {$dir}, t.debtor_city {$dir}, t.position",
            'invoice'   => "i.number IS NULL, i.number {$dir}, t.position",   // without an invoice: last either way
            // the order of the work: open, matched, booked, set aside
            'state'     => "FIELD(t.state, 'unmatched', 'matched', 'booked', 'ignored') {$dir}, t.position",
            default     => "t.position {$dir}",
        };
        $ids = array_map('intval', $this->connection()->fetchFirstColumn(
            'SELECT t.id ' . self::SEARCH_SQL . "{$where} ORDER BY {$order} LIMIT ? OFFSET ?",
            array_merge($params, [max(1, $limit), max(0, $offset)]),
            array_merge($types, [ParameterType::INTEGER, ParameterType::INTEGER])
        ));
        if ($ids === []) {
            return [];
        }
        $rows = $this->em()->createQueryBuilder()
            ->select('t', 'i', 's', 'p')
            ->from(BankTransaction::class, 't')
            ->leftJoin('t.invoice', 'i')
            ->leftJoin('t.suggestedInvoice', 's')
            ->leftJoin('t.payment', 'p')
            ->where('t.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();
        $byId = [];
        foreach ($rows as $transaction) {
            $byId[$transaction->getId()] = $transaction;
        }

        return array_values(array_filter(array_map(static fn(int $id) => $byId[$id] ?? null, $ids)));
    }

    /** How many transactions match $search — the list's pager and badge. Doctrine-only (SQL). */
    public function countSearch(BankTransactionSearch $search): int
    {
        [$where, $params, $types] = self::searchWhere($search);

        return (int) $this->connection()->fetchOne('SELECT COUNT(*) ' . self::SEARCH_SQL . $where, $params, $types);
    }

    private const SEARCH_SQL = 'FROM bank_transaction t LEFT JOIN invoice i ON i.id = t.invoice_id';

    /** @return array{0: string, 1: list<mixed>, 2: list<ParameterType>} the WHERE of a search, its values and their types */
    private static function searchWhere(BankTransactionSearch $search): array
    {
        $where  = ['t.message_id = ?'];
        $params = [$search->messageId];
        $types  = [ParameterType::INTEGER];
        $add    = static function (string $sql, mixed ...$values) use (&$where, &$params, &$types): void {
            $where[] = $sql;
            foreach ($values as $value) {
                $params[] = $value;
                $types[]  = is_int($value) ? ParameterType::INTEGER : ParameterType::STRING;
            }
        };
        $like = static fn(string $text): string => '%' . addcslashes($text, '\\%_') . '%';
        if ($search->state !== null) {
            $add('t.state = ?', $search->state->value);
        }
        if ($search->position !== null) {
            $add('t.position = ?', $search->position);
        }
        if ($search->dateFrom !== null) {
            $add('t.value_date >= ?', $search->dateFrom);
        }
        if ($search->dateTo !== null) {
            $add('t.value_date <= ?', $search->dateTo);
        }
        if ($search->amount !== null) {
            $add('t.amount = ?', $search->amount);
        }
        if ($search->payer !== null) {
            // The cell «Zahler · Referenz» as it is written; a reference is printed in groups of five and
            // stored without spaces — typed either way it is found.
            $add("(CONCAT(t.debtor_name, ', ', t.debtor_city) LIKE ? OR t.reference LIKE ? OR t.remittance LIKE ?)",
                $like($search->payer), $like((string) preg_replace('/\s+/u', '', $search->payer)), $like($search->payer));
        }
        if ($search->invoice !== null) {
            $add("(i.number LIKE ? OR CONCAT(i.addr_first_name, ' ', i.addr_name) LIKE ?)", $like($search->invoice), $like($search->invoice));
        }

        return [' WHERE ' . implode(' AND ', $where), $params, $types];
    }

    /**
     * The transactions still `matched` or `unmatched` with a value date in
     * [$from, $to]: the first $limit rows (oldest first) and the total —
     * `Close/UnbookedTransactionsCheck`.
     *
     * @return array{rows: list<array<string, mixed>>, count: int}
     */
    public function unbookedBetween(\DateTimeImmutable $from, \DateTimeImmutable $to, int $limit): array
    {
        $states = [TransactionState::Unmatched->value, TransactionState::Matched->value];
        $params = [$from->format('Y-m-d'), $to->format('Y-m-d'), ...$states];
        $rows   = $this->connection()->fetchAllAssociative(
            'SELECT t.id, t.value_date, t.amount, t.currency, m.message_id AS message_ref FROM bank_transaction t JOIN bank_message m ON m.id = t.message_id'
            . ' WHERE t.value_date BETWEEN ? AND ? AND t.state IN (?, ?) ORDER BY t.value_date, t.id LIMIT ' . max(1, $limit),
            $params
        );
        $count = (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM bank_transaction t WHERE t.value_date BETWEEN ? AND ? AND t.state IN (?, ?)',
            $params
        );

        return ['rows' => $rows, 'count' => $count];
    }

    // ── the bank's entries (ADR-061 stage C3, `Services\BankEntryLinkService`) ──

    /** Keys per `IN (…)` — far below the driver's placeholder limit. */
    private const CHUNK = 500;

    /**
     * Per ENTRY reference: how many transactions carry it, their sum, their currency (`mixed`
     * when they differ), the messages they came in and the debtors' names — what the camt.053
     * collective credit of that reference must agree with. Doctrine-only (SQL).
     *
     * @param list<string> $entryRefs
     * @return array<string, array{count: int, amount: string, currency: string, mixed: bool, messages: list<int>, names: string, day: string}>
     */
    public function entryTotals(array $entryRefs): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique(array_filter($entryRefs, static fn($r) => is_string($r) && $r !== ''))), self::CHUNK) as $chunk) {
            $rows = $this->connection()->fetchAllAssociative(
                'SELECT entry_ref, COUNT(*) AS n, SUM(amount) AS total, MIN(currency) AS c1, MAX(currency) AS c2, GROUP_CONCAT(DISTINCT message_id) AS messages,'
                . " GROUP_CONCAT(DISTINCT debtor_name ORDER BY position SEPARATOR ' · ') AS names, MIN(COALESCE(booking_date, value_date)) AS day"
                . ' FROM bank_transaction WHERE entry_ref IN (?) GROUP BY entry_ref',
                [$chunk],
                [\Doctrine\DBAL\ArrayParameterType::STRING]
            );
            foreach ($rows as $row) {
                $out[(string) $row['entry_ref']] = self::totals($row);
            }
        }

        return $out;
    }

    /**
     * The distinct ENTRY references of the transactions booked (else valued) on or after $since,
     * newest first — what a pass compares with the free camt.053 movements. Doctrine-only (SQL).
     *
     * @return list<string>
     */
    public function entryRefsSince(\DateTimeImmutable $since, int $limit): array
    {
        return array_map('strval', $this->connection()->fetchFirstColumn(
            'SELECT entry_ref FROM bank_transaction WHERE entry_ref IS NOT NULL AND COALESCE(booking_date, value_date) >= ?'
            . ' GROUP BY entry_ref ORDER BY MAX(COALESCE(booking_date, value_date)) DESC LIMIT ' . max(1, $limit),
            [$since->format('Y-m-d')]
        ));
    }

    /**
     * For each of $paymentIds that came from a bank transaction: the transaction's ENTRY reference
     * (null when it has none), its message and its day (booked, else valued) — what
     * `DebtorBankEntryOwner` builds the bank link's owner key from (ADR-061 stage C4). A payment
     * entered by hand is absent. Doctrine-only (SQL).
     *
     * @param list<int> $paymentIds
     * @return array<int, array{entryRef: ?string, message: int, day: string}> payment id → its bank transaction
     */
    public function bankKeysOfPayments(array $paymentIds): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique(array_map('intval', $paymentIds))), 500) as $chunk) {
            $rows = $this->connection()->fetchAllAssociative(
                'SELECT payment_id, entry_ref, message_id, COALESCE(booking_date, value_date) AS day FROM bank_transaction WHERE payment_id IN (?) ORDER BY id',
                [$chunk],
                [\Doctrine\DBAL\ArrayParameterType::INTEGER]
            );
            foreach ($rows as $row) {
                $out[(int) $row['payment_id']] ??= ['entryRef' => $row['entry_ref'] === null || $row['entry_ref'] === '' ? null : (string) $row['entry_ref'], 'message' => (int) $row['message_id'], 'day' => (string) $row['day']];
            }
        }

        return $out;
    }

    /**
     * The SAME credit in a message already imported — the bank's transaction reference, the amount,
     * the currency and the value date all equal (BANK-IMPORT-DUP-001): a bank that delivers one
     * credit again under a NEW message id (`MsgId`, the first dedup key) — a partial payment would
     * otherwise be booked twice, the invoice still being open. Reference, amount and day together, so
     * a reference that is no bank key («NOTPROVIDED» as `EndToEndId`) does not catch a different
     * credit alone. Null when none. The oldest hit — the message the office finds first.
     * Doctrine-only (SQL).
     *
     * @return array{message: string, importedAt: string, state: string}|null the earlier message's id
     *         (`MsgId`), when it was imported (`Y-m-d H:i:s`), the earlier transaction's state
     */
    public function earlierDelivery(string $txRef, string $amount, string $currency, \DateTimeImmutable $valueDate): ?array
    {
        $row = $this->connection()->fetchAssociative(
            'SELECT m.message_id, m.imported_at, t.state FROM bank_transaction t JOIN bank_message m ON m.id = t.message_id'
            . ' WHERE t.tx_ref = ? AND t.amount = ? AND t.currency = ? AND t.value_date = ? ORDER BY t.id LIMIT 1',
            [$txRef, $amount, $currency, $valueDate->format('Y-m-d')]
        );

        return $row === false ? null : ['message' => (string) $row['message_id'], 'importedAt' => (string) $row['imported_at'], 'state' => (string) $row['state']];
    }

    /**
     * The same credit (reference, amount, currency, value date — the key of {@see earlierDelivery()})
     * ALREADY BOOKED by another transaction than $excludeId, in any message (BANK-IMPORT-DUP-002):
     * the booking's own guard, so a duplicate the office assigned by hand is not booked a second
     * time. Read inside the booking's unit of work, after its locks. Doctrine-only (SQL).
     *
     * @return string|null the booked twin's message id (`MsgId`), or null when none
     */
    public function bookedTwin(string $txRef, string $amount, string $currency, \DateTimeImmutable $valueDate, int $excludeId): ?string
    {
        $message = $this->connection()->fetchOne(
            'SELECT m.message_id FROM bank_transaction t JOIN bank_message m ON m.id = t.message_id'
            . ' WHERE t.tx_ref = ? AND t.amount = ? AND t.currency = ? AND t.value_date = ? AND t.state = ? AND t.id <> ? ORDER BY t.id LIMIT 1',
            [$txRef, $amount, $currency, $valueDate->format('Y-m-d'), TransactionState::Booked->value, $excludeId]
        );

        return $message === false ? null : (string) $message;
    }

    /** @return list<string> the distinct ENTRY references of message $messageId. Doctrine-only (SQL). */
    public function entryRefsOfMessage(int $messageId): array
    {
        return array_map('strval', $this->connection()->fetchFirstColumn(
            'SELECT DISTINCT entry_ref FROM bank_transaction WHERE message_id = ? AND entry_ref IS NOT NULL',
            [$messageId]
        ));
    }

    /**
     * The transactions WITHOUT an entry reference (imported before 2026-11-17, or an entry the
     * bank sent without one), grouped per message and booking day (else value day) — the
     * fallback of the link, a proposal at most. $since limits the day; newest first.
     * Doctrine-only (SQL).
     *
     * @return list<array{message: int, count: int, amount: string, currency: string, mixed: bool, names: string, day: string}>
     */
    public function dayGroups(?\DateTimeImmutable $since, int $limit, ?int $messageId = null, ?string $day = null): array
    {
        $where  = ['entry_ref IS NULL'];
        $params = [];
        if ($since !== null) {
            $where[]  = 'COALESCE(booking_date, value_date) >= ?';
            $params[] = $since->format('Y-m-d');
        }
        if ($messageId !== null) {
            $where[]  = 'message_id = ?';
            $params[] = $messageId;
        }
        if ($day !== null) {
            $where[]  = 'COALESCE(booking_date, value_date) = ?';
            $params[] = $day;
        }
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT message_id, COALESCE(booking_date, value_date) AS day, COUNT(*) AS n, SUM(amount) AS total, MIN(currency) AS c1, MAX(currency) AS c2,'
            . " GROUP_CONCAT(DISTINCT debtor_name ORDER BY position SEPARATOR ' · ') AS names"
            . ' FROM bank_transaction WHERE ' . implode(' AND ', $where)
            . ' GROUP BY message_id, COALESCE(booking_date, value_date) ORDER BY day DESC, message_id DESC LIMIT ' . max(1, $limit),
            $params
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = ['message' => (int) $row['message_id']] + self::totals($row);
        }

        return $out;
    }

    /** @return array{count: int, amount: string, currency: string, mixed: bool, messages: list<int>, names: string, day: string} */
    private static function totals(array $row): array
    {
        return [
            'count'    => (int) $row['n'],
            'amount'   => (string) $row['total'],
            'currency' => (string) $row['c1'],
            'mixed'    => (string) $row['c1'] !== (string) $row['c2'],
            'messages' => array_values(array_map('intval', array_filter(explode(',', (string) ($row['messages'] ?? $row['message_id'] ?? ''))))),
            'names'    => mb_substr((string) $row['names'], 0, 120),
            'day'      => substr((string) $row['day'], 0, 10),
        ];
    }

    /**
     * How many transactions are still `matched` or `unmatched` — received, not
     * booked, whatever their date: the dashboard's «Zahlungseingänge nicht
     * verbucht» (`Dashboard\DebtorDashboard`, ADR-052). One COUNT over the index
     * `idx_bank_transaction_state_date`. Doctrine-only (SQL).
     */
    public function countUnbooked(): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM bank_transaction WHERE state IN (?, ?)',
            [TransactionState::Unmatched->value, TransactionState::Matched->value]
        );
    }
}
