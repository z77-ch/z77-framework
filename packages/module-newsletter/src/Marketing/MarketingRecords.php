<?php

namespace Z77\Module\Newsletter\Marketing;

use Z77\Core\DI;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Entities\NewsletterSubscriberDate;
use Z77\Module\Newsletter\Entities\NewsletterSubscriberInterest;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Repositories\NewsletterSubscriberDateRepository;
use Z77\Module\Newsletter\Repositories\NewsletterSubscriberInterestRepository;
use Z77\Module\Newsletter\Repositories\NewsletterSubscriberRepository;
use Z77\Module\Newsletter\Repositories\NewsletterSuppressionRepository;
use Z77\Module\Newsletter\Source\RecipientSource;
use Z77\Module\Newsletter\Unsubscribe\QueuedMails;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The marketing records (ADR-063): one row of `newsletter_subscriber` per e-mail address holds the
 * person's answer to advertising. This is the one writer and the one reader of the
 * answer; no session, no request, no current user.
 *
 *   - {@see refuse()} — a «no» from the unsubscribe link
 *     ({@see \Z77\Module\Newsletter\Unsubscribe\Unsubscriptions}), from the advertising page
 *     ({@see AdvertisingAnswers}) and from «Abmelden …» in the
 *     backend ({@see \Z77\Module\Newsletter\Ui\Subscribers\SubscriberList});
 *   - {@see consentByPerson()} — a yes the PERSON gives on the advertising page or by the link of a
 *     sign-up's confirmation mail (ADR-064): the only one that takes an earlier «no» back;
 *   - {@see recordConsent()} — a yes the OPERATOR records («+ Datensatz», «Einwilligung
 *     erfassen …», the import, the release of a sign-up request), never over a «no»; {@see operatorRefusal()}
 *     says why he cannot;
 *   - {@see reconcile()} — who has a record: every address a provider lists ({@see MarketingProviders},
 *     built in: the active contacts), before every recipient list and on Newsletter › Marketing-Datensätze;
 *   - {@see answer()} — the answer in one word. The suppression list keeps a «no» as well (it
 *     outlives a deleted record), so a «no» in EITHER store is a «no» (decision 15);
 *   - {@see fields()} / {@see setFields()} — the project's fields of a record: periodicity, dates,
 *     interests (decisions 3 and 4), checked against the project's lists ({@see MarketingLists}).
 *     Stored only: nothing in the framework decides by them.
 *
 * Part of the source contract v1.2 (marketing-record-bauplan.md §4): {@see answer()}, {@see fields()} and
 * {@see lists()}. Who may get a newsletter is not decided here but at the gate,
 * {@see \Z77\Module\Newsletter\Mail\Exclusions}.
 */
final class MarketingRecords
{
    public const YES         = 'yes';
    public const NO          = 'no';
    public const NEVER_ASKED = 'never_asked';

    /** What {@see consentByPerson()} did. */
    public const DONE    = 'done';      // the yes is recorded
    public const ALREADY = 'already';   // it was a yes before — nothing changed
    public const BLOCKED = 'blocked';   // the address is `undeliverable` — nothing written

    /** `created_by` of a record a provider's address created: this and the provider's key. */
    public const CREATED_BY = 'marketing:';

    /** Whether {@see exclusively()} runs now. */
    private bool $exclusive = false;

    public function __construct(
        private UnifiedEntityManager $em,
        private QueuedMails $queued,
        private ?MarketingLists $lists = null,
        private ?MarketingProviders $providers = null,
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
        $changed = $this->exclusively(fn(): bool => (bool) $this->em->getTransaction(NewsletterSuppression::class)->run(function () use ($email, $origin, $now): bool {
            $added = $this->suppressions()->addUnsubscribed($email, $origin, $now);
            $left  = $this->subscribers()->refuse($email, $origin, $now);

            return $added || $left;
        }));
        $this->queued->withdraw($email, RecipientSource::MARKETING, QueuedMails::UNSUBSCRIBED);

        return $changed;
    }

