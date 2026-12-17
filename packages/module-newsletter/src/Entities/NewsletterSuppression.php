<?php

namespace Z77\Module\Newsletter\Entities;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Z77\Module\Newsletter\Source\RecipientSource;
use Z77\Shared\Attributes\Entity;

/**
 * The suppression list (ADR-062 decision 13, Newsletter › Marketing-Datensätze › Sperrliste): an address
 * that receives no newsletter of the kinds its reason covers — `undeliverable` every kind,
 * `unsubscribed` `marketing` only. Applied at the freeze and re-checked per recipient at render.
 *
 * One row per address (unique e-mail, case-insensitive by the column collation). An address that
 * is both keeps the wider reason, `undeliverable`, and the flag `unsubscribed` keeps the other fact:
 * the recipient's own «no» to marketing mail outlives the reason, so releasing an undeliverable
 * address narrows it back to `unsubscribed` instead of freeing it — even when its subscriber row is
 * gone (stage 5, owner 2026-12-05). `origin` says where it came from
 * (`newsletter:<id>` for an unsubscribe link or a failed recipient, `backend` for «Adresse
 * sperren», `import`).
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'newsletter_suppression')]
#[ORM\UniqueConstraint(name: 'uniq_newsletter_suppression_email', columns: ['email'])]
class NewsletterSuppression
{
    public const REASON_UNSUBSCRIBED  = 'unsubscribed';
    public const REASON_UNDELIVERABLE = 'undeliverable';

    public const REASONS = [self::REASON_UNSUBSCRIBED, self::REASON_UNDELIVERABLE];

    public const EMAIL_LENGTH  = 254;
    public const ORIGIN_LENGTH = 128;

    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\Column(length: self::EMAIL_LENGTH)]
    private string $email;

    #[ORM\Column(length: 16)]
    private string $reason;

    #[ORM\Column(length: self::ORIGIN_LENGTH)]
    private string $origin;

    /** Whether the recipient unsubscribed (or was unsubscribed) — set once, never cleared by a reason change. */
    #[ORM\Column(options: ['default' => false])]
    private bool $unsubscribed = false;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** @throws \InvalidArgumentException an unknown reason */
    public function __construct(string $email, string $reason, string $origin, \DateTimeImmutable $now)
    {
        if (!in_array($reason, self::REASONS, true)) {
            throw new \InvalidArgumentException("Unknown suppression reason '{$reason}' (" . implode('|', self::REASONS) . ').');
        }
        $this->email        = mb_substr(mb_strtolower(trim($email)), 0, self::EMAIL_LENGTH);
        $this->reason       = $reason;
        $this->origin       = mb_substr($origin, 0, self::ORIGIN_LENGTH);
        $this->createdAt    = $now;
        $this->unsubscribed = $reason === self::REASON_UNSUBSCRIBED;
    }

    /**
     * «Adresse sperren» on an address that only unsubscribed: it keeps the wider reason,
     * `undeliverable`, and the origin of that step; the flag `unsubscribed` stays. No change when it
     * is undeliverable already.
     */
    public function widenToUndeliverable(string $origin): void
    {
        if ($this->reason !== self::REASON_UNDELIVERABLE) {
            $this->reason = self::REASON_UNDELIVERABLE;
            $this->origin = mb_substr($origin, 0, self::ORIGIN_LENGTH);
        }
    }

    /**
     * «Von der Sperrliste nehmen …» on an undeliverable address that also unsubscribed: back to
     * `unsubscribed` — the address may receive service newsletters again, never marketing ones.
     * The caller decides that the recipient unsubscribed (the flag, or a row from before the flag:
     * the subscriber's state); the flag is set either way.
     *
     * @throws \LogicException the row is not undeliverable
     */
    public function narrowToUnsubscribed(string $origin): void
    {
        if ($this->reason !== self::REASON_UNDELIVERABLE) {
            throw new \LogicException("Suppression of {$this->email}: only an undeliverable row narrows to 'unsubscribed'.");
        }
        $this->reason       = self::REASON_UNSUBSCRIBED;
        $this->origin       = mb_substr($origin, 0, self::ORIGIN_LENGTH);
        $this->unsubscribed = true;
    }

    /** Whether this row keeps a newsletter of $kind away (`marketing` | `service`). */
    public function suppresses(string $kind): bool
    {
        return $this->reason === self::REASON_UNDELIVERABLE || $kind === RecipientSource::MARKETING;
    }

    public function getId(): ?int { return $this->id; }
    public function getEmail(): string { return $this->email; }
    public function getReason(): string { return $this->reason; }
    public function getOrigin(): string { return $this->origin; }
    public function isUnsubscribed(): bool { return $this->unsubscribed; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
