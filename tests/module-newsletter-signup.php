<?php

/**
 * module-newsletter-signup harness (CLI) — the public sign-up of module-newsletter (ADR-064,
 * docs/03-development/newsletter-sign-up-bauplan.md), one section per stage, against a REAL MariaDB
 * (throwaway schema per run) created by the module's own MIGRATION through the `z77-db` application.
 *
 * Stage 1 — the data model (2026-12-18):
 *
 *   - (E) offline: the two entities `SignUp\Entities\SignUpRequest` and `SignUpMail` are announced in
 *     `doctrineEntities`; their mapping names the tables without the module prefix (plan S3), the three
 *     indexes of the request and the one of the mail, NO unique constraint (decision 2); a new request
 *     is `pending` with everything else empty, its address trimmed and lower-cased, its payload JSON; the
 *     constructor refuses what the columns cannot hold; the convention repositories resolve;
 *   - (A) `migrate` on an empty database creates both tables (InnoDB / utf8mb4_unicode_ci, the column
 *     types of the plan), the indexes and no unique index on the address, no foreign key; a second
 *     migrate is a no-op; `diff` reports NO change; `down()` and `up()` again; the migration is
 *     expand-only; two requests and two mail rows of ONE address live side by side; a request
 *     round-trips through the ORM.
 *
 * Later stages add their sections (R, HO, T, Q, P, C, O, F, D — the plan's §6).
 *
 * Run: php tests/module-newsletter-signup.php   (or php tests/run.php module-newsletter-signup)
 * The offline section (E) runs without a database; the DB sections need a reachable MariaDB with
 * credentials in `%USERPROFILE%\.z77\mariadb.txt` or Z77_TEST_DB_*, else they print SKIPPED. Nothing is
 * written into the repository; the schema `z77test_<random>` and the temp installation are removed at
 * the end.
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "module-newsletter-signup: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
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
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Z77\Core\DI;
use Z77\Core\Libraries\CacheManager;
use Z77\Core\Libraries\ConfigManager;
use Z77\Core\Libraries\FileFinder;
use Z77\Core\Services\I18n;
use Z77\Core\Services\ModuleManager;
use Z77\Module\Newsletter\SignUp\Entities\SignUpMail;
use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest;
use Z77\Module\Newsletter\SignUp\Repositories\SignUpMailRepository;
use Z77\Module\Newsletter\SignUp\Repositories\SignUpRequestRepository;
use Z77\Persistence\Doctrine\Bootstrap as DoctrineBootstrap;
use Z77\Persistence\Doctrine\Console\MigrationDirectories;
use Z77\Persistence\Doctrine\Console\MigrationsApplication;
use Z77\Persistence\Resolver\DataSourceResolver;
use Z77\Persistence\Resolver\RepositoryConvention;
use Z77\Persistence\Resolver\UnifiedEntityManager;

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

// ── throwaway installation ───────────────────────────────────────────────

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-newsletter-signup-' . getmypid();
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
$root      = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$package   = $root . '/packages/module-newsletter';
$migrations = static fn(): array => glob($package . '/res/migrations/Version*.php') ?: [];
$shipped   = $migrations();
$cleanup   = ['db' => null];
register_shutdown_function(static function () use (&$cleanup, $rm, $base, $migrations, $shipped): void {
    if ($cleanup['db'] !== null) {
        [$admin, $dbName] = $cleanup['db'];
        try { $admin->executeStatement("DROP DATABASE IF EXISTS `{$dbName}`"); } catch (\Throwable) {}
    }
    foreach (array_diff($migrations(), $shipped) as $stray) { @unlink($stray); }   // never leave a generated file behind
    $rm($base);
});

$write('config/vendor/fileFinder.inc.php', '<?php return ' . var_export([
    'resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'],
    'namespaces'  => [
        'Z77\\Module\\Newsletter\\' => ['sourcePaths' => [$base . '/override/module/newsletter', $package]],
        'Z77\\Shared\\'             => ['sourcePaths' => [$root . '/packages/kernel/shared']],
    ],
], true) . ';');
$write('config/vendor/moduleManager.inc.php', '<?php return ' . var_export([
    'modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'newsletter',
    'modules' => ['newsletter' => []],
], true) . ';');
$write('config/systemConfig.inc.php', "<?php return ['canonicalBaseUrl' => '', 'baseCurrency' => 'CHF'];");
$write('config/i18n.inc.php', "<?php return ['defaultLanguage' => 'de', 'languages' => ['de', 'fr']];");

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
    ;
    DI::getCacheManager()->setCacheDir($base . '/var/cache');

    return DI::getUnifiedEntityManager();
};
$em = $wireDi();

$now     = new DateTimeImmutable('2026-12-18 10:00:00');
$week    = $now->modify('+168 hours');
$hashOf  = static fn(string $seed): string => hash('sha256', $seed);
$newRequest = static fn(string $email, array $payload = [], string $key = 'newsletter', string $language = 'de'): SignUpRequest
    => new SignUpRequest($key, $email, $language, $payload, hash('sha256', $key . '|' . mb_strtolower(trim($email)) . '|' . json_encode($payload)), bin2hex(random_bytes(32)), $now, $week);

// ── E. the entities (offline) ────────────────────────────────────────────

echo "E. Entities (offline: announcement, mapping, a new request, refusals, repositories)\n";

$announced = DI::getModuleManager()->getDoctrineEntities();
check('E1 both entities are announced through the module config\'s `doctrineEntities`',
    in_array(SignUpRequest::class, $announced, true) && in_array(SignUpMail::class, $announced, true), json_encode($announced));

/** @return array{table: string, indexes: array<string, list<string>>, unique: int} the mapping attributes of $class */
$mapping = static function (string $class): array {
    $ref     = new ReflectionClass($class);
    $table   = $ref->getAttributes(ORM\Table::class)[0]->newInstance()->name;
    $indexes = [];
    foreach ($ref->getAttributes(ORM\Index::class) as $a) {
        $i = $a->newInstance();
        $indexes[$i->name] = $i->columns;
    }

    return ['table' => $table, 'indexes' => $indexes, 'unique' => count($ref->getAttributes(ORM\UniqueConstraint::class))];
};
$requestMap = $mapping(SignUpRequest::class);
$mailMap    = $mapping(SignUpMail::class);
check('E2 the tables carry no module prefix (plan S3): `signup_request`, `signup_mail`',
    $requestMap['table'] === 'signup_request' && $mailMap['table'] === 'signup_mail', json_encode([$requestMap['table'], $mailMap['table']]));
