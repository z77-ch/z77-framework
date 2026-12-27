<?php

declare(strict_types=1);

namespace Z77\Imaging\Engine;

use Z77\Imaging\EncodeFailed;
use Z77\Imaging\Format;
use Z77\Imaging\Imaging;
use Z77\Imaging\InsufficientMemory;
use Z77\Imaging\Internal\JpegClean;
use Z77\Imaging\Internal\Memory;
use Z77\Imaging\Internal\PlannedOutput;
use Z77\Imaging\Internal\RenderPlan;
use Z77\Imaging\Rendered;
use Z77\Imaging\Result;
use Z77\Imaging\SourceInfo;
use Z77\Imaging\UnsupportedSource;

/**
 * The preferred engine: libvips through the PHP extension `vips` (its function API:
 * `vips_image_new_from_file()`, `vips_call()`, `vips_image_write_to_file()`). No command line —
 * `exec` / `proc_open` are disabled on the hosts. Ported from the image lab's `prepare_vips()`.
 *
 * WRITTEN WITHOUT libvips AT HAND (the dev machine has GD only): verified by the host run of
 * `tests/engines.php`, not by the dev machine's harness.
 *
 * Host facts this follows: libvips 8.16 without mozjpeg (so no trellis / quant-table options are
 * sent — they would be ignored); WebP at about 44 MP fails with «unable to encode» at the usual
 * settings, so a WebP is retried ONCE at effort 2 without smart subsampling (noted on the output).
 */
final class VipsEngine implements Engine
{
    private const WEBP_EFFORT = 5;          // 0..6; 6 takes much longer for hardly any gain
    private const WEBP_EFFORT_LIGHT = 2;
    private const PNG_LEVEL = 6;            // 0..9
    private const PNG_ALL_FILTERS = 0xF8;   // VIPS_FOREIGN_PNG_FILTER_ALL: without it photos get much heavier
    private const KEEP_NONE = 0;            // VIPS_FOREIGN_KEEP_NONE (libvips >= 8.15)

    /** @var list<string> temporary files of the running job */
    private array $temporary = [];

    /** The running job's work directory: the intermediate vips files go there. */
    private string $workDir = '';

    public function name(): string
    {
        return 'vips';
    }

    public function available(): bool
    {
        return function_exists('vips_call')
            && function_exists('vips_image_new_from_file')
            && function_exists('vips_image_write_to_file');
    }

    public function version(): string
    {
        if (!$this->available() || !function_exists('vips_version')) {
            return '';
        }

        return preg_match('/\d+\.\d+(\.\d+)?/', (string) vips_version(), $m) === 1 ? $m[0] : '';
    }

    /** libvips converts profiles only when built with lcms; `icc_transform` exists exactly then. */
    public function convertsColours(): bool
    {
        return $this->available() && $this->typeKnown(['VipsIccTransform']);
    }

    public function reads(Format $format): bool
    {
        // Every libvips build reads JPEG, PNG and WebP; the loader class names differ between builds
        // (libpng / libspng), so the type registry is not asked here.
        return $this->available();
    }

    public function writes(Format $format): bool
    {
        return $this->available() && $this->typeKnown(match ($format) {
            Format::Jpeg => ['VipsForeignSaveJpegFile'],
            Format::Webp => ['VipsForeignSaveWebpFile'],
            Format::Png  => ['VipsForeignSavePngFile', 'VipsForeignSaveSpngFile'],
        });
    }

    public function render(RenderPlan $plan): Result
    {
        $this->settle();
        $this->temporary = [];
        $this->workDir = rtrim(str_replace('\\', '/', $plan->job->workDir), '/');
        try {
            $master = $this->master($plan);
            $rendered = [];
            foreach ($plan->outputs as $planned) {
                $rendered[$planned->output->name] = $this->renderOne($master, $plan, $planned);
            }
            unset($master);

            return new Result($this->name(), $this->version(), true, $rendered);
        } finally {
            foreach ($this->temporary as $file) {
                @unlink($file);
            }
            $this->temporary = [];
        }
    }

    public function hasTransparentPixel(string $path, SourceInfo $info): bool
    {
        $this->settle();
        $image = $this->load($path);
        $bands = $this->bands($image);
        if (!in_array($bands, [2, 4], true)) {
            return false;
        }
        $alpha = $this->op($image, 'extract_band', [$bands - 1]);
        if ($this->isSixteenBit($alpha)) {
            $alpha = $this->op($alpha, 'cast', ['uchar'], ['shift' => true]);
        }
        $least = $this->check(vips_call('min', $alpha), 'min')['out'] ?? 255;

        return (float) $least < 254;
    }

    /** One computation at a time per process; no operation cache across jobs. */
    private function settle(): void
    {
        if (function_exists('vips_concurrency_set')) {
            vips_concurrency_set(2);
        }
        if (function_exists('vips_cache_set_max')) {
            vips_cache_set_max(0);
        }
    }

