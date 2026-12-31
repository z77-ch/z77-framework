<?php

/**
 * DMS active content, the real flow (CLI, temp installation, PHP's built-in server) — DMS-ACTIVE-001.
 *
 * `tests/dms-active-content.php` proves the parts; this one proves they are wired: the kernel, the
 * routing, `OutputController`, the backend's Drive mount. The built-in server plays a web server
 * that serves an existing file itself, like Apache, but it does not read `.htaccess`. What is
 * load-bearing:
 *
 *   (A) `/media`, public, an HTML, SVG and XML document and a JPEG polyglot named `.html`: answered
 *       safely by PHP, every hit, and no copy is written; the SVG is its original bytes (no clean
 *       copy for SVG, owner 2026-12-26); a Lottie animation (DMS-PASS-TYPE-001) the same, as JSON; a HEIC (an image format without a public copy, ADR-016
 *       addendum 2026-12-26): 404, no copy;
 *   (B) `/media`, public, a JPEG and a PDF: the copy is written, the next hit is static; a JPEG
 *       with EXIF (GPS, camera) is delivered WITHOUT it, with the public copy's ETag, the static
 *       copy too;
 *   (C) one request to a non-existent `/media/...` path repairs an old installation: guards replaced,
 *       `.html`/`.svg`/`.xml` copies gone, `.jpg`/`.pdf` and hand-placed files kept, a hand-placed
 *       tree beside the partition untouched and served, and the swept path falls through to PHP;
 *   (D) the backend's preview (the «Öffnen» link) and download, signed in; no session, no bytes;
 *       the download of the JPEG with EXIF is the original, metadata included;
 *   (E) opening the Drive repairs an installation too; it names the withheld original (HEIC).
 *
 * Run: php tests/dms-active-content-flow.php
 */

$root = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($root . '/vendor/autoload.php')) {
    fwrite(STDERR, "dms-active-content-flow: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require __DIR__ . '/support/real-flow-site.php';
require __DIR__ . '/support/TestJpeg.php';
require __DIR__ . '/support/TestAnimation.php';

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? "\n       got: {$got}" : '') . "\n"; }
}

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-active-flow-' . getmypid();
$site = $base . '/site';
mkdir($base . '/sessions', 0777, true);
$hash = password_hash('Passwort-Sehr-Lang-1', PASSWORD_BCRYPT, ['cost' => 4]);
realFlowSite($site, $root, [['id' => 1, 'username' => 'max', 'name' => 'Max Muster', 'email' => 'max.muster@example.ch',
    'password_hash' => $hash, 'roles' => ['superUser'], 'sort_key' => 0]]);

// The DMS on top of the minimal installation: its module, its namespace, its data.
$file = $site . '/config/moduleManager.inc.php';
file_put_contents($file, str_replace("'backend' => \n", "'dms' => [], 'backend' => \n", (string) file_get_contents($file)));
$file = $site . '/config/fileFinder.inc.php';
$finder = (string) file_get_contents($file);
file_put_contents($file, str_replace("        'Z77\\\\Module\\\\Backend\\\\'", "        'Z77\\\\Module\\\\Dms\\\\'      => \$entry('module-dms'),\n        'Z77\\\\Module\\\\Backend\\\\'", $finder));

$assets = $root . '/packages/module-dms/res/assets';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($assets, FilesystemIterator::SKIP_DOTS)) as $asset) {
    $to = $site . '/public/assets/dms' . str_replace('\\', '/', substr($asset->getPathname(), strlen($assets)));
    if ($asset->isFile()) {
        @mkdir(dirname($to), 0777, true);
        copy($asset->getPathname(), $to);
    }
}

