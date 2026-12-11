<?php

/**
 * DMS seal and chain-depth harness (CLI, temp installation, no server, no database) —
 * DMS-DEPTH-001 and DMS-SEAL-MOVE-001 (documents.md).
 *
 * What is load-bearing:
 *
 *   A. Fail closed beyond the chain limit (`Folder::MAX_CHAIN`): a document deeper than the limit
 *      under a sealed partition reads `sealed` (the walk used to stop short of the seal and say
 *      `protected`), cannot be opened, and under a public partition reads `sealed` too; under an
 *      inactive partition its chain is inactive (AclService::canRead as well); it has no public
 *      path. A document exactly at the limit still reads normally.
 *   B. The limit on the tree: `FolderService::add()` refuses a folder one level too deep and takes
 *      one at the limit; `move()` refuses a subtree that would end too deep, takes one that fits,
 *      and refuses any target whose own chain is beyond the limit.
 *   C. The seal on a move (X1, owner 2026-12-11): out of a sealed area only ADMIN and SUPER_USER —
 *      a document and a folder, also straight into a public folder; an editor with `manage`
 *      everywhere is refused, may still move within the sealed ground and may move a document
 *      that carries its own `sealed`.
 *
 * Run: php tests/dms-seal-depth.php
 */

$repo = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($repo . '/vendor/autoload.php')) {
    fwrite(STDERR, "dms-seal-depth: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $repo . '/vendor/autoload.php';
require_once $repo . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
require __DIR__ . '/support/real-flow-site.php';

use Z77\Core\DI;
use Z77\Module\Dms\Entities\Folder;
use Z77\Module\Dms\Services\AclService;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Module\Dms\Services\FolderService;
use Z77\Module\Dms\ValueObjects\Principal;
use Z77\Shared\Auth\AuthUser;

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? " — {$got}" : '') . "\n"; }
}

function removeTree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        @unlink($path);
        return;
    }
    if (!is_dir($path)) {
        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            removeTree($path . '/' . $entry);
        }
    }
    @rmdir($path);
}

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-seal-depth-' . getmypid() . '-' . bin2hex(random_bytes(3));
$site = $base . '/site';
mkdir($base, 0777, true);
register_shutdown_function(static function () use ($base): void {
    removeTree($base);
});

realFlowSite($site, $repo, [
    ['id' => 9, 'username' => 'chef', 'name' => 'Max Muster', 'email' => 'max@example.ch', 'password_hash' => 'x', 'roles' => ['superUser'], 'sort_key' => 0],
]);
// The DMS on the installation (as tests/dms-activity.php wires it).
$finder = (string) file_get_contents($site . '/config/fileFinder.inc.php');
file_put_contents($site . '/config/fileFinder.inc.php', str_replace(
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),",
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),\n        'Z77\\\\Module\\\\Dms\\\\' => \$entry('module-dms'),",
    $finder
));
$modules = (string) file_get_contents($site . '/config/moduleManager.inc.php');
file_put_contents($site . '/config/moduleManager.inc.php', (string) preg_replace("/('backend' =>\s*array \(\s*\),)/", "$1\n    'dms' => array (),", $modules));

// ── the tree ──────────────────────────────────────────────────────────────────────
// 1 Drive · 2 Tresor (sealed) › 3 Innen · 4 Offen (public) · 5 Arbeit › 10..57 (48 links:
// folder 57 sits exactly at the limit, 50 links with the drive root) · 6 Tief (sealed) › 200..259
// and 7 Still (public, inactive) › 300..359 (60 links each: beyond the limit, legacy data that
// no add or move could build any more).
$folder = static fn (int $id, ?int $parent, string $name, ?string $mode = null, array $extra = []): array => $extra + ['id' => $id, 'name' => $name, 'active' => true, 'slug' => strtolower($name), 'delivery_mode' => $mode, 'sort_key' => $id, 'parent_id' => $parent, 'system' => false];
$folders = [
    $folder(1, null, 'Drive', null, ['key' => 'drive', 'system' => true]),
    $folder(2, 1, 'Tresor', 'sealed'),
    $folder(3, 2, 'Innen'),
    $folder(4, 1, 'Offen', 'public'),
    $folder(5, 1, 'Arbeit'),
    $folder(6, 1, 'Tief', 'sealed'),
    $folder(7, 1, 'Still', 'public', ['active' => false]),
    $folder(8, 2, 'Innen2'),
];
$chain = static function (int $from, int $count, int $parent, string $prefix) use ($folder, &$folders): int {
    for ($i = 0; $i < $count; $i++) {
        $folders[] = $folder($from + $i, $parent, $prefix . $i);
        $parent    = $from + $i;
    }
    return $parent;
};
$atLimit = $chain(10, 48, 5, 'a');
$deepSealed = $chain(200, 60, 6, 'b');
$deepInactive = $chain(300, 60, 7, 'c');

