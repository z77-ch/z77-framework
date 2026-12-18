<?php

namespace Z77\Module\Article\Stock;

/**
 * The DIFFERENCE between what the journal holds for one source and the target state the source
 * sends (p7b-stock-plan.md §5.1 steps 1–5, ADR-043 decisions 12 and 14 with the addendum
 * 2026-12-18) — pure, no database; the harness checks it offline (tests/module-article.php K).
 *
 *   1. what the journal holds: per key (line ref, variant id, place) the reserved and the
 *      consumed sums (consumed = −Σ `quantity_delta` of that key);
 *   2. the targets: every request line at its key, place {@see StockPlace::MAIN}; every key the
 *      journal holds and the request no longer names (a deleted line, a line whose variant
 *      changed) gets the target ZERO;
 *   3. a NEGATIVE reserved target counts as zero (owner Q4 — goods not yet back are not
 *      available). There is NO stock-keeping rule here (owner Q3): every article line is booked,
 *      whatever «führt Bestand» says — nothing here reads the article;
 *   4. per key `reservedDelta` = target − held, `quantityDelta` = −(consumed target − consumed
 *      held); both zero → no movement;
 *   5. a key whose consumed target is LOWER than a POSITIVE consumed hold brings consumed stock
 *      back: without a confirmation the whole request is refused with
 *      {@see StockReasonRequiredException} naming those lines, and nothing is written.
 *
 * Step 5's reading, decided at build (stage 1, reported to the owner): plan §2 P5 says «a reason
 * when the consumed target is lower than what the journal holds». Read literally, a RETURN (a
 * negative quantity) entering a consuming phase (held 0, target −1) would ask for a «Grund der
 * Rückbuchung» on every return delivery — but nothing CONSUMED comes back there (ADR-043 decision
 * 14), and §5.2 books a return in Geliefert as a plain inflow. So a reason is asked only where the
 * journal holds consumed stock (held > 0) and the target lies below it; raising a negative
 * consumption (P5's second sentence) and a return growing (−1 → −2) need none.
 */
final class StockDifference
{
    /**
     * @param list<array{line_ref: string, variant_id: int, place_code: string, reserved: int, consumed: int}> $held
     *        what the journal holds for the request's source, one row per key, in thousandths
     * @return list<StockDelta> the request's lines first (in request order), then the keys only the journal holds
     * @throws StockReasonRequiredException consumed stock would come back and the request carries no confirmation
     * @throws \RangeException a movement beyond `DECIMAL(12,3)` — nothing is written
     */
    public static function of(StockRequest $request, array $held): array
    {
        /** @var array<string, array{0: string, 1: int, 2: string, 3: int, 4: int, 5: int, 6: int}> $keys line, variant, place, target reserved, target consumed, held reserved, held consumed */
        $keys = [];
        foreach ($request->lines as $line) {
            $key = self::key($line->lineRef, $line->variantId, StockPlace::MAIN);
            $keys[$key] = [$line->lineRef, $line->variantId, StockPlace::MAIN, max(0, Thousandths::of($line->reserved)), Thousandths::of($line->consumed), 0, 0];
        }
        foreach ($held as $row) {
            $key = self::key($row['line_ref'], $row['variant_id'], $row['place_code']);
            $keys[$key] ??= [$row['line_ref'], $row['variant_id'], $row['place_code'], 0, 0, 0, 0];
            $keys[$key][5] += $row['reserved'];
            $keys[$key][6] += $row['consumed'];
        }

        $deltas = [];
        $back   = [];
        foreach ($keys as [$lineRef, $variantId, $place, $targetReserved, $targetConsumed, $heldReserved, $heldConsumed]) {
            $reservedDelta = $targetReserved - $heldReserved;
            $quantityDelta = -($targetConsumed - $heldConsumed);
            if ($reservedDelta === 0 && $quantityDelta === 0) {
                continue;
            }
            if (!Thousandths::fits($reservedDelta) || !Thousandths::fits($quantityDelta)) {
                throw new \RangeException("The movement of line '{$lineRef}' (variant {$variantId}) does not fit DECIMAL(12,3) — nothing was booked");
            }
            $bringsBack = $heldConsumed > 0 && $targetConsumed < $heldConsumed;
            if ($bringsBack && !in_array($lineRef, $back, true)) {
                $back[] = $lineRef;
            }
            $deltas[] = new StockDelta($lineRef, $variantId, $place, $quantityDelta, $reservedDelta, $bringsBack);
        }
        if ($back !== [] && $request->confirmation === null) {
            throw new StockReasonRequiredException($back);
        }

        return $deltas;
    }

    private static function key(string $lineRef, int $variantId, string $place): string
    {
        return $lineRef . "\0" . $variantId . "\0" . $place;
    }
}
