<?php

/**
 * Video types: config, size check, the folder's list (documents.md DMS-VIDEO-TYPE-001 and
 * DMS-FOLDER-KEY-001, video-type-bauplan §5, folder-key-bauplan §3). What is load-bearing:
 *
 *   (A) the config: types and sizes are read in their order; every violation throws at load (a
 *       missing or wrong `w` / `h`, an unknown key or `fit`, not exactly one size without `media`,
 *       a media condition outside the accepted syntax, a reserved or unusable name, more than
 *       8 sizes, a name the image profiles of the partition use); no file = no video types;
 *   (B) the size check at its limits: no `fit` (aspect within 1 %, at least the dimensions),
 *       `cover` (width AND height), `contain` (one side), the reason for the person;
 *   (C) the folder: its types stand in the config only (`setProfile()` takes none), no fallback to
 *       `default` in a video slot, a picture in a slot does not wait for a recomputation, a malformed
 *       config is loud where a type is asked for and only there. The resolver itself: dms-folder-types.
 *
 * Stage 4 (video-type-bauplan §6, §8, §10), through the real services on the temp installation:
 *
 *   (D) a new video: staged, probed, framed, NOTHING stored before «Übernehmen»; record, files,
 *       addresses, MIME, posters, static copies, the activity record;
 *   (E) a stored video changed: a size added, replaced, removed, the leading file replaced in place,
 *       a poster alone; identity stays, a stale window is refused;
 *   (F) the same name: conflict, overwrite as a whole; the ordinary byte paths never reach a set;
 *   (G) the re-check list of «Übernehmen»: every refusal, and that it stores nothing;
 *   (H) the gates: what the folder's list does not take, on every byte path, by move, by folder move;
 *       a list of pictures and videos; the trash and the rebuild;
 *   (I) rights: an editor with and without them, another person's upload, seal and retention;
 *   (J) another type: the config gives the folder another one: marks, reassignment, exchange; several
 *       types that speak for a film: the candidates, a person's choice; `store()` for trusted code.
 *
 * `--from=B` / `C` / `D` starts at that section and builds what it needs itself (nothing is saved by a
 * full run); D to J run together on one installation. (A) and (B) are offline, the rest runs on a
 * temp installation (file persistence, no database).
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
require_once __DIR__ . '/support/TestMp4.php';
require_once __DIR__ . '/support/HarnessCheckpoint.php';

use Z77\Core\Config\Config;
use Z77\Core\DI;
use Z77\Module\Dms\Blob\BlobStorage;
use Z77\Module\Dms\Blob\LocalBlobStorage;
use Z77\Module\Dms\Entities\Document;
use Z77\Module\Dms\Images\GdImageProcessor;
use Z77\Module\Dms\Images\ImageProfileRegistry;
use Z77\Module\Dms\Images\UploadTypes;
use Z77\Module\Dms\Services\ActivityLog;
use Z77\Module\Dms\Services\ChunkedUploadService;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Module\Dms\Services\FolderService;
use Z77\Module\Dms\Services\SaveRequest;
use Z77\Module\Dms\Services\SaveService;
use Z77\Module\Dms\Services\UploadService;
use Z77\Module\Dms\Services\VariantRebuild;
use Z77\Module\Dms\Services\VideoAssignRefused;
use Z77\Module\Dms\Services\VideoTypeService;
use Z77\Module\Dms\Videos\VideoFile;
use Z77\Module\Dms\Videos\VideoInfo;
use Z77\Module\Dms\Videos\VideoRefusal;
use Z77\Module\Dms\Videos\VideoSet;
use Z77\Module\Dms\Videos\VideoSize;
use Z77\Module\Dms\Videos\VideoType;
use Z77\Module\Dms\Videos\VideoTypeRegistry;
use Z77\Shared\Libraries\Convention\Naming;
use Z77\Shared\ValueObjects\UploadedFile;

$from = (new HarnessCheckpoint('dms-video-types', __FILE__, ['B', 'C', 'D']))->requested($argv) ?? 'A';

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

    // judge() reads the probe's result: the DISPLAY size, never the stored one.
    $probed = static fn (int $width, int $height, int $codedWidth = 0, int $codedHeight = 0): VideoInfo => VideoInfo::accepted(
        $width, $height, $codedWidth ?: $width, $codedHeight ?: $height, 0, 12.5, 'avc1', 100, 41, []
    );
    check('B. judge() asks the same rule with the probe\'s display size', $cover->judge($probed(1920, 1080)) === null && $cover->judge($probed(1280, 720)) === '1280 × 720, verlangt mindestens 1920 × 800');
    check('B. … not its stored size (anamorphic)', $cover->judge($probed(1920, 1080, 1440, 1080)) === null && $cover->judge($probed(1440, 1080, 1920, 1080)) !== null);
    $refused = VideoInfo::refused(VideoRefusal::Codec, 'hvc1', 'hvc1');
    check('B. a file the probe refused fits no size, its own reason is given', $contain->judge($refused) === $refused->message() && $refused->message() !== '');

    // Which size a file's dimensions speak for.
    $slots = VideoType::fromConfig('slider-video', $slider);
    $tiles = VideoType::fromConfig('tile-video', $tile);
    check('B. sizeFor(): a file that passes one size', $slots->sizeFor(1920, 1080) === 'desktop' && $slots->sizeFor(720, 1280) === 'mobile');
    check('B. … an upright 4K film passes both, it is the phone\'s', $slots->sizes['desktop']->judgeDimensions(2160, 3840) === null && $slots->sizeFor(2160, 3840) === 'mobile');
    check('B. … a wide one that passes both is the desktop\'s, the free size when that is filled', $slots->sizeFor(3840, 2160) === 'desktop' && $slots->sizeFor(3840, 2160, ['desktop' => 'x']) === 'mobile');
    check('B. … of one orientation the largest it passes', $tiles->sizeFor(1100, 1600) === 't1100' && $tiles->sizeFor(1100, 1600, ['t1100' => 'x']) === 't550' && $tiles->sizeFor(800, 1164) === 't550');
    check('B. … none: null, also when every size it passes is filled', $slots->sizeFor(640, 360) === null && $slots->sizeFor(720, 1280, ['mobile' => 'x']) === null);
    check('B. suggest(): an upright 4K film beside a smaller wide one, each its own size', $slots->suggest(['hoch' => $probed(2160, 3840), 'breit' => $probed(1920, 1080), 'x' => $refused]) == ['mobile' => 'hoch', 'desktop' => 'breit']);
}

// ═══════════════════════════════════════════════════════════════════════════════════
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
$listFile  = $override . '/folderTypesConfig.inc.php';
$write     = static fn (string $file, array $front): int|false => file_put_contents($file, "<?php\nreturn " . var_export(['front' => $front], true) . ";\n");
$write($videoFile, ['tile-video' => $tile, 'slider-video' => $slider]);
$write($listFile, ['slot' => ['slider-video'], 'kacheln' => ['kachel']]);

// 1 Drive › 2 front › 3 slot (slider-video) › 4 innen; 7 frei; 9 kacheln (kachel); 10 intern (partition without types)
$folder = static fn (int $id, ?int $parent, string $name, array $extra = []): array => $extra + ['id' => $id, 'name' => $name, 'active' => true, 'slug' => strtolower($name), 'delivery_mode' => null, 'sort_key' => $id, 'parent_id' => $parent, 'system' => false];
mkdir($site . '/data/documents', 0777, true);
$foldersFile = $site . '/data/documents/folders.json';
file_put_contents($foldersFile, json_encode([
    $folder(1, null, 'Drive', ['key' => 'drive', 'system' => true]),
    $folder(2, 1, 'front', ['delivery_mode' => 'public']),
    $folder(3, 2, 'slot'),
    $folder(4, 3, 'innen'),
    $folder(7, 2, 'frei'),
    $folder(9, 2, 'kacheln'),
    $folder(10, 1, 'intern'),
], JSON_PRETTY_PRINT));
file_put_contents($site . '/data/documents/documents.json', '[]');
file_put_contents($site . '/data/documents/access_control.json', '[]');

define('ABS_BASE_PATH', $site);
ini_set('log_errors', '1');
ini_set('error_log', $base . '/php.log');
final class VideoTypesFakeAuth
{
    public static int $id = 9;
    public static string $role = 'superUser';

    public function getCurrentUser(): \Z77\Shared\Auth\AuthUser
    {
        return new \Z77\Shared\Auth\AuthUser(['id' => self::$id, 'user_name' => 'user' . self::$id, 'roles' => [self::$role], 'realm' => \Z77\Shared\Auth\AuthUser::REALM_BACKEND]);
    }
}
$wire = static function () use ($site): void {
    DI::getInstance(true)
        ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
        ->set('FileFinder', fn ($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
        ->set('ConfigManager', fn ($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
        ->set('ModuleManager', fn ($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
        ->set('I18n', fn ($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
        ->set('Translator', fn () => new \Z77\Core\Services\Translator(), true)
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

/** The project's configs, read by fresh services. A name `$front` does not define is left out of the lists. */
$types = static function (array $front, array $lists) use ($videoFile, $listFile, $write, $site, $wire): void {
    $write($videoFile, $front);
    $known = [...array_keys($front), 'kachel', 'band'];
    $write($listFile, array_filter(array_map(static fn (array $names): array => array_values(array_intersect($names, $known)), $lists)));
    removeTree($site . '/var/cache');
    $wire();
};

