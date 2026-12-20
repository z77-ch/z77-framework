<?php

/**
 * Security headers on HTML answers (CLI, real stack in PHP's built-in server) — security.md
 * SEC-HEAD-001. What is load-bearing: every HTML path carries the enforced set and the observing CSP
 * exactly once (a page fresh from a controller, a page-cache miss, hit and 304, HEAD, the error
 * pages); the reset page's `no-referrer` is not weakened; a file answer keeps DeliveryPolicy's set
 * alone; HSTS is never sent; a project switches a header off, changes one or adds one in its one
 * file, and a broken file costs nothing. (D): the page cache keeps personal answers out of shared
 * caches — a cookie-setting answer goes out private (cache.md CACHE-COOKIE-001), a pending flash
 * bypasses the cache, also against a matching ETag (CACHE-FLASH-001); a stateful JSON answer stays
 * no-store under a host php.ini with session.cache_limiter=public (SESSION-CACHE-LIMITER-001).
 *
 * Run: php tests/security-headers.php
 */

use Z77\Core\Http\Response\SecurityHeaders;

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "security-headers: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $autoload;
require_once __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/real-flow-server.php';

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  ok   {$label}\n";
    } else {
        $fail++;
        echo "  FAIL {$label}" . ($got !== '' ? "\n       got: {$got}" : '') . "\n";
    }
}

$root = dirname(__DIR__);
$base = sys_get_temp_dir() . '/z77-sec-headers-' . getmypid() . '-' . bin2hex(random_bytes(3));
mkdir($base, 0777, true);
register_shutdown_function(static function () use ($base): void {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($base);
});

// ── (A) the merge ───────────────────────────────────────────────────────────
echo "(A) the merge\n";
check('no project file: the defaults', SecurityHeaders::resolved([]) === SecurityHeaders::DEFAULTS);
check('the defaults hold no HSTS', !array_key_exists('Strict-Transport-Security', SecurityHeaders::DEFAULTS));
$r = SecurityHeaders::resolved(['X-Frame-Options' => null]);
check('null switches a header off', !isset($r['X-Frame-Options']) && isset($r['Referrer-Policy']));
$r = SecurityHeaders::resolved(['Referrer-Policy' => '']);
check('an empty value too', !isset($r['Referrer-Policy']));
$r = SecurityHeaders::resolved(['x-frame-options' => 'DENY']);
check('another spelling replaces, it does not add', ($r['x-frame-options'] ?? '') === 'DENY' && !isset($r['X-Frame-Options']));
$r = SecurityHeaders::resolved(['Strict-Transport-Security' => 'max-age=31536000']);
check('a project adds one', ($r['Strict-Transport-Security'] ?? '') === 'max-age=31536000' && count($r) === count(SecurityHeaders::DEFAULTS) + 1);
$headerLog = $base . '/headers.log';
ini_set('log_errors', '1');
ini_set('error_log', $headerLog);
$r = SecurityHeaders::resolved(['X-Frame-Options' => false, 'Referrer-Policy' => 42, 'Content-Security-Policy' => ['a']]);
check('a value neither string nor null keeps the default', ($r['X-Frame-Options'] ?? '') === 'SAMEORIGIN' && ($r['Referrer-Policy'] ?? '') === SecurityHeaders::DEFAULTS['Referrer-Policy'] && ($r['Content-Security-Policy'] ?? '') === SecurityHeaders::DEFAULTS['Content-Security-Policy'], json_encode($r));
$logged = (string) @file_get_contents($headerLog);
check('...and logs each, by name', str_contains($logged, "'X-Frame-Options'") && str_contains($logged, "'Referrer-Policy'") && str_contains($logged, "'Content-Security-Policy'") && str_contains($logged, 'keeps its default'), $logged);
@unlink($headerLog);
$r = SecurityHeaders::resolved(['Strict-Transport-Security: max-age=1', 'X-Frame-Options' => null, 5 => 'x']);
check('a list-style file: no header named 0 or 5', !isset($r[0]) && !isset($r['0']) && !isset($r[5]) && !isset($r['5']), json_encode(array_keys($r)));
check('...the named entry still counts', !isset($r['X-Frame-Options']));
check('...and it logs', str_contains((string) @file_get_contents($headerLog), 'not a header name'), (string) @file_get_contents($headerLog));
ini_restore('error_log');