    /**
     * A yes the operator records, with its origin and time (owner Q3: required, the caller checks).
     * The address gets an `active` record, or its `never_asked` record becomes one and takes the name,
     * first name, language and Briefanrede given — an empty one is none given, the record keeps what it
     * has. An `active` or `unsubscribed` record is never touched, nor is
     * the suppression list — the caller refuses such an address with the reason before.
     *
     * @return bool whether the yes was recorded; false = the address has an answer already
     */
    public function recordConsent(string $email, string $name, string $language, string $consentSource, \DateTimeImmutable $consentAt, string $actor, \DateTimeImmutable $now, string $letterSalutation = '', string $firstName = ''): bool
    {
        return $this->exclusively(fn(): bool => $this->subscribers()->recordConsent($email, $name, $language, $letterSalutation, $consentSource, $consentAt, $actor, $now, $firstName));
    }

    /**
     * The PERSON says yes to advertising — the caller has the proof that it is the person (the token of
     * a mail to that address, {@see AdvertisingAnswers}). In ONE unit of work the address's «no» goes from
     * the suppression list and its record becomes `active` with origin and time; an address without a
     * record gets one. So after it neither store holds a «no» (decision 15), and the record still shows
     * when the last one was. Idempotent: a yes given before keeps its origin and time.
     *
     * An `undeliverable` address stays blocked, also when it carries the flag `unsubscribed`.
     *
     * Callers: the advertising page and the public sign-up's hand-overs when the PERSON clicked the
     * confirmation link (ADR-064, {@see NewsletterSignUp}) — never a backend screen or an import.
     *
     * @param string $origin `newsletter:<id>` | `signup:<request id>`
     * @param string $name     the full name; for a new record only — an existing one keeps its name and language
     * @param string $firstName        for a new record only (ADR-064 build plan §2.3: a project's hand-over that
     *                                 creates the contact in the same unit of work, before any reconciliation)
     * @param string $letterSalutation for a new record only, as $firstName
     * @return string {@see DONE} | {@see ALREADY} | {@see BLOCKED}
     */
    public function consentByPerson(string $email, string $origin, string $name = '', string $language = '', ?\DateTimeImmutable $now = null, string $firstName = '', string $letterSalutation = ''): string
    {
        $now ??= new \DateTimeImmutable();

        return $this->exclusively(fn(): string => (string) $this->em->getTransaction(NewsletterSuppression::class)->run(function () use ($email, $origin, $name, $language, $now, $firstName, $letterSalutation): string {
            $lifted = $this->suppressions()->removeUnsubscribed($email);
            if ($this->suppressions()->isUndeliverable($email)) {
                return self::BLOCKED;   // one row per address, of another reason: nothing was removed
            }

            return $this->subscribers()->consentByPerson($email, $name, $language, $origin, $now, $lifted, $firstName, $letterSalutation) ? self::DONE : self::ALREADY;
        }));
    }

    /**
     * Whether the address holds a «no» given at or after $since — on its record or on the suppression list. A
     * person's yes that is recorded LATER than it was given asks this first, or it would lift a newer «no»: a
     * sign-up whose hand-over is repeated days after the click ({@see NewsletterSignUp}). A «no» the person has
     * taken back since is held by neither store and does not count.
     *
     * Both times are written by PHP's clock in the installation's time zone, to the second; in the same second
     * the order is unknown and the «no» counts. A caller that writes after it takes {@see exclusively()} around both.
     *
     * Known gap: a second «no» of an address that holds one already keeps the first one's time ({@see refuse()}).
     */
    public function refusedSince(string $email, \DateTimeImmutable $since): bool
    {
        $record = $this->subscribers()->ofEmail($email);
        $times  = [
            $record?->getState() === NewsletterSubscriber::STATE_UNSUBSCRIBED ? $record->getUnsubscribedAt()?->format('Y-m-d H:i:s') : null,
            $this->suppressions()->unsubscribedAt($email),
        ];

        return max(array_map(strval(...), $times)) >= $since->format('Y-m-d H:i:s');
    }

