<?php

declare(strict_types=1);

namespace Z77\Imaging;

/**
 * No engine on this machine writes a format the job needs, or the engine the job names cannot.
 */
final class FormatNotSupported extends ImagingException
{
}
