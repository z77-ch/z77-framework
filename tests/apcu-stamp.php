<?php

/**
 * APCu cross-process invalidation harness (CLI) — CACHE-CLI-001.
 *
 * APCu is per process tree: a cron job's apcu_delete() never reaches the
 * FPM pool. The stamp file (var/lib/apcu.stamp) is the only thing both
 * sides see. This harness plays the real scenario, not a simulation: the
 * "web" is this process, the "cron" is a CHILD php process with its own
 * APCu pool that writes (clearAllApcu) and dies.
 *
 * Section 7 (CACHE-FLUSH-001): a request's end-of-request flush() never
 * writes back what it read before another request cleared the pool; 7g/7h
 * (CACHE-GEN-ENVELOPE-001): an entry of another generation reads as a miss.
 *
 * Section 8 (CACHE-STAMP-SHARED-001): two releases share the stamp in
 * var/lib — a clear on one release wipes the other's pool.
 * Section 9 (CACHE-STAMP-WARN-001): a stamp that cannot be touched warns.
 *
 * Needs APCu in CLI: php -d apc.enable_cli=1 tests/apcu-stamp.php
 */

require __DIR__ . '/../packages/kernel/core/src/Libraries/Cache/DataCache.php';
require __DIR__ . '/../packages/kernel/core/src/Libraries/Cache/PageCache.php';
require __DIR__ . '/../packages/kernel/core/src/Libraries/Cache/GeneratedPhpCache.php';
require __DIR__ . '/../packages/kernel/core/src/Libraries/CacheManager.php';

use Z77\Core\Libraries\Cache\DataCache;
use Z77\Core\Libraries\CacheManager;

if (!function_exists('apcu_enabled') || !apcu_enabled()) {
    fwrite(STDERR, "APCu not enabled in CLI — run with: php -d apc.enable_cli=1 tests/apcu-stamp.php\n");
    exit(2);
}

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}\n"; }
}

$dir   = sys_get_temp_dir() . '/z77-apcu-stamp-' . getmypid();
$stamp = $dir . '/apcu.stamp';
$base  = '/installation/under/test';
mkdir($dir, 0700, true);

/** A fresh web request: new DataCache, boot-time stamp sync. */
function request(string $base, string $stamp): DataCache
{
    $c = new DataCache($base);
    $c->setStampPath($stamp);
    return $c;
}

/** The cron: a separate php process with its own APCu pool. */
function cronWrite(string $base, string $stamp): void
{
    $code = sprintf(
        'require %s; $c = new Z77\Core\Libraries\Cache\DataCache(%s); $c->setStampPath(%s); $c->clearAllApcu();',
        var_export(__DIR__ . '/../packages/kernel/core/src/Libraries/Cache/DataCache.php', true),
        var_export($base, true),
        var_export($stamp, true)
    );
    $cmd = sprintf('%s -d apc.enable_cli=1 -r %s', escapeshellarg(PHP_BINARY), escapeshellarg($code));
    exec($cmd, $out, $rc);
    if ($rc !== 0) {
        throw new RuntimeException("cron child failed: " . implode("\n", $out));
    }
}

echo "1. warm pool survives a request boundary without any write\n";
$web = request($base, $stamp);
$web->set('NavigationService', ['all'], ['home', 'about'], cachePersist: true);
$web->flush();
$web2 = request($base, $stamp);
check('value visible in next request', $web2->get('NavigationService', ['all']) === ['home', 'about']);

echo "2. a CLI write in another process invalidates the web pool\n";
cronWrite($base, $stamp);
$web3 = request($base, $stamp);
check('stale index gone after cron write', $web3->get('NavigationService', ['all']) === null);

echo "3. same-second sequence: fill, cron write, read — all within one second\n";
$web4 = request($base, $stamp);
$web4->set('NavigationService', ['all'], ['v2'], cachePersist: true);
$web4->flush();
$before = filemtime($stamp);
cronWrite($base, $stamp);
clearstatcache();
check('stamp advanced strictly (monotonic bump)', filemtime($stamp) > $before);
$web5 = request($base, $stamp);
check('stale index gone despite same-second write', $web5->get('NavigationService', ['all']) === null);