    /**
     * Why the OPERATOR cannot record a yes for the address — null when he can ({@see recordConsent()} would
     * write). In this order: undeliverable, a «no» in either store (only the person takes it back), a yes
     * already. The one wording of the operator's refusal: Newsletter › Marketing-Datensätze
     * ({@see \Z77\Module\Newsletter\Ui\Subscribers\SubscriberList::refusalFor()}) and the release of a
     * sign-up request ({@see NewsletterSignUp}). A caller that writes after it takes {@see exclusively()}
     * around both.
     */
    public function operatorRefusal(string $email): ?string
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
     * Runs the work while no other process writes a record — yes, no, a reconciliation, the fields, the
     * operator's edit or deletion ({@see NewsletterSubscriberRepository::lockWriters()}).
     * A unit of work that records several answers takes it around the WHOLE unit: its rows stay locked
     * until the commit ({@see \Z77\Module\Newsletter\Ui\Subscribers\SubscriberImport::apply()},
     * {@see \Z77\Module\Newsletter\Ui\Subscribers\SubscriberList}).
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function exclusively(callable $work): mixed
    {
        if ($this->exclusive) {
            return $work();
        }
        $locked          = $this->subscribers()->lockWriters();
        $this->exclusive = true;   // also when the lock was not free: waited once, not once per answer
        try {
            return $work();
        } finally {
            $this->exclusive = false;
            if ($locked) {
                $this->subscribers()->unlockWriters();
            }
        }
    }

    /**
     * Every address a provider lists has a record (ADR-063 decisions 5–8 and 15). Called by the one
     * computation of a recipient list ({@see \Z77\Module\Newsletter\Mail\LiveList::candidates()}) and by
     * the list of the records, so also in a GET; when nothing changed it only reads.
     *
     *   1. every provider is asked to the end BEFORE the first write — one that throws aborts the call;
     *   2. an address without a record gets one, `never_asked`, with the provider's name, first name,
     *      language and Briefanrede;
     *   3. a record whose address carries a «no» on the suppression list becomes `unsubscribed`, also
     *      one of step 2;
     *   4. a `never_asked` record whose address is listed with a consent recorded on the CONTACT becomes
     *      `active` with that origin and time (decision 19) — after step 3, so never over a «no». Each
     *      consent counts ONCE: one that a record a provider created holds already is not used again, so
     *      it does not follow a contact to its new address (owner Q7). Goes with the contact's columns (Q10);
     *   5. a `never_asked` record whose address no provider lists any more goes, with its dates and
     *      interests — only one a provider asked in this call had created: the records of a package that
     *      is missing at the moment stay.
     *
     * A record with an answer is never deleted, and only step 3 changes one. No unit of work: each
     * step is right on its own, and the next call finishes what a broken one left. Inside an open
     * unit of work the steps belong to it.
     *
     * @throws \Throwable whatever a provider throws, a broken registry, a failed statement
     */
    public function reconcile(?\DateTimeImmutable $now = null): void
    {
        $now ??= new \DateTimeImmutable();
        // Read here, not in create(): a broken registry of the project must not stop an unsubscribe.
        $providers = $this->providers();
        $records   = $this->subscribers();
        // The records BEFORE the addresses: one that another process creates meanwhile is not in this
        // list and so never looks like a record nobody lists.
        $known    = $providers === [] ? [] : $records->overview();
        $listed   = self::listed($providers);
        $missing  = array_diff_key($listed, $known);
        $creators = array_map(static fn(string $key): string => self::CREATED_BY . $key, array_keys($providers));
        $gone     = array_filter(array_diff_key($known, $listed), static fn(array $record): bool => $record['state'] === NewsletterSubscriber::STATE_NEVER_ASKED && in_array($record['createdBy'], $creators, true));
        $consents = array_filter(
            array_map(static fn(array $entry): ?array => $entry['consent'], $listed),
            static fn(?array $consent, string $email): bool => $consent !== null && ($known[$email]['state'] ?? NewsletterSubscriber::STATE_NEVER_ASKED) === NewsletterSubscriber::STATE_NEVER_ASKED,
            ARRAY_FILTER_USE_BOTH
        );
        if ($consents !== []) {
            $used     = $records->carriedConsents(self::CREATED_BY);
            $consents = array_filter($consents, static fn(array $consent): bool => !isset($used[$consent['source'] . "\n" . $consent['at']]));
        }
        if ($missing === [] && $gone === [] && $consents === [] && !$records->hasRefusalsToAdopt()) {
            return;
        }
        $this->exclusively(static function () use ($records, $missing, $gone, $consents, $now): void {
            // An address new to PHP may have a record for the database (an accent): that one is held too.
            $held = array_flip($records->addUnanswered($missing, $now));
            $records->adoptRefusals($now);
            $records->carryConsents($consents, $now);
            $records->removeUnanswered(array_map(strval(...), array_keys(array_filter($gone, static fn(array $record): bool => !isset($held[$record['id']])))));
        });
    }

