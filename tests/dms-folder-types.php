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
 *   (P) pass-through types (DMS-PASS-TYPE-001, content-area-folder-bauplan §11): stored as it came or
 *       refused with nothing stored, a still picture and a film beside their own types judged by them,
 *       replaced, rebuilt, moved; which helper answers; a list that lost the type. Config and rule in (A);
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
require_once __DIR__ . '/support/TestAnimation.php';

use Z77\Core\Config\Config;
use Z77\Core\DI;
use Z77\Module\Dms\Entities\Document;
use Z77\Module\Dms\Images\ImageProfile;
use Z77\Module\Dms\Images\ImageProfileRegistry;
use Z77\Module\Dms\Images\MediaSrcset;
use Z77\Module\Dms\Passes\MediaFile;
use Z77\Module\Dms\Passes\PassType;
use Z77\Module\Dms\Passes\PassTypeRegistry;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Module\Dms\Services\FolderService;
use Z77\Module\Dms\Services\SaveRequest;
use Z77\Module\Dms\Services\SaveService;
use Z77\Module\Dms\Services\UploadService;
use Z77\Module\Dms\Services\VariantRebuild;
use Z77\Module\Dms\Types\FolderRule;
use Z77\Module\Dms\Types\FolderRules;
use Z77\Module\Dms\Types\FolderTypeList;
use Z77\Module\Dms\Types\FolderTypeRegistry;
use Z77\Module\Dms\Videos\MediaVideo;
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
check('A. no file: the video and pass-through types are not even read (the image types are: the built-in folder «vorschaubilder» names one)', array_intersect(['App/Config/videoTypesConfig', 'App/Config/passTypesConfig'], $configs->read) === [], implode(', ', $configs->read));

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

// ── pass-through types (DMS-PASS-TYPE-001, content-area-folder-bauplan §11.3) ───────────
$passes = ['animation' => ['label' => 'Animation', 'ext' => ['gif', 'webp'], 'maxBytes' => 3 * 1024 * 1024], 'roh-film' => ['ext' => ['mp4']]];
$listed  = static function (mixed $front, mixed $lists = []) use ($configs, $load): FolderTypeRegistry {
    $configs->files['App/Config/passTypesConfig'] = ['front' => $front];

    return $load($lists);
};
$types = static function (mixed $front) use ($configs): PassTypeRegistry {
    $configs->files['App/Config/passTypesConfig'] = ['front' => $front];

    return PassTypeRegistry::fromConfig();
};
$list = $listed($passes, ['home/teasers' => ['kachel-hoch', 'kachel-video', 'animation'], 'kontakt/film' => ['roh-film']])->listFor('front', ['home', 'teasers']);
check('A. a list names image, video and pass-through types beside each other', array_keys($list?->imageTypes ?? []) === ['kachel-hoch'] && array_keys($list->videoTypes) === ['kachel-video'] && array_keys($list->passTypes) === ['animation'] && $list->has('animation') && !$list->has('roh-film'));
check('A. … what a person reads: the family line and the refusal', $list?->passTypes['animation']->line() === 'Animation · GIF, WEBP · bis 3 MB' && $types($passes)->get('front', 'roh-film')?->line() === 'Roh film · MP4'
    && $list->refusal('Zu gross.') === 'Dieser Ordner nimmt: Kachel hoch, Kachel video, Animation (GIF, WEBP). Zu gross.', ($list?->refusal('Zu gross.') ?? '') . ' / ' . $types($passes)->get('front', 'roh-film')?->line());
check('A. two lists that differ in a pass-through type are not the same', !FolderTypeList::same($list, $listed($passes, ['x' => ['kachel-hoch', 'kachel-video']])->listFor('front', ['x']))
    && FolderTypeList::same($list, $listed($passes, ['x' => ['animation', 'kachel-video', 'kachel-hoch']])->listFor('front', ['x'])));
$filmList = $listed($passes, ['x' => ['roh-film']])->listFor('front', ['x']);
check('A. by the name alone (an upload in pieces): a film may begin where a type passes it, a GIF where one names it, a PDF nowhere',
    $filmList?->takesName('a.MP4') === true && !$filmList->takesName('a.gif') && $list?->takesName('a.gif') === true && $list->takesName('a.mp4') && !$listed($passes, ['x' => ['animation']])->listFor('front', ['x'])?->takesName('a.jpg')
    && $list->takes('a.gif', 'image/gif') && !$list->takes('a.gif', 'text/html') && !$filmList->takes('a.pdf', 'application/pdf'));
