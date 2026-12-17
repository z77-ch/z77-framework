<?php
namespace Z77\Module\Newsletter\Ui\Subscribers;

use Z77\Core\DI;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Entities\NewsletterSubscriberDate;
use Z77\Module\Newsletter\Entities\NewsletterSubscriberInterest;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Marketing\MarketingRecords;
use Z77\Module\Newsletter\NewsletterEvent;
use Z77\Module\Newsletter\NewsletterListeners;
use Z77\Module\Newsletter\Repositories\NewsletterSubscriberRepository;
use Z77\Module\Newsletter\Repositories\NewsletterSuppressionRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The operator's steps on Newsletter › Abonnenten (ADR-062 S5, board `NewsletterAbonnenten`), one
 * place for the rules the screen and its harness rely on:
 *
 *   - {@see add()} «+ Abonnent»: address, name, language, Briefanrede, consent source (required) and time (the
 *     operator's, else now), written through {@see MarketingRecords::recordConsent()}: a contact's record that was
 *     never asked becomes the subscriber. An address that is a subscriber already, or on the suppression list,
 *     is REFUSED with the reason: an unsubscribe is taken back only by the recipient himself (a new
 *     sign-up, later — double opt-in, S5 second half), an undeliverable address first leaves the
 *     list by «Von der Sperrliste nehmen …»;
 *   - {@see change()} — name, language and Briefanrede; the address and the consent are the record and stay;
 *   - {@see unsubscribe()} «Abmelden …» — as the recipient's own unsubscribe link does it
 *     ({@see MarketingRecords::refuse()}): the suppression row `unsubscribed` (origin `backend`)
 *     and the subscriber `unsubscribed`, in one unit of work; the `unsubscribed` event without a newsletter (the contract allows it), once;
 *     after the commit the address's mails still waiting for an advertising newsletter are
 *     withdrawn (NEWSLETTER-UNSUB-CANCEL-001);
 *   - {@see delete()} «Löschen …» — the subscriber row goes (with its consent record, its dates and interests); a
 *     suppression row of the address stays;
 *   - {@see release()} «Von der Sperrliste nehmen …» — only an `undeliverable` row; an address
 *     that unsubscribed (the row's flag, or its subscriber row `unsubscribed`) keeps the row as
 *     `unsubscribed` — its unsubscribe stays, also when the subscriber row was deleted.
 *
 * @internal the screen's service ({@see SubscribersControllerTrait})
 */
final class SubscriberList
{
    /** The origin of what the operator does here (the entity's vocabulary: `backend`). */
    public const ORIGIN = 'backend';

    /**
     * @param list<string> $languages the installation's languages
     */
    public function __construct(
        private UnifiedEntityManager $em,
        private NewsletterListeners $listeners,
        private MarketingRecords $records,
        public readonly array $languages,
        public readonly string $defaultLanguage,
    ) {
    }

    public static function create(): self
    {
        $i18n = DI::getI18n();

        return new self(
            DI::getUnifiedEntityManager(),
            NewsletterListeners::fromModules(DI::getModuleManager()),
            MarketingRecords::create(),
            $i18n->getLanguages(),
            $i18n->getDefaultLanguage(),
        );
    }

    /**
     * «+ Abonnent».
     *
     * @throws SubscriberRefused a field's refusal, nothing written
     */
    public function add(string $email, string $name, string $language, string $consentSource, ?\DateTimeImmutable $consentAt, string $actor, \DateTimeImmutable $now, string $letterSalutation = ''): NewsletterSubscriber
    {
        $email = mb_strtolower(trim($email));
        if (!SubscriberImport::isEmail($email)) {
            throw new SubscriberRefused($email === '' ? 'Bitte eine E-Mail-Adresse angeben.' : 'Keine gültige E-Mail-Adresse.', 'email');
        }
        $this->assertLanguage($language);
        if (trim($consentSource) === '') {
            throw new SubscriberRefused('Bitte angeben, wo die Einwilligung gegeben wurde.', 'consent_source');
        }
        if ($consentAt !== null && $consentAt > $now) {
            throw new SubscriberRefused('Die Einwilligung kann nicht in der Zukunft liegen.', 'consent_at');
        }
        $refusal = $this->refusalFor($email);
        if ($refusal !== null) {
            throw new SubscriberRefused($refusal, 'email');
        }
        if (!$this->records->recordConsent($email, $name, $language, $consentSource, $consentAt ?? $now, $actor, $now, $letterSalutation)) {
            // Someone answered for this address in the same moment.
            throw new SubscriberRefused($this->refusalFor($email) ?? 'Ist schon Abonnent.', 'email');
        }

        return $this->subscribers()->ofEmail($email) ?? throw new \LogicException("No marketing record of {$email} after its consent was recorded.");
    }

    /**
     * Name, language and Briefanrede of a subscriber (null = the Briefanrede stays).
     *
     * @throws SubscriberRefused unknown subscriber, an unknown language
     */
    public function change(int $id, string $name, string $language, \DateTimeImmutable $now, ?string $letterSalutation = null): NewsletterSubscriber
    {
        $subscriber = $this->subscriber($id);
        $this->assertLanguage($language);
        $subscriber->change($name, $language, $now, $letterSalutation);
        $this->em->persist($subscriber);
        $this->em->flush();

        return $subscriber;
    }

    /**
     * «Abmelden …» — idempotent.
     *
     * @return bool whether something changed (the event is announced only then)
     * @throws SubscriberRefused unknown subscriber
     */
    public function unsubscribe(int $id, \DateTimeImmutable $now): bool
    {
        $email   = $this->subscriber($id)->getEmail();
        $changed = $this->records->refuse($email, self::ORIGIN, $now);
        if ($changed) {
            $this->listeners->announce(new NewsletterEvent(NewsletterEvent::UNSUBSCRIBED, null, null, $email));
        }

        return $changed;
    }

    /**
     * «Löschen …».
     *
     * @return string the address deleted
     * @throws SubscriberRefused unknown subscriber
     */
    public function delete(int $id): string
    {
        $subscriber = $this->subscriber($id);
        $email      = $subscriber->getEmail();
        // No foreign keys in the module: the child rows go here. The record first — its row lock lets a
        // MarketingRecords::setFields() of the same record finish before its rows are removed.
        $this->em->getTransaction(NewsletterSubscriber::class)->run(function () use ($subscriber, $id): void {
            $this->em->remove($subscriber);
            $this->em->flush();
            $this->em->getRepository(NewsletterSubscriberDate::class)->removeOf($id);
            $this->em->getRepository(NewsletterSubscriberInterest::class)->removeOf($id);
        });

        return $email;
    }

    /**
     * «Von der Sperrliste nehmen …» — an `undeliverable` row only. When the recipient unsubscribed
     * (the row's flag `unsubscribed`, or an `unsubscribed` subscriber row for a row widened before
     * the flag existed), the row narrows to `unsubscribed` (the address stays away from marketing
     * mail); otherwise it goes.
     *
     * @return NewsletterSuppression the row (its address)
     * @throws SubscriberRefused unknown row, or an `unsubscribed` one (only the recipient takes that back)
     */
    public function release(int $suppressionId): NewsletterSuppression
    {
        $row = $this->suppressions()->find($suppressionId);
        if (!$row instanceof NewsletterSuppression) {
            throw new SubscriberRefused('Diese Adresse steht nicht mehr auf der Sperrliste — die Liste neu laden.');
        }
        if ($row->getReason() !== NewsletterSuppression::REASON_UNDELIVERABLE) {
            throw new SubscriberRefused('Eine Abmeldung nimmt nur der Empfänger selbst zurück — mit einer neuen Anmeldung.');
        }
        $email = $row->getEmail();
        // The flag holds the recipient's «no» even when the subscriber row is gone; the subscriber's
        // state covers a row widened before the flag existed.
        $unsubscribed = $row->isUnsubscribed()
            || ($this->subscribers()->statesOf([$email])[$email] ?? '') === NewsletterSubscriber::STATE_UNSUBSCRIBED;
        $this->em->getTransaction(NewsletterSuppression::class)->run(function () use ($row, $unsubscribed): void {
            if ($unsubscribed) {
                $row->narrowToUnsubscribed($row->getOrigin());
            } else {
                $this->em->remove($row);
            }
            $this->em->flush();
        });

        return $row;
    }

    /** Why an address cannot be added — null when it can. */
    public function refusalFor(string $email): ?string
    {
        $email  = mb_strtolower(trim($email));
        $reason = $this->suppressions()->reasonsFor([$email])[$email] ?? null;
        if ($reason === NewsletterSuppression::REASON_UNDELIVERABLE) {
            return 'Steht als unzustellbar auf der Sperrliste — zuerst dort «Von der Sperrliste nehmen …».';
        }
        $state = $this->subscribers()->statesOf([$email])[$email] ?? null;
        if ($reason === NewsletterSuppression::REASON_UNSUBSCRIBED || $state === NewsletterSubscriber::STATE_UNSUBSCRIBED) {
            return 'Hat sich abgemeldet — das nimmt nur der Empfänger selbst zurück, mit einer neuen Anmeldung.';
        }
        if ($state === NewsletterSubscriber::STATE_ACTIVE) {
            return 'Ist schon Abonnent.';
        }

        return null;
    }

    /**
     * «Herkunft» of a suppression row in words: `newsletter:<id>` with the newsletter's title, the
     * operator's step, the import.
     *
     * @param list<array{reason: string, origin: string}> $rows
     * @return list<string> one line per row, same order
     */
    public function originLines(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if (preg_match('/^newsletter:(\d+)$/', $row['origin'], $m) === 1) {
                $ids[(int) $m[1]] = true;
            }
        }
        $titles = [];
        if ($ids !== []) {
            foreach ($this->em->getRepository(Newsletter::class)->findBy(['id' => array_keys($ids)]) as $newsletter) {
                $titles[(int) $newsletter->getId()] = $newsletter->getTitle();
            }
        }
        $lines = [];
        foreach ($rows as $row) {
            $unsubscribed = $row['reason'] === NewsletterSuppression::REASON_UNSUBSCRIBED;
            if (preg_match('/^newsletter:(\d+)$/', $row['origin'], $m) === 1) {
                $title   = isset($titles[(int) $m[1]]) ? 'Newsletter «' . $titles[(int) $m[1]] . '»' : 'Newsletter Nr. ' . $m[1];
                $lines[] = ($unsubscribed ? 'Abmeldelink · ' : '«Adresse sperren» nach Fehlschlag · ') . $title;
            } elseif ($row['origin'] === self::ORIGIN) {
                $lines[] = $unsubscribed ? 'Von Hand abgemeldet' : 'Von Hand gesperrt';
            } elseif ($row['origin'] === 'import') {
                $lines[] = 'Import';
            } else {
                $lines[] = $row['origin'];
            }
        }

        return $lines;
    }

    /** @throws SubscriberRefused */
    private function subscriber(int $id): NewsletterSubscriber
    {
        $subscriber = $id > 0 ? $this->subscribers()->find($id) : null;
        if (!$subscriber instanceof NewsletterSubscriber || !$subscriber->isActive()) {
            throw new SubscriberRefused('Diesen Abonnenten gibt es nicht mehr — die Liste neu laden.');
        }

        return $subscriber;
    }

    /** @throws SubscriberRefused */
    private function assertLanguage(string $language): void
    {
        if ($language !== '' && !in_array($language, $this->languages, true)) {
            throw new SubscriberRefused('Diese Sprache gibt es hier nicht.', 'language');
        }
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
