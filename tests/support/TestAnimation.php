<?php

/**
 * Small animated pictures for the harnesses: a GIF of two frames with a loop, a WebP of two frames.
 * Both are read by GD (its first frame), by `Imaging\Probe` and by the metadata strippers.
 */
final class TestAnimation
{
    /** @param string $comment stands in a comment block, which the public copy must not carry */
    public static function gif(int $width, int $height, string $comment = 'made by the harness'): string
    {
        [$header, $table, $frame] = self::gifParts(self::picture($width, $height, 1));
        $control = "\x21\xF9\x04\x04\x0A\x00\x00\x00";

        return 'GIF89a' . substr($header, 6) . $table . "\x21\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00"
            . "\x21\xFE" . chr(strlen($comment)) . $comment . "\0" . $control . $frame . $control . $frame . "\x3B";
    }

    public static function webp(int $width, int $height): string
    {
        ob_start();
        imagewebp(self::picture($width, $height, 2, true), null, IMG_WEBP_LOSSLESS);
        $image = substr((string) ob_get_clean(), 12); // the VP8L chunk of the simple file
        $uint24 = static fn (int $n): string => substr(pack('V', $n), 0, 3);
        $chunk  = static fn (string $name, string $data): string => $name . pack('V', strlen($data)) . $data . (strlen($data) % 2 === 1 ? "\0" : '');
        $frame  = $chunk('ANMF', $uint24(0) . $uint24(0) . $uint24($width - 1) . $uint24($height - 1) . $uint24(100) . "\0" . $image);
        $body   = $chunk('VP8X', "\x02\0\0\0" . $uint24($width - 1) . $uint24($height - 1)) . $chunk('ANIM', "\0\0\0\0" . pack('v', 0)) . $frame . $frame;

        return 'RIFF' . pack('V', 4 + strlen($body)) . 'WEBP' . $body;
    }

    /** One frame, no movement. */
    public static function stillGif(int $width, int $height): string
    {
        return self::gifBytes(self::picture($width, $height, 3));
    }

    private static function picture(int $width, int $height, int $seed, bool $trueColor = false): \GdImage
    {
        $image = $trueColor ? imagecreatetruecolor($width, $height) : imagecreate($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 40 * $seed, 90, 200));
        imagefilledrectangle($image, 2, 2, intdiv($width, 2), intdiv($height, 2), imagecolorallocate($image, 250, 200, 30 * $seed));

        return $image;
    }

    private static function gifBytes(\GdImage $image): string
    {
        ob_start();
        imagegif($image);

        return (string) ob_get_clean();
    }

    /** @return array{string, string, string} header with screen descriptor, global colour table, the first image block */
    private static function gifParts(\GdImage $image): array
    {
        $gif   = self::gifBytes($image);
        $table = 3 << ((ord($gif[10]) & 7) + 1); // GD always writes a global table
        $start = strpos($gif, "\x2C", 13 + $table);

        return [substr($gif, 0, 13), substr($gif, 13, $table), substr($gif, (int) $start, -1)];
    }
}
