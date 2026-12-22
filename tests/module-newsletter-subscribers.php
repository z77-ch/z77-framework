<?php

/**
 * module-newsletter-subscribers harness (CLI) — the screen Newsletter › Marketing-Datensätze (ADR-062 S5,
 * ADR-063, marketing-record-bauplan stage 5; board `MarketingDatensaetze`) with its tab «Sperrliste», the
 * record window, «Einwilligung erfassen», the import and the confirmations, against a REAL MariaDB (throwaway schema
 * per run) created by the module's own migration.
 *
 * What is load-bearing here:
 *
 *   - (L) the two standard lists: ids, regions, columns, sorts, the filter «Werbung»; the reason typed in
 *     words → its key, an unknown word marks the field invalid and narrows nothing; the search objects;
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
 *     future consent, language, a yes already, on the Sperrliste either way), a contact's
 *     record that was never asked becomes the yes, another process is faster, change of name
 *     and language, unsubscribe (Sperrliste `unsubscribed` origin `backend`, the subscriber
 *     `unsubscribed` with `refused_source` `backend`, the event once, idempotent), delete (a
 *     Sperrliste row stays; the record's dates and interests go with it, in one unit of work), release (an undeliverable row only; an unsubscribed subscriber keeps an `unsubscribed` row), «Herkunft»;
 *     the refusal sentences are `MarketingRecords::operatorRefusal()`'s (ADR-064 stage 2);
 *   - (M) the import against the database: the buckets, a Sperrliste address is NEVER written and
 *     is named with its reason, apply writes exactly the previewed new rows with the consent source
 *     and the click as time, a second run writes nothing, a changed result writes nothing
 *     (ImportChanged with the new preview), no consent source = nothing written, a record never asked
 *     counts as new, an answer given in the same moment rolls the import back;
 *   - (R) the marketing record on the screen: the yes of a record never asked («Einwilligung erfassen …»),
 *     the two name fields, the project's fields (kept, merged, gone, refused), the deletion and what
 *     comes back, one unit of work, the writers' lock;
 *   - (W) the actions themselves (the trait on a host double): GET and POST of the windows, the commands
 *     a child window answers with, the refusals, the reconciliation in the list;
 *   - (Q) the repository searches behind the lists: every record with its answer, each column's
 *     search, the origin in words (a sign-up's `signup:<id>` «Anmeldung», ADR-064), the sorts, paging, `statesOf()`; the Sperrliste's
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
check('L2 the records: searchable e-mail, name, origin; sorts email / name / origin / at; default email ascending',
    $sDef->searchKeys() === ['f_email', 'f_name', 'f_origin'] && array_values($sDef->sorts()) === ['email', 'name', 'origin', 'at']
    && ($st = $sDef->read([]))->sort === 'email' && !$st->descending, json_encode([$sDef->searchKeys(), $sDef->sorts()]));
check('L3 Sperrliste: searchable e-mail and reason; sorts email / since; default since, newest first',
    $pDef->searchKeys() === ['f_email', 'f_reason'] && array_values($pDef->sorts()) === ['email', 'since']
    && ($pt = $pDef->read([]))->sort === 'since' && $pt->descending, json_encode([$pDef->searchKeys(), $pDef->sorts()]));
check('L4 the filter «Werbung»: Alle (the default) · ja · nein · nie gefragt; its value reaches the search as the answer, «Alle» narrows nothing',
    SubscriberListing::ANSWER_FILTER === ['' => 'Alle', 'yes' => 'ja', 'no' => 'nein', 'never_asked' => 'nie gefragt'] && $sDef->extraDefault('answer') === ''
    && array_map(static fn(string $a): ?string => SubscriberListing::search($sDef->read(['answer' => $a]))->answer, ['yes', 'no', 'never_asked', '']) === ['yes', 'no', 'never_asked', null]);
$reason = SuppressionListing::reasonParser();
check('L5 reason in words → key; unknown → null', $reason('abg') === 'unsubscribed' && $reason('UNZUSTELLBAR') === 'undeliverable' && $reason('x') === null);
$ss = SubscriberListing::search($sDef->read(['f_email' => 'muster', 'answer' => 'no', 'f_origin' => 'Markt', 'sort' => 'at', 'dir' => 'desc']));
check('L6 the search object carries every parsed criterion and the sort',
    $ss instanceof SubscriberSearch && $ss->email === 'muster' && $ss->answer === 'no' && $ss->origin === 'Markt' && $ss->name === null && $ss->sort === 'at' && $ss->descending,
    json_encode($ss));
$bad = $sDef->read(['answer' => 'weg', 'f_status' => 'aktiv', 'f_consent' => 'x']);
check('L7 an unknown answer in the address narrows nothing; nor do the search fields of the list «Abonnenten» (an old bookmark)',
    SubscriberListing::search($bad)->answer === null && !$bad->isActive() && $bad->extra('answer') === '');
$ps = SuppressionListing::search($pDef->read(['f_reason' => 'unzu']));
check('L8 the Sperrliste search object: reason undeliverable, sort since descending', $ps instanceof SuppressionSearch && $ps->reason === 'undeliverable' && $ps->sort === 'since' && $ps->descending);
check('L9 the search objects refuse an unknown answer / sort (the repository never interprets input)',
    caught(fn() => new SubscriberSearch(answer: 'gone'), \InvalidArgumentException::class) !== null
    && caught(fn() => new SubscriberSearch(sort: 'id; DROP'), \InvalidArgumentException::class) !== null
    && caught(fn() => new SuppressionSearch(sort: 'x'), \InvalidArgumentException::class) !== null);

$pLists = new MarketingLists(['cheese' => 'Käse', 'wine' => 'Wein'], ['birthday' => 'Geburtstag', 'customer-since' => 'Kunde seit'], ['monthly' => 'monatlich']);
$fDef   = SubscriberListing::definition($pLists);
$ids    = static fn($def): array => array_map(static fn($c) => $c->id, array_values(array_filter($def->declared(), static fn($c) => $c->isChoosable())));
check('L10 the columns «Periodizität» and «Interessen» exist only where the project has such a list; they and «Briefanrede» are off by default',
    $ids($sDef) === ['f_name', 'letter', 'language', 'advertising', 'f_origin', 'at'] && $ids($fDef) === [...$ids($sDef), 'periodicity', 'interests']
    && $ids(SubscriberListing::definition(new MarketingLists(interests: ['a' => 'A']))) === [...$ids($sDef), 'interests']
    && array_filter(['letter', 'periodicity', 'interests'], $fDef->shows(...)) === [] && $fDef->shows('f_origin') && count($fDef->columns()) === 7, json_encode($ids($fDef)));
check('L11 stored keys in words: the project\'s labels in the order of its list, a key it no longer holds last',
    SubscriberListing::labels(['old', 'wine', 'cheese'], $pLists->interests()) === 'Käse, Wein, (nicht mehr vorhanden)' && SubscriberListing::labels([], $pLists->interests()) === '');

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
check('I9b CSV: the column «Vorname» is the first name of the record beside the full name (`{vorname}`, ADR-063 stage 6); without it none — it is never guessed from «Name»; a pasted line carries none',
    array_column($csv, 'first') === ['Anna', 'Beat', 'Rossi; Carla'] && SubscriberImport::readCsv("Vorname;Name;E-Mail\nEva;Eva Egli;eva@example.ch\n;Max Meier;max@example.ch\n", $languages)[0]['first'] === 'Eva'
    && SubscriberImport::readCsv("Name;E-Mail\nMax Meier;max@example.ch\n", $languages)[0]['first'] === '' && array_unique(array_column($paste, 'first')) === [''], json_encode(array_column($csv, 'first')));
$win = SubscriberImport::readCsv(mb_convert_encoding("Name,Email\nJürg Müller,juerg@example.ch\n", 'Windows-1252', 'UTF-8'), $languages);
check('I10 CSV: a Windows-1252 export (Excel) is read as UTF-8, «,» detected, column «Name» wins', $win[0]['name'] === 'Jürg Müller' && $win[0]['email'] === 'juerg@example.ch', json_encode($win));
$noMail = caught(fn() => SubscriberImport::readCsv("Name;Telefon\nAnna;123\n", $languages), SubscriberRefused::class);
$empty  = caught(fn() => SubscriberImport::readCsv("E-Mail;Name\n", $languages), SubscriberRefused::class);
check('I11 CSV: no e-mail column / no address refused on the field «file»',
    $noMail?->field === 'file' && str_contains($noMail->getMessage(), 'Spalte «E-Mail»') && $empty?->field === 'file' && str_contains($empty->getMessage(), 'keine Adressen'));
$carried = SubscriberImport::encodeRows($csv);
check('I12 the rows carried by the form round-trip', SubscriberImport::decodeRows($carried, $languages) === $csv);
$tampered = base64_encode((string) json_encode([[2, 'a@example.ch', 'A', 'xx', '', '', 'A']]));
$wrongShape = base64_encode((string) json_encode([['2', 'a@example.ch', 'A', 'de', '', '', 'A']]));
check('I13 carried rows are untrusted: garbage or another shape refused (file); a language outside the installation becomes the default (empty)',
    caught(fn() => SubscriberImport::decodeRows('%%%', $languages), SubscriberRefused::class)?->field === 'file'
    && caught(fn() => SubscriberImport::decodeRows($wrongShape, $languages), SubscriberRefused::class)?->field === 'file'
    && caught(fn() => SubscriberImport::decodeRows(base64_encode((string) json_encode([[2, 'a@example.ch', 'A', 'de', '', '']])), $languages), SubscriberRefused::class)?->field === 'file'
    && SubscriberImport::decodeRows($tampered, $languages)[0]['language'] === '');
check('I14 isEmail(): the outbox\'s rule — a plain address yes, no «@» / empty / over 254 no',
    SubscriberImport::isEmail('a@example.ch') && !SubscriberImport::isEmail('kein-at-zeichen') && !SubscriberImport::isEmail('')
    && !SubscriberImport::isEmail(str_repeat('a', 250) . '@example.ch'));

// ── P. the preview's sentences ───────────────────────────────────────────

echo "P. Preview (sentences, button, fingerprint)\n";
$newRows = static fn(int $n): array => array_map(static fn(int $i): array => ['line' => $i + 2, 'email' => "n{$i}@example.ch", 'name' => '', 'language' => 'de'], range(0, $n - 1));
$board   = new ImportPreview(415, $newRows(409), 2, 3, 1, 0, [], 9);
check('P1 the counts: «400 neu · 9 bisher nie gefragt · 2 schon ja · 3 auf der Sperrliste (bleiben gesperrt) · 1 ungültig»',
    $board->countLine() === '400 neu · 9 bisher nie gefragt · 2 schon ja · 3 auf der Sperrliste (bleiben gesperrt) · 1 ungültig', $board->countLine());
check('P2 «415 Zeilen gelesen», the button «409 Adressen übernehmen» — the new ones and those never asked', $board->readLine() === '415 Zeilen gelesen' && $board->submitLabel() === '409 Adressen übernehmen');
$one = new ImportPreview(1, [], 0, 1, 0, 2, []);
check('P3 zeros left out except «neu»; one blocked «bleibt gesperrt»; «doppelt»; «1 Zeile gelesen»',
    $one->countLine() === '0 neu · 1 auf der Sperrliste (bleibt gesperrt) · 2 doppelt' && $one->readLine() === '1 Zeile gelesen', $one->countLine());
check('P4 singular button «1 Adresse übernehmen»; Swiss grouping 1\'284', (new ImportPreview(1, $newRows(1), 0, 0, 0, 0, []))->submitLabel() === '1 Adresse übernehmen' && ImportPreview::number(1284) === "1'284");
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
    maxBytes: SubscriberImport::MAX_BYTES, onConflict: UploadPolicy::CONFLICT_ERROR, shape: 'field', label: 'CSV-Datei hierher ziehen oder', hint: 'Spalten E-Mail, Name, Sprache, Briefanrede, erkannt an der Kopfzeile');
$importForm = ['text' => "a@example.ch\nb@example.ch", 'language' => 'de', 'consent_source' => 'Markt 2026', 'csv_rows' => '', 'csv_name' => ''];
$imp = $page('import', ['mode' => 'paste', 'form' => $importForm, 'preview' => $board, 'notice' => '', 'errors' => [], 'languages' => $languages,
    'uploadPolicy' => $policy, 'window' => true, 'origin' => 'region:x']);
$actionsAt = strpos($imp, 'z77-form-actions');
check('T1 import window: data-window id, multipart POST to import?mode=paste, the action row before the fields',
    str_contains($imp, 'data-window="newsletter-subscriber-import"') && str_contains($imp, 'enctype="multipart/form-data"')
    && str_contains($imp, 'action="' . SubscribersLayout::BASE . '/import?mode=paste"') && $actionsAt !== false && $actionsAt < (int) strpos($imp, 'name="text"'));
check('T2 import with a preview: the green «409 Adressen übernehmen» (op=apply) first, «Prüfen» (op=check) beside it, the fingerprint, the counts',
    preg_match('#<button type="submit" class="be-btn be-btn--confirm" name="op" value="apply">409 Adressen übernehmen</button>#', $imp) === 1
    && str_contains($imp, 'name="op" value="check">Prüfen</button>') && str_contains($imp, 'name="fingerprint" value="' . $board->fingerprint() . '"')
    && str_contains($imp, '<span data-import-counts>400 neu · 9 bisher nie gefragt · 2 schon ja'));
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
$newForm   = ['email' => '', 'first_name' => '', 'name' => '', 'letter_salutation' => '', 'language' => 'de', 'consent_source' => '', 'consent_at' => '2026-12-05T10:00'];
$noFields  = ['periodicity' => '', 'dates' => [], 'interests' => []];
$editPage  = fn(array $context): string => $page('edit', $context + ['record' => null, 'form' => $newForm, 'fields' => $noFields, 'stored' => $noFields, 'lists' => new MarketingLists(),
    'errors' => [], 'languages' => $languages, 'entityCsrf' => '', 'window' => true, 'origin' => 'region:r', 'dirtyBase' => '']);
$fieldsOf  = static function (string $html): array { preg_match_all('/<(?:input(?! type="hidden")|select)[^>]* name="([^"]+)"/', $html, $m); return $m[1]; };
$edit = $editPage(['errors' => ['email' => 'Keine gültige E-Mail-Adresse.']]);
check('T5 record window (new): id, POST to /add, «Anlegen», «Werbung: ja» with Herkunft and Zeitpunkt first, then the person — seven fields, none read-only; the field error with the «1 Fehler» link; a save form that asks only after a change',
    str_contains($edit, 'data-window="newsletter-subscriber-edit"') && str_contains($edit, 'action="' . SubscribersLayout::BASE . '/add"') && str_contains($edit, 'data-window-title="Marketing-Datensatz anlegen"')
    && str_contains($edit, '>Anlegen</button>') && !str_contains($edit, 'readonly') && substr_count($edit, 'data-z77-field-wrapper') === 7 && str_contains($edit, 'Werbung: ja')
    && $fieldsOf($edit) === ['consent_source', 'consent_at', 'email', 'language', 'first_name', 'name', 'letter_salutation'] && str_contains($edit, 'data-dirty="clean"') && str_contains($edit, 'data-dirty-submit')
    && str_contains($edit, 'Keine gültige E-Mail-Adresse.') && str_contains($edit, 'newsletter-subscriber-email') && !str_contains($edit, 'Abmelden …'), json_encode($fieldsOf($edit)));
$recordRow = static fn(string $answer, array $more = []): array => $more + ['id' => 7, 'email' => 'a@example.ch', 'name' => 'Anna Muster', 'language' => 'de', 'letterSalutation' => '', 'periodicity' => '',
    'answer' => $answer, 'origin' => $answer === 'never_asked' ? '' : 'Formular', 'at' => $answer === 'never_asked' ? null : new DateTimeImmutable('2026-03-12 14:10'), 'undeliverable' => false,
    'yesOrigin' => '', 'yesAt' => null, 'noOrigin' => '', 'noAt' => null];
$buttons   = static function (string $html): array { preg_match_all('#<a class="be-btn [^"]*" href="[^"]*/([a-z-]+)\?id=7"[^>]*>([^<]+)</a>#', $html, $m); return array_combine($m[1], $m[2]); };
$yesWin    = $editPage(['record' => $recordRow('yes', ['noOrigin' => 'Von Hand abgemeldet', 'noAt' => new DateTimeImmutable('2025-07-03 19:22')]), 'entityCsrf' => 'tok']);
$neverWin  = $editPage(['record' => $recordRow('never_asked')]);
$noWin     = $editPage(['record' => $recordRow('no', ['yesOrigin' => 'Liste', 'yesAt' => new DateTimeImmutable('2026-02-05 09:12')])]);
check('T5a record window (existing) by answer: ja → Abmelden …, Löschen …; nie gefragt → Einwilligung erfassen …, Abmelden …; nein → Löschen …; an undeliverable address never asked takes no yes; each waits while the form is dirty',
    $buttons($yesWin) === ['confirm-unsubscribe' => 'Abmelden …', 'confirm-delete' => 'Löschen …'] && $buttons($neverWin) === ['consent' => 'Einwilligung erfassen …', 'confirm-unsubscribe' => 'Abmelden …']
    && $buttons($noWin) === ['confirm-delete' => 'Löschen …'] && $buttons($editPage(['record' => $recordRow('never_asked', ['undeliverable' => true])])) === ['confirm-unsubscribe' => 'Abmelden …']
    && substr_count($yesWin, 'data-dirty-locks="newsletter-subscriber-form-7"') === 2 && str_contains($yesWin, 'id="newsletter-subscriber-form-7"'), json_encode([$buttons($yesWin), $buttons($neverWin), $buttons($noWin)], JSON_UNESCAPED_UNICODE));