// Real JPEGs: a public image original is delivered as its copy without metadata (ADR-016 addendum
// 2026-12-26), which the stripper makes only of a well-formed file.
$jpeg   = TestJpeg::bytes();
$travel = TestJpeg::withExif($jpeg, 1); // GPS and camera in EXIF
$docs = [
    // slug, ext, mime, kind, bytes
    ['seite', 'html', 'text/html', 'html', '<!DOCTYPE html><script>document.title="ran"</script>'],
    ['zeichnung', 'svg', 'image/svg+xml', 'image', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
    ['daten', 'xml', 'text/xml', 'text', '<?xml version="1.0"?><a/>'],
    ['notiz', 'txt', 'text/plain', 'text', 'just text'],
    ['tarnung', 'html', 'image/jpeg', 'image', $jpeg . '<script>alert(1)</script>'],
    ['foto', 'jpg', 'image/jpeg', 'image', $jpeg],
    ['schrift', 'pdf', 'application/pdf', 'pdf', "%PDF-1.4\n"],
    ['reise', 'jpg', 'image/jpeg', 'image', $travel],                          // id 8
    ['handy', 'heic', 'image/heic', 'image', "\0\0\0\x18ftypheic\0\0\0\0mif1heic"], // id 9: no public copy for HEIC
    ['tanz', 'json', 'application/json', 'json', TestAnimation::lottie(64, 36)], // id 10: a Lottie animation, passed through
];
$rows = [];
foreach ($docs as $i => [$slug, $ext, $mime, $kind, $bytes]) {
    $id = $i + 1;
    $rows[] = ['id' => $id, 'folder_id' => 2, 'display_name' => $slug, 'original_name' => "{$slug}.{$ext}", 'ext' => $ext, 'mime_type' => $mime,
        'kind' => $kind, 'size_bytes' => strlen($bytes), 'checksum' => str_repeat(dechex($id), 64), 'active' => true, 'slug' => $slug, 'sort_key' => $id];
    mkdir("{$site}/data/blobs/0/{$id}", 0777, true);
    file_put_contents("{$site}/data/blobs/0/{$id}/orig.{$ext}", $bytes);
}
mkdir($site . '/data/documents', 0777, true);
file_put_contents($site . '/data/documents/documents.json', json_encode($rows, JSON_PRETTY_PRINT));
file_put_contents($site . '/data/documents/folders.json', json_encode([
    ['id' => 1, 'name' => 'Drive', 'key' => 'drive', 'system' => true, 'active' => true, 'slug' => 'drive', 'delivery_mode' => null, 'sort_key' => 0, 'parent_id' => null],
    ['id' => 2, 'name' => 'Offen', 'active' => true, 'slug' => 'offen', 'delivery_mode' => 'public', 'sort_key' => 0, 'parent_id' => 1],
], JSON_PRETTY_PRINT));

$probe = stream_socket_server('tcp://127.0.0.1:0');
$port  = (int) substr(strrchr(stream_socket_get_name($probe, false), ':'), 1);
fclose($probe);
$server = proc_open([PHP_BINARY, '-d', 'session.save_path=' . $base . '/sessions', '-d', 'display_errors=0', '-S', "127.0.0.1:{$port}", '-t', $site . '/public', $site . '/router.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $base . '/server.log', 'w'], 2 => ['file', $base . '/server.log', 'a']], $serverPipes, $site);
$up = false;
for ($i = 0; $i < 50 && !$up; $i++) {
    usleep(100_000);
    $s = @fsockopen('127.0.0.1', $port);
    if ($s) { fclose($s); $up = true; }
}
check('built-in server started', $up);

$cookies = [];
/** @return array{0: int, 1: array<string, string>, 2: string} */
$go = function (string $path, ?array $post = null) use ($port, &$cookies): array {
    $head = [];
    if ($cookies !== []) {
        $head[] = 'Cookie: ' . implode('; ', array_map(static fn ($k, $v) => "{$k}={$v}", array_keys($cookies), $cookies));
    }
    $opts = ['ignore_errors' => true, 'timeout' => 60, 'follow_location' => 0, 'max_redirects' => 0, 'method' => $post === null ? 'GET' : 'POST'];
    if ($post !== null) {
        $head[] = 'Content-Type: application/x-www-form-urlencoded';
        $opts['content'] = http_build_query($post);
    }
    $opts['header'] = implode("\r\n", $head);
    $body   = (string) @file_get_contents("http://127.0.0.1:{$port}{$path}", false, stream_context_create(['http' => $opts]));
    $status = 0;
    $out    = [];
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) { $status = (int) $m[1]; continue; }
        [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
        $name = strtolower(trim($name));
        $out[$name] = trim($value);
        if ($name === 'set-cookie' && preg_match('/^([^=]+)=([^;]*)/', trim($value), $c)) {
            $cookies[$c[1]] = $c[2];
        }
    }
    return [$status, $out, $body];
};

$media  = $site . '/public/media';
$sandbox = 'sandbox';
$typeOf = static fn (array $h): string => strtolower(trim(explode(';', $h['content-type'] ?? '', 2)[0]));

if ($up) {
    echo "(A) /media, public, active content: PHP answers, no copy\n";
    foreach ([['seite.html', 'text/plain', 'inline', $sandbox], ['daten.xml', 'text/plain', 'inline', $sandbox],
              ['notiz.txt', 'text/plain', 'inline', $sandbox]] as [$name, $type, $disposition, $csp]) {
        foreach ([1, 2] as $hit) {
            [$st, $h, $b] = $go("/media/offen/{$name}");
            check("{$name}, hit {$hit}: 200 {$type}", $st === 200 && $typeOf($h) === $type, $st . ' ' . ($h['content-type'] ?? '(none)') . ' ' . substr($b, 0, 200));
            check("{$name}, hit {$hit}: {$disposition}, nosniff, sandbox", str_starts_with($h['content-disposition'] ?? '', $disposition . ';')
                && ($h['x-content-type-options'] ?? '') === 'nosniff' && ($h['content-security-policy'] ?? '') === $csp, json_encode($h));
        }
        check("{$name}: no static copy", !is_file("{$media}/offen/{$name}"));
    }
    foreach ([1, 2] as $hit) {
        [$st, $h, $b] = $go('/media/offen/tanz.json');
        check("tanz.json (Lottie), hit {$hit}: 200 application/json, the stored bytes, nosniff and sandbox", $st === 200 && $typeOf($h) === 'application/json' && $b === $docs[9][4]
            && ($h['x-content-type-options'] ?? '') === 'nosniff' && ($h['content-security-policy'] ?? '') === $sandbox, $st . ' ' . json_encode($h));
    }
    check('tanz.json: no static copy', !is_file("{$media}/offen/tanz.json"));
    // The polyglot is an image: its original goes out as the public copy. Whatever the stripper makes
    // of the bytes behind the picture, it is never a page: 404, or a JPEG under nosniff and sandbox.
    foreach ([1, 2] as $hit) {
        [$st, $h] = $go('/media/offen/tarnung.html');
        check("tarnung.html, hit {$hit}: 404, or image/jpeg inline with nosniff and sandbox", $st === 404
            || ($st === 200 && $typeOf($h) === 'image/jpeg' && str_starts_with($h['content-disposition'] ?? '', 'inline;')
                && ($h['x-content-type-options'] ?? '') === 'nosniff' && ($h['content-security-policy'] ?? '') === $sandbox), $st . ' ' . json_encode($h));
    }
    check('tarnung.html: no static copy', !is_file("{$media}/offen/tarnung.html"));
    foreach ([1, 2] as $hit) {
        [$st, $h, $b] = $go('/media/offen/zeichnung.svg');
        check("zeichnung.svg, hit {$hit}: stays image/svg+xml without script", $st === 200 && $typeOf($h) === 'image/svg+xml' && str_starts_with($h['content-security-policy'] ?? '', 'sandbox; default-src'), json_encode($h));
        check("zeichnung.svg, hit {$hit}: the original bytes (SVG stays public, no clean copy, owner 2026-12-26)", $b === $docs[1][4], substr($b, 0, 120));
    }
    check('zeichnung.svg: no static copy', !is_file("{$media}/offen/zeichnung.svg"));
    [$st, , $b] = $go('/media/offen/handy.heic');
    check('handy.heic: an image format without a public copy answers 404 (ADR-016 addendum 2026-12-26)', $st === 404 && !str_contains($b, 'ftypheic'), $st . ' ' . substr($b, 0, 80));
    check('handy.heic: no static copy', !is_file("{$media}/offen/handy.heic"));
    [$st, $h] = $go('/media/offen/notiz.txt');
    check('public cache header: one day, no immutable (DMS-PUBLIC-CACHE-001)', ($h['cache-control'] ?? '') === 'public, max-age=86400' && !str_contains($h['cache-control'] ?? '', 'immutable'), $h['cache-control'] ?? '');
    check('public cache header: no Expires or Pragma of the session limiter beside it (DMS-PUBLIC-CACHE-001)', !isset($h['expires']) && !isset($h['pragma']), json_encode([$h['expires'] ?? null, $h['pragma'] ?? null]));

    echo "(B) /media, public, a safe type: copied, the next hit is static\n";
    foreach ([['foto.jpg', 'image/jpeg', null], ['schrift.pdf', 'application/pdf', null]] as [$name, $type]) {
        [$st, $h] = $go("/media/offen/{$name}");
        check("{$name}: first hit through PHP", $st === 200 && $typeOf($h) === $type && isset($h['content-disposition']), json_encode($h));
        check("{$name}: copy written", is_file("{$media}/offen/{$name}"));
        [$st, $h] = $go("/media/offen/{$name}");
        check("{$name}: next hit static (no PHP headers)", $st === 200 && !isset($h['content-disposition']) && !isset($h['x-content-type-options']), json_encode($h));
    }

    [$st, $h, $b] = $go('/media/offen/reise.jpg');
    check('reise.jpg (EXIF with GPS and camera): 200 image/jpeg', $st === 200 && $typeOf($h) === 'image/jpeg', $st . ' ' . json_encode($h));
    check('reise.jpg: the public original carries no GPS and no camera', $b !== '' && !str_contains($b, TestJpeg::GPS_MARKER) && !str_contains($b, TestJpeg::MAKE_MARKER) && !str_contains($b, "Exif\0\0"), substr(bin2hex($b), 0, 120));
    check('reise.jpg: still a JPEG of the same size', ($size = @getimagesizefromstring($b)) !== false && $size[0] === 16 && $size[1] === 16);
    check('reise.jpg: the ETag is the public copy\'s, not the original\'s', ($h['etag'] ?? '') === '"' . str_repeat('8', 64) . '-orig-clean1"', $h['etag'] ?? '(none)');
    check('reise.jpg: the static copy is the public copy', is_file("{$media}/offen/reise.jpg") && file_get_contents("{$media}/offen/reise.jpg") === $b);
    check('reise.jpg: the public copy sits beside the original in the store', is_file("{$site}/data/blobs/0/8/orig-clean-v1.jpg") && file_get_contents("{$site}/data/blobs/0/8/orig.jpg") === $travel);

    check('the base guard came with the first copy, handler level only', str_contains((string) @file_get_contents($media . '/.htaccess'), 'SetHandler none') && !str_contains((string) @file_get_contents($media . '/.htaccess'), 'DMS-ACTIVE-001'));
    check('the partition guard too', str_contains((string) @file_get_contents($media . '/offen/.htaccess'), 'DMS-ACTIVE-001'));

    echo "(C) one request to a non-existent path repairs an old installation\n";
    $old = "# z77 DMS (DMS-MEDIA-PHP-001): static copies only — nothing here is ever run.\n<FilesMatch \"\\.(php)\$\">\n    SetHandler none\n</FilesMatch>\n";
    file_put_contents($media . '/.htaccess', $old);
    unlink($media . '/offen/.htaccess'); // an old installation has no partition guard
    @mkdir($media . '/demo/iso', 0777, true);
    foreach (['a.js', 'a.html', 'a.css', 'a.svg'] as $hand) {
        file_put_contents($media . '/demo/iso/' . $hand, 'hand-placed ' . $hand);
    }
    file_put_contents($media . '/offen/hand.js', 'hand-placed in the partition');
    file_put_contents($media . '/offen/seite.html', 'old copy, active');
    file_put_contents($media . '/offen/zeichnung.svg', 'old copy, active');
    file_put_contents($media . '/offen/daten.xml', 'old copy, active');
    [$st, , $b] = $go('/media/offen/seite.html');
    check('before the repair the web server hands out the old copy', $st === 200 && $b === 'old copy, active', $st . ' ' . substr($b, 0, 80));
    [$st] = $go('/media/gibt/es/nicht.jpg');
    check('a non-existent path: 404', $st === 404, (string) $st);
    $guard = (string) @file_get_contents($media . '/.htaccess');
    check('... the base guard is replaced, handler level only', $guard !== $old && str_contains($guard, 'SetHandler none') && !str_contains($guard, 'DMS-ACTIVE-001'));
    check('... the partition has its guard', str_contains((string) @file_get_contents($media . '/offen/.htaccess'), 'DMS-ACTIVE-001'));
    check('... .html, .svg and .xml copies are gone', !is_file($media . '/offen/seite.html') && !is_file($media . '/offen/zeichnung.svg') && !is_file($media . '/offen/daten.xml'));
    check('... .jpg and .pdf stay', is_file($media . '/offen/foto.jpg') && is_file($media . '/offen/schrift.pdf'));
    check('... a hand-placed file in the partition stays', is_file($media . '/offen/hand.js'));
    check('... the hand-placed tree beside it is untouched, without a guard', file_get_contents($media . '/demo/iso/a.js') === 'hand-placed a.js' && file_get_contents($media . '/demo/iso/a.html') === 'hand-placed a.html'
        && file_get_contents($media . '/demo/iso/a.css') === 'hand-placed a.css' && file_get_contents($media . '/demo/iso/a.svg') === 'hand-placed a.svg' && !is_file($media . '/demo/.htaccess') && !is_file($media . '/demo/iso/.htaccess'));
    [$st, , $b] = $go('/media/demo/iso/a.js');
    check('... and still served by the web server', $st === 200 && $b === 'hand-placed a.js', $st . ' ' . substr($b, 0, 80));
    [$st, $h] = $go('/media/offen/seite.html');
    check('the swept path falls through to PHP and is safe', $st === 200 && $typeOf($h) === 'text/plain' && ($h['content-security-policy'] ?? '') === $sandbox, json_encode($h));

    echo "(D) the backend's preview and download\n";
    [$st, $h, $b] = $go('/backend/documents/document/preview?id=1');
    check('no session: no bytes', !str_contains($b, '<script>document.title') && !isset($h['x-content-type-options']), $st . ' ' . json_encode($h));
    [, , $html] = $go('/login');
    preg_match('/name="csrf_token" value="([^"]+)"/', $html, $m) || preg_match('/name="csrf-token" content="([^"]+)"/', $html, $m);
    [$st] = $go('/backend/system/login/login', ['csrf_token' => $m[1] ?? '', 'username' => 'max', 'password' => 'Passwort-Sehr-Lang-1']);
    check('signed in', $st === 302 || $st === 303, (string) $st);
    [$st, $h, $b] = $go('/backend/documents/document/preview?id=1');
    check('«Öffnen» on HTML: its source, as text, sandboxed', $st === 200 && $typeOf($h) === 'text/plain' && str_starts_with($h['content-disposition'] ?? '', 'inline;')
        && ($h['content-security-policy'] ?? '') === $sandbox && $b === $docs[0][4], $st . ' ' . json_encode($h) . ' ' . substr($b, 0, 200));
    [$st, $h, $b] = $go('/backend/documents/document/download?id=1');
    check('Download on HTML: attachment, its own type, identical bytes', $st === 200 && $typeOf($h) === 'text/html' && str_starts_with($h['content-disposition'] ?? '', 'attachment;') && $b === $docs[0][4], $st . ' ' . json_encode($h));
    [$st, $h] = $go('/backend/documents/document/preview?id=2');
    check('«Öffnen» on SVG: image/svg+xml without script', $st === 200 && $typeOf($h) === 'image/svg+xml' && str_starts_with($h['content-security-policy'] ?? '', 'sandbox; default-src'), $st . ' ' . json_encode($h));
    [$st, $h, $b] = $go('/backend/documents/document/download?id=8');
    check('Download of the JPEG with EXIF, signed in: the original, metadata included', $st === 200 && $b === $travel && str_contains($b, TestJpeg::GPS_MARKER), $st . ' ' . strlen($b));
    [$st, $h, $b] = $go('/backend/documents/document/preview?id=8');
    check('«Öffnen» of it, signed in: the original too', $st === 200 && $b === $travel, $st . ' ' . strlen($b));
    [$st, $h] = $go('/backend/documents/document/preview?id=7');
    check('«Öffnen» on PDF: inline, no CSP', $st === 200 && $typeOf($h) === 'application/pdf' && str_starts_with($h['content-disposition'] ?? '', 'inline;') && !isset($h['content-security-policy']), $st . ' ' . json_encode($h));

    echo "(E) opening the Drive repairs\n";
    file_put_contents($media . '/.htaccess', $old);
    unlink($media . '/offen/.htaccess');
    file_put_contents($media . '/offen/seite.html', 'old copy, active');
    [$st, , $b] = $go('/backend/documents/drive/list?folder=2');
    check('the Drive opens and lists the documents', $st === 200 && str_contains($b, 'dms-filelist'), $st . ' ' . substr(strip_tags($b), 0, 300));
    // Per row (the page also carries the help, which names the hint): the file list's rows, keyed by name.
    $hint = 'Original nicht öffentlich abrufbar';
    $rowsByName = [];
    foreach (array_slice(explode('<a class="dms-file__main"', $b), 1) as $chunk) {
        $chunk = (string) strstr($chunk, '</a>', true);
        if (preg_match('~<div class="dms-file__name">([^<]*)</div>~', $chunk, $m) === 1) {
            $rowsByName[$m[1]] = $chunk;
        }
    }
    $hinted = array_keys(array_filter($rowsByName, static fn (string $chunk): bool => str_contains($chunk, $hint)));
    check('... and names the one public image whose original /media withholds: the HEIC row has the hint, the SVG row has not, no other row',
        isset($rowsByName['handy'], $rowsByName['zeichnung']) && $hinted === ['handy'], json_encode(['rows' => array_keys($rowsByName), 'hinted' => $hinted]));
    check('... both guards are back, the copy gone, the hand-placed tree there', (string) @file_get_contents($media . '/.htaccess') !== $old && str_contains((string) @file_get_contents($media . '/offen/.htaccess'), 'DMS-ACTIVE-001')
        && !is_file($media . '/offen/seite.html') && is_file($media . '/demo/iso/a.js'));
}

proc_terminate($server);
proc_close($server);
exec(DIRECTORY_SEPARATOR === '\\' ? 'rmdir /S /Q "' . str_replace('/', '\\', $base) . '" 2>NUL' : 'rm -rf ' . escapeshellarg($base));

echo "\n{$pass} ok, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
