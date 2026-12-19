<?php
namespace Z77\Module\Article\Ui;

use Z77\Module\Article\Entities\Variant;
use Z77\Module\Article\Repositories\ArticleSearch;
use Z77\Module\Article\Services\ProductGroupTree;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListPicker;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * «Artikel wählen …» — the article of a document LINE chosen in a searching window, a building
 * block (Rule 9) a source mounts with {@see ArticlePickerTrait} (owner 2026-10-19; users:
 * module-order's order window, the stock document window — article knows no order: the source hands
 * in the last column's value of each row and decides what a choice does). The window is the shared
 * selection window (`partials/listPicker`, listing.md «The picker»), as debtor's customer picker:
 *
 *   - a STANDARD LIST: Nr. · Bezeichnung · Einheit · the source's column (Preis, Bestand) — only
 *     what a new line may name (active product, active default variant: {@see isChoosable()}), by
 *     number, paged. Nr. and Bezeichnung search and sort in the database; the source's column is
 *     computed for the rows shown (a price at the order's date and mode), so it does neither;
 *   - the toolbar: the product-group filter (the module's shared `partials/productGroupPicker`) and
 *     the QUICK SEARCH ({@see ListPicker::QUICK}): every word a part of the number, the name or the
 *     description ({@see ArticleSearch::$text}) — it and the column searches narrow together;
 *   - the keys (core.js «pick list»): typing searches, ↑/↓ move, Enter takes, Esc closes;
 *   - an article is taken ONLY with the row's icon «Übernehmen» (owner 2026-12-19).
 *
 * The state is the address: the list's own keys (`f_number`, `f_name`, `group`, `sort`, `dir`,
 * `page`), `q`, `target` (the DOM id of the field the choice goes to — '' = a new row) and the
 * source's context keys (an order: `order_date`, `service_from`, `price_mode`). Pure helpers here,
 * no database.
 */
final class ArticlePicker
{
    public const NS = 'Z77\\Module\\Article';

    /** The list's id — its form, its inputs and its fetch region (`article-pick-list`) are named by it. */
    public const ID = 'article-pick';

    public const PAGE_SIZE = 25;

    /**
     * @param list<int> $groupIds   the tree's ids — the values the `group` filter may take
     * @param string    $valueLabel the head of the source's column («Preis netto», «Bestand»)
     */
    public static function definition(array $groupIds = [], string $valueLabel = 'Preis'): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::slot('Übernehmen'),
            Column::search('f_number', 'Nr.', '7rem', 'number', Parsers::text()),
            Column::search('f_name', 'Bezeichnung', 'minmax(12rem, 1fr)', 'name', Parsers::text()),
            Column::plain('Einheit', '4.5rem', priority: '3'),
            Column::plain($valueLabel, '7rem', numeric: true),
        ], 'number', self::PAGE_SIZE, [
            'group' => array_merge([''], array_map('strval', $groupIds)),
        ]);
    }

    /**
     * The DOM id a choice goes to — a plain id or '' (a new row). Never a selector: the answer
     * builds `#<id>` from it, so anything else is dropped.
     */
    public static function target(mixed $value): string
    {
        return is_string($value) && preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/', $value) === 1 ? $value : '';
    }

    /** A context value of the source (a date, a mode) — short and plain, else ''. The source judges it. */
    public static function contextValue(mixed $value): string
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9._-]{0,32}$/', trim($value)) === 1 ? trim($value) : '';
    }

    /**
     * What the list asks the database for: the column searches AND the quick search $text, the group
     * WITH its sub-groups, choosable only — $stockOnly: only articles that keep stock.
     */
    public static function search(ListState $state, string $text, ProductGroupTree $tree, bool $stockOnly = false): ArticleSearch
    {
        $group = ArticleListing::groupOf($state);

        return new ArticleSearch(
            number: $state->parsed('f_number'),
            name: $state->parsed('f_name'),
            sort: $state->sort,
            descending: $state->descending,
            groupIds: $group !== null ? $tree->subtreeIds($group) : null,
            text: $text === '' ? null : $text,
            activeOnly: true,
            stockOnly: $stockOnly,
        );
    }

    /**
     * Whether $variant may be named on a NEW line — the rule of the list's WHERE, asked again for
     * the number a form sends back (never trust the row that was shown).
     */
    public static function isChoosable(?Variant $variant): bool
    {
        return $variant !== null && $variant->isActive() && $variant->getProduct()->isActive();
    }

    /**
     * The address a source opens the picker with: $state = `target` and the context, or a quick search
     * `q` — empty values left out.
     *
     * @param array<string, string|int|null> $state
     */
    public static function url(string $pickUrl, array $state): string
    {
        $query = http_build_query(array_filter($state, static fn($v) => $v !== null && $v !== ''));

        return $query === '' ? $pickUrl : $pickUrl . '?' . $query;
    }
}
