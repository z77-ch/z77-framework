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
 *   - the manual kinds (owner Q6: goods receipt is its own kind) of a stock document
 *     ({@see StockBook}, stage 3);
 *   - the stocktake difference (stage 5). Until that stage is built no movement carries it; the
 *     filter already offers it (board «Lager · 2»).
 */
final class StockKind
{
    public const SOURCE = StockMovement::KIND_SOURCE;

    public const RECEIPT    = 'receipt';
    public const CORRECTION = 'correction';
    public const SHRINKAGE  = 'shrinkage';
    public const BREAKAGE   = 'breakage';
    public const OPENING    = 'opening';

    /** The manual kinds and the stocktake, in the order the filter lists them — code → word. */
    public const LABELS = [
        self::RECEIPT    => 'Wareneingang',
        self::CORRECTION => 'Korrektur',
        self::SHRINKAGE  => 'Schwund',
        self::BREAKAGE   => 'Bruch',
        self::OPENING    => 'Anfangsbestand',
        'stocktake'      => 'Inventur',
    ];

    /** The kinds of a manual stock document, in the order the action cell offers them. */
    public const MANUAL = [self::RECEIPT, self::CORRECTION, self::SHRINKAGE, self::BREAKAGE, self::OPENING];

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

    /** Whether a person (or an import) books this kind as a stock document. */
    public static function isManual(string $kind): bool
    {
        return in_array($kind, self::MANUAL, true);
    }

    /**
     * Whether the window «Lagerbewegung» refuses this kind until «Lager in Betrieb nehmen» is done
     * (owner 2026-12-19; {@see StockGoLive::pending()}): a figure taken from the shelf counts goods as
     * gone that the step would deduct a second time. A goods receipt is right at any time.
     */
    public static function waitsForGoLive(string $kind): bool
    {
        return $kind !== self::RECEIPT;
    }

    /**
     * Which way a kind moves the stock: 1 only in, −1 only out, 0 either way. An opening balance
     * may be negative: an import's takeover difference is such a document (owner Q8).
     */
    public static function sign(string $kind): int
    {
        return match ($kind) {
            self::RECEIPT                   => 1,
            self::SHRINKAGE, self::BREAKAGE => -1,
            default                         => 0,
        };
    }
}
