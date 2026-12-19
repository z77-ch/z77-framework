<?php

namespace Z77\Module\Article\Stock\Repositories;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\Query;
use Z77\Module\Article\Stock\Entities\Stocktake;
use Z77\Module\Article\Stock\Entities\StocktakeLine;
use Z77\Module\Article\Stock\StocktakeListRow;
use Z77\Module\Article\Stock\StocktakeRow;
use Z77\Module\Article\Stock\Thousandths;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;
use Z77\Shared\Money\Money;

/**
 * Reads of the stocktakes (P7b stage 5, p7b-stock-plan.md §6.3) — report SQL on the connection of the
 * same EntityManager, a Doctrine-only deviation from `RepositoryInterface` like every report — and
 * the ONE row lock of the stocktake ({@see lockVersion()}).
 *
 * Which articles an OPEN stocktake lists is answered here ({@see liveArticles()}): «führt Bestand» is
 * read for what is SHOWN and counted, never for what is booked (ADR-043 addendum 2026-12-18 point 3).
 */
class StocktakeRepository extends DoctrineRepository
{
    /**
     * Locks the stocktake's row EXCLUSIVELY (`SELECT … FOR UPDATE`) and returns its current version,
     * null when there is none. First statement of every write, inside an open unit of work only: the
     * reads after it see what the writer before committed.
     */
    public function lockVersion(int $id): ?int
    {
        if (!$this->connection()->isTransactionActive()) {
            throw new \LogicException('lockVersion() needs an open unit of work — the row lock holds until commit');
        }
        $version = $this->connection()->fetchOne('SELECT version FROM stocktake WHERE id = ? FOR UPDATE', [$id]);

        return $version === false ? null : (int) $version;
    }

    /** The stocktake as it stands in the database, also when the identity map holds an older one. */
    public function refreshed(int $id): ?Stocktake
    {
        return $this->em()->createQueryBuilder()
            ->select('s')->from(Stocktake::class, 's')->where('s.id = :id')->setParameter('id', $id)
            ->getQuery()->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
    }

    /** The open stocktake — at most one (the unique index on `open_mark`). */
    public function findOpen(): ?Stocktake
    {
        return $this->findOneBy(['state' => Stocktake::STATE_OPEN]);
    }

    /**
     * The closed stocktakes of exactly this count time, oldest first.
     *
     * @return list<Stocktake>
     */
    public function bookedAt(\DateTimeImmutable $countTime): array
    {
        return $this->em()->createQueryBuilder()
            ->select('s')->from(Stocktake::class, 's')
            ->where('s.state = :state')->andWhere('s.countTime = :time')->orderBy('s.id')
            ->setParameter('state', Stocktake::STATE_BOOKED)->setParameter('time', $countTime->format('Y-m-d H:i:s'))
            ->getQuery()->getResult();
    }

    /**
     * The lines of a stocktake with their variants, refreshed.
     *
     * @return array<int, StocktakeLine> variant id → line
     */
    public function linesOf(int $stocktakeId): array
    {
        $lines = [];
        $found = $this->em()->createQueryBuilder()
            ->select('l', 'v')->from(StocktakeLine::class, 'l')->join('l.variant', 'v')
            ->where('l.stocktake = :id')->setParameter('id', $stocktakeId)
            ->getQuery()->setHint(Query::HINT_REFRESH, true)->getResult();
        foreach ($found as $line) {
            $lines[(int) $line->getVariant()->getId()] = $line;
        }

        return $lines;
    }

    /**
     * What a stocktake counted — an article not counted is not in it.
     *
     * @return array<int, int> variant id → thousandths
     */
    public function countedIn(int $stocktakeId): array
    {
        return array_map(
            static fn(mixed $counted): int => Thousandths::of((string) $counted),
            $this->connection()->fetchAllKeyValue('SELECT variant_id, counted FROM stocktake_line WHERE stocktake_id = ? AND counted IS NOT NULL ORDER BY variant_id', [$stocktakeId])
        );
    }

    /**
     * The cost prices FROZEN on the lists of closed stocktakes, counted or not; an article without one
     * there is left out.
     *
     * @param list<int> $stocktakeIds
     * @return array<int, string> variant id → price; on several lists: the newest that has one
     */
    public function frozenCostPrices(array $stocktakeIds): array
    {
        if ($stocktakeIds === []) {
            return [];
        }

        return array_map(strval(...), $this->connection()->fetchAllKeyValue(
            'SELECT variant_id, cost_price FROM stocktake_line WHERE stocktake_id IN (?) AND cost_price IS NOT NULL ORDER BY stocktake_id',
            [$stocktakeIds],
            [ArrayParameterType::INTEGER]
        ));
    }

