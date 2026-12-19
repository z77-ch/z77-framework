<?php

namespace Z77\Module\Article\Stock;

/** The stocktake was changed, closed or discarded since the window was rendered — the screen answers «neu laden». Nothing was written. */
final class StocktakeConflictException extends StocktakeException
{
    public function __construct(public readonly int $stocktakeId, public readonly int $expectedVersion)
    {
        parent::__construct("Stocktake {$stocktakeId} was changed in the meantime (expected version {$expectedVersion}) — reload it");
    }
}
