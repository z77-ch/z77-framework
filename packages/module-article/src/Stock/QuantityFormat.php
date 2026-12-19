<?php

namespace Z77\Module\Article\Stock;

/**
 * How a stock quantity is written on a backend screen (P7b stage 2, board «Lager · 1»): thousandths
 * in, text out — a whole number without decimals («24», «1'200»), any other without
 * trailing zeros («14.25», «0.75», «0.125»), as order and invoice write it (owner 2026-12-19);
 * Swiss grouping with an apostrophe, a leading «−» (the minus sign, as `AmountFormat`). {@see signed()} adds «+» to a positive change (Lager › Bewegungen). No float.
 */
final class QuantityFormat
{
    private function __construct()
    {
    }

    public static function of(int $thousandths): string
    {
        $abs     = abs($thousandths);
        $units   = (string) intdiv($abs, 1000);
        $grouped = strrev(implode("'", str_split(strrev($units), 3)));
        $rest    = $abs % 1000;

        return ($thousandths < 0 ? '−' : '') . $grouped . ($rest !== 0 ? '.' . rtrim(str_pad((string) $rest, 3, '0', STR_PAD_LEFT), '0') : '');
    }

    /** A change: «+24», «−6», «0». */
    public static function signed(int $thousandths): string
    {
        return ($thousandths > 0 ? '+' : '') . self::of($thousandths);
    }
}
