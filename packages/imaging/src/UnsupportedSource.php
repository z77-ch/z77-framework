<?php

declare(strict_types=1);

namespace Z77\Imaging;

/**
 * The source is not one the package reads: not a still JPEG, PNG or WebP (by content), animated,
 * unreadable or undecodable, or above the pixel limit ({@see Imaging::MAX_PIXELS},
 * {@see Imaging::MAX_SIDE}) — the last refused from the header, before any decode.
 */
final class UnsupportedSource extends ImagingException
{
}
