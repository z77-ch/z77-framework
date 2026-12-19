<?php

namespace Z77\Module\Order\Stock;

use Z77\Module\Article\Stock\QuantityFormat;
use Z77\Module\Article\Stock\Thousandths;
use Z77\Module\Order\Entities\OrderPhase;
use Z77\Module\Order\Entities\SalesOrderLine;

/**
 * The quiet hint «verfügbar 18 Fl.» on an order line's quantity (P7b stage 6, p7b-stock-plan.md §8 B6; owner
 * Q10, board answer 11) — pure, the harness checks it offline. A hint only: nothing is refused and
 * nothing is locked on it (negative stock is allowed, Q2). It is a figure of the moment.
 *
 *   - a line gets it when its quantity is GREATER than what is available for it; the caller hands in
 *     what is available for THIS order (`StockFigures::availableFor()` — the order's own reservation
 *     is not counted against it) and leaves out articles that do not keep stock or whose stock was
 *     never recorded;
 *   - several lines of the same article share it: what the lines above ask for is gone for the next;
 *   - a return (negative quantity), an empty or unreadable quantity says nothing and takes nothing —
 *     goods not back yet are not available (Q4).
 */
final class AvailabilityHints
{
    /**
     * Whether an order's window shows the hint at all: while its goods are still to be taken — a new
     * order, Eröffnet, Termin. Delivered and closed orders have consumed their quantity already, a
     * cancelled or exempt one takes nothing.
     */
    public static function applyTo(?OrderPhase $phase, bool $stockExempt = false): bool
    {
        return !$stockExempt && ($phase === null || $phase === OrderPhase::New || $phase->reservesStock());
    }

    /**
     * @param list<array{variant: int|null, unit: string, quantity: string}> $lines the rows as they stand in the
     *        form, in order (variant null = no article, or none this rule looks at)
     * @param array<int, int> $available variant id → thousandths available for this order; a variant that is
     *        not in it keeps no stock, or none was ever recorded
     * @return list<string> one text per row, '' = nothing to say
     */
    public static function of(array $lines, array $available): array
    {
        $hints = [];
        foreach ($lines as $line) {
            $quantity = self::quantity($line['quantity']);
            $variant  = $line['variant'];
            if ($variant === null || !isset($available[$variant]) || $quantity === null || $quantity <= 0) {
                $hints[] = '';
                continue;
            }
            $hints[]              = $quantity > $available[$variant] ? trim('verfügbar ' . QuantityFormat::of($available[$variant]) . ' ' . $line['unit']) : '';
            $available[$variant] -= $quantity;
        }

        return $hints;
    }

    /** A typed quantity as thousandths, read as the save reads it («1'000», «2,5»); null = no quantity. */
    private static function quantity(string $typed): ?int
    {
        $text = str_replace(["'", '’', ' '], '', str_replace(',', '.', trim($typed)));

        return preg_match(SalesOrderLine::QUANTITY_PATTERN, $text) === 1 ? Thousandths::of($text) : null;
    }
}