    /**
     * The answer the address has again when its record is deleted now and {@see reconcile()} runs.
     *
     * @return string|null {@see YES} (a consent recorded on the contact is carried over again) | {@see NO} |
     *                     {@see NEVER_ASKED}; null = no provider lists the address, the record stays away
     * @throws \Throwable whatever a provider throws, a broken registry
     */
    public function answerAfterDelete(string $email): ?string
    {
        $email = mb_strtolower(trim($email));
        $entry = self::listed($this->providers())[$email] ?? null;
        if ($entry === null) {
            return null;
        }
        if ($this->suppressions()->holdsRefusal($email)) {
            return self::NO;
        }
        $consent = $entry['consent'];

        return $consent !== null && !isset($this->subscribers()->carriedConsents(self::CREATED_BY, $email)[$consent['source'] . "\n" . $consent['at']]) ? self::YES : self::NEVER_ASKED;
    }

    /** @return array<string, AddressProvider> */
    private function providers(): array
    {
        return ($this->providers ??= MarketingProviders::fromModules(DI::getModuleManager()))->all();
    }

    /**
     * @param array<string, AddressProvider> $providers
     * @return array<string, array{address: MarketingAddress, createdBy: string, consent: array{source: string, at: string}|null}>
     *         lower-cased e-mail => the first one listed, with the first consent any of them brings (origin AND
     *         time, as the record stores them); an address the column cannot hold ('' or too long) is left out
     */
    private static function listed(array $providers): array
    {
        $listed = [];
        foreach ($providers as $key => $provider) {
            foreach ($provider->addresses() as $address) {
                if (!$address instanceof MarketingAddress) {
                    throw new \UnexpectedValueException('The address provider ' . $provider::class . ' yielded ' . get_debug_type($address) . ', not a ' . MarketingAddress::class . '.');
                }
                $email = mb_strtolower(trim($address->email));
                if ($email !== '' && mb_strlen($email) <= NewsletterSubscriber::EMAIL_LENGTH) {
                    $listed[$email] ??= ['address' => $address, 'createdBy' => self::CREATED_BY . $key, 'consent' => null];
                    $source = mb_substr(trim($address->consentSource), 0, NewsletterSubscriber::CONSENT_LENGTH);
                    if ($source !== '' && $address->consentAt !== null) {
                        $listed[$email]['consent'] ??= ['source' => $source, 'at' => $address->consentAt->format('Y-m-d H:i:s')];
                    }
                }
            }
        }

        return $listed;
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

    /** The project's three lists — what the screen offers and {@see setFields()} checks against. */
    public function lists(): MarketingLists
    {
        return $this->lists ??= MarketingLists::fromModules(DI::getModuleManager());
    }

    /**
     * The project's fields of a record, as stored — also a key its list no longer holds.
     *
     * @return array{periodicity: string, dates: array<string, \DateTimeImmutable>, interests: list<string>}
     *         periodicity '' = not set; dates label key => day (midnight); both sorted by key
     * @throws \OutOfBoundsException no such record
     */
    public function fields(int $recordId): array
    {
        return [
            'periodicity' => $this->subscribers()->periodicityOf($recordId) ?? throw self::unknown($recordId),
            'dates'       => array_map(static fn(string $day): \DateTimeImmutable => new \DateTimeImmutable($day), $this->dates()->of($recordId)),
            'interests'   => $this->interests()->of($recordId),
        ];
    }

    /**
     * Replaces the project's fields of a record in one unit of work. Every key must be in its list;
     * a stored key that left the list stays when it is passed again unchanged (a date: the same
     * label with the same day) and goes when it is left out. An interest passed twice is stored
     * once. `updated_at` moves only when something changed. The last of two writers wins as a whole;
     * they queue behind {@see exclusively()}.
     *
     * Writes on the connection: a {@see NewsletterSubscriber} loaded before keeps its old
     * `getPeriodicity()` — read {@see fields()} afterwards.
     *
     * @param string $periodicity a key of `marketingPeriodicities`; '' = not set
     * @param array<string, \DateTimeImmutable> $dates label key => day (the time of day is dropped)
     * @param list<string> $interests
     * @throws \InvalidArgumentException a key that is not in its list, or a value of another shape — nothing written
     * @throws \OutOfBoundsException no such record
     */
    public function setFields(int $recordId, string $periodicity, array $dates, array $interests, \DateTimeImmutable $now): void
    {
        $days      = self::days($dates);
        $interests = self::keys($interests);
        // Read here, not in create(): a broken list of the project must not stop an unsubscribe.
        $lists = $this->lists();
        $this->exclusively(fn() => $this->em->getTransaction(NewsletterSubscriber::class)->run(function () use ($recordId, $periodicity, $days, $interests, $lists, $now): void {
            $stored = $this->subscribers()->periodicityOf($recordId, true) ?? throw self::unknown($recordId);
            if ($periodicity !== '' && $periodicity !== $stored) {
                self::assertListed([$periodicity], $lists->periodicities(), MarketingLists::PERIODICITIES);
            }
            self::assertListed(array_keys(array_diff_assoc($days, $this->dates()->of($recordId))), $lists->dateLabels(), MarketingLists::DATE_LABELS);
            self::assertListed(array_diff($interests, $this->interests()->of($recordId)), $lists->interests(), MarketingLists::INTERESTS);

            $changed = $this->dates()->replace($recordId, $days);
            $changed = $this->interests()->replace($recordId, $interests) || $changed;
            if ($changed || $periodicity !== $stored) {
                $this->subscribers()->writePeriodicity($recordId, $periodicity, $now);
            }
        }));
    }

    /**
     * @param array<mixed> $dates
     * @return array<string, string> label key => Y-m-d
     */
    private static function days(array $dates): array
    {
        $days = [];
        foreach ($dates as $label => $date) {
            if (!is_string($label) || !$date instanceof \DateTimeImmutable) {
                throw new \InvalidArgumentException('The dates of a marketing record are label key => DateTimeImmutable, got ' . var_export($label, true) . ' => ' . get_debug_type($date) . '.');
            }
            $days[$label] = $date->format('Y-m-d');
            if (preg_match('/^[1-9]\d{3}-/', $days[$label]) !== 1) {
                throw new \InvalidArgumentException("The date '{$label}' of a marketing record needs a year from 1000 to 9999, got {$days[$label]}.");
            }
        }

        return $days;
    }

    /**
     * @param array<mixed> $interests
     * @return list<string> each once
     */
    private static function keys(array $interests): array
    {
        if (!array_is_list($interests) || array_filter($interests, is_string(...)) !== $interests) {
            throw new \InvalidArgumentException('The interests of a marketing record are a list of keys.');
        }

        return array_values(array_unique($interests));
    }

    /**
     * @param array<string> $keys
     * @param array<string, string> $list key => label
     */
    private static function assertListed(array $keys, array $list, string $configKey): void
    {
        foreach ($keys as $key) {
            if (!isset($list[$key])) {
                throw new \InvalidArgumentException("'{$key}' is not in the list {$configKey}.");
            }
        }
    }

    private static function unknown(int $recordId): \OutOfBoundsException
    {
        return new \OutOfBoundsException("There is no marketing record {$recordId}.");
    }

    private function suppressions(): NewsletterSuppressionRepository
    {
        return $this->em->getRepository(NewsletterSuppression::class);
    }

    private function subscribers(): NewsletterSubscriberRepository
    {
        return $this->em->getRepository(NewsletterSubscriber::class);
    }

    private function dates(): NewsletterSubscriberDateRepository
    {
        return $this->em->getRepository(NewsletterSubscriberDate::class);
    }

    private function interests(): NewsletterSubscriberInterestRepository
    {
        return $this->em->getRepository(NewsletterSubscriberInterest::class);
    }
}
