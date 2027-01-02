<?php

/**
 * The preview picture of a page (`og:image`, `twitter:image`) — metadata.md META-PREVIEW-IMAGE-001,
 * meta-preview-image-bauplan §3.1, §3.5, §3.6 — on a temp installation with the real website in PHP's
 * built-in server (file persistence, no database). What is load-bearing:
 *
 *   (A) the record: two fields, an old one reads as «none»; the save judges a CHANGED id only;
 *   (B) the start page: read from the module config, no name in the code;
 *   (C) the order page → metadata → start page's metadata → config, each step alone and over the next; the
 *       picture may come from the default language, the text never; an id the store does not hand out is
 *       passed over; the address is absolute behind the configured origin and escaped;
 *   (D) the answer is cached, «none» too, and a write of the metadata ends it; the store is not asked by a
 *       page that prints no link preview;
 *   (E) without a store: the tags of `site.image` byte for byte, no lookup, no field in the window, and a
 *       save stores no id;
 *   (F) with module-dms, through the real metadata window, picker and website: a picture is uploaded, saved
 *       and printed with an address that answers; a picture of another folder, a protected one, one in another
 *       type or without its size is refused by the save and passed over by the page; a dead id does not block
 *       the save of another field; no GET makes the folder.
 *
 * The store of A to D is a double with a fixed answer per id.
 *
 * Run: php tests/run.php meta-preview-image
 */