// ── (B) the real stack ──────────────────────────────────────────────────────
echo "(B) real stack\n";
$site = $base . '/site';
$hash = password_hash('Passwort-Sehr-Lang-1', PASSWORD_BCRYPT, ['cost' => 4]);
realFlowSite($site, $root, [
    ['id' => 1, 'username' => 'max', 'email' => 'max.muster@example.ch', 'password_hash' => $hash, 'roles' => ['superUser'], 'sort_key' => 0],
]);
// The frontend's starter pages and stylesheets: the page cache needs a real page.
mkdir($site . '/data/content', 0777, true);
foreach (glob($root . '/packages/kernel/core/data/content/*.default.json') as $seed) {
    copy($seed, $site . '/data/content/' . str_replace('.default.json', '.json', basename($seed)));
}
$source = $root . '/packages/module-frontend/res/assets';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
    $to = $site . '/public/assets/frontend' . str_replace('\\', '/', substr($file->getPathname(), strlen($source)));
    if ($file->isFile()) {
        if (!is_dir(dirname($to))) {
            mkdir(dirname($to), 0777, true);
        }
        copy($file->getPathname(), $to);
    }
}

$port = realFlowServer($site, $base . '/sessions', $base . '/server.log');

/**
 * Every header line as sent, with duplicates: the browser class keeps the last one only.
 *
 * @return array{0:int, 1:list<array{0:string,1:string}>, 2:string}
 */
$raw = static function (int $port, string $path, string $method = 'GET', array $headers = []): array {
    $body = (string) @file_get_contents("http://127.0.0.1:{$port}{$path}", false, stream_context_create(['http' => [
        'ignore_errors' => true, 'follow_location' => 0, 'max_redirects' => 0, 'timeout' => 30, 'method' => $method, 'header' => implode("\r\n", $headers),
    ]]));
    $status = 0;
    $lines  = [];
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int) $m[1];
            continue;
        }
        [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
        $lines[] = [strtolower(trim($name)), trim($value)];
    }

    return [$status, $lines, $body];
};
$valuesOf = static function (array $lines, string $name): array {
    return array_values(array_map(static fn(array $l): string => $l[1], array_filter($lines, static fn(array $l): bool => $l[0] === strtolower($name))));
};
$carries = static function (string $where, array $response) use ($valuesOf): void {
    [$status, $lines] = $response;
    foreach (SecurityHeaders::DEFAULTS as $name => $value) {
        $found = $valuesOf($lines, $name);
        check("{$where} ({$status}): {$name} once", $found === [$value], implode(' | ', $found));
    }
    check("{$where}: no HSTS", $valuesOf($lines, 'Strict-Transport-Security') === []);
};

$carries('backend login', $raw($port, '/login'));
$carries('a 404 page', $raw($port, '/frontend/main/index/gibt-es-auch-nicht'));
$carries('the logout\'s confirm page', $raw($port, '/backend/system/login/logout'));
$carries('an unknown route', $raw($port, '/frontend/main/index/gibt-es-nicht'));
$carries('HEAD on the login', $raw($port, '/login', 'HEAD'));

// The page cache: miss, hit, 304, all through HtmlResponse.
$first = $raw($port, '/');
check('home page renders', $first[0] === 200, $first[0] . ' ' . substr($first[2], 0, 200));
$cacheOf = static fn(array $r): string => ($valuesOf($r[1], 'X-Z77-PageCache')[0] ?? '');
check('first: a page-cache MISS', strtolower($cacheOf($first)) === 'miss', $cacheOf($first));
$carries('page-cache MISS', $first);
$second = $raw($port, '/');
check('second: a page-cache HIT', strtolower($cacheOf($second)) === 'hit', $cacheOf($second));
$carries('page-cache HIT', $second);
$etag = $valuesOf($second[1], 'ETag')[0] ?? '';
$third = $raw($port, '/', 'GET', ['If-None-Match: ' . $etag]);
check('with the ETag: a 304', $third[0] === 304, (string) $third[0]);
$carries('page-cache 304', $third);

