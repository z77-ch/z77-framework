<?php

/**
 * The poster of a plain video on every byte path (documents.md DMS-POSTER-GEN-001,
 * video-type-bauplan stage 1). What is load-bearing:
 *
 *   (A) generated: `saveGenerated()` hands the poster on and the save path computes it — the same
 *       ladder, dimensions and files as an upload; the original's bytes stay as given;
 *   (B) uploaded (assembled file, the real `UploadService`): poster computed; without a poster none;
 *       a folder that lists image types only takes no video, new or overwritten;
 *   (C) overwritten, both paths (`replaceFromUpload()` behind `UploadService`, `replace()`): the
 *       new poster replaces the old one in record, dimensions and files, id and slug stay, the
 *       static copy of the old poster is gone; an overwrite without a poster keeps no old one;
 *   (D) a bad poster (no picture, a cut-off picture, a PDF sent as poster) never fails the video, on no path;
 *   (E) a kind that takes no poster ignores the bytes; an image keeps its own variants.
 *
 * Runs on a temp installation (file persistence, no database, no network).
 *
 * Run: php tests/run.php dms-video-poster
 */

$repo = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($repo . '/vendor/autoload.php')) {
    fwrite(STDERR, "dms-video-poster: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
if (!function_exists('imagejpeg')) {
    fwrite(STDERR, "dms-video-poster: GD with JPEG support is missing.\n");
    exit(2);
}
require $repo . '/vendor/autoload.php';
require_once $repo . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
require __DIR__ . '/support/real-flow-site.php';

use Z77\Core\DI;
use Z77\Module\Dms\Entities\Document;
use Z77\Module\Dms\Images\ImageProfileRegistry;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Module\Dms\Services\SaveRequest;
use Z77\Module\Dms\Services\SaveService;
use Z77\Module\Dms\Services\UploadService;
use Z77\Shared\Auth\AuthUser;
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

// ── the temp installation ───────────────────────────────────────────────────────────
$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-video-poster-' . getmypid() . '-' . bin2hex(random_bytes(3));
$site = $base . '/site';
mkdir($base . '/in', 0777, true);
register_shutdown_function(static function () use ($base): void {
    removeTree($base);
});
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
file_put_contents($site . '/project-override/src/App/Config/imageProfilesConfig.inc.php', "<?php\nreturn " . var_export(['front' => [
    'kachel' => ['format' => 'webp', 't300' => ['w' => 300, 'h' => 200]],
]], true) . ";\n");
file_put_contents($site . '/project-override/src/App/Config/folderTypesConfig.inc.php', "<?php\nreturn " . var_export(['front' => ['kachel' => ['kachel']]], true) . ";\n");

// 1 Drive › 2 front (public, no profile) › 3 kachel (lists an image type).
$folder = static fn (int $id, ?int $parent, string $name, array $extra = []): array => $extra + ['id' => $id, 'name' => $name, 'active' => true, 'slug' => strtolower($name), 'delivery_mode' => null, 'sort_key' => $id, 'parent_id' => $parent, 'system' => false];
mkdir($site . '/data/documents', 0777, true);
file_put_contents($site . '/data/documents/folders.json', json_encode([
    $folder(1, null, 'Drive', ['key' => 'drive', 'system' => true]),
    $folder(2, 1, 'front', ['delivery_mode' => 'public']),
    $folder(3, 2, 'kachel'),
], JSON_PRETTY_PRINT));
$documentsFile = $site . '/data/documents/documents.json';
file_put_contents($documentsFile, '[]');
file_put_contents($site . '/data/documents/access_control.json', '[]');

define('ABS_BASE_PATH', $site);
ini_set('log_errors', '1');
ini_set('error_log', $base . '/php.log');
final class VideoPosterFakeAuth
{
    public function getCurrentUser(): AuthUser
    {
        return new AuthUser(['id' => 9, 'user_name' => 'chef', 'roles' => ['superUser'], 'realm' => AuthUser::REALM_BACKEND]);
    }
}
DI::getInstance(true)
    ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
    ->set('FileFinder', fn ($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
    ->set('ConfigManager', fn ($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
    ->set('ModuleManager', fn ($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
    ->set('I18n', fn ($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
    ->set('DataSourceResolver', fn () => new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File']), true)
    ->set('UnifiedEntityManager', fn ($c) => new \Z77\Persistence\Resolver\UnifiedEntityManager($c->get('DataSourceResolver')), true)
    ->set('AuthService', fn () => new VideoPosterFakeAuth(), true);
DI::getCacheManager()->setCacheDir($site . '/var/cache');

// ── fixtures and readers ────────────────────────────────────────────────────────────
/** Enough of an MP4 for the content sniff; the server never looks further into a plain video. */
$mp4 = static fn (string $payload): string => "\0\0\0\x18ftypmp42\0\0\0\0mp42isom" . pack('N', 8 + strlen($payload)) . 'mdat' . $payload;

/** A one-colour JPEG: 'red' and 'blue' tell the old poster from the new one in the pixels. */
$picture = static function (int $w, int $h, string $colour): string {
    $img = imagecreatetruecolor($w, $h);
    imagefilledrectangle($img, 0, 0, $w - 1, $h - 1, $colour === 'red' ? imagecolorallocate($img, 255, 0, 0) : imagecolorallocate($img, 0, 0, 255));
    ob_start();
    imagejpeg($img, null, 90);

    return (string) ob_get_clean();
};
$n = 0;
$file = static function (string $name, string $bytes) use ($base, &$n): UploadedFile {
    $path = $base . '/in/' . (++$n) . '.tmp';
    file_put_contents($path, $bytes);

    return new UploadedFile($name, $path, strlen($bytes));
};
$upload = static fn (string $name, string $bytes, ?string $poster, int $folderId = 2, bool $overwrite = false): Document => UploadService::create()->saveAssembled(
    $file($name, $bytes), $folderId, false, 9, $overwrite, $poster === null ? null : $file('poster.jpg', $poster),
);
$request = static fn (string $name, string $mime, ?string $poster, int $folderId = 2): SaveRequest => new SaveRequest(
    originalName: $name, mimeType: $mime, folderId: $folderId, createdBy: 9, posterBytes: $poster,
);

/** The record as written to disk, not the object in memory. */
$stored = static function (Document $doc) use ($documentsFile): array {
    foreach (json_decode((string) file_get_contents($documentsFile), true) as $row) {
        if ($row['id'] === $doc->getId()) {
            return $row;
        }
    }

    return [];
};
$blobDir = static fn (Document $doc): string => "{$site}/data/blobs/0/{$doc->getId()}";
$blobs   = static function (Document $doc) use ($blobDir): array {
    $names = array_map('basename', glob($blobDir($doc) . '/*') ?: []);
    sort($names);

    return $names;
};
$ladder = array_map(static fn ($spec): string => $spec->name, array_values(ImageProfileRegistry::fromConfig()->admin()->variants));
sort($ladder);
$posterBlobs = array_map(static fn (string $name): string => $name . '.jpg', $ladder);
$withPoster  = [...$posterBlobs, 'orig.mp4'];
sort($withPoster);

/** '' when record, dimensions, files and pixels are exactly this poster's; else what differs. */
$posterIs = static function (Document $doc, int $w, int $h, string $colour) use ($stored, $blobs, $blobDir, $ladder, $withPoster): string {
    $row   = $stored($doc);
    $names = array_map('strval', array_keys($row['variants'] ?? []));
    sort($names);
    if ($names !== $ladder) {
        return 'variants ' . json_encode($names);
    }
    if ([$row['width'] ?? null, $row['height'] ?? null] !== [$w, $h]) {
        return 'dimensions ' . json_encode([$row['width'] ?? null, $row['height'] ?? null]);
    }
    if ($blobs($doc) !== $withPoster) {
        return 'files ' . json_encode($blobs($doc));
    }
    foreach ($row['variants'] as $name => $variant) {
        $path = $blobDir($doc) . "/{$name}.jpg";
        $size = getimagesize($path);
        if ($size === false || $size[0] !== $variant['w'] || $size[1] !== $variant['h'] || ($variant['ext'] ?? '') !== 'jpg') {
            return "{$name}: file and record differ";
        }
        if (abs($size[0] / $size[1] - $w / $h) > 0.02) {
            return "{$name}: aspect {$size[0]}x{$size[1]}";
        }
        $img = imagecreatefromjpeg($path);
        $rgb = imagecolorsforindex($img, imagecolorat($img, intdiv($size[0], 2), intdiv($size[1], 2)));
        if (($rgb['red'] > $rgb['blue'] ? 'red' : 'blue') !== $colour) {
            return "{$name}: another picture";
        }
    }

    return '';
};
/** '' when the video is stored without any poster. */
$noPoster = static function (Document $doc) use ($stored, $blobs): string {
    $row = $stored($doc);

    return ($row['variants'] ?? null) === [] && ($row['width'] ?? null) === null && ($row['height'] ?? null) === null && $blobs($doc) === ['orig.mp4']
        ? '' : json_encode([$row['variants'] ?? null, $row['width'] ?? null, $row['height'] ?? null, $blobs($doc)]);
};
$original = static fn (Document $doc): string => (string) file_get_contents($blobDir($doc) . '/orig.' . $doc->getExt());

$red  = $picture(800, 450, 'red');   // landscape
$blue = $picture(600, 800, 'blue');  // upright: the dimensions tell the posters apart too
$cut  = substr($red, 0, 60);         // starts like a JPEG, ends before its size

// ═══════════════════════════════════════════════════════════════════════════════════
echo "A. Generated\n";
$film = $mp4('generated');
$doc  = DocumentService::create()->saveGenerated($film, $request('erzeugt.mp4', 'video/mp4', $red));
$got  = $posterIs($doc, 800, 450, 'red');
check('A. a generated video gets the poster: variants, dimensions, files', $got === '', $got);
check('A. … source `generated`, kind video, the original as given', ($stored($doc)['source'] ?? '') === 'generated' && ($stored($doc)['kind'] ?? '') === 'video' && $original($doc) === $film);
$got = $posterIs(SaveService::create()->save($mp4('saved'), $request('gespeichert.mp4', 'video/mp4', $blue)), 600, 800, 'blue');
check('A. `save()` itself computes it too', $got === '', $got);
$got = $noPoster(DocumentService::create()->saveGenerated($mp4('plain'), $request('ohne.mp4', 'video/mp4', null)));
check('A. without a poster: no variants, no dimensions', $got === '', $got);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "B. Uploaded\n";
$film = $mp4('uploaded');
$up   = $upload('film.mp4', $film, $red);
$got  = $posterIs($up, 800, 450, 'red');
check('B. an uploaded video gets the poster', $got === '', $got);
check('B. … the original as sent', $original($up) === $film);
$bare = $upload('nackt.mp4', $mp4('bare'), null);
$got  = $noPoster($bare);
check('B. without a poster: no variants, no dimensions', $got === '', $got);
// A folder that lists image types only takes no video (DMS-FOLDER-KEY-001).
$count   = count(json_decode((string) file_get_contents($documentsFile), true));
$refused = static function (callable $work): string {
    try {
        $work();
    } catch (\RuntimeException $e) {
        return $e->getMessage();
    }

    return '';
};
$got = $refused(static fn () => $upload('neu.mp4', $mp4('typed'), $red, 3));
check('B. in a folder of image types: a new video is refused', str_contains($got, 'nimmt nur Kachel (Bild) auf'), $got);
$got = $refused(static fn () => DocumentService::create()->saveGenerated($mp4('typed generated'), $request('erzeugt.mp4', 'video/mp4', $red, 3)));
check('B. … a generated one alike, and nothing is stored', str_contains($got, 'nimmt nur Kachel (Bild) auf') && count(json_decode((string) file_get_contents($documentsFile), true)) === $count, $got);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "C. Overwritten\n";
$before = $stored($up);
$static = $site . '/public/media/front/film.s.jpg';
@mkdir(dirname($static), 0777, true);
copy($blobDir($up) . '/s.jpg', $static);
$film  = $mp4('overwritten');
$again = $upload('film.mp4', $film, $blue, 2, true);
$after = $stored($up);
check('C. the same document: id, slug and creation stay', $again->getId() === $up->getId() && $after['slug'] === $before['slug'] && $after['created_at'] === $before['created_at']);
$got = $posterIs($again, 600, 800, 'blue');
check('C. the new poster replaces the old one', $got === '', $got);
check('C. … the original and its checksum are the new file\'s', $original($again) === $film && $after['checksum'] === hash('sha256', $film));
check('C. … the static copy of the old poster is gone', !is_file($static) || file_get_contents($static) === file_get_contents($blobDir($again) . '/s.jpg'));
$got = $posterIs($upload('nackt.mp4', $mp4('bare 2'), $red, 2, true), 800, 450, 'red');
check('C. a video that had no poster gets one', $got === '', $got);
$got = $noPoster($upload('film.mp4', $mp4('overwritten without'), null, 2, true));
check('C. overwritten without a poster: the old one is not kept', $got === '', $got);
// A video from before the rule: its record is put into the folder of image types past the gate.
$typed = $upload('alt.mp4', $mp4('typed'), $red);
$rows  = json_decode((string) file_get_contents($documentsFile), true);
foreach ($rows as &$row) {
    if ($row['id'] === $typed->getId()) {
        $row['folder_id'] = 3;
    }
}
unset($row);
file_put_contents($documentsFile, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
$got = $refused(static fn () => $upload('alt.mp4', $mp4('typed 2'), $blue, 3, true));
check('C. a video already in a folder of image types: not overwritten, file and poster stay', str_contains($got, 'nimmt nur Kachel (Bild) auf') && $original($typed) === $mp4('typed') && $posterIs($typed, 800, 450, 'red') === '', $got . ' ' . $posterIs($typed, 800, 450, 'red'));

$film = $mp4('replaced');
$got  = $posterIs(SaveService::create()->replace($doc, $film, $request('erzeugt.mp4', 'video/mp4', $blue)), 600, 800, 'blue');
check('C. `replace()` (bytes): the new poster replaces the old one', $got === '' && $original($doc) === $film, $got);
$got = $noPoster(SaveService::create()->replace($doc, $mp4('replaced without'), $request('erzeugt.mp4', 'video/mp4', null)));
check('C. `replace()` without a poster: the old one is not kept', $got === '', $got);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "D. A bad poster never fails the video\n";
foreach (['text' => 'not a picture', 'a cut-off JPEG' => $cut, 'a PDF' => "%PDF-1.4\n%%EOF", 'nothing in it' => ''] as $label => $bad) {
    $slug  = 'bad' . md5($label);
    $steps = [
        'generated'   => static fn (): Document => DocumentService::create()->saveGenerated($mp4($slug . 1), $request($slug . 'g.mp4', 'video/mp4', $bad)),
        'uploaded'    => static fn (): Document => $upload($slug . '.mp4', $mp4($slug . 2), $bad),
        'overwritten' => static fn (): Document => $upload($slug . '.mp4', $mp4($slug . 3), $bad, 2, true),
        'replaced'    => static fn (): Document => SaveService::create()->replace($doc, $mp4($slug . 4), $request('erzeugt.mp4', 'video/mp4', $bad)),
    ];
    foreach ($steps as $path => $work) {
        try {
            $got = $noPoster($work());
        } catch (\Throwable $e) {
            $got = $e::class . ': ' . $e->getMessage();
        }
        check("D. {$label}, {$path}: the video is stored, without a poster", $got === '', $got);
    }
}

// ═══════════════════════════════════════════════════════════════════════════════════
echo "E. Kinds that take no poster\n";
$pdf = DocumentService::create()->saveGenerated("%PDF-1.4\n%%EOF", $request('beleg.pdf', 'application/pdf', $red));
check('E. a generated PDF ignores the poster bytes', $stored($pdf)['variants'] === [] && ($stored($pdf)['width'] ?? null) === null && $blobs($pdf) === ['orig.pdf'], json_encode($blobs($pdf)));
SaveService::create()->replace($pdf, "%PDF-1.5\n%%EOF", $request('beleg.pdf', 'application/pdf', $red));
check('E. … replaced alike', $stored($pdf)['variants'] === [] && $blobs($pdf) === ['orig.pdf'], json_encode($blobs($pdf)));
$image = DocumentService::create()->saveGenerated($red, $request('bild.jpg', 'image/jpeg', $blue));
$pixel = imagecreatefromjpeg($blobDir($image) . '/s.jpg');
$rgb   = imagecolorsforindex($pixel, imagecolorat($pixel, 5, 5));
check('E. an image keeps its own variants and dimensions', [$stored($image)['width'], $stored($image)['height']] === [800, 450] && $rgb['red'] > $rgb['blue']);
$log = is_file($base . '/php.log') ? (string) file_get_contents($base . '/php.log') : '';
check('E. nothing was written to the PHP error log', $log === '', substr($log, 0, 400));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
