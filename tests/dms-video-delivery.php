<?php

/**
 * Display videos in a template: `mediaVideo()` (documents.md DMS-VIDEO-TYPE-001, video-type-bauplan
 * §12, stage 5). What is load-bearing:
 *
 *   (A) which stored file stands in for a size without one ({@see VideoSize::standIn()});
 *   (B) the answer for a complete video: sources in the config's order with the base last, media
 *       conditions, slot sizes, posters, `fit`;
 *   (C) a missing size: the stand-in, `cover` when its shape differs (`contain` stays), no needless condition;
 *   (D) null for everything `/media` does not hand to anybody, and for what is no display video;
 *   (E) the config changed after the upload; a video moved into another slot;
 *   (F) the handbook's own template example, rendered: every value escaped, the sources in order;
 *   (G) the size files over HTTP, the real front controller: Range, If-Range, HEAD, type, nosniff,
 *       inline; the static copy after the first hit; a protected video answers 404.
 *
 * NOT verified here: what a browser does with `<source media>` and with `object-fit` on the poster
 * (the plan's §12 table, checked by hand), and Range on a static copy (the web server's).
 *
 * (A) is offline, the rest runs on a temp installation (file persistence, no database).
 *
 * Run: php tests/run.php dms-video-delivery
 */

$repo = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($repo . '/vendor/autoload.php')) {
    fwrite(STDERR, "dms-video-delivery: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $repo . '/vendor/autoload.php';
require_once $repo . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
require __DIR__ . '/support/real-flow-site.php';
require __DIR__ . '/support/real-flow-server.php';
require_once __DIR__ . '/support/TestJpeg.php';
require_once __DIR__ . '/support/TestMp4.php';

use Z77\Core\DI;
use Z77\Module\Dms\Entities\Document;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Module\Dms\Services\SaveRequest;
use Z77\Module\Dms\Services\VideoTypeService;
use Z77\Module\Dms\Videos\MediaVideo;
use Z77\Module\Dms\Videos\VideoSize;
use Z77\Shared\ValueObjects\UploadedFile;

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

// ═══════════════════════════════════════════════════════════════════════════════════
echo "A. The file that stands in\n";
$dims  = static fn (array $files): array => array_map(static fn (array $f): array => ['w' => $f[0], 'h' => $f[1]], $files);
$slot  = new VideoSize('a', 1000, 500);
$cases = [
    'the same aspect: the next larger, not the largest'       => [['s' => [500, 250], 'l' => [2000, 1000], 'xl' => [4000, 2000]], 'l'],
    '… no larger one: the next smaller'                       => [['xs' => [200, 100], 's' => [500, 250]], 's'],
    '… before a larger file of another shape'                 => [['wide' => [1920, 1080], 's' => [500, 250]], 's'],
    '… 1 % off still counts as the same'                      => [['near' => [1010, 500], 'other' => [1200, 500]], 'near'],
    'another aspect: the nearest one'                         => [['tall' => [720, 1280], 'wide' => [1920, 1080]], 'wide'],
    '… nearness is a ratio: 3.5 is nearer to 2 than 1 is'     => [['square' => [1000, 1000], 'strip' => [3500, 1000]], 'strip'],
    '… two of the nearest aspect: the smallest that covers'   => [['a' => [3840, 2160], 'b' => [1920, 1080], 'c' => [640, 360]], 'b'],
    '… none of them covers: the largest'                      => [['c' => [640, 360], 'd' => [800, 450]], 'd'],
    'one file: that one'                                      => [['only' => [10, 900]], 'only'],
    'no file: none'                                           => [[], null],
];
foreach ($cases as $label => [$files, $want]) {
    $got = $slot->standIn($dims($files));
    check("A. {$label}", $got === $want, var_export($got, true));
    check('A. … whatever their order', $slot->standIn(array_reverse($dims($files), true)) === $want);
}

// ═══════════════════════════════════════════════════════════════════════════════════
$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-video-delivery-' . getmypid() . '-' . bin2hex(random_bytes(3));
mkdir($base . '/in', 0777, true);
register_shutdown_function(static function () use ($base): void {
    removeTree($base);
});
$site = $base . '/site';
realFlowSite($site, $repo, [
    ['id' => 9, 'username' => 'chef', 'name' => 'Max Muster', 'email' => 'max@example.ch', 'password_hash' => 'x', 'roles' => ['superUser'], 'sort_key' => 0],
]);
$finder = (string) file_get_contents($site . '/config/fileFinder.inc.php');
file_put_contents($site . '/config/fileFinder.inc.php', str_replace(
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),",
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),\n        'Z77\\\\Module\\\\Dms\\\\' => ['sourcePaths' => [ABS_BASE_PATH . '/project-override', \$packages . 'module-dms'], 'assetPaths' => [ABS_BASE_PATH . '/public/assets/dms']],",
    $finder
));
$modules = (string) file_get_contents($site . '/config/moduleManager.inc.php');
file_put_contents($site . '/config/moduleManager.inc.php', (string) preg_replace("/('backend' =>\s*array \(\s*\),)/", "$1\n    'dms' => array (),", $modules));
mkdir($site . '/project-override/src/App/Config', 0777, true);

