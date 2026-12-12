<?php

/**
 * Operator invitation harness (CLI, offline, file stores in a temp dir) — F2,
 * client-a.example 2026-10-30.
 *
 * `InvitationFlow::inviteAsOperator()` lets a BACKEND user invite where no member
 * may. What is load-bearing:
 *
 *   (A) the operator's invitation: SENT, one mail to the address, the operator's
 *       NAME in the mail, the token carries `operator:<id>` as inviter;
 *   (B) the guards: no name / no id / bad address → INVALID, nothing sent;
 *   (C) redemption of that token: the joinHook receives `operator:<id>` verbatim,
 *       the new account is born `confirmed`;
 *   (D) the member path is unchanged: invite() still names the member and keeps
 *       the member id on the token;
 *   (E) the sender identity (mail.md): the invitation and the release mail carry
 *       display name + Reply-To, no identity leaves both empty, one that cannot
 *       sign sends nothing and leaves no token.
 *   (F) one link, one sign-in (MEM-TOKEN-RACE-001): four child processes redeem the same
 *       token at the same moment, exactly one wins; a held redeem lock is not passed.
 *       Takes ~4 s (a start barrier, one lock time-out). F5–F9 (MEM-INVITE-REDEEM-001): an
 *       invitation revoked before or between inspect() and the locked redemption answers DEAD
 *       at all three call sites — no join hook, no operator notice, no account left behind.
 *
 * Run: php tests/member-operator-invite.php
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "member-operator-invite: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}

$base = sys_get_temp_dir() . '/z77-operator-invite-' . bin2hex(random_bytes(4));
mkdir($base . '/data', 0777, true);
define('ABS_BASE_PATH', str_replace('\\', '/', $base));

require $autoload;
require_once __DIR__ . '/../packages/kernel/core/src/autoload/prod/php/Helper.php';

// The monorepo autoloader does not map module-member — same loader as
// api-contract-throttle.php.
spl_autoload_register(static function (string $class): void {
    $prefix = 'Z77\\Module\\Member\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/../packages/module-member/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

use Z77\Module\Member\Entities\MemberAccount;
use Z77\Module\Member\Services\InvitationFlow;
use Z77\Module\Member\Services\MemberAccounts;
use Z77\Module\Member\Services\MemberThrottle;
use Z77\Module\Member\Services\TokenService;
use Z77\Persistence\Resolver\DataSourceResolver;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Mail\EmailMessage;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? "\n       got: {$got}" : '') . "\n"; }
}

// The file persistence asks DI for the CacheManager — the minimal container
// (same shape as entity-announcement.php).
Z77\Core\DI::getInstance(true)->set('CacheManager', Z77\Core\Libraries\CacheManager::class, true);
// Subjects and bodies come from the module dictionary (ADR-056).
require_once __DIR__ . '/support/TestTranslator.php';
\Z77\Tests\Support\TestTranslator::install(\Z77\Tests\Support\TestTranslator::packages('module-member'));

$uem      = new UnifiedEntityManager(new DataSourceResolver(['file' => 'File']));
$accounts = new MemberAccounts($uem);
$tokens   = new TokenService($uem);
$mails    = [];
$joins    = [];

$flow = new InvitationFlow(
    $accounts,
    $tokens,
    new MemberThrottle($base . '/throttle'),
    static function (EmailMessage $mail) use (&$mails): bool { $mails[] = $mail; return true; },
    static fn(MemberAccount $a, array $i): bool => true,
    'https://example.test/member/main/register',
    static fn(string $ref): string => 'Projekt ' . $ref,
    static fn(MemberAccount $a, string $ref): bool => false,
    static function (MemberAccount $a, string $ref, ?string $by) use (&$joins): void { $joins[] = [$a->getEmail(), $ref, $by]; },
);

/** The plaintext token is only in the mail — read it back out of the link. */
function tokenFrom(EmailMessage $mail): string
{
    $ctx = $mail->getContext();
    preg_match('/invite=([^&]+)/', (string)($ctx['inviteUrl'] ?? ''), $m);
    return urldecode($m[1] ?? '');
}

