<?php

/**
 * DMS image metadata (CLI, offline, no DI, no DB): the lossless container strip of a PUBLIC image
 * and the EXIF orientation reader (`Z77\Module\Dms\Images\Metadata`, owner decision 2026-12-26).
 * What is load-bearing:
 *
 *   (A) JPEG: EXIF (GPS IFD, camera, embedded thumbnail), XMP, extended XMP, IPTC, COM, MPF, other
 *       APPn and a motion-photo tail after EOI are gone; JFIF, ICC (both chunks, in order) and
 *       Adobe stay; the frame from DQT to EOI is byte-identical; GD decodes it to the same pixels
 *       (baseline, progressive, a large file); RSTn, stuffed bytes and fill bytes at byte level;
 *       `keepOrientation` writes ONE APP1 with exactly one IFD entry; malformed inputs end as
 *       Malformed with no target left;
 *   (B) PNG: tEXt / zTXt / iTXt / eXIf / tIME / private chunks and a tail after IEND are gone;
 *       IHDR, iCCP, pHYs and the image data stay byte-identical; CRC, signature, unknown critical
 *       chunk and truncation → Malformed;
 *   (C) WebP: EXIF, XMP and unknown chunks gone, the VP8X flags cleared, the RIFF size right, the
 *       pad bytes right, ICCP kept; an animation keeps its frames with only image sub-chunks;
 *       malformed RIFF → Malformed (skipped with a note when GD has no WebP);
 *   (D) GIF: comment, plain text, XMP and unknown application extensions and a tail gone;
 *       NETSCAPE2.0, ICCRGBG1012, GCE and both frames (one with a local colour table) kept;
 *   (E) BMP / ICO are copied as they are; (F) other types → Unsupported, nothing left behind;
 *   (G) `ExifOrientation::read()` — 1..8 from JPEG (II and MM), PNG and WebP, 1 on every doubt.
 *
 * All fixtures are made here with GD and hand-built segments — no binary file, no download.
 *
 * Run: php tests/dms-image-metadata.php
 */

$repo = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($repo . '/vendor/autoload.php')) {
    fwrite(STDERR, "dms-image-metadata: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
if (!function_exists('imagejpeg') || !function_exists('imagepng') || !function_exists('imagegif')) {
    fwrite(STDERR, "dms-image-metadata: the GD extension with JPEG, PNG and GIF support is missing.\n");
    exit(2);
}
require $repo . '/vendor/autoload.php';

use Z77\Module\Dms\Images\Metadata\ExifOrientation;
use Z77\Module\Dms\Images\Metadata\ImageMetadataStripper;
use Z77\Module\Dms\Images\Metadata\StripOutcome;

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? " — {$got}" : '') . "\n"; }
}

function removeTree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        @unlink($path);
        return;
    }
    if (!is_dir($path)) {
        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            removeTree($path . '/' . $entry);
        }
    }
    @rmdir($path);
}

$tmp = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-dms-image-metadata-' . getmypid();
removeTree($tmp);
mkdir($tmp, 0777, true);
register_shutdown_function(static fn () => removeTree($tmp));

$stripper = new ImageMetadataStripper();

/**
 * Runs strip() over $bytes. The target exists beforehand (as a `tempnam()` file would), so «nothing
 * left behind» is a real check. Returns [outcome, target bytes or null when the target is gone].
 *
 * @return array{0: StripOutcome, 1: ?string}
 */
function strip(string $bytes, string $mime, int $keepOrientation = 1): array
{
    global $tmp, $stripper;
    static $n = 0;
    $n++;
    $source = "{$tmp}/source-{$n}";
    $target = "{$tmp}/target-{$n}";
    file_put_contents($source, $bytes);
    file_put_contents($target, 'stale');
    $outcome = $stripper->strip($source, $target, $mime, $keepOrientation);
    clearstatcache();

    return [$outcome, is_file($target) ? (string) file_get_contents($target) : null];
}

/** The orientation ExifOrientation reads from $bytes stored as a file. */
function orientationOf(string $bytes, string $mime): int
{
    global $tmp;
    static $n = 0;
    $n++;
    $path = "{$tmp}/orientation-{$n}";
    file_put_contents($path, $bytes);

    return ExifOrientation::read($path, $mime);
}

/** The exception class a call ends with, '' when it returns. */
function thrown(callable $work): string
{
    try {
        $work();
        return '';
    } catch (\Throwable $e) {
        return $e::class;
    }
}

/** '' when both decode with GD to the same size and the same RGBA of every pixel, else why not. */
function pixelDiff(string $a, string $b): string
{
    $ia = @imagecreatefromstring($a);
    $ib = @imagecreatefromstring($b);
    if (!$ia instanceof \GdImage || !$ib instanceof \GdImage) {
        return 'GD does not decode ' . (!$ia instanceof \GdImage ? 'the source' : 'the target');
    }
    if (imagesx($ia) !== imagesx($ib) || imagesy($ia) !== imagesy($ib)) {
        return 'size ' . imagesx($ia) . '×' . imagesy($ia) . ' vs ' . imagesx($ib) . '×' . imagesy($ib);
    }
    $rgba = static fn (\GdImage $im, int $x, int $y): int|array => imageistruecolor($im)
        ? imagecolorat($im, $x, $y)
        : imagecolorsforindex($im, imagecolorat($im, $x, $y));
    for ($y = 0; $y < imagesy($ia); $y++) {
        for ($x = 0; $x < imagesx($ia); $x++) {
            if ($rgba($ia, $x, $y) !== $rgba($ib, $x, $y)) {
                return "pixel {$x},{$y} differs";
            }
        }
    }

    return '';
}

/** A deterministic colourful picture; $noise adds per-pixel grain (a heavier, larger file). */
function picture(int $w, int $h, bool $alpha = false, bool $noise = false): \GdImage
{
    mt_srand(11);
    $im = imagecreatetruecolor($w, $h);
    if ($alpha) {
        imagealphablending($im, false);
        imagesavealpha($im, true);
    }
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $grain = $noise ? mt_rand(0, 90) : 0;
            imagesetpixel($im, $x, $y, imagecolorallocatealpha(
                $im,
                ($x * 4 + $grain) % 256,
                ($y * 5 + $grain) % 256,
                (($x + $y) * 3) % 256,
                $alpha ? ($x * 3) % 128 : 0,
            ));
        }
    }

    return $im;
}

