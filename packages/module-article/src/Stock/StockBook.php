<?php

namespace Z77\Module\Article\Stock;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Z77\Module\Article\Entities\Variant;
use Z77\Module\Article\Stock\Entities\StockDocument;
use Z77\Module\Article\Stock\Entities\StockMovement;
use Z77\Module\Article\Stock\Repositories\StockDocumentRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * THE write path of manual stock movements (P7b stage 3, p7b-stock-plan.md §6.2; ADR-043 addendum
 * 2026-12-18): goods receipt, correction, shrinkage, breakage, opening balance — for the window
 * «Lagerbewegung» and for a project's import (§11) alike. A DTO in, no Request.
 *
 *   - {@see record()} validates first, then writes in ONE unit of work: the document, then one
 *     movement per line through {@see MovementWriter} (it joins an open unit of work);
 *   - {@see reverse()} books the counter document — a document is never edited or deleted (§2 P7).
 *
 * No lock: only inserts, and nothing refuses on stock — a negative balance is allowed (owner Q2).
 * The service does NOT ask for «führt Bestand»: that flag decides what is SHOWN, never what is
 * booked (addendum point 3); the window offers only such articles.
 */
final class StockBook
{
    /** `stock_movement.trigger_text` of a document and of a counter document. */
    public const TRIGGER_RECORD  = 'record';
    public const TRIGGER_REVERSE = 'reverse';

    public function __construct(private readonly UnifiedEntityManager $em)
    {
    }

    /** @throws InvalidStockDocumentException nothing was written */
    public function record(StockDocumentDraft $draft): StockDocument
    {
        $this->assertValid($draft);

        return $this->write($draft, self::TRIGGER_RECORD, null);
    }

    /**
     * Books the counter document of $documentId: kind `correction`, every line with the opposite
     * sign, the note «Storno Lagerbeleg 57: <reason>».
     *
     * @throws InvalidStockDocumentException  no reason, or one too long for the note
     * @throws StockDocumentReversedException it has a counter document already
     * @throws \OutOfBoundsException          no such document
     */
    public function reverse(int $documentId, string $reason, string $actor): StockDocument
    {
        $documents = $this->documents();
        /** @var StockDocument|null $document */
        $document  = $documents->find($documentId);
        if ($document === null) {
            throw new \OutOfBoundsException("There is no stock document {$documentId}");
        }
        if ($documents->reversalOf($documentId) !== null) {
            throw new StockDocumentReversedException($documentId);
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new InvalidStockDocumentException(['note' => 'Bitte einen Grund angeben.']);
        }
        $max = self::reversalReasonLength($documentId);
        if (mb_strlen($reason) > $max) {
            throw new InvalidStockDocumentException(['note' => "Höchstens {$max} Zeichen."]);
        }
        $lines = array_map(
            static fn(StockMovement $m): StockDocumentLine => new StockDocumentLine((int) $m->getVariant()->getId(), -$m->quantityDelta()),
            $documents->movementsOf($documentId)
        );
        $draft = new StockDocumentDraft(StockKind::CORRECTION, self::reversalNote($documentId) . $reason, $actor, $lines);
        $this->assertValid($draft);

        try {
            return $this->write($draft, self::TRIGGER_REVERSE, $document);
        } catch (UniqueConstraintViolationException $e) {
            if (!str_contains($e->getMessage(), StockDocument::UNIQUE_REVERSES)) {
                throw $e;
            }
            throw new StockDocumentReversedException($documentId);   // two users at the same moment
        }
    }

    /** How long the reason of a counter document may be, so that the whole note fits its column. */
    public static function reversalReasonLength(int $documentId): int
    {
        return StockDocument::NOTE_LENGTH - mb_strlen(self::reversalNote($documentId));
    }

    private static function reversalNote(int $documentId): string
    {
        return "Storno Lagerbeleg {$documentId}: ";
    }

    private function write(StockDocumentDraft $draft, string $trigger, ?StockDocument $reverses): StockDocument
    {
        return $this->em->getTransaction(StockDocument::class)->run(function () use ($draft, $trigger, $reverses): StockDocument {
            $document = new StockDocument($draft->kind, $draft->note, $draft->actor, new \DateTimeImmutable(), $reverses);
            $this->em->persist($document);
            $this->em->flush();   // the id is the movements' source reference
            (new MovementWriter($this->em))->forDocument($document, $draft->lines, $trigger);

            return $document;
        });
    }

    private function assertValid(StockDocumentDraft $draft): void
    {
        $errors     = [];
        $lineErrors = [];
        if (!StockKind::isManual($draft->kind)) {
            $errors['kind'] = 'Diese Art von Lagerbewegung gibt es nicht.';
        }
        $note = trim($draft->note);
        if ($note === '') {
            $errors['note'] = $draft->kind === StockKind::RECEIPT ? 'Bitte angeben, woher die Ware kommt.' : 'Bitte einen Grund angeben.';
        } elseif (mb_strlen($note) > StockDocument::NOTE_LENGTH) {
            $errors['note'] = 'Höchstens ' . StockDocument::NOTE_LENGTH . ' Zeichen.';
        }
        if ($draft->lines === []) {
            $errors['lines'] = 'Mindestens einen Artikel erfassen.';
        }
        $sign     = StockKind::sign($draft->kind);
        $variants = $this->em->getRepository(Variant::class);
        foreach ($draft->lines as $i => $line) {
            $lineErrors[$i] = match (true) {
                $line->quantity === 0 => 'Menge darf nicht 0 sein.',
                !Thousandths::fits($line->quantity) => 'Diese Menge ist zu gross.',
                $sign !== 0 && ($line->quantity <=> 0) !== $sign => 'Das Vorzeichen der Menge passt nicht zur Art.',
                $line->variantId <= 0 || $variants->find($line->variantId) === null => 'Diesen Artikel gibt es nicht.',
                default => null,
            };
        }
        $lineErrors = array_filter($lineErrors, static fn(?string $e): bool => $e !== null);
        if ($errors !== [] || $lineErrors !== []) {
            throw new InvalidStockDocumentException($errors, $lineErrors);
        }
    }

    private function documents(): StockDocumentRepository
    {
        return $this->em->getRepository(StockDocument::class);
    }
}
