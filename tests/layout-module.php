<?php

/**
 * Layout-module harness (CLI, real stack in PHP's built-in server, no DB) — LAYOUT-MODULE-001, view-layer.md
 * «wearing another module's layout»: the controller layout config key `layoutModule`.
 *
 * What is load-bearing here:
 *
 *   A. A page of the fixture module `probe` that names `frontend` stands in the website: skeleton, header,
 *      footer, stylesheets, scripts, site identity, language switch and hreflang are the website's, `main`
 *      (and what it includes without a namespace) is the module's own, the own controller config's assets
 *      come after the website's; under /fr/, behind an alias, and in fetch mode.
 *   B. Override-first: the project's website layoutConfig and header are worn, a partial the header names
 *      without a namespace is the website's; the website's own `body.main` pin is not worn; a project's
 *      controller config drops the key.
 *   C. The own controller config on top: its entries without a namespace are the own module's, skeleton
 *      included.
 *   D. A layout module that is not installed → a clean 404, page and fetch mode — also when it is the
 *      installation's configured default module.
 *   E. Without the key: the page of the fixture module, as recorded.
 *   F. The backend's metadata list (metadata.md): a page is listed under the view area whose layout it
 *      wears, override-first, and what is entered there is printed on the page, per language. Every other
 *      entry is listed as by its own module.
 *   R. Optional, `Z77_LAYOUT_REFERENCE=<git revision>`: the framework's own pages are byte-identical to the
 *      ones the three production files of that revision render (424d9a24 = the last one before the key).
 *
 * Run: php tests/run.php layout-module
 */

$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "layout-module: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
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
        return;
    }
    $fail++;
    $detail = is_string($got) ? $got : (string) json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    echo "  FAIL {$label}" . ($detail !== '' ? ' — ' . $detail : '') . "\n";
}

$root = str_replace('\\', '/', dirname(__DIR__));
$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-layout-module-' . getmypid() . '-' . bin2hex(random_bytes(3));
mkdir($base, 0777, true);
// Registered from inside a shutdown function, so it runs after the servers were stopped.
register_shutdown_function(static function () use ($base): void {
    register_shutdown_function(static function () use ($base): void {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($base);
    });
});

// ── the fixture module ──────────────────────────────────────────────────────
$controller = static fn(string $name): string => <<<PHP
<?php
namespace Z77\\Module\\Probe\\Ui\\Controllers\\Main;

