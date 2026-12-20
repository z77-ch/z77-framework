<?php

/**
 * Error pages through the real stack (CLI, PHP's built-in server) — routing.md «error pages». What is
 * load-bearing:
 *
 *   A. an unknown address on the website: 404 in the site's layout with the menu, in the language of
 *      the address; no internal message, nothing of the requested address, no canonical; no session,
 *      not cacheable, `noindex`, the security headers; the page has no URL of its own; content that
 *      is gone answers the very same page
 *   B. a project replaces template and words under `override/`, website page and plain page
 *   C. a 404 page that fails (database unreachable, a fatal in a template) leaves the plain page —
 *      with status 404
 *   D. the backend: its own plain page, byte for byte the same signed out and signed in
 *   E. 400 and 500: the plain page, without internals; also when the config is broken, when a
 *      project's plain template throws, and when ErrorPage itself is missing
 *   F. everything that is no page: an embedded file, a fetch request, /api, HEAD
 *   G. DEBUG: message and trace (without arguments) under the page
 *   H. by source: the plain template calls nothing; its German text is the dictionary's
 *
 * Run: php tests/error-pages.php
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "error-pages: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $autoload;
require_once __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/real-flow-server.php';

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, mixed $got = ''): void
{
    global $pass, $fail;
    if ($ok) {
        $pass++;
        echo "  ok   {$label}\n";
    } else {
        $fail++;
        $got = is_string($got) ? $got : (string) json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        echo "  FAIL {$label}" . ($got !== '' ? ' — ' . mb_substr($got, 0, 900) : '') . "\n";
    }
}

$root = str_replace('\\', '/', dirname(__DIR__));
$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-error-pages-' . getmypid() . '-' . bin2hex(random_bytes(3));
mkdir($base, 0777, true);
$cleanup = static function () use ($base): void {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($base);
};
// Registered during shutdown, so it runs last: the server holds the site's folder until it is stopped.
register_shutdown_function(static function () use ($cleanup): void {
    register_shutdown_function(static function () use ($cleanup): void {
        usleep(300000);
        $cleanup();
    });
});

// ── the site: kernel, frontend, backend, module-api; a project tier for frontend and shared ──────
$site = $base . '/site';
realFlowSite($site, $root, [
    ['id' => 1, 'username' => 'max', 'email' => 'max@example.ch', 'password_hash' => password_hash('Passwort-Sehr-Lang-1', PASSWORD_BCRYPT, ['cost' => 4]), 'roles' => ['superUser'], 'sort_key' => 0],
]);
$write = static function (string $file, string $content) use ($site): void {
    if (!is_dir(dirname($site . '/' . $file))) {
        mkdir(dirname($site . '/' . $file), 0777, true);
    }
    file_put_contents($site . '/' . $file, $content);
};
$drop = static function (string ...$files) use ($site): void {
    foreach ($files as $file) {
        @unlink($site . '/' . $file);
    }
};
$write('config/i18n.inc.php', "<?php\nreturn ['defaultLanguage' => 'de', 'languages' => ['de', 'en']];\n");
foreach (glob($root . '/packages/kernel/core/data/content/*.default.json') as $seed) {
    $write('data/content/' . str_replace('.default.json', '.json', basename($seed)), (string) file_get_contents($seed));
}
$source = $root . '/packages/module-frontend/res/assets';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->isFile()) {
        $write('public/assets/frontend' . str_replace('\\', '/', substr($file->getPathname(), strlen($source))), (string) file_get_contents($file->getPathname()));
    }
}
// module-api is not in the monorepo's composer map; and ErrorPage goes missing while `half-uploaded` exists.
$write('vendor/autoload.php', "<?php\nrequire " . var_export($root . '/vendor/autoload.php', true) . ";\n"
    . 'spl_autoload_register(static function (string $class): void {' . "\n"
    . '    if ($class === \'Z77\\\\Core\\\\Exception\\\\ErrorPage\' && is_file(' . var_export($site . '/half-uploaded', true) . ")) { throw new Error('half-uploaded release'); }\n"
    . '    $prefix = ' . var_export('Z77\\Module\\Api\\', true) . ";\n"
    . '    if (str_starts_with($class, $prefix)) {' . "\n"
    . '        $file = ' . var_export($root . '/packages/module-api/src/', true) . ' . str_replace(\'\\\\\', \'/\', substr($class, strlen($prefix))) . \'.php\';' . "\n"
    . '        if (is_file($file)) { require $file; }' . "\n"
    . "    }\n"
    . "}, true, true);\n");
$project = static fn(string $dir, string $package): string
    => 'array_merge_recursive([\'sourcePaths\' => [ABS_BASE_PATH . \'/override/z77/' . $dir . '\']], $entry(\'' . $package . '\')),';
$write('config/fileFinder.inc.php', strtr((string) file_get_contents($site . '/config/fileFinder.inc.php'), [
    "\$entry('kernel/shared'),"   => $project('shared', 'kernel/shared'),
    "\$entry('module-frontend')," => $project('module/frontend', 'module-frontend') . "\n        'Z77\\\\Module\\\\Api\\\\' => \$entry('module-api'),",
]));
mkdir($site . '/override/z77/shared/src', 0777, true);
mkdir($site . '/override/z77/module/frontend/src', 0777, true);
$modules = (string) file_get_contents($site . '/config/moduleManager.inc.php');
$write('config/moduleManager.inc.php', (string) preg_replace("/('backend' =>\s*array \(\s*\),)/", "$1\n    'api' => array (),", $modules));

$port = realFlowServer($site, $base . '/sessions', $base . '/server.log', ['opcache.enable' => '0', 'apc.enabled' => '0']);   // no APCu: it remembers where an override was not

/** @return array{0:int, 1:array<string, list<string>>, 2:string} status, header lines by lower-case name, body */
$ask = static function (string $path, array $headers = [], string $method = 'GET') use ($port): array {
    $http_response_header = [];
    $body = (string) @file_get_contents("http://127.0.0.1:{$port}{$path}", false, stream_context_create(['http' => [
        'ignore_errors' => true, 'follow_location' => 0, 'max_redirects' => 0, 'timeout' => 30, 'method' => $method, 'header' => implode("\r\n", $headers),
    ]]));
    $status = 0;
    $lines  = [];
    foreach ($http_response_header as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int) $m[1];
            continue;
        }
        [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
        $lines[strtolower(trim($name))][] = trim($value);
    }

    return [$status, $lines, $body];
};
$navigate = ['Sec-Fetch-Mode: navigate', 'Sec-Fetch-Dest: document'];
$fetch    = ['Sec-Fetch-Mode: cors', 'X-Requested-With: XMLHttpRequest'];