    /**
     * load → orient → crop → 16 to 8 bit → sRGB, written once to a vips file in the work directory:
     * libvips computes on demand, so without it every output would decode the source again.
     */
    private function master(RenderPlan $plan): mixed
    {
        $image = $this->load($plan->job->source);

        $turn = $plan->turn();
        if ($turn !== 0) {
            $image = $this->op($image, 'rot', ['d' . $turn]);
        }
        if ($plan->mirror()) {
            $image = $this->op($image, 'flip', ['horizontal']);
        }
        if (!$plan->whole()) {
            $c = $plan->crop;
            $image = $this->op($image, 'extract_area', [$c->x, $c->y, $c->w, $c->h]);
        }

        // Not every libvips version scales a 16-bit alpha channel along with the colours, and the
        // outputs have 8 bits anyway: everything gets them before the conversion.
        if ($this->isSixteenBit($image)) {
            $image = $this->op($image, 'cast', ['uchar'], ['shift' => true]);
            $image = $this->op($image, 'copy', [], ['interpretation' => $this->bands($image) >= 3 ? 'srgb' : 'b-w']);
        }

        if (function_exists('vips_image_get_typeof') && vips_image_get_typeof($image, 'icc-profile-data') !== 0) {
            $image = $this->op($image, 'icc_transform', [Imaging::srgbProfile()], ['embedded' => true, 'intent' => 'relative']);
        } else {
            // Untagged RGB is taken as sRGB; CMYK without a profile uses libvips' built-in one.
            $image = $this->op($image, 'colourspace', ['srgb']);
        }

        return $this->materialise($image);
    }

    private function renderOne(mixed $master, RenderPlan $plan, PlannedOutput $planned): Rendered
    {
        $output = $planned->output;
        $crop = $plan->crop;
        $image = $master;
        $alpha = in_array($this->bands($image), [2, 4], true);
        $keepAlpha = $alpha && $output->format->keepsAlpha();

        if ($alpha && !$keepAlpha) {
            $image = $this->op($image, 'flatten', [], ['background' => [255, 255, 255]]);
        }
        if ($planned->width !== $crop->w || $planned->height !== $crop->h) {
            // resize does not weigh the colours by their opacity: premultiply around it.
            if ($keepAlpha) {
                $image = $this->op($image, 'premultiply', [], ['max_alpha' => 255]);
            }
            $image = $this->op($image, 'resize', [$planned->width / $crop->w], [
                'vscale' => $planned->height / $crop->h,
                'kernel' => 'lanczos3',
            ]);
            if ($keepAlpha) {
                $image = $this->op($image, 'unpremultiply', [], ['max_alpha' => 255]);
                $image = $this->op($this->op($image, 'round', ['rint']), 'cast', ['uchar']);
            }
        }

        $unsharp = $output->sharpen->unsharp();
        if ($unsharp !== null) {
            $soft = $this->materialise($image);
            $image = $keepAlpha ? $this->sharpenBesideOpaque($soft, $unsharp) : $this->unsharpMask($soft, $unsharp, false);
        }

        $notes = $this->save($image, $planned);
        unset($image);
        if ($output->format === Format::Jpeg) {
            JpegClean::file($planned->path);
        }

        return new Rendered($output->name, $planned->path, $planned->width, $planned->height, $output->format, $notes);
    }

    /**
     * Unsharp mask on every colour channel (libvips' own `sharpen` changes the lightness only and
     * leaves coloured details dull):
     *
     *     out = (1 + amount) · in − amount · blur(in, sigma)
     *
     * `gaussblur` with `min_ampl 0.0001` and `precision float`: its defaults (0.2, integer) cut the
     * mask down to one pixel at sigma 0.5, which is no blur at all. With `$alpha` the last band is
     * the opacity and passes unchanged (factor 1 minus 0 · blur).
     *
     * @param array{sigma: float, amount: float} $unsharp
     */
    private function unsharpMask(mixed $soft, array $unsharp, bool $alpha): mixed
    {
        $bands = $this->bands($soft);
        $factors = static function (float $colour, float $opacity) use ($bands, $alpha): array {
            $list = array_fill(0, $bands, $colour);
            if ($alpha) {
                $list[$bands - 1] = $opacity;
            }

            return $list;
        };
        $zero = array_fill(0, $bands, 0.0);
        $blur = $this->op($soft, 'gaussblur', [$unsharp['sigma']], ['min_ampl' => 0.0001, 'precision' => 'float']);
        $sharp = $this->op(
            $this->op($soft, 'linear', [$factors(1 + $unsharp['amount'], 1.0), $zero]),
            'subtract',
            [$this->op($blur, 'linear', [$factors($unsharp['amount'], 0.0), $zero])],
        );

        // cast clips at 0 and 255 but drops the fraction instead of rounding.
        return $this->op($this->op($sharp, 'round', ['rint']), 'cast', ['uchar']);
    }