echo "4. web-side write keeps its own pool in sync (no double wipe next request)\n";
$web6 = request($base, $stamp);
$web6->clearAllApcu();
$web6->set('NavigationService', ['all'], ['v3'], cachePersist: true);
$web6->flush();
$web7 = request($base, $stamp);
check('value written after own clear survives', $web7->get('NavigationService', ['all']) === ['v3']);

echo "5. a sibling installation is untouched by the cron write\n";
$other = new DataCache('/some/other/installation');
$other->set('NavigationService', ['all'], ['theirs'], cachePersist: true);
$other->flush();
cronWrite($base, $stamp);
check('other pool prefix keeps its value', (new DataCache('/some/other/installation'))->get('NavigationService', ['all']) === ['theirs']);

echo "6. the per-installation namespace needs no configuration\n";
// Sibling installations on one hosting account share a long path prefix;
// only the hash of the FULL path keeps them apart. This is why the former
// bootstrap key `apcuCachePrefix` (written, never read) was removed 2026-11-15.
$siteA = '/home/acct/public_html/site-a.ch/releases/1.0.0';
$siteB = '/home/acct/public_html/site-b.ch/releases/1.0.0';
check('sibling paths get different pool prefixes', DataCache::poolPrefixFor($siteA) !== DataCache::poolPrefixFor($siteB));
check('every key starts with the installation pool prefix',
    str_starts_with((new DataCache($siteA))->generateKey('X', ['k']), DataCache::poolPrefixFor($siteA) . '::'));
$bootstrapDefaults = require __DIR__ . '/../packages/kernel/core/src/Config/bootstrap.default.inc.php';
check('bootstrap defaults carry no dead apcuCachePrefix key', !array_key_exists('apcuCachePrefix', $bootstrapDefaults));
// CACHE-KEY-ENCODE-001: components are encoded losslessly, and a ':' cannot
// forge the '::' separator that clear() matches on.
$keyer = new DataCache($siteA);
check('distinct components stay distinct keys (a/b vs a_b)', $keyer->generateKey('X', ['a/b']) !== $keyer->generateKey('X', ['a_b']));
check('a colon inside a component is encoded, not a separator', $keyer->generateKey('X', ['a::b']) === DataCache::poolPrefixFor($siteA) . '::X::a%3A%3Ab');

echo "7. no write-back of a stale read (CACHE-FLUSH-001)\n";
// Request A reads the ACL index, request B revokes a grant (entity write →
// clearAllApcu()) and ends, A ends last: A's flush must not store the old index.
$a = request($base, $stamp);
$a->set('AclService', ['aces'], ['u1' => 'write'], cachePersist: true);
$b = request($base, $stamp);
$b->clearAllApcu();
$b->flush();
$a->flush();
check('7a a flush after another request\'s clear writes nothing back', request($base, $stamp)->get('AclService', ['aces']) === null);
$c = request($base, $stamp);
$c->set('AclService', ['aces'], ['u1' => 'read'], cachePersist: true);
$c->flush();
check('7b the request after it writes as usual', request($base, $stamp)->get('AclService', ['aces']) === ['u1' => 'read']);
$d = request($base, $stamp);
$d->set('AclService', ['folders'], ['f1'], cachePersist: true);
(new DataCache($base))->clear('AclService');
$d->flush();
check('7c a class clear() counts too', request($base, $stamp)->get('AclService', ['folders']) === null);
$f = request($base, $stamp);
$f->set('NavigationService', ['all'], ['v4'], cachePersist: true);
$e = request($base, $stamp);
$e->clearAllApcu();
$e->set('AclService', ['aces'], ['u2' => 'read'], cachePersist: true);
$e->flush();
$f->flush();
check('7d a request that cleared itself writes what it read after its clear', request($base, $stamp)->get('AclService', ['aces']) === ['u2' => 'read']);
check('7e …while a request that started before that clear writes nothing', request($base, $stamp)->get('NavigationService', ['all']) === null);
apcu_delete(DataCache::poolPrefixFor($base) . '::__generation');
$g = request($base, $stamp);
$g->set('NavigationService', ['all'], ['v5'], cachePersist: true);
$g->flush();
check('7f an evicted generation is created again — the pool keeps working', request($base, $stamp)->get('NavigationService', ['all']) === ['v5']);
// 7g/7h (CACHE-GEN-ENVELOPE-001): a half-done wipe — the generation is replaced,
// the keys are not deleted yet. Simulated by storing a new generation by hand.
$genKey = DataCache::poolPrefixFor($base) . '::__generation';
$h = request($base, $stamp);
$h->set('AclService', ['aces'], ['u1' => 'write'], cachePersist: true);
$h->flush();
$visibleBefore = request($base, $stamp)->get('AclService', ['aces']) === ['u1' => 'write'];
apcu_store($genKey, 'g2-by-hand', 0);
$i = request($base, $stamp);
check('7g an entry of the old generation still in APCu reads as a miss for a new request',
    $visibleBefore
    && apcu_exists((new DataCache($base))->generateKey('AclService', ['aces']))
    && $i->get('AclService', ['aces']) === null);
