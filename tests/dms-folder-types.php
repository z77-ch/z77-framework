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
 *       files of a video by how many a type takes.
 *
 * Offline: no installation, no database.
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

use Z77\Core\Config\Config;
use Z77\Core\DI;
use Z77\Module\Dms\Images\ImageProfile;
use Z77\Module\Dms\Images\ImageProfileRegistry;
use Z77\Module\Dms\Types\FolderTypeList;
use Z77\Module\Dms\Types\FolderTypeRegistry;
use Z77\Module\Dms\Videos\VideoInfo;
use Z77\Module\Dms\Videos\VideoRefusal;
use Z77\Module\Dms\Videos\VideoType;
use Z77\Module\Dms\Videos\VideoTypeRegistry;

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
foreach ([
    'the type whose size the file passes'            => [['kachel' => $tile, 'projekt' => $wide], [$film(1920, 1080)], 'projekt', ['kachel' => ['fit' => null] + $tile]],
    'the type that takes the most files'             => [['projekt' => $wide, 'kachel' => $tile], ['a' => $film(1100, 1600), 'b' => $film(550, 800)], 'kachel', []],
    'a tie → the earlier name'                       => [['eins' => $wide, 'zwei' => $wide], [$film(1920, 1080)], 'eins', []],
    'a file too small for every size → none'         => [['kachel' => $tile, 'projekt' => $wide], [$film(320, 180)], null, []],
    'a refused file → none'                          => [['kachel' => $tile], [VideoInfo::refused(VideoRefusal::Codec, 'hvc1', 'hvc1')], null, []],
    'no file → none'                                 => [['kachel' => $tile], [], null, []],
] as $label => [$types, $files, $want, $replace]) {
    $got = $clips(array_replace($types, $replace))->videoTypeFor($files)?->name;
    check("C. {$label}", $got === $want, var_export($got, true));
}

$configs->files['App/Config/folderTypesConfig'] = $example;
$registry = FolderTypeRegistry::fromConfig();
$tileList = $registry->listFor('front', ['projekte', 'haus-am-see', 'kachel']);
check('C. the tile folder of the example: upright, landscape, film', $tileList?->imageTypeFor(3000, 4500)?->name === 'kachel-hoch'
    && $tileList->imageTypeFor(4500, 3000)?->name === 'kachel-quer' && $tileList->videoTypeFor([$film(1100, 1600)])?->name === 'kachel-video');
$news = $registry->listFor('front', ['inhalte', 'news']);
check('C. a list without video types takes no film, whatever it is', $news !== null && $news->videoTypeFor([$film(1920, 1080)]) === null);
check('C. a list without image types takes no picture', $clips(['kachel' => $tile])->imageTypeFor(3000, 4500) === null);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
