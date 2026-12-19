<?php

namespace Z77\Module\Article\Pdf;

use Z77\Module\Article\Stock\Entities\Stocktake;
use Z77\Module\Article\Stock\QuantityFormat;
use Z77\Module\Article\Stock\StocktakeRow;
use Z77\Module\Article\Stock\StocktakeSheet;
use Z77\Shared\Libraries\Convention\Naming;
use Z77\Shared\Money\AmountFormat;
use Z77\Shared\Pdf\PdfDocument;

/**
 * The two prints of a stocktake (P7b stage 5, board «Lager · 3» 4d / 4f) over the kernel's shared
 * layout `pdf/report` (running head, foot, «Seite x von n»):
 *
 *   - {@see countSheet()} «Zählliste» — what is taken into the store: per article an empty cell to
 *     write in, between two rules (owner 2026-12-19). It NEVER carries the expected quantity (board
 *     answer 6: counted blind);
 *   - {@see valuedList()} «Inventurliste» — quantity × cost price and the total, for the fiduciary. An
 *     article not counted stands with the stock at the count time, marked ¹, one without cost price
 *     ², both explained under the total (board answer 7).
 *
 * Rendered on request, never stored: a closed list is read from its frozen lines, so the print of
 * March equals the one of January.
 */
final class StocktakePdf
{
    private const UNCOUNTED = ' ¹';
    private const NO_COST   = ' ²';

    /** The left margin of `pdf/report`, mm. */
    private const LEFT = 12.0;

    private function __construct()
    {
    }

    public static function countSheet(Stocktake $stocktake, StocktakeSheet $sheet, string $issuer, string $printedAt): PdfDocument
    {
        $columns = [
            ['label' => 'Art.-Nr.', 'width' => 28],
            ['label' => 'Bezeichnung', 'width' => 100],
            ['label' => 'Einheit', 'width' => 20],
            ['label' => 'Gezählt', 'width' => 40, 'align' => 'R'],
        ];
        $rows = array_map(static fn(StocktakeRow $r, int $i): array => [
            'cells' => [$r->number, $r->name, $r->unit, ''],
            'rule'  => $i > 0,   // the head has its own line
        ], $sheet->rows, array_keys($sheet->rows));

        $pdf = self::document('Zählliste · Inventur ' . $stocktake->getId(), self::subtitle($stocktake), $issuer, $printedAt, '', [
            ['columns' => $columns, 'rows' => $rows, 'wrap' => 1, 'gapAfter' => 0],
        ]);

        // The table draws rules ABOVE its rows; the last row gets its closing one here, in the same look.
        return $pdf->drawColor(120, 120, 120)->lineWidth(0.2)->line(self::LEFT, $pdf->y(), self::LEFT + array_sum(array_column($columns, 'width')), $pdf->y());
    }

    public static function valuedList(Stocktake $stocktake, StocktakeSheet $sheet, string $issuer, string $printedAt): PdfDocument
    {
        $columns = [
            ['label' => 'Art.-Nr.', 'width' => 28],
            ['label' => 'Bezeichnung', 'width' => 74],
            ['label' => 'Einheit', 'width' => 16],
            ['label' => 'Menge', 'width' => 20, 'align' => 'R'],
            ['label' => 'Einstandswert', 'width' => 25, 'align' => 'R'],
            ['label' => 'Wert', 'width' => 25, 'align' => 'R'],
        ];
        $rows = array_map(static fn(StocktakeRow $r): array => ['cells' => [
            $r->number,
            $r->name . ($r->isCounted() ? '' : self::UNCOUNTED) . ($r->costPrice === null ? self::NO_COST : ''),
            $r->unit,
            QuantityFormat::of($r->quantity()),
            $r->costPrice !== null ? AmountFormat::of($r->costPrice) : '–',
            $r->value() !== null ? AmountFormat::of($r->value()) : '–',
        ]], $sheet->rows);
        $rows[] = ['cells' => ['', 'Total Warenwert ' . $sheet->value->currency, '', '', '', AmountFormat::of($sheet->value)], 'bold' => true, 'rule' => true];

        $notes = [];
        if ($sheet->counted < $sheet->total()) {
            $notes[] = ['cells' => ['¹ nicht gezählt — Menge laut Lager zum Zählzeitpunkt (' . ($sheet->total() - $sheet->counted) . ' Artikel)'], 'muted' => true];
        }
        if ($sheet->withoutCostPrice > 0) {
            $notes[] = ['cells' => ['² ohne Einstandswert — nicht im Total (' . $sheet->withoutCostPrice . ' Artikel)'], 'muted' => true];
        }
        $blocks = [['columns' => $columns, 'rows' => $rows, 'wrap' => 1, 'gapAfter' => 3]];
        if ($notes !== []) {
            $blocks[] = ['columns' => [['label' => '', 'width' => 188]], 'rows' => $notes, 'wrap' => 0, 'header' => false];
        }

        return self::document('Inventurliste · Inventur ' . $stocktake->getId(), self::subtitle($stocktake), $issuer, $printedAt, self::notice($stocktake), $blocks);
    }

    /** «inventurliste-inventur-4-per-2026-12-31.pdf» */
    public static function fileName(string $title, Stocktake $stocktake): string
    {
        return Naming::toSlug($title . ' Inventur ' . $stocktake->getId() . ' per ' . $stocktake->getCountTime()->format('Y-m-d')) . '.pdf';
    }

    /** What makes the list one NOT to hand on — '' for a valid closed list. */
    public static function notice(Stocktake $stocktake): string
    {
        return match (true) {
            $stocktake->isOpen()                   => 'Noch nicht abgeschlossen — die Werte können noch ändern.',
            $stocktake->isDiscarded()              => 'Verworfen — diese Inventur gilt nicht.',
            $stocktake->getReplacedById() !== null => 'Ersetzt durch Inventur ' . $stocktake->getReplacedById() . ' — diese Liste gilt nicht mehr.',
            default                                => '',
        };
    }

    private static function subtitle(Stocktake $stocktake): string
    {
        return $stocktake->scopeText() . ' · Zählzeitpunkt ' . $stocktake->getCountTime()->format('d.m.Y H:i')
            . ($stocktake->isBooked() ? ' · abgeschlossen ' . $stocktake->getSettledAt()?->format('d.m.Y H:i') . ' · ' . $stocktake->getSettledBy() : '');
    }

    /** @param list<array<string, mixed>> $blocks */
    private static function document(string $title, string $subtitle, string $issuer, string $printedAt, string $notice, array $blocks): PdfDocument
    {
        return PdfDocument::create($title, $issuer)->partial('pdf/report', [
            'title'     => $title,
            'subtitle'  => $subtitle,
            'issuer'    => $issuer,
            'printedAt' => $printedAt,
            'notice'    => $notice,
            'blocks'    => $blocks,
        ], 'Z77\Shared');
    }
}