$title404  = 'Diese Seite gibt es nicht';
$title500  = 'Es ist ein Fehler aufgetreten';
$inLayout  = static fn(string $html): bool => str_contains($html, '<header class="fe-topbar">') && str_contains($html, '<footer class="fe-footer"') && str_contains($html, '/assets/frontend/css/base');
$isPlain   = static fn(string $html): bool => str_contains($html, '<body class="error-page">') && substr_count($html, '</html>') === 1 && !str_contains($html, 'fe-topbar') && !str_contains($html, 'be-');
$closedUp  = static fn(array $r): bool => ($r[1]['cache-control'] ?? []) === ['no-store'] && ($r[1]['x-robots-tag'] ?? []) === ['noindex']
    && !isset($r[1]['etag']) && !isset($r[1]['last-modified']) && !isset($r[1]['x-z77-pagecache']);
$secured   = static fn(array $r): bool => ($r[1]['content-security-policy'] ?? []) === ["frame-ancestors 'self'"] && ($r[1]['x-frame-options'] ?? []) === ['SAMEORIGIN']
    && ($r[1]['x-content-type-options'] ?? []) === ['nosniff'] && count($r[1]['content-security-policy-report-only'] ?? []) === 1;
$noInline  = static fn(string $html): bool => !preg_match('#<style|\sstyle\s*=|<[^>]+\son[a-z]+\s*=#i', $html)
    && !preg_match('#<script(?![^>]*(?:\bsrc=|application/json))#i', $html);
