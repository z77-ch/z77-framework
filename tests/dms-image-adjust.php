<?php

/**
 * «Bild anpassen» and the Drive's image-type work (documents.md DMS-IMAGE-OUT-001 stage 5,
 * image-tool-bauplan §8, §10, §13, §15 Q8). What is load-bearing:
 *
 *   (A) the gates: the dialog's actions are fetched (`#[Fetch]` = the global CSRF gate, POST where
 *       they change something), the two picture addresses plain GETs; the service needs `manage`
 *       on the document — read is not enough, a denial reads as not found, for every entry; the
 *       region a queue refreshes instead of the Drive's panes (the media picker) is a plain name;
 *   (B) the dialog's state: the type, its aspect and largest size, the centre crop, the type's
 *       own values per format, the formats this machine writes, the stamp;
 *   (C) validation, nothing written on a refusal: a crop outside the picture, of another shape,
 *       not four integers, none for a picture of another shape; a foreign format, quality or
 *       sharpening; a transparent picture into JPG;
 *   (D) «Übernehmen»: the crop within 1 % snapped to the type exactly, the record written
 *       (`cropAuto` false, the person, a new stamp), the choice stores deviations only (a value
 *       equal to the type's is none, PNG takes no quality), the variants follow the choice; a
 *       stale stamp is refused and changes nothing;
 *   (E) the preview files: the stage, the master kept per crop, one preview at a time, only names
 *       the store wrote are served, gone after apply and after discard, swept after an hour; the
 *       preview is throttled per person;
 *   (F) gaps closed in stage 5: a legacy rebuild drops the image-type record (5a); a transparent
 *       picture into a JPG type is skipped by the rebuild and waits for «Bild anpassen»;
 *   (G) the slug on a move (owner 2026-12-28): into an image-type folder a picture whose slug is
 *       taken there (whatever its extension) gets the next free one, as at upload (`foto` →
 *       `foto-2`) — a single move, a move without recompute (several documents) and a folder move
 *       (its pictures that now share one address); a legacy target keeps the rule per extension;
 *       the static copy at the old address goes;
 *   (H) a stale image-type document (its profile lost `format`, not rebuilt yet) never lets the
 *       original into the srcset (5b), a legacy picture without large sizes still does;
 *   (I) the Drive recomputes waiting pictures by itself or not (`dmsConfig['recomputeWaitingImages']`,
 *       DMS-RECOMPUTE-BAR-001): on by default and for a project file without the key. Off: no bar
 *       with «Neu rechnen», no loop after a folder move or a profile change, the marks stay; a move
 *       of documents recomputes either way. The bar carries the fragment's own classes;
 *   (J) kept stock (CONTENT-AREA-FOLDER-001 stage 4): a kept picture is in no bar and no loop, its row says
 *       «Alter Stand»; «Bild anpassen» needs `manage` as ever, and «Übernehmen» ends the mark.
 *
 * A temp installation (file persistence, no database, no HTTP server); the person is a fake
 * AuthService that the test switches.
 *
 * Run: php tests/dms-image-adjust.php
 */

$repo = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($repo . '/vendor/autoload.php')) {
    fwrite(STDERR, "dms-image-adjust: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
if (!extension_loaded('gd')) {
    fwrite(STDERR, "dms-image-adjust: GD is needed (the Drive's previews).\n");
    exit(2);
}
require $repo . '/vendor/autoload.php';
require_once $repo . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
require __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/TestJpeg.php';

use Z77\Core\DI;
use Z77\Core\Exception\NotFoundException;
use Z77\Module\Dms\Images\ImageAdjustPreview;
use Z77\Module\Dms\Images\ImageMarks;
use Z77\Module\Dms\Images\ImageProfile;
use Z77\Module\Dms\Images\ImageProfileRegistry;
use Z77\Module\Dms\Images\MediaSrcset;
use Z77\Module\Dms\Services\Authz;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Module\Dms\Services\FolderService;
use Z77\Module\Dms\Services\ImageAdjustRefused;
use Z77\Module\Dms\Services\ImageAdjustService;
use Z77\Module\Dms\Services\SaveRequest;
use Z77\Module\Dms\Services\SaveService;
use Z77\Module\Dms\Ui\ImageAdjustTrait;
use Z77\Shared\Attributes\Fetch;
use Z77\Shared\Attributes\HttpMethod;
use Z77\Shared\Throttle\FileThrottle;

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? " — {$got}" : '') . "\n"; }
}

/** The exception class a call ends with, '' when it returns. */
function thrown(callable $work): string
{
    try {
        $work();
        return '';
    } catch (\Throwable $e) {
        return $e::class;
    }
}

/** The kind of an ImageAdjustRefused a call ends with, '' otherwise (with the class when another). */
function refusedAs(callable $work): string
{
    try {
        $work();
        return '';
    } catch (ImageAdjustRefused $e) {
        return $e->kind;
    } catch (\Throwable $e) {
        return $e::class . ': ' . $e->getMessage();
    }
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

/** A PNG with an alpha channel: transparent around an opaque square, or opaque everywhere. */
function alphaPng(int $w, int $h, bool $transparent): string
{
    $img = imagecreatetruecolor($w, $h);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 20, 90, 200, $transparent ? 127 : 0));
    imagefilledrectangle($img, intdiv($w, 4), intdiv($h, 4), intdiv($w * 3, 4), intdiv($h * 3, 4), imagecolorallocatealpha($img, 230, 40, 40, 0));
    ob_start();
    imagepng($img);

    return (string) ob_get_clean();
}

