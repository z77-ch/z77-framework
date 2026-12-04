<?php

namespace Z77\Module\Newsletter\Entities;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Z77\Module\Newsletter\RecipientView;
use Z77\Module\Newsletter\Source\RecipientCandidate;
use Z77\Shared\Attributes\Entity;

/**
 * One frozen recipient of a newsletter (ADR-062 decision 4): the snapshot of a
 * {@see RecipientCandidate} written at the send click (a scheduled send: at its due time) and
 * never asked from the source again. Its id is what the recipient tokens are derived over.
 *
 *   - the SNAPSHOT: e-mail, name, language, reference, placeholder values (JSON — the column is
 *     `placeholder_values`, VALUES being a reserved word), `excluded_reason` (from the source, a
 *     manual exclusion or the suppression list);
 *   - the STATE `excluded | pending | queued | sent | failed` with `reason` (why a recipient was
 *     refused or failed, «nicht versendbar: …») and the `outbox_source`
 *     (`newsletter:<id>/<recipientId>`) — how the job finds the outbox row and stays idempotent;
 *   - `anonymized_at` (decision 15): the retention job anonymises a row 12 months after the send.
 *     It replaces the e-mail with a per-row filler (`anonymized-<id>@invalid`) so the unique key
 *     (newsletter, e-mail, reference) still holds, and empties name, reference and values.
 *
 * Unique (newsletter_id, email, reference) — the dedupe key; the column collation is
 * case-insensitive, so the lower-cased e-mail of the contract holds in the database too.
 * The snapshot clips what a column cannot hold (an e-mail over 254 characters is invalid anyway
 * and refused at queueing).
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'newsletter_recipient')]
#[ORM\UniqueConstraint(name: 'uniq_newsletter_recipient', columns: ['newsletter_id', 'email', 'reference'])]
#[ORM\Index(name: 'idx_newsletter_recipient_state', columns: ['newsletter_id', 'state'])]
#[ORM\Index(name: 'idx_newsletter_recipient_email', columns: ['email'])]
class NewsletterRecipient
{
    public const EMAIL_LENGTH     = 254;
    public const NAME_LENGTH      = 190;
    public const LANGUAGE_LENGTH  = 5;
    public const EXCLUDED_LENGTH  = 255;
    public const REASON_LENGTH    = 500;
    public const SOURCE_LENGTH    = 128;
    public const VALUES_LENGTH    = 65535;

    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\Column(name: 'newsletter_id')]
    private int $newsletterId;

    #[ORM\Column(length: self::EMAIL_LENGTH)]
    private string $email;

    #[ORM\Column(length: self::NAME_LENGTH)]
    private string $name;

    #[ORM\Column(length: self::LANGUAGE_LENGTH)]
    private string $language;

    #[ORM\Column(length: RecipientCandidate::REFERENCE_LENGTH)]
    private string $reference;

    /** JSON object placeholder name => value. */
    #[ORM\Column(name: 'placeholder_values', type: Types::TEXT, length: self::VALUES_LENGTH)]
    private string $placeholderValues;

    #[ORM\Column(name: 'excluded_reason', length: self::EXCLUDED_LENGTH, nullable: true)]
    private ?string $excludedReason;

    #[ORM\Column(length: 12)]
    private string $state;

    #[ORM\Column(length: self::REASON_LENGTH)]
    private string $reason = '';

    #[ORM\Column(name: 'outbox_source', length: self::SOURCE_LENGTH)]
    private string $outboxSource = '';

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'anonymized_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $anonymizedAt = null;

    /** The snapshot of one candidate: `excluded` when it carries a reason, `pending` otherwise. */
    public function __construct(int $newsletterId, RecipientCandidate $candidate, \DateTimeImmutable $now)
    {
        $this->newsletterId      = $newsletterId;
        $this->email             = mb_substr(trim($candidate->email), 0, self::EMAIL_LENGTH);
        $this->name              = mb_substr(trim($candidate->name), 0, self::NAME_LENGTH);
        $this->language          = mb_substr($candidate->language, 0, self::LANGUAGE_LENGTH);
        $this->reference         = $candidate->reference;
        $this->placeholderValues = (string) json_encode((object) $candidate->values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->excludedReason    = $candidate->excludedReason === null ? null : mb_substr($candidate->excludedReason, 0, self::EXCLUDED_LENGTH);
        $this->state             = $candidate->excludedReason === null ? RecipientView::STATE_PENDING : RecipientView::STATE_EXCLUDED;
        $this->createdAt         = $now;
    }

    public function getId(): ?int { return $this->id; }
    public function getNewsletterId(): int { return $this->newsletterId; }
    public function getEmail(): string { return $this->email; }
    public function getName(): string { return $this->name; }
    public function getLanguage(): string { return $this->language; }
    public function getReference(): string { return $this->reference; }
    public function getExcludedReason(): ?string { return $this->excludedReason; }
    public function getState(): string { return $this->state; }
    public function getReason(): string { return $this->reason; }
    public function getOutboxSource(): string { return $this->outboxSource; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getAnonymizedAt(): ?\DateTimeImmutable { return $this->anonymizedAt; }

    /** @return array<string, string> */
    public function getValues(): array
    {
        $values = json_decode($this->placeholderValues, true);

        return is_array($values) ? array_map('strval', $values) : [];
    }

    /** The project's read-only view. */
    public function view(): RecipientView
    {
        return new RecipientView(
            id: (int) $this->id,
            newsletterId: $this->newsletterId,
            email: $this->email,
            name: $this->name,
            language: $this->language,
            reference: $this->reference,
            values: $this->getValues(),
            excludedReason: $this->excludedReason,
            state: $this->state,
        );
    }
}
