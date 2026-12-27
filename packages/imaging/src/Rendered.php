<?php

declare(strict_types=1);

namespace Z77\Imaging;

/**
 * One written output. The file lies at `path` (inside the job's work directory); the caller reads
 * it, stamps and stores it, and removes it.
 */
final class Rendered
{
    /** vips could not encode the WebP with the usual settings and wrote it at effort 2 without smart subsampling. */
    public const NOTE_WEBP_LIGHT = 'webp-light';

    /** Imagick ran out of memory for a progressive JPEG and wrote it baseline (a little heavier). */
    public const NOTE_JPEG_BASELINE = 'jpeg-baseline';

    /** @param list<string> $notes one of the NOTE_* constants each */
    public function __construct(
        public readonly string $name,
        public readonly string $path,
        public readonly int $width,
        public readonly int $height,
        public readonly Format $format,
        public readonly array $notes = [],
    ) {
    }
}