check('E3 the request maps the three indexes of the plan — (email, handover_key, created_at), (state, created_at), (payload_hash, state) — and NO unique constraint (decision 2)',
    $requestMap['indexes'] === [
        'idx_signup_request_email'   => ['email', 'handover_key', 'created_at'],
        'idx_signup_request_state'   => ['state', 'created_at'],
        'idx_signup_request_payload' => ['payload_hash', 'state'],
    ] && $requestMap['unique'] === 0, json_encode($requestMap));
check('E4 the mail row maps (email, handover_key, queued_at) and no unique constraint',
    $mailMap['indexes'] === ['idx_signup_mail_email' => ['email', 'handover_key', 'queued_at']] && $mailMap['unique'] === 0, json_encode($mailMap));

$secret = bin2hex(random_bytes(32));
$fresh  = new SignUpRequest('newsletter', '  Anna.Muster@Example.CH ', 'fr', ['email' => 'anna.muster@example.ch', 'note' => 'Grüsse / «x»'], $hashOf('a'), $secret, $now, $week);
check('E5 a new request: no id, the key, the address trimmed and lower-cased, the language, the hash and secret as given, `pending`',
    $fresh->getId() === null && $fresh->getHandOverKey() === 'newsletter' && $fresh->getEmail() === 'anna.muster@example.ch' && $fresh->getLanguage() === 'fr'
    && $fresh->getPayloadHash() === $hashOf('a') && $fresh->getSecret() === $secret && $fresh->getState() === SignUpRequest::STATE_PENDING);
