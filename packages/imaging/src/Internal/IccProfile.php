<?php

declare(strict_types=1);

namespace Z77\Imaging\Internal;

/**
 * The small ICC profile reader behind GD's hint «colours not converted» (owner answer to plan
 * §15 Q5): only a source whose profile is NOT sRGB needs a conversion GD cannot do.
 *
 * Names differ from maker to maker («sRGB IEC61966-2.1», «sRGB built-in», «sRGB v4 …»); the three
 * primaries do not. A profile counts as sRGB when it is an RGB profile and its red, green and blue
 * colorants (D50-adapted XYZ, as every v2/v4 matrix profile stores them) lie within 0.005 of
 * sRGB's. Ported from the image lab's `colour_profile()`. A profile without colorant tags (a
 * lookup-table profile) is never taken for sRGB — a false «not converted» hint is the safe error.
 *
 * @internal
 */
final class IccProfile
{
    /** sRGB's colorants, D50-adapted (rXYZ, gXYZ, bXYZ). */
    private const SRGB = [
        'rXYZ' => [0.4361, 0.2225, 0.0139],
        'gXYZ' => [0.3851, 0.7169, 0.0971],
        'bXYZ' => [0.1431, 0.0606, 0.7141],
    ];

    private const TOLERANCE = 0.005;

    /** Tags looked at before giving up on a broken profile. */
    private const MAX_TAGS = 100;

    public static function isSrgb(string $icc): bool
    {
        if (strlen($icc) < 132 || substr($icc, 16, 4) !== 'RGB ') {
            return false;
        }
        foreach (self::SRGB as $tag => $wanted) {
            $data = self::tag($icc, $tag);
            if (strlen($data) < 20 || !str_starts_with($data, 'XYZ ')) {
                return false;
            }
            foreach (array_values(unpack('N3', $data, 8)) as $i => $raw) {
                $value = ($raw >= 0x80000000 ? $raw - 0x100000000 : $raw) / 65536;   // s15Fixed16
                if (abs($value - $wanted[$i]) > self::TOLERANCE) {
                    return false;
                }
            }
        }

        return true;
    }

    /** The bytes of one tag, '' when the profile has none or it points outside the profile. */
    private static function tag(string $icc, string $name): string
    {
        $count = min(self::MAX_TAGS, unpack('N', $icc, 128)[1]);
        for ($at = 132, $i = 0; $i < $count && $at + 12 <= strlen($icc); $i++, $at += 12) {
            if (substr($icc, $at, 4) !== $name) {
                continue;
            }
            $offset = unpack('N', $icc, $at + 4)[1];
            $size = unpack('N', $icc, $at + 8)[1];

            return $offset + $size <= strlen($icc) ? substr($icc, $offset, $size) : '';
        }

        return '';
    }
}
