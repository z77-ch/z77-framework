<?php

namespace Z77\Module\Article\Stock\Entities;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Z77\Module\Article\Entities\ProductGroup;
use Z77\Persistence\Doctrine\Mapping\WriteCounter;
use Z77\Shared\Attributes\Entity;

/**
 * ONE stocktake («Inventur», P7b stage 5, p7b-stock-plan.md §4.1 / §6.3, ADR-043 decision 17 with
 * the addendum 2026-12-18 point 7). Its id IS its number («Inventur 4») — an internal list, no
 * number range.
 *
 *   - `count_time` = the moment the count stands for; it may lie in the past (the stocktake «per
 *     31.12.» entered in January — board answer 6). Every difference is taken against the stock of
 *     that moment and booked with that `effective_at`;
 *   - the SCOPE: all stock articles (no group) or one product group with its sub-groups. The path is
 *     kept as it was at the opening (`scope_label`, '' = all), so a group renamed or deleted later
 *     never changes what a closed list says it counted;
 *   - the STATE: open → booked (closed) · discarded. Closed stays closed: nothing reopens it, a
 *     correction is a NEW stocktake with the same count time ({@see $replacedById} names it on the
 *     older one — board answer 7);
 *   - `open_mark` = 1 while open, NULL afterwards, under a UNIQUE index: the DATABASE keeps at most
 *     one stocktake open, also when two people open one at the same moment (owner Q7).
 *
 * Written only by {@see \Z77\Module\Article\Stock\StocktakeService}.
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'stocktake')]
#[ORM\UniqueConstraint(name: 'uniq_stocktake_open', columns: ['open_mark'])]
#[ORM\Index(name: 'idx_stocktake_count_time', columns: ['count_time'])]
class Stocktake
{
    use WriteCounter;   // every write reaches the row, so the version moves even when only lines changed (DOCTRINE-VERSION-001)

    public const STATE_OPEN      = 'open';
    public const STATE_BOOKED    = 'booked';
    public const STATE_DISCARDED = 'discarded';

    /** The scope in words when no group is chosen. */
    public const SCOPE_ALL = 'Alle Lagerartikel';

    public const STATE_LENGTH = 16;
    public const LABEL_LENGTH = 255;
    public const ACTOR_LENGTH = StockMovement::ACTOR_LENGTH;

    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\Column(name: 'count_time', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $countTime;

    /** The counted group — null = all stock articles, or the group was deleted since (the label then still names it). */
    #[ORM\ManyToOne(targetEntity: ProductGroup::class)]
    #[ORM\JoinColumn(name: 'scope_group_id', nullable: true, onDelete: 'SET NULL')]
    private ?ProductGroup $scopeGroup;

    #[ORM\Column(name: 'scope_label', length: self::LABEL_LENGTH)]
    private string $scopeLabel;

    #[ORM\Column(length: self::STATE_LENGTH)]
    private string $state = self::STATE_OPEN;

    #[ORM\Column(name: 'open_mark', type: Types::SMALLINT, nullable: true)]
    private ?int $openMark = 1;

    /** The closed stocktake with the same count time that corrected this one. */
    #[ORM\Column(name: 'replaced_by_id', type: Types::INTEGER, nullable: true)]
    private ?int $replacedById = null;

    #[ORM\Column(name: 'created_by', length: self::ACTOR_LENGTH)]
    private string $createdBy;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'changed_by', length: self::ACTOR_LENGTH, nullable: true)]
    private ?string $changedBy = null;

    #[ORM\Column(name: 'changed_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $changedAt = null;

    /** Who closed or discarded it, and when. */
    #[ORM\Column(name: 'settled_by', length: self::ACTOR_LENGTH, nullable: true)]
    private ?string $settledBy = null;

    #[ORM\Column(name: 'settled_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $settledAt = null;

    #[ORM\Version]
    #[ORM\Column(type: Types::INTEGER)]
    private int $version = 1;

    public function __construct(\DateTimeImmutable $countTime, ?ProductGroup $scopeGroup, string $scopeLabel, string $createdBy, \DateTimeImmutable $createdAt)
    {
        $this->countTime  = $countTime;
        $this->scopeGroup = $scopeGroup;
        $this->scopeLabel = $scopeGroup === null ? '' : mb_substr($scopeLabel, 0, self::LABEL_LENGTH);
        $this->createdBy  = $createdBy;
        $this->createdAt  = $createdAt;
    }

    public function getId(): ?int { return $this->id; }
    public function getCountTime(): \DateTimeImmutable { return $this->countTime; }
    public function getScopeGroup(): ?ProductGroup { return $this->scopeGroup; }
    /** The group's path as it was at the opening — '' = all stock articles. */
    public function getScopeLabel(): string { return $this->scopeLabel; }
    public function coversAll(): bool { return $this->scopeLabel === ''; }
    /** «Alle Lagerartikel» or «Getränke › Wein (mit Untergruppen)» — for a screen and a print. */
    public function scopeText(): string { return $this->coversAll() ? self::SCOPE_ALL : $this->scopeLabel . ' (mit Untergruppen)'; }
    /** Who it is listed under: who closed or discarded it, while open who opened it. */
    public function getActor(): string { return $this->settledBy ?? $this->createdBy; }
    public function getState(): string { return $this->state; }
    public function isOpen(): bool { return $this->state === self::STATE_OPEN; }
    public function isBooked(): bool { return $this->state === self::STATE_BOOKED; }
    public function isDiscarded(): bool { return $this->state === self::STATE_DISCARDED; }
    public function getReplacedById(): ?int { return $this->replacedById; }
    public function getCreatedBy(): string { return $this->createdBy; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getChangedBy(): ?string { return $this->changedBy; }
    public function getChangedAt(): ?\DateTimeImmutable { return $this->changedAt; }
    public function getSettledBy(): ?string { return $this->settledBy; }
    public function getSettledAt(): ?\DateTimeImmutable { return $this->settledAt; }
    public function getVersion(): int { return $this->version; }

    /** Stamps a write of the stocktake (counted quantities entered) — its version moves with it. */
    public function touch(string $changedBy, \DateTimeImmutable $changedAt): void
    {
        $this->changedBy = $changedBy;
        $this->changedAt = $changedAt;
        $this->countWrite();
    }

    /** Open → closed or discarded, once. @throws \LogicException it is not open, or $state ends nothing */
    public function settle(string $state, string $by, \DateTimeImmutable $at): void
    {
        if (!$this->isOpen() || !in_array($state, [self::STATE_BOOKED, self::STATE_DISCARDED], true)) {
            throw new \LogicException("Stocktake {$this->id} cannot go from '{$this->state}' to '{$state}'");
        }
        $this->state     = $state;
        $this->openMark  = null;
        $this->settledBy = $by;
        $this->settledAt = $at;
        $this->countWrite();
    }

    /** Names the correction of a CLOSED stocktake — the one change a closed one still takes. */
    public function replaceBy(int $stocktakeId): void
    {
        if (!$this->isBooked()) {
            throw new \LogicException("Only a closed stocktake is replaced — {$this->id} is '{$this->state}'");
        }
        $this->replacedById = $stocktakeId;
        $this->countWrite();
    }
}