check('A. `jpeg` is the kind `jpg`', $types(['b' => ['ext' => ['jpeg']]])->get('front', 'b')?->kinds === ['jpg']);
foreach ([
    'a partition that is no array'  => ['x', "partition 'front' must be an array"],
    'a type that is no array'       => [['a' => 'gif'], "'a' must be a config array"],
    'the name `admin`'              => [['admin' => ['ext' => ['gif']]], "'admin' is a reserved"],
    'the name `default`'            => [['default' => ['ext' => ['gif']]], "'default' is a reserved"],
    'a name with a space'           => [['a b' => ['ext' => ['gif']]], "'a b'"],
    'a name with a line break'      => [["ab\n" => ['ext' => ['gif']]], 'letters, digits'],
    'the name of an image type'     => [['shopbild' => ['ext' => ['gif']]], "'shopbild' is already an image profile"],
    'the name of a legacy profile'  => [['alt' => ['ext' => ['gif']]], "'alt' is already an image profile"],
    'the name of a video type'      => [['shopvideo' => ['ext' => ['gif']]], "'shopvideo' is already a video type"],
    'a key that belongs elsewhere'  => [['a' => ['ext' => ['gif'], 'sizes' => []]], "unknown key 'sizes'"],
    'no `ext`'                      => [['a' => []], "'ext' must be a list"],
    'an empty `ext`'                => [['a' => ['ext' => []]], "'ext' must be a list"],
    '`ext` as a word'               => [['a' => ['ext' => 'gif']], "'ext' must be a list"],
    '`ext` with keys'               => [['a' => ['ext' => ['x' => 'gif']]], "'ext' must be a list"],
    'an extension that is no string' => [['a' => ['ext' => [7]]], 'by a string, got int'],
    'a kind twice (jpg and jpeg)'   => [['a' => ['ext' => ['jpg', 'jpeg']]], "names 'jpg' twice"],
    'an empty label'                => [['a' => ['ext' => ['gif'], 'label' => ' ']], "'label'"],
    'a limit that is no number'     => [['a' => ['ext' => ['gif'], 'maxBytes' => '3 MB']], "'maxBytes'"],
    'a limit of nothing'            => [['a' => ['ext' => ['gif'], 'maxBytes' => 0]], "'maxBytes'"],
    'SVG'                           => [['a' => ['ext' => ['svg']]], "'svg' (a browser runs it as a page or script)"],
    'HTML'                          => [['a' => ['ext' => ['HTML']]], "'HTML' (a browser runs it as a page or script)"],
    'JavaScript'                    => [['a' => ['ext' => ['js']]], '(a browser runs it as a page or script)'],
    'PHP'                           => [['a' => ['ext' => ['php']]], "'php' (a web server may run it)"],
    'PDF'                           => [['a' => ['ext' => ['pdf']]], "cannot name 'pdf' — possible are gif, webp, jpg, png, mp4, json"],
    'a zipped animation'            => [['a' => ['ext' => ['lottie']]], "cannot name 'lottie'"],
] as $label => [$front, $needle]) {
    $message = refusal(static fn () => $types($front));
    check("A. a pass-through type, {$label}: throws, the key named", str_starts_with($message, 'passTypesConfig') && str_contains($message, $needle) && str_contains($message, 'front'), $message);
}
$both = $passes + ['foto' => ['ext' => ['gif', 'jpg']], 'bild' => ['ext' => ['png']], 'nur-webp' => ['ext' => ['webp']]];
foreach ([
    'a video type beside a type that names mp4'  => [['kachel-video', 'roh-film'], ["'roh-film'", 'mp4', "'kachel-video'", 'always judged by the video type']],
    '… also in the other order'                  => [['roh-film', 'kachel-video'], ["'roh-film'", 'mp4', "'kachel-video'"]],
    'an image type beside a type that names jpg' => [['kachel-hoch', 'foto'], ["'foto'", 'jpg', "'kachel-hoch'"]],
    'an image type beside a type that names png' => [['kachel-hoch', 'bild'], ["'bild'", 'png', "'kachel-hoch'"]],
    'two pass-through types with one kind'       => [['animation', 'nur-webp'], ["'animation'", "'nur-webp'", 'webp']],
    'an unknown name'                            => [['animatoin'], ["'animatoin'", 'imageProfilesConfig', 'videoTypesConfig', 'passTypesConfig']],
] as $label => [$names, $needles]) {
    $message = refusal(static fn () => $listed($both, ['home/teasers' => $names]));
    check("A. a list, {$label}: throws, path and names in it", str_contains($message, "'home/teasers'") && array_filter($needles, static fn (string $n): bool => !str_contains($message, $n)) === [], $message);
}
check('A. … allowed: json beside image and video types', refusal(static fn () => $listed(['lottie' => ['ext' => ['json']]] + $both, ['a' => ['kachel-hoch', 'kachel-video', 'lottie']])) === '');
check('A. … a JSON reads as plain text too, never as a page; other kinds take their own MIME alone', PassType::fitsMime('JSON', 'text/plain') && PassType::fitsMime('json', 'application/json')
    && !PassType::fitsMime('json', 'text/html') && !PassType::fitsMime('gif', 'text/plain') && !PassType::fitsMime('txt', 'text/plain'));
check('A. … allowed: webp and gif beside an image type, jpg beside a video type', refusal(static fn () => $listed($both, ['a' => ['kachel-hoch', 'animation'], 'b' => ['kachel-video', 'foto', 'bild']])) === '');

/** Where a file of each kind goes: the pass-through type's name, or null = the image and video types judge it. */
$route = static fn (array $names, string $ext, bool $still): ?string => $listed(
    $passes + ['alles' => ['ext' => ['gif', 'webp', 'jpg', 'png', 'mp4']]],
    ['x' => $names],
)->listFor('front', ['x'])?->passTypeFor($ext, static fn (): bool => $still)?->name;
foreach ([
    'a moving GIF beside image and video types passes'        => [['kachel-hoch', 'kachel-video', 'animation'], 'gif', false, 'animation'],
    'a moving WebP beside image types passes'                 => [['kachel-hoch', 'animation'], 'webp', false, 'animation'],
    'a still WebP beside image types is a matter of them'     => [['kachel-hoch', 'animation'], 'webp', true, null],
    'a still GIF beside image types does not pass'            => [['kachel-hoch', 'animation'], 'gif', true, null],
    'a JPG beside image types is a matter of them'            => [['kachel-hoch', 'animation'], 'jpg', true, null],
    'an MP4 beside a video type is judged by it'              => [['kachel-video', 'animation'], 'mp4', false, null],
    'a still WebP without image types passes'                 => [['kachel-video', 'animation'], 'webp', true, 'animation'],
    'a still GIF without image types passes'                  => [['animation'], 'gif', true, 'animation'],
    'a JPG with a pass-through type alone passes'             => [['alles'], 'JPEG', true, 'alles'],
    'an MP4 with a pass-through type alone passes'            => [['roh-film'], 'MP4', false, 'roh-film'],
    'an MP4 beside image types and a type that names it'      => [['kachel-hoch', 'roh-film'], 'mp4', false, 'roh-film'],
    'a PDF is nobody\'s'                                      => [['alles'], 'pdf', false, null],
] as $label => [$names, $ext, $still, $want]) {
    $got = $route($names, $ext, $still);
    check("A. the rule: {$label}", $got === $want, var_export($got, true));
}
// Such a list is a config error; the rule holds without the config too.
$direct = new FolderTypeList('x', [VideoType::fromConfig('film', $videos['shopvideo']), PassType::fromConfig('roh', ['ext' => ['mp4']])]);
check('A. the rule: a video type beside a type that names mp4, past the config: the video type judges', $direct->passTypeFor('mp4', static fn (): bool => false) === null);
unset($configs->files['App/Config/passTypesConfig']);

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
        'teaser'            => ['hoch', 'film', 'animation'],
        'kontakt'           => ['roh'],
        'bunt'              => ['alles'],
        'lottie'            => ['hoch', 'film', 'bewegt'],
    ],
    'passTypesConfig'   => [
        'animation' => ['label' => 'Animation', 'ext' => ['gif', 'webp'], 'maxBytes' => 4096],
        'roh'       => ['label' => 'Kontaktfilm', 'ext' => ['mp4']],
        'alles'     => ['ext' => ['gif', 'webp', 'jpg', 'png']],
        'bewegt'    => ['ext' => ['json']],
    ],
] as $name => $front) {
    file_put_contents("{$site}/project-override/src/App/Config/{$name}.inc.php", "<?php\nreturn " . var_export(['front' => $front], true) . ";\n");
}

