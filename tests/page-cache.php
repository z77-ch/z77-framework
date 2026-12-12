<?php

/**
 * PageCache harness (CLI) — PAGE-CACHE-GEN-001 (external review EXT-CACHE-03, -04, -06).
 *
 * A. the generation fence: a render that started before an invalidation is
 *    not stored after it (set() with the marker read before the clear).
 * B. the mtime ETag is strictly increasing across invalidations, also when
 *    the page is rewritten in the same second.
 * C. deleting never follows a link: a link inside pages/ is removed itself,
 *    its target (with a sentinel file) survives; a pages/ root that is a link
 *    is refused.
 *
 * Links are created as symlink() where the platform allows it and as an NTFS
 * junction (`mklink /J`) on Windows — the template of tests/zip-archiver-symlinks.php.
 *
 * Run: php tests/page-cache.php
 * Uses a throwaway directory in the system temp; removed at shutdown.
 */

$root = dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Z77\\Core\\';
    if (str_starts_with($class, $prefix)) {
        $file = $root . '/packages/kernel/core/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

use Z77\Core\Http\Response\HtmlResponse;
use Z77\Core\Libraries\Cache\PageCache;
use Z77\Core\Libraries\Cache\PageIdentity;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n"; }
}

/** Directory link: symlink where allowed, NTFS junction on Windows. */
function makeDirLink(string $target, string $link): bool
{
    if (@symlink($target, $link)) {
        clearstatcache(true);
        return true;
    }
    if (DIRECTORY_SEPARATOR === '\\') {
        exec('cmd /c mklink /J "' . str_replace('/', '\\', $link) . '" "'
            . str_replace('/', '\\', $target) . '" 2>NUL', $out, $rc);
        clearstatcache(true);
        return $rc === 0;
    }
    return false;
}

/** True when the path still exists as a link or directory entry of any kind. */
function entryExists(string $p): bool
{
    clearstatcache(true);
    return file_exists($p) || is_link($p) || @lstat($p) !== false;
}

/** Removes a tree without following links (symlink: unlink, junction: rmdir). */
function rrm(string $dir): void
{
    foreach (@scandir($dir) ?: [] as $e) {
        if ($e === '.' || $e === '..') {
            continue;
        }
        $p = $dir . '/' . $e;
        clearstatcache(true, $p);
        $isLink = is_link($p);
        clearstatcache(true, $p); // Windows: is_link() poisons the next is_dir() on a junction
        $real = realpath($p);
        $isLink = $isLink || ($real !== false && is_dir($p)
            && strtolower(str_replace('\\', '/', $real)) !== strtolower(str_replace('\\', '/', (string) realpath($dir)) . '/' . $e));
        if ($isLink) {
            @unlink($p) || @rmdir($p);
        } elseif (is_dir($p)) {
            rrm($p);
        } else {
            @unlink($p);
        }
    }
    @rmdir($dir);
}

$work = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-page-cache-' . getmypid();
register_shutdown_function(static function () use ($work): void {
    rrm($work);
});
mkdir($work . '/var/cache', 0700, true);

$cache = new PageCache();
$cache->setCacheDir($work . '/var/cache');
$id    = new PageIdentity('de', 'frontend', 'main', 'index', 'legal');
$file  = $work . '/var/cache/pages/de/frontend/main/index/legal.html';

echo "A. a render that started before an invalidation is not stored\n";
$before = $cache->generation();
$cache->clearAll();
check('A1 clearAll() moves the marker', $cache->generation() > $before, "before {$before}, after {$cache->generation()}");
$etag = $cache->set($id, HtmlResponse::fromCache('<p>old render</p>', 0), 600, $before);
clearstatcache(true);
check('A2 set() with the marker from before the clear writes nothing', $etag === null && !is_file($file),
    'etag ' . var_export($etag, true) . ', file ' . (is_file($file) ? 'present' : 'absent'));
check('A3 …and get() is a miss', $cache->get($id) === null);
$etag = $cache->set($id, HtmlResponse::fromCache('<p>new render</p>', 0), 600, $cache->generation());
$hit  = $cache->get($id);
check('A4 set() with the current marker stores as usual', is_int($etag) && $hit !== null && $hit->getHtml() === '<p>new render</p>');
$g = $cache->generation();
$cache->invalidateController('frontend', 'main', 'index');
check('A5 invalidateController() moves the marker too', $cache->generation() > $g);
$g = $cache->generation();
$cache->invalidate($id);
check('A6 invalidate() moves the marker too', $cache->generation() > $g);

echo "B. the ETag is strictly increasing across invalidations\n";
$first = $cache->set($id, HtmlResponse::fromCache('<p>v1</p>', 0), 600, $cache->generation());
$cache->clearAll();
$second = $cache->set($id, HtmlResponse::fromCache('<p>v2</p>', 0), 600, $cache->generation());
check('B1 set, clearAll, set (same second): the second mtime is greater than the first',
    is_int($first) && is_int($second) && $second > $first, "first {$first}, second {$second}");
check('B2 the stored entry carries that mtime as its ETag', $cache->getMtime($id) === $second);
$cache->clearAll();
$cache->clearAll();
$third = $cache->set($id, HtmlResponse::fromCache('<p>v3</p>', 0), 600);
check('B3 two clears in a row still move the ETag past the last one', is_int($third) && $third > $second + 1, "second {$second}, third {$third}");

echo "C. deleting never follows a link\n";
$outside = $work . '/outside';
mkdir($outside, 0700, true);
file_put_contents($outside . '/sentinel.txt', 'keep');
$linkDir = $work . '/var/cache/pages/de/frontend/linked';
@mkdir(dirname($linkDir), 0700, true);
$linked = makeDirLink($outside, $linkDir);
check('C1 a directory link inside pages/ could be created', $linked);
$cache->clearAll();
check('C2 clearAll() leaves the link target and its sentinel alone', is_file($outside . '/sentinel.txt'));
check('C3 …and removes the link itself', !entryExists($linkDir));

$moduleLink = $work . '/var/cache/pages/de/linkedmodule';
@mkdir(dirname($moduleLink), 0700, true);
makeDirLink($outside, $moduleLink);
$cache->invalidateModule('linkedmodule');
check('C4 invalidateModule() on a module directory that is a link keeps the sentinel', is_file($outside . '/sentinel.txt'));

$cache2 = new PageCache();
$cache2->setCacheDir($work . '/linked-root');
mkdir($work . '/linked-root', 0700, true);
makeDirLink($outside, $work . '/linked-root/pages');
$refused = false;
try {
    $cache2->clearAll();
} catch (\RuntimeException $e) {
    $refused = str_contains($e->getMessage(), 'link');
}
check('C5 clearAll() refuses a pages/ root that is a link', $refused);
check('C6 …and the sentinel behind it survives', is_file($outside . '/sentinel.txt'));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
