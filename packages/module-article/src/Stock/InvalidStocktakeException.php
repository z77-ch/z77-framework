<?php

namespace Z77\Module\Article\Stock;

/**
 * What was typed does not pass: the German message per field — at the opening `count_time` and
 * `group`, while counting the VARIANT ID of the line. Nothing was written.
 */
final class InvalidStocktakeException extends StocktakeException
{
    /** @param array<int|string, string> $errors field → German message */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('The stocktake was not saved: ' . implode(' · ', array_slice($errors, 0, 5)));
    }
}
