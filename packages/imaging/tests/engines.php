<?php

/**
 * z77/imaging — the engine checks, one set for every engine (vips, Imagick, GD).
 *
 * Two uses:
 *
 *   1. On a HOST (the only place vips and Imagick run), standalone, by the owner or on his order,
 *      in a directory he names outside every project:
 *
 *        php84 engines.php                      every available engine, small fixtures
 *        php84 engines.php --big                plus 45 MP JPEG / WebP and several outputs from one
 *                                               master, with time and peak memory per engine
 *        php84 engines.php --big-source=/p.jpg  the 45 MP section with a real photo instead of the
 *                                               generated one
 *        php84 engines.php --engine=vips        one engine only
 *        php84 engines.php --work=/dir          temporary files there (default: the system temp dir)
 *
 *      Needs the package next to it (`../autoload.php`); nothing else, no Composer.
 *
 *   2. Required by the monorepo harness `tests/imaging.php`, which runs the same checks for the
 *      engines the machine has (GD on the dev machine) and skips the others.
 *
 * What is checked (plan §13 stage 1): A job and output validation, B container inspection
 * (formats, stored size, alpha, animation, ICC profile reader, pixel limit), C engine selection;
 * per engine: three formats from one master, never enlarged, crop, pipeline order, all eight
 * orientations and the orientation contract (EXIF in the file is ignored), sharpening steps change
 * pixels and leave opacity and edge pixels alone, transparency into PNG / WebP / JPEG, colours of a
 * wide-gamut, an sRGB-tagged, a 16-bit and a CMYK source, no metadata in the outputs, determinism,
 * a source that cannot be decoded. Every fixture is made here (GD and hand-built bytes; the CMYK
 * JPEG with Imagick) — no binary file in the repository.
 *
 * Output follows the z77 harness contract: `X. Title` sections, `  ok   …` / `  FAIL … — …` lines,
 * `N passed, M failed` last; exit 0 green, 1 a failed check, 2 GD missing (fixtures need it).
 */

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use Z77\Imaging\EncodeFailed;
use Z77\Imaging\Engine\Engine;
use Z77\Imaging\Engines;
use Z77\Imaging\Format;
use Z77\Imaging\Imaging;
use Z77\Imaging\ImagingException;
use Z77\Imaging\InsufficientMemory;
use Z77\Imaging\InvalidJob;
use Z77\Imaging\Job;
use Z77\Imaging\Output;
use Z77\Imaging\Probe;
use Z77\Imaging\Rect;
use Z77\Imaging\Rendered;
use Z77\Imaging\Sharpen;
use Z77\Imaging\UnsupportedSource;

final class ImagingEngineChecks
{
    public int $pass = 0;
    public int $fail = 0;

    /** @var list<array{engine: string, case: string, seconds: float, php: int, process: ?int, result: string}> */
    public array $timings = [];

    /** @var array<string, string> fixture name => path */
    private array $fixtures = [];

    private int $jobs = 0;

    public function __construct(private readonly string $work)
    {
    }

    // ------------------------------------------------------------------ output

    public function section(string $title): void
    {
        echo "\n{$title}\n";
    }

    public function check(string $label, bool $ok, string $detail = ''): void
    {
        if ($ok) {
            $this->pass++;
            echo "  ok   {$label}\n";
        } else {
            $this->fail++;
            echo "  FAIL {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
        }
    }

    public function note(string $text): void
    {
        echo "  --   {$text}\n";
    }

    /** Runs $fn and checks that it throws $class (and nothing else). */
    public function throws(string $label, string $class, callable $fn): void
    {
        try {
            $fn();
            $this->check($label, false, "no exception, expected {$class}");
        } catch (\Throwable $e) {
            $this->check($label, $e instanceof $class, get_class($e) . ': ' . $e->getMessage());
        }
    }

    // ---------------------------------------------------------------- fixtures