$internals = static fn(string $html): bool => (bool) preg_match('/not found|segment|exception|stack|#0 |\.php|packages|Z77\\\\/i', $html);
$pages     = static fn(): array => glob($site . '/var/cache/pages/*/*/*/*/*.html') ?: [];
$emptyPageCache = static function () use ($pages): void {
    array_map('unlink', $pages());
};

// ── A ───────────────────────────────────────────────────────────────────────
echo "A. Website 404\n";
$home = $ask('/');
check('A1 control: the home page is served in the layout', $home[0] === 200 && $inLayout($home[2]), [$home[0], substr($home[2], 0, 300)]);
$probe = 'gibt-es-nicht-4711';
$r     = $ask('/' . $probe, $navigate);
$page  = $r[2];
check('A2 an unknown address: 404 in the site\'s layout, with the menu', $r[0] === 404 && $inLayout($page) && substr_count($page, 'class="fe-topbar__link') >= 4, [$r[0], substr($page, 0, 400)]);
check('A3 title and text are German and plain', str_contains($page, '<h1 class="fe-hero__title">' . $title404 . '</h1>') && str_contains($page, 'Vielleicht ist die Adresse falsch geschrieben, oder die Seite wurde verschoben oder gelöscht.')
    && str_contains($page, '>Zur Startseite</a>') && str_contains($page, '<title>' . $title404));
check('A4 no internal message, nothing of the requested address, no canonical or link preview', !$internals($page) && !str_contains($page, $probe) && !str_contains($page, 'canonical') && !str_contains($page, 'og:url'), $page);
check('A5 no-store, noindex (header and head), no validator, no cache mark', $closedUp($r) && str_contains($page, '<meta name="robots" content="noindex">'), $r[1]);
check('A6 the security headers, each once; no inline style or script', $secured($r) && $noInline($page), $r[1]);
check('A7 no session is started for it', !isset($r[1]['set-cookie']), $r[1]);
check('A8 the menu marks no entry as current (the language switch does)', substr_count($page, 'fe-topbar__link--active') === substr_count($page, 'fe-topbar__link--lang fe-topbar__link--active'), $page);
$evil = $ask('/%22%3E%3Cscript%3Ealert(1)%3C%2Fscript%3E?x=%22%3E%3Cscript%3Ealert(2)%3C/script%3E', $navigate);
check('A9 markup in the address and its query reaches no page', $evil[0] === 404 && !str_contains($evil[2], 'alert('), $evil[2]);
foreach (['/frontend/main/index/nichts' => 'action', '/frontend/main/nichts/home' => 'controller', '/frontend/nichts' => 'group', '/alte-seite.html' => 'file', '/broschuere.pdf' => 'PDF', '/kontakt%2Fx' => 'refused path'] as $path => $what) {
    $x = $ask($path, $navigate);
    check("A10 {$what}: the same page", $x[0] === 404 && $x[2] === $page, [$x[0], substr($x[2], 0, 300)]);
}
$en = $ask('/en/nothing-here', $navigate);
check('A11 /en/…: English, its link leads to the English home page', $en[0] === 404 && str_contains($en[2], '<html lang="en"') && str_contains($en[2], 'This page does not exist') && str_contains($en[2], 'class="fe-button" href="/en"') && !str_contains($en[2], $title404), substr($en[2], 0, 600));
check('A12 the language switch leads to the home page of each language', str_contains($page, 'href="/en"') && str_contains($en[2], 'href="/"') && !str_contains($en[2], 'nothing-here'));
foreach (['/frontend/main/error', '/frontend/main/error/notFound', '/frontend/main/error/not-found', '/frontend/main/error/home'] as $path) {
    $x = $ask($path, $navigate);
    check("A13 {$path}: the page has no URL of its own", $x[0] === 404 && $x[2] === $page, [$x[0], substr($x[2], 0, 200)]);
}
$aboutUrl = preg_match('#href="(/[^"]*)"[^>]*>\s*Über uns#', $home[2], $m) ? $m[1] : '/about';
check('A14 control: the page «Über uns» exists and is cached', $ask($aboutUrl, $navigate)[0] === 200 && $pages() !== [], $aboutUrl);
$aboutDoc = null;
foreach (glob($site . '/data/content/about*.json') ?: [] as $doc) {
    $aboutDoc[$doc] = (string) file_get_contents($doc);
    unlink($doc);
}
$emptyPageCache();
$x = $ask($aboutUrl, $navigate);
check('A15 its content is gone (not published): 404, the same page, no trace of its menu mark or metadata', $x[0] === 404 && $x[2] === $page, [$x[0], substr($x[2], 0, 500)]);
check('A16 … not cacheable either', $closedUp($x), $x[1]);
check('A17 nothing entered the page cache', $pages() === [], $pages());
foreach ((array) $aboutDoc as $doc => $content) {
    file_put_contents($doc, $content);
}
check('A18 published again, it is back at once', $ask($aboutUrl, $navigate)[0] === 200);
$post = $ask('/' . $probe, $navigate, 'POST');
check('A19 a POST to an unknown address: the same page', $post[0] === 404 && $post[2] === $page, $post[0]);

