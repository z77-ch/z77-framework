<?php

declare(strict_types=1);

namespace Z77\Imaging;

/**
 * The engine ran out of memory, or GD's estimate refused the job before decoding. vips and Imagick
 * allocate outside PHP's memory_limit; a process the host kills cannot be caught at all.
 */
final class InsufficientMemory extends ImagingException
{
}