if ($from !== 'D') {
echo "C. The folder\n";
$rule = static fn (int $id) => SaveService::create()->folderRules()->of($id);
check('C. a folder without a list follows `default`, it is no video slot', $rule(7)->list === null && $rule(7)->profile?->name === 'default');
check('C. a listed one is a slot: the type resolves, `default` does not step in for the images', $rule(3)->list?->videoTypes == ['slider-video' => VideoType::fromConfig('slider-video', $slider)] && $rule(3)->profile === null && $rule(4)->profile === null);
foreach (['a video type' => 'slider-video', 'an image type' => 'kachel'] as $label => $name) {
    check("C. setProfile() takes no {$label}: the config assigns it", refusedWith(static fn () => $assign(7, $name), 'in der Konfiguration') && $stored(7) === null);
}
check('C. an unknown name and a type of another partition are refused', refusedWith(static fn () => $assign(7, 'gibt-es-nicht'), 'nicht definiert') && refusedWith(static fn () => $assign(10, 'slider-video'), 'nicht definiert') && $stored(10) === null);
check('C. the drive root is refused', refusedWith(static fn () => $assign(1, 'default'), 'Drive-Root'));

// A picture that lies in a slot (the config changed under it): it waits for no recomputation.
$video  = ['tile-video' => $tile, 'slider-video' => $slider];
$kachel = $photo('kachel.jpg', 9);
check('C. a picture with an image record is there', ($kachel->getImage()['engine'] ?? null) !== null);
$types($video, ['kacheln' => ['band']]);
$docs = DocumentService::create();
check('C. its folder lists another IMAGE type: it waits for «Neu rechnen»', $docs->waitsForImages($docs->get((int) $kachel->getId())));
$types($video, ['kacheln' => ['tile-video']]);
$docs = DocumentService::create();
check('C. … a VIDEO type only: it does not', !$docs->waitsForImages($docs->get((int) $kachel->getId())) && $docs->waitingForImagesIn(9) === []);

$types(['slider-video' => ['mobile' => ['w' => 720]]], ['slot' => ['slider-video']]);
check('C. a malformed config: loud where a type is asked for', refusedWith(static fn () => SaveService::create()->folderRules()->of(3), "'h' is required"));
check('C. … the services of the public delivery are still built', refusal(static fn () => DocumentService::create()) === '');
}

// ═══════════════════════════════════════════════════════════════════════════════════
// D to J: one installation of their own on the same site.
final class VideoTypesActivity
{
    /** @var list<string> */
    public static array $seen = [];

    public function __invoke(\Z77\Module\Dms\ValueObjects\ActivityEvent $event): void
    {
        self::$seen[] = $event->action . ':' . $event->documentId;
    }
}

$other = ['wide' => ['w' => 1600, 'h' => 900], 'small' => ['w' => 400, 'h' => 300, 'media' => '(max-width: 500px)'], 'fit' => 'cover'];
$front = ['tile-video' => $tile, 'slider-video' => $slider, 'other-video' => $other];

// 1 Drive › 2 front (public) › 3 slot (slider-video) › 4 innen (inherits); 5 anderer (other-video); 6 kacheln (kachel)
//   › 7 darunter (inherits it); 8 frei › 9 unten; 10 tresor (sealed, slider-video); 11 intern (protected) › 12 slot2 (slider-video);
//   13 leer; 14 gemischt (kachel, slider-video); 15 wahl (slider-video, other-video)
$lists = [
    'slot'         => ['slider-video'],
    'anderer'      => ['other-video'],
    'kacheln'      => ['kachel'],
    'tresor'       => ['slider-video'],
    'intern/slot2' => ['slider-video'],
    'gemischt'     => ['kachel', 'slider-video'],
    'wahl'         => ['slider-video', 'other-video'],
];
file_put_contents($foldersFile, json_encode([
    $folder(1, null, 'Drive', ['key' => 'drive', 'system' => true]),
    $folder(2, 1, 'front', ['delivery_mode' => 'public']),
    $folder(3, 2, 'slot'),
    $folder(4, 3, 'innen'),
    $folder(5, 2, 'anderer'),
    $folder(6, 2, 'kacheln'),
    $folder(7, 6, 'darunter'),
    $folder(8, 2, 'frei'),
    $folder(9, 8, 'unten'),
    $folder(10, 2, 'tresor', ['delivery_mode' => 'sealed']),
    $folder(11, 2, 'intern', ['delivery_mode' => 'protected']),
    $folder(12, 11, 'slot2'),
    $folder(13, 2, 'leer'),
    $folder(14, 2, 'gemischt'),
    $folder(15, 2, 'wahl'),
], JSON_PRETTY_PRINT));
$documentsFile = $site . '/data/documents/documents.json';
file_put_contents($documentsFile, '[]');
removeTree($site . '/data/blobs');
removeTree($site . '/public/media');
$types($front, $lists);
ActivityLog::useHook(VideoTypesActivity::class);
mkdir($base . '/in', 0777, true);

