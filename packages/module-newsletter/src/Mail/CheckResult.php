<?php

namespace Z77\Module\Newsletter\Mail;

/**
 * What the content check of a newsletter found ({@see ContentCheck}) — shown by the send dialog
 * (stage 5, ADR-062 decision 5): `problems` BLOCK the send (German sentences naming the block),
 * `warnings` are shown, not ticked off («Platzhalter {vorname} ist bei 3 Empfängern leer.»).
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
    ) {
    }

    public function blocks(): bool
    {
        return $this->problems !== [];
    }
}