    /** Builds every fixture once; GD is required for them. */
    public function makeFixtures(): void
    {
        $dir = $this->work . '/fixtures';
        @mkdir($dir, 0777, true);
        $put = function (string $name, string $bytes) use ($dir): void {
            file_put_contents($dir . '/' . $name, $bytes);
            $this->fixtures[$name] = $dir . '/' . $name;
        };

        // Four quadrants 64 x 48: red, green / blue, yellow.
        $put('quadrants.png', self::gdBytes('png', 64, 48, static function (\GdImage $im): void {
            imagefilledrectangle($im, 0, 0, 31, 23, 0xFF0000);
            imagefilledrectangle($im, 32, 0, 63, 23, 0x00FF00);
            imagefilledrectangle($im, 0, 24, 31, 47, 0x0000FF);
            imagefilledrectangle($im, 32, 24, 63, 47, 0xFFFF00);
        }));

        // 3 x 2 blocks of 8 px, six distinct colours: every orientation is told apart.
        $put('blocks.png', self::gdBytes('png', 24, 16, static function (\GdImage $im): void {
            foreach (self::BLOCKS as $row => $colours) {
                foreach ($colours as $col => $rgb) {
                    imagefilledrectangle($im, $col * 8, $row * 8, $col * 8 + 7, $row * 8 + 7, $rgb);
                }
            }
        }));

        // Stored landscape 40 x 20 (left red, right blue) with EXIF Orientation 6 and an sRGB profile.
        $sideways = self::gdBytes('jpeg', 40, 20, static function (\GdImage $im): void {
            imagefilledrectangle($im, 0, 0, 19, 19, 0xFF0000);
            imagefilledrectangle($im, 20, 0, 39, 19, 0x0000FF);
        });
        $sideways = self::jpegInsert($sideways, self::exifOrientation(6) . self::iccSegments(self::srgbIcc(), 1));
        $put('sideways.jpg', $sideways);

        // Vertical bars of 4 px (90 / 160 grey) for the sharpening steps, 128 x 96.
        $put('bars.png', self::gdBytes('png', 128, 96, static function (\GdImage $im): void {
            for ($x = 0; $x < 128; $x += 8) {
                imagefilledrectangle($im, $x, 0, $x + 3, 95, 0x5A5A5A);
                imagefilledrectangle($im, $x + 4, 0, $x + 7, 95, 0xA0A0A0);
            }
        }));

        // 40 x 40: left half transparent, right half opaque with horizontal stripes of 2 px.
        $put('transparent.png', self::gdBytes('png', 40, 40, static function (\GdImage $im): void {
            imagealphablending($im, false);
            imagesavealpha($im, true);
            imagefilledrectangle($im, 0, 0, 19, 39, imagecolorallocatealpha($im, 0, 0, 0, 127));
            for ($y = 0; $y < 40; $y += 4) {
                imagefilledrectangle($im, 20, $y, 39, $y + 1, 0x5A5A5A);
                imagefilledrectangle($im, 20, $y + 2, 39, $y + 3, 0xA0A0A0);
            }
        }, true));

        // An alpha channel that is opaque everywhere.
        $put('opaque-alpha.png', self::gdBytes('png', 16, 16, static function (\GdImage $im): void {
            imagealphablending($im, false);
            imagesavealpha($im, true);
            imagefilledrectangle($im, 0, 0, 15, 15, imagecolorallocatealpha($im, 30, 60, 90, 0));
        }, true));

        // Flat colour 32 x 32 tagged with sRGB and with a wide-gamut profile (same numbers).
        $flat = self::gdBytes('png', 32, 32, static function (\GdImage $im): void {
            imagefilledrectangle($im, 0, 0, 31, 31, self::rgb(self::WIDE_INPUT));
        });
        $put('srgb-tagged.png', self::pngInsertIccp($flat, self::srgbIcc()));
        $put('wide-gamut.png', self::pngInsertIccp($flat, self::wideIcc()));

        // JPEG with the sRGB profile split over two APP2 segments.
        $put('icc-split.jpg', self::jpegInsert(
            self::gdBytes('jpeg', 8, 8, static fn (\GdImage $im) => imagefilledrectangle($im, 0, 0, 7, 7, 0x336699)),
            self::iccSegments(self::srgbIcc(), 2),
        ));

        // 16-bit RGBA, hand-built: a flat (0x8080, 0x4040, 0xC0C0) opaque, 24 x 16.
        $put('sixteen.png', self::png16(24, 16, [0x8080, 0x4040, 0xC0C0, 0xFFFF]));

        $put('plain.jpg', self::gdBytes('jpeg', 16, 16, static fn (\GdImage $im) => imagefilledrectangle($im, 0, 0, 15, 15, 0x808080)));
        if (function_exists('imagewebp')) {
            $put('plain.webp', self::gdBytes('webp', 16, 16, static fn (\GdImage $im) => imagefilledrectangle($im, 0, 0, 15, 15, 0x808080)));
            $put('alpha.webp', self::gdBytes('webp', 16, 16, static function (\GdImage $im): void {
                imagealphablending($im, false);
                imagesavealpha($im, true);
                imagefilledrectangle($im, 0, 0, 7, 15, imagecolorallocatealpha($im, 0, 0, 0, 127));
                imagefilledrectangle($im, 8, 0, 15, 15, 0xFF0000);
            }, true));
        }
        $put('picture.gif', self::gdBytes('gif', 8, 8, static fn (\GdImage $im) => imagefilledrectangle($im, 0, 0, 7, 7, 0x00FF00)));
        $put('animated.webp', self::animatedWebpHeader(64, 64));
        $put('animated.png', self::pngInsertChunk(self::gdBytes('png', 8, 8, static fn () => null), 'acTL', pack('NN', 2, 0)));
        $put('huge-side.png', self::pngHeaderOnly(70_000, 1));
        $put('huge-area.png', self::pngHeaderOnly(20_000, 10_000));
        $put('wide-17000.png', self::pngHeaderOnly(17_000, 10));
        $put('header-only.png', self::pngHeaderOnly(32, 32));
        $put('text.txt', "not an image\n");

        // CMYK JPEG without a profile — only ImageMagick writes one here.
        if (class_exists(\Imagick::class)) {
            try {
                $im = new \Imagick();
                $im->newImage(32, 32, new \ImagickPixel('rgb(255,0,0)'));
                $im->transformImageColorspace(\Imagick::COLORSPACE_CMYK);
                $im->setImageFormat('jpeg');
                $im->setImageCompressionQuality(100);
                $put('cmyk.jpg', $im->getImageBlob());
                $im->clear();
            } catch (\Throwable $e) {
                $this->note('CMYK fixture not made: ' . $e->getMessage());
            }
        }
    }

    public function fixture(string $name): string
    {
        return $this->fixtures[$name] ?? throw new \RuntimeException("fixture {$name} missing");
    }

    public function hasFixture(string $name): bool
    {
        return isset($this->fixtures[$name]);
    }

    // ---------------------------------------------------------------- general

