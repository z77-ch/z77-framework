<?php

/**
 * The MP4 header probe for display videos (documents.md DMS-VIDEO-TYPE-001, build plan stage 2).
 * Every file is written by this script, box by box; there is no real camera or encoder file here.
 *
 *   A. an accepted file: size, duration, codec, profile, sound, hints; both versions of the headers;
 *   B. the order of the boxes: `moov` first and last, 64-bit lengths, a file above 4 GB (sparse), a
 *      32-bit PHP;
 *   C. turn and shown size: track and movie matrix, mirrored / scaled, pixel aspect, no size;
 *   D. codec and profile: what passes, what is refused, and the German line for the person;
 *   E. tracks: disabled, never enabled, two, none, encrypted, other sound;
 *   F. the container: not MP4, QuickTime, compressed, without a header, fragmented, cut off at
 *      every byte;
 *   G. hostile lengths and box bombs: each limit of the plan, with time and memory measured;
 *   H. random damage: no error, no exception, no warning.
 *
 * Run: php tests/dms-mp4-probe.php
 */

$repo = str_replace('\\', '/', dirname(__DIR__));
if (!is_file($repo . '/vendor/autoload.php')) {
    fwrite(STDERR, "dms-mp4-probe: vendor/autoload.php missing — run `composer install` in the monorepo root first.\n");
    exit(2);
}
require $repo . '/vendor/autoload.php';

use Z77\Module\Dms\Videos\Mp4Probe;
use Z77\Module\Dms\Videos\VideoHint;
use Z77\Module\Dms\Videos\VideoInfo;
use Z77\Module\Dms\Videos\VideoRefusal;

$pass = 0;
$fail = 0;
function check(string $label, bool $ok, string $got = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}" . ($got !== '' ? " — {$got}" : '') . "\n"; }
}

/** What a probe said, for a failed line. */
function said(VideoInfo $info): string
{
    return $info->isAccepted()
        ? "accepted {$info->width}x{$info->height} turn {$info->rotation} hints " . implode(',', array_map(static fn ($h) => $h->value, $info->hints))
        : "{$info->refusal->value}: {$info->detail}";
}

