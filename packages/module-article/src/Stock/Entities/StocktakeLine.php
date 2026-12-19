<?php

namespace Z77\Module\Article\Stock\Entities;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Z77\Module\Article\Entities\AbstractVariant;
use Z77\Module\Article\Entities\Variant;
use Z77\Module\Article\Stock\StockPlace;
use Z77\Module\Article\Stock\Thousandths;
use Z77\Persistence\Doctrine\Type\MoneyType;
use Z77\Shared\Attributes\Entity;
use Z77\Shared\Money\Money;

/**
 * ONE article of a stocktake (P7b stage 5, p7b-stock-plan.md §4.1).
 *
 *   - while the stocktake is OPEN a row exists only for an article that was counted: `counted`. What
 *     the list shows besides (the stock at the count time, the cost price, the name) is read live
 *     ({@see \Z77\Module\Article\Stock\StocktakeReader});
 *   - CLOSING freezes a row for EVERY article of the list, counted or not (board answer 8): the
 *     expected quantity, the cost price, and the number, name and unit as they read that day. The
 *     closed, valued list is read from these rows alone — an article renamed, deactivated, moved to
 *     another group or given another cost price later does not change it;
 *   - `counted` null = not counted: the stock stays as it is, the list shows the expected quantity.
 *
 * Quantities in thousandths (`DECIMAL(12,3)`), as the journal.
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'stocktake_line')]
#[ORM\UniqueConstraint(name: 'uniq_stocktake_line_variant', columns: ['stocktake_id', 'variant_id', 'place_code'])]
class StocktakeLine
{
    public const NAME_LENGTH = 255;

    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Stocktake::class)]
    #[ORM\JoinColumn(name: 'stocktake_id', nullable: false, onDelete: 'CASCADE')]
    private Stocktake $stocktake;

    #[ORM\ManyToOne(targetEntity: Variant::class)]
    #[ORM\JoinColumn(name: 'variant_id', nullable: false)]
    private Variant $variant;

    #[ORM\Column(name: 'place_code', length: StockPlace::CODE_LENGTH)]
    private string $placeCode = StockPlace::MAIN;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 3, nullable: true)]
    private ?string $counted = null;

    // ── frozen at the closing, null while open ──

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 3, nullable: true)]
    private ?string $expected = null;

    #[ORM\Column(name: 'cost_price', type: MoneyType::NAME, nullable: true)]
    private ?Money $costPrice = null;

    #[ORM\Column(name: 'article_number', length: AbstractVariant::NUMBER_LENGTH, nullable: true)]
    private ?string $articleNumber = null;

    #[ORM\Column(name: 'article_name', length: self::NAME_LENGTH, nullable: true)]
    private ?string $articleName = null;

    #[ORM\Column(name: 'article_unit', length: AbstractVariant::UNIT_LENGTH, nullable: true)]
    private ?string $articleUnit = null;

    public function __construct(Stocktake $stocktake, Variant $variant)
    {
        $this->stocktake = $stocktake;
        $this->variant   = $variant;
    }

    public function getId(): ?int { return $this->id; }
    public function getStocktake(): Stocktake { return $this->stocktake; }
    public function getVariant(): Variant { return $this->variant; }
    public function getPlaceCode(): string { return $this->placeCode; }
    /** Thousandths — null = not counted. */
    public function counted(): ?int { return $this->counted === null ? null : Thousandths::of($this->counted); }
    /** Thousandths — null while the stocktake is open. */
    public function expected(): ?int { return $this->expected === null ? null : Thousandths::of($this->expected); }
    public function getCostPrice(): ?Money { return $this->costPrice; }

    /** @throws \InvalidArgumentException a negative quantity or one beyond the column */
    public function count(int $thousandths): void
    {
        if ($thousandths < 0 || !Thousandths::fits($thousandths)) {
            throw new \InvalidArgumentException('A counted quantity lies between 0 and 999999999.999');
        }
        $this->counted = Thousandths::format($thousandths);
    }

    /** The record of the closing day — written once. @throws \LogicException it is frozen already */
    public function freeze(int $expected, ?Money $costPrice, string $number, string $name, string $unit): void
    {
        if ($this->expected !== null) {
            throw new \LogicException("Stocktake line {$this->id} is frozen already");
        }
        $this->expected      = Thousandths::format($expected);
        $this->costPrice     = $costPrice;
        $this->articleNumber = mb_substr($number, 0, AbstractVariant::NUMBER_LENGTH);
        $this->articleName   = mb_substr($name, 0, self::NAME_LENGTH);
        $this->articleUnit   = mb_substr($unit, 0, AbstractVariant::UNIT_LENGTH);
    }
}
