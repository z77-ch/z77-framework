<?php

namespace Z77\Module\Article\Stock;

/**
 * What {@see StockBook::record()} books (p7b-stock-plan.md §6.2) — plain data, no Request: the
 * window «Lagerbewegung» builds it from its form, a project's import from its source (§11: the
 * opening balance, and the takeover difference as another `opening` document with a note).
 */
final class StockDocumentDraft
{
    /**
     * @param string                  $kind   a manual kind ({@see StockKind::MANUAL})
     * @param string                  $note   mandatory: where the goods come from / the reason
     * @param string                  $actor  who books it (the logged-in user, an import's name)
     * @param list<StockDocumentLine> $lines  at least one
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $note,
        public readonly string $actor,
        public readonly array $lines,
    ) {
    }
}
