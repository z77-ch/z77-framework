<?php

/**
 * Real JPEGs for the DMS harnesses (2026-12-26, public copies without metadata — ADR-016 addendum
 * 2026-12-26). Harness support only; no binary file in the repository, nothing downloaded.
 *
 * - {@see bytes()}: a fixed 16 × 16 baseline JPEG (GD-made once, kept as base64), so a harness
 *   without GD has a JPEG a parser accepts — the public copy strips a real file, not a stand-in.
 * - {@see quadrants()}: a JPEG made by GD whose top-left quadrant is red and the rest blue, so a
 *   turn is visible in the pixels ({@see redQuadrant()}).
 * - {@see withExif()}: the same JPEG with a hand-built EXIF APP1 right after SOI: IFD0 with Make
 *   (`MAKE_MARKER`), Orientation and a GPS IFD pointer; the GPS IFD with version, latitude and
 *   GPSMapDatum (`GPS_MARKER`). A copy without metadata contains neither marker.
 */
final class TestJpeg
{
    /** In the GPS IFD (GPSMapDatum, ASCII): present in the original, never in a public copy. */
    public const GPS_MARKER = 'Z77GPSMARK';

    /** In IFD0 (Make, ASCII). */
    public const MAKE_MARKER = 'Z77CAMERA';

    private const TINY = '/9j/4AAQSkZJRgABAQEAYABgAAD//gA7Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2ODApLCBxdWFsaXR5'
        . 'ID0gNzUK/9sAQwAIBgYHBgUIBwcHCQkICgwUDQwLCwwZEhMPFB0aHx4dGhwcICQuJyAiLCMcHCg3KSwwMTQ0NB8nOT04MjwuMzQy'
        . '/9sAQwEJCQkMCwwYDQ0YMiEcITIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIy/8AAEQgA'
        . 'EAAQAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUS'
        . 'ITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0'
        . 'dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX2'
        . '9/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQEAAECdwABAgMRBAUhMQYSQVEHYXET'
        . 'IjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKD'
        . 'hIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwD'
        . 'AQACEQMRAD8A52q1FFfS5Zln1Hn9/m5rdLbX833Mc6zr+0+T3OXlv1ve9vJdj//Z';

    /** A fixed 16 × 16 baseline JPEG, no EXIF. */
    public static function bytes(): string
    {
        return (string) base64_decode(self::TINY, true);
    }

    /** A JPEG by GD: top-left quadrant red, the rest blue. Needs GD with JPEG support. */
    public static function quadrants(int $width, int $height, int $quality = 90): string
    {
        $img = imagecreatetruecolor($width, $height);
        imagefilledrectangle($img, 0, 0, $width - 1, $height - 1, imagecolorallocate($img, 0, 0, 255));
        imagefilledrectangle($img, 0, 0, intdiv($width, 2) - 1, intdiv($height, 2) - 1, imagecolorallocate($img, 255, 0, 0));
        ob_start();
        imagejpeg($img, null, $quality);

        return (string) ob_get_clean();
    }

    /**
     * Which quadrant of a decoded picture is red: 'TL', 'TR', 'BL', 'BR', or '' when none clearly
     * is. Sampled at the quadrants' centres, so JPEG noise at the edges does not count.
     */
    public static function redQuadrant(string $bytes): string
    {
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            return '';
        }
        $w   = imagesx($img);
        $h   = imagesy($img);
        $red = [];
        foreach (['TL' => [0.25, 0.25], 'TR' => [0.75, 0.25], 'BL' => [0.25, 0.75], 'BR' => [0.75, 0.75]] as $name => [$fx, $fy]) {
            $rgb = imagecolorat($img, (int) ($w * $fx), (int) ($h * $fy));
            if ((($rgb >> 16) & 255) > 200 && ($rgb & 255) < 60) {
                $red[] = $name;
            }
        }

        return count($red) === 1 ? $red[0] : '';
    }

    /** `$jpeg` with an EXIF APP1 (Orientation, Make, GPS) inserted right after SOI. */
    public static function withExif(string $jpeg, int $orientation): string
    {
        if (!str_starts_with($jpeg, "\xFF\xD8")) {
            throw new \InvalidArgumentException('TestJpeg::withExif(): not a JPEG.');
        }

        return "\xFF\xD8" . self::app1($orientation) . substr($jpeg, 2);
    }

    /** The EXIF APP1 segment, big-endian TIFF ("MM"). Offsets count from the TIFF header. */
    private static function app1(int $orientation): string
    {
        $make     = self::MAKE_MARKER . "\0";   // 10 bytes, even
        $datum    = self::GPS_MARKER . "\0";
        $ifd0     = 8;
        $makeAt   = $ifd0 + 2 + 3 * 12 + 4;    // 50
        $gpsAt    = $makeAt + strlen($make);    // 60
        $latAt    = $gpsAt + 2 + 4 * 12 + 4;    // 114
        $datumAt  = $latAt + 24;                // 138

        $tiff = 'MM' . pack('n', 42) . pack('N', $ifd0);
        // IFD0: Make, Orientation, GPSInfo (ascending tags)
        $tiff .= pack('n', 3);
        $tiff .= pack('nnN', 0x010F, 2, strlen($make)) . pack('N', $makeAt);
        $tiff .= pack('nnN', 0x0112, 3, 1) . pack('nn', $orientation, 0);
        $tiff .= pack('nnN', 0x8825, 4, 1) . pack('N', $gpsAt);
        $tiff .= pack('N', 0);
        $tiff .= $make;
        // GPS IFD: version, latitude ref, latitude, map datum
        $tiff .= pack('n', 4);
        $tiff .= pack('nnN', 0x0000, 1, 4) . "\x02\x03\x00\x00";
        $tiff .= pack('nnN', 0x0001, 2, 2) . "N\0\0\0";
        $tiff .= pack('nnN', 0x0002, 5, 3) . pack('N', $latAt);
        $tiff .= pack('nnN', 0x0012, 2, strlen($datum)) . pack('N', $datumAt);
        $tiff .= pack('N', 0);
        $tiff .= pack('NN', 47, 1) . pack('NN', 22, 1) . pack('NN', 3000, 100);
        $tiff .= $datum;

        $payload = "Exif\0\0" . $tiff;

        return "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;
    }
}