$as = static function (int $id, string $role): void {
    VideoTypesFakeAuth::$id   = $id;
    VideoTypesFakeAuth::$role = $role;
};
$n    = 0;
$temp = static function (string $name, string $bytes) use ($base, &$n): UploadedFile {
    $path = $base . '/in/' . (++$n) . '.tmp';
    file_put_contents($path, $bytes);

    return new UploadedFile($name, $path, strlen($bytes));
};
$frame = static function (int $w, int $h, int $red = 200) use ($temp): UploadedFile {
    $img = imagecreatetruecolor($w, $h);
    imagefilledrectangle($img, 0, 0, $w - 1, $h - 1, imagecolorallocate($img, $red, 40, 40));
    ob_start();
    imagejpeg($img, null, 80);

    return $temp('frame.jpg', (string) ob_get_clean());
};
/** One file through the staging area, as the browser sends it; the answer is its upload id. */
$stage = static function (int $folderId, string $name, string $bytes, ?UploadedFile $poster = null) use ($temp): string {
    $chunks = ChunkedUploadService::create();
    $id     = $chunks->begin($folderId, $name, strlen($bytes));
    $chunks->append($id, 0, $temp('blob', $bytes), hash('sha256', $bytes));
    $chunks->stage($id);
    if ($poster !== null) {
        $chunks->frame($id, $poster);
    }

    return $id;
};
/** What a call ends with: '' or «Class kind/code: message». */
$ends = static function (callable $work): string {
    try {
        $work();
        return '';
    } catch (VideoAssignRefused $e) {
        return "refused {$e->kind}: " . $e->getMessage();
    } catch (\Throwable $e) {
        return (new ReflectionClass($e))->getShortName() . " {$e->getCode()}: " . $e->getMessage();
    }
};
$rows  = static fn (): array => json_decode((string) file_get_contents($documentsFile), true) ?: [];
$row   = static fn (int $id): array => array_column($rows(), null, 'id')[$id] ?? [];
$blobs = static function (int $id) use ($site): array {
    $names = array_map('basename', glob("{$site}/data/blobs/0/{$id}/*") ?: []);
    sort($names);

    return $names;
};
$blob    = static fn (int $id, string $name): string => (string) @file_get_contents("{$site}/data/blobs/0/{$id}/{$name}");
$waiting = static fn (): int => count(glob($site . '/data/dms/chunks/*/manifest.json') ?: []);
$service = static fn (): VideoTypeService => VideoTypeService::create();
$docs    = static fn (): DocumentService => DocumentService::create();
$request = static fn (string $name, string $mime, int $folderId): SaveRequest => new SaveRequest(originalName: $name, mimeType: $mime, folderId: $folderId, createdBy: 9);
$private = static fn (object $response, string $property): mixed => (new ReflectionProperty($response, $property))->getValue($response);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "D. A new video\n";
$chunks = ChunkedUploadService::create();
check('D. begin refuses a name that is no .mp4 at once, naming the list', str_contains($ends(static fn () => $chunks->begin(3, 'film.mov', 10)), 'nimmt nur Slider-video (MP4) auf'));
check('D. … in a folder without a video type it takes it', preg_match('/^[a-f0-9]{32}$/', $open = $chunks->begin(8, 'film.mov', 10)) === 1);
$chunks->abort($open);
$wide  = TestMp4::bytes(1920, 1080, 'wide');
$phone = TestMp4::bytes(720, 1280, 'phone');
$id    = $chunks->begin(3, 'see-1920.mp4', strlen($wide));
check('D. an incomplete upload is not staged', str_starts_with($ends(static fn () => $chunks->stage($id)), 'ChunkUploadException 409'));
check('D. … takes no frame and is not shown', str_starts_with($ends(static fn () => $chunks->frame($id, $frame(1920, 1080))), 'ChunkUploadException 409') && str_starts_with($ends(static fn () => $service()->state(3, [$id])), 'ChunkUploadException 409'));
$chunks->append($id, 0, $temp('blob', $wide), hash('sha256', $wide));
$staged = $chunks->stage($id);
check('D. staged: name, bytes, what the probe read', $staged['name'] === 'see-1920.mp4' && $staged['bytes'] === strlen($wide) && [$staged['info']->width, $staged['info']->height, $staged['info']->duration] === [1920, 1080, 12.5]);
check('D. … asking again answers the same', $chunks->stage($id) == $staged);
check('D. … no byte can be added behind the probe', str_starts_with($ends(static fn () => $chunks->append($id, 0, $temp('blob', $wide), hash('sha256', $wide))), 'ChunkUploadException 409'));
$hevc = TestMp4::bytes(1920, 1080, 'hevc', codec: 'hvc1');
$bad  = $chunks->begin(3, 'iphone.mp4', strlen($hevc));
$chunks->append($bad, 0, $temp('blob', $hevc), hash('sha256', $hevc));
$got  = $ends(static fn () => $chunks->stage($bad));
check('D. a file the probe refuses: its reason, and the upload is gone', str_starts_with($got, 'ChunkUploadException 415') && str_contains($got, 'HEVC') && $waiting() === 1, $got);
foreach (['another shape' => $frame(800, 800), 'no JPEG' => $temp('frame.jpg', 'not a picture'), 'a PNG' => $temp('frame.jpg', (static function (): string { ob_start(); imagepng(imagecreatetruecolor(192, 108)); return (string) ob_get_clean(); })())] as $label => $file) {
    check("D. a frame of {$label} is refused, the video stays staged", str_starts_with($ends(static fn () => $chunks->frame($id, $file)), 'ChunkUploadException 415') && $chunks->staged([$id])[$id]['frame'] === false);
}
$chunks->frame($id, $frame(1920, 1080));
$small = $stage(3, 'see-klein.mp4', TestMp4::bytes(640, 360));
$two   = $stage(3, 'see-mobile.mp4', $phone, $frame(720, 1280));
$state = $service()->state(3, [$id, $two, $small]);
check('D. the window: the type, the first file\'s name, a proposal by the dimensions', $state['type']->name === 'slider-video' && $state['name'] === 'see-1920.mp4' && $state['assigned'] == ['desktop' => $id, 'mobile' => $two]);
check('D. … the verdict per size, the file that fits nowhere with its reasons', $state['files'][$id]['fits'] === ['mobile' => '1920 × 1080, verlangt mindestens 720 × 1280', 'desktop' => null]
    && $state['files'][$small]['fits'] === ['mobile' => '640 × 360, verlangt mindestens 720 × 1280', 'desktop' => '640 × 360, verlangt mindestens 1920 × 800'], json_encode($state['files'][$id]['fits']));
check('D. NOTHING is stored before «Übernehmen»', $rows() === [] && !is_dir($site . '/data/blobs/0') && VideoTypesActivity::$seen === []);

$film = $service()->apply(3, 'slider-video', "  Hero 2.1\n ", ['desktop' => $id, 'mobile' => $two], '2.4', false, 9);
$fid  = (int) $film->getId();
$r    = $row($fid);
check('D. one document: kind, MIME and ext of a video, the type as its profile', [count($rows()), $r['kind'], $r['mime_type'], $r['ext'], $r['profile'], $r['source']] === [1, 'video', 'video/mp4', 'mp4', 'slider-video', 'uploaded'], json_encode($r));
check('D. … the name as given, cleaned; the slug from the whole name', $r['display_name'] === 'Hero 2.1' && $r['slug'] === Naming::toSlug('Hero 2.1'), $r['display_name'] . ' / ' . $r['slug']);
check('D. … the largest file is the original: name, bytes, checksum, display size', [$r['original_name'], $r['size_bytes'], $r['checksum'], $r['width'], $r['height']] === ['see-1920.mp4', strlen($wide), hash('sha256', $wide), 1920, 1080]);
check('D. … the record', $r['video']['leading'] === 'desktop' && $r['video']['names'] == ['desktop' => 'see-1920.mp4', 'mobile' => 'see-mobile.mp4'] && $r['video']['posterAt'] === 2.4 && $r['video']['by'] === 9 && $r['video']['at'] !== '');
check('D. … rows: the other size and the posters, none for the leading file', array_keys($r['variants']) == ['poster-desktop', 's', 'm', 'poster-mobile', 'mobile'] || (static function (array $k): bool { sort($k); return $k === ['m', 'mobile', 'poster-desktop', 'poster-mobile', 's']; })(array_keys($r['variants'])), json_encode(array_keys($r['variants'])));
check('D. … the size\'s row', $r['variants']['mobile'] === ['w' => 720, 'h' => 1280, 'bytes' => strlen($phone), 'ext' => 'mp4', 'sum' => substr(hash('sha256', $phone), 0, 8)]);
check('D. … the files: bytes as sent, posters in the shape of their video', $blobs($fid) === ['m.jpg', 'mobile.mp4', 'orig.mp4', 'poster-desktop.jpg', 'poster-mobile.jpg', 's.jpg'] && $blob($fid, 'orig.mp4') === $wide && $blob($fid, 'mobile.mp4') === $phone
    && array_slice(getimagesizefromstring($blob($fid, 'poster-mobile.jpg')), 0, 2) === [720, 1280] && array_slice(getimagesizefromstring($blob($fid, 'poster-desktop.jpg')), 0, 2) === [1920, 1080], json_encode($blobs($fid)));
check('D. … the applied uploads are gone, the one not assigned waits', $waiting() === 1);
$service()->discard([$small, $small, 'nonsense', $id, null]);
check('D. discard removes it and passes over what is gone', $waiting() === 0);
check('D. the activity record: one upload', VideoTypesActivity::$seen === ["document.uploaded:{$fid}"], json_encode(VideoTypesActivity::$seen));
$set = VideoSet::of($film);
check('D. VideoSet reads it: the original without a variant, the other size with one', $set?->leading === 'desktop' && $set->files['desktop'] === ['w' => 1920, 'h' => 1080, 'bytes' => strlen($wide), 'name' => 'see-1920.mp4', 'variant' => null, 'poster' => 'poster-desktop']
    && $set->files['mobile']['variant'] === 'mobile' && $set->files['mobile']['poster'] === 'poster-mobile');
$slug = $r['slug'];
check('D. the addresses', $docs()->publicUrl($film) === "/media/front/slot/{$slug}.mp4?v=" . substr(hash('sha256', $wide), 0, 8) && $docs()->publicUrl($film, 'mobile') === "/media/front/slot/{$slug}.mobile.mp4?v=" . substr(hash('sha256', $phone), 0, 8), (string) $docs()->publicUrl($film));
$hit = $docs()->resolve(['front', 'slot', "{$slug}.mobile.mp4"]);
check('D. … resolve to the size, typed video/mp4 by its own row', $hit !== null && $hit['variant'] === 'mobile' && $private($docs()->servePublic($hit['document'], 'mobile'), 'mimeType') === 'video/mp4');
$film->setMimeType('application/octet-stream');
check('D. … whatever the document\'s MIME says', $private($docs()->serve($film, 'mobile', report: false), 'mimeType') === 'video/mp4' && $private($docs()->serve($film, 'poster-mobile', report: false), 'mimeType') === 'image/jpeg');
$static = "{$site}/public/media/front/slot/{$slug}";
check('D. public: the static copies are there without a visitor (mp4 is static-safe)', UploadTypes::isStaticSafe('mp4') && @file_get_contents("{$static}.mp4") === $wide && @file_get_contents("{$static}.mobile.mp4") === $phone && is_file("{$static}.poster-mobile.jpg"));
$hidden = $service()->apply(12, 'slider-video', 'Intern', ['desktop' => $stage(12, 'a.mp4', $wide)], null, false, 9);
check('D. a protected folder: stored, no static copy; without a frame no poster and no second', !is_dir($site . '/public/media/front/intern') && $row((int) $hidden->getId())['variants'] === [] && $row((int) $hidden->getId())['video']['posterAt'] === null);
check('D. an empty name takes the leading file\'s', $service()->apply(12, 'slider-video', " \t", ['desktop' => $stage(12, 'ohne-namen.mp4', TestMp4::bytes(1920, 801))], null, false, 9)->getDisplayName() === 'ohne-namen.mp4');

