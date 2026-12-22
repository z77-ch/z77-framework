<?php

/**
 * PDF facade harness (CLI) — `Z77\Shared\Pdf\PdfDocument` over the vendored
 * FPDF (kernel vendored/README.md), and the kernel's PDF partials.
 *
 * What is load-bearing here:
 *
 *   - the facade produces a PDF (header, page count, uncompressed text
 *     readable in the stream for the harness);
 *   - UTF-8 in, cp1252 out: umlauts survive, the Unicode minus of
 *     `AmountFormat` becomes a hyphen, a character cp1252 lacks is
 *     transliterated, never dropped and never a fatal;
 *   - a placed line (`text()`) NEVER breaks the page, a flowed block
 *     (`paragraph()`) does at the automatic margin, `ensureSpace()` breaks
 *     ahead of a block that must not split;
 *   - the QR code is drawn as vector rectangles from the facade's matrix
 *     (no image object), the Swiss cross on request;
 *   - a PDF partial draws and echoes nothing — stray output is refused;
 *   - the page hooks run per page and read the layout's bag;
 *   - the kernel's `pdf/table` flows over pages, repeats its header, leaves
 *     the cursor below; `pdf/addressWindow` places the lines in the window;
 *   - `rotatedText()` turns the text inside a saved graphics state (`q cm … Q`,
 *     balanced), a stamp drawn in the page-start hook lies under every page's
 *     content and is absent when the layout does not draw it (J);
 *   - a project's own fonts (`pdfConfig`, PDF-FONT-002, L): none configured = Helvetica and
 *     nothing embedded; a file stands behind a ROLE, whatever its weight; only the fonts used are
 *     embedded; widths and breaks are measured on the text that is drawn, substitutes included;
 *     `withCoreFont()` and the QR-bill's payment part stay in Helvetica; a wrong entry throws;
 *     the payment part stands on the SIX grid, measured from the operators (`withCellPadding(0)`, L16).
 *     the demo stamp (M): with `isDemo` in systemConfig every page of every file is stamped OVER
 *     its content, in any page size, also when files are joined; without it nothing changes.
 *     Fixture for L: `fixtures/pdf-fonts/` — Instrument Sans (OFL) from the backend's own web fonts,
 *     reduced to cp1252; the 700 has no «ü» on purpose. The real converter runs on it.
 *
 * Run: php tests/pdf.php
 * Needs the Composer autoloader (FPDF classmap, the kernel facade) and a
 * FileFinder for the partials — wired like the module harnesses, against
 * the real kernel package.
 */

require __DIR__ . '/../vendor/autoload.php';

use Z77\Core\DI;
use Z77\Core\Libraries\CacheManager;
use Z77\Core\Libraries\ConfigManager;
use Z77\Core\Libraries\FileFinder;
use Z77\Shared\Pdf\PdfDocument;
use Z77\Shared\Qr\QrCode;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  ok   {$label}\n";
    } else {
        $fail++;
        echo "  FAIL {$label}\n";
    }
}
function throws(callable $fn, string $class): bool
{
    try { $fn(); } catch (\Throwable $e) { return $e instanceof $class; }
    return false;
}

// ── a throwaway application root so the FileFinder resolves the kernel's partials ──
$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-pdf-' . getmypid();
define('ABS_BASE_PATH', $base);
define('DEBUG', false);
$write = function (string $rel, string $content) use ($base): void {
    $path = $base . '/' . $rel;
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, $content);
};
$rm = function (string $dir) use (&$rm): void {
    foreach (glob($dir . '/{,.}*', GLOB_BRACE) ?: [] as $f) {
        if (basename($f) === '.' || basename($f) === '..') { continue; }
        is_dir($f) ? $rm($f) : @unlink($f);
    }
    @rmdir($dir);
};
register_shutdown_function(static fn() => $rm($base));

$kernel = str_replace('\\', '/', dirname(__DIR__)) . '/packages/kernel';
// The FileFinder config the installer generates (ADR-036 split layout): the kernel's shared
// namespace and a harness namespace with its own templates (written in section E).
$write('config/vendor/fileFinder.inc.php', "<?php return ['resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'], 'namespaces' => [\n"
    . "'Z77\\\\Shared\\\\' => ['sourcePaths' => ['{$base}/override/z77/shared', '{$kernel}/shared']],\n'Harness\\\\' => ['sourcePaths' => ['{$base}/harness']],\n]];");
$write('var/cache/.keep', '');
$write('override/z77/shared/src/.keep', '');   // the project's tier, empty until section L

$wired = false;
$wire  = static function () use ($base, &$wired): void {
    if ($wired) { return; }
    DI::getInstance(true)
        ->set('CacheManager', CacheManager::class, true)
        ->set('FileFinder', fn($c) => new FileFinder($c->get('CacheManager')), true)
        ->set('ConfigManager', fn($c) => new ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true);
    DI::getCacheManager()->setCacheDir($base . '/var/cache');
    $wired = true;
};

echo "A. The document: header, pages, text in the stream\n";
$pdf   = PdfDocument::create('Harness', 'z77')->withoutCompression()->addPage();
$pdf->font('B', 14)->text(20, 20, 'Überschrift');
$bytes = $pdf->output();
check('A1 output() is a PDF with one page and the title set', str_starts_with($bytes, '%PDF-') && str_contains($bytes, '/Count 1') && str_contains($bytes, '(Harness)'));
check('A2 UTF-8 in, cp1252 out: the umlaut is the one cp1252 byte, readable in the uncompressed stream', str_contains($bytes, "(\xDCberschrift)"));
check('A3 A4 portrait by default — 210 × 297 mm', abs($pdf->pageWidth() - 210) < 0.01 && abs($pdf->pageHeight() - 297) < 0.01);

echo "B. Encoding: what cp1252 lacks is mapped or transliterated, never dropped, never fatal\n";
$enc = PdfDocument::create('e');
check('B1 the Unicode minus of AmountFormat becomes a hyphen; the en dash and the typographic quotes keep their cp1252 bytes',
    $enc->enc("\u{2212}1'234.50") === "-1'234.50" && $enc->enc('a – b') === "a \x96 b" && $enc->enc('«x»') === "\xABx\xBB");
check('B2 Ș (Romanian, QR-bill v2.3) is transliterated, not dropped; € is the cp1252 byte', in_array($enc->enc('Ștefan'), ['Stefan', '?tefan'], true) && $enc->enc('5 €') === "5 \x80");
check('B3 CJK does not throw and leaves a placeholder', is_string($enc->enc('日本')) && $enc->enc('日本') !== '');

echo "C. Page breaks: a placed line never breaks, a flowed block does, ensureSpace() breaks ahead\n";
$pdf = PdfDocument::create('breaks')->withoutCompression()->autoPageBreak(30)->addPage();
$pdf->font('', 9)->text(20, 290, 'foot');
check('C1 text() at y = 290 with a 30 mm break margin stays on page 1 — a placed line never triggers the writer\'s break', $pdf->pageNo() === 1 && abs($pdf->breakAt() - 267) < 0.01);
$y = $pdf->paragraph(20, 250, 100, str_repeat('Fliesstext der umbricht. ', 40), 4.5);
check('C2 paragraph() flows over the margin onto page 2 and answers the y below the block there', $pdf->pageNo() === 2 && $y > 0 && $y < 100);
$pdf->setY(200)->ensureSpace(80);
check('C3 ensureSpace(80) at y = 200 (break at 267) adds a page; at y = 100 it does not', $pdf->pageNo() === 3 && $pdf->setY(100)->ensureSpace(80)->pageNo() === 3);
$pdf->autoPageBreak(0);
check('C4 autoPageBreak(0) switches the break off: breakAt() is the page height', abs($pdf->breakAt() - 297) < 0.01);

