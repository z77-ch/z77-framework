<?php

namespace Z77\Module\Newsletter\Marketing;

use Z77\Core\DI;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\NewsletterEvent;
use Z77\Module\Newsletter\NewsletterListeners;
use Z77\Module\Newsletter\RecipientAccess;
use Z77\Module\Newsletter\Repositories\NewsletterSuppressionRepository;
use Z77\Module\Newsletter\Tokens\RecipientResolver;
use Z77\Module\Newsletter\Tokens\RecipientTokens;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The person's answer to advertising (ADR-063 decision 17) — what the public pages
 * `GET /mail-einstellungen/<token>` and `POST /mail-einstellungen/bestaetigen/<token>` ask. No session, no request, no
 * current user: the token is the only authority, and only one of the purpose `advertising` (or the
 * `test` token of a test mail, which writes nothing) is read here.
 *
 * {@see answer()} — the POST, which resolves the token AGAIN:
 *
 *   - a NO is taken as long as the recipient row exists, like the unsubscribe link: the same write
 *     ({@see MarketingRecords::refuse()}) and the same `unsubscribed` event, once;
 *   - a YES only while {@see mayConsent()}: the newsletter's links are open and the send started no
 *     longer than {@see YES_DAYS} days ago — else {@see EXPIRED}; it lifts an earlier «no»
 *     ({@see MarketingRecords::consentByPerson()}), except on an `undeliverable` address → {@see BLOCKED};
 *   - origin of both: `newsletter:<id>`. A repeated answer changes nothing.
 *
 * Who forwards the mail lets its reader answer for the address (as with the unsubscribe link); the
 * page names the address MASKED ({@see masked()}), and an expired link says neither address nor answer.
 *
 * @internal the public pages' service; a project's own page calls {@see MarketingRecords}
 */
final class AdvertisingAnswers
{
    /** Days after the start of the send in which a yes is taken (owner 2026-12-17). */
    public const YES_DAYS = 60;

    public const INVALID = 'invalid';   // no such link — nothing to tell a stranger
    public const TEST    = 'test';      // a test link — nothing changed
    public const EXPIRED = 'expired';   // the link takes no yes any more, a no still

    public function __construct(
        private UnifiedEntityManager $em,
        private RecipientResolver $resolver,
        private NewsletterListeners $listeners,
        private MarketingRecords $records,
    ) {
    }

    public static function create(): self
    {
        $em = DI::getUnifiedEntityManager();

        return new self($em, new RecipientResolver($em), NewsletterListeners::fromModules(DI::getModuleManager()), MarketingRecords::create());
    }

    /** What the link opens — an `advertising` or a `test` token; null = unknown. */
    public function resolve(string $token): ?RecipientAccess
    {
        return $this->resolver->resolve($token, RecipientTokens::PURPOSE_ADVERTISING);
    }

    /** Whether the link takes a yes now. */
    public function mayConsent(RecipientAccess $access, ?\DateTimeImmutable $now = null): bool
    {
        $started = $access->newsletter->sendStartedAt;

        return $access->mayChange() && $started !== null && ($now ?? new \DateTimeImmutable()) <= $started->modify('+' . self::YES_DAYS . ' days');
    }

    /** Whether the address is blocked for every mail, so that a yes is refused. */
    public function isBlocked(string $email): bool
    {
        return $this->suppressions()->isUndeliverable($email);
    }

    /**
     * The answer as the newsletter reads it — also for an address without a record, whose «no» is on
     * the suppression list alone.
     *
     * @return string {@see MarketingRecords::YES} | {@see MarketingRecords::NO} | {@see MarketingRecords::NEVER_ASKED}
     */
    public function current(string $email): string
    {
        return $this->records->answer($email)
            ?? ($this->suppressions()->holdsRefusal($email) ? MarketingRecords::NO : MarketingRecords::NEVER_ASKED);
    }

    /**
     * @param string $answer {@see MarketingRecords::YES} | {@see MarketingRecords::NO}
     * @return string {@see INVALID} | {@see TEST} | {@see EXPIRED} | {@see MarketingRecords::BLOCKED} (nothing
     *                written) | {@see MarketingRecords::DONE} | {@see MarketingRecords::ALREADY}
     * @throws \InvalidArgumentException another answer
     */
    public function answer(string $token, string $answer, ?\DateTimeImmutable $now = null): string
    {
        if ($answer !== MarketingRecords::YES && $answer !== MarketingRecords::NO) {
            throw new \InvalidArgumentException("An answer to advertising is yes or no, not '{$answer}'.");
        }
        $access = $this->resolve($token);
        if ($access === null) {
            return self::INVALID;
        }
        if ($access->isTest) {
            return self::TEST;
        }
        $now     ??= new \DateTimeImmutable();
        $recipient = $access->recipient;
        $origin    = 'newsletter:' . $access->newsletter->id;
        if ($answer === MarketingRecords::YES) {
            return $this->mayConsent($access, $now)
                ? $this->records->consentByPerson($recipient->email, $origin, $recipient->name, $recipient->language, $now)
                : self::EXPIRED;
        }
        if (!$this->records->refuse($recipient->email, $origin, $now)) {
            return MarketingRecords::ALREADY;
        }
        $this->listeners->announce(new NewsletterEvent(NewsletterEvent::UNSUBSCRIBED, $access->newsletter, $recipient, $recipient->email));

        return MarketingRecords::DONE;
    }

    /** «k…@example.ch»: enough to recognise the own address, not to read another one's; its length stays hidden. */
    public static function masked(string $email): string
    {
        $at = strrpos($email, '@');

        return $at === false || $at === 0 ? '…' : mb_substr($email, 0, 1) . '…' . substr($email, $at);
    }

    private function suppressions(): NewsletterSuppressionRepository
    {
        return $this->em->getRepository(NewsletterSuppression::class);
    }
}