echo "(A) operator invitation\n";
$out = $flow->inviteAsOperator('Adrian Muster', 7, 'p12', 'Neu@Example.ch');
check('SENT', $out === InvitationFlow::SENT, $out);
check('one mail', count($mails) === 1, (string)count($mails));
$ctx = $mails ? ($mails[0]->getContext()) : [];
check('mail names the operator', ($ctx['inviter'] ?? null) === 'Adrian Muster', json_encode($ctx['inviter'] ?? null));
check('subject names the tenant label (tenantNoun 2026-10-31)', ($mails[0] ?? null)?->getSubject() === 'Einladung zu «Projekt p12»', (string)($mails[0] ?? null)?->getSubject());
$token = $flow->inspect(tokenFrom($mails[0] ?? new EmailMessage()));
check('token carries operator:7', $token !== null && $token->getInvitedBy() === 'operator:7', (string)$token?->getInvitedBy());

echo "(B) guards\n";
$before = count($mails);
check('no name → INVALID', $flow->inviteAsOperator('  ', 7, 'p12', 'a@example.ch') === InvitationFlow::INVALID);
check('no id → INVALID', $flow->inviteAsOperator('Adrian', 0, 'p12', 'a@example.ch') === InvitationFlow::INVALID);
check('bad address → INVALID', $flow->inviteAsOperator('Adrian', 7, 'p12', 'not-an-address') === InvitationFlow::INVALID);
check('nothing sent', count($mails) === $before);

echo "(C) redemption\n";
$res = $flow->redeem(tokenFrom($mails[0]), 'Neu', 'Person');
check('account created confirmed', ($res['account'] ?? null) instanceof MemberAccount && $res['account']->isConfirmed(), json_encode($res['outcome'] ?? null));
check('joinHook got operator:7', $joins === [['neu@example.ch', 'p12', 'operator:7']], json_encode($joins));

echo "(D) member path unchanged\n";
$inviter = $res['account'];
$inviter->setFirstName('Erika');
$inviter->setLastName('Beispiel');
$mails = [];
check('SENT', $flow->invite($inviter, 'p12', 'kollege@example.ch') === InvitationFlow::SENT);
$ctx = $mails ? ($mails[0]->getContext()) : [];
check('mail names the member', ($ctx['inviter'] ?? null) === 'Erika Beispiel', json_encode($ctx['inviter'] ?? null));
$token = $flow->inspect(tokenFrom($mails[0] ?? new EmailMessage()));
check('token carries the member id', $token !== null && $token->getInvitedBy() === (string)$inviter->getId(), (string)$token?->getInvitedBy());

echo "(E) sender identity\n";
$identity = new Z77\Shared\Mail\SenderIdentity('Max Muster', 'max.muster@example.ch');

$mails = [];
$out = $flow->inviteAsOperator('Max Muster', 7, 'p30', 'signed@example.ch', null, $identity);
check('signed invitation: SENT', $out === InvitationFlow::SENT, $out);
check('…display name from the identity, From address left to the installation',
    ($mails[0] ?? null)?->getFromName() === 'Max Muster' && $mails[0]->getFrom() === '');
check('…Reply-To is the person', $mails[0]->getReplyTo() === 'max.muster@example.ch' && $mails[0]->getReplyToName() === 'Max Muster');

$mails = [];
$flow->inviteAsOperator('Max Muster', 7, 'p31', 'plain@example.ch');
check('no identity: neither name nor Reply-To', ($mails[0] ?? null)?->getFromName() === '' && $mails[0]->getReplyTo() === '');

$mails = [];
$open = count($flow->openInvites('p32'));
$out = $flow->inviteAsOperator('Max Muster', 7, 'p32', 'bad@example.ch', null, new Z77\Shared\Mail\SenderIdentity('a@b.ch', 'kein-mail'));
check('an identity that cannot sign: INVALID, no mail, no token', $out === InvitationFlow::INVALID && $mails === [] && count($flow->openInvites('p32')) === $open, $out);

$member = $accounts->register('release@example.ch', 'Muster AG', 'Max', 'Muster');

