<?php

namespace Z77\Module\Newsletter\SignUp;

/**
 * An operator's step on a sign-up request refused — the German sentence the screen shows (build plan
 * stage 3: «Mail erneut senden …» refuses with the reason), and the form field it belongs to ('' = the
 * whole form; stage 5). Nothing was written.
 */
final class SignUpRefused extends \RuntimeException
{
    /** The field «Herkunft» of «Freigeben …». */
    public const FIELD_ORIGIN = 'origin';

    public function __construct(string $message, public readonly string $field = '')
    {
        parent::__construct($message);
    }
}
