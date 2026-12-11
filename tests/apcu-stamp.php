<?php

/**
 * APCu cross-process invalidation harness (CLI) — CACHE-CLI-001.
 *
 * APCu is per process tree: a cron job's apcu_delete() never reaches the
 * FPM pool. The stamp file (var/cache/apcu.stamp) is the only thing both
 * sides see. This harness plays the real scenario, not a simulation: the
 * "web" is this process, the "cron" is a CHILD php process with its own
 * APCu pool that writes (clearAllApcu) and dies.
 *
 * Section 7 (CACHE-FLUSH-001): a request's end-of-request flush() never
 * writes back what it read before another request cleared the pool.
 *
 * Needs APCu in CLI: php -d apc.enable_cli=1 tests/apcu-stamp.php
 */

require __DIR__ . '/../packages/kernel/core/src/Libraries/Cache/DataCache.php';

use Z77\Core\Libraries\Cache\DataCache;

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

// cleanup
(new DataCache($base))->clearAllApcu();
(new DataCache('/some/other/installation'))->clearAllApcu();
@unlink($stamp);
@rmdir($dir);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
