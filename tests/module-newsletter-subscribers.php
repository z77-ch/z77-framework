<?php

/**
 * module-newsletter-subscribers harness (CLI) — stage 5 of the newsletter (ADR-062 S5, board
 * `NewsletterAbonnenten`): the screen Newsletter › Abonnenten with its tab «Sperrliste», the
 * subscriber window, the import and the confirmations, against a REAL MariaDB (throwaway schema
 * per run) created by the module's own migration.
 *
 * What is load-bearing here:
 *
 *   - (L) the two standard lists: ids, regions, columns, sorts; the status / reason typed in words
 *     → its key, an unknown word marks the field invalid and narrows nothing; the search objects;
 *   - (I) reading an import: pasted lines (comma / semicolon / tab, «Name <address>», a header line,
 *     a language as the last field, the window's language for the others), a CSV file (BOM,
 *     delimiter, the header decides — E-Mail / Name / Vorname + Nachname / Sprache —, Windows-1252,
 *     an unknown language noted), the refusals (no e-mail column, no address, too many rows), the
 *     rows carried by the form (round trip, a tampered value refused);
 *   - (P) the preview's sentences: zeros left out, «bleibt / bleiben gesperrt», Swiss grouping, the
 *     button names the number really written, the fingerprint binds «Übernehmen» to the new rows;
 *   - (T) the templates render (the kernel's partials included): the window ids, the action row
 *     first, the split picker, the tabs, the ⋮ items, the confirmation at the bottom; every form
 *     field of a window has its help section (`data-help-field`);
 *   - (A) the module's migration on an empty database;
 *   - (S) the operator's steps ({@see SubscriberList}): add with its refusals (address, consent,
 *     future consent, language, already a subscriber, on the Sperrliste either way), a contact's
 *     record that was never asked becomes the subscriber, another process is faster, change of name
 *     and language only, unsubscribe (Sperrliste `unsubscribed` origin `backend`, the subscriber
 *     `unsubscribed` with `refused_source` `backend`, the event once, idempotent), delete (a
 *     Sperrliste row stays; the record's dates and interests go with it, in one unit of work), release (an undeliverable row only; an unsubscribed subscriber keeps an `unsubscribed` row), «Herkunft»;
 *   - (M) the import against the database: the buckets, a Sperrliste address is NEVER written and
 *     is named with its reason, apply writes exactly the previewed new rows with the consent source
 *     and the click as time, a second run writes nothing, a changed result writes nothing
 *     (ImportChanged with the new preview), no consent source = nothing written, a record never asked
 *     counts as new, an answer given in the same moment rolls the import back;
 *   - (Q) the repository searches behind the lists: the active subscribers only, each column's
 *     search, the status from the Sperrliste, the sorts, paging, `statesOf()`; the Sperrliste's
 *     search by address and reason, newest first; the lists rendered from real rows;
 *   - (H) the backend host: declared, uses the trait, every POST action `#[Csrf]`.
 *
 * Run: php tests/module-newsletter-subscribers.php
 * The offline sections (L, I, P, T, H) run without a database; the DB sections need a reachable
 * MariaDB with credentials in `%USERPROFILE%\.z77\mariadb.txt` or Z77_TEST_DB_*, else they print
 * SKIPPED. Nothing is written into the repository; the schema `z77test_<random>` and the temp
 * installation are removed at the end.
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "module-newsletter-subscribers: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require_once $autoload;
require_once __DIR__ . '/../packages/kernel/core/src/autoload/prod/php/Helper.php';

// Until the monorepo's `composer update z77/module-newsletter` has linked the package into vendor/,
// load it from packages/ (the module-newsletter harness' pattern).
spl_autoload_register(static function (string $class): void {
    $prefix = 'Z77\\Module\\Newsletter\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/../packages/module-newsletter/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

use Doctrine\DBAL\DriverManager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Z77\Core\DI;
use Z77\Core\Libraries\CacheManager;
use Z77\Core\Libraries\ConfigManager;
use Z77\Core\Libraries\FileFinder;
use Z77\Core\Services\I18n;
use Z77\Core\Services\ModuleManager;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Marketing\MarketingLists;
use Z77\Module\Newsletter\Marketing\MarketingRecords;
use Z77\Module\Newsletter\NewsletterEvent;
use Z77\Module\Newsletter\NewsletterListener;
use Z77\Module\Newsletter\NewsletterView;
use Z77\Module\Newsletter\Repositories\SubscriberSearch;
use Z77\Module\Newsletter\Repositories\SuppressionSearch;
use Z77\Module\Newsletter\Source\SubscriberSource;
use Z77\Module\Newsletter\Ui\Subscribers\ImportChanged;
use Z77\Module\Newsletter\Ui\Subscribers\ImportPreview;
use Z77\Module\Newsletter\Ui\Subscribers\SubscriberImport;
use Z77\Module\Newsletter\Ui\Subscribers\SubscriberList;
use Z77\Module\Newsletter\Ui\Subscribers\SubscriberListing;
use Z77\Module\Newsletter\Ui\Subscribers\SubscriberRefused;
use Z77\Module\Newsletter\Ui\Subscribers\SubscribersControllerTrait;
use Z77\Module\Newsletter\Ui\Subscribers\SubscribersLayout;
use Z77\Module\Newsletter\Ui\Subscribers\SuppressionListing;
use Z77\Module\Newsletter\Unsubscribe\QueuedMails;
use Z77\Persistence\Doctrine\Bootstrap as DoctrineBootstrap;
use Z77\Persistence\Doctrine\Console\MigrationDirectories;
use Z77\Persistence\Doctrine\Console\MigrationsApplication;
use Z77\Persistence\Resolver\DataSourceResolver;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Attributes\Csrf;
use Z77\Shared\Upload\UploadPolicy;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? " — got: {$got}" : '') . "\n"; }
}

/** Runs $fn and returns the exception when it throws $class, null otherwise. */
function caught(callable $fn, string $class): ?\Throwable
{
    try { $fn(); } catch (\Throwable $e) { return $e instanceof $class ? $e : null; }
    return null;
}

/** Records every `unsubscribed` event as "email|newsletterId". */
final class SubscribersHarnessListener implements NewsletterListener
{
    /** @var list<string> */
    public static array $heard = [];
    public function handle(NewsletterEvent $event): void
    {
        if ($event->name === NewsletterEvent::UNSUBSCRIBED) {
            self::$heard[] = $event->email . '|' . ($event->newsletter?->id ?? '-');
        }
    }
}

// ── throwaway installation ───────────────────────────────────────────────

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-newsletter-subscribers-' . getmypid();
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
$cleanup = ['db' => null];
register_shutdown_function(static function () use (&$cleanup, $rm, $base): void {
    if ($cleanup['db'] !== null) {
        [$admin, $dbName] = $cleanup['db'];
        try { $admin->executeStatement("DROP DATABASE IF EXISTS `{$dbName}`"); } catch (\Throwable) {}
    }
    $rm($base);
});

$root    = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$package = $root . '/packages/module-newsletter';
$shop    = $base . '/project/shop';

$write('config/vendor/fileFinder.inc.php', '<?php return ' . var_export([
    'resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'],
    'namespaces'  => [
        'Z77\\Module\\Newsletter\\' => ['sourcePaths' => [$base . '/override/module/newsletter', $package]],
        'Z77\\Module\\Shop\\'       => ['sourcePaths' => [$shop]],
        'Z77\\Shared\\'             => ['sourcePaths' => [$root . '/packages/kernel/shared']],
    ],
], true) . ';');
$write('config/vendor/moduleManager.inc.php', '<?php return ' . var_export([
    'modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'newsletter',
    'modules' => ['newsletter' => [], 'shop' => []],
], true) . ';');
$write('config/systemConfig.inc.php', "<?php return ['canonicalBaseUrl' => '', 'baseCurrency' => 'CHF'];");
$write('config/i18n.inc.php', "<?php return ['defaultLanguage' => 'de', 'languages' => ['de', 'fr']];");
$write('project/shop/src/App/Config/shopConfig.inc.php', "<?php return ['viewArea' => false];");
$write('project/shop/src/App/Config/newsletterListenersConfig.inc.php', "<?php return [\\SubscribersHarnessListener::class];");

