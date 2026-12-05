<?php

namespace Z77\Module\Newsletter\Mail;

/**
 * What the check of a newsletter before it is sent found ({@see ContentCheck}, {@see DraftMails::check()},
 * the pre-send check `Sending\SendCheck`) — shown by the send dialog (stage 5, ADR-062 decision 5):
 * `problems` BLOCK the send (German sentences naming the block), `warnings` are shown, not ticked
 * off («Platzhalter {vorname} ist bei 3 Empfängern leer.»).
 *
 * The counts (stage 3, additive): `recipients` the send would include, `excluded` the candidates
 * kept with a reason (source, manual, suppression) — the live list as the freeze would take it.
 * `rate` the outbox pace in words («10 pro Minute», `OutboxSettings::rateText()`), `redirectTo` the
 * test inbox when the click happens on a non-production door ('' otherwise) — filled by the
 * pre-send check only.
 *
 * @internal
 */
final class CheckResult
{
    /**
     * @param list<string> $problems
     * @param list<string> $warnings
     */
    public function __construct(
        public readonly array $problems,
        public readonly array $warnings,
        public readonly int $recipients = 0,
        public readonly int $excluded = 0,
        public readonly string $rate = '',
        public readonly string $redirectTo = '',
    ) {
    }

    public function blocks(): bool
    {
        return $this->problems !== [];
    }
}
