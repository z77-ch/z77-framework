<?php
namespace Z77\Module\Creditor\Ui;

use Z77\Module\Creditor\Repositories\CreditorSearch;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * «Kreditoren» as a standard list (listing.md, backend-screen.md §4): Aktiv (the switch, a leading
 * cell — table rule 5b, owner 2026-12-08) · state icon · Kreditor · UID · IBAN · Konto · MWST ·
 * Bezahlt mit · Rechnungen. Name, UID and IBAN searched in the database
 * ({@see CreditorSearch}), sorted by name, 50 per page. On a narrow screen MWST and «Bezahlt mit» go
 * first (the invoice count with them), then UID and Konto.
 *
 * The toolbar filter «Aktive ▾» (table rule 6, owner 2026-12-20) is the extra `active`: «Aktive» (the
 * default — an inactive creditor is not shown at rest) · «Inaktive» · «Alle», as the contact list.
 *
 * The column chooser «Spalten» (table rule 7, list-columns-bauplan stage C3, owner 2026-12-08):
 * «Kreditor» identifies the row and is FIXED; «Aktiv» is the row's switch, a leading cell (table
 * rule 5b) — no column of the chooser (no id, not fixed). UID, IBAN, Konto, MWST, «Bezahlt mit» and
 * «Rechnungen» are choosable. The list action and the switch's row answer render with
 * `ColumnChoice::apply(definition())`; this method stays pure.
 */
final class CreditorListing
{
    public const ID    = 'creditor-find';
    public const LIMIT = 50;

    /** @var array<string, string> the filter «Aktive ▾»: value → label, the first is the default */
    public const ACTIVE_FILTER = ['active' => 'Aktive', 'inactive' => 'Inaktive', 'all' => 'Alle'];

    public static function definition(): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::plain('Aktiv', '3.5rem'),
            Column::slot('Bearbeiten'),
            Column::search('f_name', 'Kreditor', 'minmax(10rem, 2fr)', 'name', Parsers::text(), fixed: true),
            Column::search('f_uid', 'UID', '9.5rem', null, Parsers::text(), priority: '2'),
            Column::search('f_iban', 'IBAN', 'minmax(12rem, 1.6fr)', null, Parsers::text()),
            Column::plain('Konto', '5rem', priority: '2', id: 'account'),
            Column::plain('MWST', '4.5rem', priority: '3', id: 'vat'),
            Column::plain('Bezahlt mit', 'minmax(6rem, 1fr)', priority: '3', id: 'paid_with'),
            Column::plain('Rechnungen', '6.5rem', numeric: true, priority: '3', id: 'invoices'),
        ], 'name', self::LIMIT, ['active' => array_keys(self::ACTIVE_FILTER)]);
    }

    /** What the repository is asked for. */
    public static function search(ListState $state): CreditorSearch
    {
        return new CreditorSearch($state->parsed('f_name'), $state->parsed('f_uid'), $state->parsed('f_iban'), $state->sort, $state->descending, $state->extra('active'));
    }
}
