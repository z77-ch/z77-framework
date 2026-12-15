<?php

/**
 * The sign-in log and the two alarm mails (CLI, temp ABS_BASE_PATH, no database, then the real
 * stack) — docs/topics/access-log.md. What is load-bearing:
 *
 *   A. the line: its fields, the address from the request only, two files by kind;
 *   B. the bounds: `throttled` / `locked` once per address, door and hour; a JUDGED guess is never
 *      dropped per address; 500 refused lines per realm and hour, then one `log.capped`; another
 *      realm is not touched; no counter = the line is written;
 *   C. the files: the month past a year is deleted by the first write of a new month, both kinds,
 *      nothing else; the screen reads a bounded tail and says so; an unusable folder throws nothing;
 *   D. the alarms: the 20th refused attempt of the hour = one mail, then quiet per realm; a reused
 *      device at once; the error alarm once per place, without message, query and token; nobody
 *      named, a failing mail server = silence;
 *   E. names: asked when the list is read; «gelöscht» only when the module says so;
 *   F. the app: a person created, switched off and on, with the backend user who did it;
 *   G. the real stack, backend: an unknown user name is never stored, the fifth wrong code is
 *      `wrong`, the next `locked`; user administration with the actor; a storm = one mail; a page
 *      that throws = 500 as before plus one mail;
 *   H. the real stack, member: link, remembered device, wrong codes, held-back login mail;
 *   I. the screen: filters, searches, nothing from outside as HTML, ADMIN only.
 *
 * Run: php tests/access-log.php
 */

use Z77\Core\Config\AuthRole;
use Z77\Core\Config\Config;
use Z77\Core\DI;
use Z77\Core\Http\Request;
use Z77\Core\Libraries\CacheManager;
use Z77\Core\Services\ModuleManager;
use Z77\Module\Api\Services\ApiAccessNames;
use Z77\Module\Api\Services\ApiAppUsers;
use Z77\Module\Backend\Ui\System\AccessLogNames;
use Z77\Module\Member\Services\MemberAccessNames;
use Z77\Persistence\Resolver\DataSourceResolver;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Alert\AccessAlarm;
use Z77\Shared\Alert\ErrorAlarm;
use Z77\Shared\Auth\AccessLog;
use Z77\Shared\Auth\Totp;
use Z77\Shared\Auth\TotpVault;
use Z77\Shared\Entities\BackendUser;
use Z77\Shared\Mail\EmailMessage;

$root = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($root . '/vendor/autoload.php')) {
    fwrite(STDERR, "access-log: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-access-log-' . getmypid() . '-' . bin2hex(random_bytes(3));
mkdir($base . '/data/framework/member', 0777, true);
define('ABS_BASE_PATH', $base);
date_default_timezone_set('Europe/Zurich');

require $root . '/vendor/autoload.php';
require_once __DIR__ . '/../packages/kernel/core/src/autoload/prod/php/Helper.php';
require_once __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/real-flow-server.php';

// The monorepo autoloader maps neither module-api nor module-member.
spl_autoload_register(static function (string $class): void {
    foreach (['Z77\\Module\\Api\\' => '/../packages/module-api/src/', 'Z77\\Module\\Member\\' => '/../packages/module-member/src/'] as $prefix => $dir) {
        if (!str_starts_with($class, $prefix)) {
            continue;
        }
        $file = __DIR__ . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? " — {$got}" : '') . "\n"; }
}

function rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        @unlink($dir);
        return;
    }
    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            rrmdir($dir . '/' . $entry);
        }
    }
    @rmdir($dir);
}
register_shutdown_function(static function () use ($base): void {
    rrmdir($base);
});

/** @return list<array<string, mixed>> the lines of one monthly file */
$lines = static function (string $kind, string $month, ?string $dir = null) use ($base): array {
    $file = ($dir ?? $base) . "/logs/{$kind}-{$month}.jsonl";
    clearstatcache();

    return is_file($file) ? array_map(static fn(string $l): array => (array) json_decode($l, true), file($file, FILE_IGNORE_NEW_LINES)) : [];
};
$errorLog = $base . '/error.log';
ini_set('error_log', $errorLog);
ini_set('log_errors', '1');

// ── the container: one request, whose address the checks change ─────────────
DI::getInstance(true)->set('CacheManager', CacheManager::class, true);
$uem = new UnifiedEntityManager(new DataSourceResolver(['file' => 'File']));
DI::getInstance()->set('UnifiedEntityManager', $uem, true);
$request = (new ReflectionClass(Request::class))->newInstanceWithoutConstructor();
DI::getInstance()->set('Request', $request, true);
$from = static function (string $ip): void {
    $_SERVER['REMOTE_ADDR'] = $ip;
};
$_SERVER['HTTP_USER_AGENT']      = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/130.0 Safari/537.36';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '9.9.9.9';
$now = strtotime('2026-12-15 10:00:05'); // just after a full hour: the counters' windows are fixed clock hours

