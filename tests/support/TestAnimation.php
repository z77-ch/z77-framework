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

    /** A Lottie animation: a moving rectangle, the text of a comment and an embedded picture. `$with` replaces members of the root. */
    public static function lottie(int $width, int $height, array $with = []): string
    {
        $still = static fn (mixed $k): array => ['a' => 0, 'k' => $k];
        $moves = ['a' => 1, 'k' => [['t' => 0, 's' => [0, 0], 'e' => [20, 0], 'i' => ['x' => 0.8, 'y' => 1], 'o' => ['x' => [0.2], 'y' => [0]], 'n' => '0p8_1_0p2_0'], ['t' => 30]]];
        $shape = [['ty' => 'rc', 's' => $still([10, 10]), 'p' => ['s' => true, 'x' => $still(5), 'y' => $still(5)]], ['ty' => 'fl', 'c' => $still([1, 0, 0, 1]), 'o' => $still(100)]];
        $words = ['d' => ['k' => [['s' => ['t' => 'https://example.org 1 < 2', 'f' => 'Sans', 's' => 12], 't' => 0]]]];

        return (string) json_encode($with + [
            'v' => '5.7.4', 'fr' => 30, 'ip' => 0, 'op' => 60, 'w' => $width, 'h' => $height, 'nm' => 'Probe', 'ddd' => 0,
            'meta'   => ['g' => 'https://example.org/editor'],
            'assets' => [['id' => 'bild', 'w' => 1, 'h' => 1, 'u' => '', 'p' => 'data:image/png;base64,iVBORw0KGgo=', 'e' => 1]],
            'fonts'  => ['list' => [['fName' => 'Sans', 'fFamily' => 'Sans', 'fPath' => '', 'origin' => 0]]],
            'layers' => [
                ['ty' => 4, 'nm' => 'Form', 'ks' => ['p' => $moves, 'o' => $still(100)], 'shapes' => $shape, 'ip' => 0, 'op' => 60, 'st' => 0],
                ['ty' => 2, 'refId' => 'bild', 'ks' => ['o' => $still(100)], 'ip' => 0, 'op' => 60, 'st' => 0],
                ['ty' => 5, 'nm' => 'Text', 't' => $words, 'ip' => 0, 'op' => 60, 'st' => 0],
            ],
        ], JSON_UNESCAPED_SLASHES);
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
