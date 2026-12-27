<?php

declare(strict_types=1);

namespace Z77\Imaging\Internal;

use Z77\Imaging\Format;
use Z77\Imaging\SourceInfo;
use Z77\Imaging\UnsupportedSource;

/**
 * Reads what a JPEG, PNG or WebP container says about its picture — format by content, stored
 * size, animation, alpha channel, embedded ICC profile — without decoding a pixel and without any
 * image extension (ported from the image lab's `lib.php`: `probe_image()`, `embedded_icc()`,
 * `has_alpha_channel()`).
 *
 * Every length read from the file is bounded: a crafted length must not cost memory.
 *
 * @internal
 */
final class Container
{
    /** No real profile is larger; a larger one is treated as absent. */
    private const MAX_PROFILE = 16_000_000;

    /** Chunks / segments looked at before giving up on a broken file. */
    private const MAX_STEPS = 10_000;

    /** @throws UnsupportedSource */
    public static function inspect(string $path): SourceInfo
    {
        $file = is_file($path) ? @fopen($path, 'rb') : false;
        if ($file === false) {
            throw new UnsupportedSource('source cannot be read: ' . basename($path));
        }
        try {
            $format = self::sniff((string) fread($file, 16));
            $size = @getimagesize($path);
            $expected = match ($format) {
                Format::Jpeg => IMAGETYPE_JPEG,
                Format::Png  => IMAGETYPE_PNG,
                Format::Webp => IMAGETYPE_WEBP,
            };
            if ($size === false || $size[2] !== $expected || $size[0] < 1 || $size[1] < 1) {
                throw new UnsupportedSource("source header is not a readable {$format->value}");
            }
            $read = static fn (int $offset, int $length): string =>
                $length > 0 && fseek($file, $offset) === 0 ? (string) fread($file, $length) : '';

            [$animated, $alpha, $icc] = match ($format) {
                Format::Jpeg => [false, false, self::jpegProfile($read)],
                Format::Png  => self::png($read),
                Format::Webp => self::webp($read),
            };
        } finally {
            fclose($file);
        }

        return new SourceInfo(
            format: $format,
            width: (int) $size[0],
            height: (int) $size[1],
            animated: $animated,
            alpha: $alpha,
            profile: $icc !== '',
            srgbProfile: $icc !== '' && IccProfile::isSrgb($icc),
        );
    }

    /** @throws UnsupportedSource */
    private static function sniff(string $head): Format
    {
        if (str_starts_with($head, "\xFF\xD8\xFF")) {
            return Format::Jpeg;
        }
        if (str_starts_with($head, "\x89PNG\r\n\x1A\n")) {
            return Format::Png;
        }
        if (str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP') {
            return Format::Webp;
        }
        if (str_starts_with($head, 'GIF8')) {
            throw new UnsupportedSource('GIF sources are not computed (JPEG, PNG and WebP only)');
        }

        throw new UnsupportedSource('source is not a JPEG, PNG or WebP');
    }

    /**
     * The ICC profile of a JPEG: APP2 `ICC_PROFILE` segments before the first scan, joined in their
     * sequence order (a large profile is spread over several).
     *
     * @param \Closure(int, int): string $read
     */
    private static function jpegProfile(\Closure $read): string
    {
        $parts = [];
        $total = 0;
        $at = 2;
        for ($step = 0; $step < self::MAX_STEPS; $step++) {
            $head = $read($at, 4);
            if (strlen($head) < 4 || $head[0] !== "\xFF") {
                break;
            }
            $code = ord($head[1]);
            if ($code === 0xFF) {        // fill byte
                $at++;
                continue;
            }
            if ($code === 0xDA || $code === 0xD9) {   // start of scan / end of image
                break;
            }
            if ($code === 0x01 || ($code >= 0xD0 && $code <= 0xD7)) {   // markers without a length
                $at += 2;
                continue;
            }
            $length = unpack('n', $head, 2)[1];
            if ($length < 2) {
                break;
            }
            if ($code === 0xE2 && $length > 16) {
                $data = $read($at + 4, $length - 2);
                if (str_starts_with($data, "ICC_PROFILE\0")) {
                    $total += strlen($data) - 14;
                    if ($total > self::MAX_PROFILE) {
                        return '';
                    }
                    $parts[ord($data[12])] = substr($data, 14);
                }
            }
            $at += 2 + $length;
        }
        ksort($parts);

        return implode('', $parts);
    }

    /**
     * PNG chunks before the image data: alpha from the colour type (4, 6) or a `tRNS` chunk,
     * animation from `acTL` (APNG), the profile from `iCCP`.
     *
     * @param \Closure(int, int): string $read
     * @return array{0: bool, 1: bool, 2: string} animated, alpha, profile
     */
    private static function png(\Closure $read): array
    {
        $animated = false;
        $alpha = in_array(ord($read(25, 1) ?: "\0"), [4, 6], true);
        $icc = '';
        $at = 8;
        for ($step = 0; $step < self::MAX_STEPS; $step++) {
            $head = $read($at, 8);
            if (strlen($head) < 8) {
                break;
            }
            $length = unpack('N', $head)[1];
            $name = substr($head, 4);
            if ($name === 'IDAT' || $name === 'IEND') {
                break;
            }
            if ($name === 'acTL') {
                $animated = true;
            } elseif ($name === 'tRNS') {
                $alpha = true;
            } elseif ($name === 'iCCP' && $length <= self::MAX_PROFILE) {
                $data = $read($at + 8, $length);
                $zero = strpos($data, "\0");
                // Name, NUL, compression method (0 = zlib), compressed profile.
                $inflated = $zero === false ? false : @gzuncompress(substr($data, $zero + 2), self::MAX_PROFILE);
                $icc = is_string($inflated) ? $inflated : '';
            }
            $at += 12 + $length;
        }

        return [$animated, $alpha, $icc];
    }

    /**
     * WebP: a simple lossy file (`VP8 `) has neither alpha nor a profile; `VP8L` carries an
     * alpha bit in its header; the extended format (`VP8X`) has flags for alpha, ICC and
     * animation and keeps the profile in an `ICCP` chunk.
     *
     * @param \Closure(int, int): string $read
     * @return array{0: bool, 1: bool, 2: string} animated, alpha, profile
     */
    private static function webp(\Closure $read): array
    {
        $first = str_pad($read(12, 18), 18, "\0");
        $kind = substr($first, 0, 4);
        if ($kind === 'VP8L') {
            return [false, (ord($first[12]) & 0x10) !== 0, ''];
        }
        if ($kind !== 'VP8X') {
            return [false, false, ''];
        }
        $flags = ord($first[8]);
        $animated = ($flags & 0x02) !== 0;
        $alpha = ($flags & 0x10) !== 0;
        $icc = '';
        if (($flags & 0x20) !== 0) {
            $at = 12;
            for ($step = 0; $step < self::MAX_STEPS; $step++) {
                $head = $read($at, 8);
                if (strlen($head) < 8) {
                    break;
                }
                $length = unpack('V', $head, 4)[1];
                if (substr($head, 0, 4) === 'ICCP') {
                    $icc = $length <= self::MAX_PROFILE ? $read($at + 8, $length) : '';
                    break;
                }
                $at += 8 + $length + ($length & 1);
            }
        }

        return [$animated, $alpha, $icc];
    }
}
