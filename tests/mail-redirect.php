<?php

/**
 * mail-redirect harness (CLI) — the mail redirect of a non-production door (ADR-062 decision 12,
 * newsletter build plan stage 0c) against a REAL MariaDB, throwaway schema per run, created by
 * module-mailing's own migrations.
 *
 * What is load-bearing here:
 *
 *   - (A) `MailDoor`: the host of `CANONICAL_BASE_URL` is production (a leading `www.` ignored on
 *     both sides), any other host is not, DEBUG is not, an HTTP request without a canonical URL is
 *     not (fail-closed), the CLI is production unless DEBUG; `current()` reads `redirectAllTo` from
 *     the shared mail config;
 *   - (B) `OutboxService::queueBatch()` decides at QUEUE time and stamps the row: on a
 *     non-production door `recipient_email` = the test inbox, `intended_recipient` = the address
 *     it was meant for, the subject `[Test → <original>] …`; without `redirectAllTo` the draft is
 *     refused; a draft with `withRedirect()` uses its stamp whatever the door says;
 *   - (C) the sent mail reaches the test inbox ONLY — the envelope, To and no Cc / Bcc — and the
 *     original address is nowhere a recipient; in-request mail (`Mailer`) knows no door.
 *
 * Run: php tests/mail-redirect.php
 * Needs vendor/ with Doctrine, a reachable MariaDB, credentials in
 * `%USERPROFILE%\.z77\mariadb.txt` or Z77_TEST_DB_*. Nothing is written into the repository; the
 * schema `z77test_<random>` and the temp installation are removed at the end.
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "mail-redirect: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $autoload;
require_once __DIR__ . '/../packages/kernel/core/src/autoload/prod/php/Helper.php';

use Doctrine\DBAL\DriverManager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Z77\Core\DI;
use Z77\Core\Libraries\CacheManager;
use Z77\Core\Libraries\ConfigManager;
use Z77\Core\Libraries\FileFinder;
use Z77\Core\Services\ModuleManager;
use Z77\Module\Mailing\Attachments\AttachmentProviders;
use Z77\Module\Mailing\Entities\OutboxMail;
use Z77\Module\Mailing\Outbox\InvalidOutboxMailException;
use Z77\Module\Mailing\Outbox\OutboxDraft;
use Z77\Module\Mailing\Outbox\OutboxSender;
use Z77\Module\Mailing\Outbox\OutboxService;
use Z77\Module\Mailing\Outbox\OutboxSettings;
use Z77\Persistence\Doctrine\Bootstrap as DoctrineBootstrap;
use Z77\Persistence\Doctrine\Console\MigrationDirectories;
use Z77\Persistence\Doctrine\Console\MigrationsApplication;
use Z77\Persistence\Resolver\DataSourceResolver;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Jobs\JobQueue;
use Z77\Shared\Mail\EmailService;
use Z77\Shared\Mail\MailDoor;
use Z77\Shared\Mail\Mailer;
use Z77\Shared\Mail\MailTransport;
use Z77\Shared\Mail\Message;
use Z77\Shared\Mail\SenderIdentity;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? "\n       got: {$got}" : '') . "\n"; }
}

/** Records what would have gone over the wire. */
final class RecordingTransport implements MailTransport
{
    /** @var list<array{sender:string,recipients:list<string>,data:string}> */
    public array $sent = [];

