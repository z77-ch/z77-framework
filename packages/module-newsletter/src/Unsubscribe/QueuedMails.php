<?php

namespace Z77\Module\Newsletter\Unsubscribe;

use Z77\Core\DI;
use Z77\Module\Mailing\Entities\OutboxMail;
use Z77\Module\Mailing\Outbox\OutboxService;
use Z77\Module\Mailing\Repositories\OutboxMailRepository;
use Z77\Module\Newsletter\Entities\NewsletterRecipient;
use Z77\Module\Newsletter\RecipientView;
use Z77\Module\Newsletter\Repositories\NewsletterRecipientRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * Withdraws the mails of one address that already WAIT in the outbox (NEWSLETTER-UNSUB-CANCEL-001,
 * ADR-062 decision 4 addendum 2026-12-12). The job re-checks the suppression list only before it
 * renders a recipient; a mail queued before the unsubscribe would still go out. So the two writers
 * of the suppression list call this AFTER their commit:
 *
 *   - the «no» of the unsubscribe link and of «Abmelden …» on the subscribers screen
 *     ({@see \Z77\Module\Newsletter\Marketing\MarketingRecords::refuse()}) — advertising
 *     newsletters only (`unsubscribed` keeps service mail);
 *   - «Adresse sperren» (`NewsletterSending::blockAddress()`) — every kind (`undeliverable`
 *     keeps every mail away, Q5).
 *
 * In ONE unit of work: the waiting outbox rows of the address's `queued` recipient rows are
 * cancelled (`OutboxService::cancelWaiting()`), and each recipient whose outbox row is cancelled
 * now settles `failed` with the reason of the step — not «Versand abgebrochen», so «Versand
 * fortsetzen» never takes it up. A mail the outbox job has already claimed (`sending`) cannot be
 * called back; its recipient stays `queued` and the job settles it from the outbox row.
 *
 * @internal the suppression writers' helper
 */
final class QueuedMails
{
    /** The recipient's reason after an unsubscribe withdrew its waiting mail. */
    public const UNSUBSCRIBED = 'Abgemeldet — nicht gesendet.';

    /** The recipient's reason after «Adresse sperren» withdrew its waiting mail. */
    public const BLOCKED = 'Adresse gesperrt — nicht gesendet.';

    public function __construct(
        private UnifiedEntityManager $em,
        private OutboxService $outbox,
    ) {
    }

    public static function create(): self
    {
        $em = DI::getUnifiedEntityManager();

        return new self($em, new OutboxService($em));
    }

    /**
     * @param string|null $kind `marketing` = advertising newsletters only; null = every kind
     * @return int recipients withdrawn
     */
    public function withdraw(string $email, ?string $kind, string $reason): int
    {
        $sources = $this->recipients()->queuedSourcesOf($email, $kind);
        if ($sources === []) {
            return 0;
        }

        return (int) $this->em->getTransaction(NewsletterRecipient::class)->run(function () use ($sources, $reason): int {
            $this->outbox->cancelWaiting(array_values($sources));
            $deliveries = $this->outboxMails()->deliveriesOf(array_values($sources));
            $withdrawn  = 0;
            foreach ($sources as $recipientId => $source) {
                $attempts = $deliveries[$source] ?? [];
                $last     = $attempts === [] ? null : $attempts[array_key_last($attempts)];
                if (($last['state'] ?? null) === OutboxMail::STATE_CANCELLED
                    && $this->recipients()->settle($recipientId, RecipientView::STATE_FAILED, $reason)) {
                    $withdrawn++;
                }
            }

            return $withdrawn;
        });
    }

    private function recipients(): NewsletterRecipientRepository
    {
        return $this->em->getRepository(NewsletterRecipient::class);
    }

    private function outboxMails(): OutboxMailRepository
    {
        return $this->em->getRepository(OutboxMail::class);
    }
}
