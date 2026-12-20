<?php
namespace Z77\Module\Debtor\Ui;

use Z77\Module\Debtor\Entities\PaymentTerms;
use Z77\Module\Debtor\Repositories\CustomerSearch;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * The debtor master data «Stammdaten › Debitoren» as a standard list (listing.md, backend-screen.md
 * §4; owner 2026-12-19): Aktiv (the switch) · the pencil · Name · Kd-Nr. · Ort · E-Mail ·
 * Zahlungskonditionen · Mahnsperre · Status. Its rows are the CONTACTS, with or without a debtor
 * profile. Searched, sorted and paged in the database with the search of the customer picker
 * ({@see CustomerSearch}) — the columns the two share search and sort the same.
 *
 * Two toolbar filters (table rule 6), list extras: `active` ({@see ACTIVE_FILTER}) and `debtor`
 * ({@see DEBTOR_FILTER}). The list opens with the DEBTORS, as its name says (owner 2026-12-20); the
 * other contacts are one choice away. `active` rests on «Alle» — a named exception to rule 6 («starts
 * on «Aktive»»): a debtor switched off is looked for here (it is switched on again nowhere else).
 *
 * The tracks add up to 61rem — what a 1280px screen leaves the list (css-backend.md, the rule of
 * LIST-DROP-WIDE-001); below 40rem Name, Kd-Nr. and Ort stay, below 28rem Name and Kd-Nr.
 *
 * «Spalten» (table rule 7): «Name» identifies the contact and is FIXED, the two leading cells are no
 * column of the chooser, the other six are choosable. The list action and the row answer of a save
 * or the switch render with `ColumnChoice::apply(definition())`; this method stays pure.
 */
final class DebtorProfileListing
{
    public const ID    = 'debtor-profile-find';
    public const LIMIT = 50;

    /** @var array<string, string> the filter «Status ▾»: value → label, the first is the default ({@see CustomerSearch::ACTIVE}) */
    public const ACTIVE_FILTER = ['all' => 'Alle', 'active' => 'Aktive', 'inactive' => 'Inaktive'];

    /** @var array<string, string> the filter «Kontakte ▾»: value → label, the first is the default ({@see CustomerSearch::DEBTOR}) */
    public const DEBTOR_FILTER = ['with' => 'nur Debitoren', 'without' => 'ohne Debitor', 'all' => 'Alle'];

    public static function definition(): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::plain('Aktiv', '3.5rem'),
            Column::slot('Bearbeiten'),
            Column::search('f_name', 'Name', 'minmax(10rem, 2fr)', 'name', Parsers::text(), fixed: true),
            Column::search('f_number', 'Kd-Nr.', '5.5rem', 'number', Parsers::integer(9), numeric: true, inputMode: 'numeric'),
            Column::search('f_city', 'Ort', 'minmax(6rem, 1fr)', 'city', Parsers::text(), priority: '2'),
            Column::search('f_email', 'E-Mail', 'minmax(7rem, 1.2fr)', 'email', Parsers::text(), priority: '3'),
            Column::search('f_terms', 'Zahlungskonditionen', 'minmax(10.5rem, 1.2fr)', 'terms', Parsers::text(), priority: '3'),
            Column::plain('Mahnsperre', '7rem', 'dunning', priority: '3', descendingFirst: true, id: 'dunning_block'),
            Column::plain('Status', '9.5rem', priority: '3', id: 'state'),
        ], 'name', self::LIMIT, [
            'active' => array_keys(self::ACTIVE_FILTER),
            'debtor' => array_keys(self::DEBTOR_FILTER),
        ]);
    }

    /**
     * What the repository is asked for. The payment terms live in a file, so their search and their
     * sort become codes here: the codes whose label (what the cell shows) contains the text, and
     * every code in the order of the labels.
     *
     * @param list<PaymentTerms> $terms every payment-terms row, inactive ones too
     */
    public static function search(ListState $state, array $terms): CustomerSearch
    {
        $labels = [];
        foreach ($terms as $row) {
            $labels[$row->getCode()] = mb_strtolower($row->getLabel());
        }
        $text = $state->parsed('f_terms');

        return new CustomerSearch(
            $state->parsed('f_name'),
            $state->parsed('f_city'),
            $state->parsed('f_number'),
            $state->parsed('f_email'),
            $state->sort,
            $state->descending,
            $state->extra('active'),
            $state->extra('debtor') === 'all' ? '' : $state->extra('debtor'),
            $text === null ? null : self::codes(array_filter($labels, static fn(string $label): bool => str_contains($label, mb_strtolower($text)))),
            self::codes($labels),
        );
    }

    /**
     * @param array<string, string> $labels code → label in lower case
     * @return list<string> the codes in the order of their labels
     */
    private static function codes(array $labels): array
    {
        asort($labels, SORT_NATURAL);

        return array_map('strval', array_keys($labels));
    }
}
