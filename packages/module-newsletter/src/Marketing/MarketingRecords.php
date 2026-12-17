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
 * person's answer to advertising. This is the one writer of the «no» and the one reader of the
 * answer; no session, no request, no current user.
 *
 *   - {@see refuse()} — a «no» from the unsubscribe link
 *     ({@see \Z77\Module\Newsletter\Unsubscribe\Unsubscriptions}) and from «Abmelden …» in the
 *     backend ({@see \Z77\Module\Newsletter\Ui\Subscribers\SubscriberList});
 *   - {@see answer()} — the answer in one word. The suppression list keeps a «no» as well (it
 *     outlives a deleted record), so a «no» in EITHER store is a «no» (decision 15);
 *   - {@see fields()} / {@see setFields()} — the project's fields of a record: periodicity, dates,
 *     interests (decisions 3 and 4), checked against the project's lists ({@see MarketingLists}).
 *     Stored only: nothing in the framework decides by them.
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
        private ?MarketingLists $lists = null,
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
     * once. `updated_at` moves only when something changed. The last of two writers wins as a whole.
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
        $lists = $this->lists ??= MarketingLists::fromModules(DI::getModuleManager());
        $this->em->getTransaction(NewsletterSubscriber::class)->run(function () use ($recordId, $periodicity, $days, $interests, $lists, $now): void {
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
        });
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
