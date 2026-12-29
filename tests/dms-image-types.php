<?php

/**
 * Image types in the config (documents.md DMS-IMAGE-OUT-001, image-tool-bauplan §6, stage 2).
 * What is load-bearing:
 *
 *   (A) level 1, `dmsConfig['imageTypeDefaults']`: absent = the framework's base (JPG 60,
 *       WebP 75, medium) and the package's dmsConfig ships exactly that; a malformed value
 *       throws, nothing is cast (both lossy formats, integers 1–100, a step name, no other key);
 *   (B) level 2, an image type = a profile with `format`: parsed with its deviations and its
 *       aspect, sized outputs cropped (`cover`); every rule of §6 throws on a violation (format,
 *       quality map, boolean or unknown sharpening, aspect beyond 1 %, `contain` with `h`, `q` or
 *       `format` on a size, `preserveOriginal`) — also for a profile built without the config;
 *   (C) legacy untouched: a profile without `format` gives the same specs as before (compared
 *       with specs built directly, and the same GD bytes), boolean `sharpen` and per-size `q`
 *       work, a `format` on a legacy size stays read and ignored, `admin` is unchanged; the
 *       registry reads image types and legacy profiles side by side from the project config
 *       and refuses a malformed image type at load;
 *   (D) resolution of the three levels, the lower wins, per value; PNG takes no quality; a
 *       person's choice (level 3) is read strictly.
 *
 * Stage 3 (the computation, image-tool-bauplan §7–§9, §12, §15):
 *
 *   (E) the health check `dms.imaging`: closed without an image type; with one, open exactly
 *       when no vips/Imagick converts colours here, or when max_execution_time is below 300 s, or
 *       when a folder's stored profile names a type the config does not give it;
 *   (F) the adapter: centre crop, crop validation, the planned rows (never enlarged, no
 *       sharpening at the crop size), the package's outputs with `q` and `sharpen` on the row,
 *       every output through the metadata pass, the work directory removed;
 *   (G) the save path on a temp installation: auto crop and its mark, the Drive previews by GD in
 *       the source format, the record; smaller than the type (mark, no sharpening); a transparent
 *       picture into a JPG type refused BEFORE anything is stored (with «Bilder einzeln anpassen»
 *       stored without the type's sizes, «Fassungen fehlen»), an alpha channel without a
 *       transparent pixel computed; a GIF is refused, the list takes none; `showOriginal` ignored; the slug
 *       unique regardless of the extension; the pixel limit refused before storing; a failing
 *       engine leaves original and previews and the mark; the computation lock (busy = nothing
 *       stored, a legacy folder takes no lock); the variant's ETag carries its stamp;
 *   (H) a move recomputes in the same request (into another type, out to a legacy profile), a
 *       move without recompute is marked until `recomputeImage()`; a folder the config gives an image
 *       type marks its pictures, the recompute gives them a record; a slug collision is left
 *       untouched;
 *   (I) the rebuild through the real CLI entry: decided by the record (a second pass writes
 *       nothing, no token moves), a missing size computed, another quality and another format
 *       recomputed (the old-ext blob and the static copy gone), `--reencode`, the collision row.
 *
 * (A)–(F) are offline: the config manager is a stub in the DI container. (G)–(I) run on a temp
 * installation (file persistence, no database).
 *
 * Run: php tests/dms-image-types.php
 */

