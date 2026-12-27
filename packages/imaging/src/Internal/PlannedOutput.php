<?php

declare(strict_types=1);

namespace Z77\Imaging\Internal;

use Z77\Imaging\Output;

/**
 * One output with its final size (capped at the crop) and the file it is written to.
 *
 * @internal
 */
final class PlannedOutput
{
    public function __construct(
        public readonly Output $output,
        public readonly int $width,
        public readonly int $height,
        public readonly string $path,
    ) {
    }
}
