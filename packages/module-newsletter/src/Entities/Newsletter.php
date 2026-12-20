<?php

namespace Z77\Module\Newsletter\Entities;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Z77\Module\Newsletter\NewsletterView;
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
 *     (a list of `{type, key?, ...fields}` — the shared block format the block editor posts, ADR-011;
 *     a block receives its fields without `type` / `key`) — frozen from `scheduled` on;
 *   - the SENDER identity as a snapshot, the outbox's shape: the backend user, display name and
 *     address («Senden als»), written by the send with its transition (the identity chosen in the
 *     send dialog, NEWSLETTER-SENDER-001) — on a draft the one of the last test mail, which the
 *     dialogs propose (NEWSLETTER-SENDER-003); empty on a new draft and a copy; all empty = the
 *     account's own name;
 *   - the RECIPIENTS' origin: the source key and its parameters (JSON);
 *   - the ART the operator chose, `basis` (`opt_in` | `service`; `customer` in a row written before
 *     contract v1.2 — every write stores `opt_in` for it, ADR-063 decision 11), and the `kind` DERIVED from it on every write
 *     (`opt_in` / `customer` → `marketing`, `service` → `service`) — `kind` keeps its one meaning
 *     «advertising or not» for the unsubscribe side and for an older release reading the row;
 *   - the STATE `draft → scheduled → sending → sent`, plus `closed` (decision 6), with the times
 *     `scheduled_at` (a «Senden am»), `send_started_at` (the freeze), `sent_at` (every outbox row
 *     terminal — the start of the retention period, decision 15), `closed_at` / `closed_by`;
 *   - the `secret` the recipient tokens are derived from ({@see RecipientTokens}) — 32 random
 *     bytes as hex, never shown, a copy gets its own; `links_until` ends the recipient links;
 *   - `redirect_to`: the test inbox when the send was decided on a non-production door (decision
 *     12) — '' for a real send. Non-empty = a TEST SEND, its tokens resolve with `isTest`;
 *   - `is_template`: a template (decision 3: «Als Vorlage speichern», «Neu aus Vorlage»).
 *
 * The send's columns (state, the times, `redirect_to`, `links_until`, `closed_by`) move only through
 * the conditional transitions of {@see \Z77\Module\Newsletter\Repositories\NewsletterRepository}
 * (stage 3) — a job and a click racing for the same newsletter cannot both win; this entity writes
 * the content of a draft.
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

    /** JSON list of blocks `{type, key?, ...fields}`. */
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

    /** Derived from `basis` on every write (R1); what the unsubscribe side and an older release read. */
    #[ORM\Column(length: 12)]
    private string $kind;

    /**
     * The Art the operator chose (opt_in | service; customer in history). '' = a row an older release inserted
     * after the migration (expand only — `next` and `current` share the database): read as the
     * mapping of `kind` ({@see getBasis()}).
     */
    #[ORM\Column(length: 12, options: ['default' => ''])]
    private string $basis = '';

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

    /** A new draft with its own secret. @throws \InvalidArgumentException a basis that is none of opt_in, customer, service */
    public function __construct(string $title, string $sourceKey, string $basis, string $actor, \DateTimeImmutable $now)
    {
        $basis           = self::writableBasis($basis);
        $this->title     = mb_substr(trim($title), 0, self::TITLE_LENGTH);
        $this->sourceKey = $sourceKey;
        $this->basis     = $basis;
        $this->kind      = NewsletterView::kindOfBasis($basis);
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

    /**
     * The Art (opt_in | customer | service). A row without one ('' — inserted by an older release)
     * or whose `kind` an older release changed since (`changeSource()` there writes `kind` alone)
     * reads as the mapping of `kind`: the newer write wins, and `kind` and the basis always agree.
     */
    public function getBasis(): string
    {
        return $this->basis !== '' && NewsletterView::kindOfBasis($this->basis) === $this->kind
            ? $this->basis
            : NewsletterView::basisOfKind($this->kind);
    }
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

    /**
     * The content of a DRAFT or a template: subject, preheader (one line each, clipped to the
     * column) and the blocks (a list of `{type, …fields}` arrays — validated by the caller against
     * the block schemas). Content is frozen from `scheduled` on (decision 6).
     *
     * @param list<array<string, mixed>> $blocks
     * @throws \LogicException the newsletter is no longer a draft
     */
    public function setContent(string $subject, string $preheader, array $blocks, string $actor, \DateTimeImmutable $now): void
    {
        if ($this->state !== NewsletterView::STATE_DRAFT) {
            throw new \LogicException("Newsletter {$this->id} is '{$this->state}' — its content is frozen from 'scheduled' on.");
        }
        $line = static fn(string $s, int $max): string => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $s)), 0, $max);
        $this->subject   = $line($subject, self::SUBJECT_LENGTH);
        $this->preheader = $line($preheader, self::PREHEADER_LENGTH);
        $this->blocks    = (string) json_encode(array_values(array_filter($blocks, 'is_array')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->touch($actor, $now);
    }

    /** The source's parameter values of a DRAFT, as the parameter form stored them. @throws \LogicException not a draft */
    public function setSourceParameters(array $parameters, string $actor, \DateTimeImmutable $now): void
    {
        if ($this->state !== NewsletterView::STATE_DRAFT) {
            throw new \LogicException("Newsletter {$this->id} is '{$this->state}' — its recipients are frozen from 'scheduled' on.");
        }
        $this->sourceParameters = (string) json_encode((object) $parameters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->touch($actor, $now);
    }

    /**
     * The operator's name for it (the list, the window title — never in the mail), one line,
     * clipped to the column; '' keeps the old title. Like the content: a DRAFT or a template only.
     *
     * @throws \LogicException the newsletter is no longer a draft
     */
    public function setTitle(string $title, string $actor, \DateTimeImmutable $now): void
    {
        if ($this->state !== NewsletterView::STATE_DRAFT) {
            throw new \LogicException("Newsletter {$this->id} is '{$this->state}' — its title is frozen from 'scheduled' on.");
        }
        $title = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $title)), 0, self::TITLE_LENGTH);
        if ($title !== '' && $title !== $this->title) {
            $this->title = $title;
            $this->touch($actor, $now);
        }
    }

    /**
     * Makes this (new, unsaved or draft) row a TEMPLATE — «Als Vorlage speichern» (decision 3)
     * writes a COPY of a newsletter and marks the copy; a template is never sent (`SendCheck`).
     *
     * @throws \LogicException the newsletter is no draft
     */
    public function markAsTemplate(string $actor, \DateTimeImmutable $now): void
    {
        if ($this->state !== NewsletterView::STATE_DRAFT) {
            throw new \LogicException("Newsletter {$this->id} is '{$this->state}' — only a draft can become a template.");
        }
        $this->isTemplate = true;
        $this->touch($actor, $now);
    }

    /**
     * Another recipient SOURCE for a draft (the recipient tab's select): the key, the Art (the
     * caller's — the posted one, else the new source's default), the parameters back to the new
     * source's defaults.
     *
     * @throws \LogicException the newsletter is no draft
     * @throws \InvalidArgumentException a basis that is none of opt_in, customer, service
     */
    public function changeSource(string $sourceKey, string $basis, string $actor, \DateTimeImmutable $now): void
    {
        if ($this->state !== NewsletterView::STATE_DRAFT) {
            throw new \LogicException("Newsletter {$this->id} is '{$this->state}' — its recipients are frozen from 'scheduled' on.");
        }
        $basis                  = self::writableBasis($basis);
        $this->sourceKey        = $sourceKey;
        $this->basis            = $basis;
        $this->kind             = NewsletterView::kindOfBasis($basis);
        $this->sourceParameters = '{}';
        $this->touch($actor, $now);
    }

    /**
     * The Art of a DRAFT (the select «Art» on the tab «Empfänger») — part of what `scheduled`
     * freezes. `kind` follows (R1). No change, no touch.
     *
     * @throws \LogicException the newsletter is no draft
     * @throws \InvalidArgumentException a basis that is none of opt_in, customer, service
     */
    public function setBasis(string $basis, string $actor, \DateTimeImmutable $now): void
    {
        if ($this->state !== NewsletterView::STATE_DRAFT) {
            throw new \LogicException("Newsletter {$this->id} is '{$this->state}' — its recipients are frozen from 'scheduled' on.");
        }
        $basis = self::writableBasis($basis);
        if ($basis === $this->getBasis()) {
            return;
        }
        $this->basis = $basis;
        $this->kind  = NewsletterView::kindOfBasis($basis);
        $this->touch($actor, $now);
    }

    /**
     * «Senden als» as a snapshot; all empty = the account's own identity. The screens never call it —
     * the send stores the dialog's choice with its transition (`NewsletterRepository::schedule()` /
     * `claimFreeze()`); kept for code that prepares a row (a harness).
     */
    public function setSender(?int $userId, string $name, string $email, string $actor, \DateTimeImmutable $now): void
    {
        $this->senderUserId = $userId;
        $this->senderName   = mb_substr(trim($name), 0, self::NAME_LENGTH);
        $this->senderEmail  = mb_substr(trim($email), 0, self::EMAIL_LENGTH);
        $this->touch($actor, $now);
    }

    /** What is stored for $basis. @throws \InvalidArgumentException none of opt_in, customer, service */
    private static function writableBasis(string $basis): string
    {
        if (!in_array($basis, NewsletterView::BASES, true)) {
            throw new \InvalidArgumentException("Unknown newsletter basis '{$basis}' (" . implode('|', NewsletterView::BASES) . ').');
        }

        return NewsletterView::writableBasis($basis);
    }

    private function touch(string $actor, \DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
        $this->updatedBy = mb_substr($actor, 0, self::ACTOR_LENGTH);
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
            basis: $this->getBasis(),
        );
    }
}
