<?php

/**
 * Geo-guard harness (CLI) — the country gate and the form log inside
 * PublicFormHandler, against a real file store and a real (hand-built) MMDB.
 *
 * What is load-bearing here:
 *
 *   - the GATE POSITION: after the bot trap, before validation — a bot wins
 *     over the country rule, a blocked country wins over a validation error;
 *   - visible vs. silent: the default shows the send error (a customer must
 *     be able to notice), silent behaves like the bot path (PRG, no signal);
 *   - FAIL OPEN in every unknown state: empty list, unknown IP, no database;
 *   - ONE ip read and ONE lookup per submit, shared by gate and log line —
 *     verified by swapping REMOTE_ADDR mid-dispatch and asserting the line
 *     still carries the original;
 *   - the log line: guard off → no line; guard on → a line for EVERY outcome,
 *     with the country even while the blocklist is empty (the evidence a
 *     block is later decided from), `identity` only where the definition
 *     opts in, `extra` and the flow's note() riding along;
 *   - the log stays BOUNDED (FORM-LOG-BOUND-001): the identity cut to 254,
 *     10 lines per address and hour (then only a counter), recent() reads
 *     the tail only;
 *   - the list «Protokoll» of the backend (FormLogListing): every line it read
 *     is reachable by search, sort and pages; nothing personal is shown that
 *     has no column;
 *   - a hostile MMDB never takes the worker down (GEOIP-DECODE-BOUND-001):
 *     a pointer cycle, nesting beyond the depth limit, a giant map — the
 *     lookup answers null.
 *
 * The MMDB fixture is built by hand (IPv4-only, record_size 24): a chain of
 * tree nodes per /32 entry, the 16-byte gap, one country record per ISO code,
 * the magic marker, and a metadata map. MmdbReader is the integrity check of
 * the update job, so the fixture doubles as a reader test.
 *
 * Run: php tests/form-geo-guard.php
 * Uses a throwaway data directory in the system temp; removed on success.
 */

$work = sys_get_temp_dir() . '/z77-form-geo-guard-' . getmypid();
@mkdir($work . '/data/framework/forms', 0777, true);
define('ABS_BASE_PATH', $work);

