<?php

namespace Z77\Module\Article\Stock;

/**
 * «Bestand per Stichtag» as CSV (P7b stage 6): UTF-8 with a BOM, `;` between the cells and CRLF — a
 * Swiss Excel opens it with a double click. The title and the note «Arbeitsliste …» stand above the
 * head, the total below; numbers are plain («1176.00», «14.25», «-3»), so the columns calculate.
 *
 * A TEXT cell never starts a formula: one that begins with `=`, `+`, `-`, `@` (or a control
 * character a spreadsheet skips) gets a leading apostrophe — an article name is typed by people and
 * the file is opened by somebody else. The numbers are written by this class, never typed text.
 */
final class StockAtCsv
{
    private const BOM = "\xEF\xBB\xBF";

    public static function of(StockAtList $list): string
    {
        $lines = [
            [self::text($list->title())],
            [self::text($list->note())],
            [self::text('Warengruppe: ' . ($list->groupPath !== '' ? $list->groupPath : 'alle'))],
            [],
            ['Art.-Nr.', 'Bezeichnung', 'Einheit', 'Bestand', 'Einstandswert ' . $list->currency, 'Wert ' . $list->currency],
        ];
        foreach ($list->rows as $row) {
            $lines[] = [
                self::text($row->number),
                self::text($row->name),
                self::text($row->unit),
                self::quantity($row->figure->onHand),
                $row->costPrice?->toDecimal() ?? '',
                $row->value()?->toDecimal() ?? '',
            ];
        }
        $lines[] = ['', 'Total Warenwert', '', '', '', $list->total()->toDecimal()];
        if ($list->missingNote() !== '') {
            $lines[] = ['', self::text($list->missingNote())];
        }

        return self::BOM . implode('', array_map(self::line(...), $lines));
    }

    /** A cell of typed text: one line, never the start of a formula. */
    public static function text(string $value): string
    {
        $value = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value));

        return preg_match('/^[\s\x{00A0}]*[=+\-@\x{FF1D}\x{FF0B}\x{FF0D}\x{FF20}]/u', $value) === 1 ? "'" . $value : $value;
    }

    /** 14250 → «14.25», -3000 → «-3». */
    private static function quantity(int $thousandths): string
    {
        return rtrim(rtrim(Thousandths::format($thousandths), '0'), '.');
    }

    /** @param list<string> $cells */
    private static function line(array $cells): string
    {
        return implode(';', array_map(static fn(string $cell): string => preg_match('/[;"\r\n]/', $cell) === 1 ? '"' . str_replace('"', '""', $cell) . '"' : $cell, $cells)) . "\r\n";
    }
}
