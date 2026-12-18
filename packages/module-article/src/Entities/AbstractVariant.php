<?php

namespace Z77\Module\Article\Entities;

use Doctrine\ORM\Mapping as ORM;
use Z77\Persistence\Doctrine\Type\MoneyType;
use Z77\Shared\Money\Money;

/**
 * The VARIANT stage of an article (plan §4b A3) — the stock, price and invoicing unit: the
 * article NUMBER (A2 — free, typed, never derived from a placement; unique), the unit, active.
 * Every product has AT LEAST ONE variant: the DEFAULT variant (empty `label`) is created with
 * the product and stays hidden in the UI while it is the only one — «no second stage» is a UI
 * fact, never a schema fact. An order line references the VARIANT, never the product; the
 * stock service (P7b) keys its journal by variant id.
 *
 * Every standard field, its mapping and its logic live HERE; the entity {@see Variant} is EMPTY
 * (ADR-039 addendum 2026-10-08 (b)) — a project adds per-variant columns (EAN, offer price) by
 * overriding `Variant` alone.
 *
 * The variant OPTIONS (vintage, size, colour) are data, not code (plan §4b) — not built in P6
 * slim; `label` tells a second variant apart until they are.
 *
 * The COST PRICE («Einstandswert», P7b stage 2 — owner Q12 2026-12-18, p7b-stock-plan.md §4.4) is
 * a standard field of the variant, where its stock (the journal is keyed by variant id) and its
 * sales price are: ONE current value per unit in the base currency, no history, null = none
 * entered. Master data, not a stock figure — no movement carries a value; only the valued
 * stocktake list reads it (stage 5), and it snapshots the value itself.
 */
#[ORM\MappedSuperclass]
abstract class AbstractVariant
{
    public const NUMBER_LENGTH = 32;
    public const LABEL_LENGTH  = 80;
    public const UNIT_LENGTH   = 16;

    /** Server-controlled — no setter; the database assigns it. */
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    protected ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(name: 'product_id', nullable: false)]
    protected Product $product;

    /** The article number — unique over every variant (`uniq_article_variant_number`). */
    #[ORM\Column(length: self::NUMBER_LENGTH)]
    protected string $number = '';

    /** '' = the default variant of its product. */
    #[ORM\Column(length: self::LABEL_LENGTH)]
    protected string $label = '';

    /** «Stk», «h», «Fl.» — '' = no unit (a lump sum). The order line snapshots it. */
    #[ORM\Column(length: self::UNIT_LENGTH)]
    protected string $unit = '';

    #[ORM\Column]
    protected bool $active = true;

    /** The cost price per unit («Einstandswert», base currency) — null = none entered (§4.4). */
    #[ORM\Column(name: 'cost_price', type: MoneyType::NAME, nullable: true)]
    protected ?Money $costPrice = null;

    public function __construct(Product $product, string $label = '')
    {
        $this->product = $product;
        $this->label   = $label;
    }

    public function getId(): ?int { return $this->id; }
    public function getProduct(): Product { return $this->product; }
    public function getNumber(): string { return $this->number; }
    public function getLabel(): string { return $this->label; }
    public function getUnit(): string { return $this->unit; }
    public function isActive(): bool { return $this->active; }
    public function isDefault(): bool { return $this->label === ''; }
    public function getCostPrice(): ?Money { return $this->costPrice; }

    /** The name a line or a picker shows: the product's name, the label of a non-default variant behind it. */
    public function displayName(): string
    {
        return trim($this->product->getName() . ($this->label !== '' ? ' ' . $this->label : ''));
    }

    /**
     * THE text a document line of this article starts with (owner 2026-10-18) — the one place
     * every source builds it (module-order's fill and save): the {@see displayName()} on the
     * FIRST line, the product's description from the second line on (none = the name alone).
     * A copy — the line keeps it editable; a PDF prints the first line bold.
     */
    public function lineText(): string
    {
        $description = trim(str_replace(["\r\n", "\r"], "\n", $this->product->getDescription()));

        return $this->displayName() . ($description !== '' ? "\n" . $description : '');
    }

    /** Number and unit as the one save writes them — after the draft passed its validator. */
    public function identify(string $number, string $unit): void
    {
        $this->number = $number;
        $this->unit   = $unit;
    }

    /**
     * The cost price as the one save writes it — after the draft passed its validator; null = none
     * (an emptied field removes it: one current value, no history — plan §4.4). Called only by
     * `ArticleService` (the rule of `identify()`).
     */
    public function setCostPrice(?Money $costPrice): void
    {
        $this->costPrice = $costPrice;
    }

    public function setActive(bool $active): void { $this->active = $active; }
}
