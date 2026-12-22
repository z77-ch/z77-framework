# pdf

2026-12-22

## entry

1. `packages/kernel/shared/src/Pdf/PdfDocument.php` — the facade every PDF is drawn through: pages, text, shapes, images, the vector QR code, the partials, the page hooks, the output
2. `packages/kernel/shared/res/view/templates/pdf/table.tpl.php` — the shared flowing table: the model of a PDF partial (draws through `$pdf`, echoes nothing, leaves the cursor below)
3. `packages/module-debtor/res/view/templates/pdf/invoice.tpl.php` — the first document layout: letterhead, address window, facts, lines, totals, the QR-bill payment part

## file map

SOURCE=/packages/kernel/shared/src/Pdf/PdfDocument.php
SOURCE=/packages/kernel/shared/src/Pdf/PdfConcat.php
SOURCE=/packages/kernel/shared/src/Pdf/PdfWriter.php
SOURCE=/packages/kernel/shared/src/Pdf/PdfFonts.php
SOURCE=/packages/kernel/shared/src/Pdf/PdfFontConverter.php
SOURCE=/packages/kernel/shared/src/Config/pdfConfig.inc.php
SOURCE=/packages/kernel/bin/z77-pdf-font
SOURCE=/packages/kernel/shared/src/Qr/QrCode.php
SOURCE=/packages/kernel/vendored/fpdf/src/fpdf.php
SOURCE=/packages/kernel/vendored/fpdf/src/makefont/makefont.php
SOURCE=/packages/kernel/vendored/fpdf/LICENSE
SOURCE=/packages/kernel/vendored/README.md
SOURCE=/packages/kernel/composer.json
SOURCE=/packages/kernel/core/src/Http/Response/BytesResponse.php
SOURCE=/packages/kernel/core/src/Controller/AbstractBaseController.php
SOURCE=/packages/kernel/core/src/Services/TemplateRenderer.php
SOURCE=/packages/kernel/shared/res/view/templates/pdf/table.tpl.php
SOURCE=/packages/kernel/shared/res/view/templates/pdf/addressWindow.tpl.php
SOURCE=/packages/kernel/shared/res/view/templates/pdf/report.tpl.php
SOURCE=/packages/module-mandator/res/view/templates/pdf/letterhead.tpl.php
SOURCE=/packages/module-debtor/src/Pdf/InvoicePdf.php
SOURCE=/packages/module-debtor/res/view/templates/pdf/invoice.tpl.php
SOURCE=/packages/module-debtor/res/view/templates/pdf/qrBill.tpl.php
SOURCE=/packages/module-debtor/src/Ui/InvoiceControllerTrait.php
SOURCE=/packages/module-debtor/src/Pdf/InvoiceArchive.php
SOURCE=/packages/module-debtor/src/Pdf/DocumentColumns.php
SOURCE=/packages/module-debtor/res/view/templates/pdf/documentSummary.tpl.php
SOURCE=/packages/module-debtor/src/Pdf/DunningPdf.php
SOURCE=/packages/module-debtor/res/view/templates/pdf/dunningNotice.tpl.php
SOURCE=/packages/module-debtor/src/Pdf/JournalPdf.php
SOURCE=/packages/module-debtor/res/view/templates/pdf/invoiceJournal.tpl.php
SOURCE=/packages/module-order/src/Pdf/OrderPdf.php
SOURCE=/packages/module-article/src/Pdf/StockAtPdf.php
SOURCE=/packages/module-order/res/view/templates/pdf/order.tpl.php
SOURCE=/packages/module-order/res/view/templates/pdf/deliveryNote.tpl.php
SOURCE=/packages/module-financial/src/Pdf/ReportPdf.php
SOURCE=/tests/pdf.php
SOURCE=/tests/fixtures/pdf-fonts/OFL.txt
SOURCE=/tests/module-debtor.php

## mental model