$dense = '(min-resolution: 1.5dppx)';
$phone = '(max-width: 768px)';
$front = [
    // The base stands first on purpose: a browser would never get past it.
    'slider' => ['fit' => 'cover', 'desktop' => ['w' => 1920, 'h' => 800], 'mobile' => ['w' => 720, 'h' => 1280, 'media' => $phone]],
    'tile'   => ['t1100' => ['w' => 1100, 'h' => 1600, 'media' => $dense], 't550' => ['w' => 550, 'h' => 800]],
    'film'   => ['fit' => 'contain', 'klein' => ['w' => 600, 'h' => 600, 'media' => $phone], 'gross' => ['w' => 1200, 'h' => 1200]],
    'drei'   => ['a' => ['w' => 400, 'h' => 800, 'media' => $phone], 'b' => ['w' => 600, 'h' => 600, 'media' => '(max-width: 1200px)'], 'c' => ['w' => 1600, 'h' => 900]],
];

$folder = static fn (int $id, ?int $parent, string $name, array $extra = []): array => $extra + ['id' => $id, 'name' => $name, 'active' => true, 'slug' => strtolower($name), 'delivery_mode' => null, 'sort_key' => $id, 'parent_id' => $parent, 'system' => false];
mkdir($site . '/data/documents', 0777, true);
file_put_contents($site . '/data/documents/folders.json', json_encode([
    $folder(1, null, 'Drive', ['key' => 'drive', 'system' => true]),
    $folder(2, 1, 'front', ['delivery_mode' => 'public']),
    $folder(3, 2, 'slider'),
    $folder(4, 2, 'tile'),
    $folder(5, 2, 'film'),
    $folder(6, 2, 'drei'),
    $folder(7, 2, 'frei'),
    $folder(8, 2, 'intern', ['delivery_mode' => 'protected']),
], JSON_PRETTY_PRINT));
file_put_contents($site . '/data/documents/documents.json', '[]');
file_put_contents($site . '/data/documents/access_control.json', '[]');