    /** A. Job and output validation, B. container inspection, C. engine selection. */
    public function runGeneral(): void
    {
        $this->section('A. Job and output validation');
        $out = static fn (string $name = 'o', int $w = 16, ?int $h = null, Format $f = Format::Png, ?int $q = null): Output
            => new Output($name, $w, $h, $f, $q, Sharpen::None);
        $this->throws('Rect with a negative origin', InvalidJob::class, static fn () => new Rect(-1, 0, 4, 4));
        $this->throws('Rect of width 0', InvalidJob::class, static fn () => new Rect(0, 0, 0, 4));
        $this->throws('Output name with a slash', InvalidJob::class, static fn () => $out('a/b'));
        $this->throws('Output name empty', InvalidJob::class, static fn () => $out(''));
        $this->throws('Output width 0', InvalidJob::class, static fn () => $out('o', 0));
        $this->throws('JPEG without quality', InvalidJob::class, static fn () => $out('o', 16, null, Format::Jpeg, null));
        $this->throws('WebP quality 0', InvalidJob::class, static fn () => $out('o', 16, null, Format::Webp, 0));
        $this->throws('JPEG quality 101', InvalidJob::class, static fn () => $out('o', 16, null, Format::Jpeg, 101));
        $this->throws('PNG with a quality', InvalidJob::class, static fn () => $out('o', 16, null, Format::Png, 80));
        $src = $this->fixture('quadrants.png');
        $this->throws('orientation 0', InvalidJob::class, fn () => new Job($src, 0, null, [$out()], $this->work));
        $this->throws('orientation 9', InvalidJob::class, fn () => new Job($src, 9, null, [$out()], $this->work));
        $this->throws('no outputs', InvalidJob::class, fn () => new Job($src, 1, null, [], $this->work));
        $this->throws('two outputs named alike (case-insensitive)', InvalidJob::class, fn () => new Job($src, 1, null, [$out('t'), $out('T')], $this->work));
        $this->throws('unknown engine name', InvalidJob::class, fn () => new Job($src, 1, null, [$out()], $this->work, 'magic'));

        $render = fn (string $fixture, int $orientation, ?Rect $crop, array $outputs, ?string $dir = null): \Z77\Imaging\Result
            => Imaging::render(new Job($this->fixture($fixture), $orientation, $crop, $outputs, $dir ?? $this->jobDir()));
        $this->throws('crop outside the picture', InvalidJob::class, fn () => $render('quadrants.png', 1, new Rect(40, 0, 32, 24), [$out()]));
        $this->throws('crop checked in DISPLAY orientation (64 x 48 turned is 48 x 64)', InvalidJob::class, fn () => $render('quadrants.png', 6, new Rect(0, 0, 64, 48), [$out()]));
        $this->throws('output aspect more than 1 px off the crop', InvalidJob::class, fn () => $render('quadrants.png', 1, null, [$out('o', 32, 30)]));
        $this->throws('WebP output side above 16383 px refused before decoding', InvalidJob::class, fn () => $render('wide-17000.png', 1, null, [new Output('w', 17_000, null, Format::Webp, 80, Sharpen::None)]));
        $this->throws('work directory missing', InvalidJob::class, fn () => $render('quadrants.png', 1, null, [$out()], $this->work . '/does-not-exist'));

        $this->section('B. Container inspection (Probe)');
        $jpeg = Probe::inspect($this->fixture('sideways.jpg'));
        $this->check('JPEG: format and STORED size (EXIF 6 not applied: 40 x 20)', $jpeg->format === Format::Jpeg && $jpeg->width === 40 && $jpeg->height === 20, "{$jpeg->width}x{$jpeg->height}");
        $this->check('JPEG: no alpha, sRGB profile found', !$jpeg->alpha && $jpeg->profile && $jpeg->srgbProfile);
        $split = Probe::inspect($this->fixture('icc-split.jpg'));
        $this->check('JPEG: profile split over two APP2 segments joined and read as sRGB', $split->profile && $split->srgbProfile);
        $png = Probe::inspect($this->fixture('quadrants.png'));
        $this->check('PNG RGB: no alpha, no profile, not animated', $png->format === Format::Png && !$png->alpha && !$png->profile && !$png->animated && $png->width === 64);
        $this->check('PNG RGBA: alpha announced', Probe::inspect($this->fixture('transparent.png'))->alpha);
        $wide = Probe::inspect($this->fixture('wide-gamut.png'));
        $this->check('wide-gamut profile: present, not sRGB, needs a conversion', $wide->profile && !$wide->srgbProfile && $wide->needsColourConversion());
        $tagged = Probe::inspect($this->fixture('srgb-tagged.png'));
        $this->check('sRGB-tagged PNG: needs no conversion', $tagged->profile && $tagged->srgbProfile && !$tagged->needsColourConversion());
        $this->check('16-bit PNG: read, alpha announced', ($s = Probe::inspect($this->fixture('sixteen.png')))->alpha && $s->width === 24);
        if ($this->hasFixture('plain.webp')) {
            $webp = Probe::inspect($this->fixture('plain.webp'));
            $this->check('WebP lossy: format, size, no alpha', $webp->format === Format::Webp && $webp->width === 16 && !$webp->alpha && !$webp->animated);
            $this->check('WebP with alpha: alpha announced', Probe::inspect($this->fixture('alpha.webp'))->alpha);
        } else {
            $this->note('WebP container checks skipped: GD writes no WebP here');
        }
        $this->check('animated WebP: animated', Probe::inspect($this->fixture('animated.webp'))->animated);
        $this->check('APNG (acTL): animated', Probe::inspect($this->fixture('animated.png'))->animated);
        $this->throws('GIF refused', UnsupportedSource::class, fn () => Probe::inspect($this->fixture('picture.gif')));
        $this->throws('a text file refused', UnsupportedSource::class, fn () => Probe::inspect($this->fixture('text.txt')));
        $this->throws('a missing file refused', UnsupportedSource::class, fn () => Probe::inspect($this->work . '/missing.jpg'));
        $this->check('70000 x 1: outside the limits (side)', !Probe::inspect($this->fixture('huge-side.png'))->withinLimits());
        $this->check('20000 x 10000 (200 MP): outside the limits (area)', !Probe::inspect($this->fixture('huge-area.png'))->withinLimits());
        $dir = $this->jobDir();
        $this->throws('200 MP source refused from the header', UnsupportedSource::class, fn () => $render('huge-area.png', 1, null, [$out('big', 100)], $dir));
        $this->check('… and nothing written', $this->filesIn($dir) === []);
        $this->throws('animated WebP refused by render', UnsupportedSource::class, fn () => $render('animated.webp', 1, null, [$out()]));
        $this->throws('GIF refused by render', UnsupportedSource::class, fn () => $render('picture.gif', 1, null, [$out()]));
        $this->check('isTransparent: RGB PNG false without decoding', Probe::isTransparent($this->fixture('quadrants.png')) === false);
        $this->check('isTransparent: transparent PNG true', Probe::isTransparent($this->fixture('transparent.png')) === true);
        $this->check('isTransparent: alpha channel opaque everywhere false', Probe::isTransparent($this->fixture('opaque-alpha.png')) === false);

        $this->section('C. Engine selection');
        $names = array_map(static fn (Engine $e): string => $e->name(), Engines::all());
        $this->check('all() in the order vips, imagick, gd', $names === Engines::ORDER, implode(',', $names));
        $expected = null;
        foreach (Engines::all() as $engine) {
            $capable = $engine->name() === 'gd' || $engine->convertsColours();
            if ($engine->available() && $capable && $engine->writes(Format::Jpeg)) {
                $expected = $engine->name();
                break;
            }
        }
        $best = null;
        try {
            $best = Engines::best(Format::Jpeg)->name();
        } catch (ImagingException) {
        }
        $this->check("best(jpg) = first available, colour-capable (gd: fallback) engine: {$expected}", $best === $expected, (string) $best);
        $this->check('GD never counts as converting colours', (new \Z77\Imaging\Engine\GdEngine())->convertsColours() === false);
        $this->throws('named() of an unknown engine', InvalidJob::class, static fn () => Engines::named('magic'));
        $result = $render('quadrants.png', 1, null, [$out()]);
        $this->check('a job without an engine runs on best()', $result->engine === $best, $result->engine);
        foreach (Engines::all() as $engine) {
            if (!$engine->available()) {
                $this->throws("a job naming the missing engine {$engine->name()}", InvalidJob::class, fn () => Imaging::render(new Job($this->fixture('quadrants.png'), 1, null, [$out()], $this->jobDir(), $engine->name())));
                break;
            }
        }
    }

    // ----------------------------------------------------------------- engine