// 1 Drive › 2 front (key; its slug is another) › 3 projekte › 4 see › 5 kachel › 6 tief, 7 bilder; 8 berg › 9 kachel (empty)
//   10 archiv; 11 filme; 12 frei › 13 innen (profile alt); 14 alttyp (profile hoch, no list); 15 filmtyp (profile film, listed no more)
//   16 schon (profile hoch, a list: projekte/see/kachel/schon); 17 intern (another partition) › 18 projekte
//   19 teaser (image, video and pass-through type); 20 kontakt, 21 bunt (a pass-through type alone); 22 lottie (all three)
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
    $folder(19, 2, 'Teaser'),
    $folder(20, 2, 'Kontakt'),
    $folder(21, 2, 'Bunt'),
    $folder(22, 2, 'Lottie'),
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
function bootTypes(): void
{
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
    DI::getCacheManager()->setCacheDir(ABS_BASE_PATH . '/var/cache');
}
bootTypes();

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
$all = 'Dieser Ordner nimmt: Hoch, Quer, Film';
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
        'a film among pictures' => ['b.mp4', 'video/mp4', TestMp4::bytes(640, 360, 'x'), 7, 'Dieser Ordner nimmt: Inhalt'],
        'a picture among films' => ['b.jpg', 'image/jpeg', $jpeg(50, 50), 11, 'Dieser Ordner nimmt: Film'],
        'a film that fits no size' => ['c.mp4', 'video/mp4', TestMp4::bytes(320, 180), 5, "{$all}. Gross: 320 × 180, verlangt mindestens 640 × 360."],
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
check('F. a film with a listed type goes, into a list of pictures it does not', $ends(static fn () => $docs()->move((int) $screen->getId(), 5)) === '' && str_contains($ends(static fn () => $docs()->move((int) $screen->getId(), 7)), 'nimmt: Inhalt') && $row((int) $screen->getId())['folder_id'] === 5);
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
echo "\nP. Pass-through types\n";
$moving   = TestAnimation::gif(48, 27);
$teaser   = 'Dieser Ordner nimmt: Hoch, Film, Animation (GIF, WEBP)';
$sha      = static fn (int $id): string => hash_file('sha256', glob("{$site}/data/blobs/0/{$id}/orig.*")[0]);
$expected = static fn (Document $d, string $type, string $kind, string $mime, array $variants): bool => $d->getProfile() === $type && $d->getKind() === $kind && $d->getMimeType() === $mime
    && array_keys($d->getVariants()) === $variants && $d->getImage() === [] && !$d->isDisplayVideo() && $d->getTransparent() === null && !$d->showOriginal();
