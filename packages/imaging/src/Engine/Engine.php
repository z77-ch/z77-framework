<?php

declare(strict_types=1);

namespace Z77\Imaging\Engine;

use Z77\Imaging\Format;
use Z77\Imaging\Internal\RenderPlan;
use Z77\Imaging\Result;
use Z77\Imaging\SourceInfo;

/**
 * One image library behind the same pipeline. Detection reads PHP only (functions, classes,
 * library build options) — never a shell: `exec` / `proc_open` are disabled on the hosts.
 */
interface Engine
{
    /** `vips`, `imagick` or `gd` — the name a caller records and compares. */
    public function name(): string;

    /** Whether the extension is loaded and usable in this process. */
    public function available(): bool;

    /** The library version, e.g. `8.16.1`; '' when the engine is not available. */
    public function version(): string;

    /** Whether the engine converts colour profiles to sRGB (vips and Imagick with lcms; GD never). */
    public function convertsColours(): bool;

    /** Whether the engine reads this source format. */
    public function reads(Format $format): bool;

    /** Whether the engine writes this output format. */
    public function writes(Format $format): bool;

    /**
     * Computes every output of a validated plan into the job's work directory.
     *
     * @internal called by {@see \Z77\Imaging\Imaging::render()} only
     */
    public function render(RenderPlan $plan): Result;

    /**
     * Whether at least one pixel of a source with an alpha channel is not opaque (alpha below
     * 254 of 255 — an alpha channel opaque everywhere, as many programs write it, does not count).
     *
     * @internal called by {@see \Z77\Imaging\Probe::isTransparent()} only
     */
    public function hasTransparentPixel(string $path, SourceInfo $info): bool;
}