$pdf  = "%PDF-1.4\n" . str_repeat('x', 91);
$rows = [];
$seed = static function (int $id, int $folderId, string $slug, ?string $mode = null) use ($site, $pdf, &$rows): void {
    mkdir("{$site}/data/blobs/0/{$id}", 0777, true);
    file_put_contents("{$site}/data/blobs/0/{$id}/orig.pdf", $pdf);
    $rows[] = ['id' => $id, 'folder_id' => $folderId, 'display_name' => "{$slug}.pdf", 'original_name' => "{$slug}.pdf", 'ext' => 'pdf', 'mime_type' => 'application/pdf',
        'kind' => 'pdf', 'size_bytes' => strlen($pdf), 'checksum' => hash('sha256', $pdf), 'active' => true, 'slug' => $slug, 'sort_key' => $id, 'variants' => [], 'delivery_mode' => $mode];
};
$seed(1, 3, 'vertrag');
$seed(2, $atLimit, 'grenze');
$seed(3, $deepSealed, 'tief');
$seed(4, $deepInactive, 'still');
$seed(5, 3, 'eigen', 'sealed');
$seed(6, 3, 'zweiter');
mkdir($site . '/data/documents', 0777, true);
file_put_contents($site . '/data/documents/documents.json', json_encode($rows, JSON_PRETTY_PRINT));
file_put_contents($site . '/data/documents/folders.json', json_encode($folders, JSON_PRETTY_PRINT));
// An editor and an admin each hold `manage` on every partition: the ACL lets both move anything.
$aces = [];
foreach ([2, 4, 5, 6, 7] as $i => $partition) {
    $aces[] = ['id' => 2 * $i + 1, 'resource_type' => 'folder', 'resource_id' => $partition, 'subject_type' => 'role', 'subject_id' => 'editor', 'rights' => 'manage'];
    $aces[] = ['id' => 2 * $i + 2, 'resource_type' => 'folder', 'resource_id' => $partition, 'subject_type' => 'role', 'subject_id' => 'admin', 'rights' => 'manage'];
}
file_put_contents($site . '/data/documents/access_control.json', json_encode($aces, JSON_PRETTY_PRINT));

define('ABS_BASE_PATH', $site);
ini_set('log_errors', '1');
ini_set('error_log', $base . '/cli.log');

