<?php

namespace Z77\Module\Newsletter\Unsubscribe;

use Z77\Core\DI;
use Z77\Module\Mailing\Entities\OutboxMail;
use Z77\Module\Mailing\Outbox\RetryVeto;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Mail\Exclusions;
use Z77\Module\Newsletter\Repositories\NewsletterRepository;
use Z77\Module\Newsletter\Source\RecipientSource;

/**
 * «Erneut senden» on Service › Postausgang of a failed NEWSLETTER mail asks the gate again
 * (NEWSLETTER-UNSUB-CANCEL-001, ADR-062 decision 4 addendum 2026-12-12; ADR-063 decisions 10–12) — the
 * operator's retry bypasses the job's re-check before rendering. Registered in `newsletterConfig` under
 * `outboxRetryVetoes` for the source prefix `newsletter` (module-mailing asks; it knows no newsletter).
 *
 * The rule is the job's ({@see Exclusions::refusals()}): an undeliverable address and one without a
 * marketing record get nothing, advertising needs the yes. The address is the one the mail was MEANT for — a
 * redirected test send keeps it in `intended_recipient`. A newsletter that no longer exists counts
 * as advertising (the stricter reading).
 */
final class SuppressionRetryVeto implements RetryVeto
{
    private const SOURCE = '~^newsletter:(\d+)/\d+(?:/\d+)?$~';

    public function refusal(OutboxMail $mail): ?string
    {
        if (preg_match(self::SOURCE, $mail->getSource(), $m) !== 1) {
            return null;
        }
        $em = DI::getUnifiedEntityManager();
        /** @var NewsletterRepository $newsletters */
        $newsletters = $em->getRepository(Newsletter::class);
        $kind        = $newsletters->fresh((int) $m[1])?->getKind() ?? RecipientSource::MARKETING;
        $address     = $mail->getIntendedRecipient() !== '' ? $mail->getIntendedRecipient() : $mail->getRecipientEmail();
        $reason      = (new Exclusions($em))->refusals([$address], $kind)[mb_strtolower(trim($address))] ?? null;

        return $reason === null ? null : "Nicht erneut gesendet: «{$address}» bekommt diesen Newsletter nicht ({$reason}).";
    }
}
