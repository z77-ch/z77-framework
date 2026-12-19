<?php

namespace Z77\Module\Article\Stock;

/** The document already has its counter document — it is reversed once, nothing was written. */
final class StockDocumentReversedException extends \DomainException
{
    public function __construct(public readonly int $documentId)
    {
        parent::__construct("Stock document {$documentId} is already reversed");
    }
}