/** The DI wiring Bootstrap does, reduced to what the module reads. Calling it again is the «fresh request». */
$wireDi = static function () use ($base): UnifiedEntityManager {
    DI::getInstance(true)
        ->set('CacheManager', CacheManager::class, true)
        ->set('FileFinder', fn($c) => new FileFinder($c->get('CacheManager')), true)
        ->set('ConfigManager', fn($c) => new ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
        ->set('ModuleManager', fn($c) => new ModuleManager($c->get('ConfigManager')), true)
        ->set('I18n', fn($c) => new I18n($c->get('ConfigManager')), true)
        ->set('DataSourceResolver', fn() => new DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']), true)
        ->set('UnifiedEntityManager', fn($c) => new UnifiedEntityManager($c->get('DataSourceResolver')), true)
        ->set('Translator', fn() => new \Z77\Core\Services\Translator(), true)   // the shared upload field writes its «auswählen» through t()
    ;
    DI::getCacheManager()->setCacheDir($base . '/var/cache');

    return DI::getUnifiedEntityManager();
};
$em = $wireDi();

// Renders a template the way TemplateRenderer::partial() does (prefixed locals, EXTR_SKIP), with
// `Z77\Shared` resolved to the kernel's templates and everything else to module-newsletter's.
$tpl = new class($root) {
    public function __construct(private string $root) {}
    public function partial(string $path, array $context = [], ?string $ns = null): string
    {
        $dir = $ns === 'Z77\\Shared' ? $this->root . '/packages/kernel/shared/res/view/templates/' : $this->root . '/packages/module-newsletter/res/view/templates/';
        return (function (string $z77TplPath, array $z77TplContext) { extract($z77TplContext, EXTR_SKIP); ob_start(); require $z77TplPath; return ob_get_clean(); })->call($this, $dir . $path . '.tpl.php', $context);
    }
};
$page = fn(string $name, array $context): string => $tpl->partial(SubscribersLayout::TPL . '/' . $name, $context + ['csrfToken' => 'csrf-x', 'actionBase' => SubscribersLayout::BASE]);
$languages = ['de', 'fr'];

// ── L. the two lists ─────────────────────────────────────────────────────

echo "L. Lists (definitions, parsers, search objects)\n";
$sDef = SubscriberListing::definition();
$pDef = SuppressionListing::definition();
check('L1 ids and regions: newsletter-subscribers / newsletter-suppressions, two different regions',
    $sDef->id === 'newsletter-subscribers' && $pDef->id === 'newsletter-suppressions' && $sDef->region() !== $pDef->region());
check('L2 subscriber list: searchable e-mail, name, status, consent; sorts email / name / consent; default email ascending',
    $sDef->searchKeys() === ['f_email', 'f_name', 'f_status', 'f_consent'] && array_values($sDef->sorts()) === ['email', 'name', 'consent']
    && ($st = $sDef->read([]))->sort === 'email' && !$st->descending, json_encode([$sDef->searchKeys(), $sDef->sorts()]));
check('L3 Sperrliste: searchable e-mail and reason; sorts email / since; default since, newest first',
    $pDef->searchKeys() === ['f_email', 'f_reason'] && array_values($pDef->sorts()) === ['email', 'since']
    && ($pt = $pDef->read([]))->sort === 'since' && $pt->descending, json_encode([$pDef->searchKeys(), $pDef->sorts()]));
$status = SubscriberListing::statusParser();
check('L4 status in words → key: «aktiv», «Unz» (prefix, any case), «abgemeldet»; an unknown word → null',
    $status('aktiv') === 'active' && $status('Unz') === 'undeliverable' && $status('abgemeldet') === 'unsubscribed' && $status('weg') === null && $status(' ') === null);
$reason = SuppressionListing::reasonParser();
check('L5 reason in words → key; unknown → null', $reason('abg') === 'unsubscribed' && $reason('UNZUSTELLBAR') === 'undeliverable' && $reason('x') === null);
$ss = SubscriberListing::search($sDef->read(['f_email' => 'muster', 'f_status' => 'unz', 'f_consent' => 'Markt', 'sort' => 'consent', 'dir' => 'desc']));
check('L6 the subscriber search object carries every parsed criterion and the sort',
    $ss instanceof SubscriberSearch && $ss->email === 'muster' && $ss->status === 'undeliverable' && $ss->consent === 'Markt' && $ss->name === null && $ss->sort === 'consent',
    json_encode($ss));
$bad = $sDef->read(['f_status' => 'weg']);
check('L7 an unknown status marks the field invalid and narrows nothing', $bad->isInvalid('f_status') && SubscriberListing::search($bad)->status === null);
$ps = SuppressionListing::search($pDef->read(['f_reason' => 'unzu']));
check('L8 the Sperrliste search object: reason undeliverable, sort since descending', $ps instanceof SuppressionSearch && $ps->reason === 'undeliverable' && $ps->sort === 'since' && $ps->descending);
check('L9 the search objects refuse an unknown status / sort (the repository never interprets input)',
    caught(fn() => new SubscriberSearch(status: 'gone'), \InvalidArgumentException::class) !== null
    && caught(fn() => new SubscriberSearch(sort: 'id; DROP'), \InvalidArgumentException::class) !== null
    && caught(fn() => new SuppressionSearch(sort: 'x'), \InvalidArgumentException::class) !== null);

// ── I. reading an import ─────────────────────────────────────────────────

echo "I. Import reading (paste, CSV, rows carried by the form)\n";
$paste = SubscriberImport::readPaste(implode("\n", [
    'E-Mail, Name',
    'Anna.Muster@Example.ch, Anna Muster',
    '',
    "beat@example.ch\tBeat\tKeller",
    'carla@example.ch; Carla Rossi; fr',
    'Dora Duss <dora@example.ch>',
    'mailto:eva@example.ch',
    'kein-at-zeichen, Fritz',
]), 'de', $languages);
$emails = array_column($paste, 'email');
check('I1 paste: a header line skipped, empty lines skipped, the line numbers kept (line 2 = the first address)',
    count($paste) === 6 && $paste[0]['line'] === 2 && $paste[5]['line'] === 8, json_encode(array_column($paste, 'line')));
check('I2 paste: addresses lower-cased and trimmed; «Name <address>»; mailto: dropped; an invalid one kept for the preview',
    $emails === ['anna.muster@example.ch', 'beat@example.ch', 'carla@example.ch', 'dora@example.ch', 'eva@example.ch', 'kein-at-zeichen'], json_encode($emails));
check('I3 paste: the name after a comma / tab / semicolon (tab cells joined by a space), from «Name <…>»',
    $paste[0]['name'] === 'Anna Muster' && $paste[1]['name'] === 'Beat Keller' && $paste[2]['name'] === 'Carla Rossi' && $paste[3]['name'] === 'Dora Duss',
    json_encode(array_column($paste, 'name')));
check('I4 paste: a known language as the last field is the line\'s own; the others get the window\'s language',
    $paste[2]['language'] === 'fr' && $paste[0]['language'] === 'de' && $paste[3]['language'] === 'de');
check('I5 paste: an unknown window language → empty (the installation default)', SubscriberImport::readPaste('a@example.ch', 'xx', $languages)[0]['language'] === '');
$many = caught(fn() => SubscriberImport::readPaste(str_repeat("x@example.ch\n", SubscriberImport::MAX_ROWS + 1), 'de', $languages), SubscriberRefused::class);
check('I6 paste: more than 10\'000 lines refused on the field «text» with Swiss grouping',
    $many?->field === 'text' && str_contains($many->getMessage(), "10'000"), (string) $many?->getMessage());

$csv = SubscriberImport::readCsv("\xEF\xBB\xBF" . "Vorname;Nachname;E-Mail-Adresse;Sprache;Anrede;Brief-Anrede\r\nAnna;Muster;ANNA@example.ch;FR;Frau;Liebe Anna\r\n;;;;;\r\nBeat;;beat@example.ch;it;Herr;\r\n\"Rossi; Carla\";;carla@example.ch;;;\r\n", $languages);
check('I7 CSV: BOM stripped, «;» detected, the header decides (E-Mail-Adresse, Vorname + Nachname, Sprache), other columns ignored, an empty row skipped',
    array_column($csv, 'email') === ['anna@example.ch', 'beat@example.ch', 'carla@example.ch'] && $csv[0]['name'] === 'Anna Muster' && $csv[0]['language'] === 'fr',
    json_encode($csv));
check('I8 CSV: the line number is the file\'s record (header = 1), a quoted delimiter stays in the cell',
    $csv[0]['line'] === 2 && $csv[1]['line'] === 4 && $csv[2]['name'] === 'Rossi; Carla', json_encode(array_column($csv, 'line')));
check('I9 CSV: an unknown language («it») → empty with a note, no language → empty without a note',
    $csv[1]['language'] === '' && $csv[1]['langNote'] === 'it' && $csv[2]['language'] === '' && $csv[2]['langNote'] === '');
check('I9a CSV: the column «Briefanrede» is read, «Anrede» (Frau, Herr) is not taken for it; the pasted lines carry none',
    array_column($csv, 'letter') === ['Liebe Anna', '', ''] && array_unique(array_column($paste, 'letter')) === [''], json_encode($csv, JSON_UNESCAPED_UNICODE));
$win = SubscriberImport::readCsv(mb_convert_encoding("Name,Email\nJürg Müller,juerg@example.ch\n", 'Windows-1252', 'UTF-8'), $languages);
check('I10 CSV: a Windows-1252 export (Excel) is read as UTF-8, «,» detected, column «Name» wins', $win[0]['name'] === 'Jürg Müller' && $win[0]['email'] === 'juerg@example.ch', json_encode($win));
$noMail = caught(fn() => SubscriberImport::readCsv("Name;Telefon\nAnna;123\n", $languages), SubscriberRefused::class);
$empty  = caught(fn() => SubscriberImport::readCsv("E-Mail;Name\n", $languages), SubscriberRefused::class);
check('I11 CSV: no e-mail column / no address refused on the field «file»',
    $noMail?->field === 'file' && str_contains($noMail->getMessage(), 'Spalte «E-Mail»') && $empty?->field === 'file' && str_contains($empty->getMessage(), 'keine Adressen'));
$carried = SubscriberImport::encodeRows($csv);
check('I12 the rows carried by the form round-trip', SubscriberImport::decodeRows($carried, $languages) === $csv);
$tampered = base64_encode((string) json_encode([[2, 'a@example.ch', 'A', 'xx', '', '']]));
$wrongShape = base64_encode((string) json_encode([['2', 'a@example.ch', 'A', 'de', '', '']]));
check('I13 carried rows are untrusted: garbage or another shape refused (file); a language outside the installation becomes the default (empty)',
    caught(fn() => SubscriberImport::decodeRows('%%%', $languages), SubscriberRefused::class)?->field === 'file'
    && caught(fn() => SubscriberImport::decodeRows($wrongShape, $languages), SubscriberRefused::class)?->field === 'file'
    && SubscriberImport::decodeRows($tampered, $languages)[0]['language'] === '');
check('I14 isEmail(): the outbox\'s rule — a plain address yes, no «@» / empty / over 254 no',
    SubscriberImport::isEmail('a@example.ch') && !SubscriberImport::isEmail('kein-at-zeichen') && !SubscriberImport::isEmail('')
    && !SubscriberImport::isEmail(str_repeat('a', 250) . '@example.ch'));

// ── P. the preview's sentences ───────────────────────────────────────────

echo "P. Preview (sentences, button, fingerprint)\n";
$newRows = static fn(int $n): array => array_map(static fn(int $i): array => ['line' => $i + 2, 'email' => "n{$i}@example.ch", 'name' => '', 'language' => 'de'], range(0, $n - 1));
$board   = new ImportPreview(415, $newRows(409), 2, 3, 1, 0, []);
check('P1 the board\'s line: «409 neu · 2 schon Abonnent · 3 auf der Sperrliste (bleiben gesperrt) · 1 ungültig»',
    $board->countLine() === '409 neu · 2 schon Abonnent · 3 auf der Sperrliste (bleiben gesperrt) · 1 ungültig', $board->countLine());
check('P2 «415 Zeilen gelesen», the button «409 Abonnenten übernehmen»', $board->readLine() === '415 Zeilen gelesen' && $board->submitLabel() === '409 Abonnenten übernehmen');
$one = new ImportPreview(1, [], 0, 1, 0, 2, []);
check('P3 zeros left out except «neu»; one blocked «bleibt gesperrt»; «doppelt»; «1 Zeile gelesen»',
    $one->countLine() === '0 neu · 1 auf der Sperrliste (bleibt gesperrt) · 2 doppelt' && $one->readLine() === '1 Zeile gelesen', $one->countLine());
check('P4 singular button «1 Abonnent übernehmen»; Swiss grouping 1\'284', (new ImportPreview(1, $newRows(1), 0, 0, 0, 0, []))->submitLabel() === '1 Abonnent übernehmen' && ImportPreview::number(1284) === "1'284");
check('P5 the fingerprint: same new rows → same; another name / language / address / Briefanrede → another; the other buckets do not count',
    $board->fingerprint() === (new ImportPreview(999, $newRows(409), 0, 0, 0, 0, []))->fingerprint()
    && $board->fingerprint() !== (new ImportPreview(415, $newRows(408), 2, 3, 1, 0, []))->fingerprint()
    && (new ImportPreview(1, [['line' => 2, 'email' => 'a@x.ch', 'name' => 'A', 'language' => 'de']], 0, 0, 0, 0, []))->fingerprint()
        !== (new ImportPreview(1, [['line' => 2, 'email' => 'a@x.ch', 'name' => 'A', 'language' => 'fr']], 0, 0, 0, 0, []))->fingerprint()
    && (new ImportPreview(1, [['line' => 2, 'email' => 'a@x.ch', 'name' => 'A', 'language' => 'de', 'letter' => 'Liebe A']], 0, 0, 0, 0, []))->fingerprint()
        !== (new ImportPreview(1, [['line' => 2, 'email' => 'a@x.ch', 'name' => 'A', 'language' => 'de', 'letter' => '']], 0, 0, 0, 0, []))->fingerprint());

// ── T. templates ─────────────────────────────────────────────────────────

echo "T. Templates (render, window ids, help sections)\n";
$policy = new UploadPolicy(endpoint: SubscribersLayout::BASE . '/import?mode=csv', field: 'file', multiple: false, accept: ['.csv', '.txt'],
    maxBytes: SubscriberImport::MAX_BYTES, onConflict: UploadPolicy::CONFLICT_ERROR, shape: 'field', label: 'CSV-Datei hierher ziehen oder', hint: 'Spalten E-Mail, Name, Sprache, Briefanrede — erkannt an der Kopfzeile');
$importForm = ['text' => "a@example.ch\nb@example.ch", 'language' => 'de', 'consent_source' => 'Markt 2026', 'csv_rows' => '', 'csv_name' => ''];
$imp = $page('import', ['mode' => 'paste', 'form' => $importForm, 'preview' => $board, 'notice' => '', 'errors' => [], 'languages' => $languages,
    'uploadPolicy' => $policy, 'window' => true, 'origin' => 'region:x']);
$actionsAt = strpos($imp, 'z77-form-actions');
check('T1 import window: data-window id, multipart POST to import?mode=paste, the action row before the fields',
    str_contains($imp, 'data-window="newsletter-subscriber-import"') && str_contains($imp, 'enctype="multipart/form-data"')
    && str_contains($imp, 'action="' . SubscribersLayout::BASE . '/import?mode=paste"') && $actionsAt !== false && $actionsAt < (int) strpos($imp, 'name="text"'));
check('T2 import with a preview: the green «409 Abonnenten übernehmen» (op=apply) first, «Prüfen» (op=check) beside it, the fingerprint, the counts',
    preg_match('#<button type="submit" class="be-btn be-btn--confirm" name="op" value="apply">409 Abonnenten übernehmen</button>#', $imp) === 1
    && str_contains($imp, 'name="op" value="check">Prüfen</button>') && str_contains($imp, 'name="fingerprint" value="' . $board->fingerprint() . '"')
    && str_contains($imp, '<span data-import-counts>409 neu · 2 schon Abonnent'));
$impEmpty = $page('import', ['mode' => 'csv', 'form' => ['csv_name' => 'liste.csv', 'csv_rows' => 'abc'] + $importForm, 'preview' => null, 'notice' => '',
    'errors' => ['consent_source' => 'Bitte angeben.'], 'languages' => $languages, 'uploadPolicy' => $policy, 'window' => true, 'origin' => 'page']);
check('T3 import CSV tab without a preview: only «Prüfen», the upload field, the carried rows and «Gelesen: liste.csv», the field error, no language select',
    !str_contains($impEmpty, 'value="apply"') && str_contains($impEmpty, 'name="file"') && str_contains($impEmpty, 'name="csv_rows" value="abc"')
    && str_contains($impEmpty, 'Gelesen: liste.csv') && str_contains($impEmpty, 'Bitte angeben.') && !str_contains($impEmpty, 'name="language"')
    && str_contains($impEmpty, 'aria-current="page">CSV-Datei</a>'));
$notes = array_map(static fn(int $i): string => "Zeile {$i}: x", range(1, 25));
$impNotes = $page('import', ['mode' => 'paste', 'form' => $importForm, 'preview' => new ImportPreview(25, [], 0, 25, 0, 0, $notes), 'notice' => 'Geändert.',
    'errors' => [], 'languages' => $languages, 'uploadPolicy' => $policy, 'window' => false, 'origin' => 'page']);
check('T4 nothing new: no «übernehmen»; 20 notes, then «… und 5 weitere»; the notice; as a page the title',
    !str_contains($impNotes, 'value="apply"') && substr_count($impNotes, '<li>Zeile ') === 20 && str_contains($impNotes, '… und 5 weitere')
    && str_contains($impNotes, 'Geändert.') && str_contains($impNotes, 'be-list__section-title'));
$newForm = ['email' => '', 'name' => '', 'letter_salutation' => '', 'language' => 'de', 'consent_source' => '', 'consent_at' => '2026-12-05T10:00'];
$edit = $page('edit', ['subscriber' => null, 'suppression' => null, 'form' => $newForm, 'errors' => ['email' => 'Keine gültige E-Mail-Adresse.'],
    'languages' => $languages, 'entityCsrf' => '', 'window' => true, 'origin' => 'region:r']);
check('T5 subscriber window (new): id, POST to /add, «Anlegen», the six fields editable, the field error with the «1 Fehler» link',
    str_contains($edit, 'data-window="newsletter-subscriber-edit"') && str_contains($edit, 'action="' . SubscribersLayout::BASE . '/add"')
    && str_contains($edit, '>Anlegen</button>') && !str_contains($edit, 'readonly') && substr_count($edit, 'data-z77-field-wrapper') === 6
    && str_contains($edit, 'Keine gültige E-Mail-Adresse.') && str_contains($edit, 'newsletter-subscriber-email'));
$act = $page('act', ['listRegion' => 'region-x']);
check('T6 action cell: split picker — «+ Abonnent» opens the window, ▾ holds «Adressen einfügen / CSV importieren …»',
    str_contains($act, 'be-shell-add--split') && str_contains($act, 'data-window-open="' . SubscribersLayout::BASE . '/add"')
    && str_contains($act, 'Adressen einfügen / CSV importieren …') && str_contains($act, SubscribersLayout::BASE . '/import'), $act);
$bar = $page('toolbar', ['subscriberTab' => 'blocked']);
check('T7 toolbar: the tabs «Abonnenten» · «Sperrliste», the current one active',
    str_contains($bar, '>Abonnenten</a>') && preg_match('#is-active" href="[^"]*/blocked" aria-current="page">Sperrliste#', $bar) === 1, $bar);
$conf = $page('confirm', ['confirm' => ['kind' => 'unsubscribe', 'mask' => 'newsletter-subscriber-unsubscribe', 'entity' => 'newsletterSubscriber:7',
    'title' => 'Abonnent abmelden', 'email' => 'a@example.ch', 'submit' => 'Abmelden', 'danger' => true, 'action' => SubscribersLayout::BASE . '/confirm-unsubscribe?id=7',
    'entityCsrf' => 'tok'], 'window' => true, 'origin' => 'region:r']);
check('T8 confirmation: a window, the question names the address and who takes it back, red «Abmelden» at the bottom, the entity token',
    str_contains($conf, 'data-window="newsletter-subscriber-unsubscribe"') && str_contains($conf, '«a@example.ch» abmelden?')
    && str_contains($conf, 'nur der Empfänger selbst') && str_contains($conf, 'z77-form-actions--end') && str_contains($conf, 'be-btn--danger')
    && str_contains($conf, 'name="entity_csrf" value="tok"'));
$helpSections = static function (string $name) use ($package): array {
    preg_match_all('/data-help-field="([a-z_]+)"/', (string) file_get_contents($package . '/res/view/templates/' . SubscribersLayout::TPL . '/' . $name . '.help.tpl.php'), $m);
    return $m[1];
};
check('T9 help: every field of the subscriber window has its section', $helpSections('edit') === ['email', 'name', 'letter_salutation', 'language', 'consent_source', 'consent_at'], json_encode($helpSections('edit')));
check('T10 help: every field of the import window has its section (text, file, consent_source, language)',
    $helpSections('import') === ['text', 'file', 'consent_source', 'language'], json_encode($helpSections('import')));
check('T11 help of the list: no field sections, the Sperrliste rule («nur der Empfänger selbst») is there',
    $helpSections('list') === [] && str_contains((string) file_get_contents($package . '/res/view/templates/' . SubscribersLayout::TPL . '/list.help.tpl.php'), 'nur der Empfänger selbst'));

// ── H. the backend host ──────────────────────────────────────────────────

echo "H. Backend host\n";
$host = 'Z77\\Module\\Backend\\Ui\\Controllers\\Newsletter\\NewsletterSubscribersController';
$hostFile = $root . '/packages/module-backend/src/Ui/Controllers/Newsletter/NewsletterSubscribersController.php';
if (!class_exists($host, false) && is_file($hostFile)) {
    require_once $hostFile;
}
check('H1 the host is declared (the trait exists) and uses SubscribersControllerTrait', class_exists($host, false) && in_array(SubscribersControllerTrait::class, class_uses($host), true));
$csrfMissing = [];
foreach (['addAction', 'editAction', 'importAction', 'confirmUnsubscribeAction', 'confirmDeleteAction', 'confirmReleaseAction'] as $method) {
    if ((new \ReflectionMethod(SubscribersControllerTrait::class, $method))->getAttributes(Csrf::class) === []) {
        $csrfMissing[] = $method;
    }
}
check('H2 every action that writes carries #[Csrf]', $csrfMissing === [], implode(', ', $csrfMissing));
$layoutConfig = require $root . '/packages/module-backend/src/Ui/Config/Newsletter/newsletterSubscribersControllerConfig.inc.php';
check('H3 the host\'s layout config delegates to SubscribersLayout::config()', $layoutConfig === SubscribersLayout::config());

// ── the database sections ────────────────────────────────────────────────

$credentials = [
    'host'     => getenv('Z77_TEST_DB_HOST') ?: 'localhost',
    'user'     => getenv('Z77_TEST_DB_USER') ?: 'z77test',
    'password' => getenv('Z77_TEST_DB_PASSWORD') ?: '',
];
if ($credentials['password'] === '') {
    $file = rtrim((string) (getenv('USERPROFILE') ?: getenv('HOME')), '/\\') . '/.z77/mariadb.txt';
    foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
        if (str_starts_with($line, $credentials['user'] . '=')) {
            $credentials['password'] = substr($line, strlen($credentials['user']) + 1);
        }
    }
}
if ($credentials['password'] === '') {
    echo "A. Database — SKIPPED (no z77test password: %USERPROFILE%\\.z77\\mariadb.txt or Z77_TEST_DB_PASSWORD)\n";
    echo "\n{$pass} passed, {$fail} failed\n";
    exit($fail === 0 ? 0 : 1);
}

$dbName = 'z77test_' . bin2hex(random_bytes(4));
$admin  = DriverManager::getConnection([
    'driver' => 'pdo_mysql', 'host' => $credentials['host'],
    'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$admin->executeStatement("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$cleanup['db'] = [$admin, $dbName];
$write('config/client/database.inc.php', '<?php return ' . var_export([
    'host' => $credentials['host'], 'port' => null, 'name' => $dbName,
    'user' => $credentials['user'], 'password' => $credentials['password'],
], true) . ';');
$em = $wireDi();
$db = DriverManager::getConnection(['driver' => 'pdo_mysql', 'dbname' => $dbName] + [
    'host' => $credentials['host'], 'user' => $credentials['user'], 'password' => $credentials['password'],
]);

// ── A. the migration ─────────────────────────────────────────────────────

echo "A. Migration\n";
$app = MigrationsApplication::create(
    DoctrineBootstrap::buildEntityManager(),
    MigrationDirectories::collect(DI::getModuleManager(), DI::getFileFinder()),
    DI::getCacheManager()->generatedPhp(),
    MigrationDirectories::missing(DI::getModuleManager(), DI::getFileFinder())
);
$app->setAutoExit(false);
$out  = new BufferedOutput();
$code = $app->run(new ArrayInput(['command' => 'migrate', '--no-interaction' => true]), $out);
check('A1 migrate exits 0 and creates newsletter_subscriber / newsletter_suppression' . ($code !== 0 ? ': ' . trim($out->fetch()) : ''),
    $code === 0 && count(array_intersect(['newsletter_subscriber', 'newsletter_suppression'], array_map('strtolower', $db->createSchemaManager()->listTableNames()))) === 2);

$em    = $wireDi();
$list  = SubscriberList::create();
$now   = new DateTimeImmutable('2026-12-05 10:00:00');
$later = new DateTimeImmutable('2026-12-05 11:00:00');
$subscriberRow = fn(string $email): ?array => $db->fetchAssociative('SELECT * FROM newsletter_subscriber WHERE email = ?', [$email]) ?: null;
$suppressionRow = fn(string $email): ?array => $db->fetchAssociative('SELECT * FROM newsletter_suppression WHERE email = ?', [$email]) ?: null;
$suppress = function (string $email, string $reason, string $origin) use (&$em, $now): void {
    $em->persist(new NewsletterSuppression($email, $reason, $origin, $now));
    $em->flush();
};

// ── S. the operator's steps ──────────────────────────────────────────────

echo "S. Subscriber steps (add, change, unsubscribe, delete, release)\n";
check('S1 create(): the installation\'s languages and default', $list->languages === ['de', 'fr'] && $list->defaultLanguage === 'de');
$anna = $list->add(' Anna@Example.ch ', 'Anna Muster', 'fr', 'Anmeldeliste Markt Schwyz 2026', new DateTimeImmutable('2026-11-28 09:30'), 'max.muster', $now);
$row  = $subscriberRow('anna@example.ch');
check('S2 add: lower-cased address, name, language, consent source and the given time, active, created by the actor',
    $row !== null && $row['name'] === 'Anna Muster' && $row['language'] === 'fr' && $row['consent_source'] === 'Anmeldeliste Markt Schwyz 2026'
    && str_starts_with((string) $row['consent_at'], '2026-11-28 09:30') && $row['state'] === 'active' && $row['created_by'] === 'max.muster', json_encode($row));
$list->add('beat@example.ch', '', 'de', 'Telefon', null, 'max.muster', $now);
check('S3 add without a consent time: the time is now', str_starts_with((string) $subscriberRow('beat@example.ch')['consent_at'], '2026-12-05 10:00'));
// A contact's marketing record that was never asked (marketing-record-bauplan stage 3).
$neverAsked = static function (string $email) use ($db): int {
    $db->insert('newsletter_subscriber', ['email' => $email, 'name' => 'Aus dem Kontakt', 'first_name' => 'Kora', 'language' => 'fr', 'letter_salutation' => 'Liebe Kora', 'state' => 'never_asked',
        'consent_source' => '', 'created_at' => '2026-12-01 08:00:00', 'created_by' => 'marketing:contacts', 'updated_at' => '2026-12-01 08:00:00']);
    return (int) $db->lastInsertId();
};
$koraId = $neverAsked('kora@example.ch');
$kora   = $list->add('Kora@example.ch', '', 'de', 'Telefon', null, 'max.muster', $now);
$row    = $subscriberRow('kora@example.ch');
check('S3a add for an address whose record was never asked: the yes is recorded on THAT record — active with consent source and time, name, language and Briefanrede as typed (also empty); its first name and who created it stay',
    (int) $row['id'] === $koraId && $kora->getId() === $koraId && $kora->getState() === 'active' && $kora->getName() === '' && $row['state'] === 'active' && $row['consent_source'] === 'Telefon'
    && str_starts_with((string) $row['consent_at'], '2026-12-05 10:00') && [$row['name'], $row['language'], $row['letter_salutation'], $row['first_name'], $row['created_by']] === ['', 'de', '', 'Kora', 'marketing:contacts'], json_encode($row));
$records   = MarketingRecords::create();
$activeRow = $subscriberRow('kora@example.ch');
$again     = $records->recordConsent('KORA@example.ch', 'Andere', 'fr', 'Messe', $later, 'x', $later, 'Hallo');
$db->update('newsletter_subscriber', ['state' => 'unsubscribed', 'refused_source' => 'newsletter:3'], ['id' => $koraId]);
$refusedRow = $subscriberRow('kora@example.ch');
check('S3b recordConsent() never touches a record with an answer: false for an active and for an unsubscribed one, not a column changed',
    $again === false && $refusedRow === array_replace($activeRow, ['state' => 'unsubscribed', 'refused_source' => 'newsletter:3'])
    && $records->recordConsent('kora@example.ch', 'Andere', 'fr', 'Messe', $later, 'x', $later) === false && $subscriberRow('kora@example.ch') === $refusedRow, json_encode($refusedRow));
$write('holder.php', <<<'PHP'
<?php
// argv: repository, installation, e-mail — another operator: subscribes the address, commits a second later.
require $argv[1] . '/vendor/autoload.php';
$c  = require $argv[2] . '/config/client/database.inc.php';
$db = \Doctrine\DBAL\DriverManager::getConnection(['driver' => 'pdo_mysql', 'host' => $c['host'], 'user' => $c['user'], 'password' => $c['password'], 'dbname' => $c['name']]);
$db->beginTransaction();
$db->executeStatement("INSERT INTO newsletter_subscriber (email, name, language, state, consent_source, created_at, created_by, updated_at) VALUES (?, 'Schneller', 'de', 'active', 'Messe', NOW(), 'x', NOW()) ON DUPLICATE KEY UPDATE state = 'active', name = 'Schneller'", [$argv[3]]);
echo "ready\n";
usleep(1000000);
$db->commit();
PHP);
/** Runs $fn while another process has subscribed $email and not yet committed — $fn cannot see it before it writes. */
$meanwhile = static function (string $email, callable $fn) use ($base, $root): mixed {
    $proc = proc_open([PHP_BINARY, $base . '/holder.php', $root, $base, $email], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
    $said = trim((string) fgets($pipes[1]));
    $out  = $said === 'ready' ? $fn() : $said;
    stream_get_contents($pipes[1]);
    proc_close($proc);
    return $out;
};
$neverAsked('lena@example.ch');
$lost = $meanwhile('lena@example.ch', static fn() => caught(static fn() => $list->add('lena@example.ch', 'Lena', 'de', 'Telefon', null, 'max.muster', $now), SubscriberRefused::class));
check('S3c someone else subscribes the same address in the same moment: refused «Ist schon Abonnent.» on the address, the other one\'s row stays',
    $lost instanceof SubscriberRefused && $lost->field === 'email' && $lost->getMessage() === 'Ist schon Abonnent.' && $subscriberRow('lena@example.ch')['name'] === 'Schneller',
    is_string($lost) ? $lost : json_encode($subscriberRow('lena@example.ch')));
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email IN ('kora@example.ch', 'lena@example.ch')");
$refused = fn(string $email, string $consent = 'Q', ?DateTimeImmutable $at = null, string $lang = 'de'): ?SubscriberRefused
    => caught(fn() => $list->add($email, '', $lang, $consent, $at, 'max.muster', $now), SubscriberRefused::class);
check('S4 add refuses: no / an invalid address (email), no consent source (consent_source), a consent in the future (consent_at), an unknown language (language)',
    $refused('')?->field === 'email' && $refused('nope')?->field === 'email' && $refused('c@example.ch', ' ')?->field === 'consent_source'
    && $refused('c@example.ch', 'Q', $later)?->field === 'consent_at' && $refused('c@example.ch', 'Q', null, 'it')?->field === 'language'
    && $subscriberRow('c@example.ch') === null);
check('S5 add refuses an address that is a subscriber already (any case) — «Ist schon Abonnent.»', $refused('ANNA@example.ch')?->getMessage() === 'Ist schon Abonnent.');
$suppress('weg@example.ch', NewsletterSuppression::REASON_UNSUBSCRIBED, 'newsletter:1');
$suppress('kaputt@example.ch', NewsletterSuppression::REASON_UNDELIVERABLE, 'newsletter:1');
check('S6 add refuses a Sperrliste address: unsubscribed → only the recipient takes it back; undeliverable → first «Von der Sperrliste nehmen …»; nothing written',
    str_contains((string) $refused('weg@example.ch')?->getMessage(), 'nur der Empfänger selbst')
    && str_contains((string) $refused('kaputt@example.ch')?->getMessage(), 'Von der Sperrliste nehmen') && $subscriberRow('weg@example.ch') === null);

$changed = $list->change((int) $anna->getId(), ' Anna M. ', 'de', $later);
$row     = $subscriberRow('anna@example.ch');
check('S7 change: name and language, updated_at; address and consent untouched', $row['name'] === 'Anna M.' && $row['language'] === 'de'
    && str_starts_with((string) $row['updated_at'], '2026-12-05 11:00') && $row['consent_source'] === 'Anmeldeliste Markt Schwyz 2026' && $row['email'] === 'anna@example.ch');
$kept = $list->change((int) $anna->getId(), 'Anna M.', 'de', $later, ' Liebe Anna ')->getLetterSalutation();
$list->change((int) $anna->getId(), 'Anna M.', 'de', $later);
$keptRow = $subscriberRow('anna@example.ch')['letter_salutation'];
$list->change((int) $anna->getId(), 'Anna M.', 'de', $later, '');
check('S7a change: the Briefanrede is written trimmed, stays when none is given (null), and can be emptied',
    $row['letter_salutation'] === '' && $kept === 'Liebe Anna' && $keptRow === 'Liebe Anna' && $subscriberRow('anna@example.ch')['letter_salutation'] === '');
check('S8 change refuses an unknown language and an unknown subscriber',
    caught(fn() => $list->change((int) $anna->getId(), 'A', 'it', $later), SubscriberRefused::class)?->field === 'language'
    && caught(fn() => $list->change(999999, 'A', 'de', $later), SubscriberRefused::class) !== null);

$em = $wireDi();
$list = SubscriberList::create();
SubscribersHarnessListener::$heard = [];
$beatId = (int) $subscriberRow('beat@example.ch')['id'];
$first  = $list->unsubscribe($beatId, $later);
$sup    = $suppressionRow('beat@example.ch');
check('S9 unsubscribe: Sperrliste `unsubscribed` origin `backend`, the subscriber `unsubscribed` with its time',
    $first && $sup !== null && $sup['reason'] === 'unsubscribed' && $sup['origin'] === 'backend'
    && $subscriberRow('beat@example.ch')['state'] === 'unsubscribed' && str_starts_with((string) $subscriberRow('beat@example.ch')['unsubscribed_at'], '2026-12-05 11:00'));
check('S10 unsubscribe: the `unsubscribed` event once, without a newsletter; a second unsubscribe changes nothing and announces nothing',
    !$list->unsubscribe($beatId, $later) && SubscribersHarnessListener::$heard === ['beat@example.ch|-'], json_encode(SubscribersHarnessListener::$heard));
check('S10a the subscriber row keeps where the «no» came from: `refused_source` `backend`, the same after the second unsubscribe; an active one has none',
    $subscriberRow('beat@example.ch')['refused_source'] === 'backend' && $subscriberRow('anna@example.ch')['refused_source'] === '');
$list->add('dora@example.ch', 'Dora', 'de', 'Q', null, 'max.muster', $now);
$suppress('dora@example.ch', NewsletterSuppression::REASON_UNDELIVERABLE, 'newsletter:2');
$doraId = (int) $subscriberRow('dora@example.ch')['id'];
check('S11 delete: the subscriber row goes, a Sperrliste row of the address stays',
    $list->delete($doraId) === 'dora@example.ch' && $subscriberRow('dora@example.ch') === null && $suppressionRow('dora@example.ch')['reason'] === 'undeliverable');
// The project's fields of a marketing record (marketing-record-bauplan stage 2): no foreign keys, the delete takes the child rows along.
$withFields = new MarketingRecords($em, QueuedMails::create(), new MarketingLists(['recipes' => 'Rezepte'], ['birthday' => 'Geburtstag'], ['monthly' => 'Monatlich']));
$list->add('finn@example.ch', '', 'de', 'Q', null, 'max.muster', $now);
$list->add('gina@example.ch', '', 'de', 'Q', null, 'max.muster', $now);
$finnId = (int) $subscriberRow('finn@example.ch')['id'];
$ginaId = (int) $subscriberRow('gina@example.ch')['id'];
foreach ([$finnId, $ginaId] as $withId) { $withFields->setFields($withId, 'monthly', ['birthday' => new DateTimeImmutable('1980-01-01')], ['recipes'], $now); }
$childRows = static fn(int $id): array => [(int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_subscriber_date WHERE subscriber_id = ?', [$id]), (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_subscriber_interest WHERE subscriber_id = ?', [$id])];
$finnBefore = $childRows($finnId);
$db->executeStatement('CREATE TABLE harness_refuse (interest_id INT NOT NULL, FOREIGN KEY (interest_id) REFERENCES newsletter_subscriber_interest (id)) ENGINE = InnoDB');
$db->executeStatement('INSERT INTO harness_refuse SELECT id FROM newsletter_subscriber_interest WHERE subscriber_id = ?', [$finnId]);
$finnFailed = caught(fn() => $list->delete($finnId), \Throwable::class) !== null;
$db->executeStatement('DROP TABLE harness_refuse');
$finnKept = $subscriberRow('finn@example.ch') !== null && $childRows($finnId) === $finnBefore;
check('S11a delete: the record\'s dates and interests go with it, another record keeps its own; when one of them cannot be removed, record and rows all stay (one unit of work)',
    $finnBefore === [1, 1] && $finnFailed && $finnKept && $list->delete($finnId) === 'finn@example.ch' && $subscriberRow('finn@example.ch') === null
    && $childRows($finnId) === [0, 0] && $childRows($ginaId) === [1, 1] && $subscriberRow('gina@example.ch')['periodicity'] === 'monthly',
    json_encode([$finnBefore, $finnFailed, $finnKept, $childRows($finnId), $childRows($ginaId)]));
$list->delete($ginaId);

$em = $wireDi();
$list = SubscriberList::create();
$kaputtId = (int) $suppressionRow('kaputt@example.ch')['id'];
$wegId    = (int) $suppressionRow('weg@example.ch')['id'];
$released = $list->release($kaputtId);
check('S12 release: an undeliverable row goes (the address may be added again)', $released->getEmail() === 'kaputt@example.ch' && $suppressionRow('kaputt@example.ch') === null
    && $list->refusalFor('kaputt@example.ch') === null);
check('S13 release refuses an `unsubscribed` row (only the recipient takes it back) and an unknown one',
    str_contains((string) caught(fn() => $list->release($wegId), SubscriberRefused::class)?->getMessage(), 'nur der Empfänger selbst')
    && caught(fn() => $list->release(999999), SubscriberRefused::class) !== null && $suppressionRow('weg@example.ch') !== null);
// beat unsubscribed; then «Adresse sperren» widened his row to undeliverable — a row from BEFORE
// the flag `unsubscribed` (migration Version20261205160000): only the subscriber's state knows.
$db->executeStatement("UPDATE newsletter_suppression SET reason = 'undeliverable', origin = 'newsletter:3', unsubscribed = 0 WHERE email = 'beat@example.ch'");
$em = $wireDi();
$list = SubscriberList::create();
$list->release((int) $suppressionRow('beat@example.ch')['id']);
$sup = $suppressionRow('beat@example.ch');
check('S14 release of a widened row whose subscriber is unsubscribed: the address stays on the Sperrliste as `unsubscribed`',
    $sup !== null && $sup['reason'] === 'unsubscribed' && str_contains((string) $list->refusalFor('beat@example.ch'), 'abgemeldet'), json_encode($sup));
// ella unsubscribes, her subscriber row is deleted, then «Adresse sperren» widens her row: the
// flag alone keeps her «no» — the release must not free the address (owner 2026-12-05).
$list->add('ella@example.ch', '', 'de', 'Q', null, 'max.muster', $now);
$list->unsubscribe((int) $subscriberRow('ella@example.ch')['id'], $later);
$list->delete((int) $subscriberRow('ella@example.ch')['id']);
$ellaRow = $em->getRepository(NewsletterSuppression::class)->find((int) $suppressionRow('ella@example.ch')['id']);
$ellaRow->widenToUndeliverable('newsletter:4');
$em->flush();
$widened = $suppressionRow('ella@example.ch');
$em = $wireDi();
$list = SubscriberList::create();
$list->release((int) $widened['id']);
$sup = $suppressionRow('ella@example.ch');
check('S15 an unsubscribed address widened to undeliverable keeps its flag; with the subscriber row deleted the release narrows it to `unsubscribed`, never frees it',
    $widened['reason'] === 'undeliverable' && (int) $widened['unsubscribed'] === 1 && $subscriberRow('ella@example.ch') === null
    && $sup !== null && $sup['reason'] === 'unsubscribed' && (int) $sup['unsubscribed'] === 1 && $list->refusalFor('ella@example.ch') !== null, json_encode([$widened, $sup]));
// fritz is undeliverable first, then unsubscribes (the one-click of an earlier mail): the reason
// stays `undeliverable`, the flag is set; no subscriber row at all.
$suppress('fritz@example.ch', NewsletterSuppression::REASON_UNDELIVERABLE, 'newsletter:5');
$addedAgain = $em->getRepository(NewsletterSuppression::class)->addUnsubscribed('fritz@example.ch', 'newsletter:6', $later);
$flagged = $suppressionRow('fritz@example.ch');
$em = $wireDi(); // a fresh request: the persisted entity above still holds the flag as it was
$list = SubscriberList::create();
$list->release((int) $flagged['id']);
$sup = $suppressionRow('fritz@example.ch');
check('S16 an unsubscribe on an undeliverable address adds no row but sets the flag; the release narrows it to `unsubscribed`',
    $addedAgain === false && $flagged['reason'] === 'undeliverable' && (int) $flagged['unsubscribed'] === 1
    && $sup !== null && $sup['reason'] === 'unsubscribed', json_encode([$flagged, $sup]));
$nl = new Newsletter('Woche 49', SubscriberSource::KEY, NewsletterView::BASIS_OPT_IN, 'max.muster', $now);
$em->persist($nl);
$em->flush();
$lines = $list->originLines([
    ['reason' => 'unsubscribed', 'origin' => 'newsletter:' . $nl->getId()], ['reason' => 'undeliverable', 'origin' => 'newsletter:' . $nl->getId()],
    ['reason' => 'undeliverable', 'origin' => 'newsletter:99999'], ['reason' => 'unsubscribed', 'origin' => 'backend'],
    ['reason' => 'undeliverable', 'origin' => 'backend'], ['reason' => 'unsubscribed', 'origin' => 'import'], ['reason' => 'unsubscribed', 'origin' => 'api:x'],
]);
check('S15 «Herkunft» in words: the newsletter\'s title, a deleted one by number, by hand, import, anything else as stored',
    $lines === ['Abmeldelink · Newsletter «Woche 49»', '«Adresse sperren» nach Fehlschlag · Newsletter «Woche 49»', '«Adresse sperren» nach Fehlschlag · Newsletter Nr. 99999',
        'Von Hand abgemeldet', 'Von Hand gesperrt', 'Import', 'api:x'], json_encode($lines, JSON_UNESCAPED_UNICODE));

// ── M. the import against the database ───────────────────────────────────

echo "M. Import (check, apply, idempotent, changed, Sperrliste)\n";
$em     = $wireDi();
$import = SubscriberImport::create();
$rows   = SubscriberImport::readPaste(implode("\n", [
    'neu1@example.ch, Neu Eins',
    'NEU2@example.ch, Neu Zwei, fr',
    'anna@example.ch, Anna',           // already a subscriber
    'weg@example.ch',                  // Sperrliste unsubscribed
    'dora@example.ch',                 // Sperrliste undeliverable (subscriber deleted)
    'beat@example.ch',                 // subscriber unsubscribed (+ Sperrliste)
    'falsch',                          // invalid
    'neu1@example.ch, Doppelt',        // duplicate in the import
]), 'de', $languages);
$preview = $import->check($rows);
check('M1 the buckets: 2 neu · 1 schon Abonnent · 3 auf der Sperrliste · 1 ungültig · 1 doppelt; 8 lines read',
    $preview->countLine() === '2 neu · 1 schon Abonnent · 3 auf der Sperrliste (bleiben gesperrt) · 1 ungültig · 1 doppelt' && $preview->read === 8, $preview->countLine());
check('M2 the notes name each skipped line: the Sperrliste address with its reason «bleibt gesperrt», the invalid one, the duplicate with its first line',
    in_array('Zeile 4: weg@example.ch steht auf der Sperrliste (abgemeldet) — bleibt gesperrt', $preview->notes, true)
    && in_array('Zeile 5: dora@example.ch steht auf der Sperrliste (unzustellbar) — bleibt gesperrt', $preview->notes, true)
    && in_array('Zeile 7: «falsch» ist keine E-Mail-Adresse', $preview->notes, true)
    && in_array('Zeile 8: neu1@example.ch steht schon in Zeile 1', $preview->notes, true), json_encode($preview->notes, JSON_UNESCAPED_UNICODE));
check('M3 check writes nothing', $subscriberRow('neu1@example.ch') === null);
check('M4 apply without a consent source: refused on consent_source, nothing written',
    caught(fn() => $import->apply($rows, '  ', $preview->fingerprint(), 'max.muster', $later), SubscriberRefused::class)?->field === 'consent_source'
    && $subscriberRow('neu1@example.ch') === null);
check('M5 apply with a stale fingerprint: ImportChanged with the current preview, nothing written',
    caught(fn() => $import->apply($rows, 'Markt', 'stale', 'max.muster', $later), ImportChanged::class)?->preview->newCount() === 2 && $subscriberRow('neu1@example.ch') === null);
$written = $import->apply($rows, ' Anmeldeliste Markt 2026 ', $preview->fingerprint(), 'max.muster', $later);
$n2      = $subscriberRow('neu2@example.ch');
check('M6 apply writes exactly the 2 new: consent source trimmed, consent time = the click, the line\'s own language, the first name of a duplicate',
    $written === 2 && $n2['consent_source'] === 'Anmeldeliste Markt 2026' && str_starts_with((string) $n2['consent_at'], '2026-12-05 11:00') && $n2['language'] === 'fr'
    && $subscriberRow('neu1@example.ch')['name'] === 'Neu Eins', json_encode($n2));
check('M7 the Sperrliste addresses were NOT subscribed (re-)written: weg / dora absent, beat still unsubscribed, the Sperrliste unchanged',
    $subscriberRow('weg@example.ch') === null && $subscriberRow('dora@example.ch') === null && $subscriberRow('beat@example.ch')['state'] === 'unsubscribed'
    && $suppressionRow('weg@example.ch')['reason'] === 'unsubscribed' && $suppressionRow('dora@example.ch')['reason'] === 'undeliverable');
$again = $import->check($rows);
check('M8 idempotent: the same import again → 0 neu · 3 schon Abonnent; apply writes 0',
    $again->newCount() === 0 && $again->subscribed === 3 && $import->apply($rows, 'Markt', $again->fingerprint(), 'max.muster', $later) === 0
    && (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_subscriber') === 4, $again->countLine());
$rows2    = SubscriberImport::readPaste("neu3@example.ch\nneu4@example.ch", 'de', $languages);
$preview2 = $import->check($rows2);
$suppress('neu3@example.ch', NewsletterSuppression::REASON_UNSUBSCRIBED, 'newsletter:' . $nl->getId());   // unsubscribed meanwhile
$em = $wireDi();
$import = SubscriberImport::create();
$changedE = caught(fn() => $import->apply($rows2, 'Markt', $preview2->fingerprint(), 'max.muster', $later), ImportChanged::class);
check('M9 changed between check and apply (an address unsubscribed meanwhile): nothing written, the new preview «1 neu · 1 auf der Sperrliste»',
    $changedE?->preview->countLine() === '1 neu · 1 auf der Sperrliste (bleibt gesperrt)' && $subscriberRow('neu4@example.ch') === null, (string) $changedE?->preview->countLine());
$rows3 = SubscriberImport::decodeRows(SubscriberImport::encodeRows(SubscriberImport::readCsv("E-Mail;Name;Briefanrede\nneu6@example.ch;Nora;Liebe Nora\nanna@example.ch;Anna;Hallo Anna\n", $languages)), $languages);
$import->apply($rows3, 'Markt', $import->check($rows3)->fingerprint(), 'max.muster', $later);
$letters = [$subscriberRow('neu6@example.ch')['letter_salutation'] ?? null, $subscriberRow('anna@example.ch')['letter_salutation']];
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email = 'neu6@example.ch'");
check('M9a the import writes the Briefanrede of a NEW address; an existing subscriber stays as it is', $letters === ['Liebe Nora', ''], json_encode($letters));
$mayaId = $neverAsked('maya@example.ch');
$rows4  = SubscriberImport::readPaste("maya@example.ch, Maya Meier\nneu7@example.ch, Neu Sieben", 'de', $languages);
$check4 = $import->check($rows4);
$count4 = $import->apply($rows4, 'Markt', $check4->fingerprint(), 'max.muster', $later);
$maya   = $subscriberRow('maya@example.ch');
check('M9b an address whose marketing record was never asked counts as NEW: the import records the yes on that record, the other address gets its own',
    $check4->countLine() === '2 neu' && $count4 === 2 && (int) $maya['id'] === $mayaId && $maya['state'] === 'active' && $maya['name'] === 'Maya Meier' && $maya['language'] === 'de'
    && $maya['consent_source'] === 'Markt' && str_starts_with((string) $maya['consent_at'], '2026-12-05 11:00') && $maya['first_name'] === 'Kora' && $subscriberRow('neu7@example.ch')['state'] === 'active', json_encode([$check4->countLine(), $maya]));
$neverAsked('nils@example.ch');
$rows5 = SubscriberImport::readPaste("neu8@example.ch, Neu Acht\nnils@example.ch, Nils", 'de', $languages);
$lost5 = $meanwhile('nils@example.ch', static fn() => caught(static fn() => $import->apply($rows5, 'Markt', $import->check($rows5)->fingerprint(), 'max.muster', $later), ImportChanged::class));
check('M9c one of the addresses gets its answer in the same moment: NOTHING of the import is written (the first row rolled back), the new preview «1 neu · 1 schon Abonnent»',
    $lost5 instanceof ImportChanged && $lost5->preview->countLine() === '1 neu · 1 schon Abonnent' && $subscriberRow('neu8@example.ch') === null && $subscriberRow('nils@example.ch')['name'] === 'Schneller',
    is_string($lost5) ? $lost5 : (string) $lost5?->preview->countLine());
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email IN ('maya@example.ch', 'neu7@example.ch', 'nils@example.ch')");
check('M10 a CSV row with an unknown language gets the installation default (empty) and a note',
    in_array('Zeile 2: Sprache «it» gibt es hier nicht — die Standardsprache gilt',
        $import->check(SubscriberImport::readCsv("E-Mail;Sprache\nneu5@example.ch;it\n", $languages))->notes, true));

// ── Q. the repository searches behind the lists ──────────────────────────

echo "Q. List searches (subscribers, Sperrliste) and rendered rows\n";
$em = $wireDi();
$subs = $em->getRepository(NewsletterSubscriber::class);
$sups = $em->getRepository(NewsletterSuppression::class);
// anna (active), neu1, neu2 (active), beat (unsubscribed → not listed); one active subscriber undeliverable:
$suppress('neu1@example.ch', NewsletterSuppression::REASON_UNDELIVERABLE, 'backend');
$em = $wireDi();
$subs = $em->getRepository(NewsletterSubscriber::class);
$sups = $em->getRepository(NewsletterSuppression::class);
$emailsOf = static fn(array $r): array => array_column($r, 'email');
check('Q1 the list holds the ACTIVE subscribers only, sorted by address', $emailsOf($subs->search(new SubscriberSearch(), 0, 50)) === ['anna@example.ch', 'neu1@example.ch', 'neu2@example.ch']
    && $subs->countSearch(new SubscriberSearch()) === 3, json_encode($emailsOf($subs->search(new SubscriberSearch(), 0, 50))));
$all = $subs->search(new SubscriberSearch(), 0, 50);
check('Q2 a row: id, address, name, language, consent source and time, the Sperrliste reason (empty when none)',
    $all[1]['suppression'] === 'undeliverable' && $all[0]['suppression'] === '' && $all[0]['consentAt'] instanceof DateTimeImmutable
    && $all[0]['consentSource'] === 'Anmeldeliste Markt Schwyz 2026' && $all[0]['language'] === 'de' && is_int($all[0]['id']));
check('Q3 the status from the Sperrliste: «aktiv» = no row, «unzustellbar» = undeliverable',
    $emailsOf($subs->search(new SubscriberSearch(status: 'active'), 0, 50)) === ['anna@example.ch', 'neu2@example.ch']
    && $emailsOf($subs->search(new SubscriberSearch(status: 'undeliverable'), 0, 50)) === ['neu1@example.ch'] && $subs->countSearch(new SubscriberSearch(status: 'unsubscribed')) === 0);
check('Q4 search contained in address / name / consent source; LIKE wildcards typed are literal',
    $emailsOf($subs->search(new SubscriberSearch(email: 'NEU'), 0, 50)) === ['neu1@example.ch', 'neu2@example.ch']
    && $emailsOf($subs->search(new SubscriberSearch(name: 'zwei'), 0, 50)) === ['neu2@example.ch']
    && $emailsOf($subs->search(new SubscriberSearch(consent: 'Schwyz'), 0, 50)) === ['anna@example.ch']
    && $subs->countSearch(new SubscriberSearch(email: '%')) === 0);
check('Q5 sorts: name descending, consent (time) descending; paging (offset, limit)',
    $emailsOf($subs->search(new SubscriberSearch(sort: 'name', descending: true), 0, 50))[0] === 'neu2@example.ch'
    && $emailsOf($subs->search(new SubscriberSearch(sort: 'consent', descending: true), 0, 50))[2] === 'anna@example.ch'
    && $emailsOf($subs->search(new SubscriberSearch(), 1, 1)) === ['neu1@example.ch']);
check('Q6 statesOf(): address → state for the known ones, any case in, none for the unknown',
    $subs->statesOf(['ANNA@example.ch', 'beat@example.ch', 'nobody@example.ch']) === ['anna@example.ch' => 'active', 'beat@example.ch' => 'unsubscribed'],
    json_encode($subs->statesOf(['ANNA@example.ch', 'beat@example.ch', 'nobody@example.ch'])));
$supRows = $sups->search(new SuppressionSearch(), 0, 50);
check('Q7 the Sperrliste: every row with address, reason, origin, since; reason and address search; email sort',
    count($supRows) === $sups->countSearch(new SuppressionSearch()) && $sups->countSearch(new SuppressionSearch()) === 7 // ella and fritz from S15 / S16
    && $emailsOf($sups->search(new SuppressionSearch(reason: 'unsubscribed', sort: 'email', descending: false), 0, 50)) === ['beat@example.ch', 'ella@example.ch', 'fritz@example.ch', 'neu3@example.ch', 'weg@example.ch']
    && $emailsOf($sups->search(new SuppressionSearch(email: 'dora'), 0, 50)) === ['dora@example.ch']
    && $supRows[0]['createdAt'] instanceof DateTimeImmutable && isset($supRows[0]['origin'], $supRows[0]['reason'], $supRows[0]['id']),
    json_encode($emailsOf($supRows)));

// The lists' «Spalten» form carries the session token (partials/csrfField, list-columns C4): a double
// after the last $wireDi() (it resets the container; DI::set() never replaces).
DI::getInstance()->set('CsrfService', fn() => new class { public function getToken(): string { return 'tok-sub'; } }, true);
$state  = $sDef->read([]);
$listHtml = $page('listAction', ['rows' => $all, 'definition' => $sDef, 'state' => $state, 'paging' => $state->paging(3)]);
check('Q8 the list renders: a fetch region, the count, a row per subscriber with its window link and ⋮, status in words, consent «source · time»',
    str_contains($listHtml, 'data-fetch-region="' . $sDef->region() . '"') && substr_count($listHtml, 'data-menu-open') === 3
    && str_contains($listHtml, SubscribersLayout::BASE . '/edit?id=' . $all[0]['id']) && str_contains($listHtml, '>unzustellbar<')
    && str_contains($listHtml, 'Anmeldeliste Markt Schwyz 2026 · 28.11.2026 09:30'));
$pState  = $pDef->read([]);
$blkHtml = $page('blocked', ['rows' => $supRows, 'origins' => (SubscriberList::create())->originLines($supRows), 'definition' => $pDef, 'state' => $pState, 'paging' => $pState->paging(5)]);
check('Q9 the Sperrliste renders: a ⋮ only on the undeliverable rows (2 of 5), the reason in words, «Herkunft» in words',
    substr_count($blkHtml, 'data-menu-open') === 2 && str_contains($blkHtml, '>abgemeldet<') && str_contains($blkHtml, 'Abmeldelink · Newsletter «Woche 49»'), (string) substr_count($blkHtml, 'data-menu-open'));
$annaEntity = $subs->find((int) $all[0]['id']);
$menu = $page('actions', ['subscriber' => $annaEntity, 'region' => $sDef->region()]);
check('Q10 the row ⋮: «Öffnen», «Abmelden …», «Löschen …» (red) as windows answering the list region',
    str_contains($menu, 'Öffnen') && str_contains($menu, 'Abmelden …') && str_contains($menu, 'be-menu__item--danger') && substr_count($menu, 'data-origin="region:' . $sDef->region() . '"') === 3);
$editHtml = $page('edit', ['subscriber' => $annaEntity, 'suppression' => null, 'form' => ['email' => 'anna@example.ch', 'name' => 'Anna M.', 'letter_salutation' => 'Liebe Anna', 'language' => 'de',
    'consent_source' => 'Anmeldeliste Markt Schwyz 2026', 'consent_at' => '2026-11-28T09:30'], 'errors' => [], 'languages' => $languages, 'entityCsrf' => 'tok', 'window' => true, 'origin' => 'region:r']);
check('Q11 the window of an existing subscriber: «Speichern», address and consent read-only, the entity token, «Angelegt am … von max.muster»',
    str_contains($editHtml, '>Speichern</button>') && substr_count($editHtml, ' readonly') === 3 && str_contains($editHtml, 'name="entity_csrf" value="tok"')
    && str_contains($editHtml, 'von max.muster') && str_contains($editHtml, 'data-window-entity="newsletterSubscriber:' . $all[0]['id'] . '"'));

// The column chooser «Spalten» (list-columns-bauplan C4, 2026-12-09): one choice per tab — the chosen
// definition as ColumnChoice::apply() hands it (withHidden(): the stored hidden ids).
$spIds = static fn($def, bool $fixed): array => array_values(array_map(static fn($c) => $fixed ? $c->label : $c->id, array_filter($def->declared(), static fn($c) => $fixed ? $c->fixed : $c->isChoosable())));
check('Q12 «Spalten»: the subscriber list — «E-Mail» fixed, Name, Briefanrede (`letter`), Sprache (`language`), Status, Einwilligung choosable; the Sperrliste (its own choice) — «E-Mail» fixed, Grund, Seit (`since`), Herkunft (`origin`) choosable, three: the rule\'s least',
    $spIds($sDef, false) === ['f_name', 'letter', 'language', 'f_status', 'f_consent'] && $spIds($sDef, true) === ['E-Mail']
    && $spIds($pDef, false) === ['f_reason', 'since', 'origin'] && $spIds($pDef, true) === ['E-Mail'] && $sDef->id !== $pDef->id);
$spSDef   = $sDef->withHidden(['f_name', 'letter', 'f_consent', 'f_email']);
$spSState = $spSDef->read(['f_consent' => 'Schwyz', 'f_status' => 'unz']);
$spList   = $page('listAction', ['rows' => $all, 'definition' => $spSDef, 'state' => $spSState, 'paging' => $spSState->paging(3)]);
check('Q13 the subscriber list with a hidden set (Name, Briefanrede, Einwilligung; the fixed «E-Mail» ignored): head and every row carry the same five cells (icon · ⋮ · E-Mail · Sprache · Status); the search of the hidden «Einwilligung» ends, the status search stays; «Spalten (3 von 6)» at the header\'s left',
    count($spSDef->columns()) === 5 && preg_match_all('/class="be-list__col[ "]/', $spList) === 5 && preg_match_all('/class="be-list__cell[ "]/', $spList) === 5 * 3
    && !str_contains($spList, 'data-field="consent"') && !str_contains($spList, 'data-field="name"') && str_contains($spList, 'data-field="language"')
    && $spSState->value('f_consent') === '' && $spSState->parsed('f_status') === 'undeliverable'
    && str_contains($spList, '>Spalten (3 von 6) <span') && substr_count($spList, ' checked disabled>') === 1 && str_contains($spList, 'name="list" value="newsletter-subscribers"')
    && str_contains($spList, 'name="csrf_token" value="tok-sub"') && str_contains($spList, 'name="return" value="' . SubscribersLayout::BASE . '/list?f_status=unz"')
    && strpos($spList, 'popovertarget="newsletter-subscribers-columns"') < strpos($spList, '>Zurücksetzen</a>'),
    mb_substr(strip_tags($spList), 0, 200));
$spPDef   = $pDef->withHidden(['origin', 'since']);
$spPState = $spPDef->read([]);
$spBlk    = $page('blocked', ['rows' => $supRows, 'origins' => (SubscriberList::create())->originLines($supRows), 'definition' => $spPDef, 'state' => $spPState, 'paging' => $spPState->paging(count($supRows))]);
$spTrait  = (string) file_get_contents($root . '/packages/module-newsletter/src/Ui/Subscribers/SubscribersControllerTrait.php');
$spHelp   = $page('list.help', []);
check('Q14 the Sperrliste with Seit and Herkunft hidden: three cells per row (⋮ · E-Mail · Grund) — the default sort «Seit» stays the order; «Spalten (2 von 4)» on its own list id; without a choice both lists show every column and the plain «Spalten»; the trait builds both lists through `ColumnChoice::apply()`; the help names «Spalten» per tab',
    preg_match_all('/class="be-list__col[ "]/', $spBlk) === 3 && preg_match_all('/class="be-list__cell[ "]/', $spBlk) === 3 * count($supRows)
    && !str_contains($spBlk, 'data-field="since"') && !str_contains($spBlk, 'data-field="origin"') && $spPState->sort === 'since'
    && str_contains($spBlk, '>Spalten (2 von 4) <span') && str_contains($spBlk, 'name="list" value="newsletter-suppressions"') && str_contains($spBlk, 'action="' . \Z77\Shared\Listing\ColumnChoice::ENDPOINT . '"')
    && preg_match_all('/class="be-list__col[ "]/', $listHtml) === 8 && preg_match('/>Spalten <span aria-hidden="true">/', $listHtml) === 1
    && preg_match_all('/class="be-list__col[ "]/', $blkHtml) === 5 && preg_match('/>Spalten <span aria-hidden="true">/', $blkHtml) === 1
    && str_contains($spTrait, '$definition = ColumnChoice::apply(SubscriberListing::definition());') && str_contains($spTrait, '$definition = ColumnChoice::apply(SuppressionListing::definition());')
    && str_contains($spHelp, '<strong>Spalten</strong>') && str_contains($spHelp, 'je Reiter eine eigene Wahl'));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
