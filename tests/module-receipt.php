<?php

/**
 * module-receipt harness (CLI) — wave 1 of the gateway plan, part B (`docs/03-development/
 * gateway-app-kanal-bauplan.md`, owner decisions E1–E12 and T2 / T4 of 2026-11-12): the receipt
 * templates and payment methods, the receipt journal, the capture without a session, the
 * correction and the split, «Journal verbuchen» up to a cut-off.
 *
 * What is load-bearing here:
 *
 *   - (O, offline) module direction (financial and dms never name the receipt module, receipt
 *     never names module-api, no superglobal); the config announces the entities and the three
 *     open-work scopes; `Receipt::missing()` / `applyTemplate()` (debit, VAT) /
 *     `applyPaymentMethod()` (credit, E10) / `splitOff()` (E12) / the VAT decision / the state
 *     guard; the default cut-off (E11); the master-data normalization and the format-only
 *     validators; the photo sniff on the BYTES (JPEG, PNG, PDF in; text, empty, oversize out);
 *   - (M, database) migrate + `diff` clean; templates and payment methods with references (account,
 *     group, tax code), code immutable, deactivate; capture WITHOUT an AuthService: template and
 *     payment method applied, text defaulted, photo in `Belege/<year>/<month>` with the sniffed
 *     extension, refusals per field with nothing stored, the capture key; correction with the
 *     version; preview and post up to a cut-off: an incomplete receipt blocks the run, a stale or
 *     changed run refused, nothing posted; the entries (source `receipt`, key `receipt:{id}`, the
 *     VAT split of the one-line entry), the protocol, a ledger refusal rolls the whole run back;
 *     split (sum, shared photo); delete keeps the photo and offers it only when no part names it;
 *     the open-work findings; the posted receipt's photo kept 10 years (`retentionUntil` = end of the
 *     fiscal year + 10, purge refused, nothing on a rolled-back run, the backfill — OR1, MR1–MR5);
 *   - (TX, NH, VL — VAT return stage S5) the «nur Steuer» receipt and template (`line_kind`, the
 *     template key `tax_only`, Soll cleared and derived, the shared select, the posting on the input
 *     account with base 0.00); «Vorsteuer nachholen» by the voucher date — within the calendar year
 *     two entries through 1179 (`receipt:{id}` / `receipt:{id}:vat`, `tax_entry_ref`, the window's
 *     grey line), across the year refused with financial's F-1 sentence, an output code never caught
 *     up; the postings pass the lock of the VAT accounts; the pickers ask the lock for the receipt's
 *     date. VS1 flipped with S5 (no longer blocked within the year).
 *   - (MO, FIN-MODULE-ONLY-001) an account «nur durch Module bebuchbar» is not offered and not
 *     taken as Soll (template, correction) nor as Haben (correction, payment method — owner
 *     2026-12-11); one stored before the flag is refused on the next save and at posting, a new
 *     capture from such a template leaves Soll open.
 *
 * Run: php tests/module-receipt.php
 * O needs the monorepo's vendor/ — `composer install` in the root. M needs a reachable MariaDB and
 * the `z77test` credentials in `%USERPROFILE%\.z77\mariadb.txt` or Z77_TEST_DB_*; without them M
 * is reported SKIPPED and the exit code reflects the offline section only.
 */

$root     = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$autoload = $root . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "module-receipt: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(1);
}
require $autoload;

use Z77\Module\Receipt\Entities\PaymentMethod;
use Z77\Module\Receipt\Entities\Receipt;
use Z77\Module\Receipt\Entities\ReceiptJournalPosting;
use Z77\Module\Receipt\Entities\ReceiptState;
use Z77\Module\Receipt\Entities\ReceiptTemplate;
use Z77\Module\Receipt\Services\InvalidMasterDataException;
use Z77\Module\Receipt\Services\InvalidReceiptException;
use Z77\Module\Receipt\Services\MasterDataCodeChangedException;
use Z77\Module\Receipt\Services\PaymentMethodService;
use Z77\Module\Receipt\Services\ReceiptCaptureService;
use Z77\Module\Receipt\Services\ReceiptCorrection;
use Z77\Module\Receipt\Services\ReceiptJournalPostingService;
use Z77\Module\Receipt\Services\ReceiptJournalService;
use Z77\Module\Receipt\Services\ReceiptRefusedException;
use Z77\Module\Receipt\Services\ReceiptRetention;
use Z77\Module\Receipt\Services\ReceiptTemplateService;
use Z77\Module\Receipt\Validators\PaymentMethodValidator;
use Z77\Module\Receipt\Validators\ReceiptTemplateValidator;
use Z77\Shared\Money\Money;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n"; }
}

function caught(callable $fn, string $class): ?\Throwable
{
    try { $fn(); } catch (\Throwable $e) { return $e instanceof $class ? $e : null; }
    return null;
}

function chf(string $decimal): Money
{
    return Money::fromDecimal($decimal, 'CHF');
}

/** A real JPEG (GD), so the DMS can build its variants. */
function jpeg(): string
{
    $img = imagecreatetruecolor(40, 30);
    imagefill($img, 0, 0, imagecolorallocate($img, 200, 120, 40));
    ob_start();
    imagejpeg($img, null, 80);

    return (string) ob_get_clean();
}

function png(): string
{
    $img = imagecreatetruecolor(8, 8);
    ob_start();
    imagepng($img);

    return (string) ob_get_clean();
}

$pdf = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

/** A receipt in memory. */
function receipt(string $text = '', string $amount = '45.50'): Receipt
{
    return new Receipt(new \DateTimeImmutable('2026-11-03'), chf($amount), $text, 7, 'Peter', new \DateTimeImmutable('2026-11-03 10:00'), 'dev-1', 'iPhone');
}

// ── O. offline ───────────────────────────────────────────────────────────

echo "O. Module direction, entities, template shape, photo sniff (offline)\n";

$sourceOf = static function (string $dir): string {
    $out = '';
    $it  = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if ($file->isFile() && str_ends_with($file->getFilename(), '.php')) {
            $out .= file_get_contents($file->getPathname()) . "\n";
        }
    }
    return $out;
};
$receiptSrc   = $sourceOf($root . '/packages/module-receipt/src');
$financialSrc = $sourceOf($root . '/packages/module-financial/src');
$dmsSrc       = $sourceOf($root . '/packages/module-dms/src');
$composer     = json_decode((string) file_get_contents($root . '/packages/module-receipt/composer.json'), true);
$finComposer  = json_decode((string) file_get_contents($root . '/packages/module-financial/composer.json'), true);

check('O1 module-receipt requires financial and dms; module-financial gains neither dms nor api (plan T4)',
    isset($composer['require']['z77/module-financial'], $composer['require']['z77/module-dms'])
    && !isset($finComposer['require']['z77/module-dms']) && !isset($finComposer['require']['z77/module-api']));
check('O2 neither module-financial nor module-dms names the receipt module; module-receipt never names module-api (wave 2 registers the targets)',
    !str_contains($financialSrc, 'Module\\Receipt') && !str_contains($dmsSrc, 'Module\\Receipt') && !str_contains($receiptSrc, 'Module\\Api'));
check('O3 no superglobal in the package (Rule 4) and no UploadService (the trusted system path, T2)',
    preg_match('/\$_(SERVER|POST|GET|FILES|COOKIE|REQUEST)\b/', $receiptSrc) === 0 && !str_contains($receiptSrc, 'UploadService'));
$config = require $root . '/packages/module-receipt/src/App/Config/receiptConfig.inc.php';
check('O4 the config announces Receipt and ReceiptJournalPosting and registers the check under period-close, ledger-report, vat-return; no view area',
    $config['doctrineEntities'] === [Receipt::class, ReceiptJournalPosting::class] && $config['viewArea'] === false
    && array_keys($config['openWorkChecks']) === ['period-close', 'ledger-report', 'vat-return']);

$r = receipt();
check('O5 a fresh receipt is captured and misses Text, Soll, Haben, MWST — in that order', $r->isCaptured() && $r->getState() === ReceiptState::Captured
    && $r->missing() === ['Text', 'Soll', 'Haben', 'MWST'] && !$r->isComplete());
$tanken = new ReceiptTemplate(['code' => 'Tanken', 'label' => 'Tanken', 'debit_account' => '6200', 'tax_code' => 'vi', 'position' => 10]);
$r->applyTemplate($tanken);
check('O6 the template normalizes (code lower, tax code upper) and applies the DEBIT account and the code — not the credit side (E10)',
    $tanken->getCode() === 'tanken' && $tanken->getTaxCode() === 'VI' && $r->getTemplateCode() === 'tanken'
    && $r->getDebitAccount() === '6200' && $r->getCreditAccount() === null && $r->getTaxCode() === 'VI' && !$r->isWithoutVat() && $r->missing() === ['Text', 'Haben']);
$kasse = new PaymentMethod(['code' => 'Kasse', 'label' => 'Kasse', 'credit_account' => '1000', 'position' => 10]);
$r->applyPaymentMethod($kasse);
check('O6b the payment method («Bezahlt mit», E10) resolves the credit account and is recorded by code', $kasse->getCode() === 'kasse'
    && $r->getPaymentMethodCode() === 'kasse' && $r->getCreditAccount() === '1000' && $r->missing() === ['Text']);
$parken = new ReceiptTemplate(['code' => 'parken', 'label' => 'Parkgebühr', 'debit_account' => '6200', 'tax_code' => '']);
$r2 = receipt('Parkhaus');
$r2->applyTemplate($parken);
$r2->applyPaymentMethod($kasse);
check('O7 a template with an empty tax code means «without VAT» — with a payment method the receipt is complete', $parken->isWithoutVat() && $r2->isWithoutVat() && $r2->getTaxCode() === null && $r2->isComplete());
$whole = receipt('Coop', '50.00');
$whole->applyTemplate($tanken);
$whole->applyPaymentMethod($kasse);
$part = $whole->splitOff(chf('12.30'), 'Owner', new \DateTimeImmutable('2026-11-20'));
check('O7b split (E12): the parts sum to the original; the new part shares photo, date, text, payment method and credit, capture data; its debit and VAT stay open, no capture key',
    $whole->getAmount()->toDecimal() === '37.70' && $part->getAmount()->toDecimal() === '12.30' && $part->getDocumentId() === $whole->getDocumentId()
    && $part->getReceiptDate() == $whole->getReceiptDate() && $part->getText() === 'Coop' && $part->getPaymentMethodCode() === 'kasse' && $part->getCreditAccount() === '1000'
    && $part->getCapturedBy() === 'Peter' && $part->getDeviceId() === 'dev-1' && $part->getDebitAccount() === null && $part->missing() === ['Soll', 'MWST']
    && $part->getCaptureKey() === null && $part->isCaptured() && $whole->getChangedBy() === 'Owner');
check('O7c a split part must be positive and smaller than the receipt',
    caught(fn() => $whole->splitOff(chf('37.70'), 'O', new \DateTimeImmutable()), \LogicException::class) !== null
    && caught(fn() => $whole->splitOff(chf('0.00'), 'O', new \DateTimeImmutable()), \LogicException::class) !== null);
check('O7d the proposed cut-off is TODAY at midnight (owner decision E16 — replaces E11\'s «last day of the previous month»)',
    ReceiptJournalPostingService::defaultCutOff(new \DateTimeImmutable('2026-11-12 15:00'))->format('Y-m-d H:i') === '2026-11-12 00:00'
    && ReceiptJournalPostingService::defaultCutOff(new \DateTimeImmutable('2026-01-05'))->format('Y-m-d') === '2026-01-05'
    && ReceiptJournalPostingService::defaultCutOff()->format('Y-m-d') === (new \DateTimeImmutable('today'))->format('Y-m-d'));
check('O8 the VAT decision is a code OR «without VAT», never both (the entity refuses)',
    caught(fn() => $r2->correct(new \DateTimeImmutable('2026-11-03'), chf('1.00'), 'x', '6200', '1000', 'VI', true, 'P', new \DateTimeImmutable()), \LogicException::class) !== null);
check('O9 a non-positive amount is refused by the entity; an incomplete receipt cannot be posted',
    caught(fn() => receipt('x', '0.00'), \LogicException::class) !== null
    && caught(fn() => receipt()->post('2026/1', new ReceiptJournalPosting('P', new \DateTimeImmutable(), 1, chf('1.00')), 'P', new \DateTimeImmutable()), \LogicException::class) !== null);
$r2->post('2026/5', new ReceiptJournalPosting('P', new \DateTimeImmutable(), 1, chf('1.00')), 'P', new \DateTimeImmutable());
check('O10 posted: state, entry ref, who; a posted receipt refuses a correction and a second posting',
    $r2->isPosted() && $r2->getLedgerEntryRef() === '2026/5' && $r2->getPostedBy() === 'P'
    && caught(fn() => $r2->correct(new \DateTimeImmutable('2026-11-03'), chf('1.00'), 'x', null, null, null, false, 'P', new \DateTimeImmutable()), \LogicException::class) !== null);
check('O11 «Handy <user> · <device>» for a device capture, the name alone without a device (E8)',
    receipt()->capturedByLabel() === 'Handy Peter · iPhone'
    && (new Receipt(new \DateTimeImmutable('2026-11-03'), chf('1.00'), '', 1, 'Peter', new \DateTimeImmutable()))->capturedByLabel() === 'Peter');
$a = new ReceiptTemplate(['code' => 'a', 'position' => 20]);
$b = new ReceiptTemplate(['code' => 'b', 'position' => 10]);
$tiles = [$a, $b];
usort($tiles, [ReceiptTemplate::class, 'compare']);
check('O12 the tile order is position first', array_map(static fn($t) => $t->getCode(), $tiles) === ['b', 'a']);
$bad = new ReceiptTemplateValidator(new ReceiptTemplate(['code' => '1x', 'label' => '', 'icon' => '<svg>', 'debit_account' => '6200']));
$bad->isValid();
check('O13 the format-only validator: code shape, label required, icon a key',
    $bad->hasFieldError('code') && $bad->hasFieldError('label') && $bad->hasFieldError('icon'));
$empty = new ReceiptTemplateValidator(new ReceiptTemplate(['code' => 'ok', 'label' => 'Ok']));
$noCredit = new PaymentMethodValidator(new PaymentMethod(['code' => 'x', 'label' => '']));
check('O14 a template without debit and a payment method without credit account are refused; the short code too',
    !$empty->isValid() && $empty->hasFieldError('debit_account') && !$noCredit->isValid() && $noCredit->hasFieldError('credit_account') && $noCredit->hasFieldError('code') && $noCredit->hasFieldError('label'));
$sniff = static function (string $bytes): array { $e = []; $m = ReceiptCaptureService::sniff($bytes, $e); return [$m, $e['photo'] ?? '']; };
check('O15 the photo is judged by its BYTES: JPEG, PNG, PDF taken', $sniff(jpeg())[0] === 'image/jpeg' && $sniff(png())[0] === 'image/png' && $sniff($pdf)[0] === 'application/pdf');
check('O16 … a text file, an empty upload and one byte over the limit refused, with a German message',
    $sniff("MZ\x90\x00 not a photo")[0] === null && str_contains($sniff('hello')[1], 'Nur ein Foto')
    && $sniff('')[1] === 'Das Foto fehlt.' && $sniff(str_repeat('a', ReceiptCaptureService::MAX_PHOTO_BYTES + 1))[0] === null);

// The legal retention of a posted receipt's photo (owner 2026-11-15, OR 958f): end of the fiscal year + 10.
$fy = static fn(string $from, string $to) => new \Z77\Module\Financial\Entities\FiscalYear('x', new \DateTimeImmutable($from), new \DateTimeImmutable($to));
check('OR1 retention: the end of the fiscal year covering the receipt date + 10 years; without a fiscal year 31.12. of the calendar year + 10; 29.02. ends on 28.02.',
    ReceiptRetention::until(new \DateTimeImmutable('2026-11-03'), $fy('2026-01-01', '2026-12-31')) === '2036-12-31'
    && ReceiptRetention::until(new \DateTimeImmutable('2026-11-03'), $fy('2026-07-01', '2027-06-30')) === '2037-06-30'
    && ReceiptRetention::until(new \DateTimeImmutable('2026-03-05'), null) === '2036-12-31'
    && ReceiptRetention::until(new \DateTimeImmutable('2027-12-01'), $fy('2027-03-01', '2028-02-29')) === '2038-02-28'
    && ReceiptRetention::YEARS === 10);
$retDoc = new \Z77\Module\Dms\Entities\Document();
$retDoc->setRetentionUntil('2036-12-31');
$retNull = new \Z77\Module\Dms\Entities\Document();
check('OR2 a DATE deadline covers its whole last day (RECEIPT-RETAIN-002): retained on 31.12.2036 23:59, free on 01.01.2037 00:00; no deadline = not retained',
    $retDoc->isRetained(strtotime('2036-12-31 23:59:00')) && !$retDoc->isRetained(strtotime('2037-01-01 00:00:00')) && $retDoc->isRetained(strtotime('2030-06-01'))
    && !$retNull->isRetained());

// ── O. the API targets and the app screen (wave 2, part E) ──
$receiptConfig = require $root . '/packages/module-receipt/src/App/Config/receiptConfig.inc.php';
$targets = [
    'receipt-templates' => \Z77\Module\Receipt\Api\ReceiptTemplatesService::class,
    'payment-methods'   => \Z77\Module\Receipt\Api\PaymentMethodsService::class,
    'receipts'          => \Z77\Module\Receipt\Api\ReceiptsService::class,
];
check('O17 the config registers the three targets, offers the scope receipt.capture to app users — minimum role EDITOR in the backend, never for members (ADR-058) — and contributes the app screen',
    ($receiptConfig['apiServices'] ?? null) === $targets && isset($receiptConfig['apiDeviceScopes']['receipt.capture']['label'], $receiptConfig['apiDeviceScopes']['receipt.capture']['hint'])
    && ($receiptConfig['apiDeviceScopes']['receipt.capture']['realms'] ?? null) === ['backend' => \Z77\Core\Config\AuthRole::EDITOR]
    && ($receiptConfig['appScreens']['receipt']['scope'] ?? '') === 'receipt.capture' && ($receiptConfig['appScreens']['receipt']['template'] ?? '') === 'App/receipt'
    && is_file($root . '/packages/module-receipt/res/view/templates/App/receipt.tpl.php')
    && is_file($root . '/packages/module-receipt/res/assets/js/app/receipt.js') && is_file($root . '/packages/module-receipt/res/assets/js/app/receipt.min.js'));
$scopes = [];
foreach ($targets as $endpoint => $class) {
    $svc = new $class();
    $scopes[$endpoint] = [$svc->scopeFor('get', []), $svc->scopeFor('post', [])];
}
check('O18 each target declares receipt.capture for exactly its method: the lists GET, receipts POST (anything else 405)',
    $scopes === ['receipt-templates' => ['receipt.capture', null], 'payment-methods' => ['receipt.capture', null], 'receipts' => [null, 'receipt.capture']], json_encode($scopes));
$machine = new \Z77\Shared\Api\ApiRequest('example-client', [], [], null, 'pilot', method: 'post', body: ['amount' => '1.00'],
    principal: new \Z77\Shared\Auth\ApiPrincipal('example-client', 'pilot'), idempotencyKey: 'k-00000001');
$refusals = array_map(static fn(string $class) => (new $class())->handle($machine), $targets);
check('O19 a machine (bearer) caller is refused by every target with 403 before anything is read or written (the gateway\'s scope check lets it through, ADR-057)',
    array_map(static fn($r) => [$r->status, $r->errorCode], $refusals) === array_fill_keys(array_keys($targets), [403, 'forbidden']));
$apiDevice = \Z77\Shared\Auth\ApiPrincipal::device('7', 'iPhone Peter', '5', 'backend', '3', 'Peter Muster', ['receipt.capture']);
$sub = (new \Z77\Module\Receipt\Api\ReceiptsService())->handle(new \Z77\Shared\Api\ApiRequest('device', ['x'], method: 'post', principal: $apiDevice));
check('O20 a sub-path of a target is 404 unknown_endpoint', $sub->status === 404 && $sub->errorCode === 'unknown_endpoint');
$offered = defined(ReceiptTemplate::class . '::ICONS') ? array_keys(constant(ReceiptTemplate::class . '::ICONS')) : [];
check('O21 the phone draws every symbol the backend offers (ReceiptTemplate::ICONS ⊆ ReceiptIcons::GLYPHS); an unknown key draws the default',
    $offered !== [] && array_diff($offered, array_keys(\Z77\Module\Receipt\Services\ReceiptIcons::GLYPHS)) === []
    && \Z77\Module\Receipt\Services\ReceiptIcons::resolve('rocket') === \Z77\Module\Receipt\Services\ReceiptIcons::DEFAULT, json_encode($offered));

// ── S. the backend screens, offline (wave 2 D1: board «Belegvorlagen» / «Belegjournal», E10) ──

echo "S. Backend screens — navigation, mounts, fragments, templates, help (offline)\n";

$pkg      = $root . '/packages/module-receipt';
$tplDir   = $pkg . '/res/view/templates/Backend';
$tpl      = static fn(string $rel): string => (string) @file_get_contents($tplDir . '/' . $rel . '.tpl.php');
$uiSrc    = $sourceOf($pkg . '/src/Ui');
$seed     = json_decode((string) file_get_contents($pkg . '/data/framework/routing/navigation.d/module-receipt.json'), true);
$seedKeys = array_column($seed, null, 'key');
check('S1 the seed ships three leaves: «Belegjournal» under Finanzen, «Belegvorlagen» and «Zahlungsarten» under Stammdaten › Finanzen — backend/finance routes to the three mounts',
    array_keys($seedKeys) === ['belegjournal', 'belegvorlagen', 'zahlungsarten']
    && $seedKeys['belegjournal']['parent_key'] === 'finanzen' && $seedKeys['belegjournal']['controller'] === 'receipt-journal'
    && $seedKeys['belegvorlagen']['parent_key'] === 'stammdaten-finanzen' && $seedKeys['belegvorlagen']['controller'] === 'receipt-template'
    && $seedKeys['zahlungsarten']['parent_key'] === 'stammdaten-finanzen' && $seedKeys['zahlungsarten']['controller'] === 'payment-method'
    && array_unique(array_column($seed, 'group')) === ['finance'] && array_unique(array_column($seed, 'module')) === ['backend'] && array_unique(array_column($seed, 'action')) === ['list']);

// A fresh install merges every seed: «Belegjournal» right after «Journal», the master data after «MWST-Codes».
$navRoots  = array_map(static fn(string $p) => $root . '/packages/' . $p . '/data', ['kernel/core', 'module-financial', 'module-vat', 'module-mandator', 'module-receipt']);
$navMerged = \Z77\Shared\Import\NavigationSeeds::merge(\Z77\Shared\Import\NavigationSeeds::read(\Z77\Shared\Import\NavigationSeeds::discover($navRoots)), [])['records'];
$navByKey  = array_column(array_filter($navMerged, static fn($r) => $r['key'] !== null), null, 'key');
$navKids   = static function (string $parent) use ($navMerged, $navByKey): array {
    $kids = array_values(array_filter($navMerged, static fn($r) => $r['parent_id'] === ($navByKey[$parent]['id'] ?? -1)));
    usort($kids, static fn($a, $b) => $a['sort_key'] <=> $b['sort_key']);
    return array_column($kids, 'name');
};
check('S2 fresh install: Finanzen = Journal, Belegjournal, Auswertungen, …; Stammdaten › Finanzen ends with MWST-Codes, Belegvorlagen, Zahlungsarten',
    array_slice($navKids('finanzen'), 0, 3) === ['Journal', 'Belegjournal', 'Auswertungen']
    && array_slice($navKids('stammdaten-finanzen'), -3) === ['MWST-Codes', 'Belegvorlagen', 'Zahlungsarten'], json_encode([$navKids('finanzen'), $navKids('stammdaten-finanzen')], JSON_UNESCAPED_UNICODE));

$hosts = [
    'ReceiptJournal'  => [\Z77\Module\Receipt\Ui\ReceiptJournalControllerTrait::class,  'journal',        'Backend/ReceiptJournalController',  'receipt-journal'],
    'ReceiptTemplate' => [\Z77\Module\Receipt\Ui\ReceiptTemplateControllerTrait::class, 'templates',      'Backend/ReceiptTemplateController', 'receipt-template'],
    'PaymentMethod'   => [\Z77\Module\Receipt\Ui\PaymentMethodControllerTrait::class,   'paymentMethods', 'Backend/PaymentMethodController',   'payment-method'],
];
$hostOk = true;
foreach ($hosts as $name => [$trait, $layout, $path, $url]) {
    $host   = (string) @file_get_contents($root . '/packages/module-backend/src/Ui/Controllers/Finance/' . $name . 'Controller.php');
    $config = (string) @file_get_contents($root . '/packages/module-backend/src/Ui/Config/Finance/' . lcfirst($name) . 'ControllerConfig.inc.php');
    $pinned = \Z77\Module\Receipt\Ui\ReceiptLayout::$layout()['levelElements']['body']['main'][0] ?? [];
    $hostOk = $hostOk && str_contains($host, 'use ' . substr($trait, strrpos($trait, '\\') + 1) . ';') && str_contains($host, 'extends BackendAbstractController')
        && str_contains($config, 'ReceiptLayout::' . $layout . '()')
        && $pinned === ['nameSpace' => 'Z77\Module\Receipt', 'path' => $path, 'name' => 'listAction'];
}
check('S3 three thin hosts in module-backend (ADR-018): Finance/{ReceiptJournal,ReceiptTemplate,PaymentMethod}Controller use the traits; their layout configs pin the fragment\'s listAction in module-receipt', $hostOk);
check('S4 the mount URLs live once, in ReceiptLayout, and match the seed routes',
    \Z77\Module\Receipt\Ui\ReceiptLayout::JOURNAL_BASE === '/backend/finance/receipt-journal' && \Z77\Module\Receipt\Ui\ReceiptLayout::TEMPLATE_BASE === '/backend/finance/receipt-template'
    && \Z77\Module\Receipt\Ui\ReceiptLayout::PAYMENT_METHOD_BASE === '/backend/finance/payment-method'
    && substr_count($uiSrc, "'/backend/finance/") === 3);

$methods = static fn(string $trait): array => array_map(static fn(\ReflectionMethod $m) => $m->getName(), (new \ReflectionClass($trait))->getMethods());
$csrfOn  = static fn(string $trait, string $method): bool => (new \ReflectionMethod($trait, $method))->getAttributes(\Z77\Shared\Attributes\Csrf::class) !== [];
$jm      = $methods(\Z77\Module\Receipt\Ui\ReceiptJournalControllerTrait::class);
check('S5 the journal fragment: list, edit, confirm-bank and release-movement (ADR-061 stage C5), split, confirm-delete, the three fill helpers (template, payment, tax — the «nur Steuer» lock, RECEIPT-TAXONLY-LOCK-001), confirm-post, post — every write #[Csrf]; no other write path',
    array_values(array_intersect(['listAction', 'editAction', 'confirmBankAction', 'releaseMovementAction', 'splitAction', 'confirmDeleteAction', 'templateFillAction', 'paymentFillAction', 'taxFillAction', 'confirmPostAction', 'postAction'], $jm)) === ['listAction', 'editAction', 'confirmBankAction', 'releaseMovementAction', 'splitAction', 'confirmDeleteAction', 'templateFillAction', 'paymentFillAction', 'taxFillAction', 'confirmPostAction', 'postAction']
    && $csrfOn(\Z77\Module\Receipt\Ui\ReceiptJournalControllerTrait::class, 'confirmBankAction') && $csrfOn(\Z77\Module\Receipt\Ui\ReceiptJournalControllerTrait::class, 'releaseMovementAction')
    && $csrfOn(\Z77\Module\Receipt\Ui\ReceiptJournalControllerTrait::class, 'editAction') && $csrfOn(\Z77\Module\Receipt\Ui\ReceiptJournalControllerTrait::class, 'splitAction')
    && $csrfOn(\Z77\Module\Receipt\Ui\ReceiptJournalControllerTrait::class, 'confirmDeleteAction') && $csrfOn(\Z77\Module\Receipt\Ui\ReceiptJournalControllerTrait::class, 'postAction')
    && count(array_filter($jm, static fn($m) => str_ends_with($m, 'Action'))) === 11);
$masterOk = true;
foreach ([\Z77\Module\Receipt\Ui\ReceiptTemplateControllerTrait::class, \Z77\Module\Receipt\Ui\PaymentMethodControllerTrait::class] as $trait) {
    $mm = $methods($trait);
    $toggle = (new \ReflectionMethod($trait, 'toggleActiveAction'));
    // The template window has the VAT select's fill helper too (`tax-fill`, the «nur Steuer» lock — reads only).
    $masterOk = $masterOk && array_values(array_filter($mm, static fn($m) => str_ends_with($m, 'Action'))) === ($trait === \Z77\Module\Receipt\Ui\ReceiptTemplateControllerTrait::class
            ? ['listAction', 'addAction', 'editAction', 'taxFillAction', 'toggleActiveAction'] : ['listAction', 'addAction', 'editAction', 'toggleActiveAction'])
        && $csrfOn($trait, 'addAction') && $csrfOn($trait, 'editAction')
        && $toggle->getAttributes(\Z77\Shared\Attributes\Fetch::class) !== [] && $toggle->getAttributes(\Z77\Shared\Attributes\HttpMethod::class) !== [];
}
check('S6 the two master-data fragments: list, add, edit and the «Aktiv» switch (Fetch, POST), the template window its `tax-fill` — NO delete (receipts keep the code, ADR-043 decision 19)', $masterOk);
check('S7 Rule 4 / Rule 3: no superglobal and no hand-made response in the screens; the photo address comes from module-dms (MediaField), never built here',
    !preg_match('/\$_(GET|POST|SERVER|REQUEST|FILES|COOKIE)\b/', $uiSrc) && !preg_match('/new\s+\\\\?(Z77\\\\Core\\\\Http\\\\Response\\\\)?(Html|Redirect|Fetch|Json|Bytes)Response\s*\(/', $uiSrc)
    && str_contains($uiSrc, 'MediaField::previewUrl(') && str_contains($uiSrc, 'MediaField::thumbUrl(')
    && !str_contains($uiSrc . implode('', array_map('file_get_contents', glob($tplDir . '/*/*.tpl.php'))), '/document/preview'));
$dmsField = (string) file_get_contents($root . '/packages/module-dms/src/Ui/MediaField.php');
check('S8 module-dms builds the gated preview address in ONE place: MediaField::previewUrl() (thumbUrl() goes through it)',
    substr_count($dmsField, "'/document/preview?id='") === 1 && str_contains($dmsField, "self::previewUrl(\$doc, \$base, 's')"));

$backendTemplates = glob($tplDir . '/*/*.tpl.php');
check('S9 the templates: the journal ten (list, action cell, toolbar, list help, window, window help, split, delete, confirmation, the bank window), the two master-data lists six each (list, row, action cell, window, two helps)',
    count(glob($tplDir . '/ReceiptJournalController/*.tpl.php')) === 10 && count(glob($tplDir . '/ReceiptTemplateController/*.tpl.php')) === 6
    && count(glob($tplDir . '/PaymentMethodController/*.tpl.php')) === 6, (string) count($backendTemplates));
$windows = ['ReceiptJournalController/edit', 'ReceiptJournalController/split', 'ReceiptJournalController/confirmDelete', 'ReceiptTemplateController/edit', 'PaymentMethodController/edit'];
$winOk   = true;
foreach ($windows as $w) {
    $src   = $tpl($w);
    $winOk = $winOk && str_contains($src, 'data-window="') && str_contains($src, "partial('partials/modalActions'") && !str_contains($src, 'be-modal__footer')
        // The first content block: a field, the document view — or, in the delete window that has no
        // field since the switch «Foto auch löschen» is gone (owner 2026-11-20), its summary table.
        && preg_match('/<div class="be-(form__grid|form__field|docview|list__table)/', $src, $fm, PREG_OFFSET_CAPTURE) === 1 && strpos($src, "partial('partials/modalActions'") < $fm[0][1] && str_contains($src, 'name="csrf_token"');
}
check('S10 every window declares its mask, carries the session token and opens with the shared action row (ADR-049) — before any field or content, no footer', $winOk);
check('S11 the receipt window: «Aufteilen …» (ghost) and «Löschen …» (danger) load into the window; the version travels; the photo beside the fields (.be-docview); template and «Bezahlt mit» fill through core.js «fill» (no script, Rule 7)',
    str_contains($tpl('ReceiptJournalController/edit'), "/split?id=' . \$id) . '\" data-window-link") && str_contains($tpl('ReceiptJournalController/edit'), 'be-btn be-btn--danger" href="\' . e($actionBase . \'/confirm-delete?id=')
    && str_contains($tpl('ReceiptJournalController/edit'), 'name="version"') && str_contains($tpl('ReceiptJournalController/edit'), 'class="be-docview"')
    && str_contains($tpl('ReceiptJournalController/edit'), "data-fill-url=\"<?= e(\$actionBase . '/template-fill') ?>\"") && str_contains($tpl('ReceiptJournalController/edit'), "data-fill-url=\"<?= e(\$actionBase . '/payment-fill') ?>\"")
    && str_contains($tpl('ReceiptJournalController/edit'), 'data-fill-key="debit"') && str_contains($tpl('ReceiptJournalController/edit'), 'data-fill-key="credit"') && str_contains($tpl('ReceiptJournalController/edit'), 'data-fill-key="tax_code"')
    && !preg_match('/<script\b/i', implode('', array_map('file_get_contents', $backendTemplates))));