function encode(\GdImage $im, string $format, bool $progressive = false, int $quality = 90): string
{
    ob_start();
    match ($format) {
        'jpeg' => (static function () use ($im, $progressive, $quality): void {
            imageinterlace($im, $progressive);
            imagejpeg($im, null, $quality);
        })(),
        'png'  => imagepng($im),
        'gif'  => imagegif($im),
        'bmp'  => imagebmp($im),
        'webp' => imagewebp($im, null, IMG_WEBP_LOSSLESS),
    };

    return (string) ob_get_clean();
}

// ── EXIF / TIFF builders ─────────────────────────────────────────────────────────────
function p16(int $v, bool $le): string { return pack($le ? 'v' : 'n', $v); }
function p32(int $v, bool $le): string { return pack($le ? 'V' : 'N', $v); }

/**
 * One IFD at TIFF offset $at: entries [tag, type, count, value bytes in byte order]; values over
 * four bytes go into a data area right behind the IFD. The length does not depend on $at / $next.
 *
 * @param list<array{0:int,1:int,2:int,3:string}> $entries
 */
function ifd(array $entries, int $at, int $next, bool $le): string
{
    $dataAt = $at + 2 + 12 * count($entries) + 4;
    $head   = p16(count($entries), $le);
    $data   = '';
    foreach ($entries as [$tag, $type, $count, $value]) {
        $head .= p16($tag, $le) . p16($type, $le) . p32($count, $le);
        if (strlen($value) <= 4) {
            $head .= str_pad($value, 4, "\0");
        } else {
            $head .= p32($dataAt + strlen($data), $le);
            $data .= $value . (strlen($value) % 2 === 1 ? "\0" : '');
        }
    }

    return $head . p32($next, $le) . $data;
}

function tiffHeader(bool $le): string
{
    return ($le ? "II\x2A\x00" : "MM\x00\x2A") . p32(8, $le);
}

/** A TIFF block with only an IFD0 of the given entries. */
function tiffWith(array $entries, bool $le): string
{
    return tiffHeader($le) . ifd($entries, 8, 0, $le);
}

/** A camera-like EXIF TIFF: Make, Orientation, a GPS IFD with a marker string, IFD1 with a JPEG thumbnail. */
function cameraTiff(bool $le, int $orientation, string $thumbnail = ''): string
{
    $ifd0 = static fn (int $gpsAt): array => [
        [0x010F, 2, 14, "SecretCam-X1\0\0"],
        [0x0112, 3, 1, p16($orientation, $le)],
        [0x8825, 4, 1, p32($gpsAt, $le)],
    ];
    $gps = [
        [0x0001, 2, 2, "N\0"],
        [0x0002, 5, 3, p32(47, $le) . p32(1, $le) . p32(22, $le) . p32(1, $le) . p32(1234, $le) . p32(100, $le)],
        [0x0012, 2, 18, "GPS-SECRET-MARKER\0"],
    ];
    $ifd1 = static fn (int $thumbAt): array => [
        [0x0201, 4, 1, p32($thumbAt, $le)],
        [0x0202, 4, 1, p32(strlen($thumbnail), $le)],
    ];
    $gpsAt   = 8 + strlen(ifd($ifd0(0), 0, 0, $le));
    $ifd1At  = $gpsAt + strlen(ifd($gps, 0, 0, $le));
    $thumbAt = $ifd1At + strlen(ifd($ifd1(0), 0, 0, $le));

    return tiffHeader($le)
        . ifd($ifd0($gpsAt), 8, $thumbnail !== '' ? $ifd1At : 0, $le)
        . ifd($gps, $gpsAt, 0, $le)
        . ($thumbnail !== '' ? ifd($ifd1($thumbAt), $ifd1At, 0, $le) . $thumbnail : '');
}

/** A syntactically valid 132-byte ICC header with no tags (RGB display profile, D50). */
function fakeIcc(): string
{
    $icc = pack('N', 132) . "\0\0\0\0" . pack('N', 0x02100000) . 'mntr' . 'RGB ' . 'XYZ '
        . str_repeat("\0", 12) . 'acsp' . str_repeat("\0", 24)
        . pack('N', 0) . pack('NNN', 0x0000F6D6, 0x00010000, 0x0000D32D) . "\0\0\0\0"
        . 'ICC-KEEP-MARKER!' . str_repeat("\0", 28) . pack('N', 0);

    return $icc;
}

// ── JPEG helpers ─────────────────────────────────────────────────────────────────────
function seg(int $code, string $payload): string
{
    return "\xFF" . chr($code) . pack('n', strlen($payload) + 2) . $payload;
}

/**
 * The header segments of a well-formed JPEG up to and with the first SOS, and the offset of the
 * first segment that is neither APPn nor COM (where the frame begins).
 *
 * @return array{segments: list<array{0:int,1:string}>, bodyAt: int}
 */
function jpegHead(string $jpeg): array
{
    $segments = [];
    $bodyAt   = -1;
    $pos      = 2;
    while ($pos + 4 <= strlen($jpeg) && $jpeg[$pos] === "\xFF") {
        $code   = ord($jpeg[$pos + 1]);
        $length = unpack('n', substr($jpeg, $pos + 2, 2))[1];
        if ($bodyAt < 0 && !($code >= 0xE0 && $code <= 0xEF) && $code !== 0xFE) {
            $bodyAt = $pos;
        }
        $segments[] = [$code, substr($jpeg, $pos, 2 + $length)];
        if ($code === 0xDA) {
            break;
        }
        $pos += 2 + $length;
    }

    return ['segments' => $segments, 'bodyAt' => $bodyAt];
}

/** @return list<int> */
function codes(string $jpeg): array
{
    return array_map(static fn (array $s): int => $s[0], jpegHead($jpeg)['segments']);
}

function hexCodes(array $codes): string
{
    return implode(' ', array_map(static fn (int $c): string => sprintf('%02X', $c), $codes));
}

/** The GD JPEG with its leading JFIF APP0 split off: [app0 segment, everything after it]. */
function splitApp0(string $jpeg): array
{
    $length = unpack('n', substr($jpeg, 4, 2))[1];

    return [substr($jpeg, 2, 2 + $length), substr($jpeg, 4 + $length)];
}

$secrets = [
    'SecretCam', 'GPS-SECRET-MARKER', 'XMP-GPS-SECRET', 'EXTXMP-SECRET', 'IPTC-SECRET', 'COM-SECRET',
    'MPF-SECRET', 'APP5-SECRET', 'MOTION-SECRET', 'JFXX-SECRET', 'CREATOR: gd-jpeg', 'http://ns.adobe.com', 'Photoshop 3.0',
];

/** The secret strings still found in $bytes. */
function leaks(string $bytes, array $secrets): array
{
    return array_values(array_filter($secrets, static fn (string $s): bool => str_contains($bytes, $s)));
}

