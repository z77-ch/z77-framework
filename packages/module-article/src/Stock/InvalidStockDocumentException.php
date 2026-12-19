<?php

namespace Z77\Module\Article\Stock;

/**
 * A manual stock document refused by its rules ({@see StockBook}) — nothing was written. The
 * errors are German texts by place: `note`, `lines` (none at all) and per line its index.
 */
final class InvalidStockDocumentException extends \DomainException
{
    /**
     * @param array<string, string> $errors      `kind`, `note`, `lines` → text
     * @param array<int, string>    $lineErrors  index in the draft's lines → text
     */
    public function __construct(public readonly array $errors, public readonly array $lineErrors = [])
    {
        parent::__construct('Stock document refused: ' . implode(' ', array_merge(array_values($errors), array_values($lineErrors))));
    }
}
