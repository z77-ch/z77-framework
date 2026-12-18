<?php

namespace Z77\Module\Article\Stock;

/**
 * Storage places — PREPARED, not built (owner 2026-12-17, p7b-stock-plan.md §10, ADR-043 addendum
 * 2026-12-18 point 1). Every movement carries a place CODE from the start, always {@see MAIN};
 * the journal key includes it, every figure sums over all places. A later place master is
 * file-based master data referenced by code (ADR-043 decision 19) — no migration of existing
 * rows, they all sit in `main`.
 */
final class StockPlace
{
    /** The one place of today: the main store. */
    public const MAIN = 'main';

    /** `stock_movement.place_code` VARCHAR(16). */
    public const CODE_LENGTH = 16;

    private function __construct()
    {
    }
}