echo "D. The QR code as vectors, the Swiss cross, the matrix of the facade\n";
$matrix = QrCode::matrix('SPC');
check('D1 QrCode::matrix() is a square of booleans with the finder pattern top-left (dark corner, light ring)', count($matrix) === count($matrix[0]) && $matrix[0][0] === true && $matrix[0][6] === true && $matrix[1][1] === false);
$pdf = PdfDocument::create('qr')->withoutCompression()->addPage();
$pdf->qrCode('SPC', 10, 10, 46, 'M', true);
$bytes = $pdf->output();
check('D2 the code is rectangles in the content stream (re … f), no image; the cross adds white fills', substr_count($bytes, ' re f') > 20 && !str_contains($bytes, '/Subtype /Image') && str_contains($bytes, '1.000 1.000 1.000 rg'));
check('D3 an empty payload is refused', throws(fn() => PdfDocument::create('x')->addPage()->qrCode('', 0, 0, 10), \InvalidArgumentException::class));

echo "E. Partials: draw, echo nothing; the hooks and the bag\n";
// A namespace is only known to the FileFinder when its `src/` exists — like a real package.
$write('harness/src/.keep', '');
$write('harness/res/view/templates/draws.tpl.php', '<?php $pdf->text(20, 20, "aus dem Partial: " . $greeting);');
$write('harness/res/view/templates/prints.tpl.php', '<?php echo "oops";');
$wire();
$pdf = PdfDocument::create('partials')->withoutCompression()->addPage()->partial('draws', ['greeting' => 'hallo'], 'Harness');
check('E1 a partial receives $pdf and its context and draws', str_contains($pdf->output(), '(aus dem Partial: hallo)'));
check('E2 a partial that prints is refused (LogicException naming it)', throws(fn() => PdfDocument::create('p')->addPage()->partial('prints', [], 'Harness'), \LogicException::class));
$seen = [];
$pdf  = PdfDocument::create('hooks')->withoutCompression()
    ->onPageStart(function ($pdf) use (&$seen) { $seen[] = 'start' . $pdf->pageNo(); })
    ->onPageEnd(function ($pdf) use (&$seen) { $seen[] = ($pdf->get('quiet') ? 'quiet' : 'end') . $pdf->pageNo(); });
$pdf->addPage()->addPage()->set('quiet', true)->output();
check('E3 the start hook runs per page, the end hook when a page is left and at output; the bag reaches the hooks', $seen === ['start1', 'end1', 'start2', 'quiet2']);

echo "F. The kernel partials: pdf/table flows and repeats its header, pdf/addressWindow places the block\n";
$rows = [];
for ($i = 1; $i <= 60; $i++) {
    $rows[] = ['cells' => ["Zeile {$i}" . ($i % 7 === 0 ? ' mit einem längeren Text, der in der ersten Spalte umbricht und zwei Zeilen braucht' : ''), (string) $i, '1.00'], 'indent' => $i % 5 === 0 ? 4 : 0];
}
$rows[] = ['cells' => ['Total', '', '60.00'], 'bold' => true, 'rule' => true];
$pdf = PdfDocument::create('table')->withoutCompression()->autoPageBreak(25)->addPage();
$pdf->partial('pdf/table', ['x' => 20, 'y' => 30, 'columns' => [['label' => 'Text', 'width' => 100], ['label' => 'Nr', 'width' => 20, 'align' => 'R'], ['label' => 'Betrag', 'width' => 30, 'align' => 'R']], 'rows' => $rows]);
$after = $pdf->y();
$bytes = $pdf->output();
check('F1 sixty rows flow over more than one page, the header row is repeated (one «Betrag» per page), the cursor is left below the last row',
    $pdf->pageNo() >= 2 && substr_count($bytes, '(Betrag)') === $pdf->pageNo() && $after > 30 && $after < $pdf->breakAt());
check('F2 the totals row and the wrapped rows are there', str_contains($bytes, '(Total)') && str_contains($bytes, '(60.00)') && str_contains($bytes, 'umbricht'));
$pdf = PdfDocument::create('window')->withoutCompression()->addPage();
$pdf->partial('pdf/addressWindow', ['lines' => ['Frau', 'Anna Ébauche', '', 'Rue du Lac 1', '1000 Lausanne']]);
check('F3 addressWindow: the lines at the window (y from 50), the empty one skipped, the cursor below the block', str_contains($pdf->output(), "(Anna \xC9bauche)") && abs($pdf->y() - (50 + 4 * 4.6)) < 0.01);

// `lead` (owner 2026-10-18): a document line's first text line bold, its description below in the row's style.
$pdf = PdfDocument::create('lead')->withoutCompression()->addPage();
$pdf->partial('pdf/table', ['x' => 20, 'y' => 30, 'header' => false, 'columns' => [['label' => 'Text', 'width' => 100], ['label' => 'Betrag', 'width' => 30, 'align' => 'R']], 'rows' => [
    ['cells' => ["Titelzeile\r\nBeschreibung eins\nBeschreibung zwei", '9.00'], 'lead' => true],
    ['cells' => ['Ohne lead', '1.00']],
]]);
$leadY = $pdf->y();
$bytes = $pdf->output();
$fontBefore = static function (string $bytes, string $needle): string {
    $at = strpos($bytes, $needle);
    return $at !== false && preg_match_all('/\/(F\d+) [\d.]+ Tf/', substr($bytes, 0, $at), $m) ? end($m[1]) : '';
};
check('F4 lead: the first line in the bold font, the description and the next row in the regular one; the row is three lines high',
    $fontBefore($bytes, '(Titelzeile)') !== '' && $fontBefore($bytes, '(Titelzeile)') !== $fontBefore($bytes, '(Beschreibung eins)')
    && $fontBefore($bytes, '(Beschreibung eins)') === $fontBefore($bytes, '(Ohne lead)') && str_contains($bytes, '(Beschreibung zwei)')
    && abs($leadY - (30 + (3 * 4.5 + 1) + (4.5 + 1))) < 0.01);

// An indented row (a sub-position) shifts its TEXT only — the other columns stay where they are
// (owner's booking print 2026-10-19: «2 h» of an indented line stood left of «1 Stk.»).
$pdf = PdfDocument::create('indent')->withoutCompression()->addPage();
$pdf->partial('pdf/table', ['x' => 20, 'y' => 30, 'header' => false, 'columns' => [['label' => 'Text', 'width' => 100], ['label' => 'Menge', 'width' => 25, 'align' => 'R'], ['label' => 'Betrag', 'width' => 30, 'align' => 'R']], 'rows' => [
    ['cells' => ['Oben', '2 h', '9.00'], 'lead' => true],
    ['cells' => ['Darunter', '2 h', '9.00'], 'lead' => true, 'indent' => 4],
    ['cells' => ['Text', '2 h', '9.00'], 'indent' => 4],
]]);
preg_match_all('/([\d.]+) [\d.]+ Td \(2 h\)/', $pdf->output(), $xs);
check('F5 indent: «2 h» of the indented rows (with and without lead) stands at the same x as the row above', count($xs[1]) === 3 && count(array_unique($xs[1])) === 1);