$stored = [];
foreach ($saves as $path => $put) {
    $n0  = $path === 'uploaded' ? 1 : 0; // two sources of the same bytes are a duplicate for an upload
    $gif = TestAnimation::gif(48 + $n0, 27);
    $doc = $put("{$path}-tanz.gif", 'image/gif', $gif, 19);
    check("P. {$path}: a moving GIF beside image and video types is stored as it came, under its type", $expected($doc, 'animation', 'image', 'image/gif', ['s', 'm']) && $doc->getWidth() === 48 + $n0 && $sha((int) $doc->getId()) === hash('sha256', $gif), json_encode($row((int) $doc->getId())));
    $stored[$path] = $doc;
    $doc = $put("{$path}-tanz.webp", 'image/webp', TestAnimation::webp(40 + $n0, 30), 19);
    check("P. {$path}: a moving WebP too", $doc->getProfile() === 'animation' && $doc->getMimeType() === 'image/webp' && $doc->getImage() === [] && !isset($doc->getVariants()['h60']));
    $doc = $put("{$path}-still.webp", 'image/webp', $png(90 + $n0, 120, false, 'imagewebp'), 19);
    check("P. {$path}: a still WebP there becomes the image type", $doc->getProfile() === 'hoch' && isset($doc->getVariants()['h60']));
    $doc = $put("{$path}-t.jpg", 'image/jpeg', $jpeg(90 + $n0, 120), 19);
    check("P. {$path}: a JPG there becomes the image type", $doc->getProfile() === 'hoch');
    $doc = $put("{$path}-t.mp4", 'video/mp4', TestMp4::bytes(640, 360, "p{$path}"), 19);
    check("P. {$path}: a film there is a display video", $doc->isDisplayVideo() && $doc->getProfile() === 'film');
    $doc = $put("{$path}-roh.mp4", 'video/mp4', $film = TestMp4::bytes(320, 180, "r{$path}"), 20);
    check("P. {$path}: a film of any size in a folder with a pass-through type alone: as it came, its size read", $expected($doc, 'roh', 'video', 'video/mp4', []) && [$doc->getWidth(), $doc->getHeight()] === [320, 180] && $sha((int) $doc->getId()) === hash('sha256', $film), json_encode($row((int) $doc->getId())));
    check("P. {$path}: an HEVC film passes there", ($got = $ends(static fn () => $put("{$path}-hevc.mp4", 'video/mp4', TestMp4::bytes(320, 180, "h{$path}", codec: 'hvc1'), 20))) === '', $got);
    $doc = $put("{$path}-foto.jpg", 'image/jpeg', $photo = $jpeg(70 + $n0, 50), 21);
    check("P. {$path}: a still JPG where no image type is: as it came", $expected($doc, 'alles', 'image', 'image/jpeg', ['s', 'm']) && $sha((int) $doc->getId()) === hash('sha256', $photo), json_encode($row((int) $doc->getId())));
    $before = $count();
    foreach ([
        'a film that fits no size does not fall through' => ['x.mp4', 'video/mp4', TestMp4::bytes(320, 180, "n{$path}"), 19, "{$teaser}. Gross: 320 × 180, verlangt mindestens 640 × 360."],
        'an HEVC film neither'                  => ['y.mp4', 'video/mp4', TestMp4::bytes(640, 360, "n{$path}", codec: 'hvc1'), 19, $teaser],
        'a still GIF beside image types'        => ['s.gif', 'image/gif', TestAnimation::stillGif(20, 20 + $n0), 19, "{$teaser}. Ein GIF ohne Bewegung geht hier nicht durch: bitte als JPG, PNG oder WebP hochladen."],
        'a GIF above the limit'                 => ['g.gif', 'image/gif', $moving . str_repeat("\0", 5000), 19, "{$teaser}. Animation: grösser als 4 KB."],
        'text named .mp4'                       => ['t.mp4', 'video/mp4', "nothing of a film {$path}", 20, 'Dieser Ordner nimmt: Kontaktfilm (MP4)'],
        'a QuickTime film named .mp4'           => ['q.mp4', 'video/mp4', TestMp4::bytes(320, 180, "q{$path}", brand: 'qt  '), 20, 'Dieser Ordner nimmt: Kontaktfilm (MP4)'],
        'text named .gif'                       => ['t.gif', 'image/gif', "GIF89a but no picture {$path}", 19, $teaser],
        'a JPG named .gif'                      => ['j.gif', 'image/gif', $jpeg(30 + $n0, 30), 21, 'Dieser Ordner nimmt: Alles (GIF, WEBP, JPG, PNG)'],
        'a page named .gif'                     => ['h.gif', 'image/gif', "<html><script>1</script>{$path}</html>", 21, 'Dieser Ordner nimmt: Alles'],
        'a GIF among films'                     => ['f.gif', 'image/gif', $gif, 20, 'Dieser Ordner nimmt: Kontaktfilm (MP4)'],
        'an SVG'                                => ['a.svg', 'image/svg+xml', $svg, 21, 'Dieser Ordner nimmt: Alles'],
        'a PDF'                                 => ['a.pdf', 'application/pdf', "%PDF-1.4\n%%EOF {$path}", 21, 'Dieser Ordner nimmt: Alles'],
    ] as $label => [$name, $mime, $bytes, $folderId, $want]) {
        $got = $ends(static fn () => $put($name, $mime, $bytes, $folderId));
        check("P. {$path}: {$label}: refused, nothing stored", str_starts_with($got, $want) && $count() === $before, $got);
    }
}
check('P. the reason stands behind what the folder takes', str_ends_with($ends(static fn () => $save('t.mp4', 'video/mp4', 'no film', 20)), 'Das ist kein MP4-Video.') && str_contains($ends(static fn () => $save('j.gif', 'image/gif', $jpeg(30, 30), 21)), 'Das ist kein lesbares Bild im Format GIF.'));
$both = [$save('see.jpg', 'image/jpeg', $jpeg(91, 120), 19)->getSlug(), $save('see.gif', 'image/gif', $moving, 19)->getSlug()];
check('P. a picture and an animation of one name do not share a slug', $both === ['see', 'see-2'], json_encode($both));

$public = (string) file_get_contents((string) $docs()->publicOriginalPath($docs()->get((int) $stored['generated']->getId())));
check('P. what a visitor gets of a GIF: both frames and the loop, without its comment', substr_count($public, "\x21\xF9\x04") === 2 && str_contains($public, 'NETSCAPE2.0') && !str_contains($public, 'made by the harness') && str_contains($moving, 'made by the harness'));

