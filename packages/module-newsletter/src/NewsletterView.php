<?php

namespace Z77\Module\Newsletter;

use Z77\Module\Newsletter\Source\RecipientSource;

/**
 * A newsletter as a project sees it (ADR-062, contract v1): read-only, no secret, no blocks.
 * Handed to blocks ({@see Block\MailRenderContext}, `problems()`), listeners and capability pages.
 *
 * `state` is for display only — whether a recipient link still works is
 * {@see RecipientAccess::$isOpen}. `isTestSend`: the send ran under a mail redirect (a
 * non-production door, decision 12) — its tokens resolve with `isTest`.
 */
final class NewsletterView
{
    public const STATE_DRAFT     = 'draft';
    public const STATE_SCHEDULED = 'scheduled';
    public const STATE_SENDING   = 'sending';
    public const STATE_SENT      = 'sent';
    public const STATE_CLOSED    = 'closed';

    public const STATES = [self::STATE_DRAFT, self::STATE_SCHEDULED, self::STATE_SENDING, self::STATE_SENT, self::STATE_CLOSED];

    /** @throws \InvalidArgumentException an unknown state or kind */
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $subject,
        public readonly string $state,                   // draft|scheduled|sending|sent|closed — display only; ask isOpen
        public readonly string $sourceKey,
        public readonly array  $sourceParameters,
        public readonly string $kind,
        public readonly bool   $isTestSend,
        public readonly ?\DateTimeImmutable $linksUntil,
        public readonly ?\DateTimeImmutable $sendStartedAt,
        public readonly ?\DateTimeImmutable $closedAt,
    ) {
        if (!in_array($state, self::STATES, true)) {
            throw new \InvalidArgumentException("Unknown newsletter state '{$state}' (" . implode('|', self::STATES) . ').');
        }
        if ($kind !== RecipientSource::MARKETING && $kind !== RecipientSource::SERVICE) {
            throw new \InvalidArgumentException("Unknown newsletter kind '{$kind}' (marketing|service).");
        }
    }
}
