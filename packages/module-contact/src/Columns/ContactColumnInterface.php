<?php

namespace Z77\Module\Contact\Columns;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;

/**
 * A column ANOTHER module contributes to the lists of contacts (owner 2026-12-09, «Spalten»; Rule 9:
 * a shared, opt-in block) — «Kd-Nr.» from module-debtor first. module-contact names no module:
 * a module registers its column under its config key `contactColumns` ({@see ContactColumns}), and
 * every list that shows contacts — the contact list, the order list (its customer) — offers it in
 * «Spalten», OFF by default (`Column::$offByDefault`). Without the module the column does not exist.
 *
 * The value lives in the contributing module's tables, so the column is ONE SQL scalar expression
 * over the contact's id ({@see expression()}): the list selects it for the page (the cells — one
 * query, no N+1), sorts by it and searches it ({@see condition()}) in the database, like its own
 * columns (listing.md: DB-side paging, sort and search). The SQL is fixed code of the module, never
 * input; every searched value is bound.
 *
 * Instantiated without arguments (like a contact role): the registry builds it on first use.
 */
interface ContactColumnInterface
{
    /** The column title, short — «Kd-Nr.». */
    public function label(): string;

    /** The grid track (`Column` width), e.g. `6.5rem`. */
    public function width(): string;

    /**
     * True for a number: the cell in the mono face, the sort starts descending
     * (`Column::$descendingFirst`, listing.md: numbers newest / largest first). Head and cell stay
     * LEFT-aligned — a contributed number names something («Kd-Nr.»), it is no figure to calculate
     * with (LIST-ALIGN-001, owner 2026-12-22). An amount or a count would need its own flag.
     */
    public function numeric(): bool;

    /** The strict reader of the column search — a `Z77\Shared\Listing\Parsers` closure (`string → mixed|null`). */
    public function parser(): \Closure;

    /**
     * The value as ONE SQL scalar expression over $contactId — the SQL that names the contact's id in
     * the list's query (`c.id`). NULL where the contact has no value (a contact that is no debtor):
     * its cell stays empty, it sorts last either way. A subquery returns at most one row.
     */
    public function expression(string $contactId): string;

    /**
     * The column search: the SQL condition over $expression (what {@see expression()} returned) for
     * the PARSED value, with its bound parameters and their types.
     *
     * @return array{0: string, 1: list<mixed>, 2: list<ParameterType|ArrayParameterType>}
     */
    public function condition(string $expression, mixed $value): array;
}