final class {$name} extends \\Z77\\Core\\Controller\\AbstractBaseController
{
    protected function showAction(): \\Z77\\Core\\Http\\Response\\HtmlResponse
    {
        return \$this->html();
    }
}
PHP;
$page = <<<'PHP'
<section class="probe" data-site="<?= e($site->name) ?>" data-language="<?= e($language) ?>"><?= $this->partial('partials/badge') ?></section>
PHP;
$probe = [
    'src/App/Config/probeConfig.inc.php' => <<<'PHP'
<?php
use Z77\Core\Config\AuthRole;

return [
    'defaultGroup'  => 'main',
    'groupDefaults' => ['main' => 'plain'],
    'defaultAction' => 'show',
    'controllers'   => ['main' => ['*' => ['controllerRole' => AuthRole::GUEST]]],
    'cache'         => ['enabled' => false],
];
PHP,
    'src/Ui/Config/layoutConfig.inc.php' => <<<'PHP'
<?php
return [
    'documentTpl'   => ['name' => 'probe-skeleton'],
    'styleSheets'   => [['name' => 'probe']],
    'levelElements' => ['head' => ['links' => 'partials/links'], 'body' => ['header' => 'partials/header']],
    'javascripts'   => [['name' => 'probe']],
];
PHP,
    'src/Ui/Config/Main/wornControllerConfig.inc.php' => <<<'PHP'
<?php
return [
    'layoutModule' => 'frontend',
    'styleSheets'  => [['name' => 'probe']],
    'javascripts'  => [['name' => 'probe']],
];
PHP,
    'src/Ui/Config/Main/skeletonControllerConfig.inc.php' => <<<'PHP'
<?php
return [
    'layoutModule'  => 'frontend',
    'documentTpl'   => ['name' => 'probe-skeleton'],
    'levelElements' => ['body' => ['aside' => 'partials/aside']],
];
PHP,
    'src/Ui/Config/Main/aliasControllerConfig.inc.php'  => "<?php\nreturn ['layoutModule' => 'frontend'];\n",
    'src/Ui/Config/Main/orderFormControllerConfig.inc.php' => "<?php\nreturn ['layoutModule' => 'member'];\n",
    'src/Ui/Config/Main/orphanControllerConfig.inc.php' => "<?php\nreturn ['layoutModule' => 'nowhere'];\n",
    'res/view/templates/probe-skeleton.tpl.php' => <<<'PHP'
<!DOCTYPE html>
<html lang="<?= e($language) ?>" class="probe-page">
<head>
<?= $head ?>
<?= $css ?>
<?= $jsHead ?>
</head>
<body>
<?= $header ?? '' ?>
<?= $aside ?? '' ?>
<main><?= $main ?></main>
<?= $jsFooter ?>
</body>
</html>
PHP,
    'res/view/templates/partials/links.tpl.php' => <<<'PHP'
<title><?= e($site->name ?: 'Probe') ?></title>
<link rel="canonical" href="<?= e($seo['canonical']) ?>">
<?php foreach ($seo['alternates'] as $alt): ?>
<link rel="alternate" hreflang="<?= e($alt['hreflang']) ?>" href="<?= e($alt['url']) ?>">
<?php endforeach; ?>
PHP,
    'res/view/templates/partials/header.tpl.php' => '<header class="probe-header" data-switch="<?= count($languageSwitch) ?>"><?= $this->partial(\'partials/badge\') ?></header>',
    'res/view/templates/partials/aside.tpl.php'  => '<aside class="probe-aside"></aside>',
    'res/view/templates/partials/badge.tpl.php'  => '<b>badge of probe</b>',
];
foreach (['WornController', 'AliasController', 'SkeletonController', 'OrphanController', 'OrderFormController', 'PlainController'] as $name) {
    $probe['src/Ui/Controllers/Main/' . $name . '.php'] = $controller($name);
    $probe['res/view/templates/Main/' . $name . '/showAction.tpl.php'] = $page;
}

$hash  = password_hash('Passwort-Sehr-Lang-1', PASSWORD_BCRYPT, ['cost' => 4]);
$write = static function (string $file, string $content): void {
    if (!is_dir(dirname($file))) {
        mkdir(dirname($file), 0777, true);
    }
    file_put_contents($file, $content);
};
$copyTree = static function (string $from, string $to) use ($write): void {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS)) as $file) {
        $write($to . str_replace('\\', '/', substr($file->getPathname(), strlen($from))), (string) file_get_contents($file->getPathname()));
    }
};

/**
 * An installation with the website (unless $website is false), the member area and the fixture module;
 * returns the port of its server.
 *
 * @param array<string, string> $override project files, `frontend/…` or `probe/…`
 * @param string                $reference git revision whose three production files the server runs
 */