$icc       = fakeIcc();
$thumbnail = encode(picture(16, 12), 'jpeg');
$iccSegs   = [
    seg(0xE2, "ICC_PROFILE\0" . chr(1) . chr(2) . substr($icc, 0, 70)),
    seg(0xE2, "ICC_PROFILE\0" . chr(2) . chr(2) . substr($icc, 70)),
];
$adobe = seg(0xEE, 'Adobe' . pack('n', 100) . pack('n', 0) . pack('n', 0) . chr(1));

/** A camera-like JPEG around GD's own: every metadata kind injected, ICC split in two, a motion tail. */
function dressedJpeg(string $gd, bool $le, int $orientation, string $thumbnail, array $iccSegs, string $adobe): string
{
    [$app0, $rest] = splitApp0($gd);

    return "\xFF\xD8" . $app0
        . seg(0xE1, "Exif\0\0" . cameraTiff($le, $orientation, $thumbnail))
        . seg(0xE1, "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta xmlns:x='adobe:ns:meta/'><rdf:RDF><rdf:Description exif:GPSLatitude='XMP-GPS-SECRET'/></rdf:RDF></x:xmpmeta>")
        . seg(0xE1, "http://ns.adobe.com/xmp/extension/\0" . str_repeat('A', 32) . pack('N', 20) . pack('N', 0) . 'EXTXMP-SECRET-DATA!!')
        . $iccSegs[0]
        . seg(0xED, "Photoshop 3.0\0" . '8BIM' . pack('n', 0x0404) . "\0\0" . pack('N', 26) . "\x1C\x02\x74" . pack('n', 21) . 'IPTC-SECRET-COPYRIGHT')
        . seg(0xFE, 'COM-SECRET-COMMENT')
        . seg(0xE2, "MPF\0" . "MM\0\x2A" . pack('N', 8) . 'MPF-SECRET')
        . $iccSegs[1]
        . seg(0xE5, 'APP5-SECRET')
        . seg(0xE0, "JFXX\0\x10" . 'JFXX-SECRET')
        . $adobe
        . $rest
        . "\0\0\0\x18ftypmp42MOTION-SECRET-TRAILER";
}

// ═══════════════════════════════════════════════════════════════════════════════════
echo "A. JPEG\n";

$gdJpeg = encode(picture(64, 48), 'jpeg');
$gdHead = jpegHead($gdJpeg);
$gdBody = substr($gdJpeg, $gdHead['bodyAt']);
$source = dressedJpeg($gdJpeg, true, 6, $thumbnail, $iccSegs, $adobe);
check('A0 the fixture carries every secret and the thumbnail (else the checks below prove nothing)',
    count(leaks($source, $secrets)) === count($secrets) && str_contains($source, $thumbnail) && @imagecreatefromstring($source) instanceof \GdImage);

[$outcome, $out] = strip($source, 'image/jpeg');
check('A1 a dressed JPEG is Cleaned', $outcome === StripOutcome::Cleaned && $out !== null, $outcome->value);
$out ??= '';
check('A2 no metadata string is left (EXIF GPS + camera, XMP, extended XMP, IPTC, COM, MPF, APP5, JFXX, GD comment, motion tail)',
    leaks($out, $secrets) === [], implode(', ', leaks($out, $secrets)));
check('A3 the embedded EXIF thumbnail is gone', !str_contains($out, $thumbnail));
check('A4 no APP1 at all, no «Exif»', !in_array(0xE1, codes($out), true) && !str_contains($out, "Exif\0"));
$expected = array_merge([0xE0, 0xE2, 0xE2, 0xEE], array_values(array_filter(
    array_slice(codes($gdJpeg), 1),
    static fn (int $c): bool => $c !== 0xFE,
)));
check('A5 kept segments in order: JFIF, ICC 1/2, ICC 2/2, Adobe, then the frame', codes($out) === $expected,
    hexCodes(codes($out)) . ' vs ' . hexCodes($expected));
$outSegs = jpegHead($out)['segments'];
check('A6 JFIF, both ICC chunks and Adobe byte-identical',
    ($outSegs[0][1] ?? '') === splitApp0($gdJpeg)[0]
    && ($outSegs[1][1] ?? '') === $iccSegs[0] && ($outSegs[2][1] ?? '') === $iccSegs[1] && ($outSegs[3][1] ?? '') === $adobe);
check('A7 the frame from DQT to EOI is byte-identical, the file ends at EOI',
    substr($out, jpegHead($out)['bodyAt']) === $gdBody && str_ends_with($out, "\xFF\xD9"));
$diff = pixelDiff($source, $out);
check('A8 GD decodes the copy to the same size and the same pixels', $diff === '', $diff);

$progressive = encode(picture(64, 48), 'jpeg', true);
// 0xFF 0xDA cannot occur inside entropy data (a 0xFF there is stuffed), so this counts the scans.
check('A9 the progressive fixture has several scans', substr_count($progressive, "\xFF\xDA") > 1);
[$outcome, $out] = strip(dressedJpeg($progressive, false, 3, $thumbnail, $iccSegs, $adobe), 'image/jpeg');
$out ??= '';
check('A10 progressive: Cleaned, no secret, the frame byte-identical, same pixels',
    $outcome === StripOutcome::Cleaned && leaks($out, $secrets) === []
    && substr($out, jpegHead($out)['bodyAt']) === substr($progressive, jpegHead($progressive)['bodyAt'])
    && pixelDiff($progressive, $out) === '', $outcome->value . ' ' . pixelDiff($progressive, $out));

$large = encode(picture(900, 700, false, true), 'jpeg', false, 95);
[$outcome, $out] = strip(dressedJpeg($large, true, 1, $thumbnail, $iccSegs, $adobe), 'image/jpeg');
$out ??= '';
check('A11 a large JPEG (' . intdiv(strlen($large), 1024) . ' KB, scan data across many read chunks): frame byte-identical, same pixels',
    $outcome === StripOutcome::Cleaned && strlen($large) > 200_000
    && substr($out, jpegHead($out)['bodyAt']) === substr($large, jpegHead($large)['bodyAt'])
    && pixelDiff($large, $out) === '', $outcome->value);

// keepOrientation: one APP1 with exactly one IFD entry, right after JFIF.
[$outcome, $out] = strip($source, 'image/jpeg', 6);
$out ??= '';
$app1 = array_values(array_filter(jpegHead($out)['segments'], static fn (array $s): bool => $s[0] === 0xE1));
check('A12 keepOrientation 6: Cleaned, exactly one APP1, placed right after JFIF',
    $outcome === StripOutcome::Cleaned && count($app1) === 1 && array_slice(codes($out), 0, 2) === [0xE0, 0xE1],
    hexCodes(codes($out)));
