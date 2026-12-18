<?php

namespace Z77\Module\Article\Stock\Entities;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Z77\Module\Article\Entities\Variant;
use Z77\Module\Article\Stock\StockPlace;
use Z77\Module\Article\Stock\Thousandths;
use Z77\Shared\Attributes\Entity;

/**
 * ONE row of the stock journal (P7b, p7b-stock-plan.md §4, ADR-043 decision 15 with the addendum
 * 2026-12-18 point 1): the journal is the only truth — the stock on hand of a variant is
 * Σ `quantity_delta`, its reservation Σ `reserved_delta`; no balance row, no counter.
 *
 *   - one row = two signed deltas (§2 P2): Termin → Geliefert of 5 pieces is ONE row,
 *     `quantity_delta` −5 and `reserved_delta` −5; `DECIMAL(12,3)` in the table, thousandths in PHP;
 *   - the key of a source line is (`source_type`, `source_ref`, `line_ref`, variant, `place_code`)
 *     (§2 P3); the place is always {@see StockPlace::MAIN} until places are built (§10);
 *   - `kind` `source` (a source document — module-order) today; the manual kinds and the stocktake
 *     difference come with their stages (§4.1);
 *   - `reason` = the reversal reason on a row that brings consumed stock back (decision 14), later
 *     the manual movement's note; `trigger_text` the source's opaque trigger (`trigger` is a
 *     keyword); `booked_at` = when written, `effective_at` = when it counts (§2 P6 — equal for
 *     every movement but the stocktake difference);
 *   - the variant by FOREIGN KEY (§2 P8): an article with movements cannot be deleted, only
 *     deactivated (`ArticleInUseException`).
 *
 * INSERT ONLY — no setter, no `version`, never updated or deleted; a wrong movement is answered by
 * another one. Created ONLY by {@see \Z77\Module\Article\Stock\MovementWriter} (§2 P4; harness N).
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'stock_movement')]
#[ORM\Index(name: 'idx_stock_movement_source', columns: ['source_type', 'source_ref'])]
#[ORM\Index(name: 'idx_stock_movement_variant', columns: ['variant_id', 'place_code', 'effective_at'])]
class StockMovement
{
    /** A source document's movement (module-order: an order write). */
    public const KIND_SOURCE = 'source';

    public const KIND_LENGTH        = 16;
    public const SOURCE_TYPE_LENGTH = 64;
    public const SOURCE_REF_LENGTH  = 128;
    public const LINE_REF_LENGTH    = 128;
    public const TRIGGER_LENGTH     = 128;
    public const REASON_LENGTH      = 255;
    public const ACTOR_LENGTH       = 80;

    /** Server-controlled — no setter; the database assigns it. */
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Variant::class)]
    #[ORM\JoinColumn(name: 'variant_id', nullable: false)]
    private Variant $variant;

    #[ORM\Column(name: 'place_code', length: StockPlace::CODE_LENGTH)]
    private string $placeCode;

    #[ORM\Column(name: 'quantity_delta', type: Types::DECIMAL, precision: 12, scale: 3)]
    private string $quantityDelta;

    #[ORM\Column(name: 'reserved_delta', type: Types::DECIMAL, precision: 12, scale: 3)]
    private string $reservedDelta;

    #[ORM\Column(length: self::KIND_LENGTH)]
    private string $kind;

    #[ORM\Column(name: 'source_type', length: self::SOURCE_TYPE_LENGTH)]
    private string $sourceType;

    #[ORM\Column(name: 'source_ref', length: self::SOURCE_REF_LENGTH)]
    private string $sourceRef;

    #[ORM\Column(name: 'line_ref', length: self::LINE_REF_LENGTH)]
    private string $lineRef;

    #[ORM\Column(name: 'trigger_text', length: self::TRIGGER_LENGTH)]
    private string $triggerText;

    #[ORM\Column(length: self::REASON_LENGTH, nullable: true)]
    private ?string $reason;

    #[ORM\Column(length: self::ACTOR_LENGTH)]
    private string $actor;

    #[ORM\Column(name: 'booked_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $bookedAt;

    #[ORM\Column(name: 'effective_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $effectiveAt;

    /**
     * @param int $quantityDelta thousandths, the change of the stock on hand
     * @param int $reservedDelta thousandths, the change of the reservation
     * @throws \InvalidArgumentException a delta beyond `DECIMAL(12,3)`, both deltas zero, or a text outside its column
     */
    public function __construct(
        Variant $variant,
        string $placeCode,
        int $quantityDelta,
        int $reservedDelta,
        string $kind,
        string $sourceType,
        string $sourceRef,
        string $lineRef,
        string $trigger,
        ?string $reason,
        string $actor,
        \DateTimeImmutable $bookedAt,
        \DateTimeImmutable $effectiveAt,
    ) {
        if (!Thousandths::fits($quantityDelta) || !Thousandths::fits($reservedDelta)) {
            throw new \InvalidArgumentException('A stock movement holds at most ±999999999.999 per delta');
        }
        if ($quantityDelta === 0 && $reservedDelta === 0) {
            throw new \InvalidArgumentException('A stock movement moves something — both deltas are zero');
        }
        $this->variant       = $variant;
        $this->placeCode     = self::text($placeCode, 'place code', StockPlace::CODE_LENGTH);
        $this->quantityDelta = Thousandths::format($quantityDelta);
        $this->reservedDelta = Thousandths::format($reservedDelta);
        $this->kind          = self::text($kind, 'kind', self::KIND_LENGTH);
        $this->sourceType    = self::text($sourceType, 'source type', self::SOURCE_TYPE_LENGTH);
        $this->sourceRef     = self::text($sourceRef, 'source reference', self::SOURCE_REF_LENGTH);
        $this->lineRef       = self::text($lineRef, 'line reference', self::LINE_REF_LENGTH);
        $this->triggerText   = self::text($trigger, 'trigger', self::TRIGGER_LENGTH);
        $this->reason        = $reason === null ? null : self::text($reason, 'reason', self::REASON_LENGTH);
        $this->actor         = self::text($actor, 'actor', self::ACTOR_LENGTH);
        $this->bookedAt      = $bookedAt;
        $this->effectiveAt   = $effectiveAt;
    }

    public function getId(): ?int { return $this->id; }
    public function getVariant(): Variant { return $this->variant; }
    public function getPlaceCode(): string { return $this->placeCode; }
    /** Thousandths — the change of the stock on hand (negative = goods leave). */
    public function quantityDelta(): int { return Thousandths::of($this->quantityDelta); }
    /** Thousandths — the change of the reservation. */
    public function reservedDelta(): int { return Thousandths::of($this->reservedDelta); }
    public function getKind(): string { return $this->kind; }
    public function getSourceType(): string { return $this->sourceType; }
    public function getSourceRef(): string { return $this->sourceRef; }
    public function getLineRef(): string { return $this->lineRef; }
    public function getTrigger(): string { return $this->triggerText; }
    public function getReason(): ?string { return $this->reason; }
    public function getActor(): string { return $this->actor; }
    public function getBookedAt(): \DateTimeImmutable { return $this->bookedAt; }
    public function getEffectiveAt(): \DateTimeImmutable { return $this->effectiveAt; }

    private static function text(string $value, string $what, int $max): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > $max) {
            throw new \InvalidArgumentException("A stock movement needs a {$what} of 1–{$max} characters");
        }

        return $value;
    }
}