The framework writes PDFs through ONE facade, `Z77\Shared\Pdf\PdfDocument`, over the vendored FPDF 1.9 (`kernel/vendored/fpdf`, MIT — a source snapshot like bacon-qr-code, no Composer dependency; owner decision 2026-10-06 after the options in `debtor.md`). The facade is the writer; the LAYOUTS are templates: a PDF partial is an ordinary `.tpl.php` under a module's `res/view/templates/pdf/`, resolved by the FileFinder like an HTML partial — so a project overrides a layout under `override/` (CE-first), and a module ships its document as a layout plus the shared blocks it is built from. Units are millimetres, A4 portrait by default, Helvetica unless the project configures its own fonts (below); cp1252 either way — UTF-8 at the API, converted once in the facade. A document is served inline through `BytesResponse` (`$this->bytes()`); the facade stores nothing — a document is rendered on request, except an ISSUED invoice, which module-debtor renders once and archives as a file (`Pdf/InvoiceArchive`, ADR-054 decision 25).

- **A PDF partial draws, it does not print.** It receives `$pdf` (the facade) plus its context, calls the drawing API, and echoes NOTHING — stray output is refused with a `LogicException` naming the partial (`PdfDocument::partial()`). A partial that draws a flow block (a table, an address, a paragraph) leaves the cursor BELOW what it drew (`$pdf->setY()`), so the next block continues from `$pdf->y()`.
- **The shared blocks** (kernel, namespace `Z77\Shared`): `pdf/report` (a whole LAYOUT for list-shaped documents, FIN-PDF-001 2026-10-10 — a running head per page: issuer left, title and range right, a rule; a foot with «Gedruckt …» and «Seite x von n»; an optional red `notice`; then `blocks`, each an optional bold title over a `pdf/table`; a block never starts in the last 25 mm; margins left 12 / right 10 mm (`marginLeft` / `marginRight`, owner 2026-10-10); the same `columns` in every block keep the amounts in one line — `tests/pdf.php` G), `pdf/table` (fixed column widths in mm, ONE column wraps — `wrap`, default the first, `null` = none; every one-line cell that is too long ends in «…» through the facade's `fit()`, a header row repeated after a page break, a row never splits, `bold` / `muted` / `indent` / `rule` / `lead` per row — `lead` (2026-10-18) prints the FIRST line of the wrapping cell bold and the rest in the row's style: a document line's title above its description; the row height counts both fonts — `tests/pdf.php` F4) and `pdf/addressWindow` (the recipient in the C5 left window: 20 mm from the left, 50 mm from the top). **module-mandator** ships `pdf/letterhead` (the company block, the contact line, the logo top-right from the logo window's print variant — `Logo\LogoFiles`, the DMS document only since 2026-11-20; `logo_path` is no longer read). **module-debtor** ships `pdf/invoice` (the layout), `pdf/qrBill` (the Swiss QR-bill payment part, see below), `pdf/documentSummary` (Netto · MWST rows · Rundung · Total, shared with module-order's `pdf/order`), `pdf/dunningNotice` (`Pdf/DunningPdf`, with a payment part over open + fee) and `pdf/invoiceJournal` (`Pdf/JournalPdf`, the journal list). **module-order** ships `pdf/order` (quote / order confirmation) and `pdf/deliveryNote` (`Pdf/OrderPdf`). **module-financial** draws its statements through the kernel's `pdf/report` (`Pdf/ReportPdf`).
- **Groups on the documents** (owner 2026-12-22, ADR-043 addendum 2026-12-22): `pdf/invoice` (invoice, credit note) and module-order's `pdf/order` print a GROUP head as a `pdf/table` row with `bold` (no `lead`), its code as `eyebrow`, no amount, and after the group's last line a `bold` row «Total {Titel}» with the sum in the amount column — from debtor's `Invoicing\LineGroups::ofLines()`, computed at render; a group without lines prints no «Total». `pdf/deliveryNote` prints the head as a bold heading only. The amount column asks `LineType::isPriced()`. No position numbers on any PDF.
- **Encoding** (`PdfDocument::enc()`, the one place): the Unicode minus of `AmountFormat` becomes a hyphen; the en / em dash and the typographic quotes keep their cp1252 bytes; what cp1252 lacks is transliterated (`Ș` → `S`), and a character without any counterpart becomes `?` — never an empty string, never a fatal (`tests/pdf.php` B).
- **The project's own fonts** (PDF-FONT-002, owner 2026-12-15 «die Projektschrift für alle PDFs»): `pdfConfig` `fonts` names a font file per ROLE, and every PDF of the installation is set in them — except the QR-bill's payment part. No entry = Helvetica, nothing embedded, the output as before.
  - **A role is a use, not a weight.** A layout asks `font('')` for running text and `font('B')` for titles, table heads and totals; the project decides which file stands behind each. A Light behind `text` and a Medium behind `strong` is an ordinary configuration. Nothing is read from a font's weight or name.

    | Key in `fonts` | A layout asks with | Not configured |
    |---|---|---|
    | `text` | `font('')` | required once a font is set |
    | `strong` | `font('B')` | required once a font is set |
    | `textItalic` | `font('I')` | `text` |
    | `strongItalic` | `font('BI')` | `strong` |
    | `accent` | `font('M')` — a third cut, only in a project's own layout | `text` |
    | `mono` | `mono()` — only in a project's own layout | `text` |

    The framework's layouts never draw with `accent` or `mono`. Without project fonts both are the regular Helvetica.
  - **Where it lives:** `PdfFonts` reads the config and finds the files in `res/pdf-fonts/` of the source paths of `Z77\Shared` (override first, not below public assets). It checks EVERY configured entry when a document is created and throws a `RuntimeException` naming key and file — no PDF is ever drawn in another font than the configured one. Only the fonts a document uses are embedded, whole (no subsetting): a file grows by the size of their `.z` files.
  - **A character the font lacks** (design fonts often have no «²» or «±») prints as its plain spelling: «2», «+/-», «ue» for «ü», the base letter of an accented one, `?` when there is none. The list is per font, written into the definition by the converter; the replacement happens in `enc()` for the font that is selected, so widths, `fit()` and line breaks measure the text as drawn.
  - **`withCoreFont(fn)`** draws a block in Helvetica whatever the project configured and selects the font from before again, also after an exception. `pdf/qrBill` draws its whole payment part in it: the Swiss guidelines allow only Arial, Frutiger, Helvetica and Liberation Sans there. Running headers and footers keep the project's font even when the page turns inside such a block.
  - **An archived file keeps its fonts.** It is never re-rendered, so documents issued before a font change stay as they were; `PdfConcat` joins both kinds.
  - Verified 2026-12-15: `tests/pdf.php` L1–L15 (63/0); `creditor-recognition` 94/0, `module-order` 175/0, `module-mandator` 171/0, `module-financial` 602/0, `module-creditor` 248/0, `module-debtor` 833/0 — all without a project font, the documents as before.
- **One baseline per row** verified 2026-12-19: `tests/pdf.php` 73/0 (F7, F8 new), `module-debtor` 835/0, `module-order` 212/0, `module-financial` 602/0, `financial-vat-return-ledger` 97/0.
- **Cell padding:** `text()` and `paragraph()` keep the writer's cell margin of 1 mm from their box — `text(20, …)` starts at 21, a right-aligned text ends 1 mm inside `$x + $width`, `paragraph()` starts 1 mm in and wraps at `$width − 2` (a centred text is unaffected). Every layout is laid out with it. `withCellPadding($mm, fn)` draws a block with another padding and sets the one from before again afterwards, also after an exception; `pdf/qrBill` draws its whole payment part with 0, so its texts stand on the SIX grid (PDF-CMARGIN-001). A page hook that runs inside such a block draws with its padding too.
- **Page breaks:** `autoPageBreak($bottomMargin)` is where a FLOWED block (`paragraph()`, the table partial) breaks; a PLACED line (`text()`, `lines()`) never breaks the page — it switches the writer's automatic break off for the call (the payment part at y 192–297 would otherwise jump to a new page). `ensureSpace($mm)` breaks AHEAD of a block that must not split. `breakAt()` is the usable bottom edge (page height when the break is off).
- **Rotated text — a stamp across the page** (owner 2026-10-13, decision (b) in `debtor.md`): `rotatedText($cx, $cy, $text, $degrees)` draws one line CENTRED on ($cx, $cy), turned counter-clockwise about it (45 = bottom-left to top-right), in the current font and text colour; it never moves the cursor or breaks the page. The writer (`PdfWriter::rotatedText()`) wraps FPDF's `Text()` in a saved graphics state with a rotation matrix — `q c s -s c x y cm 1 0 0 1 -x -y cm … Q` — so nothing drawn after it is turned. There is no transparency: the writer draws in order, so a watermark lies UNDER the content when it is the first thing on the page — drawn in the `onPageStart()` hook, which runs before any content, on every page including continuation pages. The invoice preview draws «Vorschau» this way (110 pt bold, grey 228, page centre, 45°); «KOPIE» / «ENTWURF» stamps would use the same call. Verified: `tests/pdf.php` J1–J5.
- **Hooks and the bag:** `onPageStart()` runs after every `addPage()` (the running header), `onPageEnd()` when a page is left and at `output()` (the footer); both receive the facade. `set()` / `get()` is the layout's key-value bag its hooks read (the invoice sets `paymentPart` so the footer stays off the page that carries the QR-bill). `{nb}` in a text becomes the page count at output.
- **Joining FILES — `PdfConcat`** (2026-10-23, ADR-054 decision 25: «Alle als ein PDF» of ARCHIVED invoices must not re-render them): `Z77\Shared\Pdf\PdfConcat::of(list<bytes>, $title)` joins PDF files written by the facade page for page — the content streams, fonts and images copied as they are, the objects renumbered (references rewritten only outside streams and literal strings), one new page tree (a page without its own MediaBox gets its file's default, so A4 and A5 mix), a new info (title as UTF-16 hex) and catalog, a classic xref. Deliberately narrow: it reads the vendored writer's shape (classic xref, objects in sequence, one page tree, the trailer's `/Root` and `/Info`) and refuses anything else with an `\InvalidArgumentException`. Its own output is in that shape again (it reads back). `tests/pdf.php` K1–K3.
- **Sections — several documents in one file** (2026-10-10, the booking print of a selection of invoices — one file, `debtor.md` «The booking print»): `startSection()` before each layout finishes the open page with the footer hook it was DRAWN with (and flags it, so the writer's `AddPage()` does not draw the next document's footer on it — the next layout sets its hooks before its `addPage()`), clears both hooks and the bag, and restarts the numbering: `sectionPageNo()` counts within the document, `sectionPageCount()` is a placeholder (`{nb:K}`) the writer replaces with that document's page count at output (`PdfWriter::_putpages()`). A single-document file is section 0 and needs no call — `sectionPageNo()` = `pageNo()`, `sectionPageCount()` = the total. The invoice layout numbers its pages with these two; `Pdf\InvoicePdf::combined()` appends one section per document (it has no caller since 2026-10-23: «Alle als ein PDF» of issued documents joins their archived files, `InvoiceArchive::combined()` → `PdfConcat`). Verified: `tests/pdf.php` I1–I3.
- **The demo stamp** (owner 2026-12-15): on a demo installation (`isDemo`, [`bootstrap.md`](bootstrap.md)) every page carries «Demo» along its diagonal, sized to the page, and the line «Demo-Dokument: ungültig und nicht zahlbar» at the upper edge. `PdfWriter::stampPages()` appends both to the FINISHED pages in `_putpages()`, so no layout, hook or project override can leave it out, it lies OVER pictures and filled areas, and the payment part is covered too. It is transparent (`/ExtGState` in the shared resources, hence PDF 1.4), always Helvetica, and `PdfConcat` carries it along. Off = the output byte for byte as before. What it does not do: a file archived before the flag was set keeps its pages unstamped (it is never re-rendered), one archived WITH the stamp keeps it after go-live, an uploaded PDF is not touched, and somebody with a PDF editor can take it out. Verified: `tests/pdf.php` M1–M8, and looked at as pictures (portrait with payment part, invoice preview, landscape).
- **The QR code is vector:** `qrCode($payload, $x, $y, $size, $ecc, $swissCross)` draws the modules of `QrCode::matrix()` (the facade over bacon, no raster) as rectangles — runs of dark modules become one rectangle — and overlays the 7 mm Swiss cross on request (black field, white cross in the flag's 32-unit proportions, a white rim). Level M, as the QR-bill mandates.
- **The eyebrow — the line code above the text** (owner decision 2026-11-12, replacing «offered, not printed» of 2026-10-22): a row of `pdf/table` may carry `eyebrow` (?string) — a short line in small muted type (font size − 2, grey 110) ABOVE the wrapping cell, at its indent; the row grows by 0.75 × the line height and the text and every other cell start below it, so the numbers stay level with the text's first line. Null / '' = no eyebrow, no space — a document without codes prints as before. `pdf/invoice`, `pdf/order` and `pdf/deliveryNote` hand each line's code (`InvoiceLine::getCode()`, `SalesOrderLine::getCode()` — typically the service date) as `eyebrow`; `DocumentColumns` keeps the key. Any other unknown row key is still carried and not drawn. Verified: `tests/module-order.php` P6, M36.
- **The invoice** (`module-debtor`, `Pdf/InvoicePdf`): `of($document, $em)` gathers the context — the document with its lines (the SNAPSHOT, nothing resolved again), its `QrBill`, the mandator through `Creditor::mandator()`, the customer number from the profile — and `render()` draws `pdf/invoice`. The payment part is drawn only when the bill is printable (`QrBill::isPrintable()`); otherwise the document prints without it and, when it was issued without a target, says «Zahlbar mit Vermerk «Rechnung n»». A credit note never has one. The action `pdf` (`InvoiceControllerTrait::pdfAction()`) answers `application/pdf` inline, named `rechnung-26100012.pdf` (`Naming::toSlug()`; a draft `vorschau-rechnung-entwurf-{id}.pdf`); the detail view links it (a new tab). It delivers through `InvoiceArchive::pdf()`: an issued version is the ARCHIVED file (SHA-256 checked, `&revision=n` an earlier one), a draft's preview and a document posted before the Faktura-Journal (2026-10-23) are rendered live. Deterministic: the same document yields the same bytes up to the creation timestamp FPDF writes into the metadata (`tests/module-debtor.php` P3D4).
- **The QR-bill payment part** (`pdf/qrBill`, SIX style guide v2.x): the 105 mm zone at the foot — the receipt (62 mm) and the payment part (148 mm), the perforation as dashed lines with the hint «Vor der Einzahlung abzutrennen» above (plain paper), titles 11 pt bold, receipt headings 6 pt bold / values 8 pt, payment-part headings 8 pt bold / values 10 pt, the QR code 46 × 46 mm at 5 mm / 17 mm inside the part, the information section at x 118 and 87 mm wide (every text on these x, drawn inside `withCellPadding(0)`; harness `pdf` L16 measures them), the amount grouped with a space («1 234.50»), the payer's box with corner marks when the debtor block was left out (DEBTOR-QR-DEBTOR-001). The billed amount is the document's gross unless the caller hands `amount` (the dunning notice: open + fee, under the invoice's reference). Not yet validated against the SIX validation portal (`## pending`).
- **`BytesResponse`** (`$this->bytes($content, $filename, $mimeType, $inline = true)`): bytes that exist in memory only, with `Content-Type`, `Content-Disposition` and `Content-Length`. The counterpart of `FileResponse` (a file on disk, ranges, ETag); a generated document has no path and no reason for a temp file. ADR-003's helper list grew by it.
- **Why FPDF, why vendored** (owner 2026-10-06): ~1 900 lines, no dependency, the 14 core fonts need no embedding, a TrueType font can be embedded (its `makefont` tool is vendored beside it), the classic for QR-bill slips; a permissive licence (MIT on Packagist, «use, copy, modify, distribute, sublicense, and/or sell» in `LICENSE`). Vendored like bacon: byte-identical to the upstream tag, an update is a deliberate re-copy (`vendored/README.md`). The autoload is a `classmap` entry of the kernel's `composer.json` — after changing it a path package needs `composer update z77/kernel` (a `dump-autoload` alone reads the stale `installed.json`).

### set up the project's fonts

1. The font as a TTF file with TrueType outlines, and a licence that allows embedding in PDFs. A WOFF / WOFF2 web font or an OTF with PostScript outlines is refused.
2. From the project root, once per file (after a kernel update that brings the command: `composer update z77/kernel`):

   ```bash
   php vendor/bin/z77-pdf-font path/to/Brand-Light.ttf brand-light
   php vendor/bin/z77-pdf-font path/to/Brand-Medium.ttf brand-medium
   ```

   It writes `brand-light.json` and `brand-light.z` to `override/z77/shared/res/pdf-fonts/` (`--out=dir` for another place) and lists the characters the font lacks.
3. `override/z77/shared/src/Config/pdfConfig.inc.php` — a Light for the running text, a Medium for titles and totals:

   ```php
   <?php

   return [
       'fonts' => [
           'text'   => 'brand-light',
           'strong' => 'brand-medium',
       ],
   ];
   ```
4. Commit the config and both files of every font. The TTF itself is not read at runtime.
5. Look at one PDF of every kind, one invoice with a payment part among them, before the first real document is issued.

## rules

- When a layout needs a font → MUST ask for a role (`font('')`, `'B'`, `'I'`, `'BI'`, `'M'`, `mono()`); MUST NOT name a font family or assume Helvetica's widths (size a box with `textWidth()` / `lineCount()`).
- When a block's font is prescribed from outside (the QR-bill's payment part) → MUST draw it inside `withCoreFont()`; a PROJECT's own override of `pdf/qrBill` MUST do the same — a copy made before 2026-12-15 lacks it and would print the payment part in the project's font.
- When a block's positions are prescribed from outside (the QR-bill's payment part) → MUST draw it inside `withCellPadding(0)`; a PROJECT's own override of `pdf/qrBill` MUST do the same (`$pdf->withCellPadding(0, static fn() => $pdf->withCoreFont(static function () use (…): void { … }));`) — a copy made before 2026-12-22 lacks it and prints every text 1 mm right of the grid. MUST NOT set the padding to 0 for a whole document: every other layout is laid out with the 1 mm.
- When a project wants its own font in its PDFs → MUST convert it with `vendor/bin/z77-pdf-font` and name it in `pdfConfig`; MUST NOT write a definition by hand or with another tool (one without the list of missing characters is refused) and MUST NOT call the writer's `AddFont()`.

- When a module needs a PDF → MUST draw it through `Z77\Shared\Pdf\PdfDocument` and a layout under its `res/view/templates/pdf/` (a partial drawn with `$pdf->partial('pdf/…', $context, $ns)`); MUST NOT instantiate `\FPDF` / `PdfWriter` or require `vendored/fpdf` directly, and MUST NOT add a second PDF library.
- When writing a PDF partial → MUST draw through `$pdf` only and echo nothing (a stray byte is refused), MUST take everything it prints from its context, and — for a flow block — MUST leave the cursor below what it drew (`$pdf->setY()`); MUST NOT read the request, the session or a repository inside the template.
- When a block exists in two documents (a table, an address block, a letterhead) → MUST become a shared partial (kernel `pdf/…` for the generic ones, the owning module's `pdf/…` for a domain block, Rule 8); MUST NOT be copied into a second layout.
- When placing text in a fixed zone (a footer, the payment part) → MUST use `text()` / `lines()` (never breaks the page); MUST NOT use `paragraph()` there while the automatic break is on, and MUST NOT let a running footer print into the 105 mm QR-bill zone (the invoice sets `paymentPart` in the bag for that).
- When FILES that already exist (archived PDFs) go into ONE file → MUST join them with `PdfConcat::of()`; MUST NOT render the documents again to combine them, and MUST NOT feed it a PDF of another producer.
- When several documents go into ONE file → MUST call `startSection()` before each layout and number pages with `sectionPageNo()` / `sectionPageCount()` in the layout; MUST NOT use `pageNo()` / `{nb}` for a per-document «Seite x von n» and MUST NOT concatenate the bytes of separate PDFs.
- When a block must not split across pages (totals, a signature block, the payment part) → MUST call `ensureSpace($height)` before drawing it; MUST NOT rely on the automatic break.
- When text enters the PDF → MUST hand it over as UTF-8 and let `enc()` convert; MUST NOT pre-convert to cp1252 in a layout (a double conversion garbles umlauts).
- When a QR code goes on a page → MUST use `$pdf->qrCode()` (vector, from the kernel facade's matrix); MUST NOT embed a PNG from `QrCode::png()` — a raster QR-bill scans worse and prints soft.
- When an action serves a generated document → MUST return `$this->bytes($content, $filename, $mimeType)` (inline) or `inline: false` for a download, the file name kebab-case lower (`Naming::toSlug()`); MUST NOT write a temp file to serve it through `file()` and MUST NOT `echo` the bytes.
- When a layout prints a line's code → MUST hand it to `pdf/table` as the row's `eyebrow`; MUST NOT prefix it to the text or give it a column. A project that wants it elsewhere overrides the layout (Rule 1), no switch.
- When the invoice layout is wrong for a PROJECT → MUST override `pdf/invoice.tpl.php` (or one shared block) under `override/`; MUST NOT edit the framework's layout or add a project switch to it (Rule 1).
- When FPDF is updated → MUST re-copy the released files byte-identically into `vendored/fpdf/src` (with `makefont/makefont.php`, `ttfparser.php` and `cp1252.map` of the same tag) with the `LICENSE`, bump the row in `vendored/README.md`, and run `composer update z77/kernel`; MUST NOT patch `fpdf.php` (the facade is the place for behaviour).

## known issues

- **PDF-FONT-001** — don't assume Unicode, not with a project font either: the writer addresses 256 characters per font and the facade uses cp1252 for all of them. A name in Greek, Cyrillic or CJK prints as `?` even when the project's font has the letters. A second encoding or a Unicode writer is not built, no caller.
- **PDF-FONT-002** — built 2026-12-15 (a project's request, owner go): the project's own fonts for all PDFs, `## mental model`. Don't assume a font can break silently: a wrong `pdfConfig` stops every PDF. Issuing an invoice, the VAT return and the year overview render inside their unit of work, so a failure leaves nothing numbered, posted or filed (read in the code, not tested with a broken font). **Not so in module-order:** printing an order confirmation or a delivery note moves the order first and draws afterwards — with a broken font the order has moved on without its PDF, and is printed again once the config is right.
- **PDF-FONT-003** — resolved 2026-12-22. Don't assume `res/pdf-fonts/` needed a `src/` beside it: the FileFinder kept an override path only when its `src/` existed. Since BOOT-FILEFINDER-SRC-001 ([`bootstrap.md`](bootstrap.md)) an override that holds only `res/pdf-fonts/` is found as well.
- **PDF-PRINT-001** — don't assume the payment part was verified on paper or against the SIX validation portal: the geometry follows the style guide as known here (62 / 148 mm, 46 mm QR at 5 / 17 mm, the information section at x 118, the point sizes); the first live bill must be checked with the portal and a test scan (`## pending`). The scissors symbol is replaced by the text hint, which the guidelines allow for plain paper.
- **PDF-CMARGIN-001** — resolved 2026-12-22 (owner: only in the payment part). Don't assume `text()` / `paragraph()` start at their x: they inset by the writer's 1 mm cell padding (`## mental model`). In the payment part every text therefore stood 1 mm off the SIX grid — the receipt at x 6 instead of 5, «Annahmestelle» ending at 56 instead of 57, «Zahlteil» and the amount at 68 instead of 67, the information section at 119 instead of 118 and wrapping at 85 instead of 87 mm (measured on a rendered slip; QR code, cross, lines, fonts and sizes were right). `pdf/qrBill` now draws inside `withCellPadding(0)`; every other layout keeps the 1 mm. A project's own copy of `pdf/qrBill` must adopt the wrapper, like `withCoreFont()` (`## rules`). Archived invoices keep their bytes. Harness `pdf` L16.
- **PDF-LANG-001** — don't assume the invoice PDF follows the document's language: the labels («Rechnung», «Kundennummer», «Zahlbar bis», the payment-part headings) are German. The QR-bill headings may be printed in de / fr / it / en per the guidelines; a per-language label set arrives with the document texts (debtor.md DEBTOR-QR-LANG-001).
- **PDF-LOGO-001** — don't assume a missing logo is reported: `pdf/letterhead` prints the logo only when the mandator's logo window stored a readable print variant (DMS document, `Logo\LogoFiles`; since 2026-11-20 no `logo_path` fallback); otherwise it prints nothing and says nothing — the dashboard step «Firmenlogo hinterlegen» is the hint. The variant is re-encoded as a PNG / JPEG FPDF reads; a file the writer still refuses prints the letterhead without it (logged).
- **PDF-TABLE-003** — resolved 2026-12-19 (owner): don't assume `text()` and `paragraph()` at the same y share a baseline — `text()` centres in 1.2 × the font size, `paragraph()` in the given line height. In `pdf/table` the wrapping column therefore stood 0.35 mm lower than its neighbours (0.31 mm at 8 pt on 4 mm); with a wrapping column the one-line cells now go down by half the difference. Row heights, rules and page breaks are unchanged, so is a table with `wrap` null. Archived documents keep their bytes. Harness `pdf` F7, F8.
- **PDF-TABLE-002** — resolved 2026-12-19: don't assume a row's `rule` takes no room. `pdf/table` left its 0.8 mm out of the page-break question, so a ruled row (a total) at the very bottom split: its first cell on one page, the rest on the next. It counts now; harness `module-article-stock` I22.
- **PDF-TABLE-001** — don't assume more than one cell wraps: the table partial wraps ONE column (`wrap`, default the first, `null` = none), the others are one line and end in «…» through `fit()` when too wide (a number column never is). A second wrapping column is a change to the partial, not to a layout.
- Don't assume `composer dump-autoload` picks up a classmap change in a PATH package: the root's `installed.json` caches the package's autoload section — `composer update z77/kernel` refreshes it (found 2026-10-06 when FPDF did not autoload).

## pending

- **PDF-VECTOR-001 — `PdfDocument` draws no vector graphics** (reported by a consuming project while building its own document PDFs as overrides, 2026-12-22; owner: record, triage later): no SVG or paths, so a wordmark or a figure must be a high-resolution PNG (the project used 1200 dpi).
- **Run the harnesses owed for PDF-CMARGIN-001** (built 2026-12-22 without a run, owner decides): `pdf` (L16 new), and the ones that read text back from a rendered slip — `creditor-recognition`, `module-creditor`, `module-debtor` (P3D*).
- **PDF-PAGES-001 — no page counter that leaves out the payment-part sheet, no «only when more than one sheet»** (reported by a consuming project while building its own document PDFs as overrides, 2026-12-22; owner: record, triage later): the project renders twice to count.
- **PDF-INTRO-001 — documents have no intro and closing text** («Guten Tag …», «Freundliche Grüsse …») (reported by a consuming project while building its own document PDFs as overrides, 2026-12-22; owner: record, triage later); `AddressSnapshot::greeting()` would give the salutation.
- **Look at the first real documents in a project font** (PDF-FONT-002): an invoice with its payment part, an order, a dunning notice — on the installation that configures fonts first. The harnesses draw with a test font; fixed positions (a label and its value 32 mm further) were laid out for Helvetica's widths.
- **Validate the first printed QR-bill** against the SIX validation portal (`validation.iso-payments.ch`) and with a bank's scanner app; adjust `pdf/qrBill` if the portal objects. Place: the owner's installation (z77.ch) — needs the QR-IBAN (debtor.md, PDF-PRINT-001).
- **Labels per language** for the invoice PDF and the payment part (de / fr / it / en) — with the document texts per language (debtor.md).
- Deferred: offering the archived invoice PDF in the Drive (debtor.md «PDF in the DMS — not now»); every issued version is already archived as a file (`data/archive/debtor/…`, ADR-054 decision 25).
- Later: an article data sheet (module-article, owner 2026-10-06) — expected to reuse `pdf/table` and `pdf/letterhead` and add nothing to the facade.

## see also

- [`debtor.md`](debtor.md) — the invoice the PDF prints: the snapshot, `QrBill`, the reference layout, the decisions of 2026-10-06
- [`mandator.md`](mandator.md) — the letterhead record and the logo window (print variant); `pdf/letterhead` is the PDF consumer
- [`view-layer.md`](view-layer.md) — `TemplateRenderer::partial()` and the FileFinder override tier the PDF partials ride on
- [`money.md`](money.md) — `AmountFormat` (the Unicode minus the facade maps) and `Money`