echo "A. The line\n";
$from('203.0.113.1');
AccessLog::write('login', AccessLog::BACKEND, 1, 'anna', 'password', now: $now);
AccessLog::write('login.refused', AccessLog::BACKEND, detail: 'unknown-user', now: $now);
$ok = $lines('access', '2026-12');
$no = $lines('access-refused', '2026-12');
check('A1 the fields, in this order and no other', array_keys($ok[0] ?? []) === ['at', 'event', 'realm', 'user', 'name', 'actor', 'detail', 'ip', 'device'], json_encode($ok));
check('A2 time, user, name, method, the connection\'s address (no header), the device in two words',
    ($ok[0]['at'] ?? '') === date('c', $now) && $ok[0]['user'] === 1 && $ok[0]['name'] === 'anna' && $ok[0]['detail'] === 'password'
    && $ok[0]['ip'] === '203.0.113.1' && $ok[0]['device'] === 'Chrome auf Windows' && $ok[0]['actor'] === null, json_encode($ok[0] ?? null));
check('A3 two files: the refused one holds the refusal, the other does not', count($ok) === 1 && count($no) === 1 && $no[0]['event'] === 'login.refused' && $no[0]['user'] === null);

echo "B. The bounds\n";
$refused = static fn(): int => count($lines('access-refused', '2026-12'));
$n = $refused();
for ($i = 0; $i < 5; $i++) {
    AccessLog::write('login.refused', AccessLog::BACKEND, detail: 'throttled', now: $now);
}
check('B1 nothing was judged: one line per address and hour', $refused() - $n === 1, (string) ($refused() - $n));
$from('203.0.113.2');
AccessLog::write('login.refused', AccessLog::BACKEND, detail: 'throttled', now: $now);
AccessLog::write('login.refused', AccessLog::MEMBER, detail: 'throttled', now: $now);
AccessLog::write('login.refused', AccessLog::BACKEND, detail: 'throttled', now: $now + 3600);
check('B2 ...another address, another door, the next hour: a line each', $refused() - $n === 4, (string) ($refused() - $n));
$n = $refused();
for ($i = 0; $i < 12; $i++) {
    AccessLog::write('code.refused', AccessLog::BACKEND, 1, 'anna', 'wrong', now: $now);
}
check('B3 a judged guess is never dropped per address', $refused() - $n === 12, (string) ($refused() - $n));
$n = $refused();
for ($i = 0; $i < AccessLog::REFUSED_PER_HOUR + 30; $i++) {
    AccessLog::write('login.refused', AccessLog::APP, detail: 'code', now: $now);
}
$app = array_column(array_slice($lines('access-refused', '2026-12'), $n), 'event');
check('B4 the limit per realm and hour, then ONE line that says so', count($app) === AccessLog::REFUSED_PER_HOUR + 1
    && count(array_keys($app, 'log.capped', true)) === 1 && end($app) === 'log.capped', (string) count($app));
$n = $refused();
AccessLog::write('login.refused', AccessLog::MEMBER, detail: 'code', now: $now);
AccessLog::write('login.refused', AccessLog::APP, detail: 'code', now: $now + 3600);
check('B5 another realm and the next hour are written', $refused() - $n === 2, (string) ($refused() - $n));
$n = count($lines('access', '2026-12'));
AccessLog::write('login', AccessLog::APP, 4, detail: 'code', now: $now);
check('B6 a sign-in is never bounded', count($lines('access', '2026-12')) === $n + 1);
rename($base . '/var', $base . '/var-aside');
file_put_contents($base . '/var', 'a file where the counter directory belongs');
$n = $refused();
AccessLog::write('login.refused', AccessLog::BACKEND, detail: 'throttled', now: $now);
check('B7 no counter: the line is written', $refused() === $n + 1);
unlink($base . '/var');
rename($base . '/var-aside', $base . '/var');

echo "C. The files\n";
rrmdir($base . '/logs');
mkdir($base . '/logs');
foreach (['access-2025-11', 'access-2025-12', 'access-refused-2025-10', 'access-refused-2026-01', 'member-2019-01', 'access-old'] as $old) {
    file_put_contents($base . "/logs/{$old}.jsonl", "{}\n");
}
AccessLog::write('login', AccessLog::BACKEND, 1, 'anna', 'password', now: $now);
$left = array_map(static fn(string $f): string => basename($f, '.jsonl'), glob($base . '/logs/*.jsonl'));
sort($left);
check('C1 the first write of a month deletes both kinds past a year, by the file\'s month, and no other file',
    $left === ['access-2025-12', 'access-2026-12', 'access-old', 'access-refused-2026-01', 'member-2019-01'], implode(' ', $left));
