<?php

namespace Z77\Module\Newsletter\Entities;

use Doctrine\ORM\Mapping as ORM;
use Z77\Module\Newsletter\Marketing\MarketingLists;
use Z77\Shared\Attributes\Entity;

/**
 * One interest of a marketing record (ADR-063 decision 3): the project declares the interests
 * (`marketingInterests`, {@see MarketingLists}) and evaluates them itself; the framework only
 * stores them. Each interest once per record.
 *
 * Read only: written by {@see \Z77\Module\Newsletter\Marketing\MarketingRecords::setFields()},
 * deleted with its record.
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'newsletter_subscriber_interest')]
#[ORM\UniqueConstraint(name: 'uniq_newsletter_subscriber_interest', columns: ['subscriber_id', 'interest_key'])]
#[ORM\Index(name: 'idx_newsletter_subscriber_interest_key', columns: ['interest_key'])]
class NewsletterSubscriberInterest
{
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\Column(name: 'subscriber_id')]
    private int $subscriberId;

    #[ORM\Column(name: 'interest_key', length: MarketingLists::KEY_LENGTH)]
    private string $interestKey;

    public function getId(): ?int { return $this->id; }
    public function getSubscriberId(): int { return $this->subscriberId; }
    public function getInterestKey(): string { return $this->interestKey; }
}
