<?php

namespace Z77\Module\Article\Stock;

use Z77\Module\Article\Stock\Entities\StockMovement;

/**
 * The KINDS of a stock movement (`stock_movement.kind`, p7b-stock-plan.md §4.1) and the word each
 * shows as on a screen («Art» in Lager › Bewegungen and its filter).
 *
 *   - `source` — a movement of a source document (module-order's order write). Its word is the
 *     SOURCE's (module-order: «Auftrag»), told by the source's {@see StockSourceLink} — article
 *     knows no order;
 *   - the manual kinds (stage 3, owner Q6: goods receipt is its own kind) and the stocktake
 *     difference (stage 5). Until those stages are built no movement carries them; the filter
 *     already offers them (board «Lager · 2»).
 */
final class StockKind
{
    public const SOURCE = StockMovement::KIND_SOURCE;

    /** The manual kinds and the stocktake, in the order the filter lists them — code → word. */
    public const LABELS = [
        'receipt'    => 'Wareneingang',
        'correction' => 'Korrektur',
        'shrinkage'  => 'Schwund',
        'breakage'   => 'Bruch',
        'opening'    => 'Anfangsbestand',
        'stocktake'  => 'Inventur',
    ];

    /** The word of a source movement whose source registered no link. */
    public const SOURCE_FALLBACK = 'Beleg';

    private function __construct()
    {
    }

    /** The word of a non-source kind; an unknown code shows as itself. */
    public static function label(string $kind): string
    {
        return self::LABELS[$kind] ?? $kind;
    }
}