// Lottie (§11.5, stage 6c): JSON that a player of the project draws. Nothing in it may run or load.
$takes  = 'Dieser Ordner nimmt: Hoch, Film, Bewegt (JSON)';
$layer  = static fn (array $with): array => ['layers' => [$with + ['ty' => 4, 'ip' => 0, 'op' => 60]]];
$asset  = static fn (array $with): array => ['assets' => [$with + ['id' => 'a', 'w' => 1, 'h' => 1]]];
$deep   = static function (int $levels): array { for ($v = [], $i = 1; $i < $levels; $i++) { $v = [$v]; } return $v; };
$script = 'Die Animation enthält Skript (Expressions).';
$loads  = 'Die Animation lädt Dateien von einer Adresse. Bilder müssen in der Datei selbst stehen (PNG, JPG, WebP), Schriften als Formen.';
$markup = 'Die Animation enthält HTML.';
$none   = 'Das ist keine Lottie-Animation.';
$png1   = 'data:image/png;base64,iVBORw0KGgo=';
$refusedLottie = [
    'an expression on a property'                 => [$layer(['ks' => ['o' => ['a' => 0, 'k' => 100, 'x' => 'var $bm_rt; $bm_rt = 1;']]]), $script],
    'an expression in an effect of a precomposition' => [$asset(['layers' => [['ty' => 4, 'ef' => [['ef' => [['v' => ['k' => 0, 'x' => 'alert(1)']]]]]]]]), $script],
    'an expression in a slot'                     => [['slots' => ['s' => ['p' => ['a' => 0, 'k' => 1, 'x' => 'alert(1)']]]], $script],
    'an expression inside a list'                 => [$layer(['ks' => ['x' => [['alert(1)']]]]), $script],
    'an expression inside `meta`'                 => [['meta' => ['x' => 'alert(1)']], $script],
    'a font with an address'                      => [['fonts' => ['list' => [['fName' => 'A', 'fPath' => 'fonts/a.js', 'origin' => 2]]]], $loads],
    'a font address as a list'                    => [['fonts' => ['list' => [['fName' => 'A', 'fPath' => ['a.js']]]]], $loads],
    'a picture beside the file'                   => [$asset(['u' => 'images/', 'p' => 'img_0.png', 'e' => 0]), $loads],
    'a picture file without a folder'             => [$asset(['u' => '', 'p' => 'img_0.png']), $loads],
    'a folder with an embedded picture'           => [$asset(['u' => 'images/', 'p' => $png1, 'e' => 1]), $loads],
    'a picture on another host'                   => [$asset(['u' => '', 'p' => 'https://example.org/a.png', 'e' => 1]), $loads],
    'an address cut into lists'                   => [$asset(['u' => ['ht'], 'p' => ['tps:example.org/a.png']]), $loads],
    'a picture address as a list'                 => [$asset(['p' => ['img_0.png']]), $loads],
    'a font address that is `true`'               => [['fonts' => ['list' => [['fName' => 'A', 'fPath' => true, 'fOrigin' => 't']]]], $loads],
    'a font address that is a number'             => [['fonts' => ['list' => [['fName' => 'A', 'fPath' => 1, 'origin' => 2]]]], $loads],
    'a font address that is `false`'              => [['fonts' => ['list' => [['fName' => 'A', 'fPath' => false]]]], $loads],
    'a font address that is an empty list'        => [['fonts' => ['list' => [['fName' => 'A', 'fPath' => []]]]], $loads],
    'a font address that is an object'            => [['fonts' => ['list' => [['fName' => 'A', 'fPath' => ['a' => 1]]]]], $loads],
    'a folder that is `true`'                     => [$asset(['u' => true, 'p' => $png1, 'e' => 1]), $loads],
    'a folder that is a number'                   => [$asset(['u' => 7]), $loads],
    'a picture address that is a number'          => [$asset(['u' => '', 'p' => 1]), $loads],
    'a picture address that is `true`'            => [$asset(['p' => true]), $loads],
    'a picture address that is a list of numbers' => [$asset(['p' => [1, 2]]), $loads],
    'segments that are `true`'                    => [['segments' => true], $loads],
    'a data source written as text'               => [$asset(['t' => '3']), $loads],
    'an HTML element that is a number'            => [$layer(['tg' => 1]), $markup],
    'assets that are no list'                     => [['assets' => ['0' => ['t' => 3], 'length' => 1]], $none],
    'an embedded picture not marked as one'       => [$asset(['u' => '', 'p' => $png1]), $loads],
    'an embedded SVG'                             => [$asset(['u' => '', 'p' => 'data:image/svg+xml;base64,PHN2Zz4=', 'e' => 1]), $loads],
    'an embedded page'                            => [$asset(['u' => '', 'p' => 'data:text/html;base64,PHN2Zz4=', 'e' => 1]), $loads],
    'an embedded sound'                           => [$asset(['u' => '', 'p' => 'data:audio/mpeg;base64,SUQz', 'e' => 1]), $loads],
    'a picture that is not base64 to its end'     => [$asset(['u' => '', 'p' => $png1 . '"><script>', 'e' => 1]), $loads],
    'a data source'                               => [$asset(['t' => 3]), $loads],
    'segments'                                    => [['segments' => [['time' => 0]]], $loads],
    'an address in a name'                        => [['nm' => 'https://example.org/x'], $loads],
    'a script address with a line break in it'    => [$layer(['ln' => " java\nscript:alert(1)"]), $loads],
    'an address without a scheme'                 => [$layer(['cl' => '//example.org/x']), $loads],
    'an address of an unknown scheme'             => [$layer(['cl' => 'app+x://example.org']), $loads],
    'a CSS address'                               => [$layer(['cl' => 'a;background:URL (x)']), $loads],
    'the HTML element of a layer'                 => [$layer(['tg' => 'iframe']), $markup],
    'markup in the words of a text'               => [$layer(['t' => ['d' => ['k' => [['s' => ['t' => 'a <img src=x onerror=alert(1)>']]]]]]), $markup],
    'markup inside `meta`'                        => [['meta' => ['g' => '</script>']], $markup],
    'too deep a tree'                             => [['markers' => $deep(70)], 'Die Animation ist zu tief verschachtelt.'],
    'no layers'                                   => [['layers' => null], $none],
    'layers that are no list'                     => [['layers' => ['a' => ['ty' => 4]]], $none],
    'a layer without a type'                      => [['layers' => [['nm' => 'x']]], $none],
    'a width that is no number'                   => [['w' => '64'], $none],
    'a height of nothing'                         => [['h' => 0], $none],
    'a side above the limit'                      => [['w' => 16385], $none],
    'no frame rate'                               => [['fr' => null], $none],
    'a version that is no text'                   => [['v' => 5], $none],
];
foreach ($saves as $path => $put) {
    $n0    = $path === 'uploaded' ? 1 : 0;
    $bytes = TestAnimation::lottie(64 + $n0, 36);
    $doc   = $put("{$path}-tanz.json", 'text/plain', $bytes, 22);
    check("P. {$path}: a Lottie animation is stored as it came: JSON, its size, no preview", $expected($doc, 'bewegt', 'json', 'application/json', []) && [$doc->getWidth(), $doc->getHeight()] === [64 + $n0, 36] && $sha((int) $doc->getId()) === hash('sha256', $bytes), json_encode($row((int) $doc->getId())));
    $members = json_decode(TestAnimation::lottie(66 + $n0, 36), true);
    unset($members['v']);
    $got = $ends(static fn () => $put("{$path}-anders.json", 'application/json', json_encode(array_reverse($members, true) + ['ver' => 10100, 'segments' => []], JSON_PRETTY_PRINT), 22));
    check("P. {$path}: … in another order, indented, without `v` (not in the specification)", $got === '', $got);
    $before = $count();
    foreach ($refusedLottie as $label => [$with, $why]) {
        $got = $ends(static fn () => $put("{$path}-x.json", 'application/json', TestAnimation::lottie(64, 40, ['nm' => $path, ...$with]), 22));
        // An upload whose content reads as a page is refused before that, by what the folder takes.
        check("P. {$path}: Lottie, {$label}: refused with the reason, nothing stored", ($got === "{$takes}. {$why}" || ($path === 'uploaded' && $why === $markup && $got === $takes)) && $count() === $before, $got);
    }
    foreach ([
        'above 2 MB, although the type has no limit' => [TestAnimation::lottie(64, 41, ['nm' => str_repeat('a', 2 * 1024 * 1024)]), 'Bewegt: grösser als 2 MB.'],
        'a JSON of something else'                   => ['{"name": "paket", "version": "1.0"}', $none],
        'a JSON list'                                => ['[' . TestAnimation::lottie(64, 42) . ']', $none],
        'a cut file'                                 => [substr(TestAnimation::lottie(64, 43), 0, -9), $none],
        'broken characters'                          => [TestAnimation::lottie(64, 44, ['nm' => 'NAME']), $none],
        'a name JavaScript does not read alike'      => [str_replace('"nm":"NAME"', '"\u0000x":"alert(1)"', TestAnimation::lottie(64, 45, ['nm' => 'NAME'])), $none],
    ] as $label => [$bytes, $why]) {
        $bytes = $label === 'broken characters' ? str_replace('NAME', "\xC3\x28", $bytes) : $bytes;
        $got   = $ends(static fn () => $put("{$path}-y.json", 'application/json', $bytes, 22));
        check("P. {$path}: Lottie, {$label}: refused, nothing stored", str_starts_with($got, $takes) && ($path === 'uploaded' || $got === "{$takes}. {$why}") && $count() === $before, $got);
    }
    $got = $ends(static fn () => $put("{$path}-z.json", 'application/json', "<html><script>1</script>{$path}</html>", 22));
    check("P. {$path}: a page named .json: refused", str_starts_with($got, $takes) && $count() === $before, $got);
    $got = $ends(static fn () => $put("{$path}-tanz.json", 'application/json', TestAnimation::lottie(64, 46), 21));
    check("P. {$path}: a Lottie animation where no type names `json`: refused", $got === 'Dieser Ordner nimmt: Alles (GIF, WEBP, JPG, PNG)' && $count() === $before, $got);
}
$lid = (int) $save('zug.json', 'text/plain', TestAnimation::lottie(70, 40), 12)->getId();
$bad = (int) $save('skript.json', 'application/json', TestAnimation::lottie(70, 41, $layer(['ks' => ['x' => 'alert(1)']])), 12)->getId();
check('P. a JSON of a folder without a list, moved: a Lottie animation gets the type, its size and its MIME', $row($lid)['mime_type'] === 'text/plain' && $ends(static fn () => $docs()->move($lid, 22)) === ''
    && [$row($lid)['profile'], $row($lid)['mime_type'], $row($lid)['width'], $row($lid)['height']] === ['bewegt', 'application/json', 70, 40], json_encode($row($lid)));
