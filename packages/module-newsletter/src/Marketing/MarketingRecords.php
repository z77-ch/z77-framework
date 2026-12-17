<?php

namespace Z77\Module\Newsletter\Marketing;

use Z77\Core\DI;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Repositories\NewsletterSubscriberRepository;
use Z77\Module\Newsletter\Repositories\NewsletterSuppressionRepository;
use Z77\Module\Newsletter\Source\RecipientSource;
use Z77\Module\Newsletter\Unsubscribe\QueuedMails;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The marketing records (ADR-063): one row of `newsletter_subscriber` per e-mail address holds the
 * person's answer to advertising. This is the one writer of the «no» and the one reader of the
 * answer; no session, no request, no current user.
 *
 *   - {@see refuse()} — a «no» from the unsubscribe link
 *     ({@see \Z77\Module\Newsletter\Unsubscribe\Unsubscriptions}) and from «Abmelden …» in the
 *     backend ({@see \Z77\Module\Newsletter\Ui\Subscribers\SubscriberList});
 *   - {@see answer()} — the answer in one word. The suppression list keeps a «no» as well (it
 *     outlives a deleted record), so a «no» in EITHER store is a «no» (decision 15).
 *
 * @internal until source contract v1.2 (marketing-record-bauplan.md §4)
 */
final class MarketingRecords
{
    public const YES         = 'yes';
    public const NO          = 'no';
    public const NEVER_ASKED = 'never_asked';

    public function __construct(
        private UnifiedEntityManager $em,
        private QueuedMails $queued,
    ) {
    }

    public static function create(): self
    {
        return new self(DI::getUnifiedEntityManager(), QueuedMails::create());
    }

    /**
     * The address says no to advertising. In ONE unit of work: the suppression row `unsubscribed`
     * (an address on the list already keeps its row and gets the flag — `undeliverable` is the wider
     * reason) and the address's record → `unsubscribed` with origin and time. After the commit the
     * address's mails still WAITING in the outbox for an advertising newsletter are withdrawn
     * ({@see QueuedMails}, NEWSLETTER-UNSUB-CANCEL-001) — also when nothing changed, so a repeated
     * «no» reaches a mail queued in between. Idempotent: the first origin and time stay.
     *
     * Announces nothing — the caller owns the `unsubscribed` event (the link has a newsletter and
     * a recipient, the backend has neither) and announces it only when this returns true.
     *
     * @param string $origin `newsletter:<id>` | `backend`
     * @return bool whether a row changed
     */
    public function refuse(string $email, string $origin, ?\DateTimeImmutable $now = null): bool
    {
        $now   ??= new \DateTimeImmutable();
        $changed = (bool) $this->em->getTransaction(NewsletterSuppression::class)->run(function () use ($email, $origin, $now): bool {
            $added = $this->suppressions()->addUnsubscribed($email, $origin, $now);
            $left  = $this->subscribers()->refuse($email, $origin, $now);

            return $added || $left;
        });
        $this->queued->withdraw($email, RecipientSource::MARKETING, QueuedMails::UNSUBSCRIBED);

        return $changed;
    }

    /**
     * The answer of the address's record.
     *
     * @return string|null {@see YES} | {@see NO} | {@see NEVER_ASKED}; null = the address has no
     *                     record (whatever the suppression list says)
     */
    public function answer(string $email): ?string
    {
        $email = mb_strtolower(trim($email));
        $state = $this->subscribers()->statesOf([$email])[$email] ?? null;
        if ($state === null) {
            return null;
        }
        if ($state === NewsletterSubscriber::STATE_UNSUBSCRIBED || $this->suppressions()->holdsRefusal($email)) {
            return self::NO;
        }

        return $state === NewsletterSubscriber::STATE_ACTIVE ? self::YES : self::NEVER_ASKED;
    }

    private function suppressions(): NewsletterSuppressionRepository
    {
        return $this->em->getRepository(NewsletterSuppression::class);
    }

    private function subscribers(): NewsletterSubscriberRepository
    {
        return $this->em->getRepository(NewsletterSubscriber::class);
    }
}
