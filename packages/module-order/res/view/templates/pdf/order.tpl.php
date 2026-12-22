<?php
/**
 * PDF layout: the quote («Offerte») or the order confirmation («Auftragsbestätigung») of an order
 * (plan §10, step 8) — A4 portrait. One layout for both: the title comes from the controller,
 * chosen by the PHASE — `new` is a quote (`OrderPdf::orderTitle()`). The page: the mandator's
 * letterhead (module-mandator `pdf/letterhead`), the recipient — the invoice address debtor's
 * preview resolved — in the envelope window (kernel `pdf/addressWindow`), the title, the subject
 * in bold under it, the facts, the lines as a flowing table (kernel `pdf/table`) with the article
 * number in front of the text (a priced line's first text line bold, the description below —
 * the table's `lead`), the tax summary and the totals. NO payment part — the invoice
 * carries it at the booking print.
 *
 * Every amount is the PREVIEW's (`OrderService::preview()` → debtor's `InvoicingService::preview()`,
 * D11): the order computes nothing itself, and what the quote shows is what the booking print
 * will invoice (at the same service date). The rounding line of the preview is shown once, as
 * the «Rundung» row of the totals.
 *
 * A project that wants another look overrides THIS file under `override/`. Draws through `$pdf`
 * only — echoes nothing.
 *
 * @var \Z77\Shared\Pdf\PdfDocument $pdf
 * @var \Z77\Module\Order\Entities\SalesOrder $order
 * @var string $title  «Offerte 12» / «Auftragsbestätigung 12»
 * @var \Z77\Module\Debtor\Entities\Invoice $preview  the transient invoice of the order, lines loaded
 * @var array<string, string> $articleNumbers  order line id → article number (article lines only)
 * @var \Z77\Module\Mandator\Entities\Mandator|null $mandator
 * @var int $customerNumber  0 = none yet (a prospect — D9)
 * @var \DateTimeImmutable $today
 * @var callable $fmt  Money → «1'234.50»
 * @var bool $liableToVat  the preview was computed WITH VAT (`OrderPdf`: `Invoice::carriesVat()` —
 *                         the mandator's flag through debtor's `InvoicingService::chargesVat()`,
 *                         owner 2026-10-21) — false: no MWST column, no MWST rows, no «zzgl. /
 *                         inkl. MWST» fact (the same rule as debtor's `pdf/invoice`)
 * @var string|null $vatNote  the mandator's CURRENT «Hinweis ohne MWST» (owner 2026-10-22,
 *                            `Mandator::documentVatNote()`), printed under the total by debtor's
 *                            `pdf/documentSummary`; null with VAT or without a text
 * @var string $termsLabel  the label of the payment terms the preview applied («30 Tage netto»), the
 *                          fact «Konditionen»; '' = no fact (owner 2026-12-01)
 * @var string|null $termsText  the terms' document text in the document's language, printed under the
 *                              totals as debtor's `pdf/invoice` prints it; null without a text
 */
use Z77\Module\Debtor\Entities\LineType;
use Z77\Module\Vat\Entities\TaxRate;

$left  = 20.0;
$right = 190.0;
$width = $right - $left;

$pdf->onPageStart(static function ($pdf) use ($title, $left): void {
    if ($pdf->pageNo() > 1) {
        $pdf->font('', 8)->textColor(110)->text($left, 12, $title . '  ·  Seite ' . $pdf->pageNo() . ' von {nb}')->textColor(0);
        $pdf->setY(24);
    }
});
$pdf->onPageEnd(static function ($pdf) use ($title, $left, $width): void {
    $pdf->font('', 7.5)->textColor(110)->text($left, 284, $title . '  ·  Seite ' . $pdf->pageNo() . ' von {nb}', 'R', $width)->textColor(0);
});

$pdf->autoPageBreak(25)->addPage();

// ── letterhead and recipient ───────────────────────────────────────────
$pdf->partial('pdf/letterhead', ['mandator' => $mandator, 'x' => $left, 'y' => 12], 'Z77\\Module\\Mandator');
$pdf->partial('pdf/addressWindow', ['lines' => $preview->getAddress()->lines(), 'x' => $left, 'y' => 50], 'Z77\\Shared');

