<?php

namespace Z77\Module\Article\Stock;

use Z77\Module\Article\Stock\Entities\StockMovement;
use Z77\Module\Article\Stock\Repositories\StockMovementRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Libraries\Convention\Naming;
use Z77\Shared\Money\Money;

/**
 * «Bestand per Stichtag» (P7b stage 6, p7b-stock-plan.md §8 B7, board answers 2 and 8): the stock on
 * hand at the END of a day per article, with the cost price, the value per line and the total.
 * Computed on every call: the quantity from the journal ({@see StockFigures::onHandAt()}), the cost
 * price is TODAY's, whatever the day — a working tool, not the year-end list (that is the booked
 * stocktake, which freezes its figures). {@see note()} says so on every output. Read-only, posts
 * nothing. Written as a PDF ({@see \Z77\Module\Article\Pdf\StockAtPdf}) or CSV ({@see StockAtCsv}).
 *
 * Listed is every article that keeps stock («führt Bestand»), also with a stock of 0; an INACTIVE one
 * only when it still held stock that day.
 */
final class StockAtList
{
    /**
     * @param list<StockListRow> $rows by article number; the figure's on hand = the stock at the day,
     *                                 its reservation is 0 (a reservation has no past)
     * @param string $groupPath '' = all product groups
     */
    public function __construct(
        public readonly \DateTimeImmutable $day,
        public readonly \DateTimeImmutable $computedAt,
        public readonly string $groupPath,
        public readonly string $currency,
        public readonly array $rows,
    ) {}

    /** @param list<int>|null $groupIds a product group with its sub-groups, null = all */
    public static function read(UnifiedEntityManager $em, \DateTimeImmutable $day, ?array $groupIds, string $groupPath, string $currency, \DateTimeImmutable $now): self
    {
        /** @var StockMovementRepository $journal */
        $journal = $em->getRepository(StockMovement::class);
        $onHand  = (new StockFigures($em))->onHandAt($day->setTime(23, 59, 59));
        $rows    = [];
        foreach ($journal->stockArticles($groupIds) as $article) {
            $quantity = $onHand[$article['variant_id']] ?? 0;
            if (!$article['active'] && $quantity === 0) {
                continue;
            }
            $rows[] = new StockListRow(
                $article['variant_id'],
                $article['product_id'],
                $article['number'],
                $article['name'],
                $article['unit'],
                $article['group_id'],
                $article['active'],
                new StockFigure($article['variant_id'], $quantity, 0),
                $article['cost_price'] !== null ? Money::fromDecimal($article['cost_price'], $currency) : null,
            );
        }

        return new self($day, $now, $groupPath, $currency, $rows);
    }

    /** «Bestand per 31.12.2026». */
    public function title(): string
    {
        return 'Bestand per ' . $this->day->format('d.m.Y');
    }

    /** What the list is and is not — on every output (board answer 8). */
    public function note(): string
    {
        return 'Arbeitsliste, nicht die Jahresendliste. Mengen per ' . $this->day->format('d.m.Y')
            . ', gerechnet mit dem Einstandswert von heute (' . $this->computedAt->format('d.m.Y') . ').';
    }

    /** The sum of the line values; a line without a cost price adds nothing ({@see withoutCostPrice()}). */
    public function total(): Money
    {
        $total = Money::zero($this->currency);
        foreach ($this->rows as $row) {
            $value = $row->value();
            $total = $value !== null ? $total->add($value) : $total;
        }

        return $total;
    }

    /** How many articles have a stock that day but no cost price — they are missing in the total. */
    public function withoutCostPrice(): int
    {
        return count(array_filter($this->rows, static fn(StockListRow $row): bool => $row->costPrice === null && $row->figure->onHand !== 0));
    }

    /** «2 Artikel mit Bestand ohne Einstandswert — nicht im Total», '' when there is none. */
    public function missingNote(): string
    {
        $missing = $this->withoutCostPrice();

        return $missing === 0 ? '' : $missing . ' Artikel mit Bestand ohne Einstandswert — nicht im Total';
    }

    /** «bestand-per-2026-12-31.pdf». */
    public function fileName(string $extension): string
    {
        return Naming::toSlug('Bestand per ' . $this->day->format('Y-m-d')) . '.' . $extension;
    }
}