$tiff = substr($app1[0][1] ?? '', 4);
$ok   = str_starts_with($tiff, "Exif\0\0");
$tiff = substr($tiff, 6);
check('A13 that APP1 = TIFF with ONE IFD entry (0x0112 SHORT 1 = 6), no next IFD, nothing else',
    $ok && strlen($tiff) === 26 && substr($tiff, 0, 4) === "MM\0\x2A" && unpack('N', $tiff, 4)[1] === 8
    && unpack('n', $tiff, 8)[1] === 1
    && unpack('n', $tiff, 10)[1] === 0x0112 && unpack('n', $tiff, 12)[1] === 3 && unpack('N', $tiff, 14)[1] === 1
    && unpack('n', $tiff, 18)[1] === 6 && unpack('N', $tiff, 22)[1] === 0, bin2hex($tiff));
check('A14 … and no secret, no thumbnail, the reader finds 6, same pixels',
    leaks($out, $secrets) === [] && !str_contains($out, $thumbnail)
    && orientationOf($out, 'image/jpeg') === 6 && pixelDiff($source, $out) === '');
[, $rest] = splitApp0($gdJpeg);
[$outcome, $out] = strip("\xFF\xD8" . seg(0xE1, "Exif\0\0" . cameraTiff(false, 8)) . $rest, 'image/jpeg', 8);
$out ??= '';
check('A15 without JFIF the orientation APP1 follows SOI directly (codes: ' . hexCodes(array_slice(codes($out), 0, 2)) . ')',
    $outcome === StripOutcome::Cleaned && codes($out)[0] === 0xE1 && orientationOf($out, 'image/jpeg') === 8
    && !str_contains($out, 'SecretCam'));
[$outcome, $out] = strip($source, 'image/jpeg', 1);
check('A16 keepOrientation 1 writes no EXIF', $outcome === StripOutcome::Cleaned && !in_array(0xE1, codes($out ?? ''), true));
check('A17 keepOrientation 0 and 9 are refused (InvalidArgumentException)',
    thrown(static fn () => strip($source, 'image/jpeg', 0)) === InvalidArgumentException::class
    && thrown(static fn () => strip($source, 'image/jpeg', 9)) === InvalidArgumentException::class);

// A JFIF APP0 with an embedded thumbnail: kept, but without the thumbnail.
$jfifThumb = seg(0xE0, "JFIF\0\x01\x02\x00\x00\x48\x00\x48\x02\x01" . 'JFTHMB');
[$outcome, $out] = strip("\xFF\xD8" . $jfifThumb . $rest, 'image/jpeg');
$out ??= '';
check('A18 a JFIF thumbnail is cut: APP0 of 16 bytes, thumbnail size 0×0, the density kept',
    $outcome === StripOutcome::Cleaned && !str_contains($out, 'JFTHMB')
    && substr($out, 2, 18) === "\xFF\xE0\x00\x10JFIF\0\x01\x02\x00\x00\x48\x00\x48\x00\x00", bin2hex(substr($out, 2, 18)));

// Byte level: restart markers, stuffed bytes, fill bytes, a second scan, a COM between scans, a tail.
$dqt  = seg(0xDB, "\x00" . str_repeat("\x01", 64));
$sof  = seg(0xC2, "\x08\x00\x10\x00\x10\x01\x01\x11\x00");
$dht  = seg(0xC4, "\x00" . str_repeat("\x00", 16));
$dri  = seg(0xDD, "\x00\x04");
$sos1 = seg(0xDA, "\x01\x01\x00\x00\x3F\x00");
$sos2 = seg(0xDA, "\x01\x01\x00\x01\x3F\x00");
$scan1 = "\x12\x34\xFF\x00\x56\xFF\xD0\x78\xFF\xD1\x9A\xFF\xD7";
$scan2 = "\xAB\xFF\x00\xCD";
$raw = "\xFF\xD8" . $dqt . $sof . $dht . "\xFF\xFF" . $dri . $sos1 . $scan1 . "\xFF\xFF" . seg(0xFE, 'MID-SCAN-COM')
    . $dht . $sos2 . $scan2 . "\xFF\xFF\xFF\xD9" . 'TAIL-SECRET';
[$outcome, $out] = strip($raw, 'image/jpeg');
check('A19 byte level: RSTn and 0xFF00 stay in the scan, fill bytes and COM between scans go, the tail goes',
    $outcome === StripOutcome::Cleaned
    && $out === "\xFF\xD8" . $dqt . $sof . $dht . $dri . $sos1 . $scan1 . $dht . $sos2 . $scan2 . "\xFF\xD9",
    $outcome->value . ' ' . bin2hex((string) $out));

// Malformed: Malformed and no target left (the target existed before the call).
$malformed = [
    'A20 PNG bytes declared as JPEG (no SOI)'             => encode(picture(8, 8), 'png'),
    'A21 cut in the middle of the scan (no EOI)'          => substr($gdJpeg, 0, (int) (strlen($gdJpeg) * 0.6)),
    'A22 EOI missing (last two bytes cut)'                 => substr($gdJpeg, 0, -2),
    'A23 a segment length beyond the file'                 => "\xFF\xD8\xFF\xE1\x40\x00Exif\0\0",
    'A24 a segment length below 2'                         => "\xFF\xD8\xFF\xDB\x00\x01" . $rest,
    'A25 garbage where a marker must stand'                => "\xFF\xD8" . splitApp0($gdJpeg)[0] . "\x00\x11" . $rest,
    'A26 SOS before any frame header'                      => "\xFF\xD8" . $dqt . $sos1 . $scan1 . "\xFF\xD9",
    'A27 EOI before any scan'                              => "\xFF\xD8" . $dqt . $sof . "\xFF\xD9",
    'A28 a reserved marker (0xFF02) outside the scan'      => "\xFF\xD8\xFF\x02" . $rest,
    'A29 RSTn outside the scan'                            => "\xFF\xD8\xFF\xD0" . $rest,
    'A30 an empty file'                                    => '',
];
foreach ($malformed as $label => $bytes) {
    [$outcome, $out] = strip($bytes, 'image/jpeg');
    check($label . ' → Malformed, no target left', $outcome === StripOutcome::Malformed && $out === null, $outcome->value);
}

// ═══════════════════════════════════════════════════════════════════════════════════
echo "B. PNG\n";

function chunk(string $type, string $data): string
{
    return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
}

