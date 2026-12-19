<?php

namespace Z77\Module\Article\Pdf;

use Z77\Module\Article\Stock\QuantityFormat;
use Z77\Module\Article\Stock\StockAtList;
use Z77\Shared\Money\AmountFormat;
use Z77\Shared\Pdf\PdfDocument;

/**
 * «Bestand per Stichtag» as a PDF (P7b stage 6, board «Lager · 1» B7): this class only turns the list
 * into blocks of the kernel's shared report layout `Z77\Shared` `pdf/report` (running head, foot
 * with the time and «Seite x von n», the table) — the layout draws. The note «Arbeitsliste, nicht die
 * Jahresendliste …» stands above the table. Rendered on request, never stored.
 */
final class StockAtPdf
{
    /** The A4 text width of `pdf/report` (210 − 12 − 10 mm). */
    private const WIDTH = 188.0;

    public static function render(StockAtList $list, string $issuer): PdfDocument
    {
        $rows = [];
        foreach ($list->rows as $row) {
            $value  = $row->value();
            $rows[] = ['cells' => [
                $row->number,
                $row->name,
                $row->unit,
                QuantityFormat::of($row->figure->onHand),
                $row->costPrice !== null ? AmountFormat::of($row->costPrice) : '–',
                $value !== null ? AmountFormat::of($value) : '–',
            ]];
        }
        if ($rows === []) {
            $rows[] = ['cells' => ['', 'Kein Artikel gefunden.', '', '', '', ''], 'muted' => true];
        }
        $rows[] = ['cells' => ['', 'Total Warenwert ' . $list->currency, '', '', '', AmountFormat::of($list->total())], 'bold' => true, 'rule' => true];

        $line   = static fn(string $text, bool $muted, float $gap): array => ['columns' => [['label' => '', 'width' => self::WIDTH]], 'rows' => [['cells' => [$text], 'muted' => $muted]], 'header' => false, 'gapAfter' => $gap];
        $blocks = [$line($list->note(), false, 3), ['columns' => [
            ['label' => 'Art.-Nr.', 'width' => 26],
            ['label' => 'Bezeichnung', 'width' => 76],
            ['label' => 'Einheit', 'width' => 16],
            ['label' => 'Bestand', 'width' => 20, 'align' => 'R'],
            ['label' => 'Einstandswert', 'width' => 25, 'align' => 'R'],
            ['label' => 'Wert', 'width' => 25, 'align' => 'R'],
        ], 'rows' => $rows, 'wrap' => 1, 'gapAfter' => 3]];
        if ($list->missingNote() !== '') {
            $blocks[] = $line($list->missingNote(), true, 0);
        }

        return PdfDocument::create($list->title(), $issuer)->partial('pdf/report', [
            'title'     => $list->title(),
            'subtitle'  => 'Warengruppe: ' . ($list->groupPath !== '' ? mb_strimwidth($list->groupPath, 0, 90, '…') : 'alle') . ' · Lagerartikel',
            'issuer'    => $issuer,
            'printedAt' => $list->computedAt->format('d.m.Y H:i'),
            'blocks'    => $blocks,
        ], 'Z77\Shared');
    }
}
