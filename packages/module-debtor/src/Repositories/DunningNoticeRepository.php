<?php

namespace Z77\Module\Debtor\Repositories;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Z77\Module\Debtor\Entities\DunningNotice;
use Z77\Module\Debtor\Entities\DunningRun;
use Z77\Module\Debtor\Entities\Invoice;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;
use Z77\Shared\Money\Money;

/**
 * Convention repository for {@see DunningNotice} — the history per invoice
 * and the current level of every dunned invoice in ONE query (the due list
 * walks all open invoices). Doctrine-only (ADR-039 decision 8).
 */
class DunningNoticeRepository extends DoctrineRepository
{
    /**
     * The notices of $invoice with their runs, oldest first — the invoice
     * detail's «Mahnungen» rows.
     *
     * @return list<DunningNotice>
     */
    public function forInvoice(Invoice $invoice): array
    {
        return $this->em()->createQueryBuilder()
            ->select('n', 'r', 'f')
            ->from(DunningNotice::class, 'n')
            ->join('n.run', 'r')
            ->leftJoin('n.feeInvoice', 'f')
            ->where('n.invoice = :invoice')
            ->setParameter('invoice', $invoice)
            ->orderBy('r.runDate', 'ASC')
            ->addOrderBy('n.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * The highest level number reached and the date of the LAST notice
     * (its run's date) per invoice, for every invoice that was ever dunned
     * — or for $invoiceIds only: invoice id → `level`, `date`. One query
     * for the due list (DEBTOR-OPEN-001: never one call per row). The run
     * calls it after it locked the invoice rows: every writer of a notice
     * holds the invoice row, so a read after the locks sees them all.
     * Doctrine-only (SQL).
     *
     * @param list<int>|null $invoiceIds
     * @return array<int, array{level: int, date: \DateTimeImmutable}>
     */
    public function lastNoticePerInvoice(?array $invoiceIds = null): array
    {
        if ($invoiceIds === []) {
            return [];
        }
        $sql    = 'SELECT n.invoice_id, MAX(n.level_number) AS level, MAX(r.run_date) AS last_date FROM dunning_notice n JOIN dunning_run r ON r.id = n.run_id';
        $params = [];
        $types  = [];
        if ($invoiceIds !== null) {
            $sql     .= ' WHERE n.invoice_id IN (?)';
            $params[] = array_values(array_map('intval', $invoiceIds));
            $types[]  = ArrayParameterType::INTEGER;
        }
        $last = [];
        foreach ($this->connection()->fetchAllAssociative($sql . ' GROUP BY n.invoice_id', $params, $types) as $row) {
            $last[(int) $row['invoice_id']] = ['level' => (int) $row['level'], 'date' => new \DateTimeImmutable((string) $row['last_date'])];
        }

        return $last;
    }

    /** The notice date of the latest run, or null before the first — the earliest date a new run may carry (owner 2026-10-13). Doctrine-only (SQL). */
    public function latestRunDate(): ?\DateTimeImmutable
    {
        $date = $this->connection()->fetchOne('SELECT MAX(run_date) FROM dunning_run');

        return $date === false || $date === null ? null : new \DateTimeImmutable((string) $date);
    }

    /**
     * The runs, newest first, with their notices, invoices and fee documents
     * fetch-joined — the history on the dunning screen.
     *
     * @return list<DunningRun>
     */
    public function runsNewestFirst(int $limit): array
    {
        $runs = $this->em()->createQueryBuilder()
            ->select('r')
            ->from(DunningRun::class, 'r')
            ->orderBy('r.runDate', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
        if ($runs !== []) {
            // One query for every notice of the page (the collections are then initialized).
            $this->em()->createQueryBuilder()
                ->select('n', 'i', 'f')
                ->from(DunningNotice::class, 'n')
                ->join('n.invoice', 'i')
                ->leftJoin('n.feeInvoice', 'f')
                ->where('n.run IN (:runs)')
                ->setParameter('runs', $runs)
                ->getQuery()
                ->getResult();
        }

        return $runs;
    }

    // ── one row per dunned invoice (owner 2026-12-09, the tabs «Gemahnt» / «Erledigt») ──────────

    /**
     * Every invoice that carries a notice, with its LATEST notice (the highest id — runs are never
     * backdated, so it is also the latest date and the highest level), what is open today on the
     * invoice and on the fee documents of all its notices, how and when it was settled and its
     * profile's dunning flags. Aggregates joined per invoice — never one call per row
     * (DEBTOR-OPEN-001). The literals are code constants (`InvoiceKind`, `InvoiceState`,
     * `AllocationKind` values), no input. `1000-01-01` stands for «no date» inside GREATEST().
     */
    private const DUNNED_SQL =
        'SELECT i.id, i.number, i.due_date, i.currency, i.addr_name, i.addr_first_name, i.addr_email,'
        . ' i.gross_total - COALESCE(pa.total, 0) - COALESCE(cn.total, 0) AS open_amount,'
        . ' COALESCE(fee.open, 0) AS fee_open, COALESCE(fee.gross, 0) AS fee_gross,'
        . ' ln.id AS notice_id, ln.level_number, ln.level_code, ln.fee_invoice_id, lf.number AS fee_number,'
        . ' r.id AS run_id, r.run_date, r.created_by AS run_by, r.created_at AS run_at,'
        . " NULLIF(GREATEST(COALESCE(pa.last_on, '1000-01-01'), COALESCE(cn.last_on, '1000-01-01'), COALESCE(fee.paid_on, '1000-01-01'), COALESCE(fee.credited_on, '1000-01-01')), '1000-01-01') AS settled_on,"
        . " CASE WHEN COALESCE(pa.loss, 0) > 0 THEN 'written-off' WHEN COALESCE(pa.total, 0) = 0 AND COALESCE(cn.total, 0) > 0 THEN 'credited' ELSE 'paid' END AS settlement,"
        . ' COALESCE(d.active, 1) AS profile_active, COALESCE(d.dunning_block, 0) AS dunning_block'
        . ' FROM invoice i'
        . ' JOIN (SELECT invoice_id, MAX(id) AS notice_id FROM dunning_notice GROUP BY invoice_id) lnx ON lnx.invoice_id = i.id'
        . ' JOIN dunning_notice ln ON ln.id = lnx.notice_id'
        . ' JOIN dunning_run r ON r.id = ln.run_id'
        . ' LEFT JOIN invoice lf ON lf.id = ln.fee_invoice_id'
        . ' LEFT JOIN debtor_profile d ON d.contact_id = i.contact_id'
        . " LEFT JOIN (SELECT a.invoice_id, SUM(a.amount) AS total, SUM(CASE WHEN a.kind = 'loss' THEN a.amount ELSE 0 END) AS loss, MAX(p.payment_date) AS last_on"
        . '   FROM payment_allocation a JOIN payment p ON p.id = a.payment_id GROUP BY a.invoice_id) pa ON pa.invoice_id = i.id'
        . " LEFT JOIN (SELECT credit_note_of_id, SUM(gross_total) AS total, MAX(invoice_date) AS last_on FROM invoice WHERE kind = 'credit-note' AND state = 'final' GROUP BY credit_note_of_id) cn ON cn.credit_note_of_id = i.id"
        . ' LEFT JOIN (SELECT n.invoice_id, SUM(f.gross_total) AS gross, SUM(f.gross_total - COALESCE(fa.total, 0) - COALESCE(fc.total, 0)) AS open, MAX(fa.last_on) AS paid_on, MAX(fc.last_on) AS credited_on'
        . "   FROM dunning_notice n JOIN invoice f ON f.id = n.fee_invoice_id AND f.state = 'final'"
        . '   LEFT JOIN (SELECT a.invoice_id, SUM(a.amount) AS total, MAX(p.payment_date) AS last_on FROM payment_allocation a JOIN payment p ON p.id = a.payment_id GROUP BY a.invoice_id) fa ON fa.invoice_id = f.id'
        . "   LEFT JOIN (SELECT credit_note_of_id, SUM(gross_total) AS total, MAX(invoice_date) AS last_on FROM invoice WHERE kind = 'credit-note' AND state = 'final' GROUP BY credit_note_of_id) fc ON fc.credit_note_of_id = f.id"
        . '   GROUP BY n.invoice_id) fee ON fee.invoice_id = i.id'
        . " WHERE i.kind = 'invoice'";

    /**
     * One page of the dunned invoices of $search's tab. A plain read, no lock. Doctrine-only (SQL).
     *
     * @return list<DunnedInvoice>
     */
    public function dunnedInvoices(DunnedSearch $search, int $offset, int $limit): array
    {
        [$where, $params, $types] = self::dunnedWhere($search);
        $dir   = $search->descending ? 'DESC' : 'ASC';
        $order = match ($search->sort) {
            'number'  => "number {$dir}",
            'name'    => "addr_name {$dir}, addr_first_name {$dir}, number {$dir}",
            'level'   => "level_number {$dir}, number {$dir}",
            'open'    => "open_amount {$dir}, number {$dir}",
            'fee'     => ($search->tab === DunnedSearch::TAB_SETTLED ? 'fee_gross' : 'fee_open') . " {$dir}, number {$dir}",
            'settled' => "settled_on IS NOT NULL {$dir}, settled_on {$dir}, number {$dir}",
            default   => "run_date {$dir}, notice_id {$dir}",
        };
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT * FROM (' . self::DUNNED_SQL . ") t{$where} ORDER BY {$order} LIMIT ? OFFSET ?",
            array_merge($params, [max(1, $limit), max(0, $offset)]),
            array_merge($types, [ParameterType::INTEGER, ParameterType::INTEGER])
        );

        return array_map(static fn(array $r) => new DunnedInvoice(
            (int) $r['id'],
            (int) $r['number'],
            trim($r['addr_first_name'] . ' ' . $r['addr_name']),
            trim((string) $r['addr_email']),
            new \DateTimeImmutable((string) $r['due_date']),
            Money::fromDecimal((string) $r['open_amount'], (string) $r['currency']),
            Money::fromDecimal((string) $r['fee_open'], (string) $r['currency']),
            Money::fromDecimal((string) $r['fee_gross'], (string) $r['currency']),
            (int) $r['notice_id'],
            (int) $r['level_number'],
            (string) $r['level_code'],
            $r['fee_invoice_id'] !== null ? (int) $r['fee_invoice_id'] : null,
            $r['fee_number'] !== null ? (int) $r['fee_number'] : null,
            (int) $r['run_id'],
            new \DateTimeImmutable((string) $r['run_date']),
            (string) $r['run_by'],
            new \DateTimeImmutable((string) $r['run_at']),
            $r['settled_on'] !== null ? new \DateTimeImmutable((string) $r['settled_on']) : null,
            (string) $r['settlement'],
            (bool) $r['profile_active'],
            (bool) $r['dunning_block'],
        ), $rows);
    }

    /** How many dunned invoices $search's tab holds — the pager, the tab count. Doctrine-only (SQL). */
    public function countDunned(DunnedSearch $search): int
    {
        [$where, $params, $types] = self::dunnedWhere($search);

        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM (' . self::DUNNED_SQL . ") t{$where}", $params, $types);
    }

    /**
     * The latest notice ids of every invoice in $tab, no other criterion — the set the «Versand»
     * filter asks the outbox about (module-mailing is optional; its table is never joined here).
     *
     * @return list<int>
     */
    public function latestNoticeIds(string $tab): array
    {
        [$where, $params, $types] = self::dunnedWhere(new DunnedSearch($tab));

        return array_map('intval', $this->connection()->fetchFirstColumn('SELECT notice_id FROM (' . self::DUNNED_SQL . ") t{$where}", $params, $types));
    }

    /**
     * The runs for the filter «Mahnlauf», newest first: id → run date and when it was started —
     * the $limit latest, and $include when it is older (the filter's current value).
     *
     * @return array<int, array{date: \DateTimeImmutable, at: \DateTimeImmutable}>
     */
    public function recentRuns(int $limit, ?int $include = null): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT id, run_date, created_at FROM dunning_run ORDER BY run_date DESC, id DESC LIMIT ?',
            [max(1, $limit)],
            [ParameterType::INTEGER]
        );
        if ($include !== null && !in_array($include, array_map(static fn(array $r) => (int) $r['id'], $rows), true)) {
            $row = $this->connection()->fetchAssociative('SELECT id, run_date, created_at FROM dunning_run WHERE id = ?', [$include], [ParameterType::INTEGER]);
            if ($row !== false) {
                $rows[] = $row;
            }
        }
        $runs = [];
        foreach ($rows as $r) {
            $runs[(int) $r['id']] = ['date' => new \DateTimeImmutable((string) $r['run_date']), 'at' => new \DateTimeImmutable((string) $r['created_at'])];
        }

        return $runs;
    }

    /** @return array{0: string, 1: list<mixed>, 2: list<ParameterType|ArrayParameterType>} the WHERE over the derived table `t` */
    private static function dunnedWhere(DunnedSearch $search): array
    {
        $where  = [$search->tab === DunnedSearch::TAB_SETTLED ? '(open_amount <= 0 AND fee_open <= 0)' : '(open_amount > 0 OR fee_open > 0)'];
        $params = [];
        $types  = [];
        $add = static function (string $sql, mixed $value, ParameterType|ArrayParameterType $type = ParameterType::STRING) use (&$where, &$params, &$types): void {
            $where[]  = $sql;
            $params[] = $value;
            $types[]  = $type;
        };
        if ($search->number !== null) {
            $add('number = ?', $search->number, ParameterType::INTEGER);
        }
        if ($search->name !== null) {
            $like = '%' . addcslashes($search->name, '\\%_') . '%';
            $where[] = "(addr_name LIKE ? OR addr_first_name LIKE ? OR CONCAT(addr_first_name, ' ', addr_name) LIKE ?)";
            array_push($params, $like, $like, $like);
            array_push($types, ParameterType::STRING, ParameterType::STRING, ParameterType::STRING);
        }
        if ($search->dateFrom !== null) {
            $add('run_date >= ?', $search->dateFrom);
        }
        if ($search->dateTo !== null) {
            $add('run_date <= ?', $search->dateTo);
        }
        if ($search->open !== null) {
            $add('open_amount = ?', $search->open);
        }
        if ($search->settledFrom !== null) {
            $add('settled_on >= ?', $search->settledFrom);
        }
        if ($search->settledTo !== null) {
            $add('settled_on <= ?', $search->settledTo);
        }
        if ($search->since !== null) {
            $add('settled_on >= ?', $search->since);
        }
        if ($search->runId !== null) {
            $add('run_id = ?', $search->runId, ParameterType::INTEGER);
        }
        if ($search->levelCode !== null) {
            $add('level_code = ?', $search->levelCode);
        }
        if ($search->settlement !== null) {
            $add('settlement = ?', $search->settlement);
        }
        if ($search->noticeIds !== null) {
            $ids = array_values(array_unique(array_map('intval', $search->noticeIds)));
            if ($ids === []) {
                if (!$search->excludeNotices) {
                    $where[] = '1 = 0';   // narrowed to nothing
                }
            } else {
                $add('notice_id ' . ($search->excludeNotices ? 'NOT IN' : 'IN') . ' (?)', $ids, ArrayParameterType::INTEGER);
            }
        }

        return [' WHERE ' . implode(' AND ', $where), $params, $types];
    }
}
