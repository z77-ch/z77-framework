<?php

/**
 * The three add forms that read a JSON body (CLI, real stack in PHP's built-in server, a real MariaDB,
 * throwaway schema) — security.md rule «page-mode POST». They had no CSRF check in page mode: the
 * global check covers Fetch POSTs only, and a body in JSON still arrives without one when a request
 * does not say it is a fetch. What is load-bearing: a POST without a token changes nothing, however
 * it comes; the real form, a fetch POST with the header as core.js sends it, still works; the GET
 * still shows the form.
 *
 * Before the database, a source scan of every package (CSRF-SCAN-1…5): no add/create action and no
 * action that reads a POST goes without `#[Csrf]`, `#[Fetch]`, `#[CapabilityPost]` or a token check
 * (security.md SEC-JSONPOST-001, amended 2026-12-11); a `#[Fetch]`-only action reads its body under
 * isPost(). Through the stack: a Fetch PUT / DELETE / PATCH without the header is refused by the
 * guard (security.md CSRF-METHOD-001).
 *
 * Run: php tests/form-post-csrf.php
 * Needs what tests/module-contact.php needs: vendor/ with Doctrine, a reachable MariaDB, credentials
 * in `%USERPROFILE%\.z77\mariadb.txt` or Z77_TEST_DB_*.
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "form-post-csrf: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $autoload;
require_once __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/real-flow-server.php';

use Doctrine\DBAL\DriverManager;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Z77\Core\DI;
use Z77\Core\Libraries\CacheManager;
use Z77\Core\Libraries\ConfigManager;
use Z77\Core\Libraries\FileFinder;
use Z77\Core\Services\ModuleManager;
use Z77\Persistence\Doctrine\Console\MigrationDirectories;
use Z77\Persistence\Doctrine\Console\MigrationsApplication;
use Z77\Persistence\Doctrine\Bootstrap as DoctrineBootstrap;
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

/**
 * Every method under packages/<pkg>/src, per file: its attribute names (short) and its own body.
 * A token scan of the source, no autoload: a trait or a controller whose module is not installed
 * here is read all the same.
 *
 * @return array<string, array<string, array{attrs: list<string>, body: string}>> file => name => method
 */
