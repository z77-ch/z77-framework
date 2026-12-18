<?php

namespace Z77\Module\Article\Stock;

use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * What a SOURCE of stock movements tells the stock screens about its own documents (P7b stage 2,
 * owner board answer 3, 2026-12-18: «the lock of an order movement opens the order — module-order
 * registers the resolver»). The journal stores a source's references opaquely (`source_type`,
 * `source_ref`, `trigger_text` — ADR-043 decision 9: the ledger knows no caller), so Lager ›
 * Bewegungen asks the source for the words and the address:
 *
 *   - {@see kindLabel()} — the word in «Art» and its filter («Auftrag»);
 *   - {@see documents()} — per reference the document's text («Auftrag 1042») and the address of
 *     the window that opens it (null = nothing to open, e.g. the document is gone);
 *   - {@see steps()} — per trigger the step in words («Termin → Geliefert»); a trigger it does not
 *     answer shows as stored.
 *
 * A module DECLARES its link under the config key `stockSourceLinks` (a list of classes,
 * instantiable without arguments — {@see StockSourceLinks}); article collects them and never
 * names the module. Read-only: a link answers questions, it never books.
 */
interface StockSourceLink
{
    /** The `sourceType` this link answers for — what its module sends in `StockRequest` (module-order: `order`). */
    public function sourceType(): string;

    /** The word for a movement of this source («Auftrag»). */
    public function kindLabel(): string;

    /**
     * @param list<string> $refs the `source_ref`s of the movements shown
     * @return array<string, array{label: string, href: ?string}> ref → text and window address; a ref left out shows as stored
     */
    public function documents(UnifiedEntityManager $em, array $refs): array;

    /**
     * @param list<string> $triggers the `trigger_text`s of the movements shown
     * @return array<string, string> trigger → the step in words; a trigger left out shows as stored
     */
    public function steps(UnifiedEntityManager $em, array $triggers): array;
}
