<?php

namespace Z77\Module\Article\Stock;

use Z77\Shared\Money\Money;

/**
 * The whole list of ONE stocktake, by article number (P7b stage 5), and what it says as a whole:
 * how many are counted, how many differ, the value of the goods and how many carry no cost price.
 * The figures are always those of ALL articles — a screen that shows one page of it says the total.
 */
final class StocktakeSheet
{
    public readonly int $counted;
    public readonly int $differences;
    public readonly int $withoutCostPrice;
    public readonly Money $value;

    /** @param list<StocktakeRow> $rows */
    public function __construct(public readonly array $rows, string $currency)
    {
        $counted = $differences = $without = 0;
        $value   = Money::zero($currency);
        foreach ($rows as $row) {
            $counted     += $row->isCounted() ? 1 : 0;
            $differences += ($row->difference() ?? 0) !== 0 ? 1 : 0;
            $worth        = $row->value();
            if ($worth === null) {
                $without++;
            } else {
                $value = $value->add($worth);
            }
        }
        $this->counted          = $counted;
        $this->differences      = $differences;
        $this->withoutCostPrice = $without;
        $this->value            = $value;
    }

    public function total(): int
    {
        return count($this->rows);
    }

    /** @return array<int, StocktakeRow> variant id → row */
    public function byVariant(): array
    {
        $rows = [];
        foreach ($this->rows as $row) {
            $rows[$row->variantId] = $row;
        }

        return $rows;
    }

    /**
     * The rows a search leaves: a part of the number, a part of the name (no case).
     *
     * @return list<StocktakeRow>
     */
    public function matching(?string $number, ?string $name): array
    {
        $has = static fn(string $text, ?string $part): bool => $part === null || $part === '' || mb_stripos($text, $part) !== false;

        return array_values(array_filter($this->rows, static fn(StocktakeRow $r): bool => $has($r->number, $number) && $has($r->name, $name)));
    }
}
