<?php

namespace Z77\Module\Newsletter\Mail;

/**
 * The mail of ONE recipient could not be rendered (ADR-062: «a throw in a block fails that
 * recipient, not the newsletter»). The message is the reason as the operator reads it —
 * «nicht versendbar: Block 2 (Button): …» — and goes onto the recipient row (stage 3) or into the
 * preview / test-mail answer.
 *
 * @internal
 */
final class RecipientNotSendable extends \RuntimeException
{
    public const PREFIX = 'nicht versendbar: ';

    public static function because(string $where, \Throwable $cause): self
    {
        return new self(self::PREFIX . ($where !== '' ? $where . ': ' : '') . $cause->getMessage(), 0, $cause);
    }
}
