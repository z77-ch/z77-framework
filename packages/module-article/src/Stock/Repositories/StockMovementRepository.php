<?php

namespace Z77\Module\Article\Stock\Repositories;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Z77\Module\Article\Stock\StockFigure;
use Z77\Module\Article\Stock\StockGoLive;
use Z77\Module\Article\Stock\StockKind;
use Z77\Module\Article\Stock\StockListRow;
use Z77\Module\Article\Stock\StockMovementRow;
use Z77\Module\Article\Stock\Thousandths;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;
use Z77\Shared\Money\Money;

/**
 * Reads of the stock journal (`stock_movement`, p7b-stock-plan.md §4). Report SQL on the
 * connection of the same EntityManager (ADR-039 decision 8) — it sees the movements the current
 * unit of work wrote; a Doctrine-only deviation from `RepositoryInterface`, like every report.
 * No locking read: the journal of one source is protected by the SOURCE's own row lock (§6.1).
 *
 * Since P7b stage 2 also the FIGURES (sums per variant over all places — P1, no balance row) and
 * the two stock screens' pages: Lager › Bestand ({@see stockList()}) and Lager › Bewegungen
 * ({@see movements()}). Both show only articles that keep stock («führt Bestand», ADR-043
 * addendum 2026-12-18 point 3 — what is SHOWN, never what is booked). The WHERE values are bound,
 * the ORDER BY comes from a fixed map. The cost of «journal only» is measured in
 * `tests/module-article-stock.php` V (500 000 movements, article.md `## stock journal`).
 */
