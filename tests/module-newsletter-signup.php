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
 * Stage 3 — the request service, the token, the confirmation mail (2026-12-18):
 *
 *   - (T) offline: the request token `SignUp\RequestTokens` — round trip, a changed character, another row's
 *     secret, a recipient token of `Tokens\RecipientTokens` (even under the same secret) refused, 45
 *     characters or more, the capability guard's minimum;
 *   - (Q) `SignUp\SignUpRequests` with module-mailing's outbox in the same schema: a request per submit; two
 *     different submits of one address → two rows, two links; the identical submit → one row, one mail, and its
 *     mail again after 24 hours (decision 2, addendum 2026-12-19); an
 *     unknown key throws; undeliverable → row, no mail; the cap per window and per hand-over (a shop's
 *     `[3600 => 3, 86400 => 6]`: the third mail and not the fourth); two `request()` at once in two
 *     processes → one mail under the default cap; a test door without `redirectAllTo` → row with `door`; the
 *     outbox row (recipient, source `signup:<id>/<n>`, actor, no `List-Unsubscribe`, the link in both halves,
 *     no payload text even when the payload holds a name); `resolve()`; nothing written in the records or
 *     the suppression list, the veto the only thing asked of the newsletter; `resend()` counted against
 *     the cap and refused with its reason; the retry veto `SignUp\SignUpRetryVeto` on Postausgang; `create()`.
 *
 * Stage 4 — the confirmation (2026-12-19):
 *
 *   - (C) `SignUpRequests::confirm()` in process, its three units of work (plan §2.1): the click is committed
 *     before the hand-over runs and survives one that throws; the hand-over's writes and its result commit
 *     together; a refusal is an end, not a failure; a request left `confirmed` or `failed` can be claimed and
 *     run again (stage 5); a run that was overtaken writes nothing;
 *   - (P) the pages `/bestaetigung/<token>` and `/bestaetigung/bestaetigen/<token>` on the REAL stack (two of
 *     PHP's servers over one throwaway installation): a GET changes nothing; one click, one hand-over, also for
 *     two at once; no cookie, no session; every state of the approved board with its sentence; expired, wrong
 *     and deleted links; a project's texts and summary lines.
 *
 * Stage 6 — the default form (2026-12-19):
 *
 *   - (F) on the real stack (PHP's built-in server over throwaway installations with the website, the same
 *     schema): the form behind a navigation entry with an alias, in the website's layout, with the blur script
 *     and the privacy line; the blur check; the SAME answer to every valid submit (unknown, known, unsubscribed,
 *     undeliverable, over the cap, bot traps, too fast, fourth of a session) and what each left behind; a missing
 *     CSRF token, a wrong address; the language; nothing reserved (`/newsletter` stays the website's); the
 *     thank-you page at its entry or its convention path; without the website → 404 and nothing stored; the
 *     backend's metadata list takes title and description for both pages (META-LAYOUT-001).
 *
 * Stage 7 — retention (2026-12-19):
 *
 *   - (D) the job `signup-retention` (no schedule) and the sweep of every new request: each state a day (and a
 *     second) before and after its end; `confirmed_at` NULL; `failed` and an interrupted `confirmed` of two
 *     years stay; the 29th of February; the mail rows go with their request and with no other; a request
 *     released between the look-up and the DELETE stays; batches, `again()` when the time is up; the
 *     sweep's limit of 100, its failure does not spoil the submit; a deleted request's link resolves to
 *     nothing; the index on `signup_mail.request_id` with 20 000 rows.
 *
 * Later stages add their sections (O — the plan's §6).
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
require_once __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/real-flow-server.php';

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
use Z77\Core\Config\AuthRole;
use Z77\Core\DI;
use Z77\Core\Libraries\CacheManager;
use Z77\Core\Libraries\ConfigManager;
use Z77\Core\Libraries\FileFinder;
use Z77\Core\Services\I18n;
use Z77\Core\Services\ModuleManager;
use Z77\Core\Services\Translator;
use Z77\Module\Mailing\Entities\OutboxMail;
use Z77\Module\Mailing\Outbox\OutboxService;
use Z77\Module\Mailing\Outbox\OutboxStateException;
use Z77\Module\Mailing\Outbox\RetryVetoes;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Marketing\MarketingRecords;
use Z77\Module\Newsletter\Marketing\NewsletterSignUp;
use Z77\Module\Newsletter\Marketing\UndeliverableVeto;
use Z77\Module\Newsletter\SignUp\AbstractSignUpHandOver;
use Z77\Module\Newsletter\SignUp\Entities\SignUpMail;
use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest;
use Z77\Module\Newsletter\SignUp\HandOverResult;
use Z77\Module\Newsletter\SignUp\Jobs\SignUpRetentionJob;
use Z77\Module\Newsletter\SignUp\MailVeto;
use Z77\Module\Newsletter\SignUp\RequestTokens;
use Z77\Module\Newsletter\SignUp\Repositories\SignUpMailRepository;
use Z77\Module\Newsletter\SignUp\Repositories\SignUpRequestRepository;
use Z77\Module\Newsletter\SignUp\SignUpHandOver;
use Z77\Module\Newsletter\SignUp\SignUpHandOvers;
use Z77\Module\Newsletter\SignUp\SignUpRefused;
use Z77\Module\Newsletter\SignUp\SignUpRequest as HandOverRequest;
use Z77\Module\Newsletter\SignUp\SignUpRequests;
use Z77\Module\Newsletter\SignUp\SignUpRetryVeto;
use Z77\Module\Newsletter\SignUp\SignUpTexts;
use Z77\Module\Newsletter\SignUp\Ui\SignUpListing;
use Z77\Module\Newsletter\SignUp\Ui\SignUpsControllerTrait;
use Z77\Module\Newsletter\SignUp\Ui\SignUpsLayout;
use Z77\Module\Newsletter\SignUp\Ui\SignUpWords;
use Z77\Module\Newsletter\Source\OptionalSource;
use Z77\Module\Newsletter\Tokens\RecipientTokens;
use Z77\Persistence\Doctrine\Bootstrap as DoctrineBootstrap;
use Z77\Persistence\Doctrine\Console\MigrationDirectories;
use Z77\Persistence\Doctrine\Console\MigrationsApplication;
use Z77\Persistence\Resolver\DataSourceResolver;
use Z77\Persistence\Resolver\RepositoryConvention;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Core\Services\CapabilityPostGuard;
use Z77\Shared\Auth\AuthUser;
use Z77\Shared\Jobs\JobContext;
use Z77\Shared\Jobs\JobQueue;
use Z77\Shared\Mail\EmailService;
use Z77\Shared\Mail\HtmlToText;
use Z77\Shared\Mail\MailDoor;
use Z77\Shared\Services\AuthService;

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

/** What it does and whether it allows a release is set per case (sections C and O). */
final class HarnessProbeHandOver extends AbstractSignUpHandOver
{
    /** @var (\Closure(HandOverRequest, MarketingRecords): HandOverResult)|null */
    public static ?\Closure $do = null;
    public static int $runs = 0;
    public static bool $release = false;
    public function title(): string { return 'Probe'; }
    public function allowsRelease(): bool { return self::$release; }
    public function handOver(HandOverRequest $request, MarketingRecords $records): HandOverResult { self::$runs++; return (self::$do)($request, $records); }
}

/** The mail veto the request service is handed, counting whom it was asked about (section Q). */
final class HarnessCountingVeto implements MailVeto
{
    /** @var list<string> */
    public array $asked = [];
    public function __construct(private MailVeto $inner) {}
    public function isUndeliverable(string $email): bool { $this->asked[] = $email; return $this->inner->isUndeliverable($email); }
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
        ->set('Translator', fn() => new Translator(), true)
        ->set('EmailService', fn() => new EmailService(), true)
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
check('E4 the mail row maps (email, handover_key, queued_at), (request_id) for the cleanup (stage 7) and no unique constraint',
    $mailMap['indexes'] === ['idx_signup_mail_email' => ['email', 'handover_key', 'queued_at'], 'idx_signup_mail_request' => ['request_id']] && $mailMap['unique'] === 0, json_encode($mailMap));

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
    $replaced === ['blockedText' => 'An diese Adresse senden wir nichts. «{titel}» bleibt darum aus.'] + SignUpTexts::DEFAULTS
    && str_contains($textTwice, "'blockedText' is already declared with another text") && str_contains($textTwice, 'signUpTextsConfig.inc.php')
    && str_contains($textTypo, "unknown sign-up text 'blockedTxt' (blockedText|withdrawnText|mailSubject|") && str_contains($textTypo, 'signUpTextsConfig.inc.php')
    && SignUpTexts::fromModules(DI::getModuleManager())->all() === SignUpTexts::DEFAULTS,
    json_encode([$replaced, $textTwice, $textTypo], JSON_UNESCAPED_UNICODE));
$textOf = static fn(mixed $texts): string => thrown(fn() => new SignUpTexts(['prüfung' => $texts]));
check('R15 a wrong text: {adresse} and {bis} where the text does not fill them (a stored refusal never names the address), another placeholder, empty, no string, no UTF-8, not a list of key => text — refused naming the key',
    str_contains($textOf(['blockedText' => 'An {adresse} nicht.']), "'blockedText' holds {adresse}, which this text does not fill — only {titel}")
    && str_contains($textOf(['blockedText' => 'Bis {bis}.']), 'holds {bis}') && str_contains($textOf(['blockedText' => 'Hallo {vorname}']), 'holds {vorname}')
    && str_contains($textOf(['blockedText' => '  ']), 'needs a non-empty text') && str_contains($textOf(['blockedText' => null]), 'non-empty')
    && str_contains($textOf(['blockedText' => "\xFC"]), 'UTF-8') && str_contains($textOf('Ja'), "key => 'text'") && str_contains($textOf(['Ja']), "unknown sign-up text '0'")
    && (new SignUpTexts(['prüfung' => ['blockedText' => 'Ohne Platzhalter.']]))->all()['blockedText'] === 'Ohne Platzhalter.');

// Plan S2: `SignUp\` reads nothing of the newsletter — only the types its contract names, and the one place
// that hands the newsletter's mail veto in (plan S7: `SignUpRequests::create()`, stage 3).
$allowedOutside = ['Z77\\Module\\Newsletter\\Marketing\\MarketingRecords', 'Z77\\Module\\Newsletter\\Registry\\ModuleDeclarations', 'Z77\\Module\\Newsletter\\Source\\OptionalSource'];
$allowedIn      = ['SignUpRequests.php' => ['Z77\\Module\\Newsletter\\Marketing\\UndeliverableVeto']];
$outside        = [];
$signUpFiles    = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($package . '/src/SignUp', FilesystemIterator::SKIP_DOTS));
foreach ($signUpFiles as $file) {
    $code = '';
    foreach (token_get_all((string) file_get_contents((string) $file)) as $token) {
        $code .= is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1]) : $token;
    }
    preg_match_all('/\\\\?Z77\\\\Module\\\\Newsletter\\\\(?!SignUp\b)[A-Za-z\\\\]+/', $code, $found);
    foreach ($found[0] as $name) {
        if (!in_array(ltrim($name, '\\'), [...$allowedOutside, ...($allowedIn[basename((string) $file)] ?? [])], true)) {
            $outside[] = basename((string) $file) . ': ' . $name;
        }
    }
}
check('R16 `SignUp\\` names nothing of module-newsletter outside itself but MarketingRecords (the contract\'s parameter, §4), ModuleDeclarations and OptionalSource (the registry rules), and UndeliverableVeto in SignUpRequests::create() only (plan S7) — in code, comments aside (plan S2)',
    $outside === [] && iterator_count($signUpFiles) >= 15, implode(', ', $outside));

// ── T. the request token (offline) ───────────────────────────────────────

echo "T. The request token SignUp\\RequestTokens (offline)\n";
$secretA = RequestTokens::newSecret();
$secretB = RequestTokens::newSecret();
$tokensA = new RequestTokens($secretA);
$tokenA  = $tokensA->token(7);
check('T1 round trip: `{id}.{43 base64url}` = HMAC-SHA256(secret, \'signup|\' . id), the id readable, the secret 64 hex; the same row gives the same token (derived, never stored)',
    preg_match('/^7\.[A-Za-z0-9_-]{43}$/', $tokenA) === 1 && RequestTokens::requestId($tokenA) === 7 && $tokensA->matches($tokenA)
    && $tokenA === '7.' . rtrim(strtr(base64_encode(hash_hmac('sha256', 'signup|7', $secretA, true)), '+/', '-_'), '=')
    && preg_match('/^[0-9a-f]{64}$/', $secretA) === 1 && $secretA !== $secretB && (new RequestTokens($secretA))->token(7) === $tokenA, $tokenA);
$changed = [];
for ($i = 2; $i < strlen($tokenA); $i++) {
    $flipped = $tokenA;
    $flipped[$i] = $flipped[$i] === 'A' ? 'B' : 'A';
    $changed[] = $tokensA->matches($flipped);
}
check('T2 a changed character anywhere in the signature, another id with this signature, a token cut or lengthened, garbage — refused',
    !in_array(true, $changed, true) && !$tokensA->matches('8' . substr($tokenA, 1)) && !$tokensA->matches(substr($tokenA, 0, -1))
    && !$tokensA->matches($tokenA . 'x') && !$tokensA->matches('') && !$tokensA->matches('0.' . substr($tokenA, 2)) && !$tokensA->matches(' ' . $tokenA)
    && RequestTokens::requestId('vorschau') === null && RequestTokens::requestId("7.{$tokenA}") === null);
check('T3 another row\'s secret refuses the token (the secret is per row), and its own token for the same id differs',
    !(new RequestTokens($secretB))->matches($tokenA) && (new RequestTokens($secretB))->token(7) !== $tokenA);
$recipient = new RecipientTokens($secretA);
$foreign   = array_map(static fn(string $purpose): string => $recipient->token(7, $purpose), RecipientTokens::PURPOSES);
check('T4 a recipient token of Tokens\\RecipientTokens — every purpose, even derived from the SAME secret for the same id — opens no request; a request token opens no recipient page',
    array_filter($foreign, static fn(string $t): bool => $tokensA->matches($t)) === []
    && array_filter(RecipientTokens::PURPOSES, static fn(string $p): bool => $recipient->matches($tokenA, $p)) === [], json_encode($foreign));
check('T5 at least 45 characters (decision 4), above the capability guard\'s minimum; the longest id (10 digits) still matches; an id below 1 or a short secret is refused',
    strlen($tokenA) === RequestTokens::MIN_LENGTH && RequestTokens::MIN_LENGTH >= 45 && strlen($tokenA) > CapabilityPostGuard::MIN_TOKEN_LENGTH
    && $tokensA->matches($tokensA->token(9_999_999_999)) && caught(fn() => $tokensA->token(0), \InvalidArgumentException::class) !== null
    && caught(fn() => new RequestTokens(str_repeat('a', 32)), \InvalidArgumentException::class) !== null
    && caught(fn() => new RequestTokens(strtoupper($secretA)), \InvalidArgumentException::class) !== null);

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
check('A4 Version20261218120000 and Version20261219100000 (stage 7, the index on signup_mail.request_id) ran', in_array('Z77\\Module\\Newsletter\\Migrations\\Version20261218120000', $executed, true)
    && in_array('Z77\\Module\\Newsletter\\Migrations\\Version20261219100000', $executed, true), implode(', ', $executed));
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
check('A8 the indexes: signup_request (email, handover_key, created_at), (state, created_at), (payload_hash, state); signup_mail (email, handover_key, queued_at), (request_id)',
    $indexes('signup_request') === ['idx_signup_request_email' => 'email,handover_key,created_at', 'idx_signup_request_payload' => 'payload_hash,state', 'idx_signup_request_state' => 'state,created_at', 'PRIMARY' => 'U:id']
    && $indexes('signup_mail') === ['idx_signup_mail_email' => 'email,handover_key,queued_at', 'idx_signup_mail_request' => 'request_id', 'PRIMARY' => 'U:id'],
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
$source = (string) file_get_contents($package . '/res/migrations/Version20261219100000.php');
$up     = substr($source, (int) strpos($source, 'function up'), (int) strpos($source, 'function down') - (int) strpos($source, 'function up'));
check('A13a the stage 7 migration is expand-only and schema only: one CREATE INDEX in up()',
    substr_count($up, 'addSql') === 1 && str_contains($up, 'CREATE INDEX idx_signup_mail_request ON signup_mail (request_id)'));
// By name, not `prev`: later migrations of the module stand on top of it.
[$downCode, $downOut] = $run(['command' => 'migrate', 'version' => 'Z77\\Module\\Newsletter\\Migrations\\Version20261218120000']);
check('A13b its down() drops the index only (development only)', $downCode === 0 && array_keys($indexes('signup_mail')) === ['idx_signup_mail_email', 'PRIMARY'], trim($downOut));
[$downCode, $downOut] = $run(['command' => 'migrate', 'version' => 'Z77\\Module\\Newsletter\\Migrations\\Version20261217210000']);
$afterDown = array_values(array_intersect($ours, $tables()));
[$upCode, $upOut] = $run(['command' => 'migrate']);
check('A14 down() drops both tables (development only), up() brings them back, the index too',
    $downCode === 0 && $afterDown === [] && $upCode === 0 && array_values(array_intersect($ours, $tables())) === $ours && array_key_exists('idx_signup_mail_request', $indexes('signup_mail')), trim($downOut . $upOut));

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

// ── Q. the request service ───────────────────────────────────────────────

echo "Q. The request service SignUp\\SignUpRequests (request, resolve, resend), the confirmation mail, the retry veto\n";
// The installation gains module-mailing (the outbox and its migration into the same schema); the project
// module registers a shop's hand-over with its own cap (the gift subscriptions of decision 2).
$write('config/vendor/moduleManager.inc.php', '<?php return ' . var_export([
    'modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'newsletter',
    'modules' => ['newsletter' => [], 'shop' => [], 'mailing' => []],
], true) . ';');
$write('config/vendor/fileFinder.inc.php', '<?php return ' . var_export([
    'resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'],
    'namespaces'  => [
        'Z77\\Module\\Newsletter\\' => ['sourcePaths' => [$base . '/override/module/newsletter', $package]],
        'Z77\\Module\\Shop\\'       => ['sourcePaths' => [$base . '/project/shop']],
        'Z77\\Module\\Mailing\\'    => ['sourcePaths' => [$root . '/packages/module-mailing']],
        'Z77\\Shared\\'             => ['sourcePaths' => [$root . '/packages/kernel/shared']],
    ],
], true) . ';');
$declare($shopFile('signUpHandOvers'), ['geschenkabo' => HarnessGiftHandOver::class]);
$rm($base . '/var/cache');
$em = $wireDi();
[$code, $out] = $run(['command' => 'migrate']);
$errorLog = $base . '/php-error.log';
ini_set('log_errors', '1');
ini_set('error_log', $errorLog);
check('Q0 module-mailing joins the installation: its migrations run into the same schema (mail_outbox)', $code === 0 && in_array('mail_outbox', $tables(), true), trim($out));

$site     = 'https://anmeldung.example';
$prodDoor = new MailDoor($site, null, false);   // the CLI: production
$counting = new HarnessCountingVeto(UndeliverableVeto::create());
/** The service the harness drives — the installation's parts, a door and a base URL of the case. */
$mkService = static function (array $o = []) use ($prodDoor, $site, $counting): SignUpRequests {
    $em   = DI::getUnifiedEntityManager();
    $door = $o['door'] ?? $prodDoor;
    return new SignUpRequests($em, SignUpHandOvers::fromModules(DI::getModuleManager()), SignUpTexts::fromModules(DI::getModuleManager()),
        new OutboxService($em, null, null, new JobQueue($em), $door), $o['veto'] ?? $counting, $door, $o['baseUrl'] ?? $site, 'de');
};
$requestsOf = static fn(string $email): array => $db->fetchAllAssociative('SELECT * FROM signup_request WHERE email = ? ORDER BY id', [$email]);
$mailsOf    = static fn(string $email): array => $db->fetchAllAssociative('SELECT * FROM signup_mail WHERE email = ? ORDER BY id', [$email]);
$outboxOf   = static fn(string $email): array => $db->fetchAllAssociative('SELECT * FROM mail_outbox WHERE recipient_email = ? OR intended_recipient = ? ORDER BY id', [$email, $email]);
$linkOf     = static fn(array $row): string => $site . '/bestaetigung/' . (new RequestTokens($row['secret']))->token((int) $row['id']);
$tokenOf    = static fn(string $link): string => substr($link, strrpos($link, '/') + 1);
$records    = static fn(): array => [$db->fetchAllAssociative('SELECT * FROM newsletter_subscriber ORDER BY id'), $db->fetchAllAssociative('SELECT * FROM newsletter_suppression ORDER BY email')];
$listUndeliverable('blocked@q.example');
$listNo('unsub@q.example');
$recordsBefore = $records();
$service = $mkService();

$service->request('newsletter', ' Anna@Q.example ', 'fr', []);
$rows = $requestsOf('anna@q.example');
$row  = $rows[0] ?? [];
$life = isset($row['created_at']) ? strtotime($row['expires_at']) - strtotime($row['created_at']) : 0;
check('Q1 a submit stores ONE request: `pending`, the address trimmed and lower-cased, the hand-over key, the language, the payload, its hash (SignUpRequests::payloadHash), a fresh 64-hex secret, the link valid for the hand-over\'s 168 hours; nothing confirmed, mail note empty',
    count($rows) === 1 && $row['state'] === 'pending' && $row['handover_key'] === 'newsletter' && $row['language'] === 'fr' && $row['payload'] === '[]'
    && $row['payload_hash'] === SignUpRequests::payloadHash('newsletter', 'anna@q.example', []) && preg_match('/^[0-9a-f]{64}$/', $row['secret']) === 1
    && $life === 168 * 3600 && $row['confirmed_at'] === null && $row['confirmed_by'] === '' && $row['mail_note'] === '' && abs(strtotime($row['created_at']) - time()) < 30,
    json_encode($rows));
$mails  = $mailsOf('anna@q.example');
$outbox = $outboxOf('anna@q.example');
$mail   = $outbox[0] ?? [];
$link   = $row !== [] ? $linkOf($row) : '';
check('Q2 one confirmation mail is counted (signup_mail: the request, the address, the key) and queued: to the address, source `signup:<id>/1`, actor `signup`, the default sender (no sender identity, no Reply-To), NO List-Unsubscribe (no advertising), the template emails/signUpConfirmation, German; the outbox job queued',
    count($mails) === 1 && (int) $mails[0]['request_id'] === (int) $row['id'] && $mails[0]['handover_key'] === 'newsletter'
    && count($outbox) === 1 && $mail['recipient_email'] === 'anna@q.example' && $mail['intended_recipient'] === '' && $mail['source'] === 'signup:' . $row['id'] . '/1'
    && $mail['created_by'] === 'signup' && $mail['reply_to'] === '' && $mail['sender_name'] === '' && $mail['sender_email'] === '' && $mail['sender_user_id'] === null
    && $mail['list_unsubscribe'] === '' && $mail['template'] === 'Z77\\Module\\Newsletter:emails/signUpConfirmation' && $mail['language'] === 'de' && $mail['state'] === 'queued'
    && (new JobQueue(DI::getUnifiedEntityManager()))->hasOpenEntry(OutboxService::JOB_KEY),
    json_encode([$mails, array_diff_key($mail, ['html_body' => 1])], JSON_UNESCAPED_UNICODE));