// One baseline per row (owner 2026-12-19): the wrapping text stands where paragraph() puts it, the
// one-line cells beside it at the same height — in every kind of row, at every size in use. Expected
// baselines from FPDF's own rule: box top + half the box + 0.3 × the font size.
$baselines = static function (string $bytes): array {
    preg_match_all('/[\d.]+ ([\d.]+) Td \(([a-z]\d)\)/', $bytes, $m);
    return array_combine($m[2], array_map(static fn(string $y): float => 297 - (float) $y * 25.4 / 72, $m[1]));
};
$levelTable = static function (float $size, float $line, ?int $wrap) use ($baselines): array {
    $pdf = PdfDocument::create('level')->withoutCompression()->addPage();
    $pdf->partial('pdf/table', ['x' => 20, 'y' => 30, 'header' => false, 'fontSize' => $size, 'lineHeight' => $line, 'wrap' => $wrap,
        'columns' => [['label' => 'Nr', 'width' => 20], ['label' => 'Text', 'width' => 100], ['label' => 'Betrag', 'width' => 30, 'align' => 'R']],
        'rows'    => [
            ['cells' => ['a1', 'b1', 'c1']],
            ['cells' => ['a2', $wrap === null ? 'b2' : "b2\nzweite Zeile", 'c2'], 'lead' => true],
            ['cells' => ['a3', 'b3', 'c3'], 'eyebrow' => '01.12.2026', 'indent' => 4, 'muted' => true],
            ['cells' => ['a4', 'b4', 'c4'], 'bold' => true, 'rule' => true],
        ]]);

    return [$baselines($pdf->output()), $pdf->y()];
};
$near  = static fn(float $a, float $b): bool => abs($a - $b) < 0.01;
$level = $plain = true;
foreach ([[9, 4.5], [8, 4.5], [8, 4]] as [$size, $line]) {
    $mm = $size * 25.4 / 72;
    [$at, $end] = $levelTable($size, $line, 1);
    $level = $level && count($at) === 12 && $near($at['b1'], 30 + 0.5 + $line / 2 + 0.3 * $mm)
        && $near($end, 30 + 5 * $line + 4 + 0.75 * $line + 0.8);   // five text lines, four rows, the eyebrow, the rule
    foreach ([1, 2, 3, 4] as $n) {
        $level = $level && $near($at["a{$n}"], $at["b{$n}"]) && $near($at["c{$n}"], $at["b{$n}"]);
    }
    [$at, $end] = $levelTable($size, $line, null);
    $plain = $plain && count($at) === 12 && $near($end, 30 + 4 * $line + 4 + 0.8);
    foreach ([1, 2, 3, 4] as $n) {
        $top = 30 + ($n - 1) * ($line + 1) + ($n === 4 ? 0.8 : 0.0);
        foreach (['a', 'b', 'c'] as $cell) {
            $plain = $plain && $near($at[$cell . $n], $top + 0.5 + 0.9 * $mm);
        }
    }
}
check('F7 with a wrapping column all cells of a row share the wrapping text\'s baseline (plain, lead, eyebrow, bold with a rule; 9 pt and 8 pt); the text and the row heights stay', $level);
check('F8 without a wrapping column the cells stand where they always stood, same row heights (9 pt and 8 pt)', $plain);

// The documents' line table (debtor's DocumentColumns, owner 2026-10-19 «Rabatt fehlt»): a discount
// column only when a row has one; without it the cell drops and the text takes the width.
$withD    = \Z77\Module\Debtor\Pdf\DocumentColumns::table('CHF', [['cells' => ['A', '1', 'Stk.', '10.00', '5 %', '8.1 %', '9.50']], ['cells' => ['Netto', '', '', '', '', '', '9.50']]]);
$withoutD = \Z77\Module\Debtor\Pdf\DocumentColumns::table('CHF', [['cells' => ['A', '1', 'Stk.', '10.00', '', '8.1 %', '10.00']]]);
check('F6 document columns: «Rabatt» with a discount (7 columns, text 76 mm), none without (6 columns, text 88 mm, the cell dropped); both 168 mm wide',
    count($withD[0]) === 7 && $withD[0][4]['label'] === 'Rabatt' && $withD[0][0]['width'] === 76 && $withD[1][0]['cells'][4] === '5 %'
    && count($withoutD[0]) === 6 && $withoutD[0][0]['width'] === 88 && $withoutD[1][0]['cells'] === ['A', '1', 'Stk.', '10.00', '8.1 %', '10.00']
    && array_sum(array_column($withD[0], 'width')) === array_sum(array_column($withoutD[0], 'width')));
// Without VAT (owner 2026-10-21: the mandator is not liable): the MWST column drops like the discount
// column, the text takes its width; fit() cuts summary rows to the columns the lines chose.
$noVat = \Z77\Module\Debtor\Pdf\DocumentColumns::table('CHF', [['cells' => ['A', '1', 'Stk.', '10.00', '', '', '10.00']]], false);
$noVatSummary = \Z77\Module\Debtor\Pdf\DocumentColumns::fit($noVat[0], [['cells' => ['Netto', '', '', '', '', '', '10.00']]]);
check('F6b document columns without VAT: no «MWST» (5 columns, text 102 mm, still 168 mm wide); a summary row fitted to them keeps text and amount',
    count($noVat[0]) === 5 && !in_array('MWST', array_column($noVat[0], 'label'), true) && $noVat[0][0]['width'] === 102
    && $noVat[1][0]['cells'] === ['A', '1', 'Stk.', '10.00', '10.00'] && array_sum(array_column($noVat[0], 'width')) === array_sum(array_column($withD[0], 'width'))
    && $noVatSummary[0]['cells'] === ['Netto', '', '', '', '10.00']);
// The unit column is never cut (owner 2026-10-21: «.25Std» printed as «.2…»): it widens to the
// widest unit of the rows, MEASURED in the table's 9 pt font by the layout's `$measure`; the text
// column gives the room, the table stays 168 mm. Without a measure an estimate per character stands in.
$measure = static fn(string $t): float => $pdf->font('', 9)->textWidth($t);
$units   = ['Std.', 'Betrag', '.25Std', 'Stk.', 'km', '100m', '¼ Std.', 'Pauschale', 'Kilowattstunde'];
$short   = \Z77\Module\Debtor\Pdf\DocumentColumns::table('CHF', [['cells' => ['A', '1', 'Stk.', '10.00', '', '8.1 %', '10.00']]], true, $measure);
$long    = \Z77\Module\Debtor\Pdf\DocumentColumns::table('CHF', [['cells' => ['A', '1', '.25Std', '10.00', '', '8.1 %', '10.00']], ['cells' => ['B', '2', 'Betrag', '1.00', '', '8.1 %', '2.00']]], true, $measure);
$fits    = array_reduce($units, fn(bool $ok, string $u) => $ok && \Z77\Module\Debtor\Pdf\DocumentColumns::unitWidth([$u], $measure) - 3 >= $measure($u), true);
check('F6c the unit column, measured: «Stk.» keeps 10 mm; «.25Std» / «Betrag» widen it, the text column narrower by the same (168 mm kept); every imported unit and a 14-character one fit inside the padding; an absurd unit is capped at 34 mm; the estimate without a measure keeps «Stk.» at 10',
    $short[0][2]['width'] === 10 && $long[0][2]['width'] > 10 && $long[0][0]['width'] === $short[0][0]['width'] - ($long[0][2]['width'] - 10)
    && array_sum(array_column($long[0], 'width')) === array_sum(array_column($short[0], 'width')) && $fits
    && \Z77\Module\Debtor\Pdf\DocumentColumns::unitWidth([str_repeat('W', 16)], $measure) === 34
    && \Z77\Module\Debtor\Pdf\DocumentColumns::unitWidth(['Stk.']) === 10 && \Z77\Module\Debtor\Pdf\DocumentColumns::unitWidth(['.25Std']) > 10);


// ── G: the shared report layout (FIN-PDF-001) ─────────────────────────────────────────────
$cols = [['label' => 'Konto', 'width' => 20], ['label' => 'Bezeichnung', 'width' => 130], ['label' => 'Betrag', 'width' => 30, 'align' => 'R']];
$many = [];
for ($i = 0; $i < 90; $i++) {
    $many[] = ['cells' => [(string) (1000 + $i), 'Konto ' . $i, '1.00']];
}
$report = PdfDocument::create('Bilanz')->withoutCompression()->partial('pdf/report', [
    'title'     => 'Bilanz',
    'subtitle'  => 'Geschäftsjahr 2026 · per 31.12.2026',
    'issuer'    => 'Muster AG',
    'printedAt' => '10.10.2026 12:27',
    'notice'    => 'Aktiven ≠ Passiven — Differenz 12.00',
    'blocks'    => [
        ['title' => 'Aktiven', 'columns' => $cols, 'rows' => $many],
        ['columns' => $cols, 'rows' => [['cells' => ['', 'Total Aktiven', '90.00'], 'bold' => true, 'rule' => true]]],
    ],
]);
$bytes = $report->output();
check('G1 report: a PDF, more than one page for 90 rows, the head on every page', str_starts_with($bytes, '%PDF') && $report->pageNo() >= 2 && substr_count($bytes, '(Muster AG)') === $report->pageNo());
check('G2 report: the page count is resolved («Seite 1 von n», no {nb} left), the printed-at line and the notice are there', !str_contains($bytes, '{nb}') && str_contains($bytes, '(Seite 1 von ' . $report->pageNo() . ')') && str_contains($bytes, '(Gedruckt 10.10.2026 12:27)') && str_contains($bytes, 'Differenz 12.00'));
check('G3 report: the block title and the total are drawn', str_contains($bytes, '(Aktiven)') && str_contains($bytes, '(Total Aktiven)'));