check('P. … one with script stays where it is', $ends(static fn () => $docs()->move($bad, 22)) === "{$takes}. {$script}" && $row($bad)['folder_id'] === 12);
$file = (new MediaFile($docs()))->of($lid);
check('P. mediaFile(): address, type, mime, size of a Lottie animation', $file !== null && str_starts_with($file['url'], '/media/webseite/lottie/zug.json?v=') && [$file['type'], $file['mime'], $file['ext'], $file['width'], $file['height']] === ['bewegt', 'application/json', 'json', 70, 40], json_encode($file));

// Replace, rebuild, marks.
$id     = (int) $stored['generated']->getId();
$files  = static fn (int $id): array => array_map(static fn (string $f): string => hash_file('sha256', $f), glob("{$site}/data/blobs/0/{$id}/*") ?: []);
$other  = TestAnimation::gif(52, 30);
$over   = static fn (int $id, string $name, string $mime, string $bytes, int $folder): Document => UploadService::create()->saveAssembled($temp($name, $bytes), $folder, false, 9, true);
$got    = $ends(static fn () => $over($id, 'generated-tanz.gif', 'image/gif', $other, 19));
check('P. replaced by another animation: the same entry, the new bytes, its type', $got === '' && $row($id)['profile'] === 'animation' && $row($id)['width'] === 52 && $sha($id) === hash('sha256', $other), $got . json_encode($row($id)));
$got = $ends(static fn () => SaveService::create()->replace($docs()->get($id), TestAnimation::gif(54, 30), new SaveRequest(originalName: 'generated-tanz.gif', mimeType: 'image/gif', folderId: 19)));
check('P. … the same from the framework\'s own bytes', $got === '' && $row($id)['profile'] === 'animation' && $row($id)['width'] === 54 && array_keys($row($id)['variants']) === ['s', 'm'] && $sha($id) === hash('sha256', TestAnimation::gif(54, 30)), $got . json_encode($row($id)));
$state = [$row($id), $files($id)];
$got   = $ends(static fn () => $over($id, 'generated-tanz.gif', 'image/gif', TestAnimation::stillGif(20, 20), 19));
check('P. … by a still one: refused, the old file stays', str_contains($got, 'Der Eintrag behält seinen Typ') && [$row($id), $files($id)] === $state, $got);
$svc = $docs();
check('P. nothing waits for a computation, no mark', !$svc->waitsForImages($svc->get($id)) && $svc->passMarks($svc->get($id)) === [] && $svc->imageMarks($svc->get($id)) === []);
check('P. «Neu rechnen» says it was passed through and writes nothing', ($re = $svc->recomputeImage($id))['status'] === 'skipped' && $re['reason'] === 'passed through: nothing to compute' && [$row($id), $files($id)] === $state, json_encode($re));
foreach ([['--apply'], ['--apply', '--reencode'], ['--apply', '--reencode', "--id={$id}"]] as $args) {
    $out = $cli(...$args);
    check('P. the rebuild ' . implode(' ', $args) . ' skips it, nothing written', preg_match("/^\s*{$id}\s+skipped\s.*passed through/m", $out) === 1 && [$row($id), $files($id)] === $state, $out);
}