// A stricter value of an action stays.
$reset = $raw($port, '/backend/system/login/reset?token=' . str_repeat('a', 32));
check('reset page: no-referrer, not weakened, once', $valuesOf($reset[1], 'Referrer-Policy') === ['no-referrer'], implode(' | ', $valuesOf($reset[1], 'Referrer-Policy')));
check('reset page: the rest of the set is there', $valuesOf($reset[1], 'X-Frame-Options') === ['SAMEORIGIN']);

// A fetch answer and a redirect stay as they were; a file answer is DeliveryPolicy's alone.
$redirect = $raw($port, '/backend/system/dashboard/overview');
check('a redirect carries no page CSP', in_array($redirect[0], [302, 303], true) && $valuesOf($redirect[1], 'Content-Security-Policy-Report-Only') === []);
$deliverySrc = (string) file_get_contents($root . '/packages/kernel/core/src/Http/Response/DeliveryPolicy.php');
$responses   = ['FileResponse', 'BytesResponse', 'ByteSourceResponse'];
foreach ($responses as $class) {
    $src = (string) file_get_contents($root . "/packages/kernel/core/src/Http/Response/{$class}.php");
    check("{$class}: DeliveryPolicy, not this set", str_contains($src, 'DeliveryPolicy::apply') && !str_contains($src, 'SecurityHeaders'));
}

// ── (C) a project's file ────────────────────────────────────────────────────
echo "(C) a project's file\n";
mkdir($site . '/config/client', 0777, true);
$projectFile = $site . '/config/client/securityHeaders.inc.php';
file_put_contents($projectFile, "<?php\nreturn ['X-Frame-Options' => null, 'Content-Security-Policy' => \"frame-ancestors https://partner.example.ch\", 'Strict-Transport-Security' => 'max-age=60'];\n");
$p = $raw($port, '/login');
check('switched off: no X-Frame-Options', $valuesOf($p[1], 'X-Frame-Options') === []);
check('changed: its CSP, once', $valuesOf($p[1], 'Content-Security-Policy') === ['frame-ancestors https://partner.example.ch']);
check('added: its HSTS', $valuesOf($p[1], 'Strict-Transport-Security') === ['max-age=60']);
check('the rest stays', $valuesOf($p[1], 'X-Content-Type-Options') === ['nosniff'] && count($valuesOf($p[1], 'Content-Security-Policy-Report-Only')) === 1);
$cached = $raw($port, '/');
check('a cached page follows the file at once', $valuesOf($cached[1], 'X-Frame-Options') === [] && $valuesOf($cached[1], 'Strict-Transport-Security') === ['max-age=60'] && strtolower($cacheOf($cached)) === 'hit', $cacheOf($cached));
$e404 = $raw($port, '/frontend/main/index/gibt-es-auch-nicht');
check('an error page too', $e404[0] === 404 && $valuesOf($e404[1], 'X-Frame-Options') === [] && $valuesOf($e404[1], 'Strict-Transport-Security') === ['max-age=60']);

file_put_contents($projectFile, "<?php\nthrow new RuntimeException('broken');\n");
$b = $raw($port, '/login');
check('a file that throws: the page goes out with the defaults', $b[0] === 200 && $valuesOf($b[1], 'X-Frame-Options') === ['SAMEORIGIN']);
file_put_contents($projectFile, "<?php\nreturn ['nosniff', 'X-Frame-Options' => false];\n");
$b = $raw($port, '/login');
$names = array_column($b[1], 0);
check('a list-style file through the stack: no header named 0, the default stays', $b[0] === 200 && !in_array('0', $names, true) && $valuesOf($b[1], 'X-Frame-Options') === ['SAMEORIGIN'], json_encode($names));
file_put_contents($projectFile, "<?php\nreturn 'kein Array';\n");
$b = $raw($port, '/login');
check('a file that returns no array: the defaults', $b[0] === 200 && $valuesOf($b[1], 'X-Frame-Options') === ['SAMEORIGIN']);
unlink($projectFile);

