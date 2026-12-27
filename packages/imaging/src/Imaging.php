<?php

declare(strict_types=1);

namespace Z77\Imaging;

use Z77\Imaging\Internal\Memory;
use Z77\Imaging\Internal\RenderPlan;

/**
 * Entry point: computes a {@see Job}.
 *
 * Pipeline, the same order in every engine: load → orient (the caller's value) → crop → 16 to 8
 * bit → to sRGB (embedded profile → bundled `res/srgb.icc`, relative intent; untagged RGB is
 * taken as sRGB) → per output: resize (Lanczos 3, colours weighted by opacity) → sharpen (opacity
 * untouched, pixels beside transparent ones skipped) → encode without metadata → write into the
 * work directory. The decoded, oriented, cropped sRGB master is made once per job.
 *
 * Contracts:
 * - **No metadata** is asked of any engine and the outputs are untagged sRGB; the caller's own
 *   strip pass gives the guarantee (module-dms: ImageMetadataStripper).
 * - **Orientation**: the package never reads or applies the source's EXIF orientation by itself;
 *   it applies exactly the job's value. The crop is in display orientation.
 * - **Determinism**: same engine, same engine version, same job → same bytes. Across engines and
 *   engine versions the bytes differ.
 * - **Failure**: no half set — when an output fails, the outputs already written are removed.
 */
final class Imaging
{
    /**
     * Raised when a change of the package's own (step table, encoder settings, pipeline order)
     * changes the bytes of an output. A caller records it with what it stored and recomputes when
     * it differs (precedent: module-dms DocumentService::PUBLIC_CLEAN_VERSION).
     */
    public const PIPELINE = 1;

    /** Sources above this many pixels are refused from the header (the image lab's limit). */
    public const MAX_PIXELS = 150_000_000;

    /** Sources with a side above this are refused from the header. */
    public const MAX_SIDE = 65_535;

    /** WebP cannot store more pixels per side. */
    public const WEBP_MAX_SIDE = 16_383;

    /**
     * @throws UnsupportedSource|FormatNotSupported|InsufficientMemory|EncodeFailed|InvalidJob
     */
    public static function render(Job $job): Result
    {
        $source = Probe::inspect($job->source);
        if ($source->animated) {
            throw new UnsupportedSource('animated sources are not computed');
        }
        if (!$source->withinLimits()) {
            throw new UnsupportedSource(sprintf(
                'source of %dx%d is above the limit of %d pixels / %d px per side',
                $source->width, $source->height, self::MAX_PIXELS, self::MAX_SIDE,
            ));
        }
        $plan = RenderPlan::build($job, $source);

        if (!is_dir($job->workDir) || !is_writable($job->workDir)) {
            throw new InvalidJob('work directory does not exist or is not writable: ' . $job->workDir);
        }

        $formats = array_map(static fn ($o): Format => $o->format, $job->outputs);
        $engine = $job->engine === null ? Engines::best(...$formats) : Engines::named($job->engine);
        if (!$engine->available()) {
            throw new InvalidJob("engine {$engine->name()} is not available on this machine");
        }
        foreach ($formats as $format) {
            if (!$engine->writes($format)) {
                throw new FormatNotSupported("engine {$engine->name()} cannot write {$format->value} on this machine");
            }
        }
        if (!$engine->reads($source->format)) {
            throw new UnsupportedSource("engine {$engine->name()} cannot read {$source->format->value} on this machine");
        }

        // An output's file name in the work directory belongs to the job: a stale file of that
        // name must not pass for a result.
        self::remove($plan);
        try {
            $result = $engine->render($plan);
        } catch (ImagingException $e) {
            self::remove($plan);
            throw $e;
        } catch (\Throwable $e) {
            self::remove($plan);
            $message = $engine->name() . ': ' . $e->getMessage();
            throw Memory::isMemoryError($e->getMessage())
                ? new InsufficientMemory($message, 0, $e)
                : new EncodeFailed($message, 0, $e);
        }

        foreach ($plan->outputs as $planned) {
            clearstatcache(true, $planned->path);
            if (!is_file($planned->path) || filesize($planned->path) === 0) {
                self::remove($plan);
                throw new EncodeFailed("{$engine->name()}: output {$planned->output->name} was not written");
            }
        }

        return $result;
    }

    /**
     * Path of the bundled sRGB profile the engines convert to (LittleCMS built-in sRGB, generated
     * with LittleCMS, «No copyright, use freely» — not downloaded).
     *
     * @internal
     */
    public static function srgbProfile(): string
    {
        return dirname(__DIR__) . '/res/srgb.icc';
    }

    private static function remove(RenderPlan $plan): void
    {
        foreach ($plan->outputs as $planned) {
            if (is_file($planned->path)) {
                @unlink($planned->path);
            }
        }
    }
}