// An overwrite in a folder WITHOUT a list: the entry came there with its type, which judges the new bytes.
$evil   = TestAnimation::lottie(64, 50, $layer(['ks' => ['x' => 'alert(1)']]));
$write  = [
    'uploaded'  => static fn (int $id, string $name, string $mime, string $bytes): Document => $over($id, $name, $mime, $bytes, 12),
    'generated' => static fn (int $id, string $name, string $mime, string $bytes): Document => SaveService::create()->replace($docs()->get($id), $bytes, new SaveRequest(originalName: $name, mimeType: $mime, folderId: 12)),
];
$k = 0;
foreach ($write as $path => $put) {
    foreach ([
        // first bytes, its folder, the type, bytes it takes, bytes it does not, why
        'json' => ['application/json', TestAnimation::lottie(81 + $k, 50), 22, 'bewegt', TestAnimation::lottie(83 + $k, 50), $evil, 'Bewegt', $script],
        'gif'  => ['image/gif', TestAnimation::gif(56 + $k, 31), 19, 'animation', TestAnimation::gif(58 + $k, 31), $jpeg(41 + $k, 30), 'Animation', 'Das ist kein lesbares Bild im Format GIF.'],
        'mp4'  => ['video/mp4', TestMp4::bytes(320, 180, "fl{$k}"), 20, 'roh', TestMp4::bytes(322, 180, "fm{$k}"), "nothing of a film {$k}", 'Kontaktfilm', 'Das ist kein MP4-Video.'],
    ] as $ext => [$mime, $first, $home, $type, $good, $bad, $label, $why]) {
        $name = "frei-{$path}.{$ext}";
        $fid  = (int) $save($name, $mime, $first, $home)->getId();
        $docs()->move($fid, 12);
        $was = [$row($fid), $files($fid)];
        $got = $ends(static fn () => $put($fid, $name, $mime, $bad));
        check("P. {$path}, {$ext} overwritten in a folder without a list by bytes its type does not take: refused with the reason, nothing changed",
            $got === "Der Eintrag behält seinen Typ «{$label}», und dieser nimmt die neue Datei nicht. {$why}" && [$row($fid), $files($fid)] === $was && $row($fid)['profile'] === $type, $got . json_encode($row($fid)));
        $got = $ends(static fn () => $put($fid, $name, $mime, $good));
        check("P. … {$path}, {$ext}: by such a file it is replaced and keeps its type", $got === '' && $row($fid)['profile'] === $type && $row($fid)['mime_type'] === $mime && $sha($fid) === hash('sha256', $good) && (new MediaFile($docs()))->of($fid)['type'] === $type, $got . json_encode($row($fid)));
    }
    $k += 5;
}
$got = $ends(static fn () => $write['uploaded']((int) $row($fid)['id'] - 1, 'frei-generated.gif', 'image/gif', TestAnimation::gif(60, 32) . str_repeat("\0", 5000)));
check('P. … above the limit of the type: refused too', str_ends_with($got, 'Animation: grösser als 4 KB.'), $got);

// Where the recorded name is no type (another partition, a config without it), nobody judges: the name goes with the bytes.
$gone = (int) $save('weg.json', 'application/json', TestAnimation::lottie(90, 50), 22)->getId();
$docs()->move($gone, 18);
$held = (int) $save('bleibt.json', 'application/json', TestAnimation::lottie(91, 50), 22)->getId();
$docs()->move($held, 18);
check('P. a passed file in a partition without its type: no pass-through file there, the name stays', $row($gone)['profile'] === 'bewegt' && (new MediaFile($docs()))->of($gone) === null);
foreach (['uploaded' => static fn () => $over($gone, 'weg.json', 'application/json', $evil, 18),
    'generated' => static fn () => SaveService::create()->replace($docs()->get($gone), $evil, new SaveRequest(originalName: 'weg.json', mimeType: 'application/json', folderId: 18))] as $path => $work) {
    $record = json_decode((string) file_get_contents($documentsFile), true);
    foreach ($record as &$one) { if ($one['id'] === $gone) { $one['profile'] = 'bewegt'; $one['checksum'] = str_repeat('0', 64); } }
    unset($one);
    file_put_contents($documentsFile, json_encode($record));
    removeTree($site . '/var/cache');
    bootTypes();
    $got = $ends($work);
    check("P. … overwritten there ({$path}) by a file no type judged: stored, without the name", $got === '' && $sha($gone) === hash('sha256', $evil) && $row($gone)['profile'] === null, $got . json_encode($row($gone)));
}
$docs()->move($gone, 12);
$docs()->move($held, 12);
check('P. … and back where the type is: the replaced one is a plain file, the other still passed through', (new MediaFile($docs()))->of($gone) === null && $docs()->passTypeOf($docs()->get($gone)) === null && $docs()->passTypeOf($docs()->get($held))?->name === 'bewegt');
check('P. … into the folder that has it: judged, refused', $ends(static fn () => $docs()->move($gone, 22)) === "{$takes}. {$script}");
$legacy = (int) $save('alt.jpg', 'image/jpeg', $jpeg(66, 50), 13)->getId();
$docs()->move($legacy, 12, false);
$over($legacy, 'alt.jpg', 'image/jpeg', $jpeg(67, 50), 12);
check('P. … a picture of an ordinary profile keeps its name when it is overwritten', $row($legacy)['profile'] === 'alt');

// Moves: judged as an upload into the target would be.
$animation = $save('zug.gif', 'image/gif', TestAnimation::gif(50, 33), 12);
$aid       = (int) $animation->getId();
check('P. a GIF in a folder without a list has no type; moved into one that passes it, it gets it', $animation->getProfile() !== 'animation' && $ends(static fn () => $docs()->move($aid, 19)) === '' && $row($aid)['profile'] === 'animation' && $row($aid)['image'] === []);
check('P. … into a list that does not: refused and it stays', $ends(static fn () => $docs()->move($aid, 5)) === $all && $row($aid)['folder_id'] === 19);
check('P. … into a folder without a list: as it is, the name stays', $ends(static fn () => $docs()->move($aid, 12)) === '' && $row($aid)['profile'] === 'animation');
check('P. … into another pass-through type of its kind: that name, no byte changed', ($h = $sha($aid)) !== '' && $ends(static fn () => $docs()->move($aid, 21)) === '' && $row($aid)['profile'] === 'alles' && $sha($aid) === $h);
$still = (int) $save('ruhe.jpg', 'image/jpeg', $jpeg(95, 120), 21)->getId();
check('P. a passed JPG moved where image types are: computed as one', $ends(static fn () => $docs()->move($still, 19)) === '' && $row($still)['profile'] === 'hoch' && isset($row($still)['variants']['h60']), json_encode($row($still)));
check('P. … and back where only a pass-through type is: its record names that, the image record goes', $ends(static fn () => $docs()->move($still, 21)) === '' && $row($still)['profile'] === 'alles' && $row($still)['image'] === []);
$ruhe = (int) $save('halt.gif', 'image/gif', TestAnimation::stillGif(21, 22), 12)->getId();
check('P. a still GIF does not move beside image types', str_contains($ends(static fn () => $docs()->move($ruhe, 19)), 'Dieser Ordner nimmt') && $row($ruhe)['folder_id'] === 12);
$plain = (int) $save('kurz.mp4', 'video/mp4', TestMp4::bytes(320, 180, 'kurz'), 12)->getId();
check('P. a plain film moved: not where a video type judges, but where one passes it', str_contains($ends(static fn () => $docs()->move($plain, 19)), 'Dieser Ordner nimmt') && $ends(static fn () => $docs()->move($plain, 20)) === '' && $row($plain)['profile'] === 'roh');