// Minimal PSR-4 autoloader over the packages — the harnesses run without a
// composer install (see tests/country-blocklist.php).
spl_autoload_register(static function (string $class): void {
    $map = [
        'Z77\\Core\\'        => __DIR__ . '/../packages/kernel/core/src/',
        'Z77\\Shared\\'      => __DIR__ . '/../packages/kernel/shared/src/',
        'Z77\\Persistence\\' => __DIR__ . '/../packages/kernel/persistence/src/',
        'Z77\\Module\\Backend\\' => __DIR__ . '/../packages/module-backend/src/',
    ];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

use Z77\Core\DI;
use Z77\Core\Libraries\CacheManager;
use Z77\Core\Session\SessionManager;
use Z77\Shared\Forms\CountryBlocklist;
use Z77\Shared\Forms\FormDefinition;
use Z77\Shared\Forms\FormLog;
use Z77\Shared\Forms\PublicFormHandler;
use Z77\Shared\GeoIp\CountryLookup;
use Z77\Shared\Paging\Paging;
use Z77\Module\Backend\Ui\Service\FormLogListing;

// ── DI doubles ──────────────────────────────────────────────────────────────

class FakeRequest
{
    public array $post = [];
    public function isReadMethod(): bool { return false; }
    public function getPostParameters(): array { return $this->post; }
    public function getPostParameter(string $key): mixed { return $this->post[$key] ?? null; }
    // viewContext() derives the blur-check URL from the current route.
    public function getModule(): string { return 'test'; }
    public function getGroup(): string { return 'main'; }
    public function getController(): string { return 'form'; }
    // The handler reads the client address through Request (Rule 4), as the real one does:
    // REMOTE_ADDR, nothing else — so the sections below still steer it through $_SERVER.
    public function getClientIp(): ?string
    {
        $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        return $ip === '' ? null : $ip;
    }
}

class FakeCsrf
{
    public bool $ok = true;
    public function validate(string $token): bool { return $this->ok; }
    public function getToken(): string { return 'tok-log'; }
}

// The helper of the same name (Helper.php) needs the routing services; this double only
// proves that the blur-check URL goes through it (TRANS-CHECK-URL-001).
function localizedUrl(string $canonicalUrl, ?string $language = null): string
{
    return '/fr' . $canonicalUrl;
}

class FakeTranslator
{
    public function t(string $key): string { return $key; }
}

$request = new FakeRequest();
$csrf    = new FakeCsrf();

DI::getInstance()->set('CacheManager', new CacheManager(), true);
DI::getInstance()->set('SessionManager', new SessionManager(), true); // CLI: no real session
DI::getInstance()->set('Request', $request, true);
DI::getInstance()->set('CsrfService', $csrf, true);
DI::getInstance()->set('Translator', new FakeTranslator(), true);

// The list templates escape with the framework's helper; its file is not loaded here (see localizedUrl()).
function e(?string $value): string { return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8'); }

// ── form definitions ────────────────────────────────────────────────────────

class PlainFormDefinition extends FormDefinition
{
    public function formKey(): string { return 'geoPlain'; }
    public function fields(): array
    {
        return ['email' => ['label' => 'E-Mail', 'rules' => ['required' => true, 'email' => true]]];
    }
}

class ThrottleFormDefinition extends PlainFormDefinition
{
    public function formKey(): string { return 'geoThrottle'; }
}

class IdentityFormDefinition extends PlainFormDefinition
{
    public function formKey(): string { return 'geoIdentity'; }
    public function identityField(): ?string { return 'email'; }
}

// ── MMDB fixture (IPv4-only, record_size 24) ────────────────────────────────

/**
 * @param array<string,string> $entries ip => ISO code
 * @param string|null          $rawData a data section of its own — every entry then points at
 *                                      its offset 0 (the hostile fixtures, GEOIP-DECODE-BOUND-001)
 */
function mmdbBuild(array $entries, ?string $rawData = null): string
{
    // Data section: one {"country":{"iso_code":XX}} record per distinct code.
    $data = '';
    $dataOffset = [];
    foreach (array_unique(array_values($entries)) as $iso) {
        $dataOffset[$iso] = strlen($data);
        $data .= "\xE1" . chr(0x40 | 7) . 'country'
               . "\xE1" . chr(0x40 | 8) . 'iso_code' . chr(0x40 | 2) . $iso;
    }
    if ($rawData !== null) {
        $data       = $rawData;
        $dataOffset = array_fill_keys(array_keys($dataOffset), 0);
    }

    // Search tree: a trie over the 32 address bits, one node per prefix.
    $nodes = [[null, null]];
    foreach ($entries as $ip => $iso) {
        $packed = inet_pton($ip);
        $cur = 0;
        for ($i = 0; $i < 32; $i++) {
            $bit = (ord($packed[$i >> 3]) >> (7 - ($i % 8))) & 1;
            if ($i === 31) {
                $nodes[$cur][$bit] = ['data', $iso];
            } else {
                if ($nodes[$cur][$bit] === null) {
                    $nodes[] = [null, null];
                    $nodes[$cur][$bit] = ['node', count($nodes) - 1];
                }
                $cur = $nodes[$cur][$bit][1];
            }
        }
    }

    $n = count($nodes);
    // A record: child node | $n (no data) | $n + 16 + dataOffset (spec: the
    // two 16s cancel in the reader, so this lands at dataStart + offset).
    $record = static function (?array $cell) use ($n, $dataOffset): string {
        $value = $cell === null ? $n
            : ($cell[0] === 'node' ? $cell[1] : $n + 16 + $dataOffset[$cell[1]]);
        return substr(pack('N', $value), 1); // 3 bytes, big-endian
    };

    $tree = '';
    foreach ($nodes as $node) {
        $tree .= $record($node[0]) . $record($node[1]);
    }

    $meta = "\xE5"
        . chr(0x40 | 10) . 'node_count'    . "\xA2" . pack('n', $n)
        . chr(0x40 | 11) . 'record_size'   . "\xA2" . pack('n', 24)
        . chr(0x40 | 10) . 'ip_version'    . "\xA2" . pack('n', 4)
        . chr(0x40 | 11) . 'build_epoch'   . "\x04\x02" . pack('N', 1735689600)
        . chr(0x40 | 13) . 'database_type' . chr(0x40 | 12) . 'Test-Country';

    return $tree . str_repeat("\x00", 16) . $data
         . "\xAB\xCD\xEF" . 'MaxMind.com' . $meta;
}

/**
 * A database whose record for 203.0.113.5 is hostile (GEOIP-DECODE-BOUND-001): a pointer to itself
 * (`0x20 0x00` = pointer, offset 0), 40 nested one-entry maps (`0xE1` + key «a»), or a map that
 * announces 65821 + 0xFFFFFF ≈ 16.8M entries (`0xFF` = map, size marker 31, three size bytes).
 */
function mmdbHostile(string $kind): string
{
    return mmdbBuild(['203.0.113.5' => 'XX'], match ($kind) {
        'self-pointer' => "\x20\x00",
        'deep'         => str_repeat("\xE1" . chr(0x40 | 1) . 'a', 40) . chr(0x40 | 1) . 'a',
        'huge-map'     => "\xFF\xFF\xFF\xFF",
    });
}

$mmdbFile = $work . '/test-country.mmdb';
file_put_contents($mmdbFile, mmdbBuild([
    '203.0.113.5'  => 'RU',
    '198.51.100.7' => 'CH',
]));
CountryLookup::useFile($mmdbFile);

// ── plumbing ────────────────────────────────────────────────────────────────

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}\n"; }
}

/**
 * One submit through a fresh handler (the handler is per-request). Arms the
 * time trap in the past so the bot check passes unless the test trips it.
 *
 * @return array{0: bool, 1: PublicFormHandler}
 */
function submit(
    FormDefinition $definition,
    array $post,
    ?callable $configure = null,
    ?callable $onValid = null,
): array {
    global $request;
    $request->post = $post + ['csrf_token' => 'x'];
    $_SESSION['formGuard.' . $definition->guardKey() . '.renderedAt'] = time() - 10;
    // The session rate limit (3 sends/h) is not under test here — reset it,
    // or the fourth scenario on the same guard key measures the limit
    // instead of the gate.
    $_SESSION['formGuard.' . $definition->guardKey() . '.sends'] = [];

    $handler = PublicFormHandler::create($definition);
    if ($configure !== null) {
        $configure($handler);
    }

    return [$handler->process($onValid ?? static fn(): bool => true), $handler];
}

function logLines(): array
{
    global $work;
    $file = $work . '/logs/form-' . date('Y-m') . '.jsonl';
    if (!is_file($file)) {
        return [];
    }

    return array_map(
        static fn(string $line): array => json_decode($line, true),
        file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [],
    );
}

function clearLog(): void
{
    global $work;
    array_map('unlink', glob($work . '/logs/form-*.jsonl') ?: []);
}

$blocklist = CountryBlocklist::create();

// ── checks ──────────────────────────────────────────────────────────────────

echo "1. the fixture database answers (MmdbReader against a hand-built file)\n";
check("blocked-country IP resolves",   CountryLookup::of('203.0.113.5') === 'RU');
check("second entry resolves",         CountryLookup::of('198.51.100.7') === 'CH');
check("unknown IP answers null",       CountryLookup::of('192.0.2.9') === null);
check("available() sees the fixture",  CountryLookup::available());
check("build stamp is readable",       CountryLookup::databaseBuiltAt() === 1735689600);

echo "2. guard OFF → no line, ever\n";
$_SERVER['REMOTE_ADDR'] = '203.0.113.5';
[$ok] = submit(new PlainFormDefinition(), ['email' => 'a@b.ch']);
check('the submit passes',   $ok === true);
check('no log file appears', logLines() === []);

echo "3. guard ON, blocklist EMPTY → a line WITH the country, nothing blocked\n";
[$ok] = submit(new PlainFormDefinition(), ['email' => 'a@b.ch'],
    static fn($h) => $h->withGeoGuard());
$lines = logLines();
check('the submit passes',              $ok === true);
check('exactly one line',               count($lines) === 1);
check('outcome is sent',                ($lines[0]['outcome'] ?? '') === 'sent');
check('the line carries the country',   ($lines[0]['country'] ?? '') === 'RU');
check('the line carries the ip',        ($lines[0]['ip'] ?? '') === '203.0.113.5');
check('the form key is the guard key',  ($lines[0]['form'] ?? '') === 'geoPlain');
check('no identity without the opt-in', ($lines[0]['identity'] ?? null) === null);

echo "4. a blocked country is refused — visibly by default\n";
$blocklist->block('RU', 'Testgrund');
clearLog();
$validCalled = false;
[$ok, $handler] = submit(new PlainFormDefinition(), ['email' => 'a@b.ch'],
    static fn($h) => $h->withGeoGuard(),
    static function () use (&$validCalled): bool { $validCalled = true; return true; });
$lines = logLines();
check('process() returns false (re-render)', $ok === false);
check('the send error is shown',             ($handler->viewContext()['formError'] ?? '') === 'form.error.send');
check('the blur check answers in the page\'s language (localizedUrl)', ($handler->viewContext()['checkUrl'] ?? '') === '/fr/test/main/form/check', (string) ($handler->viewContext()['checkUrl'] ?? ''));
check('the project callback never ran',      $validCalled === false);
check('outcome geo is logged',               ($lines[0]['outcome'] ?? '') === 'geo');

echo "5. gate position: after the bot trap, before validation\n";
clearLog();
[$ok] = submit(new PlainFormDefinition(), ['email' => 'kein-mail'],
    static fn($h) => $h->withGeoGuard());
check('invalid input from a blocked country reads geo, not invalid',
    (logLines()[0]['outcome'] ?? '') === 'geo');
check('…and the submit re-renders', $ok === false);
clearLog();
[$ok] = submit(new PlainFormDefinition(), ['email' => 'a@b.ch', 'website' => 'spam'],
    static fn($h) => $h->withGeoGuard());
check('a tripped honeypot wins over the country rule',
    (logLines()[0]['outcome'] ?? '') === 'bot');
check('…and fakes success', $ok === true);

echo "6. silent guard behaves like the bot path\n";
clearLog();
[$ok, $handler] = submit(new PlainFormDefinition(), ['email' => 'a@b.ch'],
    static fn($h) => $h->withGeoGuard(silent: true));
check('process() returns true (PRG)', $ok === true);
check('outcome geo is logged',        (logLines()[0]['outcome'] ?? '') === 'geo');

echo "7. fail OPEN — unknown never blocks\n";
clearLog();
$_SERVER['REMOTE_ADDR'] = '192.0.2.9'; // not in the fixture
[$ok] = submit(new PlainFormDefinition(), ['email' => 'a@b.ch'],
    static fn($h) => $h->withGeoGuard());
check('an unknown country passes',    $ok === true);
check('the line records country null', array_key_exists('country', logLines()[0]) && logLines()[0]['country'] === null);
CountryLookup::forget(); // no database at all
clearLog();
$_SERVER['REMOTE_ADDR'] = '203.0.113.5';
[$ok] = submit(new PlainFormDefinition(), ['email' => 'a@b.ch'],
    static fn($h) => $h->withGeoGuard());
check('no database → even a listed country passes', $ok === true);
check('…and the line says country null', logLines()[0]['country'] === null);
CountryLookup::useFile($mmdbFile);

echo "8. an unblocked country passes the gate\n";
clearLog();
$_SERVER['REMOTE_ADDR'] = '198.51.100.7';
[$ok] = submit(new PlainFormDefinition(), ['email' => 'a@b.ch'],
    static fn($h) => $h->withGeoGuard());
check('CH passes while RU is blocked', $ok === true);
check('outcome is sent',               (logLines()[0]['outcome'] ?? '') === 'sent');

echo "9. identity, extra and the flow's note ride on the line\n";
clearLog();
[$ok] = submit(new IdentityFormDefinition(), ['email' => 'kunde@beispiel.ch'],
    static fn($h) => $h->withGeoGuard(extra: ['origin' => 'angebot-x']));
$line = logLines()[0];
check('identityField() puts the address on the line', ($line['identity'] ?? '') === 'kunde@beispiel.ch');
check('extra rides on the line',                      ($line['origin'] ?? '') === 'angebot-x');
clearLog();
[$ok] = submit(new PlainFormDefinition(), ['email' => 'a@b.ch'],
    static fn($h) => $h->withGeoGuard(),
    static function (): bool { FormLog::note('throttled'); return false; });
$line = logLines()[0];
check('a refused dispatch logs failed', ($line['outcome'] ?? '') === 'failed');
check("the flow's note explains it",    ($line['detail'] ?? '') === 'throttled');

echo "10. ONE ip read per submit — gate and line cannot disagree\n";
clearLog();
[$ok] = submit(new PlainFormDefinition(), ['email' => 'a@b.ch'],
    static fn($h) => $h->withGeoGuard(),
    static function (): bool {
        // A dispatch that changes REMOTE_ADDR must not change the line: the
        // handler read the address once, before the gate.
        $_SERVER['REMOTE_ADDR'] = '203.0.113.5';
        return true;
    });
$line = logLines()[0];
check('the line keeps the original ip',      ($line['ip'] ?? '') === '198.51.100.7');
check('the line keeps the original country', ($line['country'] ?? '') === 'CH');

echo "11. every outcome leaves a line — csrf included\n";
clearLog();
$csrf->ok = false;
[$ok] = submit(new PlainFormDefinition(), ['email' => 'a@b.ch'],
    static fn($h) => $h->withGeoGuard());
$csrf->ok = true;
check('csrf failure re-renders', $ok === false);
check('…and is logged',          (logLines()[0]['outcome'] ?? '') === 'csrf');

echo "12. the address limit (FORM-IP-001)\n";
$throttleDir = $work . '/' . \Z77\Shared\Forms\FormGuard::IP_THROTTLE_DIR;
$_SERVER['REMOTE_ADDR'] = '192.0.2.20';
[$a] = submit(new ThrottleFormDefinition(), ['email' => 'a@b.ch'], static fn($h) => $h->withIpLimit(2, 10));
[$b] = submit(new ThrottleFormDefinition(), ['email' => 'a@b.ch'], static fn($h) => $h->withIpLimit(2, 10));
[$c, $handler] = submit(new ThrottleFormDefinition(), ['email' => 'a@b.ch'], static fn($h) => $h->withIpLimit(2, 10));
check('FORM-IP-001: two sends from one address pass, a fresh session each time', $a === true && $b === true);
check('FORM-IP-001: the third within the hour is refused with the send error', $c === false && ($handler->viewContext()['formError'] ?? '') === 'form.error.send');
$_SERVER['REMOTE_ADDR'] = '192.0.2.21';
[$d] = submit(new ThrottleFormDefinition(), ['email' => 'a@b.ch'], static fn($h) => $h->withIpLimit(2, 10));
check('FORM-IP-001: another address is counted on its own', $d === true);
[$e] = submit(new PlainFormDefinition(), ['email' => 'a@b.ch'], static fn($h) => $h->withIpLimit(2, 10));
check('FORM-IP-001: … and another form too', $e === true);
$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2::1';
submit(new ThrottleFormDefinition(), ['email' => 'a@b.ch'], static fn($h) => $h->withIpLimit(10, 1));
$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:ffff::9';
[$f] = submit(new ThrottleFormDefinition(), ['email' => 'a@b.ch'], static fn($h) => $h->withIpLimit(10, 1));
check('FORM-IP-001: the daily cap holds, and an IPv6 client counts per /64 (a second address of the same /64 is refused)', $f === false);
$_SERVER['REMOTE_ADDR'] = '2001:db8:1:3::1';
[$g] = submit(new ThrottleFormDefinition(), ['email' => 'a@b.ch'], static fn($h) => $h->withIpLimit(10, 1));
check('FORM-IP-001: … the next /64 is not', $g === true);
$_SERVER['REMOTE_ADDR'] = '192.0.2.20';
[$h] = submit(new ThrottleFormDefinition(), ['email' => 'a@b.ch'], static fn($h) => $h->withIpLimit(2, 10)->withRateLimit(3, silent: true));
check('FORM-IP-001: silent rate limit — the address limit takes the bot shape (PRG, nothing sent)', $h === true);
$sentBefore = false;
[$i] = submit(new ThrottleFormDefinition(), ['email' => 'a@b.ch'], static fn($h) => $h->withIpLimit(2, 10)->withRateLimit(3, silent: true),
    static function () use (&$sentBefore): bool { $sentBefore = true; return true; });
check('FORM-IP-001: … and the project callback never runs', $sentBefore === false);
// A counter store that cannot be written: refused, not unthrottled.
$_SERVER['REMOTE_ADDR'] = '192.0.2.30';
array_map('unlink', glob($throttleDir . '/*') ?: []);
@rmdir($throttleDir);
file_put_contents($throttleDir, 'not a directory');
[$j, $handler] = @submit(new ThrottleFormDefinition(), ['email' => 'a@b.ch']);
check('FORM-IP-001: a broken counter store fails CLOSED (send error, nothing sent)', $j === false && ($handler->viewContext()['formError'] ?? '') === 'form.error.send');
@unlink($throttleDir);
check('FORM-IP-001: the handler reads the address through Request, never $_SERVER', !str_contains((string) file_get_contents(__DIR__ . '/../packages/kernel/shared/src/Forms/PublicFormHandler.php'), '$_SERVER'));

echo "13. the log stays bounded (FORM-LOG-BOUND-001)\n";
clearLog();
$_SERVER['REMOTE_ADDR'] = '192.0.2.41';
$csrf->ok = false;
submit(new IdentityFormDefinition(), ['email' => str_repeat('a', 10240) . '@b.ch'], static fn($h) => $h->withGeoGuard());
$csrf->ok = true;
$line = logLines()[0] ?? [];
check('FORM-LOG-BOUND-001: a POST without CSRF and 10 KB in the identity field is logged (csrf), the identity cut to at most 254 characters',
    ($line['outcome'] ?? '') === 'csrf' && is_string($line['identity'] ?? null) && mb_strlen($line['identity']) <= FormLog::IDENTITY_LENGTH && FormLog::IDENTITY_LENGTH === 254);
clearLog();
$secondsLeft = 3600 - time() % 3600;
if ($secondsLeft < 10) {
    sleep($secondsLeft + 1); // the quota counts per fixed hour — do not let the loop straddle two
}
$_SERVER['REMOTE_ADDR'] = '192.0.2.40';
for ($n = 0; $n <= FormLog::PER_IP_PER_HOUR; $n++) {
    submit(new PlainFormDefinition(), ['email' => 'a@b.ch'], static fn($h) => $h->withGeoGuard());
}
$dropped = $work . '/' . FormLog::THROTTLE_DIR . '/' . hash('sha256', 'formlog:192.0.2.40:dropped') . '-' . intdiv(time(), 3600);
check('FORM-LOG-BOUND-001: N+1 attempts from one address within the hour → N lines (N = 10) …',
    count(array_filter(logLines(), static fn(array $l): bool => ($l['ip'] ?? '') === '192.0.2.40')) === FormLog::PER_IP_PER_HOUR && FormLog::PER_IP_PER_HOUR === 10);
check('FORM-LOG-BOUND-001: … and the attempt beyond only increments the counter (1)', is_file($dropped) && trim((string) file_get_contents($dropped)) === '1');
$_SERVER['REMOTE_ADDR'] = '192.0.2.42';
submit(new PlainFormDefinition(), ['email' => 'a@b.ch'], static fn($h) => $h->withGeoGuard());
check('FORM-LOG-BOUND-001: another address still writes its line', count(array_filter(logLines(), static fn(array $l): bool => ($l['ip'] ?? '') === '192.0.2.42')) === 1);
// recent() reads the tail only: a month file far beyond TAIL_BYTES still answers its newest lines, newest first.
clearLog();
$big = $work . '/logs/form-' . date('Y-m') . '.jsonl';
$fh  = fopen($big, 'wb');
$at  = time() - 60000;
for ($n = 0; $n < 60000; $n++) {
    fwrite($fh, json_encode(['at' => date('c', $at + $n), 'n' => $n, 'pad' => str_repeat('x', 40)]) . "\n");
}
fclose($fh);
['rows' => $recent, 'cut' => $cut] = FormLog::recent();
$bytes = array_sum(array_map(static fn(array $row): int => strlen((string) json_encode(['at' => $row['at'], 'n' => $row['n'], 'pad' => $row['pad']])) + 1, $recent));
check('FORM-LOG-BOUND-001: recent() on a file larger than TAIL_BYTES answers the newest lines first, never more than those bytes, and says that older ones exist (`cut`)',
    filesize($big) > FormLog::TAIL_BYTES && ($recent[0]['n'] ?? null) === 59999 && ($recent[1]['n'] ?? null) === 59998
    && $cut === true && count($recent) > 10000 && $bytes <= FormLog::TAIL_BYTES && $recent[0]['time'] === $at + 59999);
unset($recent);
clearLog();
$older = $work . '/logs/form-' . date('Y-m', strtotime('first day of last month')) . '.jsonl';
file_put_contents($older, json_encode(['at' => date('c', time() - 40 * 86400), 'n' => 'old']) . "\n");
file_put_contents($big, json_encode(['at' => date('c', time() - 5), 'n' => 'second']) . "\n" . json_encode(['at' => date('c'), 'n' => 'newest']) . "\n{broken\n" . json_encode(['n' => 'no time']) . "\n");
$small = FormLog::recent();
check('FORM-LOG-BOUND-001: … a small log is read whole over its months (`cut` false), a broken line or one without a time is skipped',
    array_column($small['rows'], 'n') === ['newest', 'second', 'old'] && $small['cut'] === false);
clearLog();
check('FORM-LOG-BOUND-001: … and no log at all is an empty list, not an error', FormLog::recent() === ['rows' => [], 'cut' => false]);

echo "13b. the list «Protokoll» (FormLogListing, the standard list over the lines read)\n";
$base = strtotime('2026-12-18 08:00:00');
$line = static fn(int $minute, string $form, string $outcome, ?string $country, string $ip, array $more = []): array => ['time' => $base + $minute * 60, 'at' => date('c', $base + $minute * 60), 'form' => $form, 'outcome' => $outcome, 'country' => $country, 'ip' => $ip, 'ua' => 'SecretAgent/1.0'] + $more;
$log  = array_reverse([   // newest first, as recent() answers
    $line(0, 'kontakt', 'sent', 'CH', '198.51.100.7'),
    $line(1, 'anmeldung', 'failed', 'BE', '198.51.100.8', ['detail' => 'throttled', 'identity' => 'bea@example.ch']),
    $line(2, 'anmeldung', 'failed', null, '192.0.2.10', ['identity' => 'adam@example.ch']),
    $line(3, 'anmeldung', 'sent', 'CH', '192.0.2.9', ['detail' => 'known', 'identity' => '<b>Zoe</b>', 'origin' => 'Login']),
    $line(1440, 'kontakt', 'neu-erfunden', 'RU', '203.0.113.5'),
]);
$forms = FormLogListing::forms($log);
$list  = FormLogListing::definition($forms);
$found = static fn(array $query): array => array_map(static fn(array $row): string => substr($row['ip'], (int) strrpos($row['ip'], '.') + 1), FormLogListing::apply($log, $list->read($query)));
check('13b at rest the newest first; every column sorts both ways, addresses by number, equal lines stay newest first',
    $found([]) === ['5', '9', '10', '8', '7'] && $found(['dir' => 'asc']) === ['7', '8', '10', '9', '5'] && $found(['sort' => 'ip']) === ['9', '10', '7', '8', '5']
    && $found(['sort' => 'form']) === ['9', '10', '8', '5', '7'] && $found(['sort' => 'country']) === ['8', '9', '7', '5', '10'] && $found(['sort' => 'outcome']) === ['8', '7', '9', '5', '10']
    && $found(['sort' => 'identity', 'dir' => 'desc'])[0] === '8');
check('13b the searches: the day (and a range), form, address, identity, origin as a part of the text; a country from its first letter (`be` is Belgium, never «unbekannt»), «unb» finds the unknown ones; several narrow together',
    $found(['f_at' => '18.12.2026']) === ['9', '10', '8', '7'] && $found(['f_at' => '19.12.2026']) === ['5'] && $found(['f_form' => 'MELD']) === ['9', '10', '8'] && $found(['f_ip' => '198.51']) === ['8', '7']
    && $found(['f_country' => 'be']) === ['8'] && $found(['f_country' => 'unb']) === ['10'] && $found(['f_identity' => '@example']) === ['10', '8'] && $found(['f_origin' => 'login']) === ['9']
    && $found(['f_form' => 'anm', 'f_country' => 'ch']) === ['9'] && $found(['f_ip' => 'nix']) === []);
check('13b the outcome is searched by the WORD on the screen: a «failed» with a throttle as detail is «Adress-Drossel», no alarm; «Versand scheiterte» only the real one; the flow\'s note counts too; an outcome nobody knows stands as it is',
    $found(['f_outcome' => 'drossel']) === ['8'] && $found(['f_outcome' => 'scheiterte']) === ['10'] && $found(['f_outcome' => 'angenommen']) === ['9', '7'] && $found(['f_outcome' => 'adresse bekannt']) === ['9'] && $found(['f_outcome' => 'failed']) === []
    && FormLogListing::outcome(FormLogListing::effective($log[3])) === ['Adress-Drossel', 'warning'] && FormLogListing::detail($log[3]) === '' && FormLogListing::outcome('neu-erfunden') === ['neu-erfunden', 'muted']);
check('13b the filter «Formular»: the forms the log holds, sorted; one of them narrows the list; a form nobody knows is ignored; ofForm() (the two counts) and the list agree',
    $forms === ['anmeldung', 'kontakt'] && $found(['form' => 'kontakt']) === ['5', '7'] && $found(['form' => 'fremd']) === $found([]) && count(FormLogListing::ofForm($log, 'kontakt')) === 2 && FormLogListing::ofForm($log, '') === $log);
$views = new class {
    public function partial(string $path, array $context = [], ?string $namespace = null): string
    {
        $dir = __DIR__ . '/../packages/' . ($namespace === 'Z77\\Shared' ? 'kernel/shared' : 'module-backend') . '/res/view/templates/';
        return (function (string $z77File, array $z77Context): string { extract($z77Context, EXTR_SKIP); ob_start(); require $z77File; return (string) ob_get_clean(); })->call($this, $dir . $path . '.tpl.php', $context);
    }
};
$show  = static function (array $query) use ($views, $log, $list): string {
    $state = $list->read($query);
    $rows  = FormLogListing::apply($log, $state);
    return $views->partial('Service/FormLogController/_log', ['rows' => array_slice($rows, 0, FormLogListing::LIMIT), 'definition' => $list, 'state' => $state, 'paging' => new Paging(1, FormLogListing::LIMIT, count($rows)), 'actionBase' => '/backend/service/form-log']);
};
$html  = $show([]);
check('13b the list as rendered: a fetch region, every cell searches its column, the country «unbekannt» in words, outside values escaped — and the user agent, which the log also holds, is NOT shown (no more personal data than before)',
    str_contains($html, 'data-fetch-region="form-log-find-list"') && substr_count($html, 'class="be-list__item"') === 5 && preg_match_all('/<label class="be-list__cell[^>]* for="form-log-find-f_(at|form|country|ip|outcome|identity|origin)"/', $html) === 35
    && str_contains($html, 'data-field="country">unbekannt</label>') && str_contains($html, '&lt;b&gt;Zoe&lt;/b&gt;') && !str_contains($html, '<b>Zoe') && !str_contains($html, 'SecretAgent')
    && str_contains($html, '>Spalten <span') && !str_contains($html, '>Zurücksetzen<') && str_contains($show(['f_ip' => 'nix']), 'Kein Eintrag gefunden.') && str_contains($show(['f_ip' => 'nix']), '>Zurücksetzen</a>'));
clearLog();

echo "14. a hostile MMDB never takes the worker down (GEOIP-DECODE-BOUND-001)\n";
foreach ([
    'a pointer to itself'              => mmdbHostile('self-pointer'),
    'nesting beyond the depth limit'   => mmdbHostile('deep'),
    'a map announcing 16M entries'     => mmdbHostile('huge-map'),
] as $label => $bytes) {
    CountryLookup::forget(); // releases the previous reader's handle (Windows)
    $hostile = $work . '/hostile-' . md5($label) . '.mmdb';
    file_put_contents($hostile, $bytes);
    CountryLookup::useFile($hostile);
    $answer = 'unset';
    try {
        $answer = CountryLookup::of('203.0.113.5');
    } catch (\Throwable $e) {
        $answer = 'threw ' . get_class($e);
    }
    check("GEOIP-DECODE-BOUND-001: {$label} → CountryLookup::of() answers null, no fatal", $answer === null);
}
CountryLookup::useFile($mmdbFile);
array_map('unlink', glob($work . '/hostile-*.mmdb') ?: []);
check('GEOIP-DECODE-BOUND-001: the sound fixture still resolves afterwards', CountryLookup::of('203.0.113.5') === 'RU');

echo "\n";
echo $fail === 0
    ? "PASS — {$pass} checks\n"
    : "FAIL — {$fail} of " . ($pass + $fail) . " checks failed\n";

if ($fail === 0) {
    // Only on success: a failed run leaves the evidence in place.
    clearLog();
    @rmdir($work . '/logs');
    array_map('unlink', glob($work . '/data/framework/forms/*') ?: []);
    @rmdir($work . '/data/framework/forms');
    @rmdir($work . '/data/framework');
    @rmdir($work . '/data');
    @unlink($mmdbFile);
    array_map('unlink', glob($work . '/var/lib/throttle/forms/*') ?: []);
    @rmdir($work . '/var/lib/throttle/forms');
    array_map('unlink', glob($work . '/var/lib/throttle/formlog/*') ?: []);
    @rmdir($work . '/var/lib/throttle/formlog');
    @rmdir($work . '/var/lib/throttle');
    @rmdir($work . '/var/lib');
    @rmdir($work . '/var');
    @rmdir($work);
} else {
    echo "Arbeitsverzeichnis bleibt stehen: {$work}\n";
}

exit($fail === 0 ? 0 : 1);