$mails = [];
$flow->sendJoinActivated($member, 'p30', 'https://example.test/login', $identity);
check('release mail carries the identity', ($mails[0] ?? null)?->getFromName() === 'Max Muster'
    && $mails[0]->getReplyTo() === 'max.muster@example.ch' && $mails[0]->getReplyToName() === 'Max Muster');

$mails = [];
$flow->sendJoinActivated($member, 'p30', 'https://example.test/login');
check('release mail without identity: neither', ($mails[0] ?? null)?->getFromName() === '' && $mails[0]->getReplyTo() === '');

$mails = [];
$threw = false;
try {
    $flow->sendJoinActivated($member, 'p30', 'https://example.test/login', new Z77\Shared\Mail\SenderIdentity('', ''));
} catch (InvalidArgumentException) {
    $threw = true;
}
check('release mail with an identity that cannot sign: throws, nothing goes out unsigned', $threw && $mails === []);

echo "(R) «Ablehnen» cleans up like the account deletion (owner 2026-11-15, MEMBER-REJECT-001)\n";
$hookSeen = [];
$refuse   = false;
$deletion = new Z77\Module\Member\Services\AccountDeletion(
    $accounts,
    $tokens,
    new Z77\Module\Member\Services\PendingLogins($uem),
    Z77\Module\Member\Services\DeviceKeys::create(),
    static function (MemberAccount $a) use (&$hookSeen, &$refuse): ?string {
        if ($refuse) {
            throw new RuntimeException('Mitgliedschaft p40 ist noch aktiv');
        }
        $hookSeen[] = $a->getEmail();
        return 'membership p40 removed';
    },
);
$regFlow = new Z77\Module\Member\Services\RegistrationFlow(
    $accounts, $tokens, new MemberThrottle($base . '/throttle-r'),
    static fn(EmailMessage $m): bool => true, static fn(MemberAccount $a, array $i): bool => true,
    'https://example.test/member/main/register',
);
$pending = $accounts->register('reject@example.ch', 'Muster AG', 'Rita', 'Muster');
$refuse  = true;
$threw   = null;
try {
    $regFlow->reject($pending, $deletion);
} catch (RuntimeException $e) {
    $threw = $e->getMessage();
}
check('the project refuses (accountDeletionHook throws) → reject throws, the account is still there',
    $threw === 'Mitgliedschaft p40 ist noch aktiv' && $accounts->findByEmail('reject@example.ch') !== null);
$refuse = false;
$detail = $regFlow->reject($pending, $deletion);
check('reject asks the project FIRST (the hook sees the account) and deletes the account; the hook\'s fact comes back for the log',
    $hookSeen === ['reject@example.ch'] && $detail === 'membership p40 removed' && $accounts->findByEmail('reject@example.ch') === null);
$adSrc = (string) file_get_contents(__DIR__ . '/../packages/module-member/src/Services/AccountDeletion.php');
check('… logged as account.reject, and the operator\'s own device cookie is left alone (no revokeAll by operator)',
    str_contains($adSrc, "\$byOperator ? 'account.reject' : 'account.delete'") && str_contains($adSrc, "if (!\$byOperator) {\n            \$this->deviceKeys->revokeAll(\$account);"));
$ctlSrc = (string) file_get_contents(__DIR__ . '/../packages/module-member/src/Ui/AccountsControllerTrait.php');
check('the backend action shows the project\'s refusal instead of deleting', str_contains($ctlSrc, "return \$this->fetchError('Ablehnen nicht möglich: ' . \$e->getMessage());"));

