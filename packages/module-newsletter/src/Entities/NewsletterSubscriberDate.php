<?php

namespace Z77\Module\Newsletter\Entities;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Z77\Module\Newsletter\Marketing\MarketingLists;
use Z77\Shared\Attributes\Entity;

/**
 * One date of a marketing record (ADR-063 decision 3), e.g. a birthday: the project declares the
 * labels (`marketingDateLabels`, {@see MarketingLists}) and evaluates the dates itself; the
 * framework only stores them. One date per record and label.
 *
 * Read only: written by {@see \Z77\Module\Newsletter\Marketing\MarketingRecords::setFields()},
 * deleted with its record.
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'newsletter_subscriber_date')]
#[ORM\UniqueConstraint(name: 'uniq_newsletter_subscriber_date', columns: ['subscriber_id', 'label_key'])]
#[ORM\Index(name: 'idx_newsletter_subscriber_date_key', columns: ['label_key', 'date_value'])]
class NewsletterSubscriberDate
{
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\Column(name: 'subscriber_id')]
    private int $subscriberId;

    #[ORM\Column(name: 'label_key', length: MarketingLists::KEY_LENGTH)]
    private string $labelKey;

    #[ORM\Column(name: 'date_value', type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $date;

    public function getId(): ?int { return $this->id; }
    public function getSubscriberId(): int { return $this->subscriberId; }
    public function getLabelKey(): string { return $this->labelKey; }
    public function getDate(): \DateTimeImmutable { return $this->date; }
}
