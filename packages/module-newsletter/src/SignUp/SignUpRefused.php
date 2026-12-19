<?php

namespace Z77\Module\Newsletter\SignUp;

/**
 * An operator's step on a sign-up request refused — the German sentence the screen shows (build plan
 * stage 3: «Mail erneut senden …» refuses with the reason). Nothing was written.
 */
final class SignUpRefused extends \RuntimeException
{
}