/** @return list<array{0:string,1:string}> [type, whole chunk] of a well-formed PNG, up to IEND */
function pngChunks(string $png): array
{
    $chunks = [];
    $pos    = 8;
    while ($pos + 12 <= strlen($png)) {
        $length   = unpack('N', $png, $pos)[1];
        $type     = substr($png, $pos + 4, 4);
        $chunks[] = [$type, substr($png, $pos, 12 + $length)];
        $pos     += 12 + $length;
        if ($type === 'IEND') {
            break;
        }
    }

    return $chunks;
}

/** @return list<string> */
function chunkTypes(array $chunks): array
{
    return array_map(static fn (array $c): string => $c[0], $chunks);
}

$gdPng    = encode(picture(48, 32, true), 'png');
$gdChunks = pngChunks($gdPng);
$ihdr     = $gdChunks[0][1];
$idats    = array_values(array_filter($gdChunks, static fn (array $c): bool => $c[0] === 'IDAT'));
$iccp     = chunk('iCCP', "Fake profile\0\0" . gzcompress($icc));
$phys     = chunk('pHYs', pack('NN', 2835, 2835) . "\x01");
$pngSecrets = ['PNG-TEXT-SECRET', 'PNG-ITXT-SECRET', 'GPS-SECRET-MARKER', 'SecretCam', 'PNG-PRIVATE-SECRET', 'PNG-LATE-SECRET', 'AFTER-IEND-SECRET', 'Raw profile'];
$dressedPng = "\x89PNG\r\n\x1A\n" . $ihdr . $iccp . $phys
    . chunk('tEXt', "Comment\0PNG-TEXT-SECRET")
    . chunk('zTXt', "Raw profile type exif\0\0" . gzcompress('PNG-ZTXT-SECRET'))
    . chunk('iTXt', "XML:com.adobe.xmp\0\0\0\0\0<x:xmpmeta>PNG-ITXT-SECRET</x:xmpmeta>")
    . chunk('eXIf', cameraTiff(false, 3))
    . chunk('tIME', pack('nCCCCC', 2026, 12, 26, 10, 0, 0))
    . chunk('prVt', 'PNG-PRIVATE-SECRET')
    . implode('', array_map(static fn (array $c): string => $c[1], $idats))
    . chunk('tEXt', "Comment\0PNG-LATE-SECRET")
    . chunk('IEND', '')
    . 'AFTER-IEND-SECRET';
check('B0 the PNG fixture carries every secret and GD decodes it',
    count(leaks($dressedPng, $pngSecrets)) === count($pngSecrets) && @imagecreatefromstring($dressedPng) instanceof \GdImage);
[$outcome, $out] = strip($dressedPng, 'image/png');
$out ??= '';
check('B1 a dressed PNG is Cleaned', $outcome === StripOutcome::Cleaned, $outcome->value);
check('B2 no text, XMP, eXIf, private chunk or tail is left', leaks($out, $pngSecrets) === [], implode(', ', leaks($out, $pngSecrets)));
$expectedTypes = array_merge(['IHDR', 'iCCP', 'pHYs'], array_fill(0, count($idats), 'IDAT'), ['IEND']);
$outChunks     = pngChunks($out);
check('B3 the chunks: IHDR, iCCP, pHYs, the IDATs, IEND — in this order', chunkTypes($outChunks) === $expectedTypes,
    implode(' ', chunkTypes($outChunks)));
check('B4 every kept chunk byte-identical (CRC included), the file ends at IEND',
    $out === "\x89PNG\r\n\x1A\n" . $ihdr . $iccp . $phys . implode('', array_map(static fn (array $c): string => $c[1], $idats)) . chunk('IEND', ''));
$diff = pixelDiff($dressedPng, $out);
check('B5 GD decodes the copy to the same size and the same RGBA pixels', $diff === '', $diff);
[$outcome, $out] = strip($dressedPng, 'image/png', 6);
check('B6 keepOrientation is ignored for PNG (no eXIf written)', $outcome === StripOutcome::Cleaned && !str_contains((string) $out, 'eXIf'));

$largePng = encode(picture(600, 400, false, true), 'png');
[$outcome, $out] = strip($largePng, 'image/png');
check('B7 a large PNG (' . intdiv(strlen($largePng), 1024) . ' KB) passes unchanged when it has no metadata',
    $outcome === StripOutcome::Cleaned && $out === $largePng && strlen($largePng) > 200_000);

$badCrc = static function (string $png, string $type): string {
    $pos = strpos($png, $type);
    $length = unpack('N', $png, $pos - 4)[1];
    $crcAt = $pos + 4 + $length;

    return substr($png, 0, $crcAt) . chr(ord($png[$crcAt]) ^ 0x01) . substr($png, $crcAt + 1);
};
$malformed = [
    'B8 a wrong signature'                       => "\x89PNX\r\n\x1A\n" . substr($gdPng, 8),
    'B9 a wrong CRC in an IDAT'                  => $badCrc($gdPng, 'IDAT'),
    'B10 a wrong CRC in a dropped tEXt'          => $badCrc($dressedPng, 'tEXt'),
    'B11 an unknown critical chunk'              => "\x89PNG\r\n\x1A\n" . $ihdr . chunk('CrIt', 'x') . substr($gdPng, 8 + strlen($ihdr)),
    'B12 IHDR not first'                         => "\x89PNG\r\n\x1A\n" . $phys . substr($gdPng, 8),
    'B13 cut before IEND'                        => substr($gdPng, 0, -12),
    'B14 IEND without any IDAT'                  => "\x89PNG\r\n\x1A\n" . $ihdr . chunk('IEND', ''),
    'B15 a chunk length beyond the file'         => "\x89PNG\r\n\x1A\n" . $ihdr . pack('N', 0x00100000) . 'IDAT' . 'short',
];
foreach ($malformed as $label => $bytes) {
    [$outcome, $out] = strip($bytes, 'image/png');
    check($label . ' → Malformed, no target left', $outcome === StripOutcome::Malformed && $out === null, $outcome->value);
}

// ═══════════════════════════════════════════════════════════════════════════════════
echo "C. WebP\n";

function riffChunk(string $fourcc, string $data): string
{
    return $fourcc . pack('V', strlen($data)) . $data . (strlen($data) % 2 === 1 ? "\0" : '');
}

function riff(string $chunks): string
{
    return 'RIFF' . pack('V', 4 + strlen($chunks)) . 'WEBP' . $chunks;
}

/** @return list<array{0:string,1:string}> [fourcc, whole chunk with pad] over $bytes */
function riffChunks(string $bytes): array
{
    $chunks = [];
    $pos    = 0;
    while ($pos + 8 <= strlen($bytes)) {
        $size     = unpack('V', $bytes, $pos + 4)[1];
        $whole    = 8 + $size + ($size & 1);
        $chunks[] = [substr($bytes, $pos, 4), substr($bytes, $pos, $whole)];
        $pos     += $whole;
    }

    return $chunks;
}

