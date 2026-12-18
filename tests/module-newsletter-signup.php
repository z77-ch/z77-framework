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
 * Stage 2 — the hand-over registry, the texts, the default hand-over (2026-12-18):
 *
 *   - (R) offline: the registry `signUpHandOvers` — the built-in key, an extension file of a project module
 *     and of the override, a bad key, a duplicate with another class, a class without the interface,
 *     `linkHours()` 0 / 169, an empty or broken mail cap, a class of a missing package skipped; the
 *     contract's defaults (`AbstractSignUpHandOver`), `HandOverResult`, the request value object; the texts
 *     `signUpTexts` — a replaced sentence, an unknown key, a wrong placeholder; `SignUp\` reads nothing of
 *     the newsletter but the three types the contract names (plan S2);
 *   - (HO) the default hand-over `Marketing\NewsletterSignUp` on each record state × the person's click and
 *     the operator's release: no record, never asked, `active`, `unsubscribed`, a «no» on the suppression
 *     list alone, `undeliverable`; the language of a new and of a known record; a second call for the same
 *     request changes nothing; `consentByPerson()` with first name and Briefanrede; the mail veto
 *     `Marketing\UndeliverableVeto`; the hand-over inside the framework's unit of work and writers' lock.
 *
 * Later stages add their sections (T, Q, P, C, O, F, D — the plan's §6).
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
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Marketing\MarketingRecords;
use Z77\Module\Newsletter\Marketing\NewsletterSignUp;
use Z77\Module\Newsletter\Marketing\UndeliverableVeto;
use Z77\Module\Newsletter\SignUp\AbstractSignUpHandOver;
use Z77\Module\Newsletter\SignUp\Entities\SignUpMail;
use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest;
use Z77\Module\Newsletter\SignUp\HandOverResult;
use Z77\Module\Newsletter\SignUp\MailVeto;
use Z77\Module\Newsletter\SignUp\Repositories\SignUpMailRepository;
use Z77\Module\Newsletter\SignUp\Repositories\SignUpRequestRepository;
use Z77\Module\Newsletter\SignUp\SignUpHandOver;
use Z77\Module\Newsletter\SignUp\SignUpHandOvers;
use Z77\Module\Newsletter\SignUp\SignUpRequest as HandOverRequest;
use Z77\Module\Newsletter\SignUp\SignUpTexts;
use Z77\Module\Newsletter\Source\OptionalSource;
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

/** The message $fn throws, '' when it does not throw. */
function thrown(callable $fn): string
{
    try { $fn(); } catch (\Throwable $e) { return $e->getMessage(); }
    return '';
}

// ── the hand-overs a project would write (section R) ─────────────────────

final class HarnessGiftHandOver extends AbstractSignUpHandOver
{
    public function title(): string { return 'Geschenkabo'; }
    public function linkHours(): int { return 24; }
    public function mailCap(): array { return [3600 => 3, 86400 => 6]; }
    public function allowsRelease(): bool { return true; }
    public function summary(array $payload): array { return ['Für: ' . ($payload['gift'] ?? '')]; }
    public function handOver(HandOverRequest $request, MarketingRecords $records): HandOverResult { return HandOverResult::done('Abo ' . $request->id); }
}

final class HarnessOtherHandOver extends AbstractSignUpHandOver
{
    public function title(): string { return 'Anderes'; }
    public function handOver(HandOverRequest $request, MarketingRecords $records): HandOverResult { return HandOverResult::done('x'); }
}

final class HarnessNotAHandOver
{
}

final class HarnessArgHandOver extends AbstractSignUpHandOver
{
    public function __construct(public string $needed) {}
    public function title(): string { return 'Mit Argument'; }
    public function handOver(HandOverRequest $request, MarketingRecords $records): HandOverResult { return HandOverResult::done('x'); }
}

/** Its declarations are set per case. */
final class HarnessRangeHandOver extends AbstractSignUpHandOver
{
    public static string $title = 'Bereich';
    public static int $hours = 168;
    public static array $cap = [86400 => 1];
    public function title(): string { return self::$title; }
    public function linkHours(): int { return self::$hours; }
    public function mailCap(): array { return self::$cap; }
    public function handOver(HandOverRequest $request, MarketingRecords $records): HandOverResult { return HandOverResult::done('x'); }
}

/** Of a package that may be missing; counts how often it was built. */
final class HarnessOptionalHandOver extends AbstractSignUpHandOver implements OptionalSource
{
    public static bool $available = false;
    public static int $made = 0;
    public function __construct() { self::$made++; }
    public static function available(): bool { return self::$available; }
    public function title(): string { return 'Optional'; }
    public function handOver(HandOverRequest $request, MarketingRecords $records): HandOverResult { return HandOverResult::done('x'); }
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
        'Z77\\Module\\Shop\\'       => ['sourcePaths' => [$base . '/project/shop']],   // a project module of its own (section R)
        'Z77\\Shared\\'             => ['sourcePaths' => [$root . '/packages/kernel/shared']],
    ],
], true) . ';');
$write('config/vendor/moduleManager.inc.php', '<?php return ' . var_export([
    'modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'newsletter',
    'modules' => ['newsletter' => [], 'shop' => []],
], true) . ';');
$write('project/shop/src/App/Config/shopConfig.inc.php', "<?php return ['viewArea' => false];");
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

// ── R. the hand-over registry, the contract, the texts (offline) ─────────

echo "R. Registry `signUpHandOvers`, the contract types, the texts `signUpTexts` (offline)\n";
$shopFile     = static fn(string $key): string => "project/shop/src/App/Config/{$key}Config.inc.php";
$overrideFile = static fn(string $key): string => "override/module/newsletter/src/App/Config/{$key}Config.inc.php";
$declare      = static function (string $file, array $entries) use ($write): void {
    $write($file, '<?php return ' . var_export($entries, true) . ';');
};
$registry = static fn(): SignUpHandOvers => SignUpHandOvers::fromModules(DI::getModuleManager());

$em      = $wireDi();
$builtIn = $registry();
check('R1 the built-in registry: `newsletter` ⇒ Marketing\\NewsletterSignUp, declared in newsletterConfig; an unknown key is null; `signUpTexts` shipped empty',
    DI::getModuleManager()->getModuleConfig('newsletter')?->get('signUpHandOvers') === ['newsletter' => NewsletterSignUp::class]
    && array_keys($builtIn->all()) === ['newsletter'] && $builtIn->get('newsletter') instanceof NewsletterSignUp && NewsletterSignUp::KEY === 'newsletter'
    && $builtIn->get('geschenkabo') === null && DI::getModuleManager()->getModuleConfig('newsletter')?->get('signUpTexts') === [],
    json_encode(array_map(static fn(object $h): string => $h::class, $builtIn->all())));
$default = $builtIn->get('newsletter');
check('R2 the default hand-over declares: title «Newsletter», 168 hours, one mail per address and day, the operator may release (owner Q6 b), no summary lines',
    $default->title() === 'Newsletter' && $default->linkHours() === 168 && $default->mailCap() === [86400 => 1] && $default->allowsRelease() === true
    && $default->summary(['email' => 'a@example.ch', 'name' => 'Anna']) === []);

$declare($shopFile('signUpHandOvers'), ['geschenkabo' => HarnessGiftHandOver::class]);
$declare($overrideFile('signUpHandOvers'), ['geschenkabo' => HarnessGiftHandOver::class]);
$em   = $wireDi();
$shop = $registry();
$gift = $shop->get('geschenkabo');
check('R3 a project\'s hand-over from the extension file of its own module (and the same class again from the override — no conflict): registered beside the built-in one with its declarations',
    array_keys($shop->all()) === ['newsletter', 'geschenkabo'] && $gift instanceof HarnessGiftHandOver && $gift->linkHours() === 24
    && $gift->mailCap() === [3600 => 3, 86400 => 6] && $gift->allowsRelease() && $gift->summary(['gift' => 'Anna']) === ['Für: Anna'],
    json_encode(array_keys($shop->all())));
$declare($overrideFile('signUpHandOvers'), ['geschenkabo' => HarnessOtherHandOver::class]);
$em        = $wireDi();
$duplicate = thrown($registry);
$declare($overrideFile('signUpHandOvers'), ['Geschenk_Abo' => HarnessGiftHandOver::class]);
$em     = $wireDi();
$badKey = thrown($registry);
@unlink($base . '/' . $overrideFile('signUpHandOvers'));
@unlink($base . '/' . $shopFile('signUpHandOvers'));
$em = $wireDi();
check('R4 a key declared by another class, and a bad key, fail at registration naming the file',
    str_contains($duplicate, "hand-over 'geschenkabo' is already declared by HarnessOtherHandOver") && str_contains($duplicate, 'signUpHandOversConfig.inc.php')
    && str_contains($badKey, "'Geschenk_Abo' must be lower-case kebab") && str_contains($badKey, 'signUpHandOversConfig.inc.php'),
    json_encode([$duplicate, $badKey], JSON_UNESCAPED_UNICODE));
$keyFaults = [
    'a key of 33'         => thrown(fn() => new SignUpHandOvers([str_repeat('a', 33) => HarnessGiftHandOver::class])),
    'a number'            => thrown(fn() => new SignUpHandOvers([7 => HarnessGiftHandOver::class])),
    'a line break'        => thrown(fn() => new SignUpHandOvers(["abo\n" => HarnessGiftHandOver::class])),
    'a leading digit'     => thrown(fn() => new SignUpHandOvers(['1abo' => HarnessGiftHandOver::class])),
    'a list'              => thrown(fn() => new SignUpHandOvers([HarnessGiftHandOver::class])),
];
check('R5 refused keys: 33 characters (32 pass), a number, a line break after the key, a leading digit, a list instead of key => class',
    array_filter($keyFaults, static fn(string $m): bool => $m === '') === [] && str_contains($keyFaults['a list'], 'key => ')
    && (new SignUpHandOvers([str_repeat('a', 32) => HarnessGiftHandOver::class]))->get(str_repeat('a', 32)) instanceof HarnessGiftHandOver,
    json_encode($keyFaults, JSON_UNESCAPED_UNICODE));
$classFaults = [
    thrown(fn() => new SignUpHandOvers(['abo' => HarnessNotAHandOver::class])),
    thrown(fn() => new SignUpHandOvers(['abo' => 'Harness\\Missing'])),
    thrown(fn() => new SignUpHandOvers(['abo' => HarnessArgHandOver::class])),
    thrown(fn() => new SignUpHandOvers(['abo' => 7])),
];
check('R6 a class without the interface, a missing class, one that needs constructor arguments, no class name — refused naming the entry',
    str_contains($classFaults[0], 'does not implement ' . SignUpHandOver::class) && str_contains($classFaults[1], 'non-existent class')
    && str_contains($classFaults[2], 'cannot be instantiated without arguments') && str_contains($classFaults[3], 'non-existent class')
    && array_filter($classFaults, static fn(string $m): bool => !str_contains($m, "hand-over 'abo'")) === [],
    json_encode($classFaults, JSON_UNESCAPED_UNICODE));
$range = static function (int $hours, array $cap, string $title = 'Bereich'): string {
    [HarnessRangeHandOver::$hours, HarnessRangeHandOver::$cap, HarnessRangeHandOver::$title] = [$hours, $cap, $title];
    return thrown(fn() => new SignUpHandOvers(['bereich' => HarnessRangeHandOver::class]));
};
$hourFaults = [$range(0, [86400 => 1]), $range(169, [86400 => 1]), $range(-5, [86400 => 1])];
check('R7 linkHours() 0, 169 and -5 fail at registration naming the class and the range; 1 and 168 pass',
    array_filter($hourFaults, static fn(string $m): bool => !str_contains($m, 'HarnessRangeHandOver') || !str_contains($m, '1 to 168')) === []
    && $range(1, [86400 => 1]) === '' && $range(168, [86400 => 1]) === '', json_encode($hourFaults, JSON_UNESCAPED_UNICODE));
$capFaults = [$range(24, []), $range(24, [0 => 1]), $range(24, [3600 => 0]), $range(24, [3600 => '3']), $range(24, [3600 => 3, 86400 => -1])];
check('R8 the mail cap: empty, a window of 0 seconds, 0 mails, a count that is no number, one bad window among good ones — refused; a title that is empty — refused',
    str_contains($capFaults[0], 'declares no mailCap()') && array_filter(array_slice($capFaults, 1), static fn(string $m): bool => !str_contains($m, 'seconds => mails')) === []
    && str_contains($range(24, [3600 => 3], ' '), 'needs a title()') && $range(24, [3600 => 3, 86400 => 6]) === '',
    json_encode($capFaults, JSON_UNESCAPED_UNICODE));
HarnessOptionalHandOver::$available = false;
$skipped = new SignUpHandOvers(['optional' => HarnessOptionalHandOver::class]);
$madeWhileMissing = HarnessOptionalHandOver::$made;
HarnessOptionalHandOver::$available = true;
$present = new SignUpHandOvers(['optional' => HarnessOptionalHandOver::class]);
check('R9 a hand-over of a missing package (OptionalSource, available() false) is skipped — not built, not an error; once available it is registered',
    $skipped->all() === [] && $skipped->get('optional') === null && $madeWhileMissing === 0 && $present->get('optional') instanceof HarnessOptionalHandOver);

$plain = new HarnessOtherHandOver();
check('R10 the contract\'s defaults (AbstractSignUpHandOver): 168 hours, [86400 => 1], no release, no summary lines',
    $plain->linkHours() === 168 && $plain->mailCap() === [86400 => 1] && $plain->allowsRelease() === false && $plain->summary(['x' => 'y']) === []);
$done    = HandOverResult::done('  Marketing-Datensatz #12 ');
$refused = HandOverResult::refused('Steht als unzustellbar auf der Sperrliste.');
check('R11 HandOverResult: done with its reference (trimmed), refused with its reason; an empty text and one over 500 characters are refused, 500 pass',
    $done->isDone() && !$done->isRefused() && $done->result === 'done' && $done->text === 'Marketing-Datensatz #12'
    && $refused->isRefused() && $refused->result === 'refused' && $refused->text === 'Steht als unzustellbar auf der Sperrliste.'
    && caught(fn() => HandOverResult::done(' '), \InvalidArgumentException::class) !== null
    && caught(fn() => HandOverResult::refused(str_repeat('x', 501)), \InvalidArgumentException::class) !== null
    && mb_strlen(HandOverResult::refused(str_repeat('ü', 500))->text) === 500);
$asked = new HandOverRequest(41, 'anna@example.ch', 'fr', ['email' => 'anna@example.ch'], HandOverRequest::PERSON, 'signup:41', $now, 'signup');
check('R12 the request value object: who confirmed (person / operator — the row\'s words), read-only; an id below 1, another confirmer, an empty address or origin are refused',
    $asked->byPerson() && $asked->id === 41 && $asked->origin === 'signup:41' && [HandOverRequest::PERSON, HandOverRequest::OPERATOR] === ['person', 'operator']
    && !(new HandOverRequest(41, 'anna@example.ch', '', [], HandOverRequest::OPERATOR, 'Telefon', $now, 'max'))->byPerson()
    && caught(fn() => $asked->id = 7, \Error::class) !== null
    && caught(fn() => new HandOverRequest(0, 'a@example.ch', '', [], 'person', 'signup:0', $now, 'signup'), \InvalidArgumentException::class) !== null
    && caught(fn() => new HandOverRequest(1, 'a@example.ch', '', [], 'robot', 'signup:1', $now, 'signup'), \InvalidArgumentException::class) !== null
    && caught(fn() => new HandOverRequest(1, ' ', '', [], 'person', 'signup:1', $now, 'signup'), \InvalidArgumentException::class) !== null
    && caught(fn() => new HandOverRequest(1, 'a@example.ch', '', [], 'operator', ' ', $now, 'max'), \InvalidArgumentException::class) !== null);

// The texts: defaults in code, a project declares the ones that differ.
$texts = SignUpTexts::fromModules(DI::getModuleManager());
check('R13 the texts: the defaults in ONE place, every key with its placeholder list; `text()` fills {titel}, leaves a placeholder the text does not take, an unknown key throws',
    $texts->all() === SignUpTexts::DEFAULTS && array_keys(SignUpTexts::PLACEHOLDERS) === array_keys(SignUpTexts::DEFAULTS)
    && $texts->text('blockedText', [SignUpTexts::TITLE => 'Newsletter', SignUpTexts::ADDRESS => 'a…@x.ch']) === 'An diese Adresse können wir zurzeit keine E-Mails senden. Die Anmeldung für «Newsletter» lässt sich darum nicht abschliessen.'
    && caught(fn() => $texts->text('nope'), \OutOfBoundsException::class) !== null);
$declare($shopFile('signUpTexts'), ['blockedText' => ' An diese Adresse senden wir nichts. «{titel}» bleibt darum aus. ']);
$declare($overrideFile('signUpTexts'), ['blockedText' => 'An diese Adresse senden wir nichts. «{titel}» bleibt darum aus.']);
$em       = $wireDi();
$replaced = SignUpTexts::fromModules(DI::getModuleManager())->all();
$declare($overrideFile('signUpTexts'), ['blockedText' => 'Andere Worte für «{titel}».']);
$em        = $wireDi();
$textTwice = thrown(fn() => SignUpTexts::fromModules(DI::getModuleManager()));
@unlink($base . '/' . $overrideFile('signUpTexts'));
$declare($shopFile('signUpTexts'), ['blockedTxt' => 'Tippfehler']);
$em       = $wireDi();
$textTypo = thrown(fn() => SignUpTexts::fromModules(DI::getModuleManager()));
@unlink($base . '/' . $shopFile('signUpTexts'));
$em = $wireDi();
check('R14 a project\'s sentence REPLACES the default, trimmed, from the extension file of any module (the same text twice is no conflict); two wordings and an unknown key fail naming the file',
    $replaced === ['blockedText' => 'An diese Adresse senden wir nichts. «{titel}» bleibt darum aus.']
    && str_contains($textTwice, "'blockedText' is already declared with another text") && str_contains($textTwice, 'signUpTextsConfig.inc.php')
    && str_contains($textTypo, "unknown sign-up text 'blockedTxt' (blockedText)") && str_contains($textTypo, 'signUpTextsConfig.inc.php')
    && SignUpTexts::fromModules(DI::getModuleManager())->all() === SignUpTexts::DEFAULTS,
    json_encode([$replaced, $textTwice, $textTypo], JSON_UNESCAPED_UNICODE));
$textOf = static fn(mixed $texts): string => thrown(fn() => new SignUpTexts(['prüfung' => $texts]));
check('R15 a wrong text: {adresse} and {bis} where the text does not fill them (a stored refusal never names the address), another placeholder, empty, no string, no UTF-8, not a list of key => text — refused naming the key',
    str_contains($textOf(['blockedText' => 'An {adresse} nicht.']), "'blockedText' holds {adresse}, which this text does not fill — only {titel}")
    && str_contains($textOf(['blockedText' => 'Bis {bis}.']), 'holds {bis}') && str_contains($textOf(['blockedText' => 'Hallo {vorname}']), 'holds {vorname}')
    && str_contains($textOf(['blockedText' => '  ']), 'needs a non-empty text') && str_contains($textOf(['blockedText' => null]), 'non-empty')
    && str_contains($textOf(['blockedText' => "\xFC"]), 'UTF-8') && str_contains($textOf('Ja'), "key => 'text'") && str_contains($textOf(['Ja']), "unknown sign-up text '0'")
    && (new SignUpTexts(['prüfung' => ['blockedText' => 'Ohne Platzhalter.']]))->all()['blockedText'] === 'Ohne Platzhalter.');

// Plan S2: `SignUp\` reads nothing of the newsletter — only the types its contract names.
$allowedOutside = ['Z77\\Module\\Newsletter\\Marketing\\MarketingRecords', 'Z77\\Module\\Newsletter\\Registry\\ModuleDeclarations', 'Z77\\Module\\Newsletter\\Source\\OptionalSource'];
$outside        = [];
$signUpFiles    = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($package . '/src/SignUp', FilesystemIterator::SKIP_DOTS));
foreach ($signUpFiles as $file) {
    $code = '';
    foreach (token_get_all((string) file_get_contents((string) $file)) as $token) {
        $code .= is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1]) : $token;
    }
    preg_match_all('/\\\\?Z77\\\\Module\\\\Newsletter\\\\(?!SignUp\b)[A-Za-z\\\\]+/', $code, $found);
    foreach ($found[0] as $name) {
        if (!in_array(ltrim($name, '\\'), $allowedOutside, true)) {
            $outside[] = basename((string) $file) . ': ' . $name;
        }
    }
}
check('R16 `SignUp\\` names nothing of module-newsletter outside itself but MarketingRecords (the contract\'s parameter, §4), ModuleDeclarations and OptionalSource (the registry rules) — in code, comments aside (plan S2)',
    $outside === [] && iterator_count($signUpFiles) >= 11, implode(', ', $outside));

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

// ── HO. the default hand-over ────────────────────────────────────────────

echo "HO. The default hand-over (each record state × the person's click and the operator's release)\n";
$em       = $wireDi();
$records  = MarketingRecords::create();
$handOver = new NewsletterSignUp();
$clickAt  = new DateTimeImmutable('2026-12-18 11:00:00');
$record   = static fn(string $email): ?array => $db->fetchAssociative('SELECT * FROM newsletter_subscriber WHERE email = ?', [$email]) ?: null;
$listed   = static fn(string $email): ?array => $db->fetchAssociative('SELECT * FROM newsletter_suppression WHERE email = ?', [$email]) ?: null;
$insertRecord = static function (string $email, string $state, array $more = []) use ($db): int {
    $db->insert('newsletter_subscriber', $more + ['email' => $email, 'name' => 'Aus dem Kontakt', 'first_name' => 'Kora', 'language' => 'de', 'letter_salutation' => 'Liebe Kora',
        'state' => $state, 'consent_source' => '', 'created_at' => '2026-12-01 08:00:00', 'created_by' => 'marketing:contacts', 'updated_at' => '2026-12-01 08:00:00']);
    return (int) $db->lastInsertId();
};
$listNo = static fn(string $email) => $db->insert('newsletter_suppression', ['email' => $email, 'reason' => 'unsubscribed', 'origin' => 'newsletter:3', 'created_at' => '2026-12-02 07:00:00', 'unsubscribed' => 1]);
$listUndeliverable = static fn(string $email) => $db->insert('newsletter_suppression', ['email' => $email, 'reason' => 'undeliverable', 'origin' => 'newsletter:4', 'created_at' => '2026-12-03 07:00:00', 'unsubscribed' => 0]);
$yes = ['consent_source' => 'Telefon', 'consent_at' => '2026-11-01 09:00:00'];
$no  = ['refused_source' => 'newsletter:3', 'unsubscribed_at' => '2026-12-01 08:00:00'];
// Each case on its own address: p-… for the person's click, o-… for the operator's release.
foreach (['p', 'o'] as $by) {
    $insertRecord("{$by}-never@ho.example", 'never_asked');
    $insertRecord("{$by}-active@ho.example", 'active', $yes);
    $insertRecord("{$by}-unsub@ho.example", 'unsubscribed', $no);
    $listNo("{$by}-unsub@ho.example");
    $listNo("{$by}-listed@ho.example");
    $listUndeliverable("{$by}-blocked@ho.example");
    $insertRecord("{$by}-blockedyes@ho.example", 'active', $yes);
    $listUndeliverable("{$by}-blockedyes@ho.example");
}
$cases  = ['none' => 1, 'never' => 2, 'active' => 3, 'unsub' => 4, 'listed' => 5, 'blocked' => 6, 'blockedyes' => 7];
$before = [];
foreach (['p', 'o'] as $by) {
    foreach (array_keys($cases) as $case) {
        $before["{$by}-{$case}"] = [$record("{$by}-{$case}@ho.example"), $listed("{$by}-{$case}@ho.example")];
    }
}
$request = static fn(string $by, string $case): HandOverRequest => $by === 'p'
    ? new HandOverRequest(100 + $cases[$case], "p-{$case}@ho.example", 'fr', [], HandOverRequest::PERSON, 'signup:' . (100 + $cases[$case]), $clickAt, 'signup')
    : new HandOverRequest(200 + $cases[$case], "o-{$case}@ho.example", 'fr', [], HandOverRequest::OPERATOR, 'Telefon vom 18.12.', $clickAt, 'max.muster');
$results = [];
foreach (['p', 'o'] as $by) {
    foreach (array_keys($cases) as $case) {
        $result = $handOver->handOver($request($by, $case), $records);
        $results["{$by}-{$case}"] = [$result->result, $result->text];
    }
}
$after     = static fn(string $key): array => [$record("{$key}@ho.example"), $listed("{$key}@ho.example")];
$unchanged = static fn(string $key): bool => $after($key) === $before[$key];
$ref       = static fn(string $key): string => 'Marketing-Datensatz #' . ($record("{$key}@ho.example")['id'] ?? '?');
$blocked   = 'An diese Adresse können wir zurzeit keine E-Mails senden. Die Anmeldung für «Newsletter» lässt sich darum nicht abschliessen.';
$show      = json_encode($results, JSON_UNESCAPED_UNICODE);

$row = $record('p-none@ho.example');
check('HO1 the person, no record: done «Marketing-Datensatz #<id>»; a new `active` record with origin `signup:<id>`, the time of the click and the REQUEST\'s language, no name',
    $results['p-none'] === ['done', $ref('p-none')] && $row !== null && $row['state'] === 'active' && $row['consent_source'] === 'signup:101'
    && $row['consent_at'] === '2026-12-18 11:00:00' && $row['language'] === 'fr' && $row['name'] === '' && $row['first_name'] === '' && $row['created_by'] === 'signup:101', $show . json_encode($row));
$row = $record('p-never@ho.example');
check('HO2 the person, never asked: done; the record `active` with `signup:<id>` and the click — name, first name, language, Briefanrede and its creator stay (owner Q11 a)',
    $results['p-never'] === ['done', $ref('p-never')] && $row['state'] === 'active' && $row['consent_source'] === 'signup:102' && $row['consent_at'] === '2026-12-18 11:00:00'
    && [$row['name'], $row['first_name'], $row['language'], $row['letter_salutation'], $row['created_by']] === ['Aus dem Kontakt', 'Kora', 'de', 'Liebe Kora', 'marketing:contacts'], $show . json_encode($row));
check('HO3 the person, `active`: done with the same reference as a new yes (decision 10); not a column changed — the first yes keeps its origin and time',
    $results['p-active'] === ['done', $ref('p-active')] && $unchanged('p-active'), $show);
$row = $record('p-unsub@ho.example');
check('HO4 the person, `unsubscribed`: done; the record `active` with `signup:<id>`, the suppression row gone, the last «no» still readable on the record',
    $results['p-unsub'] === ['done', $ref('p-unsub')] && $row['state'] === 'active' && $row['consent_source'] === 'signup:104' && $listed('p-unsub@ho.example') === null
    && $row['refused_source'] === 'newsletter:3' && $row['unsubscribed_at'] === '2026-12-01 08:00:00', $show . json_encode($row));
$row = $record('p-listed@ho.example');
check('HO5 the person, a «no» on the suppression list alone: done; the «no» lifted, a new `active` record in the request\'s language',
    $results['p-listed'] === ['done', $ref('p-listed')] && $listed('p-listed@ho.example') === null && $row['state'] === 'active' && $row['consent_source'] === 'signup:105' && $row['language'] === 'fr', $show);
check('HO6 the person, `undeliverable` (without a record, and with an `active` one): refused with `blockedText` — the title filled, no address —, nothing written',
    $results['p-blocked'] === ['refused', $blocked] && $results['p-blockedyes'] === ['refused', $blocked] && $unchanged('p-blocked') && $unchanged('p-blockedyes'), $show);

$row = $record('o-none@ho.example');
check('HO7 the operator, no record: done; a new `active` record with the release\'s typed origin, the time of the release, the operator as creator and the request\'s language',
    $results['o-none'] === ['done', $ref('o-none')] && $row['state'] === 'active' && $row['consent_source'] === 'Telefon vom 18.12.' && $row['consent_at'] === '2026-12-18 11:00:00'
    && $row['created_by'] === 'max.muster' && $row['language'] === 'fr' && $row['name'] === '', $show . json_encode($row));
$row = $record('o-never@ho.example');
check('HO8 the operator, never asked: done; the record `active` with the typed origin — its language stays «de», not the request\'s «fr» (owner Q11 a); name, first name, Briefanrede stay',
    $results['o-never'] === ['done', $ref('o-never')] && $row['state'] === 'active' && $row['consent_source'] === 'Telefon vom 18.12.'
    && [$row['name'], $row['first_name'], $row['language'], $row['letter_salutation']] === ['Aus dem Kontakt', 'Kora', 'de', 'Liebe Kora'], $show . json_encode($row));
check('HO9 the operator, `active`: done «… (hatte schon ja gesagt)», nothing written',
    $results['o-active'] === ['done', $ref('o-active') . ' (hatte schon ja gesagt)'] && $unchanged('o-active'), $show);
check('HO10 the operator, `unsubscribed` and a «no» on the suppression list alone: refused with the screen\'s sentence and the day of the «no» — the suppression list untouched, no record created (decision 12)',
    $results['o-unsub'] === ['refused', 'Hat am 01.12.2026 nein gesagt — das ändert nur die Person selbst.'] && $unchanged('o-unsub')
    && $results['o-listed'] === ['refused', 'Hat am 02.12.2026 nein gesagt — das ändert nur die Person selbst.'] && $unchanged('o-listed') && $record('o-listed@ho.example') === null, $show);
check('HO11 the operator, `undeliverable` (without a record, and with an `active` one): refused «Steht als unzustellbar auf der Sperrliste.», nothing written',
    $results['o-blocked'] === ['refused', 'Steht als unzustellbar auf der Sperrliste.'] && $results['o-blockedyes'] === ['refused', 'Steht als unzustellbar auf der Sperrliste.']
    && $unchanged('o-blocked') && $unchanged('o-blockedyes'), $show);

// A second call for the same request (decision 17: the operator may repeat) — in a fresh request.
$snapshot = [];
foreach (array_keys($results) as $key) { $snapshot[$key] = $after($key); }
$em       = $wireDi();
$records  = MarketingRecords::create();
$again    = [];
foreach (['p', 'o'] as $by) {
    foreach (array_keys($cases) as $case) {
        $result = (new NewsletterSignUp())->handOver($request($by, $case), $records);
        $again["{$by}-{$case}"] = [$result->result, $result->text];
    }
}
$moved = array_keys(array_filter($snapshot, static fn(array $rows, string $key): bool => $after($key) !== $rows, ARRAY_FILTER_USE_BOTH));
check('HO12 a second call for each request changes nothing — not a column of the record, not the suppression list — and answers the same (the operator\'s repeat of his own release too: no «hatte schon ja gesagt»)',
    $again === $results && $moved === [], json_encode([array_diff_assoc(array_map('json_encode', $again), array_map('json_encode', $results)), $moved], JSON_UNESCAPED_UNICODE));

// The framework will run the hand-over inside its unit of work and behind the writers' lock (plan §2.1, stage 4).
$inUnit  = new HandOverRequest(301, 'unit@ho.example', 'de', [], HandOverRequest::OPERATOR, 'Brief vom 17.12.', $clickAt, 'max.muster');
$started = microtime(true);
$inside  = $records->exclusively(fn(): HandOverResult => $em->getTransaction(SignUpRequest::class)->run(fn(): HandOverResult => $handOver->handOver($inUnit, $records)));
$took    = microtime(true) - $started;
check('HO13 inside an open unit of work and the same instance\'s writers\' lock: the operator\'s path takes no second lock (no 10 s wait) and its yes commits with the unit',
    $inside->isDone() && $took < 5.0 && $record('unit@ho.example')['consent_source'] === 'Brief vom 17.12.', sprintf('%.2f s', $took));
$rolledBack = caught(fn() => $em->getTransaction(SignUpRequest::class)->run(function () use ($handOver, $records, $clickAt): void {
    $handOver->handOver(new HandOverRequest(302, 'gone@ho.example', 'de', [], HandOverRequest::PERSON, 'signup:302', $clickAt, 'signup'), $records);
    throw new \RuntimeException('the unit fails after the hand-over');
}), \RuntimeException::class);
check('HO14 a unit of work that fails after the person\'s hand-over takes its yes along (the hand-over\'s writes and the result commit together)',
    $rolledBack !== null && $record('gone@ho.example') === null);
$em      = $wireDi();   // a fresh request after the rollback
$records = MarketingRecords::create();

// MarketingRecords, additive (plan §2.3): first name and Briefanrede for a NEW record of the person's yes.
$records->consentByPerson('neu@ho.example', 'signup:401', 'Nina Neu', 'fr', $clickAt, 'Nina', 'Liebe Nina');
$records->consentByPerson('o-never@ho.example', 'signup:402', 'Anders', 'it', $clickAt, 'Andere', 'Hallo');
$row  = $record('neu@ho.example');
$kept = $record('o-never@ho.example');
check('HO15 consentByPerson() with a first name and a Briefanrede: a new record takes them (and the name, the language); an existing one keeps all of its own',
    [$row['name'], $row['first_name'], $row['letter_salutation'], $row['language'], $row['state']] === ['Nina Neu', 'Nina', 'Liebe Nina', 'fr', 'active']
    && [$kept['name'], $kept['first_name'], $kept['letter_salutation'], $kept['language']] === ['Aus dem Kontakt', 'Kora', 'Liebe Kora', 'de'], json_encode([$row, $kept], JSON_UNESCAPED_UNICODE));

$veto = UndeliverableVeto::create();
check('HO16 the mail veto over the suppression list (plan S7): an `undeliverable` address (any case) is vetoed, an unsubscribed one, one on the list with a «no» alone and an unknown one are not',
    $veto instanceof MailVeto && $veto->isUndeliverable('o-blocked@ho.example') && $veto->isUndeliverable(' O-Blocked@HO.example ')
    && !$veto->isUndeliverable('o-unsub@ho.example') && !$veto->isUndeliverable('o-listed@ho.example') && !$veto->isUndeliverable('nobody@ho.example'));
check('HO17 the hand-over wrote nothing into the sign-up tables (the request is the framework\'s, stages 3–5)',
    (int) $db->fetchOne("SELECT COUNT(*) FROM signup_request WHERE email LIKE '%@ho.example'") === 0 && (int) $db->fetchOne("SELECT COUNT(*) FROM signup_mail WHERE email LIKE '%@ho.example'") === 0);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