$repo = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($repo . '/vendor/autoload.php')) {
    fwrite(STDERR, "dms-image-types: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $repo . '/vendor/autoload.php';
require_once $repo . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
require __DIR__ . '/support/real-flow-site.php';
require_once __DIR__ . '/support/TestJpeg.php';

use Z77\Core\Config\Config;
use Z77\Core\DI;
use Z77\Core\Exception\NotFoundException;
use Z77\Core\Http\Response\FileResponse;
use Z77\Imaging\Engines;
use Z77\Imaging\Imaging;
use Z77\Module\Dms\Images\ComputationBusy;
use Z77\Module\Dms\Images\ComputationLock;
use Z77\Module\Dms\Images\GdImageProcessor;
use Z77\Module\Dms\Images\ImageChoice;
use Z77\Module\Dms\Images\ImageMarks;
use Z77\Module\Dms\Images\ImageOutputSettings;
use Z77\Module\Dms\Images\ImageProfile;
use Z77\Module\Dms\Images\ImageProfileRegistry;
use Z77\Module\Dms\Images\ImageTypeDefaults;
use Z77\Module\Dms\Images\ImageTypeRenderer;
use Z77\Module\Dms\Images\VariantSpec;
use Z77\Module\Dms\ProjectHealth\ImagingCheck;
use Z77\Module\Dms\Services\DocumentService;
use Z77\Module\Dms\Services\SaveRequest;
use Z77\Module\Dms\Services\SaveService;
use Z77\Shared\Dashboard\Severity;
use Z77\Shared\ProjectHealth\CheckCategory;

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

function throwsInvalid(callable $work): bool
{
    return thrown($work) === \InvalidArgumentException::class;
}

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

$settings = static fn (ImageOutputSettings $s): string => $s->format . '/' . var_export($s->quality, true) . '/' . $s->sharpen;

// ═══════════════════════════════════════════════════════════════════════════════════
echo "A. Level 1 — imageTypeDefaults\n";
$base = ImageTypeDefaults::fromArray(null);
check('A. absent = JPG 60, WebP 75, medium', $base->quality === ['jpg' => 60, 'webp' => 75] && $base->sharpen === 'medium');
$shipped = (require $repo . '/packages/module-dms/src/App/Config/dmsConfig.inc.php')['imageTypeDefaults'] ?? null;
check('A. the package dmsConfig ships exactly the framework base', $shipped === ['quality' => ImageTypeDefaults::DEFAULT_QUALITY, 'sharpen' => ImageTypeDefaults::DEFAULT_SHARPEN], json_encode($shipped));
$own = ImageTypeDefaults::fromArray(['quality' => ['webp' => 82, 'jpg' => 70], 'sharpen' => 'light']);
check('A. a project value is taken as written', $own->quality === ['webp' => 82, 'jpg' => 70] && $own->sharpen === 'light');
check('A. the limits 1 and 100 are taken', ImageTypeDefaults::fromArray(['quality' => ['jpg' => 1, 'webp' => 100], 'sharpen' => 'none'])->quality === ['jpg' => 1, 'webp' => 100]);
$badDefaults = [
    'a string'                 => 'medium',
    'an empty array'           => [],
    'without sharpen'          => ['quality' => ['jpg' => 60, 'webp' => 75]],
    'without quality'          => ['sharpen' => 'medium'],
    'without webp'             => ['quality' => ['jpg' => 60], 'sharpen' => 'medium'],
    'with a png quality'       => ['quality' => ['jpg' => 60, 'webp' => 75, 'png' => 9], 'sharpen' => 'medium'],
    'with an unknown key'      => ['quality' => ['jpg' => 60, 'webp' => 75], 'sharpen' => 'medium', 'sharpening' => 'strong'],
    "quality '60'"             => ['quality' => ['jpg' => '60', 'webp' => 75], 'sharpen' => 'medium'],
    'quality 0.6'              => ['quality' => ['jpg' => 0.6, 'webp' => 75], 'sharpen' => 'medium'],
    'quality 0'                => ['quality' => ['jpg' => 0, 'webp' => 75], 'sharpen' => 'medium'],
    'quality 101'              => ['quality' => ['jpg' => 60, 'webp' => 101], 'sharpen' => 'medium'],
    'quality true'             => ['quality' => ['jpg' => true, 'webp' => 75], 'sharpen' => 'medium'],
    'quality a list'           => ['quality' => [60, 75], 'sharpen' => 'medium'],
    "format 'jpeg'"            => ['quality' => ['jpeg' => 60, 'webp' => 75], 'sharpen' => 'medium'],
    'sharpen true'             => ['quality' => ['jpg' => 60, 'webp' => 75], 'sharpen' => true],
    "sharpen 'Medium'"         => ['quality' => ['jpg' => 60, 'webp' => 75], 'sharpen' => 'Medium'],
    "sharpen 'extra'"          => ['quality' => ['jpg' => 60, 'webp' => 75], 'sharpen' => 'extra'],
    'sharpen 2'                => ['quality' => ['jpg' => 60, 'webp' => 75], 'sharpen' => 2],
];
foreach ($badDefaults as $label => $bad) {
    check("A. {$label} throws", throwsInvalid(static fn () => ImageTypeDefaults::fromArray($bad)));
}
check('A. the constructor refuses a missing format too', throwsInvalid(static fn () => new ImageTypeDefaults(['jpg' => 60])));
check('A. the constructor refuses an unknown step too', throwsInvalid(static fn () => new ImageTypeDefaults(sharpen: 'hard')));

$configs->files['App/Config/dmsConfig'] = ['imageVariantQuality' => 90];
check('A. fromConfig: a project dmsConfig without the key gets the base', ImageTypeDefaults::fromConfig()->quality === ImageTypeDefaults::DEFAULT_QUALITY);
$configs->files['App/Config/dmsConfig'] = ['imageTypeDefaults' => ['quality' => ['jpg' => 72, 'webp' => 80], 'sharpen' => 'strong']];
$read = ImageTypeDefaults::fromConfig();
check('A. fromConfig: the project value is read', $read->quality === ['jpg' => 72, 'webp' => 80] && $read->sharpen === 'strong');
$configs->files['App/Config/dmsConfig'] = ['imageTypeDefaults' => ['quality' => ['jpg' => 72, 'webp' => '80'], 'sharpen' => 'strong']];
check('A. fromConfig: a malformed project value throws', throwsInvalid(static fn () => ImageTypeDefaults::fromConfig()));
unset($configs->files['App/Config/dmsConfig']);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "B. Level 2 — an image type\n";
$tileCfg = [
    'format'  => 'webp',
    'quality' => ['jpg' => 80],
    'sharpen' => 'strong',
    't550'    => ['w' => 550, 'h' => 800],
    't1100'   => ['w' => 1100, 'h' => 1600],
];
$tile = ImageProfile::fromConfig('tile', $tileCfg);
check('B. `format` makes the profile an image type', $tile->isImageType() && $tile->format === 'webp');
check('B. its deviations are kept: quality per format, the sharpening step', $tile->quality === ['jpg' => 80] && $tile->sharpenStep === 'strong');
check('B. the reserved keys are no sizes', $tile->variantNames() === ['t550', 't1100']);
check('B. a size with `h` is cropped (`cover`) and carries no quality or format', $tile->variant('t1100') == new VariantSpec('t1100', 1100, 1600, VariantSpec::FIT_COVER));
check('B. the type\'s aspect is that of its sizes', abs((float) $tile->aspect() - 550 / 800) < 1e-9, var_export($tile->aspect(), true));
check('B. an explicit `fit` `cover` is accepted', ImageProfile::fromConfig('tile', ['format' => 'jpg', 't' => ['w' => 400, 'h' => 300, 'fit' => 'cover']])->variant('t')?->fit === VariantSpec::FIT_COVER);
$gallery = ImageProfile::fromConfig('gallery', ['format' => 'webp', 'g1300' => ['w' => 1300], 'g3300' => ['w' => 3300]]);
check('B. width-only sizes: free aspect, no deviation', $gallery->isImageType() && $gallery->aspect() === null && $gallery->quality === [] && $gallery->sharpenStep === null);
check('B. a size without `h` follows the type\'s aspect and may stand beside sized ones', ImageProfile::fromConfig('mixed', ['format' => 'png', 'a' => ['w' => 800, 'h' => 600], 'b' => ['w' => 1600]])->aspect() === 800 / 600);
check('B. sizes within 1 % of one aspect are accepted (rounded pixels)', thrown(static fn () => ImageProfile::fromConfig('t', ['format' => 'webp', 'a' => ['w' => 550, 'h' => 800], 'b' => ['w' => 1100, 'h' => 1607]])) === '');
check('B. `quality` and `sharpen` null read as «not set»', (static function (): bool {
    $p = ImageProfile::fromConfig('t', ['format' => 'jpg', 'quality' => null, 'sharpen' => null, 'a' => ['w' => 100]]);
    return $p->quality === [] && $p->sharpenStep === null && $p->variantNames() === ['a'];
})());
foreach (['none', 'light', 'medium', 'strong'] as $step) {
    check("B. step '{$step}' is taken", ImageProfile::fromConfig('t', ['format' => 'jpg', 'sharpen' => $step, 'a' => ['w' => 100]])->sharpenStep === $step);
}
$sized = ['a' => ['w' => 550, 'h' => 800]];
$badTypes = [
    "format 'jpeg'"                       => ['format' => 'jpeg'] + $sized,
    "format 'WEBP'"                       => ['format' => 'WEBP'] + $sized,
    "format 'gif'"                        => ['format' => 'gif'] + $sized,
    "format 'avif'"                       => ['format' => 'avif'] + $sized,
    'format true'                         => ['format' => true] + $sized,
    'format a list'                       => ['format' => ['webp']] + $sized,
    'quality a number'                    => ['format' => 'webp', 'quality' => 80] + $sized,
    'quality for png'                     => ['format' => 'webp', 'quality' => ['png' => 9]] + $sized,
    "quality '80'"                        => ['format' => 'webp', 'quality' => ['jpg' => '80']] + $sized,
    'quality 0'                           => ['format' => 'webp', 'quality' => ['webp' => 0]] + $sized,
    'quality 101'                         => ['format' => 'webp', 'quality' => ['webp' => 101]] + $sized,
    'quality 7.5'                         => ['format' => 'webp', 'quality' => ['webp' => 7.5]] + $sized,
    'sharpen true (the legacy switch)'    => ['format' => 'webp', 'sharpen' => true] + $sized,
    'sharpen false (the legacy switch)'   => ['format' => 'webp', 'sharpen' => false] + $sized,
    "sharpen 'hard'"                      => ['format' => 'webp', 'sharpen' => 'hard'] + $sized,
    'sharpen 1'                           => ['format' => 'webp', 'sharpen' => 1] + $sized,
    'two aspects more than 1 % apart'     => ['format' => 'webp', 'a' => ['w' => 550, 'h' => 800], 'b' => ['w' => 1100, 'h' => 1500]],
    "`fit` 'contain' with `h`"            => ['format' => 'webp', 'a' => ['w' => 550, 'h' => 800, 'fit' => 'contain']],
    '`q` on a size'                       => ['format' => 'webp', 'a' => ['w' => 550, 'q' => 80]],
    '`format` on a size'                  => ['format' => 'webp', 'a' => ['w' => 550, 'format' => 'jpg']],
    '`sharpen` on a size'                 => ['format' => 'webp', 'a' => ['w' => 550, 'sharpen' => 'strong']],
    '`preserveOriginal` true'             => ['format' => 'webp', 'preserveOriginal' => true] + $sized,
    '`preserveOriginal` false'            => ['format' => 'webp', 'preserveOriginal' => false] + $sized,
    'no size at all'                      => ['format' => 'webp', 'sharpen' => 'light'],
    'a size that is no array'             => ['format' => 'webp', 'a' => 550],
];
foreach ($badTypes as $label => $bad) {
    check("B. {$label} throws", throwsInvalid(static fn () => ImageProfile::fromConfig('tile', $bad)));
}
// The same rules hold when a profile is built without the config.
check('B. constructor: a size with a quality throws', throwsInvalid(static fn () => new ImageProfile('t', ['a' => new VariantSpec('a', 100, quality: 80)], format: 'webp')));
check('B. constructor: a size with a format throws', throwsInvalid(static fn () => new ImageProfile('t', ['a' => new VariantSpec('a', 100, format: 'jpg')], format: 'webp')));
check('B. constructor: `contain` with `h` throws', throwsInvalid(static fn () => new ImageProfile('t', ['a' => new VariantSpec('a', 100, 50)], format: 'webp')));
check('B. constructor: `preserveOriginal` throws', throwsInvalid(static fn () => new ImageProfile('t', ['a' => new VariantSpec('a', 100)], preserveOriginal: true, format: 'webp')));
check('B. constructor: an unknown format throws', throwsInvalid(static fn () => new ImageProfile('t', ['a' => new VariantSpec('a', 100)], format: 'tiff')));
check('B. constructor: quality or a step without `format` throws', throwsInvalid(static fn () => new ImageProfile('t', ['a' => new VariantSpec('a', 100)], quality: ['jpg' => 80])) && throwsInvalid(static fn () => new ImageProfile('t', ['a' => new VariantSpec('a', 100)], sharpenStep: 'light')));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "C. Legacy untouched\n";
$legacyCfg = [
    'sharpen' => false,
    'w1400'   => ['w' => 1400, 'q' => 78],
    'w800'    => ['w' => 800],
    'thumb'   => ['w' => 200, 'h' => 200, 'fit' => 'cover'],
    'box'     => ['w' => 300, 'h' => 100],
];
$legacy = ImageProfile::fromConfig('slider', $legacyCfg);
check('C. no `format` = no image type, no deviation, no aspect', !$legacy->isImageType() && $legacy->format === null && $legacy->quality === [] && $legacy->sharpenStep === null && $legacy->aspect() === null);
check('C. the sizes are the specs of before (built directly), `contain` stays the default', $legacy->variants == [
    'w1400' => new VariantSpec('w1400', 1400, quality: 78, sharpen: false),
    'w800'  => new VariantSpec('w800', 800, sharpen: false),
    'thumb' => new VariantSpec('thumb', 200, 200, VariantSpec::FIT_COVER, sharpen: false),
    'box'   => new VariantSpec('box', 300, 100, VariantSpec::FIT_CONTAIN, sharpen: false),
]);
check('C. the boolean `sharpen` stays the profile switch', $legacy->sharpen === false && ImageProfile::fromConfig('p', ['a' => ['w' => 10]])->sharpen === true);
check('C. `preserveOriginal` still works', ImageProfile::fromConfig('p', ['preserveOriginal' => true])->preserveOriginal === true);
$ignored = ImageProfile::fromConfig('p', ['a' => ['w' => 800, 'format' => 'webp']]);
check('C. a `format` on a legacy SIZE stays read and ignored, silently', !$ignored->isImageType() && $ignored->variant('a')?->format === 'webp');
check("C. `sharpen` 'strong' on a legacy profile throws (a step needs `format`)", throwsInvalid(static fn () => ImageProfile::fromConfig('p', ['sharpen' => 'strong', 'a' => ['w' => 10]])));
check('C. `quality` on a legacy profile throws (a legacy size deviates with `q`)', throwsInvalid(static fn () => ImageProfile::fromConfig('p', ['quality' => ['jpg' => 80], 'a' => ['w' => 10]])));
check('C. `format` null reads as «not set»', !ImageProfile::fromConfig('p', ['format' => null, 'a' => ['w' => 10]])->isImageType());
$admin = (new ImageProfileRegistry())->admin();
check('C. `admin` is no image type and keeps s/m/l/xl, xl at 82', !$admin->isImageType() && $admin->variantNames() === ['s', 'm', 'l', 'xl'] && $admin->variant('xl')?->quality === 82 && $admin->sharpen === true);
check('C. the package dmsConfig still ships `imageVariantQuality` 90', ((require $repo . '/packages/module-dms/src/App/Config/dmsConfig.inc.php')['imageVariantQuality'] ?? null) === 90);

if (function_exists('imagejpeg')) {
    $img = imagecreatetruecolor(640, 480);
    for ($i = 0; $i < 400; $i++) {
        imagefilledellipse($img, ($i * 37) % 640, ($i * 53) % 480, 30, 20, imagecolorallocate($img, ($i * 7) % 256, ($i * 13) % 256, ($i * 29) % 256));
    }
    ob_start();
    imagejpeg($img, null, 85);
    $jpeg = (string) ob_get_clean();
    $direct = (new GdImageProcessor())->generate($jpeg, 'jpg', [new VariantSpec('w320', 320, quality: 78, sharpen: false), new VariantSpec('t', 100, 100, VariantSpec::FIT_COVER, sharpen: false)]);
    $parsed = (new GdImageProcessor())->generate($jpeg, 'jpg', array_values(ImageProfile::fromConfig('p', ['sharpen' => false, 'w320' => ['w' => 320, 'q' => 78], 't' => ['w' => 100, 'h' => 100, 'fit' => 'cover']])->variants));
    check('C. GD: a legacy profile from the config gives the bytes of the specs built directly', $direct !== [] && array_map(static fn ($v) => $v->bytes, $direct) === array_map(static fn ($v) => $v->bytes, $parsed));
} else {
    echo "  ok   C. GD bytes — not checked, this PHP has no GD with JPEG\n";
    $pass++;
}

$configs->files['App/Config/imageProfilesConfig'] = [
    'front' => [
        'default' => ['w800' => ['w' => 800], 'w1600' => ['w' => 1600]],
        'tile'    => $tileCfg,
    ],
];
$registry = ImageProfileRegistry::fromConfig();
check('C. registry: legacy profile and image type side by side in one partition', $registry->names('front') === ['default', 'tile']
    && $registry->get('front', 'default')?->isImageType() === false && $registry->get('front', 'tile')?->isImageType() === true);
check('C. registry: the image type is read with its deviations', $registry->get('front', 'tile')?->quality === ['jpg' => 80] && $registry->get('front', 'tile')?->sharpenStep === 'strong');
$configs->files['App/Config/imageProfilesConfig'] = ['front' => ['tile' => ['format' => 'webp', 'sharpen' => true, 'a' => ['w' => 100]]]];
check('C. registry: a malformed image type throws at load', throwsInvalid(static fn () => ImageProfileRegistry::fromConfig()));
unset($configs->files['App/Config/imageProfilesConfig']);
check('C. registry: no project file = only `admin`', ImageProfileRegistry::fromConfig()->names('front') === [] && ImageProfileRegistry::fromConfig()->get('front', 'admin') !== null);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "D. Resolution of the three levels\n";
$plainWebp = ImageProfile::fromConfig('plain', ['format' => 'webp', 'a' => ['w' => 800]]);
$plainJpg  = ImageProfile::fromConfig('plain', ['format' => 'jpg', 'a' => ['w' => 800]]);
$typePng   = ImageProfile::fromConfig('logo', ['format' => 'png', 'sharpen' => 'none', 'a' => ['w' => 400]]);
$small     = ImageProfile::fromConfig('small', ['format' => 'jpg', 'quality' => ['jpg' => 80], 'sharpen' => 'strong', 'a' => ['w' => 1100, 'h' => 1600]]);

$r = static fn (ImageProfile $type, ?ImageChoice $choice = null, ?ImageTypeDefaults $inst = null): string
    => $settings(ImageOutputSettings::resolve($inst ?? $base, $type, $choice));

check('D. no deviation: WebP at the base 75, medium', $r($plainWebp) === 'webp/75/medium', $r($plainWebp));
check('D. no deviation: JPG at the base 60, medium', $r($plainJpg) === 'jpg/60/medium', $r($plainJpg));
check('D. another installation base is followed', $r($plainJpg, null, $own) === 'jpg/70/light', $r($plainJpg, null, $own));
check('D. level 2 wins over level 1: JPG 80, strong', $r($small) === 'jpg/80/strong', $r($small));
check('D. … also against another installation base', $r($small, null, $own) === 'jpg/80/strong', $r($small, null, $own));
check('D. a type\'s quality for ANOTHER format does not touch its own (WebP stays 75)', $r($tile) === 'webp/75/strong', $r($tile));
check('D. … and applies once a person switches the image to that format (JPG 80)', $r($tile, new ImageChoice(format: 'jpg')) === 'jpg/80/strong', $r($tile, new ImageChoice(format: 'jpg')));
check('D. a person\'s quality wins over the type\'s', $r($small, new ImageChoice(quality: 90)) === 'jpg/90/strong', $r($small, new ImageChoice(quality: 90)));
check('D. a person\'s sharpening wins over the type\'s (none)', $r($small, new ImageChoice(sharpen: 'none')) === 'jpg/80/none', $r($small, new ImageChoice(sharpen: 'none')));
check('D. a person\'s format, quality and sharpening together', $r($small, new ImageChoice('webp', 64, 'light')) === 'webp/64/light', $r($small, new ImageChoice('webp', 64, 'light')));
check('D. switched to a format the type names no quality for: the installation\'s', $r($small, new ImageChoice(format: 'webp')) === 'webp/75/strong', $r($small, new ImageChoice(format: 'webp')));
check('D. an empty choice changes nothing', $r($small, new ImageChoice()) === $r($small));
check('D. a PNG type takes no quality', $r($typePng) === 'png/NULL/none', $r($typePng));
check('D. a person switching to PNG: no quality, a chosen one is ignored', $r($small, new ImageChoice('png', 50)) === 'png/NULL/strong', $r($small, new ImageChoice('png', 50)));
check('D. a person switching a PNG type to JPG gets the installation\'s JPG', $r($typePng, new ImageChoice(format: 'jpg')) === 'jpg/60/none', $r($typePng, new ImageChoice(format: 'jpg')));
check('D. no size-dependent quality: a small and a large type at the same level resolve alike', $r(ImageProfile::fromConfig('s', ['format' => 'jpg', 'a' => ['w' => 300]])) === $r(ImageProfile::fromConfig('l', ['format' => 'jpg', 'a' => ['w' => 5000]])));
check('D. a legacy profile is refused: it follows the legacy rules', thrown(static fn () => ImageOutputSettings::resolve($base, $legacy)) === \LogicException::class);
check('D. the resolved settings refuse a lossy format without quality and PNG with one', throwsInvalid(static fn () => new ImageOutputSettings('jpg', null, 'none')) && throwsInvalid(static fn () => new ImageOutputSettings('png', 80, 'none')));

$stored = ImageChoice::fromArray(['format' => 'jpg', 'quality' => 82, 'sharpen' => 'strong']);
check('D. a stored choice is read', $stored->format === 'jpg' && $stored->quality === 82 && $stored->sharpen === 'strong');
$partial = ImageChoice::fromArray(['sharpen' => 'light', 'quality' => null]);
check('D. a stored choice may hold only some values (null = the type decides)', $partial->format === null && $partial->quality === null && $partial->sharpen === 'light');
$badChoices = [
    "format 'jpeg'"    => ['format' => 'jpeg'],
    "format 'JPG'"     => ['format' => 'JPG'],
    "quality '82'"     => ['quality' => '82'],
    'quality 82.0'     => ['quality' => 82.0],
    'quality 0'        => ['quality' => 0],
    'quality 101'      => ['quality' => 101],
    'sharpen true'     => ['sharpen' => true],
    "sharpen 'max'"    => ['sharpen' => 'max'],
    'an unknown key'   => ['crop' => ['x' => 0]],
];
foreach ($badChoices as $label => $bad) {
    check("D. a stored choice with {$label} throws", throwsInvalid(static fn () => ImageChoice::fromArray($bad)));
}
check('D. the choice constructor refuses an unknown format, quality or step too', throwsInvalid(static fn () => new ImageChoice('gif')) && throwsInvalid(static fn () => new ImageChoice(quality: 0)) && throwsInvalid(static fn () => new ImageChoice(sharpen: 'extra')));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "E. The health check dms.imaging\n";
$colourEngine = false;
foreach (Engines::all() as $engine) {
    $colourEngine = $colourEngine || ($engine->name() !== 'gd' && $engine->available() && $engine->convertsColours());
}
$typedFolders = [];
$healthCheck = new ImagingCheck(static function () use (&$typedFolders): array { return $typedFolders; });
$timeLimit   = (string) ini_get('max_execution_time');
$configs->files['App/Config/imageProfilesConfig'] = ['front' => ['slider' => ['w800' => ['w' => 800]]]];
ini_set('max_execution_time', '120');
check('E. without an image type the check stays closed (also with a short time limit)', !$healthCheck->isOpen());
$configs->files['App/Config/imageProfilesConfig'] = ['front' => ['kachel' => ['format' => 'webp', 't300' => ['w' => 300, 'h' => 200]]]];
$open120  = $healthCheck->isOpen();
$label120 = $healthCheck->label();
ini_set('max_execution_time', '300');
$open300  = $healthCheck->isOpen();
$label300 = $healthCheck->label();
ini_set('max_execution_time', '0');
$open0 = $healthCheck->isOpen();
ini_set('max_execution_time', $timeLimit);
check('E. an image type and max_execution_time 120: open, the line names 300 s', $open120 && str_contains($label120, '300 s'), $label120);
check('E. 300 s is enough; open exactly when no vips/Imagick converts colours here' . ($colourEngine ? '' : ' (none on this machine)'),
    $open300 === !$colourEngine && $open0 === !$colourEngine && !str_contains($label300, '300 s')
    && ($colourEngine || str_contains($label300, 'kein vips/Imagick')), $label300);
$typedFolders = [['id' => 7, 'name' => 'Kacheln', 'type' => 'kachel', 'line' => "'front' => ['kacheln' => ['kachel']]"]];
check('E. a stored profile that names a type without a config entry: open, folder and config line named', $healthCheck->isOpen() && str_contains($healthCheck->label(), '«Kacheln»')
    && str_contains($healthCheck->label(), 'folderTypesConfig.inc.php') && str_contains($healthCheck->label(), "'front' => ['kacheln' => ['kachel']]"), $healthCheck->label());
unset($configs->files['App/Config/imageProfilesConfig']);
check('E. … not asked where the installation defines no type', !$healthCheck->isOpen());
$configs->files['App/Config/videoTypesConfig'] = ['front' => ['film' => ['gross' => ['w' => 1920, 'h' => 1080]]]];
check('E. … with video types only: asked, and nothing else', $healthCheck->isOpen() && !str_contains($healthCheck->label(), 'Bilder:'), $healthCheck->label());
unset($configs->files['App/Config/videoTypesConfig']);
$typedFolders = [];
check('E. a health line on the Drive, todo', $healthCheck->id() === 'dms.imaging' && $healthCheck->category() === CheckCategory::Health
    && $healthCheck->order() === 0 && $healthCheck->target() === ['backend', 'documents', 'drive', 'list'] && $healthCheck->severity() === Severity::Todo);
$shippedChecks = (require $repo . '/packages/module-dms/src/App/Config/dmsConfig.inc.php')['projectChecks'] ?? [];
check('E. registered under the package dmsConfig\'s `projectChecks`', in_array(ImagingCheck::class, $shippedChecks, true));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "F. The adapter\n";
if (!function_exists('imagewebp')) {
    fwrite(STDERR, "dms-image-types: GD without WebP support — sections F to I need it.\n");
    exit(2);
}
$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-image-types-' . getmypid() . '-' . bin2hex(random_bytes(3));
mkdir($base . '/work', 0777, true);
register_shutdown_function(static function () use ($base): void {
    removeTree($base);
});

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

/** GPS, camera tag or an EXIF / XMP block left in an output. */
function hasMetadata(string $bytes): bool
{
    return str_contains($bytes, TestJpeg::GPS_MARKER) || str_contains($bytes, TestJpeg::MAKE_MARKER)
        || str_contains($bytes, "Exif\0\0") || str_contains($bytes, 'EXIF') || str_contains($bytes, 'XMP ');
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

$kachel = ImageProfile::fromConfig('kachel', ['format' => 'webp', 't300' => ['w' => 300, 'h' => 200], 't600' => ['w' => 600, 'h' => 400]]);
check('F. centre crop of a square into 3:2', ImageTypeRenderer::centreCrop(900, 900, 1.5) === ['x' => 0, 'y' => 150, 'w' => 900, 'h' => 600], json_encode(ImageTypeRenderer::centreCrop(900, 900, 1.5)));
check('F. … of a wide picture into 3:2', ImageTypeRenderer::centreCrop(1200, 400, 1.5) === ['x' => 300, 'y' => 0, 'w' => 600, 'h' => 400]);
check('F. no crop when the aspect fits or the type has none', ImageTypeRenderer::centreCrop(600, 400, 1.5) === null && ImageTypeRenderer::centreCrop(900, 900, null) === null);
check('F. a stored crop that fits is kept', ImageTypeRenderer::fitsCrop(['x' => 0, 'y' => 150, 'w' => 900, 'h' => 600], 900, 900, 1.5));
check('F. … one outside the picture, with another aspect, or with a string value is not',
    !ImageTypeRenderer::fitsCrop(['x' => 1, 'y' => 150, 'w' => 900, 'h' => 600], 900, 900, 1.5)
    && !ImageTypeRenderer::fitsCrop(['x' => 0, 'y' => 0, 'w' => 900, 'h' => 900], 900, 900, 1.5)
    && !ImageTypeRenderer::fitsCrop(['x' => 0, 'y' => 150, 'w' => '900', 'h' => 600], 900, 900, 1.5)
    && !ImageTypeRenderer::fitsCrop(null, 900, 900, 1.5));
check('F. only JPEG, PNG and WebP are computed', ImageTypeRenderer::isEligibleMime('image/jpeg') && ImageTypeRenderer::isEligibleMime('image/webp')
    && ImageTypeRenderer::isEligibleMime('image/png; charset=binary') && !ImageTypeRenderer::isEligibleMime('image/gif') && !ImageTypeRenderer::isEligibleMime('image/svg+xml'));

$renderer = new ImageTypeRenderer(new ImageTypeDefaults(), $base . '/work');
$settings = $renderer->settings($kachel, null);
$plan     = $renderer->plan($kachel, $settings, 450, 300);
check('F. the plan: a smaller crop is never enlarged and not sharpened at its own size',
    $plan === [
        't300' => ['w' => 300, 'h' => 200, 'ext' => 'webp', 'q' => 75, 'sharpen' => 'medium'],
        't600' => ['w' => 450, 'h' => 300, 'ext' => 'webp', 'q' => 75, 'sharpen' => 'none'],
    ], json_encode($plan));
check('F. the engine of this machine', $renderer->engineFor($settings) === Engines::best(\Z77\Imaging\Format::Webp)->name());

$squarePath = $base . '/square.jpg';
$square     = TestJpeg::withExif(TestJpeg::quadrants(900, 900), 1);
file_put_contents($squarePath, $square);
$out = $renderer->render($squarePath, 1, ImageTypeRenderer::centreCrop(900, 900, 1.5), 900, 900, $kachel, $settings);
$t300 = $out['variants']['t300'] ?? null;
$t600 = $out['variants']['t600'] ?? null;
check('F. both sizes rendered at the type\'s size and format', $t300 !== null && $t600 !== null && $t300->width === 300 && $t300->height === 200
    && $t600->width === 600 && $t600->height === 400 && $t300->ext === 'webp' && str_starts_with($t300->bytes, 'RIFF'));
check('F. … the row carries quality and sharpening', ($t300?->toMeta()['q'] ?? null) === 75 && ($t300?->toMeta()['sharpen'] ?? null) === 'medium');
check('F. … the engine named, colours as they were (no profile in the source)', $out['engine'] === $renderer->engineFor($settings) && $out['colourConverted'] === true);
check('F. the source carried GPS and a camera tag, no output does', hasMetadata($square) && $t300 !== null && !hasMetadata($t300->bytes) && !hasMetadata($t600->bytes));
check('F. the work directory is removed', glob($base . '/work/*') === []);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "G. Saving into an image type\n";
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
/** The project's image profiles; the kachel type's format and the WebP quality are what the rebuild steps change. */
$setProfiles = static function (string $kachelFormat = 'webp', ?int $webpQuality = null) use ($site, $repo): void {
    file_put_contents($site . '/project-override/src/App/Config/imageProfilesConfig.inc.php', "<?php\nreturn " . var_export(['front' => [
        'kachel' => ['format' => $kachelFormat, 't300' => ['w' => 300, 'h' => 200], 't600' => ['w' => 600, 'h' => 400]],
        'band'   => ['format' => 'jpg', 'b400' => ['w' => 400]],
        'alt'    => ['w400' => ['w' => 400]],
    ]], true) . ";\n");
    $dms = $site . '/project-override/src/App/Config/dmsConfig.inc.php';
    if ($webpQuality === null) {
        @unlink($dms);
    } else {
        file_put_contents($dms, "<?php\n\$c = require " . var_export($repo . '/packages/module-dms/src/App/Config/dmsConfig.inc.php', true) . ";\n"
            . "\$c['imageTypeDefaults']['quality']['webp'] = {$webpQuality};\nreturn \$c;\n");
    }
    removeTree($site . '/var/cache');
};
$setProfiles();
/** The folders that list a type. */
$setLists = static function (array $front) use ($site): void {
    file_put_contents($site . '/project-override/src/App/Config/folderTypesConfig.inc.php', "<?php\nreturn " . var_export(['front' => $front], true) . ";\n");
    removeTree($site . '/var/cache');
};
$setLists(['kachel' => ['kachel'], 'band' => ['band']]);

// 1 Drive › 2 front (public) › 3 kachel (WebP 3:2) · 4 band (JPG, no aspect) · 5 alt and 6 ablage (legacy).
$folder = static fn (int $id, ?int $parent, string $name, array $extra = []): array => $extra + ['id' => $id, 'name' => $name, 'active' => true, 'slug' => strtolower($name), 'delivery_mode' => null, 'sort_key' => $id, 'parent_id' => $parent, 'system' => false];
mkdir($site . '/data/documents', 0777, true);
file_put_contents($site . '/data/documents/folders.json', json_encode([
    $folder(1, null, 'Drive', ['key' => 'drive', 'system' => true]),
    $folder(2, 1, 'front', ['delivery_mode' => 'public']),
    $folder(3, 2, 'kachel'),
    $folder(4, 2, 'band'),
    $folder(5, 2, 'alt', ['profile' => 'alt']),
    $folder(6, 2, 'ablage', ['profile' => 'alt']),
], JSON_PRETTY_PRINT));
$documentsFile = $site . '/data/documents/documents.json';
file_put_contents($documentsFile, '[]');
file_put_contents($site . '/data/documents/access_control.json', '[]');

define('ABS_BASE_PATH', $site);
ini_set('log_errors', '1');
ini_set('error_log', $base . '/php.log');
final class ImageTypesFakeAuth
{
    public function getCurrentUser(): \Z77\Shared\Auth\AuthUser
    {
        return new \Z77\Shared\Auth\AuthUser(['id' => 9, 'user_name' => 'chef', 'roles' => ['superUser'], 'realm' => \Z77\Shared\Auth\AuthUser::REALM_BACKEND]);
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
    ->set('AuthService', fn () => new ImageTypesFakeAuth(), true);
$wire();
DI::getCacheManager()->setCacheDir($site . '/var/cache');

$blobDir = static fn (int $id): string => "{$site}/data/blobs/0/{$id}";
$blobs   = static function (int $id) use ($blobDir): array {
    // The public copy of the original (ADR-016 addendum 2026-12-26) is not the subject here.
    $names = array_values(array_filter(array_map('basename', glob($blobDir($id) . '/*') ?: []), static fn (string $n): bool => !str_starts_with($n, 'orig-clean')));
    sort($names);

    return $names;
};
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
$count = static fn (): int => count(json_decode((string) file_get_contents($documentsFile), true) ?: []);
$req   = static fn (string $name, string $mime, int $folderId, array $extra = []): SaveRequest => new SaveRequest(...['originalName' => $name, 'mimeType' => $mime, 'folderId' => $folderId] + $extra);
$keys  = static function (array $variants): array {
    $names = array_map('strval', array_keys($variants));
    sort($names);

    return $names;
};
$newSaves = static fn (?ImageTypeRenderer $renderer = null, ?ComputationLock $lock = null): SaveService => new SaveService(
    new \Z77\Module\Dms\Blob\LocalBlobStorage(),
    DI::getUnifiedEntityManager(),
    ImageProfileRegistry::fromConfig(),
    GdImageProcessor::fromConfig(),
    \Z77\Module\Dms\Images\UploadTypes::fromConfig(),
    $renderer,
    $lock,
);

$docs = DocumentService::create();
$foto = $docs->saveGenerated($square, $req('foto.jpg', 'image/jpeg', 3));
$fid  = (int) $foto->getId();
$v    = $foto->getVariants();
$img  = $foto->getImage();
check('G. a square photo into the 3:2 WebP type: the previews and both sizes', $keys($v) === ['m', 's', 't300', 't600'], json_encode(array_keys($v)));
check('G. … the previews by GD in the source format, without type values', ($v['s']['ext'] ?? '') === 'jpg' && ($v['m']['ext'] ?? '') === 'jpg' && !isset($v['s']['q']) && !isset($v['m']['sharpen']));
check('G. … the sizes as the type says: WebP 75, medium, 300 × 200 and 600 × 400',
    ($v['t300'] ?? []) == ['w' => 300, 'h' => 200, 'bytes' => filesize($blobDir($fid) . '/t300.webp'), 'ext' => 'webp', 'sum' => substr(hash_file('sha256', $blobDir($fid) . '/t300.webp'), 0, 8), 'q' => 75, 'sharpen' => 'medium']
    && ($v['t600']['w'] ?? 0) === 600 && ($v['t600']['h'] ?? 0) === 400, json_encode($v['t300'] ?? null));
check('G. … no metadata in a stored size', !hasMetadata((string) file_get_contents($blobDir($fid) . '/t600.webp')));
check('G. the record: centre crop, marked automatic, no choice, the engine, the pipeline, the colours',
    ($img['crop'] ?? null) === ['x' => 0, 'y' => 150, 'w' => 900, 'h' => 600] && ($img['cropAuto'] ?? null) === true && ($img['choice'] ?? null) === []
    && ($img['engine'] ?? null) === Engines::best(\Z77\Imaging\Format::Webp)->name() && ($img['pipeline'] ?? null) === Imaging::PIPELINE
    && ($img['colour'] ?? null) === true && is_string($img['at'] ?? null), json_encode($img));
check('G. … the profile is the type\'s name, the stored record says the same', $foto->getProfile() === 'kachel' && ($stored($fid)['image']['crop']['y'] ?? null) === 150);
check('G. the marks: only «Ausschnitt automatisch»', $docs->imageMarks($foto) === [ImageMarks::AUTO_CROP => 'Ausschnitt automatisch'], json_encode($docs->imageMarks($foto)));
check('G. no failure reported for the upload row', SaveService::imageFailure($fid) === null);
$etag = (new ReflectionProperty(FileResponse::class, 'etag'))->getValue($docs->serve($foto, 't300', false, null, report: false));
check('G. a size\'s ETag carries its content stamp', $etag === $foto->getChecksum() . '-t300-' . $v['t300']['sum'], (string) $etag);

$klein = $docs->saveGenerated(TestJpeg::quadrants(450, 300), $req('klein.jpg', 'image/jpeg', 3));
$kv    = $klein->getVariants();
check('G. smaller than the type: the large size at the picture\'s size, not sharpened', ($kv['t600']['w'] ?? 0) === 450 && ($kv['t600']['sharpen'] ?? '') === 'none' && ($kv['t300']['sharpen'] ?? '') === 'medium', json_encode($kv['t600'] ?? null));
check('G. … the aspect fits: no crop; marked «Kleiner als Bildtyp» only', array_key_exists('crop', $klein->getImage()) && $klein->getImage()['crop'] === null && ($klein->getImage()['cropAuto'] ?? null) === false
    && $docs->imageMarks($klein) === [ImageMarks::SMALLER => 'Kleiner als Bildtyp'], json_encode($docs->imageMarks($klein)));

$before    = $count();
$diskStart = $disk();
$glass     = alphaPng(300, 200, true);
$refusal   = '';
try {
    $docs->saveGenerated($glass, $req('glas.png', 'image/png', 4));
} catch (\RuntimeException $e) {
    $refusal = $e->getMessage();
}
check('G. a transparent PNG into a JPG type is refused, the way out named', str_contains($refusal, 'Transparenz') && str_contains($refusal, '«Bilder einzeln anpassen»'), $refusal);
check('G. … as a refusal the upload row shows (no technical prefix)', preg_match('/^[A-Za-z]+: /', $refusal) === 0);
check('G. … nothing stored: no record, no blob', $count() === $before && $disk() === $diskStart);
$waiting = $docs->saveGenerated($glass, $req('glas.png', 'image/png', 4, ['adjustEach' => true]));
check('G. with «Bilder einzeln anpassen»: stored with the previews (PNG), no size of the type', $keys($waiting->getVariants()) === ['m', 's'] && ($waiting->getVariants()['s']['ext'] ?? '') === 'png');
check('G. … marked «Fassungen fehlen», the upload row told why', isset($docs->imageMarks($waiting)[ImageMarks::MISSING]) && str_starts_with((string) SaveService::imageFailure((int) $waiting->getId()), 'Fassungen fehlen: '));
$opaque = $docs->saveGenerated(alphaPng(300, 200, false), $req('deckend.png', 'image/png', 4));
check('G. an alpha channel without a transparent pixel is computed into the JPG type', ($opaque->getVariants()['b400']['ext'] ?? '') === 'jpg' && ($opaque->getVariants()['b400']['w'] ?? 0) === 300);
$glassWebp = $docs->saveGenerated($glass, $req('glas.png', 'image/png', 3));
check('G. the transparent PNG into the WebP type is computed', ($glassWebp->getVariants()['t300']['ext'] ?? '') === 'webp' && $docs->imageMarks($glassWebp) === [ImageMarks::SMALLER => 'Kleiner als Bildtyp'], json_encode($docs->imageMarks($glassWebp)));
check('G. … its slug is unique although the extension differs from the JPG in the folder', $glassWebp->getSlug() === 'glas' && $docs->saveGenerated(alphaPng(300, 200, false), $req('foto.png', 'image/png', 3))->getSlug() === 'foto-2');

$gif = imagecreatetruecolor(240, 160);
imagefill($gif, 0, 0, imagecolorallocate($gif, 10, 200, 10));
ob_start();
imagegif($gif);
$gifRefusal = '';
$before     = $count();
try {
    $docs->saveGenerated((string) ob_get_clean(), $req('bild.gif', 'image/gif', 3));
} catch (\RuntimeException $e) {
    $gifRefusal = $e->getMessage();
}
check('G. a GIF in the type folder: refused, the list named, nothing stored', $gifRefusal === 'Dieser Ordner nimmt: Kachel (Bild)' && $count() === $before, $gifRefusal);
$plain = $docs->saveGenerated(TestJpeg::quadrants(600, 400), $req('original.jpg', 'image/jpeg', 3, ['showOriginal' => true]));
check('G. «Originalbild unverändert ausliefern» is ignored in a type folder', !$plain->showOriginal() && isset($plain->getVariants()['t600']));
$legacyPlain = $docs->saveGenerated(TestJpeg::quadrants(600, 400), $req('original.jpg', 'image/jpeg', 5, ['showOriginal' => true]));
check('G. … and kept in a legacy folder, as before', $legacyPlain->showOriginal() && $legacyPlain->getImage() === []);

// The pixel limit: a PNG header of 20 000 × 20 000 (400 MP), refused from the container alone.
$chunk = static fn (string $type, string $data): string => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
$huge  = "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', 20000, 20000, 8, 2, 0, 0, 0)) . $chunk('IEND', '');
$before    = $count();
$diskStart = $disk();
$tooBig    = '';
try {
    $docs->saveGenerated($huge, $req('riesig.png', 'image/png', 3));
} catch (\RuntimeException $e) {
    $tooBig = $e->getMessage();
}
check('G. above the pixel limit: refused before anything is stored', str_starts_with($tooBig, 'Bild zu gross: 20000 × 20000 px') && $count() === $before && $disk() === $diskStart, $tooBig);

$failing = $newSaves(new ImageTypeRenderer(ImageTypeDefaults::fromConfig(), $site . '/var/lib/dms/imaging', 'vips'));
$broken  = $failing->saveGenerated($square, $req('kaputt.jpg', 'image/jpeg', 3));
$bid     = (int) $broken->getId();
check('G. the engine fails: original and previews stored, no size of the type', $keys($broken->getVariants()) === ['m', 's'] && in_array('orig.jpg', $blobs($bid), true));
check('G. … marked «Fassungen fehlen», the row told why, the record without engine',
    isset($docs->imageMarks($broken)[ImageMarks::MISSING]) && str_starts_with((string) SaveService::imageFailure($bid), 'Fassungen fehlen: ')
    && !isset($broken->getImage()['engine']) && ($broken->getImage()['cropAuto'] ?? null) === true, (string) SaveService::imageFailure($bid));

// The lock: another process computes; a save into a type waits, gives up, stores nothing.
$lockFile = $site . '/var/lib/dms/imaging.lock';
@mkdir(dirname($lockFile), 0777, true);
file_put_contents($base . '/holder.php', "<?php\n\$h = fopen(\$argv[1], 'c');\nflock(\$h, LOCK_EX);\necho \"held\\n\";\nfgets(STDIN);\n");
$holder = proc_open([PHP_BINARY, $base . '/holder.php', $lockFile], [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $holderPipes);
$held   = trim((string) fgets($holderPipes[1]));
$busy   = $newSaves(null, new ComputationLock($lockFile, 1));
$before    = $count();
$diskStart = $disk();
check('G. the lock held by another process', $held === 'held');
check('G. … a save into a type gives up with «bitte erneut versuchen»', thrown(static fn () => $busy->saveGenerated($square, $req('warten.jpg', 'image/jpeg', 3))) === ComputationBusy::class
    && str_contains((new ComputationBusy())->getMessage(), 'erneut versuchen'));
check('G. … and stored nothing', $count() === $before && $disk() === $diskStart);
check('G. … a legacy folder takes no lock', $busy->saveGenerated($square, $req('frei.jpg', 'image/jpeg', 6))->getId() !== null);
fclose($holderPipes[0]);
fclose($holderPipes[1]);
proc_close($holder);
check('G. … released, the save goes through', isset($busy->saveGenerated($square, $req('danach.jpg', 'image/jpeg', 3))->getVariants()['t300']));

// ═══════════════════════════════════════════════════════════════════════════════════
echo "H. Move, folder types, recompute\n";
$kid = (int) $klein->getId();
$docs->move($kid, 4);
$moved = $stored($kid);
check('H. moved into the JPG type: recomputed in the same request', ($moved['profile'] ?? null) === 'band' && $keys($moved['variants'] ?? []) === ['b400', 'm', 's']
    && ($moved['variants']['b400']['ext'] ?? '') === 'jpg' && ($moved['variants']['b400']['w'] ?? 0) === 400, json_encode($moved['variants'] ?? null));
check('H. … the WebP blobs of the old type gone', $blobs($kid) === ['b400.jpg', 'm.jpg', 'orig.jpg', 's.jpg'], json_encode($blobs($kid)));
check('H. … no aspect, no crop, no mark', array_key_exists('crop', $moved['image'] ?? []) && $moved['image']['crop'] === null && DocumentService::create()->imageMarks($docs->get($kid)) === []);
$docs->move($kid, 6);
$moved = $stored($kid);
check('H. moved out to a legacy profile: the legacy sizes by GD', ($moved['profile'] ?? null) === 'alt' && $keys($moved['variants'] ?? []) === ['m', 's', 'w400'] && $blobs($kid) === ['m.jpg', 'orig.jpg', 's.jpg', 'w400.jpg'], json_encode($blobs($kid)));
check('H. … no mark there', DocumentService::create()->imageMarks($docs->get($kid)) === []);
$docs->move($kid, 3, recompute: false);
check('H. a move without recompute (several documents): marked «Typ passt nicht zum Ordner», variants as they were',
    DocumentService::create()->imageMarks($docs->get($kid)) === [ImageMarks::TYPE_CHANGED => 'Typ passt nicht zum Ordner'] && $keys($stored($kid)['variants'] ?? []) === ['m', 's', 'w400']);
$re = $docs->recomputeImage($kid);
check('H. recomputeImage(): changed, the reason named, the marks of the new state', $re['status'] === SaveService::REBUILD_CHANGED && str_contains($re['reason'], 'profile alt -> kachel')
    && $re['marks'] === [ImageMarks::SMALLER => 'Kleiner als Bildtyp'], json_encode($re));
check('H. … a second call changes nothing', $docs->recomputeImage($kid)['status'] === SaveService::REBUILD_UNCHANGED);
check('H. recomputeImage() of an unknown document: not found', thrown(static fn () => $docs->recomputeImage(9999)) === NotFoundException::class);

// The config gives folder 5 (legacy) the WebP type: «foto.jpg» and «foto.png» share one slug there.
$altJpg = $docs->saveGenerated(TestJpeg::quadrants(900, 900), $req('foto.jpg', 'image/jpeg', 5));
$altPng = $docs->saveGenerated(alphaPng(900, 900, false), $req('foto.png', 'image/png', 5));
$wiese  = $docs->saveGenerated(TestJpeg::quadrants(900, 900), $req('wiese.jpg', 'image/jpeg', 5));
check('H. a legacy folder keeps the slug rule per extension', $altJpg->getSlug() === 'foto' && $altPng->getSlug() === 'foto');
$setLists(['kachel' => ['kachel'], 'band' => ['band'], 'alt' => ['kachel']]);
$wire();
DI::getCacheManager()->setCacheDir($site . '/var/cache');
$fresh = DocumentService::create();
check('H. the folder lists an image type now: its pictures marked, no record yet',
    $fresh->imageMarks($fresh->get((int) $wiese->getId())) === [ImageMarks::TYPE_CHANGED => 'Typ passt nicht zum Ordner'] && ($stored((int) $wiese->getId())['image'] ?? []) === []);
$re = $fresh->recomputeImage((int) $wiese->getId());
check('H. … recomputed: a record, the type\'s sizes, the auto crop marked', $re['status'] === SaveService::REBUILD_CHANGED && str_contains($re['reason'], 'no image record')
    && $re['marks'] === [ImageMarks::AUTO_CROP => 'Ausschnitt automatisch'] && isset($stored((int) $wiese->getId())['variants']['t300']) && !isset($stored((int) $wiese->getId())['variants']['w400']), json_encode($re));
$re = $fresh->recomputeImage((int) $altJpg->getId());
check('H. two pictures on one address: left untouched, the collision named', $re['status'] === SaveService::REBUILD_COLLISION && str_contains($re['reason'], 'document ' . $altPng->getId())
    && isset($re['marks'][ImageMarks::TYPE_CHANGED]) && isset($stored((int) $altJpg->getId())['variants']['w400']), json_encode($re));

// The partition's key is its name in the configs (`key ?? slug`).
$partition = \Z77\Module\Dms\Services\FolderService::create();
$rekey = static function (?string $key) use ($partition): string {
    try {
        $partition->setKey(2, $key);

        return '';
    } catch (\Z77\Module\Dms\Services\FolderChangeRefused $e) {
        return $e->getMessage();
    }
};
$keyOf = static fn (): ?string => array_column(json_decode((string) file_get_contents($site . '/data/documents/folders.json'), true), 'key', 'id')[2] ?? null;
$got   = $rekey('anders');
check('H. the partition gets a key its lists do not stand under: refused, the way down and one document named, nothing written',
    preg_match('/^«front › (kachel|band|alt)» bekäme andere Typen und ist nicht leer: «[^»]+»\.$/u', $got) === 1 && $keyOf() === null, $got);
check('H. … the key that says what the slug says, and taking it away again: they go', $rekey('front') === '' && $keyOf() === 'front' && $rekey(null) === '' && $keyOf() === null);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "I. Rebuild through the CLI entry\n";
/** @return array{0: int, 1: string} exit code and output of the CLI entry, run from the project root */
$cli = static function (string ...$args) use ($site, $repo, $base): array {
    $cmd  = array_merge([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'error_log=' . $base . '/cli.log', $repo . '/packages/module-dms/bin/dms-rebuild-variants.php'], $args);
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $site);
    $out  = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($proc), (string) $out];
};
$rowsWith = static fn (string $out, string $status): int => (int) preg_match_all('/^\s*\d+\s+' . $status . '\s/m', $out);

$diskBefore = $disk();
$jsonBefore = (string) file_get_contents($documentsFile);
[$code, $out] = $cli('--apply', '--id=' . $fid);
check('I. a picture whose record matches: `unchanged`', $code === 0 && $rowsWith($out, 'unchanged') === 1, $out);
check('I. … nothing written, no token moved', $disk() === $diskBefore && file_get_contents($documentsFile) === $jsonBefore);
[$code, $out] = $cli('--id=' . $bid);
check('I. the failed one: trial run `changed`, «sizes missing», nothing written', $code === 0 && $rowsWith($out, 'changed') === 1 && str_contains($out, 'sizes missing')
    && file_get_contents($documentsFile) === $jsonBefore, $out);
[$code, $out] = $cli('--apply', '--id=' . $bid);
check('I. … applied: the sizes computed, the record complete', $code === 0 && isset($stored($bid)['variants']['t300']) && isset($stored($bid)['image']['engine']), $out);
[$code, $out] = $cli('--id=' . $altJpg->getId());
check('I. the collision row: named, not a failure (exit 0)', $code === 0 && $rowsWith($out, 'collision') === 1 && str_contains($out, 'address collision'), $out);

$setProfiles('webp', 80);
$rowsBefore = $stored($fid)['variants'];
$diskBefore = $disk();
$jsonBefore = (string) file_get_contents($documentsFile);
[$code, $out] = $cli('--id=' . $fid);
check('I. another WebP quality: trial run `changed`, «quality» named, nothing written', $code === 0 && $rowsWith($out, 'changed') === 1 && str_contains($out, 'quality')
    && $disk() === $diskBefore && file_get_contents($documentsFile) === $jsonBefore, $out);
[$code, $out] = $cli('--apply', '--id=' . $fid);
$rowsQ80 = $stored($fid)['variants'];
check('I. … applied: the sizes at 80 with new stamps, the previews untouched', $code === 0 && ($rowsQ80['t300']['q'] ?? 0) === 80 && $rowsQ80['t300']['sum'] !== $rowsBefore['t300']['sum']
    && $rowsQ80['s'] === $rowsBefore['s'] && $rowsQ80['m'] === $rowsBefore['m'], $out);
$diskBefore = $disk();
$jsonBefore = (string) file_get_contents($documentsFile);
[$code, $out] = $cli('--apply', '--id=' . $fid);
check('I. … a second `--apply` changes nothing', $code === 0 && $rowsWith($out, 'unchanged') === 1 && $disk() === $diskBefore && file_get_contents($documentsFile) === $jsonBefore, $out);

$atBefore = $stored($fid)['image']['at'] ?? null;
[$code, $out] = $cli('--apply', '--reencode', '--id=' . $fid);
check('I. `--reencode`: recomputed although the record matches, the reason named', $code === 0 && $rowsWith($out, 'changed') === 1 && str_contains($out, 're-encode'), $out);
check('I. … the edit stamp stays (crop and choice unchanged)', ($stored($fid)['image']['at'] ?? null) === $atBefore && $atBefore !== null);

mkdir($site . '/public/media/front/kachel', 0777, true);
$staticCopy = $site . '/public/media/front/kachel/foto.t300.webp';
copy($blobDir($fid) . '/t300.webp', $staticCopy);
$setProfiles('jpg', 80);
[$code, $out] = $cli('--apply', '--id=' . $fid);
$rowsJpg = $stored($fid)['variants'];
check('I. the type switched to JPG: the sizes recomputed as JPG, the format change named', $code === 0 && str_contains($out, 'format webp -> jpg')
    && ($rowsJpg['t300']['ext'] ?? '') === 'jpg' && ($rowsJpg['t300']['q'] ?? 0) === 60, $out);
check('I. … the old WebP blobs and the static copy gone', $blobs($fid) === ['m.jpg', 'orig.jpg', 's.jpg', 't300.jpg', 't600.jpg'] && !is_file($staticCopy), json_encode($blobs($fid)));
[$code, $out] = $cli('--force');
check('I. an unknown argument: refused, `--reencode` named among the known ones', $code === 1 && str_contains($out, '--reencode'), $out);
$setProfiles();

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