    /**
     * Sharpens only where everything within two pixels is opaque (the least alpha of the 5 × 5
     * neighbourhood is at least 254); elsewhere the unsharpened pixel stays — what lies under a
     * transparent pixel is arbitrary and would show as a rim. The opacity stays as it is.
     *
     * @param array{sigma: float, amount: float} $unsharp
     */
    private function sharpenBesideOpaque(mixed $soft, array $unsharp): mixed
    {
        $alpha = $this->op($soft, 'extract_band', [$this->bands($soft) - 1]);
        $least = $this->op($alpha, 'rank', [5, 5, 0]);
        $opaque = $this->op($least, 'relational_const', ['moreeq', [254]]);

        return $this->op($opaque, 'ifthenelse', [$this->unsharpMask($soft, $unsharp, true), $soft]);
    }

    /**
     * Writes one output without metadata. A WebP that fails is retried once at effort 2 without
     * smart subsampling (sharp colour edges need several copies of the picture).
     *
     * @return list<string> notes
     */
    private function save(mixed $image, PlannedOutput $planned): array
    {
        $output = $planned->output;
        $keep = version_compare($this->version(), '8.15', '>=') ? ['keep' => self::KEEP_NONE] : ['strip' => true];
        $options = $keep + match ($output->format) {
            Format::Jpeg => ['Q' => $output->quality, 'optimize_coding' => true, 'interlace' => true, 'subsample_mode' => 'off'],
            Format::Webp => ['Q' => $output->quality, 'smart_subsample' => true, 'effort' => self::WEBP_EFFORT],
            Format::Png  => ['compression' => self::PNG_LEVEL, 'interlace' => false, 'palette' => false, 'bitdepth' => 8, 'filter' => self::PNG_ALL_FILTERS],
        };

        try {
            $this->write($image, $planned->path, $options);

            return [];
        } catch (EncodeFailed|InsufficientMemory $first) {
            if ($output->format === Format::Png && $first instanceof EncodeFailed) {
                // A build that refuses the filter flags writes with libvips' default filter.
                unset($options['filter']);
                $this->write($image, $planned->path, $options);

                return [];
            }
            if ($output->format !== Format::Webp) {
                throw $first;
            }
            $options = ['smart_subsample' => false, 'effort' => self::WEBP_EFFORT_LIGHT] + $options;
            $this->write($image, $planned->path, $options);

            return [Rendered::NOTE_WEBP_LIGHT];
        }
    }

    /** @throws EncodeFailed|InsufficientMemory */
    private function write(mixed $image, string $path, array $options): void
    {
        @unlink($path);
        $result = $options === []
            ? vips_image_write_to_file($image, $path)
            : vips_image_write_to_file($image, $path, $options);
        if ($result === -1 || $result === false) {
            $message = $this->errorText();
            if (Memory::isMemoryError($message)) {
                throw new InsufficientMemory('vips: ' . $message);
            }
            throw new EncodeFailed('vips: ' . $message);
        }
    }

    /** @throws UnsupportedSource */
    private function load(string $path): mixed
    {
        $result = vips_image_new_from_file($path);
        if (!is_array($result) || !isset($result['out'])) {
            throw new UnsupportedSource('vips cannot decode the source: ' . $this->errorText());
        }

        return $result['out'];
    }

    /** Writes an intermediate image to a vips file in the work directory and opens it again. */
    private function materialise(mixed $image): mixed
    {
        $path = $this->temporaryPath();
        $this->write($image, $path, []);

        return $this->load($path);
    }

    private function temporaryPath(): string
    {
        $path = $this->workDir . '/vips-' . bin2hex(random_bytes(8)) . '.v';
        $this->temporary[] = $path;

        return $path;
    }

    /** One operation with one image in and one image out. */
    private function op(mixed $image, string $name, array $args = [], array $options = []): mixed
    {
        if ($options !== []) {
            $args[] = $options;
        }
        $result = $this->check(vips_call($name, $image, ...$args), $name);
        if (!array_key_exists('out', $result)) {
            throw new EncodeFailed("vips: {$name} returned no image");
        }

        return $result['out'];
    }

    /** @return array<string, mixed> */
    private function check(mixed $result, string $name): array
    {
        if (is_array($result)) {
            return $result;
        }
        $message = $this->errorText();
        if (Memory::isMemoryError($message)) {
            throw new InsufficientMemory("vips {$name}: {$message}");
        }

        throw new EncodeFailed("vips {$name}: {$message}");
    }

    private function bands(mixed $image): int
    {
        return (int) ($this->check(vips_image_get($image, 'bands'), 'bands')['out'] ?? 0);
    }

    /** Band format `ushort` (2) — the extension may hand an enum out as its nick or its number. */
    private function isSixteenBit(mixed $image): bool
    {
        $format = $this->check(vips_image_get($image, 'format'), 'format')['out'] ?? null;

        return $format === 'ushort' || $format === 2;
    }

    /** @param list<string> $names GType names; true when the extension cannot tell */
    private function typeKnown(array $names): bool
    {
        if (!function_exists('vips_type_from_name')) {
            return true;
        }
        foreach ($names as $name) {
            if (vips_type_from_name($name) !== 0) {
                return true;
            }
        }

        return false;
    }

    private function errorText(): string
    {
        $text = function_exists('vips_error_buffer') ? trim((string) vips_error_buffer()) : '';

        return $text !== '' ? $text : 'libvips reported an error without a message';
    }
}
