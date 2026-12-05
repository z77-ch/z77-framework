<?php

namespace Z77\Module\Newsletter\Entities;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Z77\Module\Newsletter\Source\RecipientSource;
use Z77\Shared\Attributes\Entity;

/**
 * The suppression list (ADR-062 decision 13, Newsletter › Abonnenten › Sperrliste): an address
 * that receives no newsletter of the kinds its reason covers — `undeliverable` every kind,
 * `unsubscribed` `marketing` only. Applied at the freeze and re-checked per recipient at render.
 *
 * One row per address (unique e-mail, case-insensitive by the column collation). An address that
 * is both keeps the wider reason, `undeliverable`. `origin` says where it came from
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

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** @throws \InvalidArgumentException an unknown reason */
    public function __construct(string $email, string $reason, string $origin, \DateTimeImmutable $now)
    {
        if (!in_array($reason, self::REASONS, true)) {
            throw new \InvalidArgumentException("Unknown suppression reason '{$reason}' (" . implode('|', self::REASONS) . ').');
        }
        $this->email     = mb_substr(mb_strtolower(trim($email)), 0, self::EMAIL_LENGTH);
        $this->reason    = $reason;
        $this->origin    = mb_substr($origin, 0, self::ORIGIN_LENGTH);
        $this->createdAt = $now;
    }

    /**
     * «Adresse sperren» on an address that only unsubscribed: it keeps the wider reason,
     * `undeliverable`, and the origin of that step. No change when it is undeliverable already.
     */
    public function widenToUndeliverable(string $origin): void
    {
        if ($this->reason !== self::REASON_UNDELIVERABLE) {
            $this->reason = self::REASON_UNDELIVERABLE;
            $this->origin = mb_substr($origin, 0, self::ORIGIN_LENGTH);
        }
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
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
