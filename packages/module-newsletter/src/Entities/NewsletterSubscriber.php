<?php

namespace Z77\Module\Newsletter\Entities;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Z77\Module\Newsletter\Marketing\MarketingLists;
use Z77\Shared\Attributes\Entity;

/**
 * The marketing record of one e-mail address (ADR-063; table and class keep the name from when it
 * was only the subscriber list). `state` is the person's answer to advertising:
 *
 *   - `active` — yes. `consent_source` and `consent_at` record where and when it was given (S5:
 *     paste / CSV import asks for both). Only these rows are in the built-in source `subscribers`
 *     ({@see \Z77\Module\Newsletter\Source\SubscriberSource});
 *   - `unsubscribed` — no. `refused_source` and `unsubscribed_at` record where and when ('' = a «no»
 *     whose origin was not recorded). A «no» also writes a suppression row (ADR-062 decision 13);
 *     every «no» goes through {@see \Z77\Module\Newsletter\Marketing\MarketingRecords::refuse()};
 *   - `never_asked` — no answer yet: no recipient of advertising. Created and removed by
 *     {@see \Z77\Module\Newsletter\Marketing\MarketingRecords::reconcile()} only, for the addresses
 *     the providers list (every active contact); `created_by` is then `marketing:<provider key>`.
 *
 * All of them are on Newsletter › Marketing-Datensätze.
 * The record keeps the last yes AND the last no; there is no history.
 * `letter_salutation` («Briefanrede», owner 2026-12-16) is how a newsletter greets the person, free
 * text; '' = the greeting of the subscriber's language alone ({@see \Z77\Shared\Mail\LetterSalutation}).
 * `name` is the full name, `first_name` the first name alone — the contact's, copied when the record was
 * created, or as typed; only the screen reads it (ADR-063 decision 13: `{vorname}`).
 * `periodicity`, the dates ({@see NewsletterSubscriberDate}) and the interests
 * ({@see NewsletterSubscriberInterest}) are the project's fields: stored, never evaluated here, written
 * by {@see \Z77\Module\Newsletter\Marketing\MarketingRecords::setFields()} only.
 * One row per address — unique e-mail, case-insensitive by the column collation.
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'newsletter_subscriber')]
#[ORM\UniqueConstraint(name: 'uniq_newsletter_subscriber_email', columns: ['email'])]
#[ORM\Index(name: 'idx_newsletter_subscriber_state', columns: ['state'])]
class NewsletterSubscriber
{
    public const STATE_ACTIVE       = 'active';
    public const STATE_UNSUBSCRIBED = 'unsubscribed';
    public const STATE_NEVER_ASKED  = 'never_asked';

    public const STATES = [self::STATE_ACTIVE, self::STATE_UNSUBSCRIBED, self::STATE_NEVER_ASKED];

    public const EMAIL_LENGTH    = 254;
    public const NAME_LENGTH     = 190;
    public const LANGUAGE_LENGTH = 5;
    public const CONSENT_LENGTH  = 190;
    public const ACTOR_LENGTH    = 80;
    public const LETTER_LENGTH   = 120;
    public const REFUSED_LENGTH  = 128;

    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\Column(length: self::EMAIL_LENGTH)]
    private string $email;

    #[ORM\Column(length: self::NAME_LENGTH)]
    private string $name;

    /** '' = the installation default. */
    #[ORM\Column(length: self::LANGUAGE_LENGTH)]
    private string $language;

    #[ORM\Column(length: 12)]
    private string $state = self::STATE_ACTIVE;

    /** Where the consent was given («Anmeldeformular Messe 2026», «CSV-Import Kundenliste»). */
    #[ORM\Column(name: 'consent_source', length: self::CONSENT_LENGTH)]
    private string $consentSource;

    #[ORM\Column(name: 'consent_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $consentAt;

    #[ORM\Column(name: 'unsubscribed_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $unsubscribedAt = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'created_by', length: self::ACTOR_LENGTH)]
    private string $createdBy;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    /** «Briefanrede» — how the mail greets this person; '' = the language's greeting alone. */
    #[ORM\Column(name: 'letter_salutation', length: self::LETTER_LENGTH, options: ['default' => ''])]
    private string $letterSalutation = '';

    /** Where the «no» came from (`newsletter:<id>`, `backend`); '' = no «no», or its origin is not recorded. */
    #[ORM\Column(name: 'refused_source', length: self::REFUSED_LENGTH, options: ['default' => ''])]
    private string $refusedSource = '';

    /** How often the person wants mail — a key of the project's list `marketingPeriodicities`; '' = not set. */
    #[ORM\Column(length: MarketingLists::KEY_LENGTH, options: ['default' => ''])]
    private string $periodicity = '';

    /** The first name alone ({vorname}); '' = not known. `name` is the full name. */
    #[ORM\Column(name: 'first_name', length: self::NAME_LENGTH, options: ['default' => ''])]
    private string $firstName = '';

    public function __construct(
        string $email,
        string $name,
        string $language,
        string $consentSource,
        ?\DateTimeImmutable $consentAt,
        string $actor,
        \DateTimeImmutable $now,
        string $letterSalutation = '',
    ) {
        $this->email         = mb_substr(mb_strtolower(trim($email)), 0, self::EMAIL_LENGTH);
        $this->name          = mb_substr(trim($name), 0, self::NAME_LENGTH);
        $this->language      = mb_substr($language, 0, self::LANGUAGE_LENGTH);
        $this->consentSource = mb_substr(trim($consentSource), 0, self::CONSENT_LENGTH);
        $this->consentAt     = $consentAt;
        $this->createdAt     = $this->updatedAt = $now;
        $this->createdBy     = mb_substr($actor, 0, self::ACTOR_LENGTH);
        $this->letterSalutation = mb_substr(trim($letterSalutation), 0, self::LETTER_LENGTH);
    }

    /** Idempotent: the first unsubscribe keeps its time and its origin. */
    public function unsubscribe(\DateTimeImmutable $now, string $origin = ''): void
    {
        if ($this->state !== self::STATE_UNSUBSCRIBED) {
            $this->state          = self::STATE_UNSUBSCRIBED;
            $this->unsubscribedAt = $now;
            $this->refusedSource  = mb_substr($origin, 0, self::REFUSED_LENGTH);
            $this->updatedAt      = $now;
        }
    }

    /**
     * The operator's edit (Newsletter › Marketing-Datensätze): full name, language, Briefanrede and first
     * name (null = as it is). The address and the answer are the record of WHO answered WHERE and WHEN —
     * they never change here. `updated_at` moves only when something changed.
     */
    public function change(string $name, string $language, \DateTimeImmutable $now, ?string $letterSalutation = null, ?string $firstName = null): void
    {
        $name     = mb_substr(trim($name), 0, self::NAME_LENGTH);
        $language = mb_substr($language, 0, self::LANGUAGE_LENGTH);
        $letter   = $letterSalutation === null ? $this->letterSalutation : mb_substr(trim($letterSalutation), 0, self::LETTER_LENGTH);
        $first    = $firstName === null ? $this->firstName : mb_substr(trim($firstName), 0, self::NAME_LENGTH);
        if ($name !== $this->name || $language !== $this->language || $letter !== $this->letterSalutation || $first !== $this->firstName) {
            $this->name             = $name;
            $this->language         = $language;
            $this->letterSalutation = $letter;
            $this->firstName        = $first;
            $this->updatedAt        = $now;
        }
    }

    /**
     * The full name of the two fields «Vorname» and «Name». A name that already holds the first name
     * («Muster Anna», «Anna Muster») is the full name as it is.
     */
    public static function fullName(string $firstName, string $name): string
    {
        $first = trim($firstName);
        $name  = trim($name);
        if ($first === '' || $name === '') {
            return $first . $name;
        }

        return $name !== $first && str_contains(' ' . $name . ' ', ' ' . $first . ' ') ? $name : $first . ' ' . $name;
    }

    /** The name beside the first name: the full name without the first name in front of it, else the full name. */
    public function getNameAfterFirst(): string
    {
        if ($this->firstName === '') {
            return $this->name;
        }

        return match (true) {
            $this->name === $this->firstName                        => '',
            str_starts_with($this->name, $this->firstName . ' ')    => ltrim(substr($this->name, strlen($this->firstName))),
            default                                                 => $this->name,
        };
    }

    public function getId(): ?int { return $this->id; }
    public function getEmail(): string { return $this->email; }
    public function getName(): string { return $this->name; }
    public function getFirstName(): string { return $this->firstName; }
    public function getLanguage(): string { return $this->language; }
    public function getLetterSalutation(): string { return $this->letterSalutation; }
    public function getState(): string { return $this->state; }
    public function isActive(): bool { return $this->state === self::STATE_ACTIVE; }
    public function getConsentSource(): string { return $this->consentSource; }
    public function getConsentAt(): ?\DateTimeImmutable { return $this->consentAt; }
    public function getUnsubscribedAt(): ?\DateTimeImmutable { return $this->unsubscribedAt; }
    public function getRefusedSource(): string { return $this->refusedSource; }
    public function getPeriodicity(): string { return $this->periodicity; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getCreatedBy(): string { return $this->createdBy; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
}