function sourceMethods(string $root): array
{
    $found = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/packages', FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $path = str_replace('\\', '/', $file->getPathname());
        if (!str_ends_with($path, '.php') || !str_contains($path, '/src/')) {
            continue;
        }
        $t = PhpToken::tokenize((string) file_get_contents($path));
        $n = count($t);
        for ($i = 0; $i < $n; $i++) {
            if ($t[$i]->id !== T_FUNCTION) {
                continue;
            }
            $j = $i + 1;
            while ($j < $n && $t[$j]->id === T_WHITESPACE) { $j++; }
            if ($j >= $n || $t[$j]->id !== T_STRING) {
                continue;   // a closure
            }
            // Attributes: walk back over modifiers, comments and whole `#[...]` blocks.
            $attrs = [];
            for ($k = $i - 1; $k > 0; $k--) {
                if (in_array($t[$k]->id, [T_WHITESPACE, T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                if ($t[$k]->text !== ']') {
                    break;
                }
                $depth = 0;
                $block = '';
                for (; $k > 0; $k--) {
                    $block = $t[$k]->text . $block;
                    if ($t[$k]->text === ']') { $depth++; }
                    if ($t[$k]->text === '[' || $t[$k]->id === T_ATTRIBUTE) { $depth--; }
                    if ($depth === 0) { break; }
                }
                // The names at the block's top level: `#[Fetch, HttpMethod('POST')]` → Fetch, HttpMethod.
                $flat = (string) preg_replace('/\((?:[^()]|(?R))*\)/', '', $block);
                preg_match_all('/([A-Za-z_\\\\]+)\s*(?=[,\]])/', $flat, $m);
                foreach ($m[1] as $name) {
                    $attrs[] = substr((string) strrchr('\\' . $name, '\\'), 1);
                }
            }
            $b = $j;
            while ($b < $n && $t[$b]->text !== '{' && $t[$b]->text !== ';') { $b++; }
            if ($b >= $n || $t[$b]->text === ';') {
                continue;   // abstract or interface
            }
            $depth = 0;
            $body  = '';
            for ($m = $b; $m < $n; $m++) {
                $body .= $t[$m]->text;
                if ($t[$m]->text === '{' || $t[$m]->id === T_CURLY_OPEN || $t[$m]->id === T_DOLLAR_OPEN_CURLY_BRACES) { $depth++; }
                if ($t[$m]->text === '}' && --$depth === 0) { break; }
            }
            $found[substr($path, strlen($root) + 1)][$t[$j]->text] = ['attrs' => $attrs, 'body' => $body];
        }
    }
    return $found;
}

/** A method's body plus the bodies of the same file's methods it calls (`$this->x(`, `self::x(`), transitively. */
function bodyWithHelpers(array $methods, string $name, array &$seen = []): string
{
    if (isset($seen[$name]) || !isset($methods[$name])) {
        return '';
    }
    $seen[$name] = true;
    $body = $methods[$name]['body'];
    preg_match_all('/(?:\$this->|self::|static::)(\w+)\s*\(/', $body, $m);
    foreach (array_unique($m[1]) as $called) {
        $body .= "\n" . bodyWithHelpers($methods, $called, $seen);
    }
    return $body;
}

// ── Source scan (no database): no state-changing action without a CSRF check ──────────
// SEC-JSONPOST-001 named three add actions and claimed «no others»; eleven more add forms
// (address types, content, metadata, aliases, navigation, translations, backend users, dunning
// levels, payment targets, payment terms, tax codes) had none (2026-12-11). They delegate to a
// shared add/edit helper whose entity token only guards the EDIT branch — an add has no record
// to bind a token to — so a scan of «reads a POST, checks a token» does not see them. Hence two
// rules, the first by name.
echo "Source scan\n";
$guardAttrs  = ['Csrf', 'Fetch', 'CapabilityPost'];
$tokenCheck  = '/validateEntityToken\(|getCsrfService\(\)->validate\(|csrfService->validate\(|csrfIsValid\(/';
$readsPost   = '/->isPost\(\)|getJsonBody\(\)|getPostParameter\(|getPostData\(/';
// An action that creates a record and still needs no attribute — each with its reason.
$createExempt = [
    'packages/module-dms/src/Ui/DriveControllerTrait.php::addAction' => 'renders the upload modal; the upload posts to its own actions',
];
// An action that reads a POST and checks nothing — each with its reason.
$postExempt = [
    'packages/module-member/src/Ui/Controllers/Main/RegisterController.php::checkAction' => 'the blur check of one field: reads, stores nothing',
];
$sources     = sourceMethods(str_replace('\\', '/', dirname(__DIR__)));
$createBare  = [];
$postBare    = [];
$exemptPosts = [];
$creates     = 0;
foreach ($sources as $file => $methods) {
    foreach ($methods as $name => $method) {
        if (!preg_match('/^\w+Action$/', $name)) {
            continue;
        }
        $key     = "{$file}::{$name}";
        $guarded = array_intersect($guardAttrs, $method['attrs']) !== [];
        $full    = bodyWithHelpers($methods, $name);
        if (preg_match('/^(add|create|new|open)([A-Z]\w*)?Action$/', $name)) {
            $creates++;
            // Only the action's OWN body counts as a token check here: the shared helper's entity
            // token is the edit's (see above).
            if (!$guarded && !preg_match($tokenCheck, $method['body'])) {
                if (!isset($createExempt[$key])) {
                    $createBare[] = $key;
                } elseif (preg_match($readsPost, $full)) {
                    $exemptPosts[] = $key;
                }
            }
        }
        if (!$guarded && preg_match($readsPost, $method['body']) && !preg_match($tokenCheck, $full) && !isset($postExempt[$key])) {
            $postBare[] = $key;
        }
    }
}
check("CSRF-SCAN-1 the scan finds the create actions ({$creates})", $creates >= 30, (string) $creates);
check('CSRF-SCAN-2 every add/create/new/open action carries #[Csrf], #[Fetch] or #[CapabilityPost], or checks a token in its own body', $createBare === [], implode(', ', $createBare));
check('CSRF-SCAN-3 an exempt create action reads no POST (itself or its helpers)', $exemptPosts === [], implode(', ', $exemptPosts));
// #[Fetch] counts as a guard in SCAN-2/4 because AccessGuard's global Fetch check covers EVERY
// non-read method, not only POST (CSRF-METHOD-001, 2026-12-12) — held by source here.
$guardSrc        = (string) file_get_contents(dirname(__DIR__) . '/packages/kernel/core/src/Services/AccessGuard.php');
$globalCoversAll = str_contains($guardSrc, '$request->getMode() === RequestMode::Fetch && !$request->isReadMethod()');
check('CSRF-SCAN-4 every action that reads a POST carries one of those attributes or checks a token (itself or its helpers); #[Fetch] counts because the global Fetch check covers every non-read method (AccessGuard, by source)',
    $postBare === [] && $globalCoversAll, implode(', ', $postBare) . ($globalCoversAll ? '' : ' | AccessGuard: the global Fetch check is not on !isReadMethod()'));

// SCAN-5: an action with only #[Fetch] — no #[HttpMethod], #[Csrf] or #[CapabilityPost] — answers
// every method in Fetch mode; whatever it reads from a body it reads under isPost(), the write branch
// the token check guards. Each exemption with its reason.
$fetchOnlyExempt = [
    'packages/module-dms/src/Ui/ChunkedUploadTrait.php::chunkStatusAction' => 'a status read: takes the upload id from the query or the body, writes nothing',
];
$readsBody     = '/getJsonBody\(\)|getPostParameter\(|getPostParameters\(|getPostData\(|getUploadedFiles?\(/';
$fetchOnlyBare = [];
foreach ($sources as $file => $methods) {
    foreach ($methods as $name => $method) {
        if (!preg_match('/^\w+Action$/', $name) || !in_array('Fetch', $method['attrs'], true)
            || array_intersect(['HttpMethod', 'Csrf', 'CapabilityPost'], $method['attrs']) !== []) {
            continue;
        }
        $full = bodyWithHelpers($methods, $name);
        if (preg_match($readsBody, $full) && !preg_match('/->isPost\(\)/', $full) && !isset($fetchOnlyExempt["{$file}::{$name}"])) {
            $fetchOnlyBare[] = "{$file}::{$name}";
        }
    }
}
check('CSRF-SCAN-5 an action with only #[Fetch] (no #[HttpMethod(\'POST\')]) reads its body only under isPost()', $fetchOnlyBare === [], implode(', ', $fetchOnlyBare));

$credentials = [
    'host'     => getenv('Z77_TEST_DB_HOST') ?: 'localhost',
    'user'     => getenv('Z77_TEST_DB_USER') ?: 'z77test',
    'password' => getenv('Z77_TEST_DB_PASSWORD') ?: '',
];
if ($credentials['password'] === '') {
    $file = rtrim((string) (getenv('USERPROFILE') ?: getenv('HOME')), '/\\') . '/.z77/mariadb.txt';
    foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
        if (str_starts_with($line, $credentials['user'] . '=')) {
            $credentials['password'] = substr($line, strlen($credentials['user']) + 1);
        }
    }
}
if ($credentials['password'] === '') {
    fwrite(STDERR, "form-post-csrf: no database password — %USERPROFILE%\\.z77\\mariadb.txt or Z77_TEST_DB_PASSWORD.\n");
    exit(2);
}

$root   = str_replace('\\', '/', dirname(__DIR__));
$dbName = 'z77test_' . bin2hex(random_bytes(4));
$admin  = DriverManager::getConnection(['driver' => 'pdo_mysql', 'host' => $credentials['host'], 'user' => $credentials['user'], 'password' => $credentials['password']]);
$admin->executeStatement("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-form-post-csrf-' . getmypid();
$site = $base . '/site';
mkdir($base, 0777, true);
define('ABS_BASE_PATH', $site);
define('DEBUG', false);
$removeTree = static function (string $dir) use (&$removeTree): void {
    foreach (glob($dir . '/{,.}*', GLOB_BRACE) ?: [] as $f) {
        if (basename($f) === '.' || basename($f) === '..') { continue; }
        is_dir($f) ? $removeTree($f) : @unlink($f);
    }
    @rmdir($dir);
};
register_shutdown_function(static function () use ($admin, $dbName, $removeTree, $base): void {
    try { $admin->executeStatement("DROP DATABASE IF EXISTS `{$dbName}`"); } catch (\Throwable) {}
    $removeTree($base);
});

$hash = password_hash('Passwort-Sehr-Lang-1', PASSWORD_BCRYPT, ['cost' => 4]);
realFlowSite($site, $root, [['id' => 1, 'username' => 'max', 'email' => 'max.muster@example.ch', 'password_hash' => $hash, 'roles' => ['superUser'], 'sort_key' => 0]]);

// The three modules on top of the minimal installation, and the database behind them.
$finder = (string) file_get_contents($site . '/config/fileFinder.inc.php');
file_put_contents($site . '/config/fileFinder.inc.php', str_replace(
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),",
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),\n"
    . "        'Z77\\\\Module\\\\Contact\\\\'  => \$entry('module-contact'),\n"
    . "        'Z77\\\\Module\\\\Mandator\\\\' => \$entry('module-mandator'),\n"
    . "        'Z77\\\\Module\\\\Vat\\\\'      => \$entry('module-vat'),\n"
    . "        'Z77\\\\Module\\\\Financial\\\\' => \$entry('module-financial'),",
    $finder
));
$modules = (string) file_get_contents($site . '/config/moduleManager.inc.php');
file_put_contents($site . '/config/moduleManager.inc.php', (string) preg_replace("/('backend' =>\s*array \(\s*\),)/", "$1\n    'contact' => array (),\n    'mandator' => array (),\n    'vat' => array (),\n    'financial' => array (),", $modules));
mkdir($site . '/config/client', 0777, true);
file_put_contents($site . '/config/client/database.inc.php', '<?php return ' . var_export(['host' => $credentials['host'], 'port' => null, 'name' => $dbName, 'user' => $credentials['user'], 'password' => $credentials['password']], true) . ';');
@mkdir($site . '/data/framework/contact', 0777, true);
copy($root . '/packages/module-contact/data/framework/contact/address_types.default.json', $site . '/data/framework/contact/address_types.json');
@mkdir($site . '/data/framework/vat', 0777, true);
foreach (['tax_codes', 'tax_rates'] as $name) {
    copy($root . "/packages/module-vat/data/framework/vat/{$name}.default.json", $site . "/data/framework/vat/{$name}.json");
}