// ═══════════════════════════════════════════════════════════════════════════════════
echo "E. A stored video changed\n";
$seen  = static fn (int $id): string => (string) ($row($id)['video']['at'] ?? '');
$solo  = $service()->apply(4, 'slider-video', 'Solo', ['desktop' => $stage(4, 'solo.mp4', $wide, $frame(960, 540))], '3', false, 9);
$sid   = (int) $solo->getId();
$first = $row($sid);
check('E. an inherited type counts, one size is enough', $first['profile'] === 'slider-video' && $docs()->videoMarks($docs()->get($sid)) === ['missing' => 'Grösse Mobile fehlt'], json_encode($docs()->videoMarks($docs()->get($sid))));
$old   = $seen($sid);
$add   = $stage(4, 'solo-m.mp4', $phone, $frame(360, 640));
$state = $service()->stateOf($sid, [$add]);
check('E. one file for a stored video: the missing size is proposed by its dimensions, the stored one keeps its place', $state['assigned'] == ['desktop' => 'stored:desktop', 'mobile' => $add] && $state['files'][$add]['proposed'] === 'mobile' && $state['files'][$add]['fits']['mobile'] === null && $state['files']['stored:desktop']['proposed'] === 'desktop' && $state['name'] === 'Solo' && $state['seenAt'] === $old, json_encode($state['assigned']));
VideoTypesActivity::$seen = [];
$service()->applyTo($sid, 'slider-video', $state['assigned'], $old, null, '7.5', 7);
$now = $row($sid);
check('E. a size added: its file and poster, the leading one untouched', $blob($sid, 'mobile.mp4') === $phone && $blob($sid, 'orig.mp4') === $wide && $now['variants']['poster-desktop'] === $first['variants']['poster-desktop'] && isset($now['variants']['poster-mobile'], $now['variants']['s']));
check('E. … checksum, slug, name, creation stay; who and when moved', [$now['checksum'], $now['slug'], $now['display_name'], $now['created_at']] === [$first['checksum'], $first['slug'], $first['display_name'], $first['created_at']] && $now['video']['by'] === 7 && $now['video']['at'] !== $old && $now['video']['posterAt'] === 7.5);
check('E. … the activity record says «video changed»', VideoTypesActivity::$seen === ["document.video-changed:{$sid}"], json_encode(VideoTypesActivity::$seen));
check('E. … no mark is left', $docs()->videoMarks($docs()->get($sid)) === []);
$full  = $stage(4, 'solo-4k.mp4', TestMp4::bytes(2160, 3840));
$none  = $stage(4, 'solo-klein.mp4', TestMp4::bytes(640, 360));
$state = $service()->stateOf($sid, [$full, $none]);
check('E. every size filled: nothing is replaced by the proposal, the file\'s size is named', $state['assigned'] == ['desktop' => 'stored:desktop', 'mobile' => 'stored:mobile'] && $state['files'][$full]['proposed'] === 'mobile');
$got = $ends(static fn () => $service()->applyTo($sid, 'slider-video', ['desktop' => 'stored:desktop', 'mobile' => $none], $state['seenAt']));
check('E. … a file that fits no size: no proposal, and refused when it is assigned', $state['files'][$none]['proposed'] === null && str_contains($got, 'Mobile: 640 × 360') && $row($sid) == $now, $got);
$service()->discard([$full, $none]);

$again = $stage(4, 'neu.mp4', TestMp4::bytes(800, 1400));
check('E. a window opened before the change: refused as stale, nothing written, the upload waits', str_starts_with($ends(static fn () => $service()->applyTo($sid, 'slider-video', ['desktop' => 'stored:desktop', 'mobile' => $again], $old)), 'refused stale') && $row($sid) == $now && $waiting() === 1);
$phone2 = TestMp4::bytes(800, 1400);
$service()->applyTo($sid, 'slider-video', ['desktop' => 'stored:desktop', 'mobile' => $again], $seen($sid), 'Solo neu');
$now2 = $row($sid);
check('E. a size replaced: only its row, its poster went with the old file', $blob($sid, 'mobile.mp4') === $phone2 && $now2['variants']['mobile']['sum'] !== $now['variants']['mobile']['sum'] && !isset($now2['variants']['poster-mobile']) && !in_array('poster-mobile.jpg', $blobs($sid), true) && $now2['checksum'] === $first['checksum']);
check('E. … the new display name, the address as it was', $now2['display_name'] === 'Solo neu' && $now2['slug'] === $first['slug'] && $docs()->videoMarks($docs()->get($sid)) === ['poster' => 'Standbild fehlt']);
$path = "{$site}/public/media/front/slot/innen/{$first['slug']}";
check('E. … the static copies follow', file_get_contents("{$path}.mobile.mp4") === $phone2 && !is_file("{$path}.poster-mobile.jpg") && is_file("{$path}.poster-desktop.jpg"));

$before = $row($sid);
$service()->poster($sid, 'mobile', $frame(400, 700), 99, $seen($sid), 9);
check('E. a poster alone for a stored file: its row and nothing else', $row($sid)['variants']['poster-mobile']['w'] === 400 && $row($sid)['variants']['mobile'] === $before['variants']['mobile'] && $row($sid)['variants']['s'] === $before['variants']['s'] && $row($sid)['video']['at'] !== $before['video']['at']);
$service()->poster($sid, 'desktop', $frame(480, 270), 1, $seen($sid), 9);
check('E. … for the leading file the Drive previews follow', $row($sid)['variants']['poster-desktop']['w'] === 480 && $row($sid)['variants']['s']['sum'] !== null && is_file("{$path}.poster-desktop.jpg"));
check('E. … a wrong shape, an unknown size, a stale window are refused', str_starts_with($ends(static fn () => $service()->poster($sid, 'mobile', $frame(700, 400), 1, $seen($sid))), 'refused invalid')
    && str_starts_with($ends(static fn () => $service()->poster($sid, 'gibtsnicht', $frame(400, 700), 1, $seen($sid))), 'refused invalid') && str_starts_with($ends(static fn () => $service()->poster($sid, 'mobile', $frame(400, 700), 1, $before['video']['at'])), 'refused stale'));

