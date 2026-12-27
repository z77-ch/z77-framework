<?php

declare(strict_types=1);

namespace Z77\Imaging\Internal;

/**
 * PHP memory budget and how the libraries word an allocation failure.
 *
 * @internal
 */
final class Memory
{
    /**
     * Bytes still free under `memory_limit`, measured from USED bytes (`memory_get_usage(false)`):
     * the reserved figure includes freed chunks the allocator reuses (module-dms DMS-MEM-001).
     * Null = no limit.
     */
    public static function available(): ?int
    {
        $raw = trim((string) ini_get('memory_limit'));
        if ($raw === '' || $raw === '-1') {
            return null;
        }
        $limit = ini_parse_quantity($raw);
        if ($limit <= 0) {
            return null;
        }

        return $limit - memory_get_usage(false);
    }

    /** libjpeg «Insufficient memory», ImageMagick «memory allocation failed» / «cache resources exhausted», libvips «out of memory». */
    public static function isMemoryError(string $message): bool
    {
        return preg_match('/insufficient memory|memory allocation failed|unable to allocate|out of memory|resources exhausted|allowed memory size/i', $message) === 1;
    }
}
