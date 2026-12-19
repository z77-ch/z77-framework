<?php

namespace Z77\Module\Newsletter\SignUp;

use Z77\Core\DI;
use Z77\Module\Mailing\Entities\OutboxMail;
use Z77\Module\Mailing\Outbox\RetryVeto;
use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest as SignUpRequestRow;
use Z77\Module\Newsletter\SignUp\Repositories\SignUpRequestRepository;

/**
 * «Erneut senden» on Service › Postausgang of a failed CONFIRMATION MAIL of the public sign-up (build plan
 * stage 3): refused when its request is gone, no longer `pending` (confirmed or released in between — the
 * link is of no use any more) or its link has expired. Registered in `newsletterConfig` under
 * `outboxRetryVetoes` for the source prefix `signup` (module-mailing asks; it knows no sign-up).
 *
 * A retry sends the failed row again; it adds no mail to the cap's count — that mail was counted when it was
 * queued. A source of another shape is not this veto's.
 */
final class SignUpRetryVeto implements RetryVeto
{
    private const SOURCE = '~^' . SignUpRequests::ACTOR . ':([1-9][0-9]{0,9})/[1-9][0-9]*$~D';

    public function refusal(OutboxMail $mail): ?string
    {
        if (preg_match(self::SOURCE, $mail->getSource(), $m) !== 1) {
            return null;
        }
        /** @var SignUpRequestRepository $requests */
        $requests = DI::getUnifiedEntityManager()->getRepository(SignUpRequestRow::class);
        $request  = $requests->fresh((int) $m[1]);

        return match (true) {
            $request === null                                       => 'Nicht erneut gesendet: Diese Anmeldung gibt es nicht mehr.',
            $request->getState() !== SignUpRequestRow::STATE_PENDING => 'Nicht erneut gesendet: Diese Anmeldung ist schon bestätigt.',
            $request->getExpiresAt() <= new \DateTimeImmutable()     => 'Nicht erneut gesendet: Der Link dieser Anmeldung ist abgelaufen.',
            default                                                 => null,
        };
    }
}
