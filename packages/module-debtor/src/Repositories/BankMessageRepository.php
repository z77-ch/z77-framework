<?php

namespace Z77\Module\Debtor\Repositories;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Z77\Module\Debtor\Entities\BankMessage;
use Z77\Module\Debtor\Entities\TransactionState;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see BankMessage} — the dedup lookup of the
 * import and the list of the screen. Doctrine-only (ADR-039 decision 8).
 */
class BankMessageRepository extends DoctrineRepository
{
    /** The message under the bank's id, or null — `uniq_bank_message_id` makes it one row. */
    public function findByMessageId(string $messageId): ?BankMessage
    {
        return $this->findOneBy(['messageId' => $messageId]);
    }

    /**
     * Every message with its transactions counted per state — one pass over `bank_transaction`; a
     * message without a transaction counts 0 everywhere.
     */
    private const COUNTED_SQL = 'FROM bank_message m LEFT JOIN ('
        . "SELECT message_id, SUM(state = 'unmatched') AS unmatched, SUM(state = 'matched') AS matched, SUM(state = 'booked') AS booked, SUM(state = 'ignored') AS ignored"
        . ' FROM bank_transaction GROUP BY message_id) c ON c.message_id = m.id';

    /**
     * One page of the list «Zahlungseingänge»: the messages of the view matching every criterion of
     * $search, in its order. The search runs in the database; every value is bound, the ORDER BY
     * comes from a fixed map. Doctrine-only (SQL + DQL).
     *
     * @return list<BankMessage>
     */
    public function search(BankMessageSearch $search, int $offset, int $limit): array
    {
        [$where, $params, $types] = self::searchWhere($search);
        $dir    = $search->descending ? 'DESC' : 'ASC';
        $newest = 'm.imported_at DESC, m.id DESC';
        $order  = match ($search->sort) {
            'message'   => "m.message_id {$dir}, {$newest}",
            'file'      => "m.file_name {$dir}, {$newest}",
            'created'   => "m.created_on {$dir}, {$newest}",
            'account'   => "m.payment_target_code {$dir}, {$newest}",
            'unmatched' => "COALESCE(c.unmatched, 0) {$dir}, {$newest}",
            'matched'   => "COALESCE(c.matched, 0) {$dir}, {$newest}",
            'booked'    => "COALESCE(c.booked, 0) {$dir}, {$newest}",
            'ignored'   => "COALESCE(c.ignored, 0) {$dir}, {$newest}",
            default     => "m.imported_at {$dir}, m.id {$dir}",
        };
        $ids = array_map('intval', $this->connection()->fetchFirstColumn(
            'SELECT m.id ' . self::COUNTED_SQL . "{$where} ORDER BY {$order} LIMIT ? OFFSET ?",
            array_merge($params, [max(1, $limit), max(0, $offset)]),
            array_merge($types, [ParameterType::INTEGER, ParameterType::INTEGER])
        ));
        if ($ids === []) {
            return [];
        }
        $byId = [];
        foreach ($this->em()->createQueryBuilder()->select('m')->from(BankMessage::class, 'm')->where('m.id IN (:ids)')->setParameter('ids', $ids)->getQuery()->getResult() as $message) {
            $byId[$message->getId()] = $message;
        }

        return array_values(array_filter(array_map(static fn(int $id) => $byId[$id] ?? null, $ids)));
    }

    /** How many messages match $search — the list's pager and badge. Doctrine-only (SQL). */
    public function countSearch(BankMessageSearch $search): int
    {
        [$where, $params, $types] = self::searchWhere($search);

        return (int) $this->connection()->fetchOne('SELECT COUNT(*) ' . self::COUNTED_SQL . $where, $params, $types);
    }

    /** @return array{0: string, 1: list<mixed>, 2: list<ParameterType>} the WHERE of a search, its values and their types */
    private static function searchWhere(BankMessageSearch $search): array
    {
        $open   = 'COALESCE(c.unmatched, 0) + COALESCE(c.matched, 0)';
        $where  = [$open . ($search->view === BankMessageSearch::VIEW_DONE ? ' = 0' : ' > 0')];
        $params = $types = [];
        $add    = static function (string $sql, mixed $value, ParameterType $type = ParameterType::STRING) use (&$where, &$params, &$types): void {
            $where[]  = $sql;
            $params[] = $value;
            $types[]  = $type;
        };
        $like = static fn(string $text): string => '%' . addcslashes($text, '\\%_') . '%';
        foreach (['m.imported_at' => [$search->importedFrom, $search->importedTo], 'm.created_on' => [$search->createdFrom, $search->createdTo]] as $column => [$from, $to]) {
            if ($from !== null) {
                $add("{$column} >= ?", $from);
            }
            if ($to !== null) {
                $add("{$column} < DATE_ADD(?, INTERVAL 1 DAY)", $to);   // a moment, not a day: the whole last day counts
            }
        }
        foreach (['m.message_id' => $search->message, 'm.file_name' => $search->file, 'm.payment_target_code' => $search->account] as $column => $text) {
            if ($text !== null) {
                $add("{$column} LIKE ?", $like($text));
            }
        }
        foreach (TransactionState::cases() as $state) {
            if (isset($search->counts[$state->value])) {
                $add("COALESCE(c.{$state->value}, 0) = ?", $search->counts[$state->value], ParameterType::INTEGER);
            }
        }

        return [' WHERE ' . implode(' AND ', $where), $params, $types];
    }

    /**
     * How many transactions each of $messageIds has per state, read in ONE query without loading
     * them. Every id answers, every state counted. Doctrine-only (SQL).
     *
     * @param list<int> $messageIds
     * @return array<int, array<string, int>> message id → state value → count
     */
    public function stateCounts(array $messageIds): array
    {
        $none   = array_fill_keys(array_map(static fn(TransactionState $s) => $s->value, TransactionState::cases()), 0);
        $counts = array_fill_keys($messageIds, $none);
        if ($messageIds === []) {
            return $counts;
        }
        foreach ($this->connection()->fetchAllAssociative('SELECT message_id, state, COUNT(*) AS n FROM bank_transaction WHERE message_id IN (?) GROUP BY message_id, state', [$messageIds], [ArrayParameterType::INTEGER]) as $row) {
            $counts[(int) $row['message_id']][(string) $row['state']] = (int) $row['n'];
        }

        return $counts;
    }

    /**
     * Locks the message row EXCLUSIVELY (`SELECT id … FOR UPDATE`) until the
     * caller commits and answers whether it exists — the FIRST lock of every
     * write on a message's transactions (book, assign, ignore), so two of
     * them serialise and the second re-reads what the first committed
     * (review 2026-10-13 H4: a double «Verbuchen» must not book twice). A
     * locking read takes no read view. Inside an open unit of work only.
     * Doctrine-only (SQL).
     *
     * @throws \LogicException outside an open unit of work
     */
    public function lockRow(int $id): bool
    {
        if (!$this->connection()->isTransactionActive()) {
            throw new \LogicException('lockRow() needs an open unit of work — the row lock holds until commit');
        }

        return $this->connection()->fetchOne('SELECT id FROM bank_message WHERE id = ? FOR UPDATE', [$id]) !== false;
    }
}