    /**
     * The articles an OPEN stocktake may list, by number: every variant of an article that keeps stock
     * in $groupIds (null = all), whatever was counted already, and every article on the lists of the
     * closed stocktakes $replaces it corrects (`listed_before`). Raw rows — the stock at the count
     * time is the journal's, {@see \Z77\Module\Article\Stock\StocktakeReader} joins it.
     *
     * @param list<int>|null $groupIds
     * @param list<int> $replaces ids of closed stocktakes
     * @return list<array{variant_id: int, number: string, name: string, unit: string, active: bool, counted: ?int, cost_price: ?string, listed_before: bool}>
     */
    public function liveArticles(int $stocktakeId, ?array $groupIds, array $replaces = []): array
    {
        $params = [$stocktakeId, $replaces !== [] ? $replaces : [0]];
        $types  = [ParameterType::INTEGER, ArrayParameterType::INTEGER];
        $scope  = 'p.stock_relevant = 1';
        if ($groupIds === []) {
            $scope = '1 = 0';   // the group is gone — only what was counted stays
        } elseif ($groupIds !== null) {
            $scope   .= ' AND p.product_group_id IN (?)';
            $params[] = array_values($groupIds);
            $types[]  = ArrayParameterType::INTEGER;
        }
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT v.id AS variant_id, v.number, v.label, p.name, v.unit, p.active AS product_active, v.active AS variant_active, v.cost_price, l.counted, o.variant_id AS listed_before'
            . ' FROM article_variant v JOIN article_product p ON p.id = v.product_id'
            . ' LEFT JOIN stocktake_line l ON l.variant_id = v.id AND l.stocktake_id = ?'
            . ' LEFT JOIN (SELECT DISTINCT variant_id FROM stocktake_line WHERE stocktake_id IN (?)) o ON o.variant_id = v.id'
            . " WHERE l.counted IS NOT NULL OR o.variant_id IS NOT NULL OR ({$scope}) ORDER BY v.number, v.id",
            $params,
            $types
        );