echo "(F) one link, one sign-in: redeem is atomic (MEM-TOKEN-RACE-001)\n";
// Child processes, each its own PHP — the race is between requests, not inside one.
$child = $base . '/redeem-child.php';
file_put_contents($child, '<?php
define("ABS_BASE_PATH", $argv[1]);
require ' . var_export(str_replace('\\', '/', $autoload), true) . ';
spl_autoload_register(static function (string $class): void {
    $prefix = "Z77\\\\Module\\\\Member\\\\";
    if (str_starts_with($class, $prefix)) {
        $file = ' . var_export(str_replace('\\', '/', __DIR__ . '/../packages/module-member/src/'), true) . ' . str_replace("\\\\", "/", substr($class, strlen($prefix))) . ".php";
        if (is_file($file)) { require $file; }
    }
});
Z77\Core\DI::getInstance(true)->set("CacheManager", Z77\Core\Libraries\CacheManager::class, true);
$tokens = new Z77\Module\Member\Services\TokenService(new Z77\Persistence\Resolver\UnifiedEntityManager(new Z77\Persistence\Resolver\DataSourceResolver(["file" => "File"])));
while (microtime(true) < (float) $argv[3]) { usleep(1000); }
try {
    echo $tokens->redeem($argv[2], "login") !== null ? "WON" : "LOST";
} catch (Throwable $e) {
    echo "ERR " . get_class($e) . ": " . $e->getMessage();
}
');
$spawn = static function (string $plain, float $startAt) use ($child, $base): array {
    $cmd = [PHP_BINARY, $child, str_replace('\\', '/', $base), $plain, sprintf('%.6F', $startAt)];
    $pipes = [];
    $proc  = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    return [$proc, $pipes];
};
$collect = static function (array $run): string {
    [$proc, $pipes] = $run;
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    return trim($out);
};

$plain   = $tokens->issue('acc-race', 'login', 900);
$startAt = microtime(true) + 1.5;   // every child is booted by then
$runs    = [];
for ($i = 0; $i < 4; $i++) {
    $runs[] = $spawn($plain, $startAt);
}
$results = array_map($collect, $runs);
$won     = count(array_filter($results, static fn(string $r): bool => $r === 'WON'));
$lost    = count(array_filter($results, static fn(string $r): bool => $r === 'LOST'));
check('F1 four requests with the same link at the same moment: exactly one signs in, three get the dead-link answer', $won === 1 && $lost === 3, implode(' | ', $results));
check('F2 the link is used afterwards', $tokens->redeem($plain, 'login') === null);

// While someone holds the redeem cycle, a redeem waits for it (here: until the lock's time-out).
$plain2 = $tokens->issue('acc-race-2', 'login', 900);
$held   = (new Z77\Persistence\File\Storage\FileStorage())->withExclusiveLock(TokenService::REDEEM_LOCK, static function () use ($spawn, $collect, $plain2): string {
    return $collect($spawn($plain2, 0.0));
});
check('F3 a redeem does not pass a held redeem lock (it times out instead of reading)', str_starts_with($held, 'ERR RuntimeException') && str_contains($held, 'lock'), $held);
check('F4 … and the link stays live for the next try', $tokens->redeem($plain2, 'login') !== null);

// MEM-INVITE-REDEEM-001: the locked redemption is the precondition for the join hook, the
// operator notice and the account. The race is staged in one process: the accounts of this flow
// read through a resolver that runs a callback ONCE before the next account lookup — redeem()'s
// first lookup comes after inspect() and before the locked redemption, which is exactly the window
// a concurrent revocation hits.
$raceResolver = new class(['file' => 'File']) extends DataSourceResolver {
    public ?Closure $beforeAccountLookup = null;

    public function resolveEntity(string $className): Z77\Shared\Attributes\Entity
    {
        if ($className === MemberAccount::class && $this->beforeAccountLookup !== null) {
            $run = $this->beforeAccountLookup;
            $this->beforeAccountLookup = null;
            $run();
        }

        return parent::resolveEntity($className);
    }
};
$raceJoins   = [];
$raceNotices = 0;
$raceHolds   = false;
$raceMails   = [];
$raceFlow    = new InvitationFlow(
    new MemberAccounts(new UnifiedEntityManager($raceResolver)),
    $tokens,
    new MemberThrottle($base . '/throttle-f'),
    static function (EmailMessage $mail) use (&$raceMails): bool { $raceMails[] = $mail; return true; },
    static function (MemberAccount $a, array $i) use (&$raceNotices): bool { $raceNotices++; return true; },
    'https://example.test/member/main/register',
    static fn(string $ref): string => 'Projekt ' . $ref,
    static function (MemberAccount $a, string $ref) use (&$raceHolds): bool { return $raceHolds; },
    static function (MemberAccount $a, string $ref, ?string $by) use (&$raceJoins): void { $raceJoins[] = [$a->getEmail(), $ref, $by]; },
);
$invitePlain = static function (string $ref, string $email) use ($raceFlow, &$raceMails): string {
    $raceMails = [];
    $raceFlow->inviteAsOperator('Adrian Muster', 7, $ref, $email);
    return tokenFrom($raceMails[0] ?? new EmailMessage());
};
$revokeOnLookup = static function (string $plain, string $ref) use ($raceFlow, $raceResolver, $tokens): void {
    $id = (int) $raceFlow->inspect($plain)?->getId();
    $raceResolver->beforeAccountLookup = static function () use ($tokens, $id, $ref): void {
        $tokens->revokeInvite($id, $ref);
    };
};

// The owner's sequence: create, inspect, revoke, redeem.
$plain5 = $invitePlain('p50', 'f5@example.ch');
$live5  = $raceFlow->inspect($plain5) !== null;
$raceFlow->revoke('p50', (int) $raceFlow->inspect($plain5)?->getId());
$out5   = $raceFlow->redeem($plain5, 'Fünf', 'Person');
check('F5 create, inspect, revoke, redeem → DEAD, the join hook not called, no account',
    $live5 && $out5['outcome'] === InvitationFlow::DEAD && $raceJoins === [] && $raceNotices === 0 && $accounts->findByEmail('f5@example.ch') === null,
    json_encode([$live5, $out5['outcome'], $raceJoins, $raceNotices]));

// New address, revoked between inspect() and the locked redemption.
$plain6 = $invitePlain('p51', 'f6@example.ch');
$revokeOnLookup($plain6, 'p51');
$out6 = $raceFlow->redeem($plain6, 'Sechs', 'Person');
check('F6 new address, revoked after inspect(): DEAD, join hook 0×, no operator notice, the account just born is gone',
    $out6['outcome'] === InvitationFlow::DEAD && $raceJoins === [] && $raceNotices === 0 && $accounts->findByEmail('f6@example.ch') === null,
    json_encode([$out6['outcome'], $raceJoins, $raceNotices, $accounts->findByEmail('f6@example.ch')?->getId()]));

// Known address (the join), revoked between inspect() and the locked redemption.
$known7 = $accounts->register('f7@example.ch', null, 'Sieben', 'Person');
$plain7 = $invitePlain('p52', 'f7@example.ch');
$revokeOnLookup($plain7, 'p52');
$out7 = $raceFlow->redeem($plain7, null, null);
check('F7 known address, revoked after inspect(): DEAD, join hook 0×, no notice, the account untouched',
    $out7['outcome'] === InvitationFlow::DEAD && $raceJoins === [] && $raceNotices === 0 && $accounts->findByEmail('f7@example.ch') !== null,
    json_encode([$out7['outcome'], $raceJoins, $raceNotices]));

// «Already holds», revoked between inspect() and the locked redemption: DEAD, not ALREADY_TAKEN.
$plain8    = $invitePlain('p53', 'f7@example.ch');
$raceHolds = true;
$revokeOnLookup($plain8, 'p53');
$out8      = $raceFlow->redeem($plain8, null, null);
$raceHolds = false;
check('F8 «already holds», revoked after inspect(): DEAD, join hook 0×', $out8['outcome'] === InvitationFlow::DEAD && $raceJoins === [], json_encode([$out8['outcome'], $raceJoins]));

// Control: the same flow without a revocation redeems and tells the project once.
$plain9 = $invitePlain('p54', 'f9@example.ch');
$out9   = $raceFlow->redeem($plain9, 'Neun', 'Person');
check('F9 control: without a revocation the same flow redeems, join hook 1×, one notice',
    $out9['outcome'] === InvitationFlow::REDEEMED && $raceJoins === [['f9@example.ch', 'p54', 'operator:7']] && $raceNotices === 1,
    json_encode([$out9['outcome'], $raceJoins, $raceNotices]));

// clean up the temp installation
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $f) { $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
rmdir($base);

echo "\n{$pass} ok, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
