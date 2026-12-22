<?php

namespace Z77\Module\Debtor\Invoicing;

use Z77\Module\Debtor\Entities\InvoiceLine;
use Z77\Module\Debtor\Entities\LineType;
use Z77\Shared\Money\Money;

/**
 * The GROUPS of a document's lines (owner decision 2026-12-22, ADR-043 addendum 2026-12-22 «the
 * group head») — pure, read at render, nothing stored.
 *
 * A group is a group head ({@see LineType::Group}, always top level) with the lines beneath it
 * (`parentLine`, one level: priced and text lines). Its SUM is the sum of those lines' STORED
 * amounts (after the line discount), in the document's price mode as the lines are printed — no
 * VAT, no rounding; the document's totals, VAT and rounding do not know it. The sum stands at the
 * END of the group as its own closing row «Total {Titel}» (bold, the sum in the amount column); a
 * group without lines prints as a heading only, without a «Total» row.
 *
 * The PDFs of invoice / credit note (`pdf/invoice`) and of quote / order confirmation (module-order's
 * `pdf/order`) read {@see ofLines()}; the screens (the order window, the invoice editor) read
 * {@see ofRows()} for the rows as typed — core.js «line sums» keeps them live while rows change.
 */
final class LineGroups
{
    /** The word in front of the group's title on its closing row. */
    public const TOTAL = 'Total';

    /** The group's title as its closing row names it: the FIRST line of the head's text, trimmed. */
    public static function title(string $text): string
    {
        return trim((string) (preg_split('/\R/u', $text, 2)[0] ?? ''));
    }

    /** «Total {Titel}» — the closing row's label. */
    public static function totalLabel(string $text): string
    {
        $title = self::title($text);

        return $title === '' ? self::TOTAL : self::TOTAL . ' ' . $title;
    }

    /**
     * The closing row of every group of $lines that has lines beneath it, keyed by the POSITION of
     * the group's LAST line (the row to print it after): its label and the sum of the lines'
     * stored amounts. A group without lines has no entry.
     *
     * @param list<InvoiceLine> $lines the document's lines in position order
     * @return array<int, array{label: string, amount: Money}>
     */
    public static function ofLines(array $lines): array
    {
        $heads = [];
        $last  = [];
        foreach ($lines as $line) {
            if ($line->type() === LineType::Group && $line->getParentLine() === null) {
                $heads[spl_object_id($line)] = ['line' => $line, 'sum' => null];
                continue;
            }
            $parent = $line->getParentLine();
            if ($parent === null || !isset($heads[spl_object_id($parent)])) {
                continue;
            }
            $key = spl_object_id($parent);
            $heads[$key]['sum'] = $heads[$key]['sum'] === null ? $line->getAmount() : $heads[$key]['sum']->add($line->getAmount());
            $last[$key] = $line->getPosition();
        }
        $totals = [];
        foreach ($last as $key => $position) {
            $totals[$position] = ['label' => self::totalLabel($heads[$key]['line']->getText()), 'amount' => $heads[$key]['sum']];
        }

        return $totals;
    }

    /**
     * The same for a screen's rows AS TYPED (the order window, the invoice editor): a row of type
     * `group` that is not indented opens a group, the indented rows after it are its lines, the next
     * row that is not indented closes it. Keyed by the INDEX of the group's last row; `title` is the
     * group's title alone (the screens' `partials/rowTotal` puts «Total» in front); `sum` adds what
     * $amount reads from each line row (null = no number yet, counts nothing). Display only: the
     * save judges the rows, core.js «line sums» recomputes on every change.
     *
     * @param array<int, array<string, string>> $rows  each with `type`, `child` ('' = not indented) and `text`
     * @param callable(array<string, string>): ?float $amount
     * @return array<int, array{label: string, title: string, sum: float}>
     */
    public static function ofRows(array $rows, callable $amount): array
    {
        $totals = [];
        $group  = null;
        $close  = static function (?array $group) use (&$totals): void {
            if ($group !== null && $group['last'] !== null) {
                $totals[$group['last']] = ['label' => self::totalLabel($group['text']), 'title' => self::title($group['text']), 'sum' => $group['sum']];
            }
        };
        foreach ($rows as $i => $row) {
            $indented = ($row['child'] ?? '') !== '';
            if (($row['type'] ?? '') === LineType::Group->value && !$indented) {
                $close($group);
                $group = ['text' => (string) ($row['text'] ?? ''), 'sum' => 0.0, 'last' => null];
                continue;
            }
            if ($indented && $group !== null) {
                $group['last'] = $i;
                $group['sum'] += $amount($row) ?? 0.0;
                continue;
            }
            $close($group);
            $group = null;
        }
        $close($group);

        return $totals;
    }
}
