<?php

namespace Z77\Module\Article\Stock;

/** Every refusal of the stocktake's write path ({@see StocktakeService}) — the screen catches this family, nothing broader. */
abstract class StocktakeException extends \RuntimeException
{
}
