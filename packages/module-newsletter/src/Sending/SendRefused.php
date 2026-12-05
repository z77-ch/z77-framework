<?php

namespace Z77\Module\Newsletter\Sending;

/**
 * A send operation was refused — the pre-send check found blocking errors, or the newsletter is
 * no longer in a state the operation needs (another click or the job was first). `problems` are
 * German sentences for the dialog; the message joins them.
 *
 * @internal
 */
final class SendRefused extends \RuntimeException
{
    /** @param list<string> $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(implode(' ', $problems));
    }
}