check('T5b address and answer are facts, not fields: origin and time of the answer, the last «no» beside a yes and the last yes beside a «no», nothing of it for a record never asked; the person\'s four fields',
    $fieldsOf($yesWin) === ['first_name', 'name', 'letter_salutation', 'language'] && str_contains($yesWin, '>ja</span>') && str_contains($yesWin, 'Herkunft:</span> Formular<') && str_contains($yesWin, 'Zeitpunkt:</span> 12.03.2026 14:10<')
    && str_contains($yesWin, 'Letztes Nein:</span> Von Hand abgemeldet · 03.07.2025 19:22<') && str_contains($noWin, 'Letztes Ja:</span> Liste · 05.02.2026 09:12<')
    && preg_match('/Herkunft|Zeitpunkt|Letztes/', $neverWin) === 0 && str_contains($neverWin, '>nie gefragt</span>') && str_contains($yesWin, 'name="entity_csrf" value="tok"'));
$prefWin = $editPage(['record' => $recordRow('yes'), 'lists' => $pLists, 'fields' => ['periodicity' => 'old', 'dates' => ['birthday' => '1984-05-17', 'gone-day' => '2001-02-03'], 'interests' => ['wine', 'gone']],
    'stored' => ['periodicity' => 'old', 'dates' => ['birthday' => new DateTimeImmutable('1984-05-17'), 'gone-day' => new DateTimeImmutable('2001-02-03')], 'interests' => ['gone', 'wine']], 'errors' => ['date_birthday' => 'Bitte ein Datum']]);
check('T5c «Vorlieben»: without a list no field and no section; with the lists one select, one date per label, one checkbox per interest; a stored key that left its list stays as «(nicht mehr vorhanden)», a date too; an error at its date',
    !str_contains($yesWin, 'Vorlieben') && str_contains($prefWin, '>Vorlieben<')
    && array_slice($fieldsOf($prefWin), 4) === ['periodicity', 'dates[birthday]', 'dates[customer-since]', 'dates[gone-day]', 'interests[]', 'interests[]', 'interests[]']
    && str_contains($prefWin, '<option value="old" selected>(nicht mehr vorhanden)</option>') && substr_count($prefWin, '(nicht mehr vorhanden)') === 3 && str_contains($prefWin, 'name="dates[gone-day]" value="2001-02-03"')
    && str_contains($prefWin, 'value="wine" checked') && str_contains($prefWin, 'value="gone" checked') && !str_contains($prefWin, 'value="cheese" checked') && str_contains($prefWin, 'Bitte ein Datum'), json_encode($fieldsOf($prefWin)));
check('T5d a list the project does not define shows nothing, also not the value stored before', array_slice($fieldsOf($editPage(['record' => $recordRow('yes'), 'lists' => new MarketingLists(interests: ['wine' => 'Wein']),
    'stored' => ['periodicity' => 'old', 'dates' => ['x' => new DateTimeImmutable('2001-02-03')], 'interests' => []], 'fields' => ['periodicity' => 'old', 'dates' => ['x' => '2001-02-03'], 'interests' => []]])), 4) === ['interests[]']);
$cons = $page('consent', ['record' => $recordRow('never_asked'), 'form' => ['consent_source' => '', 'consent_at' => '2026-12-05T10:00'], 'errors' => ['consent_source' => 'Bitte angeben, woher.'], 'entityCsrf' => 'tok', 'window' => true, 'origin' => 'window:3', 'dirtyBase' => '']);
check('T5e «Einwilligung erfassen»: names the address, asks only origin and time, «Erfassen», the entity token, the error at its field',
    $fieldsOf($cons) === ['consent_source', 'consent_at'] && str_contains($cons, 'a@example.ch') && str_contains($cons, '>Erfassen</button>') && str_contains($cons, 'name="entity_csrf" value="tok"')
    && str_contains($cons, 'data-window="newsletter-subscriber-consent"') && str_contains($cons, 'Bitte angeben, woher.') && str_contains($cons, 'name="_origin" value="window:3"'));