// ── H: the balance sheet through the shared layout (FIN-PDF-001 step 2) ───────────────────
spl_autoload_register(static function (string $class): void {
    $prefix = 'Z77\\Module\\Financial\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/../packages/module-financial/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
$chf   = static fn(string $d) => \Z77\Shared\Money\Money::fromDecimal($d, 'CHF');
$year  = new \Z77\Module\Financial\Entities\FiscalYear('2026', new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-12-31'));
$range = new \Z77\Module\Financial\Reports\ReportRange($year, new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-12-31'));
$line  = static fn(string $n, string $name, int $depth, bool $group, string $amount) => new \Z77\Module\Financial\Reports\StatementLine($n, $name, $depth, $group, $chf($amount));
$sheet = new \Z77\Module\Financial\Reports\BalanceSheet(
    $range,
    new \Z77\Module\Financial\Reports\StatementSection('Aktiven', [$line('1', 'Aktiven', 0, true, '100.00'), $line('1020', 'Bankguthaben', 3, false, '100.00')], $chf('100.00')),
    new \Z77\Module\Financial\Reports\StatementSection('Fremdkapital', [], $chf('0.00')),
    new \Z77\Module\Financial\Reports\StatementSection('Eigenkapital', [], $chf('0.00')),
    $chf('100.00'),
);
// The comparison as the controller builds it (balanceComparison), here for two years — the
// older one an empty sheet, so every amount cell of that column is empty.
$C     = \Z77\Module\Financial\Reports\StatementComparison::class;
$sheetCmp = new $C(['2026', '2025'], [
    $C::block('Aktiven', [$sheet->assets, null], 'Total Aktiven', [$sheet->assets->total, null]),
    $C::block('Fremdkapital', [$sheet->liabilities, null], 'Total Fremdkapital', [$sheet->liabilities->total, null]),
    $C::block('Eigenkapital', [$sheet->equity, null], 'Total Eigenkapital', [$sheet->totalEquity(), null], [['label' => 'Jahresgewinn 2026', 'amounts' => [$sheet->result, null]]]),
    ['title' => '', 'rows' => [], 'extra' => [], 'totalLabel' => 'Total Passiven', 'totals' => [$sheet->totalLiabilitiesAndEquity(), null]],
]);
$bytes = \Z77\Module\Financial\Pdf\ReportPdf::balanceSheet($sheet, $sheetCmp, 'Muster AG', '10.10.2026 12:27')->withoutCompression()->output();
check('H1b balance sheet PDF over two years: one amount column per year, headed by the year code', str_contains($bytes, '(2026)') && str_contains($bytes, '(2025)') && !str_contains($bytes, '(Betrag)'));
check('H1 balance sheet PDF: title, range, the account line, the totals, no fault notice (balanced)', str_starts_with($bytes, '%PDF') && str_contains($bytes, '(Bilanz)') && str_contains($bytes, 'per 31.12.2026') && str_contains($bytes, '(Bankguthaben)') && str_contains($bytes, '(Total Aktiven)') && str_contains($bytes, '(Jahresgewinn 2026)') && str_contains($bytes, '(Total Passiven)') && !str_contains($bytes, 'Differenz'));
check('H2 file name kebab-case', \Z77\Module\Financial\Pdf\ReportPdf::fileName('Bilanz', '2026', '2026-12-31') === 'bilanz-2026-per-2026-12-31.pdf');

$income = new \Z77\Module\Financial\Reports\IncomeStatement(
    new \Z77\Module\Financial\Reports\StatementSection('Ertrag', [$line('3400', 'Dienstleistungserlöse', 0, false, '500.00')], $chf('500.00')),
    new \Z77\Module\Financial\Reports\StatementSection('Aufwand', [$line('6500', 'Büromaterial', 0, false, '200.00')], $chf('200.00')),
);
$incomeCmp = new $C(['2026'], [
    $C::block('Ertrag', [$income->revenue], 'Total Ertrag', [$income->revenue->total]),
    $C::block('Aufwand', [$income->expense], 'Total Aufwand', [$income->expense->total]),
    ['title' => '', 'rows' => [], 'extra' => [], 'totalLabel' => 'Gewinn (Ertrag − Aufwand)', 'totals' => [$income->result()]],
]);
$bytes = \Z77\Module\Financial\Pdf\ReportPdf::incomeStatement($incomeCmp, $range, 'Muster AG', '10.10.2026 12:27')->withoutCompression()->output();
check('H3 income statement PDF: title, the range «01.01.2026 – 31.12.2026», both totals, the result 300.00 as «Gewinn»', str_contains($bytes, '(Erfolgsrechnung)') && str_contains($bytes, '01.01.2026') && str_contains($bytes, '(Total Ertrag)') && str_contains($bytes, '(Total Aufwand)') && str_contains($bytes, 'Gewinn \\(Ertrag') && str_contains($bytes, '(300.00)'));
check('H4 file name of a range: «von … bis»', \Z77\Module\Financial\Pdf\ReportPdf::fileName('Erfolgsrechnung', '2026', '2026-12-31', '2026-01-01') === 'erfolgsrechnung-2026-von-2026-01-01-bis-2026-12-31.pdf');

$long  = str_repeat('Sehr lange Kontobezeichnung ', 6);
$trial = new \Z77\Module\Financial\Reports\TrialBalance(
    [new \Z77\Module\Financial\Reports\AccountBalance(1, '1020', $long, \Z77\Module\Financial\Entities\AccountType::Asset, $chf('500.00'), $chf('200.00'))],
    $chf('500.00'), $chf('200.00'), $chf('300.00'), $chf('0.00'),
);
$doc   = \Z77\Module\Financial\Pdf\ReportPdf::trialBalance($trial, $range, 'Muster AG', '10.10.2026 12:27')->withoutCompression();
$bytes = $doc->output();
check('H5 trial balance PDF: title, the account, the totals row; balanced → no notice', str_contains($bytes, '(Saldobilanz)') && str_contains($bytes, '(1020)') && str_contains($bytes, '(Total)') && str_contains($bytes, '(500.00)') && !str_contains($bytes, 'Soll ='));
check('H6 the NAME column wraps (`wrap` => 1), not the account number: the long name is drawn over several lines', preg_match_all('/\(([^)]*Kontobezeichnung[^)]*)\)/', $bytes) >= 3);

$cmp = \Z77\Module\Financial\Reports\StatementComparison::block('Aktiven', [
    new \Z77\Module\Financial\Reports\StatementSection('Aktiven', [$line('1', 'Aktiven', 0, true, '150.00'), $line('1100', 'Debitoren', 3, false, '50.00'), $line('1020', 'Bank', 3, false, '100.00')], $chf('150.00')),
    new \Z77\Module\Financial\Reports\StatementSection('Aktiven', [$line('1', 'Aktiven', 0, true, '80.00'), $line('1000', 'Kasse', 3, false, '80.00')], $chf('80.00')),
    null,
], 'Total Aktiven', [$chf('150.00'), $chf('80.00'), null]);
check('H9 comparison: lines of every year merged by number, in chart order (1, 1000, 1020, 1100), an account missing in a year is an empty cell, a missing year is null throughout',
    array_column($cmp['rows'], 'number') === ['1', '1000', '1020', '1100']
    && $cmp['rows'][1]['amounts'][0] === null && $cmp['rows'][1]['amounts'][1]->toDecimal() === '80.00'
    && $cmp['rows'][0]['amounts'][2] === null && $cmp['totals'][2] === null);

$doc = PdfDocument::create('fit')->withoutCompression()->addPage()->font('', 9);
check('H7 fit(): a short text is unchanged, a long one is cut to the width and ends in «…»', $doc->fit('Kasse', 40) === 'Kasse' && str_ends_with($doc->fit($long, 40), '…') && $doc->textWidth($doc->fit($long, 40)) <= 40);
$bytes = PdfDocument::create('nowrap')->withoutCompression()->partial('pdf/report', ['title' => 'T', 'blocks' => [['columns' => $cols, 'rows' => [['cells' => ['1', $long . $long, '1.00']]], 'wrap' => null]]])->output();
check('H8 `wrap` null: the long name is ONE line ending in «…» (cp1252 0x85), the left margin is 12 mm', preg_match_all('/\(([^)]*Kontobezeichnung[^)]*)\)/', $bytes) === 1 && str_contains($bytes, "\x85)"));

// ── I. sections: several documents in one file (2026-10-10, the booking print of a batch of invoices) ──
// Each «document» sets its hooks BEFORE its first addPage() (as a layout does), numbers its own
// pages and gets exactly one footer per page — never the next document's footer on its last page.
$sections = PdfDocument::create('sections')->withoutCompression();
foreach ([['A', 2], ['B', 3], ['C', 1]] as [$name, $pages]) {
    $sections->startSection();
    $check0 = $sections->get('marker');   // the bag starts empty per section
    $sections->set('marker', $name);
    $sections->onPageEnd(static fn(PdfDocument $p) => $p->font('', 8)->text(20, 284, 'Fuss ' . $p->get('marker') . ' ' . $p->sectionPageNo() . '/' . $p->sectionPageCount()));
    for ($i = 0; $i < $pages; $i++) {
        $sections->addPage()->font('', 10)->text(20, 30, "Dok {$name}");
    }
}
$bytes = $sections->output();
check('I1 sections: 6 pages in the file, each document counts its own pages (A 1/2 2/2, B 1/3 … 3/3, C 1/1), no alias left',
    $sections->pageNo() === 6 && str_contains($bytes, '(Fuss A 2/2)') && str_contains($bytes, '(Fuss B 1/3)') && str_contains($bytes, '(Fuss B 3/3)') && str_contains($bytes, '(Fuss C 1/1)') && !str_contains($bytes, '{nb'));
check('I2 sections: exactly one footer per page, each from its own document (no B footer on A\'s last page), the bag empty at each start',
    substr_count($bytes, '(Fuss ') === 6 && substr_count($bytes, '(Fuss A ') === 2 && substr_count($bytes, '(Fuss B ') === 3 && $check0 === null);
$single = PdfDocument::create('one')->withoutCompression();
$single->onPageEnd(static fn(PdfDocument $p) => $p->text(20, 284, 'S ' . $p->sectionPageNo() . ' von ' . $p->sectionPageCount() . ' / {nb}'));
$single->addPage()->addPage();
check('I3 a single document needs no startSection(): sectionPageNo() = pageNo(), sectionPageCount() = {nb}', str_contains($single->output(), '(S 2 von 2 / 2)'));

// ── J. rotated text: the diagonal stamp (owner 2026-10-13, the «VORSCHAU» of the invoice preview) ──
// Drawn like the invoice layout does it: in the page-start hook, only while the document is a preview.
$stamped = static function (bool $preview): array {
    $doc = PdfDocument::create('stamp')->withoutCompression();
    $doc->onPageStart(static function (PdfDocument $p) use ($preview): void {
        if ($preview) {
            $p->font('B', 110)->textColor(228)->rotatedText($p->pageWidth() / 2, $p->pageHeight() / 2, 'VORSCHAU', 45)->textColor(0);
        }
    });
    $doc->autoPageBreak(30)->addPage()->font('', 10)->text(20, 30, 'Inhalt 1')->addPage()->font('', 10)->text(20, 30, 'Inhalt 2');
    preg_match_all('/stream\n(.*?)\nendstream/s', $doc->output(), $m);
    // The page content streams only (the font and info objects carry no «Inhalt»).
    return array_values(array_filter($m[1], static fn(string $s) => str_contains($s, '(Inhalt ')));
};
$pages = $stamped(true);
// cos 45° = sin 45° = 0.70711; the page centre 105 / 148.5 mm = 297.64 / ~420.94 pt from the bottom-left
// (the last digit of y follows the float of pageHeight() / 2).
$rotation = '/q 0\.70711 0\.70711 -0\.70711 0\.70711 297\.64 420\.9\d cm 1 0 0 1 -297\.64 -420\.9\d cm\s+q [\d.]+ g BT [^\n]*\(VORSCHAU\) Tj ET Q\s+Q\s/';
check('J1 rotatedText(): the rotation matrix (45°, about the page centre) is in the stream inside a saved state, followed by the text',
    count($pages) === 2 && preg_match($rotation, $pages[0]) === 1);
check('J2 q / Q balanced on every page — the rotation does not leak into the content drawn after it',
    $pages !== [] && array_filter($pages, static fn(string $s) => preg_match_all('/(?<!\S)q(?!\S)/', $s) !== preg_match_all('/(?<!\S)Q(?!\S)/', $s)) === []);
check('J3 every page of a two-page preview carries the stamp, BEFORE its content (drawn under it)',
    count(array_filter($pages, static fn(string $s) => substr_count($s, '(VORSCHAU)') === 1 && strpos($s, '(VORSCHAU)') < strpos($s, '(Inhalt '))) === 2);
$final = $stamped(false);
check('J4 a final document carries no stamp and no rotation', count($final) === 2 && !str_contains(implode('', $final), 'VORSCHAU') && !str_contains(implode('', $final), ' cm'));
$c = PdfDocument::create('c')->addPage()->setXY(33, 44);
$c->font('B', 40)->rotatedText(105, 148.5, 'KOPIE', 30);
check('J5 rotatedText() leaves the cursor where it was', abs($c->x() - 33) < 0.01 && abs($c->y() - 44) < 0.01);

// ── K. PdfConcat — files of the writer joined page for page (ADR-054 decision 25: «Alle als ein PDF» of archived files) ──
echo "K. PdfConcat\n";
$k1 = PdfDocument::create('Eins');
$k1->addPage()->text(20, 20, 'Datei eins, Seite 1');
$k1->addPage()->text(20, 20, 'Datei eins, Seite 2');
$k2 = PdfDocument::create('Zwei', '', 'L', 'A5');
$k2->addPage()->text(20, 20, 'Datei zwei')->qrCode('z77', 20, 40, 30);
$k1Bytes = $k1->withoutCompression()->output();
$k2Bytes = $k2->output();
$kJoined = \Z77\Shared\Pdf\PdfConcat::of([$k1Bytes, $k2Bytes], 'Dokumente 1 bis 2');
preg_match_all('/\/MediaBox \[([0-9. ]+)\]/', $kJoined, $kBoxes);
check('K1 two files → one: three pages in input order, the stream bytes untouched (the uncompressed text of file one is there as written), the title in the new info',
    substr_count($kJoined, "/Type /Page\n") === 3 && str_contains($kJoined, '(Datei eins, Seite 1) Tj') && strpos($kJoined, '(Datei eins, Seite 2)') < strlen($kJoined)
    && str_contains($kJoined, '/Count 3') && str_contains($kJoined, '/Title <FEFF') && str_starts_with($kJoined, '%PDF-1.'));
check('K2 a page keeps its own size: the A5 landscape page of file two carries its MediaBox (the new page tree defaults to none of them)',
    in_array('0 0 595.28 420.94', $kBoxes[1], true) && in_array('0 0 595.28 841.89', $kBoxes[1], true));
check('K3 the result is in the writer\'s shape again (a classic xref that PdfConcat reads back), and it refuses what is not: no input, no PDF, a cut file',
    substr_count(\Z77\Shared\Pdf\PdfConcat::of([$kJoined, $k2Bytes]), "/Type /Page\n") === 4
    && (function () use ($k1Bytes): bool {
        foreach ([[], ['kein PDF'], [substr($k1Bytes, 0, -20)]] as $bad) {
            try { \Z77\Shared\Pdf\PdfConcat::of($bad); return false; } catch (\InvalidArgumentException) {}
        }
        return true;
    })());

// ── L. The project's own fonts (PDF-FONT-002) ─────────────────────────────
echo "L. The project's own fonts: roles, fallbacks, widths, substitutes, the pinned payment part, refusals\n";
$fontDir = $base . '/override/z77/shared/' . \Z77\Shared\Pdf\PdfFonts::DIR;
mkdir($fontDir, 0777, true);
$made = [];
foreach ([400, 500, 600, 700] as $cut) {
    $made[$cut] = \Z77\Shared\Pdf\PdfFontConverter::convert(__DIR__ . "/fixtures/pdf-fonts/instrument-sans-{$cut}.ttf", $fontDir, "sans-{$cut}");
}
$definition = static fn(string $name): array => json_decode((string) file_get_contents("{$fontDir}/{$name}.json"), true);
check('L1 the converter writes definition and font file and names what the font lacks: «²» in both, «ü» only in the 700',
    is_file($made[700]['font']) && $definition('sans-700')['enc'] === 'cp1252' && $definition('sans-700')['file'] === 'sans-700.z'
    && in_array('²', $made[400]['missing'], true) && !in_array('ü', $made[400]['missing'], true)
    && in_array('ü', $made[700]['missing'], true) && in_array(0xFC, $definition('sans-700')['missing'], true));

/** The project writes its pdfConfig; a fresh container, so nothing cached of the previous one answers. */
$configure = static function (mixed $fonts) use ($write, $base): void {
    $write('override/z77/shared/src/Config/pdfConfig.inc.php', '<?php return ' . var_export(['fonts' => $fonts], true) . ';');
    DI::getInstance(true)
        ->set('CacheManager', CacheManager::class, true)
        ->set('FileFinder', fn($c) => new FileFinder($c->get('CacheManager')), true)
        ->set('ConfigManager', fn($c) => new ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true);
    DI::getCacheManager()->setCacheDir($base . '/var/cache');
};
/** The PostScript name of the font $needle is drawn in (the last `Tf` before it, through the page's resources). */
$fontOf = static function (string $bytes, string $needle) use ($fontBefore): string {
    $tag = $fontBefore($bytes, $needle);
    if ($tag === '' || preg_match('/\/' . $tag . ' (\d+) 0 R/', $bytes, $ref) !== 1 || preg_match('/\n' . $ref[1] . ' 0 obj\n(.*?)endobj/s', $bytes, $object) !== 1) {
        return '';
    }
    return preg_match('/\/BaseFont \/([\w+-]+)/', $object[1], $name) === 1 ? $name[1] : '';
};
$roles = static function (): string {
    $pdf = PdfDocument::create('roles')->withoutCompression()->addPage();
    foreach (['' => 'normal', 'B' => 'stark', 'I' => 'kursiv', 'BI' => 'starkkursiv', 'M' => 'dritter'] as $style => $text) {
        $pdf->font($style, 10)->text(20, 20, $text);
    }
    return $pdf->mono(10)->text(20, 20, 'fest')->output();
};

$configure([]);
$bytes = $roles();
check('L2 no font configured: Helvetica as before, nothing embedded; the third cut and mono are its regular',
    !str_contains($bytes, '/FontFile2') && $fontOf($bytes, '(normal)') === 'Helvetica' && $fontOf($bytes, '(stark)') === 'Helvetica-Bold'
    && $fontOf($bytes, '(kursiv)') === 'Helvetica-Oblique' && $fontOf($bytes, '(starkkursiv)') === 'Helvetica-BoldOblique'
    && $fontOf($bytes, '(dritter)') === 'Helvetica' && $fontOf($bytes, '(fest)') === 'Helvetica');

$configure(['text' => 'sans-400', 'strong' => 'sans-700', 'accent' => 'sans-500', 'mono' => 'sans-600']);
$bytes = $roles();
check('L3 every role in its own file, embedded; without italic cuts «I» is the text font and «BI» the strong one',
    str_ends_with($fontOf($bytes, '(normal)'), 'InstrumentSans-Regular') && str_ends_with($fontOf($bytes, '(stark)'), 'InstrumentSans-Bold')
    && str_ends_with($fontOf($bytes, '(dritter)'), 'InstrumentSans-Medium') && str_ends_with($fontOf($bytes, '(fest)'), 'InstrumentSans-SemiBold')
    && str_ends_with($fontOf($bytes, '(kursiv)'), 'InstrumentSans-Regular') && str_ends_with($fontOf($bytes, '(starkkursiv)'), 'InstrumentSans-Bold')
    && preg_match_all('/\/FontFile2 /', $bytes) === 4 && !str_contains($bytes, 'Helvetica'));
$one = PdfDocument::create('one')->withoutCompression()->addPage()->text(20, 20, 'nur Text')->output();
check('L4 only the fonts a document uses are embedded: one role drawn, one font file', preg_match_all('/\/FontFile2 /', $one) === 1);

// The pair alone, and ANY file behind either role: a role is a use, not a weight (studio brief 2026-12-15).
$configure(['text' => 'sans-700', 'strong' => 'sans-400']);
$bytes = $roles();
check('L5 the required pair is enough and takes arbitrary files — the heavier one behind the text, the lighter behind «B»; accent and mono fall back to the text font',
    str_ends_with($fontOf($bytes, '(normal)'), 'InstrumentSans-Bold') && str_ends_with($fontOf($bytes, '(stark)'), 'InstrumentSans-Regular')
    && str_ends_with($fontOf($bytes, '(dritter)'), 'InstrumentSans-Bold') && str_ends_with($fontOf($bytes, '(fest)'), 'InstrumentSans-Bold')
    && preg_match_all('/\/FontFile2 /', $bytes) === 2);

$configure(['text' => 'sans-400', 'strong' => 'sans-700']);
$pdf     = PdfDocument::create('widths')->withoutCompression()->addPage()->font('', 10);
$widths  = $definition('sans-400')['cw'];
$wanted  = array_sum(array_map(static fn(string $c): float => (float) $widths[ord($c)], str_split("Gr\xF6sse"))) * (10 / 72 * 25.4) / 1000;
$regular = $pdf->textWidth('Grösse');
$flow    = str_repeat('Fliesstext mit 25 m² Fläche und ± Toleranz. ', 12);
$counted = $pdf->lineCount($flow, 80);
$drawn   = (int) round(($pdf->paragraph(20, 20, 80, $flow, 5) - 20) / 5);
$cut     = $pdf->fit('Ein Titel, der für diese Spalte zu lang ist', 40);
check('L6 widths are the embedded font\'s, lineCount() counts the lines paragraph() draws, fit() cuts by them', abs($regular - $wanted) < 0.001
    && abs($regular - $pdf->font('B', 10)->textWidth('Grösse')) > 0.01 && $counted === $drawn && $counted > 5
    && str_ends_with($cut, '…') && $pdf->font('', 10)->textWidth($cut) <= 40);

$pdf   = PdfDocument::create('missing')->withoutCompression()->addPage();
$plain = $pdf->font('', 10)->text(20, 20, 'Müller 12 m²')->enc('Müller 12 m²');
$bold  = $pdf->font('B', 10)->text(20, 30, 'Müller 12 m²')->enc('Müller 12 m²');
$apart = abs($pdf->textWidth('ü') - $pdf->textWidth('ue'));
$signs = $pdf->font('', 10)->enc('Šik ‰');
$bytes = $pdf->output();   // closes the document: no font can be selected on it any more
check('L7 a character the font lacks prints as its plain spelling, per font: «ü» stays in the text font and is «ue» in the strong one, «²» is «2» in both; measured as drawn',
    $plain === "M\xFCller 12 m2" && $bold === 'Mueller 12 m2' && str_contains($bytes, "(M\xFCller 12 m2)") && str_contains($bytes, '(Mueller 12 m2)')
    && $apart < 0.0001);
check('L8 … an accented letter its base letter, a sign without any spelling «?»', $signs === 'Sik ?');

// The payment part: Helvetica for all of it, the project's font before, after and in the footer.
$slip = static function (PdfDocument $pdf, string $info = 'Rechnung 3139, 12 m²'): void {
    $bill = new class {
        public function creditor(): array { return ['name' => 'Muster AG', 'street' => 'Musterstrasse', 'house_no' => '1', 'zip' => '8000', 'city' => 'Zürich']; }
        public function debtor(): ?array { return null; }
        public function formattedAccount(): string { return 'CH44 3199 9123 0008 8901 2'; }
        public function formattedReference(): string { return '21 00000 00003 13947 14300 09017'; }
        public function payload(): string { return "SPC\n0200\n1"; }
    };
    $payment = new class ($info) {
        public function __construct(private string $info) {}
        public function getReferenceType(): string { return 'QRR'; }
        public function getMessage(): string { return $this->info; }
    };
    $document = new class ($payment) {
        public function __construct(private object $payment) {}
        public function getPayment(): object { return $this->payment; }
        public function getGrossTotal(): \Z77\Shared\Money\Money { return \Z77\Shared\Money\Money::of(123450, 'CHF'); }
        public function getCurrency(): string { return 'CHF'; }
    };
    include __DIR__ . '/../packages/module-debtor/res/view/templates/pdf/qrBill.tpl.php';
};
$pdf = PdfDocument::create('slip')->withoutCompression()->onPageEnd(fn(PdfDocument $p) => $p->font('', 7)->text(20, 290, 'Fusszeile'))->addPage();
$pdf->font('B', 9)->text(20, 20, 'davor');
$slip($pdf);
$pdf->text(20, 100, 'danach');
$bytes = $pdf->output();
check('L9 the payment part is Helvetica throughout (its «²» too), the text before and after it and the footer are the project\'s',
    $fontOf($bytes, '(Empfangsschein)') === 'Helvetica-Bold' && $fontOf($bytes, '(CH44 3199 9123 0008 8901 2)') === 'Helvetica'
    && $fontOf($bytes, "(Rechnung 3139, 12 m\xB2)") === 'Helvetica' && $fontOf($bytes, '(Zahlteil)') === 'Helvetica-Bold'
    && str_ends_with($fontOf($bytes, '(davor)'), 'InstrumentSans-Bold') && str_ends_with($fontOf($bytes, '(danach)'), 'InstrumentSans-Bold')
    && str_ends_with($fontOf($bytes, '(Fusszeile)'), 'InstrumentSans-Regular'));
$pdf = PdfDocument::create('pin')->withoutCompression()->onPageStart(fn(PdfDocument $p) => $p->font('', 8)->text(20, 10, 'Kopf'))->addPage()->font('B', 9);
$thrown = throws(fn() => $pdf->withCoreFont(function () use ($pdf): void {
    $pdf->addPage()->font('B', 9)->text(20, 20, 'innen');
    throw new \DomainException('mitten drin');
}), \DomainException::class);
$bytes = $pdf->text(20, 30, 'wieder')->output();
check('L10 withCoreFont() gives the project\'s font back after an exception, and a page turned inside it keeps the project\'s running header',
    $thrown && $fontOf($bytes, '(innen)') === 'Helvetica-Bold' && str_ends_with($fontOf($bytes, '(wieder)'), 'InstrumentSans-Bold')
    && str_ends_with($fontOf(substr($bytes, (int) strpos($bytes, '(Kopf)') + 6), '(Kopf)'), 'InstrumentSans-Regular'));

// Archived files: an old one in Helvetica and new ones with embedded fonts, joined untouched.
$withFonts = $roles();
$joined    = \Z77\Shared\Pdf\PdfConcat::of([$k1Bytes, $withFonts, $k2Bytes, $withFonts], 'gemischt');
preg_match_all('/\/FontFile2 (\d+) 0 R/', $joined, $files);
$sound = array_filter($files[1], static fn(string $n) => preg_match('/\n' . $n . ' 0 obj\n<<\/Length (\d+)\n\/Filter \/FlateDecode\n\/Length1 (\d+)\n>>\nstream\n/', $joined, $m, PREG_OFFSET_CAPTURE) === 1
    && strlen((string) @gzuncompress(substr($joined, $m[0][1] + strlen($m[0][0]), (int) $m[1][0]))) === (int) $m[2][0]);
check('L11 PdfConcat joins Helvetica-only files with files that embed fonts: every font reference leads to its intact font file, and the result reads back',
    count($files[1]) === 4 && count($sound) === 4 && substr_count($joined, "/Type /Page\n") === 5
    && substr_count(\Z77\Shared\Pdf\PdfConcat::of([$joined, $withFonts]), "/Type /Page\n") === 6);

// Refusals: the message names the key (and the file); no PDF in another font than the configured one.
$refusal = static function (mixed $fonts) use ($configure): string {
    $configure($fonts);
    try { PdfDocument::create('x'); } catch (\RuntimeException $e) { return $e->getMessage(); }
    return '';
};
$broken = static function (string $name, array $change) use ($definition, $fontDir): string {
    file_put_contents("{$fontDir}/{$name}.json", json_encode(array_merge($definition('sans-400'), $change)));
    return $name;
};
check('L12 refused at create(), naming the key: a missing «strong», a weight as key, a path, a definition that does not exist',
    str_contains($refusal(['text' => 'sans-400']), "fonts.strong") && str_contains($refusal(['regular' => 'sans-400', 'bold' => 'sans-700']), "'regular', 'bold'")
    && str_contains($refusal(['text' => '../sans-400', 'strong' => 'sans-700']), 'fonts.text') && str_contains($refusal(['text' => 'sans-400', 'strong' => 'nope']), 'nope.json'));
check('L13 … another encoding, a font file that is not there, a definition without the list of missing characters, a broken one behind an optional role nobody draws',
    str_contains($refusal(['text' => $broken('greek', ['enc' => 'cp1253']), 'strong' => 'sans-700']), 'cp1253')
    && str_contains($refusal(['text' => $broken('gone', ['file' => 'gone.z']), 'strong' => 'sans-700']), 'gone.z')
    && str_contains($refusal(['text' => $broken('plain', ['missing' => null]), 'strong' => 'sans-700']), 'z77-pdf-font')
    && str_contains($refusal(['text' => 'sans-400', 'strong' => 'sans-700', 'mono' => 'greek']), 'fonts.mono'));
file_put_contents($base . '/cut.ttf', substr((string) file_get_contents(__DIR__ . '/fixtures/pdf-fonts/instrument-sans-400.ttf'), 0, 4000));
$web = __DIR__ . '/../packages/module-backend/res/assets/fonts/instrument-sans/instrument-sans-latin-400-normal.woff2';
check('L14 the converter refuses a web font, a cut file and a name with a path, and writes nothing',
    throws(fn() => \Z77\Shared\Pdf\PdfFontConverter::convert($web, $fontDir, 'web'), \InvalidArgumentException::class)
    && throws(fn() => \Z77\Shared\Pdf\PdfFontConverter::convert($base . '/cut.ttf', $fontDir, 'cut'), \InvalidArgumentException::class)
    && throws(fn() => \Z77\Shared\Pdf\PdfFontConverter::convert(__DIR__ . '/fixtures/pdf-fonts/instrument-sans-400.ttf', $fontDir, '../x'), \InvalidArgumentException::class)
    && glob($fontDir . '/{web,cut,x}*', GLOB_BRACE) === []);
check('L15 an unknown style is refused', throws(function () use ($configure) { $configure([]); PdfDocument::create('x')->font('X'); }, \InvalidArgumentException::class));

// The payment part on the SIX grid (PDF-CMARGIN-001): text() / paragraph() inset by the writer's 1 mm cell
// padding, so the slip draws inside withCellPadding(0). Measured from the page's operators (pt → mm, y from
// the top): every text at its x, the right-aligned «Annahmestelle» ending at 57, the message wrapping at
// 87 mm (it is 86.5 mm wide: one line at 87, two at 85), the QR code where it stood, the padding back after.
$configure([]);
$mm   = 25.4 / 72;
$pdf  = PdfDocument::create('grid')->withoutCompression()->addPage();
$slip($pdf, 'Rechnung 3139 vom 22.12.2026, Umbau der Werkstatt');
$receiptEnd = 57 - $pdf->font('B', 6)->textWidth('Annahmestelle');                       // measured before output() closes it
$hintAt     = (210 - $pdf->font('', 7)->textWidth('Vor der Einzahlung abzutrennen')) / 2;
$after      = $pdf->font('', 10)->text(20, 20, 'danach')->output();
preg_match_all('/BT ([\d.]+) [\d.]+ Td \((.*?)\) Tj ET/', $after, $texts, PREG_SET_ORDER);
$xs = [];
foreach ($texts as [, $x, $text]) {
    $xs[str_replace(['\\(', '\\)'], ['(', ')'], $text)][] = (float) $x * $mm;
}
$at = static fn(string $text, int $nth, float $want): bool => isset($xs[$text][$nth]) && abs($xs[$text][$nth] - $want) < 0.1;
preg_match_all('/^([\d.]+) ([\d.]+) ([\d.]+) [\d.-]+ re f$/m', $after, $rects, PREG_SET_ORDER);
$firstRow = array_filter($rects, static fn(array $r): bool => abs(297 - (float) $r[2] * $mm - 209) < 0.1);
$qrLeft   = min(array_map(static fn(array $r): float => (float) $r[1] * $mm, $firstRow));
$qrRight  = max(array_map(static fn(array $r): float => ((float) $r[1] + (float) $r[3]) * $mm, $firstRow));
check('L16 the payment part stands on the SIX grid: receipt at 5 (amount 20), «Annahmestelle» ends at 57, «Zahlteil» and currency at 67 (amount 87), the information section at 118 wrapping at 87 mm; QR 46 mm at 67 / 209; the hint centred; the padding is 1 mm again afterwards',
    $at('Empfangsschein', 0, 5) && $at('Konto / Zahlbar an', 0, 5) && $at('Referenz', 0, 5) && $at('Zahlbar durch (Name/Adresse)', 0, 5)
    && $at("W\xE4hrung", 0, 5) && $at('Betrag', 0, 20) && $at('CHF', 0, 5) && $at('1 234.50', 0, 20)
    && $at('Annahmestelle', 0, $receiptEnd)
    && $at('Zahlteil', 0, 67) && $at("W\xE4hrung", 1, 67) && $at('Betrag', 1, 87) && $at('CHF', 1, 67) && $at('1 234.50', 1, 87)
    && $at('Konto / Zahlbar an', 1, 118) && $at('CH44 3199 9123 0008 8901 2', 1, 118) && $at('Referenz', 1, 118)
    && $at("Zus\xE4tzliche Informationen", 0, 118) && $at('Rechnung 3139 vom 22.12.2026, Umbau der Werkstatt', 0, 118) && $at('Zahlbar durch (Name/Adresse)', 1, 118)
    && $at('Vor der Einzahlung abzutrennen', 0, $hintAt)
    && abs($qrLeft - 67) < 0.1 && abs($qrRight - 113) < 0.1
    && $at('danach', 0, 21));

echo "M. The demo installation: every page stamped, over the content\n";
$configure([]);
$demo = static function (?string $value) use ($write, $base, $configure): void {
    $value === null ? @unlink($base . '/config/client/systemConfig.inc.php') : $write('config/client/systemConfig.inc.php', "<?php return [{$value}];");
    $configure([]);   // a fresh ConfigManager reads the file again
};
$make = static function (string $orientation = 'P'): string {
    $pdf = PdfDocument::create('demo', '', $orientation)->withoutCompression()
        ->onPageStart(fn(PdfDocument $p) => $p->font('', 8)->text(20, 10, 'Kopf'))->addPage()->font('', 10)->text(20, 40, 'Seite eins');
    $pdf->startSection()->addPage()->fillColor(200, 200, 200)->rect(0, 0, 400, 400, true, false)->font('', 10)->text(20, 40, 'Letzter Inhalt');
    return $pdf->output();
};
$line = "(Demo-Dokument: ung\xFCltig und nicht zahlbar) Tj";
$demo(null);
$without = $make();
$demo("'canonicalBaseUrl' => '', 'isDemo' => false");
$real = $make();
$undated = static fn(string $pdf): string => (string) preg_replace('/\/CreationDate \([^)]*\)/', '', $pdf);
check('M1 no systemConfig, or isDemo false: no stamp, no transparency, PDF 1.3 — and both files are the same',
    !str_contains($without, '(Demo') && !str_contains($without, 'GSdemo') && str_starts_with($without, '%PDF-1.3') && $undated($without) === $undated($real));
$demo("'canonicalBaseUrl' => ''");
check('M2 a systemConfig from before the key existed is a real installation', !str_contains($make(), '(Demo'));
$demo("'isDemo' => true");
$stamped = $make();
check('M3 isDemo true: the word and the line on EVERY page, a page of a second section (its hooks cleared) included; the transparency is declared once, PDF 1.4',
    substr_count($stamped, '(Demo) Tj') === 2 && substr_count($stamped, $line) === 2 && substr_count($stamped, '/ExtGState <</GSdemo') === 1 && str_starts_with($stamped, '%PDF-1.4'));
check('M4 the stamp is the LAST thing on the page — a filled area or a picture cannot hide it — and its state is closed',
    strpos($stamped, '(Letzter Inhalt) Tj') < strrpos($stamped, '(Demo) Tj') && strpos($stamped, '(Seite eins) Tj') < strpos($stamped, '(Demo) Tj')
    && preg_match_all('/^q /m', $stamped) === substr_count($stamped, " Q\n") && substr_count($stamped, '/GSdemo gs') === 2);
$centre = static function (string $pdf): array {   // where the middle of the word lies, from its text matrix
    preg_match('/Tf ([\d.-]+) ([\d.-]+) [\d.-]+ [\d.-]+ ([\d.-]+) ([\d.-]+) Tm \(Demo\)/', $pdf, $m);
    preg_match('/BT 0 Tw \/F\d+ ([\d.]+) Tf [^\n]*\(Demo\)/', $pdf, $s);
    $half = 2.611 * (float) $s[1] / 2;   // Helvetica-Bold: D 722 + e 556 + m 889 + o 611, less the rounding below
    return [(float) $m[3] + $half * (float) $m[1], (float) $m[4] + $half * (float) $m[2], rad2deg(atan2((float) $m[2], (float) $m[1]))];
};
[$px, $py, $pa] = $centre($stamped);
[$lx, $ly, $la] = $centre($make('L'));
check('M5 along the diagonal through the middle of the page, portrait (' . round($pa) . '°) and landscape (' . round($la) . '°)',
    $pa > 54 && $pa < 55.5 && $la > 34.5 && $la < 36 && abs($px - 297.6) < 80 && abs($py - 420.9) < 80 && abs($lx - 420.9) < 80 && abs($ly - 297.6) < 80);
$joined = \Z77\Shared\Pdf\PdfConcat::of([$stamped, $without], 'beide');
check('M6 joined files keep what they carry: the stamped pages their stamp and its transparency, an unstamped file stays as it was archived; the result reads back',
    substr_count($joined, '(Demo) Tj') === 2 && substr_count($joined, '/ExtGState <</GSdemo') === 1 && str_starts_with($joined, '%PDF-1.4')
    && substr_count($joined, "/Type /Page\n") === 4 && str_starts_with(\Z77\Shared\Pdf\PdfConcat::of([$joined]), '%PDF-1.4'));
$demo("'isDemo' => 'false'");
check('M7 a typo does not take the stamp off: anything but a missing key or exactly false is a demo', str_contains($make(), '(Demo) Tj'));
$demo("'isDemo' => true");
$configure(['text' => 'sans-400', 'strong' => 'sans-700']);
check('M8 the stamp is Helvetica also when the project has its own fonts', $fontOf($make(), '(Demo)') === 'Helvetica-Bold');

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