// ── B ───────────────────────────────────────────────────────────────────────
echo "B. A project's own pages\n";
$webTpl   = 'override/z77/module/frontend/res/view/templates/Main/ErrorController/notFound.tpl.php';
$plainTpl = 'override/z77/shared/res/view/templates/errorPage.tpl.php';
$write('override/z77/shared/res/i18n/de.json', (string) json_encode(['errorPage.notFound.title' => 'Hier ist nichts & niemand']));
$x = $ask('/' . $probe, $navigate);
check('B1 other words: override/z77/shared/res/i18n/de.json', $x[0] === 404 && str_contains($x[2], 'Hier ist nichts &amp; niemand</h1>') && str_contains($x[2], '<title>Hier ist nichts &amp; niemand') && $inLayout($x[2]), substr($x[2], 0, 600));
$drop('override/z77/shared/res/i18n/de.json');
$write($webTpl, '<section class="projekt"><h1>Projektseite 404</h1></section>');
$x = $ask('/' . $probe, $navigate);
check('B2 another template: ' . $webTpl, $x[0] === 404 && str_contains($x[2], '<h1>Projektseite 404</h1>') && $inLayout($x[2]) && !str_contains($x[2], $title404 . '</h1>'), substr($x[2], 0, 600));
$drop($webTpl);
$write($plainTpl, '<!DOCTYPE html><title>P</title><body><b><?= $status ?>|<?= $title ?>|<?= $linkUrl ?></b></body>');
$x = $ask('/backend/nichts', $navigate);
check('B3 the plain page: ' . $plainTpl, $x[0] === 404 && str_contains($x[2], "<b>404|{$title404}|/backend</b>"), $x[2]);
$drop($plainTpl);

// ── C ───────────────────────────────────────────────────────────────────────
echo "C. The 404 page fails\n";
$header = 'override/z77/module/frontend/res/view/templates/partials/header.tpl.php';
$emptyPageCache();
$write($header, "HALF-A-PAGE<?php new PDO('mysql:host=127.0.0.1;port=1;dbname=x', 'SECRET-USER', 'SECRET-PW', [PDO::ATTR_TIMEOUT => 1]); ?>");
$x = $ask('/' . $probe, $navigate);
check('C1 the layout needs a database that is unreachable: the plain page, still 404', $x[0] === 404 && $isPlain($x[2]) && str_contains($x[2], $title404) && str_contains($x[2], 'href="/"'), [$x[0], $x[2]]);
check('C2 … no half page, no internals, same headers', !str_contains($x[2], 'HALF-A-PAGE') && !str_contains($x[2], 'SECRET') && !$internals($x[2]) && $closedUp($x) && $secured($x), $x[2]);
$x = $ask('/en/' . $probe, $navigate);
check('C3 … in the language of the address', str_contains($x[2], 'This page does not exist') && str_contains($x[2], 'href="/en"'), $x[2]);
$x = $ask('/', $navigate);
check('C4 the home page with the same layout: the plain 500', $x[0] === 500 && $isPlain($x[2]) && str_contains($x[2], $title500), [$x[0], $x[2]]);
$write($header, "<?php function z77_twice() {}\nfunction z77_twice() {} ?>");
$x = $ask('/' . $probe, $navigate);
check('C5 a compile error in the layout (no exception handler sees it): the plain page, still 404', $x[0] === 404 && $isPlain($x[2]) && str_contains($x[2], $title404), [$x[0], $x[2]]);
$write($header, "<?php ini_set('memory_limit', '24M'); \$s = []; while (true) { \$s[] = str_repeat('x', 100000) . count(\$s); } ?>");
$x = $ask('/' . $probe, $navigate);
check('C6 out of memory: the plain page, still 404', $x[0] === 404 && $isPlain($x[2]), [$x[0], $x[2]]);
$drop($header);
check('C7 without the fault: the website\'s page again', $ask('/' . $probe, $navigate)[2] === $page);

