<?php

declare(strict_types=1);

namespace Z77\Imaging;

/**
 * What {@see Probe::inspect()} read from a source's container, without decoding the pixels.
 *
 * - `width` / `height` are the STORED size; a caller that applies an orientation of 5..8 swaps them.
 * - `alpha`: the header announces an alpha channel (or PNG transparency). Whether a pixel really
 *   is transparent tells {@see Probe::isTransparent()}.
 * - `profile`: an ICC profile is embedded; `srgbProfile`: it describes sRGB (compared by its
 *   primaries, not its name). Without a profile, `srgbProfile` is false and the picture is taken
 *   as sRGB.
 */
final class SourceInfo
{
    public function __construct(
        public readonly Format $format,
        public readonly int $width,
        public readonly int $height,
        public readonly bool $animated,
        public readonly bool $alpha,
        public readonly bool $profile,
        public readonly bool $srgbProfile,
    ) {
    }

    /** Whether the size stays within what the package decodes (refused from the header otherwise). */
    public function withinLimits(): bool
    {
        return $this->width <= Imaging::MAX_SIDE
            && $this->height <= Imaging::MAX_SIDE
            && $this->width * $this->height <= Imaging::MAX_PIXELS;
    }

    /** Whether the numbers in the file need a conversion to mean sRGB: a profile that is not sRGB. */
    public function needsColourConversion(): bool
    {
        return $this->profile && !$this->srgbProfile;
    }
}
