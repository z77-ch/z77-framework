<?php

/**
 * module-debtor harness (CLI) — P3 part 1: the receivables MASTER DATA
 * (plan §6.1) against a REAL MariaDB (ADR-039 decision 16), throwaway
 * schema per run, created by the modules' own MIGRATIONS through the
 * `z77-db` application (never `SchemaTool`): the harness proves the
 * migration as much as the module.
 *
 * What is load-bearing here:
 *
 *   - (A) `migrate` on an empty database creates `debtor_profile` in
 *     `utf8mb4_unicode_ci` / InnoDB next to contact's and financial's
 *     tables, a second `migrate` is a no-op and `diff` reports NO change
 *     afterwards — the mapping and the migration agree; the profile's only
 *     foreign key goes to `contact`, none to the file-based master data;
 *   - (B) the seeds of the two seeded file entities — «30 Tage netto» and
 *     «10 Tage 2 %, 30 Tage netto», three dunning levels — pass their
 *     validators, resolve by code and keep their umlauts (UTF-8 without
 *     BOM, DATA-JSON-001); payment targets are deliberately NOT seeded;
 *   - (C) payment terms: due days, the discount tiers (percent as an
 *     integer in hundredths, ascending days, falling percent, at most two)
 *     and the per-language document text with its default-language rule;
 *   - (D) the IBAN: MOD-97-10 check digits on REAL numbers, a transposed
 *     pair refused, the QR-IBAN IID range 30000–31999 at its edges, CH / LI
 *     only, and the payment target's ledger account checked softly against
 *     financial — refused when it is a group or inactive, unverified when
 *     module-financial is absent;
 *   - (E) dunning levels: unique level, the fee as `Money` from stored
 *     minor units, no VAT field anywhere in the entity (plan §6.5);
 *   - (F) the debtor profile: CRUD through the service, ONE profile per
 *     contact (validator and unique index), validate-before-mutate on an
 *     update, deactivate — never delete;
 *   - (G) the reference rule for EVERY file master-data type (ADR-043
 *     decision 19): a NEW reference needs an active row, an existing one
 *     keeps a deactivated row, the code is immutable, and no delete method
 *     exists on the write side or the screens;
 *   - (H) the `DebtorAccounts` accessor — since owner decision E2
 *     (2026-09-23) reading the MANDATOR record (`z77/module-mandator`), no
 *     longer `debtorConfig → debtorAccounts`: the KMU start values, a
 *     leftover config key refused loudly, no mandator / an empty field, and
 *     an account that became a group / inactive / unknown after it was saved
 *     — each refused at the point of use with a German message naming the
 *     key and the mandator;
 *   - (I) the four backend fragments render through their traits with their
 *     own header slots, and carry no JavaScript of their own (Rule 7).
 *
 * P3 part 2 — `InvoicingService`, the documents and the accounting port
 * (plan §6.2, §6.6), on top of the state the sections above leave:
 *
 *   - (J) `invoice()`: a draft becomes a document in state `invoicing` —
 *     WITHOUT a number (owner 2026-10-10: drawn at the booking print), the full snapshot (address,
 *     language, terms as applied, lines with rate and label, the tax
 *     summary per code, totals), the 0.05 rounding as a separate line —
 *     also when it is 0.00 (no line) —, line types, a parent with children
 *     at 0.00, a negative quantity, a text line, gross price mode, the rate
 *     by SERVICE date across the 2024 rate change, and NOTHING posted;
 *     every refusal a draft can earn, without a number consumed;
 *   - (K) `reinvoice()`: still no number, a new snapshot, the version
 *     bumped, a stale version refused, the kind immutable, still nothing
 *     posted, the date free to move into another month;
 *   - (L) `finalize()` — the booking print: the number `YYMMnnnn` drawn
 *     and posted ONCE through `LedgerAccountingGateway`, the
 *     posting shape (receivable = gross, revenue per line with the tax data
 *     of the net method, VAT per code, rounding; Σ debit = Σ credit), the
 *     open amount, a second finalize refused, a batch where one document
 *     fails rolled back whole (no state, no number, no entry), the
 *     `NullAccountingGateway`, the gateway selection by config, the
 *     document immutable in `final`, the credit note as the only correction
 *     with its mirrored posting, a tax code with lines of MIXED signs, a
 *     zero document posting nothing;
 *   - (M) source guards: exactly FOUR classes name module-financial (the port
 *     adapter, the subledger reconciliation, the bank account hint and —
 *     ADR-061 C3b — the link to the camt.053; the soft account check moved
 *     to module-mandator with E2), the
 *     document has no setters, no float, the migration count.
 *
 * Run: php tests/module-debtor.php
 * Needs what tests/module-contact.php needs (vendor/ with Doctrine, a
 * reachable MariaDB, credentials in `%USERPROFILE%\.z77\mariadb.txt` or
 * Z77_TEST_DB_*). Nothing is written into the repository; the schema
 * `z77test_<random>` and the temp installation are removed at the end.
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "module-debtor: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $autoload;

use Doctrine\DBAL\DriverManager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Z77\Core\DI;
use Z77\Core\Libraries\CacheManager;
use Z77\Core\Libraries\ConfigManager;
use Z77\Core\Libraries\FileFinder;
use Z77\Core\Services\I18n;
use Z77\Core\Services\ModuleManager;
use Z77\Module\Contact\Entities\Address;
use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Contact\Entities\ContactAddress;
use Z77\Module\Contact\Services\ContactService;
use Z77\Module\Contact\Ui\ContactForm;
use Z77\Module\Debtor\Accounting\AccountingGateways;
use Z77\Module\Debtor\Accounting\AccountingRefusedException;
use Z77\Module\Debtor\Accounting\AccountingUnavailableException;
use Z77\Module\Debtor\Accounting\LedgerAccountingGateway;
use Z77\Module\Debtor\Accounting\NullAccountingGateway;
use Z77\Module\Debtor\Accounting\PostingLine as DebtorPostingLine;
use Z77\Module\Debtor\Accounting\PostingRequest as DebtorPostingRequest;
use Z77\Module\Debtor\Entities\AddressSnapshot;
use Z77\Module\Debtor\Entities\DebtorProfile;
use Z77\Module\Debtor\Entities\DunningLevel;
use Z77\Module\Debtor\Entities\Invoice;
use Z77\Module\Debtor\Entities\InvoiceKind;
use Z77\Module\Debtor\Entities\InvoiceLine;
use Z77\Module\Debtor\Entities\InvoiceState;
use Z77\Module\Debtor\Entities\InvoiceTax;
use Z77\Module\Debtor\Entities\LineType;
use Z77\Module\Debtor\Entities\PaymentTarget;
use Z77\Module\Debtor\Entities\PaymentTerms;
use Z77\Module\Debtor\Invoicing\DocumentNumber;
use Z77\Module\Debtor\Invoicing\InvoiceDraft;
use Z77\Module\Debtor\Invoicing\LineDraft;
use Z77\Module\Debtor\Invoicing\PostingBuilder;
use Z77\Module\Debtor\Invoicing\QrBill;
use Z77\Module\Debtor\Entities\PaymentSnapshot;
use Z77\Module\Debtor\Invoicing\QrReferenceLayout;
use Z77\Shared\Payment\QrReference;
use Z77\Module\Debtor\Services\Creditor;
use Z77\Module\Debtor\Repositories\DebtorProfileRepository;
use Z77\Module\Debtor\Repositories\InvoiceRepository;
use Z77\Module\Debtor\Services\InvoiceConflictException;
use Z77\Module\Debtor\Services\InvoiceRefusedException;
use Z77\Module\Debtor\Services\InvoicingService;
use Z77\Module\Debtor\Repositories\DunningLevelRepository;
use Z77\Module\Debtor\Repositories\PaymentTargetRepository;
use Z77\Module\Debtor\Repositories\PaymentTermsRepository;
use Z77\Module\Debtor\Services\AccountNotConfiguredException;
use Z77\Module\Debtor\Services\DebtorAccounts;
use Z77\Module\Debtor\Services\DebtorCurrency;
use Z77\Module\Debtor\Services\DebtorMasterData;
use Z77\Module\Debtor\Services\DebtorProfileService;
use Z77\Shared\Payment\Iban;
use Z77\Module\Debtor\Services\InvalidDebtorProfileException;
use Z77\Module\Debtor\Services\InvalidMasterDataException;
use Z77\Module\Debtor\Services\MasterDataCodeChangedException;
use Z77\Module\Debtor\Ui\DebtorControllerTrait;
use Z77\Module\Debtor\Ui\DebtorLayout;
use Z77\Module\Debtor\Ui\DebtorProfileControllerTrait;
use Z77\Module\Debtor\Ui\DebtorProfileLayout;
use Z77\Module\Debtor\Ui\DocumentTextForm;
use Z77\Module\Debtor\Ui\DunningLevelControllerTrait;
use Z77\Module\Debtor\Ui\DunningLevelLayout;
use Z77\Module\Debtor\Ui\PaymentTargetControllerTrait;
use Z77\Module\Debtor\Ui\PaymentTargetLayout;
use Z77\Module\Debtor\Ui\PaymentTermsControllerTrait;
use Z77\Module\Debtor\Ui\PaymentTermsLayout;
use Z77\Module\Debtor\Validators\DebtorProfileValidator;
use Z77\Module\Debtor\Validators\DunningLevelValidator;
use Z77\Module\Debtor\Validators\PaymentTargetValidator;
use Z77\Module\Debtor\Validators\PaymentTermsValidator;
use Z77\Module\Financial\Entities\Account;
use Z77\Module\Financial\Entities\FiscalYear;
use Z77\Module\Financial\Services\AccountService;
use Z77\Module\Financial\Services\FiscalYearService;
use Z77\Module\Mandator\Entities\Mandator;
use Z77\Module\Mandator\Services\LedgerAccountCheck;
use Z77\Module\Mandator\Services\MandatorAccounts;
use Z77\Module\Mandator\Services\MandatorService;
use Z77\Module\Vat\Calculation\PriceMode;
use Z77\Module\Vat\Entities\TaxCode;
use Z77\Module\Vat\Services\VatMasterData;
use Z77\Persistence\Doctrine\Bootstrap as DoctrineBootstrap;
use Z77\Persistence\Doctrine\Console\MigrationDirectories;
use Z77\Persistence\Doctrine\Console\MigrationsApplication;
use Z77\Persistence\Resolver\DataSourceResolver;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Money\Money;

$pass = 0;
$fail = 0;

/** $detail (a json_encode() of what was compared, as many checks pass) is printed on a FAIL only. */
function check(string $label, bool $ok, mixed $detail = null): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; return; }
    $fail++;
    echo "  FAIL {$label}\n";
    if ($detail !== null && $detail !== '' && $detail !== false) {
        $text = is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        echo '       → ' . (strlen($text) > 600 ? substr($text, 0, 600) . ' …' : $text) . "\n";
    }
}

/** Runs $fn and returns the exception when it throws $class, null otherwise. */
function caught(callable $fn, string $class): ?\Throwable
{
    try { $fn(); } catch (\Throwable $e) { return $e instanceof $class ? $e : null; }
    return null;
}

function throws(callable $fn, string $class): bool
{
    return caught($fn, $class) !== null;
}

function day(string $ymd): \DateTimeImmutable
{
    return new \DateTimeImmutable($ymd);
}

function chf(string $decimal): Money
{
    return Money::fromDecimal($decimal, 'CHF');
}

// ── worker mode (section O): ONE booking print in its own process ─────────
// `--order-book-worker {base} {orderId} {version} {name}` — books the order at that version and
// prints `ok:{invoiceId}`, `conflict`, or the exception class and its reason.
if (($argv[1] ?? '') === '--order-book-worker') {
    [, , $workerBase, $workerOrder, $workerVersion, $workerName] = $argv;
    define('ABS_BASE_PATH', $workerBase);
    define('DEBUG', false);
    DI::getInstance(true)
        ->set('CacheManager', CacheManager::class, true)
        ->set('FileFinder', fn($c) => new FileFinder($c->get('CacheManager')), true)
        ->set('ConfigManager', fn($c) => new ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
        ->set('ModuleManager', fn($c) => new ModuleManager($c->get('ConfigManager')), true)
        ->set('I18n', fn($c) => new I18n($c->get('ConfigManager')), true)
        // The shared upload partial speaks through t() since ADR-056 (the bank import's form).
        ->set('Translator', fn() => new \Z77\Core\Services\Translator(), true)
        ->set('DataSourceResolver', fn() => new DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']), true)
        ->set('UnifiedEntityManager', fn($c) => new UnifiedEntityManager($c->get('DataSourceResolver')), true);
    DI::getCacheManager()->setCacheDir($workerBase . '/var/cache/' . $workerName);
    try {
        $booked = (new \Z77\Module\Order\Services\OrderService(DI::getUnifiedEntityManager(), $workerName))
            ->book([['id' => (int) $workerOrder, 'version' => (int) $workerVersion]], new \DateTimeImmutable('2026-12-15'));
        echo 'ok:' . $booked[0]->getId();
    } catch (\Z77\Module\Order\Services\OrderConflictException) {
        echo 'conflict';
    } catch (\Throwable $e) {
        echo get_class($e) . (property_exists($e, 'reason') ? ':' . $e->reason : '') . ' ' . $e->getMessage();
    }
    exit(0);
}

// ── checkpoints: `--from=BM` runs only that section on the state a full run saved there ──
// (tests/support/HarnessCheckpoint.php; a full run saves each checkpoint at its section boundary)
require __DIR__ . '/support/HarnessCheckpoint.php';
$checkpoint  = new HarnessCheckpoint('module-debtor', __FILE__, ['BM', 'FJ', 'VS', 'CN']);
$fromSection = $checkpoint->requested($argv);

// ── credentials: never in the repository ─────────────────────────────────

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
    fwrite(STDERR, "module-debtor: no database password — %USERPROFILE%\\.z77\\mariadb.txt or Z77_TEST_DB_PASSWORD.\n");
    exit(2);
}

// ── throwaway schema (deliberately NOT in our collation) and installation ─

$dbName = 'z77test_' . bin2hex(random_bytes(4));
$admin  = DriverManager::getConnection([
    'driver' => 'pdo_mysql', 'host' => $credentials['host'],
    'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$admin->executeStatement("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-module-debtor-' . getmypid();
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
register_shutdown_function(static function () use ($admin, $dbName, $rm, $base): void {
    try { $admin->executeStatement("DROP DATABASE IF EXISTS `{$dbName}`"); } catch (\Throwable) {}
    $rm($base);
});

// The REAL packages are the modules' source paths: their configs announce
// the entities, their res/migrations hold the migrations, their data/ the
// seeds. debtor needs contact (the party), mandator (the account settings
// since E2) and, for the SOFT account check, financial — which a project
// may leave out, and section H proves that too.
$packages = [
    'Vat'       => str_replace('\\', '/', realpath(__DIR__ . '/../packages/module-vat')),
    'Contact'   => str_replace('\\', '/', realpath(__DIR__ . '/../packages/module-contact')),
    'Mandator'  => str_replace('\\', '/', realpath(__DIR__ . '/../packages/module-mandator')),
    'Financial' => str_replace('\\', '/', realpath(__DIR__ . '/../packages/module-financial')),
    'Debtor'    => str_replace('\\', '/', realpath(__DIR__ . '/../packages/module-debtor')),
];
$package      = $packages['Debtor'];
$overrideRoot = $base . '/override/module/debtor';
$namespaces   = '';
foreach ($packages as $name => $path) {
    // The Debtor namespace looks in an override root FIRST — the project layout
    // a `debtorConfig.inc.php` override lands in (BOOT-CONFIG-001, section H).
    $sources     = $name === 'Debtor' ? "'{$overrideRoot}', '{$path}'" : "'{$path}'";
    $namespaces .= "'Z77\\\\Module\\\\{$name}\\\\' => ['sourcePaths' => [{$sources}]],\n";
}
// The kernel's shared namespace: the PDF partials `pdf/table` / `pdf/addressWindow` the invoice layout draws with (P3D).
$kernelShared = str_replace('\\', '/', realpath(__DIR__ . '/../packages/kernel/shared'));
$namespaces  .= "'Z77\\\\Shared\\\\' => ['sourcePaths' => ['{$kernelShared}']],\n";
$write('config/vendor/fileFinder.inc.php', "<?php return ['resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'], 'namespaces' => [\n{$namespaces}]];");
$writeModules = function (bool $withFinancial) use ($write): void {
    $modules = $withFinancial ? "'vat' => [], 'contact' => [], 'mandator' => [], 'financial' => [], 'debtor' => []" : "'vat' => [], 'contact' => [], 'mandator' => [], 'debtor' => []";
    $write('config/vendor/moduleManager.inc.php', "<?php return ['modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'debtor', 'modules' => [{$modules}]];");
};
$writeModules(true);
$write('config/systemConfig.inc.php', "<?php return ['canonicalBaseUrl' => '', 'baseCurrency' => 'CHF'];");
$write('config/i18n.inc.php', "<?php return ['defaultLanguage' => 'de', 'languages' => ['de', 'fr']];");
$write('config/client/database.inc.php', '<?php return ' . var_export([
    'host' => $credentials['host'], 'port' => null, 'name' => $dbName,
    'user' => $credentials['user'], 'password' => $credentials['password'],
], true) . ';');
// Seed the way the installer does: `*.default.json` → `data/…` with the marker stripped.
@mkdir($base . '/data/framework/contact', 0777, true);
copy($packages['Contact'] . '/data/framework/contact/address_types.default.json', $base . '/data/framework/contact/address_types.json');
@mkdir($base . '/data/framework/debtor', 0777, true);
foreach (glob($package . '/data/framework/debtor/*.default.json') as $seed) {
    copy($seed, $base . '/data/framework/debtor/' . str_replace('.default.json', '.json', basename($seed)));
}
// The tax codes an invoice line references (module-vat, file-based): the CH seed since 2018.
@mkdir($base . '/data/framework/vat', 0777, true);
foreach (['tax_codes', 'tax_rates'] as $name) {
    copy($packages['Vat'] . '/data/framework/vat/' . $name . '.default.json', $base . '/data/framework/vat/' . $name . '.json');
}

/**
 * The DI wiring Bootstrap::__construct() + pullUpServices() do, reduced to
 * what the drivers, the CLI and the master-data rules read (`I18n` — the
 * document texts are validated against the installation's languages).
 * Calling it again is the «fresh request»: a new UnifiedEntityManager, a
 * new Doctrine EntityManager, an empty Identity Map.
 */
$wireDi = static function () use ($base): UnifiedEntityManager {
    // Every rewire boots a new Doctrine connection, and closures and services of earlier checks keep
    // the old managers alive — without this the run exhausts MariaDB's max_connections (151) around
    // section T. Close the previous one (DBAL reconnects lazily if an old manager is used again, e.g. a
    // lazy collection of an entity it loaded) and collect the managers nobody holds any more — they
    // sit in cycles (UnitOfWork <-> EM), so their reopened handles close only on a cycle collection.
    gc_collect_cycles();
    static $previous = null;
    if ($previous !== null) {
        $cache = (new \ReflectionProperty($previous, 'managerCache'))->getValue($previous);
        foreach ($cache as $manager) {   // keyed by the driver name the resolver maps to ('Doctrine')
            if ($manager instanceof \Z77\Persistence\Doctrine\DoctrineEntityManager) {
                (new \ReflectionProperty($manager, 'holder'))->getValue($manager)->current()->getConnection()->close();
            }
        }
    }
    DI::getInstance(true)
        ->set('CacheManager', CacheManager::class, true)
        ->set('FileFinder', fn($c) => new FileFinder($c->get('CacheManager')), true)
        ->set('ConfigManager', fn($c) => new ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
        ->set('ModuleManager', fn($c) => new ModuleManager($c->get('ConfigManager')), true)
        ->set('I18n', fn($c) => new I18n($c->get('ConfigManager')), true)
        // The shared upload partial speaks through t() since ADR-056 (the bank import's form).
        ->set('Translator', fn() => new \Z77\Core\Services\Translator(), true)
        ->set('DataSourceResolver', fn() => new DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']), true)
        ->set('UnifiedEntityManager', fn($c) => new UnifiedEntityManager($c->get('DataSourceResolver')), true)
    ;
    DI::getCacheManager()->setCacheDir($base . '/var/cache');

    return $previous = DI::getUnifiedEntityManager();
};
$em = $wireDi();

$db = DriverManager::getConnection(['driver' => 'pdo_mysql', 'dbname' => $dbName] + [
    'host' => $credentials['host'], 'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$tables    = fn() => array_map('strtolower', $db->createSchemaManager()->listTableNames());
$tableInfo = fn(string $table) => $db->fetchAssociative('SELECT ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$dbName, $table]);
$count     = fn(string $table) => (int) $db->fetchOne("SELECT COUNT(*) FROM {$table}");

/** Runs one z77-db command in-process on a fresh application; returns [exit code, output]. */
$run = static function (array $input): array {
    $app = MigrationsApplication::create(
        DoctrineBootstrap::buildEntityManager(),
        MigrationDirectories::collect(DI::getModuleManager(), DI::getFileFinder()),
        DI::getCacheManager()->generatedPhp(),
        MigrationDirectories::missing(DI::getModuleManager(), DI::getFileFinder())
    );
    $app->setAutoExit(false);
    $out  = new BufferedOutput();
    $code = $app->run(new ArrayInput($input + ['--no-interaction' => true]), $out);

    return [$code, $out->fetch()];
};

// ── shared helpers — up front, so a section started from a checkpoint (`--from=…`) has them too ──
// (they read only the wiring above; `$withTarget` takes Müller's id by reference)

$journalCount = fn() => $count('journal_entry');
$invoiceRow   = fn(int $id) => $db->fetchAssociative('SELECT * FROM invoice WHERE id = ?', [$id]);
$lineRows     = fn(int $id) => $db->fetchAllAssociative('SELECT * FROM invoice_line WHERE invoice_id = ? ORDER BY position', [$id]);
$taxRows      = fn(int $id) => $db->fetchAllAssociative('SELECT * FROM invoice_tax WHERE invoice_id = ? ORDER BY position', [$id]);
$entryRow     = fn(string $ref) => $db->fetchAssociative("SELECT e.* FROM journal_entry e JOIN fiscal_year y ON y.id = e.fiscal_year_id WHERE CONCAT(y.code, '/', e.number) = ?", [$ref]);
$entryLines   = fn(string $ref) => $db->fetchAllAssociative("SELECT l.*, a.number AS account_number FROM journal_line l JOIN journal_entry e ON e.id = l.entry_id JOIN fiscal_year y ON y.id = e.fiscal_year_id JOIN account a ON a.id = l.account_id WHERE CONCAT(y.code, '/', e.number) = ? ORDER BY l.position", [$ref]);
$sumOf        = fn(array $rows, string $col) => array_reduce($rows, fn(Money $s, array $r) => $s->add(Money::fromDecimal((string) $r[$col], 'CHF')), chf('0.00'));
$service      = fn(UnifiedEntityManager $em) => new InvoicingService($em, 'tester');
$refusal      = fn(callable $fn): ?string => caught($fn, InvoiceRefusedException::class)?->reason;
$readInvoice  = fn(int $id): Invoice => $wireDi()->getRepository(Invoice::class)->withLines($id);
$stateOf      = fn(int $id): string => (string) $db->fetchOne('SELECT state FROM invoice WHERE id = ?', [$id]);
/** The `{id, version}` pair finalize() takes, with the version the row carries NOW (what a screen would have shown). */
$at           = fn(int $id): array => ['id' => $id, 'version' => (int) $db->fetchOne('SELECT version FROM invoice WHERE id = ?', [$id])];
/** «Journal verbuchen» of the WHOLE open Faktura-Journal (ADR-054, step 3) — what a section does that needs POSTED documents after «Fakturieren». */
$postJournal  = function () use ($wireDi): \Z77\Module\Debtor\Entities\InvoiceJournalPosting {
    $em = $wireDi();
    return (new \Z77\Module\Debtor\Services\JournalPostingService($em, 'tester'))->post($em->getRepository(Invoice::class)->journalVersions());
};
/** The archived PDFs of the year (ADR-054 decision 25) — what a rollback must leave as it was. */
$archiveFiles = fn(string $year = '2026'): array => glob($base . '/data/archive/debtor/' . $year . '/*.pdf') ?: [];
/** The QR-target draft of P3C and BM; `$mid` by reference — Müller's id is known from J on (or restored from a checkpoint). */
$withTarget = function (string $target, string $date = '2026-06-10') use (&$mid): InvoiceDraft {
    return InvoiceDraft::invoice($mid, day($date), day($date), 'CHF', [
        LineDraft::service('Beratung', '2.000', 'h', chf('150.00'), 'UN', '3400'),
    ], paymentTargetCode: $target);
};

// The screens' doubles (P3C on): the template renderer, the request/CSRF wiring, the slot renderers.
require_once __DIR__ . '/../packages/kernel/core/src/autoload/prod/php/Helper.php';
$pkgRoot = dirname($package);
$renderer = new class($package . '/res/view/templates/', $pkgRoot) {
    public function __construct(private string $dir, private string $root) {}
    public function partial(string $path, array $context = [], ?string $ns = null): string
    {
        $dir = match ($ns) {
            'Z77\\Module\\Mandator' => $this->root . '/module-mandator/res/view/templates/',
            'Z77\\Module\\Vat'      => $this->root . '/module-vat/res/view/templates/',
            'Z77\\Shared'           => $this->root . '/kernel/shared/res/view/templates/',
            default                 => $this->dir,
        };
        return (function (string $z77TplPath, array $z77TplContext) { extract($z77TplContext, EXTR_SKIP); ob_start(); require $z77TplPath; return ob_get_clean(); })->call($this, $dir . $path . '.tpl.php', $context);
    }
};
/** A fresh wiring with the request and CSRF doubles (DI::set() never replaces — once per wiring). */
$useRequest = function (array $get, ?array $post = null) use ($wireDi): UnifiedEntityManager {
    $em = $wireDi();
    $_GET = $get; $_POST = $post ?? [];
    $GLOBALS['z77TestIsPost'] = $post !== null;
    DI::getInstance()->set('Request', fn() => new class {
        public function getGetParameter(string $p): mixed { return $_GET[$p] ?? null; }
        public function isPost(): bool { return $GLOBALS['z77TestIsPost']; }
        public function getPostParameters(): array { return $_POST; }
        public function getUploadedFile(string $field): ?\Z77\Shared\ValueObjects\UploadedFile { return $GLOBALS['z77TestUpload'][$field] ?? null; }
        public function getMode(): \Z77\Core\Http\RequestMode { return !empty($GLOBALS['z77TestFetch']) ? \Z77\Core\Http\RequestMode::Fetch : \Z77\Core\Http\RequestMode::Page; }
        public function getJsonBody(): array { return $GLOBALS['z77TestJson'] ?? []; }
    }, true);
    DI::getInstance()->set('CsrfService', fn() => new class {
        public function getToken(): string { return 'tok-session'; }
        public function generateEntityToken(string $context, int $id): string { return "tok-{$context}-{$id}"; }
        public function validateEntityToken(string $token, string $context, int $id): bool { return $token === "tok-{$context}-{$id}"; }
    }, true);
    return $em;
};
$renderMain = fn($host) => implode('', array_map(fn($p) => $renderer->partial($p, $host->context), $host->layoutManager->sections['main'] ?? []));
/** The list's body: the layout config pins it (InvoiceLayout), the trait adds only the toolbar. */
$renderList = fn($host) => $renderer->partial('Backend/InvoiceController/listAction', $host->context);
$renderSlot = fn($host, string $slot) => implode('', array_map(fn($p) => $renderer->partial($p, $host->context), $host->layoutManager->sections[$slot] ?? []));
/** «Zahlungseingänge» (BankImportControllerTrait through a host double, actor «bankimport») — sections R, FJ and BI. */
$bankHost = function () {
    return new class {
        use \Z77\Module\Debtor\Ui\BankImportControllerTrait { listAction as public; uploadAction as public; detailAction as public; bookAction as public; assignAction as public; ignoreAction as public; bankMatchAction as public; bankMatchReleaseAction as public; }
        public array $context = [];
        public object $layoutManager;
        public object $messageService;
        public object $help;
        public ?string $redirectedTo = null;
        public function __construct()
        {
            $this->help = new \Z77\Core\Services\HelpService();
            $this->layoutManager = new class {
                public array $sections = [];
                public function removeSection(string $s): void { unset($this->sections[$s]); }
                public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = $path . '/' . $name; }
            };
            $this->messageService = new class {
                public array $flashes = [];
                public function pushFlashAfterRedirect(string $type, string $message): void { $this->flashes[] = [$type, $message]; }
                public function pushFlash(string $type, string $message): void { $this->flashes[] = [$type, $message, 'in-place']; }
            };
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
        private function bankImportService(): \Z77\Module\Debtor\Services\BankImportService { return new \Z77\Module\Debtor\Services\BankImportService($this->em(), 'bankimport'); }
        private function bankInvoicingService(): InvoicingService { return new InvoicingService($this->em(), 'bankimport'); }
        private function bankEntryLinks(): \Z77\Module\Debtor\Services\BankEntryLinkService { return new \Z77\Module\Debtor\Services\BankEntryLinkService($this->em(), 'bankimport'); }
        protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
        protected function json(array $data, int $status = 200): \Z77\Core\Http\Response\JsonResponse { return new \Z77\Core\Http\Response\JsonResponse($data, $status); }
        // The kernel's TemplateRenderer needs the file finder — the harness renders with its own double.
        private function bankRenderPartial(string $name, array $context): string { return $GLOBALS['renderer']->partial('Backend/BankImportController/' . $name, $context); }
    };
};
/** The camt.054 message imported last. */
$newestBankMessage = fn(): \Z77\Module\Debtor\Entities\BankMessage => $wireDi()->getRepository(\Z77\Module\Debtor\Entities\BankMessage::class)->find((int) $db->fetchOne('SELECT MAX(id) FROM bank_message'));

// `--from=<SECTION>`: the fresh schema and installation take the saved state, the saved variables
// return, and the run jumps to the section (its label below) — the sections before it are skipped.
if ($fromSection !== null) {
    echo "Checkpoint run: only section {$fromSection}\n";
    extract($checkpoint->restore($fromSection, $db, $base));
    switch ($fromSection) {
        case 'BM': goto section_BM;
        case 'FJ': goto section_FJ;
        case 'VS': goto section_VS;
        case 'CN': goto section_CN;
    }
}


// ── A. the migration ─────────────────────────────────────────────────────

echo "A. Migration (z77-db migrate on an empty database)\n";
$config = DI::getModuleManager()->getModuleConfig('debtor');
check('A0 the module config announces exactly the TWELVE Doctrine entities (profile, the document and its lines and taxes, the payment and its allocations, the bank message and its transactions, the dunning run and its notices, the Faktura-Journal\x27s revision archive and posting protocol — ADR-054) — the three master-data types are file-based',
    $config?->get('doctrineEntities') === [DebtorProfile::class, Invoice::class, InvoiceLine::class, InvoiceTax::class, \Z77\Module\Debtor\Entities\Payment::class, \Z77\Module\Debtor\Entities\PaymentAllocation::class, \Z77\Module\Debtor\Entities\BankMessage::class, \Z77\Module\Debtor\Entities\BankTransaction::class, \Z77\Module\Debtor\Entities\DunningRun::class, \Z77\Module\Debtor\Entities\DunningNotice::class, \Z77\Module\Debtor\Entities\InvoiceRevision::class, \Z77\Module\Debtor\Entities\InvoiceJournalPosting::class]);
$dirs = MigrationDirectories::collect(DI::getModuleManager(), DI::getFileFinder());
check('A1 the module\'s res/migrations is collected under Z77\\Module\\Debtor\\Migrations', ($dirs['Z77\\Module\\Debtor\\Migrations'] ?? '') === $package . '/res/migrations');
check('A2 the database is empty', $tables() === []);
[$code, $out] = $run(['command' => 'migrate']);
check('A3 migrate exits 0' . ($code !== 0 ? " — got {$code}: " . trim($out) : ''), $code === 0);
$executed = $db->fetchFirstColumn('SELECT version FROM schema_migration');
check('A4 … both debtor migrations ran in ONE run across the modules (timestamp order; the newest is the mandator\'s)',
    str_contains($out, 'Migrating up to Z77\\Module\\')
    && in_array('Z77\\Module\\Debtor\\Migrations\\Version20260922173918', $executed, true) && in_array('Z77\\Module\\Debtor\\Migrations\\Version20260923043935', $executed, true)
    && in_array('Z77\\Module\\Debtor\\Migrations\\Version20261006100000', $executed, true) && in_array('Z77\\Module\\Debtor\\Migrations\\Version20261010100000', $executed, true)
    && in_array('Z77\\Module\\Debtor\\Migrations\\Version20261010170000', $executed, true) && in_array('Z77\\Module\\Debtor\\Migrations\\Version20261010170001', $executed, true)
    && !in_array('Z77\\Module\\Debtor\\Migrations\\Version20261010140000', $executed, true) && !in_array('Z77\\Module\\Debtor\\Migrations\\Version20261010170100', $executed, true));
check('A5 debtor_profile, invoice, invoice_line and invoice_tax exist next to contact\'s, mandator\'s and financial\'s tables',
    array_diff(['debtor_profile', 'invoice', 'invoice_line', 'invoice_tax', 'mandator'], $tables()) === []);
$rangeOf = fn(string $name) => $db->fetchOne('SELECT last_number FROM number_range WHERE name = ?', [$name]);
check('A5b the ranges invoice and credit-note exist at 0, customer at 999 (the first customer number is 1000, owner 2026-10-06) — created by the migrations ahead of the first draw (DOCTRINE-NR-003), nothing consumed',
    (string) $rangeOf('invoice') === '0' && (string) $rangeOf('credit-note') === '0' && (string) $rangeOf('customer') === '999');
check('A5b2 no month range document.YYMM at install — each month\'s range is created with its first BOOKED document (owner 2026-10-10, InvoicingService::finalize())',
    (int) $db->fetchOne("SELECT COUNT(*) FROM number_range WHERE name LIKE 'document.%'") === 0);
$invoiceUniques = $db->fetchAllKeyValue('SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND NON_UNIQUE = 0 GROUP BY INDEX_NAME', [$dbName, 'invoice']);
check('A5b3 the document number is unique ACROSS kinds (uniq_invoice_number on number — one series, owner 2026-10-10); the former per-kind index stays until the contract step',
    ($invoiceUniques['uniq_invoice_number'] ?? '') === 'number' && ($invoiceUniques['uniq_invoice_kind_number'] ?? '') === 'kind,number');
check('A5b4 a draft has no number (owner 2026-10-10, Version20261010170000): invoice.number is NULLABLE — the unique indexes admit any number of NULLs; «Fakturiert» never reaches a database (its migration pair removed 2026-10-13): no delivered_* column',
    $db->fetchOne('SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$dbName, 'invoice', 'number']) === 'YES'
    && (int) $db->fetchOne("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME LIKE 'delivered%'", [$dbName, 'invoice']) === 0);
$invoiceFks = $db->fetchFirstColumn('SELECT DISTINCT REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY 1', [$dbName, 'invoice']);
check('A5c invoice references contact (the party), itself (credit note → invoice; since 2026-10-23 also the successor of a replaced document) and the journal posting protocol (ADR-054) — no address, no terms, no tax code (they are snapshots / by code)', $invoiceFks === ['contact', 'invoice', 'invoice_journal_posting'], $invoiceFks);
$addrColumns = $db->fetchFirstColumn('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME LIKE ? ORDER BY ORDINAL_POSITION', [$dbName, 'invoice', 'addr\_%']);
check('A5d the address snapshot is thirteen flat addr_* columns (the ten printed fields + e-mail and phone, 2026-10-22, + the Briefanrede, 2026-11-13) (the embeddable, contact.md «snapshot shape»)', count($addrColumns) === 13 && in_array('addr_letter_salutation', $addrColumns, true) && in_array('addr_email', $addrColumns, true) && in_array('addr_phone', $addrColumns, true) && in_array('addr_zip', $addrColumns, true) && in_array('addr_country', $addrColumns, true));
foreach (['invoice', 'invoice_line', 'invoice_tax'] as $t) {
    $i = $tableInfo($t);
    check("A5e {$t} is utf8mb4_unicode_ci and InnoDB", ($i['TABLE_COLLATION'] ?? '') === 'utf8mb4_unicode_ci' && ($i['ENGINE'] ?? '') === 'InnoDB');
}
$info = $tableInfo('debtor_profile');
check('A6 debtor_profile is utf8mb4_unicode_ci and InnoDB although the database default is general_ci',
    ($info['TABLE_COLLATION'] ?? '') === 'utf8mb4_unicode_ci' && ($info['ENGINE'] ?? '') === 'InnoDB');
$columns = $db->fetchAllKeyValue('SELECT COLUMN_NAME, COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLLATION_NAME IS NOT NULL', [$dbName, 'debtor_profile']);
check('A7 … and so is every string column of it', $columns !== [] && count(array_unique($columns)) === 1 && reset($columns) === 'utf8mb4_unicode_ci');
$fks = $db->fetchFirstColumn('SELECT REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY 1', [$dbName, 'debtor_profile']);
check('A8 debtor_profile\'s only foreign key goes to contact — none to the file-based master data (ADR-043/19)', $fks === ['contact']);
$indexes = $db->fetchFirstColumn('SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY 1', [$dbName, 'debtor_profile']);
check('A9 the unique contact index, the unique customer-number index and the payment-terms index carry our names',
    in_array('uniq_debtor_profile_contact', $indexes, true) && in_array('uniq_debtor_profile_number', $indexes, true) && in_array('idx_debtor_profile_terms', $indexes, true));
[$code, $out] = $run(['command' => 'migrate']);
check('A10 a second migrate is a no-op', $code === 0 && str_contains($out, 'Already at the latest version'));
[$code, $out] = $run(['command' => 'diff', '--namespace' => 'Z77\\Module\\Debtor\\Migrations']);
check('A11 diff after migrate reports NO change — mapping and migration agree (embedded address and payment part, money and decimal columns included)' . (str_contains($out, 'No changes detected') ? '' : ' — ' . trim($out)), $code !== 0 && str_contains($out, 'No changes detected') && count(glob($package . '/res/migrations/Version*.php')) === 20);   // + 2026-11-20 invoice / payment write_count (DOCTRINE-VERSION-001)
check('A12 every migration is expand-only (no DROP outside down()); the «Fakturiert» pair (ADD / DROP delivered_*, 2026-10-10) is gone — it never left the development database (owner 2026-10-13)', array_reduce(glob($package . '/res/migrations/Version*.php'), function ($ok, $f) {
    $s  = file_get_contents($f);
    $up = substr($s, 0, strpos($s, 'function down'));
    return $ok && substr_count($up, 'DROP') === 0;
}, true) && !is_file($package . '/res/migrations/Version20261010140000.php') && !is_file($package . '/res/migrations/Version20261010170100.php'));
$upOf = fn(string $version) => (static fn(string $s) => substr($s, strpos($s, 'function up'), strpos($s, 'function down') - strpos($s, 'function up')))(file_get_contents($package . '/res/migrations/' . $version . '.php'));
check('A12b the number at the booking print is TWO files (review 2026-10-13, A6): Version20261010170000 the schema step alone (ALTER, no UPDATE — DDL commits implicitly in MariaDB), Version20261010170001 the data step alone (UPDATE, no ALTER — atomic)',
    str_contains($upOf('Version20261010170000'), 'ALTER TABLE invoice CHANGE number') && !str_contains($upOf('Version20261010170000'), 'UPDATE')
    && str_contains($upOf('Version20261010170001'), "UPDATE invoice SET number = NULL") && !str_contains($upOf('Version20261010170001'), 'ALTER'));
$priceModeColumn = $db->fetchAssociative('SELECT COLUMN_DEFAULT, IS_NULLABLE, CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$dbName, 'debtor_profile', 'price_mode']);
check('A12c the debtor carries the price mode (owner 2026-10-18, Version20261018130000, schema only): debtor_profile.price_mode VARCHAR(5) NOT NULL DEFAULT \'net\' — every existing profile reads net, a row of an older release too',
    $priceModeColumn !== false && trim((string) $priceModeColumn['COLUMN_DEFAULT'], "'") === 'net' && $priceModeColumn['IS_NULLABLE'] === 'NO' && (int) $priceModeColumn['CHARACTER_MAXIMUM_LENGTH'] === 5
    && !str_contains($upOf('Version20261018130000'), 'UPDATE'));
$labelColumn = fn(string $table, string $column) => $db->fetchAssociative('SELECT IS_NULLABLE, CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$dbName, $table, $column]);
check('A12d the «Betreffname» (owner 2026-10-21, Version20261021100000, schema only): invoice.subject_label and debtor_profile.default_subject_label VARCHAR(80) NULL — no label = every document prints as before',
    $labelColumn('invoice', 'subject_label') === ['IS_NULLABLE' => 'YES', 'CHARACTER_MAXIMUM_LENGTH' => 80]
    && $labelColumn('debtor_profile', 'default_subject_label') === ['IS_NULLABLE' => 'YES', 'CHARACTER_MAXIMUM_LENGTH' => 80]
    && !str_contains($upOf('Version20261021100000'), 'UPDATE') && str_contains(substr(file_get_contents($package . '/res/migrations/Version20261021100000.php'), strpos(file_get_contents($package . '/res/migrations/Version20261021100000.php'), 'function down')), 'DROP subject_label'));
check('A12e the no-VAT note (owner 2026-10-22, Version20261022100000, schema only): invoice.vat_note VARCHAR(255) NULL — NULL = nothing printed, every existing document prints as before; down() drops it',
    $labelColumn('invoice', 'vat_note') === ['IS_NULLABLE' => 'YES', 'CHARACTER_MAXIMUM_LENGTH' => 255]
    && !str_contains($upOf('Version20261022100000'), 'UPDATE') && str_contains(substr(file_get_contents($package . '/res/migrations/Version20261022100000.php'), strpos(file_get_contents($package . '/res/migrations/Version20261022100000.php'), 'function down')), 'DROP vat_note'));
check('A12f the line code (owner 2026-10-22, Version20261022120000, schema only): invoice_line.code VARCHAR(16) NULL — NULL = no code, every existing document prints as before; down() drops it',
    $labelColumn('invoice_line', 'code') === ['IS_NULLABLE' => 'YES', 'CHARACTER_MAXIMUM_LENGTH' => 16]
    && !str_contains($upOf('Version20261022120000'), 'UPDATE') && str_contains(substr(file_get_contents($package . '/res/migrations/Version20261022120000.php'), strpos(file_get_contents($package . '/res/migrations/Version20261022120000.php'), 'function down')), 'DROP code'));
$snapColumn = fn(string $column) => $db->fetchAssociative('SELECT IS_NULLABLE, CHARACTER_MAXIMUM_LENGTH, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$dbName, 'invoice', $column]);
check('A12g the snapshot\'s e-mail and phone (owner 2026-10-22, Version20261022160000, schema only): invoice.addr_email VARCHAR(190) / addr_phone VARCHAR(40) NOT NULL DEFAULT \'\' — every existing document reads «none»; down() drops them',
    ($snapColumn('addr_email')['IS_NULLABLE'] ?? '') === 'NO' && (int) ($snapColumn('addr_email')['CHARACTER_MAXIMUM_LENGTH'] ?? 0) === 190
    && ($snapColumn('addr_phone')['IS_NULLABLE'] ?? '') === 'NO' && (int) ($snapColumn('addr_phone')['CHARACTER_MAXIMUM_LENGTH'] ?? 0) === 40
    && in_array($snapColumn('addr_email')['COLUMN_DEFAULT'] ?? null, ["''", ''], true)
    && !str_contains($upOf('Version20261022160000'), 'UPDATE') && str_contains(substr(file_get_contents($package . '/res/migrations/Version20261022160000.php'), strpos(file_get_contents($package . '/res/migrations/Version20261022160000.php'), 'function down')), 'DROP addr_email'));

$fjColumns = $db->fetchAllAssociativeIndexed("SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'invoice' AND COLUMN_NAME IN ('revision', 'issued_by', 'issued_at', 'posted_by', 'posted_at', 'journal_posting_id', 'replaced_by_id', 'voided_by', 'voided_at', 'void_reason', 'reissue_needed', 'document_stamp')", [$dbName]);
$fjFks = $db->fetchAllKeyValue("SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME), REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL AND (TABLE_NAME IN ('invoice_revision', 'invoice_journal_posting') OR COLUMN_NAME IN ('journal_posting_id', 'replaced_by_id', 'suggested_invoice_id'))", [$dbName]);
$fjRevUnique = $db->fetchOne("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'invoice_revision' AND INDEX_NAME = 'uniq_invoice_revision' AND NON_UNIQUE = 0", [$dbName]);
$fjStampUnique = $db->fetchOne("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'invoice_revision' AND INDEX_NAME = 'uniq_invoice_revision_stamp' AND NON_UNIQUE = 0", [$dbName]);
$fjRevColumns = $db->fetchFirstColumn("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'invoice_revision' ORDER BY COLUMN_NAME", [$dbName]);
check('A12h the Faktura-Journal schema (ADR-054, Version20261023150000, schema only — step 1 of the build plan): invoice gets revision INT NOT NULL DEFAULT 1 and eleven NULLABLE columns (issued / posted / journal posting / successor / void who-when-why / reissue blocker / the version\'s stamp); tables invoice_journal_posting and invoice_revision (one row per issued version: its stamp, unique, and the REFERENCE to its archived PDF file — no blob, owner decisions 2026-10-23; unique per invoice and revision) in utf8mb4_unicode_ci / InnoDB; bank_transaction.suggested_invoice_id → invoice; no UPDATE in up() (every row keeps its state, revision 1 by default)',
    count($fjColumns) === 12 && ($fjColumns['revision']['IS_NULLABLE'] ?? '') === 'NO' && trim((string) ($fjColumns['revision']['COLUMN_DEFAULT'] ?? ''), "'") === '1'
    && array_filter($fjColumns, fn(array $c, string $n) => $n !== 'revision' && $c['IS_NULLABLE'] !== 'YES', ARRAY_FILTER_USE_BOTH) === []
    && $fjFks == ['invoice.journal_posting_id' => 'invoice_journal_posting', 'invoice.replaced_by_id' => 'invoice', 'invoice_revision.invoice_id' => 'invoice', 'bank_transaction.suggested_invoice_id' => 'invoice']   // == : the keys in any order
    && $fjRevUnique === 'invoice_id,revision' && $fjStampUnique === 'document_stamp'
    && $fjRevColumns === ['created_at', 'created_by', 'document_stamp', 'file_name', 'file_path', 'file_sha256', 'id', 'invoice_id', 'reason', 'revision']
    && array_reduce(['invoice_revision', 'invoice_journal_posting'], fn(bool $ok, string $t) => $ok && ($tableInfo($t)['TABLE_COLLATION'] ?? '') === 'utf8mb4_unicode_ci' && ($tableInfo($t)['ENGINE'] ?? '') === 'InnoDB', true)
    && !str_contains($upOf('Version20261023150000'), 'UPDATE') && (int) $db->fetchOne("SELECT COUNT(*) FROM invoice WHERE state NOT IN ('invoicing', 'final')") === 0,
    json_encode([$fjFks, $fjRevUnique, $fjStampUnique, $fjRevColumns, $fjColumns]));
// ADR-061 C3a (Version20261117153000): down BY NAME first — a newer migration of another module may follow it, so
// `prev` from the top would not hit debtor's; then `prev` runs exactly its down(). A message and a transaction written
// while the columns are gone stand for the rows imported before 2026-11-17: up() leaves them NULL (no backfill).
$c3Cols = static fn(): array => $db->fetchAllKeyValue("SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME), IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND ((TABLE_NAME = 'bank_transaction' AND COLUMN_NAME = 'entry_ref') OR (TABLE_NAME = 'bank_message' AND COLUMN_NAME IN ('file_sha256', 'archive_path'))) ORDER BY 1", [$dbName]);
$c3Index = static fn(): string => (string) $db->fetchOne("SELECT GROUP_CONCAT(COLUMN_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'bank_transaction' AND INDEX_NAME = 'idx_bank_transaction_entry_ref'", [$dbName]);
$c3Up    = $c3Cols();
[$c3CodeTo, $c3OutTo]     = $run(['command' => 'migrate', 'version' => 'Z77\\Module\\Debtor\\Migrations\\Version20261117153000']);
[$c3CodeDown, $c3OutDown] = $run(['command' => 'migrate', 'version' => 'prev']);
$c3Down      = $c3Cols();
$c3IndexDown = $c3Index();
$db->insert('bank_message', ['message_id' => 'MSG-OLD', 'created_on' => '2026-11-01 06:00:00', 'iban' => 'CH0000000000000000000', 'payment_target_code' => 'qr', 'file_name' => 'alt.xml', 'imported_by' => 'harness', 'imported_at' => '2026-11-01 07:00:00']);
$c3OldMsg = (int) $db->lastInsertId();
$db->insert('bank_transaction', ['message_id' => $c3OldMsg, 'position' => 1, 'tx_ref' => 'OLD1', 'value_date' => '2026-11-01', 'amount' => '1.00', 'currency' => 'CHF', 'reference_type' => '', 'reference' => '', 'remittance' => '', 'debtor_name' => '', 'debtor_city' => '', 'state' => 'ignored', 'remainder' => '0.00']);
[$c3CodeUp, $c3OutUp] = $run(['command' => 'migrate']);
$c3Old = $db->fetchAssociative('SELECT m.file_sha256, m.archive_path, t.entry_ref FROM bank_message m JOIN bank_transaction t ON t.message_id = m.id WHERE m.id = ?', [$c3OldMsg]);
$db->executeStatement('DELETE FROM bank_transaction WHERE message_id = ?', [$c3OldMsg]);
$db->executeStatement('DELETE FROM bank_message WHERE id = ?', [$c3OldMsg]);
[$c3CodeDiff, $c3OutDiff] = $run(['command' => 'diff', '--namespace' => 'Z77\\Module\\Debtor\\Migrations']);
check('A12i ADR-061 C3a (Version20261117153000, schema only): bank_transaction.entry_ref VARCHAR(35) NULL with idx_bank_transaction_entry_ref, bank_message.file_sha256 / archive_path NULL; down() removes the three columns and the index, up() brings them back; a row written before stays NULL (no backfill — no file was kept); diff «No changes» afterwards',
    $c3Up === ['bank_message.archive_path' => 'YES', 'bank_message.file_sha256' => 'YES', 'bank_transaction.entry_ref' => 'YES']
    && $c3CodeTo === 0 && $c3CodeDown === 0 && $c3Down === [] && $c3IndexDown === ''
    && $c3CodeUp === 0 && $c3Cols() === $c3Up && $c3Index() === 'entry_ref'
    && $c3Old === ['file_sha256' => null, 'archive_path' => null, 'entry_ref' => null]
    && !str_contains($upOf('Version20261117153000'), 'UPDATE') && str_contains($c3OutDiff, 'No changes detected'),
    trim($c3OutTo . $c3OutDown . $c3OutUp . $c3OutDiff) . json_encode([$c3Up, $c3Down, $c3Old]));

// ── B. the seeds ─────────────────────────────────────────────────────────

echo "B. Seeded file master data (payment terms, dunning levels)\n";
$em    = $wireDi();
$terms = $em->getRepository(PaymentTerms::class);
$levels = $em->getRepository(DunningLevel::class);
$targets = $em->getRepository(PaymentTarget::class);
check('B1 convention repositories resolve on the File driver', $terms instanceof PaymentTermsRepository && $levels instanceof DunningLevelRepository && $targets instanceof PaymentTargetRepository);
check('B2 two seeded terms rows, in file order: net-30, disc-2-10', array_map(fn(PaymentTerms $t) => $t->getCode(), $terms->allInOrder()) === ['net-30', 'disc-2-10']);
check('B3 every seeded terms row is active and passes its validator', array_reduce($terms->allInOrder(), fn($ok, PaymentTerms $t) => $ok && $t->isActive() && (new PaymentTermsValidator($t, $terms))->isValid(), true));
check('B3b the seed marks «30 Tage netto» as the default for new debtors (owner 2026-10-12) — exactly one row',
    $terms->defaultForNewDebtor()?->getCode() === 'net-30'
    && array_map(fn(PaymentTerms $t) => $t->isDefault(), $terms->allInOrder()) === [true, false]);
$net30 = $terms->findByCode('net-30');
$disc  = $terms->findByCode('disc-2-10');
check('B4 net-30: 30 days, no discount tier', $net30?->getDueDays() === 30 && $net30->getDiscounts() === []);
check('B4b the seeded German labels keep their umlauts (UTF-8 without BOM, DATA-JSON-001)',
    $levels->findByCode('reminder')?->getLabel() === 'Zahlungserinnerung' && $terms->findByCode('disc-2-10')?->getLabel() === '10 Tage 2 %, 30 Tage netto');
check('B5 disc-2-10: 30 days with one tier «10 Tage 2 %» — percent in hundredths', $disc?->getDueDays() === 30 && $disc->getDiscounts() === [['days' => 10, 'percent' => 200]]);
check('B6 … formatted back it reads 2.00', PaymentTerms::formatPercent($disc->getDiscounts()[0]['percent']) === '2.00');
check('B7 the seeds ship WITHOUT a document text — an installation in any language starts with valid rows (owner, 2026-09-22)',
    $disc->getDocumentText() === [] && $net30->getDocumentText() === []
    && !str_contains(file_get_contents($package . '/data/framework/debtor/payment_terms.default.json'), 'document_text'));
check('B8 three seeded dunning levels, ascending by level: reminder, dunning-1, dunning-2',
    array_map(fn(DunningLevel $l) => $l->getCode(), $levels->allInOrder()) === ['reminder', 'dunning-1', 'dunning-2']);
check('B9 every seeded level is active and passes its validator', array_reduce($levels->allInOrder(), fn($ok, DunningLevel $l) => $ok && $l->isActive() && (new DunningLevelValidator($l, $levels))->isValid(), true));
check('B10 the ladder is 1/2/3 with growing distance from the due date', array_map(fn(DunningLevel $l) => [$l->getLevel(), $l->getDaysAfterDue()], $levels->allInOrder()) === [[1, 10], [2, 30], [3, 50]]);
check('B10b every seeded level is due no earlier than 10 days after the invoice\'s last notice (owner 2026-10-13), and a row stored before the field existed reads the same default',
    array_map(fn(DunningLevel $l) => $l->getDaysAfterPrevious(), $levels->allInOrder()) === [10, 10, 10]
    && (new DunningLevel(['code' => 'old-row', 'level' => 1, 'days_after_due' => 5]))->getDaysAfterPrevious() === DunningLevel::DEFAULT_DAYS_AFTER_PREVIOUS
    && DunningLevel::DEFAULT_DAYS_AFTER_PREVIOUS === 10);
check('B11 the reminder is free, the two Mahnungen cost 20.00 and 40.00 (minor units in the file)',
    array_map(fn(DunningLevel $l) => $l->fee('CHF')->toDecimal(), $levels->allInOrder()) === ['0.00', '20.00', '40.00']);
check('B12 the dunning seeds carry no text either — the office writes its own wording',
    array_reduce($levels->allInOrder(), fn($ok, DunningLevel $l) => $ok && $l->getDocumentText() === [], true)
    && !str_contains(file_get_contents($package . '/data/framework/debtor/dunning_levels.default.json'), 'document_text'));
check('B13 payment targets are NOT seeded — an IBAN cannot be guessed', $targets->allInOrder() === [] && !is_file($base . '/data/framework/debtor/payment_targets.json'));
$b13Check = new \Z77\Module\Debtor\ProjectHealth\PaymentTargetCheck();
$b13Cfg   = file_get_contents($package . '/src/App/Config/debtorConfig.inc.php');
check('B13b setup step 5 «Zahlungsziel mit IBAN erfassen»: id debtor.payment-target, slot 50, setup / todo, target Zahlungsziele (a page of the module own navigation seed), registered under `projectChecks`; open while no target exists',
    $b13Check->id() === 'debtor.payment-target' && $b13Check->order() === 50 && $b13Check->category() === \Z77\Shared\ProjectHealth\CheckCategory::Setup
    && $b13Check->severity() === \Z77\Shared\Dashboard\Severity::Todo && $b13Check->target() === ['backend', 'finance', 'payment-target', 'list']
    && $b13Check->label() === 'Zahlungsziel mit IBAN erfassen'
    && str_contains(file_get_contents($package . '/data/framework/routing/navigation.d/module-debtor.json'), '"controller": "payment-target"')
    && str_contains($b13Cfg, "'projectChecks' => [\Z77\Module\Debtor\ProjectHealth\PaymentTargetCheck::class]")
    && $b13Check->isOpen() === true);
check('B14 no seed file carries a BOM', array_reduce(glob($package . '/data/framework/debtor/*.json'), fn($ok, $f) => $ok && !str_starts_with(file_get_contents($f), "\xEF\xBB\xBF"), true));
check('B15 there is no delete on the file master data — deactivate only (ADR-043/19)',
    !method_exists(DebtorMasterData::class, 'removeTerms') && !method_exists(DebtorMasterData::class, 'removeTarget') && !method_exists(DebtorMasterData::class, 'removeLevel')
    && !method_exists(DebtorMasterData::class, 'delete'));


// ── C. payment terms: rules of the row ───────────────────────────────────

echo "C. Payment terms (tiers, texts, code)\n";
$masterData = new DebtorMasterData($em);
$invalid = fn(callable $fn): ?PaymentTermsValidator => ($e = caught($fn, InvalidMasterDataException::class)) instanceof InvalidMasterDataException ? $e->validator : null;

$v = $invalid(fn() => $masterData->saveTerms(new PaymentTerms(['code' => 'NET-30', 'label' => 'Doppelt', 'due_days' => 30])));
check('C1 a duplicate code is refused (the setter lower-cases, so NET-30 is net-30)', $v?->hasFieldError('code') === true);
$v = $invalid(fn() => $masterData->saveTerms(new PaymentTerms(['code' => '1st', 'label' => 'x', 'due_days' => 10])));
check('C2 a code starting with a digit is refused', $v?->hasFieldError('code') === true);
$v = $invalid(fn() => $masterData->saveTerms(new PaymentTerms(['code' => 'ok-code', 'label' => '', 'due_days' => 10])));
check('C3 an empty label is refused', $v?->hasFieldError('label') === true);
$v = $invalid(fn() => $masterData->saveTerms(new PaymentTerms(['code' => 'ok-code', 'label' => 'x', 'due_days' => 400])));
check('C4 a due-day count beyond a year is refused', $v?->hasFieldError('due_days') === true);

$threeTiers = new PaymentTerms(['code' => 'three', 'label' => 'Drei Stufen', 'due_days' => 30,
    'discounts' => [['days' => 5, 'percent' => 300], ['days' => 10, 'percent' => 200], ['days' => 20, 'percent' => 100]]]);
$v = $invalid(fn() => $masterData->saveTerms($threeTiers));
check('C5 a third discount tier is refused (MAX_TIERS = 2)', $v?->hasFieldError('discounts') === true);

$late = new PaymentTerms(['code' => 'late', 'label' => 'Skonto nach Verfall', 'due_days' => 30, 'discounts' => [['days' => 40, 'percent' => 200]]]);
$v = $invalid(fn() => $masterData->saveTerms($late));
check('C6 a tier after the due date is refused — it could never be taken', $v?->hasFieldError('discounts') === true);
$instant = new PaymentTerms(['code' => 'instant', 'label' => 'Zahlbar sofort mit Skonto', 'due_days' => 0, 'discounts' => [['days' => 10, 'percent' => 200]]]);
$v = $invalid(fn() => $masterData->saveTerms($instant));
check('C6b «zahlbar sofort» (0 Tage) with a tier is refused too — every tier lies after a due date of 0 (review 2026-09-22)', $v?->hasFieldError('discounts') === true);

$rising = new PaymentTerms(['code' => 'rising', 'label' => 'Steigend', 'due_days' => 30, 'discounts' => [['days' => 10, 'percent' => 100], ['days' => 20, 'percent' => 200]]]);
$v = $invalid(fn() => $masterData->saveTerms($rising));
check('C7 a LATER tier giving MORE percent is refused — the earlier one would never be chosen', $v?->hasFieldError('discounts') === true);

$empty = new PaymentTerms(['code' => 'empty-row', 'label' => 'Leere Zeile', 'due_days' => 30, 'discounts' => [['days' => 0, 'percent' => 0], ['days' => 10, 'percent' => 200]]]);
check('C8a an EMPTY tier row (no days, no percent) is dropped by the setter — a blank form row is no tier', $empty->getDiscounts() === [['days' => 10, 'percent' => 200]]);
$zero = new PaymentTerms(['code' => 'zero-pc', 'label' => 'Null Prozent', 'due_days' => 30, 'discounts' => [['days' => 10, 'percent' => 0]]]);
$v = $invalid(fn() => $masterData->saveTerms($zero));
check('C8b a tier with days but 0 % is REFUSED, not silently dropped', $v?->hasFieldError('discounts') === true);

$twoTiers = new PaymentTerms(['code' => 'two', 'label' => '10 Tage 3 %, 20 Tage 2 %, 30 Tage netto', 'due_days' => 30,
    'discounts' => [['days' => 20, 'percent' => 200], ['days' => 10, 'percent' => 300]],
    'document_text' => ['de' => 'Skonto gestaffelt.', 'fr' => 'Escompte échelonné.']]);
$masterData->saveTerms($twoTiers);
check('C9 two tiers save and come back ASCENDING by days, whatever order they were given in',
    $twoTiers->getId() !== null && $twoTiers->getDiscounts() === [['days' => 10, 'percent' => 300], ['days' => 20, 'percent' => 200]]);
$em2 = $wireDi();
$reread = $em2->getRepository(PaymentTerms::class)->findByCode('two');
check('C10 … and survive a fresh read of the collection file, texts and all',
    $reread?->getDiscounts() === [['days' => 10, 'percent' => 300], ['days' => 20, 'percent' => 200]]
    && $reread->getDocumentText() === ['de' => 'Skonto gestaffelt.', 'fr' => 'Escompte échelonné.']);
check('C11 percentToHundredths: 2 → 200, 2.5 → 250, 0.25 → 25', PaymentTerms::percentToHundredths('2') === 200 && PaymentTerms::percentToHundredths('2.5') === 250 && PaymentTerms::percentToHundredths('0.25') === 25);
check('C12 percentToHundredths refuses a third decimal', throws(fn() => PaymentTerms::percentToHundredths('2.555'), \InvalidArgumentException::class));

$em3        = $wireDi();
$masterData = new DebtorMasterData($em3);
$invalid    = fn(callable $fn): ?PaymentTermsValidator => ($e = caught($fn, InvalidMasterDataException::class)) instanceof InvalidMasterDataException ? $e->validator : null;
$frOnly = new PaymentTerms(['code' => 'fr-only', 'label' => 'Nur Französisch', 'due_days' => 30, 'document_text' => ['fr' => 'Payable à 30 jours.']]);
$v = $invalid(fn() => $masterData->saveTerms($frOnly));
check('C13 a text only in fr is refused — the default language is the fallback every other one needs', $v?->hasFieldError('document_text') === true);
$itText = new PaymentTerms(['code' => 'it-text', 'label' => 'Italienisch', 'due_days' => 30, 'document_text' => ['de' => 'Deutsch.', 'it' => 'Italiano.']]);
$v = $invalid(fn() => $masterData->saveTerms($itText));
check('C14 a text in a language the installation does not serve is refused (i18n.md whitelist)', $v?->hasFieldError('document_text') === true);
$noText = new PaymentTerms(['code' => 'no-text', 'label' => 'Ohne Belegtext', 'due_days' => 30]);
$masterData->saveTerms($noText);
check('C15 no text at all stays allowed — not every row needs a sentence on the document', $noText->getId() !== null);
check('C16 the entity drops an empty text instead of storing it', (new PaymentTerms(['document_text' => ['de' => '  ', 'fr' => 'x']]))->getDocumentText() === ['fr' => 'x']);

$stored = $em3->getRepository(PaymentTerms::class)->findByCode('two');
$stored->setCode('renamed');
$e = caught(fn() => $masterData->saveTerms($stored), MasterDataCodeChangedException::class);
check('C17 the code of an existing row is immutable — the write service refuses it', $e instanceof MasterDataCodeChangedException && $e->storedCode === 'two' && $e->submittedCode === 'renamed');

// The default marker (owner 2026-10-12): one row, moved by marking another, never on an inactive row.
$emC        = $wireDi();
$cTerms     = $emC->getRepository(PaymentTerms::class);
$cData      = new DebtorMasterData($emC);
$cTwo       = $cTerms->findByCode('two');
$cTwo->setDefault(true);
$cUnmarked  = $cData->saveTerms($cTwo);
$cFresh     = $wireDi()->getRepository(PaymentTerms::class);
check('C18 marking another row MOVES the default: the previous one (net-30) loses it in the same flush and is returned for the screen; exactly one row marked',
    array_map(fn(PaymentTerms $t) => $t->getCode(), $cUnmarked) === ['net-30']
    && $cFresh->defaultForNewDebtor()?->getCode() === 'two'
    && count(array_filter($cFresh->allInOrder(), fn(PaymentTerms $t) => $t->isDefault())) === 1);
$cData->setTermsActive($cTwo, false);
check('C19 an INACTIVE default is no default — defaultForNewDebtor() answers null (the caller keeps «choose the terms»), the marker stays on the row',
    $wireDi()->getRepository(PaymentTerms::class)->defaultForNewDebtor() === null && $wireDi()->getRepository(PaymentTerms::class)->findByCode('two')?->isDefault() === true);
$v = $invalid(fn() => (new DebtorMasterData($wireDi()))->saveTerms($wireDi()->getRepository(PaymentTerms::class)->findByCode('two')));
check('C20 saving an inactive row WITH the marker is refused (field `default`) — a default that silently does nothing is not written', $v?->hasFieldError('default') === true);
// Back to the seed's state for the sections below: «two» active and unmarked, net-30 the default.
$emC2 = $wireDi();
$cTwo = $emC2->getRepository(PaymentTerms::class)->findByCode('two');
$cTwo->setDefault(false);
(new DebtorMasterData($emC2))->setTermsActive($cTwo, true);
(new DebtorMasterData($emC2))->saveTerms($cTwo);
$cNet = $emC2->getRepository(PaymentTerms::class)->findByCode('net-30');
$cNet->setDefault(true);
(new DebtorMasterData($emC2))->saveTerms($cNet);
check('C21 … and marked back: net-30 is the default again, «two» active and unmarked',
    $wireDi()->getRepository(PaymentTerms::class)->defaultForNewDebtor()?->getCode() === 'net-30'
    && $wireDi()->getRepository(PaymentTerms::class)->findByCode('two')?->isActive() === true
    && $wireDi()->getRepository(PaymentTerms::class)->findByCode('two')?->isDefault() === false);


// ── D. IBAN, QR-IBAN and the payment target ──────────────────────────────

echo "D. IBAN / QR-IBAN and the payment target\n";
check('D1 a real CH IBAN passes the MOD-97-10 check digits', Iban::hasValidCheckDigits('CH9300762011623852957'));
check('D2 … spaced and lower-cased just the same (normalization)', Iban::hasValidCheckDigits('ch93 0076 2011 6238 5295 7'));
check('D3 a transposed pair of digits fails the check digits', !Iban::hasValidCheckDigits('CH9300762011623852975'));
check('D4 a wrong check-digit pair fails', !Iban::hasValidCheckDigits('CH9400762011623852957'));
check('D5 a German IBAN passes the check digits as well (the algorithm is not Swiss)', Iban::hasValidCheckDigits('DE89370400440532013000'));
check('D6 the official Liechtenstein example passes, and one wrong character does not',
    Iban::hasValidCheckDigits('LI21088100002324013AA') && Iban::isWellFormed('LI21088100002324013AA')
    && !Iban::hasValidCheckDigits('LI21088100002324013AB'));
check('D7 shape: a CH IBAN is exactly 21 characters', !Iban::isWellFormed('CH930076201162385295') && Iban::isWellFormed('CH9300762011623852957'));
check('D8 shape: letters where digits belong is refused', !Iban::isWellFormed('CHXX00762011623852957'));
check('D9 format() groups in fours', Iban::format('CH9300762011623852957') === 'CH93 0076 2011 6238 5295 7');

// The IID sits at positions 5–9. Built at the range edges, then given valid check digits.
$withIid = static function (string $iid): string {
    $bban  = $iid . '000000000000';                       // IID (5) + 12 → the 17-character Swiss BBAN
    $digits = '';
    foreach (str_split($bban . 'CH00') as $c) { $digits .= ctype_digit($c) ? $c : (string) (ord($c) - 55); }
    $remainder = 0;
    foreach (str_split($digits, 7) as $chunk) { $remainder = (int) (((string) $remainder . $chunk) % 97); }

    return 'CH' . str_pad((string) (98 - $remainder), 2, '0', STR_PAD_LEFT) . $bban;
};
$below = $withIid('29999');
$lower = $withIid('30000');
$upper = $withIid('31999');
$above = $withIid('32000');
check('D10 the built probes are valid IBANs', array_reduce([$below, $lower, $upper, $above], fn($ok, $i) => $ok && Iban::hasValidCheckDigits($i), true));
check('D11 IID 30000 and 31999 are QR-IBANs, 29999 and 32000 are not',
    Iban::isQrIban($lower) && Iban::isQrIban($upper) && !Iban::isQrIban($below) && !Iban::isQrIban($above));
check('D12 the IID is read from positions 5–9', Iban::iid($lower) === 30000 && Iban::iid($upper) === 31999);
check('D13 a non-Swiss IBAN has no IID and is never a QR-IBAN', Iban::iid('DE89370400440532013000') === null && !Iban::isQrIban('DE89370400440532013000'));
check('D14 the seeded CH example is a normal IBAN, not a QR one', !Iban::isQrIban('CH9300762011623852957'));

$em4        = $wireDi();
$masterData = new DebtorMasterData($em4);
$badTarget  = fn(callable $fn): ?PaymentTargetValidator => ($e = caught($fn, InvalidMasterDataException::class)) instanceof InvalidMasterDataException ? $e->validator : null;

// The chart a payment target's account is checked against (financial is installed here).
$accounts = new AccountService($em4);
$accounts->adoptKmuChart();
// The mandator (E2): the account settings debtor posts with live on it — created ONCE here
// with the KMU start values, the way the backend screen's first save does.
$mandator = MandatorAccounts::prefilled();
// Liable to VAT (owner 2026-10-21: the flag is binding for documents — every VAT check below assumes it; MV switches it off and back).
$mandator->mapFromArray(['name' => 'Harness AG', 'country' => 'CH', 'zip' => '8000', 'city' => 'Zürich', 'liable_to_vat' => true, 'uid' => 'CHE-116.281.710']);
(new MandatorService($em4))->save($mandator);
$em4 = $wireDi();
$em4 = $wireDi();
$masterData = new DebtorMasterData($em4);
$badTarget  = fn(callable $fn): ?PaymentTargetValidator => ($e = caught($fn, InvalidMasterDataException::class)) instanceof InvalidMasterDataException ? $e->validator : null;

$bank = new PaymentTarget(['code' => 'bank', 'label' => 'Bank', 'iban' => 'CH93 0076 2011 6238 5295 7', 'account_number' => '1020']);
$masterData->saveTarget($bank);
check('D15 a target saves; the IBAN is stored normalized', $bank->getId() !== null && $bank->getIban() === 'CH9300762011623852957');
check('D15b setup step 5 is silent once an ACTIVE target with an IBAN exists (the dashboard says nothing about it any more)',
    ($wireDi() && (new \Z77\Module\Debtor\ProjectHealth\PaymentTargetCheck())->isOpen() === false)
    && array_filter(iterator_to_array((new \Z77\Module\Debtor\Dashboard\DebtorDashboard())->entries(new \Z77\Shared\Auth\AuthUser(['id' => 1, 'user_name' => 'harness', 'roles' => [\Z77\Core\Config\AuthRole::ADMIN]])), false), fn($e) => str_contains($e->label, 'Zahlungsziel')) === []);
check('D16 … and the collection file now exists', is_file($base . '/data/framework/debtor/payment_targets.json'));
$qr = new PaymentTarget(['code' => 'qr', 'label' => 'QR-Konto', 'qr_iban' => $lower, 'account_number' => '1020']);
$masterData->saveTarget($qr);
check('D17 a QR-IBAN target says so on the entity (the second IBAN field, P3 part 3)', $qr->hasQrIban() && !$bank->hasQrIban() && $qr->getIban() === '' && $qr->getQrIban() === $lower);

$v = $badTarget(fn() => $masterData->saveTarget(new PaymentTarget(['code' => 'bad', 'label' => 'x', 'iban' => 'CH9300762011623852975', 'account_number' => '1020'])));
check('D18 a wrong check digit is refused with the check-digit message', $v?->hasFieldError('iban') === true && str_contains($v->getFieldError('iban'), 'Prüfziffern'));
$v = $badTarget(fn() => $masterData->saveTarget(new PaymentTarget(['code' => 'de', 'label' => 'x', 'iban' => 'DE89370400440532013000', 'account_number' => '1020'])));
check('D19 a valid NON-Swiss IBAN is refused — a QR-bill names a CH / LI account', $v?->hasFieldError('iban') === true && str_contains($v->getFieldError('iban'), 'liechtensteinische'));
$v = $badTarget(fn() => $masterData->saveTarget(new PaymentTarget(['code' => 'dup', 'label' => 'x', 'iban' => 'CH9300762011623852957', 'account_number' => '1020'])));
check('D20 the same IBAN twice is refused — a payment would be ambiguous', $v?->hasFieldError('iban') === true);
$v = $badTarget(fn() => $masterData->saveTarget(new PaymentTarget(['code' => 'letters', 'label' => 'x', 'iban' => 'CH9300762011623852957', 'account_number' => '10A0'])));
check('D21 a non-numeric ledger account is refused', $v?->hasFieldError('account_number') === true);
$v = $badTarget(fn() => $masterData->saveTarget(new PaymentTarget(['code' => 'group', 'label' => 'x', 'qr_iban' => $upper, 'account_number' => '100'])));
check('D22 a GROUP account (100) is refused — soft check against module-financial', $v?->hasFieldError('account_number') === true);
$v = $badTarget(fn() => $masterData->saveTarget(new PaymentTarget(['code' => 'ghost', 'label' => 'x', 'qr_iban' => $upper, 'account_number' => '9999999'])));
check('D23 an unknown account is refused', $v?->hasFieldError('account_number') === true);

$kasse = $em4->getRepository(Account::class)->findOneBy(['number' => '1000']);
(new AccountService($em4))->setActive($kasse, false);
$em4 = $wireDi();
$masterData = new DebtorMasterData($em4);
$badTarget  = fn(callable $fn): ?PaymentTargetValidator => ($e = caught($fn, InvalidMasterDataException::class)) instanceof InvalidMasterDataException ? $e->validator : null;
$v = $badTarget(fn() => $masterData->saveTarget(new PaymentTarget(['code' => 'inactive', 'label' => 'x', 'qr_iban' => $upper, 'account_number' => '1000'])));
check('D24 a DEACTIVATED account is refused as a new payment target', $v?->hasFieldError('account_number') === true);
(new AccountService($em4))->setActive($em4->getRepository(Account::class)->findOneBy(['number' => '1000']), true);

$em5     = $wireDi();
$present = new LedgerAccountCheck($em5);
check('D25 with financial REGISTERED the check answers true / false', $present->available() && $present->isPostable('1020') === true && $present->isPostable('100') === false);
check('D26 an empty number is «cannot tell» as well (the validator\'s notEmpty says it first)', $present->isPostable('  ') === null);
// Not a constructor seam: the class autoloads either way — what decides is
// whether `financial` is a REGISTERED module (review 2026-09-22).
$writeModules(false);
$rm($base . '/var/cache');
$emUnregistered = $wireDi();
check('D27 the class still autoloads with financial UNREGISTERED — so class_exists alone would have lied',
    class_exists(LedgerAccountCheck::LEDGER_SERVICE) && DI::getModuleManager()->getModuleConfig('financial') === null);
$absent = new LedgerAccountCheck($emUnregistered);
check('D27b … and the check then cannot tell — null, never false, never a fatal',
    !$absent->available() && $absent->isPostable('1020') === null && $absent->isPostable('9999999') === null);
$unregisteredTarget = new PaymentTarget(['code' => 'unreg', 'label' => 'Ohne Buchhaltung', 'qr_iban' => $upper, 'account_number' => '9999999']);
(new DebtorMasterData($emUnregistered))->saveTarget($unregisteredTarget);
check('D27c … and an unverifiable account number SAVES instead of being refused (financial is only suggested)', $unregisteredTarget->getId() !== null);
$writeModules(true);
$rm($base . '/var/cache');
$em5 = $wireDi();

$stored = $em5->getRepository(PaymentTarget::class)->findByCode('bank');
$stored->setCode('renamed');
check('D28 a payment target\'s code is immutable too', throws(fn() => (new DebtorMasterData($em5))->saveTarget($stored), MasterDataCodeChangedException::class));

echo "D. … deactivating a row that has BECOME invalid (review 2026-09-22)\n";
$em5b = $wireDi();
// Owner decision 2026-12-09 («Weg 2»): the account of an ACTIVE payment target and the six debtor
// accounts on the mandator cannot be switched off — debtor names them under `requiredAccounts`.
$d28bLocks = (new AccountService($em5b))->activeLocks();
$d28bIdOf  = fn(string $number): int => (int) $em5b->getRepository(Account::class)->findOneBy(['number' => $number])?->getId();
$e = caught(fn() => (new AccountService($em5b))->setActive($em5b->getRepository(Account::class)->findOneBy(['number' => '1020']), false), \Z77\Module\Financial\Services\AccountActiveLockedException::class);
check('D28b «Debitoren» locks the switch «Aktiv» (owner 2026-12-09, Weg 2): activeLocks() names 1020 (the active payment targets) and 1100, 3800, 3805, 3809, 6940, 6950 (the mandator); switching 1020 off is refused with the German sentence, the row stays active',
    $e?->getMessage() === 'Das Konto 1020 wird von «' . ($d28bLocks[$d28bIdOf('1020')] ?? '?') . '» gebraucht und kann nicht ausgeschaltet werden.'
    && str_contains($d28bLocks[$d28bIdOf('1020')] ?? '', 'Debitoren')
    && array_filter(['1100', '3800', '3805', '3809', '6940', '6950'], fn(string $n): bool => !str_contains($d28bLocks[$d28bIdOf($n)] ?? '', 'Debitoren')) === []
    && (int) $db->fetchOne("SELECT active FROM account WHERE number = '1020'") === 1,
    json_encode([$e?->getMessage(), $d28bLocks]));
// The case below (an account gone inactive UNDER an active payment target) can no longer be made
// through AccountService — written past it, as a chart from before the rule would hold it.
$db->executeStatement("UPDATE account SET active = 0 WHERE number = '1020'");
$em5b = $wireDi();
$brokenTarget = $em5b->getRepository(PaymentTarget::class)->findByCode('bank');
check('D29 the target is now invalid — its ledger account went inactive in the bookkeeping',
    (new PaymentTargetValidator($brokenTarget, $em5b->getRepository(PaymentTarget::class), new LedgerAccountCheck($em5b)))->isValid() === false);
(new DebtorMasterData($em5b))->setTargetActive($brokenTarget, false);
$em5c = $wireDi();
check('D30 … and it can still be DEACTIVATED: setActive is a pure state change, the validator runs on a form save only',
    $em5c->getRepository(PaymentTarget::class)->findByCode('bank')?->isActive() === false);
check('D31 … while SAVING it through the form is still refused',
    throws(fn() => (new DebtorMasterData($em5c))->saveTarget($em5c->getRepository(PaymentTarget::class)->findByCode('bank')), InvalidMasterDataException::class));
(new AccountService($em5c))->setActive($em5c->getRepository(Account::class)->findOneBy(['number' => '1020']), true);
$em5d = $wireDi();
(new DebtorMasterData($em5d))->setTargetActive($em5d->getRepository(PaymentTarget::class)->findByCode('bank'), true);
check('D32 … and reactivating works again once the account is back', $em5d->getRepository(PaymentTarget::class)->findByCode('bank')?->isActive() === true);


// ── E. dunning levels ────────────────────────────────────────────────────

echo "E. Dunning levels (ladder, fee as Money, no VAT)\n";
$em6        = $wireDi();
$masterData = new DebtorMasterData($em6);
$badLevel   = fn(callable $fn): ?DunningLevelValidator => ($e = caught($fn, InvalidMasterDataException::class)) instanceof InvalidMasterDataException ? $e->validator : null;

$v = $badLevel(fn() => $masterData->saveLevel(new DunningLevel(['code' => 'dupe', 'label' => 'Doppelte Stufe', 'level' => 2, 'days_after_due' => 40])));
check('E1 a second row on level 2 is refused — the ladder must have one order', $v?->hasFieldError('level') === true);
$v = $badLevel(fn() => $masterData->saveLevel(new DunningLevel(['code' => 'zero', 'label' => 'x', 'level' => 0, 'days_after_due' => 5])));
check('E2 level 0 is refused (the ladder starts at 1)', $v?->hasFieldError('level') === true);
$v = $badLevel(fn() => $masterData->saveLevel(new DunningLevel(['code' => 'neg-fee', 'label' => 'x', 'level' => 4, 'days_after_due' => 60, 'fee' => -100])));
check('E3 a negative fee is refused', $v?->hasFieldError('fee') === true);
$v = $badLevel(fn() => $masterData->saveLevel(new DunningLevel(['code' => 'huge-fee', 'label' => 'x', 'level' => 4, 'days_after_due' => 60, 'fee' => 500000])));
check('E4 a fee beyond 1000.00 is refused — a dunning fee is a fee, not an invoice', $v?->hasFieldError('fee') === true);
$v  = $badLevel(fn() => $masterData->saveLevel(new DunningLevel(['code' => 'neg-gap', 'label' => 'x', 'level' => 4, 'days_after_due' => 60, 'days_after_previous' => -1])));
$v2 = $badLevel(fn() => $masterData->saveLevel(new DunningLevel(['code' => 'long-gap', 'label' => 'x', 'level' => 4, 'days_after_due' => 60, 'days_after_previous' => 366])));
check('E4b the days after the last notice are 0 to 365 — below and above are refused on the field',
    $v?->hasFieldError('days_after_previous') === true && $v2?->hasFieldError('days_after_previous') === true);

$fourth = new DunningLevel(['code' => 'betreibung', 'label' => 'Betreibungsandrohung', 'level' => 4, 'days_after_due' => 70,
    'fee' => Money::fromDecimal('60.00', 'CHF')->minor, 'document_text' => ['de' => 'Letzte Frist.', 'fr' => 'Dernier délai.']]);
$masterData->saveLevel($fourth);
$em7   = $wireDi();
$stored = $em7->getRepository(DunningLevel::class)->findByCode('betreibung');
check('E5 a fourth level saves and reads back with its fee as Money', $stored?->fee('CHF')->toDecimal() === '60.00' && $stored->getFee() === 6000);
check('E6 the ladder now reads 1,2,3,4 in level order', array_map(fn(DunningLevel $l) => $l->getLevel(), $em7->getRepository(DunningLevel::class)->allInOrder()) === [1, 2, 3, 4]);
check('E7 the fee is Money in the installation\'s base currency (systemConfig → baseCurrency)', DebtorCurrency::base() === 'CHF' && $stored->fee(DebtorCurrency::base())->equals(Money::of(6000, 'CHF')));
$levelProperties = array_map(fn(\ReflectionProperty $p) => $p->getName(), (new \ReflectionClass(DunningLevel::class))->getProperties());
check('E8 a dunning level carries NO tax code and no VAT field — a fee\'s VAT follows the dunned invoice (DEBTOR-FEE-VAT-001, section FV), never the level',
    !in_array('taxCode', $levelProperties, true) && !in_array('vat', $levelProperties, true) && !in_array('taxRate', $levelProperties, true));
check('E9 the fee is stored as INTEGER minor units in the JSON row, never as a decimal string',
    is_int(json_decode(file_get_contents($base . '/data/framework/debtor/dunning_levels.json'), true)[1]['fee']));
$stored->setCode('renamed');
check('E10 a dunning level\'s code is immutable too', throws(fn() => (new DebtorMasterData($em7))->saveLevel($stored), MasterDataCodeChangedException::class));


// ── F. the debtor profile ────────────────────────────────────────────────

echo "F. Debtor profile (one per contact, CRUD, deactivate)\n";
$em8     = $wireDi();
$contacts = new ContactService($em8);
$mueller = new Contact(['kind' => 'organisation', 'company' => 'Müller & Söhne AG', 'language' => 'de', 'email' => 'info@mueller.ch']);
$mueller->addAddress(new ContactAddress($mueller, 'invoice', new Address(['name' => 'Müller & Söhne AG', 'street' => 'Bahnhofstrasse', 'house_no' => '1', 'zip' => '8001', 'city' => 'Zürich', 'email' => 'buchhaltung@mueller.ch', 'phone' => '044 000 00 10'])));
$contacts->save($mueller);
$anna = new Contact(['kind' => 'person', 'first_name' => 'Anna', 'last_name' => 'Ébauche', 'language' => 'fr']);
$contacts->save($anna);
check('F1 two contacts exist and no profile does', $count('contact') === 2 && $count('debtor_profile') === 0);

$profiles = new DebtorProfileService($em8);
$profile  = new DebtorProfile(['payment_terms_code' => 'disc-2-10']);
$profile->setContact($mueller);
$profiles->save($profile);
check('F2 a profile saves for a contact — and draws customer number 1000 (the first) from the range `customer` in the same unit of work',
    $profile->getId() !== null && $count('debtor_profile') === 1 && $profile->getCustomerNumber() === 1000 && (string) $rangeOf('customer') === '1000');
$em9  = $wireDi();
$read = $em9->getRepository(DebtorProfile::class)->findByContact($mueller->getId());
check('F3 it reads back through a fresh EntityManager, keyed by contact id', $read?->getContact()?->getId() === $mueller->getId() && $read->getPaymentTermsCode() === 'disc-2-10' && !$read->hasDunningBlock() && $read->isActive());
check('F4 the profile knows its contact, the contact knows no profile (plan §2)',
    $read->getContact()?->displayName() === 'Müller & Söhne AG' && !method_exists(Contact::class, 'getDebtorProfile') && !method_exists(Contact::class, 'setDebtorProfile'));
$contactProperties = array_map(fn(\ReflectionProperty $p) => $p->getName(), (new \ReflectionClass(Contact::class))->getProperties());
check('F5 … and `contact` carries no debtor column', !in_array('paymentTermsCode', $contactProperties, true) && !in_array('dunningBlock', $contactProperties, true));

$profileProperties = array_map(fn(\ReflectionProperty $p) => $p->getName(), (new \ReflectionClass(DebtorProfile::class))->getProperties());
check('F6 the profile carries NO language — Contact::$language is the one truth (Rule 2)', !in_array('language', $profileProperties, true) && in_array('language', $contactProperties, true));
check('F7 the profile carries NO currency — Q6, and §6.2 puts it on the document', !in_array('currency', $profileProperties, true));

$second = new DebtorProfile(['payment_terms_code' => 'net-30']);
$second->setContact($em9->getRepository(Contact::class)->find($mueller->getId()));
$e = caught(fn() => (new DebtorProfileService($em9))->save($second), InvalidDebtorProfileException::class);
check('F8 a SECOND profile for the same contact is refused by the validator', $e instanceof InvalidDebtorProfileException && $e->validator->hasFieldError('contact_id'));
check('F9 … and nothing was written', $count('debtor_profile') === 1);

$em10 = $wireDi();
// The raw rows carry numbers far above the range so no later draw collides with them.
$raced = $db->executeStatement('INSERT INTO debtor_profile (customer_number, payment_terms_code, dunning_block, active, contact_id) VALUES (999001, ?, 0, 1, ?)', ['net-30', $anna->getId()]);
check('F10 a profile for another contact is fine (the unique index is per contact, not global)', $raced === 1 && $count('debtor_profile') === 2);
$e = caught(fn() => $db->executeStatement('INSERT INTO debtor_profile (customer_number, payment_terms_code, dunning_block, active, contact_id) VALUES (999002, ?, 0, 1, ?)', ['net-30', $anna->getId()]),
    \Doctrine\DBAL\Exception\UniqueConstraintViolationException::class);
check('F11 the unique index decides under a race — a second row for one contact is impossible in the schema', $e !== null && str_contains($e->getMessage(), 'uniq_debtor_profile_contact') && $count('debtor_profile') === 2);
$third = new Contact(['kind' => 'person', 'first_name' => 'Nora', 'last_name' => 'Dritte', 'language' => 'de']);
$contacts->save($third);
$e = caught(fn() => $db->executeStatement('INSERT INTO debtor_profile (customer_number, payment_terms_code, dunning_block, active, contact_id) VALUES (999001, ?, 0, 1, ?)', ['net-30', $third->getId()]),
    \Doctrine\DBAL\Exception\UniqueConstraintViolationException::class);
check('F11b … and so is a second row with one customer number (uniq_debtor_profile_number)', $e !== null && str_contains($e->getMessage(), 'uniq_debtor_profile_number') && $count('debtor_profile') === 2);
$twice = new DebtorProfile(['payment_terms_code' => 'net-30', 'customer_number' => 77]);
check('F11c the customer number is server-controlled: no setter, a body key `customer_number` is ignored by mapFromArray(), assignCustomerNumber() takes one number once and refuses 0',
    !method_exists(DebtorProfile::class, 'setCustomerNumber') && $twice->getCustomerNumber() === 0
    && throws(fn() => $twice->assignCustomerNumber(0), \InvalidArgumentException::class)
    && (function () use ($twice): bool { $twice->assignCustomerNumber(5); return $twice->getCustomerNumber() === 5; })()
    && throws(fn() => $twice->assignCustomerNumber(6), \LogicException::class) && $twice->getCustomerNumber() === 5);

$em11    = $wireDi();
$profiles = new DebtorProfileService($em11);
$managed  = $em11->getRepository(DebtorProfile::class)->findByContact($mueller->getId());
$profiles->update($managed, ['payment_terms_code' => 'net-30', 'dunning_block' => true]);
$em12 = $wireDi();
$read = $em12->getRepository(DebtorProfile::class)->findByContact($mueller->getId());
check('F12 an update writes terms and the dunning block', $read?->getPaymentTermsCode() === 'net-30' && $read->hasDunningBlock());

$em13    = $wireDi();
$profiles = new DebtorProfileService($em13);
$managed  = $em13->getRepository(DebtorProfile::class)->findByContact($mueller->getId());
$e = caught(fn() => $profiles->update($managed, ['payment_terms_code' => 'ghost-terms']), InvalidDebtorProfileException::class);
check('F13 an unknown payment-terms code is refused', $e instanceof InvalidDebtorProfileException && $e->validator->hasFieldError('payment_terms_code'));
check('F14 … and the MANAGED entity was not touched — a refused change never reaches the next flush (ADR-039/9)', $managed->getPaymentTermsCode() === 'net-30');
$em13->flush();
$em14 = $wireDi();
check('F15 … proven after a flush and a fresh read', $em14->getRepository(DebtorProfile::class)->findByContact($mueller->getId())?->getPaymentTermsCode() === 'net-30');

$em15    = $wireDi();
$profiles = new DebtorProfileService($em15);
$managed  = $em15->getRepository(DebtorProfile::class)->findByContact($mueller->getId());
$profiles->setActive($managed, false);
$em16 = $wireDi();
check('F16 a profile is DEACTIVATED, not deleted', $em16->getRepository(DebtorProfile::class)->findByContact($mueller->getId())?->isActive() === false && $count('debtor_profile') === 2);
check('F17 the one delete is DebtorProfileService::delete() (owner 2026-10-12, «Debitor» off in the contact editor) — guarded by the documents (section W); no remove(), nothing on the repository',
    method_exists(DebtorProfileService::class, 'delete') && !method_exists(DebtorProfileService::class, 'remove')
    && !method_exists(DebtorProfileRepository::class, 'delete'));
check('F18 save() refuses an existing profile, update() a new one',
    throws(fn() => (new DebtorProfileService($em16))->save($em16->getRepository(DebtorProfile::class)->findByContact($mueller->getId())), \LogicException::class)
    && throws(fn() => (new DebtorProfileService($em16))->update(new DebtorProfile(), ['active' => true]), \LogicException::class));
$e = caught(fn() => (new DebtorProfileService($em16))->save(new DebtorProfile(['payment_terms_code' => 'net-30'])), InvalidDebtorProfileException::class);
check('F19 a profile without a contact is refused', $e instanceof InvalidDebtorProfileException && $e->validator->hasFieldError('contact_id'));
$noTerms = new DebtorProfile();
$noTerms->setContact($em16->getRepository(Contact::class)->find($mueller->getId()));
$e = caught(fn() => (new DebtorProfileService($em16))->save($noTerms), InvalidDebtorProfileException::class);
check('F20 a profile without payment terms is refused — there is no global default to fall back on', $e instanceof InvalidDebtorProfileException && $e->validator->hasFieldError('payment_terms_code'));

echo "F. … the reference rule applied to the PARTY (review 2026-09-22)\n";
$em16b   = $wireDi();
$retired = new Contact(['kind' => 'person', 'first_name' => 'Ruhe', 'last_name' => 'Stand', 'language' => 'de']);
(new ContactService($em16b))->save($retired);
(new ContactService($em16b))->setActive($retired, false);
$em16c   = $wireDi();
$onDead  = new DebtorProfile(['payment_terms_code' => 'disc-2-10']);
$onDead->setContact($em16c->getRepository(Contact::class)->find($retired->getId()));
$e = caught(fn() => (new DebtorProfileService($em16c))->save($onDead), InvalidDebtorProfileException::class);
check('F21 a NEW profile on an INACTIVE contact is refused — a new reference needs an active row',
    $e instanceof InvalidDebtorProfileException && $e->validator->hasFieldError('contact_id') && $onDead->getId() === null);

// Müller keeps its profile; deactivating the contact must not lock it.
$em16d = $wireDi();
(new ContactService($em16d))->setActive($em16d->getRepository(Contact::class)->find($mueller->getId()), false);
$em16e   = $wireDi();
$keeper  = $em16e->getRepository(DebtorProfile::class)->findByContact($mueller->getId());
(new DebtorProfileService($em16e))->update($keeper, ['dunning_block' => true]);
$em16f = $wireDi();
check('F22 an EXISTING profile whose contact was deactivated SINCE stays editable (history resolves)',
    $em16f->getRepository(DebtorProfile::class)->findByContact($mueller->getId())?->hasDunningBlock() === true);
(new ContactService($em16f))->setActive($em16f->getRepository(Contact::class)->find($mueller->getId()), true);
$em16g = $wireDi();
(new DebtorProfileService($em16g))->update($em16g->getRepository(DebtorProfile::class)->findByContact($mueller->getId()), ['dunning_block' => false]);


// ── G. the reference rule (ADR-043 decision 19) ──────────────────────────

echo "G. Reference rule for the file master data\n";
$em17       = $wireDi();
$masterData = new DebtorMasterData($em17);
$masterData->setTermsActive($em17->getRepository(PaymentTerms::class)->findByCode('net-30'), false);
$em18 = $wireDi();
check('G1 deactivating payment terms keeps the row — no delete anywhere', $em18->getRepository(PaymentTerms::class)->findByCode('net-30')?->isActive() === false && count($em18->getRepository(PaymentTerms::class)->allInOrder()) === 4);

$profiles = new DebtorProfileService($em18);
$managed  = $em18->getRepository(DebtorProfile::class)->findByContact($mueller->getId());
$profiles->update($managed, ['dunning_block' => false]);
check('G2 an EXISTING profile keeps its now-deactivated terms — history resolves', $managed->getPaymentTermsCode() === 'net-30' && !$managed->hasDunningBlock());

$em19    = $wireDi();
$profiles = new DebtorProfileService($em19);
$managed  = $em19->getRepository(DebtorProfile::class)->findByContact($anna->getId());
$profiles->update($managed, ['payment_terms_code' => 'disc-2-10']);   // an ACTIVE row: allowed
$e = caught(fn() => $profiles->update($managed, ['payment_terms_code' => 'net-30']), InvalidDebtorProfileException::class);
check('G3 … but SWITCHING to a deactivated row is refused — a new reference needs an active one',
    $e instanceof InvalidDebtorProfileException && $e->validator->hasFieldError('payment_terms_code') && $managed->getPaymentTermsCode() === 'disc-2-10');

$em20 = $wireDi();
$fresh = new DebtorProfile(['payment_terms_code' => 'net-30']);
$thirdContact = new Contact(['kind' => 'person', 'first_name' => 'Rita', 'last_name' => 'Neu', 'language' => 'de']);
(new ContactService($em20))->save($thirdContact);
$fresh->setContact($thirdContact);
$e = caught(fn() => (new DebtorProfileService($em20))->save($fresh), InvalidDebtorProfileException::class);
check('G4 a NEW profile cannot start on a deactivated row either', $e instanceof InvalidDebtorProfileException && $e->validator->hasFieldError('payment_terms_code'));
$fresh->setPaymentTermsCode('disc-2-10');
(new DebtorProfileService($em20))->save($fresh);
check('G5 … with an active row it saves', $fresh->getId() !== null);

$em21       = $wireDi();
$masterData = new DebtorMasterData($em21);
$masterData->setTermsActive($em21->getRepository(PaymentTerms::class)->findByCode('net-30'), true);
check('G6 reactivating is the counterpart of deactivating', $em21->getRepository(PaymentTerms::class)->findByCode('net-30')?->isActive() === true);
check('G7 countByPaymentTermsCode counts what references a row', $em21->getRepository(DebtorProfile::class)->countByPaymentTermsCode('disc-2-10') === 2 && $em21->getRepository(DebtorProfile::class)->countByPaymentTermsCode('ghost') === 0);

$masterData->setTargetActive($em21->getRepository(PaymentTarget::class)->findByCode('bank'), false);
$masterData->setLevelActive($em21->getRepository(DunningLevel::class)->findByCode('dunning-2'), false);
$em22 = $wireDi();
check('G9 a payment target and a dunning level deactivate the same way, rows intact',
    $em22->getRepository(PaymentTarget::class)->findByCode('bank')?->isActive() === false
    && $em22->getRepository(DunningLevel::class)->findByCode('dunning-2')?->isActive() === false
    && count($em22->getRepository(PaymentTarget::class)->allInOrder()) === 3
    && count($em22->getRepository(DunningLevel::class)->allInOrder()) === 4);
check('G10 every file entity normalizes its code the same way (lower, trimmed)',
    PaymentTerms::normalizeCode('  NET-30 ') === 'net-30' && PaymentTarget::normalizeCode(' BANK ') === 'bank' && DunningLevel::normalizeCode(' Reminder ') === 'reminder');
check('G11 a deactivated row still RESOLVES by code — that is what «never delete» buys',
    $em22->getRepository(PaymentTarget::class)->findByCode('bank') !== null && $em22->getRepository(DunningLevel::class)->findByCode('dunning-2') !== null);

echo "G. … a row that has become invalid can still be switched off (review 2026-09-22)
";
// The installation drops `fr`: every row whose document text stands there is
// now invalid — and that is exactly when the office wants to switch it off.
$em22b      = $wireDi();
$masterData = new DebtorMasterData($em22b);
$masterData->saveTerms(new PaymentTerms(['code' => 'fr-terms', 'label' => 'Mit Französisch', 'due_days' => 20,
    'document_text' => ['de' => 'Deutsch.', 'fr' => 'Français.']]));
$masterData->saveLevel(new DunningLevel(['code' => 'fr-level', 'label' => 'Mit Französisch', 'level' => 5, 'days_after_due' => 90,
    'document_text' => ['de' => 'Deutsch.', 'fr' => 'Français.']]));
$write('config/i18n.inc.php', "<?php return ['defaultLanguage' => 'de', 'languages' => ['de']];");
$rm($base . '/var/cache');
$em23a      = $wireDi();
$masterData = new DebtorMasterData($em23a);
$frTerms    = $em23a->getRepository(PaymentTerms::class)->findByCode('fr-terms');
$frLevel    = $em23a->getRepository(DunningLevel::class)->findByCode('fr-level');
check('G12 both rows are invalid now — their text stands in a language the installation no longer serves',
    (new PaymentTermsValidator($frTerms, $em23a->getRepository(PaymentTerms::class)))->isValid() === false
    && (new DunningLevelValidator($frLevel, $em23a->getRepository(DunningLevel::class)))->isValid() === false);
$masterData->setTermsActive($frTerms, false);
$masterData->setLevelActive($frLevel, false);
$em23b = $wireDi();
check('G13 … and both can still be DEACTIVATED — setActive is a pure state change (the VatMasterData model)',
    $em23b->getRepository(PaymentTerms::class)->findByCode('fr-terms')?->isActive() === false
    && $em23b->getRepository(DunningLevel::class)->findByCode('fr-level')?->isActive() === false);
check('G14 … while a form SAVE of either is still refused — new input keeps the full rules',
    throws(fn() => (new DebtorMasterData($em23b))->saveTerms($em23b->getRepository(PaymentTerms::class)->findByCode('fr-terms')), InvalidMasterDataException::class)
    && throws(fn() => (new DebtorMasterData($em23b))->saveLevel($em23b->getRepository(DunningLevel::class)->findByCode('fr-level')), InvalidMasterDataException::class));
$write('config/i18n.inc.php', "<?php return ['defaultLanguage' => 'de', 'languages' => ['de', 'fr']];");
$rm($base . '/var/cache');
$em23c      = $wireDi();
$masterData = new DebtorMasterData($em23c);
$masterData->setTermsActive($em23c->getRepository(PaymentTerms::class)->findByCode('fr-terms'), true);
$masterData->setLevelActive($em23c->getRepository(DunningLevel::class)->findByCode('fr-level'), true);
$em23d = $wireDi();
check('G15 … and with the language back both reactivate and validate again',
    $em23d->getRepository(PaymentTerms::class)->findByCode('fr-terms')?->isActive() === true
    && (new PaymentTermsValidator($em23d->getRepository(PaymentTerms::class)->findByCode('fr-terms'), $em23d->getRepository(PaymentTerms::class)))->isValid()
    && $em23d->getRepository(DunningLevel::class)->findByCode('fr-level')?->isActive() === true);
$renamed = $em23d->getRepository(PaymentTerms::class)->findByCode('fr-terms');
$renamed->setCode('renamed-row');
check('G16 setActive still refuses a row whose stored code differs — the ONE rule it keeps',
    throws(fn() => (new DebtorMasterData($em23d))->setTermsActive($renamed, false), MasterDataCodeChangedException::class));


// ── H. the account settings ──────────────────────────────────────────────

echo "H. DebtorAccounts — the accessor reads the MANDATOR record (E2) and refuses at the point of use\n";
$em23     = $wireDi();
$settings = new DebtorAccounts($em23);
$configured = array_combine(DebtorAccounts::KEYS, array_map(fn($k) => $settings->number($k), DebtorAccounts::KEYS));
check('H1 the KMU start values are what the mandator carries — rounding has its OWN account (owner, 2026-09-22); the payment charges on 6940 «Bankspesen» (2026-11-24)', $configured === [
    'receivable' => '1100', 'discount' => '3800', 'loss' => '3805', 'charges' => '6940', 'rounding' => '3809', 'dunningFee' => '6950',
]);
$chart = $em23->getRepository(Account::class);
check('H2 … and every one of them exists in the shipped KMU chart',
    array_reduce($configured, fn($ok, $n) => $ok && $chart->findOneBy(['number' => $n]) !== null, true));
check('H2b discount and rounding are DIFFERENT accounts — the reports must keep them apart',
    $configured['discount'] !== $configured['rounding']
    && $chart->findOneBy(['number' => '3809'])?->getName() === 'Rundungsdifferenzen'
    && $chart->findOneBy(['number' => '3809'])?->getParent()?->getNumber() === '38');
check('H3 1100 is «Forderungen aus Lieferungen und Leistungen (Debitoren)», 3805 the loss account, 6950 Finanzertrag',
    $chart->findOneBy(['number' => '1100'])?->getName() === 'Forderungen aus Lieferungen und Leistungen (Debitoren)'
    && str_starts_with($chart->findOneBy(['number' => '3805'])?->getName() ?? '', 'Verluste aus Forderungen')
    && $chart->findOneBy(['number' => '6950'])?->getName() === 'Finanzertrag');
check('H4 postableNumber() answers for every key while the chart is sound', array_reduce(DebtorAccounts::KEYS, fn($ok, $k) => $ok && $settings->postableNumber($k) !== '', true));
check('H5 status() reports no error for any key', array_reduce($settings->status(), fn($ok, $row) => $ok && $row['error'] === null, true));
check('H6 an unknown key is a programming error, not a configuration one', throws(fn() => $settings->number('nope'), \InvalidArgumentException::class));
check('H6b the package config carries NO debtorAccounts any more — the record is the one place (Rule 2)',
    DI::getModuleManager()->getModuleConfig('debtor')?->has(DebtorAccounts::LEGACY_CONFIG_KEY) === false
    && !str_contains(file_get_contents($package . '/src/App/Config/debtorConfig.inc.php'), "'debtorAccounts' =>"));

// A project override that STILL carries the pre-E2 key (BOOT-CONFIG-001: a full copy made before the move).
// FileFinder memoizes the resolved path, so the cache goes with the file.
$writeOverride = function (?string $php) use ($write, $wireDi, $base, $rm): UnifiedEntityManager {
    $file = $base . '/override/module/debtor/src/App/Config/debtorConfig.inc.php';
    if ($php === null) { @unlink($file); } else { $write('override/module/debtor/src/App/Config/debtorConfig.inc.php', $php); }
    $rm($base . '/var/cache');

    return $wireDi();
};
$emOverride = $writeOverride("<?php return ['viewArea' => false, 'doctrineEntities' => [\\Z77\\Module\\Debtor\\Entities\\DebtorProfile::class], 'debtorAccounts' => ['receivable' => '1100']];");
$overrideActive = DI::getModuleManager()->getModuleConfig('debtor')?->has('debtorAccounts') === true;
if ($overrideActive) {
    $e = caught(fn() => (new DebtorAccounts($emOverride))->number('receivable'), \UnexpectedValueException::class);
    check('H7 a leftover `debtorAccounts` in a project override is REFUSED loudly with a GERMAN sentence naming the move — never read as a second source',
        $e !== null && str_contains($e->getMessage(), 'debtorAccounts') && str_contains($e->getMessage(), 'Mandant'));
    check('H8 … status() carries that refusal on every row and notice() hands it to the screens as ONE band instead of a 500', array_reduce((new DebtorAccounts($emOverride))->status(), fn($ok, $row) => $ok && $row['error'] !== null && $row['number'] === '', true)
        && str_contains((string) (new DebtorAccounts($emOverride))->notice(), 'debtorAccounts'));
} else {
    check('H7 a project override replaces the package config (BOOT-CONFIG-001) — skipped, the override did not take effect', false);
}
$em24 = $writeOverride(null);
check('H9 without the override the mandator answers again, and there is no band', (new DebtorAccounts($em24))->number('loss') === '3805' && (new DebtorAccounts($em24))->number('rounding') === '3809' && (new DebtorAccounts($em24))->notice() === null);

// An EMPTY field on the mandator — refused at the point of use, naming the key and where it is set.
$mandatorRow = $em24->getRepository(Mandator::class)->theOne();
(new MandatorService($em24))->update($mandatorRow, ['account_loss' => '']);
$em24 = $wireDi();
$e = caught(fn() => (new DebtorAccounts($em24))->number('loss'), AccountNotConfiguredException::class);
check('H10 an account left EMPTY on the mandator is refused AT THE POINT OF USE, in German, naming the key, its label and the mandator',
    $e instanceof AccountNotConfiguredException && $e->key === 'loss' && str_contains($e->getMessage(), 'Debitorenverlust') && str_contains($e->getMessage(), 'Mandant'));
check('H10b … status() reports it while the other keys still answer', (new DebtorAccounts($em24))->status()['loss']['error'] !== null
    && (new DebtorAccounts($em24))->status()['receivable']['error'] === null && (new DebtorAccounts($em24))->number('receivable') === '1100');
(new MandatorService($em24))->update($em24->getRepository(Mandator::class)->theOne(), ['account_loss' => '3805']);

// Accounts that became a GROUP / unknown / inactive AFTER they were saved: the validator would refuse
// them on a save, so they are written past it in SQL — the chart moved under the record, and the
// reader must still refuse at the point of use (E2: never a silent substitute).
$db->executeStatement("UPDATE mandator SET account_receivable = '100', account_discount = '9999999', account_loss = '1000'");
$emH = $wireDi();
// Past AccountService as well: 1000 is the mandator's loss account now, and a debtor account cannot
// be switched off through the service (owner decision 2026-12-09, «Weg 2» — D28b).
$db->executeStatement("UPDATE account SET active = 0 WHERE number = '1000'");
$emH      = $wireDi();
$settings = new DebtorAccounts($emH);
$e = caught(fn() => $settings->postableNumber('receivable'), AccountNotConfiguredException::class);
check('H11 a GROUP account is refused at the point of use, in German, naming the key and the mandator',
    $e instanceof AccountNotConfiguredException && str_contains($e->getMessage(), 'Gruppe') && str_contains($e->getMessage(), 'Debitoren-Sammelkonto') && str_contains($e->getMessage(), 'Mandant'));
check('H12 an unknown and an inactive account are refused the same way',
    throws(fn() => $settings->postableNumber('discount'), AccountNotConfiguredException::class)
    && throws(fn() => $settings->postableNumber('loss'), AccountNotConfiguredException::class));
check('H13 the two sound keys still answer', $settings->postableNumber('rounding') === '3809' && $settings->postableNumber('dunningFee') === '6950');
$status = $settings->status();
check('H14 status() marks exactly the three broken keys and keeps their stored numbers visible',
    $status['receivable']['error'] !== null && $status['discount']['error'] !== null && $status['loss']['error'] !== null
    && $status['rounding']['error'] === null && $status['dunningFee']['error'] === null
    && $status['receivable']['number'] === '100');
(new AccountService($emH))->setActive($emH->getRepository(Account::class)->findOneBy(['number' => '1000']), true);
$db->executeStatement("UPDATE mandator SET account_receivable = '1100', account_discount = '3800', account_loss = '3805'");
$em24 = $wireDi();
check('H15 restored: the KMU values answer again', (new DebtorAccounts($em24))->number('loss') === '3805' && (new DebtorAccounts($em24))->postableNumber('receivable') === '1100');
// The dunning fee is the line of a fee DOCUMENT — revenue only (owner 2026-10-10); the other keys stay untyped.
$db->executeStatement("UPDATE mandator SET account_dunning_fee = '1020'");
$emH16 = $wireDi();
$e = caught(fn() => (new DebtorAccounts($emH16))->postableNumber('dunningFee'), AccountNotConfiguredException::class);
check('H16 a balance-sheet account (1020) as dunning fee is refused, in German, naming «Ertragskonto», the key and the mandator; status() marks it',
    $e instanceof AccountNotConfiguredException && str_contains($e->getMessage(), 'Ertragskonto') && str_contains($e->getMessage(), 'Mahngebühr') && str_contains($e->getMessage(), 'Mandant')
    && (new DebtorAccounts($emH16))->status()['dunningFee']['error'] !== null
    && (new DebtorAccounts($emH16))->postableNumber('receivable') === '1100');
$db->executeStatement("UPDATE mandator SET account_dunning_fee = '6950'");
$em24 = $wireDi();
check('H16b the document datalist = revenue accounts flagged «auf Belegen wählbar»: 3200, 6950, 7000, 8100, no 1020 / 1100 / 4200 and no 3800 / 3805 / 3809 (KMU chart file, owner 2026-10-12); the unfiltered list keeps them; hasType / isDocumentAccount answer per account',
    (function () use ($em24): bool {
        $check    = new LedgerAccountCheck($em24);
        $document = array_column($check->documentAccounts(), 'number');
        $all      = array_column($check->postableAccounts(), 'number');
        return array_intersect(['3200', '6950', '7000', '8100'], $document) === ['3200', '6950', '7000', '8100']
            && array_intersect(['1020', '1100', '4200', '3800', '3805', '3809'], $document) === []
            && in_array('1020', $all, true) && in_array('3800', $all, true)
            && $check->hasType('3200', LedgerAccountCheck::TYPE_REVENUE) === true
            && $check->hasType('3800', LedgerAccountCheck::TYPE_REVENUE) === true
            && $check->hasType('1020', LedgerAccountCheck::TYPE_REVENUE) === false
            && $check->hasType('32', LedgerAccountCheck::TYPE_REVENUE) === false
            && $check->isDocumentAccount('3200') === true
            && $check->isDocumentAccount('3809') === false
            && $check->isDocumentAccount('1020') === false
            && $check->isDocumentAccount('') === null;
    })());

// No mandator at all — the record removed in SQL (nothing in the framework deletes it).
$mandatorBackup = $db->fetchAssociative('SELECT * FROM mandator');
$db->executeStatement('DELETE FROM mandator');
$emNoMandator = $wireDi();
$e = caught(fn() => (new DebtorAccounts($emNoMandator))->number('receivable'), AccountNotConfiguredException::class);
check('H15b WITHOUT a mandator every key is refused at the point of use, naming the missing mandator — never a fatal',
    $e instanceof AccountNotConfiguredException && str_contains($e->getMessage(), 'kein Mandant') && $e->key === 'receivable'
    && array_reduce((new DebtorAccounts($emNoMandator))->status(), fn($ok, $row) => $ok && $row['error'] !== null && $row['number'] === '', true));
$db->insert('mandator', $mandatorBackup);
$writeModules(false);
$rm($base . '/var/cache');
$emNoLedger = $wireDi();
check('H16 with financial UNREGISTERED nothing is refused — the check cannot tell (financial is only suggested)',
    (new DebtorAccounts($emNoLedger))->postableNumber('receivable') === '1100'
    && array_reduce((new DebtorAccounts($emNoLedger))->status(), fn($ok, $row) => $ok && $row['error'] === null, true));
$writeModules(true);
$rm($base . '/var/cache');
$em24 = $wireDi();


// ── I. the backend fragments ─────────────────────────────────────────────

echo "I. Backend fragments (ADR-018) — wiring, shape and source guards by reflection\n";
$em25 = $wireDi();
foreach ([
    ['Zahlungskonditionen', PaymentTermsControllerTrait::class, PaymentTermsLayout::class, 'Backend/PaymentTermsController', '/backend/finance/payment-terms'],
    ['Zahlungsziele',       PaymentTargetControllerTrait::class, PaymentTargetLayout::class, 'Backend/PaymentTargetController', '/backend/finance/payment-target'],
    ['Mahnstufen',          DunningLevelControllerTrait::class, DunningLevelLayout::class, 'Backend/DunningLevelController', '/backend/finance/dunning-level'],
    ['Debitoren (Stamm)',   DebtorProfileControllerTrait::class, DebtorProfileLayout::class, 'Backend/DebtorProfileController', '/backend/finance/debtor-profile'],
    ['Debitoren (OP)',      DebtorControllerTrait::class, DebtorLayout::class, 'Backend/DebtorController', '/backend/finance/debtor'],
] as $i => [$title, $trait, $layout, $path, $url]) {
    $n      = $i + 1;
    $config = $layout::config();
    check("I{$n}a {$title}: the layout pins the body to the fragment's listAction in module-debtor",
        ($config['levelElements']['body']['main'][0]['nameSpace'] ?? '') === 'Z77\\Module\\Debtor'
        && ($config['levelElements']['body']['main'][0]['path'] ?? '') === $path
        && ($config['levelElements']['body']['main'][0]['name'] ?? '') === 'listAction');
    $methods = get_class_methods(new class ($trait) { public function __construct(public string $t) {} });
    $ref = new \ReflectionClass($trait);
    check("I{$n}b {$title}: the fragment offers list and no delete action",
        $ref->hasMethod('listAction') && !$ref->hasMethod('deleteAction') && !$ref->hasMethod('removeAction') && !$ref->hasMethod('confirmDeleteAction'));
    $source = file_get_contents($ref->getFileName()) . file_get_contents((new \ReflectionClass($layout))->getFileName());
    check("I{$n}c {$title}: the mount URL is built in ONE place (the trait, or the layout's BASE)", substr_count($source, "'" . $url . "'") === 1);
}
foreach ([
    ['Zahlungskonditionen', PaymentTermsControllerTrait::class],
    ['Zahlungsziele',       PaymentTargetControllerTrait::class],
    ['Mahnstufen',          DunningLevelControllerTrait::class],
] as $i => [$title, $trait]) {
    // The service-level behaviour is section D29–D32 / G12–G16; here: the
    // switch must ANSWER, never let the refusal become a 500.
    $source = file_get_contents((new \ReflectionClass($trait))->getFileName());
    $toggle = substr($source, strpos($source, 'function toggleActiveAction'));
    check('I' . ($i + 1) . 'd ' . $title . ': the active switch catches DebtorException and answers with a fetchError, never a 500',
        str_contains($toggle, 'catch (DebtorException') && str_contains($toggle, 'fetchError'));
}
check('I5m the three master-data fragments carry an add action and an active switch; the debtor master data only the switch and edit — a debtor is made in the contact editor (role «Debitor», 2026-10-12)',
    array_reduce([PaymentTermsControllerTrait::class, PaymentTargetControllerTrait::class, DunningLevelControllerTrait::class],
        fn($ok, $t) => $ok && (new \ReflectionClass($t))->hasMethod('addAction') && (new \ReflectionClass($t))->hasMethod('toggleActiveAction'), true)
    && !(new \ReflectionClass(DebtorProfileControllerTrait::class))->hasMethod('addAction')
    && (new \ReflectionClass(DebtorProfileControllerTrait::class))->hasMethod('editAction') && (new \ReflectionClass(DebtorProfileControllerTrait::class))->hasMethod('toggleActiveAction'));

$templateDir = $package . '/res/view/templates/Backend';
$templates   = glob($templateDir . '/*/*.tpl.php');
check('I6 every master-data screen has its list template, its edit template and its header slot; the document screens (P3 part 3) add six (since 2026-10-21 the facts partial `_facts` in place of the read view `detail` — one mask), the payment form and the delete confirmation (P4 part 1) two, the bank import list and detail (P4 part 2) two, the dunning list (P4 part 3) one, the open-item list and its toolbar (2026-10-07) two, the action cells of the invoice list and the bank import (ADR-033 rev. 2026-10-08) two — the «+ Debitor» cell of the debtor master data removed 2026-10-12; the row partials of the in-place answers (ADR-047 addendum 2026-10-10: bank transaction + unbooked bar, payment terms, payment target, debtor contact) five; the booking print\'s refusal page (2026-10-10) one; the editor\'s party picker and its «+ Kontakt» window (DEBTOR-CONTACT-001, 2026-10-10) two; the customer picker field and window (2026-10-15) two; its «Debitor anlegen» dialog (2026-10-18) one; the shared editor head (2026-10-19: title, terms + its reload answer, «Debitor anpassen», the fixed party) five and the card «Rechnung» of the invoice one; the list helps of invoices, open items, bank import and dunning (HELP-003, 2026-10-20) four; the result list of the booking print and its mail confirmation (step 3 of the mail plan, 2026-10-22) two; the action row of the result list `resultActions` (2026-10-23) one; the Faktura-Journal (ADR-054 step 3, 2026-10-23: list, action cell, toolbar, confirmation, help) five; «Rechnung löschen …» of an issued document (ADR-054 step 6, 2026-10-24) one; the dunning notice row ⋮ `noticeActions` and the shared one-document mail confirmation `DocumentMail/confirm` (owner 2026-11-13) two; the messages region `messages` of the bank import (owner 2026-11-13) one; the help audit of 2026-11-14 seven — the list helps of the four master-data screens (debtor profiles, payment terms, payment targets, dunning levels), the helps of the bank message detail, the payment form and the result list of «Fakturieren» — and the folder `Guide` with two base-knowledge helps of the KI-Assistent (the invoice workflow, reading camt.054) two; the tabs «Offen» · «Erledigt» of the bank import `toolbar` (owner 2026-11-15) one; the window «Bankabgleich …» `bankMatch` (ADR-061 stage C3b, 2026-11-17) one; the open-item row ⋮ `DebtorController/actions` (table rule 5c, 2026-12-08) one; the dunning screen in three tabs (owner 2026-12-09, F1–F11: the toolbar `toolbar`, the tab lists `_due` · `_dunned` · `_settled`, the confirmation of the ticked notices `confirmNoticesMail`) five; the filter «Status» of the payments of one bank message `detailToolbar` (2026-12-20) one — and the debtor master data\'s `toolbar` (its filters) in place of its `search`',
    count($templates) === 78 && is_file($templateDir . '/BankImportController/detailToolbar.tpl.php') && is_file($templateDir . '/DebtorProfileController/toolbar.tpl.php') && !is_file($templateDir . '/DebtorProfileController/search.tpl.php'), count($templates));
check('I6b the master-data rows are ONE partial each, rendered by the list and answered in place (replaceRow / insertRow, DEBTOR-WIN-003) — no `reload` left for a one-row save or switch of terms, targets or debtors',
    array_reduce([['PaymentTerms', 'paymentTerms'], ['PaymentTarget', 'paymentTarget'], ['DebtorProfile', 'debtorContact']], fn($ok, $p) => $ok
        && str_contains(file_get_contents($templateDir . '/' . $p[0] . 'Controller/listAction.tpl.php'), "partial('Backend/" . $p[0] . "Controller/_row'")
        && str_contains(file_get_contents($templateDir . '/' . $p[0] . 'Controller/_row.tpl.php'), 'data-entity="' . $p[1] . ':')
        && str_contains(file_get_contents($package . '/src/Ui/' . $p[0] . 'ControllerTrait.php'), "replaceRow('" . $p[1] . "'")
        && !str_contains(file_get_contents($package . '/src/Ui/' . $p[0] . 'ControllerTrait.php'), "addCommand('reload')"), true));
check('I6c every popup of the module carries its action row FIRST (ADR-049 revision 2026-10-10): the shared partials/modalActions right under the header, no .be-modal__footer left',
    array_reduce(glob($templateDir . '/*/edit.tpl.php'), fn($ok, $f) => $ok && !str_contains(file_get_contents($f), 'be-modal__footer')
        && preg_match('/be-modal__header.*?<\/div>\s*<\?= \$this->partial\(\'partials\/modalActions\'/s', file_get_contents($f)) === 1, true));
// A JSON data island (`<script type="application/json">`, never executed — the invoice editor's rate
// history for core.js «dated rates», 2026-10-19) is data, not script: allowed.
$noScript = static fn(string $html): bool => !preg_match('/<script(?![^>]*type="application\/json")|\son[a-z]+\s*=/i', $html);
check('I7 no template carries a <script> tag (a JSON data island excepted) or an inline handler (Rule 7)',
    array_reduce($templates, fn($ok, $f) => $ok && $noScript(file_get_contents($f)), true));
check('I8 the package ships no JavaScript at all', glob($package . '/res/**/*.js') === [] && glob($package . '/res/*.js') === []);
check('I9 the header slots are partials OF THE FRAGMENT (financial.md, «fragment slots»); the add actions are the action cell (`act`, hc1 — ADR-033 rev. 2026-10-08), each ONE flush-ready button with its glyph and its word in `be-btn__label` (the bank import cell IS the upload since 2026-10-09, UPLOAD-001)',
    is_file($templateDir . '/PaymentTermsController/act.tpl.php')
    && is_file($templateDir . '/PaymentTargetController/act.tpl.php')
    && is_file($templateDir . '/DunningLevelController/act.tpl.php')
    && !is_file($templateDir . '/DebtorProfileController/act.tpl.php')
    && is_file($templateDir . '/InvoiceController/act.tpl.php')
    && is_file($templateDir . '/BankImportController/act.tpl.php')
    && is_file($templateDir . '/DebtorProfileController/toolbar.tpl.php') && !is_file($templateDir . '/DebtorProfileController/search.tpl.php')   // the filters, no search field (owner 2026-12-19)
    && is_file($templateDir . '/DebtorController/toolbar.tpl.php')
    && glob($templateDir . '/*/addButton.tpl.php') === []
    && array_reduce(array_filter(glob($templateDir . '/*/act.tpl.php'), fn($f) => !str_contains($f, '/BankImportController/') && !str_contains($f, '/InvoiceJournalController/')), fn($ok, $f) => $ok && substr_count(file_get_contents($f), 'class="be-btn be-btn--primary"') === 1
        && str_contains(file_get_contents($f), '#icon-plus') && str_contains(file_get_contents($f), 'be-btn__label'), true)
    // The Faktura-Journal's cell books (ADR-054): the green confirm «Journal verbuchen …» (backend-screen.md §2), no create.
    && str_contains(file_get_contents($templateDir . '/InvoiceJournalController/act.tpl.php'), 'be-btn be-btn--confirm') && !str_contains(file_get_contents($templateDir . '/InvoiceJournalController/act.tpl.php'), 'be-btn--primary')
    && array_reduce([PaymentTermsControllerTrait::class, PaymentTargetControllerTrait::class, DunningLevelControllerTrait::class],
        fn($ok, $t) => $ok && preg_match("/addPartials\\('act', '[^']+', [^,]+, 'hc1'\\)/", file_get_contents((new \ReflectionClass($t))->getFileName())) === 1, true)
    && !str_contains(file_get_contents((new \ReflectionClass(DebtorProfileControllerTrait::class))->getFileName()), "addPartials('act'"));
check('I9b «+ Debitor» is gone (owner 2026-10-12, «der Umweg ist falsch»): no action cell, no contact choice in the profile dialog, no add URL — a debtor is made in the contact editor; the rows carry no add button either',
    !is_file($templateDir . '/DebtorProfileController/act.tpl.php')
    && !str_contains(file_get_contents($templateDir . '/DebtorProfileController/listAction.tpl.php'), 'add?contact=')
    && !str_contains(file_get_contents($templateDir . '/DebtorProfileController/edit.tpl.php'), 'name="contact_id"')
    && !str_contains(file_get_contents($templateDir . '/DebtorProfileController/edit.tpl.php'), '/add')
    && (function () use ($em25): bool {
        $profiles = $em25->getRepository(\Z77\Module\Debtor\Entities\DebtorProfile::class);
        // The customer picker (owner 2026-10-15) offers only choosable parties: an active contact, no profile or an active one.
        foreach ($profiles->searchCustomers(new \Z77\Module\Debtor\Repositories\CustomerSearch(), 0, 500) as $row) {
            if (!$row['contact']->isActive() || ($row['profile'] !== null && !$row['profile']->isActive())
                || $profiles->findByContact($row['contact'])?->getId() !== $row['profile']?->getId()) { return false; }
        }
        return true;
    })());
$backend = str_replace('\\', '/', realpath(__DIR__ . '/../packages/module-backend'));
check('I10 module-backend mounts all five under the finance group (the debtor master data and the open items apart)',
    is_file($backend . '/src/Ui/Controllers/Finance/PaymentTermsController.php')
    && is_file($backend . '/src/Ui/Controllers/Finance/PaymentTargetController.php')
    && is_file($backend . '/src/Ui/Controllers/Finance/DunningLevelController.php')
    && is_file($backend . '/src/Ui/Controllers/Finance/DebtorController.php')
    && is_file($backend . '/src/Ui/Controllers/Finance/DebtorProfileController.php')
    && is_file($backend . '/src/Ui/Config/Finance/paymentTermsControllerConfig.inc.php')
    && is_file($backend . '/src/Ui/Config/Finance/paymentTargetControllerConfig.inc.php')
    && is_file($backend . '/src/Ui/Config/Finance/dunningLevelControllerConfig.inc.php')
    && is_file($backend . '/src/Ui/Config/Finance/debtorControllerConfig.inc.php')
    && is_file($backend . '/src/Ui/Config/Finance/debtorProfileControllerConfig.inc.php'));
check('I11 the debtor screen is its own — module-contact was not touched',
    !str_contains(file_get_contents($packages['Contact'] . '/src/Ui/ContactControllerTrait.php'), 'Debtor')
    && !array_filter(glob($packages['Contact'] . '/res/view/templates/Backend/*/*.tpl.php'), fn($f) => str_contains(file_get_contents($f), 'Debtor')));
check('I12 the document-text form offers the installation\'s languages, default first', DocumentTextForm::languages() === ['de', 'fr']);
check('I13 … and a posted text for a language the site does not serve is dropped',
    DocumentTextForm::posted(['document_text' => ['de' => 'A', 'it' => 'B']], DocumentTextForm::languages()) === ['de' => 'A', 'fr' => '']);

$sources = array_merge(
    glob($package . '/src/*/*.php'),
    glob($package . '/src/*/*/*.php'),
);
check('I14 no float anywhere in the module: no (float) cast, no floatval, no number_format on an amount',
    array_reduce($sources, fn($ok, $f) => $ok && !preg_match('/\(float\)|\(double\)|floatval\(|number_format\(/', file_get_contents($f)), true));
check('I15 no module-debtor class touches $_POST / $_GET / $_SERVER (Rule 4)',
    array_reduce($sources, fn($ok, $f) => $ok && !preg_match('/\$_(POST|GET|SERVER|REQUEST)\b/', file_get_contents($f)), true));
$namingFinancial = array_map('basename', array_filter($sources, fn($f) => str_contains(file_get_contents($f), 'Module\\\\Financial') || str_contains(file_get_contents($f), 'Module\\Financial')));
sort($namingFinancial);
check('I16 exactly EIGHT classes name module-financial — the port adapter (ADR-040 decision 5), since 2026-10-13 the subledger reconciliation financial asks at the close, since 2026-11-17 the hint for its bank account window (ADR-060 decision 3) and the answer to its bank check (ADR-061 stage C4, `DebtorBankEntryOwner`), since 2026-11-18 the claim on the QR collective credit (`CollectiveCreditBankClaim`, `bankMovementClaims`) — the four latter are registry classes financial asks, loaded only when it is installed — and the link to the camt.053 (ADR-061 stage C3b, `BankEntryLinkService`, asked only after `installed()`), and since 2026-11-20 the answer to its `entryDocuments` registry (`DebtorEntryDocuments`, FIN-DOC-001 — the invoice PDF of a journal entry, a registry class too), and since 2026-12-09 the accounts it needs firmly (`DebtorRequiredAccounts`, `requiredAccounts` — a registry class financial asks); the soft account check lives in module-mandator since E2',
    $namingFinancial === ['BankEntryLinkService.php', 'CollectiveCreditBankClaim.php', 'DebtorBankEntryOwner.php', 'DebtorEntryDocuments.php', 'DebtorRequiredAccounts.php', 'LedgerAccountingGateway.php', 'PaymentTargetBankAccountHint.php', 'ReceivablesReconciliation.php'] && !is_file($package . '/src/Services/LedgerAccountCheck.php'));


// ═════════════════════════════════════════════════════════════════════════
// P3 part 2 — InvoicingService, the documents, the accounting port
// ═════════════════════════════════════════════════════════════════════════
//
// State inherited: the KMU chart (every account active again), Müller
// (active, an `invoice` address, profile net-30), Anna (fr, profile
// disc-2-10, no address yet), Rita (profile disc-2-10, no address), the
// retired contact (inactive, no profile), financial REGISTERED, the vat seed.

$mid          = $mueller->getId();
/** The standard draft: two services (UN), a text line, a lump sum (UR) — 310.00 net, 23.46 tax, 333.46 → 333.45. */
$standardDraft = fn(string $invoiceDate = '2026-03-10', string $serviceFrom = '2026-03-01', ?string $terms = null) => InvoiceDraft::invoice($mid, day($invoiceDate), day($serviceFrom), 'CHF', [
    LineDraft::service("Beratung\nvor Ort", '2.000', 'Std.', chf('50.00'), 'UN', '3200', sourceType: 'order', sourceRef: 'A-17'),
    LineDraft::service('Programmierung', '1.500', 'h', chf('120.00'), 'UN', '3400'),
    LineDraft::text('Danke für den Auftrag.'),
    LineDraft::lumpSum('Fachbuch', chf('30.00'), 'UR', '3200'),
], paymentTermsCode: $terms, sourceType: 'order', sourceRef: 'A-17');
$oneLine = fn(int $contactId, string $date, string $quantity, string $price, string $code = 'UN', string $account = '3400') => InvoiceDraft::invoice($contactId, day($date), day($date), 'CHF', [
    LineDraft::service('Stunden', $quantity, 'h', chf($price), $code, $account),
]);

// ── J. invoice() ─────────────────────────────────────────────────────────

echo "J. invoice(): a draft becomes a document in `invoicing` — number once, snapshot, VAT by service date, rounding line, nothing posted\n";
$emJ = $wireDi();
(new FiscalYearService($emJ))->open(new FiscalYear('2026', day('2026-01-01'), day('2026-12-31')));
// Müller's profile was deactivated in F16 — a NEW document needs an active debtor.
(new DebtorProfileService($emJ))->setActive($emJ->getRepository(DebtorProfile::class)->findByContact($mid), true);
$emJ  = $wireDi();
check('J0 an inactive DEBTOR (profile) refuses a new document → debtor-inactive; reactivated, it invoices', (function () use ($wireDi, $service, $oneLine, $anna, $refusal): bool {
    $em = $wireDi();
    (new DebtorProfileService($em))->setActive($em->getRepository(DebtorProfile::class)->findByContact($anna->getId()), false);
    $refused = $refusal(fn() => $service($wireDi())->invoice($oneLine($anna->getId(), '2026-03-10', '1.000', '10.00'))) === InvoiceRefusedException::DEBTOR_INACTIVE;
    $em = $wireDi();
    (new DebtorProfileService($em))->setActive($em->getRepository(DebtorProfile::class)->findByContact($anna->getId()), true);
    return $refused;
})());
$inv1 = $service($emJ)->invoice($standardDraft());
check('J1 the document exists as a DRAFT: NO number (owner 2026-10-10 — drawn at the booking print), named «Rechnung (Entwurf vom 10.03.2026)», no range touched (no document.2603, the former ranges untouched), state invoicing, NOTHING posted',
    $inv1->getId() !== null && $inv1->getNumber() === null && !$inv1->isNumbered() && $invoiceRow($inv1->getId())['number'] === null && $inv1->documentName() === 'Rechnung (Entwurf vom 10.03.2026)'
    && $stateOf($inv1->getId()) === InvoiceState::Invoicing->value && !$inv1->isPosted()
    && $rangeOf('document.2603') === false && (string) $rangeOf('invoice') === '0' && (string) $rangeOf('credit-note') === '0' && $journalCount() === 0);
check('J2 totals: net 310.00, tax 23.46 (UN 22.68 + UR 0.78), 333.46 rounded to 333.45 — rounding −0.01 at the DOCUMENT level',
    $inv1->getNetTotal()->toDecimal() === '310.00' && $inv1->getTaxTotal()->toDecimal() === '23.46'
    && $inv1->getRounding()->toDecimal() === '-0.01' && $inv1->getGrossTotal()->toDecimal() === '333.45');
$read  = $readInvoice($inv1->getId());
$lines = $read->getLines();
check('J3 five lines in order — service, service, text, lump-sum — and the rounding line LAST on 3809 without a tax code',
    array_map(fn(InvoiceLine $l) => $l->type()->value, $lines) === ['service', 'service', 'text', 'lump-sum', 'rounding']
    && $lines[4]->getRevenueAccount() === '3809' && $lines[4]->getTaxCode() === null && $lines[4]->getAmount()->toDecimal() === '-0.01' && $lines[4]->getText() === 'Rundung');
check('J4 a service line: quantity 2.000, unit, unit price 50.00, amount 100.00, UN 810 with the LABEL snapshotted, account 3200, opaque origin, multi-line text kept',
    $lines[0]->getQuantity() === '2.000' && $lines[0]->getUnit() === 'Std.' && $lines[0]->getUnitPrice()?->toDecimal() === '50.00' && $lines[0]->getAmount()->toDecimal() === '100.00'
    && $lines[0]->getTaxCode() === 'UN' && $lines[0]->getTaxRate() === 810 && ($lines[0]->getTaxLabel() ?? '') !== '' && $lines[0]->getRevenueAccount() === '3200'
    && $lines[0]->getSourceType() === 'order' && $lines[0]->getSourceRef() === 'A-17' && str_contains($lines[0]->getText(), "\n"));
check('J5 1.5 h × 120.00 = 180.00; the lump sum carries no quantity; the text line no amount, code or account',
    $lines[1]->getAmount()->toDecimal() === '180.00' && $lines[3]->getQuantity() === null && $lines[3]->getAmount()->toDecimal() === '30.00'
    && $lines[2]->getAmount()->isZero() && $lines[2]->getTaxCode() === null && $lines[2]->getRevenueAccount() === null && $lines[2]->getUnitPrice() === null);
$taxes = $read->getTaxes();
check('J6 the tax summary per code, rounded ONCE: UN 810 on 280.00 = 22.68 (standard), UR 260 on 30.00 = 0.78 (reduced) — category and label snapshotted',
    count($taxes) === 2 && $taxes[0]->getTaxCode() === 'UN' && $taxes[0]->getTaxRate() === 810 && $taxes[0]->getBase()->toDecimal() === '280.00' && $taxes[0]->getTax()->toDecimal() === '22.68'
    && $taxes[0]->getTaxCategory() === 'standard' && $taxes[0]->getTaxLabel() !== ''
    && $taxes[1]->getTaxCode() === 'UR' && $taxes[1]->getTaxRate() === 260 && $taxes[1]->getBase()->toDecimal() === '30.00' && $taxes[1]->getTax()->toDecimal() === '0.78' && $taxes[1]->getTaxCategory() === 'reduced');
check('J7 the address snapshot is Müller\'s invoice address, the language the contact\'s, the party by id, the origin opaque',
    $read->getAddress()->getName() === 'Müller & Söhne AG' && $read->getAddress()->getStreet() === 'Bahnhofstrasse' && $read->getAddress()->getZip() === '8001' && $read->getAddress()->getCity() === 'Zürich'
    && $read->getAddress()->getCountry() === 'CH' && $read->getLanguage() === 'de' && $read->getContact()->getId() === $mid && $read->getSourceType() === 'order' && $read->getSourceRef() === 'A-17');
check('J7b … with the invoice address\'s e-mail and phone (2026-10-22) — where the document is e-mailed (addr_email / addr_phone)',
    $read->getAddress()->getEmail() === 'buchhaltung@mueller.ch' && $read->getAddress()->getPhone() === '044 000 00 10'
    && $db->fetchOne('SELECT addr_email FROM invoice WHERE id = ?', [$read->getId()]) === 'buchhaltung@mueller.ch');
check('J8 the terms AS APPLIED: net-30 → due 2026-04-09, no tiers, no text; CHF, no exchange rate, price mode net, service date kept',
    $read->getPaymentTermsCode() === 'net-30' && $read->getDueDate()->format('Y-m-d') === '2026-04-09' && $read->getDiscountTiers() === [] && $read->getTermsText() === null
    && $read->getCurrency() === 'CHF' && $read->getPriceMode() === 'net' && $read->getServiceFrom()->format('Y-m-d') === '2026-03-01' && $read->getServiceTo() === null);
check('J9 created by the named actor, not changed, no ledger reference, version 1, not a credit note',
    $read->getCreatedBy() === 'tester' && $read->getChangedBy() === null && $read->getLedgerEntryRef() === null && $read->getVersion() === 1 && $read->getCreditNoteOf() === null && !$read->isCreditNote());
$row = $invoiceRow($inv1->getId());
check('J10 the row: DECIMAL totals, the address in flat addr_* columns, the tiers as JSON, kind and state as strings',
    $row['gross_total'] === '333.45' && $row['rounding'] === '-0.01' && $row['addr_zip'] === '8001' && $row['addr_name'] === 'Müller & Söhne AG'
    && $row['discount_tiers'] === '[]' && $row['kind'] === 'invoice' && $row['state'] === 'invoicing' && $row['exchange_rate'] === null && $row['ledger_entry_ref'] === null);
check('J10b the line rows: quantity DECIMAL(12,3), the rounding line\'s account, positions 1–5, the text line without price',
    count($lineRows($inv1->getId())) === 5 && $lineRows($inv1->getId())[0]['quantity'] === '2.000' && $lineRows($inv1->getId())[4]['revenue_account'] === '3809'
    && $lineRows($inv1->getId())[2]['unit_price'] === null && array_map('intval', array_column($lineRows($inv1->getId()), 'position')) === [1, 2, 3, 4, 5]);

$inv2 = $service($emJ)->invoice($oneLine($mid, '2026-03-11', '1.000', '100.00'));
check('J11 a second draft of the month: no number either, the unique index admits both NULLs; 100.00 + 8.10 = 108.10 needs no rounding: NO rounding line, rounding 0.00',
    $inv2->getNumber() === null && count($inv2->getLines()) === 1 && $inv2->getRounding()->isZero() && $inv2->getGrossTotal()->toDecimal() === '108.10'
    && count($lineRows($inv2->getId())) === 1 && $rangeOf('document.2603') === false && (string) $rangeOf('invoice') === '0');
$qr8 = QrReferenceLayout::forDocument(1000, 26030002);
check('J11b DocumentNumber (pure, owner 2026-10-10): range document.YYMM by the invoice date; YYMM·10000 + n (the 3rd of March 2026 → 26030003); 0001 and 9999 the edges, the 10000th an OverflowException — never carried into the next month; a running number below 1 and a year outside 2000–2099 refused; the 8-digit number fits the QR reference (positions 17–26, zero-padded); isOfMonth() is gone with its one caller (the re-issue month rule, owner 2026-10-10)',
    DocumentNumber::range(day('2026-03-31')) === 'document.2603' && DocumentNumber::compose(day('2026-03-05'), 3) === 26030003
    && DocumentNumber::compose(day('2026-12-01'), 1) === 26120001 && DocumentNumber::compose(day('2026-12-31'), 9999) === 26129999
    && throws(fn() => DocumentNumber::compose(day('2026-12-01'), 10000), \OverflowException::class)
    && throws(fn() => DocumentNumber::compose(day('2026-12-01'), 0), \InvalidArgumentException::class)
    && throws(fn() => DocumentNumber::range(day('2100-01-01')), \InvalidArgumentException::class) && throws(fn() => DocumentNumber::range(day('1999-12-31')), \InvalidArgumentException::class)
    && !method_exists(DocumentNumber::class, 'isOfMonth')
    && QrReference::isValid($qr8) && substr($qr8, 10, 6) === '001000' && substr($qr8, 16, 10) === '0026030002');

echo "J. … line types, parent lines, negative quantities, discount, gross mode\n";
$emJ2 = $wireDi();
$inv3 = $service($emJ2)->invoice(InvoiceDraft::invoice($mid, day('2026-03-12'), day('2026-03-12'), 'CHF', [
    LineDraft::lumpSum('Paket Basis', chf('200.00'), 'UN', '3200')->beneath(
        LineDraft::service('Handbuch', '1.000', 'Stk.', chf('0.00'), 'UN', '3200'),
        LineDraft::text('Support während 12 Monaten inbegriffen'),
    ),
    LineDraft::service('Treuerabatt', '-1.000', null, chf('20.00'), 'UN', '3200'),
]));
$ls = $readInvoice($inv3->getId())->getLines();
check('J12 a priced line carries children at 0.00 (A-Pos, §13): positions 1–3, both children point at the parent, the parent and the rest at the top level',
    count($ls) === 5 && $ls[1]->getParentLine()?->getId() === $ls[0]->getId() && $ls[2]->getParentLine()?->getId() === $ls[0]->getId() && $ls[0]->getParentLine() === null
    && $ls[1]->getAmount()->isZero() && $ls[1]->getTaxCode() === 'UN' && $ls[1]->getTaxRate() === 810 && $ls[2]->type() === LineType::Text && $ls[3]->getParentLine() === null
    && (int) $lineRows($inv3->getId())[1]['parent_line_id'] === $ls[0]->getId());
check('J13 a negative quantity is a deduction: −1.000 × 20.00 = −20.00; net 180.00, tax 14.58, 194.58 → 194.60 (rounding +0.02, a rounding line)',
    $ls[3]->getQuantity() === '-1.000' && $ls[3]->getAmount()->toDecimal() === '-20.00' && $inv3->getNetTotal()->toDecimal() === '180.00' && $inv3->getTaxTotal()->toDecimal() === '14.58'
    && $inv3->getRounding()->toDecimal() === '0.02' && $inv3->getGrossTotal()->toDecimal() === '194.60' && $ls[4]->type() === LineType::Rounding && $ls[4]->getAmount()->toDecimal() === '0.02');

$inv4 = $service($emJ2)->invoice(InvoiceDraft::invoice($mid, day('2026-03-13'), day('2026-03-13'), 'CHF', [
    LineDraft::service('Lizenz', '3.000', 'Stk.', chf('100.00'), 'UN', '3200', discountPercent: 1000),
]));
check('J14 a 10 % discount (1000 hundredths): 3 × 100.00 − 30.00 = 270.00, tax 21.87, 291.87 → 291.85',
    $inv4->getLines()[0]->getDiscountPercent() === 1000 && $inv4->getLines()[0]->getAmount()->toDecimal() === '270.00' && $inv4->getTaxTotal()->toDecimal() === '21.87'
    && $inv4->getGrossTotal()->toDecimal() === '291.85' && $inv4->getRounding()->toDecimal() === '-0.02');

$inv5 = $service($emJ2)->invoice(InvoiceDraft::invoice($mid, day('2026-03-14'), day('2026-03-14'), 'CHF', [
    LineDraft::lumpSum('Pauschale inkl. MWST', chf('108.10'), 'UN', '3200'),
], priceMode: PriceMode::Gross));
check('J15 gross price mode: the line prints 108.10, the summary holds base 100.00 and tax 8.10, gross 108.10, mode stored',
    $inv5->getLines()[0]->getAmount()->toDecimal() === '108.10' && $inv5->getNetTotal()->toDecimal() === '100.00' && $inv5->getTaxTotal()->toDecimal() === '8.10'
    && $inv5->getGrossTotal()->toDecimal() === '108.10' && $inv5->getPriceMode() === 'gross' && $inv5->getTaxes()[0]->getBase()->toDecimal() === '100.00');

echo "J. … the group head (owner 2026-12-22, ADR-043 addendum 2026-12-22): a title, the lines beneath it, its sum at render, nothing stored\n";
// Previews only (InvoicingService::preview() writes nothing): the document counts of J30 and later stay as they were.
$svcG   = $service($wireDi());
$gLines = static fn(): array => [
    LineDraft::group("Montage\nim Erdgeschoss", code: 'G-1')->beneath(
        LineDraft::service('Monteur', '2.000', 'h', chf('50.00'), 'UN', '3200', discountPercent: 1000),
        LineDraft::text('inkl. Kleinmaterial'),
        LineDraft::lumpSum('Anfahrt', chf('25.50'), 'UN', '3200'),
    ),
    LineDraft::group('Hinweise'),
    LineDraft::service('Beratung', '1.000', 'h', chf('10.00'), 'UN', '3200'),
];
$gNet   = $svcG->preview(InvoiceDraft::invoice($mid, day('2026-03-14'), day('2026-03-14'), 'CHF', $gLines()));
$gGross = $svcG->preview(InvoiceDraft::invoice($mid, day('2026-03-14'), day('2026-03-14'), 'CHF', $gLines(), priceMode: PriceMode::Gross));
$gFlat  = $svcG->preview(InvoiceDraft::invoice($mid, day('2026-03-14'), day('2026-03-14'), 'CHF', [
    LineDraft::service('Monteur', '2.000', 'h', chf('50.00'), 'UN', '3200', discountPercent: 1000),
    LineDraft::text('inkl. Kleinmaterial'),
    LineDraft::lumpSum('Anfahrt', chf('25.50'), 'UN', '3200'),
    LineDraft::service('Beratung', '1.000', 'h', chf('10.00'), 'UN', '3200'),
]));
$gL     = array_values(array_filter($gNet->getLines(), fn($l) => $l->type() !== LineType::Rounding));
$gSums  = static fn(Invoice $d): array => array_map(static fn(array $t) => [$t['label'], $t['amount']->toDecimal()], \Z77\Module\Debtor\Invoicing\LineGroups::ofLines($d->getLines()));
check('JG1 LineType::Group (`group`, VARCHAR(12) — no migration): a top-level head with its title and code, amount 0.00, no quantity, price, tax or account, never posted; its priced and text lines BENEATH it; an empty group stands alone; a text line still takes no children (takesChildren())',
    array_map(fn($l) => $l->type()->value, $gL) === ['group', 'service', 'text', 'lump-sum', 'group', 'service']
    && $gL[0]->getParentLine() === null && $gL[1]->getParentLine() === $gL[0] && $gL[2]->getParentLine() === $gL[0] && $gL[3]->getParentLine() === $gL[0]
    && $gL[4]->getParentLine() === null && $gL[5]->getParentLine() === null
    && $gL[0]->getText() === "Montage\nim Erdgeschoss" && $gL[0]->getCode() === 'G-1' && $gL[0]->getAmount()->isZero() && $gL[0]->getQuantity() === null && $gL[0]->getUnitPrice() === null
    && $gL[0]->getTaxCode() === null && $gL[0]->getRevenueAccount() === null && !$gL[0]->posts() && !$gL[4]->posts()
    && LineType::Group->takesChildren() && LineType::Service->takesChildren() && LineType::LumpSum->takesChildren() && !LineType::Text->takesChildren() && !LineType::Group->isPriced());
check('JG2 the group\'s SUM at render (LineGroups::ofLines): the stored amounts of its lines after the line discount (2 × 50.00 − 10 % = 90.00, + 25.50; the text line 0.00) = 115.50, keyed by the position of its LAST line, labelled «Total» + the FIRST line of the title; the empty group has none',
    $gSums($gNet) === [4 => ['Total Montage', '115.50']] && \Z77\Module\Debtor\Invoicing\LineGroups::totalLabel("  Küche \nDetails") === 'Total Küche'
    && \Z77\Module\Debtor\Invoicing\LineGroups::totalLabel('') === 'Total');
check('JG3 … the document\'s totals, VAT and rounding are untouched: the same as the same lines without the groups (net 125.50); in GROSS mode the sum is the lines\' gross amounts (115.50 — no VAT taken out, no rounding) while the document extracts its VAT',
    $gNet->getNetTotal()->toDecimal() === $gFlat->getNetTotal()->toDecimal() && $gNet->getNetTotal()->toDecimal() === '125.50'
    && $gNet->getTaxTotal()->toDecimal() === $gFlat->getTaxTotal()->toDecimal() && $gNet->getGrossTotal()->toDecimal() === $gFlat->getGrossTotal()->toDecimal()
    && $gNet->getRounding()->toDecimal() === $gFlat->getRounding()->toDecimal()
    && $gSums($gGross) === [4 => ['Total Montage', '115.50']] && $gGross->getGrossTotal()->toDecimal() === '125.50' && $gGross->getNetTotal()->toDecimal() !== '125.50');
$gDraft = fn(LineDraft ...$lines) => InvoiceDraft::invoice($mid, day('2026-03-18'), day('2026-03-18'), 'CHF', array_merge($lines, [LineDraft::lumpSum('z', chf('1.00'), 'UN', '3200')]));
check('JG4 the rules on the server (InvoicingService, Rule 7) → line: a group beneath a priced line, a group beneath a group, a group with a price / a quantity / a tax code / an account, a group without a title, a PACKAGE beneath a group (a priced line with lines beneath it — one level); a group with priced and text lines passes (JG1)',
    $refusal(fn() => $svcG->preview($gDraft(LineDraft::lumpSum('a', chf('1.00'), 'UN', '3200')->beneath(LineDraft::group('g'))))) === InvoiceRefusedException::LINE
    && $refusal(fn() => $svcG->preview($gDraft(LineDraft::group('a')->beneath(LineDraft::group('g'))))) === InvoiceRefusedException::LINE
    && $refusal(fn() => $svcG->preview($gDraft(new LineDraft(LineType::Group, 'g', null, null, chf('1.00'))))) === InvoiceRefusedException::LINE
    && $refusal(fn() => $svcG->preview($gDraft(new LineDraft(LineType::Group, 'g', '1.000')))) === InvoiceRefusedException::LINE
    && $refusal(fn() => $svcG->preview($gDraft(new LineDraft(LineType::Group, 'g', taxCode: 'UN')))) === InvoiceRefusedException::LINE
    && $refusal(fn() => $svcG->preview($gDraft(new LineDraft(LineType::Group, 'g', revenueAccount: '3200')))) === InvoiceRefusedException::LINE
    && $refusal(fn() => $svcG->preview($gDraft(LineDraft::group('  ')))) === InvoiceRefusedException::LINE
    && $refusal(fn() => $svcG->preview($gDraft(LineDraft::group('g')->beneath(LineDraft::lumpSum('p', chf('1.00'), 'UN', '3200')->beneath(LineDraft::text('c')))))) === InvoiceRefusedException::LINE
    && str_contains((string) caught(fn() => $svcG->preview($gDraft(LineDraft::lumpSum('a', chf('1.00'), 'UN', '3200')->beneath(LineDraft::group('g')))), InvoiceRefusedException::class)?->getMessage(), 'eine Gruppe steht nie unter einer anderen Position')
    && str_contains((string) caught(fn() => $svcG->preview($gDraft(LineDraft::text('a')->beneath(LineDraft::text('b')))), InvoiceRefusedException::class)?->getMessage(), 'nur eine Position mit Preis oder eine Gruppe trägt Unterpositionen'));
check('JG5 … and the entity guards them once more: a group head with an amount, with an account, beneath another line; a child beneath a text line',
    throws(fn() => new InvoiceLine($gNet, 9, LineType::Group, null, 'g', null, null, null, 0, chf('1.00'), null, null, null, null, null, null), \LogicException::class)
    && throws(fn() => new InvoiceLine($gNet, 9, LineType::Group, null, 'g', null, null, null, 0, chf('0.00'), null, null, null, '3200', null, null), \LogicException::class)
    && throws(fn() => new InvoiceLine($gNet, 9, LineType::Group, $gL[5], 'g', null, null, null, 0, chf('0.00'), null, null, null, null, null, null), \LogicException::class)
    && throws(fn() => new InvoiceLine($gFlat, 9, LineType::Text, $gFlat->getLines()[1], 't', null, null, null, 0, chf('0.00'), null, null, null, null, null, null), \LogicException::class)
    && !throws(fn() => new InvoiceLine($gNet, 9, LineType::Text, $gL[4], 't', null, null, null, 0, chf('0.00'), null, null, null, null, null, null), \LogicException::class));
$gForm   = (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF'))->startFrom($gNet);
$gHeader = ['contact' => (string) $mid, 'invoice_date' => '2026-03-14', 'service_from' => '2026-03-14', 'price_mode' => 'net'];
$gPosted = (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF'))->fromPost($gHeader + ['rows' => $gForm->rows()])->toDraft();
$gBadForm = (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF'))->fromPost($gHeader + ['rows' => [
    ['type' => 'service', 'text' => 'a', 'quantity' => '1', 'price' => '1.00', 'tax_code' => 'UN', 'account' => '3200'],
    ['type' => 'group', 'child' => '1', 'text' => 'eingerückt'],
    ['type' => 'group', 'text' => 'mit Preis', 'price' => '5.00'],
    ['type' => 'group', 'text' => '', 'quantity' => '1'],
    ['type' => 'group', 'text' => '', 'code' => 'nur ein Code'],
]]);
$gBad    = $gBadForm->toDraft();
$gAdd    = (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF'))->startBlank(day('2026-03-14'), $mid, '');
$gAddOk  = $gAdd->applyOp('add-group');
$gCredit = (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF', InvoiceKind::CreditNote, $gNet))->startCreditNote(day('2026-03-20'));
$gCnDraft = (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF', InvoiceKind::CreditNote, $gNet))->fromPost($gHeader + ['invoice_date' => '2026-03-20', 'rows' => $gCredit->rows()], $gNet)->toDraft();
check('JG6 the invoice editor\'s form: «Gruppe» in InvoiceForm::TYPES; a document\'s group and its indented lines read back as rows and post back as the group with its three lines (an edit, a credit note prefilled from the invoice — the type and the lines carried through); an indented group, a group with a price, a group without a title are row errors (a group row with nothing but a code is an empty row, ignored like a text row); «+ Gruppe» without the script (op=add-group) appends one empty group row',
    \Z77\Module\Debtor\Ui\InvoiceForm::TYPES['group'] === 'Gruppe'
    && array_map(fn($r) => $r['type'] . ':' . $r['child'], array_slice($gForm->rows(), 0, 6)) === ['group:', 'service:1', 'text:1', 'lump-sum:1', 'group:', 'service:']
    && $gPosted !== null && $gPosted->lines[0]->type === LineType::Group && $gPosted->lines[0]->text === "Montage\nim Erdgeschoss" && $gPosted->lines[0]->code === 'G-1'
    && count($gPosted->lines[0]->children) === 3 && $gPosted->lines[1]->type === LineType::Group && $gPosted->lines[1]->children === []
    && $gCnDraft !== null && $gCnDraft->kind === InvoiceKind::CreditNote && $gCnDraft->lines[0]->type === LineType::Group && count($gCnDraft->lines[0]->children) === 3
    && $gBad === null && $gBadForm->rowError(1, 'child') === 'Eine Gruppe wird nicht eingerückt.' && $gBadForm->rowError(2, 'price') !== '' && $gBadForm->rowError(3, 'text') === 'Titel der Gruppe fehlt.' && $gBadForm->rowError(4, 'text') === ''
    && $gAddOk && $gAdd->rows()[count($gAdd->rows()) - 1]['type'] === 'group' && count($gAdd->rows()) === \Z77\Module\Debtor\Ui\InvoiceForm::ROWS_NEW + 1);

echo "J. … the rate by SERVICE date (ADR-041 decision 4)\n";
$inv6 = $service($emJ2)->invoice($standardDraft('2026-03-15', '2023-06-01'));
check('J16 a 2023 service invoiced in 2026 resolves the 2023 rates: UN 770 (280.00 → 21.56), UR 250 (30.00 → 0.75); 332.31 → 332.30',
    $inv6->getTaxes()[0]->getTaxRate() === 770 && $inv6->getTaxes()[0]->getTax()->toDecimal() === '21.56' && $inv6->getTaxes()[1]->getTaxRate() === 250 && $inv6->getTaxes()[1]->getTax()->toDecimal() === '0.75'
    && $inv6->getLines()[0]->getTaxRate() === 770 && $inv6->getTaxTotal()->toDecimal() === '22.31' && $inv6->getGrossTotal()->toDecimal() === '332.30'
    && $inv6->getServiceFrom()->format('Y-m-d') === '2023-06-01' && $inv6->getInvoiceDate()->format('Y-m-d') === '2026-03-15');
$inv6b = $service($emJ2)->invoice(InvoiceDraft::invoice($mid, day('2026-03-15'), day('2023-12-01'), 'CHF', [LineDraft::service('Abo', '1.000', 'Mt.', chf('100.00'), 'UN', '3400')], serviceTo: day('2024-02-29')));
check('J16b a service PERIOD is stored from–to; the rate resolves by its start (2023-12 → 7.7 %) — a period across a rate change is split into two documents by the source',
    $inv6b->getServiceTo()?->format('Y-m-d') === '2024-02-29' && $inv6b->getTaxes()[0]->getTaxRate() === 770);

echo "J. … the terms snapshot: tiers with their dates, the printed sentence in the document's language\n";
$emJ3 = $wireDi();
$disc = $emJ3->getRepository(PaymentTerms::class)->findByCode('disc-2-10');
$disc->setDocumentText(['de' => 'Zahlbar innert 30 Tagen, 2 % Skonto innert 10 Tagen.', 'fr' => 'Payable à 30 jours, 2 % d\'escompte à 10 jours.']);
(new DebtorMasterData($emJ3))->saveTerms($disc);
$emJ3 = $wireDi();
$inv7 = $service($emJ3)->invoice($standardDraft('2026-03-10', '2026-03-01', 'disc-2-10'));
check('J17 explicit terms disc-2-10: due 2026-04-09, ONE tier 10 days 2 % until 2026-03-20, the German sentence snapshotted',
    $inv7->getPaymentTermsCode() === 'disc-2-10' && $inv7->getDueDate()->format('Y-m-d') === '2026-04-09'
    && $inv7->getDiscountTiers() === [['days' => 10, 'percent' => 200, 'until' => '2026-03-20']]
    && $inv7->getTermsText() === 'Zahlbar innert 30 Tagen, 2 % Skonto innert 10 Tagen.');
$annaManaged = $emJ3->getRepository(Contact::class)->find($anna->getId());
(new ContactService($emJ3))->addAddress(new ContactAddress($annaManaged, 'main', new Address(['salutation' => 'Madame', 'first_name' => 'Anna', 'name' => 'Ébauche', 'street' => 'Rue du Lac', 'house_no' => '3', 'zip' => '1200', 'city' => 'Genève'])));
$emJ3 = $wireDi();
$inv8 = $service($emJ3)->invoice($oneLine($anna->getId(), '2026-03-16', '2.000', '60.00'));
check('J18 a French contact: the profile\'s terms (disc-2-10) apply, the sentence is the French one, the `main` address serves when there is no `invoice` one, the salutation is kept',
    $inv8->getLanguage() === 'fr' && $inv8->getPaymentTermsCode() === 'disc-2-10' && $inv8->getTermsText() === 'Payable à 30 jours, 2 % d\'escompte à 10 jours.'
    && $inv8->getAddress()->getCity() === 'Genève' && $inv8->getAddress()->getSalutation() === 'Madame' && $inv8->getAddress()->getFirstName() === 'Anna' && $inv8->getAddress()->getName() === 'Ébauche');
$itContact = new Contact(['kind' => 'organisation', 'company' => 'Ticino SA', 'language' => 'it']);
$itContact->addAddress(new ContactAddress($itContact, 'invoice', new Address(['name' => 'Ticino SA', 'street' => 'Via Nassa', 'house_no' => '1', 'zip' => '6900', 'city' => 'Lugano'])));
(new ContactService($emJ3))->save($itContact);
$itProfile = new DebtorProfile(['payment_terms_code' => 'disc-2-10']);
$itProfile->setContact($itContact);
(new DebtorProfileService($emJ3))->save($itProfile);
$emJ3 = $wireDi();
$inv9 = $service($emJ3)->invoice($oneLine($itContact->getId(), '2026-03-16', '1.000', '10.00'));
check('J19 a language without a text falls back to the DEFAULT language (it → de) — the resolver part 1 left out', $inv9->getLanguage() === 'it' && $inv9->getTermsText() === 'Zahlbar innert 30 Tagen, 2 % Skonto innert 10 Tagen.');

echo "J. … the snapshot is unaffected by later master-data changes\n";
$emJ4 = $wireDi();
$muellerLink = $emJ4->getRepository(ContactAddress::class)->findByContact($emJ4->getRepository(Contact::class)->find($mid))[0];
(new ContactService($emJ4))->saveAddress($muellerLink, ['type_code' => 'invoice'], ['name' => 'Müller & Söhne AG', 'street' => 'Seestrasse', 'house_no' => '99', 'zip' => '8002', 'city' => 'Zürich', 'country' => 'CH', 'email' => 'rechnung@mueller.ch']);
$net30 = $emJ4->getRepository(PaymentTerms::class)->findByCode('net-30');
$net30->setDueDays(20);
(new DebtorMasterData($emJ4))->saveTerms($net30);
$again = $readInvoice($inv1->getId());
check('J20 the contact moved and net-30 became 20 days — the issued document still shows Bahnhofstrasse 1, 8001 and is due on 2026-04-09',
    $again->getAddress()->getStreet() === 'Bahnhofstrasse' && $again->getAddress()->getZip() === '8001' && $again->getDueDate()->format('Y-m-d') === '2026-04-09'
    && $emJ4->getRepository(Contact::class)->find($mid)->getAddresses()[0]->getAddress()->getZip() === '8002');
$emJ5 = $wireDi();
$inv10 = $service($emJ5)->invoice($oneLine($mid, '2026-03-17', '1.000', '10.00'));
check('J21 … while a NEW document takes the changed data: Seestrasse 99, due in 20 days', $inv10->getAddress()->getStreet() === 'Seestrasse' && $inv10->getDueDate()->format('Y-m-d') === '2026-04-06');
check('J21b the e-mail follows the snapshot rule too (2026-10-22): the issued document keeps buchhaltung@, the new one takes rechnung@ — the phone unchanged on both',
    $again->getAddress()->getEmail() === 'buchhaltung@mueller.ch' && $inv10->getAddress()->getEmail() === 'rechnung@mueller.ch'
    && $again->getAddress()->getPhone() === '044 000 00 10' && $inv10->getAddress()->getPhone() === '044 000 00 10');

echo "J. … refusals — no number consumed, nothing written\n";
$emJ6    = $wireDi();
$before  = (string) $rangeOf('document.2603');   // '' — a draft draws nothing (owner 2026-10-10); every refused draft below is dated March 2026
$svc     = $service($emJ6);
$lonely  = new Contact(['kind' => 'person', 'first_name' => 'Ohne', 'last_name' => 'Profil', 'language' => 'de']);
(new ContactService($emJ6))->save($lonely);
check('J22 an unknown contact → contact-unknown; an inactive one → contact-inactive; one without a profile → no-debtor-profile; one without an address → no-address',
    $refusal(fn() => $svc->invoice($oneLine(999999, '2026-03-18', '1.000', '10.00'))) === InvoiceRefusedException::CONTACT_UNKNOWN
    && $refusal(fn() => $svc->invoice($oneLine($retired->getId(), '2026-03-18', '1.000', '10.00'))) === InvoiceRefusedException::CONTACT_INACTIVE
    && $refusal(fn() => $svc->invoice($oneLine($lonely->getId(), '2026-03-18', '1.000', '10.00'))) === InvoiceRefusedException::NO_DEBTOR_PROFILE
    && $refusal(fn() => $svc->invoice($oneLine($thirdContact->getId(), '2026-03-18', '1.000', '10.00'))) === InvoiceRefusedException::NO_ADDRESS);
check('J23 EUR → currency (Q6: base currency only); a period ending before it starts → dates; no lines → no-lines',
    $refusal(fn() => $svc->invoice(InvoiceDraft::invoice($mid, day('2026-03-18'), day('2026-03-18'), 'EUR', [LineDraft::text('x')]))) === InvoiceRefusedException::CURRENCY
    && $refusal(fn() => $svc->invoice(InvoiceDraft::invoice($mid, day('2026-03-18'), day('2026-03-18'), 'CHF', [LineDraft::text('x')], serviceTo: day('2026-03-17')))) === InvoiceRefusedException::DATES
    && $refusal(fn() => $svc->invoice(InvoiceDraft::invoice($mid, day('2026-03-18'), day('2026-03-18'), 'CHF', []))) === InvoiceRefusedException::NO_LINES);
$draftWith = fn(LineDraft ...$lines) => InvoiceDraft::invoice($mid, day('2026-03-18'), day('2026-03-18'), 'CHF', $lines);
check('J24 line rules → line: a priced line without tax code / without account / with a bad quantity, a lump sum with a quantity, a text line with a price, a drafted rounding line, a child with children, children under a text line, a 101 % discount',
    $refusal(fn() => $svc->invoice($draftWith(LineDraft::service('x', '1.000', null, chf('1.00'), '', '3200')))) === InvoiceRefusedException::LINE
    && $refusal(fn() => $svc->invoice($draftWith(LineDraft::service('x', '1.000', null, chf('1.00'), 'UN', 'bank')))) === InvoiceRefusedException::LINE
    && $refusal(fn() => $svc->invoice($draftWith(LineDraft::service('x', '1.5555', null, chf('1.00'), 'UN', '3200')))) === InvoiceRefusedException::LINE
    && $refusal(fn() => $svc->invoice($draftWith(new LineDraft(LineType::LumpSum, 'x', '2.000', null, chf('1.00'), 0, 'UN', '3200')))) === InvoiceRefusedException::LINE
    && $refusal(fn() => $svc->invoice($draftWith(new LineDraft(LineType::Text, 'x', null, null, chf('1.00'))))) === InvoiceRefusedException::LINE
    && $refusal(fn() => $svc->invoice($draftWith(new LineDraft(LineType::Rounding, 'Rundung')))) === InvoiceRefusedException::LINE
    && $refusal(fn() => $svc->invoice($draftWith(LineDraft::lumpSum('a', chf('1.00'), 'UN', '3200')->beneath(LineDraft::text('b')->beneath(LineDraft::text('c')))))) === InvoiceRefusedException::LINE
    && $refusal(fn() => $svc->invoice($draftWith(LineDraft::text('a')->beneath(LineDraft::text('b'))))) === InvoiceRefusedException::LINE
    && $refusal(fn() => $svc->invoice($draftWith(LineDraft::lumpSum('a', chf('1.00'), 'UN', '3200', discountPercent: 10100)))) === InvoiceRefusedException::LINE);
check('J25 an unknown tax code → tax-code-unknown; a service date before the seed (2017) → no-tax-rate — never a silent 0 %',
    $refusal(fn() => $svc->invoice($draftWith(LineDraft::lumpSum('a', chf('1.00'), 'XX', '3200')))) === InvoiceRefusedException::TAX_CODE_UNKNOWN
    && $refusal(fn() => $svc->invoice(InvoiceDraft::invoice($mid, day('2026-03-18'), day('2017-06-01'), 'CHF', [LineDraft::lumpSum('a', chf('1.00'), 'UN', '3200')]))) === InvoiceRefusedException::NO_TAX_RATE);
check('J26 a GROUP account (32) and an unknown account → account-not-postable (the soft check against financial)',
    $refusal(fn() => $svc->invoice($draftWith(LineDraft::lumpSum('a', chf('1.00'), 'UN', '32')))) === InvoiceRefusedException::ACCOUNT_NOT_POSTABLE
    && $refusal(fn() => $svc->invoice($draftWith(LineDraft::lumpSum('a', chf('1.00'), 'UN', '9999999')))) === InvoiceRefusedException::ACCOUNT_NOT_POSTABLE);
check('J26b a postable account that is not of type «Ertrag» (1020 asset, 4200 expense) → account-not-revenue (owner 2026-10-10); 6950 / 8100 (revenue outside class 3) pass the check',
    $refusal(fn() => $svc->invoice($draftWith(LineDraft::lumpSum('a', chf('1.00'), 'UN', '1020')))) === InvoiceRefusedException::ACCOUNT_NOT_REVENUE
    && $refusal(fn() => $svc->invoice($draftWith(LineDraft::lumpSum('a', chf('1.00'), 'UN', '4200')))) === InvoiceRefusedException::ACCOUNT_NOT_REVENUE
    && str_contains((string) caught(fn() => $svc->invoice($draftWith(LineDraft::lumpSum('a', chf('1.00'), 'UN', '1020'))), InvoiceRefusedException::class)?->getMessage(), 'kein Ertragskonto')
    && $refusal(fn() => $svc->invoice($draftWith(LineDraft::lumpSum('a', chf('1.00'), 'UN', '6950'), LineDraft::lumpSum('b', chf('1.00'), 'UN', '8100'), LineDraft::lumpSum('c', chf('1.00'), 'UN', '1020')))) === InvoiceRefusedException::ACCOUNT_NOT_REVENUE
    && str_contains((string) caught(fn() => $svc->invoice($draftWith(LineDraft::lumpSum('a', chf('1.00'), 'UN', '6950'), LineDraft::lumpSum('c', chf('1.00'), 'UN', '1020'))), InvoiceRefusedException::class)?->getMessage(), 'Position 2'));
check('J26c a revenue account NOT «auf Belegen wählbar» (3800 / 3805 / 3809, the KMU revenue deductions — owner 2026-10-12) → account-not-selectable, naming the position and the flag; 3200 next to it passes',
    $refusal(fn() => $svc->invoice($draftWith(LineDraft::lumpSum('a', chf('1.00'), 'UN', '3800')))) === InvoiceRefusedException::ACCOUNT_NOT_SELECTABLE
    && $refusal(fn() => $svc->invoice($draftWith(LineDraft::lumpSum('a', chf('1.00'), 'UN', '3805')))) === InvoiceRefusedException::ACCOUNT_NOT_SELECTABLE
    && str_contains((string) caught(fn() => $svc->invoice($draftWith(LineDraft::lumpSum('a', chf('1.00'), 'UN', '3200'), LineDraft::lumpSum('b', chf('1.00'), 'UN', '3809'))), InvoiceRefusedException::class)?->getMessage(), 'Position 2: Konto 3809 ist im Kontenplan nicht «auf Belegen wählbar»'));
check('J27 an invoice whose total is negative → negative-total (that is a credit note)',
    $refusal(fn() => $svc->invoice($draftWith(LineDraft::service('Rückvergütung', '-1.000', null, chf('100.00'), 'UN', '3200')))) === InvoiceRefusedException::NEGATIVE_TOTAL);
check('J28 a credit note against a document still `invoicing` → credit-note-target (it is re-invoiced, not credited); against an unknown one, or an invoice naming a target → the same',
    $refusal(fn() => $svc->invoice(InvoiceDraft::creditNote($inv2->getId(), $mid, day('2026-03-18'), 'CHF', [LineDraft::lumpSum('a', chf('1.00'), 'UN', '3200')]))) === InvoiceRefusedException::CREDIT_NOTE_TARGET
    && $refusal(fn() => $svc->invoice(InvoiceDraft::creditNote(999999, $mid, day('2026-03-18'), 'CHF', [LineDraft::lumpSum('a', chf('1.00'), 'UN', '3200')]))) === InvoiceRefusedException::CREDIT_NOTE_TARGET
    && $refusal(fn() => $svc->invoice(new InvoiceDraft(InvoiceKind::Invoice, $mid, day('2026-03-18'), day('2026-03-18'), null, 'CHF', PriceMode::Net, null, null, [LineDraft::text('x')], null, null, $inv2->getId()))) === InvoiceRefusedException::CREDIT_NOTE_TARGET);
check('J28b an INVOICE without a service date → dates (the rate resolves by it); a credit note may leave it out (it takes the invoice\'s — L17c)',
    $refusal(fn() => $svc->invoice(new InvoiceDraft(InvoiceKind::Invoice, $mid, day('2026-03-18'), null, null, 'CHF', PriceMode::Net, null, null, [LineDraft::text('x')]))) === InvoiceRefusedException::DATES);
(new VatMasterData($emJ6))->setActive($emJ6->getRepository(TaxCode::class)->findByCode('US'), false);
(new DebtorMasterData($emJ6))->setTermsActive($emJ6->getRepository(PaymentTerms::class)->findByCode('net-30'), false);
$emJ7 = $wireDi();
$svc7 = $service($emJ7);
check('J29 the reference rule for a NEW document: a deactivated tax code → tax-code-inactive',
    $refusal(fn() => $svc7->invoice(InvoiceDraft::invoice($mid, day('2026-03-18'), day('2026-03-18'), 'CHF', [LineDraft::lumpSum('Übernachtung', chf('1.00'), 'US', '3200')], paymentTermsCode: 'disc-2-10'))) === InvoiceRefusedException::TAX_CODE_INACTIVE);
check('J29b … the profile\'s deactivated terms → terms-inactive (the debtor is corrected first); unknown terms → terms-unknown',
    $refusal(fn() => $svc7->invoice($oneLine($mid, '2026-03-18', '1.000', '10.00'))) === InvoiceRefusedException::TERMS_INACTIVE
    && $refusal(fn() => $svc7->invoice($standardDraft('2026-03-18', '2026-03-18', 'ghost'))) === InvoiceRefusedException::TERMS_UNKNOWN);
(new VatMasterData($emJ7))->setActive($emJ7->getRepository(TaxCode::class)->findByCode('US'), true);
(new DebtorMasterData($emJ7))->setTermsActive($emJ7->getRepository(PaymentTerms::class)->findByCode('net-30'), true);
check('J30 after every refusal: the range stands where it stood, no document and no journal entry was written',
    (string) $rangeOf('document.2603') === $before && $count('invoice') === 11 && $journalCount() === 0 && !$wireDi()->getTransaction(Invoice::class)->isOpen());


// ── K. reinvoice() ───────────────────────────────────────────────────────

echo "K. reinvoice(): still no number, a new snapshot, the version bumped — still nothing posted\n";
$emK = $wireDi();
$re  = $service($emK)->reinvoice($inv1->getId(), 1, InvoiceDraft::invoice($mid, day('2026-03-15'), day('2026-03-01'), 'CHF', [
    LineDraft::service('Beratung, korrigiert', '3.000', 'Std.', chf('50.00'), 'UN', '3200'),
]));
check('K1 still no number; new date, ONE line, 150.00 + 12.15 = 162.15 (no rounding), version 2, changed by tester; nothing posted, no number drawn',
    $re->getNumber() === null && $re->getId() === $inv1->getId() && $re->getInvoiceDate()->format('Y-m-d') === '2026-03-15' && count($re->getLines()) === 1
    && $re->getGrossTotal()->toDecimal() === '162.15' && $re->getRounding()->isZero() && $re->getVersion() === 2 && $re->getChangedBy() === 'tester'
    && $journalCount() === 0 && (string) $rangeOf('document.2603') === $before);
check('K2 the old lines and tax rows are GONE (orphan removal), the new ones there', count($lineRows($inv1->getId())) === 1 && count($taxRows($inv1->getId())) === 1 && $taxRows($inv1->getId())[0]['tax_amount'] === '12.15');
check('K3 the snapshot moved with it: the address is the CURRENT one now (Seestrasse), the due date follows the new invoice date',
    $readInvoice($inv1->getId())->getAddress()->getStreet() === 'Seestrasse' && $readInvoice($inv1->getId())->getDueDate()->format('Y-m-d') === '2026-04-04');
$emK2 = $wireDi();
check('K4 a STALE version (1) is refused — another writer was first (InvoiceConflictException); an unknown id the same way',
    caught(fn() => $service($emK2)->reinvoice($inv1->getId(), 1, $oneLine($mid, '2026-03-15', '1.000', '10.00')), InvoiceConflictException::class)?->expectedVersion === 1
    && throws(fn() => $service($wireDi())->reinvoice(999999, 1, $oneLine($mid, '2026-03-15', '1.000', '10.00')), InvoiceConflictException::class));
check('K5 the kind is immutable: re-issuing an invoice as a credit note → kind-changed',
    $refusal(fn() => $service($wireDi())->reinvoice($inv1->getId(), 2, InvoiceDraft::creditNote($inv2->getId(), $mid, day('2026-03-15'), 'CHF', [LineDraft::lumpSum('a', chf('1.00'), 'UN', '3200')]))) === InvoiceRefusedException::KIND_CHANGED);
check('K6 a refused re-issue leaves the document as it was (version 2, one line)', $readInvoice($inv1->getId())->getVersion() === 2 && count($lineRows($inv1->getId())) === 1);
$movedTo = $service($wireDi())->reinvoice($inv10->getId(), 1, $oneLine($mid, '2026-04-17', '1.000', '10.00'));
check('K7 a draft has no number, so a re-issue may move it into another MONTH (the rule of cf8abc3 is gone, owner 2026-10-10): inv10 March → April, still unnumbered, no range; an invoice date in 2100 → dates (two-digit year of the number to come), no range created',
    $movedTo->getInvoiceDate()->format('Y-m-d') === '2026-04-17' && $movedTo->getNumber() === null && $movedTo->getVersion() === 2
    && $refusal(fn() => $service($wireDi())->invoice($oneLine($mid, '2100-01-05', '1.000', '10.00'))) === InvoiceRefusedException::DATES
    && (int) $db->fetchOne("SELECT COUNT(*) FROM number_range WHERE name LIKE 'document.%'") === 0);


// ── L. finalize() and the accounting port ────────────────────────────────

echo "L. finalize(): posted once through the port, state final, the posting shape, the open amount\n";
$emL = $wireDi();
$svc = $service($emL);
check('L0 an `invoicing` document has NO open amount yet (plan §6.2)', $svc->openAmount($emL->getRepository(Invoice::class)->find($inv1->getId()))->isZero());
$staleBefore = $journalCount();
check('L0b finalize() with a STALE version (1 — the document is at 2 since K1) → InvoiceConflictException, nothing posted, still invoicing',
    caught(fn() => $service($wireDi())->finalize([['id' => $inv1->getId(), 'version' => 1]]), InvoiceConflictException::class)?->expectedVersion === 1
    && $journalCount() === $staleBefore && $stateOf($inv1->getId()) === 'invoicing');
check('L0c finalize() refuses a bare id — it takes {id, version} pairs (DEBTOR-FINAL-001)', throws(fn() => $service($wireDi())->finalize([$inv1->getId()]), \InvalidArgumentException::class));
// A draft saved before the revenue rule (owner 2026-10-10) — its line written past the service in SQL.
$db->executeStatement("UPDATE invoice_line SET revenue_account = '1020' WHERE invoice_id = ? AND revenue_account = '3200'", [$inv1->getId()]);
$e = caught(fn() => $service($wireDi())->finalize([$at($inv1->getId())]), InvoiceRefusedException::class);
check('L0d the booking print re-checks the STORED lines: a draft line on 1020 → account-not-revenue, the message names the document and «kein Ertragskonto»; nothing posted, no number, still invoicing',
    $e?->reason === InvoiceRefusedException::ACCOUNT_NOT_REVENUE && str_contains($e->getMessage(), 'Entwurf') && str_contains($e->getMessage(), 'kein Ertragskonto')
    && $journalCount() === $staleBefore && $stateOf($inv1->getId()) === 'invoicing' && $invoiceRow($inv1->getId())['number'] === null);
// The same draft on a revenue account switched off «auf Belegen wählbar» (owner 2026-10-12).
$db->executeStatement("UPDATE invoice_line SET revenue_account = '3800' WHERE invoice_id = ? AND revenue_account = '1020'", [$inv1->getId()]);
$e = caught(fn() => $service($wireDi())->finalize([$at($inv1->getId())]), InvoiceRefusedException::class);
check('L0e the booking print refuses a stored line on 3800 (revenue, not «auf Belegen wählbar») → account-not-selectable naming the document; nothing posted, still invoicing',
    $e?->reason === InvoiceRefusedException::ACCOUNT_NOT_SELECTABLE && str_contains($e->getMessage(), 'Entwurf')
    && $journalCount() === $staleBefore && $stateOf($inv1->getId()) === 'invoicing' && $invoiceRow($inv1->getId())['number'] === null);
$db->executeStatement("UPDATE invoice_line SET revenue_account = '3200' WHERE invoice_id = ? AND revenue_account = '3800'", [$inv1->getId()]);
$done = $svc->finalize([$at($inv1->getId())]);
$f1   = $done[0];
check('L1 the BOOKING PRINT (owner 2026-10-10): the number drawn now — 26030001, the first of document.2603 (the month of the invoice date 2026-03-15) —, final, ledger reference 2026/1, ONE journal entry, the actor stamped, version bumped ONCE (number and state in one update)',
    count($done) === 1 && $f1->isPosted() && $f1->getNumber() === 26030001 && (int) $invoiceRow($inv1->getId())['number'] === 26030001 && (string) $rangeOf('document.2603') === '1'
    && $stateOf($inv1->getId()) === InvoiceState::Final->value && $f1->getLedgerEntryRef() === '2026/1' && $journalCount() === 1 && $f1->getChangedBy() === 'tester' && $f1->getVersion() === 3);
$jl = $entryLines('2026/1');
check('L2 the posting shape: 1100 DEBIT 162.15 | 3200 CREDIT 150.00 with UN 810, base 150.00, tax 12.15 (the net line) | 2200 CREDIT 12.15 (VAT by category); Σ debit = Σ credit',
    count($jl) === 3
    && $jl[0]['account_number'] === '1100' && $jl[0]['debit'] === '162.15' && $jl[0]['tax_code'] === null
    && $jl[1]['account_number'] === '3200' && $jl[1]['credit'] === '150.00' && $jl[1]['tax_code'] === 'UN' && (int) $jl[1]['tax_rate'] === 810 && $jl[1]['tax_base'] === '150.00' && $jl[1]['tax_amount'] === '12.15' && $jl[1]['text'] === 'Beratung, korrigiert'
    && $jl[2]['account_number'] === '2200' && $jl[2]['credit'] === '12.15' && $jl[2]['tax_code'] === null
    && $sumOf($jl, 'debit')->equals($sumOf($jl, 'credit')) && $sumOf($jl, 'debit')->toDecimal() === '162.15');
$e1 = $entryRow('2026/1');
check('L3 the entry is GENERATED, dated the invoice date, origin invoice / 26030001 (opaque), key invoice:{id}:final, text names document and party, author tester',
    $e1['kind'] === 'generated' && $e1['entry_date'] === '2026-03-15' && $e1['source_type'] === 'invoice' && $e1['source_ref'] === '26030001'
    && $e1['idempotency_key'] === 'invoice:' . $inv1->getId() . ':final' && $e1['text'] === 'Rechnung 26030001 · Müller & Söhne AG' && $e1['created_by'] === 'tester');
check('L4 the open amount of the final invoice is its gross', $svc->openAmount($f1)->toDecimal() === '162.15');
$emL2 = $wireDi();
check('L5 finalize TWICE is refused (not-invoicing), not silently accepted — and nothing was posted again',
    $refusal(fn() => $service($emL2)->finalize([$at($inv1->getId())])) === InvoiceRefusedException::NOT_INVOICING && $journalCount() === 1);
check('L6 a final document is immutable: reinvoice → not-invoicing, the row unchanged (version 3, one line)',
    $refusal(fn() => $service($wireDi())->reinvoice($inv1->getId(), 3, $oneLine($mid, '2026-03-15', '1.000', '10.00'))) === InvoiceRefusedException::NOT_INVOICING
    && $readInvoice($inv1->getId())->getVersion() === 3 && count($lineRows($inv1->getId())) === 1);
$finalEntity   = $readInvoice($inv1->getId());
$blankSnapshot = (new \ReflectionClass(\Z77\Module\Debtor\Invoicing\DocumentSnapshot::class))->newInstanceWithoutConstructor();
check('L7 the ENTITY refuses as well, not only the service: post(), markIssued() and reissue() on a final document throw (ADR-054: post() only from `issued`)',
    throws(fn() => $finalEntity->post(null, null, 'x', new \DateTimeImmutable()), \LogicException::class)
    && throws(fn() => $finalEntity->markIssued('abc', 'x', new \DateTimeImmutable()), \LogicException::class)
    && throws(fn() => $finalEntity->reissue($blankSnapshot, [], [], \Z77\Module\Debtor\Entities\PaymentSnapshot::none(), 'x', new \DateTimeImmutable()), \LogicException::class));
check('L8 a batch naming an unknown id → not-found; an empty batch does nothing; a credit note at 0.00 against the final invoice → negative-total (it must be positive)',
    $refusal(fn() => $service($wireDi())->finalize([['id' => 999999, 'version' => 1]])) === InvoiceRefusedException::NOT_FOUND && $service($wireDi())->finalize([]) === []
    && $refusal(fn() => $service($wireDi())->invoice(InvoiceDraft::creditNote($inv1->getId(), $mid, day('2026-03-18'), 'CHF', [LineDraft::text('nichts')]))) === InvoiceRefusedException::NEGATIVE_TOTAL);

echo "L. … a batch where one document fails rolls back WHOLE — no state, no number, no entry\n";
$emL3  = $wireDi();
$inv11 = $service($emL3)->invoice($oneLine($mid, '2027-03-01', '1.000', '10.00'));   // no fiscal year covers 2027
$emL4  = $wireDi();
$rangeBefore = (string) $rangeOf('journal-entry.2026');
$e = caught(fn() => $service($emL4)->finalize([$at($inv2->getId()), $at($inv11->getId())]), AccountingRefusedException::class);
check('L9 the ledger refuses the second document (no-fiscal-year) through the port — AccountingRefusedException with financial\'s reason and exception behind it',
    $e instanceof AccountingRefusedException && $e->reason === 'no-fiscal-year' && $e->getPrevious() !== null && str_contains($e->getMessage(), '2027'));
check('L10 … and the FIRST document of the batch is still invoicing WITHOUT a number — the numbers drawn for the batch rolled back with it (document.2603 still 1, document.2703 at 0) —, the journal range untouched, no entry written, no unit of work open',
    $stateOf($inv2->getId()) === 'invoicing' && $readInvoice($inv2->getId())->getLedgerEntryRef() === null && $invoiceRow($inv2->getId())['number'] === null
    && (string) $rangeOf('document.2603') === '1' && (string) $rangeOf('document.2703') === '0'
    && (string) $rangeOf('journal-entry.2026') === $rangeBefore && $journalCount() === 1 && !$wireDi()->getTransaction(Invoice::class)->isOpen());

echo "L. … NullAccountingGateway and the gateway selection by config\n";
$emL5 = $wireDi();
$null = new InvoicingService($emL5, 'tester', new NullAccountingGateway($emL5, 'tester'));
$null->finalize([$at($inv2->getId())]);
check('L11 with the Null gateway finalize() works and posts NOTHING: final, numbered 26030002 (gapless after the refused batch), ledger reference null, no entry, open amount = gross',
    $readInvoice($inv2->getId())->isPosted() && $readInvoice($inv2->getId())->getNumber() === 26030002 && $readInvoice($inv2->getId())->getLedgerEntryRef() === null && $journalCount() === 1
    && $null->openAmount($readInvoice($inv2->getId()))->toDecimal() === '108.10');
check('L12 the package config names the ledger gateway, and fromConfig() builds it while financial is registered',
    DI::getModuleManager()->getModuleConfig('debtor')?->get('accountingGateway') === LedgerAccountingGateway::class
    && AccountingGateways::fromConfig($emL5, 'tester') instanceof LedgerAccountingGateway);
$writeModules(false);
$rm($base . '/var/cache');
$emNoFin = $wireDi();
check('L13 with financial UNREGISTERED the default gateway refuses to run (AccountingUnavailableException) — never a silent «books nothing»',
    throws(fn() => AccountingGateways::fromConfig($emNoFin, 'tester'), AccountingUnavailableException::class)
    && throws(fn() => new LedgerAccountingGateway($emNoFin, 'tester'), AccountingUnavailableException::class));
$writeModules(true);
$rm($base . '/var/cache');
$fullConfig = fn(string $gateway) => "<?php return ['viewArea' => false, 'doctrineEntities' => [\\Z77\\Module\\Debtor\\Entities\\DebtorProfile::class, \\Z77\\Module\\Debtor\\Entities\\Invoice::class, \\Z77\\Module\\Debtor\\Entities\\InvoiceLine::class, \\Z77\\Module\\Debtor\\Entities\\InvoiceTax::class], {$gateway}];";
$emOv = $writeOverride($fullConfig("'accountingGateway' => \\Z77\\Module\\Debtor\\Accounting\\NullAccountingGateway::class"));
check('L14 a project override naming NullAccountingGateway selects it', AccountingGateways::fromConfig($emOv, 'tester') instanceof NullAccountingGateway);
$emOv = $writeOverride($fullConfig("'x' => 1"));
check('L15 a missing key fails loudly (UnexpectedValueException — BOOT-CONFIG-001: an override carries the full config)', throws(fn() => AccountingGateways::fromConfig($emOv, 'tester'), \UnexpectedValueException::class));
$emOv = $writeOverride($fullConfig("'accountingGateway' => 'Nope\\\\Gateway'"));
$unknownClass = throws(fn() => AccountingGateways::fromConfig($emOv, 'tester'), AccountingUnavailableException::class);
$emOv = $writeOverride($fullConfig("'accountingGateway' => \\Z77\\Module\\Debtor\\Services\\DebtorAccounts::class"));
check('L16 an unknown class, or one that is no gateway → AccountingUnavailableException',
    $unknownClass && throws(fn() => AccountingGateways::fromConfig($emOv, 'tester'), AccountingUnavailableException::class));
$emL6 = $writeOverride(null);

echo "L. … the credit note: the only correction of a final document, the mirrored posting, the open amount\n";
$svcC = $service($emL6);
$marchBefore = (int) $rangeOf('document.2603');
$cn   = $svcC->invoice(InvoiceDraft::creditNote($inv1->getId(), $mid, day('2026-03-20'), 'CHF', [
    LineDraft::service('Beratung — 1 Std. zu viel verrechnet', '1.000', 'Std.', chf('50.00'), 'UN', '3200'),
]));
check('L17 a credit note against the FINAL invoice: a DRAFT without a number (no range touched), lines AS PRINTED (50.00 + 4.05 = 54.05), state invoicing, references the invoice',
    $cn->isCreditNote() && $cn->kind() === InvoiceKind::CreditNote && $cn->getNumber() === null && $cn->getCreditNoteOf()?->getId() === $inv1->getId() && !$cn->isPosted()
    && $cn->getGrossTotal()->toDecimal() === '54.05' && $cn->getLines()[0]->getAmount()->toDecimal() === '50.00' && (int) $rangeOf('document.2603') === $marchBefore
    && (string) $rangeOf('credit-note') === '0' && $cn->documentName() === 'Gutschrift (Entwurf vom 20.03.2026)');
check('L17b … its service dates are the INVOICE\'s (2026-03-01, none) — not the credit note\'s own date', $cn->getServiceFrom()->format('Y-m-d') === '2026-03-01' && $cn->getServiceTo() === null);
check('L17b2 … a NEW document, it snapshots the customer\'s invoice address as it reads NOW — with its e-mail and phone (2026-10-22), stored in addr_email',
    $cn->getAddress()->getEmail() === 'rechnung@mueller.ch' && $cn->getAddress()->getPhone() === '044 000 00 10'
    && $db->fetchOne('SELECT addr_email FROM invoice WHERE id = ?', [$cn->getId()]) === 'rechnung@mueller.ch');
check('L18 … while it is invoicing the invoice\'s open amount is unchanged', $svcC->openAmount($emL6->getRepository(Invoice::class)->find($inv1->getId()))->toDecimal() === '162.15');
$svcC->finalize([$at($cn->getId())]);
check('L18b … its booking print gives it the NEXT number of the ONE series in its month (document.2603, the invoices\' range — the credit-note range untouched)',
    $cn->getNumber() === 26030000 + $marchBefore + 1 && (int) $rangeOf('document.2603') === $marchBefore + 1 && (string) $rangeOf('credit-note') === '0' && $cn->documentName() === 'Gutschrift ' . $cn->getNumber());

echo "L. … the credit note follows the rate of the ORIGINAL supply (review 2026-09-23, ADR-041 decision 4)\n";
$emL6b = $wireDi();
$service($emL6b)->finalize([$at($inv6->getId())]);   // the 2023 service (UN 7.7 %, UR 2.5 %) invoiced in 2026
$emL6c = $wireDi();
$cn2023 = $service($emL6c)->invoice(InvoiceDraft::creditNote($inv6->getId(), $mid, day('2026-04-10'), 'CHF', [
    LineDraft::service('Beratung 2023, Teilgutschrift', '1.000', 'Std.', chf('50.00'), 'UN', '3200'),
]));
check('L17c a credit note issued in 2026 against the 2023 invoice takes the invoice\'s service date and resolves 7.7 %: tax 3.85, not 4.05',
    $cn2023->getServiceFrom()->format('Y-m-d') === '2023-06-01' && $cn2023->getTaxes()[0]->getTaxRate() === 770 && $cn2023->getTaxes()[0]->getTax()->toDecimal() === '3.85'
    && $cn2023->getLines()[0]->getTaxRate() === 770);
check('L17d … a credit note that names its OWN service date in 2026 (8.1 % against the invoice\'s 7.7 %) → credit-note-rate, the message names both rates',
    (function () use ($service, $wireDi, $inv6, $mid): bool {
        $e = caught(fn() => $service($wireDi())->invoice(InvoiceDraft::creditNote($inv6->getId(), $mid, day('2026-04-10'), 'CHF',
            [LineDraft::service('x', '1.000', 'Std.', chf('50.00'), 'UN', '3200')], serviceFrom: day('2026-04-10'))), InvoiceRefusedException::class);
        return $e?->reason === InvoiceRefusedException::CREDIT_NOTE_RATE && str_contains($e->getMessage(), '8.1 %') && str_contains($e->getMessage(), '7.7 %');
    })());
$ownDate = $service($wireDi())->invoice(InvoiceDraft::creditNote($inv6->getId(), $mid, day('2026-04-10'), 'CHF',
    [LineDraft::service('x', '1.000', 'Std.', chf('10.00'), 'UN', '3200'), LineDraft::lumpSum('Export', chf('5.00'), 'UE', '3200')], serviceFrom: day('2023-09-01')));
$ownRates = [];
foreach ($ownDate->getTaxes() as $t) { $ownRates[$t->getTaxCode()] = $t->getTaxRate(); }
check('L17e … an own service date INSIDE the old rate\'s validity (2023-09-01) passes: same rate as the invoice; a code the invoice never carried (UE) resolves freely',
    $ownDate->getServiceFrom()->format('Y-m-d') === '2023-09-01' && $ownRates === ['UE' => 0, 'UN' => 770]);
$service($wireDi())->finalize([$at($cn2023->getId())]);
$c23 = $entryLines((string) $readInvoice($cn2023->getId())->getLedgerEntryRef());
check('L17f … its posting carries UN 770 with base −50.00 / tax −3.85 and a 2200 debit of 3.85 — the VAT return sees the reduction under the rate of the supply',
    count(array_filter($c23, fn($r) => $r['account_number'] === '3200' && (int) $r['tax_rate'] === 770 && $r['tax_amount'] === '-3.85')) === 1
    && count(array_filter($c23, fn($r) => $r['account_number'] === '2200' && $r['debit'] === '3.85')) === 1);
$cl = $entryLines('2026/2');
check('L19 the MIRRORED posting: 1100 CREDIT 54.05 | 3200 DEBIT 50.00 with base −50.00 and tax −4.05 | 2200 DEBIT 4.05 — the same shape, every side swapped, tax data negated',
    count($cl) === 3
    && $cl[0]['account_number'] === '1100' && $cl[0]['credit'] === '54.05'
    && $cl[1]['account_number'] === '3200' && $cl[1]['debit'] === '50.00' && $cl[1]['tax_code'] === 'UN' && $cl[1]['tax_base'] === '-50.00' && $cl[1]['tax_amount'] === '-4.05'
    && $cl[2]['account_number'] === '2200' && $cl[2]['debit'] === '4.05' && $sumOf($cl, 'debit')->equals($sumOf($cl, 'credit')));
$e2 = $entryRow('2026/2');
check('L20 its entry: origin credit-note / its number, key credit-note:{id}:final, text «Gutschrift {number} · …», ledger reference 2026/2 on the document',
    $e2['source_type'] === 'credit-note' && $e2['source_ref'] === (string) $cn->getNumber() && $e2['idempotency_key'] === 'credit-note:' . $cn->getId() . ':final'
    && str_starts_with($e2['text'], 'Gutschrift ' . $cn->getNumber() . ' · Müller') && $readInvoice($cn->getId())->getLedgerEntryRef() === '2026/2');
$emL7 = $wireDi();
check('L21 the invoice\'s open amount drops by the credit note: 162.15 − 54.05 = 108.10 (derived, not stored); the credit note itself has none',
    $service($emL7)->openAmount($emL7->getRepository(Invoice::class)->find($inv1->getId()))->toDecimal() === '108.10'
    && $service($emL7)->openAmount($emL7->getRepository(Invoice::class)->find($cn->getId()))->isZero());
$creditRow = $invoiceRow($cn->getId());
check('L22 the credit note row: kind credit-note, credit_note_of_id → the invoice, positive gross', $creditRow['kind'] === 'credit-note' && (int) $creditRow['credit_note_of_id'] === $inv1->getId() && $creditRow['gross_total'] === '54.05');

echo "L. … the tax share per line: allocate(), mixed signs, a code deactivated after issue, a zero document, a batch of two\n";
$emL8 = $wireDi();
$mixed = $service($emL8)->invoice(InvoiceDraft::invoice($mid, day('2026-04-01'), day('2026-04-01'), 'CHF', [
    LineDraft::service('Ware', '1.000', 'Stk.', chf('100.00'), 'UN', '3200'),
    LineDraft::service('Retoure', '-1.000', 'Stk.', chf('30.00'), 'UN', '3400'),
]));
check('L23 one code with MIXED signs: base 70.00, tax 5.67 (once), 75.67 → 75.65', $mixed->getTaxes()[0]->getBase()->toDecimal() === '70.00' && $mixed->getTaxes()[0]->getTax()->toDecimal() === '5.67' && $mixed->getGrossTotal()->toDecimal() === '75.65' && $mixed->getRounding()->toDecimal() === '-0.02');
$service($emL8)->finalize([$at($mixed->getId())]);
$ml = $entryLines((string) $readInvoice($mixed->getId())->getLedgerEntryRef());
$byAccount = [];
foreach ($ml as $r) { $byAccount[$r['account_number']][] = $r; }
check('L24 its posting: 1100 debit 75.65 | 3200 credit 100.00 (base 100.00, tax 8.10) | 3400 DEBIT 30.00 (base −30.00, tax −2.43) | 2200 credit 5.67 | 3809 DEBIT 0.02 (rounded down); Σ tax_amount = the tax row; balanced',
    $byAccount['1100'][0]['debit'] === '75.65' && $byAccount['3200'][0]['credit'] === '100.00' && $byAccount['3200'][0]['tax_amount'] === '8.10'
    && $byAccount['3400'][0]['debit'] === '30.00' && $byAccount['3400'][0]['tax_base'] === '-30.00' && $byAccount['3400'][0]['tax_amount'] === '-2.43'
    && $byAccount['2200'][0]['credit'] === '5.67' && $byAccount['3809'][0]['debit'] === '0.02' && $byAccount['3809'][0]['tax_code'] === null
    && $sumOf(array_filter($ml, fn($r) => $r['tax_code'] !== null), 'tax_amount')->toDecimal() === '5.67' && $sumOf($ml, 'debit')->equals($sumOf($ml, 'credit')));
$emL9  = $wireDi();
$third = $service($emL9)->invoice(InvoiceDraft::invoice($mid, day('2026-04-02'), day('2026-04-02'), 'CHF', [
    LineDraft::lumpSum('Teil 1', chf('33.33'), 'UN', '3200'),
    LineDraft::lumpSum('Teil 2', chf('33.33'), 'UN', '3200'),
    LineDraft::lumpSum('Teil 3', chf('33.34'), 'UN', '3200'),
    LineDraft::lumpSum('Buch', chf('30.00'), 'UR', '3200'),
]));
$service($emL9)->finalize([$at($third->getId())]);
$tl = array_values(array_filter($entryLines((string) $readInvoice($third->getId())->getLedgerEntryRef()), fn($r) => $r['tax_code'] === 'UN'));
check('L25 three lines of one code share its tax 8.10 by allocate(): 2.70 / 2.70 / 2.70 — Σ exactly the tax row, no Rappen smeared, nothing lost',
    count($tl) === 3 && array_column($tl, 'tax_amount') === ['2.70', '2.70', '2.70'] && $sumOf($tl, 'tax_amount')->toDecimal() === '8.10');
$vatLinesOfThird = array_values(array_filter($entryLines((string) $readInvoice($third->getId())->getLedgerEntryRef()), fn($r) => $r['account_number'] === '2200'));
check('L26 VAT per CODE: two 2200 lines (UN 8.10, UR 0.78), both without tax data — the tax data sits on the net lines only (ADR-041 decision 7)',
    count($vatLinesOfThird) === 2 && array_column($vatLinesOfThird, 'credit') === ['8.10', '0.78'] && array_column($vatLinesOfThird, 'tax_code') === [null, null]);

$emL10 = $wireDi();
(new VatMasterData($emL10))->setActive($emL10->getRepository(TaxCode::class)->findByCode('UR'), false);
$emL11 = $wireDi();
$service($emL11)->finalize([$at($inv7->getId())]);   // issued with UR while it was active
check('L27 a tax code deactivated AFTER issue still posts on finalize — the document carries its snapshot, the ledger asks for existence only (ADR-043/19)',
    $readInvoice($inv7->getId())->isPosted() && $readInvoice($inv7->getId())->getLedgerEntryRef() !== null
    && $refusal(fn() => $service($wireDi())->invoice($draftWith(LineDraft::lumpSum('Buch', chf('1.00'), 'UR', '3200')))) === InvoiceRefusedException::TAX_CODE_INACTIVE);
$emR = $wireDi();
(new VatMasterData($emR))->setActive($emR->getRepository(TaxCode::class)->findByCode('UR'), true);

$emL12 = $wireDi();
$zero  = $service($emL12)->invoice(InvoiceDraft::invoice($mid, day('2026-04-03'), day('2026-04-03'), 'CHF', [LineDraft::text('Nur ein Hinweis, kein Betrag.')]));
$countBefore = $journalCount();
$service($emL12)->finalize([$at($zero->getId())]);
check('L28 a document without an amount (text only) finalizes and posts NOTHING: final, ledger reference null, no entry, PostingBuilder yields null',
    $zero->getGrossTotal()->isZero() && count($zero->getLines()) === 1 && $readInvoice($zero->getId())->isPosted() && $readInvoice($zero->getId())->getLedgerEntryRef() === null
    && $journalCount() === $countBefore && PostingBuilder::build($readInvoice($zero->getId()), '1100') === null);

$emL13 = $wireDi();
$countBefore = $journalCount();
$pair  = $service($emL13)->finalize([$at($inv4->getId()), $at($inv3->getId())]);
check('L29 a batch of two in ONE unit of work: both final, numbered and posted in the order of their INVOICE DATE (inv3 12.03. before inv4 13.03., whatever the order given) — consecutive document numbers and consecutive journal numbers',
    count($pair) === 2 && $pair[0]->getId() === $inv3->getId() && $pair[1]->getId() === $inv4->getId() && $pair[0]->isPosted() && $pair[1]->isPosted() && $journalCount() === $countBefore + 2
    && $pair[0]->getNumber() + 1 === $pair[1]->getNumber()
    && (int) explode('/', (string) $pair[0]->getLedgerEntryRef())[1] + 1 === (int) explode('/', (string) $pair[1]->getLedgerEntryRef())[1]);
$rl = $entryLines((string) $pair[0]->getLedgerEntryRef());
check('L30 the rounding line posts to 3809 without tax: rounded UP by 0.02 → 3809 CREDIT 0.02 (inv3); the children at 0.00 post nothing',
    count(array_filter($rl, fn($r) => $r['account_number'] === '3809' && $r['credit'] === '0.02' && $r['tax_code'] === null)) === 1
    && count(array_filter($rl, fn($r) => $r['account_number'] === '3200')) === 2);   // Paket 200.00 credit, Treuerabatt 20.00 debit — the 0.00 child is absent
check('L31 the gross-mode document posts net 100.00 with tax 8.10 on the revenue line and 108.10 on the receivable',
    (function () use ($service, $wireDi, $inv5, $entryLines, $readInvoice, $at): bool {
        $service($wireDi())->finalize([$at($inv5->getId())]);
        $rows = $entryLines((string) $readInvoice($inv5->getId())->getLedgerEntryRef());
        $rev  = array_values(array_filter($rows, fn($r) => $r['account_number'] === '3200'))[0];
        $rec  = array_values(array_filter($rows, fn($r) => $r['account_number'] === '1100'))[0];
        return $rev['credit'] === '100.00' && $rev['tax_base'] === '100.00' && $rev['tax_amount'] === '8.10' && $rec['debit'] === '108.10';
    })());


echo "L. … gross mode, Rappen lines (review 2026-09-23): the share must leave every line a positive net\n";
$emL14  = $wireDi();
$rappen = fn(int $n, string ...$more) => InvoiceDraft::invoice($mid, day('2026-04-05'), day('2026-04-05'), 'CHF', array_merge(
    array_map(fn($i) => LineDraft::lumpSum("Rappen {$i}", chf('0.01'), 'UN', '3200'), range(1, $n)),
    array_map(fn($a) => LineDraft::lumpSum('Grösser', chf($a), 'UN', '3200'), $more),
), priceMode: PriceMode::Gross);
$countInvoicesBefore = $count('invoice');
$e = caught(fn() => $service($emL14)->invoice($rappen(100)), InvoiceRefusedException::class);
check('L32 100 × 0.01 gross (tax 0.07 on 1.00): no line can carry a share and keep a positive net → REFUSED at issue (line-tax-share), nothing written',
    $e?->reason === InvoiceRefusedException::LINE_TAX_SHARE && str_contains($e->getMessage(), '0.07') && $e->getPrevious() instanceof \Z77\Module\Debtor\Invoicing\NoTaxShareException
    && $count('invoice') === $countInvoicesBefore);
$small = $service($emL14)->invoice($rappen(20, '0.30'));
check('L33 20 × 0.01 + 0.30 gross (0.50, tax 0.04) issues: the shares the Rappen lines cannot carry move to the largest line',
    $small->getGrossTotal()->toDecimal() === '0.50' && $small->getTaxTotal()->toDecimal() === '0.04' && count($small->getLines()) === 21);
$service($wireDi())->finalize([$at($small->getId())]);
$sl  = $entryLines((string) $readInvoice($small->getId())->getLedgerEntryRef());
$net = array_values(array_filter($sl, fn($r) => $r['account_number'] === '3200'));
check('L34 … its posting: all 21 revenue lines present with net > 0, Σ tax_amount of the net lines = 0.04 = the VAT line, balanced',
    count($net) === 21 && array_reduce($net, fn($ok, $r) => $ok && Money::fromDecimal($r['credit'], 'CHF')->isPositive(), true)
    && $sumOf($net, 'tax_amount')->toDecimal() === '0.04' && array_values(array_filter($sl, fn($r) => $r['account_number'] === '2200'))[0]['credit'] === '0.04'
    && $sumOf($sl, 'debit')->equals($sumOf($sl, 'credit')) && $sumOf($net, 'credit')->add($sumOf($net, 'tax_amount'))->toDecimal() === '0.50');
check('L35 TaxShares::distribute() directly: [0.01 × 7, 0.20] gross at 8.1 % (tax on 0.27 = 0.02) → the small lines keep 0, the largest takes 0.02; in NET mode nothing moves',
    (function (): bool {
        $amounts = array_merge(array_fill(0, 7, chf('0.01')), [chf('0.20')]);
        $gross   = \Z77\Module\Debtor\Invoicing\TaxShares::distribute($amounts, chf('0.02'), 810, PriceMode::Gross);
        $netMode = \Z77\Module\Debtor\Invoicing\TaxShares::distribute([chf('0.01'), chf('0.01')], chf('0.02'), 810, PriceMode::Net);
        return count($gross) === 8 && $gross[7]->toDecimal() === '0.02' && array_reduce(array_slice($gross, 0, 7), fn($ok, Money $s) => $ok && $s->isZero(), true)
            && $netMode[0]->toDecimal() === '0.01' && $netMode[1]->toDecimal() === '0.01';
    })());


// ── M. source guards ─────────────────────────────────────────────────────

echo "M. Source guards for part 2\n";
check('M1 Invoice has NO setter — the header is written whole by issue() / reissue(), the number by assignNumber() («Fakturieren»), the state by markIssued() / post() (ADR-054)',
    array_filter(get_class_methods(Invoice::class), fn($m) => str_starts_with($m, 'set')) === []
    && array_filter(get_class_methods(InvoiceLine::class), fn($m) => str_starts_with($m, 'set')) === []
    && array_filter(get_class_methods(InvoiceTax::class), fn($m) => str_starts_with($m, 'set')) === []);
check('M2 InvoicingService has no cancel, void, remove, storno or reverse — a posted document is corrected by a credit note (plan §1); the ONE delete() (ADR-054 decision 14) voids an ISSUED document only — refused once posted (FJ56)',
    array_filter(get_class_methods(InvoicingService::class), fn($m) => preg_match('/delete|cancel|void|remove|storno|reverse/i', $m) && $m !== 'delete') === []);
check('M3 the debtor posting DTO is validated on construction: unbalanced → refused; a line naming neither account nor category → refused; both → refused',
    throws(fn() => new DebtorPostingRequest(day('2026-01-01'), 'x', 'invoice', '1', 'k', [DebtorPostingLine::debit('1100', chf('1.00')), DebtorPostingLine::credit('3200', chf('0.99'))]), \InvalidArgumentException::class)
    && throws(fn() => new DebtorPostingLine(null, null, chf('1.00'), chf('0.00')), \InvalidArgumentException::class)
    && throws(fn() => new DebtorPostingLine('1100', 'standard', chf('1.00'), chf('0.00')), \InvalidArgumentException::class)
    && (new DebtorPostingRequest(day('2026-01-01'), 'x', 'invoice', '1', 'k', [DebtorPostingLine::debit('1100', chf('1.00')), DebtorPostingLine::vatCredit('standard', chf('1.00'))]))->currency() === 'CHF');
check('M3b nothing in stock (review 2026-09-23): no toArray on the snapshot, no hasTax/total on the DTOs, no getExchangeRate() on Invoice — exchange_rate stays a COLUMN (`state()` came with its callers on 2026-10-23: the state badges of the five states, ADR-054) (lines() came back with its caller in P3 part 3); InvoiceRepository::findByNumber() is gone again (review 2026-10-13: no caller — CAMT and the fee path use findPayableByNumber())',
    !method_exists(AddressSnapshot::class, 'toArray') && !method_exists(\Z77\Module\Debtor\Repositories\InvoiceRepository::class, 'findByNumber')
    && !method_exists(DebtorPostingLine::class, 'hasTax') && !method_exists(DebtorPostingRequest::class, 'total') && !method_exists(Invoice::class, 'getExchangeRate')
    && array_key_exists('exchange_rate', $invoiceRow($inv1->getId())) && $invoiceRow($inv1->getId())['currency'] === 'CHF');
check('M4 no Accounting or Invoicing class but the adapter names financial; the interface signature is the plan\'s (§6.6)',
    !str_contains(file_get_contents($package . '/src/Accounting/AccountingGateway.php'), 'Financial')
    && !str_contains(file_get_contents($package . '/src/Services/InvoicingService.php'), 'Financial')
    && !str_contains(file_get_contents($package . '/src/Invoicing/PostingBuilder.php'), 'Financial')
    && str_contains(file_get_contents($package . '/src/Accounting/AccountingGateway.php'), 'public function post(PostingRequest $request): ?string;'));
check('M5 the AddressSnapshot is an embeddable with no reference to address or contact_address (§4a: copied, never referenced)',
    str_contains(file_get_contents($package . '/src/Entities/AddressSnapshot.php'), '#[ORM\\Embeddable]')
    && !str_contains(file_get_contents($package . '/src/Entities/Invoice.php'), 'ContactAddress') && !str_contains(file_get_contents($package . '/src/Entities/Invoice.php'), 'targetEntity: Address::class'));
check('M6 the migration seeds the two former ranges with the statement create() runs and drops them only at 0', (function () use ($package): bool {
    $s = file_get_contents($package . '/res/migrations/Version20260923043935.php');
    return str_contains($s, "VALUES ('invoice', 0), ('credit-note', 0) ON DUPLICATE KEY UPDATE last_number = last_number") && str_contains($s, 'AND last_number = 0');
})());
check('M7 InvoicingService keeps the module\'s lock order (2026-10-10; since ADR-054 issue() and finalize() share issueBatch()): the month ranges FIRST (create() inside the unit of work, name order), then the rows (id order), then the numbers drawn, stamped, issued and archived (numberAndIssue()), then — finalize() only — the journal through the port; invoice() touches no range any more',
    (function () use ($package): bool {
        $s = file_get_contents($package . '/src/Services/InvoicingService.php');
        $f = substr($s, strpos($s, 'private function issueBatch('), strpos($s, 'private function numberAndIssue(') - strpos($s, 'private function issueBatch('));
        $n = substr($s, strpos($s, 'private function numberAndIssue('), 2500);
        $i = substr($s, strpos($s, 'public function invoice('), strpos($s, 'public function reinvoice(') - strpos($s, 'public function invoice('));
        $inUow = substr($f, strpos($f, '->run(function'));
        return strpos($inUow, '$ranges->create($range)') < strpos($inUow, 'lockForUpdate($id)')
            && strpos($inUow, 'lockForUpdate($id)') < strpos($inUow, 'numberAndIssue(')
            && strpos($inUow, 'numberAndIssue(') < strpos($inUow, '$gateway->post($request)')
            && strpos($n, 'drawNumber(') < strpos($n, 'markIssued(') && strpos($n, 'markIssued(') < strpos($n, '->archive(')
            && !str_contains($i, 'NumberRange') && !str_contains($i, '->next(') && !str_contains($i, '->create(');
    })());
check('M8 the migration says what a development rollback does to a drawn range (leaves the row; up() is idempotent)',
    str_contains(file_get_contents($package . '/res/migrations/Version20260923043935.php'), 'idempotent'));
check('M9 the customer-number migration numbers EXISTING profiles in id order before the unique index, seeds the range `customer` with the create() statement, raises it with GREATEST and drops it only at 0', (function () use ($package): bool {
    $s = file_get_contents($package . '/res/migrations/Version20261006100000.php');
    return strpos($s, 'ROW_NUMBER() OVER (ORDER BY id)') < strpos($s, 'CREATE UNIQUE INDEX uniq_debtor_profile_number')
        && str_contains($s, "VALUES ('customer', 0) ON DUPLICATE KEY UPDATE last_number = last_number")
        && str_contains($s, 'GREATEST(last_number, (SELECT COALESCE(MAX(customer_number), " . (self::FIRST_NUMBER - 1) . ") FROM debtor_profile))')
        && str_contains($s, 'FIRST_NUMBER = 1000')
        && str_contains($s, "WHERE name = 'customer' AND last_number = 0");
})());


// ── N. the year close asks debtor (P5 part 1) ───────────────────────────

echo "N. The fiscal-year close asks debtor through the open-work registry (scope period-close): a document in `invoicing` dated in the year BLOCKS\n";
$wireDi();
$ycAsk = fn(string $from, string $to) => \Z77\Persistence\Doctrine\OpenWork\OpenWorkChecks::fromModules(DI::getModuleManager())
    ->ask('period-close', ['fiscalYear' => '2026', 'from' => day($from), 'to' => day($to)]);
$inInvoicing = (int) $db->fetchOne("SELECT COUNT(*) FROM invoice WHERE state = 'invoicing' AND invoice_date BETWEEN '2026-01-01' AND '2026-12-31'");
$open2026    = $ycAsk('2026-01-01', '2026-12-31');
check('N1 debtorConfig registers InvoicingInProgressCheck under `period-close`; for 2026 every document still in invoicing is a BLOCKING finding (named, dated, referenced invoice:{id}) — no warnings',
    (DI::getModuleManager()->getModuleConfig('debtor')?->get('openWorkChecks') ?? []) === ['period-close' => [\Z77\Module\Debtor\Close\InvoicingInProgressCheck::class, \Z77\Module\Debtor\Close\UnbookedTransactionsCheck::class], 'ledger-report' => [\Z77\Module\Debtor\Close\UnpostedJournalHint::class], 'vat-return' => [\Z77\Module\Debtor\Close\JournalForVatReturnCheck::class]]
    && $inInvoicing > 0 && $inInvoicing <= \Z77\Module\Debtor\Close\InvoicingInProgressCheck::LIST_LIMIT
    && $open2026->isBlocked() && count($open2026->blocking()) === $inInvoicing && $open2026->warnings() === []
    && str_contains($open2026->blocking()[0]->message, 'in Fakturierung') && str_starts_with($open2026->blocking()[0]->reference, 'invoice:')
    && preg_match('/^(Rechnung|Gutschrift|Gebühr) \(Entwurf\) vom \d\d\.\d\d\.2026 an .+Fakturieren/u', $open2026->blocking()[0]->message) === 1);
$inv1Day = (string) $db->fetchOne('SELECT invoice_date FROM invoice WHERE id = ?', [$inv1->getId()]);
check('N2 a FINAL document does not count (inv1, final since L1: its day yields only the documents still in invoicing); a range without open documents is «nothing open»',
    $stateOf($inv1->getId()) === 'final'
    && count($ycAsk($inv1Day, $inv1Day)->blocking()) === (int) $db->fetchOne("SELECT COUNT(*) FROM invoice WHERE state = 'invoicing' AND invoice_date = ?", [$inv1Day])
    && !in_array('invoice:' . $inv1->getId(), array_map(fn($f) => $f->reference, $ycAsk($inv1Day, $inv1Day)->blocking()), true)
    && $ycAsk('2025-01-01', '2025-12-31')->isEmpty());
check('N3 the check refuses parameters that are not the scope\'s (from / to as DateTimeImmutable)', throws(fn() => iterator_to_array((new \Z77\Module\Debtor\Close\InvoicingInProgressCheck())->check('period-close', ['from' => '2026-01-01'])), \InvalidArgumentException::class));
$yearId2026 = (int) $db->fetchOne("SELECT id FROM fiscal_year WHERE code = '2026'");
$refusedClose = caught(fn() => (new \Z77\Module\Financial\Services\FiscalYearCloseService($wireDi(), 'tester'))->close($yearId2026), \Z77\Module\Financial\Services\FiscalYearCloseRefusedException::class);
check('N4 financial\'s FiscalYearCloseService (the registry of the registered modules) refuses to close 2026 — blocked by debtor\'s findings; no period closed, no protocol row',
    $refusedClose?->reason === 'blocked' && count($refusedClose->openWork?->blocking() ?? []) >= $inInvoicing
    && $db->fetchFirstColumn("SELECT DISTINCT p.state FROM fiscal_period p JOIN fiscal_year y ON y.id = p.fiscal_year_id WHERE y.code = '2026'") === ['open']
    && (int) $db->fetchOne('SELECT COUNT(*) FROM fiscal_year_close_log') === 0);
$manyBefore = (int) $db->fetchOne("SELECT COUNT(*) FROM invoice WHERE state = 'invoicing' AND invoice_date BETWEEN '2026-11-20' AND '2026-11-30'");
for ($i = 0; $i < 12; $i++) {
    $service($wireDi())->invoice($oneLine($mid, '2026-11-2' . min($i, 8), '1.000', '10.00'));
}
$many = $ycAsk('2026-11-20', '2026-11-30');
check('N5 many open documents: the first ' . \Z77\Module\Debtor\Close\InvoicingInProgressCheck::LIST_LIMIT . ' by date are named one by one, the rest counted in one more finding',
    count($many->blocking()) === \Z77\Module\Debtor\Close\InvoicingInProgressCheck::LIST_LIMIT + 1 && str_contains(array_reverse($many->blocking())[0]->message, 'und ' . ($manyBefore + 12 - \Z77\Module\Debtor\Close\InvoicingInProgressCheck::LIST_LIMIT) . ' weitere'));


// ═════════════════════════════════════════════════════════════════════════
// P3 part 3 — the payment part (QR-bill data), the document screens
// ═════════════════════════════════════════════════════════════════════════
//
// State inherited: payment targets `bank` (plain IBAN CH93…), `qr` (QR-IBAN,
// IID 30000) and `unreg` (QR-IBAN, IID 31999), all active; the mandator
// «Harness AG», 8000 Zürich, CH, no street; Müller (active, profile), the
// fiscal year 2026 open, financial registered, the ledger gateway.

echo "P3C. The QR reference, the character set, the payment target's two IBAN fields and creditor block\n";

/** The QR-bill data structure checked INDEPENDENTLY of QrBill (SIX Implementation Guidelines v2.x): order, fixed values, lengths. */
$specErrors = static function (string $payload): array {
    $errors = [];
    if (str_ends_with($payload, "\n") || str_contains($payload, "\r")) { $errors[] = 'separator'; }
    $e = explode("\n", $payload);
    if (count($e) !== 31) { return ['count ' . count($e)]; }
    if ([$e[0], $e[1], $e[2]] !== ['SPC', '0200', '1']) { $errors[] = 'header'; }
    if (!preg_match('/^(CH|LI)\d{19}$/', $e[3])) { $errors[] = 'iban'; }
    $address = static function (array $f, bool $optional) use (&$errors): void {
        if ($optional && implode('', $f) === '') { return; }
        if ($f[0] !== 'S') { $errors[] = 'adrtp'; }
        foreach ([1 => 70, 2 => 70, 3 => 16, 4 => 16, 5 => 35] as $i => $max) { if (mb_strlen($f[$i]) > $max) { $errors[] = "len {$i}"; } }
        if ($f[1] === '' || $f[4] === '' || $f[5] === '' || !preg_match('/^[A-Z]{2}$/', $f[6])) { $errors[] = 'address required'; }
    };
    $address(array_slice($e, 4, 7), false);
    if (implode('', array_slice($e, 11, 7)) !== '') { $errors[] = 'ultimate creditor not empty'; }
    if (!preg_match('/^\d{1,9}\.\d{2}$/', $e[18]) || strlen($e[18]) > 12) { $errors[] = 'amount'; }
    if (!in_array($e[19], ['CHF', 'EUR'], true)) { $errors[] = 'currency'; }
    $address(array_slice($e, 20, 7), true);
    if ($e[27] === 'QRR') {
        if (!preg_match('/^\d{27}$/', $e[28])) { $errors[] = 'qrr shape'; }
        $carry = 0; foreach (str_split(substr($e[28], 0, 26)) as $d) { $carry = [0, 9, 4, 6, 8, 2, 7, 1, 3, 5][($carry + (int) $d) % 10]; }
        if ((10 - $carry) % 10 !== (int) substr($e[28], -1)) { $errors[] = 'qrr check digit'; }
        if (!in_array((int) substr($e[3], 4, 5), range(30000, 31999), true)) { $errors[] = 'qrr without qr-iban'; }
    } elseif ($e[27] === 'NON') {
        if ($e[28] !== '') { $errors[] = 'non with reference'; }
        if (in_array((int) substr($e[3], 4, 5), range(30000, 31999), true)) { $errors[] = 'qr-iban with non'; }
    } else { $errors[] = 'reference type'; }
    if (mb_strlen($e[29]) > 140) { $errors[] = 'message'; }
    if ($e[30] !== 'EPD') { $errors[] = 'trailer'; }
    if (mb_strlen($payload) > 997) { $errors[] = 'payload length'; }
    return $errors;
};

check('P3C1 the QR reference check digit is modulo 10 recursive — the SIX example 21 00000 00003 13947 14300 0901|7',
    QrReference::checkDigit('21000000000313947143000901') === 7 && QrReference::isValid('210000000003139471430009017')
    && !QrReference::isValid('210000000003139471430009018') && !QrReference::isValid('21000000000313947143000901') && !QrReference::isValid(str_repeat('0', 27)));
check('P3C2 forDocument(): the wdv-630 layout — ten zeros (the bank\'s place), the customer number in 6, the document number in 10, the check digit; printed in blocks of five from the right',
    QrReferenceLayout::forDocument(1001, 12) === '0000000000' . '001001' . '0000000012' . QrReference::checkDigit('00000000000010010000000012') && strlen(QrReferenceLayout::forDocument(1001, 12)) === 27
    && QrReference::isValid(QrReferenceLayout::forDocument(999999, 9999999999)) && QrReference::format('210000000003139471430009017') === '21 00000 00003 13947 14300 09017'
    && QrReference::format(QrReferenceLayout::forDocument(1001, 12)) === '00 00000 00000 10010 00000 0012' . QrReference::checkDigit('00000000000010010000000012')
    && throws(fn() => QrReferenceLayout::forDocument(0, 12), \InvalidArgumentException::class) && throws(fn() => QrReferenceLayout::forDocument(1, 0), \InvalidArgumentException::class)
    && throws(fn() => QrReferenceLayout::forDocument(1000000, 12), \InvalidArgumentException::class) && throws(fn() => QrReferenceLayout::forDocument(1, 10000000000), \InvalidArgumentException::class));
check('P3C3 the character set (v2.3 extended Latin): umlauts, ß, Ș and € pass; a line break, a tab and CJK do not',
    QrBill::isAllowedText('Müller & Söhne AG, Straße 1') && QrBill::isAllowedText('Ștefan €') && !QrBill::isAllowedText("a\nb") && !QrBill::isAllowedText("a\tb") && !QrBill::isAllowedText('日本'));

$emP = $wireDi();
$mdP = new DebtorMasterData($emP);
$tv  = fn(callable $fn): ?PaymentTargetValidator => ($e = caught($fn, InvalidMasterDataException::class)) instanceof InvalidMasterDataException ? $e->validator : null;
$v1 = $tv(fn() => $mdP->saveTarget(new PaymentTarget(['code' => 'swap1', 'label' => 'x', 'iban' => $withIid('30500'), 'qr_iban' => '', 'account_number' => '1020'])));   // both keys, as a form posts them
$v2 = $tv(fn() => $mdP->saveTarget(new PaymentTarget(['code' => 'swap2', 'label' => 'x', 'qr_iban' => $withIid('00500'), 'account_number' => '1020'])));
$v3 = $tv(fn() => $mdP->saveTarget(new PaymentTarget(['code' => 'none', 'label' => 'x', 'account_number' => '1020'])));
$v4 = $tv(fn() => $mdP->saveTarget(new PaymentTarget(['code' => 'dupq', 'label' => 'x', 'qr_iban' => $lower, 'account_number' => '1020'])));
check('P3C4 two IBAN fields (owner 2026-09-23): a QR-IBAN in the IBAN field and a plain IBAN in the QR-IBAN field are refused by KIND; neither → «mindestens eine»; a QR-IBAN already on another target → refused',
    str_contains((string) $v1?->getFieldError('iban'), 'QR-IBAN') && str_contains((string) $v2?->getFieldError('qr_iban'), 'keine QR-IBAN')
    && str_contains((string) $v3?->getFieldError('iban'), 'Mindestens eine') && str_contains((string) $v4?->getFieldError('qr_iban'), '«qr»'));
$v5 = $tv(fn() => $mdP->saveTarget(new PaymentTarget(['code' => 'long', 'label' => 'x', 'qr_iban' => $withIid('30600'), 'account_number' => '1020', 'holder_name' => str_repeat('A', 71), 'holder_city' => "Zü\nrich", 'holder_country' => 'CHE'])));
check('P3C5 the creditor block keeps the QR lengths and characters: a name of 71, a city with a line break and a three-letter country are refused',
    $v5?->hasFieldError('holder_name') === true && $v5->hasFieldError('holder_city') && $v5->hasFieldError('holder_country'));
$both = new PaymentTarget(['code' => 'both', 'label' => 'Beide', 'iban' => $withIid('00762'), 'qr_iban' => $withIid('30001'), 'account_number' => '1020',
    'holder_name' => 'Hans u/o Anna Muster', 'holder_country' => 'li']);
$mdP->saveTarget($both);
$mandatorP = Creditor::mandator($emP);
$cQr   = Creditor::of($emP->getRepository(PaymentTarget::class)->findByCode('qr'), $mandatorP);
$cBoth = Creditor::of($both, $mandatorP);
check('P3C6 the creditor block falls back FIELD BY FIELD to the mandator: `qr` (no holder fields) is the mandator; `both` keeps its own name and country (LI), zip and city from the mandator',
    $cQr->name === 'Harness AG' && $cQr->zip === '8000' && $cQr->city === 'Zürich' && $cQr->country === 'CH' && in_array('name', $cQr->fromMandator, true)
    && $cBoth->name === 'Hans u/o Anna Muster' && $cBoth->country === 'LI' && $cBoth->city === 'Zürich' && !in_array('name', $cBoth->fromMandator, true) && in_array('city', $cBoth->fromMandator, true));
check('P3C7 without a readable mandator the block has only the target\'s own fields — no fatal', Creditor::of($both, null)->city === '' && Creditor::of($both, null)->name === 'Hans u/o Anna Muster');

echo "P3C. The payment part on the document: QRR with a QR-IBAN, NON with a plain IBAN, none on a credit note — the QR payload from the snapshot\n";
$emP = $wireDi();
// `bank` was switched off in G (a row that became invalid) — the documents here need it active.
(new DebtorMasterData($emP))->setTargetActive($emP->getRepository(PaymentTarget::class)->findByCode('bank'), true);
$emP = $wireDi();
$qrInv = $service($emP)->invoice($withTarget('qr'));
$qrRow = $invoiceRow($qrInv->getId());
$draftBill = QrBill::of($readInvoice($qrInv->getId()));
check('P3C8 a DRAFT with a QR-IBAN target → the columns: pay_target_code qr, the QR-IBAN, QRR, the creditor as resolved — but NO reference and NO message yet (both come from the number, drawn at the booking print — owner 2026-10-10); its bill is PENDING: checked, no problem, not printable, no payload',
    $qrRow['pay_target_code'] === 'qr' && $qrRow['pay_account'] === $lower && $qrRow['pay_reference_type'] === 'QRR'
    && $qrRow['pay_reference'] === '' && $qrRow['pay_message'] === '' && $qrRow['number'] === null
    && $qrRow['pay_creditor_name'] === 'Harness AG' && $qrRow['pay_creditor_zip'] === '8000' && $qrRow['pay_creditor_country'] === 'CH'
    && $draftBill->isPending() && $draftBill->problems() === [] && !$draftBill->isPrintable() && throws(fn() => $draftBill->payload(), \LogicException::class));
// The snapshot test below (P3C15/16) needs a QR draft issued BEFORE the master data changes, and P3C17 one carrying `bank`.
$qrDraft   = $service($wireDi())->invoice($withTarget('qr'));
$bankDraft = $service($wireDi())->invoice($withTarget('bank'));
$finalQr = $service($wireDi())->finalize([$at($qrInv->getId())])[0];
$qrRow   = $invoiceRow($qrInv->getId());
$custNoP = $emP->getRepository(DebtorProfile::class)->findByContact($mid)->getCustomerNumber();
check('P3C8b … the booking print writes them with the number: the reference from customer and document NUMBER (wdv-630 layout), the message «Rechnung n, zahlbar bis dd.mm.yyyy» (owner 2026-10-22)',
    $finalQr->isPosted() && (int) $qrRow['number'] === $finalQr->getNumber() && intdiv($finalQr->getNumber(), 10000) === 2606
    && $qrRow['pay_reference'] === QrReferenceLayout::forDocument($custNoP, $finalQr->getNumber())
    && substr($qrRow['pay_reference'], 10, 6) === str_pad((string) $custNoP, 6, '0', STR_PAD_LEFT)
    && $qrRow['pay_message'] === 'Rechnung ' . $finalQr->getNumber() . ', zahlbar bis ' . $finalQr->getDueDate()->format('d.m.Y') && $qrRow['pay_creditor_name'] === 'Harness AG');
$qrBill  = QrBill::of($readInvoice($qrInv->getId()));
$payload = $qrBill->isPrintable() ? $qrBill->payload() : '';
$el      = explode("\n", $payload);
check('P3C9 the QR payload follows the guidelines (independent check: 31 elements, SPC/0200/1, S addresses, empty ultimate creditor, amount, CHF, QRR + valid check digit, EPD, ≤ 997)' . ($payload === '' ? ' — ' . implode(' ', $qrBill->problems()) : ($specErrors($payload) === [] ? '' : ' — ' . implode(', ', $specErrors($payload)))),
    $payload !== '' && $specErrors($payload) === [] && $el[3] === $lower && $el[5] === 'Harness AG' && $el[18] === $qrInv->getGrossTotal()->toDecimal() && $el[19] === 'CHF'
    && $el[21] === $qrInv->getAddress()->getName() && $el[22] === $qrInv->getAddress()->getStreet() && $el[24] === $qrInv->getAddress()->getZip() && $el[27] === 'QRR' && $el[28] === $qrRow['pay_reference']);
check('P3C10 … and it encodes as a QR code (the kernel facade, level M)', str_contains(\Z77\Shared\Qr\QrCode::svg($payload), '<svg'));
$nonInv = $service($wireDi())->invoice($withTarget('bank'));
$service($wireDi())->finalize([$at($nonInv->getId())]);
$nonInv = $readInvoice($nonInv->getId());
$nonRow = $invoiceRow($nonInv->getId());
$nonEl  = explode("\n", QrBill::of($readInvoice($nonInv->getId()))->payload());
check('P3C11 target with only a plain IBAN → NON: the IBAN, NO reference, the document named in the message (the payment can still be assigned)',
    $nonRow['pay_reference_type'] === 'NON' && $nonRow['pay_reference'] === '' && $nonRow['pay_account'] === 'CH9300762011623852957'
    && $nonEl[27] === 'NON' && $nonEl[28] === '' && $nonEl[29] === 'Rechnung ' . $nonInv->getNumber() . ', zahlbar bis ' . $nonInv->getDueDate()->format('d.m.Y') && $specErrors(implode("\n", $nonEl)) === []);
$bothInv = $service($wireDi())->invoice($withTarget('both'));
$service($wireDi())->finalize([$at($bothInv->getId())]);
check('P3C12 a target with BOTH numbers: an invoice has a reference → the QR-IBAN + QRR (never the QR-IBAN with NON); the holder\'s own name and country on the bill',
    $invoiceRow($bothInv->getId())['pay_reference_type'] === 'QRR' && $invoiceRow($bothInv->getId())['pay_account'] === $withIid('30001')
    && explode("\n", QrBill::of($readInvoice($bothInv->getId()))->payload())[5] === 'Hans u/o Anna Muster' && explode("\n", QrBill::of($readInvoice($bothInv->getId()))->payload())[10] === 'LI');
// A demo installation prints a sample account (owner 2026-12-15): nothing it creates is payable to an entered IBAN.
$systemReal = file_get_contents($base . '/config/systemConfig.inc.php');
$write('config/systemConfig.inc.php', "<?php return ['canonicalBaseUrl' => '', 'baseCurrency' => 'CHF', 'isDemo' => true];");
$wireDi();
$demoQr  = QrBill::of($readInvoice($qrInv->getId()));
$demoNon = QrBill::of($readInvoice($nonInv->getId()));
$demoQrEl  = explode("\n", $demoQr->payload());
$demoNonEl = explode("\n", $demoNon->payload());
$realIbans = ['CH9300762011623852957', $lower];
check('P3C12b isDemo: the QR code and the printed line carry the SAMPLE account of the reference type, the rest of the bill as booked and within the specification; the entered IBAN is nowhere on it, the snapshot keeps it',
    $demoQrEl[3] === QrBill::SAMPLE_QR_IBAN && $demoNonEl[3] === QrBill::SAMPLE_IBAN && Iban::isQrIban(QrBill::SAMPLE_QR_IBAN) && !Iban::isQrIban(QrBill::SAMPLE_IBAN)
    && $specErrors($demoQr->payload()) === [] && $specErrors($demoNon->payload()) === []
    && $demoQr->formattedAccount() === Iban::format(QrBill::SAMPLE_QR_IBAN) && $demoNon->formattedAccount() === Iban::format(QrBill::SAMPLE_IBAN)
    && array_diff_key($demoQrEl, [3 => 1]) === array_diff_key($el, [3 => 1]) && $demoQr->printsSample()
    && array_filter($realIbans, static fn(string $iban) => str_contains($demoQr->payload() . $demoNon->payload(), $iban)) === []
    && $demoQr->account === $lower && $invoiceRow($qrInv->getId())['pay_account'] === $lower);
file_put_contents($base . '/config/systemConfig.inc.php', $systemReal);
$wireDi();
check('P3C12c … and a real installation prints the document\'s own again', explode("\n", QrBill::of($readInvoice($qrInv->getId()))->payload())[3] === $lower && !QrBill::of($readInvoice($qrInv->getId()))->printsSample());
$plainInv = $service($wireDi())->invoice($withTarget(''));
$plainBill = QrBill::of($readInvoice($plainInv->getId()));
check('P3C13 no target → no payment part (every pay_* column empty); the bill says why instead of throwing', $invoiceRow($plainInv->getId())['pay_reference_type'] === '' && !$plainBill->isPrintable()
    && str_contains($plainBill->problems()[0], 'Zahlungsziel') && throws(fn() => $plainBill->payload(), \LogicException::class));
check('P3C14 refusals: an unknown target (target-unknown); a credit-note draft naming a target (no-payment-part)',
    $refusal(fn() => $service($wireDi())->invoice($withTarget('ghost-target'))) === InvoiceRefusedException::TARGET_UNKNOWN
    && $refusal(fn() => $service($wireDi())->invoice(new InvoiceDraft(InvoiceKind::CreditNote, $mid, day('2026-06-10'), null, null, 'CHF', PriceMode::Net, null, null, [LineDraft::lumpSum('x', chf('1.00'), 'UN', '3400')], creditNoteOfId: $inv1->getId(), paymentTargetCode: 'qr'))) === InvoiceRefusedException::NO_PAYMENT_PART);

// Snapshot only: change the target, the mandator and the contact's address AFTER issue.
$payloadBefore = $payload;
$emS = $wireDi();
$qrTarget = $emS->getRepository(PaymentTarget::class)->findByCode('qr');
$qrTarget->setHolderName('Neuer Inhaber GmbH');
(new DebtorMasterData($emS))->saveTarget($qrTarget);
$db->executeStatement("UPDATE mandator SET name = 'Umbenannt AG', city = 'Bern'");
$db->executeStatement("UPDATE address a JOIN contact_address ca ON ca.address_id = a.id SET a.name = 'Müller Neu AG', a.street = 'Neugasse' WHERE ca.contact_id = ?", [$mid]);
$payloadAfter = QrBill::of($readInvoice($qrInv->getId()))->payload();
check('P3C15 SNAPSHOT ONLY: after the target\'s holder, the mandator and the contact\'s address changed, the booked document renders the SAME payload (creditor, debtor, reference)',
    $payloadAfter === $payloadBefore && str_contains($payloadAfter, 'Harness AG') && str_contains($payloadAfter, $qrInv->getAddress()->getName()) && !str_contains($payloadAfter, 'Neuer Inhaber'));
// The booking print takes the payment part AGAIN (owner 2026-10-13, review H5/M4) — these checks assert what is PRINTED.
$qrDraftRow = $invoiceRow($qrDraft->getId());
$draftView  = $service($wireDi())->bookingBill($readInvoice($qrDraft->getId()));
$service($wireDi())->finalize([$at($qrDraft->getId())]);
$reEl = explode("\n", QrBill::of($readInvoice($qrDraft->getId()))->payload());
check('P3C16 the booking print takes the payment part AGAIN, without an edit (owner 2026-10-13): a draft saved before the target\'s holder changed (stored «Harness AG») is PRINTED with the new holder; its detail bill (bookingBill) showed that holder before the booking; the debtor block stays the draft\'s address (only an edit takes the address again); the reference from ITS number',
    $qrDraftRow['pay_creditor_name'] === 'Harness AG' && $draftView->payment()->getCreditorName() === 'Neuer Inhaber GmbH' && $draftView->isPending() && $draftView->problems() === []
    && $reEl[5] === 'Neuer Inhaber GmbH' && $invoiceRow($qrDraft->getId())['pay_creditor_name'] === 'Neuer Inhaber GmbH'
    && $reEl[21] === $qrDraft->getAddress()->getName() && $reEl[21] !== 'Müller Neu AG'
    && $reEl[28] === QrReferenceLayout::forDocument($custNoP, (int) $readInvoice($qrDraft->getId())->getNumber()));
$emS = $wireDi();
(new DebtorMasterData($emS))->setTargetActive($emS->getRepository(PaymentTarget::class)->findByCode('bank'), false);
$bankVersion  = (int) $invoiceRow($bankDraft->getId())['version'];
$journalP3C17 = $journalCount();
$bankBooking  = caught(fn() => $service($wireDi())->finalize([$at($bankDraft->getId())]), InvoiceRefusedException::class);
$bankView     = $service($wireDi())->bookingBill($readInvoice($bankDraft->getId()));
check('P3C17 an INACTIVE target is refused on a new draft AND on an edit of a draft that carries it (owner 2026-10-13: the re-issue exception is gone — such a draft could never be booked); the booking print refuses it (target-inactive, naming the document): nothing numbered, nothing posted; the draft\'s detail bill names the same problem',
    $refusal(fn() => $service($wireDi())->invoice($withTarget('bank'))) === InvoiceRefusedException::TARGET_INACTIVE
    && $refusal(fn() => $service($wireDi())->reinvoice($bankDraft->getId(), $bankVersion, $withTarget('bank'))) === InvoiceRefusedException::TARGET_INACTIVE
    && $bankBooking?->reason === InvoiceRefusedException::TARGET_INACTIVE && str_contains($bankBooking->getMessage(), $readInvoice($bankDraft->getId())->documentName())
    && $invoiceRow($bankDraft->getId())['number'] === null && $invoiceRow($bankDraft->getId())['state'] === 'invoicing' && $journalCount() === $journalP3C17
    && str_contains(implode(' ', $bankView->problems()), 'inaktiv') && $bankView->isPending() && !$bankView->isPrintable());
$emS = $wireDi();
(new DebtorMasterData($emS))->setTargetActive($emS->getRepository(PaymentTarget::class)->findByCode('bank'), true);
// A target that no longer exists — renamed in SQL, the way only a harness may (targets are file-based, referenced by code).
$db->executeStatement("UPDATE invoice SET pay_target_code = 'gone' WHERE id = ?", [$bankDraft->getId()]);
$goneBooking = caught(fn() => $service($wireDi())->finalize([$at($bankDraft->getId())]), InvoiceRefusedException::class);
check('P3C17b a target UNKNOWN at the booking print: refused (target-unknown, naming the document), nothing numbered; the detail bill says so',
    $goneBooking?->reason === InvoiceRefusedException::TARGET_UNKNOWN && str_contains($goneBooking->getMessage(), 'gibt es nicht mehr')
    && $invoiceRow($bankDraft->getId())['number'] === null
    && str_contains(implode(' ', $service($wireDi())->bookingBill($readInvoice($bankDraft->getId()))->problems()), '«gone»'));
$db->executeStatement("UPDATE invoice SET pay_target_code = 'bank' WHERE id = ?", [$bankDraft->getId()]);
// A creditor field that does not fit the specification: the mandator's city (70 in the letterhead) longer than 35.
$db->executeStatement("UPDATE mandator SET city = ?", [str_repeat('Ort', 12)]);
$longInv      = $service($wireDi())->invoice($withTarget('qr'));
$plainMate    = $service($wireDi())->invoice($withTarget(''));   // a batch mate without a payment part — bookable on its own
$longBill     = $service($wireDi())->bookingBill($readInvoice($longInv->getId()));
$journalP3C18 = $journalCount();
$longRefused  = caught(fn() => $service($wireDi())->finalize([$at($longInv->getId()), $at($plainMate->getId())]), InvoiceRefusedException::class);
check('P3C18 «degrade quietly» for the DRAFT, refused at the BOOKING PRINT (owner 2026-10-13, review H5): a creditor city of 36 (from the mandator) is NOT cut — the draft is saved, its detail bill reports the problem; the booking print refuses the WHOLE batch (payment-part, the document and the problem named): nothing numbered, nothing posted',
    $longInv->getId() !== null && $invoiceRow($longInv->getId())['pay_creditor_city'] === str_repeat('Ort', 12) && !$longBill->isPrintable()
    && str_contains(implode(' ', $longBill->problems()), 'Ort hat mehr als 35')
    && $longRefused?->reason === InvoiceRefusedException::PAYMENT_PART && str_contains($longRefused->getMessage(), $readInvoice($longInv->getId())->documentName())
    && str_contains($longRefused->getMessage(), 'Ort hat mehr als 35')
    && $invoiceRow($longInv->getId())['number'] === null && $invoiceRow($plainMate->getId())['number'] === null && $journalCount() === $journalP3C18);
$db->executeStatement("UPDATE mandator SET name = 'Harness AG', city = 'Zürich'");
$longFixed = $service($wireDi())->bookingBill($readInvoice($longInv->getId()));
check('P3C18b … the mandator fixed, the SAME draft (not edited) is bookable: its bill is re-taken (city «Zürich», no problem) while the stored draft part still holds the long city',
    $longFixed->problems() === [] && $longFixed->payment()->getCreditorCity() === 'Zürich' && $invoiceRow($longInv->getId())['pay_creditor_city'] === str_repeat('Ort', 12));
// The draft-50 case of the owner's live test (2026-10-13): the QR-IBAN entered AFTER the draft was saved.
$lateTarget = new PaymentTarget(['code' => 'late', 'label' => 'QR später', 'iban' => $withIid('00800'), 'account_number' => '1020']);
(new DebtorMasterData($wireDi()))->saveTarget($lateTarget);
$lateDraft  = $service($wireDi())->invoice($withTarget('late'));
$lateStored = $invoiceRow($lateDraft->getId());
$emL = $wireDi();
$lateTarget = $emL->getRepository(PaymentTarget::class)->findByCode('late');
$lateTarget->setQrIban($withIid('30800'));
(new DebtorMasterData($emL))->saveTarget($lateTarget);
$lateView = $service($wireDi())->bookingBill($readInvoice($lateDraft->getId()));
$service($wireDi())->finalize([$at($lateDraft->getId())]);
$lateRow = $invoiceRow($lateDraft->getId());
check('P3C18c the draft-50 case: a draft saved while its target had only an IBAN (stored NON) is BOOKED with the QR-IBAN entered since — QRR, a valid reference from its number, a payload within the specification; its detail showed QRR before the booking',
    $lateStored['pay_reference_type'] === 'NON' && $lateView->payment()->getReferenceType() === 'QRR' && $lateView->problems() === []
    && $lateRow['pay_reference_type'] === 'QRR' && $lateRow['pay_account'] === $withIid('30800') && QrReference::isValid($lateRow['pay_reference'])
    && $specErrors(QrBill::of($readInvoice($lateDraft->getId()))->payload()) === []);
// Discard a draft (owner 2026-10-13, review H3): only `invoicing`, the version the caller saw, a real DELETE.
$linesBefore  = $count('invoice_line');
$journalDisc  = $journalCount();   // P3C18c booked a draft since $journalP3C18
$longLines    = (int) $db->fetchOne('SELECT COUNT(*) FROM invoice_line WHERE invoice_id = ?', [$longInv->getId()]);
$staleDiscard = caught(fn() => $service($wireDi())->discard($longInv->getId(), (int) $invoiceRow($longInv->getId())['version'] + 1), InvoiceConflictException::class);
$discarded    = $service($wireDi())->discard($longInv->getId(), (int) $invoiceRow($longInv->getId())['version']);
check('P3D1 discard(): a stale version is a conflict (nothing deleted); with the version seen the DRAFT is DELETED with its lines and tax rows — no row left, no number, nothing posted; the answer names it',
    $staleDiscard !== null && $longLines > 0 && $invoiceRow($longInv->getId()) === false && $discarded === 'Rechnung (Entwurf vom 10.06.2026)'
    && $count('invoice_line') === $linesBefore - $longLines && (int) $db->fetchOne('SELECT COUNT(*) FROM invoice_tax WHERE invoice_id = ?', [$longInv->getId()]) === 0
    && $journalCount() === $journalDisc);
check('P3D2 … a BOOKED document is never discarded (not-invoicing — the correction is a credit note); a document that is gone is a conflict',
    $refusal(fn() => $service($wireDi())->discard($lateDraft->getId(), (int) $invoiceRow($lateDraft->getId())['version'])) === InvoiceRefusedException::NOT_INVOICING
    && $invoiceRow($lateDraft->getId())['state'] === 'final'
    && throws(fn() => $service($wireDi())->discard($longInv->getId(), 1), InvoiceConflictException::class));
$service($wireDi())->discard($plainMate->getId(), (int) $invoiceRow($plainMate->getId())['version']);
check('P3C19 the printed address block: salutation, title + names, the address row, street + number, zip + city; the country only when foreign',
    (new AddressSnapshot('Herr', 'Dr.', 'Peter', 'Muster', 'c/o Firma', 'Weg', '5', '3000', 'Bern', 'CH'))->lines() === ['Herr', 'Dr. Peter Muster', 'c/o Firma', 'Weg 5', '3000 Bern']
    && (new AddressSnapshot('', '', '', 'Muster AG', '', '', '', '9490', 'Vaduz', 'LI'))->lines() === ['Muster AG', '9490 Vaduz', 'LI']);
check('P3C19b e-mail and phone (2026-10-22) are NOT printed in the address block; contactLine() phrases them for the backend («e-mail · phone», one alone, \'\' without)',
    (new AddressSnapshot('', '', '', 'Muster AG', '', 'Weg', '5', '3000', 'Bern', 'CH', 'info@muster.ch', '031 000 00 00'))->lines() === ['Muster AG', 'Weg 5', '3000 Bern']
    && (new AddressSnapshot('', '', '', 'Muster AG', '', 'Weg', '5', '3000', 'Bern', 'CH', 'info@muster.ch', '031 000 00 00'))->contactLine() === 'info@muster.ch · 031 000 00 00'
    && (new AddressSnapshot('', '', '', 'M', '', '', '', '3000', 'Bern', 'CH', '', '031 000 00 00'))->contactLine() === '031 000 00 00'
    && (new AddressSnapshot('', '', '', 'M', '', '', '', '3000', 'Bern', 'CH'))->contactLine() === '');
$billCardTpl = file_get_contents($packages['Debtor'] . '/res/view/templates/Backend/InvoiceController/_billAddress.tpl.php');
$billCardSrc = file_get_contents($packages['Debtor'] . '/src/Ui/InvoiceControllerTrait.php');
check('P3C19c the invoice editor\'s card «Rechnung» shows the e-mail · phone small under the address (`be-form__hint`) — a final document its snapshot\'s, a draft the customer address\'s as it reads now; the PDFs print no e-mail',
    str_contains($billCardTpl, '<div class="be-form__hint"><?= e($contact) ?></div>')
    && str_contains($billCardSrc, "'contact' => \$final->getAddress()->contactLine()") && str_contains($billCardSrc, "'contact' => \$address?->contactLine() ?? ''")
    && !str_contains(file_get_contents($packages['Debtor'] . '/res/view/templates/pdf/invoice.tpl.php'), 'getEmail()'));

echo "P3C. The credit note: no payment part, its bill says so\n";
$cn      = $service($wireDi())->invoice(InvoiceDraft::creditNote($qrInv->getId(), $mid, day('2026-06-20'), 'CHF', [LineDraft::lumpSum('Gutschrift', chf('50.00'), 'UN', '3400')]));
$cnBill  = QrBill::of($readInvoice($cn->getId()));
check('P3C20 a credit note carries NO payment part (every pay_* empty) and its bill is «not printable: Gutschrift»',
    $finalQr->isPosted() && $invoiceRow($cn->getId())['pay_reference_type'] === '' && $invoiceRow($cn->getId())['pay_account'] === ''
    && !$cnBill->isPrintable() && str_contains($cnBill->problems()[0], 'Gutschrift'));

echo "P3C. The document screens (trait + templates through host doubles)\n";
$invoiceHost = function () {
    return new class {
        use \Z77\Module\Debtor\Ui\InvoiceControllerTrait { listAction as public; detailAction as public; pdfAction as public; paymentAction as public; confirmPaymentDeleteAction as public; paymentDeleteAction as public; addAction as public; editAction as public; creditNoteAction as public; confirmFinalizeAction as public; finalizeAction as public; customerPickAction as public; }
        public array $context = [];
        public object $layoutManager;
        public object $messageService;
        public object $help;
        public ?string $redirectedTo = null;
        public function __construct()
        {
            $this->help = new \Z77\Core\Services\HelpService();
            $this->layoutManager = new class {
                public array $sections = [];
                public function removeSection(string $s): void { unset($this->sections[$s]); }
                public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = $path . '/' . $name; }
            };
            $this->messageService = new class {
                public array $flashes = [];
                public function pushFlashAfterRedirect(string $type, string $message): void { $this->flashes[] = [$type, $message]; }
                public function pushFlash(string $type, string $message): void { $this->flashes[] = [$type, $message, 'in-place']; }
            };
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
        protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
        public array $bytes = [];
        protected function bytes(string $content, string $filename, string $mimeType, bool $inline = true): \Z77\Core\Http\Response\BytesResponse { $this->bytes = ['content' => $content, 'filename' => $filename, 'mime' => $mimeType, 'inline' => $inline]; return new \Z77\Core\Http\Response\BytesResponse($content, $filename, $mimeType, $inline); }
        // The session actor is not wired in the harness — name it, as a CLI caller must.
        private function invoicingService(): InvoicingService { return new InvoicingService($this->em(), 'sachbearbeiter'); }
        private function paymentService(): \Z77\Module\Debtor\Services\PaymentService { return new \Z77\Module\Debtor\Services\PaymentService($this->em(), 'sachbearbeiter'); }
        private function invoiceDunningService(): \Z77\Module\Debtor\Services\DunningService { return new \Z77\Module\Debtor\Services\DunningService($this->em(), 'sachbearbeiter'); }
    };
};

$layoutI = \Z77\Module\Debtor\Ui\InvoiceLayout::config();
check('P3C21 the layout pins the body to the fragment\'s listAction; the host is mounted under finance; the seed puts «Rechnungen» into the area «Aufträge» (ADR-050)',
    ($layoutI['levelElements']['body']['main'][0]['path'] ?? '') === 'Backend/InvoiceController' && ($layoutI['levelElements']['body']['main'][0]['nameSpace'] ?? '') === 'Z77\\Module\\Debtor'
    && is_file($pkgRoot . '/module-backend/src/Ui/Controllers/Finance/InvoiceController.php') && is_file($pkgRoot . '/module-backend/src/Ui/Config/Finance/invoiceControllerConfig.inc.php')
    && (function () use ($package): bool {
        foreach (json_decode(file_get_contents($package . '/data/framework/routing/navigation.d/module-debtor.json'), true) as $row) {
            if (($row['key'] ?? '') === 'rechnungen') { return $row['parent_key'] === 'auftraege' && $row['controller'] === 'invoice' && $row['group'] === 'finance' && $row['action'] === 'list'; }
        }
        return false;
    })());

// The list per view, searchable and paged.
$useRequest([]);
$host = $invoiceHost();
$host->listAction();
$listHtml = $renderList($host) . $renderSlot($host, 'hc2');
$actHtml  = $renderSlot($host, 'hc1');
$toolHtml = $renderSlot($host, 'hc2');
$invoicingIds = array_map(fn($d) => $d->getId(), $host->context['documents']);
check('P3C22 list, default view «In Fakturierung»: only invoices in invoicing, newest first, each row with its {id}:{version} checkbox; «+ Rechnung» in the action cell, the toolbar with the view tabs (counts) only, «Fakturieren …» (ADR-054, owner 2026-10-23; «Buchungsdruck …» since 2026-10-10, formerly «Verbuchen …» / «Definitiv stellen …») a green confirm in the selection bar ABOVE the rows (ADR-033 rev. 2026-10-08)',
    $host->context['state']->extra('view') === 'invoicing' && $invoicingIds !== [] && array_filter($host->context['documents'], fn($d) => $d->isPosted() || $d->isCreditNote()) === []
    && str_contains($listHtml, 'data-fetch-region="invoice-find-list"') && str_contains($listHtml, 'value="' . $plainInv->getId() . ':' . $invoiceRow($plainInv->getId())['version'] . '"')
    && str_contains($listHtml, 'form="invoice-finalize"') && str_contains($listHtml, 'be-viewtabs')
    && str_contains($actHtml, 'href="/backend/finance/invoice/add"') && str_contains($actHtml, 'be-btn--primary')
    && !str_contains($toolHtml, 'be-btn') && !str_contains($toolHtml, 'invoice-finalize')
    && preg_match('/class="z77-form-actions">.*?be-btn--confirm.*?Fakturieren …/s', $renderList($host)) === 1
    && strpos($renderList($host), 'form="invoice-finalize" class="be-btn be-btn--confirm') < strpos($renderList($host), 'data-invoice-id=')
    && !str_contains($renderList($host), 'data-selection-bar=')
    && !isset($host->context['counts']));
$draftIds = array_map(fn($d) => $d->getId(), $host->context['documents']);
$sortedIds = $draftIds; rsort($sortedIds);
check('P3C22b … drafts carry no number (owner 2026-10-10): «Entwurf» in «Nr.», sorted «by number» = newest draft first (the id breaks the tie)',
    array_filter($host->context['documents'], fn($d) => $d->getNumber() !== null) === [] && $draftIds === $sortedIds
    && str_contains($renderList($host), '<span class="be-list__cell--muted">Entwurf</span>'));
$useRequest(['view' => 'final']);
$host = $invoiceHost();
$host->listAction();
$finalNumbers = array_map(fn($d) => $d->getNumber(), $host->context['documents']);
$finalSorted  = $finalNumbers; rsort($finalSorted);
check('P3C23 view «Verbucht»: only final invoices, each with its number, newest first, no selection checkbox', $host->context['documents'] !== [] && array_filter($host->context['documents'], fn($d) => !$d->isPosted() || $d->isCreditNote()) === []
    && !in_array(null, $finalNumbers, true) && $finalNumbers === $finalSorted
    && !str_contains($renderList($host), 'name="doc[]"') && !str_contains($renderList($host), 'form="invoice-finalize"')
    && $host->layoutManager->sections === ['hc1' => ['Backend/InvoiceController/act'], 'hc2' => ['Backend/InvoiceController/toolbar']]);
$useRequest(['view' => 'credit']);
$host = $invoiceHost();
$host->listAction();
check('P3C24 view «Gutschriften»: credit notes only (any state), each naming its invoice', $host->context['documents'] !== [] && array_filter($host->context['documents'], fn($d) => !$d->isCreditNote()) === []
    && str_contains($renderList($host), 'zu Rechnung'));
/** A list's help (HELP-003): attached with `toolbar: true` under its title, its template rendered with no variables. */
$listHelp = fn(object $host, string $controller, string $title): bool => $host->help->has() && $host->help->inToolbar() && $host->help->title() === $title
    && (new \ReflectionProperty($host->help, 'attached'))->getValue($host->help)['path'] === 'Backend/' . $controller . '/list.help'
    && trim($renderer->partial('Backend/' . $controller . '/list.help', [])) !== '';
$invListHelp = $renderer->partial('Backend/InvoiceController/list.help', []);
$GLOBALS['z77TestFetch'] = true;
$hostFetch = $invoiceHost();
$hostFetch->listAction();
$GLOBALS['z77TestFetch'] = false;
check('P3C24b the list\'s help (HELP-003, owner 2026-10-20): attached with `toolbar: true` → «Hilfe» at the right end of the toolbar, none in the top bar; short: the four views, «+ Rechnung», «Fakturieren …» in «In Fakturierung», the Faktura-Journal; a FETCH of the region (sort, page, search) carries none',
    $listHelp($host, 'InvoiceController', 'Hilfe: Rechnungen')
    && array_filter(['In Fakturierung', 'Fakturiert', 'Verbucht', 'Gutschriften'], fn($l) => !str_contains($invListHelp, '<strong>' . $l . '</strong>')) === []
    && str_contains($invListHelp, '+ Rechnung') && str_contains($invListHelp, 'Fakturieren …') && str_contains($invListHelp, 'Faktura-Journal') && !str_contains($invListHelp, 'Buchungsdruck') && !str_contains($invListHelp, 'data-help-field')
    && !$hostFetch->help->has());
$useRequest(['view' => 'final', 'f_nr' => (string) $nonInv->getNumber()]);
$host = $invoiceHost();
$host->listAction();
$useRequest(['f_name' => 'Söhne', 'f_date' => '06.2026']);   // the SNAPSHOT name: a document keeps the address of its capture (2026-10-13, P3C16)
$hostName = $invoiceHost();
$hostName->listAction();
$useRequest(['f_nr' => 'abc', 'f_amount' => '1\'234.5']);
$hostBad = $invoiceHost();
$hostBad->listAction();
check('P3C25 the column search runs in the database: number exact; name + month; an unreadable number is marked invalid and ignored, an amount with an apostrophe is read',
    array_map(fn($d) => $d->getId(), $host->context['documents']) === [$nonInv->getId()]
    && $hostName->context['documents'] !== [] && array_filter($hostName->context['documents'], fn($d) => !str_contains($d->getAddress()->getName(), 'Söhne') || $d->getInvoiceDate()->format('m.Y') !== '06.2026') === []
    && $hostBad->context['state']->isInvalid('f_nr') && !$hostBad->context['state']->isInvalid('f_amount') && \Z77\Module\Debtor\Ui\InvoiceListing::search($hostBad->context['state'])->amount === '1234.50' && \Z77\Module\Debtor\Ui\InvoiceListing::search($hostBad->context['state'])->number === null);
check('P3C26 paging: the shared kernel Paging (moved from module-financial, Rule 8) and the shared pager partial', $host->context['paging'] instanceof \Z77\Shared\Paging\Paging
    && !class_exists('Z77\\Module\\Financial\\Reports\\Paging') && is_file($pkgRoot . '/kernel/shared/res/view/templates/partials/pager.tpl.php'));

// THE mask (owner 2026-10-21: the read view is gone — `edit` is entry and display): a final document read-only, from the snapshot, the ledger reference linked as a window.
$useRequest(['id' => (string) $qrInv->getId()]);
$host = $invoiceHost();
$host->editAction();
$detail = $renderMain($host);
$ledgerRef = $invoiceRow($qrInv->getId())['ledger_entry_ref'];
check('P3C27 the mask of a FINAL invoice (GET edit): no redirect, the refusal sentence on top, head and positions in a DISABLED fieldset, no «Speichern»; the snapshot (the address not renamed since), the QR data in the facts (QR-IBAN, the reference in blocks of five), the ledger reference as a journal WINDOW (?ref=), the credit note, «Gutschrift erstellen …», no draft action',
    $host->redirectedTo === null && $host->context['editRefusal'] !== null && str_contains($detail, '<div class="be-modal__alert">' . e($host->context['editRefusal']) . '</div>') && str_contains($host->context['editRefusal'], 'Gutschrift')
    && str_contains($detail, '<fieldset class="be-form__fieldset" disabled>') && !str_contains($detail, 'value="save"') && !str_contains($detail, '>Speichern<') && !str_contains($detail, 'value="more"')
    && $ledgerRef !== null && str_contains($detail, 'data-window-open="/backend/finance/journal/detail?ref=' . rawurlencode($ledgerRef) . '"')
    && str_contains($detail, e($qrInv->getAddress()->getName())) && !str_contains($detail, 'Müller Neu AG') && str_contains($detail, QrReference::format($qrRow['pay_reference'])) && str_contains($detail, 'data-qr-bill="printable"')
    && str_contains($detail, e($cn->documentName())) && str_contains($detail, '/credit-note?of=' . $qrInv->getId()) && !str_contains($detail, 'Buchungsdruck') && !str_contains($detail, 'confirm-discard') && !str_contains($detail, '>Vorschau<'));
check('P3C27b the mask\'s actions are its action row (`.z77-form-actions`, first — ADR-049): «Gutschrift erstellen …» and the credit-note link (to ITS mask) stay in the window (`data-window-link`), the PDF is a plain link to a new tab; the facts block stands under the positions, the badge «verbucht»',
    strpos($detail, 'z77-form-actions') < strpos($detail, 'be-list__section-title')
    && str_contains($detail, 'href="/backend/finance/invoice/credit-note?of=' . $qrInv->getId() . '" data-window-link')
    && str_contains($detail, 'href="/backend/finance/invoice/edit?id=' . $cn->getId() . '" data-window-link')
    && !str_contains($detail, '/detail?id=')
    && preg_match('/pdf\?id=\d+"[^>]*data-window-link/', $detail) === 0 && str_contains($detail, 'target="_blank"') && str_contains($detail, '>PDF</a>')
    && strpos($detail, 'name="rows[0][text]"') < strpos($detail, 'data-invoice-facts') && str_contains($detail, '>verbucht</span>'));
$useRequest(['id' => (string) $plainInv->getId()]);
$host = $invoiceHost();
$host->editAction();
$plainDetail = $renderMain($host);
check('P3C28 the mask of a DRAFT without payment part: editable (no refusal, «Speichern», the fieldset enabled); the facts say «Kein Zahlteil» with the reason; the draft\'s actions «Vorschau», «Entwurf löschen …» (in the window) and «Fakturieren …» (a plain link to the confirmation of THIS draft, outside the window); no final action',
    $host->context['editRefusal'] === null && str_contains($plainDetail, 'value="save"') && str_contains($plainDetail, '<fieldset class="be-form__fieldset">')
    && str_contains($plainDetail, 'data-qr-bill="missing"') && str_contains($plainDetail, 'Kein Zahlteil')
    && str_contains($plainDetail, '>Vorschau</a>') && str_contains($plainDetail, 'href="/backend/finance/invoice/confirm-discard?id=' . $plainInv->getId() . '" data-window-link')
    && str_contains($plainDetail, 'href="/backend/finance/invoice/confirm-finalize?' . e(http_build_query(['doc' => [$plainInv->getId() . ':' . $invoiceRow($plainInv->getId())['version']]])) . '"')
    && preg_match('/confirm-finalize\?[^"]*"[^>]*data-window-link/', $plainDetail) === 0
    && !str_contains($plainDetail, '/payment?id=') && !str_contains($plainDetail, '/credit-note?of=') && str_contains($plainDetail, '>in Fakturierung</span>'));
$p3c28bLock = 'data-dirty-locks="invoice-form-' . $plainInv->getId() . '"';
check('P3C28b rendered (DEBTOR-DIRTY-ACTIONS-001): the draft\'s form is `invoice-form-<id>`, its «Vorschau», «Entwurf löschen …» and «Fakturieren …» wait for it (`data-dirty-locks` + «Erst speichern …» title); the FINAL invoice\'s mask carries no lock and no fixed `invoice-form`',
    str_contains($plainDetail, 'id="invoice-form-' . $plainInv->getId() . '" autocomplete="off" data-dirty="clean"')
    && substr_count($plainDetail, $p3c28bLock) === 3
    && preg_match('/confirm-finalize\?[^"]*"[^>]*' . preg_quote($p3c28bLock, '/') . ' data-dirty-locks-title="Erst speichern. Fakturiert wird der gespeicherte Stand">Fakturieren …<\/a>/u', $plainDetail) === 1
    && str_contains($plainDetail, $p3c28bLock . ' data-dirty-locks-title="Erst speichern. Die Vorschau zeigt den gespeicherten Stand">Vorschau</a>')
    && str_contains($plainDetail, $p3c28bLock . ' data-dirty-locks-title="Erst speichern oder schliessen. Die Frage ersetzt das Fenster, die Änderungen gingen verloren">Entwurf löschen …</a>')
    && !str_contains($detail, 'data-dirty-locks') && str_contains($detail, 'id="invoice-form-' . $qrInv->getId() . '"') && !str_contains($detail . $plainDetail, 'id="invoice-form"'));
$useRequest(['id' => (string) $plainInv->getId()]);
$host = $invoiceHost();
$host->detailAction();
check('P3C28b `detail` stays as a thin 303 to the mask (bookmarks, external links); no detail template any more, the facts block is a partial of its own',
    $host->redirectedTo === '/backend/finance/invoice/edit?id=' . $plainInv->getId() && $host->layoutManager->sections === [] && $host->messageService->flashes === []
    && !is_file($package . '/res/view/templates/Backend/InvoiceController/detail.tpl.php') && is_file($package . '/res/view/templates/Backend/InvoiceController/_facts.tpl.php')
    && !str_contains(file_get_contents($package . '/src/Ui/InvoiceControllerTrait.php'), "invoicePage('detail'")
    && preg_match_all('#/detail\?id=#', implode('', array_map('file_get_contents', glob($package . '/res/view/templates/Backend/InvoiceController/*.tpl.php')))) === 0
    && preg_match_all('#(invoiceBase|documentBase)[^\n]{0,40}/detail\?id=#', implode('', array_map('file_get_contents', glob($package . '/res/view/templates/Backend/*/*.tpl.php')))) === 0);

// The journal detail answers ?ref= (financial).
$journalTraitSource = file_get_contents($pkgRoot . '/module-financial/src/Ui/JournalControllerTrait.php');
check('P3C29 financial\'s journal detail opens by ?ref={year}/{number} (findByRef) — the link a posting module stores', str_contains($journalTraitSource, "getGetParameter('ref')") && str_contains($journalTraitSource, 'findByRef('));

// The editor: new invoice → invoice().
$useRequest(['contact' => (string) $mid]);
$host = $invoiceHost();
$host->addAction();
$formHtml = $renderMain($host);
check('P3C30 GET add: the editor with the action bar first (ADR-049), the debtor preselected, the first active target preselected, empty rows; pickers: ACTIVE tax codes only (the shared module-vat list) and the account datalist (module-mandator); help attached (ADR-048)',
    $host->layoutManager->sections['main'] === ['Backend/InvoiceController/form'] && strpos($formHtml, 'z77-form-actions') < strpos($formHtml, 'name="invoice_date"')
    && str_contains($formHtml, 'name="contact" value="' . $mid . '"') && str_contains($formHtml, 'value="bank" selected')
    && count($host->context['form']->rows()) === \Z77\Module\Debtor\Ui\InvoiceForm::ROWS_NEW
    && array_filter($host->context['taxCodes'], fn($c) => !$c->isActive()) === [] && str_contains($formHtml, '<datalist id="invoice-accounts">') && str_contains($formHtml, 'list="invoice-accounts"')
    && $host->help->has() && $noScript($formHtml));
check('P3C30b the positions look and work like the order window\'s (owner 2026-11-12): core.js «rows» (`data-rows="rows"`), the SHARED row parts — kernel `partials/rowHandle` (⋮⋮ grip rendered hidden, ⇥ indent checkbox `rows[0][child]`, no «unter» switch) and `partials/rowText` (the line code as the VISIBLE eyebrow `rows[0][code]`, maxlength 16, above an autosize textarea with the first line as title) —, position numbers, line sums (`data-sum`, a lump sum counts once: `data-sum-single`) with debtor\'s shared totals, ONE row template; without the script «+ Zeile» (op=more) and × (op=remove:i) are submits',
    str_contains($formHtml, 'data-rows="rows"') && str_contains($formHtml, '<button type="button" class="be-rows__grip" data-row-grip hidden')
    && str_contains($formHtml, 'id="invoice-row-0-child" name="rows[0][child]" value="1" data-row-indent') && !str_contains($formHtml, 'be-switch__input')
    && str_contains($formHtml, 'class="be-input be-input--sm be-rows__eyebrow" type="text" id="invoice-row-0-code" name="rows[0][code]" value="" maxlength="16"')
    && str_contains($formHtml, 'id="invoice-row-0-text" name="rows[0][text]" rows="1" data-autosize="title"') && str_contains($formHtml, 'data-row-no>1</span>')
    && str_contains($formHtml, '<div class="be-form__block" data-sum data-price-mode>') && str_contains($formHtml, '<span data-sum-net>') && str_contains($formHtml, 'value="lump-sum" data-sum-single')
    && substr_count($formHtml, 'data-row-template="line"') === 1 && str_contains($formHtml, 'name="op" value="more" formnovalidate data-row-add="line"')
    && str_contains($formHtml, 'name="op" value="remove:0" formnovalidate data-row-remove'));
$post = [
    'contact' => (string) $mid, 'invoice_date' => '2026-07-01', 'service_from' => '2026-06-30', 'service_to' => '', 'price_mode' => 'net', 'terms' => '', 'target' => 'qr', 'op' => 'save',
    'rows' => [
        ['type' => 'service', 'text' => 'Paket Web', 'quantity' => '1', 'unit' => 'Stk', 'price' => '1\'000.00', 'discount' => '10', 'tax_code' => 'UN', 'account' => '3400'],
        ['type' => 'lump-sum', 'child' => '1', 'text' => 'davon Hosting', 'price' => '0.00', 'tax_code' => 'UN', 'account' => '3400'],
        ['type' => 'text', 'text' => 'Danke.'],
        ['type' => 'service', 'text' => '', 'quantity' => '', 'price' => ''],
    ],
];
$before = (int) $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'document.2607'");   // the form's invoice date 2026-07-01
$useRequest([], $post);
$host = $invoiceHost();
$host->addAction();
$newId  = (int) $db->fetchOne('SELECT MAX(id) FROM invoice');
$newDoc = $readInvoice($newId);
check('P3C31 POST add → invoice(): a new DRAFT in invoicing (no number, no range touched), the lines with the discount (10 % → 1000), the child beneath its parent, the empty row ignored, the target qr → QRR; redirect to its detail',
    (int) $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'document.2607'") === $before && $newDoc->getNumber() === null && $host->redirectedTo === '/backend/finance/invoice/edit?id=' . $newId
    && $newDoc->getLines()[0]->getDiscountPercent() === 1000 && $newDoc->getLines()[0]->getAmount()->toDecimal() === '900.00' && $newDoc->getLines()[1]->getParentLine() === $newDoc->getLines()[0]
    && count(array_filter($newDoc->getLines(), fn($l) => $l->type() !== LineType::Rounding)) === 3 && $newDoc->getPayment()->getReferenceType() === 'QRR' && !$newDoc->isPosted()
    && $host->messageService->flashes[0][0] === 'success');
$useRequest([], ['op' => 'more'] + $post);
$host = $invoiceHost();
$host->addAction();
check('P3C32 «+ Zeile» without the script is a submit (op=more): the same form back with more rows, nothing written', count($host->context['form']->rows()) === 4 + \Z77\Module\Debtor\Ui\InvoiceForm::MORE_ROWS && (int) $db->fetchOne('SELECT MAX(id) FROM invoice') === $newId);
// The group head in the editor (owner 2026-12-22): «+ Gruppe» and the closing row «Total {Titel}».
$groupPost = ['op' => 'add-group', 'rows' => [
    ['type' => 'group', 'text' => "Montage\nvor Ort"],
    ['type' => 'service', 'child' => '1', 'text' => 'Arbeit', 'quantity' => '2', 'price' => '60.00', 'tax_code' => 'UN', 'account' => '3400'],
    ['type' => 'text', 'child' => '1', 'text' => 'inkl. Anfahrt'],
    ['type' => 'lump-sum', 'child' => '1', 'text' => 'Material', 'price' => '30.00', 'tax_code' => 'UN', 'account' => '3400'],
    ['type' => 'service', 'text' => 'Ausserhalb', 'quantity' => '1', 'price' => '5.00', 'tax_code' => 'UN', 'account' => '3400'],
]] + $post;
$useRequest([], $groupPost);
$host = $invoiceHost();
$host->addAction();
$groupHtml = $renderMain($host);
$groupTplAt = strpos($groupHtml, '<template data-sum-group-template>');
$groupTotalAt = strpos($groupHtml, 'Total <span data-sum-group-title>Montage</span>');
check('P3C32g the group head in the editor (owner 2026-12-22): «+ Gruppe» after «+ Zeile» (op=add-group, the no-script submit: an empty group head appended, nothing written; its row template), the type «Gruppe» marked for «line sums» (`data-sum-group`), the head set off (`be-rows__row--group`, its whole text as the title, `data-sum-title`); the closing row «Total {Titel}» (the first line) after the group\'s LAST line with the sum of its lines (120.00 + 30.00, the text line counts nothing, the line after the group not at all), none for the new empty group; its template for core.js once',
    str_contains($groupHtml, 'name="op" value="add-group" formnovalidate data-row-add="group"><span aria-hidden="true">+</span> Gruppe</button>')
    && strpos($groupHtml, 'data-row-add="line"') < strpos($groupHtml, 'data-row-add="group"')
    && substr_count($groupHtml, '<template data-row-template="group">') === 1 && $groupTplAt !== false
    && str_contains($groupHtml, 'value="group" data-sum-group>Gruppe</option>') && str_contains($groupHtml, 'class="be-list__row be-rows__row be-rows__row--text be-rows__row--group"')
    && str_contains($groupHtml, 'name="rows[0][text]" rows="2" data-autosize data-help-key="text"') && str_contains($groupHtml, 'data-sum-title>Montage' . "\n" . 'vor Ort</textarea>')
    && substr_count($groupHtml, 'data-sum-group-total') === 2 && $groupTotalAt !== false && $groupTotalAt < $groupTplAt
    && strpos($groupHtml, 'name="rows[3][text]"') < $groupTotalAt && $groupTotalAt < strpos($groupHtml, 'name="rows[4][text]"')
    && str_contains(substr($groupHtml, $groupTotalAt, 200), 'data-sum-group-amount>150.00</span>')
    && array_column($host->context['form']->rows(), 'type') === ['group', 'service', 'text', 'lump-sum', 'service', 'group']
    && (int) $db->fetchOne('SELECT MAX(id) FROM invoice') === $newId,
    [$groupTotalAt, $groupTplAt, substr_count($groupHtml, 'data-sum-group-total')]);
$useRequest([], ['op' => 'remove:1'] + $post);
$host = $invoiceHost();
$host->addAction();
check('P3C32b × without the script is a submit (op=remove:i): the same form back without that row, the others in their order, nothing written',
    array_column($host->context['form']->rows(), 'text') === ['Paket Web', 'Danke.', ''] && (int) $db->fetchOne('SELECT MAX(id) FROM invoice') === $newId);
$bad = $post;
$bad['rows'][0]['quantity'] = '1.2345';
$bad['rows'][0]['tax_code'] = '';
$bad['rows'][2] = ['type' => 'text', 'text' => 'x', 'price' => '5.00'];
$useRequest([], $bad);
$host = $invoiceHost();
$host->addAction();
$badHtml = $renderMain($host);
check('P3C33 unreadable fields come back as ROW errors (quantity, tax code, a text row with a price) with «N Fehler» in the action bar — nothing written',
    $host->context['form']->rowError(0, 'quantity') !== '' && $host->context['form']->rowError(0, 'tax_code') !== '' && $host->context['form']->rowError(2, 'price') !== ''
    && str_contains($badHtml, 'z77-form-actions__errors') && str_contains($badHtml, 'for="invoice-row-0-quantity"') && (int) $db->fetchOne('SELECT MAX(id) FROM invoice') === $newId);
$refusedPost = $post;
$refusedPost['rows'][0]['account'] = '100';   // a group — the service's soft account check refuses
$useRequest([], $refusedPost);
$host = $invoiceHost();
$host->addAction();
check('P3C34 a refusal of the SERVICE comes back as the German general error on the form (account-not-postable), nothing written',
    str_contains(implode(' ', $host->context['form']->generalErrors()), 'Konto 100') && (int) $db->fetchOne('SELECT MAX(id) FROM invoice') === $newId);

// Edit → reinvoice() with the hidden version.
$useRequest(['id' => (string) $newId]);
$host = $invoiceHost();
$host->editAction();
$editHtml = $renderMain($host);
$v0 = (int) $invoiceRow($newId)['version'];
check('P3C35 GET edit: the form filled from the snapshot (the parent/child rows, 10 %, the target), the hidden VERSION and the entity token; the party fixed',
    str_contains($editHtml, 'name="version" value="' . $v0 . '"') && str_contains($editHtml, 'value="tok-invoice-' . $newId . '"')
    && $host->context['form']->rows()[1]['child'] === '1' && $host->context['form']->rows()[0]['discount'] === '10' && $host->context['form']->header('target') === 'qr'
    && str_contains($editHtml, 'type="hidden" name="contact"') && !str_contains($editHtml, '<select id="invoice-contact"'));
$editPost = ['entity_csrf' => "tok-invoice-{$newId}", 'version' => (string) $v0] + $post;
$editPost['rows'][0]['price'] = '1200.00';
$useRequest(['id' => (string) $newId], $editPost);
$host = $invoiceHost();
$host->editAction();
check('P3C36 POST edit → reinvoice(): still no number, the new price, the version bumped, redirect to the mask',
    $readInvoice($newId)->getLines()[0]->getAmount()->toDecimal() === '1080.00' && (int) $invoiceRow($newId)['version'] === $v0 + 1 && $readInvoice($newId)->getNumber() === null
    && $host->redirectedTo === '/backend/finance/invoice/edit?id=' . $newId);
$useRequest(['id' => (string) $newId], $editPost);   // the SAME (now stale) version again
$host = $invoiceHost();
$host->editAction();
check('P3C37 a stale version (the form of before the re-issue) is refused: flash, back to the mask, nothing changed', $host->messageService->flashes[0][0] === 'error'
    && str_contains($host->messageService->flashes[0][1], 'inzwischen geändert') && (int) $invoiceRow($newId)['version'] === $v0 + 1
    && $host->redirectedTo === '/backend/finance/invoice/edit?id=' . $newId);

// The editor as a WINDOW (ADR-047 addendum 2026-10-10, the journal's recipe; debtor.md DEBTOR-WIN-001).
$GLOBALS['z77TestFetch'] = true;
$useRequest(['id' => (string) $newId, '_origin' => 'region:invoice-find-list']);
$host = $invoiceHost();
$host->editAction();
$winHtml = $renderMain($host);
check('P3C37b fetched, the editor is a WINDOW: mask invoice-edit on invoice:<id> with its title, `_origin` carried back, the shared action row first (ADR-049 rev. 2026-10-10); no «Schliessen» — the × of the window closes it (there is no read view behind the mask, owner 2026-10-21; ADR-049 addendum 2026-12-08)',
    str_contains($winHtml, 'data-window="invoice-edit"') && str_contains($winHtml, 'data-window-entity="invoice:' . $newId . '"') && str_contains($winHtml, 'data-window-title=')
    && str_contains($winHtml, 'name="_origin" value="region:invoice-find-list"')
    && strpos($winHtml, 'z77-form-actions') < strpos($winHtml, 'name="invoice_date"') && strpos($winHtml, 'value="save"') < strpos($winHtml, 'value="more"')
    && !str_contains($winHtml, 'data-popup-close') && !str_contains($winHtml, '>Schliessen<') && !str_contains($winHtml, '/detail?id='));
$v1 = (int) $invoiceRow($newId)['version'];
$useRequest(['id' => (string) $newId], ['entity_csrf' => "tok-invoice-{$newId}", 'version' => (string) $v1, '_origin' => 'region:invoice-find-list'] + $editPost);
$host = $invoiceHost();
$answer = $host->editAction();
$commands = $answer instanceof \Z77\Core\Http\Response\FetchResponse ? (fn() => $this->commands)->call($answer) : [];
check('P3C37c a save in the window answers with INSTRUCTIONS for its origin: the mask back into the window (`edit`, since 2026-10-21), the document list (`invoice-find-list`) reloads, the flash in place — no redirect',
    $answer instanceof \Z77\Core\Http\Response\FetchResponse && $host->redirectedTo === null
    && $commands === [['action' => 'open-window', 'url' => '/backend/finance/invoice/edit?id=' . $newId, 'replace' => true], ['action' => 'refresh-region', 'name' => 'invoice-find-list']]
    && ($host->messageService->flashes[0][2] ?? '') === 'in-place' && (int) $invoiceRow($newId)['version'] === $v1 + 1);
$GLOBALS['z77TestFetch'] = false;

// Finalize batch with versions.
$second = $service($wireDi())->invoice($withTarget('qr', '2026-07-02'));
$pairA  = $newId . ':' . $invoiceRow($newId)['version'];
$pairB  = $second->getId() . ':' . $invoiceRow($second->getId())['version'];
$useRequest(['doc' => [$pairA, $pairB]]);
$host = $invoiceHost();
$host->confirmFinalizeAction();
$confirm = $renderMain($host);
check('P3C38 confirm-finalize («Fakturieren», ADR-054 — «Buchungsdruck» 2026-10-10 … 2026-10-23) lists the selection with its versions and one button that posts the same pairs IN THIS TAB (since 2026-10-22 the answer is the result list — no new tab, no data-submit-navigate)',
    count($host->context['documents']) === 2 && $host->context['stale'] === []
    && str_contains($confirm, 'value="' . $pairA . '"') && str_contains($confirm, 'value="' . $pairB . '"')
    && str_contains($confirm, 'action="/backend/finance/invoice/finalize" class="be-list__section"') && !str_contains($confirm, 'target="_blank"') && !str_contains($confirm, 'data-submit-navigate')
    && str_contains($confirm, '>Fakturieren</button>') && str_contains($confirm, 'Faktura-Journal') && !str_contains($confirm, 'Buchungsdruck'));
// B is re-issued between the look and the click: the whole batch is refused, nothing posted.
$service($wireDi())->reinvoice($second->getId(), (int) $invoiceRow($second->getId())['version'], $withTarget('qr', '2026-07-03'));
$journalBefore = $journalCount();
$useRequest([], ['doc' => [$pairA, $pairB]]);
$host = $invoiceHost();
$refusedAnswer = $host->finalizeAction();
check('P3C39 the booking print with a STALE version (B re-issued since): refused whole — A and B stay unnumbered in invoicing, no journal entry, no PDF; the NEW TAB shows the German message page (bookingRefused) saying why',
    $stateOf($newId) === 'invoicing' && $stateOf($second->getId()) === 'invoicing' && $invoiceRow($newId)['number'] === null && $journalCount() === $journalBefore
    && $refusedAnswer instanceof \Z77\Core\Http\Response\HtmlResponse && $host->bytes === [] && $host->messageService->flashes === []
    && $host->layoutManager->sections['main'] === ['Backend/InvoiceController/bookingRefused']
    && str_contains($host->context['message'], 'Nichts wurde fakturiert') && str_contains($renderMain($host), 'Zur Liste «In Fakturierung»'));
$useRequest(['doc' => [$pairA, $pairB]]);
$host = $invoiceHost();
$host->confirmFinalizeAction();
check('P3C40 … and the confirmation, asked again with the old selection, names B as stale and leaves it out', $host->context['stale'] === [$second->getId()] && count($host->context['documents']) === 1);
$pairB2 = $second->getId() . ':' . $invoiceRow($second->getId())['version'];
$useRequest([], ['doc' => [$pairA, $pairB2, 'garbage', '1:x']]);
$host = $invoiceHost();
$host->finalizeAction();
$numA = (int) $invoiceRow($newId)['number'];
$numB = (int) $invoiceRow($second->getId())['number'];
check('P3C41 «Fakturieren» with the CURRENT versions: both numbered (July, by invoice date: A 01.07. before B 03.07.), ISSUED — in the Faktura-Journal, NOTHING posted (ADR-054: no journal entry) — in one unit of work; the answer is a 303 to the RESULT LIST of exactly these two (`booking-result?ids=A,B`, step 3 of the mail plan — no PDF any more), the success flash «fakturiert … im Faktura-Journal»; junk values dropped',
    $stateOf($newId) === 'issued' && $stateOf($second->getId()) === 'issued' && $journalCount() === $journalBefore
    && intdiv($numA, 10000) === 2607 && $numB === $numA + 1
    && $host->redirectedTo === '/backend/finance/invoice/booking-result?ids=' . rawurlencode($newId . ',' . $second->getId()) && $host->bytes === []
    && $host->messageService->flashes[0][0] === 'success' && str_contains($host->messageService->flashes[0][1], 'fakturiert') && str_contains($host->messageService->flashes[0][1], 'Faktura-Journal') && !str_contains($host->messageService->flashes[0][1], 'definitiv'));
$p3cRevs = $db->fetchAllAssociative('SELECT * FROM invoice_revision WHERE invoice_id IN (?, ?) ORDER BY invoice_id', [$newId, $second->getId()]);
check('P3C41a each issued document carries its STAMP (ten hex digits), who / when issued it, and ONE archived version (invoice_revision, revision 1): the file under data/archive/debtor/2026/<number>-r1-<stamp>.pdf exists, its SHA-256 is the recorded one',
    count($p3cRevs) === 2 && array_filter($p3cRevs, function (array $r) use ($invoiceRow, $base): bool {
        $row = $invoiceRow((int) $r['invoice_id']);
        return preg_match('/^[0-9a-f]{10}$/', (string) $row['document_stamp']) === 1 && $r['document_stamp'] === $row['document_stamp'] && (int) $r['revision'] === 1
            && $row['issued_by'] === 'sachbearbeiter' && $row['issued_at'] !== null && $row['posted_at'] === null && $row['ledger_entry_ref'] === null
            && $r['file_path'] === 'data/archive/debtor/2026/' . $row['number'] . '-r1-' . $row['document_stamp'] . '.pdf'
            && is_file($base . '/' . $r['file_path']) && hash_file('sha256', $base . '/' . $r['file_path']) === $r['file_sha256'];
    }) === $p3cRevs, json_encode($p3cRevs));
$journalAfter = $journalCount();
$useRequest([], ['doc' => [$pairA, $pairB2]]);
$host = $invoiceHost();
$host->finalizeAction();
check('P3C41b IDEMPOTENT: the SAME selection again (a double click, a resubmit) — every document issued at the version it showed + 1 — answers the same result list again, nothing issued again, no flash, the numbers unchanged',
    $journalCount() === $journalAfter && $host->redirectedTo === '/backend/finance/invoice/booking-result?ids=' . rawurlencode($newId . ',' . $second->getId()) && $host->bytes === []
    && $host->messageService->flashes === [] && (int) $invoiceRow($newId)['number'] === $numA && (int) $invoiceRow($second->getId())['number'] === $numB);
$useRequest([], ['doc' => [$newId . ':' . $v0, $pairB2]]);   // A at a version OLDER than the one booked
$host = $invoiceHost();
$staleAnswer = $host->finalizeAction();
check('P3C41c anything else stale is REFUSED with the message page: a selection naming A at an older version (not the issued one) — nothing written, «Bereits fakturiert» names what is issued',
    $staleAnswer instanceof \Z77\Core\Http\Response\HtmlResponse && $host->bytes === [] && $journalCount() === $journalAfter
    && $host->layoutManager->sections['main'] === ['Backend/InvoiceController/bookingRefused']
    && in_array('Rechnung ' . $numA, $host->context['already'], true) && str_contains($renderMain($host), 'Bereits fakturiert'));
// «Journal verbuchen» (ADR-054): the two issued documents are posted — what the checks below (a final document, its credit note) need.
$p3cPosting = $postJournal();
check('P3C41d «Journal verbuchen» posts the journal — A and B: final, two journal entries (posting key invoice:{id}:final), posted by / at, one protocol naming both',
    $stateOf($newId) === 'final' && $stateOf($second->getId()) === 'final' && $journalCount() === $journalAfter + 2 && $p3cPosting->getDocumentCount() === 2
    && (int) $invoiceRow($newId)['journal_posting_id'] === $p3cPosting->getId() && $invoiceRow($newId)['posted_by'] === 'tester'
    && $entryRow((string) $invoiceRow($newId)['ledger_entry_ref'])['idempotency_key'] === 'invoice:' . $newId . ':final');
$useRequest(['id' => (string) $newId]);
$host = $invoiceHost();
$host->editAction();
$finalMask = $renderMain($host);
$finalVersion = (int) $invoiceRow($newId)['version'];
$useRequest(['id' => (string) $newId], ['entity_csrf' => "tok-invoice-{$newId}", 'version' => (string) $finalVersion] + $post);
$hostPost = $invoiceHost();
$hostPost->editAction();
check('P3C42 a final document is never edited: GET edit renders the mask read-only (the refusal with the credit-note sentence, the disabled fieldset, no «Speichern», the hidden version still rendered); a POST on it — even with the token and the current version — is refused with that sentence, back to the mask, nothing changed',
    $host->redirectedTo === null && $host->context['editRefusal'] === $service($wireDi())->editRefusal($readInvoice($newId)) && str_contains($host->context['editRefusal'], 'Gutschrift')
    && str_contains($finalMask, '<fieldset class="be-form__fieldset" disabled>') && !str_contains($finalMask, 'value="save"') && str_contains($finalMask, 'name="version" value="' . $finalVersion . '"')
    && $hostPost->redirectedTo === '/backend/finance/invoice/edit?id=' . $newId && $hostPost->messageService->flashes[0][0] === 'error' && str_contains($hostPost->messageService->flashes[0][1], 'Gutschrift')
    && (int) $invoiceRow($newId)['version'] === $finalVersion && $readInvoice($newId)->getLines()[0]->getAmount()->toDecimal() === '1080.00');

// The credit-note form: prefilled from the invoice.
$useRequest(['of' => (string) $newId]);
$host = $invoiceHost();
$host->creditNoteAction();
$cnForm = $host->context['form'];
$cnHtml = $renderMain($host);
check('P3C43 GET credit-note: service dates PREFILLED from the invoice, the lines prefilled (rounding left out), no payment target field, the party fixed',
    $cnForm->header('service_from') === '2026-06-30' && $cnForm->header('service_to') === '' && $cnForm->rows()[0]['text'] === 'Paket Web' && $cnForm->rows()[0]['price'] === '1200.00'
    && !str_contains($cnHtml, 'name="target"') && str_contains($cnHtml, 'Gutschrift zu Rechnung ' . $numA) && str_contains($cnHtml, 'type="hidden" name="contact"'));
$cnPost = ['contact' => '999999', 'invoice_date' => '2026-07-10', 'service_from' => '2026-06-30', 'service_to' => '', 'price_mode' => 'net', 'terms' => '', 'target' => 'qr',
    'rows' => [['type' => 'lump-sum', 'text' => 'Gutschrift Paket', 'price' => '100.00', 'tax_code' => 'UN', 'account' => '3400']]];
$useRequest(['of' => (string) $newId], $cnPost);
$host = $invoiceHost();
$host->creditNoteAction();
$cnId = (int) $db->fetchOne('SELECT MAX(id) FROM invoice');
$cnDoc = $readInvoice($cnId);
check('P3C44 POST credit-note with the dates unchanged → invoice(credit note): of THIS invoice, the party from the invoice (a posted contact id is ignored), the service date the invoice\'s, no payment part',
    $cnDoc->isCreditNote() && $cnDoc->getCreditNoteOf()?->getId() === $newId && $cnDoc->getContact()->getId() === $mid
    && $cnDoc->getServiceFrom()->format('Y-m-d') === '2026-06-30' && !$cnDoc->getPayment()->hasPaymentPart() && $host->redirectedTo === '/backend/finance/invoice/edit?id=' . $cnId);
$partial = $cnPost;
$partial['service_from'] = '2026-07-01';
$partial['service_to']   = '2026-07-31';
$useRequest(['of' => (string) $newId], $partial);
$host = $invoiceHost();
$host->creditNoteAction();
$cn2 = $readInvoice((int) $db->fetchOne('SELECT MAX(id) FROM invoice'));
check('P3C45 … a PARTIAL period typed in: the credit note carries its own dates (same rate — accepted)', $cn2->isCreditNote() && $cn2->getId() !== $cnId
    && $cn2->getServiceFrom()->format('Y-m-d') === '2026-07-01' && $cn2->getServiceTo()?->format('Y-m-d') === '2026-07-31');
$useRequest(['of' => (string) $plainInv->getId()]);
$host = $invoiceHost();
$host->creditNoteAction();
check('P3C46 a credit note against an invoice still in invoicing is refused on the screen (the draft is edited, not credited — wording 2026-10-13: «bearbeitet», no «neu fakturiert»)', $host->messageService->flashes[0][0] === 'error' && str_contains($host->messageService->flashes[0][1], 'bearbeitet') && !str_contains($host->messageService->flashes[0][1], 'neu fakturiert'));

// Payment target screen: the effective creditor block.
$useRequest([]);
$ptHost = new class {
    use PaymentTargetControllerTrait { listAction as public; }
    public array $context = [];
    public object $layoutManager;
    public object $help;   // the list's help (HELP-003, help audit 2026-11-14)
    public function __construct() { $this->layoutManager = new class { public array $sections = []; public function addPartials(string $n, string $p, string $ns, string $s = 'main'): void { $this->sections[$s][] = $p . '/' . $n; } }; $this->help = new \Z77\Core\Services\HelpService(); }
    protected function em() { return DI::getUnifiedEntityManager(); }
    protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
};
$ptHost->listAction();
$ptHtml = $renderer->partial('Backend/PaymentTargetController/listAction', $ptHost->context);
check('P3C47 the payment-target list shows the EFFECTIVE creditor per target — the holder\'s own name, the mandator\'s where empty, marked — and both IBAN kinds; its help in the toolbar (HELP-003) explains the dialog\'s fields',
    str_contains($ptHtml, 'Empfänger: Hans u/o Anna Muster') && str_contains($ptHtml, 'teils vom Mandanten') && str_contains($ptHtml, 'Empfänger: Neuer Inhaber GmbH')
    && str_contains($ptHtml, 'QR-IBAN') && str_contains($ptHtml, 'CH93 0076 2011 6238 5295 7')
    && $listHelp($ptHost, 'PaymentTargetController', 'Hilfe: Zahlungsziele')
    && str_contains($renderer->partial('Backend/PaymentTargetController/list.help', []), 'data-help-field="qr_iban"'));

// ── P3D. the PDF (owner 2026-10-06: FPDF through the kernel facade, the layouts as partials) ──

echo "P3D. The document as PDF: the layout pdf/invoice, the payment part at the foot, rendered on request\n";
$emD    = $wireDi();
$qrDoc  = $readInvoice($qrInv->getId());
$pdfDoc = \Z77\Module\Debtor\Pdf\InvoicePdf::of($qrDoc, $emD)->withoutCompression();
$pdfBin = $pdfDoc->output();
$custNo = $emD->getRepository(DebtorProfile::class)->findByContact($mid)->getCustomerNumber();
check('P3D1 a QR invoice renders: a PDF, the title is the document name, the letterhead (mandator) and the customer number are on it',
    str_starts_with($pdfBin, '%PDF-') && str_contains($pdfBin, '(' . $qrDoc->documentName() . ')') && str_contains($pdfBin, 'Harness AG') && str_contains($pdfBin, '(Kundennummer)') && str_contains($pdfBin, '(' . $custNo . ')'));
check('P3D2 … the payment part is there: receipt and payment-part titles, the account and the reference as printed, the amount grouped with a space, the Swiss cross fills',
    str_contains($pdfBin, '(Empfangsschein)') && str_contains($pdfBin, '(Zahlteil)') && str_contains($pdfBin, '(' . $pdfDoc->enc(QrBill::of($qrDoc)->formattedAccount()) . ')')
    && str_contains($pdfBin, '(' . QrBill::of($qrDoc)->formattedReference() . ')') && str_contains($pdfBin, '(Vor der Einzahlung abzutrennen)') && substr_count($pdfBin, ' re f') > 100);
check('P3D3 … no footer on the page with the payment part (the 105 mm zone stays clean), one page', str_contains($pdfBin, '/Count 1') && !str_contains($pdfBin, 'Seite 1 von'));
$withoutStamp = fn(string $pdf): string => preg_replace('~/CreationDate \([^)]*\)~', '', $pdf);
check('P3D4 the same document yields the same bytes up to the creation timestamp of the metadata (rendered from the snapshot, deterministic)',
    $withoutStamp(\Z77\Module\Debtor\Pdf\InvoicePdf::of($readInvoice($qrInv->getId()), $wireDi())->withoutCompression()->output()) === $withoutStamp($pdfBin));
check('P3D5 the file name is the document name in kebab-case lower', \Z77\Module\Debtor\Pdf\InvoicePdf::fileName($qrDoc) === 'rechnung-' . $qrDoc->getNumber() . '.pdf');

$service($wireDi())->finalize([$at($cn->getId())]);   // booked: its PDF is the real one (a draft's is the preview, P3E)
$cnDoc = $readInvoice($cn->getId());
$cnBin = \Z77\Module\Debtor\Pdf\InvoicePdf::of($cnDoc, $wireDi())->withoutCompression()->output();
check('P3D6 a credit note prints without a payment part and names the invoice it corrects', str_contains($cnBin, '(Gutschrift zu)') && !str_contains($cnBin, '(Zahlteil)') && str_contains($cnBin, '(' . $cnDoc->documentName() . ')'));
// The group head on paper (owner 2026-12-22): JG's lines as a preview — nothing written.
$gPdf = \Z77\Module\Debtor\Pdf\InvoicePdf::of($service($wireDi())->preview(InvoiceDraft::invoice($mid, day('2026-06-12'), day('2026-06-12'), 'CHF', $gLines())), $wireDi())->withoutCompression()->output();
$gAt  = static fn(string $t): int|false => strpos($gPdf, '(' . $t . ')');
check('P3D6b a group prints its title (every line, bold) with the code eyebrow and no amount, its lines beneath it, then the closing row «Total Montage» with their sum 115.50 after the LAST line; the group without lines is a heading only (no «Total Hinweise»); the document total stays 125.50',
    $gAt('G-1') !== false && $gAt('G-1') < $gAt('Montage') && $gAt('Montage') < $gAt('im Erdgeschoss') && $gAt('im Erdgeschoss') < $gAt('Monteur')
    && $gAt('Anfahrt') < $gAt('Total Montage') && $gAt('Total Montage') < $gAt('115.50') && $gAt('115.50') < $gAt('Hinweise') && $gAt('Hinweise') < $gAt('Beratung')
    && substr_count($gPdf, '(Total Montage)') === 1 && !str_contains($gPdf, '(Total Hinweise)') && str_contains($gPdf, '(125.50)'),
    [$gAt('G-1'), $gAt('Montage'), $gAt('Total Montage'), $gAt('115.50'), $gAt('Hinweise')]);

// A long invoice: the lines flow over pages, the running header on page 2, the payment part on the LAST page.
$emL   = $wireDi();
$longLines = [];
for ($i = 1; $i <= 45; $i++) {
    $longLines[] = LineDraft::service("Position {$i} — eine Leistung mit einem Text, der in der ersten Spalte umbricht, damit die Tabelle Platz braucht", '1.000', 'Stk', chf('10.00'), 'UN', '3400');
}
$longInv = $service($emL)->invoice(InvoiceDraft::invoice($mid, day('2026-06-12'), day('2026-06-12'), 'CHF', $longLines, paymentTargetCode: 'qr'));
$service($wireDi())->finalize([$at($longInv->getId())]);   // booked: the real PDF with number and payment part
$longDoc = $readInvoice($longInv->getId());
$longPdf = \Z77\Module\Debtor\Pdf\InvoicePdf::of($longDoc, $wireDi())->withoutCompression();
$longBin = $longPdf->output();
check('P3D7 45 lines: more than one page, the running header «Seite 2 von N» on the later pages, the table header repeated, the payment part once',
    $longPdf->pageNo() >= 2 && str_contains($longBin, 'Seite 2 von ' . $longPdf->pageNo()) && substr_count($longBin, '(Bezeichnung)') === $longPdf->pageNo() && substr_count($longBin, '(Zahlteil)') === 1);
// For the eye: Z77_PDF_SAMPLE_DIR=<dir> keeps the three documents as files (the harness database is gone at exit).
if (($sampleDir = getenv('Z77_PDF_SAMPLE_DIR')) !== false && is_dir($sampleDir)) {
    file_put_contents($sampleDir . '/rechnung-qr.pdf', \Z77\Module\Debtor\Pdf\InvoicePdf::of($qrDoc, $wireDi())->output());
    file_put_contents($sampleDir . '/rechnung-lang.pdf', \Z77\Module\Debtor\Pdf\InvoicePdf::of($longDoc, $wireDi())->output());
    file_put_contents($sampleDir . '/gutschrift.pdf', \Z77\Module\Debtor\Pdf\InvoicePdf::of($cnDoc, $wireDi())->output());
    echo "       samples written to {$sampleDir}\n";
}

// The action through the host: inline PDF, the file name, a missing id redirects.
$useRequest(['id' => $qrInv->getId()]);
$host = $invoiceHost();
$host->pdfAction();
check('P3D8 pdfAction(): application/pdf inline, named rechnung-N.pdf, the bytes of the document', $host->bytes['mime'] === 'application/pdf' && $host->bytes['inline'] === true
    && $host->bytes['filename'] === 'rechnung-' . $qrDoc->getNumber() . '.pdf' && str_starts_with($host->bytes['content'], '%PDF-'));
$useRequest(['id' => 999999]);
$host = $invoiceHost();
$host->pdfAction();
check('P3D9 … an unknown id → flash + redirect to the list', $host->redirectedTo !== null && $host->messageService->flashes !== []);
$useRequest(['id' => $qrInv->getId()]);
$host = $invoiceHost();
$host->editAction();
check('P3D10 the mask of a booked document offers «PDF» (a new tab) next to the other actions', str_contains($renderMain($host), '/pdf?id=' . $qrInv->getId()) && str_contains($renderMain($host), 'target="_blank"'));

// ── P3E. Preview and booking print (owner 2026-10-10: «a printed invoice with a number IS a document») ──

echo "P3E. A draft prints as a PREVIEW (no number, no payment part, no side effect); the booking print numbers in a fixed order; «Fakturiert» is gone\n";
$previewDraft = $service($wireDi())->invoice($withTarget('qr', '2026-06-15'));
$pvRow        = $invoiceRow($previewDraft->getId());
$journalPv    = $journalCount();
$rangesPv     = $db->fetchAllKeyValue("SELECT name, last_number FROM number_range WHERE name LIKE 'document.%'");
$pvPdf        = \Z77\Module\Debtor\Pdf\InvoicePdf::of($readInvoice($previewDraft->getId()), $wireDi())->withoutCompression();
$pvBin        = $pvPdf->output();
check('P3E1 the PDF of a DRAFT is a PREVIEW: watermark «Vorschau» and the red top line, the title «Rechnung — Vorschau» without a number, NO payment part (no receipt, no QR) but the note that it follows with «Fakturieren»',
    str_starts_with($pvBin, '%PDF-') && str_contains($pvBin, '(Vorschau)') && str_contains($pvBin, 'kein g') && str_contains($pvBin, 'Fakturieren')
    && str_contains($pvBin, '(Zahlteil folgt mit dem Fakturieren.)') && !str_contains($pvBin, 'Buchungsdruck') && !str_contains($pvBin, '(Empfangsschein)') && !str_contains($pvBin, '(Vor der Einzahlung abzutrennen)')
    && str_contains($pvBin, '(Rechnung \\(Vorschau\\))') && preg_match('/\(Rechnung 26\d{6}\)/', $pvBin) === 0);
$useRequest(['id' => $previewDraft->getId()]);
$host = $invoiceHost();
$host->pdfAction();
$host->pdfAction();
check('P3E2 … through the action (twice): inline, named «vorschau-rechnung-entwurf-{id}.pdf» — and NO side effect: still invoicing, no number, the same version and payment columns, no range moved, no journal entry',
    ($host->bytes['mime'] ?? '') === 'application/pdf' && $host->bytes['filename'] === 'vorschau-rechnung-entwurf-' . $previewDraft->getId() . '.pdf'
    && $invoiceRow($previewDraft->getId()) == $pvRow && $journalCount() === $journalPv
    && $db->fetchAllKeyValue("SELECT name, last_number FROM number_range WHERE name LIKE 'document.%'") == $rangesPv);
$useRequest(['id' => $previewDraft->getId()]);
$host = $invoiceHost();
$host->editAction();
$pvDetail = $renderMain($host);
check('P3E3 the mask of a draft: «Vorschau» (a new tab), «Speichern», «Fakturieren …» (a green confirm to the confirmation of THIS draft at its version); the payment part «pending» in the facts: the reference follows with the number',
    str_contains($pvDetail, '>Vorschau</a>') && str_contains($pvDetail, 'value="save"') && str_contains($pvDetail, 'be-btn be-btn--confirm') && str_contains($pvDetail, '>Fakturieren …</a>')
    && str_contains($pvDetail, 'confirm-finalize?' . e(http_build_query(['doc' => [$previewDraft->getId() . ':' . $pvRow['version']]])))
    && str_contains($pvDetail, 'data-qr-bill="pending"') && str_contains($pvDetail, 'folgt mit der Belegnummer beim Fakturieren') && !str_contains($pvDetail, 'Kein Zahlteil'));

// The booking print of a batch across two months: the numbers in a FIXED order (invoice date, then id), the ranges locked by name.
$b0920  = $service($wireDi())->invoice($oneLine($mid, '2026-09-20', '1.000', '10.00'));
$b0805 = $service($wireDi())->invoice($oneLine($mid, '2026-08-05', '1.000', '10.00'));
$b0902 = $service($wireDi())->invoice($oneLine($mid, '2026-09-02', '1.000', '10.00'));
$aug0  = (int) $rangeOf('document.2608');
$sep0  = (int) $rangeOf('document.2609');
$batch = $service($wireDi())->finalize([$at($b0920->getId()), $at($b0805->getId()), $at($b0902->getId())]);
check('P3E4 one booking print over two months: numbered by INVOICE DATE (05.08. → the next of document.2608; 02.09. and 20.09. → the next two of document.2609), returned in that order; each month gapless',
    array_map(fn($d) => $d->getId(), $batch) === [$b0805->getId(), $b0902->getId(), $b0920->getId()]
    && $batch[0]->getNumber() === 26080000 + $aug0 + 1 && $batch[1]->getNumber() === 26090000 + $sep0 + 1 && $batch[2]->getNumber() === 26090000 + $sep0 + 2
    && (int) $rangeOf('document.2608') === $aug0 + 1 && (int) $rangeOf('document.2609') === $sep0 + 2);
$refusedBatch = caught(fn() => $service($wireDi())->finalize([$at($previewDraft->getId()), $at($b0920->getId())]), InvoiceRefusedException::class);
check('P3E5 a batch naming a booked document is refused WHOLE (not-invoicing) — the draft in it keeps no number, no range moved',
    $refusedBatch?->reason === InvoiceRefusedException::NOT_INVOICING && $invoiceRow($previewDraft->getId())['number'] === null
    && (int) $rangeOf('document.2606') === (int) $rangesPv['document.2606'] && (int) $rangeOf('document.2609') === $sep0 + 2);

// «Fakturiert» is gone (owner 2026-10-10): no class, no column, no action, no view.
$useRequest([]);
$host = $invoiceHost();
$host->listAction();
$tabs = $renderSlot($host, 'hc2');
check('P3E6 the delivery flag «Fakturiert» of 2026-10-10 stays gone — «Fakturiert» is back as a STATE tab (ADR-054: issued, in the Faktura-Journal): six tabs «In Fakturierung» · «Fakturiert» · «Verbucht» · «Gutschriften» · «Ersetzt» · «Gelöscht» (no «Nicht fakturiert»), no «Fakturiert» column; no DeliveryService / DeliveryChannel, no delivered_* on the entity, no mark/unmark/booked/pdf-batch action in the trait',
    array_keys($host->context['views']) === ['invoicing', 'issued', 'final', 'credit', 'replaced', 'deleted'] && str_contains($tabs, '>Verbucht</a>') && str_contains($tabs, '>Fakturiert</a>') && !str_contains($tabs, '<small>') && !str_contains($tabs, 'Nicht fakturiert') && !str_contains($tabs, 'Definitiv')
    && !str_contains($renderList($host), 'Fakturiert')
    && !class_exists('Z77\\Module\\Debtor\\Services\\DeliveryService') && !enum_exists('Z77\\Module\\Debtor\\Entities\\DeliveryChannel')
    && !str_contains(file_get_contents($package . '/src/Entities/Invoice.php'), 'delivered')
    && preg_match('/function (markDelivered|unmarkDelivered|booked|pdfBatch)Action/', file_get_contents($package . '/src/Ui/InvoiceControllerTrait.php')) === 0);
$useRequest(['view' => 'credit']);
$host = $invoiceHost();
$host->listAction();
check('P3E7 «Gutschriften»: the credit-note drafts appear with «Entwurf» (first when sorted by number, newest first), the booked ones with their number',
    array_filter($host->context['documents'], fn($d) => !$d->isPosted()) !== [] && array_filter($host->context['documents'], fn($d) => $d->isPosted()) !== []
    && !$host->context['documents'][0]->isPosted() && str_contains($renderList($host), '>Entwurf</span>'));

// ── Q. P4 part 1: payments, discount and loss (plan §6.3, owner go 2026-10-06) ──

echo "Q. PaymentService::record(): a settlement on a FINAL invoice — allocations posted at once, the open amount derived\n";
use Z77\Module\Debtor\Payments\PaymentDraft;
use Z77\Module\Debtor\Services\PaymentService;
use Z77\Module\Debtor\Services\PaymentRefusedException;
$pay       = fn(UnifiedEntityManager $em) => new PaymentService($em, 'kassier');
$payRefusal = fn(callable $fn): ?string => caught($fn, PaymentRefusedException::class)?->reason;
$draftOn   = fn(int $invoiceId, string $date, string $payment, string $discount = '0.00', string $loss = '0.00', string $target = 'qr', ?string $note = null)
    => new PaymentDraft($invoiceId, day($date), chf($payment), chf($discount), chf($loss), $target, $note);
$mandatorAccounts = $db->fetchAssociative('SELECT account_receivable, account_discount, account_loss FROM mandator');
$paymentCount     = fn() => $count('payment');
$allocationCount  = fn() => $count('payment_allocation');
$journalBefore    = $journalCount();

// inv1: final, gross 162.15, a final credit note of 54.05 → open 108.10 (section L).
$emQ  = $wireDi();
$openBefore = $service($emQ)->openAmount($readInvoice($inv1->getId()));
$p1   = $pay($emQ)->record($draftOn($inv1->getId(), '2026-04-02', '100.00', '8.10', '0.00', 'qr', 'Bank-Eingang 2.4.'));
$a1   = $p1->getAllocations();
check('Q1 a payment of 100.00 plus 8.10 Skonto on the invoice open at 108.10: one payment row, two allocations (payment, discount), both posted, the open amount is 0.00',
    $openBefore->toDecimal() === '108.10' && $p1->getId() !== null && $paymentCount() === 1 && $allocationCount() === 2
    && count($a1) === 2 && $a1[0]->kind()->value === 'payment' && $a1[1]->kind()->value === 'discount'
    && $a1[0]->getLedgerEntryRef() !== null && $a1[1]->getLedgerEntryRef() !== null && $a1[0]->getLedgerEntryRef() !== $a1[1]->getLedgerEntryRef()
    && $service($wireDi())->openAmount($readInvoice($inv1->getId()))->isZero() && $journalCount() === $journalBefore + 2
    && $p1->getPaymentTargetCode() === 'qr' && $p1->getNote() === 'Bank-Eingang 2.4.' && $p1->getCreatedBy() === 'kassier' && $p1->getSourceType() === 'manual');
$pl = $entryLines((string) $a1[0]->getLedgerEntryRef());
check('Q2 the payment posting: the target\'s bank account 1020 DEBIT 100.00 | receivable CREDIT 100.00, no tax data, text «Zahlung Rechnung n · name», source payment/{id}',
    count($pl) === 2 && $pl[0]['account_number'] === '1020' && $pl[0]['debit'] === '100.00' && $pl[0]['tax_code'] === null
    && $pl[1]['account_number'] === $mandatorAccounts['account_receivable'] && $pl[1]['credit'] === '100.00'
    && (function () use ($db, $a1, $p1, $inv1, $readInvoice): bool {
        $e = $db->fetchAssociative('SELECT e.text, e.source_type, e.source_ref, e.idempotency_key FROM journal_entry e JOIN fiscal_year y ON y.id = e.fiscal_year_id WHERE CONCAT(y.code, \'/\', e.number) = ?', [$a1[0]->getLedgerEntryRef()]);
        return str_starts_with($e['text'], 'Zahlung ' . $readInvoice($inv1->getId())->documentName() . ' · ') && $e['source_type'] === 'payment' && $e['source_ref'] === (string) $p1->getId() && $e['idempotency_key'] === 'allocation:' . $a1[0]->getId();
    })());
$dl = $entryLines((string) $a1[1]->getLedgerEntryRef());
$discountLine = array_values(array_filter($dl, fn($r) => $r['account_number'] === $mandatorAccounts['account_discount']));
$vatLine      = array_values(array_filter($dl, fn($r) => $r['account_number'] === '2200'));
$recvLine     = array_values(array_filter($dl, fn($r) => $r['account_number'] === $mandatorAccounts['account_receivable']));
check('Q3 the Skonto posting (one code UN 8.1 %): discount account DEBIT 7.49 with UN 810, base −7.49, tax −0.61 | 2200 DEBIT 0.61 | receivable CREDIT 8.10 — turnover and VAT reduced proportionally, Σ debit = Σ credit',
    count($dl) === 3 && count($discountLine) === 1 && $discountLine[0]['debit'] === '7.49' && $discountLine[0]['tax_code'] === 'UN' && (int) $discountLine[0]['tax_rate'] === 810
    && $discountLine[0]['tax_base'] === '-7.49' && $discountLine[0]['tax_amount'] === '-0.61'
    && count($vatLine) === 1 && $vatLine[0]['debit'] === '0.61' && count($recvLine) === 1 && $recvLine[0]['credit'] === '8.10');
check('Q4 the detail reads the allocations back with their payments, oldest first', (function () use ($pay, $wireDi, $readInvoice, $inv1): bool {
    $rows = $pay($em = $wireDi())->allocationsOf($readInvoice($inv1->getId()));
    return count($rows) === 2 && $rows[0]->getPayment()->getNote() === 'Bank-Eingang 2.4.' && $rows[0]->getAmount()->toDecimal() === '100.00' && $rows[1]->getAmount()->toDecimal() === '8.10';
})());

echo "Q. … refusals — nothing written, nothing posted\n";
$before = [$paymentCount(), $allocationCount(), $journalCount()];
$inv2Open = $service($wireDi())->openAmount($readInvoice($inv2->getId()));
check('Q5 an invoice already settled takes nothing more (over-allocation); more than the open amount is refused too',
    $payRefusal(fn() => $pay($wireDi())->record($draftOn($inv1->getId(), '2026-04-03', '0.01'))) === PaymentRefusedException::OVER_ALLOCATION
    && $payRefusal(fn() => $pay($wireDi())->record($draftOn($inv2->getId(), '2026-04-03', $inv2Open->add(chf('0.01'))->toDecimal()))) === PaymentRefusedException::OVER_ALLOCATION);
$stillInvoicing = $service($wireDi())->invoice($oneLine($mid, '2026-07-01', '1.000', '10.00'));
check('Q6 a credit note is not paid (credit-note); a document in invoicing is not settleable (not-final); an unknown document (not-found)',
    $payRefusal(fn() => $pay($wireDi())->record($draftOn($cn->getId(), '2026-07-01', '1.00'))) === PaymentRefusedException::CREDIT_NOTE
    && $payRefusal(fn() => $pay($wireDi())->record($draftOn($stillInvoicing->getId(), '2026-07-01', '1.00'))) === PaymentRefusedException::NOT_FINAL
    && $payRefusal(fn() => $pay($wireDi())->record($draftOn(999999, '2026-07-01', '1.00'))) === PaymentRefusedException::NOT_FOUND);
check('Q7 all three at 0.00 (nothing); a negative amount (amount); a payment without a target (target-required); an unknown, an inactive target, a target without a postable account (target-…); a value date before the invoice date (date)',
    $payRefusal(fn() => $pay($wireDi())->record($draftOn($inv2->getId(), '2026-04-03', '0.00'))) === PaymentRefusedException::NOTHING
    && $payRefusal(fn() => $pay($wireDi())->record($draftOn($inv2->getId(), '2026-04-03', '-1.00'))) === PaymentRefusedException::AMOUNT
    && $payRefusal(fn() => $pay($wireDi())->record($draftOn($inv2->getId(), '2026-04-03', '1.00', '0.00', '0.00', ''))) === PaymentRefusedException::TARGET_REQUIRED
    && $payRefusal(fn() => $pay($wireDi())->record($draftOn($inv2->getId(), '2026-04-03', '1.00', '0.00', '0.00', 'nope'))) === PaymentRefusedException::TARGET_UNKNOWN
    && $payRefusal(fn() => $pay($wireDi())->record($draftOn($inv2->getId(), '2020-01-01', '1.00'))) === PaymentRefusedException::DATE
    && (function () use ($wireDi, $pay, $draftOn, $inv2, $payRefusal, $base, $withIid): bool {
        $em = $wireDi();
        $md = new DebtorMasterData($em);
        // Its own QR-IBAN — an IBAN is unique across the targets.
        $sleeping = new PaymentTarget(['code' => 'sleeping', 'label' => 'Inaktiv', 'qr_iban' => $withIid('31000'), 'account_number' => '1020']);
        $md->saveTarget($sleeping);
        $md->setTargetActive($sleeping, false);
        // Rows the validator would refuse (no account, an account the chart lacks) — written raw, as an old file or a hand edit could leave them.
        $file = $base . '/data/framework/debtor/payment_targets.json';
        $rows = json_decode(file_get_contents($file), true);
        $rows[] = ['id' => 901, 'code' => 'noacct', 'label' => 'Ohne Konto', 'iban' => 'CH9300762011623852957', 'qr_iban' => '', 'account_number' => '', 'active' => true];
        $rows[] = ['id' => 902, 'code' => 'badacct', 'label' => 'Falsches Konto', 'iban' => 'CH9300762011623852957', 'qr_iban' => '', 'account_number' => '9999', 'active' => true];
        file_put_contents($file, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $payRefusal(fn() => $pay($wireDi())->record($draftOn($inv2->getId(), '2026-04-03', '1.00', '0.00', '0.00', 'noacct'))) === PaymentRefusedException::TARGET_ACCOUNT
            && $payRefusal(fn() => $pay($wireDi())->record($draftOn($inv2->getId(), '2026-04-03', '1.00', '0.00', '0.00', 'badacct'))) === PaymentRefusedException::TARGET_ACCOUNT
            && $payRefusal(fn() => $pay($wireDi())->record($draftOn($inv2->getId(), '2026-04-03', '1.00', '0.00', '0.00', 'sleeping'))) === PaymentRefusedException::TARGET_INACTIVE;
    })());
check('Q8 … and none of them wrote a row or posted an entry', [$paymentCount(), $allocationCount(), $journalCount()] === $before);

echo "Q. … a write-off, and the ledger's refusal rolls the settlement back WHOLE\n";
$emQ2 = $wireDi();
$p2   = $pay($emQ2)->record(new PaymentDraft($inv2->getId(), day('2026-05-01'), chf('0.00'), chf('0.00'), $inv2Open, '', 'uneinbringlich'));
$ll   = $entryLines((string) $p2->getAllocations()[0]->getLedgerEntryRef());
$sumD = array_sum(array_map(fn($r) => (int) str_replace('.', '', $r['debit']), $ll));
$sumC = array_sum(array_map(fn($r) => (int) str_replace('.', '', $r['credit']), $ll));
check('Q9 a pure write-off (loss = the open amount, no money, no target): one allocation of kind loss on the loss account with the tax split, Σ debit = Σ credit = the amount, the invoice is settled',
    $p2->getAmount()->isZero() && $p2->getPaymentTargetCode() === '' && count($p2->getAllocations()) === 1 && $p2->getAllocations()[0]->kind()->value === 'loss'
    && $sumD === $sumC && $sumD === (int) str_replace('.', '', $inv2Open->toDecimal())
    && count(array_filter($ll, fn($r) => $r['account_number'] === $mandatorAccounts['account_loss'])) >= 1
    && count(array_filter($ll, fn($r) => $r['account_number'] === $mandatorAccounts['account_receivable'] && $r['credit'] === $inv2Open->toDecimal())) === 1
    && $service($wireDi())->openAmount($readInvoice($inv2->getId()))->isZero());
$emQ3 = $wireDi();
$inv3 = $service($emQ3)->invoice($oneLine($mid, '2026-06-01', '1.000', '50.00'));
$service($emQ3)->finalize([$at($inv3->getId())]);
$before = [$paymentCount(), $allocationCount(), $journalCount()];
$ledgerRefusal = caught(fn() => $pay($wireDi())->record($draftOn($inv3->getId(), '2027-01-05', '20.00')), \Z77\Module\Debtor\Accounting\AccountingRefusedException::class);
check('Q10 a payment dated in a year the ledger has not opened (2027): the ledger refuses inside the unit of work — the payment and its allocation are rolled back, no entry, the open amount unchanged',
    $ledgerRefusal !== null && [$paymentCount(), $allocationCount(), $journalCount()] === $before && $service($wireDi())->openAmount($readInvoice($inv3->getId()))->toDecimal() === '54.05');
check('Q11 a partial payment leaves the rest open; a second one settles it', (function () use ($pay, $wireDi, $draftOn, $inv3, $service, $readInvoice): bool {
    $pay($wireDi())->record($draftOn($inv3->getId(), '2026-06-10', '20.00'));
    $afterFirst = $service($wireDi())->openAmount($readInvoice($inv3->getId()))->toDecimal();
    $pay($wireDi())->record($draftOn($inv3->getId(), '2026-06-20', '34.05'));
    return $afterFirst === '34.05' && $service($wireDi())->openAmount($readInvoice($inv3->getId()))->isZero();
})());
check('Q12 the entities are immutable: no setter on Payment / PaymentAllocation, an allocation of 0.00 is refused, a negative payment amount is refused, a second markPosted() throws',
    array_filter(get_class_methods(\Z77\Module\Debtor\Entities\Payment::class), fn($m) => str_starts_with($m, 'set')) === []
    && array_filter(get_class_methods(\Z77\Module\Debtor\Entities\PaymentAllocation::class), fn($m) => str_starts_with($m, 'set')) === []
    && throws(fn() => (new \Z77\Module\Debtor\Entities\Payment(day('2026-01-01'), chf('1.00'), 'qr', '1020', null, 'x', new \DateTimeImmutable()))->allocate($readInvoice($inv3->getId()), \Z77\Module\Debtor\Entities\AllocationKind::Payment, chf('0.00')), \InvalidArgumentException::class)
    && throws(fn() => new \Z77\Module\Debtor\Entities\Payment(day('2026-01-01'), chf('-1.00'), 'qr', '1020', null, 'x', new \DateTimeImmutable()), \InvalidArgumentException::class)
    && (function () use ($readInvoice, $inv3): bool { $a = (new \Z77\Module\Debtor\Entities\Payment(day('2026-01-01'), chf('1.00'), 'qr', '1020', null, 'x', new \DateTimeImmutable()))->allocate($readInvoice($inv3->getId()), \Z77\Module\Debtor\Entities\AllocationKind::Payment, chf('1.00')); $a->markPosted('2026/9'); return throws(fn() => $a->markPosted(null), \LogicException::class); })());

echo "Q. … the screen: «Zahlung erfassen» as a page form, the document's mask shows the settlements\n";
$emQ4 = $wireDi();
$inv4 = $service($emQ4)->invoice($oneLine($mid, '2026-06-02', '2.000', '50.00'));
$service($emQ4)->finalize([$at($inv4->getId())]);
$useRequest(['id' => $inv4->getId()]);
$host = $invoiceHost();
$host->paymentAction();
$formHtml = $renderMain($host);
check('Q13 GET: the form with the value date (today), the three amounts, the ACCOUNT with the postable accounts as datalist (the document\'s target account proposed), «Rest als Verlust», the open amount in the title',
    ($host->layoutManager->sections['main'] ?? []) === ['Backend/InvoiceController/payment'] && str_contains($formHtml, 'name="payment"') && str_contains($formHtml, 'name="discount"') && str_contains($formHtml, 'name="loss"')
    && str_contains($formHtml, 'name="account"') && str_contains($formHtml, 'list="payment-accounts"') && str_contains($formHtml, 'name="rest_loss"') && !str_contains($formHtml, 'name="target"')
    && str_contains($formHtml, 'offen ' . '108.10') && str_contains($formHtml, 'value="' . date('Y-m-d') . '"'));
$useRequest(['id' => $inv4->getId()], ['date' => '2026-06-15', 'payment' => 'abc', 'discount' => '', 'loss' => '', 'account' => '1020', 'note' => '']);
$host = $invoiceHost();
$host->paymentAction();
check('Q14 POST with an unreadable amount: the form comes back with the field error, nothing recorded', $host->redirectedTo === null && str_contains($renderMain($host), 'höchstens zwei Dezimalen') && $paymentCount() === 4);
$useRequest(['id' => $inv4->getId()], ['date' => '2026-06-15', 'payment' => '100.00', 'discount' => '8.10', 'loss' => '', 'account' => '1020', 'note' => 'Eingang']);
$host = $invoiceHost();
$host->paymentAction();
check('Q15 POST with 100.00 + 8.10 Skonto: recorded and posted, flash, redirect to the mask', $host->redirectedTo === '/backend/finance/invoice/edit?id=' . $inv4->getId() && ($host->messageService->flashes[0][0] ?? '') === 'success'
    && str_contains($host->messageService->flashes[0][1], '108.10') && $paymentCount() === 5 && $service($wireDi())->openAmount($readInvoice($inv4->getId()))->isZero());
$useRequest(['id' => $inv4->getId()]);
$host = $invoiceHost();
$host->editAction();
$detailHtml = $renderMain($host);
check('Q16 the mask\'s facts block: the «Zahlungen» row with both allocations and their journal references and «ändern» (in the window), «Offen» shows «bezahlt», no «Zahlung erfassen» button any more',
    str_contains($detailHtml, 'Zahlung 100.00') && str_contains($detailHtml, 'Konto 1020') && str_contains($detailHtml, 'Skonto 8.10') && str_contains($detailHtml, 'Buchung 2026/') && str_contains($detailHtml, '>bezahlt<')
    && preg_match('/payment\?id=' . $inv4->getId() . '&amp;payment=\d+" data-window-link[^>]*>ändern</', $detailHtml) === 1 && !str_contains($detailHtml, '/payment?id=' . $inv4->getId() . '"'));
$useRequest(['id' => $stillInvoicing->getId()], ['date' => '2026-06-15', 'payment' => '1.00', 'discount' => '', 'loss' => '', 'account' => '1020', 'note' => '']);
$host = $invoiceHost();
$host->paymentAction();
check('Q17 a document in invoicing: no form, back to the mask with the refusal; the mask of an OPEN final invoice offers the button', $host->redirectedTo === '/backend/finance/invoice/edit?id=' . $stillInvoicing->getId() && ($host->messageService->flashes[0][0] ?? '') === 'error'
    && (function () use ($useRequest, $invoiceHost, $renderMain, $service, $wireDi, $oneLine, $mid, $at): bool {
        $em = $wireDi(); $inv = $service($em)->invoice($oneLine($mid, '2026-06-03', '1.000', '10.00')); $service($em)->finalize([$at($inv->getId())]);
        $useRequest(['id' => $inv->getId()]); $h = $invoiceHost(); $h->editAction();
        return str_contains($renderMain($h), 'href="/backend/finance/invoice/payment?id=' . $inv->getId() . '" data-window-link>Zahlung erfassen …</a>');
    })());

echo "Q. … correcting and removing a settlement while the year is open (owner 2026-10-06): the postings change with it, logged in the journal\n";
$changeRows = fn(int $entryId) => $db->fetchAllAssociative('SELECT action, changed_by FROM journal_entry_change WHERE entry_id = ? ORDER BY id', [$entryId]);
$entryIdOf  = fn(string $ref) => (int) $db->fetchOne('SELECT e.id FROM journal_entry e JOIN fiscal_year y ON y.id = e.fiscal_year_id WHERE CONCAT(y.code, \'/\', e.number) = ?', [$ref]);
$emU   = $wireDi();
$p4    = $pay($emU)->allocationsOf($readInvoice($inv4->getId()))[0]->getPayment();
$p4Id  = (int) $p4->getId();
$refsBefore = array_map(fn($a) => $a->getLedgerEntryRef(), $p4->getAllocations());
$journalBefore = $journalCount();
$updated = $pay($wireDi())->update($p4Id, 1, new PaymentDraft($inv4->getId(), day('2026-06-16'), chf('90.00'), chf('18.10'), chf('0.00'), '', 'per Kasse', '1000'));
$refsAfter = array_map(fn($a) => $a->getLedgerEntryRef(), $updated->getAllocations());
$pl = $entryLines((string) $refsAfter[0]);
$dl = $entryLines((string) $refsAfter[1]);
check('Q18 update() with the same kinds: the header revised (date, account 1000 = Kasse, note), version 2, the SAME journal numbers amended in place — 1000 DEBIT 90.00 | receivable CREDIT 90.00; the Skonto entry now 18.10 —, one change row update per entry, no new entry',
    $updated->getVersion() === 2 && $updated->getDate()->format('Y-m-d') === '2026-06-16' && $updated->getAccountNumber() === '1000' && $updated->getNote() === 'per Kasse' && $updated->getChangedBy() === 'kassier'
    && $refsAfter === $refsBefore && $journalCount() === $journalBefore
    && $pl[0]['account_number'] === '1000' && $pl[0]['debit'] === '90.00' && $pl[1]['credit'] === '90.00'
    && count(array_filter($dl, fn($r) => $r['account_number'] === $mandatorAccounts['account_receivable'] && $r['credit'] === '18.10')) === 1
    && array_column($changeRows($entryIdOf((string) $refsAfter[0])), 'action') === ['update'] && array_column($changeRows($entryIdOf((string) $refsAfter[1])), 'action') === ['update']
    && $service($wireDi())->openAmount($readInvoice($inv4->getId()))->isZero());
$discountEntryId = $entryIdOf((string) $refsAfter[1]);
$updated2 = $pay($wireDi())->update($p4Id, 2, new PaymentDraft($inv4->getId(), day('2026-06-16'), chf('90.00'), chf('0.00'), chf('18.10'), '', 'per Kasse', '1000'));
$kinds2   = array_map(fn($a) => $a->kind()->value, $updated2->getAllocations());
check('Q19 update() that drops the Skonto and adds a Verlust: the Skonto allocation withdrawn and its entry RETRACTED (gone, change row delete, number a gap), a loss allocation posted anew (a new number), the payment entry untouched',
    $kinds2 === ['payment', 'loss'] && $updated2->getVersion() === 3 && $db->fetchOne('SELECT COUNT(*) FROM journal_entry WHERE id = ?', [$discountEntryId]) == 0
    && array_column($changeRows($discountEntryId), 'action') === ['update', 'delete'] && $updated2->getAllocations()[0]->getLedgerEntryRef() === $refsAfter[0]
    && $updated2->getAllocations()[1]->getLedgerEntryRef() !== null && $updated2->getAllocations()[1]->getLedgerEntryRef() !== $refsAfter[1]
    && count(array_filter($entryLines((string) $updated2->getAllocations()[1]->getLedgerEntryRef()), fn($r) => $r['account_number'] === $mandatorAccounts['account_loss'])) >= 1
    && $service($wireDi())->openAmount($readInvoice($inv4->getId()))->isZero());
check('Q20 refusals of update(): a stale version (conflict), more than invoice + own allocations allow (over-allocation), an unknown payment (not-found), a draft for another invoice (not-found) — nothing changed',
    $payRefusal(fn() => $pay($wireDi())->update($p4Id, 1, new PaymentDraft($inv4->getId(), day('2026-06-16'), chf('90.00'), chf('0.00'), chf('18.10'), '', null, '1000'))) === PaymentRefusedException::CONFLICT
    && $payRefusal(fn() => $pay($wireDi())->update($p4Id, 3, new PaymentDraft($inv4->getId(), day('2026-06-16'), chf('200.00'), chf('0.00'), chf('0.00'), '', null, '1000'))) === PaymentRefusedException::OVER_ALLOCATION
    && $payRefusal(fn() => $pay($wireDi())->update(999999, 1, new PaymentDraft($inv4->getId(), day('2026-06-16'), chf('1.00'), chf('0.00'), chf('0.00'), '', null, '1000'))) === PaymentRefusedException::NOT_FOUND
    && $payRefusal(fn() => $pay($wireDi())->update($p4Id, 3, new PaymentDraft($inv3->getId(), day('2026-06-16'), chf('1.00'), chf('0.00'), chf('0.00'), '', null, '1000'))) === PaymentRefusedException::NOT_FOUND
    && $pay($wireDi())->find($p4Id)->getVersion() === 3);
$paymentEntryId = $entryIdOf((string) $refsAfter[0]);
$lossEntryId    = $entryIdOf((string) $updated2->getAllocations()[1]->getLedgerEntryRef());
$before = [$paymentCount(), $allocationCount(), $journalCount()];
$pay($wireDi())->delete($p4Id, 3);
check('Q21 delete(): both entries retracted (gone, change rows delete), the payment and its allocations gone, the invoice open again at 108.10; a stale delete → conflict, a second delete → not-found',
    [$paymentCount(), $allocationCount(), $journalCount()] === [$before[0] - 1, $before[1] - 2, $before[2] - 2]
    && $db->fetchOne('SELECT COUNT(*) FROM journal_entry WHERE id IN (?, ?)', [$paymentEntryId, $lossEntryId]) == 0
    && array_slice($changeRows($paymentEntryId), -1)[0]['action'] === 'delete' && array_slice($changeRows($lossEntryId), -1)[0]['action'] === 'delete'
    && $service($wireDi())->openAmount($readInvoice($inv4->getId()))->toDecimal() === '108.10'
    && $payRefusal(fn() => $pay($wireDi())->delete($p4Id, 3)) === PaymentRefusedException::NOT_FOUND);
// The screen: «Rest als Verlust», the account chosen freely, edit and delete through the pages.
$useRequest(['id' => $inv4->getId()], ['date' => '2026-06-20', 'payment' => '100.00', 'discount' => '', 'loss' => '', 'rest_loss' => '1', 'account' => '1020', 'note' => 'Rest ausgebucht']);
$host = $invoiceHost();
$host->paymentAction();
$restPayment = $pay($wireDi())->allocationsOf($readInvoice($inv4->getId()))[0]->getPayment();
check('Q22 «Rest als Verlust ausbuchen»: 100.00 paid, the remaining 8.10 goes to the loss account by itself — recorded, posted, the invoice settled',
    $host->redirectedTo === '/backend/finance/invoice/edit?id=' . $inv4->getId() && array_map(fn($a) => $a->kind()->value . ':' . $a->getAmount()->toDecimal(), $restPayment->getAllocations()) === ['payment:100.00', 'loss:8.10']
    && $service($wireDi())->openAmount($readInvoice($inv4->getId()))->isZero());
$useRequest(['id' => $inv4->getId(), 'payment' => $restPayment->getId()]);
$host = $invoiceHost();
$host->paymentAction();
$editHtml = $renderMain($host);
check('Q23 GET the edit form (?payment=): prefilled with the payment\'s values, the entity token and the version, «Löschen …» offered',
    str_contains($editHtml, 'value="100.00"') && str_contains($editHtml, 'value="8.10"') && str_contains($editHtml, 'value="1020"') && str_contains($editHtml, 'value="Rest ausgebucht"')
    && str_contains($editHtml, 'name="version" value="' . $restPayment->getVersion() . '"') && str_contains($editHtml, 'tok-payment-' . $restPayment->getId()) && str_contains($editHtml, 'confirm-payment-delete?id='));
$useRequest(['id' => $inv4->getId(), 'payment' => $restPayment->getId()], ['entity_csrf' => 'tok-payment-' . $restPayment->getId(), 'version' => $restPayment->getVersion(), 'date' => '2026-06-20', 'payment' => '58.10', 'discount' => '', 'loss' => '50.00', 'account' => '1000', 'note' => 'Kasse']);
$host = $invoiceHost();
$host->paymentAction();
$edited = $pay($wireDi())->find((int) $restPayment->getId());
check('Q24 POST the edit: amended — 58.10 per Kasse (1000) and 50.00 loss, the same journal numbers, flash, redirect; a POST with a wrong entity token is sent back with the conflict flash',
    $host->redirectedTo === '/backend/finance/invoice/edit?id=' . $inv4->getId() && ($host->messageService->flashes[0][0] ?? '') === 'success' && str_contains($host->messageService->flashes[0][1], 'geändert')
    && $edited->getAccountNumber() === '1000' && array_map(fn($a) => $a->getAmount()->toDecimal(), $edited->getAllocations()) === ['58.10', '50.00']
    && array_map(fn($a) => $a->getLedgerEntryRef(), $edited->getAllocations()) === array_map(fn($a) => $a->getLedgerEntryRef(), $restPayment->getAllocations())
    && (function () use ($useRequest, $invoiceHost, $inv4, $edited): bool {
        $useRequest(['id' => $inv4->getId(), 'payment' => $edited->getId()], ['entity_csrf' => 'wrong', 'version' => $edited->getVersion(), 'date' => '2026-06-20', 'payment' => '1.00', 'discount' => '', 'loss' => '', 'account' => '1000', 'note' => '']);
        $h = $invoiceHost(); $h->paymentAction();
        return $h->redirectedTo !== null && ($h->messageService->flashes[0][0] ?? '') === 'error';
    })());
$useRequest(['id' => $inv4->getId(), 'payment' => $edited->getId()]);
$host = $invoiceHost();
$host->confirmPaymentDeleteAction();
$confirmHtml = $renderMain($host);
// Fetched: the payment form and its delete confirmation are WINDOW contents (DEBTOR-WIN-001).
$GLOBALS['z77TestFetch'] = true;
$useRequest(['id' => $inv4->getId(), 'payment' => $edited->getId(), '_origin' => 'region:debtor-find-list']);
$host = $invoiceHost();
$host->paymentAction();
$payWin = $renderMain($host);
$useRequest(['id' => $inv4->getId(), 'payment' => $edited->getId(), '_origin' => 'region:debtor-find-list']);
$host = $invoiceHost();
$host->confirmPaymentDeleteAction();
$delWin = $renderMain($host);
$GLOBALS['z77TestFetch'] = false;
check('Q24b fetched, «Zahlung ändern» is a window (mask invoice-payment on payment:<id>, `_origin` carried): one action row first — Änderung verbuchen · Löschen … · Abbrechen, the last two stay in the window; the delete confirmation is the next content of that window, its bar first',
    str_contains($payWin, 'data-window="invoice-payment"') && str_contains($payWin, 'data-window-entity="payment:' . $edited->getId() . '"')
    && str_contains($payWin, 'name="_origin" value="region:debtor-find-list"')
    && preg_match('/z77-form-actions.*?Änderung verbuchen.*?confirm-payment-delete[^"]*" data-window-link>Löschen.*?edit\?id=' . $inv4->getId() . '" data-window-link>Abbrechen/s', $payWin) === 1
    && strpos($payWin, 'z77-form-actions') < strpos($payWin, 'name="date"')
    && str_contains($delWin, 'data-window="invoice-payment-delete"') && str_contains($delWin, 'name="_origin" value="region:debtor-find-list"')
    && strpos($delWin, 'z77-form-actions') < strpos($delWin, 'wird gelöscht') && str_contains($delWin, 'be-btn--danger'));
$useRequest(['id' => $inv4->getId(), 'payment' => $edited->getId()], ['entity_csrf' => 'tok-payment-' . $edited->getId(), 'version' => $edited->getVersion()]);
$host = $invoiceHost();
$host->paymentDeleteAction();
check('Q25 the confirmation page names the postings that go; the POST deletes — flash, redirect, the invoice open again at 108.10, the payment gone',
    str_contains($confirmHtml, 'Zahlung löschen') && str_contains($confirmHtml, 'wird gelöscht') && str_contains($confirmHtml, 'name="version"')
    && $host->redirectedTo === '/backend/finance/invoice/edit?id=' . $inv4->getId() && ($host->messageService->flashes[0][0] ?? '') === 'success'
    && $pay($wireDi())->find((int) $edited->getId()) === null && $service($wireDi())->openAmount($readInvoice($inv4->getId()))->toDecimal() === '108.10');

// ── R. P4 part 2: the CAMT.054 import (plan §6.4) ──────────────────────

echo "R. CamtReader: a camt.054 file becomes data — header, IBAN, every entry flagged\n";
use Z77\Module\Debtor\Payments\CamtReader;
use Z77\Module\Debtor\Services\BankImportService;
use Z77\Module\Debtor\Services\BankImportRefusedException;
use Z77\Module\Debtor\Entities\BankMessage;
use Z77\Module\Debtor\Entities\BankTransaction;
/**
 * A camt.054.001.08 file as a Swiss bank sends it, reduced to what the reader reads — the party
 * NESTED as .08 has it (`Dbtr/Pty/Nm`, review 2026-10-13: the fixture used to build the .04 shape
 * under the .08 namespace, so the `Pty` path never ran). $version '04' builds a camt.054.001.04
 * file (`Dbtr/Nm` directly). A transaction's `ultimate` adds an `UltmtDbtr` — '' = one WITHOUT a name.
 */
$camtXml = function (string $msgId, array $txs, string $iban = '', string $version = '08') use ($lower): string {
    $party = static function (?string $name, string $city) use ($version): string {
        $inner = ($name !== null ? '<Nm>' . htmlspecialchars($name, ENT_XML1) . '</Nm>' : '') . '<PstlAdr><TwnNm>' . htmlspecialchars($city, ENT_XML1) . '</TwnNm></PstlAdr>';
        return $version === '04' ? $inner : '<Pty>' . $inner . '</Pty>';
    };
    $iban = $iban !== '' ? $iban : $lower;
    $entries = '';
    foreach ($txs as $i => $t) {
        $amount = $t['amount'];
        $ccy    = $t['ccy'] ?? 'CHF';
        $rmt    = '';
        if (!empty($t['ref'])) {
            $rmt = '<RmtInf><Strd><CdtrRefInf><Tp><CdOrPrtry><Prtry>' . ($t['type'] ?? 'QRR') . '</Prtry></CdOrPrtry></Tp><Ref>' . $t['ref'] . '</Ref></CdtrRefInf></Strd></RmtInf>';
        } elseif (!empty($t['ustrd'])) {
            $rmt = '<RmtInf><Ustrd>' . htmlspecialchars($t['ustrd'], ENT_XML1) . '</Ustrd></RmtInf>';
        }
        $entries .= '<Ntry><Amt Ccy="' . $ccy . '">' . $amount . '</Amt><CdtDbtInd>' . (($t['debit'] ?? false) ? 'DBIT' : 'CRDT') . '</CdtDbtInd>'
            . (!empty($t['reversal']) ? '<RvslInd>true</RvslInd>' : '')
            . '<Sts>BOOK</Sts><BookgDt><Dt>' . $t['date'] . '</Dt></BookgDt><ValDt><Dt>' . $t['date'] . '</Dt></ValDt><AcctSvcrRef>' . ($t['txid'] ?? ('TX' . ($i + 1))) . '</AcctSvcrRef>'
            . '<NtryDtls><TxDtls><Refs><AcctSvcrRef>' . ($t['txid'] ?? ('TX' . ($i + 1))) . '</AcctSvcrRef><EndToEndId>NOTPROVIDED</EndToEndId></Refs><Amt Ccy="' . $ccy . '">' . $amount . '</Amt>'
            . '<RltdPties><Dbtr>' . $party($t['name'] ?? 'Muster GmbH', $t['city'] ?? 'Bern') . '</Dbtr>'
            . (array_key_exists('ultimate', $t) ? '<UltmtDbtr>' . $party($t['ultimate'] === '' ? null : $t['ultimate'], 'Olten') . '</UltmtDbtr>' : '') . '</RltdPties>'
            . $rmt . '</TxDtls></NtryDtls></Ntry>';
    }
    return '<?xml version="1.0" encoding="UTF-8"?><Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.054.001.' . $version . '"><BkToCstmrDbtCdtNtfctn><GrpHdr><MsgId>' . $msgId . '</MsgId><CreDtTm>2026-07-02T06:15:00</CreDtTm></GrpHdr>'
        . '<Ntfctn><Id>' . $msgId . '-N</Id><CreDtTm>2026-07-02T06:15:00</CreDtTm><Acct><Id><IBAN>' . $iban . '</IBAN></Id></Acct>' . $entries . '</Ntfctn></BkToCstmrDbtCdtNtfctn></Document>';
};
$emR  = $wireDi();
$invA = $service($emR)->invoice($oneLine($mid, '2026-06-05', '1.000', '100.00'));
$invB = $service($emR)->invoice($oneLine($mid, '2026-06-06', '1.000', '50.00'));
$invC = $service($emR)->invoice($oneLine($mid, '2026-06-07', '1.000', '100.00'));
$service($emR)->finalize([$at($invA->getId()), $at($invB->getId()), $at($invC->getId())]);
$qrrOf = fn(int $customer, int $number) => QrReferenceLayout::forDocument($customer, $number);
$fileR = CamtReader::read($camtXml('MSG-R1', [
    ['amount' => '108.10', 'date' => '2026-07-01', 'ref' => $qrrOf(1000, $invA->getNumber()), 'txid' => 'A1'],
    ['amount' => '54.05', 'date' => '2026-07-01', 'ustrd' => 'Zahlung Rechnung ' . $invB->getNumber() . ' Danke', 'txid' => 'B1'],
    ['amount' => '20.00', 'date' => '2026-07-01', 'ref' => $qrrOf(1000, 999999), 'txid' => 'C1'],
    ['amount' => '20.00', 'date' => '2026-07-01', 'ref' => substr($qrrOf(1000, $invA->getNumber()), 0, 26) . (((int) substr($qrrOf(1000, $invA->getNumber()), -1) + 1) % 10), 'txid' => 'D1'],
    ['amount' => '20.00', 'date' => '2026-07-01', 'ref' => $qrrOf(999999, $invA->getNumber()), 'txid' => 'E1'],
    ['amount' => '12.00', 'date' => '2026-07-01', 'debit' => true, 'txid' => 'F1', 'ustrd' => 'Gebühren'],
    ['amount' => '7.00', 'date' => '2026-07-01', 'ustrd' => 'ohne Angabe', 'txid' => 'G1'],
]));
check('R1 the reader: message id, creation date, the IBAN normalized, seven entries in order with tx ref, amount, currency, the reference type (QRR / NON), the reference, the message, the debtor; the debit flagged',
    $fileR->messageId === 'MSG-R1' && $fileR->createdOn->format('Y-m-d') === '2026-07-02' && $fileR->iban === $lower && count($fileR->entries) === 7
    && $fileR->entries[0]->txRef === 'A1' && $fileR->entries[0]->amount === '108.10' && $fileR->entries[0]->currency === 'CHF' && $fileR->entries[0]->referenceType === 'QRR' && $fileR->entries[0]->reference === $qrrOf(1000, $invA->getNumber()) && $fileR->entries[0]->isCredit
    && $fileR->entries[1]->referenceType === 'NON' && str_contains($fileR->entries[1]->remittance, 'Rechnung ' . $invB->getNumber()) && $fileR->entries[1]->debtorName === 'Muster GmbH' && $fileR->entries[1]->debtorCity === 'Bern'
    && !$fileR->entries[5]->isCredit && $fileR->entries[0]->valueDate->format('Y-m-d') === '2026-07-01');
$fileR04 = CamtReader::read($camtXml('MSG-R1-04', [['amount' => '5.00', 'date' => '2026-07-01', 'ustrd' => 'x', 'txid' => 'V4', 'name' => 'Alte Bank AG', 'city' => 'Chur']], '', '04'));
$fileUlt = CamtReader::read($camtXml('MSG-R1-U', [
    ['amount' => '5.00', 'date' => '2026-07-01', 'ustrd' => 'x', 'txid' => 'U1', 'name' => 'Zahler AG', 'city' => 'Bern', 'ultimate' => ''],
    ['amount' => '5.00', 'date' => '2026-07-01', 'ustrd' => 'x', 'txid' => 'U2', 'name' => 'Zahler AG', 'city' => 'Bern', 'ultimate' => 'Endkunde GmbH'],
]));
check('R1b … the party in BOTH shapes: .08 nests it (Dbtr/Pty/Nm — R1\'s fixture is .08 as banks send it), .04 has it directly (Dbtr/Nm); an UltmtDbtr WITHOUT a name falls back to Dbtr (review 2026-10-13), one with a name wins',
    str_contains($camtXml('X', [['amount' => '1.00', 'date' => '2026-07-01', 'txid' => 'X']]), '<Dbtr><Pty><Nm>') && str_contains($camtXml('X', [['amount' => '1.00', 'date' => '2026-07-01', 'txid' => 'X']], '', '04'), '<Dbtr><Nm>')
    && $fileR04->entries[0]->debtorName === 'Alte Bank AG' && $fileR04->entries[0]->debtorCity === 'Chur'
    && $fileUlt->entries[0]->debtorName === 'Zahler AG' && $fileUlt->entries[0]->debtorCity === 'Bern'
    && $fileUlt->entries[1]->debtorName === 'Endkunde GmbH' && $fileUlt->entries[1]->debtorCity === 'Olten');
check('R2 the reader refuses what is not XML (not-xml) and XML that is no camt.054 (not-camt054)',
    caught(fn() => CamtReader::read('nope'), BankImportRefusedException::class)?->reason === BankImportRefusedException::NOT_XML
    && caught(fn() => CamtReader::read('<?xml version="1.0"?><Document><Other/></Document>'), BankImportRefusedException::class)?->reason === BankImportRefusedException::NOT_CAMT054);

echo "R. … import: stored once, every credit matched or set aside with the reason\n";
$bank   = fn(UnifiedEntityManager $em) => new BankImportService($em, 'bankimport');
$msgR1  = $bank($wireDi())->import($camtXml('MSG-R1', [
    ['amount' => '108.10', 'date' => '2026-07-01', 'ref' => $qrrOf(1000, $invA->getNumber()), 'txid' => 'A1'],
    ['amount' => '54.05', 'date' => '2026-07-01', 'ustrd' => 'Zahlung Rechnung ' . $invB->getNumber() . ' Danke', 'txid' => 'B1'],
    ['amount' => '20.00', 'date' => '2026-07-01', 'ref' => $qrrOf(1000, 999999), 'txid' => 'C1'],
    ['amount' => '20.00', 'date' => '2026-07-01', 'ref' => substr($qrrOf(1000, $invA->getNumber()), 0, 26) . (((int) substr($qrrOf(1000, $invA->getNumber()), -1) + 1) % 10), 'txid' => 'D1'],
    ['amount' => '20.00', 'date' => '2026-07-01', 'ref' => $qrrOf(999999, $invA->getNumber()), 'txid' => 'E1'],
    ['amount' => '12.00', 'date' => '2026-07-01', 'debit' => true, 'txid' => 'F1', 'ustrd' => 'Gebühren'],
    ['amount' => '7.00', 'date' => '2026-07-01', 'ustrd' => 'ohne Angabe', 'txid' => 'G1'],
]), 'camt054-r1.xml');
$txR1   = $msgR1->getTransactions();
$stateR = fn(int $i) => $txR1[$i]->state()->value;
check('R3 the message row: id, IBAN, the payment target the IBAN resolved to (qr), file and importer; seven transactions stored with their positions',
    $msgR1->getId() !== null && $msgR1->getMessageId() === 'MSG-R1' && $msgR1->getIban() === $lower && $msgR1->getPaymentTargetCode() === 'qr' && $msgR1->getFileName() === 'camt054-r1.xml' && $msgR1->getImportedBy() === 'bankimport'
    && $count('bank_message') === 1 && $count('bank_transaction') === 7 && array_map(fn($t) => $t->getPosition(), $txR1) === [1, 2, 3, 4, 5, 6, 7]);
check('R4 matching: a valid QRR (customer 1000 + the document number) → matched to that invoice; a NON naming «Rechnung n» → matched with a note; an unknown document, a wrong check digit, another customer → unmatched with the reason; a debit → ignored; no reference and no number → unmatched',
    $stateR(0) === 'matched' && $txR1[0]->getInvoice()?->getId() === $invA->getId() && $txR1[0]->getNote() === null
    && $stateR(1) === 'matched' && $txR1[1]->getInvoice()?->getId() === $invB->getId() && str_contains((string) $txR1[1]->getNote(), 'Mitteilung')
    && $stateR(2) === 'unmatched' && str_contains((string) $txR1[2]->getNote(), 'nicht gibt')
    && $stateR(3) === 'unmatched' && str_contains((string) $txR1[3]->getNote(), 'ungültig')
    && $stateR(4) === 'unmatched' && str_contains((string) $txR1[4]->getNote(), 'Kundennummer 999999')
    && $stateR(5) === 'ignored' && str_contains((string) $txR1[5]->getNote(), 'Belastung')
    && $stateR(6) === 'unmatched' && $msgR1->countPerState() === ['unmatched' => 4, 'matched' => 2, 'booked' => 0, 'ignored' => 1]);
$before = [$count('bank_message'), $count('bank_transaction')];
// An IBAN of no target at all — the raw rows of Q7 carry CH93…, so a fresh QR-IBAN with an IID nobody uses.
check('R5 the same message again → duplicate-message (naming the earlier import); an IBAN that is no active payment target → target-unknown; nothing written',
    caught(fn() => $bank($wireDi())->import($camtXml('MSG-R1', [['amount' => '1.00', 'date' => '2026-07-01', 'ustrd' => 'x']]), 'again.xml'), BankImportRefusedException::class)?->reason === BankImportRefusedException::DUPLICATE_MESSAGE
    && caught(fn() => $bank($wireDi())->import($camtXml('MSG-R2', [['amount' => '1.00', 'date' => '2026-07-01', 'ustrd' => 'x']], $withIid('30500')), 'other.xml'), BankImportRefusedException::class)?->reason === BankImportRefusedException::TARGET_UNKNOWN
    && [$count('bank_message'), $count('bank_transaction')] === $before);

echo "R. … book: a payment per matched transaction, in one unit of work; two credits on one invoice; the overpayment remainder; already settled\n";
$journalBefore = $journalCount();
$bookedR1 = $bank($wireDi())->book((int) $msgR1->getId());
$txB      = $bookedR1->getTransactions();
$payRow   = fn(int $id) => $db->fetchAssociative('SELECT * FROM payment WHERE id = ?', [$id]);
check('R6 book(): the two matched transactions are booked — a payment each (source camt, ref camt:{msg}:{tx}, the value date, the target\'s account 1020), two journal entries, both invoices settled; the unmatched and ignored ones untouched',
    $txB[0]->state()->value === 'booked' && $txB[1]->state()->value === 'booked' && $txB[0]->getPayment() !== null && $txB[1]->getPayment() !== null
    && $payRow((int) $txB[0]->getPayment()->getId())['source_type'] === 'camt' && $payRow((int) $txB[0]->getPayment()->getId())['source_ref'] === 'camt:MSG-R1:A1'
    && $payRow((int) $txB[0]->getPayment()->getId())['payment_date'] === '2026-07-01' && $payRow((int) $txB[0]->getPayment()->getId())['account_number'] === '1020' && $payRow((int) $txB[0]->getPayment()->getId())['payment_target_code'] === 'qr'
    && $journalCount() === $journalBefore + 2 && $service($wireDi())->openAmount($readInvoice($invA->getId()))->isZero() && $service($wireDi())->openAmount($readInvoice($invB->getId()))->isZero()
    && $txB[0]->getRemainder()->isZero() && $txB[2]->state()->value === 'unmatched' && $txB[5]->state()->value === 'ignored'
    && $bookedR1->countPerState() === ['unmatched' => 4, 'matched' => 0, 'booked' => 2, 'ignored' => 1]);
$msgR3 = $bank($wireDi())->import($camtXml('MSG-R3', [
    ['amount' => '50.00', 'date' => '2026-07-03', 'ref' => $qrrOf(1000, $invC->getNumber()), 'txid' => 'C-first'],
    ['amount' => '70.00', 'date' => '2026-07-03', 'ref' => $qrrOf(1000, $invC->getNumber()), 'txid' => 'C-second'],
    ['amount' => '30.00', 'date' => '2026-07-03', 'ref' => $qrrOf(1000, $invA->getNumber()), 'txid' => 'A-again'],
]), 'camt054-r3.xml');
$bookedR3 = $bank($wireDi())->book((int) $msgR3->getId());
$txC      = $bookedR3->getTransactions();
check('R7 two credits for ONE invoice in one file (108.10 open): the first books 50.00, the second sees 58.10 open and books that — 11.90 stay as its REMAINDER (overpayment, noted); the invoice is settled, not overpaid',
    $txC[0]->state()->value === 'booked' && $txC[0]->getPayment()?->getAmount()->toDecimal() === '50.00' && $txC[0]->getRemainder()->isZero()
    && $txC[1]->state()->value === 'booked' && $txC[1]->getPayment()?->getAmount()->toDecimal() === '58.10' && $txC[1]->getRemainder()->toDecimal() === '11.90' && str_contains((string) $txC[1]->getNote(), 'Überzahlung')
    && $service($wireDi())->openAmount($readInvoice($invC->getId()))->isZero());
check('R8 a credit for an invoice already settled books NOTHING: the transaction goes back to unmatched with the reason, nothing posted for it',
    $txC[2]->state()->value === 'unmatched' && $txC[2]->getPayment() === null && str_contains((string) $txC[2]->getNote(), 'bereits beglichen')
    && $bookedR3->countPerState()['booked'] === 2);
check('R9 book() with nothing matched → nothing-to-book; an unknown message → not-found',
    caught(fn() => $bank($wireDi())->book((int) $msgR3->getId()), BankImportRefusedException::class)?->reason === BankImportRefusedException::NOTHING_TO_BOOK
    && caught(fn() => $bank($wireDi())->book(999999), BankImportRefusedException::class)?->reason === BankImportRefusedException::NOT_FOUND);

echo "R. … assign and ignore: the office steers what the file could not say\n";
$invD = $service($wireDi())->invoice($oneLine($mid, '2026-06-08', '1.000', '10.00'));
$service($wireDi())->finalize([$at($invD->getId())]);
$invD = $readInvoice($invD->getId());   // numbered by the booking print — in ANOTHER unit of work's EntityManager
$txG  = $txB[6];   // 7.00 «ohne Angabe», unmatched
$assigned = $bank($wireDi())->assign((int) $txG->getId(), $invD->getNumber());
check('R10 assign(): an unmatched credit named to a final invoice by document number → matched — the import\'s note kept, «Manuell zugeordnet.» appended (BANK-IMPORT-DUP-002); an unknown number → invoice-unknown; a document in invoicing has NO number to name (owner 2026-10-10); a booked transaction → state',
    $assigned->state()->value === 'matched' && $assigned->getInvoice()?->getId() === $invD->getId()
    && str_contains((string) $assigned->getNote(), 'keine Belegnummer') && str_ends_with((string) $assigned->getNote(), '. Manuell zugeordnet.')
    && caught(fn() => $bank($wireDi())->assign((int) $txB[2]->getId(), 999999), BankImportRefusedException::class)?->reason === BankImportRefusedException::INVOICE_UNKNOWN
    && $readInvoice($stillInvoicing->getId())->getNumber() === null
    && caught(fn() => $bank($wireDi())->assign((int) $txB[0]->getId(), $invD->getNumber()), BankImportRefusedException::class)?->reason === BankImportRefusedException::STATE);
$ignored = $bank($wireDi())->ignore((int) $txB[2]->getId(), true);
$back    = $bank($wireDi())->ignore((int) $txB[2]->getId(), false, 'doch prüfen');
check('R11 ignore() sets a credit aside and takes it back; the booked assignment then books 7.00 on the 10.80 invoice (3.80 stays open)',
    $ignored->state()->value === 'ignored' && $back->state()->value === 'unmatched' && $back->getNote() === 'doch prüfen'
    && $bank($wireDi())->book((int) $msgR1->getId())->countPerState()['booked'] === 3 && $service($wireDi())->openAmount($readInvoice($invD->getId()))->toDecimal() === '3.80');

echo "R. … the close check: an unbooked credit dated in the year BLOCKS\n";
$unbooked2026 = (int) $db->fetchOne("SELECT COUNT(*) FROM bank_transaction WHERE state IN ('unmatched', 'matched') AND value_date BETWEEN '2026-01-01' AND '2026-12-31'");
$ask2026      = $ycAsk('2026-01-01', '2026-12-31');
$bankFindings = array_values(array_filter($ask2026->blocking(), fn($f) => str_starts_with($f->reference, 'bank-transaction:')));
check('R12 UnbookedTransactionsCheck: one BLOCKING finding per unbooked transaction of 2026 (bank-transaction:{id}, the message named), none for 2025; a booked or ignored one does not count',
    $unbooked2026 > 0 && count($bankFindings) === $unbooked2026 && str_contains($bankFindings[0]->message, 'MSG-R') && str_contains($bankFindings[0]->message, 'nicht verbucht')
    && array_filter($ycAsk('2025-01-01', '2025-12-31')->blocking(), fn($f) => str_starts_with($f->reference, 'bank-transaction:')) === []);

echo "R. … the screens: list with the upload, the message detail, the actions through the host\n";
$useRequest([]);
$host = $bankHost();
$host->listAction();
$listHtml = $renderer->partial('Backend/BankImportController/listAction', $host->context);
$actHtml = $renderer->partial('Backend/BankImportController/act', $host->context);
check('R13 the list: the imported messages with their counts, newest first, and no intro band (no #bank-upload since the hint sweep 2026-12-22, D7: a drop lands on the work column); the upload form (file, csrf, multipart) is the action cell (UPLOAD-001, 2026-10-10)',
    str_contains($actHtml, 'type="file"') && str_contains($actHtml, 'enctype="multipart/form-data"') && str_contains($actHtml, 'name="csrf_token"') && str_contains($listHtml, 'MSG-R3') && str_contains($listHtml, 'MSG-R1')
    && strpos($listHtml, 'MSG-R3') < strpos($listHtml, 'MSG-R1') && count($host->context['messages']) === 2
    && !str_contains($listHtml, 'id="bank-upload"') && !str_contains($listHtml, 'be-form__hint') && ($host->layoutManager->sections['hc1'] ?? []) === ['Backend/BankImportController/act']
    && !str_contains($listHtml, 'type="file"'));
$bankListHelp = $renderer->partial('Backend/BankImportController/list.help', []);
$bankListHost = $host;
$useRequest(['id' => $msgR1->getId()]);
$host = $bankHost();
$host->detailAction();
check('R13b the list\'s help (HELP-003): attached with `toolbar: true` («Hilfe» at the right end of the toolbar); camt.054, the upload in the action cell, nothing booked on reading, «Verbuchen» on the message; the message detail carries its OWN help (help audit 2026-11-14) — in the top bar, not the list\'s',
    $listHelp($bankListHost, 'BankImportController', 'Hilfe: Zahlungseingänge')
    && str_contains($bankListHelp, 'camt.054 Upload') && str_contains($bankListHelp, 'verbucht wird dabei nichts') && str_contains($bankListHelp, '<strong>Verbuchen</strong>')
    && $host->help->has() && !$host->help->inToolbar() && $host->help->title() === 'Hilfe: Meldung'
    && str_contains($renderer->partial('Backend/BankImportController/detail.help', []), '<strong>Verbuchen</strong>'));
$detailHtml = implode('', array_map(fn($p) => $renderer->partial($p, $host->context), $host->layoutManager->sections['main'] ?? []));
$r14Rows = array_column(array_map(fn($h) => [preg_match('/^(\d+)"/', $h, $m) === 1 ? (int) $m[1] : 0, $h], array_slice(explode('data-bank-transaction="', $detailHtml), 1)), 1, 0);
$r14Bad  = (function () use ($db, $msgR1, $r14Rows, $service, $wireDi, $readInvoice): array {
    $bad = [];
    foreach ($db->fetchAllAssociative('SELECT t.id, t.state, t.remainder, t.invoice_id, i.number FROM bank_transaction t LEFT JOIN invoice i ON i.id = t.invoice_id WHERE t.message_id = ?', [$msgR1->getId()]) as $t) {
        $h     = $r14Rows[(int) $t['id']] ?? '';
        $label = \Z77\Module\Debtor\Entities\TransactionState::from($t['state'])->label();
        $badge = ['booked' => 'success', 'matched' => 'info', 'unmatched' => 'warning'][$t['state']] ?? 'muted';
        $ok    = str_contains($h, 'data-state="' . $t['state'] . '"') && str_contains($h, '<span class="badge badge--' . $badge . '">' . $label . '</span>')
            // the window of the invoice opens with the icon at the start of the row, and the cell names it with what is open on it
            && ($t['invoice_id'] === null
                ? !str_contains($h, 'data-window-open=') && !str_contains($h, '· offen ')
                : substr_count($h, 'data-window-open="/backend/finance/invoice/edit?id=' . $t['invoice_id'] . '"') === 1 && str_contains($h, $t['number'])
                    && str_contains($h, '· offen ' . \Z77\Shared\Money\AmountFormat::of($service($wireDi())->openAmount($readInvoice((int) $t['invoice_id'])))))
            && ((float) $t['remainder'] > 0) === str_contains($h, 'Überzahlung ' . \Z77\Shared\Money\AmountFormat::of(chf((string) $t['remainder'])))
            && ($t['state'] !== 'booked') === (str_contains($h, 'name="number"') && preg_match('/>(Ignorieren|Zurücknehmen)</', $h) === 1);
        if (!$ok) { $bad[] = $t; }
    }
    return $bad;
})();
check('R14 the detail: every transaction with its state badge, the matched invoice opened by the icon at the start of the row and named with its open amount, the remainder badge exactly where there is one, the assign / ignore forms on the ones not booked, no «Verbuchen» without a matched one',
    // the remainder badge is checked per row above (this message has none; R7's carries the overpayment);
    // the line under the message that named «Überzahlung» is gone (hint sweep 2026-12-22, D7: detail.help)
    $r14Bad === [] && count($r14Rows) === 7 && !str_contains($detailHtml, 'Überzahlung ') && substr_count($detailHtml, 'data-bank-transaction=') === 7 && str_contains($detailHtml, 'data-state="booked"') && str_contains($detailHtml, 'data-state="unmatched"')
    && str_contains($detailHtml, 'data-window-open="/backend/finance/invoice/edit?id=' . $invA->getId() . '"') && str_contains($detailHtml, 'name="number"') && str_contains($detailHtml, 'Ignorieren')
    && !str_contains($detailHtml, 'data-bank-unbooked=') && !str_contains($detailHtml, '/book?id='), json_encode([$r14Bad, array_keys($r14Rows)]));
// The message is found by the NUMBER in the address; the list shows that same message however the number is written.
$useRequest(['id' => '0' . $msgR1->getId()]);
$host = $bankHost();
$host->detailAction();
check('R14b … also for an address the list itself would not write («?id=07»): the payments of the message found, its links with the clean number — never an empty list under a message that has some',
    $host->context['message']->getId() === $msgR1->getId() && count($host->context['transactions']) === 7 && $host->context['state']->extra('id') === (string) $msgR1->getId());
$tmpXml = $base . '/upload-r4.xml';
file_put_contents($tmpXml, $camtXml('MSG-R4', [['amount' => '3.80', 'date' => '2026-07-05', 'ref' => $qrrOf(1000, $invD->getNumber()), 'txid' => 'D-rest']]));
$GLOBALS['z77TestUpload'] = ['file' => new \Z77\Shared\ValueObjects\UploadedFile('camt054-r4.xml', $tmpXml, filesize($tmpXml), 'text/xml')];
$useRequest([], []);
$host = $bankHost();
$host->uploadAction();
$msgR4 = $newestBankMessage();
check('R15 upload (POST with a file): imported, flash with the counts, redirect to the new message\'s detail', $msgR4->getMessageId() === 'MSG-R4' && $host->redirectedTo === '/backend/finance/bank-import/detail?id=' . $msgR4->getId()
    && ($host->messageService->flashes[0][0] ?? '') === 'success' && str_contains($host->messageService->flashes[0][1], '1 zugeordnet'));
$GLOBALS['z77TestUpload'] = [];
$useRequest([], []);
$host = $bankHost();
$host->uploadAction();
check('R16 upload without a file → error flash, back to the list', $host->redirectedTo === '/backend/finance/bank-import/list' && ($host->messageService->flashes[0][0] ?? '') === 'error');
$useRequest(['id' => $msgR4->getId()]);
$host = $bankHost();
$host->detailAction();
$detailR4 = implode('', array_map(fn($p) => $renderer->partial($p, $host->context), $host->layoutManager->sections['main'] ?? []));
check('R16b matched but not booked: the detail opens with the notice «1 zugeordnet · noch nicht verbucht» and «Verbuchen» as the green confirm, above the transactions',
    str_contains($detailR4, 'data-bank-unbooked="1"') && str_contains($detailR4, '1 zugeordnet · noch nicht verbucht')
    && preg_match('/data-bank-unbooked.*?\/book\?id=' . $msgR4->getId() . '.*?be-btn--confirm.*?Verbuchen/s', $detailR4) === 1
    && strpos($detailR4, 'data-bank-unbooked=') < strpos($detailR4, 'data-bank-transaction='));
$useRequest(['id' => $msgR4->getId()], []);
$host = $bankHost();
$host->bookAction();
check('R17 «Verbuchen» through the host: the 3.80 lands on the 3.80 open invoice — settled; flash, redirect to the detail',
    $host->redirectedTo === '/backend/finance/bank-import/detail?id=' . $msgR4->getId() && ($host->messageService->flashes[0][0] ?? '') === 'success'
    && $service($wireDi())->openAmount($readInvoice($invD->getId()))->isZero());
$useRequest(['id' => $msgR1->getId()], ['transaction' => $txB[4]->getId(), 'value' => '1']);
$host = $bankHost();
$host->ignoreAction();
$useRequest(['id' => $msgR1->getId()], ['transaction' => $txB[3]->getId(), 'number' => (string) $invB->getNumber()]);
$host2 = $bankHost();
$host2->assignAction();
check('R18 ignore and assign through the host: flashes and redirects, the states changed',
    ($host->messageService->flashes[0][0] ?? '') === 'success' && $db->fetchOne('SELECT state FROM bank_transaction WHERE id = ?', [$txB[4]->getId()]) === 'ignored'
    && ($host2->messageService->flashes[0][0] ?? '') === 'success' && $db->fetchOne('SELECT state FROM bank_transaction WHERE id = ?', [$txB[3]->getId()]) === 'matched');
// Fetched (`data-fetch-post`, a JSON body): ONE row changes, so the answer is that row and the bar (DEBTOR-WIN-003).
$GLOBALS['z77TestFetch'] = true;
$GLOBALS['z77TestJson']  = ['transaction' => $txB[4]->getId(), 'value' => '0'];
$useRequest(['id' => $msgR1->getId()], []);
$host = $bankHost();
$answer = $host->ignoreAction();
$GLOBALS['z77TestFetch'] = false;
$GLOBALS['z77TestJson']  = [];
$commands = $answer instanceof \Z77\Core\Http\Response\FetchResponse ? (fn() => $this->commands)->call($answer) : [];
$rowState = (string) $db->fetchOne('SELECT state FROM bank_transaction WHERE id = ?', [$txB[4]->getId()]);
check('R18b fetched, «Zurücknehmen» answers IN PLACE: the row of that transaction (`replaceRow` → [data-entity="bank-transaction:<id>"], its new state) and the unbooked bar slot, the flash in the envelope — no redirect',
    $answer instanceof \Z77\Core\Http\Response\FetchResponse && $host->redirectedTo === null && $rowState !== 'ignored'
    && ($commands[0]['action'] ?? '') === 'replace-html' && ($commands[0]['target'] ?? '') === '[data-entity="bank-transaction:' . $txB[4]->getId() . '"]'
    && str_contains($commands[0]['html'] ?? '', 'data-state="' . $rowState . '"') && str_contains($commands[0]['html'] ?? '', 'data-fetch-post="/backend/finance/bank-import/ignore?id=' . $msgR1->getId() . '"')
    && ($commands[1]['action'] ?? '') === 'replace-html' && ($commands[1]['target'] ?? '') === '[data-bank-unbooked-slot]' && str_contains($commands[1]['html'] ?? '', 'data-bank-unbooked-slot')
    && ($host->messageService->flashes[0][2] ?? '') === 'in-place');
// … back to «ignored» as R18 left it (a page POST — the no-script path still answers with flash + redirect).
$useRequest(['id' => $msgR1->getId()], ['transaction' => $txB[4]->getId(), 'value' => '1']);
$host = $bankHost();
$host->ignoreAction();
check('R18c … and the same action as a page POST still answers flash + redirect to the detail', $host->redirectedTo === '/backend/finance/bank-import/detail?id=' . $msgR1->getId()
    && $db->fetchOne('SELECT state FROM bank_transaction WHERE id = ?', [$txB[4]->getId()]) === 'ignored');
check('R19 source guards: the trait never persists itself, every write goes through BankImportService; the templates carry no script; the host and its config exist; the seed puts «Zahlungseingänge» under «Aufträge»',
    !str_contains(file_get_contents($package . '/src/Ui/BankImportControllerTrait.php'), '->persist(')
    && array_reduce(glob($package . '/res/view/templates/Backend/BankImportController/*.tpl.php'), fn($ok, $f) => $ok && !preg_match('/<script|\son[a-z]+\s*=/i', file_get_contents($f)), true)
    && is_file($pkgRoot . '/module-backend/src/Ui/Controllers/Finance/BankImportController.php') && is_file($pkgRoot . '/module-backend/src/Ui/Config/Finance/bankImportControllerConfig.inc.php')
    && (function () use ($package): bool {
        foreach (json_decode(file_get_contents($package . '/data/framework/routing/navigation.d/module-debtor.json'), true) as $row) {
            if (($row['key'] ?? '') === 'zahlungseingaenge') { return $row['parent_key'] === 'auftraege' && $row['controller'] === 'bank-import' && $row['action'] === 'list'; }
        }
        return false;
    })());

echo "R. … a ZIP of camt.054 files (owner 2026-11-13 — a bank delivers one)\n";
$zipOf = function (array $entries) use ($base): string {
    $path = $base . '/upload-' . bin2hex(random_bytes(4)) . '.zip';
    $zip  = new \ZipArchive();
    $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
    foreach ($entries as $name => $bytes) {
        $zip->addFromString($name, $bytes);
    }
    $zip->close();
    return $path;
};
$r4Xml  = $camtXml('MSG-R4', [['amount' => '3.80', 'date' => '2026-07-05', 'ref' => $qrrOf(1000, $invD->getNumber()), 'txid' => 'D-rest']]);
$r5Xml  = $camtXml('MSG-R5', []);
$zipR5  = $zipOf(['camt/MSG-R5.xml' => $r5Xml, 'MSG-R4.xml' => $r4Xml, 'liesmich.txt' => 'x', '__MACOSX/._MSG-R5.xml' => 'x']);
$zipFiles = \Z77\Module\Debtor\Services\BankImportArchive::xmlFiles((string) file_get_contents($zipR5));
$zipNone  = (function () use ($zipOf) { try { \Z77\Module\Debtor\Services\BankImportArchive::xmlFiles((string) file_get_contents($zipOf(['liesmich.txt' => 'x']))); return ''; } catch (BankImportRefusedException $e) { return $e->getMessage(); } })();
$zipBad   = (function () { try { \Z77\Module\Debtor\Services\BankImportArchive::xmlFiles('not a zip'); return ''; } catch (BankImportRefusedException $e) { return $e->getMessage(); } })();
check('R20 BankImportArchive: the XML entries of a ZIP by their base name, in archive order — other files and macOS metadata skipped; no XML inside or not a ZIP → refused with a German reason',
    array_column($zipFiles, 'name') === ['MSG-R5.xml', 'MSG-R4.xml'] && $zipFiles[0]['xml'] === $r5Xml
    && $zipNone === 'Die ZIP-Datei enthält keine XML-Datei.' && $zipBad === 'Die ZIP-Datei lässt sich nicht öffnen.');
$GLOBALS['z77TestUpload'] = ['file' => new \Z77\Shared\ValueObjects\UploadedFile('Bank_camt054.zip', $zipR5, filesize($zipR5), 'application/zip')];
$useRequest([], []);
$host = $bankHost();
$host->uploadAction();
$GLOBALS['z77TestUpload'] = [];
check('R21 upload of a ZIP (page mode): each XML imported on its own, the one imported before (MSG-R4) skipped quietly — success flash «1 Meldung importiert, 1 bereits vorhanden», back to the list; the policy takes .zip',
    $newestBankMessage()->getMessageId() === 'MSG-R5' && $host->redirectedTo === '/backend/finance/bank-import/list'
    && ($host->messageService->flashes[0][0] ?? '') === 'success' && str_contains($host->messageService->flashes[0][1] ?? '', '1 Meldung importiert, 1 bereits vorhanden')
    && (int) $db->fetchOne("SELECT COUNT(*) FROM bank_message WHERE message_id = 'MSG-R4'") === 1);
$GLOBALS['z77TestUpload'] = ['file' => new \Z77\Shared\ValueObjects\UploadedFile('Bank_camt054.zip', $zipR5, filesize($zipR5), 'application/zip')];
$GLOBALS['z77TestFetch']  = true;
$useRequest([], []);
$host   = $bankHost();
$answer = $host->uploadAction();
$GLOBALS['z77TestFetch']  = false;
$GLOBALS['z77TestUpload'] = [];
$againJson = $answer instanceof \Z77\Core\Http\Response\JsonResponse ? (fn() => $this->data)->call($answer) : null;
check('R21b the same ZIP again (fetch mode): ok, and the row SAYS so — «keine neue Meldung — alle 2 waren bereits eingelesen» (owner 2026-11-14: «fertig» told nothing)',
    is_array($againJson) && ($againJson['status'] ?? '') === 'ok' && ($againJson['message'] ?? '') === 'keine neue Meldung, alle 2 waren bereits eingelesen');
$zipBroken = $zipOf(['kaputt.xml' => '<Document>nicht camt</Document>']);
$GLOBALS['z77TestUpload'] = ['file' => new \Z77\Shared\ValueObjects\UploadedFile('kaputt.zip', $zipBroken, filesize($zipBroken), 'application/zip')];
$GLOBALS['z77TestFetch']  = true;
$useRequest([], []);
$host   = $bankHost();
$answer = $host->uploadAction();
$GLOBALS['z77TestFetch']  = false;
$GLOBALS['z77TestUpload'] = [];
$zipJson = $answer instanceof \Z77\Core\Http\Response\JsonResponse ? (fn() => $this->data)->call($answer) : null;
check('R22 a ZIP with a file that is no camt.054 (fetch mode): ONE error envelope for the ZIP that names the refused file — no reload command',
    is_array($zipJson) && ($zipJson['status'] ?? '') === 'error' && str_contains($zipJson['message'] ?? '', 'Nicht übernommen: kaputt.xml') && !isset($zipJson['commands']));
$zip053 = $zipOf(['auszug-053.xml' => '<?xml version="1.0" encoding="UTF-8"?><Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.08"><BkToCstmrStmt>'
    . '<GrpHdr><MsgId>STMT-R22C</MsgId><CreDtTm>2026-07-31T06:00:00</CreDtTm></GrpHdr>'
    . '<Stmt><Id>STMT-R22C-1</Id><Acct><Id><IBAN>CH5604835012345678009</IBAN></Id><Ccy>CHF</Ccy></Acct></Stmt></BkToCstmrStmt></Document>']);
$GLOBALS['z77TestUpload'] = ['file' => new \Z77\Shared\ValueObjects\UploadedFile('auszug.zip', $zip053, filesize($zip053), 'application/zip')];
$GLOBALS['z77TestFetch']  = true;
$useRequest([], []);
$host   = $bankHost();
$answer = $host->uploadAction();
$GLOBALS['z77TestFetch']  = false;
$GLOBALS['z77TestUpload'] = [];
$j053 = $answer instanceof \Z77\Core\Http\Response\JsonResponse ? (fn() => $this->data)->call($answer) : null;
check('R22c a ZIP holding only a camt.053 (fetch mode): the row says «keine camt.054-Meldung in dieser Datei» and names the file once — never «keine neue Meldung — alle 0 waren bereits eingelesen» (hand check 2026-12-12, BANK-IMPORT-ZIP-SUMMARY-001)',
    is_array($j053) && ($j053['status'] ?? '') === 'error'
    && ($j053['message'] ?? '') === 'auszug.zip: keine camt.054-Meldung in dieser Datei. Nicht übernommen: auszug-053.xml'
    && !str_contains($j053['message'] ?? '', 'alle 0'), $j053['message'] ?? $j053);
$zipMixed = $zipOf(['MSG-R6.xml' => $camtXml('MSG-R6', []), 'kaputt.xml' => '<Document>nicht camt</Document>']);
$GLOBALS['z77TestUpload'] = ['file' => new \Z77\Shared\ValueObjects\UploadedFile('gemischt.zip', $zipMixed, filesize($zipMixed), 'application/zip')];
$GLOBALS['z77TestFetch']  = true;
$useRequest([], []);
$host   = $bankHost();
$answer = $host->uploadAction();
$GLOBALS['z77TestFetch']  = false;
$GLOBALS['z77TestUpload'] = [];
$mixJson = $answer instanceof \Z77\Core\Http\Response\JsonResponse ? (fn() => $this->data)->call($answer) : null;
check('R22b a ZIP with one good and one refused file (fetch mode): the error names the refused one AND carries the messages region (replace-html [data-bank-messages], the tab «Offen» — owner 2026-11-15) — the list shows what got through, the row keeps the reason; MSG-R6 has no transaction, so nothing to do: it is not under «Offen»',
    is_array($mixJson) && ($mixJson['status'] ?? '') === 'error' && str_contains($mixJson['message'] ?? '', '1 Meldung importiert') && str_contains($mixJson['message'] ?? '', 'kaputt.xml:')
    && ($mixJson['commands'][0]['action'] ?? '') === 'replace-html' && ($mixJson['commands'][0]['target'] ?? '') === '[data-bank-messages]'
    && str_contains($mixJson['commands'][0]['html'] ?? '', 'data-bank-messages') && str_contains($mixJson['commands'][0]['html'] ?? '', 'MSG-R1') && !str_contains($mixJson['commands'][0]['html'] ?? '', 'MSG-R6'));
$tmpR7 = $base . '/upload-r7.xml';
file_put_contents($tmpR7, $camtXml('MSG-R7', []));
$GLOBALS['z77TestUpload'] = ['file' => new \Z77\Shared\ValueObjects\UploadedFile('camt054-r7.xml', $tmpR7, filesize($tmpR7), 'text/xml')];
$GLOBALS['z77TestFetch']  = true;
$useRequest([], []);
$host   = $bankHost();
$answer = $host->uploadAction();
$GLOBALS['z77TestFetch']  = false;
$GLOBALS['z77TestUpload'] = [];
$r7Json = $answer instanceof \Z77\Core\Http\Response\JsonResponse ? (fn() => $this->data)->call($answer) : null;
check('R23 an XML upload in fetch mode answers the messages REGION, not a reload (owner 2026-11-13 — a refused file of the same run keeps its row) — together with the tabs, «Offen» active (owner 2026-11-15: a new message is open work); the list page renders the same region',
    is_array($r7Json) && ($r7Json['status'] ?? '') === 'ok' && count($r7Json['commands'] ?? []) === 2
    && ($r7Json['commands'][0]['target'] ?? '') === '[data-bank-messages]' && str_contains($r7Json['commands'][0]['html'] ?? '', 'MSG-R1')
    && ($r7Json['commands'][1]['action'] ?? '') === 'replace-html' && ($r7Json['commands'][1]['target'] ?? '') === '[data-bank-tabs]'
    && str_contains($r7Json['commands'][1]['html'] ?? '', 'is-active" href="/backend/finance/bank-import/list" aria-current="page">Offen<')
    && str_contains($listHtml, 'data-bank-messages'));

echo "R. … the tabs «Offen» · «Erledigt»: a message moves once nothing is left to do (owner 2026-11-15)\n";
$bankList = function (array $get) use ($useRequest, $bankHost, $renderer): array {
    $useRequest($get);
    $host = $bankHost();
    $host->listAction();

    return [$host, $renderer->partial('Backend/BankImportController/listAction', $host->context), $renderer->partial('Backend/BankImportController/toolbar', $host->context)];
};
$idsOf = fn(array $messages) => array_map(fn($m) => $m->getMessageId(), $messages);
[$openHost, $openHtml, $openTabs] = $bankList([]);
[$doneHost, $doneHtml, $doneTabs] = $bankList(['view' => 'done']);
$openIds = $idsOf($openHost->context['messages']);
$doneIds = $idsOf($doneHost->context['messages']);
check('R24 the list opens on «Offen» (the plain /list): the tabs in the toolbar (hc2, the upload stays in hc1), «Offen» active; it holds the messages with a transaction not booked or ignored (MSG-R1, MSG-R3 — unmatched left), «Erledigt» (?view=done) the rest (MSG-R4 booked, MSG-R5/R6/R7 without a transaction) — each message in exactly one tab, both link the detail',
    $openHost->context['view'] === 'open' && ($openHost->layoutManager->sections['hc2'] ?? []) === ['Backend/BankImportController/toolbar'] && ($openHost->layoutManager->sections['hc1'] ?? []) === ['Backend/BankImportController/act']
    && str_contains($openTabs, 'data-bank-tabs') && str_contains($openTabs, 'is-active" href="/backend/finance/bank-import/list" aria-current="page">Offen<') && str_contains($openTabs, 'href="/backend/finance/bank-import/list?view=done">Erledigt<')
    && $doneHost->context['view'] === 'done' && str_contains($doneTabs, 'href="/backend/finance/bank-import/list?view=done" aria-current="page">Erledigt<')
    && in_array('MSG-R1', $openIds, true) && in_array('MSG-R3', $openIds, true) && !in_array('MSG-R4', $openIds, true) && !in_array('MSG-R7', $openIds, true)
    && array_values(array_intersect(['MSG-R4', 'MSG-R5', 'MSG-R6', 'MSG-R7'], $doneIds)) === ['MSG-R4', 'MSG-R5', 'MSG-R6', 'MSG-R7'] && !in_array('MSG-R1', $doneIds, true)
    && array_intersect($openIds, $doneIds) === [] && count($openIds) + count($doneIds) === (int) $db->fetchOne('SELECT COUNT(*) FROM bank_message')
    && str_contains($openHtml, '/detail?id=' . $msgR1->getId()) && str_contains($doneHtml, '/detail?id=' . $msgR4->getId()) && !str_contains($doneHtml, 'id="bank-upload"'),
    json_encode([$openIds, $doneIds]));
$tmpR8 = $base . '/upload-r8.xml';
file_put_contents($tmpR8, $camtXml('MSG-R8', [['amount' => '4.20', 'date' => '2026-07-08', 'ustrd' => 'Spende', 'txid' => 'R8-gift']]));
$GLOBALS['z77TestUpload'] = ['file' => new \Z77\Shared\ValueObjects\UploadedFile('camt054-r8.xml', $tmpR8, filesize($tmpR8), 'text/xml')];
$GLOBALS['z77TestFetch']  = true;
$useRequest([], []);
$answer = $bankHost()->uploadAction();
$GLOBALS['z77TestFetch']  = false;
$GLOBALS['z77TestUpload'] = [];
$r8Json = $answer instanceof \Z77\Core\Http\Response\JsonResponse ? (fn() => $this->data)->call($answer) : null;
$msgR8  = $newestBankMessage();
$txR8   = $msgR8->getTransactions()[0];
[$openHost] = $bankList([]);
[$doneHost] = $bankList(['view' => 'done']);
check('R25 a new message with an unmatched credit: the upload answer\'s region («Offen») shows it, the list puts it under «Offen», not under «Erledigt»',
    $msgR8->getMessageId() === 'MSG-R8' && $txR8->state()->value === 'unmatched' && str_contains($r8Json['commands'][0]['html'] ?? '', 'MSG-R8')
    && in_array('MSG-R8', $idsOf($openHost->context['messages']), true) && !in_array('MSG-R8', $idsOf($doneHost->context['messages']), true));
$useRequest(['id' => $msgR8->getId()], ['transaction' => $txR8->getId(), 'value' => '1']);
$host = $bankHost();
$host->ignoreAction();
[$openHost, $openHtml] = $bankList([]);
[$doneHost] = $bankList(['view' => 'done']);
$useRequest(['id' => $msgR8->getId()]);
$r8Detail = $bankHost();
check('R26 … once its last open credit is ignored, back to the detail as before — and the message has moved: under «Erledigt», no longer under «Offen»; the detail still opens',
    $host->redirectedTo === '/backend/finance/bank-import/detail?id=' . $msgR8->getId()
    && !in_array('MSG-R8', $idsOf($openHost->context['messages']), true) && !str_contains($openHtml, 'MSG-R8') && in_array('MSG-R8', $idsOf($doneHost->context['messages']), true)
    && $r8Detail->detailAction() instanceof \Z77\Core\Http\Response\HtmlResponse && $r8Detail->context['message']->getId() === $msgR8->getId());

// ── R (C3a). The entry reference and the camt.054 archive (ADR-061 decision 12, owner 2026-11-17) ──

echo "R (C3a). camt.054: the ENTRY reference per transaction, the file archived, the same file still refused\n";
/**
 * A camt.054.001.08 as the LUKB shape (structure only — synthetic, never a real file): a QR credit is
 * a COLLECTIVE entry (PMNT / RCDT / VCOM, `Btch/NbOfTxs` = its `TxDtls`), the entry's `AcctSvcrRef`
 * «O/» + 10 digits, each `TxDtls` with its own `Refs/AcctSvcrRef` and a QRR; `NtryRef` is the
 * CONSTANT the bank writes on every entry (QR-IBAN + participant number) — never the link.
 * $entries: list of ['ref' => entry AcctSvcrRef or null, 'date' => Y-m-d, 'txs' => list of [amount, txRef, qrr, name]].
 */
$c3Ntry   = 'CH4431999123000889012-01-1000';
$c3Camt   = function (string $msgId, array $entries, string $ccy = 'CHF') use ($lower, $c3Ntry): string {
    $xml = '';
    foreach ($entries as $e) {
        $total = '0.00';
        $txs   = '';
        foreach ($e['txs'] as [$amount, $txRef, $qrr, $name]) {
            $total = bcadd($total, $amount, 2);
            $txs  .= '<TxDtls><Refs><AcctSvcrRef>' . $txRef . '</AcctSvcrRef><EndToEndId>NOTPROVIDED</EndToEndId></Refs><Amt Ccy="' . $ccy . '">' . $amount . '</Amt><CdtDbtInd>CRDT</CdtDbtInd>'
                . '<RltdPties><Dbtr><Pty><Nm>' . htmlspecialchars($name, ENT_XML1) . '</Nm><PstlAdr><TwnNm>Luzern</TwnNm></PstlAdr></Pty></Dbtr></RltdPties>'
                . '<RmtInf><Strd><CdtrRefInf><Tp><CdOrPrtry><Prtry>QRR</Prtry></CdOrPrtry></Tp><Ref>' . $qrr . '</Ref></CdtrRefInf></Strd></RmtInf></TxDtls>';
        }
        $xml .= '<Ntry><NtryRef>' . $c3Ntry . '</NtryRef><Amt Ccy="' . $ccy . '">' . $total . '</Amt><CdtDbtInd>CRDT</CdtDbtInd><Sts><Cd>BOOK</Cd></Sts>'
            . '<BookgDt><Dt>' . $e['date'] . '</Dt></BookgDt><ValDt><Dt>' . $e['date'] . '</Dt></ValDt>'
            . ($e['ref'] !== null ? '<AcctSvcrRef>' . $e['ref'] . '</AcctSvcrRef>' : '')
            . '<BkTxCd><Domn><Cd>PMNT</Cd><Fmly><Cd>RCDT</Cd><SubFmlyCd>VCOM</SubFmlyCd></Fmly></Domn></BkTxCd>'
            . '<NtryDtls><Btch><NbOfTxs>' . count($e['txs']) . '</NbOfTxs></Btch>' . $txs . '</NtryDtls></Ntry>';
    }
    return '<?xml version="1.0" encoding="UTF-8"?><Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.054.001.08"><BkToCstmrDbtCdtNtfctn><GrpHdr><MsgId>' . $msgId . '</MsgId><CreDtTm>2026-07-10T05:30:00</CreDtTm></GrpHdr>'
        . '<Ntfctn><Id>' . $msgId . '-N</Id><CreDtTm>2026-07-10T05:30:00</CreDtTm><Acct><Id><IBAN>' . $lower . '</IBAN></Id></Acct>' . $xml . '</Ntfctn></BkToCstmrDbtCdtNtfctn></Document>';
};
$c3Entries = [
    ['ref' => 'O/2607090001', 'date' => '2026-07-09', 'txs' => [
        ['40.00', 'T260709000101', $qrrOf(1000, 999101), 'Kunde Eins AG'],
        ['25.50', 'T260709000102', $qrrOf(1000, 999102), 'Kunde Zwei GmbH'],
        ['12.00', 'T260709000103', $qrrOf(1000, 999103), 'Kunde Drei'],
    ]],
    ['ref' => 'O/2607090002', 'date' => '2026-07-09', 'txs' => [['99.95', 'T260709000201', $qrrOf(1000, 999104), 'Kunde Vier']]],
    ['ref' => null, 'date' => '2026-07-09', 'txs' => [['5.00', 'T260709000301', $qrrOf(1000, 999105), 'Kunde Fünf']]],
];
$c3Xml  = $c3Camt('MSG-C3A', $c3Entries);
$c3File = CamtReader::read($c3Xml);
check('C3a1 the reader: every transaction carries its ENTRY reference (Ntry/AcctSvcrRef) — the three of the collective credit (NbOfTxs 3) the same «O/2607090001», each its own transaction reference; the single entry its own; an entry without AcctSvcrRef \'\'; the constant NtryRef is never taken',
    array_map(fn($e) => $e->entryRef, $c3File->entries) === ['O/2607090001', 'O/2607090001', 'O/2607090001', 'O/2607090002', '']
    && array_map(fn($e) => $e->txRef, $c3File->entries) === ['T260709000101', 'T260709000102', 'T260709000103', 'T260709000201', 'T260709000301']
    && array_filter($c3File->entries, fn($e) => $e->entryRef === $c3Ntry) === []);

$c3Bank   = $bank($wireDi());
$c3Msg    = $c3Bank->import($c3Xml, 'LUKB_camt054_20260710.xml');
$c3Rows   = $db->fetchAllAssociative('SELECT tx_ref, entry_ref FROM bank_transaction WHERE message_id = ? ORDER BY position', [$c3Msg->getId()]);
$c3MsgRow = $db->fetchAssociative('SELECT file_name, file_sha256, archive_path FROM bank_message WHERE id = ?', [$c3Msg->getId()]);
$c3Sha    = hash('sha256', $c3Xml);
$c3Path   = 'data/archive/debtor/bank/2026/20260710-qr-' . substr($c3Sha, 0, 16) . '.xml';
check('C3a2 import: bank_transaction.entry_ref per transaction — «O/2607090001» on all three of the collective credit, «O/2607090002» on the single one, NULL without an entry reference; the transaction reference stays per transaction',
    array_column($c3Rows, 'entry_ref') === ['O/2607090001', 'O/2607090001', 'O/2607090001', 'O/2607090002', null]
    && array_column($c3Rows, 'tx_ref') === ['T260709000101', 'T260709000102', 'T260709000103', 'T260709000201', 'T260709000301']
    && $c3Msg->getTransactions()[0]->getEntryRef() === 'O/2607090001' && $c3Msg->getTransactions()[4]->getEntryRef() === null,
    json_encode($c3Rows));
check('C3a3 the file is ARCHIVED unaltered: data/archive/debtor/bank/<YYYY>/<YYYYMMDD of CreDtTm>-<target code>-<sha256 16 hex>.xml, the bytes identical; the message row names path and SHA-256 next to the original file name; the shared WriteOnceStore reads it back verified by the row\'s SHA-256 (BankMessageArchive itself has no read path — nothing in debtor reads the file back, owner rule «no just-in-case methods»)',
    $c3MsgRow === ['file_name' => 'LUKB_camt054_20260710.xml', 'file_sha256' => $c3Sha, 'archive_path' => $c3Path]
    && is_file($base . '/' . $c3Path) && file_get_contents($base . '/' . $c3Path) === $c3Xml
    && (new \Z77\Shared\Files\WriteOnceStore($base))->bytes($c3Path, $c3Sha) === $c3Xml
    && !method_exists(\Z77\Module\Debtor\Services\BankMessageArchive::class, 'bytes'),
    json_encode($c3MsgRow));

$c3Before = [$count('bank_message'), $count('bank_transaction'), glob($base . '/data/archive/debtor/bank/2026/*')];
$c3Again  = caught(fn() => $bank($wireDi())->import($c3Xml, 'nochmals.xml'), BankImportRefusedException::class);
check('C3a4 the SAME file again → duplicate-message as before (the message id is the dedup key, unchanged) — no row, no second file, the archived one untouched',
    $c3Again?->reason === BankImportRefusedException::DUPLICATE_MESSAGE && str_contains($c3Again->getMessage(), 'LUKB_camt054_20260710.xml')
    && [$count('bank_message'), $count('bank_transaction'), glob($base . '/data/archive/debtor/bank/2026/*')] === $c3Before
    && file_get_contents($base . '/' . $c3Path) === $c3Xml);

// The archive cannot be written (its directory is a FILE): refused, nothing stored.
$c3BadBase = $base . '/c3-bad';
$write('c3-bad/data/archive/debtor/bank', 'not a directory');
$c3Bad = caught(fn() => (new BankImportService($wireDi(), 'bankimport', $c3BadBase))->import($c3Camt('MSG-C3-BAD', [$c3Entries[1]]), 'bad.xml'), BankImportRefusedException::class);
// A failure AFTER the file was written (a currency the money type refuses): the unit of work rolls back and the file goes with it.
$c3RollXml = $c3Camt('MSG-C3-ROLL', [$c3Entries[1]], 'CHFX');
$c3Roll    = caught(fn() => $bank($wireDi())->import($c3RollXml, 'roll.xml'), \Throwable::class);
check('C3a5 the archive cannot be written → refused (archive, «Nichts importiert»), no message row; a failure after the file was written rolls the unit of work back AND removes the file — no file lies there that no row names',
    $c3Bad?->reason === BankImportRefusedException::ARCHIVE && str_contains($c3Bad->getMessage(), 'Nichts importiert')
    && $c3Roll !== null && !$c3Roll instanceof BankImportRefusedException
    && (int) $db->fetchOne("SELECT COUNT(*) FROM bank_message WHERE message_id IN ('MSG-C3-BAD', 'MSG-C3-ROLL')") === 0
    && !is_file($base . '/' . \Z77\Module\Debtor\Services\BankMessageArchive::pathFor(hash('sha256', $c3RollXml), new \DateTimeImmutable('2026-07-10'), 'qr'))
    && glob($base . '/data/archive/debtor/bank/2026/*') === $c3Before[2],
    $c3Bad?->getMessage() . ' / ' . ($c3Roll === null ? 'no failure' : get_class($c3Roll) . ': ' . $c3Roll->getMessage()));

file_put_contents($base . '/' . $c3Path, $c3Xml . ' ');
$c3Altered = (new \Z77\Shared\Files\WriteOnceStore($base))->bytes($c3Path, $c3Sha);
file_put_contents($base . '/' . $c3Path, $c3Xml);
$c3Store   = new \Z77\Shared\Files\WriteOnceStore($base);
$c3Store->store('data/c3-store/a.txt', 'eins', hash('sha256', 'eins'));
$c3Store->store('data/c3-store/a.txt', 'eins', hash('sha256', 'eins'));   // the same bytes again: accepted
$c3Other   = new \Z77\Shared\Files\WriteOnceStore($base);
$c3Other->store('data/c3-store/a.txt', 'eins', hash('sha256', 'eins'));   // found, not written by $c3Other
$c3Other->discardWritten();
check('C3a6 WriteOnceStore (kernel shared): a read verifies — an altered file answers null, never the altered bytes; the same bytes twice accepted, other bytes refused, «..» refused, a wrong checksum refused, discardWritten() removes only what THIS instance wrote',
    $c3Altered === null
    && is_file($base . '/data/c3-store/a.txt')
    && caught(fn() => $c3Store->store('data/c3-store/a.txt', 'zwei', hash('sha256', 'zwei')), \RuntimeException::class) !== null
    && caught(fn() => $c3Store->store('data/../x.txt', 'x', hash('sha256', 'x')), \InvalidArgumentException::class) !== null
    && caught(fn() => $c3Store->store('data/c3-store/b.txt', 'x', str_repeat('0', 64)), \RuntimeException::class) !== null && !is_file($base . '/data/c3-store/b.txt')
    && $c3Store->bytes('data/c3-store/a.txt', hash('sha256', 'eins')) === 'eins' && $c3Store->bytes('data/c3-store/a.txt', hash('sha256', 'x')) === null
    && (function () use ($c3Store, $base): bool { $c3Store->discardWritten(); return !is_file($base . '/data/c3-store/a.txt'); })());

// The C3a credits name invoices that do not exist (unmatched) — set aside, so no later section finds open work of them.
foreach ($c3Msg->getTransactions() as $c3Tx) {
    $bank($wireDi())->ignore((int) $c3Tx->getId(), true, 'Harness C3a');
}

// ── R (C3b). The camt.054 entry finds its camt.053 collective credit (ADR-061 decision 12, owner 2026-11-17) ──

echo "R (C3b). camt.054 entry ↔ camt.053 collective credit: both orders, disagreement never linked, old payments as proposal, release\n";
$c3bIban = 'CH9300762011623852957';   // the target «bank»'s plain IBAN — the account the QR credits land on
/**
 * A camt.053.001.08 of credits only, the LUKB shape (synthetic): a QR collective credit is ONE entry
 * (PMNT / RCDT / VCOM, `Btch/NbOfTxs`, NO `TxDtls`, the entry `AcctSvcrRef`); an individual credit
 * (salary, transfer) carries ONE `TxDtls` with the payer's account. Balances computed.
 * $entries: ['ref', 'date', 'amount', 'n'] or ['ref', 'date', 'amount', 'payer' => [name, iban]].
 */
$c3bStatement = function (string $msg, string $from, string $to, string $opening, array $entries) use ($c3bIban, $c3Ntry): string {
    $balance = chf($opening);
    $xml     = '';
    foreach ($entries as $e) {
        $balance = $balance->add(chf($e['amount']));
        $details = isset($e['payer'])
            ? '<NtryDtls><TxDtls><Refs><AcctSvcrRef>' . $e['ref'] . '-T</AcctSvcrRef></Refs><Amt Ccy="CHF">' . $e['amount'] . '</Amt><RltdPties><Dbtr><Pty><Nm>' . $e['payer'][0] . '</Nm></Pty></Dbtr><DbtrAcct><Id><IBAN>' . $e['payer'][1] . '</IBAN></Id></DbtrAcct></RltdPties></TxDtls></NtryDtls><AddtlNtryInf>Gutschrift</AddtlNtryInf>'
            : '<NtryDtls><Btch><NbOfTxs>' . $e['n'] . '</NbOfTxs></Btch></NtryDtls><AddtlNtryInf>Gutschrift QR-Zahlungen</AddtlNtryInf>';
        $xml .= '<Ntry><NtryRef>' . $c3Ntry . '</NtryRef><Amt Ccy="CHF">' . $e['amount'] . '</Amt><CdtDbtInd>CRDT</CdtDbtInd><RvslInd>false</RvslInd><Sts><Cd>BOOK</Cd></Sts>'
            . '<BookgDt><Dt>' . $e['date'] . '</Dt></BookgDt><ValDt><Dt>' . $e['date'] . '</Dt></ValDt><AcctSvcrRef>' . $e['ref'] . '</AcctSvcrRef>'
            . '<BkTxCd><Domn><Cd>PMNT</Cd><Fmly><Cd>RCDT</Cd><SubFmlyCd>' . (isset($e['payer']) ? 'DMCT' : 'VCOM') . '</SubFmlyCd></Fmly></Domn></BkTxCd>' . $details . '</Ntry>';
    }
    $bal = static fn(string $type, Money $amount, string $date) => '<Bal><Tp><CdOrPrtry><Cd>' . $type . '</Cd></CdOrPrtry></Tp><Amt Ccy="CHF">' . $amount->toDecimal() . '</Amt><CdtDbtInd>CRDT</CdtDbtInd><Dt><Dt>' . $date . '</Dt></Dt></Bal>';
    return '<?xml version="1.0" encoding="UTF-8"?><Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.08"><BkToCstmrStmt><GrpHdr><MsgId>' . $msg . '</MsgId><CreDtTm>' . $to . 'T06:00:00</CreDtTm></GrpHdr>'
        . '<Stmt><Id>' . $msg . '-S</Id><ElctrncSeqNb>1</ElctrncSeqNb><FrToDt><FrDtTm>' . $from . 'T00:00:00</FrDtTm><ToDtTm>' . $to . 'T23:59:59</ToDtTm></FrToDt>'
        . '<Acct><Id><IBAN>' . $c3bIban . '</IBAN></Id><Ccy>CHF</Ccy></Acct>' . $bal('OPBD', chf($opening), $from) . $bal('CLBD', $balance, $to) . $xml . '</Stmt></BkToCstmrStmt></Document>';
};
$c3bStatements = fn(UnifiedEntityManager $em) => new \Z77\Module\Financial\Bank\BankStatementService($em, 'tester');
$c3bLinks      = fn(UnifiedEntityManager $em) => new \Z77\Module\Debtor\Services\BankEntryLinkService($em, 'bankimport');
$c3bMovement   = fn(string $ref) => (int) $db->fetchOne('SELECT id FROM bank_movement WHERE entry_ref = ?', [$ref]);
$c3bLinkRows   = fn() => $db->fetchAllAssociative('SELECT m.entry_ref, l.owner_type, l.owner_key, l.owner_label, l.amount, l.basis, l.linked_by FROM bank_link l JOIN bank_movement m ON m.id = l.movement_id ORDER BY m.entry_ref');
$c3bLinkOf     = fn(string $ref) => $db->fetchAssociative('SELECT l.owner_type, l.owner_key, l.owner_label, l.amount, l.basis FROM bank_link l JOIN bank_movement m ON m.id = l.movement_id WHERE m.entry_ref = ?', [$ref]) ?: null;
$c3bTx         = fn(string $amount, string $id) => [$amount, 'T' . $id, $qrrOf(1000, (int) ('9992' . substr($id, -2))), 'Kunde ' . $id];

$c3bEm = $wireDi();
check('C3b0 nothing to link to yet: no bank account reads camt.053 → available() false, linkEntries() reads nothing and answers 0',
    \Z77\Module\Debtor\Services\BankEntryLinkService::installed() && !$c3bLinks($c3bEm)->available() && $c3bLinks($c3bEm)->linkEntries()['linked'] === 0);
(new \Z77\Module\Financial\Bank\BankAccountService($c3bEm))->save(new \Z77\Module\Financial\Entities\BankAccount(['code' => 'c3b', 'label' => 'Harness QR-Konto', 'iban' => $c3bIban, 'ledger_account' => '1020']));
$c3bEm = $wireDi();
(new \Z77\Module\Financial\Bank\BankAccountService($c3bEm))->update((new \Z77\Module\Financial\Bank\BankAccountService($c3bEm))->find('c3b'), ['statement_import' => true]);

// ORDER 1 — the camt.053 FIRST: August with three QR collective credits, a salary, old-payment credits.
$c3bAugust = [
    ['ref' => 'O/2608030001', 'date' => '2026-08-03', 'amount' => '77.50', 'n' => 3],   // agrees with the camt.054 entry
    ['ref' => 'O/2608040001', 'date' => '2026-08-04', 'amount' => '50.00', 'n' => 2],   // camt.054: 45.00 — the SUM differs
    ['ref' => 'O/2608050001', 'date' => '2026-08-05', 'amount' => '30.00', 'n' => 2],   // camt.054: three payments — the COUNT differs
    ['ref' => 'A-SAL-0806', 'date' => '2026-08-06', 'amount' => '60.00', 'payer' => ['Beispiel Pensionskasse', 'CH5604835012345678009']],   // individual credit, same day / sum / count as nothing — never debtor's
    ['ref' => 'O/2608070001', 'date' => '2026-08-07', 'amount' => '60.00', 'n' => 2],   // old payments 07.08.: proposal
    ['ref' => 'O/2608080001', 'date' => '2026-08-08', 'amount' => '40.00', 'n' => 1],   // old payment 08.08.: two candidates …
    ['ref' => 'O/2608080002', 'date' => '2026-08-08', 'amount' => '40.00', 'n' => 1],   // … nothing ticked
    ['ref' => 'A-SAL-0809', 'date' => '2026-08-09', 'amount' => '25.00', 'payer' => ['Beispiel Arbeitgeber AG', 'CH5604835012345678009']],   // old payment 09.08. 25.00 · 1 — a credit WITH a payer account is never proposed
];
$c3bS1 = $c3bStatements($wireDi())->import($c3bStatement('C3B-STMT-08', '2026-08-01', '2026-08-31', '1000.00', $c3bAugust), 'camt053-august.xml');
check('C3b1 the statement imports by itself and links NOTHING — financial knows no owner (BANK-LINK-002); the QR credits are movements with NbOfTxs as their count',
    $c3bLinkRows() === [] && (int) $db->fetchOne("SELECT tx_count FROM bank_movement WHERE entry_ref = 'O/2608030001'") === 3 && $c3bMovement('O/2608080002') > 0);

$c3bJournal = $journalCount();
$c3bM1 = $bank($wireDi())->import($c3Camt('C3B-MSG-1', [
    ['ref' => 'O/2608030001', 'date' => '2026-08-03', 'txs' => [$c3bTx('40.00', '0301'), $c3bTx('25.50', '0302'), $c3bTx('12.00', '0303')]],
    ['ref' => 'O/2608040001', 'date' => '2026-08-04', 'txs' => [$c3bTx('20.00', '0401'), $c3bTx('25.00', '0402')]],
    ['ref' => 'O/2608050001', 'date' => '2026-08-05', 'txs' => [$c3bTx('10.00', '0501'), $c3bTx('10.00', '0502'), $c3bTx('10.00', '0503')]],
]), 'camt054-c3b-1.xml');
check('C3b2 ORDER 1 (camt.053 first): the camt.054 import links its entry AT ONCE — ONE link on the movement O/2608030001, owner «debtor:entry:O/2608030001», label «Zahlungseingang · 3 Zahlungen», amount = the movement\'s 77.50 = the sum of the three, basis reference',
    $c3bLinkRows() === [['entry_ref' => 'O/2608030001', 'owner_type' => 'debtor', 'owner_key' => 'debtor:entry:O/2608030001', 'owner_label' => 'Zahlungseingang · 3 Zahlungen', 'amount' => '77.50', 'basis' => 'reference', 'linked_by' => 'bankimport']],
    json_encode($c3bLinkRows()));
check('C3b3 a DISAGREEMENT is never linked: the sum (bank 50.00 · 2, read 45.00 · 2) and the count (bank 30.00 · 2, read 30.00 · 3) — no link on either movement',
    $c3bLinkOf('O/2608040001') === null && $c3bLinkOf('O/2608050001') === null);
check('C3b4 debtor clears as before (no hard gate, ADR-061): the import classified every credit as always (8 transactions, unmatched — the references name no invoice), the link wrote nothing on a transaction and posted nothing',
    count($c3bM1->getTransactions()) === 8 && $c3bM1->countPerState()['unmatched'] === 8 && $journalCount() === $c3bJournal
    && (int) $db->fetchOne('SELECT COUNT(*) FROM bank_transaction WHERE message_id = ? AND (payment_id IS NOT NULL OR invoice_id IS NOT NULL)', [$c3bM1->getId()]) === 0);
$c3bRefused = caught(fn() => $c3bLinks($wireDi())->takeEntry('O/2608040001', $c3bMovement('O/2608040001')), BankImportRefusedException::class);
check('C3b5 takeEntry() of the disagreeing entry is refused (bank-link) with the two sides in the sentence — nothing written',
    $c3bRefused?->reason === BankImportRefusedException::BANK_LINK && str_contains($c3bRefused->getMessage(), 'Bank 50.00 · 2 Zahlungen') && str_contains($c3bRefused->getMessage(), 'eingelesen 45.00 · 2 Zahlungen')
    && $c3bLinkOf('O/2608040001') === null, (string) $c3bRefused?->getMessage());

// ORDER 2 — the camt.054 FIRST, the camt.053 later.
$c3bBank = $bank($wireDi());
$c3bBank->import($c3Camt('C3B-MSG-2', [['ref' => 'O/2609010001', 'date' => '2026-09-01', 'txs' => [$c3bTx('15.00', '0901'), $c3bTx('20.00', '0902')]]]), 'camt054-c3b-2.xml');
$c3bBefore = count($c3bLinkRows());
$c3bS2 = $c3bStatements($wireDi())->import($c3bStatement('C3B-STMT-09', '2026-08-31', '2026-09-30', '1382.50', [
    ['ref' => 'O/2609010001', 'date' => '2026-09-01', 'amount' => '35.00', 'n' => 2],
]), 'camt053-september.xml');
$c3bAfterStatement = count($c3bLinkRows());
$c3bActor = new \Z77\Shared\Auth\AuthUser(['id' => 0, 'user_name' => 'cron', 'roles' => [\Z77\Core\Config\AuthRole::CRON_JOB], 'realm' => \Z77\Shared\Auth\AuthUser::REALM_CRON]);
$wireDi();
$c3bJob = (new \Z77\Module\Debtor\Jobs\DebtorBankLinkJob())->run(new \Z77\Shared\Jobs\JobContext('debtor-bank-link', [], null, 1, time() + 50, $c3bActor));
check('C3b6 ORDER 2 (camt.054 first): the camt.054 import finds nothing, the camt.053 import links nothing — the job «debtor-bank-link» does: «Zahlungseingang · 2 Zahlungen» on O/2609010001 over 35.00, basis reference, by cron; its note counts it; the disagreements stay unlinked',
    $c3bBefore === 1 && $c3bAfterStatement === 1 && $c3bJob->isDone() && $c3bJob->getNote() === '1 Zahlungseingang zugeordnet'
    && $c3bLinkOf('O/2609010001') === ['owner_type' => 'debtor', 'owner_key' => 'debtor:entry:O/2609010001', 'owner_label' => 'Zahlungseingang · 2 Zahlungen', 'amount' => '35.00', 'basis' => 'reference']
    && $c3bLinkOf('O/2608040001') === null && $c3bLinkOf('O/2608050001') === null,
    $c3bJob->getNote() . ' ' . json_encode($c3bLinkRows()));
$c3bIdle = (new \Z77\Module\Debtor\Jobs\DebtorBankLinkJob())->run(new \Z77\Shared\Jobs\JobContext('debtor-bank-link', [], null, 1, time() + 50, $c3bActor));
check('C3b7 a second pass changes nothing (idempotent): «0 Zahlungseingänge zugeordnet»; the config ships the job with every:1m like creditor-intake',
    $c3bIdle->isDone() && $c3bIdle->getNote() === '0 Zahlungseingänge zugeordnet' && count($c3bLinkRows()) === 2
    && (DI::getModuleManager()->getModuleConfig('debtor')?->get('jobs', [])['debtor-bank-link']['defaultSchedule'] ?? '') === 'every:1m');

// OLD payments (imported before C3a — no entry reference): a camt.054 without AcctSvcrRef.
$c3bM3 = $bank($wireDi())->import($c3Camt('C3B-MSG-3', [
    ['ref' => null, 'date' => '2026-08-07', 'txs' => [$c3bTx('25.00', '0701'), $c3bTx('35.00', '0702')]],
    ['ref' => null, 'date' => '2026-08-08', 'txs' => [$c3bTx('40.00', '0801')]],
    ['ref' => null, 'date' => '2026-08-09', 'txs' => [$c3bTx('25.00', '0903')]],
]), 'camt054-c3b-alt.xml');
$wireDi();
(new \Z77\Module\Debtor\Jobs\DebtorBankLinkJob())->run(new \Z77\Shared\Jobs\JobContext('debtor-bank-link', [], null, 1, time() + 50, $c3bActor));
$c3bView = $c3bLinks($wireDi())->overview();
$c3bRow  = function (string $key) use (&$c3bView): ?array { foreach ($c3bView['rows'] as $r) { if ($r['key'] === $key) { return $r; } } return null; };
$c3bDay7 = \Z77\Module\Debtor\Services\BankEntryLinkService::dayKey((int) $c3bM3->getId(), '2026-08-07');
$c3bDay8 = \Z77\Module\Debtor\Services\BankEntryLinkService::dayKey((int) $c3bM3->getId(), '2026-08-08');
$c3bDay9 = \Z77\Module\Debtor\Services\BankEntryLinkService::dayKey((int) $c3bM3->getId(), '2026-08-09');
check('C3b8 OLD payments are NEVER linked automatically (import and job): no link on O/2608070001 / O/2608080001 / O/2608080002',
    $c3bLinkOf('O/2608070001') === null && $c3bLinkOf('O/2608080001') === null && $c3bLinkOf('O/2608080002') === null && count($c3bLinkRows()) === 2);
check('C3b9 the overview: 07.08. (25.00 + 35.00, 2) → PROPOSAL, the one collective credit of that day ticked; 08.08. (40.00, 1) → two CANDIDATES, nothing ticked; 09.08. → nothing (the only 25.00 credit carries a payer account — a transfer stays for the patterns); the two disagreements as PROBLEM with no choice; the linked entries gone',
    ($c3bRow($c3bDay7)['match'] ?? '') === 'proposal' && ($c3bRow($c3bDay7)['proposed'] ?? null) === $c3bMovement('O/2608070001') && count($c3bRow($c3bDay7)['movements']) === 1
    && ($c3bRow($c3bDay8)['match'] ?? '') === 'candidates' && $c3bRow($c3bDay8)['proposed'] === null && array_column($c3bRow($c3bDay8)['movements'], 'id') == [$c3bMovement('O/2608080002'), $c3bMovement('O/2608080001')]
    && $c3bRow($c3bDay9) === null
    && ($c3bRow('debtor:entry:O/2608040001')['match'] ?? '') === 'problem' && $c3bRow('debtor:entry:O/2608040001')['proposed'] === null
    && ($c3bRow('debtor:entry:O/2608050001')['match'] ?? '') === 'problem' && str_contains($c3bRow('debtor:entry:O/2608050001')['note'], 'Bank 30.00 · 2 Zahlungen, eingelesen 30.00 · 3 Zahlungen')
    && $c3bRow('debtor:entry:O/2608030001') === null && $c3bRow('debtor:entry:O/2609010001') === null && $c3bView['confirmed'] === [],
    json_encode(array_map(fn($r) => [$r['key'], $r['match'], $r['proposed'], array_column($r['movements'], 'id')], $c3bView['rows'])));

// The window through the host: GET renders, POST takes the ticked pairs.
$useRequest([]);   // the PAGE: a fetch of the list answers its region alone, without the toolbar
$host = $bankHost();
$host->listAction();
$c3bToolbar = $renderSlot($host, 'hc2');
$GLOBALS['z77TestFetch'] = true;
$useRequest([]);
$host = $bankHost();
$host->bankMatchAction();
$c3bHtml = $renderer->partial('Backend/BankImportController/bankMatch', $host->context);
check('C3b10 the screen: «Bankabgleich …» in the toolbar while a bank account reads statements (a window); the window shows «Referenz»-less rows as «Vorschlag» (ticked), «zur Auswahl» (nothing ticked) and «Abweichung» (no radio) — no script, no module-financial class in the template',
    str_contains($c3bToolbar, 'data-window-open="/backend/finance/bank-import/bank-match"') && str_contains($c3bToolbar, 'Bankabgleich …')
    && str_contains($c3bHtml, 'data-window="debtor-bank-match"') && str_contains($c3bHtml, 'Vorschlag') && str_contains($c3bHtml, 'zur Auswahl') && str_contains($c3bHtml, 'Abweichung')
    && str_contains($c3bHtml, 'value="d|' . $c3bMovement('O/2608070001') . '|' . $c3bM3->getId() . '|2026-08-07" checked')
    && !str_contains($c3bHtml, 'value="d|' . $c3bMovement('O/2608080001') . '|' . $c3bM3->getId() . '|2026-08-08" checked')
    && !str_contains($c3bHtml, 'value="e|' . $c3bMovement('O/2608040001'))
    && $noScript($c3bHtml) && !str_contains((string) file_get_contents($package . '/res/view/templates/Backend/BankImportController/bankMatch.tpl.php'), 'Module\\Financial'));

$useRequest([], ['take' => [
    'd|' . $c3bMovement('O/2608070001') . '|' . $c3bM3->getId() . '|2026-08-07',
    'd|' . $c3bMovement('O/2608080001') . '|' . $c3bM3->getId() . '|2026-08-09',   // a movement that does not fit the day → refused
    'e|' . $c3bMovement('O/2608050001') . '|O/2608050001',                          // a disagreement posted anyway → refused
    'd|' . $c3bMovement('O/2608080002') . '|' . $c3bM3->getId() . '|2026-08-08',   // a pick among the candidates
    '',
]]);
$host = $bankHost();
$c3bAnswer = $host->bankMatchAction();
check('C3b11 «Übernehmen»: the proposal linked as `proposal`, the candidate picked as `manual` (the basis judged on the server), both «Zahlungseingang · n Zahlungen»; the wrong day and the disagreement refused and named in an «info» flash',
    $c3bLinkOf('O/2608070001') === ['owner_type' => 'debtor', 'owner_key' => $c3bDay7, 'owner_label' => 'Zahlungseingang · 2 Zahlungen', 'amount' => '60.00', 'basis' => 'proposal']
    && $c3bLinkOf('O/2608080002') === ['owner_type' => 'debtor', 'owner_key' => $c3bDay8, 'owner_label' => 'Zahlungseingang · 1 Zahlung', 'amount' => '40.00', 'basis' => 'manual']
    && $c3bLinkOf('O/2608080001') === null && $c3bLinkOf('O/2608050001') === null
    && ($host->messageService->flashes[0][0] ?? '') === 'info' && str_contains($host->messageService->flashes[0][1], '2 Zahlungseingänge der Bankbewegung zugeordnet')
    && str_contains($host->messageService->flashes[0][1], 'Nicht zugeordnet') && str_contains($host->messageService->flashes[0][1], 'Bank 30.00 · 2 Zahlungen'),
    json_encode([$c3bLinkRows(), $host->messageService->flashes]));

$c3bView = $c3bLinks($wireDi())->overview();
check('C3b12 after «Übernehmen» the confirmed proposals stand below («Bestätigte Vorschläge», the two day keys), the 08.08. group is gone from the rows',
    (function () use ($c3bView, $c3bDay7, $c3bDay8): bool { $keys = array_column($c3bView['confirmed'], 'key'); sort($keys); $want = [$c3bDay7, $c3bDay8]; sort($want); return $keys === $want; })()
    && $c3bRow($c3bDay8) === null && $c3bRow($c3bDay7) === null
    && array_column($c3bView['confirmed'], 'label') !== [] && in_array('Zahlungseingang · 2 Zahlungen', array_column($c3bView['confirmed'], 'label'), true));

// Release.
$c3bIdentity = caught(fn() => $c3bLinks($wireDi())->release('debtor:entry:O/2608030001'), BankImportRefusedException::class);
$useRequest([], ['key' => $c3bDay8]);
$host = $bankHost();
$host->bankMatchReleaseAction();
$c3bAgain = caught(fn() => $c3bLinks($wireDi())->release($c3bDay8), BankImportRefusedException::class);
$c3bView  = $c3bLinks($wireDi())->overview();
check('C3b13 «Zuordnung lösen»: a confirmed proposal is released (the link gone, the group back among the rows as candidates), a second time refused; an IDENTITY is never released («stimmt»)',
    $c3bLinkOf('O/2608080002') === null && ($host->messageService->flashes[0][1] ?? '') === 'Zuordnung zur Bankbewegung gelöst.'
    && $c3bAgain?->reason === BankImportRefusedException::BANK_LINK
    && $c3bIdentity?->reason === BankImportRefusedException::BANK_LINK && str_contains($c3bIdentity->getMessage(), 'stimmt') && $c3bLinkOf('O/2608030001') !== null
    && ($c3bRow($c3bDay8)['match'] ?? '') === 'candidates');
$GLOBALS['z77TestFetch'] = false;

check('C3b14 the list «Bewegungen» reads the label through the port: BankLinkService::ofMovements() answers «Zahlungseingang · 3 Zahlungen» for the movement of O/2608030001 (the column «Zuordnung» prints owner_label)',
    ((new \Z77\Module\Financial\Bank\BankLinkService($wireDi()))->ofMovements([$c3bMovement('O/2608030001')])[$c3bMovement('O/2608030001')] ?? null)?->getOwnerLabel() === 'Zahlungseingang · 3 Zahlungen');

// Without module-financial: nothing is read, the import stands.
$writeModules(false);
$rm($base . '/var/cache');
$c3bNoFin = $wireDi();
$c3bM4    = (new BankImportService($c3bNoFin, 'bankimport'))->import($c3Camt('C3B-MSG-4', [['ref' => 'O/2609300001', 'date' => '2026-09-30', 'txs' => [$c3bTx('9.00', '3001')]]]), 'camt054-c3b-nofin.xml');
$c3bNoJob = (new \Z77\Module\Debtor\Jobs\DebtorBankLinkJob())->run(new \Z77\Shared\Jobs\JobContext('debtor-bank-link', [], null, 1, time() + 50, $c3bActor));
check('C3b15 with financial UNREGISTERED: installed() false, the camt.054 still imports (entry reference kept), the job reads nothing and is done',
    !\Z77\Module\Debtor\Services\BankEntryLinkService::installed() && $c3bM4->getId() !== null && $c3bM4->getTransactions()[0]->getEntryRef() === 'O/2609300001'
    && $c3bNoJob->isDone() && str_contains($c3bNoJob->getNote(), 'nicht installiert'));
$writeModules(true);
$rm($base . '/var/cache');
$wireDi();

// The C3b credits name invoices that do not exist (unmatched) — set aside, so no later section finds open work of them.
foreach ([$c3bM1, $c3bM3, $c3bM4] as $c3bMsg) {
    foreach ($c3bMsg->getTransactions() as $c3bT) {
        $bank($wireDi())->ignore((int) $c3bT->getId(), true, 'Harness C3b');
    }
}
foreach ($db->fetchFirstColumn("SELECT t.id FROM bank_transaction t JOIN bank_message m ON m.id = t.message_id WHERE m.message_id = 'C3B-MSG-2'") as $c3bTid) {
    $bank($wireDi())->ignore((int) $c3bTid, true, 'Harness C3b');
}

// ADR-061 stage C4: financial's bank check asks which posting belongs to which bank link (`bankEntryOwners`) — a payment's
// entry (origin `payment` / the payment id) belongs to the camt.054 ENTRY its transaction came in, else to its day group.
$c4Booked = $db->fetchAssociative('SELECT payment_id, entry_ref, message_id, COALESCE(booking_date, value_date) AS day FROM bank_transaction WHERE payment_id IS NOT NULL ORDER BY id LIMIT 1') ?: [];
$c4Manual = (int) $db->fetchOne('SELECT p.id FROM payment p WHERE NOT EXISTS (SELECT 1 FROM bank_transaction t WHERE t.payment_id = p.id) ORDER BY p.id LIMIT 1');
$wireDi();
$c4Keys   = (new \Z77\Module\Debtor\Services\DebtorBankEntryOwner())->ownerKeys([
    ['id' => 901, 'sourceType' => 'payment', 'sourceRef' => (string) ($c4Booked['payment_id'] ?? 0)],
    ['id' => 902, 'sourceType' => 'payment', 'sourceRef' => (string) $c4Manual],
    ['id' => 903, 'sourceType' => 'invoice', 'sourceRef' => '1'],
    ['id' => 904, 'sourceType' => 'payment', 'sourceRef' => (string) ($c4Booked['payment_id'] ?? 0)],
]);
$c4Expected = $c4Booked === [] ? [] : array_fill_keys([901, 904], ($c4Booked['entry_ref'] ?? null) !== null
    ? \Z77\Module\Debtor\Services\BankEntryLinkService::entryKey((string) $c4Booked['entry_ref'])
    : \Z77\Module\Debtor\Services\BankEntryLinkService::dayKey((int) $c4Booked['message_id'], (string) $c4Booked['day']));
check('C4-1 the answer to the bank check of financial (ADR-061 stage C4): every entry of a payment that came from a bank transaction names the link key of its camt.054 entry (or day group) — a payment entered by hand and another origin name none; declared under `bankEntryOwners`, read-only, nothing about the payment postings changes',
    $c4Booked !== [] && $c4Manual > 0 && $c4Keys === $c4Expected
    && DI::getModuleManager()->getModuleConfig('debtor')?->get('bankEntryOwners') === [\Z77\Module\Debtor\Services\DebtorBankEntryOwner::class],
    json_encode([$c4Booked, $c4Manual, $c4Keys]));

// Owner 2026-11-18: the collective credit of QR payments cannot be set «privat» in financial — debtor CLAIMS it (`bankMovementClaims`).
$claimEm     = $wireDi();
$claimOf     = fn(string $ref) => (new \Z77\Module\Debtor\Services\CollectiveCreditBankClaim())->claimOn($claimEm->getRepository(\Z77\Module\Financial\Entities\BankMovement::class)->find($c3bMovement($ref)), $claimEm);
$claimQr     = $claimOf('O/2608040001');
$claimSingle = $claimOf('A-SAL-0806');
$claimStates = new \Z77\Module\Financial\Bank\BankMovementStates($wireDi(), 'tester');
check('C4-2 debtor claims the COLLECTIVE CREDIT of QR payments (bank transaction code PMNT/RCDT/VCOM on a bank account whose IBAN an active payment target carries): the sentence names the day and points to «Bankabgleich …»; an individual credit with a payer (DMCT) is not claimed; declared under `bankMovementClaims`, and financial\'s «Privat» asks the installed modules',
    is_string($claimQr) && str_contains($claimQr, 'Gutschrift vom 04.08.2026') && str_contains($claimQr, 'Sammeleingang von QR-Zahlungen') && str_contains($claimQr, '«Bankabgleich …»')
    && $claimSingle === null && $claimStates->claimOn($claimEm->getRepository(\Z77\Module\Financial\Entities\BankMovement::class)->find($c3bMovement('O/2608040001'))) === $claimQr
    && DI::getModuleManager()->getModuleConfig('debtor')?->get('bankMovementClaims') === [\Z77\Module\Debtor\Services\CollectiveCreditBankClaim::class],
    json_encode([$claimQr, $claimSingle], JSON_UNESCAPED_UNICODE));

// ── T. P4 part 3: dunning, the fee as a document kind (plan §6.5, owner 2026-10-06) ──

echo "T. The fee as a document kind: InvoiceKind::Fee, the invoice range, no VAT, posted on the dunning-fee account\n";
use Z77\Module\Debtor\Services\DunningService;
use Z77\Module\Debtor\Services\DunningRefusedException;
use Z77\Module\Debtor\Pdf\DunningPdf;
$feeAccount = (string) $db->fetchOne('SELECT account_dunning_fee FROM mandator');
check('T1 InvoiceKind::Fee: label «Gebühr», payable; a credit note is not payable; no kind names a range of its own any more (one series, owner 2026-10-10)',
    InvoiceKind::Fee->label() === 'Gebühr' && !method_exists(InvoiceKind::class, 'numberRange') && InvoiceKind::Fee->isPayable() && !InvoiceKind::CreditNote->isPayable() && InvoiceKind::Invoice->isPayable());
$emT = $wireDi();
$rangeBefore = (int) $rangeOf('document.2607');   // the fee below is dated 2026-07-15
$feeDoc = $service($emT)->invoice(InvoiceDraft::fee($mid, day('2026-07-15'), 'CHF', chf('20.00'), 'Mahngebühr Test', $feeAccount, 'qr', 'dunning', '0:test'));
check('T2 InvoiceDraft::fee() → a document of kind fee, as a draft without a number yet: one lump-sum line without tax code, no tax rows, net = gross = 20.00, a QRR payment part (its reference follows with the number), source dunning',
    $feeDoc->kind() === InvoiceKind::Fee && $feeDoc->getNumber() === null && (int) $rangeOf('document.2607') === $rangeBefore
    && count($feeDoc->getLines()) === 1 && $feeDoc->getLines()[0]->getTaxCode() === null && $feeDoc->getLines()[0]->getRevenueAccount() === $feeAccount && $feeDoc->getTaxes() === []
    && $feeDoc->getNetTotal()->toDecimal() === '20.00' && $feeDoc->getGrossTotal()->toDecimal() === '20.00' && $feeDoc->getTaxTotal()->isZero()
    && $feeDoc->getPayment()->getReferenceType() === 'QRR' && $feeDoc->getPayment()->getReference() === '' && $feeDoc->getSourceType() === 'dunning');
$journalBefore = $journalCount();
$service($wireDi())->finalize([$at($feeDoc->getId())]);
$feeDoc = $readInvoice($feeDoc->getId());
check('T2b … booked: the next number of the ONE series in its month (July: 2607…), named «Gebühr n», the QRR reference under its own number',
    $feeDoc->getNumber() === 26070000 + $rangeBefore + 1 && (int) $rangeOf('document.2607') === $rangeBefore + 1 && $feeDoc->documentName() === 'Gebühr ' . $feeDoc->getNumber()
    && $feeDoc->getPayment()->getReference() === QrReferenceLayout::forDocument(1000, $feeDoc->getNumber()));
$feeRef = $readInvoice($feeDoc->getId())->getLedgerEntryRef();
$fl     = $entryLines((string) $feeRef);
check('T3 finalize() of a fee: receivable DEBIT 20.00 | dunning-fee account CREDIT 20.00, no tax data, no VAT line; the fee is a payable document (open 20.00) and the CAMT lookup by number finds it',
    $journalCount() === $journalBefore + 1 && count($fl) === 2 && $fl[0]['account_number'] === $mandatorAccounts['account_receivable'] && $fl[0]['debit'] === '20.00'
    && $fl[1]['account_number'] === $feeAccount && $fl[1]['credit'] === '20.00' && $fl[1]['tax_code'] === null
    && $service($wireDi())->openAmount($readInvoice($feeDoc->getId()))->toDecimal() === '20.00'
    && $wireDi()->getRepository(Invoice::class)->findPayableByNumber($feeDoc->getNumber())?->getId() === $feeDoc->getId());
check('T4 a fee line with a tax code is refused; a fee at 0.00 is refused',
    $refusal(fn() => $service($wireDi())->invoice(new InvoiceDraft(InvoiceKind::Fee, $mid, day('2026-07-15'), day('2026-07-15'), null, 'CHF', \Z77\Module\Vat\Calculation\PriceMode::Net, null, null, [LineDraft::lumpSum('x', chf('1.00'), 'UN', $feeAccount)], 'dunning', 'x'))) === InvoiceRefusedException::LINE
    && $refusal(fn() => $service($wireDi())->invoice(InvoiceDraft::fee($mid, day('2026-07-15'), 'CHF', chf('0.00'), 'x', $feeAccount, 'qr', 'dunning', 'x'))) === InvoiceRefusedException::NEGATIVE_TOTAL);

echo "T. … the due list and the run: levels from the ladder, the fee document with the notice\n";
$dun  = fn(UnifiedEntityManager $em) => new DunningService($em, 'mahner');
// disc-2-10: due after 20 days → 2026-06-30; with a payment target — the fee document takes the invoice's.
$invE = $service($wireDi())->invoice(InvoiceDraft::invoice($mid, day('2026-06-10'), day('2026-06-10'), 'CHF', [LineDraft::service('Stunden', '1.000', 'h', chf('100.00'), 'UN', '3400')], paymentTargetCode: 'qr'));
$service($wireDi())->finalize([$at($invE->getId())]);
$invE = $readInvoice($invE->getId());   // numbered by the booking print — in ANOTHER unit of work's EntityManager
$dueIds = fn(array $list) => array_map(fn($i) => $i['invoice']->getId(), $list);
check('T5 dueList(): nothing on the due date + 9 days; on due + 10 the invoice is due for «Zahlungserinnerung» (level 1, no fee) with its open 108.10; a settled invoice never appears',
    !in_array($invE->getId(), $dueIds($dun($wireDi())->dueList(day('2026-07-09'))), true)
    && (function () use ($dun, $wireDi, $invE, $dueIds): bool {
        $list = $dun($wireDi())->dueList(day('2026-07-10'));
        $item = array_values(array_filter($list, fn($i) => $i['invoice']->getId() === $invE->getId()))[0] ?? null;
        return $item !== null && $item['open']->toDecimal() === '108.10' && $item['current'] === null && $item['next']->getCode() === 'reminder' && $item['dueSince']->format('Y-m-d') === '2026-07-10';
    })()
    && !in_array($invA->getId(), $dueIds($dun($wireDi())->dueList(new \DateTimeImmutable('today'))), true));
$run1 = $dun($wireDi())->run(day('2026-07-20'), [$invE->getId()]);
$n1   = $run1->getNotices()[0];
check('T6 run() at level 1: one notice (reminder, open 108.10, no fee document), the run dated and stamped; the invoice\'s history shows it; the same day again → not-due (the next level needs due + 30)',
    count($run1->getNotices()) === 1 && $n1->getLevelCode() === 'reminder' && $n1->getLevelNumber() === 1 && $n1->getOpenAmount()->toDecimal() === '108.10' && $n1->getFeeInvoice() === null
    && $run1->getRunDate()->format('Y-m-d') === '2026-07-20' && $run1->getCreatedBy() === 'mahner'
    && count($dun($wireDi())->noticesOf($readInvoice($invE->getId()))) === 1
    && caught(fn() => $dun($wireDi())->run(day('2026-07-20'), [$invE->getId()]), DunningRefusedException::class)?->reason === DunningRefusedException::NOT_DUE);
$journalBefore = $journalCount();
$rangeBefore   = (int) $rangeOf('document.2608');   // the fee document is dated the run date
$run2 = $dun($wireDi())->run(day('2026-08-10'), [$invE->getId()]);
$n2   = $run2->getNotices()[0];
$fee2 = $n2->getFeeInvoice();
check('T7 run() at level 2 («1. Mahnung», fee 20.00): the notice carries a FEE DOCUMENT — kind fee, numbered at its booking inside the run (the next of the run date\'s month, the range locked FIRST), final, posted (one entry), source dunning «{invoice}:{level}», the invoice\'s payment target; open on the fee 20.00, on the invoice still 108.10',
    $n2->getLevelCode() === 'dunning-1' && $fee2 !== null && $fee2->kind() === InvoiceKind::Fee && $fee2->getNumber() === 26080000 + $rangeBefore + 1 && $fee2->isPosted() && $fee2->getLedgerEntryRef() !== null
    && $journalCount() === $journalBefore + 1 && $fee2->getSourceRef() === $invE->getNumber() . ':dunning-1' && $fee2->getPayment()->getTargetCode() === 'qr' && $fee2->getGrossTotal()->toDecimal() === '20.00'
    && str_contains($fee2->getLines()[0]->getText(), '1. Mahnung') && $service($wireDi())->openAmount($readInvoice($fee2->getId()))->toDecimal() === '20.00' && $service($wireDi())->openAmount($readInvoice($invE->getId()))->toDecimal() === '108.10');
check('T8 refusals: no selection (nothing), a date in the future (date), an unknown id (not-found) — and a debtor with a dunning block is not on the due list',
    caught(fn() => $dun($wireDi())->run(day('2026-08-10'), []), DunningRefusedException::class)?->reason === DunningRefusedException::NOTHING
    && caught(fn() => $dun($wireDi())->run((new \DateTimeImmutable('today'))->modify('+1 day'), [$invE->getId()]), DunningRefusedException::class)?->reason === DunningRefusedException::DATE
    && caught(fn() => $dun($wireDi())->run(day('2026-08-10'), [999999]), DunningRefusedException::class)?->reason === DunningRefusedException::NOT_FOUND
    && (function () use ($wireDi, $dun, $mid, $invE, $dueIds): bool {
        $em = $wireDi(); $p = $em->getRepository(DebtorProfile::class)->findByContact($mid);
        (new DebtorProfileService($em))->update($p, ['dunning_block' => true]);
        $blocked = !in_array($invE->getId(), $dueIds($dun($wireDi())->dueList(new \DateTimeImmutable('today'))), true);
        $em2 = $wireDi(); (new DebtorProfileService($em2))->update($em2->getRepository(DebtorProfile::class)->findByContact($mid), ['dunning_block' => false]);
        return $blocked;
    })());

echo "T. … the notice as PDF, and the CAMT booking that places the fee's share on the fee document\n";
$emT2   = $wireDi();
$level2 = $dun($emT2)->levelOf($dun($emT2)->notice((int) $n2->getId()));
$pdfBin = DunningPdf::of($dun($emT2)->notice((int) $n2->getId()), $level2, $emT2)->withoutCompression()->output();
check('T9 the notice PDF: the level\'s title, the invoice named, the fee line, the total 128.10 and a payment part over 128.10 under the INVOICE\'s reference',
    str_starts_with($pdfBin, '%PDF-') && str_contains($pdfBin, '(1. Mahnung)') && str_contains($pdfBin, 'Rechnung ' . $invE->getNumber()) && str_contains($pdfBin, '(128.10)')
    && str_contains($pdfBin, '(Zahlteil)') && str_contains($pdfBin, '(' . QrReference::format($readInvoice($invE->getId())->getPayment()->getReference()) . ')')
    && DunningPdf::fileName($n2, $level2) === 'mahnung-rechnung-' . $invE->getNumber() . '.pdf' || str_contains(DunningPdf::fileName($n2, $level2), 'rechnung-' . $invE->getNumber()));
$msgT = $bank($wireDi())->import($camtXml('MSG-T1', [['amount' => '128.10', 'date' => '2026-08-20', 'ref' => $qrrOf(1000, $invE->getNumber()), 'txid' => 'E-full']]), 'camt054-t1.xml');
$bookedT = $bank($wireDi())->book((int) $msgT->getId());
$txT = $bookedT->getTransactions()[0];
check('T10 a credit of 128.10 under the invoice\'s reference: 108.10 settle the invoice, the 20.00 above go to the debtor\'s open FEE document — both settled, no remainder, the note says so',
    $txT->state()->value === 'booked' && $txT->getRemainder()->isZero() && str_contains((string) $txT->getNote(), 'Mit der Rechnung bezahlt') && str_contains((string) $txT->getNote(), $fee2->documentName())
    && $service($wireDi())->openAmount($readInvoice($invE->getId()))->isZero() && $service($wireDi())->openAmount($readInvoice($fee2->getId()))->isZero()
    && $service($wireDi())->openAmount($readInvoice($feeDoc->getId()))->toDecimal() === '20.00');

echo "T. … NON by the message names every payable kind; a double «Verbuchen» books once (review 2026-10-13)\n";
$msgT2 = $bank($wireDi())->import($camtXml('MSG-T2', [
    ['amount' => '5.00', 'date' => '2026-08-25', 'ustrd' => 'Teilzahlung Gebühr ' . $feeDoc->getNumber(), 'txid' => 'F-non'],
    ['amount' => '5.00', 'date' => '2026-08-25', 'ustrd' => 'Gutschrift 26019999', 'txid' => 'G-cn'],
]), 'camt054-t2.xml');
$txT2 = $msgT2->getTransactions();
check('T10b NON: «Gebühr n» in the message matches the fee document (labels from InvoiceKind, not only «Rechnung n»), the note names it; «Gutschrift n» is no payable kind → unmatched',
    $txT2[0]->state()->value === 'matched' && $txT2[0]->getInvoice()?->getId() === $feeDoc->getId() && str_contains((string) $txT2[0]->getNote(), '«Gebühr ' . $feeDoc->getNumber() . '»')
    && $txT2[1]->state()->value === 'unmatched' && str_contains((string) $txT2[1]->getNote(), 'keine Belegnummer'));
$emStale = $wireDi();
$staleT2 = $bank($emStale)->find((int) $msgT2->getId());
$staleT2->getTransactions();   // the screen's copy: one transaction still `matched`
$paymentsT2 = $count('payment');
$bank($wireDi())->book((int) $msgT2->getId());
check('T10c a second «Verbuchen» of the same message — from a copy loaded before the first — finds nothing left to book (nothing-to-book), no second payment; the fee is open 15.00',
    caught(fn() => $bank($emStale)->book((int) $msgT2->getId()), BankImportRefusedException::class)?->reason === BankImportRefusedException::NOTHING_TO_BOOK
    && $count('payment') === $paymentsT2 + 1 && $service($wireDi())->openAmount($readInvoice($feeDoc->getId()))->toDecimal() === '15.00');
// BANK-IMPORT-DUP-001: the bank delivers the same partial payment again under a NEW message id — the message id does not
// catch it, the fee is still open: without the cross-message check it would be matched and booked a second time.
$paymentsT2b = $count('payment');
$msgT2b      = $bank($wireDi())->import($camtXml('MSG-T2-B', [['amount' => '5.00', 'date' => '2026-08-25', 'ustrd' => 'Teilzahlung Gebühr ' . $feeDoc->getNumber(), 'txid' => 'F-non']]), 'camt054-t2-b.xml');
$txT2b       = $msgT2b->getTransactions();
check('T10d the same partial payment re-delivered under a NEW message id (same reference, amount, value date): imported, but UNMATCHED with a note naming the earlier message — «Verbuchen» finds nothing to book, no second payment, the fee still open 15.00 (BANK-IMPORT-DUP-001)',
    count($txT2b) === 1 && $txT2b[0]->state()->value === 'unmatched' && $txT2b[0]->getInvoice() === null
    && str_contains((string) $txT2b[0]->getNote(), 'kam schon mit der Meldung «MSG-T2»') && str_contains((string) $txT2b[0]->getNote(), 'wohl doppelt geliefert')
    && caught(fn() => $bank($wireDi())->book((int) $msgT2b->getId()), BankImportRefusedException::class)?->reason === BankImportRefusedException::NOTHING_TO_BOOK
    && $count('payment') === $paymentsT2b && $service($wireDi())->openAmount($readInvoice($feeDoc->getId()))->toDecimal() === '15.00',
    json_encode([$txT2b[0]->state()->value ?? null, $txT2b[0]->getNote() ?? null], JSON_UNESCAPED_UNICODE));
// BANK-IMPORT-DUP-002 (external review EXT-FIN-02, owner 2026-12-12): the office assigns the flagged duplicate by hand — the
// fee still has 15.00 open, so only the booking's own guard keeps the 5.00 from being booked a second time.
$assignedT2b = $bank($wireDi())->assign((int) $txT2b[0]->getId(), $feeDoc->getNumber());
$bank($wireDi())->book((int) $msgT2b->getId());
$afterT2b    = $bank($wireDi())->find((int) $msgT2b->getId())->getTransactions()[0];
check('T10e the flagged duplicate ASSIGNED by hand keeps its duplicate note («Manuell zugeordnet.» appended); «Verbuchen» then finds its twin booked under MSG-T2 and books NOTHING — no second payment, the fee still open 15.00, the transaction back to unmatched with the note naming the message (BANK-IMPORT-DUP-002)',
    $assignedT2b->state()->value === 'matched' && str_contains((string) $assignedT2b->getNote(), 'wohl doppelt geliefert') && str_ends_with((string) $assignedT2b->getNote(), ' Manuell zugeordnet.')
    && $afterT2b->state()->value === 'unmatched' && $afterT2b->getPayment() === null && $afterT2b->getInvoice() === null
    && $afterT2b->getNote() === 'Dieselbe Gutschrift ist bereits mit der Meldung «MSG-T2» verbucht, nicht nochmals gebucht.'
    && $count('payment') === $paymentsT2b && $service($wireDi())->openAmount($readInvoice($feeDoc->getId()))->toDecimal() === '15.00',
    json_encode([$assignedT2b->getNote(), $afterT2b->state()->value, $afterT2b->getNote()], JSON_UNESCAPED_UNICODE));

echo "T. … the screens: the due list with the run, the notice PDF, the history in the invoice mask\n";
$dunHost = function () {
    return new class {
        use \Z77\Module\Debtor\Ui\DunningControllerTrait { listAction as public; runAction as public; noticePdfAction as public; }
        public array $context = [];
        public object $messageService;
        public object $layoutManager;
        public object $help;
        public ?string $redirectedTo = null;
        public array $bytes = [];
        public ?\Z77\Shared\Entities\BackendUser $mailUser = null;
        public function __construct()
        {
            $this->mailUser = new \Z77\Shared\Entities\BackendUser(['username' => 'sachbearbeiter', 'sender_identities' => [
                ['name' => 'Sabine Sachbearbeiter', 'email' => 'sabine@example.ch'],
                ['name' => 'Buchhaltung', 'email' => 'buchhaltung@example.ch'],
            ]]);
            (new \ReflectionProperty(\Z77\Shared\Entities\BackendUser::class, 'id'))->setValue($this->mailUser, 42);
            $this->help = new \Z77\Core\Services\HelpService();
            $this->layoutManager = new class {
                public array $sections = [];
                public function removeSection(string $s): void { unset($this->sections[$s]); }
                public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = $path . '/' . $name; }
            };
            $this->messageService = new class {
                public array $flashes = [];
                public function pushFlashAfterRedirect(string $type, string $message): void { $this->flashes[] = [$type, $message]; }
            };
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
        protected function bytes(string $content, string $filename, string $mimeType, bool $inline = true): \Z77\Core\Http\Response\BytesResponse { $this->bytes = ['content' => $content, 'filename' => $filename, 'mime' => $mimeType]; return new \Z77\Core\Http\Response\BytesResponse($content, $filename, $mimeType, $inline); }
        private function dunningService(): DunningService { return new DunningService($this->em(), 'mahner'); }
    };
};
$invF = $service($wireDi())->invoice($oneLine($mid, '2026-06-11', '1.000', '30.00'));
$service($wireDi())->finalize([$at($invF->getId())]);
// As of 12.8. — not before the latest run (10.8., T7): a run is never backdated (owner 2026-10-13).
$useRequest(['as_of' => '2026-08-12']);
$host = $dunHost();
$host->listAction();
$listHtml   = $renderer->partial('Backend/DunningController/listAction', $host->context);
$dunToolbar = $renderSlot($host, 'hc2');
check('T11 «Fällig» as of 12.8. (owner 2026-12-09, F1/F8/F10): the screen opens on «Fällig»; the due invoice pre-ticked for the form #dunning-run, its lock opening the invoice WINDOW, «Zahlungserinnerung» as the next level; «Mahnlauf starten» green in the selection bar ABOVE the list, no hint line beside it (hint sweep 2026-12-22, D7: «datiert auf den Stichtag» is the help\'s); «Spalten» but NO column search (the named exception); the action cell (hc1) stays empty',
    $host->context['view'] === 'due' && in_array($invF->getId(), $dueIds($host->context['due']), true)
    && str_contains($listHtml, 'name="doc[]" form="dunning-run" value="' . $invF->getId() . '" checked')
    && str_contains($listHtml, 'data-window-open="/backend/finance/invoice/edit?id=' . $invF->getId() . '"') && str_contains($listHtml, 'Zahlungserinnerung')
    && preg_match('/class="z77-form-actions">.*?be-btn--confirm.*?Mahnlauf starten/s', $listHtml) === 1 && !str_contains($listHtml, 'datiert auf den') && !str_contains($listHtml, 'data-selection-bar=')
    && strpos($listHtml, 'Mahnlauf starten</span>') < strpos($listHtml, 'data-due-invoice=') && str_contains($listHtml, 'be-list__columns') && !str_contains($listHtml, 'role="search"')
    && !isset($host->layoutManager->sections['hc1']) && !str_contains(file_get_contents($package . '/src/Ui/DunningControllerTrait.php'), "'hc1'"),
    strip_tags($listHtml));
check('T11a the toolbar (hc2, F1/F8): the tabs «Fällig · Gemahnt · Erledigt» in this order, «Fällig» active, a count on «Fällig» (the due list shown) and on «Gemahnt», none on «Erledigt»; then «Stichtag» (the day shown) with «Anzeigen» — no filter of the other tabs',
    ($host->layoutManager->sections['hc2'] ?? []) === ['Backend/DunningController/toolbar']
    && preg_match('/class="be-viewtabs__tab is-active"[^>]*>Fällig<span class="be-viewtabs__count">' . count($host->context['due']) . '<\/span><\/a>.*?>Gemahnt<span class="be-viewtabs__count">\d+<\/span><\/a>.*?>Erledigt<\/a>/s', $dunToolbar) === 1
    && substr_count($dunToolbar, 'be-viewtabs__count') === 2
    && str_contains($dunToolbar, '<label for="dunning-as-of">Stichtag</label>') && str_contains($dunToolbar, 'name="as_of" value="2026-08-12"') && str_contains($dunToolbar, '>Anzeigen</button>')
    && !str_contains($dunToolbar, '-filter"'),
    strip_tags($dunToolbar));
$dunListHelp = $renderer->partial('Backend/DunningController/list.help', []);
check('T11b the list\'s help (HELP-003, D7): attached with `toolbar: true`; one section per tab — «Fällig», «Gemahnt», «Erledigt» —, «Mahnlauf starten», «Per E-Mail senden …» for the ticked notices, the ⋮ with «Mahnung als PDF öffnen», «letzte Stufe», the three ways of «Erledigt»; one field section — «Stichtag» (`as_of`), the field the toolbar carries',
    $listHelp($host, 'DunningController', 'Hilfe: Mahnungen')
    && array_filter(['Fällig', 'Mahnlauf starten', 'Gemahnt', 'Per E-Mail senden …', 'Erledigt'], fn($h) => !str_contains($dunListHelp, '<h4>' . $h . '</h4>')) === []
    && str_contains($dunListHelp, '<strong>Mahnung als PDF öffnen</strong>') && str_contains($dunListHelp, '<strong>letzte Stufe</strong>')
    && array_filter(['bezahlt', 'gutgeschrieben', 'abgeschrieben'], fn($w) => !str_contains($dunListHelp, '<strong>' . $w . '</strong>')) === []
    && preg_match_all('/<section data-help-field="([a-z_]+)">/', $dunListHelp, $mDF) === 1 && $mDF[1] === ['as_of'] && str_contains($dunToolbar, 'data-help-key="as_of"'));
$useRequest([], ['as_of' => '2026-08-12', 'doc' => []]);
$host = $dunHost();
$host->runAction();
$dunRefusedTo    = $host->redirectedTo;
$dunRefusedFlash = $host->messageService->flashes[0] ?? [];
$useRequest([], ['as_of' => '2026-08-12', 'doc' => [(string) $invF->getId()]]);
$host = $dunHost();
$host->runAction();
$runF = (int) $db->fetchOne('SELECT run_id FROM dunning_notice WHERE invoice_id = ? ORDER BY id DESC LIMIT 1', [$invF->getId()]);
check('T12 «Mahnlauf starten» through the host (F4): the run, the flash with the counts, the redirect to «Gemahnt» FILTERED on the new run; a refused run (nothing ticked) goes back to «Fällig» as of the day with the reason',
    $host->redirectedTo === '/backend/finance/dunning/list?view=dunned&run=' . $runF && ($host->messageService->flashes[0][0] ?? '') === 'success'
    && str_contains($host->messageService->flashes[0][1], '1 Mahnungen') && count($dun($wireDi())->noticesOf($readInvoice($invF->getId()))) === 1
    && $dunRefusedTo === '/backend/finance/dunning/list?as_of=2026-08-12' && ($dunRefusedFlash[0] ?? '') === 'error' && str_starts_with($dunRefusedFlash[1] ?? '', 'Kein Mahnlauf: '),
    json_encode([$host->redirectedTo, $runF, $dunRefusedTo, $dunRefusedFlash], JSON_UNESCAPED_UNICODE));
$useRequest(['view' => 'dunned', 'run' => (string) $runF]);
$host = $dunHost();
$host->listAction();
$dunnedHtml = $renderer->partial('Backend/DunningController/listAction', $host->context);
$dunToolbar = $renderSlot($host, 'hc2');
$rowF       = array_values(array_filter($host->context['rows'], fn($r) => $r->id === $invF->getId()))[0] ?? null;
check('T12a … the target of that redirect, «Gemahnt» filtered on the run (F4, F9, F10): one row per dunned invoice with its LATEST notice — the level, the notice date as a column, the open amount TODAY, «nächste Stufe» —, the row ⋮ (notice-actions), the column search, «Spalten»; the toolbar: «Gemahnt» active, the filters «Mahnlauf» and «Stufe», no «Stichtag»; without the outbox no «Versand» filter and no selection',
    $host->context['view'] === 'dunned' && array_map(fn($r) => $r->id, $host->context['rows']) === [$invF->getId()] && $rowF !== null
    && $rowF->levelCode === 'reminder' && $rowF->runId === $runF && $rowF->runDate->format('Y-m-d') === '2026-08-12'
    && $rowF->open->toDecimal() === $service($wireDi())->openAmount($readInvoice($invF->getId()))->toDecimal() && ($host->context['outlook'][$invF->getId()] ?? '') === '1. Mahnung fällig'
    && str_contains($dunnedHtml, 'data-dunning-notice="' . $rowF->noticeId . '" data-dunned-invoice="' . $invF->getId() . '"')
    && str_contains($dunnedHtml, 'data-menu-open="/backend/finance/dunning/notice-actions?id=' . $rowF->noticeId . '"')
    && str_contains($dunnedHtml, '>12.08.2026</label>') && str_contains($dunnedHtml, 'role="search"') && str_contains($dunnedHtml, 'be-list__columns')
    && !str_contains($dunnedHtml, 'name="notice[]"') && !str_contains($dunnedHtml, 'Per E-Mail senden')
    && preg_match('/class="be-viewtabs__tab is-active"[^>]*>Gemahnt/', $dunToolbar) === 1 && str_contains($dunToolbar, 'id="dunning-dunned-run-filter"') && str_contains($dunToolbar, 'id="dunning-dunned-stage-filter"')
    && !str_contains($dunToolbar, 'dunning-dunned-sent-filter') && !str_contains($dunToolbar, 'name="as_of"'),
    strip_tags($dunnedHtml));

echo "T. … the dunning rules of 2026-10-13: the interval after the last notice, no backdating, no future\n";
// invF: due 1.7. (disc-2-10), reminder on 12.8. (T12) → «1. Mahnung» is past its 30 days after due (31.7.)
// but due only 10 days after the reminder: 22.8.
$dueOn = fn(string $day) => array_values(array_filter($dun($wireDi())->dueList(day($day)), fn($i) => $i['invoice']->getId() === $invF->getId()))[0] ?? null;
check('T12b the next level waits N days after the invoice\'s LAST notice (owner 2026-10-13): on 21.8. «1. Mahnung» is past its days after due but not due; on 22.8. it is, «seit» the 22.8.; a run on 21.8. is refused (not-due), nothing issued',
    $dueOn('2026-08-21') === null
    && ($dueOn('2026-08-22')['next'] ?? null)?->getCode() === 'dunning-1' && $dueOn('2026-08-22')['dueSince']->format('Y-m-d') === '2026-08-22'
    && caught(fn() => $dun($wireDi())->run(day('2026-08-21'), [$invF->getId()]), DunningRefusedException::class)?->reason === DunningRefusedException::NOT_DUE
    && count($dun($wireDi())->noticesOf($readInvoice($invF->getId()))) === 1);
$runsBefore = $count('dunning_run');
$backdated  = caught(fn() => $dun($wireDi())->run(day('2026-08-11'), [$invF->getId()]), DunningRefusedException::class);
check('T12c no backdating: a run dated before the latest run (12.8.) is refused (date) naming that run, and so is the due list as of that day; a date in the future is refused for both; the latest run\'s own day is allowed',
    $backdated?->reason === DunningRefusedException::DATE && str_contains($backdated->getMessage(), '12.08.2026') && $count('dunning_run') === $runsBefore
    && caught(fn() => $dun($wireDi())->dueList(day('2026-08-11')), DunningRefusedException::class)?->reason === DunningRefusedException::DATE
    && caught(fn() => $dun($wireDi())->dueList((new \DateTimeImmutable('today'))->modify('+1 day')), DunningRefusedException::class)?->reason === DunningRefusedException::DATE
    && is_array($dun($wireDi())->dueList(day('2026-08-12'))));
$useRequest(['as_of' => '2026-08-11']);
$host = $dunHost();
$host->listAction();
check('T12d the screen as of a backdated day shows the refusal instead of a list (server decides)',
    $host->context['due'] === [] && str_contains((string) $host->context['notice'], 'nicht zurückdatiert'));
// The CAMT booking reads the open amount AFTER its row locks: a payment recorded between the screen's
// look and «Verbuchen» is seen — the credit is not placed a second time (review 2026-10-13 M2).
$openF  = $service($wireDi())->openAmount($readInvoice($invF->getId()));
$msgT3  = $bank($wireDi())->import($camtXml('MSG-T3', [['amount' => $openF->toDecimal(), 'date' => '2026-08-26', 'ref' => $qrrOf(1000, (int) $readInvoice($invF->getId())->getNumber()), 'txid' => 'F-full']]), 'camt054-t3.xml');
$emT3   = $wireDi();
$bank($emT3)->find((int) $msgT3->getId())->getTransactions();   // the screen's copy: matched, open as before
$pay($wireDi())->record(new PaymentDraft($invF->getId(), day('2026-08-25'), $openF, chf('0.00'), chf('0.00'), 'qr', 'bar am Schalter'));
$paymentsT3 = $count('payment');
$txT3 = $bank($emT3)->book((int) $msgT3->getId())->getTransactions()[0];
check('T12e a payment recorded between the screen\'s look and «Verbuchen»: the booking sees it under the lock — the credit goes back to unmatched («bereits beglichen»), no second payment, the invoice open 0.00, never negative',
    $txT3->state()->value === 'unmatched' && str_contains((string) $txT3->getNote(), 'bereits beglichen') && $count('payment') === $paymentsT3
    && $service($wireDi())->openAmount($readInvoice($invF->getId()))->isZero());
$useRequest(['view' => 'settled', 'period' => 'all']);
$host = $dunHost();
$host->listAction();
$settledHtml = $renderer->partial('Backend/DunningController/listAction', $host->context);
$dunToolbar  = $renderSlot($host, 'hc2');
$settledIds  = array_map(fn($r) => $r->id, $host->context['rows']);
$rowSF       = array_values(array_filter($host->context['rows'], fn($r) => $r->id === $invF->getId()))[0] ?? null;
$dunTodayT   = new \DateTimeImmutable('today');
check('T12f «Erledigt» (F6, F7, F10): invE (invoice AND fee paid by the CAMT credit) and invF (paid at the counter) — nothing open on them —, read only with the lock (no ⋮, no checkbox), «wie» bezahlt, «erledigt am» the day of the last payment; neither in «Gemahnt»; the toolbar: «Zeitraum» (starting on «letzte 90 Tage» — 90 days back, «dieses Jahr» from 1 January, «alle» without a bound) and «Wie»; no count on «Erledigt»',
    in_array($invE->getId(), $settledIds, true) && $rowSF !== null && $rowSF->settlement === 'paid' && $rowSF->settledOn?->format('Y-m-d') === '2026-08-25'
    && str_contains($settledHtml, 'data-settled-invoice="' . $invF->getId() . '"') && str_contains($settledHtml, '>bezahlt</span>') && !str_contains($settledHtml, 'data-menu-open=') && !str_contains($settledHtml, 'name="notice[]"') && !str_contains($settledHtml, 'data-check-all=')
    && $dun($wireDi())->dunned(new \Z77\Module\Debtor\Repositories\DunnedSearch(number: (int) $readInvoice($invF->getId())->getNumber()), 0, 10) === []
    && $dun($wireDi())->dunned(new \Z77\Module\Debtor\Repositories\DunnedSearch(number: (int) $readInvoice($invE->getId())->getNumber()), 0, 10) === []
    && str_contains($dunToolbar, 'id="dunning-settled-period-filter"') && str_contains($dunToolbar, 'letzte 90 Tage') && str_contains($dunToolbar, 'id="dunning-settled-how-filter"') && substr_count($dunToolbar, 'be-viewtabs__count') === 2
    && \Z77\Module\Debtor\Ui\DunningListing::settledSearch(\Z77\Module\Debtor\Ui\DunningListing::settledDefinition()->read([]), $dunTodayT)->since === $dunTodayT->modify('-90 days')->format('Y-m-d')
    && \Z77\Module\Debtor\Ui\DunningListing::settledSearch(\Z77\Module\Debtor\Ui\DunningListing::settledDefinition()->read(['period' => 'year']), $dunTodayT)->since === $dunTodayT->format('Y') . '-01-01'
    && \Z77\Module\Debtor\Ui\DunningListing::settledSearch(\Z77\Module\Debtor\Ui\DunningListing::settledDefinition()->read(['period' => 'all']), $dunTodayT)->since === null,
    json_encode([$settledIds, $rowSF?->settlement, $rowSF?->settledOn?->format('Y-m-d'), str_contains($settledHtml, '>bezahlt</span>'), str_contains($dunToolbar, 'id="dunning-settled-period-filter"'), str_contains($dunToolbar, 'id="dunning-settled-how-filter"'), substr_count($dunToolbar, 'be-viewtabs__count')]));
$useRequest(['id' => $n2->getId()]);
$host = $dunHost();
$host->noticePdfAction();
check('T13 the notice PDF through the host: application/pdf, named after level and invoice', ($host->bytes['mime'] ?? '') === 'application/pdf' && str_starts_with($host->bytes['content'], '%PDF-') && str_ends_with($host->bytes['filename'], '.pdf'));
$useRequest(['id' => $invE->getId()]);
$host = $invoiceHost();
$host->editAction();
$detailE = $renderMain($host);
check('T14 the invoice mask lists its dunning history in the facts with the fee document (a link to ITS mask, in the window) and a PDF link; the fee document\'s mask names the invoice it belongs to',
    str_contains($detailE, 'Mahnungen') && str_contains($detailE, 'dunning-1') && str_contains($detailE, 'href="/backend/finance/invoice/edit?id=' . $fee2->getId() . '" data-window-link>' . e($fee2->documentName()) . '</a>') && str_contains($detailE, 'notice-pdf?id=')
    && (function () use ($useRequest, $invoiceHost, $renderMain, $fee2, $invE): bool { $useRequest(['id' => $fee2->getId()]); $h = $invoiceHost(); $h->editAction(); $html = $renderMain($h); return str_contains($html, 'Mahngebühr zu') && str_contains($html, 'Rechnung ' . $invE->getNumber()); })());
check('T15 source guards: the dunning trait never persists itself; the templates carry no script; host and config exist; the seed puts «Mahnungen» under «Aufträge»; the invoice views count fees with invoices',
    !str_contains(file_get_contents($package . '/src/Ui/DunningControllerTrait.php'), '->persist(')
    && !preg_match('/<script|\son[a-z]+\s*=/i', file_get_contents($package . '/res/view/templates/Backend/DunningController/listAction.tpl.php'))
    && is_file($pkgRoot . '/module-backend/src/Ui/Controllers/Finance/DunningController.php') && is_file($pkgRoot . '/module-backend/src/Ui/Config/Finance/dunningControllerConfig.inc.php')
    && (function () use ($package): bool {
        foreach (json_decode(file_get_contents($package . '/data/framework/routing/navigation.d/module-debtor.json'), true) as $row) {
            if (($row['key'] ?? '') === 'mahnungen') { return $row['parent_key'] === 'auftraege' && $row['controller'] === 'dunning' && $row['action'] === 'list'; }
        }
        return false;
    })());

// ── U. Debitoren = the open-item list, master data apart (2026-10-07, after wdv-630) ──

echo "U. Debitoren as the open-item list (wdv-630), the master data under Stammdaten\n";
use Z77\Module\Debtor\Repositories\OpenItemSearch;
use Z77\Module\Debtor\Ui\OpenItemListing;
$repoU   = fn() => $wireDi()->getRepository(Invoice::class);
$todayU  = new \DateTimeImmutable('today');
$itemsU  = fn(string $view, array $fields = []) => $repoU()->openItems(new OpenItemSearch($todayU, $view, ...$fields), 0, 500);
$idsU    = fn(array $items) => array_map(fn($i) => $i->id, $items);
$openU   = $itemsU('open');
$paidU   = $itemsU('paid');   // «Bezahlt» — the settled ones; the former view «all» is gone (owner 2026-12-08, table rule 6)
$allU    = array_merge($openU, $paidU);
$bothU   = fn(array $fields) => array_merge($itemsU('open', $fields), $itemsU('paid', $fields));
$byIdU  = array_column(array_map(fn($i) => ['id' => $i->id, 'item' => $i], $allU), 'item', 'id');
check('U1 the open view: every final payable document with an open amount — invoices AND fees, never a credit note or a document in invoicing; the open amount is the service\'s',
    $openU !== [] && array_reduce($openU, fn($ok, $i) => $ok && $i->open->isPositive() && $i->kind !== InvoiceKind::CreditNote, true)
    && in_array($feeDoc->getId(), $idsU($openU), true) && $byIdU[$feeDoc->getId()]->kind === InvoiceKind::Fee
    && $byIdU[$feeDoc->getId()]->open->toDecimal() === $service($wireDi())->openAmount($readInvoice($feeDoc->getId()))->toDecimal()
    && (int) $db->fetchOne("SELECT COUNT(*) FROM invoice WHERE kind <> 'credit-note' AND state = 'final'") === count($allU));
check('U2 a settled document is only in «Bezahlt» (`paid`): gross, settled = gross, open 0.00, the highest dunning level carried along; settled = allocations + final credit notes; «Bezahlt» holds settled documents only',
    !in_array($invE->getId(), $idsU($openU), true) && in_array($invE->getId(), $idsU($paidU), true) && isset($byIdU[$invE->getId()])
    && array_reduce($paidU, fn($ok, $i) => $ok && $i->isSettled(), true) && array_intersect($idsU($openU), $idsU($paidU)) === []
    && $byIdU[$invE->getId()]->open->isZero() && $byIdU[$invE->getId()]->settled->toDecimal() === $byIdU[$invE->getId()]->gross->toDecimal()
    && $byIdU[$invE->getId()]->level === 2 && $byIdU[$invE->getId()]->customerNumber === 1000
    && array_reduce($allU, fn($ok, $i) => $ok && $i->open->toDecimal() === $service($wireDi())->openAmount($readInvoice($i->id))->toDecimal(), true));
$overdueU = $itemsU('overdue');
$totalsU  = $repoU()->openItemTotals(new OpenItemSearch($todayU));
$sumU     = fn(array $items) => array_reduce($items, fn(Money $s, $i) => $s->add($i->open), Money::zero('CHF'))->toDecimal();
check('U3 «overdue» = open and due before today; the header totals are the sums of the open and the overdue rows, with their counts',
    array_reduce($overdueU, fn($ok, $i) => $ok && $i->isOverdue($todayU), true) && count($overdueU) === count(array_filter($openU, fn($i) => $i->isOverdue($todayU)))
    && $totalsU['count'] === count($openU) && $totalsU['openCount'] === count($openU) && $totalsU['overdueCount'] === count($overdueU)
    && Money::fromDecimal($totalsU['open'], 'CHF')->toDecimal() === $sumU($openU) && Money::fromDecimal($totalsU['overdue'], 'CHF')->toDecimal() === $sumU($overdueU));
check('U4 the column search: the document number and the customer number exact, a name part, the open amount exact, a due-date range — bound values, a «%» is a character',
    $idsU($bothU(['number' => $invE->getNumber()])) === [$invE->getId()]
    && array_reduce($bothU(['customer' => 1000]), fn($ok, $i) => $ok && $i->customerNumber === 1000, true) && count($bothU(['customer' => 1000])) > 1
    && array_reduce($bothU(['name' => 'Müller']), fn($ok, $i) => $ok && str_contains($i->name, 'Müller'), true) && $bothU(['name' => 'Müller']) !== []
    && $idsU($bothU(['open' => $byIdU[$feeDoc->getId()]->open->toDecimal(), 'number' => $feeDoc->getNumber()])) === [$feeDoc->getId()]
    && in_array($invE->getId(), $idsU($bothU(['dueFrom' => $byIdU[$invE->getId()]->dueDate->format('Y-m-d'), 'dueTo' => $byIdU[$invE->getId()]->dueDate->format('Y-m-d')])), true)
    && $bothU(['name' => '%']) === []);
$sortedU = $repoU()->openItems(new OpenItemSearch($todayU, 'open', sort: 'open', descending: true), 0, 500);
check('U5 the sort comes from a fixed map: by open amount descending; an unknown sort or view is refused by the criteria — the former view «all» too (owner 2026-12-08)',
    array_reduce(array_keys($sortedU), fn($ok, $k) => $ok && ($k === 0 || $sortedU[$k - 1]->open->compare($sortedU[$k]->open) >= 0), true)
    && throws(fn() => new OpenItemSearch($todayU, 'open', sort: 'id; DROP'), \InvalidArgumentException::class)
    && throws(fn() => new OpenItemSearch($todayU, 'all'), \InvalidArgumentException::class));
$dU = OpenItemListing::definition('CHF');
$sU = $dU->read(['view' => 'overdue', 'f_name' => ' sihl ', 'f_due' => '09.2026', 'f_open' => 'x', 'sort' => 'bogus', 'page' => '3']);
$qU = OpenItemListing::search($sU, $todayU);
check('U6 the listing is a standard list (listing.md): the view an extra, the columns searched and parsed strictly (an unreadable amount is invalid, not searched), an unknown sort falls back to the due date oldest first; the search carries what the repository needs',
    $sU->extra('view') === 'overdue' && $sU->parsed('f_name') === 'sihl' && $sU->isInvalid('f_open') && $sU->sort === 'due' && !$sU->descending && $sU->page === 3
    && $qU->view === 'overdue' && $qU->name === 'sihl' && $qU->dueFrom === '2026-09-01' && $qU->dueTo === '2026-09-30' && $qU->open === null && $qU->today === $todayU
    && $sU->sortQuery('open') === 'f_name=sihl&f_open=x&f_due=09.2026&view=overdue&sort=open' && $sU->hiddenState() === ['view' => 'overdue']
    && $dU->region() === 'debtor-find-list' && $dU->inputId('f_due') === 'debtor-find-f_due' && count($dU->columns()) === 12 && count($dU->searchKeys()) === 8);
$opHost = function () {
    return new class {
        use \Z77\Module\Debtor\Ui\DebtorControllerTrait { listAction as public; }
        public array $context = [];
        public object $layoutManager;
        public object $help;
        public function __construct()
        {
            $this->help = new \Z77\Core\Services\HelpService();
            $this->layoutManager = new class {
                public array $sections = [];
                public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = $path . '/' . $name; }
            };
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
    };
};
$useRequest([]);
$host = $opHost();
$host->listAction();
$opHtml  = $renderer->partial('Backend/DebtorController/listAction', $host->context);
$barHtml = $renderer->partial('Backend/DebtorController/toolbar', $host->context);
$opListHelp = $renderer->partial('Backend/DebtorController/list.help', []);
$GLOBALS['z77TestFetch'] = true;
$opFetch = $opHost();
$opFetch->listAction();
$GLOBALS['z77TestFetch'] = false;
check('U7b the list\'s help (HELP-003): attached with `toolbar: true` («Hilfe» at the right end of the toolbar, beside the three views); short: the views, OP-Total, the status words, the row\'s ⋮ with «Beleg öffnen» / «Zahlung erfassen …» and the lock (2026-12-08); a FETCH of the region carries none',
    $listHelp($host, 'DebtorController', 'Hilfe: Debitoren')
    && array_filter(['Offen', 'Überfällig', 'Bezahlt', 'OP-Total', '⋮', 'Beleg öffnen', 'Zahlung erfassen …', 'Schloss'], fn($l) => !str_contains($opListHelp, '<strong>' . $l . '</strong>')) === []
    && !str_contains($opListHelp, '<strong>Alle</strong>')
    && array_filter(['offen', 'teilbezahlt', 'überfällig', 'bezahlt'], fn($l) => !str_contains($opListHelp, '<em>' . $l . '</em>')) === []
    && !$opFetch->help->has());
check('U7 the screen: OP-Total and overdue in the header, the kernel\'s head and find form over the listing (sort links, magnifiers, the inputs of the form), a row per open document with its cells as labels of the column search, an open row led by its ⋮ (the document and its payment form are in the menu, U12 — 2026-12-08); the toolbar with the three views',
    str_contains($opHtml, 'OP-Total') && str_contains($opHtml, 'davon überfällig') && substr_count($opHtml, 'data-open-item=') === min(50, count($openU))
    && str_contains($opHtml, 'data-menu-open="/backend/finance/debtor/actions?id=' . $feeDoc->getId() . '"')
    && !str_contains($opHtml, '/backend/finance/invoice/payment?id=')
    && str_contains($opHtml, '>Fakturiert<') && str_contains($opHtml, '>Offen<') && str_contains($opHtml, '>Fällig<') && str_contains($opHtml, '>Kd-Nr.<')
    && ($host->layoutManager->sections['hc2'] ?? []) === ['Backend/DebtorController/toolbar'] && !isset($host->layoutManager->sections['hc1'])
    && !preg_match('/be-list__toggles[^>]*>\s*<span data-field="open-total"/', $opHtml) && strpos($opHtml, 'data-field="open-total"') < strpos($opHtml, 'be-list__section-badge')
    && str_contains($opHtml, 'data-fetch-region="debtor-find-list"') && str_contains($opHtml, '<form id="debtor-find" method="get"') && substr_count($opHtml, 'form="debtor-find"') === 16   // input + «Suchen» per column (listFindPop, 2026-10-16; «Bezahlt am» since 2026-11-19)
    && str_contains($opHtml, 'id="debtor-find-f_nr"') && str_contains($opHtml, 'for="debtor-find-f_open-value"') && str_contains($opHtml, 'popovertarget="debtor-find-f_nr-pop"') && str_contains($opHtml, 'data-sort="asc">Fällig</a>')
    && str_contains($barHtml, '?view=overdue') && str_contains($barHtml, '?view=paid') && !str_contains($barHtml, '?view=all') && !str_contains($barHtml, 'name="q"')
    && preg_match('/>Offen<.*>Überfällig<.*>Bezahlt<\/a>\s*<\/nav>/s', $barHtml) === 1);   // «Bezahlt» the LAST tab (table rule 6)
$useRequest(['view' => 'paid', 'f_nr' => (string) $invE->getNumber()]);
$host = $opHost();
$host->listAction();
$opHtml = $renderer->partial('Backend/DebtorController/listAction', $host->context);
check('U8 a settled document in «Bezahlt»: status «bezahlt», no payment action, led by the lock that opens the document window (its ONE action — no ⋮, table rule 5c), the dunning level shown',
    substr_count($opHtml, 'data-open-item=') === 1 && str_contains($opHtml, 'bezahlt') && !str_contains($opHtml, '/payment?id=') && str_contains($opHtml, 'M2')
    && str_contains($opHtml, 'data-window-open="/backend/finance/invoice/edit?id=' . $invE->getId() . '"') && str_contains($opHtml, '#icon-lock') && !str_contains($opHtml, 'data-menu-open='));
check('U9 the master data moved: «Debitoren» under Aufträge is the open-item list (debtor/list), the debtor profiles are «Debitoren» under Stammdaten › Aufträge (debtor-profile/list), first in the group; the open-item trait writes nothing and carries no master data',
    (function () use ($package): bool {
        $rows = array_column(json_decode(file_get_contents($package . '/data/framework/routing/navigation.d/module-debtor.json'), true), null, 'key');
        return $rows['debitoren']['parent_key'] === 'auftraege' && $rows['debitoren']['controller'] === 'debtor'
            && $rows['debitoren-stamm']['parent_key'] === 'stammdaten-auftraege' && $rows['debitoren-stamm']['controller'] === 'debtor-profile' && $rows['debitoren-stamm']['action'] === 'list'
            && $rows['debitoren-stamm']['sort_key'] < $rows['zahlungskonditionen']['sort_key'];
    })()
    && !preg_match('/->persist\(|->flush\(|DebtorProfileService|PaymentTermsRepository/', file_get_contents($package . '/src/Ui/DebtorControllerTrait.php'))
    && str_contains(file_get_contents($package . '/src/Ui/DebtorProfileLayout.php'), "BASE = '/backend/finance/debtor-profile'")
    && str_contains(file_get_contents($package . '/src/Ui/DebtorProfileControllerTrait.php'), 'return DebtorProfileLayout::BASE;'));

// Owner 2026-11-19: WHEN, how much and through which payment target a document was paid — in «Debitoren» and in «Rechnungen › Verbucht».
$pfSql   = "SELECT a.invoice_id, MAX(p.payment_date) AS d, COUNT(DISTINCT p.id) AS n, SUM(a.amount) AS s, COUNT(DISTINCT p.payment_target_code) AS t FROM payment_allocation a JOIN payment p ON p.id = a.payment_id WHERE a.kind = 'payment' GROUP BY a.invoice_id";
$pfRows  = array_column($db->fetchAllAssociative($pfSql), null, 'invoice_id');
$pfMany  = (int) ($db->fetchOne("SELECT invoice_id FROM ({$pfSql}) x WHERE n > 1 ORDER BY invoice_id LIMIT 1") ?: 0);
$pfAll   = $bothU([]);   // «Offen» + «Bezahlt» = every final payable document (no view «all» since 2026-12-08)
$pfOk    = array_reduce($pfAll, function (bool $ok, $i) use ($pfRows): bool {
    $r = $pfRows[$i->id] ?? null;
    return $ok && ($r === null
        ? $i->payment->paidOn === null && $i->payment->payments === 0 && $i->payment->paid === null && $i->payment->paidOnLabel() === '' && $i->payment->targetLabel() === ''
        : $i->payment->paidOn?->format('Y-m-d') === (string) $r['d'] && $i->payment->payments === (int) $r['n'] && $i->payment->paid?->toDecimal() === Money::fromDecimal((string) $r['s'], 'CHF')->toDecimal() && $i->payment->targets === (int) $r['t']);
}, true);
$pfOne   = array_values(array_filter($pfAll, fn($i) => $i->payment->paidOn !== null))[0] ?? null;
$pfDay   = (string) $pfOne?->payment->paidOn?->format('Y-m-d');
$pfFound = $bothU(['paidFrom' => $pfDay, 'paidTo' => $pfDay]);
$pfDesc  = $repoU()->openItems(new OpenItemSearch($todayU, 'paid', sort: 'paid', descending: true), 0, 500);
$pfDates = array_map(fn($i) => $i->payment->paidOn?->format('Y-m-d') ?? '', $pfDesc);
$pfSortd = $pfDates; rsort($pfSortd);
$pfFacts = $repoU()->paymentFactsOf($idsU($pfAll));
$pfSame  = array_reduce($pfAll, fn(bool $ok, $i) => $ok && (($pfFacts[$i->id] ?? null)?->paidOnLabel() ?? '') === $i->payment->paidOnLabel() && (($pfFacts[$i->id] ?? null)?->targetLabel() ?? '') === $i->payment->targetLabel()
    && (($pfFacts[$i->id] ?? null)?->paid?->toDecimal()) === $i->payment->paid?->toDecimal(), true);
$pfCn    = $db->fetchAssociative("SELECT credit_note_of_id, number FROM invoice WHERE kind = 'credit-note' AND state = 'final' AND number IS NOT NULL ORDER BY id LIMIT 1") ?: [];
$pfQ     = OpenItemListing::search($dU->read(['view' => 'paid', 'f_paid' => '10.2026', 'sort' => 'paid']), $todayU);
$pfL     = new \Z77\Module\Debtor\Repositories\PaymentFacts(new \DateTimeImmutable('2026-10-01'), 2, Money::fromDecimal('600.00', 'CHF'), 'lukb', 2);
check('U10 the open-item rows say WHEN and THROUGH WHICH payment target money came (owner 2026-11-19): the date of the LAST payment, the count, the sum and the targets of the allocations of kind `payment` — for every final payable document equal to the database, none for a document no money came for; «Bezahlt am» is searched as a date range and sorts (never paid = no date, last when the newest leads); `paymentFactsOf()` (the per-page read of «Rechnungen») answers the same and names the final credit notes of an invoice; the labels: «01.10.2026 (2)» for several payments, «lukb +1» for several targets',
    $pfOk && $pfOne !== null && $pfFound !== [] && in_array($pfOne->id, $idsU($pfFound), true) && array_reduce($pfFound, fn($ok, $i) => $ok && $i->payment->paidOn?->format('Y-m-d') === $pfDay, true)
    && $pfDates === $pfSortd && $pfSame && ($pfCn === [] || in_array((int) $pfCn['number'], $repoU()->paymentFactsOf([(int) $pfCn['credit_note_of_id']])[(int) $pfCn['credit_note_of_id']]->creditNotes ?? [], true))
    && $repoU()->paymentFactsOf([]) === [] && $pfQ->paidFrom === '2026-10-01' && $pfQ->paidTo === '2026-10-31' && $pfQ->sort === 'paid'
    && $pfL->paidOnLabel() === '01.10.2026 (2)' && $pfL->targetLabel() === 'lukb +1' && (new \Z77\Module\Debtor\Repositories\PaymentFacts())->paidOnLabel() === ''
    && ($pfMany === 0 || str_ends_with($pfFacts[$pfMany]->paidOnLabel(), ' (' . $pfRows[$pfMany]['n'] . ')')),
    json_encode([$pfOk, $pfDay, count($pfFound), $pfSame, $pfCn, $pfMany, array_slice($pfDates, 0, 5)]));
$useRequest(['view' => $pfOne?->isSettled() ? 'paid' : 'open', 'f_nr' => (string) ($pfOne?->number ?? 0)]);
$host = $opHost();
$host->listAction();
$pfHtml = $renderer->partial('Backend/DebtorController/listAction', $host->context);
$useRequest(['view' => 'final']);
$host = $invoiceHost();
$host->listAction();
$pfFinal = $renderList($host);
$pfStates = $host->context['paymentStates'];
$useRequest(['view' => 'issued']);
$host = $invoiceHost();
$host->listAction();
$pfIssued = $renderList($host);
check('U11 the screens: «Debitoren» carries the columns «Bezahlt am» (a search field, the cell its label) and «Zahlziel»; «Rechnungen › Verbucht» carries «Bezahlt am», «Zahlbetrag», «Zahlziel» — the cell «Bezahlt am» carries the payment STATE of every row (`PaymentStates`: empty = offen, a date = bezahlt, «· Teil» = teilbezahlt, «gutgeschrieben») and an invoice with a final credit note names it behind its name; the other views («Fakturiert») stay as they were — nothing is read for them',
    str_contains($pfHtml, '>Bezahlt am</a>') && str_contains($pfHtml, 'id="debtor-find-f_paid"') && str_contains($pfHtml, '>Zahlziel<')
    && str_contains($pfHtml, 'data-field="paid">' . e((string) $pfOne?->payment->paidOnLabel()) . '</label>') && str_contains($pfHtml, 'data-field="target">' . e((string) $pfOne?->payment->targetLabel()) . '</span>')
    && str_contains($pfFinal, '>Bezahlt am<') && str_contains($pfFinal, '>Zahlbetrag<') && str_contains($pfFinal, '>Zahlziel<') && $pfStates !== []
    && substr_count($pfFinal, 'data-payment-state="') === substr_count($pfFinal, 'data-invoice-id=') && preg_match('/data-payment-state="(open|partial|paid|credited)"/', $pfFinal) === 1
    && (!in_array('open', array_map(fn($s) => $s->status, $pfStates), true) || preg_match('/data-payment-state="open" title="offen"><\/span>/', $pfFinal) === 1)
    && (!in_array('credited', array_map(fn($s) => $s->status, $pfStates), true) || (str_contains($pfFinal, '>gutgeschrieben</span>') && str_contains($pfFinal, 'data-credit-notes>· Gutschrift ')))
    && !str_contains($pfIssued, 'Bezahlt am') && !str_contains($pfIssued, 'data-payment-state'),
    json_encode(array_count_values(array_map(fn($s) => $s->status, $pfStates))));

// Owner 2026-12-08: the list overflowed at 1440px («Zahlung» cut off at the card's edge, «KD-…», «Re-Datu…», «überfällig» cut).
echo "U12. Debitoren: the row action leads the row, the list drops columns early (2026-12-08)\n";
$remU = fn(string $tracks): float => array_sum(array_map('floatval', preg_match_all('/([\d.]+)rem/', $tracks, $mU) ? $mU[1] : []));
[$allTU, $smTU, $xsTU] = $dU->tracks();
$colsU = $dU->columns();
check('U12a the listing: the row action is the FIRST slot («Aktionen», 2.5rem — the ⋮ button fits), no trailing action column (the last column is «Zahlziel»); the widths hold a head\'s label + sort arrow + magnifier (Kd-Nr. 5.5rem, Re-Datum 7.5rem, Bezahlt am 8rem), the status badge with «M2» (9.5rem), eight digits with «Geb.» (7.5rem); the arithmetic of `--drop-wide`: every track ≤ 84rem, without priority 3 ≤ 64rem',
    $colsU[0]->ariaLabel === 'Aktionen' && $colsU[0]->width === '2.5rem' && end($colsU)->label === 'Zahlziel'
    && array_filter($colsU, fn($c) => $c->label === '' && $c !== $colsU[0]) === []
    && $remU($allTU) <= 84 && $remU($smTU) <= 64 && $remU($allTU) === 83.0 && $remU($smTU) === 63.5,
    json_encode([$remU($allTU), $remU($smTU), $remU($xsTU)]));
$useRequest([]);
$host = $opHost();
$host->listAction();
$u12Html = $renderer->partial('Backend/DebtorController/listAction', $host->context);
$u12Open = substr_count($u12Html, 'data-open-item=');
check('U12b the rows: the table drops early (`be-list__table--drop be-list__table--drop-wide`); every open row starts with ONE ⋮ (the trigger contract of MENU-001: `aria-haspopup="menu" aria-expanded="false" data-menu-open="…/actions?id="`), no text button and no payment link in a row any more',
    str_contains($u12Html, 'class="be-list__table be-list__table--drop be-list__table--drop-wide"') && $u12Open > 0
    && preg_match_all('/aria-haspopup="menu" aria-expanded="false" data-menu-open="\/backend\/finance\/debtor\/actions\?id=\d+"/', $u12Html) === $u12Open
    && !preg_match('/be-btn--ghost|be-btn--sm/', $u12Html) && !str_contains($u12Html, '>Zahlung<') && !str_contains($u12Html, '/payment?id='));
$menuHost = function () {
    return new class {
        use \Z77\Module\Debtor\Ui\DebtorControllerTrait { actionsAction as public; }
        public array $context = [];
        public ?string $error = null;
        public object $layoutManager;
        public function __construct()
        {
            $this->layoutManager = new class {
                public array $sections = [];
                public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = $path . '/' . $name; }
            };
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        protected function fetchError(string $text): \Z77\Core\Http\Response\FetchResponse { $this->error = $text; return new \Z77\Core\Http\Response\FetchResponse(); }
    };
};
$useRequest(['id' => (string) $feeDoc->getId()]);
$mOpen = $menuHost();
$mOpen->actionsAction();
$mOpenHtml = $renderer->partial('Backend/DebtorController/actions', $mOpen->context);
$useRequest(['id' => (string) $invE->getId()]);
$mPaid = $menuHost();
$mPaid->actionsAction();
$mPaidHtml = $renderer->partial('Backend/DebtorController/actions', $mPaid->context);
$mCnId = (int) $db->fetchOne("SELECT id FROM invoice WHERE kind = 'credit-note' ORDER BY id LIMIT 1");
$mRefused = array_map(function (int $id) use ($useRequest, $menuHost): ?string {
    $useRequest(['id' => (string) $id]);
    $h = $menuHost();
    $h->actionsAction();
    return $h->error;
}, [999999, $mCnId]);
check('U12c the ⋮ (`actions`, MENU-001): ONLY the menu — role="menu", no dialog header, no action row, no close; an open document: «Beleg öffnen» (its mask) and «Zahlung erfassen …» (its payment form), each a WINDOW with the origin of the list region (a save reloads the list, ADR-047); a settled one read fresh: «Beleg öffnen» only; an unknown id or a credit note: «Beleg nicht gefunden»; appended to `main` (a page request is MODAL-PAGE-001\'s 303)',
    str_contains($mOpenHtml, '<div class="be-menu" role="menu"') && substr_count($mOpenHtml, 'role="menuitem"') === 2
    && !preg_match('/be-modal__header|be-modal__body|modalActions|data-popup-close/', $mOpenHtml)
    && str_contains($mOpenHtml, 'data-window-open="/backend/finance/invoice/edit?id=' . $feeDoc->getId() . '" data-origin="region:debtor-find-list"')
    && str_contains($mOpenHtml, 'data-window-open="/backend/finance/invoice/payment?id=' . $feeDoc->getId() . '" data-origin="region:debtor-find-list"')
    && str_contains($mOpenHtml, 'Beleg öffnen') && str_contains($mOpenHtml, 'Zahlung erfassen …')
    && $mOpen->context['payable'] === true && ($mOpen->layoutManager->sections['main'] ?? []) === ['Backend/DebtorController/actions']
    && $mPaid->context['payable'] === false && substr_count($mPaidHtml, 'role="menuitem"') === 1 && !str_contains($mPaidHtml, '/payment?id=')
    && $mCnId > 0 && $mRefused === ['Beleg nicht gefunden', 'Beleg nicht gefunden'],
    json_encode([$mRefused, $mCnId]));
$u12Scss = (string) file_get_contents(__DIR__ . '/../packages/module-backend/res/scss/components/_list.scss');
$u12Css  = (string) file_get_contents(__DIR__ . '/../packages/module-backend/res/assets/css/base.css');
$u12Help = (string) file_get_contents($package . '/res/view/templates/Backend/DebtorController/list.help.tpl.php');
check('U12d the shared stages of a list of many columns (css-backend.md LIST-DROP-WIDE-001): priority 3 drops below 84rem, priority 2 below 64rem — in the SCSS source AND in the compiled base.css, (0,2,0) so the 40rem stage cannot win back; the help names what gives way',
    str_contains($u12Scss, '@container (max-width: 84rem)') && str_contains($u12Scss, '@container (max-width: 64rem)') && substr_count($u12Scss, '.be-list__table--drop.be-list__table--drop-wide {') === 2
    && str_contains($u12Css, '@container (max-width: 84rem){.be-list__table--drop.be-list__table--drop-wide{') && str_contains($u12Css, '@container (max-width: 64rem){.be-list__table--drop.be-list__table--drop-wide{')
    && str_contains($u12Css, '.be-list__table--drop-wide .be-list__col[data-priority="3"]') && str_contains($u12Css, '.be-list__table--drop-wide .be-list__cell[data-priority="2"]')
    && str_contains($u12Help, '<h4>Schmaler Bildschirm</h4>'));

// list-columns-bauplan stage C1 (owner 2026-12-08): the user chooses his columns («Spalten», table rule 7).
echo "U13. Debitoren: the column chooser «Spalten» — the user's hidden set rendered by the server (C1)\n";
/** A signed-in user whose stored choice for the open items is $hidden (null = no choice) — after $useRequest (a fresh wiring). */
$u13User = function (?array $hidden): void {
    DI::getInstance()->set('CurrentUserService', fn() => new class($hidden) {
        public function __construct(private ?array $hidden) {}
        public function getPreferences(): \Z77\Shared\ValueObjects\UserPreferences
        {
            return new \Z77\Shared\ValueObjects\UserPreferences($this->hidden === null ? [] : ['list_columns' => [OpenItemListing::ID => $this->hidden]]);
        }
    }, true);
};
$u13Render = function (array $get, ?array $hidden) use ($useRequest, $u13User, $opHost, $renderer): array {
    $useRequest($get);
    $u13User($hidden);
    $host = $opHost();
    $host->listAction();
    return [$host->context, $renderer->partial('Backend/DebtorController/listAction', $host->context)];
};
$u13All      = count($itemsU('paid'));   // the tab «Bezahlt» (the former «Alle», owner 2026-12-08)
$u13Customer = count($itemsU('paid', ['customer' => 1000]));
[$u13Ctx, $u13Html] = $u13Render(['view' => 'paid', 'f_customer' => '1000', 'sort' => 'date'], ['f_customer', 'settled', 'f_date', 'f_nr', 'gone']);
$u13Def   = $u13Ctx['definition'];
$u13Rows  = substr_count($u13Html, 'data-open-item=');
$u13Heads = preg_match_all('/class="be-list__col[ "]/', $u13Html);
$u13Cells = preg_match_all('/class="be-list__cell[ "]/', $u13Html);
check('U13a a hidden set (Kd-Nr., bezahlt, Re-Datum; a fixed «Re-Nr.» and an unknown id ignored): the request works with the chosen definition — head and every row carry the same eight cells («Bezahlt» declares no «offen», owner 2026-12-09), the hidden columns have no head, no cell, no search pop-up; «Re-Nr.» and «Name» stay; the early drop stages are off (no `--drop-wide`), the tracks are the chosen ones',
    $u13Def->isChosen() && !$u13Def->shows('f_customer') && !$u13Def->shows('settled') && !$u13Def->shows('f_date') && $u13Def->shows('f_nr') && count($u13Def->columns()) === 8
    && $u13Rows === min(50, $u13All) && $u13Heads === 8 && $u13Cells === $u13Rows * 8 && !str_contains($u13Html, 'data-field="open"')
    && !str_contains($u13Html, 'data-field="customer"') && !str_contains($u13Html, 'data-field="settled"') && !str_contains($u13Html, 'data-field="date"')
    && !str_contains($u13Html, 'id="debtor-find-f_customer"') && !str_contains($u13Html, '>Kd-Nr.</a>') && str_contains($u13Html, 'data-field="number"') && str_contains($u13Html, 'data-field="name"')
    && str_contains($u13Html, 'class="be-list__table be-list__table--drop" style="' . e($u13Def->style()) . '"') && !str_contains($u13Html, '--drop-wide'),
    json_encode([$u13Rows, $u13All, $u13Heads, $u13Cells]));
check('U13b the search and the sort of a hidden column end: `f_customer=1000` no longer narrows the list (every document of «Bezahlt» is there), `sort=date` falls back to the tab\'s default — «Bezahlt am», newest first (owner 2026-12-09); without a choice the same address narrows to the customer\'s documents',
    $u13Ctx['state']->value('f_customer') === '' && !$u13Ctx['state']->isActive() && $u13Ctx['state']->sort === 'paid' && $u13Ctx['state']->descending && $u13Rows === min(50, $u13All)
    && (function () use ($u13Render, $u13Customer): bool {
        [$ctx, $html] = $u13Render(['view' => 'paid', 'f_customer' => '1000'], null);
        return $ctx['state']->parsed('f_customer') === 1000 && substr_count($html, 'data-open-item=') === min(50, $u13Customer) && !$ctx['definition']->isChosen();
    })(),
    json_encode([$u13All, $u13Customer]));
[$u13NoneCtx, $u13None] = $u13Render([], null);
[$u13AllCtx, $u13Every] = $u13Render([], []);
check('U13c the chooser in the header (`partials/listColumns`, before the totals): without a choice «Spalten», the drop stages as before, the muted line, no «Standard wiederherstellen»; with the hidden set in «Bezahlt» «Spalten (7 von 10)» («offen» not offered there — its stored state is kept, Q4), the hidden boxes unticked, «Standard wiederherstellen»; a choice hiding nothing (`[]`) shows all twelve columns WITHOUT `--drop-wide`; «Re-Nr.» and «Name» are ticked and disabled; the form posts to the shared endpoint with the CSRF token and returns to the list in its state',
    str_contains($u13None, 'popovertarget="debtor-find-columns"') && preg_match('/>Spalten <span class="be-caret" aria-hidden="true">/', $u13None) === 1 && str_contains($u13None, 'be-list__columns-note') && !str_contains($u13None, 'name="reset"')
    && str_contains($u13None, 'class="be-list__table be-list__table--drop be-list__table--drop-wide"') && substr_count($u13None, ' checked disabled>') === 2
    && strpos($u13None, 'be-list__columns') < strpos($u13None, 'data-field="open-total"')
    && str_contains($u13None, '<form method="post" action="/backend/system/system/save-list-columns">') && str_contains($u13None, 'name="csrf_token" value="tok-session"')
    && str_contains($u13None, 'name="list" value="debtor-find"') && str_contains($u13None, 'name="return" value="/backend/finance/debtor/list"') && substr_count($u13None, 'name="offered[]"') === 9
    && str_contains($u13Html, '>Spalten (7 von 10) <span') && str_contains($u13Html, 'name="show[]" value="f_customer">') && str_contains($u13Html, 'name="show[]" value="f_due" checked>')
    && !str_contains($u13Html, 'value="f_open"') && substr_count($u13Html, 'name="offered[]"') === 8
    && str_contains($u13Html, 'name="reset" value="1">Standard wiederherstellen</button>') && !str_contains($u13Html, 'be-list__columns-note')
    && str_contains($u13Html, 'name="return" value="/backend/finance/debtor/list?view=paid"')
    && $u13AllCtx['definition']->isChosen() && preg_match_all('/class="be-list__col[ "]/', $u13Every) === 12 && !str_contains($u13Every, '--drop-wide')
    && preg_match('/>Spalten <span class="be-caret" aria-hidden="true">/', $u13Every) === 1 && str_contains($u13Every, 'name="reset"'));

// list-columns-bauplan stage C2 (owner 2026-12-08): the documents and the Faktura-Journal offer «Spalten» too.
echo "U14. Rechnungen and Faktura-Journal: the column chooser «Spalten» (C2)\n";
/** A signed-in user with the stored choices $lists (list id → hidden ids) — after $useRequest (a fresh wiring). */
$u14User = function (array $lists): void {
    DI::getInstance()->set('CurrentUserService', fn() => new class($lists) {
        public function __construct(private array $lists) {}
        public function getPreferences(): \Z77\Shared\ValueObjects\UserPreferences
        {
            return new \Z77\Shared\ValueObjects\UserPreferences($this->lists === [] ? [] : ['list_columns' => $this->lists]);
        }
    }, true);
};
$u14JournalHost = function () {
    return new class {
        use \Z77\Module\Debtor\Ui\InvoiceJournalControllerTrait { listAction as public; }
        public array $context = [];
        public object $layoutManager;
        public object $help;
        public function __construct()
        {
            $this->help = new \Z77\Core\Services\HelpService();
            $this->layoutManager = new class {
                public array $sections = [];
                public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = $path . '/' . $name; }
            };
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        private function journalService(): \Z77\Module\Debtor\Services\JournalPostingService { return new \Z77\Module\Debtor\Services\JournalPostingService($this->em(), 'buchhalter'); }
    };
};
/** Renders the documents (`invoice`) or the journal (`journal`) for $get with the stored choices $lists: [context, html, heads, cells, rows]. */
$u14Render = function (string $screen, array $get, array $lists) use ($useRequest, $u14User, $invoiceHost, $u14JournalHost, $renderer): array {
    $useRequest($get);
    $u14User($lists);
    $host = $screen === 'invoice' ? $invoiceHost() : $u14JournalHost();
    $host->listAction();
    $html = $renderer->partial($screen === 'invoice' ? 'Backend/InvoiceController/listAction' : 'Backend/InvoiceJournalController/listAction', $host->context);
    $rows = $screen === 'invoice' || ($get['view'] ?? '') !== 'posted' ? substr_count($html, 'data-invoice-id=') : substr_count($html, 'data-journal-posting=');
    $list = explode('data-journal-totals', $html)[0];   // the journal's VAT totals under the list are a table of their own
    return [$host->context, $html, preg_match_all('/class="be-list__col[ "]/', $list), preg_match_all('/class="be-list__cell[ "]/', $list), $rows];
};
$u14Invoice = [\Z77\Module\Debtor\Ui\InvoiceListing::ID => ['f_date', 'paid', 'target', 'f_nr', 'gone']];
[$u14Ctx, $u14Html, $u14Heads, $u14Cells, $u14Rows] = $u14Render('invoice', ['view' => 'final', 'f_date' => '2026', 'sort' => 'date'], $u14Invoice);
$u14Def = $u14Ctx['definition'];
check('U14a «Rechnungen», tab «Verbucht», with a hidden set (Datum, Zahlbetrag, Zahlziel; a fixed «Nr.» and an unknown id ignored): head and every row carry the same six cells (state icon · Nr. · Name · Fällig · Betrag · Bezahlt am), the hidden columns have no head, no cell, no search; the search and the sort of the hidden «Datum» end; «Spalten (5 von 8)» before «Zurücksetzen», «Nr.» and «Name» ticked and disabled',
    $u14Def->isChosen() && !$u14Def->shows('f_date') && !$u14Def->shows('paid') && !$u14Def->shows('target') && $u14Def->shows('f_nr') && $u14Def->shows('paid_on') && count($u14Def->columns()) === 6
    && $u14Rows > 0 && $u14Rows === min(50, $u14Ctx['paging']->total) && $u14Heads === 6 && $u14Cells === $u14Rows * 6
    && !str_contains($u14Html, 'data-payment-paid') && !str_contains($u14Html, 'data-payment-target') && str_contains($u14Html, 'data-payment-state=')
    && !str_contains($u14Html, 'id="invoice-find-f_date"') && $u14Ctx['state']->value('f_date') === '' && $u14Ctx['state']->sort === 'number'
    && str_contains($u14Html, '>Spalten (5 von 8) <span') && substr_count($u14Html, ' checked disabled>') === 2 && str_contains($u14Html, 'name="list" value="invoice-find"')
    && strpos($u14Html, 'popovertarget="invoice-find-columns"') < strpos($u14Html, 'be-list__section-badge'),
    json_encode([$u14Rows, $u14Heads, $u14Cells]));
[$u14ICtx, $u14IHtml, $u14IHeads] = $u14Render('invoice', ['view' => 'invoicing'], $u14Invoice);
[, $u14None] = $u14Render('invoice', ['view' => 'final'], []);
check('U14b ONE choice for every tab (Q4): «In Fakturierung» hides the same «Datum» (selection · state · Nr. · Name · Fällig · Betrag = six heads), offers only its own three choosable columns (`offered[]`) — the hidden «Zahlbetrag» / «Zahlziel» of «Verbucht» stay stored by the endpoint (`merge()`); without a choice «Verbucht» shows all nine columns and the plain «Spalten»',
    $u14IHeads === 6 && !$u14ICtx['definition']->shows('f_date') && substr_count($u14IHtml, 'name="offered[]"') === 3 && str_contains($u14IHtml, '>Spalten (4 von 5) <span')
    && preg_match_all('/class="be-list__col[ "]/', $u14None) === 9 && preg_match('/>Spalten <span class="be-caret" aria-hidden="true">/', $u14None) === 1 && !str_contains($u14None, 'name="reset"'));
$u14Journal = [\Z77\Module\Debtor\Ui\InvoiceJournalListing::ID => ['subject', 'stamp', 'issued'], \Z77\Module\Debtor\Ui\InvoiceJournalListing::POSTED_ID => ['f_count', 'f_numbers']];
[$u14JCtx, $u14JHtml, $u14JHeads, $u14JCells, $u14JRows] = $u14Render('journal', [], $u14Journal);
[$u14PCtx, $u14PHtml, $u14PHeads, $u14PCells, $u14PRows] = $u14Render('journal', ['view' => 'posted'], $u14Journal);
[, $u14JNone, $u14JNoneHeads] = $u14Render('journal', [], []);
check('U14c the Faktura-Journal — two tabs, two lists, each its own choice: «Im Journal» without Betreff, ID, Fakturiert has eight heads and eight cells per row, «Nr.», «Kunde» and «Hinweis» fixed (three ticked and disabled — «Neu fakturieren nötig» is never hidden); «Verbuchte Journale» without Dokumente / Nummern four heads and cells, «Verbucht» fixed; without a choice eleven heads',
    $u14JCtx['definition']->id === 'invoice-journal-find' && $u14JHeads === 8 && $u14JCells === $u14JRows * 8 && substr_count($u14JHtml, ' checked disabled>') === 3
    && str_contains($u14JHtml, '>Spalten (7 von 10) <span') && str_contains($u14JHtml, 'name="list" value="invoice-journal-find"')
    && $u14PCtx['definition']->id === 'invoice-journal-posted' && $u14PHeads === 4 && $u14PCells === $u14PRows * 4 && substr_count($u14PHtml, ' checked disabled>') === 1
    && str_contains($u14PHtml, '>Spalten (3 von 5) <span') && str_contains($u14PHtml, 'name="list" value="invoice-journal-posted"')
    && $u14JNoneHeads === 11 && !str_contains($u14JNone, 'name="reset"'),
    json_encode([$u14JHeads, $u14JCells, $u14JRows, $u14PHeads, $u14PCells, $u14PRows, $u14JNoneHeads]));
$u14Help    = (string) file_get_contents($package . '/res/view/templates/Backend/InvoiceController/list.help.tpl.php') . (string) file_get_contents($package . '/res/view/templates/Backend/InvoiceJournalController/list.help.tpl.php');
check('U14d the helps name «Spalten», what stays fixed and that the documents\' choice holds for every tab; the details stay in «Listen bedienen»',
    substr_count($u14Help, '<h4>Spalten</h4>') === 2 && str_contains($u14Help, 'gilt für alle Reiter') && str_contains($u14Help, 'jeder Reiter hat seine eigene Auswahl')
    && substr_count($u14Help, 'Listen bedienen') === 2);

// Owner 2026-12-08 (backend-screen.md §4 table rule 6 — settled items are never mixed with open ones): «Alle» became the LAST tab «Bezahlt».
echo "U15. Debitoren: «Bezahlt» the last tab, open and settled never mixed (2026-12-08)\n";
$u15Open   = $itemsU('open');
$u15Paid   = $itemsU('paid');
$u15States = (new \Z77\Module\Debtor\Services\PaymentStates($wireDi()))->of(array_merge($idsU($u15Open), $idsU($u15Paid)));
check('U15a the views split along `PaymentStates` (DEBTOR-OPEN-001 — no open amount of our own): every row of «Offen» is «offen» / «teilbezahlt», every row of «Bezahlt» «bezahlt» / «gutgeschrieben» / «abgeschrieben»; together they are every final payable document, none in both',
    $u15Paid !== [] && count($u15States) === count($u15Open) + count($u15Paid)
    && array_reduce($u15Open, fn($ok, $i) => $ok && in_array($u15States[$i->id]->status ?? '', ['open', 'partial'], true), true)
    && array_reduce($u15Paid, fn($ok, $i) => $ok && in_array($u15States[$i->id]->status ?? '', ['paid', 'credited', 'written-off'], true), true)
    && array_intersect($idsU($u15Open), $idsU($u15Paid)) === []
    && (int) $db->fetchOne("SELECT COUNT(*) FROM invoice WHERE kind <> 'credit-note' AND state = 'final'") === count($u15Open) + count($u15Paid),
    json_encode(array_count_values(array_map(fn($s) => $s->status, $u15States))));
$u15Tab = function (array $get) use ($useRequest, $u13User, $opHost, $renderer): array {
    $useRequest($get);
    $u13User(null);
    $host = $opHost();
    $host->listAction();
    return [$host->context, $renderer->partial('Backend/DebtorController/listAction', $host->context), $renderer->partial('Backend/DebtorController/toolbar', $host->context)];
};
[, $u15PaidHtml, $u15PaidBar] = $u15Tab(['view' => 'paid']);
[, $u15OverHtml]              = $u15Tab(['view' => 'overdue']);
$u15PaidRows = substr_count($u15PaidHtml, 'data-open-item=');
$u15OverRows = substr_count($u15OverHtml, 'data-open-item=');
check('U15b one kind of row per tab (table rule 5c — the mixed leading cell is gone): every row of «Bezahlt» is led by the lock, none by a ⋮, every status «bezahlt», «gutgeschrieben» or «abgeschrieben» (U16); every row of «Überfällig» by the ⋮, no lock; «Bezahlt» is the active LAST tab',
    $u15PaidRows > 0 && $u15PaidRows === min(50, count($u15Paid)) && substr_count($u15PaidHtml, 'be-list__state--closed') === $u15PaidRows && !str_contains($u15PaidHtml, 'data-menu-open=')
    && preg_match_all('/class="badge badge--(success" data-payment-state="(paid|credited)">(bezahlt|gutgeschrieben)|cancelled" data-payment-state="written-off">abgeschrieben)</', $u15PaidHtml) === $u15PaidRows
    && $u15OverRows === min(50, count($itemsU('overdue'))) && substr_count($u15OverHtml, 'data-menu-open=') === $u15OverRows && !str_contains($u15OverHtml, 'be-list__state--closed')
    && preg_match('/is-active" href="\/backend\/finance\/debtor\/list\?view=paid" aria-current="page">Bezahlt<\/a>\s*<\/nav>/', $u15PaidBar) === 1,
    json_encode([$u15PaidRows, count($u15Paid), $u15OverRows]));
[$u15AllCtx, $u15AllHtml, $u15AllBar] = $u15Tab(['view' => 'all']);
check('U15c an old bookmark or stored return path `?view=all` does not break: it lands on «Offen» (the default — an extra outside its values falls back, `ListDefinition::read()`), the open rows only, the tab «Offen» active; «Alle» is nowhere',
    $u15AllCtx['state']->extra('view') === 'open' && substr_count($u15AllHtml, 'data-open-item=') === min(50, count($u15Open)) && !str_contains($u15AllHtml, 'be-list__state--closed')
    && str_contains($u15AllBar, 'is-active" href="/backend/finance/debtor/list" aria-current="page">Offen</a>') && !str_contains($u15AllBar, '>Alle<')
    && $dU->read(['view' => 'all'])->extra('view') === 'open' && OpenItemSearch::VIEWS === ['open', 'overdue', 'paid']);
[$u15SetCtx, $u15SetHtml] = $u15Tab(['view' => 'paid']);
$u15SetDef   = OpenItemListing::definition('CHF', true);
$u15Offered  = array_values(array_map(fn($c) => (string) $c->id, array_filter($u15SetDef->declared(), fn($c) => $c->isChoosable())));
$u15Dates    = array_map(fn($i) => $i->payment->paidOn?->format('Y-m-d') ?? '', $u15SetCtx['items']);
$u15Sorted   = $u15Dates; rsort($u15Sorted);
check('U15d «Bezahlt» has its own column set and order (owner 2026-12-09): no column «offen» (no head, no cell, no search), sorted by «Bezahlt am» newest first by default; «Offen» / «Überfällig» unchanged (twelve columns, due date oldest first, the cell «offen»); the column choice stays ONE for every tab — «offen» is not offered in «Bezahlt», `merge()` keeps it hidden when «Bezahlt» is saved',
    !in_array('f_open', $u15SetDef->searchKeys(), true) && count($u15SetDef->columns()) === 11 && in_array('paid', $u15SetDef->sorts(), true) && $u15SetDef->descendingFirst('paid')
    && $u15SetCtx['state']->sort === 'paid' && $u15SetCtx['state']->descending && $u15Dates === $u15Sorted && $u15SetCtx['items'] !== []
    && !str_contains($u15SetHtml, 'data-field="open"') && !str_contains($u15SetHtml, 'id="debtor-find-f_open"') && !str_contains($u15SetHtml, '>Offen</a>')
    && count($dU->columns()) === 12 && in_array('f_open', $dU->searchKeys(), true) && $dU->read([])->sort === 'due' && !$dU->read([])->descending
    && ($u15OverRows === 0 || substr_count($u15OverHtml, 'data-field="open"') === $u15OverRows)
    && !in_array('f_open', $u15Offered, true) && count($u15Offered) === 8
    && in_array('f_open', \Z77\Shared\Listing\ColumnChoice::merge(['f_open'], $u15Offered, $u15Offered), true),
    json_encode([$u15Dates, count($u15Offered)]));

// Owner 2026-12-09: a document settled by credit notes alone says «gutgeschrieben» (PaymentState), not «bezahlt».
echo "U16. Debitoren: «gutgeschrieben» and «abgeschrieben» on the open items (2026-12-09)\n";
$u16Rows  = array_merge($u15Open, $u15Paid);
$u16Model = array_filter($u16Rows, fn($i) => !isset($u15States[$i->id]) || $i->paymentState()->status !== $u15States[$i->id]->status
    || $i->paymentState()->open->toDecimal() !== $u15States[$i->id]->open->toDecimal());
check('U16a the row\'s state is the rule of `PaymentState::of()` from the row\'s own figures (gross, final credit notes, the rest of «bezahlt» = allocations, their loss part): for every row of «Offen» and «Bezahlt» it is what `PaymentStates` answers (DEBTOR-OPEN-001 — the same aggregates, one query, no amount of its own)',
    $u16Rows !== [] && $u16Model === []
    && array_reduce($u16Rows, fn($ok, $i) => $ok && $i->credited->add($i->loss)->compare($i->settled) <= 0 && !$i->credited->isNegative() && !$i->loss->isNegative(), true),
    json_encode(array_map(fn($i) => [$i->id, $i->paymentState()->status, $u15States[$i->id]->status ?? null], array_values($u16Model))));
preg_match_all('/data-open-item="(\d+)">.*?data-payment-state="([a-z-]+)">([^<]+)</s', $u15PaidHtml, $u16Seen, PREG_SET_ORDER);
check('U16b «Bezahlt» on the screen: every badge carries the `PaymentStates` state of its document and its label — «bezahlt», «gutgeschrieben» or «abgeschrieben»',
    count($u16Seen) === $u15PaidRows
    && array_reduce($u16Seen, fn($ok, $m) => $ok && ($u15States[(int) $m[1]]->status ?? '') === $m[2] && \Z77\Module\Debtor\Services\PaymentState::LABELS[$m[2]] === $m[3], true),
    json_encode(array_map(fn($m) => [$m[1], $m[2], $m[3]], $u16Seen)));
$u16Item = fn(int $id, string $settled, string $credited, string $loss = '0.00') => new \Z77\Module\Debtor\Repositories\OpenItem(
    $id, InvoiceKind::Invoice, $id, 1000, 'U16 Muster', $todayU, $todayU, Money::fromDecimal('100.00', 'CHF'),
    Money::fromDecimal($settled, 'CHF'), Money::fromDecimal($credited, 'CHF'), Money::fromDecimal($loss, 'CHF'), Money::fromDecimal('100.00', 'CHF')->subtract(Money::fromDecimal($settled, 'CHF')), 0);
$u16Html = $renderer->partial('Backend/DebtorController/listAction', array_merge($u15SetCtx, ['items' => [$u16Item(990001, '100.00', '100.00'), $u16Item(990002, '100.00', '40.00'), $u16Item(990005, '100.00', '0.00', '30.00')]]));
$u16Fig  = \Z77\Module\Debtor\Services\PaymentState::of(Money::fromDecimal('100.00', 'CHF'), Money::fromDecimal('60.00', 'CHF'), Money::fromDecimal('40.00', 'CHF'), Money::fromDecimal('40.00', 'CHF'));
check('U16c the states from the figures: credit notes alone covering the gross → «gutgeschrieben», a credit note plus a payment → «bezahlt», a loss among what settled it → «abgeschrieben» — also beside a payment or a credit note (the precedence of «Erledigt», `DunnedSearch`), part of it → «teilbezahlt» even with a loss, nothing → «offen»; `PaymentState::of()` without the loss figure never says «abgeschrieben»; rendered: «gutgeschrieben» and «bezahlt» green, «abgeschrieben» the slash sign (`badge--cancelled`, U16f), all led by the lock',
    $u16Item(990001, '100.00', '100.00')->paymentState()->status === 'credited' && $u16Item(990002, '100.00', '40.00')->paymentState()->status === 'paid'
    && $u16Item(990005, '100.00', '0.00', '30.00')->paymentState()->status === 'written-off' && $u16Item(990006, '100.00', '100.00', '0.00')->paymentState()->label() === 'gutgeschrieben'
    && $u16Fig->status === 'written-off' && $u16Fig->label() === 'abgeschrieben'
    && \Z77\Module\Debtor\Services\PaymentState::of(Money::fromDecimal('100.00', 'CHF'), Money::fromDecimal('60.00', 'CHF'), Money::fromDecimal('40.00', 'CHF'))->status === 'paid'
    && $u16Item(990007, '50.00', '0.00', '20.00')->paymentState()->status === 'partial'
    && $u16Item(990003, '30.00', '30.00')->paymentState()->status === 'partial' && $u16Item(990004, '0.00', '0.00')->paymentState()->status === 'open'
    && preg_match('/data-open-item="990001">.*?class="badge badge--success" data-payment-state="credited">gutgeschrieben</s', $u16Html) === 1
    && preg_match('/data-open-item="990002">.*?class="badge badge--success" data-payment-state="paid">bezahlt</s', $u16Html) === 1
    && preg_match('/data-open-item="990005">.*?class="badge badge--cancelled" data-payment-state="written-off">abgeschrieben</s', $u16Html) === 1
    && preg_match('/data-open-item="990001">.*?data-open-item="990002">.*?data-open-item="990005"/s', $u16Html) === 1
    && substr_count($u16Html, 'be-list__state--closed') === 3 && !str_contains($u16Html, 'data-menu-open='),
    $u16Html === '' ? 'empty render' : null);
$u16Tpl = (string) file_get_contents($package . '/res/view/templates/Backend/DebtorController/listAction.tpl.php');
check('U16d no read per row: the template asks the row (`paymentState()`), never `PaymentStates` or a repository; the helps name «gutgeschrieben» and «abgeschrieben» beside the other status words (the documents\' «Verbucht» too)',
    str_contains($u16Tpl, '$item->paymentState()') && !str_contains($u16Tpl, 'PaymentStates') && !str_contains($u16Tpl, 'getRepository')
    && str_contains($opListHelp, '<em>gutgeschrieben</em>') && str_contains($opListHelp, '<em>abgeschrieben</em>')
    && str_contains((string) file_get_contents($package . '/res/view/templates/Backend/InvoiceController/list.help.tpl.php'), '«abgeschrieben»'));
// Owner's check on z77.ch 2026-12-09: «gutgeschrieben» read «gutgeschrieber» — the last letter cut (DEBTOR-STATUS-WIDTH-001).
// The row's gap (.6rem) lies INSIDE a subgrid track, and the badge is an inline-flex box (clipped, no ellipsis).
// Measured (Instrument Sans, 600 for the word, 400 for « M9», 16px, sign 1.25em + gap .4rem, + .6rem row gap):
// «gutgeschrieben» 9.76rem alone, 11.47rem with «M9»; «abgeschrieben» 11.02rem with «M9»; «teilbezahlt» 9.0rem with «M9».
$u16StatusW = fn(\Z77\Shared\Listing\ListDefinition $d): float => (float) current(array_filter($d->columns(), fn($c) => $c->id === 'status'))->width;
[$u16AllT, $u16SmT] = $u15SetDef->tracks();
check('U16e the status badge fits its column (DEBTOR-STATUS-WIDTH-001): «Bezahlt» 12rem — «gutgeschrieben» / «abgeschrieben» with their sign AND «M9» (≥ 11.5rem of track); «Offen» / «Überfällig» stay 9.5rem («teilbezahlt M9» 9.0rem, U12a unchanged); the overflow fix holds in «Bezahlt» too (DEBTOR-OP-OVERFLOW-001: every track ≤ 84rem, without priority 3 ≤ 64rem — 78.5 / 59); the rendered «Bezahlt» carries the 12rem track; the badge keeps `white-space: nowrap` (one line, never broken)',
    $u16StatusW($u15SetDef) === 12.0 && $u16StatusW($dU) === 9.5 && $u16StatusW($u15SetDef) >= 11.5 && $u16StatusW($dU) >= 9.0
    && $remU($u16AllT) === 78.5 && $remU($u16SmT) === 59.0 && $remU($u16AllT) <= 84 && $remU($u16SmT) <= 64
    && str_contains($u15SetHtml, '--be-list-cols: 2.5rem 12rem 7.5rem ')
    && preg_match('/\.badge \{[^}]*white-space:\s*nowrap;/', (string) file_get_contents($pkgRoot . '/module-backend/res/scss/components/_badges.scss')) === 1,
    json_encode([$u16StatusW($u15SetDef), $u16StatusW($dU), $remU($u16AllT), $remU($u16SmT)]));
// Owner's check on z77.ch 2026-12-09: the fee 26110007 with a posted loss («Verlust Gebühr …», 3805/1100) read bold with ⓘ in
// «Bezahlt» — the look of «offen». Its state WAS «abgeschrieben» (a fee's loss counts like an invoice's); the look was the
// cause: `badge--muted` has no rule of its own since STATUS-SIGNS-001, it IS the neutral ⓘ sign (DEBTOR-WRITTEN-OFF-001).
$u16Fee = new \Z77\Module\Debtor\Repositories\OpenItem(
    990010, InvoiceKind::Fee, 990010, 1000, 'U16 Gebühr', $todayU, $todayU, Money::fromDecimal('20.00', 'CHF'),
    Money::fromDecimal('20.00', 'CHF'), Money::fromDecimal('0.00', 'CHF'), Money::fromDecimal('20.00', 'CHF'), Money::fromDecimal('0.00', 'CHF'), 1);
$u16FeeHtml = $renderer->partial('Backend/DebtorController/listAction', array_merge($u15SetCtx, ['items' => [$u16Fee]]));
$u16OpenSql = (string) (new \ReflectionClassConstant(\Z77\Module\Debtor\Repositories\InvoiceRepository::class, 'OPEN_ITEM_SQL'))->getValue();
$u16FeeLoss = array_filter($u15Paid, fn($i) => $i->kind === InvoiceKind::Fee && $i->loss->isPositive());
$u16Scss    = (string) file_get_contents($pkgRoot . '/module-backend/res/scss/components/_badges.scss');
$u16Css     = (string) file_get_contents($pkgRoot . '/module-backend/res/assets/css/base.css');
check('U16f a FEE settled by a loss reads «abgeschrieben» with the slash sign (DEBTOR-WRITTEN-OFF-001): its state is `written-off` (the loss sum of the open-item aggregate is per document, whatever its kind — only credit notes are left out), the row a lock, the badge `badge--cancelled` (never `badge--muted` — that is the ⓘ of «offen»), «Geb.» and «M1» beside; every fee with a loss in «Bezahlt» of this run the same; the sign is the lab\'s `--be-sign-cancelled` in SCSS and base.css; module-order\'s list and window map `written-off` to it too',
    $u16Fee->paymentState()->status === 'written-off' && $u16Fee->isSettled()
    && preg_match('/data-open-item="990010">.*?be-list__state--closed.*?class="badge badge--cancelled" data-payment-state="written-off">abgeschrieben<\/span>\s*<small class="be-list__cell--muted" title="Höchste Mahnstufe">M1<\/small>.*?Geb\./s', $u16FeeHtml) === 1
    && !str_contains($u16FeeHtml, 'badge--muted') && !str_contains($u16FeeHtml, 'data-menu-open=')
    && str_contains($u16OpenSql, 'SUM(CASE WHEN kind = ? THEN amount ELSE 0 END) AS loss FROM payment_allocation GROUP BY invoice_id) pa ON pa.invoice_id = i.id')
    && str_ends_with($u16OpenSql, ' WHERE i.kind <> ? AND i.state = ?')
    && array_reduce($u16FeeLoss, fn($ok, $i) => $ok && $i->paymentState()->status === 'written-off', true)
    && str_contains($u16Scss, '.badge--cancelled::before { @include signs.mask(var(--be-sign-cancelled)); }')
    && str_contains($u16Css, '.badge--cancelled::before{background:var(--be-text);-webkit-mask-image:var(--be-sign-cancelled)')
    && str_contains((string) file_get_contents($pkgRoot . '/module-order/res/view/templates/Backend/OrderController/_row.tpl.php'), "PaymentState::WRITTEN_OFF => 'badge--cancelled'")
    && str_contains((string) file_get_contents($pkgRoot . '/module-order/res/view/templates/Backend/OrderController/edit.tpl.php'), "'written-off' => 'badge--cancelled'"),
    $u16FeeHtml === '' ? 'empty render' : json_encode(['fees with a loss in this run' => count($u16FeeLoss)]));

echo "P3C. Source guards for part 3\n";
$p3Templates = glob($package . '/res/view/templates/Backend/InvoiceController/*.tpl.php');
check('P3C48 the document screens ship no JavaScript and no inline handler (Rule 7) — twenty templates since the helps of the payment form and the result list (help audit 2026-11-14; eighteen since «Rechnung löschen …», `confirmDelete`, ADR-054 step 6); no module-financial class in debtor but the adapter (the journal is linked by URL)',
    count($p3Templates) === 20 && array_reduce($p3Templates, fn($ok, $f) => $ok && $noScript(file_get_contents($f)), true)
    && !str_contains(file_get_contents($package . '/src/Ui/InvoiceControllerTrait.php'), 'Module\\Financial'));
check('P3C49 the module brings no PDF library of its own (owner 2026-10-06: ONE writer, vendored in the kernel behind the facade): no composer requirement, no \\FPDF / PdfWriter use in its sources or templates — the facade only',
    !preg_match('/tcpdf|fpdf|dompdf|mpdf|swiss-qr-bill/i', (string) file_get_contents($package . '/composer.json'))
    && array_reduce(array_merge(glob($package . '/src/*/*.php'), glob($package . '/res/view/templates/pdf/*.tpl.php')), fn($ok, $f) => $ok && !preg_match('/\\\\FPDF\\b|PdfWriter|new FPDF/', file_get_contents($f)), true)
    && str_contains(file_get_contents($package . '/src/Pdf/InvoicePdf.php'), 'PdfDocument::create('));
check('P3C50 the shared pickers exist once: module-vat\'s taxCodeSelect + TaxCodeRepository::selectable() (the journal forms read the same list), module-mandator\'s accountDatalist (the mandator screen uses it too)',
    is_file($pkgRoot . '/module-vat/res/view/templates/partials/taxCodeSelect.tpl.php') && method_exists(\Z77\Module\Vat\Repositories\TaxCodeRepository::class, 'selectable')
    && str_contains(file_get_contents($pkgRoot . '/module-financial/src/Ui/ManualEntryForm.php'), '->selectable(')
    && str_contains(file_get_contents($pkgRoot . '/module-mandator/res/view/templates/Backend/MandatorController/edit.tpl.php'), "partials/accountDatalist"));

echo "P3C. Review 2026-09-30: the legacy QR-IBAN row, the amount search, QrBill's refusals, the double submit, the journal window by ref\n";
// A payment target written BEFORE the second IBAN field: a QR-IBAN in `iban`, no `qr_iban` key at all.
$targetsFile = $base . '/data/framework/debtor/payment_targets.json';
$rows        = json_decode(file_get_contents($targetsFile), true);
$legacyIban  = $withIid('30700');
$rows[]      = ['id' => max(array_column($rows, 'id')) + 1, 'code' => 'legacy', 'label' => 'Altes QR-Konto', 'iban' => $legacyIban, 'account_number' => '1020', 'active' => true];
file_put_contents($targetsFile, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$emL    = $wireDi();
$legacy = $emL->getRepository(PaymentTarget::class)->findByCode('legacy');
$legInv = $service($emL)->invoice($withTarget('legacy', '2026-08-01'));
check('P3C51 a LEGACY row (QR-IBAN in `iban`, no `qr_iban` key) is read as a QR-IBAN target: the document snapshots QRR with it, not NON (a draft: the bill pending, nothing wrong with it)',
    $legacy->getQrIban() === $legacyIban && $legacy->getIban() === '' && $invoiceRow($legInv->getId())['pay_reference_type'] === 'QRR'
    && $invoiceRow($legInv->getId())['pay_account'] === $legacyIban && QrBill::of($readInvoice($legInv->getId()))->isPending() && QrBill::of($readInvoice($legInv->getId()))->problems() === []);
(new DebtorMasterData($emL))->saveTarget($legacy);
$savedRow = array_values(array_filter(json_decode(file_get_contents($targetsFile), true), fn($r) => $r['code'] === 'legacy'))[0];
check('P3C52 … and it re-saves without a hand edit, now in the new shape (qr_iban set, iban empty); a FORM post (both keys) with a QR-IBAN in the IBAN field is still refused',
    $savedRow['qr_iban'] === $legacyIban && $savedRow['iban'] === ''
    && str_contains((string) $tv(fn() => (new DebtorMasterData($wireDi()))->saveTarget(new PaymentTarget(['code' => 'swap3', 'label' => 'x', 'iban' => $withIid('30800'), 'qr_iban' => '', 'account_number' => '1020'])))?->getFieldError('iban'), 'QR-IBAN'));

$huge = \Z77\Module\Debtor\Ui\InvoiceListing::definition('CHF', true)->read(['f_amount' => '99999999999999999999', 'f_name' => str_repeat('x', 200)]);
check('P3C53 the amount search refuses a number Money cannot hold (invalid, no 500); the name search is bounded to the 80 characters kept',
    $huge->isInvalid('f_amount') && \Z77\Module\Debtor\Ui\InvoiceListing::search($huge)->amount === null && mb_strlen((string) \Z77\Module\Debtor\Ui\InvoiceListing::search($huge)->name) === 80 && mb_strlen($huge->value('f_name')) === 80);

/** The document with a HAND-BUILT payment part — reflection, never persisted: QrBill's refusals one by one. */
$withPayment = function (Invoice $document, array $values): Invoice {
    $payment = clone $document->getPayment();
    foreach ($values as $property => $value) {
        (new \ReflectionProperty(PaymentSnapshot::class, $property))->setValue($payment, $value);
    }
    (new \ReflectionProperty(Invoice::class, 'payment'))->setValue($document, $payment);
    return $document;
};
$problemsOf = fn(array $values, ?int $id = null) => implode(' ', QrBill::of($withPayment($readInvoice($id ?? $qrInv->getId()), $values))->problems());
check('P3C54 QrBill refuses what the specification forbids: QRR with a plain IBAN; a QR-IBAN with NON; an invalid IBAN; a QRR with a wrong check digit; a message over 140',
    str_contains($problemsOf(['account' => 'CH9300762011623852957']), 'verlangt eine QR-IBAN')
    && str_contains($problemsOf(['referenceType' => 'NON', 'reference' => '']), 'nie ohne Referenz')
    && str_contains($problemsOf(['account' => 'CH9300762011623852975']), 'keine gültige')
    && str_contains($problemsOf(['reference' => substr($qrRow['pay_reference'], 0, 26) . ((int) substr($qrRow['pay_reference'], -1) + 1) % 10]), 'QR-Referenz ist ungültig')
    && str_contains($problemsOf(['message' => str_repeat('m', 141)]), 'Mitteilung'));
$maxBill = QrBill::of($withPayment($readInvoice($qrInv->getId()), [
    'message' => str_repeat('m', 140), 'creditorName' => str_repeat('N', 70), 'creditorStreet' => str_repeat('S', 70), 'creditorHouseNo' => str_repeat('1', 16),
    'creditorZip' => str_repeat('2', 16), 'creditorCity' => str_repeat('C', 35),
]));
check('P3C55 the 997 limit is a guard: a bill with every field at its maximum stays printable and under 997 (the per-field limits keep it there)',
    $maxBill->isPrintable() && mb_strlen($maxBill->payload()) <= QrBill::MAX_PAYLOAD && $specErrors($maxBill->payload()) === []);
check('P3C56 a FINAL document without a payment part is told the way out — a credit note and a new invoice; a DRAFT without one is told to choose a target in the draft and save (wording 2026-10-13: no «neu fakturieren» anywhere)',
    str_contains($problemsOf(['referenceType' => '', 'reference' => '', 'account' => '', 'targetCode' => '']), 'Gutschrift und neue Rechnung')
    && str_contains($plainProblems = implode(' ', QrBill::of($readInvoice($plainInv->getId()))->problems()), 'Zahlungsziel wählen und speichern')
    && !str_contains($plainProblems, 'neu fakturier'));

$journalBefore = $journalCount();
$useRequest([], ['doc' => [$pairA, $pairB2]]);   // the batch of P3C41 submitted a second time
$host = $invoiceHost();
$host->finalizeAction();
check('P3C57 the selection of P3C41 submitted again AFTER its journal was posted (P3C41d): no longer what «Fakturieren» left (the posting moved the version) — the refusal page, nothing written, «Bereits fakturiert» names both',
    $journalCount() === $journalBefore && $host->messageService->flashes === [] && $host->redirectedTo === null && $host->bytes === []
    && $host->layoutManager->sections['main'] === ['Backend/InvoiceController/bookingRefused'] && in_array('Rechnung ' . $numA, $host->context['already'], true) && in_array('Rechnung ' . $numB, $host->context['already'], true));

$journalHost = function () {
    return new class {
        use \Z77\Module\Financial\Ui\JournalControllerTrait { detailAction as public; }
        public array $context = [];
        public object $layoutManager;
        public object $messageService;
        public ?string $redirectedTo = null;
        public function __construct()
        {
            $this->layoutManager = new class { public array $sections = []; public function removeSection(string $s): void { unset($this->sections[$s]); } public function addPartials(string $n, string $p, string $ns, string $s = 'main'): void { $this->sections[$s][] = $p . '/' . $n; } };
            $this->messageService = new class { public array $flashes = []; public function pushFlashAfterRedirect(string $t, string $m): void { $this->flashes[] = [$t, $m]; } };
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
    };
};
$financialDetail = function (array $get) use ($useRequest, $journalHost, $pkgRoot): array {
    $GLOBALS['z77TestFetch'] = true;
    $useRequest($get);
    $host = $journalHost();
    $host->detailAction();
    $GLOBALS['z77TestFetch'] = false;
    $html = $host->redirectedTo !== null ? '' : (function (string $z77TplPath, array $z77TplContext) { extract($z77TplContext, EXTR_SKIP); ob_start(); require $z77TplPath; return ob_get_clean(); })
        ->call($host, $pkgRoot . '/module-financial/res/view/templates/Backend/JournalController/detail.tpl.php', $host->context);
    preg_match('/data-window="[^"]*" data-window-entity="[^"]*"/', $html, $m);
    return [$host, $m[0] ?? ''];
};
[$byRef, $refIdentity] = $financialDetail(['ref' => $ledgerRef]);
[$byId, $idIdentity]   = $financialDetail(['id' => (string) $byRef->context['entry']->getId()]);
[$bad]                 = $financialDetail(['ref' => '2026/0']);
check('P3C58 the journal window opened by ?ref= has the SAME identity as one opened by id (mask journal-entry-detail, entity journal-entry:<id>); a malformed ref is «not found»',
    $refIdentity !== '' && $refIdentity === $idIdentity && str_contains($refIdentity, 'journal-entry:' . $byRef->context['entry']->getId())
    && $byRef->context['window'] === true && $bad->redirectedTo === '/backend/finance/journal/list');

// ── U. one document series, YYMMnnnn (owner 2026-10-10) ────────────────

echo "U. Document numbers: one series across kinds, gapless per month, the 10000th refused\n";
$docRange  = fn(string $date) => (int) $rangeOf(DocumentNumber::range(day($date)));
$decBefore = $docRange('2026-12-01');
$uInv = $service($wireDi())->invoice($oneLine($mid, '2026-12-03', '1.000', '100.00'));
$service($wireDi())->finalize([$at($uInv->getId())]);
$uCn  = $service($wireDi())->invoice(InvoiceDraft::creditNote($uInv->getId(), $mid, day('2026-12-04'), 'CHF', [LineDraft::lumpSum('Gutschrift', chf('10.00'), 'UN', '3400')]));
$uFee = $service($wireDi())->invoice(InvoiceDraft::fee($mid, day('2026-12-05'), 'CHF', chf('20.00'), 'Gebühr', $feeAccount, 'qr', 'dunning', 'u:test'));
$service($wireDi())->finalize([$at($uCn->getId()), $at($uFee->getId())]);
[$uInv, $uCn, $uFee] = [$readInvoice($uInv->getId()), $readInvoice($uCn->getId()), $readInvoice($uFee->getId())];
check('U1 invoice, credit note and fee of one month share ONE gapless series, numbered when BOOKED: n, n+1, n+2 in document.2612, the former ranges untouched',
    [$uInv->getNumber(), $uCn->getNumber(), $uFee->getNumber()] === [26120000 + $decBefore + 1, 26120000 + $decBefore + 2, 26120000 + $decBefore + 3]
    && $docRange('2026-12-31') === $decBefore + 3 && (string) $rangeOf('credit-note') === '0');
check('U2 the number is unique across kinds: a payable lookup finds the fee by its number, the credit note\'s number names no payable document',
    $wireDi()->getRepository(Invoice::class)->findPayableByNumber($uFee->getNumber())?->getId() === $uFee->getId()
    && $wireDi()->getRepository(Invoice::class)->findPayableByNumber($uCn->getNumber()) === null
    && $wireDi()->getRepository(Invoice::class)->findOneBy(['number' => $uCn->getNumber()])?->getId() === $uCn->getId());
// The month at its last number — set in SQL, the way only a harness may touch number_range.
$db->executeStatement("INSERT INTO number_range (name, last_number) VALUES ('document.2611', 9999) ON DUPLICATE KEY UPDATE last_number = 9999");
$documentsBefore = $count('invoice');
$novDraft = $service($wireDi())->invoice($oneLine($mid, '2026-11-20', '1.000', '10.00'));   // a draft draws nothing — it is issued
$journalU = $journalCount();
$full = caught(fn() => $service($wireDi())->finalize([$at($novDraft->getId())]), InvoiceRefusedException::class);
check('U3 the 10000th document of a month is REFUSED at its booking print (number-range-full, German message naming the month; the English OverflowException behind it), never 2612…: the range stays at 9999, the draft stays an unnumbered draft, nothing posted, the unit of work closed',
    $full?->reason === InvoiceRefusedException::NUMBER_RANGE_FULL && str_contains($full->getMessage(), '11.2026') && str_contains($full->getMessage(), '9999')
    && $full->getPrevious() instanceof \OverflowException && str_contains($full->getPrevious()->getMessage(), 'document.2611')
    && (string) $rangeOf('document.2611') === '9999' && $count('invoice') === $documentsBefore + 1 && $stateOf($novDraft->getId()) === 'invoicing' && $invoiceRow($novDraft->getId())['number'] === null
    && $journalCount() === $journalU && !$wireDi()->getTransaction(Invoice::class)->isOpen());
check('U4 … the next month is unaffected: a document dated December, booked, continues document.2612',
    (function () use ($service, $wireDi, $oneLine, $mid, $at, $readInvoice): ?int {
        $d = $service($wireDi())->invoice($oneLine($mid, '2026-12-06', '1.000', '10.00'));
        $service($wireDi())->finalize([$at($d->getId())]);
        return $readInvoice($d->getId())->getNumber();
    })() === 26120000 + $decBefore + 4);

// ── V. a contact without a profile in the invoice editor (owner 2026-10-10, DEBTOR-CONTACT-001) ──

echo "V. no document for a contact without a profile — the debtor is created first (owner 2026-10-19); «+ Kontakt» through module-contact's ContactForm\n";
$emV      = $wireDi();
$vForm    = (new ContactForm(addressRequired: true))->fromPost([
    'kind' => 'organisation', 'company' => 'Neu Debitor AG', 'language' => 'de', 'type_code' => 'main',
    'address_name' => 'Neu Debitor AG', 'address_street' => 'Weg', 'address_house_no' => '1', 'address_zip' => '6000', 'address_city' => 'Luzern', 'address_country' => 'CH',
]);
$vEmpty   = (new ContactForm(addressRequired: true))->fromPost(['kind' => 'organisation', 'company' => 'Ohne Adresse AG', 'language' => 'de', 'type_code' => 'main', 'address_country' => 'CH']);
$vSaved   = $vForm->save(new ContactService($emV));
check('V1 ContactForm (address REQUIRED): an empty address block is refused with the address field errors, nothing saved; a full one saves contact + link through ContactService',
    !$vEmpty->save(new ContactService($wireDi())) && $vEmpty->addressValidator?->hasFieldError('street') === true && $vEmpty->contact->getId() === null
    && $vSaved && $vForm->contact->getId() !== null && count($vForm->contact->getAddresses()) === 1);
$vId       = (int) $vForm->contact->getId();
$vCustomer = (int) $rangeOf('customer');
$vProfiles = $count('debtor_profile');
$vDraft    = fn(?string $terms) => InvoiceDraft::invoice($vId, day('2026-12-07'), day('2026-12-07'), 'CHF', [LineDraft::lumpSum('Stunden', chf('10.00'), 'UN', '3400')], paymentTermsCode: $terms);
$vRefused  = caught(fn() => $service($wireDi())->invoice($vDraft('net-30')), InvoiceRefusedException::class);
check('V2 a NEW document for a contact without a profile is refused by the SERVICE (no-debtor-profile, «… ist noch kein Debitor — zuerst als Debitor anlegen.» — DebtorProfileService::notDebtor); invoice() can no longer open a profile (one parameter, no openProfile); nothing drawn, no profile',
    $vRefused?->reason === InvoiceRefusedException::NO_DEBTOR_PROFILE && $vRefused->getMessage() === '«Neu Debitor AG» ist noch kein Debitor. Zuerst als Debitor anlegen.'
    && (new \ReflectionMethod(InvoicingService::class, 'invoice'))->getNumberOfParameters() === 1
    && (int) $rangeOf('customer') === $vCustomer && $count('debtor_profile') === $vProfiles);
// The one remaining fallback (plan D9): the booking-print PREVIEW of an old order composes a contact
// without a profile against the unsaved one with the DEFAULT terms. No ACTIVE default marked (the
// marker taken off net-30, then net-30 marked but deactivated): refused with what to choose.
$vMark = function (bool $default, bool $active) use ($wireDi): void {
    $em  = $wireDi();
    $net = $em->getRepository(PaymentTerms::class)->findByCode('net-30');
    $net->setDefault($default);
    (new DebtorMasterData($em))->setTermsActive($net, $active);   // a pure state change writes the whole row, marker included
};
$vNoDefault = fn() => ($e = caught(fn() => $service($wireDi())->preview($vDraft(null), openProfile: true), InvoiceRefusedException::class))?->reason === InvoiceRefusedException::NO_DEBTOR_PROFILE
    && str_contains($e->getMessage(), 'Zahlungskonditionen wählen');
$vMark(false, true);
$vUnmarked = $vNoDefault();
$vMark(true, false);
$vInactive = $vNoDefault();
$vMark(true, true);
check('V2b preview(openProfile) — the old order\'s booking-print preview — with no default marked, or the marked one inactive: «wie beim Debitor» for a contact without a profile is REFUSED with what to choose (nothing invented); nothing drawn, no profile',
    $vUnmarked && $vInactive && (int) $rangeOf('customer') === $vCustomer && $count('debtor_profile') === $vProfiles
    && $wireDi()->getRepository(PaymentTerms::class)->defaultForNewDebtor()?->getCode() === 'net-30');
check('V3 a refused preview (unknown tax code) for the contact opens no profile and draws no customer number',
    $refusal(fn() => $service($wireDi())->preview(InvoiceDraft::invoice($vId, day('2026-12-07'), day('2026-12-07'), 'CHF', [LineDraft::lumpSum('X', chf('10.00'), 'NOPE', '3400')], paymentTermsCode: 'net-30'), openProfile: true)) !== null
    && (int) $rangeOf('customer') === $vCustomer && $count('debtor_profile') === $vProfiles);
// The integration rule (owner 2026-10-19): an importer / a shop creates the debtor FIRST through
// DebtorProfileService::open() — the one creation path — and then the document.
$vEmOpen  = $wireDi();
$vProfile = (new DebtorProfileService($vEmOpen))->open($vEmOpen->getRepository(Contact::class)->find($vId), (string) $vEmOpen->getRepository(PaymentTerms::class)->defaultForNewDebtor()?->getCode());
$vInvoice = $service($wireDi())->invoice($vDraft(null));
check('V4 the importer\'s path: open() makes the contact a debtor (the next customer number, the DEFAULT terms net-30, active), THEN invoice() — «wie beim Debitor» resolves to the profile; the draft unnumbered in `invoicing`',
    $vProfile->getCustomerNumber() === $vCustomer + 1 && (int) $rangeOf('customer') === $vCustomer + 1
    && $vProfile->getPaymentTermsCode() === 'net-30' && $vInvoice->getPaymentTermsCode() === 'net-30' && $vProfile->isActive() && $count('debtor_profile') === $vProfiles + 1
    && $stateOf($vInvoice->getId()) === 'invoicing' && $invoiceRow($vInvoice->getId())['number'] === null);
$vAgain = $service($wireDi())->invoice($vDraft(null));
check('V5 the next draft for the same contact is an ordinary one: no second profile, no further number',
    $vAgain->getPaymentTermsCode() === 'net-30' && (int) $rangeOf('customer') === $vCustomer + 1 && $count('debtor_profile') === $vProfiles + 1);
// The preview fallback: terms the draft NAMES apply to that document; the unsaved profile has the default — nothing written.
$vForm2 = (new ContactForm(addressRequired: true))->fromPost([
    'kind' => 'organisation', 'company' => 'Skonto Erstkunde AG', 'language' => 'de', 'type_code' => 'main',
    'address_name' => 'Skonto Erstkunde AG', 'address_street' => 'Weg', 'address_house_no' => '2', 'address_zip' => '6000', 'address_city' => 'Luzern', 'address_country' => 'CH',
]);
$vForm2->save(new ContactService($wireDi()));
$vId2      = (int) $vForm2->contact->getId();
$vNamed    = $service($wireDi())->preview(InvoiceDraft::invoice($vId2, day('2026-12-07'), day('2026-12-07'), 'CHF', [LineDraft::lumpSum('Stunden', chf('10.00'), 'UN', '3400')], paymentTermsCode: 'disc-2-10'), openProfile: true);
check('V5b preview(openProfile) of a draft that NAMES other terms (disc-2-10): the preview carries them; no profile written, no customer number drawn',
    $vNamed->getPaymentTermsCode() === 'disc-2-10' && $vNamed->getId() === null
    && $wireDi()->getRepository(DebtorProfile::class)->findByContact($vId2) === null && (int) $rangeOf('customer') === $vCustomer + 1);
$vSource = file_get_contents((new \ReflectionClass(InvoicingService::class))->getFileName());
$vInvoiceFn = substr($vSource, strpos($vSource, 'public function invoice(InvoiceDraft'), 1600);
check('V6 the source: invoice() opens no profile (no save, no profileToOpen); the preview is the ONE user of profileToOpen(); the refusal sentence is DebtorProfileService::notDebtor()',
    !str_contains($vInvoiceFn, '->save(') && !str_contains($vInvoiceFn, 'profileToOpen(') && str_contains($vInvoiceFn, 'lockForContact(')
    && substr_count($vSource, '$this->profileToOpen(') === 1 && str_contains($vSource, 'DebtorProfileService::notDebtor($contact)'));
$vTrait = file_get_contents($package . '/src/Ui/InvoiceControllerTrait.php');
$vTpl   = $package . '/res/view/templates/Backend/InvoiceController';
$vPickTrait = file_get_contents($package . '/src/Ui/CustomerPickerTrait.php');
$vPickTpl   = $package . '/res/view/templates/Backend/CustomerPicker';
check('V7 the editor\'s customer is debtor\'s CustomerPicker (owner 2026-10-15): the field with «Kunde wählen …» (a window, the search in the database — contacts without a profile choosable), no select of every contact; since 2026-10-18 (owner: no document for a contact without a debtor profile) the save never opens a profile — openProfile is gone from the editor, a contact without one is refused by the SERVICE (since 2026-10-19 the only re-check — no double message; CustomerPicker::debtorRefusal is gone), the picker asks «Debitor anlegen»',
    str_contains($vTrait, "'customerField' =>") && str_contains($vTrait, 'use CustomerPickerTrait;') && str_contains($vTrait, '->invoice($draft);') && substr_count($vTrait, 'openProfile: true') === 0
    && !str_contains($vTrait, 'debtorRefusal(') && !method_exists(\Z77\Module\Debtor\Ui\CustomerPicker::class, 'debtorRefusal') && str_contains($vTrait, 'return $this->customerDebtorPage($contact')
    && str_contains($vPickTrait, 'protected function customerDebtorAction(') && str_contains(file_get_contents($vPickTpl . '/debtor.tpl.php'), 'name="price_mode"')
    && str_contains(file_get_contents($vPickTpl . '/debtor.tpl.php'), 'name="terms"')
    && str_contains(file_get_contents($vTpl . '/form.tpl.php'), 'raw($customerField)') && !is_file($vTpl . '/_debtorSelect.tpl.php')
    && str_contains(file_get_contents($vPickTpl . '/_field.tpl.php'), 'data-window-open=') && str_contains(file_get_contents($vPickTpl . '/pick.tpl.php'), "partials/listPicker'")
    && str_contains($vPickTrait, 'searchCustomers(') && str_contains($vPickTrait, 'CustomerPicker::isChoosable('));
// The picker itself (owner 2026-12-19, listing.md «The picker»): a click into the list searches, only the icon takes.
$vPick = function (array $get, ?array $post = null) use ($useRequest, $invoiceHost, $renderMain): array {
    $GLOBALS['z77TestFetch'] = $post === null;
    $useRequest($get, $post);
    $host = $invoiceHost();
    $host->customerPickAction();
    $GLOBALS['z77TestFetch'] = false;

    return [$host, $post === null ? $renderMain($host) : ''];
};
$vNames = static fn(object $host): array => array_map(static fn(array $row): string => $row['contact']->displayName(), $host->context['picker']->rows);
[$vHost, $vHtml] = $vPick(['f_city' => 'Luzern', '_origin' => 'window:3']);
$vInputs = array_map(static fn(string $key): string => $vHost->context['definition']->inputId($key), ['f_name', 'f_city', 'f_number', 'f_email']);
$vRows   = count($vHost->context['picker']->rows);
check('V7a the picker: ONE trigger per row — the leading icon «Übernehmen», a submit of the choice form with the contact\'s id, named for a screen reader; EVERY data cell, the name included, is the search label of its column; no magnifier in a head; the choice form carries the origin and the token',
    in_array('Neu Debitor AG', $vNames($vHost), true) && in_array('Skonto Erstkunde AG', $vNames($vHost), true)
    && str_contains($vHtml, '<button type="submit" form="customer-pick-find-choose" name="contact" value="' . $vId . '" class="be-icon-btn" title="Übernehmen" aria-label="«Neu Debitor AG» übernehmen">')
    && substr_count($vHtml, 'form="customer-pick-find-choose"') === $vRows && substr_count($vHtml, 'name="contact"') === $vRows
    && array_filter($vInputs, static fn(string $id): bool => preg_match_all('#<label class="be-list__cell[^"]*" for="' . preg_quote($id, '#') . '"#', $vHtml) !== $vRows) === []
    && str_contains($vHtml, 'for="' . $vInputs[0] . '">Neu Debitor AG</label>')
    && !str_contains($vHtml, 'find--shown') && !str_contains($vHtml, 'be-pick__item')
    && str_contains($vHtml, '<input type="hidden" name="_origin" value="window:3">') && str_contains($vHtml, 'name="csrf_token" value="tok-session"'));
$vRepo   = $wireDi()->getRepository(DebtorProfile::class);
$vSorted = static fn(string $sort, string $dir): array => array_map(static fn(array $row): int => (int) $row['contact']->getId(),
    $vRepo->searchCustomers(\Z77\Module\Debtor\Ui\CustomerPicker::search(\Z77\Module\Debtor\Ui\CustomerPicker::definition()->read(['sort' => $sort, 'dir' => $dir])), 0, 500));
$vAll    = $vSorted('name', 'asc');
$vPlaces = static fn(array $ids): array => array_values(array_intersect(array_map(static fn(int $id): string => (string) (array_column(
    $db->fetchAllAssociative("SELECT a.city FROM contact_address l JOIN address a ON a.id = l.address_id WHERE l.contact_id = ? ORDER BY FIELD(l.type_code, 'main', 'invoice') DESC, l.id LIMIT 1", [$id]), 'city')[0] ?? ''), $ids), ['Genève', 'Lugano', 'Luzern', 'Zürich', '']));
$vRuns   = static fn(array $values): array => array_values(array_filter($values, static fn(int $i): bool => $i === 0 || $values[$i] !== $values[$i - 1], ARRAY_FILTER_USE_KEY));
$vTownsUp = $vRuns($vPlaces($vSorted('city', 'asc')));
$vTownsDown = $vRuns($vPlaces($vSorted('city', 'desc')));
$vMails  = static fn(array $ids): array => array_map(static fn(int $id): string => strtolower((string) $db->fetchOne('SELECT email FROM contact WHERE id = ?', [$id])), $ids);
$vFilled = static fn(array $values): array => array_values(array_filter($values, static fn(string $v): bool => $v !== ''));
$vMailUp = $vMails($vSorted('email', 'asc'));
$vMailDown = $vMails($vSorted('email', 'desc'));
// The database's collation orders punctuation its own way — the first letters and the reversal say enough.
$vInitials = array_map(static fn(string $v): string => $v[0], $vFilled($vMailUp));
$vInOrder  = $vInitials;
sort($vInOrder, SORT_STRING);
check('V7b every column sorts in the database (Ort and E-Mail since 2026-12-19): the same customers in every order, each once (one row per contact, however many addresses), the towns and addresses in order both ways, the empty ones LAST either way; the count is the rows',
    count($vAll) > 3 && count(array_unique($vAll)) === count($vAll) && $vRepo->countCustomers(new \Z77\Module\Debtor\Repositories\CustomerSearch()) === count($vAll)
    && array_filter(['city', 'email', 'number'], static function (string $sort) use ($vSorted, $vAll): bool { foreach (['asc', 'desc'] as $dir) { if (array_diff($vAll, $vSorted($sort, $dir)) !== [] || count($vSorted($sort, $dir)) !== count($vAll)) { return true; } } return false; }) === []
    && array_values(array_diff($vTownsUp, [''])) === ['Genève', 'Lugano', 'Luzern', 'Zürich'] && array_values(array_diff($vTownsDown, [''])) === ['Zürich', 'Luzern', 'Lugano', 'Genève']
    && !in_array('', array_slice($vTownsUp, 0, -1), true) && !in_array('', array_slice($vTownsDown, 0, -1), true)
    && $vInitials === $vInOrder && $vRuns($vFilled($vMailDown)) === array_reverse($vRuns($vFilled($vMailUp)))
    && array_slice($vMailUp, 0, count($vInitials)) === $vFilled($vMailUp) && array_slice($vMailDown, 0, count($vInitials)) === $vFilled($vMailDown), json_encode([$vTownsUp, $vTownsDown, $vMailUp], JSON_UNESCAPED_UNICODE));
[$vP1] = $vPick(['sort' => 'city']);
[$vP2, $vP2Html] = $vPick(['sort' => 'city', 'page' => '2', '_origin' => 'window:3']);
$vPageIds = static fn(object $host): array => array_map(static fn(array $row): int => (int) $row['contact']->getId(), $host->context['picker']->rows);
check('V7c the pages are the cuts of that order, the count is the whole; a pager link stays inside the window (`data-fetch-region-link`) with its state; two column searches narrow together',
    $vPageIds($vP1) === array_slice($vSorted('city', 'asc'), 0, 25) && $vP1->context['picker']->paging->total === count($vAll)
    && (count($vAll) <= 25 || ($vPageIds($vP2) === array_slice($vSorted('city', 'asc'), 25, 25) && preg_match('#<a data-fetch-region-link [^>]*href="[^"]*/customer-pick\?_origin=window%3A3[^"]*&amp;sort=city(&amp;page=\d+)?"#', $vP2Html) === 1))
    && $vNames($vPick(['f_city' => 'Luzern', 'f_name' => 'skonto'])[0]) === ['Skonto Erstkunde AG']);
[$vGone] = $vPick([], ['contact' => '999999']);
[$vTake] = $vPick([], ['contact' => (string) $vId]);
$db->executeStatement('UPDATE contact SET active = 0 WHERE id = ?', [$vId]);
[$vOff]  = $vPick([], ['contact' => (string) $vId]);
$db->executeStatement('UPDATE contact SET active = 1 WHERE id = ?', [$vId]);
check('V7d the posted id is judged again: an unknown one and one switched off since the list was shown are refused («bitte neu suchen»), nobody is taken; a choosable one goes back to the editor with `contact=<id>`',
    ($vGone->messageService->flashes[0][0] ?? '') === 'error' && !str_contains((string) $vGone->redirectedTo, 'contact=')
    && str_contains($vOff->messageService->flashes[0][1] ?? '', 'Bitte neu suchen') && !str_contains((string) $vOff->redirectedTo, 'contact=')
    && $vTake->messageService->flashes === [] && str_ends_with((string) $vTake->redirectedTo, 'contact=' . $vId));
// The debtor MASTER DATA as a standard list (owner 2026-12-19) — the same search as the picker, every contact.
$vLst     = \Z77\Module\Debtor\Ui\DebtorProfileListing::class;
$vTermRows = fn(): array => $wireDi()->getRepository(PaymentTerms::class)->allInOrder();
$vMaster  = function (array $get, bool $fetch = false, ?array $json = null) use ($useRequest, $renderer): array {
    $GLOBALS['z77TestFetch'] = $fetch;
    $GLOBALS['z77TestJson']  = $json ?? [];
    $useRequest($get, $json);
    $host = new class {
        use DebtorProfileControllerTrait { listAction as public; toggleActiveAction as public; }
        public array $context = [];
        public object $layoutManager;
        public object $messageService;
        public object $help;
        public function __construct()
        {
            $this->help          = new \Z77\Core\Services\HelpService();
            $this->layoutManager = new class {
                public array $sections = [];
                public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = $path . '/' . $name; }
            };
            $this->messageService = new class { public function pushFlash(string $type, string $message): void {} };
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
        protected function fetchError(string $message): \Z77\Core\Http\Response\FetchResponse { return (new \Z77\Core\Http\Response\FetchResponse())->setStatus('error'); }
    };
    if ($json !== null) {
        $answer = $host->toggleActiveAction();
        $html   = (string) ((fn() => $this->commands)->call($answer)[0]['html'] ?? '');
    } else {
        $host->listAction();
        $html = $renderer->partial('Backend/DebtorProfileController/listAction', $host->context);
    }
    $GLOBALS['z77TestFetch'] = false;

    return [$host, $html];
};
$vMasterIds = function (array $query) use ($wireDi, $vLst, $vTermRows): array {
    $terms  = $vTermRows();
    $search = $vLst::search($vLst::definition()->read($query), $terms);
    $repo   = $wireDi()->getRepository(DebtorProfile::class);
    $ids    = array_map(static fn(array $row): int => (int) $row['contact']->getId(), $repo->searchCustomers($search, 0, 1000));

    return $repo->countCustomers($search) === count($ids) ? $ids : ['count differs'];
};
$vSet = static function (array $ids): array { sort($ids); return $ids; };
$db->executeStatement('UPDATE contact SET active = 0 WHERE id = ?', [$vId2]);   // a contact without a profile, switched off …
$db->executeStatement('UPDATE debtor_profile SET active = 0, dunning_block = 1 WHERE contact_id = ?', [$vId]);   // … and a debtor switched off, with a dunning block
$vEvery   = $vMasterIds(['debtor' => 'all']);
$vOn      = $vMasterIds(['active' => 'active', 'debtor' => 'all']);
$vOffIds  = $vMasterIds(['active' => 'inactive', 'debtor' => 'all']);
$vWith    = $vMasterIds(['debtor' => 'with']);
$vWithout = $vMasterIds(['debtor' => 'without']);
check('V7e the debtor master data opens with the debtors only, switched-off ones included (owner 2026-12-20); «Alle» = every contact, with or without a debtor, active or not, in the order the old list had; «Aktive» is exactly what the customer picker offers, «Inaktive» exactly the rest (the debtor OR the contact switched off); «nur Debitoren» and «ohne Debitor» split the list; an unknown filter value falls back to the debtors',
    count($vEvery) === $count('contact') && $vEvery === array_map(static fn($c): int => (int) $c->getId(), $wireDi()->getRepository(\Z77\Module\Contact\Entities\Contact::class)->search('', 1000))
    && $vSet($vOn) === $vSet($vSorted('name', 'asc')) && $vSet([...$vOn, ...$vOffIds]) === $vSet($vEvery) && in_array($vId, $vOffIds, true) && in_array($vId2, $vOffIds, true)
    && count($vWith) === $count('debtor_profile') && $vSet([...$vWith, ...$vWithout]) === $vSet($vEvery) && in_array($vId, $vWith, true) && in_array($vId2, $vWithout, true)
    && $vMasterIds([]) === $vWith && $vMasterIds(['active' => 'x', 'debtor' => 'x']) === $vWith, [count($vEvery), count($vOn), count($vOffIds), count($vWith), count($vWithout)]);
$vLabels = [];
foreach ($vTermRows() as $row) { $vLabels[$row->getCode()] = $row->getLabel(); }
$vTermsOf = static fn(array $ids): array => array_map(static fn(int $id): ?string => $db->fetchOne('SELECT payment_terms_code FROM debtor_profile WHERE contact_id = ?', [$id]) ?: null, $ids);
$vRunsOf  = static fn(array $ids): array => $vRuns(array_map(static fn(?string $code): string => $code === null ? '' : ($vLabels[$code] ?? $code), $vTermsOf($ids)));
$vTermsUp = $vRunsOf($vMasterIds(['sort' => 'terms', 'debtor' => 'all']));
$vTermsDown = $vRunsOf($vMasterIds(['sort' => 'terms', 'dir' => 'desc', 'debtor' => 'all']));
$vLabelOrder = array_values(array_filter($vTermsUp, static fn(string $l): bool => $l !== ''));
$vExpected   = $vLabelOrder;
natcasesort($vExpected);
$vOneLabel = $vLabels[$vTermsOf([$vId])[0]];
check('V7f the columns the picker does not have: «Zahlungskonditionen» searches the LABEL the cell shows (any part, no debtor for a text no label holds) and sorts by it, contacts without a debtor last either way; «Mahnsperre» sorts the blocked debtors first; the other searches narrow together with the filters',
    $vSet($vMasterIds(['f_terms' => mb_strtoupper(mb_substr($vOneLabel, 1))])) === $vSet(array_values(array_filter($vWith, static fn(int $id): bool => str_contains(mb_strtolower($vLabels[$vTermsOf([$id])[0]] ?? ''), mb_strtolower(mb_substr($vOneLabel, 1))))))
    && $vMasterIds(['f_terms' => 'gibt es nicht']) === [] && $vLabelOrder === array_values($vExpected) && end($vTermsUp) === '' && end($vTermsDown) === ''
    && array_values(array_filter($vTermsDown, static fn(string $l): bool => $l !== '')) === array_reverse($vLabelOrder)
    && array_slice($vMasterIds(['sort' => 'dunning']), 0, (int) $db->fetchOne('SELECT COUNT(*) FROM debtor_profile WHERE dunning_block = 1')) === array_values(array_filter($vEvery, static fn(int $id): bool => (int) $db->fetchOne('SELECT dunning_block FROM debtor_profile WHERE contact_id = ?', [$id]) === 1))
    && $vMasterIds(['f_name' => 'skonto', 'f_city' => 'Luzern', 'debtor' => 'all']) === [$vId2] && $vMasterIds(['f_name' => 'skonto', 'f_city' => 'Luzern']) === [] && $vMasterIds(['f_name' => 'skonto', 'active' => 'active', 'debtor' => 'all']) === []
    && $vMasterIds(['f_number' => (string) $db->fetchOne('SELECT customer_number FROM debtor_profile WHERE contact_id = ?', [$vId])]) === [$vId], [$vTermsUp, $vTermsDown]);
[$vPage, $vPageHtml] = $vMaster([]);
[$vPart, $vPartHtml] = $vMaster(['f_name' => 'Neu Debitor', 'active' => 'inactive'], fetch: true);
[$vNone, $vNoneHtml] = $vMaster(['f_name' => 'Skonto Erstkunde', 'debtor' => 'all']);
$vDef = $vLst::definition();
check('V7g the screen: a standard list in its own fetch region below the account settings, 50 per page, the two filters in the toolbar, the action cell empty; a fetch of the region renders the list alone; the switch and the pencil lead a debtor\'s row, a contact without a debtor has both cells EMPTY; every searching column\'s cell opens its search; a row has as many cells as the head',
    count($vPage->context['rows']) === min($vLst::LIMIT, count($vWith)) && $vPage->context['paging']->total === count($vWith)
    && str_contains($vPageHtml, '<h2 class="be-list__section-title">Debitoren</h2>') && str_contains($vNoneHtml, '<h2 class="be-list__section-title">Kontakte</h2>')
    && $vPage->layoutManager->sections === ['hc2' => ['Backend/DebtorProfileController/toolbar']] && $vPart->layoutManager->sections === []
    && strpos($vPageHtml, 'Konteneinstellungen') < strpos($vPageHtml, 'data-fetch-region="debtor-profile-find-list"') && !str_contains($vPartHtml, 'Konteneinstellungen')
    && substr_count($vPartHtml, 'data-entity="debtorContact:') === 1 && str_contains($vPartHtml, 'data-active-filter="inactive"')
    && preg_match('#/toggle-active\?id=\d+"(?! checked)>.*?data-fetch-get="/backend/finance/debtor-profile/edit\?id=\d+"#s', $vPartHtml) === 1 && str_contains($vPartHtml, '>gesperrt</span>') && str_contains($vPartHtml, '>inaktiv</span>')
    && substr_count($vNoneHtml, 'data-entity="debtorContact:') === 1 && !str_contains($vNoneHtml, 'data-fetch-toggle') && !str_contains($vNoneHtml, 'data-fetch-get') && substr_count($vNoneHtml, '<span class="be-list__cell"></span>') === 2
    && str_contains($vNoneHtml, '>kein Debitor</label>') && str_contains($vNoneHtml, '>Kontakt inaktiv</span>')
    && array_filter($vDef->searchKeys(), static fn(string $key): bool => substr_count($vPartHtml, '<label class="be-list__cell') < 5 || preg_match('#<label class="be-list__cell[^"]*" for="' . preg_quote($vDef->inputId($key), '#') . '"#', $vPartHtml) !== 1) === []
    && array_map(static fn(string $html): int => preg_match_all('#class="be-list__cell[ "](?!--muted)#', substr($html, (int) strpos($html, 'data-entity="debtorContact:'))), [$vPartHtml, $vNoneHtml]) === [count($vDef->columns()), count($vDef->columns())]);
[, $vRowHtml] = $vMaster(['id' => (string) $db->fetchOne('SELECT id FROM debtor_profile WHERE contact_id = ?', [$vId])], json: ['value' => true]);
check('V7h the switch answers with the SAME row the list renders (the column choice applied in both), town included — nothing of the row is lost in place; the row stays in the list whatever its filter says',
    $vRowHtml !== '' && str_contains($vMaster(['f_name' => 'Neu Debitor'])[1], trim($vRowHtml)) && str_contains($vRowHtml, ' checked>') && !str_contains($vRowHtml, '>inaktiv</span>'));
$db->executeStatement('UPDATE contact SET active = 1 WHERE id = ?', [$vId2]);
$db->executeStatement('UPDATE debtor_profile SET active = 1, dunning_block = 0 WHERE contact_id = ?', [$vId]);
check('V8 a new contact is captured in the picker window («+ Neuer Kontakt» → new-contact; since 2026-10-19 no «+ Kontakt» in the editor, the order window\'s head) built from module-contact\'s partials and ContactForm (no contact rule in debtor); its save answers replace-html on #invoice-contact scoped to the origin + close-modal',
    !str_contains(file_get_contents($vTpl . '/form.tpl.php'), '/new-contact') && str_contains($vPickTrait, "'newContactUrl' => \$this->customerPickBase() . '/new-contact'")
    && str_contains(file_get_contents($vTpl . '/newContact.tpl.php'), "Backend/ContactController/_contactFields")
    && str_contains(file_get_contents($vTpl . '/newContact.tpl.php'), "Backend/ContactController/_addressFields")
    && str_contains(file_get_contents($vTpl . '/newContact.tpl.php'), 'name="_origin"')
    && str_contains($vTrait, 'new ContactForm(addressRequired: true)')
    && str_contains($vTrait, 'customerDebtorPage($contact, WindowOrigin::of($request)')   // «Debitor anlegen» first (owner 2026-10-18)
    && preg_match("/'replace-html', \[\s*'target' => '#invoice-contact'.*?'origin' => \\\$origin.*?->addCommand\('close-modal'\)/s", $vPickTrait) === 1);
$vProfileTrait = file_get_contents($package . '/src/Ui/DebtorProfileControllerTrait.php');
$vTermsTpl     = $package . '/res/view/templates/Backend/PaymentTermsController';
$vRoleSource = file_get_contents($package . '/src/Roles/DebtorContactRole.php');
check('V9 the default is read in ONE place (PaymentTermsRepository::defaultForNewDebtor) by its users: the service opening a profile, the editor preselecting it for `?contact=` of a contact without a profile, the contact editor\'s role «Debitor» giving it (2026-10-12 — «+ Debitor» is gone); the terms screen sets it (checkbox `default`) and shows «Standard»',
    str_contains($vSource, '->defaultForNewDebtor()') && str_contains($vTrait, 'invoiceNewDebtorTerms($contact)') && str_contains($vTrait, '->defaultForNewDebtor()')
    && !str_contains($vProfileTrait, 'new DebtorProfile()') && !str_contains($vProfileTrait, '->defaultForNewDebtor()')
    && str_contains($vRoleSource, '->defaultForNewDebtor()') && substr_count($vRoleSource, 'new DebtorProfile()') === 0 && str_contains($vRoleSource, '->open($contact')
    && str_contains(file_get_contents($vTermsTpl . '/edit.tpl.php'), 'name="default"') && str_contains(file_get_contents($vTermsTpl . '/_row.tpl.php'), '>Standard</span>'));

// The invoice editor converts typed prices at once when «Preise» changes (owner 2026-10-19) — the
// order window's behaviour, core.js «price mode»; the server converts when the posted prices are
// still in the other mode (Rule 7). ONE rule: module-vat's VatCalculator::convertPrice().
$vRates   = \Z77\Module\Vat\Services\VatRates::from($wireDi());
$vPost    = fn(string $mode, ?string $shown, array $rows, string $service = '2026-12-07') => (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF'))->fromPost(
    ['contact' => (string) $vId, 'invoice_date' => '2026-12-07', 'service_from' => $service, 'price_mode' => $mode, 'rows' => $rows] + ($shown !== null ? ['prices_mode' => $shown] : []));
$vRow     = fn(string $price, string $code = 'UN', string $type = 'lump-sum') => ['type' => $type, 'text' => 'X', 'quantity' => $type === 'service' ? '1' : '', 'price' => $price, 'tax_code' => $code, 'account' => '3400'];
$vPrices  = fn(?InvoiceDraft $d) => $d === null ? null : array_map(static fn(LineDraft $l) => $l->unitPrice?->toDecimal(), $d->lines);
$vNetGross = $vPost('gross', 'net', [$vRow('20.00'), $vRow('0.05'), $vRow('100.00', 'UR', 'service'), $vRow('-20.00')]);
$vGrossNet = $vPost('net', 'gross', [$vRow('21.62'), $vRow('102.60', 'UR')]);
$vSame     = $vPost('gross', 'gross', [$vRow('20.00')]);
$vNoShown  = $vPost('gross', null, [$vRow('20.00')]);
$vOldRate  = $vPost('gross', 'net', [$vRow('20.00')], '2020-06-30');
check('V10 InvoiceForm: posted prices still NET under «brutto» (prices_mode net — no script) are converted with each row\'s rate on the service date, cents half away from zero: 20.00 → 21.62 (UN 8.1 %), 0.05 → 0.05, 100.00 → 102.60 (UR 2.6 %), -20.00 → -21.62; gross → net back; the same mode, or no prices_mode posted, keeps the price; a service date in 2020 takes that year\'s rate (UN 7.7 % → 21.54)',
    $vPrices($vNetGross->toDraft($vRates)) === ['21.62', '0.05', '102.60', '-21.62'] && $vPrices($vGrossNet->toDraft($vRates)) === ['20.00', '100.00']
    && $vPrices($vSame->toDraft($vRates)) === ['20.00'] && $vPrices($vNoShown->toDraft($vRates)) === ['20.00'] && $vNoShown->header('prices_mode') === 'gross'
    && $vPrices($vOldRate->toDraft($vRates)) === ['21.54']
    && $vNetGross->header('prices_mode') === 'net');   // echoed on a re-render: the rows are still in the posted mode
$vBadShown = $vPost('gross', 'brutto', [$vRow('20.00')]);
$vNoRate   = $vPost('gross', 'net', [$vRow('20.00', 'NOPE')]);
check('V11 a prices_mode that names no mode is refused on `price_mode`; a row whose code has no rate cannot be converted → refused on its price; toDraft() without VatRates while a conversion is due is a programming error (LogicException); the editor passes VatRates',
    $vBadShown->toDraft($vRates) === null && str_contains($vBadShown->error('price_mode'), 'Preismodus')
    && $vNoRate->toDraft($vRates) === null && str_contains($vNoRate->rowError(0, 'price'), 'umrechnen')
    && throws(fn() => $vPost('gross', 'net', [$vRow('20.00')])->toDraft(), \LogicException::class)
    && substr_count($vTrait, '$form->toDraft(VatRates::from($this->em()))') === 3);
$vFormTpl = file_get_contents($vTpl . '/form.tpl.php');
$vTaxTpl  = file_get_contents(dirname($package) . '/module-vat/res/view/templates/partials/taxCodeSelect.tpl.php');
check('V12 the editor wires core.js «price mode» like the order window: the positions block is the scope, «Preise» its select, the hidden `prices_mode` its shown mode, each row (`data-row`) its price and its MWST select with the rate per option (`data-rate` from VatRates::shownRates, module-vat\'s taxCodeSelect `rates`); «dated rates» follows the service date (else the invoice date) and keeps the CODE labels',
    str_contains($vFormTpl, '<div class="be-form__block" data-sum data-price-mode>') && str_contains($vFormTpl, 'name="price_mode" data-sum-mode data-price-mode-select')
    && str_contains($vFormTpl, 'name="prices_mode" value="<?= e($form->header(\'prices_mode\')) ?>" data-price-mode-shown')
    && str_contains($vFormTpl, '<div class="be-list__item" data-row>') && str_contains($vFormTpl, 'data-price-mode-price')
    && str_contains($vFormTpl, "'data-price-mode-rate' => true, 'data-sum-rate' => true, 'data-rate-schedule-ref' => 'invoice-vat', 'data-rate-keep-label' => true")
    && str_contains($vFormTpl, 'data-rate-schedule="invoice-vat" data-rate-date="service_from invoice_date"')
    && str_contains($vTaxTpl, "' data-rate=\"' . e(\$rates[\$code->getCode()]) . '\"'")
    && str_contains($vTrait, "->shownRates(\$taxCodes, \$this->invoiceRateDate(\$form))") && str_contains($vTrait, '->schedule($taxCodes)')
    && $vRates->shownRates([$wireDi()->getRepository(\Z77\Module\Vat\Entities\TaxCode::class)->findByCode('UN')], day('2026-12-07')) === ['UN' => '8.1']
    && ($vRates->schedule([$wireDi()->getRepository(\Z77\Module\Vat\Entities\TaxCode::class)->findByCode('UN')])['UN'][0][0] ?? '') < '2024-01-01');
$vOrderTpl   = file_get_contents(dirname($package) . '/module-order/res/view/templates/Backend/OrderController/edit.tpl.php');
$vOrderTrait = file_get_contents(dirname($package) . '/module-order/src/Ui/OrderControllerTrait.php');
check('V14 the editor takes the order window\'s HEAD (owner 2026-10-19): cards on the ground (`be-form--blocks`, three head blocks, the positions block with «Preise» in its head), core.js «dirty forms» (`data-dirty`, `_dirty_base` echoed, `data-dirty-submit`), a quiet cancel; the head parts are debtor\'s SHARED partials (`CustomerPicker/_customerTitle`, `_terms`, `_debtorEdit`, `_fixed`) rendered by CustomerPickerTrait for both hosts and replaced by the shared choice answer — the order\'s own copies are gone; the terms option names no «neu als Debitor» any more; the card «Rechnung» shows invoiceAddressOf() read-only',
    str_contains($vFormTpl, 'class="be-form--blocks" id="<?= e($formId) ?>"') && substr_count($vFormTpl, '<div class="be-form__block">') === 3
    // A new invoice starts compared too (owner 2026-12-08): untouched, it closes without the question.
    && str_contains($vFormTpl, 'id="<?= e($formId) ?>" autocomplete="off" data-dirty="clean"') && !str_contains($vFormTpl, "? 'dirty'") && str_contains($vFormTpl, 'name="_dirty_base"')
    && str_contains($vFormTpl, "'data-dirty-submit' => ''") && str_contains($vFormTpl, "'cancelKind'  => 'quiet'")
    && str_contains($vFormTpl, 'raw($customerTitle)') && str_contains($vFormTpl, 'raw($termsSelect)') && str_contains($vFormTpl, 'raw($debtorEdit)') && str_contains($vFormTpl, 'raw($billAddress)')
    && str_contains($vFormTpl, "Backend/CustomerPicker/_fixed") && str_contains($vOrderTpl, "Backend/CustomerPicker/_fixed")
    && str_contains($vTrait, "'dirtyBase'") && str_contains($vTrait, "'windowWidth' => '78rem'") && str_contains($vTrait, '->invoiceAddressOf($contact)')
    && str_contains($vPickTrait, "'Backend/CustomerPicker/_customerTitle'") && str_contains($vPickTrait, "'Backend/CustomerPicker/_terms'") && str_contains($vPickTrait, "'Backend/CustomerPicker/_debtorEdit'")
    && str_contains($vPickTrait, "'target' => '#' . \$prefix . '-customer-title'") && str_contains($vPickTrait, 'protected function customerTermsAction(')
    && str_contains($vTrait, "return 'invoice';") && str_contains($vOrderTrait, "return 'order';")
    && str_contains($vOrderTrait, '$this->customerTermsHtml(') && !str_contains($vOrderTrait, 'function orderTermsSelect(') && !str_contains($vOrderTrait, 'function orderCustomerTitle(')
    && !is_file(dirname($package) . '/module-order/res/view/templates/Backend/OrderController/_terms.tpl.php')
    && !is_file(dirname($package) . '/module-order/res/view/templates/Backend/OrderController/_customerTitle.tpl.php')
    && !str_contains($vPickTrait, "'neu als Debitor: '") && !str_contains($vFormTpl, 'neu als Debitor') && !str_contains($vOrderTrait, "'neu als Debitor: '"));
// DEBTOR-DIRTY-ACTIONS-001 (owner 2026-12-11, the order window's ORDER-DIRTY-ACTIONS-001): «Fakturieren …» left the
// window with the typed changes unsaved — lost, and the stored draft finalized. Every action on the SAVED document
// waits while the form is dirty; the form id is keyed per document, so two invoice windows do not lock each other.
$v14bCore = (string) file_get_contents(dirname($package) . '/kernel/shared/res/assets/js/core.js');
check('V14b the invoice window\'s actions on the SAVED document wait while the form holds unsaved changes (DEBTOR-DIRTY-ACTIONS-001, backend-screen.md §4 — core.js `data-dirty-locks` on the form `invoice-form-<key>`, each with its «Erst speichern …» title): a draft «Vorschau», «Entwurf löschen …», «Fakturieren …»; a journal document «PDF», «… löschen …», «Per E-Mail …»; a final document (never dirty) carries no lock; the key is the document id, `credit-<of>` for a new credit note, `new` for a new invoice — no fixed `invoice-form` left',
    str_contains($vFormTpl, "\$key        = \$isEdit ? (string) (int) \$document->getId() : (\$isCredit ? 'credit-' . (int) \$form->creditNoteOf->getId() : 'new');")
    && str_contains($vFormTpl, "\$formId     = 'invoice-form-' . \$key;") && !str_contains($vFormTpl, 'id="invoice-form"')
    && str_contains($vFormTpl, "\$waits     = static fn(string \$why): string => \$editable ? ' data-dirty-locks=\"' . e(\$formId) . '\" data-dirty-locks-title=\"' . e(\$why) . '\"' : '';")
    && str_contains($vFormTpl, ". \$waits('Erst speichern. Fakturiert wird der gespeicherte Stand') . '>Fakturieren …</a>'")
    && str_contains($vFormTpl, ". \$waits('Erst speichern. Die Vorschau zeigt den gespeicherten Stand') . '>Vorschau</a>'")
    && str_contains($vFormTpl, ". \$waits('Erst speichern. Das PDF zeigt den gespeicherten Stand') . '>PDF</a>'")
    && str_contains($vFormTpl, "\$waits('Erst speichern. Gesendet wird der gespeicherte Stand')")
    && str_contains($vFormTpl, "\$dropWait  = \$waits('Erst speichern oder schliessen. Die Frage ersetzt das Fenster, die Änderungen gingen verloren');")
    && substr_count($vFormTpl, ', $dropWait);') === 2 && substr_count($vFormTpl, '$waits(\'') === 5
    && str_contains($vFormTpl, 'title="Als PDF öffnen (neuer Tab)">PDF</a>')
    && str_contains($v14bCore, "var ctl = e.target && e.target.closest ? e.target.closest('[data-dirty-locks]') : null;")
    && str_contains($v14bCore, "document.querySelectorAll('[data-dirty-locks=\"' + CSS.escape(form.id) + '\"]')"));
$vOrderSrc = file_get_contents(dirname($package) . '/module-order/src/Services/OrderService.php');
$vFormSrc  = file_get_contents($package . '/src/Ui/InvoiceForm.php');
check('V13 ONE conversion rule: VatCalculator::convertPrice() (20.00 net → 21.62 gross at 810, back → 20.00; the same mode unchanged; a float rate refused) — used by OrderService and InvoiceForm, neither multiplies by the rate itself',
    \Z77\Module\Vat\Calculation\VatCalculator::convertPrice(chf('20.00'), 810, \Z77\Module\Vat\Calculation\PriceMode::Net, \Z77\Module\Vat\Calculation\PriceMode::Gross)->toDecimal() === '21.62'
    && \Z77\Module\Vat\Calculation\VatCalculator::convertPrice(chf('21.62'), 810, \Z77\Module\Vat\Calculation\PriceMode::Gross, \Z77\Module\Vat\Calculation\PriceMode::Net)->toDecimal() === '20.00'
    && \Z77\Module\Vat\Calculation\VatCalculator::convertPrice(chf('20.00'), 810, \Z77\Module\Vat\Calculation\PriceMode::Net, \Z77\Module\Vat\Calculation\PriceMode::Net)->toDecimal() === '20.00'
    && throws(fn() => \Z77\Module\Vat\Calculation\VatCalculator::convertPrice(chf('1.00'), 8.1, \Z77\Module\Vat\Calculation\PriceMode::Net, \Z77\Module\Vat\Calculation\PriceMode::Gross), \TypeError::class)
    && str_contains($vOrderSrc, 'VatCalculator::convertPrice(') && !str_contains($vOrderSrc, 'multiplyByRatio(10000')
    && str_contains($vFormSrc, 'VatCalculator::convertPrice(') && !str_contains($vFormSrc, 'multiplyByRatio('));

echo "W. «Debitor» as a role of the contact (owner 2026-10-12): module-contact's registry, on = profile with the default terms, off = DELETE while no document references the contact\n";
$roles = \Z77\Module\Contact\Roles\ContactRoles::fromModules(DI::getModuleManager());
check('W1 debtorConfig registers the role under contactRoles → debtor; module-contact\'s registry finds it and knows nothing else',
    array_keys($roles->all()) === ['debtor'] && $roles->role('debtor') instanceof \Z77\Module\Debtor\Roles\DebtorContactRole && $roles->role('debtor')->label() === 'Debitor' && $roles->role('nope') === null);
$role      = $roles->role('debtor');
$wForm     = (new ContactForm(addressRequired: true))->fromPost([
    'kind' => 'organisation', 'company' => 'Rolle AG', 'language' => 'de', 'type_code' => 'main',
    'address_name' => 'Rolle AG', 'address_street' => 'Weg', 'address_house_no' => '3', 'address_zip' => '6000', 'address_city' => 'Luzern', 'address_country' => 'CH',
]);
$wForm->save(new ContactService($wireDi()));
$wId       = (int) $wForm->contact->getId();
$wCustomer = (int) $rangeOf('customer');
$wProfiles = $count('debtor_profile');
$wContact  = $wireDi()->getRepository(Contact::class)->find($wId);
check('W2 a contact without a profile: off, switchable, the line says what it will get', !$role->state($wContact)->on && $role->state($wContact)->switchable && str_contains($role->state($wContact)->summary, 'Kundennummer'));
$role->switchOn($wContact);
$wProfile = $wireDi()->getRepository(DebtorProfile::class)->findByContact($wId);
check('W3 ON: the profile through DebtorProfileService::save() — the next customer number, the DEFAULT terms net-30, active',
    $wProfile !== null && $wProfile->getCustomerNumber() === $wCustomer + 1 && (int) $rangeOf('customer') === $wCustomer + 1 && $wProfile->getPaymentTermsCode() === 'net-30' && $wProfile->isActive());
check('W4 ON twice is refused with a German sentence', caught(fn() => $role->switchOn($wireDi()->getRepository(Contact::class)->find($wId)), \Z77\Module\Contact\Roles\ContactRoleRefusedException::class) !== null);
$role->switchOff($wireDi()->getRepository(Contact::class)->find($wId));
check('W5 OFF without documents: the profile is DELETED, the customer number NOT given back (the range stays)',
    $count('debtor_profile') === $wProfiles && $wireDi()->getRepository(DebtorProfile::class)->findByContact($wId) === null && (int) $rangeOf('customer') === $wCustomer + 1);
$role->switchOn($wireDi()->getRepository(Contact::class)->find($wId));
check('W6 ON again: a NEW number — a number is never reused', $wireDi()->getRepository(DebtorProfile::class)->findByContact($wId)?->getCustomerNumber() === $wCustomer + 2);
$service($wireDi())->invoice(InvoiceDraft::invoice($wId, day('2026-12-07'), day('2026-12-07'), 'CHF', [LineDraft::lumpSum('Stunden', chf('10.00'), 'UN', '3400')]));
$wState = $role->state($wireDi()->getRepository(Contact::class)->find($wId));
$wOff   = caught(fn() => $role->switchOff($wireDi()->getRepository(Contact::class)->find($wId)), \Z77\Module\Contact\Roles\ContactRoleRefusedException::class);
check('W7 with ONE draft: on, not switchable, the reason says «nur deaktiviert»; OFF refused, the profile stays',
    $wState->on && !$wState->switchable && str_contains($wState->reason, 'nur deaktiviert') && $wOff !== null && str_contains($wOff->getMessage(), 'einen Beleg')
    && $wireDi()->getRepository(DebtorProfile::class)->findByContact($wId) !== null);
$wEm8 = $wireDi();
check('W8 DebtorProfileService::delete() refuses directly as well (DebtorProfileInUseException)',
    caught(fn() => (new DebtorProfileService($wEm8))->delete($wEm8->getRepository(DebtorProfile::class)->findByContact($wId)), \Z77\Module\Debtor\Services\DebtorProfileInUseException::class) !== null);
$wInactive = new Contact(['kind' => 'person', 'first_name' => 'Ruht', 'last_name' => 'Rolle', 'language' => 'de']);
(new ContactService($wireDi()))->save($wInactive);
$wEm9 = $wireDi();
(new ContactService($wEm9))->setActive($wEm9->getRepository(Contact::class)->find($wInactive->getId()), false);
$wInactiveState = $role->state($wireDi()->getRepository(Contact::class)->find($wInactive->getId()));
check('W9 an INACTIVE contact: not switchable, reason given; ON refused, nothing drawn',
    !$wInactiveState->switchable && str_contains($wInactiveState->reason, 'inaktiv')
    && caught(fn() => $role->switchOn($wireDi()->getRepository(Contact::class)->find($wInactive->getId())), \Z77\Module\Contact\Roles\ContactRoleRefusedException::class) !== null
    && (int) $rangeOf('customer') === $wCustomer + 2);
$wSource = file_get_contents((new \ReflectionClass(InvoicingService::class))->getFileName());
$wFn     = substr($wSource, strpos($wSource, 'public function invoice(InvoiceDraft'), 3000);
check('W10 lock pair in the source: invoice() locks an existing profile SHARED before the invoice row; delete() locks it EXCLUSIVE, then counts the documents with a locking read',
    strpos($wFn, 'lockForContact(') !== false && strpos($wFn, 'exclusive: false') < strpos($wFn, 'new Invoice(')
    && preg_match('/lockForContact\(.*exclusive: true\).*countForContact\(.*lock: true\).*->remove\(\$profile\)/s', file_get_contents((new \ReflectionClass(DebtorProfileService::class))->getFileName())) === 1);
// The draft of W7 discarded (owner 2026-10-13, review H3): it no longer holds the role.
$wDraftId = (int) $db->fetchOne("SELECT id FROM invoice WHERE contact_id = ? AND state = 'invoicing'", [$wId]);
$service($wireDi())->discard($wDraftId, (int) $invoiceRow($wDraftId)['version']);
$wFree = $role->state($wireDi()->getRepository(Contact::class)->find($wId));
check('W11 the draft DISCARDED, the role is free again (switchable) — and switching it OFF asks first: the state names offConfirm (owner 2026-10-13, review M5) with the customer number that goes',
    $invoiceRow($wDraftId) === false && $wFree->on && $wFree->switchable
    && str_contains($wFree->offConfirm, 'Kundennummer ' . ($wCustomer + 2)) && str_contains($wFree->offConfirm, 'gelöscht'));
// W12 (the contact dialog's toggle-role / remove-role, «_roles» after the form) went with ui-patterns K2
// (2026-12-08): the roles are fields of the contact form, saved with «Speichern», an «off» naming
// offConfirm asked at the save — guarded by tests/module-contact.php E13h and section K2.
// The debtor carries the price mode (owner 2026-10-18); every path opens a profile through open().
$wGross = new Contact(['kind' => 'organisation', 'company' => 'Brutto Gastro AG', 'language' => 'de']);
(new ContactService($wireDi()))->save($wGross);
$wEm13   = $wireDi();
$wRange  = (int) $rangeOf('customer');
$wBad    = caught(fn() => (new DebtorProfileService($wEm13))->open($wEm13->getRepository(Contact::class)->find($wGross->getId()), 'net-30', 'brutto'), InvalidDebtorProfileException::class);
$wEm13b  = $wireDi();
$wOpened = (new DebtorProfileService($wEm13b))->open($wEm13b->getRepository(Contact::class)->find($wGross->getId()), 'net-30', 'gross');
$wEm13c  = $wireDi();
$wRoleProfile = $wEm13c->getRepository(DebtorProfile::class)->findByContact($wId);
check('W13 price mode: the role «Debitor» opens net (and says «Preise netto»); open() with gross stores gross and draws the next number; a mode that is neither is refused on `price_mode`, nothing drawn; the dialog changes it through update()',
    $wRoleProfile?->getPriceMode() === 'net' && str_contains($role->state($wEm13c->getRepository(Contact::class)->find($wId))->summary, 'Preise netto')
    && $wBad !== null && $wBad->validator->hasFieldError('price_mode') && $wOpened->getPriceMode() === 'gross' && $wOpened->getCustomerNumber() === $wRange + 1
    && $db->fetchOne('SELECT price_mode FROM debtor_profile WHERE contact_id = ?', [$wGross->getId()]) === 'gross'
    && ((new DebtorProfileService($wEm13c))->update($wRoleProfile, ['price_mode' => 'gross']) ?? true)
    && $db->fetchOne('SELECT price_mode FROM debtor_profile WHERE contact_id = ?', [$wId]) === 'gross'
    && substr_count($wSource, '->open($contact') === 1 && substr_count(file_get_contents((new \ReflectionClass(\Z77\Module\Debtor\Roles\DebtorContactRole::class))->getFileName()), '->open($contact') === 1);
// The role as a LIST (newsletter-sources-bauplan.md stage 2, contact's optional ListsContacts; owner 2026-12-06, Q2).
$wEm14    = $wireDi();
$wConn    = (fn() => $this->connection())->call($wEm14->getRepository(DebtorProfile::class));
$wAsked   = static fn(): int => (int) $wConn->fetchNumeric("SHOW SESSION STATUS LIKE 'Questions'")[1];
$wRole14  = \Z77\Module\Contact\Roles\ContactRoles::fromModules(DI::getModuleManager())->role('debtor');
$wStart   = $wAsked();
$wIds     = $wRole14->contactIds();
$wQueries = $wAsked() - $wStart - 1;   // the second SHOW counts itself once
$db->executeStatement('UPDATE debtor_profile SET active = 0 WHERE contact_id = ?', [$wGross->getId()]);
$wIdsOff  = $wRole14->contactIds();
$db->executeStatement('UPDATE debtor_profile SET active = 1 WHERE contact_id = ?', [$wGross->getId()]);
check('W14 «Debitor» lists its holders (ListsContacts): the contacts with an ACTIVE profile, ascending, in ONE query — a deactivated profile drops out; holding the role proves a customer (Q2: the profile is enough, no booked invoice)',
    $wRole14 instanceof \Z77\Module\Contact\Roles\ListsContacts && $wRole14->provesCustomer() === true && $wQueries === 1
    && $wIds === array_map('intval', $db->fetchFirstColumn('SELECT contact_id FROM debtor_profile WHERE active = 1 ORDER BY contact_id'))
    && in_array($wId, $wIds, true) && in_array((int) $wGross->getId(), $wIds, true)
    && !in_array((int) $wGross->getId(), $wIdsOff, true) && in_array($wId, $wIdsOff, true));

// ── X. a credit note mirrors its invoice (owner decision 2026-10-13) ────

echo "X. Credit notes: the account TYPE only, never the flag «auf Belegen wählbar»\n";
$xInv = $service($wireDi())->invoice($oneLine($mid, '2026-12-08', '1.000', '100.00'));   // a line on 3400
$service($wireDi())->finalize([$at($xInv->getId())]);
$db->executeStatement("UPDATE account SET selectable_on_documents = 0 WHERE number = '3400'");   // switched off after the invoice
$xCn = $service($wireDi())->invoice(InvoiceDraft::creditNote($xInv->getId(), $mid, day('2026-12-09'), 'CHF', [LineDraft::service('Stunden', '1.000', 'h', chf('40.00'), 'UN', '3400')]));
$xRe = $service($wireDi())->reinvoice($xCn->getId(), 1, InvoiceDraft::creditNote($xInv->getId(), $mid, day('2026-12-09'), 'CHF', [LineDraft::service('Stunden', '1.000', 'h', chf('30.00'), 'UN', '3400')]));
$xJournal = $journalCount();
$service($wireDi())->finalize([$at($xCn->getId())]);
check('X1 a credit note on an invoice whose account 3400 was switched off «auf Belegen wählbar» since: issued, re-issued and BOOKED (one journal entry) — a later chart setting never blocks a correction',
    $xCn->isCreditNote() && $xRe->getVersion() === 2 && $readInvoice($xCn->getId())->isPosted() && $journalCount() === $xJournal + 1);
check('X2 … while a NEW invoice on 3400 is refused account-not-selectable, and a credit-note line on 1020 still account-not-revenue (the type stays required)',
    $refusal(fn() => $service($wireDi())->invoice($oneLine($mid, '2026-12-09', '1.000', '10.00'))) === InvoiceRefusedException::ACCOUNT_NOT_SELECTABLE
    && $refusal(fn() => $service($wireDi())->invoice(InvoiceDraft::creditNote($xInv->getId(), $mid, day('2026-12-09'), 'CHF', [LineDraft::lumpSum('x', chf('1.00'), 'UN', '1020')]))) === InvoiceRefusedException::ACCOUNT_NOT_REVENUE);
$db->executeStatement("UPDATE account SET selectable_on_documents = 1 WHERE number = '3400'");

// ── Y. the subledger reconciliation at the year close (owner decision 2026-10-13) ──

echo "Y. ReceivablesReconciliation: debtor's open items against the receivable account, asked by financial's close check\n";
$yParams   = ['fiscalYear' => '2026', 'from' => day('2026-01-01'), 'to' => day('2026-12-31')];
$yBalance  = function () use ($yParams): ?Money {
    $answers = iterator_to_array((new \Z77\Module\Debtor\Close\ReceivablesReconciliation())->balances('2026', $yParams['from'], $yParams['to']), false);
    return count($answers) === 1 && $answers[0]->account === '1100' && $answers[0]->label === 'offenen Posten Debitoren' ? $answers[0]->balance : null;
};
// The real path: the registry reads debtorConfig → subledgerReconciliations, financial's check asks it.
$yDifferences = fn() => array_values(array_filter(
    iterator_to_array((new \Z77\Module\Financial\Close\SubledgerReconciliationCheck())->check('period-close', $yParams), false),
    fn($f) => str_contains($f->message, 'stimmt nicht mit den offenen Posten Debitoren überein')
));
$yLedger = fn() => (string) $db->fetchOne("SELECT COALESCE(SUM(l.debit - l.credit), 0.00) FROM journal_line l JOIN journal_entry e ON e.id = l.entry_id JOIN account a ON a.id = l.account_id JOIN fiscal_year y ON y.id = e.fiscal_year_id WHERE a.number = '1100' AND y.code = '2026'");

check('Y1 debtorConfig registers ReceivablesReconciliation under its OWN key `subledgerReconciliations` (not under openWorkChecks); financial\'s registry finds it',
    (DI::getModuleManager()->getModuleConfig('debtor')?->get('subledgerReconciliations') ?? []) === [\Z77\Module\Debtor\Close\ReceivablesReconciliation::class]
    && array_map('get_class', \Z77\Module\Financial\Close\SubledgerReconciliations::fromModules(DI::getModuleManager())->all()) === [\Z77\Module\Debtor\Close\ReceivablesReconciliation::class]);

$yBefore = $yBalance();
$yInv    = $service($wireDi())->invoice($oneLine($mid, '2026-12-10', '1.000', '100.00'));
$service($wireDi())->finalize([$at($yInv->getId())]);
$yGross  = $readInvoice($yInv->getId())->getGrossTotal();
$pay($wireDi())->record($draftOn($yInv->getId(), '2026-12-15', '40.00'));
$yAfter  = $yBalance();
check('Y2 a booked invoice + a part payment: the module\'s balance moves by gross − payment (' . $yGross->subtract(chf('40.00'))->toDecimal() . '), exactly what the journal shows on 1100 (' . $yLedger() . ') → no difference finding',
    $yBefore !== null && $yAfter !== null && $yAfter->equals($yBefore->add($yGross)->subtract(chf('40.00')))
    && $yAfter->equals(chf($yLedger())) && $yDifferences() === []);

$service($wireDi())->invoice($oneLine($mid, '2026-12-20', '1.000', '70.00'));   // stays in `invoicing` — nothing posted
$yEarlier = iterator_to_array((new \Z77\Module\Debtor\Close\ReceivablesReconciliation())->balances('2026', $yParams['from'], day('2026-12-12')), false);
check('Y3 only what is BOOKED, AT the end of $to: a document still in `invoicing` does not count; asked per 12.12. the payment of 15.12. is not yet deducted',
    $yBalance()?->equals($yAfter) === true && count($yEarlier) === 1 && $yEarlier[0]->balance->equals($yAfter->add(chf('40.00'))));

// A manual entry on the collective account — the flag «nur durch Module bebuchbar» switched off for it (FIN-MODULE-ONLY-001).
$yAccount = fn(?UnifiedEntityManager $em = null) => ($em ?? $wireDi())->getRepository(Account::class)->findOneBy(['number' => '1100']);
// The service and the account it updates must share ONE manager (the account's parent is managed by it).
$yFlag    = function (bool $on) use ($wireDi, $yAccount): void { $em = $wireDi(); (new AccountService($em))->update($yAccount($em), ['module_posting_only' => $on]); };
$yFlagged = $yAccount()->isModulePostingOnly();
$yFlag(false);
$yStray = (new \Z77\Module\Financial\Services\ManualEntryService($wireDi(), 'buchhalter'))->create(\Z77\Module\Financial\Ledger\PostingRequest::manual(day('2026-12-16'), 'Debitor von Hand', [
    \Z77\Module\Financial\Ledger\PostingLine::debit('1100', chf('108.10')), \Z77\Module\Financial\Ledger\PostingLine::credit('3200', chf('108.10')),
]));
$yFound = $yDifferences();
check('Y4 a manual entry on 1100 (flag off for it) → ONE warning: journal vs module, the difference 108.10, the entry named by number',
    count($yFound) === 1 && $yFound[0]->severity === \Z77\Persistence\Doctrine\OpenWork\Severity::Warning && $yFound[0]->reference === 'account:1100'
    && str_contains($yFound[0]->message, 'laut Modul ' . \Z77\Shared\Money\AmountFormat::of($yBalance())) && str_contains($yFound[0]->message, 'Differenz 108.10')
    && preg_match('~Manuelle Buchungen auf dem Konto: Nr\. [0-9, ]*\b' . $yStray->number . '\b~', $yFound[0]->message) === 1);
$yFlag($yFlagged);

$yNone = fn() => iterator_to_array((new \Z77\Module\Debtor\Close\ReceivablesReconciliation())->balances('2026', $yParams['from'], $yParams['to']), false) === [];
$writeOverride($fullConfig("'accountingGateway' => \\Z77\\Module\\Debtor\\Accounting\\NullAccountingGateway::class"));
$yNullGateway = $yNone();
$writeOverride(null);
$writeModules(false);
$rm($base . '/var/cache');
$wireDi();
$yNoFinancial = $yNone();
$writeModules(true);
$rm($base . '/var/cache');
$yEm = $wireDi();
(new MandatorService($yEm))->update($yEm->getRepository(Mandator::class)->theOne(), ['account_receivable' => '']);
$wireDi();
$yNoAccount = $yNone();
$yEm = $wireDi();
(new MandatorService($yEm))->update($yEm->getRepository(Mandator::class)->theOne(), ['account_receivable' => '1100']);
$wireDi();
check('Y5 nothing to reconcile → the reconciliation yields nothing: the installation books elsewhere (NullAccountingGateway), financial not a registered module, the mandator names no receivable account; back to normal it answers again',
    $yNullGateway && $yNoFinancial && $yNoAccount && $yBalance() !== null);

// ── Z. the seams for module-order (P7 slim, plan §7, owner go 2026-10-14) ──

echo "Z. preview(), prepareDocumentRanges(), openDebtorProfile(), invoiceAndIssue() (ADR-054: issued, not posted), PaymentStates, subject\n";
$zDraft = fn(int $contact, string $date = '2026-12-21', string $account = '3400', ?string $subject = 'Auftrag 17 · Relaunch', string $price = '333.33', ?string $target = null) => InvoiceDraft::invoice($contact, day($date), day($date), 'CHF', [
    LineDraft::service('Beratung', '2.500', 'h', chf($price), 'UN', $account, sourceType: 'order-line', sourceRef: '901'),
    LineDraft::text('Danke.'),
    LineDraft::lumpSum('Fachbuch', chf('19.90'), 'UR', '3400', sourceType: 'order-line', sourceRef: '902'),
], sourceType: 'order', sourceRef: '17', subject: $subject, paymentTargetCode: $target);
$zSnap = fn() => [$count('invoice'), $count('invoice_line'), $journalCount(), $count('debtor_profile'), $db->fetchAllKeyValue('SELECT name, last_number FROM number_range ORDER BY name')];
$zBefore = $zSnap();
$zPreview = $service($wireDi())->preview($zDraft($mid));
check('Z1 preview(): a TRANSIENT document — no id, no number, state invoicing, the subject in the snapshot, 2.5 × 333.33 = 833.33 UN + 19.90 UR, gross 921.25 (8.1 % / 2.6 %, no rounding) — and NOTHING written (rows, journal, ranges)',
    $zPreview->getId() === null && $zPreview->getNumber() === null && !$zPreview->isPosted() && $zPreview->getSubject() === 'Auftrag 17 · Relaunch'
    && $zPreview->getNetTotal()->toDecimal() === '853.23' && $zPreview->getGrossTotal()->toDecimal() === '921.25' && count($zPreview->getLines()) === 3 && $zSnap() === $zBefore);
$zPdf = \Z77\Module\Debtor\Pdf\InvoicePdf::of($zPreview, $wireDi())->output();
// The payment part comes from the draft's target (the order passes its own, OrderInvoiceDraft) — none named, none printed (since 2026-10-13).
$zBillQr = $service($wireDi())->bookingBill($service($wireDi())->preview($zDraft($mid, target: 'late')));
check('Z2 the preview renders with the existing PREVIEW layout (a PDF, file name without an id) and writes nothing; with a target its bill is pending (the reference waits for the number), without one it has no payment part',
    str_starts_with($zPdf, '%PDF') && \Z77\Module\Debtor\Pdf\InvoicePdf::fileName($zPreview) === 'vorschau-rechnung.pdf'
    && $zBillQr->isPending() && $zBillQr->problems() === [] && !$zPreview->getPayment()->hasPaymentPart() && $zSnap() === $zBefore);
check('Z3 preview() refuses like invoice(): subject over 200 characters → subject; an account not of type «Ertrag» → account-not-revenue',
    $refusal(fn() => $service($wireDi())->preview($zDraft($mid, subject: str_repeat('x', 201)))) === InvoiceRefusedException::SUBJECT
    && $refusal(fn() => $service($wireDi())->preview($zDraft($mid, account: '1020'))) === InvoiceRefusedException::ACCOUNT_NOT_REVENUE);

// A contact without a profile — the quote to a prospect (plan D9).
$zForm = (new ContactForm(addressRequired: true))->fromPost([
    'kind' => 'organisation', 'company' => 'Interessent AG', 'language' => 'de', 'type_code' => 'main',
    'address_name' => 'Interessent AG', 'address_street' => 'Weg', 'address_house_no' => '3', 'address_zip' => '6000', 'address_city' => 'Luzern', 'address_country' => 'CH',
]);
$zForm->save(new ContactService($wireDi()));
$zProspect = (int) $zForm->contact->getId();
$zBefore   = $zSnap();
check('Z4 preview() of a prospect: refused no-debtor-profile; with openProfile composed against the DEFAULT terms (net-30) — no profile, no customer number written',
    $refusal(fn() => $service($wireDi())->preview($zDraft($zProspect))) === InvoiceRefusedException::NO_DEBTOR_PROFILE
    && $service($wireDi())->preview($zDraft($zProspect), openProfile: true)->getPaymentTermsCode() === 'net-30' && $zSnap() === $zBefore);
check('Z5 invoiceAndIssue() for the prospect refuses no-debtor-profile (the profile is opened BEFORE, never inside — plan D9); nothing written',
    $refusal(fn() => $service($wireDi())->invoiceAndIssue([$zDraft($zProspect)])) === InvoiceRefusedException::NO_DEBTOR_PROFILE && $zSnap() === $zBefore);
$zCustomer = (int) $rangeOf('customer');
check('Z6 openDebtorProfile(): opens the profile with the default terms and the next customer number in its OWN unit of work (true); a second call answers false and writes nothing; inside an open unit of work it is refused (LogicException)',
    $service($wireDi())->openDebtorProfile($zProspect) === true && (int) $rangeOf('customer') === $zCustomer + 1
    && $wireDi()->getRepository(DebtorProfile::class)->findByContact($zProspect)?->getPaymentTermsCode() === 'net-30'
    && $service($wireDi())->openDebtorProfile($zProspect) === false && (int) $rangeOf('customer') === $zCustomer + 1
    && (function () use ($wireDi, $service, $zProspect) { $em = $wireDi(); try { $em->getTransaction(Invoice::class)->run(fn() => $service($em)->openDebtorProfile($zProspect)); } catch (\LogicException) { return true; } return false; })());

$zRanges = fn() => (int) $db->fetchOne("SELECT COUNT(*) FROM number_range WHERE name = 'document.2611'");
$zHad    = $zRanges();
check('Z7 prepareDocumentRanges(): the month ranges in NAME order, created at 0 (idempotent, nothing consumed, committed at once); a date outside 2000–2099 → dates; inside an open unit of work refused (LogicException)',
    $service($wireDi())->prepareDocumentRanges([day('2026-12-02'), day('2026-11-30'), day('2026-12-31')]) === ['document.2611', 'document.2612']
    && $zRanges() === 1 && ($zHad === 1 || (string) $rangeOf('document.2611') === '0')
    && $refusal(fn() => $service($wireDi())->prepareDocumentRanges([day('2100-01-01')])) === InvoiceRefusedException::DATES
    && (function () use ($wireDi, $service) { $em = $wireDi(); try { $em->getTransaction(Invoice::class)->run(fn() => $service($em)->prepareDocumentRanges([day('2026-12-01')])); } catch (\LogicException) { return true; } return false; })());

// invoiceAndIssue() JOINED into a caller's unit of work, the caller writing too (a range stands for its write).
$zRange   = (int) $rangeOf('document.2612');
$zJournal = $journalCount();
$emZ      = $wireDi();
$zBooked  = $emZ->getTransaction(Invoice::class)->run(function () use ($emZ, $service, $zDraft, $mid): array {
    $emZ->getRepository(\Z77\Persistence\Doctrine\Entities\NumberRange::class)->create('z-caller-write');
    $booked = $service($emZ)->invoiceAndIssue([$zDraft($mid, '2026-12-22'), $zDraft($mid, '2026-12-21', price: '10.00', subject: null)]);
    return [$booked, $emZ->getTransaction(Invoice::class)->isOpen()];
});
[$zDocs, $zStillOpen] = $zBooked;
$zB = $readInvoice($zDocs[1]->getId());
check('Z8 invoiceAndIssue() JOINS the caller (still open after the call) and issues BOTH: `issued` — in the Faktura-Journal, NO journal entry (ADR-054) —, numbered by invoice date then id (21.12. before 22.12.), gapless after document.2612, each stamped with its archived revision 1; the caller\'s write committed with them',
    $zStillOpen && count($zDocs) === 2 && $zDocs[0]->getInvoiceDate()->format('d') === '21'
    && $zDocs[0]->getNumber() === 26120000 + $zRange + 1 && $zDocs[1]->getNumber() === 26120000 + $zRange + 2 && (string) $rangeOf('document.2612') === (string) ($zRange + 2)
    && $stateOf($zDocs[0]->getId()) === 'issued' && $stateOf($zDocs[1]->getId()) === 'issued' && $journalCount() === $zJournal && $zB->getLedgerEntryRef() === null
    && preg_match('/^[0-9a-f]{10}$/', (string) $zB->getDocumentStamp()) === 1
    && (int) $db->fetchOne('SELECT COUNT(*) FROM invoice_revision WHERE invoice_id IN (?, ?)', [$zDocs[0]->getId(), $zDocs[1]->getId()]) === 2 && $rangeOf('z-caller-write') !== false);
check('Z9 the booked document carries EXACTLY the preview\'s totals, lines and tax rows (one computation, plan D11); subject and the opaque origins (order / 17, order-line / 901) stored; the subject column on the row',
    $zB->getNetTotal()->equals($zPreview->getNetTotal()) && $zB->getTaxTotal()->equals($zPreview->getTaxTotal()) && $zB->getGrossTotal()->equals($zPreview->getGrossTotal())
    && array_map(fn(InvoiceLine $l) => [$l->type()->value, $l->getAmount()->toDecimal(), $l->getTaxCode()], $zB->getLines()) === array_map(fn(InvoiceLine $l) => [$l->type()->value, $l->getAmount()->toDecimal(), $l->getTaxCode()], $zPreview->getLines())
    && $zB->getSubject() === 'Auftrag 17 · Relaunch' && $invoiceRow($zB->getId())['subject'] === 'Auftrag 17 · Relaunch' && $invoiceRow($zDocs[0]->getId())['subject'] === null
    && $zB->getSourceType() === 'order' && $zB->getSourceRef() === '17' && $zB->getLines()[0]->getSourceRef() === '901');

// A refusal inside rolls back the WHOLE unit of work — the caller's write included.
$zBefore = $zSnap();
$e = caught(function () use ($wireDi, $service, $zDraft, $mid) {
    $em = $wireDi();
    $em->getTransaction(Invoice::class)->run(function () use ($em, $service, $zDraft, $mid) {
        $em->getRepository(\Z77\Persistence\Doctrine\Entities\NumberRange::class)->create('z-caller-refused');
        $service($em)->invoiceAndIssue([$zDraft($mid, '2026-12-23'), $zDraft($mid, '2026-12-23', '1020')]);
    });
}, InvoiceRefusedException::class);
check('Z10 the second draft on 1020 → account-not-revenue, and NOTHING stays: no document, no number, no journal entry, not the caller\'s write',
    $e?->reason === InvoiceRefusedException::ACCOUNT_NOT_REVENUE && $zSnap() === $zBefore && $rangeOf('z-caller-refused') === false);
check('Z11 kind invoice only: a credit-note draft → InvalidArgumentException; an empty list issues nothing',
    throws(fn() => $service($wireDi())->invoiceAndIssue([InvoiceDraft::creditNote($zB->getId(), $mid, day('2026-12-23'), 'CHF', [LineDraft::text('x')])]), \InvalidArgumentException::class)
    && $service($wireDi())->invoiceAndIssue([]) === []);
// October, not November: U3 left document.2611 at its last number (9999).
$zAlone = $service($wireDi())->invoiceAndIssue([$zDraft($mid, '2026-10-25', price: '1.00')]);
check('Z12 standalone (no caller unit of work): it opens its own, the month range created ahead — issued as 2610…', count($zAlone) === 1 && $stateOf($zAlone[0]->getId()) === 'issued' && intdiv((int) $zAlone[0]->getNumber(), 10000) === 2610);
// «Journal verbuchen» (ADR-054): the three issued documents posted — the payment states below read POSTED documents.
$zPosting = $postJournal();
$zB = $readInvoice($zDocs[1]->getId());
check('Z12b «Journal verbuchen» posts the three: final, one journal entry each with the key invoice:{id}:final, dated on the invoice date; the protocol counts three',
    $zPosting->getDocumentCount() === 3 && $journalCount() === $zJournal + 3 && $stateOf($zDocs[0]->getId()) === 'final' && $stateOf($zAlone[0]->getId()) === 'final'
    && $entryRow($zB->getLedgerEntryRef())['idempotency_key'] === 'invoice:' . $zB->getId() . ':final' && $entryRow($zB->getLedgerEntryRef())['entry_date'] === '2026-12-22');

// PaymentStates — the read port.
$zStates = fn(array $ids) => (new \Z77\Module\Debtor\Services\PaymentStates($wireDi()))->of($ids);
$zS = $zStates([$zB->getId(), 999999]);
check('Z13 PaymentStates::of(): open = gross, «offen»; an unknown id is left out', array_keys($zS) === [$zB->getId()] && $zS[$zB->getId()]->status === 'open' && $zS[$zB->getId()]->open->toDecimal() === '921.25' && $zS[$zB->getId()]->label() === 'offen');
$pay($wireDi())->record($draftOn($zB->getId(), '2026-12-28', '100.00'));
$zCn = $service($wireDi())->invoice(InvoiceDraft::creditNote($zB->getId(), $mid, day('2026-12-28'), 'CHF', [LineDraft::lumpSum('Gutschrift', chf('50.00'), 'UN', '3400')]));
$service($wireDi())->finalize([$at($zCn->getId())]);
$zS = $zStates([$zB->getId(), $zCn->getId()]);
check('Z14 after a payment of 100.00 and a credit note of 54.05: «teilbezahlt», open 767.20; the credit note has no state', array_keys($zS) === [$zB->getId()] && $zS[$zB->getId()]->status === 'partial' && $zS[$zB->getId()]->open->toDecimal() === '767.20');
$pay($wireDi())->record($draftOn($zB->getId(), '2026-12-29', '767.20'));
$zFull = $service($wireDi())->invoice(InvoiceDraft::creditNote($zDocs[0]->getId(), $mid, day('2026-12-28'), 'CHF', [
    LineDraft::service('Beratung', '2.500', 'h', chf('10.00'), 'UN', '3400'), LineDraft::lumpSum('Fachbuch', chf('19.90'), 'UR', '3400'),
]));
$service($wireDi())->finalize([$at($zFull->getId())]);
$zS = $zStates([$zB->getId(), $zDocs[0]->getId()]);
check('Z15 paid in full → «bezahlt» (open 0.00); an invoice cancelled entirely by credit note without a payment → «gutgeschrieben»; one query for the page',
    $zS[$zB->getId()]->status === 'paid' && $zS[$zB->getId()]->open->isZero() && $zS[$zDocs[0]->getId()]->status === 'credited' && $zS[$zDocs[0]->getId()]->label() === 'gutgeschrieben');

// The subject in the manual editor and on the PDF.
$zForm2 = (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF'))->fromPost(['contact' => (string) $mid, 'invoice_date' => '2026-12-22', 'service_from' => '2026-12-22', 'price_mode' => 'net', 'subject' => ' Projekt Nord ',
    'rows' => [['type' => 'lump-sum', 'text' => 'Pauschale', 'price' => '10.00', 'tax_code' => 'UN', 'account' => '3400']]]);
$zEdited = $service($wireDi())->invoice($zForm2->toDraft());
check('Z16 the editor field «Betreff» reaches the draft (trimmed) and the document; startFrom() shows it again; the booked PDF renders with it',
    $zEdited->getSubject() === 'Projekt Nord' && (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF'))->startFrom($readInvoice($zEdited->getId()))->header('subject') === 'Projekt Nord'
    && str_starts_with(\Z77\Module\Debtor\Pdf\InvoicePdf::of($readInvoice($zB->getId()), $wireDi())->output(), '%PDF'));

// ── SL. the subject label «Betreffname» (owner 2026-10-21) ──────────────

echo "SL. The «Betreffname»: draft → document → snapshot, the print line, the default debtor > global > none, the editor\n";
$slDraft = fn(?string $label, ?string $subject = 'Umbau', string $date = '2026-12-22') => InvoiceDraft::invoice($mid, day($date), day($date), 'CHF', [
    LineDraft::lumpSum('Pauschale', chf('10.00'), 'UN', '3400'),
], subject: $subject, subjectLabel: $label);
$slDoc = $service($wireDi())->invoice($slDraft(' Projekt: '));
check('SL1 draft → document → snapshot: stored trimmed without the trailing colon (column subject_label), printed «Projekt: Umbau»; the preview carries it too; a draft without one (Z) has none',
    $slDoc->getSubjectLabel() === 'Projekt' && $invoiceRow($slDoc->getId())['subject_label'] === 'Projekt' && $slDoc->subjectLine() === 'Projekt: Umbau'
    && $service($wireDi())->preview($slDraft('Referenz'))->getSubjectLabel() === 'Referenz' && $readInvoice($zB->getId())->getSubjectLabel() === null && $readInvoice($zB->getId())->subjectLine() === 'Auftrag 17 · Relaunch');
$slBefore = $zSnap();
check('SL2 over 80 characters (after normalising) refused `subject-label`, nothing written; 80 characters plus a colon pass',
    $refusal(fn() => $service($wireDi())->invoice($slDraft(str_repeat('x', 81)))) === InvoiceRefusedException::SUBJECT_LABEL && $zSnap() === $slBefore
    && $service($wireDi())->preview($slDraft(str_repeat('x', 80) . ':'))->getSubjectLabel() === str_repeat('x', 80));
$slRe = $service($wireDi())->reinvoice($slDoc->getId(), $readInvoice($slDoc->getId())->getVersion(), $slDraft('Betrifft'));
$service($wireDi())->finalize([$at($slDoc->getId())]);
$slFinal = $readInvoice($slDoc->getId());
check('SL3 the label is part of the snapshot: a re-issue replaces it whole («Betrifft»), the booked document keeps it — no setter, a booked document is never re-issued',
    $slRe->getSubjectLabel() === 'Betrifft' && $slFinal->isPosted() && $slFinal->getSubjectLabel() === 'Betrifft' && !method_exists(Invoice::class, 'setSubjectLabel')
    && throws(fn() => $service($wireDi())->reinvoice($slDoc->getId(), $slFinal->getVersion(), $slDraft('Projekt')), \Throwable::class) && $readInvoice($slDoc->getId())->getSubjectLabel() === 'Betrifft');
$slPdf     = \Z77\Module\Debtor\Pdf\InvoicePdf::of($slFinal, $wireDi())->withoutCompression()->output();
$slPlain   = $service($wireDi())->invoice($slDraft(null));
$slPlainPdf = \Z77\Module\Debtor\Pdf\InvoicePdf::of($readInvoice($slPlain->getId()), $wireDi())->withoutCompression()->output();
$slLonely  = $service($wireDi())->preview($slDraft('Projekt', null));
check('SL4 the PDF prints «Betrifft: Umbau» on the subject line; without a label «Umbau» alone, exactly as before; a label without a subject prints nothing',
    str_contains($slPdf, '(Betrifft: Umbau)') && str_contains($slPlainPdf, '(Umbau)') && !str_contains($slPlainPdf, 'Betrifft') && !str_contains($slPlainPdf, ': Umbau')
    && $slLonely->getSubjectLabel() === 'Projekt' && $slLonely->subjectLine() === null
    && !str_contains(\Z77\Module\Debtor\Pdf\InvoicePdf::render($slLonely, null)->withoutCompression()->output(), 'Projekt'));
$slEm       = $wireDi();
$slDefaults = fn() => new \Z77\Module\Debtor\Services\SubjectLabelDefaults($wireDi());
$slMid      = fn() => $wireDi()->getRepository(DebtorProfile::class)->findByContact($mid);
$slNone     = $slDefaults()->defaultFor($mid);
(new MandatorService($slEm))->update($slEm->getRepository(Mandator::class)->theOne(), ['default_subject_label' => ' Projekt: ']);
$slGlobal   = [$slDefaults()->global(), $slDefaults()->defaultFor($mid), $slDefaults()->defaultFor(null)];
$slEm = $wireDi();
(new DebtorProfileService($slEm))->update($slEm->getRepository(DebtorProfile::class)->findByContact($mid), ['default_subject_label' => 'Referenz:']);
$slOwn      = [$slMid()->getDefaultSubjectLabel(), $slDefaults()->defaultFor($mid), $slDefaults()->defaultFor($zProspect)];
$slEm = $wireDi();
$slTooLong  = caught(fn() => (new DebtorProfileService($slEm))->update($slEm->getRepository(DebtorProfile::class)->findByContact($mid), ['default_subject_label' => str_repeat('y', 81)]), InvalidDebtorProfileException::class);
$slSuggest  = $slDefaults()->suggestions();
$slEm = $wireDi();
(new DebtorProfileService($slEm))->update($slEm->getRepository(DebtorProfile::class)->findByContact($mid), ['default_subject_label' => '']);
$slBack     = [$slMid()->getDefaultSubjectLabel(), $slDefaults()->defaultFor($mid)];
check('SL5 the default of a new document: none without a global one (today\'s behaviour); the mandator\'s (normalised) for every debtor; a debtor\'s own wins (normalised), another debtor keeps the global; 81 characters on the profile refused on its field; emptied → the global again',
    $slNone === null && $slGlobal === ['Projekt', 'Projekt', 'Projekt'] && $slOwn === ['Referenz', 'Referenz', 'Projekt']
    && $slTooLong?->validator->hasFieldError('default_subject_label') === true && $slBack === [null, 'Projekt']);
check('SL6 the suggestions: the labels in use on documents, the debtors\' defaults and the global one — merged, sorted, without duplicates',
    in_array('Betrifft', $slSuggest, true) && in_array('Referenz', $slSuggest, true) && in_array('Projekt', $slSuggest, true) && $slSuggest === array_values(array_unique($slSuggest)));
$slForm = (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF'))->fromPost(['contact' => (string) $mid, 'invoice_date' => '2026-12-22', 'service_from' => '2026-12-22', 'price_mode' => 'net', 'subject' => 'Umbau', 'subject_label' => ' Projekt: ',
    'rows' => [['type' => 'lump-sum', 'text' => 'Pauschale', 'price' => '10.00', 'tax_code' => 'UN', 'account' => '3400']]]);
$slEdited  = $service($wireDi())->invoice($slForm->toDraft());
$invoiceTpl   = (string) file_get_contents($package . '/res/view/templates/Backend/InvoiceController/form.tpl.php');
$invoiceTrait = (string) file_get_contents($package . '/src/Ui/InvoiceControllerTrait.php');
check('SL7 the editor: «Betreffname» reaches the draft and the document (normalised by the service); startFrom() shows it; startBlank() holds the pre-fill; the field is debtor\'s shared partial right BEFORE «Betreff», the new invoice pre-filled from SubjectLabelDefaults and following a customer choice while untouched',
    $slEdited->getSubjectLabel() === 'Projekt' && (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF'))->startFrom($readInvoice($slEdited->getId()))->header('subject_label') === 'Projekt'
    && (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF'))->startBlank(day('2026-12-22'), $mid, '', '', 'net', 'Referenz')->header('subject_label') === 'Referenz'
    && strpos($invoiceTpl, "partial('partials/subjectLabelField'") < strpos($invoiceTpl, '<label for="invoice-subject">Betreff</label>') && str_contains($invoiceTpl, "'id'          => 'invoice-subject_label'")
    && str_contains($invoiceTrait, '(new SubjectLabelDefaults($this->em()))->defaultFor($contact > 0 ? $contact : null));')
    && str_contains($invoiceTrait, "'subjectLabelPrefill' => \$document === null && \$form->creditNoteOf === null,"));
$slEm = $wireDi();
(new MandatorService($slEm))->update($slEm->getRepository(Mandator::class)->theOne(), ['default_subject_label' => '']);

// ── MV. the mandator's «mehrwertsteuerpflichtig» is binding for documents (owner 2026-10-21) ──
echo "MV. not liable to VAT: computed without VAT (no tax, net = total, no VAT posting), printed without VAT; liable: unchanged\n";
$mvLiable = function (bool $liable) use ($wireDi): void {
    $em = $wireDi();
    (new MandatorService($em))->update($em->getRepository(Mandator::class)->theOne(), ['liable_to_vat' => $liable]);
};
$mvWith = $service($wireDi())->preview($standardDraft('2026-12-23', '2026-12-23'));
check('MV1 liable (the harness mandator since 2026-10-21): chargesVat() is true and the standard draft keeps its VAT — 310.00 + 23.46 → 333.45, codes and rates on the lines',
    $service($wireDi())->chargesVat() && $mvWith->carriesVat() && $mvWith->getNetTotal()->toDecimal() === '310.00' && $mvWith->getTaxTotal()->toDecimal() === '23.46'
    && $mvWith->getGrossTotal()->toDecimal() === '333.45' && count($mvWith->getTaxes()) === 2 && $mvWith->getLines()[0]->getTaxCode() === 'UN');
$mvLiable(false);
$mvNet   = $service($wireDi())->preview($standardDraft('2026-12-23', '2026-12-23'));
$mvGross = $service($wireDi())->preview(InvoiceDraft::invoice($mid, day('2026-12-23'), day('2026-12-23'), 'CHF', $standardDraft()->lines, priceMode: \Z77\Module\Vat\Calculation\PriceMode::Gross));
check('MV2 NOT liable: the same draft is computed without VAT — no tax rows, tax 0.00, net = total 310.00, every line WITHOUT code / rate / label (the codes of the draft dropped, not refused); chargesVat() false, a fee never',
    !$service($wireDi())->chargesVat() && !$service($wireDi())->chargesVat(\Z77\Module\Debtor\Entities\InvoiceKind::Fee)
    && $mvNet->getTaxes() === [] && $mvNet->getTaxTotal()->isZero() && $mvNet->getNetTotal()->toDecimal() === '310.00' && $mvNet->getGrossTotal()->toDecimal() === '310.00'
    && !$mvNet->carriesVat() && array_filter($mvNet->getLines(), fn($l) => $l->getTaxCode() !== null || $l->getTaxRate() !== null || $l->getTaxLabel() !== null) === []);
check('MV3 … the price mode makes no difference to the amounts: gross gives the same 310.00 total, no tax',
    $mvGross->getTaxes() === [] && $mvGross->getNetTotal()->toDecimal() === '310.00' && $mvGross->getGrossTotal()->toDecimal() === '310.00');
$mvDoc = $service($wireDi())->invoice($standardDraft('2026-12-23', '2026-12-23'));
$service($wireDi())->finalize([$at($mvDoc->getId())]);
$mvFinal = $readInvoice($mvDoc->getId());
$mvJl    = $entryLines((string) $mvFinal->getLedgerEntryRef());
check('MV4 issued and booked: the rows store no tax code (invoice_line.tax_code NULL, no invoice_tax row); the posting has NO VAT account and no tax data — receivable 310.00 against the revenue lines, balanced',
    array_filter($lineRows($mvDoc->getId()), fn($r) => $r['tax_code'] !== null || $r['tax_rate'] !== null) === [] && $taxRows($mvDoc->getId()) === []
    && $mvJl !== [] && array_filter($mvJl, fn($r) => $r['account_number'] === '2200' || $r['tax_code'] !== null || $r['tax_amount'] !== null) === []
    && count(array_filter($mvJl, fn($r) => $r['account_number'] === '1100' && $r['debit'] === '310.00')) === 1 && $sumOf($mvJl, 'debit')->equals($sumOf($mvJl, 'credit')));
$mvPdf    = \Z77\Module\Debtor\Pdf\InvoicePdf::of($mvFinal, $wireDi())->withoutCompression()->output();
$mvVatPdf = \Z77\Module\Debtor\Pdf\InvoicePdf::render($mvWith, null)->withoutCompression()->output();
check('MV5 the print WITHOUT VAT: no MWST column, no MWST rows, no «zzgl. / inkl. MWST» — Netto and Total stay; the preview WITH VAT still prints all three (one layout, `liableToVat` from the snapshot)',
    !str_contains($mvPdf, 'MWST') && str_contains($mvPdf, '(Netto)') && str_contains($mvPdf, '(Total CHF)')
    && str_contains($mvVatPdf, '(MWST)') && str_contains($mvVatPdf, 'zzgl. MWST') && str_contains($mvVatPdf, 'MWST 8.1 % auf'));
// A credit note follows its INVOICE, whatever the flag says now.
$mvCnVat = $service($wireDi())->preview(InvoiceDraft::creditNote($slDoc->getId(), $mid, day('2026-12-23'), 'CHF', [LineDraft::lumpSum('Gutschrift', chf('10.00'), 'UN', '3400')]));
$mvLiable(true);
$mvCnNo  = $service($wireDi())->preview(InvoiceDraft::creditNote($mvDoc->getId(), $mid, day('2026-12-23'), 'CHF', [LineDraft::lumpSum('Gutschrift', chf('10.00'), 'UN', '3400')]));
check('MV6 a credit note follows its invoice: against a VAT invoice it carries VAT although the mandator is not liable now; against an invoice without VAT none although liable now',
    $mvCnVat->carriesVat() && count($mvCnVat->getTaxes()) === 1 && !$mvCnNo->carriesVat() && $mvCnNo->getTaxes() === [] && $mvCnNo->getGrossTotal()->toDecimal() === '10.00'
    && $service($wireDi())->chargesVat(\Z77\Module\Debtor\Entities\InvoiceKind::CreditNote, $mvFinal) === false);
$mvBackup = $db->fetchAssociative('SELECT * FROM mandator');
$db->executeStatement('DELETE FROM mandator');
$mvNoMandator = $service($wireDi())->chargesVat();
$db->insert('mandator', $mvBackup);
check('MV7 no mandator saved: liable (today\'s behaviour — the absence of a record is no declaration)', $mvNoMandator === true);
$mvForm = (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF', withVat: false))->fromPost(['contact' => (string) $mid, 'invoice_date' => '2026-12-23', 'service_from' => '2026-12-23', 'price_mode' => 'gross', 'prices_mode' => 'net',
    'rows' => [['type' => 'lump-sum', 'text' => 'Pauschale', 'price' => '10.00', 'tax_code' => '', 'account' => '3400']]]);
$mvDraft = $mvForm->toDraft();
$mvTpl   = (string) file_get_contents($package . '/res/view/templates/Backend/InvoiceController/form.tpl.php');
$mvTrait = (string) file_get_contents($package . '/src/Ui/InvoiceControllerTrait.php');
check('MV8 the editor without VAT: no tax code asked, the price NOT converted between the modes (10.00 stays), no VatRates needed; the MWST column and the rate schedule only with VAT; the trait asks chargesVat() for every form',
    $mvDraft !== null && $mvDraft->lines[0]->taxCode === '' && $mvDraft->lines[0]->unitPrice->toDecimal() === '10.00'
    && str_contains($mvTpl, '<?php if ($form->withVat): ?><span class="be-list__col">MWST</span><?php endif; ?>') && str_contains($mvTpl, "6.5rem 6rem' . (\$form->withVat ? ' 7rem' : '') . ' 6rem 7rem 1.8rem'")
    && substr_count($mvTrait, '->chargesVat(') === 3);
$mvSummary = (string) file_get_contents($package . '/res/view/templates/pdf/documentSummary.tpl.php');
$mvInvTpl  = (string) file_get_contents($package . '/res/view/templates/pdf/invoice.tpl.php');
$mvPdfSrc  = (string) file_get_contents($package . '/src/Pdf/InvoicePdf.php');
check('MV9 ONE layout per document: pdf/invoice takes `liableToVat` (InvoicePdf: from the snapshot, carriesVat()) for the columns, the fact and the shared pdf/documentSummary; no second layout file',
    str_contains($mvPdfSrc, "'liableToVat'    => \$document->carriesVat(),") && str_contains($mvInvTpl, 'DocumentColumns::table($document->getCurrency(), $rows, $liableToVat, ')
    && str_contains($mvInvTpl, "partial('pdf/documentSummary'") && str_contains($mvSummary, 'if ($liableToVat) {')
    && !is_file($package . '/res/view/templates/pdf/invoiceNoVat.tpl.php'));
// A draft saved while liable, booked after the flag was switched off (owner 2026-10-21): refused, never recomposed.
$mvStale = $service($wireDi())->invoice($standardDraft('2026-12-23', '2026-12-23'));
$mvLiable(false);
$mvStaleErr = caught(fn() => $service($wireDi())->finalize([$at($mvStale->getId())]), InvoiceRefusedException::class);
$mvStaleState = $db->fetchOne('SELECT state FROM invoice WHERE id = ?', [$mvStale->getId()]);
$mvLiable(true);
$service($wireDi())->discard($mvStale->getId(), $at($mvStale->getId())['version']);
check('MV10 a draft composed with VAT, booked after «mehrwertsteuerpflichtig» was switched off: refused `vat-liability-changed` («… neu speichern, dann fakturieren»), still a draft, no number drawn',
    $mvStaleErr?->reason === InvoiceRefusedException::VAT_LIABILITY_CHANGED && str_contains($mvStaleErr->getMessage(), 'neu speichern, dann fakturieren')
    && $mvStaleState === 'invoicing');
$mvHelp = (string) file_get_contents($package . '/res/view/templates/Backend/InvoiceController/form.help.tpl.php');
check('MV11 the editor without VAT hides «Preise» (the mode still posted); the help reads `$form->withVat` and drops the price-mode section, the MWST-code item and the MWST wording of «Leistung von»',
    str_contains($mvTpl, "<div class=\"be-form__field\" data-z77-field-wrapper<?= \$form->withVat ? '' : ' hidden' ?>>")
    && str_contains($mvHelp, '$vat = $form->withVat;') && str_contains($mvHelp, "<?php if (\$vat): ?>\n<section data-help-field=\"price_mode\">")
    && str_contains($mvHelp, "<?php if (\$vat): ?>\n    <li>MWST-Code und Ertragskonto"));

// The NOTE a document without VAT prints (owner 2026-10-22): the mandator's «Hinweis ohne MWST», snapshotted on the
// document at composing (invoice.vat_note), printed under the total by the shared pdf/documentSummary, shown in the
// facts block. The text here avoids «MWST» so MV5's «no MWST in the print» stays meaningful.
$mvNoteText = 'Keine Mehrwertsteuer - der Rechnungssteller ist nicht mehrwertsteuerpflichtig.';
$mvSetNote  = function (string $note) use ($wireDi): void {
    $em = $wireDi();
    (new MandatorService($em))->update($em->getRepository(Mandator::class)->theOne(), ['vat_exempt_note' => $note]);
};
$mvSetNote($mvNoteText);
$mvNoteLiable = $service($wireDi())->preview($standardDraft('2026-12-23', '2026-12-23'));   // liable (MV10 ended liable): a text is stored, no note
$mvLiable(false);
$mvNoteDoc = $service($wireDi())->invoice($standardDraft('2026-12-23', '2026-12-23'));
$mvNoteCn  = $service($wireDi())->preview(InvoiceDraft::creditNote($mvDoc->getId(), $mid, day('2026-12-23'), 'CHF', [LineDraft::lumpSum('Gutschrift', chf('10.00'), 'UN', '3400')]));
$mvNoteFee = $service($wireDi())->preview(InvoiceDraft::fee($mid, day('2026-12-23'), 'CHF', chf('20.00'), 'Gebühr', $feeAccount, 'qr', 'dunning', 'mv:note'));
$mvNoteCnVat = $service($wireDi())->preview(InvoiceDraft::creditNote($slDoc->getId(), $mid, day('2026-12-23'), 'CHF', [LineDraft::lumpSum('Gutschrift', chf('10.00'), 'UN', '3400')]));
check('MV12 NOT liable with a text: compose() stores the mandator\'s note on an invoice (invoice.vat_note = the text, getVatNote()); a credit note of a no-VAT invoice takes the CURRENT text; a fee too (no VAT by nature, the issuer\'s sentence still true); a credit note of a VAT invoice (computed WITH VAT) none; liable with the same text: null — the note is the mandator\'s, never the draft\'s',
    $readInvoice($mvNoteDoc->getId())->getVatNote() === $mvNoteText && $db->fetchOne('SELECT vat_note FROM invoice WHERE id = ?', [$mvNoteDoc->getId()]) === $mvNoteText
    && !$mvNoteCn->carriesVat() && $mvNoteCn->getVatNote() === $mvNoteText && !$mvNoteFee->carriesVat() && $mvNoteFee->getVatNote() === $mvNoteText
    && $mvNoteCnVat->carriesVat() && $mvNoteCnVat->getVatNote() === null && $mvNoteLiable->getVatNote() === null
    && !property_exists(InvoiceDraft::class, 'vatNote') && !str_contains(file_get_contents($package . '/src/Invoicing/InvoiceDraft.php'), 'vatNote'));
$service($wireDi())->finalize([$at($mvNoteDoc->getId())]);
$mvNoteFinal = $readInvoice($mvNoteDoc->getId());
$mvSetNote('');
$mvNoteEmpty = $service($wireDi())->preview($standardDraft('2026-12-23', '2026-12-23'));   // not liable, no text
$mvLiable(true);
$mvNotePdf    = \Z77\Module\Debtor\Pdf\InvoicePdf::of($mvNoteFinal, $wireDi())->withoutCompression()->output();
$mvNoVatPdf   = \Z77\Module\Debtor\Pdf\InvoicePdf::render($mvFinal, null)->withoutCompression()->output();
$mvNoteVatPdf = \Z77\Module\Debtor\Pdf\InvoicePdf::render($mvNoteLiable, null)->withoutCompression()->output();
check('MV13 the snapshot (ADR-041 decision 6): the booked document keeps its note after the text was emptied and the switch turned on again (a reprint reads as issued); not liable WITHOUT a text stores null; the PDF prints the note under the total — after «Total CHF», in 8 pt — only when one is stored: none on the earlier no-VAT invoice without a text, none on the VAT preview',
    $readInvoice($mvNoteDoc->getId())->getVatNote() === $mvNoteText && $mvNoteEmpty->getVatNote() === null
    && str_contains($mvNotePdf, 'Rechnungssteller ist nicht mehrwertsteuerpflichtig') && strpos($mvNotePdf, 'Rechnungssteller') > strpos($mvNotePdf, '(Total CHF)')
    && preg_match('/8\.00 Tf[^(]*\([^)]*Rechnungssteller/s', $mvNotePdf) === 1
    && !str_contains($mvNoVatPdf, 'Rechnungssteller') && !str_contains($mvNoteVatPdf, 'Rechnungssteller'));
$mvFactsOf = fn(Invoice $doc) => $renderer->partial('Backend/InvoiceController/_facts', ['document' => $doc, 'bill' => \Z77\Module\Debtor\Invoicing\QrBill::of($doc), 'creditNotes' => [], 'openAmount' => null, 'allocations' => [], 'notices' => [],
    'ledgerKnown' => true, 'states' => ['invoicing' => 'In Fakturierung', 'final' => 'Verbucht'], 'fmt' => static fn(?Money $m) => \Z77\Shared\Money\AmountFormat::of($m), 'actionBase' => '/backend/finance/invoice']);
$mvFactsNote = $mvFactsOf($mvNoteFinal);
$mvFactsVat  = $mvFactsOf($mvNoteLiable);
check('MV14 the facts block of the mask shows the stored note as ONE muted row «MWST» — what was printed; a document with VAT has no such row',
    preg_match('/<span class="be-list__cell be-list__cell--muted">MWST<\/span><span class="be-list__cell be-list__cell--wrap"><span class="be-list__cell--muted">' . preg_quote($mvNoteText, '/') . '<\/span><\/span>/', $mvFactsNote) === 1
    && substr_count($mvFactsNote, '>MWST<') === 1 && !str_contains($mvFactsVat, '>MWST<') && !str_contains($mvFactsVat, 'Rechnungssteller'));

// ── LC. the line code (owner 2026-10-22) ─────────────────────────────────
// The framework STORES a short code per line (the importer fills it from wdv `shop_positions.code`) and
// OFFERS it to the PDF rows (`code`); its own templates do not print it — the override's designer decides.
echo "LC. The line code: draft → document → snapshot, '' → null, 17 characters refused, the editor and the credit note carry it, offered to the PDF rows, not printed\n";
$lcDraft = fn(string $a, string $b, string $c = '') => InvoiceDraft::invoice($mid, day('2026-12-24'), day('2026-12-24'), 'CHF', [
    LineDraft::service('Beratung', '2', 'h', chf('100.00'), 'UN', '3400', code: $a)->beneath(LineDraft::text('Unterlagen', code: $b)),
    LineDraft::lumpSum('Pauschale', chf('10.00'), 'UN', '3400', code: $c),
]);
// The codes of a document's lines, the system's rounding line left out (it never carries one).
$lcCodes = fn(Invoice $d) => array_values(array_map(fn(InvoiceLine $l) => $l->getCode(), array_filter($d->getLines(), fn(InvoiceLine $l) => $l->type() !== LineType::Rounding)));
$lcDoc  = $service($wireDi())->invoice($lcDraft(' LCX-0001 ', 'LCX-0002'));
$lcRows = array_values(array_filter($lineRows($lcDoc->getId()), fn(array $r) => $r['type'] !== 'rounding'));
check('LC1 draft → document: the code stored trimmed on its line (invoice_line.code, getCode()), a text line beneath carries one too; \'\' → null; the preview carries it as well',
    $lcCodes($readInvoice($lcDoc->getId())) === ['LCX-0001', 'LCX-0002', null]
    && array_column($lcRows, 'code') === ['LCX-0001', 'LCX-0002', null]
    && $service($wireDi())->preview($lcDraft('P1', ''))->getLines()[0]->getCode() === 'P1' && $service($wireDi())->preview($lcDraft('P1', ''))->getLines()[1]->getCode() === null);
$lcBefore = $zSnap();
$lcRefused = caught(fn() => $service($wireDi())->invoice($lcDraft(str_repeat('x', 17), '')), InvoiceRefusedException::class);
check('LC2 17 characters refused `line` with a German message («Position 1: der Code hat höchstens 16 Zeichen.»), nothing written; 16 characters (after trimming) pass; the entity guards it once more',
    $lcRefused?->reason === InvoiceRefusedException::LINE && $lcRefused->getMessage() === 'Position 1: der Code hat höchstens 16 Zeichen.' && $zSnap() === $lcBefore
    && $service($wireDi())->preview($lcDraft(' ' . str_repeat('ü', 16) . ' ', ''))->getLines()[0]->getCode() === str_repeat('ü', 16)
    && throws(fn() => new InvoiceLine($lcDoc, 1, LineType::Text, null, 'x', null, null, null, 0, Money::zero('CHF'), null, null, null, null, null, null, ''), \LogicException::class));
$lcRe = $service($wireDi())->reinvoice($lcDoc->getId(), $readInvoice($lcDoc->getId())->getVersion(), $lcDraft('LCX-0003', '', 'LCX-0004'));
$service($wireDi())->finalize([$at($lcDoc->getId())]);
$lcFinal = $readInvoice($lcDoc->getId());
check('LC3 the code is part of the snapshot (ADR-041 decision 6): a re-issue replaces the lines with their codes whole; the booked document keeps them — no setter',
    $lcCodes($lcRe) === ['LCX-0003', null, 'LCX-0004']
    && $lcFinal->isPosted() && $lcCodes($lcFinal) === ['LCX-0003', null, 'LCX-0004'] && !method_exists(InvoiceLine::class, 'setCode'));
// The editor shows the code as the eyebrow above the text (owner 2026-11-12, the order window's shared `partials/rowText`).
$lcHeader = ['contact' => (string) $mid, 'invoice_date' => '2026-12-24', 'service_from' => '2026-12-24', 'price_mode' => 'net'];
$lcEdit   = (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF'))->startFrom($lcRe);
$lcCnForm = (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF', \Z77\Module\Debtor\Entities\InvoiceKind::CreditNote, $lcFinal))->startCreditNote(day('2026-12-24'));
$lcCnPost = (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF', \Z77\Module\Debtor\Entities\InvoiceKind::CreditNote, $lcFinal))->fromPost($lcHeader + ['rows' => $lcCnForm->rows()], $lcFinal);
$lcCn     = $service($wireDi())->invoice($lcCnPost->toDraft());
$lcPosted = (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF'))->fromPost($lcHeader + ['rows' => [['type' => 'text', 'text' => 'Hinweis', 'code' => ' T-9 ']]])->toDraft();
$lcFormTpl = (string) file_get_contents($package . '/res/view/templates/Backend/InvoiceController/form.tpl.php');
$lcRowTpl  = (string) file_get_contents(dirname($package) . '/kernel/shared/res/view/templates/partials/rowText.tpl.php');
$lcLong    = (new \Z77\Module\Debtor\Ui\InvoiceForm('CHF'))->fromPost($lcHeader + ['rows' => [['type' => 'text', 'text' => 'Hinweis', 'code' => str_repeat('x', 17)]]]);
$lcLongDraft = $lcLong->toDraft();
check('LC4 the editor: startFrom() rows carry the code; a posted row\'s `code` reaches the draft; a credit note from the invoice copies its lines\' codes (the form round trip); the mask shows it as the VISIBLE eyebrow through the shared `partials/rowText` (maxlength = CODE_LENGTH, help key `code`) — no hidden input; 17 characters are a row error ON the code field («N Fehler» links `invoice-row-0-code`)',
    array_column($lcEdit->rows(), 'code') === ['LCX-0003', '', 'LCX-0004', ''] && $lcPosted?->lines[0]->code === 'T-9'
    && $lcCn->isCreditNote() && $lcCodes($lcCn) === ['LCX-0003', null, 'LCX-0004']
    && str_contains($lcFormTpl, "partial('partials/rowText', [") && str_contains($lcFormTpl, "'codeLength' => \\Z77\\Module\\Debtor\\Entities\\InvoiceLine::CODE_LENGTH")
    && !str_contains($lcFormTpl, '[code]" value=') && str_contains($lcRowTpl, 'name="<?= e($name) ?>[code]"') && str_contains($lcRowTpl, 'data-help-key="code"')
    && $lcLongDraft === null && $lcLong->rowError(0, 'code') === 'Code: höchstens 16 Zeichen.' && in_array('invoice-row-0-code', $lcLong->invalidIds(), true));
$lcPdf    = \Z77\Module\Debtor\Pdf\InvoicePdf::of($lcFinal, $wireDi())->withoutCompression()->output();
$lcInvTpl = (string) file_get_contents($package . '/res/view/templates/pdf/invoice.tpl.php');
[, $lcFit] = \Z77\Module\Debtor\Pdf\DocumentColumns::table('CHF', [['cells' => ['Beratung', '2', 'h', '100.00', '', '8.1 %', '200.00'], 'eyebrow' => 'LCX-0003']], true);
check('LC5 the PDF: every line row of pdf/invoice hands its code to pdf/table as `eyebrow` (DocumentColumns keeps the key beside the cut cells); the print shows it above the text (owner 2026-11-12)',
    str_contains($lcInvTpl, "'eyebrow' => \$line->getCode(),") && ($lcFit[0]['eyebrow'] ?? null) === 'LCX-0003' && count($lcFit[0]['cells']) === 6
    && str_starts_with($lcPdf, '%PDF') && str_contains($lcPdf, '(Beratung)') && str_contains($lcPdf, '(LCX-0003)'));

// ── O. the booking print of module-order on the REAL ledger (concurrency review 2026-10-16) ──
// order.md «Concurrency review»: the order's booking print (`OrderService::book()`) joins debtor's
// chain in ONE unit of work. module-article and module-order join the installation here — the
// order lines reference article variants (a foreign key), so both migrate.

echo "O. OrderService::book() — booked once, rolled back whole, two processes at once\n";
$packages['Article'] = str_replace('\\', '/', realpath(__DIR__ . '/../packages/module-article'));
$packages['Order']   = str_replace('\\', '/', realpath(__DIR__ . '/../packages/module-order'));
$namespaces = '';
foreach ($packages as $name => $path) {
    $sources     = $name === 'Debtor' ? "'{$overrideRoot}', '{$path}'" : "'{$path}'";
    $namespaces .= "'Z77\\\\Module\\\\{$name}\\\\' => ['sourcePaths' => [{$sources}]],\n";
}
$namespaces .= "'Z77\\\\Shared\\\\' => ['sourcePaths' => ['{$kernelShared}']],\n";
$write('config/vendor/fileFinder.inc.php', "<?php return ['resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'], 'namespaces' => [\n{$namespaces}]];");
$write('config/vendor/moduleManager.inc.php', "<?php return ['modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'debtor', 'modules' => ['vat' => [], 'contact' => [], 'mandator' => [], 'financial' => [], 'debtor' => [], 'article' => [], 'order' => []]];");
@mkdir($base . '/data/framework/order', 0777, true);
copy($packages['Order'] . '/data/framework/order/order_statuses.default.json', $base . '/data/framework/order/order_statuses.json');
$rm($base . '/var/cache');
$wireDi();
[$code, $out] = $run(['command' => 'migrate']);
check('O1 article and order migrate onto the debtor installation (exit 0)' . ($code !== 0 ? ' — ' . trim($out) : ''), $code === 0);

$oService = fn(?\Z77\Module\Article\Stock\StockLedger $stock = null) => new \Z77\Module\Order\Services\OrderService($wireDi(), 'harness', $stock);
// Every priced order line is an article (ADR-043 addendum 2026-10-18) — the former free line «Beratung».
$oEm      = $wireDi();
$oArticle = (new \Z77\Module\Article\Services\ArticleService($oEm, 'harness'))->create(new \Z77\Module\Article\Services\ArticleDraft(
    number: 'B-150', name: 'Beratung', unit: 'h', price: '150.00', priceMode: 'net', validFrom: '2026-01-01', taxCode: 'UN', revenueAccount: '3400',
    productGroup: (int) (new \Z77\Module\Article\Services\ProductGroupService($oEm))->create(new \Z77\Module\Article\Services\ProductGroupDraft('Dienstleistungen'))->getId(),
));
$oVariant = (int) $oEm->getRepository(\Z77\Module\Article\Entities\Variant::class)->defaultOf($oArticle)->getId();
$oNew = function (string $subject) use ($oService, $mid, $oVariant): \Z77\Module\Order\Entities\SalesOrder {
    $svc   = $oService();
    $order = $svc->create(new \Z77\Module\Order\Services\OrderDraft($mid, '2026-12-10', $subject, lines: [
        \Z77\Module\Order\Services\OrderLineDraft::article($oVariant, '2'),
    ]));

    return $oService()->changeStatus((int) $order->getId(), $order->getVersion(), 'scheduled');   // a bookable phase
};
$oRow   = fn(int $id) => $db->fetchAssociative('SELECT status_code, invoice_id, version FROM sales_order WHERE id = ?', [$id]);
$oLog   = fn(int $id) => $db->fetchAllAssociative('SELECT from_code, to_code, change_trigger FROM sales_order_status_change WHERE order_id = ? ORDER BY id', [$id]);
$oSnap  = fn() => [$zSnap(), $db->fetchAllAssociative('SELECT id, status_code, invoice_id, version FROM sales_order ORDER BY id'), $count('sales_order_status_change')];

// O2–O3: one booking print, then the same version again.
$o1      = $oNew('Auftrag O1');
$oJ      = $journalCount();
$oBooked = $oService()->book([['id' => (int) $o1->getId(), 'version' => $o1->getVersion()]], day('2026-12-15'));
$oInv    = $oBooked[0] ?? null;
$oR1     = $oRow((int) $o1->getId());
check('O2 book() («Fakturieren»): ONE issued invoice (ADR-054: in the Faktura-Journal, NOT posted — no journal entry), its gross = the preview total of the order, linked to the order, the order in the default of «closed» (`invoiced` «Fakturiert», owner 2026-10-24 — «Gebucht» comes with «Journal verbuchen»), the log row `booking-print`',
    count($oBooked) === 1 && $stateOf($oInv->getId()) === 'issued' && (int) $oR1['invoice_id'] === $oInv->getId() && $oR1['status_code'] === 'invoiced'
    && array_column($oLog((int) $o1->getId()), 'change_trigger') === ['create', 'status', 'booking-print'] && $oInv->getGrossTotal()->toDecimal() === $wireDi()->getRepository(\Z77\Module\Order\Entities\SalesOrder::class)->find((int) $o1->getId())->getTotalGross()?->toDecimal() && $journalCount() === $oJ
    && $oInv->getSourceType() === 'order' && $oInv->getSourceRef() === (string) $o1->getId());
$oBefore = $oSnap();
check('O3 the SAME selection again (the version the screen showed): a conflict, and nothing written — no second invoice, no number, no journal entry',
    throws(fn() => $oService()->book([['id' => (int) $o1->getId(), 'version' => $o1->getVersion()]], day('2026-12-15')), \Z77\Module\Order\Services\OrderConflictException::class)
    && $oSnap() === $oBefore);
$oFresh = $wireDi()->getRepository(\Z77\Module\Order\Entities\SalesOrder::class)->find((int) $o1->getId());
$oRefused = caught(fn() => $oService()->book([['id' => (int) $o1->getId(), 'version' => $oFresh->getVersion()]], day('2026-12-15')), \Z77\Module\Order\Services\OrderRefusedException::class);
check('O4 with the CURRENT version it is refused already-invoiced (the order carries its invoice) — nothing written',
    $oRefused?->reason === \Z77\Module\Order\Services\OrderRefusedException::ALREADY_INVOICED && $oSnap() === $oBefore);

// O5: a failure at the LAST step inside the unit of work (the stock call) rolls back everything.
$o2 = $oNew('Auftrag O2');
$oThrowing = new class implements \Z77\Module\Article\Stock\StockLedger {
    public function bringTo(\Z77\Module\Article\Stock\StockRequest $request): \Z77\Module\Article\Stock\StockResult
    {
        if (str_starts_with($request->trigger, 'status:') && str_ends_with($request->trigger, '>invoiced')) {
            throw new \RuntimeException('stock refused at the last step (harness)');
        }
        return (new \Z77\Module\Article\Stock\PendingStockLedger())->bringTo($request);
    }
};
$oBefore = $oSnap();
$oFiles  = $archiveFiles();
$oE = caught(fn() => $oService($oThrowing)->book([['id' => (int) $o2->getId(), 'version' => $o2->getVersion()]], day('2026-12-15')), \RuntimeException::class);
check('O5 a failure at the last step (the stock call after the invoice was numbered, stamped and archived) rolls back the WHOLE unit of work: no invoice, no document number, no journal entry, the order unchanged, no log row — and the archive file debtor wrote is removed again (InvoicingService::discardArchived())',
    $oE !== null && $oE->getMessage() === 'stock refused at the last step (harness)' && $oSnap() === $oBefore && $oRow((int) $o2->getId())['status_code'] === 'scheduled'
    && $archiveFiles() === $oFiles);

// O6: two processes book the same order at the same moment.
$o3     = $oNew('Auftrag O3');
$oJ     = $journalCount();
$oInvN  = $count('invoice');
$oProcs = [];
foreach (['w1', 'w2'] as $w) {
    $oProcs[$w] = proc_open([PHP_BINARY, __FILE__, '--order-book-worker', $base, (string) $o3->getId(), (string) $o3->getVersion(), $w], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $oPipes[$w]);
}
$oOut = [];
foreach ($oProcs as $w => $proc) {
    $oOut[$w] = trim((string) stream_get_contents($oPipes[$w][1])) . trim((string) stream_get_contents($oPipes[$w][2]));
    proc_close($proc);
}
$oOk  = array_values(array_filter($oOut, fn($o) => str_starts_with($o, 'ok:')));
$oR3  = $oRow((int) $o3->getId());
check('O6 two processes book the same order at once: exactly ONE issues, the other is refused (conflict — the row lock and the version); one invoice, no journal entry (ADR-054), the order linked to THAT invoice' . (count($oOk) !== 1 ? ' — got ' . json_encode($oOut) : ''),
    count($oOk) === 1 && count(array_filter($oOut, fn($o) => $o === 'conflict')) === 1
    && $count('invoice') === $oInvN + 1 && $journalCount() === $oJ && 'ok:' . $oR3['invoice_id'] === $oOk[0] && $oR3['status_code'] === 'invoiced');

// O7: the order's «Betreffname» travels into the booked invoice (owner 2026-10-21).
$o7 = $oService()->create(new \Z77\Module\Order\Services\OrderDraft($mid, '2026-12-10', 'Umbau Nord', lines: [
    \Z77\Module\Order\Services\OrderLineDraft::article($oVariant, '1'),
], subjectLabel: 'Projekt:'));
$o7 = $oService()->changeStatus((int) $o7->getId(), $o7->getVersion(), 'scheduled');
$o7Inv = $oService()->book([['id' => (int) $o7->getId(), 'version' => $o7->getVersion()]], day('2026-12-15'))[0] ?? null;
check('O7 order → invoice: the order\'s «Betreffname» (stored «Projekt») is the booked invoice\'s, beside «Auftrag N · Umbau Nord» — printed «Projekt: Auftrag N · Umbau Nord»',
    $o7->getSubjectLabel() === 'Projekt' && $o7Inv !== null && $o7Inv->getSubjectLabel() === 'Projekt'
    && $o7Inv->subjectLine() === 'Projekt: Auftrag ' . $o7->documentNumber() . ' · Umbau Nord' && $invoiceRow($o7Inv->getId())['subject_label'] === 'Projekt');

// O8: the order line's code travels into the booked invoice line (owner 2026-10-22).
$o8 = $oService()->create(new \Z77\Module\Order\Services\OrderDraft($mid, '2026-12-10', 'Code', lines: [
    \Z77\Module\Order\Services\OrderLineDraft::article($oVariant, '1', code: ' W-77 '),
    \Z77\Module\Order\Services\OrderLineDraft::text('Danke', code: ''),
]));
$o8 = $oService()->changeStatus((int) $o8->getId(), $o8->getVersion(), 'scheduled');
$o8Inv = $oService()->book([['id' => (int) $o8->getId(), 'version' => $o8->getVersion()]], day('2026-12-15'))[0] ?? null;
check('O8 order → invoice: the order line\'s code (stored trimmed «W-77») is the booked invoice line\'s; a line without one has none',
    array_map(fn($l) => $l->getCode(), $o8->getLines()) === ['W-77', null] && $o8Inv !== null
    && array_column(array_values(array_filter($lineRows($o8Inv->getId()), fn(array $r) => $r['type'] !== 'rounding')), 'code') === ['W-77', null]);

// ── BM. the booking print's result list, ZIP, «Alle per E-Mail senden» (step 3 of the mail plan) ──
// Checkpoint BM: what the section reads from above — Müller ($mid), the editor's draft ($newId),
// the packages section O added; the rest is in the schema and the installation.
$checkpoint->save('BM', $db, $base, ['mid' => $mid, 'newId' => $newId, 'packages' => $packages]);
section_BM:

echo "BM. Booking print result list, ZIP, documents by e-mail through the outbox (step 3 of the mail plan, owner 2026-10-22)\n";
$packages['Mailing'] = str_replace('\\', '/', realpath(__DIR__ . '/../packages/module-mailing'));
$namespaces = '';
foreach ($packages as $name => $path) {
    $sources     = $name === 'Debtor' ? "'{$overrideRoot}', '{$path}'" : "'{$path}'";
    $namespaces .= "'Z77\\\\Module\\\\{$name}\\\\' => ['sourcePaths' => [{$sources}]],\n";
}
$namespaces .= "'Z77\\\\Shared\\\\' => ['sourcePaths' => ['{$kernelShared}']],\n";
$write('config/vendor/fileFinder.inc.php', "<?php return ['resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'], 'namespaces' => [\n{$namespaces}]];");
$write('config/vendor/moduleManager.inc.php', "<?php return ['modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'debtor', 'modules' => ['vat' => [], 'contact' => [], 'mandator' => [], 'financial' => [], 'debtor' => [], 'article' => [], 'order' => [], 'mailing' => []]];");
$rm($base . '/var/cache');
$wireDi();
[$code, $out] = $run(['command' => 'migrate']);
check('BM1 module-mailing migrates onto the installation (mail_outbox)' . ($code !== 0 ? ' — ' . trim($out) : ''), $code === 0 && in_array('mail_outbox', $tables(), true));

/** A request wiring with the e-mail service (the outbox renders the body at queue time). */
$bmRequest = function (array $get, ?array $post = null) use ($useRequest): UnifiedEntityManager {
    $em = $useRequest($get, $post);
    DI::getInstance()->set('EmailService', fn() => new \Z77\Shared\Mail\EmailService(), true);
    return $em;
};
$bmHost = function () {
    return new class {
        use \Z77\Module\Debtor\Ui\InvoiceControllerTrait { finalizeAction as public; bookingResultAction as public; resultActionsAction as public; pdfAllAction as public; zipAction as public; confirmMailAction as public; mailAction as public; editAction as public; confirmDocumentMailAction as public; documentMailAction as public; }
        public array $context = [];
        public object $layoutManager;
        public object $messageService;
        public object $help;
        public ?string $redirectedTo = null;
        public array $bytes = [];
        /** The logged-in backend user «Senden als» reads (`invoiceMailSenders()` below): two identities, id 42 — as T's host. */
        public ?\Z77\Shared\Entities\BackendUser $mailUser = null;
        public function __construct()
        {
            $this->mailUser = new \Z77\Shared\Entities\BackendUser(['username' => 'sachbearbeiter', 'sender_identities' => [
                ['name' => 'Sabine Sachbearbeiter', 'email' => 'sabine@example.ch'],
                ['name' => 'Buchhaltung', 'email' => 'buchhaltung@example.ch'],
            ]]);
            (new \ReflectionProperty(\Z77\Shared\Entities\BackendUser::class, 'id'))->setValue($this->mailUser, 42);
            $this->help = new \Z77\Core\Services\HelpService();
            $this->layoutManager = new class {
                public array $sections = [];
                public function removeSection(string $s): void { unset($this->sections[$s]); }
                public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = $path . '/' . $name; }
            };
            $this->messageService = new class {
                public array $flashes = [];
                public function pushFlashAfterRedirect(string $type, string $message): void { $this->flashes[] = [$type, $message]; }
                public function pushFlash(string $type, string $message): void { $this->flashes[] = [$type, $message, 'in-place']; }
            };
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
        protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
        protected function bytes(string $content, string $filename, string $mimeType, bool $inline = true): \Z77\Core\Http\Response\BytesResponse { $this->bytes = ['content' => $content, 'filename' => $filename, 'mime' => $mimeType, 'inline' => $inline]; return new \Z77\Core\Http\Response\BytesResponse($content, $filename, $mimeType, $inline); }
        private function invoicingService(): InvoicingService { return new InvoicingService($this->em(), 'sachbearbeiter'); }
        private function paymentService(): \Z77\Module\Debtor\Services\PaymentService { return new \Z77\Module\Debtor\Services\PaymentService($this->em(), 'sachbearbeiter'); }
        private function invoiceDunningService(): \Z77\Module\Debtor\Services\DunningService { return new \Z77\Module\Debtor\Services\DunningService($this->em(), 'sachbearbeiter'); }
        private function invoiceMailActor(): string { return 'sachbearbeiter'; }
        private function invoiceMailSenders(): \Z77\Shared\Mail\SenderIdentities { return new \Z77\Shared\Mail\SenderIdentities($this->mailUser); }
    };
};

// Three drafts — two invoices and a credit note — booked in ONE run; the billing e-mail on the documents' snapshot.
$db->executeStatement("UPDATE mandator SET email = 'buero@example.ch'");
$bmMandator = \Z77\Module\Debtor\Services\Creditor::mandator($wireDi());
$bmX  = $service($wireDi())->invoice($withTarget('qr', '2026-08-03'));
$bmY  = $service($wireDi())->invoice($withTarget('qr', '2026-08-04'));
$bmCN = $service($wireDi())->invoice(InvoiceDraft::creditNote($newId, $mid, day('2026-08-05'), 'CHF', [LineDraft::lumpSum('Gutschrift', chf('50.00'), 'UN', '3400')]));
$db->executeStatement("UPDATE invoice SET addr_email = 'kunde@example.ch', language = 'en' WHERE id = ?", [$bmX->getId()]);
$db->executeStatement("UPDATE invoice SET addr_email = '' WHERE id = ?", [$bmY->getId()]);
$db->executeStatement("UPDATE invoice SET addr_email = 'gutschrift@example.ch', language = 'de' WHERE id = ?", [$bmCN->getId()]);
$bmPairs = array_map(fn(int $id) => $id . ':' . $invoiceRow($id)['version'], [$bmX->getId(), $bmY->getId(), $bmCN->getId()]);
$bmRequest([], ['doc' => $bmPairs]);
$host = $bmHost();
$host->finalizeAction();
$bmIds = [$bmX->getId(), $bmY->getId(), $bmCN->getId()];
$bmNum = array_map(fn(int $id) => (int) $invoiceRow($id)['number'], $bmIds);
check('BM2 «Fakturieren» of drafts (two invoices and a credit note) answers a 303 to the RESULT LIST of exactly these three (`booking-result?ids=` in number order) — no PDF; all three issued, in the Faktura-Journal (ADR-054)',
    array_map($stateOf, $bmIds) === ['issued', 'issued', 'issued'] && $host->bytes === []
    && $host->redirectedTo === '/backend/finance/invoice/booking-result?ids=' . rawurlencode(implode(',', $bmIds)));

$bmIdList = implode(',', $bmIds);
$bmDraft = $service($wireDi())->invoice($withTarget('qr', '2026-08-06'));   // stays a draft
$bmRequest(['ids' => $bmIdList . ',abc,' . $bmDraft->getId() . ',999999', 'back' => 'https://evil.example/x']);
$host = $bmHost();
$host->bookingResultAction();
$bmList = $renderMain($host);
check('BM3 the result list: exactly the ISSUED documents of `ids` (junk, a draft, an unknown id left out), in number order; per row number, customer, total, the billing e-mail of the SNAPSHOT or a muted «keine E-Mail-Adresse», the row ⋮ (result-actions: «PDF öffnen», «Erneut senden …» — owner 2026-10-23, BM18); an outside `back` is dropped',
    array_map(fn($d) => (int) $d->getId(), $host->context['documents']) === $bmIds && $host->context['back'] === ''
    && $host->layoutManager->sections['main'] === ['Backend/InvoiceController/bookingResult']
    && str_contains($bmList, 'kunde@example.ch') && str_contains($bmList, 'gutschrift@example.ch') && str_contains($bmList, '<span class="be-list__cell--muted">keine E-Mail-Adresse</span>')
    && str_contains($bmList, 'data-menu-open="/backend/finance/invoice/result-actions?id=' . $bmX->getId() . '&amp;ids=') && str_contains($bmList, 'Gutschrift ' . $bmNum[2])
    && !str_contains($bmList, 'https://evil'));
check('BM4 the header actions are plain links of the run: «Alle per E-Mail senden …» (the confirmation), «Alle als ein PDF» (new tab), «Alle als ZIP», «Zur Liste «Fakturiert»» — no form, no script needed',
    str_contains($bmList, 'href="/backend/finance/invoice/confirm-mail?ids=' . rawurlencode($bmIdList) . '"')
    && str_contains($bmList, 'href="/backend/finance/invoice/pdf-all?ids=' . rawurlencode($bmIdList) . '" target="_blank"') && str_contains($bmList, 'href="/backend/finance/invoice/zip?ids=' . rawurlencode($bmIdList) . '"')
    && str_contains($bmList, 'Alle per E-Mail senden …') && str_contains($bmList, 'Zur Liste «Fakturiert»') && !str_contains($bmList, '<form'));
$bmRequest(['ids' => $bmIdList, 'back' => '/backend/order/order/list?view=invoiced']);
$host = $bmHost();
$host->bookingResultAction();
check('BM4b a local backend `back` (module-order passes «Fakturiert») is kept and offered as «Zurück»', $host->context['back'] === '/backend/order/order/list?view=invoiced' && str_contains($renderMain($host), 'href="/backend/order/order/list?view=invoiced">Zurück</a>'));

$bmTmpBefore = count(glob(sys_get_temp_dir() . '/z77zip*') ?: []);
$bmRequest(['ids' => $bmIdList]);
$host = $bmHost();
$host->zipAction();
$bmZipFile = $base . '/bm.zip';
file_put_contents($bmZipFile, $host->bytes['content'] ?? '');
$bmZip     = new \ZipArchive();
$bmEntries = [];
$bmAllPdf  = true;
if ($bmZip->open($bmZipFile) === true) {
    for ($i = 0; $i < $bmZip->numFiles; $i++) {
        $bmEntries[] = $bmZip->getNameIndex($i);
        $bmAllPdf    = $bmAllPdf && str_starts_with((string) $bmZip->getFromIndex($i), '%PDF-');
    }
    $bmZip->close();
}
check('BM5 «Alle als ZIP»: one ZIP (application/zip, a download) of EXACTLY the three PDFs named by number, each a PDF; the temp file is gone',
    ($host->bytes['mime'] ?? '') === 'application/zip' && ($host->bytes['inline'] ?? true) === false
    && $host->bytes['filename'] === 'belege-' . $bmNum[0] . '-bis-' . $bmNum[2] . '.zip'
    && $bmEntries === ['rechnung-' . $bmNum[0] . '.pdf', 'rechnung-' . $bmNum[1] . '.pdf', 'gutschrift-' . $bmNum[2] . '.pdf'] && $bmAllPdf
    && count(glob(sys_get_temp_dir() . '/z77zip*') ?: []) === $bmTmpBefore, json_encode($bmEntries));
$host = $bmHost();
$host->pdfAllAction();
$bmArchived = array_map(fn(int $id) => (string) file_get_contents($base . '/' . $db->fetchOne('SELECT file_path FROM invoice_revision WHERE invoice_id = ? AND revision = 1', [$id])), $bmIds);
check('BM6 «Alle als ein PDF»: the combined PDF of the run (the former booking-print answer — the owner prints too) — since ADR-054 the ARCHIVED files joined page for page (PdfConcat), nothing re-rendered',
    ($host->bytes['mime'] ?? '') === 'application/pdf' && $host->bytes['filename'] === 'dokumente-' . $bmNum[0] . '-bis-' . $bmNum[2] . '.pdf' && str_starts_with($host->bytes['content'], '%PDF-')
    && $host->bytes['content'] === \Z77\Shared\Pdf\PdfConcat::of($bmArchived, 'Dokumente ' . $bmNum[0] . ' bis ' . $bmNum[2]));

$bmRequest(['ids' => $bmIdList]);
$host = $bmHost();
$host->confirmMailAction();
$bmConfirm = $renderMain($host);
$bmSender  = $bmMandator?->getName() ?? '';
check('BM7 the confirmation names who gets a mail («Senden als»: the user\'s two identities, the first preselected) (2: the invoice in ENGLISH — its snapshot language —, the credit note in German, each with the subject of its kind) and who is SKIPPED (1, «keine E-Mail-Adresse»); one #[Csrf] form posting the ids',
    count($host->context['send']) === 2 && count($host->context['skip']) === 1 && $host->context['skip'][0]['reason'] === 'keine E-Mail-Adresse'
    && $host->context['send'][0]['mail']['to'] === 'kunde@example.ch' && $host->context['send'][0]['mail']['language'] === 'en'
    && $host->context['send'][0]['mail']['subject'] === rtrim('Invoice ' . $bmNum[0] . ($bmSender !== '' ? ' · ' . $bmSender : ''))
    && $host->context['send'][1]['mail']['subject'] === rtrim('Gutschrift ' . $bmNum[2] . ($bmSender !== '' ? ' · ' . $bmSender : ''))
    && str_contains($bmConfirm, 'action="/backend/finance/invoice/mail"') && str_contains($bmConfirm, 'name="csrf_token"') && str_contains($bmConfirm, 'name="ids" value="' . e($bmIdList) . '"')
    && str_contains($bmConfirm, '2 E-Mails senden') && str_contains($bmConfirm, 'Rechnung ' . $bmNum[1] . ' (keine E-Mail-Adresse)')
    && str_contains($bmConfirm, '<select id="sender-identity" name="sender">') && str_contains($bmConfirm, '<option value="0" selected>Sabine Sachbearbeiter &lt;sabine@example.ch&gt;</option>')
    && str_contains($bmConfirm, '<option value="1">Buchhaltung &lt;buchhaltung@example.ch&gt;</option>'),
    json_encode(array_map(fn($s) => $s['mail'], $host->context['send'])));
$bmHelpBlock = $host->help->render();
check('BM7h HELP-INHERIT-001: the confirmation has no help of its own and shows the result list\'s (the screen it comes from): «Hilfe: Fakturiert», marked inherited, the trigger not in a toolbar, the result list\'s topic and text («Alle per E-Mail senden …»)',
    $host->help->has() && $host->help->isInherited() && $host->help->title() === 'Hilfe: Fakturiert' && !$host->help->inToolbar()
    && $host->help->topicId() === \Z77\Core\Services\HelpService::topicIdFor('Backend/InvoiceController/bookingResult.help', 'Z77\\Module\\Debtor')
    && str_contains($bmHelpBlock, ' data-help-inherited') && str_contains($bmHelpBlock, 'Alle per E-Mail senden …'),
    $host->help->title());

$bmRequest([], ['ids' => $bmIdList, 'sender' => '1']);
$host = $bmHost();
$host->mailAction();
$bmRows = $db->fetchAllAssociative('SELECT * FROM mail_outbox WHERE source LIKE ? ORDER BY id', ['invoice:%']);
check('BM8 «per E-Mail senden» queues ONE outbox mail per document with an address — two rows in ONE batch, source invoice:<id>, the attachment by reference invoice-pdf:<id>, the language, the CHOSEN identity (index 1 «Buchhaltung», user 42) as sender — no mandator Reply-To any more (owner 2026-10-23); the one without an address is skipped, not failed; the job is queued; back to the result list with the flash',
    count($bmRows) === 2 && $bmRows[0]['batch_id'] === $bmRows[1]['batch_id'] && strlen($bmRows[0]['batch_id']) === 32
    && array_column($bmRows, 'source') === ['invoice:' . $bmX->getId(), 'invoice:' . $bmCN->getId()]
    && json_decode($bmRows[0]['attachments'], true) === ['invoice-pdf:' . $bmX->getId() . '@1'] && array_column($bmRows, 'language') === ['en', 'de']
    && array_column($bmRows, 'recipient_email') === ['kunde@example.ch', 'gutschrift@example.ch'] && array_column($bmRows, 'state') === ['queued', 'queued']
    && $bmRows[0]['reply_to'] === '' && $bmRows[0]['created_by'] === 'sachbearbeiter'
    && array_column($bmRows, 'sender_email') === ['buchhaltung@example.ch', 'buchhaltung@example.ch'] && array_column($bmRows, 'sender_name') === ['Buchhaltung', 'Buchhaltung']
    && array_map('intval', array_column($bmRows, 'sender_user_id')) === [42, 42]
    && (new \Z77\Shared\Jobs\JobQueue($wireDi()))->hasOpenEntry('mail-outbox')
    && $host->redirectedTo === '/backend/finance/invoice/booking-result?ids=' . rawurlencode($bmIdList)
    && $host->messageService->flashes[0][0] === 'success' && str_contains($host->messageService->flashes[0][1], '2 E-Mails') && str_contains($host->messageService->flashes[0][1], 'Rechnung ' . $bmNum[1]),
    json_encode(array_map(fn($r) => [$r['source'], $r['attachments'], $r['language'], $r['reply_to'], $r['sender_name'], $r['sender_email'], $r['sender_user_id']], $bmRows)));
check('BM9 the stored mail follows the E-Mail-Standard (owner 2026-11-13): the bold fact line «Invoice <nr> · CHF … · payable by <due>», the greeting ({briefanrede} — English: «Hello»), the neutral text, the closing block with the CHOSEN identity (name, e-mail) in the mail\'s language — no signature in the text; the credit note in German',
    str_contains($bmRows[0]['html_body'], 'font-weight:bold;">Invoice ' . $bmNum[0] . ' · CHF ') && str_contains($bmRows[0]['html_body'], ' · payable by ' . $readInvoice($bmX->getId())->getDueDate()->format('d.m.Y') . '</p>')
    && str_contains($bmRows[0]['html_body'], '<p style="margin:0 0 14px;">Hello</p>') && str_contains($bmRows[0]['html_body'], 'Invoice ' . $bmNum[0] . ' is attached as a PDF, with the QR payment slip.')
    && str_contains($bmRows[1]['html_body'], 'Die Gutschrift ' . $bmNum[2] . ' liegt als PDF bei.') && $bmRows[0]['template'] === 'Z77\\Shared:emails/documentMail'
    && str_contains($bmRows[0]['html_body'], 'This message was generated automatically. Questions are gladly answered by:<br><strong style="color:#222222;">Buchhaltung</strong><br>buchhaltung@example.ch</p>')
    && str_contains($bmRows[1]['html_body'], 'Diese Nachricht wurde maschinell erstellt. Fragen beantwortet gerne:<br><strong style="color:#222222;">Buchhaltung</strong>')
    && !str_contains($bmRows[0]['html_body'], 'Kind regards') && !str_contains($bmRows[1]['html_body'], 'Freundliche Grüsse'));

$bmProviders = \Z77\Module\Mailing\Attachments\AttachmentProviders::fromModules(DI::getModuleManager());
$bmAttachment = $bmProviders->resolve('invoice-pdf:' . $bmX->getId());
check('BM10 the provider `invoice-pdf` (registered by module-debtor under mailAttachments): accepts an ISSUED document (issued or posted — a draft, junk, an unknown id refused at queue time), resolves the ARCHIVED PDF at send time (ADR-054: the file «Fakturieren» stored, byte for byte) — named by number',
    $bmProviders->has('invoice-pdf') && $bmProviders->refusal('invoice-pdf:' . $bmX->getId()) === null
    && $bmProviders->refusal('invoice-pdf:' . $bmDraft->getId()) !== null && $bmProviders->refusal('invoice-pdf:abc') !== null && $bmProviders->refusal('invoice-pdf:999999') !== null
    && $bmAttachment->filename === 'rechnung-' . $bmNum[0] . '.pdf' && $bmAttachment->mimeType === 'application/pdf' && str_starts_with($bmAttachment->bytes, '%PDF-')
    && $bmAttachment->bytes === $bmArchived[0]);

$bmRequest(['ids' => $bmIdList]);
$host = $bmHost();
$host->bookingResultAction();
$bmList2 = $renderMain($host);
$db->executeStatement("UPDATE mail_outbox SET state = 'sent', sent_at = '2026-08-06 09:15:00' WHERE source = ?", ['invoice:' . $bmX->getId()]);
$bmRequest(['id' => (string) $bmX->getId()]);
$host = $bmHost();
$host->editAction();
$bmMask = $renderMain($host);
$bmBatch = (string) ($bmRows[0]['batch_id'] ?? '');
check('BM11 the history: the result list shows «im Postausgang» per row and — since 2026-10-23 (owner) — the band «Alle im Postausgang — Versand 10 pro Minute» (the pace from the outbox setting) with «Postausgang ansehen» = THIS batch, no second «Alle per E-Mail senden …»; the document\'s mask shows «per E-Mail an … gesendet am …» from the outbox source invoice:<id> (read-only)',
    str_contains($bmList2, 'E-Mail an kunde@example.ch im Postausgang seit') && str_contains($bmList2, '<span>Alle im Postausgang, Versand 10 pro Minute</span>')
    && str_contains($bmList2, 'href="' . e(\Z77\Module\Mailing\Ui\OutboxListing::batchUrl($bmBatch)) . '">Postausgang ansehen</a>') && !str_contains($bmList2, 'Alle per E-Mail senden')
    && str_contains($bmMask, 'per E-Mail an kunde@example.ch gesendet am 06.08.2026 09:15'), strip_tags($bmList2));

// The mail kind: subject and text per language, the operator's record over the module's seed.
$bmEm    = $bmRequest([]);
$bmMail  = new \Z77\Shared\Mail\EmailService();
$bmVals  = ['nummer' => '26080001', 'betrag' => 'CHF 10.00', 'faellig' => '01.09.2026', 'absender' => 'Muster AG', 'kunde' => "A\r\nB"];
$bmFr    = $bmMail->documentMail('invoice', 'fr', $bmVals);
$bmSetting = new \Z77\Shared\Entities\EmailDocumentSetting(['kind' => 'invoice', 'subjects' => ['de' => 'Ihre Rechnung {nummer} für {kunde}', 'en' => ''], 'bodies' => ['de' => 'Text {betrag}', 'en' => 'English {betrag}']]);
$bmEm->persist($bmSetting);
$bmEm->flush();
$bmOver  = $bmMail->documentMail('invoice', 'en', $bmVals);
$bmSetting->setActive(false);
$bmEm->persist($bmSetting);
$bmEm->flush();
$bmDormant = $bmMail->documentMail('invoice', 'de', $bmVals);
$bmEm->remove($bmSetting);
$bmEm->flush();
check('BM12 the mail kind resolves per language with placeholders: a language without text falls back to German (fr → de); an ACTIVE record of Service › E-Mail › Beleg-Mails wins completely (its empty en subject → its German), line breaks of a value flattened in the subject; a dormant record is ignored; an undeclared kind throws',
    $bmFr['language'] === 'de' && $bmFr['subject'] === 'Rechnung 26080001 · Muster AG' && str_contains($bmFr['facts'], 'CHF 10.00') && str_contains($bmFr['facts'], '01.09.2026') && str_contains($bmFr['body'], 'Die Rechnung 26080001 liegt als PDF bei')
    && $bmOver === ['subject' => 'Ihre Rechnung 26080001 für A B', 'facts' => 'Rechnung 26080001 · CHF 10.00 · zahlbar bis 01.09.2026', 'body' => 'Text CHF 10.00', 'language' => 'de']
    && $bmDormant['subject'] === 'Rechnung 26080001 · Muster AG'
    && throws(fn() => $bmMail->documentMail('newsletter', 'de', []), \InvalidArgumentException::class),
    json_encode([$bmFr, $bmOver, $bmDormant], JSON_UNESCAPED_UNICODE));
$bmKinds = \Z77\Shared\Mail\DocumentMailKinds::fromModules(DI::getModuleManager());
$bmBad   = new \Z77\Shared\Entities\EmailDocumentSetting(['kind' => 'invoice', 'subjects' => ['de' => "Zeile\nZwei"], 'bodies' => ['de' => '']]);
$bmVal   = new \Z77\Shared\Validators\EmailDocumentSettingValidator($bmBad);
check('BM13 the kinds are declared by the modules (debtor: invoice, invoice-replacement (ADR-054 step 8), credit-note, dunning; order: quote, order-confirmation, delivery-note — prepared), each in de + en; the editor\'s validator refuses a subject with a line break and a missing German text',
    array_keys($bmKinds->all()) === ['invoice', 'invoice-replacement', 'credit-note', 'dunning', 'quote', 'order-confirmation', 'delivery-note'] && $bmKinds->languages('credit-note') === ['de', 'en']
    && !$bmVal->isValid() && $bmVal->hasFieldError('subjects') && $bmVal->hasFieldError('bodies'));

// «Senden als» refusals (owner 2026-10-23): no identity, a foreign index — the server decides (Rule 7).
$bmCountRows = fn(): int => (int) $db->fetchOne('SELECT COUNT(*) FROM mail_outbox');
$bmBefore    = $bmCountRows();
// Both documents are covered now (X sent, CN queued); the confirmation would offer nothing. A
// CANCELLED mail counts as not sent (owner 2026-10-23) — cancelled for BM14–BM16, restored after.
$bmStates = $db->fetchAllKeyValue("SELECT id, state FROM mail_outbox WHERE source LIKE 'invoice:%'");
$db->executeStatement("UPDATE mail_outbox SET state = 'cancelled' WHERE source LIKE 'invoice:%'");
$bmRequest(['ids' => $bmIdList]);
$host = $bmHost();
$host->mailUser = new \Z77\Shared\Entities\BackendUser(['username' => 'neu']);
$host->confirmMailAction();
$bmNone = $renderMain($host);
check('BM14 a user WITHOUT identity: the confirmation shows «Erfasse zuerst eine E-Mail an deinem User.» and NO send button, no «Senden als» field',
    str_contains($bmNone, 'Erfasse zuerst eine E-Mail an deinem User.') && !str_contains($bmNone, 'E-Mails senden') && !str_contains($bmNone, 'type="submit"') && !str_contains($bmNone, 'name="sender"'), strip_tags($bmNone));
$bmRequest([], ['ids' => $bmIdList, 'sender' => '0']);
$host = $bmHost();
$host->mailUser = new \Z77\Shared\Entities\BackendUser(['username' => 'neu']);
$host->mailAction();
$bmFlashNone = $host->messageService->flashes[0] ?? [];
$bmRequest([], ['ids' => $bmIdList, 'sender' => '5']);
$host = $bmHost();
$host->mailAction();
$bmFlashForeign = $host->messageService->flashes[0] ?? [];
$bmRequest([], ['ids' => $bmIdList, 'sender' => 'x']);
$host = $bmHost();
$host->mailAction();
check('BM15 … and the POST refuses server-side: without identity («Erfasse zuerst …»), with an index that is not one of the user\'s (5, junk) — nothing queued, back to the result list',
    $bmCountRows() === $bmBefore && ($bmFlashNone[0] ?? '') === 'error' && str_contains($bmFlashNone[1] ?? '', 'Erfasse zuerst eine E-Mail an deinem User.')
    && ($bmFlashForeign[0] ?? '') === 'error' && str_contains($bmFlashForeign[1] ?? '', 'gehört nicht zu deinem User') && ($host->messageService->flashes[0][0] ?? '') === 'error'
    && $host->redirectedTo === '/backend/finance/invoice/booking-result?ids=' . rawurlencode($bmIdList), json_encode([$bmFlashNone, $bmFlashForeign]));
$bmRequest(['ids' => $bmIdList]);
$host = $bmHost();
$host->mailUser = new \Z77\Shared\Entities\BackendUser(['username' => 'eins', 'sender_identities' => [['name' => 'Anna', 'email' => 'anna@example.ch']]]);
$host->confirmMailAction();
$bmOne = $renderMain($host);
check('BM16 exactly one identity: shown read-only with its index as a hidden field, the button there',
    str_contains($bmOne, 'Anna &lt;anna@example.ch&gt;') && str_contains($bmOne, '<input type="hidden" name="sender" value="0">') && !str_contains($bmOne, '<select id="sender-identity"') && str_contains($bmOne, '2 E-Mails senden'));
foreach ($bmStates as $bmRowId => $bmState) {
    $db->executeStatement('UPDATE mail_outbox SET state = ? WHERE id = ?', [$bmState, $bmRowId]);
}
// An operator's own text may still sign (the placeholders stay available); the seeds no longer do.
$bmSigKinds = new \Z77\Shared\Mail\DocumentMailKinds(['own-kind' => [
    'label' => 'Eigene', 'subject' => ['de' => 'R {nummer}'], 'facts' => ['de' => 'Rechnung {nummer} · Termin {termin} · {betrag} · Ref {unbekannt}'],
    'body' => ['de' => "{briefanrede}\n\nText\n\nFreundliche Grüsse\n{anzeigename}\n{absender}"],
]]);
$bmAnz  = $bmMail->documentMail('own-kind', 'de', $bmVals + ['anzeigename' => 'Max Muster', 'briefanrede' => 'Liebe Lulu', 'termin' => ''], $bmSigKinds);
$bmAnz0 = $bmMail->documentMail('own-kind', 'de', $bmVals + ['anzeigename' => '', 'briefanrede' => 'Guten Tag', 'termin' => '20.11.2026'], $bmSigKinds);
check('BM17 {anzeigename} (owner 2026-10-23) in an operator\'s own text: «Freundliche Grüsse / Max Muster / Muster AG»; empty, its own line disappears; the fact line (2026-11-13) drops a « · » segment whose placeholders all came back empty («Termin {termin}»), keeps an unknown placeholder as written; {anzeigename} and {briefanrede} are declared for debtor\'s and order\'s kinds',
    str_ends_with($bmAnz['body'], "Freundliche Grüsse\nMax Muster\nMuster AG") && str_ends_with($bmAnz0['body'], "Freundliche Grüsse\nMuster AG") && str_starts_with($bmAnz['body'], "Liebe Lulu\n\nText")
    && $bmAnz['facts'] === 'Rechnung 26080001 · CHF 10.00 · Ref {unbekannt}' && $bmAnz0['facts'] === 'Rechnung 26080001 · Termin 20.11.2026 · CHF 10.00 · Ref {unbekannt}'
    && isset($bmKinds->get('invoice')['placeholders']['anzeigename'], $bmKinds->get('credit-note')['placeholders']['anzeigename'], $bmKinds->get('quote')['placeholders']['anzeigename'])
    && isset($bmKinds->get('invoice')['placeholders']['briefanrede'], $bmKinds->get('dunning')['placeholders']['briefanrede'], $bmKinds->get('delivery-note')['placeholders']['briefanrede']),
    json_encode([$bmAnz, $bmAnz0], JSON_UNESCAPED_UNICODE));
// {briefanrede} of an invoice: the address snapshot's Briefanrede (`addr_letter_salutation`, Version20261113150000),
// else «Guten Tag <Anrede> <Name>» in German; the fact line of the seed; no signature in the text.
$bmCnAddr = $db->fetchAssociative('SELECT addr_salutation, addr_title, addr_name FROM invoice WHERE id = ?', [$bmCN->getId()]);
$db->executeStatement("UPDATE invoice SET addr_salutation = 'Frau', addr_title = '', addr_name = 'Kunde', addr_letter_salutation = '' WHERE id = ?", [$bmCN->getId()]);
$bmCnDoc = $readInvoice($bmCN->getId());
$bmGreetDefault = (new \Z77\Module\Debtor\Mail\InvoiceMails($bmRequest([])))->compose($bmCnDoc, new \Z77\Shared\Mail\SenderIdentity('Max Muster', 'max@example.ch'));
$db->executeStatement("UPDATE invoice SET addr_letter_salutation = 'Sehr geehrte Frau Kunde' WHERE id = ?", [$bmCN->getId()]);
$bmCnDoc = $readInvoice($bmCN->getId());
$bmGreetOwn = (new \Z77\Module\Debtor\Mail\InvoiceMails($bmRequest([])))->compose($bmCnDoc, new \Z77\Shared\Mail\SenderIdentity('Max Muster', 'max@example.ch'));
$db->executeStatement("UPDATE invoice SET addr_salutation = ?, addr_title = ?, addr_name = ?, addr_letter_salutation = '' WHERE id = ?", [$bmCnAddr['addr_salutation'], $bmCnAddr['addr_title'], $bmCnAddr['addr_name'], $bmCN->getId()]);
check('BM17b {briefanrede} of a document: empty → «Guten Tag Frau Kunde»; the snapshot\'s Briefanrede wins («Sehr geehrte Frau Kunde»); the credit note\'s fact line «Gutschrift <nr> · CHF …»',
    str_starts_with($bmGreetDefault['body'], "Guten Tag Frau Kunde\n\nDie Gutschrift " . $bmNum[2]) && str_starts_with($bmGreetOwn['body'], "Sehr geehrte Frau Kunde\n\n")
    && preg_match('/^Gutschrift ' . $bmNum[2] . ' · CHF \S+$/u', $bmGreetOwn['facts']) === 1,
    json_encode([$bmGreetDefault, $bmGreetOwn], JSON_UNESCAPED_UNICODE));

// After sending it feels finished (owner 2026-10-23): what is covered is not sent again, the band
// says what waits / went out, «Erneut senden …» per row is the deliberate second mail.
$bmResult = function () use ($bmRequest, $bmHost, $bmIdList, $renderMain): array {
    $bmRequest(['ids' => $bmIdList]);
    $h = $bmHost();
    $h->bookingResultAction();
    return [$h, $renderMain($h)];
};
$bmConfirmOf = function (array $get) use ($bmRequest, $bmHost, $renderMain): array {
    $bmRequest($get);
    $h = $bmHost();
    $h->confirmMailAction();
    return [$h, $h->redirectedTo === null ? $renderMain($h) : ''];
};
$bmPost = function (array $post) use ($bmRequest, $bmHost) {
    $bmRequest([], $post);
    $h = $bmHost();
    $h->mailAction();
    return $h;
};
$bmResendHref = fn(int $id): string => 'href="' . e('/backend/finance/invoice/confirm-mail?' . http_build_query(['ids' => $bmIdList]) . '&resend=' . $id) . '"';
$bmMenu = function (int $id) use ($bmRequest, $bmHost, $bmIdList, $renderMain): string {
    $bmRequest(['ids' => $bmIdList, 'id' => (string) $id]);
    $h = $bmHost();
    $h->resultActionsAction();
    return $renderMain($h);
};
[$host, $bmL] = $bmResult();
check('BM18 the result list after sending (X sent, the credit note waiting): the band «1 E-Mail im Postausgang — Versand 10 pro Minute · 1 versendet» with «Postausgang ansehen» (the batch); NO «Alle per E-Mail senden …» (all covered); «Erneut senden …» in the row ⋮ (result-actions, owner 2026-10-23) of the two mailed rows, not of the one without an address',
    $host->context['status']['unsent'] === 0 && $host->context['status']['waiting'] === 1 && $host->context['status']['sent'] === 1 && $host->context['status']['batch'] === $bmBatch
    && str_contains($bmL, '<span>1 E-Mail im Postausgang, Versand 10 pro Minute · 1 versendet</span>') && !str_contains($bmL, 'Alle per E-Mail senden')
    && substr_count($bmL, '/result-actions?id=') === 3 && !str_contains($bmL, 'resend=')
    && str_contains($bmMenu($bmX->getId()), $bmResendHref($bmX->getId()) . '>') && str_contains($bmMenu($bmCN->getId()), $bmResendHref($bmCN->getId()))
    && str_contains($bmMenu($bmY->getId()), 'PDF öffnen') && !str_contains($bmMenu($bmY->getId()), 'resend='),
    strip_tags($bmL));

$bmBefore = $bmCountRows();
[$host, $bmC] = $bmConfirmOf(['ids' => $bmIdList]);
$bmDone = array_map(fn($d) => (int) $d->getId(), $host->context['done']);
$host = $bmPost(['ids' => $bmIdList, 'sender' => '0']);
check('BM19 … the confirmation applies the SAME rule: nothing to send, both listed «Bereits versendet oder im Postausgang», no send button; the POST re-reads the outbox (Rule 7) — nothing queued, an info flash, back to the list',
    $host->redirectedTo === '/backend/finance/invoice/booking-result?ids=' . rawurlencode($bmIdList) && $bmCountRows() === $bmBefore
    && ($host->messageService->flashes[0][0] ?? '') === 'info' && str_contains($host->messageService->flashes[0][1] ?? '', 'Nichts eingereiht: Alle Dokumente mit E-Mail-Adresse sind bereits versendet oder im Postausgang')
    && $bmDone === [$bmX->getId(), $bmCN->getId()] && str_contains($bmC, 'Bereits versendet oder im Postausgang, nicht nochmals: Rechnung ' . $bmNum[0] . ', Gutschrift ' . $bmNum[2])
    && !str_contains($bmC, 'type="submit"'), json_encode($host->messageService->flashes, JSON_UNESCAPED_UNICODE));

// The credit note's mail fails: a failed mail counts as NOT sent.
$db->executeStatement("UPDATE mail_outbox SET state = 'failed', last_error = '550 unknown' WHERE source = ?", ['invoice:' . $bmCN->getId()]);
[$host, $bmL] = $bmResult();
$bmLAgain = $bmL;
[$host, $bmC] = $bmConfirmOf(['ids' => $bmIdList]);
$bmSendIds = array_map(fn($s) => (int) $s['document']->getId(), $host->context['send']);
$bmMaxId   = (int) $db->fetchOne('SELECT MAX(id) FROM mail_outbox');
$host = $bmPost(['ids' => $bmIdList, 'sender' => '0']);
$bmNew = $db->fetchAllAssociative('SELECT * FROM mail_outbox WHERE id > ? ORDER BY id', [$bmMaxId]);
[$h2, $bmL2] = $bmResult();
check('BM20 a FAILED mail counts as not sent: the list offers «Alle per E-Mail senden …» again («1 E-Mail versendet · 1 noch nicht gesendet»), the confirmation only the credit note, the POST queues ONE new mail for it in a NEW batch — the flash «1 E-Mail im Postausgang — Versand 10 pro Minute … Bereits versendet oder im Postausgang: Rechnung …»; the band then links that newest batch',
    str_contains($bmLAgain, 'Alle per E-Mail senden …') && str_contains($bmLAgain, '1 E-Mail versendet · 1 noch nicht gesendet')
    && $bmSendIds === [$bmCN->getId()] && count($bmNew) === 1 && $bmNew[0]['source'] === 'invoice:' . $bmCN->getId() && $bmNew[0]['batch_id'] !== $bmBatch
    && str_contains($host->messageService->flashes[0][1] ?? '', '1 E-Mail im Postausgang, Versand 10 pro Minute.') && str_contains($host->messageService->flashes[0][1] ?? '', 'Bereits versendet oder im Postausgang: Rechnung ' . $bmNum[0])
    && str_contains($bmL2, e(\Z77\Module\Mailing\Ui\OutboxListing::batchUrl((string) ($bmNew[0]['batch_id'] ?? '')))) && !str_contains($bmL2, 'Alle per E-Mail senden'),
    json_encode([$host->messageService->flashes, count($bmNew), strip_tags($bmLAgain)], JSON_UNESCAPED_UNICODE));

[$host, $bmR] = $bmConfirmOf(['ids' => $bmIdList, 'resend' => (string) $bmX->getId()]);
$bmResendCtx = [count($host->context['send']), $host->context['resend'], $host->context['done']];
$bmBefore = $bmCountRows();
$host = $bmPost(['ids' => $bmIdList, 'resend' => (string) $bmX->getId(), 'sender' => '1']);
$bmResent = $db->fetchAssociative('SELECT * FROM mail_outbox ORDER BY id DESC LIMIT 1');
check('BM21 «Erneut senden …» (the row icon): the confirmation for that ONE document although it was sent — «Erneut per E-Mail senden», the posted `resend`, «Senden als» with both identities, the button «Erneut senden»; the POST queues exactly one new mail for it as the chosen identity, the flash says «erneut»',
    $bmResendCtx === [1, $bmX->getId(), []] && str_contains($bmR, 'Erneut per E-Mail senden') && str_contains($bmR, '<input type="hidden" name="resend" value="' . $bmX->getId() . '">')
    && str_contains($bmR, '<select id="sender-identity" name="sender">') && str_contains($bmR, 'Erneut senden')
    && $bmCountRows() === $bmBefore + 1 && $bmResent['source'] === 'invoice:' . $bmX->getId() && $bmResent['sender_name'] === 'Buchhaltung' && $bmResent['state'] === 'queued'
    && str_contains($host->messageService->flashes[0][1] ?? '', '1 E-Mail im Postausgang (erneut: Rechnung ' . $bmNum[0] . '), Versand 10 pro Minute.'),
    json_encode([$bmResendCtx[0], $bmResendCtx[1], $host->messageService->flashes], JSON_UNESCAPED_UNICODE));

$bmBefore = $bmCountRows();
[$host, ] = $bmConfirmOf(['ids' => $bmIdList, 'resend' => (string) $bmDraft->getId()]);
$bmForgedGet = $host->redirectedTo;
$host = $bmPost(['ids' => $bmIdList, 'resend' => '999999', 'sender' => '0']);
check('BM22 a `resend` that is not a document of the run (a draft, an unknown id) is refused on the page and in the POST — nothing queued (Rule 7)',
    $bmForgedGet === '/backend/finance/invoice/list' && $host->redirectedTo === '/backend/finance/invoice/list' && ($host->messageService->flashes[0][0] ?? '') === 'error' && $bmCountRows() === $bmBefore);

// «Per E-Mail …» in the document's window (owner 2026-11-13): ONE document, sent again from there — the shared
// confirmation; sent before → «Bereits: …» and «Erneut senden»; no address → no button; a draft is refused.
$bmDocMail = function (string $id) use ($bmRequest, $bmHost, $renderMain): array {
    $bmRequest(['id' => $id]);
    $h = $bmHost();
    $h->confirmDocumentMailAction();
    return [$h, $h->redirectedTo === null ? $renderMain($h) : ''];
};
[$host, $bmDX] = $bmDocMail((string) $bmX->getId());
[, $bmDY]      = $bmDocMail((string) $bmY->getId());
[$bmDHost, ]   = $bmDocMail((string) $bmDraft->getId());
$bmBefore = $bmCountRows();
$bmRequest([], ['id' => (string) $bmX->getId(), 'sender' => '1']);
$host = $bmHost();
$host->documentMailAction();
$bmDocResent = $db->fetchAssociative('SELECT * FROM mail_outbox ORDER BY id DESC LIMIT 1');
check('BM22b «Per E-Mail …» of ONE document (the window, owner 2026-11-13): Backend/DocumentMail/confirm posting the id to document-mail — sent before: «Bereits: …» and «Erneut senden»; no address: «keine E-Mail-Adresse», no button; a draft: refused; the POST queues one mail as the chosen identity and lands on the document mask with «(erneut)»',
    str_contains($bmDX, 'action="/backend/finance/invoice/document-mail"') && str_contains($bmDX, '<input type="hidden" name="id" value="' . $bmX->getId() . '">')
    && str_contains($bmDX, 'data-mail-before') && str_contains($bmDX, 'Erneut senden') && str_contains($bmDX, 'kunde@example.ch')
    && str_contains($bmDY, 'keine E-Mail-Adresse') && !str_contains($bmDY, 'type="submit"')
    && $bmDHost->redirectedTo === '/backend/finance/invoice/list'
    && $bmCountRows() === $bmBefore + 1 && $bmDocResent['source'] === 'invoice:' . $bmX->getId() && $bmDocResent['sender_name'] === 'Buchhaltung'
    && $host->redirectedTo === '/backend/finance/invoice/edit?id=' . $bmX->getId() && str_contains($host->messageService->flashes[0][1] ?? '', 'E-Mail im Postausgang (erneut)'),
    json_encode([strip_tags($bmDY), $host->redirectedTo, $host->messageService->flashes], JSON_UNESCAPED_UNICODE));

[$bmDocHost, ] = $bmDocMail((string) $bmX->getId());
check('BM22h HELP-INHERIT-001: «Per E-Mail …» of the document window shows the window\'s help (form.help, «Hilfe: Rechnung»), inherited, not in a toolbar',
    $bmDocHost->help->has() && $bmDocHost->help->isInherited() && $bmDocHost->help->title() === 'Hilfe: Rechnung' && !$bmDocHost->help->inToolbar()
    && $bmDocHost->help->topicId() === \Z77\Core\Services\HelpService::topicIdFor('Backend/InvoiceController/form.help', 'Z77\\Module\\Debtor'),
    $bmDocHost->help->title());
$db->executeStatement("UPDATE mail_outbox SET state = 'sent', sent_at = '2026-08-06 10:00:00' WHERE source LIKE 'invoice:%' AND state = 'queued'");
[$host, $bmL] = $bmResult();
check('BM23 everything went out: the band says «Alle versendet», the button stays away',
    str_contains($bmL, '<span>Alle versendet</span>') && !str_contains($bmL, 'Alle per E-Mail senden') && $host->context['status']['waiting'] === 0, strip_tags($bmL));

// What the customer receives (owner 2026-10-23: a received mail looked as if the PDF part had no
// body): ONE mail sent the way the job sends it — OutboxSender, the REAL provider `invoice-pdf`,
// the Mailer with FileTransport — and the .eml read back: the attachment decodes to the PDF, the
// mail's inline logo is at its own size, the text half reads in paragraphs. The logo comes from a
// test source in the slot `logo`: since 2026-11-20 the mandator's e-mail logo is a DMS document of
// the logo window only (no path), and this harness has no DMS — module-mandator's EmailLogo is
// module-mandator's harness (section I).
require_once __DIR__ . '/support/TestPng.php';
TestPng::write($base . '/assets/mail/logo.png', 100, 40);
final class BmTestLogo implements \Z77\Shared\Mail\InlineImageSource
{
    public static string $path = '';

    public function image(): ?\Z77\Shared\Mail\InlineImage
    {
        return \Z77\Shared\Mail\InlineImage::fromFile(self::$path, 'Harness AG');
    }
}
BmTestLogo::$path = $base . '/assets/mail/logo.png';
$bmEmlDir = $base . '/data/framework/mail/bm-outbox';
$bmSendId = (int) $bmRows[0]['id'];
$db->executeStatement("UPDATE mail_outbox SET state = 'queued', attempts = 0, sent_at = NULL, next_attempt_at = ? WHERE id = ?", [(new \DateTimeImmutable('-1 minute'))->format('Y-m-d H:i:s'), $bmSendId]);
$bmRequest([]);
$bmSender = new \Z77\Module\Mailing\Outbox\OutboxSender(
    DI::getUnifiedEntityManager()->getRepository(\Z77\Module\Mailing\Entities\OutboxMail::class),
    \Z77\Module\Mailing\Attachments\AttachmentProviders::fromModules(DI::getModuleManager()),
    new \Z77\Shared\Mail\Mailer(new \Z77\Shared\Mail\FileTransport($bmEmlDir), 'no-reply@example.ch', '', new \Z77\Shared\Mail\InlineImages(['logo' => BmTestLogo::class])),
    \Z77\Module\Mailing\Outbox\OutboxSettings::fromModules(DI::getModuleManager()),
);
$bmOutcome = $bmSender->send($bmSendId, new \DateTimeImmutable());
$bmEml     = (string) @file_get_contents((glob($bmEmlDir . '/*.eml') ?: [''])[0]);
preg_match('/Content-Type: application\/pdf; name="([^"]+)"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename="[^"]+"\r\n\r\n(.*?)\r\n--=_z77_mixed_/s', $bmEml, $bmPart);
$bmPdfBytes = base64_decode(str_replace("\r\n", '', $bmPart[2] ?? ''), true);
check('BM24 the mail as the job sends it (OutboxSender, the real provider, FileTransport): sent; the attachment part «rechnung-<nr>.pdf» carries a base64 body that decodes to the whole PDF (%PDF- … %%EOF, more than 2 KB) — no empty part',
    $bmOutcome === 'sent' && ($bmPart[1] ?? '') === 'rechnung-' . $bmNum[0] . '.pdf' && is_string($bmPdfBytes) && str_starts_with($bmPdfBytes, '%PDF-')
    && strlen($bmPdfBytes) > 2048 && str_contains(substr($bmPdfBytes, -32), '%%EOF'),
    'outcome ' . $bmOutcome . ', part ' . ($bmPart[1] ?? '—') . ', ' . (is_string($bmPdfBytes) ? strlen($bmPdfBytes) . ' bytes' : 'no base64'));
$bmEmlPlain = quoted_printable_decode($bmEml);
check('BM25 … the inline logo at the top (a test source in the slot `logo`): multipart/related, the PNG inline (Content-ID), <img src="cid:…" width="100" height="40" alt="Harness AG">; the text half has a blank line between the paragraphs',
    str_contains($bmEml, 'Content-Type: multipart/related; type="text/html"') && preg_match('/Content-ID: <(logo\.[0-9a-f]{12}@z77)>/', $bmEml, $bmCid) === 1
    && str_contains($bmEmlPlain, '<img src="cid:' . $bmCid[1] . '" width="100" height="40" alt="Harness AG"')
    && preg_match('/Content-Type: text\/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n(.*?)\r\n--=_z77_alt_/s', $bmEml, $bmText) === 1
    && str_contains(quoted_printable_decode($bmText[1]), "\r\n\r\nInvoice " . $bmNum[0] . ' is attached as a PDF')
    && str_contains(quoted_printable_decode($bmText[1]), "This message was generated automatically. Questions are gladly answered by:\r\nBuchhaltung\r\nbuchhaltung@example.ch")
    && str_contains(substr(quoted_printable_decode($bmText[1]), (int) strpos(quoted_printable_decode($bmText[1]), 'generated automatically')), "\r\n\r\nHarness AG"),
    json_encode(quoted_printable_decode($bmText[1] ?? ''), JSON_UNESCAPED_UNICODE));

// The dunning notice by e-mail (owner 2026-11-13, «the way invoices are sent»): one notice, one mail, through
// the shared DocumentMailer — the confirmation page, the POST, the provider `dunning-pdf` at send time, resend,
// the refusal without an address, the row ⋮. A notice of section T (in the schema — also from the checkpoint).
echo "BM. … the dunning notice by e-mail (owner 2026-11-13)\n";
$bdHost = function () {
    return new class {
        use \Z77\Module\Debtor\Ui\DunningControllerTrait { listAction as public; noticeActionsAction as public; confirmNoticeMailAction as public; noticeMailAction as public; }
        public array $context = [];
        public object $layoutManager;
        public object $messageService;
        public object $help;
        public ?string $redirectedTo = null;
        public ?string $fetchErrorText = null;
        public ?\Z77\Shared\Entities\BackendUser $mailUser = null;
        public function __construct()
        {
            $this->mailUser = new \Z77\Shared\Entities\BackendUser(['username' => 'mahner', 'sender_identities' => [
                ['name' => 'Sabine Sachbearbeiter', 'email' => 'sabine@example.ch'],
                ['name' => 'Buchhaltung', 'email' => 'buchhaltung@example.ch'],
            ]]);
            (new \ReflectionProperty(\Z77\Shared\Entities\BackendUser::class, 'id'))->setValue($this->mailUser, 42);
            $this->help = new \Z77\Core\Services\HelpService();
            $this->layoutManager = new class {
                public array $sections = [];
                public function removeSection(string $s): void { unset($this->sections[$s]); }
                public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = $path . '/' . $name; }
            };
            $this->messageService = new class {
                public array $flashes = [];
                public function pushFlashAfterRedirect(string $type, string $message): void { $this->flashes[] = [$type, $message]; }
            };
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        protected function fetchError(string $text): \Z77\Core\Http\Response\FetchResponse { $this->fetchErrorText = $text; return (new \Z77\Core\Http\Response\FetchResponse())->setStatus('error'); }
        protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
        protected function bytes(string $content, string $filename, string $mimeType, bool $inline = true): \Z77\Core\Http\Response\BytesResponse { return new \Z77\Core\Http\Response\BytesResponse($content, $filename, $mimeType, $inline); }
        private function dunningService(): \Z77\Module\Debtor\Services\DunningService { return new \Z77\Module\Debtor\Services\DunningService($this->em(), 'mahner'); }
        private function dunningMailSenders(): \Z77\Shared\Mail\SenderIdentities { return new \Z77\Shared\Mail\SenderIdentities($this->mailUser); }
        private function dunningMailActor(): string { return 'mahner'; }
    };
};
$bdNoticeId = (int) $db->fetchOne('SELECT id FROM dunning_notice ORDER BY id LIMIT 1');
$bdInvoiceId = (int) $db->fetchOne('SELECT invoice_id FROM dunning_notice WHERE id = ?', [$bdNoticeId]);
$bdKeepMail  = (string) $db->fetchOne('SELECT addr_email FROM invoice WHERE id = ?', [$bdInvoiceId]);
$bdKeepLang  = (string) $db->fetchOne('SELECT language FROM invoice WHERE id = ?', [$bdInvoiceId]);
$db->executeStatement("UPDATE invoice SET addr_email = 'mahnung@kunde.ch', language = 'de' WHERE id = ?", [$bdInvoiceId]);
$bdEm      = $bmRequest([]);
$bdNotice  = $bdEm->getRepository(\Z77\Module\Debtor\Entities\DunningNotice::class)->find($bdNoticeId);
$bdLevel   = (new \Z77\Module\Debtor\Services\DunningService($bdEm, 'mahner'))->levelOf($bdNotice);
$bdInvNr   = (string) $bdNotice->getInvoice()->getNumber();
$bdCompany = \Z77\Module\Debtor\Services\Creditor::mandator($bdEm)?->getName() ?? '';
$bdName    = ($bdLevel?->getLabel() ?? $bdNotice->getLevelCode()) . ' zu Rechnung ' . $bdInvNr;
$bdMail    = (new \Z77\Module\Debtor\Mail\DunningMails($bdEm))->compose($bdNotice, new \Z77\Shared\Mail\SenderIdentity('Max Muster', 'max@example.ch'));
check('BD1 the notice\'s mail from `EmailService::documentMail()`, kind `dunning`: to the billing e-mail ON the invoice, subject «Zahlungserinnerung zu Rechnung <nr> — <mandator>», the fact line with the number and the notice\'s OPEN amount, the neutral text without a signature (E-Mail-Standard, 2026-11-13)',
    $bdMail['to'] === 'mahnung@kunde.ch' && $bdMail['kind'] === 'dunning' && $bdMail['language'] === 'de'
    && $bdMail['subject'] === rtrim('Zahlungserinnerung zu Rechnung ' . $bdInvNr . ($bdCompany !== '' ? ' · ' . $bdCompany : ''))
    && $bdMail['facts'] === 'Zahlungserinnerung zu Rechnung ' . $bdInvNr . ' · offen CHF ' . \Z77\Shared\Money\AmountFormat::of($bdNotice->getOpenAmount())
    && str_contains($bdMail['body'], 'Die Rechnung ' . $bdInvNr . ' ist noch offen; die Zahlungserinnerung liegt als PDF bei.')
    && !str_contains($bdMail['body'], 'Freundliche Grüsse'),
    json_encode($bdMail, JSON_UNESCAPED_UNICODE));

$bmRequest(['id' => (string) $bdNoticeId]);
$host = $bdHost();
$host->confirmNoticeMailAction();
$bdConfirm = $renderMain($host);
check('BD2 «Per E-Mail senden …» of a notice: the shared confirmation PAGE (Backend/DocumentMail/confirm) — the address, the subject, «Senden als» with both identities, the button «E-Mail senden», the form posting the notice id to notice-mail',
    $host->layoutManager->sections['main'] === ['Backend/DocumentMail/confirm'] && str_contains($bdConfirm, 'action="/backend/finance/dunning/notice-mail"')
    && str_contains($bdConfirm, 'name="id" value="' . $bdNoticeId . '"') && str_contains($bdConfirm, 'mahnung@kunde.ch') && str_contains($bdConfirm, e($bdName) . ' · per E-Mail senden')
    && str_contains($bdConfirm, '<select id="sender-identity" name="sender">') && str_contains($bdConfirm, 'E-Mail senden') && !str_contains($bdConfirm, 'data-window='),
    strip_tags($bdConfirm));
$bdHelpBlock = $host->help->render();
check('BD2h HELP-INHERIT-001: the notice\'s mail confirmation shows the dunning list\'s help («Hilfe: Mahnungen»), inherited, the trigger in the top bar (no toolbar), the list\'s «Per E-Mail senden …»',
    $host->help->has() && $host->help->isInherited() && $host->help->title() === 'Hilfe: Mahnungen' && !$host->help->inToolbar()
    && str_contains($bdHelpBlock, ' data-help-inherited') && str_contains($bdHelpBlock, 'Per E-Mail senden …'),
    $host->help->title());

$bmRequest([], ['id' => (string) $bdNoticeId, 'sender' => '1']);
$host = $bdHost();
$host->noticeMailAction();
$bdRows = $db->fetchAllAssociative('SELECT * FROM mail_outbox WHERE source = ? ORDER BY id', ['dunning:' . $bdNoticeId]);
check('BD3 the POST queues ONE outbox mail — source dunning:<id>, the attachment ONLY as the reference dunning-pdf:<id>, the chosen identity «Buchhaltung» (user 42), the dunning text stored —, back to the list with «<Stufe> zu Rechnung <nr>: E-Mail im Postausgang — Versand 10 pro Minute.»',
    count($bdRows) === 1 && json_decode($bdRows[0]['attachments'], true) === ['dunning-pdf:' . $bdNoticeId] && $bdRows[0]['recipient_email'] === 'mahnung@kunde.ch'
    && $bdRows[0]['sender_name'] === 'Buchhaltung' && (int) $bdRows[0]['sender_user_id'] === 42 && $bdRows[0]['created_by'] === 'mahner' && $bdRows[0]['state'] === 'queued'
    && str_contains($bdRows[0]['html_body'], 'Die Rechnung ' . $bdInvNr . ' ist noch offen') && $host->redirectedTo === '/backend/finance/dunning/list?view=dunned'
    && ($host->messageService->flashes[0] ?? []) === ['success', $bdName . ': E-Mail im Postausgang, Versand 10 pro Minute.'],
    json_encode([$host->messageService->flashes, count($bdRows)], JSON_UNESCAPED_UNICODE));

$bdProviders = \Z77\Module\Mailing\Attachments\AttachmentProviders::fromModules(DI::getModuleManager());
$bdPdf = $bdProviders->resolve('dunning-pdf:' . $bdNoticeId);
check('BD4 the provider `dunning-pdf` (registered by module-debtor): accepts an existing notice (junk, an unknown id refused at queue time); resolves the notice PDF at SEND time — named like the screen\'s PDF (DunningPdf::fileName), a PDF',
    $bdProviders->has('dunning-pdf') && $bdProviders->refusal('dunning-pdf:' . $bdNoticeId) === null && $bdProviders->refusal('dunning-pdf:999999') !== null && $bdProviders->refusal('dunning-pdf:x') !== null
    && $bdPdf->filename === \Z77\Module\Debtor\Pdf\DunningPdf::fileName($bdNotice, $bdLevel) && $bdPdf->mimeType === 'application/pdf' && str_starts_with($bdPdf->bytes, '%PDF-'));

$bmRequest(['id' => (string) $bdNoticeId]);
$host = $bdHost();
$host->noticeActionsAction();
$bdMenu = $renderMain($host);
$bmRequest(['id' => (string) $bdNoticeId]);
$host = $bdHost();
$host->confirmNoticeMailAction();
$bdAgain = $renderMain($host);
$bmRequest([], ['id' => (string) $bdNoticeId, 'sender' => '0']);
$host = $bdHost();
$host->noticeMailAction();
check('BD5 resend: the row ⋮ offers «PDF öffnen» and now «Erneut senden …»; the confirmation shows «Bereits: E-Mail an mahnung@kunde.ch im Postausgang seit …» and «Erneut senden»; the POST queues a SECOND mail, the flash says «(erneut)»',
    str_contains($bdMenu, '<div class="be-menu" role="menu"') && str_contains($bdMenu, '/backend/finance/dunning/notice-pdf?id=' . $bdNoticeId) && str_contains($bdMenu, 'Erneut senden …')
    && str_contains($bdMenu, 'href="/backend/finance/dunning/confirm-notice-mail?id=' . $bdNoticeId . '"')
    && str_contains($bdAgain, 'Bereits: E-Mail an mahnung@kunde.ch im Postausgang seit') && str_contains($bdAgain, 'Erneut senden')
    && (int) $db->fetchOne('SELECT COUNT(*) FROM mail_outbox WHERE source = ?', ['dunning:' . $bdNoticeId]) === 2
    && str_contains($host->messageService->flashes[0][1] ?? '', 'E-Mail im Postausgang (erneut)'),
    strip_tags($bdMenu . ' | ' . $bdAgain));

$bmRequest(['view' => 'dunned', 'f_nr' => $bdInvNr]);
$host = $bdHost();
$host->listAction();
$bdDunned = $host->context['rows'];
$bmRequest(['view' => 'settled', 'period' => 'all', 'f_nr' => $bdInvNr]);
$host = $bdHost();
$host->listAction();
$bdSettled = $host->context['rows'];
$bdList    = $renderer->partial('Backend/DunningController/listAction', $host->context);
check('BD6 the tabs place the notice\'s invoice (owner 2026-12-09): invoice and fee paid (section T) → not in «Gemahnt» (that tab holds the LATEST notice of an invoice with something open), in «Erledigt» as «bezahlt»; an older notice is still mailed by its id (BD3 — the invoice mask\'s «Mahnungen»)',
    $bdDunned === [] && array_map(fn($r) => [$r->id, $r->settlement], $bdSettled) === [[$bdInvoiceId, 'paid']]
    && str_contains($bdList, 'data-settled-invoice="' . $bdInvoiceId . '"') && str_contains($bdList, '>bezahlt</span>'),
    json_encode([array_map(fn($r) => $r->id, $bdDunned), array_map(fn($r) => [$r->id, $r->settlement], $bdSettled)]));
$db->executeStatement("UPDATE invoice SET addr_email = '' WHERE id = ?", [$bdInvoiceId]);
$bdBefore = (int) $db->fetchOne('SELECT COUNT(*) FROM mail_outbox');
$bmRequest(['id' => (string) $bdNoticeId]);
$host = $bdHost();
$host->confirmNoticeMailAction();
$bdNone = $renderMain($host);
$bmRequest([], ['id' => (string) $bdNoticeId, 'sender' => '0']);
$host = $bdHost();
$host->noticeMailAction();
$bdNoneFlash = $host->messageService->flashes[0] ?? [];
$bmRequest([], ['id' => '999999', 'sender' => '0']);
$host = $bdHost();
$host->noticeMailAction();
$bdGone = $host->messageService->flashes[0] ?? [];
$bmRequest([], ['id' => (string) $bdNoticeId, 'sender' => '5']);
$host = $bdHost();
$host->noticeMailAction();
$bdForeign = $host->messageService->flashes[0] ?? [];
check('BD7 refused, nothing queued: a notice whose invoice has NO e-mail — the confirmation says «keine E-Mail-Adresse — keine E-Mail möglich» without a button, the POST «… keine E-Mail-Adresse — keine E-Mail eingereiht.»; an unknown notice («Mahnung nicht gefunden»); a foreign identity index',
    (int) $db->fetchOne('SELECT COUNT(*) FROM mail_outbox') === $bdBefore
    && str_contains($bdNone, 'keine E-Mail-Adresse. Keine E-Mail möglich') && !str_contains($bdNone, 'type="submit"') && !str_contains($bdNone, 'name="sender"')
    && $bdNoneFlash === ['error', $bdName . ': keine E-Mail-Adresse. Keine E-Mail eingereiht.']
    && $bdGone === ['error', 'Mahnung nicht gefunden'] && ($bdForeign[0] ?? '') === 'error' && str_contains($bdForeign[1] ?? '', 'gehört nicht zu deinem User'),
    json_encode([$bdNoneFlash, $bdGone, $bdForeign], JSON_UNESCAPED_UNICODE));
// The dunning mails are not the run's business beyond this block: cancelled, the invoice's address restored.
$db->executeStatement("UPDATE mail_outbox SET state = 'cancelled' WHERE source = ? AND state = 'queued'", ['dunning:' . $bdNoticeId]);
$db->executeStatement('UPDATE invoice SET addr_email = ?, language = ? WHERE id = ?', [$bdKeepMail, $bdKeepLang, $bdInvoiceId]);

// ── FJ. the Faktura-Journal — steps 1 and 2 of the build plan (ADR-054, owner 2026-10-23) ──
// Schema and predicates (steps 1–2): the readers are proven by flipping one posted document's state in SQL and
// restoring it; step 3 (the journal core) follows below in its own block. Checkpoint FJ:
// what the sections of the Faktura-Journal read from above — Müller ($mid) and the packages BM added;
// the rest is in the schema and the installation. Later steps add their sections here (build plan §12).
$checkpoint->save('FJ', $db, $base, ['mid' => $mid, 'packages' => $packages]);
section_FJ:

echo "FJ. Faktura-Journal — schema and state predicates (ADR-054, build plan steps 1–2)\n";
$rm($base . '/var/cache');
$wireDi();
// A checkpoint saved before a later migration (step 6: `sales_order.deleted_*`) gets it here; on a full run a no-op.
[$fjMigrateCode, $fjMigrateOut] = $run(['command' => 'migrate']);
$fjStates = array_map(fn(InvoiceState $s) => [$s->value, $s->label()], InvoiceState::cases());
check('FJ0 InvoiceState has the five states of ADR-054 with their screen words; Invoice no longer answers isFinal() — readers ask the intention-revealing predicates',
    $fjStates === [['invoicing', 'in Fakturierung'], ['issued', 'fakturiert'], ['final', 'verbucht'], ['replaced', 'ersetzt'], ['deleted', 'gelöscht']]
    && !method_exists(Invoice::class, 'isFinal') && method_exists(Invoice::class, 'isDraft') && method_exists(Invoice::class, 'isIssued')
    && method_exists(Invoice::class, 'isInJournal') && method_exists(Invoice::class, 'isPosted') && method_exists(Invoice::class, 'isVoid'),
    json_encode($fjStates, JSON_UNESCAPED_UNICODE));

$fjId = (int) $db->fetchOne("SELECT i.id FROM invoice i WHERE i.kind = 'invoice' AND i.state = 'final' AND i.contact_id = ? AND i.gross_total > 0 AND NOT EXISTS (SELECT 1 FROM payment_allocation a WHERE a.invoice_id = i.id) AND NOT EXISTS (SELECT 1 FROM invoice c WHERE c.credit_note_of_id = i.id) ORDER BY i.id LIMIT 1", [$mid]);
$fjDoc = $readInvoice($fjId);
$fjTable = [];
foreach (InvoiceState::cases() as $s) {
    (new \ReflectionProperty(Invoice::class, 'state'))->setValue($fjDoc, $s->value);   // in memory only, never flushed
    $fjTable[$s->value] = [$fjDoc->isDraft(), $fjDoc->isIssued(), $fjDoc->isInJournal(), $fjDoc->isPosted(), $fjDoc->isVoid(), $fjDoc->state() === $s];
}
check('FJ1 the predicate table (build plan §3): isDraft = invoicing; isIssued = issued | final; isInJournal = issued; isPosted = final (the former isFinal()); isVoid = replaced | deleted',
    $fjId > 0 && $fjTable === [
        'invoicing' => [true, false, false, false, false, true],
        'issued'    => [false, true, true, false, false, true],
        'final'     => [false, true, false, true, false, true],
        'replaced'  => [false, false, false, false, true, true],
        'deleted'   => [false, false, false, false, true, true],
    ], json_encode([$fjId, $fjTable]));

// Owner 2026-11-15: a void invoice was refused a credit note as «noch ein Entwurf», and the mask offered the button
// on every not-editable invoice. Now one sentence per state, and the button only on a posted one.
$fjRefusal = [];
foreach ([InvoiceState::Invoicing, InvoiceState::Issued, InvoiceState::Replaced, InvoiceState::Deleted] as $s) {
    (new \ReflectionProperty(Invoice::class, 'state'))->setValue($fjDoc, $s->value);   // in memory only, never flushed
    $fjRefusal[$s->value] = InvoicingService::creditNoteRefusal($fjDoc);
}
$fjFormTpl = (string) file_get_contents(dirname(__DIR__) . '/packages/module-debtor/res/view/templates/Backend/InvoiceController/form.tpl.php');
check('FJ1b no credit note to a not-posted invoice: the draft, the journal and the void states each get their own sentence (a replaced / deleted one is NOT «noch ein Entwurf»); the mask offers «Gutschrift erstellen …» only on a posted invoice; an issued credit note is deleted as «Gutschrift löschen …»',
    str_contains($fjRefusal['invoicing'], 'noch ein Entwurf') && str_contains($fjRefusal['issued'], 'erst nach «Journal verbuchen»')
    && str_contains($fjRefusal['replaced'], 'ist ersetzt und gilt nicht mehr') && str_contains($fjRefusal['deleted'], 'ist gelöscht und gilt nicht mehr')
    && !str_contains($fjRefusal['replaced'] . $fjRefusal['deleted'], 'Entwurf')
    && str_contains($fjFormTpl, "if (!\$document->isCreditNote() && \$document->isPosted()) {\n            \$extra .= \$winBtn(\$actionBase . '/credit-note?of='")
    && str_contains($fjFormTpl, "\$kindWord . ' löschen …'")
    && str_contains((string) file_get_contents(dirname(__DIR__) . '/packages/module-debtor/res/view/templates/Backend/InvoiceController/confirmDelete.tpl.php'), "(\$document->isCreditNote() ? 'Gutschrift' : 'Rechnung') . ' löschen'"),
    json_encode($fjRefusal, JSON_UNESCAPED_UNICODE));

$fjUntouched = (int) $db->fetchOne('SELECT COUNT(*) FROM invoice WHERE revision <> 1 OR replaced_by_id IS NOT NULL OR voided_by IS NOT NULL OR voided_at IS NOT NULL OR void_reason IS NOT NULL OR reissue_needed IS NOT NULL');
$fjUnstamped = (int) $db->fetchOne('SELECT COUNT(*) FROM invoice i WHERE i.document_stamp IS NOT NULL AND (i.issued_at IS NULL OR (SELECT COUNT(*) FROM invoice_revision r WHERE r.invoice_id = i.id AND r.document_stamp = i.document_stamp AND r.revision = i.revision) <> 1)');
check('FJ2 after every section above (step 3 on): every document is a draft, issued or posted — none replaced or deleted (steps 4–6), all at revision 1, none flagged by a source; every stamped document was issued and has exactly its one archived version; every issued one is stamped; no transaction carries a suggestion',
    (int) $db->fetchOne("SELECT COUNT(*) FROM invoice WHERE state NOT IN ('invoicing', 'issued', 'final')") === 0 && $count('invoice') > 0 && $fjUntouched === 0 && $fjUnstamped === 0
    && (int) $db->fetchOne("SELECT COUNT(*) FROM invoice WHERE state = 'issued' AND document_stamp IS NULL") === 0
    && (int) $db->fetchOne('SELECT COUNT(*) FROM bank_transaction WHERE suggested_invoice_id IS NOT NULL') === 0);

$fjSrc = '';
foreach (['module-debtor/src', 'module-debtor/res', 'module-order/src', 'module-order/res'] as $dir) {
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname($package) . '/' . $dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
        if (str_ends_with($file->getFilename(), '.php')) {
            $fjSrc .= "\n" . file_get_contents($file->getPathname());
        }
    }
}
check('FJ3 source guard: no reader in debtor or order calls isFinal() any more (code and templates — the build plan\'s audit of §3 applied)', $fjSrc !== '' && preg_match('/->isFinal\(\)/', $fjSrc) !== 1);

// The two new entities: hydrated from rows (nothing writes them before steps 3 / 4).
$fjSha = hash('sha256', "%PDF-1.4\nharness revision 1\n%%EOF");
$db->insert('invoice_journal_posting', ['posted_by' => 'tester', 'posted_at' => '2026-10-23 10:00:00', 'document_count' => 1, 'gross_total' => '300.00', 'first_number' => 26060001, 'last_number' => 26060001]);
$fjPostingId = (int) $db->lastInsertId();
$fjKept = $db->fetchAssociative('SELECT journal_posting_id, posted_by, posted_at, document_stamp FROM invoice WHERE id = ?', [$fjId]);   // restored below
$db->insert('invoice_revision', ['invoice_id' => $fjId, 'revision' => 9, 'document_stamp' => 'a1b2c3d4e5', 'file_path' => 'data/archive/debtor/2026/rechnung-1-r1-a1b2c3d4e5.pdf', 'file_sha256' => $fjSha, 'file_name' => 'rechnung-1.pdf', 'reason' => null, 'created_by' => 'tester', 'created_at' => '2026-10-23 10:00:00']);
$fjRevisionId = (int) $db->lastInsertId();
$db->executeStatement('UPDATE invoice SET journal_posting_id = ?, posted_by = ?, posted_at = ?, document_stamp = ? WHERE id = ?', [$fjPostingId, 'tester', '2026-10-23 10:00:00', 'a1b2c3d4e5', $fjId]);
$fjEm   = $wireDi();
$fjRev  = $fjEm->getRepository(\Z77\Module\Debtor\Entities\InvoiceRevision::class)->find($fjRevisionId);
$fjRead = $fjEm->getRepository(Invoice::class)->find($fjId);
$fjNew  = new \Z77\Module\Debtor\Entities\InvoiceRevision($fjRead, 2, 'f6e5d4c3b2', ' data/archive/debtor/2026/rechnung-1-r2-f6e5d4c3b2.pdf ', $fjSha, ' rechnung-1.pdf ', '  ', 'tester', new \DateTimeImmutable('2026-10-23 11:00:00'));
$fjBad  = fn(string $stamp, string $path, string $sha) => caught(fn() => new \Z77\Module\Debtor\Entities\InvoiceRevision($fjRead, 3, $stamp, $path, $sha, 'x.pdf', null, 'tester', new \DateTimeImmutable()), \LogicException::class) !== null;
check('FJ4 the entities map their tables: InvoiceRevision (one issued version: stamp, archived file reference and its SHA-256), InvoiceJournalPosting its protocol, Invoice its posting protocol, its stamp and revision 1; a new InvoiceRevision trims path and file name, a blank reason is none; a revision 0, an absolute path or one with «..», an upper-case or too long stamp, a SHA-256 that is no hex digest are refused',
    $fjRev !== null && $fjRev->getDocumentStamp() === 'a1b2c3d4e5' && $fjRev->getFilePath() === 'data/archive/debtor/2026/rechnung-1-r1-a1b2c3d4e5.pdf' && $fjRev->getFileSha256() === $fjSha && $fjRev->getInvoice()->getId() === $fjId && $fjRev->getRevision() === 9 && $fjRead->getDocumentStamp() === 'a1b2c3d4e5'
    && $fjRead->getJournalPosting()?->getId() === $fjPostingId && $fjRead->getJournalPosting()->getDocumentCount() === 1 && $fjRead->getJournalPosting()->getGrossTotal()->toDecimal() === '300.00'
    && $fjRead->getPostedBy() === 'tester' && $fjRead->getRevision() === 1 && $fjRead->getReplacedBy() === null && $fjRead->getReissueNeeded() === null
    && $fjNew->getFilePath() === 'data/archive/debtor/2026/rechnung-1-r2-f6e5d4c3b2.pdf' && $fjNew->getFileName() === 'rechnung-1.pdf' && $fjNew->getReason() === null
    && caught(fn() => new \Z77\Module\Debtor\Entities\InvoiceRevision($fjRead, 0, 'abc', 'data/x.pdf', $fjSha, 'x.pdf', null, 'tester', new \DateTimeImmutable()), \LogicException::class) !== null
    && $fjBad('abc', '/data/x.pdf', $fjSha) && $fjBad('abc', 'data/../x.pdf', $fjSha) && $fjBad('ABC', 'data/x.pdf', $fjSha) && $fjBad('abcdefghijk', 'data/x.pdf', $fjSha) && $fjBad('abc', 'data/x.pdf', 'nope')
    && !$fjBad('abc', 'data/x.pdf', $fjSha));
$db->executeStatement('UPDATE invoice SET journal_posting_id = ?, posted_by = ?, posted_at = ?, document_stamp = ? WHERE id = ?', [$fjKept['journal_posting_id'], $fjKept['posted_by'], $fjKept['posted_at'], $fjKept['document_stamp'], $fjId]);
$db->executeStatement('DELETE FROM invoice_revision WHERE id = ?', [$fjRevisionId]);
$db->executeStatement('DELETE FROM invoice_journal_posting WHERE id = ?', [$fjPostingId]);

// The readers, sorted by intent (build plan §3): flip the posted document's state, ask, restore. The discount draft is
// dated before the invoice, so every state that passes the state checks is refused by the date — nothing is ever written.
$fjOpen = fn() => (new InvoicingService($wireDi(), 'tester'))->openAmount($readInvoice($fjId))->toDecimal();
$fjAsk  = function () use ($fjId, $wireDi, $readInvoice, $fjOpen): array {
    $doc = $readInvoice($fjId);
    return [
        'open'        => $fjOpen(),
        'figures'     => array_key_exists($fjId, $wireDi()->getRepository(Invoice::class)->settlementFiguresOf([$fjId])),
        'dunnable'    => array_key_exists($fjId, $wireDi()->getRepository(Invoice::class)->openAmountsOfFinalInvoices()),
        'mailable'    => $wireDi() !== null && (new \Z77\Module\Debtor\Mail\InvoicePdfAttachment())->accepts((string) $fjId),
        'payment'     => caught(fn() => (new PaymentService($wireDi(), 'tester'))->record(new PaymentDraft($fjId, day('2000-01-01'), chf('0.00'), chf('1.00'), chf('0.00'))), PaymentRefusedException::class)?->reason,
        'editRefusal' => (new InvoicingService($wireDi(), 'tester'))->editRefusal($doc),
        'pdfTitle'    => \Z77\Module\Debtor\Pdf\InvoicePdf::title($doc),
    ];
};
$fjGross = $readInvoice($fjId)->getGrossTotal()->toDecimal();
$fjAs = [];
foreach (['final', 'issued', 'replaced', 'final'] as $i => $s) {
    $db->executeStatement('UPDATE invoice SET state = ? WHERE id = ?', [$s, $fjId]);
    $fjAs[$i . ':' . $s] = $fjAsk();
}
$fjName = $readInvoice($fjId)->documentName();
check('FJ5 posted (as today): open = gross, in the settlement figures, dunnable, mailable, a discount passes the state checks (refused only later, by its date before the invoice date — nothing written), read-only «verbucht», the real PDF; the same again after the flips',
    $fjAs['0:final']['open'] === $fjGross && $fjAs['0:final']['figures'] && $fjAs['0:final']['dunnable'] && $fjAs['0:final']['mailable'] && $fjAs['0:final']['payment'] !== null && !in_array($fjAs['0:final']['payment'], ['not-posted', 'not-final'], true)
    && str_contains((string) $fjAs['0:final']['editRefusal'], 'ist verbucht') && $fjAs['0:final']['pdfTitle'] === $fjName && $fjAs['3:final'] === $fjAs['0:final'],
    json_encode($fjAs, JSON_UNESCAPED_UNICODE));
check('FJ6 issued (in the journal): mailable, the real PDF — but no debtor entry yet (owner decision 6 of 2026-10-23): no open amount, no settlement figures, not dunned, every payment / discount / loss refused `not-posted`; a manual one is editable in the mask (since step 4 a correction — revision or replacement)',
    $fjAs['1:issued']['open'] === '0.00' && !$fjAs['1:issued']['figures'] && !$fjAs['1:issued']['dunnable'] && $fjAs['1:issued']['mailable']
    && $fjAs['1:issued']['payment'] === 'not-posted' && $fjAs['1:issued']['editRefusal'] === null && $fjAs['1:issued']['pdfTitle'] === $fjName,
    json_encode($fjAs['1:issued'], JSON_UNESCAPED_UNICODE));
check('FJ7 replaced (void): no open amount, no settlement figures, not dunned, not mailable, no payment (`not-final`), read-only «ersetzt», the PDF as issued (no «Vorschau»)',
    $fjAs['2:replaced']['open'] === '0.00' && !$fjAs['2:replaced']['figures'] && !$fjAs['2:replaced']['dunnable'] && !$fjAs['2:replaced']['mailable']
    && $fjAs['2:replaced']['payment'] === 'not-final' && str_contains((string) $fjAs['2:replaced']['editRefusal'], 'ersetzt') && $fjAs['2:replaced']['pdfTitle'] === $fjName,
    json_encode($fjAs['2:replaced'], JSON_UNESCAPED_UNICODE));
check('FJ8 … and the document stands posted as it was (state final, nothing written by the checks)', $stateOf($fjId) === 'final' && $fjOpen() === $fjGross && (int) $db->fetchOne('SELECT COUNT(*) FROM payment_allocation WHERE invoice_id = ?', [$fjId]) === 0);


// ── FJ (step 3). The journal core: «Fakturieren» issues, «Journal verbuchen» posts (ADR-054, owner 2026-10-23) ──
// Runs on the state above (a full run) or on the FJ checkpoint. What the sections above left in the journal
// (O, BM — issued, not posted) is posted first, so this block starts from an EMPTY Faktura-Journal.

echo "FJ. Faktura-Journal step 3 — issue without posting, stamp, PDF archive, the journal screen, «Journal verbuchen», the year close\n";
if ($wireDi()->getRepository(Invoice::class)->journalVersions() !== []) {
    $postJournal();
}
$fjJournal = fn(string $actor = 'tester') => new \Z77\Module\Debtor\Services\JournalPostingService($wireDi(), $actor);
$fjRefused = fn(callable $fn): ?string => caught($fn, \Z77\Module\Debtor\Services\JournalRefusedException::class)?->reason;
$fjPosted  = fn(): int => $count('invoice_journal_posting');
$fjFile    = fn(int $id): array => $db->fetchAssociative('SELECT * FROM invoice_revision WHERE invoice_id = ? ORDER BY revision DESC LIMIT 1', [$id]) ?: [];
$fjBytes   = fn(int $id): string => (string) @file_get_contents($base . '/' . ($fjFile($id)['file_path'] ?? 'none'));
$fjPairs   = fn(): array => array_map(fn(array $p) => $p['id'] . ':' . $p['version'], $wireDi()->getRepository(Invoice::class)->journalVersions());
$fjYc      = fn(string $from, string $to) => \Z77\Persistence\Doctrine\OpenWork\OpenWorkChecks::fromModules(DI::getModuleManager())
    ->ask('period-close', ['fiscalYear' => substr($from, 0, 4), 'from' => day($from), 'to' => day($to)]);
$fjHostBase = new class {
    /** The layout and message doubles of the hosts below. */
    public static function layout(): object
    {
        return new class {
            public array $sections = [];
            public function removeSection(string $s): void { unset($this->sections[$s]); }
            public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = $path . '/' . $name; }
        };
    }
    public static function messages(): object
    {
        return new class {
            public array $flashes = [];
            public function pushFlashAfterRedirect(string $type, string $message): void { $this->flashes[] = [$type, $message]; }
            public function pushFlash(string $type, string $message): void { $this->flashes[] = [$type, $message, 'in-place']; }
        };
    }
};
/** The document screens (InvoiceControllerTrait through a host double, actor «sachbearbeiter») — defined here so a checkpoint run has it. */
$fjInvoiceHost = function () use ($fjHostBase) {
    return new class($fjHostBase) {
        use \Z77\Module\Debtor\Ui\InvoiceControllerTrait { listAction as public; pdfAction as public; editAction as public; finalizeAction as public; zipAction as public; pdfAllAction as public; paymentAction as public; }
        public array $context = [];
        public object $layoutManager;
        public object $messageService;
        public object $help;
        public ?string $redirectedTo = null;
        public array $bytes = [];
        public function __construct(object $base)
        {
            $this->help           = new \Z77\Core\Services\HelpService();
            $this->layoutManager  = $base::layout();
            $this->messageService = $base::messages();
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
        protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
        protected function bytes(string $content, string $filename, string $mimeType, bool $inline = true): \Z77\Core\Http\Response\BytesResponse { $this->bytes = ['content' => $content, 'filename' => $filename, 'mime' => $mimeType, 'inline' => $inline]; return new \Z77\Core\Http\Response\BytesResponse($content, $filename, $mimeType, $inline); }
        private function invoicingService(): InvoicingService { return new InvoicingService($this->em(), 'sachbearbeiter'); }
        private function paymentService(): \Z77\Module\Debtor\Services\PaymentService { return new \Z77\Module\Debtor\Services\PaymentService($this->em(), 'sachbearbeiter'); }
        private function invoiceDunningService(): \Z77\Module\Debtor\Services\DunningService { return new \Z77\Module\Debtor\Services\DunningService($this->em(), 'sachbearbeiter'); }
    };
};
/** The Faktura-Journal screen (InvoiceJournalControllerTrait through a host double), posting as «buchhalter». */
$fjHost = function () use ($fjHostBase) {
    return new class($fjHostBase) {
        use \Z77\Module\Debtor\Ui\InvoiceJournalControllerTrait { listAction as public; pdfAction as public; confirmPostAction as public; postAction as public; }
        public array $context = [];
        public object $layoutManager;
        public object $messageService;
        public object $help;
        public ?string $redirectedTo = null;
        public array $bytes = [];
        public function __construct(object $base)
        {
            $this->help           = new \Z77\Core\Services\HelpService();
            $this->layoutManager  = $base::layout();
            $this->messageService = $base::messages();
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
        protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
        protected function bytes(string $content, string $filename, string $mimeType, bool $inline = true): \Z77\Core\Http\Response\BytesResponse { $this->bytes = ['content' => $content, 'filename' => $filename, 'mime' => $mimeType, 'inline' => $inline]; return new \Z77\Core\Http\Response\BytesResponse($content, $filename, $mimeType, $inline); }
        private function journalService(): \Z77\Module\Debtor\Services\JournalPostingService { return new \Z77\Module\Debtor\Services\JournalPostingService($this->em(), 'buchhalter'); }
    };
};
$fjList = fn($host) => $renderer->partial('Backend/InvoiceJournalController/listAction', $host->context);

check('FJ9 the journal starts empty (what the sections above issued is posted): no `issued` document; «Journal verbuchen» of an empty journal is refused `empty`, nothing written',
    $wireDi()->getRepository(Invoice::class)->journalVersions() === [] && $fjRefused(fn() => $fjJournal()->post([])) === \Z77\Module\Debtor\Services\JournalRefusedException::EMPTY);

// «Fakturieren» of two drafts through the screen — the booking print since 2026-10-23.
$fjA = $service($wireDi())->invoice($withTarget('qr', '2026-10-03'));
$fjB = $service($wireDi())->invoice($withTarget('qr', '2026-10-04'));
$fjAv = (int) $invoiceRow($fjA->getId())['version'];
$fjJ0 = $journalCount();
$fjP0 = $fjPosted();
$useRequest([], ['doc' => [$fjA->getId() . ':' . $fjAv, $fjB->getId() . ':' . $invoiceRow($fjB->getId())['version']]]);
$host = $fjInvoiceHost();
$host->finalizeAction();
$fjRowA = $invoiceRow($fjA->getId());
$fjRowB = $invoiceRow($fjB->getId());
$fjRevA = $fjFile($fjA->getId());
check('FJ10 «Fakturieren» (InvoicingService::issue()): both ISSUED — numbered (October, by date), the QR reference drawn, issued by / at, NOTHING posted (no journal entry, no ledger reference, no posting protocol), one UPDATE (version + 1); the answer is the result list',
    $fjRowA['state'] === 'issued' && $fjRowB['state'] === 'issued' && intdiv((int) $fjRowA['number'], 10000) === 2610 && (int) $fjRowB['number'] > (int) $fjRowA['number']
    && $fjRowA['pay_reference'] !== '' && $fjRowA['issued_by'] === 'sachbearbeiter' && $fjRowA['issued_at'] !== null && $fjRowA['posted_at'] === null
    && $fjRowA['ledger_entry_ref'] === null && $fjRowA['journal_posting_id'] === null && $journalCount() === $fjJ0 && $fjPosted() === $fjP0
    && (int) $fjRowA['version'] === $fjAv + 1 && str_starts_with((string) $host->redirectedTo, '/backend/finance/invoice/booking-result?ids='),
    json_encode([$fjRowA['state'], $fjRowA['number'], $fjRowA['version'], $fjAv, $host->context['message'] ?? null, $host->redirectedTo], JSON_UNESCAPED_UNICODE));
check('FJ11 the STAMP of revision 1: ten lower-case hex digits on the document and on its invoice_revision row; the archived PDF lies at data/archive/debtor/2026/<number>-r1-<stamp>.pdf, its SHA-256 recorded, offered as rechnung-<number>.pdf; created by the issuer',
    preg_match('/^[0-9a-f]{10}$/', (string) $fjRowA['document_stamp']) === 1 && $fjRevA['document_stamp'] === $fjRowA['document_stamp'] && (int) $fjRevA['revision'] === 1
    && $fjRevA['file_path'] === 'data/archive/debtor/2026/' . $fjRowA['number'] . '-r1-' . $fjRowA['document_stamp'] . '.pdf' && $fjRevA['file_name'] === 'rechnung-' . $fjRowA['number'] . '.pdf'
    && is_file($base . '/' . $fjRevA['file_path']) && hash('sha256', $fjBytes($fjA->getId())) === $fjRevA['file_sha256'] && $fjRevA['created_by'] === 'sachbearbeiter'
    && $fjRowB['document_stamp'] !== $fjRowA['document_stamp'], json_encode($fjRevA));

// The stamp's definition (DocumentStamp): canonical content, reproducible, every change changes it.
$fjDocA     = $readInvoice($fjA->getId());
$fjCustomer = (int) $wireDi()->getRepository(DebtorProfile::class)->findByContact($mid)?->getCustomerNumber();
$fjCanon    = \Z77\Module\Debtor\Invoicing\DocumentStamp::canonical($fjDocA, $fjCustomer);
$fjFree     = fn(string $s): bool => false;
$fjAltered  = function (string $property, mixed $value) use ($readInvoice, $fjA, $fjCustomer, $fjFree): string {
    $doc = $readInvoice($fjA->getId());
    (new \ReflectionProperty(Invoice::class, $property))->setValue($doc, $value);   // in memory only, never flushed
    return \Z77\Module\Debtor\Invoicing\DocumentStamp::of($doc, $fjCustomer, $fjFree);
};
check('FJ12 the stamp = the first 10 hex digits of SHA-256 over the canonical JSON of the version (keys in the documented order: v, kind, number, revision, dates, currency, price mode, recipient, subject, credit note of, lines, totals, taxes, payment); recomputed from the stored row it is the stored stamp; a changed subject, revision, due date or total gives another; a collision takes the next salt',
    \Z77\Module\Debtor\Invoicing\DocumentStamp::of($fjDocA, $fjCustomer, $fjFree) === $fjRowA['document_stamp'] && substr(hash('sha256', $fjCanon), 0, 10) === $fjRowA['document_stamp']
    && array_keys(json_decode($fjCanon, true)) === ['v', 'kind', 'number', 'revision', 'invoice_date', 'service_from', 'service_to', 'due_date', 'currency', 'price_mode', 'recipient', 'subject_label', 'subject', 'credit_note_of', 'lines', 'totals', 'taxes', 'payment']
    && json_decode($fjCanon, true)['totals']['gross'] === $fjDocA->getGrossTotal()->toDecimal() && json_decode($fjCanon, true)['recipient']['customer'] === $fjCustomer
    && count(array_unique([$fjRowA['document_stamp'], $fjAltered('subject', 'Anders'), $fjAltered('revision', 2), $fjAltered('dueDate', day('2027-03-01')), $fjAltered('grossTotal', chf('1.00'))])) === 5
    && ($fjSalted = \Z77\Module\Debtor\Invoicing\DocumentStamp::of($fjDocA, $fjCustomer, fn(string $s): bool => $s === $fjRowA['document_stamp'])) !== $fjRowA['document_stamp'] && preg_match('/^[0-9a-f]{10}$/', $fjSalted) === 1
    && throws(fn() => \Z77\Module\Debtor\Invoicing\DocumentStamp::canonical($service($wireDi())->preview($withTarget('qr', '2026-10-03')), 0), \LogicException::class),
    $fjCanon);
$fjPdfText = \Z77\Module\Debtor\Pdf\InvoicePdf::of($fjDocA, $wireDi())->withoutCompression()->output();
check('FJ13 the PDF prints the stamp small beside the number («ID …», decision 24); a draft\'s preview prints none',
    str_contains($fjPdfText, '(ID ' . $fjRowA['document_stamp'] . ')') && str_contains($fjPdfText, '(Rechnung ' . $fjRowA['number'] . ')')
    && !str_contains(\Z77\Module\Debtor\Pdf\InvoicePdf::of($service($wireDi())->preview($withTarget('qr', '2026-10-03')), $wireDi())->withoutCompression()->output(), '(ID '));

// Every later PDF of the version is the ARCHIVED file — PDF, ZIP, «Alle als ein PDF», the mail attachment.
$fjIds = $fjA->getId() . ',' . $fjB->getId();
$useRequest(['id' => (string) $fjA->getId()]);
$host = $fjInvoiceHost();
$host->pdfAction();
$fjSingle = $host->bytes['content'] ?? '';
$useRequest(['ids' => $fjIds]);
$host = $fjInvoiceHost();
$host->zipAction();
$fjZipFile = $base . '/fj.zip';
file_put_contents($fjZipFile, $host->bytes['content'] ?? '');
$fjZip = new \ZipArchive();
$fjZipped = [];
if ($fjZip->open($fjZipFile) === true) {
    for ($i = 0; $i < $fjZip->numFiles; $i++) {
        $fjZipped[] = (string) $fjZip->getFromIndex($i);
    }
    $fjZip->close();
}
$host = $fjInvoiceHost();
$host->pdfAllAction();
$fjAll = $host->bytes['content'] ?? '';
$fjMailPdf = \Z77\Module\Mailing\Attachments\AttachmentProviders::fromModules(DI::getModuleManager())->resolve('invoice-pdf:' . $fjA->getId())->bytes;
check('FJ14 delivery = the archive (owner decision O13): the single PDF, each ZIP entry and the mail attachment `invoice-pdf` are byte for byte the archived files; «Alle als ein PDF» is those files joined (PdfConcat) — its pages are the sum of theirs, and it reads back in the writer\'s shape',
    $fjSingle === $fjBytes($fjA->getId()) && $fjZipped === [$fjBytes($fjA->getId()), $fjBytes($fjB->getId())] && $fjMailPdf === $fjBytes($fjA->getId())
    && $fjAll === \Z77\Shared\Pdf\PdfConcat::of([$fjBytes($fjA->getId()), $fjBytes($fjB->getId())], 'Dokumente ' . $fjRowA['number'] . ' bis ' . $fjRowB['number'])
    && substr_count($fjAll, "/Type /Page\n") === substr_count($fjBytes($fjA->getId()), "/Type /Page\n") + substr_count($fjBytes($fjB->getId()), "/Type /Page\n")
    && str_starts_with(\Z77\Shared\Pdf\PdfConcat::of([$fjAll]), '%PDF-1.')
    && throws(fn() => \Z77\Shared\Pdf\PdfConcat::of(['kein PDF']), \InvalidArgumentException::class) && throws(fn() => \Z77\Shared\Pdf\PdfConcat::of([]), \InvalidArgumentException::class));

// A missing or altered archive file is an error, never a silent re-render.
$fjPath = $base . '/' . $fjRevA['file_path'];
$fjKeep = (string) file_get_contents($fjPath);
file_put_contents($fjPath, $fjKeep . "\n% altered");
$useRequest(['id' => (string) $fjA->getId()]);
$host = $fjInvoiceHost();
$host->pdfAction();
$fjAltered1 = [$host->redirectedTo, $host->messageService->flashes[0] ?? [], $host->bytes];
$fjMailThrows = throws(fn() => \Z77\Module\Mailing\Attachments\AttachmentProviders::fromModules(DI::getModuleManager())->resolve('invoice-pdf:' . $fjA->getId()), \RuntimeException::class);
@unlink($fjPath);
$useRequest(['id' => (string) $fjA->getId()]);
$host = $fjInvoiceHost();
$host->pdfAction();
$fjMissing = [$host->redirectedTo, $host->messageService->flashes[0] ?? []];
file_put_contents($fjPath, $fjKeep);
check('FJ15 an ALTERED archive file (SHA-256 mismatch) or a MISSING one: the PDF action goes back to the mask with the German sentence («Prüfsumme» / «fehlt», the file named) and delivers nothing; the mail attachment throws (a retry of the mail); restored, the file is delivered again',
    $fjAltered1[0] === '/backend/finance/invoice/edit?id=' . $fjA->getId() && ($fjAltered1[1][0] ?? '') === 'error' && str_contains($fjAltered1[1][1] ?? '', 'Prüfsumme') && $fjAltered1[2] === []
    && $fjMailThrows && ($fjMissing[1][0] ?? '') === 'error' && str_contains($fjMissing[1][1] ?? '', 'fehlt') && str_contains($fjMissing[1][1] ?? '', $fjRevA['file_path'])
    && (new \Z77\Module\Debtor\Pdf\InvoiceArchive($wireDi()))->pdf($readInvoice($fjA->getId())) === $fjKeep);

// The Faktura-Journal screen.
$useRequest([]);
$host = $fjHost();
$host->listAction();
$fjHtml = $fjList($host);
$fjAct  = $renderSlot($host, 'hc1');
$fjTool = $renderSlot($host, 'hc2');
$fjGross = $readInvoice($fjA->getId())->getGrossTotal()->add($readInvoice($fjB->getId())->getGrossTotal());
check('FJ16 the journal list (tab «Im Journal»): exactly the issued documents in number order, a standard list (fetch region, the state icon opens the mask as a window, the stamp per row); the pending band «2 Dokumente im Journal · noch nicht verbucht · Total …»; the totals per VAT code and in all under the list',
    array_map(fn($d) => (int) $d->getId(), $host->context['documents']) === [$fjA->getId(), $fjB->getId()] && $host->context['totals']['count'] === 2
    && $host->context['totals']['gross'] === $fjGross->toDecimal() && array_column($host->context['totals']['vat'], 'code') === ['UN']
    && str_contains($fjHtml, 'data-fetch-region="invoice-journal-find-list"') && str_contains($fjHtml, 'data-window-open="/backend/finance/invoice/edit?id=' . $fjA->getId() . '"')
    && str_contains($fjHtml, $fjRowA['document_stamp']) && str_contains($fjHtml, 'data-journal-pending="2"') && str_contains($fjHtml, 'data-journal-totals') && str_contains($fjHtml, 'data-journal-grand-total'),
    strip_tags($fjHtml));
check('FJ17 the recipe (backend-screen.md): the action cell is «Journal verbuchen …» (a green confirm to the confirmation page); the toolbar the tabs «Im Journal» · «Verbuchte Journale» and the tool «Journal drucken»; the help at the right end of the toolbar (HELP-003) with field sections',
    str_contains($fjAct, 'href="/backend/finance/invoice-journal/confirm-post"') && str_contains($fjAct, 'be-btn--confirm') && str_contains($fjAct, 'Journal verbuchen …') && !str_contains($fjAct, 'disabled')
    && str_contains($fjTool, '>Im Journal</a>') && str_contains($fjTool, '>Verbuchte Journale</a>') && str_contains($fjTool, 'href="/backend/finance/invoice-journal/pdf"') && str_contains($fjTool, 'Journal drucken')
    && $host->help->has() && $host->help->inToolbar() && $host->help->title() === 'Hilfe: Faktura-Journal'
    && str_contains($renderer->partial('Backend/InvoiceJournalController/list.help', []), 'data-help-field="f_nr"'));
$useRequest(['view' => 'issued']);
$host = $fjInvoiceHost();
$host->listAction();
check('FJ18 the document list has the tab «Fakturiert» (issued invoices, no selection checkbox — they are issued already) between «In Fakturierung» and «Verbucht» (since step 4 followed by «Ersetzt» · «Gelöscht»)',
    array_values($host->context['views']) === ['In Fakturierung', 'Fakturiert', 'Verbucht', 'Gutschriften', 'Ersetzt', 'Gelöscht']
    && in_array($fjA->getId(), array_map(fn($d) => (int) $d->getId(), $host->context['documents']), true) && array_filter($host->context['documents'], fn($d) => !$d->isInJournal()) === []
    && !str_contains($renderer->partial('Backend/InvoiceController/listAction', $host->context), 'form="invoice-finalize"'));

// Blocked: a document flagged by its source (the seam of step 5, set here in SQL).
$db->executeStatement("UPDATE invoice SET reissue_needed = 'Betrag geändert (Harness)' WHERE id = ?", [$fjB->getId()]);
$useRequest([]);
$host = $fjHost();
$host->listAction();
$fjBlockedHtml = $fjList($host);
$fjBlockedAct  = $renderSlot($host, 'hc1');
$useRequest(['_origin' => 'region:invoice-journal-find-list']);
$GLOBALS['z77TestFetch'] = true;
$host = $fjHost();
$host->confirmPostAction();
$GLOBALS['z77TestFetch'] = false;
$fjBlockedConfirm = $renderMain($host);
$fjJ1 = $journalCount();
check('FJ19 BLOCKED (decision 9): a document with «Neu fakturieren nötig» — the action cell OPENS the posting window (E16), the red band names the document and the reason; the window shows ONLY the errors (the document linked to its mask, the reason), no summary, no button, no pairs; post() refuses `blocked` — nothing posted',
    !str_contains($fjBlockedAct, 'disabled') && str_contains($fjBlockedAct, 'data-window-open="/backend/finance/invoice-journal/confirm-post" data-origin="region:invoice-journal-find-list"')
    && str_contains($fjBlockedHtml, 'data-journal-blocked="1"') && str_contains($fjBlockedHtml, 'Betrag geändert (Harness)') && str_contains($fjBlockedHtml, 'Neu fakturieren nötig')
    && str_contains($fjBlockedConfirm, 'data-post-confirm="errors"') && str_contains($fjBlockedConfirm, 'data-window="invoice-journal-post" data-window-entity="invoice-journal:open"')
    && str_contains($fjBlockedConfirm, 'Verbuchen gesperrt') && str_contains($fjBlockedConfirm, 'data-window-open="/backend/finance/invoice/edit?id=' . $fjB->getId() . '"') && str_contains($fjBlockedConfirm, 'Betrag geändert (Harness)')
    && !str_contains($fjBlockedConfirm, 'type="submit"') && !str_contains($fjBlockedConfirm, 'name="doc[]"') && !str_contains($fjBlockedConfirm, 'data-post-confirm-facts')
    && $fjRefused(fn() => $fjJournal()->post($wireDi()->getRepository(Invoice::class)->journalVersions())) === \Z77\Module\Debtor\Services\JournalRefusedException::BLOCKED
    && $journalCount() === $fjJ1 && $stateOf($fjB->getId()) === 'issued' && $fjPosted() === $fjP0, strip_tags($fjBlockedConfirm));
$db->executeStatement('UPDATE invoice SET reissue_needed = NULL WHERE id = ?', [$fjB->getId()]);

// The journal list as PDF.
$useRequest([]);
$host = $fjHost();
$host->pdfAction();
$fjListPdf = \Z77\Module\Debtor\Pdf\JournalPdf::render($fjJournal()->pending(), $fjJournal()->totals(), $fjJournal()->preview($fjJournal()->pending()), null, null, 'CHF')->withoutCompression()->output();
check('FJ20 «Journal drucken»: the journal list as a PDF (faktura-journal.pdf) — every document with number and stamp, the totals per VAT code, the grand total and the entries the posting books per account',
    ($host->bytes['mime'] ?? '') === 'application/pdf' && ($host->bytes['filename'] ?? '') === 'faktura-journal.pdf' && str_starts_with($host->bytes['content'] ?? '', '%PDF-')
    && str_contains($fjListPdf, '(Faktura-Journal)') && str_contains($fjListPdf, '(' . $fjRowA['number'] . ')') && str_contains($fjListPdf, '(' . $fjRowA['document_stamp'] . ')')
    && str_contains($fjListPdf, '(MWST je Code)') && str_contains($fjListPdf, '(Total)') && str_contains($fjListPdf, 'summiert je Konto'),
    json_encode([$host->bytes['mime'] ?? null, $host->bytes['filename'] ?? null, str_contains($fjListPdf, '(Faktura-Journal)'), str_contains($fjListPdf, '(' . $fjRowA['number'] . ')'), str_contains($fjListPdf, '(' . $fjRowA['document_stamp'] . ')'), str_contains($fjListPdf, '(MWST je Code)'), str_contains($fjListPdf, '(Total)'), str_contains($fjListPdf, 'summiert je Konto')]));

// The confirmation, then a document issued behind its back: the posting is refused `changed`.
$useRequest([]);
$host = $fjHost();
$host->confirmPostAction();
$fjConfirm = $renderMain($host);
$fjSeen    = array_map(fn($d) => $d->getId() . ':' . $d->getVersion(), $host->context['documents']);
$fjPreview = $host->context['preview'];
check('FJ21 the confirmation «Journal verbuchen …» (the shared window E16; here the no-script PAGE): the SHORT summary — count, total, VAT per code — and the one green «Jetzt buchen» (POST, CSRF field) carrying every document as {id}:{version}; no date, no entries per account on screen; the preview behind it balances (Σ debit = Σ credit); its help attached',
    $host->layoutManager->sections['main'] === ['Backend/InvoiceJournalController/confirmPost'] && str_contains($fjConfirm, 'action="/backend/finance/invoice-journal/post"') && str_contains($fjConfirm, 'name="csrf_token"')
    && str_contains($fjConfirm, '<button type="submit" class="be-btn be-btn--confirm">Jetzt buchen</button>') && array_filter($fjSeen, fn($p) => !str_contains($fjConfirm, 'name="doc[]" value="' . $p . '"')) === [] && count($fjSeen) === 2
    && str_contains($fjConfirm, 'data-post-confirm="summary"') && str_contains($fjConfirm, 'data-post-confirm-facts') && str_contains($fjConfirm, 'data-post-confirm-vat') && str_contains($fjConfirm, '>UN<')
    && !str_contains($fjConfirm, 'data-window-form') && !str_contains($fjConfirm, 'data-journal-preview') && str_contains($fjConfirm, '>Faktura-Journal verbuchen</h2>') && str_contains($fjConfirm, '>Zum Journal</a>')
    && $fjPreview['entries'] === 2 && $host->help->has()
    && array_reduce($fjPreview['rows'], fn(Money $s, array $r) => $s->add($r['debit']), chf('0.00'))->equals(array_reduce($fjPreview['rows'], fn(Money $s, array $r) => $s->add($r['credit']), chf('0.00'))), strip_tags($fjConfirm));
$fjD = $service($wireDi())->invoice($withTarget('qr', '2026-10-05'));
$service($wireDi())->issue([$at($fjD->getId())]);
$useRequest([], ['doc' => $fjSeen]);
$host = $fjHost();
$host->postAction();
$useRequest([], ['doc' => $fjSeen, '_origin' => 'region:invoice-journal-find-list']);
$GLOBALS['z77TestFetch'] = true;
$fjWinHost = $fjHost();
$fjWinRefused = $fjWinHost->postAction();
$GLOBALS['z77TestFetch'] = false;
$fjWinEnv = $fjWinRefused instanceof \Z77\Core\Http\Response\FetchResponse ? (fn() => $this->build())->call($fjWinRefused) : [];
check('FJ22 a document issued after the confirmation: «Journal verbuchen» with the pairs seen is refused `changed` («ein Dokument ins Faktura-Journal gekommen») — nothing posted (always the whole journal, owner decision O7); as a page back to the journal with the error, in the window the error and the window re-rendered (open-window replace)',
    $host->redirectedTo === '/backend/finance/invoice-journal/list' && ($host->messageService->flashes[0][0] ?? '') === 'error' && str_contains($host->messageService->flashes[0][1] ?? '', 'ins Faktura-Journal gekommen')
    && ($fjWinEnv['status'] ?? '') === 'error' && ($fjWinEnv['commands'] ?? []) === [['action' => 'open-window', 'url' => '/backend/finance/invoice-journal/confirm-post', 'replace' => true]]
    && ($fjWinHost->messageService->flashes[0][0] ?? '') === 'error' && str_contains($fjWinHost->messageService->flashes[0][1] ?? '', 'ins Faktura-Journal gekommen')
    && $journalCount() === $fjJ1 && $stateOf($fjA->getId()) === 'issued' && $stateOf($fjD->getId()) === 'issued' && $fjPosted() === $fjP0, json_encode($fjWinEnv, JSON_UNESCAPED_UNICODE));

// A document dated in 2027 — a year without a fiscal year: the ledger refuses, the WHOLE posting rolls back.
$fjE = $service($wireDi())->invoice($withTarget('qr', '2027-01-12'));
$service($wireDi())->issue([$at($fjE->getId())]);
$useRequest([], ['doc' => $fjPairs()]);
$host = $fjHost();
$host->postAction();
check('FJ23 the bookkeeping refuses one document (2027 has no fiscal year): the posting of the whole journal rolls back — every document still issued, no journal entry, no protocol; the error names the refusal',
    $host->redirectedTo === '/backend/finance/invoice-journal/list' && ($host->messageService->flashes[0][0] ?? '') === 'error' && str_contains($host->messageService->flashes[0][1] ?? '', 'Nichts wurde verbucht')
    && $journalCount() === $fjJ1 && $fjPosted() === $fjP0 && array_map($stateOf, [$fjA->getId(), $fjB->getId(), $fjD->getId(), $fjE->getId()]) === ['issued', 'issued', 'issued', 'issued'],
    json_encode($host->messageService->flashes, JSON_UNESCAPED_UNICODE));

// The year close (owner decision O1) and what an issued document refuses before the posting.
$fjUnposted = fn(string $from, string $to): array => array_map(fn(array $r) => (int) $r['id'], $wireDi()->getRepository(Invoice::class)->unpostedBetween(day($from), day($to), 10000)['rows']);
$fjIn26     = $fjUnposted('2026-01-01', '2026-12-31');
$fjIn27     = $fjUnposted('2027-01-01', '2027-12-31');
$fjCloseA   = $fjYc('2026-10-03', '2026-10-03');   // A's day — the first ten are named one by one
$fjMsgA     = array_values(array_filter($fjCloseA->blocking(), fn($f) => $f->reference === 'invoice:' . $fjA->getId()))[0]->message ?? '';
check('FJ24 the year close 2026 is BLOCKED by the issued documents dated in 2026 («Rechnung … ist fakturiert, aber nicht verbucht — im Faktura-Journal «Journal verbuchen».»); the one dated 2027 does not block 2026 (O1) — it blocks 2027',
    $fjYc('2026-01-01', '2026-12-31')->isBlocked() && in_array($fjA->getId(), $fjIn26, true) && in_array($fjD->getId(), $fjIn26, true) && !in_array($fjE->getId(), $fjIn26, true) && in_array($fjE->getId(), $fjIn27, true)
    && $fjCloseA->isBlocked() && str_contains($fjMsgA, 'Rechnung ' . $fjRowA['number'] . ' vom 03.10.2026') && str_contains($fjMsgA, 'fakturiert, aber nicht verbucht') && str_contains($fjMsgA, 'Journal verbuchen')
    && in_array('invoice:' . $fjE->getId(), array_map(fn($f) => $f->reference, $fjYc('2027-01-01', '2027-12-31')->blocking()), true), $fjMsgA);
check('FJ25 before the posting an issued invoice takes no payment (`not-posted`, O6) and no credit note («steht im Faktura-Journal … erst nach «Journal verbuchen»»)',
    caught(fn() => (new PaymentService($wireDi(), 'tester'))->record(new PaymentDraft($fjA->getId(), day('2026-11-20'), chf('10.00'), chf('0.00'), chf('0.00'))), PaymentRefusedException::class)?->reason === 'not-posted'
    && str_contains((string) caught(fn() => $service($wireDi())->invoice(InvoiceDraft::creditNote($fjA->getId(), $mid, day('2026-11-20'), 'CHF', [LineDraft::lumpSum('Gutschrift', chf('10.00'), 'UN', '3400')])), InvoiceRefusedException::class)?->getMessage(), 'erst nach «Journal verbuchen»'));

// 2027 opened: «Journal verbuchen» through the screen posts the whole journal.
(new \Z77\Module\Financial\Services\FiscalYearService($wireDi()))->open(new \Z77\Module\Financial\Entities\FiscalYear('2027', day('2027-01-01'), day('2027-12-31')));
$useRequest([]);
$host = $fjHost();
$host->confirmPostAction();
$fjSeen    = array_map(fn($d) => $d->getId() . ':' . $d->getVersion(), $host->context['documents']);
$fjPreview = $host->context['preview'];
$fjSigned  = array_reduce($host->context['documents'], fn(Money $s, Invoice $d) => $s->add($d->getGrossTotal()->multiply($d->kind()->sign())), chf('0.00'));
$fjNumbers = array_map(fn($d) => (int) $d->getNumber(), $host->context['documents']);
// «Jetzt buchen» in the window (fetched): the answer closes it and reloads the list region it came from.
$useRequest([], ['doc' => $fjSeen, '_origin' => 'region:invoice-journal-find-list']);
$GLOBALS['z77TestFetch'] = true;
$host = $fjHost();
$fjPostAnswer = $host->postAction();
$GLOBALS['z77TestFetch'] = false;
$fjPostEnv  = $fjPostAnswer instanceof \Z77\Core\Http\Response\FetchResponse ? (fn() => $this->build())->call($fjPostAnswer) : [];
$fjProtocol = $db->fetchAssociative('SELECT * FROM invoice_journal_posting ORDER BY id DESC LIMIT 1');
$fjAll4     = [$fjA->getId(), $fjB->getId(), $fjD->getId(), $fjE->getId()];
$fjRefs     = array_map(fn(int $id) => (string) $invoiceRow($id)['ledger_entry_ref'], $fjAll4);
$fjLedger   = [];
foreach ($fjRefs as $fjRef) {
    foreach ($entryLines($fjRef) as $fjLine) {
        $fjLedger[$fjLine['account_number']] = ($fjLedger[$fjLine['account_number']] ?? chf('0.00'))->add(chf((string) $fjLine['debit'])->subtract(chf((string) $fjLine['credit'])));
    }
}
$fjPreviewNet = [];
foreach ($fjPreview['rows'] as $fjRow) {
    $fjPreviewNet[$fjRow['account']] = $fjRow['debit']->subtract($fjRow['credit']);
}
check('FJ26 «Journal verbuchen» (JournalPostingService::post(), ONE unit of work): all four final, posted by «buchhalter» / at, each naming the ONE protocol (count 4, first / last number, the signed gross total, who / when); one journal entry each with the key invoice:{id}:final on its INVOICE date; the window\'s answer closes it and reloads the list region, with the flash',
    array_map($stateOf, $fjAll4) === ['final', 'final', 'final', 'final'] && $journalCount() === $fjJ1 + 4 && $fjPosted() === $fjP0 + 1
    && (int) $fjProtocol['document_count'] === 4 && (int) $fjProtocol['first_number'] === min($fjNumbers) && (int) $fjProtocol['last_number'] === max($fjNumbers)
    && $fjProtocol['gross_total'] === $fjSigned->toDecimal() && $fjProtocol['posted_by'] === 'buchhalter'
    && array_filter($fjAll4, fn(int $id) => (int) $invoiceRow($id)['journal_posting_id'] !== (int) $fjProtocol['id'] || $invoiceRow($id)['posted_by'] !== 'buchhalter' || $invoiceRow($id)['posted_at'] === null) === []
    && $entryRow($fjRefs[3])['idempotency_key'] === 'invoice:' . $fjE->getId() . ':final' && $entryRow($fjRefs[3])['entry_date'] === '2027-01-12' && $entryRow($fjRefs[0])['entry_date'] === '2026-10-03'
    && ($fjPostEnv['status'] ?? '') === 'success' && ($fjPostEnv['commands'] ?? []) === [['action' => 'close-window'], ['action' => 'refresh-region', 'name' => 'invoice-journal-find-list']]
    && ($host->messageService->flashes[0][0] ?? '') === 'success' && str_contains($host->messageService->flashes[0][1] ?? '', 'Journal verbucht: 4 Dokumente'),
    json_encode([$fjProtocol, $host->messageService->flashes, $fjPostEnv], JSON_UNESCAPED_UNICODE));
check('FJ27 the preview IS the posting: what the confirmation showed per account (receivable, revenue, rounding) is what the ledger now holds on those accounts for the four entries (the VAT lines by their category\'s account)',
    $fjPreview['entries'] === 4 && isset($fjPreviewNet['1100'], $fjPreviewNet['3400'], $fjLedger['1100'], $fjLedger['3400'])
    && $fjPreviewNet['1100']->equals($fjLedger['1100']) && $fjPreviewNet['3400']->equals($fjLedger['3400'])
    && array_reduce($fjLedger, fn(Money $s, Money $m) => $s->add($m), chf('0.00'))->isZero(),
    json_encode([array_map(fn(Money $m) => $m->toDecimal(), $fjPreviewNet), array_map(fn(Money $m) => $m->toDecimal(), $fjLedger)]));
check('FJ28 after the posting the invoice is payable (the open amount = its gross) and the journal is empty — the action cell disabled «leer»',
    (new InvoicingService($wireDi(), 'tester'))->openAmount($readInvoice($fjA->getId()))->toDecimal() === $readInvoice($fjA->getId())->getGrossTotal()->toDecimal()
    && $wireDi()->getRepository(Invoice::class)->journalVersions() === []
    && (function () use ($useRequest, $fjHost, $renderSlot): bool { $useRequest([]); $h = $fjHost(); $h->listAction(); $a = $renderSlot($h, 'hc1'); return str_contains($a, 'disabled') && str_contains($a, 'leer'); })());

// The tab «Verbuchte Journale» and a posted batch's journal list.
$useRequest(['view' => 'posted']);
$host = $fjHost();
$host->listAction();
$fjPostedHtml = $fjList($host);
$useRequest(['posting' => (string) $fjProtocol['id']]);
$hostPdf = $fjHost();
$hostPdf->pdfAction();
$useRequest(['posting' => '999999']);
$hostGone = $fjHost();
$hostGone->pdfAction();
check('FJ29 «Verbuchte Journale»: the protocols newest first, each with its journal list (a helper icon → pdf?posting=); the posted batch reprints (faktura-journal-<id>.pdf); an unknown protocol goes back with an error',
    (int) ($host->context['protocols'][0] ?? null)?->getId() === (int) $fjProtocol['id'] && str_contains($fjPostedHtml, 'href="/backend/finance/invoice-journal/pdf?posting=' . $fjProtocol['id'] . '"')
    && str_contains($fjPostedHtml, 'data-fetch-region="invoice-journal-posted-list"') && str_contains($fjPostedHtml, 'buchhalter')
    && ($hostPdf->bytes['filename'] ?? '') === 'faktura-journal-' . $fjProtocol['id'] . '.pdf' && str_starts_with($hostPdf->bytes['content'] ?? '', '%PDF-')
    && $hostGone->redirectedTo === '/backend/finance/invoice-journal/list?view=posted' && ($hostGone->messageService->flashes[0][0] ?? '') === 'error');

$fjFound = static function (array $query) use ($useRequest, $fjHost): array {
    $useRequest(['view' => 'posted'] + $query);
    $host = $fjHost();
    $host->listAction();

    return array_map(static fn(object $p): int => (int) $p->getId(), $host->context['protocols']);
};
$fjId = (int) $fjProtocol['id'];
check('FJ29a every column of «Verbuchte Journale» searches in the database (owner 2026-12-20): the day, who, how many, a number INSIDE the journal\'s range, the exact total, all AND-ed; another value finds nothing; each sort answers with the same journals',
    $fjFound(['f_posted' => date('d.m.Y', strtotime($fjProtocol['posted_at'])), 'f_by' => 'BUCH', 'f_count' => '4', 'f_numbers' => (string) ((int) $fjProtocol['first_number'] + 1), 'f_total' => $fjProtocol['gross_total']]) === [$fjId]
    && !in_array($fjId, $fjFound(['f_numbers' => (string) ((int) $fjProtocol['last_number'] + 1)]), true) && $fjFound(['f_posted' => '2001']) === [] && $fjFound(['f_by' => 'zz_none']) === []
    && array_filter(['posted', 'by', 'count', 'numbers', 'total'], static fn(string $sort): bool => !in_array($fjId, $fjFound(['sort' => $sort]), true) || count($fjFound(['sort' => $sort])) !== count($fjFound([]))) === []);

// A credit note and an invoice in the journal: the totals are SIGNED (a credit note reduces).
$fjCn = $service($wireDi())->invoice(InvoiceDraft::creditNote($fjA->getId(), $mid, day('2026-10-21'), 'CHF', [LineDraft::lumpSum('Gutschrift', chf('50.00'), 'UN', '3400')]));
$fjC  = $service($wireDi())->invoice($withTarget('qr', '2026-10-22'));
$service($wireDi())->issue([$at($fjCn->getId()), $at($fjC->getId())]);
$fjTot = $fjJournal()->totals();
$fjCnDoc = $readInvoice($fjCn->getId());
$fjCDoc  = $readInvoice($fjC->getId());
$fjProt2 = $postJournal();
check('FJ30 a credit note in the journal counts NEGATIVE: gross = invoice − credit note, the VAT base and tax per code the same; posted, its entry carries credit-note:{id}:final and the protocol the signed total',
    $fjTot['count'] === 2 && $fjTot['gross'] === $fjCDoc->getGrossTotal()->subtract($fjCnDoc->getGrossTotal())->toDecimal()
    && $fjTot['vat'][0]['tax'] === $fjCDoc->getTaxTotal()->subtract($fjCnDoc->getTaxTotal())->toDecimal()
    && $stateOf($fjCn->getId()) === 'final' && $entryRow((string) $invoiceRow($fjCn->getId())['ledger_entry_ref'])['idempotency_key'] === 'credit-note:' . $fjCn->getId() . ':final'
    && $fjProt2->getGrossTotal()->toDecimal() === $fjTot['gross'], json_encode($fjTot));

// finalize() — issue AND post in one step, the dunning fee's path (decision 2): stamped and archived too, no protocol.
$fjF = $service($wireDi())->invoice($withTarget('qr', '2026-10-23'));
$fjJ2 = $journalCount();
$service($wireDi())->finalize([$at($fjF->getId())]);
$fjRowF = $invoiceRow($fjF->getId());
check('FJ31 finalize() (issue and post at once — the dunning fee, ADR-054 decision 2): final, stamped, its PDF archived (revision 1), issued and posted by the same actor, one journal entry, NO journal protocol — it never enters the Faktura-Journal',
    $fjRowF['state'] === 'final' && preg_match('/^[0-9a-f]{10}$/', (string) $fjRowF['document_stamp']) === 1 && ($fjFile($fjF->getId())['document_stamp'] ?? '') === $fjRowF['document_stamp']
    && is_file($base . '/' . $fjFile($fjF->getId())['file_path']) && $fjRowF['issued_by'] === 'tester' && $fjRowF['posted_by'] === 'tester'
    && $fjRowF['journal_posting_id'] === null && $journalCount() === $fjJ2 + 1);

// A failure while archiving rolls everything back — and removes the files already written in that batch.
$fjG = $service($wireDi())->invoice($withTarget('qr', '2026-10-24'));
$fjH = $service($wireDi())->invoice($withTarget('qr', '2028-02-01'));
@mkdir($base . '/data/archive/debtor', 0777, true);
file_put_contents($base . '/data/archive/debtor/2028', 'a file where the year directory belongs');
$service($wireDi())->prepareDocumentRanges([day('2026-10-24'), day('2028-02-01')]);   // the ranges exist ahead (committed) — what the snapshot compares
$fjBefore26 = $archiveFiles();
$fjRanges   = $db->fetchAllKeyValue("SELECT name, last_number FROM number_range WHERE name LIKE 'document.%'");
$fjFail     = caught(fn() => $service($wireDi())->issue([$at($fjG->getId()), $at($fjH->getId())]), \RuntimeException::class);
@unlink($base . '/data/archive/debtor/2028');
check('FJ32 the archive cannot be written (the 2028 directory is a file): «Fakturieren» of the batch rolls back WHOLE — both still drafts without a number, no range moved, no revision row — and the 2026 PDF written before the failure is removed again',
    $fjFail !== null && str_contains($fjFail->getMessage(), 'InvoiceArchive') && $stateOf($fjG->getId()) === 'invoicing' && $stateOf($fjH->getId()) === 'invoicing'
    && $invoiceRow($fjG->getId())['number'] === null && $archiveFiles() === $fjBefore26
    && $db->fetchAllKeyValue("SELECT name, last_number FROM number_range WHERE name LIKE 'document.%'") == $fjRanges
    && (int) $db->fetchOne('SELECT COUNT(*) FROM invoice_revision WHERE invoice_id IN (?, ?)', [$fjG->getId(), $fjH->getId()]) === 0);
$service($wireDi())->discard($fjG->getId(), (int) $invoiceRow($fjG->getId())['version']);
$service($wireDi())->discard($fjH->getId(), (int) $invoiceRow($fjH->getId())['version']);

// Mount, navigation, Rule 7, the rename.
$fjSeed = array_column(json_decode(file_get_contents($package . '/data/framework/routing/navigation.d/module-debtor.json'), true), null, 'key');
$fjTpl  = '';
foreach (glob($package . '/res/view/templates/Backend/InvoiceJournalController/*.php') as $file) {
    $fjTpl .= file_get_contents($file);
}
$fjLayout = \Z77\Module\Debtor\Ui\InvoiceJournalLayout::config();
check('FJ33 mounted like the other debtor screens: host InvoiceJournalController + its config under module-backend Finance, the layout pins the fragment\'s listAction; the seed puts «Faktura-Journal» (invoice-journal/list, group finance) into «Auftragswesen» right after «Rechnungen»; the templates carry no script (Rule 7)',
    is_file($pkgRoot . '/module-backend/src/Ui/Controllers/Finance/InvoiceJournalController.php') && is_file($pkgRoot . '/module-backend/src/Ui/Config/Finance/invoiceJournalControllerConfig.inc.php')
    && ($fjLayout['levelElements']['body']['main'][0]['path'] ?? '') === 'Backend/InvoiceJournalController'
    && ($fjSeed['faktura-journal']['parent_key'] ?? null) === 'auftraege' && $fjSeed['faktura-journal']['controller'] === 'invoice-journal' && $fjSeed['faktura-journal']['group'] === 'finance'
    && $fjSeed['faktura-journal']['sort_key'] === $fjSeed['rechnungen']['sort_key'] + 1 && $fjSeed['debitoren']['sort_key'] > $fjSeed['faktura-journal']['sort_key']
    && $fjTpl !== '' && !str_contains($fjTpl, '<script') && !str_contains($fjTpl, 'onclick='));
$fjWords = [];
foreach (['module-debtor/src', 'module-debtor/res', 'module-order/src', 'module-order/res'] as $dir) {
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname($package) . '/' . $dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
        if (!str_ends_with($file->getFilename(), '.php')) {
            continue;
        }
        foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
            if (is_array($token) && in_array($token[0], [T_CONSTANT_ENCAPSED_STRING, T_INLINE_HTML, T_ENCAPSED_AND_WHITESPACE], true) && str_contains($token[1], 'Buchungsdruck')) {
                $fjWords[] = $file->getFilename() . ':' . $token[2];
            }
        }
    }
}
check('FJ34 the rename (owner decision O10): no text the user reads in debtor or order says «Buchungsdruck» any more — buttons, titles, help, flashes, refusals read «Fakturieren» (comments may keep the history; the routes keep their names)',
    $fjWords === [], json_encode($fjWords));


// ── FJ (step 4). Corrections of an issued document: revision or replacement (ADR-054 decisions 8, 10, 11, 23; owner 2026-10-23) ──
// Runs after step 3's block (or from the FJ checkpoint): what is still in the journal is posted first, so the block starts empty.

echo "FJ. Faktura-Journal step 4 — correct an issued invoice: classify, revision (same number, archive r2), replacement (new number, «ersetzt Rechnung …»), the tabs «Ersetzt» / «Gelöscht», delete with a reason\n";
if ($wireDi()->getRepository(Invoice::class)->journalVersions() !== []) {
    $postJournal();
}
$f4Draft = function (string $date = '2026-10-10', string $text = 'Beratung', string $price = '150.00', string $account = '3400', ?int $contact = null, string $target = 'qr') use (&$mid): InvoiceDraft {
    return InvoiceDraft::invoice($contact ?? $mid, day($date), day($date), 'CHF', [LineDraft::service($text, '2.000', 'h', chf($price), 'UN', $account)], paymentTargetCode: $target);
};
$f4Issue = function (InvoiceDraft $draft) use ($service, $wireDi, $at): int {
    $doc = $service($wireDi())->invoice($draft);
    $service($wireDi())->issue([$at((int) $doc->getId())]);
    return (int) $doc->getId();
};
$f4Kind = fn(int $id, InvoiceDraft $draft) => $service($wireDi())->classify($readInvoice($id), $draft);
$f4Revs = fn(int $id): array => $db->fetchAllAssociative('SELECT * FROM invoice_revision WHERE invoice_id = ? ORDER BY revision', [$id]);
// Another active debtor with an address (the customer change, owner decision O4).
$f4Other = 0;
foreach ($wireDi()->getRepository(DebtorProfile::class)->findAll() as $f4Profile) {
    $f4C = $f4Profile->getContact();
    if ($f4C !== null && $f4C->getId() !== $mid && $f4C->isActive() && $f4Profile->isActive() && $service($wireDi())->invoiceAddressOf($f4C) !== null) {
        $f4Other = (int) $f4C->getId();
        break;
    }
}
$f4A = $f4Issue($f4Draft());
$f4RowA = $invoiceRow($f4A);
$f4K = [
    'same'    => $f4Kind($f4A, $f4Draft()),
    'text'    => $f4Kind($f4A, $f4Draft(text: 'Beratung vor Ort')),
    'day'     => $f4Kind($f4A, $f4Draft('2026-10-20')),
    'account' => $f4Kind($f4A, $f4Draft(account: '3200')),
    'price'   => $f4Kind($f4A, $f4Draft(price: '160.00')),
    'month'   => $f4Kind($f4A, $f4Draft('2026-11-02')),
    'type'    => $f4Kind($f4A, $f4Draft(target: 'bank')),
    'party'   => $f4Other > 0 ? $f4Kind($f4A, $f4Draft(contact: $f4Other)) : null,
];
check('FJ40 classify() — the decision rule of ADR-054 decision 8: the same content → none; a text, a day within the month, a revenue account → REVISION (named «Positionen», «Rechnungsdatum», «Ertragskonto»); the amount, the month, the payment reference type and the customer (O4) → REPLACEMENT with the reason («Betrag geändert (600.00 → 640.00)»); nothing written by asking',
    $f4K['same']->isNone() && $f4K['text']->isRevision() && $f4K['text']->reasons === ['Positionen']
    && $f4K['day']->isRevision() && in_array('Rechnungsdatum', $f4K['day']->reasons, true) && $f4K['account']->isRevision() && $f4K['account']->reasons === ['Ertragskonto']
    && $f4K['price']->isReplacement() && str_contains($f4K['price']->summary(), 'Betrag geändert') && $f4K['month']->isReplacement() && str_contains($f4K['month']->summary(), 'Rechnungsmonat')
    && $f4K['type']->isReplacement() && str_contains($f4K['type']->summary(), 'Referenzart') && $f4Other > 0 && $f4K['party']->isReplacement() && str_contains($f4K['party']->summary(), 'Kunde geändert')
    && (int) $invoiceRow($f4A)['version'] === (int) $f4RowA['version'],
    json_encode(array_map(fn($c) => $c?->kind . ':' . $c?->summary(), $f4K), JSON_UNESCAPED_UNICODE));

// The REVISION: same number, revision 2, a new stamp, r2 archived beside r1.
$f4R1   = $f4Revs($f4A)[0];
$f4R1b  = (string) file_get_contents($base . '/' . $f4R1['file_path']);
$f4Rev  = $service($wireDi())->revise($f4A, (int) $f4RowA['version'], $f4Draft(text: 'Beratung vor Ort'), \Z77\Module\Debtor\Invoicing\Correction::REVISION);
$f4Row2 = $invoiceRow($f4A);
$f4Rs   = $f4Revs($f4A);
check('FJ41 revise() → a REVISION: the same row and number, revision 2, a NEW stamp; the QR reference unchanged; two invoice_revision rows — r1 and its file untouched (SHA-256 as recorded), r2 at <number>-r2-<stamp>.pdf with the reason; still issued, nothing posted, the version moved once',
    (int) $f4Rev->getId() === $f4A && $f4Row2['number'] === $f4RowA['number'] && (int) $f4Row2['revision'] === 2 && $f4Row2['document_stamp'] !== $f4RowA['document_stamp']
    && $f4Row2['pay_reference'] === $f4RowA['pay_reference'] && $f4Row2['state'] === 'issued' && $f4Row2['ledger_entry_ref'] === null && (int) $f4Row2['version'] > (int) $f4RowA['version']
    && count($f4Rs) === 2 && $f4Rs[0]['file_sha256'] === hash('sha256', $f4R1b) && $f4Rs[0]['document_stamp'] === $f4RowA['document_stamp']
    && $f4Rs[1]['document_stamp'] === $f4Row2['document_stamp'] && $f4Rs[1]['file_path'] === 'data/archive/debtor/2026/' . $f4Row2['number'] . '-r2-' . $f4Row2['document_stamp'] . '.pdf'
    && is_file($base . '/' . $f4Rs[1]['file_path']) && str_contains((string) $f4Rs[1]['reason'], 'Positionen') && $lineRows($f4A)[0]['text'] === 'Beratung vor Ort',
    json_encode([$f4RowA, $f4Row2, $f4Rs], JSON_UNESCAPED_UNICODE));
$f4Pdf2 = \Z77\Module\Debtor\Pdf\InvoicePdf::of($readInvoice($f4A), $wireDi())->withoutCompression()->output();
$f4Arch = new \Z77\Module\Debtor\Pdf\InvoiceArchive($wireDi());
check('FJ42 the archive keeps every version: the current PDF is r2\'s file («ID <stamp> · Version 2» printed), pdfOfRevision(1) is r1\'s bytes unchanged, revisionsOf() lists both oldest first',
    $f4Arch->pdf($readInvoice($f4A)) === (string) file_get_contents($base . '/' . $f4Rs[1]['file_path']) && str_contains($f4Pdf2, 'Version 2')
    && $f4Arch->pdfOfRevision($readInvoice($f4A), 1) === $f4R1b && array_map(fn($r) => $r->getRevision(), $f4Arch->revisionsOf($readInvoice($f4A))) === [1, 2]);

$f4Before = $invoiceRow($f4A);
$f4Changed = $refusal(fn() => $service($wireDi())->revise($f4A, (int) $f4Before['version'], $f4Draft(price: '170.00', text: 'Beratung vor Ort'), \Z77\Module\Debtor\Invoicing\Correction::REVISION));
check('FJ43 the confirmation is re-judged (Rule 7): a save confirmed as «revision» that now classifies as a replacement is refused `correction-changed` — nothing written; a stale version is a conflict',
    $f4Changed === \Z77\Module\Debtor\Services\InvoiceRefusedException::CORRECTION_CHANGED && $invoiceRow($f4A) == $f4Before && count($f4Revs($f4A)) === 2
    && throws(fn() => $service($wireDi())->revise($f4A, (int) $f4Before['version'] - 1, $f4Draft(text: 'X')), InvoiceConflictException::class));

// The REPLACEMENT: a new number, A replaced, the successor prints «ersetzt Rechnung A (ID …)».
$f4StampA = (string) $invoiceRow($f4A)['document_stamp'];
$f4J0     = $journalCount();
$f4B      = $service($wireDi())->revise($f4A, (int) $f4Before['version'], $f4Draft(price: '170.00', text: 'Beratung vor Ort'), \Z77\Module\Debtor\Invoicing\Correction::REPLACEMENT);
$f4RowA2  = $invoiceRow($f4A);
$f4RowB   = $invoiceRow((int) $f4B->getId());
$f4PdfB   = (string) file_get_contents($base . '/' . $f4Revs((int) $f4B->getId())[0]['file_path']);
$f4PdfBt  = \Z77\Module\Debtor\Pdf\InvoicePdf::of($readInvoice((int) $f4B->getId()), $wireDi())->withoutCompression()->output();
check('FJ44 revise() → a REPLACEMENT: a NEW document B (issued, a new number of October, its own stamp, revision 1 archived, net 340.00); A `replaced` — replaced_by = B, voided by / at, the reason «Ersetzt — Betrag geändert …», number and stamp kept, never posted; nothing posted',
    (int) $f4B->getId() !== $f4A && $f4RowB['state'] === 'issued' && intdiv((int) $f4RowB['number'], 10000) === 2610 && (int) $f4RowB['number'] !== (int) $f4RowA['number']
    && $f4RowB['net_total'] === '340.00' && preg_match('/^[0-9a-f]{10}$/', (string) $f4RowB['document_stamp']) === 1 && count($f4Revs((int) $f4B->getId())) === 1
    && $f4RowA2['state'] === 'replaced' && (int) $f4RowA2['replaced_by_id'] === (int) $f4B->getId() && $f4RowA2['voided_by'] === 'tester' && $f4RowA2['voided_at'] !== null
    && str_starts_with((string) $f4RowA2['void_reason'], 'Ersetzt: Betrag geändert') && $f4RowA2['number'] === $f4RowA['number'] && $f4RowA2['document_stamp'] === $f4StampA
    && $f4RowA2['ledger_entry_ref'] === null && $journalCount() === $f4J0,
    json_encode([$f4RowA2, $f4RowB], JSON_UNESCAPED_UNICODE));
check('FJ45 the successor\'s PDF prints the replacement note, generated (decision 23, owner O11): «ersetzt Rechnung <A> (ID <stamp of A>)» — the archived file is that PDF; A\'s own PDF is still its archived file',
    str_contains($f4PdfBt, '(ersetzt Rechnung ' . $f4RowA['number'] . ' \\(ID ' . $f4StampA . '\\))') && hash('sha256', $f4PdfB) === $f4Revs((int) $f4B->getId())[0]['file_sha256']
    && $f4Arch->pdf($readInvoice($f4A)) === (string) file_get_contents($base . '/' . $f4Rs[1]['file_path']) && $wireDi()->getRepository(Invoice::class)->predecessorOf($readInvoice((int) $f4B->getId()))?->getId() === $f4A,
    substr($f4PdfBt, 0, 0) . (preg_match('/\(ersetzt[^)]*\)[^)]*\)/', $f4PdfBt, $m) ? $m[0] : 'no note'));
check('FJ46 a replaced document is void: not in the journal, not mailable, read-only («ersetzt»), revise() refused `not-in-journal`; the journal holds B',
    !in_array($f4A, array_column($wireDi()->getRepository(Invoice::class)->journalVersions(), 'id'), true) && in_array((int) $f4B->getId(), array_column($wireDi()->getRepository(Invoice::class)->journalVersions(), 'id'), true)
    && !(new \Z77\Module\Debtor\Mail\InvoicePdfAttachment())->accepts((string) $f4A) && str_contains((string) $service($wireDi())->editRefusal($readInvoice($f4A)), 'ersetzt')
    && $refusal(fn() => $service($wireDi())->revise($f4A, (int) $f4RowA2['version'], $f4Draft())) === \Z77\Module\Debtor\Services\InvoiceRefusedException::NOT_IN_JOURNAL);

// A month change: the successor takes its number from the month of ITS invoice date (rule 9). The chain A → B → C.
$f4RowB0 = $invoiceRow((int) $f4B->getId());
$f4C     = $service($wireDi())->revise((int) $f4B->getId(), (int) $f4RowB0['version'], $f4Draft('2026-12-03', 'Beratung vor Ort', '170.00'));
$f4RowC  = $invoiceRow((int) $f4C->getId());
check('FJ47 a replacement for another MONTH (no confirmation asked — $expect null): C numbered from December (2612… — U3 left November full), B replaced by C — the chain A → B → C ends at C (chainEnd())',
    intdiv((int) $f4RowC['number'], 10000) === 2612 && $stateOf((int) $f4B->getId()) === 'replaced' && (int) $invoiceRow((int) $f4B->getId())['replaced_by_id'] === (int) $f4C->getId()
    && $wireDi()->getRepository(Invoice::class)->chainEnd($readInvoice($f4A))->getId() === (int) $f4C->getId());

// A document issued from a SOURCE is corrected there, not in debtor's mask (decision 12).
$f4S = $f4Issue($f4Draft('2026-10-12'));
$db->executeStatement("UPDATE invoice SET source_type = 'order', source_ref = '999', subject = 'Auftrag 999 · Harness' WHERE id = ?", [$f4S]);
check('FJ48 an issued document from a SOURCE (an order): the mask is read-only with «… ist aus «Auftrag 999 · Harness» fakturiert — sie wird dort geändert …»; revise() and delete() refuse `sourced`; the source itself (fromSource) may',
    str_contains((string) $service($wireDi())->editRefusal($readInvoice($f4S)), 'Auftrag 999') && str_contains((string) $service($wireDi())->editRefusal($readInvoice($f4S)), 'dort geändert')
    && $refusal(fn() => $service($wireDi())->revise($f4S, (int) $invoiceRow($f4S)['version'], $f4Draft('2026-10-12', 'X'))) === \Z77\Module\Debtor\Services\InvoiceRefusedException::SOURCED
    && $refusal(fn() => $service($wireDi())->delete($f4S, (int) $invoiceRow($f4S)['version'], 'Test')) === \Z77\Module\Debtor\Services\InvoiceRefusedException::SOURCED
    && $service($wireDi())->classify($readInvoice($f4S), $f4Draft('2026-10-12', 'X'), fromSource: true)->isRevision());
$db->executeStatement('UPDATE invoice SET source_type = NULL, source_ref = NULL, subject = NULL WHERE id = ?', [$f4S]);

// The mask (InvoiceControllerTrait): an issued document opens editable; «Speichern» names the correction; «… bestätigen» saves.
$f4Host = function () use ($fjHostBase) {
    return new class($fjHostBase) {
        use \Z77\Module\Debtor\Ui\InvoiceControllerTrait { listAction as public; pdfAction as public; editAction as public; confirmDeleteAction as public; }
        public array $context = [];
        public object $layoutManager;
        public object $messageService;
        public object $help;
        public ?string $redirectedTo = null;
        public array $bytes = [];
        public function __construct(object $base)
        {
            $this->help           = new \Z77\Core\Services\HelpService();
            $this->layoutManager  = $base::layout();
            $this->messageService = $base::messages();
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
        protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
        protected function bytes(string $content, string $filename, string $mimeType, bool $inline = true): \Z77\Core\Http\Response\BytesResponse { $this->bytes = ['content' => $content, 'filename' => $filename, 'mime' => $mimeType, 'inline' => $inline]; return new \Z77\Core\Http\Response\BytesResponse($content, $filename, $mimeType, $inline); }
        private function invoicingService(): InvoicingService { return new InvoicingService($this->em(), 'sachbearbeiter'); }
        private function paymentService(): \Z77\Module\Debtor\Services\PaymentService { return new \Z77\Module\Debtor\Services\PaymentService($this->em(), 'sachbearbeiter'); }
        private function invoiceDunningService(): \Z77\Module\Debtor\Services\DunningService { return new \Z77\Module\Debtor\Services\DunningService($this->em(), 'sachbearbeiter'); }
    };
};
$useRequest(['id' => (string) $f4S]);
$host = $f4Host();
$host->editAction();
$f4Mask = $renderMain($host);
$f4Post = function (int $id, array $changes) use ($useRequest, $f4Host, $invoiceRow, $readInvoice) {
    $doc  = $readInvoice($id);
    $line = $doc->getLines()[0];
    $post = [
        'csrf_token' => 'tok-session', 'entity_csrf' => 'tok-invoice-' . $id, 'version' => (string) $invoiceRow($id)['version'], 'op' => 'save',
        'contact' => (string) $doc->getContact()->getId(), 'invoice_date' => $doc->getInvoiceDate()->format('Y-m-d'), 'service_from' => $doc->getServiceFrom()->format('Y-m-d'), 'service_to' => '',
        'price_mode' => $doc->getPriceMode(), 'prices_mode' => $doc->getPriceMode(), 'terms' => $doc->getPaymentTermsCode(), 'target' => $doc->getPayment()->getTargetCode(), 'subject' => '', 'subject_label' => '',
        'rows' => [['type' => 'service', 'child' => '', 'text' => $line->getText(), 'quantity' => '2', 'unit' => 'h', 'price' => $line->getUnitPrice()->toDecimal(), 'discount' => '', 'tax_code' => 'UN', 'account' => (string) $line->getRevenueAccount(), 'code' => '']],
    ];
    foreach ($changes as $key => $value) {
        if (str_starts_with($key, 'row.')) { $post['rows'][0][substr($key, 4)] = $value; } else { $post[$key] = $value; }
    }
    $useRequest(['id' => (string) $id], $post);
    $host = $f4Host();
    $host->editAction();
    return $host;
};
$f4V0 = $invoiceRow($f4S);
$hostSave = $f4Post($f4S, ['row.text' => 'Beratung, korrigiert']);
$f4Band = $renderMain($hostSave);
check('FJ49 the mask of an issued manual document is EDITABLE (no disabled fieldset, «Speichern», «PDF», «Rechnung löschen …», «Per E-Mail …», the issued band); «Speichern» of a changed text answers the SAME mask with the band «Neue version mit gleicher Nummer — geändert: Positionen» and «Neue Version bestätigen» (op=confirm, expect=revision) — nothing written yet',
    !str_contains($f4Mask, '<fieldset class="be-form__fieldset" disabled') && str_contains($f4Mask, 'Rechnung löschen …') && str_contains($f4Mask, 'Per E-Mail …') && str_contains($f4Mask, 'data-invoice-issued')
    && ($hostSave->context['correction'] ?? null)?->isRevision() && str_contains($f4Band, 'data-invoice-correction="revision"') && str_contains($f4Band, 'name="expect" value="revision"')
    && str_contains($f4Band, 'value="confirm"') && str_contains($f4Band, 'Neue Version bestätigen') && $invoiceRow($f4S) == $f4V0,
    strip_tags(substr($f4Band, 0, 3000)));
$hostConfirm = $f4Post($f4S, ['row.text' => 'Beratung, korrigiert', 'op' => 'confirm', 'expect' => 'revision']);
check('FJ50 «Neue Version bestätigen»: saved as revision 2 by «sachbearbeiter» — back to the document\'s mask with «… gespeichert — Version 2 (ID …), die frühere Version bleibt archiviert»',
    (int) $invoiceRow($f4S)['revision'] === 2 && $hostConfirm->redirectedTo === '/backend/finance/invoice/edit?id=' . $f4S
    && str_contains($hostConfirm->messageService->flashes[0][1] ?? '', 'Version 2') && $f4Revs($f4S)[1]['created_by'] === 'sachbearbeiter',
    json_encode($hostConfirm->messageService->flashes, JSON_UNESCAPED_UNICODE));
$hostSame = $f4Post($f4S, []);
$hostRepl = $f4Post($f4S, ['row.price' => '155.00', 'op' => 'confirm', 'expect' => 'revision']);
$f4V2 = $invoiceRow($f4S);
check('FJ51 an unchanged save: «Keine Änderung — nichts gespeichert»; a confirmation of «revision» for what is a replacement: the band anew (now «Ersatz mit neuer Nummer», «Ersetzen bestätigen») with the refusal — nothing written',
    str_contains($hostSame->messageService->flashes[0][1] ?? '', 'Keine Änderung') && (int) $f4V2['revision'] === 2 && $f4V2['state'] === 'issued'
    && ($hostRepl->context['correction'] ?? null)?->isReplacement() && str_contains($renderMain($hostRepl), 'Ersetzen bestätigen') && str_contains($renderMain($hostRepl), 'jetzt anders eingestuft'));
$hostRepl2 = $f4Post($f4S, ['row.price' => '155.00', 'op' => 'confirm', 'expect' => 'replacement']);
$f4Succ = (int) $db->fetchOne('SELECT replaced_by_id FROM invoice WHERE id = ?', [$f4S]);
check('FJ52 «Ersetzen bestätigen»: the successor issued (by «sachbearbeiter»), the answer is the SUCCESSOR\'s mask with «… ersetzt …» — the list «Ersetzt» shows the old one with «ersetzt durch …», «Fakturiert» the new one, not the old',
    $f4Succ > 0 && $stateOf($f4S) === 'replaced' && $hostRepl2->redirectedTo === '/backend/finance/invoice/edit?id=' . $f4Succ && str_contains($hostRepl2->messageService->flashes[0][1] ?? '', 'ersetzt')
    && $invoiceRow($f4Succ)['issued_by'] === 'sachbearbeiter'
    && (function () use ($useRequest, $f4Host, $renderList, $f4S, $f4Succ): bool {
        $useRequest(['view' => 'replaced']); $h = $f4Host(); $h->listAction(); $ids = array_map(fn($d) => (int) $d->getId(), $h->context['documents']); $html = $renderList($h);
        $useRequest(['view' => 'issued']); $h2 = $f4Host(); $h2->listAction(); $ids2 = array_map(fn($d) => (int) $d->getId(), $h2->context['documents']);
        return in_array($f4S, $ids, true) && str_contains($html, 'ersetzt durch') && in_array($f4Succ, $ids2, true) && !in_array($f4S, $ids2, true)
            && array_values($h->context['views']) === ['In Fakturierung', 'Fakturiert', 'Verbucht', 'Gutschriften', 'Ersetzt', 'Gelöscht'];
    })());
$useRequest(['id' => (string) $f4Succ]);
$host = $f4Host();
$host->editAction();
$f4SuccMask = $renderMain($host);
$useRequest(['id' => (string) $f4S]);
$host = $f4Host();
$host->editAction();
$f4OldMask = $renderMain($host);
$useRequest(['id' => (string) $f4A, 'revision' => '1']);
$host = $f4Host();
$host->pdfAction();
check('FJ53 the masks link both ways: the successor names «Ersetzt <old> · ID …», the replaced one «Ersetzt durch <new>» with who / when / why, read-only; «Versionen» lists the archived versions with their PDFs (pdf?revision=1 delivers r1, named …-version-1.pdf)',
    str_contains($f4SuccMask, 'edit?id=' . $f4S) && str_contains($f4SuccMask, '>Ersetzt<') && str_contains($f4OldMask, 'Ersetzt durch') && str_contains($f4OldMask, 'edit?id=' . $f4Succ)
    && str_contains($f4OldMask, '<fieldset class="be-form__fieldset" disabled') && str_contains($f4OldMask, 'Versionen') && str_contains($f4OldMask, 'revision=1')
    && ($host->bytes['content'] ?? '') === $f4R1b && ($host->bytes['filename'] ?? '') === 'rechnung-' . $f4RowA['number'] . '-version-1.pdf');

// The customer change through the mask (owner decision O4): the picker on an issued invoice, the save a replacement.
$hostParty = $f4Post($f4Succ, ['contact' => (string) $f4Other, 'op' => 'confirm', 'expect' => 'replacement']);
$f4Party = (int) $db->fetchOne('SELECT replaced_by_id FROM invoice WHERE id = ?', [$f4Succ]);
check('FJ54 another customer on an issued invoice (O4): the mask offers «Kunde wechseln» (the picker, back to this mask); the confirmed save is a REPLACEMENT — the successor belongs to the other debtor, its QR reference carries that customer number',
    $f4Party > 0 && (int) $invoiceRow($f4Party)['contact_id'] === $f4Other && $stateOf($f4Succ) === 'replaced'
    && (int) substr((string) $invoiceRow($f4Party)['pay_reference'], QrReferenceLayout::BANK_DIGITS, QrReferenceLayout::CUSTOMER_DIGITS) === $wireDi()->getRepository(DebtorProfile::class)->findByContact($f4Other)->getCustomerNumber()
    && str_contains($f4SuccMask, '/customer-pick') && str_contains($f4SuccMask, 'edit%3Fid%3D' . $f4Succ),
    json_encode([$f4Party, $invoiceRow($f4Party)['pay_reference'] ?? null, $hostParty->messageService->flashes], JSON_UNESCAPED_UNICODE));

// Delete an issued manual document (decision 14, Q7 — step 6, the manual part).
$f4D = $f4Issue($f4Draft('2026-10-14'));
$useRequest(['id' => (string) $f4D]);
$host = $f4Host();
$host->confirmDeleteAction();
$f4Confirm = $renderMain($host);
$useRequest(['id' => (string) $f4D], ['csrf_token' => 'tok-session', 'entity_csrf' => 'tok-invoice-' . $f4D, 'version' => (string) $invoiceRow($f4D)['version'], 'reason' => '  ']);
$host = $f4Host();
$host->confirmDeleteAction();
$f4NoReason = [$host->context['error'] ?? '', $stateOf($f4D)];
$useRequest(['id' => (string) $f4D], ['csrf_token' => 'tok-session', 'entity_csrf' => 'tok-invoice-' . $f4D, 'version' => (string) $invoiceRow($f4D)['version'], 'reason' => 'Doppelt erfasst']);
$host = $f4Host();
$host->confirmDeleteAction();
$f4RowD = $invoiceRow($f4D);
check('FJ55 «Rechnung löschen …»: the confirmation with a mandatory «Grund»; without one refused (`reason-required`, nothing written); with one the document is `deleted` — number, stamp and PDF kept, voided by / at, the reason; out of the journal, in the tab «Gelöscht»',
    str_contains($f4Confirm, 'name="reason"') && str_contains($f4Confirm, 'Rechnung löschen') && str_contains($f4NoReason[0], 'Grund') && $f4NoReason[1] === 'issued'
    && $f4RowD['state'] === 'deleted' && $f4RowD['void_reason'] === 'Doppelt erfasst' && $f4RowD['voided_by'] === 'sachbearbeiter' && $f4RowD['number'] !== null && $f4RowD['document_stamp'] !== null
    && !in_array($f4D, array_column($wireDi()->getRepository(Invoice::class)->journalVersions(), 'id'), true)
    && (function () use ($useRequest, $f4Host, $f4D): bool { $useRequest(['view' => 'deleted']); $h = $f4Host(); $h->listAction(); return in_array($f4D, array_map(fn($d) => (int) $d->getId(), $h->context['documents']), true); })()
    && $host->redirectedTo === '/backend/finance/invoice/edit?id=' . $f4D);
$f4Posted = $f4Issue($f4Draft('2026-10-15'));
$postJournal();
check('FJ56 a POSTED document is neither revised nor deleted (`not-in-journal` — a credit note corrects it); a draft is not «deleted» (it is discarded); the posting skipped the void documents (no journal entry for A, B, the deleted one)',
    $refusal(fn() => $service($wireDi())->revise($f4Posted, (int) $invoiceRow($f4Posted)['version'], $f4Draft('2026-10-15', 'X'))) === \Z77\Module\Debtor\Services\InvoiceRefusedException::NOT_IN_JOURNAL
    && $refusal(fn() => $service($wireDi())->delete($f4Posted, (int) $invoiceRow($f4Posted)['version'], 'x')) === \Z77\Module\Debtor\Services\InvoiceRefusedException::NOT_IN_JOURNAL
    && $invoiceRow($f4A)['ledger_entry_ref'] === null && $invoiceRow((int) $f4B->getId())['ledger_entry_ref'] === null && $invoiceRow($f4D)['ledger_entry_ref'] === null
    && $stateOf((int) $f4C->getId()) === 'final' && $stateOf($f4Party) === 'final');


// ── FJ (steps 5–6). Orders while their invoice is in the Faktura-Journal: edit → flag, «Neu fakturieren», delete (ADR-054 decisions 9, 12, 14; O5, O9) ──
// module-order joined the installation in section O (its packages are in the checkpoint); its migration of step 6
// (`sales_order.deleted_*`) runs here too — a no-op on a full run, the new column on a checkpoint saved before it.

echo "FJ. Faktura-Journal steps 5–6 — an order edited while its invoice is issued (flag, blocked journal), «Neu fakturieren» (revision / replacement, re-link), deleting an order\n";
[$code, $out] = [$fjMigrateCode, $fjMigrateOut];
if ($wireDi()->getRepository(Invoice::class)->journalVersions() !== []) {
    $postJournal();
}
$f5Stock = new class implements \Z77\Module\Article\Stock\StockLedger {
    public array $requests = [];
    public function bringTo(\Z77\Module\Article\Stock\StockRequest $request): \Z77\Module\Article\Stock\StockResult
    {
        $this->requests[] = $request;
        return (new \Z77\Module\Article\Stock\PendingStockLedger())->bringTo($request);
    }
};
$f5Svc     = fn() => new \Z77\Module\Order\Services\OrderService($wireDi(), 'harness', $f5Stock);
$f5Variant = (int) $wireDi()->getRepository(\Z77\Module\Article\Entities\Variant::class)->findByNumber('B-150')?->getId();
$f5Order   = fn(int $id) => $wireDi()->getRepository(\Z77\Module\Order\Entities\SalesOrder::class)->withLines($id);
$f5Draft   = function (int $id, string $subject, string $quantity) use ($f5Order, $mid, $f5Variant): \Z77\Module\Order\Services\OrderDraft {
    $o = $f5Order($id);
    return new \Z77\Module\Order\Services\OrderDraft($mid, $o->getOrderDate()->format('Y-m-d'), $subject, lines: [
        \Z77\Module\Order\Services\OrderLineDraft::article($f5Variant, $quantity, id: (int) $o->getLines()[0]->getId()),
    ]);
};
$f5Update  = fn(int $id, string $subject, string $quantity) => $f5Svc()->update($id, $f5Order($id)->getVersion(), $f5Draft($id, $subject, $quantity));
$f5Booked  = function (string $subject) use ($f5Svc, $mid, $f5Variant): array {
    $o = $f5Svc()->create(new \Z77\Module\Order\Services\OrderDraft($mid, '2026-12-10', $subject, lines: [\Z77\Module\Order\Services\OrderLineDraft::article($f5Variant, '2')]));
    $o = $f5Svc()->changeStatus((int) $o->getId(), $o->getVersion(), 'scheduled');
    $i = $f5Svc()->book([['id' => (int) $o->getId(), 'version' => $o->getVersion()]], day('2026-12-15'))[0];
    return [(int) $o->getId(), (int) $i->getId()];
};
$f5Flag    = fn(int $invoiceId): ?string => $invoiceRow($invoiceId)['reissue_needed'];
$f5Log     = fn(int $id): array => $db->fetchAllAssociative('SELECT from_code, to_code, change_trigger, reason FROM sales_order_status_change WHERE order_id = ? ORDER BY id', [$id]);
$f5Last    = function (int $id) use ($f5Log): array { $rows = $f5Log($id); return $rows === [] ? [] : $rows[count($rows) - 1]; };
$f5Blocked = fn(): ?string => caught(fn() => (new \Z77\Module\Debtor\Services\JournalPostingService($wireDi(), 'tester'))->post($wireDi()->getRepository(Invoice::class)->journalVersions()), \Z77\Module\Debtor\Services\JournalRefusedException::class)?->reason;

[$f5O, $f5I] = $f5Booked('Montage');
check('FJ60 the order\'s migration of step 6 runs (exit 0); after «Fakturieren» the order (status «invoiced» «Fakturiert», phase closed — owner 2026-10-24) is EDITABLE again while its invoice is issued — editRefusal() null; «Neu fakturieren» and «Löschen» are offered (deleteRefusal() null)' . ($code !== 0 ? ' — ' . trim($out) : ''),
    $code === 0 && $f5Variant > 0 && $stateOf($f5I) === 'issued' && $f5Order($f5O)->getStatusCode() === 'invoiced'
    && $f5Svc()->editRefusal($f5Order($f5O)) === null && $f5Svc()->deleteRefusal($f5Order($f5O)) === null);

$f5Update($f5O, 'Montage Nord', '2');
$f5F1 = $f5Flag($f5I);
check('FJ61 a save that changes only the subject (same amount) FLAGS the invoice (owner decision O9 — ANY deviation): «Auftrag N geändert — geändert: Betreff (neue Version mit gleicher Nummer)»; the journal is BLOCKED (`blocked`); nothing else of the invoice changed',
    $f5F1 !== null && str_contains($f5F1, 'Betreff') && str_contains($f5F1, 'neue Version') && $f5Blocked() === \Z77\Module\Debtor\Services\JournalRefusedException::BLOCKED
    && (int) $invoiceRow($f5I)['revision'] === 1 && $stateOf($f5I) === 'issued', $f5F1);
$f5Update($f5O, 'Montage', '2');
check('FJ62 saved back as invoiced: the flag is CLEARED (in step again) — the journal is no longer blocked by it', $f5Flag($f5I) === null);

$f5Update($f5O, 'Montage', '3');
$f5F2 = $f5Flag($f5I);
$f5Pre = $f5Svc()->reinvoicePreview($f5Order($f5O));
check('FJ63 a changed quantity (the amount): flagged «… Betrag geändert (…) (Ersatz mit neuer Nummer)»; reinvoicePreview() answers REPLACEMENT — what the confirmation names',
    $f5F2 !== null && str_contains($f5F2, 'Betrag geändert') && str_contains($f5F2, 'Ersatz mit neuer Nummer') && $f5Pre->isReplacement(), $f5F2);

$f5Before = $invoiceRow($f5I);
$f5New    = $f5Svc()->reinvoice($f5O, $f5Order($f5O)->getVersion());
$f5NewRow = $invoiceRow((int) $f5New->getId());
$f5NewPdf = \Z77\Module\Debtor\Pdf\InvoicePdf::of($readInvoice((int) $f5New->getId()), $wireDi())->withoutCompression()->output();
check('FJ64 «Neu fakturieren» → REPLACEMENT: a successor (issued, a new December number, the order\'s 3 h, source order kept, no flag, its PDF «ersetzt Rechnung <old> (ID …)»); the old invoice replaced by it; the ORDER is re-linked to the successor; log row `reinvoice` (status unchanged) naming both; the journal no longer blocked',
    (int) $f5New->getId() !== $f5I && $f5NewRow['state'] === 'issued' && intdiv((int) $f5NewRow['number'], 10000) === 2612 && $f5NewRow['source_type'] === 'order'
    && $f5NewRow['reissue_needed'] === null && $stateOf($f5I) === 'replaced' && (int) $invoiceRow($f5I)['replaced_by_id'] === (int) $f5New->getId()
    && (int) $f5Order($f5O)->getInvoice()->getId() === (int) $f5New->getId() && str_contains($f5NewPdf, '(ersetzt Rechnung ' . $f5Before['number'] . ' \\(ID ' . $f5Before['document_stamp'] . '\\))')
    && $f5Last($f5O)['change_trigger'] === 'reinvoice' && $f5Last($f5O)['from_code'] === 'invoiced' && $f5Last($f5O)['to_code'] === 'invoiced'
    && str_contains((string) $f5Last($f5O)['reason'], 'ersetzt durch Rechnung ' . $f5NewRow['number'])
    && $f5Blocked() !== \Z77\Module\Debtor\Services\JournalRefusedException::BLOCKED,
    json_encode([$f5NewRow['number'] ?? null, $f5Log($f5O)], JSON_UNESCAPED_UNICODE));
// The posting attempt above may have posted the journal (nothing blocked any more) — take what stands.
$f5I2 = (int) $f5Order($f5O)->getInvoice()->getId();
if (!$readInvoice($f5I2)->isInJournal()) {
    [$f5O, $f5I2] = $f5Booked('Montage zwei');
}
$f5Update($f5O, 'Montage zwei, Etage 3', '2');
$f5V   = (int) $invoiceRow($f5I2)['revision'];
$f5Rev = $f5Svc()->reinvoice($f5O, $f5Order($f5O)->getVersion());
check('FJ65 a text change, then «Neu fakturieren» → REVISION: the same invoice (number and QR reference kept), revision + 1, a new stamp and an archived r2 — the flag cleared, log row `reinvoice` «…, Version 2»',
    (int) $f5Rev->getId() === $f5I2 && (int) $invoiceRow($f5I2)['revision'] === $f5V + 1 && $f5Flag($f5I2) === null && $stateOf($f5I2) === 'issued'
    && (int) $db->fetchOne('SELECT COUNT(*) FROM invoice_revision WHERE invoice_id = ?', [$f5I2]) === $f5V + 1
    && str_contains((string) $f5Last($f5O)['reason'], 'Version ' . ($f5V + 1)) && str_contains((string) $invoiceRow($f5I2)['subject'], 'Etage 3'));
$f5Ver = $f5Order($f5O)->getVersion();
$f5Same = $f5Svc()->reinvoice($f5O, $f5Ver);
check('FJ66 «Neu fakturieren» with nothing to change: the same invoice, nothing written (the order\'s version unchanged, no log row)',
    (int) $f5Same->getId() === $f5I2 && $f5Order($f5O)->getVersion() === $f5Ver && true
    && count(array_filter($f5Log($f5O), fn($r) => $r['change_trigger'] === 'reinvoice')) === 1);

// Deleting an order (decision 14, O5).
[$f5D, $f5DI] = $f5Booked('Zu löschen');
$f5Stock->requests = [];
$f5NoReason = caught(fn() => $f5Svc()->delete($f5D, $f5Order($f5D)->getVersion(), '  '), \Z77\Module\Order\Services\OrderRefusedException::class)?->reason;
$f5Deleted  = $f5Svc()->delete($f5D, $f5Order($f5D)->getVersion(), 'Kunde hat storniert');
$f5DRow     = $db->fetchAssociative('SELECT * FROM sales_order WHERE id = ?', [$f5D]);
$f5Req      = $f5Stock->requests[0] ?? null;
check('FJ67 «Auftrag löschen»: refused without a reason (`reason-required`); with one the ORDER is kept, stamped deleted (who / when / why, number kept), its issued invoice `deleted` («Auftrag N gelöscht: …»), log row `delete`; the stock call brings every line to ZERO with the reason as its confirmation',
    $f5NoReason === \Z77\Module\Order\Services\OrderRefusedException::REASON_REQUIRED && $f5Deleted->isDeleted()
    && $f5DRow['deleted_by'] === 'harness' && $f5DRow['deleted_at'] !== null && $f5DRow['delete_reason'] === 'Kunde hat storniert' && (int) $f5DRow['number'] > 0
    && $stateOf($f5DI) === 'deleted' && str_contains((string) $invoiceRow($f5DI)['void_reason'], 'gelöscht: Kunde hat storniert')
    && $f5Last($f5D)['change_trigger'] === 'delete' && $f5Req !== null && $f5Req->trigger === 'delete'
    && array_filter($f5Req->lines, fn($l) => $l->reserved !== \Z77\Module\Article\Stock\StockLineTarget::ZERO || $l->consumed !== \Z77\Module\Article\Stock\StockLineTarget::ZERO) === []
    && str_contains((string) $f5Req->confirmation?->reason, 'Kunde hat storniert'),
    json_encode([$f5NoReason, $f5DRow, $f5Req], JSON_UNESCAPED_UNICODE));
$f5List = $wireDi()->getRepository(\Z77\Module\Order\Entities\SalesOrder::class);
$f5InAll = array_map(fn($o) => (int) $o->getId(), $f5List->search(new \Z77\Module\Order\Repositories\OrderSearch(), 0, 1000));
$f5InDel = array_map(fn($o) => (int) $o->getId(), $f5List->search(new \Z77\Module\Order\Repositories\OrderSearch(deleted: true), 0, 1000));
check('FJ68 a deleted order is hidden from every list and shown only in «Gelöscht»; it is read-only («… ist gelöscht …»), not deleted twice, not re-invoiced, no status change, nothing printed',
    !in_array($f5D, $f5InAll, true) && in_array($f5D, $f5InDel, true) && str_contains((string) $f5Svc()->editRefusal($f5Order($f5D)), 'gelöscht')
    && caught(fn() => $f5Svc()->delete($f5D, $f5Order($f5D)->getVersion(), 'x'), \Z77\Module\Order\Services\OrderRefusedException::class)?->reason === \Z77\Module\Order\Services\OrderRefusedException::DELETED
    && caught(fn() => $f5Svc()->reinvoice($f5D, $f5Order($f5D)->getVersion()), \Z77\Module\Order\Services\OrderRefusedException::class)?->reason === \Z77\Module\Order\Services\OrderRefusedException::DELETED
    && caught(fn() => $f5Svc()->changeStatus($f5D, $f5Order($f5D)->getVersion(), 'scheduled'), \Z77\Module\Order\Services\OrderRefusedException::class)?->reason === \Z77\Module\Order\Services\OrderRefusedException::DELETED
    && array_key_exists(\Z77\Module\Order\Ui\OrderListing::VIEW_DELETED, \Z77\Module\Order\Ui\OrderListing::VIEWS));
// An order without an invoice is deletable as well; one with a POSTED invoice is not.
$f5Free = $f5Svc()->create(new \Z77\Module\Order\Services\OrderDraft($mid, '2026-12-11', 'Ohne Rechnung', lines: [\Z77\Module\Order\Services\OrderLineDraft::article($f5Variant, '1')]));
$f5FreeDel = $f5Svc()->delete((int) $f5Free->getId(), $f5Free->getVersion(), 'Doppelt');
$f5PreVersion = $f5Order($f5O)->getVersion();
$postJournal();
$f5Moved = $f5Last($f5O);
check('FJ69a «Journal verbuchen» moves the order of the posted invoice from «invoiced» to the posting status «booked» through module-order\'s InvoicePostedListener (debtor\'s registry `invoicePostedListeners`, in the posting\'s unit of work): log row `journal-posting` naming the invoice, the version moved',
    $f5Order($f5O)->getStatusCode() === 'booked' && $f5Moved['from_code'] === 'invoiced' && $f5Moved['to_code'] === 'booked' && $f5Moved['change_trigger'] === 'journal-posting'
    && str_ends_with((string) $f5Moved['reason'], 'verbucht') && $f5Order($f5O)->getVersion() === $f5PreVersion + 1
    && \Z77\Module\Debtor\Services\InvoicePostedListeners::fromModules(\Z77\Core\DI::getModuleManager()) !== [], json_encode($f5Moved));
$f5PostedOrder = $f5O;
check('FJ69 an order WITHOUT an invoice is deleted (no invoice touched); after «Journal verbuchen» the order with the POSTED invoice is locked again (editRefusal «verbucht … Gutschrift»), not re-invoiced (`not-reinvoiceable`), not deleted (`not-deletable`)',
    $f5FreeDel->isDeleted() && $stateOf($f5I2) === 'final' && str_contains((string) $f5Svc()->editRefusal($f5Order($f5PostedOrder)), 'verbucht')
    && caught(fn() => $f5Svc()->reinvoice($f5PostedOrder, $f5Order($f5PostedOrder)->getVersion()), \Z77\Module\Order\Services\OrderRefusedException::class)?->reason === \Z77\Module\Order\Services\OrderRefusedException::NOT_REINVOICEABLE
    && caught(fn() => $f5Svc()->delete($f5PostedOrder, $f5Order($f5PostedOrder)->getVersion(), 'x'), \Z77\Module\Order\Services\OrderRefusedException::class)?->reason === \Z77\Module\Order\Services\OrderRefusedException::NOT_DELETABLE
    && throws(fn() => $f5Update($f5PostedOrder, 'Nachher', '2'), \Z77\Module\Order\Services\OrderRefusedException::class));


// ── FJ (steps 7–8). A payment for a replaced invoice follows the chain; mails of revisions and replacements (ADR-054 decisions 16, 21, 23; owner rule 13, O8) ──

echo "FJ. Faktura-Journal steps 7–8 — the CAMT import follows the replacement chain (suggestion, one click), mails bound to the revision, cancelled on replacement / deletion, the mail kind «ersetzt Rechnung»\n";
if ($wireDi()->getRepository(Invoice::class)->journalVersions() !== []) {
    $postJournal();
}
$f7Iban     = Iban::normalize((string) $wireDi()->getRepository(PaymentTarget::class)->findByCode('qr')?->getQrIban());
$f7Customer = (int) $wireDi()->getRepository(DebtorProfile::class)->findByContact($mid)?->getCustomerNumber();
$f7Camt = function (string $msgId, array $txs) use ($f7Iban): string {
    $entries = '';
    foreach ($txs as $i => $t) {
        $rmt = !empty($t['ref'])
            ? '<RmtInf><Strd><CdtrRefInf><Tp><CdOrPrtry><Prtry>QRR</Prtry></CdOrPrtry></Tp><Ref>' . $t['ref'] . '</Ref></CdtrRefInf></Strd></RmtInf>'
            : '<RmtInf><Ustrd>' . htmlspecialchars($t['ustrd'], ENT_XML1) . '</Ustrd></RmtInf>';
        $entries .= '<Ntry><Amt Ccy="CHF">' . $t['amount'] . '</Amt><CdtDbtInd>CRDT</CdtDbtInd><Sts>BOOK</Sts><BookgDt><Dt>' . $t['date'] . '</Dt></BookgDt><ValDt><Dt>' . $t['date'] . '</Dt></ValDt>'
            . '<AcctSvcrRef>' . $msgId . '-' . $i . '</AcctSvcrRef><NtryDtls><TxDtls><Refs><AcctSvcrRef>' . $msgId . '-' . $i . '</AcctSvcrRef><EndToEndId>NOTPROVIDED</EndToEndId></Refs><Amt Ccy="CHF">' . $t['amount'] . '</Amt>'
            . '<RltdPties><Dbtr><Pty><Nm>Max Muster</Nm><PstlAdr><TwnNm>Bern</TwnNm></PstlAdr></Pty></Dbtr></RltdPties>' . $rmt . '</TxDtls></NtryDtls></Ntry>';
    }
    return '<?xml version="1.0" encoding="UTF-8"?><Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.054.001.08"><BkToCstmrDbtCdtNtfctn><GrpHdr><MsgId>' . $msgId . '</MsgId><CreDtTm>2026-12-20T06:15:00</CreDtTm></GrpHdr>'
        . '<Ntfctn><Id>' . $msgId . '-N</Id><CreDtTm>2026-12-20T06:15:00</CreDtTm><Acct><Id><IBAN>' . $f7Iban . '</IBAN></Id></Acct>' . $entries . '</Ntfctn></BkToCstmrDbtCdtNtfctn></Document>';
};
$f7Issue = function (string $date, string $price = '150.00') use ($service, $wireDi, $at, $f4Draft): int {
    $doc = $service($wireDi())->invoice($f4Draft($date, 'Beratung', $price));
    $service($wireDi())->issue([$at((int) $doc->getId())]);
    return (int) $doc->getId();
};
$f7Replace = fn(int $id, string $price) => (int) $service($wireDi())->revise($id, (int) $invoiceRow($id)['version'], $f4Draft($readInvoice($id)->getInvoiceDate()->format('Y-m-d'), 'Beratung', $price))->getId();
$f7A = $f7Issue('2026-12-01');
$f7B = $f7Replace($f7A, '160.00');
$f7C = $f7Replace($f7B, '170.00');
$f7D = $f7Issue('2026-12-02');
$service($wireDi())->delete($f7D, (int) $invoiceRow($f7D)['version'], 'Harness');
$f7NumA = (int) $invoiceRow($f7A)['number'];
$f7NumC = (int) $invoiceRow($f7C)['number'];
$f7Bank = fn() => new \Z77\Module\Debtor\Services\BankImportService($wireDi(), 'tester');
$f7Msg  = $f7Bank()->import($f7Camt('MSG-FJ7', [
    ['amount' => $invoiceRow($f7C)['gross_total'], 'date' => '2026-12-20', 'ref' => QrReferenceLayout::forDocument($f7Customer, $f7NumA)],
    ['amount' => '10.00', 'date' => '2026-12-20', 'ustrd' => 'Rechnung ' . $f7NumA . ' danke'],
    ['amount' => '10.00', 'date' => '2026-12-20', 'ref' => QrReferenceLayout::forDocument($f7Customer, (int) $invoiceRow($f7D)['number'])],
]), 'camt054-fj7.xml');
$f7Tx = $db->fetchAllAssociative('SELECT * FROM bank_transaction WHERE message_id = ? ORDER BY position', [$f7Msg->getId()]);
check('FJ70 a QR reference naming a REPLACED invoice A (A → B → C) is NOT booked: the transaction stays unmatched, the END of the chain C pre-selected (suggested_invoice_id), the note «Referenz von Rechnung A — ersetzt durch Rechnung C (noch nicht verbucht …)»; a message «Rechnung A» the same; a reference naming a DELETED invoice: unmatched «… ist gelöscht — manuell zuordnen», no suggestion',
    $f7Tx[0]['state'] === 'unmatched' && (int) $f7Tx[0]['suggested_invoice_id'] === $f7C && $f7Tx[0]['invoice_id'] === null
    && str_contains((string) $f7Tx[0]['note'], 'Referenz von Rechnung ' . $f7NumA . ', ersetzt durch Rechnung ' . $f7NumC) && str_contains((string) $f7Tx[0]['note'], 'noch nicht verbucht')
    && $f7Tx[1]['state'] === 'unmatched' && (int) $f7Tx[1]['suggested_invoice_id'] === $f7C
    && $f7Tx[2]['state'] === 'unmatched' && $f7Tx[2]['suggested_invoice_id'] === null && str_contains((string) $f7Tx[2]['note'], 'gelöscht'),
    json_encode(array_map(fn($t) => [$t['state'], $t['suggested_invoice_id'], $t['note']], $f7Tx), JSON_UNESCAPED_UNICODE));
$f7TxEntity = $wireDi()->getRepository(\Z77\Module\Debtor\Entities\BankTransaction::class)->find((int) $f7Tx[0]['id']);
$f7Rows = \Z77\Module\Debtor\Ui\BankTransactionListing::definition('CHF');
$f7Row = $renderer->partial('Backend/BankImportController/transactionRow', ['t' => $f7TxEntity, 'definition' => $f7Rows, 'state' => $f7Rows->read(['id' => (string) $f7Msg->getId()]), 'open' => [], 'states' => ['unmatched' => 'offen'],
    'invoiceBase' => '/backend/finance/invoice', 'fmt' => static fn($m) => \Z77\Shared\Money\AmountFormat::of($m), 'csrfToken' => 'tok', 'actionBase' => '/backend/finance/bank-import']);
check('FJ71 the manual assignment row pre-selects the successor: a one-click «Zuordnen zu Rechnung C» (the number as a hidden field) and the number pre-filled in the manual field',
    str_contains($f7Row, 'data-suggested-invoice="' . $f7C . '"') && str_contains($f7Row, 'Zuordnen zu Rechnung ' . $f7NumC) && str_contains($f7Row, 'name="number" value="' . $f7NumC . '"')
    && str_contains($f7Row, 'placeholder="Re-Nr." aria-label="Rechnungsnummer" value="' . $f7NumC . '"'));
$f7AssignA = caught(fn() => $f7Bank()->assign((int) $f7Tx[0]['id'], $f7NumA), \Z77\Module\Debtor\Services\BankImportRefusedException::class)?->getMessage();
$f7AssignC = caught(fn() => $f7Bank()->assign((int) $f7Tx[0]['id'], $f7NumC), \Z77\Module\Debtor\Services\BankImportRefusedException::class)?->getMessage();
check('FJ72 the server re-checks (Rule 7): assigning the replaced A is refused naming C («ist ersetzt durch Rechnung C — … zuordnen»); C itself is refused while it is still issued («noch nicht verbucht … erst «Journal verbuchen»», O6)',
    str_contains((string) $f7AssignA, 'ersetzt durch Rechnung ' . $f7NumC) && str_contains((string) $f7AssignC, 'noch nicht verbucht'), json_encode([$f7AssignA, $f7AssignC], JSON_UNESCAPED_UNICODE));
$postJournal();
$f7Assigned = $f7Bank()->assign((int) $f7Tx[0]['id'], $f7NumC);
$f7Booked   = $f7Bank()->book($f7Msg->getId());
$f7After    = $db->fetchAssociative('SELECT * FROM bank_transaction WHERE id = ?', [(int) $f7Tx[0]['id']]);
check('FJ73 after «Journal verbuchen» the one click assigns C (matched, the suggestion cleared) and «Verbuchen» books the payment on C — C paid in full, A and B (void) untouched',
    $f7Assigned->getInvoice()?->getId() === $f7C && $f7After['state'] === 'booked' && $f7After['suggested_invoice_id'] === null && (int) $f7After['invoice_id'] === $f7C
    && (new InvoicingService($wireDi(), 'tester'))->openAmount($readInvoice($f7C))->isZero()
    && (int) $db->fetchOne('SELECT COUNT(*) FROM payment_allocation WHERE invoice_id IN (?, ?)', [$f7A, $f7B]) === 0);

// Step 8 — the mails.
$f7Mails  = new \Z77\Module\Debtor\Mail\InvoiceMails($wireDi(), new \Z77\Shared\Mail\EmailService());
$f7Sender = new \Z77\Shared\Mail\SenderIdentity('Max Muster', 'max@example.ch');
/** Queues the document's mail on a fresh wiring with the e-mail service (the outbox renders the body at queue time). */
$f7Queue  = function (int $id) use ($readInvoice, $f7Sender): array {
    $doc = $readInvoice($id);
    DI::getInstance()->set('EmailService', fn() => new \Z77\Shared\Mail\EmailService(), true);
    return (new \Z77\Module\Debtor\Mail\InvoiceMails(DI::getUnifiedEntityManager(), new \Z77\Shared\Mail\EmailService()))->queue([$doc], 'tester', $f7Sender);
};
$f7X = $f7Issue('2026-12-03');
$db->executeStatement("UPDATE invoice SET addr_email = 'muster@example.ch' WHERE id = ?", [$f7X]);
$f7Q1 = $f7Queue($f7X);
$f7Row1 = $db->fetchAssociative("SELECT * FROM mail_outbox WHERE source = ? ORDER BY id DESC LIMIT 1", ['invoice:' . $f7X]);
$f7R1Bytes = (string) file_get_contents($base . '/' . $f4Revs($f7X)[0]['file_path']);
$service($wireDi())->revise($f7X, (int) $invoiceRow($f7X)['version'], $f4Draft('2026-12-03', 'Beratung, Version zwei', '150.00'));
$f7Prov = \Z77\Module\Mailing\Attachments\AttachmentProviders::fromModules(DI::getModuleManager());
$f7Dels = $f7Mails->deliveries([$f7X])[$f7X] ?? [];
check('FJ74 a mail is queued with the attachment of the VERSION: `invoice-pdf:<id>@1`; after a revision the queued mail still sends revision 1\'s archived file byte for byte (decision 21); `@2` is the current file, `@3` is refused; the mail of r1 no longer COVERS the document (per version) — per document it would',
    count($f7Q1['queued']) === 1 && json_decode($f7Row1['attachments'], true) === ['invoice-pdf:' . $f7X . '@1']
    && $f7Prov->resolve('invoice-pdf:' . $f7X . '@1')->bytes === $f7R1Bytes && $f7Prov->resolve('invoice-pdf:' . $f7X . '@2')->bytes === (string) file_get_contents($base . '/' . $f4Revs($f7X)[1]['file_path'])
    && (new \Z77\Module\Debtor\Mail\InvoicePdfAttachment())->accepts($f7X . '@2') && !(new \Z77\Module\Debtor\Mail\InvoicePdfAttachment())->accepts($f7X . '@3')
    && ($f7Dels[0]['attachments'] ?? null) === ['invoice-pdf:' . $f7X . '@1'] && !\Z77\Module\Debtor\Mail\InvoiceMails::isCovered($f7Dels, $readInvoice($f7X)) && \Z77\Module\Debtor\Mail\InvoiceMails::isCovered($f7Dels),
    json_encode([$f7Row1['attachments'] ?? null, $f7Dels], JSON_UNESCAPED_UNICODE));
$f7StampX = (string) $invoiceRow($f7X)['document_stamp'];
$f7Y = $f7Replace($f7X, '180.00');
$f7Mail = $f7Mails->compose($readInvoice($f7Y), $f7Sender);
check('FJ75 the REPLACEMENT cancels the predecessor\'s WAITING mail (state cancelled) — and the successor is mailed with its own kind `invoice-replacement`: subject «Rechnung <Y> (ersetzt Rechnung <X>) — …», the text names X, its ID (stamp) and date (owner decision O8)',
    $db->fetchOne('SELECT state FROM mail_outbox WHERE id = ?', [(int) $f7Row1['id']]) === 'cancelled'
    && $f7Mails->mailKindFor($readInvoice($f7Y)) === 'invoice-replacement' && $f7Mails->mailKindFor($readInvoice($f7C)) === 'invoice-replacement' && $f7Mails->mailKindFor($readInvoice($f7D)) === 'invoice'
    && str_contains($f7Mail['subject'], 'Rechnung ' . $invoiceRow($f7Y)['number'] . ' (ersetzt Rechnung ' . $invoiceRow($f7X)['number'] . ')')
    && str_contains($f7Mail['body'], 'ersetzt die Rechnung ' . $invoiceRow($f7X)['number'] . ' (ID ' . $f7StampX . ') vom 03.12.2026') && $f7Mail['kind'] === 'invoice-replacement',
    json_encode($f7Mail, JSON_UNESCAPED_UNICODE));
$f7Z = $f7Issue('2026-12-04');
$db->executeStatement("UPDATE invoice SET addr_email = 'muster@example.ch' WHERE id IN (?, ?)", [$f7Z, $f7Y]);
$f7Queue($f7Z);
$f7Queue($f7Y);
$db->executeStatement("UPDATE mail_outbox SET state = 'sent', sent_at = '2026-12-05 10:00:00' WHERE source = ?", ['invoice:' . $f7Y]);
$service($wireDi())->delete($f7Z, (int) $invoiceRow($f7Z)['version'], 'Harness: doppelt');
$f7Replace($f7Y, '190.00');
check('FJ76 a DELETION cancels the waiting mail as well; a mail already SENT stays sent (history) when its document is replaced afterwards',
    $db->fetchOne("SELECT state FROM mail_outbox WHERE source = ? ORDER BY id DESC LIMIT 1", ['invoice:' . $f7Z]) === 'cancelled'
    && $db->fetchOne("SELECT state FROM mail_outbox WHERE source = ? ORDER BY id DESC LIMIT 1", ['invoice:' . $f7Y]) === 'sent');
$f7Kinds = \Z77\Shared\Mail\DocumentMailKinds::fromModules(DI::getModuleManager());
check('FJ77 the kind `invoice-replacement` is declared by debtor (de + en) with the placeholders {ersetzt}, {ersetzt_id}, {ersetzt_datum} — editable under Service › E-Mail › Beleg-Mails like every document mail',
    $f7Kinds->has('invoice-replacement') && $f7Kinds->languages('invoice-replacement') === ['de', 'en']
    && array_intersect(['ersetzt', 'ersetzt_id', 'ersetzt_datum'], array_keys($f7Kinds->get('invoice-replacement')['placeholders'])) === ['ersetzt', 'ersetzt_id', 'ersetzt_datum']);

// ── step 9: the report hint, the VAT-return check, the dashboard (ADR-054) ──
$f9Summary = $em->getRepository(Invoice::class)->journalSummary();
$f9Issued  = (int) $db->fetchOne("SELECT COUNT(*) FROM invoice WHERE state = 'issued'");
$f9Checks  = \Z77\Persistence\Doctrine\OpenWork\OpenWorkChecks::fromModules(DI::getModuleManager());
$f9Report  = $f9Checks->ask('ledger-report', ['from' => day('2026-01-01'), 'to' => day('2026-12-31')]);
$f9Empty   = $f9Checks->ask('ledger-report', ['from' => day('2030-01-01'), 'to' => day('2030-12-31')]);
$f9Vat     = $f9Checks->ask('vat-return', ['from' => day('2026-10-01'), 'to' => day('2026-12-31')]);
check('FJ90 step 9: journalSummary counts the issued documents (as SQL does); `ledger-report` WARNS «… im Faktura-Journal noch nicht verbucht (Total …)» for a range with issued invoices, says nothing for an empty one; `vat-return` BLOCKS the quarter',
    $f9Summary['count'] === $f9Issued && $f9Issued > 0
    && count($f9Report->warnings()) === 1 && !$f9Report->isBlocked() && str_contains($f9Report->warnings()[0]->message, 'im Faktura-Journal noch nicht verbucht (Total CHF ')
    && $f9Empty->isEmpty() && $f9Vat->isBlocked(),
    json_encode([$f9Summary['count'], $f9Issued, array_map(fn($f) => $f->message, $f9Report->warnings())], JSON_UNESCAPED_UNICODE));
$f9Entries = [];
foreach ((new \Z77\Module\Debtor\Dashboard\DebtorDashboard())->entries(new \Z77\Shared\Auth\AuthUser(['id' => 1, 'user_name' => 'harness', 'roles' => [\Z77\Core\Config\AuthRole::ADMIN]])) as $f9E) {
    $f9Entries[$f9E->label] = $f9E;
}
$f9Label = $f9Summary['blocked'] > 0 ? 'Faktura-Journal gesperrt (neu fakturieren)' : 'Faktura-Journal nicht verbucht';
check('FJ91 step 9: the dashboard names the journal with its count (urgent while «Neu fakturieren» blocks it, else todo); the drafts entry says «nicht fakturiert»',
    ($f9Entries[$f9Label] ?? null)?->count === $f9Summary['count'] && !isset($f9Entries['Rechnungsentwürfe nicht verbucht']),
    json_encode(array_keys($f9Entries), JSON_UNESCAPED_UNICODE));


// ── IMP. An imported document adopted as posted (ADR-054 addendum 2026-11-11, the wdv import) ──
echo "IMP. Invoice::adoptPosted() — a document issued and posted elsewhere: final, no stamp, no archive, no journal; payable, credit-note target, reprint\n";
$impEm  = $wireDi();
$impSvc = $service($impEm);
$impDoc = $impSvc->invoice($f4Draft('2026-12-05', 'Import aus wdv', '200.00'));
$impNo  = 26129901;
$impDoc->assignNumber($impNo, $impSvc->bookedPaymentPart($impDoc)->numbered($f7Customer, $impNo, 'Rechnung ' . $impNo));
$impDoc->adoptPosted('2026/9901', 'wdv-import', new \DateTimeImmutable('2026-12-05 12:00:00'));
$impEm->flush();
$impId  = (int) $impDoc->getId();
$impRow = $invoiceRow($impId);
check('IMP1 adopted: state final with its ORIGINAL number and the ledger reference of the existing entry; no stamp, not issued, no journal posting, no archived revision; posted by the importer; NOTHING posted (no journal entry with its key)',
    $impRow['state'] === 'final' && (int) $impRow['number'] === $impNo && $impRow['ledger_entry_ref'] === '2026/9901' && $impRow['document_stamp'] === null
    && $impRow['issued_at'] === null && $impRow['journal_posting_id'] === null && $impRow['posted_by'] === 'wdv-import'
    && (int) $db->fetchOne('SELECT COUNT(*) FROM invoice_revision WHERE invoice_id = ?', [$impId]) === 0
    && !in_array($impId, array_column($wireDi()->getRepository(Invoice::class)->journalVersions(), 'id'), true),
    json_encode($impRow));
$impTwice = caught(fn() => $readInvoice($impId)->adoptPosted('2026/9902', 'wdv-import', new \DateTimeImmutable()), \LogicException::class)?->getMessage();
$impBare  = $service($wireDi())->invoice($f4Draft('2026-12-05', 'ohne Nummer', '10.00'));
$impNoNum = caught(fn() => $impBare->adoptPosted(null, 'wdv-import', new \DateTimeImmutable()), \LogicException::class)?->getMessage();
check('IMP2 adopted once, from a draft only; a draft without its number is refused',
    str_contains((string) $impTwice, 'no longer a draft') && str_contains((string) $impNoNum, 'original number'), json_encode([$impTwice, $impNoNum]));
$impPdf = (new \Z77\Module\Debtor\Pdf\InvoiceArchive($wireDi()))->pdf($readInvoice($impId));
check('IMP3 the reprint renders live (no archived file — the state of a document posted before the journal)', str_starts_with($impPdf, '%PDF'));
$impOpen = (new InvoicingService($wireDi(), 'tester'))->openAmount($readInvoice($impId));
check('IMP4 an open item: its open amount is the gross total', $impOpen->toDecimal() === $impRow['gross_total'], $impOpen->toDecimal());
(new PaymentService($wireDi(), 'tester'))->record(new PaymentDraft($impId, day('2026-12-10'), chf('100.00'), chf('0.00'), chf('0.00'), 'qr'));
$impOpen2 = (new InvoicingService($wireDi(), 'tester'))->openAmount($readInvoice($impId));
check('IMP5 a payment is allocated to it (partial): the open amount drops by the payment', $impOpen2->toDecimal() === bcsub((string) $impRow['gross_total'], '100.00', 2), $impOpen2->toDecimal());
$impCn = $service($wireDi())->invoice(InvoiceDraft::creditNote($impId, $mid, day('2026-12-11'), 'CHF', [
    LineDraft::service('Korrektur Import', '1.000', 'Std.', chf('10.00'), 'UN', '3400'),
]));
check('IMP6 a credit note against it is accepted (a draft referencing the imported invoice)', $impCn->isCreditNote() && $impCn->getCreditNoteOf()?->getId() === $impId);
$service($wireDi())->discard((int) $impCn->getId(), (int) $impCn->getVersion());
$service($wireDi())->discard((int) $impBare->getId(), (int) $impBare->getVersion());


// ── FV. The dunning fee carries the dunned invoice's VAT (DEBTOR-FEE-VAT-001, owner 2026-11-24) ──
// ADR-041 addendum 2026-11-24 point 11: for a LIABLE mandator the fee takes the tax code of the dunned invoice (the code
// of its largest share, at that invoice's snapshot rate); the level's fee is what the customer pays, the tax extracted.
// Runs on the state above (a full run) or on the FJ checkpoint; the run dates (1.10. / 11.10.2026) are after every
// earlier run (T: 12.8.), not in the future, and in October — section U3 leaves the November range full.
echo "FV. The dunning fee with VAT: the code of the dunned invoice's largest share, its snapshot rate, gross = the level's fee; not liable / no code: unchanged\n";
$fvFeeAccount = (string) $db->fetchOne('SELECT account_dunning_fee FROM mandator');
$fvWasLiable  = (bool) $db->fetchOne('SELECT liable_to_vat FROM mandator');
// The flag in SQL: MandatorService refuses «liable» without a UID, and the harness mandator has none.
$fvLiable     = function (bool $liable) use ($db): void {
    $db->executeStatement('UPDATE mandator SET liable_to_vat = ?', [(int) $liable]);
};
/** A posted invoice of Müller dated 3.8.2026 (net-30: due 2.9.), the lines as given, the service date as given. */
$fvInvoice = function (array $lines, string $serviceFrom = '2026-08-03') use ($service, $wireDi, $at, $readInvoice, &$mid): Invoice {
    $doc = $service($wireDi())->invoice(InvoiceDraft::invoice($mid, day('2026-08-03'), day($serviceFrom), 'CHF', $lines, paymentTermsCode: 'net-30', paymentTargetCode: 'qr'));
    $service($wireDi())->finalize([$at($doc->getId())]);
    return $readInvoice($doc->getId());
};
$fvLiable(true);
$fvA = $fvInvoice([LineDraft::lumpSum('Beratung', chf('100.00'), 'UN', '3400')]);
$fvB = $fvInvoice([LineDraft::lumpSum('Beratung', chf('100.00'), 'UN', '3400'), LineDraft::lumpSum('Bücher', chf('300.00'), 'UR', '3400')]);
$fvC = $fvInvoice([LineDraft::lumpSum('Beratung 2023', chf('100.00'), 'UN', '3400')], '2023-12-15');
$fvD = $fvInvoice([LineDraft::lumpSum('Export', chf('100.00'), 'UE', '3400')]);
$fvE = $fvInvoice([LineDraft::lumpSum('Export', chf('108.10'), 'UE', '3400'), LineDraft::lumpSum('Beratung', chf('100.00'), 'UN', '3400')]);
$fvG = $fvInvoice([LineDraft::lumpSum('Beratung', chf('100.00'), 'UN', '3400')]);
$fvLiable(false);
$fvF = $fvInvoice([LineDraft::lumpSum('Beratung ohne MWST', chf('100.00'), 'UN', '3400')]);   // issued while NOT liable: no code
$fvLiable(true);
check('FV0 the dunned invoices: A one code (UN 8.1 %), B UN 108.10 < UR 307.80, C UN at the OLD rate 7.7 % (service 15.12.2023), D only UE (0 %), E a tie UE 108.10 = UN 108.10 (UE first), F without any code, G UN',
    $fvA->getTaxes()[0]->getTaxRate() === 810 && count($fvB->getTaxes()) === 2 && $fvB->getTaxes()[0]->getTaxCode() === 'UN' && $fvB->getTaxes()[1]->getTaxCode() === 'UR'
    && $fvC->getTaxes()[0]->getTaxRate() === 770 && $fvD->getTaxes()[0]->getTaxCode() === 'UE' && $fvD->getTaxes()[0]->getTaxRate() === 0
    && $fvE->getTaxes()[0]->getTaxCode() === 'UE' && $fvE->getTaxes()[0]->getBase()->add($fvE->getTaxes()[0]->getTax())->equals($fvE->getTaxes()[1]->getBase()->add($fvE->getTaxes()[1]->getTax()))
    && !$fvF->carriesVat() && $fvF->getTaxes() === [] && $fvG->carriesVat());
$fvDun  = fn(UnifiedEntityManager $em) => new DunningService($em, 'mahner');
$fvAll  = array_map(fn(Invoice $i) => (int) $i->getId(), [$fvA, $fvB, $fvC, $fvD, $fvE, $fvF, $fvG]);
$fvRun1 = $fvDun($wireDi())->run(day('2026-10-01'), $fvAll);   // «Zahlungserinnerung» — no fee
$fvRun2 = $fvDun($wireDi())->run(day('2026-10-11'), array_slice($fvAll, 0, 6));   // «1. Mahnung», 20.00 — liable
$fvLiable(false);
$fvRun3 = $fvDun($wireDi())->run(day('2026-10-11'), [(int) $fvG->getId()]);   // the same level, mandator NOT liable
$fvLiable($fvWasLiable);
$fvFeeOf = function (\Z77\Module\Debtor\Entities\DunningRun $run, Invoice $invoice) use ($readInvoice): ?Invoice {
    foreach ($run->getNotices() as $notice) {
        if ($notice->getInvoice()->getId() === $invoice->getId()) {
            return $notice->getFeeInvoice() === null ? null : $readInvoice((int) $notice->getFeeInvoice()->getId());
        }
    }
    return null;
};
[$fvFeeA, $fvFeeB, $fvFeeC, $fvFeeD, $fvFeeE, $fvFeeF] = array_map(fn(Invoice $i) => $fvFeeOf($fvRun2, $i), [$fvA, $fvB, $fvC, $fvD, $fvE, $fvF]);
$fvFeeG = $fvFeeOf($fvRun3, $fvG);
check('FV1 the runs: seven reminders without a fee, then six «1. Mahnung» and one more (not liable), each with its fee document — booked, gross 20.00 = the level\'s fee, price mode gross',
    count($fvRun1->getNotices()) === 7 && array_filter($fvRun1->getNotices(), fn($n) => $n->getFeeInvoice() !== null) === []
    && count(array_filter([$fvFeeA, $fvFeeB, $fvFeeC, $fvFeeD, $fvFeeE, $fvFeeF, $fvFeeG])) === 7
    && array_filter([$fvFeeA, $fvFeeB, $fvFeeC, $fvFeeD, $fvFeeE, $fvFeeF, $fvFeeG], fn(?Invoice $f) => $f === null || !$f->isPosted() || $f->getGrossTotal()->toDecimal() !== '20.00' || $f->getPriceMode() !== 'gross') === []);
$fvTax = fn(Invoice $fee): array => array_map(fn($t) => [$t->getTaxCode(), $t->getTaxCategory(), $t->getTaxLabel(), $t->getTaxRate(), $t->getBase()->toDecimal(), $t->getTax()->toDecimal()], $fee->getTaxes());
$fvLine = fn(Invoice $fee): array => [$fee->getLines()[0]->getTaxCode(), $fee->getLines()[0]->getTaxRate(), $fee->getLines()[0]->getTaxLabel(), $fee->getLines()[0]->getRevenueAccount()];
check('FV2 liable, one code: the fee carries UN at 8.1 % with the invoice\'s label, on the dunning-fee account; 20.00 inclusive → net 18.50 + tax 1.50 (20.00 × 810 / 10810), no rounding; the service date is the DUNNED supply\'s (3.8.2026)',
    $fvLine($fvFeeA) === ['UN', 810, $fvA->getTaxes()[0]->getTaxLabel(), $fvFeeAccount] && $fvTax($fvFeeA) === [['UN', 'standard', $fvA->getTaxes()[0]->getTaxLabel(), 810, '18.50', '1.50']]
    && $fvFeeA->getNetTotal()->toDecimal() === '18.50' && $fvFeeA->getTaxTotal()->toDecimal() === '1.50' && $fvFeeA->getRounding()->isZero() && $fvFeeA->carriesVat()
    && $fvFeeA->getServiceFrom()->format('Y-m-d') === '2026-08-03',
    json_encode([$fvLine($fvFeeA), $fvTax($fvFeeA)], JSON_UNESCAPED_UNICODE));
$fvJl = $entryLines((string) $fvFeeA->getLedgerEntryRef());
$fvNetLine = array_values(array_filter($fvJl, fn($r) => $r['account_number'] === $fvFeeAccount))[0] ?? [];
check('FV3 the posting of the fee, like an invoice line (PostingBuilder): receivable DEBIT 20.00 | fee account CREDIT 18.50 with tax_code UN, rate 810, base 18.50, tax 1.50 ON that net line | the VAT account CREDIT 1.50 without tax data — balanced',
    count($fvJl) === 3 && $fvJl[0]['debit'] === '20.00'
    && ($fvNetLine['credit'] ?? null) === '18.50' && $fvNetLine['tax_code'] === 'UN' && (int) $fvNetLine['tax_rate'] === 810 && $fvNetLine['tax_base'] === '18.50' && $fvNetLine['tax_amount'] === '1.50'
    && count(array_filter($fvJl, fn($r) => $r['account_number'] === '2200' && $r['credit'] === '1.50' && $r['tax_code'] === null)) === 1
    && $sumOf($fvJl, 'debit')->equals($sumOf($fvJl, 'credit')),
    json_encode($fvJl));
check('FV4 two codes: the code of the LARGEST share — UR (307.80) over UN (108.10), not the first row: 2.6 %, tax 0.51 (20.00 × 260 / 10260), net 19.49',
    $fvLine($fvFeeB)[0] === 'UR' && $fvTax($fvFeeB) === [['UR', 'reduced', $fvB->getTaxes()[1]->getTaxLabel(), 260, '19.49', '0.51']],
    json_encode($fvTax($fvFeeB), JSON_UNESCAPED_UNICODE));
check('FV5 an invoice at the OLD rate (service 15.12.2023): the fee takes the invoice\'s snapshot 7.7 %, not today\'s 8.1 % — tax 1.43, net 18.57; its service date is the invoice\'s 15.12.2023',
    $fvLine($fvFeeC)[1] === 770 && $fvTax($fvFeeC) === [['UN', 'standard', $fvC->getTaxes()[0]->getTaxLabel(), 770, '18.57', '1.43']]
    && $fvFeeC->getServiceFrom()->format('Y-m-d') === '2023-12-15',
    json_encode($fvTax($fvFeeC), JSON_UNESCAPED_UNICODE));
$fvJlD = $entryLines((string) $fvFeeD->getLedgerEntryRef());
check('FV6 an invoice with only a zero-rated code (UE 0 %): the fee follows that code — UE at 0 %, no tax (net = gross 20.00), no VAT line; the net line carries UE with tax 0.00. No standard rate invented',
    $fvLine($fvFeeD)[0] === 'UE' && $fvTax($fvFeeD) === [['UE', 'zero', $fvD->getTaxes()[0]->getTaxLabel(), 0, '20.00', '0.00']] && $fvFeeD->getTaxTotal()->isZero()
    && count($fvJlD) === 2 && $fvJlD[1]['tax_code'] === 'UE' && $fvJlD[1]['credit'] === '20.00' && $fvJlD[1]['tax_amount'] === '0.00',
    json_encode([$fvTax($fvFeeD), $fvJlD], JSON_UNESCAPED_UNICODE));
check('FV7 a tie of the largest shares (UE 108.10 = UN 108.10): the first in the summary\'s order — UE',
    $fvLine($fvFeeE)[0] === 'UE' && $fvFeeE->getTaxTotal()->isZero());
$fvJlF = $entryLines((string) $fvFeeF->getLedgerEntryRef());
$fvJlG = $entryLines((string) $fvFeeG->getLedgerEntryRef());
check('FV8 unchanged without VAT: an invoice issued WITHOUT a code (liable now) and a mandator NOT liable — the fee has no tax code, no tax row, net = gross = 20.00, its service date the run date; the posting receivable / fee account only, no tax data',
    $fvLine($fvFeeF) === [null, null, null, $fvFeeAccount] && $fvFeeF->getTaxes() === [] && $fvFeeF->getNetTotal()->toDecimal() === '20.00' && !$fvFeeF->carriesVat()
    && $fvLine($fvFeeG) === [null, null, null, $fvFeeAccount] && $fvFeeG->getTaxes() === [] && $fvFeeG->getNetTotal()->toDecimal() === '20.00' && !$fvFeeG->carriesVat()
    && $fvFeeG->getServiceFrom()->format('Y-m-d') === '2026-10-11'
    && count($fvJlF) === 2 && count($fvJlG) === 2 && array_filter(array_merge($fvJlF, $fvJlG), fn($r) => $r['tax_code'] !== null || $r['tax_amount'] !== null) === [],
    json_encode([$fvJlF, $fvJlG]));
$fvPdf   = \Z77\Module\Debtor\Pdf\InvoicePdf::of($fvFeeA, $wireDi())->withoutCompression()->output();
$fvPdfNo = \Z77\Module\Debtor\Pdf\InvoicePdf::of($fvFeeG, $wireDi())->withoutCompression()->output();
check('FV9 the fee document prints its VAT like an invoice (the ONE layout, pdf/documentSummary): the MWST column, «inkl. MWST», «MWST 8.1 % auf 18.50» with 1.50, Total CHF 20.00; the fee without VAT prints neither column, fact nor VAT row',
    str_contains($fvPdf, '(MWST)') && str_contains($fvPdf, 'inkl. MWST') && str_contains($fvPdf, 'MWST 8.1 % auf 18.50') && str_contains($fvPdf, '(1.50)') && str_contains($fvPdf, '(Total CHF)')
    && !str_contains($fvPdfNo, '(MWST)') && !str_contains($fvPdfNo, 'inkl. MWST') && !str_contains($fvPdfNo, '% auf') && str_contains($fvPdfNo, '(Total CHF)'));
$useRequest(['id' => (string) $fvFeeA->getId()]);
$host = $fjInvoiceHost();
$host->editAction();
$fvMask = $renderMain($host);
check('FV10 the fee\'s mask (read-only) shows what it carries: the MWST column and «MWST 8.1 % auf 18.50» in the totals; «Mahngebühr zu» names the invoice',
    str_contains($fvMask, '<span class="be-list__col">MWST</span>') && str_contains($fvMask, 'MWST 8.1 % auf 18.50') && str_contains($fvMask, 'Mahngebühr zu'));
$fvCn = $service($wireDi())->preview(InvoiceDraft::creditNote((int) $fvFeeC->getId(), $mid, day('2026-11-21'), 'CHF', [LineDraft::lumpSum('Mahngebühr storniert', chf('20.00'), 'UN', $fvFeeAccount)], priceMode: \Z77\Module\Vat\Calculation\PriceMode::Gross));
check('FV11 a credit note against the old-rate fee (the correction of DEBTOR-DUN-003) takes the fee\'s service date and so its rate: 7.7 %, tax 1.43 — not refused `credit-note-rate`',
    $fvCn->carriesVat() && $fvCn->getTaxes()[0]->getTaxRate() === 770 && $fvCn->getTaxTotal()->toDecimal() === '1.43');
check('FV12 a fee draft naming a document that is no invoice (here: a fee) as the dunned invoice is a programming error, not a refusal',
    throws(fn() => $service($wireDi())->preview(InvoiceDraft::fee($mid, day('2026-11-20'), 'CHF', chf('20.00'), 'x', $fvFeeAccount, 'qr', 'dunning', 'fv:x', (int) $fvFeeA->getId())), \InvalidArgumentException::class));
// The mandator's UID in the letterhead of every debtor print (MANDATOR-PDF-UID-001, owner 2026-11-24): invoice, fee
// document and dunning notice all draw module-mandator's `pdf/letterhead`. The harness mandator has no UID — set here,
// for this check only: liable → «CHE-… MWST», not liable → the UID without the suffix, no UID → no line.
$fvUidSet = function (string $uid, bool $liable) use ($db): void {
    $db->executeStatement('UPDATE mandator SET uid = ?, liable_to_vat = ?', [$uid, (int) $liable]);
};
$fvNoticeA = array_values(array_filter($fvRun2->getNotices(), fn($n) => $n->getInvoice()->getId() === $fvA->getId()))[0];
$fvPrints  = function () use ($wireDi, $fvA, $fvFeeA, $fvNoticeA, $fvDun): array {
    $em     = $wireDi();
    $notice = $fvDun($em)->notice((int) $fvNoticeA->getId());
    return [
        \Z77\Module\Debtor\Pdf\InvoicePdf::of($em->getRepository(Invoice::class)->withLines((int) $fvA->getId()), $em)->withoutCompression()->output(),
        \Z77\Module\Debtor\Pdf\InvoicePdf::of($em->getRepository(Invoice::class)->withLines((int) $fvFeeA->getId()), $em)->withoutCompression()->output(),
        DunningPdf::of($notice, $fvDun($em)->levelOf($notice), $em)->withoutCompression()->output(),
    ];
};
$fvUidKeep = [(string) $db->fetchOne('SELECT uid FROM mandator'), (bool) $db->fetchOne('SELECT liable_to_vat FROM mandator')];
$fvUidSet('CHE-109.322.551', true);
$fvWithMwst = $fvPrints();
$fvUidSet('CHE-109.322.551', false);
$fvWithout  = $fvPrints();
$fvUidSet('', true);
$fvNone     = $fvPrints();
$fvUidSet($fvUidKeep[0], $fvUidKeep[1]);
check('FV13 the UID in the letterhead of invoice, fee document and dunning notice (MANDATOR-PDF-UID-001): liable → «CHE-109.322.551 MWST»; not liable → the UID without « MWST»; no UID → no line',
    array_filter($fvWithMwst, fn(string $p) => !str_contains($p, 'CHE-109.322.551 MWST')) === []
    && array_filter($fvWithout, fn(string $p) => !str_contains($p, 'CHE-109.322.551') || str_contains($p, 'CHE-109.322.551 MWST')) === []
    && array_filter($fvNone, fn(string $p) => str_contains($p, 'CHE-')) === []);


// ── LS. Loss / discount on a ROUNDED invoice: the uncoded share keeps its sign (DEBTOR-LOSS-SPLIT-001, 2026-11-24) ──
// PaymentPostingBuilder::sharesPerCode(): coded part = amount × coded gross / gross total, the uncoded REST signed.
// Until 2026-11-24 abs(uncoded) was an allocation weight: a full loss on an invoice rounded DOWN posted 0.04 of base too
// little and the 0.02 rounding as a debit. Here (not in Q) so `--from=FJ` reaches it and Q's counts stay as they are.
echo "LS. A loss on a rounded invoice: the coded part by coded gross / total, the uncoded rest with its sign — the bases cancel\n";
$lsAcc     = $db->fetchAssociative('SELECT account_receivable, account_loss FROM mandator');
$lsWasLiable = (bool) $db->fetchOne('SELECT liable_to_vat FROM mandator');
$db->executeStatement("UPDATE mandator SET liable_to_vat = 1");   // SQL: the service refuses «liable» without a UID
$lsPay     = fn(UnifiedEntityManager $em) => new PaymentService($em, 'kassier');
/** A posted invoice of Müller dated 5.10.2026, lump-sum lines [amount, code], net mode. */
$lsInvoice = function (array $lines) use ($service, $wireDi, $at, $readInvoice, &$mid): Invoice {
    $doc = $service($wireDi())->invoice(InvoiceDraft::invoice($mid, day('2026-10-05'), day('2026-10-05'), 'CHF',
        array_map(fn(array $l) => LineDraft::lumpSum('Leistung', chf($l[0]), $l[1], '3400'), $lines), paymentTermsCode: 'net-30'));
    $service($wireDi())->finalize([$at($doc->getId())]);
    return $readInvoice($doc->getId());
};
/** Records a pure loss of $amount (no money, no target) and returns its journal lines. */
$lsLoss = function (Invoice $invoice, string $amount) use ($lsPay, $wireDi, $entryLines): array {
    $p = $lsPay($wireDi())->record(new PaymentDraft((int) $invoice->getId(), day('2026-10-20'), chf('0.00'), chf('0.00'), chf($amount), '', 'uneinbringlich'));
    return $entryLines((string) $p->getAllocations()[0]->getLedgerEntryRef());
};
$lsRow = fn(array $lines, string $account, string $side, ?string $code) => array_values(array_filter($lines, fn($r) => $r['account_number'] === $account && $r[$side] !== '0.00' && $r['tax_code'] === $code));
$lsBaseOf = fn(array $lines, string $code) => array_reduce(array_filter($lines, fn($r) => $r['tax_code'] === $code), fn(Money $s, array $r) => $s->add(Money::fromDecimal((string) $r['tax_base'], 'CHF')), chf('0.00'));

$ls1  = $lsInvoice([['92.53', 'UN']]);
$ls1L = $lsLoss($ls1, '100.00');
$ls1I = $entryLines((string) $ls1->getLedgerEntryRef());
$ls1N = $lsRow($ls1L, $lsAcc['account_loss'], 'debit', 'UN');
$ls1R = $lsRow($ls1L, $lsAcc['account_loss'], 'credit', null);
check('LS1 rounded DOWN (92.53 + 7.49 = 100.02 → 100.00, rounding −0.02), full loss 100.00: loss DEBIT 92.53 with UN 810, base −92.53, tax −7.49 | 2200 DEBIT 7.49 | loss CREDIT 0.02 without tax data («Verlust ohne MWST») | receivable CREDIT 100.00; balanced; invoice base + loss base = 0.00',
    $ls1->getRounding()->toDecimal() === '-0.02' && $ls1->getGrossTotal()->toDecimal() === '100.00'
    && count($ls1L) === 4 && count($ls1N) === 1 && $ls1N[0]['debit'] === '92.53' && (int) $ls1N[0]['tax_rate'] === 810 && $ls1N[0]['tax_base'] === '-92.53' && $ls1N[0]['tax_amount'] === '-7.49'
    && count($lsRow($ls1L, '2200', 'debit', null)) === 1 && $lsRow($ls1L, '2200', 'debit', null)[0]['debit'] === '7.49'
    && count($ls1R) === 1 && $ls1R[0]['credit'] === '0.02' && $ls1R[0]['tax_base'] === null && $ls1R[0]['text'] === 'Verlust ohne MWST'
    && $lsRow($ls1L, $lsAcc['account_receivable'], 'credit', null)[0]['credit'] === '100.00'
    && $sumOf($ls1L, 'debit')->equals($sumOf($ls1L, 'credit')) && $lsBaseOf($ls1I, 'UN')->add($lsBaseOf($ls1L, 'UN'))->isZero(),
    json_encode($ls1L));
$ls2  = $lsInvoice([['90.04', 'UN']]);
$ls2L = $lsLoss($ls2, '97.35');
$ls2N = $lsRow($ls2L, $lsAcc['account_loss'], 'debit', 'UN');
$ls2R = $lsRow($ls2L, $lsAcc['account_loss'], 'debit', null);
check('LS2 rounded UP (90.04 + 7.29 = 97.33 → 97.35, +0.02), full loss 97.35 — unchanged, pinned: loss DEBIT 90.04 (base −90.04, tax −7.29) | 2200 DEBIT 7.29 | loss DEBIT 0.02 without tax data | receivable CREDIT 97.35',
    $ls2->getRounding()->toDecimal() === '0.02' && count($ls2L) === 4
    && count($ls2N) === 1 && $ls2N[0]['debit'] === '90.04' && $ls2N[0]['tax_base'] === '-90.04' && $ls2N[0]['tax_amount'] === '-7.29'
    && $lsRow($ls2L, '2200', 'debit', null)[0]['debit'] === '7.29' && count($ls2R) === 1 && $ls2R[0]['debit'] === '0.02'
    && $lsRow($ls2L, $lsAcc['account_receivable'], 'credit', null)[0]['credit'] === '97.35' && $sumOf($ls2L, 'debit')->equals($sumOf($ls2L, 'credit')),
    json_encode($ls2L));
$ls3  = $lsInvoice([['50.03', 'UN'], ['40.00', 'UR']]);
$ls3L = $lsLoss($ls3, '95.10');
$ls3I = $entryLines((string) $ls3->getLedgerEntryRef());
check('LS3 two rates rounded DOWN (50.03 + 4.05 at 8.1 %, 40.00 + 1.04 at 2.6 % = 95.12 → 95.10), full loss: the bases cancel EXACTLY per code (UN 50.03, UR 40.00), the 0.02 a credit without tax data; balanced',
    $ls3->getRounding()->toDecimal() === '-0.02'
    && $lsBaseOf($ls3I, 'UN')->add($lsBaseOf($ls3L, 'UN'))->isZero() && $lsBaseOf($ls3I, 'UR')->add($lsBaseOf($ls3L, 'UR'))->isZero()
    && $lsBaseOf($ls3L, 'UN')->toDecimal() === '-50.03' && $lsBaseOf($ls3L, 'UR')->toDecimal() === '-40.00'
    && ($lsRow($ls3L, $lsAcc['account_loss'], 'credit', null)[0]['credit'] ?? null) === '0.02' && $sumOf($ls3L, 'debit')->equals($sumOf($ls3L, 'credit')),
    json_encode($ls3L));
$ls4  = $lsInvoice([['92.53', 'UN']]);
$ls4L = $lsLoss($ls4, '50.00');
$ls4N = $lsRow($ls4L, $lsAcc['account_loss'], 'debit', 'UN');
check('LS4 a PARTIAL loss 50.00 on the invoice of LS1: coded 50.01 (50.00 × 100.02 / 100.00) → net 46.26 + tax 3.75; the uncoded −0.01 a CREDIT; receivable CREDIT 50.00; balanced',
    count($ls4N) === 1 && $ls4N[0]['debit'] === '46.26' && $ls4N[0]['tax_amount'] === '-3.75'
    && ($lsRow($ls4L, '2200', 'debit', null)[0]['debit'] ?? null) === '3.75'
    && ($lsRow($ls4L, $lsAcc['account_loss'], 'credit', null)[0]['credit'] ?? null) === '0.01'
    && $lsRow($ls4L, $lsAcc['account_receivable'], 'credit', null)[0]['credit'] === '50.00' && $sumOf($ls4L, 'debit')->equals($sumOf($ls4L, 'credit')),
    json_encode($ls4L));
$db->executeStatement("UPDATE mandator SET liable_to_vat = ?", [(int) $lsWasLiable]);


// ── PC. Payment charges «Gebühren»: an allocation kind WITHOUT a tax code (DEBTOR-FEE-KIND-001, owner 2026-11-24) ──
// ADR-041 addendum 2026-11-24 point 15 / MWST-Info 07, 1.1: a card or provider commission is NOT a reduction of the
// consideration — the charges post to the mandator's «Gebühren Zahlungsverkehr» (KMU 6940) without tax data, the
// invoice's turnover and VAT stay. Here at the end so `--from=FJ` reaches it and Q's counts stay; October, like LS.
echo "PC. Payment charges «Gebühren»: settle without touching turnover or VAT — the postings, beside a discount, edited, refused, not liable, the screen\n";
$pcAcc       = $db->fetchAssociative('SELECT account_receivable, account_discount, account_payment_charges FROM mandator');
$pcWasLiable = (bool) $db->fetchOne('SELECT liable_to_vat FROM mandator');
$db->executeStatement('UPDATE mandator SET liable_to_vat = 1');   // SQL: the service refuses «liable» without a UID
$pcPay     = fn(UnifiedEntityManager $em) => new PaymentService($em, 'kassier');
/** A posted invoice of Müller dated 6.10.2026, lump-sum lines [amount, code], net mode. */
$pcInvoice = function (array $lines) use ($service, $wireDi, $at, $readInvoice, &$mid): Invoice {
    $doc = $service($wireDi())->invoice(InvoiceDraft::invoice($mid, day('2026-10-06'), day('2026-10-06'), 'CHF',
        array_map(fn(array $l) => LineDraft::lumpSum('Leistung', chf($l[0]), $l[1], '3400'), $lines), paymentTermsCode: 'net-30'));
    $service($wireDi())->finalize([$at($doc->getId())]);
    return $readInvoice($doc->getId());
};
/** Σ tax_base per tax code of the journal lines dated in October 2026 — what the VAT return of the period sums. */
$pcBases   = fn(): array => $db->fetchAllKeyValue("SELECT l.tax_code, SUM(l.tax_base) FROM journal_line l JOIN journal_entry e ON e.id = l.entry_id WHERE l.tax_code IS NOT NULL AND e.entry_date BETWEEN '2026-10-01' AND '2026-10-31' GROUP BY l.tax_code ORDER BY l.tax_code");
$pcTaxed   = fn(array $lines): array => array_values(array_filter($lines, fn($r) => $r['tax_code'] !== null || $r['tax_rate'] !== null || $r['tax_base'] !== null || $r['tax_amount'] !== null));
$pcShape   = fn(array $lines): array => array_map(fn($r) => [$r['account_number'], $r['debit'], $r['credit']], $lines);
$pcKinds   = fn(\Z77\Module\Debtor\Entities\Payment $p): array => array_map(fn($a) => $a->kind()->value . ':' . $a->getAmount()->toDecimal(), $p->getAllocations());
$pcText    = fn(string $ref) => (string) $db->fetchOne("SELECT e.text FROM journal_entry e JOIN fiscal_year y ON y.id = e.fiscal_year_id WHERE CONCAT(y.code, '/', e.number) = ?", [$ref]);
$pcEntryId = fn(string $ref) => (int) $db->fetchOne("SELECT e.id FROM journal_entry e JOIN fiscal_year y ON y.id = e.fiscal_year_id WHERE CONCAT(y.code, '/', e.number) = ?", [$ref]);
$pcPayments = fn() => (int) $db->fetchOne('SELECT COUNT(*) FROM payment');

check('PC0 the kind: AllocationKind::Charges «Gebühren» on the DebtorAccounts key `charges` (the mandator\'s `payment-charges`, 6940 «Bankspesen» in the harness), no reduction of turnover — only discount and loss reduce it',
    \Z77\Module\Debtor\Entities\AllocationKind::Charges->value === 'charges' && \Z77\Module\Debtor\Entities\AllocationKind::Charges->label() === 'Gebühren'
    && \Z77\Module\Debtor\Entities\AllocationKind::Charges->accountKey() === 'charges' && $pcAcc['account_payment_charges'] === '6940'
    && array_values(array_map(fn($k) => $k->value, array_filter(\Z77\Module\Debtor\Entities\AllocationKind::cases(), fn($k) => $k->reducesTurnover()))) === ['discount', 'loss']
    && (new \Z77\Module\Debtor\Services\DebtorAccounts($wireDi()))->postableNumber('charges') === '6940');

$pc1 = $pcInvoice([['100.00', 'UN']]);   // 100.00 + 8.10 = 108.10
$pcBasesBefore = $pcBases();
$pc1P = $pcPay($wireDi())->record(new PaymentDraft((int) $pc1->getId(), day('2026-10-21'), chf('105.40'), chf('0.00'), chf('0.00'), '', 'Kartenzahlung', '1020', charges: chf('2.70')));
$pc1PL = $entryLines((string) $pc1P->getAllocations()[0]->getLedgerEntryRef());
$pc1CL = $entryLines((string) $pc1P->getAllocations()[1]->getLedgerEntryRef());
check('PC1 a payout net of a 2.70 commission (105.40 + 2.70 = 108.10): two allocations, two entries — 1020 DEBIT 105.40 | receivable CREDIT 105.40, and 6940 DEBIT 2.70 | receivable CREDIT 2.70; NO line with tax data, nothing on revenue (3400) or the VAT account (2200); the text «Gebühren Rechnung … · Name»',
    $pcKinds($pc1P) === ['payment:105.40', 'charges:2.70']
    && $pcShape($pc1PL) === [['1020', '105.40', '0.00'], [$pcAcc['account_receivable'], '0.00', '105.40']]
    && $pcShape($pc1CL) === [['6940', '2.70', '0.00'], [$pcAcc['account_receivable'], '0.00', '2.70']]
    && $pcTaxed(array_merge($pc1PL, $pc1CL)) === [] && array_filter(array_merge($pc1PL, $pc1CL), fn($r) => in_array($r['account_number'], ['3400', '2200'], true)) === []
    && str_starts_with($pcText((string) $pc1P->getAllocations()[1]->getLedgerEntryRef()), 'Gebühren ' . $pc1->documentName() . ' · '),
    json_encode([$pc1PL, $pc1CL]));
$pc1Facts = $wireDi()->getRepository(Invoice::class)->paymentFactsOf([(int) $pc1->getId()])[(int) $pc1->getId()] ?? null;
check('PC2 the invoice is settled (open 0.00) by payment + charges; «Zahlbetrag» counts the money that arrived only (105.40, DEBTOR-PAID-001); the period\'s tax bases are UNCHANGED — the charges took nothing off the turnover',
    $service($wireDi())->openAmount($readInvoice($pc1->getId()))->isZero()
    && $pc1Facts?->paid?->toDecimal() === '105.40' && $pcBases() === $pcBasesBefore,
    json_encode([$pcBasesBefore, $pcBases()]));

$pc3 = $pcInvoice([['100.00', 'UN'], ['100.00', 'UR']]);   // 108.10 + 102.60 = 210.70
$pc3P  = $pcPay($wireDi())->record(new PaymentDraft((int) $pc3->getId(), day('2026-10-21'), chf('200.00'), chf('8.00'), chf('0.00'), '', null, '1020', charges: chf('2.70')));
$pc3DL = $entryLines((string) $pc3P->getAllocations()[1]->getLedgerEntryRef());
$pc3CL = $entryLines((string) $pc3P->getAllocations()[2]->getLedgerEntryRef());
$pc3DN = array_values(array_filter($pc3DL, fn($r) => $r['account_number'] === $pcAcc['account_discount']));
check('PC3 a discount AND charges on a two-rate invoice: the Skonto still splits per code (a discount line with UN and one with UR, negative base and tax, VAT DEBIT per code, receivable CREDIT 8.00), the charges do not (6940 DEBIT 2.70 | receivable CREDIT 2.70, no tax data); settled; both entries balanced',
    $pcKinds($pc3P) === ['payment:200.00', 'discount:8.00', 'charges:2.70']
    && array_column($pc3DN, 'tax_code') === ['UN', 'UR'] && array_filter($pc3DN, fn($r) => !str_starts_with((string) $r['tax_base'], '-') || !str_starts_with((string) $r['tax_amount'], '-')) === []
    && count(array_filter($pc3DL, fn($r) => $r['account_number'] === '2200' && $r['debit'] !== '0.00')) === 2
    && count(array_filter($pc3DL, fn($r) => $r['account_number'] === $pcAcc['account_receivable'] && $r['credit'] === '8.00')) === 1
    && $sumOf($pc3DL, 'debit')->equals($sumOf($pc3DL, 'credit'))
    && $pcShape($pc3CL) === [['6940', '2.70', '0.00'], [$pcAcc['account_receivable'], '0.00', '2.70']] && $pcTaxed($pc3CL) === []
    && $service($wireDi())->openAmount($readInvoice($pc3->getId()))->isZero(),
    json_encode([$pc3DL, $pc3CL]));

$pc4 = $pcInvoice([['50.00', 'UN']]);   // 50.00 + 4.05 = 54.05
$pc4BasesPosted = $pcBases();
$pc4P = $pcPay($wireDi())->record(new PaymentDraft((int) $pc4->getId(), day('2026-10-22'), chf('52.00'), chf('2.05'), chf('0.00'), '', null, '1020'));
$pc4PayRef   = (string) $pc4P->getAllocations()[0]->getLedgerEntryRef();
$pc4DiscId   = $pcEntryId((string) $pc4P->getAllocations()[1]->getLedgerEntryRef());
$pc4WithDisc = $pcBases();
$pc4U  = $pcPay($wireDi())->update((int) $pc4P->getId(), $pc4P->getVersion(), new PaymentDraft((int) $pc4->getId(), day('2026-10-22'), chf('52.00'), chf('0.00'), chf('0.00'), '', null, '1020', charges: chf('2.05')));
$pc4CL = $entryLines((string) $pc4U->getAllocations()[1]->getLedgerEntryRef());
check('PC4 a payment edited «Skonto» → «Gebühren» (the office booked the commission as a discount): the Skonto entry RETRACTED (its base −1.90 gone from the period), the charges posted anew (6940 DEBIT 2.05 | receivable CREDIT 2.05, no tax data), the payment entry kept; the bases back to what the invoice declared; the edit form shows 2.05 under «Gebühren»',
    $pcKinds($pc4U) === ['payment:52.00', 'charges:2.05'] && $pc4U->getVersion() === $pc4P->getVersion() + 1
    && $pc4WithDisc !== $pc4BasesPosted && $pcBases() === $pc4BasesPosted
    && $db->fetchOne('SELECT COUNT(*) FROM journal_entry WHERE id = ?', [$pc4DiscId]) == 0
    && $pc4U->getAllocations()[0]->getLedgerEntryRef() === $pc4PayRef
    && $pcShape($pc4CL) === [['6940', '2.05', '0.00'], [$pcAcc['account_receivable'], '0.00', '2.05']] && $pcTaxed($pc4CL) === []
    && $service($wireDi())->openAmount($readInvoice($pc4->getId()))->isZero()
    && (new \Z77\Module\Debtor\Ui\PaymentForm('CHF'))->startFrom($pc4U)->value('charges') === '2.05' && (new \Z77\Module\Debtor\Ui\PaymentForm('CHF'))->startFrom($pc4U)->value('discount') === '',
    json_encode([$pc4BasesPosted, $pc4WithDisc, $pcBases(), $pc4CL]));

$pc5 = $pcInvoice([['20.00', 'UN']]);   // 20.00 + 1.62 = 21.62 → 21.60 (rounding −0.02)
$pc5Draft = fn(string $payment, string $charges) => new PaymentDraft((int) $pc5->getId(), day('2026-10-23'), chf($payment), chf('0.00'), chf('0.00'), '', null, $payment === '0.00' ? '' : '1020', charges: chf($charges));
$pc5Count = $pcPayments();
$db->executeStatement("UPDATE mandator SET account_payment_charges = ''");
$pc5NoAccount = caught(fn() => $pcPay($wireDi())->record($pc5Draft('20.00', '1.60')), AccountNotConfiguredException::class);
$db->executeStatement("UPDATE mandator SET account_payment_charges = '9999'");
$pc5Unknown = caught(fn() => $pcPay($wireDi())->record($pc5Draft('20.00', '1.60')), AccountNotConfiguredException::class);
$db->executeStatement('UPDATE mandator SET account_payment_charges = ?', [$pcAcc['account_payment_charges']]);
$pc5Without = $pcPay($wireDi())->record($pc5Draft('20.00', '0.00'));   // no charges: the empty account is never asked
$pc5Over = caught(fn() => $pcPay($wireDi())->record($pc5Draft('0.00', '1.61')), PaymentRefusedException::class);
$pc5Neg  = caught(fn() => $pcPay($wireDi())->record($pc5Draft('0.00', '-1.00')), PaymentRefusedException::class);
$pc5Only = $pcPay($wireDi())->record($pc5Draft('0.00', '1.60'));
check('PC5 refusals in the style of Skonto / Verlust: charges without the account (empty → «kein Konto hinterlegt», unknown 9999 → «gibt es in der Buchhaltung nicht», both naming «Gebühren Zahlungsverkehr») — nothing written; more than open → over-allocation; negative → amount («Gebühren: …»); charges ALONE need no money account (0.00 moved, account \'\')',
    $pc5NoAccount instanceof AccountNotConfiguredException && str_contains($pc5NoAccount->getMessage(), 'Gebühren Zahlungsverkehr') && str_contains($pc5NoAccount->getMessage(), 'kein Konto hinterlegt')
    && $pc5Unknown instanceof AccountNotConfiguredException && str_contains($pc5Unknown->getMessage(), 'Gebühren Zahlungsverkehr') && str_contains($pc5Unknown->getMessage(), '9999')
    && $pcKinds($pc5Without) === ['payment:20.00'] && $pcPayments() === $pc5Count + 2
    && $pc5Over?->reason === PaymentRefusedException::OVER_ALLOCATION && str_contains($pc5Over->getMessage(), 'Gebühren')
    && $pc5Neg?->reason === PaymentRefusedException::AMOUNT && str_starts_with($pc5Neg->getMessage(), 'Gebühren:')
    && $pcKinds($pc5Only) === ['charges:1.60'] && $pc5Only->getAmount()->isZero() && $pc5Only->getAccountNumber() === ''
    && $service($wireDi())->openAmount($readInvoice($pc5->getId()))->isZero(),
    json_encode([$pc5NoAccount?->getMessage(), $pc5Unknown?->getMessage(), $pc5Over?->getMessage(), $pc5Neg?->getMessage()], JSON_UNESCAPED_UNICODE));

$pcForm = (new \Z77\Module\Debtor\Ui\PaymentForm('CHF'))->fromPost(['date' => '2026-10-24', 'payment' => '100.00', 'account' => '1020', 'discount' => '', 'charges' => '2.70', 'loss' => '', 'rest_loss' => '1', 'note' => '']);
$pcFormDraft = $pcForm->toDraft(1, chf('108.10'));
$pcFormBad = (new \Z77\Module\Debtor\Ui\PaymentForm('CHF'))->fromPost(['date' => '2026-10-24', 'payment' => '', 'account' => '', 'discount' => '', 'charges' => '2,70', 'loss' => '', 'note' => '']);
check('PC6 the form: «Gebühren» parsed like Skonto and Verlust (a comma refused on the field), the draft carries it; «Rest als Verlust» takes what is left after payment, Skonto AND Gebühren (108.10 − 100.00 − 2.70 = 5.40)',
    $pcFormDraft?->charges->toDecimal() === '2.70' && $pcFormDraft->loss->toDecimal() === '5.40' && $pcFormDraft->total()->toDecimal() === '108.10'
    && $pcFormBad->toDraft(1, chf('108.10')) === null && str_starts_with($pcFormBad->error('charges'), 'Gebühren:') && in_array('payment-charges', $pcFormBad->invalidIds(), true));

$db->executeStatement('UPDATE mandator SET liable_to_vat = 0');
$pc7 = $pcInvoice([['80.00', 'UN']]);   // issued while NOT liable: no tax code, no tax row
$pc7P  = $pcPay($wireDi())->record(new PaymentDraft((int) $pc7->getId(), day('2026-10-23'), chf('78.40'), chf('0.00'), chf('0.00'), '', null, '1020', charges: chf('1.60')));
$pc7CL = $entryLines((string) $pc7P->getAllocations()[1]->getLedgerEntryRef());
$db->executeStatement('UPDATE mandator SET liable_to_vat = 1');
check('PC7 a mandator NOT liable to VAT: the same shape — 6940 DEBIT 1.60 | receivable CREDIT 1.60, no tax data; the invoice settled',
    !$pc7->carriesVat() && $pcKinds($pc7P) === ['payment:78.40', 'charges:1.60']
    && $pcShape($pc7CL) === [['6940', '1.60', '0.00'], [$pcAcc['account_receivable'], '0.00', '1.60']] && $pcTaxed($pc7CL) === []
    && $service($wireDi())->openAmount($readInvoice($pc7->getId()))->isZero(),
    json_encode($pc7CL));

$pc8 = $pcInvoice([['100.00', 'UN']]);   // 108.10
$useRequest(['id' => $pc8->getId()]);
$host = $fjInvoiceHost();
$host->paymentAction();
$pcFormHtml = $renderMain($host);
$pcPos = fn(string $needle) => strpos($pcFormHtml, $needle);
$useRequest(['id' => $pc8->getId()], ['date' => '2026-10-24', 'payment' => '105.00', 'account' => '1020', 'discount' => '', 'charges' => '3.10', 'loss' => '', 'note' => 'TWINT']);
$host = $fjInvoiceHost();
$host->paymentAction();
$pcPosted = $host->redirectedTo;
$useRequest(['id' => $pc8->getId()]);
$host = $fjInvoiceHost();
$host->editAction();
$pcMask = $renderMain($host);
$pcHelp = file_get_contents($package . '/res/view/templates/Backend/InvoiceController/payment.help.tpl.php');
check('PC8 the screen: «Gebühren CHF» in the same control as Skonto and Verlust, between them; no hint on the screen, the help says Gebühren do not reduce turnover (hint sweep 2026-12-22, D7); POST 105.00 + 3.10 → recorded, back to the mask, which lists «Gebühren 3.10» and «bezahlt»; the help has a field section «Gebühren» (not turnover / VAT, Skonto / Verlust only for reductions and losses)',
    str_contains($pcFormHtml, '<label for="payment-charges">Gebühren CHF</label>') && str_contains($pcFormHtml, 'name="charges" value="" inputmode="decimal" placeholder="0.00"')
    && $pcPos('id="payment-discount"') < $pcPos('id="payment-charges"') && $pcPos('id="payment-charges"') < $pcPos('id="payment-loss"')
    && !str_contains($pcFormHtml, 'Gebühren nicht') && str_contains($pcHelp, 'anteilig pro Steuercode; Gebühren tun das nicht.')
    && $pcPosted === '/backend/finance/invoice/edit?id=' . $pc8->getId() && str_contains($pcMask, 'Gebühren 3.10') && str_contains($pcMask, 'Zahlung 105.00') && str_contains($pcMask, '>bezahlt<')
    && str_contains($pcHelp, '<section data-help-field="charges">') && str_contains($pcHelp, 'weder Umsatz noch MWST') && str_contains($pcHelp, '<strong>Skonto</strong>') && str_contains($pcHelp, '<strong>Verlust</strong>'));
$db->executeStatement('UPDATE mandator SET liable_to_vat = ?', [(int) $pcWasLiable]);


// ── VS. A SETTLED VAT period (VAT return stage S2 slice 3, ADR-042 addendum 2026-11-24 point 3) ──
// Nothing in the product posts a return before slice 5: the section inserts a live `vat_return` row for Q3 2026 (the
// `$settleVat()` of tests/module-financial.php) and removes it again. Debtor reaches financial only through the port:
// `AccountingGateway::periodRefusal()` answers, financial's ONE sentence names the period by its label. Checkpoint VS:
// Müller ($mid) and the packages; every helper below is the section's own, so `--from=VS` runs it alone.
$checkpoint->save('VS', $db, $base, ['mid' => $mid, 'packages' => $packages]);
section_VS:

echo "VS. A settled VAT period: the gateway's answer, no issue into it (invoice, order, correction, dunning fee), the draft band, «Journal verbuchen» names the document, Skonto / Verlust refused\n";
$wireDi();
$vsWasLiable = (bool) $db->fetchOne('SELECT liable_to_vat FROM mandator');
$db->executeStatement('UPDATE mandator SET liable_to_vat = 1');   // SQL: the service refuses «liable» without a UID
$vsSvc     = fn(): InvoicingService => new InvoicingService($wireDi(), 'tester');
$vsAt      = fn(int $id): array => ['id' => $id, 'version' => (int) $db->fetchOne('SELECT version FROM invoice WHERE id = ?', [$id])];
$vsRead    = fn(int $id): Invoice => $wireDi()->getRepository(Invoice::class)->withLines($id);
$vsState   = fn(int $id): string => (string) $db->fetchOne('SELECT state FROM invoice WHERE id = ?', [$id]);
$vsDraft   = fn(string $date, string $price = '100.00', string $code = 'UN') => InvoiceDraft::invoice($mid, day($date), day($date), 'CHF', [LineDraft::lumpSum('Leistung', chf($price), $code, '3400')], paymentTermsCode: 'net-30');
$vsDraftOf = fn(string $date) => $vsSvc()->invoice($vsDraft($date));
$vsPosted  = function (string $date) use ($vsSvc, $vsDraftOf, $vsAt, $vsRead): Invoice {
    $doc = $vsDraftOf($date);
    $vsSvc()->finalize([$vsAt((int) $doc->getId())]);
    return $vsRead((int) $doc->getId());
};
$vsPay     = fn(int $invoiceId, string $date, string $payment, string $discount = '0.00') => new PaymentDraft($invoiceId, day($date), chf($payment), chf($discount), chf('0.00'), '', null, '1020');
$vsCounts  = fn(): array => array_map(fn(string $t) => (int) $db->fetchOne("SELECT COUNT(*) FROM {$t}"), ['invoice', 'journal_entry', 'payment', 'payment_allocation', 'invoice_revision']);
$vsRange   = fn(string $month): string => (string) $db->fetchOne('SELECT last_number FROM number_range WHERE name = ?', ['document.' . $month]);
$vsSettle  = function (string $from, string $to) use ($db): int {
    $db->insert('vat_return', [
        'period_from' => $from, 'period_to' => $to, 'revision' => 1, 'state' => 'posted', 'live' => 1,
        'rhythm' => 'quarter', 'method' => 'effective', 'consideration' => 'agreed', 'country' => 'CH', 'form_edition' => 'harness',
        'mapping_hash' => str_repeat('a', 64), 'mapping_snapshot' => '[]', 'currency' => 'CHF', 'payable' => '0.00', 'posted_tax' => '0.00',
        'rounding_difference' => '0.00', 'posted_by' => 'harness', 'posted_at' => '2026-10-10 10:00:00', 'figures_fingerprint' => str_repeat('b', 64),
        'voucher_path' => 'data/archive/financial/vat-return/harness.pdf', 'voucher_sha256' => str_repeat('c', 64), 'voucher_name' => 'harness.pdf',
    ]);
    return (int) $db->lastInsertId();
};
/** The document mask (InvoiceControllerTrait through a host double) — the section's own, so a checkpoint run has it. */
$vsMask = function (int $id) use ($useRequest, $renderMain): string {
    $useRequest(['id' => (string) $id]);
    $host = new class {
        use \Z77\Module\Debtor\Ui\InvoiceControllerTrait { editAction as public; }
        public array $context = [];
        public object $layoutManager;
        public object $messageService;
        public object $help;
        public function __construct()
        {
            $this->help          = new \Z77\Core\Services\HelpService();
            $this->layoutManager = new class { public array $sections = []; public function removeSection(string $s): void { unset($this->sections[$s]); } public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = $path . '/' . $name; } };
            $this->messageService = new class { public function pushFlashAfterRedirect(string $t, string $m): void {} public function pushFlash(string $t, string $m): void {} };
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
        protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
        private function invoicingService(): InvoicingService { return new InvoicingService($this->em(), 'sachbearbeiter'); }
        private function paymentService(): \Z77\Module\Debtor\Services\PaymentService { return new \Z77\Module\Debtor\Services\PaymentService($this->em(), 'sachbearbeiter'); }
        private function invoiceDunningService(): \Z77\Module\Debtor\Services\DunningService { return new \Z77\Module\Debtor\Services\DunningService($this->em(), 'sachbearbeiter'); }
    };
    $host->editAction();
    return $renderMain($host);
};
$vsS0 = 'Die MWST-Periode 3. Quartal 2026 ist abgerechnet. Eine Buchung mit MWST-Code geht dort nicht mehr';

// Before the return: everything in Q3 still works — the documents and payments the refusals below act on.
if ($wireDi()->getRepository(Invoice::class)->journalVersions() !== []) {
    $postJournal();   // the journal empty, so «Journal verbuchen» below is about the one document of this section
}
$vsDraftQ3   = $vsDraftOf('2026-09-28');                         // a draft dated in Q3 — issued below after the return
$vsIssuedQ3  = $vsDraftOf('2026-09-25');                         // issued now, posted below after the return
$vsSvc()->issue([$vsAt((int) $vsIssuedQ3->getId())]);
$vsIssuedQ4  = $vsDraftOf('2026-10-20');                         // issued in Q4 — corrected below into Q3
$vsSvc()->issue([$vsAt((int) $vsIssuedQ4->getId())]);
$vsPaidQ3    = $vsPosted('2026-09-10');                          // 108.10, paid with Skonto in Q3 — corrected below
$vsOpenQ3    = $vsPosted('2026-09-12');                          // 108.10, paid below
$vsP1        = (new PaymentService($wireDi(), 'kassier'))->record($vsPay((int) $vsPaidQ3->getId(), '2026-09-20', '100.00', '8.10'));
$vsDunned    = $vsPosted('2026-09-01');                          // the dunned invoice of the fee below (UN)
$vsReturn    = $vsSettle('2026-07-01', '2026-09-30');

$vsLedger = new LedgerAccountingGateway($wireDi(), 'tester');
$vsNull   = new NullAccountingGateway($wireDi(), 'tester');
$vsAnswer = $vsLedger->periodRefusal(day('2026-08-15'), true);
check('VS1 the port: AccountingGateway::periodRefusal(date, withTaxLine) — the Ledger gateway answers financial\'s reason `vat-period-settled` (isVat) with its ONE sentence naming the period by its LABEL «3. Quartal 2026»; null without a tax line and in Q4; the Null gateway never refuses; the interface still names no financial class',
    $vsAnswer?->reason === AccountingRefusedException::VAT_PERIOD_SETTLED && $vsAnswer->isVat() && $vsAnswer->sentence === $vsS0
    && $vsLedger->periodRefusal(day('2026-08-15'), false) === null && $vsLedger->periodRefusal(day('2026-10-01'), true) === null
    && $vsNull->periodRefusal(day('2026-08-15'), true) === null
    && !str_contains(file_get_contents($package . '/src/Accounting/AccountingGateway.php'), 'Financial') && !str_contains(file_get_contents($package . '/src/Services/InvoicingService.php'), 'Financial'),
    json_encode([$vsAnswer?->reason, $vsAnswer?->sentence], JSON_UNESCAPED_UNICODE));

$vsName   = $vsRead((int) $vsDraftQ3->getId())->getAddress()->getName();
$vsBefore = [$vsCounts(), $vsRange('2609'), $vsState((int) $vsDraftQ3->getId())];
$vsIssue  = caught(fn() => $vsSvc()->issue([$vsAt((int) $vsDraftQ3->getId())]), InvoiceRefusedException::class);
$vsWarn   = $vsSvc()->dateWarning($vsRead((int) $vsDraftQ3->getId()));
check('VS2 «Fakturieren» of a draft with a tax code dated 28.09.2026 (settled Q3) is refused BEFORE its number — `vat-period-settled`, the sentence names the document, the customer and the period and says where the date goes; nothing numbered, no PDF, still a draft',
    $vsIssue?->reason === InvoiceRefusedException::VAT_PERIOD_SETTLED
    && $vsIssue->getMessage() === 'Rechnung (Entwurf vom 28.09.2026) für ' . $vsName . ': die MWST-Periode 3. Quartal 2026 ist abgerechnet. Eine Buchung mit MWST-Code geht dort nicht mehr. Das Rechnungsdatum in die laufende Periode legen (nichts fakturiert).'
    && [$vsCounts(), $vsRange('2609'), $vsState((int) $vsDraftQ3->getId())] === $vsBefore,
    $vsIssue?->getMessage());
$vsMaskHtml = $vsMask((int) $vsDraftQ3->getId());
check('VS3 the draft warns before: InvoicingService::dateWarning() is the sentence + the way out; the mask shows it as a band (`data-invoice-vat-settled`); an issued document in Q3 warns too, a draft in Q4 and a posted document do not',
    $vsWarn === $vsS0 . '. Das Rechnungsdatum in die laufende Periode legen.'
    && str_contains($vsMaskHtml, '<div class="be-modal__alert" data-invoice-vat-settled>' . htmlspecialchars((string) $vsWarn) . '</div>')
    && $vsSvc()->dateWarning($vsRead((int) $vsIssuedQ3->getId())) === $vsWarn
    && $vsSvc()->dateWarning($vsRead((int) $vsIssuedQ4->getId())) === null && $vsSvc()->dateWarning($vsRead((int) $vsPaidQ3->getId())) === null,
    json_encode([$vsWarn], JSON_UNESCAPED_UNICODE));

$db->executeStatement('UPDATE mandator SET liable_to_vat = 0');
$vsPlain = $vsSvc()->invoice(InvoiceDraft::invoice($mid, day('2026-09-29'), day('2026-09-29'), 'CHF', [LineDraft::lumpSum('Leistung ohne MWST', chf('50.00'), '', '3400')], paymentTermsCode: 'net-30'));
$vsPlainIssued = $vsSvc()->issue([$vsAt((int) $vsPlain->getId())]);
$db->executeStatement('UPDATE mandator SET liable_to_vat = 1');
check('VS4 a document WITHOUT a tax code (mandator not liable) is issued into the settled Q3 — the freeze holds tax lines only',
    !$vsPlainIssued[0]->carriesVat() && $vsState((int) $vsPlain->getId()) === 'issued' && $vsSvc()->dateWarning($vsRead((int) $vsPlain->getId())) === null);
$vsSvc()->delete((int) $vsPlain->getId(), null, 'VS4 — aus dem Journal');   // out of the journal again: VS6 posts one document

$vsBefore = $vsCounts();
$vsOrder  = caught(fn() => $vsSvc()->invoiceAndIssue([$vsDraft('2026-09-20')]), InvoiceRefusedException::class);
check('VS5 invoiceAndIssue() (an order\'s «Fakturieren») refuses the same way — nothing written',
    $vsOrder?->reason === InvoiceRefusedException::VAT_PERIOD_SETTLED && $vsCounts() === $vsBefore
    && $vsOrder->getMessage() === 'Rechnung für ' . $vsName . ': die MWST-Periode 3. Quartal 2026 ist abgerechnet. Eine Buchung mit MWST-Code geht dort nicht mehr. Das Rechnungsdatum in die laufende Periode legen (nichts fakturiert).',
    $vsOrder?->getMessage());

$vsQ4     = $vsRead((int) $vsIssuedQ4->getId());
$vsBefore = [$vsCounts(), $vsQ4->getVersion()];
$vsRevise = caught(fn() => $vsSvc()->revise((int) $vsQ4->getId(), $vsQ4->getVersion(), $vsDraft('2026-09-25')), InvoiceRefusedException::class);
$vsAfter  = [$vsCounts(), $vsRead((int) $vsQ4->getId())->getVersion()];
$vsKeep   = $vsSvc()->revise((int) $vsQ4->getId(), $vsQ4->getVersion(), $vsDraft('2026-10-21'));
check('VS6 a correction of an issued document that MOVES its date into the settled Q3 is refused (nothing saved); a new date in Q4 saves (a revision, same number)',
    $vsRevise?->reason === InvoiceRefusedException::VAT_PERIOD_SETTLED
    && $vsRevise->getMessage() === 'Rechnung ' . $vsQ4->getNumber() . ' für ' . $vsName . ': die MWST-Periode 3. Quartal 2026 ist abgerechnet. Eine Buchung mit MWST-Code geht dort nicht mehr. Das Rechnungsdatum in die laufende Periode legen (nichts gespeichert).'
    && $vsAfter === $vsBefore && $vsKeep->getNumber() === $vsQ4->getNumber() && $vsKeep->getInvoiceDate()->format('Y-m-d') === '2026-10-21',
    $vsRevise?->getMessage());
$vsSvc()->delete((int) $vsIssuedQ4->getId(), null, 'VS6 — aus dem Journal');

$vsBefore  = [$vsCounts(), (int) $db->fetchOne('SELECT COUNT(*) FROM invoice_journal_posting')];
$vsQ3      = $vsRead((int) $vsIssuedQ3->getId());
$vsJournal = caught(fn() => (new \Z77\Module\Debtor\Services\JournalPostingService($wireDi(), 'tester'))->post($wireDi()->getRepository(Invoice::class)->journalVersions()), \Z77\Module\Debtor\Services\JournalRefusedException::class);
check('VS7 «Journal verbuchen» with an issued document dated in the settled Q3: refused `ledger`, the message NAMES the document and its customer, financial\'s sentence, the way out — the bookkeeping\'s refusal behind it (`vat-period-settled`); nothing posted, the document still issued',
    $vsJournal?->reason === \Z77\Module\Debtor\Services\JournalRefusedException::LEDGER
    && $vsJournal->getMessage() === 'Rechnung ' . $vsQ3->getNumber() . ' für ' . $vsName . ': die MWST-Periode 3. Quartal 2026 ist abgerechnet. Eine Buchung mit MWST-Code geht dort nicht mehr. Das Rechnungsdatum im Dokument in die laufende Periode legen. Nichts wurde verbucht.'
    && $vsJournal->getPrevious() instanceof AccountingRefusedException && $vsJournal->getPrevious()->reason === AccountingRefusedException::VAT_PERIOD_SETTLED
    && [$vsCounts(), (int) $db->fetchOne('SELECT COUNT(*) FROM invoice_journal_posting')] === $vsBefore && $vsState((int) $vsQ3->getId()) === 'issued',
    $vsJournal?->getMessage());
$vsSvc()->delete((int) $vsIssuedQ3->getId(), null, 'VS7 — aus dem Journal');

$vsFeeAccount = (string) $db->fetchOne('SELECT account_dunning_fee FROM mandator');
$vsFee        = $vsSvc()->invoice(InvoiceDraft::fee($mid, day('2026-09-29'), 'CHF', chf('20.00'), 'Mahngebühr', $vsFeeAccount, null, 'dunning', 'vs:1', (int) $vsDunned->getId()));
$vsBefore     = $vsCounts();
$vsFeeRefusal = caught(fn() => $vsSvc()->finalize([$vsAt((int) $vsFee->getId())]), InvoiceRefusedException::class);
check('VS8 the dunning fee (finalize(), the dunning run\'s one path): a fee with VAT dated in the settled Q3 is refused before its number — «Das Mahndatum in die laufende Periode legen — nichts gemahnt»; nothing posted',
    $vsRead((int) $vsFee->getId())->carriesVat() && $vsFeeRefusal?->reason === InvoiceRefusedException::VAT_PERIOD_SETTLED
    && $vsFeeRefusal->getMessage() === 'Gebühr (Entwurf vom 29.09.2026) für ' . $vsName . ': die MWST-Periode 3. Quartal 2026 ist abgerechnet. Eine Buchung mit MWST-Code geht dort nicht mehr. Das Mahndatum in die laufende Periode legen (nichts gemahnt).'
    && $vsCounts() === $vsBefore && $vsState((int) $vsFee->getId()) === 'invoicing',
    $vsFeeRefusal?->getMessage());

$vsBefore  = $vsCounts();
$vsRecord  = caught(fn() => (new PaymentService($wireDi(), 'kassier'))->record($vsPay((int) $vsOpenQ3->getId(), '2026-09-29', '100.00', '8.10')), AccountingRefusedException::class);
$vsAfterRecord = $vsCounts();
$vsMoney   = (new PaymentService($wireDi(), 'kassier'))->record($vsPay((int) $vsOpenQ3->getId(), '2026-09-29', '100.00'));
$vsP1Version = fn(): int => (int) $db->fetchOne('SELECT version FROM payment WHERE id = ?', [$vsP1->getId()]);
$vsUpdate  = caught(fn() => (new PaymentService($wireDi(), 'kassier'))->update((int) $vsP1->getId(), $vsP1Version(), $vsPay((int) $vsPaidQ3->getId(), '2026-09-20', '101.00', '7.10')), AccountingRefusedException::class);
$vsDelete  = caught(fn() => (new PaymentService($wireDi(), 'kassier'))->delete((int) $vsP1->getId(), $vsP1Version()), AccountingRefusedException::class);
$vsP1Rows  = $db->fetchAllAssociative('SELECT kind, amount FROM payment_allocation WHERE payment_id = ? ORDER BY id', [$vsP1->getId()]);
check('VS9 payments in the settled Q3 (U14 «reverse and re-post» NOT built — refused with a sentence): a NEW payment with Skonto is refused (financial\'s sentence + «separat … in der laufenden Periode erfassen»), nothing written; the same payment WITHOUT Skonto posts (no tax line); changing the Skonto of a payment in Q3 and deleting it are refused with their own way out — the payment unchanged',
    $vsRecord?->reason === AccountingRefusedException::VAT_PERIOD_SETTLED && $vsRecord->getMessage() === $vsS0 . '. Skonto oder Verlust separat mit einem Datum in der laufenden Periode erfassen.'
    && $vsAfterRecord === $vsBefore && count($vsMoney->getAllocations()) === 1
    && $vsUpdate?->reason === AccountingRefusedException::VAT_PERIOD_SETTLED && $vsUpdate->getMessage() === $vsS0 . '. Skonto oder Verlust mit einem Datum in dieser Periode werden nicht mehr geändert.'
    && $vsDelete?->reason === AccountingRefusedException::VAT_PERIOD_SETTLED && $vsDelete->getMessage() === $vsS0 . '. Die Zahlung trägt Skonto oder Verlust in dieser Periode und wird nicht gelöscht.'
    && $vsP1Rows === [['kind' => 'payment', 'amount' => '100.00'], ['kind' => 'discount', 'amount' => '8.10']],
    json_encode([$vsRecord?->getMessage(), $vsUpdate?->getMessage(), $vsDelete?->getMessage(), $vsP1Rows], JSON_UNESCAPED_UNICODE));

$db->executeStatement('DELETE FROM vat_return WHERE id = ?', [$vsReturn]);
$vsIssuedAfter = $vsSvc()->issue([$vsAt((int) $vsDraftQ3->getId())]);
check('VS10 the return gone (lifted): the same draft is issued into Q3 again — the refusal is read from the returns, nothing is stored on the documents',
    $vsIssuedAfter[0]->isIssued() && $vsSvc()->dateWarning($vsRead((int) $vsDraftQ3->getId())) === null);

// «Abrechnung ab» (VAT return stage S2 slice 4a): the liable mandator names 1.9.2026 (August: section U leaves document.2611 at 9999) — before it a document or an
// allocation with a tax code is refused `before-vat-start`, through the same port and the same paths; the way out
// differs («auf diesen Tag oder später»). A posted invoice and a draft are made while no day is set.
$vsOpenAug  = $vsPosted('2026-08-05');
$vsDraftAug = $vsDraftOf('2026-08-20');
$vsWasFrom  = $db->fetchOne('SELECT vat_settlement_from FROM mandator');
$db->executeStatement("UPDATE mandator SET vat_settlement_from = '2026-09-01'");
$vsS1        = 'Vor dem 01.09.2026 wird in z77 keine MWST abgerechnet. Eine Buchung mit MWST-Code geht dort nicht';
$vsStart     = (new LedgerAccountingGateway($wireDi(), 'tester'))->periodRefusal(day('2026-08-20'), true);
$vsBefore    = [$vsCounts(), $vsRange('2608'), $vsState((int) $vsDraftAug->getId())];
$vsStartIssue = caught(fn() => $vsSvc()->issue([$vsAt((int) $vsDraftAug->getId())]), InvoiceRefusedException::class);
$vsStartWarn  = $vsSvc()->dateWarning($vsRead((int) $vsDraftAug->getId()));
$vsStartPay   = caught(fn() => (new PaymentService($wireDi(), 'kassier'))->record($vsPay((int) $vsOpenAug->getId(), '2026-08-25', '100.00', '8.10')), AccountingRefusedException::class);
$vsAfterStart = [$vsCounts(), $vsRange('2608'), $vsState((int) $vsDraftAug->getId())];
$db->executeStatement('UPDATE mandator SET vat_settlement_from = ?', [$vsWasFrom]);
check('VS11 before «Abrechnung ab» (1.9.2026): the port answers `before-vat-start` (isVat) with financial\'s sentence naming the day; «Fakturieren» of a draft with a tax code dated 20.8. is refused before its number (`before-vat-start`, «Das Rechnungsdatum auf diesen Tag oder später legen (nichts fakturiert).»); the draft band says the same; a payment with Skonto dated 25.8. is refused with «Skonto oder Verlust mit einem Datum ab diesem Tag erfassen.»; nothing written; the day cleared again, no warning',
    $vsStart?->reason === AccountingRefusedException::BEFORE_VAT_START && $vsStart->isVat() && $vsStart->sentence === $vsS1
    && $vsStartIssue?->reason === InvoiceRefusedException::BEFORE_VAT_START
    && $vsStartIssue->getMessage() === 'Rechnung (Entwurf vom 20.08.2026) für ' . $vsName . ': vor dem 01.09.2026 wird in z77 keine MWST abgerechnet. Eine Buchung mit MWST-Code geht dort nicht. Das Rechnungsdatum auf diesen Tag oder später legen (nichts fakturiert).'
    && $vsStartWarn === $vsS1 . '. Das Rechnungsdatum auf diesen Tag oder später legen.'
    && $vsStartPay?->reason === AccountingRefusedException::BEFORE_VAT_START && $vsStartPay->getMessage() === $vsS1 . '. Skonto oder Verlust mit einem Datum ab diesem Tag erfassen.'
    && $vsAfterStart === $vsBefore && $vsSvc()->dateWarning($vsRead((int) $vsDraftAug->getId())) === null,
    json_encode([$vsStart?->reason, $vsStart?->sentence, $vsStartIssue?->getMessage(), $vsStartWarn, $vsStartPay?->getMessage(), $vsBefore, $vsAfterStart], JSON_UNESCAPED_UNICODE));
$db->executeStatement('UPDATE mandator SET liable_to_vat = ?', [(int) $vsWasLiable]);

// ── PK. the VAT accounts not offered for a payment, no input / reverse-charge code on a document (VAT return stage S4, package W1-F) ──
// ADR-042 addendum 2 of 2026-11-25, point 7; board S4-4, part 3 («Debitoren · Zahlung zuordnen — ohne MWST-Konten»). Debtor asks
// through its port (`AccountingGateway::lockedVatAccounts()`) — no new class names module-financial (I16). Runs after VS, also
// from the VS checkpoint: its documents ($vsOpenAug posted, $vsDraftAug a draft) are this block's. «Abrechnung ab» by SQL, cleared at the end.
echo "PK. The payment window without the VAT accounts (through the port), the document's code select with output codes only\n";
$pkWasFrom = $db->fetchOne('SELECT vat_settlement_from FROM mandator');
$db->executeStatement("UPDATE mandator SET liable_to_vat = 1, vat_settlement_from = '2026-09-01'");
$pkHost = function () {
    return new class {
        use \Z77\Module\Debtor\Ui\InvoiceControllerTrait { paymentAction as public; editAction as public; }
        public array $context = [];
        public object $layoutManager;
        public object $messageService;
        public object $help;
        public function __construct()
        {
            $this->help          = new \Z77\Core\Services\HelpService();
            $this->layoutManager = new class { public array $sections = []; public function removeSection(string $s): void { unset($this->sections[$s]); } public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = $path . '/' . $name; } };
            $this->messageService = new class { public function pushFlashAfterRedirect(string $t, string $m): void {} public function pushFlash(string $t, string $m): void {} };
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
        protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
        private function invoicingService(): InvoicingService { return new InvoicingService($this->em(), 'sachbearbeiter'); }
        private function paymentService(): \Z77\Module\Debtor\Services\PaymentService { return new \Z77\Module\Debtor\Services\PaymentService($this->em(), 'sachbearbeiter'); }
        private function invoiceDunningService(): \Z77\Module\Debtor\Services\DunningService { return new \Z77\Module\Debtor\Services\DunningService($this->em(), 'sachbearbeiter'); }
    };
};
$pkLocked  = (new LedgerAccountingGateway($wireDi(), 'tester'))->lockedVatAccounts(day('2026-10-01'));
$pkEarly   = (new LedgerAccountingGateway($wireDi(), 'tester'))->lockedVatAccounts(day('2026-08-31'));
sort($pkLocked);
check('PK1 the port: `AccountingGateway::lockedVatAccounts(date)` — the Ledger gateway answers the mandator\'s VAT accounts (1170, 1171, 2200) from «Abrechnung ab» on, nothing before it; the Null gateway nothing; the interface still names no financial class',
    $pkLocked === ['1170', '1171', '2200'] && $pkEarly === [] && (new NullAccountingGateway($wireDi(), 'tester'))->lockedVatAccounts(day('2026-10-01')) === []
    && !str_contains((string) file_get_contents($package . '/src/Accounting/AccountingGateway.php'), 'Financial')
    && str_contains((string) file_get_contents($package . '/src/Accounting/AccountingGateway.php'), 'public function lockedVatAccounts(\DateTimeImmutable $date): array;'),
    json_encode([$pkLocked, $pkEarly]));

$pkPayAccounts = function () use ($useRequest, $pkHost, $vsOpenAug): array {
    $useRequest(['id' => (string) $vsOpenAug->getId()]);
    $host = $pkHost();
    $host->paymentAction();
    return array_column($host->context['accounts'] ?? [], 'number');
};
$pkAfter = $pkPayAccounts();                                       // the form's date is today — after 1.9.2026
$db->executeStatement('UPDATE mandator SET vat_settlement_from = NULL');
$pkBefore = $pkPayAccounts();
$db->executeStatement("UPDATE mandator SET vat_settlement_from = '2026-09-01'");
$useRequest(['id' => (string) $vsDraftAug->getId()]);
$pkEdit  = $pkHost();
$pkEdit->editAction();
$pkCodes = array_map(static fn($c) => $c->getCode(), $pkEdit->context['taxCodes'] ?? []);
check('PK2 «Zahlung erfassen»: the account datalist leaves out 1170 / 1171 / 2200 on a payment date from «Abrechnung ab» on (2201 and the bank stay) and offers them while no day is set; the document\'s code select offers the OUTPUT codes only — UN, UR, US, UE, UA — never an input code (VM, VI), a reverse-charge code (BM …) or a correction code (VE, VK, VN)',
    array_intersect(['1170', '1171', '2200'], $pkAfter) === [] && in_array('2201', $pkAfter, true) && in_array('1020', $pkAfter, true)
    && array_values(array_intersect(['1170', '1171', '2200'], $pkBefore)) === ['1170', '1171', '2200']
    && array_diff(['UN', 'UR', 'US', 'UE', 'UA'], $pkCodes) === [] && array_intersect($pkCodes, ['VM', 'VI', 'BM', 'BI', 'BM2', 'BI2', 'VE', 'VK', 'VN']) === [],
    json_encode([$pkAfter, $pkBefore, $pkCodes]));
$db->executeStatement('UPDATE mandator SET liable_to_vat = ?, vat_settlement_from = ?', [(int) $vsWasLiable, $pkWasFrom]);


// ── CN. customer numbers from a legacy stock (owner 2026-12-04) ──
// The one sanctioned import path: `NumberRangeRepository::raiseTo()` and `DebtorProfileService::adopt()` /
// `raiseCustomerNumbers()`. Checkpoint CN: it reads only the schema, the seeded payment terms and contacts it
// creates itself; every helper below is the section's own, so `--from=CN` runs it alone.
$checkpoint->save('CN', $db, $base, ['packages' => $packages]);
section_CN:

echo "CN. Customer numbers from a legacy stock: raiseTo() never lowers, adopt() assigns the legacy number and raises the range, refusals, idempotence, raiseCustomerNumbers()\n";
$cnRange    = fn(string $name): ?int => ($v = $db->fetchOne('SELECT last_number FROM number_range WHERE name = ?', [$name])) === false ? null : (int) $v;
$cnRanges   = fn(UnifiedEntityManager $em): \Z77\Persistence\Doctrine\Repositories\NumberRangeRepository => $em->getRepository(\Z77\Persistence\Doctrine\Entities\NumberRange::class);
$cnInTx     = function (callable $fn) use ($wireDi, $cnRanges): mixed {
    $em = $wireDi();
    return $em->getTransaction(DebtorProfile::class)->run(fn() => $fn($cnRanges($em)));
};
$cnContact  = function (string $last) use ($wireDi): Contact {
    $contact = new Contact(['kind' => 'person', 'first_name' => 'Alt', 'last_name' => $last, 'language' => 'de']);
    (new ContactService($wireDi()))->save($contact);
    return $contact;
};
$cnSvc      = fn() => new DebtorProfileService($wireDi());
/** adopt() / open() on ONE fresh wiring — the contact re-read by the manager the service writes with. */
$cnAdopt    = function (Contact $c, int $number, string $terms = 'net-30', string $mode = 'net') use ($wireDi): DebtorProfile {
    $em = $wireDi();
    return (new DebtorProfileService($em))->adopt($em->getRepository(Contact::class)->find($c->getId()), $number, $terms, $mode);
};
$cnOpen     = function (Contact $c) use ($wireDi): DebtorProfile {
    $em = $wireDi();
    return (new DebtorProfileService($em))->open($em->getRepository(Contact::class)->find($c->getId()), 'net-30');
};
$cnProfiles = fn() => $count('debtor_profile');
$cnNumberOf = fn(Contact $c): ?int => ($v = $db->fetchOne('SELECT customer_number FROM debtor_profile WHERE contact_id = ?', [$c->getId()])) === false ? null : (int) $v;
$cnRefusal  = fn(callable $fn): ?string => caught($fn, \Z77\Module\Debtor\Services\CustomerNumberRefusedException::class)?->reason;

// raiseTo() on a range of its own
$cnOutside = caught(fn() => $cnRanges($wireDi())->raiseTo('harness-cn', 10), \LogicException::class);
$cnNoRow   = $cnRange('harness-cn');
$cnCreated = $cnInTx(fn($r) => $r->raiseTo('harness-cn', 500));
$cnLower   = $cnInTx(fn($r) => $r->raiseTo('harness-cn', 300));
$cnSame    = $cnInTx(fn($r) => $r->raiseTo('harness-cn', 500));
$cnNeg     = caught(fn() => $cnInTx(fn($r) => $r->raiseTo('harness-cn', -1)), \InvalidArgumentException::class);
$cnNext    = $cnInTx(fn($r) => $r->next('harness-cn'));
check('CN1 raiseTo(): refused outside a transaction (nothing written); a MISSING range is created and raised (returns 500); a lower value never lowers it (returns 500, row 500); the same value again changes nothing; a negative one is refused; the next draw is 501',
    $cnOutside !== null && str_contains($cnOutside->getMessage(), 'open transaction') && $cnNoRow === null
    && $cnCreated === 500 && $cnLower === 500 && $cnSame === 500 && $cnNeg !== null && $cnNext === 501 && $cnRange('harness-cn') === 501,
    [$cnCreated, $cnLower, $cnSame, $cnNext, $cnRange('harness-cn')]);
$cnRolled = caught(fn() => $cnInTx(function ($r) { $r->raiseTo('harness-cn', 9000); throw new \RuntimeException('abort'); }), \RuntimeException::class);
check('CN2 a raise inside a unit of work that rolls back leaves the range where it was (501)', $cnRolled !== null && $cnRange('harness-cn') === 501);

// adopt()
$cnStart = (int) $cnRange(DebtorProfile::CUSTOMER_NUMBER_RANGE);
$cnHi    = $cnStart + 500;   // above everything drawn so far (and far below the raw 999001 of F10)
$cnA = $cnContact('Ahorn');
$cnB = $cnContact('Birke');
$cnC = $cnContact('Ceder');
$cnD = $cnContact('Douglasie');
$cnE = $cnContact('Esche');
$cnBeforeA = $cnProfiles();
$cnPa = $cnAdopt($cnA, $cnHi, 'net-30', 'gross');
check('CN3 adopt() makes the contact a debtor WITH its legacy number: the profile carries it (stored), terms and price mode as given, the range `customer` raised to exactly that number',
    $cnPa->getId() !== null && $cnPa->getCustomerNumber() === $cnHi && $cnNumberOf($cnA) === $cnHi && $cnProfiles() === $cnBeforeA + 1
    && $cnPa->getPaymentTermsCode() === 'net-30' && $cnPa->getPriceMode() === 'gross' && $cnRange(DebtorProfile::CUSTOMER_NUMBER_RANGE) === $cnHi,
    [$cnStart, $cnHi, $cnPa->getCustomerNumber(), $cnRange(DebtorProfile::CUSTOMER_NUMBER_RANGE)]);
$cnPb = $cnOpen($cnB);
check('CN4 … so the next open() draws legacy + 1 — never the imported number', $cnPb->getCustomerNumber() === $cnHi + 1 && $cnNumberOf($cnB) === $cnHi + 1);
$cnPc = $cnAdopt($cnC, 500, 'net-30');
check('CN5 a legacy number BELOW the counter (a free number — the range starts at 1000) is assigned, and the range is NOT lowered',
    $cnPc->getCustomerNumber() === 500 && $cnNumberOf($cnC) === 500 && $cnRange(DebtorProfile::CUSTOMER_NUMBER_RANGE) === $cnHi + 1);

$cnBeforeD = [$cnProfiles(), $cnRange(DebtorProfile::CUSTOMER_NUMBER_RANGE)];
$cnTaken   = caught(fn() => $cnAdopt($cnD, $cnHi, 'net-30'), \Z77\Module\Debtor\Services\CustomerNumberRefusedException::class);
check('CN6 a number another contact holds is refused `taken`, in German, naming the number and the holder — nothing written, the range untouched',
    $cnTaken?->reason === 'taken' && str_contains($cnTaken->getMessage(), (string) $cnHi) && str_contains($cnTaken->getMessage(), 'Ahorn')
    && $cnNumberOf($cnD) === null && [$cnProfiles(), $cnRange(DebtorProfile::CUSTOMER_NUMBER_RANGE)] === $cnBeforeD,
    $cnTaken?->getMessage());
check('CN7 numbers outside 1 … 999999 (the six digits of the QR reference, QrReferenceLayout::CUSTOMER_DIGITS) are refused `out-of-range` — 0, -5 and 1000000; nothing written',
    $cnRefusal(fn() => $cnAdopt($cnD, 0, 'net-30')) === 'out-of-range'
    && $cnRefusal(fn() => $cnAdopt($cnD, -5, 'net-30')) === 'out-of-range'
    && $cnRefusal(fn() => $cnAdopt($cnD, 10 ** QrReferenceLayout::CUSTOMER_DIGITS, 'net-30')) === 'out-of-range'
    && $cnNumberOf($cnD) === null && [$cnProfiles(), $cnRange(DebtorProfile::CUSTOMER_NUMBER_RANGE)] === $cnBeforeD);
$cnBadTerms = caught(fn() => $cnAdopt($cnD, $cnHi + 50, 'no-such-terms'), InvalidDebtorProfileException::class);
check('CN8 the validator runs BEFORE the unit of work: unknown terms are refused as a field error, and the range was not raised',
    $cnBadTerms !== null && $cnBadTerms->validator->hasFieldError('payment_terms_code')
    && $cnNumberOf($cnD) === null && [$cnProfiles(), $cnRange(DebtorProfile::CUSTOMER_NUMBER_RANGE)] === $cnBeforeD);

$cnAgain = $cnAdopt($cnA, $cnHi, 'disc-2-10', 'net');
check('CN9 idempotent: the same contact with the same number again returns the EXISTING profile and writes nothing (terms and price mode stay as stored)',
    $cnAgain->getId() === $cnPa->getId() && $cnAgain->getCustomerNumber() === $cnHi && $cnAgain->getPaymentTermsCode() === 'net-30' && $cnAgain->getPriceMode() === 'gross'
    && [$cnProfiles(), $cnRange(DebtorProfile::CUSTOMER_NUMBER_RANGE)] === $cnBeforeD
    && $db->fetchOne('SELECT payment_terms_code FROM debtor_profile WHERE contact_id = ?', [$cnA->getId()]) === 'net-30');
$cnOther  = caught(fn() => $cnAdopt($cnA, $cnHi + 7, 'net-30'), \Z77\Module\Debtor\Services\CustomerNumberRefusedException::class);
check('CN10 an existing debtor with a DIFFERENT number is refused `other-number` (its number stays; also for a debtor opened through open()) — nothing written',
    $cnOther?->reason === 'other-number' && str_contains($cnOther->getMessage(), (string) $cnHi)
    && $cnRefusal(fn() => $cnAdopt($cnB, $cnHi + 8, 'net-30')) === 'other-number'
    && $cnNumberOf($cnA) === $cnHi && $cnNumberOf($cnB) === $cnHi + 1 && [$cnProfiles(), $cnRange(DebtorProfile::CUSTOMER_NUMBER_RANGE)] === $cnBeforeD,
    $cnOther?->getMessage());

// raiseCustomerNumbers() — the legacy counter at the end of an import
$cnCounter = $cnHi + 100;
$cnRaised  = $cnSvc()->raiseCustomerNumbers($cnCounter);
$cnKept    = $cnSvc()->raiseCustomerNumbers($cnHi);
$cnZero    = $cnRefusal(fn() => $cnSvc()->raiseCustomerNumbers(0));
$cnTooBig  = $cnRefusal(fn() => $cnSvc()->raiseCustomerNumbers(10 ** QrReferenceLayout::CUSTOMER_DIGITS));
$cnPe      = $cnOpen($cnE);
check('CN11 raiseCustomerNumbers(): raises `customer` to the legacy counter (returns it), a lower counter never lowers it (returns the counter), 0 and 1000000 are refused `out-of-range`; the next open() draws counter + 1',
    $cnRaised === $cnCounter && $cnKept === $cnCounter && $cnZero === 'out-of-range' && $cnTooBig === 'out-of-range'
    && $cnPe->getCustomerNumber() === $cnCounter + 1 && $cnRange(DebtorProfile::CUSTOMER_NUMBER_RANGE) === $cnCounter + 1,
    [$cnRaised, $cnKept, $cnZero, $cnTooBig, $cnPe->getCustomerNumber()]);


// ── DS. Mahnungen — «Gemahnt» and «Erledigt» on real runs (owner 2026-12-09, F3 / F5 / F6 / F11) ──
// The LAST block: every document of it lies in Q4 2026 (VS settled Q3), its runs come after the latest
// run so far (a run is never backdated). The due date is set by SQL to the invoice day so that the
// three levels fit before today. Self-contained — it runs from the checkpoint CN as well.
echo "DS. Mahnungen: the fee still open (F5), the last level (F11), paid / credited / written off (F6), «Per E-Mail senden …» for ticked notices (F3)\n";
$dsMid    = (int) $db->fetchOne('SELECT i.contact_id FROM dunning_notice n JOIN invoice i ON i.id = n.invoice_id ORDER BY n.id LIMIT 1');
$dsDun    = fn() => new DunningService($wireDi(), 'mahner');
$dsOpen   = fn(int $id): string => $service($wireDi())->openAmount($readInvoice($id))->toDecimal();
$dsPay    = fn(int $id, string $date, string $payment, string $loss = '0.00') => (new PaymentService($wireDi(), 'kassier'))->record(new PaymentDraft($id, day($date), chf($payment), chf('0.00'), chf($loss), '', null, '1020'));
$dsInv    = function () use ($dsMid, $service, $wireDi, $at, $db): int {
    $doc = $service($wireDi())->invoice(InvoiceDraft::invoice($dsMid, day('2026-10-01'), day('2026-10-01'), 'CHF', [LineDraft::service('Stunden', '1.000', 'h', chf('100.00'), 'UN', '3400')], paymentTermsCode: 'net-30', paymentTargetCode: 'qr'));
    $service($wireDi())->finalize([$at((int) $doc->getId())]);
    $db->executeStatement("UPDATE invoice SET due_date = '2026-07-01' WHERE id = ?", [$doc->getId()]);
    return (int) $doc->getId();
};
$dsLatest = (int) $db->fetchOne('SELECT MAX(id) FROM dunning_notice');   // every notice up to here: not part of this block
[$dsG, $dsH, $dsK] = [$dsInv(), $dsInv(), $dsInv()];
$dsNotice = fn(int $invoiceId): int => (int) $db->fetchOne('SELECT MAX(id) FROM dunning_notice WHERE invoice_id = ?', [$invoiceId]);
// The ladder as the harness left it — section E adds a fourth level, G switches «2. Mahnung» off: G is
// dunned through EVERY active level (F11), H through the second (its fee, F5), K gets the first only.
$dsLadder = array_values(array_filter($wireDi()->getRepository(DunningLevel::class)->allInOrder(), fn(DunningLevel $l) => $l->isActive()));
usort($dsLadder, fn(DunningLevel $a, DunningLevel $b) => $a->getLevel() <=> $b->getLevel());
$dsFirst = max('2026-10-01', substr((string) $db->fetchOne('SELECT MAX(run_date) FROM dunning_run'), 0, 10));   // Q4 (VS settled Q3), never backdated
$dsDays  = [];
foreach ($dsLadder as $i => $dsLevel) {
    $dsD = max($dsFirst, (new \DateTimeImmutable('2026-07-01'))->modify('+' . $dsLevel->getDaysAfterDue() . ' days')->format('Y-m-d'));
    if ($i > 0) {
        $dsD = max($dsD, (new \DateTimeImmutable($dsDays[$i - 1]))->modify('+' . $dsLevel->getDaysAfterPrevious() . ' days')->format('Y-m-d'));
    }
    // November is full: section U fills document.2611 (U3) — a fee or the credit note dated there could draw no number.
    if (str_starts_with($dsD, '2026-11')) {
        $dsD = '2026-12-01';
    }
    $dsDays[] = $dsD;
}
$dsLast   = (string) end($dsDays);
$dsSecond = $dsLadder[1] ?? null;
$dsTop    = $dsLadder[count($dsLadder) - 1] ?? null;
$dsFeeSum = fn(array $levels): string => array_reduce($levels, fn(\Z77\Shared\Money\Money $sum, DunningLevel $l) => $sum->add($l->fee('CHF')), chf('0.00'))->toDecimal();
$dsGFees  = $dsFeeSum(array_slice($dsLadder, 1));
$dsRunError = null;
try {
    foreach ($dsDays as $i => $dsD) {
        $dsDun()->run(day($dsD), $i === 0 ? [$dsG, $dsH, $dsK] : ($i === 1 ? [$dsG, $dsH] : [$dsG]));
    }
} catch (\Throwable $e) {
    $dsRunError = get_class($e) . ': ' . $e->getMessage();
}
check('DS0 the fixtures: at least two active levels, the second with a fee, one run per level for G (H to the second, K the first), the last on or before today — no run refused',
    count($dsLadder) >= 2 && $dsSecond?->getFee() > 0 && $dsLast <= (new \DateTimeImmutable('today'))->format('Y-m-d') && $dsRunError === null
    && $dsNotice($dsG) > $dsLatest && (int) $db->fetchOne('SELECT COUNT(*) FROM dunning_notice WHERE invoice_id = ?', [$dsG]) === count($dsLadder),
    json_encode([array_map(fn(DunningLevel $l) => [$l->getCode(), $l->getDaysAfterDue(), $l->getDaysAfterPrevious(), $l->getFee()], $dsLadder), $dsDays, $dsRunError], JSON_UNESCAPED_UNICODE));
$dsFees   = fn(int $invoiceId): array => array_map('intval', $db->fetchFirstColumn('SELECT fee_invoice_id FROM dunning_notice WHERE invoice_id = ? AND fee_invoice_id IS NOT NULL ORDER BY id', [$invoiceId]));
$dsPay($dsH, $dsLast, $dsOpen($dsH));               // H: the invoice paid, the fee of its second level still open
$db->executeStatement("UPDATE invoice SET addr_email = 'mahnung-g@kunde.ch', language = 'de' WHERE id = ?", [$dsG]);
$db->executeStatement("UPDATE invoice SET addr_email = '' WHERE id = ?", [$dsH]);

$dsRequest = function (array $get, ?array $post = null) use ($useRequest): UnifiedEntityManager {
    $em = $useRequest($get, $post);
    DI::getInstance()->set('EmailService', fn() => new \Z77\Shared\Mail\EmailService(), true);
    return $em;
};
$dsHost = function () {
    return new class {
        use \Z77\Module\Debtor\Ui\DunningControllerTrait { listAction as public; confirmNoticesMailAction as public; noticesMailAction as public; }
        public array $context = [];
        public object $layoutManager;
        public object $messageService;
        public object $help;
        public ?string $redirectedTo = null;
        public ?\Z77\Shared\Entities\BackendUser $mailUser = null;
        public function __construct()
        {
            $this->mailUser = new \Z77\Shared\Entities\BackendUser(['username' => 'mahner', 'sender_identities' => [
                ['name' => 'Sabine Sachbearbeiter', 'email' => 'sabine@example.ch'],
                ['name' => 'Buchhaltung', 'email' => 'buchhaltung@example.ch'],
            ]]);
            (new \ReflectionProperty(\Z77\Shared\Entities\BackendUser::class, 'id'))->setValue($this->mailUser, 42);
            $this->help = new \Z77\Core\Services\HelpService();
            $this->layoutManager = new class {
                public array $sections = [];
                public function removeSection(string $s): void { unset($this->sections[$s]); }
                public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = $path . '/' . $name; }
            };
            $this->messageService = new class {
                public array $flashes = [];
                public function pushFlashAfterRedirect(string $type, string $message): void { $this->flashes[] = [$type, $message]; }
            };
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
        private function dunningService(): DunningService { return new DunningService($this->em(), 'mahner'); }
        private function dunningMailSenders(): \Z77\Shared\Mail\SenderIdentities { return new \Z77\Shared\Mail\SenderIdentities($this->mailUser); }
        private function dunningMailActor(): string { return 'mahner'; }
    };
};
/** «Gemahnt» (or another tab) through the host: [host, the list's HTML, the toolbar's HTML, rows by invoice id]. */
$dsList = function (array $get) use ($dsRequest, $dsHost, $renderer, $renderSlot): array {
    $dsRequest($get);
    $host = $dsHost();
    $host->listAction();
    return [$host, $renderer->partial('Backend/DunningController/listAction', $host->context), $renderSlot($host, 'hc2'), array_column(array_map(fn($r) => ['id' => $r->id, 'row' => $r], $host->context['rows']), 'row', 'id')];
};
$dsDueIds = fn() => array_map(fn($i) => (int) $i['invoice']->getId(), $dsDun()->dueList(new \DateTimeImmutable('today')));

[$host, $dsHtml, $dsToolbar, $dsRows] = $dsList(['view' => 'dunned']);
$dsRowOf = fn(int $invoiceId): string => preg_match('/<div class="be-list__item" data-dunning-notice="\d+" data-dunned-invoice="' . $invoiceId . '">.*?<\/div>\s*<\/div>/s', $dsHtml, $m) === 1 ? $m[0] : '';
check('DS1 F11: G reached the LAST active level and is still open → it stays in «Gemahnt» with «nächste Stufe» = «letzte Stufe», its open amount, every fee of its notices open — and it is never in «Fällig»',
    isset($dsRows[$dsG]) && $dsRows[$dsG]->levelCode === $dsTop?->getCode() && $dsRows[$dsG]->noticeId === $dsNotice($dsG)
    && $dsRows[$dsG]->open->toDecimal() === $dsOpen($dsG) && $dsRows[$dsG]->feeOpen->toDecimal() === $dsGFees
    && ($host->context['outlook'][$dsG] ?? '') === 'letzte Stufe' && str_contains($dsRowOf($dsG), '>letzte Stufe</span>')
    && !in_array($dsG, $dsDueIds(), true),
    json_encode([$host->context['outlook'][$dsG] ?? null, isset($dsRows[$dsG]) ? $dsRows[$dsG]->feeOpen->toDecimal() : null, $dsDueIds()]));
check('DS2 F5: H\'s invoice is paid but the fee of its second level is open → still in «Gemahnt»: open 0.00, «Gebühr offen» 20.00, «nächste Stufe» = «Gebühr offen»; not in «Fällig», not in «Erledigt»',
    isset($dsRows[$dsH]) && $dsRows[$dsH]->open->isZero() && $dsRows[$dsH]->feeOpen->toDecimal() === $dsSecond?->fee('CHF')->toDecimal() && $dsRows[$dsH]->levelCode === $dsSecond?->getCode()
    && ($host->context['outlook'][$dsH] ?? '') === 'Gebühr offen' && str_contains($dsRowOf($dsH), '>' . e(\Z77\Shared\Money\AmountFormat::of($dsSecond?->fee('CHF'))) . '</span>')
    && !in_array($dsH, $dsDueIds(), true)
    && $dsDun()->dunned(new \Z77\Module\Debtor\Repositories\DunnedSearch(\Z77\Module\Debtor\Repositories\DunnedSearch::TAB_SETTLED, number: (int) $invoiceRow($dsH)['number']), 0, 10) === [],
    json_encode([$host->context['outlook'][$dsH] ?? null, isset($dsRows[$dsH]) ? [$dsRows[$dsH]->open->toDecimal(), $dsRows[$dsH]->feeOpen->toDecimal()] : null]));
check('DS3 with the outbox: the «Versand» filter joins «Mahnlauf» and «Stufe» (three at most), the selection — a checkbox per row for the form #dunning-mail, the check-all in the head — and the SECONDARY «Per E-Mail senden …» with its fact line; «Versand» of G «nicht gesendet», of H the address problem; the tab count on «Gemahnt» is the unfiltered total',
    str_contains($dsToolbar, 'id="dunning-dunned-sent-filter"') && str_contains($dsToolbar, 'id="dunning-dunned-run-filter"') && str_contains($dsToolbar, 'id="dunning-dunned-stage-filter"')
    && str_contains($dsHtml, '<form id="dunning-mail" method="get" action="/backend/finance/dunning/confirm-notices-mail">')
    && str_contains($dsHtml, 'data-check-all="dunning-mail"')
    && preg_match('/class="z77-form-actions">\s*<button type="submit" form="dunning-mail" class="be-btn be-btn--ghost be-btn--sm">Per E-Mail senden …<\/button>/', $dsHtml) === 1
    && str_contains($dsRowOf($dsG), 'name="notice[]" form="dunning-mail" value="' . $dsNotice($dsG) . '"') && str_contains($dsRowOf($dsG), '>nicht gesendet</span>')
    && str_contains($dsRowOf($dsH), '>keine E-Mail-Adresse</span>')
    && ($host->context['counts']['dunned'] ?? null) === $host->context['paging']->total && !isset($host->context['counts']['settled']),
    strip_tags($dsRowOf($dsG) . ' | ' . $dsRowOf($dsH)));

// F3: the ticked notices by e-mail — the server judges every id again.
$dsOld     = (int) $db->fetchOne('SELECT MIN(id) FROM dunning_notice WHERE invoice_id = ?', [$dsG]);   // G's reminder: no longer its latest notice
$dsSettled = (int) $db->fetchOne('SELECT MIN(id) FROM dunning_notice');                               // section T's first notice: its invoice is settled
$dsTicked  = [$dsNotice($dsG), $dsNotice($dsH), $dsOld, $dsSettled, 999999];
$dsRequest(['notice' => array_map('strval', $dsTicked), 'back' => 'view=dunned&stage=dunning-2&page=1&evil=https://evil.example']);
$host = $dsHost();
$host->confirmNoticesMailAction();
$dsConfirm = $renderMain($host);
check('DS4 «Per E-Mail senden …» of five ticked ids: the confirmation PAGE — one mail (G, to its billing e-mail), H skipped (no address), three refused as no longer open-dunned (G\'s older notice, a settled invoice\'s notice, an unknown id); «1 E-Mail senden», «Senden als», «Zurück zur Liste» back to «Gemahnt» as it was (foreign keys dropped)',
    $host->layoutManager->sections['main'] === ['Backend/DunningController/confirmNoticesMail']
    && $host->context['ids'] === (string) $dsNotice($dsG) && count($host->context['skip']) === 1 && $host->context['done'] === [] && $host->context['stale'] === 3
    && str_contains($dsConfirm, 'action="/backend/finance/dunning/notices-mail"') && str_contains($dsConfirm, 'data-mail-to="mahnung-g@kunde.ch" data-dunning-notice="' . $dsNotice($dsG) . '"')
    && str_contains($dsConfirm, '1 E-Mail senden') && str_contains($dsConfirm, 'name="sender"') && str_contains($dsConfirm, 'data-mail-skipped') && str_contains($dsConfirm, 'data-mail-stale')
    && str_contains($dsConfirm, 'href="/backend/finance/dunning/list?view=dunned&amp;stage=dunning-2&amp;page=1"') && !str_contains($dsConfirm, 'evil'),
    strip_tags($dsConfirm));
check('DS4h HELP-INHERIT-001: the confirmation of the ticked notices shows the dunning list\'s help, inherited, not in a toolbar',
    $host->help->has() && $host->help->isInherited() && $host->help->title() === 'Hilfe: Mahnungen' && !$host->help->inToolbar(), $host->help->title());
$dsOutbox = fn(): int => (int) $db->fetchOne("SELECT COUNT(*) FROM mail_outbox WHERE source LIKE 'dunning:%'");
$dsBefore = $dsOutbox();
$dsRequest([], ['ids' => implode(',', $dsTicked), 'sender' => '1', 'back' => 'view=dunned&stage=dunning-2&page=1&evil=https://evil.example']);
$host = $dsHost();
$host->noticesMailAction();
$dsRowsG  = $db->fetchAllAssociative('SELECT * FROM mail_outbox WHERE source = ?', ['dunning:' . $dsNotice($dsG)]);
$dsFlash  = $host->messageService->flashes[0] ?? [];
check('DS5 the POST re-checks every posted id (Rule 7): ONE outbox mail — G\'s latest notice, the attachment as the reference dunning-pdf:<id>, the identity «Buchhaltung» (user 42) —, nothing for H (no address), the older, the settled and the unknown id; the flash names the skipped and the refused; back to «Gemahnt» as it was',
    $dsOutbox() === $dsBefore + 1 && count($dsRowsG) === 1 && json_decode($dsRowsG[0]['attachments'], true) === ['dunning-pdf:' . $dsNotice($dsG)]
    && $dsRowsG[0]['recipient_email'] === 'mahnung-g@kunde.ch' && $dsRowsG[0]['sender_name'] === 'Buchhaltung' && (int) $dsRowsG[0]['sender_user_id'] === 42
    && ($dsFlash[0] ?? '') === 'success' && str_starts_with($dsFlash[1] ?? '', '1 E-Mail im Postausgang')
    && str_contains($dsFlash[1] ?? '', 'Ohne E-Mail-Adresse übersprungen: ' . $dsSecond?->getLabel() . ' zu Rechnung ' . $invoiceRow($dsH)['number'] . '.')
    && str_contains($dsFlash[1] ?? '', '3 Mahnungen sind nicht mehr offen gemahnt, ausgelassen.')
    && $host->redirectedTo === '/backend/finance/dunning/list?view=dunned&stage=dunning-2&page=1',
    json_encode([$dsFlash, $host->redirectedTo, $dsOutbox() - $dsBefore], JSON_UNESCAPED_UNICODE));
$dsRequest([], ['ids' => (string) $dsNotice($dsG) . ',' . $dsOld, 'sender' => '1']);
$host = $dsHost();
$host->noticesMailAction();
$dsAgain = $host->messageService->flashes[0] ?? [];
$dsRequest([], ['ids' => (string) $dsNotice($dsG), 'sender' => '7']);
$host = $dsHost();
$host->noticesMailAction();
$dsForeign = $host->messageService->flashes[0] ?? [];
[, , , $dsUnsent] = $dsList(['view' => 'dunned', 'sent' => 'unsent']);
[, $dsSentHtml, , $dsSent] = $dsList(['view' => 'dunned', 'sent' => 'sent']);
check('DS6 sent again through the selection: refused — G is covered by its waiting mail («Bereits versendet oder im Postausgang»), the older notice refused, nothing queued; a foreign identity index refused; «Versand: nicht gesendet» drops G, «gesendet» shows it «im Postausgang»',
    $dsOutbox() === $dsBefore + 1 && ($dsAgain[0] ?? '') === 'error' && str_starts_with($dsAgain[1] ?? '', 'Keine E-Mail eingereiht.')
    && str_contains($dsAgain[1] ?? '', 'Bereits versendet oder im Postausgang: ' . $dsTop?->getLabel() . ' zu Rechnung ' . $invoiceRow($dsG)['number']) && str_contains($dsAgain[1] ?? '', '1 Mahnung ist nicht mehr offen gemahnt')
    && ($dsForeign[0] ?? '') === 'error' && str_contains($dsForeign[1] ?? '', 'gehört nicht zu deinem User')
    && !isset($dsUnsent[$dsG]) && isset($dsUnsent[$dsH]) && isset($dsSent[$dsG]) && !isset($dsSent[$dsH]) && str_contains($dsSentHtml, '>im Postausgang</span>'),
    json_encode([$dsAgain, $dsForeign, array_keys($dsUnsent), array_keys($dsSent)], JSON_UNESCAPED_UNICODE));
$db->executeStatement("UPDATE mail_outbox SET state = 'cancelled' WHERE source LIKE 'dunning:%' AND state = 'queued'");

// F6: the three ways out — H's fee paid, K credited in full, G written off with its fees.
foreach ($dsFees($dsH) as $dsFee) { $dsPay($dsFee, $dsLast, $dsOpen($dsFee)); }
$dsCn = $service($wireDi())->invoice(InvoiceDraft::creditNote($dsK, $dsMid, day($dsLast), 'CHF', [LineDraft::lumpSum('Gutschrift', chf('100.00'), 'UN', '3400')]));
$service($wireDi())->finalize([$at((int) $dsCn->getId())]);
foreach (array_merge([$dsG], $dsFees($dsG)) as $dsDoc) { $dsPay($dsDoc, $dsLast, '0.00', $dsOpen($dsDoc)); }
[$host, $dsHtml, $dsToolbar, $dsRows] = $dsList(['view' => 'settled', 'period' => 'all']);
[, , , $dsCredited] = $dsList(['view' => 'settled', 'period' => 'all', 'how' => 'credited']);
[, , , $dsStill] = $dsList(['view' => 'dunned']);
check('DS7 F6: nothing open on invoice or fee → «Erledigt», «wie» from the settlement: H bezahlt (its fee paid), K gutgeschrieben (a final credit note covers it, no payment), G abgeschrieben (a loss); «erledigt am» the day of the last payment or credit note; the fee charged stays visible; «Wie: gutgeschrieben» keeps K only of the three; none of them left in «Gemahnt»',
    [$dsOpen($dsG), $dsOpen($dsH), $dsOpen($dsK)] === ['0.00', '0.00', '0.00']
    && isset($dsRows[$dsG], $dsRows[$dsH], $dsRows[$dsK])
    && [$dsRows[$dsH]->settlement, $dsRows[$dsK]->settlement, $dsRows[$dsG]->settlement] === ['paid', 'credited', 'written-off']
    && [$dsRows[$dsH]->settlementLabel(), $dsRows[$dsK]->settlementLabel(), $dsRows[$dsG]->settlementLabel()] === ['bezahlt', 'gutgeschrieben', 'abgeschrieben']
    && $dsRows[$dsK]->settledOn?->format('Y-m-d') === $dsLast && $dsRows[$dsG]->feeGross->toDecimal() === $dsGFees && $dsRows[$dsG]->levelCode === $dsTop?->getCode()
    && str_contains($dsHtml, '>abgeschrieben</span>') && str_contains($dsHtml, '>gutgeschrieben</span>')
    && isset($dsCredited[$dsK]) && !isset($dsCredited[$dsG]) && !isset($dsCredited[$dsH])
    && !isset($dsStill[$dsG]) && !isset($dsStill[$dsH]) && !isset($dsStill[$dsK]) && $dsLatest < $dsNotice($dsK),
    json_encode([[$dsOpen($dsG), $dsOpen($dsH), $dsOpen($dsK)], array_map(fn($r) => [$r->id, $r->settlement, $r->settledOn?->format('Y-m-d')], array_values(array_intersect_key($dsRows, array_flip([$dsG, $dsH, $dsK]))))]));

// ── BI. Zahlungseingänge as standard lists (owner 2026-12-19/20) ──────────
// Self-contained: its own two invoices (Q4 2026, VS settled Q3) and its own camt.054 messages — it runs
// from the checkpoint CN as well.
echo "BI. Zahlungseingänge: the messages and the payments of a message as standard lists — search, sort, paging; «Verbuchen» takes every matched one\n";
$biMid = (int) $db->fetchOne('SELECT i.contact_id FROM dunning_notice n JOIN invoice i ON i.id = n.invoice_id ORDER BY n.id LIMIT 1');
$biInv = function (string $amount) use ($biMid, $service, $wireDi, $at): Invoice {
    $doc = $service($wireDi())->invoice(InvoiceDraft::invoice($biMid, day('2026-10-01'), day('2026-10-01'), 'CHF', [LineDraft::service('Stunden', '1.000', 'h', chf($amount), 'UN', '3400')], paymentTermsCode: 'net-30', paymentTargetCode: 'qr'));
    $service($wireDi())->finalize([$at((int) $doc->getId())]);
    return $wireDi()->getRepository(Invoice::class)->find($doc->getId());
};
[$biA, $biB] = [$biInv('210.00'), $biInv('220.00')];
$biIban      = Iban::normalize((string) $wireDi()->getRepository(PaymentTarget::class)->findByCode('qr')?->getQrIban());
$biCustomer  = (int) $wireDi()->getRepository(DebtorProfile::class)->findByContact($biMid)?->getCustomerNumber();
$biRef       = fn(Invoice $i): string => QrReferenceLayout::forDocument($biCustomer, (int) $i->getNumber());
/** $txs: list of [amount, value day, payer, QR reference or '', text]. */
$biCamt      = function (string $msgId, array $txs) use ($biIban): string {
    $entries = '';
    foreach ($txs as $i => [$amount, $day, $payer, $ref, $text]) {
        $rmt = $ref !== '' ? '<Strd><CdtrRefInf><Tp><CdOrPrtry><Prtry>QRR</Prtry></CdOrPrtry></Tp><Ref>' . $ref . '</Ref></CdtrRefInf></Strd>' : '<Ustrd>' . $text . '</Ustrd>';
        $entries .= '<Ntry><Amt Ccy="CHF">' . $amount . '</Amt><CdtDbtInd>CRDT</CdtDbtInd><Sts>BOOK</Sts><BookgDt><Dt>' . $day . '</Dt></BookgDt><ValDt><Dt>' . $day . '</Dt></ValDt>'
            . '<AcctSvcrRef>' . $msgId . '-' . $i . '</AcctSvcrRef><NtryDtls><TxDtls><Refs><AcctSvcrRef>' . $msgId . '-' . $i . '</AcctSvcrRef><EndToEndId>NOTPROVIDED</EndToEndId></Refs><Amt Ccy="CHF">' . $amount . '</Amt>'
            . '<RltdPties><Dbtr><Pty><Nm>' . $payer . '</Nm><PstlAdr><TwnNm>Bern</TwnNm></PstlAdr></Pty></Dbtr></RltdPties><RmtInf>' . $rmt . '</RmtInf></TxDtls></NtryDtls></Ntry>';
    }
    return '<?xml version="1.0" encoding="UTF-8"?><Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.054.001.08"><BkToCstmrDbtCdtNtfctn><GrpHdr><MsgId>' . $msgId . '</MsgId><CreDtTm>2026-10-20T06:15:00</CreDtTm></GrpHdr>'
        . '<Ntfctn><Id>' . $msgId . '-N</Id><CreDtTm>2026-10-20T06:15:00</CreDtTm><Acct><Id><IBAN>' . $biIban . '</IBAN></Id></Acct>' . $entries . '</Ntfctn></BkToCstmrDbtCdtNtfctn></Document>';
};
$biImport = fn(string $msgId, array $txs) => (new \Z77\Module\Debtor\Services\BankImportService($wireDi(), 'bankimport'))->import($biCamt($msgId, $txs), strtolower($msgId) . '.xml');
// 60 payments: the first and the last matched by their QR reference, 58 open in between.
$biTxs = [[$biA->getGrossTotal()->toDecimal(), '2026-10-12', 'Anna Ahorn', $biRef($biA), '']];
for ($i = 2; $i <= 59; $i++) {
    $biTxs[] = [sprintf('%d.50', $i), sprintf('2026-10-%02d', 10 + $i % 5), $i === 30 ? 'Zora Zeder' : 'Spender ' . $i, '', 'Spende ' . $i];
}
$biTxs[] = [$biB->getGrossTotal()->toDecimal(), '2026-10-14', 'Berta Birke', $biRef($biB), ''];
$biMsg = (int) $biImport('BI-GROSS', $biTxs)->getId();
for ($i = 1; $i <= 55; $i++) {   // without a payment, nothing to do: «Erledigt» (by SQL — an import each would take minutes)
    $db->executeStatement('INSERT INTO bank_message (message_id, created_on, iban, payment_target_code, file_name, imported_by, imported_at) SELECT ?, created_on, iban, payment_target_code, ?, imported_by, imported_at FROM bank_message WHERE id = ?',
        [sprintf('BI-LEER-%02d', $i), sprintf('bi-leer-%02d.xml', $i), $biMsg]);
}
$biList = function (array $get, bool $fetch = false) use ($useRequest, $bankHost): object {
    $GLOBALS['z77TestFetch'] = $fetch;
    $useRequest($get);
    $host = $bankHost();
    $host->listAction();
    $GLOBALS['z77TestFetch'] = false;
    return $host;
};
$biDetail = function (array $get, bool $fetch = false) use ($useRequest, $bankHost, $biMsg): object {
    $GLOBALS['z77TestFetch'] = $fetch;
    $useRequest(['id' => (string) $biMsg] + $get);
    $host = $bankHost();
    $host->detailAction();
    $GLOBALS['z77TestFetch'] = false;
    return $host;
};
$biIds  = fn(object $host): array => array_map(fn($m) => $m->getMessageId(), $host->context['messages']);
$biPos  = fn(object $host): array => array_map(fn($t) => $t->getPosition(), $host->context['transactions']);
$biHtml = fn(object $host): string => $renderer->partial('Backend/BankImportController/messages', $host->context);
$biMain = fn(object $host): string => implode('', array_map(fn($p) => $renderer->partial($p, $host->context), $host->layoutManager->sections['main'] ?? []));

$biDone  = $biList(['view' => 'done']);
$biDone2 = $biList(['view' => 'done', 'page' => '2']);
$biAll   = (int) $db->fetchOne("SELECT COUNT(*) FROM bank_message m WHERE NOT EXISTS (SELECT 1 FROM bank_transaction t WHERE t.message_id = m.id AND t.state IN ('unmatched', 'matched'))");
$biRest  = $biHtml($biDone);
check('BI1 the messages at rest: the newest import first, 50 per page, the rest on page 2 (until then unreachable), the badge counts all of the tab; the page links carry the tab; the card is the fetch region and the upload\'s target, without a title',
    count($biDone->context['messages']) === 50 && $biIds($biDone)[0] === 'BI-LEER-55' && $biIds($biDone)[1] === 'BI-LEER-54' && $biAll > 50
    && $biDone->context['paging']->total === $biAll && count($biDone2->context['messages']) === min(50, $biAll - 50) && array_intersect($biIds($biDone), $biIds($biDone2)) === []
    && preg_match('~href="/backend/finance/bank-import/list\?[^"]*view=done[^"]*page=2~', $biRest) === 1 && str_contains($biRest, 'title="Meldungen">' . $biAll . '<')
    && str_contains($biRest, 'data-bank-messages data-fetch-region="bank-message-find-list"') && !str_contains($biRest, 'be-list__section-title'),
    json_encode([$biAll, array_slice($biIds($biDone), 0, 3)]));
$biOne    = $biList(['view' => 'done', 'f_message' => 'leer-07']);
$biFile   = $biList(['view' => 'done', 'f_file' => 'bi-leer-1']);
$biCounts = $biList(['f_matched' => '2', 'f_unmatched' => '58']);
$biWrong  = $biList(['view' => 'done', 'f_message' => 'BI-GROSS']);
$biSorted = $biList(['view' => 'done', 'f_message' => 'BI-LEER', 'sort' => 'message', 'dir' => 'asc']);
check('BI2 the search runs in the database over the whole tab: by message id (any case), by file name, by the counts (zugeordnet 2 and offen 58); a search keeps the tab — an open message is not under «Erledigt» («Keine Meldung gefunden.»); sorted by «Meldung»',
    $biIds($biOne) === ['BI-LEER-07'] && count($biFile->context['messages']) === 10 && $biIds($biCounts) === ['BI-GROSS']
    && $biIds($biWrong) === [] && str_contains($biHtml($biWrong), 'Keine Meldung gefunden.')
    && array_slice($biIds($biSorted), 0, 3) === ['BI-LEER-01', 'BI-LEER-02', 'BI-LEER-03'],
    json_encode([$biIds($biOne), $biIds($biFile), $biIds($biCounts), array_slice($biIds($biSorted), 0, 3)]));
$biToday = (string) $db->fetchOne('SELECT DATE(MAX(imported_at)) FROM bank_message');
$biDay   = $biList(['view' => 'done', 'f_message' => 'BI-LEER', 'f_imported' => day($biToday)->format('d.m.Y')]);
$biMade  = $biList(['view' => 'done', 'f_message' => 'BI-LEER', 'f_created' => '21.10.2026']);
check('BI3 «Importiert» takes the whole day although the column holds the time; «Erstellt» is the bank\'s date', $biDay->context['paging']->total >= 1 && in_array('BI-LEER-55', $biIds($biDay), true) && $biIds($biMade) === []);
$biRow = $biHtml($biCounts);
check('BI4 the row: the icon leads and is the only opener (one link to the detail per message, the pencil while something is open, the lock once all is booked); the cells are labels of their search field',
    substr_count($biRow, '/detail?id=' . $biMsg . '"') === 1 && preg_match('~<div class="be-list__row">\s*<a class="be-list__cell be-list__state be-list__state--editable" href="/backend/finance/bank-import/detail\?id=' . $biMsg . '"~', $biRow) === 1
    && str_contains($biRow, '<label class="be-list__cell" for="' . $biCounts->context['definition']->inputId('f_message') . '"') && str_contains($biHtml($biOne), 'be-list__state--closed'));
$biFetched = $biList(['view' => 'done', 'page' => '2'], true);
check('BI5 fetched (sort, search, page), the list answers its region alone: no action cell, no tabs, no help', ($biFetched->layoutManager->sections['hc1'] ?? []) === [] && ($biFetched->layoutManager->sections['hc2'] ?? []) === [] && !$biFetched->help->has() && count($biFetched->context['messages']) === count($biDone2->context['messages']));

$biRestD = $biDetail([]);
$biPage2 = $biDetail(['page' => '2']);
$biRestM = $biMain($biRestD);
check('BI6 one message at rest: its payments in the order of the file, 50 per page, 60 in the badge; the links carry the message; the filter «Status» in the toolbar, the pager',
    $biPos($biRestD) === range(1, 50) && $biPos($biPage2) === range(51, 60) && str_contains($biRestM, 'title="Zahlungen">60<')
    && preg_match('~href="/backend/finance/bank-import/detail\?[^"]*id=' . $biMsg . '[^"]*page=2~', $biRestM) === 1
    && ($biRestD->layoutManager->sections['hc2'] ?? []) === ['Backend/BankImportController/detailToolbar']
    && substr_count($renderer->partial('Backend/BankImportController/detailToolbar', $biRestD->context), 'be-tree-picker') > 0 && str_contains($renderer->partial('Backend/BankImportController/detailToolbar', $biRestD->context), 'state=matched'),
    json_encode([$biPos($biRestD), $biPos($biPage2)]));
$biGroups = trim(chunk_split($biRef($biB), 5, ' '));
$biFind   = [
    'payer'     => $biPos($biDetail(['f_payer' => 'zeder'])),
    'place'     => count($biDetail(['f_payer' => 'Spender 12, Bern'])->context['transactions']),
    'amount'    => $biPos($biDetail(['f_amount' => '17.50'])),
    'reference' => $biPos($biDetail(['f_payer' => $biRef($biB)])),
    'grouped'   => $biPos($biDetail(['f_payer' => $biGroups])),
    'text'      => $biPos($biDetail(['f_payer' => 'Spende 44'])),
    'invoice'   => $biPos($biDetail(['f_invoice' => (string) $biA->getNumber()])),
    'position'  => $biPos($biDetail(['f_nr' => '60'])),
    'state'     => $biPos($biDetail(['state' => 'matched'])),
    'both'      => $biPos($biDetail(['state' => 'matched', 'f_payer' => 'birke'])),
    'days'      => count($biDetail(['f_date' => '12.10.2026'])->context['transactions']),
    'none'      => $biPos($biDetail(['f_payer' => 'gibt es nicht'])),
];
check('BI7 the search: «Zahler · Referenz» by the payer (with the place, as the cell writes it), the QR reference (typed whole or in groups) and the message text; amount, invoice number, «Nr.», value day, the status filter — combined with AND; nothing found says so',
    $biFind['payer'] === [30] && $biFind['place'] === 1 && $biFind['amount'] === [17] && $biFind['reference'] === [60] && $biFind['grouped'] === [60] && $biFind['text'] === [44]
    && $biFind['invoice'] === [1] && $biFind['position'] === [60] && $biFind['state'] === [1, 60] && $biFind['both'] === [60]
    && $biFind['days'] === (int) $db->fetchOne("SELECT COUNT(*) FROM bank_transaction WHERE message_id = ? AND value_date = '2026-10-12'", [$biMsg]) && $biFind['none'] === []
    && str_contains($biMain($biDetail(['f_payer' => 'gibt es nicht'])), 'Keine Zahlung gefunden.'), json_encode($biFind));
$biByAmount  = $biPos($biDetail(['sort' => 'amount', 'dir' => 'desc']));
$biByInvoice = $biPos($biDetail(['sort' => 'invoice', 'dir' => 'desc']));
$biByState   = $biPos($biDetail(['sort' => 'state', 'dir' => 'desc']));
check('BI8 the sort runs over the whole message, not the page: by amount the two invoices first, by invoice the ones without last, by status the matched ones first when reversed',
    array_slice($biByAmount, 0, 3) === [60, 1, 59] && array_slice($biByInvoice, 0, 3) === [60, 1, 2] && array_slice($biByState, 0, 3) === [1, 60, 2],
    json_encode([array_slice($biByAmount, 0, 3), array_slice($biByInvoice, 0, 3), array_slice($biByState, 0, 3)]));
$biOpener = $biMain($biDetail(['f_nr' => '1']));
check('BI9 the row of a matched payment: the icon leads and is the only opener of the invoice window; the number is text, the cell a label; a row without an invoice has no icon',
    substr_count($biOpener, 'data-window-open="/backend/finance/invoice/edit?id=' . $biA->getId() . '"') === 1
    && preg_match('~<div class="be-list__row">\s*<a class="be-list__cell be-list__state be-list__state--closed"[^>]*data-window-open=~', $biOpener) === 1
    && !str_contains($biMain($biDetail(['f_nr' => '2'])), 'data-window-open="/backend/finance/invoice/edit'));

// «Verbuchen» and the search: the bar says that the hidden ones are included, and they are.
$biHidden = $biMain($biDetail(['f_payer' => 'ahorn']));
$biSmall  = (int) $biImport('BI-KLEIN', [['5.00', '2026-10-12', 'Anna Ahorn', '', 'Spende A'], ['6.00', '2026-10-12', 'Berta Birke', '', 'Spende B']])->getId();
$useRequest(['id' => (string) $biSmall]);
$biSmallHost = $bankHost();
$biSmallHost->detailAction();
check('BI10 while the list may leave payments out (a search, the status filter, more than one page) the button says that «Verbuchen» takes them too: «2 zugeordnet», «Alle 2 verbuchen», no hint line beside it (hint sweep 2026-12-22, D7: the sentence is in detail.help) — inside the fetch region, so a search refreshes it; a message shown whole keeps «Verbuchen»',
    str_contains($biHidden, '2 zugeordnet · noch nicht verbucht') && str_contains($biHidden, '>Alle 2 verbuchen<') && !str_contains($biHidden, 'auch die Zahlungen, die unten gerade nicht angezeigt sind')
    && str_contains($renderer->partial('Backend/BankImportController/detail.help', []), 'auch wenn eine Suche, der Status oder das Blättern gerade nur einen Teil zeigt')
    && substr_count($biHidden, 'data-bank-transaction=') === 1 && strpos($biHidden, 'data-fetch-region="bank-transaction-find-list"') < strpos($biHidden, 'data-bank-unbooked=')
    && str_contains($biRestM, '>Alle 2 verbuchen<') && $biSmallHost->context['partial'] === false
    && str_contains($renderer->partial('Backend/BankImportController/unbookedBar', ['matched' => 2, 'partial' => false, 'messageId' => $biSmall, 'csrfToken' => 'tok', 'actionBase' => '/backend/finance/bank-import']), '>Verbuchen<'));

$biNone     = $biMain($biDetail(['f_payer' => 'gibt es nicht']));
$biOnlyHit  = $biMain($biDetail(['state' => 'matched']));
$biBarOf    = fn(int $hidden): string => $renderer->partial('Backend/BankImportController/unbookedBar', ['matched' => 3, 'partial' => true, 'hidden' => $hidden, 'messageId' => $biSmall, 'csrfToken' => 'tok', 'actionBase' => '/backend/finance/bank-import']);
check('BI10b (owner 2026-12-22) a warning line beside «Verbuchen» only while matched payments are out of sight, with their number: the search hides the 2nd (page 1 at rest, «ahorn») → «Verbucht auch 1 ausgeblendete Zahlung.», a search without hits → «… 2 ausgeblendete Zahlungen.»; both matched shown (status «zugeordnet») → no line although the list is partial',
    str_contains($biRestM, 'Verbucht auch 1 ausgeblendete Zahlung.') && str_contains($biHidden, 'Verbucht auch 1 ausgeblendete Zahlung.') && $biDetail(['f_payer' => 'ahorn'])->context['hidden'] === 1
    && str_contains($biNone, 'Verbucht auch 2 ausgeblendete Zahlungen.') && !str_contains($biOnlyHit, 'ausgeblendete') && str_contains($biOnlyHit, '>Alle 2 verbuchen<')
    && !str_contains($biMain($biSmallHost), 'ausgeblendete') && !str_contains($biBarOf(0), 'ausgeblendete') && str_contains($biBarOf(3), '>Verbucht auch 3 ausgeblendete Zahlungen.</small>')
    && !str_contains($biBarOf(3), '—'),
    json_encode([$biDetail([])->context['hidden'] ?? null, $biDetail(['state' => 'matched'])->context['hidden'] ?? null]));

// The row actions stay where the user is: the form's address carries page, search and sort.
$biOnPage = $biMain($biDetail(['f_payer' => 'Spender', 'sort' => 'amount', 'dir' => 'desc', 'page' => '2']));
preg_match('~data-fetch-post="(/backend/finance/bank-import/ignore\?[^"]*)"~', $biOnPage, $biUrl);
parse_str((string) parse_url(html_entity_decode($biUrl[1] ?? ''), PHP_URL_QUERY), $biQuery);
$biTx = (int) $db->fetchOne('SELECT id FROM bank_transaction WHERE message_id = ? AND position = 2', [$biMsg]);
$useRequest($biQuery, ['transaction' => $biTx, 'value' => '1']);
$biIgnore = $bankHost();
$biIgnore->ignoreAction();
parse_str((string) parse_url((string) $biIgnore->redirectedTo, PHP_URL_QUERY), $biBack);
check('BI11 a row action keeps message, search, sort and page: the form\'s address carries them, and without the script the redirect goes back to exactly that list',
    ($biQuery['id'] ?? '') === (string) $biMsg && ($biQuery['f_payer'] ?? '') === 'Spender' && ($biQuery['sort'] ?? '') === 'amount' && ($biQuery['page'] ?? '') === '2'
    && str_starts_with((string) $biIgnore->redirectedTo, '/backend/finance/bank-import/detail?') && $biBack == $biQuery
    && $db->fetchOne('SELECT state FROM bank_transaction WHERE id = ?', [$biTx]) === 'ignored', json_encode([$biQuery, $biIgnore->redirectedTo]));
$GLOBALS['z77TestFetch'] = true;
$GLOBALS['z77TestJson']  = ['transaction' => $biTx, 'value' => '0'];
$useRequest($biQuery, []);
$biAnswer = $bankHost()->ignoreAction();
$GLOBALS['z77TestFetch'] = false;
$GLOBALS['z77TestJson']  = [];
$biCommands = $biAnswer instanceof \Z77\Core\Http\Response\FetchResponse ? (fn() => $this->commands)->call($biAnswer) : [];
check('BI12 … fetched, only the row and the bar are replaced, and the new row\'s forms carry the same list address; the bar still says that the hidden ones are included',
    count($biCommands) === 2 && str_contains($biCommands[0]['html'] ?? '', 'data-fetch-post="' . $biUrl[1] . '"') && str_contains($biCommands[1]['html'] ?? '', '>Alle 2 verbuchen<'));

// BANK-ASSIGN-ROW-001: a matched row names its invoice in the field, and a number that is none is refused as such.
$biTxA    = (int) $db->fetchOne('SELECT id FROM bank_transaction WHERE message_id = ? AND position = 1', [$biMsg]);
$biStored = fn(int $id): array => $db->fetchAssociative('SELECT state, invoice_id, note FROM bank_transaction WHERE id = ?', [$id]);
$biField  = function (string $html): ?string {   // the value of the VISIBLE number field
    return preg_match('~<input class="be-input[^>]*name="number"[^>]*>~', $html, $tag) === 1 && preg_match('~ value="([^"]*)"~', $tag[0], $value) === 1 ? $value[1] : null;
};
$biAssign = function (int $id, mixed $number, bool $fetch = false) use ($useRequest, $bankHost, $biMsg): array {
    $body = ['transaction' => $id, 'number' => $number];
    $GLOBALS['z77TestFetch'] = $fetch;
    $GLOBALS['z77TestJson']  = $fetch ? $body : [];
    $useRequest(['id' => (string) $biMsg], $fetch ? [] : $body);
    $host = $bankHost();
    $host->assignAction();
    $GLOBALS['z77TestFetch'] = false;
    $GLOBALS['z77TestJson']  = [];
    return array_slice($host->messageService->flashes[0] ?? [], 0, 2);
};
$biRowA = $biMain($biDetail(['f_nr' => '1']));
$biRowT = $biMain($biDetail(['f_nr' => '2']));
check('BI12b the field «Re-Nr.»: a matched row carries the number of its invoice, an unmatched one is empty with the placeholder; both offer «Zuordnen», and the browser does not send an empty field',
    $biField($biRowA) === (string) $biA->getNumber() && $biField($biRowT) === '' && str_contains($biRowT, 'placeholder="Re-Nr."')
    && substr_count($biRowA, '>Zuordnen</button>') === 1 && substr_count($biRowT, '>Zuordnen</button>') === 1
    && preg_match('~name="number"[^>]* required~', $biRowA) === 1 && preg_match('~name="number"[^>]* required~', $biRowT) === 1,
    json_encode([$biField($biRowA), $biField($biRowT)]));
$biBefore = $biStored($biTx);
$biWrong  = [];
foreach (['', '   ', '0', '000', 'abc', '12abc', '-5', '1.5', '99999999999999999999', ['7'], null] as $number) {
    foreach ([false, true] as $fetch) {
        if ($biAssign($biTx, $number, $fetch) !== ['error', 'Rechnungsnummer eingeben.']) { $biWrong[] = [$number, $fetch]; }
    }
}
if ($biAssign($biTx, 0, true) !== ['error', 'Rechnungsnummer eingeben.']) { $biWrong[] = [0, true]; }
check('BI12c «Zuordnen» with no number (empty, blanks, 0, letters, negative, a fraction, absurdly long, no string at all), page POST and fetched: the server refuses with «Rechnungsnummer eingeben.», nothing changes; a real number nobody has keeps «Rechnung … gibt es nicht.»',
    $biWrong === [] && $biStored($biTx) === $biBefore && $biAssign($biTx, '999999') === ['error', 'Rechnung 999999 gibt es nicht.'], json_encode($biWrong));
$biKeptA = $biStored($biTxA);
$biSame  = $biAssign($biTxA, (string) $biA->getNumber());
$biSameA = $biStored($biTxA);
$biMoved = $biAssign($biTxA, ' ' . $biB->getNumber() . ' ', true);
$biMoveA = $biStored($biTxA);
$biBackA = $biAssign($biTxA, (string) $biA->getNumber());
check('BI12d a matched row: «Zuordnen» with the unchanged number changes nothing (the import\'s note stays), another number re-assigns it — and back',
    ($biSame[0] ?? '') === 'success' && $biSameA === $biKeptA && ($biMoved[0] ?? '') === 'success' && (int) $biMoveA['invoice_id'] === (int) $biB->getId() && $biMoveA['state'] === 'matched'
    && ($biBackA[0] ?? '') === 'success' && (int) $biStored($biTxA)['invoice_id'] === (int) $biA->getId(), json_encode([$biKeptA, $biSameA, $biMoveA], JSON_UNESCAPED_UNICODE));
preg_match('~ ([\d.]+)rem minmax\([^)]*\)$~', \Z77\Module\Debtor\Ui\BankTransactionListing::definition('CHF')->tracks()[0], $biStatus);   // the last but one track
check('BI12e «Status» holds «nicht zugeordnet» with its sign: 155.7px + the row gap .6rem inside the track (measured in Chrome, Instrument Sans 600 at 16px) — at least 11rem, a reserve of about 10px', (float) ($biStatus[1] ?? 0) >= 11.0, json_encode($biStatus));

// The booking itself, with a search in the address that shows only ONE of the two.
$useRequest(['id' => (string) $biMsg, 'f_payer' => 'ahorn', 'state' => 'matched', 'page' => '2'], []);
$biBook = $bankHost();
$biBook->bookAction();
$biStates = $db->fetchAllKeyValue('SELECT state, COUNT(*) FROM bank_transaction WHERE message_id = ? GROUP BY state', [$biMsg]);
check('BI13 «Verbuchen» takes EVERY matched payment of the message whatever the list showed: both invoices paid, 2 booked, 58 still open — back to the whole message',
    (int) ($biStates['booked'] ?? 0) === 2 && !isset($biStates['matched']) && (int) ($biStates['unmatched'] ?? 0) === 58
    && $service($wireDi())->openAmount($readInvoice((int) $biA->getId()))->isZero() && $service($wireDi())->openAmount($readInvoice((int) $biB->getId()))->isZero()
    && $biBook->redirectedTo === '/backend/finance/bank-import/detail?id=' . $biMsg && str_contains($biBook->messageService->flashes[0][1] ?? '', 'Verbucht: 2 '),
    json_encode([$biStates, $biBook->messageService->flashes], JSON_UNESCAPED_UNICODE));

// The upload shows its result: the list as it opens — whatever was searched before.
$biXml = $base . '/upload-bi.xml';
file_put_contents($biXml, $biCamt('BI-NEU', [['7.00', '2026-10-13', 'Carla Claus', '', 'Spende C']]));
$GLOBALS['z77TestUpload'] = ['file' => new \Z77\Shared\ValueObjects\UploadedFile('bi-neu.xml', $biXml, filesize($biXml), 'text/xml')];
$GLOBALS['z77TestFetch']  = true;
$useRequest(['view' => 'done', 'f_message' => 'LEER', 'page' => '2'], []);
$biUp = $bankHost()->uploadAction();
$GLOBALS['z77TestFetch']  = false;
$GLOBALS['z77TestUpload'] = [];
$biUpJson = $biUp instanceof \Z77\Core\Http\Response\JsonResponse ? (fn() => $this->data)->call($biUp) : null;
$biUpHtml = (string) ($biUpJson['commands'][0]['html'] ?? '');
check('BI14 the upload answers the list as it opens: «Offen», no search, the new message on top',
    ($biUpJson['status'] ?? '') === 'ok' && ($biUpJson['commands'][0]['target'] ?? '') === '[data-bank-messages]'
    && preg_match('~data-bank-message="\d+".*?BI-NEU~s', $biUpHtml) === 1 && strpos($biUpHtml, 'BI-NEU') < strpos($biUpHtml, 'BI-GROSS') && !str_contains($biUpHtml, 'BI-LEER'));

// ── KN. «Kd-Nr.» — the customer number as a column of every list of contacts (owner 2026-12-09) ──
// module-debtor's provider (Columns\DebtorCustomerNumberColumn) in debtorConfig → contactColumns, read by
// module-contact's ContactColumns. Self-contained (contacts and a profile of its own), so `--from=CN` reaches it.
echo "KN. «Kd-Nr.»: the debtor's customer number as a contributed contact column (module-contact's ContactColumns)\n";
$knDebtor = new Contact(['kind' => 'person', 'first_name' => 'Kn', 'last_name' => 'Debitor', 'language' => 'de']);
$knOther  = new Contact(['kind' => 'person', 'first_name' => 'Kn', 'last_name' => 'Kein Debitor', 'language' => 'de']);
(new ContactService($wireDi()))->save($knDebtor);
(new ContactService($wireDi()))->save($knOther);
$knEm = $wireDi();
(new DebtorProfileService($knEm))->open($knEm->getRepository(Contact::class)->find($knDebtor->getId()), 'net-30');
$knNumber  = (int) $db->fetchOne('SELECT customer_number FROM debtor_profile WHERE contact_id = ?', [$knDebtor->getId()]);
$knColumns = \Z77\Module\Contact\Columns\ContactColumns::fromModules(DI::getModuleManager());
$knAll     = $knColumns->all();
$knRepo    = $wireDi()->getRepository(Contact::class);
$knValues  = $knRepo->columnValues($knAll, [(int) $knDebtor->getId(), (int) $knOther->getId()]);
$knDef     = \Z77\Module\Contact\Ui\ContactListing::definition([], $knColumns)->withHidden([], ['f_customer_number']);
$knFound   = array_map(static fn(Contact $c): int => (int) $c->getId(), $knRepo->findBySearch(
    \Z77\Module\Contact\Ui\ContactListing::search($knDef->read(['f_customer_number' => (string) $knNumber]), null, [], null, $knColumns), 0, 10));
check('KN1 debtorConfig registers contactColumns → customer_number (DebtorCustomerNumberColumn, «Kd-Nr.»); ContactColumns::fromModules() offers it; the value of a debtor is his customer number, of a contact without a profile \'\'; the contact list finds the debtor by his exact number',
    (DI::getModuleManager()->getModuleConfig('debtor')?->get('contactColumns') ?? []) === ['customer_number' => \Z77\Module\Debtor\Columns\DebtorCustomerNumberColumn::class]
    && array_keys($knAll) === ['customer_number'] && $knAll['customer_number'] instanceof \Z77\Module\Debtor\Columns\DebtorCustomerNumberColumn
    && $knAll['customer_number']->label() === 'Kd-Nr.' && $knNumber > 0
    && $knValues == [(int) $knDebtor->getId() => ['customer_number' => (string) $knNumber], (int) $knOther->getId() => ['customer_number' => '']]
    && $knFound === [(int) $knDebtor->getId()],
    json_encode([$knNumber, $knValues, $knFound]));

// ── CU. Deleting a contact — debtor's provider (module-contact's `contactUsage`, owner 2026-12-09) ──
// Debtor\Usage\DebtorContactUsage: an invoice / credit note of any state (a draft too) blocks «Hat Rechnungen»;
// without one the debtor profile goes with the contact (DebtorProfileService::delete — the customer number is
// not given back). Self-contained (contacts of its own), so `--from=CN` reaches it.
echo "CU. Deleting a contact: debtor's contactUsage provider — «Hat Rechnungen» blocks, an empty debtor profile goes with the contact\n";
$cuContact = function (string $company) use ($wireDi): Contact {
    $contact = new Contact(['kind' => 'organisation', 'company' => $company, 'language' => 'de']);
    $contact->addAddress(new ContactAddress($contact, 'invoice', new Address(['name' => $company, 'street' => 'Seeweg', 'house_no' => '5', 'zip' => '6300', 'city' => 'Zug'])));
    (new ContactService($wireDi()))->save($contact);
    $em = $wireDi();
    (new DebtorProfileService($em))->open($em->getRepository(Contact::class)->find($contact->getId()), 'net-30');
    return $contact;
};
$cuUsages = fn() => \Z77\Module\Contact\Usage\ContactUsages::fromModules(DI::getModuleManager());
/** ContactService::delete() on ONE fresh wiring — the contact re-read by the manager that deletes it; the refusal or null. */
$cuDelete = function (Contact $c) use ($wireDi, $cuUsages): ?\Z77\Module\Contact\Services\ContactInUseException {
    $em = $wireDi();
    return caught(fn() => (new ContactService($em))->delete($em->getRepository(Contact::class)->find($c->getId()), $cuUsages()), \Z77\Module\Contact\Services\ContactInUseException::class);
};
$cuRows = fn(Contact $c): array => [
    (int) $db->fetchOne('SELECT COUNT(*) FROM contact WHERE id = ?', [$c->getId()]),
    (int) $db->fetchOne('SELECT COUNT(*) FROM debtor_profile WHERE contact_id = ?', [$c->getId()]),
    (int) $db->fetchOne('SELECT COUNT(*) FROM contact_address WHERE contact_id = ?', [$c->getId()]),
    (int) $db->fetchOne('SELECT COUNT(*) FROM invoice WHERE contact_id = ?', [$c->getId()]),
];

// CU1: an empty debtor (profile, address, no document) — deleted with its profile; the customer number range unchanged.
$cuFree      = $cuContact('CU Ohne Beleg AG');
$cuFreeRows  = $cuRows($cuFree);
$cuRangeFrom = $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'customer'");
$cuFreeOut   = $cuDelete($cuFree);
check('CU1 debtorConfig registers contactUsage → DebtorContactUsage; a debtor WITHOUT a document has no blocker and is deleted — its debtor profile and its address link with it, the customer number range not lowered',
    (DI::getModuleManager()->getModuleConfig('debtor')?->get('contactUsage') ?? []) === [\Z77\Module\Debtor\Usage\DebtorContactUsage::class]
    && $cuFreeRows === [1, 1, 1, 0] && $cuFreeOut === null && $cuRows($cuFree) === [0, 0, 0, 0]
    && $db->fetchOne("SELECT last_number FROM number_range WHERE name = 'customer'") === $cuRangeFrom,
    json_encode([$cuFreeRows, $cuFreeOut?->reasons, $cuRows($cuFree), $cuRangeFrom]));

// CU2: a debtor with a DRAFT invoice — refused, nothing written.
$cuDocs    = $cuContact('CU Mit Beleg AG');
$cuDraft   = $service($wireDi())->invoice(InvoiceDraft::invoice((int) $cuDocs->getId(), day('2026-12-02'), day('2026-12-02'), 'CHF', [
    LineDraft::service('Stunden', '1.000', 'h', chf('100.00'), 'UN', '3400'),
], paymentTermsCode: 'net-30'));
$cuBefore  = $cuRows($cuDocs);
$cuRefused = $cuDelete($cuDocs);
$cuBlocked = $cuUsages()->blockers($wireDi(), (int) $cuDocs->getId());
check('CU2 a debtor with a DRAFT invoice: blockers «Hat Rechnungen»; ContactService::delete() refuses with ContactInUseException (the sentence names the reason) — the contact, its profile, its address and its document stay',
    $cuDraft->getId() !== null && $cuBefore === [1, 1, 1, 1] && in_array(\Z77\Module\Debtor\Usage\DebtorContactUsage::REASON, $cuBlocked, true)
    && $cuRefused !== null && $cuRefused->reasons === $cuBlocked && str_contains($cuRefused->sentence(), 'Hat Rechnungen')
    && $cuRows($cuDocs) === $cuBefore,
    json_encode([$cuBefore, $cuBlocked, $cuRefused?->reasons, $cuRows($cuDocs)]));

// CU3: the race path — release() reached although a document exists (it came after the blocker check): debtor's
// profile delete counts the documents again under its lock and refuses; the provider answers as a ContactInUseException.
$cuEm   = $wireDi();
$cuRace = caught(fn() => (new \Z77\Module\Debtor\Usage\DebtorContactUsage())->release($cuEm, $cuEm->getRepository(Contact::class)->find($cuDocs->getId())), \Z77\Module\Contact\Services\ContactInUseException::class);
check('CU3 DebtorContactUsage::release() on a debtor WITH a document (the race behind the blocker check): ContactInUseException «Hat Rechnungen» (the profile\'s own refusal as previous) — the profile stays',
    $cuRace !== null && $cuRace->reasons === [\Z77\Module\Debtor\Usage\DebtorContactUsage::REASON]
    && $cuRace->getPrevious() instanceof \Z77\Module\Debtor\Services\DebtorProfileInUseException
    && $cuRows($cuDocs) === $cuBefore,
    json_encode([$cuRace?->reasons, $cuRace?->getPrevious() === null ? null : $cuRace->getPrevious()::class, $cuRows($cuDocs)]));

// ── result ───────────────────────────────────────────────────────────────

echo "\n{$pass} passed, {$fail} failed" . ($fromSection !== null ? " (section {$fromSection} from its checkpoint)" : '') . "\n";
exit($fail === 0 ? 0 : 1);
