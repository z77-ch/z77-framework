<?php

namespace Z77\Module\Article\Stock;

use Z77\Module\Article\Stock\Entities\StockMovement;
use Z77\Module\Article\Stock\Repositories\StockMovementRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * «Lager in Betrieb nehmen» (P7b stage 4, p7b-stock-plan.md §6.5 point 1 and §11, owner Q5): the
 * journal is always on, but it starts EMPTY — documents that held stock before the update are not
 * in it. This service asks every {@see StockSource} for the documents that hold stock now, compares
 * their targets with the journal and lets the source bring in the ones that are missing.
 *
 * **«Done» is not recorded — it is what the journal says.** {@see pending()} counts the documents
 * whose targets differ from the journal, by the ONE rule of the ledger ({@see StockDifference}); none =
 * the step is done and disappears. So no setting and no table, nothing to go out of step: a
 * new installation without old documents never sees the step, a document that failed keeps it there,
 * an old document somebody saved in the meantime drops out by itself.
 *
 * **One run is limited in time** ({@see SECONDS}), not in documents: it stops between two
 * documents, what is left stays pending and the next run goes on there — no state between the runs, no
 * need for a cron. Idempotent: two runs at the same time take each document once (the source's lock).
 */
final class StockGoLive
{
    /** The trigger of the movements a run books ({@see StockRequest::$trigger}) — a source sends this one. */
    public const TRIGGER = 'resync';

    /** How long one run takes documents — well below the usual limits of a web request (30–60 s). */
    public const SECONDS = 20.0;

    /** @param array<string, StockSource> $sources source type → source ({@see StockSources::fromModules()}) */
    public function __construct(private readonly UnifiedEntityManager $em, private readonly array $sources)
    {
    }

    /**
     * What is not in the journal yet, per source and group — two queries per source.
     *
     * @return list<StockPendingGroup> in the order the sources list their documents; empty = done
     */
    public function pending(): array
    {
        $groups = [];
        foreach ($this->sources as $type => $source) {
            $found = [];
            foreach ($this->missing($source) as $document) {
                $found[$document->group][] = $document;
            }
            foreach ($found as $group => $documents) {
                $groups[] = new StockPendingGroup($type, (string) $group, $source->noun(count($documents)), count($documents), $documents[0]->reserves());
            }
        }

        return $groups;
    }

    /**
     * Brings the missing documents into the journal, as many as fit into $seconds.
     *
     * @return array<string, StockResyncResult> source type → what was done (a source with nothing missing is left out)
     */
    public function run(string $actor, float $seconds = self::SECONDS): array
    {
        $until   = microtime(true) + $seconds;
        $goOn    = static fn(): bool => microtime(true) < $until;
        $results = [];
        foreach ($this->sources as $type => $source) {
            $refs = array_map(static fn(StockSourceDocument $d): string => $d->ref, $this->missing($source));
            if ($refs !== []) {
                $results[$type] = $source->resync($this->em, $actor, $refs, $goOn);
            }
        }

        return $results;
    }

    /** @return list<StockSourceDocument> the documents of $source whose targets the journal does not hold */
    private function missing(StockSource $source): array
    {
        $documents = $source->documents($this->em);
        if ($documents === []) {
            return [];
        }
        /** @var StockMovementRepository $journal */
        $journal = $this->em->getRepository(StockMovement::class);
        $held    = $journal->heldByEach($source->sourceType(), array_map(static fn(StockSourceDocument $d): string => $d->ref, $documents));

        return array_values(array_filter($documents, static fn(StockSourceDocument $d): bool => self::differs($source->sourceType(), $d, $held[$d->ref] ?? [])));
    }

    /** @param list<array{line_ref: string, variant_id: int, place_code: string, reserved: int, consumed: int}> $held */
    private static function differs(string $sourceType, StockSourceDocument $document, array $held): bool
    {
        try {
            return StockDifference::of(new StockRequest($sourceType, $document->ref, self::TRIGGER, self::TRIGGER, $document->targets), $held) !== [];
        } catch (StockReasonRequiredException | \RangeException) {
            return true;   // a difference the run cannot book by itself — it names the document
        }
    }
}
