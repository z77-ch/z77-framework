<?php

namespace Z77\Module\Newsletter\Block;

/**
 * An OPTIONAL second interface of a {@see MailBlock} (additive to contract v1): one sentence that
 * says what the block puts into the mail, for a block whose label does not say it.
 *
 * ```php
 * final class DeliveryBlock extends AbstractMailBlock implements DescribesBlock
 * {
 *     public function description(): string
 *     {
 *         return 'Zeigt dem Empfänger seine nächste Lieferung mit Datum und Inhalt.';
 *     }
 * }
 * ```
 *
 * The newsletter editor shows it under the head of the block's card and under the choice beside
 * «+ Block hinzufügen». A block without this interface, or with '', shows nothing there.
 *
 * Why an interface of its own and not a method of {@see MailBlock} (or a default in
 * {@see AbstractMailBlock}): a class that implements the contract directly, or that has a method
 * of this name already, keeps loading.
 */
interface DescribesBlock
{
    /** one short sentence in the operator's language, plain text (escaped on output); '' = none */
    public function description(): string;
}
