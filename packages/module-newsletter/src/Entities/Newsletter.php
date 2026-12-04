<?php

namespace Z77\Module\Newsletter\Entities;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Z77\Module\Newsletter\NewsletterView;
use Z77\Module\Newsletter\Source\RecipientSource;
use Z77\Module\Newsletter\Tokens\RecipientTokens;
use Z77\Shared\Attributes\Entity;

/**
 * One newsletter — a draft, a template, or a send (ADR-062). Table `newsletter`; the mapping IS
 * the table definition, the module's migration creates it identically (`z77-db diff` stays
 * quiet).
 *
 * What a row carries:
 *
 *   - the CONTENT: title (the operator's name for it), subject, preheader, the blocks as JSON
 *     (a list of `{type, data}` in the shared block format, ADR-011) — frozen from `scheduled` on;
 *   - the SENDER identity as a snapshot, the outbox's shape: the backend user, display name and
 *     address («Senden als»), all empty for the account's own identity;
 *   - the RECIPIENTS' origin: the source key and its parameters (JSON), and the `kind` the source
 *     declared (`marketing` | `service`, decision 13) — stamped from the source class, never
 *     chosen by the operator;
 *   - the STATE `draft → scheduled → sending → sent`, plus `closed` (decision 6), with the times
 *     `scheduled_at` (a «Senden am»), `send_started_at` (the freeze), `sent_at` (every outbox row
 *     terminal — the start of the retention period, decision 15), `closed_at` / `closed_by`;
 *   - the `secret` the recipient tokens are derived from ({@see RecipientTokens}) — 32 random
 *     bytes as hex, never shown, a copy gets its own; `links_until` ends the recipient links;
 *   - `redirect_to`: the test inbox when the send was decided on a non-production door (decision
 *     12) — '' for a real send. Non-empty = a TEST SEND, its tokens resolve with `isTest`;
 *   - `is_template`: a template (decision 3: «Als Vorlage speichern», «Neu aus Vorlage»).
 *
 * No foreign keys point here: the recipient and exclusion rows carry `newsletter_id` as a plain
 * column (bulk-written at the freeze, read by id).
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'newsletter')]
#[ORM\Index(name: 'idx_newsletter_state', columns: ['state', 'scheduled_at'])]
#[ORM\Index(name: 'idx_newsletter_template', columns: ['is_template'])]
class Newsletter
{
    public const TITLE_LENGTH     = 190;
    public const SUBJECT_LENGTH   = 255;
    public const PREHEADER_LENGTH = 255;
    public const NAME_LENGTH      = 190;
    public const EMAIL_LENGTH     = 254;
    public const ACTOR_LENGTH     = 80;
    public const SOURCE_KEY_LENGTH = 64;

    /** MEDIUMTEXT — the blocks JSON with long texts. */
    public const BLOCKS_LENGTH = 16777215;

    /** TEXT — the source parameters JSON. */
    public const PARAMETERS_LENGTH = 65535;

    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\Column(length: self::TITLE_LENGTH)]
    private string $title;

    #[ORM\Column(length: self::SUBJECT_LENGTH)]
    private string $subject = '';

    /** The line a mail client shows after the subject; '' = none. */
    #[ORM\Column(length: self::PREHEADER_LENGTH)]
    private string $preheader = '';

    /** JSON list of blocks `{type, data}`. */
    #[ORM\Column(type: Types::TEXT, length: self::BLOCKS_LENGTH)]
    private string $blocks = '[]';

    #[ORM\Column(name: 'sender_user_id', nullable: true)]
    private ?int $senderUserId = null;

    #[ORM\Column(name: 'sender_name', length: self::NAME_LENGTH)]
    private string $senderName = '';

    #[ORM\Column(name: 'sender_email', length: self::EMAIL_LENGTH)]
    private string $senderEmail = '';

    #[ORM\Column(name: 'source_key', length: self::SOURCE_KEY_LENGTH)]
    private string $sourceKey;

    /** JSON object of the source's parameter values. */
    #[ORM\Column(name: 'source_parameters', type: Types::TEXT, length: self::PARAMETERS_LENGTH)]
    private string $sourceParameters = '{}';

    #[ORM\Column(length: 12)]
    private string $kind;

    #[ORM\Column(length: 12)]
    private string $state = NewsletterView::STATE_DRAFT;

    #[ORM\Column(length: RecipientTokens::SECRET_LENGTH)]
    private string $secret;

    #[ORM\Column(name: 'links_until', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $linksUntil = null;

    #[ORM\Column(name: 'scheduled_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $scheduledAt = null;

    #[ORM\Column(name: 'send_started_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $sendStartedAt = null;

    #[ORM\Column(name: 'sent_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $sentAt = null;

    #[ORM\Column(name: 'closed_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    #[ORM\Column(name: 'closed_by', length: self::ACTOR_LENGTH)]
    private string $closedBy = '';

    /** The test inbox of a send decided on a non-production door; '' = a real send. */
    #[ORM\Column(name: 'redirect_to', length: self::EMAIL_LENGTH)]
    private string $redirectTo = '';

    #[ORM\Column(name: 'is_template')]
    private bool $isTemplate = false;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'created_by', length: self::ACTOR_LENGTH)]
    private string $createdBy;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(name: 'updated_by', length: self::ACTOR_LENGTH)]
    private string $updatedBy;

    /** A new draft with its own secret. @throws \InvalidArgumentException a kind that is neither marketing nor service */
    public function __construct(string $title, string $sourceKey, string $kind, string $actor, \DateTimeImmutable $now)
    {
        if ($kind !== RecipientSource::MARKETING && $kind !== RecipientSource::SERVICE) {
            throw new \InvalidArgumentException("Unknown newsletter kind '{$kind}' (marketing|service).");
        }
        $this->title     = mb_substr(trim($title), 0, self::TITLE_LENGTH);
        $this->sourceKey = $sourceKey;
        $this->kind      = $kind;
        $this->secret    = RecipientTokens::newSecret();
        $this->createdAt = $this->updatedAt = $now;
        $this->createdBy = $this->updatedBy = mb_substr($actor, 0, self::ACTOR_LENGTH);
    }

    public function getId(): ?int { return $this->id; }
    public function getTitle(): string { return $this->title; }
    public function getSubject(): string { return $this->subject; }
    public function getPreheader(): string { return $this->preheader; }
    public function getSenderUserId(): ?int { return $this->senderUserId; }
    public function getSenderName(): string { return $this->senderName; }
    public function getSenderEmail(): string { return $this->senderEmail; }
    public function getSourceKey(): string { return $this->sourceKey; }
    public function getKind(): string { return $this->kind; }
    public function getState(): string { return $this->state; }
    public function getLinksUntil(): ?\DateTimeImmutable { return $this->linksUntil; }
    public function getScheduledAt(): ?\DateTimeImmutable { return $this->scheduledAt; }
    public function getSendStartedAt(): ?\DateTimeImmutable { return $this->sendStartedAt; }
    public function getSentAt(): ?\DateTimeImmutable { return $this->sentAt; }
    public function getClosedAt(): ?\DateTimeImmutable { return $this->closedAt; }
    public function getClosedBy(): string { return $this->closedBy; }
    public function getRedirectTo(): string { return $this->redirectTo; }
    public function isTemplate(): bool { return $this->isTemplate; }
    public function isTestSend(): bool { return $this->redirectTo !== ''; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getCreatedBy(): string { return $this->createdBy; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
    public function getUpdatedBy(): string { return $this->updatedBy; }

    /** @return list<array> */
    public function getBlocks(): array
    {
        $blocks = json_decode($this->blocks, true);

        return is_array($blocks) ? array_values($blocks) : [];
    }

    /** @return array<string, mixed> */
    public function getSourceParameters(): array
    {
        $parameters = json_decode($this->sourceParameters, true);

        return is_array($parameters) ? $parameters : [];
    }

    /** The recipient tokens of this newsletter. */
    public function tokens(): RecipientTokens
    {
        return new RecipientTokens($this->secret);
    }

    /** The project's read-only view — no secret, no blocks. */
    public function view(): NewsletterView
    {
        return new NewsletterView(
            id: (int) $this->id,
            title: $this->title,
            subject: $this->subject,
            state: $this->state,
            sourceKey: $this->sourceKey,
            sourceParameters: $this->getSourceParameters(),
            kind: $this->kind,
            isTestSend: $this->isTestSend(),
            linksUntil: $this->linksUntil,
            sendStartedAt: $this->sendStartedAt,
            closedAt: $this->closedAt,
        );
    }
}
