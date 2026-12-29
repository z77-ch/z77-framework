<?php

/**
 * The folder is the key: which image and video types a folder allows (documents.md
 * DMS-FOLDER-KEY-001, folder-key-bauplan §2, §3.1, stage 1). What is load-bearing:
 *
 *   (A) the config: names resolve to the definitions of their partition; every violation throws at
 *       load with its key named (path syntax, list shape, a name unknown, doubled, reserved, legacy
 *       or defined in both files); no file = no folder has a list;
 *   (B) the resolver: the owner's example word for word, `*` = exactly one level, the literal beats
 *       `*` from the left whatever the order of the config, an own match beats an inherited one, a
 *       list replaces and never merges;
 *   (C) the type of a file among a list: a picture by orientation, nearest aspect, list order; the
 *       files of a video by orientation, then by how many a type takes; what still ties are candidates.
 *
 * Stage 2, through the real services on a temp installation (file persistence, no database):
 *
 *   (D) the folder's rule: the list by the slug path, inherited; without one the legacy profile, never
 *       a type's name; the listing of stored names a config entry is missing for (check, rebuild);
 *   (E) every byte path asks the list: the type by shape, everything else refused with nothing stored;
 *       without a list all of it is taken; the record `transparent`;
 *   (F) one document moved, restored; the type it has stays while the list has it; one slug across
 *       pictures and films;
 *   (G) a folder renamed or moved: refused where a folder with documents would get another list,
 *       named; free when empty or when the list stays the same.
 *
 * (A)–(C) are offline.
 *
 * Run: php tests/run.php dms-folder-types
 */