rrmdir($base . '/logs');
AccessLog::write('login', AccessLog::BACKEND, 1, 'anna', 'password', now: $now);
AccessLog::write('login.refused', AccessLog::BACKEND, detail: 'unknown-user', now: $now + 1);
file_put_contents($base . '/logs/access-2026-12.jsonl', "half a li\n[]\n", FILE_APPEND);
$recent = AccessLog::recent();
check('C2 read: both kinds merged, newest first, a broken line skipped, nothing cut',
    array_column($recent['rows'], 'event') === ['login.refused', 'login'] && $recent['cut'] === false && $recent['rows'][0]['time'] === $now + 1, json_encode($recent));
$one = json_encode(['at' => '2026-11-03T10:00:00+01:00', 'event' => 'login', 'realm' => 'backend', 'user' => 1, 'name' => 'anna', 'detail' => str_repeat('x', 200)]) . "\n";
file_put_contents($base . '/logs/access-2026-11.jsonl', str_repeat($one, intdiv(AccessLog::TAIL_BYTES, strlen($one)) + 500));
$recent = AccessLog::recent();
check('C3 a big file: only the tail is read, and `cut` says so; the other kind keeps its own budget',
    $recent['cut'] === true && count($recent['rows']) > 1000 && count($recent['rows']) <= intdiv(AccessLog::TAIL_BYTES, strlen($one)) + 2
    && $recent['rows'][0]['event'] === 'login.refused', (string) count($recent['rows']));
unset($recent);
rrmdir($base . '/logs');
file_put_contents($base . '/logs', 'a file where the folder belongs');
$empty = null;
try {
    AccessLog::write('login', AccessLog::BACKEND, 1, 'anna');
    AccessLog::write('login.refused', AccessLog::BACKEND, detail: 'unknown-user');
    $empty = AccessLog::recent();
} catch (Throwable) {
    // $empty stays null
}
check('C4 an unusable folder: nothing thrown, the list is empty', $empty === ['rows' => [], 'cut' => false]);
unlink($base . '/logs');

echo "D. The alarms\n";
rrmdir($base . '/var'); // every counter starts at zero
$mailer = new class {
    /** @var list<EmailMessage> */
    public array $sent = [];
    /** @var list<string> */
    public array $to = ['betrieb@example.ch'];
    public bool $broken = false;

    public function formRecipients(string $key): array
    {
        return ['to' => in_array($key, ['accessAlarm', 'errorAlarm'], true) ? $this->to : [], 'cc' => []];
    }

    public function send(EmailMessage $mail): void
    {
        if ($this->broken) {
            throw new RuntimeException('smtp down');
        }
        $this->sent[] = $mail;
    }
};
DI::getInstance()->set('EmailService', static fn() => $mailer, true);
DI::getInstance()->set('ConfigManager', static fn() => new class {
    public function getBaseConfig(mixed ...$args): Config
    {
        return new Config(['installationName' => 'Testfirma']);
    }
}, true);
$refuse = static function (int $times, string $realm, int $at): void {
    for ($i = 0; $i < $times; $i++) {
        AccessLog::write('login.refused', $realm, detail: 'throttled', now: $at);
    }
};
$refuse(AccessAlarm::THRESHOLD - 1, AccessLog::BACKEND, $now);
check('D1 below the threshold: no mail', $mailer->sent === []);
$refuse(1, AccessLog::BACKEND, $now);
check('D2 the threshold: one mail, also for attempts the log left out', count($mailer->sent) === 1, (string) count($mailer->sent));
check('D3 ...subject with the installation, to the operator', $mailer->sent !== []
    && $mailer->sent[0]->getSubject() === 'Viele abgewiesene Anmeldungen — Testfirma' && $mailer->sent[0]->getTo() === 'betrieb@example.ch');
$refuse(40, AccessLog::BACKEND, $now);
$refuse(40, AccessLog::BACKEND, $now + 3600);
check('D4 ...then quiet', count($mailer->sent) === 1, (string) count($mailer->sent));
$refuse(AccessAlarm::THRESHOLD, AccessLog::MEMBER, $now);
check('D5 ...but each realm on its own', count($mailer->sent) === 2, (string) count($mailer->sent));
$refuse(AccessAlarm::THRESHOLD, AccessLog::BACKEND, $now + AccessAlarm::QUIET_SECONDS + 3600);
check('D6 ...and again after the quiet time', count($mailer->sent) === 3, (string) count($mailer->sent));
AccessLog::write('device.reused', AccessLog::BACKEND, 1, 'anna', now: $now);
check('D7 a reused device: at once, without the person', count($mailer->sent) === 4
    && str_starts_with($mailer->sent[3]->getSubject(), 'Gemerktes Gerät möglicherweise kopiert') && !str_contains((string) json_encode($mailer->sent[3]->getContext()), 'anna'));