/** The session as AuthService gives it. */
final class SealFakeAuth
{
    public function __construct(public AuthUser $user) {}
    public function getCurrentUser(): AuthUser { return $this->user; }
}
$super  = new AuthUser(['id' => 9, 'user_name' => 'chef', 'roles' => ['superUser'], 'realm' => AuthUser::REALM_BACKEND]);
$admin  = new AuthUser(['id' => 7, 'user_name' => 'erna', 'roles' => ['admin'], 'realm' => AuthUser::REALM_BACKEND]);
$editor = new AuthUser(['id' => 8, 'user_name' => 'hans', 'roles' => ['editor'], 'realm' => AuthUser::REALM_BACKEND]);
$auth   = new SealFakeAuth($super);
DI::getInstance(true)
    ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
    ->set('FileFinder', fn ($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
    ->set('ConfigManager', fn ($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
    ->set('ModuleManager', fn ($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
    ->set('I18n', fn ($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
    ->set('DataSourceResolver', fn () => new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File']), true)
    ->set('UnifiedEntityManager', fn ($c) => new \Z77\Persistence\Resolver\UnifiedEntityManager($c->get('DataSourceResolver')), true)
    ->set('AuthService', fn () => $auth, true);
DI::getCacheManager()->setCacheDir($site . '/var/cache');

/** The exception class a call ends with, '' when it returns. */
$throws = static function (callable $work): string {
    try {
        $work();
        return '';
    } catch (\Throwable $e) {
        return $e::class;
    }
};
$doc       = static fn (int $id) => DocumentService::create()->get($id);
$mode      = static fn (int $id): string => DocumentService::create()->effectiveDeliveryMode($doc($id));
$parentOf  = static fn (int $id): ?int => DI::getUnifiedEntityManager()->getRepository(Folder::class)->find($id)?->getParentId();
$slugPath  = static fn (int $id): string => (string) (new ReflectionMethod(DocumentService::class, 'folderSlugPath'))->invoke(DocumentService::create(), $doc($id));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "A. Fail closed beyond the chain limit\n";
check('the limit is one shared constant of 50 links, the drive root included', Folder::MAX_CHAIN === 50);
check('A. a document exactly at the limit: inherited `protected`, active chain, a public path', $mode(2) === 'protected' && DocumentService::create()->isActiveChain($doc(2)) && $slugPath(2) !== '', $mode(2) . ' / ' . $slugPath(2));
check('A. too deep under a SEALED partition: `sealed` (the seal lies above the cut)', $mode(3) === 'sealed', $mode(3));
check('A. … opening it is refused', $throws(static fn () => DocumentService::create()->setDeliveryMode(3, 'public')) === \InvalidArgumentException::class && $mode(3) === 'sealed');
check('A. … and it has no public path', $slugPath(3) === '');
check('A. too deep under a public, INACTIVE partition: `sealed`, not served', $mode(4) === 'sealed' && !DocumentService::create()->isPubliclyDelivered($doc(4)), $mode(4));
check('A. … its chain counts as inactive (DocumentService)', DocumentService::create()->isActiveChain($doc(4)) === false);
check('A. … and in the ACL output gate, even for a super-user', AclService::create()->canRead(Principal::fromAuthUser($super), $doc(4)) === false);
check('A. … while the document at the limit passes the ACL output gate', AclService::create()->canRead(Principal::fromAuthUser($super), $doc(2)) === true);
$deepFolder = DI::getUnifiedEntityManager()->getRepository(Folder::class)->find($deepInactive);
check('A. a folder too deep: `sealed`', DocumentService::create()->effectiveFolderDeliveryMode($deepFolder) === 'sealed');

// ═══════════════════════════════════════════════════════════════════════════════════
echo "B. The limit on the tree\n";
$auth->user = $super;
check('B. add() one level beyond the limit: refused', $throws(static fn () => FolderService::create()->add($atLimit, 'Zu tief')) === \InvalidArgumentException::class);
$fits = FolderService::create()->add($atLimit - 1, 'Passt');
check('B. add() at the limit: created', $fits->getId() !== null && $parentOf((int) $fits->getId()) === $atLimit - 1);
check('B. add() under a chain already beyond the limit: refused', $throws(static fn () => FolderService::create()->add($deepSealed, 'Nein')) === \InvalidArgumentException::class);
// Folder 10 carries 47 levels below it: under «Innen» (3 links) it would end at 51.
check('B. move() of a subtree that would end too deep: refused, nothing moved', $throws(static fn () => FolderService::create()->move(10, 3)) === \InvalidArgumentException::class && $parentOf(10) === 5);
check('B. move() of the same subtree where it fits (under «Offen», 2 links): moved', $throws(static fn () => FolderService::create()->move(10, 4)) === '' && $parentOf(10) === 4);
FolderService::create()->move(10, 5);
check('B. move() into a chain beyond the limit: refused', $throws(static fn () => FolderService::create()->move(8, $deepSealed)) === \InvalidArgumentException::class && $parentOf(8) === 2);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "C. The seal on a move\n";
$auth->user = $editor;
check('C. an editor with `manage` moves a document out of the vault into a public folder: refused', $throws(static fn () => DocumentService::create()->move(1, 4)) === \RuntimeException::class && $doc(1)->getFolderId() === 3);
check('C. … into a plain folder: refused too', $throws(static fn () => DocumentService::create()->move(1, 5)) === \RuntimeException::class && $mode(1) === 'sealed');
check('C. … within the sealed ground: moved', $throws(static fn () => DocumentService::create()->move(6, 8)) === '' && $doc(6)->getFolderId() === 8);
check('C. … a document with its own `sealed`: moved, it stays sealed', $throws(static fn () => DocumentService::create()->move(5, 5)) === '' && $mode(5) === 'sealed');
check('C. … a folder out of the vault: refused', $throws(static fn () => FolderService::create()->move(3, 5)) === \RuntimeException::class && $parentOf(3) === 2);
$auth->user = $admin;
check('C. an ADMIN moves the document straight into a public folder: moved, now public', $throws(static fn () => DocumentService::create()->move(1, 4)) === '' && $mode(1) === 'public', $mode(1));
check('C. … a folder out of the vault: moved', $throws(static fn () => FolderService::create()->move(3, 5)) === '' && $parentOf(3) === 5);
$auth->user = $super;
FolderService::create()->move(3, 2);
DocumentService::create()->move(1, 3);
check('C. a SUPER_USER takes the document back into the vault and out again: moved', $mode(1) === 'sealed' && $throws(static fn () => DocumentService::create()->move(1, 5)) === '' && $mode(1) === 'protected');
$auth->user = $editor;
check('C. an editor moves a plain document INTO the vault: allowed (the seal only guards the way out)', $throws(static fn () => DocumentService::create()->move(1, 3)) === '' && $mode(1) === 'sealed');

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
