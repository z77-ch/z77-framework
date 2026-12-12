<?php

/**
 * The member idle clock and the live listener (CLI, temp ABS_BASE_PATH) — fetch.md
 * FETCH-LIVE-001. What is load-bearing: a live listener's question reads the account
 * without refreshing the clock, so a visible tab no longer keeps a member signed in; a
 * normal request still refreshes it, and the session still ends after IDLE_SECONDS.
 *
 * Run: php tests/member-idle-clock.php
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "member-idle-clock: vendor/autoload.php missing — run `composer install` in the monorepo root\n");
    exit(2);
}

$base = sys_get_temp_dir() . '/z77-idle-clock-' . bin2hex(random_bytes(4));
mkdir($base . '/data', 0777, true);
define('ABS_BASE_PATH', str_replace('\\', '/', $base));

require $autoload;
require_once __DIR__ . '/../packages/kernel/core/src/autoload/prod/php/Helper.php';

// The monorepo autoloader does not map module-member — same loader as
// member-operator-invite.php.
spl_autoload_register(static function (string $class): void {
    $prefix = 'Z77\\Module\\Member\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/../packages/module-member/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

use Z77\Core\Session\SessionManager;
use Z77\Module\Member\Services\DeviceCookie;
use Z77\Module\Member\Services\DeviceKeys;
use Z77\Module\Member\Services\MemberAccounts;
use Z77\Module\Member\Services\MemberAuth;
use Z77\Module\Member\Services\MemberSession;
use Z77\Persistence\Resolver\DataSourceResolver;
use Z77\Persistence\Resolver\UnifiedEntityManager;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? "\n       got: {$got}" : '') . "\n"; }
}

// The file persistence asks DI for the CacheManager — the minimal container
// (same shape as member-operator-invite.php).
Z77\Core\DI::getInstance(true)->set('CacheManager', Z77\Core\Libraries\CacheManager::class, true);

$_SESSION = [];
$session  = new MemberSession(new SessionManager());
$accounts = new MemberAccounts(new UnifiedEntityManager(new DataSourceResolver(['file' => 'File'])));
$keys     = new DeviceKeys($accounts, new DeviceCookie());

$account = $accounts->register('max.muster@example.ch', 'Muster AG', 'Max', 'Muster');
check('an account to sign in with', $account !== null);
$id = (string) $account->getId();

$listener = new MemberAuth($session, $accounts, $keys, false);
$normal   = new MemberAuth($session, $accounts, $keys);

$start = 1000000;
$idle  = MemberSession::IDLE_SECONDS;

$session->start($id, $start);
check('a listener question sees the signed-in account', $listener->current($start + 10)?->getId() === $account->getId());
check('…and does not refresh the clock', $_SESSION['member.lastSeenAt'] === $start, (string) $_SESSION['member.lastSeenAt']);

$listener->current($start + $idle);
check('questions up to the limit: still signed in', $session->hasTraces());
check('past the limit a listener question gets nobody', $listener->current($start + $idle + 1) === null);
check('…and the session has ended', !$session->hasTraces());

$session->start($id, $start);
check('a normal request sees the account', $normal->current($start + 10)?->getId() === $account->getId());
check('…and refreshes the clock', $_SESSION['member.lastSeenAt'] === $start + 10, (string) $_SESSION['member.lastSeenAt']);

$listener->current($start + 20);
check('a question after it leaves that activity standing', $_SESSION['member.lastSeenAt'] === $start + 10);
check('the clock counts from the last real activity', $listener->current($start + 10 + $idle + 1) === null);

$session->start($id, $start);
check('MemberSession alone: the default still refreshes', $session->currentAccountId($start + 5) === $id && $_SESSION['member.lastSeenAt'] === $start + 5);

// ── «Alle Geräte abmelden» ends every live session (MEM-SESSION-EPOCH-001, owner 2026-12-12) ──
echo "(S) the session generation\n";
// Two browsers: each MemberSession over its own session array, one account store.
$browser = static fn(): SessionManager => new class extends SessionManager {
    private array $data = [];
    public function get(string $key, mixed $default = null): mixed { return $this->data[$key] ?? $default; }
    public function set(string $key, mixed $value): void { $this->data[$key] = $value; }
    public function has(string $key): bool { return isset($this->data[$key]); }
    public function remove(string $key): void { unset($this->data[$key]); }
};
$sessionA = new MemberSession($browser());
$sessionB = new MemberSession($browser());
$authA    = new MemberAuth($sessionA, $accounts, $keys);
$authB    = new MemberAuth($sessionB, $accounts, $keys);
$fresh    = $accounts->findById($id);
$sessionA->start($id, $start, $fresh->getSessionEpoch());
$sessionB->start($id, $start, $fresh->getSessionEpoch());
check('S1 two browsers signed in to the same account', $authA->current($start + 1)?->getId() === $id && $authB->current($start + 1)?->getId() === $id);

$keys->revokeAll($accounts->findById($id));
check('S2 after «Alle Geräte abmelden» from A: B\'s current() is null', $authB->current($start + 2) === null);
check('S3 … and A\'s is null too (the initiating session ends as well)', $authA->current($start + 2) === null);
check('S4 … both sessions are gone, not just refused', !$sessionA->hasTraces() && !$sessionB->hasTraces());
check('S5 the generation is in the store as session_epoch', ($accounts->findById($id)?->getSessionEpoch() ?? 0) === $fresh->getSessionEpoch() + 1);

$again = $accounts->findById($id);
$sessionA->start($id, $start + 3, $again->getSessionEpoch());
check('S6 a fresh sign-in under the new generation works', $authA->current($start + 4)?->getId() === $id);
$stale = new MemberSession($browser());
$stale->start($id, $start + 3); // a caller that forgets the generation stamps 0
check('S7 a session stamped with an old generation is refused', (new MemberAuth($stale, $accounts, $keys))->current($start + 4) === null);

$fromForm = new Z77\Module\Member\Entities\MemberAccount();
$fromForm->mapFromArray(['session_epoch' => 99]);
check('S8 a form body cannot set the generation (no setter)', $fromForm->getSessionEpoch() === 0);

$profile = (string) file_get_contents(__DIR__ . '/../packages/module-member/src/Ui/Controllers/Main/ProfileController.php');
check('S9 the profile action ends its own session after revokeAll()', (bool) preg_match('/revokeAll\(\$account\);\s*\(new MemberSession\(DI::getSessionManager\(\)\)\)->end\(\);/', $profile));

$auth = (string) file_get_contents(__DIR__ . '/../packages/module-member/src/Services/MemberAuth.php');
check('production wiring: the request decides', str_contains($auth, '!DI::getRequest()->isLiveRequest()'));

$request = new ReflectionClass(Z77\Core\Http\Request::class);
$probe   = $request->newInstanceWithoutConstructor();
unset($_SERVER['HTTP_X_Z77_LIVE']);
check('Request: no header → not a live request', $probe->isLiveRequest() === false);
$_SERVER['HTTP_X_Z77_LIVE'] = '1';
check('Request: the header → a live request', $probe->isLiveRequest() === true);
unset($_SERVER['HTTP_X_Z77_LIVE']);

$remove = static function (string $dir) use (&$remove): void {
    foreach (glob($dir . '/{,.}*', GLOB_BRACE) ?: [] as $entry) {
        if (basename($entry) === '.' || basename($entry) === '..') {
            continue;
        }
        is_dir($entry) ? $remove($entry) : unlink($entry);
    }
    rmdir($dir);
};
$remove($base);

echo "\n{$pass} ok, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