// The helpers' answers: exactly one of the three knows a document.
$answers = static fn (int $id): array => [(new MediaSrcset($docs()))->of($id) !== null, (new MediaVideo($docs()))->of($id) !== null, (new MediaFile($docs()))->of($id) !== null];
$ids     = array_column(json_decode((string) file_get_contents($documentsFile), true), null, 'id');
$by      = static fn (string $name): int => (int) current(array_filter($ids, static fn (array $d): bool => $d['original_name'] === $name))['id'];
check('P. a picture answers mediaSrcset() alone, a display video mediaVideo(), a passed file mediaFile()', [$answers($by('generated-t.jpg')), $answers($by('generated-t.mp4')), $answers($id), $answers($by('generated-roh.mp4')), $answers($by('generated-foto.jpg'))]
    === [[true, false, false], [false, true, false], [false, false, true], [false, false, true], [false, false, true]], json_encode([$answers($by('generated-t.jpg')), $answers($by('generated-t.mp4')), $answers($id), $answers($by('generated-roh.mp4')), $answers($by('generated-foto.jpg'))]));
$file = (new MediaFile($docs()))->of($by('generated-roh.mp4'));
check('P. mediaFile(): address, type, mime, size of a film', $file !== null && str_starts_with($file['url'], '/media/webseite/kontakt/generated-roh.mp4?v=') && [$file['type'], $file['mime'], $file['ext'], $file['width'], $file['height']] === ['roh', 'video/mp4', 'mp4', 320, 180], json_encode($file));

// A changed list: the file stays, the Drive says so.
$config = $site . '/project-override/src/App/Config/folderTypesConfig.inc.php';
$was    = (string) file_get_contents($config);
$change = static function (string $code) use ($config, $site): void {
    file_put_contents($config, $code);
    removeTree($site . '/var/cache');
    bootTypes();
};
$change(str_replace("2 => 'animation',", '', $was));
$svc = $docs();
check('P. the type taken out of the list: the mark, the file as it was, still answered', $svc->passMarks($svc->get($id)) === ['type-changed' => 'Typ passt nicht zum Ordner'] && $row($id) === $state[0] && (new MediaFile($svc))->of($id) !== null, json_encode($svc->passMarks($svc->get($id))));
check('P. … and a rebuild still leaves it alone', $svc->recomputeImage($id)['status'] === 'skipped' && [$row($id), $files($id)] === $state);
$change($was);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "\nG. A folder renamed or moved\n";
$folders = static fn (): FolderService => FolderService::create();
$slug    = static fn (int $id): string => array_column(json_decode((string) file_get_contents($site . '/data/documents/folders.json'), true), 'slug', 'id')[$id];
$got = $ends(static fn () => $folders()->rename(5, 'Titelbild'));
check('G. a listed folder with documents renamed out of its list: refused, one document named', str_starts_with($got, 'Der Ordner bekäme andere Typen und ist nicht leer: «') && $slug(5) === 'kachel', $got);
check('G. the folder above it would do the same: the way down to the folder named', preg_match('/^«Projekte › [^«]+ › Kachel» bekäme andere Typen/u', $ends(static fn () => $folders()->rename(3, 'Werke'))) === 1 && $slug(3) === 'projekte');
check('G. the project between them is free: the list stays', $ends(static fn () => $folders()->rename(4, 'Haus am Fluss')) === '' && $slug(4) === 'haus-am-fluss' && names($rule(5)->list) === ['hoch', 'quer', 'film']);
check('G. … a new spelling with the same slug too', $ends(static fn () => $folders()->rename(5, 'Kachel!')) === '' && $slug(5) === 'kachel', $ends(static fn () => $folders()->rename(5, 'Kachel!')));
check('G. an empty folder is renamed freely, out of a list and into one', $ends(static fn () => $folders()->rename(9, 'Entwurf')) === '' && $rule(9)->list === null && $ends(static fn () => $folders()->rename(9, 'Kachel')) === '' && $rule(9)->list !== null);
check('G. a folder with documents brought INTO a list: refused', str_starts_with($ends(static fn () => $folders()->move(12, 11)), 'Der Ordner bekäme andere Typen'));
$got = $ends(static fn () => $folders()->move(5, 12));
check('G. moved out of its list: refused', str_starts_with($got, 'Der Ordner bekäme andere Typen'), $got);
$got = $ends(static fn () => $folders()->move(4, 10));
check('G. the project moved where the config gives the tile folder the same types in another order: it goes', $got === '' && names($rule(5)->list) === ['quer', 'hoch', 'film'], $got);
check('G. … nothing was lost or marked by it', $docs()->waitingForImagesIn(4) === [] && $ends(static fn () => $folders()->move(4, 3)) === '');
$save('bild.jpg', 'image/jpeg', $jpeg(100, 100), 7);
check('G. … with a picture in «Bilder», which «archiv» does not list: refused for that folder', str_contains($ends(static fn () => $folders()->move(4, 10)), '› Bilder» bekäme') && $rule(7)->list !== null);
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