check('S12 the list: a fetch region; the state icon opens the window from that region; the cells label their magnifiers; «vollständig» / «Konten fehlen»; the totals per VAT code and the row «fehlt»',
    str_contains($tpl('ReceiptJournalController/listAction'), 'data-fetch-region="<?= e($region) ?>"') && str_contains($tpl('ReceiptJournalController/listAction'), 'data-origin="region:<?= e($region) ?>"')
    && substr_count($tpl('ReceiptJournalController/listAction'), "for=\"<?= e(\$definition->inputId('f_") === 8   // four per tab: the journal and «Verbuchte Journale» (2026-12-20)
    && str_contains($tpl('ReceiptJournalController/listAction'), '>vollständig<') && str_contains($tpl('ReceiptJournalController/listAction'), "'Konten fehlen'")
    && str_contains($tpl('ReceiptJournalController/listAction'), 'data-journal-totals') && str_contains($tpl('ReceiptJournalController/listAction'), 'data-journal-missing'));
check('S13 the action cell: «Journal verbuchen …» green (confirm), opening the posting window, disabled with its reason while empty; the toolbar two tabs; the confirmation is the shared window (partials/postConfirm, E16) with the cut-off as its filter and the {id}:{version} pairs',
    str_contains($tpl('ReceiptJournalController/act'), 'be-btn be-btn--confirm') && str_contains($tpl('ReceiptJournalController/act'), "'/confirm-post'") && str_contains($tpl('ReceiptJournalController/act'), 'data-window-open="<?= e($url) ?>"')
    && str_contains($tpl('ReceiptJournalController/act'), 'disabled title="Das Belegjournal ist leer')
    && str_contains($tpl('ReceiptJournalController/toolbar'), "'Im Journal'") && str_contains($tpl('ReceiptJournalController/toolbar'), "'Verbuchte Journale'")
    && str_contains($tpl('ReceiptJournalController/confirmPost'), "\$this->partial('partials/postConfirm'") && str_contains($tpl('ReceiptJournalController/confirmPost'), "'cutoff' => \$cutOff->format('Y-m-d'), 'rec' =>")
    && str_contains($tpl('ReceiptJournalController/confirmPost'), "'action'  => \$actionBase . '/confirm-post'"));

// Help (ADR-048): a section for every field a window or list names — F1 lands where the user is.
$helpKeys = static function (string $src): array {
    preg_match_all('/<section data-help-field="([a-z_]+)"/', $src, $m);
    return $m[1];
};
$fieldKeys = static function (string $src): array {
    preg_match_all('/\sname="([a-z_]+)(?:\[\])?"/', $src, $n);
    preg_match_all('/data-help-key="([a-z_]+)"/', $src, $k);
    // `debit_kept`: the hidden carrier of the «nur Steuer» lock (core.js «fill»), no field of its own.
    return array_values(array_diff(array_unique(array_merge($n[1], $k[1])), ['csrf_token', '_origin', 'version', 'entity_csrf', 'rec', 'cutoff', 'debit_kept']));
};
$helpOk = [];
foreach ([
    'ReceiptJournalController/edit.help'  => ['ReceiptJournalController/edit', 'ReceiptJournalController/split', 'ReceiptJournalController/confirmDelete'],
    'ReceiptTemplateController/edit.help' => ['ReceiptTemplateController/edit'],
    'PaymentMethodController/edit.help'   => ['PaymentMethodController/edit'],
] as $help => $forms) {
    $need = array_merge(...array_map(static fn($f) => $fieldKeys($tpl($f)), $forms));
    $missingHelp = array_diff($need, $helpKeys($tpl($help)));
    // …and no orphan: a section whose field is gone (the former «delete_photo», owner 2026-11-20).
    $orphanHelp  = array_diff($helpKeys($tpl($help)), $need);
    if ($missingHelp !== [] || $orphanHelp !== [] || !str_contains($tpl($help), '<h3>')) {
        $helpOk[$help] = ['missing' => array_values($missingHelp), 'orphan' => array_values($orphanHelp)];
    }
}
$listHelp = $tpl('ReceiptJournalController/list.help');
check('S14 every window field has its help section and every section its field (receipt: date, amount, text, template, payment_method, debit, credit, tax_code, bank, split — no delete_photo since the photo always goes to the trash; template: label, code, icon, position, debit_account, tax_code; payment method: label, code, bank_account_code, credit_account, position) behind a general heading',
    $helpOk === [] && count($helpKeys($tpl('ReceiptJournalController/edit.help'))) === 10, json_encode($helpOk));
check('S15 the list helps: the journal one a section for «Zahlungen suchen …», one per magnifier and one for the cut-off; the two master-data lists a short help each; every list attaches its help in the toolbar (HELP-003)',
    $helpKeys($listHelp) === ['bank', 'f_date', 'f_text', 'f_amount', 'f_by', 'cutoff'] && str_contains($tpl('ReceiptTemplateController/list.help'), '<h3>Belegvorlagen</h3>')
    && str_contains($tpl('PaymentMethodController/list.help'), '<h3>Zahlungsarten</h3>') && substr_count($uiSrc, "toolbar: true)") === 3);
check('S16 the symbol set (ReceiptTemplate::ICONS) is what the window offers, every key a valid icon key',
    array_reduce(array_keys(ReceiptTemplate::ICONS), static function ($ok, $key) {
        $v = new ReceiptTemplateValidator(new ReceiptTemplate(['code' => 'ok', 'label' => 'Ok', 'icon' => $key, 'debit_account' => '6200']));
        $v->isValid();
        return $ok && !$v->hasFieldError('icon');
    }, true) && str_contains($tpl('ReceiptTemplateController/edit'), 'ReceiptTemplate::ICONS as $key => $name'));
$css = (string) file_get_contents($root . '/packages/module-backend/res/assets/css/base.css');
check('S17 the backend stylesheet carries the shared blocks the screens use: .be-docview (document beside its record), .be-list__thumb, .be-form__missing, .be-form__field--full (built from the SCSS)',
    str_contains($css, '.be-docview{') && str_contains($css, '.be-list__thumb{') && str_contains($css, '.be-form__missing{') && str_contains($css, '.be-form__field--full{'));

// ── M. database ──────────────────────────────────────────────────────────

$credentials = [
    'host'     => getenv('Z77_TEST_DB_HOST') ?: 'localhost',
    'user'     => getenv('Z77_TEST_DB_USER') ?: 'z77test',
    'password' => getenv('Z77_TEST_DB_PASSWORD') ?: '',
];
if ($credentials['password'] === '') {
    $file = rtrim((string) (getenv('USERPROFILE') ?: getenv('HOME')), '/\\') . '/.z77/mariadb.txt';
    foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $credLine) {
        if (str_starts_with($credLine, $credentials['user'] . '=')) {
            $credentials['password'] = substr($credLine, strlen($credentials['user']) + 1);
        }
    }
}
if ($credentials['password'] === '' || !class_exists(\Doctrine\DBAL\DriverManager::class)) {
    echo "M. Database — SKIPPED (no z77test password: %USERPROFILE%\\.z77\\mariadb.txt or Z77_TEST_DB_PASSWORD)\n";
    echo "\n{$pass} passed, {$fail} failed (M skipped)\n";
    exit($fail === 0 ? 0 : 1);
}

echo "M. Database (throwaway schema)\n";