$film2 = TestMp4::bytes(2000, 1000, 'second');
$service()->applyTo($sid, 'slider-video', ['desktop' => $stage(4, 'solo-2.mp4', $film2), 'mobile' => 'stored:mobile'], $seen($sid));
$now3 = $row($sid);
check('E. the leading file replaced IN PLACE: the document describes the new one, the other size stays', $blob($sid, 'orig.mp4') === $film2 && $blob($sid, 'mobile.mp4') === $phone2 && [$now3['checksum'], $now3['size_bytes'], $now3['width'], $now3['height'], $now3['original_name']] === [hash('sha256', $film2), strlen($film2), 2000, 1000, 'solo-2.mp4'] && $now3['video']['leading'] === 'desktop' && $now3['id'] === $sid);
check('E. … its poster and the previews of the old film are gone, the other poster stays', $blobs($sid) === ['mobile.mp4', 'orig.mp4', 'poster-mobile.jpg'] && array_keys($now3['variants']) == ['mobile', 'poster-mobile'] || $blobs($sid) === ['mobile.mp4', 'orig.mp4', 'poster-mobile.jpg'], json_encode($blobs($sid)));
$service()->applyTo($sid, 'slider-video', ['desktop' => 'stored:desktop', 'mobile' => ''], $seen($sid));
check('E. a size removed: row, file, poster, static copies', $row($sid)['variants'] === [] && $blobs($sid) === ['orig.mp4'] && !is_file("{$path}.mobile.mp4") && $row($sid)['video']['names'] === ['desktop' => 'solo-2.mp4'] && $row($sid)['video']['posterAt'] === null);
$later = $stage(4, 'gross.mp4', TestMp4::bytes(3000, 4000));
$service()->applyTo($sid, 'slider-video', ['desktop' => 'stored:desktop', 'mobile' => $later], $seen($sid));
check('E. a larger file added later is one more size, the lead does not move', $row($sid)['video']['leading'] === 'desktop' && $blob($sid, 'orig.mp4') === $film2);
$got = $ends(static fn () => $service()->applyTo($sid, 'slider-video', ['mobile' => 'stored:mobile'], $seen($sid)));
check('E. the leading file cannot be removed', str_starts_with($got, 'refused invalid') && str_contains($got, 'nicht entfernen') && $blob($sid, 'orig.mp4') === $film2, $got);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "F. The same name\n";
$film3 = TestMp4::bytes(1920, 1000, 'over');
$id    = $stage(3, 'andere.mp4', $film3, $frame(960, 500));
$count = count($rows());
$got   = $ends(static fn () => $service()->apply(3, 'slider-video', 'Hero 2.1', ['desktop' => $id], null, false, 9));
check('F. a name that is there: a conflict, the upload waits', str_starts_with($got, 'refused conflict') && $waiting() === 1 && count($rows()) === $count, $got);
VideoTypesActivity::$seen = [];
$over = $service()->apply(3, 'slider-video', 'Hero 2.1', ['desktop' => $id], null, true, 9);
$r2   = $row($fid);
check('F. overwritten: the same document, slug, address; the WHOLE set is the new one', $over->getId() === $fid && $r2['slug'] === $slug && $r2['created_at'] === $r['created_at'] && $blobs($fid) === ['m.jpg', 'orig.mp4', 'poster-desktop.jpg', 's.jpg'] && $blob($fid, 'orig.mp4') === $film3 && $r2['video']['names'] === ['desktop' => 'andere.mp4'], json_encode($blobs($fid)));
check('F. … reported as a change, the copies of the old sizes are gone', VideoTypesActivity::$seen === ["document.video-changed:{$fid}"] && !is_file("{$static}.mobile.mp4") && file_get_contents("{$static}.mp4") === $film3);
check('F. the same name in another folder is free', $service()->apply(4, 'slider-video', 'Hero 2.1', ['desktop' => $stage(4, 'x.mp4', TestMp4::bytes(1920, 900))], null, false, 9)->getId() !== $fid);
$upload = static fn (string $name, string $bytes, int $folderId, bool $overwrite = false): Document => UploadService::create()->saveAssembled($temp($name, $bytes), $folderId, false, 9, $overwrite);
$got = $ends(static fn () => $upload('andere.mp4', TestMp4::bytes(1920, 1080, 'ordinary'), 3, true));
check('F. an ordinary overwrite of a display video is refused, pointing to the window', str_contains($got, 'über «Video zuordnen»') && $blob($fid, 'orig.mp4') === $film3, $got);
foreach (['replace()' => static fn () => SaveService::create()->replace($docs()->get($fid), $wide, $request('andere.mp4', 'video/mp4', 3)), 'replaceFromUpload()' => static fn () => SaveService::create()->replaceFromUpload($docs()->get($fid), $temp('andere.mp4', $wide), $request('andere.mp4', 'video/mp4', 3), null, false)] as $label => $work) {
    check("F. … {$label} never empties its directory", str_contains($ends($work), 'über «Video zuordnen»') && count($blobs($fid)) === 4);
}
check('F. identical bytes stay «duplicate»', str_starts_with($ends(static fn () => $upload('andere.mp4', $film3, 3)), 'DuplicateUploadException'));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "G. The re-check list of «Übernehmen»\n";
$good   = $stage(3, 'gut.mp4', $wide);
$tall   = $stage(3, 'hoch.mp4', $phone);
$far    = $stage(4, 'fern.mp4', $wide);
$raw    = ChunkedUploadService::create()->begin(3, 'offen.mp4', 100);
$before = [$rows(), glob($site . '/data/blobs/0/*')];
$apply  = static fn (array $assignment, string $type = 'slider-video', int $folderId = 3) => static fn () => $service()->apply($folderId, $type, 'Prüfung', $assignment, null, false, 9);
$cases  = [
    'no file at all'                             => [$apply(['desktop' => '', 'mobile' => null]), 'refused invalid', 'mindestens einer Fassung'],
    'an id that is no id'                        => [$apply(['desktop' => '../../etc/passwd']), 'ChunkUploadException 404', ''],
    'an id nobody knows'                         => [$apply(['desktop' => str_repeat('a', 32)]), 'ChunkUploadException 404', ''],
    'an id that is an array'                     => [$apply(['desktop' => [$good]]), 'refused invalid', ''],
    'an upload that is not complete'             => [$apply(['desktop' => $raw]), 'ChunkUploadException 409', ''],
    'an upload begun for another folder'         => [$apply(['desktop' => $far]), 'refused invalid', 'anderen Ordner'],
    'a stored file where there is none'          => [$apply(['desktop' => 'stored:desktop']), 'refused invalid', ''],
    'a size the type does not have'              => [$apply(['desktop' => $good, 'riesig' => $tall]), 'refused invalid', 'Fassung gibt es'],
    'a size name with a path'                    => [$apply(['../orig' => $good]), 'refused invalid', 'Fassung gibt es'],
    'one file for two sizes'                     => [$apply(['desktop' => $good, 'mobile' => $good]), 'refused invalid', 'nur eine Fassung'],
    'a file that does not fit ITS size'          => [$apply(['desktop' => $good, 'mobile' => $good === '' ? '' : $tall, 'x' => '']), 'refused invalid', ''],
    'a file too small for the size it is put in' => [$apply(['desktop' => $tall]), 'refused invalid', 'Desktop: 720 × 1280, verlangt mindestens 1920 × 800'],
    'another type than the folder has'           => [$apply(['desktop' => $good], 'tile-video'), 'refused stale', 'inzwischen geändert'],
    'a folder without a video type'              => [$apply(['desktop' => $good], 'slider-video', 8), 'refused stale', 'inzwischen geändert'],
    'a folder that does not exist'               => [$apply(['desktop' => $good], 'slider-video', 99), 'refused stale', ''],
];
foreach ($cases as $label => [$work, $kind, $needle]) {
    $got = $ends($work);
    check("G. {$label}: refused", str_starts_with($got, $kind) && ($needle === '' || str_contains($got, $needle)), $got);
}
check('G. … and none stored anything or cost an upload', [$rows(), glob($site . '/data/blobs/0/*')] == $before && $waiting() === 4, (string) $waiting());
$late = $service()->apply(3, 'slider-video', "Sp\u{00e4}t\x00", ['desktop' => $good], '9999', false, 9);
check('G. the name loses its control characters', $late->getDisplayName() === 'Spät');
foreach (['beyond the film' => ['9999', 12.5], 'negative' => ['-3', 0.0], 'no number' => ['abc', null], 'infinite' => ['1e999', null]] as $label => [$posted, $want]) {
    $doc = $service()->apply(3, 'slider-video', "Sekunde {$label}", ['desktop' => $stage(3, 's.mp4', $wide, $frame(320, 180))], $posted, false, 9);
    check("G. a second {$label}: " . var_export($want, true), VideoSet::of($doc)->posterAt === $want, var_export(VideoSet::of($doc)->posterAt, true));
}
$service()->discard([$tall, $far, $raw]);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "H. The gates\n";
$saves = [
    'an uploaded'  => static fn (string $name, string $bytes, string $mime, int $folderId): Document => $upload($name, $bytes, $folderId),
    'a generated'  => static fn (string $name, string $bytes, string $mime, int $folderId): Document => $docs()->saveGenerated($bytes, $request($name, $mime, $folderId)),
];
$picture = TestJpeg::quadrants(300, 200);
foreach ($saves as $label => $put) {
    $count = count($rows());
    $got   = $ends(static fn () => $put('foto.jpg', $picture, 'image/jpeg', 4));
    check("H. {$label} picture into a slot: refused, the list named", str_contains($got, 'nimmt nur Slider-video (MP4) auf') && count($rows()) === $count, $got);
    check("H. {$label} PDF, a MOV by name, a renamed text alike", str_contains($ends(static fn () => $put('a.pdf', "%PDF-1.4\n%%EOF", 'application/pdf', 4)), 'nimmt nur') && str_contains($ends(static fn () => $put('a.mov', $wide, 'video/quicktime', 4)), 'nimmt nur')
        && str_contains($ends(static fn () => $put('a.mp4', 'text only', 'text/plain', 4)), 'keine MP4-Datei'));
    $got = $ends(static fn () => $put('klein.mp4', TestMp4::bytes(640, 360), 'video/mp4', 4));
    check("H. {$label} MP4 that fits no size: every reason", str_contains($got, 'Mobile: 640 × 360') && str_contains($got, 'Desktop: 640 × 360') && count($rows()) === $count, $got);
    $doc = $put("einzeln{$count}.mp4", TestMp4::bytes(1920, 1280, $label), 'video/mp4', 4);
    check("H. {$label} MP4 that fits: the largest size it passes, no poster", $row((int) $doc->getId())['video']['leading'] === 'desktop' && $row((int) $doc->getId())['variants'] === [] && [$doc->getWidth(), $doc->getHeight()] === [1920, 1280]);
}
$doc = $upload('kamera.mp4', TestMp4::bytes(1920, 1080, 'msnv', brand: 'MSNV'), 4);
check('H. the probe decides, not the sniffed MIME (a camera\'s brand reads as audio)', $doc->getKind() === 'video' && $doc->getMimeType() === 'video/mp4' && $doc->isDisplayVideo());