define('ABS_BASE_PATH', $site);
ini_set('log_errors', '1');
ini_set('error_log', $base . '/php.log');
final class VideoDeliveryFakeAuth
{
    public function getCurrentUser(): \Z77\Shared\Auth\AuthUser
    {
        return new \Z77\Shared\Auth\AuthUser(['id' => 9, 'user_name' => 'user9', 'roles' => ['superUser'], 'realm' => \Z77\Shared\Auth\AuthUser::REALM_BACKEND]);
    }
}
/** The project's video types and the folders that list them, read by fresh services. */
$types = static function (array $front) use ($site): void {
    file_put_contents($site . '/project-override/src/App/Config/videoTypesConfig.inc.php', "<?php\nreturn " . var_export(['front' => $front], true) . ";\n");
    $lists = ['slider' => ['slider'], 'tile' => ['tile'], 'film' => ['film'], 'drei' => ['drei'], 'intern' => ['slider']];
    $lists = array_filter($lists, static fn (array $names): bool => isset($front[$names[0]]));
    file_put_contents($site . '/project-override/src/App/Config/folderTypesConfig.inc.php', "<?php\nreturn " . var_export(['front' => $lists], true) . ";\n");
    removeTree($site . '/var/cache');
    DI::getInstance(true)
        ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
        ->set('FileFinder', fn ($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
        ->set('ConfigManager', fn ($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
        ->set('ModuleManager', fn ($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
        ->set('I18n', fn ($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
        ->set('Translator', fn () => new \Z77\Core\Services\Translator(), true)
        ->set('DataSourceResolver', fn () => new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File']), true)
        ->set('UnifiedEntityManager', fn ($c) => new \Z77\Persistence\Resolver\UnifiedEntityManager($c->get('DataSourceResolver')), true)
        ->set('AuthService', fn () => new VideoDeliveryFakeAuth(), true);
    DI::getCacheManager()->setCacheDir($site . '/var/cache');
};
$types($front);

$n   = 0;
$mp4 = static function (int $w, int $h, string $payload = '') use ($base, &$n): UploadedFile {
    $path  = $base . '/in/' . (++$n) . '.mp4';
    $bytes = TestMp4::bytes($w, $h, $payload);
    file_put_contents($path, $bytes);

    return new UploadedFile("{$w}x{$h}.mp4", $path, strlen($bytes));
};
$jpeg = static function (int $w, int $h): string {
    ob_start();
    imagejpeg(imagecreatetruecolor($w, $h), null, 60);

    return (string) ob_get_clean();
};
/** @param array<string, array{int, int}> $files size => dimensions, each with a poster unless in $bare */
$store = static function (int $folderId, string $name, array $files, array $bare = [], string $payload = '') use ($mp4, $jpeg): Document {
    $posters = array_map(static fn (array $f): string => $jpeg($f[0], $f[1]), array_diff_key($files, array_flip($bare)));

    return VideoTypeService::create()->store($folderId, $name, array_map(static fn (array $f): UploadedFile => $mp4($f[0], $f[1], $payload), $files), $posters);
};
$docs  = static fn (): DocumentService => DocumentService::create();
$media = static fn (int|string $document): ?array => (new MediaVideo(DocumentService::create()))->of($document);
$url   = static fn (Document $doc, ?string $variant = null): string => (string) DocumentService::create()->publicUrl($doc, $variant);
$json  = static fn (mixed $v): string => (string) json_encode($v, JSON_UNESCAPED_SLASHES);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "B. A complete video\n";
$payload = str_repeat('0123456789abcdef', 4096);
$see = $store(3, 'See', ['desktop' => [1920, 1080], 'mobile' => [720, 1280]], payload: $payload);
$got = mediaVideo('front/slider/see.mp4');
$want = [
    'sources' => [
        ['src' => $url($see, 'mobile'), 'type' => 'video/mp4', 'media' => $phone, 'width' => 720, 'height' => 1280, 'poster' => $url($see, 'poster-mobile')],
        ['src' => $url($see), 'type' => 'video/mp4', 'media' => null, 'width' => 1920, 'height' => 800, 'poster' => $url($see, 'poster-desktop')],
    ],
    'poster' => $url($see, 'poster-desktop'),
    'width'  => 1920,
    'height' => 800,
    'fit'    => 'cover',
];
check('B. the helper\'s whole answer: the base last though the config names it first, the slot\'s size, not the file\'s', $got === $want, $json($got));
check('B. … the addresses carry their content token', preg_match('~^/media/front/slider/see\.mobile\.mp4\?v=[0-9a-f]{8}$~D', $got['sources'][0]['src'] ?? '') === 1 && preg_match('~^/media/front/slider/see\.mp4\?v=[0-9a-f]{8}$~D', $got['sources'][1]['src'] ?? '') === 1);
check('B. surrounding slashes change nothing', mediaVideo('/front/slider/see.mp4/') === $want);
check('B. by its document id: the same answer', mediaVideo((int) $see->getId()) === $want);
$store(4, 'Kachel', ['t550' => [550, 800], 't1100' => [1100, 1600]]);
$got = $media('front/tile/kachel.mp4');
check('B. a type without `fit`: null; the denser screen first, the leading file is not the base here', $got['fit'] === null && array_column($got['sources'], 'media') === [$dense, null] && str_contains($got['sources'][0]['src'], '/kachel.mp4?') && str_contains($got['sources'][1]['src'], '/kachel.t550.mp4?') && [$got['width'], $got['height']] === [550, 800], $json($got));
$store(5, 'Film', ['klein' => [600, 300], 'gross' => [1600, 900]]);
check('B. `contain` with files of its own of any shape: stays `contain`', $media('front/film/film.mp4')['fit'] === 'contain');
$drei = $store(6, 'Drei', ['a' => [400, 800], 'b' => [600, 600], 'c' => [1600, 900]], ['a', 'c']);
$got = $media('front/drei/drei.mp4');
check('B. three sizes in the order of the config', array_column($got['sources'], 'width') === [400, 600, 1600] && $got['fit'] === null, $json($got));
check('B. a file without a poster: null, never another file\'s; the top one is the base\'s', array_column($got['sources'], 'poster') === [null, $url($drei, 'poster-b'), null] && $got['poster'] === null);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "C. A missing size\n";
$solo = $store(3, 'Solo', ['desktop' => [1920, 1080]]);
$got  = $media('front/slider/solo.mp4');
check('C. only the desktop file: it goes out alone, without a condition, `cover`', $got['sources'] === [['src' => $url($solo), 'type' => 'video/mp4', 'media' => null, 'width' => 1920, 'height' => 800, 'poster' => $url($solo, 'poster-desktop')]] && $got['fit'] === 'cover', $json($got));
$store(3, 'Handy', ['mobile' => [720, 1280]]);
$got = $media('front/slider/handy.mp4');
check('C. only the phone file: the base plays it, in the base\'s slot size', count($got['sources']) === 1 && $got['sources'][0]['media'] === null && [$got['width'], $got['height']] === [1920, 800] && $got['poster'] !== null, $json($got));
$store(4, 'Klein', ['t550' => [550, 800]]);
$got = $media('front/tile/klein.mp4');
check('C. no `fit`, the stand-in has the slot\'s shape: `fit` stays null', $got['fit'] === null && count($got['sources']) === 1, $json($got));
$ab  = $store(6, 'Ohnebasis', ['a' => [400, 800], 'b' => [600, 600]]);
$got = $media('front/drei/ohnebasis.mp4');
check('C. no `fit`, the stand-in has another shape: `cover`, so the slot stays filled', $got['fit'] === 'cover', $json($got));
check('C. … the base plays the nearest shape; the condition before it leads to the same file and is left out', count($got['sources']) === 2 && array_column($got['sources'], 'media') === [$phone, null] && $got['sources'][1]['src'] === $url($ab), $json($got));
$store(6, 'Mitte', ['b' => [600, 600], 'c' => [1600, 900]]);
$got = $media('front/drei/mitte.mp4');
check('C. a condition whose file differs from the base\'s stays, also when two lead to the same file', array_column($got['sources'], 'media') === [$phone, '(max-width: 1200px)', null] && $got['sources'][0]['src'] === $got['sources'][1]['src'] && $got['sources'][1]['src'] !== $got['sources'][2]['src'], $json($got));
$store(6, 'Aussen', ['a' => [400, 800], 'c' => [1600, 900]]);
$got = $media('front/drei/aussen.mp4');
check('C. the size in the middle missing: its source is dropped before the base only', array_column($got['sources'], 'media') === [$phone, null], $json($got));
$store(5, 'Quer', ['gross' => [1600, 900]]);
check('C. `contain`, the stand-in has another shape than the slot: shown whole, `contain` stays', $media('front/film/quer.mp4')['fit'] === 'contain');
$store(5, 'Quadrat', ['gross' => [1200, 1200]]);
check('C. … the slot\'s shape: `contain` stays', $media('front/film/quadrat.mp4')['fit'] === 'contain');

// ═══════════════════════════════════════════════════════════════════════════════════
echo "D. Nothing\n";
$request = static fn (string $name, string $mime): SaveRequest => new SaveRequest(originalName: $name, mimeType: $mime, folderId: 7);
$plain = $docs()->saveGenerated(TestMp4::bytes(1920, 1080), $request('schlicht.mp4', 'video/mp4'));
$photo = $docs()->saveGenerated(TestJpeg::quadrants(300, 200), $request('bild.jpg', 'image/jpeg'));
$geheim = $store(8, 'Geheim', ['desktop' => [1920, 1080]]);
$weg = $store(3, 'Weg', ['desktop' => [1920, 1080]]);
$aus = $store(3, 'Aus', ['desktop' => [1920, 1080]]);
check('D. control: both are answered before', $media('front/slider/weg.mp4') !== null && $media('front/slider/aus.mp4') !== null);
$docs()->delete((int) $weg->getId());
$docs()->setActive((int) $aus->getId(), false);
foreach ([
    'a plain video'                       => 'front/frei/schlicht.mp4',
    'an image'                            => 'front/frei/bild.jpg',
    'a display video that is not public'  => 'front/intern/geheim.mp4',
    'a video in the trash'                => 'front/slider/weg.mp4',
    'an inactive one'                     => 'front/slider/aus.mp4',
    'an unknown name'                     => 'front/slider/gibt-es-nicht.mp4',
    'the path of a size, not of the video' => 'front/slider/see.mobile.mp4',
    'the path of a poster'                => 'front/slider/see.poster-mobile.jpg',
    'a folder'                            => 'front/slider',
    'an empty path'                       => '',
] as $label => $path) {
    check("D. {$label}: null", $media($path) === null, $json($media($path)));
}
foreach (['a plain video' => $plain, 'an image' => $photo, 'one that is not public' => $geheim, 'one in the trash' => $weg, 'an inactive one' => $aus] as $label => $doc) {
    check("D. by id, {$label}: null", $media((int) $doc->getId()) === null, $json($media((int) $doc->getId())));
}
check('D. by id, an unknown one and 0: null', $media(99999) === null && $media(0) === null);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "E. The config changed, the video moved\n";
$docs()->move((int) $solo->getId(), 7);
$got = $media('front/frei/solo.mp4');
check('E. moved into a folder without a list: delivered by the type it was stored for, at its new address', $got !== null && $got['fit'] === 'cover' && [$got['width'], $got['height']] === [1920, 800] && str_starts_with($got['sources'][0]['src'], '/media/front/frei/solo.mp4?'), $json($got));
$types(['slider' => ['fit' => 'cover', 'breit' => ['w' => 1600, 'h' => 900], 'mobile' => $front['slider']['mobile']]] + $front);
$got = $media('front/slider/see.mp4');
check('E. the leading file\'s size renamed: the original stands in for the new one', array_column($got['sources'], 'media') === [$phone, null] && $got['sources'][1]['src'] === $url($see) && $got['width'] === 1600, $json($got));
$types(['slider' => ['fit' => 'cover', 'desktop' => $front['slider']['desktop'], 'hoch' => ['w' => 700, 'h' => 1400, 'media' => $phone]]] + $front);
$got = $media('front/slider/see.mp4');
check('E. another size gone from the config: its file is no choice any more', array_column($got['sources'], 'src') === [$url($see)], $json($got));
$types(['tile' => ['t550' => ['w' => 800, 'h' => 800]]] + $front);
check('E. a size changed its shape: the old file fills it, `cover`', $media('front/tile/kachel.mp4')['fit'] === 'cover');
$types(array_diff_key($front, ['slider' => 1]));
$got = $media('front/slider/see.mp4');
check('E. the type gone: the leading file alone, in its own size, no `fit`', $got === ['sources' => [['src' => $url($see), 'type' => 'video/mp4', 'media' => null, 'width' => 1920, 'height' => 1080, 'poster' => $url($see, 'poster-desktop')]], 'poster' => $url($see, 'poster-desktop'), 'width' => 1920, 'height' => 1080, 'fit' => null], $json($got));
$types($front);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "F. The handbook's example\n";
$page = str_replace("\r\n", "\n", (string) file_get_contents($repo . '/docs/01-handbook/dms-images.md'));
preg_match_all('/```php\n(.*?)```/s', $page, $blocks);
$example = array_values(array_filter($blocks[1], static fn (string $b): bool => str_contains($b, "mediaVideo('front/slider/see.mp4')")))[0] ?? '';
check('F. it is there', $example !== '');
$render = static function (string $template): string {
    ob_start();
    eval('?>' . $template);

    return (string) ob_get_clean();
};
$html = $render($example);
$dom  = new DOMDocument();
libxml_use_internal_errors(true);
$dom->loadHTML($html);
$video   = $dom->getElementsByTagName('video')->item(0);
$attrs   = static fn (?DOMElement $e): array => $e === null ? [] : array_map(static fn (DOMAttr $a): string => $a->value, iterator_to_array($e->attributes));
$sources = array_map($attrs, iterator_to_array($dom->getElementsByTagName('source')));
check('F. one <video> with the slot\'s size, the poster and `object-fit`', ($attrs($video)['width'] ?? '') === '1920' && ($attrs($video)['height'] ?? '') === '800' && ($attrs($video)['poster'] ?? '') === $want['poster'] && str_contains($attrs($video)['style'] ?? '', 'object-fit: cover'), $html);
check('F. … its sources in order, the base without a condition', $sources === [['src' => $want['sources'][0]['src'], 'type' => 'video/mp4', 'media' => $phone], ['src' => $want['sources'][1]['src'], 'type' => 'video/mp4']], $json($sources));
check('F. every printed value goes through e()', preg_match_all('/<\?=/', $example) === preg_match_all('/<\?= e\(/', $example));
check('F. a video that is not there prints nothing', trim($render(str_replace('see.mp4', 'gibt-es-nicht.mp4', $example))) === '');

$tile = array_values(array_filter($blocks[1], static fn (string $b): bool => str_contains($b, 'mediaVideo($tileId)')))[0] ?? '';
$show = static function (?int $tileId) use ($tile): string {
    ob_start();
    eval('?>' . $tile);

    return trim((string) ob_get_clean());
};
check('F. the field\'s id, either kind: a video by its id, a picture by its id, nothing for an empty field', $tile !== '' && str_contains($show((int) $see->getId()), '<video')
    && str_contains($show((int) $photo->getId()), '<img') && $show(null) === '', $tile);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "G. Over HTTP\n";
$port   = realFlowServer($site, $base . '/sessions', $base . '/server.log');
$static = $site . '/public/media';
$ask    = static function (string $path, array $headers = [], string $method = 'GET') use ($port): array {
    $body   = (string) @file_get_contents("http://127.0.0.1:{$port}{$path}", false, stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 30, 'method' => $method, 'header' => implode("\r\n", $headers)]]));
    $status = 0;
    $out    = [];
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int) $m[1];
        } elseif (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $out[strtolower(trim($k))] = trim($v);
        }
    }
    clearstatcache();

    return [$status, $out, $body];
};
foreach (['the leading file' => [1, 'see.mp4', TestMp4::bytes(1920, 1080, $payload)], 'another size' => [0, 'see.mobile.mp4', TestMp4::bytes(720, 1280, $payload)]] as $label => [$i, $name, $bytes]) {
    $path = $want['sources'][$i]['src'];
    $size = strlen($bytes);
    // Without its static copy the request reaches PHP, as on a server where the copy cannot be written.
    $php = static function (array $headers = [], string $method = 'GET') use ($ask, $path, $static, $name): array {
        @unlink("{$static}/front/slider/{$name}");
        return $ask($path, $headers, $method);
    };
    [$st, $h, $body] = $php();
    check("G. {$label}: 200, the whole file", $st === 200 && $body === $bytes, $st . ' / ' . strlen($body));
    check('G. … video/mp4, inline, nosniff, no sandbox, ranges offered', ($h['content-type'] ?? '') === 'video/mp4' && str_starts_with($h['content-disposition'] ?? '', 'inline') && ($h['x-content-type-options'] ?? '') === 'nosniff' && !str_contains($h['content-security-policy'] ?? '', 'sandbox') && ($h['accept-ranges'] ?? '') === 'bytes', $json($h));
    check('G. … the static copy stands after this hit, byte for byte', @file_get_contents("{$static}/front/slider/{$name}") === $bytes);
    $etag = $h['etag'] ?? '';
    [$st, $h, $body] = $php(['Range: bytes=0-1']);
    check('G. … Safari\'s first question, bytes=0-1: 206 with the true total', $st === 206 && $body === substr($bytes, 0, 2) && ($h['content-range'] ?? '') === "bytes 0-1/{$size}" && ($h['content-length'] ?? '') === '2' && ($h['content-type'] ?? '') === 'video/mp4', $st . ' ' . $json($h));
    [$st, $h, $body] = $php(['Range: bytes=60000-']);
    check('G. … from the middle to the end (seeking)', $st === 206 && $body === substr($bytes, 60000) && ($h['content-range'] ?? '') === 'bytes 60000-' . ($size - 1) . "/{$size}", $st . ' ' . ($h['content-range'] ?? ''));
    [$st, , $body] = $php(['Range: bytes=10-19', 'If-Range: ' . $etag]);
    check('G. … If-Range with its ETag: the slice', $etag !== '' && $st === 206 && $body === substr($bytes, 10, 10), (string) $st);
    [$st, , $body] = $php(['Range: bytes=10-19', 'If-Range: "another"']);
    check('G. … with another tag: the whole', $st === 200 && $body === $bytes, (string) $st);
    [$st, $h] = $php(["Range: bytes={$size}-"]);
    check('G. … behind the end: 416', $st === 416 && ($h['content-range'] ?? '') === "bytes */{$size}", (string) $st);
    [$st, $h, $body] = $php([], 'HEAD');
    check('G. … HEAD: the length, no body', $st === 200 && $body === '' && ($h['content-length'] ?? '') === (string) $size, $st . ' ' . ($h['content-length'] ?? ''));
}
[$st, $h] = $ask($want['sources'][0]['poster']);
check('G. a poster answers as an image', $st === 200 && ($h['content-type'] ?? '') === 'image/jpeg', $st . ' ' . ($h['content-type'] ?? ''));
foreach (['front/intern/geheim.mp4' => 'protected', 'front/slider/aus.mp4' => 'inactive', 'front/slider/weg.mp4' => 'in the trash'] as $path => $label) {
    [$st, , $body] = $ask('/media/' . $path, ['Range: bytes=0-1']);
    check("G. a video that is {$label}: 404, no copy", $st === 404 && !str_contains($body, 'ftyp') && !is_file("{$static}/{$path}"), (string) $st);
}

$log = is_file($base . '/php.log') ? (string) file_get_contents($base . '/php.log') : '';
$log = implode("\n", array_filter(explode("\n", $log), static fn (string $line): bool => trim($line) !== '' && !str_contains($line, 'media guard written')));
check('G. nothing was written to the PHP error log', $log === '', substr($log, 0, 500));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
