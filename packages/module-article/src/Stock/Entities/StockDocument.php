<?php

namespace Z77\Module\Article\Stock\Entities;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Z77\Module\Article\Stock\StockKind;
use Z77\Shared\Attributes\Entity;

/**
 * The head of a MANUAL stock movement — «Lagerbeleg 57» (P7b stage 3, p7b-stock-plan.md §4.1, §6.2):
 * goods receipt, correction, shrinkage, breakage, opening balance. Its lines ARE its movements
 * ({@see StockMovement} with `source_type` {@see SOURCE_TYPE}, `source_ref` = this id, `line_ref` =
 * the running line number) — no line table, nothing stored twice.
 *
 *   - `note` is mandatory: where the goods come from, or why the stock is corrected;
 *   - no date of its own choosing: `created_at` is when it was booked (§2 P6);
 *   - INSERT ONLY — no setter, never updated or deleted (§2 P7). A wrong document gets a COUNTER
 *     DOCUMENT (kind `correction`, every line with the opposite sign) that names it in
 *     `reverses_id`; the unique key lets a document be reversed ONCE, also when two users press
 *     the button at the same moment. A counter document can itself be reversed.
 *
 * Created ONLY by {@see \Z77\Module\Article\Stock\StockBook} (harness N).
 */
#[Entity('doctrine')]
#[ORM\Entity, ORM\Table(name: 'stock_document')]
#[ORM\UniqueConstraint(name: self::UNIQUE_REVERSES, columns: ['reverses_id'])]
class StockDocument
{
    /** `stock_movement.source_type` of a manual document's lines. */
    public const SOURCE_TYPE = 'stock-document';

    public const UNIQUE_REVERSES = 'uniq_stock_document_reverses';

    public const NOTE_LENGTH = StockMovement::REASON_LENGTH;

    /** Server-controlled — no setter; the database assigns it. */
    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    private ?int $id = null;

    #[ORM\Column(length: StockMovement::KIND_LENGTH)]
    private string $kind;

    #[ORM\Column(length: self::NOTE_LENGTH)]
    private string $note;

    #[ORM\Column(length: StockMovement::ACTOR_LENGTH)]
    private string $actor;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'reverses_id', nullable: true)]
    private ?StockDocument $reverses;

    /** @throws \InvalidArgumentException a kind that is not manual, or a text outside its column */
    public function __construct(string $kind, string $note, string $actor, \DateTimeImmutable $createdAt, ?StockDocument $reverses = null)
    {
        if (!StockKind::isManual($kind)) {
            throw new \InvalidArgumentException("'{$kind}' is no kind of a manual stock document");
        }
        $this->kind      = $kind;
        $this->note      = self::text($note, 'note', self::NOTE_LENGTH);
        $this->actor     = self::text($actor, 'actor', StockMovement::ACTOR_LENGTH);
        $this->createdAt = $createdAt;
        $this->reverses  = $reverses;
    }

    public function getId(): ?int { return $this->id; }
    public function getKind(): string { return $this->kind; }
    public function getNote(): string { return $this->note; }
    public function getActor(): string { return $this->actor; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    /** The document this one is the counter document of; null = an ordinary one. */
    public function getReverses(): ?StockDocument { return $this->reverses; }

    private static function text(string $value, string $what, int $max): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > $max) {
            throw new \InvalidArgumentException("A stock document needs a {$what} of 1–{$max} characters");
        }

        return $value;
    }
}
