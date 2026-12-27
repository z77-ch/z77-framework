<?php

declare(strict_types=1);

namespace Z77\Imaging;

/**
 * The job contradicts itself or its source: crop outside the picture or empty, an output whose
 * aspect deviates more than 1 px from the crop, quality missing or out of range, orientation not
 * 1..8, an unknown or unavailable engine, a missing work directory.
 */
final class InvalidJob extends ImagingException
{
}