$plain = $upload('film.mp4', TestMp4::bytes(640, 360), 8);
check('H. a folder without a type takes a video as before: a plain one', !$plain->isDisplayVideo() && VideoSet::of($plain) === null && $docs()->videoMarks($plain) === []);
foreach ([6 => 'the folder itself', 7 => 'an inheriting subfolder'] as $folderId => $where) {
    foreach ($saves as $label => $put) {
        $got = $ends(static fn () => $put('film.mp4', $wide, 'video/mp4', $folderId));
        check("H. {$label} video into a list of image types ({$where}): refused, the list named", str_contains($got, 'nimmt nur Kachel (Bild) auf'), $got);
    }
    $got = $ends(static fn () => $upload('a.pdf', "%PDF-1.4\n%%EOF", $folderId));
    check("H. … and a PDF ({$where})", str_contains($got, 'nimmt nur Kachel (Bild) auf'), $got);
}
check('H. … a picture goes in as before', $upload('foto.jpg', $picture, 6)->getImage() !== []);
$move = static fn (int $id, int $folderId): string => $ends(static fn () => $docs()->move($id, $folderId));
check('H. a video moved into a list of image types: refused, plain or display', str_contains($move((int) $plain->getId(), 6), 'nimmt nur Kachel') && str_contains($move((int) $plain->getId(), 7), 'nimmt nur Kachel') && str_contains($move($fid, 6), 'nimmt nur Kachel') && $row($fid)['folder_id'] === 3);
check('H. a plain video moved into a slot: refused; into another plain folder it goes', str_contains($move((int) $plain->getId(), 3), 'nimmt nur') && $move((int) $plain->getId(), 9) === '' && $row((int) $plain->getId())['folder_id'] === 9);
check('H. a display video moved to a list without its type: refused; one that has it, and a folder without a list, take it with its files', str_contains($move($fid, 5), 'nimmt nur Other-video (MP4) auf') && $move($fid, 14) === '' && $move($fid, 8) === ''
    && $docs()->videoMarks($docs()->get($fid)) === ['type-changed' => 'Typ passt nicht zum Ordner'] && $move($fid, 3) === '' && count($blobs($fid)) === 4 && !isset($docs()->videoMarks($docs()->get($fid))['type-changed']));
