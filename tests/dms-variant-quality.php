<?php

/**
 * Image variants: quality, progressive JPEG and the rebuild of stored documents
 * (documents.md DMS-VARIANT-QUALITY-001). What is load-bearing:
 *
 *   (A) a variant's `q` is an integer from 1 to 100, nothing cast; a typo throws; `sharpen` is a
 *       boolean of the PROFILE, handed to its variants;
 *   (B) the processor: without any setting quality 90 as before, the same pixels, only
 *       progressive; the installation value applies where a variant names none, the
 *       variant's own `q` wins; PNG stays lossless and not interlaced; a profile without
 *       sharpening gives lighter variants, with it the bytes are as before;
 *   (C) the rebuild through the real CLI entry on a temp installation: the trial run writes
 *       nothing; `--apply` writes the variants the rules produce now, removes one no longer
 *       produced and the static copies, leaves original and checksum alone; a second
 *       `--apply` changes nothing at all; another installation quality changes exactly the
 *       variants without an own `q`; an invalid installation quality refuses to run;
 *   (D) the `?v=` token of a variant moves with the variant's bytes, a variant's from before
 *       the stamp stays on the document checksum; an image original's token is the public
 *       copy's (checksum + pipeline version, ADR-016 addendum 2026-12-26);
 *   (E) public image originals without metadata and the EXIF orientation (ADR-016 addendum
 *       2026-12-26): a save of an Orientation-6 photo into a public folder stores the
 *       display-oriented size, turns every variant and makes the public copy at once; the
 *       public copy is turned and carries no GPS or camera tag, while the signed-in read
 *       hands out the original as stored; Orientation 1 strips without touching a pixel;
 *       token and ETag differ from the original's; an image format without a public copy is
 *       not delivered (404, nothing copied); the rebuild turns legacy variants, corrects the
 *       size and removes a static copy that still carries the original's metadata — trial run
 *       writes nothing, a second `--apply` changes nothing.
 *
 * Run: php tests/dms-variant-quality.php
 */