// The schema, by the modules' own migrations.
DI::getInstance(true)
    ->set('CacheManager', CacheManager::class, true)
    ->set('FileFinder', fn($c) => new FileFinder($c->get('CacheManager')), true)
    ->set('ConfigManager', fn($c) => new ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
    ->set('ModuleManager', fn($c) => new ModuleManager($c->get('ConfigManager')), true)
    ->set('DataSourceResolver', fn() => new DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']), true)
    ->set('UnifiedEntityManager', fn($c) => new UnifiedEntityManager($c->get('DataSourceResolver')), true);
DI::getCacheManager()->setCacheDir($site . '/var/cache');
$app = MigrationsApplication::create(
    DoctrineBootstrap::buildEntityManager(),
    MigrationDirectories::collect(DI::getModuleManager(), DI::getFileFinder()),
    DI::getCacheManager()->generatedPhp(),
    MigrationDirectories::missing(DI::getModuleManager(), DI::getFileFinder())
);
$app->setAutoExit(false);
$out  = new BufferedOutput();
$code = $app->run(new ArrayInput(['command' => 'migrate', '--no-interaction' => true]), $out);
check('the schema is migrated', $code === 0, substr($out->fetch(), 0, 400));

$db    = DriverManager::getConnection(['driver' => 'pdo_mysql', 'dbname' => $dbName, 'host' => $credentials['host'], 'user' => $credentials['user'], 'password' => $credentials['password']]);
$count = static fn(string $table): int => (int) $db->fetchOne("SELECT COUNT(*) FROM {$table}");

$port = realFlowServer($site, $base . '/sessions', $base . '/server.log');
$b    = new RealFlowBrowser($port);
$r    = $b->go('/backend/system/login/login', ['csrf_token' => $b->pageToken('/login'), 'username' => 'max', 'password' => 'Passwort-Sehr-Lang-1']);
check('signed in', in_array($r[0], [302, 303], true), (string) $r[0]);
$token = $b->pageToken('/backend/system/dashboard/overview');
check('a token from the shell', strlen($token) >= 20);

$cases = [
    ['Kontakt anlegen', '/backend/contact/contact/add', 'contact', ['kind' => 'organisation', 'company' => 'Beispiel AG', 'language' => 'de']],
    // A WINDOW form since the chart's new screen (owner 2026-12-09, ADR-047): core.js sends it as the
    // browser would (FormData → `$_POST`, the token in the body AND the header), not as JSON.
    ['Konto anlegen', '/backend/finance/account/add', 'account', ['number' => '1000', 'name' => 'Kasse', 'type' => 'asset'], true],
    ['Geschäftsjahr eröffnen', '/backend/finance/fiscal-year/open', 'fiscal_year', ['start_date' => '2031-01-01', 'end_date' => '2031-12-31', 'code' => '2031']],
];
foreach ($cases as $case) {
    [$label, $url, $table, $body] = $case;
    $window = $case[4] ?? false;
    echo "{$label}\n";
    $json   = (string) json_encode($body);
    $before = $count($table);

    $form = $b->fetchGet($url);
    check('GET: the form', $form[0] === 200 && ($window ? str_contains($form[2], 'data-window="') && str_contains($form[2], '<form method="post"') : str_contains($form[2], 'data-fetch-post')), $form[0] . ' ' . substr($form[2], 0, 160));

    $r = $b->go($url, $json);
    check('a page POST with a JSON body, no token: refused', $count($table) === $before && $r[0] === 303, $r[0] . ' rows ' . $count($table) . ' ' . substr($r[2], 0, 120));
    $r = $b->go($url, ['csrf_token' => str_repeat('a', 64)] + $body);
    check('a page POST with a wrong token in the body: refused', $count($table) === $before && $r[0] === 303, $r[0] . ' rows ' . $count($table));
    $r = $b->go($url, $json, ['X-CSRF-Token: ' . str_repeat('a', 64)]);
    check('a page POST with a wrong token in the header: refused', $count($table) === $before && $r[0] === 303, $r[0] . ' rows ' . $count($table));
    $r = $b->fetchPost($url, $body, null);
    check('a fetch POST without the header: refused by the guard', str_contains($r[2], 'CSRF token invalid') && $count($table) === $before, substr($r[2], 0, 120));

    $r = $window
        ? $b->go($url, ['csrf_token' => $token] + $body, ['Sec-Fetch-Mode: cors', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $token])
        : $b->fetchPost($url, $body, $token);
    check('the real form, a fetch POST with the header: it works', $r[0] === 200 && $count($table) === $before + 1, $r[0] . ' rows ' . $count($table) . ' ' . substr($r[2], 0, 300));
}

// CSRF-METHOD-001: a Fetch write is token-checked whatever its method. The job schedule is a
// #[Fetch]-only action: without the header the guard answers, not the action («Unbekannter Job»).
echo "Fetch writes other than POST (CSRF-METHOD-001)\n";
$fetchWrite = static function (string $method, string $path, string $json) use ($port, $b): array {
    $pairs = [];
    foreach ($b->cookies as $k => $v) {
        $pairs[] = "{$k}={$v}";
    }
    $body = (string) @file_get_contents("http://127.0.0.1:{$port}{$path}", false, stream_context_create(['http' => [
        'ignore_errors' => true, 'timeout' => 30, 'follow_location' => 0, 'method' => $method, 'content' => $json,
        'header' => implode("\r\n", ['Sec-Fetch-Mode: cors', 'Content-Type: application/json', 'Cookie: ' . implode('; ', $pairs)]),
    ]]));
    return [$body];
};
foreach (['PUT', 'DELETE', 'PATCH'] as $method) {
    [$body] = $fetchWrite($method, '/backend/service/job/schedule', (string) json_encode(['job' => 'nope', 'expression' => '@daily']));
    check("a Fetch {$method} without X-CSRF-Token: the guard's error envelope, the action not reached",
        str_contains($body, 'CSRF token invalid') && !str_contains($body, 'Unbekannter Job'), substr($body, 0, 160));
}
$before = $count('contact');
[$body] = $fetchWrite('PUT', '/backend/contact/contact/add', (string) json_encode($cases[0][3]));
check('a Fetch PUT without X-CSRF-Token on an add form: refused, nothing changed', str_contains($body, 'CSRF token invalid') && $count('contact') === $before, substr($body, 0, 160));

$log = (string) @file_get_contents($site . '/logs/php-error.log') . (string) @file_get_contents($base . '/server.log');
check('no PHP fatal in the logs', !preg_match('/PHP Fatal/', $log), (string) (preg_match('/.*PHP Fatal.*/', $log, $m) ? $m[0] : ''));

echo "\nform-post-csrf: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
