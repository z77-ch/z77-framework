<?php

namespace Z77\Module\Article\Stock;

use Z77\Core\DI;
use Z77\Persistence\Doctrine\OpenWork\Finding;
use Z77\Persistence\Doctrine\OpenWork\OpenWorkChecks;

/**
 * What is open that holds goods of a stocktake (owner Q7, ADR-043 addendum 2026-12-18 point 7,
 * p7b-stock-plan.md §6.5 point 2) — a WARNING before and while counting, never a block: goods
 * reserved for an order lie in the store and are counted; delivered already while the order still
 * stands in Termin, they are missing and show up as a difference.
 *
 * This class owns the open-work scope `stocktake` (registry `openWorkChecks` of
 * persistence-doctrine — article names no module). A check registered for it
 *
 *   - gets the parameters `countTime` (`DateTimeImmutable`) and `variantIds` (`list<int>`, the
 *     articles of the list; never empty);
 *   - yields ONE finding per document, with the facts the screen's table shows: `number`, `party`,
 *     `date` (as printed, may be ''), `articles` («Chasselas Lavaux 2024 · 12»), `href` (the
 *     document's window). A finding without `number` is shown as its sentence.
 */
final class StocktakeOpenWork
{
    public const SCOPE = 'stocktake';

    private function __construct()
    {
    }

    /** @return list<Finding> */
    public static function of(StocktakeSheet $sheet, \DateTimeImmutable $countTime): array
    {
        if ($sheet->rows === []) {
            return [];
        }
        $open = OpenWorkChecks::fromModules(DI::getModuleManager())->ask(self::SCOPE, [
            'countTime'  => $countTime,
            'variantIds' => array_map(static fn(StocktakeRow $r): int => $r->variantId, $sheet->rows),
        ]);

        return $open->warnings();
    }
}
