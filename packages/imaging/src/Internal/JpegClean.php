<?php

declare(strict_types=1);

namespace Z77\Imaging\Internal;

use Z77\Imaging\EncodeFailed;

/**
 * Removes comments and application segments from a JPEG the package just wrote, without touching
 * the picture: GD always writes a `COM` «CREATOR: gd-jpeg …» comment and cannot be told not to,
 * and an engine version that ignores its «keep nothing» option must not slip anything through.
 * Kept: APP0 (JFIF) and APP14 (Adobe — says how the colours are stored). Dropped: COM and
 * APP1..APP13, APP15 (EXIF, XMP, ICC, IPTC, …) — the outputs are untagged sRGB.
 * Ported from the image lab's `clean_jpeg()`.
 *
 * @internal
 */
final class JpegClean
{
    /** @throws EncodeFailed when the file is not a JPEG with picture data */
    public static function file(string $path): void
    {
        $data = (string) @file_get_contents($path);
        $end = strlen($data);
        if ($end < 4 || !str_starts_with($data, "\xFF\xD8")) {
            throw new EncodeFailed('written file is not a JPEG: ' . basename($path));
        }
        $out = "\xFF\xD8";
        $at = 2;
        $changed = false;
        while ($at + 4 <= $end && $data[$at] === "\xFF") {
            $code = ord($data[$at + 1]);
            if ($code === 0xDA) {
                break;
            }
            $length = unpack('n', $data, $at + 2)[1] + 2;
            $drop = $code === 0xFE || ($code >= 0xE1 && $code <= 0xEF && $code !== 0xEE);
            if ($drop) {
                $changed = true;
            } else {
                $out .= substr($data, $at, $length);
            }
            $at += $length;
        }
        if ($at + 2 > $end || $data[$at] !== "\xFF" || ord($data[$at + 1]) !== 0xDA) {
            throw new EncodeFailed('written JPEG has no picture data: ' . basename($path));
        }
        if ($changed && @file_put_contents($path, $out . substr($data, $at)) === false) {
            throw new EncodeFailed('cleaned JPEG could not be written: ' . basename($path));
        }
    }
}