// ── D ───────────────────────────────────────────────────────────────────────
echo "D. Backend\n";
$out = [];
foreach (['/backend/nichts', '/backend/content/nichts', '/backend/content/navigation/nichts', '/backend/content/nichts/list', '/backend/alt.html'] as $path) {
    $x          = $ask($path, $navigate);
    $out[$path] = $x[2];
    check("D1 signed out, {$path}: 404, the plain page", $x[0] === 404 && $isPlain($x[2]) && str_contains($x[2], $title404) && $closedUp($x) && $secured($x), [$x[0], $x[2]]);
}
check('D2 one page for every unknown address: no module, menu or message in it', count(array_unique($out)) === 1 && !$internals($out['/backend/nichts']) && !preg_match('/Abmelden|Anmelden|Navigation|max/i', strip_tags($out['/backend/nichts'])), $out['/backend/nichts']);
check('D3 its link leads to /backend', str_contains($out['/backend/nichts'], '<a class="error-page__link" href="/backend">Zur Übersicht</a>'), $out['/backend/nichts']);
$b = new RealFlowBrowser($port);
$b->go('/backend/system/login/login', ['csrf_token' => $b->pageToken('/login'), 'username' => 'max', 'password' => 'Passwort-Sehr-Lang-1']);
check('D4 control: signed in', $b->go('/backend/system/dashboard/overview')[0] === 200);
$x = $b->go('/backend/nichts', null, $navigate);
check('D5 signed in: the very same page', $x[0] === 404 && $x[2] === $out['/backend/nichts'], [$x[0], $x[2]]);
$x = $b->go('/backend/system/system/clear-cache', null, $navigate);
check('D6 … also when the dispatcher refuses (a fetch-only action opened as a page)', $x[0] === 404 && $x[2] === $out['/backend/nichts'], [$x[0], $x[2]]);
$x = $b->go('/' . $probe, null, $navigate);
check('D7 signed in on the website: the same 404 page, without the admin overlay', $x[0] === 404 && $x[2] === $page, [$x[0], substr($x[2], 0, 300)]);
check('D8 … and still signed in afterwards', $b->go('/backend/system/dashboard/overview')[0] === 200);
$x = $ask('/backend/content/navigation/list', $navigate);
check('D9 an existing backend address signed out still goes to the login', $x[0] === 302 && ($x[1]['location'] ?? []) === ['/login'], [$x[0], $x[1]]);

// ── E ───────────────────────────────────────────────────────────────────────
echo "E. 400 and 500\n";
$x = $ask('/xx/seite', $navigate);
check('E1 an invalid route: 400, the plain page', $x[0] === 400 && $isPlain($x[2]) && str_contains($x[2], 'Diese Adresse ist ungültig') && !$internals($x[2]) && !str_contains($x[2], 'xx') && $closedUp($x) && $secured($x), [$x[0], $x[2]]);
$aboutTpl = 'override/z77/module/frontend/res/view/templates/Main/IndexController/aboutAction.tpl.php';
$emptyPageCache();
$write($aboutTpl, "HALF-A-PAGE<?php throw new RuntimeException('SECRET-MESSAGE'); ?>");
$x = $ask($aboutUrl, $navigate);
check('E2 an error in a page: 500, the plain page, no message and no half page', $x[0] === 500 && $isPlain($x[2]) && str_contains($x[2], $title500) && str_contains($x[2], 'Bitte versuchen Sie es in ein paar Minuten noch einmal.')
    && !str_contains($x[2], 'SECRET') && !str_contains($x[2], 'HALF') && !$internals($x[2]) && $noInline($x[2]), [$x[0], $x[2]]);