    public function send(string $sender, array $recipients, string $data): void
    {
        $this->sent[] = ['sender' => $sender, 'recipients' => $recipients, 'data' => $data];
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
    fwrite(STDERR, "mail-redirect: no database password — %USERPROFILE%\\.z77\\mariadb.txt or Z77_TEST_DB_PASSWORD.\n");
    exit(2);
}

// ── throwaway schema and installation ────────────────────────────────────

$dbName = 'z77test_' . bin2hex(random_bytes(4));
$admin  = DriverManager::getConnection([
    'driver' => 'pdo_mysql', 'host' => $credentials['host'],
    'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$admin->executeStatement("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-mail-redirect-' . getmypid();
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

$root    = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$package = $root . '/packages/module-mailing';
$write('config/vendor/fileFinder.inc.php', '<?php return ' . var_export([
    'resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'],
    'namespaces'  => [
        'Z77\\Module\\Mailing\\' => ['sourcePaths' => [$package]],
        'Z77\\Shared\\'          => ['sourcePaths' => [$root . '/packages/kernel/shared']],
    ],
], true) . ';');
$write('config/vendor/moduleManager.inc.php', '<?php return ' . var_export([
    'modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'mailing', 'modules' => ['mailing' => []],
], true) . ';');
$write('config/systemConfig.inc.php', "<?php return ['canonicalBaseUrl' => 'https://example.ch', 'baseCurrency' => 'CHF'];");
$write('config/i18n.inc.php', "<?php return ['defaultLanguage' => 'de', 'languages' => ['de']];");
$write('config/client/database.inc.php', '<?php return ' . var_export([
    'host' => $credentials['host'], 'port' => null, 'name' => $dbName,
    'user' => $credentials['user'], 'password' => $credentials['password'],
], true) . ';');
// The SHARED mail config both doors read: the test inbox of a non-production door.
$write('config/client/mail.inc.php', "<?php return ['enabled' => true, 'transport' => 'file', 'fromAddress' => 'noreply@example.ch', 'redirectAllTo' => ' test@dev.example.ch '];");

DI::getInstance(true)
    ->set('CacheManager', CacheManager::class, true)
    ->set('FileFinder', fn($c) => new FileFinder($c->get('CacheManager')), true)
    ->set('ConfigManager', fn($c) => new ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
    ->set('ModuleManager', fn($c) => new ModuleManager($c->get('ConfigManager')), true)
    ->set('DataSourceResolver', fn() => new DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']), true)
    ->set('UnifiedEntityManager', fn($c) => new UnifiedEntityManager($c->get('DataSourceResolver')), true)
    ->set('EmailService', fn() => new EmailService(), true)
;
DI::getCacheManager()->setCacheDir($base . '/var/cache');
$em = DI::getUnifiedEntityManager();

$db = DriverManager::getConnection(['driver' => 'pdo_mysql', 'dbname' => $dbName] + [
    'host' => $credentials['host'], 'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$app = MigrationsApplication::create(
    DoctrineBootstrap::buildEntityManager(),
    MigrationDirectories::collect(DI::getModuleManager(), DI::getFileFinder()),
    DI::getCacheManager()->generatedPhp(),
    MigrationDirectories::missing(DI::getModuleManager(), DI::getFileFinder())
);
$app->setAutoExit(false);
$migrateOut  = new BufferedOutput();
$migrateCode = $app->run(new ArrayInput(['command' => 'migrate', '--no-interaction' => true]), $migrateOut);
if ($migrateCode !== 0) {
    fwrite(STDERR, "mail-redirect: migrate failed — " . trim($migrateOut->fetch()) . "\n");
    exit(2);
}

$canonical = 'https://example.ch';
$inbox     = 'test@dev.example.ch';
$door      = fn(?string $host, bool $debug = false, string $canonicalUrl = 'https://example.ch', string $redirect = 'test@dev.example.ch') => new MailDoor($canonicalUrl, $host, $debug, $redirect);
$service   = fn(MailDoor $d) => new OutboxService($em, new AttachmentProviders(), DI::getEmailService(), new JobQueue($em), $d);
$draft     = OutboxDraft::html('anna@kunde.example', 'Herbstangebot', '<p>Hallo Anna</p>', 'Anna Beispiel');
$row       = fn(int $id): array => $db->fetchAssociative('SELECT recipient_email, recipient_name, intended_recipient, subject FROM mail_outbox WHERE id = ?', [$id]) ?: [];

// ── A. the door ──────────────────────────────────────────────────────────

echo "A. MailDoor: which door is production\n";
check('A1 the host of CANONICAL_BASE_URL is production', $door('example.ch')->isProduction());
check('A2 a staging host (next.example.ch) is NOT production, nor is any other host or an empty Host header',
    !$door('next.example.ch')->isProduction() && !$door('evil.test')->isProduction() && !$door('')->isProduction() && !$door('example.ch.evil.test')->isProduction());
check('A3 a leading www. is ignored on both sides (canonical with and without www., host upper-cased) — but only a LEADING www.',
    $door('www.example.ch')->isProduction() && $door('example.ch', false, 'https://www.example.ch')->isProduction() && $door('www.example.ch', false, 'https://www.example.ch')->isProduction()
    && $door('WWW.Example.CH')->isProduction() && !$door('wwwexample.ch')->isProduction() && !$door('next.www.example.ch', false, 'https://www.example.ch')->isProduction());
check('A4 a port is part of the host: the canonical origin with its port is production, the same host on another port is not',
    $door('example.ch:8443', false, 'https://example.ch:8443')->isProduction() && !$door('example.ch', false, 'https://example.ch:8443')->isProduction() && !$door('example.ch:8443')->isProduction());
check('A5 DEBUG on makes even the production host a non-production door', !$door('example.ch', true)->isProduction());
check('A6 an HTTP request while CANONICAL_BASE_URL is empty is NOT production (fail-closed)', !$door('example.ch', false, '')->isProduction());
check('A7 the CLI (no host) is production — also without a canonical URL — unless DEBUG is on',
    $door(null)->isProduction() && $door(null, false, '')->isProduction() && !$door(null, true)->isProduction());
$current = MailDoor::current();
check('A8 MailDoor::current() in this CLI process (DEBUG off): production; redirectAllTo read from the shared config/client/mail.inc.php (trimmed)',
    $current->isProduction() && $current->redirectAllTo() === $inbox, $current->redirectAllTo());

// ── B. queueing: the decision stamped on the row ─────────────────────────

echo "B. Queueing decides and stamps the row\n";
$prod = $service($door('example.ch'))->queue($draft, 'max.muster');
check('B1 production host: no redirect — the recipient, no intended_recipient, the subject unchanged',
    $row((int) $prod->getId()) === ['recipient_email' => 'anna@kunde.example', 'recipient_name' => 'Anna Beispiel', 'intended_recipient' => '', 'subject' => 'Herbstangebot']
    && !$prod->isRedirected() && $prod->recipientLabel() === 'Anna Beispiel <anna@kunde.example>', json_encode($row((int) $prod->getId()), JSON_UNESCAPED_UNICODE));
$next = $service($door('next.example.ch'))->queue($draft, 'max.muster');
check('B2 next. host: recipient_email = the test inbox, intended_recipient = the original, the subject prefixed «[Test → anna@kunde.example] »',
    $row((int) $next->getId()) === ['recipient_email' => $inbox, 'recipient_name' => 'Anna Beispiel', 'intended_recipient' => 'anna@kunde.example', 'subject' => '[Test → anna@kunde.example] Herbstangebot'],
    json_encode($row((int) $next->getId()), JSON_UNESCAPED_UNICODE));
check('B3 … the Postausgang label names both: «… <test inbox> (für <original>)»',
    $next->isRedirected() && $next->recipientLabel() === 'Anna Beispiel <test@dev.example.ch> (für anna@kunde.example)', $next->recipientLabel());
$www = $service($door('www.example.ch'))->queue($draft, 'max.muster');
check('B4 www. host of a canonical URL without www.: production, no redirect', $row((int) $www->getId())['intended_recipient'] === '' && $row((int) $www->getId())['recipient_email'] === 'anna@kunde.example');
$debug = $service($door('example.ch', true))->queue($draft, 'max.muster');
check('B5 DEBUG on (production host): redirected', $row((int) $debug->getId())['recipient_email'] === $inbox && $row((int) $debug->getId())['intended_recipient'] === 'anna@kunde.example');
$cli = $service($door(null))->queue($draft, 'max.muster');
$def = (new OutboxService($em))->queue($draft, 'max.muster');
check('B6 the CLI: no redirect — through an explicit CLI door and through the default door of this process (MailDoor::current())',
    $row((int) $cli->getId())['intended_recipient'] === '' && $row((int) $cli->getId())['recipient_email'] === 'anna@kunde.example'
    && $row((int) $def->getId())['intended_recipient'] === '' && $row((int) $def->getId())['recipient_email'] === 'anna@kunde.example');
$before  = (int) $db->fetchOne('SELECT COUNT(*) FROM mail_outbox');
$noInbox = $service($door('next.example.ch', false, $canonical, ''));
$refused = null;
try {
    $noInbox->queueBatch([$draft, $draft->to('bea@kunde.example')], 'max.muster');
} catch (InvalidOutboxMailException $e) {
    $refused = $e;
}
check('B7 a non-production door without redirectAllTo: problems() names it in German, queueBatch() throws InvalidOutboxMailException for every draft, nothing written',
    $noInbox->problems($draft) === ['Auf dieser Tür (Testbetrieb) ist kein Versand möglich: mail.redirectAllTo ist nicht gesetzt.']
    && $refused !== null && array_keys($refused->errors) === [0, 1] && (int) $db->fetchOne('SELECT COUNT(*) FROM mail_outbox') === $before,
    json_encode($noInbox->problems($draft), JSON_UNESCAPED_UNICODE));
check('B8 … an invalid redirectAllTo is refused the same way; the production door never needs the key',
    $service($door('next.example.ch', false, $canonical, 'kein-postfach'))->problems($draft) === ['Auf dieser Tür (Testbetrieb) ist kein Versand möglich: mail.redirectAllTo «kein-postfach» ist keine gültige Adresse.']
    && $service($door('example.ch', false, $canonical, ''))->problems($draft) === []);
$stamped    = $draft->withRedirect('stamp@dev.example.ch');
$stampNoKey = $service($door('next.example.ch', false, $canonical, ''))->queue($stamped, 'max.muster');
$stampProd  = $service($door('example.ch'))->queue($stamped, 'max.muster');
check('B9 a draft with withRedirect() uses its stamp and never asks the door: accepted on a door without redirectAllTo, redirected on the production door too',
    $row((int) $stampNoKey->getId())['recipient_email'] === 'stamp@dev.example.ch' && $row((int) $stampNoKey->getId())['intended_recipient'] === 'anna@kunde.example'
    && $row((int) $stampProd->getId())['recipient_email'] === 'stamp@dev.example.ch' && $row((int) $stampProd->getId())['subject'] === '[Test → anna@kunde.example] Herbstangebot');
check('B10 an invalid stamp is refused', $service($door('example.ch'))->problems($draft->withRedirect('kaputt')) === ['Ungültige Umleitungsadresse «kaputt».']);
$long = $service($door('next.example.ch'))->queue(OutboxDraft::html('anna@kunde.example', str_repeat('Wochenpost ', 23), '<p>x</p>'), 'max.muster');
check('B11 the prefixed subject is cut to the column (255 characters)', mb_strlen($row((int) $long->getId())['subject']) === OutboxMail::SUBJECT_LENGTH
    && str_starts_with($row((int) $long->getId())['subject'], '[Test → anna@kunde.example] Wochenpost'));

// ── C. what goes over the wire ───────────────────────────────────────────

echo "C. The sent mail reaches the test inbox only\n";
$db->executeStatement('DELETE FROM mail_outbox');
$identity  = new SenderIdentity('Max Muster', 'max.muster@example.ch');
$signed    = $service($door('next.example.ch'))->queue($draft->withSender($identity, 7), 'max.muster');
$transport = new RecordingTransport();
$sender    = new OutboxSender($em->getRepository(OutboxMail::class), new AttachmentProviders(), new Mailer($transport, 'outbox@example.ch', 'Z77 Test'), new OutboxSettings());
$result    = $sender->send((int) $signed->getId(), new \DateTimeImmutable('+1 minute'));
$wire      = $transport->sent[0] ?? ['recipients' => [], 'data' => ''];
$head      = substr($wire['data'], 0, (int) strpos($wire['data'], "\r\n\r\n"));
check('C1 the envelope holds the test inbox ONLY; To: is the test inbox; no Cc / Bcc header',
    $result === OutboxSender::SENT && $wire['recipients'] === [$inbox] && preg_match('/^To: test@dev\.example\.ch\r?$/m', $head) === 1
    && preg_match('/^(Cc|Bcc):/mi', $head) !== 1, $head);
check('C2 the original address is no recipient anywhere — it appears only in the (encoded) subject; a sender identity stays the Reply-To (it receives nothing unless answered)',
    !in_array('anna@kunde.example', $wire['recipients'], true) && str_contains($head, 'Subject: =?UTF-8?B?' . base64_encode('[Test → anna@kunde.example] Herbstangebot') . '?=')
    && !str_contains($head, 'anna@kunde.example') && preg_match('/^Reply-To: "Max Muster" <max\.muster@example\.ch>\r?$/m', $head) === 1, $head);
$draftApi = array_map(fn(\ReflectionMethod $m) => strtolower($m->getName()), (new \ReflectionClass(OutboxDraft::class))->getMethods(\ReflectionMethod::IS_PUBLIC));
$draftProps = array_map(fn(\ReflectionProperty $p) => strtolower($p->getName()), (new \ReflectionClass(OutboxDraft::class))->getProperties());
$senderSrc  = (string) file_get_contents($package . '/src/Outbox/OutboxSender.php');
check('C3 safe by construction: a draft carries no Cc / Bcc (no such method or property) and OutboxSender adds none — a redirected mail has one recipient',
    array_filter([...$draftApi, ...$draftProps], fn(string $n) => preg_match('/(^|with)b?cc$/', $n) === 1) === []
    && !str_contains($senderSrc, '->cc(') && !str_contains($senderSrc, '->bcc('));
$direct = new RecordingTransport();
(new Mailer($direct, 'outbox@example.ch'))->send((new Message())->to('anna@kunde.example')->subject('Ihr Anmeldecode')->text('123456'));
$mailSources = '';
foreach (['Mailer.php', 'EmailService.php', 'MimeMessage.php', 'SmtpTransport.php'] as $f) {
    $mailSources .= (string) file_get_contents($root . '/packages/kernel/shared/src/Mail/' . $f);
}
check('C4 in-request mail (Mailer::send(), a login code) is NOT redirected: it goes to its recipient, and the kernel send path knows no MailDoor',
    ($direct->sent[0]['recipients'] ?? []) === ['anna@kunde.example'] && !str_contains($mailSources, 'MailDoor'));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
