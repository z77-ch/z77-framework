<?php

namespace Z77\Module\Newsletter;

use Z77\Module\Newsletter\Source\RecipientCandidate;

/**
 * One frozen recipient row of a newsletter as a project sees it (ADR-062, contract v1): the
 * snapshot of the {@see RecipientCandidate} at the send click plus its delivery state.
 */
final class RecipientView
{
    public const STATE_EXCLUDED = 'excluded';
    public const STATE_PENDING  = 'pending';
    public const STATE_QUEUED   = 'queued';
    public const STATE_SENT     = 'sent';
    public const STATE_FAILED   = 'failed';

    public const STATES = [self::STATE_EXCLUDED, self::STATE_PENDING, self::STATE_QUEUED, self::STATE_SENT, self::STATE_FAILED];

    /** @throws \InvalidArgumentException an unknown state, a reference over 128 characters, a bad placeholder name or value */
    public function __construct(
        public readonly int    $id,
        public readonly int    $newsletterId,
        public readonly string $email,
        public readonly string $name,
        public readonly string $language,
        public readonly string $reference,
        public readonly array  $values,
        public readonly ?string $excludedReason,
        public readonly string $state,                   // excluded|pending|queued|sent|failed
    ) {
        if (!in_array($state, self::STATES, true)) {
            throw new \InvalidArgumentException("Unknown recipient state '{$state}' (" . implode('|', self::STATES) . ').');
        }
        if (mb_strlen($reference) > RecipientCandidate::REFERENCE_LENGTH) {
            throw new \InvalidArgumentException('A recipient reference holds at most ' . RecipientCandidate::REFERENCE_LENGTH . ' characters.');
        }
        RecipientCandidate::assertValues($values);
    }
}