check('E3 … headers of an error, none of the page that failed', $closedUp($x) && $secured($x), $x[1]);
check('E4 … the message is in the log', str_contains((string) @file_get_contents($site . '/logs/php-error.log'), 'Uncaught RuntimeException: SECRET-MESSAGE'));
$x = $ask('/en/frontend/main/index/about', $navigate);
check('E5 in English on /en/…', $x[0] === 500 && str_contains($x[2], 'The page cannot be shown at the moment.'), [$x[0], $x[2]]);
$write($plainTpl, "PROJECT-HALF<?php throw new RuntimeException('SECRET-TEMPLATE'); ?>");
$x = $ask($aboutUrl, $navigate);
check('E6 the project\'s plain template throws: the kernel\'s is shown', $x[0] === 500 && $isPlain($x[2]) && !str_contains($x[2], 'PROJECT-HALF') && !str_contains($x[2], 'SECRET'), [$x[0], $x[2]]);
$write($plainTpl, "<?php function z77_twice() {}\nfunction z77_twice() {} ?>");
$x = $ask($aboutUrl, $navigate);
check('E7 … it does not compile: the kernel\'s too', $x[0] === 500 && $isPlain($x[2]), [$x[0], $x[2]]);
$drop($plainTpl);
$write('half-uploaded', '');
$x = $ask($aboutUrl, $navigate);
check('E8 the class ErrorPage is missing (a half-uploaded release): 500 with one last sentence', $x[0] === 500 && str_contains($x[2], 'Die Seite kann nicht angezeigt werden.') && !$internals($x[2]), [$x[0], $x[2]]);
$x = $ask('/' . $probe, $navigate);
check('E9 … and a 404 keeps its status', $x[0] === 404 && str_contains($x[2], 'Die Seite kann nicht angezeigt werden.'), [$x[0], $x[2]]);
$drop('half-uploaded', $aboutTpl);
$finderNow = (string) file_get_contents($site . '/config/fileFinder.inc.php');
$drop('config/fileFinder.inc.php');
$x = $ask('/', $navigate);
check('E10 a config file is missing (nothing is up yet): 500, the plain page', $x[0] === 500 && $isPlain($x[2]) && str_contains($x[2], $title500), [$x[0], $x[2]]);
$write('config/fileFinder.inc.php', $finderNow);
check('E11 repaired: the home page', $ask('/', $navigate)[0] === 200);

// ── F ───────────────────────────────────────────────────────────────────────
echo "F. Not a page\n";
foreach (['/assets/frontend/css/weg.css' => 'style', '/bilder/weg.jpg' => 'image', '/scripts/weg.min.js' => 'script', '/fonts/weg.woff2' => 'font'] as $path => $dest) {
    $x = $ask($path, ['Sec-Fetch-Mode: no-cors', 'Sec-Fetch-Dest: ' . $dest]);
    check("F1 a missing {$dest}: 404 with one short sentence", $x[0] === 404 && $x[2] === 'Nicht gefunden.' && $closedUp($x) && $secured($x) && !isset($x[1]['set-cookie']), [$x[0], $x[1], $x[2]]);
}
$x = $ask('/bilder/weg.png');
check('F2 … also without the browser\'s request headers (an old browser, a crawler)', $x[0] === 404 && $x[2] === 'Nicht gefunden.', [$x[0], $x[2]]);
check('F3 the same file opened by a person: the page', $ask('/bilder/weg.png', $navigate)[2] === $page);
$x    = $ask('/frontend/main/index/nichts', $fetch);
$json = json_decode($x[2], true);
check('F4 a fetch request: JSON, 404, a sentence instead of the internal message', $x[0] === 404 && str_starts_with($x[1]['content-type'][0] ?? '', 'application/json') && $json === ['error' => 'Nicht gefunden.', 'code' => 404, 'details' => null], [$x[0], $x[2]]);
check('F5 … not cacheable', $closedUp($x), $x[1]);
$x = $ask('/backend/nichts', $fetch);
check('F6 … below /backend the same', $x[0] === 404 && json_decode($x[2], true) === $json, $x[2]);
$x = $ask('/api/nichts');
$j = json_decode($x[2], true);
check('F7 /api keeps its envelope', is_array($j['error'] ?? null) && isset($j['error']['code'], $j['error']['message']) && !str_contains($x[2], '<'), [$x[0], $x[2]]);
$x = $ask('/' . $probe, $navigate, 'HEAD');
check('F8 HEAD: 404 and the headers of the page, no body', $x[0] === 404 && $x[2] === '' && $closedUp($x) && $secured($x) && str_starts_with($x[1]['content-type'][0] ?? '', 'text/html'), [$x[0], $x[1]]);

