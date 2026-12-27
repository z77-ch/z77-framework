<?php

declare(strict_types=1);

namespace Z77\Imaging;

/**
 * An engine failed while computing or writing an output (after the one WebP retry of vips).
 */
final class EncodeFailed extends ImagingException
{
}