    /** The checks of one engine; $letter is its section letter. */
    public function runEngine(Engine $engine, string $letter): void
    {
        $name = $engine->name();
        $this->section("{$letter}. Engine {$name} " . $engine->version() . ($engine->convertsColours() ? ' (converts colours)' : ' (no colour conversion)'));
        $started = hrtime(true);
        self::memoryMark();

        $webp = $engine->writes(Format::Webp);
        if (!$webp) {
            $this->note("{$name} writes no WebP here: WebP checks skipped");
        }
        $run = fn (string $fixture, int $orientation, ?Rect $crop, array $outputs): \Z77\Imaging\Result
            => Imaging::render(new Job($this->fixture($fixture), $orientation, $crop, $outputs, $this->jobDir(), $name));
        $png = static fn (string $n, int $w, ?int $h = null, Sharpen $s = Sharpen::None): Output => new Output($n, $w, $h, Format::Png, null, $s);

        // Three formats from one master.
        $outputs = [new Output('j', 64, 48, Format::Jpeg, 85, Sharpen::Medium), $png('p', 64)];
        if ($webp) {
            $outputs[] = new Output('w', 64, null, Format::Webp, 80, Sharpen::Medium);
        }
        $result = $run('quadrants.png', 1, null, $outputs);
        $this->check("{$name}: result names the engine and its version", $result->engine === $name && $result->engineVersion === $engine->version());
        foreach ($result->outputs as $rendered) {
            $size = @getimagesize($rendered->path);
            $type = [IMAGETYPE_JPEG => Format::Jpeg, IMAGETYPE_PNG => Format::Png, IMAGETYPE_WEBP => Format::Webp][$size[2] ?? 0] ?? null;
            $this->check(
                "{$name}: {$rendered->name}.{$rendered->format->value} is a {$rendered->format->value} of 64 x 48, path in the work dir",
                $size !== false && $type === $rendered->format && $size[0] === 64 && $size[1] === 48
                    && $rendered->width === 64 && $rendered->height === 48 && str_ends_with($rendered->path, "/{$rendered->name}.{$rendered->format->value}"),
                $size === false ? 'unreadable' : "{$size[0]}x{$size[1]} type {$size[2]}",
            );
        }

        // Never enlarged; width only = proportional; aspect within 1 px accepted.
        $r = $run('quadrants.png', 1, null, [$png('big', 1000), $png('half', 32), $png('odd', 33, 24)])->outputs;
        $this->check("{$name}: an output wider than the crop is written at the crop's size (64 x 48)", self::size($r['big']->path) === [64, 48] && $r['big']->width === 64);
        $this->check("{$name}: width only follows the crop's aspect (32 x 24)", self::size($r['half']->path) === [32, 24]);
        $this->check("{$name}: 33 x 24 (0.75 px off the aspect) accepted as given", self::size($r['odd']->path) === [33, 24]);

        // Crop, then resize: the top-right quadrant at half size is all green.
        $r = $run('quadrants.png', 1, new Rect(32, 0, 32, 24), [$png('c', 32), $png('h', 16)])->outputs;
        $this->check("{$name}: crop (32,0 32x24) is the green quadrant", self::near(self::pixel($r['c']->path, 16, 12), [0, 255, 0], 3), self::show(self::pixel($r['c']->path, 16, 12)));
        $this->check("{$name}: crop then resize: still green at 16 x 12", self::size($r['h']->path) === [16, 12] && self::near(self::pixel($r['h']->path, 8, 6), [0, 255, 0], 6));

        // All eight orientations of the block pattern.
        $wrong = [];
        for ($o = 1; $o <= 8; $o++) {
            $path = $run('blocks.png', $o, null, [$png('o', 100)])->outputs['o']->path;
            [$w, $h] = self::size($path);
            [$ew, $eh] = $o >= 5 ? [16, 24] : [24, 16];
            if ([$w, $h] !== [$ew, $eh]) {
                $wrong[] = "{$o}: {$w}x{$h}";
                continue;
            }
            for ($by = 0; $by < $eh / 8; $by++) {
                for ($bx = 0; $bx < $ew / 8; $bx++) {
                    [$sx, $sy] = self::storedBlock($o, $bx, $by, 3, 2);
                    $want = self::BLOCKS[$sy][$sx];
                    $got = self::pixel($path, $bx * 8 + 4, $by * 8 + 4);
                    if (!self::near($got, self::split($want), 3)) {
                        $wrong[] = "{$o}: block {$bx},{$by} " . self::show($got);
                        break 2;
                    }
                }
            }
        }
        $this->check("{$name}: all eight orientations put every block where EXIF says", $wrong === [], implode('; ', $wrong));

        // Orientation contract: the job's value, never the file's EXIF.
        $r = $run('sideways.jpg', 6, null, [$png('turned', 100)])->outputs['turned']->path;
        $this->check("{$name}: orientation 6 from the job: 20 x 40, red on top, blue below", self::size($r) === [20, 40]
            && self::near(self::pixel($r, 10, 8), [255, 0, 0], 40) && self::near(self::pixel($r, 10, 32), [0, 0, 255], 40), self::show(self::pixel($r, 10, 8)));
        $r = $run('sideways.jpg', 1, null, [$png('stored', 100)])->outputs['stored']->path;
        $this->check("{$name}: orientation 1 from the job: EXIF 6 in the file ignored (40 x 20, red left)", self::size($r) === [40, 20]
            && self::near(self::pixel($r, 8, 10), [255, 0, 0], 40));
        $r = $run('sideways.jpg', 6, new Rect(0, 0, 20, 20), [$png('top', 100)])->outputs['top']->path;
        $this->check("{$name}: the crop is in display orientation (top square of the turned picture is red)", self::size($r) === [20, 20]
            && self::near(self::pixel($r, 10, 10), [255, 0, 0], 40));

        // Sharpening steps: more contrast at the bars with every step.
        $contrast = [];
        foreach (Sharpen::cases() as $step) {
            $path = $run('bars.png', 1, null, [$png('s', 64, null, $step)])->outputs['s']->path;
            $contrast[$step->value] = self::rowContrast($path, 24);
        }
        $this->check("{$name}: sharpening none < light < medium < strong (" . implode(' / ', $contrast) . ')',
            $contrast['none'] < $contrast['light'] && $contrast['light'] < $contrast['medium'] && $contrast['medium'] < $contrast['strong']);

        // Transparency.
        $outputs = [$png('none', 40), $png('strong', 40, null, Sharpen::Strong), new Output('jpg', 40, null, Format::Jpeg, 90, Sharpen::None)];
        if ($webp) {
            $outputs[] = new Output('webp', 40, null, Format::Webp, 90, Sharpen::None);
        }
        $r = $run('transparent.png', 1, null, $outputs)->outputs;
        $this->check("{$name}: PNG keeps the transparent half transparent", self::pixel($r['none']->path, 5, 10)[3] === 127 && self::pixel($r['none']->path, 30, 10)[3] === 0);
        if ($webp) {
            $this->check("{$name}: WebP keeps the transparent half transparent", self::pixel($r['webp']->path, 5, 10)[3] >= 120 && self::pixel($r['webp']->path, 30, 10)[3] <= 5);
        }
        $this->check("{$name}: JPEG lays the transparent half on white", self::near(self::pixel($r['jpg']->path, 5, 10), [255, 255, 255], 8), self::show(self::pixel($r['jpg']->path, 5, 10)));
        $sameAlpha = true;
        for ($y = 0; $y < 40; $y += 3) {
            for ($x = 0; $x < 40; $x += 3) {
                if (self::pixel($r['none']->path, $x, $y)[3] !== self::pixel($r['strong']->path, $x, $y)[3]) {
                    $sameAlpha = false;
                }
            }
        }
        $this->check("{$name}: sharpening leaves the opacity untouched", $sameAlpha);
        $edge = [self::pixel($r['none']->path, 20, 10), self::pixel($r['strong']->path, 20, 10)];
        $this->check("{$name}: the pixel beside a transparent one is not sharpened", $edge[0] === $edge[1], self::show($edge[0]) . ' vs ' . self::show($edge[1]));
        $inner = [self::pixel($r['none']->path, 30, 10), self::pixel($r['strong']->path, 30, 10)];
        $this->check("{$name}: … while the inner opaque pixels are", $inner[0] !== $inner[1], self::show($inner[0]));
        $this->check("{$name}: hasTransparentPixel: transparent true, opaque alpha false",
            $engine->hasTransparentPixel($this->fixture('transparent.png'), Probe::inspect($this->fixture('transparent.png')))
            && !$engine->hasTransparentPixel($this->fixture('opaque-alpha.png'), Probe::inspect($this->fixture('opaque-alpha.png'))));

        // Colours.
        $tagged = $run('srgb-tagged.png', 1, null, [$png('c', 32)]);
        $this->check("{$name}: sRGB-tagged source: colours unchanged, nothing to convert", $tagged->colourConverted
            && self::near(self::pixel($tagged->outputs['c']->path, 16, 16), self::WIDE_INPUT, 3), self::show(self::pixel($tagged->outputs['c']->path, 16, 16)));
        $wide = $run('wide-gamut.png', 1, null, [$png('c', 32)]);
        $got = self::pixel($wide->outputs['c']->path, 16, 16);
        if ($engine->convertsColours()) {
            $want = self::wideToSrgb(self::WIDE_INPUT);
            $this->check("{$name}: wide-gamut source converted to sRGB (" . self::show($want) . ')', $wide->colourConverted && self::near($got, $want, 5), self::show($got));
        } else {
            $this->check("{$name}: wide-gamut source written unconverted and reported so", !$wide->colourConverted && self::near($got, self::WIDE_INPUT, 2), self::show($got));
        }
        $r = $run('sixteen.png', 1, null, [$png('c', 24)])->outputs['c']->path;
        $this->check("{$name}: 16-bit source to 8 bit (128, 64, 192)", self::near(self::pixel($r, 12, 8), [128, 64, 192], 3), self::show(self::pixel($r, 12, 8)));
        if ($this->hasFixture('cmyk.jpg') && $engine->reads(Format::Jpeg)) {
            $c = $run('cmyk.jpg', 1, null, [$png('c', 32)]);
            $px = self::pixel($c->outputs['c']->path, 16, 16);
            if ($engine->convertsColours()) {
                $this->check("{$name}: CMYK source without a profile comes out red", $px[0] > 180 && $px[1] < 100 && $px[2] < 100, self::show($px));
            } else {
                $this->check("{$name}: CMYK source decoded (colour not asserted without conversion)", self::size($c->outputs['c']->path) === [32, 32]);
            }
        } else {
            $this->note("{$name}: CMYK check skipped (no CMYK fixture: needs Imagick to make it)");
        }

        // No metadata: a source with EXIF and an ICC profile.
        $outputs = [new Output('j', 40, null, Format::Jpeg, 85, Sharpen::None), $png('p', 40)];
        if ($webp) {
            $outputs[] = new Output('w', 40, null, Format::Webp, 85, Sharpen::None);
        }
        $r = $run('sideways.jpg', 1, null, $outputs)->outputs;
        $segments = self::jpegMarkers((string) file_get_contents($r['j']->path));
        $this->check("{$name}: JPEG output without APP1..APP15 (except Adobe) and COM", array_diff($segments, [0xE0, 0xEE, 0xDB, 0xC0, 0xC1, 0xC2, 0xC4, 0xDD]) === [], implode(',', array_map('dechex', $segments)));
        $chunks = self::pngChunks((string) file_get_contents($r['p']->path));
        $this->check("{$name}: PNG output without iCCP, text, eXIf or time chunks", array_intersect($chunks, ['iCCP', 'tEXt', 'zTXt', 'iTXt', 'eXIf', 'tIME']) === [], implode(',', $chunks));
        if ($webp) {
            $chunks = self::webpChunks((string) file_get_contents($r['w']->path));
            $this->check("{$name}: WebP output without EXIF, XMP or ICCP", array_intersect($chunks, ['EXIF', 'XMP ', 'ICCP']) === [], implode(',', $chunks));
        }

        // Determinism.
        $outputs = [new Output('j', 32, null, Format::Jpeg, 75, Sharpen::Medium), $png('p', 32, null, Sharpen::Strong)];
        if ($webp) {
            $outputs[] = new Output('w', 32, null, Format::Webp, 75, Sharpen::Light);
        }
        $a = $run('quadrants.png', 1, null, $outputs)->outputs;
        $b = $run('quadrants.png', 1, null, $outputs)->outputs;
        $same = true;
        foreach ($a as $key => $rendered) {
            if (hash_file('sha256', $rendered->path) !== hash_file('sha256', $b[$key]->path)) {
                $same = false;
            }
        }
        $this->check("{$name}: same job twice, same bytes", $same);

        // A source whose header is fine but whose body is missing.
        $dir = $this->jobDir();
        try {
            Imaging::render(new Job($this->fixture('header-only.png'), 1, null, [$png('x', 16)], $dir, $name));
            $this->check("{$name}: a PNG without image data fails", false, 'rendered');
        } catch (\Throwable $e) {
            $this->check("{$name}: a PNG without image data fails as UnsupportedSource or EncodeFailed", $e instanceof UnsupportedSource || $e instanceof EncodeFailed, get_class($e) . ': ' . $e->getMessage());
        }
        $this->check("{$name}: … and leaves no output behind", array_filter($this->filesIn($dir), static fn (string $f): bool => str_starts_with($f, 'x.')) === []);
        $leftovers = array_filter($this->filesIn($dir), static fn (string $f): bool => str_ends_with($f, '.v'));
        $this->check("{$name}: … and no temporary file", $leftovers === [], implode(',', $leftovers));

        [$php, $process] = self::memoryPeak();
        $this->timings[] = ['engine' => $name, 'case' => 'small fixtures', 'seconds' => (hrtime(true) - $started) / 1e9, 'php' => $php, 'process' => $process, 'result' => 'done'];
    }