// ── G ───────────────────────────────────────────────────────────────────────
echo "G. DEBUG\n";
$write('var/state/debug.flag', '');
$x = $ask('/' . $probe, $navigate);
check('G1 404: the page in the layout, message and trace under it, escaped', $x[0] === 404 && $inLayout($x[2]) && str_contains($x[2], $title404) && str_contains($x[2], '<pre class="z77-error-details">')
    && str_contains($x[2], 'Module not Found: ' . $probe) && str_contains($x[2], '-&gt;setModule()') && strpos($x[2], 'z77-error-details') < strpos($x[2], '</body>'), substr($x[2], -1500));
$x = $ask('/%3Cb%3Eprobe', $navigate);
check('G2 a message that quotes the address is escaped', !str_contains($x[2], '<b>probe') && str_contains($x[2], '&lt;b&gt;probe'), substr($x[2], -1500));
$write($aboutTpl, "<?php (static function (string \$password): void { throw new RuntimeException('SECRET-MESSAGE'); })('SECRET-ARG'); ?>");
$x = $ask($aboutUrl, $navigate);
check('G3 500: the plain page with message and trace, never an argument', $x[0] === 500 && str_contains($x[2], '<body class="error-page">') && str_contains($x[2], 'RuntimeException: SECRET-MESSAGE') && str_contains($x[2], '#0 ') && !str_contains($x[2], 'SECRET-ARG'), [$x[0], $x[2]]);
$x = $ask('/backend/nichts', $navigate);
check('G4 the backend\'s page too', $x[0] === 404 && str_contains($x[2], '<body class="error-page">') && str_contains($x[2], 'z77-error-details'), $x[2]);
$x = json_decode($ask('/frontend/main/index/nichts', $fetch)[2], true);
check('G5 fetch: the message and a trace without arguments', str_contains($x['error'] ?? '', 'Action not Found') && is_array($x['details'] ?? null) && array_filter($x['details'], static fn(array $f): bool => isset($f['args'])) === [], $x);
$drop('var/state/debug.flag', $aboutTpl);

// ── H ───────────────────────────────────────────────────────────────────────
echo "H. By source\n";
$tpl   = (string) file_get_contents($root . '/packages/kernel/shared/res/view/templates/errorPage.tpl.php');
$calls = [];
foreach (token_get_all($tpl) as $token) {
    if (is_array($token) && in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_INCLUDE, T_REQUIRE, T_OBJECT_OPERATOR, T_DOUBLE_COLON], true)) {
        $calls[] = $token[1];
    }
}
check('H1 the plain template calls nothing and includes nothing', $calls === [], $calls);
check('H2 … and holds no inline style or script', $noInline($tpl) && !str_contains($tpl, '<script'));
$texts = (new ReflectionClassConstant(Z77\Core\Exception\ErrorPage::class, 'TEXTS'))->getValue();
foreach (['de', 'en', 'fr'] as $lang) {
    $words = json_decode((string) file_get_contents($root . "/packages/kernel/shared/res/i18n/{$lang}.json"), true);
    check("H3 {$lang}: the dictionary and the plain page say the same", [$words['errorPage.notFound.title'] ?? '', $words['errorPage.notFound.text'] ?? '', $words['errorPage.notFound.home'] ?? '', $words['errorPage.notFound.label'] ?? '']
        === [$texts[$lang][404][0], $texts[$lang][404][1], $texts[$lang]['home'], $texts[$lang]['label'] . ' 404']);
}
check('H4 Swiss spelling: no «ß»', !str_contains((string) json_encode($texts, JSON_UNESCAPED_UNICODE), 'ß'));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