$both = [$upload('foto.jpg', $picture, 14), $upload('film.mp4', TestMp4::bytes(1920, 1080, 'both'), 14)];
check('H. a list of both: the picture becomes the image type, the film the video type', [$both[0]->getProfile(), $both[1]->getProfile(), $both[1]->isDisplayVideo()] === ['kachel', 'slider-video', true]);
$got = $ends(static fn () => $upload('a.pdf', "%PDF-1.4\n%%EOF", 14));
check('H. … anything else is refused, all of it named', str_contains($got, 'nimmt nur Kachel (Bild) und Slider-video (MP4) auf'), $got);
// A video that lay there before the rule: written past the gate.
$list = $rows();
foreach ($list as &$each) {
    if ($each['id'] === (int) $plain->getId()) {
        $each['folder_id'] = 6;
    }
}
unset($each);
file_put_contents($documentsFile, json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
check('H. a video that lies in a list of image types already: new bytes under its name are refused too', str_contains($ends(static fn () => $upload('film.mp4', TestMp4::bytes(640, 362), 6, true)), 'nimmt nur Kachel') && $row((int) $plain->getId())['size_bytes'] === strlen(TestMp4::bytes(640, 360)));
$docs()->delete((int) $plain->getId());
check('H. … restored from the trash it comes back', $ends(static fn () => $docs()->restore((int) $plain->getId())) === '');
check('H. … it may leave', $move((int) $plain->getId(), 9) === '');

$folders = static fn (): FolderService => FolderService::create();
$slot    = static fn (int $id): ?string => array_key_first(SaveService::create()->folderRules()->of($id)->list?->videoTypes ?? []);
$got     = $ends(static fn () => $folders()->move(8, 3));
check('H. a folder moved below a slot: refused while a folder of its subtree holds a file, both named', str_contains($got, 'lässt sich so nicht') && str_contains($got, '«unten»') && str_contains($got, '«film.mp4»'), $got);
check('H. … below a list of image types too', str_contains($ends(static fn () => $folders()->move(8, 6)), 'lässt sich so nicht'));
check('H. … an empty folder goes below a slot', $ends(static fn () => $folders()->move(13, 3)) === '' && $slot(13) === 'slider-video');
foreach ([5 => 'another video type', 2 => 'no type at all'] as $target => $where) {
    $got = $ends(static fn () => $folders()->move(4, $target));
    check("H. … a folder of display videos does not come under {$where} by a move", str_contains($got, 'lässt sich so nicht') && str_contains($got, '«innen»') && $slot(4) === 'slider-video', $got);
}
check('H. … under the same type it does', $ends(static fn () => $folders()->move(4, 13)) === '' && !isset($docs()->videoMarks($docs()->get($sid))['type-changed']) && $ends(static fn () => $folders()->move(4, 3)) === '');
$note = $upload('notiz.pdf', "%PDF-1.4\n%%EOF", 8);
$docs()->delete((int) $note->getId());
$docs()->delete((int) $plain->getId());
$types($front, ['frei' => ['tile-video']] + $lists);
check('H. the config gives a folder a list: what lay in its trash still comes back', $slot(8) === 'tile-video' && $ends(static fn () => $docs()->restore((int) $note->getId())) === '' && $row((int) $note->getId())['deleted_at'] === null);
$types($front, $lists);
$docs()->delete($sid);
check('H. … a display video does', $ends(static fn () => $docs()->restore($sid)) === '' && $row($sid)['deleted_at'] === null);
$pic  = $docs()->saveGenerated($picture, $request('kachel.jpg', 'image/jpeg', 6));
$list = $rows();
foreach ($list as &$each) {
    if ($each['id'] === (int) $pic->getId()) {
        $each['folder_id'] = 3;
    }
}
unset($each);
file_put_contents($documentsFile, json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
$files = $blobs((int) $pic->getId());
$rebuilt = array_column(VariantRebuild::create()->run(true), null, 'id');
check('H. the rebuild leaves a picture in a video slot alone, and every video', ($rebuilt[(int) $pic->getId()]['status'] ?? '') === SaveService::REBUILD_SKIPPED && $blobs((int) $pic->getId()) === $files && !isset($rebuilt[$fid]) && count($blobs($fid)) === 4, json_encode($rebuilt[(int) $pic->getId()] ?? null));
check('H. … it can be moved out again', $move((int) $pic->getId(), 6) === '');

// ═══════════════════════════════════════════════════════════════════════════════════
echo "I. Rights\n";
$docs()->grant('folder', 3, 'user', '7', 'write', 9);
$mine = $stage(3, 'von-chef.mp4', $wide);
$as(7, 'editor');
check('I. an editor with `write` stores a video of his own', $ends(static function () use ($service, $stage, $wide, &$own): void { $own = $service()->apply(3, 'slider-video', 'Vom Redaktor', ['desktop' => $stage(3, 'r.mp4', $wide)], null, false, 7); }) === '' && $row((int) $own->getId())['owner_id'] === 7);
check('I. … another person\'s upload reads as unknown', str_starts_with($ends(static fn () => $service()->apply(3, 'slider-video', 'Fremd', ['desktop' => $mine], null, false, 7)), 'ChunkUploadException 404') && str_starts_with($ends(static fn () => $service()->state(3, [$mine])), 'ChunkUploadException 404'));
$service()->discard([$mine]);
check('I. … and discard does not remove it', $waiting() === 1);
$chunk7 = $stage(3, 'r2.mp4', TestMp4::bytes(1920, 1080, 'seven'));
check('I. … overwriting a video he may not manage: not found', str_starts_with($ends(static fn () => $service()->apply(3, 'slider-video', 'Hero 2.1', ['desktop' => $chunk7], null, true, 7)), 'NotFoundException') && $blob($fid, 'orig.mp4') === $film3);
check('I. … nor change, nor read its window, nor its poster', str_starts_with($ends(static fn () => $service()->applyTo($fid, 'slider-video', ['desktop' => $chunk7], $seen($fid))), 'NotFoundException') && str_starts_with($ends(static fn () => $service()->stateOf($fid)), 'NotFoundException') && str_starts_with($ends(static fn () => $service()->poster($fid, 'desktop', $frame(960, 500), 1, $seen($fid))), 'NotFoundException'));
check('I. … his own he changes', $ends(static fn () => $service()->applyTo((int) $own->getId(), 'slider-video', ['desktop' => $chunk7], $seen((int) $own->getId()), null, null, 7)) === '');
$wait7 = $stage(3, 'r3.mp4', $wide);
$as(9, 'superUser');
$docs()->revoke('folder', 3, 'user', '7');
$as(7, 'editor');
check('I. the right taken away between upload and «Übernehmen»: not found, nothing stored', str_starts_with($ends(static fn () => $service()->apply(3, 'slider-video', 'Zu spät', ['desktop' => $wait7], null, false, 7)), 'NotFoundException') && array_search('Zu spät', array_column($rows(), 'display_name'), true) === false);
check('I. without `write` no window and no upload', str_starts_with($ends(static fn () => $service()->state(3, [])), 'NotFoundException') && str_starts_with($ends(static fn () => ChunkedUploadService::create()->begin(3, 'x.mp4', 5)), 'NotFoundException'));
$as(9, 'superUser');
removeTree($site . '/data/dms/chunks');

$vault = $service()->apply(10, 'slider-video', 'Tresor', ['desktop' => $stage(10, 't.mp4', $wide)], null, false, 9);
$vid   = (int) $vault->getId();
check('I. a sealed video keeps its bytes: neither changed nor overwritten', str_starts_with($ends(static fn () => $service()->stateOf($vid)), 'refused invalid') && str_contains($ends(static fn () => $service()->apply(10, 'slider-video', 'Tresor', ['desktop' => $stage(10, 't2.mp4', $film3)], null, true, 9)), 'versiegeltes') && $blob($vid, 'orig.mp4') === $wide);
$list = $rows();
foreach ($list as &$each) {
    if ($each['id'] === $fid) {
        $each['retention_until'] = '2099-12-31';
    }
}
unset($each);
file_put_contents($documentsFile, json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
check('I. one under retention alike', str_contains($ends(static fn () => $service()->applyTo($fid, 'slider-video', ['desktop' => 'stored:desktop'], $seen($fid))), '2099-12-31') && str_contains($ends(static fn () => $service()->apply(3, 'slider-video', 'Hero 2.1', ['desktop' => $stage(3, 'n.mp4', $wide)], null, true, 9)), '2099-12-31') && $blob($fid, 'orig.mp4') === $film3);
removeTree($site . '/data/dms/chunks');

// ═══════════════════════════════════════════════════════════════════════════════════
echo "J. Another type\n";
$walk = $service()->apply(13, 'slider-video', 'Wanderer', ['desktop' => $stage(13, 'w.mp4', $wide, $frame(960, 540)), 'mobile' => $stage(13, 'wm.mp4', $phone, $frame(360, 640))], 2, false, 9);
$wid  = (int) $walk->getId();
$was  = $row($wid);
$types($front, ['slot/leer' => ['other-video']] + $lists);
check('J. the config gives the folder another type: files, rows and type stay, the mark says so', $row($wid) === $was && $docs()->videoMarks($docs()->get($wid)) === ['type-changed' => 'Typ passt nicht zum Ordner']);
check('J. … a window of the old type and a poster for it are refused', str_starts_with($ends(static fn () => $service()->applyTo($wid, 'slider-video', ['desktop' => 'stored:desktop'], $seen($wid))), 'refused stale') && str_starts_with($ends(static fn () => $service()->poster($wid, 'desktop', $frame(960, 540), 1, $seen($wid))), 'refused invalid'));
$state = $service()->stateOf($wid);
check('J. the window offers the stored files for the new sizes they pass', $state['type']->name === 'other-video' && $state['assigned'] == ['wide' => 'stored:desktop', 'small' => 'stored:mobile'], json_encode($state['assigned']));
$service()->applyTo($wid, 'other-video', $state['assigned'], $state['seenAt'], null, null, 9);
$r = $row($wid);
check('J. applied: the blobs carry the new names, the posters and previews with them', $blobs($wid) === ['m.jpg', 'orig.mp4', 'poster-small.jpg', 'poster-wide.jpg', 's.jpg', 'small.mp4'] && $blob($wid, 'small.mp4') === $phone && $r['video']['leading'] === 'wide' && $r['video']['names'] == ['wide' => 'w.mp4', 'small' => 'wm.mp4'] && $r['profile'] === 'other-video' && $r['video']['posterAt'] == 2, json_encode($blobs($wid)));
check('J. … no mark', $docs()->videoMarks($docs()->get($wid)) === []);
check('J. a stored file must pass the size it changes to', str_contains($ends(static fn () => $service()->applyTo($wid, 'other-video', ['small' => 'stored:wide', 'wide' => 'stored:small'], $seen($wid))), 'Wide: 720 × 1280'));

// Two stored sizes exchange their files.
$three = ['slot/leer' => ['drei-video']] + $lists;
$types(['drei-video' => ['fit' => 'contain', 'a' => ['w' => 100, 'h' => 100], 'b' => ['w' => 100, 'h' => 100, 'media' => '(hover)'], 'c' => ['w' => 100, 'h' => 100, 'media' => '(max-width: 9px)']]] + $front, $three);
$sized = [];
foreach (['a' => 900, 'b' => 300, 'c' => 200] as $size => $w) {
    $sized[$size] = $stage(13, "{$size}.mp4", TestMp4::bytes($w, $w, $size), $frame($w, $w, intdiv($w, 4)));
}
$swap = $service()->apply(13, 'drei-video', 'Tausch', $sized, 1, false, 9);
$tid  = (int) $swap->getId();
$sums = array_map(static fn (array $v): string => $v['sum'], $row($tid)['variants']);
$service()->applyTo($tid, 'drei-video', ['a' => 'stored:a', 'b' => 'stored:c', 'c' => 'stored:b'], $seen($tid));
$r = $row($tid);
check('J. two sizes exchange their files, posters and names', $blob($tid, 'b.mp4') === TestMp4::bytes(200, 200, 'c') && $blob($tid, 'c.mp4') === TestMp4::bytes(300, 300, 'b') && [$r['variants']['b']['w'], $r['variants']['c']['w']] === [200, 300]
    && $sums['poster-b'] !== $sums['poster-c'] && [$r['variants']['poster-b']['sum'], $r['variants']['poster-c']['sum']] === [$sums['poster-c'], $sums['poster-b']]
    && $r['video']['names'] == ['a' => 'a.mp4', 'b' => 'c.mp4', 'c' => 'b.mp4'] && substr(hash('sha256', $blob($tid, 'poster-b.jpg')), 0, 8) === $sums['poster-c'] && array_filter($blobs($tid), static fn (string $b): bool => str_starts_with($b, '_')) === [], json_encode($blobs($tid)));
$service()->applyTo($tid, 'drei-video', ['a' => 'stored:b', 'b' => 'stored:a'], $seen($tid));
check('J. the original may fill another size: it stays the original', $row($tid)['video']['leading'] === 'b' && $blob($tid, 'orig.mp4') === TestMp4::bytes(900, 900, 'a') && $blobs($tid) === ['a.mp4', 'm.jpg', 'orig.mp4', 'poster-a.jpg', 'poster-b.jpg', 's.jpg'] && $blob($tid, 'a.mp4') === TestMp4::bytes(200, 200, 'c'), json_encode($blobs($tid)));

// The config changes under stored videos.
$types(['drei-video' => ['fit' => 'contain', 'a' => ['w' => 5000, 'h' => 5000], 'neu' => ['w' => 100, 'h' => 100, 'media' => '(hover)']]] + $front, $three);
check('J. a size grew, one came, the leading one\'s went: marks, nothing lost', $docs()->videoMarks($docs()->get($tid)) === ['missing' => 'Grösse Neu fehlt', 'smaller' => 'Kleiner als Videotyp'] && count($blobs($tid)) === 6, json_encode($docs()->videoMarks($docs()->get($tid))));
$state = $service()->stateOf($tid);
check('J. … a file keeps its size though it grew; the original is offered for the new one', $state['assigned'] == ['a' => 'stored:a', 'neu' => 'stored:b'], json_encode($state['assigned']));
$service()->applyTo($tid, 'drei-video', $state['assigned'], $state['seenAt']);
check('J. … applied', $row($tid)['video']['leading'] === 'neu' && $blobs($tid) === ['a.mp4', 'm.jpg', 'orig.mp4', 'poster-a.jpg', 'poster-neu.jpg', 's.jpg'], json_encode($blobs($tid)));
$types(['drei-video' => ['fit' => 'contain', 'gross' => ['w' => 2000, 'h' => 2000]]] + $front, $three);
check('J. the leading file fits nowhere any more and nothing new is there: refused, not removed', str_contains($ends(static fn () => $service()->applyTo($tid, 'drei-video', ['gross' => 'stored:neu'], $seen($tid))), 'Gross: 900 × 900'));
$big = TestMp4::bytes(2000, 2000, 'big');
$service()->applyTo($tid, 'drei-video', ['gross' => $stage(13, 'gross.mp4', $big)], $seen($tid));
check('J. … a new file takes its place as the original', $row($tid)['video']['leading'] === 'gross' && $blob($tid, 'orig.mp4') === $big && $blobs($tid) === ['orig.mp4'], json_encode($blobs($tid)));
$types(['slider-video' => $slider], $three);
check('J. the type gone from the config, the parent\'s list holds: the mark, the files stay; the window offers that one', $docs()->videoMarks($docs()->get($tid)) === ['type-changed' => 'Typ passt nicht zum Ordner'] && $service()->stateOf($tid)['type']->name === 'slider-video' && $blob($tid, 'orig.mp4') === $big);
$types($front, $lists);

// Several types speak for one film: a person decides.
$names = static fn (array $state): array => array_map(static fn (VideoType $t): string => $t->name, $state['types']);
$one   = $stage(15, 'quer.mp4', $wide);
$state = $service()->state(15, [$one]);
check('J. a film two types take equally well: both are candidates, the first of the list is shown', $names($state) === ['slider-video', 'other-video'] && $state['type']->name === 'slider-video' && $state['assigned'] === ['desktop' => $one], json_encode($names($state)));
$state = $service()->state(15, [$one], 'other-video');
check('J. … asked with the other one: its sizes and proposals', $names($state) === ['slider-video', 'other-video'] && $state['type']->name === 'other-video' && $state['assigned'] === ['wide' => $one] && array_keys($state['files'][$one]['fits']) === ['wide', 'small']);
check('J. … a type the list does not have is refused', str_starts_with($ends(static fn () => $service()->state(15, [$one], 'tile-video')), 'refused stale') && str_starts_with($ends(static fn () => $service()->apply(15, 'tile-video', 'X', ['t550' => $one])), 'refused stale'));
$tall = $stage(15, 'hoch.mp4', $phone);
$state = $service()->state(15, [$tall, $one]);
check('J. an upright film beside it: the type with a size for each orientation is the only one', $names($state) === ['slider-video'] && $state['assigned'] == ['desktop' => $one, 'mobile' => $tall], json_encode($names($state)));
$tiny = $stage(15, 'klein.mp4', TestMp4::bytes(200, 100));
check('J. a film no type takes: all of the list, so its reasons can be read', $names($service()->state(15, [$tiny])) === ['slider-video', 'other-video']);
$pick = (int) $service()->apply(15, 'other-video', 'Gewählt', ['wide' => $one], null, false, 9)->getId();
check('J. the chosen type is stored, and then the video keeps it: one candidate, no mark for the type', $row($pick)['profile'] === 'other-video' && $names($service()->stateOf($pick, [$tall])) === ['other-video'] && !isset($docs()->videoMarks($docs()->get($pick))['type-changed']));
$service()->discard([$tall, $tiny]);
$byName = $service()->store(15, 'Import gewählt', ['wide' => $temp('g.mp4', $wide)]);
check('J. store() takes the type that has every size named', $byName->getProfile() === 'other-video' && str_contains($ends(static fn () => $service()->store(15, 'Import falsch', ['wide' => $temp('g.mp4', $wide), 'mobile' => $temp('h.mp4', $phone)])), 'gibt es im Videotyp nicht'));

VideoTypesActivity::$seen = [];
$files  = ['desktop' => $temp('import-w.mp4', $wide), 'mobile' => $temp('import-m.mp4', $phone)];
$import = $service()->store(3, 'Import', $files, ['desktop' => (string) $frame(960, 540)->bytes(), 'mobile' => 'no picture'], 4.0, 9);
$iid    = (int) $import->getId();
check('J. store() for trusted code: the same record, source `generated`, a bad frame only costs its poster', $row($iid)['source'] === 'generated' && $row($iid)['video']['posterAt'] == 4 && $blobs($iid) === ['m.jpg', 'mobile.mp4', 'orig.mp4', 'poster-desktop.jpg', 's.jpg'] && !is_file($files['desktop']->tmpPath) && VideoTypesActivity::$seen === ["document.generated:{$iid}"], json_encode($blobs($iid)));
check('J. … it judges and asks for the overwrite like the window', str_starts_with($ends(static fn () => $service()->store(3, 'Import', ['desktop' => $temp('x.mp4', $wide)])), 'refused conflict') && str_starts_with($ends(static fn () => $service()->store(3, 'Neu', ['desktop' => $temp('x.mp4', $phone)])), 'refused invalid')
    && str_starts_with($ends(static fn () => $service()->store(3, 'Neu', [])), 'refused invalid') && str_starts_with($ends(static fn () => $service()->store(8 + 1, 'Neu', ['mobile' => $temp('x.mp4', $phone)])), 'refused invalid'));

// A write that fails half-way.
$failing = new class(new LocalBlobStorage()) implements BlobStorage {
    public function __construct(private LocalBlobStorage $real) {}
    public function put(int $id, string $variant, string $ext, string $bytes): void { $this->real->put($id, $variant, $ext, $bytes); }
    public function putFile(int $id, string $variant, string $ext, string $sourcePath, bool $isUpload = true): void
    {
        if ($variant === 'mobile') {
            throw new \RuntimeException('disk full');
        }
        $this->real->putFile($id, $variant, $ext, $sourcePath, $isUpload);
    }
    public function get(int $id, string $variant, string $ext): ?string { return $this->real->get($id, $variant, $ext); }
    public function path(int $id, string $variant, string $ext): ?string { return $this->real->path($id, $variant, $ext); }
    public function exists(int $id, string $variant, string $ext): bool { return $this->real->exists($id, $variant, $ext); }
    public function size(int $id, string $variant, string $ext): ?int { return $this->real->size($id, $variant, $ext); }
    public function deleteVariant(int $id, string $variant, string $ext): void { $this->real->deleteVariant($id, $variant, $ext); }
    public function delete(int $id): void { $this->real->delete($id); }
};
$broken = new SaveService($failing, DI::getUnifiedEntityManager(), ImageProfileRegistry::fromConfig(), GdImageProcessor::fromConfig());
$one    = VideoFile::of($temp('b-w.mp4', $wide), \Z77\Module\Dms\Videos\Mp4Probe::probe($base . '/in/' . $n . '.tmp'));
$twoF   = VideoFile::of($temp('b-m.mp4', $phone), \Z77\Module\Dms\Videos\Mp4Probe::probe($base . '/in/' . $n . '.tmp'));
$count  = count($rows());
$dirs   = glob($site . '/data/blobs/0/*');
$got    = $ends(static fn () => $broken->saveVideoSet(VideoType::fromConfig('slider-video', $slider), ['desktop' => $one, 'mobile' => $twoF], $request('b.mp4', 'video/mp4', 3)));
check('J. a write that fails half-way: no document, no files, the uploads are back where they waited', str_contains($got, 'disk full') && count($rows()) === $count && glob($site . '/data/blobs/0/*') === $dirs && file_get_contents($one->path) === $wide && file_get_contents($twoF->path) === $phone, $got);

$docs()->delete($iid);
check('J. deleted: the static copies go', !is_file("{$site}/public/media/front/slot/import.mp4") && !is_file("{$site}/public/media/front/slot/import.mobile.mp4"));
$docs()->purge($iid);
check('J. purged: record and every file', $row($iid) === [] && $blobs($iid) === []);
$log = is_file($base . '/php.log') ? (string) file_get_contents($base . '/php.log') : '';
// The media guard announces its own .htaccess; everything else is a finding.
$log = implode("\n", array_filter(explode("\n", $log), static fn (string $line): bool => trim($line) !== '' && !str_contains($line, 'media guard written')));
check('J. nothing else was written to the PHP error log', $log === '', substr($log, 0, 500));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