    /**
     * The host section: one 45 MP picture as full-size JPEG and WebP, then three WebP sizes from
     * one master; time and peak memory each. GD refusing it by its memory guard is a valid answer.
     */
    public function runBig(Engine $engine, string $letter, string $source): void
    {
        $name = $engine->name();
        $this->section("{$letter}. Engine {$name}: 45 MP");
        $info = Probe::inspect($source);
        $cases = [
            'full JPEG q60' => [new Output('full', $info->width, null, Format::Jpeg, 60, Sharpen::None)],
        ];
        if ($engine->writes(Format::Webp)) {
            $cases['full WebP q75'] = [new Output('full', $info->width, null, Format::Webp, 75, Sharpen::None)];
            $cases['3300 / 1100 / 550 WebP from one master'] = [
                new Output('w3300', 3300, null, Format::Webp, 75, Sharpen::Medium),
                new Output('w1100', 1100, null, Format::Webp, 75, Sharpen::Strong),
                new Output('w550', 550, null, Format::Webp, 75, Sharpen::Strong),
            ];
        }
        foreach ($cases as $case => $outputs) {
            self::memoryMark();
            $started = hrtime(true);
            $outcome = 'ok';
            try {
                $result = Imaging::render(new Job($source, 1, null, $outputs, $this->jobDir(), $name));
                $notes = [];
                foreach ($result->outputs as $rendered) {
                    $notes = array_merge($notes, $rendered->notes);
                    $size = self::size($rendered->path);
                    $this->check("{$name} {$case}: {$rendered->name} written at {$rendered->width} x {$rendered->height}", $size === [$rendered->width, $rendered->height], implode('x', $size));
                    @unlink($rendered->path);
                }
                $outcome = $notes === [] ? 'ok' : 'ok, ' . implode(', ', array_unique($notes));
                if (in_array(Rendered::NOTE_WEBP_LIGHT, $notes, true)) {
                    $this->note("{$name} {$case}: WebP retried at effort 2 without smart subsampling");
                }
            } catch (InsufficientMemory $e) {
                $outcome = 'InsufficientMemory: ' . $e->getMessage();
                $this->check("{$name} {$case}: " . ($name === 'gd' ? 'refused by the memory guard (accepted for GD)' : 'ran out of memory'), $name === 'gd', $e->getMessage());
            } catch (\Throwable $e) {
                $outcome = get_class($e) . ': ' . $e->getMessage();
                $this->check("{$name} {$case}", false, $outcome);
            }
            [$php, $process] = self::memoryPeak();
            $this->timings[] = ['engine' => $name, 'case' => $case, 'seconds' => (hrtime(true) - $started) / 1e9, 'php' => $php, 'process' => $process, 'result' => $outcome];
        }
    }