$html    = (string) ($mail['html_body'] ?? '');
$text    = (new HtmlToText())->convert($html);
$expires = isset($row['expires_at']) ? (new DateTimeImmutable($row['expires_at']))->format('d.m.Y, H:i') . ' Uhr' : '?';
check('Q3 the mail: subject and every sentence from SignUpTexts with the title «Newsletter» and the end of the link filled in; the link `<site>/bestaetigung/<token>` as button and as address; the text half (HtmlToText, as the outbox sends it) carries the same link as often as the HTML; no placeholder left, no address in the body',
    ($mail['subject'] ?? '') === 'Bitte bestätigen Sie Ihre Anmeldung: Newsletter' && substr_count($html, 'href="' . htmlspecialchars($link) . '"') === 2
    && substr_count($text, $link) === 2 && substr_count($text, 'https://') === substr_count($html, 'href="https://')
    && str_contains($text, 'Anmeldung bestätigen (' . $link . ')') && str_contains($text, 'Für diese E-Mail-Adresse ist eine Anmeldung für «Newsletter» eingegangen.')
    && str_contains($text, 'Der Link ist gültig bis ' . $expires . '.') && str_contains($text, 'Guten Tag') && str_contains($text, 'Ohne Ihre Bestätigung geschieht nichts.')
    && str_contains($text, 'Diese Nachricht wurde maschinell erstellt.') && preg_match('/\{[a-z]+\}/', $html . ($mail['subject'] ?? '')) !== 1
    && !str_contains($html, 'anna@q.example') && strlen($tokenOf($link)) >= 45,
    ($mail['subject'] ?? '') . "\n" . $text);
$flipped = $tokenOf($link);
$flipped[strlen($flipped) - 1] = $flipped[strlen($flipped) - 1] === 'A' ? 'B' : 'A';
check('Q4 `resolve()` gives the request its link names, as the database has it; a changed character, a malformed token, an unknown id — null',
    $service->resolve($tokenOf($link))?->getId() === (int) $row['id'] && $service->resolve($flipped) === null
    && $service->resolve('vorschau') === null && $service->resolve('') === null
    && $service->resolve('999999.' . substr($link, strrpos($link, '.') + 1)) === null);

// Two different submits of one address: the two gift subscriptions of decision 2.
$service->request('geschenkabo', 'hans@q.example', 'de', ['gift' => 'Anna', 'email' => 'hans@q.example']);
$service->request('geschenkabo', 'hans@q.example', 'de', ['gift' => 'Beat', 'email' => 'hans@q.example']);
$hans      = $requestsOf('hans@q.example');
$hansOut   = $outboxOf('hans@q.example');
$hansLinks = array_map($linkOf, $hans);
check('Q5 two different submits of one address → two requests side by side, two mails, two different links, each resolving to its own request; the shop\'s title «Geschenkabo», its link 24 hours',
    count($hans) === 2 && count($mailsOf('hans@q.example')) === 2 && count($hansOut) === 2 && $hansLinks[0] !== $hansLinks[1]
    && str_contains($hansOut[0]['html_body'], htmlspecialchars($hansLinks[0])) && str_contains($hansOut[1]['html_body'], htmlspecialchars($hansLinks[1]))
    && $service->resolve($tokenOf($hansLinks[1]))?->getId() === (int) $hans[1]['id']
    && $hansOut[0]['subject'] === 'Bitte bestätigen Sie Ihre Anmeldung: Geschenkabo'
    && strtotime($hans[0]['expires_at']) - strtotime($hans[0]['created_at']) === 24 * 3600,
    json_encode(array_column($hansOut, 'source')));
$askedBefore = count($counting->asked);
$service->request('newsletter', 'ANNA@q.example', 'fr', []);
$service->request('geschenkabo', 'hans@q.example ', 'de', ['email' => 'hans@q.example', 'gift' => 'Anna']);
check('Q6 the IDENTICAL submit while its request is open (a double click — the address in another case, the fields in another order) → no second request, no second mail, the veto not even asked; the hash: field order does not count, "1" and 1 differ, a list keeps its order',
    count($requestsOf('anna@q.example')) === 1 && count($outboxOf('anna@q.example')) === 1 && count($requestsOf('hans@q.example')) === 2
    && count($outboxOf('hans@q.example')) === 2 && count($counting->asked) === $askedBefore
    && SignUpRequests::payloadHash('x', 'A@b.ch', ['a' => 1, 'b' => ['d' => 2, 'c' => 3]]) === SignUpRequests::payloadHash('x', 'a@b.ch ', ['b' => ['c' => 3, 'd' => 2], 'a' => 1])
    && SignUpRequests::payloadHash('x', 'a@b.ch', ['a' => '1']) !== SignUpRequests::payloadHash('x', 'a@b.ch', ['a' => 1])
    && SignUpRequests::payloadHash('x', 'a@b.ch', ['l' => [1, 2]]) !== SignUpRequests::payloadHash('x', 'a@b.ch', ['l' => [2, 1]])
    && SignUpRequests::payloadHash('x', 'a@b.ch', []) !== SignUpRequests::payloadHash('y', 'a@b.ch', []));
// Expired yesterday — not older than 30 days, or the next submit's sweep would delete it (section D).
$db->executeStatement("UPDATE signup_request SET expires_at = ?, created_at = ? WHERE email = 'anna@q.example'", [date('Y-m-d H:i:s', time() - 86400), date('Y-m-d H:i:s', time() - 8 * 86400)]);
$service->request('newsletter', 'anna@q.example', 'fr', []);
$anna = $requestsOf('anna@q.example');
check('Q7 the same submit after its link expired is a NEW request — and the default hand-over\'s cap (one mail per address and day) holds: the row with `cap`, no second mail',
    count($anna) === 2 && $anna[1]['mail_note'] === 'cap' && count($mailsOf('anna@q.example')) === 1 && count($outboxOf('anna@q.example')) === 1, json_encode($anna));
$rowsBefore = (int) $db->fetchOne('SELECT COUNT(*) FROM signup_request');
$unknown    = caught(fn() => $service->request('abo-unbekannt', 'x@q.example', 'de', []), \InvalidArgumentException::class);
check('Q8 an unknown hand-over key throws (decision 15 — a programming error), naming the key; nothing is written',
    $unknown !== null && str_contains($unknown->getMessage(), "'abo-unbekannt'") && (int) $db->fetchOne('SELECT COUNT(*) FROM signup_request') === $rowsBefore);
$service->request('newsletter', 'blocked@q.example', 'de', []);
$service->request('newsletter', 'unsub@q.example', 'de', []);
$blockedRows = $requestsOf('blocked@q.example');
check('Q9 an address the installation marked undeliverable → the request is stored with `undeliverable`, NO mail (decision 11); one that said «no» before gets its mail (a «no» is no veto — the click decides)',
    count($blockedRows) === 1 && $blockedRows[0]['mail_note'] === 'undeliverable' && $blockedRows[0]['state'] === 'pending' && $mailsOf('blocked@q.example') === [] && $outboxOf('blocked@q.example') === []
    && ($requestsOf('unsub@q.example')[0]['mail_note'] ?? '?') === '' && count($outboxOf('unsub@q.example')) === 1, json_encode($blockedRows));

// The cap per hand-over and per window.
$service->request('geschenkabo', 'anna@q.example', 'de', ['gift' => 'Hans']);
check('Q10 the cap is per hand-over: anna (capped for «Newsletter» today) gets the mail of «Geschenkabo»',
    ($requestsOf('anna@q.example')[2]['mail_note'] ?? '?') === '' && count($outboxOf('anna@q.example')) === 2);
foreach (['A', 'B', 'C', 'D'] as $gift) {
    $service->request('geschenkabo', 'gift@q.example', 'de', ['gift' => $gift]);
}
$giftNotes = array_column($requestsOf('gift@q.example'), 'mail_note');
check('Q11 a shop\'s `[3600 => 3, 86400 => 6]`: the third mail within the hour goes, the fourth does not (`cap`)',
    $giftNotes === ['', '', '', 'cap'] && count($mailsOf('gift@q.example')) === 3 && count($outboxOf('gift@q.example')) === 3, json_encode($giftNotes));
$db->executeStatement("UPDATE signup_mail SET queued_at = DATE_SUB(queued_at, INTERVAL 2 HOUR) WHERE email = 'gift@q.example'");
$service->request('geschenkabo', 'gift@q.example', 'de', ['gift' => 'E']);
$db->executeStatement("INSERT INTO signup_mail (request_id, email, handover_key, queued_at) VALUES (0, 'gift@q.example', 'geschenkabo', DATE_SUB(NOW(), INTERVAL 3 HOUR)), (0, 'gift@q.example', 'geschenkabo', DATE_SUB(NOW(), INTERVAL 3 HOUR))");
$service->request('geschenkabo', 'gift@q.example', 'de', ['gift' => 'F']);
$db->executeStatement("UPDATE signup_mail SET queued_at = DATE_SUB(queued_at, INTERVAL 25 HOUR) WHERE email = 'gift@q.example'");
$service->request('geschenkabo', 'gift@q.example', 'de', ['gift' => 'G']);
$db->executeStatement("UPDATE signup_mail SET queued_at = DATE_SUB(queued_at, INTERVAL 25 HOUR) WHERE email = 'anna@q.example' AND handover_key = 'newsletter'");
$service->request('newsletter', 'anna@q.example', 'fr', ['zweiter' => 'Anlauf']);
$giftNotes = array_column($requestsOf('gift@q.example'), 'mail_note');
$annaNotes = array_column($requestsOf('anna@q.example'), 'mail_note');
check('Q12 every window holds: two hours later the hour is free again (5th mail goes); six mails in the day stop the next one although the hour has room; a day later both are free; the default cap is free after 24 hours',
    $giftNotes === ['', '', '', 'cap', '', 'cap', ''] && ($annaNotes[3] ?? '?') === '', json_encode([$giftNotes, $annaNotes]));