function vp8x(int $flags, int $w, int $h): string
{
    return riffChunk('VP8X', chr($flags) . "\0\0\0" . substr(pack('V', $w - 1), 0, 3) . substr(pack('V', $h - 1), 0, 3));
}

$hasWebp = function_exists('imagewebp') && defined('IMG_WEBP_LOSSLESS') && (imagetypes() & IMG_WEBP) !== 0;
if (!$hasWebp) {
    echo "  (WebP checks skipped: this GD has no WebP support — C is unverified on this machine)\n";
} else {
    $gdWebp = encode(picture(40, 30), 'webp');
    $vp8l   = riffChunks(substr($gdWebp, 12));
    check('C0 GD writes a simple lossless WebP (one VP8L chunk)', count($vp8l) === 1 && $vp8l[0][0] === 'VP8L',
        implode(' ', array_map(static fn (array $c): string => $c[0], $vp8l)));
    $vp8lChunk = $vp8l[0][1] ?? '';
    $exifData  = cameraTiff(true, 5);
    if (strlen($exifData) % 2 === 0) {
        $exifData .= "\0"; // an odd size, so the pad byte is exercised
    }
    $iccpChunk = riffChunk('ICCP', $icc);
    $webpSecrets = ['SecretCam', 'GPS-SECRET-MARKER', 'WEBP-XMP-SECRET', 'WEBP-UNKNOWN-SECRET'];
    $dressedWebp = riff(vp8x(0x20 | 0x08 | 0x04, 40, 30) . $iccpChunk . $vp8lChunk
        . riffChunk('EXIF', $exifData)
        . riffChunk('XMP ', '<x:xmpmeta>WEBP-XMP-SECRET</x:xmpmeta>')
        . riffChunk('ZZZZ', 'WEBP-UNKNOWN-SECRET'));
    check('C1 the WebP fixture carries every secret, GD decodes it, the reader finds orientation 5',
        count(leaks($dressedWebp, $webpSecrets)) === count($webpSecrets) && @imagecreatefromstring($dressedWebp) instanceof \GdImage
        && orientationOf($dressedWebp, 'image/webp') === 5);
    [$outcome, $out] = strip($dressedWebp . 'AFTER-RIFF', 'image/webp');
    $out ??= '';
    check('C2 a dressed WebP is Cleaned, no EXIF / XMP / unknown chunk / tail left',
        $outcome === StripOutcome::Cleaned && leaks($out, $webpSecrets) === [] && !str_contains($out, 'AFTER-RIFF'),
        $outcome->value . ' ' . implode(', ', leaks($out, $webpSecrets)));
    $top = riffChunks(substr($out, 12));
    check('C3 the chunks: VP8X, ICCP, VP8L; ICCP and VP8L byte-identical',
        array_map(static fn (array $c): string => $c[0], $top) === ['VP8X', 'ICCP', 'VP8L']
        && ($top[1][1] ?? '') === $iccpChunk && ($top[2][1] ?? '') === $vp8lChunk);
    check('C4 VP8X keeps ICC, the EXIF and XMP flags are cleared, the canvas unchanged',
        ($top[0][1] ?? '') === vp8x(0x20, 40, 30), bin2hex($top[0][1] ?? ''));
    check('C5 the RIFF size is the file length minus 8', unpack('V', $out, 4)[1] === strlen($out) - 8 && substr($out, 0, 4) === 'RIFF');
    $diff = pixelDiff($dressedWebp, $out);
    check('C6 GD decodes the copy to the same size and the same pixels', $diff === '', $diff);

    // Animation: ANMF frames keep only their image sub-chunks, their sizes are rewritten.
    $frame = static fn (string $extra): string => riffChunk('ANMF',
        "\0\0\0" . "\0\0\0" . substr(pack('V', 39), 0, 3) . substr(pack('V', 29), 0, 3) . substr(pack('V', 100), 0, 3) . "\0"
        . $vp8lChunk . $extra);
    $anim     = riffChunk('ANIM', "\0\0\0\0" . pack('v', 0));
    $animated = riff(vp8x(0x02 | 0x08, 40, 30) . $anim
        . $frame(riffChunk('XTRA', 'WEBP-UNKNOWN-SECRET!')) . $frame('') . riffChunk('EXIF', $exifData));
    [$outcome, $out] = strip($animated, 'image/webp');
    $out ??= '';
    $top = riffChunks(substr($out, 12));
    check('C7 an animated WebP is Cleaned: VP8X (animation flag only), ANIM, two ANMF, no EXIF, no frame extra',
        $outcome === StripOutcome::Cleaned
        && array_map(static fn (array $c): string => $c[0], $top) === ['VP8X', 'ANIM', 'ANMF', 'ANMF']
        && ($top[0][1] ?? '') === vp8x(0x02, 40, 30) && ($top[1][1] ?? '') === $anim
        && leaks($out, $webpSecrets) === [], $outcome->value);
    check('C8 each ANMF = its 16-byte header + the VP8L chunk, size field rewritten; the RIFF size right',
        ($top[2][1] ?? '') === $frame('') && ($top[3][1] ?? '') === $frame('') && unpack('V', $out, 4)[1] === strlen($out) - 8);

    $malformed = [
        'C9 the RIFF size beyond the file'        => substr($dressedWebp, 0, -20),
        'C10 the first chunk is no image header'  => riff($iccpChunk . $vp8lChunk),
        'C11 VP8X of 9 bytes'                     => riff('VP8X' . pack('V', 9) . str_repeat("\0", 9) . "\0" . $vp8lChunk),
        'C12 a chunk overrunning the RIFF'        => riff(vp8x(0, 40, 30) . 'VP8L' . pack('V', 0x10000) . 'short'),
        'C13 VP8X without any image chunk'        => riff(vp8x(0x20, 40, 30) . $iccpChunk),
        'C14 RIFF but not WEBP'                   => 'RIFF' . pack('V', 4 + strlen($vp8lChunk)) . 'AVI ' . $vp8lChunk,
    ];
    foreach ($malformed as $label => $bytes) {
        [$outcome, $out] = strip($bytes, 'image/webp');
        check($label . ' → Malformed, no target left', $outcome === StripOutcome::Malformed && $out === null, $outcome->value);
    }
}

// ═══════════════════════════════════════════════════════════════════════════════════
echo "D. GIF\n";

