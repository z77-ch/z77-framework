<?php

namespace Z77\Module\Article\Stock;

/**
 * Stock quantities as THOUSANDTHS in an int (p7b-stock-plan.md §2 P2): the journal's columns are
 * `DECIMAL(12,3)`, PHP computes in whole thousandths — no float, no `bcmath`. «-1.500» ↔ -1500.
 *
 * The journal's arithmetic: a source SENDS three-place strings ({@see StockLineTarget}); it reads a quantity
 * as thousandths only to compare it with a figure of {@see StockFigures} (module-order's «verfügbar» hint).
 */
final class Thousandths
{
    /** The largest magnitude one `DECIMAL(12,3)` value holds: 999 999 999.999. */
    public const MAX = 999_999_999_999;

    /** A decimal with at most three places and at most fifteen integer digits — a column value or a SQL sum. */
    private const PATTERN = '/^(-?)(\d{1,15})(?:\.(\d{1,3}))?$/';

    /**
     * «2», «-1.5», «0.250», a SQL `SUM()` such as «-12.000» → thousandths.
     *
     * @throws \InvalidArgumentException not a decimal of that shape
     */
    public static function of(string $decimal): int
    {
        if (!preg_match(self::PATTERN, trim($decimal), $m)) {
            throw new \InvalidArgumentException("'{$decimal}' is no stock quantity (a decimal with at most three places)");
        }
        $value = (int) $m[2] * 1000 + (int) str_pad($m[3] ?? '', 3, '0');

        return $m[1] === '-' ? -$value : $value;
    }

    /** -1500 → «-1.500», 0 → «0.000» — the column's text. */
    public static function format(int $thousandths): string
    {
        $abs = abs($thousandths);

        return ($thousandths < 0 ? '-' : '') . intdiv($abs, 1000) . '.' . str_pad((string) ($abs % 1000), 3, '0', STR_PAD_LEFT);
    }

    /** Whether $thousandths fits one `DECIMAL(12,3)` column. */
    public static function fits(int $thousandths): bool
    {
        return $thousandths >= -self::MAX && $thousandths <= self::MAX;
    }
}