$repo = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($repo . '/vendor/autoload.php')) {
    fwrite(STDERR, "dms-folder-types: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $repo . '/vendor/autoload.php';
require_once $repo . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
require __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/TestJpeg.php';
require_once __DIR__ . '/support/TestMp4.php';

use Z77\Core\Config\Config;
use Z77\Core\DI;
use Z77\Module\Dms\Entities\Document;
use Z77\Module\Dms\Images\ImageProfile;
use Z77\Module\Dms\Images\ImageProfileRegistry;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Module\Dms\Services\FolderService;
use Z77\Module\Dms\Services\SaveRequest;
use Z77\Module\Dms\Services\UploadService;
use Z77\Module\Dms\Services\VariantRebuild;
use Z77\Module\Dms\Types\FolderRule;
use Z77\Module\Dms\Types\FolderRules;
use Z77\Module\Dms\Types\FolderTypeList;
use Z77\Module\Dms\Types\FolderTypeRegistry;
use Z77\Module\Dms\Videos\VideoInfo;
use Z77\Module\Dms\Videos\VideoRefusal;
use Z77\Module\Dms\Videos\VideoType;
use Z77\Module\Dms\Videos\VideoTypeRegistry;
use Z77\Shared\ValueObjects\UploadedFile;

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

/** The names of a list, image types first; null = no list. */
function names(?FolderTypeList $list): ?array
{
    return $list === null ? null : [...array_keys($list->imageTypes), ...array_keys($list->videoTypes)];
}

/** The project's configs as the DMS reads them: configName => array. Missing = the file does not exist. */
$configs = new class {
    /** @var array<string, mixed> */
    public array $files = [];

    /** @var list<string> */
    public array $read = [];

    public function getArrayConfig(string $configName, ?string $nameSpace = 'ROOT', bool $throwError = true, bool $mutable = false, bool $cachePersist = true): Config
    {
        $this->read[] = $configName;

        return new Config($this->files[$configName] ?? []);
    }
};
DI::getInstance(true)->set('ConfigManager', static fn () => $configs, true);

$images = [
    'kachel-hoch' => ['format' => 'webp', 't550' => ['w' => 550, 'h' => 800], 't1100' => ['w' => 1100, 'h' => 1600]],
    'kachel-quer' => ['format' => 'webp', 't800' => ['w' => 800, 'h' => 550], 't1600' => ['w' => 1600, 'h' => 1100]],
    'projektbild' => ['format' => 'webp', 'g1300' => ['w' => 1300], 'g3300' => ['w' => 3300]],
    'inhaltsbild' => ['format' => 'jpg', 'i800' => ['w' => 800]],
    'shopbild'    => ['format' => 'webp', 's600' => ['w' => 600, 'h' => 600]],
    'alt'         => ['breit' => ['w' => 1200]],
    'default'     => ['format' => 'webp', 'd800' => ['w' => 800]],
];
$videos = [
    'kachel-video' => ['fit' => 'cover', 't550' => ['w' => 550, 'h' => 800], 't1100' => ['w' => 1100, 'h' => 1600, 'media' => '(min-resolution: 1.5dppx)']],
    'projektvideo' => ['p1920' => ['w' => 1920, 'h' => 1080]],
    'shopvideo'    => ['s1080' => ['w' => 1080, 'h' => 1080]],
];
$configs->files['App/Config/imageProfilesConfig'] = ['front' => $images, 'back' => ['nur-back' => ['format' => 'webp', 'x' => ['w' => 10]]]];
$configs->files['App/Config/videoTypesConfig']    = ['front' => $videos];

$load = static function (mixed $front) use ($configs): FolderTypeRegistry {
    $configs->files['App/Config/folderTypesConfig'] = ['front' => $front];

    return FolderTypeRegistry::fromConfig();
};

/** The owner's example, confirmed 2026-12-29, word for word. */
$example = [
    'front' => [
        'projekte/*/kachel' => ['kachel-hoch', 'kachel-quer', 'kachel-video'],
        'projekte/*/bilder' => ['projektbild', 'projektvideo'],
        'inhalte/*'         => ['inhaltsbild'],
        'inhalte/shop'      => ['shopbild', 'shopvideo'],
    ],
];

// ═══════════════════════════════════════════════════════════════════════════════════
echo "A. The config\n";

check('A. no file: no folder has a list', FolderTypeRegistry::fromConfig()->listFor('front', ['projekte']) === null);
check('A. no file: the definition files are not even read', $configs->read === ['App/Config/folderTypesConfig'], implode(', ', $configs->read));

$list = $load($example['front'])->listFor('front', ['projekte', 'haus-am-see', 'kachel']);
check('A. a name resolves to its definition, image and video apart', $list !== null
    && $list->imageTypes['kachel-hoch'] instanceof ImageProfile && $list->imageTypes['kachel-hoch']->isImageType()
    && $list->videoTypes['kachel-video'] instanceof VideoType && count($list->videoTypes['kachel-video']->sizes) === 2);
check('A. the list names the entry it comes from', $list?->path === 'projekte/*/kachel');
check('A. has() knows image and video types of the list and nothing else', $list?->has('kachel-quer') === true && $list->has('kachel-video') && !$list->has('projektbild'));
check('A. an empty partition is no error', $load([])->listFor('front', ['a']) === null);
check('A. a folder named by a number (PHP makes the key an integer)', names($load(['2026' => ['shopbild']])->listFor('front', ['2026'])) === ['shopbild']);

$one = ['shopbild'];
$bad = [
    'a partition that is no array'     => ['shopbild', "partition 'front' must be an array"],
    'an empty path'                    => [['' => $one], 'empty segment'],
    'a slash in front'                 => [['/inhalte' => $one], "path '/inhalte' has an empty segment"],
    'a slash at the end'               => [['inhalte/' => $one], 'empty segment'],
    'a doubled slash'                  => [['inhalte//shop' => $one], 'empty segment'],
    '`**`'                             => [['inhalte/**' => $one], "'**' is neither"],
    'a partial placeholder'            => [['inhalte/shop-*' => $one], "'shop-*' is neither"],
    'a capital letter'                 => [['Inhalte' => $one], "'Inhalte' is neither"],
    'an underscore'                    => [['in_halte' => $one], "'in_halte' is neither"],
    'an umlaut'                        => [['möbel' => $one], "'möbel' is neither"],
    'a leading hyphen'                 => [['-inhalte' => $one], "'-inhalte' is neither"],
    'a space'                          => [['inhalte /shop' => $one], "'inhalte ' is neither"],
    'a line break at the end'          => [["inhalte\n" => $one], 'is neither'],
    'an empty list'                    => [['inhalte' => []], 'at least one name'],
    'a name without a list'            => [['inhalte' => 'shopbild'], 'as a list'],
    'an array with keys'               => [['inhalte' => ['types' => $one]], 'as a list'],
    'a list without a path'            => [[$one[0]], "path '0' must name its types as a list"],
    'a name that is no string'         => [['inhalte' => ['shopbild', 7]], 'by a string, got int'],
    'a name twice'                     => [['inhalte' => ['shopbild', 'shopvideo', 'shopbild']], "'shopbild' is named twice"],
    'an unknown name'                  => [['inhalte' => ['shopbld']], "'shopbld' is neither an image type"],
    'an empty name'                    => [['inhalte' => ['']], "'' is neither an image type"],
    'a type of another partition'      => [['inhalte' => ['nur-back']], "'nur-back' is neither an image type"],
    'a legacy profile'                 => [['inhalte' => ['alt']], "without 'format'"],
    '`default`, although it has format' => [['inhalte' => ['default']], "'default' is a reserved"],
    '`admin`'                          => [['inhalte' => ['admin']], "'admin' is a reserved"],
];
foreach ($bad as $label => [$front, $needle]) {
    $message = refusal(static fn () => $load($front));
    check("A. {$label} throws, the key named", str_starts_with($message, 'folderTypesConfig') && str_contains($message, $needle) && str_contains($message, 'front'), $message);
}

$configs->files['App/Config/videoTypesConfig'] = ['front' => ['shopbild' => $videos['shopvideo']]];
$message = refusal(static fn () => $load(['inhalte' => ['shopbild']]));
check('A. a name in both definition files throws at load', str_contains($message, "'shopbild' is already an image profile"), $message);
$configs->files['App/Config/videoTypesConfig'] = ['front' => $videos];
$message = refusal(static fn () => FolderTypeRegistry::fromConfig(
    new ImageProfileRegistry(['front' => ['doppelt' => ImageProfile::fromConfig('doppelt', $images['shopbild'])]]),
    new VideoTypeRegistry(['front' => ['doppelt' => VideoType::fromConfig('doppelt', $videos['shopvideo'])]]),
));
check('A. registries handed in are used, not the project\'s files', str_contains($message, "'shopbild' is neither"), $message);
$configs->files['App/Config/folderTypesConfig'] = ['front' => ['inhalte' => ['doppelt']]];
$message = refusal(static fn () => FolderTypeRegistry::fromConfig(
    new ImageProfileRegistry(['front' => ['doppelt' => ImageProfile::fromConfig('doppelt', $images['shopbild'])]]),
    new VideoTypeRegistry(['front' => ['doppelt' => VideoType::fromConfig('doppelt', $videos['shopvideo'])]]),
));
check('A. a name in both registries handed in throws too', str_contains($message, "'doppelt' is defined twice"), $message);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "\nB. The resolver\n";

$configs->files['App/Config/folderTypesConfig'] = $example;
$registry = FolderTypeRegistry::fromConfig();
$expected = [
    'projekte/haus-am-see/kachel'        => ['kachel-hoch', 'kachel-quer', 'kachel-video'],
    'projekte/haus-am-see/bilder'        => ['projektbild', 'projektvideo'],
    'projekte/haus-am-see/bilder/aussen' => ['projektbild', 'projektvideo'],
    'projekte/haus-am-see'               => null,
    'projekte'                           => null,
    'inhalte/news'                       => ['inhaltsbild'],
    'inhalte/news/2026'                  => ['inhaltsbild'],
    'inhalte/shop'                       => ['shopbild', 'shopvideo'],
    'inhalte/shop/taschen'               => ['shopbild', 'shopvideo'],
    'inhalte'                            => null,
];
foreach ($expected as $path => $types) {
    $got = names($registry->listFor('front', explode('/', $path)));
    check("B. the owner's example: {$path} → " . ($types === null ? 'no list' : implode(', ', $types)), $got === $types, json_encode($got));
}
check('B. the partition itself has no list', $registry->listFor('front', []) === null);
check('B. another partition does not see the entries', $registry->listFor('back', ['inhalte', 'shop']) === null);
check('B. an inherited list names the ancestor\'s entry', $registry->listFor('front', ['inhalte', 'shop', 'taschen'])?->path === 'inhalte/shop');
check('B. `*` is one level, not two', $registry->listFor('front', ['projekte', 'a', 'b', 'kachel']) === null);
check('B. `*` is one level, not none', $registry->listFor('front', ['projekte', 'kachel']) === null);

/** The entry that decides, asked with the entries in both orders of the config; 'order!' when they differ. */
$decides = static function (array $paths, string $folder) use ($load): ?string {
    $ask = static fn (array $entries): ?string => $load(array_fill_keys($entries, ['shopbild']))->listFor('front', explode('/', $folder))?->path;
    $got = $ask($paths);

    return $got === $ask(array_reverse($paths)) ? $got : 'order!';
};
foreach ([
    'the literal beats `*`'                                   => [['a/*', 'a/b'], 'a/b', 'a/b'],
    'the first difference from the left decides'              => [['*/b/c', 'a/*/*'], 'a/b/c', 'a/*/*'],
    'equal on the left, the next difference decides'          => [['a/*/c', 'a/b/*'], 'a/b/c', 'a/b/*'],
    'only a matching literal counts'                          => [['a/x', 'a/*'], 'a/b', 'a/*'],
    'three candidates'                                        => [['*/*', '*/b', 'a/*'], 'a/b', 'a/*'],
    'an own match with `*` beats an inherited literal'        => [['a/b', '*/*/*'], 'a/b/c', '*/*/*'],
    'the nearest ancestor is inherited, not the top one'      => [['a', 'a/b'], 'a/b/c/d', 'a/b'],
    'precedence holds for the inherited entry too'            => [['a/*', 'a/b'], 'a/b/c', 'a/b'],
    'a deeper entry does not reach up'                        => [['a/b/c'], 'a/b', null],
    '`*` alone is every folder of the first level'            => [['*'], 'a', '*'],
] as $label => [$paths, $folder, $want]) {
    $got = $decides($paths, $folder);
    check("B. {$label}", $got === $want, var_export($got, true));
}
$registry = $load(['a' => ['shopbild', 'shopvideo'], 'a/b' => ['projektbild']]);
check('B. a list replaces the inherited one, never merges', names($registry->listFor('front', ['a', 'b'])) === ['projektbild'] && names($registry->listFor('front', ['a', 'c'])) === ['shopbild', 'shopvideo']);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "\nC. The type of a file\n";

/** @param array<string, array{int, int}|null> $types name => largest size, null = width only */
$pictures = static fn (array $types): FolderTypeList => new FolderTypeList('x', array_map(
    static fn (string $name, ?array $size): ImageProfile => ImageProfile::fromConfig($name, ['format' => 'webp', 'a' => $size === null ? ['w' => 1000] : ['w' => $size[0], 'h' => $size[1]]]),
    array_keys($types),
    $types,
));
$hoch = [550, 800];
$quer = [800, 550];
foreach ([
    'an upright picture → the upright type'                       => [['hoch' => $hoch, 'quer' => $quer], [3000, 4500], 'hoch'],
    'a landscape picture → the landscape type'                    => [['hoch' => $hoch, 'quer' => $quer], [4500, 3000], 'quer'],
    'a square picture between mirrored types → the earlier name'  => [['hoch' => $hoch, 'quer' => $quer], [2000, 2000], 'hoch'],
    'the same, the other order'                                   => [['quer' => $quer, 'hoch' => $hoch], [2000, 2000], 'quer'],
    'a square picture → the square type'                          => [['hoch' => $hoch, 'quadrat' => [600, 600]], [2000, 2000], 'quadrat'],
    'orientation before aspect: barely upright, a square beside'  => [['quadrat' => [600, 600], 'hoch' => $hoch], [1990, 2000], 'hoch'],
    'same orientation: the nearest aspect'                        => [['breit' => [1600, 900], 'foto' => [1500, 1000]], [4000, 3000], 'foto'],
    'the same, the wide picture'                                  => [['foto' => [1500, 1000], 'breit' => [1600, 900]], [4000, 2000], 'breit'],
    'equal aspects → the earlier name'                            => [['eins' => [1500, 1000], 'zwei' => [3000, 2000]], [4000, 3000], 'eins'],
    'a fixed type of the orientation beats a free one'            => [['frei' => null, 'quer' => $quer], [4500, 3000], 'quer'],
    'no fixed type of the orientation → the free one'             => [['quer' => $quer, 'frei' => null], [3000, 4500], 'frei'],
    'two free types → the earlier name'                           => [['frei-a' => null, 'frei-b' => null], [3000, 4500], 'frei-a'],
    'neither orientation nor a free type → the nearest aspect'    => [['breit' => [1600, 900], 'foto' => [1500, 1000]], [3000, 4500], 'foto'],
    'one type takes every shape'                                  => [['quer' => $quer], [100, 9000], 'quer'],
] as $label => [$types, [$w, $h], $want]) {
    $got = $pictures($types)->imageTypeFor($w, $h)?->name;
    check("C. {$label}", $got === $want, var_export($got, true));
}
check('C. a picture without dimensions is a caller\'s error', str_contains(refusal(static fn () => $pictures(['hoch' => $hoch])->imageTypeFor(0, 10)), 'positive dimensions'));

$film  = static fn (int $w, int $h): VideoInfo => VideoInfo::accepted($w, $h, $w, $h, 0, 4.0, 'avc1', 100, 41, []);
$clips = static fn (array $types): FolderTypeList => new FolderTypeList('x', array_map(static fn (string $name): VideoType => VideoType::fromConfig($name, $types[$name]), array_keys($types)));
$tile  = $videos['kachel-video'];
$wide  = $videos['projektvideo'];
$tall  = ['fit' => 'cover', 't1100' => ['w' => 1100, 'h' => 1600]];
$flat  = ['fit' => 'cover', 'q1600' => ['w' => 1600, 'h' => 900]];
foreach ([
    'the type whose size the file passes'            => [['kachel' => $tile, 'projekt' => $wide], [$film(1920, 1080)], 'projekt', ['kachel' => ['fit' => null] + $tile]],
    'the type that takes the most files'             => [['projekt' => $wide, 'kachel' => $tile], ['a' => $film(1100, 1600), 'b' => $film(550, 800)], 'kachel', []],
    'a tie → the earlier name'                       => [['eins' => $wide, 'zwei' => $wide], [$film(1920, 1080)], 'eins', []],
    'a file too small for every size → none'         => [['kachel' => $tile, 'projekt' => $wide], [$film(320, 180)], null, []],
    'a refused file → none'                          => [['kachel' => $tile], [VideoInfo::refused(VideoRefusal::Codec, 'hvc1', 'hvc1')], null, []],
    'no file → none'                                 => [['kachel' => $tile], [], null, []],
    // With `cover` the large landscape film passes the upright size as well.
    'orientation first: a large landscape film'      => [['hoch' => $tall, 'quer' => $flat], [$film(3840, 2160)], 'quer', []],
    'the same, the other order'                      => [['quer' => $flat, 'hoch' => $tall], [$film(3840, 2160)], 'quer', []],
    'a large upright film'                           => [['quer' => $flat, 'hoch' => $tall], [$film(2160, 3840)], 'hoch', []],
    'orientation before the number of files'         => [['zwei' => $tall + ['klein' => ['w' => 200, 'h' => 300, 'media' => '(hover)']], 'quer' => $flat], [$film(3840, 2160), $film(1920, 1080)], 'quer', []],
    'no size of its orientation: the one it passes'  => [['hoch' => $tall], [$film(3840, 2160)], 'hoch', []],
] as $label => [$types, $files, $want, $replace]) {
    $got = $clips(array_replace($types, $replace))->videoTypeFor($files)?->name;
    check("C. {$label}", $got === $want, var_export($got, true));
}

$candidates = static fn (array $types, array $files): array => array_map(static fn (VideoType $t): string => $t->name, $clips($types)->videoTypesFor($files));
check('C. the candidates: one where the orientation decides, all that tie in the order of the list, none for a film nothing takes',
    $candidates(['hoch' => $tall, 'quer' => $flat], [$film(3840, 2160)]) === ['quer'] && $candidates(['zwei' => $flat, 'hoch' => $tall, 'eins' => $flat], [$film(3840, 2160)]) === ['zwei', 'eins'] && $candidates(['hoch' => $tall], [$film(10, 10)]) === []);
$configs->files['App/Config/folderTypesConfig'] = $example;
$registry = FolderTypeRegistry::fromConfig();
$tileList = $registry->listFor('front', ['projekte', 'haus-am-see', 'kachel']);
check('C. the tile folder of the example: upright, landscape, film', $tileList?->imageTypeFor(3000, 4500)?->name === 'kachel-hoch'
    && $tileList->imageTypeFor(4500, 3000)?->name === 'kachel-quer' && $tileList->videoTypeFor([$film(1100, 1600)])?->name === 'kachel-video');
$news = $registry->listFor('front', ['inhalte', 'news']);
check('C. a list without video types takes no film, whatever it is', $news !== null && $news->videoTypeFor([$film(1920, 1080)]) === null);
check('C. a list without image types takes no picture', $clips(['kachel' => $tile])->imageTypeFor(3000, 4500) === null);

// ═══════════════════════════════════════════════════════════════════════════════════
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

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-folder-types-' . getmypid() . '-' . bin2hex(random_bytes(3));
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
$small = ['w' => 60, 'h' => 80];
foreach ([
    'imageProfilesConfig' => [
        'hoch'   => ['format' => 'webp', 'h60' => $small],
        'quer'   => ['format' => 'webp', 'q80' => ['w' => 80, 'h' => 60]],
        'inhalt' => ['format' => 'jpg', 'i50' => ['w' => 50]],
        'alt'    => ['w50' => ['w' => 50]],
    ],
    'videoTypesConfig'  => ['film' => ['fit' => 'cover', 'gross' => ['w' => 640, 'h' => 360]]],
    'folderTypesConfig' => [
        'projekte/*/kachel' => ['hoch', 'quer', 'film'],
        'projekte/*/bilder' => ['inhalt'],
        'archiv/*/kachel'   => ['film', 'quer', 'hoch'],
        'filme'             => ['film'],
    ],
] as $name => $front) {
    file_put_contents("{$site}/project-override/src/App/Config/{$name}.inc.php", "<?php\nreturn " . var_export(['front' => $front], true) . ";\n");
}

// 1 Drive › 2 front (key; its slug is another) › 3 projekte › 4 see › 5 kachel › 6 tief, 7 bilder; 8 berg › 9 kachel (empty)
//   10 archiv; 11 filme; 12 frei › 13 innen (profile alt); 14 alttyp (profile hoch, no list); 15 filmtyp (profile film, listed no more)
//   16 schon (profile hoch, a list: projekte/see/kachel/schon); 17 intern (another partition) › 18 projekte
$folder = static fn (int $id, ?int $parent, string $name, array $extra = []): array => $extra + ['id' => $id, 'name' => $name, 'active' => true, 'slug' => strtolower($name), 'delivery_mode' => null, 'sort_key' => $id, 'parent_id' => $parent, 'system' => false];
mkdir($site . '/data/documents', 0777, true);
file_put_contents($site . '/data/documents/folders.json', json_encode([
    $folder(1, null, 'Drive', ['key' => 'drive', 'system' => true]),
    $folder(2, 1, 'Webseite', ['key' => 'front', 'delivery_mode' => 'public']),
    $folder(3, 2, 'Projekte'),
    $folder(4, 3, 'See'),
    $folder(5, 4, 'Kachel'),
    $folder(6, 5, 'Tief'),
    $folder(7, 4, 'Bilder'),
    $folder(8, 3, 'Berg'),
    $folder(9, 8, 'Kachel'),
    $folder(10, 2, 'Archiv'),
    $folder(11, 2, 'Filme'),
    $folder(12, 2, 'Frei'),
    $folder(13, 12, 'Innen', ['profile' => 'alt']),
    $folder(14, 2, 'Alttyp', ['profile' => 'hoch']),
    $folder(15, 2, 'Filmtyp', ['profile' => 'film']),
    $folder(16, 5, 'Schon', ['profile' => 'hoch']),
    $folder(17, 1, 'Intern'),
    $folder(18, 17, 'Filme'),
], JSON_PRETTY_PRINT));
$documentsFile = $site . '/data/documents/documents.json';
file_put_contents($documentsFile, '[]');
file_put_contents($site . '/data/documents/access_control.json', '[]');

define('ABS_BASE_PATH', $site);
ini_set('log_errors', '1');
ini_set('error_log', $base . '/php.log');
final class FolderTypesFakeAuth
{
    public function getCurrentUser(): \Z77\Shared\Auth\AuthUser
    {
        return new \Z77\Shared\Auth\AuthUser(['id' => 9, 'user_name' => 'chef', 'roles' => ['superUser'], 'realm' => \Z77\Shared\Auth\AuthUser::REALM_BACKEND]);
    }
}
DI::getInstance(true)
    ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
    ->set('FileFinder', fn ($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
    ->set('ConfigManager', fn ($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
    ->set('ModuleManager', fn ($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
    ->set('I18n', fn ($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
    ->set('Translator', fn () => new \Z77\Core\Services\Translator(), true)
    ->set('DataSourceResolver', fn () => new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File']), true)
    ->set('UnifiedEntityManager', fn ($c) => new \Z77\Persistence\Resolver\UnifiedEntityManager($c->get('DataSourceResolver')), true)
    ->set('AuthService', fn () => new FolderTypesFakeAuth(), true);
DI::getCacheManager()->setCacheDir($site . '/var/cache');

$n    = 0;
$temp = static function (string $name, string $bytes) use ($base, &$n): UploadedFile {
    $path = $base . '/in/' . (++$n) . '.tmp';
    file_put_contents($path, $bytes);

    return new UploadedFile($name, $path, strlen($bytes));
};
$row   = static fn (int $id): array => array_column(json_decode((string) file_get_contents($documentsFile), true), null, 'id')[$id] ?? [];
$count = static fn (): int => count(json_decode((string) file_get_contents($documentsFile), true));
$rule  = static fn (int $id): FolderRule => FolderRules::create()->of($id);
$docs  = static fn (): DocumentService => DocumentService::create();
$ends  = static function (callable $work): string {
    try {
        $work();
        return '';
    } catch (\RuntimeException $e) {
        return $e->getMessage();
    }
};
$jpeg = static fn (int $w, int $h): string => TestJpeg::quadrants($w, $h);
$png  = static function (int $w, int $h, bool $transparent, string $format = 'imagepng'): string {
    $img = imagecreatetruecolor($w, $h);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 20, 90, 200, $transparent ? 127 : 0));
    ob_start();
    $format($img);

    return (string) ob_get_clean();
};
$saves = [
    'generated' => static fn (string $name, string $mime, string $bytes, int $folderId): Document => DocumentService::create()->saveGenerated($bytes, new SaveRequest(originalName: $name, mimeType: $mime, folderId: $folderId)),
    'uploaded'  => static fn (string $name, string $mime, string $bytes, int $folderId): Document => UploadService::create()->saveAssembled($temp($name, $bytes), $folderId, false, 9),
];
$save = $saves['generated'];

// ═══════════════════════════════════════════════════════════════════════════════════
echo "\nD. The folder's rule\n";
check('D. the partition by its key, the path by the slugs', names($rule(5)->list) === ['hoch', 'quer', 'film'] && $rule(5)->ident === 'front' && names($rule(7)->list) === ['inhalt']);
check('D. a subfolder inherits', names($rule(6)->list) === ['hoch', 'quer', 'film'] && $rule(6)->list->path === 'projekte/*/kachel');
check('D. a list stands alone: no profile beside it, also not a stored one', $rule(5)->profile === null && $rule(16)->profile === null && names($rule(16)->list) === ['hoch', 'quer', 'film']);
check('D. between and above there is none', $rule(3)->list === null && $rule(4)->list === null && $rule(2)->list === null && $rule(18)->list === null);
check('D. without a list: the legacy profile, own or inherited, else none here', $rule(13)->profile?->name === 'alt' && $rule(12)->profile === null);
check('D. … the stored name of a type is none', $rule(14)->list === null && $rule(14)->profile === null && $rule(15)->profile === null);
check('D. the drive root, no folder, an unknown one: nothing', [$rule(1)->ident, $rule(1)->list, FolderRules::create()->of(null)->list, $rule(99)->list] === [null, null, null, null]);
$missing = FolderRules::create()->storedTypeNames();
check('D. the listing: the two folders whose stored type has no entry, with the line to write', $missing === [
    ['id' => 14, 'name' => 'Alttyp', 'type' => 'hoch', 'line' => "'front' => ['alttyp' => ['hoch']]"],
    ['id' => 15, 'name' => 'Filmtyp', 'type' => 'film', 'line' => "'front' => ['filmtyp' => ['film']]"],
], json_encode($missing));
check('D. … the rebuild answers the same', VariantRebuild::create()->storedTypeNames() === $missing);
$cli = static function (string ...$args) use ($repo, $base, $site): string {
    $proc = proc_open([PHP_BINARY, '-d', 'error_log=' . $base . '/cli.log', $repo . '/packages/module-dms/bin/dms-rebuild-variants.php', ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $site);
    $out  = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    proc_close($proc);

    return $out;
};
$out = $cli();
check('D. … and its trial run prints them', str_contains($out, "folder 14 «Alttyp»: 'front' => ['alttyp' => ['hoch']]") && str_contains($out, 'folder 15 «Filmtyp»'), $out);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "\nE. The byte paths\n";
$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>';
$all = 'Dieser Ordner nimmt nur Hoch, Quer (Bild) und Film (MP4) auf.';
foreach ($saves as $path => $put) {
    $doc = $put("{$path}-hoch.jpg", 'image/jpeg', $jpeg(120, 160), 5);
    check("E. {$path}: an upright picture becomes the upright type", $doc->getProfile() === 'hoch' && isset($doc->getVariants()['h60']) && !isset($doc->getVariants()['q80']), (string) $doc->getProfile());
    $doc = $put("{$path}-quer.png", 'image/png', $png(160, $path === 'uploaded' ? 121 : 120, true), 6);
    check("E. {$path}: a landscape one the landscape type, in the subfolder; `transparent` recorded", $doc->getProfile() === 'quer' && isset($doc->getVariants()['q80']) && $row((int) $doc->getId())['transparent'] === true);
    $doc = $put("{$path}.mp4", 'video/mp4', TestMp4::bytes(640, 360, $path), 5);
    check("E. {$path}: a film the video type", $doc->isDisplayVideo() && $doc->getProfile() === 'film');
    $before = $count();
    foreach ([
        'a PDF'            => ['a.pdf', 'application/pdf', "%PDF-1.4\n%%EOF", 5, $all],
        'an SVG'           => ['a.svg', 'image/svg+xml', $svg, 5, $all],
        'a GIF'            => ['a.gif', 'image/gif', $png(20, 20, false, 'imagegif'), 5, $all],
        'a film among pictures' => ['b.mp4', 'video/mp4', TestMp4::bytes(640, 360, 'x'), 7, 'Dieser Ordner nimmt nur Inhalt (Bild) auf.'],
        'a picture among films' => ['b.jpg', 'image/jpeg', $jpeg(50, 50), 11, 'Dieser Ordner nimmt nur Film (MP4) auf.'],
        'a film that fits no size' => ['c.mp4', 'video/mp4', TestMp4::bytes(320, 180), 5, "{$all} Gross: 320 × 180, verlangt mindestens 640 × 360."],
    ] as $label => [$name, $mime, $bytes, $folderId, $want]) {
        $got = $ends(static fn () => $put($name, $mime, $bytes, $folderId));
        check("E. {$path}: {$label} is refused, what the folder takes named", $got === $want && $count() === $before, $got);
    }
    foreach (['a.pdf' => ['application/pdf', "%PDF-1.4\n%%EOF {$path}"], 'a.gif' => ['image/gif', $png(20, $path === 'uploaded' ? 21 : 20, false, 'imagegif')], 'a.mp4' => ['video/mp4', TestMp4::bytes(320, 180, $path)]] as $name => [$mime, $bytes]) {
        check("E. {$path}: {$name} into a folder without a list, as ever", ($got = $ends(static fn () => $put("{$path}-{$name}", $mime, $bytes, 12))) === '', $got);
    }
}
$stale = $save('stale.jpg', 'image/jpeg', $jpeg(120, 160), 14);
check('E. a folder whose stored profile names a type: the picture is not typed', $stale->getProfile() !== 'hoch' && !isset($stale->getVariants()['h60']) && $stale->getImage() === []);
check('E. `transparent`: false for an opaque PNG, null for a file that is no picture', $row((int) $save('o.png', 'image/png', $png(30, 40, false), 12)->getId())['transparent'] === false && ($row((int) $save('t.txt', 'text/plain', 'text', 12)->getId())['transparent'] ?? null) === null);

// A record from before the field: the rebuild fills it, once.
$rows = json_decode((string) file_get_contents($documentsFile), true);
foreach ($rows as &$each) {
    unset($each['transparent']);
}
unset($each);
file_put_contents($documentsFile, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
$trial = json_encode(array_column(VariantRebuild::create()->run(false), 'transparency'));
$first = array_column(VariantRebuild::create()->run(true), 'transparency');
check('E. … older records: nothing in the trial run, all pictures with `apply`, none a second time', !str_contains($trial, 'true') && in_array(true, $first, true) && !in_array(true, array_column(VariantRebuild::create()->run(true), 'transparency'), true)
    && in_array(true, array_column(json_decode((string) file_get_contents($documentsFile), true), 'transparent'), true));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "\nF. One document\n";
$pdf    = $save('brief.pdf', 'application/pdf', "%PDF-1.4\n%%EOF brief", 12);
$wide   = $save('wiese.jpg', 'image/jpeg', $jpeg(160, 120), 13);
$screen = $save('screen.mp4', 'video/mp4', TestMp4::bytes(640, 360, 'screen'), 11);
check('F. a picture moved into a list: computed as the type of its shape', $ends(static fn () => $docs()->move((int) $wide->getId(), 5)) === '' && $row((int) $wide->getId())['profile'] === 'quer' && isset($row((int) $wide->getId())['variants']['q80']));
check('F. a PDF is refused and stays', $ends(static fn () => $docs()->move((int) $pdf->getId(), 5)) === $all && $row((int) $pdf->getId())['folder_id'] === 12);
check('F. a film with a listed type goes, into a list of pictures it does not', $ends(static fn () => $docs()->move((int) $screen->getId(), 5)) === '' && str_contains($ends(static fn () => $docs()->move((int) $screen->getId(), 7)), 'nimmt nur Inhalt (Bild)') && $row((int) $screen->getId())['folder_id'] === 5);
// Written past the gate: what lies there although the list does not take it.
$rows = json_decode((string) file_get_contents($documentsFile), true);
foreach ($rows as &$each) {
    if ($each['id'] === (int) $pdf->getId()) {
        $each['folder_id'] = 5;
    }
    if ($each['id'] === (int) $wide->getId()) {
        $each['profile'] = 'hoch';
    }
}
unset($each);
file_put_contents($documentsFile, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
$docs()->delete((int) $pdf->getId());
check('F. the trash gives back whatever lay there', $ends(static fn () => $docs()->restore((int) $pdf->getId())) === '' && $row((int) $pdf->getId())['folder_id'] === 5);
$docs()->delete((int) $pdf->getId());
$docs()->recomputeImage((int) $wide->getId());
check('F. a picture keeps its type while the list has it, whatever its shape', $row((int) $wide->getId())['profile'] === 'hoch' && isset($row((int) $wide->getId())['variants']['h60']) && !isset($docs()->imageMarks($docs()->get((int) $wide->getId()))['type-changed']));
check('F. a film and a picture of one name do not share a slug', $save('Zwei.jpg', 'image/jpeg', $jpeg(121, 160), 5)->getSlug() === 'zwei' && $save('Zwei.mp4', 'video/mp4', TestMp4::bytes(640, 360, 'zwei'), 5)->getSlug() === 'zwei-2');
check('F. … in a folder without a list they may', $save('Zwei.jpg', 'image/jpeg', $jpeg(121, 160), 12)->getSlug() === 'zwei' && $save('Zwei.mp4', 'video/mp4', TestMp4::bytes(640, 360, 'zwei'), 12)->getSlug() === 'zwei');

// ═══════════════════════════════════════════════════════════════════════════════════
echo "\nG. A folder renamed or moved\n";
$folders = static fn (): FolderService => FolderService::create();
$slug    = static fn (int $id): string => array_column(json_decode((string) file_get_contents($site . '/data/documents/folders.json'), true), 'slug', 'id')[$id];
$got = $ends(static fn () => $folders()->rename(5, 'Titelbild'));
check('G. a listed folder with documents renamed out of its list: refused, folder, types and one document named', str_contains($got, 'nicht umbenennen oder verschieben') && str_contains($got, '«Kachel»') && str_contains($got, 'bisher: Hoch, Quer (Bild) und Film (MP4); danach: keine') && str_contains($got, 'liegt «') && $slug(5) === 'kachel', $got);
check('G. the folder above it would do the same', str_contains($ends(static fn () => $folders()->rename(3, 'Werke')), '«Kachel»') && $slug(3) === 'projekte');
check('G. the project between them is free: the list stays', $ends(static fn () => $folders()->rename(4, 'Haus am Fluss')) === '' && $slug(4) === 'haus-am-fluss' && names($rule(5)->list) === ['hoch', 'quer', 'film']);
check('G. … a new spelling with the same slug too', $ends(static fn () => $folders()->rename(5, 'Kachel!')) === '' && $slug(5) === 'kachel', $ends(static fn () => $folders()->rename(5, 'Kachel!')));
check('G. an empty folder is renamed freely, out of a list and into one', $ends(static fn () => $folders()->rename(9, 'Entwurf')) === '' && $rule(9)->list === null && $ends(static fn () => $folders()->rename(9, 'Kachel')) === '' && $rule(9)->list !== null);
check('G. a folder with documents brought INTO a list: refused', str_contains($ends(static fn () => $folders()->move(12, 11)), 'bisher: keine; danach: Film (MP4)'));
$got = $ends(static fn () => $folders()->move(5, 12));
check('G. moved out of its list: refused', str_contains($got, 'nicht umbenennen oder verschieben') && str_contains($got, 'danach: keine'), $got);
$got = $ends(static fn () => $folders()->move(4, 10));
check('G. the project moved where the config gives the tile folder the same types in another order: it goes', $got === '' && names($rule(5)->list) === ['quer', 'hoch', 'film'], $got);
check('G. … nothing was lost or marked by it', $docs()->waitingForImagesIn(4) === [] && $ends(static fn () => $folders()->move(4, 3)) === '');
$save('bild.jpg', 'image/jpeg', $jpeg(100, 100), 7);
check('G. … with a picture in «Bilder», which «archiv» does not list: refused for that folder', str_contains($ends(static fn () => $folders()->move(4, 10)), '«Bilder»') && $rule(7)->list !== null);
check('G. an empty folder moves freely', $ends(static fn () => $folders()->move(9, 12)) === '' && $rule(9)->list === null);
check('G. a folder without any list moves with its documents', $ends(static fn () => $folders()->move(13, 10)) === '');
$gone = $save('weg.pdf', 'application/pdf', "%PDF-1.4\n%%EOF weg", 9);
$docs()->delete((int) $gone->getId());
check('G. what lies in the trash holds nothing back', $ends(static fn () => $folders()->move(9, 11)) === '' && names($rule(9)->list) === ['film']);
$log = is_file($base . '/php.log') ? (string) file_get_contents($base . '/php.log') : '';
$log = implode("\n", array_filter(explode("\n", $log), static fn (string $line): bool => trim($line) !== '' && !str_contains($line, 'media guard written')));
check('G. nothing was written to the PHP error log', $log === '', substr($log, 0, 500));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