// ═══════════════════════════════════════════════════════════════════════════════════
echo "A. The gates of the dialog's actions\n";
$attrs = static function (string $method): array {
    $m = new ReflectionMethod(ImageAdjustTrait::class, $method);
    $fetch = $m->getAttributes(Fetch::class) !== [];
    $verbs = [];
    foreach ($m->getAttributes(HttpMethod::class) as $a) {
        $verbs = array_merge($verbs, $a->newInstance()->methods);
    }

    return [$fetch, $verbs];
};
foreach (['adjustApplyAction', 'adjustPreviewAction', 'adjustDiscardAction'] as $method) {
    [$fetch, $verbs] = $attrs($method);
    check("A. {$method}: fetched (global CSRF gate), POST only", $fetch && $verbs === ['POST'], json_encode($verbs));
}
[$fetch, $verbs] = $attrs('adjustAction');
check('A. adjustAction: fetched, GET only', $fetch && $verbs === ['GET'], json_encode($verbs));
foreach (['adjustStageAction', 'adjustFileAction'] as $method) {
    [, $verbs] = $attrs($method);
    check("A. {$method}: GET only (an <img> loads it)", $verbs === ['GET'], json_encode($verbs));
}
$traitSource = (string) file_get_contents($repo . '/packages/module-dms/src/Ui/ImageAdjustTrait.php');
check('A. the three POSTs check the per-entity token', substr_count($traitSource, "validateEntityToken(trim((string) (\$body['entity_csrf'] ?? '')), 'document', \$id)") === 3);
check('A. no superglobal in the trait (Rule 4)', preg_match('/\$_(GET|POST|SERVER|REQUEST)\b/', $traitSource) === 0);
// The region a queue refreshes instead of the Drive's panes (the media picker's grid, 2026-12-28):
// only a plain DOM name passes — it ends up in the selector `refresh-region` builds.
$regionHost = new class { use ImageAdjustTrait; };
$region     = static fn (mixed $value): ?string => (new ReflectionMethod($regionHost, 'adjustRegion'))->invoke(null, $value);
check('A. the region of a queue: a plain name, else none', $region('dms-pick-fld2-list') === 'dms-pick-fld2-list'
    && $region('x"] body [y') === null && $region('1a') === null && $region('') === null && $region(['x']) === null && $region(null) === null);

// ═══════════════════════════════════════════════════════════════════════════════════
$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-image-adjust-' . getmypid() . '-' . bin2hex(random_bytes(3));
mkdir($base, 0777, true);
register_shutdown_function(static function () use ($base): void {
    removeTree($base);
});

