<?php

namespace Z77\Module\Newsletter\Unsubscribe;

use Z77\Core\DI;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\NewsletterEvent;
use Z77\Module\Newsletter\NewsletterListeners;
use Z77\Module\Newsletter\RecipientAccess;
use Z77\Module\Newsletter\Repositories\NewsletterSubscriberRepository;
use Z77\Module\Newsletter\Repositories\NewsletterSuppressionRepository;
use Z77\Module\Newsletter\Source\RecipientSource;
use Z77\Module\Newsletter\Tokens\RecipientResolver;
use Z77\Module\Newsletter\Tokens\RecipientTokens;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The unsubscribe link (ADR-062 decisions 10 and 13, stage 4) — what the public pages
 * `GET /abmelden/<token>` and `POST /abmelden/bestaetigen/<token>` ask. No session, no request,
 * no current user: the token is the only authority.
 *
 * {@see unsubscribe()} — the POST (the page's button and the RFC 8058 one-click body alike):
 *
 *   - resolves the token AGAIN (`unsubscribe` or `test` purpose) — the GET proved nothing;
 *   - a TEST link (a test mail, a send under a redirect) writes nothing → {@see TEST};
 *   - otherwise, in ONE unit of work: the suppression row `unsubscribed` with origin
 *     `newsletter:<id>` (an address on the list already keeps its row — `undeliverable` is the
 *     wider reason) and the address's ACTIVE subscriber row → `unsubscribed`;
 *   - after the commit, the address's mails still WAITING in the outbox for an advertising
 *     newsletter are cancelled and their recipients settled «Abgemeldet — nicht gesendet.»
 *     ({@see QueuedMails}, NEWSLETTER-UNSUB-CANCEL-001) — the job's re-check before rendering
 *     cannot reach a mail that is already queued; idempotent, so it runs on every real POST;
 *   - something changed → the `unsubscribed` event AFTER the commit → {@see DONE}; nothing
 *     changed → {@see ALREADY}, no event. So it is idempotent: a repeated POST, a mail client's
 *     one-click after the button, two at the same moment — one event.
 *
 * The suppression row holds for every newsletter of the kind `marketing` (decision 13) — the
 * address is unsubscribed, not one recipient row. A `service` newsletter carries no unsubscribe
 * link (the layout's fixed service line); its rows have no token in any mail. The unsubscribe
 * link does not end with `close()` / `links_until`: it lives as long as the recipient row.
 *
 * @internal the public pages' service
 */
final class Unsubscriptions
{
    public const INVALID = 'invalid';   // no such link — nothing to tell a stranger
    public const TEST    = 'test';      // a test link — nothing changed
    public const DONE    = 'done';      // unsubscribed now
    public const ALREADY = 'already';   // unsubscribed before — nothing changed

    public function __construct(
        private UnifiedEntityManager $em,
        private RecipientResolver $resolver,
        private NewsletterListeners $listeners,
        private ?QueuedMails $queued = null,
    ) {
    }

    public static function create(): self
    {
        $em = DI::getUnifiedEntityManager();

        return new self($em, new RecipientResolver($em), NewsletterListeners::fromModules(DI::getModuleManager()), QueuedMails::create());
    }

    /** What the link opens — an `unsubscribe` or a `test` token; null = unknown. */
    public function resolve(string $token): ?RecipientAccess
    {
        return $this->resolver->resolve($token, RecipientTokens::PURPOSE_UNSUBSCRIBE);
    }

    /** The address gets no marketing newsletter: it is on the suppression list and no ACTIVE subscriber. */
    public function isUnsubscribed(string $email): bool
    {
        return $this->suppressions()->has($email) && !$this->subscribers()->isActive($email);
    }

    /** @return string {@see INVALID} | {@see TEST} | {@see DONE} | {@see ALREADY} */
    public function unsubscribe(string $token, ?\DateTimeImmutable $now = null): string
    {
        $access = $this->resolve($token);
        if ($access === null) {
            return self::INVALID;
        }
        if ($access->isTest) {
            return self::TEST;
        }
        $now  ??= new \DateTimeImmutable();
        $email  = $access->recipient->email;
        $origin = 'newsletter:' . $access->newsletter->id;

        $changed = (bool) $this->em->getTransaction(NewsletterSuppression::class)->run(function () use ($email, $origin, $now): bool {
            $added = $this->suppressions()->addUnsubscribed($email, $origin, $now);
            $left  = $this->subscribers()->unsubscribe($email, $now);

            return $added || $left;
        });
        ($this->queued ??= QueuedMails::create())->withdraw($email, RecipientSource::MARKETING, QueuedMails::UNSUBSCRIBED);
        if (!$changed) {
            return self::ALREADY;
        }
        $this->listeners->announce(new NewsletterEvent(NewsletterEvent::UNSUBSCRIBED, $access->newsletter, $access->recipient, $email));

        return self::DONE;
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