$i->set('AclService', ['rights', 'u1'], 'read', cachePersist: true);
$i->flush();
$visibleInG2 = request($base, $stamp)->get('AclService', ['rights', 'u1']) === 'read';
apcu_store($genKey, 'g3-by-hand', 0);
check('7h a right that request set is gone for the next request once the generation moved again',
    $visibleInG2 && request($base, $stamp)->get('AclService', ['rights', 'u1']) === null);
$legacy = new DataCache($base);
apcu_store($legacy->generateKey('AclService', ['legacy']), ['u1' => 'write'], 0);
check('7i a value without an envelope (written before the envelope) reads as a miss',
    request($base, $stamp)->get('AclService', ['legacy']) === null);

echo "8. the stamp is shared across releases (CACHE-STAMP-SHARED-001)\n";
// Two releases of ONE installation: their own pools (the prefix hashes the
// release path), ONE stamp in the shared var/lib — they write the same data/.
$sharedStamp = $dir . '/shared/var/lib/apcu.stamp';
mkdir(dirname($sharedStamp), 0700, true);
$relA = '/home/acct/site.ch/releases/A';
$relB = '/home/acct/site.ch/releases/B';
$a8 = request($relA, $sharedStamp);
$a8->set('AclService', ['aces'], ['u1' => 'write'], cachePersist: true);
$a8->flush();
$warmA = request($relA, $sharedStamp)->get('AclService', ['aces']) === ['u1' => 'write'];
$b8 = request($relB, $sharedStamp);
$b8->clearAllApcu();
check('8a a clear on release B wipes release A\'s pool on A\'s next request',
    $warmA && request($relA, $sharedStamp)->get('AclService', ['aces']) === null);
$site = $dir . '/site';
$manager = new CacheManager();
$manager->setCacheDir($site . '/var/cache');
$manager->clearAllApcu();
check('8b CacheManager puts the stamp into var/lib next to var/cache, not into var/cache',
    is_file($site . '/var/lib/apcu.stamp') && !file_exists($site . '/var/cache/apcu.stamp'));

echo "9. a stamp that cannot be touched is reported (CACHE-STAMP-WARN-001)\n";
$missingStamp = $dir . '/no-such-dir/apcu.stamp';
$warnings = [];
set_error_handler(static function (int $no, string $msg) use (&$warnings): bool {
    if ($no === E_USER_WARNING) {
        $warnings[] = $msg;
    }
    return true;
});
$w = request($base . '-warn', $missingStamp);
$w->clearAllApcu();
$w->clearAllApcu();
restore_error_handler();
check('9a the failed touch raises E_USER_WARNING naming the stamp path',
    count($warnings) >= 1 && str_contains($warnings[0], $missingStamp));
check('9b …once per process, not on every invalidation', count($warnings) === 1);

// cleanup
(new DataCache($base))->clearAllApcu();
(new DataCache('/some/other/installation'))->clearAllApcu();
(new DataCache($relA))->clear();
(new DataCache($relB))->clear();
(new DataCache($base . '-warn'))->clear();
(new DataCache(defined('ABS_BASE_PATH') ? ABS_BASE_PATH : ''))->clear();
@unlink($stamp);
@unlink($sharedStamp);
@rmdir(dirname($sharedStamp));
@rmdir(dirname($sharedStamp, 2));
@rmdir(dirname($sharedStamp, 3));
@unlink($site . '/var/lib/apcu.stamp');
@rmdir($site . '/var/lib');
@rmdir($site . '/var/cache');
@rmdir($site . '/var');
@rmdir($site);
@rmdir($dir);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
