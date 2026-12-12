<?php

namespace Z77\Module\Mailing\Outbox;

use Z77\Module\Mailing\Entities\OutboxMail;

/**
 * A module's objection to «Erneut senden» of a failed outbox mail it queued (MAILING-RETRY-VETO-001,
 * NEWSLETTER-UNSUB-CANCEL-001). The outbox knows no caller module (Rule 9): a module that must
 * re-check something before its mail goes out again declares a veto for its source prefix under
 * the config key `outboxRetryVetoes` ({@see RetryVetoes}); `OutboxService::retry()` asks it.
 *
 * A veto reaches its services through DI — it is instantiated without arguments.
 */
interface RetryVeto
{
    /** Why this failed mail must not be sent again — German, for the operator; null = no objection. */
    public function refusal(OutboxMail $mail): ?string;
}
