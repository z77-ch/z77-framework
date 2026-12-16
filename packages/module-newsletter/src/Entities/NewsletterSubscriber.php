<?php

namespace Z77\Module\Newsletter\Entities;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Z77\Shared\Attributes\Entity;

/**
 * One address of the installation's own subscriber list (Newsletter › Abonnenten) — what the
 * built-in source `subscribers` sends to ({@see \Z77\Module\Newsletter\Source\SubscriberSource}).
 *
 * `state` is `active` or `unsubscribed`; an unsubscribe also writes a suppression row (decision
 * 13), the subscriber row stays as the record. `consent_source` and `consent_at` record where and
 * when the address was given (S5: paste / CSV import in v1 asks for both; double opt-in later).
 * `letter_salutation` («Briefanrede», owner 2026-12-16) is how a newsletter greets the person, free
 * text; '' = the greeting of the subscriber's language alone ({@see \Z77\Shared\Mail\LetterSalutation}).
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

    public const STATES = [self::STATE_ACTIVE, self::STATE_UNSUBSCRIBED];

    public const EMAIL_LENGTH    = 254;
    public const NAME_LENGTH     = 190;
    public const LANGUAGE_LENGTH = 5;
    public const CONSENT_LENGTH  = 190;
    public const ACTOR_LENGTH    = 80;
    public const LETTER_LENGTH   = 120;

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

    /** Idempotent: the first unsubscribe keeps its time. */
    public function unsubscribe(\DateTimeImmutable $now): void
    {
        if ($this->state !== self::STATE_UNSUBSCRIBED) {
            $this->state          = self::STATE_UNSUBSCRIBED;
            $this->unsubscribedAt = $now;
            $this->updatedAt      = $now;
        }
    }

    /**
     * The operator's edit (Newsletter › Abonnenten, stage 5): name, language and Briefanrede (null = as it is). The address and
     * the consent are the record of WHO agreed WHERE and WHEN — they never change; a new address
     * is a new subscriber with its own consent. `updated_at` moves only when something changed.
     */
    public function change(string $name, string $language, \DateTimeImmutable $now, ?string $letterSalutation = null): void
    {
        $name     = mb_substr(trim($name), 0, self::NAME_LENGTH);
        $language = mb_substr($language, 0, self::LANGUAGE_LENGTH);
        $letter   = $letterSalutation === null ? $this->letterSalutation : mb_substr(trim($letterSalutation), 0, self::LETTER_LENGTH);
        if ($name !== $this->name || $language !== $this->language || $letter !== $this->letterSalutation) {
            $this->name             = $name;
            $this->language         = $language;
            $this->letterSalutation = $letter;
            $this->updatedAt        = $now;
        }
    }

    public function getId(): ?int { return $this->id; }
    public function getEmail(): string { return $this->email; }
    public function getName(): string { return $this->name; }
    public function getLanguage(): string { return $this->language; }
    public function getLetterSalutation(): string { return $this->letterSalutation; }
    public function getState(): string { return $this->state; }
    public function isActive(): bool { return $this->state === self::STATE_ACTIVE; }
    public function getConsentSource(): string { return $this->consentSource; }
    public function getConsentAt(): ?\DateTimeImmutable { return $this->consentAt; }
    public function getUnsubscribedAt(): ?\DateTimeImmutable { return $this->unsubscribedAt; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getCreatedBy(): string { return $this->createdBy; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
}