/** GD's GIF split: [header + LSD, global colour table, the first image block (0x2C … terminator)]. */
function gifParts(string $gif): array
{
    $packed = ord($gif[10]);
    $gct    = ($packed & 0x80) !== 0 ? 3 << (($packed & 7) + 1) : 0;
    $pos    = 13 + $gct;
    while ($pos < strlen($gif)) {
        $introducer = ord($gif[$pos]);
        if ($introducer === 0x2C) {
            $start = $pos;
            $local = ord($gif[$pos + 9]);
            $pos  += 10 + (($local & 0x80) !== 0 ? 3 << (($local & 7) + 1) : 0) + 1; // descriptor, table, LZW size
            while (($n = ord($gif[$pos])) !== 0) {
                $pos += 1 + $n;
            }
            return [substr($gif, 0, 13), substr($gif, 13, $gct), substr($gif, $start, $pos + 1 - $start)];
        }
        if ($introducer === 0x21) {
            $pos += 2;
            while (($n = ord($gif[$pos])) !== 0) {
                $pos += 1 + $n;
            }
            $pos++;
            continue;
        }
        break;
    }

    return ['', '', ''];
}

function subBlocks(string $data): string
{
    $out = '';
    foreach (str_split($data, 255) as $piece) {
        $out .= chr(strlen($piece)) . $piece;
    }

    return $out . "\0";
}

function palettePicture(int $w, int $h, int $seed): \GdImage
{
    $im     = imagecreate($w, $h);
    $colors = [];
    for ($i = 0; $i < 6; $i++) {
        $colors[] = imagecolorallocate($im, (40 * $i + $seed * 70) % 256, (90 + 30 * $i) % 256, (200 - 25 * $i + $seed) % 256);
    }
    for ($i = 0; $i < 12; $i++) {
        imagefilledrectangle($im, ($i * 7 + $seed * 3) % $w, ($i * 5) % $h, ($i * 7 + $seed * 3) % $w + 9, ($i * 5) % $h + 6, $colors[$i % 6]);
    }

    return $im;
}

[$lsd1, $gct1, $image1] = gifParts(encode(palettePicture(40, 30, 1), 'gif'));
[$lsd2, $gct2, $image2] = gifParts(encode(palettePicture(40, 30, 2), 'gif'));
// Frame 2 carries GIF 2's palette as a LOCAL colour table.
$sizeBits = ord($lsd2[10]) & 0x07;
$image2   = substr($image2, 0, 9) . chr((ord($image2[9]) & 0x40) | 0x80 | $sizeBits) . $gct2 . substr($image2, 10);
$header   = 'GIF89a' . substr($lsd1, 6);
$netscape = "\x21\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00";
$gifIcc   = "\x21\xFF\x0BICCRGBG1012" . subBlocks($icc);
$gce      = "\x21\xF9\x04\x04\x0A\x00\x00\x00";
$xmpTrailer = "\x01" . implode('', array_map('chr', range(0xFF, 0x00))) . "\x00";
$gifSecrets = ['GIF-COMMENT-SECRET', 'GIF-XMP-SECRET', 'PLAIN-SECRET', 'APPEXT-SECRET', 'AFTER-TRAILER-SECRET', 'XMP DataXMP'];
$dressedGif = $header . $gct1 . $netscape
    . "\x21\xFE" . subBlocks('GIF-COMMENT-SECRET')
    . "\x21\xFF\x0BXMP DataXMP" . '<x:xmpmeta>GIF-XMP-SECRET</x:xmpmeta>' . $xmpTrailer
    . $gifIcc
    . "\x21\x01" . "\x0C" . str_repeat("\x00", 12) . subBlocks('PLAIN-SECRET')
    . $gce . $image1
    . "\x21\xFF\x0BSECRETAP1.0" . subBlocks('APPEXT-SECRET')
    . $gce . $image2
    . "\x3B" . 'AFTER-TRAILER-SECRET';
check('D0 the GIF fixture: two frames found, every secret in it, GD decodes it',
    $image1 !== '' && $image2 !== '' && count(leaks($dressedGif, $gifSecrets)) === count($gifSecrets)
    && @imagecreatefromstring($dressedGif) instanceof \GdImage);
[$outcome, $out] = strip($dressedGif, 'image/gif');
$out ??= '';
check('D1 a dressed GIF is Cleaned, no comment / XMP / plain text / unknown application / tail left',
    $outcome === StripOutcome::Cleaned && leaks($out, $gifSecrets) === [], $outcome->value . ' ' . implode(', ', leaks($out, $gifSecrets)));
check('D2 exactly kept: header, LSD, GCT, NETSCAPE2.0, ICCRGBG1012, GCE + frame 1, GCE + frame 2 (local table), trailer',
    $out === $header . $gct1 . $netscape . $gifIcc . $gce . $image1 . $gce . $image2 . "\x3B");
$diff = pixelDiff($dressedGif, $out);
check('D3 GD decodes the copy (first frame) to the same size and the same colours', $diff === '', $diff);
$malformed = [
    'D4 no GIF header'                    => 'GIF90a' . substr($dressedGif, 6),
    'D5 cut before the trailer'           => substr($dressedGif, 0, strpos($dressedGif, "\x3BAFTER")),
    'D6 an unknown block introducer'      => $header . $gct1 . "\x99" . $image1 . "\x3B",
    'D7 a trailer without any image'      => $header . $gct1 . $netscape . "\x3B",
];
foreach ($malformed as $label => $bytes) {
    [$outcome, $out] = strip($bytes, 'image/gif');
    check($label . ' → Malformed, no target left', $outcome === StripOutcome::Malformed && $out === null, $outcome->value);
}

// ═══════════════════════════════════════════════════════════════════════════════════
echo "E. BMP and ICO — copied as they are\n";

$bmp = encode(picture(20, 10), 'bmp');
[$outcome, $out] = strip($bmp, 'image/bmp');
check('E1 a BMP is Cleaned as a byte-identical copy', $outcome === StripOutcome::Cleaned && $out === $bmp, $outcome->value);
$icoPng = encode(picture(16, 16, true), 'png');
$ico    = "\x00\x00\x01\x00\x01\x00" . "\x10\x10\x00\x00\x01\x00\x20\x00" . pack('V', strlen($icoPng)) . pack('V', 22) . $icoPng;
foreach (['image/x-icon', 'image/vnd.microsoft.icon'] as $mime) {
    [$outcome, $out] = strip($ico, $mime);
    check("E2 an ICO as {$mime} is Cleaned as a byte-identical copy", $outcome === StripOutcome::Cleaned && $out === $ico, $outcome->value);
}
[$outcome, $out] = strip('XX' . substr($bmp, 2), 'image/bmp');
check('E3 a «BMP» without the BM magic → Malformed, no target left', $outcome === StripOutcome::Malformed && $out === null, $outcome->value);