$makeSite = static function (string $name, array $override = [], bool $website = true, string $reference = '') use ($base, $root, $probe, $hash, $write, $copyTree): int {
    $site = $base . '/' . $name;
    realFlowSite($site, $root, [['id' => 1, 'username' => 'max', 'email' => 'max.muster@example.ch', 'password_hash' => $hash, 'roles' => ['superUser'], 'sort_key' => 0]]);
    realFlowAddMember($site, $root);
    $write($site . '/config/i18n.inc.php', "<?php\nreturn ['defaultLanguage' => 'de', 'languages' => ['de', 'fr', 'en']];\n");
    foreach (glob($root . '/packages/kernel/core/data/content/*.default.json') as $seed) {
        $write($site . '/data/content/' . str_replace('.default.json', '.json', basename($seed)), (string) file_get_contents($seed));
    }
    $copyTree($root . '/packages/module-frontend/res/assets', $site . '/public/assets/frontend');
    foreach ($probe as $rel => $content) {
        $write($site . '/probe/' . $rel, $content);
    }
    $write($site . '/public/assets/probe/css/probe.css', "section.probe { color: red; }\n");
    $write($site . '/public/assets/probe/js/probe.js', "// probe\n");
    $write($site . '/public/assets/probe/js/probe.min.js', "// probe\n");

    // What every website has: its identity and languages, in the project's frontendConfig.
    $override += ['frontend/src/App/Config/frontendConfig.inc.php' => '<?php return array_merge(require ' . var_export($root . '/packages/module-frontend/src/App/Config/frontendConfig.inc.php', true) . ", [
        'languages' => ['de', 'fr', 'en'],
        'site' => ['name' => 'Beispiel AG', 'author' => 'Beispiel Autor', 'locales' => ['de' => 'de_CH', 'fr' => 'fr_CH']],
    ]);\n"];
    foreach ($override as $rel => $content) {
        $write($site . '/override/' . $rel, $content);
    }

    $finder   = (string) file_get_contents($site . '/config/fileFinder.inc.php');
    $frontend = "        'Z77\\\\Module\\\\Frontend\\\\' => \$entry('module-frontend'),\n";
    $paths    = static fn(string $key, string $package): string => "['sourcePaths' => [" . var_export($site . '/override/' . $key, true) . ", {$package}], 'assetPaths' => [" . var_export($site . '/public/assets/' . $key, true) . ']]';
    $write($site . '/config/fileFinder.inc.php', str_replace(
        $frontend,
        ($website ? "        'Z77\\\\Module\\\\Frontend\\\\' => " . $paths('frontend', "\$packages . 'module-frontend'") . ",\n" : '')
            . "        'Z77\\\\Module\\\\Probe\\\\' => " . $paths('probe', var_export($site . '/probe', true)) . ",\n",
        str_replace("\r\n", "\n", $finder)
    ));
    $modules = require $site . '/config/moduleManager.inc.php';
    $modules['modules']['probe'] = [];
    if (!$website) {
        unset($modules['modules']['frontend']);   // `defaultModule` stays `frontend`, as the installer writes it
    }
    $write($site . '/config/moduleManager.inc.php', "<?php\nreturn " . var_export($modules, true) . ";\n");

    // The navigation entry a project would add, with its own alias.
    foreach ([
        'navigation'         => ['id' => 900, 'key' => null, 'name' => 'Probe', 'module' => 'probe', 'group' => 'main', 'controller' => 'alias', 'action' => 'show', 'slot' => 'frontend-route', 'ref' => null, 'active' => true, 'param' => '', 'sort_key' => 0, 'parent_id' => null],
        'navigation_aliases' => ['id' => 900, 'navigation_id' => 900, 'path' => '/anmeldung', 'is_canonical' => true, 'active' => true],
    ] as $store => $row) {
        $file   = $site . '/data/framework/routing/' . $store . '.json';
        $rows   = json_decode((string) file_get_contents($file), true);
        $rows[] = $row;
        $write($file, (string) json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    $map = [];
    foreach ($reference === '' ? [] : ['Controller/AbstractBaseController', 'Services/HtmlView', 'Services/LayoutManager'] as $class) {
        $old = (string) shell_exec('git -C ' . escapeshellarg($root) . ' show ' . escapeshellarg("{$reference}:packages/kernel/core/src/{$class}.php"));
        $map['Z77\\Core\\' . str_replace('/', '\\', $class)] = $file = $site . '/reference/' . basename($class) . '.php';
        $write($file, $old);
    }
    $stub = (string) file_get_contents($site . '/vendor/autoload.php');
    $write($site . '/vendor/autoload.php', str_replace('return require ', '$loader = require ', $stub)
        . "\n\$loader->addClassMap(" . var_export($map, true) . ");\n"
        . '$loader->addPsr4(' . var_export('Z77\\Module\\Probe\\', true) . ', ' . var_export($site . '/probe/src', true) . ");\nreturn \$loader;\n");

    return realFlowServer($site, $base . '/sessions-' . $name, $base . '/server-' . $name . '.log');
};

$all = static function (string $pattern, string $html): array {
    preg_match_all($pattern, $html, $m);
    return $m[1];
};
$css = static fn(string $html): array => $all('#<link rel="stylesheet" href="([^"]+)"#', (string) preg_replace('/_at-\d+/', '', $html));
$js  = static fn(string $html): array => $all('#<script src="([^"]+)"#', (string) preg_replace('/_at-\d+/', '', $html));
$cut = static fn(string $html, string $from, string $to): string => preg_match('#' . $from . '.*?' . $to . '#s', $html, $m) ? $m[0] : '';
/** The website's header without what differs from page to page: the active entry and the language links. */
$header = static fn(string $html): string => (string) preg_replace(
    ['#<(nav|ul) class="[^"]*--lang".*?</\1>#s', '# fe-(topbar|nav-overlay)__link--active#'],
    '',
    $cut($html, '<header class="fe-topbar">', '<main>')
);
$footer    = static fn(string $html): string => $cut($html, '<footer class="fe-footer"', '</footer>');
$alternate = static fn(string $html): array => array_combine(
    $all('#<link rel="alternate" hreflang="([^"]+)"#', $html),
    $all('#<link rel="alternate" hreflang="[^"]+" href="([^"]+)"#', $html)
);
$switch = static fn(string $html): array => $all('#<a href="([^"]+)"\s+class="fe-topbar__link fe-topbar__link--lang#', $html);
$origin = 'https://kunde.example.ch';

// ── A ───────────────────────────────────────────────────────────────────────
echo "A. The page wears the website's layout\n";
$port    = $makeSite('stock');
$b       = new RealFlowBrowser($port);
$website = $b->go('/about');
$worn    = $b->go('/probe/main/worn/show');
$html    = $worn[2];
check('A1 the website answers, the page answers', $website[0] === 200 && $worn[0] === 200, [$website[0], $worn[0], substr($html, 0, 300)]);
check('A2 the website\'s skeleton', str_contains($html, '<html lang="de" class="fe">') && !str_contains($html, 'probe-page'));
check('A3 the website\'s header, the same bytes as on its own page', $header($html) !== '' && $header($html) === $header($website[2]));
check('A4 … and its footer', $footer($html) !== '' && $footer($html) === $footer($website[2]));
check('A5 the website\'s stylesheets in its order, the own controller config\'s after them',
    count($css($website[2])) === 8 && $css($html) === [...$css($website[2]), '/assets/probe/css/probe.css'], $css($html));
check('A6 … the scripts likewise', $js($website[2]) !== [] && $js($html) === [...$js($website[2]), '/assets/probe/js/probe.min.js'], $js($html));
check('A7 the website\'s identity in the head', str_contains($html, '<title>Beispiel AG</title>') && str_contains($html, 'name="author" content="Beispiel Autor"')
    && str_contains($html, 'og:locale" content="de_CH"'));
check('A8 the website\'s languages: the switch', $switch($html) === ['/probe/main/worn/show', '/fr/probe/main/worn/show', '/en/probe/main/worn/show'], $switch($html));
check('A9 … and hreflang', $alternate($html) === [
    'de' => "{$origin}/probe/main/worn/show", 'fr' => "{$origin}/fr/probe/main/worn/show", 'en' => "{$origin}/en/probe/main/worn/show", 'x-default' => "{$origin}/probe/main/worn/show",
], $alternate($html));
$main = trim((string) preg_replace('#</?main>#', '', $cut($html, '<main>', '</main>')));
check('A10 `main` is the own module\'s, with its own partial (no namespace given) and the website\'s identity',
    $main === '<section class="probe" data-site="Beispiel AG" data-language="de"><b>badge of probe</b></section>', $main);
$fr = $b->go('/fr/probe/main/worn/show')[2];
check('A11 /fr/: French page, locale, canonical, active language',
    str_contains($fr, '<html lang="fr" class="fe">') && str_contains($fr, 'og:locale" content="fr_CH"') && str_contains($fr, 'data-language="fr"')
    && str_contains($fr, 'rel="canonical" href="' . $origin . '/fr/probe/main/worn/show"')
    && preg_match('#href="/fr/probe/main/worn/show"\s+class="[^"]*--lang fe-topbar__link--active"#', $fr) === 1);
$alias = $b->go('/fr/anmeldung');
check('A12 behind the project\'s alias: the same layout, the alias in hreflang and the switch',
    $alias[0] === 200 && str_contains($alias[2], '<html lang="fr" class="fe">') && $header($alias[2]) === $header($fr)
    && ($alternate($alias[2])['en'] ?? '') === "{$origin}/en/anmeldung" && ($switch($alias[2])[0] ?? '') === '/anmeldung', [$alias[0], $alternate($alias[2])]);
$fetch = $b->fetchGet('/probe/main/worn/show');
check('A13 fetch mode: `main` alone, nothing of the website', $fetch[0] === 200 && trim($fetch[2]) === $main, substr($fetch[2], 0, 300));

// ── B ───────────────────────────────────────────────────────────────────────
echo "B. Override-first\n";
$project = $makeSite('project', [
    'frontend/src/Ui/Config/layoutConfig.inc.php' => <<<'PHP'
<?php
return [   // a project's website: entries without a namespace, its own stylesheet, a partial pinned to `main`
    'styleSheets'   => [['name' => 'project']],
    'levelElements' => ['body' => ['header' => 'partials/header', 'main' => 'partials/pinned', 'banner' => 'partials/badge']],
    'javascripts'   => [['name' => 'public-form']],
];
PHP,
    'frontend/res/view/templates/html-default-skeleton.tpl.php' => '<html class="project"><head><?= $css ?></head><body><?= $this->partial(\'partials/badge\') ?><?= $header ?><?= $banner ?><main><?= $main ?></main><?= $jsFooter ?></body></html>',
    'frontend/res/view/templates/partials/header.tpl.php'       => '<header class="project-header"><?= $this->partial(\'partials/badge\') ?></header>',
    'frontend/res/view/templates/partials/badge.tpl.php'        => '<b>badge of the website</b>',
    'frontend/res/view/templates/partials/pinned.tpl.php'       => '<p>pinned by the website</p>',
    'probe/src/Ui/Config/Main/skeletonControllerConfig.inc.php' => "<?php\nreturn [];\n",
]);
$write($base . '/project/public/assets/frontend/css/project.css', "body { color: blue; }\n");
$b2   = new RealFlowBrowser($project);
$html = $b2->go('/probe/main/worn/show')[2];
check('B1 the project\'s skeleton and header; the partial they name without a namespace is the website\'s',
    str_contains($html, '<html class="project">') && str_contains($html, '<body><b>badge of the website</b><header class="project-header"><b>badge of the website</b></header><b>badge of the website</b><main>'), $html);
check('B2 the project\'s layoutConfig: entries without a namespace are the website\'s assets',
    $css($html) === ['/assets/frontend/css/project.css', '/assets/probe/css/probe.css'] && $js($html) === ['/assets/frontend/js/public-form.min.js', '/assets/probe/js/probe.min.js'], [$css($html), $js($html)]);
check('B3 the website\'s `main` pin is not worn: `main` is the own action\'s', str_contains($html, '<main><section class="probe"') && !str_contains($html, 'pinned by the website')
    && substr_count($html, 'badge of probe') === 1, $html);
check('B4 … in fetch mode neither', trim($b2->fetchGet('/probe/main/worn/show')[2]) === $main);
$html = $b2->go('/probe/main/skeleton/show')[2];
check('B5 a project\'s controller config without the key: the own module\'s layout again', str_contains($html, 'class="probe-page"') && str_contains($html, 'data-switch="0"')
    && !str_contains($html, 'project-header') && $css($html) === ['/assets/probe/css/probe.css'], $html);

// ── C ───────────────────────────────────────────────────────────────────────
echo "C. The own controller config on top\n";
$own = $b->go('/probe/main/skeleton/show')[2];
check('C1 its skeleton without a namespace is the own module\'s, the website\'s sections stand in it',
    str_contains($own, 'class="probe-page"') && str_contains($own, '<header class="fe-topbar">'), substr($own, 0, 300));
check('C2 … its own section, without a namespace, is the own module\'s, beside them', str_contains($own, '<aside class="probe-aside">') && !str_contains($own, 'probe-header'));
check('C3 … the website\'s assets stay', $css($own) === $css($website[2]), $css($own));

// ── D ───────────────────────────────────────────────────────────────────────
echo "D. The layout module is not installed\n";
$clean = static fn(array $r): bool => $r[0] === 404 && str_contains($r[2], 'Diese Seite gibt es nicht</h1>') && !str_contains($r[2], 'Layout module') && !str_contains($r[2], 'class="probe');
$r     = $b->go('/probe/main/orphan/show');
check('D1 page mode: 404, no half page', $clean($r), [$r[0], substr($r[2], 0, 300)]);
$r = $b->fetchGet('/probe/main/orphan/show');
check('D2 fetch mode: 404 as JSON', $r[0] === 404 && (json_decode($r[2], true)['code'] ?? null) === 404, [$r[0], substr($r[2], 0, 300)]);
$b3 = new RealFlowBrowser($makeSite('no-website', [], false));
$r  = $b3->go('/probe/main/worn/show');
check('D3 an installation without the website, `defaultModule` still `frontend`: 404, not 500', $clean($r), [$r[0], substr($r[2], 0, 300)]);
$r = $b3->go('/probe/main/plain/show');
check('D4 … a page without the key is served', $r[0] === 200 && str_contains($r[2], 'class="probe-page"'), [$r[0], substr($r[2], 0, 300)]);

// ── E ───────────────────────────────────────────────────────────────────────
echo "E. Without the key\n";
$stable = static fn(string $html): string => (string) preg_replace(['/_at-\d+/', '#(data-z77-i18n>)[^<]*#', '/\R+/'], ['', '$1…', "\n"], trim($html));
$expect = static fn(string $language, string $prefix): string => <<<HTML
<!DOCTYPE html>
<html lang="{$language}" class="probe-page">
<head>
<title>Probe</title>
<link rel="canonical" href="https://kunde.example.ch{$prefix}/probe/main/plain/show">
<link rel="stylesheet" href="/assets/probe/css/probe.css">
<script type="application/json" data-z77-i18n>…</script>
</head>
<body>
<header class="probe-header" data-switch="0"><b>badge of probe</b></header><main><section class="probe" data-site="" data-language="{$language}"><b>badge of probe</b></section></main>
<script src="/assets/probe/js/probe.min.js" defer></script>
</body>
</html>
HTML;
foreach (['de' => '', 'fr' => '/fr'] as $language => $prefix) {
    $html = $stable($b->go($prefix . '/probe/main/plain/show')[2]);
    check("E1 {$language}: the module's own layout, no identity, no languages, as recorded", $html === $stable($expect($language, $prefix)), $html);
}

// ── F ───────────────────────────────────────────────────────────────────────
echo "F. The metadata list\n";
$metaPort  = $makeSite('metadata', ['probe/src/Ui/Config/Main/skeletonControllerConfig.inc.php' => "<?php\nreturn [];\n"]);
$store = $base . '/metadata/data/framework/routing/navigation.json';
$rows  = json_decode((string) file_get_contents($store), true);
foreach (['plain' => 901, 'skeleton' => 902, 'orphan' => 903, 'order-form' => 904] as $name => $id) {
    $rows[] = ['id' => $id, 'name' => 'Probe ' . $name, 'controller' => $name] + $rows[array_key_last($rows)];
}
$write($store, (string) json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
$b4 = new RealFlowBrowser($metaPort);
$b4->go('/backend/system/login/login', ['csrf_token' => $b4->pageToken('/login'), 'username' => 'max', 'password' => 'Passwort-Sehr-Lang-1']);
/** @return array<string, list<int>> section title => navigation ids, as the list shows them */
$listed = static function (string $query = '') use ($b4, $all): array {
    $out = [];
    foreach (array_slice(explode('<section class="be-list__section">', $b4->go('/backend/content/meta-data/list' . $query)[2]), 1) as $section) {
        $out[$all('#be-list__section-title">([^<]*)<#', $section)[0] ?? '?'] = array_map('intval', $all('#data-entity="navigation:(\d+)"#', $section));
    }
    return $out;
};
/** The rule without the key: an entry belongs to its own module. */
$ofModule = static function (string $module) use ($rows): array {
    $own = array_values(array_filter($rows, static fn(array $r): bool => $r['ref'] === null && $r['module'] === $module));
    usort($own, static fn(array $a, array $z): int => strcasecmp($a['name'], $z['name']));
    return array_column($own, 'id');
};
$list = $listed();
[$web, $member] = [$list['Frontend'] ?? [], array_values(array_diff_key($list, ['Frontend' => 1]))[0] ?? []];
check('F1 a page in the website\'s layout is listed under the website, one in the member area\'s under that (controller `order-form`)',
    in_array(900, $web, true) && in_array(904, $member, true) && !in_array(900, $member, true) && !in_array(904, $web, true), $list);
check('F2 not listed: without the key, the key dropped by the project, the named module not installed',
    count($list) === 2 && array_intersect([901, 902, 903], [...$web, ...$member]) === [], $list);
check('F3 every other entry as by its own module, in the same order',
    $ofModule('frontend') !== [] && array_values(array_diff($web, [900])) === $ofModule('frontend') && array_values(array_diff($member, [904])) === $ofModule('member'), $list);
$one = $listed('?env=frontend');
check('F4 the filter on the website keeps it', array_keys($one) === ['Frontend'] && $one['Frontend'] === $web, $one);

$token = $b4->pageToken('/backend/content/meta-data/list');
foreach (['de' => 'Anmeldung zum Rundbrief', 'fr' => 'Inscription à la lettre'] as $language => $title) {
    $b4->go('/backend/content/meta-data/list?language=' . $language);
    $r = $b4->fetchPost('/backend/content/meta-data/add?navigation_id=900', ['navigation_id' => '900', 'title' => $title, 'description' => "Text {$language}",
        'theme_color' => '#123456', 'application_ld' => '{"@type": "WebPage", "name": "ld-' . $language . '"}'], $token);
    check("F5 {$language}: «Metadaten anlegen» saves", $r[0] === 200 && (json_decode($r[2], true)['status'] ?? '') === 'success', [$r[0], substr($r[2], 0, 300)]);
    $row = $cut($b4->go('/backend/content/meta-data/list')[2], 'data-entity="navigation:900"', 'data-field="status">[^<]*<');
    check("F6 {$language}: … and the list says so", str_contains($row, '✓ vorhanden · ' . $title), $row);
}
$visitor = new RealFlowBrowser($metaPort);
foreach (['/anmeldung' => ['de', 'Anmeldung zum Rundbrief'], '/fr/anmeldung' => ['fr', 'Inscription à la lettre'], '/probe/main/alias/show' => ['de', 'Anmeldung zum Rundbrief']] as $path => [$language, $title]) {
    $html = $visitor->go($path)[2];
    $want = ["<title>{$title}</title>", "name=\"description\" content=\"Text {$language}\"", "og:title\" content=\"{$title}\"", "og:description\" content=\"Text {$language}\"",
        "twitter:title\" content=\"{$title}\"", 'theme-color" content="#123456"', "\"name\": \"ld-{$language}\""];
    $miss = array_values(array_filter($want, static fn(string $tag): bool => !str_contains($html, $tag)));
    check("F7 {$path} prints title, description, link preview, theme colour and JSON-LD", $miss === [], $miss);
}
$html = $visitor->go('/en/anmeldung')[2];
check('F8 a language without an entry: the site name, no other language\'s text', str_contains($html, '<title>Beispiel AG</title>') && !str_contains($html, 'Rundbrief') && !str_contains($html, 'Inscription'));

// ── R ───────────────────────────────────────────────────────────────────────
$reference = (string) getenv('Z77_LAYOUT_REFERENCE');
echo "R. The framework's pages against an earlier revision" . ($reference === '' ? " — not run (set Z77_LAYOUT_REFERENCE=<git revision>)\n" : ": {$reference}\n");
if ($reference !== '') {
    $old = new RealFlowBrowser($makeSite('reference', [], true, $reference));
    $new = new RealFlowBrowser($port);
    $src = (string) @file_get_contents($base . '/reference/reference/LayoutManager.php');
    check('R0 the reference files are in place and do not know the key', str_contains($src, 'class LayoutManager') && !str_contains($src, 'layoutModule')
        && str_contains($old->go('/probe/main/worn/show')[2], 'class="probe-page"'));
    // Different per request or site: asset versions, tokens, the site's folder. Everything else must be equal.
    $same    = static fn(array $r): array => [$r[0], (string) preg_replace(['/_at-\d+/', '/\b[0-9a-f]{32,}\b/', '#(/z77-layout-module-[^/"]+)/(stock|reference)#'], ['', 'HEX', '$1/SITE'], $r[2])];
    $compare = static function (string $label, string $path, bool $fetch = false) use ($new, $old, $same): void {
        [$a, $z] = [$same($fetch ? $new->fetchGet($path) : $new->go($path)), $same($fetch ? $old->fetchGet($path) : $old->go($path))];
        $at = strspn($a[1] ^ $z[1], "\0");
        check("R {$label} {$path}" . ($fetch ? ' (fetch)' : '') . " — {$z[0]}, " . strlen($z[1]) . ' bytes', $a === $z && $z[1] !== '',
            $a[0] . '/' . $z[0] . ' … ' . substr($a[1], max(0, $at - 60), 160) . ' | ' . substr($z[1], max(0, $at - 60), 160));
    };
    foreach (['/home', '/en/home', '/fr/a-propos', '/services', '/contact', '/legal'] as $path) {
        $compare('website', $path);
    }
    $compare('member area', '/member/main/login');
    $compare('member area', '/fr/member/main/register');
    $compare('fixture module', '/probe/main/plain/show');
    $compare('fixture module', '/fr/probe/main/plain/show');
    $compare('fixture module', '/probe/main/plain/show', true);
    $compare('backend guest', '/login');
    $compare('missing page', '/probe/main/plain/nope');
    foreach ([$new, $old] as $browser) {
        $browser->go('/backend/system/login/login', ['csrf_token' => $browser->pageToken('/login'), 'username' => 'max', 'password' => 'Passwort-Sehr-Lang-1']);
        $signedIn = $browser->go('/backend/content/navigation/list');
        check('R signed in as superUser', $signedIn[0] === 200 && str_contains($signedIn[2], 'be-shell'), [$signedIn[0], substr($signedIn[2], 0, 200)]);
    }
    $compare('backend shell', '/backend/content/navigation/list');
    $compare('backend list', '/backend/content/navigation/list', true);
    $compare('backend window', '/backend/content/navigation/add', true);
    $compare('website with the admin overlay', '/about');
}

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);