    /** A synthetic 5504 x 8256 JPEG (45 MP) with gradients and fine lines, made with GD. */
    public function makeBigSource(): string
    {
        $path = $this->work . '/big-45mp.jpg';
        $limit = (string) ini_get('memory_limit');
        @ini_set('memory_limit', '1536M');
        $im = imagecreatetruecolor(5504, 8256);
        for ($y = 0; $y < 8256; $y += 32) {
            for ($x = 0; $x < 5504; $x += 32) {
                imagefilledrectangle($im, $x, $y, $x + 31, $y + 31, (intdiv($x * 255, 5504) << 16) | (intdiv($y * 255, 8256) << 8) | ((($x + $y) >> 5) & 0xFF));
            }
        }
        for ($i = 0; $i < 8256; $i += 7) {
            imageline($im, 0, $i, 5503, 8255 - $i, 0xFFFFFF);
        }
        imagejpeg($im, $path, 90);
        unset($im);
        @ini_set('memory_limit', $limit);

        return $path;
    }

    public function printTimings(): void
    {
        if ($this->timings === []) {
            return;
        }
        echo "\nTimes and peak memory (php = PHP's own figure; process = VmHWM where Linux tells it)\n";
        printf("  %-8s %-40s %9s %10s %10s  %s\n", 'engine', 'case', 'seconds', 'php MB', 'proc MB', 'result');
        foreach ($this->timings as $t) {
            printf(
                "  %-8s %-40s %9.2f %10.1f %10s  %s\n",
                $t['engine'], $t['case'], $t['seconds'], $t['php'] / 1e6,
                $t['process'] === null ? '-' : number_format($t['process'] / 1e6, 1, '.', ''),
                $t['result'],
            );
        }
    }

    // ----------------------------------------------------------------- helpers

    /** A fresh, empty work directory per job. */
    public function jobDir(): string
    {
        $dir = $this->work . '/job-' . (++$this->jobs);
        @mkdir($dir, 0777, true);

        return $dir;
    }

    /** @return list<string> */
    private function filesIn(string $dir): array
    {
        return array_values(array_diff(scandir($dir) ?: [], ['.', '..']));
    }

    private const BLOCKS = [
        [0xFF0000, 0x00FF00, 0x0000FF],
        [0x00FFFF, 0xFF00FF, 0xFFFF00],
    ];

    /** The colour every check of the colour conversion uses (moderately saturated, in gamut). */
    private const WIDE_INPUT = [120, 160, 80];

    /** Adobe RGB (1998) colorants, D50-adapted — the «wide-gamut» test profile's primaries. */
    private const WIDE_PRIMARIES = [
        'rXYZ' => [0.6097, 0.3111, 0.0195],
        'gXYZ' => [0.2053, 0.6257, 0.0609],
        'bXYZ' => [0.1492, 0.0632, 0.7446],
    ];

    /** Which stored block shows at display block ($x, $y) under an EXIF orientation. */
    private static function storedBlock(int $o, int $x, int $y, int $w, int $h): array
    {
        return match ($o) {
            1 => [$x, $y],
            2 => [$w - 1 - $x, $y],
            3 => [$w - 1 - $x, $h - 1 - $y],
            4 => [$x, $h - 1 - $y],
            5 => [$y, $x],
            6 => [$y, $h - 1 - $x],
            7 => [$w - 1 - $y, $h - 1 - $x],
            8 => [$w - 1 - $y, $x],
        };
    }

    private static function rgb(array $c): int
    {
        return ($c[0] << 16) | ($c[1] << 8) | $c[2];
    }

    private static function split(int $rgb): array
    {
        return [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];
    }

