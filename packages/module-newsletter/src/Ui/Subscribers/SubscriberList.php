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
 * The operator's steps on Newsletter › Marketing-Datensätze (ADR-062 S5, ADR-063; board
 * `MarketingDatensaetze`), one place for the rules the screen and its harness rely on:
 *
 *   - {@see add()} «+ Datensatz»: an address with its yes — origin (required) and time (the
 *     operator's, else now) —, the person and the project's fields, written through
 *     {@see MarketingRecords::recordConsent()}: a record that was never asked becomes the yes, and what the
 *     operator leaves empty it keeps. An address that has answered already or is undeliverable is REFUSED
 *     with the reason: a «no» is taken back only by the person itself;
 *   - {@see consent()} «Einwilligung erfassen …» — the yes of a record never asked, origin and time only;
 *   - {@see change()} — the person and the project's fields, whatever the record answered; the address and
 *     the answer stay;
 *   - {@see unsubscribe()} «Abmelden …» — as the recipient's own unsubscribe link does it
 *     ({@see MarketingRecords::refuse()}): the suppression row `unsubscribed` (origin `backend`)
 *     and the record `unsubscribed`, in one unit of work; the `unsubscribed` event without a newsletter (the contract allows it), once;
 *     after the commit the address's mails still waiting for an advertising newsletter are
 *     withdrawn (NEWSLETTER-UNSUB-CANCEL-001);
 *   - {@see delete()} «Löschen …» — a record that answered goes (with its consent, its dates and interests); a
 *     suppression row of the address stays. One never asked cannot be deleted: it exists because a
 *     provider lists the address and would come back at once (owner 2026-12-17);
 *   - {@see release()} «Von der Sperrliste nehmen …» — only an `undeliverable` row; an address
 *     that unsubscribed (the row's flag, or its record `unsubscribed`) keeps the row as
 *     `unsubscribed` — its unsubscribe stays, also when the record was deleted.
 *
 * add(), consent(), change() and delete() run behind the writers' lock
 * ({@see MarketingRecords::exclusively()}, NEWSLETTER-RECORD-LOCK-001) and check the record there.
 *
 * @internal the screen's service ({@see SubscribersControllerTrait})
 */
final class SubscriberList
{
    /** The origin of what the operator does here (the entity's vocabulary: `backend`). */
    public const ORIGIN = 'backend';

    private const GONE = 'Diesen Marketing-Datensatz gibt es nicht mehr — die Liste neu laden.';

    /** A record without the project's fields, as {@see MarketingRecords::fields()} gives it. */
    private const NO_FIELDS = ['periodicity' => '', 'dates' => [], 'interests' => []];

    /**
     * @param list<string> $languages the installation's languages
     */
    public function __construct(
        private UnifiedEntityManager $em,
        private NewsletterListeners $listeners,
        public readonly MarketingRecords $records,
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
     * «+ Datensatz».
     *
     * @param string $name   the name beside the first name ({@see NewsletterSubscriber::fullName()})
     * @param array<string, mixed>|null $fields the posted project fields ({@see fields()}); null = none. On a
     *                       record never asked they come ON TOP of the stored ones: the operator did not see those
     * @throws SubscriberRefused a field's refusal, nothing written
     */
    public function add(string $email, string $name, string $language, string $consentSource, ?\DateTimeImmutable $consentAt, string $actor, \DateTimeImmutable $now, string $letterSalutation = '', string $firstName = '', ?array $fields = null): NewsletterSubscriber
    {
        $email = mb_strtolower(trim($email));
        if (!SubscriberImport::isEmail($email)) {
            throw new SubscriberRefused($email === '' ? 'Bitte eine E-Mail-Adresse angeben.' : 'Keine gültige E-Mail-Adresse.', 'email');
        }
        $this->assertLanguage($language);
        self::assertConsent($consentSource, $consentAt, $now);

        $added = $this->records->exclusively(function () use ($email, $name, $language, $consentSource, $consentAt, $actor, $now, $letterSalutation, $firstName, $fields): bool {
            $refusal = $this->refusalFor($email);
            if ($refusal !== null) {
                throw new SubscriberRefused($refusal, 'email');
            }
            $known  = $this->subscribers()->ofEmail($email)?->getId();
            $wanted = null;
            if ($fields !== null) {
                $stored = $known === null ? self::NO_FIELDS : $this->records->fields($known);
                $given  = $this->fields($fields, self::NO_FIELDS);
                $wanted = [
                    'periodicity' => $given['periodicity'] !== '' ? $given['periodicity'] : $stored['periodicity'],
                    'dates'       => $given['dates'] + $stored['dates'],
                    'interests'   => array_values(array_unique([...$stored['interests'], ...$given['interests']])),
                ];
            }

            return (bool) $this->em->getTransaction(NewsletterSubscriber::class)->run(function () use ($email, $name, $language, $consentSource, $consentAt, $actor, $now, $letterSalutation, $firstName, $wanted): bool {
                if (!$this->records->recordConsent($email, NewsletterSubscriber::fullName($firstName, $name), $language, $consentSource, $consentAt ?? $now, $actor, $now, $letterSalutation, $firstName)) {
                    return false;
                }
                if ($wanted !== null) {
                    $id = $this->subscribers()->ofEmail($email)?->getId() ?? throw new \LogicException("No marketing record of {$email} after its consent was recorded.");
                    $this->records->setFields($id, $wanted['periodicity'], $wanted['dates'], $wanted['interests'], $now);
                }

                return true;
            });
        });
        if (!$added) {
            // Someone answered for this address in the same moment.
            throw new SubscriberRefused($this->refusalFor($email) ?? 'Hat schon geantwortet.', 'email');
        }

        return $this->subscribers()->ofEmail($email) ?? throw new \LogicException("No marketing record of {$email} after its consent was recorded.");
    }

    /**
     * «Einwilligung erfassen …» — the yes of a record never asked; the person and the project's fields stay.
     *
     * @throws SubscriberRefused unknown record, one that has answered, an undeliverable address, the origin or time — nothing written
     */
    public function consent(int $id, string $consentSource, ?\DateTimeImmutable $consentAt, string $actor, \DateTimeImmutable $now): NewsletterSubscriber
    {
        self::assertConsent($consentSource, $consentAt, $now);

        return $this->records->exclusively(function () use ($id, $consentSource, $consentAt, $actor, $now): NewsletterSubscriber {
            $email   = $this->subscriber($id)->getEmail();
            $refusal = $this->refusalFor($email);
            if ($refusal !== null || !$this->records->recordConsent($email, '', '', $consentSource, $consentAt ?? $now, $actor, $now)) {
                throw new SubscriberRefused($refusal ?? $this->refusalFor($email) ?? 'Hat schon geantwortet.');
            }

            return $this->subscriber($id);
        });
    }

    /**
     * The person and the project's fields of a record, in one unit of work.
     *
     * @param string $name     the name beside $firstName; the full name when $firstName is null
     * @param string|null $letterSalutation null = stays
     * @param string|null $firstName        null = stays
     * @param array<string, mixed>|null $fields the posted project fields ({@see fields()}); null = stay
     * @throws SubscriberRefused unknown record, an unknown language, a field's value — nothing written
     */
    public function change(int $id, string $name, string $language, \DateTimeImmutable $now, ?string $letterSalutation = null, ?string $firstName = null, ?array $fields = null): NewsletterSubscriber
    {
        return $this->records->exclusively(function () use ($id, $name, $language, $now, $letterSalutation, $firstName, $fields): NewsletterSubscriber {
            $record = $this->subscriber($id);
            if ($language !== $record->getLanguage()) {
                $this->assertLanguage($language);   // a contact's language the website does not have stays
            }
            $wanted = $fields === null ? null : $this->fields($fields, $this->records->fields($id));

            return $this->em->getTransaction(NewsletterSubscriber::class)->run(function () use ($id, $name, $language, $now, $letterSalutation, $firstName, $wanted): NewsletterSubscriber {
                // Takes the record's row: the unit of work's first read (MarketingRecords::setFields()).
                if ($wanted !== null) {
                    $this->records->setFields($id, $wanted['periodicity'], $wanted['dates'], $wanted['interests'], $now);
                }
                $record = $this->subscriber($id);
                if ($firstName !== null) {
                    // The two fields as shown: the stored name stays, however it is written.
                    $name = trim($firstName) === $record->getFirstName() && trim($name) === $record->getNameAfterFirst()
                        ? $record->getName()
                        : NewsletterSubscriber::fullName($firstName, $name);
                }
                $record->change($name, $language, $now, $letterSalutation, $firstName);
                $this->em->persist($record);

                return $record;
            });
        });
    }

    /**
     * «Abmelden …» — idempotent.
     *
     * @return bool whether something changed (the event is announced only then)
     * @throws SubscriberRefused unknown record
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
     * @throws SubscriberRefused unknown record, or one never asked
     */
    public function delete(int $id): string
    {
        // No foreign keys in the module: the child rows go here. The record first — its row lock lets a
        // MarketingRecords::setFields() of the same record finish before its rows are removed.
        return $this->records->exclusively(fn(): string => $this->em->getTransaction(NewsletterSubscriber::class)->run(function () use ($id): string {
            $subscriber = $this->subscriber($id);
            $email      = $subscriber->getEmail();
            if ($this->records->answer($email) === MarketingRecords::NEVER_ASKED) {
                throw new SubscriberRefused('«' . $email . '» wurde nie gefragt — der Datensatz besteht, solange ein Kontakt die Adresse hat.');
            }
            $this->em->remove($subscriber);
            $this->em->flush();
            $this->em->getRepository(NewsletterSubscriberDate::class)->removeOf($id);
            $this->em->getRepository(NewsletterSubscriberInterest::class)->removeOf($id);

            return $email;
        }));
    }

    /**
     * The answer the address has again after {@see delete()} — null when its record does not come back
     * (no provider lists the address, or the providers cannot be asked now).
     *
     * @return string|null {@see MarketingRecords::NO} | {@see MarketingRecords::NEVER_ASKED}
     */
    public function answerAfterDelete(string $email): ?string
    {
        try {
            $listed = $this->records->listedBy($email) !== null;
        } catch (\Throwable) {
            return null;   // a project's broken provider must not stop a person's data from being deleted
        }

        return !$listed ? null : ($this->suppressions()->holdsRefusal($email) ? MarketingRecords::NO : MarketingRecords::NEVER_ASKED);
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
            throw new SubscriberRefused('Eine Abmeldung nimmt nur die Person selbst zurück.');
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

    /** Why the operator cannot record a yes for the address — null when he can. */
    public function refusalFor(string $email): ?string
    {
        $email = mb_strtolower(trim($email));
        if ($this->suppressions()->isUndeliverable($email)) {
            return 'Steht als unzustellbar auf der Sperrliste.';
        }
        $record = $this->subscribers()->ofEmail($email);
        $on     = static fn(?\DateTimeImmutable $at): string => $at === null ? '' : 'am ' . $at->format('d.m.Y') . ' ';
        if ($record?->getState() === NewsletterSubscriber::STATE_UNSUBSCRIBED || $this->suppressions()->holdsRefusal($email)) {
            $at = $record?->getUnsubscribedAt() ?? $this->suppressions()->ofEmail($email)?->getCreatedAt();

            return 'Hat ' . $on($at) . 'nein gesagt — das ändert nur die Person selbst.';
        }

        return $record?->isActive() === true ? 'Hat ' . $on($record->getConsentAt()) . 'schon ja gesagt.' : null;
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
                $lines[] = ($unsubscribed ? '' : '«Adresse sperren» nach Fehlschlag · ') . $title;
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

    /**
     * The posted project fields → what {@see MarketingRecords::setFields()} takes. A list the project
     * does not define has no field on the screen: its stored value stays. A stored key that left its list
     * stays while it is posted unchanged.
     *
     * @param array<string, mixed> $posted `periodicity` string · `dates` label key => Y-m-d · `interests` list of keys
     * @param array{periodicity: string, dates: array<string, \DateTimeImmutable>, interests: list<string>} $stored
     * @return array{periodicity: string, dates: array<string, \DateTimeImmutable>, interests: list<string>}
     * @throws SubscriberRefused on `periodicity`, `date_<label>` or `interests`
     */
    private function fields(array $posted, array $stored): array
    {
        $lists  = $this->records->lists();
        $wanted = $stored;
        if ($lists->periodicities() !== [] && is_string($posted['periodicity'] ?? null)) {
            $key = $posted['periodicity'];
            if ($key !== '' && $key !== $stored['periodicity'] && !isset($lists->periodicities()[$key])) {
                throw new SubscriberRefused('Diese Periodizität gibt es nicht mehr — bitte neu wählen.', 'periodicity');
            }
            $wanted['periodicity'] = $key;
        }
        foreach ($lists->dateLabels() === [] || !is_array($posted['dates'] ?? null) ? [] : $posted['dates'] as $label => $day) {
            $label = (string) $label;
            if ((!isset($lists->dateLabels()[$label]) && !isset($stored['dates'][$label])) || !is_string($day)) {
                continue;   // no field of this window
            }
            if (trim($day) === '') {
                unset($wanted['dates'][$label]);
                continue;
            }
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($day));
            if ($date === false || $date->format('Y-m-d') !== trim($day) || trim($day) < '1000') {
                throw new SubscriberRefused('Bitte ein Datum angeben (z. B. 17.05.1984).', 'date_' . $label);
            }
            if (!isset($lists->dateLabels()[$label]) && $date != $stored['dates'][$label]) {
                throw new SubscriberRefused('Dieses Datum führt das Projekt nicht mehr — unverändert lassen oder leeren.', 'date_' . $label);
            }
            $wanted['dates'][$label] = $date;
        }
        if ($lists->interests() !== [] && is_array($posted['interests'] ?? null)) {
            $wanted['interests'] = array_values(array_unique(array_filter($posted['interests'], is_string(...))));
            foreach ($wanted['interests'] as $key) {
                if (!isset($lists->interests()[$key]) && !in_array($key, $stored['interests'], true)) {
                    throw new SubscriberRefused('Dieses Interesse gibt es nicht mehr — bitte neu wählen.', 'interests');
                }
            }
        }

        return $wanted;
    }

    /** @throws SubscriberRefused */
    private function subscriber(int $id): NewsletterSubscriber
    {
        return $this->subscribers()->ofId($id) ?? throw new SubscriberRefused(self::GONE);
    }

    /** @throws SubscriberRefused */
    private static function assertConsent(string $consentSource, ?\DateTimeImmutable $consentAt, \DateTimeImmutable $now): void
    {
        if (trim($consentSource) === '') {
            throw new SubscriberRefused('Bitte angeben, woher die Einwilligung kommt.', 'consent_source');
        }
        if ($consentAt !== null && $consentAt > $now) {
            throw new SubscriberRefused('Die Einwilligung kann nicht in der Zukunft liegen.', 'consent_at');
        }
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