$act = $page('act', ['listRegion' => 'region-x']);
check('T6 action cell: the picker «+ Datensatz ▾» (ACTION-PICKER-001) — its menu holds «Datensatz» (the window) and «Adressen einfügen / CSV importieren …»',
    str_contains($act, 'class="be-shell-add" data-panel-root') && !str_contains($act, 'be-shell-add--split') && str_contains($act, 'data-panel-trigger') && str_contains($act, 'data-window-open="' . SubscribersLayout::BASE . '/add"')
    && str_contains($act, '<span class="be-btn__label">Datensatz</span>') && str_contains($act, 'Adressen einfügen / CSV importieren …') && str_contains($act, SubscribersLayout::BASE . '/import'), $act);
$bar    = $page('toolbar', ['subscriberTab' => 'blocked', 'state' => $pDef->read([])]);
$barAll = $page('toolbar', ['subscriberTab' => 'list', 'state' => $sDef->read(['answer' => 'never_asked', 'f_email' => 'x'])]);
check('T7 toolbar: the tabs «Marketing-Datensätze» · «Sperrliste», the current one active; the filter «Werbung» on the first only, its links keep the search',
    str_contains($bar, '>Marketing-Datensätze</a>') && preg_match('#is-active" href="[^"]*/blocked" aria-current="page">Sperrliste#', $bar) === 1 && !str_contains($bar, 'Werbung')
    && str_contains($barAll, 'Werbung') && str_contains($barAll, '/list?f_email=x&amp;answer=yes') && str_contains($barAll, 'Zurück auf «Alle»'), $barAll);
$confirmPage = fn(string $kind, array $more): string => $page('confirm', ['confirm' => $more + ['kind' => $kind, 'mask' => 'newsletter-subscriber-' . $kind, 'entity' => 'newsletterSubscriber:7',
    'title' => 'T', 'email' => 'a@example.ch', 'submit' => $kind === 'delete' ? 'Löschen' : 'Abmelden', 'danger' => true, 'action' => SubscribersLayout::BASE . '/confirm-' . $kind . '?id=7',
    'entityCsrf' => 'tok'], 'window' => true, 'origin' => 'region:r']);
$conf = $confirmPage('unsubscribe', []);
check('T8 confirmation: a window, the question names the address and who takes it back, red «Abmelden» at the bottom, the entity token',
    str_contains($conf, 'data-window="newsletter-subscriber-unsubscribe"') && str_contains($conf, '«a@example.ch» von Werbung abmelden?')
    && str_contains($conf, 'nur die Person selbst') && str_contains($conf, 'z77-form-actions--end') && str_contains($conf, 'be-btn--danger')
    && str_contains($conf, 'name="entity_csrf" value="tok"'));
check('T8a «Löschen» says what comes back: a yes of a contact as «nie gefragt», a «no» of a contact as «nein», without a contact nothing — and only a yes goes «mit der Einwilligung»',
    str_contains($confirmPage('delete', ['answer' => 'yes', 'after' => 'never_asked']), '«a@example.ch» mit der Einwilligung löschen? Ein Kontakt hat die Adresse: sie kommt als «nie gefragt» zurück.')
    && str_contains($confirmPage('delete', ['answer' => 'no', 'after' => 'no']), '«a@example.ch» löschen? Ein Kontakt hat die Adresse: sie kommt als «nein» zurück.')
    && str_contains($confirmPage('delete', ['answer' => 'yes', 'after' => 'yes']), 'Ein Kontakt hat die Adresse und eine Einwilligung: sie kommt als «ja» zurück.')
    && str_contains($confirmPage('delete', ['answer' => 'yes', 'after' => null]), '«a@example.ch» mit der Einwilligung löschen? Das lässt sich nicht rückgängig machen.'));
$helpSections = static function (string $name) use ($package): array {
    preg_match_all('/data-help-field="([a-z_]+)"/', (string) file_get_contents($package . '/res/view/templates/' . SubscribersLayout::TPL . '/' . $name . '.help.tpl.php'), $m);
    return $m[1];
};
check('T9 help: every field of the record window and of «Einwilligung erfassen» has its section (a date of the project: `dates`)',
    $helpSections('edit') === ['consent_source', 'consent_at', 'email', 'first_name', 'name', 'letter_salutation', 'language', 'periodicity', 'dates', 'interests'] && str_contains($prefWin, 'data-help-key="dates"')
    && $helpSections('consent') === ['consent_source', 'consent_at'], json_encode($helpSections('edit')));
check('T10 help: every field of the import window has its section (text, file, consent_source, language)',
    $helpSections('import') === ['text', 'file', 'consent_source', 'language'], json_encode($helpSections('import')));
check('T11 help of the list: no field sections, the Sperrliste rule («nur die Person selbst») is there',
    $helpSections('list') === [] && str_contains((string) file_get_contents($package . '/res/view/templates/' . SubscribersLayout::TPL . '/list.help.tpl.php'), 'nur die Person selbst'));

// ── H. the backend host ──────────────────────────────────────────────────

echo "H. Backend host\n";
$host = 'Z77\\Module\\Backend\\Ui\\Controllers\\Newsletter\\NewsletterSubscribersController';
$hostFile = $root . '/packages/module-backend/src/Ui/Controllers/Newsletter/NewsletterSubscribersController.php';
if (!class_exists($host, false) && is_file($hostFile)) {
    require_once $hostFile;
}
check('H1 the host is declared (the trait exists) and uses SubscribersControllerTrait', class_exists($host, false) && in_array(SubscribersControllerTrait::class, class_uses($host), true));
$csrfMissing = [];
foreach (['addAction', 'editAction', 'consentAction', 'importAction', 'confirmUnsubscribeAction', 'confirmDeleteAction', 'confirmReleaseAction'] as $method) {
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
check('S3a add for an address whose record was never asked: the yes is recorded on THAT record — active with consent source and time, the language as typed; what was left empty (name, Briefanrede) and who created it stay',
    (int) $row['id'] === $koraId && $kora->getId() === $koraId && $kora->getState() === 'active' && $kora->getName() === 'Aus dem Kontakt' && $row['state'] === 'active' && $row['consent_source'] === 'Telefon'
    && str_starts_with((string) $row['consent_at'], '2026-12-05 10:00') && [$row['name'], $row['language'], $row['letter_salutation'], $row['first_name'], $row['created_by']] === ['Aus dem Kontakt', 'de', 'Liebe Kora', 'Kora', 'marketing:contacts'], json_encode($row));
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
check('S3c someone else subscribes the same address in the same moment: refused «Hat schon ja gesagt.» on the address, the other one\'s row stays',
    $lost instanceof SubscriberRefused && $lost->field === 'email' && $lost->getMessage() === 'Hat schon ja gesagt.' && $subscriberRow('lena@example.ch')['name'] === 'Schneller',
    is_string($lost) ? $lost : json_encode($subscriberRow('lena@example.ch')));
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email IN ('kora@example.ch', 'lena@example.ch')");
$refused = fn(string $email, string $consent = 'Q', ?DateTimeImmutable $at = null, string $lang = 'de'): ?SubscriberRefused
    => caught(fn() => $list->add($email, '', $lang, $consent, $at, 'max.muster', $now), SubscriberRefused::class);
check('S4 add refuses: no / an invalid address (email), no consent source (consent_source), a consent in the future (consent_at), an unknown language (language)',
    $refused('')?->field === 'email' && $refused('nope')?->field === 'email' && $refused('c@example.ch', ' ')?->field === 'consent_source'
    && $refused('c@example.ch', 'Q', $later)?->field === 'consent_at' && $refused('c@example.ch', 'Q', null, 'it')?->field === 'language'
    && $subscriberRow('c@example.ch') === null);
check('S5 add refuses an address that said yes already (any case), with the day', $refused('ANNA@example.ch')?->getMessage() === 'Hat am 28.11.2026 schon ja gesagt.');
$suppress('weg@example.ch', NewsletterSuppression::REASON_UNSUBSCRIBED, 'newsletter:1');
$suppress('kaputt@example.ch', NewsletterSuppression::REASON_UNDELIVERABLE, 'newsletter:1');
check('S6 add refuses a Sperrliste address: a «no» (also without a record) → its day and who takes it back; undeliverable → says so; nothing written',
    $refused('weg@example.ch')?->getMessage() === 'Hat am 05.12.2026 nein gesagt. Das ändert nur die Person selbst.'
    && $refused('kaputt@example.ch')?->getMessage() === 'Steht als unzustellbar auf der Sperrliste.' && $subscriberRow('weg@example.ch') === null);
// ADR-064 stage 2: the rule moved into MarketingRecords::operatorRefusal() — the release of a sign-up request uses it too.
$operatorRefusals = [];
foreach (['ANNA@example.ch', 'weg@example.ch', 'kaputt@example.ch', 'c@example.ch'] as $address) {
    $operatorRefusals[$address] = [$list->refusalFor($address), MarketingRecords::create()->operatorRefusal($address)];
}
check('S6a refusalFor() gives the sentences of MarketingRecords::operatorRefusal(), unchanged: a yes (any case), a «no», undeliverable, and null for an address without an answer',
    $operatorRefusals === [
        'ANNA@example.ch'   => ['Hat am 28.11.2026 schon ja gesagt.', 'Hat am 28.11.2026 schon ja gesagt.'],
        'weg@example.ch'    => ['Hat am 05.12.2026 nein gesagt. Das ändert nur die Person selbst.', 'Hat am 05.12.2026 nein gesagt. Das ändert nur die Person selbst.'],
        'kaputt@example.ch' => ['Steht als unzustellbar auf der Sperrliste.', 'Steht als unzustellbar auf der Sperrliste.'],
        'c@example.ch'      => [null, null],
    ], json_encode($operatorRefusals, JSON_UNESCAPED_UNICODE));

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
    str_contains((string) caught(fn() => $list->release($wegId), SubscriberRefused::class)?->getMessage(), 'nur die Person selbst')
    && caught(fn() => $list->release(999999), SubscriberRefused::class) !== null && $suppressionRow('weg@example.ch') !== null);