// Two processes at the same moment, each with its own connection.
$write('signup-worker.php', <<<'PHP'
<?php
// argv: installation, repository, start time, address, payload value
[, $base, $root, $start, $email, $value] = $argv;
define('ABS_BASE_PATH', $base);
define('DEBUG', false);
require $root . '/vendor/autoload.php';
require_once $root . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Z77\\Module\\Newsletter\\';
    if (str_starts_with($class, $prefix) && is_file($file = $root . '/packages/module-newsletter/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php')) { require $file; }
});
use Z77\Core\DI;
DI::getInstance(true)
    ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
    ->set('FileFinder', fn($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
    ->set('ConfigManager', fn($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
    ->set('ModuleManager', fn($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
    ->set('I18n', fn($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
    ->set('Translator', fn() => new \Z77\Core\Services\Translator(), true)
    ->set('EmailService', fn() => new \Z77\Shared\Mail\EmailService(), true)
    ->set('DataSourceResolver', fn() => new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']), true)
    ->set('UnifiedEntityManager', fn($c) => new \Z77\Persistence\Resolver\UnifiedEntityManager($c->get('DataSourceResolver')), true);
DI::getCacheManager()->setCacheDir($base . '/var/cache-worker-' . getmypid());
// The project's hand-over the installation registers (its class lives in the harness, not in a file).
final class HarnessGiftHandOver extends \Z77\Module\Newsletter\SignUp\AbstractSignUpHandOver
{
    public function title(): string { return 'Geschenkabo'; }
    public function handOver(\Z77\Module\Newsletter\SignUp\SignUpRequest $request, \Z77\Module\Newsletter\Marketing\MarketingRecords $records): \Z77\Module\Newsletter\SignUp\HandOverResult
    {
        return \Z77\Module\Newsletter\SignUp\HandOverResult::done('x');
    }
}
try {
    $em      = DI::getUnifiedEntityManager();
    $modules = DI::getModuleManager();
    $door    = new \Z77\Shared\Mail\MailDoor('https://anmeldung.example', null, false);
    $service = new \Z77\Module\Newsletter\SignUp\SignUpRequests($em, \Z77\Module\Newsletter\SignUp\SignUpHandOvers::fromModules($modules),
        \Z77\Module\Newsletter\SignUp\SignUpTexts::fromModules($modules), new \Z77\Module\Mailing\Outbox\OutboxService($em, null, null, new \Z77\Shared\Jobs\JobQueue($em), $door),
        \Z77\Module\Newsletter\Marketing\UndeliverableVeto::create(), $door, 'https://anmeldung.example', 'de');
    $service->resolve('1.' . str_repeat('A', 43));   // the connection and the classes, before the common moment
    if (microtime(true) > (float) $start) { echo 'late '; }
    while (microtime(true) < (float) $start) { usleep(500); }
    $service->request('newsletter', $email, 'de', $value === '-' ? [] : ['n' => $value]);
    echo 'ok';
} catch (\Throwable $e) {
    echo get_class($e) . ': ' . $e->getMessage();
}
PHP);
/** Two workers at the same moment; what each one said. */
$race = static function (string $email, array $values) use ($base, $root): array {
    $start = microtime(true) + 3.0;
    $procs = $pipes = [];
    foreach ($values as $i => $value) {
        $procs[$i] = proc_open([PHP_BINARY, $base . '/signup-worker.php', $base, $root, (string) $start, $email, $value], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes[$i]);
    }
    $said = [];
    foreach ($procs as $i => $proc) {
        $said[] = trim((string) stream_get_contents($pipes[$i][1]));
        proc_close($proc);
    }
    return $said;
};
$calm   = static fn(array $said): bool => array_filter($said, static fn(string $s): bool => !in_array($s, ['ok', 'late ok'], true)) === [];
$rounds = [];
for ($round = 1; $round <= 3; $round++) {
    $said  = $race("race{$round}@q.example", ['1', '2']);
    $notes = array_column($requestsOf("race{$round}@q.example"), 'mail_note');
    sort($notes);
    $rounds[] = $calm($said) && $notes === ['', 'cap'] && count($mailsOf("race{$round}@q.example")) === 1 && count($outboxOf("race{$round}@q.example")) === 1
        ? 'ok' : [$said, $notes, count($outboxOf("race{$round}@q.example"))];
}
$said     = $race('twin@q.example', ['-', '-']);
$twinRows = $requestsOf('twin@q.example');
check('Q13 two `request()` at the same moment in two processes, three rounds: two requests, ONE mail under the default cap (the other `cap`) — the lock per address (plan S6); the identical submit twice at once → one request, one mail',
    $rounds === ['ok', 'ok', 'ok'] && $calm($said) && count($twinRows) === 1 && ($twinRows[0]['mail_note'] ?? '?') === '' && count($outboxOf('twin@q.example')) === 1,
    json_encode([$rounds, $said, count($twinRows)]));

// The doors.
$closedDoor = new MailDoor($site, 'next.anmeldung.example', false, '');
$testDoor   = new MailDoor($site, 'next.anmeldung.example', false, 'test-inbox@muster.ch');
$mkService(['door' => $closedDoor])->request('newsletter', 'door@q.example', 'de', []);
$mkService(['door' => $testDoor])->request('newsletter', 'door2@q.example', 'de', []);
$doorRow    = $requestsOf('door@q.example')[0] ?? [];
$redirected = $outboxOf('door2@q.example')[0] ?? [];
check('Q14 a test door without `mail.redirectAllTo` → the request stored with `door`, no mail counted, nothing queued (the form answers as always); with a redirect the mail goes to the test inbox and names the address it was meant for',
    ($doorRow['mail_note'] ?? '?') === 'door' && $mailsOf('door@q.example') === [] && $outboxOf('door@q.example') === []
    && ($redirected['recipient_email'] ?? '') === 'test-inbox@muster.ch' && $redirected['intended_recipient'] === 'door2@q.example'
    && str_starts_with($redirected['subject'], '[Test → door2@q.example] Bitte bestätigen Sie') && ($requestsOf('door2@q.example')[0]['mail_note'] ?? '?') === '',
    json_encode([$doorRow['mail_note'] ?? null, array_diff_key($redirected, ['html_body' => 1])], JSON_UNESCAPED_UNICODE));
@unlink($errorLog);
$service->request('newsletter', 'kein-at-zeichen.q.example', 'de', []);
$mkService(['baseUrl' => ''])->request('newsletter', 'ohne-url@q.example', 'de', []);
$logged = (string) @file_get_contents($errorLog);
check('Q15 a draft the outbox refuses on a production door (an address it does not take) → `outbox`, nothing queued, the reason in the error log; no site address (CANONICAL_BASE_URL empty) → `outbox`, no mail with a link to nowhere',
    ($requestsOf('kein-at-zeichen.q.example')[0]['mail_note'] ?? '?') === 'outbox' && $outboxOf('kein-at-zeichen.q.example') === [] && $mailsOf('kein-at-zeichen.q.example') === []
    && ($requestsOf('ohne-url@q.example')[0]['mail_note'] ?? '?') === 'outbox' && $outboxOf('ohne-url@q.example') === []
    && str_contains($logged, 'the outbox refused the confirmation mail of sign-up request') && str_contains($logged, 'CANONICAL_BASE_URL is empty'), $logged);

$service->request('geschenkabo', 'fremd@q.example', 'de', ['name' => 'Zora Fremdling', 'gift' => 'Kaufen Sie bei www.spam.example', 'email' => 'fremd@q.example']);
$foreignMail = $outboxOf('fremd@q.example')[0] ?? ['subject' => '', 'html_body' => ''];
$inMail      = array_values(array_filter(['Zora', 'Fremdling', 'Kaufen', 'spam.example', 'fremd@q.example'],
    static fn(string $t): bool => str_contains($foreignMail['subject'] . $foreignMail['html_body'], $t)));
check('Q16 a payload with a name and a message: the request keeps them, the mail carries none of it — not in the subject, not in the body, and not the address either (decision 5)',
    $foreignMail['html_body'] !== '' && $inMail === [] && str_contains($requestsOf('fremd@q.example')[0]['payload'], 'Zora Fremdling'), implode(', ', $inMail));

// resend()
$hansFirst = (int) $hans[0]['id'];
$service->resend($hansFirst, 'max.muster');
$hansOut = $outboxOf('hans@q.example');
check('Q17 `resend()` of an open request: the same link once more, source `signup:<id>/2`, queued by the operator, counted (three mails for hans now)',
    count($hansOut) === 3 && $hansOut[2]['source'] === "signup:{$hansFirst}/2" && $hansOut[2]['created_by'] === 'max.muster'
    && str_contains($hansOut[2]['html_body'], htmlspecialchars($hansLinks[0])) && count($mailsOf('hans@q.example')) === 3, json_encode(array_column($hansOut, 'source')));
$resendRefusal = static function (int $id) use ($service): string {
    $e = caught(fn() => $service->resend($id, 'max.muster'), SignUpRefused::class);
    return $e?->getMessage() ?? '(no refusal)';
};
$outboxCount = static fn(): int => (int) $db->fetchOne('SELECT COUNT(*) FROM mail_outbox');
$mailCount   = static fn(): int => (int) $db->fetchOne('SELECT COUNT(*) FROM signup_mail');
$service->request('newsletter', 'resend@q.example', 'de', []);
$resendId = (int) ($requestsOf('resend@q.example')[0]['id'] ?? 0);
[$outBefore, $mailBefore, $requestsBefore] = [$outboxCount(), $mailCount(), $db->fetchAllAssociative('SELECT id, state, mail_note, updated_at FROM signup_request ORDER BY id')];
$capped         = $resendRefusal($hansFirst);
$cappedDefault  = $resendRefusal($resendId);
$blockedRefusal = $resendRefusal((int) $blockedRows[0]['id']);
$expiredRefusal = $resendRefusal((int) $anna[0]['id']);
$goneRefusal    = $resendRefusal(999999);
$nothingWritten = $outBefore === $outboxCount() && $mailBefore === $mailCount() && $requestsBefore === $db->fetchAllAssociative('SELECT id, state, mail_note, updated_at FROM signup_request ORDER BY id');
$db->executeStatement("UPDATE signup_request SET state = 'confirmed' WHERE id = ?", [(int) $hans[1]['id']]);
$confirmedRefusal = $resendRefusal((int) $hans[1]['id']);
$em = DI::getUnifiedEntityManager();
$em->persist($orphan = $newRequest('weg@q.example', [], 'weg-abo'));
$em->flush();
$unregistered = $resendRefusal((int) $orphan->getId());
check('Q18 `resend()` refuses with a sentence for the operator and writes nothing: over the cap (the shop\'s hour, the default day), undeliverable, link expired, gone, already confirmed, its hand-over no longer registered',
    str_starts_with($capped, 'An «hans@q.example» gingen in der letzten Stunde schon 3 Bestätigungsmails. Wieder möglich ab ') && str_starts_with($cappedDefault, 'An «resend@q.example» ging in den letzten 24 Stunden schon eine Bestätigungsmail. Wieder möglich ab ') && $nothingWritten
    && $blockedRefusal === 'Keine Mail gesendet: Die Adresse ist als unzustellbar gesperrt.'
    && str_starts_with($confirmedRefusal, 'Diese Anmeldung ist schon bestätigt') && str_starts_with($expiredRefusal, 'Der Link dieser Anmeldung ist abgelaufen')
    && $goneRefusal === 'Diese Anmeldung gibt es nicht mehr.' && str_contains($unregistered, '«weg-abo» ist nicht mehr eingerichtet'),
    json_encode([$capped, $cappedDefault, $blockedRefusal, $confirmedRefusal, $expiredRefusal, $goneRefusal, $unregistered, $nothingWritten], JSON_UNESCAPED_UNICODE));
$service->resend((int) $doorRow['id'], 'max.muster');
check('Q19 `resend()` of a request that got no mail on a closed test door, now on production: queued as `signup:<id>/1`, its mail note cleared',
    ($requestsOf('door@q.example')[0]['mail_note'] ?? '?') === '' && ($outboxOf('door@q.example')[0]['source'] ?? '') === 'signup:' . $doorRow['id'] . '/1');

// The retry veto on Service › Postausgang.
$vetoed  = new OutboxService(DI::getUnifiedEntityManager(), null, null, new JobQueue(DI::getUnifiedEntityManager()), $prodDoor, RetryVetoes::fromModules(DI::getModuleManager()));
$failed  = static fn(int $id) => $db->executeStatement("UPDATE mail_outbox SET state = 'failed' WHERE id = ?", [$id]);
$retried = static function (int $id) use ($vetoed): string {
    try { $vetoed->retry($id, 'max.muster'); return 'retried'; } catch (OutboxStateException $e) { return $e->getMessage(); }
};
$giftRows = $requestsOf('gift@q.example');
$giftMail = $outboxOf('gift@q.example')[0];
$failed((int) $giftMail['id']);
$open = $retried((int) $giftMail['id']);
$failed((int) $giftMail['id']);
$db->executeStatement("UPDATE signup_request SET state = 'handed_over' WHERE id = ?", [(int) $giftRows[0]['id']]);
$done = $retried((int) $giftMail['id']);
$db->executeStatement("UPDATE signup_request SET state = 'pending', expires_at = '2026-01-01 00:00:00', created_at = '2025-12-31 00:00:00' WHERE id = ?", [(int) $giftRows[0]['id']]);
$expired = $retried((int) $giftMail['id']);
$db->executeStatement('DELETE FROM signup_request WHERE id = ?', [(int) $giftRows[0]['id']]);
$gone  = $retried((int) $giftMail['id']);
$other = $vetoed->queue(\Z77\Module\Mailing\Outbox\OutboxDraft::html('other@q.example', 'Andere Quelle', '<p>x</p>')->withSource('signup:kein-antrag'), 'max.muster');
$failed((int) $other->getId());
check('Q20 «Erneut senden» of a failed confirmation mail (registry `outboxRetryVetoes`, prefix `signup`): allowed while its request is open, refused once it is handed over, its link expired, or it is gone; a source of another shape is not the veto\'s',
    (DI::getModuleManager()->getModuleConfig('newsletter')?->get('outboxRetryVetoes')['signup'] ?? null) === SignUpRetryVeto::class
    && $open === 'retried' && $done === 'Nicht erneut gesendet: Diese Anmeldung ist schon bestätigt.'
    && $expired === 'Nicht erneut gesendet: Der Link dieser Anmeldung ist abgelaufen.' && $gone === 'Nicht erneut gesendet: Diese Anmeldung gibt es nicht mehr.'
    && $retried((int) $other->getId()) === 'retried', json_encode([$open, $done, $expired, $gone], JSON_UNESCAPED_UNICODE));
check('Q21 a deleted request\'s link resolves to nothing; an expired one still resolves (its page says «abgelaufen», stage 4); a recipient token derived from the same row secret opens nothing',
    $service->resolve($tokenOf($linkOf($giftRows[0]))) === null
    && $service->resolve($tokenOf($linkOf($anna[0])))?->getId() === (int) $anna[0]['id']
    && $service->resolve((new RecipientTokens($anna[0]['secret']))->token((int) $anna[0]['id'], RecipientTokens::PURPOSE_LINK)) === null);

// create(): the installation's wiring — no CANONICAL_BASE_URL in this harness, the CLI's door is production.
$created = SignUpRequests::create();
$created->request('newsletter', 'created@q.example', 'de', []);
$created->request('newsletter', 'blocked@q.example', 'de', ['wieder' => 'ja']);
check('Q22 `create()` wires the registry, the texts, the outbox, the door and the suppression list\'s veto: an undeliverable address is vetoed; without a site address no mail goes (`outbox`)',
    ($requestsOf('created@q.example')[0]['mail_note'] ?? '?') === 'outbox' && ($requestsOf('blocked@q.example')[1]['mail_note'] ?? '?') === 'undeliverable');

check('Q23 nothing of all this wrote a marketing record or the suppression list (both tables unchanged); the newsletter was asked only the veto\'s question, always with the trimmed, lower-cased address',
    $records() === $recordsBefore && in_array('blocked@q.example', $counting->asked, true)
    && $counting->asked === array_map(static fn(string $a): string => mb_strtolower(trim($a)), $counting->asked), json_encode($counting->asked));

// Plan §8: the cost of the identical-submit check and the cap count with 10 000 rows.
$db->executeStatement('INSERT INTO signup_request (handover_key, email, language, payload, payload_hash, secret, state, created_at, expires_at, confirmed_by, release_origin, actor, result, result_text, error, attempts, mail_note, updated_at)'
    . " SELECT 'newsletter', CONCAT('bulk', seq, '@q.example'), 'de', '[]', SHA2(CONCAT('b', seq), 256), SHA2(CONCAT('s', seq), 256), 'pending', NOW(), DATE_ADD(NOW(), INTERVAL 7 DAY), '', '', '', '', '', '', 0, '', NOW() FROM seq_1_to_10000");
$db->executeStatement("INSERT INTO signup_mail (request_id, email, handover_key, queued_at) SELECT seq, CONCAT('bulk', seq % 100, '@q.example'), 'newsletter', NOW() FROM seq_1_to_10000");
$started = microtime(true);
$service->request('newsletter', 'bulk7@q.example', 'de', ['noch' => 'einmal']);
$took = microtime(true) - $started;
check('Q24 with 10 000 more requests and 10 000 mail rows (100 per address) a submit takes well under a second — the two reads use their indexes',
    $took < 1.0 && ($requestsOf('bulk7@q.example')[1]['mail_note'] ?? '?') === 'cap', sprintf('%.3f s', $took));

// The identical submit of an open request, later (decision 2, addendum 2026-12-19). PHP's clock, as the code writes.
$clock = static fn(int $seconds): string => date('Y-m-d H:i:s', time() + $seconds);
/** Moves the mails of an address into the past and, if given, its requests' submit and the end of their links. */
$age = static function (string $email, int $mailAge, ?int $submitted = null, ?int $left = null) use ($db, $clock): void {
    $db->executeStatement('UPDATE signup_mail SET queued_at = ? WHERE email = ?', [$clock(-$mailAge), $email]);
    if ($submitted !== null) {
        $db->executeStatement('UPDATE signup_request SET created_at = ?, updated_at = ?, expires_at = ? WHERE email = ?', [$clock(-$submitted), $clock(-$submitted), $clock($left), $email]);
    }
};
$stateOf = static fn(string $email): array => [$requestsOf($email), $mailsOf($email), count($outboxOf($email))];
$day     = 86400;
$service->request('newsletter', 'nochmal@q.example', 'de', []);
$first = $stateOf('nochmal@q.example');
$service->request('newsletter', 'nochmal@q.example', 'de', []);
$double = $stateOf('nochmal@q.example') === $first && count($first[0]) === 1 && $first[2] === 1;
$age('nochmal@q.example', $day - 60, 6 * $day, $day);
$before = $stateOf('nochmal@q.example');
$service->request('newsletter', 'nochmal@q.example', 'de', []);
$tooEarly = $stateOf('nochmal@q.example') === $before;
$age('nochmal@q.example', 6 * $day, 6 * $day, $day);   // day 6 of 7
$before = $requestsOf('nochmal@q.example')[0];
$service->request('newsletter', ' Nochmal@Q.example', 'de', []);
$after  = $requestsOf('nochmal@q.example');
$mailed = $outboxOf('nochmal@q.example');
$until  = (new DateTimeImmutable($after[0]['expires_at']))->format('d.m.Y, H:i') . ' Uhr';
check('Q25 the IDENTICAL submit while its request is open: within 24 hours of the last mail (a double click, a minute before the day is over) nothing at all is written; on day 6 of 7 the request stays the only one and its mail goes again — `signup:<id>/2`, queued by `signup`, counted, the SAME link, valid for 168 hours from now, and the mail names that end',
    $double && $tooEarly && count($after) === 1 && count($mailsOf('nochmal@q.example')) === 2 && array_column($mailed, 'source') === ["signup:{$before['id']}/1", "signup:{$before['id']}/2"]
    && $mailed[1]['created_by'] === 'signup' && str_contains($mailed[1]['html_body'], htmlspecialchars($linkOf($before))) && str_contains($mailed[0]['html_body'], htmlspecialchars($linkOf($before)))
    && abs(strtotime($after[0]['expires_at']) - time() - 7 * $day) < 30 && str_contains((new HtmlToText())->convert($mailed[1]['html_body']), "Der Link ist gültig bis {$until}.")
    && array_diff_key($after[0], ['expires_at' => 0, 'updated_at' => 0]) === array_diff_key($before, ['expires_at' => 0, 'updated_at' => 0]),
    json_encode([$double, $tooEarly, $after, array_column($mailed, 'source')]));
$before = $stateOf('nochmal@q.example');
$service->request('newsletter', 'nochmal@q.example', 'de', []);
$onceMore = $stateOf('nochmal@q.example') === $before;

// A shop's cap would allow the double click a second mail: the 24 hours of the same request hold all the same.
$service->request('geschenkabo', 'shopklick@q.example', 'de', ['gift' => 'Tee']);
$before = $stateOf('shopklick@q.example');
$age('shopklick@q.example', 7200);
$service->request('geschenkabo', 'shopklick@q.example', 'de', ['gift' => 'Tee']);
check('Q26 … and the double click after the second mail is none again; a shop\'s cap of three mails an hour does not let the same sign-up have a second mail within the day',
    $onceMore && $before[2] === 1 && $stateOf('shopklick@q.example')[0] === $before[0] && $stateOf('shopklick@q.example')[2] === 1);

// What holds the mail back writes nothing: not the end of the link, not the note.
$held = [];
foreach (['spaeter-gesperrt', 'andere-mail', 'tuere-zu', 'ohne-adresse'] as $who) {
    $email = "{$who}@q.example";
    $service->request('newsletter', $email, 'de', []);
    $age($email, 2 * $day, 2 * $day, 5 * $day);
    if ($who === 'spaeter-gesperrt') { $listUndeliverable($email); }
    if ($who === 'andere-mail') { $service->request('newsletter', $email, 'de', ['anders' => '1']); }   // another sign-up of the address took today's mail
    $before = $stateOf($email);
    $mkService(match ($who) { 'tuere-zu' => ['door' => $closedDoor], 'ohne-adresse' => ['baseUrl' => ''], default => [] })->request('newsletter', $email, 'de', []);
    $held[$who] = $stateOf($email) === $before;
}
check('Q27 no mail, nothing written — neither a longer link nor a mail note: the address is undeliverable since, another sign-up of the address had the mail of the day (the cap), a closed test door, no site address',
    $held === array_fill_keys(array_keys($held), true) && count($held) === 4, json_encode($held));

// A request that never got a mail: the next try after the cap sends its first one.
$service->request('newsletter', 'ohne@q.example', 'de', ['n' => '1']);
$service->request('newsletter', 'ohne@q.example', 'de', ['n' => '2']);
$service->request('newsletter', 'ohne@q.example', 'de', ['n' => '2']);
$capNotes = array_column($requestsOf('ohne@q.example'), 'mail_note');
$capMails = count($outboxOf('ohne@q.example'));
$age('ohne@q.example', $day, 3 * $day, 4 * $day);
$service->request('newsletter', 'ohne@q.example', 'de', ['n' => '2']);
$late     = $requestsOf('ohne@q.example');
$lateMail = $outboxOf('ohne@q.example')[1] ?? ['source' => '', 'html_body' => ''];
$listUndeliverable('wieder-da@q.example');
$service->request('newsletter', 'wieder-da@q.example', 'de', []);
$db->executeStatement("DELETE FROM newsletter_suppression WHERE email = 'wieder-da@q.example'");
$service->request('newsletter', 'wieder-da@q.example', 'de', []);
check('Q28 a request without a mail: over the cap the same submit again changes nothing; exactly 24 hours after the last mail it sends the first one, `signup:<id>/1` with the link of THIS request, the note cleared, the link valid from now; one refused as undeliverable gets its mail at the next try once the address is free',
    $capNotes === ['', 'cap'] && $capMails === 1 && count($late) === 2 && $late[1]['mail_note'] === '' && $lateMail['source'] === "signup:{$late[1]['id']}/1" && str_contains($lateMail['html_body'], htmlspecialchars($linkOf($late[1])))
    && abs(strtotime($late[1]['expires_at']) - time() - 7 * $day) < 30 && abs(strtotime($late[0]['expires_at']) - time() - 4 * $day) < 30
    && array_column($requestsOf('wieder-da@q.example'), 'mail_note') === [''] && count($outboxOf('wieder-da@q.example')) === 1, json_encode([$capNotes, $capMails, $late, $lateMail['source']]));

$service->request('newsletter', 'zwilling@q.example', 'de', []);
$age('zwilling@q.example', 2 * $day, 2 * $day, 5 * $day);
$said = $race('zwilling@q.example', ['-', '-']);
check('Q29 the identical submit twice at the same moment in two processes, a day after the first: ONE more mail, still one request',
    $calm($said) && count($requestsOf('zwilling@q.example')) === 1 && count($mailsOf('zwilling@q.example')) === 2 && count($outboxOf('zwilling@q.example')) === 2, json_encode([$said, count($outboxOf('zwilling@q.example'))]));

// ── C. the units of a confirmation ───────────────────────────────────────

echo "C. SignUpRequests::confirm() — the click, the hand-over and its result, the failure (build plan §2.1)\n";
$declare($shopFile('signUpHandOvers'), ['geschenkabo' => HarnessGiftHandOver::class, 'probe' => HarnessProbeHandOver::class]);
$em = $wireDi();
$service = $mkService();
/** A stored request whose link is open (or ends at $expires), without its mail. @return array{0: int, 1: string} its id and token */
$mkRequest = static function (string $key, string $email, array $payload = [], string $language = 'de', string $expires = '+168 hours'): array {
    $now    = new DateTimeImmutable(date('Y-m-d H:i:s'));
    $end    = $now->modify($expires);
    $secret = RequestTokens::newSecret();
    $row    = new SignUpRequest($key, $email, $language, $payload, SignUpRequests::payloadHash($key, $email, $payload), $secret, $end > $now ? $now : $end->modify('-168 hours'), $end);
    $em     = DI::getUnifiedEntityManager();
    $em->persist($row);
    $em->flush();

    return [(int) $row->getId(), (new RequestTokens($secret))->token((int) $row->getId())];
};
$rowOf      = static fn(int $id): array => $db->fetchAssociative('SELECT * FROM signup_request WHERE id = ?', [$id]) ?: [];
$subscriber = static fn(string $email): array => $db->fetchAssociative('SELECT * FROM newsletter_subscriber WHERE email = ?', [$email]) ?: [];
$handOverRun = new ReflectionMethod(SignUpRequests::class, 'handOver');

[$id, $token] = $mkRequest('newsletter', 'nora@c.example', ['email' => 'nora@c.example'], 'fr');
$said   = $service->confirm($token);
$row    = $rowOf($id);
$record = $subscriber('nora@c.example');
check('C1 the click with the default hand-over: `confirmed` — the row handed_over / done with its reference, confirmed by the person (actor `signup`), one attempt, the payload emptied; the marketing record `active` with origin signup:<id>, the click\'s time and the request\'s language',
    $said === SignUpRequests::CONFIRMED && $row['state'] === 'handed_over' && $row['result'] === 'done' && $row['result_text'] === 'Marketing-Datensatz #' . $record['id'] && $row['payload'] === ''
    && $row['confirmed_by'] === 'person' && $row['actor'] === 'signup' && $row['release_origin'] === '' && (int) $row['attempts'] === 1 && $row['error'] === ''
    && $record['state'] === 'active' && $record['consent_source'] === "signup:{$id}" && $record['consent_at'] === $row['confirmed_at'] && $record['language'] === 'fr',
    json_encode([$said, $row, $record]));

// What another connection sees while the hand-over runs.
$seen = [];
HarnessProbeHandOver::$do = static function (HandOverRequest $request, MarketingRecords $records) use (&$seen, $rowOf, $subscriber): HandOverResult {
    $records->consentByPerson($request->email, $request->origin, '', $request->language, $request->confirmedAt);
    $seen = [
        'row' => $rowOf($request->id), 'record' => $subscriber($request->email), 'request' => $request,
        'unit' => DI::getUnifiedEntityManager()->getTransaction(SignUpRequest::class)->isOpen(),
    ];
    return HandOverResult::done('Abo 2026-0042');
};
[$id, $token] = $mkRequest('probe', 'unit@c.example', ['gift' => 'Käse', 'n' => 6]);
$said  = $service->confirm($token);
$asked = $seen['request'] ?? null;
check('C2 the click is committed BEFORE the hand-over runs: inside it another connection reads `confirmed` with time and person, the payload still there; the hand-over\'s own write is not visible yet — it commits together with the result',
    $said === SignUpRequests::CONFIRMED && ($seen['row']['state'] ?? '') === 'confirmed' && $seen['row']['confirmed_by'] === 'person' && $seen['row']['confirmed_at'] !== null && $seen['row']['payload'] !== ''
    && $seen['record'] === [] && $seen['unit'] === true && $rowOf($id)['state'] === 'handed_over' && $rowOf($id)['result_text'] === 'Abo 2026-0042' && $subscriber('unit@c.example')['state'] === 'active',
    json_encode([$said, $seen['row'] ?? null, $seen['record'] ?? null, $rowOf($id)]));
check('C3 the hand-over gets the request as the contract says: id, address, payload, PERSON, origin signup:<id>, the click\'s time, actor `signup`',
    $asked instanceof HandOverRequest && $asked->id === $id && $asked->email === 'unit@c.example' && $asked->payload === ['gift' => 'Käse', 'n' => 6] && $asked->byPerson()
    && $asked->origin === "signup:{$id}" && $asked->confirmedAt->format('Y-m-d H:i:s') === $rowOf($id)['confirmed_at'] && $asked->actor === 'signup');

$before = $rowOf($id);
$runs   = HarnessProbeHandOver::$runs;
check('C4 a second call for the same link: `already`, nothing written, the hand-over not asked again (owner Q12)',
    $service->confirm($token) === SignUpRequests::ALREADY && $rowOf($id) === $before && HarnessProbeHandOver::$runs === $runs);

@unlink($errorLog);
HarnessProbeHandOver::$do = static function (HandOverRequest $request, MarketingRecords $records): HandOverResult {
    $records->consentByPerson($request->email, $request->origin, '', $request->language, $request->confirmedAt);
    throw new \DomainException("Der Debitor fehlt \xFC " . str_repeat('x', 1200));
};
[$id, $token] = $mkRequest('probe', 'wurf@c.example', ['gift' => 'Wein']);
$said = $service->confirm($token);
$row  = $rowOf($id);
check('C5 a hand-over that throws after it wrote: confirm() does not throw; the click SURVIVES (time, person), the row is `failed` with the error (cut to the column, valid UTF-8), the payload kept; what the hand-over wrote is rolled back; the reason is in the error log',
    $said === SignUpRequests::CONFIRMED && $row['state'] === 'failed' && $row['confirmed_by'] === 'person' && $row['confirmed_at'] !== null && str_starts_with($row['error'], 'Der Debitor fehlt') && mb_strlen($row['error']) === 1000
    && $row['payload'] === '{"gift":"Wein"}' && $row['result'] === '' && (int) $row['attempts'] === 1 && $subscriber('wurf@c.example') === []
    && str_contains((string) @file_get_contents($errorLog), "the hand-over of sign-up request {$id} failed — DomainException"),
    json_encode([$said, $row['state'], mb_strlen($row['error']), $subscriber('wurf@c.example')]));
check('C6 the link of a failed request confirms nothing again: `already`, the row as it was',
    $service->confirm($token) === SignUpRequests::ALREADY && $rowOf($id) === $row);

// What stage 5 builds on: a claim (confirmed, attempts + 1), then the same two units.
HarnessProbeHandOver::$do = static function (HandOverRequest $request, MarketingRecords $records): HandOverResult {
    $records->consentByPerson($request->email, $request->origin, '', $request->language, $request->confirmedAt);
    return HandOverResult::done('Abo ' . $request->id);
};
$db->executeStatement("UPDATE signup_request SET state = 'confirmed', attempts = attempts + 1 WHERE id = ? AND state = 'failed'", [$id]);
$handOverRun->invoke($mkService(), $id);
$again = $rowOf($id);
check('C7 the failed one claimed again (as the operator\'s repeat will) runs the same units: handed_over / done, two attempts, the error cleared, the payload emptied, the click\'s time kept and the record\'s yes with it',
    $again['state'] === 'handed_over' && $again['result_text'] === "Abo {$id}" && (int) $again['attempts'] === 2 && $again['error'] === '' && $again['payload'] === ''
    && $again['confirmed_at'] === $row['confirmed_at'] && $subscriber('wurf@c.example')['consent_at'] === $row['confirmed_at'], json_encode($again));
[$id, $token] = $mkRequest('probe', 'rest@c.example', ['gift' => 'Tee']);
$claims = [DI::getUnifiedEntityManager()->getRepository(SignUpRequest::class)->claimClick($id, 'signup', new DateTimeImmutable()), DI::getUnifiedEntityManager()->getRepository(SignUpRequest::class)->claimClick($id, 'signup', new DateTimeImmutable())];
$left   = [$rowOf($id)['state'], $service->confirm($token)];
$handOverRun->invoke($mkService(), $id);
check('C8 a request left `confirmed` (the process died between click and hand-over): the claim goes to one caller only, a later click says `already` and starts nothing — and the row is still repeatable to its end',
    $claims === [true, false] && $left === ['confirmed', SignUpRequests::ALREADY] && $rowOf($id)['state'] === 'handed_over' && $subscriber('rest@c.example')['state'] === 'active', json_encode([$claims, $left, $rowOf($id)]));

// Overtaken while it ran: a repeat claimed the request meanwhile.
HarnessProbeHandOver::$do = static function (HandOverRequest $request, MarketingRecords $records) use ($db): HandOverResult {
    $records->consentByPerson($request->email, $request->origin, '', $request->language, $request->confirmedAt);
    $db->executeStatement('UPDATE signup_request SET attempts = attempts + 1 WHERE id = ?', [$request->id]);
    return HandOverResult::done('zu spät');
};
[$id, $token] = $mkRequest('probe', 'ueberholt@c.example', ['gift' => 'Brot']);
$service->confirm($token);
$row = $rowOf($id);
check('C9 a run that was overtaken (another claim raised `attempts` meanwhile) writes neither its result nor a failure over the other one\'s row, and its own writes are rolled back',
    $row['state'] === 'confirmed' && (int) $row['attempts'] === 2 && $row['result'] === '' && $row['error'] === '' && $row['payload'] !== '' && $subscriber('ueberholt@c.example') === [], json_encode($row));

HarnessProbeHandOver::$do = static function (HandOverRequest $request, MarketingRecords $records): HandOverResult {
    $records->consentByPerson($request->email, $request->origin, '', $request->language, $request->confirmedAt);
    try {
        DI::getUnifiedEntityManager()->getTransaction(SignUpRequest::class)->run(static fn() => throw new \RuntimeException('innen'));
    } catch (\RuntimeException) {
    }
    return HandOverResult::done('halb');
};
[$id, $token] = $mkRequest('probe', 'halb@c.example');
$service->confirm($token);
check('C10 a hand-over that swallows a failed inner unit and reports «done» is `failed`, never half a result: nothing of it is committed',
    $rowOf($id)['state'] === 'failed' && $rowOf($id)['result'] === '' && $subscriber('halb@c.example') === [], json_encode($rowOf($id)));

HarnessProbeHandOver::$do = static fn(HandOverRequest $request, MarketingRecords $records): HandOverResult => HandOverResult::refused('Das Abo «Käse des Monats» wird nicht mehr angeboten.');
[$id, $token] = $mkRequest('probe', 'nein@c.example', ['gift' => 'Käse']);
$service->confirm($token);
$refusedRow = $rowOf($id);
$listUndeliverable('zu@c.example');
[$zuId, $zuToken] = $mkRequest('newsletter', 'zu@c.example');
$service->confirm($zuToken);
$zuRow = $rowOf($zuId);
check('C11 a refusal is an end, not a failure (plan S4): handed_over / refused with the reason, the payload emptied; the default hand-over refuses an address that became undeliverable with `blockedText`, no record written',
    $refusedRow['state'] === 'handed_over' && $refusedRow['result'] === 'refused' && $refusedRow['result_text'] === 'Das Abo «Käse des Monats» wird nicht mehr angeboten.' && $refusedRow['payload'] === '' && $refusedRow['error'] === ''
    && $zuRow['state'] === 'handed_over' && $zuRow['result'] === 'refused' && str_starts_with($zuRow['result_text'], 'An diese Adresse können wir zurzeit keine E-Mails senden.') && $subscriber('zu@c.example') === [],
    json_encode([$refusedRow, $zuRow], JSON_UNESCAPED_UNICODE));

[$id, $token] = $mkRequest('weg-abo', 'weg2@c.example', ['gift' => 'x']);
$said = $service->confirm($token);
check('C12 the hand-over is not registered any more: the click is stored, the row `failed` with a sentence that names it, the payload kept',
    $said === SignUpRequests::CONFIRMED && $rowOf($id)['state'] === 'failed' && $rowOf($id)['error'] === '«weg-abo» ist nicht mehr eingerichtet.' && $rowOf($id)['confirmed_at'] !== null && $rowOf($id)['payload'] !== '', json_encode($rowOf($id)));
[$id, $token] = $mkRequest('newsletter', 'alt@c.example', [], 'de', '-1 second');
$before = $rowOf($id);
$said   = [$service->confirm($token), $service->confirm('999999.' . substr($token, strpos($token, '.') + 1)), $service->confirm('')];
$same   = $rowOf($id) === $before;
$db->executeStatement('DELETE FROM signup_request WHERE id = ?', [$id]);
check('C13 an expired link `expired`, an unknown, an empty and a deleted one `invalid` — nothing written, no record',
    $said === [SignUpRequests::EXPIRED, SignUpRequests::INVALID, SignUpRequests::INVALID] && $same && $service->confirm($token) === SignUpRequests::INVALID && $subscriber('alt@c.example') === [], json_encode($said));

// A «no» that came AFTER the click (review 2026-12-19): the click of two days ago, the hand-over failed, the operator repeats today.
$clicked  = new DateTimeImmutable(date('Y-m-d H:i:s', time() - 2 * 86400));
$ago      = static fn(string $step): DateTimeImmutable => $clicked->modify($step);
/** A request of the default hand-over the person confirmed two days ago, `failed` or left `confirmed`. */
$clickedRequest = static function (string $email, string $state = 'failed') use ($mkRequest, $db, $ago, $clicked): array {
    [$id, $token] = $mkRequest('newsletter', $email);
    $db->executeStatement("UPDATE signup_request SET state = ?, created_at = ?, confirmed_at = ?, updated_at = ?, confirmed_by = 'person', actor = 'signup', attempts = 1, error = IF(? = 'failed', 'Datenbank nicht erreichbar', '') WHERE id = ?",
        [$state, $ago('-1 hour')->format('Y-m-d H:i:s'), $clicked->format('Y-m-d H:i:s'), $clicked->format('Y-m-d H:i:s'), $state, $id]);

    return [$id, $token];
};
$noOf   = static fn(string $email): array => $db->fetchAllAssociative('SELECT reason, origin, created_at FROM newsletter_suppression WHERE email = ?', [$email]);
$known  = static function (string $email) use ($ago): void { MarketingRecords::create()->recordConsent($email, 'Kora Muster', 'de', 'Brief', $ago('-30 days'), 'max', $ago('-30 days')); };
$repeat = static function (int $id) use ($mkService): array { $row = $mkService()->repeat($id); return [$row->getState(), $row->getResult(), $row->getResultText()]; };
$later  = ['handed_over', 'refused', 'Hat nach der Bestätigung nein gesagt — das ändert nur die Person selbst.'];

$afterNo = [];
foreach (['link' => ['newsletter:9', '+1 day', 'failed'], 'sekunde' => ['backend', '+0 seconds', 'failed'], 'abbruch' => ['backend', '+1 second', 'confirmed'], 'liste' => ['newsletter:9', '+1 day', 'failed']] as $case => [$origin, $step, $state]) {
    $email = "spaeter-{$case}@c.example";
    if ($case !== 'liste') { $known($email); }   // «liste»: the «no» stands on the suppression list alone
    [$id] = $clickedRequest($email, $state);
    MarketingRecords::create()->refuse($email, $origin, $ago($step));
    $before = [$subscriber($email), $noOf($email)];
    $afterNo[$case] = [$repeat($id), [$subscriber($email), $noOf($email)] === $before, $rowOf($id)['confirmed_by']];
}
check('C14 «Nochmals versuchen …» NEVER goes over a «no» given after the click — by the unsubscribe link or the operator, in the same second, on a run that broke off, on the suppression list alone: the request ends refused with a reason for the list, the record and the list stay as they were',
    $afterNo === array_fill_keys(array_keys($afterNo), [$later, true, 'person']) && count($afterNo) === 4, json_encode($afterNo, JSON_UNESCAPED_UNICODE));

$known('frueher@c.example');
MarketingRecords::create()->refuse('frueher@c.example', 'newsletter:8', $ago('-1 second'));
[$id]  = $clickedRequest('frueher@c.example');
$older = [$repeat($id), $subscriber('frueher@c.example'), $noOf('frueher@c.example'), $id];
MarketingRecords::create()->refuse('frueher-liste@c.example', 'newsletter:8', $ago('-3 days'));
[$id]  = $clickedRequest('frueher-liste@c.example');
$olderListed = [$repeat($id)[1], $subscriber('frueher-liste@c.example')['state'] ?? '', $noOf('frueher-liste@c.example')];
$known('sofort@c.example');
MarketingRecords::create()->refuse('sofort@c.example', 'newsletter:8', $ago('-1 day'));
[, $token] = $mkRequest('newsletter', 'sofort@c.example');
$first = [$mkService()->confirm($token), $subscriber('sofort@c.example')['state'] ?? '', $noOf('sofort@c.example')];
check('C15 a «no» from BEFORE the click is lifted as ever: by the repeat of a failed run (the yes with the time of the click) and by the click itself',
    $older[0][1] === 'done' && $older[1]['state'] === 'active' && $older[1]['consent_source'] === "signup:{$older[3]}" && $older[1]['consent_at'] === $clicked->format('Y-m-d H:i:s') && $older[2] === []
    && $olderListed === ['done', 'active', []] && $first === [SignUpRequests::CONFIRMED, 'active', []], json_encode([$older, $olderListed, $first], JSON_UNESCAPED_UNICODE));

// Refused on the operator's release, then the person signs up again — within the day of the first mail (decisions 2 and 14).
$known('doch@c.example');
MarketingRecords::create()->refuse('doch@c.example', 'newsletter:8', $ago('-3 days'));
$service->request('newsletter', 'doch@c.example', 'de', []);
$refusedRow = $mkService()->release((int) $requestsOf('doch@c.example')[0]['id'], 'Telefon', 'max.muster');
$service->request('newsletter', 'doch@c.example', 'de', []);
$service->request('newsletter', 'doch@c.example', 'de', []);
$within = [$refusedRow->getResult(), array_column($requestsOf('doch@c.example'), 'mail_note'), count($outboxOf('doch@c.example'))];
$age('doch@c.example', $day + 60);
$service->request('newsletter', 'doch@c.example', 'de', []);
$second = $requestsOf('doch@c.example');
$sentTo = $outboxOf('doch@c.example')[1] ?? ['source' => '', 'html_body' => ''];
$noKept = $noOf('doch@c.example') !== [];
$click  = $mkService()->confirm($tokenOf($linkOf($second[1])));
check('C17 a release refused because of a «no», the person signs up again within the day: the cap holds the mail back, a second try too; her next try after 24 hours brings it, and only the click on ITS link lifts the «no»',
    $within === ['refused', ['', 'cap'], 1] && count($second) === 2 && $second[1]['mail_note'] === '' && $sentTo['source'] === "signup:{$second[1]['id']}/1" && str_contains($sentTo['html_body'], htmlspecialchars($linkOf($second[1]))) && $noKept
    && $click === SignUpRequests::CONFIRMED && $subscriber('doch@c.example')['state'] === 'active' && $noOf('doch@c.example') === [], json_encode([$within, $second, $sentTo['source'], $click], JSON_UNESCAPED_UNICODE));

$known('hinundher@c.example');
[$id] = $clickedRequest('hinundher@c.example');
MarketingRecords::create()->refuse('hinundher@c.example', 'newsletter:9', $ago('+1 hour'));
MarketingRecords::create()->consentByPerson('hinundher@c.example', 'newsletter:9', now: $ago('+2 hours'));
$before  = $subscriber('hinundher@c.example');
$forth   = [$repeat($id)[1], $subscriber('hinundher@c.example') === $before];
$known('gesperrt@c.example');
[$id] = $clickedRequest('gesperrt@c.example');
MarketingRecords::create()->refuse('gesperrt@c.example', 'newsletter:9', $ago('+1 hour'));
$db->executeStatement("UPDATE newsletter_suppression SET reason = 'undeliverable' WHERE email = 'gesperrt@c.example'");
$shut = [$repeat($id), $subscriber('gesperrt@c.example')['state']];
check('C16 a «no» the person took back herself since then does not count: done, the newer yes untouched; an address that is undeliverable as well is refused as undeliverable',
    $forth === ['done', true] && $shut[0][1] === 'refused' && str_starts_with($shut[0][2], 'An diese Adresse können wir zurzeit keine E-Mails senden.') && $shut[1] === 'unsubscribed', json_encode([$forth, $shut], JSON_UNESCAPED_UNICODE));

// ── O. the operator's list ───────────────────────────────────────────────

echo "O. Newsletter › Anmeldungen (stage 5): the list, the ⋮, the window, release, resend, repeat, discard, the dashboard, the roles — through a host double\n";
$em      = $wireDi();
$service = $mkService();
$user    = new AuthUser(['id' => 1, 'user_name' => 'max.muster', 'roles' => ['admin']]);
$backendCfg = require $root . '/packages/module-backend/src/App/Config/backendConfig.inc.php';
/** The role a host action needs — with the shipped config, or with what a project puts beside it. */
$roleOf  = static fn(string $action, array $more = []): string => AuthService::requiredRole(
    $backendCfg['moduleRole'], array_replace_recursive($backendCfg['controllers'], ['newsletter' => ['NewsletterSignUpsController' => $more]]), 'newsletter', 'NewsletterSignUpsController', $action . 'Action');
DI::getInstance()->set('CsrfService', fn() => new class {
    public function getToken(): string { return 'tok'; }
    public function generateEntityToken(string $type, int $id): string { return "{$type}:{$id}"; }
    public function validateEntityToken(string $token, string $type, int $id): bool { return $token === "{$type}:{$id}"; }
}, true);
$auth = new class($roleOf, $user) {
    public array $more = [];
    public function __construct(private \Closure $roleOf, public AuthUser $user) {}
    public function getCurrentUser(): AuthUser { return $this->user; }
    public function canReach(AuthUser $user, string $module, string $group, string $controller, string $action): bool
    {
        return [$module, $group, $controller] === SignUpsLayout::ROUTE && AuthService::hasSufficientRole($user, ($this->roleOf)($action, $this->more));
    }
};
DI::getInstance()->set('AuthService', fn() => $auth, true);
/** The request the next action reads — the DI container keeps the first set(), so the double's data changes. */
$asked = new class {
    public array $get = [];
    public ?array $post = null;
    public bool $fetch = true;
    public function getGetParameter(string $p): mixed { return $this->get[$p] ?? null; }
    public function isPost(): bool { return $this->post !== null; }
    public function getPostParameters(): array { return $this->post ?? []; }
    public function getMode(): \Z77\Core\Http\RequestMode { return $this->fetch ? \Z77\Core\Http\RequestMode::Fetch : \Z77\Core\Http\RequestMode::Page; }
};
DI::getInstance()->set('Request', fn() => $asked, true);
$screen = static fn() => new class($mkService) {
    use SignUpsControllerTrait {
        listAction as public; doneAction as public; actionsAction as public; detailAction as public;
        releaseAction as public; resendAction as public; repeatAction as public; discardAction as public;
    }
    public array $context = [];
    public array $flashes = [];
    public array $partials = [];
    public ?string $redirectedTo = null;
    public object $layoutManager;
    public object $messageService;
    public object $help;
    public function __construct(private \Closure $mkService)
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
    protected function signUpRequests(): SignUpRequests { return ($this->mkService)(); }
    protected function em() { return DI::getUnifiedEntityManager(); }
    protected function html(array $context = []): \Z77\Core\Http\Response\HtmlResponse { $this->context = $context; return new \Z77\Core\Http\Response\HtmlResponse(null, $context); }
    protected function redirect(string $url, int $status = 302): \Z77\Core\Http\Response\RedirectResponse { $this->redirectedTo = $url; return new \Z77\Core\Http\Response\RedirectResponse($url, $status); }
    protected function fetch(): \Z77\Core\Http\Response\FetchResponse { return new \Z77\Core\Http\Response\FetchResponse(); }
    protected function fetchError(string $text): \Z77\Core\Http\Response\FetchResponse { $this->messageService->pushFlash('error', $text); return $this->fetch()->setStatus('error'); }
};
/** Calls an action: [its host, its commands as "action:scope" (also of an HTML answer), its status]. */
$call = static function (string $action, array $get = [], ?array $post = null, bool $fetch = true) use ($asked, $screen): array {
    [$asked->get, $asked->post, $asked->fetch] = [$get, $post, $fetch];
    $host     = $screen();
    $res      = $host->{$action . 'Action'}();
    $commands = $res instanceof \Z77\Core\Http\Response\RedirectResponse ? [] : (fn() => $this->commands)->call($res);
    $status   = $res instanceof \Z77\Core\Http\Response\FetchResponse ? ((fn() => $this->build())->call($res)['status'] ?? '') : '';
    return [$host, array_map(static fn(array $c): string => $c['action'] . ':' . ($c['window'] ?? $c['name'] ?? ''), $commands), $status];
};
$tok = static fn(int $id, array $more = []): array => $more + ['entity_csrf' => "signUpRequest:{$id}", '_origin' => 'region:' . SignUpListing::OPEN_ID . '-list'];
$tpl = new class($root) {
    public function __construct(private string $root) {}
    public function partial(string $path, array $context = [], ?string $ns = null): string
    {
        $dir = $ns === 'Z77\\Shared' ? $this->root . '/packages/kernel/shared/res/view/templates/' : $this->root . '/packages/module-newsletter/res/view/templates/';
        return (function (string $z77TplPath, array $z77TplContext) { extract($z77TplContext, EXTR_SKIP); ob_start(); require $z77TplPath; return ob_get_clean(); })->call($this, $dir . $path . '.tpl.php', $context);
    }
};
$page  = static fn(string $name, array $context): string => $tpl->partial(SignUpsLayout::TPL . '/' . $name, $context + ['csrfToken' => 'tok']);
$plain = static fn(string $html): string => trim((string) preg_replace('/\s+/', ' ', strip_tags($html)));
$seed  = json_decode((string) file_get_contents($package . '/data/framework/routing/navigation.d/module-newsletter.json'), true);
$leaf  = array_column($seed, null, 'key')['newsletter-sign-ups'] ?? [];
$hostFile = (string) file_get_contents($root . '/packages/module-backend/src/Ui/Controllers/Newsletter/NewsletterSignUpsController.php');
check('O1 the mount (ADR-018): a thin host guarded by trait_exists, its layout config one line, the menu entry «Newsletter › Anmeldungen» of its own after «Marketing-Datensätze» (board answer 1); the route of the menu, the links and canReach() is one',
    str_contains($hostFile, 'if (trait_exists(SignUpsControllerTrait::class))') && str_contains($hostFile, 'use SignUpsControllerTrait;') && str_contains($hostFile, 'extends BackendAbstractController')
    && str_contains((string) file_get_contents($root . '/packages/module-backend/src/Ui/Config/Newsletter/newsletterSignUpsControllerConfig.inc.php'), 'SignUpsLayout::config()')
    && SignUpsLayout::config()['levelElements']['body']['main'][0]['path'] === SignUpsLayout::TPL && SignUpsLayout::BASE === '/' . implode('/', SignUpsLayout::ROUTE)
    && [$leaf['module'] ?? '', $leaf['group'] ?? '', $leaf['controller'] ?? '', $leaf['action'] ?? ''] === [...SignUpsLayout::ROUTE, 'list'] && $leaf['name'] === 'Anmeldungen' && $leaf['parent_key'] === 'newsletter' && $leaf['sort_key'] === 3);

// One request per status, stored with what the list reads. Dates of the last days (retention, stage 7).
HarnessProbeHandOver::$release = true;
HarnessProbeHandOver::$do      = static fn(): HandOverResult => throw new \RuntimeException('Datenbank nicht erreichbar');
$ids = [];
$service->request('newsletter', 'wartet@o.example', 'de', []);
$ids['wait'] = (int) $requestsOf('wartet@o.example')[0]['id'];
[$ids['shop']]    = $mkRequest('geschenkabo', 'shop@o.example', ['abo' => 'Käse des Monats', 'beschenkte_person' => 'Lea Baumann', 'karte' => true, 'extras' => ['Wein', 'Brot'], 'notiz' => '']);
[$ids['late']]    = $mkRequest('newsletter', 'spaet@o.example', [], 'de', '-2 hours');
[$ids['failed'], $failedToken] = $mkRequest('probe', 'fehler@o.example', ['gift' => 'Tee']);
$service->confirm($failedToken);
[$ids['broken']]  = $mkRequest('newsletter', 'abbruch@o.example');
[$ids['running']] = $mkRequest('newsletter', 'laeuft@o.example');
// PHP's clock, as the code writes it — the database server's NOW() may stand in another time zone.
foreach (['broken' => '-11 minutes', 'running' => 'now'] as $which => $since) {
    $at = date('Y-m-d H:i:s', strtotime($since));
    $db->executeStatement("UPDATE signup_request SET state = 'confirmed', confirmed_at = ?, confirmed_by = 'person', actor = 'signup', attempts = 1, updated_at = ? WHERE id = ?", [$at, $at, $ids[$which]]);
}
[$ids['done'], $doneToken] = $mkRequest('newsletter', 'fertig@o.example');
$service->confirm($doneToken);
$statusOf = static fn(object $host): array => array_column(array_map(static fn(array $r): array => [$r['request']->getEmail(), $r['status']], $host->context['rows']), 1, 0);
[$open]    = $call('list', ['f_email' => '@o.example']);
[$done]    = $call('done', ['f_email' => '@o.example']);
$filtered  = [];
foreach (['waiting', 'unconfirmed', 'error', 'nonsense'] as $status) {
    $filtered[$status] = array_keys($statusOf($call('list', ['f_email' => '@o.example', 'status' => $status])[0]));
    sort($filtered[$status]);
}
check('O2 the tabs and the FOUR statuses (board answers 2, 3): «Offen» holds wartet (link valid — also a confirmation that is being carried out this moment), nicht bestätigt (link expired) and Fehler (`failed` as well as one broken off more than 10 minutes ago); «Erledigt» the rest; the filter «Status» reads the same rule in SQL, an unknown value is no filter',
    $statusOf($open) === ['laeuft@o.example' => 'waiting', 'abbruch@o.example' => 'error', 'fehler@o.example' => 'error', 'shop@o.example' => 'waiting', 'wartet@o.example' => 'waiting', 'spaet@o.example' => 'unconfirmed']
    && $statusOf($done) === ['fertig@o.example' => 'done'] && $open->context['paging']->total === 6
    && $filtered['waiting'] === ['laeuft@o.example', 'shop@o.example', 'wartet@o.example'] && $filtered['unconfirmed'] === ['spaet@o.example'] && $filtered['error'] === ['abbruch@o.example', 'fehler@o.example'] && count($filtered['nonsense']) === 6,
    json_encode([$statusOf($open), $statusOf($done), $filtered]));
[$onlyShop] = $call('list', ['f_email' => '@o.example', 'for' => 'geschenkabo'], null, false);
$bar        = $page('toolbar', $onlyShop->context);
$oneTitle   = ['newsletter' => 'Newsletter'];
$labels     = static fn(\Z77\Shared\Listing\ListDefinition $d): array => array_map(static fn(\Z77\Shared\Listing\Column $c): string => $c->label, $d->columns());
$barOne     = $page('toolbar', ['signUpTab' => 'list', 'titles' => $oneTitle, 'state' => SignUpListing::openDefinition($oneTitle)->read([])]);
$barDone    = $page('toolbar', $call('done')[0]->context);
check('O3 «Anmeldung für» — column and filter — only where more than one thing can be signed up for (board answer 4); the filter reaches the search; «Status ▾» only on «Offen»; the toolbar of the page carries the tabs, the action cell stays empty',
    array_keys($statusOf($onlyShop)) === ['shop@o.example'] && in_array('Anmeldung für', $labels(SignUpListing::openDefinition($onlyShop->context['titles'])), true)
    && !in_array('Anmeldung für', $labels(SignUpListing::openDefinition($oneTitle)), true) && !in_array('Anmeldung für', $labels(SignUpListing::doneDefinition($oneTitle)), true)
    && str_contains($bar, 'Anmeldung für') && str_contains($bar, '>Offen<') && !str_contains($barOne, 'Anmeldung für') && str_contains($barOne, 'nicht bestätigt') && !str_contains($barDone, 'nicht bestätigt') && str_contains($barDone, 'Geschenkabo')
    && $onlyShop->partials === ['hc2' => ['toolbar']], json_encode([$statusOf($onlyShop), $onlyShop->partials]));
$listHtml = $page('listAction', $open->context);
$cells    = static function (string $html, string $email): string {
    preg_match('~<div class="be-list__row">(?:(?!<div class="be-list__row">).)*' . preg_quote($email, '~') . '.*?</div>~s', $html, $m);
    return trim((string) preg_replace('/\s+/', ' ', strip_tags($m[0] ?? '')));
};
check('O4 the rows: «gesendet», «nicht bestätigt», «Fehler» with the sentence what to do; nothing of the code\'s words — no «Übergabe», no hand-over key, no stored state (board answer 4)',
    str_contains($cells($listHtml, 'wartet@o.example'), 'Newsletter wartet gesendet') && str_contains($cells($listHtml, 'spaet@o.example'), 'nicht bestätigt')
    && str_contains($cells($listHtml, 'fehler@o.example'), 'Probe Fehler') && str_contains($cells($listHtml, 'fehler@o.example'), 'Nicht angelegt. Nochmals versuchen.')
    && preg_match('/Übergabe|handed_over|>failed<|>pending<|geschenkabo</', $listHtml) !== 1 && substr_count($listHtml, 'data-menu-open=') === 6, $cells($listHtml, 'wartet@o.example') . ' / ' . $cells($listHtml, 'fehler@o.example'));
[$blockedId] = $mkRequest('newsletter', 'sperre@o.example');
$db->executeStatement("UPDATE signup_request SET mail_note = 'undeliverable' WHERE id = ?", [$blockedId]);
$notes = [];
foreach (array_keys(SignUpWords::MAIL_NOTES) as $note) {
    $db->executeStatement('UPDATE signup_request SET mail_note = ? WHERE id = ?', [$note, $blockedId]);
    $notes[] = $cells($page('listAction', $call('list', ['f_email' => 'sperre@o.example'])[0]->context), 'sperre@o.example');
}
check('O5 the column «Mail» says why no mail went (owner Q5: the operator sees it here): unzustellbar, Obergrenze, Testbetrieb, Postausgang',
    array_map(static fn(string $c): bool => str_contains($c, 'keine · '), $notes) === [true, true, true, true] && str_contains($notes[0], 'unzustellbar') && str_contains($notes[1], 'Obergrenze') && str_contains($notes[2], 'Testbetrieb') && str_contains($notes[3], 'Postausgang'), json_encode($notes, JSON_UNESCAPED_UNICODE));

$menu = static fn(int $id): array => $call('actions', ['id' => (string) $id])[0]->context['actions'] ?? [];
HarnessProbeHandOver::$release = false;
[$noRelease] = $mkRequest('probe', 'ohne@o.example');
$menus = array_map($menu, $ids);
$menuHtml = $page('actions', $call('actions', ['id' => (string) $ids['wait']])[0]->context) . $page('actions', $call('actions', ['id' => (string) $ids['failed']])[0]->context);
check('O6 the ⋮ per status: wartet → Freigeben, Mail erneut senden; nicht bestätigt → Freigeben; Fehler (both kinds) → Nochmals versuchen, Verwerfen; being carried out or erledigt → only Öffnen; no «Freigeben …» where the hand-over does not allow it',
    $menus === ['wait' => ['release', 'resend'], 'shop' => ['release', 'resend'], 'late' => ['release'], 'failed' => ['repeat', 'discard'], 'broken' => ['repeat', 'discard'], 'running' => [], 'done' => []]
    && $menu($noRelease) === ['resend'] && $plain($menuHtml) === 'Öffnen Freigeben … Mail erneut senden … Öffnen Nochmals versuchen … Verwerfen …', json_encode([$menus, $menu($noRelease), $plain($menuHtml)], JSON_UNESCAPED_UNICODE));

// The roles (plan S11): the shipped config, and a project that opens the list to its EDITOR.
$all      = ['list', 'done', 'actions', 'detail', 'release', 'resend', 'repeat', 'discard'];
$shipped2 = array_map(static fn(string $a): string => $roleOf($a), $all);
$opened   = ['controllerRole' => AuthRole::EDITOR];
$auth->more = $opened;
$auth->user = new AuthUser(['id' => 2, 'user_name' => 'redaktor', 'roles' => ['editor']]);
$editorMenus = [$menu($ids['wait']), $menu($ids['late']), $menu($ids['failed'])];
[$auth->more, $auth->user] = [[], $user];
check('O7 the roles are the config\'s (owner Q3, plan S11): shipped ADMIN for every action; with a controllerRole EDITOR beside it the EDITOR gets list, window, resend and discard — release and repeat stay ADMIN, refused by AccessGuard and absent from his ⋮',
    array_unique($shipped2) === [AuthRole::ADMIN] && array_combine($all, array_map(static fn(string $a): string => $roleOf($a, $opened), $all)) === ['list' => AuthRole::EDITOR, 'done' => AuthRole::EDITOR, 'actions' => AuthRole::EDITOR,
        'detail' => AuthRole::EDITOR, 'release' => AuthRole::ADMIN, 'resend' => AuthRole::EDITOR, 'repeat' => AuthRole::ADMIN, 'discard' => AuthRole::EDITOR]
    && $editorMenus === [['resend'], [], ['discard']], json_encode([$shipped2, $editorMenus]));

// The window.
[$winShop]   = $call('detail', ['id' => (string) $ids['shop'], '_origin' => 'region:x']);
[$winFailed] = $call('detail', ['id' => (string) $ids['failed']]);
[$winBroken] = $call('detail', ['id' => (string) $ids['broken']]);
[$winDone]   = $call('detail', ['id' => (string) $ids['done']]);
$html = [$page('detail', $winShop->context), $page('detail', $winFailed->context), $page('detail', $winBroken->context), $page('detail', $winDone->context)];
check('O8 the window, read only: what was typed under «Eingabe» (a project\'s fields by their names, empty ones left out), the link\'s end; a «Fehler» says in one line who confirmed, what did not work, why and how often it was tried; a finished one its result and «geleert»; the history from the stored times; no save, no field',
    str_contains($plain($html[0]), 'Anmeldung für: Geschenkabo') && str_contains($plain($html[0]), 'Link gültig bis: ') && str_contains($plain($html[0]), 'Eingabe Abo: Käse des Monats Beschenkte person: Lea Baumann Karte: ja Extras: Wein, Brot Verlauf')
    && str_contains($plain($html[1]), 'Fehler: Die Person hat bestätigt, die Anmeldung für «Probe» konnte aber nicht angelegt werden. Grund: Datenbank nicht erreichbar (Versuch 1).')
    && str_contains($plain($html[2]), 'Grund: Der Vorgang wurde unterbrochen (Versuch 1).')
    && str_contains($plain($html[3]), 'Ergebnis: Marketing-Datensatz #') && str_contains($plain($html[3]), 'Nach dem Anlegen geleert.') && !str_contains($html[3], 'z77-form-actions')
    && array_column($winFailed->context['history'], 'what') === ['Eingang über das Formular', 'Bestätigt (Klick im Mail)', 'Fehler: nicht angelegt'] && array_column($winDone->context['history'], 'by') === ['Besucher', 'Person', 'System']
    && !str_contains(implode('', $html), '<input') && str_contains($html[0], 'data-window="newsletter-sign-up"') && $winShop->partials === ['main' => ['detail']], json_encode(array_map($plain, $html), JSON_UNESCAPED_UNICODE));
[$winGone, , $goneS] = $call('detail', ['id' => '999999']);
check('O9 a request that is gone: the sentence, no window', $goneS === 'error' && str_contains($winGone->flashes[0][1], 'gibt es nicht mehr'));

// Release.
[$askRelease]        = $call('release', ['id' => (string) $ids['late'], '_origin' => 'window:4']);
[$noOrigin, $noCmd]  = $call('release', ['id' => (string) $ids['late']], $tok($ids['late'], ['release_origin' => '  ', '_dirty_base' => 'abcdef01']));
[$longOrigin]        = $call('release', ['id' => (string) $ids['late']], $tok($ids['late'], ['release_origin' => str_repeat('ä', 191)]));
[$badToken, , $badS] = $call('release', ['id' => (string) $ids['late']], ['entity_csrf' => 'x', 'release_origin' => 'Telefon']);
$untouched           = $rowOf($ids['late'])['state'];
check('O10 «Freigeben …» asks for the origin: without one the window comes back with the sentence at the field, nothing written; one that is too long and a stale entity token are refused as well',
    $askRelease->partials === ['main' => ['release']] && $askRelease->context['origin'] === 'window:4' && $noOrigin->context['errors'] === ['origin' => 'Bitte angeben, woher die Freigabe kommt.'] && $noCmd === [] && $noOrigin->context['dirtyBase'] === 'abcdef01'
    && str_contains($page('release', $noOrigin->context), 'Bitte angeben, woher die Freigabe kommt.') && array_keys($longOrigin->context['errors']) === ['origin'] && $badS === 'error' && $untouched === 'pending', json_encode([$noOrigin->context['errors'], $noCmd, $untouched], JSON_UNESCAPED_UNICODE));
[$released, $releasedCmd, $releasedS] = $call('release', ['id' => (string) $ids['late']], $tok($ids['late'], ['release_origin' => ' Telefon vom 18.12. ', '_origin' => 'window:4']));
$lateRow    = $rowOf($ids['late']);
$lateRecord = $subscriber('spaet@o.example');
check('O11 the release of a request whose link has EXPIRED (decision 8): handed over as confirmed by the operator with his name and the typed origin; the marketing record carries the same origin; the window closes, the one behind it and the list follow',
    [$lateRow['state'], $lateRow['result'], $lateRow['confirmed_by'], $lateRow['release_origin'], $lateRow['actor'], (int) $lateRow['attempts'], $lateRow['payload']] === ['handed_over', 'done', 'operator', 'Telefon vom 18.12.', 'max.muster', 1, '']
    && $lateRecord['state'] === 'active' && $lateRecord['consent_source'] === 'Telefon vom 18.12.' && $releasedS === 'success' && $releasedCmd === ['close-window:', 'refresh-window:4', 'refresh-region:' . SignUpListing::openDefinition([])->region()]
    && $released->flashes === [['success', 'Anmeldung von «spaet@o.example» freigegeben.']], json_encode([$lateRow, $lateRecord['consent_source'] ?? null, $releasedCmd, $released->flashes], JSON_UNESCAPED_UNICODE));
$doneCells = $cells($page('done', $call('done', ['f_email' => 'spaet@o.example'])[0]->context), 'spaet@o.example');
check('O12 «Erledigt»: «Von» is the proof — the operator with the origin he typed', str_contains($doneCells, 'erledigt') && str_contains($doneCells, 'max.muster · Telefon vom 18.12.') && str_contains($doneCells, 'Marketing-Datensatz #' . $lateRecord['id']), $doneCells);

$insertRecord('nein@o.example', 'unsubscribed', ['refused_source' => 'newsletter:3', 'unsubscribed_at' => '2026-11-14 08:00:00']);
$listNo('nein@o.example');
[$noId, $noToken]   = $mkRequest('newsletter', 'nein@o.example');
$recordsNow         = $records();
[$overNo, $overCmd] = $call('release', ['id' => (string) $noId], $tok($noId, ['release_origin' => 'Brief vom 16.12.', '_dirty_base' => 'abcdef01']));
$noRow  = $rowOf($noId);
$noHtml = $page('release', $overNo->context);
check('O13 a release NEVER goes over a recorded «no» (decision 12, board 4c): the sentence stands in the window, the typed origin in its field, the form counts as saved; nothing on the record or the suppression list; the request is done as refused, the list behind follows',
    $overNo->context['errors'] === ['' => 'Hat am 14.11.2026 nein gesagt — das ändert nur die Person selbst.'] && str_contains($noHtml, 'value="Brief vom 16.12."') && $overNo->context['dirtyBase'] === '' && $overCmd === ['refresh-region:' . SignUpListing::openDefinition([])->region()]
    && $records() === $recordsNow && [$noRow['state'], $noRow['result'], $noRow['confirmed_by'], $noRow['release_origin']] === ['handed_over', 'refused', 'operator', 'Brief vom 16.12.']
    && str_contains($cells($page('done', $call('done', ['f_email' => 'nein@o.example'])[0]->context), 'nein@o.example'), 'Abgelehnt: Hat am 14.11.2026 nein gesagt'), json_encode([$overNo->context['errors'], $overCmd, $noRow], JSON_UNESCAPED_UNICODE));
$releaseRefusal = static fn(int $id, string $origin = 'Telefon'): string => caught(fn() => $service->release($id, $origin, 'max.muster'), SignUpRefused::class)?->getMessage() ?? '(no refusal)';
$stateBefore = $rowOf($noRelease);
check('O14 the service refuses before it writes: a hand-over that allows no release, a request confirmed before, one that is gone — and the window does not open',
    str_starts_with($releaseRefusal($noRelease), 'Eine Anmeldung für «Probe» lässt sich hier nicht freigeben') && $rowOf($noRelease) === $stateBefore && $releaseRefusal($ids['done']) === 'Diese Anmeldung ist schon bestätigt.' && $releaseRefusal(999999) === 'Diese Anmeldung gibt es nicht mehr.'
    && $call('release', ['id' => (string) $noRelease])[2] === 'error' && $call('release', ['id' => (string) $ids['done']])[2] === 'error');

// Resend.
[$capAsk]  = $call('resend', ['id' => (string) $ids['wait']]);
$capHtml   = $page('confirm', $capAsk->context);
$sentAt    = strtotime((string) $mailsOf('wartet@o.example')[0]['queued_at']);
[$capPost] = $call('resend', ['id' => (string) $ids['wait']], $tok($ids['wait']));
check('O15 «Mail erneut senden …» over the cap (board 4e): the window says since when and from when it is possible again, without an action row; a hand-made POST says the same and sends nothing',
    $capAsk->context['refusal'] === 'An «wartet@o.example» ging in den letzten 24 Stunden schon eine Bestätigungsmail. Wieder möglich ab ' . date('d.m.Y H:i', $sentAt + 86400) . '.' && !str_contains($capHtml, 'z77-form-actions') && str_contains($capHtml, 'be-modal__alert--error')
    && $capPost->context['refusal'] === $capAsk->context['refusal'] && count($mailsOf('wartet@o.example')) === 1, json_encode([$capAsk->context['refusal'], $capPost->context['refusal'] ?? null], JSON_UNESCAPED_UNICODE));
[$askSend]          = $call('resend', ['id' => (string) $ids['shop']]);
[$sent, $sentCmd]   = $call('resend', ['id' => (string) $ids['shop']], $tok($ids['shop']));
[, $sentCmd2]       = $call('resend', ['id' => (string) $ids['shop']], $tok($ids['shop']));
[$winSent]          = $call('detail', ['id' => (string) $ids['shop']]);
$shopCells          = $cells($page('listAction', $call('list', ['f_email' => 'shop@o.example'])[0]->context), 'shop@o.example');
check('O16 under the cap: the question, then the same link once more in the outbox, queued by the operator; the list counts «2× gesendet», the window\'s history names who sent it',
    $askSend->context['refusal'] === null && str_contains($plain($page('confirm', $askSend->context)), 'Die Bestätigungsmail an «shop@o.example» nochmals senden? Senden Abbrechen') && $sentCmd[0] === 'close-window:' && $sentCmd2 === $sentCmd
    && $sent->flashes === [['success', 'Bestätigungsmail an «shop@o.example» liegt im Postausgang.']] && array_column($outboxOf('shop@o.example'), 'created_by') === ['max.muster', 'max.muster'] && str_contains($shopCells, '2× gesendet')
    && array_column($winSent->context['history'], 'by') === ['Besucher', 'max.muster', 'max.muster'] && $winSent->context['history'][1]['what'] === 'Mail erneut gesendet', json_encode([$sent->flashes, $shopCells, $winSent->context['history']], JSON_UNESCAPED_UNICODE));

// The person herself had it sent again (decision 2, addendum 2026-12-19).
$historyOf = static fn(string $email): array => array_map(static fn(array $l): string => $l['what'] . ' / ' . $l['by'], $call('detail', ['id' => (string) $requestsOf($email)[0]['id']])[0]->context['history']);
foreach (['zweimal', 'spaete-mail'] as $who) {
    $service->request('newsletter', "{$who}@h.example", 'de', []);
    $age("{$who}@h.example", 2 * $day, 2 * $day, 5 * $day);
}
$db->executeStatement("DELETE FROM signup_mail WHERE email = 'spaete-mail@h.example'");
$db->executeStatement("DELETE FROM mail_outbox WHERE recipient_email = 'spaete-mail@h.example'");
foreach (['zweimal', 'spaete-mail'] as $who) { $service->request('newsletter', "{$who}@h.example", 'de', []); }
$histories = [$historyOf('zweimal@h.example'), $historyOf('spaete-mail@h.example')];
check('O16a the same sign-up sent again: the history names the visitor for the second mail, no operator and not the system; so for the first mail of a request that had none at its submit',
    $histories === [['Eingang über das Formular / Besucher', 'Mail in den Postausgang / System', 'Nochmals angemeldet, Mail erneut gesendet / Besucher'], ['Eingang über das Formular / Besucher', 'Nochmals angemeldet, Mail gesendet / Besucher']], json_encode($histories, JSON_UNESCAPED_UNICODE));

// Repeat and discard.
$errorsBefore = $em->getRepository(SignUpRequest::class)->countErrors(new DateTimeImmutable());
$dashOf       = static fn(): array => array_values(array_filter([...(new \Z77\Module\Newsletter\Dashboard\NewsletterDashboard(static fn(): array => []))->entries($user)], static fn(\Z77\Shared\Dashboard\DashboardEntry $e): bool => $e->label === 'Anmeldungen mit Fehler'));
$dash         = $dashOf();
check('O17 the dashboard counts EVERY «Fehler» (board answer 5) — the broken-off one too — and leads to the list with the filter «Fehler»; the route is the list\'s, so whoever may not open it does not see the row',
    count($dash) === 1 && $dash[0]->count === $errorsBefore && $errorsBefore >= 2 && $dash[0]->route === [...SignUpsLayout::ROUTE, 'list'] && $dash[0]->query === ['status' => 'error'] && $dash[0]->severity === \Z77\Shared\Dashboard\Severity::Todo
    && count($call('list', $dash[0]->query)[0]->context['rows']) === $errorsBefore, json_encode([$errorsBefore, $dash]));
[$askRepeat] = $call('repeat', ['id' => (string) $ids['failed']]);
[$failAgain, $failCmd, $failS] = $call('repeat', ['id' => (string) $ids['failed']], $tok($ids['failed']));
$twiceFailed = $rowOf($ids['failed']);
$second      = '';
HarnessProbeHandOver::$do = static function (HandOverRequest $request) use (&$second, $service): HandOverResult {
    $second = caught(fn() => $service->repeat($request->id), SignUpRefused::class)?->getMessage() ?? '(no refusal)';   // the other operator, this moment
    return HandOverResult::done('Vertrag 2026-118');
};
[$repeated, $repeatCmd] = $call('repeat', ['id' => (string) $ids['failed']], $tok($ids['failed'], ['_origin' => 'window:4']));
$repeatedRow = $rowOf($ids['failed']);
check('O18 «Nochmals versuchen …»: fails again → still «Fehler», the attempt counted, an error message that points at the request; then it works → erledigt, by the person and at the time of the click; a second operator of the same moment is refused, the hand-over runs once',
    str_contains($plain($page('confirm', $askRepeat->context)), 'Die Anmeldung «Probe» von «fehler@o.example» nochmals versuchen? Nochmals versuchen Abbrechen') && $twiceFailed['state'] === 'failed' && (int) $twiceFailed['attempts'] === 2 && $failAgain->flashes[0][0] === 'error' && $failS === 'success'
    && str_contains($failAgain->flashes[0][1], 'konnte nicht angelegt werden') && [$repeatedRow['state'], $repeatedRow['result_text'], (int) $repeatedRow['attempts'], $repeatedRow['confirmed_by'], $repeatedRow['error']] === ['handed_over', 'Vertrag 2026-118', 3, 'person', ''] && $repeatedRow['confirmed_at'] === $twiceFailed['confirmed_at']
    && str_starts_with($second, 'Diese Anmeldung wird gerade angelegt') && $repeatCmd === ['close-window:', 'refresh-window:4', 'refresh-region:' . SignUpListing::openDefinition([])->region()], json_encode([$failAgain->flashes, $twiceFailed, $repeatedRow, $second], JSON_UNESCAPED_UNICODE));
$brokenRepeat = [$service->repeat($ids['broken'])->getState(), $subscriber('abbruch@o.example')['consent_source'] ?? ''];
$noError      = [];
foreach (['running', 'done', 'wait'] as $which) {
    foreach (['repeat', 'discard'] as $step) {
        $noError[] = caught(fn() => $service->{$step}($ids[$which]), SignUpRefused::class)?->getMessage() ?? '(no refusal)';
    }
}
check('O19 one broken off more than 10 minutes ago is repeated like a failed one; a running, a finished and an unconfirmed one are neither repeated nor discarded, each with its sentence',
    $brokenRepeat === ['handed_over', 'signup:' . $ids['broken']] && $noError === [...array_fill(0, 2, 'Diese Anmeldung wird gerade angelegt — bitte in ein paar Minuten nochmals nachsehen.'), ...array_fill(0, 2, 'Diese Anmeldung ist schon erledigt.'), ...array_fill(0, 2, 'Diese Anmeldung ist noch nicht bestätigt.')]
    && $call('discard', ['id' => (string) $ids['wait']])[2] === 'error', json_encode([$brokenRepeat, $noError], JSON_UNESCAPED_UNICODE));
HarnessProbeHandOver::$release = true;
HarnessProbeHandOver::$do      = static fn(): HandOverResult => throw new \RuntimeException('Abo-Dienst antwortet nicht.');
$service->request('probe', 'wegdamit@o.example', 'de', ['gift' => 'x']);
$tossId = (int) $requestsOf('wegdamit@o.example')[0]['id'];
[$relFail] = $call('release', ['id' => (string) $tossId], $tok($tossId, ['release_origin' => 'Telefon']));
$relError  = $plain($page('detail', $call('detail', ['id' => (string) $tossId])[0]->context));
[$askToss] = $call('discard', ['id' => (string) $tossId]);
[$tossed, $tossCmd] = $call('discard', ['id' => (string) $tossId], $tok($tossId, ['_origin' => 'window:4']));
check('O20 a release whose sign-up failed stays recorded and says so; «Verwerfen …» warns, deletes the request with its mail rows and closes the window it was open in',
    $relFail->flashes[0][0] === 'error' && str_contains($relError, 'Die Anmeldung für «Probe» ist freigegeben, konnte aber nicht angelegt werden. Grund: Abo-Dienst antwortet nicht (Versuch 1).') && str_contains($relError, 'Freigegeben · Telefon')
    && str_contains($plain($page('confirm', $askToss->context)), 'Die Anmeldung von «wegdamit@o.example» verwerfen? Sie wird gelöscht; das lässt sich nicht rückgängig machen. Verwerfen Abbrechen')
    && $requestsOf('wegdamit@o.example') === [] && $mailsOf('wegdamit@o.example') === [] && $tossCmd === ['close-window:', 'close-window:4', 'refresh-region:' . SignUpListing::openDefinition([])->region()], json_encode([$relFail->flashes, $relError, $tossCmd], JSON_UNESCAPED_UNICODE));
[$noScriptDone] = $call('repeat', ['id' => (string) $ids['done']], null, false);
[$noScriptSent] = $call('release', ['id' => (string) $ids['shop']], $tok($ids['shop'], ['release_origin' => 'Telefon']), false);
check('O21 without the script each step is a page that leads back to the list with its message',
    $noScriptDone->redirectedTo === SignUpsLayout::BASE . '/list' && $noScriptDone->flashes[0][0] === 'error' && $noScriptSent->redirectedTo === SignUpsLayout::BASE . '/list' && $noScriptSent->flashes[0] === ['success', 'Anmeldung von «shop@o.example» freigegeben.', 'redirect']);
$helps = array_map(static fn(string $h): string => $page($h, []), ['list.help', 'detail.help', 'release.help']);
check('O22 the help: where an «unzustellbar» request is seen (owner Q5), who may do what and that the config decides it, that a resend counts, what a second sign-up brings and when, how long a request stays; the field «Herkunft» has its section; no «Übergabe»',
    str_contains($helps[0], 'unzustellbar') && str_contains($helps[0], 'du siehst es nur hier') && str_contains($helps[0], 'Wer darf was?') && str_contains($helps[0], 'Konfiguration des Projekts') && str_contains($helps[0], 'zählt zur Obergrenze') && str_contains($helps[0], '30 Tage') && str_contains($helps[0], '12 Monate') && str_contains($helps[0], 'von selbst bei jeder neuen Anmeldung')
    && str_contains($helps[0], 'Wenn sich jemand nochmals anmeldet') && str_contains($helps[0], 'nicht, solange ihr Link gültig ist') && str_contains($helps[1], 'gilt der Link ab dann neu') && str_contains($helps[2], 'frühestens 24 Stunden nach der letzten Bestätigungsmail')
    && str_contains($helps[2], 'data-help-field="release_origin"') && !str_contains(implode('', $helps), 'Übergabe') && !str_contains(implode('', $helps), 'ß'));

// ── P. the confirmation page on the real stack ───────────────────────────

echo "P. The pages /bestaetigung/<token> and /bestaetigung/bestaetigen/<token> on the REAL stack (PHP's server, the same database)\n";
$web = $base . '/site';
realFlowSite($web, $root, []);
mkdir($web . '/config/client', 0777, true);
copy($base . '/config/client/database.inc.php', $web . '/config/client/database.inc.php');
$webFile = static function (string $rel, string $content) use ($web): void {
    @mkdir(dirname($web . '/' . $rel), 0777, true);
    file_put_contents($web . '/' . $rel, $content);
};
file_put_contents($web . '/config/fileFinder.inc.php', str_replace(
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),",
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),\n        'Z77\\\\Module\\\\Newsletter\\\\' => \$entry('module-newsletter'),\n"
    . "        'Z77\\\\Module\\\\Shop\\\\' => ['sourcePaths' => [" . var_export($web . '/project/shop', true) . "]],",
    (string) file_get_contents($web . '/config/fileFinder.inc.php')
));
file_put_contents($web . '/config/moduleManager.inc.php', (string) preg_replace("/('backend' =>\s*array \(\s*\),)/", "$1\n    'newsletter' => array (),\n    'shop' => array (),", (string) file_get_contents($web . '/config/moduleManager.inc.php')));
$webFile('project/shop/src/App/Config/shopConfig.inc.php', "<?php return ['viewArea' => false];");
$webFile('project/shop/src/App/Config/signUpHandOversConfig.inc.php', "<?php return ['geschenkabo' => \\SiteGiftHandOver::class];");
// The project's hand-over: what it does is in the payload's `tun`; each run leaves a line.
$webFile('harness-site.php', <<<'PHP'
<?php
spl_autoload_register(static function (string $class) : void {
    $prefix = 'Z77\\Module\\Newsletter\\';
    if (str_starts_with($class, $prefix) && is_file($file = HARNESS_NEWSLETTER . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php')) { require $file; }
});
final class SiteGiftHandOver extends \Z77\Module\Newsletter\SignUp\AbstractSignUpHandOver
{
    public function title(): string { return 'Geschenkabo'; }
    public function linkHours(): int { return 24; }
    public function summary(array $payload): array
    {
        if (($payload['tun'] ?? '') === 'zeilen-wurf') { throw new \RuntimeException('keine Zeilen'); }
        return isset($payload['gift']) ? [$payload['gift'], 'für ' . ($payload['fuer'] ?? '?')] : [];
    }
    public function handOver(\Z77\Module\Newsletter\SignUp\SignUpRequest $request, \Z77\Module\Newsletter\Marketing\MarketingRecords $records): \Z77\Module\Newsletter\SignUp\HandOverResult
    {
        file_put_contents(ABS_BASE_PATH . '/var/handover.log', $request->id . '|' . session_status() . '|' . count($_COOKIE) . "\n", FILE_APPEND);
        return match ($request->payload['tun'] ?? '') {
            'wurf'     => throw new \RuntimeException('Der Debitor fehlt'),
            'ablehnen' => \Z77\Module\Newsletter\SignUp\HandOverResult::refused('Das Abo «Käse <b>des</b> Monats» wird nicht mehr angeboten.'),
            'langsam'  => (static function () use ($request): \Z77\Module\Newsletter\SignUp\HandOverResult { usleep(1200000); return \Z77\Module\Newsletter\SignUp\HandOverResult::done('Abo ' . $request->id); })(),
            default    => \Z77\Module\Newsletter\SignUp\HandOverResult::done('Abo ' . $request->id),
        };
    }
}
PHP);
$webStub = (string) file_get_contents($web . '/vendor/autoload.php');
file_put_contents($web . '/vendor/autoload.php', "<?php\ndefine('HARNESS_NEWSLETTER', " . var_export($package . '/src/', true) . ");\n\$loader = " . substr(preg_replace('/^<\?php\s*/', '', $webStub), strlen('return ')) . "require_once " . var_export($web . '/harness-site.php', true) . ";\nreturn \$loader;\n");

// Two servers over one installation: PHP's built-in one answers one request at a time.
$ports = [realFlowServer($web, $base . '/sessions', $base . '/server.log'), realFlowServer($web, $base . '/sessions', $base . '/server2.log')];
register_shutdown_function(static function () use ($rm, $base): void {   // after the servers' own shutdown: their files are closed now
    for ($i = 0; $i < 20 && is_dir($base); $i++) {
        usleep(100000);
        $rm($base);
    }
});
$sessions = static fn(): int => count(glob($web . '/var/lib/sessions/sess_*') ?: []) + count(glob($base . '/sessions/sess_*') ?: []);
$visit    = static fn(string $path, ?array $post = null): array => (new RealFlowBrowser($ports[0]))->go($path, $post);   // a fresh client: no cookie
$runsOf   = static fn(int $id): int => count(array_filter(explode("\n", (string) @file_get_contents($web . '/var/handover.log')), static fn(string $l): bool => str_starts_with($l, $id . '|')));
$pageUrl  = static fn(string $token): string => '/bestaetigung/' . $token;
$postUrl  = static fn(string $token): string => '/bestaetigung/bestaetigen/' . $token;
/** Every row a confirmation could touch — «nothing was written» is the comparison of two of these. */
$world    = static fn(): string => json_encode([$db->fetchAllAssociative("SELECT * FROM signup_request WHERE email NOT LIKE 'bulk%' ORDER BY id"), $records(), $db->fetchOne('SELECT COUNT(*) FROM signup_mail')]);
$plainOf  = static fn(array $r): string => trim((string) preg_replace('/\s+/', ' ', strip_tags((string) preg_replace('~^.*<main>|</main>.*$~s', '', $r[2]))));
$noScript = static fn(array $r): bool => preg_match('~<script(?![^>]*type="application/json")~', $r[2]) !== 1;

$routes = DI::getModuleManager()->getModuleConfig('newsletter')?->get('reservedRoutes') ?? [];
$roles  = DI::getModuleManager()->getModuleConfig('newsletter')?->get('controllers') ?? [];
check('P1 the pair is routed where the mail points: SignUpRequests::PAGE / POST are the two reserved routes (confirmation / page, confirm), guest; nothing else of the sign-up is reserved',
    SignUpRequests::PAGE === '/bestaetigung/{token}' && SignUpRequests::POST === '/bestaetigung/bestaetigen/{token}'
    && ($routes['/bestaetigung'] ?? []) === ['module' => 'newsletter', 'group' => 'main', 'controller' => 'confirmation', 'action' => 'page']
    && ($routes['/bestaetigung/bestaetigen'] ?? []) === ['module' => 'newsletter', 'group' => 'main', 'controller' => 'confirmation', 'action' => 'confirm']
    && array_filter(array_keys($routes), static fn(string $r): bool => str_starts_with($r, '/newsletter')) === []
    && AuthService::requiredRole(AuthRole::EDITOR, $roles, 'main', 'ConfirmationController', 'pageAction') === AuthRole::GUEST
    && AuthService::requiredRole(AuthRole::EDITOR, $roles, 'main', 'ConfirmationController', 'confirmAction') === AuthRole::GUEST);

[$id, $token] = $mkRequest('newsletter', 'nora.wyss@p.example', ['email' => 'nora.wyss@p.example'], 'fr');
[$giftId, $giftToken] = $mkRequest('geschenkabo', 'beat@p.example', ['gift' => 'Käse & <b>Wein</b>, 6 Monate', 'fuer' => 'Lea Baumann, Seestrasse 4']);
$before = $world();
$atRest = $sessions();
$head   = @file_get_contents("http://127.0.0.1:{$ports[0]}" . $pageUrl($token), false, stream_context_create(['http' => ['method' => 'HEAD', 'ignore_errors' => true]]));
$headed = $http_response_header[0] ?? '';
$gets   = [$visit($pageUrl($token)), $visit($pageUrl($token)), $visit($pageUrl($token) . '?erledigt=1'), $visit($postUrl($token)), $visit($pageUrl($giftToken))];
check('P2 a GET changes NOTHING (a mail scanner follows the link, twice, with the flag, also the POST\'s address, also HEAD): 200 the page, 303 from the POST\'s address to it; no cookie, no session file; no-store, no-referrer, the page noindex; no script',
    array_column($gets, 0) === [200, 200, 200, 303, 200] && ($gets[3][1]['location'] ?? '') === $pageUrl($token) && $head === '' && str_contains($headed, '200') && $world() === $before && $sessions() === $atRest
    && array_filter($gets, static fn(array $r): bool => isset($r[1]['set-cookie']) || ($r[1]['referrer-policy'] ?? '') !== 'no-referrer' || ($r[1]['cache-control'] ?? '') !== 'no-store') === []
    && ($gets[0][1]['x-robots-tag'] ?? '') === 'noindex, nofollow' && str_contains($gets[0][2], '<meta name="referrer" content="no-referrer">') && $noScript($gets[0]) && $runsOf($giftId) === 0,
    json_encode([array_column($gets, 0), $headed, $gets[3][1]]));
check('P3 the page before the click (board 1): the title, the MASKED address — never the whole one —, one button posting to /bestaetigung/bestaetigen/<token>; the default hand-over has no summary lines; the flag says nothing that is not stored',
    $plainOf($gets[0]) === 'Anmeldung bestätigen Bitte bestätigen Sie die Anmeldung «Newsletter» für n…@p.example. Anmeldung bestätigen' && str_contains($gets[0][2], '<title>Anmeldung bestätigen</title>')
    && str_contains($gets[0][2], '<strong class="nl-address">n…@p.example</strong>') && !str_contains($gets[0][2], 'nora.wyss') && substr_count($gets[0][2], '<button') === 1
    && str_contains($gets[0][2], 'action="' . $postUrl($token) . '"') && $plainOf($gets[2]) === $plainOf($gets[0]), $plainOf($gets[0]));
check('P4 a project\'s hand-over (board 2): its title and its summary lines under the sentence, one per line, escaped',
    str_contains($gets[4][2], '«Geschenkabo»') && str_contains($gets[4][2], '<p>Käse &amp; &lt;b&gt;Wein&lt;/b&gt;, 6 Monate<br>für Lea Baumann, Seestrasse 4</p>') && !str_contains($gets[4][2], '<b>Wein'), $plainOf($gets[4]));

$browser = new RealFlowBrowser($ports[0]);
$browser->cookies = ['PHPSESSID' => 'aus-dem-browser'];
$click   = $browser->go($postUrl($giftToken), []);
$post    = $visit($postUrl($token), []);
$row     = $rowOf($id);
$record  = $subscriber('nora.wyss@p.example');
$after   = [$visit($pageUrl($token) . '?erledigt=1'), $visit($pageUrl($token))];
check('P5 the click: 303 to the page with the flag, no cookie and no session file, also for a browser that sends one (the hand-over sees neither); the request handed over once, the marketing record `active` with origin signup:<id>',
    $post[0] === 303 && ($post[1]['location'] ?? '') === $pageUrl($token) . '?erledigt=1' && !isset($post[1]['set-cookie']) && ($post[1]['referrer-policy'] ?? '') === 'no-referrer' && ($post[1]['cache-control'] ?? '') === 'no-store'
    && $row['state'] === 'handed_over' && $row['result'] === 'done' && $record['state'] === 'active' && $record['consent_source'] === "signup:{$id}" && $record['language'] === 'fr'
    && $click[0] === 303 && !isset($click[1]['set-cookie']) && $runsOf($giftId) === 1 && str_contains((string) file_get_contents($web . '/var/handover.log'), $giftId . '|' . PHP_SESSION_NONE . '|0')
    && $sessions() === $atRest, json_encode([$post[0], $post[1], $row, $click[0], @file_get_contents($web . '/var/handover.log')]));
$today = date('d.m.Y', strtotime($row['confirmed_at']));
check('P6 right after it «Danke …» with title and masked address (board 3); the same link later «wurde am … bestätigt. Der Link ändert nichts mehr.» (board 4); no button on either',
    $plainOf($after[0]) === 'Anmeldung bestätigt Danke. Die Anmeldung «Newsletter» für n…@p.example ist bestätigt.'
    && $plainOf($after[1]) === "Anmeldung bestätigt Diese Anmeldung wurde am {$today} bestätigt. Der Link ändert nichts mehr."
    && !str_contains($after[0][2] . $after[1][2], '<form') && array_column($after, 0) === [200, 200], $plainOf($after[0]) . ' / ' . $plainOf($after[1]));

// The person says no later; the old link must not bring the yes back.
MarketingRecords::create()->refuse('nora.wyss@p.example', 'backend');
$before = $world();
$late   = [$visit($postUrl($token), []), $visit($pageUrl($token))];
check('P7 confirmed, then a «no» on the record, then the link again (owner Q12): the POST 303 to the page without the flag, «wurde am … bestätigt», nothing written — the «no» stands',
    $late[0][0] === 303 && ($late[0][1]['location'] ?? '') === $pageUrl($token) && str_contains($plainOf($late[1]), "wurde am {$today} bestätigt") && $world() === $before && $subscriber('nora.wyss@p.example')['state'] === 'unsubscribed');

// Two POSTs at once, on two servers.
$twice = static function (string $path) use ($ports): array {
    $multi = curl_multi_init();
    $calls = [];
    foreach ($ports as $port) {
        $c = curl_init("http://127.0.0.1:{$port}{$path}");
        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 30]);
        curl_multi_add_handle($multi, $c);
        $calls[] = $c;
    }
    do { curl_multi_exec($multi, $running); curl_multi_select($multi, 0.1); } while ($running > 0);

    return array_map(static fn($c): array => [curl_getinfo($c, CURLINFO_HTTP_CODE), preg_match('/^location:\s*(\S+)/mi', (string) curl_multi_getcontent($c), $m) ? $m[1] : '', curl_getinfo($c, CURLINFO_TOTAL_TIME)], $calls);
};
[$slowId, $slowToken] = $mkRequest('geschenkabo', 'doppelt@p.example', ['tun' => 'langsam']);
$both      = $twice($postUrl($slowToken));
$locations = array_column($both, 1);
sort($locations);
check('P8 two POSTs of one link at once (a double click): ONE hand-over; both 303, one with the flag; the other one waited for the running hand-over (over a second), so its page shows the result and not a half state',
    array_column($both, 0) === [303, 303] && $locations === [$pageUrl($slowToken), $pageUrl($slowToken) . '?erledigt=1'] && $runsOf($slowId) === 1 && (int) $rowOf($slowId)['attempts'] === 1
    && $rowOf($slowId)['state'] === 'handed_over' && min(array_column($both, 2)) > 0.9, json_encode([$both, $runsOf($slowId), $rowOf($slowId)['state']]));

// The other ends.
[$failId, $failToken] = $mkRequest('geschenkabo', 'fehler@p.example', ['tun' => 'wurf', 'gift' => 'Tee']);
$failPost = $visit($postUrl($failToken), []);
$failPage = [$visit($pageUrl($failToken) . '?erledigt=1'), $visit($pageUrl($failToken))];
check('P9 a hand-over that throws (board 5): still 303, then the page «Bestätigt — wir melden uns» — HTML, not JSON, no exception text, no button; the request `failed` with the error for the operator',
    $failPost[0] === 303 && ($failPost[1]['location'] ?? '') === $pageUrl($failToken) . '?erledigt=1' && str_starts_with($failPage[0][1]['content-type'] ?? '', 'text/html') && $failPage[0][0] === 200
    && $plainOf($failPage[0]) === 'Bestätigt — wir melden uns Ihre Bestätigung ist gespeichert. Den Rest erledigen wir und melden uns bei Ihnen.' && $plainOf($failPage[1]) === $plainOf($failPage[0])
    && !str_contains($failPage[0][2], 'Debitor') && !str_contains($failPage[0][2], '<form') && $rowOf($failId)['state'] === 'failed' && $rowOf($failId)['error'] === 'Der Debitor fehlt', json_encode([$failPost[0], $plainOf($failPage[0]), $rowOf($failId)], JSON_UNESCAPED_UNICODE));
[$noId, $noToken] = $mkRequest('geschenkabo', 'ablehnen@p.example', ['tun' => 'ablehnen']);
$noPost = $visit($postUrl($noToken), []);
$noPage = $visit($pageUrl($noToken) . '?erledigt=1');
check('P10 a hand-over that refuses (board 7): «Anmeldung nicht möglich» with its own reason, escaped',
    $noPost[0] === 303 && str_contains($noPage[2], '<h1>Anmeldung nicht möglich</h1>') && str_contains($noPage[2], '<p>Das Abo «Käse &lt;b&gt;des&lt;/b&gt; Monats» wird nicht mehr angeboten.</p>') && $rowOf($noId)['result'] === 'refused', $plainOf($noPage));
[$deadId, $deadToken] = $mkRequest('newsletter', 'leo@p.example');
$listUndeliverable('leo@p.example');
$deadPost = $visit($postUrl($deadToken), []);
$deadPage = $visit($pageUrl($deadToken) . '?erledigt=1');
check('P11 the address became undeliverable meanwhile (board 6): the page\'s own sentence with the masked address, no marketing record',
    $deadPost[0] === 303 && $plainOf($deadPage) === 'Anmeldung nicht möglich An l…@p.example können wir zurzeit keine E-Mails senden. Die Anmeldung lässt sich darum nicht bestätigen.' && $subscriber('leo@p.example') === [] && $rowOf($deadId)['result'] === 'refused', $plainOf($deadPage));

// The operator released it, then the person opens her own link (stage 5).
[$relNoId, $relNoToken] = $mkRequest('newsletter', 'nein@p.example');
$listNo('nein@p.example');
$relNo = $mkService()->release($relNoId, 'Telefon vom 18.12.', 'max.muster');
[$relFailId, $relFailToken] = $mkRequest('newsletter', 'freigabe@p.example');
$db->executeStatement("UPDATE signup_request SET state = 'failed', error = 'Datenbank nicht erreichbar', confirmed_at = created_at, confirmed_by = 'operator', release_origin = 'Telefon vom 18.12.', actor = 'max.muster', attempts = 1 WHERE id = ?", [$relFailId]);
[$relOkId, $relOkToken] = $mkRequest('newsletter', 'erlaubt@p.example');
$mkService()->release($relOkId, 'Telefon vom 18.12.', 'max.muster');
$relPages = [$visit($pageUrl($relNoToken)), $visit($pageUrl($relFailToken)), $visit($pageUrl($relOkToken))];
$relPost  = $visit($postUrl($relNoToken), []);
check('P11a after an operator\'s release the link tells the person neither the operator\'s sentence nor a confirmation she did not give: refused → «Anmeldung nicht möglich», please sign up again; failed → «Wir melden uns»; done → «wurde am … bestätigt»; a click on it changes nothing',
    $relNo->getResultText() !== '' && $plainOf($relPages[0]) === 'Anmeldung nicht möglich Diese Anmeldung konnten wir nicht abschliessen. Bitte melden Sie sich nochmals an.'
    && $plainOf($relPages[1]) === 'Wir melden uns Ihre Anmeldung «Newsletter» ist bei uns in Bearbeitung. Wir melden uns bei Ihnen.' && str_contains($plainOf($relPages[2]), 'bestätigt. Der Link ändert nichts mehr.')
    && array_filter($relPages, static fn(array $r): bool => preg_match('/nein gesagt|Telefon|max\.muster|Datenbank|<form/', $r[2]) === 1) === [] && $relPost[0] === 303 && $rowOf($relNoId)['result'] === 'refused', json_encode(array_map($plainOf, $relPages), JSON_UNESCAPED_UNICODE));

// The «no» came after the click, the operator repeated (C14): what the person reads on her own link.
[$laterId, $laterToken] = $clickedRequest('anders@p.example');
MarketingRecords::create()->refuse('anders@p.example', 'newsletter:9', $ago('+1 day'));
$mkService()->repeat($laterId);
$laterPage = $visit($pageUrl($laterToken));
check('P11b refused because of a later «no»: the page says that the «no» counts and how to change it — not the operator\'s sentence',
    $laterPage[0] === 200 && $plainOf($laterPage) === 'Anmeldung nicht möglich Nach dieser Anmeldung wurde für a…@p.example ein Nein zu Werbung per E-Mail erfasst. Dieses Nein gilt. Möchten Sie «Newsletter» doch, melden Sie sich bitte nochmals an.'
    && !str_contains($laterPage[2], 'das ändert nur') && !str_contains($laterPage[2], '<form'), $plainOf($laterPage));

[$oldId, $oldToken]     = $mkRequest('newsletter', 'vorbei@p.example', [], 'de', '-1 minute');
[$old2Id, $old2Token]   = $mkRequest('geschenkabo', 'vorbei2@p.example', ['gift' => 'Geheimer Käse', 'fuer' => 'Lea']);
$db->executeStatement('UPDATE signup_request SET created_at = DATE_SUB(NOW(), INTERVAL 25 HOUR), expires_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE id = ?', [$old2Id]);
$before  = $world();
$expired = [$visit($pageUrl($oldToken)), $visit($postUrl($oldToken), []), $visit($pageUrl($old2Token)), $visit($postUrl($old2Token), [])];
check('P12 an EXPIRED link (board 8): 200 the page, 409 for the POST, nothing written; neither the address nor the title nor the payload, no button; it names how long THIS link was valid (7 Tage, 1 Tag)',
    array_column($expired, 0) === [200, 409, 200, 409] && $plainOf($expired[0]) === 'Link abgelaufen Dieser Link war 7 Tage gültig. Bitte melden Sie sich nochmals an.' && $plainOf($expired[1]) === $plainOf($expired[0])
    && $plainOf($expired[3]) === 'Link abgelaufen Dieser Link war 1 Tag gültig. Bitte melden Sie sich nochmals an.'
    && array_filter($expired, static fn(array $r): bool => preg_match('/p\.example|Newsletter»|Geschenkabo|Käse|<form/', $r[2]) === 1 || !str_starts_with($r[1]['content-type'] ?? '', 'text/html') || isset($r[1]['set-cookie'])) === []
    && $world() === $before && $runsOf($old2Id) === 0, json_encode([array_column($expired, 0), $plainOf($expired[0]), $plainOf($expired[3])], JSON_UNESCAPED_UNICODE));

[$renewedId, $renewedToken] = $mkRequest('newsletter', 'erneuert@p.example');   // submitted 200 hours ago, sent again 31 hours later
$db->executeStatement('UPDATE signup_request SET created_at = ?, expires_at = ? WHERE id = ?', [$clock(-200 * 3600), $clock(-3600), $renewedId]);
$renewedPage = $visit($pageUrl($renewedToken));
check('P12a a link renewed by the same sign-up sent again, then expired: the page names the validity the mail had, not the hours since the first submit',
    $plainOf($renewedPage) === 'Link abgelaufen Dieser Link war 7 Tage gültig. Bitte melden Sie sich nochmals an.', $plainOf($renewedPage));

[$goneId, $goneToken] = $mkRequest('newsletter', 'weg@p.example');
$goneSecret = $rowOf($goneId)['secret'];
$flipped    = substr($goneToken, 0, -2) . ($goneToken[strlen($goneToken) - 2] === 'A' ? 'B' : 'A') . substr($goneToken, -1);
$before     = $world();
$wrong      = [$flipped, (new RequestTokens($goneSecret))->token(999999), (new RecipientTokens($goneSecret))->token($goneId, RecipientTokens::PURPOSE_ADVERTISING), $goneToken . '/mehr', substr($goneToken, 0, 10)];
$strange    = array_map(static fn(string $t): array => $visit($pageUrl($t)), $wrong);
$wrongPosts = array_map(static fn(string $t): array => $visit($postUrl($t), []), array_slice($wrong, 0, 3));
$structural = [$visit($postUrl($goneToken . '/mehr'), []), $visit($pageUrl($goneToken), []), $visit($postUrl(substr($goneToken, 0, 10)), [])];
$untouched  = $world() === $before;
$db->executeStatement('DELETE FROM signup_request WHERE id = ?', [$goneId]);
$deleted    = [$visit($pageUrl($goneToken)), $visit($postUrl($goneToken), [])];
$all404     = [...$strange, ...$wrongPosts, ...$deleted];
check('P13 a WRONG link tells nothing, not even what is wrong (board 9): a changed character, an unknown id, a recipient token, a second segment, a cut one, a deleted request — GET and POST 404 with the same page «Link ungültig»; a POST on the page 405, a POST with a second or a cut segment 404 from the guard; nothing written',
    array_unique(array_column($all404, 0)) === [404] && array_unique(array_map($plainOf, $all404)) === ['Link ungültig Dieser Link ist ungültig. Bitte prüfen Sie, ob er vollständig aus der E-Mail übernommen wurde.']
    && !str_contains($all404[0][2], '<form') && array_column($structural, 0) === [404, 405, 404] && $untouched, json_encode([array_column($all404, 0), array_column($structural, 0), $untouched]));

// A project's own sentences, and a summary that fails.
$webFile('project/shop/src/App/Config/signUpTextsConfig.inc.php', "<?php return ['pageHeading' => 'Bitte <i>bestätigen</i>', 'pageText' => '«{titel}» für {adresse}, {adresse}?'];");
[$ownId, $ownToken] = $mkRequest('geschenkabo', 'eigen@p.example', ['tun' => 'zeilen-wurf', 'gift' => 'x']);
$own = $visit($pageUrl($ownToken));
@unlink($web . '/project/shop/src/App/Config/signUpTextsConfig.inc.php');
$ownClick = $visit($postUrl($ownToken), []);
check('P14 a project\'s texts on the page, HTML in them escaped, the browser tab with them, {adresse} the masked address in its <strong>; what it does not word stays the default; summary() that throws costs its lines, not the page and not the click',
    $own[0] === 200 && str_contains($own[2], '<title>Bitte &lt;i&gt;bestätigen&lt;/i&gt;</title>') && str_contains($own[2], '<p>«Geschenkabo» für <strong class="nl-address">e…@p.example</strong>, <strong class="nl-address">e…@p.example</strong>?</p>')
    && str_contains($own[2], '>Anmeldung bestätigen</button>') && $ownClick[0] === 303 && $rowOf($ownId)['state'] === 'handed_over', $plainOf($own));
$serverLog = (string) @file_get_contents($web . '/logs/php-error.log') . (string) @file_get_contents($base . '/server.log') . (string) @file_get_contents($base . '/server2.log');
check('P15 no PHP fatal / warning in the servers\' logs', !preg_match('/PHP (Fatal|Warning)/', $serverLog), (string) (preg_match('/.*PHP (Fatal|Warning).*/', $serverLog, $m) ? $m[0] : ''));

// ── F. the default form (stage 6) ────────────────────────────────────────

echo "F. The default form on the real stack (Main\\SignUpController in the website's layout)\n";
$copyTree = static function (string $from, string $to): void {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS)) as $file) {
        $target = $to . str_replace('\\', '/', substr($file->getPathname(), strlen($from)));
        @mkdir(dirname($target), 0777, true);
        copy($file->getPathname(), $target);
    }
};
/**
 * An installation with the website and this module on the harness's schema; returns the port of its server.
 *
 * @param list<array<string, mixed>> $entries navigation entries a project added
 * @param array<string, int>         $aliases path => navigation id
 * @param bool                       $website false: module-frontend not installed
 * @param bool                       $privacy false: the website's privacy entry is switched off
 */
$formSite = static function (string $name, array $entries, array $aliases, bool $website = true, bool $privacy = true) use ($base, $root, $write, $copyTree, $credentials, $dbName): int {
    $rel  = 'form-' . $name;
    $site = $base . '/' . $rel;
    @mkdir($site, 0777, true);
    realFlowSite($site, $root, [['id' => 1, 'username' => 'max', 'email' => 'max.muster@example.ch', 'password_hash' => password_hash('Passwort-Sehr-Lang-1', PASSWORD_BCRYPT, ['cost' => 4]), 'roles' => ['superUser'], 'sort_key' => 0]]);
    $write($rel . '/config/client/database.inc.php', '<?php return ' . var_export(['host' => $credentials['host'], 'port' => null, 'name' => $dbName, 'user' => $credentials['user'], 'password' => $credentials['password']], true) . ';');
    $write($rel . '/config/i18n.inc.php', "<?php return ['defaultLanguage' => 'de', 'languages' => ['de', 'fr', 'en']];");
    // The server's door is no production: every mail goes to the redirect, so a submit queues one.
    $write($rel . '/config/mail.inc.php', "<?php return ['enabled' => true, 'transport' => 'file', 'outbox' => " . var_export($site . '/data/framework/mail/outbox', true) . ", 'fromAddress' => 'no-reply@example.ch', 'fromName' => 'Beispiel', 'redirectAllTo' => 'umleitung@f.example.ch'];");
    $finder = str_replace("\r\n", "\n", (string) file_get_contents($site . '/config/fileFinder.inc.php'));
    $line   = "        'Z77\\\\Module\\\\Frontend\\\\' => \$entry('module-frontend'),\n";
    $write($rel . '/config/fileFinder.inc.php', str_replace($line, ($website ? $line : '')
        . "        'Z77\\\\Module\\\\Mailing\\\\' => \$entry('module-mailing'),\n        'Z77\\\\Module\\\\Newsletter\\\\' => \$entry('module-newsletter'),\n", $finder));
    $modules = require $site . '/config/moduleManager.inc.php';
    $modules['modules'] += ['mailing' => [], 'newsletter' => []];
    if (!$website) {
        unset($modules['modules']['frontend']);   // `defaultModule` stays `frontend`, as the installer writes it
    }
    $write($rel . '/config/moduleManager.inc.php', '<?php return ' . var_export($modules, true) . ';');
    $write($rel . '/vendor/autoload.php', (string) str_replace('return require ', '$loader = require ', (string) file_get_contents($site . '/vendor/autoload.php'))
        . '$loader->addPsr4(' . var_export('Z77\\Module\\Newsletter\\', true) . ', ' . var_export($root . '/packages/module-newsletter/src', true) . ");\nreturn \$loader;\n");
    foreach (glob($root . '/packages/kernel/core/data/content/*.default.json') ?: [] as $seed) {
        $write($rel . '/data/content/' . str_replace('.default.json', '.json', basename($seed)), (string) file_get_contents($seed));
    }
    $copyTree($root . '/packages/module-frontend/res/assets', $site . '/public/assets/frontend');

    $navFile   = $rel . '/data/framework/routing/navigation.json';
    $aliasFile = $rel . '/data/framework/routing/navigation_aliases.json';
    $nav       = json_decode((string) file_get_contents($base . '/' . $navFile), true);
    $aliasRows = json_decode((string) file_get_contents($base . '/' . $aliasFile), true);
    foreach ($nav as &$row) {
        if ($row['action'] === 'privacy') { $row['active'] = $privacy; }
    }
    unset($row);
    foreach ($entries as $entry) {
        $nav[] = $entry + ['key' => null, 'module' => 'newsletter', 'group' => 'main', 'controller' => 'sign-up', 'ref' => null, 'active' => true, 'param' => '', 'sort_key' => 90, 'parent_id' => null];
    }
    $id = 900;
    foreach ($aliases as $path => $navigationId) {
        $aliasRows[] = ['id' => $id++, 'navigation_id' => $navigationId, 'path' => $path, 'is_canonical' => $navigationId >= 900, 'active' => true];
    }
    $write($navFile, (string) json_encode($nav, JSON_PRETTY_PRINT));
    $write($aliasFile, (string) json_encode($aliasRows, JSON_PRETTY_PRINT));

    return realFlowServer($site, $base . '/sessions-' . $name, $base . '/server-' . $name . '.log');
};
$formEntry   = ['id' => 900, 'name' => 'Newsletter', 'action' => 'subscribe', 'slot' => 'frontend-main'];
$thanksEntry = ['id' => 901, 'name' => 'Danke', 'action' => 'thanks', 'slot' => 'frontend-route'];
// A: the project's paths /anmeldung and /anmeldung-danke; `/newsletter` is a page of the website (id 5, «Services»).
$portA = $formSite('a', [$formEntry, $thanksEntry], ['/anmeldung' => 900, '/anmeldung-danke' => 901, '/newsletter' => 5]);
// B: the form at /newsletter, no entry for the thank-you page, no privacy page. C: no website.
$portB = $formSite('b', [$formEntry], ['/newsletter' => 900], privacy: false);
$portC = $formSite('c', [$formEntry], ['/anmeldung' => 900], website: false);
// The servers stop in shutdown functions registered after the clean-up: remove their files again then.
register_shutdown_function(static function () use ($rm, $base): void {
    for ($i = 0; $i < 20 && is_dir($base); $i++) {
        usleep(100000);
        $rm($base);
    }
});

$tokenIn = static fn(string $html): string => preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m) ? $m[1] : '';
/** A browser that has opened the form: [browser, csrf token, page]. */
$opened = static function (int $port, string $path) use ($tokenIn): array {
    $browser = new RealFlowBrowser($port);
    $page    = $browser->go($path);

    return [$browser, $tokenIn($page[2]), $page];
};
$submit = static fn(array $open, string $path, string $email, array $more = []): array
    => $open[0]->go($path, $more + ['csrf_token' => $open[1], 'email' => $email, 'website' => '', 'fax' => '']);
$count  = static fn(): int => (int) $db->fetchOne('SELECT COUNT(*) FROM signup_request');

$open  = $opened($portA, '/anmeldung');
$html  = $open[2][2];
$plain = static fn(string $html): string => (string) preg_replace('/\s+/', ' ', $html);
check('F1 the navigation entry\'s alias shows the form in the website\'s layout: header with the menu word «Newsletter» (nav.subscribe) active, footer, stylesheets, `public-form.js`; heading, lead and «Senden»; one field, the honeypots, the blur contract with the check URL of the routing target',
    $open[2][0] === 200 && str_contains($html, '<html lang="de" class="fe">') && str_contains($html, '<footer class="fe-footer"')
    && preg_match('~<a href="/anmeldung"\s+class="fe-topbar__link fe-topbar__link--active">\s*Newsletter\s*</a>~', $html) === 1
    && preg_match('~/assets/frontend/css/base[^"]*\.css"~', $html) === 1 && preg_match('~<script src="/assets/frontend/js/public-form[^"]*\.js"~', $html) === 1
    && str_contains($html, '<h1 class="fe-section__title">' . SignUpTexts::DEFAULTS['formHeading'] . '</h1>') && str_contains($html, '<p class="fe-section__lead">' . SignUpTexts::DEFAULTS['formLead'] . '</p>')
    && str_contains($html, 'data-public-form data-check-url="/newsletter/main/sign-up/check"') && substr_count($html, 'data-validate') === 1
    && preg_match('~<input id="pf-email" type="email" name="email" value=""\s+data-validate required maxlength="254" autocomplete="email"~', $html) === 1
    && str_contains($html, 'name="website"') && str_contains($html, '>Senden</button>'), $open[2][0] . ' ' . substr($html, 0, 300));
$formB = $opened($portB, '/newsletter');
$line  = '<p class="fe-form__note">Mehr dazu in der <a href="/privacy" style="text-decoration: underline;">Datenschutzerklärung</a>.</p> </form>';
check('F2 under the button one line links the website\'s privacy page; without an active privacy entry there is no line, the form is whole',
    str_contains($plain($html), 'Senden</button> ' . $line) && $formB[2][0] === 200 && !str_contains($formB[2][2], 'Datenschutzerklärung')
    && str_contains($plain($formB[2][2]), 'Senden</button> </form>'));
$english = $opened($portA, '/en/anmeldung')[2][2];
check('F3 /en/: the line, the menu word and the check URL in the page\'s language', str_contains($plain($english), 'More on this in our <a href="/en/privacy"')
    && str_contains($english, 'data-check-url="/en/newsletter/main/sign-up/check"'));
$convention = (new RealFlowBrowser($portA))->go('/newsletter/main/sign-up/subscribe');
$website    = (new RealFlowBrowser($portA))->go('/newsletter');
check('F4 nothing is reserved: `/newsletter` stays the website\'s own page; the convention path reaches the form too, its canonical the alias',
    $website[0] === 200 && !str_contains($website[2], 'data-public-form') && $convention[0] === 200 && str_contains($convention[2], 'data-public-form')
    && str_contains($convention[2], '<link rel="canonical" href="https://kunde.example.ch/anmeldung">')
    && array_filter(array_keys(DI::getModuleManager()->getReservedRoutes()), static fn(string $p): bool => str_starts_with($p, '/newsletter')) === []);

// The blur check. `bekannt@` has a record with a yes, `nein@` unsubscribed, `kaputt@` is undeliverable.
MarketingRecords::create()->consentByPerson('bekannt@f.example.ch', 'harness');
MarketingRecords::create()->consentByPerson('nein@f.example.ch', 'harness');
MarketingRecords::create()->refuse('nein@f.example.ch', 'harness');
$listUndeliverable('kaputt@f.example.ch');
$before = $count();
$blur   = static fn(string $field, string $value, ?string $token = null, string $url = '/newsletter/main/sign-up/check'): array => $open[0]->go($url,
    ['field' => $field, 'value' => $value], array_merge(['Sec-Fetch-Mode: cors', 'X-Requested-With: XMLHttpRequest'], $token === '' ? [] : ['X-CSRF-Token: ' . ($token ?? $open[1])]));
$good   = $blur('email', 'neu@f.example.ch');
$bad    = $blur('email', 'nora.wyss@example');
$empty  = $blur('email', '');
$long   = $blur('email', str_repeat('a', 250) . '@f.example.ch');
$french = $blur('email', 'nora.wyss@example', null, '/fr/newsletter/main/sign-up/check');
check('F5 the blur check: a valid address, a wrong one, an empty one and one over 254 characters — the submit\'s messages, under /fr/ in French',
    $good[0] === 200 && json_decode($good[2], true) === ['valid' => true, 'message' => '']
    && json_decode($bad[2], true) === ['valid' => false, 'message' => 'E-Mail hat ein ungültiges Format']
    && json_decode($empty[2], true) === ['valid' => false, 'message' => 'E-Mail ist ein Pflichtfeld']
    && (json_decode($long[2], true)['valid'] ?? null) === false
    && (json_decode($french[2], true)['valid'] ?? null) === false && json_decode($french[2], true)['message'] !== json_decode($bad[2], true)['message'],
    json_encode([$good, $bad[2], $empty[2], $long[2], $french[2]], JSON_UNESCAPED_UNICODE));
$refused = json_decode($blur('email', 'neu@f.example.ch', '')[2], true);
$same    = array_unique(array_map(static fn(string $who): string => $blur('email', $who . '@f.example.ch')[2], ['neu', 'bekannt', 'nein', 'kaputt']));
check('F6 … it says nothing about a known address; an unknown field 400, a GET 405, a fetch POST without the token refused by the guard (no verdict); no request stored',
    count($same) === 1 && $blur('website', 'x')[0] === 400 && $open[0]->fetchGet('/newsletter/main/sign-up/check')[0] === 405
    && ($refused['status'] ?? '') === 'error' && !isset($refused['valid']) && $count() === $before, json_encode([$same, $refused]));

// The submits. Two rounds: the bot guard wants three seconds between the page and its submit.
$round  = [];
foreach (['neu', 'bekannt', 'nein', 'kaputt', 'deckel', 'falle', 'viel', 'token', 'falsch'] as $who) { $round[$who] = $opened($portA, '/anmeldung'); }
$round['fr'] = $opened($portA, '/fr/anmeldung');
$round['b']  = $formB;
$quick       = $submit($opened($portA, '/anmeldung'), '/anmeldung', 'schnell@f.example.ch');
sleep(4);
$answers = ['zu schnell' => $quick];
foreach (['neu', 'bekannt', 'nein', 'kaputt', 'deckel', 'viel'] as $who) { $answers[$who] = $submit($round[$who], '/anmeldung', $who . '@f.example.ch'); }
$answers['falle'] = $submit($round['falle'], '/anmeldung', 'falle@f.example.ch', ['website' => 'https://spam.example']);
$noToken = $submit($round['token'], '/anmeldung', 'token@f.example.ch', ['csrf_token' => '']);
$wrong   = $submit($round['falsch'], '/anmeldung', 'falsch@f');
$inFr    = $submit($round['fr'], '/fr/anmeldung', 'fr@f.example.ch');
$inB     = $submit($round['b'], '/newsletter', 'b@f.example.ch');

// The same sign-up again: `neu@` at once (no mail), `bekannt@` two days later (its mail again).
$age('bekannt@f.example.ch', 2 * $day, 2 * $day, 5 * $day);
foreach (['neu', 'bekannt'] as $who) { $round[$who][1] = $tokenIn($round[$who][0]->go('/anmeldung')[2]); }
// Round two: `deckel@` again after its request is settled (its mail of today counts); `viel@`'s session sent three times within the hour.
$db->executeStatement("UPDATE signup_request SET state = 'handed_over' WHERE email = 'deckel@f.example.ch'");
$round['deckel'] = $opened($portA, '/anmeldung');
$round['viel'][1] = $tokenIn($round['viel'][0]->go('/anmeldung')[2]);
$sends = 0;
foreach (array_merge(glob($base . '/form-a/var/lib/sessions/sess_*') ?: [], glob($base . '/sessions-a/sess_*') ?: []) as $file) {
    if (in_array(substr(basename($file), 5), $round['viel'][0]->cookies, true)) {
        $data = preg_replace('/(formGuard\.newsletter-signup\.sends\|)a:1:\{i:0;(i:\d+;)\}/', '$1a:3:{i:0;$2i:1;$2i:2;$2}', (string) file_get_contents($file), -1, $sends);
        file_put_contents($file, $data);
    }
}
sleep(4);
$answers['über der Obergrenze']  = $submit($round['deckel'], '/anmeldung', 'deckel@f.example.ch');
$answers['nochmals sofort']     = $submit($round['neu'], '/anmeldung', 'neu@f.example.ch');
$answers['nochmals, mit Mail']  = $submit($round['bekannt'], '/anmeldung', 'bekannt@f.example.ch');
$answers['viertes der Sitzung'] = $submit($round['viel'], '/anmeldung', 'viel-4@f.example.ch');

/** What a visitor gets: status, every header but the date and the session cookie, the body. */
$seen = static fn(array $r): string => json_encode([$r[0], array_diff_key($r[1], ['date' => 0, 'set-cookie' => 0]), $r[2]]);
$distinct = array_unique(array_map($seen, $answers));
check('F7 EVERY valid submit gets the same answer — unknown, known, unsubscribed, undeliverable, over the cap, honeypot, too fast, the fourth of a session, the same sign-up again with and without a second mail: 303 to the thank-you page\'s entry, the same headers',
    count($answers) === 12 && count($distinct) === 1 && $answers['neu'][0] === 303 && ($answers['neu'][1]['location'] ?? '') === '/anmeldung-danke',
    json_encode([count($answers), array_values($distinct)]));
$pages = [];
foreach (['neu', 'bekannt', 'nein', 'kaputt', 'deckel', 'falle', 'viel'] as $who) { $pages[$who] = $round[$who][0]->go('/anmeldung-danke'); }
$thanks = $pages['neu'];
check('F8 … and the same thank-you page, byte for byte: «Fast geschafft» with the board\'s text, in the website\'s layout, nothing of the address',
    $thanks[0] === 200 && count(array_unique(array_column($pages, 2))) === 1 && str_contains($thanks[2], '<h1 class="fe-hero__title">Fast geschafft</h1>')
    && str_contains($thanks[2], '<p class="fe-hero__subline">Sie erhalten in Kürze eine E-Mail mit einem Link. Erst mit dem Klick darauf ist die Anmeldung bestätigt. Keine E-Mail? Bitte den Spam-Ordner prüfen. Eine weitere E-Mail senden wir frühestens 24 Stunden nach der letzten.</p>')
    && str_contains($thanks[2], '<header class="fe-topbar">') && !str_contains($thanks[2], 'f.example.ch'), json_encode(array_map(static fn(array $r): array => [$r[0], md5($r[2])], $pages)));
$left = static fn(string $who): array => array_map(static fn(array $r): string => $r['mail_note'], $requestsOf($who . '@f.example.ch'));
check('F9 what each left behind: one `pending` request of the hand-over `newsletter` with an empty payload and its mail queued; undeliverable and over the cap a request without a mail; the bot traps and the fourth submit nothing; the same sign-up again no second request, its mail again only after the day',
    $left('neu') === [''] && $left('bekannt') === [''] && $left('nein') === [''] && $left('kaputt') === ['undeliverable'] && $left('deckel') === ['', 'cap']
    && count($outboxOf('neu@f.example.ch')) === 1 && count($outboxOf('bekannt@f.example.ch')) === 2 && $left('viel') === [''] && $sends === 1 && $left('viel-4') === [] && $left('falle') === [] && $left('schnell') === []
    && array_intersect_key($requestsOf('neu@f.example.ch')[0], ['handover_key' => 0, 'state' => 0, 'language' => 0, 'payload' => 0]) === ['handover_key' => 'newsletter', 'language' => 'de', 'payload' => '[]', 'state' => 'pending']
    && count($outboxOf('neu@f.example.ch')) === 1, json_encode([array_map($left, ['neu', 'bekannt', 'nein', 'kaputt', 'deckel', 'viel', 'viel-4', 'falle', 'schnell']), $sends, $requestsOf('neu@f.example.ch')]));
check('F10 a submit under /fr/ stores the language `fr` and lands on /fr/…; without an entry the thank-you page is its convention path — also when the form itself sits at /newsletter',
    $inFr[0] === 303 && ($inFr[1]['location'] ?? '') === '/fr/anmeldung-danke' && ($requestsOf('fr@f.example.ch')[0]['language'] ?? '') === 'fr'
    && $inB[0] === 303 && ($inB[1]['location'] ?? '') === '/newsletter/main/sign-up/thanks' && count($requestsOf('b@f.example.ch')) === 1
    && str_contains($round['b'][0]->go('/newsletter/main/sign-up/thanks')[2], 'Fast geschafft'), json_encode([$inFr[0], $inFr[1]['location'] ?? '', $inB[0], $inB[1]['location'] ?? '']));
check('F11 a missing CSRF token and a wrong address show the form again — the banner, for the address its message and the typed value — and store nothing',
    $noToken[0] === 200 && preg_match('~<p class="fe-form__error" role="alert">[^<]+</p>~', $noToken[2]) === 1
    && $wrong[0] === 200 && str_contains($wrong[2], 'Bitte prüfen Sie die rot markierten Felder.') && str_contains($wrong[2], 'aria-live="polite">E-Mail hat ein ungültiges Format</p>')
    && str_contains($wrong[2], 'value="falsch@f"') && str_contains($wrong[2], 'fe-form__row--error') && $left('token') === [] && $requestsOf('falsch@f') === [],
    $noToken[0] . ' ' . $wrong[0]);

// The database fails in the middle of a submit: the table is away for the one request.
$failing = $opened($portA, '/anmeldung');
sleep(4);
$stored = $count();
$db->executeStatement('RENAME TABLE signup_request TO signup_request_weg');
try {
    $broken = $submit($failing, '/anmeldung', 'panne@f.example.ch');
} finally {
    $db->executeStatement('RENAME TABLE signup_request_weg TO signup_request');
}
$afterBreak = $count();
$retried    = $submit([$failing[0], $tokenIn($broken[2])], '/anmeldung', 'panne@f.example.ch');
$siteLog    = (string) @file_get_contents($base . '/form-a/logs/php-error.log') . (string) @file_get_contents($base . '/server-a.log');
check('F11a an exception while the request is stored is no 500: the form again with the ordinary error and the typed address, nothing technical on the page, the reason in the error log; the same form sent again works',
    $broken[0] === 200 && str_contains($broken[2], '<p class="fe-form__error" role="alert">Beim Versand ist ein Fehler aufgetreten. Bitte versuchen Sie es später erneut.</p>') && str_contains($broken[2], 'value="panne@f.example.ch"')
    && str_contains($broken[2], 'data-public-form') && preg_match('/SQLSTATE|signup_request|Exception/', $broken[2]) === 0 && str_contains($siteLog, 'SignUpController: a sign-up could not be stored') && $afterBreak === $stored
    && $retried[0] === 303 && $left('panne') === [''], json_encode([$broken[0], substr(strip_tags($broken[2]), 0, 300), substr($siteLog, -400), $retried[0]], JSON_UNESCAPED_UNICODE));

$before = $count();
$none   = new RealFlowBrowser($portC);
$orphan = [$none->go('/anmeldung')[0], $none->go('/newsletter/main/sign-up/subscribe')[0], $none->go('/newsletter/main/sign-up/thanks')[0],
    $none->go('/newsletter/main/sign-up/subscribe', ['email' => 'ohne@f.example.ch'])[0], $none->fetchGet('/newsletter/main/sign-up/check')[0]];
check('F12 without module-frontend every action answers 404, a submit too, and nothing is stored', array_unique($orphan) === [404] && $count() === $before, json_encode($orphan));
$config = DI::getModuleManager()->getModuleConfig('newsletter');
check('F13 config: GUEST, the module never page-cached, no navigation seed for the public form; the form asks the e-mail only; module-frontend a suggestion, no requirement',
    ($config?->get('controllers')['main']['SignUpController'] ?? null) === ['controllerRole' => \Z77\Core\Config\AuthRole::GUEST] && ($config?->get('cache')['enabled'] ?? null) === false
    && !in_array('sign-up', array_column(json_decode((string) file_get_contents($package . '/data/framework/routing/navigation.d/module-newsletter.json'), true), 'controller'), true)
    && array_keys((new \Z77\Module\Newsletter\Marketing\NewsletterSignUpForm())->fields()) === ['email']
    && isset(json_decode((string) file_get_contents($package . '/composer.json'), true)['suggest']['z77/module-frontend'])
    && !isset(json_decode((string) file_get_contents($package . '/composer.json'), true)['require']['z77/module-frontend']));

// The metadata list with the real pages (tests/layout-module.php F proves the rule on a fixture module).
$desk = new RealFlowBrowser($portA);
$desk->go('/backend/system/login/login', ['csrf_token' => $desk->pageToken('/login'), 'username' => 'max', 'password' => 'Passwort-Sehr-Lang-1']);
$metaList = $desk->go('/backend/content/meta-data/list?env=frontend');
$metaName = static fn(int $id): string => preg_match('~data-entity="navigation:' . $id . '".*?be-tree__name">([^<]*)<~s', $metaList[2], $m) === 1 ? $m[1] : '(fehlt)';
$metaCsrf = $desk->pageToken('/backend/content/meta-data/list');
$metaSave = static fn(int $id, string $title): array => $desk->fetchPost('/backend/content/meta-data/add?navigation_id=' . $id, ['navigation_id' => (string) $id, 'title' => $title, 'description' => "Text zu {$title}", 'theme_color' => '', 'application_ld' => ''], $metaCsrf);
$metaSaved = [$metaSave(900, 'Newsletter abonnieren'), $metaSave(901, 'Fast geschafft')];
$visitor   = new RealFlowBrowser($portA);
$metaPages = [$visitor->go('/anmeldung')[2], $visitor->go('/anmeldung-danke')[2]];
check('F14 both pages stand in the backend\'s metadata list under the website, named «Newsletter» and «Danke» (no raw key); a title and a description saved there are printed by the form and by the thank-you page',
    $metaList[0] === 200 && [$metaName(900), $metaName(901)] === ['Newsletter', 'Danke'] && !str_contains($metaList[2], 'nav.thanks')
    && array_map(static fn(array $r): string => json_decode($r[2], true)['status'] ?? '', $metaSaved) === ['success', 'success']
    && str_contains($metaPages[0], '<title>Newsletter abonnieren</title>') && str_contains($metaPages[0], 'name="description" content="Text zu Newsletter abonnieren"') && str_contains($metaPages[0], 'data-public-form')
    && str_contains($metaPages[1], '<title>Fast geschafft</title>') && str_contains($metaPages[1], 'name="description" content="Text zu Fast geschafft"'),
    json_encode([$metaList[0], $metaName(900), $metaName(901), array_map(static fn(array $r): string => substr($r[2], 0, 200), $metaSaved), array_map(static fn(string $h): string => preg_match('~<title>[^<]*</title>~', $h, $m) ? $m[0] : '', $metaPages)], JSON_UNESCAPED_UNICODE));

// ── D. retention ─────────────────────────────────────────────────────────

echo "D. Retention (stage 7): the job signup-retention and the sweep of every new request\n";
$jobDef = DI::getModuleManager()->getModuleConfig('newsletter')?->get('jobs')[SignUpRetentionJob::KEY] ?? [];
check('D1 the job `signup-retention` («Anmeldungen aufräumen») is declared: SignUpRetentionJob, runAs CRON_JOB, NO defaultSchedule (it deletes — the operator switches it on); 30 days, 12 months, batches of 500, a sweep of 100; known to the runner\'s registry',
    ($jobDef['class'] ?? '') === SignUpRetentionJob::class && ($jobDef['label'] ?? '') === 'Anmeldungen aufräumen' && !array_key_exists('defaultSchedule', $jobDef)
    && ($jobDef['runAs'] ?? null) === AuthRole::CRON_JOB && SignUpRetentionJob::KEY === 'signup-retention' && SignUpRetentionJob::PENDING_DAYS === 30
    && SignUpRetentionJob::PROOF_MONTHS === 12 && SignUpRetentionJob::BATCH === 500 && SignUpRequests::SWEEP === 100
    && array_key_exists(SignUpRetentionJob::KEY, DI::getModuleManager()->getJobs()), json_encode($jobDef));

$wipe = static function () use ($db): void {
    $db->executeStatement('DELETE FROM signup_request');
    $db->executeStatement('DELETE FROM signup_mail');
};
/** A stored request of any state and age, with $mails mail rows; returns its id. */
$stored = static function (string $name, string $state, string $created, ?string $confirmed = null, array $more = [], int $mails = 1) use ($db): int {
    $email = $name . '@d.example';
    $db->insert('signup_request', $more + ['handover_key' => 'newsletter', 'email' => $email, 'language' => 'de', 'payload' => $state === 'handed_over' ? '' : '[]',
        'payload_hash' => hash('sha256', $name), 'secret' => RequestTokens::newSecret(), 'state' => $state, 'created_at' => $created,
        'expires_at' => (new DateTimeImmutable($created))->modify('+7 days')->format('Y-m-d H:i:s'), 'confirmed_at' => $confirmed, 'confirmed_by' => $confirmed === null ? '' : 'person',
        'release_origin' => '', 'actor' => '', 'result' => $state === 'handed_over' ? 'done' : '', 'result_text' => '', 'error' => '', 'attempts' => 0, 'mail_note' => '', 'updated_at' => $created]);
    $id = (int) $db->lastInsertId();
    for ($i = 0; $i < $mails; $i++) {
        $db->insert('signup_mail', ['request_id' => $id, 'email' => $email, 'handover_key' => 'newsletter', 'queued_at' => $created]);
    }

    return $id;
};
/** @return list<string> the names left, sorted; a request without its mail row, or the reverse, is marked */
$left = static function () use ($db): array {
    $requests = $db->fetchAllKeyValue('SELECT id, email FROM signup_request');
    $mailed   = array_map('intval', $db->fetchFirstColumn('SELECT DISTINCT request_id FROM signup_mail'));
    $names    = [];
    foreach ($requests as $id => $email) { $names[] = strstr($email, '@', true) . (in_array((int) $id, $mailed, true) ? '' : ' (mail rows lost)'); }
    foreach (array_diff($mailed, array_keys($requests)) as $id) { $names[] = "orphan mail row of {$id}"; }
    sort($names);

    return $names;
};
$cron = new AuthUser(['id' => 0, 'user_name' => 'cron', 'roles' => [AuthRole::CRON_JOB], 'realm' => AuthUser::REALM_CRON]);
/** One pass of the job as the runner calls it, at the time $at; $deadline time() = no time left. */
$tidy = static fn(string $at, ?int $deadline = null) => (new SignUpRetentionJob(DI::getUnifiedEntityManager(), static fn() => new DateTimeImmutable($at)))
    ->run(new JobContext(SignUpRetentionJob::KEY, [], null, 1, $deadline ?? time() + 120, $cron));

// now = 19.12.2026 10:00 → not confirmed: submitted up to 19.11.2026 10:00; confirmed: up to 19.12.2025 10:00.
$at = '2026-12-19 10:00:00';
$wipe();
$stored('pending-day-before', 'pending', '2026-11-20 10:00:00');
$stored('pending-second-before', 'pending', '2026-11-19 10:00:01');
$stored('pending-exactly', 'pending', '2026-11-19 10:00:00');
$stored('pending-day-after', 'pending', '2026-11-18 10:00:00', null, [], 3);
$stored('pending-no-mail', 'pending', '2026-11-18 10:00:00', null, ['mail_note' => 'undeliverable'], 0);
$result = $tidy($at);
check('D2 not confirmed: 30 days after the submit the request goes with all its mail rows — exactly 30 days and a day after, with three mails or none; a second and a day before its end it stays, with its mail row',
    $result->isDone() && $left() === ['pending-day-before', 'pending-second-before'] && str_starts_with($result->getNote(), '3 sign-up request(s) deleted'), json_encode([$left(), $result->getNote()]));

$wipe();
$stored('proof-day-before', 'handed_over', '2025-12-18 09:00:00', '2025-12-20 10:00:00');
$stored('proof-second-before', 'handed_over', '2025-12-13 09:00:00', '2025-12-19 10:00:01');
$stored('proof-exactly', 'handed_over', '2025-12-19 09:00:00', '2025-12-19 10:00:00');
$stored('proof-day-after', 'handed_over', '2025-12-18 08:00:00', '2025-12-18 10:00:00');
$stored('refused-day-after', 'handed_over', '2025-12-18 08:00:00', '2025-12-18 10:00:00', ['result' => 'refused', 'result_text' => 'x']);
$stored('refused-day-before', 'handed_over', '2025-12-18 08:00:00', '2025-12-20 10:00:00', ['result' => 'refused', 'result_text' => 'x']);
$stored('released-late', 'handed_over', '2025-11-25 08:00:00', '2025-12-24 10:00:00', ['confirmed_by' => 'operator', 'release_origin' => 'Telefon']);
$stored('proof-young', 'handed_over', '2026-11-01 08:00:00', '2026-11-01 09:00:00');
$result = $tidy($at);
check('D3 handed over (done or refused): 12 months after the CONFIRMATION, not after the submit — exactly 12 months and a day after it goes; a second and a day before its end it stays, one released by the operator weeks after its submit too',
    $result->isDone() && $left() === ['proof-day-before', 'proof-second-before', 'proof-young', 'refused-day-before', 'released-late'] && str_starts_with($result->getNote(), '3 '), json_encode([$left(), $result->getNote()]));

$wipe();
$stored('failed-two-years', 'failed', '2024-12-01 08:00:00', '2024-12-01 09:00:00', ['error' => 'x']);
$stored('interrupted-two-years', 'confirmed', '2024-12-01 08:00:00', '2024-12-01 09:00:00');
$stored('failed-no-time', 'failed', '2024-12-01 08:00:00');
$stored('interrupted-no-time', 'confirmed', '2024-12-01 08:00:00');
$stored('proof-no-time', 'handed_over', '2024-12-01 08:00:00');
$stored('unknown-state', 'neu', '2024-12-01 08:00:00', '2024-12-01 09:00:00');
$stored('pending-with-time', 'pending', '2026-12-01 08:00:00', '2024-12-01 09:00:00');
$stored('pending-two-years', 'pending', '2024-12-01 08:00:00');
$everyKept = ['failed-no-time', 'failed-two-years', 'interrupted-no-time', 'interrupted-two-years', 'pending-with-time', 'proof-no-time', 'unknown-state'];
$tidy($at);
check('D4 NEVER by the job, however old: `failed`, an interrupted `confirmed` — with and without a confirmation time —, a handed-over row without a confirmation time (NULL: no end is known), a state it does not know; a pending one goes by its submit alone',
    $left() === $everyKept, json_encode($left()));
$wipe();
$stored('renewed-valid', 'pending', '2026-11-10 08:00:00', null, ['expires_at' => '2026-12-19 10:00:01'], 2);
$stored('renewed-over', 'pending', '2026-11-10 08:00:00', null, ['expires_at' => '2026-12-19 10:00:00'], 2);
$stored('renewed-young', 'pending', '2026-12-01 08:00:00', null, ['expires_at' => '2026-12-18 10:00:00'], 2);
$tidy($at);
check('D4a a request the person sent again after weeks stays as long as its link is valid, however old its submit; with the link over the 30 days since the submit count',
    $left() === ['renewed-valid', 'renewed-young'], json_encode($left()));
$stored('proof-no-time', 'handed_over', '2024-12-01 08:00:00');
$whole = static fn(): array => [$db->fetchAllAssociative('SELECT * FROM signup_request ORDER BY id'), $db->fetchAllAssociative('SELECT * FROM signup_mail ORDER BY id')];
$before = $whole();
$again  = $tidy($at);
check('D5 idempotent: a second pass finds nothing and changes nothing', $again->isDone() && str_starts_with($again->getNote(), '0 ') && $whole() === $before, $again->getNote());

// 29.2.2028 — PHP's «-12 months» would be 1.3.2027 and delete the proof of 28.2. evening to 1.3. too early.
$wipe();
$stored('confirmed-28-feb', 'handed_over', '2027-02-28 07:00:00', '2027-02-28 08:00:00');
$stored('confirmed-28-feb-late', 'handed_over', '2027-02-28 07:00:00', '2027-02-28 23:00:00');
$stored('confirmed-1-march', 'handed_over', '2027-02-28 07:00:00', '2027-03-01 08:00:00');
$tidy('2028-02-29 10:00:00');
$leap = $left();
$tidy('2028-03-01 07:59:59');
$leapBefore = $left();
$tidy('2028-03-01 08:00:00');
$leapAfter = $left();
$stored('confirmed-29-feb', 'handed_over', '2028-02-29 07:00:00', '2028-02-29 08:00:00');
$tidy('2029-02-28 23:59:59');
$leapDay = $left();
$tidy('2029-03-01 00:00:00');
check('D6 the 29th of February shortens no proof: on 29.2.2028 a confirmation of 1.3.2027 stays until 1.3.2028 08:00; one given on 29.2.2028 is kept through 28.2.2029',
    $leap === ['confirmed-1-march', 'confirmed-28-feb-late'] && $leapBefore === ['confirmed-1-march'] && $leapAfter === [] && $leapDay === ['confirmed-29-feb'] && $left() === [],
    json_encode([$leap, $leapBefore, $leapAfter, $leapDay, $left()]));

// A release between the look-up and the DELETE: a second process holds the row with its state changed and
// commits later, so the look-up still reads `pending` and the DELETE has to wait for it.
$wipe();
$racing = $stored('released-meanwhile', 'pending', '2026-11-01 08:00:00');
$stored('overdue', 'pending', '2026-11-01 09:00:00');
$racer = $base . '/racer.php';
file_put_contents($racer, '<?php $c = json_decode(stream_get_contents(STDIN), true);'
    . ' $p = new PDO("mysql:host={$c["host"]};dbname={$c["db"]}", $c["user"], $c["password"], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);'
    . ' $p->beginTransaction();'
    . ' $p->exec("UPDATE signup_request SET state = \'confirmed\', confirmed_at = NOW(), confirmed_by = \'operator\' WHERE id = " . (int) $c["id"]);'
    . ' echo "locked\n"; usleep(1500000); $p->commit();');
$proc = proc_open([PHP_BINARY, $racer], [['pipe', 'r'], ['pipe', 'w'], ['file', $base . '/racer.log', 'a']], $pipes);
fwrite($pipes[0], json_encode(['host' => $credentials['host'], 'db' => $dbName, 'user' => $credentials['user'], 'password' => $credentials['password'], 'id' => $racing]));
fclose($pipes[0]);
$locked  = trim((string) fgets($pipes[1]));
$started = microtime(true);
$tidy($at);
$waited = microtime(true) - $started;
fclose($pipes[1]);
proc_close($proc);
check('D7 a request released while the job deletes: the DELETE waits for the release, asks the state again and leaves the request and its mail row; the other overdue one goes',
    $locked === 'locked' && $waited > 0.5 && $left() === ['released-meanwhile'], json_encode([$locked, $waited, $left()]));

// Batches and the time budget: 1 201 overdue requests, two mails each; 3 that stay.
$bulk = static function (int $n, string $created) use ($db): void {
    $db->executeStatement('INSERT INTO signup_request (handover_key, email, language, payload, payload_hash, secret, state, created_at, expires_at, confirmed_by, release_origin, actor, result, result_text, error, attempts, mail_note, updated_at)'
        . " SELECT 'newsletter', CONCAT('viele', seq, '@d.example'), 'de', '[]', SHA2(CONCAT('d', seq), 256), SHA2(CONCAT('e', seq), 256), 'pending', ?, ?, '', '', '', '', '', '', 0, '', ? FROM seq_1_to_{$n}", [$created, $created, $created]);
    $db->executeStatement("INSERT INTO signup_mail (request_id, email, handover_key, queued_at) SELECT r.id, r.email, 'newsletter', r.created_at FROM signup_request r JOIN seq_1_to_2 WHERE r.email LIKE 'viele%'");
};
$requestCount = static fn(): int => (int) $db->fetchOne("SELECT COUNT(*) FROM signup_request WHERE email LIKE 'viele%'");
$wipe();
$kept = ['bleibt-gescheitert', 'bleibt-jung', 'bleibt-nachweis'];
$stored('bleibt-jung', 'pending', '2026-12-18 08:00:00');
$stored('bleibt-gescheitert', 'failed', '2024-12-01 08:00:00', '2024-12-01 09:00:00');
$stored('bleibt-nachweis', 'handed_over', '2026-06-01 08:00:00', '2026-06-01 09:00:00');
$bulk(1201, '2026-10-01 08:00:00');
$noTime      = $tidy($at, time());
$afterNoTime = $requestCount();
// The oldest row of the first batch is slow to delete (a trigger): the time is up before the second batch.
$db->executeStatement("CREATE TRIGGER signup_slow BEFORE DELETE ON signup_request FOR EACH ROW BEGIN IF OLD.email = 'viele1@d.example' THEN DO SLEEP(4); END IF; END");
$partly      = $tidy($at, time() + 8);
$afterPartly = $requestCount();
$db->executeStatement('DROP TRIGGER signup_slow');
$rest = $tidy($at);
check('D8 the time budget: no time left → `again()`, nothing deleted; time up after the first batch → `again()` with 500 of 1 201 deleted; the next pass deletes the rest over two batches and is done — the others and their mail rows stay',
    $noTime->wantsMore() && $noTime->getNotBefore() === 0 && $afterNoTime === 1201 && $partly->wantsMore() && $afterPartly === 701 && str_starts_with($partly->getNote(), '500 ')
    && $rest->isDone() && str_starts_with($rest->getNote(), '701 ') && $left() === $kept, json_encode([$afterNoTime, $afterPartly, $partly->getNote(), $rest->getNote(), count($left())]));

// The sweep of a new request — by the wall clock.
$wipe();
$days  = static fn(string $modify): string => (new DateTimeImmutable($modify))->format('Y-m-d H:i:s');
$ghost = $stored('sweep-pending-old', 'pending', $days('-31 days'));
$ghostLink = $tokenOf($linkOf($db->fetchAssociative('SELECT * FROM signup_request WHERE id = ?', [$ghost])));
$resolvedBefore = $service->resolve($ghostLink)?->getId();
$ghostPages     = [$visit($pageUrl($ghostLink)), $visit($postUrl($ghostLink), [])];   // section P's servers, the same database
$stored('sweep-pending-young', 'pending', $days('-29 days'));
$stored('sweep-proof-old', 'handed_over', $days('-13 months'), $days('-12 months -3 days'));
$stored('sweep-proof-young', 'handed_over', $days('-13 months'), $days('-12 months +3 days'));
$stored('sweep-failed', 'failed', $days('-2 years'), $days('-2 years'));
$stored('sweep-interrupted', 'confirmed', $days('-2 years'), $days('-2 years'));
$service->request('newsletter', 'neu@d.example', 'de', []);
check('D9 a new request sweeps by the same rule: a pending one of 31 days and a proof of 12 months and 3 days go with their mail rows; 29 days, 12 months less 3 days, `failed`, interrupted and the new request itself stay',
    $left() === ['neu', 'sweep-failed', 'sweep-interrupted', 'sweep-pending-young', 'sweep-proof-young'], json_encode($left()));
$ghostGone = [$visit($pageUrl($ghostLink)), $visit($postUrl($ghostLink), [])];
check('D10 the link of a request the sweep deleted: before, the page «Link abgelaufen» (200, the POST 409); after, it resolves to nothing and page and POST answer 404 «Link ungültig», nothing of the address',
    $resolvedBefore === $ghost && $service->resolve($ghostLink) === null && array_column($ghostPages, 0) === [200, 409] && str_starts_with($plainOf($ghostPages[0]), 'Link abgelaufen')
    && array_column($ghostGone, 0) === [404, 404] && array_unique(array_map($plainOf, $ghostGone)) === ['Link ungültig Dieser Link ist ungültig. Bitte prüfen Sie, ob er vollständig aus der E-Mail übernommen wurde.']
    && !str_contains($ghostGone[0][2], 'd.example'), json_encode([array_column($ghostPages, 0), array_column($ghostGone, 0), $plainOf($ghostGone[0])], JSON_UNESCAPED_UNICODE));

$wipe();
$stored('proof-old', 'handed_over', $days('-14 months'), $days('-13 months'));
$bulk(99, $days('-40 days'));
$service->request('newsletter', 'neu@d.example', 'de', []);
$mixed = $requestCount() === 0 && $left() === ['neu'];
$wipe();
$bulk(150, $days('-40 days'));
$service->request('newsletter', 'neu@d.example', 'de', []);
$afterFirst = $requestCount();
$service->request('newsletter', 'neu@d.example', 'de', []);   // a double click sweeps too
check('D11 at most 100 per request, over both states together: 99 and 1 → all gone; of 150 the first request deletes 100, the next one the rest',
    $mixed && $afterFirst === 50 && $left() === ['neu'], json_encode([$mixed, $afterFirst, count($left())]));

$wipe();
$stored('overdue', 'pending', $days('-40 days'));
$tx = DI::getUnifiedEntityManager()->getTransaction(SignUpRequest::class);
$tx->run(static fn() => $service->request('newsletter', 'innen@d.example', 'de', []));
$inUnit = $left();
$db->executeStatement("CREATE TRIGGER signup_broken BEFORE DELETE ON signup_request FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'harness: no delete'");
$broken = thrown(static fn() => $service->request('newsletter', 'trotzdem@d.example', 'de', []));
$db->executeStatement('DROP TRIGGER signup_broken');
$logged = (string) @file_get_contents($errorLog);
check('D12 the sweep never spoils a submit: inside a caller\'s open unit of work it waits for the next request; a DELETE that fails is logged (without an address) — the request is stored and its mail queued, the overdue one stays whole',
    $inUnit === ['innen', 'overdue'] && $broken === '' && $left() === ['innen', 'overdue', 'trotzdem'] && count($outboxOf('trotzdem@d.example')) === 1
    && str_contains($logged, 'the sweep of overdue sign-up requests failed') && !str_contains($logged, 'overdue@d.example'), json_encode([$inUnit, $broken, $left()]));

// The index on signup_mail.request_id: 20 000 requests with a mail each, 100 of them overdue.
$wipe();
$db->executeStatement('INSERT INTO signup_request (handover_key, email, language, payload, payload_hash, secret, state, created_at, expires_at, confirmed_at, confirmed_by, release_origin, actor, result, result_text, error, attempts, mail_note, updated_at)'
    . " SELECT 'newsletter', CONCAT('viele', seq, '@d.example'), 'de', '', SHA2(CONCAT('f', seq), 256), SHA2(CONCAT('g', seq), 256), 'handed_over', c, c, c, 'person', '', '', 'done', '', '', 0, '', c"
    . ' FROM (SELECT seq, IF(seq <= 100, ?, ?) c FROM seq_1_to_20000) x', [$days('-13 months'), $days('-3 months')]);
$db->executeStatement("INSERT INTO signup_mail (request_id, email, handover_key, queued_at) SELECT id, email, 'newsletter', created_at FROM signup_request");
$repository = DI::getUnifiedEntityManager()->getRepository(SignUpRequest::class);
$started = microtime(true);
$swept   = $repository->deleteOverdue(new DateTimeImmutable(), 100);
$took    = microtime(true) - $started;
$started = microtime(true);
$none    = $repository->deleteOverdue(new DateTimeImmutable(), 100);
$tookNone = microtime(true) - $started;
check('D13 with 20 000 requests and mail rows the sweep of 100 takes well under the 0.4 s it took without the index on signup_mail.request_id, and the look-up that finds nothing costs next to nothing',
    $swept === 100 && $none === 0 && $requestCount() === 19900 && $took < 0.2 && $tookNone < 0.1, sprintf('%d, %d, %.3f s, %.3f s', $swept, $none, $took, $tookNone));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