// ── title, subject and facts ───────────────────────────────────────────
$place = $mandator !== null && trim($mandator->getCity()) !== '' ? $mandator->getCity() . ', ' : '';
$pdf->font('', 9)->text($left, 92, $place . $today->format('d.m.Y'));
$pdf->font('B', 14)->text($left, 100, $title);
$y = 108;
if ($order->subjectLine() !== null) {
    // «Betreffname: Betreff» on one line (owner 2026-10-21, debtor's SubjectLabel::line()); no label = the subject alone.
    $y = $pdf->font('B', 10)->paragraph($left, 106.5, $width, $order->subjectLine(), 4.6) + 1.5;
}
$period = ($order->getServiceFrom() ?? $order->getOrderDate())->format('d.m.Y') . ($order->getServiceTo() !== null ? ' – ' . $order->getServiceTo()->format('d.m.Y') : '');
$facts  = [];
if ($customerNumber > 0) {
    $facts[] = ['Kundennummer', (string) $customerNumber];
}
$facts[] = ['Auftragsdatum', $order->getOrderDate()->format('d.m.Y')];
$facts[] = ['Leistung', $period];   // one word for goods and services (owner 2026-10-16: a project may word it its own way)
if ($liableToVat) {
    $facts[] = ['Preise', $order->priceMode()->value === 'gross' ? 'inkl. MWST' : 'zzgl. MWST'];
}
if ($termsLabel !== '') {
    // The invoice's «Zahlbar bis» has no date before the booking print — the terms by name instead (owner 2026-12-01).
    $facts[] = ['Konditionen', $termsLabel];
}
foreach ($facts as [$label, $value]) {
    $pdf->font('', 9)->textColor(110)->text($left, $y, $label)->textColor(0)->text($left + 32, $y, $value);
    $y += 4.4;
}

// ── the lines, then the summary under them in the same columns ─────────
// A GROUP (owner 2026-12-22, debtor's `LineGroups` — `pdf/invoice` prints it the same): its head prints
// its title bold (and the code eyebrow), no amount; after its last line a closing row «Total {Titel}»
// with the lines' sum, bold — computed here, never stored, outside the totals and VAT. A group without
// lines is a heading only.
$rows   = [];
$groups = \Z77\Module\Debtor\Invoicing\LineGroups::ofLines($preview->getLines());
foreach ($preview->getLines() as $line) {
    if ($line->type() === LineType::Rounding) {
        continue;   // shown once, as the «Rundung» row below
    }
    $isGroup = $line->type() === LineType::Group;
    $number = $articleNumbers[(string) $line->getSourceRef()] ?? '';
    $text   = ($number !== '' ? $number . '  ' : '') . $line->getText();
    $rows[] = [
        'cells'  => [
            $text,
            // Quantity and unit in two columns (owner 2026-10-19): the numbers right-aligned under each
            // other, the unit left beside them — one right-aligned «2 h» stood off «1 Stk.».
            $line->getQuantity() !== null ? rtrim(rtrim($line->getQuantity(), '0'), '.') : '',
            $line->getQuantity() !== null ? (string) $line->getUnit() : '',
            $line->getUnitPrice() !== null ? $fmt($line->getUnitPrice()) : '',
            $line->getDiscountPercent() > 0 ? TaxRate::formatPercent($line->getDiscountPercent()) . ' %' : '',
            $line->getTaxCode() !== null ? TaxRate::formatPercent((int) $line->getTaxRate()) . ' %' : '',
            $line->type()->isPriced() ? $fmt($line->getAmount()) : '',
        ],
        'indent' => $line->getParentLine() !== null ? 4 : 0,
        'bold'   => $isGroup,
        'lead'   => !$isGroup,   // the first line (the title) bold, the description below — text lines too (owner 2026-10-18/19)
        // The line code as an eyebrow above the text (owner 2026-11-12, e.g. the service date); null = none, no space.
        'eyebrow' => $line->getCode(),
    ];
    if (isset($groups[$line->getPosition()])) {
        $total  = $groups[$line->getPosition()];
        $rows[] = ['cells' => [$total['label'], '', '', '', '', '', $fmt($total['amount'])], 'bold' => true];
    }
}
// The line table of debtor's documents — the same columns, the discount column only when used, the
// VAT column only with VAT.
[$columns, $rows] = \Z77\Module\Debtor\Pdf\DocumentColumns::table($preview->getCurrency(), $rows, $liableToVat, static fn(string $t): float => $pdf->font('', 9)->textWidth($t));
$pdf->partial('pdf/table', [
    'x'       => $left,
    'y'       => $y + 6,
    'columns' => $columns,
    'rows'    => $rows,
], 'Z77\\Shared');
// Netto, the MWST rows (only with VAT), Rundung, Total — debtor's shared summary (the invoice's too) — and
// under the total the mandator's CURRENT no-VAT note (owner 2026-10-22; a transient preview has no snapshot).
$pdf->partial('pdf/documentSummary', ['document' => $preview, 'columns' => $columns, 'liableToVat' => $liableToVat, 'note' => $vatNote, 'fmt' => $fmt, 'x' => $left], 'Z77\\Module\\Debtor');

// ── terms ──────────────────────────────────────────────────────────────
// The terms' document text under the totals, as debtor's pdf/invoice prints it (owner 2026-12-01).
if ($termsText !== null && trim($termsText) !== '') {
    $pdf->ensureSpace(14);
    $pdf->font('', 9)->paragraph($left, $pdf->y() + 6, $width, $termsText, 4.4);
}
