<?php

/**
 * module-mailing harness (CLI) — the mail outbox and its sending job (step 2
 * of the mail plan, owner decisions 2026-10-22) against a REAL MariaDB
 * (ADR-039 decision 16), throwaway schema per run, created by the module's
 * own MIGRATION through the `z77-db` application (never `SchemaTool`).
 *
 * What is load-bearing here:
 *
 *   - (A) `migrate` creates `mail_outbox` (utf8mb4_unicode_ci / InnoDB,
 *     MEDIUMTEXT html, the four indexes, no foreign key); a second
 *     `migrate` is a no-op and `diff` reports NO change;
 *   - (B) the settings: the defaults are the module config's, a project's
 *     `outboxConfig.inc.php` records only its deviation, values clamp;
 *   - (C) the attachment-provider registry: `type:id`, bad declarations
 *     refused naming the origin, a project's extension file counts;
 *   - (D) queueing: every `Message` rule asked before anything is written,
 *     a batch is all-or-nothing under ONE batch id, the job is queued once,
 *     a template is rendered into the shared layout at queue time;
 *   - (E) the job slice with a fake transport: 10 per slice, `again` with
 *     notBefore 61 (the window frees) while mails wait, `done` when the outbox is empty, the
 *     sender from the mail config, the text half derived;
 *   - (F) retries: 5 / 15 min backoff, failed after maxAttempts, a mail that
 *     can never be sent fails at once, an interrupted `sending` row fails
 *     with the question, an unconfigured mailer burns no attempt;
 *   - (G) attachments resolved at send time through a provider, a throwing
 *     provider is a retry;
 *   - (H) cancel / retry are conditional transitions;
 *   - (I) the screen through host doubles: the list, the bands, the menu
 *     items by state, the window with the sandboxed iframe — no raw mail
 *     HTML in the backend page (Rule 7);
 *   - (J) the dashboard entries; (K) access, registration, navigation seed;
 *     (L) the developer path (FileTransport); (M) source guards;
 *   - (P) inside a unit of work already marked rollback-only every transition
 *     refuses before any statement (DOCTRINE-TX-008), the outer run() still
 *     rolls back, the next unit of work and the job outside one are unchanged.
 *   - (Q) List-Unsubscribe: the Message rule, both headers when set and none
 *     when unset, problems() (https, canonical host, length), the sent mail;
 *   - (R) cancelWaiting(): the queued rows of exactly the given sources;
 *   - (U) retry vetoes (MAILING-RETRY-VETO-001): the module that queued a failed
 *     mail may refuse «Erneut senden» for its source prefix (the newsletter: an
 *     address now on its suppression list); other prefixes are untouched;
 *   - (S) a 5xx to RCPT TO / the end of DATA fails at once, a 535 at AUTH
 *     keeps the retries — over the wire against a scripted SMTP child process
 *     (MAILING-CLASSIFY-001);
 *   - (T) the throttle is a sliding window over the SENT mails
 *     (MAILING-THROTTLE-001): a fresh entry after the outbox emptied waits for
 *     the window, a refilling caller never gets more than batchSize per
 *     pauseSeconds, a lone mail with room goes out at once, pauseSeconds 0 is
 *     unchanged, retries keep their backoff and respect the window.
 *
 * Run: php tests/module-mailing.php
 * Needs vendor/ with Doctrine, a reachable MariaDB, credentials in
 * `%USERPROFILE%\.z77\mariadb.txt` or Z77_TEST_DB_*. Nothing is written into
 * the repository; the schema `z77test_<random>` and the temp installation are
 * removed at the end.
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "module-mailing: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $autoload;
require_once __DIR__ . '/../packages/kernel/core/src/autoload/prod/php/Helper.php';

use Doctrine\DBAL\DriverManager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Z77\Core\Config\AuthRole;
use Z77\Core\DI;
use Z77\Core\Libraries\CacheManager;
use Z77\Core\Libraries\ConfigManager;
use Z77\Core\Libraries\FileFinder;
use Z77\Core\Services\I18n;
use Z77\Core\Services\ModuleManager;
use Z77\Module\Mailing\Attachments\AttachmentProvider;
use Z77\Module\Mailing\Attachments\AttachmentProviders;
use Z77\Module\Mailing\Attachments\AttachmentReference;
use Z77\Module\Mailing\Dashboard\MailingDashboard;
use Z77\Module\Mailing\Entities\OutboxMail;
use Z77\Module\Mailing\Jobs\MailOutboxJob;
use Z77\Module\Mailing\Outbox\InvalidOutboxMailException;
use Z77\Module\Mailing\Outbox\OutboxDraft;
use Z77\Module\Mailing\Outbox\OutboxSender;
use Z77\Module\Mailing\Outbox\OutboxService;
use Z77\Module\Mailing\Outbox\OutboxSettings;
use Z77\Module\Mailing\Outbox\OutboxStateException;
use Z77\Module\Mailing\Repositories\OutboxMailRepository;
use Z77\Module\Mailing\Ui\OutboxControllerTrait;
use Z77\Module\Mailing\Ui\OutboxLayout;
use Z77\Module\Mailing\Ui\OutboxListing;
use Z77\Persistence\Doctrine\Bootstrap as DoctrineBootstrap;
use Z77\Persistence\Doctrine\Console\MigrationDirectories;
use Z77\Persistence\Doctrine\Console\MigrationsApplication;
use Z77\Persistence\Resolver\DataSourceResolver;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Auth\AuthUser;
use Z77\Shared\Dashboard\Severity;
use Z77\Shared\Jobs\JobContext;
use Z77\Shared\Jobs\JobQueue;
use Z77\Shared\Mail\Attachment;
use Z77\Shared\Mail\EmailService;
use Z77\Shared\Mail\Mailer;
use Z77\Shared\Mail\MailTransport;
use Z77\Shared\Services\AuthService;
use Z77\Shared\Libraries\Convention\Naming;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? "\n       got: {$got}" : '') . "\n"; }
}

/** Runs $fn and returns the exception when it throws $class, null otherwise. */
function caught(callable $fn, string $class): ?\Throwable
{
    try { $fn(); } catch (\Throwable $e) { return $e instanceof $class ? $e : null; }
    return null;
}

// ── doubles ──────────────────────────────────────────────────────────────

/** Records what would have gone over the wire; fails while $failWith is set. */
final class FakeTransport implements MailTransport
{
    /** @var list<array{sender:string,recipients:list<string>,data:string}> */
    public array $sent = [];
    public ?string $failWith = null;

    public function send(string $sender, array $recipients, string $data): void
    {
        if ($this->failWith !== null) {
            throw new \RuntimeException($this->failWith);
        }
        $this->sent[] = ['sender' => $sender, 'recipients' => $recipients, 'data' => $data];
    }
}

/** An attachment provider as module-debtor will register one: `test-pdf:<n>`. */
final class TestPdfAttachment implements AttachmentProvider
{
    public static int $resolved = 0;
    public static bool $broken  = false;

    public function accepts(string $id): bool
    {
        return ctype_digit($id) && (int) $id < 900;
    }

    public function resolve(string $id): Attachment
    {
        if (self::$broken) {
            throw new \RuntimeException('PDF renderer unavailable');
        }
        self::$resolved++;

        return new Attachment("Beleg {$id}.pdf", 'application/pdf', "%PDF-1.4 test {$id}");
    }
}

final class NotAProvider {}

/** A retry veto as module-newsletter registers one for `newsletter`: refuses the listed addresses. */
final class TestSuppressedVeto implements \Z77\Module\Mailing\Outbox\RetryVeto
{
    /** @var list<string> */
    public static array $suppressed = [];

    public function refusal(OutboxMail $mail): ?string
    {
        return in_array($mail->getRecipientEmail(), self::$suppressed, true)
            ? "Nicht erneut gesendet: «{$mail->getRecipientEmail()}» steht auf der Sperrliste."
            : null;
    }
}

/** The inline image `logo` as module-mandator registers one — the file is whatever the check sets. */
final class TestLogo implements \Z77\Shared\Mail\InlineImageSource
{
    public static string $path = '';

    public function image(): ?\Z77\Shared\Mail\InlineImage
    {
        return \Z77\Shared\Mail\InlineImage::fromFile(self::$path, 'Muster AG');
    }
}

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
    fwrite(STDERR, "module-mailing: no database password — %USERPROFILE%\\.z77\\mariadb.txt or Z77_TEST_DB_PASSWORD.\n");
    exit(2);
}

// ── throwaway schema (deliberately NOT in our collation) and installation ─

