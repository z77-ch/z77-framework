<?php

declare(strict_types=1);

namespace Z77\Imaging;

/**
 * An image format the package reads (as a source) and writes (as an output). The value is the
 * file extension an output is written with, and the name a caller's config uses.
 */
enum Format: string
{
    case Jpeg = 'jpg';
    case Webp = 'webp';
    case Png  = 'png';

    /** Whether the format takes a quality (1–100). PNG is lossless and takes none. */
    public function isLossy(): bool
    {
        return $this !== self::Png;
    }

    /** Whether the format stores an alpha channel. JPEG has none: transparent parts become white. */
    public function keepsAlpha(): bool
    {
        return $this !== self::Jpeg;
    }

    public function mime(): string
    {
        return match ($this) {
            self::Jpeg => 'image/jpeg',
            self::Webp => 'image/webp',
            self::Png  => 'image/png',
        };
    }
}