$dbName = 'z77test_' . bin2hex(random_bytes(4));
$admin  = \Doctrine\DBAL\DriverManager::getConnection([
    'driver' => 'pdo_mysql', 'host' => $credentials['host'],
    'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$admin->executeStatement("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

define('ABS_BASE_PATH', str_replace('\\', '/', sys_get_temp_dir()) . '/z77-module-receipt-' . getmypid());
define('DEBUG', false);
$base = ABS_BASE_PATH;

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
register_shutdown_function(static function () use ($admin, $dbName, $rm, $base): void {
    try { $admin->executeStatement("DROP DATABASE IF EXISTS `{$dbName}`"); } catch (\Throwable) {}
    $rm($base);
});

// The REAL packages: their configs announce the entities, their res/migrations hold the migrations.
$packages = [
    'Vat'       => $root . '/packages/module-vat',
    'Mandator'  => $root . '/packages/module-mandator',
    'Financial' => $root . '/packages/module-financial',
    'Dms'       => $root . '/packages/module-dms',
    'Receipt'   => $root . '/packages/module-receipt',
];
$namespaces = "'Z77\\\\Shared\\\\' => ['sourcePaths' => ['{$root}/packages/kernel/shared']],\n";
foreach ($packages as $name => $path) {
    $namespaces .= "'Z77\\\\Module\\\\{$name}\\\\' => ['sourcePaths' => ['{$path}']],\n";
}
$write('config/vendor/fileFinder.inc.php', "<?php return ['resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'], 'namespaces' => [\n{$namespaces}]];");
$write('config/vendor/moduleManager.inc.php', "<?php return ['modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'receipt', 'modules' => ['vat' => [], 'mandator' => [], 'financial' => [], 'dms' => [], 'receipt' => []]];");
$write('config/systemConfig.inc.php', "<?php return ['canonicalBaseUrl' => '', 'baseCurrency' => 'CHF'];");
$write('config/i18n.inc.php', "<?php return ['defaultLanguage' => 'de', 'languages' => ['de']];");
$write('config/client/database.inc.php', '<?php return ' . var_export([
    'host' => $credentials['host'], 'port' => null, 'name' => $dbName,
    'user' => $credentials['user'], 'password' => $credentials['password'],
], true) . ';');
@mkdir($base . '/data/framework/vat', 0777, true);
foreach (['tax_codes', 'tax_rates'] as $seedName) {
    copy($packages['Vat'] . '/data/framework/vat/' . $seedName . '.default.json', $base . '/data/framework/vat/' . $seedName . '.json');
}

/** A fresh request: new DI, new UnifiedEntityManager, empty identity map — and NO AuthService (the device channel is stateless). */
$wire = static function () use ($base): \Z77\Persistence\Resolver\UnifiedEntityManager {
    gc_collect_cycles();
    static $previous = null;
    if ($previous !== null) {
        foreach ((new \ReflectionProperty($previous, 'managerCache'))->getValue($previous) as $manager) {
            if ($manager instanceof \Z77\Persistence\Doctrine\DoctrineEntityManager) {
                (new \ReflectionProperty($manager, 'holder'))->getValue($manager)->current()->getConnection()->close();
            }
        }
    }
    \Z77\Core\DI::getInstance(true)
        ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
        ->set('FileFinder', fn($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
        ->set('ConfigManager', fn($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
        ->set('ModuleManager', fn($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
        ->set('I18n', fn($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
        ->set('DataSourceResolver', fn() => new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']), true)
        ->set('UnifiedEntityManager', fn($c) => new \Z77\Persistence\Resolver\UnifiedEntityManager($c->get('DataSourceResolver')), true);
    \Z77\Core\DI::getCacheManager()->setCacheDir($base . '/var/cache');

    return $previous = \Z77\Core\DI::getUnifiedEntityManager();
};
$em = $wire();

$db = \Doctrine\DBAL\DriverManager::getConnection(['driver' => 'pdo_mysql', 'dbname' => $dbName] + [
    'host' => $credentials['host'], 'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$count = fn(string $table) => (int) $db->fetchOne("SELECT COUNT(*) FROM {$table}");
$docs  = fn() => json_decode((string) @file_get_contents($base . '/data/documents/documents.json'), true) ?: [];
$folderPath = function (int $folderId) use ($base): string {
    $folders = array_column(json_decode((string) file_get_contents($base . '/data/documents/folders.json'), true), null, 'id');
    $names = [];
    for ($id = $folderId; isset($folders[$id]) && $folders[$id]['parent_id'] !== null; $id = (int) $folders[$id]['parent_id']) {
        array_unshift($names, $folders[$id]['name']);
    }
    return implode('/', $names);
};

$run = static function (array $input): array {
    $app = \Z77\Persistence\Doctrine\Console\MigrationsApplication::create(
        \Z77\Persistence\Doctrine\Bootstrap::buildEntityManager(),
        \Z77\Persistence\Doctrine\Console\MigrationDirectories::collect(\Z77\Core\DI::getModuleManager(), \Z77\Core\DI::getFileFinder()),
        \Z77\Core\DI::getCacheManager()->generatedPhp(),
        \Z77\Persistence\Doctrine\Console\MigrationDirectories::missing(\Z77\Core\DI::getModuleManager(), \Z77\Core\DI::getFileFinder())
    );
    $app->setAutoExit(false);
    $out  = new \Symfony\Component\Console\Output\BufferedOutput();
    $code = $app->run(new \Symfony\Component\Console\Input\ArrayInput($input + ['--no-interaction' => true]), $out);

    return [$code, $out->fetch()];
};

[$code, $out] = $run(['command' => 'migrate']);
check('M1 migrate exits 0 (vat, mandator, financial, receipt in timestamp order)', $code === 0, trim($out));
$migrations = glob($packages['Receipt'] . '/res/migrations/Version*.php');
[$code, $out] = $run(['command' => 'diff', '--namespace' => 'Z77\\Module\\Receipt\\Migrations']);
check('M2 diff after migrate reports NO change — mapping and migration agree', $code !== 0 && str_contains($out, 'No changes detected') && glob($packages['Receipt'] . '/res/migrations/Version*.php') === $migrations, trim($out));
foreach (array_diff(glob($packages['Receipt'] . '/res/migrations/Version*.php'), $migrations) as $stray) {
    @unlink($stray);   // a failed M2 must not leave a generated file in the package
}

// The books: the KMU chart, the mandator (VAT accounts, liable), the fiscal year 2026.
$em = $wire();
(new \Z77\Module\Financial\Services\AccountService($em))->adoptKmuChart();
$mandator = \Z77\Module\Mandator\Services\MandatorAccounts::prefilled();
$mandator->mapFromArray(['name' => 'Harness AG', 'country' => 'CH', 'zip' => '8000', 'city' => 'Zürich', 'liable_to_vat' => true, 'uid' => 'CHE-116.281.710']);   // a liable mandator needs its UID (2026-11-24)
(new \Z77\Module\Mandator\Services\MandatorService($em))->save($mandator);
(new \Z77\Module\Financial\Services\FiscalYearService($em))->open(new \Z77\Module\Financial\Entities\FiscalYear('2026', new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-12-31')));

// ── templates and payment methods ──
$em  = $wire();
$tpl = new ReceiptTemplateService($em);
$pms = new PaymentMethodService($em);
$refused = static function (callable $fn): array {
    $e = caught($fn, InvalidMasterDataException::class);
    return $e instanceof InvalidMasterDataException ? $e->validator->getFieldErrors() + ['_' => implode(' ', $e->validator->getErrors())] : ['none' => 'saved'];
};
$t = fn(array $data) => new ReceiptTemplate($data + ['label' => 'X', 'position' => 10]);
$p = fn(array $data) => new PaymentMethod($data + ['label' => 'X', 'position' => 10]);
$r1 = $refused(fn() => $tpl->save($t(['code' => 'a1', 'debit_account' => '62', 'tax_code' => 'VI'])));
$r1b = $refused(fn() => $pms->save($p(['code' => 'p1', 'credit_account' => '9999'])));
check('M3 a template naming a GROUP and a payment method naming an unknown account are refused per field, in German', str_contains($r1['debit_account'] ?? '', 'Gruppe') && str_contains($r1b['credit_account'] ?? '', 'gibt es nicht'), json_encode([$r1, $r1b], JSON_UNESCAPED_UNICODE));
$r2 = $refused(fn() => $tpl->save($t(['code' => 'a2', 'debit_account' => '6200', 'tax_code' => 'XX'])));
check('M4 an unknown tax code refused', str_contains($r2['tax_code'] ?? '', 'gibt es nicht'), json_encode($r2, JSON_UNESCAPED_UNICODE));
$pmCheck = new \Z77\Module\Receipt\ProjectHealth\PaymentMethodCheck();
$wire();
check('M4b setup step 7 «Zahlungsart erfassen»: id receipt.payment-method, slot 70, setup / todo, target Zahlungsarten (a page of the module own navigation seed), registered under `projectChecks`; open while no payment method exists',
    $pmCheck->id() === 'receipt.payment-method' && $pmCheck->order() === 70 && $pmCheck->category() === \Z77\Shared\ProjectHealth\CheckCategory::Setup
    && $pmCheck->severity() === \Z77\Shared\Dashboard\Severity::Todo && $pmCheck->target() === ['backend', 'finance', 'payment-method', 'list']
    && $pmCheck->label() === 'Zahlungsart erfassen'
    && str_contains(file_get_contents($root . '/packages/module-receipt/data/framework/routing/navigation.d/module-receipt.json'), '"controller": "payment-method"')
    && str_contains(file_get_contents($root . '/packages/module-receipt/src/App/Config/receiptConfig.inc.php'), "'projectChecks' => [\Z77\Module\Receipt\ProjectHealth\PaymentMethodCheck::class]")
    && $pmCheck->isOpen() === true);
$kasse = $p(['code' => 'kasse', 'label' => 'Kasse', 'credit_account' => '1000', 'position' => 10]);
$pms->save($kasse);
$karte = $p(['code' => 'karte', 'label' => 'Firmenkarte', 'credit_account' => '1020', 'position' => 5]);
$pms->save($karte);
check('M5 two payment methods save («Bezahlt mit», E10); the file exists; active() in choice order', $kasse->getId() !== null && is_file($base . '/data/framework/receipt/payment_methods.json')
    && array_map(static fn($x) => $x->getCode(), (new PaymentMethodService($wire()))->active()) === ['karte', 'kasse']);
$tanken = $t(['code' => 'tanken', 'label' => 'Tanken', 'icon' => 'fuel', 'debit_account' => '6200', 'tax_code' => 'VI', 'position' => 10]);
$tpl->save($tanken);
$buero  = $t(['code' => 'buero', 'label' => 'Büromaterial', 'debit_account' => '6500', 'tax_code' => 'VM', 'position' => 5]);
$tpl->save($buero);
$parken = $t(['code' => 'parken', 'label' => 'Parkgebühr', 'debit_account' => '6200', 'tax_code' => '', 'position' => 20]);
$tpl->save($parken);
check('M5b … and the step is silent as soon as one ACTIVE payment method exists', ($wire() && $pmCheck->isOpen() === false));
check('M6 three templates save (one without VAT); the file exists; active() in tile order', $tanken->getId() !== null && is_file($base . '/data/framework/receipt/receipt_templates.json')
    && array_map(static fn($x) => $x->getCode(), (new ReceiptTemplateService($wire()))->active()) === ['buero', 'tanken', 'parken']);
check('M7 a duplicate code refused (template and payment method)', isset($refused(fn() => $tpl->save($t(['code' => 'tanken', 'debit_account' => '6200'])))['code'])
    && isset($refused(fn() => $pms->save($p(['code' => 'kasse', 'credit_account' => '1000'])))['code']));
$em = $wire();
$tpl = new ReceiptTemplateService($em);
$pms = new PaymentMethodService($em);
$changed = $tpl->find('parken');
$changed->setCode('parkieren');
$changedPm = $pms->find('karte');
$changedPm->setCode('kreditkarte');
check('M8 the code of an existing template or payment method is immutable', caught(fn() => $tpl->save($changed), MasterDataCodeChangedException::class) !== null
    && caught(fn() => $pms->save($changedPm), MasterDataCodeChangedException::class) !== null);
$tpl->setActive($tpl->find('parken'), false);
$pms->setActive($pms->find('karte'), false);
check('M9 deactivated (never deleted): gone from active(), still in all() and findable', array_map(static fn($x) => $x->getCode(), (new ReceiptTemplateService($wire()))->active()) === ['buero', 'tanken']
    && count((new ReceiptTemplateService($wire()))->all()) === 3 && (new ReceiptTemplateService($wire()))->find('parken')?->isActive() === false
    && array_map(static fn($x) => $x->getCode(), (new PaymentMethodService($wire()))->active()) === ['kasse'] && count((new PaymentMethodService($wire()))->all()) === 2);

// ── capture, without a session ──
$em = $wire();
check('M10 the capture runs without an AuthService (the device channel is stateless)', !\Z77\Core\DI::getInstance()->has('AuthService'));
$capture = new ReceiptCaptureService($em);
$c1 = $capture->capture('108.10', jpeg(), 'IMG_0042.exe', 'Peter', '2026-11-03', '', 'tanken', 'kasse', 'dev-1', 'iPhone Peter', 'key-001');
$doc1 = array_values(array_filter($docs(), static fn($d) => (int) $d['id'] === $c1->getDocumentId()))[0] ?? [];
check('M11 captured: template (debit, VAT) and payment method (credit) applied, the text defaulted to the label, device and who as data',
    $c1->getId() !== null && $c1->isCaptured() && $c1->getTemplateCode() === 'tanken' && $c1->getText() === 'Tanken' && $c1->getPaymentMethodCode() === 'kasse'
    && $c1->getDebitAccount() === '6200' && $c1->getCreditAccount() === '1000' && $c1->getTaxCode() === 'VI' && $c1->isComplete()
    && $c1->getCapturedBy() === 'Peter' && $c1->getDeviceId() === 'dev-1' && $c1->getAmount()->toDecimal() === '108.10' && $c1->getVersion() === 1);
check('M12 the photo is in the DMS under Belege/2026/11 (E4), named from the SNIFFED type (.jpg, not the client\'s .exe), source generated',
    ($doc1['mime_type'] ?? '') === 'image/jpeg' && ($doc1['ext'] ?? '') === 'jpg' && ($doc1['original_name'] ?? '') === 'img-0042.jpg'
    && ($doc1['source'] ?? '') === 'generated' && $folderPath((int) ($doc1['folder_id'] ?? 0)) === 'Belege/2026/11', json_encode([$doc1['original_name'] ?? null, $doc1['ext'] ?? null, $folderPath((int) ($doc1['folder_id'] ?? 0))]));
$docsBefore = count($docs());
$again = $capture->capture('108.10', jpeg(), 'IMG_0042.jpg', 'Peter', '2026-11-03', '', 'tanken', 'kasse', 'dev-1', 'iPhone Peter', 'key-001');
check('M13 the same capture key again answers with THAT receipt and stores nothing (E7, the offline queue)', $again->getId() === $c1->getId() && count($docs()) === $docsBefore && $count('receipt') === 1);
$otherDevice = caught(fn() => $capture->capture('108.10', jpeg(), 'IMG_0042.jpg', 'Peter', '2026-11-03', '', 'tanken', 'kasse', 'dev-2', 'iPad Anna', 'key-001'), InvalidReceiptException::class);
$noDevice    = caught(fn() => $capture->capture('108.10', jpeg(), 'IMG_0042.jpg', 'Peter', '2026-11-03', '', 'tanken', 'kasse', null, null, 'key-001'), InvalidReceiptException::class);
check('M13b the key is scoped to the DEVICE (RECEIPT-CAPTURE-KEY-001): the same key from another device, or without one, is REFUSED under «capture_key» — never answered with that receipt — and stores nothing',
    isset($otherDevice?->errors['capture_key']) && isset($noDevice?->errors['capture_key']) && count($docs()) === $docsBefore && $count('receipt') === 1,
    json_encode([$otherDevice?->errors, $noDevice?->errors], JSON_UNESCAPED_UNICODE));
$c2 = $capture->capture('12.40', png(), 'scan.png', 'Peter', null, 'Kugelschreiber');
check('M14 without template, payment method and date: today (E6), incomplete — only the text', $c2->getReceiptDate()->format('Y-m-d') === (new \DateTimeImmutable())->format('Y-m-d')
    && $c2->getTemplateCode() === null && $c2->getPaymentMethodCode() === null && $c2->missing() === ['Soll', 'Haben', 'MWST'] && $c2->getDeviceId() === null);
$c3 = $capture->capture("1'000.00", $pdf, 'rechnung.pdf', 'Peter', '2026-10-31', 'Parkhaus Jahresabo', 'parken', 'karte');
check('M15 a DEACTIVATED template and payment method are still applied (an offline queue may send late); «without VAT»; a PDF in Belege/2026/10',
    $c3->getTemplateCode() === 'parken' && $c3->isWithoutVat() && $c3->getCreditAccount() === '1020' && $c3->isComplete() && $c3->getAmount()->toDecimal() === '1000.00'
    && $folderPath((int) (array_values(array_filter($docs(), static fn($d) => (int) $d['id'] === $c3->getDocumentId()))[0]['folder_id'] ?? 0)) === 'Belege/2026/10');
$rowsBefore = $count('receipt');
$docsBefore = count($docs());
$e = caught(fn() => $capture->capture('', 'just text', 'x.txt', '', (new \DateTimeImmutable('+2 days'))->format('Y-m-d'), str_repeat('x', 300), 'gibtsnicht', 'bar'), InvalidReceiptException::class);
check('M16 a bad capture is refused PER FIELD (date in the future, amount, text length, who, template, payment method, photo) and stores nothing',
    $e instanceof InvalidReceiptException && array_keys($e->errors) == ['date', 'amount', 'text', 'captured_by', 'template', 'payment_method', 'photo'] && $count('receipt') === $rowsBefore && count($docs()) === $docsBefore,
    $e instanceof InvalidReceiptException ? json_encode($e->errors, JSON_UNESCAPED_UNICODE) : 'no exception');
check('M17 amount 0 refused (E5); a bad capture key refused before anything else',
    isset(caught(fn() => $capture->capture('0', jpeg(), 'a.jpg', 'Peter'), InvalidReceiptException::class)?->errors['amount'])
    && isset(caught(fn() => $capture->capture('1', jpeg(), 'a.jpg', 'Peter', captureKey: 'bad key!'), InvalidReceiptException::class)?->errors['capture_key']));

// ── correction ──
$em      = $wire();
$journal = new ReceiptJournalService($em, 'Owner');
check('M18 the open journal: captured receipts by date, then id; `until` cuts by receipt date', array_map(static fn($x) => $x->getId(), $journal->pending()) === [$c3->getId(), $c1->getId(), $c2->getId()]
    && array_map(static fn($x) => $x->getId(), $journal->pending(new \DateTimeImmutable('2026-11-05'))) === [$c3->getId(), $c1->getId()]);
check('M19 a stale version is refused (CHANGED), nothing written', caught(fn() => $journal->update((int) $c2->getId(), 99, new ReceiptCorrection((new \DateTimeImmutable())->format('Y-m-d'), '12.40', 'x')), ReceiptRefusedException::class)?->reason === ReceiptRefusedException::CHANGED);
$bad = caught(fn() => $journal->update((int) $c2->getId(), 1, new ReceiptCorrection('2026-11-04', '12.40', 'Kugelschreiber', '65', '1000', 'VM', true)), InvalidReceiptException::class);
check('M20 a correction is checked like a capture: a group account, a code AND «ohne MWST» refused', $bad instanceof InvalidReceiptException && isset($bad->errors['debit'], $bad->errors['tax_code']));
$fixed = $journal->update((int) $c2->getId(), 1, new ReceiptCorrection('2026-11-04', '12.40', 'Kugelschreiber', '6500', '1000', 'VM'));
check('M21 corrected: date, accounts (the credit too), code; complete; the version moved; who and when stamped', $fixed->isComplete() && $fixed->getVersion() === 2 && $fixed->getChangedBy() === 'Owner'
    && $fixed->getReceiptDate()->format('Y-m-d') === '2026-11-04' && $fixed->getCreditAccount() === '1000' && (int) $db->fetchOne('SELECT version FROM receipt WHERE id = ?', [$c2->getId()]) === 2);
$c4 = (new ReceiptCaptureService($wire()))->capture('30.00', jpeg(), 'b.jpg', 'Peter', '2026-11-05', 'Coop', null, 'kasse');

// ── preview and post with a cut-off (E11) ──
$em      = $wire();
$posting = new ReceiptJournalPostingService($em, 'Owner');
$cut     = new \DateTimeImmutable('2026-11-04');
$preview = $posting->preview($cut);
$rowOf   = static fn(string $acc) => array_values(array_filter($preview['rows'], static fn($r) => $r['account'] === $acc))[0] ?? null;
check('M22 preview up to the cut-off 04.11.: the three receipts dated on or before it (with their versions), nothing blocked; the later one is not in the run',
    array_column($preview['seen'], 'id') === [$c3->getId(), $c1->getId(), $c2->getId()] && $preview['seen'][2]['version'] === 2 && $preview['blocked'] === []
    && $preview['postable'] && $preview['entries'] === 3 && $preview['gross']->toDecimal() === '1120.50', json_encode($preview['blocked'], JSON_UNESCAPED_UNICODE));
check('M23 preview rows per account: VI 8.1 % in 108.10 = 8.10 on 1171, VM in 12.40 = 0.93 on 1170, 1000 and 1020 credited',
    $rowOf('1171')['debit']->toDecimal() === '8.10' && $rowOf('1170')['debit']->toDecimal() === '0.93' && $rowOf('6200')['debit']->toDecimal() === '1100.00'
    && $rowOf('1000')['credit']->toDecimal() === '120.50' && $rowOf('1020')['credit']->toDecimal() === '1000.00', json_encode(array_map(static fn($r) => [$r['account'], $r['debit']->toDecimal(), $r['credit']->toDecimal()], $preview['rows'])));
$wide = $posting->preview(new \DateTimeImmutable('2026-11-30'));
$e    = caught(fn() => $posting->post(new \DateTimeImmutable('2026-11-30'), $wide['seen']), ReceiptRefusedException::class);
check('M24 up to 30.11. the incomplete receipt BLOCKS the run: preview not postable, post() refuses the WHOLE run (INCOMPLETE) naming it — nothing posted, nothing moved',
    !$wide['postable'] && count($wide['blocked']) === 1 && $wide['blocked'][0]['id'] === $c4->getId() && str_contains($wide['blocked'][0]['reason'], 'Soll, MWST')
    && $e?->reason === ReceiptRefusedException::INCOMPLETE && str_contains((string) $e?->getMessage(), 'Beleg ' . $c4->getId())
    && $count('journal_entry') === 0 && $count('receipt_journal_posting') === 0 && $db->fetchFirstColumn("SELECT DISTINCT state FROM receipt") === ['captured'], (string) $e?->getMessage());
$stale = $preview['seen'];
$stale[0]['version'] = 99;
check('M25 a stale version refuses with CHANGED; so does a run missing a receipt of the cut-off (one added since the confirmation) — nothing posted',
    caught(fn() => $posting->post($cut, $stale), ReceiptRefusedException::class)?->reason === ReceiptRefusedException::CHANGED
    && caught(fn() => $posting->post($cut, array_slice($preview['seen'], 1)), ReceiptRefusedException::class)?->reason === ReceiptRefusedException::CHANGED && $count('journal_entry') === 0);
check('M26 post() of an empty run refuses with EMPTY', caught(fn() => $posting->post(new \DateTimeImmutable('2026-01-31'), []), ReceiptRefusedException::class)?->reason === ReceiptRefusedException::EMPTY);
check('M27 without a named actor and without a session the posting refuses to guess who', caught(fn() => (new ReceiptJournalPostingService($wire()))->post($cut, $preview['seen']), \LogicException::class) !== null);

$em       = $wire();
$protocol = (new ReceiptJournalPostingService($em, 'Owner'))->post($cut, $preview['seen']);
$entries  = $db->fetchAllAssociative("SELECT e.id, CONCAT(y.code, '/', e.number) AS ref, e.entry_date, e.text, e.source_type, e.source_ref, e.idempotency_key FROM journal_entry e JOIN fiscal_year y ON y.id = e.fiscal_year_id ORDER BY e.number");
$linesOf  = fn(int $entryId) => $db->fetchAllAssociative('SELECT a.number, l.debit, l.credit, l.tax_code, l.tax_rate, l.tax_base, l.tax_amount FROM journal_line l JOIN account a ON a.id = l.account_id WHERE l.entry_id = ? ORDER BY l.position', [$entryId]);
$rowC1    = $db->fetchAssociative('SELECT * FROM receipt WHERE id = ?', [$c1->getId()]);
check('M28 one journal entry per receipt, in date order, source `receipt`, ref = id, key `receipt:{id}`, dated on the receipt date',
    count($entries) === 3 && array_column($entries, 'source_type') === ['receipt', 'receipt', 'receipt']
    && array_column($entries, 'source_ref') === [(string) $c3->getId(), (string) $c1->getId(), (string) $c2->getId()]
    && $entries[1]['idempotency_key'] === 'receipt:' . $c1->getId() && $entries[1]['entry_date'] === '2026-11-03' && $entries[1]['text'] === 'Tanken', json_encode($entries));
$l1 = $linesOf((int) $entries[1]['id']);
$l0 = $linesOf((int) $entries[0]['id']);
check('M29 the VAT split is the one-line entry\'s: net 100.00 on 6200 with VI 810, tax 8.10 on 1171, gross on 1000; «without VAT» = two lines, no code, credit 1020',
    count($l1) === 3 && $l1[0]['number'] === '6200' && $l1[0]['debit'] === '100.00' && $l1[0]['tax_code'] === 'VI' && (int) $l1[0]['tax_rate'] === 810 && $l1[0]['tax_amount'] === '8.10'
    && $l1[1]['number'] === '1171' && $l1[1]['debit'] === '8.10' && $l1[2]['number'] === '1000' && $l1[2]['credit'] === '108.10'
    && count($l0) === 2 && $l0[0]['tax_code'] === null && $l0[1]['number'] === '1020' && $l0[1]['credit'] === '1000.00', json_encode([$l1, $l0]));
check('M30 the receipts are posted: state, entry ref, protocol, who / when; the protocol counts 3 for 1120.50; the receipt after the cut-off is untouched',
    $rowC1['state'] === 'posted' && $rowC1['ledger_entry_ref'] === $entries[1]['ref'] && (int) $rowC1['journal_posting_id'] === $protocol->getId() && $rowC1['posted_by'] === 'Owner'
    && $protocol->getReceiptCount() === 3 && $protocol->getGrossTotal()->toDecimal() === '1120.50' && $protocol->getPostedBy() === 'Owner'
    && $db->fetchAssociative('SELECT state, version FROM receipt WHERE id = ?', [$c4->getId()]) == ['state' => 'captured', 'version' => 1]);
check('M31 a posted receipt cannot be posted again, corrected, split or deleted (CHANGED)',
    caught(fn() => (new ReceiptJournalPostingService($wire(), 'Owner'))->post($cut, [['id' => $c1->getId(), 'version' => (int) $rowC1['version']]]), ReceiptRefusedException::class)?->reason === ReceiptRefusedException::CHANGED
    && caught(fn() => (new ReceiptJournalService($wire(), 'Owner'))->update((int) $c1->getId(), (int) $rowC1['version'], new ReceiptCorrection('2026-11-03', '1', 'x')), ReceiptRefusedException::class)?->reason === ReceiptRefusedException::CHANGED
    && caught(fn() => (new ReceiptJournalService($wire(), 'Owner'))->split((int) $c1->getId(), (int) $rowC1['version'], '1.00'), ReceiptRefusedException::class)?->reason === ReceiptRefusedException::CHANGED
    && caught(fn() => (new ReceiptJournalService($wire(), 'Owner'))->delete((int) $c1->getId(), (int) $rowC1['version']), ReceiptRefusedException::class)?->reason === ReceiptRefusedException::CHANGED);
check('M32 the open journal now holds only the receipt after the cut-off', array_map(static fn($x) => $x->getId(), (new ReceiptJournalService($wire()))->pending()) === [$c4->getId()]);

// ── the legal retention of a posted receipt's photo (owner 2026-11-15, OR 958f) ──
$docById = fn(int $id): array => array_values(array_filter($docs(), static fn($d) => (int) $d['id'] === $id))[0] ?? [];
check('MR1 posting gave the photos of the posted receipts retention_until = end of the fiscal year 2026 + 10 = 2036-12-31; the captured receipt\'s photo has none',
    ($docById($c1->getDocumentId())['retention_until'] ?? null) === '2036-12-31' && ($docById($c2->getDocumentId())['retention_until'] ?? null) === '2036-12-31'
    && ($docById($c3->getDocumentId())['retention_until'] ?? null) === '2036-12-31' && ($docById($c4->getDocumentId())['retention_until'] ?? null) === null,
    json_encode(array_map(static fn($r) => $docById($r->getDocumentId())['retention_until'] ?? null, [$c1, $c2, $c3, $c4])));

// The Drive as a super user: the photo of a posted receipt goes to the trash (restorable), its purge is refused.
$em = $wire();
\Z77\Core\DI::getInstance()->set('AuthService', fn() => new class {
    public function getCurrentUser(): \Z77\Shared\Auth\AuthUser { return new \Z77\Shared\Auth\AuthUser(['id' => 9, 'user_name' => 'chef', 'roles' => ['superUser'], 'realm' => \Z77\Shared\Auth\AuthUser::REALM_BACKEND]); }
}, true);
$dms = \Z77\Module\Dms\Services\DocumentService::create();
$dms->delete($c1->getDocumentId());
$e = caught(fn() => $dms->purge($c1->getDocumentId()), \RuntimeException::class);
$kept = ($docById($c1->getDocumentId())['deleted_at'] ?? null) !== null;
$dms->restore($c1->getDocumentId());
check('MR2 the purge of a posted receipt\'s photo is refused (Aufbewahrungsfrist bis 2036-12-31) — it stays in the trash and can be restored',
    $e !== null && str_contains($e->getMessage(), 'Aufbewahrungsfrist') && str_contains($e->getMessage(), '2036-12-31') && $kept
    && ($docById($c1->getDocumentId())['deleted_at'] ?? null) === null, (string) $e?->getMessage());

// The backfill: a posted receipt's photo without the deadline (posted before the rule) gets it; a longer one stays.
$em   = $wire();
$repo = $em->getRepository(\Z77\Module\Dms\Entities\Document::class);
$d1   = $repo->find($c1->getDocumentId());
$d1->setRetentionUntil(null);
$d3   = $repo->find($c3->getDocumentId());
$d3->setRetentionUntil('2040-01-01');
$em->persist($d1);
$em->persist($d3);
$em->flush();
$first  = (new ReceiptRetention($wire()))->apply();
$second = (new ReceiptRetention($wire()))->apply();
check('MR3 the backfill sets the missing deadline (2036-12-31), never shortens a longer one (2040-01-01), writes nothing when run again; the captured receipt\'s photo stays without',
    $first === ['retained' => 1, 'skipped' => []] && $second === ['retained' => 0, 'skipped' => []]
    && ($docById($c1->getDocumentId())['retention_until'] ?? null) === '2036-12-31' && ($docById($c3->getDocumentId())['retention_until'] ?? null) === '2040-01-01'
    && ($docById($c4->getDocumentId())['retention_until'] ?? null) === null, json_encode([$first, $second]));
$drive = \Z77\Module\Dms\Services\DocumentService::create()->forModule(ReceiptCaptureService::MODULE_KEY, ReceiptCaptureService::PARTITION_NAME);
check('MR4 the DMS handle: an unknown document is skipped, a deadline that is not a YYYY-MM-DD date refused before anything is written',
    $drive->retainUntil([999999 => '2036-12-31']) === ['retained' => 0, 'skipped' => [999999]]
    && caught(fn() => $drive->retainUntil([$c4->getDocumentId() => '2036-12-31', $c2->getDocumentId() => '31.12.2036']), \InvalidArgumentException::class) !== null
    && ($docById($c4->getDocumentId())['retention_until'] ?? null) === null);

// ── split (E12) ──
$journal = new ReceiptJournalService($wire(), 'Owner');
$c4 = $journal->update((int) $c4->getId(), 1, new ReceiptCorrection('2026-11-05', '30.00', 'Coop', '6500', '1000', 'VM'));
check('M33 a split part not smaller than the receipt is refused per field; a stale version with CHANGED',
    isset(caught(fn() => $journal->split((int) $c4->getId(), $c4->getVersion(), '30.00'), InvalidReceiptException::class)?->errors['amount'])
    && caught(fn() => $journal->split((int) $c4->getId(), 1, '10.00'), ReceiptRefusedException::class)?->reason === ReceiptRefusedException::CHANGED);
[$c4, $c4b] = (new ReceiptJournalService($wire(), 'Owner'))->split((int) $c4->getId(), $c4->getVersion(), '10.00');
$rowsC4 = $db->fetchAllAssociative('SELECT id, amount, document_id, receipt_date, text, payment_method_code, credit_account, debit_account, tax_code, captured_by, version FROM receipt WHERE id IN (?, ?) ORDER BY id', [$c4->getId(), $c4b->getId()]);
check('M34 split: 30.00 → 20.00 + 10.00 (the sum holds), the SAME photo, date, text, payment method and credit; the new part is captured and lacks debit and VAT; the original\'s version moved',
    count($rowsC4) === 2 && $rowsC4[0]['amount'] === '20.00' && $rowsC4[1]['amount'] === '10.00' && $rowsC4[0]['document_id'] === $rowsC4[1]['document_id']
    && $rowsC4[1]['receipt_date'] === '2026-11-05' && $rowsC4[1]['text'] === 'Coop' && $rowsC4[1]['payment_method_code'] === 'kasse' && $rowsC4[1]['credit_account'] === '1000'
    && $rowsC4[1]['debit_account'] === null && $rowsC4[1]['tax_code'] === null && $rowsC4[1]['captured_by'] === 'Peter' && (int) $rowsC4[0]['version'] === 3, json_encode($rowsC4));
$c4b = (new ReceiptJournalService($wire(), 'Owner'))->update((int) $c4b->getId(), $c4b->getVersion(), new ReceiptCorrection('2026-11-05', '10.00', 'Coop Pfand', '6500', '1000', '', true));

// A ledger refusal rolls the whole run back: one receipt in a year without a fiscal year.
$c5 = (new ReceiptCaptureService($wire()))->capture('20.00', jpeg(), 'c.jpg', 'Peter', '2025-12-30', 'Altjahr', 'tanken', 'kasse');
$c6 = (new ReceiptCaptureService($wire()))->capture('25.00', jpeg(), 'd.jpg', 'Peter', '2026-11-06', 'Benzin', 'tanken', 'kasse');
$em = $wire();
$p2 = (new ReceiptJournalPostingService($em, 'Owner'))->preview(new \DateTimeImmutable('2026-11-30'));
check('M35 the preview blocks a receipt outside every fiscal year, in German, naming it; the split parts are both in the run',
    array_column($p2['seen'], 'id') === [$c5->getId(), $c4->getId(), $c4b->getId(), $c6->getId()] && !$p2['postable']
    && count($p2['blocked']) === 1 && $p2['blocked'][0]['id'] === $c5->getId() && str_contains($p2['blocked'][0]['reason'], 'kein Geschäftsjahr'), json_encode($p2['blocked'], JSON_UNESCAPED_UNICODE));
$entriesBefore = $count('journal_entry');
$e = caught(fn() => (new ReceiptJournalPostingService($wire(), 'Owner'))->post(new \DateTimeImmutable('2026-11-30'), $p2['seen']), ReceiptRefusedException::class);
check('M36 posted anyway: the ledger refuses (LEDGER) — the WHOLE run rolled back, no entry, no protocol, all still captured',
    $e?->reason === ReceiptRefusedException::LEDGER && str_contains((string) $e?->getMessage(), 'kein Geschäftsjahr') && $count('journal_entry') === $entriesBefore
    && $count('receipt_journal_posting') === 1 && $db->fetchOne('SELECT state FROM receipt WHERE id = ?', [$c6->getId()]) === 'captured', (string) $e?->getMessage());
check('MR5 the rolled-back run set no deadline: the photos of its receipts stay without retention_until',
    ($docById($c6->getDocumentId())['retention_until'] ?? null) === null && ($docById($c5->getDocumentId())['retention_until'] ?? null) === null);

// ── open work ──
$em    = $wire();
$check = new \Z77\Module\Receipt\Close\UnpostedReceiptsCheck();
$year  = ['from' => new \DateTimeImmutable('2026-01-01'), 'to' => new \DateTimeImmutable('2026-12-31')];
$close = iterator_to_array($check->check('period-close', $year), false);
$warn  = iterator_to_array($check->check('ledger-report', $year), false);
$vat   = iterator_to_array($check->check('vat-return', ['from' => new \DateTimeImmutable('2025-10-01'), 'to' => new \DateTimeImmutable('2025-12-31')]), false);
check('M37 the year close is BLOCKED by every captured receipt of the year (one finding each); the report warns with the total; the VAT return of Q4/2025 is blocked by the old receipt',
    count($close) === 3 && $close[0]->severity === \Z77\Persistence\Doctrine\OpenWork\Severity::Blocking && str_contains($close[0]->message, 'Beleg ' . $c4->getId())
    && count($warn) === 1 && $warn[0]->severity === \Z77\Persistence\Doctrine\OpenWork\Severity::Warning && str_contains($warn[0]->message, '3 Belege') && str_contains($warn[0]->message, '55.00')
    && count($vat) === 1 && str_contains($vat[0]->message, '1 Beleg'), json_encode(array_map(static fn($f) => $f->message, array_merge($close, $warn, $vat)), JSON_UNESCAPED_UNICODE));

// ── delete ──
$versionOf  = fn(int $id) => (int) $db->fetchOne('SELECT version FROM receipt WHERE id = ?', [$id]);
$docsBefore = count($docs());
$shared = (new ReceiptJournalService($wire(), 'Owner'))->delete((int) $c4b->getId(), $versionOf((int) $c4b->getId()));
check('M38 deleting one split part: the row is gone, the SHARED photo stays and is NOT offered for deletion (null) — the other part still names it (E12)',
    $shared === null && $db->fetchOne('SELECT COUNT(*) FROM receipt WHERE id = ?', [$c4b->getId()]) == 0 && count($docs()) === $docsBefore
    && (int) $db->fetchOne('SELECT document_id FROM receipt WHERE id = ?', [$c4->getId()]) === $c4->getDocumentId());
$docId = (new ReceiptJournalService($wire(), 'Owner'))->delete((int) $c4->getId(), $versionOf((int) $c4->getId()));
check('M39 deleting the last receipt of a photo: the service leaves the DMS alone, its id is returned for the trash after the commit',
    $docId === $c4->getDocumentId() && count($docs()) === $docsBefore && in_array($docId, array_map('intval', array_column($docs(), 'id')), true));
check('M40 a delete without an actor and without a session refuses to guess who', caught(fn() => (new ReceiptJournalService($wire()))->delete((int) $c6->getId(), 1), \LogicException::class) !== null
    && $db->fetchOne('SELECT COUNT(*) FROM receipt WHERE id = ?', [$c6->getId()]) == 1);

// ── SM. the backend screens through host doubles (wave 2 D1) ─────────────
// The traits run as the backend mounts them: a host double provides html() / fetch() / redirect() /
// em() and the layout, message and help objects; DI gets a Request and a CSRF double. The DMS photo
// (a session-gated read) and its delete are the two host seams a harness host overrides. The
// templates render through the REAL TemplateRenderer (FileFinder → this package and kernel/shared).

echo "SM. Backend screens — list, window, split, delete, fill, «Journal verbuchen», master data (database)\n";
require_once $root . '/packages/kernel/core/src/autoload/prod/php/Helper.php';

$useRequest = function (array $get, ?array $post = null, bool $fetch = false, array $json = []) use ($wire): \Z77\Persistence\Resolver\UnifiedEntityManager {
    $em = $wire();
    \Z77\Core\DI::getInstance()->set('Request', fn() => new class($get, $post, $fetch, $json) {
        public function __construct(private array $get, private ?array $post, private bool $fetch, private array $json) {}
        public function getGetParameter(string $p): mixed { return $this->get[$p] ?? null; }
        public function isPost(): bool { return $this->post !== null; }
        public function getPostParameters(): array { return $this->post ?? []; }
        public function getMode(): \Z77\Core\Http\RequestMode { return $this->fetch ? \Z77\Core\Http\RequestMode::Fetch : \Z77\Core\Http\RequestMode::Page; }
        public function getJsonBody(): array { return $this->json; }
    }, true);
    \Z77\Core\DI::getInstance()->set('CsrfService', fn() => new class {
        public function getToken(): string { return 'tok-session'; }
        public function generateEntityToken(string $context, int $id): string { return "tok-{$context}-{$id}"; }
        public function validateEntityToken(string $token, string $context, int $id): bool { return $token === "tok-{$context}-{$id}"; }
    }, true);
    return $em;
};
/** The members every host double shares (the BackendAbstractController surface the traits use). */
trait ScreenHostDouble
{
    public array $context = [];
    public object $layoutManager;
    public object $messageService;
    public object $help;
    public ?string $redirectedTo = null;
    public function __construct()
    {
        $this->help          = new \Z77\Core\Services\HelpService();
        $this->layoutManager = new class {
            public array $sections = [];
            public array $js = [];
            public function removeSection(string $s): void { unset($this->sections[$s]); }
            public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = $path . '/' . $name; }
            public function resolveJsPath(string $name, string $ns): string { return '/assets/' . $name . '.js'; }
            public function addJs(string $name, string $ns): void { $this->js[] = $name; }
        };
        $this->messageService = new class {
            public array $flashes = [];
            public function pushFlashAfterRedirect(string $type, string $message): void { $this->flashes[] = [$type, $message]; }
            public function pushFlash(string $type, string $message): void { $this->flashes[] = [$type, $message, 'in-place']; }
        };
    }
    protected function em() { return \Z77\Core\DI::getUnifiedEntityManager(); }
    protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
    protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
    protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
    protected function fetchError(string $text): \Z77\Core\Http\Response\FetchResponse { $this->messageService->pushFlash('error', $text); return $this->fetch()->setStatus('error'); }
}
$journalHost = fn() => new class {
    use ScreenHostDouble;
    use \Z77\Module\Receipt\Ui\ReceiptJournalControllerTrait { listAction as public; editAction as public; splitAction as public; confirmDeleteAction as public; templateFillAction as public; paymentFillAction as public; taxFillAction as public; confirmPostAction as public; postAction as public; }
    public array $deletedPhotos = [];
    private function receiptJournal(): ReceiptJournalService { return new ReceiptJournalService($this->em(), 'Owner'); }
    private function receiptPosting(): ReceiptJournalPostingService { return new ReceiptJournalPostingService($this->em(), 'Owner'); }
    private function receiptPhotos(array $documentIds): array
    {
        $out = [];
        foreach ($documentIds as $id) {
            $out[$id] = ['state' => 'doc', 'id' => $id, 'name' => 'beleg-' . $id . '.jpg', 'mime' => 'image/jpeg', 'size' => '1 KB', 'isImage' => true,
                'previewUrl' => '/backend/documents/document/preview?id=' . $id, 'thumbUrl' => '/backend/documents/document/preview?id=' . $id . '&variant=s', 'canDelete' => true];
        }
        return $out;
    }
    private function receiptDeletePhoto(int $documentId): void { $this->deletedPhotos[] = $documentId; }
};
$templateHost = fn() => new class {
    use ScreenHostDouble;
    use \Z77\Module\Receipt\Ui\ReceiptTemplateControllerTrait { listAction as public; addAction as public; editAction as public; toggleActiveAction as public; taxFillAction as public; }
};
$methodHost = fn() => new class {
    use ScreenHostDouble;
    use \Z77\Module\Receipt\Ui\PaymentMethodControllerTrait { listAction as public; addAction as public; editAction as public; toggleActiveAction as public; }
};
$render   = static fn(string $path, array $context): string => (new \Z77\Core\Services\TemplateRenderer('Z77\\Module\\Receipt'))->partial($path, $context);
$envelope = static fn(\Z77\Core\Http\Response\FetchResponse $r): array => (fn() => $this->build())->call($r);
$commands = static fn(\Z77\Core\Http\Response\FetchResponse $r): array => array_column($envelope($r)['commands'] ?? [], 'action');
$c6 = (new ReceiptJournalService($wire()))->find((int) $c6->getId());

// ── the list ──
$useRequest([]);
$host = $journalHost();
$host->listAction();
$listHtml = $render('Backend/ReceiptJournalController/listAction', $host->context);
check('SM1 the list (page): the two captured receipts by date, the band RED — the old receipt has no fiscal year —, the help in the toolbar, action cell and toolbar added',
    array_map(static fn($r) => $r->getId(), $host->context['receipts']) === [$c5->getId(), $c6->getId()] && $host->context['totals']['count'] === 2
    && count($host->context['blockers']) === 1 && $host->context['blockers'][0]['id'] === $c5->getId() && str_contains($host->context['blockers'][0]['reason'], 'kein Geschäftsjahr')
    && $host->help->has() && ($host->layoutManager->sections['hc1'] ?? []) === ['Backend/ReceiptJournalController/act'] && ($host->layoutManager->sections['hc2'] ?? []) === ['Backend/ReceiptJournalController/toolbar'],
    json_encode([$host->context['blockers'] ?? null, $host->layoutManager->sections]));
check('SM2 … rendered: a fetch region, a row per receipt opening its window, the photo thumbnail through the DMS address, «vollständig», Haben and «Bezahlt mit» (E10), who captured it (E8), the blocked band with the link, the VAT row VI and the row «fehlt»',
    str_contains($listHtml, 'data-fetch-region="receipt-journal-find-list"') && str_contains($listHtml, 'data-window-open="/backend/finance/receipt-journal/edit?id=' . $c6->getId() . '"')
    && str_contains($listHtml, 'src="/backend/documents/document/preview?id=' . $c6->getDocumentId() . '&amp;variant=s"') && substr_count($listHtml, '>vollständig<') === 2
    && str_contains($listHtml, '>1000<') && str_contains($listHtml, '>Kasse<') && str_contains($listHtml, '>Peter</label>') && str_contains($listHtml, 'data-journal-blocked="1"')
    && preg_match('/data-journal-totals.*?>VI<.*?data-journal-missing/s', $listHtml) === 1, mb_substr(strip_tags($listHtml), 0, 600));
$actHtml = $render('Backend/ReceiptJournalController/act', $host->context);
check('SM3 the action cell: «Journal verbuchen …» a green link that opens the posting WINDOW (E16), the list region as its origin (the journal is not empty)',
    str_contains($actHtml, 'be-btn--confirm" href="/backend/finance/receipt-journal/confirm-post" data-window-open="/backend/finance/receipt-journal/confirm-post" data-origin="region:receipt-journal-find-list"'), $actHtml);
$useRequest(['f_text' => 'benz']);
$host = $journalHost();
$host->listAction();
$useRequest(['view' => 'posted']);
$posted = $journalHost();
$posted->listAction();
$postedHtml = $render('Backend/ReceiptJournalController/listAction', $posted->context);
check('SM4 the magnifier searches the database (text «benz» → the one receipt); the tab «Verbuchte Journale» lists the protocol of M30 (3 receipts, 1\'120.50)',
    array_map(static fn($r) => $r->getId(), $host->context['receipts']) === [$c6->getId()] && count($posted->context['protocols']) === 1
    && str_contains($postedHtml, 'data-journal-posting="' . $protocol->getId() . '"') && str_contains($postedHtml, e("1'120.50")));

// list-columns-bauplan stage C3 (owner 2026-12-08): the Belegjournal, its posted journals and the master data offer «Spalten» (table rule 7).
/** A signed-in user with the stored choices $lists (list id → hidden ids) — after $useRequest (a fresh wiring). */
$spUser = function (array $lists): void {
    \Z77\Core\DI::getInstance()->set('CurrentUserService', fn() => new class($lists) {
        public function __construct(private array $lists) {}
        public function getPreferences(): \Z77\Shared\ValueObjects\UserPreferences
        {
            return new \Z77\Shared\ValueObjects\UserPreferences($this->lists === [] ? [] : ['list_columns' => $this->lists]);
        }
    }, true);
};
/** [heads, cells] of a rendered list — the journal's VAT totals under it are a table of their own. */
$spCount = static fn(string $html): array => [preg_match_all('/class="be-list__col[ "]/', explode('data-journal-totals', $html)[0]), preg_match_all('/class="be-list__cell[ "]/', explode('data-journal-totals', $html)[0])];
$spLists = [
    \Z77\Module\Receipt\Ui\ReceiptJournalListing::ID        => ['credit', 'template', 'f_by', 'f_text'],
    \Z77\Module\Receipt\Ui\ReceiptJournalListing::POSTED_ID => ['f_total'],
    \Z77\Module\Receipt\Ui\MasterDataListing::TEMPLATES_ID       => ['symbol', 'vat', 'receipts'],
    \Z77\Module\Receipt\Ui\MasterDataListing::PAYMENT_METHODS_ID => ['code', 'usage'],
];
$useRequest(['f_by' => 'zz_none']);
$spUser($spLists);
$host = $journalHost();
$host->listAction();
$spDef  = $host->context['definition'];
$spHtml = $render('Backend/ReceiptJournalController/listAction', $host->context);
[$spHeads, $spCells] = $spCount($spHtml);
$spRows = substr_count($spHtml, 'data-receipt-id=');
check('SP1 the Belegjournal without Haben, Vorlage, Erfasst von (the fixed «Text» ignored): head and every row carry the same cells, «Peter» gone; the search of the hidden «Erfasst von» ends (both receipts); «Datum», «Text», «Zustand» ticked and disabled; «Spalten (7 von 10)»; the VAT totals under the list keep their own five columns',
    $spDef->isChosen() && !$spDef->shows('credit') && !$spDef->shows('template') && !$spDef->shows('f_by') && $spDef->shows('f_text')
    && $spRows === 2 && $spHeads === count($spDef->columns()) && $spCells === $spRows * $spHeads && $host->context['state']->value('f_by') === ''
    && !str_contains($spHtml, '>Peter</label>') && !str_contains($spHtml, 'id="receipt-journal-find-f_by"')
    && str_contains($spHtml, '>Spalten (7 von 10) <span') && substr_count($spHtml, ' checked disabled>') === 3 && str_contains($spHtml, 'name="list" value="receipt-journal-find"')
    && str_contains($spHtml, 'name="csrf_token" value="tok-session"') && preg_match('/data-journal-totals.*?>VI<.*?data-journal-missing/s', $spHtml) === 1,
    json_encode([$spRows, $spHeads, $spCells]));
$useRequest(['view' => 'posted']);
$spUser($spLists);
$host = $journalHost();
$host->listAction();
$spPHtml = $render('Backend/ReceiptJournalController/listAction', $host->context);
[$spPHeads, $spPCells] = $spCount($spPHtml);
check('SP2 «Verbuchte Journale» — its own list, its own choice: without Total three heads and three cells, «Verbucht» fixed; «Spalten (3 von 4)»',
    $host->context['definition']->id === 'receipt-journal-posted' && substr_count($spPHtml, 'data-journal-posting=') === 1 && $spPHeads === 3 && $spPCells === 3
    && !str_contains($spPHtml, e("1'120.50")) && str_contains($spPHtml, '>Spalten (3 von 4) <span') && substr_count($spPHtml, ' checked disabled>') === 1,
    json_encode([$spPHeads, $spPCells]));
$spPosted = static function (array $query) use ($useRequest, $journalHost): int {
    $useRequest(['view' => 'posted'] + $query, null, true);
    $host = $journalHost();
    $host->listAction();

    return count($host->context['protocols']);
};
$spRow3 = $db->fetchAssociative('SELECT * FROM receipt_journal_posting');
check('SP3 every column of «Verbuchte Journale» searches in the database (owner 2026-12-20): the day, who, how many, the exact total — and finds nothing for another value; each sort answers',
    $spPosted(['f_posted' => date('d.m.Y', strtotime($spRow3['posted_at'])), 'f_by' => mb_substr($spRow3['posted_by'], 1, 3), 'f_count' => '3', 'f_total' => "1'120.50"]) === 1
    && $spPosted(['f_posted' => '2001']) === 0 && $spPosted(['f_by' => 'zz_none']) === 0 && $spPosted(['f_count' => '4']) === 0 && $spPosted(['f_total' => '1120.00']) === 0
    && $spPosted(['sort' => 'by']) === 1 && $spPosted(['sort' => 'count']) === 1 && $spPosted(['sort' => 'total']) === 1);

// ── the receipt window ──
$useRequest(['id' => (string) $c6->getId(), '_origin' => 'region:receipt-journal-find-list'], null, true);
$host = $journalHost();
$host->editAction();
$editHtml = $render('Backend/ReceiptJournalController/edit', $host->context);
check('SM5 the window (fetched): mask receipt-edit for receipt:<id>, the photo LARGE through the DMS preview, the values (VI selected, Soll 6200 «…», Haben 1000), the template and «Bezahlt mit» as fill helpers, the version; its help attached',
    str_contains($editHtml, 'data-window="receipt-edit" data-window-entity="receipt:' . $c6->getId() . '"') && str_contains($editHtml, '<img src="/backend/documents/document/preview?id=' . $c6->getDocumentId() . '" alt="Foto des Belegs">')
    && str_contains($editHtml, '<option value="VI" selected>') && str_contains($editHtml, 'value="6200"') && str_contains($editHtml, 'value="1000"')
    && str_contains($editHtml, '<option value="tanken" selected>Tanken') && str_contains($editHtml, '<option value="kasse" selected>Kasse') && str_contains($editHtml, 'name="version" value="' . $c6->getVersion() . '"')
    && str_contains($editHtml, '<datalist id="receipt-accounts">') && !str_contains($editHtml, '— fehlt') && $host->help->has());
$editPost = fn(array $post) => $useRequest(['id' => (string) $c6->getId()], $post + ['_origin' => 'region:receipt-journal-find-list'], true);
$editPost(['version' => '99', 'date' => '2026-11-06', 'amount' => '25.00', 'text' => 'Benzin', 'debit' => '6200', 'credit' => '1000', 'tax_code' => 'VI']);
$host = $journalHost();
$stale = $host->editAction();
check('SM6 a stale version: refused as a fetch error with the German sentence, nothing written', $stale instanceof \Z77\Core\Http\Response\FetchResponse && $envelope($stale)['status'] === 'error'
    && str_contains($host->messageService->flashes[0][1] ?? '', 'inzwischen geändert') && $versionOf((int) $c6->getId()) === $c6->getVersion());
$editPost(['version' => (string) $c6->getVersion(), 'date' => '2026-11-06', 'amount' => 'abc', 'text' => 'Benzin', 'debit' => '1', 'credit' => '1000', 'tax_code' => 'VI']);
$host = $journalHost();
$host->editAction();
$errHtml = $render('Backend/ReceiptJournalController/edit', $host->context);
check('SM7 bad values: the window again with the field messages (amount, debit — a group), what was typed kept, the «n Fehler» link; nothing written',
    isset($host->context['errors']['amount'], $host->context['errors']['debit']) && str_contains($errHtml, 'value="abc"') && str_contains($errHtml, 'aria-invalid="true"')
    && str_contains($errHtml, 'data-z77-field-error') && $versionOf((int) $c6->getId()) === $c6->getVersion(), json_encode($host->context['errors'] ?? null, JSON_UNESCAPED_UNICODE));
$editPost(['version' => (string) $c6->getVersion(), 'date' => '2026-11-06', 'amount' => '25.00', 'text' => 'Benzin Tankstelle', 'debit' => '6200', 'credit' => '1020', 'tax_code' => '-']);
$host  = $journalHost();
$saved = $host->editAction();
$row6  = $db->fetchAssociative('SELECT text, credit_account, tax_code, without_vat, changed_by, version, payment_method_code FROM receipt WHERE id = ?', [$c6->getId()]);
check('SM8 saved: the correction is written (Haben 1020, «ohne MWST» from the select\'s «-»), who changed it; «Bezahlt mit» stays the phone\'s; the answer closes the window and reloads the list region',
    $saved instanceof \Z77\Core\Http\Response\FetchResponse && $commands($saved) === ['close-window', 'refresh-region'] && ($envelope($saved)['commands'][1]['name'] ?? '') === 'receipt-journal-find-list'
    && $row6['text'] === 'Benzin Tankstelle' && $row6['credit_account'] === '1020' && $row6['tax_code'] === null && (int) $row6['without_vat'] === 1 && $row6['changed_by'] === 'Owner'
    && $row6['payment_method_code'] === 'kasse' && (int) $row6['version'] === $c6->getVersion() + 1 && str_contains($host->messageService->flashes[0][1] ?? '', 'vollständig'), json_encode([$row6, $host->messageService->flashes]));

// ── the fill helpers ──
$fill = function (string $action, string $value) use ($useRequest, $journalHost, $envelope): array {
    $useRequest(['value' => $value], null, true);
    return $envelope($journalHost()->$action())['data']['fill'] ?? ['none'];
};
$sm9Name = (new \Z77\Module\Receipt\Ui\ReceiptChoices($wire()))->accountName('6200');
check('SM9 «Vorlage» fills Soll (with its account name under it, the lock of «nur Steuer» released) and the VAT decision (a code, «-» for a template without VAT); «Bezahlt mit» fills Haben; an unknown code fills nothing',
    $sm9Name !== '' && $fill('templateFillAction', 'tanken') === ['debit' => '6200', 'tax_code' => 'VI', 'debit_note' => $sm9Name, 'debit_kept' => '']
    && $fill('templateFillAction', 'parken') === ['debit' => '6200', 'tax_code' => '-', 'debit_note' => $sm9Name, 'debit_kept' => '']
    && $fill('paymentFillAction', 'karte') === ['credit' => '1020'] && $fill('templateFillAction', 'nope') === [] && $fill('paymentFillAction', '') === [],
    json_encode([$fill('templateFillAction', 'tanken'), $fill('templateFillAction', 'parken')], JSON_UNESCAPED_UNICODE));

// ── split ──
$v6 = $versionOf((int) $c6->getId());
$useRequest(['id' => (string) $c6->getId()], ['version' => (string) $v6, 'amount' => '25.00', '_origin' => 'region:receipt-journal-find-list'], true);
$host = $journalHost();
$host->splitAction();
$splitHtml = $render('Backend/ReceiptJournalController/split', $host->context);
check('SM10 «Aufteilen …»: a part not smaller than the receipt is refused under the field, in the split window', isset($host->context['errors']['amount'])
    && str_contains($splitHtml, 'data-window="receipt-split"') && str_contains($splitHtml, 'aria-invalid="true"') && $versionOf((int) $c6->getId()) === $v6);
$useRequest(['id' => (string) $c6->getId()], ['version' => (string) $v6, 'amount' => '5.00', '_origin' => 'region:receipt-journal-find-list'], true);
$host  = $journalHost();
$split = $host->splitAction();
$parts = $db->fetchAllAssociative('SELECT id, amount, document_id FROM receipt WHERE document_id = ? ORDER BY id', [$c6->getDocumentId()]);
check('SM11 split 25.00 → 20.00 + 5.00 sharing the photo; the window closes, the list reloads, the flash names the new part',
    count($parts) === 2 && $parts[0]['amount'] === '20.00' && $parts[1]['amount'] === '5.00' && $parts[0]['document_id'] === $parts[1]['document_id']
    && $commands($split) === ['close-window', 'refresh-region'] && str_contains($host->messageService->flashes[0][1] ?? '', 'Beleg ' . $parts[1]['id']), json_encode([$parts, $host->messageService->flashes], JSON_UNESCAPED_UNICODE));
$partId = (int) $parts[1]['id'];

// ── delete ──
$useRequest(['id' => (string) $partId], null, true);
$host = $journalHost();
$host->confirmDeleteAction();
$delHtml = $render('Backend/ReceiptJournalController/confirmDelete', $host->context);
check('SM12 «Löschen …» of a split part: the photo is SHARED — it stays, the reason said, no switch; the delete in the danger look',
    $host->context['sharedPhoto'] === true && !str_contains($delHtml, 'name="delete_photo"') && str_contains($delHtml, 'aufgeteilter Teil') && !str_contains($delHtml, 'Papierkorb')
    && str_contains($delHtml, 'be-btn be-btn--danger'));
$useRequest(['id' => (string) $partId], ['version' => (string) $versionOf($partId), 'delete_photo' => '1', '_origin' => 'region:receipt-journal-find-list'], true);
$host = $journalHost();
$del  = $host->confirmDeleteAction();
check('SM13 deleted (a stale «delete_photo» posted is ignored): the part is gone, the shared photo is NOT trashed (delete() answered null)',
    $commands($del) === ['close-window', 'refresh-region'] && $db->fetchOne('SELECT COUNT(*) FROM receipt WHERE id = ?', [$partId]) == 0 && $host->deletedPhotos === []);
$useRequest(['id' => (string) $c6->getId()], null, true);
$host = $journalHost();
$host->confirmDeleteAction();
$delHtml = $render('Backend/ReceiptJournalController/confirmDelete', $host->context);
check('SM14 the last receipt of its photo (owner 2026-11-20): no switch any more — the window says the photo goes to the DMS trash', $host->context['sharedPhoto'] === false
    && !str_contains($delHtml, 'name="delete_photo"') && str_contains($delHtml, 'Papierkorb der Dokumente'));

// ── «Journal verbuchen» ──
// The posting WINDOW (owner decision E16): the shared `partials/postConfirm`, errors only or a short summary.
$useRequest(['_origin' => 'region:receipt-journal-find-list'], null, true);
$host = $journalHost();
$host->confirmPostAction();
$cpHtml = $render('Backend/ReceiptJournalController/confirmPost', $host->context);
check('SM15 the window (fetched, no date asked): the cut-off proposed is TODAY; the window markup (mask receipt-journal-post, entity, title, the origin carried back); the date a GET form that re-renders the window (data-window-form="change"), no «Schliessen» — the × of the window (core.js title bar) closes it (ADR-049 addendum 2026-12-08); the help attached',
    $host->context['cutOff']->format('Y-m-d') === (new \DateTimeImmutable('today'))->format('Y-m-d') && $host->context['window'] === true
    && str_contains($cpHtml, 'data-window="receipt-journal-post" data-window-entity="receipt-journal:open" data-window-title="Belegjournal verbuchen"')
    && str_contains($cpHtml, 'name="_origin" value="region:receipt-journal-find-list"') && str_contains($cpHtml, 'action="/backend/finance/receipt-journal/confirm-post" class="be-list__section" data-window-form="change"')
    && str_contains($cpHtml, 'id="receipt-cutoff" name="cutoff" value="' . (new \DateTimeImmutable('today'))->format('Y-m-d') . '"') && !str_contains($cpHtml, 'Schliessen') && !str_contains($cpHtml, 'data-popup-close')
    && $host->help->has() && ($host->layoutManager->sections['main'] ?? []) === ['Backend/ReceiptJournalController/confirmPost'], mb_substr($cpHtml, 0, 900));
check('SM16 … with a blocked receipt up to the date (the 2025 one, no fiscal year): ONLY the errors — the receipt, what is wrong, a link that opens its window —, no summary, no «Jetzt buchen», no pairs in the form',
    !$host->context['preview']['postable'] && str_contains($cpHtml, 'data-post-confirm="errors"') && str_contains($cpHtml, 'data-post-confirm-errors="1"')
    && str_contains($cpHtml, 'data-window-open="/backend/finance/receipt-journal/edit?id=' . $c5->getId() . '">30.12.2025 · Altjahr</a> — ') && str_contains($cpHtml, 'kein Geschäftsjahr')
    && !str_contains($cpHtml, 'Jetzt buchen') && !str_contains($cpHtml, 'type="submit" class="be-btn be-btn--confirm"') && !str_contains($cpHtml, 'name="rec[]"')
    && !str_contains($cpHtml, 'data-post-confirm-facts') && !str_contains($cpHtml, 'data-post-confirm-vat'), strip_tags($cpHtml));
$useRequest(['cutoff' => 'gestern']);
$host = $journalHost();
$host->confirmPostAction();
check('SM17 an unreadable cut-off: today with a note; as a page (no script) the same content with its heading and «Zum Journal»',
    $host->context['cutOff'] == ReceiptJournalPostingService::defaultCutOff() && str_contains($host->context['note'], 'kein Datum') && $host->context['window'] === false
    && str_contains($page = $render('Backend/ReceiptJournalController/confirmPost', $host->context), '<h2 class="be-list__section-title">Belegjournal verbuchen</h2>') && !str_contains($page, 'data-window=')
    && str_contains($page, 'href="/backend/finance/receipt-journal/list" data-window-link>Zum Journal</a>'));
// A receipt fixed out of the window (its window opened from it, origin window:<id>): the posting window follows.
$c5r = (new ReceiptJournalService($wire()))->find((int) $c5->getId());
$useRequest(['id' => (string) $c5->getId()], ['version' => (string) $c5r->getVersion(), 'date' => '2025-12-30', 'amount' => $c5r->getAmount()->toDecimal(), 'text' => 'Altjahr',
    'debit' => (string) $c5r->getDebitAccount(), 'credit' => (string) $c5r->getCreditAccount(), 'tax_code' => (string) $c5r->getTaxCode(), '_origin' => 'window:3'], true);
$fixed = $journalHost()->editAction();
check('SM17b a receipt saved from a window opened out of «Journal verbuchen» closes and reloads THAT window (refresh-window), not a list',
    $fixed instanceof \Z77\Core\Http\Response\FetchResponse && $commands($fixed) === ['close-window', 'refresh-window'] && ($envelope($fixed)['commands'][1]['window'] ?? '') === '3',
    json_encode($fixed instanceof \Z77\Core\Http\Response\FetchResponse ? $envelope($fixed) : null));
// Delete the old receipt, then post the November run through the window.
(new ReceiptJournalService($wire(), 'Owner'))->delete((int) $c5->getId(), $versionOf((int) $c5->getId()));
$useRequest(['cutoff' => '2026-11-30', '_origin' => 'region:receipt-journal-find-list'], null, true);
$host = $journalHost();
$host->confirmPostAction();
$cpHtml = $render('Backend/ReceiptJournalController/confirmPost', $host->context);
$pairs  = array_map(static fn($p) => $p['id'] . ':' . $p['version'], $host->context['preview']['seen']);
check('SM18 … now postable: the SHORT summary (count, total, VAT per code with «ohne MWST»), the green «Jetzt buchen»; the POST carries the cut-off and every receipt\'s {id}:{version}; no entries per account',
    $host->context['preview']['postable'] && str_contains($cpHtml, 'data-post-confirm="summary"') && str_contains($cpHtml, '<button type="submit" class="be-btn be-btn--confirm">Jetzt buchen</button>')
    && str_contains($cpHtml, 'data-post-confirm-facts') && str_contains($cpHtml, 'Belege bis 30.11.2026') && str_contains($cpHtml, 'data-post-confirm-vat') && str_contains($cpHtml, 'ohne MWST')
    && str_contains($cpHtml, 'action="/backend/finance/receipt-journal/post"') && str_contains($cpHtml, 'name="cutoff" value="2026-11-30"') && str_contains($cpHtml, 'name="rec[]" value="' . $pairs[0] . '"')
    && !str_contains($cpHtml, 'data-post-confirm-errors') && !str_contains($cpHtml, 'data-journal-preview') && !str_contains($cpHtml, 'data-post-confirm-note')
    && $pairs === [$c6->getId() . ':' . $versionOf((int) $c6->getId())], json_encode($pairs));
check('SM18b the later receipts that stay are ONE muted line of the summary; nothing up to the date → the sentence, no button',
    str_contains($render('Backend/ReceiptJournalController/confirmPost', ['later' => 2] + $host->context), '<p class="be-form__hint be-list__cell--muted" data-post-confirm-note>2 spätere Belege bleiben im Journal.</p>')
    && str_contains($empty = $render('Backend/ReceiptJournalController/confirmPost', ['preview' => ['seen' => [], 'postable' => false] + $host->context['preview']] + $host->context), 'data-post-confirm="empty"')
    && str_contains($empty, 'kein Beleg im Belegjournal') && !str_contains($empty, 'Jetzt buchen'));
$useRequest([], ['cutoff' => '2026-11-30', 'rec' => [$c6->getId() . ':1']]);
$host = $journalHost();
$host->postAction();
$useRequest([], ['cutoff' => '2026-11-30', 'rec' => [$c6->getId() . ':1'], '_origin' => 'region:receipt-journal-find-list'], true);
$winHost = $journalHost();
$refused = $winHost->postAction();
check('SM19 a changed run (a stale pair): nothing posted — as a page back to the confirmation of THAT cut-off; in the window the German refusal and the window re-rendered for that cut-off (open-window replace)',
    $host->redirectedTo === '/backend/finance/receipt-journal/confirm-post?cutoff=2026-11-30' && ($host->messageService->flashes[0][0] ?? '') === 'error'
    && $refused instanceof \Z77\Core\Http\Response\FetchResponse && $envelope($refused)['status'] === 'error' && $commands($refused) === ['open-window']
    && ($envelope($refused)['commands'][0]['url'] ?? '') === '/backend/finance/receipt-journal/confirm-post?cutoff=2026-11-30' && ($envelope($refused)['commands'][0]['replace'] ?? false) === true
    && ($winHost->messageService->flashes[0][0] ?? '') === 'error' && $db->fetchOne('SELECT state FROM receipt WHERE id = ?', [$c6->getId()]) === 'captured',
    json_encode($refused instanceof \Z77\Core\Http\Response\FetchResponse ? $envelope($refused) : null, JSON_UNESCAPED_UNICODE));
$useRequest([], ['cutoff' => '2026-11-30', 'rec' => $pairs, '_origin' => 'region:receipt-journal-find-list'], true);
$host = $journalHost();
$posted = $host->postAction();
check('SM19b «Jetzt buchen» in the window: the run of 30.11. is posted, the protocol written; the window closes, the list region reloads, the flash',
    $posted instanceof \Z77\Core\Http\Response\FetchResponse && $commands($posted) === ['close-window', 'refresh-region'] && ($envelope($posted)['commands'][1]['name'] ?? '') === 'receipt-journal-find-list'
    && ($host->messageService->flashes[0][0] ?? '') === 'success' && str_contains($host->messageService->flashes[0][1], 'bis 30.11.2026: 1 Beleg') && $db->fetchOne('SELECT state FROM receipt WHERE id = ?', [$c6->getId()]) === 'posted'
    && $count('receipt_journal_posting') === 2, json_encode($host->messageService->flashes, JSON_UNESCAPED_UNICODE));
$useRequest(['id' => (string) $c6->getId()], null, true);
$host = $journalHost();
$host->editAction();
$roHtml = $render('Backend/ReceiptJournalController/edit', $host->context);
$useRequest([]);
$emptyHost = $journalHost();
$emptyHost->listAction();
check('SM20 a posted receipt opens read-only (no save, no split, no delete, «verbucht als …»); the empty journal disables «Journal verbuchen …» with its reason',
    !str_contains($roHtml, '>Speichern</button>') && !str_contains($roHtml, '/split?id=') && str_contains($roHtml, 'verbucht als ' . $db->fetchOne('SELECT ledger_entry_ref FROM receipt WHERE id = ?', [$c6->getId()]))
    && str_contains($render('Backend/ReceiptJournalController/act', $emptyHost->context), 'disabled title="Das Belegjournal ist leer'));

// ── master data: Belegvorlagen, Zahlungsarten ──
$useRequest([]);
$host = $templateHost();
$host->listAction();
$tplList = $render('Backend/ReceiptTemplateController/listAction', $host->context);
check('SM21 «Belegvorlagen»: every template in tile order (the inactive one too), the receipts per template, symbol name, Soll with the account name, «ohne» for no VAT; «+ Vorlage» in the action cell; help in the toolbar',
    array_map(static fn($r) => $r->getCode(), $host->context['rows']) === ['buero', 'tanken', 'parken'] && ($host->context['usage']['tanken'] ?? 0) >= 1
    && str_contains($tplList, 'data-entity="receiptTemplate:' . $tanken->getId() . '"') && str_contains($tplList, '>Tanken</span>') && str_contains($tplList, '· inaktiv')
    && ($host->layoutManager->sections['hc1'] ?? []) === ['Backend/ReceiptTemplateController/act'] && $host->help->has(), json_encode($host->context['usage'] ?? null));
$useRequest(['id' => (string) $tanken->getId()], ['entity_csrf' => 'tok-receiptTemplate-' . $tanken->getId(), 'code' => 'hacked', 'label' => 'Tanken Auto', 'icon' => 'fuel', 'debit_account' => '6200', 'tax_code' => 'VI', 'position' => '15', '_origin' => 'region:receipt-template-list'], true);
$host = $templateHost();
$r    = $host->editAction();
$tk   = (new ReceiptTemplateService($wire()))->find('tanken');
check('SM22 the template window saves through the service: label and position written, the code NOT (fixed); the window closes, the list reloads',
    $commands($r) === ['close-window', 'refresh-region'] && $tk !== null && $tk->getLabel() === 'Tanken Auto' && $tk->getPosition() === 15 && $tk->isActive()
    && (new ReceiptTemplateService($wire()))->find('hacked') === null);
$useRequest([], ['code' => 'post', 'label' => 'Porti', 'icon' => 'mail', 'debit_account' => '1', 'tax_code' => '', 'position' => '60', '_origin' => 'region:receipt-template-list'], true);
$host = $templateHost();
$host->addAction();
$addHtml = $render('Backend/ReceiptTemplateController/edit', $host->context);
check('SM23 a new template naming a GROUP account: the window again with the message under «Soll», what was typed kept, the symbol «Post» selected — nothing saved',
    $host->context['validator']->hasFieldError('debit_account') && str_contains($addHtml, 'data-window="receipt-template-edit"') && str_contains($addHtml, '<option value="mail" selected>Post</option>')
    && str_contains($addHtml, 'value="Porti"') && (new ReceiptTemplateService($wire()))->find('post') === null);
$useRequest([], ['code' => 'post', 'label' => 'Porti', 'icon' => 'mail', 'debit_account' => '6500', 'tax_code' => '', 'position' => '60'], false);
$host = $templateHost();
$host->addAction();
$porti = (new ReceiptTemplateService($wire()))->find('post');
check('SM24 … with an account: created active, without VAT; as a page the answer is a 303 to the list', $porti !== null && $porti->isActive() && $porti->isWithoutVat() && $porti->getIcon() === 'mail'
    && $host->redirectedTo === '/backend/finance/receipt-template/list');
$useRequest(['id' => (string) $porti->getId()], null, true, ['value' => false]);
$host = $templateHost();
$tg   = $host->toggleActiveAction();
check('SM25 the «Aktiv» switch deactivates and answers with its row in place (FETCH-ROW-001)', !(new ReceiptTemplateService($wire()))->find('post')->isActive()
    && $commands($tg) === ['replace-html'] && str_contains($envelope($tg)['commands'][0]['html'] ?? '', 'data-entity="receiptTemplate:' . $porti->getId() . '"'));
$useRequest([]);
$host = $methodHost();
$host->listAction();
$pmList = $render('Backend/PaymentMethodController/listAction', $host->context);
check('SM26 «Zahlungsarten» in the same look: in choice order, Haben with the account name, the receipts per method, «+ Zahlungsart»',
    array_map(static fn($r) => $r->getCode(), $host->context['rows']) === ['karte', 'kasse'] && str_contains($pmList, 'data-entity="paymentMethod:' . $kasse->getId() . '"')
    && str_contains($pmList, '>1000</span>') && ($host->context['usage']['kasse'] ?? 0) >= 1 && ($host->layoutManager->sections['hc1'] ?? []) === ['Backend/PaymentMethodController/act']);
// «Spalten» (C3) on the master data: the stored choices of SP1 ($spLists).
$useRequest([]);
$spUser($spLists);
$host = $templateHost();
$host->listAction();
$spTHtml = $render('Backend/ReceiptTemplateController/listAction', $host->context);
[$spTHeads, $spTCells] = $spCount($spTHtml);
$spTRows = substr_count($spTHtml, 'data-entity="receiptTemplate:');
$useRequest(['id' => (string) $porti->getId()], null, true, ['value' => false]);
$spUser($spLists);
$spTRow = (string) ($envelope($templateHost()->toggleActiveAction())['commands'][0]['html'] ?? '');
$useRequest([]);
$spUser($spLists);
$host = $methodHost();
$host->listAction();
$spMHtml = $render('Backend/PaymentMethodController/listAction', $host->context);
[$spMHeads, $spMCells] = $spCount($spMHtml);
$spMRows = substr_count($spMHtml, 'data-entity="paymentMethod:');
check('SP3 «Belegvorlagen» without Symbol, MWST, Belege: head and every row carry the same six cells (Aktiv · open · Name · Code · Soll · Reihenfolge), «Spalten (4 von 7)», «Name» fixed; the «Aktiv» switch answers with its row in the same six cells; «Zahlungsarten» without Code and Verwendet: five cells, «Spalten (3 von 5)»',
    $spTRows === 4 && $spTHeads === 6 && $spTCells === $spTRows * 6 && !str_contains($spTHtml, '>Tanken</span>') && str_contains($spTHtml, '>Spalten (4 von 7) <span')
    && substr_count($spTHtml, ' checked disabled>') === 1 && str_contains($spTHtml, 'name="list" value="receipt-template"')
    && $spTRow !== '' && preg_match_all('/class="be-list__cell[ "]/', $spTRow) === 6
    && $spMRows === 2 && $spMHeads === 5 && $spMCells === $spMRows * 5 && str_contains($spMHtml, '>Spalten (3 von 5) <span') && str_contains($spMHtml, 'name="list" value="payment-method"'),
    json_encode([$spTRows, $spTHeads, $spTCells, $spMRows, $spMHeads, $spMCells]));
$useRequest(['id' => (string) $karte->getId()], ['entity_csrf' => 'wrong', 'label' => 'X', 'credit_account' => '1020', 'position' => '5'], true);
$host = $methodHost();
$bad  = $host->editAction();
$useRequest(['id' => (string) $karte->getId()], ['entity_csrf' => 'tok-paymentMethod-' . $karte->getId(), 'label' => 'Firmenkarte Visa', 'credit_account' => '9999', 'position' => '5'], true);
$host = $methodHost();
$host->editAction();
$pmErr = $host->context['validator']->hasFieldError('credit_account');
$useRequest(['id' => (string) $karte->getId()], ['entity_csrf' => 'tok-paymentMethod-' . $karte->getId(), 'label' => 'Firmenkarte Visa', 'credit_account' => '1020', 'position' => '5', '_origin' => 'region:payment-method-list'], true);
$host = $methodHost();
$ok   = $host->editAction();
check('SM27 the payment-method window: a foreign entity token refused, an unknown account refused under «Haben», then saved; the window closes',
    $envelope($bad)['status'] === 'error' && $pmErr && $commands($ok) === ['close-window', 'refresh-region'] && (new PaymentMethodService($wire()))->find('karte')->getLabel() === 'Firmenkarte Visa');

// ── the API targets against the database (wave 2, part E) ──
$apiRequest = static function (string $method, array $body = [], ?string $photoBytes = null, ?string $key = null) use ($base): \Z77\Shared\Api\ApiRequest {
    $files = [];
    if ($photoBytes !== null) {
        $tmp = $base . '/upload-' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmp, $photoBytes);
        $files['photo'] = [new \Z77\Shared\ValueObjects\UploadedFile('IMG_0815.HEIC', $tmp, strlen($photoBytes), 'image/heic')];
    }
    return new \Z77\Shared\Api\ApiRequest('device', [], method: $method, body: $body, files: $files,
        principal: \Z77\Shared\Auth\ApiPrincipal::device('7', 'iPhone Peter', '5', 'backend', '3', 'Peter Muster', ['receipt.capture']), idempotencyKey: $key);
};
$wire();
$tiles   = (new \Z77\Module\Receipt\Api\ReceiptTemplatesService())->handle($apiRequest('get'));
$methods = (new \Z77\Module\Receipt\Api\PaymentMethodsService())->handle($apiRequest('get'));
check('MA1 GET receipt-templates / payment-methods: the ACTIVE rows in order, without accounts (E2, E10), with an ETag',
    count($tiles->data['templates'] ?? []) > 0 && array_keys($tiles->data['templates'][0]) === ['code', 'label', 'icon', 'position']
    && array_column($tiles->data['templates'], 'code') === array_map(static fn($t) => $t->getCode(), (new ReceiptTemplateService($wire()))->active())
    && ($methods->data['payment_methods'] ?? null) === array_map(static fn($m) => ['code' => $m->getCode(), 'label' => $m->getLabel()], (new PaymentMethodService($wire()))->active())
    && $tiles->etag !== null && $methods->etag !== null, json_encode([$tiles->data, $methods->data], JSON_UNESCAPED_UNICODE));
$wire();
$rowsBefore = $count('receipt');
$apiKey     = '9b2f6c1e-5d4a-4e3b-8a7c-0123456789ab';
$apiFields  = ['amount' => '88.10', 'date' => '2026-11-10', 'text' => 'Tankstelle Oberland', 'template' => 'tanken', 'payment_method' => 'kasse'];
$ok    = (new \Z77\Module\Receipt\Api\ReceiptsService())->handle($apiRequest('post', $apiFields, jpeg(), $apiKey));
$okRow = $db->fetchAssociative('SELECT * FROM receipt WHERE id = ?', [$ok->data['receipt']['id'] ?? 0]) ?: [];
check('MA2 POST receipts: 200 with the JOURNAL position (no ledger number, E1) and «Beleg erfasst»; captured with template and payment method, the owner as «erfasst von», device id and label (E8), the Idempotency-Key as capture key (E7)',
    $ok->status === 200 && ($ok->data['message'] ?? '') === 'Beleg erfasst'
    && ($ok->data['receipt'] ?? null) == ['id' => (int) ($okRow['id'] ?? 0), 'date' => '2026-11-10', 'amount' => '88.10', 'text' => 'Tankstelle Oberland', 'template' => 'tanken', 'payment_method' => 'kasse', 'state' => 'captured']
    && ($okRow['captured_by'] ?? '') === 'Peter Muster' && ($okRow['device_id'] ?? '') === '7' && ($okRow['device_name'] ?? '') === 'iPhone Peter'
    && ($okRow['capture_key'] ?? '') === $apiKey && ($okRow['debit_account'] ?? '') === '6200' && ($okRow['credit_account'] ?? '') === '1000' && $count('receipt') === $rowsBefore + 1,
    json_encode([$ok->status, $ok->data, $ok->fields, $okRow], JSON_UNESCAPED_UNICODE));
$again = (new \Z77\Module\Receipt\Api\ReceiptsService())->handle($apiRequest('post', $apiFields, jpeg(), $apiKey));
check('MA3 the same key again (a queue resend after the gateway\'s 24 h) answers THAT receipt and stores nothing',
    ($again->data['receipt']['id'] ?? null) === ($ok->data['receipt']['id'] ?? -1) && $count('receipt') === $rowsBefore + 1);
$foreign = (new \Z77\Module\Receipt\Api\ReceiptsService())->handle(new \Z77\Shared\Api\ApiRequest('device', [], method: 'post', body: $apiFields,
    principal: \Z77\Shared\Auth\ApiPrincipal::device('8', 'iPad Anna', '6', 'backend', '4', 'Anna Beispiel', ['receipt.capture']), idempotencyKey: $apiKey));
check('MA3b ANOTHER device sending the same key gets 422 under «capture_key» — not the first device\'s receipt (no id, amount, text) — and nothing is stored (RECEIPT-CAPTURE-KEY-001)',
    $foreign->status === 422 && isset($foreign->fields['capture_key']) && !isset($foreign->data['receipt']) && $count('receipt') === $rowsBefore + 1,
    json_encode([$foreign->status, $foreign->data, $foreign->fields], JSON_UNESCAPED_UNICODE));
$docsBefore = count($docs());
$bad = (new \Z77\Module\Receipt\Api\ReceiptsService())->handle($apiRequest('post', ['amount' => '0', 'date' => '2099-01-01', 'template' => 'gibtsnicht', 'payment_method' => 'bar'], null, 'c0ffee00-0000-4000-8000-000000000001'));
check('MA4 a bad capture → 422 invalid_fields, the German message per field (amount, date, template, payment_method, photo); nothing stored',
    $bad->status === 422 && $bad->errorCode === 'invalid_fields' && count(array_intersect(['amount', 'date', 'template', 'payment_method', 'photo'], array_keys($bad->fields))) === 5
    && ($bad->fields['photo'] ?? '') === 'Das Foto fehlt.' && $count('receipt') === $rowsBefore + 1 && count($docs()) === $docsBefore, json_encode($bad->fields, JSON_UNESCAPED_UNICODE));
$tooBig = (new \Z77\Module\Receipt\Api\ReceiptsService())->handle(new \Z77\Shared\Api\ApiRequest('device', [], method: 'post', body: ['amount' => '5.00'],
    files: ['photo' => [new \Z77\Shared\ValueObjects\UploadedFile('big.jpg', '', 0, 'image/jpeg', UPLOAD_ERR_INI_SIZE)]],
    principal: \Z77\Shared\Auth\ApiPrincipal::device('7', 'iPhone Peter', '5', 'backend', '3', 'Peter Muster', ['receipt.capture']), idempotencyKey: 'c0ffee00-0000-4000-8000-000000000002'));
check('MA5 an upload PHP refused (too large) says so, not «Das Foto fehlt.»', $tooBig->status === 422 && str_contains($tooBig->fields['photo'] ?? '', 'zu gross'), json_encode($tooBig->fields, JSON_UNESCAPED_UNICODE));
$heic = (new \Z77\Module\Receipt\Api\ReceiptsService())->handle($apiRequest('post', ['amount' => '5.00'], "\x00\x00\x00\x18ftypheic not converted", 'c0ffee00-0000-4000-8000-000000000003'));
check('MA6 a photo the phone did not convert (HEIC bytes) is refused by the capture\'s sniff (T2)', $heic->status === 422 && isset($heic->fields['photo']), json_encode($heic->fields, JSON_UNESCAPED_UNICODE));

// RECEIPT-VAT-001 (owner 2026-11-15): the posting passes the mandator's VAT liability — not liable refuses every tax code, as the creditor journal does.
$rpbSrc = (string) file_get_contents(__DIR__ . '/../packages/module-receipt/src/Services/ReceiptPostingBuilder.php');
check('RV1 receipt posting hands the mandator\'s liability to GrossEntryBuilder (strict when not liable) — the one entry (reverse charge included) and the split of a caught-up input tax',
    str_contains($rpbSrc, '(new CurrentMandator($this->em))->find()?->isLiableToVat()') && str_contains($rpbSrc, '[new GrossPart($debit, $gross, $taxCode, kind: $kind)], $liable, [], null, $reverseCharge)')
    && str_contains($rpbSrc, '->buildSplit($receipt->getReceiptDate(), (string) $receipt->getCreditAccount(), [$part], $liable, [], null, false)'));
$appTpl = (string) file_get_contents(__DIR__ . '/../packages/module-receipt/res/view/templates/App/receipt.tpl.php');
$appJs  = (string) file_get_contents(__DIR__ . '/../packages/module-receipt/res/assets/js/app/receipt.js');
check('RV2 the app names the base currency and says «Journal verbuchen», not «Ende Monat»',
    !str_contains($appTpl, 'Betrag CHF') && str_contains($appTpl, 'ReceiptFields::currency()') && !str_contains($appTpl . $appJs, 'Ende Monat')
    && str_contains($appJs, 'Verbucht wird im Backend mit «Journal verbuchen».'));

// ── B. a payment method on a bank account (ADR-060 decision 9, owner decision 15 of 2026-11-16) ──

echo "B. Payment methods on a bank account — the ledger account comes from «Bankkonten»\n";

$masterRefused = static function (callable $fn): array {
    $e = caught($fn, InvalidMasterDataException::class);
    return $e instanceof InvalidMasterDataException ? $e->validator->getFieldErrors() : ['none' => 'saved'];
};
$newMethod = static fn(array $data) => new PaymentMethod($data + ['position' => 10]);
$em = $wire();
(new \Z77\Module\Financial\Services\AccountService($em))->save(new \Z77\Module\Financial\Entities\Account(['number' => '1022', 'name' => 'Bank Beispiel', 'type' => 'asset']));
$bankAccounts = new \Z77\Module\Financial\Bank\BankAccountService($em);
$hausbank     = new \Z77\Module\Financial\Entities\BankAccount(['code' => 'hausbank', 'label' => 'Hausbank', 'iban' => 'CH9300762011623852957', 'ledger_account' => '1020']);
$bankAccounts->save($hausbank);
$pms    = new PaymentMethodService($em);
$before = json_decode((string) file_get_contents($base . '/data/framework/receipt/payment_methods.json'), true);
$kasseB = $pms->find('kasse');
check('B1 existing payment methods are untouched: no bank account, their own credit account answers as before; the stored rows carry no resolved value',
    $kasseB->getBankAccountCode() === '' && $kasseB->getCreditAccount() === '1000' && $kasseB->getOwnCreditAccount() === '1000'
    && !array_key_exists('bank_ledger_account', $kasseB->mapToArray()) && array_key_exists('bank_account_code', $kasseB->mapToArray())
    && array_filter($before, static fn(array $r) => isset($r['bank_ledger_account'])) === []);
$rB1 = $masterRefused(fn() => $pms->save($newMethod(['code' => 'ebank', 'label' => 'E-Banking', 'bank_account_code' => 'gibtsnicht'])));
check('B2 a payment method naming a bank account that does not exist is refused on the field and says where to create it',
    str_contains($rB1['bank_account_code'] ?? '', 'Stammdaten › Finanzen › Bankkonten') && $pms->find('ebank') === null, json_encode($rB1, JSON_UNESCAPED_UNICODE));
$ebank = $newMethod(['code' => 'ebank', 'label' => 'E-Banking', 'bank_account_code' => ' Hausbank ', 'credit_account' => '1000', 'position' => 30]);
$pms->save($ebank);
$stored = array_values(array_filter(json_decode((string) file_get_contents($base . '/data/framework/receipt/payment_methods.json'), true), static fn(array $r) => $r['code'] === 'ebank'))[0] ?? [];
check('B3 a bank-bound payment method needs no account of its own: stored with the bank account code and an EMPTY credit account (a typed one is dropped — one source, Rule 2); it answers the bank account\'s ledger account 1020',
    $ebank->getId() !== null && ($stored['bank_account_code'] ?? null) === 'hausbank' && ($stored['credit_account'] ?? null) === '' && !array_key_exists('bank_ledger_account', $stored)
    && $ebank->getCreditAccount() === '1020' && $ebank->getOwnCreditAccount() === '', json_encode($stored));
$em = $wire();
check('B4 every reader of the service sees the resolved account — find(), all(), active(); read straight from the repository it is empty, never a stale copy',
    (new PaymentMethodService($em))->find('ebank')?->getCreditAccount() === '1020'
    && array_column(array_map(static fn(PaymentMethod $m) => [$m->getCode(), $m->getCreditAccount()], (new PaymentMethodService($em))->all()), 1, 0)['ebank'] === '1020'
    && array_column(array_map(static fn(PaymentMethod $m) => [$m->getCode(), $m->getCreditAccount()], (new PaymentMethodService($em))->active()), 1, 0)['ebank'] === '1020'
    && $wire()->getRepository(PaymentMethod::class)->findByCode('ebank')->getCreditAccount() === '');
$em = $wire();
(new \Z77\Module\Financial\Bank\BankAccountService($em))->update((new \Z77\Module\Financial\Bank\BankAccountService($em))->find('hausbank'), ['ledger_account' => '1022']);
$fileAfter = (string) file_get_contents($base . '/data/framework/receipt/payment_methods.json');
$onReceipt = receipt('Bank');
$onReceipt->applyPaymentMethod((new PaymentMethodService($wire()))->find('ebank'));
check('B5 the ledger account of the bank changes at ONE place: after «Bankkonten» moves to 1022 the payment method answers 1022 — its file is not rewritten; a receipt takes that account at capture (the capture reads through the service)',
    (new PaymentMethodService($wire()))->find('ebank')->getCreditAccount() === '1022' && !str_contains($fileAfter, '"1022"')
    && $onReceipt->getCreditAccount() === '1022' && $onReceipt->getPaymentMethodCode() === 'ebank'
    && str_contains($receiptSrc, '(new PaymentMethodService($this->em))->find($paymentMethodCode)'));
$em = $wire();
(new \Z77\Module\Financial\Bank\BankAccountService($em))->setActive((new \Z77\Module\Financial\Bank\BankAccountService($em))->find('hausbank'), false);
$rB6 = $masterRefused(fn() => (new PaymentMethodService($wire()))->save($newMethod(['code' => 'ebank2', 'label' => 'E-Banking 2', 'bank_account_code' => 'hausbank'])));
$em  = $wire();
$pms = new PaymentMethodService($em);
$back = $pms->find('ebank');
$back->setBankAccountCode('');
$rB7 = $masterRefused(fn() => $pms->save($back));
$back->setCreditAccount('1000');
$pms->save($back);
check('B6 an INACTIVE bank account is refused for a new payment method (the existing one keeps resolving); a method taken off its bank account needs its own credit account again and then answers it',
    str_contains($rB6['bank_account_code'] ?? '', 'inaktiv') && isset($rB7['credit_account'])
    && (new PaymentMethodService($wire()))->find('ebank')->getCreditAccount() === '1000' && (new PaymentMethodService($wire()))->find('ebank')->getBankAccountCode() === '');

// the field «Bankkonto» in the payment-method window (board «Bankkonten», approved 2026-11-17)
$em = $wire();
(new \Z77\Module\Financial\Bank\BankAccountService($em))->setActive((new \Z77\Module\Financial\Bank\BankAccountService($em))->find('hausbank'), true);
$ebankId = (int) (new PaymentMethodService($wire()))->find('ebank')->getId();
$useRequest(['id' => (string) $ebankId]);
$host = $methodHost();
$host->editAction();
$plainHtml = $render('Backend/PaymentMethodController/edit', $host->context);
$useRequest(['id' => (string) $ebankId], ['entity_csrf' => 'tok-paymentMethod-' . $ebankId, 'label' => 'E-Banking', 'bank_account_code' => 'hausbank', 'credit_account' => '1000', 'position' => '30', '_origin' => 'region:payment-method-list'], true);
$host  = $methodHost();
$saved = $host->editAction();
$useRequest(['id' => (string) $ebankId]);
$host = $methodHost();
$host->editAction();
$boundHtml = $render('Backend/PaymentMethodController/edit', $host->context);
$useRequest([]);
$host = $methodHost();
$host->listAction();
$boundList = $render('Backend/PaymentMethodController/listAction', $host->context);
check('B7 the window offers «Bankkonto» (— keines — and the active bank accounts); without one «Haben» is the method\'s own field; saved WITH one: the window closes, «Haben» then shows the bank account\'s ledger account read-only, the list shows it too — the screen adds no explanatory text, the help has a section «Bankkonto»',
    str_contains($plainHtml, 'name="bank_account_code"') && str_contains($plainHtml, '<option value="">— keines (Kasse, privat) —</option>') && str_contains($plainHtml, '<option value="hausbank">Hausbank</option>')
    && preg_match('/name="credit_account"[^>]*value="1000"/', $plainHtml) === 1 && preg_match('/name="credit_account"[^>]* readonly/', $plainHtml) === 0
    && $commands($saved) === ['close-window', 'refresh-region'] && (new PaymentMethodService($wire()))->find('ebank')->getBankAccountCode() === 'hausbank'
    && str_contains($boundHtml, '<option value="hausbank" selected>Hausbank</option>') && preg_match('/name="credit_account"[^>]*value="1022"[^>]* readonly/', $boundHtml) === 1
    && str_contains($boundList, '>1022</span>')
    && str_contains((string) file_get_contents($root . '/packages/module-receipt/res/view/templates/Backend/PaymentMethodController/edit.help.tpl.php'), 'data-help-field="bank_account_code"'));

// ── K. a receipt finds its bank movement (ADR-061 stage C5) ──
// Synthetic bank data only (bank.md): names, IBANs, references and texts are made up.

echo "K. Receipts find their bank movement — proposal, candidates, take, release (ADR-061 stage C5)\n";

$kXml = static function (string $iban, string $msg, string $opening, string $from, string $to, array $entries): string {
    $balance = Money::fromDecimal($opening, 'CHF');
    $xml     = '';
    foreach ($entries as $e) {
        $credit  = (bool) ($e['credit'] ?? false);
        $amount  = Money::fromDecimal($e['amount'], 'CHF');
        $balance = $credit ? $balance->add($amount) : $balance->subtract($amount);
        $fx      = isset($e['fx']) ? '<AmtDtls><InstdAmt><Amt Ccy="' . $e['fx'][1] . '">' . $e['fx'][0] . '</Amt><CcyXchg><SrcCcy>' . $e['fx'][1] . '</SrcCcy><TrgtCcy>CHF</TrgtCcy><UnitCcy>' . $e['fx'][1]
            . '</UnitCcy><XchgRate>' . $e['fx'][2] . '</XchgRate></CcyXchg></InstdAmt></AmtDtls>' : '';
        $xml    .= '<Ntry><Amt Ccy="CHF">' . $e['amount'] . '</Amt><CdtDbtInd>' . ($credit ? 'CRDT' : 'DBIT') . '</CdtDbtInd><RvslInd>false</RvslInd><Sts><Cd>BOOK</Cd></Sts>'
            . '<BookgDt><Dt>' . $e['date'] . '</Dt></BookgDt><ValDt><Dt>' . $e['date'] . '</Dt></ValDt><AcctSvcrRef>' . $e['ref'] . '</AcctSvcrRef>'
            . '<BkTxCd><Domn><Cd>PMNT</Cd><Fmly><Cd>CCRD</Cd><SubFmlyCd>POSD</SubFmlyCd></Fmly></Domn></BkTxCd>'
            . '<NtryDtls><TxDtls><Amt Ccy="CHF">' . $e['amount'] . '</Amt>' . $fx . '</TxDtls></NtryDtls>'
            . '<AddtlNtryInf>' . $e['info'] . '</AddtlNtryInf></Ntry>';
    }
    $bal = static fn(string $type, Money $m, string $date) => '<Bal><Tp><CdOrPrtry><Cd>' . $type . '</Cd></CdOrPrtry></Tp><Amt Ccy="CHF">' . ltrim($m->toDecimal(), '-') . '</Amt><CdtDbtInd>'
        . ($m->isNegative() ? 'DBIT' : 'CRDT') . '</CdtDbtInd><Dt><Dt>' . $date . '</Dt></Dt></Bal>';

    return '<?xml version="1.0" encoding="UTF-8"?><Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.08"><BkToCstmrStmt><GrpHdr><MsgId>' . $msg . '</MsgId><CreDtTm>' . $to . 'T23:00:00</CreDtTm></GrpHdr>'
        . '<Stmt><Id>S-' . $msg . '</Id><ElctrncSeqNb>1</ElctrncSeqNb><FrToDt><FrDtTm>' . $from . 'T00:00:00</FrDtTm><ToDtTm>' . $to . 'T23:59:59</ToDtTm></FrToDt>'
        . '<Acct><Id><IBAN>' . $iban . '</IBAN></Id><Ccy>CHF</Ccy></Acct>' . $bal('OPBD', Money::fromDecimal($opening, 'CHF'), $from) . $bal('CLBD', $balance, $to) . $xml . '</Stmt></BkToCstmrStmt></Document>';
};
$kMatch   = static fn() => new \Z77\Module\Receipt\Services\ReceiptBankMatchService($wire(), 'Owner');
$kVersion = static fn(Receipt $r): int => (int) $db->fetchOne('SELECT version FROM receipt WHERE id = ?', [$r->getId()]);
$kFind    = static function (Receipt $r) use ($wire): \Z77\Module\Receipt\Services\ReceiptBankMatch {
    $em = $wire();
    return (new \Z77\Module\Receipt\Services\ReceiptBankMatchService($em, 'Owner'))->find($em->getRepository(Receipt::class)->find((int) $r->getId()));
};
$kAccounts = static function (Receipt $r) use ($wire): array {
    $em = $wire();
    return (new \Z77\Module\Receipt\Services\ReceiptBankMatchService($em, 'Owner'))->bankAccountsOf($em->getRepository(Receipt::class)->find((int) $r->getId()));
};
$kJournal = static fn() => new ReceiptJournalService($wire(), 'Owner');
$kCapture = static fn(string $amount, string $date, string $text, string $method) => (new ReceiptCaptureService($wire()))->capture($amount, jpeg(), 'k.jpg', 'Peter', $date, $text, 'tanken', $method);
$kFresh   = static fn(Receipt $r): Receipt => $wire()->getRepository(Receipt::class)->find((int) $r->getId());
$kLink    = static fn(Receipt $r): array => $db->fetchAssociative('SELECT * FROM bank_link WHERE owner_key = ?', ['receipt:' . $r->getId()]) ?: [];
$kMove    = static fn(string $ref): int => (int) $db->fetchOne('SELECT id FROM bank_movement WHERE entry_ref = ?', [$ref]);
$kTake    = static fn(Receipt $r, string $ref, ?int $version = null): Receipt => (new \Z77\Module\Receipt\Services\ReceiptBankMatchService($wire(), 'Owner'))->take((int) $r->getId(), $version ?? $kVersion($r), $kMove($ref));
$kRefused = static function (callable $fn): array {
    $e = caught($fn, ReceiptRefusedException::class);
    return $e instanceof ReceiptRefusedException ? [$e->reason, $e->getMessage()] : ['none', ''];
};
$kIds     = static fn(\Z77\Module\Receipt\Services\ReceiptBankMatch $m): array => array_map(static fn($x) => (int) $x->getId(), $m->movements);

// two bank accounts that read statements: «Hausbank» (ledger 1022, the payment method «E-Banking»
// hangs on it) and «Zweitbank» (ledger 1020 — the account «Firmenkarte» carries as its OWN)
$em = $wire();
$kBanks = new \Z77\Module\Financial\Bank\BankAccountService($em);
// bank-driven from the first day the statement covers (ADR-061 stage C4: without «Abgleich ab» a movement has no state)
$kBanks->update($kBanks->find('hausbank'), ['statement_import' => true, 'reconcile_from' => '2026-02-01']);
$kBanks->save(new \Z77\Module\Financial\Entities\BankAccount(['code' => 'zweitbank', 'label' => 'Zweitbank', 'iban' => 'CH5604835012345678009', 'ledger_account' => '1020']));
$kBanks->update($kBanks->find('zweitbank'), ['statement_import' => true, 'reconcile_from' => '2026-02-01']);

$kPosted = $kCapture('88.00', '2026-02-10', 'Werkzeug Muster', 'ebank');
$kRun    = (new ReceiptJournalPostingService($wire(), 'Owner'))->preview(new \DateTimeImmutable('2026-02-28'));
(new ReceiptJournalPostingService($wire(), 'Owner'))->post(new \DateTimeImmutable('2026-02-28'), $kRun['seen']);
$kA = $kCapture('37.80', '2026-11-02', 'Coop Pronto', 'ebank');
$kB = $kCapture('20.00', '2026-11-03', 'Parkhaus City', 'ebank');
$kC = $kCapture('20.00', '2026-11-03', 'Bäckerei Muster', 'ebank');
$kD = $kCapture('15.00', '2026-11-03', 'Kiosk Bahnhof', 'ebank');
$kE = $kCapture('50.00', '2026-11-03', 'Hotel Lyon', 'ebank');
$kF = $kCapture('37.80', '2026-11-02', 'Coop Pronto bar', 'kasse');
$kG = $kCapture('64.00', '2026-11-03', 'Baumarkt', 'karte');
$kEntriesBefore = $count('journal_entry');

$kImported = (new \Z77\Module\Financial\Bank\BankStatementService($wire(), 'Owner'))->import($kXml('CH9300762011623852957', 'K-MSG-1', '9000.00', '2026-02-01', '2026-11-10', [
    ['ref' => 'K-0000', 'date' => '2026-02-12', 'amount' => '88.00', 'info' => 'Bezugsort: WERKZEUG MUSTER THUN'],
    ['ref' => 'K-0009', 'date' => '2026-09-01', 'amount' => '37.80', 'info' => 'Bezugsort: COOP PRONTO BERN'],
    ['ref' => 'K-0001', 'date' => '2026-11-04', 'amount' => '37.80', 'info' => 'Bezugsort: COOP PRONTO BERN &lt;b&gt;'],
    ['ref' => 'K-0002', 'date' => '2026-11-04', 'amount' => '20.00', 'info' => 'Bezugsort: PARKHAUS CITY BERN'],
    ['ref' => 'K-0003', 'date' => '2026-11-05', 'amount' => '20.00', 'info' => 'Bezugsort: BAECKEREI MUSTER BERN'],
    ['ref' => 'K-0004', 'date' => '2026-11-05', 'amount' => '15.00', 'info' => 'Bezugsort: ANDERSWO BERN'],
    ['ref' => 'K-0006', 'date' => '2026-11-05', 'amount' => '47.35', 'fx' => ['50.00', 'EUR', '0.947'], 'info' => 'Bezugsort: HOTEL LYON, Wechselkurs 0.9300'],
    ['ref' => 'K-0007', 'date' => '2026-11-05', 'amount' => '64.00', 'info' => 'Bezugsort: BAUMARKT BERN'],
    ['ref' => 'K-0005', 'date' => '2026-11-06', 'amount' => '15.00', 'info' => 'Bezugsort: KIOSK BAHNHOF BERN'],
    ['ref' => 'K-0008', 'date' => '2026-11-06', 'amount' => '37.80', 'credit' => true, 'info' => 'Gutschrift COOP PRONTO'],
]), 'k-1.xml');
$kImported2 = (new \Z77\Module\Financial\Bank\BankStatementService($wire(), 'Owner'))->import($kXml('CH5604835012345678009', 'K-MSG-2', '500.00', '2026-11-01', '2026-11-10', [
    ['ref' => 'K-0101', 'date' => '2026-11-06', 'amount' => '64.00', 'info' => 'Bezugsort: BAUMARKT BERN'],
]), 'k-2.xml');
$kConfig = require $root . '/packages/module-receipt/src/App/Config/receiptConfig.inc.php';
check('K1 the statements are read and link nothing by themselves; the window comes from receiptConfig `bankMatch`; WHICH bank account: «Haben» = its ledger account — E-Banking → hausbank, «Firmenkarte» with its own account 1020 → zweitbank, the cash box → none',
    count($kImported) === 1 && count($kImported2) === 1 && $kMatch()->available() && $db->fetchOne("SELECT COUNT(*) FROM bank_link WHERE owner_type = 'receipt'") == 0
    && ($kConfig['bankMatch'] ?? null) === ['daysBefore' => 2, 'daysAfter' => 10]
    && $kAccounts($kA) === ['hausbank'] && $kAccounts($kG) === ['zweitbank'] && $kAccounts($kF) === [],
    (string) ($kImported[0] ?? null)?->message());

$fA = $kFind($kA);
$fF = $kFind($kF);
$fG = $kFind($kG);
check('K2 amount + date window on the receipt\'s bank account, exactly one → PROPOSAL (level 2): the movement two days later, not the one of September (outside the window) and not the credit; a cash receipt of the same amount finds nothing; a receipt of the OTHER bank account is proposed that account\'s movement only',
    $fA->kind === 'proposal' && $fA->level === 2 && $kIds($fA) === [$kMove('K-0001')] && $fF->kind === 'none'
    && $fG->kind === 'proposal' && $kIds($fG) === [$kMove('K-0101')], json_encode([$fA->kind, $kIds($fA), $fF->kind, $fG->kind, $kIds($fG)]));
$fB = $kFind($kB);
$fC = $kFind($kC);
$fD = $kFind($kD);
check('K3 never a guess: two receipts of 20.00 and two movements of 20.00 → CANDIDATES for both, nothing ticked, the movement naming the receipt\'s text first; several movements of 15.00 and ONE receipt whose text the bank entry names → that one is the PROPOSAL',
    $fB->kind === 'candidates' && $fB->proposed() === null && $kIds($fB) === [$kMove('K-0002'), $kMove('K-0003')]
    && $fC->kind === 'candidates' && count($kIds($fC)) === 2
    && $fD->kind === 'proposal' && $kIds($fD) === [$kMove('K-0005')], json_encode([$fB->kind, $kIds($fB), $fC->kind, $kIds($fC), $fD->kind, $kIds($fD)]));
$fE = $kFind($kE);
check('K4 foreign currency: nothing fits in CHF, a movement\'s ORIGINAL amount (50.00 EUR) equals the receipt\'s amount → a CANDIDATE of level 3, never ticked (the receipt names no currency)',
    $fE->kind === 'candidates' && $fE->level === 3 && $fE->proposed() === null && $kIds($fE) === [$kMove('K-0006')], json_encode([$fE->kind, $fE->level, $kIds($fE)]));
$kPending = $kMatch()->pending();
$kRowIds  = array_map(static fn(array $r) => (int) $r['receipt']->getId(), $kPending['rows']);
$kKinds   = array_map(static fn(array $r) => $r['match']->kind, $kPending['rows']);
$kMine    = [(int) $kPosted->getId(), (int) $kA->getId(), (int) $kB->getId(), (int) $kC->getId(), (int) $kD->getId(), (int) $kE->getId(), (int) $kG->getId()];
check('K5 «Zahlungen suchen …» lists every unlinked receipt the bank holds something for — the POSTED one too, the cash receipt never — proposals first',
    array_diff($kMine, $kRowIds) === [] && !in_array((int) $kF->getId(), $kRowIds, true) && $kPending['more'] === false
    && array_search('candidates', $kKinds, true) > array_search('proposal', array_reverse($kKinds, true), true), json_encode([$kRowIds, $kKinds]));

// take
$kVersionA = $kVersion($kA);
$kTakenA   = $kTake($kA, 'K-0001');
$kLinkA    = $kLink($kA);
$kStates   = $wire()->getRepository(\Z77\Module\Financial\Entities\BankMovement::class)->statesOf([$kMove('K-0001'), $kMove('K-0002')]);
check('K6 taken: the link of financial — owner `receipt` / `receipt:<id>`, label «Beleg <id>», the movement\'s full amount, basis `proposal`, who — and the movement is «geschäftlich» (another one still «zu prüfen»); the receipt itself is unchanged',
    ($kLinkA['owner_type'] ?? '') === 'receipt' && ($kLinkA['owner_label'] ?? '') === 'Beleg ' . $kA->getId() && (int) ($kLinkA['movement_id'] ?? 0) === $kMove('K-0001')
    && ($kLinkA['amount'] ?? '') === '37.80' && ($kLinkA['basis'] ?? '') === 'proposal' && ($kLinkA['linked_by'] ?? '') === 'Owner'
    && ($kStates[$kMove('K-0001')] ?? '') === 'business' && ($kStates[$kMove('K-0002')] ?? '') === 'review'
    && $kTakenA->getVersion() === $kVersionA && $kFresh($kA)->getAmount()->toDecimal() === '37.80', json_encode([$kLinkA, $kStates]));
$kStale   = $kRefused(fn() => $kTake($kB, 'K-0002', 99));
$kTaken   = $kRefused(fn() => $kTake($kF, 'K-0001'));
$kAmount  = $kRefused(fn() => $kTake($kB, 'K-0004'));
$kAccount = $kRefused(fn() => $kTake($kG, 'K-0007'));
$kCredit  = $kRefused(fn() => $kTake($kF, 'K-0008'));
$kTwice   = $kRefused(fn() => $kTake($kA, 'K-0009'));
check('K7 the server judges every pair again: a stale version (CHANGED); a movement already linked or a credit (not free); another amount; a movement of a bank account the receipt was not paid through; a receipt that already has a movement — each refused in German, nothing linked',
    $kStale[0] === 'changed' && $kTaken[0] === 'bank' && str_contains($kTaken[1], 'nicht mehr frei') && $kCredit[0] === 'bank' && str_contains($kCredit[1], 'nicht mehr frei')
    && $kAmount[0] === 'bank' && str_contains($kAmount[1], 'die Beträge müssen gleich sein')
    && $kAccount[0] === 'bank' && str_contains($kAccount[1], 'nicht über das Bankkonto «Hausbank» bezahlt')
    && $kTwice[0] === 'bank' && str_contains($kTwice[1], 'hat bereits eine Bankbewegung')
    && (int) $db->fetchOne("SELECT COUNT(*) FROM bank_link WHERE owner_type = 'receipt'") === 1, json_encode([$kStale, $kTaken, $kAmount, $kAccount, $kCredit, $kTwice], JSON_UNESCAPED_UNICODE));
$kTake($kB, 'K-0002');
$fC2 = $kFind($kC);
check('K8 picked among candidates → basis `manual`; the other receipt of 20.00 now has ONE free movement and no unlinked rival → it becomes a proposal',
    ($kLink($kB)['basis'] ?? '') === 'manual' && $fC2->kind === 'proposal' && $kIds($fC2) === [$kMove('K-0003')], json_encode([$kLink($kB)['basis'] ?? null, $fC2->kind]));
$kVersionE = $kVersion($kE);
$kTakenE   = $kTake($kE, 'K-0006');
$kRowE     = $db->fetchAssociative('SELECT amount, version, changed_by FROM receipt WHERE id = ?', [$kE->getId()]);
check('K9 foreign currency taken: the receipt\'s amount becomes the CHF the bank debited (47.35 for 50.00 EUR — the effective rate, never the «Wechselkurs 0.9300» of the text), stamped and versioned; the link carries the movement\'s CHF, basis `manual`',
    $kTakenE->getAmount()->toDecimal() === '47.35' && ($kRowE['amount'] ?? '') === '47.35' && (int) ($kRowE['version'] ?? 0) === $kVersionE + 1 && ($kRowE['changed_by'] ?? '') === 'Owner'
    && ($kLink($kE)['amount'] ?? '') === '47.35' && ($kLink($kE)['basis'] ?? '') === 'manual', json_encode([$kRowE, $kLink($kE)]));

// a linked receipt: amount and «Haben» are the bank's
$kNow      = $kFresh($kA);
$kCorrect  = static fn(string $amount, string $credit, string $text = 'Coop Pronto') => new ReceiptCorrection('2026-11-02', $amount, $text, '6200', $credit, 'VI');
$kNoAmount = $kRefused(fn() => $kJournal()->update((int) $kA->getId(), $kNow->getVersion(), $kCorrect('38.00', '1022')));
$kNoCredit = $kRefused(fn() => $kJournal()->update((int) $kA->getId(), $kNow->getVersion(), $kCorrect('37.80', '1000')));
$kNoSplit  = $kRefused(fn() => $kJournal()->split((int) $kA->getId(), $kNow->getVersion(), '10.00'));
$kTextOk   = $kJournal()->update((int) $kA->getId(), $kNow->getVersion(), $kCorrect('37.80', '1022', 'Coop Pronto, Diesel'));
check('K10 while linked, a correction of the amount or of «Haben» and a split are refused («Zuerst im Beleg «Zuordnung lösen»»); text, Soll and VAT stay correctable and the link stands',
    $kNoAmount[0] === 'bank' && str_contains($kNoAmount[1], 'Betrag und Haben kommen von der Bank') && str_contains($kNoAmount[1], 'Zuordnung lösen') && str_contains($kNoAmount[1], '04.11.2026')
    && $kNoCredit[0] === 'bank' && $kNoSplit[0] === 'bank' && $kTextOk->getText() === 'Coop Pronto, Diesel' && $kLink($kA) !== []
    && $kFresh($kA)->getAmount()->toDecimal() === '37.80', json_encode([$kNoAmount, $kNoCredit, $kNoSplit], JSON_UNESCAPED_UNICODE));

// release, delete
$kReleased = $kJournal()->releaseMovement((int) $kA->getId(), $kVersion($kA));
$kAgain    = $kRefused(fn() => $kJournal()->releaseMovement((int) $kA->getId(), $kVersion($kA)));
$kFreeA    = $kFind($kA);
check('K11 «Zuordnung lösen» (captured): the link is gone, the movement free and «zu prüfen» again, the receipt finds it anew; a second release has nothing to release',
    $kLink($kA) === [] && $kReleased->isCaptured() && ($wire()->getRepository(\Z77\Module\Financial\Entities\BankMovement::class)->statesOf([$kMove('K-0001')])[$kMove('K-0001')] ?? '') === 'review'
    && $kFreeA->kind === 'proposal' && $kAgain[0] === 'bank' && str_contains($kAgain[1], 'nichts zu lösen'), json_encode([$kLink($kA), $kFreeA->kind, $kAgain], JSON_UNESCAPED_UNICODE));
$kTake($kD, 'K-0005');
$kLinkedD = $kLink($kD) !== [];
$kJournal()->delete((int) $kD->getId(), $kVersion($kD));
check('K12 deleting a linked receipt releases its link in the same unit of work (ADR-061 decision 10) — the movement is free again',
    $kLinkedD && $kLink($kD) === [] && (int) $db->fetchOne('SELECT COUNT(*) FROM receipt WHERE id = ?', [$kD->getId()]) === 0
    && (new \Z77\Module\Financial\Bank\BankLinkService($wire()))->freeMovement($kMove('K-0005')) !== null);
$kPostedNow  = $kFresh($kPosted);
$fPosted     = $kFind($kPosted);
$kTake($kPosted, 'K-0000');
$kPostedRow  = $db->fetchAssociative('SELECT state, version, ledger_entry_ref FROM receipt WHERE id = ?', [$kPosted->getId()]);
$kNoRelease  = $kRefused(fn() => $kJournal()->releaseMovement((int) $kPosted->getId(), $kVersion($kPosted)));
check('K13 a POSTED receipt is proposed and linked WITHOUT a new posting and without any change of the receipt (decision 2); its release is refused in German — the posting would have to be taken back first',
    $kPostedNow->isPosted() && $fPosted->kind === 'proposal' && ($kLink($kPosted)['basis'] ?? '') === 'proposal' && $count('journal_entry') === $kEntriesBefore
    && ($kPostedRow['state'] ?? '') === 'posted' && (int) ($kPostedRow['version'] ?? 0) === $kPostedNow->getVersion() && ($kPostedRow['ledger_entry_ref'] ?? '') === $kPostedNow->getLedgerEntryRef()
    && $kNoRelease[0] === 'bank' && str_contains($kNoRelease[1], 'ist verbucht (Buchung ' . $kPostedNow->getLedgerEntryRef() . ')') && $kLink($kPosted) !== [], json_encode([$fPosted->kind, $kPostedRow, $kNoRelease], JSON_UNESCAPED_UNICODE));

// the screens: toolbar tool, the window «Zahlungen suchen …», the receipt window
$kHost = fn() => new class {
    use ScreenHostDouble;
    use \Z77\Module\Receipt\Ui\ReceiptJournalControllerTrait { listAction as public; editAction as public; confirmBankAction as public; releaseMovementAction as public; }
    private function receiptJournal(): ReceiptJournalService { return new ReceiptJournalService($this->em(), 'Owner'); }
    private function receiptPosting(): ReceiptJournalPostingService { return new ReceiptJournalPostingService($this->em(), 'Owner'); }
    private function receiptBankMatch(): \Z77\Module\Receipt\Services\ReceiptBankMatchService { return new \Z77\Module\Receipt\Services\ReceiptBankMatchService($this->em(), 'Owner'); }
    private function receiptPhotos(array $documentIds): array
    {
        $out = [];
        foreach ($documentIds as $id) {
            $out[$id] = ['state' => 'doc', 'id' => $id, 'name' => 'beleg-' . $id . '.jpg', 'mime' => 'image/jpeg', 'size' => '1 KB', 'isImage' => true,
                'previewUrl' => '/backend/documents/document/preview?id=' . $id, 'thumbUrl' => '/backend/documents/document/preview?id=' . $id . '&variant=s', 'canDelete' => true];
        }
        return $out;
    }
};
$useRequest([]);
$host = $kHost();
$host->listAction();
$kToolbar = $render('Backend/ReceiptJournalController/toolbar', $host->context);
$kList    = $render('Backend/ReceiptJournalController/listAction', $host->context);
check('K14 the Belegjournal: the tool «Zahlungen suchen …» in the toolbar opens the window (origin: the list region); a linked row says «Bank» beside «Bezahlt mit», an unlinked one does not',
    str_contains($kToolbar, 'data-window-open="/backend/finance/receipt-journal/confirm-bank"') && str_contains($kToolbar, 'data-bank-search') && str_contains($kToolbar, '>Zahlungen suchen …</a>')
    && str_contains($kToolbar, 'data-origin="region:') && $host->context['bankAvailable'] === true
    && isset($host->context['bankLinks'][(int) $kB->getId()], $host->context['bankLinks'][(int) $kE->getId()]) && substr_count($kList, 'data-bank-link') === count($host->context['bankLinks']),
    json_encode(array_keys($host->context['bankLinks'])));
$useRequest(['_origin' => 'region:receipt-journal-find-list'], null, true);
$host = $kHost();
$host->confirmBankAction();
$kWindow = $render('Backend/ReceiptJournalController/confirmBank', $host->context);
$kVA = $kVersion($kA);
$kVC = $kVersion($kC);
$kVG = $kVersion($kG);
check('K15 the window «Zahlungen suchen …»: mask receipt-bank, a fieldset per receipt with one radio group; the proposals TICKED in advance («Vorschlag»), «nicht zuordnen» offered; bank text escaped (foreign input); labels only; its help attached',
    str_contains($kWindow, 'data-window="receipt-bank" data-window-entity="receipt-journal:bank"') && str_contains($kWindow, '>Übernehmen<')
    && str_contains($kWindow, 'data-bank-receipt="' . $kA->getId() . '" data-bank-kind="proposal"')
    && str_contains($kWindow, 'name="take[' . $kA->getId() . ']" value="' . $kVA . ':' . $kMove('K-0001') . '" checked')
    && str_contains($kWindow, 'name="take[' . $kC->getId() . ']" value="' . $kVC . ':' . $kMove('K-0003') . '" checked')
    && str_contains($kWindow, 'id="receipt-bank-' . $kA->getId() . '-none" name="take[' . $kA->getId() . ']" value="">') && str_contains($kWindow, '>nicht zuordnen</label>')
    && str_contains($kWindow, 'COOP PRONTO BERN &lt;b&gt;') && !str_contains($kWindow, 'BERN <b>') && str_contains($kWindow, '>Vorschlag</span>')
    && !str_contains($kWindow, 'data-bank-receipt="' . $kB->getId() . '"') && !str_contains($kWindow, 'be-form__hint') && $host->help->has());
$useRequest([], ['take' => [(string) $kA->getId() => $kVA . ':' . $kMove('K-0001'), (string) $kC->getId() => $kVC . ':' . $kMove('K-0003'), (string) $kG->getId() => '', (string) $kF->getId() => $kVersion($kF) . ':' . $kMove('K-0009')],
    '_origin' => 'region:receipt-journal-find-list'], true);
$host   = $kHost();
$kTook  = $host->confirmBankAction();
$kFlash = $host->messageService->flashes[0] ?? [];
check('K16 «Übernehmen»: every ticked pair is taken in its own unit of work — two linked, «nicht zuordnen» left alone, the refused one (a cash receipt) named in the flash; the window closes and the list reloads',
    $kLink($kA) !== [] && $kLink($kC) !== [] && $kLink($kG) === [] && $kLink($kF) === [] && ($kFlash[0] ?? '') === 'info'
    && str_contains($kFlash[1] ?? '', '2 Bankzahlungen zugeordnet.') && str_contains($kFlash[1] ?? '', 'Nicht zugeordnet: Beleg ' . $kF->getId())
    && $commands($kTook) === ['close-window', 'refresh-region'], json_encode($kFlash, JSON_UNESCAPED_UNICODE));
$useRequest([], ['take' => [(string) $kG->getId() => ''], '_origin' => 'region:receipt-journal-find-list'], true);
$host = $kHost();
$kNone = $host->confirmBankAction();
check('K17 nothing ticked → nothing linked, said in one sentence', $envelope($kNone)['status'] === 'error' && str_contains($host->messageService->flashes[0][1] ?? '', 'Keine Zahlung angekreuzt') && $kLink($kG) === []);

$useRequest(['id' => (string) $kA->getId(), '_origin' => 'region:receipt-journal-find-list'], null, true);
$host = $kHost();
$host->editAction();
$kEdit = $render('Backend/ReceiptJournalController/edit', $host->context);
$useRequest(['id' => (string) $kG->getId(), '_origin' => 'region:receipt-journal-find-list'], null, true);
$host = $kHost();
$host->editAction();
$kEditFree = $render('Backend/ReceiptJournalController/edit', $host->context);
$useRequest(['id' => (string) $kF->getId(), '_origin' => 'region:receipt-journal-find-list'], null, true);
$host = $kHost();
$host->editAction();
$kEditCash = $render('Backend/ReceiptJournalController/edit', $host->context);
$useRequest(['id' => (string) $kG->getId(), '_origin' => 'window:receipt-edit'], null, true);
$host = $kHost();
$host->confirmBankAction();
$kSingle = $render('Backend/ReceiptJournalController/confirmBank', $host->context);
$kEditHelp = (string) file_get_contents($root . '/packages/module-receipt/res/view/templates/Backend/ReceiptJournalController/edit.help.tpl.php');
$kListHelp = (string) file_get_contents($root . '/packages/module-receipt/res/view/templates/Backend/ReceiptJournalController/list.help.tpl.php');
check('K18 the receipt window: linked → «Bank · date · amount» under the amount, amount and «Haben» read-only, «Zuordnung lösen» (a submit carrying the version); unlinked and bank-paid → «Zahlung suchen …» (loads into the window, one receipt); a cash receipt offers neither; both helps have the section `bank`',
    str_contains($kEdit, 'data-bank-link="' . $kMove('K-0001') . '">Bank · 04.11.2026 · ') && preg_match('/name="amount"[^>]* readonly/', $kEdit) === 1 && preg_match('/name="credit"[^>]* readonly/', $kEdit) === 1
    && str_contains($kEdit, 'formaction="/backend/finance/receipt-journal/release-movement?id=' . $kA->getId() . '"') && str_contains($kEdit, '>Zuordnung lösen</button>') && !str_contains($kEdit, 'Zahlung suchen …')
    && str_contains($kEditFree, 'href="/backend/finance/receipt-journal/confirm-bank?id=' . $kG->getId() . '" data-window-link') && !str_contains($kEditFree, 'Zuordnung lösen') && preg_match('/name="amount"[^>]* readonly/', $kEditFree) === 0
    && !str_contains($kEditCash, 'Zahlung suchen …') && !str_contains($kEditCash, 'Zuordnung lösen')
    && str_contains($kSingle, 'data-window-title="Zahlung suchen · Beleg ' . $kG->getId() . '"') && substr_count($kSingle, 'data-bank-receipt=') === 1 && str_contains($kSingle, 'value="' . $kVG . ':' . $kMove('K-0101') . '" checked')
    && str_contains($kEditHelp, 'data-help-field="bank"') && str_contains($kListHelp, 'data-help-field="bank"'));
$useRequest(['id' => (string) $kA->getId()], ['version' => (string) $kVersion($kA), '_origin' => 'region:receipt-journal-find-list'], true);
$host = $kHost();
$kUnlink = $host->releaseMovementAction();
$useRequest(['id' => (string) $kPosted->getId()], ['version' => (string) $kVersion($kPosted), '_origin' => 'region:receipt-journal-find-list'], true);
$host2 = $kHost();
$kUnlinkPosted = $host2->releaseMovementAction();
check('K19 «Zuordnung lösen» from the window: the link is gone, the window closes and the list reloads; for the posted receipt the refusal sentence, the link stays',
    $kLink($kA) === [] && $commands($kUnlink) === ['close-window', 'refresh-region'] && str_contains($host->messageService->flashes[0][1] ?? '', 'Zuordnung zur Bankbewegung gelöst')
    && $envelope($kUnlinkPosted)['status'] === 'error' && str_contains($host2->messageService->flashes[0][1] ?? '', 'ist verbucht') && $kLink($kPosted) !== []);
check('K20 the stage needs no migration: module-receipt still ships its migrations unchanged and writes `bank_link` only through financial\'s port (no SQL of its own on that table)',
    glob($packages['Receipt'] . '/res/migrations/Version*.php') === $migrations
    && !preg_match('/\bbank_link\b/', (string) preg_replace('~/\*.*?\*/|//[^\n]*~s', '', (string) file_get_contents($root . '/packages/module-receipt/src/Services/ReceiptJournalService.php') . (string) file_get_contents($root . '/packages/module-receipt/src/Services/ReceiptBankMatchService.php') . (string) file_get_contents($root . '/packages/module-receipt/src/Repositories/ReceiptRepository.php'))));

// financial's bank check (stage C4) joins a receipt's posting with its movement through receipt (`bankEntryOwners`)
$kOwnerKeys = (new \Z77\Module\Receipt\Services\ReceiptBankEntryOwner())->ownerKeys([['id' => 5, 'sourceType' => 'receipt', 'sourceRef' => '17'], ['id' => 6, 'sourceType' => 'bank', 'sourceRef' => 'x'], ['id' => 7, 'sourceType' => 'receipt', 'sourceRef' => 'abc']]);
$kCheckOf   = static function (?\Z77\Module\Financial\Bank\BankEntryOwners $owners) use ($wire): \Z77\Module\Financial\Bank\BankCheck {
    $em = $wire();
    return (new \Z77\Module\Financial\Bank\BankReconciliation($em, 'Owner', $owners))->check((new \Z77\Module\Financial\Bank\BankAccountService($em))->find('hausbank'), new \DateTimeImmutable('2026-02-01'), new \DateTimeImmutable('2026-02-28'));
};
$kPostedRef = (string) $db->fetchOne("SELECT CONCAT(y.code, '/', e.number) FROM journal_entry e JOIN fiscal_year y ON y.id = e.fiscal_year_id WHERE e.source_type = 'receipt' AND e.source_ref = ?", [(string) $kPosted->getId()]);
$kJoined    = $kCheckOf(null);                                                    // the real registry: receipt declares its answer
$kUnknown   = $kCheckOf(new \Z77\Module\Financial\Bank\BankEntryOwners([]));     // without it
check('K21 the bank check of financial joins a posted receipt with its movement through receipt: an entry of origin `receipt` / receipt id belongs to the link `receipt:{id}` (declared under `bankEntryOwners`, no read) — the POSTED, linked receipt of February (receipt date 10.02., booked by the bank 12.02.) is no «Buchung ohne Bewegung» and the month agrees; without the answer the same posting is named',
    $kOwnerKeys === [5 => 'receipt:17'] && \Z77\Core\DI::getModuleManager()->getModuleConfig('receipt')?->get('bankEntryOwners') === [\Z77\Module\Receipt\Services\ReceiptBankEntryOwner::class]
    && $kPostedRef !== '' && $kLink($kPosted) !== [] && !in_array($kPostedRef, array_column($kJoined->entries, 'ref'), true) && $kJoined->agrees() && $kJoined->business->toDecimal() === '-88.00'
    && in_array($kPostedRef, array_column($kUnknown->entries, 'ref'), true) && !$kUnknown->agrees(),
    json_encode([$kOwnerKeys, $kPostedRef, array_column($kJoined->entries, 'ref'), $kJoined->difference()->toDecimal(), $kJoined->business->toDecimal()]));

// ── VS. A settled VAT period (VAT return stage S2 slice 3, ADR-042 addendum 2026-11-24 point 3; VS1 since stage S5) ──
// A live `vat_return` row is inserted for the 3rd quarter of 2026, where no receipt of the sections above waits. Since stage
// S5 (ADR-041 addendum 2026-11-25, point 9 — owner S56-8, O-1) a receipt with an input code dated there is no longer
// blocked: within the calendar year its input tax is caught up on the first day of the running period (posted in NH).
echo "VS. A settled VAT period: the run catches up the input tax of a receipt dated in it (within the year); without VAT it posts\n";
$vsPlain  = (new ReceiptCaptureService($wire()))->capture('50.00', jpeg(), 'vs1.jpg', 'Peter', '2026-08-05', 'Parkhaus August', 'parken', 'kasse');   // «ohne MWST»
$vsTaxed  = (new ReceiptCaptureService($wire()))->capture('108.10', jpeg(), 'vs2.jpg', 'Peter', '2026-08-12', 'Tanken August', 'tanken', 'kasse');   // VI
$db->insert('vat_return', [
    'period_from' => '2026-07-01', 'period_to' => '2026-09-30', 'revision' => 1, 'state' => 'posted', 'live' => 1,
    'rhythm' => 'quarter', 'method' => 'effective', 'consideration' => 'agreed', 'country' => 'CH', 'form_edition' => 'harness',
    'mapping_hash' => str_repeat('a', 64), 'mapping_snapshot' => '[]', 'currency' => 'CHF', 'payable' => '0.00', 'posted_tax' => '0.00',
    'rounding_difference' => '0.00', 'posted_by' => 'harness', 'posted_at' => '2026-10-10 10:00:00', 'figures_fingerprint' => str_repeat('b', 64),
    'voucher_path' => 'data/archive/financial/vat-return/harness.pdf', 'voucher_sha256' => str_repeat('c', 64), 'voucher_name' => 'harness.pdf',
]);
$vsReturn   = (int) $db->lastInsertId();
$vsName     = \Z77\Module\Receipt\Services\ReceiptPostingBuilder::name($vsTaxed);
$vsCut      = new \DateTimeImmutable('2026-08-31');
// «Abrechnung ab» 1.7.2026 — the running period is the 4th quarter (the day after the live return); cleared after VS1.
$db->executeStatement("UPDATE mandator SET vat_settlement_from = '2026-07-01'");
$vsRun      = (new ReceiptJournalPostingService($wire(), 'Owner'))->preview($vsCut);
$db->executeStatement('UPDATE mandator SET vat_settlement_from = NULL');
check('VS1 (flipped with stage S5) the run up to 31.08.2026 (settled 3rd quarter, «Abrechnung ab» 1.7.2026): the receipt WITH VAT is no longer blocked — within the calendar year its input tax is caught up: postable, three entries (the receipt without VAT, the expense, the tax entry), the window\'s grey line «Beleg <id> · Tanken August: 3. Quartal 2026 ist abgerechnet — Aufwand am 12.08.2026 ohne MWST, Vorsteuer 8.10 am 01.10.2026 nachgeholt.»; the sentence «das Belegdatum in die laufende Periode legen» is gone',
    array_column($vsRun['seen'], 'id') === [$vsPlain->getId(), $vsTaxed->getId()] && $vsRun['postable'] && $vsRun['blocked'] === [] && $vsRun['entries'] === 3
    && array_column($vsRun['caughtUp'], 'line') === ['Beleg ' . $vsTaxed->getId() . ' · Tanken August: 3. Quartal 2026 ist abgerechnet — Aufwand am 12.08.2026 ohne MWST, Vorsteuer 8.10 am 01.10.2026 nachgeholt.']
    && !str_contains((string) file_get_contents($root . '/packages/module-receipt/src/Services/ReceiptJournalPostingService.php'), 'das Belegdatum in die laufende Periode legen\''),
    json_encode([$vsRun['blocked'], $vsRun['caughtUp']], JSON_UNESCAPED_UNICODE));
$vsPlainRun = (new ReceiptJournalPostingService($wire(), 'Owner'))->preview(new \DateTimeImmutable('2026-08-05'));
(new ReceiptJournalPostingService($wire(), 'Owner'))->post(new \DateTimeImmutable('2026-08-05'), $vsPlainRun['seen']);
$db->executeStatement('DELETE FROM vat_return WHERE id = ?', [$vsReturn]);
$vsAfter = (new ReceiptJournalPostingService($wire(), 'Owner'))->preview($vsCut);
check('VS2 a receipt WITHOUT VAT dated in the settled quarter posts (the freeze holds tax lines only); the return gone (lifted), the receipt with VAT is postable again',
    array_column($vsPlainRun['seen'], 'id') === [$vsPlain->getId()] && $vsPlainRun['postable'] && $db->fetchOne('SELECT state FROM receipt WHERE id = ?', [$vsPlain->getId()]) === 'posted'
    && array_column($vsAfter['seen'], 'id') === [$vsTaxed->getId()] && $vsAfter['postable'] && $vsAfter['blocked'] === [],
    json_encode([$vsPlainRun['blocked'], $vsAfter['blocked']], JSON_UNESCAPED_UNICODE));

// «Abrechnung ab» (stage S2 slice 4a): the liable mandator names 1.9.2026 — the receipt with VAT of 12.8. lies before
// it: blocked in the preview, refused by the ledger, financial's sentence naming the day + «beim Beleg «ohne MWST» wählen».
$db->executeStatement("UPDATE mandator SET vat_settlement_from = '2026-09-01'");
$vsStartSentence = 'vor dem 01.09.2026 wird in z77 keine MWST abgerechnet — eine Buchung mit MWST-Code geht dort nicht; beim Beleg «ohne MWST» wählen';
$vsStartRun      = (new ReceiptJournalPostingService($wire(), 'Owner'))->preview($vsCut);
$vsEntries       = $count('journal_entry');
$vsStartRefused  = caught(fn() => (new ReceiptJournalPostingService($wire(), 'Owner'))->post($vsCut, $vsStartRun['seen']), ReceiptRefusedException::class);
$db->executeStatement('UPDATE mandator SET vat_settlement_from = NULL');
check('VS3 before «Abrechnung ab» (1.9.2026): the receipt with VAT of 12.8. is blocked in the preview — financial\'s sentence naming the day + «beim Beleg «ohne MWST» wählen»; posted anyway, the ledger refuses (LEDGER) naming the receipt — nothing posted; without the day it is postable again',
    !$vsStartRun['postable'] && $vsStartRun['blocked'] === [['id' => $vsTaxed->getId(), 'reason' => $vsName . ': ' . $vsStartSentence . '.']]
    && $vsStartRefused?->reason === ReceiptRefusedException::LEDGER && $vsStartRefused->getMessage() === $vsName . ': ' . $vsStartSentence . ' — nichts wurde verbucht.'
    && $count('journal_entry') === $vsEntries && $db->fetchOne('SELECT state FROM receipt WHERE id = ?', [$vsTaxed->getId()]) === 'captured'
    && (new ReceiptJournalPostingService($wire(), 'Owner'))->preview($vsCut)['postable'],
    json_encode([$vsStartRun['blocked'], $vsStartRefused?->getMessage()], JSON_UNESCAPED_UNICODE));

// ── PK. the VAT select as one building block, the VAT accounts not offered and not taken (VAT return stage S4 / S5, package W1-F) ──
// Board S5-1, part 2 (the option groups, the value `VM:nur-steuer`, part 6 the refusals); board S4-4, part 3 (receipts,
// templates, payment methods without the VAT accounts from «Abrechnung ab» on; a template naming 1170 loads the field empty);
// ADR-042 addendum 2 of 2026-11-25, point 7. «Abrechnung ab» is set by SQL for this block only and cleared at its end.
echo "PK. The VAT select (groups, the one parser), the VAT accounts not offered and refused in receipts, templates and payment methods (database)\n";
$pkWasLiable = (bool) $db->fetchOne('SELECT liable_to_vat FROM mandator');
$db->executeStatement('UPDATE mandator SET liable_to_vat = 1, vat_settlement_from = NULL');
$em          = $wire();
$pkChoices   = new \Z77\Module\Receipt\Ui\ReceiptChoices($em);
$pkFields    = new \Z77\Module\Receipt\Services\ReceiptFields($em);
$pkGroups    = $pkChoices->taxChoices();
$pkValues    = static fn(array $groups): array => array_merge(...array_map(static fn(array $g) => array_column($g['options'], 'value'), $groups));
$pkGroupOf   = static fn(array $groups, string $name): array => array_column(array_values(array_filter($groups, static fn(array $g) => $g['group'] === $name))[0]['options'] ?? [], 'label', 'value');
check('PK1 `ReceiptChoices::taxChoices()` — the ONE VAT select of receipt, template and creditor line, in the board\'s order: «ohne MWST» (no group, value «-»), «Vorsteuer» (VM, VI), «Nur Steuer (Einfuhrsteuer, nachgeholte Vorsteuer)» (one «VM — nur Steuer» per input code, value `VM:nur-steuer`), «Umsatzsteuer» (UN, UR, US, UE, UA, UL); without the opt-in never a reverse-charge code (the receipt and template windows opt in — RP, RC) nor VE / VK / VN; a mandator not liable → «ohne MWST» only',
    array_column($pkGroups, 'group') === ['', 'Vorsteuer', 'Nur Steuer (Einfuhrsteuer, nachgeholte Vorsteuer)', 'Umsatzsteuer']
    && $pkGroups[0]['options'] === [['value' => '-', 'label' => 'ohne MWST']]
    && array_keys($pkGroupOf($pkGroups, 'Vorsteuer')) === ['VI', 'VM']
    && $pkGroupOf($pkGroups, 'Nur Steuer (Einfuhrsteuer, nachgeholte Vorsteuer)') === ['VI:nur-steuer' => 'VI — nur Steuer', 'VM:nur-steuer' => 'VM — nur Steuer']
    && array_diff(['UN', 'UR', 'US', 'UE', 'UA'], array_keys($pkGroupOf($pkGroups, 'Umsatzsteuer'))) === []
    && array_intersect($pkValues($pkGroups), ['BM', 'BI', 'BM2', 'BI2', 'VE', 'VK', 'VN']) === []
    && str_starts_with($pkGroupOf($pkGroups, 'Vorsteuer')['VM'], 'VM — ')
    && $pkChoices->taxChoices([], false) === [['group' => '', 'options' => [['value' => '-', 'label' => 'ohne MWST']]]],
    json_encode($pkGroups, JSON_UNESCAPED_UNICODE));

$pkParse = static function (string $value, bool $liable = true) use ($pkFields): array {
    $errors = [];
    $choice = $pkFields->vatChoice($value, 'tax_code', $errors, $liable);
    return [$choice, $errors['tax_code'] ?? ''];
};
check('PK2 `ReceiptFields::vatChoice()` — the ONE parser of the select\'s value: «» → not decided, «-» → «ohne MWST», «VM» → the code, «VM:nur-steuer» → «nur Steuer» with VM; refused under the field: «UN:nur-steuer» («Nur Steuer» geht nur mit einem Vorsteuer-Code (VM, VI).), a reverse-charge code, a correction code (also as «nur Steuer»), a code for a mandator not liable («Die Firma ist nicht MWST-pflichtig — «ohne MWST» wählen.»), a forged value; `vatToken()` writes each value back',
    $pkParse('') === [null, '']
    && $pkParse('-') === [['code' => null, 'withoutVat' => true, 'taxOnly' => false, 'reverseCharge' => false], '']
    && $pkParse('VM') === [['code' => 'VM', 'withoutVat' => false, 'taxOnly' => false, 'reverseCharge' => false], '']
    && $pkParse(' vi:nur-steuer ') === [['code' => 'VI', 'withoutVat' => false, 'taxOnly' => true, 'reverseCharge' => false], '']
    && $pkParse('UN:nur-steuer') === [null, '«Nur Steuer» geht nur mit einem Vorsteuer-Code (VM, VI).']
    && $pkParse('BM') === [null, 'Bezugsteuer (BM) geht auf beide Seiten — als Sammelbuchung im Journal erfassen, nicht als Beleg.']
    && $pkParse('VK') === [null, 'MWST-Code VK ist eine Vorsteuerkorrektur — nur als Sammelbuchung im Journal.']
    && $pkParse('VE:nur-steuer') === [null, 'MWST-Code VE ist eine Vorsteuerkorrektur — nur als Sammelbuchung im Journal.']
    && $pkParse('VM', false) === [null, 'Die Firma ist nicht MWST-pflichtig — «ohne MWST» wählen.'] && $pkParse('-', false)[1] === ''
    && $pkParse(':nur-steuer') === [null, 'MWST-Code wählen.'] && $pkParse('VM:steuer')[1] === 'MWST-Code VM:STEUER gibt es nicht.'
    && \Z77\Module\Receipt\Services\ReceiptFields::vatToken('VM', false, true) === 'VM:nur-steuer' && \Z77\Module\Receipt\Services\ReceiptFields::vatToken(null, true) === '-'
    && \Z77\Module\Receipt\Services\ReceiptFields::vatToken('UN', false) === 'UN' && \Z77\Module\Receipt\Services\ReceiptFields::vatToken(null, false) === ''
    && \Z77\Module\Receipt\Ui\ReceiptChoices::WITHOUT_VAT === '-',
    json_encode([$pkParse('UN:nur-steuer'), $pkParse('VK'), $pkParse('VM:steuer'), $pkParse(':nur-steuer')], JSON_UNESCAPED_UNICODE));

// The VAT accounts: before «Abrechnung ab» everything as before; from it on (here 1.1.2026, so «today» lies after it) neither offered nor taken.
$pkVat      = ['1170', '1171', '2200'];
$pkOffered  = static fn(array $accounts): array => array_values(array_intersect($pkVat, array_map(static fn($a) => $a->getNumber(), $accounts)));
$pkBefore   = $pkOffered((new \Z77\Module\Receipt\Ui\ReceiptChoices($wire()))->accounts());
$pkSentence = 'Konto 1170 ist ein MWST-Konto — die Steuer schreibt z77 aus dem MWST-Code. Ein anderes Konto wählen und den MWST-Code setzen.';
$db->executeStatement("UPDATE mandator SET vat_settlement_from = '2026-01-01'");
$em         = $wire();
$pkChoices  = new \Z77\Module\Receipt\Ui\ReceiptChoices($em);
$pkFields   = new \Z77\Module\Receipt\Services\ReceiptFields($em);
$pkErrors   = [];
$pkTaken    = $pkFields->account('1170 Vorsteuer', 'debit', $pkErrors);
$pkEarly    = [];
$pkOld      = $pkFields->account('1170', 'debit', $pkEarly, new \DateTimeImmutable('2025-12-31'));
check('PK3 the pickers (receipt window, template, payment method, creditor profile and invoice — `ReceiptChoices::accounts()`): 2200 / 1170 / 1171 offered while «Abrechnung ab» is not set; from it on not — the day decides (a date before it offers them); `ReceiptFields::account()` refuses one with ONE sentence under the field («Konto 1170 ist ein MWST-Konto — die Steuer schreibt z77 aus dem MWST-Code. Ein anderes Konto wählen und den MWST-Code setzen.»), takes it for a date before the day; `offeredAccount()` loads a stored 1170 empty and keeps any other value',
    $pkBefore === $pkVat && $pkOffered($pkChoices->accounts()) === [] && $pkOffered($pkChoices->accounts(new \DateTimeImmutable('2025-12-31'))) === $pkVat
    && $pkTaken === null && $pkErrors === ['debit' => $pkSentence] && $pkOld === '1170' && $pkEarly === []
    && $pkChoices->offeredAccount('1170') === null && $pkChoices->offeredAccount('6500') === '6500' && $pkChoices->offeredAccount(null) === null
    && in_array('2201', array_map(static fn($a) => $a->getNumber(), $pkChoices->accounts()), true),
    json_encode([$pkBefore, $pkErrors], JSON_UNESCAPED_UNICODE));

// The section's own helpers ($refused / $t / $p of M are reused as names further down).
$pkRefused = static function (callable $fn): array {
    $e = caught($fn, InvalidMasterDataException::class);
    return $e instanceof InvalidMasterDataException ? $e->validator->getFieldErrors() : ['none' => 'saved'];
};
$pkTpl     = $pkRefused(fn() => (new ReceiptTemplateService($wire()))->save(new ReceiptTemplate(['code' => 'pkvst', 'label' => 'PK', 'position' => 10, 'debit_account' => '1170', 'tax_code' => 'VM'])));
$pkTplVk   = $pkRefused(fn() => (new ReceiptTemplateService($wire()))->save(new ReceiptTemplate(['code' => 'pkvk', 'label' => 'PK', 'position' => 10, 'debit_account' => '6500', 'tax_code' => 'VK'])));
$pkPm      = $pkRefused(fn() => (new PaymentMethodService($wire()))->save(new PaymentMethod(['code' => 'pkpm', 'label' => 'PK', 'position' => 10, 'credit_account' => '2200'])));
$pkReceipt = (new ReceiptCaptureService($wire()))->capture('20.00', jpeg(), 'pk.jpg', 'Peter', '2026-11-10', 'Vorsteuer PK');
$pkFix     = caught(fn() => (new ReceiptJournalService($wire(), 'Owner'))->update((int) $pkReceipt->getId(), $pkReceipt->getVersion(), new ReceiptCorrection('2026-11-10', '20.00', 'Vorsteuer PK', '1170', '1000', 'VM')), InvalidReceiptException::class);
check('PK4 the server refuses as well (Rule 7) — every writer goes through `ReceiptFields`: a template naming 1170, a payment method naming 2200, a receipt corrected to Soll 1170 — each with the sentence under its field, nothing saved; a template with VK refused (the corrections are the Sammelbuchung\'s)',
    ($pkTpl['debit_account'] ?? '') === $pkSentence && ($pkPm['credit_account'] ?? '') === str_replace('1170', '2200', $pkSentence)
    && ($pkTplVk['tax_code'] ?? '') === 'MWST-Code VK ist eine Vorsteuerkorrektur — nur als Sammelbuchung im Journal.'
    && $pkFix instanceof InvalidReceiptException && ($pkFix->errors['debit'] ?? '') === $pkSentence
    && (new ReceiptTemplateService($wire()))->find('pkvst') === null && (new PaymentMethodService($wire()))->find('pkpm') === null
    && $db->fetchOne('SELECT debit_account FROM receipt WHERE id = ?', [$pkReceipt->getId()]) === null,
    json_encode([$pkTpl, $pkPm, $pkTplVk, $pkFix?->errors], JSON_UNESCAPED_UNICODE));
$db->executeStatement('UPDATE mandator SET liable_to_vat = ?, vat_settlement_from = NULL', [$pkWasLiable ? 1 : 0]);

// ── RP. the reverse-charge group of the one VAT select — the picker contract (VAT return stage S6, package W3-C0) ──
// Owner S56-11 (BM / BI / BM2 / BI2). OPT-IN, default off: no screen passes it yet, so the saves of receipt and template
// still refuse a reverse-charge code (RP3 — W3-C / W3-B lift that and replace RP3). The date rule is `ReverseChargeTiming`'s.
echo "RP. The VAT select's group «Bezugsteuer» and the parser's reverse-charge opt-in (database)\n";
$db->executeStatement('UPDATE mandator SET liable_to_vat = 1, vat_settlement_from = NULL');
$em        = $wire();
$rpChoices = new \Z77\Module\Receipt\Ui\ReceiptChoices($em);
$rpFields  = new \Z77\Module\Receipt\Services\ReceiptFields($em);
$rpGroups  = $rpChoices->taxChoices([], true, reverseCharge: true);
$rpRc      = $pkGroupOf($rpGroups, \Z77\Module\Receipt\Ui\ReceiptChoices::GROUP_REVERSE_CHARGE);
check('RP1 `taxChoices(…, reverseCharge: true)` adds the group «Bezugsteuer» after «Nur Steuer (…)» and before «Umsatzsteuer»: BI, BI2, BM, BM2 — value the plain code, label «BM — …», never as «nur Steuer»; every other group exactly as without the opt-in; the default (off) offers no reverse-charge code; a mandator not liable gets «ohne MWST» only, opt-in or not; `taxCodes(…, true)` names the four codes, `taxCodes()` none',
    array_column($rpGroups, 'group') === ['', 'Vorsteuer', \Z77\Module\Receipt\Ui\ReceiptChoices::GROUP_TAX_ONLY, 'Bezugsteuer', 'Umsatzsteuer']
    && array_keys($rpRc) === ['BI', 'BI2', 'BM', 'BM2'] && str_starts_with($rpRc['BM'] ?? '', 'BM — ')
    && array_values(array_filter($rpGroups, static fn(array $g) => $g['group'] !== 'Bezugsteuer')) === $rpChoices->taxChoices()
    && array_intersect($pkValues($rpChoices->taxChoices()), ['BM', 'BI', 'BM2', 'BI2']) === []
    && array_filter($pkValues($rpGroups), static fn(string $v) => str_starts_with($v, 'B') && str_contains($v, ':')) === []
    && $rpChoices->taxChoices([], false, reverseCharge: true) === [['group' => '', 'options' => [['value' => '-', 'label' => 'ohne MWST']]]]
    && array_values(array_intersect(array_map(static fn($c) => $c->getCode(), $rpChoices->taxCodes([], true)), ['BM', 'BI', 'BM2', 'BI2'])) === ['BI', 'BI2', 'BM', 'BM2']
    && array_intersect(array_map(static fn($c) => $c->getCode(), $rpChoices->taxCodes()), ['BM', 'BI', 'BM2', 'BI2']) === [],
    json_encode($rpGroups, JSON_UNESCAPED_UNICODE));

$rpParse = static function (string $value, bool $rc, bool $liable = true) use ($rpFields): array {
    $errors = [];
    $choice = $rpFields->vatChoice($value, 'tax_code', $errors, $liable, $rc);
    return [$choice, $errors['tax_code'] ?? ''];
};
$rpRcSentence = 'Bezugsteuer (BM) geht auf beide Seiten — als Sammelbuchung im Journal erfassen, nicht als Beleg.';
$rpTaxErrors  = [];
check('RP2 `vatChoice(…, reverseCharge: true)` takes «BM» / « bi2 » and answers `reverseCharge: true` (for `GrossEntryBuilder::build(…, reverseCharge: true)`); every other answer `reverseCharge: false` («-», «VM», «VM:nur-steuer»); refused with the opt-in: «BM:nur-steuer» (input codes only), «BM» for a mandator not liable, «VK» (correction); WITHOUT the opt-in «BM» is refused with the unchanged sentence (also `taxCode()`); `vatToken()` writes a reverse-charge choice back as its plain code',
    $rpParse('BM', true) === [['code' => 'BM', 'withoutVat' => false, 'taxOnly' => false, 'reverseCharge' => true], '']
    && $rpParse(' bi2 ', true) === [['code' => 'BI2', 'withoutVat' => false, 'taxOnly' => false, 'reverseCharge' => true], '']
    && $rpParse('VM', true) === [['code' => 'VM', 'withoutVat' => false, 'taxOnly' => false, 'reverseCharge' => false], '']
    && $rpParse('VM:nur-steuer', true) === [['code' => 'VM', 'withoutVat' => false, 'taxOnly' => true, 'reverseCharge' => false], '']
    && $rpParse('-', true) === [['code' => null, 'withoutVat' => true, 'taxOnly' => false, 'reverseCharge' => false], '']
    && $rpParse('BM:nur-steuer', true) === [null, '«Nur Steuer» geht nur mit einem Vorsteuer-Code (VM, VI).']
    && $rpParse('BM', true, false) === [null, 'Die Firma ist nicht MWST-pflichtig — «ohne MWST» wählen.']
    && $rpParse('VK', true) === [null, 'MWST-Code VK ist eine Vorsteuerkorrektur — nur als Sammelbuchung im Journal.']
    && $rpParse('BM', false) === [null, $rpRcSentence]
    && $rpFields->taxCode('BM', 'tax_code', $rpTaxErrors) === null && $rpTaxErrors === ['tax_code' => $rpRcSentence]
    && \Z77\Module\Receipt\Services\ReceiptFields::vatToken('BM', false) === 'BM'
    && \Z77\Module\Receipt\Services\ReceiptFields::vatTokenParts('BM') === ['code' => 'BM', 'withoutVat' => false, 'taxOnly' => false],
    json_encode([$rpParse('BM', true), $rpParse('BM', false), $rpParse('BM:nur-steuer', true)], JSON_UNESCAPED_UNICODE));

// RP3 (replaced by W3-C, stage S6): the receipt window and the template window opt in — their saves take a reverse-charge
// code, their selects offer the group «Bezugsteuer» (board S6-2, part 3).
$rpTpl     = $pkRefused(fn() => (new ReceiptTemplateService($wire()))->save(new ReceiptTemplate(['code' => 'rpbi', 'label' => 'Cloud-Abo', 'position' => 90, 'debit_account' => '6500', 'tax_code' => 'BI'])));
$rpReceipt = (new ReceiptCaptureService($wire()))->capture('20.00', jpeg(), 'rp.jpg', 'Peter', '2026-11-10', 'Bezugsteuer RP');
$rpFix     = caught(fn() => (new ReceiptJournalService($wire(), 'Owner'))->update((int) $rpReceipt->getId(), $rpReceipt->getVersion(), new ReceiptCorrection('2026-11-10', '20.00', 'Bezugsteuer RP', '6500', '1000', 'BM')), \Throwable::class);
$rpRow     = $db->fetchAssociative('SELECT tax_code, without_vat, line_kind, debit_account FROM receipt WHERE id = ?', [$rpReceipt->getId()]);
$useRequest(['id' => (string) $rpReceipt->getId(), '_origin' => 'region:receipt-journal-find-list'], null, true);
$host      = $journalHost();
$host->editAction();
$rpWin     = $render('Backend/ReceiptJournalController/edit', $host->context);
$rpTplRow  = (new ReceiptTemplateService($wire()))->find('rpbi');
$useRequest(['id' => (string) $rpTplRow?->getId(), '_origin' => 'region:receipt-template-list'], null, true);
$host      = $templateHost();
$host->editAction();
$rpTplWin  = $render('Backend/ReceiptTemplateController/edit', $host->context);
$rpTplBad  = $pkRefused(fn() => (new ReceiptTemplateService($wire()))->save(new ReceiptTemplate(['code' => 'rpbad', 'label' => 'RP', 'position' => 90, 'debit_account' => '', 'tax_code' => 'BM'])));
check('RP3 (lifted by W3-C) the receipt and template saves opt in: a template «Cloud-Abo» with BI saved (Soll 6500 required as for every standard template — without one refused under «Soll»); a receipt corrected to BM saved (standard, Soll 6500); both windows offer the group «Bezugsteuer» with the code selected; the receipt window shows «Basis 20.00 · Bezugsteuer 8.1 % = 1.62» under the select (read off the posting\'s lines)',
    $rpTpl === ['none' => 'saved'] && $rpTplRow?->getTaxCode() === 'BI' && $rpTplRow->getDebitAccount() === '6500' && !$rpTplRow->isTaxOnly()
    && isset($rpTplBad['debit_account']) && !isset($rpTplBad['tax_code'])
    && $rpFix === null && $rpRow == ['tax_code' => 'BM', 'without_vat' => 0, 'line_kind' => 'standard', 'debit_account' => '6500']
    && str_contains($rpWin, '<optgroup label="Bezugsteuer">') && str_contains($rpWin, '<option value="BM" selected>')
    && str_contains($rpWin, '<small class="be-form__resolved" data-reverse-charge-tax>Basis 20.00 · Bezugsteuer 8.1 % = 1.62</small>')
    && str_contains($rpTplWin, '<optgroup label="Bezugsteuer">') && str_contains($rpTplWin, '<option value="BI" selected>'),
    json_encode([$rpTpl, $rpTplBad, $rpFix?->getMessage(), $rpRow, preg_match('/data-reverse-charge-tax>[^<]*/', $rpWin, $rpM) ? $rpM[0] : 'no line'], JSON_UNESCAPED_UNICODE));
(new ReceiptJournalService($wire(), 'Owner'))->delete((int) $rpReceipt->getId(), $versionOf((int) $rpReceipt->getId()));
$db->executeStatement('UPDATE mandator SET liable_to_vat = ?, vat_settlement_from = NULL', [$pkWasLiable ? 1 : 0]);

// ── TX. «nur Steuer» — the tax-only receipt and template (VAT return stage S5, package W2-D) ──
// Board S5-1 (as drawn); owner S56-1 … S56-3; ADR-041 addendum 2026-11-25, point 6. No «Abrechnung ab» here (VL has the
// lock). The journal is emptied first (SQL): the runs below are exactly this section's receipts.
echo "TX. «nur Steuer»: template, receipt window, correction, split, fill, posting, refusals, liability (database)\n";
$db->executeStatement('UPDATE mandator SET liable_to_vat = 1, vat_settlement_from = NULL');
$db->executeStatement("DELETE FROM receipt WHERE state = 'captured'");
$htmlCommands = static fn(\Z77\Core\Http\Response\HtmlResponse $r): array => array_column((fn() => $this->buildEnvelopeFields())->call($r)['commands'] ?? [], 'src', 'action');
$txSave       = static fn(array $data) => (new ReceiptTemplateService($wire()))->save(new ReceiptTemplate($data + ['label' => 'Zoll', 'position' => 70]));
$txSave(['code' => 'zoll', 'label' => 'Zoll / Einfuhrsteuer', 'icon' => 'receipt', 'debit_account' => '6500', 'tax_code' => 'VM', 'tax_only' => true]);
$txStored  = (new ReceiptTemplateService($wire()))->find('zoll');
$txFileRow = array_values(array_filter((array) json_decode((string) file_get_contents($base . '/data/framework/receipt/receipt_templates.json'), true), static fn($r) => is_array($r) && ($r['code'] ?? '') === 'zoll'))[0] ?? [];
$txBadUn   = $pkRefused(fn() => $txSave(['code' => 'zollun', 'tax_code' => 'UN', 'tax_only' => true]));
$txBadNone = $pkRefused(fn() => $txSave(['code' => 'zollnone', 'tax_code' => '', 'tax_only' => true]));
check('TX1 a «nur Steuer» template (key `tax_only`): saved WITHOUT Soll — a typed 6500 is cleared by the service (S56-2), no Soll required; «nur Steuer» with UN refused («Nur Steuer» geht nur mit einem Vorsteuer-Code (VM, VI).), without a code refused («Nur Steuer» braucht einen Vorsteuer-Code (VM, VI).)',
    $txStored?->isTaxOnly() === true && $txStored->getDebitAccount() === '' && $txStored->getTaxCode() === 'VM' && ($txFileRow['tax_only'] ?? null) === true && ($txFileRow['debit_account'] ?? null) === ''
    && $txBadUn === ['tax_code' => '«Nur Steuer» geht nur mit einem Vorsteuer-Code (VM, VI).'] && $txBadNone === ['tax_code' => '«Nur Steuer» braucht einen Vorsteuer-Code (VM, VI).']
    && (new ReceiptTemplateService($wire()))->find('zollun') === null,
    json_encode([$txFileRow, $txBadUn, $txBadNone], JSON_UNESCAPED_UNICODE));

$txReceipt = (new ReceiptCaptureService($wire()))->capture('81.00', jpeg(), 'zoll.jpg', 'Peter', '2026-10-05', 'Einfuhrsteuer Sendung 4711', 'zoll', 'karte');
check('TX2 captured with the template: the receipt is tax-only (`line_kind` tax-only), carries VM, NO Soll — and is complete without it (`missing()` asks no Soll)',
    $txReceipt->isTaxOnly() && $txReceipt->getDebitAccount() === null && $txReceipt->getTaxCode() === 'VM' && $txReceipt->isComplete()
    && $db->fetchOne('SELECT line_kind FROM receipt WHERE id = ?', [$txReceipt->getId()]) === 'tax-only');

$useRequest(['id' => (string) $txReceipt->getId(), '_origin' => 'region:receipt-journal-find-list'], null, true);
$host   = $journalHost();
$txResp = $host->editAction();
$txHtml = $render('Backend/ReceiptJournalController/edit', $host->context);
check('TX3 the receipt window (board S5-1, parts 1 and 2): the shared select in groups — «VM — nur Steuer» selected; «Soll» read-only showing 1170 with «automatisch», the hidden `debit_kept` marked; the select asks `tax-fill` (core.js «fill», RECEIPT-TAXONLY-LOCK-001 — no script of its own: no `load-script`); the label «Betrag» (S56-3, no «inkl. MWST»)',
    str_contains($txHtml, '<optgroup label="Nur Steuer (Einfuhrsteuer, nachgeholte Vorsteuer)">') && str_contains($txHtml, '<optgroup label="Vorsteuer">')
    && str_contains($txHtml, '<option value="VM:nur-steuer" selected>VM — nur Steuer</option>')
    && preg_match('/id="receipt-debit"[^>]*value="1170"[^>]*data-fill-key="debit" readonly/', $txHtml) === 1 && str_contains($txHtml, 'data-fill-key="debit_note">automatisch</output>')
    && str_contains($txHtml, '<input type="hidden" name="debit_kept" value="=" data-fill-key="debit_kept">')
    && str_contains($txHtml, 'data-fill-url="/backend/finance/receipt-journal/tax-fill" data-fill-with="debit debit_kept"') && str_contains($txHtml, 'data-fill-with="date debit_kept"')
    && str_contains($txHtml, '<label for="receipt-amount">Betrag</label>') && !str_contains($txHtml, 'inkl. MWST') && !str_contains($txHtml, 'data-tax-only')
    && $htmlCommands($txResp) === [],
    json_encode($htmlCommands($txResp)));

$txPost = function (Receipt $r, array $post) use ($useRequest, $journalHost, $versionOf) {
    $useRequest(['id' => (string) $r->getId()], $post + ['version' => (string) $versionOf((int) $r->getId()), 'date' => $r->getReceiptDate()->format('Y-m-d'), 'amount' => $r->getAmount()->toDecimal(),
        'text' => $r->getText(), 'credit' => (string) $r->getCreditAccount(), '_origin' => 'region:receipt-journal-find-list'], true);
    $host = $journalHost();
    $host->editAction();
    return $host;
};
$txStd   = $txPost($txReceipt, ['debit' => '4200', 'tax_code' => 'VM']);
$txStdRow = $db->fetchAssociative('SELECT debit_account, line_kind, tax_code FROM receipt WHERE id = ?', [$txReceipt->getId()]);
$txBack  = $txPost($txReceipt, ['debit' => '6500', 'tax_code' => 'VM:nur-steuer']);
$txRow   = $db->fetchAssociative('SELECT debit_account, line_kind, tax_code, without_vat FROM receipt WHERE id = ?', [$txReceipt->getId()]);
$txUn    = $txPost($txReceipt, ['debit' => '', 'tax_code' => 'UN:nur-steuer']);
check('TX4 the correction through the window: «VM» = standard with its Soll; back to «VM — nur Steuer» with a typed Soll 6500 — saved tax-only, the Soll CLEARED by the server (S56-2); «UN — nur Steuer» refused under the field, nothing written',
    ($txStd->context['errors'] ?? []) === [] && $txStdRow == ['debit_account' => '4200', 'line_kind' => 'standard', 'tax_code' => 'VM']
    && ($txBack->context['errors'] ?? []) === [] && $txRow == ['debit_account' => null, 'line_kind' => 'tax-only', 'tax_code' => 'VM', 'without_vat' => 0]
    && ($txUn->context['errors'] ?? []) === ['tax_code' => '«Nur Steuer» geht nur mit einem Vorsteuer-Code (VM, VI).']
    && $db->fetchOne('SELECT line_kind FROM receipt WHERE id = ?', [$txReceipt->getId()]) === 'tax-only',
    json_encode([$txStd->context['errors'] ?? null, $txStdRow, $txRow, $txUn->context['errors'] ?? null], JSON_UNESCAPED_UNICODE));
// RECEIPT-TAXONLY-LOCK-001: the lock of «Soll» is core.js «fill» (as module-creditor's `tax-fill`), the server answers it.
$fillData = function (string $action, array $get, bool $template = false) use ($useRequest, $journalHost, $templateHost, $envelope): array {
    $useRequest($get, null, true);
    return $envelope(($template ? $templateHost() : $journalHost())->$action())['data'] ?? ['none'];
};
$tx5Name = (new \Z77\Module\Receipt\Ui\ReceiptChoices($wire()))->accountName('6500');
$tx5Tpl  = $fillData('templateFillAction', ['value' => 'zoll', 'debit_kept' => '']);
$tx5Lock = $fillData('taxFillAction', ['value' => 'VM:nur-steuer', 'debit' => '6500', 'debit_kept' => '']);
$tx5Swap = $fillData('taxFillAction', ['value' => 'VI:nur-steuer', 'debit' => '1170', 'debit_kept' => '=6500']);
$tx5Free = $fillData('taxFillAction', ['value' => 'VM', 'debit' => '1171', 'debit_kept' => '=6500']);
$tx5None = $fillData('taxFillAction', ['value' => 'VI', 'debit' => '4200', 'debit_kept' => '']);
$tx5Win  = $fillData('taxFillAction', ['value' => 'VM:nur-steuer', 'debit_account' => '6500', 'debit_kept' => ''], true);
check('TX5 «Vorlage» fills a «nur Steuer» template as the token `VM:nur-steuer` and LOCKS Soll on 1170 «automatisch»; the select\'s `tax-fill`: «nur Steuer» locks Soll on the code\'s input account and keeps what was typed (`=6500`), a second «nur Steuer» keeps the first value (VI → 1171), any other code frees Soll and brings 6500 back with its name; nothing locked → only freed; the template window answers the same',
    $tx5Tpl === ['fill' => ['debit' => '1170', 'debit_note' => 'automatisch', 'debit_kept' => '=', 'tax_code' => 'VM:nur-steuer'], 'lock' => ['debit' => true]]
    && $tx5Lock === ['fill' => ['debit' => '1170', 'debit_note' => 'automatisch', 'debit_kept' => '=6500'], 'lock' => ['debit' => true]]
    && $tx5Swap === ['fill' => ['debit' => '1171', 'debit_note' => 'automatisch', 'debit_kept' => '=6500'], 'lock' => ['debit' => true]]
    && $tx5Free === ['fill' => ['debit' => '6500', 'debit_note' => $tx5Name, 'debit_kept' => ''], 'lock' => ['debit' => false]]
    && $tx5None === ['fill' => [], 'lock' => ['debit' => false]] && $tx5Win === $tx5Lock,
    json_encode([$tx5Tpl, $tx5Lock, $tx5Swap, $tx5Free, $tx5None, $tx5Win], JSON_UNESCAPED_UNICODE));

// Board S5-1, part 5: one slip, customs 45.30 «ohne MWST» + import VAT 81.00 — split, the part completed «ohne MWST».
$txSlip = (new ReceiptCaptureService($wire()))->capture('126.30', jpeg(), 'zoll2.jpg', 'Peter', '2026-10-06', 'Zoll Sendung 4712', 'zoll', 'karte');
[$txKept, $txPart] = (new ReceiptJournalService($wire(), 'Owner'))->split((int) $txSlip->getId(), $txSlip->getVersion(), '45.30');
$txPartFresh = (new ReceiptJournalService($wire(), 'Owner'))->update((int) $txPart->getId(), $txPart->getVersion(), new ReceiptCorrection('2026-10-06', '45.30', 'Zoll Sendung 4712', '4200', '1020', '', true));
check('TX6 a tax-only receipt split (E12): the original keeps «nur Steuer» with 81.00, the new part is standard and asks for Soll and MWST; completed «ohne MWST»',
    $txKept->isTaxOnly() && $txKept->getAmount()->toDecimal() === '81.00' && !$txPart->isTaxOnly() && $txPart->missing() === ['Soll', 'MWST']
    && $txPartFresh->isComplete() && $txPartFresh->isWithoutVat());

$useRequest([]);
$host     = $journalHost();
$host->listAction();
$txList   = $render('Backend/ReceiptJournalController/listAction', $host->context);
$txRun    = (new ReceiptJournalPostingService($wire(), 'Owner'))->preview(new \DateTimeImmutable('2026-10-06'));
check('TX7 the Belegjournal (board S5-1, part 5): the tax-only row shows Soll 1170 and «VM · nur Steuer»; under the list «VM · nur Steuer» is a VAT row of its own — base 0.00, tax 162.00 — and the customs part «ohne MWST» 45.30',
    str_contains($txList, '>VM · nur Steuer<') && str_contains($txList, 'title="automatisch — das Vorsteuerkonto des MWST-Codes">1170<')
    && $txRun['postable'] && count($txRun['vat']) === 1 && $txRun['vat'][0]['code'] === 'VM' && $txRun['vat'][0]['taxOnly'] === true && $txRun['vat'][0]['rate'] === 810
    && $txRun['vat'][0]['base']->toDecimal() === '0.00' && $txRun['vat'][0]['tax']->toDecimal() === '162.00' && $txRun['withoutVat']->toDecimal() === '45.30' && $txRun['caughtUp'] === [],
    json_encode([$txRun['blocked'], array_map(static fn($v) => [$v['code'], $v['taxOnly'], $v['base']->toDecimal(), $v['tax']->toDecimal()], $txRun['vat'])], JSON_UNESCAPED_UNICODE));
$txEntries = $count('journal_entry');
(new ReceiptJournalPostingService($wire(), 'Owner'))->post(new \DateTimeImmutable('2026-10-06'), $txRun['seen']);
$txEntryId = (int) $db->fetchOne("SELECT id FROM journal_entry WHERE idempotency_key = ?", ['receipt:' . $txReceipt->getId()]);
$txLines   = $linesOf($txEntryId);
check('TX8 posted (case 9 of the S5 notes, board S5-1 part 4): ONE entry per receipt — Dr 1170 81.00 [VM, 8.1 %, base 0.00, tax 81.00] / Cr 1020 81.00; no tax entry, no second key',
    $count('journal_entry') === $txEntries + 3 && count($txLines) === 2
    && $txLines[0]['number'] === '1170' && $txLines[0]['debit'] === '81.00' && $txLines[0]['tax_code'] === 'VM' && (int) $txLines[0]['tax_rate'] === 810 && $txLines[0]['tax_base'] === '0.00' && $txLines[0]['tax_amount'] === '81.00'
    && $txLines[1]['number'] === '1020' && $txLines[1]['credit'] === '81.00'
    && $db->fetchOne('SELECT tax_entry_ref FROM receipt WHERE id = ?', [$txReceipt->getId()]) === null
    && (int) $db->fetchOne("SELECT COUNT(*) FROM journal_entry WHERE idempotency_key LIKE 'receipt:%:vat'") === 0,
    json_encode($txLines));

// The mandator not liable (RECEIPT-VAT-001; board S5-1, part 6): «ohne MWST» only — offered and taken.
$db->executeStatement('UPDATE mandator SET liable_to_vat = 0');
$txFree = (new ReceiptCaptureService($wire()))->capture('20.00', jpeg(), 'frei.jpg', 'Peter', '2026-10-07', 'Frei', null, 'kasse');
$txFreeHost = $txPost($txFree, ['debit' => '', 'tax_code' => 'VM:nur-steuer']);
$useRequest(['id' => (string) $txFree->getId()], null, true);
$host = $journalHost();
$host->editAction();
$txFreeHtml = $render('Backend/ReceiptJournalController/edit', $host->context);
$txFreeStored = $wire()->getRepository(Receipt::class)->find((int) $txFree->getId());
$db->executeStatement('UPDATE mandator SET liable_to_vat = 1');
$txLiable = (new ReceiptCaptureService($wire()))->capture('20.00', jpeg(), 'pflichtig.jpg', 'Peter', '2026-10-07', 'Pflichtig', null, 'kasse');
(new ReceiptJournalService($wire(), 'Owner'))->delete((int) $txFree->getId(), $versionOf((int) $txFree->getId()));
(new ReceiptJournalService($wire(), 'Owner'))->delete((int) $txLiable->getId(), $versionOf((int) $txLiable->getId()));
check('TX9 a mandator NOT liable: «VM — nur Steuer» refused under the field («Die Firma ist nicht MWST-pflichtig — «ohne MWST» wählen.»); the window offers «ohne MWST» only — selected, the capture decided it (RECEIPT-VAT-002)',
    ($txFreeHost->context['errors'] ?? []) === ['tax_code' => 'Die Firma ist nicht MWST-pflichtig — «ohne MWST» wählen.']
    && str_contains($txFreeHtml, '<option value="-" selected>ohne MWST</option>') && !str_contains($txFreeHtml, 'nur-steuer') && !str_contains($txFreeHtml, '<optgroup'),
    json_encode($txFreeHost->context['errors'] ?? null, JSON_UNESCAPED_UNICODE));
check('TX9b RECEIPT-VAT-002 (hand check 2026-12-12): a mandator NOT liable, captured without a template → «ohne MWST» from the start, «MWST» not missing (stored so); a LIABLE mandator, same capture → the VAT stays undecided («MWST» missing)',
    $txFree->isWithoutVat() && $txFree->getTaxCode() === null && !in_array('MWST', $txFree->missing(), true)
    && $txFreeStored !== null && $txFreeStored->isWithoutVat()
    && !$txLiable->isWithoutVat() && $txLiable->getTaxCode() === null && in_array('MWST', $txLiable->missing(), true),
    json_encode([$txFree->missing(), $txLiable->missing()], JSON_UNESCAPED_UNICODE));

$useRequest(['id' => (string) $txStored->getId(), '_origin' => 'region:receipt-template-list'], null, true);
$host     = $templateHost();
$txTplWin = $host->editAction();
$txTplHtml = $render('Backend/ReceiptTemplateController/edit', $host->context);
$useRequest([]);
$host = $templateHost();
$host->listAction();
$txTplList = $render('Backend/ReceiptTemplateController/listAction', $host->context);
check('TX10 the template window (board S5-1, part 3): the same select, «VM — nur Steuer» selected, asking `tax-fill` of the template mount (core.js «fill», no script — no `load-script`); «Soll» read-only, 1170 «automatisch»; the list row: Soll 1170 «automatisch», MWST «VM · nur Steuer»',
    str_contains($txTplHtml, '<option value="VM:nur-steuer" selected>VM — nur Steuer</option>') && str_contains($txTplHtml, '<option value="-">ohne MWST</option>')
    && preg_match('/id="receipt-template-debit_account"[^>]*value="1170"[^>]*data-fill-key="debit" readonly/', $txTplHtml) === 1
    && str_contains($txTplHtml, 'data-fill-key="debit_note">automatisch</output>') && str_contains($txTplHtml, 'id="receipt-template-form" autocomplete="off" novalidate data-fill-scope')
    && str_contains($txTplHtml, 'data-fill-url="/backend/finance/receipt-template/tax-fill" data-fill-with="debit_account debit_kept"')
    && $htmlCommands($txTplWin) === []
    && str_contains($txTplList, '>VM · nur Steuer<') && str_contains($txTplList, '<span class="be-list__cell--mono">1170</span> <span class="be-list__cell--muted">automatisch</span>'),
    json_encode($htmlCommands($txTplWin)));
$useRequest(['id' => (string) $txStored->getId()], ['entity_csrf' => 'tok-receiptTemplate-' . $txStored->getId(), 'label' => 'Zoll / Einfuhrsteuer', 'icon' => 'receipt', 'debit_account' => '', 'tax_code' => '-', 'position' => '70', '_origin' => 'region:receipt-template-list'], true);
$host = $templateHost();
$host->editAction();
$txTplErr = $host->context['validator']?->getFieldErrors() ?? [];
$useRequest(['id' => (string) $txStored->getId()], ['entity_csrf' => 'tok-receiptTemplate-' . $txStored->getId(), 'label' => 'Zoll / Einfuhrsteuer', 'icon' => 'receipt', 'debit_account' => '4200', 'tax_code' => '-', 'position' => '70', '_origin' => 'region:receipt-template-list'], true);
$host = $templateHost();
$host->editAction();
$txTplPlain = (new ReceiptTemplateService($wire()))->find('zoll');
check('TX11 the template window saves the token through the one grammar: «ohne MWST» (`-`) without a Soll refused under «Soll» (a standard template needs one); with Soll 4200 saved — no longer tax-only, without VAT',
    isset($txTplErr['debit_account']) && $txTplPlain !== null && !$txTplPlain->isTaxOnly() && $txTplPlain->isWithoutVat() && $txTplPlain->getDebitAccount() === '4200',
    json_encode($txTplErr, JSON_UNESCAPED_UNICODE));
$txTplService = new ReceiptTemplateService($wire());
$txZoll       = $txTplService->find('zoll');
$txZoll->setTaxCode('VM');
$txZoll->setTaxOnly(true);
$txTplService->save($txZoll);   // tax-only again for NH

// ── NH. Catching up input tax («Vorsteuer nachholen», VAT return stage S5, package W2-D) and VL — the lock ──
// Board S5-3 with the owner's three changes (S56-8 / F-1, S56-9, O-1): within the calendar year — by the VOUCHER date —
// two entries through 1179, no warning; across the year refused with F-1, nothing posted, no 1179; before «Abrechnung ab»
// as today (VS3). Fixture: «Abrechnung ab» 1.10.2025, live returns 4th quarter 2025 and 3rd quarter 2026 (SQL) — the
// running period starts 1.10.2026. The lock of the VAT accounts applies on every date here (VL).
echo "NH. Vorsteuer nachholen: within the year two entries through 1179, across the year refused (F-1), output codes not caught up; VL: the lock passes; the pickers by the receipt date (database)\n";
$db->executeStatement("DELETE FROM receipt WHERE state = 'captured'");
$db->executeStatement("UPDATE mandator SET liable_to_vat = 1, vat_settlement_from = '2025-10-01'");
$nhReturn = static function (string $from, string $to) use ($db): int {
    $db->insert('vat_return', [
        'period_from' => $from, 'period_to' => $to, 'revision' => 1, 'state' => 'posted', 'live' => 1,
        'rhythm' => 'quarter', 'method' => 'effective', 'consideration' => 'agreed', 'country' => 'CH', 'form_edition' => 'harness',
        'mapping_hash' => str_repeat('a', 64), 'mapping_snapshot' => '[]', 'currency' => 'CHF', 'payable' => '0.00', 'posted_tax' => '0.00',
        'rounding_difference' => '0.00', 'posted_by' => 'harness', 'posted_at' => '2026-10-10 10:00:00', 'figures_fingerprint' => str_repeat('b', 64),
        'voucher_path' => 'data/archive/financial/vat-return/harness-' . $from . '.pdf', 'voucher_sha256' => str_repeat('c', 64), 'voucher_name' => 'harness.pdf',
    ]);
    return (int) $db->lastInsertId();
};
$nhReturns = [$nhReturn('2025-10-01', '2025-12-31'), $nhReturn('2026-07-01', '2026-09-30')];
$nhCap     = static fn(string $amount, string $date, string $text, ?string $template, ?string $method = 'kasse'): Receipt
    => (new ReceiptCaptureService($wire()))->capture($amount, jpeg(), 'nh.jpg', 'Peter', $date, $text, $template, $method);
$nhOld     = $nhCap('108.10', '2025-11-10', 'Tanken November', 'tanken');
$nhBuero   = $nhCap('54.05', '2026-08-12', 'Büromaterial', 'buero');
$nhSale    = $nhCap('21.60', '2026-08-20', 'Verkauf Kasse', null);
$nhSale    = (new ReceiptJournalService($wire(), 'Owner'))->update((int) $nhSale->getId(), $nhSale->getVersion(), new ReceiptCorrection('2026-08-20', '21.60', 'Verkauf Kasse', '6500', '1000', 'UN'));
$nhZoll    = $nhCap('81.00', '2026-08-25', 'Einfuhrsteuer Sendung 4711', 'zoll', 'karte');
$nh1179    = static fn(): string => (string) $db->fetchOne("SELECT COALESCE(SUM(l.debit - l.credit), 0) FROM journal_line l JOIN account a ON a.id = l.account_id WHERE a.number = '1179'");

$nhOldRun  = (new ReceiptJournalPostingService($wire(), 'Owner'))->preview(new \DateTimeImmutable('2025-12-31'));
$nhEntries = $count('journal_entry');
$nhOldPost = caught(fn() => (new ReceiptJournalPostingService($wire(), 'Owner'))->post(new \DateTimeImmutable('2025-12-31'), $nhOldRun['seen']), ReceiptRefusedException::class);
$nhF1      = 'Vorsteuer aus 2025 wird nicht nachgeholt — den Beleg «ohne MWST» verbuchen und die Vorsteuer als Korrekturbuchung zu 4. Quartal 2025 erfassen.';
$nhOldName = \Z77\Module\Receipt\Services\ReceiptPostingBuilder::name($nhOld);
check('NH1 across the calendar year (receipt 10.11.2025 in the settled 4th quarter 2025, the running period starts 1.10.2026): blocked with financial\'s F-1 sentence for «den Beleg»; posted anyway refused (INPUT_TAX_REFUSED) — nothing posted, nothing on 1179',
    $nhOldRun['blocked'] === [['id' => $nhOld->getId(), 'reason' => $nhOldName . ': ' . $nhF1]] && !$nhOldRun['postable']
    && $nhOldPost?->reason === ReceiptRefusedException::INPUT_TAX_REFUSED && $nhOldPost->getMessage() === $nhOldName . ': ' . rtrim($nhF1, '.') . ' — nichts wurde verbucht.'
    && $count('journal_entry') === $nhEntries && (float) $nh1179() === 0.0 && $db->fetchOne('SELECT state FROM receipt WHERE id = ?', [$nhOld->getId()]) === 'captured',
    json_encode([$nhOldRun['blocked'], $nhOldPost?->getMessage()], JSON_UNESCAPED_UNICODE));
(new ReceiptJournalService($wire(), 'Owner'))->delete((int) $nhOld->getId(), $versionOf((int) $nhOld->getId()));

$nhSaleRun  = (new ReceiptJournalPostingService($wire(), 'Owner'))->preview(new \DateTimeImmutable('2026-08-20'));
$nhSaleName = \Z77\Module\Receipt\Services\ReceiptPostingBuilder::name($nhSale);
check('NH2 an OUTPUT code in the settled 3rd quarter is never caught up: blocked with financial\'s sentence + «; nachgeholt wird nur Vorsteuer — den Beleg «ohne MWST» verbuchen und die MWST-Zeile als Korrekturbuchung erfassen.» (no «Belegdatum … legen» any more)',
    $nhSaleRun['blocked'] === [['id' => $nhSale->getId(), 'reason' => $nhSaleName . ': die MWST-Periode 3. Quartal 2026 ist abgerechnet — eine Buchung mit MWST-Code geht dort nicht mehr; nachgeholt wird nur Vorsteuer — den Beleg «ohne MWST» verbuchen und die MWST-Zeile als Korrekturbuchung erfassen.']],
    json_encode($nhSaleRun['blocked'], JSON_UNESCAPED_UNICODE));
$nhSale = (new ReceiptJournalService($wire(), 'Owner'))->update((int) $nhSale->getId(), $versionOf((int) $nhSale->getId()), new ReceiptCorrection('2026-08-20', '21.60', 'Verkauf Kasse', '6500', '1000', '', true));

$nhRun = (new ReceiptJournalPostingService($wire(), 'Owner'))->preview(new \DateTimeImmutable('2026-08-31'));
$useRequest(['cutoff' => '2026-08-31'], null, true);
$host = $journalHost();
$host->confirmPostAction();
$nhWindow = $render('Backend/ReceiptJournalController/confirmPost', $host->context);
$nhLineB  = 'Beleg ' . $nhBuero->getId() . ' · Büromaterial: 3. Quartal 2026 ist abgerechnet — Aufwand am 12.08.2026 ohne MWST, Vorsteuer 4.05 am 01.10.2026 nachgeholt.';
$nhLineZ  = 'Beleg ' . $nhZoll->getId() . ' · Einfuhrsteuer Sendung 4711: 3. Quartal 2026 ist abgerechnet — Vorsteuer 81.00 am 01.10.2026 nachgeholt.';
check('NH3 within the calendar year (board S5-3, part 2, without its warnings): the run up to 31.08.2026 is postable — five entries (expense + tax entry each for the two receipts with input tax, one for the one without VAT); per caught-up receipt ONE grey line in the window, nothing to tick; VM counts the caught-up 4.05 and 81.00',
    $nhRun['postable'] && $nhRun['blocked'] === [] && $nhRun['entries'] === 5 && array_column($nhRun['caughtUp'], 'line') === [$nhLineB, $nhLineZ]
    && $nhRun['caughtUp'][0]['taxDate']->format('Y-m-d') === '2026-10-01' && str_contains($nhWindow, e($nhLineB)) && str_contains($nhWindow, e($nhLineZ)) && str_contains($nhWindow, 'data-post-confirm-note')
    && !str_contains($nhWindow, 'type="checkbox"'),
    json_encode([$nhRun['blocked'], $nhRun['caughtUp'], $nhRun['entries']], JSON_UNESCAPED_UNICODE));

$nhEntries = $count('journal_entry');
(new ReceiptJournalPostingService($wire(), 'Owner'))->post(new \DateTimeImmutable('2026-08-31'), $nhRun['seen']);
$nhEntry  = fn(string $key) => $db->fetchAssociative("SELECT e.id, CONCAT(y.code, '/', e.number) AS ref, e.entry_date, e.text, e.source_type, e.source_ref FROM journal_entry e JOIN fiscal_year y ON y.id = e.fiscal_year_id WHERE e.idempotency_key = ?", [$key]) ?: [];
$nhB1     = $nhEntry('receipt:' . $nhBuero->getId());
$nhB2     = $nhEntry('receipt:' . $nhBuero->getId() . ':vat');
$nhZ1     = $nhEntry('receipt:' . $nhZoll->getId());
$nhZ2     = $nhEntry('receipt:' . $nhZoll->getId() . ':vat');
$nhRowB   = $db->fetchAssociative('SELECT state, ledger_entry_ref, tax_entry_ref FROM receipt WHERE id = ?', [$nhBuero->getId()]);
$nhRowZ   = $db->fetchAssociative('SELECT state, ledger_entry_ref, tax_entry_ref FROM receipt WHERE id = ?', [$nhZoll->getId()]);
$nhShape  = static fn(array $lines): array => array_map(static fn(array $l) => [$l['number'], $l['debit'], $l['credit'], $l['tax_code'], $l['tax_code'] === null ? null : (int) $l['tax_rate'], $l['tax_base'], $l['tax_amount']], $lines);
check('NH4 posted (case 10 B): Büromaterial — E1 `receipt:{id}` on 12.08.2026 Dr 6500 50.00 / Dr 1179 4.05 / Cr 1000 54.05, no code; E2 `receipt:{id}:vat` on 01.10.2026 «Büromaterial · Vorsteuer nachgeholt» Dr 1170 4.05 [VM, 8.1 %, 0.00, 4.05] / Cr 1179 4.05; both of origin receipt / the id',
    $count('journal_entry') === $nhEntries + 5 && ($nhB1['entry_date'] ?? '') === '2026-08-12' && ($nhB2['entry_date'] ?? '') === '2026-10-01' && ($nhB2['text'] ?? '') === 'Büromaterial · Vorsteuer nachgeholt'
    && ($nhB1['source_type'] ?? '') === 'receipt' && ($nhB2['source_type'] ?? '') === 'receipt' && ($nhB2['source_ref'] ?? '') === (string) $nhBuero->getId()
    && $nhShape($linesOf((int) $nhB1['id'])) === [['6500', '50.00', '0.00', null, null, null, null], ['1179', '4.05', '0.00', null, null, null, null], ['1000', '0.00', '54.05', null, null, null, null]]
    && $nhShape($linesOf((int) $nhB2['id'])) === [['1170', '4.05', '0.00', 'VM', 810, '0.00', '4.05'], ['1179', '0.00', '4.05', null, null, null, null]],
    json_encode([$nhB1, $nhB2, $nhShape($linesOf((int) ($nhB1['id'] ?? 0))), $nhShape($linesOf((int) ($nhB2['id'] ?? 0)))], JSON_UNESCAPED_UNICODE));
check('NH5 the tax-only receipt caught up: E1 on 25.08.2026 Dr 1179 81.00 / Cr 1020 81.00, E2 on 01.10.2026 Dr 1170 81.00 [VM, 8.1 %, 0.00, 81.00] / Cr 1179 81.00; 1179 stands at 0.00 after the run; each posted receipt carries BOTH references (`ledger_entry_ref`, `tax_entry_ref`)',
    ($nhZ1['entry_date'] ?? '') === '2026-08-25' && ($nhZ2['entry_date'] ?? '') === '2026-10-01'
    && $nhShape($linesOf((int) $nhZ1['id'])) === [['1179', '81.00', '0.00', null, null, null, null], ['1020', '0.00', '81.00', null, null, null, null]]
    && $nhShape($linesOf((int) $nhZ2['id'])) === [['1170', '81.00', '0.00', 'VM', 810, '0.00', '81.00'], ['1179', '0.00', '81.00', null, null, null, null]]
    && (float) $nh1179() === 0.0
    && $nhRowB == ['state' => 'posted', 'ledger_entry_ref' => $nhB1['ref'], 'tax_entry_ref' => $nhB2['ref']] && $nhRowZ == ['state' => 'posted', 'ledger_entry_ref' => $nhZ1['ref'], 'tax_entry_ref' => $nhZ2['ref']]
    && $db->fetchOne('SELECT tax_entry_ref FROM receipt WHERE id = ?', [$nhSale->getId()]) === null,
    json_encode([$nhZ1, $nhZ2, $nhRowB, $nhRowZ, $nh1179()], JSON_UNESCAPED_UNICODE));
$useRequest(['id' => (string) $nhBuero->getId()], null, true);
$host = $journalHost();
$host->editAction();
$nhPostedHtml = $render('Backend/ReceiptJournalController/edit', $host->context);
check('NH6 the posted receipt window names both entries: «verbucht als <ref> am <day> · Vorsteuer <ref> (nachgeholt am 01.10.2026)»; read-only, no script',
    str_contains($nhPostedHtml, 'verbucht als ' . $nhB1['ref'] . ' am ') && str_contains($nhPostedHtml, ' · Vorsteuer ' . $nhB2['ref'] . ' (nachgeholt am 01.10.2026)'),
    mb_substr(strip_tags($nhPostedHtml), -400));

// VL — the generated postings pass the lock of the VAT accounts (on from «Abrechnung ab» 1.10.2025): the run above posted
// coded tax-only lines on 1170 and the transit account; in the open 4th quarter 2026 a standard and a tax-only receipt post too.
$nhMap   = new \Z77\Module\Financial\Services\VatAccountMap($wire());
$nhOpenS = $nhCap('108.10', '2026-10-02', 'Tanken Oktober', 'tanken');
$nhOpenT = $nhCap('81.00', '2026-10-03', 'Einfuhrsteuer Oktober', 'zoll', 'karte');
$nhOpen  = (new ReceiptJournalPostingService($wire(), 'Owner'))->preview(new \DateTimeImmutable('2026-10-03'));
$nhOpenE = caught(fn() => (new ReceiptJournalPostingService($wire(), 'Owner'))->post(new \DateTimeImmutable('2026-10-03'), $nhOpen['seen']), \Throwable::class);
check('VL1 the lock is ON (1170 / 1171 / 2200 locked on 1.10.2026) and the receipt postings pass it: the caught-up run above, a VI receipt and a «nur Steuer» receipt in the open 4th quarter — posted, one entry each, no refusal',
    array_values(array_map('strval', array_keys($nhMap->lockedAccounts(new \DateTimeImmutable('2026-10-01'))))) !== [] && in_array('1170', array_map('strval', array_keys($nhMap->lockedAccounts(new \DateTimeImmutable('2026-10-01')))), true)
    && $nhOpen['postable'] && $nhOpen['caughtUp'] === [] && $nhOpen['entries'] === 2 && $nhOpenE === null
    && $db->fetchFirstColumn('SELECT state FROM receipt WHERE id IN (?, ?) ORDER BY id', [$nhOpenS->getId(), $nhOpenT->getId()]) === ['posted', 'posted'],
    json_encode([$nhOpen['blocked'], $nhOpenE?->getMessage()], JSON_UNESCAPED_UNICODE));

// The pickers by the RECEIPT's date (RECEIPT-VAT-LOCK-DAY-001, delta stitch): before «Abrechnung ab» 1170 is offered and taken, after it neither.
$nhEarly = $nhCap('20.00', '2025-09-15', 'Vor dem Start', null);
$nhLate  = $nhCap('20.00', '2026-10-04', 'Nach dem Start', null);
$nhList  = function (Receipt $r) use ($useRequest, $journalHost, $render): string {
    $useRequest(['id' => (string) $r->getId()], null, true);
    $host = $journalHost();
    $host->editAction();
    return $render('Backend/ReceiptJournalController/edit', $host->context);
};
$nhEarlyHtml = $nhList($nhEarly);
$nhLateHtml  = $nhList($nhLate);
$nhEarlyFix  = caught(fn() => (new ReceiptJournalService($wire(), 'Owner'))->update((int) $nhEarly->getId(), $nhEarly->getVersion(), new ReceiptCorrection('2025-09-15', '20.00', 'Vor dem Start', '1170', '1000', '', true)), \Throwable::class);
$nhLateFix   = caught(fn() => (new ReceiptJournalService($wire(), 'Owner'))->update((int) $nhLate->getId(), $nhLate->getVersion(), new ReceiptCorrection('2026-10-04', '20.00', 'Nach dem Start', '1170', '1000', '', true)), InvalidReceiptException::class);
check('NH7 the receipt window offers the accounts for the RECEIPT\'s date: dated 15.09.2025 (before «Abrechnung ab») 1170 is in the list and taken as Soll; dated 04.10.2026 it is neither offered nor taken (the sentence under «Soll»)',
    str_contains($nhEarlyHtml, '<option value="1170">') && !str_contains($nhLateHtml, '<option value="1170">') && $nhEarlyFix === null
    && $db->fetchOne('SELECT debit_account FROM receipt WHERE id = ?', [$nhEarly->getId()]) === '1170'
    && ($nhLateFix?->errors['debit'] ?? '') === 'Konto 1170 ist ein MWST-Konto — die Steuer schreibt z77 aus dem MWST-Code. Ein anderes Konto wählen und den MWST-Code setzen.',
    json_encode([$nhEarlyFix?->getMessage(), $nhLateFix?->errors], JSON_UNESCAPED_UNICODE));

$nhCode       = static fn(string $file): string => (string) preg_replace('~/\*.*?\*/|//[^\n]*~s', '', (string) file_get_contents($root . '/packages/module-receipt/src/Services/' . $file));   // code only, comments stripped
$nhPostingSrc = $nhCode('ReceiptJournalPostingService.php');
$nhBuilderSrc = $nhCode('ReceiptPostingBuilder.php');
check('NH8 the two rules stay apart (O-4): the receipt asks financial\'s input-tax rule only through `inputTaxDeferral()` (its sentence `refusalText(\'den Beleg\')`) — neither the run nor the builder calls `claimableFrom()` or computes a period; the run names no reverse-charge rule (the builder\'s own path is checked in RC)',
    str_contains($nhBuilderSrc, '->inputTaxDeferral($date)') && str_contains($nhBuilderSrc, "refusalText('den Beleg')")
    && !preg_match('/claimableFrom\s*\(/', $nhPostingSrc . $nhBuilderSrc) && !str_contains($nhPostingSrc, 'ReverseChargeTiming'));

foreach ([$nhEarly, $nhLate] as $nhDel) {
    (new ReceiptJournalService($wire(), 'Owner'))->delete((int) $nhDel->getId(), $versionOf((int) $nhDel->getId()));
}
foreach ($nhReturns as $nhId) {
    $db->executeStatement('DELETE FROM vat_return WHERE id = ?', [$nhId]);
}
$db->executeStatement('UPDATE mandator SET liable_to_vat = ?, vat_settlement_from = NULL', [$pkWasLiable ? 1 : 0]);

// ── RC. Reverse charge on a receipt (VAT return stage S6, package W3-C) ──
// Board S6-2 part 4 (one entry at the receipt date, base = amount); owner O-2 / O-3 / O-4 / O-8 / D-4; financial's
// `ReverseChargeTiming` decides (W2-H). Fixture: «Abrechnung ab» 1.7.2026, «Abrechnung bis» 31.10.2026, a live return for
// the 3rd quarter 2026 (SQL). Receipts: 15.06. (before «ab»), 20.08. (posted quarter, same calendar year), 15.10. (open),
// 05.11. (after «bis»). The template «Cloud-Abo» (BI, Soll 6500) of RP3.
echo "RC. Reverse charge on a receipt: one entry, a posted period refused (never caught up), before «ab», after «bis», O-8, O-4 (database)\n";
$db->executeStatement("DELETE FROM receipt WHERE state = 'captured'");
$db->executeStatement("UPDATE mandator SET liable_to_vat = 1, vat_settlement_from = '2026-07-01', vat_settlement_until = '2026-10-31'");
$rcReturn  = $nhReturn('2026-07-01', '2026-09-30');
$rcCap     = static fn(string $date, string $text): Receipt => (new ReceiptCaptureService($wire()))->capture('21.60', jpeg(), 'rc.jpg', 'Peter', $date, $text, 'rpbi', 'karte');
$rcEarly   = $rcCap('2026-06-15', 'Cloud-Abo Juni');
$rcSettled = $rcCap('2026-08-20', 'Cloud-Abo August');
$rcOpen    = $rcCap('2026-10-15', 'Cloud-Abo Oktober');
$rcAfter   = $rcCap('2026-11-05', 'Cloud-Abo November');
$rc1179    = $nh1179();
$rcName    = static fn(Receipt $r): string => \Z77\Module\Receipt\Services\ReceiptPostingBuilder::name($r);
$rcO8      = 'Die Bezugsteuer gehört in die Periode 3. Quartal 2026, sie ist abgerechnet — den Beleg «ohne MWST» verbuchen und die Bezugsteuer als Korrekturbuchung zu 3. Quartal 2026 erfassen.';
$rcHint    = 'Beleg ' . $rcAfter->getId() . ' · Cloud-Abo November: Belegdatum nach «Abrechnung bis» — z77 bucht keine Bezugsteuer; allenfalls ausserhalb von z77 melden.';
$rcRun     = (new ReceiptJournalPostingService($wire(), 'Owner'))->preview(new \DateTimeImmutable('2026-11-05'));
$rcBlocked = array_column($rcRun['blocked'], 'reason', 'id');
check('RC1 captured with the template «Cloud-Abo» (BI, standard); the run up to 05.11.2026 is blocked by exactly two: the receipt of 15.06. (before «Abrechnung ab») with financial\'s sentence + «; beim Beleg «ohne MWST» wählen», the receipt of 20.08. (a POSTED quarter of the SAME calendar year) with the O-8 sentence for «den Beleg» — NOT caught up (no grey «nachgeholt» line, O-3); the receipt after «Abrechnung bis» gets the grey hint (D-4), the open one nothing',
    $rcOpen->getTaxCode() === 'BI' && !$rcOpen->isTaxOnly() && $rcOpen->getDebitAccount() === '6500' && $rcOpen->getCreditAccount() === '1020'
    && !$rcRun['postable'] && count($rcBlocked) === 2
    && ($rcBlocked[$rcEarly->getId()] ?? '') === $rcName($rcEarly) . ': vor dem 01.07.2026 wird in z77 keine MWST abgerechnet — eine Buchung mit MWST-Code geht dort nicht; beim Beleg «ohne MWST» wählen.'
    && ($rcBlocked[$rcSettled->getId()] ?? '') === $rcName($rcSettled) . ': ' . $rcO8
    && $rcRun['caughtUp'] === [] && array_column($rcRun['hints'], 'line') === [$rcHint],
    json_encode([$rcRun['blocked'], $rcRun['hints'], $rcRun['caughtUp']], JSON_UNESCAPED_UNICODE));

// O-8: «MWST buchen» of the period being posted asks the receipts dated IN it only — the refused receipt of the posted
// 3rd quarter never blocks the 4th; the receipts of the 4th quarter still in the journal do.
$rcCheck = static fn(string $from, string $to): array => array_map(static fn($f) => $f->message, iterator_to_array((new \Z77\Module\Receipt\Close\UnpostedReceiptsCheck())->check('vat-return', ['from' => new \DateTimeImmutable($from), 'to' => new \DateTimeImmutable($to)]), false));
$rcQ4    = $rcCheck('2026-10-01', '2026-12-31');
check('RC2 (O-8) the blocking open point at «MWST buchen» looks only at the period being posted: the 4th quarter names its two receipts still in the journal (the reverse charge of 15.10. has no entry yet) — the refused receipt of the posted 3rd quarter is not among them',
    $rcQ4 === ['2 Belege dieser Periode im Belegjournal noch nicht verbucht — zuerst «Journal verbuchen».'],
    json_encode($rcQ4, JSON_UNESCAPED_UNICODE));

// The run posted anyway (the receipt of 15.06. deleted first — it would be refused by the ledger before):
// REVERSE_CHARGE_REFUSED, nothing posted, 1179 untouched (the two rules apart).
(new ReceiptJournalService($wire(), 'Owner'))->delete((int) $rcEarly->getId(), $versionOf((int) $rcEarly->getId()));
$rcAugRun  = (new ReceiptJournalPostingService($wire(), 'Owner'))->preview(new \DateTimeImmutable('2026-08-31'));
$rcEntries = $count('journal_entry');
$rcRefused = caught(fn() => (new ReceiptJournalPostingService($wire(), 'Owner'))->post(new \DateTimeImmutable('2026-08-31'), $rcAugRun['seen']), ReceiptRefusedException::class);
check('RC3 posted anyway, the receipt of 20.08. is refused (REVERSE_CHARGE_REFUSED) with the O-8 sentence + « — nichts wurde verbucht.»; no entry written, no key `receipt:{id}:vat`, 1179 untouched — the reverse charge is never caught up through the transit account',
    $rcRefused?->reason === ReceiptRefusedException::REVERSE_CHARGE_REFUSED && $rcRefused->getMessage() === $rcName($rcSettled) . ': ' . rtrim($rcO8, '.') . ' — nichts wurde verbucht.'
    && $count('journal_entry') === $rcEntries && $nh1179() === $rc1179 && $db->fetchOne('SELECT state FROM receipt WHERE id = ?', [$rcSettled->getId()]) === 'captured'
    && (int) $db->fetchOne('SELECT COUNT(*) FROM journal_entry WHERE idempotency_key = ?', ['receipt:' . $rcSettled->getId() . ':vat']) === 0,
    json_encode([$rcRefused?->reason, $rcRefused?->getMessage()], JSON_UNESCAPED_UNICODE));

// The way out of O-8: «ohne MWST» — the next run posts the expense uncoded (the reverse charge goes by hand as a correction entry).
(new ReceiptJournalService($wire(), 'Owner'))->update((int) $rcSettled->getId(), $versionOf((int) $rcSettled->getId()), new ReceiptCorrection('2026-08-20', '21.60', 'Cloud-Abo August', '6500', '1020', '', true));
$rcAugRun = (new ReceiptJournalPostingService($wire(), 'Owner'))->preview(new \DateTimeImmutable('2026-08-31'));
(new ReceiptJournalPostingService($wire(), 'Owner'))->post(new \DateTimeImmutable('2026-08-31'), $rcAugRun['seen']);
$rcAugId  = (int) $db->fetchOne('SELECT id FROM journal_entry WHERE idempotency_key = ?', ['receipt:' . $rcSettled->getId()]);
$rcShape  = static fn(array $lines): array => array_map(static fn(array $l) => [$l['number'], $l['debit'], $l['credit'], $l['tax_code'], $l['tax_code'] === null ? null : (int) $l['tax_rate'], $l['tax_base'], $l['tax_amount']], $lines);
check('RC4 switched to «ohne MWST» the receipt of 20.08. posts in the settled quarter: Dr 6500 21.60 / Cr 1020 21.60, no code',
    $rcAugRun['postable'] && $rcShape($linesOf($rcAugId)) === [['6500', '21.60', '0.00', null, null, null, null], ['1020', '0.00', '21.60', null, null, null, null]],
    json_encode([$rcAugRun['blocked'], $rcShape($linesOf($rcAugId))], JSON_UNESCAPED_UNICODE));

// The open receipt and the one after «Abrechnung bis»: the window, then the posting.
$rcNovRun = (new ReceiptJournalPostingService($wire(), 'Owner'))->preview(new \DateTimeImmutable('2026-11-05'));
$useRequest(['cutoff' => '2026-11-05'], null, true);
$host = $journalHost();
$host->confirmPostAction();
$rcWindow = $render('Backend/ReceiptJournalController/confirmPost', $host->context);
$rcBi     = array_values(array_filter($rcNovRun['vat'], static fn(array $v) => $v['code'] === 'BI'))[0] ?? null;
check('RC5 the window up to 05.11.2026: postable, two entries (one per receipt — never a second for reverse charge); the VAT row BI base 21.60 / tax 1.75 (board S6-2, part 4); the receipt after «Abrechnung bis» counts «ohne MWST» and stands as ONE grey line, nothing to tick',
    $rcNovRun['postable'] && $rcNovRun['entries'] === 2 && $rcBi !== null && $rcBi['base']->toDecimal() === '21.60' && $rcBi['tax']->toDecimal() === '1.75' && $rcBi['rate'] === 810
    && $rcNovRun['withoutVat']->toDecimal() === '21.60' && str_contains($rcWindow, e($rcHint)) && !str_contains($rcWindow, 'type="checkbox"'),
    json_encode([$rcNovRun['blocked'], $rcNovRun['hints'], array_map(static fn($v) => [$v['code'], $v['base']->toDecimal(), $v['tax']->toDecimal()], $rcNovRun['vat'])], JSON_UNESCAPED_UNICODE));

(new ReceiptJournalPostingService($wire(), 'Owner'))->post(new \DateTimeImmutable('2026-11-05'), $rcNovRun['seen']);
$rcOpenE  = $db->fetchAssociative('SELECT id, entry_date FROM journal_entry WHERE idempotency_key = ?', ['receipt:' . $rcOpen->getId()]) ?: [];
$rcAfterE = $db->fetchAssociative('SELECT id, entry_date FROM journal_entry WHERE idempotency_key = ?', ['receipt:' . $rcAfter->getId()]) ?: [];
check('RC6 posted (board S6-2, part 4): the receipt of 15.10. as ONE entry AT the receipt date — Dr 6500 21.60 [BI, 8.1 %, 21.60, 1.75] / Dr 1171 1.75 / Cr 2200 1.75 / Cr 1020 21.60, no tax entry; the receipt of 05.11. (after «Abrechnung bis») Dr 6500 21.60 / Cr 1020 21.60 without code — z77 posts no reverse charge there (D-4); 1179 untouched',
    ($rcOpenE['entry_date'] ?? '') === '2026-10-15'
    && $rcShape($linesOf((int) ($rcOpenE['id'] ?? 0))) === [['6500', '21.60', '0.00', 'BI', 810, '21.60', '1.75'], ['1171', '1.75', '0.00', null, null, null, null], ['2200', '0.00', '1.75', null, null, null, null], ['1020', '0.00', '21.60', null, null, null, null]]
    && $db->fetchOne('SELECT tax_entry_ref FROM receipt WHERE id = ?', [$rcOpen->getId()]) === null
    && ($rcAfterE['entry_date'] ?? '') === '2026-11-05' && $rcShape($linesOf((int) ($rcAfterE['id'] ?? 0))) === [['6500', '21.60', '0.00', null, null, null, null], ['1020', '0.00', '21.60', null, null, null, null]]
    && $nh1179() === $rc1179,
    json_encode([$rcOpenE, $rcShape($linesOf((int) ($rcOpenE['id'] ?? 0))), $rcAfterE, $rcShape($linesOf((int) ($rcAfterE['id'] ?? 0)))], JSON_UNESCAPED_UNICODE));

// O-4 — the source: the reverse-charge path of the builder asks financial's reverse-charge rule ONLY; it names neither the
// input-tax rule nor the transit account's catch-up; the input-tax test never takes a reverse-charge code.
$rcMethod = static function (string $src, string $name): string {
    return preg_match('/function ' . $name . '\(.*?\n    }\n/s', $src, $m) === 1 ? $m[0] : '';
};
$rcRcPath = $rcMethod($nhBuilderSrc, 'reverseChargePosting') . $rcMethod($nhBuilderSrc, 'reverseChargeTiming');
check('RC7 (O-4) the two date rules stay apart in the source: `reverseChargePosting()` asks `ReverseChargeTiming::forInvoiceDate()` with the receipt date and words the refusal with `refusalText(\'den Beleg\')` — it names neither `inputTaxDeferral`, `InputTaxDeferral`, `claimableFrom` nor `settlement()`; `catchesUpInputTax()` is false for a reverse-charge receipt',
    $rcRcPath !== '' && str_contains($rcRcPath, '->forInvoiceDate($date)') && str_contains($rcRcPath, "refusalText('den Beleg')") && str_contains($rcRcPath, 'new ReverseChargeTiming(')
    && !preg_match('/inputTaxDeferral|InputTaxDeferral|claimableFrom|settlement\(\)/', $rcRcPath)
    && !(new \Z77\Module\Receipt\Services\ReceiptPostingBuilder($wire()))->catchesUpInputTax((new ReceiptJournalService($wire()))->find((int) $rcOpen->getId())),
    mb_substr($rcRcPath, 0, 300));

$db->executeStatement('DELETE FROM vat_return WHERE id = ?', [$rcReturn]);
$db->executeStatement('UPDATE mandator SET liable_to_vat = ?, vat_settlement_from = NULL, vat_settlement_until = NULL', [$pkWasLiable ? 1 : 0]);

// ── MO. an account «nur durch Module bebuchbar» as Soll (FIN-MODULE-ONLY-001, owner 2026-12-11) ──
// A receipt posts a GENERATED entry; the ledger asks the flag of MANUAL entries only — so Soll, the user's choice, is judged
// here (`ReceiptFields::chosenAccount()`, financial's one sentence) — and Haben too since the owner decision 2026-12-11 (MO4–MO5).
// The KMU chart flags 1100 (debtor's collective account); 1189 is this block's own account, flagged AFTER a template and
// a receipt named it (data stored before the rule). Last section: it runs no «Journal verbuchen».
echo "MO. Soll «nur durch Module bebuchbar»: not offered, refused as Soll, a stored one refused on save and at posting (database)\n";
$moSentence = static fn(string $label): string => '«' . $label . '» ist nur durch Module bebuchbar (Sammelkonto) — ein anderes Konto wählen; Korrekturen laufen über das Modul, das das Konto führt.';
$em         = $wire();
$mo1100     = $em->getRepository(\Z77\Module\Financial\Entities\Account::class)->findOneBy(['number' => '1100']);
$moChoices  = new \Z77\Module\Receipt\Ui\ReceiptChoices($em);
$moFields   = new \Z77\Module\Receipt\Services\ReceiptFields($em);
$moOffered  = array_map(static fn($a) => $a->getNumber(), $moChoices->accounts());
$moSoll     = [];
$moTaken    = $moFields->chosenAccount('1100', 'debit', $moSoll);
$moHaben    = [];
$moCounter  = $moFields->account('1100', 'credit', $moHaben);
check('MO1 1100 is flagged in the KMU chart; the shared account list (`ReceiptChoices::accounts()` — receipt window, template, payment method, creditor) leaves out 1100 and 1179 and keeps 6500; `ReceiptFields::chosenAccount()` refuses 1100 with financial\'s sentence under the field — the bank\'s «Gegenkonto» wording; `account()` (the base rule under it) still takes it; `offeredAccount()` loads a stored 1100 empty',
    $mo1100 !== null && $mo1100->isModulePostingOnly()
    && !in_array('1100', $moOffered, true) && !in_array('1179', $moOffered, true) && in_array('6500', $moOffered, true)
    && $moTaken === null && $moSoll === ['debit' => $moSentence($mo1100->label())] && $moCounter === '1100' && $moHaben === []
    && $moChoices->offeredAccount('1100') === null && $moChoices->offeredAccount('6500') === '6500',
    json_encode([$moSoll, $moHaben, $moCounter], JSON_UNESCAPED_UNICODE));

$moTpl     = $pkRefused(fn() => (new ReceiptTemplateService($wire()))->save(new ReceiptTemplate(['code' => 'mo1100', 'label' => 'MO', 'position' => 90, 'debit_account' => '1100', 'tax_code' => ''])));
$moReceipt = (new ReceiptCaptureService($wire()))->capture('30.00', jpeg(), 'mo.jpg', 'Peter', '2026-11-10', 'Sammelkonto MO', null, 'kasse');
$moFix     = caught(fn() => (new ReceiptJournalService($wire(), 'Owner'))->update((int) $moReceipt->getId(), $moReceipt->getVersion(), new ReceiptCorrection('2026-11-10', '30.00', 'Sammelkonto MO', '1100', '1000', '', true)), InvalidReceiptException::class);
check('MO2 the writers refuse it (Rule 7): a template with Soll 1100 under «debit_account», a receipt corrected to Soll 1100 under «debit» — financial\'s sentence, nothing saved',
    ($moTpl['debit_account'] ?? '') === $moSentence($mo1100->label()) && (new ReceiptTemplateService($wire()))->find('mo1100') === null
    && $moFix instanceof InvalidReceiptException && ($moFix->errors['debit'] ?? '') === $moSentence($mo1100->label())
    && $db->fetchOne('SELECT debit_account FROM receipt WHERE id = ?', [$moReceipt->getId()]) === null,
    json_encode([$moTpl, $moFix?->errors], JSON_UNESCAPED_UNICODE));

// Data stored BEFORE the rule: 1189 is an ordinary account while a template and a receipt take it, then it is flagged.
(new \Z77\Module\Financial\Services\AccountService($wire()))->save(new \Z77\Module\Financial\Entities\Account(['number' => '1189', 'name' => 'Sammelkonto Harness', 'type' => 'asset']));
(new ReceiptTemplateService($wire()))->save(new ReceiptTemplate(['code' => 'mo1189', 'label' => 'MO alt', 'position' => 91, 'debit_account' => '1189', 'tax_code' => '']));
$moOld     = (new ReceiptCaptureService($wire()))->capture('31.00', jpeg(), 'mo-old.jpg', 'Peter', '2026-11-10', 'Vorher erfasst', 'mo1189', 'kasse');
$db->executeStatement("UPDATE account SET module_posting_only = 1 WHERE number = '1189'");
$moLabel   = '1189 Sammelkonto Harness';
$moNew     = (new ReceiptCaptureService($wire()))->capture('32.00', jpeg(), 'mo-new.jpg', 'Peter', '2026-11-10', 'Nachher erfasst', 'mo1189', 'kasse');
$moOldRow  = (new ReceiptJournalService($wire()))->find((int) $moOld->getId());
$moPost    = caught(fn() => (new \Z77\Module\Receipt\Services\ReceiptPostingBuilder($wire()))->posting($moOldRow), ReceiptRefusedException::class);
$moResave  = caught(fn() => (new ReceiptJournalService($wire(), 'Owner'))->update((int) $moOld->getId(), $moOldRow->getVersion(), new ReceiptCorrection('2026-11-10', '31.00', 'Vorher erfasst', '1189', '1000', '', true)), InvalidReceiptException::class);
$moTplSvc  = new ReceiptTemplateService($wire());
$moTplSave = $pkRefused(fn() => $moTplSvc->save($moTplSvc->find('mo1189')));
check('MO3 a Soll stored before the flag does not crash and does not post: the receipt captured on it keeps 1189, its posting is refused (NOT_POSTABLE «Beleg … : Soll: …» — the run lists it as blocked), its next save is refused under «debit»; a NEW capture from the template leaves Soll open (incomplete); the template\'s next save is refused',
    $moOld->getDebitAccount() === '1189' && $moOldRow?->getDebitAccount() === '1189'
    && $moPost instanceof ReceiptRefusedException && $moPost->reason === ReceiptRefusedException::NOT_POSTABLE
    && $moPost->getMessage() === \Z77\Module\Receipt\Services\ReceiptPostingBuilder::name($moOldRow) . ': Soll: ' . $moSentence($moLabel)
    && $moResave instanceof InvalidReceiptException && ($moResave->errors['debit'] ?? '') === $moSentence($moLabel)
    && $moNew->getDebitAccount() === null && in_array('Soll', $moNew->missing(), true)
    && ($moTplSave['debit_account'] ?? '') === $moSentence($moLabel),
    json_encode([$moPost?->getMessage(), $moResave?->errors, $moNew->missing(), $moTplSave], JSON_UNESCAPED_UNICODE));
$moTplSvc = new ReceiptTemplateService($wire());
$moTplSvc->setActive($moTplSvc->find('mo1189'), false);
$db->executeStatement('DELETE FROM receipt WHERE id IN (?, ?, ?)', [$moReceipt->getId(), $moOld->getId(), $moNew->getId()]);

// Haben (owner decision 2026-12-11): the receipt's «Haben» and a payment method's account refuse it the same — the
// account a payment method resolves at capture is the user's choice on the generated entry, too.
$moCash     = (new ReceiptCaptureService($wire()))->capture('34.00', jpeg(), 'mo-haben.jpg', 'Peter', '2026-11-10', 'Haben MO', null, 'kasse');
$moHabenFix = caught(fn() => (new ReceiptJournalService($wire(), 'Owner'))->update((int) $moCash->getId(), $moCash->getVersion(), new ReceiptCorrection('2026-11-10', '34.00', 'Haben MO', '6500', '1100', '', true)), InvalidReceiptException::class);
$moPm       = $pkRefused(fn() => (new PaymentMethodService($wire()))->save(new PaymentMethod(['code' => 'mo1100', 'label' => 'MO', 'position' => 92, 'credit_account' => '1100'])));
check('MO4 the Haben side refuses it (owner 2026-12-11): a receipt corrected to Haben 1100 under «credit», a payment method naming 1100 under «credit_account» — financial\'s sentence, nothing saved',
    $moHabenFix instanceof InvalidReceiptException && ($moHabenFix->errors['credit'] ?? '') === $moSentence($mo1100->label()) && !isset($moHabenFix->errors['debit'])
    && $db->fetchOne('SELECT credit_account FROM receipt WHERE id = ?', [$moCash->getId()]) === $moCash->getCreditAccount() && $moCash->getCreditAccount() !== null
    && ($moPm['credit_account'] ?? '') === $moSentence($mo1100->label()) && (new PaymentMethodService($wire()))->find('mo1100') === null,
    json_encode([$moHabenFix?->errors, $moPm], JSON_UNESCAPED_UNICODE));

// Data stored BEFORE the rule: 1188 is an ordinary account while a payment method names it and a receipt is captured on it.
(new \Z77\Module\Financial\Services\AccountService($wire()))->save(new \Z77\Module\Financial\Entities\Account(['number' => '1188', 'name' => 'Zahlkonto Harness', 'type' => 'asset']));
(new PaymentMethodService($wire()))->save(new PaymentMethod(['code' => 'mo1188', 'label' => 'MO Zahlkonto', 'position' => 93, 'credit_account' => '1188']));
$moPaid     = (new ReceiptCaptureService($wire()))->capture('35.00', jpeg(), 'mo-paid.jpg', 'Peter', '2026-11-10', 'Haben vorher', null, 'mo1188');
$moPaidFix  = (new ReceiptJournalService($wire(), 'Owner'))->update((int) $moPaid->getId(), $moPaid->getVersion(), new ReceiptCorrection('2026-11-10', '35.00', 'Haben vorher', '6500', '1188', '', true));
$db->executeStatement("UPDATE account SET module_posting_only = 1 WHERE number = '1188'");
$moPmLabel  = '1188 Zahlkonto Harness';
$moPaidRow  = (new ReceiptJournalService($wire()))->find((int) $moPaid->getId());
$moPaidPost = caught(fn() => (new \Z77\Module\Receipt\Services\ReceiptPostingBuilder($wire()))->posting($moPaidRow), ReceiptRefusedException::class);
$moPaidAgain = caught(fn() => (new ReceiptJournalService($wire(), 'Owner'))->update((int) $moPaid->getId(), $moPaidRow->getVersion(), new ReceiptCorrection('2026-11-10', '35.00', 'Haben vorher', '6500', '1188', '', true)), InvalidReceiptException::class);
$moPmSvc    = new PaymentMethodService($wire());
$moPmSave   = $pkRefused(fn() => $moPmSvc->save($moPmSvc->find('mo1188')));
check('MO5 a Haben stored before the flag does not crash and does not post: the complete receipt keeps 1188 from its payment method, its posting is refused (NOT_POSTABLE «Beleg … : Haben: …» — the run lists it as blocked), its next save is refused under «credit»; the payment method\'s next save is refused under «credit_account»',
    $moPaid->getCreditAccount() === '1188' && $moPaidFix->getCreditAccount() === '1188' && $moPaidRow?->missing() === []
    && $moPaidPost instanceof ReceiptRefusedException && $moPaidPost->reason === ReceiptRefusedException::NOT_POSTABLE
    && $moPaidPost->getMessage() === \Z77\Module\Receipt\Services\ReceiptPostingBuilder::name($moPaidRow) . ': Haben: ' . $moSentence($moPmLabel)
    && $moPaidAgain instanceof InvalidReceiptException && ($moPaidAgain->errors['credit'] ?? '') === $moSentence($moPmLabel)
    && ($moPmSave['credit_account'] ?? '') === $moSentence($moPmLabel),
    json_encode([$moPaidPost?->getMessage(), $moPaidAgain?->errors, $moPmSave], JSON_UNESCAPED_UNICODE));
$moPmSvc = new PaymentMethodService($wire());
$moPmSvc->setActive($moPmSvc->find('mo1188'), false);   // a pure state change — no validation, so a flagged one can be retired
$db->executeStatement('DELETE FROM receipt WHERE id IN (?, ?)', [$moCash->getId(), $moPaid->getId()]);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