$dbName = 'z77test_' . bin2hex(random_bytes(4));
$admin  = DriverManager::getConnection([
    'driver' => 'pdo_mysql', 'host' => $credentials['host'],
    'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$admin->executeStatement("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-module-mailing-' . getmypid();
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

$root     = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$package  = $root . '/packages/module-mailing';
$override = $base . '/override/module/mailing';
$write('config/vendor/fileFinder.inc.php', '<?php return ' . var_export([
    'resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'],
    'namespaces'  => [
        'Z77\\Module\\Mailing\\' => ['sourcePaths' => [$override, $package]],
        'Z77\\Shared\\'          => ['sourcePaths' => [$root . '/packages/kernel/shared']],
    ],
], true) . ';');
$write('config/vendor/moduleManager.inc.php', '<?php return ' . var_export([
    'modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'mailing', 'modules' => ['mailing' => []],
], true) . ';');
$write('config/systemConfig.inc.php', "<?php return ['canonicalBaseUrl' => '', 'baseCurrency' => 'CHF'];");
$write('config/i18n.inc.php', "<?php return ['defaultLanguage' => 'de', 'languages' => ['de']];");
$write('config/client/database.inc.php', '<?php return ' . var_export([
    'host' => $credentials['host'], 'port' => null, 'name' => $dbName,
    'user' => $credentials['user'], 'password' => $credentials['password'],
], true) . ';');
// A body template of a project, found override-first like any mail template.
$write('override/module/mailing/res/view/templates/emails/outboxTest.tpl.php',
    "<p>Guten Tag <?= e(\$name) ?></p>\n<p><a href=\"https://example.ch/offer\">Zum Angebot</a></p>\n");

/** The DI wiring Bootstrap::__construct() + pullUpServices() do, reduced to what the drivers and the CLI read. Calling it again is the «fresh request». */
$wireDi = static function () use ($base): UnifiedEntityManager {
    DI::getInstance(true)
        ->set('CacheManager', CacheManager::class, true)
        ->set('FileFinder', fn($c) => new FileFinder($c->get('CacheManager')), true)
        ->set('ConfigManager', fn($c) => new ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
        ->set('ModuleManager', fn($c) => new ModuleManager($c->get('ConfigManager')), true)
        ->set('I18n', fn($c) => new I18n($c->get('ConfigManager')), true)
        ->set('DataSourceResolver', fn() => new DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']), true)
        ->set('UnifiedEntityManager', fn($c) => new UnifiedEntityManager($c->get('DataSourceResolver')), true)
        ->set('EmailService', fn() => new EmailService(), true)
        ->set('AuthService', fn() => new class {
            public function getCurrentUser(): AuthUser { return new AuthUser(['id' => '7', 'user_name' => 'max.muster', 'roles' => [AuthRole::ADMIN], 'realm' => AuthUser::REALM_BACKEND]); }
        }, true)
    ;
    DI::getCacheManager()->setCacheDir($base . '/var/cache');

    return DI::getUnifiedEntityManager();
};
$em = $wireDi();

$db = DriverManager::getConnection(['driver' => 'pdo_mysql', 'dbname' => $dbName] + [
    'host' => $credentials['host'], 'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$tables = fn() => array_map('strtolower', $db->createSchemaManager()->listTableNames());
$count  = fn(string $where = '1=1') => (int) $db->fetchOne("SELECT COUNT(*) FROM mail_outbox WHERE {$where}");
$ts     = fn(string $modify) => (new DateTimeImmutable($modify))->format('Y-m-d H:i:s');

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

// ── A. the migration ─────────────────────────────────────────────────────

echo "A. Migration (z77-db migrate on an empty database)\n";
$config = DI::getModuleManager()->getModuleConfig('mailing');
check('A0 the module config announces exactly ONE Doctrine entity, no routes, no view area', $config?->get('doctrineEntities') === [OutboxMail::class]
    && $config->get('viewArea') === false && !$config->has('defaultGroup'));
$dirs = MigrationDirectories::collect(DI::getModuleManager(), DI::getFileFinder());
check('A1 the module\'s res/migrations is collected under Z77\\Module\\Mailing\\Migrations', ($dirs['Z77\\Module\\Mailing\\Migrations'] ?? '') === $package . '/res/migrations');
check('A2 the database is empty', $tables() === []);
[$code, $out] = $run(['command' => 'migrate']);
check('A3 migrate exits 0' . ($code !== 0 ? " — got {$code}: " . trim($out) : ''), $code === 0);
$executed = $db->fetchFirstColumn('SELECT version FROM schema_migration');
check('A4 Version20261022170000 ran', in_array('Z77\\Module\\Mailing\\Migrations\\Version20261022170000', $executed, true), implode(', ', $executed));
check('A4b Version20261023100000 ran (the sender identity, 2026-10-23)', in_array('Z77\\Module\\Mailing\\Migrations\\Version20261023100000', $executed, true), implode(', ', $executed));
check('A4c Version20261204100000 (list_unsubscribe) and Version20261204110000 (intended_recipient) ran (ADR-062 decision 12)',
    in_array('Z77\\Module\\Mailing\\Migrations\\Version20261204100000', $executed, true) && in_array('Z77\\Module\\Mailing\\Migrations\\Version20261204110000', $executed, true), implode(', ', $executed));
check('A4d Version20261205100000 ran (the index of the throttle\'s sliding window, MAILING-THROTTLE-001)', in_array('Z77\\Module\\Mailing\\Migrations\\Version20261205100000', $executed, true), implode(', ', $executed));
$info = $db->fetchAssociative('SELECT ENGINE, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$dbName, 'mail_outbox']);
check('A5 mail_outbox is utf8mb4_unicode_ci and InnoDB although the database default is general_ci',
    ($info['TABLE_COLLATION'] ?? '') === 'utf8mb4_unicode_ci' && ($info['ENGINE'] ?? '') === 'InnoDB');
$types = $db->fetchAllKeyValue('SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$dbName, 'mail_outbox']);
check('A6 html_body MEDIUMTEXT, text_body / attachments TEXT, recipient_email VARCHAR(254), the delivery columns',
    ($types['html_body'] ?? '') === 'mediumtext' && ($types['text_body'] ?? '') === 'text' && ($types['attachments'] ?? '') === 'text'
    && ($types['recipient_email'] ?? '') === 'varchar(254)' && isset($types['next_attempt_at'], $types['sent_at'], $types['last_error'], $types['attempts'], $types['batch_id'], $types['source'], $types['language'], $types['reply_to'], $types['template']),
    json_encode($types));
$indexes = $db->fetchFirstColumn('SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY INDEX_NAME', [$dbName, 'mail_outbox']);
check('A7 the four indexes (state+due, batch, source, state+sent — the throttle\'s window) and the primary key', $indexes === ['idx_mail_outbox_batch', 'idx_mail_outbox_source', 'idx_mail_outbox_state_due', 'idx_mail_outbox_state_sent', 'PRIMARY'], implode(', ', $indexes));
$fks = $db->fetchFirstColumn('SELECT REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL', [$dbName, 'mail_outbox']);
check('A8 NO foreign key — the source reference is opaque', $fks === []);
[$code, $out] = $run(['command' => 'migrate']);
check('A9 a second migrate is a no-op', $code === 0 && str_contains($out, 'Already at the latest version'));
[$code, $out] = $run(['command' => 'diff', '--namespace' => 'Z77\\Module\\Mailing\\Migrations']);
check('A10 diff after migrate reports NO change — mapping and migration agree', $code !== 0 && str_contains($out, 'No changes detected') && count(glob($package . '/res/migrations/Version*.php')) === 5, trim($out));
check('A11 the migrations are expand-only: no DROP outside down()', (function () use ($package): bool {
    foreach (glob($package . '/res/migrations/Version*.php') as $file) {
        $s = (string) file_get_contents($file);
        if (substr_count(substr($s, 0, (int) strpos($s, 'function down')), 'DROP') !== 0) { return false; }
    }
    return true;
})());
check('A12 the sender columns (2026-10-23): sender_user_id INT NULL, sender_name VARCHAR(190) and sender_email VARCHAR(254) NOT NULL',
    (function () use ($db, $dbName): bool {
        $c = $db->fetchAllAssociativeIndexed('SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME LIKE ?', [$dbName, 'mail_outbox', 'sender%']);
        return ($c['sender_user_id']['IS_NULLABLE'] ?? '') === 'YES' && str_starts_with((string) ($c['sender_user_id']['COLUMN_TYPE'] ?? ''), 'int')
            && ($c['sender_name']['COLUMN_TYPE'] ?? '') === 'varchar(190)' && ($c['sender_name']['IS_NULLABLE'] ?? '') === 'NO'
            && ($c['sender_email']['COLUMN_TYPE'] ?? '') === 'varchar(254)' && ($c['sender_email']['IS_NULLABLE'] ?? '') === 'NO';
    })());
check('A13 list_unsubscribe VARCHAR(500) and intended_recipient VARCHAR(254), both NOT NULL DEFAULT \'\' (an older release keeps queueing)',
    (function () use ($db, $dbName): bool {
        $c = $db->fetchAllAssociativeIndexed('SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME IN (?, ?)', [$dbName, 'mail_outbox', 'list_unsubscribe', 'intended_recipient']);
        return ($c['list_unsubscribe']['COLUMN_TYPE'] ?? '') === 'varchar(500)' && ($c['list_unsubscribe']['IS_NULLABLE'] ?? '') === 'NO' && ($c['list_unsubscribe']['COLUMN_DEFAULT'] ?? '') === "''"
            && ($c['intended_recipient']['COLUMN_TYPE'] ?? '') === 'varchar(254)' && ($c['intended_recipient']['IS_NULLABLE'] ?? '') === 'NO' && ($c['intended_recipient']['COLUMN_DEFAULT'] ?? '') === "''";
    })());

// ── B. settings ──────────────────────────────────────────────────────────

echo "B. Settings (one place, a project's deviation only)\n";
$s = OutboxSettings::fromModules(DI::getModuleManager());
check('B1 the defaults come from mailingConfig → outbox: 10 per slice, 60 s pause, 3 attempts, 5 / 15 / 60 min',
    $s->batchSize === 10 && $s->pauseSeconds === 60 && $s->maxAttempts === 3 && $s->retryMinutes === [5, 15, 60]
    && $config->get('outbox') === OutboxSettings::DEFAULTS);
$write('override/module/mailing/src/App/Config/outboxConfig.inc.php', "<?php return ['batchSize' => 20];");
$em = $wireDi();
$s =OutboxSettings::fromModules(DI::getModuleManager());
check('B2 a project\'s outboxConfig.inc.php records only the deviation, the rest stays as shipped', $s->batchSize === 20 && $s->pauseSeconds === 60 && $s->maxAttempts === 3);
@unlink($override . '/src/App/Config/outboxConfig.inc.php');
$em = $wireDi();
$c = OutboxSettings::fromArray(['batchSize' => 0, 'pauseSeconds' => -5, 'maxAttempts' => 99, 'retryMinutes' => ['x', 0]]);
check('B3 values clamp instead of stopping the mail (batch ≥ 1, pause ≥ 0, attempts ≤ 20, a minute ≥ 1)', $c->batchSize === 1 && $c->pauseSeconds === 0 && $c->maxAttempts === 20 && $c->retryMinutes === [1]);
$d = new OutboxSettings();
check('B4 retryDelaySeconds(): 5 min after the 1st failure, 15 after the 2nd, 60 after the 3rd, the last repeats',
    $d->retryDelaySeconds(1) === 300 && $d->retryDelaySeconds(2) === 900 && $d->retryDelaySeconds(3) === 3600 && $d->retryDelaySeconds(7) === 3600);
check('B5 rateText(): the pace in German from the same values — what a send action tells after queueing (owner 2026-10-23)',
    $d->rateText() === '10 pro Minute' && (new OutboxSettings(20, 300))->rateText() === '20 alle 5 Minuten'
    && (new OutboxSettings(5, 30))->rateText() === '5 alle 30 Sekunden' && (new OutboxSettings(50, 0))->rateText() === '50 je Durchgang');

// ── C. attachment providers ──────────────────────────────────────────────

echo "C. Attachment-provider registry\n";
$r = AttachmentReference::parse('invoice-pdf:123');
check('C1 a reference is type:id', $r->type === 'invoice-pdf' && $r->id === '123' && (string) $r === 'invoice-pdf:123');
check('C2 a malformed reference is refused (no type, upper case, whitespace, empty id)',
    caught(fn() => AttachmentReference::parse('123'), \InvalidArgumentException::class) !== null
    && caught(fn() => AttachmentReference::parse('Invoice:1'), \InvalidArgumentException::class) !== null
    && caught(fn() => AttachmentReference::parse('invoice-pdf:1 2'), \InvalidArgumentException::class) !== null
    && caught(fn() => AttachmentReference::parse('invoice-pdf:'), \InvalidArgumentException::class) !== null);
check('C3 bad declarations fail at registration naming the problem: a list, a missing class, not a provider',
    str_contains((string) caught(fn() => new AttachmentProviders([TestPdfAttachment::class]), \RuntimeException::class)?->getMessage(), 'type =>')
    && str_contains((string) caught(fn() => new AttachmentProviders(['x-pdf' => 'Nope\\Missing']), \RuntimeException::class)?->getMessage(), 'non-existent')
    && str_contains((string) caught(fn() => new AttachmentProviders(['x-pdf' => NotAProvider::class]), \RuntimeException::class)?->getMessage(), 'does not implement')
    && str_contains((string) caught(fn() => new AttachmentProviders(['X_PDF' => TestPdfAttachment::class]), \RuntimeException::class)?->getMessage(), 'kebab'));
$providers = new AttachmentProviders(['test-pdf' => TestPdfAttachment::class]);
check('C4 refusal(): null for a known type and an accepted id; German reasons otherwise',
    $providers->refusal('test-pdf:12') === null && str_contains((string) $providers->refusal('other:1'), 'kein Modul')
    && str_contains((string) $providers->refusal('test-pdf:999'), 'nicht gefunden') && str_contains((string) $providers->refusal('nonsense'), 'keine gültige'));
check('C5 the module itself registers no type; fromModules() is empty', AttachmentProviders::fromModules(DI::getModuleManager())->types() === []);
$write('override/module/mailing/src/App/Config/mailAttachmentsConfig.inc.php', '<?php return [\'test-pdf\' => \\TestPdfAttachment::class];');
$em = $wireDi();
check('C6 a project\'s mailAttachmentsConfig.inc.php adds a type without copying a module config', AttachmentProviders::fromModules(DI::getModuleManager())->types() === ['test-pdf']);
@unlink($override . '/src/App/Config/mailAttachmentsConfig.inc.php');
$em = $wireDi();
// Step 3 of the mail plan (2026-10-22): module-debtor registers the booked document's PDF.
$debtorDeclared = (require $root . '/packages/module-debtor/src/App/Config/debtorConfig.inc.php')['mailAttachments'] ?? null;
$debtorRegistry = is_array($debtorDeclared) ? new AttachmentProviders($debtorDeclared) : null;
check('C7 module-debtor declares the types `invoice-pdf` and `dunning-pdf` (the dunning notice, owner 2026-11-13) under mailAttachments — providers the registry accepts (implement AttachmentProvider, no-arg constructor); module-mailing names no document module',
    $debtorRegistry?->types() === ['invoice-pdf', 'dunning-pdf'] && ($debtorDeclared['invoice-pdf'] ?? '') === 'Z77\\Module\\Debtor\\Mail\\InvoicePdfAttachment'
    && ($debtorDeclared['dunning-pdf'] ?? '') === 'Z77\\Module\\Debtor\\Mail\\DunningPdfAttachment'
    && !str_contains(implode('', array_map('file_get_contents', glob($package . '/src/*/*.php'))), 'Module\\Debtor')
    && !str_contains(implode('', array_map('file_get_contents', glob($package . '/src/*/*.php'))), 'Module\\Order'));
// The order's PDFs (owner 2026-11-13): module-order registers ONE provider for its three documents.
$orderDeclared = (require $root . '/packages/module-order/src/App/Config/orderConfig.inc.php')['mailAttachments'] ?? null;
$orderRegistry = is_array($orderDeclared) ? new AttachmentProviders($orderDeclared) : null;
check('C7b module-order declares the type `order-pdf` (quote, order confirmation, delivery note — `order-pdf:<id>@<kind>~v<version>`, ORDER-MAIL-002) under mailAttachments; the outbox accepts the reference shape',
    $orderRegistry?->types() === ['order-pdf'] && ($orderDeclared['order-pdf'] ?? '') === 'Z77\\Module\\Order\\Mail\\OrderPdfAttachment'
    && (string) \Z77\Module\Mailing\Attachments\AttachmentReference::parse('order-pdf:12@order-confirmation') === 'order-pdf:12@order-confirmation'
    && (string) \Z77\Module\Mailing\Attachments\AttachmentReference::parse('order-pdf:12@quote~v7') === 'order-pdf:12@quote~v7');

// ── D. queueing ──────────────────────────────────────────────────────────

echo "D. Queueing (validation, batch, job, template)\n";
$jobs    = new JobQueue($em);
$service = new OutboxService($em, $providers, DI::getEmailService(), $jobs);
$ok      = OutboxDraft::html('anna@example.ch', 'Herbstangebot', '<p>Hallo</p>', 'Anna Beispiel');
$problems = fn(OutboxDraft $d) => $service->problems($d);
check('D1 a valid draft has no problem', $problems($ok) === []);
check('D2 the Message rules are asked before anything is stored: address syntax, CR/LF in subject and name, empty subject, no content, Reply-To, language, source',
    $problems($ok->to('not-an-address')) === ['Ungültige Empfängeradresse «not-an-address».']
    && $problems($ok->to('')) === ['Empfängeradresse fehlt.']
    && $problems(OutboxDraft::html('a@example.ch', "Hi\r\nBcc: x@evil.test", '<p>x</p>')) === ['Betreff darf keinen Zeilenumbruch enthalten.']
    && $problems($ok->to('a@example.ch', "Max\nBcc: x@evil.test")) === ['Empfängername darf keinen Zeilenumbruch enthalten.']
    && $problems(OutboxDraft::html('a@example.ch', '  ', '<p>x</p>')) === ['Betreff fehlt.']
    && $problems(OutboxDraft::html('a@example.ch', 'Leer', '   ')) === ['Die E-Mail hat keinen Inhalt.']
    && $problems($ok->withReplyTo('nope')) === ['Ungültige Antwortadresse (Reply-To) «nope».']
    && $problems($ok->withLanguage('deutsch')) === ['Ungültige Sprache «deutsch».']
    && $problems($ok->withSource("invoice:1\n")) === ['Ungültige Quellenangabe.'],
    json_encode([$problems($ok->to('not-an-address')), $problems(OutboxDraft::html('a@example.ch', "Hi\r\nBcc: x@evil.test", '<p>x</p>'))], JSON_UNESCAPED_UNICODE));
check('D3 attachments: an unknown type and an id the provider does not accept are refused at queue time',
    $problems($ok->withAttachments(['other-pdf:1'])) !== [] && $problems($ok->withAttachments(['test-pdf:950'])) !== [] && $problems($ok->withAttachments(['test-pdf:1'])) === []);
$e = caught(fn() => $service->queueBatch([$ok, $ok->to('b@example.ch'), $ok->to('broken')], 'max.muster'), InvalidOutboxMailException::class);
check('D4 a batch is all-or-nothing: one bad draft (index 2) refuses the batch, nothing written, no job queued',
    $e !== null && array_keys($e->errors) === [2] && str_starts_with($e->getMessage(), 'Mail 3: ') && $count() === 0 && !$jobs->hasOpenEntry(OutboxService::JOB_KEY));
$batch = $service->queueBatch([$ok, $ok->to('b@example.ch', 'Bea')->withSource('newsletter:5')], 'max.muster');
$em = $wireDi();
check('D5 a valid batch: two queued rows, ONE batch id of 32 hex, due now, created_by the actor, attempts 0',
    count($batch) === 2 && $count("state = 'queued'") === 2 && (int) $db->fetchOne('SELECT COUNT(DISTINCT batch_id) FROM mail_outbox') === 1
    && preg_match('/^[0-9a-f]{32}$/', $batch[0]->getBatchId()) === 1 && $batch[0]->getBatchId() === $batch[1]->getBatchId()
    && $count("created_by = 'max.muster' AND attempts = 0 AND next_attempt_at IS NOT NULL") === 2 && $batch[1]->getSource() === 'newsletter:5');
check('D6 … and the job is queued exactly once (a second batch adds no second entry)', (function () use ($service, $ok, $jobs): bool {
    $open1 = $jobs->hasOpenEntry(OutboxService::JOB_KEY);
    $service->queue($ok->to('c@example.ch'), 'max.muster');
    $entries = array_filter($jobs->all(), fn($r) => $r->getJobKey() === OutboxService::JOB_KEY);
    return $open1 && count($entries) === 1 && reset($entries)->getCreatedBy() === 'max.muster';
})());
$tpl = $service->queue(OutboxDraft::template('d@example.ch', 'Ihr Angebot', 'emails/outboxTest', 'Z77\\Module\\Mailing', ['name' => '<Anna & Co>'])->withLanguage('de'), 'max.muster');
check('D7 a template draft is rendered AT QUEUE TIME into the shared emails/layout (override-first), the context escaped; the reference kept',
    str_contains($tpl->getHtmlBody(), '<!DOCTYPE html>') && str_contains($tpl->getHtmlBody(), 'Guten Tag &lt;Anna &amp; Co&gt;') && str_contains($tpl->getHtmlBody(), '<title>Ihr Angebot</title>')
    && $tpl->getTemplate() === 'Z77\\Module\\Mailing:emails/outboxTest' && $tpl->getTextBody() === '' && $tpl->getLanguage() === 'de');
$txt = $service->queue(OutboxDraft::text('e@example.ch', 'Nur Text', "Zeile 1\nZeile 2"), 'max.muster');
check('D8 a text-only draft stores no HTML', $txt->getHtmlBody() === '' && $txt->getTextBody() === "Zeile 1\nZeile 2");
check('D9 the service never sends: nothing left the outbox state queued', $count("state <> 'queued'") === 0 && $count() === 5);
$db->executeStatement('DELETE FROM mail_outbox');

// ── E. the job slice ─────────────────────────────────────────────────────

echo "E. The job slice (fake transport)\n";
$em        = $wireDi();
$transport = new FakeTransport();
$mailer    = new Mailer($transport, 'outbox@example.ch', 'Z77 Test');
$settings  = new OutboxSettings();
$clockNow  = new \DateTimeImmutable();
$clock     = function () use (&$clockNow): \DateTimeImmutable { return $clockNow; };
$repo      = fn(): OutboxMailRepository => DI::getUnifiedEntityManager()->getRepository(OutboxMail::class);
$job       = function (?OutboxSettings $with = null, ?Mailer $withMailer = null) use (&$mailer, $settings, $providers, $clock, $repo): MailOutboxJob {
    $s = $with ?? $settings;
    return new MailOutboxJob(new OutboxSender($repo(), $providers, $withMailer ?? $mailer, $s, $clock), $repo(), $s, $clock);
};
$context = fn(?array $cursor = null, int $budget = 50) => new JobContext('mail-outbox', [], $cursor, 1, time() + $budget, new AuthUser(['id' => 'cron', 'user_name' => 'cron:mail-outbox', 'roles' => [AuthRole::CRON_JOB], 'realm' => AuthUser::REALM_CRON]));
$service   = new OutboxService(DI::getUnifiedEntityManager(), $providers, DI::getEmailService(), new JobQueue(DI::getUnifiedEntityManager()));
$drafts    = [];
for ($i = 1; $i <= 25; $i++) {
    $drafts[] = OutboxDraft::html("r{$i}@example.ch", 'Wochenpost', '<p>Hallo <strong>Nr. ' . $i . '</strong></p><p><a href="https://example.ch/x">Mehr</a></p>');
}
$service->queueBatch($drafts, 'max.muster');
// The rows were created «now»; the clock runs a second ahead so they are due.
$clockNow = new \DateTimeImmutable('+1 second');
$r1 = $job()->run($context());
// The window (MAILING-THROTTLE-001): sent_at holds whole seconds and rounds up — pauseSeconds + 1.
check('E1 the first slice sends exactly batchSize (10) and asks again when the window frees (pauseSeconds 60 + 1) — the old system\'s rhythm',
    count($transport->sent) === 10 && $r1->wantsMore() && $r1->getNotBefore() === 61 && $count("state = 'sent'") === 10 && $count("state = 'queued'") === 15,
    $r1->getNote() . ' / ' . $r1->getNotBefore());
check('E2 the cursor carries running totals only (state lives in mail_outbox)', $r1->getCursor() === ['sent' => 10, 'retry' => 0, 'failed' => 0] && str_contains($r1->getNote(), '10 sent'), json_encode($r1->getCursor()));
$first = $transport->sent[0];
check('E3 the sender is the mail config\'s identity (Mailer default From), the recipient the row\'s, longest-waiting first',
    $first['sender'] === 'outbox@example.ch' && $first['recipients'] === ['r1@example.ch'] && preg_match('/^From: .*<outbox@example\.ch>\r$/m', $first['data']) === 1,
    substr($first['data'], 0, 300));
check('E4 the text half is derived from the HTML at send time (multipart/alternative, the link kept)',
    str_contains($first['data'], 'multipart/alternative') && str_contains(quoted_printable_decode($first['data']), 'Mehr (https://example.ch/x)'));
$clockNow = $clockNow->modify('+61 seconds');   // the runner wakes the entry when the window has freed
$r2 = $job()->run($context($r1->getCursor()));
$clockNow = $clockNow->modify('+61 seconds');
$r3 = $job()->run($context($r2->getCursor()));
check('E5 slice 2 sends the next 10, slice 3 the last 5 and is DONE (the queue entry finishes)',
    count($transport->sent) === 25 && $r2->wantsMore() && $r3->isDone() && $count("state = 'sent'") === 25 && str_contains($r3->getNote(), 'outbox empty (total 25 sent'), $r3->getNote());
check('E6 every sent row: sent_at set, next_attempt_at cleared, attempts 1, no error', $count("state = 'sent' AND sent_at IS NOT NULL AND next_attempt_at IS NULL AND attempts = 1 AND last_error = ''") === 25);
$transport->sent = [];
$service->queueBatch([$drafts[0], $drafts[1], $drafts[2]], 'max.muster');
$clockNow = $clockNow->modify('+61 seconds');   // the clock only moves forward: slice 3 was sent at +122 s
$small = $job(new OutboxSettings(batchSize: 2, pauseSeconds: 30))->run($context());
check('E7 batchSize / pauseSeconds are honoured as configured (2 per slice, the window frees in 30 + 1 s)', count($transport->sent) === 2 && $small->wantsMore() && $small->getNotBefore() === 31, (string) $small->getNotBefore());
$noTime = $job()->run($context(null, 3));
check('E8 JobContext::hasTimeLeft() is asked before each mail: a slice without budget sends nothing; the window (10 / 60 s) has room, so the next pass goes on (notBefore 0)', count($transport->sent) === 2 && $noTime->wantsMore() && $noTime->getNotBefore() === 0, (string) $noTime->getNotBefore());
$job()->run($context());
$db->executeStatement('DELETE FROM mail_outbox');
$transport->sent = [];

// ── F. retries ───────────────────────────────────────────────────────────

echo "F. Retries, backoff, failed, interrupted, unconfigured\n";
$em = $wireDi();
$service->queue(OutboxDraft::html('retry@example.ch', 'Zustellung', '<p>x</p>'), 'max.muster');
$id = (int) $db->fetchOne("SELECT id FROM mail_outbox WHERE recipient_email = 'retry@example.ch'");
$transport->failWith = '451 4.7.1 Try again later';
$clockNow = new \DateTimeImmutable('+1 second');
$f1  = $job()->run($context());
$row = $db->fetchAssociative('SELECT * FROM mail_outbox WHERE id = ?', [$id]);
$due = strtotime($row['next_attempt_at']) - $clockNow->getTimestamp();
check('F1 a transport error: queued again, attempts 1, the error recorded, next attempt in 5 min', $row['state'] === 'queued' && (int) $row['attempts'] === 1
    && $row['last_error'] === '451 4.7.1 Try again later' && $due === 300, json_encode($row));
check('F2 … and the job waits for the retry, never longer than MAX_IDLE_WAIT (300 s), never shorter than the pause', $f1->wantsMore() && $f1->getNotBefore() >= 60 && $f1->getNotBefore() <= MailOutboxJob::MAX_IDLE_WAIT, (string) $f1->getNotBefore());
$f1b = $job()->run($context());
check('F3 before it is due the mail is not touched (a slice sends nothing)', (int) $db->fetchOne('SELECT attempts FROM mail_outbox WHERE id = ?', [$id]) === 1 && $f1b->wantsMore());
$clockNow = $clockNow->modify('+301 seconds');
$job()->run($context());
$row = $db->fetchAssociative('SELECT * FROM mail_outbox WHERE id = ?', [$id]);
check('F4 the 2nd failure waits 15 min', $row['state'] === 'queued' && (int) $row['attempts'] === 2 && strtotime($row['next_attempt_at']) - $clockNow->getTimestamp() === 900);
$clockNow = $clockNow->modify('+901 seconds');
$f3  = $job()->run($context());
$row = $db->fetchAssociative('SELECT * FROM mail_outbox WHERE id = ?', [$id]);
check('F5 the 3rd failure (maxAttempts 3) → failed, out of the queue; the job is done', $row['state'] === 'failed' && (int) $row['attempts'] === 3 && $row['next_attempt_at'] === null && $f3->isDone(), json_encode($row) . ' / ' . $f3->getNote());
$transport->failWith = null;
// A row written around the service (an import, a hand edit): an address Message refuses.
$db->executeStatement("INSERT INTO mail_outbox (created_at, created_by, recipient_email, recipient_name, reply_to, subject, html_body, text_body, template, language, attachments, source, batch_id, state, attempts, last_error, next_attempt_at)
    VALUES ('" . $ts('-1 minute') . "', 'x', 'kaputt', '', '', 'Kaputt', '<p>x</p>', '', '', '', '[]', '', 'b', 'queued', 0, '', '" . $ts('-1 minute') . "')");
$job()->run($context());
check('F6 a mail that can never be sent fails at once (attempt 1), not after three tries', $db->fetchOne("SELECT CONCAT(state, '/', attempts) FROM mail_outbox WHERE recipient_email = 'kaputt'") === 'failed/1'
    && str_starts_with((string) $db->fetchOne("SELECT last_error FROM mail_outbox WHERE recipient_email = 'kaputt'"), 'Nicht versendbar: Invalid e-mail address'));
$service->queue(OutboxDraft::html('lost@example.ch', 'Abgebrochen', '<p>x</p>'), 'max.muster');
$db->executeStatement("UPDATE mail_outbox SET state = 'sending' WHERE recipient_email = 'lost@example.ch'");
$transport->sent = [];
$job()->run($context());
check('F7 a row still «sending» at the start of a slice (its process died) is FAILED with the question — never re-sent unasked',
    $db->fetchOne("SELECT state FROM mail_outbox WHERE recipient_email = 'lost@example.ch'") === 'failed'
    && $db->fetchOne("SELECT last_error FROM mail_outbox WHERE recipient_email = 'lost@example.ch'") === MailOutboxJob::INTERRUPTED && $transport->sent === []);
$service->queue(OutboxDraft::html('wait@example.ch', 'Warten', '<p>x</p>'), 'max.muster');
$clockNow = new \DateTimeImmutable('+1 second');
$un = $job(null, new Mailer(null))->run($context());
check('F8 sending not configured: again in 900 s, the waiting mail untouched (no attempt burnt)', $un->wantsMore() && $un->getNotBefore() === MailOutboxJob::UNCONFIGURED_WAIT
    && $db->fetchOne("SELECT CONCAT(state, '/', attempts) FROM mail_outbox WHERE recipient_email = 'wait@example.ch'") === 'queued/0');
$job()->run($context());

// ── G. attachments ───────────────────────────────────────────────────────

echo "G. Attachments resolved at send time\n";
$transport->sent = [];
TestPdfAttachment::$resolved = 0;
$service->queue(OutboxDraft::html('doc@example.ch', 'Ihre Rechnung', '<p>Anbei</p>')->withAttachments(['test-pdf:42'])->withSource('invoice:42'), 'max.muster');
check('G1 queueing stores the reference only — the provider is not asked for bytes yet', TestPdfAttachment::$resolved === 0
    && $db->fetchOne("SELECT attachments FROM mail_outbox WHERE recipient_email = 'doc@example.ch'") === '["test-pdf:42"]');
$clockNow = new \DateTimeImmutable('+1 second');
$job()->run($context());
$data = $transport->sent[0]['data'] ?? '';
check('G2 the job resolves it through the provider: multipart/mixed with the PDF attached', TestPdfAttachment::$resolved === 1 && str_contains($data, 'multipart/mixed')
    && str_contains($data, 'filename="Beleg 42.pdf"') && str_contains($data, base64_encode('%PDF-1.4 test 42')));
TestPdfAttachment::$broken = true;
$service->queue(OutboxDraft::html('doc2@example.ch', 'Ihre Rechnung', '<p>Anbei</p>')->withAttachments(['test-pdf:43']), 'max.muster');
$clockNow = new \DateTimeImmutable('+1 second');
$job()->run($context());
check('G3 a provider that throws is a RETRY of that mail (attempts 1, its message as the error), not a lost mail',
    $db->fetchOne("SELECT CONCAT(state, '/', attempts, '/', last_error) FROM mail_outbox WHERE recipient_email = 'doc2@example.ch'") === 'queued/1/PDF renderer unavailable');
TestPdfAttachment::$broken = false;
$db->executeStatement("UPDATE mail_outbox SET next_attempt_at = '" . $ts('-1 minute') . "' WHERE recipient_email = 'doc2@example.ch'");
$clockNow = new \DateTimeImmutable('+1 second');
$job()->run($context());
check('G4 … and goes out once the provider is back', $db->fetchOne("SELECT state FROM mail_outbox WHERE recipient_email = 'doc2@example.ch'") === 'sent');

// ── H. cancel / retry ────────────────────────────────────────────────────

echo "H. Cancel and retry (conditional transitions)\n";
$em      = $wireDi();
$service = new OutboxService(DI::getUnifiedEntityManager(), $providers, DI::getEmailService(), new JobQueue(DI::getUnifiedEntityManager()));
$c       = $service->queue(OutboxDraft::html('cancel@example.ch', 'Storno', '<p>x</p>'), 'max.muster');
$cid     = (int) $c->getId();
check('H1 cancel() a waiting mail → cancelled, out of the queue', $service->cancel($cid)->getState() === 'cancelled' && $db->fetchOne('SELECT next_attempt_at FROM mail_outbox WHERE id = ?', [$cid]) === null);
check('H2 cancel() twice / of a sent mail is refused (OutboxStateException, German)', caught(fn() => $service->cancel($cid), OutboxStateException::class) !== null
    && str_contains((string) caught(fn() => $service->cancel((int) $db->fetchOne("SELECT id FROM mail_outbox WHERE state = 'sent' LIMIT 1")), OutboxStateException::class)?->getMessage(), 'wartende'));
$failedId = (int) $db->fetchOne("SELECT id FROM mail_outbox WHERE recipient_email = 'retry@example.ch'");
$again    = $service->retry($failedId, 'max.muster');
check('H3 retry() of a failed mail → queued, due now, a full new round (attempts 0), the last error still shown', $again->getState() === 'queued' && $again->getAttempts() === 0
    && $again->getLastError() === '451 4.7.1 Try again later' && $again->getNextAttemptAt() !== null);
check('H4 retry() of a queued mail is refused', caught(fn() => $service->retry($failedId, 'max.muster'), OutboxStateException::class) !== null);
$repoNow = $repo();
$c2      = $service->queue(OutboxDraft::html('race@example.ch', 'Rennen', '<p>x</p>'), 'max.muster');
$service->cancel((int) $c2->getId());
check('H5 the job cannot claim a mail cancelled after its id was read (the row\'s state is the lock)', !$repoNow->claim((int) $c2->getId(), new \DateTimeImmutable('+1 minute'))
    && (new OutboxSender($repoNow, $providers, $mailer, $settings))->send((int) $c2->getId(), new \DateTimeImmutable('+1 minute')) === OutboxSender::SKIPPED);
$clockNow = new \DateTimeImmutable('+1 second');
$job()->run($context());

// ── I. the screen ────────────────────────────────────────────────────────

echo "I. The screen — the fragment rendered through its trait with a host double\n";
$em = $wireDi();
$useRequest = function (array $get, ?array $post = null, bool $fetch = false, array $json = []): void {
    $GLOBALS['z77Json']  = $json;
    $GLOBALS['z77Get']   = $get;
    $GLOBALS['z77Post']  = $post ?? [];
    $GLOBALS['z77Fetch'] = $fetch;
    DI::getInstance()->set('Request', fn() => new class {
        public function getGetParameter(string $p): mixed { return $GLOBALS['z77Get'][$p] ?? null; }
        public function getPostParameters(): array { return $GLOBALS['z77Post']; }
        public function getJsonBody(): array { return $GLOBALS['z77Json']; }
        public function isPost(): bool { return $GLOBALS['z77Post'] !== []; }
        public function getMode(): \Z77\Core\Http\RequestMode { return $GLOBALS['z77Fetch'] ? \Z77\Core\Http\RequestMode::Fetch : \Z77\Core\Http\RequestMode::Page; }
    }, true);
};
$host = function () {
    return new class {
        use OutboxControllerTrait { listAction as public; actionsAction as public; detailAction as public; retryAction as public; cancelAction as public; startAction as public; }
        public array $context = [];
        public object $layoutManager;
        public object $messageService;
        public object $help;
        public ?string $redirectedTo = null;
        public ?string $error = null;
        public function __construct()
        {
            $this->layoutManager  = new class {
                public array $sections = [];
                public function addPartials(string $name, string $path, string $ns, string $section = 'main'): void { $this->sections[$section][] = $path . '/' . $name; }
                public function removeSection(string $section): void { unset($this->sections[$section]); $this->sections['removed'][] = $section; }
            };
            // The base controller's HelpService (ADR-048): records what the list attaches.
            $this->help = new class {
                public ?array $attached = null;
                public function attach(string $path, string $nameSpace, array $context = [], string $title = '', bool $toolbar = false): void { $this->attached = [$path, $nameSpace, $title, $toolbar]; }
            };
            $this->messageService = new class {
                public array $flashes = [];
                public function pushFlash(string $type, string $message): void { $this->flashes[] = [$type, $message]; }
                public function pushFlashAfterRedirect(string $type, string $message): void { $this->flashes[] = [$type, $message]; }
            };
        }
        protected function em() { return DI::getUnifiedEntityManager(); }
        protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
        protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
        protected function fetchError(string $text): \Z77\Core\Http\Response\FetchResponse { $this->error = $text; return (new \Z77\Core\Http\Response\FetchResponse())->setStatus('error'); }
        protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
    };
};
$renderer = new class([
    'Z77\\Module\\Mailing' => $package . '/res/view/templates/',
    'Z77\\Shared'          => $root . '/packages/kernel/shared/res/view/templates/',
]) {
    public function __construct(private array $dirs) {}
    public function partial(string $path, array $context = [], ?string $ns = null): string
    {
        $dir = $this->dirs[$ns ?? 'Z77\\Module\\Mailing'] ?? $this->dirs['Z77\\Module\\Mailing'];
        return (function (string $z77TplPath, array $z77TplContext) { extract($z77TplContext, EXTR_SKIP); ob_start(); require $z77TplPath; return ob_get_clean(); })->call($this, $dir . $path . '.tpl.php', $context);
    }
};
// The list's «Spalten» form carries the session token (partials/csrfField, list-columns C4): a CsrfService
// double — registered at each render, since $wireDi() resets the container (DI::set() never replaces).
$render   = function (string $tpl, array $context) use ($renderer): string {
    DI::getInstance()->set('CsrfService', fn() => new class { public function getToken(): string { return 'tok-outbox'; } }, true);
    return $renderer->partial("Backend/OutboxController/" . $tpl, $context);
};
$commands = fn($answer) => $answer instanceof \Z77\Core\Http\Response\FetchResponse ? (fn() => $this->commands)->call($answer) : [];

$layout = OutboxLayout::config();
check('I1 the layout pins the body to the fragment\'s listAction template in module-mailing', ($layout['levelElements']['body']['main'][0] ?? []) === ['nameSpace' => 'Z77\\Module\\Mailing', 'path' => 'Backend/OutboxController', 'name' => 'listAction']);
// Fixtures for the screen: one of each state, a hostile subject and body.
$db->executeStatement('DELETE FROM mail_outbox');
$hostile = $service->queue(OutboxDraft::html('evil@example.ch', 'Hallo <b>fett</b> & "zitiert"', '<p>Hi</p><script>alert(1)</script><img src="https://tracker.test/p.gif">', 'Eve <x>'), 'max.muster');
$db->executeStatement("UPDATE mail_outbox SET state = 'failed', attempts = 3, last_error = '550 <mailbox> unknown', next_attempt_at = NULL WHERE id = ?", [$hostile->getId()]);
$queued  = $service->queue(OutboxDraft::html('q@example.ch', 'Wartet', '<p>q</p>')->withSource('newsletter:5'), 'max.muster');
$sent    = $service->queue(OutboxDraft::html('s@example.ch', 'Gesendet', '<p>s</p>'), 'max.muster');
$db->executeStatement("UPDATE mail_outbox SET state = 'sent', attempts = 1, sent_at = '" . $ts('now') . "', next_attempt_at = NULL WHERE id = ?", [$sent->getId()]);
$em = $wireDi();

$useRequest([]);
$h = $host();
$h->listAction();
$html = $render('listAction', $h->context);
check('I2 list, default view «Wartend»: only the waiting mail; the view tabs in the toolbar (hc2); the action cell EMPTY',
    $h->context['state']->extra('view') === 'queued' && count($h->context['mails']) === 1 && $h->context['mails'][0]->getRecipientEmail() === 'q@example.ch'
    && ($h->layoutManager->sections['hc2'] ?? []) === ['Backend/OutboxController/toolbar'] && !isset($h->layoutManager->sections['hc1']));
$tb = $renderer->partial('Backend/OutboxController/toolbar', $h->context);
$helpHtml = $renderer->partial('Backend/OutboxController/list.help', []);
check('I2b the list attaches its help in the toolbar (HELP-003); it names the tabs and actions and points at the mail config, not a screen',
    $h->help->attached === ['Backend/OutboxController/list.help', 'Z77\\Module\\Mailing', 'Hilfe: Postausgang', true]
    && str_contains($helpHtml, 'Erneut senden') && str_contains($helpHtml, 'Abbrechen') && str_contains($helpHtml, 'Versand starten')
    && str_contains($helpHtml, 'config/client/mail.inc.php') && !str_contains($helpHtml, '<script'));
check('I3 the four tabs, «Wartend» active, the others carry ?view=', substr_count($tb, 'be-viewtabs__tab') === 4 && str_contains($tb, 'href="/backend/service/outbox/list" aria-current="page">Wartend')
    && str_contains($tb, '?view=sent') && str_contains($tb, '?view=failed') && str_contains($tb, '?view=all'));
check('I4 the list is a fetch region with the kernel\'s head/find partials, the row opens a WINDOW and its ⋮ a CONTEXT MENU',
    str_contains($html, 'data-fetch-region="outbox-find-list"') && str_contains($html, 'id="outbox-find"')
    && str_contains($html, 'data-window-open="/backend/service/outbox/detail?id=' . $queued->getId() . '"')
    && str_contains($html, 'aria-haspopup="menu" aria-expanded="false" data-menu-open="/backend/service/outbox/actions?id=' . $queued->getId() . '"')
    && str_contains($html, 'for="outbox-find-f_recipient"') && str_contains($html, 'newsletter:5'));
check('I5 the mail-config band (no config/client/mail.inc.php yet) and the cron band (no heartbeat) say why nothing moves; the job is queued, so no job band',
    $h->context['mailReady'] === false && str_contains($html, 'E-Mail-Versand ist nicht eingerichtet') && $h->context['cronStale'] === true && str_contains($html, 'noch nie gelaufen')
    && $h->context['jobQueued'] === true && !str_contains($html, 'Der Versand ist nicht eingereiht'));
// Sending configured (the dev box's FileTransport), the job entry gone (removed by hand), a fresh heartbeat.
$write('config/client/mail.inc.php', "<?php return ['enabled' => true, 'transport' => 'file', 'fromAddress' => 'noreply@example.ch', 'fromName' => 'Test', 'outbox' => '" . $base . "/data/framework/mail/outbox'];");
$write('data/framework/jobs/last-pass.json', json_encode(['at' => date(DATE_ATOM), 'summary' => []]));
$em = $wireDi();
foreach ((new JobQueue(DI::getUnifiedEntityManager()))->all() as $entry) {
    (new JobQueue(DI::getUnifiedEntityManager()))->delete($entry);
}
$useRequest([]);
$h = $host();
$h->listAction();
$html = $render('listAction', $h->context);
check('I6 configured + fresh heartbeat + no job entry: only the job band, with the green «Versand starten» (a fetch POST) — the pending step made visible',
    $h->context['mailReady'] === true && $h->context['cronStale'] === false && $h->context['jobQueued'] === false
    && str_contains($html, 'Der Versand ist nicht eingereiht') && str_contains($html, 'data-fetch-post="/backend/service/outbox/start"') && str_contains($html, 'be-btn be-btn--confirm')
    && !str_contains($html, 'nicht eingerichtet') && !str_contains($html, 'Cron-Lauf'));
$useRequest(['view' => 'failed']);
$h = $host();
$h->listAction();
$html = $render('listAction', $h->context);
check('I7 view «Fehlgeschlagen»: the hostile subject, name and error are TEXT (escaped), no tag of the mail reaches the page',
    count($h->context['mails']) === 1 && str_contains($html, 'Hallo &lt;b&gt;fett&lt;/b&gt; &amp; &quot;zitiert&quot;') && !str_contains($html, '<b>fett</b>')
    && str_contains($html, '550 &lt;mailbox&gt; unknown') && str_contains($html, 'Eve &lt;x&gt;') && stripos($html, '<script') === false && !str_contains($html, 'tracker.test'));
$useRequest(['view' => 'all', 'f_subject' => 'Gesendet']);
$h = $host();
$h->listAction();
check('I8 view «Alle» + a subject search narrows in the database', count($h->context['mails']) === 1 && $h->context['mails'][0]->getState() === 'sent' && $h->context['paging']->total === 1);
$useRequest([], null, true);
$h = $host();
$h->listAction();
check('I9 a FETCH of the region adds no toolbar slot and no help', !isset($h->layoutManager->sections['hc2']) && $h->help->attached === null);
$emptyQueue = $render('listAction', ['mails' => []] + $h->context);
check('I9a nothing waiting: the empty list leads to the sent mails; a list with a waiting mail does not',
    str_contains($emptyQueue, 'Keine E-Mail wartet auf den Versand. <a href="/backend/service/outbox/list?view=sent">Gesendete E-Mails ansehen</a>')
    && !str_contains($render('listAction', $h->context), 'Gesendete E-Mails ansehen'));

// One send run as its own list (owner 2026-10-23): `?batch=` — the «Postausgang ansehen» of a send action.
$runRows  = $service->queueBatch([OutboxDraft::html('r1@example.ch', 'Lauf 1', '<p>1</p>'), OutboxDraft::html('r2@example.ch', 'Lauf 2', '<p>2</p>')], 'max.muster');
$runBatch = $runRows[0]->getBatchId();
$db->executeStatement("UPDATE mail_outbox SET state = 'sent', attempts = 1, sent_at = '2026-10-23 08:05:00', next_attempt_at = NULL WHERE id = ?", [$runRows[0]->getId()]);
$em = $wireDi();
$useRequest(['view' => 'all', 'batch' => $runBatch]);
$h = $host();
$h->listAction();
$html = $render('listAction', $h->context);
$tb   = $renderer->partial('Backend/OutboxController/toolbar', $h->context);
check('I9b `?batch=` (a pattern extra, listing.md): exactly the run\'s two mails in «Alle»; the chip «Versand #<8 hex>» with a × back to the list without the batch; the tabs keep the batch; the sent row says when (status «gesendet 23.10. 08:05»); batchUrl() is the link a send action builds',
    array_map(fn($m) => $m->getRecipientEmail(), $h->context['mails']) === ['r2@example.ch', 'r1@example.ch'] && $h->context['paging']->total === 2
    && str_contains($html, 'data-outbox-batch="' . $runBatch . '"') && str_contains($html, 'Versand #' . substr($runBatch, 0, 8))
    && str_contains($html, 'href="/backend/service/outbox/list?view=all" aria-label="Filter')
    && str_contains($tb, 'href="/backend/service/outbox/list?view=sent&amp;batch=' . $runBatch . '"') && str_contains($tb, 'href="/backend/service/outbox/list?batch=' . $runBatch . '"')
    && str_contains($html, 'gesendet</span> <small class="be-list__cell--muted">23.10. 08:05</small>')
    && OutboxListing::batchUrl($runBatch) === '/backend/service/outbox/list?view=all&batch=' . $runBatch && OutboxListing::batchLabel($runBatch) === 'Versand #' . substr($runBatch, 0, 8),
    json_encode(array_map(fn($m) => $m->getRecipientEmail(), $h->context['mails'])));
$useRequest(['view' => 'all', 'batch' => 'nicht-hex']);
$h = $host();
$h->listAction();
check('I9c a batch value off the pattern narrows nothing (every mail of «Alle», no chip) — never a 500', $h->context['state']->extra('batch') === '' && $h->context['paging']->total >= 5
    && !str_contains($render('listAction', $h->context), 'data-outbox-batch'));
$db->executeStatement('DELETE FROM mail_outbox WHERE batch_id = ?', [$runBatch]);
$em = $wireDi();

$menu = function (int $id) use ($host, $useRequest, $render): string {
    $useRequest(['id' => (string) $id], null, true);
    $h = $host();
    $h->actionsAction();
    return $render('actions', $h->context);
};
$mFailed = $menu((int) $hostile->getId());
$mQueued = $menu((int) $queued->getId());
$mSent   = $menu((int) $sent->getId());
check('I10 the menu is a .be-menu (no dialog header, no «Schliessen»): failed → Anzeigen + «Erneut senden»; queued → Anzeigen + «Abbrechen»; sent → Anzeigen only',
    str_contains($mFailed, 'class="be-menu" role="menu"') && !str_contains($mFailed, 'be-modal__header') && !str_contains($mFailed, 'Schliessen')
    && str_contains($mFailed, 'data-fetch-post="/backend/service/outbox/retry"') && !str_contains($mFailed, '/cancel')
    && str_contains($mQueued, 'data-fetch-post="/backend/service/outbox/cancel"') && !str_contains($mQueued, '/retry')
    && str_contains($mSent, 'Anzeigen') && !str_contains($mSent, 'data-fetch-post') && substr_count($mSent, 'role="menuitem"') === 1);
$useRequest(['id' => '999999'], null, true);
$h = $host();
$h->actionsAction();
check('I11 the menu of an unknown id is a fetch error, no menu', $h->error === 'E-Mail nicht gefunden');

$useRequest(['id' => (string) $hostile->getId()], null, true);
$h = $host();
$h->detailAction();
$win = $render('detail', $h->context);
check('I12 the window: its root declares mask, entity and title; the main section is swapped for the detail',
    str_contains($win, 'data-window="outbox-mail" data-window-entity="outbox-mail:' . $hostile->getId() . '"') && in_array('main', $h->layoutManager->sections['removed'] ?? [], true)
    && ($h->layoutManager->sections['main'] ?? []) === ['Backend/OutboxController/detail']);
check('I13 the HTML half only inside an iframe with an EMPTY sandbox via srcdoc (escaped) — no raw <script>/<img> of the mail in the backend page (Rule 7, ADR-053)',
    preg_match('/<iframe [^>]*sandbox=""[^>]*srcdoc="([^"]*)"/', $win, $m) === 1 && str_contains($m[1], '&lt;script&gt;alert(1)&lt;/script&gt;')
    && stripos(preg_replace('/srcdoc="[^"]*"/', '', $win), '<script') === false && stripos(preg_replace('/srcdoc="[^"]*"/', '', $win), '<img') === false
    && str_contains($win, 'referrerpolicy="no-referrer"') && !preg_match('/sandbox="[^"]*allow-/', $win));
check('I14 the text half is escaped text, marked as derived; the error and the headers are text',
    str_contains($win, '(aus dem HTML abgeleitet)') && str_contains($win, '<pre') && str_contains($win, '550 &lt;mailbox&gt; unknown') && str_contains($win, 'Eve &lt;x&gt; &lt;evil@example.ch&gt;')
    && str_contains($win, 'aus der E-Mail-Konfiguration der Installation'));
$useRequest(['id' => '999999']);
$h = $host();
$h->detailAction();
check('I15 the detail of an unknown id in page mode redirects to the list (303) with an error flash', $h->redirectedTo === '/backend/service/outbox/list' && ($h->messageService->flashes[0][0] ?? '') === 'error');

// `data-fetch-post` forms: core.js sends the fields as a JSON body, `$_POST` stays empty (MAILING-FETCHPOST-001).
$useRequest([], null, true, ['id' => (string) $hostile->getId()]);
$h = $host();
$answer = $h->retryAction();
check('I16 «Erneut senden» (POST): the mail is queued again, a success flash, the list region reloads', $db->fetchOne('SELECT state FROM mail_outbox WHERE id = ?', [$hostile->getId()]) === 'queued'
    && ($h->messageService->flashes[0][0] ?? '') === 'success' && $commands($answer) === [['action' => 'refresh-region', 'name' => 'outbox-find-list']]);
$h = $host();
$h->retryAction();
check('I17 … a second «Erneut senden» of the same (now queued) mail is a fetch error with the German reason', str_contains((string) $h->error, 'fehlgeschlagene'));
$useRequest([], null, true, ['id' => (string) $queued->getId()]);
$h = $host();
$answer = $h->cancelAction();
check('I18 «Abbrechen» (POST): cancelled, the region reloads', $db->fetchOne('SELECT state FROM mail_outbox WHERE id = ?', [$queued->getId()]) === 'cancelled' && $commands($answer) !== []);
foreach ((new JobQueue(DI::getUnifiedEntityManager()))->all() as $entry) {
    (new JobQueue(DI::getUnifiedEntityManager()))->delete($entry);
}
$useRequest([], [], true);
$h = $host();
$h->startAction();
check('I19 «Versand starten» queues the job when none waits; a second click says it is already queued', (new JobQueue(DI::getUnifiedEntityManager()))->hasOpenEntry('mail-outbox')
    && str_contains($h->messageService->flashes[0][1] ?? '', 'eingereiht') && (function () use ($host): bool {
        $h2 = $host(); $h2->startAction(); return ($h2->messageService->flashes[0][1] ?? '') === 'Der Versand ist bereits eingereiht';
    })());
$ref = new \ReflectionClass(OutboxControllerTrait::class);
check('I20 retry / cancel / start are POST-only fetch actions; the read actions are not', (function () use ($ref): bool {
    foreach (['retryAction', 'cancelAction', 'startAction'] as $m) {
        $attrs = array_map(fn($a) => $a->getName(), $ref->getMethod($m)->getAttributes());
        if (!in_array(\Z77\Shared\Attributes\Fetch::class, $attrs, true) || !in_array(\Z77\Shared\Attributes\HttpMethod::class, $attrs, true)) { return false; }
        if (($ref->getMethod($m)->getAttributes(\Z77\Shared\Attributes\HttpMethod::class)[0]->getArguments()[0] ?? '') !== 'POST') { return false; }
    }
    return $ref->getMethod('listAction')->getAttributes() === [] && $ref->getMethod('detailAction')->getAttributes() === [];
})());
check('I21 the mount URL is built in ONE place — OutboxListing::MOUNT (the trait\'s default base and the batch link other modules build, 2026-10-23)',
    substr_count((string) file_get_contents($ref->getFileName()), "'/backend/service/outbox'") === 0
    && substr_count((string) file_get_contents((new \ReflectionClass(OutboxListing::class))->getFileName()), "'/backend/service/outbox'") === 1);

// The column chooser «Spalten» (list-columns-bauplan C4, 2026-12-09) — the chosen definition as
// ColumnChoice::apply() hands it (withHidden(): the stored hidden ids).
$spDeclared = OutboxListing::definition()->declared();
check('I22 «Spalten»: «Empfänger» and «Betreff» fixed; the state icon and ⋮ are slots (leading cells); Erstellt, Quelle, Status (`status`), Versuche (`attempts`), Fehler (`error`) choosable — no id equals the extras `view` / `batch`',
    array_values(array_map(fn($c) => $c->id, array_filter($spDeclared, fn($c) => $c->isChoosable()))) === ['f_created', 'f_source', 'status', 'attempts', 'error']
    && array_values(array_map(fn($c) => $c->label, array_filter($spDeclared, fn($c) => $c->fixed))) === ['Empfänger', 'Betreff']
    && $spDeclared[0]->isSlot() && $spDeclared[1]->isSlot());
$useRequest(['view' => 'all', 'f_source' => 'newsletter', 'f_subject' => 'Wartet']);
$h = $host();
$h->listAction();
$spDef   = OutboxListing::definition()->withHidden(['f_source', 'attempts', 'error', 'f_recipient']);
$spState = $spDef->read(['view' => 'all', 'f_source' => 'newsletter', 'f_subject' => 'Wartet']);
$spHtml  = $render('listAction', ['definition' => $spDef, 'state' => $spState, 'paging' => $spState->paging(count($h->context['mails']))] + $h->context);
check('I23 a hidden set (Quelle, Versuche, Fehler; the fixed «Empfänger» ignored): head and rows carry the same six cells (icon · ⋮ · Erstellt · Empfänger · Betreff · Status); the search of the hidden «Quelle» ends, the subject search and the tab stay; «Spalten (4 von 7)» at the header\'s left, two ticked and disabled; «Übernehmen» returns to the list with its tab',
    $spDef->isChosen() && count($spDef->columns()) === 6 && count($h->context['mails']) === 1
    && preg_match_all('/class="be-list__col[ "]/', $spHtml) === 6 && preg_match_all('/class="be-list__cell[ "]/', $spHtml) === 6
    && !str_contains($spHtml, 'data-field="source"') && !str_contains($spHtml, 'data-field="attempts"') && !str_contains($spHtml, 'id="outbox-find-f_source"')
    && $spState->value('f_source') === '' && $spState->parsed('f_subject') === 'Wartet' && $spState->extra('view') === 'all'
    && str_contains($spHtml, '>Spalten (4 von 7) <span') && substr_count($spHtml, ' checked disabled>') === 2 && str_contains($spHtml, 'name="list" value="outbox-find"')
    && str_contains($spHtml, 'name="csrf_token" value="tok-outbox"') && str_contains($spHtml, 'name="return" value="/backend/service/outbox/list?f_subject=Wartet&amp;view=all"')
    && strpos($spHtml, 'popovertarget="outbox-find-columns"') < strpos($spHtml, '>Zurücksetzen</a>'),
    mb_substr(strip_tags($spHtml), 0, 200));
$useRequest(['view' => 'all']);
$h = $host();
$h->listAction();
$spNone  = $render('listAction', $h->context);
$spTrait = (string) file_get_contents($ref->getFileName());
$spHelp  = $renderer->partial('Backend/OutboxController/list.help', []);
check('I24 without a choice all nine columns and the plain «Spalten» (the head\'s count equals the rows\' per mail); the trait builds the list through `ColumnChoice::apply()`; the help names «Spalten» and what stays fixed',
    !$h->context['definition']->isChosen() && preg_match_all('/class="be-list__col[ "]/', $spNone) === 9
    && preg_match_all('/class="be-list__cell[ "]/', $spNone) === 9 * count($h->context['mails']) && preg_match('/>Spalten <span class="be-caret" aria-hidden="true">/', $spNone) === 1
    && str_contains($spTrait, '$definition = ColumnChoice::apply(OutboxListing::definition());')
    && str_contains($spHelp, '<strong>Spalten</strong>') && str_contains($spHelp, '<strong>Empfänger</strong> und <strong>Betreff</strong> bleiben immer'));

// ── J. dashboard ─────────────────────────────────────────────────────────

echo "J. Dashboard (ADR-052)\n";
$em      = $wireDi();
$entries = fn() => iterator_to_array((function () { yield from (new MailingDashboard())->entries(new AuthUser(['id' => '1', 'user_name' => 'a', 'roles' => [AuthRole::ADMIN], 'realm' => AuthUser::REALM_BACKEND])); })(), false);
$db->executeStatement('DELETE FROM mail_outbox');
check('J1 an empty outbox contributes nothing', $entries() === []);
$service->queueBatch([OutboxDraft::html('x1@example.ch', 'A', '<p>a</p>'), OutboxDraft::html('x2@example.ch', 'B', '<p>b</p>')], 'max.muster');
check('J2 fresh waiting mails are no work for anyone (a batch of 500 takes ~50 min)', $entries() === []);
$db->executeStatement("UPDATE mail_outbox SET created_at = '" . $ts('-2 hours') . "' WHERE recipient_email = 'x1@example.ch'");
$db->executeStatement("UPDATE mail_outbox SET state = 'failed', next_attempt_at = NULL WHERE recipient_email = 'x2@example.ch'");
$list = $entries();
check('J3 «E-Mails fehlgeschlagen» (urgent, → view failed, count) and «E-Mails warten seit über einer Stunde» (todo, count) → Service › Postausgang',
    count($list) === 2 && $list[0]->severity === Severity::Urgent && $list[0]->label === 'E-Mails fehlgeschlagen' && $list[0]->count === 1
    && $list[0]->href() === '/backend/service/outbox/list?view=failed' && $list[1]->severity === Severity::Todo && $list[1]->count === 1 && $list[1]->href() === '/backend/service/outbox/list');
check('J4 the contributor is registered in the module config', $config->get('dashboard') === [MailingDashboard::class]);

// ── K. access, registration, seeds ───────────────────────────────────────

echo "K. Access, job registration, navigation seed\n";
$backendCfg = require $root . '/packages/module-backend/src/App/Config/backendConfig.inc.php';
$roles = array_map(fn(string $action) => AuthService::requiredRole($backendCfg['moduleRole'], $backendCfg['controllers'], 'service', 'OutboxController', Naming::toActionMethod($action)),
    ['list', 'actions', 'detail', 'retry', 'cancel', 'start']);
check('K1 every action of Service › Postausgang requires ADMIN (the backend module role, no deviation entry)', array_unique($roles) === [AuthRole::ADMIN] && !isset($backendCfg['controllers']['service']['OutboxController']), implode(',', $roles));
check('K2 the host controller and its layout config exist in module-backend and use the fragment', is_file($root . '/packages/module-backend/src/Ui/Controllers/Service/OutboxController.php')
    && str_contains((string) file_get_contents($root . '/packages/module-backend/src/Ui/Controllers/Service/OutboxController.php'), 'use OutboxControllerTrait;')
    && str_contains((string) file_get_contents($root . '/packages/module-backend/src/Ui/Config/Service/outboxControllerConfig.inc.php'), 'OutboxLayout::config()'));
$jobsReg = DI::getModuleManager()->getJobs();
check('K3 the job `mail-outbox` is registered by the module: MailOutboxJob, runAs cron, NO defaultSchedule (it is queued when there is work)',
    ($jobsReg['mail-outbox']['class'] ?? '') === MailOutboxJob::class && $jobsReg['mail-outbox']['runAs'] === AuthRole::CRON_JOB && $jobsReg['mail-outbox']['defaultSchedule'] === null
    && $jobsReg['mail-outbox']['module'] === 'mailing' && OutboxService::JOB_KEY === 'mail-outbox');
check('K4 the job is constructible without arguments (ADR-031)', (new \ReflectionClass(MailOutboxJob::class))->getConstructor()->getNumberOfRequiredParameters() === 0);
$seed = json_decode((string) file_get_contents($package . '/data/framework/routing/navigation.d/module-mailing.json'), true);
check('K5 the navigation seed: «Postausgang» keyed `outbox` under Service, the list route', $seed === [[
    'key' => 'outbox', 'name' => 'Postausgang', 'module' => 'backend', 'group' => 'service', 'controller' => 'outbox', 'action' => 'list',
    'slot' => '', 'active' => true, 'param' => '', 'sort_key' => 6, 'parent_key' => 'service',
]]);
check('K6 the package is registered in the monorepo (root composer.json requires z77/module-mailing)', isset(json_decode((string) file_get_contents($root . '/composer.json'), true)['require']['z77/module-mailing']));

// ── L. the developer path ────────────────────────────────────────────────

echo "L. Developer path: the job as the runner builds it, transport = 'file'\n";
$em = $wireDi();
$db->executeStatement("UPDATE mail_outbox SET state = 'cancelled', next_attempt_at = NULL WHERE state = 'queued'");
(new OutboxService(DI::getUnifiedEntityManager()))->queue(OutboxDraft::html('dev@example.ch', 'Lokaler Test', '<p>Nur in die Datei</p>'), 'max.muster');
$db->executeStatement("UPDATE mail_outbox SET next_attempt_at = '" . $ts('-1 minute') . "' WHERE recipient_email = 'dev@example.ch'");
$devResult = (new MailOutboxJob())->run($context());
$eml       = glob($base . '/data/framework/mail/outbox/*.eml') ?: [];
$emlData   = $eml === [] ? '' : (string) file_get_contents($eml[0]);
check('L0 `new MailOutboxJob()` (no doubles — module config, providers, Mailer::create()) writes the mail as .eml into the FileTransport outbox; nothing is delivered',
    $devResult->isDone() && count($eml) === 1 && str_contains(basename($eml[0]), 'dev-example.ch') && str_contains($emlData, 'Subject: Lokaler Test')
    && preg_match('/^From: .*<noreply@example\.ch>\r$/m', $emlData) === 1 && $db->fetchOne("SELECT state FROM mail_outbox WHERE recipient_email = 'dev@example.ch'") === 'sent', $devResult->getNote());

// ── N. the sender identity ───────────────────────────────────────────────

echo "N. The sender identity (owner 2026-10-23): the account sends, the person signs\n";
$em        = $wireDi();
$db->executeStatement('DELETE FROM mail_outbox');
$service   = new OutboxService(DI::getUnifiedEntityManager(), $providers, DI::getEmailService(), new JobQueue(DI::getUnifiedEntityManager()));
$peter     = new \Z77\Shared\Mail\SenderIdentity('Max Muster', 'max.muster@example.ch');
$signed    = OutboxDraft::html('kunde@example.ch', 'Rechnung 1 · Muster AG', '<p>Hallo</p>')->withSender($peter, 7)->withSource('invoice:1');
check('N1 a draft with a valid identity has no problem; with an invalid one, or with Reply-To as well, it is refused',
    $service->problems($signed) === []
    && $service->problems(OutboxDraft::html('k@example.ch', 'A', '<p>x</p>')->withSender(new \Z77\Shared\Mail\SenderIdentity("Eve\r\nBcc: x@evil.ch", 'e@z77.ch'))) !== []
    && $service->problems(OutboxDraft::html('k@example.ch', 'A', '<p>x</p>')->withSender(new \Z77\Shared\Mail\SenderIdentity('Eve', 'kaputt'))) !== []
    && in_array('Absender und Antwortadresse (Reply-To) schliessen sich aus: Die Antwortadresse ist die des Absenders.', $service->problems($signed->withReplyTo('x@z77.ch')), true));
$row = $service->queue($signed, 'peter');
$em  = $wireDi();
$stored = $db->fetchAssociative('SELECT sender_user_id, sender_name, sender_email, reply_to, created_by FROM mail_outbox WHERE id = ?', [$row->getId()]);
check('N2 the row records WHO triggered it and the identity as a snapshot: user id 7, «Max Muster», max.muster@example.ch; reply_to stays empty',
    (int) $stored['sender_user_id'] === 7 && $stored['sender_name'] === 'Max Muster' && $stored['sender_email'] === 'max.muster@example.ch' && $stored['reply_to'] === '' && $stored['created_by'] === 'peter', json_encode($stored));
$plain = $service->queue(OutboxDraft::html('k2@example.ch', 'Ohne Person', '<p>x</p>')->withReplyTo('buero@example.ch'), 'system');
check('N3 a draft without identity stores none (null / empty) — the mail of the account alone, its own Reply-To kept', (function () use ($db, $plain): bool {
    $r = $db->fetchAssociative('SELECT sender_user_id, sender_name, sender_email, reply_to FROM mail_outbox WHERE id = ?', [$plain->getId()]);
    return $r['sender_user_id'] === null && $r['sender_name'] === '' && $r['sender_email'] === '' && $r['reply_to'] === 'buero@example.ch';
})());
$transport->sent = [];
$clockNow = new \DateTimeImmutable('+1 second');
$job()->run($context());
$byTo = [];
foreach ($transport->sent as $sent) { $byTo[$sent['recipients'][0]] = $sent; }
$signedData = $byTo['kunde@example.ch']['data'] ?? '';
check('N4 sent: envelope sender and From ADDRESS = the account (outbox@example.ch), From NAME = the identity\'s, Reply-To = «"Max Muster" <max.muster@example.ch>»',
    ($byTo['kunde@example.ch']['sender'] ?? '') === 'outbox@example.ch' && preg_match('/^From: "Max Muster" <outbox@example\.ch>\r$/m', $signedData) === 1
    && preg_match('/^Reply-To: "Max Muster" <max\.muster@example\.ch>\r$/m', $signedData) === 1, substr($signedData, 0, 400));
$plainData = $byTo['k2@example.ch']['data'] ?? '';
check('N5 … the mail without identity keeps the config\'s From name and its own Reply-To', preg_match('/^From: "Z77 Test" <outbox@example\.ch>\r$/m', $plainData) === 1 && preg_match('/^Reply-To: buero@example\.ch\r$/m', $plainData) === 1);
$deliveries = DI::getUnifiedEntityManager()->getRepository(OutboxMail::class)->deliveriesOf(['invoice:1']);
check('N6 deliveriesOf() names the identity a mail went out as (`sender`, `sender_email`)', ($deliveries['invoice:1'][0]['sender'] ?? '') === 'Max Muster' && ($deliveries['invoice:1'][0]['sender_email'] ?? '') === 'max.muster@example.ch');
$useRequest(['id' => (string) $row->getId(), 'window' => '1']);
$h = $host();
$h->detailAction();
$win = $render('detail', $h->context);
check('N7 the window: «Ausgelöst von» peter als «Max Muster <max.muster@example.ch>» (user id), «Antwort an» the identity, «Absender» its name with the account\'s address',
    str_contains($win, 'Ausgelöst von:</span> peter als Max Muster &lt;max.muster@example.ch&gt; (Benutzer-Id 7)') && str_contains($win, 'Antwort an:</span> Max Muster &lt;max.muster@example.ch&gt;')
    && str_contains($win, '«Max Muster» mit der Adresse aus der E-Mail-Konfiguration'), strip_tags($win));
$db->executeStatement('DELETE FROM mail_outbox');

// ── O. the document mail through the outbox: logo, text half, attachment ──

echo "O. A document mail through the outbox (owner 2026-10-23): inline logo at send time, paragraphs in the text half, the attachment's bytes\n";
require_once __DIR__ . '/support/TestPng.php';
$em = $wireDi();
$db->executeStatement('DELETE FROM mail_outbox');
TestPng::write($base . '/assets/mail/logo.png', 100, 40);
$service = new OutboxService(DI::getUnifiedEntityManager(), $providers, DI::getEmailService(), new JobQueue(DI::getUnifiedEntityManager()));
$docBody = "Guten Tag\n\nIm Anhang erhalten Sie unsere Rechnung 26100004.\n\nFreundliche Grüsse\nMax Muster\nMuster AG";
$docDraft = fn(string $to) => OutboxDraft::template($to, 'Rechnung 26100004 · Muster AG', 'emails/documentMail', 'Z77\Shared', ['body' => $docBody])->withAttachments(['test-pdf:4']);
$docRow  = $service->queue($docDraft('logo@example.ch'), 'max.muster');
$docHtml = (string) $db->fetchOne('SELECT html_body FROM mail_outbox WHERE id = ?', [$docRow->getId()]);
check('O1 queue time stores the SLOT, not the image: `data-z77-inline="logo"` in the stored HTML, no cid, no file path — the logo is resolved when the mail goes out',
    str_contains($docHtml, '<p data-z77-inline="logo" style="margin:0 0 24px;"></p>') && !str_contains($docHtml, 'cid:') && !str_contains($docHtml, 'logo.png'));
TestLogo::$path = $base . '/assets/mail/logo.png';
$transport->sent = [];
$clockNow = new \DateTimeImmutable('+2 seconds');
$job(null, new Mailer($transport, 'outbox@example.ch', 'Z77 Test', new \Z77\Shared\Mail\InlineImages(['logo' => TestLogo::class])))->run($context());
$docWire = (string) ($transport->sent[0]['data'] ?? '');
$docPlain = quoted_printable_decode($docWire);
// The MIME tree: mixed [ alternative [ text, related [ html, png ] ], pdf ].
$posMixed = strpos($docWire, 'Content-Type: multipart/mixed');
$posAlt   = strpos($docWire, 'Content-Type: multipart/alternative');
$posRel   = strpos($docWire, 'Content-Type: multipart/related; type="text/html"');
$posPng   = strpos($docWire, 'Content-Type: image/png; name="logo.png"');
$posPdf   = strpos($docWire, 'Content-Type: application/pdf; name="Beleg 4.pdf"');
check('O2 sent: mixed [ alternative [ text, related [ html, the PNG inline with its Content-ID ] ], the PDF ] — the slot holds <img src="cid:…" width="100" height="40" alt="Muster AG">',
    $docWire !== '' && $posMixed !== false && $posAlt > $posMixed && $posRel > $posAlt && $posPng > $posRel && $posPdf > $posPng
    && preg_match('/Content-ID: <(logo\.[0-9a-f]{12}@z77)>/', $docWire, $docCid) === 1 && str_contains($docWire, 'Content-Disposition: inline; filename="logo.png"')
    && str_contains($docPlain, '<p style="margin:0 0 24px;"><img src="cid:' . $docCid[1] . '" width="100" height="40" alt="Muster AG"') && !str_contains($docPlain, 'data-z77-inline'),
    substr($docWire, 0, 1200));
preg_match('/Content-Disposition: inline; filename="logo\.png"\r\n\r\n(.*?)\r\n--=_z77_rel_/s', $docWire, $docLogo);
check('O2b the inline part carries the logo\'s bytes: its base64 decodes to exactly the PNG file (not empty, not cut)',
    isset($docLogo[1]) && base64_decode(str_replace("\r\n", '', $docLogo[1]), true) === file_get_contents($base . '/assets/mail/logo.png'),
    (string) strlen($docLogo[1] ?? ''));
file_put_contents($base . '/assets/mail/empty.png', '');
check('O2c an EMPTY file is no inline part: Message::embed() refuses it like an unreadable one (InlineImages then removes the slot)',
    caught(fn() => (new \Z77\Shared\Mail\Message())->html('<p>x</p>')->embed($base . '/assets/mail/empty.png', 'logo.000000000000@z77'), \InvalidArgumentException::class) !== null);
preg_match('/Content-Type: text\/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n(.*?)\r\n--=_z77_alt_/s', $docWire, $docText);
$docText = quoted_printable_decode($docText[1] ?? '');
check('O3 the text half reads in paragraphs: a blank line between «Guten Tag», the sentence and the greeting; the greeting block single-spaced; the closing note of a draft without an identity («maschinell erstellt», owner 2026-11-13) a paragraph of its own',
    $docText === "Guten Tag\r\n\r\nIm Anhang erhalten Sie unsere Rechnung 26100004.\r\n\r\nFreundliche Grüsse\r\nMax Muster\r\nMuster AG\r\n\r\nDiese Nachricht wurde maschinell erstellt.", json_encode($docText, JSON_UNESCAPED_UNICODE));
preg_match('/Content-Disposition: attachment; filename="Beleg 4\.pdf"\r\n\r\n(.*?)\r\n--=_z77_mixed_/s', $docWire, $docPdf);
check('O4 the attachment part carries its bytes: base64 that decodes to the provider\'s PDF', base64_decode($docPdf[1] ?? '', true) === '%PDF-1.4 test 4');
TestLogo::$path = $base . '/assets/mail/missing.png';
$service->queue($docDraft('nologo@example.ch'), 'max.muster');
$transport->sent = [];
$clockNow = new \DateTimeImmutable('+3 seconds');
$job(null, new Mailer($transport, 'outbox@example.ch', 'Z77 Test', new \Z77\Shared\Mail\InlineImages(['logo' => TestLogo::class])))->run($context());
$noLogo = (string) ($transport->sent[0]['data'] ?? '');
check('O5 the logo file gone by send time: no related part, no image, the slot removed — the mail is the text with its PDF',
    $noLogo !== '' && !str_contains($noLogo, 'multipart/related') && !str_contains($noLogo, 'image/png') && !str_contains(quoted_printable_decode($noLogo), 'data-z77-inline')
    && str_contains($noLogo, 'application/pdf') && str_contains(quoted_printable_decode($noLogo), 'Guten Tag'));
$db->executeStatement('DELETE FROM mail_outbox');

// ── P. transitions refused in a rollback-only unit of work (DOCTRINE-TX-008) ─
// After a swallowed deadlock MariaDB 11.4 runs the next statement in autocommit;
// a transition there would be committed outside the unit of work that rolls back.
// The swallowed nested failure below sets the same mark a deadlock does — the
// guard asks the mark, so no deadlock is needed to prove the refusal.

echo "P. Transitions in a rollback-only unit of work (DOCTRINE-TX-008)\n";
$em      = $wireDi();
$service = new OutboxService(DI::getUnifiedEntityManager(), $providers, DI::getEmailService(), new JobQueue(DI::getUnifiedEntityManager()));
$pq      = (int) $service->queue(OutboxDraft::html('doomed@example.ch', 'Rollback', '<p>x</p>'), 'max.muster')->getId();
$ps      = (int) $service->queue(OutboxDraft::html('sending@example.ch', 'Rollback', '<p>x</p>'), 'max.muster')->getId();
$db->executeStatement("UPDATE mail_outbox SET state = 'sending' WHERE id = ?", [$ps]);
$stateOf = fn(int $id) => (string) $db->fetchOne('SELECT state FROM mail_outbox WHERE id = ?', [$id]);
$tx      = DI::getUnifiedEntityManager()->getTransaction(OutboxMail::class);
$refused = [];
// A plain closure, not fn(): an arrow function would capture $refused by value.
$outer   = caught(function () use ($tx, $repo, $pq, $ps, &$refused) { return $tx->run(function () use ($tx, $repo, $pq, $ps, &$refused): void {
    try {
        $tx->run(static fn() => throw new \RuntimeException('inner failure, swallowed'));
    } catch (\RuntimeException) {
        // the rule is to let it propagate — this is the case the guard is for
    }
    foreach ([
        'cancel'          => fn() => $repo()->cancel($pq),
        'claim'           => fn() => $repo()->claim($pq, new \DateTimeImmutable('+1 minute')),
        'markSent'        => fn() => $repo()->markSent($ps, new \DateTimeImmutable()),
        'failInterrupted' => fn() => $repo()->failInterrupted('x'),
    ] as $name => $write) {
        $refused[$name] = caught($write, \LogicException::class)?->getMessage() ?? '';
    }
}); }, \Z77\Persistence\Exception\TransactionRolledBackException::class);
check('P1 after a swallowed nested failure every transition (cancel, claim, markSent, failInterrupted) is refused with a LogicException naming DOCTRINE-TX-008',
    count(array_filter($refused, fn(string $m) => str_contains($m, 'DOCTRINE-TX-008') && str_contains($m, 'rollback-only'))) === 4, json_encode($refused, JSON_UNESCAPED_UNICODE));
check('P2 … nothing written: the queued mail is still queued, the sending one still sending (read on a second connection)',
    $stateOf($pq) === 'queued' && $stateOf($ps) === 'sending', $stateOf($pq) . ' / ' . $stateOf($ps));
check('P3 … and the outer run() still throws TransactionRolledBackException', $outer !== null);
$e = caught(fn() => $tx->run(function () use ($tx, $repo, $pq): void {
    try { $tx->run(static fn() => throw new \RuntimeException('swallowed')); } catch (\RuntimeException) {}
    $repo()->cancel($pq);
}), \LogicException::class);
check('P4 a refusal left to propagate leaves run() as the LogicException itself, nothing written',
    $e !== null && str_contains($e->getMessage(), 'DOCTRINE-TX-008') && !$tx->isOpen() && $stateOf($pq) === 'queued');
check('P5 the next unit of work works: cancel() inside a fresh run() commits',
    $tx->run(fn() => $repo()->cancel($pq)) === true && $stateOf($pq) === 'cancelled');
check('P6 outside a unit of work nothing changed: failInterrupted() writes as before', $repo()->failInterrupted('x') === 1 && $stateOf($ps) === 'failed');
$repoSource = (string) file_get_contents($package . '/src/Repositories/OutboxMailRepository.php');
check('P7 source guard: every write statement of OutboxMailRepository is preceded by the refusal (one guard call per executeStatement)',
    substr_count($repoSource, '->executeStatement(') === substr_count($repoSource, '$this->refuseWhenRollbackOnly(') && substr_count($repoSource, '->executeStatement(') === 3);
$db->executeStatement('DELETE FROM mail_outbox');

// ── Q. List-Unsubscribe (ADR-062 decision 12, 0a) ───────────────────────

echo "Q. List-Unsubscribe: Message, MimeMessage, the draft, problems(), the sent mail\n";
$lu      = fn(string $url) => caught(fn() => (new \Z77\Shared\Mail\Message())->listUnsubscribe($url), \InvalidArgumentException::class) === null;
check('Q1 Message::listUnsubscribe() takes an absolute https URL only — http, relative, no host, whitespace, <, >, CR, LF, NUL refused',
    $lu('https://example.ch/newsletter/abmelden/abc123') && $lu('HTTPS://example.ch/x?t=1&u=2')
    && !$lu('http://example.ch/x') && !$lu('/newsletter/abmelden') && !$lu('https://') && !$lu('mailto:x@example.ch') && !$lu('javascript:alert(1)')
    && !$lu('https://example.ch/a b') && !$lu('https://example.ch/a<b') && !$lu('https://example.ch/a>b') && !$lu("https://example.ch/a\r\nBcc: x@evil.test")
    && !$lu("https://example.ch/a\nb") && !$lu("https://example.ch/a\0b") && !$lu("https://example.ch/a\tb"));
$luMessage = fn() => (new \Z77\Shared\Mail\Message())->from('outbox@example.ch')->to('anna@example.ch')->subject('Wochenpost')->text('Hallo');
$headerNames = function (string $data): array {
    $head = substr($data, 0, (int) strpos($data, "\r\n\r\n"));
    return array_map(fn(string $l) => strstr($l, ':', true), explode("\r\n", $head));
};
$without = \Z77\Shared\Mail\MimeMessage::build($luMessage())['data'];
$with    = \Z77\Shared\Mail\MimeMessage::build($luMessage()->listUnsubscribe('https://example.ch/newsletter/abmelden/abc123'))['data'];
check('Q2 MimeMessage writes «List-Unsubscribe: <url>» and «List-Unsubscribe-Post: List-Unsubscribe=One-Click» when set …',
    preg_match('/^List-Unsubscribe: <https:\/\/example\.ch\/newsletter\/abmelden\/abc123>\r$/m', $with) === 1
    && preg_match('/^List-Unsubscribe-Post: List-Unsubscribe=One-Click\r$/m', $with) === 1, substr($with, 0, 500));
check('Q3 … and nothing when unset: the header sequence of a mail without it is the one before (Date, From, To, Subject, Message-ID, MIME-Version, X-Mailer, Content-Type, CTE)',
    $headerNames($without) === ['Date', 'From', 'To', 'Subject', 'Message-ID', 'MIME-Version', 'X-Mailer', 'Content-Type', 'Content-Transfer-Encoding']
    && $headerNames($with) === ['Date', 'From', 'To', 'Subject', 'List-Unsubscribe', 'List-Unsubscribe-Post', 'Message-ID', 'MIME-Version', 'X-Mailer', 'Content-Type', 'Content-Transfer-Encoding'],
    json_encode([$headerNames($without), $headerNames($with)]));
$em        = $wireDi();
$db->executeStatement('DELETE FROM mail_outbox');
$canonical = new \Z77\Shared\Mail\MailDoor('https://example.ch', null, false);
$service   = new OutboxService(DI::getUnifiedEntityManager(), $providers, DI::getEmailService(), new JobQueue(DI::getUnifiedEntityManager()), $canonical);
$luDraft   = OutboxDraft::html('anna@example.ch', 'Wochenpost', '<p>Hallo</p>');
$luUrl     = 'https://example.ch/newsletter/abmelden/abc123';
check('Q4 problems(): a link on the canonical host passes; http, an unsafe character, another host (also www.) and an over-long URL are refused, in German',
    $service->problems($luDraft->withListUnsubscribe($luUrl)) === []
    && $service->problems($luDraft->withListUnsubscribe('http://example.ch/x')) === ['Ungültiger Abmeldelink (List-Unsubscribe): nur eine absolute https-Adresse ohne Leer- und Steuerzeichen.']
    && $service->problems($luDraft->withListUnsubscribe("https://example.ch/x\r\nBcc: x@evil.test")) === ['Ungültiger Abmeldelink (List-Unsubscribe): nur eine absolute https-Adresse ohne Leer- und Steuerzeichen.']
    && $service->problems($luDraft->withListUnsubscribe('https://evil.test/abmelden')) === ['Der Abmeldelink (List-Unsubscribe) muss auf «example.ch» zeigen, nicht auf «evil.test».']
    && $service->problems($luDraft->withListUnsubscribe('https://www.example.ch/abmelden')) === ['Der Abmeldelink (List-Unsubscribe) muss auf «example.ch» zeigen, nicht auf «www.example.ch».']
    && $service->problems($luDraft->withListUnsubscribe('https://example.ch/' . str_repeat('a', 500))) === ['Abmeldelink (List-Unsubscribe) ist zu lang.'],
    json_encode($service->problems($luDraft->withListUnsubscribe('https://www.example.ch/abmelden')), JSON_UNESCAPED_UNICODE));
$noCanonical = new OutboxService(DI::getUnifiedEntityManager(), $providers, DI::getEmailService(), new JobQueue(DI::getUnifiedEntityManager()), new \Z77\Shared\Mail\MailDoor('', null, false));
check('Q5 the canonical-host problem: an installation without canonicalBaseUrl cannot carry the link (refused with a clear reason, the batch throws)',
    $noCanonical->problems($luDraft->withListUnsubscribe($luUrl)) === ['Abmeldelink (List-Unsubscribe) nicht möglich: Die Installation hat keine canonicalBaseUrl (config/client/systemConfig.inc.php).']
    && caught(fn() => $noCanonical->queue($luDraft->withListUnsubscribe($luUrl), 'max.muster'), InvalidOutboxMailException::class) !== null && $count() === 0);
$luRow  = $service->queue($luDraft->withListUnsubscribe($luUrl)->withSource('newsletter:7/1'), 'max.muster');
$luNone = $service->queue($luDraft->to('bea@example.ch'), 'max.muster');
check('Q6 the row stores the link; a draft without one stores \'\'',
    $db->fetchOne('SELECT list_unsubscribe FROM mail_outbox WHERE id = ?', [$luRow->getId()]) === $luUrl && $db->fetchOne('SELECT list_unsubscribe FROM mail_outbox WHERE id = ?', [$luNone->getId()]) === '');
$transport->sent = [];
$clockNow = new \DateTimeImmutable('+1 second');
$job()->run($context());
$luSent = [];
foreach ($transport->sent as $sent) { $luSent[$sent['recipients'][0]] = $sent['data']; }
check('Q7 OutboxSender sets it: the sent mail carries both headers; the mail without one carries neither',
    preg_match('/^List-Unsubscribe: <' . preg_quote($luUrl, '/') . '>\r$/m', $luSent['anna@example.ch'] ?? '') === 1
    && preg_match('/^List-Unsubscribe-Post: List-Unsubscribe=One-Click\r$/m', $luSent['anna@example.ch'] ?? '') === 1
    && isset($luSent['bea@example.ch']) && !str_contains($luSent['bea@example.ch'], 'List-Unsubscribe'), json_encode(array_keys($luSent)));
$db->executeStatement('DELETE FROM mail_outbox');

// ── R. cancelWaiting() by sources (ADR-062 decision 12, 0b) ──────────────

echo "R. cancelWaiting(): the queued mails of exactly those sources\n";
$em      = $wireDi();
$service = new OutboxService(DI::getUnifiedEntityManager(), $providers, DI::getEmailService(), new JobQueue(DI::getUnifiedEntityManager()));
$rDraft  = OutboxDraft::html('r@example.ch', 'Wochenpost', '<p>x</p>');
$rIds    = [];
foreach (['newsletter:9/1', 'newsletter:9/2', 'newsletter:9/2', 'newsletter:9/3', 'newsletter:9/4', 'newsletter:10/1', 'newsletter:9'] as $i => $src) {
    $rIds[] = (int) $service->queue($rDraft->to("r{$i}@example.ch")->withSource($src), 'max.muster')->getId();
}
$db->executeStatement("UPDATE mail_outbox SET state = 'sending' WHERE id = ?", [$rIds[3]]);
$db->executeStatement("UPDATE mail_outbox SET state = 'sent', sent_at = NOW(), next_attempt_at = NULL WHERE id = ?", [$rIds[4]]);
$rState = fn() => $db->fetchAllKeyValue('SELECT id, state FROM mail_outbox ORDER BY id');
check('R1 an empty list cancels nothing and answers 0', $service->cancelWaiting([]) === 0 && $service->cancelWaiting(['', '']) === 0 && $count("state = 'cancelled'") === 0);
$cancelled = $service->cancelWaiting(['newsletter:9/1', 'newsletter:9/2', 'newsletter:9/3', 'newsletter:9/4', 'newsletter:9/1']);
$after     = $rState();
check('R2 the queued rows of exactly those sources are cancelled (3, a source twice counts once), out of the queue; the count is answered',
    $cancelled === 3 && $after[$rIds[0]] === 'cancelled' && $after[$rIds[1]] === 'cancelled' && $after[$rIds[2]] === 'cancelled'
    && $count("state = 'cancelled' AND next_attempt_at IS NULL") === 3, $cancelled . ' / ' . json_encode($after));
check('R3 a mail already sending or sent stays as it is; another source and a prefix of the source (newsletter:9) are untouched',
    $after[$rIds[3]] === 'sending' && $after[$rIds[4]] === 'sent' && $after[$rIds[5]] === 'queued' && $after[$rIds[6]] === 'queued');
check('R4 a second call finds nothing left to cancel', $service->cancelWaiting(['newsletter:9/1', 'newsletter:9/2']) === 0);
$db->executeStatement('DELETE FROM mail_outbox');

// ── U. retry vetoes (MAILING-RETRY-VETO-001) ─────────────────────────────

echo "U. Retry vetoes: the module that queued a failed mail may refuse «Erneut senden» (MAILING-RETRY-VETO-001)\n";
$em      = $wireDi();
TestSuppressedVeto::$suppressed = ['gesperrt@example.ch'];
$service = new OutboxService(DI::getUnifiedEntityManager(), $providers, DI::getEmailService(), new JobQueue(DI::getUnifiedEntityManager()), null,
    new \Z77\Module\Mailing\Outbox\RetryVetoes(['newsletter' => TestSuppressedVeto::class]));
$uDraft  = OutboxDraft::html('x@example.ch', 'Wochenpost', '<p>x</p>');
$uNl     = (int) $service->queue($uDraft->to('gesperrt@example.ch')->withSource('newsletter:9/1'), 'max.muster')->getId();
$uFree   = (int) $service->queue($uDraft->to('frei@example.ch')->withSource('newsletter:9/2'), 'max.muster')->getId();
$uOther  = (int) $service->queue($uDraft->to('gesperrt@example.ch')->withSource('invoice:42'), 'max.muster')->getId();
$db->executeStatement("UPDATE mail_outbox SET state = 'failed', next_attempt_at = NULL WHERE id IN (?, ?, ?)", [$uNl, $uFree, $uOther]);
$uState   = fn(int $id) => (string) $db->fetchOne('SELECT state FROM mail_outbox WHERE id = ?', [$id]);
$uRefused = caught(fn() => $service->retry($uNl, 'max.muster'), OutboxStateException::class);
check('U1 retry() of a failed newsletter mail to a suppressed address is refused with the veto\'s German reason; the row stays failed',
    str_contains((string) $uRefused?->getMessage(), 'Sperrliste') && $uState($uNl) === 'failed', (string) $uRefused?->getMessage());
check('U2 … another newsletter mail is retried, and the same address under another source prefix (invoice:) has no veto',
    $service->retry($uFree, 'max.muster')->getState() === 'queued' && $service->retry($uOther, 'max.muster')->getState() === 'queued');
check('U3 bad declarations fail at registration: a list, not a veto, a bad prefix, one prefix twice',
    caught(fn() => new \Z77\Module\Mailing\Outbox\RetryVetoes([TestSuppressedVeto::class]), \RuntimeException::class) !== null
    && caught(fn() => new \Z77\Module\Mailing\Outbox\RetryVetoes(['newsletter' => NotAProvider::class]), \RuntimeException::class) !== null
    && caught(fn() => new \Z77\Module\Mailing\Outbox\RetryVetoes(['News:letter' => TestSuppressedVeto::class]), \RuntimeException::class) !== null);
$nlDeclared = (require $root . '/packages/module-newsletter/src/App/Config/newsletterConfig.inc.php')['outboxRetryVetoes'] ?? null;
check('U4 module-mailing declares no veto of its own (the key is there, empty); module-newsletter declares `newsletter` => SuppressionRetryVeto (and `signup` => SignUpRetryVeto, ADR-064) — the outbox names no newsletter class',
    (DI::getModuleManager()->getModuleConfig('mailing')?->get('outboxRetryVetoes') ?? null) === [] && $nlDeclared === ['newsletter' => 'Z77\\Module\\Newsletter\\Unsubscribe\\SuppressionRetryVeto', 'signup' => 'Z77\\Module\\Newsletter\\SignUp\\SignUpRetryVeto']
    && !str_contains(implode('', array_map('file_get_contents', glob($package . '/src/*/*.php'))), 'Module\\Newsletter'),
    json_encode($nlDeclared));
$db->executeStatement('DELETE FROM mail_outbox');

// ── S. a permanent SMTP refusal fails at once (MAILING-CLASSIFY-001, 0d) ──

echo "S. SMTP refusals: 5xx to RCPT TO / end of DATA fails at once, 5xx elsewhere (535 AUTH) keeps the retries\n";
$perm = fn(int $code, string $stage) => (new \Z77\Shared\Mail\SmtpReplyException('x', $code, $stage))->isPermanentRefusal();
check('S1 permanent only for a 5xx to RCPT TO or to the end of DATA — not at the greeting, EHLO, STARTTLS, AUTH, MAIL FROM, the DATA command, nor a 4xx',
    $perm(550, 'rcpt-to') && $perm(554, 'data-end') && !$perm(535, 'auth') && !$perm(550, 'mail-from') && !$perm(554, 'greeting') && !$perm(500, 'ehlo')
    && !$perm(554, 'starttls') && !$perm(554, 'data') && !$perm(451, 'rcpt-to') && !$perm(452, 'data-end'));
// A scripted SMTP server in a child process (port 0 — never a fixed one): RCPT to unknown@ → 550,
// user «wrong» → 535, a body with SPAMTEST → 554 at the end of DATA, everything else accepted.
$write('smtp-server.php', <<<'PHP'
<?php
$srv = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if ($srv === false) { fwrite(STDERR, $errstr); exit(1); }
echo substr((string) strrchr(stream_socket_get_name($srv, false), ':'), 1), "\n";
while ($c = @stream_socket_accept($srv, 60)) {
    $say = function (string $l) use ($c): void { fwrite($c, $l . "\r\n"); };
    $say('220 fake.test ESMTP');
    $auth = 0; $user = ''; $inData = false; $data = '';
    while (($line = fgets($c)) !== false) {
        $line = rtrim($line, "\r\n");
        if ($inData) {
            if ($line === '.') { $inData = false; $say(str_contains($data, 'SPAMTEST') ? '554 5.7.1 Message rejected as spam' : '250 2.0.0 queued'); $data = ''; }
            else { $data .= $line . "\n"; }
            continue;
        }
        if ($auth === 1) { $auth = 2; $user = (string) base64_decode($line); $say('334 UGFzc3dvcmQ6'); continue; }
        if ($auth === 2) { $auth = 0; $say($user === 'wrong' ? '535 5.7.8 Authentication credentials invalid' : '235 2.7.0 Authentication successful'); continue; }
        if (str_starts_with($line, 'EHLO')) { fwrite($c, "250-fake.test\r\n250 AUTH LOGIN\r\n"); continue; }
        if ($line === 'AUTH LOGIN') { $auth = 1; $say('334 VXNlcm5hbWU6'); continue; }
        if (str_starts_with($line, 'MAIL FROM:')) { $say('250 2.1.0 ok'); continue; }
        if (str_starts_with($line, 'RCPT TO:')) { $say(str_contains($line, 'unknown@') ? '550 5.1.1 <unknown@example.ch>: Recipient address rejected: User unknown' : '250 2.1.5 ok'); continue; }
        if ($line === 'DATA') { $inData = true; $say('354 End data with <CR><LF>.<CR><LF>'); continue; }
        if ($line === 'QUIT') { $say('221 2.0.0 bye'); break; }
        $say('502 5.5.2 unknown command');
    }
    fclose($c);
}
PHP);
$smtp = proc_open([PHP_BINARY, $base . '/smtp-server.php'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $base . '/smtp-server.log', 'w']], $smtpPipes);
register_shutdown_function(static function () use ($smtp): void {
    if (is_resource($smtp)) { proc_terminate($smtp); }
});
$smtpPort = (int) trim((string) fgets($smtpPipes[1]));
$smtpMailer = fn(string $user) => new Mailer(new \Z77\Shared\Mail\SmtpTransport('127.0.0.1', $smtpPort, 'none', $user, 'secret', 5), 'outbox@example.ch', 'Z77 Test');
$wire = function (string $user, string $to, string $text = 'Hallo') use ($smtpMailer): ?\Throwable {
    try {
        $smtpMailer($user)->send((new \Z77\Shared\Mail\Message())->to($to)->subject('Test')->text($text));
    } catch (\Throwable $e) {
        return $e;
    }
    return null;
};
$rcpt = $wire('max', 'unknown@example.ch');
$auth = $wire('wrong', 'anna@example.ch');
$spam = $wire('max', 'anna@example.ch', 'SPAMTEST');
check('S2 over the wire: the scripted server accepts a good mail (sanity of the double)', $smtpPort > 0 && $wire('max', 'anna@example.ch') === null);
check('S3 a 550 to RCPT TO throws SmtpReplyException 550 / rcpt-to — permanent; the message text is the one it always was',
    $rcpt instanceof \Z77\Shared\Mail\SmtpReplyException && $rcpt->replyCode() === 550 && $rcpt->stage() === 'rcpt-to' && $rcpt->isPermanentRefusal()
    && $rcpt->getMessage() === 'SMTP: unexpected reply 550 5.1.1 <unknown@example.ch>: Recipient address rejected: User unknown (expected 250/251).', $rcpt?->getMessage() ?? 'no exception');
check('S4 a 535 at AUTH throws SmtpReplyException 535 / auth — NOT permanent (a configuration problem every mail hits); it is still a RuntimeException',
    $auth instanceof \Z77\Shared\Mail\SmtpReplyException && $auth instanceof \RuntimeException && $auth->replyCode() === 535 && $auth->stage() === 'auth' && !$auth->isPermanentRefusal(), $auth?->getMessage() ?? 'no exception');
check('S5 a 554 to the end of DATA is permanent too (data-end)', $spam instanceof \Z77\Shared\Mail\SmtpReplyException && $spam->replyCode() === 554 && $spam->stage() === 'data-end' && $spam->isPermanentRefusal());
$em      = $wireDi();
$service = new OutboxService(DI::getUnifiedEntityManager(), $providers, DI::getEmailService(), new JobQueue(DI::getUnifiedEntityManager()));
$sGone   = (int) $service->queue(OutboxDraft::text('unknown@example.ch', 'Zustellung', 'Hallo'), 'max.muster')->getId();
$clockNow = new \DateTimeImmutable('+1 second');
$job(null, $smtpMailer('max'))->run($context());
$sRow = $db->fetchAssociative('SELECT state, attempts, last_error, next_attempt_at FROM mail_outbox WHERE id = ?', [$sGone]);
check('S6 the outbox: a 5xx at RCPT TO → failed at ONCE (attempt 1 of 3), the reply as the reason, out of the queue',
    $sRow['state'] === 'failed' && (int) $sRow['attempts'] === 1 && $sRow['next_attempt_at'] === null
    && $sRow['last_error'] === 'Vom Mailserver dauerhaft abgelehnt: SMTP: unexpected reply 550 5.1.1 <unknown@example.ch>: Recipient address rejected: User unknown (expected 250/251).', json_encode($sRow, JSON_UNESCAPED_UNICODE));
$sAuth = (int) $service->queue(OutboxDraft::text('anna@example.ch', 'Zustellung', 'Hallo'), 'max.muster')->getId();
$clockNow = new \DateTimeImmutable('+1 second');
$job(null, $smtpMailer('wrong'))->run($context());
$sRow = $db->fetchAssociative('SELECT state, attempts, last_error, next_attempt_at FROM mail_outbox WHERE id = ?', [$sAuth]);
check('S7 … a 535 at AUTH → the retry path: queued again, attempt 1, the reply recorded, next attempt in 5 min',
    $sRow['state'] === 'queued' && (int) $sRow['attempts'] === 1 && $sRow['next_attempt_at'] !== null
    && $sRow['last_error'] === 'SMTP: unexpected reply 535 5.7.8 Authentication credentials invalid (expected 235).', json_encode($sRow, JSON_UNESCAPED_UNICODE));
fclose($smtpPipes[0]);
fclose($smtpPipes[1]);
proc_terminate($smtp);
proc_close($smtp);
$db->executeStatement('DELETE FROM mail_outbox');

// ── T. the throttle is a sliding window over what was SENT (MAILING-THROTTLE-001) ──

echo "T. The sliding window: at most batchSize mails in any pauseSeconds (MAILING-THROTTLE-001)\n";
$em        = $wireDi();
$service   = new OutboxService(DI::getUnifiedEntityManager(), $providers, DI::getEmailService(), new JobQueue(DI::getUnifiedEntityManager()));
$transport->sent     = [];
$transport->failWith = null;
$w         = new OutboxSettings(batchSize: 3, pauseSeconds: 180);   // «3 alle 3 Minuten»
$tN        = 0;
$queueN    = function (int $n, string $tag) use ($service, &$tN): void {
    $d = [];
    for ($i = 0; $i < $n; $i++) {
        $tN++;
        $d[] = OutboxDraft::text("{$tag}{$tN}@example.ch", 'Fenster', 'Hallo');
    }
    $service->queueBatch($d, 'max.muster');
};
$wSent     = fn(string $tag): int => (int) $db->fetchOne("SELECT COUNT(*) FROM mail_outbox WHERE state = 'sent' AND recipient_email LIKE ?", [$tag . '%']);
// A clock of whole seconds, a day ahead: every row queued «now» is due, and it only moves forward.
$t0        = new \DateTimeImmutable(date('Y-m-d H:i:s', time() + 86400));
$at        = function (int $s) use (&$clockNow, $t0): void { $clockNow = $t0->modify("+{$s} seconds"); };

$queueN(3, 'tw');
$at(0);
$w1 = $job($w)->run($context());
check('T1 three mails, the window empty: all three go out and the outbox is DONE (the entry finishes)', $wSent('tw') === 3 && $w1->isDone(), $w1->getNote());
$queueN(2, 'tw');                   // queued right after the outbox emptied — a fresh entry from ensureJobQueued()
$at(20);
$w2 = $job($w)->run($context());
check('T2 a FRESH entry 20 s later finds the window full: nothing sent, nothing failed, again with notBefore = until the oldest send leaves (180 + 1 − 20 = 161) — not the next runner pass',
    $wSent('tw') === 3 && $w2->wantsMore() && $w2->getNotBefore() === 161 && str_contains($w2->getNote(), 'window full')
    && (int) $db->fetchOne("SELECT COUNT(*) FROM mail_outbox WHERE recipient_email LIKE 'tw%' AND state = 'queued' AND attempts = 0") === 2, $w2->getNote() . ' / ' . $w2->getNotBefore());
$at(180);
$w3 = $job($w)->run($context());
check('T3 at exactly pauseSeconds the stored second still counts (sent_at rounds up): nothing sent, again in 1 s (at least 1)', $wSent('tw') === 3 && $w3->wantsMore() && $w3->getNotBefore() === 1, (string) $w3->getNotBefore());
$at(181);
$w4 = $job($w)->run($context());
check('T4 once the window has freed the waiting two go out and the outbox is done', $wSent('tw') === 5 && $w4->isDone(), $w4->getNote());

// A refilling caller — the newsletter's chunk pacing: every minute it tops its mails up to batchSize,
// and every runner pass a slice runs (the worst case: a fresh entry each time, no notBefore honoured).
$tN = 0;
for ($m = 0; $m < 15; $m++) {
    $at(1000 + 60 * $m);
    $waitingTr = (int) $db->fetchOne("SELECT COUNT(*) FROM mail_outbox WHERE recipient_email LIKE 'tr%' AND state = 'queued'");
    if ($waitingTr < $w->batchSize) {
        $queueN($w->batchSize - $waitingTr, 'tr');
    }
    $job($w)->run($context());
}
$times = array_map('strtotime', $db->fetchFirstColumn("SELECT sent_at FROM mail_outbox WHERE recipient_email LIKE 'tr%' AND state = 'sent' ORDER BY sent_at"));
$worst = 0;
foreach ($times as $s) {
    $worst = max($worst, count(array_filter($times, fn(int $u) => $u >= $s && $u < $s + 180)));
}
check('T5 a caller refilling every minute over 15 passes: never more than batchSize (3) within any 180 s — 12 sent (passes 0, 4, 8, 12), not 45 (3 per pass, the gap before 2026-12-05)',
    $worst === 3 && count($times) === 12, 'worst ' . $worst . ', sent ' . count($times));
$db->executeStatement("DELETE FROM mail_outbox WHERE state = 'queued'");   // the caller's last top-up, still waiting

$at(5000);
$queueN(1, 'tl');
$l1 = $job($w)->run($context());
$at(5010);
$queueN(1, 'tl');
$l2 = $job($w)->run($context());
check('T6 a lone mail goes out at once while the window has room — also a second one 10 s later (2 of 3 places used)', $wSent('tl') === 2 && $l1->isDone() && $l2->isDone(), $l1->getNote() . ' / ' . $l2->getNote());

$at(6000);
$queueN(7, 'tz');
$zero = new OutboxSettings(batchSize: 3, pauseSeconds: 0);
$z1 = $job($zero)->run($context());
$z2 = $job($zero)->run($context());   // the same second: no window
$z3 = $job($zero)->run($context());
check('T7 pauseSeconds 0 is unchanged: batchSize (3) per slice, again at once (notBefore 0), no window — 3, 3, 1 within the same second, then done',
    $wSent('tz') === 7 && $z1->wantsMore() && $z1->getNotBefore() === 0 && $z2->wantsMore() && $z3->isDone(), $z1->getNotBefore() . ' / ' . $z3->getNote());

$at(7000);
$queueN(3, 'tf');
$transport->failWith = '451 4.7.1 Try again later';
$f1 = $job($w)->run($context());   // three attempts, each refused for now → retry in 5 min (7300)
$transport->failWith = null;
check('T8 retries: three refused attempts keep the backoff (next attempt in 5 min) and the job waits for it (300 s), not less than pauseSeconds',
    $wSent('tf') === 0 && (int) $db->fetchOne("SELECT COUNT(*) FROM mail_outbox WHERE recipient_email LIKE 'tf%' AND state = 'queued' AND attempts = 1") === 3 && $f1->getNotBefore() === 300, (string) $f1->getNotBefore());
$at(7250);
$queueN(3, 'tg');
$f2 = $job($w)->run($context());
check('T9 … before the retries are due the window has room: three fresh mails go out, the retries stay untouched (backoff), the job waits for the window (181 s)',
    $wSent('tg') === 3 && $wSent('tf') === 0 && (int) $db->fetchOne("SELECT COUNT(*) FROM mail_outbox WHERE recipient_email LIKE 'tf%' AND attempts = 1") === 3 && $f2->getNotBefore() === 181, (string) $f2->getNotBefore());
$at(7300);
$f3 = $job($w)->run($context());
check('T10 … the retries are DUE but the window is full: nothing sent, again when it frees (7250 + 181 − 7300 = 131)', $wSent('tf') === 0 && $f3->getNotBefore() === 131, (string) $f3->getNotBefore());
$at(7431);
$f4 = $job($w)->run($context());
check('T11 … once it has freed the three retries go out (attempt 2), the outbox is done', $wSent('tf') === 3 && $f4->isDone()
    && (int) $db->fetchOne("SELECT COUNT(*) FROM mail_outbox WHERE recipient_email LIKE 'tf%' AND attempts = 2") === 3, $f4->getNote());
$db->executeStatement('DELETE FROM mail_outbox');
$transport->sent = [];

// ── M. source guards ─────────────────────────────────────────────────────

echo "M. Source guards\n";
$sources = [];
foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($package, \FilesystemIterator::SKIP_DOTS)) as $f) {
    if (str_ends_with($f->getFilename(), '.php')) { $sources[str_replace('\\', '/', $f->getPathname())] = (string) file_get_contents($f->getPathname()); }
}
$offending = fn(string $pattern) => array_keys(array_filter($sources, fn($s) => preg_match($pattern, $s) === 1));
check('M1 no superglobals (Rule 4)', $offending('/\$_(GET|POST|SERVER|REQUEST)\b/') === [], implode(', ', $offending('/\$_(GET|POST|SERVER|REQUEST)\b/')));
check('M2 no response instantiated directly (Rule 3) and no sleep() in the job (it holds its lock)', $offending('/new\s+(Html|Fetch|Json|Redirect)Response\b/') === [] && $offending('/\bu?sleep\s*\(/') === []);
check('M3 the templates carry no <script>, no inline handler, no innerHTML (Rule 7)', array_filter($sources, fn($s, $p) => str_contains($p, '/res/view/') && (stripos($s, '<script') !== false || preg_match('/\son[a-z]+\s*=/i', $s) === 1 || str_contains($s, 'innerHTML')), ARRAY_FILTER_USE_BOTH) === []);
check('M4 the outbox knows no document module (no use of debtor / order / contact)', $offending('/Z77\\\\Module\\\\(Debtor|Order|Contact)\\\\/') === []);
check('M5 the service never sends: OutboxService has no Mailer / transport', !str_contains($sources[$package . '/src/Outbox/OutboxService.php'], 'Mailer') && !str_contains($sources[$package . '/src/Outbox/OutboxService.php'], '->send('));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
