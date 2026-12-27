<?php

declare(strict_types=1);

namespace Z77\Imaging;

/**
 * One file a job writes. All values are the caller's: the package never picks a quality or a
 * sharpening step.
 *
 * - `width` only: the height follows the crop's aspect.
 * - `width` and `height`: must match the crop's aspect within 1 px (checked when the job runs).
 * - Never enlarged: an output larger than the crop is written at the crop's size.
 * - `quality` 1–100 for JPEG and WebP, null for PNG.
 */
final class Output
{
    /** File-name safe: the output is written as `<workDir>/<name>.<ext>`. */
    private const NAME = '/\A[A-Za-z0-9_-]{1,64}\z/';

    /** @throws InvalidJob */
    public function __construct(
        public readonly string $name,
        public readonly int $width,
        public readonly ?int $height,
        public readonly Format $format,
        public readonly ?int $quality,
        public readonly Sharpen $sharpen,
    ) {
        if (preg_match(self::NAME, $name) !== 1) {
            throw new InvalidJob("output name must be 1-64 characters of A-Z, a-z, 0-9, _ and -, got '{$name}'");
        }
        if ($width < 1 || ($height !== null && $height < 1)) {
            throw new InvalidJob("output {$name}: size must be at least 1 x 1");
        }
        if ($format->isLossy()) {
            if ($quality === null) {
                throw new InvalidJob("output {$name}: {$format->value} needs a quality");
            }
            if ($quality < 1 || $quality > 100) {
                throw new InvalidJob("output {$name}: quality must be 1-100, got {$quality}");
            }
        } elseif ($quality !== null) {
            throw new InvalidJob("output {$name}: png is lossless and takes no quality");
        }
    }
}