$site = $base . '/site';
realFlowSite($site, $repo, [
    ['id' => 9, 'username' => 'chef', 'name' => 'Max Muster', 'email' => 'max@example.ch', 'password_hash' => 'x', 'roles' => ['superUser'], 'sort_key' => 0],
    ['id' => 12, 'username' => 'erna', 'name' => 'Erna Muster', 'email' => 'erna@example.ch', 'password_hash' => 'x', 'roles' => ['admin'], 'sort_key' => 1],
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
$kachelSizes = ['t300' => ['w' => 300, 'h' => 200], 't600' => ['w' => 600, 'h' => 400]];
file_put_contents($site . '/project-override/src/App/Config/imageProfilesConfig.inc.php', "<?php\nreturn " . var_export(['front' => [
    'kachel' => ['format' => 'webp'] + $kachelSizes,
    'band'   => ['format' => 'jpg', 'b400' => ['w' => 400]],
    'alt'    => ['w400' => ['w' => 400]],
], 'studio' => ['default' => ['format' => 'webp'] + $kachelSizes, 'klein' => ['w200' => ['w' => 200]]]], true) . ";\n");
/** The folders that list a type. */
$setLists = static function (array $front) use ($site): void {
    file_put_contents($site . '/project-override/src/App/Config/folderTypesConfig.inc.php', "<?php\nreturn " . var_export(['front' => $front], true) . ";\n");
    removeTree($site . '/var/cache');
};
$lists = ['kachel' => ['kachel'], 'band' => ['band'], 'beides' => ['kachel', 'band']];
$setLists($lists + ['see' => ['kachel']]);

// 1 Drive › 2 front (public) › 3 kachel (WebP 3:2) · 4 band (JPG, no aspect) · 5 alt, 6 ablage (legacy)
// · 7 mappe (no profile of its own, inside ablage) · 8 see (kachel, for 5a) · 10 beides (kachel and band);
// 9 studio: a partition whose `default` is an image type.
$folder = static fn (int $id, ?int $parent, string $name, array $extra = []): array => $extra + ['id' => $id, 'name' => $name, 'active' => true, 'slug' => strtolower($name), 'delivery_mode' => null, 'sort_key' => $id, 'parent_id' => $parent, 'system' => false];
mkdir($site . '/data/documents', 0777, true);
file_put_contents($site . '/data/documents/folders.json', json_encode([
    $folder(1, null, 'Drive', ['key' => 'drive', 'system' => true]),
    $folder(2, 1, 'front', ['delivery_mode' => 'public']),
    $folder(3, 2, 'kachel'),
    $folder(4, 2, 'band'),
    $folder(5, 2, 'alt', ['profile' => 'alt']),
    $folder(6, 2, 'ablage', ['profile' => 'alt']),
    $folder(7, 6, 'mappe'),
    $folder(8, 2, 'see'),
    $folder(9, 1, 'studio'),
    $folder(10, 2, 'beides'),
], JSON_PRETTY_PRINT));
$documentsFile = $site . '/data/documents/documents.json';
file_put_contents($documentsFile, '[]');
// erna reads the whole partition, manages nothing.
file_put_contents($site . '/data/documents/access_control.json', json_encode([
    ['id' => 1, 'resource_type' => 'folder', 'resource_id' => 2, 'subject_type' => 'user', 'subject_id' => '12', 'rights' => 'read'],
], JSON_PRETTY_PRINT));

define('ABS_BASE_PATH', $site);
ini_set('log_errors', '1');
ini_set('error_log', $base . '/php.log');
final class ImageAdjustFakeAuth
{
    public static int $id = 9;

    public function getCurrentUser(): \Z77\Shared\Auth\AuthUser
    {
        return self::$id === 9
            ? new \Z77\Shared\Auth\AuthUser(['id' => 9, 'user_name' => 'chef', 'roles' => ['superUser'], 'realm' => \Z77\Shared\Auth\AuthUser::REALM_BACKEND])
            : new \Z77\Shared\Auth\AuthUser(['id' => 12, 'user_name' => 'erna', 'roles' => ['admin'], 'realm' => \Z77\Shared\Auth\AuthUser::REALM_BACKEND]);
    }
}
$wire = static fn () => DI::getInstance(true)
    ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
    ->set('FileFinder', fn ($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
    ->set('ConfigManager', fn ($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
    ->set('ModuleManager', fn ($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
    ->set('I18n', fn ($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
    ->set('DataSourceResolver', fn () => new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File']), true)
    ->set('UnifiedEntityManager', fn ($c) => new \Z77\Persistence\Resolver\UnifiedEntityManager($c->get('DataSourceResolver')), true)
    ->set('AuthService', fn () => new ImageAdjustFakeAuth(), true);
$wire();
DI::getCacheManager()->setCacheDir($site . '/var/cache');

$stored = static function (int $id) use ($documentsFile): array {
    foreach (json_decode((string) file_get_contents($documentsFile), true) as $doc) {
        if ($doc['id'] === $id) {
            return $doc;
        }
    }

    return [];
};
$req  = static fn (string $name, string $mime, int $folderId, array $extra = []): SaveRequest => new SaveRequest(...['originalName' => $name, 'mimeType' => $mime, 'folderId' => $folderId] + $extra);
$keys = static function (array $variants): array {
    $names = array_map('strval', array_keys($variants));
    sort($names);

    return $names;
};
$previewDir = static fn (int $id): string => "{$site}/var/lib/dms/preview/{$id}";
$previewFiles = static function (int $id) use ($previewDir): array {
    $names = array_map('basename', glob($previewDir($id) . '/*') ?: []);
    sort($names);

    return $names;
};

$docs   = DocumentService::create();
$square = TestJpeg::quadrants(900, 900);
$foto   = $docs->saveGenerated($square, $req('foto.jpg', 'image/jpeg', 3));
$fid    = (int) $foto->getId();
$legacy = $docs->saveGenerated($square, $req('wiese.jpg', 'image/jpeg', 5));
$adjust = ImageAdjustService::create();

// ── gates ──
ImageAdjustFakeAuth::$id = 12;
check('A. erna reads the picture', DocumentService::create()->get($fid) !== null);
check('A. … but «Bild anpassen» is not offered to her (no manage)', !ImageAdjustService::create()->offers($foto));
foreach ([
    'state'   => static fn () => ImageAdjustService::create()->state($fid),
    'stage'   => static fn () => ImageAdjustService::create()->stage($fid),
    'preview' => static fn () => ImageAdjustService::create()->preview($fid, null, '', '', ''),
    'apply'   => static fn () => ImageAdjustService::create()->apply($fid, null, '', '', '', '', 12),
    'file'    => static fn () => ImageAdjustService::create()->file($fid, 'p-' . str_repeat('a', 24) . '.webp'),
    'discard' => static fn () => ImageAdjustService::create()->discard($fid),
] as $entry => $call) {
    check("A. {$entry}() without manage: not found", thrown($call) === NotFoundException::class, thrown($call));
}
ImageAdjustFakeAuth::$id = 9;
check('A. offered to the super-user for a picture of an image-type folder', $adjust->offers($foto));
check('A. not offered in a legacy folder', !$adjust->offers($legacy) && thrown(static fn () => $adjust->state((int) $legacy->getId())) === NotFoundException::class);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "B. The dialog's state\n";
$state = $adjust->state($fid);
check('B. the type, its aspect, its largest size', $state['type']->name === 'kachel' && abs((float) $state['aspect'] - 1.5) < 1e-9 && $state['target'] === ['w' => 600, 'h' => 400], json_encode($state['target']));
check('B. the centre crop, marked automatic, not in shape', $state['crop'] === ['x' => 0, 'y' => 150, 'w' => 900, 'h' => 600] && $state['cropAuto'] === true && $state['inShape'] === false, json_encode($state['crop']));
check('B. the type\'s own values per format', $state['defaults'] === ['format' => 'webp', 'sharpen' => 'medium', 'quality' => ['jpg' => 60, 'webp' => 75]], json_encode($state['defaults']));
check('B. no choice yet, the formats this machine writes, not transparent', $state['choice'] === ['format' => null, 'quality' => null, 'sharpen' => null]
    && in_array('webp', $state['formats'], true) && in_array('jpg', $state['formats'], true) && $state['transparent'] === false, json_encode($state['formats']));
check('B. one type in the list: no other candidate', array_column($state['types'], 'name') === ['kachel']);
check('B. the stamp is the record\'s', $state['seenAt'] !== '' && $state['seenAt'] === ($stored($fid)['image']['at'] ?? null));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "C. Validation — nothing written on a refusal\n";
$seen   = $state['seenAt'];
$before = (string) file_get_contents($documentsFile);
$crop   = static fn (int $x, int $y, int $w, int $h): array => ['x' => (string) $x, 'y' => (string) $y, 'w' => (string) $w, 'h' => (string) $h];
foreach ([
    'a crop outside the picture'         => [$crop(100, 0, 900, 600), '', '', ''],
    'a crop of another shape'            => [$crop(0, 0, 600, 600), '', '', ''],
    'a crop with a negative number'      => [['x' => '-1', 'y' => '0', 'w' => '600', 'h' => '400'], '', '', ''],
    'a crop with a fraction'             => [['x' => '0', 'y' => '0', 'w' => '600.5', 'h' => '400'], '', '', ''],
    'a crop with a missing number'       => [['x' => '0', 'y' => '0', 'w' => '600', 'h' => ''], '', '', ''],
    'no crop for a picture of another shape' => [null, '', '', ''],
    "format 'gif'"                       => [$crop(0, 150, 900, 600), 'gif', '', ''],
    "format 'jpeg'"                      => [$crop(0, 150, 900, 600), 'jpeg', '', ''],
    'quality 65 (no step)'               => [$crop(0, 150, 900, 600), '', '65', ''],
    "quality '75abc'"                    => [$crop(0, 150, 900, 600), '', '75abc', ''],
    "sharpening 'extra'"                 => [$crop(0, 150, 900, 600), '', '', 'extra'],
    "sharpening 'Medium'"                => [$crop(0, 150, 900, 600), '', '', 'Medium'],
] as $label => [$c, $f, $q, $s]) {
    $kind = refusedAs(static fn () => $adjust->apply($fid, $c, $f, $q, $s, $seen, 9));
    check("C. {$label}: refused as invalid", $kind === ImageAdjustRefused::INVALID, $kind);
}
check('C. … and the preview refuses the same', refusedAs(static fn () => $adjust->preview($fid, $crop(100, 0, 900, 600), '', '', '')) === ImageAdjustRefused::INVALID);
check('C. … nothing written', file_get_contents($documentsFile) === $before);

$glass = $docs->saveGenerated(alphaPng(300, 200, true), $req('glas.png', 'image/png', 3));
$gid   = (int) $glass->getId();
$gstate = $adjust->state($gid);
check('C. a transparent picture: the state says so, already in shape', $gstate['transparent'] === true && $gstate['inShape'] === true);
check('C. … JPG refused for it', refusedAs(static fn () => $adjust->apply($gid, null, 'jpg', '', '', $gstate['seenAt'], 9)) === ImageAdjustRefused::INVALID);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "D. «Übernehmen»\n";
$adjust->apply($fid, $crop(0, 0, 900, 601), '', '', '', $seen, 9);
$row = $stored($fid);
check('D. a crop within 1 % snapped to the type exactly', ($row['image']['crop'] ?? null) === ['x' => 0, 'y' => 0, 'w' => 900, 'h' => 600], json_encode($row['image']['crop'] ?? null));
check('D. the record: not automatic, the person, a new stamp, no choice', ($row['image']['cropAuto'] ?? null) === false && ($row['image']['by'] ?? null) === 9
    && is_string($row['image']['at'] ?? null) && $row['image']['at'] !== $seen && ($row['image']['choice'] ?? null) === [], json_encode($row['image'] ?? null));
check('D. the mark «Ausschnitt automatisch» is gone', !isset(DocumentService::create()->imageMarks(DocumentService::create()->get($fid))[ImageMarks::AUTO_CROP]));
check('D. the sizes as the type says', ($row['variants']['t600']['ext'] ?? '') === 'webp' && ($row['variants']['t600']['q'] ?? 0) === 75 && ($row['variants']['t600']['w'] ?? 0) === 600 && ($row['variants']['t600']['h'] ?? 0) === 400);

$staleSeen = $seen;
$seen      = (string) $row['image']['at'];
$before    = (string) file_get_contents($documentsFile);
check('D. a stale stamp is refused (someone else applied meanwhile)', refusedAs(static fn () => $adjust->apply($fid, $crop(0, 150, 900, 600), '', '', '', $staleSeen, 9)) === ImageAdjustRefused::STALE);
check('D. … and changes nothing', file_get_contents($documentsFile) === $before);

$adjust->apply($fid, $crop(0, 0, 900, 600), 'webp', '75', 'medium', $seen, 9);
$row = $stored($fid);
check('D. values equal to the type\'s are no deviation', ($row['image']['choice'] ?? null) === [], json_encode($row['image']['choice'] ?? null));
$seen = (string) $row['image']['at'];

$adjust->apply($fid, $crop(0, 0, 900, 600), 'jpg', '80', 'strong', $seen, 9);
$row = $stored($fid);
check('D. a deviation is stored as such', ($row['image']['choice'] ?? null) === ['format' => 'jpg', 'quality' => 80, 'sharpen' => 'strong'], json_encode($row['image']['choice'] ?? null));
check('D. … the sizes follow it: JPG 80, strong', ($row['variants']['t600']['ext'] ?? '') === 'jpg' && ($row['variants']['t600']['q'] ?? 0) === 80 && ($row['variants']['t600']['sharpen'] ?? '') === 'strong', json_encode($row['variants']['t600'] ?? null));
check('D. … the WebP blobs of before are gone', !is_file("{$site}/data/blobs/0/{$fid}/t600.webp") && is_file("{$site}/data/blobs/0/{$fid}/t600.jpg"));
$seen = (string) $row['image']['at'];

$adjust->apply($fid, $crop(0, 0, 900, 600), 'png', '80', '', $seen, 9);
$row = $stored($fid);
check('D. PNG takes no quality', ($row['image']['choice'] ?? null) === ['format' => 'png'] && ($row['variants']['t600']['ext'] ?? '') === 'png' && !isset($row['variants']['t600']['q']), json_encode($row['image']['choice'] ?? null));
$seen = (string) $row['image']['at'];

$adjust->apply($gid, null, 'png', '', '', $gstate['seenAt'], 9);
check('D. the transparent picture as PNG', ($stored($gid)['variants']['t300']['ext'] ?? '') === 'png');

$both  = $docs->saveGenerated(TestJpeg::quadrants(1200, 600), $req('beides.jpg', 'image/jpeg', 10));
$bid   = (int) $both->getId();
$state = $adjust->state($bid);
check('D. two types in the list: the picture\'s own first asked, both offered', $both->getProfile() === 'kachel' && $state['type']->name === 'kachel' && array_column($state['types'], 'name') === ['kachel', 'band'], json_encode(array_column($state['types'], 'name')));
$state = $adjust->state($bid, 'band');
check('D. … asked with the other one: its shape and values, nothing written', $state['type']->name === 'band' && $state['aspect'] === null && $state['defaults']['format'] === 'jpg' && $stored($bid)['profile'] === 'kachel');
check('D. … a type the folder does not list is refused', refusedAs(static fn () => $adjust->state($bid, 'alt')) === ImageAdjustRefused::INVALID && refusedAs(static fn () => $adjust->apply($bid, null, '', '', '', $state['seenAt'], 9, 'gibt-es-nicht')) === ImageAdjustRefused::INVALID);
$shown = $adjust->preview($bid, null, '', '', '', 'band');
check('D. … the preview is of the chosen type', $shown['ours']['format'] === 'jpg' && $shown['ours']['w'] === 400, json_encode($shown['ours']));
$adjust->apply($bid, null, '', '', '', $state['seenAt'], 9, 'band');
$row = $stored($bid);
check('D. … applied: the entry is of that type, the sizes of the other one are gone', $row['profile'] === 'band' && $keys($row['variants']) === ['b400', 'm', 's'] && DocumentService::create()->imageMarks(DocumentService::create()->get($bid)) === [], json_encode(array_keys($row['variants'])));
check('D. … and it keeps it: the rebuild finds nothing to do', DocumentService::create()->recomputeImage($bid)['status'] === SaveService::REBUILD_UNCHANGED && $adjust->state($bid)['type']->name === 'band');

// ═══════════════════════════════════════════════════════════════════════════════════
echo "E. The preview files\n";
$stage = $adjust->stage($fid);
check('E. the stage of step 1: a file of the store', is_file($stage['path']) && preg_match('/\Astage-[0-9a-f]{16}\.(webp|jpg)\z/', basename($stage['path'])) === 1 && str_starts_with($stage['mime'], 'image/'));
check('E. … computed once (a second call names the same file)', $adjust->stage($fid)['path'] === $stage['path']);
$p1 = $adjust->preview($fid, $crop(0, 150, 900, 600), '', '', '');
check('E. a preview: the master (PNG, the crop at the largest size) and ours', preg_match('/\Amaster-[0-9a-f]{16}\.png\z/', $p1['original']['name']) === 1 && $p1['original']['cropped'] === true
    && $p1['ours']['w'] === 600 && $p1['ours']['h'] === 400 && $p1['ours']['format'] === 'webp' && $p1['ours']['quality'] === 75 && $p1['ours']['bytes'] > 0, json_encode($p1));
check('E. … the document is not changed by a preview', ($stored($fid)['image']['at'] ?? null) === $seen);
$p2 = $adjust->preview($fid, $crop(0, 150, 900, 600), 'jpg', '90', 'light');
check('E. another value: the master kept, the earlier preview replaced', $p2['original']['name'] === $p1['original']['name'] && $p2['ours']['name'] !== $p1['ours']['name']
    && $p2['ours']['format'] === 'jpg' && $p2['ours']['quality'] === 90 && !in_array($p1['ours']['name'], $previewFiles($fid), true) && in_array($p2['ours']['name'], $previewFiles($fid), true), json_encode($previewFiles($fid)));
check('E. a file served by the name the store wrote', $adjust->file($fid, $p2['ours']['name'])['mime'] === 'image/jpeg' && $adjust->file($fid, $p2['original']['name'])['mime'] === 'image/png');
foreach (['../../../config/fileFinder.inc.php', 'p-' . str_repeat('a', 24) . '.jpg', $p2['ours']['name'] . '/..', 'orig.jpg'] as $name) {
    check("E. no file for the name '{$name}'", thrown(static fn () => $adjust->file($fid, $name)) === NotFoundException::class);
}
check('E. no file of another document by a name of this one', thrown(static fn () => $adjust->file($gid, $p2['ours']['name'])) === NotFoundException::class);
$adjust->discard($fid);
check('E. discard: the files of the picture are gone', !is_dir($previewDir($fid)), json_encode($previewFiles($fid)));
$adjust->preview($fid, $crop(0, 150, 900, 600), '', '', '');
check('E. a preview again …', $previewFiles($fid) !== []);
$adjust->apply($fid, $crop(0, 150, 900, 600), '', '', '', $seen, 9);
check('E. … and «Übernehmen»: the files are gone', !is_dir($previewDir($fid)));
$seen = (string) $stored($fid)['image']['at'];

$adjust->preview($gid, null, 'webp', '', '');
foreach (glob($previewDir($gid) . '/*') ?: [] as $file) {
    touch($file, time() - ImageAdjustPreview::MAX_AGE - 60);
}
ImageAdjustPreview::forInstallation()->sweep();
check('E. files older than an hour are swept, the empty directory too', !is_dir($previewDir($gid)));

$throttled = new ImageAdjustService(DocumentService::create(), SaveService::create(), Authz::create(), ImageAdjustPreview::forInstallation(), new FileThrottle($base . '/throttle'), 2, 3600);
$kinds = [];
for ($i = 0; $i < 3; $i++) {
    $kinds[] = refusedAs(static fn () => $throttled->preview($fid, $crop(0, 150, 900, 600), '', '', ''));
}
check('E. the preview is throttled per person (here 2 per window)', $kinds === ['', '', ImageAdjustRefused::THROTTLED], json_encode($kinds));
$adjust->discard($fid);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "F. Gaps closed in stage 5\n";
$see = $docs->saveGenerated($square, $req('see.jpg', 'image/jpeg', 8));
$sid = (int) $see->getId();
check('F. a picture of the type folder has its record', ($stored($sid)['image']['crop'] ?? null) !== null);
$setLists($lists);
$wire();
DI::getCacheManager()->setCacheDir($site . '/var/cache');
FolderService::create()->setProfile(8, 'alt');
$re = DocumentService::create()->recomputeImage($sid);
$row = $stored($sid);
check('F. 5a: the folder made legacy, the rebuild drops the record', $re['status'] === SaveService::REBUILD_CHANGED && ($row['image'] ?? []) === [] && str_contains($re['reason'], 'record'), json_encode($re));
check('F. … the legacy sizes by GD, the type\'s gone', $keys($row['variants'] ?? []) === ['m', 's', 'w400'], json_encode(array_keys($row['variants'] ?? [])));

$waiting = $docs->saveGenerated(alphaPng(300, 200, true), $req('fenster.png', 'image/png', 4, ['adjustEach' => true]));
$wid     = (int) $waiting->getId();
check('F. a transparent picture into the JPG type (switch on): «Fassungen fehlen»', isset(DocumentService::create()->imageMarks(DocumentService::create()->get($wid))[ImageMarks::MISSING]));
check('F. … the upload asked for «Bild anpassen»', SaveService::adjustRequested($wid));
$re = DocumentService::create()->recomputeImage($wid);
check('F. … the rebuild skips it and says why', $re['status'] === SaveService::REBUILD_SKIPPED && str_contains($re['reason'], 'transparent'), json_encode($re));
check('F. … it still waits for new versions', DocumentService::create()->waitsForImages(DocumentService::create()->get($wid)));
$wstate = $adjust->state($wid);
check('F. … the dialog knows it is transparent; JPG refused', $wstate['transparent'] === true && refusedAs(static fn () => $adjust->apply($wid, null, '', '', '', $wstate['seenAt'], 9)) === ImageAdjustRefused::INVALID);
$adjust->apply($wid, null, 'webp', '', '', $wstate['seenAt'], 9);
check('F. … as WebP: computed, the mark gone', ($stored($wid)['variants']['b400']['ext'] ?? '') === 'webp' && !isset(DocumentService::create()->imageMarks(DocumentService::create()->get($wid))[ImageMarks::MISSING])
    && !DocumentService::create()->waitsForImages(DocumentService::create()->get($wid)));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "G. The slug on a move (owner 2026-12-28)\n";
$moveDocs = DocumentService::create();
$png = $moveDocs->saveGenerated(alphaPng(900, 600, false), $req('foto.png', 'image/png', 5));
$pid = (int) $png->getId();
check('G. a legacy folder: «foto.png» takes the slug «foto»', $png->getSlug() === 'foto');
mkdir($site . '/public/media/front/alt', 0777, true);
$copy = $site . '/public/media/front/alt/foto.png';
file_put_contents($copy, 'static copy');
$moveDocs->move($pid, 3);
check('G. moved into the type folder where «foto.jpg» lives: «foto-2»', ($stored($pid)['slug'] ?? '') === 'foto-2', (string) ($stored($pid)['slug'] ?? ''));
check('G. … recomputed under the new slug, the static copy at the old address gone', isset($stored($pid)['variants']['t600']) && !is_file($copy));
check('G. … the picture that was there keeps its slug', ($stored($fid)['slug'] ?? '') === 'foto');

$second = $moveDocs->saveGenerated(alphaPng(900, 600, false), $req('foto.png', 'image/png', 5));
$sid2   = (int) $second->getId();
$moveDocs->move($sid2, 3, recompute: false);
check('G. a move of several documents (no recompute): «foto-3»', ($stored($sid2)['slug'] ?? '') === 'foto-3', (string) ($stored($sid2)['slug'] ?? ''));
check('G. … it waits for «Neu rechnen»', in_array($sid2, DocumentService::create()->waitingForImagesIn(3), true));

$moveDocs->saveGenerated($square, $req('haus.jpg', 'image/jpeg', 6));
$hausJpg = $moveDocs->saveGenerated($square, $req('haus.jpg', 'image/jpeg', 5));
$hausPng = $moveDocs->saveGenerated(alphaPng(900, 600, false), $req('haus.png', 'image/png', 5));
$moveDocs->move((int) $hausPng->getId(), 6);
$moveDocs->move((int) $hausJpg->getId(), 6);
check('G. into a legacy folder the rule per extension: «haus.png» keeps «haus», «haus.jpg» gets «haus-2»',
    ($stored((int) $hausPng->getId())['slug'] ?? '') === 'haus' && ($stored((int) $hausJpg->getId())['slug'] ?? '') === 'haus-2',
    ($stored((int) $hausPng->getId())['slug'] ?? '') . ' / ' . ($stored((int) $hausJpg->getId())['slug'] ?? ''));

$berg1 = $moveDocs->saveGenerated($square, $req('berg.jpg', 'image/jpeg', 7));
$berg2 = $moveDocs->saveGenerated(alphaPng(900, 600, false), $req('berg.png', 'image/png', 7));
check('G. inside the legacy folder «mappe» both pictures are «berg»', $berg1->getSlug() === 'berg' && $berg2->getSlug() === 'berg');
$refused = thrown(static fn () => FolderService::create()->move(7, 3));
check('G. … not movable under a folder with a list while it holds pictures', $refused === \Z77\Module\Dms\Services\FolderChangeRefused::class && ($stored((int) $berg2->getId())['slug'] ?? '') === 'berg', $refused);
FolderService::create()->move(7, 9);
check('G. moved where the partition\'s `default` is an image type: the first keeps «berg», the second gets «berg-2»',
    ($stored((int) $berg1->getId())['slug'] ?? '') === 'berg' && ($stored((int) $berg2->getId())['slug'] ?? '') === 'berg-2',
    ($stored((int) $berg1->getId())['slug'] ?? '') . ' / ' . ($stored((int) $berg2->getId())['slug'] ?? ''));
$wait = DocumentService::create()->waitingForImagesIn(9);
check('G. … both wait for «Neu rechnen» (the folder move recomputes nothing itself)', in_array((int) $berg1->getId(), $wait, true) && in_array((int) $berg2->getId(), $wait, true), json_encode($wait));
$re = DocumentService::create()->recomputeImage((int) $berg2->getId());
check('G. … recomputed without a collision', $re['status'] === SaveService::REBUILD_CHANGED, json_encode($re));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "H. A stale image-type document and the srcset (gap 5b)\n";
$stale = DocumentService::create()->saveGenerated($square, $req('turm.jpg', 'image/jpeg', 3));
// «kachel» lost its `format` (the project changed its config), the rebuild has not run yet: the
// registry the srcset reads holds it as a legacy profile.
$fresh    = DocumentService::create();
$srcset   = new MediaSrcset($fresh, new ImageProfileRegistry(['front' => [
    'kachel' => ImageProfile::fromConfig('kachel', $kachelSizes),
    'alt'    => ImageProfile::fromConfig('alt', ['w400' => ['w' => 400]]),
]]));
$staleDoc = $fresh->get((int) $stale->getId());
$legacyDoc = $fresh->get((int) $legacy->getId());
$widths   = static fn (?array $c): array => array_map(static fn (array $x): int => $x['w'], $c ?? []);
$withOrig = $srcset->candidates($legacyDoc);
check('H. control: a legacy picture without large sizes takes the original into its srcset', in_array(900, $widths($withOrig), true), json_encode($widths($withOrig)));
$noOrig = $srcset->candidates($staleDoc);
$origUrl = $fresh->publicUrl($staleDoc);
check('H. the stale image-type document never takes the original', $noOrig !== null && !in_array(900, $widths($noOrig), true)
    && !in_array($origUrl, array_column($noOrig, 'url'), true), json_encode($noOrig));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "I. The Drive recomputes waiting pictures, or not (DMS-RECOMPUTE-BAR-001)\n";
final class ImageAdjustFakeRequest
{
    public static array $get  = [];
    public static ?array $json = null; // null = GET

    public function getModule(): string { return 'backend'; }
    public function getGroup(): string { return 'documents'; }
    public function getLanguage(): string { return 'de'; }
    public function getGetParameter(string $name): mixed { return self::$get[$name] ?? null; }
    public function getJsonBody(): array { return self::$json ?? []; }
    public function isPost(): bool { return self::$json !== null; }
    public function isStateless(): bool { return true; }
}
final class ImageAdjustFakeSession
{
    public function get(string $key, mixed $default = null): mixed { return $default; }
    public function set(string $key, mixed $value): void {}
    public function remove(string $key): void {}
}
final class ImageAdjustFakeCsrf
{
    public function generateEntityToken(string $entity, int|string $id): string { return "token-{$entity}-{$id}"; }
    public function validateEntityToken(string $token, string $entity, int|string $id): bool { return $token === "token-{$entity}-{$id}"; }
    public function getToken(): string { return 'token'; }
}
/** The backend's Drive controller; only the flash messages are replaced. */
final class ImageAdjustDrive extends \Z77\Module\Backend\Ui\Controllers\Documents\DriveController
{
    public function __construct()
    {
        $this->messageService = new class extends \Z77\Core\Services\MessageService {
            public function __construct() {}
            public function pushFlash(string $type, string $text): void {}
        };
    }

    public function call(string $method, mixed ...$args): mixed
    {
        return (new ReflectionMethod(parent::class, $method))->invoke($this, ...$args);
    }
}
$dmsConfigFile = $site . '/project-override/src/App/Config/dmsConfig.inc.php';
$packageConfig = $repo . '/packages/module-dms/src/App/Config/dmsConfig.inc.php';
/** A fresh request on the Drive; $change = the project's own dmsConfig (PHP on $c), null = none. */
$driveWith = static function (?string $change) use ($site, $wire, $dmsConfigFile, $packageConfig): ImageAdjustDrive {
    if ($change === null) {
        @unlink($dmsConfigFile);
    } else {
        file_put_contents($dmsConfigFile, "<?php\n\$c = require " . var_export($packageConfig, true) . ";\n{$change}\nreturn \$c;\n");
    }
    removeTree($site . '/var/cache');
    $wire()->set('Request', fn () => new ImageAdjustFakeRequest(), true)
        ->set('SessionManager', fn () => new ImageAdjustFakeSession(), true)
        ->set('CsrfService', fn () => new ImageAdjustFakeCsrf(), true)
        ->set('Translator', fn () => new \Z77\Core\Services\Translator(), true);
    DI::getCacheManager()->setCacheDir($site . '/var/cache');
    ImageAdjustFakeRequest::$get  = [];
    ImageAdjustFakeRequest::$json = null;

    return new ImageAdjustDrive();
};
$off = "\$c['recomputeWaitingImages'] = false;";
/** The list pane of folder 3 as the Drive renders it. */
$listPane = static function (?string $change) use ($driveWith): array {
    $vm = $driveWith($change)->call('buildViewModel', 3, null);

    return ['vm' => $vm, 'html' => (new \Z77\Core\Services\TemplateRenderer('Z77\\Module\\Dms'))->partial('Documents/DriveController/_list', $vm)];
};
/** A POST to the Drive: the answer's status and the ids of its recompute loop, null without one. */
$post = static function (?string $change, string $action, array $get, array $json) use ($driveWith): array {
    $drive = $driveWith($change);
    ImageAdjustFakeRequest::$get  = $get;
    ImageAdjustFakeRequest::$json = $json;
    $answer = $drive->call($action);
    $read   = static fn (string $p): mixed => (new ReflectionProperty($answer, $p))->getValue($answer);
    $loop   = array_values(array_filter($read('commands'), static fn (array $c): bool => ($c['action'] ?? '') === 'dms-recompute'));

    return ['status' => (string) $read('status'), 'ids' => $loop[0]['ids'] ?? null];
};
$folderRow = static fn (int $id): array => array_column(json_decode((string) file_get_contents($site . '/data/documents/folders.json'), true), null, 'id')[$id] ?? [];

$hasBar  = static fn (array $pane): bool => str_contains($pane['html'], 'dms-filelist__waiting') && str_contains($pane['html'], 'data-dms-recompute=');
$hasMark = static fn (array $pane): bool => str_contains($pane['html'], 'Typ passt nicht zum Ordner');
check('I. the package dmsConfig ships it on', ((require $packageConfig)['recomputeWaitingImages'] ?? null) === true);
$pane = $listPane(null);
check('I. on: the bar with its button, for the waiting picture', $hasBar($pane) && in_array($sid2, $pane['vm']['recompute']['ids'] ?? [], true), json_encode($pane['vm']['recompute']));
check('I. … in the classes of the fragment, none of the backend', str_contains($pane['html'], 'class="dms-btn dms-btn--ghost" data-dms-recompute=') && !preg_match('/class="[^"]*\bbe-/', $pane['html']));
check('I. … the row carries its mark', $hasMark($pane));
check('I. a project file without the key: on', $hasBar($listPane("unset(\$c['recomputeWaitingImages']);")));
check('I. a value that is no boolean `true`: off', !$hasBar($listPane("\$c['recomputeWaitingImages'] = 'true';")));
$pane = $listPane($off);
check('I. off: neither bar nor button', $pane['vm']['recompute'] === null && !$hasBar($pane) && !str_contains($pane['html'], 'Neu rechnen'));
check('I. … the mark at the row stays, the picture still waits', $hasMark($pane) && in_array($sid2, DocumentService::create()->waitingForImagesIn(3), true));

// Folder 7 «mappe» lies in the partition 9, whose `default` is an image type: «berg» (b1) still has its
// legacy variants, «berg-2» (b2) was recomputed to the type. So b2 waits where the folder is legacy, b1
// where it is not. The commands are only read here, nothing runs the loop: both keep their variants.
[$b1, $b2] = [(int) $berg1->getId(), (int) $berg2->getId()];
$variants  = static fn (): array => [$stored($b1)['variants'], $stored($b2)['variants']];
$before    = $variants();
$profile   = static fn (?string $change, string $name): array => $post($change, 'folderEditAction', ['id' => 7], ['entity_csrf' => 'token-folder-7', 'name' => 'mappe', 'profile' => $name]);
$moveTo    = static fn (?string $change, int $target): array => $post($change, 'folderMoveAction', [], ['entity_csrf' => 'token-folder-7', 'id' => 7, 'folder_id' => $target]);

$re = $profile(null, 'klein');
check('I. on: another profile on the folder starts the loop for the picture that waits', $re['ids'] === [$b2] && ($folderRow(7)['profile'] ?? null) === 'klein', json_encode($re));
$re = $profile($off, '');
check('I. off: the profile is changed, no loop', $re['status'] === 'success' && $re['ids'] === null && ($folderRow(7)['profile'] ?? null) === null, json_encode($re));
check('I. … although a picture waits, with its mark', DocumentService::create()->waitingForImagesIn(7) === [$b1] && isset(DocumentService::create()->imageMarks(DocumentService::create()->get($b1))[ImageMarks::TYPE_CHANGED]));
$re = $moveTo(null, 6);
check('I. on: a folder move starts the loop', $re['ids'] === [$b2] && ($folderRow(7)['parent_id'] ?? null) === 6, json_encode($re));
$re = $moveTo($off, 9);
check('I. off: the folder is moved, no loop', $re['status'] === 'success' && $re['ids'] === null && ($folderRow(7)['parent_id'] ?? null) === 9, json_encode($re));
check('I. … although a picture waits', DocumentService::create()->waitingForImagesIn(7) === [$b1]);
check('I. … and no variant of the folder changed', $variants() == $before);

[$h1, $h2] = [(int) $hausJpg->getId(), (int) $hausPng->getId()];
$re = $post($off, 'bulkMoveAction', [], ['ids' => "{$h1},{$h2}", 'folder_id' => 3]);
check('I. off: a move of several documents still starts its loop', $re['ids'] === [$h1, $h2], json_encode($re));
$re = $post($off, 'bulkMoveAction', [], ['ids' => (string) $h1, 'folder_id' => 4]);
check('I. off: a move of one document still recomputes in the request', $re['status'] === 'success' && $re['ids'] === null && isset($stored($h1)['variants']['b400']), json_encode($re));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "J. Kept stock in the Drive\n";
$keep = static function (int ...$ids): void {
    foreach ($ids as $id) {
        $doc = DocumentService::create()->get($id);
        $doc->setKept('2026-12-30T08:00:00+00:00');
        DI::getUnifiedEntityManager()->persist($doc);
        DI::getUnifiedEntityManager()->flush();
    }
};
check('J. before: it waits', in_array($sid2, $listPane(null)['vm']['recompute']['ids'] ?? [], true));
$keep($sid2);
$pane = $listPane(null);
$file = array_column($pane['vm']['files'], null, 'id')[$sid2] ?? [];
check('J. a kept picture: not in the bar, «Alter Stand» at its row and nothing else', !in_array($sid2, $pane['vm']['recompute']['ids'] ?? [], true) && ($file['marks'] ?? null) === ['Alter Stand'] && str_contains($pane['html'], '<span>Alter Stand</span>'), json_encode($file));
$vm = $driveWith(null)->call('buildViewModel', 3, $sid2);
check('J. … its details name the mark, not the sizes of a type it does not have', ($vm['preview']['marks'] ?? null) === ['Alter Stand'] && $vm['preview']['imageType'] === null && $vm['preview']['imageOutput'] === null && $vm['preview']['adjustUrl'] !== null, json_encode($vm['preview'] ?? null));

$driveWith(null);
$keep($b1, $b2);
$before = $variants();
$re = $profile(null, 'klein');
check('J. another profile on the folder: no loop', $re['status'] === 'success' && $re['ids'] === null, json_encode($re));
$re = $moveTo(null, 6);
check('J. a folder move: no loop', $re['status'] === 'success' && $re['ids'] === null, json_encode($re));

$driveWith(null);
$keep($h2);
DocumentService::create()->move($h1, 5);
$kept = $stored($h2)['variants'];
$re   = $post(null, 'bulkMoveAction', [], ['ids' => "{$h1},{$h2}", 'folder_id' => 4]);
check('J. a move of several: the loop takes the other one only', $re['ids'] === [$h1] && $stored($h2)['folder_id'] === 4 && $stored($h2)['variants'] == $kept, json_encode($re));
$re = $post(null, 'bulkMoveAction', [], ['ids' => (string) $h2, 'folder_id' => 5]);
check('J. a move of one: moved, not recomputed', $re['ids'] === null && $stored($h2)['folder_id'] === 5 && $stored($h2)['variants'] == $kept);
$drive = $driveWith(null);
ImageAdjustFakeRequest::$json = ['id' => $h2];
$answer = $drive->call('recomputeImageAction');
$data   = (new ReflectionProperty($answer, 'data'))->getValue($answer);
check('J. a request for it all the same: `kept`, nothing done', ($data['status'] ?? null) === SaveService::REBUILD_KEPT && $stored($h2)['variants'] == $kept && $variants() == $before, json_encode($data));

$driveWith(null);
DocumentService::create()->move($h2, 3);
ImageAdjustFakeAuth::$id = 12;
$driveWith(null);
$why = thrown(static fn () => ImageAdjustService::create()->apply($h2, null, '', '', '', '', 12));
ImageAdjustFakeAuth::$id = 9;
$driveWith(null);
check('J. «Bild anpassen» without `manage`: not found, still kept', $why === NotFoundException::class && ($stored($h2)['kept'] ?? null) !== null, $why);
$state = ImageAdjustService::create()->state($h2);
check('J. … opening the dialog changes nothing', $state['type']->name === 'kachel' && ($stored($h2)['kept'] ?? null) !== null && $stored($h2)['variants'] == $kept);
$crop = $state['crop'];
ImageAdjustService::create()->apply($h2, $crop, '', '', '', $state['seenAt'], 9);
check('J. «Übernehmen»: computed to the type of the folder, the mark gone', ($stored($h2)['kept'] ?? null) === null && $stored($h2)['profile'] === 'kachel' && isset($stored($h2)['variants']['t300']), json_encode($stored($h2)));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