check('E6 … the payload back as given (JSON, unicode and slashes unescaped), created = updated = the submit, expires as given',
    $fresh->getPayload() === ['email' => 'anna.muster@example.ch', 'note' => 'Grüsse / «x»']
    && $fresh->getCreatedAt() == $now && $fresh->getUpdatedAt() == $now && $fresh->getExpiresAt() == $week);
check('E7 … nothing confirmed, no result, no error, no attempt, no mail note',
    $fresh->getConfirmedAt() === null && $fresh->getConfirmedBy() === '' && $fresh->getReleaseOrigin() === '' && $fresh->getActor() === ''
    && $fresh->getResult() === '' && $fresh->getResultText() === '' && $fresh->getError() === '' && $fresh->getAttempts() === 0 && $fresh->getMailNote() === '');
check('E8 the states, who confirmed, the results and the mail notes are the plan\'s words (stage 1, S4)',
    SignUpRequest::STATES === ['pending', 'confirmed', 'handed_over', 'failed']
    && [SignUpRequest::CONFIRMED_BY_PERSON, SignUpRequest::CONFIRMED_BY_OPERATOR] === ['person', 'operator']
    && [SignUpRequest::RESULT_DONE, SignUpRequest::RESULT_REFUSED] === ['done', 'refused']
    && [SignUpRequest::MAIL_NOTE_UNDELIVERABLE, SignUpRequest::MAIL_NOTE_CAP, SignUpRequest::MAIL_NOTE_DOOR, SignUpRequest::MAIL_NOTE_OUTBOX] === ['undeliverable', 'cap', 'door', 'outbox']);
$refusals = [
    'an empty key'            => fn() => new SignUpRequest('', 'a@example.ch', 'de', [], $hashOf('x'), $secret, $now, $week),
    'a key of 33 characters'  => fn() => new SignUpRequest(str_repeat('k', 33), 'a@example.ch', 'de', [], $hashOf('x'), $secret, $now, $week),
    'an empty address'        => fn() => new SignUpRequest('newsletter', '   ', 'de', [], $hashOf('x'), $secret, $now, $week),
    'an address of 255'       => fn() => new SignUpRequest('newsletter', str_repeat('a', 244) . '@example.ch', 'de', [], $hashOf('x'), $secret, $now, $week),
    'a language of 6'         => fn() => new SignUpRequest('newsletter', 'a@example.ch', 'de-CH-x', [], $hashOf('x'), $secret, $now, $week),
    'a hash that is no hex64' => fn() => new SignUpRequest('newsletter', 'a@example.ch', 'de', [], strtoupper($hashOf('x')), $secret, $now, $week),
    'a short secret'          => fn() => new SignUpRequest('newsletter', 'a@example.ch', 'de', [], $hashOf('x'), substr($secret, 1), $now, $week),
    'an expiry at the submit' => fn() => new SignUpRequest('newsletter', 'a@example.ch', 'de', [], $hashOf('x'), $secret, $now, $now),
];
$notRefused = [];
foreach ($refusals as $what => $fn) {
    if (caught($fn, \InvalidArgumentException::class) === null) { $notRefused[] = $what; }
}
check('E9 the constructor refuses what the columns cannot hold: ' . implode(', ', array_keys($refusals)), $notRefused === [], implode(', ', $notRefused));
check('E10 an address of exactly 254 characters and a payload that cannot be JSON: the first is taken, the second throws',
    (new SignUpRequest('newsletter', str_repeat('a', 243) . '@example.ch', 'de', [], $hashOf('x'), $secret, $now, $week))->getEmail() === str_repeat('a', 243) . '@example.ch'
    && caught(fn() => new SignUpRequest('newsletter', 'a@example.ch', 'de', ['x' => "\xB1\x31"], $hashOf('x'), $secret, $now, $week), \JsonException::class) !== null);
