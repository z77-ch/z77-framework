<?php

/**
 * Small MP4 files the DMS probe accepts (`Videos\Mp4Probe`): `ftyp`, a complete `moov` for one H.264
 * track, and an `mdat` of any bytes. Harness support only; nothing in them decodes to a picture. The
 * malformed and unusual files are built by `tests/dms-mp4-probe.php` itself.
 */
final class TestMp4
{
    /** @param string $payload tells two files of the same size apart; `$codec` `hvc1` = one the probe refuses */
    public static function bytes(int $width, int $height, string $payload = '', float $seconds = 12.5, string $codec = 'avc1', string $brand = 'isom'): string
    {
        $one    = 0x10000;
        $matrix = pack('N9', $one, 0, 0, 0, $one, 0, 0, 0, 0x40000000);
        $mvhd   = self::box('mvhd', pack('NNNNN', 0, 0, 0, 1000, (int) round($seconds * 1000)) . pack('Nnn', $one, 0x100, 0) . str_repeat("\0", 8) . $matrix . str_repeat("\0", 24) . pack('N', 2));
        $tkhd   = self::box('tkhd', "\0\0\0\x07" . pack('NNNNN', 0, 0, 1, 0, (int) round($seconds * 1000)) . str_repeat("\0", 16) . $matrix . pack('NN', $width * $one, $height * $one));
        $hdlr   = self::box('hdlr', pack('NN', 0, 0) . 'vide' . str_repeat("\0", 12) . "handler\0");
        $avcC   = self::box('avcC', "\x01\x64\x00\x28\xFF\xE1\x00\x00\x00");
        $entry  = self::box($codec, str_repeat("\0", 6) . pack('n', 1) . str_repeat("\0", 16) . pack('nn', $width, $height)
            . pack('NNNn', 0x480000, 0x480000, 0, 1) . str_repeat("\0", 32) . pack('nn', 24, 0xFFFF) . $avcC);
        $stbl   = self::box('stbl', self::box('stsd', pack('NN', 0, 1) . $entry) . self::box('stts', str_repeat("\0", 8)));
        $mdia   = self::box('mdia', self::box('mdhd', str_repeat("\0", 24)) . $hdlr . self::box('minf', self::box('vmhd', str_repeat("\0", 12)) . $stbl));

        return self::box('ftyp', $brand . pack('N', 512) . 'isomavc1') . self::box('moov', $mvhd . self::box('trak', $tkhd . $mdia)) . self::box('mdat', "frames {$payload}");
    }

    private static function box(string $type, string $content): string
    {
        return pack('N', 8 + strlen($content)) . $type . $content;
    }
}