class StockMovementRepository extends DoctrineRepository
{
    /**
     * What the journal holds for ONE source: per key (line ref, variant, place) the reserved sum
     * and the consumed sum (= −Σ `quantity_delta`), in thousandths — the state the difference is
     * taken against (§5.1 step 1). Keys whose sums are both zero are returned too (harmless).
     *
     * @return list<array{line_ref: string, variant_id: int, place_code: string, reserved: int, consumed: int}>
     */
    public function heldBy(string $sourceType, string $sourceRef): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT line_ref, variant_id, place_code, SUM(reserved_delta) AS reserved_sum, SUM(quantity_delta) AS quantity_sum'
            . ' FROM stock_movement WHERE source_type = ? AND source_ref = ?'
            . ' GROUP BY line_ref, variant_id, place_code ORDER BY MIN(id)',
            [$sourceType, $sourceRef]
        );

        return array_map(static fn(array $row): array => [
            'line_ref'   => (string) $row['line_ref'],
            'variant_id' => (int) $row['variant_id'],
            'place_code' => (string) $row['place_code'],
            'reserved'   => Thousandths::of((string) $row['reserved_sum']),
            'consumed'   => -Thousandths::of((string) $row['quantity_sum']),
        ], $rows);
    }

    /**
     * {@see heldBy()} for many documents of one source type at once (the go-live step asks for every
     * open document, P7b stage 4) — per reference the same rows; one without a movement is left out.
     *
     * @param list<string> $sourceRefs
     * @return array<string, list<array{line_ref: string, variant_id: int, place_code: string, reserved: int, consumed: int}>> ref → its keys
     */
    public function heldByEach(string $sourceType, array $sourceRefs): array
    {
        $held = [];
        foreach (array_chunk($sourceRefs, 1000) as $refs) {
            $rows = $this->connection()->fetchAllAssociative(
                'SELECT source_ref, line_ref, variant_id, place_code, SUM(reserved_delta) AS reserved_sum, SUM(quantity_delta) AS quantity_sum'
                . ' FROM stock_movement WHERE source_type = ? AND source_ref IN (?)'
                . ' GROUP BY source_ref, line_ref, variant_id, place_code',
                [$sourceType, $refs],
                [ParameterType::STRING, ArrayParameterType::STRING]
            );
            foreach ($rows as $row) {
                $held[(string) $row['source_ref']][] = [
                    'line_ref'   => (string) $row['line_ref'],
                    'variant_id' => (int) $row['variant_id'],
                    'place_code' => (string) $row['place_code'],
                    'reserved'   => Thousandths::of((string) $row['reserved_sum']),
                    'consumed'   => -Thousandths::of((string) $row['quantity_sum']),
                ];
            }
        }

        return $held;
    }

    /**
     * The sums per variant of $variantIds — on hand and reserved, thousandths; a variant without
     * a movement is left out (the caller answers zero).
     *
     * @param list<int> $variantIds
     * @return array<int, array{on_hand: int, reserved: int}>
     */
    public function sumsOf(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT variant_id, SUM(quantity_delta) AS on_hand, SUM(reserved_delta) AS reserved FROM stock_movement'
            . ' WHERE variant_id IN (' . implode(', ', array_fill(0, count($variantIds), '?')) . ') GROUP BY variant_id',
            array_values($variantIds),
            array_fill(0, count($variantIds), ParameterType::INTEGER)
        );
        $sums = [];
        foreach ($rows as $row) {
            $sums[(int) $row['variant_id']] = ['on_hand' => Thousandths::of((string) $row['on_hand']), 'reserved' => Thousandths::of((string) $row['reserved'])];
        }

        return $sums;
    }

    /**
     * Which of $variantIds have a RECORDED stock: at least one movement that does not come from a
     * source document — any kind but `source` (goods receipt, correction, opening, stocktake …).
     *
     * @param list<int> $variantIds
     * @return list<int>
     */
    public function recorded(array $variantIds): array
    {
        if ($variantIds === []) {
            return [];
        }

        return array_map('intval', $this->connection()->fetchFirstColumn(
            'SELECT DISTINCT variant_id FROM stock_movement WHERE variant_id IN (' . implode(', ', array_fill(0, count($variantIds), '?')) . ') AND kind <> ? ORDER BY variant_id',
            [...array_values($variantIds), StockKind::SOURCE],
            [...array_fill(0, count($variantIds), ParameterType::INTEGER), ParameterType::STRING]
        ));
    }

    /**
     * The stock on hand at $moment: Σ `quantity_delta` with `effective_at` ≤ $moment, per variant
     * (§4.2 «Bestand am Stichtag»); $variantIds null = every variant with a movement until then.
     *
     * @param list<int>|null $variantIds
     * @return array<int, int> variant id → thousandths
     */
    public function onHandAt(\DateTimeImmutable $moment, ?array $variantIds = null): array
    {
        if ($variantIds === []) {
            return [];
        }
        $sql    = 'SELECT variant_id, SUM(quantity_delta) AS on_hand FROM stock_movement WHERE effective_at <= ?';
        $params = [$moment->format('Y-m-d H:i:s')];
        $types  = [ParameterType::STRING];
        if ($variantIds !== null) {
            $sql   .= ' AND variant_id IN (' . implode(', ', array_fill(0, count($variantIds), '?')) . ')';
            $params = array_merge($params, array_values($variantIds));
            $types  = array_merge($types, array_fill(0, count($variantIds), ParameterType::INTEGER));
        }
        $sums = [];
        foreach ($this->connection()->fetchAllAssociative($sql . ' GROUP BY variant_id', $params, $types) as $row) {
            $sums[(int) $row['variant_id']] = Thousandths::of((string) $row['on_hand']);
        }

        return $sums;
    }

    /**
     * The variants whose STOCK «Lager in Betrieb nehmen» moved after $moment ({@see StockGoLive::TRIGGER};
     * a movement that only reserves does not count) — with the latest such movement. Usually none.
     *
     * @return array<int, \DateTimeImmutable> variant id → effective_at
     */
    public function broughtInAfter(\DateTimeImmutable $moment): array
    {
        $rows = $this->connection()->fetchAllKeyValue(
            'SELECT variant_id, MAX(effective_at) FROM stock_movement WHERE effective_at > ? AND trigger_text = ? AND quantity_delta <> 0 GROUP BY variant_id',
            [$moment->format('Y-m-d H:i:s'), StockGoLive::TRIGGER]
        );

        return array_map(static fn(mixed $at): \DateTimeImmutable => new \DateTimeImmutable((string) $at), $rows);
    }

    /**
     * The variants an «Anfangsbestand» was booked for after $moment — with the latest one. One that was
     * reversed does not count: document and counter document add up to nothing. Usually none.
     *
     * @return array<int, \DateTimeImmutable> variant id → effective_at
     */
    public function openedAfter(\DateTimeImmutable $moment): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT variant_id, source_ref, effective_at FROM stock_movement WHERE effective_at > ? AND kind = ? ORDER BY effective_at',
            [$moment->format('Y-m-d H:i:s'), StockKind::OPENING]
        );
        if ($rows === []) {
            return [];
        }
        $stands = $this->standing(array_map(static fn(array $r): int => (int) $r['source_ref'], $rows));
        $opened = [];
        foreach ($rows as $row) {
            if ($stands[(int) $row['source_ref']]) {
                $opened[(int) $row['variant_id']] = new \DateTimeImmutable((string) $row['effective_at']);
            }
        }

        return $opened;
    }

    /**
     * Whether each manual document still stands. A reversed one does not; it does again when its
     * counter document was reversed in turn, and so on along the chain.
     *
     * @param list<int> $documentIds
     * @return array<int, bool> document id → stands
     */
    private function standing(array $documentIds): array
    {
        $stands = array_fill_keys($documentIds, true);
        $ends   = array_combine($documentIds, $documentIds);   // last document of a chain → the one asked for
        while ($ends !== []) {
            $next = [];
            foreach ($this->connection()->fetchAllKeyValue(
                'SELECT id, reverses_id FROM stock_document WHERE reverses_id IN (?)',
                [array_keys($ends)],
                [ArrayParameterType::INTEGER]
            ) as $counterId => $reversedId) {
                $asked            = $ends[(int) $reversedId];
                $stands[$asked]   = !$stands[$asked];
                $next[$counterId] = $asked;
            }
            $ends = $next;
        }

        return $stands;
    }

    /**
     * One page of Lager › Bestand: the variants of the articles that keep stock, with their
     * figures and cost price, in the asked order. Sorted or filtered by a figure, the page joins
     * the sums of the WHOLE journal (grouped by variant); otherwise it reads the page first and
     * sums the journal of its variants only.
     *
     * @return list<StockListRow>
     */
    public function stockList(StockListSearch $search, int $offset, int $limit, string $currency): array
    {
        [$from, $where, $params, $types] = $this->stockListQuery($search);
        $dir   = $search->descending ? 'DESC' : 'ASC';
        $order = match ($search->sort) {
            'name'      => "p.name {$dir}, v.number {$dir}, v.id {$dir}",
            'on_hand'   => "COALESCE(s.on_hand, 0) {$dir}, v.number ASC, v.id ASC",
            'reserved'  => "COALESCE(s.reserved, 0) {$dir}, v.number ASC, v.id ASC",
            'available' => "COALESCE(s.on_hand, 0) - COALESCE(s.reserved, 0) {$dir}, v.number ASC, v.id ASC",
            default     => "v.number {$dir}, v.id {$dir}",
        };
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT v.id AS variant_id, p.id AS product_id, v.number, v.label, p.name, v.unit, p.product_group_id, p.active AS product_active, v.active AS variant_active, v.cost_price'
            . " FROM {$from}{$where} ORDER BY {$order} LIMIT ? OFFSET ?",
            array_merge($params, [max(1, $limit), max(0, $offset)]),
            array_merge($types, [ParameterType::INTEGER, ParameterType::INTEGER])
        );
        $sums = $this->sumsOf(array_map(static fn(array $r): int => (int) $r['variant_id'], $rows));

        return array_map(static function (array $r) use ($sums, $currency): StockListRow {
            $id = (int) $r['variant_id'];

            return new StockListRow(
                $id,
                (int) $r['product_id'],
                (string) $r['number'],
                trim((string) $r['name'] . ((string) $r['label'] !== '' ? ' ' . $r['label'] : '')),
                (string) $r['unit'],
                (int) $r['product_group_id'],
                (bool) $r['product_active'] && (bool) $r['variant_active'],
                new StockFigure($id, $sums[$id]['on_hand'] ?? 0, $sums[$id]['reserved'] ?? 0),
                $r['cost_price'] !== null ? Money::fromDecimal((string) $r['cost_price'], $currency) : null,
            );
        }, $rows);
    }

    /**
     * Every variant of the articles that keep stock, by number — the articles of «Bestand per
     * Stichtag» (P7b stage 6, {@see \Z77\Module\Article\Stock\StockAtList}), active or not, with
     * TODAY's cost price; not paged, the figures come from {@see onHandAt()}.
     *
     * @param list<int>|null $groupIds null = all product groups
     * @return list<array{variant_id: int, product_id: int, number: string, name: string, unit: string, group_id: int, active: bool, cost_price: ?string}>
     */
    public function stockArticles(?array $groupIds = null): array
    {
        $where  = ['p.stock_relevant = 1'];
        $params = [];
        $types  = [];
        $this->textAndGroups(null, null, $groupIds, $where, $params, $types);
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT v.id AS variant_id, p.id AS product_id, v.number, v.label, p.name, v.unit, p.product_group_id, p.active AS product_active, v.active AS variant_active, v.cost_price'
            . ' FROM article_product p JOIN article_variant v ON v.product_id = p.id WHERE ' . implode(' AND ', $where) . ' ORDER BY v.number ASC, v.id ASC',
            $params,
            $types
        );

        return array_map(static fn(array $r): array => [
            'variant_id' => (int) $r['variant_id'],
            'product_id' => (int) $r['product_id'],
            'number'     => (string) $r['number'],
            'name'       => trim((string) $r['name'] . ((string) $r['label'] !== '' ? ' ' . $r['label'] : '')),
            'unit'       => (string) $r['unit'],
            'group_id'   => (int) $r['product_group_id'],
            'active'     => (bool) $r['product_active'] && (bool) $r['variant_active'],
            'cost_price' => $r['cost_price'] !== null ? (string) $r['cost_price'] : null,
        ], $rows);
    }

    /** How many variants Lager › Bestand shows for $search — the pager and the badge. */
    public function countStockList(StockListSearch $search): int
    {
        [$from, $where, $params, $types] = $this->stockListQuery($search);

        return (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM {$from}{$where}", $params, $types);
    }

    /**
     * One page of Lager › Bewegungen: the movements of the articles that keep stock, newest first
     * (`effective_at`, then the id).
     *
     * @return list<StockMovementRow>
     */
    public function movements(StockMovementSearch $search, int $offset, int $limit): array
    {
        [$where, $params, $types] = $this->movementWhere($search);
        $dir  = $search->descending ? 'DESC' : 'ASC';
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT m.id, m.effective_at, m.variant_id, v.number, v.label, p.name, v.unit, m.kind, m.source_type, m.source_ref, m.trigger_text, m.reason, m.actor, m.quantity_delta, m.reserved_delta'
            . ' FROM stock_movement m JOIN article_variant v ON v.id = m.variant_id JOIN article_product p ON p.id = v.product_id'
            . "{$where} ORDER BY m.effective_at {$dir}, m.id {$dir} LIMIT ? OFFSET ?",
            array_merge($params, [max(1, $limit), max(0, $offset)]),
            array_merge($types, [ParameterType::INTEGER, ParameterType::INTEGER])
        );

        return array_map(static fn(array $r): StockMovementRow => new StockMovementRow(
            (int) $r['id'],
            new \DateTimeImmutable((string) $r['effective_at']),
            (int) $r['variant_id'],
            (string) $r['number'],
            trim((string) $r['name'] . ((string) $r['label'] !== '' ? ' ' . $r['label'] : '')),
            (string) $r['unit'],
            (string) $r['kind'],
            (string) $r['source_type'],
            (string) $r['source_ref'],
            (string) $r['trigger_text'],
            $r['reason'] !== null ? (string) $r['reason'] : null,
            (string) $r['actor'],
            Thousandths::of((string) $r['quantity_delta']),
            Thousandths::of((string) $r['reserved_delta']),
        ), $rows);
    }

    /** How many movements Lager › Bewegungen shows for $search. */
    public function countMovements(StockMovementSearch $search): int
    {
        [$where, $params, $types] = $this->movementWhere($search);

        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM stock_movement m JOIN article_variant v ON v.id = m.variant_id JOIN article_product p ON p.id = v.product_id' . $where,
            $params,
            $types
        );
    }

    /** @return array{0: string, 1: string, 2: list<mixed>, 3: list<ParameterType>} FROM, WHERE, params, types */
    private function stockListQuery(StockListSearch $search): array
    {
        $from   = 'article_product p JOIN article_variant v ON v.product_id = p.id';
        $where  = ['p.stock_relevant = 1'];
        $params = [];
        $types  = [];
        if ($search->needsAllFigures()) {
            $from .= ' LEFT JOIN (SELECT variant_id, SUM(quantity_delta) AS on_hand, SUM(reserved_delta) AS reserved FROM stock_movement GROUP BY variant_id) s ON s.variant_id = v.id';
        }
        if ($search->negativeOnly) {
            $where[] = 'COALESCE(s.on_hand, 0) < 0';
        }
        $where[] = match ($search->active) {
            'active'   => 'p.active = 1 AND v.active = 1',
            'inactive' => '(p.active = 0 OR v.active = 0)',
            default    => '1 = 1',
        };
        $this->textAndGroups($search->number, $search->name, $search->groupIds, $where, $params, $types);

        return [$from, ' WHERE ' . implode(' AND ', $where), $params, $types];
    }

    /** @return array{0: string, 1: list<mixed>, 2: list<ParameterType>} */
    private function movementWhere(StockMovementSearch $search): array
    {
        $where  = ['p.stock_relevant = 1'];
        $params = [];
        $types  = [];
        if ($search->kind !== null) {
            $where[]  = 'm.kind = ?';
            $params[] = $search->kind;
            $types[]  = ParameterType::STRING;
        }
        if ($search->sourceType !== null) {
            $where[]  = 'm.kind = ? AND m.source_type = ?';
            $params[] = StockKind::SOURCE;
            $params[] = $search->sourceType;
            $types[]  = ParameterType::STRING;
            $types[]  = ParameterType::STRING;
        }
        if ($search->period !== null) {
            $where[]  = 'm.effective_at >= ? AND m.effective_at < ?';
            $params[] = $search->period[0] . ' 00:00:00';
            $params[] = (new \DateTimeImmutable($search->period[1]))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
            $types[]  = ParameterType::STRING;
            $types[]  = ParameterType::STRING;
        }
        $this->textAndGroups($search->number, $search->name, $search->groupIds, $where, $params, $types);

        return [' WHERE ' . implode(' AND ', $where), $params, $types];
    }

    /**
     * The column searches (a part of the number, of the name — LIKE characters literal) and the
     * product groups; appended to $where / $params / $types.
     *
     * @param list<int>|null $groupIds
     * @param list<string> $where
     * @param list<mixed> $params
     * @param list<ParameterType> $types
     */
    private function textAndGroups(?string $number, ?string $name, ?array $groupIds, array &$where, array &$params, array &$types): void
    {
        $like = static fn(string $text): string => '%' . addcslashes($text, '\\%_') . '%';
        if ($number !== null && $number !== '') {
            $where[]  = 'v.number LIKE ?';
            $params[] = $like($number);
            $types[]  = ParameterType::STRING;
        }
        if ($name !== null && $name !== '') {
            $where[]  = 'p.name LIKE ?';
            $params[] = $like($name);
            $types[]  = ParameterType::STRING;
        }
        if ($groupIds !== null) {
            $ids = array_values(array_unique(array_map('intval', $groupIds)));
            if ($ids === []) {
                $where[] = '1 = 0';   // a group that no longer exists holds nothing
                return;
            }
            $where[] = 'p.product_group_id IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')';
            foreach ($ids as $id) {
                $params[] = $id;
                $types[]  = ParameterType::INTEGER;
            }
        }
    }
}
