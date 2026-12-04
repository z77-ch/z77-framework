<?php

namespace Z77\Module\Newsletter\Entities;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Z77\Module\Newsletter\Source\RecipientCandidate;
use Z77\Shared\Attributes\Entity;

/**
 * A manual exclusion in a draft (ADR-062 decision 4): the operator unticked one recipient of the
 * LIVE list. Kept by e-mail + reference — the dedupe key — because a draft has no frozen rows
 * yet; applied at the freeze («manuell ausgeschlossen»). Unique per newsletter.
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'newsletter_exclusion')]
#[ORM\UniqueConstraint(name: 'uniq_newsletter_exclusion', columns: ['newsletter_id', 'email', 'reference'])]
class NewsletterExclusion
{
    public const EMAIL_LENGTH = 254;
    public const ACTOR_LENGTH = 80;

    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\Column(name: 'newsletter_id')]
    private int $newsletterId;

    #[ORM\Column(length: self::EMAIL_LENGTH)]
    private string $email;

    #[ORM\Column(length: RecipientCandidate::REFERENCE_LENGTH)]
    private string $reference;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'created_by', length: self::ACTOR_LENGTH)]
    private string $createdBy;

    public function __construct(int $newsletterId, string $email, string $reference, string $actor, \DateTimeImmutable $now)
    {
        if (mb_strlen($reference) > RecipientCandidate::REFERENCE_LENGTH) {
            throw new \InvalidArgumentException('A recipient reference holds at most ' . RecipientCandidate::REFERENCE_LENGTH . ' characters.');
        }
        $this->newsletterId = $newsletterId;
        $this->email        = mb_substr(mb_strtolower(trim($email)), 0, self::EMAIL_LENGTH);
        $this->reference    = $reference;
        $this->createdAt    = $now;
        $this->createdBy    = mb_substr($actor, 0, self::ACTOR_LENGTH);
    }

    public function getId(): ?int { return $this->id; }
    public function getNewsletterId(): int { return $this->newsletterId; }
    public function getEmail(): string { return $this->email; }
    public function getReference(): string { return $this->reference; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getCreatedBy(): string { return $this->createdBy; }
}
