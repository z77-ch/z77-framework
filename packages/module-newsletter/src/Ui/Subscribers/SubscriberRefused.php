<?php
namespace Z77\Module\Newsletter\Ui\Subscribers;

/**
 * An operator's step on the marketing records refused — the German sentence the screen shows, and the
 * form field it belongs to ('' = the whole form). Nothing was written.
 */
final class SubscriberRefused extends \RuntimeException
{
    public function __construct(string $message, public readonly string $field = '')
    {
        parent::__construct($message);
    }
}