    /** @param callable(\GdImage): mixed $paint */
    private static function gdBytes(string $type, int $w, int $h, callable $paint, bool $alpha = false): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, 0xFFFFFF);
        $paint($im);
        if ($alpha) {
            imagesavealpha($im, true);
        }
        ob_start();
        match ($type) {
            'png'  => imagepng($im),
            'jpeg' => imagejpeg($im, null, 95),
            'webp' => imagewebp($im, null, 90),
            'gif'  => imagegif($im),
        };

        return (string) ob_get_clean();
    }

    /** @return array{0: int, 1: int, 2: int, 3: int} r, g, b, GD alpha (0 opaque .. 127 transparent) */
    private static function pixel(string $path, int $x, int $y): array
    {
        static $cache = [];
        $key = $path . '@' . filemtime($path) . '@' . filesize($path);
        if (!isset($cache[$key])) {
            $im = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
                'png'  => imagecreatefrompng($path),
                'jpg'  => imagecreatefromjpeg($path),
                'webp' => imagecreatefromwebp($path),
            };
            imagepalettetotruecolor($im);
            $cache = [$key => $im];
        }
        $c = imagecolorat($cache[$key], $x, $y);

        return [($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF, ($c >> 24) & 0x7F];
    }

    private static function near(array $got, array $want, int $tolerance): bool
    {
        for ($i = 0; $i < 3; $i++) {
            if (abs($got[$i] - $want[$i]) > $tolerance) {
                return false;
            }
        }

        return true;
    }

    private static function show(array $c): string
    {
        return '(' . implode(', ', array_slice($c, 0, 3)) . (isset($c[3]) ? ' a' . $c[3] : '') . ')';
    }

    /** @return array{0: int, 1: int} */
    private static function size(string $path): array
    {
        $size = @getimagesize($path);

        return $size === false ? [0, 0] : [$size[0], $size[1]];
    }

    /** Sum of |difference| of neighbouring red values along a row, borders left out. */
    private static function rowContrast(string $path, int $y): int
    {
        [$w] = self::size($path);
        $sum = 0;
        for ($x = 2; $x < $w - 3; $x++) {
            $sum += abs(self::pixel($path, $x + 1, $y)[0] - self::pixel($path, $x, $y)[0]);
        }

        return $sum;
    }

    // --------------------------------------------------------- colour maths

    private static function srgbIcc(): string
    {
        return (string) file_get_contents(Imaging::srgbProfile());
    }

    /** The bundled sRGB profile with Adobe RGB primaries and its own name: a wide-gamut RGB with the sRGB tone curve. */
    private static function wideIcc(): string
    {
        $icc = self::srgbIcc();
        foreach (self::WIDE_PRIMARIES as $tag => $xyz) {
            $offset = self::iccTagOffset($icc, $tag);
            $packed = '';
            foreach ($xyz as $v) {
                $packed .= pack('N', ((int) round($v * 65536)) & 0xFFFFFFFF);
            }
            $icc = substr_replace($icc, $packed, $offset + 8, 12);
        }
        // The description is UTF-16BE; both names are ASCII of the same length.
        $utf16 = static fn (string $ascii): string => implode('', array_map(static fn (string $c): string => "\0" . $c, str_split($ascii)));

        return str_replace($utf16('sRGB built-in'), $utf16('Wide test RGB'), $icc);
    }

    private static function iccTagOffset(string $icc, string $tag): int
    {
        $count = unpack('N', $icc, 128)[1];
        for ($i = 0, $at = 132; $i < $count; $i++, $at += 12) {
            if (substr($icc, $at, 4) === $tag) {
                return unpack('N', $icc, $at + 4)[1];
            }
        }
        throw new \RuntimeException("tag {$tag} missing in the bundled profile");
    }

    /** @return array<int, array<int, float>> 3 x 3, columns = colorants */
    private static function matrix(array $primaries): array
    {
        $m = [];
        foreach (array_values($primaries) as $col => $xyz) {
            foreach ($xyz as $row => $v) {
                $m[$row][$col] = $v;
            }
        }

        return $m;
    }

    /** What a relative-colorimetric conversion from the wide test profile to sRGB gives, by hand. */
    private static function wideToSrgb(array $rgb): array
    {
        $icc = self::srgbIcc();
        $srgb = [];
        foreach (['rXYZ', 'gXYZ', 'bXYZ'] as $tag) {
            $at = self::iccTagOffset($icc, $tag);
            $srgb[$tag] = array_map(
                static fn (int $raw): float => ($raw >= 0x80000000 ? $raw - 0x100000000 : $raw) / 65536,
                array_values(unpack('N3', $icc, $at + 8)),
            );
        }
        $quantised = array_map(
            static fn (array $xyz): array => array_map(static fn (float $v): float => round($v * 65536) / 65536, $xyz),
            self::WIDE_PRIMARIES,
        );
        $from = self::matrix($quantised);
        $to = self::inverse(self::matrix($srgb));
        $decode = static fn (float $v): float => $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        $encode = static fn (float $l): float => $l <= 0.0031308 ? 12.92 * $l : 1.055 * ($l ** (1 / 2.4)) - 0.055;
        $linear = array_map(static fn (int $c): float => $decode($c / 255), $rgb);
        $xyz = self::apply($from, $linear);
        $out = self::apply($to, $xyz);

        return array_map(static fn (float $l): int => (int) round(255 * $encode(max(0.0, min(1.0, $l)))), $out);
    }

    private static function apply(array $m, array $v): array
    {
        $out = [];
        for ($r = 0; $r < 3; $r++) {
            $out[$r] = $m[$r][0] * $v[0] + $m[$r][1] * $v[1] + $m[$r][2] * $v[2];
        }

        return $out;
    }

    private static function inverse(array $m): array
    {
        [$a, $b, $c] = $m[0];
        [$d, $e, $f] = $m[1];
        [$g, $h, $i] = $m[2];
        $det = $a * ($e * $i - $f * $h) - $b * ($d * $i - $f * $g) + $c * ($d * $h - $e * $g);

        return [
            [($e * $i - $f * $h) / $det, ($c * $h - $b * $i) / $det, ($b * $f - $c * $e) / $det],
            [($f * $g - $d * $i) / $det, ($a * $i - $c * $g) / $det, ($c * $d - $a * $f) / $det],
            [($d * $h - $e * $g) / $det, ($b * $g - $a * $h) / $det, ($a * $e - $b * $d) / $det],
        ];
    }

    // ------------------------------------------------------- byte builders

    /** APP1 with a TIFF structure holding one IFD entry: Orientation. */
    private static function exifOrientation(int $o): string
    {
        $tiff = 'II' . pack('v', 42) . pack('V', 8) . pack('v', 1)
            . pack('vvV', 0x0112, 3, 1) . pack('vv', $o, 0) . pack('V', 0);
        $body = "Exif\0\0" . $tiff;

        return "\xFF\xE1" . pack('n', strlen($body) + 2) . $body;
    }

    /** The profile as APP2 ICC_PROFILE segments, split into $parts pieces. */
    private static function iccSegments(string $icc, int $parts): string
    {
        $size = (int) ceil(strlen($icc) / $parts);
        $out = '';
        for ($i = 0; $i < $parts; $i++) {
            $body = "ICC_PROFILE\0" . chr($i + 1) . chr($parts) . substr($icc, $i * $size, $size);
            $out .= "\xFF\xE2" . pack('n', strlen($body) + 2) . $body;
        }

        return $out;
    }

    /** Inserts segments after SOI and a JFIF APP0, if there is one. */
    private static function jpegInsert(string $jpeg, string $segments): string
    {
        $at = 2;
        if (substr($jpeg, 2, 2) === "\xFF\xE0") {
            $at += 2 + unpack('n', $jpeg, 4)[1];
        }

        return substr($jpeg, 0, $at) . $segments . substr($jpeg, $at);
    }

    private static function pngChunk(string $type, string $data): string
    {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    }

    /** Inserts a chunk right after IHDR. */
    private static function pngInsertChunk(string $png, string $type, string $data): string
    {
        $at = 8 + 12 + unpack('N', $png, 8)[1];

        return substr($png, 0, $at) . self::pngChunk($type, $data) . substr($png, $at);
    }

    private static function pngInsertIccp(string $png, string $icc): string
    {
        return self::pngInsertChunk($png, 'iCCP', "ICC\0\0" . gzcompress($icc));
    }

    private static function pngHeaderOnly(int $w, int $h): string
    {
        return "\x89PNG\r\n\x1A\n" . self::pngChunk('IHDR', pack('NNCCCCC', $w, $h, 8, 2, 0, 0, 0)) . self::pngChunk('IEND', '');
    }

    /** RGBA, 16 bit per channel, one flat colour. */
    private static function png16(int $w, int $h, array $rgba): string
    {
        $row = "\0" . str_repeat(pack('nnnn', ...$rgba), $w);

        return "\x89PNG\r\n\x1A\n"
            . self::pngChunk('IHDR', pack('NNCCCCC', $w, $h, 16, 6, 0, 0, 0))
            . self::pngChunk('IDAT', gzcompress(str_repeat($row, $h)))
            . self::pngChunk('IEND', '');
    }

    /** RIFF / WEBP with a VP8X chunk flagged «animation» and an empty ANIM chunk — enough for the header. */
    private static function animatedWebpHeader(int $w, int $h): string
    {
        $vp8x = 'VP8X' . pack('V', 10) . chr(0x02) . "\0\0\0"
            . substr(pack('V', $w - 1), 0, 3) . substr(pack('V', $h - 1), 0, 3);
        $anim = 'ANIM' . pack('V', 6) . pack('V', 0) . pack('v', 0);
        $body = 'WEBP' . $vp8x . $anim;

        return 'RIFF' . pack('V', strlen($body)) . $body;
    }

    /** @return list<int> marker codes before the first scan */
    private static function jpegMarkers(string $data): array
    {
        $codes = [];
        $at = 2;
        while ($at + 4 <= strlen($data) && $data[$at] === "\xFF") {
            $code = ord($data[$at + 1]);
            if ($code === 0xDA) {
                break;
            }
            $codes[] = $code;
            $at += 2 + unpack('n', $data, $at + 2)[1];
        }

        return $codes;
    }

    /** @return list<string> */
    private static function pngChunks(string $data): array
    {
        $names = [];
        for ($at = 8; $at + 8 <= strlen($data); $at += 12 + unpack('N', $data, $at)[1]) {
            $names[] = substr($data, $at + 4, 4);
        }

        return $names;
    }

    /** @return list<string> */
    private static function webpChunks(string $data): array
    {
        $names = [];
        for ($at = 12; $at + 8 <= strlen($data); ) {
            $names[] = substr($data, $at, 4);
            $length = unpack('V', $data, $at + 4)[1];
            $at += 8 + $length + ($length & 1);
        }

        return $names;
    }

    // ------------------------------------------------------------- memory

    private static function memoryMark(): void
    {
        memory_reset_peak_usage();
        if (PHP_OS_FAMILY === 'Linux') {
            @file_put_contents('/proc/self/clear_refs', '5');
        }
    }

    /** @return array{0: int, 1: ?int} PHP's peak, the process's (VmHWM) where Linux tells it */
    private static function memoryPeak(): array
    {
        $status = PHP_OS_FAMILY === 'Linux' ? (string) @file_get_contents('/proc/self/status') : '';
        $process = preg_match('/^VmHWM:\s+(\d+) kB/m', $status, $m) === 1 ? (int) $m[1] * 1024 : null;

        return [memory_get_peak_usage(true), $process];
    }
}