$root = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($root . '/vendor/autoload.php')) {
    fwrite(STDERR, "meta-preview-image: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
if (!extension_loaded('gd')) {
    fwrite(STDERR, "meta-preview-image: GD is needed (section F computes a picture).\n");
    exit(2);
}
require $root . '/vendor/autoload.php';
require_once $root . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
require_once __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/real-flow-server.php';
require_once __DIR__ . '/support/TestPng.php';

use Z77\Core\DI;
use Z77\Core\Libraries\Seo\PagePreview;
use Z77\Core\Libraries\Seo\PreviewImages;
use Z77\Core\Libraries\Seo\SiteIdentity;
use Z77\Persistence\Cleaning\BodyCleaner;
use Z77\Shared\Entities\MetaData;
use Z77\Shared\Validators\MetaDataValidator;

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

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-meta-preview-image-' . getmypid() . '-' . bin2hex(random_bytes(3));
mkdir($base, 0777, true);
// Registered from inside a shutdown function, so it runs after the servers were stopped.
register_shutdown_function(static function () use ($base): void {
    register_shutdown_function(static function () use ($base): void {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($base);
    });
});
$write = static function (string $file, string $content): void {
    if (!is_dir(dirname($file))) {
        mkdir(dirname($file), 0777, true);
    }
    file_put_contents($file, $content);
};

// ── the installation ────────────────────────────────────────────────────────
/** Pictures 1, 2, 3; everything else is «not handed out». Each question is a line in `store.log`. */
$double = <<<'PHP'
final class PreviewDouble implements \Z77\Core\Libraries\Seo\PreviewImages
{
    public function image(int $documentId, string $language): ?array
    {
        file_put_contents(ABS_BASE_PATH . '/store.log', "{$documentId} {$language}\n", FILE_APPEND);

        return in_array($documentId, [1, 2, 3], true)
            ? ['url' => "/media/seo/bild-{$documentId}.jpg?v=a&b", 'width' => 1200, 'height' => 630, 'alt' => $language === 'de' ? "Dokument {$documentId}" : '']
            : null;
    }

    public function refusal(int $documentId): ?string
    {
        return $documentId === 9 ? 'Nr. 9 passt nicht.' : null;
    }
}
PHP;
eval($double);

/** A module of the project without navigation entries, whose pages wear the website's layout. */
$probe = [
    'src/App/Config/probeConfig.inc.php' => "<?php\nreturn ['defaultGroup' => 'main', 'groupDefaults' => ['main' => 'detail'], 'defaultAction' => 'plain',
        'controllers' => ['main' => ['*' => ['controllerRole' => \\Z77\\Core\\Config\\AuthRole::GUEST]]], 'cache' => ['enabled' => false]];\n",
    'src/Ui/Config/Main/detailControllerConfig.inc.php' => "<?php\nreturn ['layoutModule' => 'frontend'];\n",
    'src/Ui/Controllers/Main/DetailController.php' => <<<'PHP'
<?php
namespace Z77\Module\Probe\Ui\Controllers\Main;

final class DetailController extends \Z77\Core\Controller\AbstractBaseController
{
    protected function plainAction(): \Z77\Core\Http\Response\HtmlResponse
    {
        return $this->html();
    }

    protected function ownAction(): \Z77\Core\Http\Response\HtmlResponse
    {
        return $this->html(['previewImage' => ['url' => '/media/haus.jpg', 'width' => 1000, 'height' => 500, 'alt' => 'Haus "am" See']]);
    }

    protected function bareAction(): \Z77\Core\Http\Response\HtmlResponse
    {
        return $this->html(['previewImage' => ['url' => 'https://bilder.example.ch/x.jpg']]);
    }

    protected function emptyAction(): \Z77\Core\Http\Response\HtmlResponse
    {
        return $this->html(['previewImage' => ['url' => '', 'alt' => 'nichts'], 'pagePreview' => 'not the controller\'s']);
    }
}
PHP,
];
foreach (['plain', 'own', 'bare', 'empty'] as $action) {
    $probe["res/view/templates/Main/DetailController/{$action}Action.tpl.php"] = "<p>detail</p>\n";
}
$image = ['path' => '/assets/frontend/images/og.jpg', 'width' => 800, 'height' => 400, 'alt' => ['de' => 'Aus der Konfiguration', 'fr' => 'De la configuration']];
/** @param array<string, mixed> $config on top of the website's config */
$makeSite = static function (string $name, array $config) use ($base, $root, $write, $double, $probe): string {
    $site = $base . '/' . $name;
    realFlowSite($site, $root, [['id' => 7, 'username' => 'adina', 'name' => 'Adina Muster', 'email' => 'adina.muster@example.ch', 'password_hash' => password_hash('Passwort-Sehr-Lang-1', PASSWORD_BCRYPT, ['cost' => 4]), 'roles' => ['admin'], 'sort_key' => 1]]);
    $write($site . '/config/i18n.inc.php', "<?php\nreturn ['defaultLanguage' => 'de', 'languages' => ['de', 'fr']];\n");
    foreach (glob($root . '/packages/kernel/core/data/content/*.default.json') as $seed) {
        $write($site . '/data/content/' . str_replace('.default.json', '.json', basename($seed)), (string) file_get_contents($seed));
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/packages/module-frontend/res/assets', FilesystemIterator::SKIP_DOTS)) as $file) {
        $write($site . '/public/assets/frontend' . str_replace('\\', '/', substr($file->getPathname(), strlen($root . '/packages/module-frontend/res/assets'))), (string) file_get_contents($file->getPathname()));
    }
    foreach ($probe as $rel => $content) {
        $write($site . '/probe/' . $rel, $content);
    }
    $write($site . '/override/frontend/src/App/Config/frontendConfig.inc.php', '<?php return array_merge(require ' . var_export($root . '/packages/module-frontend/src/App/Config/frontendConfig.inc.php', true)
        . ', ' . var_export($config + ['languages' => ['de', 'fr'], 'cache' => ['enabled' => false]], true) . ");\n");
    $finder = str_replace("\r\n", "\n", (string) file_get_contents($site . '/config/fileFinder.inc.php'));
    $write($site . '/config/fileFinder.inc.php', str_replace(
        "        'Z77\\\\Module\\\\Frontend\\\\' => \$entry('module-frontend'),\n",
        "        'Z77\\\\Module\\\\Frontend\\\\' => ['sourcePaths' => [" . var_export($site . '/override/frontend', true) . ", \$packages . 'module-frontend'], 'assetPaths' => [" . var_export($site . '/public/assets/frontend', true) . "]],\n"
        . "        'Z77\\\\Module\\\\Probe\\\\' => ['sourcePaths' => [" . var_export($site . '/probe', true) . "], 'assetPaths' => [" . var_export($site . '/public/assets/probe', true) . "]],\n",
        $finder
    ));
    $modules = require $site . '/config/moduleManager.inc.php';
    $modules['modules']['probe'] = [];
    $write($site . '/config/moduleManager.inc.php', "<?php\nreturn " . var_export($modules, true) . ";\n");
    $write($site . '/vendor/autoload.php', str_replace('return require ', '$loader = require ', (string) file_get_contents($site . '/vendor/autoload.php'))
        . '$loader->addPsr4(' . var_export('Z77\\Module\\Probe\\', true) . ', ' . var_export($site . '/probe/src', true) . ");\n" . $double . "\nreturn \$loader;\n");

    return $site;
};
$site = $makeSite('store', ['seoPreviewImages' => 'PreviewDouble', 'site' => ['name' => 'Beispiel AG', 'image' => $image]]);
define('ABS_BASE_PATH', $site);
define('CANONICAL_BASE_URL', 'https://kunde.example.ch');

/** The records of metadata.json: navigation id, language, picture, text. Start page = 3, «about» = 4. */
$records = static function (string $site, array ...$rows) use ($write): void {
    $write($site . '/data/framework/seo/metadata.json', (string) json_encode(array_map(
        static fn (array $r, int $i): array => ['id' => $i + 1, 'navigation_id' => $r[0], 'language' => $r[1], 'title' => 'T', 'description' => '', 'theme_color' => '', 'application_ld' => []]
            + (isset($r[2]) ? ['image_id' => $r[2], 'image_alt' => $r[3] ?? ''] : []),
        $rows,
        array_keys($rows)
    )));
};
$asked = static function (string $site): array {
    $log = (string) @file_get_contents($site . '/store.log');
    @unlink($site . '/store.log');

    return $log === '' ? [] : explode("\n", trim($log));
};
/** The services on the installation; the request double answers the language and the origin. */
$boot = static function (string $language = 'de'): void {
    DI::getInstance(true)
        ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
        ->set('FileFinder', fn ($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
        ->set('ConfigManager', fn ($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
        ->set('ModuleManager', fn ($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
        ->set('I18n', fn ($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
        ->set('Request', fn () => new class ($language) {
            public function __construct(private string $language) {}
            public function getLanguage(): string { return $this->language; }
            public function getBaseUrl(): string { return CANONICAL_BASE_URL; }
        }, true)
        ->set('DataSourceResolver', fn () => new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File']), true)
        ->set('UnifiedEntityManager', fn ($c) => new \Z77\Persistence\Resolver\UnifiedEntityManager($c->get('DataSourceResolver')), true)
        ->set('NavigationService', fn ($c) => new \Z77\Core\Services\NavigationService(
            $c->get('UnifiedEntityManager')->getRepository(\Z77\Shared\Entities\Navigation::class),
            $c->get('UnifiedEntityManager')->getRepository(MetaData::class),
            $c->get('ModuleManager'),
            (new ReflectionClass(\Z77\Core\Services\NavigationUrlResolver::class))->newInstanceWithoutConstructor(),
            $c->get('CacheManager')
        ), true);
    DI::getCacheManager()->setCacheDir(ABS_BASE_PATH . '/var/cache');
};

// ═══════════════════════════════════════════════════════════════════════════════════
echo "A. The record\n";
$old = new MetaData(['navigation_id' => 4, 'language' => 'de', 'title' => 'Alt']);
check('A1 a record written before: no picture, no text', $old->getImageId() === null && $old->getImageAlt() === '' && $old->getTitle() === 'Alt');
$meta = new MetaData();
$meta->mapFromArray(BodyCleaner::cleanFor(MetaData::class, ['image_id' => '12', 'image_alt' => " Ein <b>Haus</b>\0 "]));
check('A2 the form\'s strings are cleaned: a number, a text', $meta->getImageId() === 12 && trim($meta->getImageAlt()) !== '' && !str_contains($meta->getImageAlt(), "\0"), [$meta->getImageId(), $meta->getImageAlt()]);
foreach (['' => null, '0' => null, '-4' => null] as $sent => $want) {
    $meta->mapFromArray(BodyCleaner::cleanFor(MetaData::class, ['image_id' => (string) $sent]));
    check("A3 «{$sent}» is no picture", $meta->getImageId() === $want, $meta->getImageId());
}
$judge = static function (?int $id, ?PreviewImages $store, ?int $stored, string $alt = '') {
    $m = new MetaData(['navigation_id' => 4, 'language' => 'de', 'title' => 'T', 'image_id' => $id, 'image_alt' => $alt]);
    $v = new MetaDataValidator($m, images: $store, storedImageId: $stored);

    return $v->isValid() ? '' : ($v->hasFieldError('image_id') ? $v->getFieldError('image_id') : ($v->hasFieldError('image_alt') ? 'alt' : 'other'));
};
$store = new PreviewDouble();
check('A4 a changed id is judged by the store, its sentence is the field\'s error', str_contains($judge(9, $store, null), 'Nr. 9 passt nicht.') && str_contains($judge(9, $store, 8), 'Nr. 9 passt nicht.'), $judge(9, $store, null));
check('A4 the stored one is not judged again; none and a good one pass', $judge(9, $store, 9) === '' && $judge(null, $store, 9) === '' && $judge(1, $store, null) === '');
check('A4 the description: at most 200 characters', $judge(null, $store, null, str_repeat('ä', 200)) === '' && $judge(null, $store, null, str_repeat('ä', 201)) === 'alt');

// ═══════════════════════════════════════════════════════════════════════════════════
echo "B. The start page\n";
$boot();
$navigation = static fn () => DI::getInstance()->get('NavigationService');
check('B1 the website\'s: the page its bare address routes to', $navigation()->findStartPage('frontend')?->getId() === 3, $navigation()->findStartPage('frontend')?->getId());
check('B2 a module whose start page has no entry, one that is not there: none', $navigation()->findStartPage('probe') === null && $navigation()->findStartPage('nirgends') === null);
$configFile = $site . '/override/frontend/src/App/Config/frontendConfig.inc.php';
$stock      = (string) file_get_contents($configFile);
$withStart  = static fn (string $action): string => "<?php\n\$c = (static fn () => " . substr($stock, strlen('<?php return '), -2) . ")();\n\$c['controllers']['main']['IndexController']['defaultAction'] = " . var_export($action, true) . ";\n\$c['defaultAction'] = " . var_export($action, true) . ";\nreturn \$c;\n";
$write($configFile, $withStart('about'));
$boot();
check('B3 another default action in the config: another start page', $navigation()->findStartPage('frontend')?->getId() === 4, $navigation()->findStartPage('frontend')?->getId());
$write($configFile, $withStart('nirgends'));
$boot();
check('B4 … one without an entry: none', $navigation()->findStartPage('frontend') === null);
$write($configFile, $stock);
$boot();

// ═══════════════════════════════════════════════════════════════════════════════════
echo "C. The order, on the website\n";
$noApcu = ['apc.enabled' => '0', 'opcache.enable' => '0']; // the harness writes the data files behind the server's back
$port = realFlowServer($site, $base . '/sessions', $base . '/server.log', $noApcu);
$web  = new RealFlowBrowser($port);
/** The preview tags of a page, in order: name => content. */
$tags = static function (string $path) use (&$web): array {
    [$status, , $html] = $web->go($path, null, ['Host: boese.example.org']);
    preg_match_all('#<meta (?:property|name)="((?:og|twitter):(?:image|card)[^"]*)" content="([^"]*)">#', $html, $m);

    return $status === 200 ? array_combine($m[1], $m[2]) : ["status {$status}" => substr($html, 0, 300)];
};
$origin  = 'https://kunde.example.ch';
$picture = static fn (int $id, string $alt): array => ['og:image' => "{$origin}/media/seo/bild-{$id}.jpg?v=a&amp;b", 'og:image:width' => '1200', 'og:image:height' => '630']
    + ($alt !== '' ? ['og:image:alt' => $alt] : []) + ['twitter:card' => 'summary_large_image', 'twitter:image' => "{$origin}/media/seo/bild-{$id}.jpg?v=a&amp;b"];
$config  = static fn (string $alt): array => ['og:image' => "{$origin}/assets/frontend/images/og.jpg", 'og:image:width' => '800', 'og:image:height' => '400', 'og:image:alt' => $alt,
    'twitter:card' => 'summary_large_image', 'twitter:image' => "{$origin}/assets/frontend/images/og.jpg"];
$shows = static function (string $label, string $path, array $want) use ($tags): void {
    $got = $tags($path);
    check("{$label} ({$path})", $got === $want, $got);
};
$about = '/frontend/main/index/about';
$home  = '/frontend/main/index/home';

$records($site, [3, 'de'], [4, 'de']);
$shows('C1 nobody has a picture: the config\'s', $about, $config('Aus der Konfiguration'));
$shows('C2 … per language', '/fr' . $about, $config('De la configuration'));
$records($site, [3, 'de', 1, 'Start']);
$shows('C3 the start page has one: its own preview', $home, $picture(1, 'Start'));
$shows('C4 … and that of a page without metadata', $about, $picture(1, 'Start'));
$shows('C5 … and that of a detail page without an entry, in the website\'s layout', '/probe/main/detail/plain', $picture(1, 'Start'));
$records($site, [3, 'de', 1, 'Start'], [4, 'de', 2, 'Über "uns"']);
$shows('C6 the page\'s metadata before the start page\'s; the text is escaped', $about, $picture(2, 'Über &quot;uns&quot;'));
$shows('C7 … the start page keeps its own', $home, $picture(1, 'Start'));
$shows('C8 the page\'s own picture before everything, its address absolute, its text escaped', '/probe/main/detail/own', ['og:image' => "{$origin}/media/haus.jpg", 'og:image:width' => '1000', 'og:image:height' => '500',
    'og:image:alt' => 'Haus &quot;am&quot; See', 'twitter:card' => 'summary_large_image', 'twitter:image' => "{$origin}/media/haus.jpg"]);
$shows('C9 … an absolute one stays, unknown size and text are left out', '/probe/main/detail/bare', ['og:image' => 'https://bilder.example.ch/x.jpg', 'twitter:card' => 'summary_large_image', 'twitter:image' => 'https://bilder.example.ch/x.jpg']);
$shows('C10 … an empty address is none; `pagePreview` is not the controller\'s', '/probe/main/detail/empty', $picture(1, 'Start'));

$shows('C11 another language: the picture of the default one, not its text', '/fr' . $about, $picture(2, ''));
$records($site, [3, 'de', 1, 'Start'], [4, 'de', 2, 'Uns'], [4, 'fr', 3, 'Nous']);
$shows('C12 … its own record first', '/fr' . $about, $picture(3, 'Nous'));
$records($site, [3, 'de', 1, 'Start'], [4, 'de', 2, 'Uns'], [4, 'fr', null], [3, 'fr', 3, 'Accueil']);
$shows('C13 … the page in the default language before the start page in this one', '/fr' . $about, $picture(2, ''));
$records($site, [4, 'de', 2, '']);
$shows('C14 no text in the record: the document\'s, in the page\'s language', $about, $picture(2, 'Dokument 2'));
$shows('C15 … which has none there: no tag', '/fr' . $about, $picture(2, ''));
$records($site, [3, 'de', 1, 'Start'], [4, 'de', 99, 'Weg']);
$shows('C16 a picture that is not handed out any more: the next source, with its text', $about, $picture(1, 'Start'));
$records($site, [3, 'de', 98], [4, 'de', 99, 'Weg']);
$shows('C17 … nowhere one left: the config\'s', $about, $config('Aus der Konfiguration'));
$records($site, [4, 'fr', 2, 'Nous']);
$shows('C18 a picture of another language does not reach the default one', $about, $config('Aus der Konfiguration'));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "D. Asked once\n";
$records($site, [3, 'de', 98], [4, 'de', 99]);
$asked($site);
$boot();
$identity = SiteIdentity::empty();
$of       = static fn (?int $id, string $language = 'de', mixed $own = null): PagePreview => new PagePreview($own, $id === null ? null : DI::getUnifiedEntityManager()->getRepository(\Z77\Shared\Entities\Navigation::class)->find($id), $language, 'frontend', $identity);
$preview = $of(4);
check('D1 building it asks nobody', $asked($site) === []);
check('D2 no picture at all: null, each id asked once', $preview->image() === null && $preview->image() === null && $asked($site) === ['99 de', '98 de']);
check('D3 «none» is remembered for the next page', $of(4)->image() === null && $asked($site) === []);
check('D4 the page\'s own picture asks neither store nor metadata', $of(5, 'de', ['url' => '/x.jpg'])->image()?->url === $origin . '/x.jpg' && $asked($site) === []);
$em   = DI::getUnifiedEntityManager();
$meta = $em->getRepository(MetaData::class)->findByNavigationAndLanguage(4, 'de');
$meta->setImageId(2);
$em->persist($meta);
$em->flush();
check('D5 a save of the metadata ends it', $of(4)->image()?->url === $origin . '/media/seo/bild-2.jpg?v=a&b' && $asked($site) === ['2 de']);
$saved = array_column(json_decode((string) file_get_contents($site . '/data/framework/seo/metadata.json'), true), null, 'navigation_id')[4];
check('D5b … stored as image_id and image_alt', ($saved['image_id'] ?? null) === 2 && ($saved['image_alt'] ?? null) === '', $saved);
check('D6 the start page is asked about once, not twice', $of(3)->image() === null && $asked($site) === ['98 de']);
$web->go('/login');
check('D7 a page that prints no link preview asks nobody', $asked($site) === []);
$write($site . '/probe/src/App/Config/probeConfig.inc.php', "<?php\nreturn ['seoPreviewImages' => 'PreviewDouble'] + " . substr($probe['src/App/Config/probeConfig.inc.php'], strlen("<?php\nreturn ")));
$boot();
$message = '';
try { PagePreview::store(); } catch (LogicException $e) { $message = $e->getMessage(); }
check('D8 two modules with a store: an error that says so', str_contains($message, 'declared twice') && str_contains($message, 'probe'), $message);
$write($site . '/probe/src/App/Config/probeConfig.inc.php', str_replace('return [', "return ['seoPreviewImages' => 'ArrayObject', ", $probe['src/App/Config/probeConfig.inc.php']));
$write($configFile, str_replace("'seoPreviewImages' => 'PreviewDouble'", "'seoPreviewImages' => ''", $stock));
$boot();
$message = '';
try { PagePreview::store(); } catch (LogicException $e) { $message = $e->getMessage(); }
check('D9 a class that is no store: an error that says so', str_contains($message, 'does not implement PreviewImages'), $message);
check('D10 no PHP error in the server log', preg_match('/PHP (Fatal|Warning|Notice|Deprecated)/', (string) file_get_contents($base . '/server.log')) === 0, substr((string) file_get_contents($base . '/server.log'), -600));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "E. Without a store\n";
/** The block of the head partial as it was before this feature, for that `site.image`. */
$before = static fn (string $alt): string => <<<HTML
<meta property="og:image" content="{$origin}/assets/frontend/images/og.jpg">
<meta property="og:image:width" content="800">
<meta property="og:image:height" content="400">
<meta property="og:image:alt" content="{$alt}">

<!-- Twitter Cards -->
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="T">
<meta name="twitter:image" content="{$origin}/assets/frontend/images/og.jpg">
HTML;
$plain = $makeSite('plain', ['site' => ['name' => 'Beispiel AG', 'image' => $image]]);
$records($plain, [3, 'de', 1, 'Start'], [4, 'de', 2, 'Uns'], [4, 'fr', 3, 'Nous']);
$web  = new RealFlowBrowser(realFlowServer($plain, $base . '/sessions-plain', $base . '/server-plain.log', $noApcu));
$lf   = static fn (string $s): string => str_replace("\r\n", "\n", $s);
check('E1 the tags of the config, byte for byte, whatever id a record holds', str_contains($lf($web->go($about)[2]), $lf($before('Aus der Konfiguration'))), $tags($about));
check('E2 … in the other language', str_contains($lf($web->go('/fr' . $about)[2]), $lf($before('De la configuration'))), $tags('/fr' . $about));
check('E3 a page\'s own picture needs no store', ($tags('/probe/main/detail/own')['og:image'] ?? '') === "{$origin}/media/haus.jpg");
$none = $makeSite('none', ['site' => []]);
$records($none, [4, 'de', 2, 'Uns']);
$web  = new RealFlowBrowser(realFlowServer($none, $base . '/sessions-none', $base . '/server-none.log', $noApcu));
check('E4 neither store nor config: no picture tag, the small card', $tags($about) === ['twitter:card' => 'summary'], $tags($about));

/** The metadata window of a page, as the admin's browser uses it. */
$admin = static function (RealFlowBrowser $b): string {
    $b->go('/backend/system/login/login', ['csrf_token' => $b->pageToken('/login'), 'username' => 'adina', 'password' => 'Passwort-Sehr-Lang-1']);

    return $b->pageToken('/backend/content/meta-data/list');
};
$meta   = '/backend/content/meta-data/';
$window = static function (int $record) use (&$web, $meta): string {
    return $web->fetchGet($meta . 'edit?id=' . $record)[2];
};
/** Posts the window of a record with $fields changed; the answer's text. */
$save = static function (int $record, array $fields) use (&$web, &$token, $meta): string {
    preg_match('/name="entity_csrf" value="([^"]+)"/', $web->fetchGet($meta . 'edit?id=' . $record)[2], $m);

    return $web->fetchPost($meta . 'edit?id=' . $record, $fields + ['entity_csrf' => $m[1] ?? '', 'title' => 'T', 'description' => '', 'theme_color' => '', 'application_ld' => ''], $token)[2];
};
$stored = static function (string $site, int $record): array {
    $row = array_column(json_decode((string) file_get_contents($site . '/data/framework/seo/metadata.json'), true), null, 'id')[$record] ?? [];

    return [$row['image_id'] ?? null, $row['image_alt'] ?? ''];
};
$words = static fn (string $html): string => (string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html)));

$records($none, [4, 'de', 2, 'Uns'], [3, 'de']);
$token  = $admin($web);
$html   = $window(1);
check('E5 the window has no picture field, no script for it, and its help none of it', str_contains($html, 'name="title"') && !str_contains($html, 'image_id') && !str_contains($html, 'image_alt') && !str_contains($html, 'media-field') && !str_contains($html, 'Vorschaubild'), substr($words($html), 0, 300));
$answer = $save(1, ['image_id' => '77', 'image_alt' => 'x', 'title' => 'Neu']);
check('E6 a save sends an id anyway: the record keeps what it had, the rest is saved', $stored($none, 1) === [2, 'Uns'] && str_contains((string) file_get_contents($none . '/data/framework/seo/metadata.json'), 'Neu'), $answer);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "F. With module-dms\n";
$drive = $makeSite('dms', ['site' => ['name' => 'Beispiel AG', 'image' => $image]]);
$write($drive . '/config/fileFinder.inc.php', str_replace("'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),", "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),\n        'Z77\\\\Module\\\\Dms\\\\' => \$entry('module-dms'),", (string) file_get_contents($drive . '/config/fileFinder.inc.php')));
$modules = require $drive . '/config/moduleManager.inc.php';
$modules['modules']['dms'] = [];
$write($drive . '/config/moduleManager.inc.php', "<?php\nreturn " . var_export($modules, true) . ";\n");
foreach (glob($root . '/packages/module-dms/res/assets/js/documents/*.js') ?: [] as $asset) {
    $write($drive . '/public/assets/dms/js/documents/' . basename($asset), (string) file_get_contents($asset));
}
$foldersFile = $drive . '/data/documents/folders.json';
$docsFile    = $drive . '/data/documents/documents.json';
$write($foldersFile, (string) json_encode([['id' => 1, 'name' => 'Drive', 'active' => true, 'slug' => 'drive', 'key' => 'drive', 'delivery_mode' => null, 'sort_key' => 1, 'parent_id' => null, 'system' => true]]));
$write($docsFile, '[]');
$write($drive . '/data/documents/access_control.json', '[]');
$rows = static fn (string $file): array => json_decode((string) file_get_contents($file), true) ?: [];
$records($drive, [4, 'de'], [3, 'de']);
$web    = new RealFlowBrowser(realFlowServer($drive, $base . '/sessions-dms', $base . '/server-dms.log', $noApcu));
$token  = $admin($web);

$html = $window(1);
check('F1 the window: picture field, its description, between description and colour', preg_match('/name="description".*name="image_id" value="".*name="image_alt".*name="theme_color"/s', $html) === 1, substr($html, 0, 800));
check('F1 … «Auswählen …» names the place and no folder; the script comes along', preg_match('/data-window-open="([^"]+)"/', $html, $m) === 1 && str_contains($m[1], 'pick-area?') && str_contains($m[1], 'place=seo-preview') && !preg_match('/[?&;](slot|root|folder|area)=/', $m[1])
    && str_contains($html, 'documents/media-field') && str_contains($html, 'dms-media-field'), $m[1] ?? '');
check('F1 … the help has a section for each', str_contains($html, 'data-help-field="image_id"') && str_contains($html, 'data-help-field="image_alt"'));
$add = $web->fetchGet($meta . 'add?navigation_id=5')[2];
check('F2 neither window made the folder', str_contains($add, 'name="image_id"') && count($rows($foldersFile)) === 1);
check('F3 a page without any picture asks and makes nothing', $tags($about) === $config('Aus der Konfiguration') && count($rows($foldersFile)) === 1, $tags($about));
$answer = $save(1, ['image_id' => '900']);
check('F4 an id while there is no folder: refused, and the save makes none', str_contains($words($answer), 'nennt kein Dokument') && $stored($drive, 1) === [null, ''] && count($rows($foldersFile)) === 1, substr($words($answer), 0, 400));

$boundary = 'z77' . bin2hex(random_bytes(8));
$body     = '';
foreach (['target' => 'pic', 'place' => 'seo-preview', 'accept' => 'image', 'label' => 'Vorschaubild', 'public' => '1'] as $name => $value) {
    $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n{$value}\r\n";
}
$body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"files[]\"; filename=\"titel.png\"\r\nContent-Type: application/octet-stream\r\n\r\n" . TestPng::bytes(1400, 800) . "\r\n--{$boundary}--\r\n";
// RealFlowBrowser sends a string as JSON, and the server takes the first of two Content-Type lines.
$context = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'timeout' => 60, 'content' => $body, 'header' => implode("\r\n", [
    'Cookie: ' . implode('; ', array_map(static fn ($k, $v): string => "{$k}={$v}", array_keys($web->cookies), $web->cookies)),
    'Sec-Fetch-Mode: cors', 'X-Requested-With: XMLHttpRequest', "X-CSRF-Token: {$token}", "Content-Type: multipart/form-data; boundary={$boundary}",
])]]);
$port   = (new ReflectionProperty(RealFlowBrowser::class, 'port'))->getValue($web);
$answer = (string) file_get_contents("http://127.0.0.1:{$port}/backend/documents/drive/pick-upload", false, $context);
$id     = (int) (json_decode($answer, true)['data']['id'] ?? 0);
check('F5 a picture uploaded in the picker', $id > 0, $answer);

$answer = $save(1, ['image_id' => (string) $id, 'image_alt' => 'Das Haus am See']);
check('F6 saved with the page', $stored($drive, 1) === [$id, 'Das Haus am See'], substr($words($answer), 0, 400));
$got  = $tags($about);
$url  = $got['og:image'] ?? '';
$want = static fn (string $alt): array => ['og:image' => $url, 'og:image:width' => '1200', 'og:image:height' => '630'] + ($alt !== '' ? ['og:image:alt' => $alt] : []) + ['twitter:card' => 'summary_large_image', 'twitter:image' => $url];
check('F7 the page prints it: the computed JPG, 1200 × 630, behind the configured origin', $got === $want('Das Haus am See') && preg_match('#^https://kunde\.example\.ch/media/seo/vorschaubilder/[^?]+\.jpg\?v=\w+$#', $url) === 1, $got);
[$status, $head, $bytes] = (new RealFlowBrowser($port))->go(substr($url, strlen($origin)));
$size = @getimagesizefromstring($bytes) ?: [0, 0, 'mime' => ''];
check('F8 … the address answers anybody with that picture', $status === 200 && [$size[0], $size[1], $size['mime']] === [1200, 630, 'image/jpeg'], "{$status} " . json_encode($size));
check('F9 the window shows it', str_contains($html = $window(1), 'name="image_id" value="' . $id . '"') && str_contains($html, "id={$id}&amp;variant=s") && str_contains($html, 'value="Das Haus am See"'));

// Siblings of that picture that differ in one thing each.
$good  = array_column($rows($docsFile), null, 'id')[$id];
$other = ['id' => 50, 'name' => 'Webseite', 'active' => true, 'slug' => 'webseite', 'key' => 'web', 'delivery_mode' => 'public', 'sort_key' => 50, 'parent_id' => 1, 'system' => false];
$write($foldersFile, (string) json_encode([...$rows($foldersFile), $other]));
$acl = $drive . '/data/documents/access_control.json';
$write($acl, (string) json_encode([...$rows($acl), ['id' => 99, 'resource_type' => 'folder', 'resource_id' => 50, 'subject_type' => 'role', 'subject_id' => 'admin', 'rights' => 'manage']]));
$odd = [
    900 => ['of another folder', ['folder_id' => 50], 'liegt nicht im Ordner'],
    901 => ['that is protected', ['delivery_mode' => 'protected'], 'Nicht öffentlich'],
    902 => ['without its size', ['variants' => array_diff_key($good['variants'], ['og' => 1])], 'hat noch nicht die Grösse'],
    903 => ['of another type', ['profile' => 'eigenes'], 'Kein Typ dieses Ordners'],
    904 => ['taken over as it was', ['kept' => '2026-12-01T00:00:00+01:00'], 'hat noch nicht die Grösse'],
    905 => ['in the trash', ['deleted_at' => '2026-12-01T00:00:00+01:00'], 'nennt kein Dokument'],
    906 => ['that is none', ['kind' => 'file', 'mime_type' => 'application/pdf', 'ext' => 'pdf'], 'ist kein Bild'],
];
$with = static function (array ...$extra) use ($docsFile, $good, $write): void {
    $write($docsFile, (string) json_encode([$good, ...array_map(static fn (array $row): array => $row + $good, $extra)]));
};
$with(...array_map(static fn (int $n, array $o): array => ['id' => $n, 'slug' => "b{$n}"] + $o[1], array_keys($odd), $odd));
foreach ($odd as $n => [$what, , $reason]) {
    $answer = $save(1, ['image_id' => (string) $n]);
    $text   = $words($answer);
    check("F10 a picture {$what}: refused at the field, the stored one stays", str_contains($text, 'Vorschaubild ') && str_contains($text, $reason) && str_contains($answer, 'aria-invalid="true"') && $stored($drive, 1)[0] === $id, substr($text, 0, 500));
    $records($drive, [4, 'de', $n, 'Nie'], [3, 'de', $id, 'Start']);
    check('F11 … stored all the same: the page shows the start page\'s', $tags($about) === $want('Start'), $tags($about));
    $answer = $save(1, ['image_id' => (string) $n, 'title' => "Titel {$n}"]);
    check('F12 … and does not block the save of the title', str_contains((string) file_get_contents($drive . '/data/framework/seo/metadata.json'), "Titel {$n}") && $stored($drive, 1)[0] === $n, substr($words($answer), 0, 300));
    $records($drive, [4, 'de', $id, 'Das Haus'], [3, 'de', $id, 'Start']);
}
$answer = $save(1, ['image_id' => '12345']);
check('F13 an id nobody has: refused', str_contains($words($answer), 'nennt kein Dokument') && $stored($drive, 1)[0] === $id);

$with(['id' => 910, 'slug' => 'b910', 'alt' => ['de' => 'Aus dem Drive'], 'variants' => array_replace($good['variants'], ['og' => ['w' => 800, 'h' => 420] + $good['variants']['og']])]);
$answer = $save(1, ['image_id' => '910', 'image_alt' => '']);
$got    = $tags($about);
check('F14 a smaller picture: its real size; no text in the record: the one in the Drive', [$got['og:image:width'] ?? '', $got['og:image:height'] ?? '', $got['og:image:alt'] ?? ''] === ['800', '420', 'Aus dem Drive'] && str_contains($got['og:image'] ?? '', '/b910'), $got);
$got = $tags('/fr' . $about);
check('F15 in another language the picture, not the German text', str_contains($got['og:image'] ?? '', '/b910') && !isset($got['og:image:alt']), $got);
$answer = $save(1, ['image_id' => '', 'image_alt' => '']);
check('F16 «Entfernen» and save: none, the page shows the start page\'s', $stored($drive, 1) === [null, ''] && $tags($about) === $want('Start'), [$stored($drive, 1), $tags($about)]);
$log = (string) file_get_contents($base . '/server-dms.log') . file_get_contents($base . '/server-none.log');
check('F17 no PHP error in the server logs', preg_match('/PHP (Fatal|Warning|Notice|Deprecated)/', $log) === 0, substr($log, -600));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
