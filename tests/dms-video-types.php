<?php

/**
 * Video types: config, size check, folder assignment (documents.md DMS-VIDEO-TYPE-001,
 * video-type-bauplan §5, §7, stage 3). What is load-bearing:
 *
 *   (A) the config: types and sizes are read in their order; every violation throws at load (a
 *       missing or wrong `w` / `h`, an unknown key or `fit`, not exactly one size without `media`,
 *       a media condition outside the accepted syntax, a reserved or unusable name, more than
 *       8 sizes, a name the image profiles of the partition use); no file = no video types;
 *   (B) the size check at its limits: no `fit` (aspect within 1 %, at least the dimensions),
 *       `cover` (width AND height), `contain` (one side), the reason for the person;
 *   (C) the folder: `setProfile()` takes a video type, inheritance, no fallback to `default` in
 *       a video slot, refusal while the folder or an inheriting subfolder holds a file, a picture
 *       in a slot does not wait for a recomputation.
 *
 * Sections D–J belong to stage 4. The sections share no state: `--from=B` / `--from=C` starts at
 * that section and builds what it needs itself (nothing is saved by a full run). (A) and (B) are
 * offline; (C) runs on a temp installation (file persistence, no database).
 *
 * Run: php tests/run.php dms-video-types
 */

$repo = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($repo . '/vendor/autoload.php')) {
    fwrite(STDERR, "dms-video-types: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $repo . '/vendor/autoload.php';
require_once $repo . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
require __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/TestJpeg.php';
require_once __DIR__ . '/support/HarnessCheckpoint.php';

use Z77\Core\Config\Config;
use Z77\Core\DI;
use Z77\Module\Dms\Entities\Folder;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Module\Dms\Services\FolderService;
use Z77\Module\Dms\Services\SaveRequest;
use Z77\Module\Dms\Services\SaveService;
use Z77\Module\Dms\Videos\VideoInfo;
use Z77\Module\Dms\Videos\VideoSize;
use Z77\Module\Dms\Videos\VideoType;
use Z77\Module\Dms\Videos\VideoTypeRegistry;

$from = (new HarnessCheckpoint('dms-video-types', __FILE__, ['B', 'C']))->requested($argv) ?? 'A';

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? " — {$got}" : '') . "\n"; }
}

/** The message of the InvalidArgumentException a call ends with; '' when it returns, the class for any other. */
function refusal(callable $work): string
{
    try {
        $work();
        return '';
    } catch (\InvalidArgumentException $e) {
        return $e->getMessage();
    } catch (\Throwable $e) {
        return 'UNEXPECTED ' . $e::class . ': ' . $e->getMessage();
    }
}