// ═══════════════════════════════════════════════════════════════════════════════════
echo "F. Unsupported types and the contract\n";

$supported = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/bmp', 'image/x-icon', 'image/vnd.microsoft.icon', 'IMAGE/JPEG; charset=binary'];
check('F1 supports() names the seven types (case and parameters ignored)',
    array_filter($supported, static fn (string $m): bool => !$stripper->supports($m)) === []);
foreach (['image/heic', 'image/avif', 'image/tiff', 'image/svg+xml', 'application/pdf', ''] as $mime) {
    [$outcome, $out] = strip($gdJpeg, $mime);
    check("F2 '{$mime}': supports() false, Unsupported, the target removed",
        !$stripper->supports($mime) && $outcome === StripOutcome::Unsupported && $out === null, $outcome->value);
}
$same = "{$tmp}/same.jpg";
file_put_contents($same, $gdJpeg);
check('F3 source = target is refused (InvalidArgumentException), the file untouched',
    thrown(static fn () => $stripper->strip($same, $same, 'image/jpeg')) === InvalidArgumentException::class
    && file_get_contents($same) === $gdJpeg);
check('F4 a missing source throws RuntimeException and leaves no target',
    thrown(static fn () => $stripper->strip("{$tmp}/missing.jpg", "{$tmp}/missing-target", 'image/jpeg')) === RuntimeException::class
    && !file_exists("{$tmp}/missing-target"));
check('F5 StripOutcome values', StripOutcome::Cleaned->value === 'cleaned' && StripOutcome::Unsupported->value === 'unsupported'
    && StripOutcome::Malformed->value === 'malformed');

// ═══════════════════════════════════════════════════════════════════════════════════
echo "G. ExifOrientation::read\n";

foreach (['II' => true, 'MM' => false] as $name => $le) {
    $read = [];
    foreach (range(1, 8) as $o) {
        $read[] = orientationOf(dressedJpeg($gdJpeg, $le, $o, $thumbnail, $iccSegs, $adobe), 'image/jpeg');
    }
    check("G1 JPEG {$name}: 1..8 read back from a camera-like EXIF", $read === range(1, 8), implode(',', $read));
}
$xmpFirst = "\xFF\xD8" . seg(0xE1, "http://ns.adobe.com/xap/1.0/\0<x/>") . seg(0xE1, "Exif\0\0" . cameraTiff(false, 7)) . $rest;
check('G2 JPEG: an XMP APP1 before the EXIF APP1 does not hide it', orientationOf($xmpFirst, 'image/jpeg') === 7);
check('G3 JPEG without EXIF → 1', orientationOf($gdJpeg, 'image/jpeg') === 1);
$withTiff = static fn (string $tiff): string => "\xFF\xD8" . seg(0xE1, "Exif\0\0" . $tiff) . $rest;
$doubts = [
    'G4 value 0'                         => tiffWith([[0x0112, 3, 1, p16(0, true)]], true),
    'G5 value 9'                         => tiffWith([[0x0112, 3, 1, p16(9, true)]], true),
    'G6 type LONG instead of SHORT'      => tiffWith([[0x0112, 4, 1, p32(6, true)]], true),
    'G7 count 2'                         => tiffWith([[0x0112, 3, 2, p16(6, true) . p16(6, true)]], true),
    'G8 the tag twice'                   => tiffWith([[0x0112, 3, 1, p16(6, true)], [0x0112, 3, 1, p16(3, true)]], true),
    'G9 an IFD running past the block'   => substr(tiffWith([[0x010F, 2, 4, "abc\0"], [0x0112, 3, 1, p16(6, true)]], true), 0, 20),
    'G10 a wrong TIFF magic'             => "II\x2B\x00" . substr(tiffWith([[0x0112, 3, 1, p16(6, true)]], true), 4),
    'G11 IFD offset beyond the block'    => "II\x2A\x00" . p32(4000, true) . substr(tiffWith([[0x0112, 3, 1, p16(6, true)]], true), 8),
];
foreach ($doubts as $label => $tiff) {
    check($label . ' → 1', orientationOf($withTiff($tiff), 'image/jpeg') === 1);
}
check('G12 a truncated JPEG head → 1', orientationOf(substr($withTiff(cameraTiff(true, 6)), 0, 30), 'image/jpeg') === 1);
check('G13 control: the same TIFF builder with a good value reads 6',
    orientationOf($withTiff(tiffWith([[0x0112, 3, 1, p16(6, true)]], true)), 'image/jpeg') === 6);

$pngWith = static fn (string $exifChunk, bool $afterData): string => "\x89PNG\r\n\x1A\n" . $ihdr
    . ($afterData ? '' : $exifChunk) . implode('', array_map(static fn (array $c): string => $c[1], $idats))
    . ($afterData ? $exifChunk : '') . chunk('IEND', '');
check('G14 PNG eXIf before IDAT → 3', orientationOf($pngWith(chunk('eXIf', cameraTiff(false, 3)), false), 'image/png') === 3);
check('G15 PNG eXIf with an «Exif\0\0» prefix → 4', orientationOf($pngWith(chunk('eXIf', "Exif\0\0" . cameraTiff(true, 4)), false), 'image/png') === 4);
check('G16 PNG eXIf after IDAT is not read (head only) → 1', orientationOf($pngWith(chunk('eXIf', cameraTiff(false, 3)), true), 'image/png') === 1);
$brokenExif = chunk('eXIf', cameraTiff(false, 3));
$brokenExif = substr($brokenExif, 0, -1) . chr(ord($brokenExif[strlen($brokenExif) - 1]) ^ 0x01);
check('G17 PNG eXIf with a wrong CRC → 1', orientationOf($pngWith($brokenExif, false), 'image/png') === 1);
if ($hasWebp) {
    check('G18 WebP EXIF chunk with an «Exif\0\0» prefix → 2',
        orientationOf(riff(vp8x(0x08, 40, 30) . $vp8lChunk . riffChunk('EXIF', "Exif\0\0" . cameraTiff(false, 2))), 'image/webp') === 2);
}
check('G19 GIF, TIFF and an unknown type → 1',
    orientationOf($dressedGif, 'image/gif') === 1 && orientationOf($gdJpeg, 'image/tiff') === 1 && orientationOf($gdJpeg, '') === 1);
check('G20 a missing file → 1', ExifOrientation::read("{$tmp}/does-not-exist.jpg", 'image/jpeg') === 1);
check('G21 the mime is read case-insensitively', orientationOf(dressedJpeg($gdJpeg, true, 5, '', $iccSegs, $adobe), 'IMAGE/JPEG') === 5);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