// ── (D) the page cache and personal answers ─────────────────────────────────
// cache.md CACHE-COOKIE-001 (a cookie-setting answer is never `public`) and CACHE-FLASH-001
// (a pending flash bypasses the page cache, also on the 304 path; the next visitor never sees it).
echo "(D) the page cache and personal answers\n";
$ccOf  = static fn(array $r): string => ($valuesOf($r[1], 'Cache-Control')[0] ?? '');
$sidOf = static function (array $r) use ($valuesOf): string {
    foreach ($valuesOf($r[1], 'Set-Cookie') as $cookie) {
        if (preg_match('/^PHPSESSID=([^;]+)/', $cookie, $m)) {
            return $m[1];
        }
    }
    return '';
};
$guest = $raw($port, '/');
$sid   = $sidOf($guest);
check('D1 a guest\'s first visit: a page-cache HIT that starts the session', strtolower($cacheOf($guest)) === 'hit' && $sid !== '', $cacheOf($guest) . ' ' . $sid);
check('D2 …and goes out private, never public with a Set-Cookie', $ccOf($guest) === 'private, no-cache', $ccOf($guest));
$cookie = ['Cookie: PHPSESSID=' . $sid];
$known  = $raw($port, '/', 'GET', $cookie);
check('D3 with its cookie: no Set-Cookie, public again', $valuesOf($known[1], 'Set-Cookie') === [] && $ccOf($known) === 'public, no-cache' && strtolower($cacheOf($known)) === 'hit', $ccOf($known) . ' ' . implode(' | ', $valuesOf($known[1], 'Set-Cookie')));

$sessFile  = $site . '/var/lib/sessions/sess_' . $sid;
$plantFlash = static function (string $text) use ($sessFile): void {
    file_put_contents($sessFile, (string) @file_get_contents($sessFile) . '_flash|' . serialize([['type' => 'success', 'text' => $text]]));
};
check('D4 the session file is where the harness plants a flash', is_file($sessFile), $sessFile);
$plantFlash('FLASH-CACHE-PROBE-1');
$flashed = $raw($port, '/', 'GET', $cookie);
check('D5 a pending flash: the page renders fresh (BYPASS, no-store) and shows it', strtolower($cacheOf($flashed)) === 'bypass' && $ccOf($flashed) === 'no-store' && str_contains($flashed[2], 'FLASH-CACHE-PROBE-1'), $cacheOf($flashed) . ' ' . $ccOf($flashed));
$other = $raw($port, '/');
check('D6 the next visitor gets the cached page without it', strtolower($cacheOf($other)) === 'hit' && !str_contains($other[2], 'FLASH-CACHE-PROBE'), $cacheOf($other));
$back = $raw($port, '/', 'GET', $cookie);
check('D7 shown once: the same visitor is back on the cached page', strtolower($cacheOf($back)) === 'hit' && !str_contains($back[2], 'FLASH-CACHE-PROBE'), $cacheOf($back));
$plantFlash('FLASH-CACHE-PROBE-2');
$etagNow = $valuesOf($back[1], 'ETag')[0] ?? '';
$revalid = $raw($port, '/', 'GET', array_merge($cookie, ['If-None-Match: ' . $etagNow]));
check('D8 a pending flash beats a matching ETag: 200 with the flash, not a 304 that swallows it', $revalid[0] === 200 && str_contains($revalid[2], 'FLASH-CACHE-PROBE-2'), $revalid[0] . ' ' . $cacheOf($revalid));
$src = (string) file_get_contents($root . '/packages/kernel/core/src/Routing/Dispatcher.php');
check('D9 tryStore() leaves a fixed cache mode alone (CACHE-FIX-002, by source)', (bool) preg_match('/function tryStore\(.*?hasFixedCacheMode\(\).*?page\(\)->set\(/s', $src));

