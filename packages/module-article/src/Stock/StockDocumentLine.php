<?php

namespace Z77\Module\Article\Stock;

/**
 * One line of a {@see StockDocumentDraft}: a variant and the SIGNED change of its stock on hand in
 * thousandths ({@see Thousandths}) — breakage of 2 pieces is −2000. The window types shrinkage and
 * breakage without a sign; it hands the sign in here.
 */
final class StockDocumentLine
{
    public function __construct(
        public readonly int $variantId,
        public readonly int $quantity,
    ) {
    }
}