// beat unsubscribed; then «Adresse sperren» widened his row to undeliverable — a row from BEFORE
// the flag `unsubscribed` (migration Version20261205160000): only the subscriber's state knows.
$db->executeStatement("UPDATE newsletter_suppression SET reason = 'undeliverable', origin = 'newsletter:3', unsubscribed = 0 WHERE email = 'beat@example.ch'");
$em = $wireDi();
$list = SubscriberList::create();
$list->release((int) $suppressionRow('beat@example.ch')['id']);
$sup = $suppressionRow('beat@example.ch');
check('S14 release of a widened row whose subscriber is unsubscribed: the address stays on the Sperrliste as `unsubscribed`',
    $sup !== null && $sup['reason'] === 'unsubscribed' && str_contains((string) $list->refusalFor('beat@example.ch'), 'nein gesagt'), json_encode($sup));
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
    $lines === ['Newsletter «Woche 49»', '«Adresse sperren» nach Fehlschlag · Newsletter «Woche 49»', '«Adresse sperren» nach Fehlschlag · Newsletter Nr. 99999',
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
check('M1 the buckets: 2 neu · 1 schon ja · 3 auf der Sperrliste · 1 ungültig · 1 doppelt; 8 lines read',
    $preview->countLine() === '2 neu · 1 schon ja · 3 auf der Sperrliste (bleiben gesperrt) · 1 ungültig · 1 doppelt' && $preview->read === 8, $preview->countLine());
check('M2 the notes name each skipped line: the Sperrliste address with its reason «bleibt gesperrt», the invalid one, the duplicate with its first line',
    in_array('Zeile 4: weg@example.ch steht auf der Sperrliste (abgemeldet), bleibt gesperrt', $preview->notes, true)
    && in_array('Zeile 5: dora@example.ch steht auf der Sperrliste (unzustellbar), bleibt gesperrt', $preview->notes, true)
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
check('M8 idempotent: the same import again → 0 neu · 3 schon ja; apply writes 0',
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
$rows3 = SubscriberImport::decodeRows(SubscriberImport::encodeRows(SubscriberImport::readCsv("E-Mail;Name;Briefanrede;Vorname\nneu6@example.ch;Nora;Liebe Nora;Nora\nanna@example.ch;Anna;Hallo Anna;Anna\n", $languages)), $languages);
$import->apply($rows3, 'Markt', $import->check($rows3)->fingerprint(), 'max.muster', $later);
$letters = [$subscriberRow('neu6@example.ch')['letter_salutation'] ?? null, $subscriberRow('anna@example.ch')['letter_salutation'], $subscriberRow('neu6@example.ch')['first_name'] ?? null, $subscriberRow('anna@example.ch')['first_name']];
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email = 'neu6@example.ch'");
check('M9a the import writes the Briefanrede and the first name of a NEW address; an existing subscriber stays as it is', $letters === ['Liebe Nora', '', 'Nora', ''], json_encode($letters));
$mayaId = $neverAsked('maya@example.ch');
$rows4  = SubscriberImport::readPaste("maya@example.ch, Maya Meier\nneu7@example.ch, Neu Sieben", 'de', $languages);
$check4 = $import->check($rows4);
$count4 = $import->apply($rows4, 'Markt', $check4->fingerprint(), 'max.muster', $later);
$maya   = $subscriberRow('maya@example.ch');
check('M9b an address whose marketing record was never asked is counted on its own and taken: the import records the yes on that record — name and language of the line, the Briefanrede it leaves empty stays —, the other address gets its own',
    $check4->countLine() === '1 neu · 1 bisher nie gefragt' && $check4->submitLabel() === '2 Adressen übernehmen' && $maya['letter_salutation'] === 'Liebe Kora' && $count4 === 2 && (int) $maya['id'] === $mayaId && $maya['state'] === 'active' && $maya['name'] === 'Maya Meier' && $maya['language'] === 'de'
    && $maya['consent_source'] === 'Markt' && str_starts_with((string) $maya['consent_at'], '2026-12-05 11:00') && $maya['first_name'] === 'Kora' && $subscriberRow('neu7@example.ch')['state'] === 'active', json_encode([$check4->countLine(), $maya]));
$neverAsked('nils@example.ch');
$rows5 = SubscriberImport::readPaste("neu8@example.ch, Neu Acht\nnils@example.ch, Nils", 'de', $languages);
$lost5 = $meanwhile('nils@example.ch', static fn() => caught(static fn() => $import->apply($rows5, 'Markt', $import->check($rows5)->fingerprint(), 'max.muster', $later), ImportChanged::class));
check('M9c one of the addresses gets its answer in the same moment: NOTHING of the import is written (the first row rolled back), the new preview «1 neu · 1 schon ja»',
    $lost5 instanceof ImportChanged && $lost5->preview->countLine() === '1 neu · 1 schon ja' && $subscriberRow('neu8@example.ch') === null && $subscriberRow('nils@example.ch')['name'] === 'Schneller',
    is_string($lost5) ? $lost5 : (string) $lost5?->preview->countLine());
$db->executeStatement("DELETE FROM newsletter_subscriber WHERE email IN ('maya@example.ch', 'neu7@example.ch', 'nils@example.ch')");
check('M10 a CSV row with an unknown language gets the installation default (empty) and a note',
    in_array('Zeile 2: Sprache «it» gibt es hier nicht, die Standardsprache gilt',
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
$allMails = ['anna@example.ch', 'beat@example.ch', 'neu1@example.ch', 'neu2@example.ch', 'nora@example.ch'];
$neverAsked('nora@example.ch');
check('Q1 the list holds EVERY record, whatever it answered, sorted by address', $emailsOf($subs->search(new SubscriberSearch(), 0, 50)) === $allMails
    && $subs->countSearch(new SubscriberSearch()) === 5, json_encode($emailsOf($subs->search(new SubscriberSearch(), 0, 50))));
$all = $subs->search(new SubscriberSearch(), 0, 50);
check('Q2 a row: id, address, name, language, the answer with ITS origin and time, undeliverable beside it; a record never asked has neither origin nor time; record() is the same row',
    $all[2]['undeliverable'] === true && $all[2]['answer'] === 'yes' && $all[0]['undeliverable'] === false && $all[0]['at']?->format('Y-m-d H:i') === '2026-11-28 09:30'
    && $all[0]['origin'] === 'Anmeldeliste Markt Schwyz 2026' && $all[0]['language'] === 'de' && is_int($all[0]['id']) && [$all[1]['answer'], $all[1]['origin'], $all[1]['at']?->format('Y-m-d H:i')] === ['no', 'Von Hand abgemeldet', '2026-12-05 11:00']
    && [$all[4]['answer'], $all[4]['origin'], $all[4]['at']] === ['never_asked', '', null] && $subs->record($all[1]['id']) == $all[1] && $subs->record(999999) === null, json_encode($all, JSON_UNESCAPED_UNICODE));
$byAnswer = static fn(string $answer): array => $emailsOf($subs->search(new SubscriberSearch(answer: $answer), 0, 50));
$db->insert('newsletter_suppression', ['email' => 'nora@example.ch', 'reason' => 'unsubscribed', 'origin' => 'newsletter:' . $nl->getId(), 'created_at' => '2026-12-06 07:08:09', 'unsubscribed' => 1]);
$noraNo = [$byAnswer('no'), $subs->search(new SubscriberSearch(email: 'nora'), 0, 1)[0], MarketingRecords::create()->answer('nora@example.ch')];
$db->executeStatement("DELETE FROM newsletter_suppression WHERE email = 'nora@example.ch'");
check('Q3 the filter: ja (also the undeliverable one), nein, nie gefragt; a «no» that stands on the suppression list alone is a «no» here too, with the list\'s origin and time — as `MarketingRecords::answer()` says it',
    $byAnswer('yes') === ['anna@example.ch', 'neu1@example.ch', 'neu2@example.ch'] && $byAnswer('no') === ['beat@example.ch'] && $byAnswer('never_asked') === ['nora@example.ch'] && $subs->countSearch(new SubscriberSearch(answer: 'no')) === 1
    && $noraNo[0] === ['beat@example.ch', 'nora@example.ch'] && $noraNo[1]['origin'] === 'Newsletter «Woche 49»' && $noraNo[1]['at']->format('Y-m-d H:i:s') === '2026-12-06 07:08:09' && $noraNo[2] === 'no', json_encode($noraNo, JSON_UNESCAPED_UNICODE));
check('Q4 search contained in address / name / origin; LIKE wildcards typed are literal',
    $emailsOf($subs->search(new SubscriberSearch(email: 'NEU'), 0, 50)) === ['neu1@example.ch', 'neu2@example.ch']
    && $emailsOf($subs->search(new SubscriberSearch(name: 'zwei'), 0, 50)) === ['neu2@example.ch']
    && $emailsOf($subs->search(new SubscriberSearch(origin: 'Schwyz'), 0, 50)) === ['anna@example.ch']
    && $subs->countSearch(new SubscriberSearch(email: '%')) === 0);
// The stored origins behind the words.
$setOrigin = static fn(string $email, array $row): int => (int) $db->update('newsletter_subscriber', $row, ['email' => $email]);
$wordOf    = static fn(string $email): string => $subs->search(new SubscriberSearch(email: $email), 0, 1)[0]['origin'];
$beatWas   = $subscriberRow('beat@example.ch')['refused_source'];
$words     = [];
foreach (['newsletter:' . $nl->getId(), 'newsletter:99999', 'backend', '', 'newsletter:x'] as $stored) { $setOrigin('beat@example.ch', ['refused_source' => $stored]); $words[] = $wordOf('beat@example.ch'); }
$setOrigin('beat@example.ch', ['refused_source' => 'newsletter:' . $nl->getId()]);
$neu2Was = $subscriberRow('neu2@example.ch')['consent_source'];
$setOrigin('neu2@example.ch', ['consent_source' => 'newsletter:' . $nl->getId()]);
$found = [$emailsOf($subs->search(new SubscriberSearch(origin: 'woche 49'), 0, 50)), $emailsOf($subs->search(new SubscriberSearch(origin: 'Seite «Werbung»'), 0, 50)), $subs->countSearch(new SubscriberSearch(origin: 'newsletter:')), $subs->countSearch(new SubscriberSearch(origin: 'newsletter «'))];
$sorted = $emailsOf($subs->search(new SubscriberSearch(sort: 'origin', descending: true), 0, 50));
check('Q4a the origin in words and searched AS SHOWN: a «no» over a newsletter by the newsletter\'s title (a deleted one by number), by hand, nothing recorded, anything else as stored; a yes over a newsletter = the page «Werbung»; the stored `newsletter:` finds nothing; sorted by the words',
    $words === ['Newsletter «Woche 49»', 'Newsletter Nr. 99999', 'Von Hand abgemeldet', '', 'newsletter:x'] && $wordOf('neu2@example.ch') === 'Seite «Werbung»'
    && $found === [['beat@example.ch'], ['neu2@example.ch'], 0, 1] && $sorted[0] === 'neu2@example.ch' && $sorted[4] === 'nora@example.ch', json_encode([$words, $found, $sorted], JSON_UNESCAPED_UNICODE));
$setOrigin('beat@example.ch', ['refused_source' => $beatWas]);
// ADR-064 (plan S8): the person's click on a sign-up's confirmation link stores `signup:<request id>`.
$signUpWords = [];
foreach (['signup:17', 'signup:x', 'signup:'] as $stored) { $setOrigin('neu2@example.ch', ['consent_source' => $stored]); $signUpWords[] = $wordOf('neu2@example.ch'); }
$setOrigin('neu2@example.ch', ['consent_source' => 'signup:17']);
$signUpFound = [$emailsOf($subs->search(new SubscriberSearch(origin: 'anmeldung'), 0, 50)), $subs->countSearch(new SubscriberSearch(origin: 'signup:')), $subs->record((int) $subscriberRow('neu2@example.ch')['id'])['yesOrigin'] ?? null];
$setOrigin('neu2@example.ch', ['consent_source' => $neu2Was]);
check('Q4b a yes stored as `signup:<id>` reads «Anmeldung» — in the column, searched as shown (the stored `signup:` finds nothing), in the window\'s «Letztes Ja»; `signup:` without a number stays as stored',
    $signUpWords === ['Anmeldung', 'signup:x', 'signup:'] && $signUpFound === [['neu2@example.ch'], 0, 'Anmeldung'], json_encode([$signUpWords, $signUpFound], JSON_UNESCAPED_UNICODE));
check('Q5 sorts: name descending, time of the answer descending (never asked last); paging (offset, limit)',
    $emailsOf($subs->search(new SubscriberSearch(sort: 'name', descending: true), 0, 50))[0] === 'neu2@example.ch'
    && array_slice($emailsOf($subs->search(new SubscriberSearch(sort: 'at', descending: true), 0, 50)), 3) === ['anna@example.ch', 'nora@example.ch']
    && $emailsOf($subs->search(new SubscriberSearch(), 1, 1)) === ['beat@example.ch']);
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
$listHtml = $page('listAction', ['rows' => $all, 'interests' => [], 'lists' => new MarketingLists(), 'definition' => $sDef, 'state' => $state, 'paging' => $state->paging(5)]);
check('Q8 the list renders: a fetch region, the count, a row per record led by its ⋮ alone (no icon beside it), the answers in words, «unzustellbar» beside its «ja», origin and time in their own columns',
    str_contains($listHtml, 'data-fetch-region="' . $sDef->region() . '"') && substr_count($listHtml, 'data-menu-open') === 5 && !str_contains($listHtml, 'data-window-open') && !str_contains($listHtml, 'be-list__state')
    && str_contains($listHtml, SubscribersLayout::BASE . '/actions?id=' . $all[0]['id']) && preg_match('#>ja</span>&nbsp; <span class="badge badge--danger">unzustellbar</span>#', $listHtml) === 1
    && substr_count($listHtml, '>ja<') === 3 && substr_count($listHtml, '>nein<') === 1 && substr_count($listHtml, '>nie gefragt<') === 1
    && str_contains($listHtml, '>Anmeldeliste Markt Schwyz 2026</label>') && str_contains($listHtml, '>28.11.2026 09:30</span>') && str_contains($listHtml, 'title="Marketing-Datensätze">5</span>'));
$interestHtml = $page('listAction', ['rows' => [['periodicity' => 'monthly'] + $all[0], ['periodicity' => 'old'] + $all[1]], 'interests' => [$all[0]['id'] => ['wine', 'gone']], 'lists' => $pLists, 'definition' => $fDef->withHidden([], ['letter', 'periodicity', 'interests']),
    'state' => $state, 'paging' => $state->paging(2)]);
check('Q8a ticked in «Spalten», the project\'s columns show labels, «(nicht mehr vorhanden)» for a key that left its list; unticked or without a list there is no such cell',
    str_contains($interestHtml, 'data-field="periodicity">monatlich<') && str_contains($interestHtml, 'data-field="periodicity">(nicht mehr vorhanden)<') && str_contains($interestHtml, 'data-field="interests">Wein, (nicht mehr vorhanden)<')
    && preg_match_all('/class="be-list__cell[ "]/', $interestHtml) === 2 * 10 && !str_contains($listHtml, 'data-field="interests"') && !str_contains($listHtml, 'data-field="letter"'), (string) preg_match_all('/class="be-list__cell[ "]/', $interestHtml));
$emptyOf = static fn(array $query): string => $page('listAction', ['rows' => [], 'interests' => [], 'lists' => new MarketingLists(), 'definition' => $sDef, 'state' => $sDef->read($query), 'paging' => $sDef->read($query)->paging(0)]);
check('Q8b an empty list and a search or filter without a hit say so differently', str_contains($emptyOf([]), 'Noch keine Marketing-Datensätze.') && str_contains($emptyOf(['answer' => 'no']), 'Kein Marketing-Datensatz gefunden.') && str_contains($emptyOf(['f_name' => 'x']), 'Kein Marketing-Datensatz gefunden.'));
$pState  = $pDef->read([]);
$blkHtml = $page('blocked', ['rows' => $supRows, 'origins' => (SubscriberList::create())->originLines($supRows), 'definition' => $pDef, 'state' => $pState, 'paging' => $pState->paging(5)]);
check('Q9 the Sperrliste renders: a ⋮ only on the undeliverable rows (2 of 5), the reason in words, «Herkunft» in words',
    substr_count($blkHtml, 'data-menu-open') === 2 && str_contains($blkHtml, '>abgemeldet<') && str_contains($blkHtml, 'Newsletter «Woche 49»'), (string) substr_count($blkHtml, 'data-menu-open'));
$menuOf = static function (array $record) use ($page, $sDef): array {
    preg_match_all('#<a class="be-menu__item( be-menu__item--danger)?"[^>]* data-window-open="[^"]*/([a-z-]+)\?id=\d+" data-origin="region:' . $sDef->region() . '">.*?</svg> ([^<]+)</a>#', $page('actions', ['record' => $record, 'region' => $sDef->region()]), $m, PREG_SET_ORDER);
    return array_map(static fn(array $i): string => $i[2] . ($i[1] !== '' ? '!' : '') . ' ' . $i[3], $m);
};
check('Q10 the row ⋮ offers what the answer allows, each a window answering the list region: ja — Öffnen, Abmelden …, Löschen …; nie gefragt — Öffnen, Einwilligung erfassen …, Abmelden …; nein — Öffnen, Löschen …',
    $menuOf($all[0]) === ['edit Öffnen', 'confirm-unsubscribe! Abmelden …', 'confirm-delete! Löschen …'] && $menuOf($all[4]) === ['edit Öffnen', 'consent Einwilligung erfassen …', 'confirm-unsubscribe! Abmelden …']
    && $menuOf($all[1]) === ['edit Öffnen', 'confirm-delete! Löschen …'] && $menuOf(['undeliverable' => true] + $all[4]) === ['edit Öffnen', 'confirm-unsubscribe! Abmelden …'], json_encode([$menuOf($all[0]), $menuOf($all[4]), $menuOf($all[1])], JSON_UNESCAPED_UNICODE));
$editHtml = $editPage(['record' => $all[0], 'form' => ['first_name' => 'Anna', 'name' => 'M.', 'letter_salutation' => 'Liebe Anna'] + $newForm, 'entityCsrf' => 'tok']);
check('Q11 the window of an existing record: «Speichern», address and answer as facts — no read-only field —, the entity token, its record mark',
    str_contains($editHtml, '>Speichern</button>') && !str_contains($editHtml, ' readonly') && !str_contains($editHtml, 'name="email"') && str_contains($editHtml, 'anna@example.ch') && str_contains($editHtml, 'name="entity_csrf" value="tok"')
    && str_contains($editHtml, 'data-window-entity="newsletterSubscriber:' . $all[0]['id'] . '"'));

// The column chooser «Spalten» (list-columns-bauplan C4, 2026-12-09): one choice per tab — the chosen
// definition as ColumnChoice::apply() hands it (withHidden(): the stored hidden ids).
$spIds = static fn($def, bool $fixed): array => array_values(array_map(static fn($c) => $fixed ? $c->label : $c->id, array_filter($def->declared(), static fn($c) => $fixed ? $c->fixed : $c->isChoosable())));
check('Q12 «Spalten»: the records — «E-Mail» fixed, Name, Briefanrede (`letter`), Sprache (`language`), Werbung (`advertising`), Herkunft, Zeitpunkt (`at`) choosable; the Sperrliste (its own choice) — «E-Mail» fixed, Grund, Seit (`since`), Herkunft (`origin`) choosable, three: the rule\'s least',
    $spIds($sDef, false) === ['f_name', 'letter', 'language', 'advertising', 'f_origin', 'at'] && $spIds($sDef, true) === ['E-Mail']
    && $spIds($pDef, false) === ['f_reason', 'since', 'origin'] && $spIds($pDef, true) === ['E-Mail'] && $sDef->id !== $pDef->id);
$spSDef   = $sDef->withHidden(['f_name', 'letter', 'f_origin', 'f_email']);
$spSState = $spSDef->read(['f_origin' => 'Schwyz', 'f_email' => 'anna', 'answer' => 'yes']);
$spList   = $page('listAction', ['rows' => $all, 'interests' => [], 'lists' => new MarketingLists(), 'definition' => $spSDef, 'state' => $spSState, 'paging' => $spSState->paging(5)]);
check('Q13 the records with a hidden set (Name, Herkunft, Briefanrede; the fixed «E-Mail» ignored): head and every row carry the same five cells (⋮ · E-Mail · Sprache · Werbung · Zeitpunkt); the search of the hidden «Herkunft» ends, the address search and the filter stay; «Spalten (4 von 7)» at the header\'s left',
    count($spSDef->columns()) === 5 && preg_match_all('/class="be-list__col[ "]/', $spList) === 5 && preg_match_all('/class="be-list__cell[ "]/', $spList) === 5 * 5
    && !str_contains($spList, 'data-field="origin"') && !str_contains($spList, 'data-field="name"') && str_contains($spList, 'data-field="language"')
    && $spSState->value('f_origin') === '' && $spSState->extra('answer') === 'yes'
    && str_contains($spList, '>Spalten (4 von 7) <span') && substr_count($spList, ' checked disabled>') === 1 && str_contains($spList, 'name="list" value="newsletter-subscribers"')
    && str_contains($spList, 'name="csrf_token" value="tok-sub"') && str_contains($spList, 'name="return" value="' . SubscribersLayout::BASE . '/list?f_email=anna&amp;answer=yes"')
    && strpos($spList, 'popovertarget="newsletter-subscribers-columns"') < strpos($spList, '>Zurücksetzen</a>'),
    mb_substr(strip_tags($spList), 0, 200) . (preg_match('/Spalten [^<]*/', $spList, $sp) === 1 ? $sp[0] : '') . (preg_match('/name="return" value="[^"]*"/', $spList, $sp) === 1 ? $sp[0] : ''));
$spPDef   = $pDef->withHidden(['origin', 'since']);
$spPState = $spPDef->read([]);
$spBlk    = $page('blocked', ['rows' => $supRows, 'origins' => (SubscriberList::create())->originLines($supRows), 'definition' => $spPDef, 'state' => $spPState, 'paging' => $spPState->paging(count($supRows))]);
$spTrait  = (string) file_get_contents($root . '/packages/module-newsletter/src/Ui/Subscribers/SubscribersControllerTrait.php');
$spHelp   = $page('list.help', []);
check('Q14 the Sperrliste with Seit and Herkunft hidden: three cells per row (⋮ · E-Mail · Grund) — the default sort «Seit» stays the order; «Spalten (2 von 4)» on its own list id; without a choice the Sperrliste shows every column and the plain «Spalten», the records all but the one off by default; the trait builds both lists through `ColumnChoice::apply()`; the help names «Spalten» per tab',
    preg_match_all('/class="be-list__col[ "]/', $spBlk) === 3 && preg_match_all('/class="be-list__cell[ "]/', $spBlk) === 3 * count($supRows)
    && !str_contains($spBlk, 'data-field="since"') && !str_contains($spBlk, 'data-field="origin"') && $spPState->sort === 'since'
    && str_contains($spBlk, '>Spalten (2 von 4) <span') && str_contains($spBlk, 'name="list" value="newsletter-suppressions"') && str_contains($spBlk, 'action="' . \Z77\Shared\Listing\ColumnChoice::ENDPOINT . '"')
    && preg_match_all('/class="be-list__col[ "]/', $listHtml) === 7 && preg_match('/>Spalten \(6 von 7\) <span class="be-caret" aria-hidden="true">/', $listHtml) === 1
    && preg_match_all('/class="be-list__col[ "]/', $blkHtml) === 5 && preg_match('/>Spalten <span class="be-caret" aria-hidden="true">/', $blkHtml) === 1
    && str_contains($spTrait, '$definition = ColumnChoice::apply(SubscriberListing::definition($lists));') && str_contains($spTrait, '$definition = ColumnChoice::apply(SuppressionListing::definition());')
    && str_contains($spHelp, '<strong>Spalten</strong>') && str_contains($spHelp, 'je Reiter eine eigene Wahl'));

// ── R. the marketing record: yes, person, project fields, deletion, lock ─

echo "R. The marketing record (consent of a record never asked, the two name fields, the project's fields, the deletion, the lock)\n";
/** An address provider of the project: $emails as it lists them, null = it throws; $consents: the yes recorded on a contact, by address. */
final class SubscribersHarnessAddresses implements \Z77\Module\Newsletter\Marketing\AddressProvider
{
    /** @var list<string>|null */
    public static ?array $emails = [];
    /** @var array<string, array{string, string}> source, time */
    public static array $consents = [];
    public function addresses(): iterable
    {
        foreach (self::$emails ?? throw new \RuntimeException('Adressliste nicht erreichbar.') as $email) {
            yield new \Z77\Module\Newsletter\Marketing\MarketingAddress($email, 'Aus der Liste', 'Lia', 'fr', 'Liebe Lia',
                self::$consents[$email][0] ?? '', isset(self::$consents[$email]) ? new \DateTimeImmutable(self::$consents[$email][1]) : null);
        }
    }
}
$config = static fn(string $key, array $value) => $write('project/shop/src/App/Config/' . $key . 'Config.inc.php', '<?php return ' . var_export($value, true) . ';');
$config('marketingInterests', $pLists->interests());
$config('marketingDateLabels', $pLists->dateLabels());
$config('marketingPeriodicities', $pLists->periodicities());
$config('marketingAddresses', ['abo' => SubscribersHarnessAddresses::class]);
$db->executeStatement('DELETE FROM newsletter_subscriber');
$db->executeStatement('DELETE FROM newsletter_suppression');
$em   = $wireDi();
$list = SubscriberList::create();
$stay = static fn(array $row, array $but): array => array_diff_key($row, array_flip([...$but, 'updated_at']));
$why  = static fn(callable $fn): string => (($e = caught($fn, SubscriberRefused::class)) === null ? 'not refused' : $e->field . '|' . $e->getMessage());
$day  = static fn(string $at): DateTimeImmutable => new DateTimeImmutable($at);

$noraId = $neverAsked('nora@example.ch');
$list->records->setFields($noraId, 'monthly', ['birthday' => $day('1984-05-17')], ['wine'], $now);
$before = $subscriberRow('nora@example.ch');
$noFrom = $why(fn() => $list->consent($noraId, ' ', null, 'max.muster', $now));
$future = $why(fn() => $list->consent($noraId, 'Telefon', $later, 'max.muster', $now));
$same   = $subscriberRow('nora@example.ch') === $before;
$list->consent($noraId, ' Gespräch Messe ', $day('2026-12-01 15:30'), 'max.muster', $now);
$after  = $subscriberRow('nora@example.ch');
$yesCols = ['state', 'consent_source', 'consent_at'];
check('R1 «Einwilligung erfassen»: origin (required) and time (not in the future) make a record never asked a yes; the person, the project\'s fields and who created it stay',
    $noFrom === 'consent_source|Bitte angeben, woher die Einwilligung kommt.' && str_starts_with($future, 'consent_at|') && $same
    && [$after['state'], $after['consent_source'], substr((string) $after['consent_at'], 0, 16)] === ['active', 'Gespräch Messe', '2026-12-01 15:30'] && $stay($after, $yesCols) === $stay($before, $yesCols)
    && $list->records->fields($noraId)['interests'] === ['wine'], json_encode([$noFrom, $future, $after], JSON_UNESCAPED_UNICODE));
$otherId = $neverAsked('otto@example.ch');
$suppress('otto@example.ch', NewsletterSuppression::REASON_UNDELIVERABLE, 'backend');
$ruthId = $neverAsked('ruth@example.ch');
$suppress('ruth@example.ch', NewsletterSuppression::REASON_UNSUBSCRIBED, 'newsletter:1');
check('R2 «Einwilligung erfassen» is refused for a yes, an undeliverable address, a «no» that stands on the Sperrliste alone, an unknown record; nothing written',
    $why(fn() => $list->consent($noraId, 'x', null, 'm', $now)) === '|Hat am 01.12.2026 schon ja gesagt.' && $why(fn() => $list->consent($otherId, 'x', null, 'm', $now)) === '|Steht als unzustellbar auf der Sperrliste.'
    && $why(fn() => $list->consent($ruthId, 'x', null, 'm', $now)) === '|Hat am 05.12.2026 nein gesagt. Das ändert nur die Person selbst.' && str_contains($why(fn() => $list->consent(999999, 'x', null, 'm', $now)), 'gibt es nicht mehr')
    && $subscriberRow('otto@example.ch')['state'] === 'never_asked' && $subscriberRow('ruth@example.ch')['state'] === 'never_asked');

$full = [NewsletterSubscriber::fullName('Anna', 'Muster'), NewsletterSubscriber::fullName('', 'Muster'), NewsletterSubscriber::fullName('Anna', ''), NewsletterSubscriber::fullName('Anna', 'Muster Anna'), NewsletterSubscriber::fullName('Anna', 'Annaheim')];
$named = static function (string $first, string $name) use ($list, $noraId, $later): array {
    $r = $list->change($noraId, $name, 'fr', $later, null, $first);
    return [$r->getFirstName(), $r->getNameAfterFirst(), $r->getName()];
};
$db->update('newsletter_subscriber', ['first_name' => 'Anna', 'name' => 'Muster Anna'], ['id' => $noraId]);
$em   = $wireDi();
$list = SubscriberList::create();
$names = [$named('Anna', 'Muster Anna'), $named('Anna', 'Muster'), $named('Anna', 'Meier'), $named('', 'Meier'), $named('Bea', '')];
check('R3 the two name fields: the full name is «Vorname Name», a name that holds the first name already stays as written; saving the fields untouched keeps the stored name',
    $full === ['Anna Muster', 'Muster', 'Anna', 'Muster Anna', 'Anna Annaheim']
    && $names === [['Anna', 'Muster Anna', 'Muster Anna'], ['Anna', 'Muster', 'Anna Muster'], ['Anna', 'Meier', 'Anna Meier'], ['', 'Meier', 'Meier'], ['Bea', '', 'Bea']], json_encode([$full, $names], JSON_UNESCAPED_UNICODE));

// The project's fields as the window posts them.
$fieldsNow = static function (int $id) use ($list): array { $f = $list->records->fields($id); $f['dates'] = array_map(static fn($d) => $d->format('Y-m-d'), $f['dates']); return array_values($f); };
$post      = static fn(string $periodicity, array $dates, array $interests): array => ['periodicity' => $periodicity, 'dates' => $dates, 'interests' => $interests];
$save      = static fn(array $fields, string $first = 'Bea') => $list->change($noraId, 'Test', 'de', $later, null, $first, $fields);
$save($post('', ['birthday' => '1990-01-02', 'customer-since' => ''], ['wine', 'cheese']));
$wrote = $fieldsNow($noraId);
$db->insert('newsletter_subscriber_interest', ['subscriber_id' => $noraId, 'interest_key' => 'old']);
$db->insert('newsletter_subscriber_date', ['subscriber_id' => $noraId, 'label_key' => 'old-day', 'date_value' => '2001-02-03']);
$db->update('newsletter_subscriber', ['periodicity' => 'weekly'], ['id' => $noraId]);
$save($post('weekly', ['birthday' => '1990-01-02', 'old-day' => '2001-02-03'], ['cheese', 'old']));
$gone  = $fieldsNow($noraId);
$why3  = [$why(fn() => $save($post('daily', [], []), 'Neu')), $why(fn() => $save($post('', ['birthday' => '31.12.1990'], []), 'Neu')), $why(fn() => $save($post('', ['birthday' => '2026-02-30'], []), 'Neu')),
    $why(fn() => $save($post('', ['old-day' => '2001-02-04'], []), 'Neu')), $why(fn() => $save($post('', [], ['nope']), 'Neu'))];
$unchanged = $fieldsNow($noraId) === $gone && $subscriberRow('nora@example.ch')['first_name'] === 'Bea';
$save($post('', ['old-day' => ''], []));
$emptied = $fieldsNow($noraId);
check('R4 the project\'s fields are saved with the person: offered keys written, a key its list no longer holds kept while it is posted and gone when it is not; another value refused at its field with nothing written — not the name either',
    $wrote === ['', ['birthday' => '1990-01-02'], ['cheese', 'wine']] && $gone === ['weekly', ['birthday' => '1990-01-02', 'old-day' => '2001-02-03'], ['cheese', 'old']]
    && array_map(static fn(string $w): string => strtok($w, '|'), $why3) === ['periodicity', 'date_birthday', 'date_birthday', 'date_old-day', 'interests'] && $unchanged
    && $emptied === ['', ['birthday' => '1990-01-02'], []], json_encode([$wrote, $gone, $why3, $emptied], JSON_UNESCAPED_UNICODE));

$miaId = $neverAsked('mia@example.ch');
$list->records->setFields($miaId, 'monthly', ['birthday' => $day('1984-05-17'), 'customer-since' => $day('2020-01-01')], ['wine'], $now);
$list->add('mia@example.ch', 'Meier', 'de', 'Telefon', null, 'max.muster', $now, '', 'Mia', $post('', ['birthday' => '1985-06-18'], ['cheese']));
$mia = $subscriberRow('mia@example.ch');
$list->add('new@example.ch', 'Neu', 'de', 'Telefon', null, 'max.muster', $now, 'Liebe Nele', 'Nele', $post('monthly', ['customer-since' => '2026-01-01'], ['wine']));
$new = $subscriberRow('new@example.ch');
$half = $why(fn() => $list->add('half@example.ch', 'H', 'de', 'Telefon', null, 'max.muster', $now, '', '', $post('daily', [], [])));
check('R5 «+ Datensatz» with the project\'s fields: on a record never asked they come on top of the stored ones; a new one gets its first name, full name and fields; a refused value writes no record',
    $fieldsNow($miaId) === ['monthly', ['birthday' => '1985-06-18', 'customer-since' => '2020-01-01'], ['cheese', 'wine']] && [$mia['name'], $mia['first_name'], $mia['letter_salutation'], $mia['state']] === ['Mia Meier', 'Mia', 'Liebe Kora', 'active']
    && [$new['name'], $new['first_name'], $new['letter_salutation']] === ['Nele Neu', 'Nele', 'Liebe Nele'] && $fieldsNow((int) $new['id']) === ['monthly', ['customer-since' => '2026-01-01'], ['wine']]
    && str_starts_with($half, 'periodicity|') && $subscriberRow('half@example.ch') === null, json_encode([$fieldsNow($miaId), $mia, $new, $half], JSON_UNESCAPED_UNICODE));

foreach (['marketingInterests', 'marketingDateLabels', 'marketingPeriodicities'] as $key) { $config($key, []); }
$em   = $wireDi();
$list = SubscriberList::create();
$list->change($miaId, 'Meier', 'de', $later, null, 'Mia', $post('', [], []));
$keptAll = $list->records->fields($miaId);
check('R6 a project that dropped its lists: saving a record keeps what was stored (the window shows no such field)', $keptAll['periodicity'] === 'monthly' && count($keptAll['dates']) === 2 && $keptAll['interests'] === ['cheese', 'wine']);
$config('marketingInterests', $pLists->interests());
$config('marketingDateLabels', $pLists->dateLabels());
$config('marketingPeriodicities', $pLists->periodicities());
$em   = $wireDi();
$list = SubscriberList::create();

// The deletion and what comes back.
$children = static fn(int $id): int => (int) $db->fetchOne('SELECT (SELECT COUNT(*) FROM newsletter_subscriber_interest WHERE subscriber_id = ?) + (SELECT COUNT(*) FROM newsletter_subscriber_date WHERE subscriber_id = ?)', [$id, $id]);
$lisaId   = $neverAsked('lisa@example.ch');
SubscribersHarnessAddresses::$emails = ['Mia@Example.ch', 'ruth@example.ch'];
$comes = [$list->answerAfterDelete('mia@example.ch'), $list->answerAfterDelete('ruth@example.ch'), $list->answerAfterDelete('new@example.ch')];
SubscribersHarnessAddresses::$consents = ['Mia@Example.ch' => ['Messe', '2026-11-03 09:15:00'], 'ruth@example.ch' => ['Messe', '2026-11-03 09:15:00']];
array_push($comes, $list->answerAfterDelete('mia@example.ch'), $list->answerAfterDelete('ruth@example.ch'));
SubscribersHarnessAddresses::$consents = [];
SubscribersHarnessAddresses::$emails = null;
$comes[] = $list->answerAfterDelete('mia@example.ch');
SubscribersHarnessAddresses::$emails = ['Mia@Example.ch', 'ruth@example.ch'];
$refusedDelete = $why(fn() => $list->delete($lisaId));
$had = $children($miaId);
$list->delete($miaId);
$goneMia = [$subscriberRow('mia@example.ch'), $children($miaId)];
$list->records->reconcile($later);
$back = $subscriberRow('mia@example.ch');
$list->delete($ruthId);
$list->records->reconcile($later);
$ruth = $subscriberRow('ruth@example.ch');
check('R7 delete: refused for a record never asked; a yes goes with its dates and interests; the provider lists the address still — it comes back as never asked, a «no» on the Sperrliste as a «no», exactly what the confirmation announced — with a yes recorded on the contact it would come back as a yes, never over the «no» (a provider that throws: nothing announced)',
    $comes === ['never_asked', 'no', null, 'yes', 'no', null] && str_contains($refusedDelete, 'wurde nie gefragt') && $subscriberRow('lisa@example.ch') !== null
    && $had === 4 && $goneMia === [null, 0] && [$back['state'], $back['consent_source'], $back['name']] === ['never_asked', '', 'Aus der Liste'] && $ruth['state'] === 'unsubscribed', json_encode([$comes, $refusedDelete, $had, $back, $ruth], JSON_UNESCAPED_UNICODE));

// Behind the writers' lock (NEWSLETTER-RECORD-LOCK-001): another process holds it and deletes the record.
$write('lock-holder.php', <<<'PHP2'
<?php
// argv: repository, installation, record id — another writer: takes the lock, deletes the record 0.8 s later, lets go.
require $argv[1] . '/vendor/autoload.php';
$c  = require $argv[2] . '/config/client/database.inc.php';
$db = \Doctrine\DBAL\DriverManager::getConnection(['driver' => 'pdo_mysql', 'host' => $c['host'], 'user' => $c['user'], 'password' => $c['password'], 'dbname' => $c['name']]);
$name = "CONCAT('z77-newsletter-records-', MD5(DATABASE()))";
echo (int) $db->fetchOne("SELECT GET_LOCK({$name}, 5)") === 1 ? "ready\n" : "no lock\n";
usleep(800000);
$db->executeStatement('DELETE FROM newsletter_subscriber WHERE id = ?', [(int) $argv[3]]);
$db->fetchOne("SELECT RELEASE_LOCK({$name})");
PHP2);
$behind = static function (string $email, callable $fn) use ($list, $subscriberRow, $now, $base, $root): array {
    $list->add($email, 'L', 'de', 'Telefon', null, 'max.muster', $now);
    $id   = (int) $subscriberRow($email)['id'];
    $proc = proc_open([PHP_BINARY, $base . '/lock-holder.php', $root, $base, (string) $id], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
    $said = trim((string) fgets($pipes[1]));
    $got  = 'written';
    try { $fn($id); } catch (\Throwable $e) { $got = $e::class; }
    stream_get_contents($pipes[1]);
    proc_close($proc);
    return [$said, $got, $subscriberRow($email)];
};
$locked = [
    $behind('lock1@example.ch', static fn(int $id) => $list->change($id, 'Neu', 'de', $later)),
    $behind('lock2@example.ch', static fn(int $id) => $list->delete($id)),
    $behind('lock3@example.ch', static fn(int $id) => $list->records->setFields($id, 'monthly', [], ['wine'], $later)),
];
$orphans = (int) $db->fetchOne('SELECT COUNT(*) FROM newsletter_subscriber_interest i LEFT JOIN newsletter_subscriber s ON s.id = i.subscriber_id WHERE s.id IS NULL');
check('R8 change, delete and the project\'s fields wait for the writers\' lock: what its holder did is what they find — the record is gone, nothing is written, no orphan row',
    $locked === [['ready', SubscriberRefused::class, null], ['ready', SubscriberRefused::class, null], ['ready', \OutOfBoundsException::class, null]] && $orphans === 0, json_encode([$locked, $orphans]));

// ── W. the actions ───────────────────────────────────────────────────────

echo "W. The actions (the trait on a host double): windows, saves, commands, refusals, the reconciliation\n";
DI::getInstance()->set('CsrfService', fn() => new class {
    public function getToken(): string { return 'tok-sub'; }
    public function generateEntityToken(string $type, int $id): string { return "{$type}:{$id}"; }
    public function validateEntityToken(string $token, string $type, int $id): bool { return $token === "{$type}:{$id}"; }
}, true);
DI::getInstance()->set('AuthService', fn() => new class { public function getCurrentUser(): object { return new class { public function getUserName(): string { return 'redaktor'; } }; } }, true);
/** The request the next action reads — the DI container keeps the first set(), so the double's data changes. */
$web = new class {
    public array $get = [];
    public ?array $post = null;
    public bool $fetch = true;
    public function getGetParameter(string $p): mixed { return $this->get[$p] ?? null; }
    public function isPost(): bool { return $this->post !== null; }
    public function getPostParameters(): array { return $this->post ?? []; }
    public function getMode(): \Z77\Core\Http\RequestMode { return $this->fetch ? \Z77\Core\Http\RequestMode::Fetch : \Z77\Core\Http\RequestMode::Page; }
    public function getUploadedFile(string $f): ?object { return null; }
};
DI::getInstance()->set('Request', fn() => $web, true);
$screen = static fn() => new class {
    use SubscribersControllerTrait {
        listAction as public; blockedAction as public; actionsAction as public; addAction as public; editAction as public; consentAction as public;
        importAction as public; confirmUnsubscribeAction as public; confirmDeleteAction as public; confirmReleaseAction as public;
    }
    public array $context = [];
    public array $flashes = [];
    public array $partials = [];
    public ?string $redirectedTo = null;
    public object $layoutManager;
    public object $messageService;
    public object $help;
    public function __construct()
    {
        $this->help          = new \Z77\Core\Services\HelpService();
        $this->layoutManager = new class($this) {
            public function __construct(private object $host) {}
            public function removeSection(string $s): void { unset($this->host->partials[$s]); }
            public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->host->partials[$section][] = $name; }
        };
        $this->messageService = new class($this) {
            public function __construct(private object $host) {}
            public function pushFlash(string $type, string $message): void { $this->host->flashes[] = [$type, $message]; }
            public function pushFlashAfterRedirect(string $type, string $message): void { $this->host->flashes[] = [$type, $message, 'redirect']; }
        };
    }
    protected function em() { return DI::getUnifiedEntityManager(); }
    protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
    protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
    protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
    protected function fetchError(string $text): \Z77\Core\Http\Response\FetchResponse { $this->messageService->pushFlash('error', $text); return $this->fetch()->setStatus('error'); }
};
/** Calls an action: [its host, its commands as "action:scope", its status]. */
$call = static function (string $action, array $get = [], ?array $post = null, bool $fetch = true) use ($web, $screen): array {
    [$web->get, $web->post, $web->fetch] = [$get, $post, $fetch];
    $host = $screen();
    $res  = $host->{$action . 'Action'}();
    if (!$res instanceof \Z77\Core\Http\Response\FetchResponse) {
        return [$host, [], ''];
    }
    $built = (fn() => $this->build())->call($res);
    return [$host, array_map(static fn(array $c): string => $c['action'] . ':' . ($c['window'] ?? $c['name'] ?? ''), $built['commands'] ?? []), $built['status'] ?? ''];
};
$tok    = static fn(int $id): string => 'newsletterSubscriber:' . $id;
$region = $sDef->region();
$db->executeStatement('DELETE FROM newsletter_subscriber');
$db->executeStatement('DELETE FROM newsletter_suppression');
$db->executeStatement('DELETE FROM newsletter_subscriber_interest');
$db->executeStatement('DELETE FROM newsletter_subscriber_date');

SubscribersHarnessAddresses::$emails = ['lia@example.ch', 'karl@example.ch'];
[$wList] = $call('list');
$liaId   = (int) $subscriberRow('lia@example.ch')['id'];
$karlId  = (int) $subscriberRow('karl@example.ch')['id'];
[$wAgain] = $call('list', ['answer' => 'yes']);
SubscribersHarnessAddresses::$emails = null;
[$wBroken] = $call('list', [], null, false);
SubscribersHarnessAddresses::$emails = ['lia@example.ch', 'karl@example.ch'];
check('W1 the list reconciles with the providers first: the addresses they list are there at once, never asked; the filter reaches the search; a provider that throws leaves the records reachable and says so; a region load answers the list alone, a page also action cell and toolbar',
    array_column($wList->context['rows'], 'answer', 'email') === ['karl@example.ch' => 'never_asked', 'lia@example.ch' => 'never_asked'] && $wList->flashes === [] && $wList->partials === []
    && $wAgain->context['rows'] === [] && $wAgain->context['state']->extra('answer') === 'yes'
    && count($wBroken->context['rows']) === 2 && count($wBroken->flashes) === 1 && $wBroken->flashes[0][0] === 'error' && str_contains($wBroken->flashes[0][1], 'Adressliste nicht erreichbar') && $wBroken->partials === ['hc1' => ['act'], 'hc2' => ['toolbar']],
    json_encode([$wList->context['rows'], $wBroken->flashes, $wBroken->partials], JSON_UNESCAPED_UNICODE));

[$wNew]        = $call('add', ['_origin' => 'region:' . $region]);
$newPost       = ['email' => 'Nele@example.ch', 'first_name' => 'Nele', 'name' => 'Neu', 'letter_salutation' => '', 'language' => 'de', 'consent_source' => 'Telefon', 'consent_at' => '2026-12-01T09:15', '_origin' => 'region:' . $region];
[$wBad, $badC] = $call('add', [], ['consent_source' => '', 'interests' => ['wine'], '_dirty_base' => 'abcdef01'] + $newPost);
[$wBad2]       = $call('add', [], ['consent_at' => 'gestern'] + $newPost);
[$wSaved, $savedC, $savedS] = $call('add', [], ['periodicity' => 'monthly', 'dates' => ['birthday' => '1984-05-17', 'customer-since' => ''], 'interests' => ['wine', 7]] + $newPost);
$nele = $subscriberRow('nele@example.ch');
check('W2 «+ Datensatz»: the window with the project\'s lists and the time now; a refusal comes back with the sentence at its field and everything typed; saved: the record with its fields, by the signed-in user, window closed and the list reloaded',
    $wNew->partials === ['main' => ['edit']] && $wNew->context['record'] === null && $wNew->context['lists']->interests() === $pLists->interests() && str_starts_with($wNew->context['form']['consent_at'], date('Y-m-d\TH:'))
    && array_keys($wBad->context['errors']) === ['consent_source'] && $wBad->context['form']['email'] === 'Nele@example.ch' && $wBad->context['fields']['interests'] === ['wine'] && $wBad->context['dirtyBase'] === 'abcdef01' && $badC === []
    && array_keys($wBad2->context['errors']) === ['consent_at'] && $savedS === 'success' && $savedC === ['close-window:', 'refresh-region:' . $region]
    && [$nele['name'], $nele['consent_at'], $nele['created_by'], $nele['periodicity']] === ['Nele Neu', '2026-12-01 09:15:00', 'redaktor', 'monthly'] && $children((int) $nele['id']) === 2, json_encode([$wBad->context['errors'], $wBad2->context['errors'], $savedC, $nele], JSON_UNESCAPED_UNICODE));

[$wEdit]   = $call('edit', ['id' => $liaId]);
$editPost  = ['entity_csrf' => $tok($liaId), 'first_name' => 'Lia', 'name' => 'Lang', 'letter_salutation' => '', 'language' => 'de', 'periodicity' => '', 'dates' => ['birthday' => ''], '_origin' => 'region:' . $region,
    'email' => 'other@example.ch', 'consent_source' => 'forged', 'state' => 'active'];
[, $edC]   = $call('edit', ['id' => $liaId], $editPost);
$lia       = $subscriberRow('lia@example.ch');
[$wStale, , $staleS] = $call('edit', ['id' => $liaId], ['entity_csrf' => 'x'] + $editPost);
[$wNone, , $noneS]   = $call('edit', ['id' => 999999]);
[$wPage]   = $call('edit', ['id' => $liaId], $editPost, false);
check('W3 «Öffnen» on a record never asked: the person saves, the answer stays; a posted address, origin or state is not read; a stale entity token and an unknown record are refused; without the script the save redirects to the list',
    $wEdit->context['record']['answer'] === 'never_asked' && $wEdit->context['form']['first_name'] === 'Lia' && $wEdit->context['entityCsrf'] === $tok($liaId) && $edC === ['close-window:', 'refresh-region:' . $region]
    && [$lia['name'], $lia['first_name'], $lia['language'], $lia['state'], $lia['consent_source'], $lia['letter_salutation']] === ['Lia Lang', 'Lia', 'de', 'never_asked', '', ''] && $subscriberRow('other@example.ch') === null
    && $staleS === 'error' && str_contains($wStale->flashes[0][1], 'inzwischen geändert') && $noneS === 'error' && str_contains($wNone->flashes[0][1], 'gibt es nicht mehr') && $wPage->redirectedTo === SubscribersLayout::BASE . '/list', json_encode([$edC, $lia], JSON_UNESCAPED_UNICODE));

[$wCons]     = $call('consent', ['id' => $liaId, '_origin' => 'window:4']);
[$wConsBad]  = $call('consent', ['id' => $liaId], ['entity_csrf' => $tok($liaId), 'consent_source' => '', 'consent_at' => '']);
[$wConsTok, , $tokS] = $call('consent', ['id' => $liaId], ['entity_csrf' => 'x', 'consent_source' => 'Messe', 'consent_at' => '']);
$stillOpen   = $subscriberRow('lia@example.ch')['state'];
[, $consC]   = $call('consent', ['id' => $liaId], ['entity_csrf' => $tok($liaId), 'consent_source' => 'Messe', 'consent_at' => '2026-12-02T10:00', '_origin' => 'window:4']);
$lia         = $subscriberRow('lia@example.ch');
[$wConsTwo, , $twoS] = $call('consent', ['id' => $liaId]);
check('W4 «Einwilligung erfassen …»: its own window, the origin required, the entity token checked; saved it closes, the record window behind it and the list show the yes; on a record that answered it does not open',
    $wCons->partials === ['main' => ['consent']] && $wCons->context['origin'] === 'window:4' && array_keys($wConsBad->context['errors']) === ['consent_source'] && $tokS === 'error' && $stillOpen === 'never_asked'
    && $consC === ['close-window:', 'refresh-window:4', 'refresh-region:' . $region] && [$lia['state'], $lia['consent_source'], $lia['consent_at'], $lia['name']] === ['active', 'Messe', '2026-12-02 10:00:00', 'Lia Lang']
    && $twoS === 'error' && str_contains($wConsTwo->flashes[0][1], 'schon ja gesagt'), json_encode([$consC, $lia, $wConsTwo->flashes], JSON_UNESCAPED_UNICODE));

[$wAsk]    = $call('confirmUnsubscribe', ['id' => $karlId]);
[, $offC]  = $call('confirmUnsubscribe', ['id' => $karlId], ['entity_csrf' => $tok($karlId), '_origin' => 'window:4']);
$karl      = $subscriberRow('karl@example.ch');
[$wDelNo]  = $call('confirmDelete', ['id' => $karlId]);
[$wDelYes] = $call('confirmDelete', ['id' => $liaId]);
[$wDelNew] = $call('confirmDelete', ['id' => (int) $nele['id']]);
[, $delC]  = $call('confirmDelete', ['id' => $liaId], ['entity_csrf' => $tok($liaId), '_origin' => 'window:4']);
$call('list');
$liaBack   = $subscriberRow('lia@example.ch');
[$wNever, , $neverS] = $call('confirmDelete', ['id' => (int) $liaBack['id']], ['entity_csrf' => $tok((int) $liaBack['id'])]);
check('W5 «Abmelden …» works on a record never asked; «Löschen …» says what comes back and closes the window the record was open in; the next list shows the address as never asked again; deleting that one is refused',
    $wAsk->context['confirm']['answer'] === 'never_asked' && $offC === ['close-window:', 'refresh-window:4', 'refresh-region:' . $region] && [$karl['state'], $karl['refused_source']] === ['unsubscribed', 'backend'] && $suppressionRow('karl@example.ch')['reason'] === 'unsubscribed'
    && [$wDelNo->context['confirm']['after'], $wDelYes->context['confirm']['after'], $wDelNew->context['confirm']['after']] === ['no', 'never_asked', null]
    && $delC === ['close-window:', 'close-window:4', 'refresh-region:' . $region] && (int) $liaBack['id'] !== $liaId && $liaBack['state'] === 'never_asked'
    && $neverS === 'error' && str_contains($wNever->flashes[0][1], 'wurde nie gefragt') && $subscriberRow('lia@example.ch') !== null, json_encode([$offC, $karl, $delC, $liaBack, $wNever->flashes], JSON_UNESCAPED_UNICODE));

$winHtml = $page('edit', $wBad->context);
$refHtml = $page('consent', $wConsBad->context);
$lstHtml = $page('listAction', $wList->context);
check('W6 the templates take what the actions give: the refused window with its typed values and the error link, the refused consent, the list',
    str_contains($winHtml, 'value="Nele@example.ch"') && str_contains($winHtml, '1 Fehler') && str_contains($winHtml, 'name="_dirty_base" value="abcdef01"') && str_contains($refHtml, 'Bitte angeben, woher die Einwilligung kommt.') && substr_count($lstHtml, '>nie gefragt<') === 2);

$neleId      = (int) $nele['id'];
$over        = static fn(mixed $c): array => ['id' => $neleId, 'contact' => $c];
$overPages   = [];
foreach (['edit', 'consent', 'confirmUnsubscribe', 'confirmDelete'] as $a) {
    $overPages[$a] = $call($a, ($a === 'consent' ? ['id' => (int) $liaBack['id']] : []) + $over('12'))[0]->context;
}
$overHtml    = $page('edit', $overPages['edit']);
$overCons    = $page('consent', $overPages['consent']);
$overOdd     = array_map(static fn(mixed $c): string => $call('edit', $over($c))[0]->context['contact'], ['0', '-3', '1 OR 1', '"><x', ['7'], '12345678901', null]);
[, $overC]   = $call('edit', $over('12'), ['entity_csrf' => $tok($neleId), 'first_name' => 'Nele', 'name' => 'Neu', 'letter_salutation' => '', 'language' => 'de', '_origin' => 'page']);
check('W7 the window over the contact dialog: `contact=` goes with every address of the window — its form, «Abmelden …», «Löschen …», «Einwilligung erfassen …» and the questions; only a plain number; without module-contact (here) a step answers as ever',
    $overPages['edit']['contact'] === '&contact=12' && substr_count($overHtml, '/edit?id=' . $neleId . '&amp;contact=12"') === 1 && str_contains($overHtml, '/confirm-unsubscribe?id=' . $neleId . '&amp;contact=12"') && str_contains($overHtml, '/confirm-delete?id=' . $neleId . '&amp;contact=12"')
    && str_contains($overCons, '/consent?id=' . (int) $liaBack['id'] . '&amp;contact=12"')
    && str_ends_with($overPages['confirmUnsubscribe']['confirm']['action'], '/confirm-unsubscribe?id=' . $neleId . '&contact=12') && str_ends_with($overPages['confirmDelete']['confirm']['action'], '/confirm-delete?id=' . $neleId . '&contact=12')
    && $overOdd === array_fill(0, 7, '') && !str_contains($winHtml, 'contact=') && $overC[0] === 'close-window:' && !in_array('replace-html:', $overC, true),
    json_encode([$overOdd, $overC, $overPages['confirmDelete']], JSON_UNESCAPED_UNICODE));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