/** Removes a directory tree this script made. */
function imagingRemoveTree(string $path): void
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
            imagingRemoveTree($path . '/' . $entry);
        }
    }
    @rmdir($path);
}

// --------------------------------------------------------------- standalone

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__)) {
    $options = getopt('', ['engine:', 'big', 'big-source:', 'work:']);
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagepng') || !function_exists('imagejpeg')) {
        fwrite(STDERR, "engines.php: GD with PNG and JPEG is needed to make the fixtures.\n");
        exit(2);
    }
    $base = rtrim(str_replace('\\', '/', (string) ($options['work'] ?? sys_get_temp_dir())), '/');
    $work = $base . '/z77-imaging-engines-' . getmypid();
    imagingRemoveTree($work);
    mkdir($work, 0777, true);
    register_shutdown_function(static fn () => imagingRemoveTree($work));

    echo 'z77/imaging engines — PHP ' . PHP_VERSION . ', memory_limit ' . ini_get('memory_limit')
        . ', pipeline ' . Imaging::PIPELINE . "\n";
    $checks = new ImagingEngineChecks($work);
    $checks->makeFixtures();
    $checks->runGeneral();

    $letters = ['vips' => 'V', 'imagick' => 'I', 'gd' => 'G'];
    $only = isset($options['engine']) ? (string) $options['engine'] : null;
    $engines = [];
    foreach (Engines::all() as $engine) {
        if ($only !== null && $engine->name() !== $only) {
            continue;
        }
        if (!$engine->available()) {
            echo "\n{$letters[$engine->name()]}. Engine {$engine->name()} — SKIPPED (extension not loaded)\n";
            continue;
        }
        $engines[] = $engine;
        $checks->runEngine($engine, $letters[$engine->name()]);
    }

    if (isset($options['big']) || isset($options['big-source'])) {
        $source = isset($options['big-source']) ? (string) $options['big-source'] : $checks->makeBigSource();
        foreach ($engines as $engine) {
            $checks->runBig($engine, $letters[$engine->name()] . 'B', $source);
        }
    }

    $checks->printTimings();
    echo "\n{$checks->pass} passed, {$checks->fail} failed\n";
    exit($checks->fail === 0 ? 0 : 1);
}
