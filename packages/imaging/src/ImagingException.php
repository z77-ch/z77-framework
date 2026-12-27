<?php

declare(strict_types=1);

namespace Z77\Imaging;

/**
 * Base of every error the package throws on purpose. A caller that catches this catches all of
 * them; the subclasses say why.
 */
class ImagingException extends \RuntimeException
{
}
