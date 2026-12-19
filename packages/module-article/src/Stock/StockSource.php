<?php

namespace Z77\Module\Article\Stock;

use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * What a SOURCE of stock movements does for the go-live of an installation that already has
 * documents (P7b stage 4, p7b-stock-plan.md §6.5 point 1 and §11, owner Q5) — the step «Lager in
 * Betrieb nehmen» of Lager › Bestand ({@see StockGoLive}). The journal starts empty; a document that
 * held stock before it existed is in it only after its source sent its targets once.
 *
 *   - {@see documents()} — every document that holds stock TODAY, with its targets: article compares
 *     them with its journal and so knows which ones are still missing (nothing is recorded);
 *   - {@see noun()} — the word for n of them («Aufträge»);
 *   - {@see resync()} — brings the named documents into the journal, through the source's ONE write
 *     path, each in its own unit of work under its own lock.
 *
 * A module DECLARES its source under the config key `stockSources` (a list of classes,
 * instantiable without arguments — {@see StockSources}); article collects them and never names the
 * module (ADR-043 decision 9). Its words for a single document come from its {@see StockSourceLink}.
 */
interface StockSource
{
    /** The `sourceType` this source sends in its {@see StockRequest}s (module-order: `order`). */
    public function sourceType(): string;

    /** @return list<StockSourceDocument> the documents that hold stock now and belong into the journal */
    public function documents(UnifiedEntityManager $em): array;

    /** «Auftrag» for one, «Aufträge» for several. */
    public function noun(int $count): string;

    /**
     * Brings the documents $refs to their targets in the journal. Idempotent; a document that fails
     * is named in the result and does not stop the others.
     *
     * @param list<string> $refs
     * @param \Closure(): bool $goOn asked before every document — false = stop here, the rest is `left`
     */
    public function resync(UnifiedEntityManager $em, string $actor, array $refs, \Closure $goOn): StockResyncResult;
}
