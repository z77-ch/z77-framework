<?php

namespace Z77\Module\Newsletter\SignUp\Entities;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Z77\Shared\Attributes\Entity;

/**
 * One confirmation mail queued for a sign-up request (build plan `newsletter-sign-up-bauplan.md` S5,
 * stage 1): the count behind the mail cap per TARGET address (ADR-064 decision 14). The cap counts
 * across requests, sessions and resends, so it is counted here and not on the requests; the outbox
 * row cannot be used — on a test door its recipient is the redirect address.
 *
 * A row is written when the mail is queued and never changed; it goes with its request. No foreign
 * key, as everywhere in the module: `request_id` is a plain column — with an index, because the cleanup
 * deletes by it (stage 7).
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'signup_mail')]
#[ORM\Index(name: 'idx_signup_mail_email', columns: ['email', 'handover_key', 'queued_at'])]
#[ORM\Index(name: 'idx_signup_mail_request', columns: ['request_id'])]
class SignUpMail
{
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\Column(name: 'request_id')]
    private int $requestId;

    #[ORM\Column(length: SignUpRequest::EMAIL_LENGTH)]
    private string $email;

    #[ORM\Column(name: 'handover_key', length: SignUpRequest::KEY_LENGTH)]
    private string $handOverKey;

    #[ORM\Column(name: 'queued_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $queuedAt;

    /** The address is trimmed and lower-cased, as on the request. */
    public function __construct(int $requestId, string $email, string $handOverKey, \DateTimeImmutable $queuedAt)
    {
        $this->requestId   = $requestId;
        $this->email       = mb_strtolower(trim($email));
        $this->handOverKey = $handOverKey;
        $this->queuedAt    = $queuedAt;
    }

    public function getId(): ?int { return $this->id; }
    public function getRequestId(): int { return $this->requestId; }
    public function getEmail(): string { return $this->email; }
    public function getHandOverKey(): string { return $this->handOverKey; }
    public function getQueuedAt(): \DateTimeImmutable { return $this->queuedAt; }
}