$mail = new SignUpMail(7, ' Anna.Muster@Example.CH', 'newsletter', $now);
check('E11 a mail row: the request id, the address trimmed and lower-cased, the key, the time',
    $mail->getId() === null && $mail->getRequestId() === 7 && $mail->getEmail() === 'anna.muster@example.ch' && $mail->getHandOverKey() === 'newsletter' && $mail->getQueuedAt() == $now);
check('E12 the convention resolves the two repositories (`SignUp\\Repositories\\…Repository`)',
    RepositoryConvention::specificRepository(SignUpRequest::class) === SignUpRequestRepository::class
    && RepositoryConvention::specificRepository(SignUpMail::class) === SignUpMailRepository::class);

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
// The database default is general_ci on purpose: the tables must name their own collation.
$admin->executeStatement("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$cleanup['db'] = [$admin, $dbName];
$write('config/client/database.inc.php', '<?php return ' . var_export([
    'host' => $credentials['host'], 'port' => null, 'name' => $dbName,
    'user' => $credentials['user'], 'password' => $credentials['password'],
], true) . ';');
$em = $wireDi();
$db = DriverManager::getConnection(['driver' => 'pdo_mysql', 'dbname' => $dbName] + [
    'host' => $credentials['host'], 'user' => $credentials['user'], 'password' => $credentials['password'],
]);

/** @return array{0: int, 1: string} exit code and output of a `z77-db` command */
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
$tables  = static fn(): array => array_map('strtolower', $db->createSchemaManager()->listTableNames());
$ours    = ['signup_mail', 'signup_request'];
$indexes = static fn(string $table): array => $db->fetchAllKeyValue(
    "SELECT INDEX_NAME, CONCAT(IF(NON_UNIQUE = 0, 'U:', ''), GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? GROUP BY INDEX_NAME, NON_UNIQUE ORDER BY INDEX_NAME",
    [$dbName, $table]);
$columns = static fn(string $table): array => array_map(
    static fn(array $c): string => $c['COLUMN_TYPE'] . ($c['IS_NULLABLE'] === 'YES' ? ' null' : ''),
    array_column($db->fetchAllAssociative('SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$dbName, $table]), null, 'COLUMN_NAME')
);

// ── A. the migration ─────────────────────────────────────────────────────

echo "A. Migration (z77-db migrate on an empty database, diff, indexes, two rows of one address)\n";
$dirs = MigrationDirectories::collect(DI::getModuleManager(), DI::getFileFinder());
check('A1 the module\'s res/migrations is collected under Z77\\Module\\Newsletter\\Migrations', ($dirs['Z77\\Module\\Newsletter\\Migrations'] ?? '') === $package . '/res/migrations', json_encode($dirs));
check('A2 the database is empty', $tables() === []);
[$code, $out] = $run(['command' => 'migrate']);
check('A3 migrate exits 0' . ($code !== 0 ? " — got {$code}: " . trim($out) : ''), $code === 0);
$executed = $db->fetchFirstColumn('SELECT version FROM schema_migration');
check('A4 Version20261218120000 ran', in_array('Z77\\Module\\Newsletter\\Migrations\\Version20261218120000', $executed, true), implode(', ', $executed));
$info = $db->fetchAllKeyValue("SELECT TABLE_NAME, CONCAT(ENGINE, '/', TABLE_COLLATION) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE 'signup%' ORDER BY TABLE_NAME", [$dbName]);
check('A5 both tables exist, InnoDB / utf8mb4_unicode_ci although the database default is general_ci (the address compares as the marketing records do)',
    $info === ['signup_mail' => 'InnoDB/utf8mb4_unicode_ci', 'signup_request' => 'InnoDB/utf8mb4_unicode_ci'], json_encode($info));
$requestColumns = $columns('signup_request');
check('A6 signup_request: the columns and types of the plan, only confirmed_at nullable',
    $requestColumns === [
        'id' => 'int(11)', 'handover_key' => 'varchar(32)', 'email' => 'varchar(254)', 'language' => 'varchar(5)', 'payload' => 'longtext',
        'payload_hash' => 'char(64)', 'secret' => 'char(64)', 'state' => 'varchar(12)', 'created_at' => 'datetime', 'expires_at' => 'datetime',
        'confirmed_at' => 'datetime null', 'confirmed_by' => 'varchar(8)', 'release_origin' => 'varchar(190)', 'actor' => 'varchar(64)',
        'result' => 'varchar(8)', 'result_text' => 'varchar(500)', 'error' => 'varchar(1000)', 'attempts' => 'int(11)', 'mail_note' => 'varchar(32)',
        'updated_at' => 'datetime',
    ], json_encode($requestColumns));
$mailColumns = $columns('signup_mail');
check('A7 signup_mail: id, request_id, email VARCHAR(254), handover_key VARCHAR(32), queued_at',
    $mailColumns === ['id' => 'int(11)', 'request_id' => 'int(11)', 'email' => 'varchar(254)', 'handover_key' => 'varchar(32)', 'queued_at' => 'datetime'], json_encode($mailColumns));
check('A8 the indexes: signup_request (email, handover_key, created_at), (state, created_at), (payload_hash, state); signup_mail (email, handover_key, queued_at)',
    $indexes('signup_request') === ['idx_signup_request_email' => 'email,handover_key,created_at', 'idx_signup_request_payload' => 'payload_hash,state', 'idx_signup_request_state' => 'state,created_at', 'PRIMARY' => 'U:id']
    && $indexes('signup_mail') === ['idx_signup_mail_email' => 'email,handover_key,queued_at', 'PRIMARY' => 'U:id'],
    json_encode([$indexes('signup_request'), $indexes('signup_mail')]));
$unique = $db->fetchFirstColumn("SELECT DISTINCT CONCAT(TABLE_NAME, '.', INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE 'signup%' AND NON_UNIQUE = 0 AND INDEX_NAME <> 'PRIMARY'", [$dbName]);
check('A9 no unique index besides the primary key — in particular none on the address (decision 2)', $unique === [], implode(', ', $unique));
$fks = $db->fetchFirstColumn("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND TABLE_NAME LIKE 'signup%' AND REFERENCED_TABLE_NAME IS NOT NULL", [$dbName]);
check('A10 no foreign key (request_id is a plain column)', $fks === []);
[$code, $out] = $run(['command' => 'migrate']);
check('A11 a second migrate is a no-op', $code === 0 && str_contains($out, 'Already at the latest version'), trim($out));
$before = $migrations();
[$code, $out] = $run(['command' => 'diff', '--namespace' => 'Z77\\Module\\Newsletter\\Migrations']);
$after = $migrations();
foreach (array_diff($after, $before) as $stray) { @unlink($stray); }
check('A12 diff after migrate reports NO change — mapping and migration agree', $code !== 0 && str_contains($out, 'No changes detected') && $after === $before, trim($out));
$source = (string) file_get_contents($package . '/res/migrations/Version20261218120000.php');
$up     = substr($source, 0, (int) strpos($source, 'function down'));
check('A13 the migration is expand-only and schema only: two CREATE TABLE in up(), no DROP, no ALTER, no data statement',
    substr_count($up, 'CREATE TABLE') === 2 && preg_match('/\b(DROP|ALTER|INSERT|UPDATE|DELETE)\b/', $up) !== 1);
[$downCode, $downOut] = $run(['command' => 'migrate', 'version' => 'prev']);
$afterDown = array_values(array_intersect($ours, $tables()));
[$upCode, $upOut] = $run(['command' => 'migrate']);
check('A14 down() drops both tables (development only), up() brings them back',
    $downCode === 0 && $afterDown === [] && $upCode === 0 && array_values(array_intersect($ours, $tables())) === $ours, trim($downOut . $upOut));

$em = $wireDi();
$first  = $newRequest(' Hans@Example.ch', ['email' => 'hans@example.ch', 'gift' => 'Anna']);
$second = $newRequest('hans@example.ch', ['email' => 'hans@example.ch', 'gift' => 'Beat']);
$twin   = $newRequest('HANS@example.ch', ['email' => 'hans@example.ch', 'gift' => 'Anna']);
$em->persist($first);
$em->persist($second);
$em->persist($twin);
$em->flush();
$rows = $db->fetchAllAssociative("SELECT id, email, state, payload_hash FROM signup_request WHERE email = 'hans@example.ch' ORDER BY id");
check('A15 two requests of ONE address live side by side, each its own row and id (decision 2: two gift subscriptions)',
    count($rows) === 3 && count(array_unique(array_column($rows, 'id'))) === 3 && array_unique(array_column($rows, 'state')) === ['pending'], json_encode($rows));
check('A16 the table itself does not refuse an identical submit (same hash, both pending) — that is the service\'s check behind the per-address lock (stage 3)',
    $rows[0]['payload_hash'] === $rows[2]['payload_hash'] && $rows[0]['payload_hash'] !== $rows[1]['payload_hash']);
$em->persist(new SignUpMail((int) $first->getId(), 'hans@example.ch', 'newsletter', $now));
$em->persist(new SignUpMail((int) $second->getId(), 'Hans@Example.ch', 'newsletter', $now->modify('+5 minutes')));
$em->flush();
$mailRows = $db->fetchAllAssociative("SELECT request_id, email FROM signup_mail WHERE email = 'hans@example.ch' ORDER BY id");
check('A17 two mail rows of one address side by side, lower-cased, each with its request id',
    $mailRows === [['request_id' => (string) $first->getId(), 'email' => 'hans@example.ch'], ['request_id' => (string) $second->getId(), 'email' => 'hans@example.ch']]
    || $mailRows === [['request_id' => $first->getId(), 'email' => 'hans@example.ch'], ['request_id' => $second->getId(), 'email' => 'hans@example.ch']],
    json_encode($mailRows));
check('A18 the address compares case-insensitively in the column (utf8mb4_unicode_ci): «HANS@EXAMPLE.CH» finds the three requests',
    (int) $db->fetchOne("SELECT COUNT(*) FROM signup_request WHERE email = 'HANS@EXAMPLE.CH'") === 3);

$id = (int) $second->getId();
$em = $wireDi();
$read = $em->getRepository(SignUpRequest::class);
$back = $read->find($id);
check('A19 a fresh request reads the row through the convention repository: everything round-trips (payload, hash, times, empty fields)',
    $read instanceof SignUpRequestRepository && $back instanceof SignUpRequest && $back->getId() === $id && $back->getEmail() === 'hans@example.ch'
    && $back->getHandOverKey() === 'newsletter' && $back->getLanguage() === 'de' && $back->getPayload() === ['email' => 'hans@example.ch', 'gift' => 'Beat']
    && $back->getPayloadHash() === $second->getPayloadHash() && $back->getSecret() === $second->getSecret() && $back->getState() === 'pending'
    && $back->getCreatedAt() == $now && $back->getExpiresAt() == $week && $back->getUpdatedAt() == $now && $back->getConfirmedAt() === null
    && $back->getConfirmedBy() === '' && $back->getResult() === '' && $back->getAttempts() === 0 && $back->getMailNote() === '');
$db->executeStatement("UPDATE signup_request SET payload = '' WHERE id = ?", [$id]);
$em = $wireDi();
check('A20 an emptied payload (\'\', decision 19) reads as []', $em->getRepository(SignUpRequest::class)->find($id)?->getPayload() === []);
check('A21 the mail rows through their convention repository', $em->getRepository(SignUpMail::class) instanceof SignUpMailRepository
    && count($em->getRepository(SignUpMail::class)->findBy(['email' => 'hans@example.ch'])) === 2);
$long = $newRequest(str_repeat('b', 243) . '@example.ch', ['text' => str_repeat('ü', 70000)]);
$em->persist($long);
$em->flush();
check('A22 an address of 254 characters and a payload over 64 KiB are stored whole (LONGTEXT)',
    $db->fetchOne('SELECT CHAR_LENGTH(email) FROM signup_request WHERE id = ?', [$long->getId()]) == 254
    && (int) $db->fetchOne('SELECT LENGTH(payload) FROM signup_request WHERE id = ?', [$long->getId()]) > 140000);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
