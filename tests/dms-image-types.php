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
 * Offline: no database, no installation — the config manager is a stub in the DI container.
 *
 * Run: php tests/dms-image-types.php
 */

$repo = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($repo . '/vendor/autoload.php')) {
    fwrite(STDERR, "dms-image-types: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $repo . '/vendor/autoload.php';

use Z77\Core\Config\Config;
use Z77\Core\DI;
use Z77\Module\Dms\Images\GdImageProcessor;
use Z77\Module\Dms\Images\ImageChoice;
use Z77\Module\Dms\Images\ImageOutputSettings;
use Z77\Module\Dms\Images\ImageProfile;
use Z77\Module\Dms\Images\ImageProfileRegistry;
use Z77\Module\Dms\Images\ImageTypeDefaults;
use Z77\Module\Dms\Images\VariantSpec;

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

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
