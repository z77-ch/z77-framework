<?php
namespace Z77\Module\Financial\Ui;

use Z77\Shared\Listing\Column,
    Z77\Shared\Listing\ListDefinition,
    Z77\Shared\Listing\Parsers
;

/**
 * The chart of accounts as a HIERARCHY that searches like a list (backend-screen.md §4, the
 * addendum of 2026-12-09; board «Kontenplan», owner 2026-12-09): the tree stays a tree — no sort,
 * no paging, no «Spalten» —, but its state is a standard list's state ({@see ListDefinition}):
 *
 *   - the head «Aktiv» · (pencil) · (chevron) · «Nr.» · «Bezeichnung»; «Nr.» and «Bezeichnung»
 *     search, each through the column-search popup of the standard list (`partials/listFindPop`,
 *     opened by its magnifier or by a click on an account's number or name);
 *   - the extras `class` (the open TAB: '' = «Alle», else a class number of the chart), `active`
 *     (the filter «Aktive ▾», table rule 6 — starts on «Aktive») and `open` («Alle öffnen»: every
 *     group open, '' = at rest).
 *
 * The matching itself is the shared {@see \Z77\Shared\Listing\TreeSearch} (`AccountTree::search()`):
 * «Nr.» from the front, «Bezeichnung» by word parts — server-side, the script never filters (Rule 7).
 */
final class AccountListing
{
    public const ID = 'account-tree';

    /** The filter «Aktive ▾» (table rule 6): value → label; the first is the default. */
    public const ACTIVE_FILTER = ['active' => 'Aktive', 'all' => 'Alle', 'inactive' => 'Inaktive'];

    /** `open=all` — «Alle öffnen»; the default '' is the tree at rest («Alle schliessen»). */
    public const OPEN_ALL = 'all';

    /**
     * The groups the user had open, as ids joined by commas (`opened=12,48`) — sent back by core.js
     * when the region reloads after a save (`data-fetch-region-keep`, owner 2026-12-09: the same
     * groups open again). `reveal=<id>` opens the path to the row just saved. Both are VIEW state:
     * the toolbar's links and the rows' URLs drop them ({@see self::VIEW_ONLY}).
     */
    public const OPENED = 'opened';
    public const REVEAL = 'reveal';

    /** The query changes that drop the reload-only view state from a link. */
    public const VIEW_ONLY = [self::OPENED => '', self::REVEAL => ''];

    /**
     * Every row is shown — a tree is not paged. The bound only satisfies the definition; the
     * chart is read whole ({@see \Z77\Module\Financial\Repositories\AccountRepository::allInOrder()}).
     */
    private const PAGE_SIZE = 100000;

    /** @param list<string> $classNumbers the chart's top-level groups — the tabs a request may name */
    public static function definition(array $classNumbers = []): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::plain('Aktiv', '3.5rem'),
            Column::slot('Bearbeiten', '2rem'),
            Column::slot('Aufklappen', '1.5rem'),
            // The sort key only satisfies the definition (a list names its default order): the
            // head renders no sort link (`sortable: false`), the tree keeps the number order.
            Column::search('f_number', 'Nr.', '6.5rem', 'number', self::numberParser(), inputMode: 'numeric', fixed: true),
            Column::search('f_name', 'Bezeichnung', 'minmax(0, 1fr)', null, Parsers::text(), fixed: true),
        ], 'number', self::PAGE_SIZE, [
            'class'  => array_merge([''], array_values(array_map('strval', $classNumbers))),
            'active' => array_keys(self::ACTIVE_FILTER),
            'open'   => ['', self::OPEN_ALL],
            // Patterns (a free value, ListDefinition::acceptsExtra()): anything off them falls back to ''.
            self::OPENED => '/^\d{1,10}(,\d{1,10}){0,999}$/',
            self::REVEAL => '/^\d{1,10}$/',
        ]);
    }

    /** «Nr.»: digits only, at most 10 — an account number's shape; anything else is unreadable. */
    private static function numberParser(): \Closure
    {
        return static fn(string $value): ?string => preg_match('/^\d{1,10}$/', $value) === 1 ? $value : null;
    }
}