// SESSION-CACHE-LIMITER-001 (EXT-KERNEL-04): a stateful JSON answer sets no cache policy of its
// own and relies on the session limiter, which SessionManager pins to `nocache` — a host whose
// php.ini says `public` must not make it storable. A second server over the same site with that
// php.ini; a Fetch GET of a guest JSON action on the stateful path (the blur check answers 405 JSON).
$publicPort = realFlowServer($site, $base . '/sessions', $base . '/server-public.log', ['session.cache_limiter' => 'public']);
$json = $raw($publicPort, '/frontend/main/index/check', 'GET', ['Sec-Fetch-Mode: cors', 'X-Requested-With: XMLHttpRequest']);
$jsonCc = implode(' | ', $valuesOf($json[1], 'Cache-Control'));
check('D10 a stateful Fetch GET JSON under session.cache_limiter=public: JSON, a session, Cache-Control no-store and never public',
    json_decode($json[2], true) !== null && $sidOf($json) !== '' && str_contains($jsonCc, 'no-store') && !str_contains($jsonCc, 'public'),
    $json[0] . ' ' . $jsonCc . ' ' . substr($json[2], 0, 120));

// PAGE-CACHE-TOKEN-001 (EXT-CACHE-05): a MISS render that carries the session's CSRF token (a
// public form mounted on a cacheable action) is not stored. By source: the comparison comes
// before the write.
check('D11 tryStore() compares the session CSRF token with the HTML before page()->set() (PAGE-CACHE-TOKEN-001, by source)',
    (bool) preg_match('/function tryStore\(.*?getCsrfService\(\)->getToken\(\).*?str_contains\(\$response->getHtml\(\), \$token\).*?page\(\)->set\(/s', $src));

// An uncaught error, the path that drops the half page.
$src = (string) file_get_contents($root . '/packages/kernel/core/src/Exception/ExceptionHandler.php');
check('every HTML error answer goes out through sendHtml(), which sends the set', substr_count($src, 'SecurityHeaders::send()') === 1 && !str_contains($src, "header('Content-Type: text/html")
    && (bool) preg_match('/function sendHtml\(.*?\{\s*self::sendErrorHeaders\(\'text\/html\'\);/s', $src));
check('E1 every printed trace is escaped and without arguments (they are request data)', !str_contains($src, 'getTraceAsString()') && substr_count($src, 'self::detailsOf(') === 1 && str_contains($src, 'htmlspecialchars(self::detailsOf($e)'));

// JSON inside a <script> block: no `<`, `>`, `&` — neither `</script>` nor `<!--` can change the parse.
$ld = (string) file_get_contents($root . '/packages/module-frontend/res/view/templates/partials/head/structured-data.tpl.php');
check('E2 the JSON-LD is encoded with JSON_HEX_TAG | JSON_HEX_AMP', str_contains($ld, 'JSON_HEX_TAG') && str_contains($ld, 'JSON_HEX_AMP'));
$probe = json_encode(['t' => '</script><!--&'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP);
check('E3 …which leaves no tag or comment opener in the block', !str_contains($probe, '<') && !str_contains($probe, '>') && !str_contains($probe, '&'), $probe);
$html = (string) file_get_contents($root . '/packages/kernel/core/src/Http/Response/HtmlResponse.php');
check('E4 the embedded envelope too', (bool) preg_match('/buildEnvelopeFields\(\),\s*JSON_THROW_ON_ERROR[^;]*JSON_HEX_TAG[^;]*JSON_HEX_AMP/s', $html));

$serverText = (string) @file_get_contents($base . '/server.log');
check('no PHP warning or fatal reached the server log', !preg_match('/PHP (Fatal|Parse|Warning)/', $serverText));

// CSS-FRONTEND-FONTS-001 (owner 2026-11-15): no framework template loads a foreign font host — fonts come from the own origin.
$foreignFont = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../packages', FilesystemIterator::SKIP_DOTS)) as $f) {
    if (str_ends_with($f->getFilename(), '.tpl.php')) {
        $code = preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents($f->getPathname()));
        if (preg_match('#fonts\.(googleapis|gstatic)\.com#', $code)) {
            $foreignFont[] = $f->getPathname();
        }
    }
}
check('no template links fonts.googleapis.com / fonts.gstatic.com (comments aside)', $foreignFont === [], implode(', ', $foreignFont));

echo "\nsecurity-headers: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