$repo = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($repo . '/vendor/autoload.php')) {
    fwrite(STDERR, "dms-variant-quality: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
if (!function_exists('imagejpeg') || !function_exists('imagepng')) {
    fwrite(STDERR, "dms-variant-quality: the GD extension with JPEG and PNG support is missing.\n");
    exit(2);
}
require $repo . '/vendor/autoload.php';
require_once $repo . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
require __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/TestJpeg.php';

use Z77\Core\DI;
use Z77\Core\Exception\NotFoundException;
use Z77\Core\Http\Response\FileResponse;
use Z77\Module\Dms\Images\GdImageProcessor;
use Z77\Module\Dms\Images\ImageProfile;
use Z77\Module\Dms\Images\ProcessedVariant;
use Z77\Module\Dms\Images\VariantSpec;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Module\Dms\Services\SaveRequest;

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

/** SOF2 = progressive, SOF0 = baseline. Neither marker can occur inside the entropy-coded data. */
function isProgressiveJpeg(string $bytes): bool
{
    return str_starts_with($bytes, "\xFF\xD8") && str_contains($bytes, "\xFF\xC2") && !str_contains($bytes, "\xFF\xC0");
}

/** The decoded pixels as one comparable string. */
function pixels(string $bytes): string
{
    $img = imagecreatefromstring($bytes);
    ob_start();
    imagegd($img);

    return hash('sha256', (string) ob_get_clean());
}

/** A photo-like picture: soft colour fields, edges and grain. The same picture on every run. */
function photo(int $w, int $h): \GdImage
{
    mt_srand(7);
    $small = imagecreatetruecolor(intdiv($w, 16), intdiv($h, 16));
    for ($y = 0; $y < imagesy($small); $y++) {
        for ($x = 0; $x < imagesx($small); $x++) {
            imagesetpixel($small, $x, $y, imagecolorallocate($small, mt_rand(30, 230), mt_rand(30, 230), mt_rand(30, 230)));
        }
    }
    $img = imagecreatetruecolor($w, $h);
    imagecopyresampled($img, $small, 0, 0, 0, 0, $w, $h, imagesx($small), imagesy($small));
    for ($i = 0; $i < 200; $i++) {
        imageline($img, mt_rand(0, $w), mt_rand(0, $h), mt_rand(0, $w), mt_rand(0, $h), imagecolorallocate($img, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
    }
    for ($i = 0; $i < 60000; $i++) {
        $x   = mt_rand(0, $w - 1);
        $y   = mt_rand(0, $h - 1);
        $rgb = imagecolorat($img, $x, $y);
        $d   = mt_rand(-12, 12);
        $f   = static fn (int $v): int => max(0, min(255, $v + $d));
        imagesetpixel($img, $x, $y, imagecolorallocate($img, $f(($rgb >> 16) & 255), $f(($rgb >> 8) & 255), $f($rgb & 255)));
    }

    return $img;
}

$encode = static function (\GdImage $img, string $ext, int $quality = 90): string {
    ob_start();
    $ext === 'png' ? imagepng($img) : imagejpeg($img, null, $quality);

    return (string) ob_get_clean();
};

$source = photo(1800, 1200);
$jpeg   = $encode($source, 'jpg', 85);
$png    = $encode(photo(320, 200), 'png');

// ═══════════════════════════════════════════════════════════════════════════════════
echo "A. A variant's quality\n";
check('A. without `q` the variant names no quality', VariantSpec::fromConfig('w800', ['w' => 800])->quality === null);
check('A. `q` 78 is taken', VariantSpec::fromConfig('w1400', ['w' => 1400, 'q' => 78])->quality === 78);
check('A. the limits 1 and 100 are taken', VariantSpec::fromConfig('a', ['w' => 1, 'q' => 1])->quality === 1 && VariantSpec::fromConfig('a', ['w' => 1, 'q' => 100])->quality === 100);
foreach (['0' => 0, '101' => 101, '-5' => -5, "'78'" => '78', '7.5' => 7.5, 'true' => true, "'high'" => 'high', '[]' => []] as $label => $bad) {
    check("A. `q` {$label} throws", thrown(static fn () => VariantSpec::fromConfig('w800', ['w' => 800, 'q' => $bad])) === \InvalidArgumentException::class);
}
check('A. the constructor refuses a quality out of range too', thrown(static fn () => new VariantSpec('w800', 800, quality: 0)) === \InvalidArgumentException::class);
$profile = ImageProfile::fromConfig('slider', ['w1400' => ['w' => 1400, 'q' => 78], 'w800' => ['w' => 800]]);
check('A. a profile carries the `q` of each variant', $profile->variant('w1400')?->quality === 78 && $profile->variant('w800')?->quality === null);
check('A. a profile sharpens unless it says otherwise', $profile->sharpen === true && $profile->variant('w800')?->sharpen === true);
$soft = ImageProfile::fromConfig('slider', ['sharpen' => false, 'w800' => ['w' => 800]]);
check('A. `sharpen` false on the profile reaches its variants and is no variant itself', $soft->sharpen === false && $soft->variantNames() === ['w800'] && $soft->variant('w800')?->sharpen === false);
foreach (["'no'" => 'no', '0' => 0, '1' => 1, 'null' => null] as $label => $bad) {
    $got = thrown(static fn () => ImageProfile::fromConfig('slider', ['sharpen' => $bad, 'w800' => ['w' => 800]]));
    // null reads as «not set» (the `??` default), every other non-boolean throws
    check("A. profile `sharpen` {$label} " . ($bad === null ? 'is «not set»' : 'throws'), $bad === null ? $got === '' : $got === \InvalidArgumentException::class, $got);
}
check('A. `sharpen` on a single variant throws: the switch belongs to the profile', thrown(static fn () => ImageProfile::fromConfig('slider', ['w800' => ['w' => 800, 'sharpen' => false]])) === \InvalidArgumentException::class);
check('A. a profile with an invalid `q` throws', thrown(static fn () => ImageProfile::fromConfig('slider', ['w800' => ['w' => 800, 'q' => 120]])) === \InvalidArgumentException::class);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "B. The processor\n";
$specs = [new VariantSpec('w1400', 1400), new VariantSpec('w800', 800)];
$std   = (new GdImageProcessor())->generate($jpeg, 'jpg', $specs);
check('B. the default quality is 90', GdImageProcessor::DEFAULT_QUALITY === 90);
check('B. without any setting: both variants, sized as asked', isset($std['w1400'], $std['w800']) && $std['w1400']->width === 1400 && $std['w800']->width === 800);
check('B. … and progressive', isProgressiveJpeg($std['w1400']->bytes) && isProgressiveJpeg($std['w800']->bytes));
check('B. … the source itself was baseline (the check can tell the two apart)', !isProgressiveJpeg($jpeg));

// The same pixels as before: a variant at the source size is not resampled nor sharpened, so it is
// the source's pixels encoded at 90. Progressive and baseline hold the same coefficients.
$same     = (new GdImageProcessor())->generate($jpeg, 'jpg', [new VariantSpec('full', 1800)])['full'];
$decoded  = imagecreatefromstring($jpeg);
$baseline = $encode($decoded, 'jpg', 90);
check('B. without any setting the pixels are those of quality 90 as before', pixels($same->bytes) === pixels($baseline));
check('B. … and the progressive file is not heavier than the baseline one', strlen($same->bytes) <= strlen($baseline), strlen($same->bytes) . ' / ' . strlen($baseline));

$q78 = (new GdImageProcessor())->generate($jpeg, 'jpg', [new VariantSpec('w1400', 1400, quality: 78)])['w1400'];
check('B. a variant with `q` 78 is clearly lighter than at 90 (below 80 %)', strlen($q78->bytes) < 0.8 * strlen($std['w1400']->bytes), strlen($q78->bytes) . ' / ' . strlen($std['w1400']->bytes));
check('B. … and progressive', isProgressiveJpeg($q78->bytes));
$inst = (new GdImageProcessor(78))->generate($jpeg, 'jpg', [new VariantSpec('w1400', 1400), new VariantSpec('w800', 800, quality: 90)]);
check('B. the installation quality applies where the variant names none', $inst['w1400']->bytes === $q78->bytes);
check('B. … and the variant\'s own `q` wins over it', $inst['w800']->bytes === $std['w800']->bytes);
foreach ([0, 101, -1] as $bad) {
    check("B. an installation quality {$bad} throws", thrown(static fn () => new GdImageProcessor($bad)) === \InvalidArgumentException::class);
}

$plain = (new GdImageProcessor())->generate($jpeg, 'jpg', [new VariantSpec('w800', 800, sharpen: false)])['w800'];
check('B. a variant without sharpening is clearly lighter (below 90 %) and progressive', strlen($plain->bytes) < 0.9 * strlen($std['w800']->bytes) && isProgressiveJpeg($plain->bytes), strlen($plain->bytes) . ' / ' . strlen($std['w800']->bytes));
check('B. … with sharpening named explicitly the bytes are those of the default', (new GdImageProcessor())->generate($jpeg, 'jpg', [new VariantSpec('w800', 800, sharpen: true)])['w800']->bytes === $std['w800']->bytes);
check('B. … a variant at the source size is the same either way (nothing was scaled)', (new GdImageProcessor())->generate($jpeg, 'jpg', [new VariantSpec('full', 1800, sharpen: false)])['full']->bytes === $same->bytes);

$pngStd = (new GdImageProcessor())->generate($png, 'png', [new VariantSpec('s', 160)])['s'];
$pngLow = (new GdImageProcessor(40))->generate($png, 'png', [new VariantSpec('s', 160, quality: 20)])['s'];
check('B. PNG ignores the quality: byte-identical', $pngStd->bytes === $pngLow->bytes);
check('B. PNG is not interlaced', ord($pngStd->bytes[28]) === 0);
if (function_exists('imagewebp')) {
    ob_start();
    imagewebp($source, null, 90);
    $webp = (string) ob_get_clean();
    $w90  = (new GdImageProcessor())->generate($webp, 'webp', [new VariantSpec('w800', 800)])['w800'];
    $w60  = (new GdImageProcessor())->generate($webp, 'webp', [new VariantSpec('w800', 800, quality: 60)])['w800'];
    check('B. WebP follows the quality', strlen($w60->bytes) < strlen($w90->bytes), strlen($w60->bytes) . ' / ' . strlen($w90->bytes));
} else {
    echo "  ok   B. WebP — not checked, this GD has no WebP support\n";
    $pass++;
}
$meta = (new ProcessedVariant('w800', 'abc', 3, 2, 'jpg'))->toMeta();
check('B. a variant row carries its own content stamp', $meta === ['w' => 3, 'h' => 2, 'bytes' => 3, 'ext' => 'jpg', 'sum' => substr(hash('sha256', 'abc'), 0, 8)], json_encode($meta));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "C. Rebuild through the CLI entry\n";
$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-variant-quality-' . getmypid() . '-' . bin2hex(random_bytes(3));
$site = $base . '/site';
mkdir($base, 0777, true);
register_shutdown_function(static function () use ($base): void {
    removeTree($base);
});

realFlowSite($site, $repo, [
    ['id' => 9, 'username' => 'chef', 'name' => 'Max Muster', 'email' => 'max@example.ch', 'password_hash' => 'x', 'roles' => ['superUser'], 'sort_key' => 0],
]);
// The DMS on the installation, with a project override in front of the package.
$finder = (string) file_get_contents($site . '/config/fileFinder.inc.php');
file_put_contents($site . '/config/fileFinder.inc.php', str_replace(
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),",
    "'Z77\\\\Module\\\\Backend\\\\'  => \$entry('module-backend'),\n        'Z77\\\\Module\\\\Dms\\\\' => ['sourcePaths' => [ABS_BASE_PATH . '/project-override', \$packages . 'module-dms'], 'assetPaths' => [ABS_BASE_PATH . '/public/assets/dms']],",
    $finder
));
$modules = (string) file_get_contents($site . '/config/moduleManager.inc.php');
file_put_contents($site . '/config/moduleManager.inc.php', (string) preg_replace("/('backend' =>\s*array \(\s*\),)/", "$1\n    'dms' => array (),", $modules));

mkdir($site . '/project-override/src/App/Config', 0777, true);
file_put_contents($site . '/project-override/src/App/Config/imageProfilesConfig.inc.php', "<?php\nreturn " . var_export([
    'front' => ['slider' => ['w1400' => ['w' => 1400, 'q' => 78], 'w800' => ['w' => 800]]],
], true) . ";\n");
/** What the project's dmsConfig says about the quality; null = the project has no dmsConfig of its own. */
$setQuality = static function (mixed $quality) use ($site, $repo): void {
    $file = $site . '/project-override/src/App/Config/dmsConfig.inc.php';
    if ($quality === null) {
        @unlink($file);
    } else {
        file_put_contents($file, "<?php\n\$c = require " . var_export($repo . '/packages/module-dms/src/App/Config/dmsConfig.inc.php', true) . ";\n"
            . "\$c['imageVariantQuality'] = " . var_export($quality, true) . ";\nreturn \$c;\n");
    }
    removeTree($site . '/var/cache');
};

// 1 Drive › 2 front (public) › 3 slider (profile `slider`). Document 1: a photo with variants as an
// older version left them (baseline, no stamp) and one the profile no longer produces. Document 2:
// a PNG without variants. Document 3: a PDF.
$folder = static fn (int $id, ?int $parent, string $name, array $extra = []): array => $extra + ['id' => $id, 'name' => $name, 'active' => true, 'slug' => strtolower($name), 'delivery_mode' => null, 'sort_key' => $id, 'parent_id' => $parent, 'system' => false];
mkdir($site . '/data/documents', 0777, true);
file_put_contents($site . '/data/documents/folders.json', json_encode([
    $folder(1, null, 'Drive', ['key' => 'drive', 'system' => true]),
    $folder(2, 1, 'front', ['delivery_mode' => 'public']),
    $folder(3, 2, 'slider', ['profile' => 'slider']),
], JSON_PRETTY_PRINT));

$blobDir = static fn (int $id): string => "{$site}/data/blobs/0/{$id}";
$old800  = imagecreatetruecolor(800, 533);
imagecopyresampled($old800, $source, 0, 0, 0, 0, 800, 533, 1800, 1200);
$oldBytes = $encode($old800, 'jpg', 90);
$pdf      = "%PDF-1.4\n" . str_repeat('x', 91);
foreach ([1 => ['orig.jpg' => $jpeg, 'w800.jpg' => $oldBytes, 'alt.jpg' => $oldBytes], 2 => ['orig.png' => $png], 3 => ['orig.pdf' => $pdf]] as $id => $files) {
    mkdir($blobDir($id), 0777, true);
    foreach ($files as $name => $bytes) {
        file_put_contents($blobDir($id) . '/' . $name, $bytes);
    }
}
$row = static fn (int $id, string $slug, string $ext, string $mime, string $kind, string $bytes, array $variants = []): array => [
    'id' => $id, 'folder_id' => 3, 'display_name' => "{$slug}.{$ext}", 'original_name' => "{$slug}.{$ext}", 'ext' => $ext, 'mime_type' => $mime,
    'kind' => $kind, 'size_bytes' => strlen($bytes), 'checksum' => hash('sha256', $bytes), 'active' => true, 'slug' => $slug, 'sort_key' => $id, 'variants' => $variants,
];
$oldRow = ['w' => 800, 'h' => 533, 'bytes' => strlen($oldBytes), 'ext' => 'jpg'];
$documentsFile = $site . '/data/documents/documents.json';
file_put_contents($documentsFile, json_encode([
    $row(1, 'foto', 'jpg', 'image/jpeg', 'image', $jpeg, ['w800' => $oldRow, 'alt' => $oldRow]),
    $row(2, 'logo', 'png', 'image/png', 'image', $png),
    $row(3, 'vertrag', 'pdf', 'application/pdf', 'pdf', $pdf),
], JSON_PRETTY_PRINT));
file_put_contents($site . '/data/documents/access_control.json', '[]');

// A static copy of the old variant, as a public hit left it.
mkdir($site . '/public/media/front/slider', 0777, true);
$copy = $site . '/public/media/front/slider/foto.w800.jpg';
file_put_contents($copy, $oldBytes);

/** @return array{0: int, 1: string} exit code and output of the CLI entry, run from the project root */
$cli = static function (string ...$args) use ($site, $repo, $base): array {
    $cmd = array_merge([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'error_log=' . $base . '/cli.log', $repo . '/packages/module-dms/bin/dms-rebuild-variants.php'], $args);
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $site);
    $out  = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($proc), (string) $out];
};
/** Every blob file with its content hash: what is on the disk. */
$disk = static function () use ($site): array {
    $files = [];
    foreach (glob($site . '/data/blobs/0/*/*') ?: [] as $file) {
        $files[substr($file, strlen($site . '/data/blobs/0/'))] = hash_file('sha256', $file);
    }
    ksort($files);

    return $files;
};
$stored = static function (int $id) use ($documentsFile): array {
    foreach (json_decode((string) file_get_contents($documentsFile), true) as $doc) {
        if ($doc['id'] === $id) {
            return $doc;
        }
    }

    return [];
};

/** How many document rows of the CLI output carry this status. */
$rowsWith = static fn (string $out, string $status): int => (int) preg_match_all('/^\s*\d+\s+' . $status . '\s/m', $out);

$diskBefore = $disk();
$jsonBefore = (string) file_get_contents($documentsFile);
[$code, $out] = $cli();
check('C. the trial run ends with 0 and says it wrote nothing', $code === 0 && str_contains($out, 'TRIAL RUN'), "exit {$code}: {$out}");
check('C. … it names both images as `changed`, the PDF not at all', $rowsWith($out, 'changed') === 2 && !str_contains($out, 'vertrag'), $out);
check('C. … no blob, no record and no static copy was touched', $disk() === $diskBefore && file_get_contents($documentsFile) === $jsonBefore && is_file($copy));

[$code, $out] = $cli('--apply');
check('C. `--apply` ends with 0', $code === 0 && str_contains($out, 'written.'), "exit {$code}: {$out}");
$doc1 = $stored(1);
check('C. the photo has the variants the rules produce now: s, m and the profile\'s two', array_keys($doc1['variants'] ?? []) === ['s', 'm', 'w1400', 'w800'], json_encode(array_keys($doc1['variants'] ?? [])));
$allProgressive = true;
foreach (['s', 'm', 'w1400', 'w800'] as $name) {
    $allProgressive = $allProgressive && is_file($blobDir(1) . "/{$name}.jpg") && isProgressiveJpeg((string) file_get_contents($blobDir(1) . "/{$name}.jpg"));
}
check('C. … every one of them stored and progressive', $allProgressive);
check('C. … w1400 at its own `q` 78, w800 at the default 90', file_get_contents($blobDir(1) . '/w1400.jpg') === $q78->bytes && file_get_contents($blobDir(1) . '/w800.jpg') === $std['w800']->bytes);
check('C. … each row carries the stamp of its bytes', ($doc1['variants']['w800']['sum'] ?? '') === substr(hash('sha256', $std['w800']->bytes), 0, 8) && ($doc1['variants']['w800']['bytes'] ?? 0) === strlen($std['w800']->bytes));
check('C. the variant the profile no longer produces is gone', !is_file($blobDir(1) . '/alt.jpg'));
check('C. the original and the checksum are untouched', file_get_contents($blobDir(1) . '/orig.jpg') === $jpeg && ($doc1['checksum'] ?? '') === hash('sha256', $jpeg));
check('C. the document records the profile its variants follow', ($doc1['profile'] ?? null) === 'slider');
check('C. the static copy of the old bytes is gone', !is_file($copy));
check('C. the PNG got its variants, the PDF none', array_keys($stored(2)['variants'] ?? []) === ['s', 'm', 'w1400', 'w800'] && ($stored(3)['variants'] ?? null) === [] && glob($blobDir(3) . '/*') === [$blobDir(3) . '/orig.pdf']);

$diskApplied = $disk();
$jsonApplied = (string) file_get_contents($documentsFile);
file_put_contents($copy, $std['w800']->bytes); // a public hit refilled the copy
[$code, $out] = $cli('--apply');
check('C. a second `--apply`: both images `unchanged`', $code === 0 && $rowsWith($out, 'unchanged') === 2 && $rowsWith($out, 'changed') === 0, $out);
check('C. … nothing written: blobs, records and the static copy as they were', $disk() === $diskApplied && file_get_contents($documentsFile) === $jsonApplied && is_file($copy));

$setQuality(60);
[$code, $out] = $cli('--id=1');
check('C. another installation quality: the trial run names the photo `changed`, one row', $code === 0 && $rowsWith($out, 'changed') === 1 && str_contains($out, '1 image document(s)'), $out);
[$code, $out] = $cli('--apply', '--id=1');
$doc1q60 = $stored(1);
check('C. … applied: w800 is lighter and has a new stamp', $code === 0 && filesize($blobDir(1) . '/w800.jpg') < strlen($std['w800']->bytes) && $doc1q60['variants']['w800']['sum'] !== $doc1['variants']['w800']['sum'], $out);
check('C. … w1400 with its own `q` keeps bytes and stamp', file_get_contents($blobDir(1) . '/w1400.jpg') === $q78->bytes && $doc1q60['variants']['w1400'] === $doc1['variants']['w1400']);
check('C. … the static copy went again', !is_file($copy));
check('C. … the PNG of the other document was not touched (`--id`)', hash_file('sha256', $blobDir(2) . '/s.png') === $diskApplied['2/s.png']);

$diskQ60 = $disk();
$jsonQ60 = (string) file_get_contents($documentsFile);
$setQuality('78');
[$code, $out] = $cli('--apply');
check('C. an installation quality that is no integer: refused with exit 1, naming the key', $code === 1 && str_contains($out, 'imageVariantQuality'), "exit {$code}: {$out}");
$setQuality(0);
[$code, $out] = $cli('--apply');
check('C. an installation quality out of range: refused with exit 1', $code === 1 && str_contains($out, 'imageVariantQuality'), "exit {$code}: {$out}");
check('C. … and nothing was written', $disk() === $diskQ60 && file_get_contents($documentsFile) === $jsonQ60);
[$code, $out] = $cli('--force');
check('C. an unknown argument: refused with exit 1', $code === 1 && str_contains($out, 'unknown argument'), "exit {$code}: {$out}");
$setQuality(null);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "D. The version token of the public address\n";
define('ABS_BASE_PATH', $site);
ini_set('log_errors', '1');
ini_set('error_log', $base . '/cli.log');
final class VariantQualityFakeAuth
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
    ->set('DataSourceResolver', fn () => new \Z77\Persistence\Resolver\DataSourceResolver(['file' => 'File']), true)
    ->set('UnifiedEntityManager', fn ($c) => new \Z77\Persistence\Resolver\UnifiedEntityManager($c->get('DataSourceResolver')), true)
    ->set('AuthService', fn () => new VariantQualityFakeAuth(), true);
DI::getCacheManager()->setCacheDir($site . '/var/cache');

$docs     = DocumentService::create();
$photo    = $docs->get(1);
$checksum = substr(hash('sha256', $jpeg), 0, 8);
$cleanToken = DocumentService::publicOriginalToken(hash('sha256', $jpeg), 'image');
check('D. the original\'s address carries the public copy\'s token, not the checksum prefix',
    $docs->publicUrl($photo) === "/media/front/slider/foto.jpg?v={$cleanToken}" && $cleanToken !== $checksum, (string) $docs->publicUrl($photo));
check('D. … a document of another kind keeps the checksum prefix', DocumentService::publicOriginalToken(hash('sha256', $pdf), 'pdf') === substr(hash('sha256', $pdf), 0, 8));
check('D. a variant\'s address carries the variant\'s own stamp', $docs->publicUrl($photo, 'w800') === '/media/front/slider/foto.w800.jpg?v=' . $doc1q60['variants']['w800']['sum'], (string) $docs->publicUrl($photo, 'w800'));
check('D. … so the recomputed w800 got another address token than before, the untouched w1400 the same',
    $doc1q60['variants']['w800']['sum'] !== $doc1['variants']['w800']['sum'] && $docs->publicUrl($photo, 'w1400') === '/media/front/slider/foto.w1400.jpg?v=' . $doc1['variants']['w1400']['sum']);
check('D. the path helper answers the same address', $docs->urlForPath('front/slider/foto.jpg', 'w800') === $docs->publicUrl($photo, 'w800'), (string) $docs->urlForPath('front/slider/foto.jpg', 'w800'));
$photo->setVariants(['w800' => $oldRow, 'bad' => ['sum' => '../x'] + $oldRow]);
check('D. a variant from before the stamp keeps the checksum token', $docs->publicUrl($photo, 'w800') === "/media/front/slider/foto.w800.jpg?v={$checksum}", (string) $docs->publicUrl($photo, 'w800'));
check('D. … and a stamp that is no 8 hex digits is not put into an address', $docs->publicUrl($photo, 'bad') === "/media/front/slider/foto.bad.jpg?v={$checksum}", (string) $docs->publicUrl($photo, 'bad'));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "E. Public originals without metadata, EXIF orientation\n";
$photo->setVariants($doc1q60['variants']); // undo D's in-memory edit before anything flushes
$prop = static fn (FileResponse $r, string $name): mixed => (new ReflectionProperty(FileResponse::class, $name))->getValue($r);
$hasMeta = static fn (string $bytes): bool => str_contains($bytes, TestJpeg::GPS_MARKER) || str_contains($bytes, TestJpeg::MAKE_MARKER) || str_contains($bytes, "Exif\0\0");

// A landscape photo 600 × 300 (top-left red) whose camera stored Orientation 6: shown turned, 300 × 600, red top-right.
$turnedOrig = TestJpeg::withExif(TestJpeg::quadrants(600, 300), 6);
$turned     = $docs->saveGenerated($turnedOrig, new SaveRequest(originalName: 'gedreht.jpg', mimeType: 'image/jpeg', folderId: 3));
$tid        = (int) $turned->getId();
check('E. the fixture: Orientation 6 with GPS and camera tag, pixels as the sensor wrote them', $hasMeta($turnedOrig) && TestJpeg::redQuadrant($turnedOrig) === 'TL');
check('E. the document stores the display size (300 × 600, not 600 × 300)', $turned->getWidth() === 300 && $turned->getHeight() === 600, $turned->getWidth() . ' × ' . $turned->getHeight());
$portrait = $turned->getVariants() !== [];
foreach ($turned->getVariants() as $meta) {
    $portrait = $portrait && $meta['h'] > $meta['w'];
}
check('E. every variant is portrait', $portrait, json_encode($turned->getVariants()));
check('E. … `s` is 160 × 320', ($turned->getVariants()['s']['w'] ?? 0) === 160 && ($turned->getVariants()['s']['h'] ?? 0) === 320, json_encode($turned->getVariants()['s'] ?? null));
$sBytes = (string) @file_get_contents($blobDir($tid) . '/s.jpg');
check('E. … and its pixels are turned (red top-right), without metadata', TestJpeg::redQuadrant($sBytes) === 'TR' && !$hasMeta($sBytes), TestJpeg::redQuadrant($sBytes));
$cleanBlob = $blobDir($tid) . '/orig-clean-v' . DocumentService::PUBLIC_CLEAN_VERSION . '.jpg';
check('E. the save into a public folder made the public copy at once', is_file($cleanBlob));
check('E. the stored original is untouched (EXIF and GPS kept)', file_get_contents($blobDir($tid) . '/orig.jpg') === $turnedOrig && $turned->getChecksum() === hash('sha256', $turnedOrig));

$public     = $docs->servePublic($turned);
$publicPath = (string) $prop($public, 'path');
$publicBody = (string) file_get_contents($publicPath);
$size       = @getimagesizefromstring($publicBody);
check('E. the public original is the public copy', str_replace('\\', '/', $publicPath) === str_replace('\\', '/', $cleanBlob), $publicPath);
check('E. … without GPS, camera tag or any EXIF block', !$hasMeta($publicBody));
check('E. … turned: 300 × 600, red top-right', ($size[0] ?? 0) === 300 && ($size[1] ?? 0) === 600 && TestJpeg::redQuadrant($publicBody) === 'TR', json_encode([$size[0] ?? null, $size[1] ?? null, TestJpeg::redQuadrant($publicBody)]));
check('E. … with its own ETag and the public cache', $prop($public, 'etag') === $turned->getChecksum() . '-orig-clean' . DocumentService::PUBLIC_CLEAN_VERSION
    && $prop($public, 'cacheControl') === DocumentService::PUBLIC_CACHE_CONTROL, (string) $prop($public, 'etag'));
$private = $docs->serve($turned, null, false, null, report: false);
check('E. the signed-in read hands out the original as stored, under the original\'s ETag',
    file_get_contents((string) $prop($private, 'path')) === $turnedOrig && $prop($private, 'etag') === $turned->getChecksum() . '-orig');
$url = (string) $docs->publicUrl($turned);
check('E. the address token is the public copy\'s, not the checksum prefix',
    str_ends_with($url, '?v=' . DocumentService::publicOriginalToken($turned->getChecksum(), 'image'))
    && !str_ends_with($url, '?v=' . substr($turned->getChecksum(), 0, 8)), $url);
check('E. the path helper hands out the public copy too', str_replace('\\', '/', (string) $docs->publicFileForPath($url)) === str_replace('\\', '/', $cleanBlob));
$turnedCopy = $site . '/public/media/front/slider/' . $turned->getSlug() . '.jpg';
$docs->materialize($turned);
check('E. the static copy is the public copy, byte for byte', is_file($turnedCopy) && file_get_contents($turnedCopy) === $publicBody);

// Orientation 1 with GPS: stripped, not re-encoded — the pixels stay.
$flatOrig = TestJpeg::withExif(TestJpeg::quadrants(320, 240), 1);
$flat     = $docs->saveGenerated($flatOrig, new SaveRequest(originalName: 'flach.jpg', mimeType: 'image/jpeg', folderId: 3));
$flatBody = (string) file_get_contents((string) $prop($docs->servePublic($flat), 'path'));
check('E. Orientation 1: the public copy has no GPS, camera tag or EXIF block', !$hasMeta($flatBody) && $flatBody !== '');
check('E. … and the very same pixels (stripped, not re-encoded)', $flatBody !== '' && pixels($flatBody) === pixels($flatOrig));
check('E. … the size as stored', $flat->getWidth() === 320 && $flat->getHeight() === 240);

// An image format without a public copy (here the stored MIME says HEIC): never delivered openly.
$flat->setMimeType('image/heic');
$flatCopy = $site . '/public/media/front/slider/' . $flat->getSlug() . '.jpg';
@unlink($flatCopy);
check('E. an image format without a public copy is not publicly delivered', !$docs->isPubliclyDelivered($flat) && $docs->publicOriginalPath($flat) === null);
check('E. … servePublic() answers 404, never the original', thrown(static fn () => $docs->servePublic($flat)) === NotFoundException::class);
$docs->materialize($flat);
check('E. … materialize() copies nothing', !is_file($flatCopy));
check('E. … the Drive names it', $docs->publicOriginalWithheld($flat, build: false));
$flat->setMimeType('image/jpeg');

// The rebuild after the update: the turned photo as an older version left it — variants not
// turned, the sensor size stored, no public copy, and a static copy of the original WITH its EXIF.
$legacy = (new GdImageProcessor())->generate($turnedOrig, 'jpg', [new VariantSpec('s', 160), new VariantSpec('m', 480)]);
foreach (glob($blobDir($tid) . '/*') ?: [] as $file) {
    if (basename($file) !== 'orig.jpg') {
        unlink($file);
    }
}
$legacyMeta = [];
foreach ($legacy as $name => $variant) {
    file_put_contents($blobDir($tid) . "/{$name}.jpg", $variant->bytes);
    $legacyMeta[$name] = $variant->toMeta();
}
$all = json_decode((string) file_get_contents($documentsFile), true);
foreach ($all as &$stored_) {
    if ($stored_['id'] === $tid) {
        $stored_['width']    = 600;
        $stored_['height']   = 300;
        $stored_['variants'] = $legacyMeta;
    }
}
unset($stored_);
file_put_contents($documentsFile, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
file_put_contents($turnedCopy, $turnedOrig);
check('E. the legacy state: landscape variants, sensor size, no public copy, a copy with EXIF',
    ($stored($tid)['width'] ?? 0) === 600 && TestJpeg::redQuadrant($legacy['s']->bytes) === 'TL' && !is_file($cleanBlob) && $hasMeta((string) file_get_contents($turnedCopy)));

$diskBefore = $disk();
$jsonBefore = (string) file_get_contents($documentsFile);
[$code, $out] = $cli('--id=' . $tid);
check('E. trial run: the photo `changed`, its orientation named, the stale copy named',
    $code === 0 && $rowsWith($out, 'changed') === 1 && str_contains($out, '(orientation 6)') && str_contains($out, 'original copy: stale'), $out);
check('E. … nothing written: blobs, records and the static copy as they were',
    $disk() === $diskBefore && file_get_contents($documentsFile) === $jsonBefore && file_get_contents($turnedCopy) === $turnedOrig);

[$code, $out] = $cli('--apply', '--id=' . $tid);
$row = $stored($tid);
check('E. `--apply` ends with 0', $code === 0 && str_contains($out, 'written.'), "exit {$code}: {$out}");
check('E. … the display size is stored (300 × 600)', ($row['width'] ?? 0) === 300 && ($row['height'] ?? 0) === 600, json_encode([$row['width'] ?? null, $row['height'] ?? null]));
$sBytes = (string) @file_get_contents($blobDir($tid) . '/s.jpg');
check('E. … the variants are turned', ($row['variants']['s']['h'] ?? 0) === 320 && TestJpeg::redQuadrant($sBytes) === 'TR', json_encode($row['variants']['s'] ?? null));
check('E. … the static copy with the EXIF is gone, the original untouched', !is_file($turnedCopy) && file_get_contents($blobDir($tid) . '/orig.jpg') === $turnedOrig);

// A public hit refills the copy — with the public copy now. A second pass leaves it alone.
$refill = (string) file_get_contents((string) $docs->publicOriginalPath($turned));
file_put_contents($turnedCopy, $refill);
$diskApplied = $disk();
$jsonApplied = (string) file_get_contents($documentsFile);
[$code, $out] = $cli('--apply', '--id=' . $tid);
check('E. a second `--apply`: `unchanged`, no copy named', $code === 0 && $rowsWith($out, 'unchanged') === 1 && !str_contains($out, 'original copy'), $out);
check('E. … nothing written, the right copy stays', $disk() === $diskApplied && file_get_contents($documentsFile) === $jsonApplied && file_get_contents($turnedCopy) === $refill);
check('E. a variant may not be named like the original or its public copy',
    thrown(static fn () => new VariantSpec('orig', 100)) === \InvalidArgumentException::class
    && thrown(static fn () => new VariantSpec('orig-clean-v1', 100)) === \InvalidArgumentException::class);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