$root = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-mp4probe-' . getmypid();
@mkdir($root, 0777, true);
register_shutdown_function(static function () use ($root): void {
    foreach (glob($root . '/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($root);
});
// A warning inside the probe is a finding, not noise.
$warnings = [];
set_error_handler(static function (int $no, string $text) use (&$warnings): bool {
    if (error_reporting() & $no) {
        $warnings[] = $text;
    }
    return true;
});

function probe(string $bytes): VideoInfo
{
    global $root;
    file_put_contents($root . '/probe.mp4', $bytes);

    return Mp4Probe::probe($root . '/probe.mp4');
}

function refuses(string $label, string $bytes, VideoRefusal $reason): void
{
    $info = probe($bytes);
    check($label, $info->refusal === $reason, said($info));
}

// ── the box writer ───────────────────────────────────────────────────────────────
function box(string $type, string $content): string
{
    return pack('N', 8 + strlen($content)) . $type . $content;
}

function longBox(string $type, string $content): string
{
    return pack('N', 1) . $type . pack('J', 16 + strlen($content)) . $content;
}

/** a, b, c, d of a matrix, in units of 1.0. */
function matrix(float $a, float $b, float $c, float $d): string
{
    $cell = static fn (float $v): int => ((int) round($v * 65536)) & 0xFFFFFFFF;

    return pack('N9', $cell($a), $cell($b), 0, $cell($c), $cell($d), 0, 0, 0, 0x40000000);
}

const TURNS = [0 => [1, 0, 0, 1], 90 => [0, 1, -1, 0], 180 => [-1, 0, 0, -1], 270 => [0, -1, 1, 0]];

function mvhd(array $o = []): string
{
    $o += ['version' => 0, 'scale' => 1000, 'duration' => 12500, 'movieMatrix' => matrix(1, 0, 0, 1)];
    $times = $o['version'] === 1 ? pack('JJNJ', 0, 0, $o['scale'], $o['duration']) : pack('NNNN', 0, 0, $o['scale'], $o['duration']);

    return box('mvhd', chr($o['version']) . "\0\0\0" . $times . pack('Nnn', 0x10000, 0x100, 0) . str_repeat("\0", 8)
        . $o['movieMatrix'] . str_repeat("\0", 24) . pack('N', 3));
}

function tkhd(array $o = []): string
{
    $o += ['version' => 0, 'enabled' => true, 'matrix' => matrix(1, 0, 0, 1), 'w' => 1920, 'h' => 1080];
    $times = $o['version'] === 1 ? pack('JJNNJ', 0, 0, 1, 0, 12500) : pack('NNNNN', 0, 0, 1, 0, 12500);

    return box('tkhd', chr($o['version']) . "\0\0" . chr($o['enabled'] ? 7 : 6) . $times . str_repeat("\0", 16)
        . $o['matrix'] . pack('NN', (int) round($o['w'] * 65536), (int) round($o['h'] * 65536)));
}

function hdlr(string $kind): string
{
    return box('hdlr', pack('NN', 0, 0) . $kind . str_repeat("\0", 12) . "handler\0");
}

function avcC(int $profile = 100, int $level = 40, string $rest = "\xFF\xE1\x00\x00\x00"): string
{
    return box('avcC', "\x01" . chr($profile) . "\x00" . chr($level) . $rest);
}

function videoEntry(string $type = 'avc1', int $w = 1920, int $h = 1080, ?string $inner = null): string
{
    return box($type, str_repeat("\0", 6) . pack('n', 1) . str_repeat("\0", 16) . pack('nn', $w, $h)
        . pack('NNNn', 0x480000, 0x480000, 0, 1) . str_repeat("\0", 32) . pack('nn', 24, 0xFFFF) . ($inner ?? avcC()));
}

function stsd(array $entries, ?int $count = null): string
{
    return box('stsd', pack('NN', 0, $count ?? count($entries)) . implode('', $entries));
}

function trak(string $kind, string $tkhd, string $stsd): string
{
    return box('trak', $tkhd . box('mdia', box('mdhd', str_repeat("\0", 24)) . hdlr($kind)
        . box('minf', box('vmhd', str_repeat("\0", 12)) . box('stbl', $stsd . box('stts', str_repeat("\0", 8))))));
}

function video(array $o = [], ?string $entry = null): string
{
    return trak('vide', tkhd($o), stsd([$entry ?? videoEntry()]));
}

function sound(string $codec = 'mp4a', bool $enabled = true): string
{
    return trak('soun', tkhd(['w' => 0, 'h' => 0, 'enabled' => $enabled]), stsd([box($codec, str_repeat("\0", 28))]));
}

function ftyp(string $brand = 'isom'): string
{
    return box('ftyp', $brand . pack('N', 512) . 'isomavc1');
}

function moov(string $tracks, array $mvhd = [], string $more = ''): string
{
    return box('moov', mvhd($mvhd) . $tracks . $more);
}

function mp4(string $tracks, array $mvhd = [], string $more = ''): string
{
    return ftyp() . moov($tracks, $mvhd, $more) . box('mdat', str_repeat('x', 500));
}

echo "A. An accepted file\n";
$info = probe(mp4(video() . sound()));
check('A. H.264 High with sound: accepted, no hint, no line for the person', $info->isAccepted() && $info->hints === [] && $info->message() === '', said($info));
check('A. … 1920 × 1080, stored alike, not turned', [$info->width, $info->height, $info->codedWidth, $info->codedHeight, $info->rotation] === [1920, 1080, 1920, 1080, 0], said($info));
check('A. … 12.5 s, avc1, profile 100, level 40', $info->duration === 12.5 && $info->codec === 'avc1' && $info->codecName() === 'H.264' && $info->profile === 100 && $info->level === 40);
$info = probe(mp4(video(['version' => 1]), ['version' => 1, 'duration' => 5_000_000_000]));
check('A. version 1 of mvhd and tkhd (64-bit times): size and a duration above 32 bit', $info->isAccepted() && $info->width === 1920 && $info->height === 1080 && $info->duration === 5_000_000.0, said($info));
check('A. a duration of 0 or «unknown» (all ones) is null, in both versions',
    probe(mp4(video(), ['duration' => 0]))->duration === null
    && probe(mp4(video(), ['duration' => 0xFFFFFFFF]))->duration === null
    && probe(mp4(video(), ['version' => 1, 'duration' => -1]))->duration === null);
check('A. a brand nobody knows (cameras invent their own) passes', probe(ftyp('MSNV') . moov(video()) . box('mdat', 'x'))->isAccepted());
check('A. no sound track is fine', probe(mp4(video()))->hints === []);

echo "B. Order of the boxes and large files\n";
$info = probe(ftyp() . box('free', '') . box('mdat', str_repeat('x', 500)) . moov(video()));
check('B. moov behind the picture data: accepted with the hint', $info->isAccepted() && $info->hints === [VideoHint::HeaderAtEnd], said($info));
check('B. 64-bit lengths, at the top and inside moov', probe(ftyp() . longBox('moov', mvhd() . longBox('trak', substr(video(), 8))) . longBox('mdat', 'xyz'))->isAccepted());
check('B. a last box of length 0 («to the end») at the top level', probe(ftyp() . moov(video()) . pack('N', 0) . 'mdat' . 'xyz')->isAccepted());

$sparse = $root . '/sparse.mp4';
file_put_contents($sparse, '');
$holes = true;
if (PHP_OS_FAMILY === 'Windows') { // without the flag a seek past the end writes real zeros
    $process = proc_open(['fsutil', 'sparse', 'setflag', str_replace('/', '\\', $sparse)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $holes   = is_resource($process) && proc_close($process) === 0;
}
if (!$holes) {
    echo "  ...  cannot make a sparse file here (fsutil refused): the file above 4 GB is NOT tested\n";
} else {
    $data   = 5 * 1024 ** 3;
    $handle = fopen($sparse, 'r+b');
    fwrite($handle, ftyp() . pack('N', 1) . 'mdat' . pack('J', 16 + $data));
    fseek($handle, $data, SEEK_CUR);
    fwrite($handle, moov(video()));
    fclose($handle);
    clearstatcache();
    $start = microtime(true);
    $info  = Mp4Probe::probe($sparse);
    $took  = microtime(true) - $start;
    check('B. a file of 5 GB with moov at its end: accepted', filesize($sparse) > $data && $info->isAccepted() && $info->hasHint(VideoHint::HeaderAtEnd), said($info));
    check('B. … by seeking, in under a second', $took < 1.0, sprintf('%.2f s', $took));
    $info = Mp4Probe::probe($sparse, 4);
    check('B. … on a 32-bit PHP refused with that reason', $info->refusal === VideoRefusal::Platform && str_contains($info->message(), '2 GB'), said($info));
}
file_put_contents($root . '/small.mp4', mp4(video()));
check('B. a small file passes on a 32-bit PHP', Mp4Probe::probe($root . '/small.mp4', 4)->isAccepted());

echo "C. Turn and shown size\n";
foreach (TURNS as $turn => $cells) {
    $info = probe(mp4(video(['matrix' => matrix(...$cells)])));
    $want = $turn % 180 === 0 ? [1920, 1080] : [1080, 1920];
    check("C. track turned by {$turn}°: shown " . implode(' × ', $want) . ', stored 1920 × 1080, not anamorphic',
        $info->rotation === $turn && [$info->width, $info->height] === $want && $info->codedWidth === 1920 && $info->hints === [], said($info));
}
$info = probe(mp4(video(), ['movieMatrix' => matrix(...TURNS[90])]));
check('C. the turn may stand in the movie header instead', $info->rotation === 90 && $info->width === 1080, said($info));
$info = probe(mp4(video(['matrix' => matrix(...TURNS[270])]), ['movieMatrix' => matrix(...TURNS[90])]));
check('C. … both add up (270° + 90° = upright)', $info->rotation === 0 && $info->width === 1920, said($info));
refuses('C. mirrored: refused', mp4(video(['matrix' => matrix(-1, 0, 0, 1)])), VideoRefusal::Matrix);
refuses('C. turned by 45°: refused', mp4(video(['matrix' => matrix(0.7071, 0.7071, -0.7071, 0.7071)])), VideoRefusal::Matrix);
refuses('C. scaled by 2: refused', mp4(video(['matrix' => matrix(2, 0, 0, 2)])), VideoRefusal::Matrix);
refuses('C. an empty matrix: refused', mp4(video(['matrix' => str_repeat("\0", 36)])), VideoRefusal::Matrix);
refuses('C. a mirrored movie matrix: refused', mp4(video(), ['movieMatrix' => matrix(1, 0, 0, -1)]), VideoRefusal::Matrix);
$info = probe(mp4(video([], videoEntry('avc1', 1440, 1080))));
check('C. non-square pixels: passes by its shown size, with the hint', $info->width === 1920 && $info->codedWidth === 1440 && $info->hints === [VideoHint::Anamorphic], said($info));
check('C. … the line names both sizes', $info->hintMessage(VideoHint::Anamorphic) === 'anamorph: 1440 × 1080 gespeichert, 1920 × 1080 gezeigt', $info->hintMessage(VideoHint::Anamorphic));
$info = probe(mp4(video(['matrix' => matrix(...TURNS[90])], videoEntry('avc1', 1440, 1080))));
check('C. … turned: shown 1080 × 1920, the line compares in one direction', $info->width === 1080 && $info->height === 1920
    && $info->hintMessage(VideoHint::Anamorphic) === 'anamorph: 1440 × 1080 gespeichert, 1920 × 1080 gezeigt', said($info));
check('C. 2 px difference is no anamorphic file, 3 px is', probe(mp4(video(['w' => 1918])))->hints === [] && probe(mp4(video(['w' => 1917])))->hints === [VideoHint::Anamorphic]);
check('C. a broken size is rounded (1919.6 → 1920)', probe(mp4(video(['w' => 1919.6])))->width === 1920);
$info = probe(mp4(video(['w' => 0, 'h' => 0])));
check('C. no size in tkhd: the sample entry\'s', $info->width === 1920 && $info->height === 1080 && $info->hints === [], said($info));
refuses('C. no size anywhere: refused', mp4(video(['w' => 0, 'h' => 0], videoEntry('avc1', 0, 0))), VideoRefusal::NoDimensions);

echo "D. Codec and profile\n";
foreach ([66 => 'Baseline', 77 => 'Main', 88 => 'Extended', 100 => 'High'] as $profile => $name) {
    $info = probe(mp4(video([], videoEntry('avc1', 1920, 1080, avcC($profile)))));
    check("D. {$name} ({$profile}) passes", $info->isAccepted() && $info->profile === $profile, said($info));
}
check('D. avc3 passes', probe(mp4(video([], videoEntry('avc3'))))->codec === 'avc3');
foreach ([110 => 'High 10', 122 => 'High 4:2:2', 244 => 'High 4:4:4'] as $profile => $name) {
    $info = probe(mp4(video([], videoEntry('avc1', 1920, 1080, avcC($profile)))));
    check("D. {$name} ({$profile}) refused, the number in the line", $info->refusal === VideoRefusal::CodecProfile && $info->profile === $profile && str_contains($info->message(), (string) $profile), said($info));
}
foreach (['hvc1' => 'HEVC', 'hev1' => 'HEVC', 'dvh1' => 'Dolby Vision', 'av01' => 'AV1', 'vp09' => 'VP9', 'mp4v' => 'MPEG-4', 'zz99' => 'zz99'] as $codec => $name) {
    $info = probe(mp4(video([], videoEntry($codec, 1920, 1080, ''))));
    check("D. {$codec} refused, the line names «{$name}» and asks for H.264", $info->refusal === VideoRefusal::Codec && $info->codec === $codec
        && str_contains($info->message(), $name) && str_contains($info->message(), 'mit H.264 exportieren'), said($info) . ' ' . $info->message());
}
$info = probe(mp4(video([], videoEntry("<\"\xFF\x00", 1920, 1080, ''))));
check('D. a codec name of raw bytes comes out printable', $info->refusal === VideoRefusal::Codec && $info->codec === '????', $info->codec);
refuses('D. a second sample entry in HEVC: refused', mp4(trak('vide', tkhd(), stsd([videoEntry(), videoEntry('hvc1')]))), VideoRefusal::Codec);
refuses('D. avc1 without avcC: refused', mp4(video([], videoEntry('avc1', 1920, 1080, ''))), VideoRefusal::Malformed);
refuses('D. avcC twice: refused', mp4(video([], videoEntry('avc1', 1920, 1080, avcC() . avcC(110)))), VideoRefusal::Malformed);
refuses('D. avcC of an unknown version: refused', mp4(video([], videoEntry('avc1', 1920, 1080, box('avcC', "\x02\x64\x00\x28\xFF\xE1\x00")))), VideoRefusal::Malformed);
check('D. avcC without the optional chroma / depth bytes, and with other boxes around it, passes',
    probe(mp4(video([], videoEntry('avc1', 1920, 1080, box('pasp', pack('NN', 1, 1)) . avcC(100, 40, "\xFF\xE1\x00") . box('btrt', str_repeat("\0", 12))))))->isAccepted());
check('D. a list closed with four zero bytes (QuickTime habit) passes', probe(mp4(video([], videoEntry('avc1', 1920, 1080, avcC() . "\0\0\0\0"))))->isAccepted());

echo "E. Tracks\n";
$cover = video(['enabled' => false, 'w' => 300, 'h' => 300, 'matrix' => matrix(3, 0, 0, 3)], videoEntry('jpeg', 300, 300, ''));
$info  = probe(mp4($cover . video()));
check('E. a disabled picture track (a cover) is ignored, whatever it holds', $info->isAccepted() && $info->width === 1920, said($info));
check('E. no track carries the enabled flag: the one picture track counts', probe(mp4(video(['enabled' => false]) . sound('mp4a', false)))->isAccepted());
refuses('E. … two of them: refused', mp4(video(['enabled' => false]) . video(['enabled' => false])), VideoRefusal::SeveralVideoTracks);
refuses('E. two enabled picture tracks: refused', mp4(video() . video()), VideoRefusal::SeveralVideoTracks);
refuses('E. only the sound is enabled: refused', mp4(video(['enabled' => false]) . sound()), VideoRefusal::NoVideoTrack);
refuses('E. sound only: refused', mp4(sound()), VideoRefusal::NoVideoTrack);
refuses('E. no track at all: refused', mp4(''), VideoRefusal::NoVideoTrack);
refuses('E. an encrypted picture track: refused', mp4(video([], videoEntry('encv'))), VideoRefusal::Encrypted);
check('E. other sound (ac-3) is a hint, no refusal', probe(mp4(video() . sound('ac-3')))->hints === [VideoHint::Sound]);
check('E. a track of another kind (time code) is skipped', probe(mp4(video() . trak('tmcd', tkhd(['w' => 0, 'h' => 0]), '')))->isAccepted());

echo "F. The container\n";
refuses('F. an empty file', '', VideoRefusal::NotMp4);
refuses('F. a text', 'This is no video, only a text with some length.', VideoRefusal::NotMp4);
refuses('F. WebM', "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01" . str_repeat("\x42", 200), VideoRefusal::NotMp4);
refuses('F. AVI, renamed', 'RIFF' . pack('V', 200) . 'AVI LIST' . str_repeat("\x01", 200), VideoRefusal::NotMp4);
refuses('F. a file of zeros', str_repeat("\0", 4096), VideoRefusal::NotMp4);
refuses('F. boxes without ftyp (old QuickTime)', moov(video()) . box('mdat', 'x'), VideoRefusal::NotMp4);
refuses('F. the brand «qt  »', ftyp('qt  ') . moov(video()) . box('mdat', 'x'), VideoRefusal::QuickTime);
refuses('F. a compressed header (cmov)', ftyp() . box('moov', box('cmov', str_repeat('x', 40))) . box('mdat', 'x'), VideoRefusal::CompressedHeader);
refuses('F. no moov', ftyp() . box('mdat', 'xyz'), VideoRefusal::NoHeader);
refuses('F. two moov', ftyp() . moov(video()) . moov(video()), VideoRefusal::Malformed);
refuses('F. two ftyp', ftyp() . mp4(video()), VideoRefusal::Malformed);
$info = Mp4Probe::probe($root . '/not-there.mp4');
check('F. a missing file and a directory: refused, no exception', $info->refusal === VideoRefusal::Unreadable && Mp4Probe::probe($root)->refusal === VideoRefusal::Unreadable, said($info));
$info = probe(ftyp() . moov(video(), ['duration' => 0], box('mvex', box('trex', str_repeat("\0", 24)))) . box('moof', str_repeat("\0", 16)) . box('mdat', 'x'));
check('F. a fragmented MP4: accepted with the hint, no duration', $info->isAccepted() && $info->hints === [VideoHint::Fragmented] && $info->duration === null, said($info));
foreach (['moov first' => mp4(video()), 'moov last' => ftyp() . box('mdat', str_repeat('x', 100)) . moov(video())] as $name => $whole) {
    $passed = [];
    for ($cut = 0; $cut < strlen($whole); $cut++) {
        if (probe(substr($whole, 0, $cut))->isAccepted()) {
            $passed[] = $cut;
        }
    }
    // Cut exactly before mdat the rest is a whole container; it holds no picture data (not checked).
    $between = $name === 'moov first' ? [strlen(ftyp() . moov(video()))] : [];
    check("F. {$name}, cut off at each of " . strlen($whole) . ' places: refused' . ($between !== [] ? ', except exactly between moov and mdat' : ''), $passed === $between, implode(',', $passed));
}
refuses('F. … cut inside the picture data: named as incomplete', substr(mp4(video()), 0, -1), VideoRefusal::Truncated);
$silent = array_filter(VideoRefusal::cases(), static fn (VideoRefusal $r): bool => VideoInfo::refused($r, 'x', 'hvc1')->message() === '');
check('F. every reason has a line for the person', $silent === []);

echo "G. Hostile lengths and box bombs\n";
foreach ([2, 7] as $length) {
    refuses("G. a length of {$length}, below the header, at the top: refused, no endless loop", ftyp() . pack('N', $length) . 'free' . moov(video()), VideoRefusal::Malformed);
    refuses("G. … of {$length} inside moov", mp4(video(), [], pack('N', $length) . 'free'), VideoRefusal::Malformed);
}
foreach ([0, 8, 15] as $length) {
    refuses("G. a 64-bit length of {$length}, below its header of 16", ftyp() . pack('N', 1) . 'free' . pack('J', $length) . moov(video()), VideoRefusal::Malformed);
}
refuses('G. a length past the end of the file', ftyp() . moov(video()) . pack('N', 5000) . 'mdat' . 'x', VideoRefusal::Truncated);
refuses('G. a 64-bit length above 2^63', ftyp() . moov(video()) . pack('N', 1) . 'mdat' . "\xFF\xFF\xFF\xFF\xFF\xFF\xFF\xFF" . 'x', VideoRefusal::Truncated);
refuses('G. a 64-bit length of 2^63 - 1 (would overflow an addition)', ftyp() . moov(video()) . pack('N', 1) . 'mdat' . pack('J', PHP_INT_MAX) . 'x', VideoRefusal::Truncated);
refuses('G. a length past the end of its parent, still inside the file', mp4(video(), [], pack('N', 100) . 'free'), VideoRefusal::Malformed);
refuses('G. length 0 inside moov («to the end» is for the top level only)', mp4(video(), [], pack('N', 0) . 'free'), VideoRefusal::Malformed);
refuses('G. two tkhd in a track', mp4(trak('vide', tkhd() . tkhd(['w' => 10]), stsd([videoEntry()]))), VideoRefusal::Malformed);

$empty = box('free', '');
check('G. 9 900 empty boxes still pass', probe(ftyp() . str_repeat($empty, 9_900) . moov(video()))->isAccepted());
memory_reset_peak_usage();
$start = microtime(true);
refuses('G. 10 001 empty boxes at the top: refused', ftyp() . str_repeat($empty, 10_001) . moov(video()), VideoRefusal::TooComplex);
refuses('G. … spread over the file (5 000 at the top, 5 001 in moov): one count for all', ftyp() . str_repeat($empty, 5_000) . moov(video(), [], str_repeat($empty, 5_001)), VideoRefusal::TooComplex);
refuses('G. … inside a sample entry', mp4(video([], videoEntry('avc1', 1920, 1080, str_repeat($empty, 10_001) . avcC()))), VideoRefusal::TooComplex);
refuses('G. 3 000 tracks: refused', mp4(str_repeat(video(), 3_000)), VideoRefusal::TooComplex);
check('G. … the four bombs together in under 5 s', microtime(true) - $start < 5.0, sprintf('%.2f s', microtime(true) - $start));

$nest = '';
for ($depth = 0; $depth < 3_000; $depth++) {
    $nest = box('trak', $nest);
}
refuses('G. 3 000 tracks inside each other: only the outermost is looked at', mp4(video(), [], $nest), VideoRefusal::Malformed);
$nest = str_replace('trak', 'udta', $nest);
check('G. … the same nesting under a name the probe does not know is one box, skipped', probe(mp4(video(), [], $nest))->isAccepted());

$big = str_repeat("\0", 1024 * 1024);
refuses('G. an mvhd above 1 MB', ftyp() . box('moov', box('mvhd', substr(mvhd(), 8) . $big) . video()) . box('mdat', 'x'), VideoRefusal::TooComplex);
refuses('G. a tkhd above 1 MB', mp4(trak('vide', box('tkhd', substr(tkhd(), 8) . $big), stsd([videoEntry()]))), VideoRefusal::TooComplex);
refuses('G. an avcC above 1 MB', mp4(video([], videoEntry('avc1', 1920, 1080, avcC(100, 40, $big)))), VideoRefusal::TooComplex);
refuses('G. an ftyp above 1 MB', box('ftyp', 'isom' . $big) . moov(video()), VideoRefusal::TooComplex);
$tables = box('trak', tkhd() . box('mdia', hdlr('vide') . box('minf', box('stbl', stsd([videoEntry()]) . box('stsz', str_repeat($big, 24))))));
$whole  = mp4($tables);
file_put_contents($root . '/tables.mp4', $whole);
unset($whole, $tables);
gc_collect_cycles();
memory_reset_peak_usage();
$before = memory_get_usage();
$info   = Mp4Probe::probe($root . '/tables.mp4');
$grew   = memory_get_peak_usage() - $before;
check('G. 24 MB of sample tables in moov (a long film) pass, unread: under 1 MB of memory', $info->isAccepted() && $grew < 1024 * 1024, said($info) . " {$grew} bytes");

check('G. 8 sample entries pass', probe(mp4(trak('vide', tkhd(), stsd(array_fill(0, 8, videoEntry())))))->isAccepted());
refuses('G. 9 sample entries: refused', mp4(trak('vide', tkhd(), stsd(array_fill(0, 9, videoEntry())))), VideoRefusal::TooComplex);
refuses('G. 4 billion stated entries: refused', mp4(trak('vide', tkhd(), stsd([videoEntry()], 0xFFFFFFFF))), VideoRefusal::TooComplex);
refuses('G. more entries stated than there are', mp4(trak('vide', tkhd(), stsd([videoEntry()], 2))), VideoRefusal::Malformed);
refuses('G. no entry', mp4(trak('vide', tkhd(), stsd([]))), VideoRefusal::Malformed);
refuses('G. mvhd of an unknown version', mp4(video(), ['version' => 2]), VideoRefusal::Malformed);
refuses('G. tkhd of an unknown version', mp4(video(['version' => 2])), VideoRefusal::Malformed);
refuses('G. a time scale of 0 (a division)', mp4(video(), ['scale' => 0]), VideoRefusal::Malformed);
refuses('G. an mvhd shorter than its version needs', ftyp() . box('moov', box('mvhd', str_repeat("\0", 40)) . video()), VideoRefusal::Malformed);
refuses('G. a sample entry shorter than its fields', mp4(video([], box('avc1', str_repeat("\0", 20)))), VideoRefusal::Malformed);
foreach (['mvhd' => 'moov', 'tkhd' => 'trak', 'hdlr' => 'mdia', 'stsd' => 'stbl'] as $gone => $parent) {
    refuses("G. no {$gone} in {$parent}", str_replace($gone, 'free', mp4(video())), VideoRefusal::Malformed);
}

echo "H. Random damage\n";
mt_srand(77);
$whole  = mp4(video() . sound());
$range  = strlen($whole) - 510; // the header; the picture data is not read
$thrown = '';
$start  = microtime(true);
$wrong  = 0;
for ($round = 0; $round < 3_000; $round++) {
    $bytes = $whole;
    for ($hit = mt_rand(1, 6); $hit > 0; $hit--) {
        $bytes[mt_rand(0, $range)] = chr(mt_rand(0, 255));
    }
    try {
        $info = probe($bytes);
        // Accepted means complete facts, however damaged the rest is.
        if ($info->isAccepted() && ($info->width < 1 || $info->height < 1 || !in_array($info->profile, [66, 77, 88, 100], true))) {
            $wrong++;
        }
    } catch (\Throwable $e) {
        $thrown = get_class($e) . ': ' . $e->getMessage();
        break;
    }
}
check('H. 3 000 files with random bytes in the header: no exception', $thrown === '', $thrown);
check('H. … an accepted one always has a size and an allowed profile', $wrong === 0, (string) $wrong);
check('H. … and none keeps the probe busy (all under 60 s)', microtime(true) - $start < 60.0);
check('H. no PHP warning in the whole run', $warnings === [], implode(' | ', array_slice(array_unique($warnings), 0, 3)));

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
