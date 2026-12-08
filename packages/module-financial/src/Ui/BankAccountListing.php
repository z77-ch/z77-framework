<?php

namespace Z77\Module\Financial\Ui;

use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;

/**
 * «Stammdaten › Finanzen › Bankkonten» as a standard list (listing.md; board «Bankkonten», slim
 * form, owner-approved 2026-11-17): Aktiv · state icon · Bezeichnung · IBAN · Konto · Kontoauszug.
 * «Aktiv» is the switch in the leading cell (table rule 5b) — owner 2026-12-08: «ja, auch Bankkonten
 * nach vorne», superseding the board's place at the end (bank.md).
 * A handful of rows: no search, one sort (the label), all rows on one page — the model of
 * «Zahlungsarten».
 *
 * The column chooser «Spalten» (table rule 7, list-columns-bauplan stage C3): «Bezeichnung» identifies
 * the account and is FIXED, the switch is a leading cell (no column of the chooser); IBAN, Konto
 * (`account`) and Kontoauszug (`statement`) are choosable. The list action and the switch's row
 * answer render with `ColumnChoice::apply(definition())`; this method stays pure.
 */
final class BankAccountListing
{
    public const ID = 'bank-account';

    public static function definition(): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::plain('Aktiv', '3.5rem'),
            Column::slot('Bearbeiten'),
            Column::plain('Bezeichnung', 'minmax(9rem, 1.3fr)', 'label', fixed: true),
            Column::plain('IBAN', '15rem', priority: '2', id: 'iban'),
            Column::plain('Konto', 'minmax(8rem, 1fr)', id: 'account'),
            Column::plain('Kontoauszug', 'minmax(11rem, 1.2fr)', priority: '2', id: 'statement'),
        ], 'label', 500);
    }
}