/** Whether the call is refused as invalid, naming $needle. */
function refusedWith(callable $work, string $needle): bool
{
    $message = refusal($work);

    return !str_starts_with($message, 'UNEXPECTED') && $message !== '' && str_contains($message, $needle);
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

$tile = [
    't550'  => ['w' => 550, 'h' => 800],
    't1100' => ['w' => 1100, 'h' => 1600, 'media' => '(min-resolution: 1.5dppx)'],
];
$slider = [
    'fit'     => 'cover',
    'mobile'  => ['w' => 720, 'h' => 1280, 'media' => '(max-width: 768px)'],
    'desktop' => ['w' => 1920, 'h' => 800],
];

// ═══════════════════════════════════════════════════════════════════════════════════
if ($from === 'A') {
    echo "A. The config\n";
    /** The project's config as the DMS reads it: configName => array. Missing = the file does not exist. */
    $configs = new class {
        /** @var array<string, array<mixed>> */
        public array $files = [];

        public function getArrayConfig(string $configName, ?string $nameSpace = 'ROOT', bool $throwError = true, bool $mutable = false, bool $cachePersist = true): Config
        {
            return new Config($this->files[$configName] ?? []);
        }
    };
    DI::getInstance(true)->set('ConfigManager', static fn () => $configs, true);

    $type = VideoType::fromConfig('slider-video', $slider);
    check('A. a type with `fit`: its sizes in the order of the config, the reserved key is none', array_keys($type->sizes) === ['mobile', 'desktop'] && $type->fit === 'cover');
    check('A. a size carries its dimensions, its media condition and the type\'s `fit`', $type->sizes['mobile'] == new VideoSize('mobile', 720, 1280, '(max-width: 768px)', 'cover'));
    check('A. the base has no media condition', $type->sizes['desktop']->media === null);
    check('A. sizes of different aspects stand in one type', $type->sizes['mobile']->width < $type->sizes['mobile']->height && $type->sizes['desktop']->width > $type->sizes['desktop']->height);
    check('A. without `fit`: null, and null reads as «not set»', VideoType::fromConfig('t', $tile)->fit === null && VideoType::fromConfig('t', ['fit' => null] + $tile)->fit === null);
    check('A. `media` null reads as «not set»', VideoType::fromConfig('t', ['a' => ['w' => 1, 'h' => 1, 'media' => null]])->sizes['a']->media === null);

    $base = ['base' => ['w' => 100, 'h' => 100]];
    $bad  = [
        'no `h`'                        => [['a' => ['w' => 550]], "'h' is required"],
        'no `w`'                        => [['a' => ['h' => 550]], "'w' is required"],
        '`w` as a string'               => [['a' => ['w' => '550', 'h' => 800]], "'w' is required"],
        '`h` as a float'                => [['a' => ['w' => 550, 'h' => 800.0]], "'h' is required"],
        '`w` 0'                         => [['a' => ['w' => 0, 'h' => 800]], 'positive integers'],
        '`h` negative'                  => [['a' => ['w' => 550, 'h' => -1]], 'positive integers'],
        'an unknown `fit`'              => [['fit' => 'fill'] + $base, "'fit' must be"],
        '`fit` true'                    => [['fit' => true] + $base, "'fit' must be"],
        '`fit` on a size'               => [['a' => ['w' => 1, 'h' => 1, 'fit' => 'cover']], "unknown key 'fit'"],
        'an unknown key on a size'      => [['a' => ['w' => 1, 'h' => 1, 'q' => 80]], "unknown key 'q'"],
        'an unknown key on the type'    => [['format' => 'mp4'] + $base, "unknown key 'format'"],
        'no size at all'                => [['fit' => 'cover'], 'found none'],
        'no size without `media`'       => [['a' => ['w' => 1, 'h' => 1, 'media' => '(max-width: 768px)']], 'found none'],
        'two sizes without `media`'     => [['a' => ['w' => 1, 'h' => 1], 'b' => ['w' => 2, 'h' => 2]], 'found a, b'],
        '`media` no string'             => [['a' => ['w' => 1, 'h' => 1, 'media' => 768]] + $base, "'media' must be a string"],
        '9 sizes'                       => [$base + array_combine(array_map(static fn (int $i): string => "a{$i}", range(1, 8)), array_fill(0, 8, ['w' => 1, 'h' => 1, 'media' => '(hover)'])), 'at most 8'],
    ];
    foreach (['s', 'm', 'l', 'xl', 'orig', 'orig-clean', 'poster', 'poster-a'] as $name) {
        $bad["the size name '{$name}' (the store's)"] = [[$name => ['w' => 1, 'h' => 1]], 'used by the document store'];
    }
    foreach (['a.b', 'Mobile', '1080p', 'a_b', '-a', 'grösse', "a\n", ''] as $name) {
        $bad['the size name ' . json_encode($name, JSON_UNESCAPED_UNICODE)] = [[$name => ['w' => 1, 'h' => 1]], 'part of the address'];
    }
    foreach ($bad as $label => [$cfg, $needle]) {
        $work = static fn () => VideoType::fromConfig('t', $cfg);
        check("A. {$label} throws, the reason named", refusedWith($work, $needle), refusal($work));
    }
    check('A. 8 sizes are taken', count(VideoType::fromConfig('t', $base + array_combine(array_map(static fn (int $i): string => "a{$i}", range(1, 7)), array_fill(0, 7, ['w' => 1, 'h' => 1, 'media' => '(hover)'])))->sizes) === 8);
    foreach (['mit punkt.', 'grösse', '', "a\n"] as $name) {
        check('A. the type name ' . json_encode($name, JSON_UNESCAPED_UNICODE) . ' throws (a folder could not keep it)', refusedWith(static fn () => VideoType::fromConfig($name, $tile), 'a type name takes'));
    }
    check('A. constructor: a size with another `fit` than its type throws', refusedWith(static fn () => new VideoType('t', ['a' => new VideoSize('a', 1, 1)], 'cover'), "another 'fit'"));

    foreach (['(max-width: 768px)', '(max-width:768px)', '(min-resolution: 1.5dppx)', '(orientation: portrait)', '(hover)', '(max-aspect-ratio: 9/16)', '(min-width: 48.5em) and (max-width: 64rem)',
        'screen and (max-width: 768px)', 'not all and (max-width: 768px)', '(max-width: 768px), (orientation: portrait)'] as $media) {
        check("A. media «{$media}» is taken", VideoSize::isMediaCondition($media));
    }
    foreach (['', ' ', 'screen', 'max-width: 768px', '(max-width: 768px', '(max-width 768px)', '(max-width: )', '(max-width: 768px) (hover)', '(max-width: 768px),', '(width <= 768px)', '(MAX-WIDTH: 768PX)',
        '(max-width: 768px)" onplay="x', "(max-width: 768px)' x='", '(max-width: 768px)><script>', '(max-width: 768px);', '(max-width: 768px) {}', '(max-width: 768px)&quot;', '(max-width: calc(1px))', '(max-width: 768px) /* */',
        "(max-width: 768px)\n", "(max-width:\t768px)", "(max-width: 768px)\0", '(max-width: 768px)' . str_repeat(' and (hover)', 20)] as $media) {
        check('A. media ' . json_encode(strlen($media) > 60 ? substr($media, 0, 40) . '… (' . strlen($media) . ' characters)' : $media) . ' is refused', !VideoSize::isMediaCondition($media));
    }
    check('A. a refused media condition throws from the config', refusedWith(static fn () => VideoType::fromConfig('t', ['a' => ['w' => 1, 'h' => 1, 'media' => '(max-width: 768px)">']] + $base), "'media' must be a CSS media condition"));

    $videos = 'App/Config/videoTypesConfig';
    $images = 'App/Config/imageProfilesConfig';
    check('A. no project file = no video type', !VideoTypeRegistry::fromConfig()->has('front', 'slider-video'));
    $configs->files[$videos] = ['front' => ['tile-video' => $tile, 'slider-video' => $slider], 'intern' => ['bild' => $tile]];
    $configs->files[$images] = ['front' => ['bild' => ['w800' => ['w' => 800]]]];
    $registry = VideoTypeRegistry::fromConfig();
    check('A. the types of a partition are read', $registry->get('front', 'tile-video') == VideoType::fromConfig('tile-video', $tile) && $registry->has('front', 'slider-video'));
    check('A. … and stay in their partition', !$registry->has('intern', 'slider-video') && $registry->get('andere', 'tile-video') === null);
    check('A. a name an image profile of ANOTHER partition uses is free', $registry->has('intern', 'bild'));
    $badFiles = [
        'a name the image profiles of the partition use' => [['front' => ['bild' => $tile]], "'bild' is already an image profile"],
        '`default`'                                      => [['front' => ['default' => $tile]], "'default' is a reserved"],
        '`admin`'                                        => [['front' => ['admin' => $tile]], "'admin' is a reserved"],
        'a partition that is no array'                   => [['front' => 'tile'], "partition 'front'"],
        'a type that is no array'                        => [['front' => ['tile' => 550]], "'tile' must be a config array"],
        'a malformed size'                               => [['front' => ['tile' => ['a' => ['w' => 550]]]], "videoTypesConfig (front): VideoType 'tile': VideoSize 'a': 'h' is required"],
    ];
    foreach ($badFiles as $label => [$file, $needle]) {
        $configs->files[$videos] = $file;
        $work = static fn () => VideoTypeRegistry::fromConfig();
        check("A. {$label} throws at load, the key named", refusedWith($work, $needle), refusal($work));
    }
}

// ═══════════════════════════════════════════════════════════════════════════════════
if ($from === 'A' || $from === 'B') {
    echo "B. The size check\n";
    $same    = new VideoSize('a', 550, 800);
    $square  = new VideoSize('q', 1000, 1000);
    $cover   = new VideoSize('d', 1920, 800, fit: VideoSize::FIT_COVER);
    $contain = new VideoSize('d', 1920, 800, fit: VideoSize::FIT_CONTAIN);
    $cases   = [
        'no fit: the size itself passes'                         => [$same, 550, 800, null],
        'no fit: twice the size passes (no upper cap)'           => [$same, 5500, 8000, null],
        'no fit: 1 px too narrow is refused'                     => [$same, 549, 800, '549 × 800, verlangt mindestens 550 × 800'],
        'no fit: the aspect right, too small'                    => [$same, 275, 400, '275 × 400, verlangt mindestens 550 × 800'],
        'no fit: another aspect, large enough'                   => [$same, 1920, 1080, '1920 × 1080, verlangt Seitenverhältnis 550 × 800'],
        'no fit: turned by 90°'                                  => [$same, 1600, 1100, '1600 × 1100, verlangt Seitenverhältnis 550 × 800'],
        'no fit: exactly 1 % wider passes'                       => [$square, 1010, 1000, null],
        'no fit: a hair above 1 % wider is refused'              => [$square, 10101, 10000, '10101 × 10000, verlangt Seitenverhältnis 1000 × 1000'],
        'no fit: exactly 1 % narrower passes'                    => [$square, 9900, 10000, null],
        'no fit: a hair above 1 % narrower is refused'           => [$square, 9899, 10000, '9899 × 10000, verlangt Seitenverhältnis 1000 × 1000'],
        'cover: the container itself passes'                     => [$cover, 1920, 800, null],
        'cover: any aspect passes'                               => [$cover, 1920, 4000, null],
        'cover: 1 px too narrow is refused'                      => [$cover, 1919, 4000, '1919 × 4000, verlangt mindestens 1920 × 800'],
        'cover: 1 px too low is refused'                         => [$cover, 4000, 799, '4000 × 799, verlangt mindestens 1920 × 800'],
        'cover: both too small'                                  => [$cover, 1280, 720, '1280 × 720, verlangt mindestens 1920 × 800'],
        'contain: wide enough only passes'                       => [$contain, 1920, 100, null],
        'contain: high enough only passes'                       => [$contain, 100, 800, null],
        'contain: 1 px short on both sides is refused'           => [$contain, 1919, 799, '1919 × 799, verlangt 1920 breit oder 800 hoch'],
        'contain: both too small'                                => [$contain, 640, 360, '640 × 360, verlangt 1920 breit oder 800 hoch'],
        'no fit: no dimensions at all'                           => [$same, 0, 0, '0 × 0, verlangt mindestens 550 × 800'],
        'no fit: no height'                                      => [$same, 550, 0, '550 × 0, verlangt Seitenverhältnis 550 × 800'],
    ];
    foreach ($cases as $label => [$size, $w, $h, $want]) {
        $got = $size->judgeDimensions($w, $h);
        check("B. {$label}", $got === $want, var_export($got, true));
    }

    // judge() reads the probe's result. Until stage 2 is merged a stand-in takes its place; after
    // it this check holds the seam: VideoInfo must carry the DISPLAY size as `width` and `height`.
    if (!class_exists(VideoInfo::class)) {
        eval('namespace Z77\Module\Dms\Videos; final class VideoInfo { public function __construct(public readonly int $width, public readonly int $height) {} }');
        echo "  (VideoInfo of stage 2 is not there yet: a stand-in)\n";
    }
    $probed = static function (int $width, int $height): VideoInfo {
        $class = new ReflectionClass(VideoInfo::class);
        $info  = $class->newInstanceWithoutConstructor();
        $class->getProperty('width')->setValue($info, $width);
        $class->getProperty('height')->setValue($info, $height);

        return $info;
    };
    check('B. judge() asks the same rule with the probe\'s display size', $cover->judge($probed(1920, 1080)) === null && $cover->judge($probed(1280, 720)) === '1280 × 720, verlangt mindestens 1920 × 800');
}

// ═══════════════════════════════════════════════════════════════════════════════════
echo "C. The folder\n";
$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-video-types-' . getmypid() . '-' . bin2hex(random_bytes(3));
mkdir($base, 0777, true);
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
$override = $site . '/project-override/src/App/Config';
mkdir($override, 0777, true);
file_put_contents($override . '/imageProfilesConfig.inc.php', "<?php\nreturn " . var_export(['front' => [
    'default' => ['w400' => ['w' => 400]],
    'kachel'  => ['format' => 'jpg', 't300' => ['w' => 300, 'h' => 200]],
    'band'    => ['format' => 'jpg', 'b400' => ['w' => 400]],
]], true) . ";\n");
$videoFile = $override . '/videoTypesConfig.inc.php';
file_put_contents($videoFile, "<?php\nreturn " . var_export(['front' => ['tile-video' => $tile, 'slider-video' => $slider]], true) . ";\n");

// 1 Drive › 2 front › 3 slot › 4 innen › 5 tief (inherit), 6 bilder (own image type, under 3);
//          7 voll (empty) › 8 unten (will hold a file); 9 kacheln (image type); 10 intern (partition without types)
$folder = static fn (int $id, ?int $parent, string $name, array $extra = []): array => $extra + ['id' => $id, 'name' => $name, 'active' => true, 'slug' => strtolower($name), 'delivery_mode' => null, 'sort_key' => $id, 'parent_id' => $parent, 'system' => false];
mkdir($site . '/data/documents', 0777, true);
$foldersFile = $site . '/data/documents/folders.json';
file_put_contents($foldersFile, json_encode([
    $folder(1, null, 'Drive', ['key' => 'drive', 'system' => true]),
    $folder(2, 1, 'front', ['delivery_mode' => 'public']),
    $folder(3, 2, 'slot'),
    $folder(4, 3, 'innen'),
    $folder(5, 4, 'tief'),
    $folder(6, 3, 'bilder', ['profile' => 'kachel']),
    $folder(7, 2, 'voll'),
    $folder(8, 7, 'unten'),
    $folder(9, 2, 'kacheln', ['profile' => 'kachel']),
    $folder(10, 1, 'intern'),
], JSON_PRETTY_PRINT));
file_put_contents($site . '/data/documents/documents.json', '[]');
file_put_contents($site . '/data/documents/access_control.json', '[]');

define('ABS_BASE_PATH', $site);
ini_set('log_errors', '1');
ini_set('error_log', $base . '/php.log');
final class VideoTypesFakeAuth
{
    public function getCurrentUser(): \Z77\Shared\Auth\AuthUser
    {
        return new \Z77\Shared\Auth\AuthUser(['id' => 9, 'user_name' => 'chef', 'roles' => ['superUser'], 'realm' => \Z77\Shared\Auth\AuthUser::REALM_BACKEND]);
    }
}
$wire = static function () use ($site): void {
    DI::getInstance(true)
        ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
        ->set('FileFinder', fn ($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
        ->set('ConfigManager', fn ($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
        ->set('ModuleManager', fn ($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
        ->set('I18n', fn ($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
        ->set('DataSourceResolver', fn () => new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File']), true)
        ->set('UnifiedEntityManager', fn ($c) => new \Z77\Persistence\Resolver\UnifiedEntityManager($c->get('DataSourceResolver')), true)
        ->set('AuthService', fn () => new VideoTypesFakeAuth(), true);
    DI::getCacheManager()->setCacheDir($site . '/var/cache');
};
$wire();

$stored = static function (int $id) use ($foldersFile): ?string {
    foreach (json_decode((string) file_get_contents($foldersFile), true) as $row) {
        if ($row['id'] === $id) {
            return $row['profile'] ?? null;
        }
    }

    return 'NO SUCH FOLDER';
};
$assign = static fn (int $id, ?string $name) => FolderService::create()->setProfile($id, $name);
$photo  = static fn (string $name, int $folderId) => DocumentService::create()->saveGenerated(TestJpeg::quadrants(300, 200), new SaveRequest(originalName: $name, mimeType: 'image/jpeg', folderId: $folderId));

$save = SaveService::create();
check('C. before: an unassigned folder follows `default`, it is no video slot', $save->effectiveProfile(3)?->name === 'default' && $save->effectiveVideoType(3) === null);
$assign(3, 'slider-video');
check('C. an empty folder takes a video type, the name is stored', $stored(3) === 'slider-video', var_export($stored(3), true));
check('C. … it is a video slot: the type resolves', $save->effectiveVideoType(3) == VideoType::fromConfig('slider-video', $slider));
check('C. … and `default` does not step in for the images', $save->effectiveProfile(3) === null);
check('C. subfolders inherit it', $save->effectiveVideoType(4)?->name === 'slider-video' && $save->effectiveVideoType(5)?->name === 'slider-video' && $save->effectiveProfile(5) === null);
check('C. the nearest assignment wins: an image type below a slot stays one', $save->effectiveVideoType(6) === null && $save->effectiveProfile(6)?->name === 'kachel');
$assign(4, 'tile-video');
check('C. … and another video type below it', $save->effectiveVideoType(5)?->name === 'tile-video' && $save->effectiveVideoType(3)?->name === 'slider-video');
$assign(4, null);
check('C. … cleared: the parent\'s again', $stored(4) === null && $save->effectiveVideoType(5)?->name === 'slider-video');
check('C. a folder outside the slot is untouched', $save->effectiveVideoType(9) === null && $save->effectiveProfile(9)?->name === 'kachel' && $save->effectiveVideoType(null) === null);

check('C. an unknown name is refused', refusedWith(static fn () => $assign(3, 'gibt-es-nicht'), 'nicht definiert') && $stored(3) === 'slider-video');
check('C. a video type of another partition is refused', refusedWith(static fn () => $assign(10, 'slider-video'), 'nicht definiert') && $stored(10) === null);
check('C. the drive root is refused', refusedWith(static fn () => $assign(1, 'slider-video'), 'Drive-Root'));

$doc = $photo('unten.jpg', 8);
check('C. a file in a subfolder that would inherit: refused, the reason named', refusedWith(static fn () => $assign(7, 'slider-video'), 'braucht einen leeren Ordner') && $stored(7) === null);
check('C. a file in the folder itself: refused', refusedWith(static fn () => $assign(8, 'slider-video'), 'braucht einen leeren Ordner') && $stored(8) === null);
$assign(7, 'band');
check('C. an image profile is assigned as before, files or not', $stored(7) === 'band');
$assign(7, null);
$assign(8, 'kachel');
$assign(7, 'slider-video');
check('C. a subfolder with its own profile does not inherit: its files block nothing', $stored(7) === 'slider-video');
check('C. clearing that profile would turn it into a slot with content: refused', refusedWith(static fn () => $assign(8, null), 'braucht einen leeren Ordner') && $stored(8) === 'kachel');
DocumentService::create()->delete((int) $doc->getId());
$assign(8, null);
check('C. … a file in the trash blocks nothing', $stored(8) === null && $save->effectiveVideoType(8)?->name === 'slider-video');

// A picture that lies in a slot anyway (written past the gate): it waits for no recomputation.
$kachel = $photo('kachel.jpg', 9);
$put    = static function (string $name): DocumentService {
    $em     = DI::getUnifiedEntityManager();
    $folder = $em->getRepository(Folder::class)->find(9);
    $folder->setProfile($name);
    $em->persist($folder);
    $em->flush();

    return DocumentService::create();
};
check('C. a picture with an image record is there', ($kachel->getImage()['engine'] ?? null) !== null);
$docs = $put('band');
check('C. its folder switched to another IMAGE type: it waits for «Neu rechnen»', $docs->waitsForImages($docs->get((int) $kachel->getId())));
$docs = $put('tile-video');
check('C. … to a VIDEO type: it does not', !$docs->waitsForImages($docs->get((int) $kachel->getId())) && $docs->waitingForImagesIn(9) === []);

// The type's name gone from the config, then a malformed file.
unlink($videoFile);
removeTree($site . '/var/cache');
$wire();
check('C. the type gone from the config: the folder is no slot, `default` applies again', SaveService::create()->effectiveVideoType(3) === null && SaveService::create()->effectiveProfile(3)?->name === 'default');
file_put_contents($videoFile, "<?php\nreturn " . var_export(['front' => ['slider-video' => ['mobile' => ['w' => 720]]]], true) . ";\n");
removeTree($site . '/var/cache');
$wire();
check('C. a malformed config: loud where the type is asked for', refusedWith(static fn () => SaveService::create()->effectiveProfile(3), "'h' is required"));
check('C. … the services of the public delivery are still built', refusal(static fn () => DocumentService::create()) === '');

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
