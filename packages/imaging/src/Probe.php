<?php

declare(strict_types=1);

namespace Z77\Imaging;

use Z77\Imaging\Internal\Container;

/**
 * Inspection of a source before a job is built — what a caller needs for eligibility (still JPEG,
 * PNG or WebP, within the pixel limit), the aspect check and the transparency rule.
 */
final class Probe
{
    /**
     * Reads the container only (no decode, no image extension needed).
     *
     * @throws UnsupportedSource not a JPEG, PNG or WebP by content, or unreadable
     */
    public static function inspect(string $path): SourceInfo
    {
        return Container::inspect($path);
    }

    /**
     * Whether a pixel really is transparent. Decodes — call it only when the source has an alpha
     * channel AND the target format is JPEG. Without an alpha channel the answer is false at once.
     * Looks with the first engine that reads the format: vips, Imagick, GD.
     *
     * @throws UnsupportedSource not readable, animated or above the pixel limit
     * @throws InsufficientMemory GD could not hold the picture
     */
    public static function isTransparent(string $path): bool
    {
        $info = self::inspect($path);
        if (!$info->alpha) {
            return false;
        }
        if ($info->animated || !$info->withinLimits()) {
            throw new UnsupportedSource('source is animated or above the pixel limit');
        }
        foreach (Engines::all() as $engine) {
            if ($engine->available() && $engine->reads($info->format)) {
                return $engine->hasTransparentPixel($path, $info);
            }
        }

        throw new UnsupportedSource("no engine on this machine reads {$info->format->value}");
    }
}
