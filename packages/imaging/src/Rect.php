<?php

declare(strict_types=1);

namespace Z77\Imaging;

/**
 * A rectangle in pixels of the picture in DISPLAY orientation (after the job's orientation is
 * applied). Whether it lies inside the picture is checked against the source when the job runs.
 */
final class Rect
{
    /** @throws InvalidJob on a negative origin or an empty size */
    public function __construct(
        public readonly int $x,
        public readonly int $y,
        public readonly int $w,
        public readonly int $h,
    ) {
        if ($x < 0 || $y < 0) {
            throw new InvalidJob("crop origin must not be negative, got {$x},{$y}");
        }
        if ($w < 1 || $h < 1) {
            throw new InvalidJob("crop must be at least 1 x 1, got {$w} x {$h}");
        }
    }
}