$mailer->sent = [];
$boom = static fn(): Throwable => new RuntimeException('GEHEIM a@b.ch');
(new ReflectionProperty(Request::class, 'rawRequestUri'))->setValue($request, '/stats/report/0123456789abcdef0123456789abcdef/wer%40firma.ch/liste?token=GEHEIM');
ErrorAlarm::raise($boom());
ErrorAlarm::raise($boom());
$mail = $mailer->sent[0] ?? null;
$ctx  = $mail !== null ? (string) json_encode([$mail->getSubject(), $mail->getContext()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '';
check('D8 an error: one mail for the same file and line', count($mailer->sent) === 1, (string) count($mailer->sent));
check('D9 ...class and place, never the message, the query, a token or an address', str_contains($ctx, 'RuntimeException') && str_contains($ctx, 'access-log.php:')
    && str_contains($ctx, '/stats/report/…/…/liste') && !str_contains($ctx, 'GEHEIM') && !str_contains($ctx, '0123456789abcdef') && !str_contains($ctx, 'firma.ch'), $ctx);
for ($line = 1; $line <= 25; $line++) {
    ErrorAlarm::raiseFatal(['file' => $base . '/src/Ding.php', 'line' => $line]);
}
// A full clock hour may pass inside the loop: then the count starts again once.
check('D10 many places: at most the hour\'s number', count($mailer->sent) >= ErrorAlarm::MAILS_PER_HOUR && count($mailer->sent) <= 2 * ErrorAlarm::MAILS_PER_HOUR, (string) count($mailer->sent));
rrmdir($base . '/var');
$mailer->sent   = [];
$mailer->broken = true;
$threw          = false;
try {
    ErrorAlarm::raise($boom());
    $refuse(AccessAlarm::THRESHOLD, AccessLog::APP, $now);
} catch (Throwable) {
    $threw = true;
}
check('D11 a failing mail server: nothing thrown, a line in the error log', !$threw && str_contains((string) @file_get_contents($errorLog), 'smtp down'));
rrmdir($base . '/var');
$mailer->broken = false;
$mailer->to     = [];
ErrorAlarm::raise($boom());
$refuse(AccessAlarm::THRESHOLD, AccessLog::APP, $now);
check('D12 nobody named: nobody told', $mailer->sent === []);
$shipped = (require __DIR__ . '/../packages/kernel/shared/src/Config/emailConfig.inc.php')['forms'];
check('D13 both entries ship with nobody named, recipients only', ($shipped[AccessAlarm::FORM_KEY]['to'] ?? null) === '' && ($shipped[ErrorAlarm::FORM_KEY]['to'] ?? null) === ''
    && $shipped[AccessAlarm::FORM_KEY]['recipientsOnly'] === true && $shipped[ErrorAlarm::FORM_KEY]['recipientsOnly'] === true);

echo "E. Names\n";
$person = static function (string $username, string $name, array $roles) use ($uem): BackendUser {
    $user = new BackendUser();
    $user->setUsername($username);
    $user->setName($name);
    $user->setRoles($roles);
    $uem->persist($user);
    $uem->flush();

    return $user;
};
$chef  = $person('chef', 'Chef Admin', [AuthRole::ADMIN]);
$peter = $person('peter', 'Peter Muster', [AuthRole::EDITOR]);
file_put_contents($base . '/data/framework/member/accounts.json', json_encode([
    ['id' => 'm1', 'email' => 'web@example.ch', 'first_name' => 'Web', 'last_name' => 'Kunde', 'state' => 'active', 'roles' => ['customer']],
]));
$modules = static fn(array $configs): ModuleManager => new class($configs) extends ModuleManager {
    public function __construct(private array $fake) {} // parent boot deliberately skipped
    public function getModuleKeys(): array { return array_keys($this->fake); }
    public function getModuleConfig(string $moduleKey): ?Config { return new Config($this->fake[$moduleKey] ?? []); }
    public function getConfigExtensions(string $moduleKey, string $configKey): array { return []; }
};
$users = $uem->getRepository(BackendUser::class);
$all   = $modules([
    'api'    => ['accessLogNames' => ['app' => ApiAccessNames::class], 'apiDeviceScopes' => []],
    'member' => ['accessLogNames' => ['member' => MemberAccessNames::class]],
]);
$names = new AccessLogNames($all, $users);
check('E1 the name the line carries wins', $names->user(['realm' => 'backend', 'user' => 1, 'name' => 'frueher']) === 'frueher');
check('E2 a member by the id', $names->user(['realm' => 'member', 'user' => 'm1', 'name' => null]) === 'Web Kunde', $names->user(['realm' => 'member', 'user' => 'm1']));
check('E3 an account that is gone', $names->user(['realm' => 'member', 'user' => 'weg']) === 'Mitglied weg (gelöscht)' && $names->user(['realm' => 'app', 'user' => 99]) === 'App-Benutzer 99 (gelöscht)');
check('E4 nobody known', $names->user(['realm' => 'backend', 'user' => null, 'name' => null]) === '');
$none = new AccessLogNames($modules(['backend' => []]), $users);
check('E5 nobody to ask: the id, and no claim that it was deleted', $none->user(['realm' => 'member', 'user' => 'm1']) === 'Mitglied m1');
$bad = new AccessLogNames($modules(['member' => ['accessLogNames' => ['member' => stdClass::class]]]), $users);
check('E6 a wrong declaration: the list stays readable', $bad->user(['realm' => 'member', 'user' => 'm1']) === 'Mitglied m1');

echo "F. The app's people\n";
rrmdir($base . '/logs');
DI::getInstance()->set('ModuleManager', static fn() => $all, true);
$appUsers = new ApiAppUsers();
$appUser  = $appUsers->create((int) $chef->getId(), 'peter@example.ch', 'backend', (string) $peter->getId(), []);
$appUsers->deactivate((int) $chef->getId(), (int) $appUser->getId());
$appUsers->reactivate((int) $chef->getId(), (int) $appUser->getId());
$rows = $lines('access', date('Y-m'));
check('F1 created, off, on — with the app user and the backend user who did it', array_column($rows, 'event') === ['user.created', 'user.off', 'user.on']
    && array_unique(array_column($rows, 'user')) == [$appUser->getId()] && array_unique(array_column($rows, 'actor')) == [$chef->getId()], json_encode($rows));
check('F2 no address in a line', $rows !== [] && !str_contains((string) json_encode($rows), '@'));
check('F3 the list finds both names', $names->user($rows[0] ?? []) === 'Peter Muster' && $names->actor($rows[0] ?? []) === 'chef');

echo "G. The real stack, backend\n";
$pw     = 'Passwort-Sehr-Lang-1';
$hash   = password_hash($pw, PASSWORD_BCRYPT, ['cost' => 4]);
$secret = Totp::generateSecret();
$vault  = new TotpVault($base . '/site-totp.key');
$site   = $base . '/site';
realFlowSite($site, $root, [
    ['id' => 1, 'username' => 'anna', 'name' => 'Anna', 'email' => 'anna@example.ch', 'password_hash' => $hash, 'roles' => ['superUser'], 'sort_key' => 0],
    ['id' => 2, 'username' => 'max', 'name' => 'Max', 'email' => 'max@example.ch', 'password_hash' => $hash, 'roles' => ['admin'], 'sort_key' => 1, 'totp_secret' => $vault->encrypt($secret), 'totp_activated_at' => date('c')],
    ['id' => 3, 'username' => 'eva', 'name' => 'Eva', 'email' => 'eva@example.ch', 'password_hash' => $hash, 'roles' => ['editor'], 'sort_key' => 2],
]);
copy($base . '/site-totp.key', $site . '/data/framework/auth/totp.key');
realFlowAddMember($site, $root, ['loginRequestsPerHourPerIp' => 2, 'loginRequestsPerHour' => 50]);
// The operator's address, and a list partial that fails on demand: both from a project-side folder.
mkdir($site . '/shared-override/src/Config', 0777, true);
mkdir($site . '/shared-override/res/view/templates/partials', 0777, true);
file_put_contents($site . '/shared-override/src/Config/emailConfig.inc.php', '<?php $c = require ' . var_export($root . '/packages/kernel/shared/src/Config/emailConfig.inc.php', true)
    . "; \$c['forms']['accessAlarm']['to'] = \$c['forms']['errorAlarm']['to'] = 'betrieb@example.ch'; return \$c;");
file_put_contents($site . '/shared-override/res/view/templates/partials/listFind.tpl.php', '<?php if (is_file(' . var_export($site . '/fail', true) . ")) { throw new RuntimeException('GEHEIM a@b.ch'); } require "
    . var_export($root . '/packages/kernel/shared/res/view/templates/partials/listFind.tpl.php', true) . ';');
$finder = (string) file_get_contents($site . '/config/fileFinder.inc.php');
file_put_contents($site . '/config/fileFinder.inc.php', str_replace("\$entry('kernel/shared')", "array_merge_recursive(['sourcePaths' => [ABS_BASE_PATH . '/shared-override']], \$entry('kernel/shared'))", $finder));

$serverLog = $base . '/server.log';
$port      = realFlowServer($site, $base . '/sessions', $serverLog);
$month     = date('Y-m');
$siteLines = static fn(string $kind): array => $lines($kind, $month, $site);
$last      = static fn(string $kind): array => (array_slice($siteLines($kind), -1)[0] ?? []) + ['event' => '', 'realm' => '', 'user' => null, 'name' => null, 'detail' => null, 'actor' => null];
$mails     = static function (string $subject) use ($site): array {
    $found = [];
    foreach (glob($site . '/data/framework/mail/outbox/*.eml') ?: [] as $file) {
        $mail = (string) file_get_contents($file);
        if (preg_match('/^Subject:(.*(?:\r?\n[ \t].*)*)/m', $mail, $m) && str_contains(mb_decode_mimeheader(trim($m[1])), $subject)) {
            $found[] = quoted_printable_decode($mail);
        }
    }

    return $found;
};
$login = static function (RealFlowBrowser $b, string $user, string $password): array {
    return $b->go('/backend/system/login/login', ['csrf_token' => $b->pageToken('/login'), 'username' => $user, 'password' => $password]);
};
$list = '/backend/system/access-log/list';

$b = new RealFlowBrowser($port);
$login($b, 'anna', 'falsch-geheim');
$row = $last('access-refused');
check('G1 a wrong password: the user, the reason', [$row['event'], $row['user'], $row['name'], $row['detail']] === ['login.refused', 1, 'anna', 'password'], json_encode($row));
$login($b, 'MeinPasswortImFalschenFeld', 'x');
$row = $last('access-refused');
check('G2 an unknown user: the typed text is nowhere', $row['detail'] === 'unknown-user' && $row['user'] === null && $row['name'] === null
    && !str_contains((string) file_get_contents($site . "/logs/access-refused-{$month}.jsonl"), 'MeinPasswort'), json_encode($row));
$r   = $login($b, 'anna', $pw);
$row = $last('access');
check('G3 the sign-in', in_array($r[0], [302, 303], true) && [$row['event'], $row['name'], $row['detail']] === ['login', 'anna', 'password'], $r[0] . ' ' . json_encode($row));

$m = new RealFlowBrowser($port);
$login($m, 'max', $pw);
$row = $last('access');
check('G4 with a second factor: first «pending», no «login»', [$row['event'], $row['name']] === ['login.pending', 'max'], json_encode($row));
$n = count($siteLines('access-refused'));
for ($i = 0; $i < 7; $i++) {
    $m->go('/backend/system/login/code', ['csrf_token' => $m->pageToken('/backend/system/login/code'), 'code' => '000000']);
}
$codes = array_column(array_slice($siteLines('access-refused'), $n), 'detail');
check('G5 five judged guesses are five lines, the fifth is not hidden as «locked»; after that one line', $codes === ['wrong', 'wrong', 'wrong', 'wrong', 'wrong', 'locked'], implode(',', $codes));

$token = $b->pageToken('/backend/system/backend-user/list');
$b->fetchPost('/backend/system/backend-user/add', ['username' => 'neu', 'name' => 'Neu', 'email' => 'neu@example.ch', 'password' => 'Noch-Ein-Langes-9', 'roles' => ['editor']], $token);
$row = $last('access');
check('G6 a new backend user: who, which roles, by whom', [$row['event'], $row['name'], $row['detail'], $row['actor']] === ['user.created', 'neu', 'editor', 1], json_encode($row));
$b->go('/backend/system/login/logout', ['csrf_token' => $token]);
$row = $last('access');
check('G7 the logout', [$row['event'], $row['user']] === ['logout', 1], json_encode($row));
$stored = (string) @file_get_contents($site . "/logs/access-{$month}.jsonl") . @file_get_contents($site . "/logs/access-refused-{$month}.jsonl");
check('G8 no password, address or code in the two files', $stored !== '' && !str_contains($stored, $pw) && !str_contains($stored, 'falsch-geheim') && !str_contains($stored, '@') && !str_contains($stored, '000000'));

// Signed in BEFORE the storm: after it this address is held by the login throttle.
$login($b, 'anna', $pw);
$e = new RealFlowBrowser($port);
$login($e, 'eva', $pw);
$evaIn = $last('access')['name'] === 'eva';
for ($i = 0; $i < AccessAlarm::THRESHOLD * 2; $i++) { // twice: a full clock hour may pass in between
    $login(new RealFlowBrowser($port), 'anna' . $i, 'falsch');
}
$found = $mails('Viele abgewiesene Anmeldungen');
check('G9 a storm: exactly one mail, to the operator, without the visitor\'s address', count($found) === 1 && str_contains($found[0], 'betrieb@example.ch') && !str_contains($found[0], '127.0.0.1'), (string) count($found));

$before = $b->go($list)[0];
file_put_contents($site . '/fail', '1');
$r1 = $b->go($list . '?f_user=GEHEIM')[0];
$r2 = $b->go($list)[0];
unlink($site . '/fail');
$found = $mails('Fehler 500');
check('G10 a page that throws: 500 as before, one mail for the two', [$before, $r1, $r2, count($found)] === [200, 500, 500, 1], "{$before} {$r1} {$r2} " . count($found));
check('G11 ...with the class, without message and query', $found !== [] && str_contains($found[0], 'RuntimeException') && !str_contains($found[0], 'GEHEIM'));

echo "H. The real stack, member\n";
$memberVault = new TotpVault($site . '/data/framework/member/totp.key');
file_put_contents($site . '/data/framework/member/accounts.json', json_encode([
    ['id' => 'acc-web', 'email' => 'web@example.ch', 'first_name' => 'Web', 'last_name' => 'Kunde', 'state' => 'active', 'roles' => ['customer'], 'totp_secret' => $memberVault->encrypt($secret), 'totp_activated_at' => date('c')],
    ['id' => 'acc-set', 'email' => 'setup@example.ch', 'first_name' => 'Setup', 'state' => 'active', 'roles' => ['customer'],
        'device_keys' => [['id' => 'k1', 'key_hash' => hash('sha256', 'device-secret'), 'label' => 'x', 'created_at' => date('c'), 'last_used_at' => date('c'), 'valid_until' => date('c', time() + 9999)]]],
]));
$tokenFile = $site . '/data/framework/member/tokens.json';
$redeem    = static function (string $account) use ($port, $tokenFile): RealFlowBrowser {
    static $id = 100;
    $plain  = bin2hex(random_bytes(16));
    $rows   = is_file($tokenFile) ? (array) json_decode((string) file_get_contents($tokenFile), true) : [];
    $rows[] = ['id' => ++$id, 'token_hash' => hash('sha256', $plain), 'account_ref' => $account, 'purpose' => 'login', 'valid_until' => date('c', time() + 600), 'used_at' => null];
    file_put_contents($tokenFile, json_encode($rows));
    $browser = new RealFlowBrowser($port);
    $token   = $browser->pageToken('/member/main/login/redeem?token=' . $plain);
    $browser->go('/member/main/login/redeem', ['csrf_token' => $token, 'token' => $plain, 'decision' => 'here']);

    return $browser;
};
$redeem('acc-set');
$row = $last('access');
check('H1 the link: the id, no name in the file', [$row['event'], $row['realm'], $row['user'], $row['name'], $row['detail']] === ['login', 'member', 'acc-set', null, 'redeem'], json_encode($row));
$d = new RealFlowBrowser($port);
$d->cookies['z77_member_device'] = 'acc-set.k1.device-secret';
$d->go('/member/main/profile');
$row = $last('access');
check('H2 a remembered device is a sign-in too', [$row['event'], $row['user'], $row['detail']] === ['login', 'acc-set', 'remembered'], json_encode($row));
$w = $redeem('acc-web');
$n = count($siteLines('access-refused'));
for ($i = 0; $i < 6; $i++) {
    $w->go('/member/main/login/totp', ['csrf_token' => $w->pageToken('/member/main/login/totp'), 'code' => '000000']);
}
$codes = array_column(array_slice($siteLines('access-refused'), $n), 'detail');
check('H3 five wrong codes, then locked', $codes === ['wrong', 'wrong', 'wrong', 'wrong', 'wrong', 'locked'], implode(',', $codes));
$waiting = [];
for ($i = 0; $i < 5; $i++) { // the limit is 2: one too many on at least one side of a full clock hour
    $v = new RealFlowBrowser($port);
    $waiting[] = [$v, $v->pageToken('/member/main/login')];
}
sleep(4); // the form's own minimum time
$n = count($siteLines('access-refused'));
foreach ($waiting as $i => [$v, $formToken]) {
    $v->go('/member/main/login', ['csrf_token' => $formToken, 'email' => "erfunden{$i}@example.ch", 'website' => '', 'fax' => '']);
}
$held = array_slice($siteLines('access-refused'), $n);
check('H4 a held-back login mail: one line, without the address typed', count($held) >= 1 && count($held) <= 2 && $held[0]['realm'] === 'member' && $held[0]['detail'] === 'throttled'
    && !str_contains((string) json_encode($held), 'erfunden'), json_encode($held));

echo "I. The screen\n";
file_put_contents($site . "/logs/access-{$month}.jsonl", json_encode(['at' => date('c'), 'event' => 'login', 'realm' => 'backend', 'user' => 9, 'name' => '<b>x</b>', 'actor' => null, 'detail' => '<i>y</i>', 'ip' => '10.0.0.9', 'device' => '<u>z</u>']) . "\n", FILE_APPEND);
$total = static fn(string $query): int => preg_match('/be-list__section-badge"[^>]*>(\d+)/', $b->go($list . $query)[2], $m) ? (int) $m[1] : -1;
[$status, , $html] = $b->go($list);
$raw = array_filter(['<b>x</b>', '<i>y</i>', '<u>z</u>'], static fn(string $tag): bool => str_contains($html, $tag));
check('I1 the list answers, nothing from outside is HTML', $status === 200 && str_contains($html, '&lt;b&gt;x&lt;/b&gt;') && $raw === [], $status . ' ' . implode(' ', $raw));
$sum = [$total(''), $total('?result=ok'), $total('?result=refused')];
check('I2 «Ergebnis» splits the whole', $sum === [count($siteLines('access')) + count($siteLines('access-refused')), count($siteLines('access')), count($siteLines('access-refused'))], implode(' ', $sum));
$realms = array_column(array_merge($siteLines('access'), $siteLines('access-refused')), 'realm');
check('I3 «Bereich»', $total('?realm=member') === count(array_keys($realms, 'member', true)), $total('?realm=member') . ' of ' . count($realms));
$hits = [$total('?f_user=web+kunde'), $total('?f_detail=falscher+code'), $total('?f_ip=10.0.0.9')];
check('I4 the search finds what the row shows: a member by name, the German word, the address', $hits === [6, 10, 1], implode(' ', $hits));
check('I5 an order in the address changes nothing, a page past the end answers', $b->go($list . '?sort=at&dir=asc&page=999')[0] === 200);
check('I6 the words are German, the raw event names stay out', str_contains($html, 'Anmeldung abgewiesen') && !str_contains($html, 'login.refused'));
$r = $e->go($list);
check('I7 an editor is signed in and does not see the log', $evaIn && !str_contains($r[2], 'access-log-find-list'), ($evaIn ? '' : 'not signed in ') . $r[0]);

echo "J. Service › Logs, the download\n";
@mkdir($site . '/logs/stats', 0777, true);
@mkdir($site . '/logs/kibot', 0777, true);
file_put_contents($site . '/logs/stats/2026-12-15.jsonl', 'roh');
file_put_contents($site . '/logs/kibot/kibot-api-error.log', "Zeile <b>1</b>\n");
file_put_contents($site . '/logs/.htaccess', 'Require all denied');
$logs = '/backend/service/log-file/';
$page = $b->go($logs . 'list');
check('J1 the list: the files and one level below, no statistics, no other file', $page[0] === 200 && str_contains($page[2], "access-{$month}.jsonl") && str_contains($page[2], 'kibot/kibot-api-error.log')
    && !str_contains($page[2], 'stats/') && !str_contains($page[2], 'htaccess'), (string) $page[0]);
$r = $b->go($logs . 'download?file=kibot%2Fkibot-api-error.log');
check('J2 a file comes whole, as an attachment', $r[0] === 200 && $r[2] === "Zeile <b>1</b>\n" && str_contains(json_encode($r[1], JSON_UNESCAPED_SLASHES), 'attachment'), $r[0] . ' ' . json_encode($r[1]));
$leaks = [];
foreach (['../config/fileFinder.inc.php', '..%2Fdata%2Fframework%2Fauth%2FbackendUsers.json', 'stats%2F2026-12-15.jsonl', '.htaccess', 'kibot%2F..%2F..%2Fconfig%2FfileFinder.inc.php', ''] as $name) {
    $r = $b->go($logs . 'download?file=' . $name);
    if (!str_contains($r[2], 'Datei nicht gefunden')) {
        $leaks[] = $name;
    }
}
$r = $b->go($logs . 'download?file[]=x');
check('J3 nothing outside the list: no path, no statistics, no array', $leaks === [] && str_contains($r[2], 'Datei nicht gefunden'), implode(' ', $leaks));
$r = $e->go($logs . 'download?file=access-' . $month . '.jsonl');
check('J4 an editor gets no file', $evaIn && !str_contains($r[2], '"realm"'), (string) $r[0]);
$noise = (string) file_get_contents($serverLog);
check('I8 no warning of the new classes in the server log', !preg_match('/PHP (Warning|Notice|Deprecated|Parse error).*(AccessLog|AccessAlarm|ErrorAlarm|AfterResponse|LogFile)/', $noise));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