        return array_map(static fn(array $r): array => [
            'variant_id'    => (int) $r['variant_id'],
            'number'        => (string) $r['number'],
            'name'          => trim((string) $r['name'] . ((string) $r['label'] !== '' ? ' ' . $r['label'] : '')),
            'unit'          => (string) $r['unit'],
            'active'        => (bool) $r['product_active'] && (bool) $r['variant_active'],
            'counted'       => $r['counted'] !== null ? Thousandths::of((string) $r['counted']) : null,
            'cost_price'    => $r['cost_price'] !== null ? (string) $r['cost_price'] : null,
            'listed_before' => $r['listed_before'] !== null,
        ], $rows);
    }

    /**
     * The list of a closed (or discarded) stocktake, from its frozen lines ALONE — no article is read.
     *
     * @return list<StocktakeRow>
     */
    public function frozenRows(int $stocktakeId, string $currency): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT variant_id, article_number, article_name, article_unit, expected, counted, cost_price FROM stocktake_line WHERE stocktake_id = ? ORDER BY article_number, variant_id',
            [$stocktakeId]
        );

        return array_map(static fn(array $r): StocktakeRow => new StocktakeRow(
            (int) $r['variant_id'],
            (string) $r['article_number'],
            (string) $r['article_name'],
            (string) $r['article_unit'],
            Thousandths::of((string) ($r['expected'] ?? '0')),
            $r['counted'] !== null ? Thousandths::of((string) $r['counted']) : null,
            $r['cost_price'] !== null ? Money::fromDecimal((string) $r['cost_price'], $currency) : null,
        ), $rows);
    }

    /**
     * The articles a CLOSED stocktake with a LATER count time already counted: that one corrected the
     * stock once and for all from its count time on, so a difference booked before it would count twice.
     *
     * @return array<int, array{id: int, count_time: \DateTimeImmutable}> variant id → the next later one
     */
    public function countedLater(\DateTimeImmutable $countTime): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT l.variant_id, s.id, s.count_time FROM stocktake_line l JOIN stocktake s ON s.id = l.stocktake_id'
            . ' WHERE s.state = ? AND s.count_time > ? AND l.counted IS NOT NULL ORDER BY s.count_time DESC, s.id DESC',
            [Stocktake::STATE_BOOKED, $countTime->format('Y-m-d H:i:s')]
        );
        $later = [];
        foreach ($rows as $row) {
            $later[(int) $row['variant_id']] = ['id' => (int) $row['id'], 'count_time' => new \DateTimeImmutable((string) $row['count_time'])];
        }

        return $later;
    }

    /**
     * One page of Lager › Inventur with the figures of the FROZEN lists; an open stocktake has none
     * yet — the caller reads its sheet.
     *
     * @return list<StocktakeListRow>
     */
    public function page(StocktakeSearch $search, int $offset, int $limit, string $currency): array
    {
        [$where, $params, $types] = $this->where($search);
        $dir   = $search->descending ? 'DESC' : 'ASC';
        $order = $search->sort === 'time' ? "s.count_time {$dir}, s.id {$dir}" : "s.id {$dir}";
        $ids   = array_map('intval', $this->connection()->fetchFirstColumn(
            "SELECT s.id FROM stocktake s{$where} ORDER BY {$order} LIMIT ? OFFSET ?",
            array_merge($params, [max(1, $limit), max(0, $offset)]),
            array_merge($types, [ParameterType::INTEGER, ParameterType::INTEGER])
        ));
        if ($ids === []) {
            return [];
        }
        $figures = [];
        foreach ($this->connection()->fetchAllAssociative(
            'SELECT stocktake_id, COUNT(*) AS total, COUNT(counted) AS counted_lines, SUM(CASE WHEN counted <> expected THEN 1 ELSE 0 END) AS differences,'
            . ' SUM(ROUND(COALESCE(counted, expected) * cost_price, 2)) AS worth FROM stocktake_line WHERE stocktake_id IN (?) GROUP BY stocktake_id',
            [$ids],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            $figures[(int) $row['stocktake_id']] = $row;
        }
        $byId = [];
        foreach ($this->findBy(['id' => $ids]) as $stocktake) {
            $byId[(int) $stocktake->getId()] = $stocktake;
        }

        return array_map(static function (int $id) use ($byId, $figures, $currency): StocktakeListRow {
            $f = $figures[$id] ?? [];

            return new StocktakeListRow(
                $byId[$id],
                (int) ($f['total'] ?? 0),
                (int) ($f['counted_lines'] ?? 0),
                (int) ($f['differences'] ?? 0),
                isset($f['worth']) ? Money::fromDecimal((string) $f['worth'], $currency) : null,
            );
        }, $ids);
    }

    public function count(StocktakeSearch $search): int
    {
        [$where, $params, $types] = $this->where($search);

        return (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM stocktake s{$where}", $params, $types);
    }

    /** @return array{0: string, 1: list<mixed>, 2: list<ParameterType>} */
    private function where(StocktakeSearch $search): array
    {
        $where  = [$search->open ? 's.state = ?' : 's.state <> ?'];
        $params = [Stocktake::STATE_OPEN];
        $types  = [ParameterType::STRING];
        if ($search->number !== null) {
            $where[]  = 's.id = ?';
            $params[] = $search->number;
            $types[]  = ParameterType::INTEGER;
        }
        if ($search->period !== null) {
            $where[]  = 's.count_time >= ? AND s.count_time < ?';
            $params[] = $search->period[0] . ' 00:00:00';
            $params[] = (new \DateTimeImmutable($search->period[1]))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
            $types[]  = ParameterType::STRING;
            $types[]  = ParameterType::STRING;
        }
        $like = static fn(string $text): string => '%' . addcslashes($text, '\\%_') . '%';
        if ($search->scope !== null && $search->scope !== '') {
            $where[]  = "CASE WHEN s.scope_label = '' THEN ? ELSE s.scope_label END LIKE ?";
            $params[] = Stocktake::SCOPE_ALL;
            $params[] = $like($search->scope);
            $types[]  = ParameterType::STRING;
            $types[]  = ParameterType::STRING;
        }
        if ($search->actor !== null && $search->actor !== '') {
            $where[]  = 'COALESCE(s.settled_by, s.created_by) LIKE ?';
            $params[] = $like($search->actor);
            $types[]  = ParameterType::STRING;
        }

        return [' WHERE ' . implode(' AND ', $where), $params, $types];
    }
}
