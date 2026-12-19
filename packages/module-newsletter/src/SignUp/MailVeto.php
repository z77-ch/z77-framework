<?php

namespace Z77\Module\Newsletter\SignUp;

/**
 * Whether a confirmation mail must not go to an address at all (ADR-064 decision 11, owner Q5 a; build
 * plan S7): the installation itself marked it as not reachable. The request is stored anyway, without a
 * mail, and the form answers as always. A seam, so that `SignUp\` asks it for every hand-over without
 * knowing where the mark is kept — the one implementation reads the newsletter's suppression list
 * ({@see \Z77\Module\Newsletter\Marketing\UndeliverableVeto}). Called inside a public request: no session,
 * no current user.
 */
interface MailVeto
{
    /** @param string $email trimmed and lower-cased */
    public function isUndeliverable(string $email): bool;
}
