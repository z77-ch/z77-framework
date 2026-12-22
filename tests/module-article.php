<?php

/**
 * module-article harness (CLI) — P7 slim steps 1 and 2 (`docs/03-development/p7-order-plan.md`
 * §4.1, §8.1, §11): the article master (P6 slim) and the stock seam; since 2026-10-14 also the
 * product-group tree (plan §4b A1).
 *
 * What is load-bearing here:
 *
 *   - (A, offline) the validator of ONE save over the typed draft: number (required, no blank,
 *     at most 32, unique through the injected question), name, unit, the price string (no sign,
 *     two decimals, «'» grouping, a negative price explained), net / gross, «gültig ab», the tax
 *     code (unknown refused; an INACTIVE code refused for a new reference and kept for the
 *     article that carries it — ADR-043 decision 19), the revenue account (digits; the soft
 *     check is NULL-SAFE: «not checkable» refuses nothing, a refusal names the field); the
 *     product group (mandatory, unknown refused, an INACTIVE group refused for a new placement
 *     and kept by the article that hangs there); the draft from a form body; the group defaults
 *     fill only EMPTY fields; the product description (optional, length-limited, line breaks
 *     normalized) and `Variant::lineText()` — the ONE text an order line of the article starts
 *     with (name, then the description; owner 2026-10-18);
 *   - (G, offline) the product-group tree: tree order and depth, path, subtree, the defaults
 *     inherited per field from the nearest group, the cycle question, the picker (active + kept,
 *     the own subtree left out); the group validator (name unique among siblings only, parent
 *     known and not inside the group, defaults optional and checked like the article's);
 *   - (P, offline) the product-group filter in the TOOLBAR (owner 2026-10-18): the totals incl.
 *     sub-groups, the shared tree picker rendered for the list — the field (shortened path,
 *     «×»), the no-script fallback (every group a link with the list's state), the JSON data
 *     island (value, «all», nodes with parent / count / link), escaping (no `</script>`
 *     breakout), the trait adds it to hc2 and no longer to the rail;
 *   - (F, offline) the group FIELDS of the article window («Warengruppe») and the group window
 *     («Übergeordnete Gruppe») — the shared tree picker as a form field (owner 2026-12-18):
 *     `ProductGroupTree::selectableNodes()` (choosable = selectable(), an inactive group above an
 *     active one only in the path, the own subtree left out), the rendered field (label, select
 *     with its name / id / «none» value 0, the options = the groups of before, named by path, the
 *     island, required = no «none» row and no «×», the error), escaping, and the server unchanged
 *     (every offered value accepted, 0 / inactive / a cycle refused with the messages of before);
 *     B28 / B29 save a posted choice over the stored tree;
 *   - (Q, offline) the article PICKER (owner 2026-10-19, `Ui\ArticlePicker` /
 *     `ArticlePickerTrait`): the address state (search, group of the tree, the target a plain
 *     id, the context plain), the search (columns and quick search together, choosable only, the
 *     group with sub-groups), the window (one fetch region with the shared group picker and the
 *     search field, every link carrying the state), the list (one icon per row takes the entry,
 *     every searching cell a search label — owner 2026-12-19; sorted, paged; the source's
 *     prices), escaping, the page without the script; the trait knows no source;
 *   - (K, offline) the stock seam: `StockLineTarget` quantities (three places, sign kept, no
 *     float, nothing else), `StockRequest` (origin, trigger, actor required, a line listed once,
 *     an empty state valid), `StockConfirmation` (reason + confirmed), `PendingStockLedger` (a
 *     harness double) books nothing and never refuses, `StockLedgers::default()` returns the
 *     JOURNAL ledger (P7b stage 1); article never names module-order or `OrderStatus` in code
 *     (tokens, comments excluded), the stock seam names no financial class (stock never posts),
 *     no superglobal in the package; since P7b stage 1 (K17–K40) the difference booking
 *     `StockDifference` against an in-memory journal — every row of p7b-stock-plan.md §5.2,
 *     idempotence, the reversal rule (a reason only where CONSUMED stock comes back), the key
 *     with a changed variant, Q3 (no flag read) and Q4 (a negative reservation counts as zero),
 *     thousandths at the `DECIMAL(12,3)` limits;
 *   - (N, offline, P7b stage 1) one write path: a `StockMovement` is created only in
 *     `MovementWriter`; the stock code names no order and takes no lock; the journal ledger is
 *     the default; the movement is insert-only and announced;
 *   - (M, offline, P7b stage 3) manual movements: the form of the window «Lagerbewegung» (signs per
 *     kind, what is refused and where), the window, the action cell, the document and its
 *     «Stornieren …»; a `StockDocument` is created only in `StockBook`; the window of a kind locked
 *     until «Lager in Betrieb nehmen» is done (the lock itself: tests/module-order.php M76a–M76c);
 *   - (B, database) the migration on an empty schema (`diff` clean afterwards; the root group
 *     «Allgemein» exists); create = product in its group + DEFAULT variant + one price; the price
 *     history (same day replaces, a later day adds, an
 *     unchanged save adds nothing, the price valid at a day); a stale version refused; a taken
 *     number refused; deactivate = product and variants; delete of an unreferenced article, a
 *     REFERENCED one refused by the database (a foreign key like module-order's line) and kept;
 *     the group service (create, defaults reach a NEW article only, move with the articles, a
 *     cycle refused, delete only when empty) and the list filter by group incl. sub-groups;
 *     the picker's search (every word in number, name or description; inactive left out);
 *   - (I, offline, P7b stage 5) Lager › Inventur: the list, the opening window with the orders in
 *     Termin, the count window (paged, waiting while dirty), the closed list, the two questions;
 *   - (T, offline) the product-group tree searches like a list (owner 2026-12-09): the
 *     definition, the filter and the column search through the shared TreeSearch, the screen.
 *
 * Run: php tests/module-article.php
 * A, G, P, F, Q, K and N need nothing but PHP (the packages are autoloaded from the repository when vendor/
 * is missing). B needs what tests/module-debtor.php needs — vendor/ with Doctrine, a reachable
 * MariaDB and the `z77test` credentials in `%USERPROFILE%\.z77\mariadb.txt` or Z77_TEST_DB_*;
 * without them B is reported SKIPPED and the exit code reflects A, G, P, Q and K only. The schema
 * `z77test_<random>` and the temp installation are removed at the end.
 */

$root     = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$autoload = $root . '/vendor/autoload.php';
$vendor   = is_file($autoload);
if ($vendor) {
    require $autoload;
} else {
    // Offline sections only: a minimal PSR-4 autoloader over the packages (tests/module-vat.php model).
    spl_autoload_register(static function (string $class) use ($root): void {
        $map = [
            'Z77\\Core\\'           => $root . '/packages/kernel/core/src/',
            'Z77\\Shared\\'         => $root . '/packages/kernel/shared/src/',
            'Z77\\Persistence\\'    => $root . '/packages/kernel/persistence/src/',
            'Z77\\Module\\Vat\\'    => $root . '/packages/module-vat/src/',
            'Z77\\Module\\Article\\' => $root . '/packages/module-article/src/',
        ];
        foreach ($map as $prefix => $dir) {
            if (str_starts_with($class, $prefix)) {
                $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                if (is_file($file)) {
                    require $file;
                }
                return;
            }
        }
    });
}

use Z77\Module\Article\Entities\AbstractProduct;
use Z77\Module\Article\Entities\ProductGroup;
use Z77\Module\Article\Services\ArticleDraft;
use Z77\Module\Article\Services\ProductGroupDraft;
use Z77\Module\Article\Services\ProductGroupTree;
use Z77\Module\Article\Stock\JournalStockLedger;
use Z77\Module\Article\Stock\PendingStockLedger;
use Z77\Module\Article\Stock\StockConfirmation;
use Z77\Module\Article\Stock\StockDelta;
use Z77\Module\Article\Stock\StockDifference;
use Z77\Module\Article\Stock\StockLedger;
use Z77\Module\Article\Stock\StockLedgers;
use Z77\Module\Article\Stock\StockLineTarget;
use Z77\Module\Article\Stock\StockPlace;
use Z77\Module\Article\Stock\StockReasonRequiredException;
use Z77\Module\Article\Stock\StockRequest;
use Z77\Module\Article\Stock\StockResult;
use Z77\Module\Article\Stock\Thousandths;
use Z77\Module\Article\Ui\ArticlePicker;
use Z77\Module\Article\Validators\ArticleValidator;
use Z77\Module\Article\Validators\ProductGroupValidator;
use Z77\Module\Vat\Entities\TaxCode;
use Z77\Persistence\Resolver\DataSourceResolver;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Listing\ListPicker;

$pass = 0;
$fail = 0;

function check(string $label, bool $ok): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   {$label}\n"; }
    else     { $fail++; echo "  FAIL {$label}\n"; }
}

/** Runs $fn and returns the exception when it throws $class, null otherwise. */
function caught(callable $fn, string $class): ?\Throwable
{
    try { $fn(); } catch (\Throwable $e) { return $e instanceof $class ? $e : null; }
    return null;
}

function throws(callable $fn, string $class): bool
{
    return caught($fn, $class) !== null;
}

function taxCode(string $code, bool $active): TaxCode
{
    $row = new TaxCode();
    $row->setCode($code);
    $row->setActive($active);

    return $row;
}

/** A complete, valid draft with $changes applied. */
function draft(array $changes = []): ArticleDraft
{
    $values = array_merge([
        'number' => '1001', 'name' => 'Beratung', 'unit' => 'h', 'price' => '150.00', 'priceMode' => 'net',
        'validFrom' => '2026-10-14', 'taxCode' => 'UN', 'revenueAccount' => '3400', 'stockRelevant' => false,
        'productGroup' => 1,
    ], $changes);

    return new ArticleDraft(...$values);
}

/**
 * A saved-looking product group: the id the database would assign set by reflection (the entity
 * has no id setter on purpose), the parent through the entity's own move.
 */
function group(int $id, string $name, ?ProductGroup $parent = null, int $sort = 0, bool $active = true, string $tax = '', string $account = ''): ProductGroup
{
    $group = new ProductGroup();
    (new \ReflectionProperty(ProductGroup::class, 'id'))->setValue($group, $id);
    $group->describe($name, $tax, $account);
    $group->moveUnder($parent);
    $group->setSortKey($sort);
    $group->setActive($active);

    return $group;
}

/**
 * The validator with the questions answered offline: taken numbers, the tax codes (UN active,
 * OLD inactive), the account check ($accountProblem null = not checkable), the groups (1 active,
 * 2 inactive).
 */
function validator(ArticleDraft $draft, ?\Closure $accountProblem = null, string $kept = '', int $keptGroup = 0, bool $liable = true): ArticleValidator
{
    $codes  = ['UN' => taxCode('UN', true), 'OLD' => taxCode('OLD', false)];
    $groups = [1 => group(1, 'Allgemein'), 2 => group(2, 'Alt', active: false)];

    return new ArticleValidator(
        $draft,
        numberTaken: static fn(string $n): bool => $n === 'TAKEN',
        taxCode: static fn(string $c): ?TaxCode => $codes[$c] ?? null,
        accountProblem: $accountProblem,
        keptTaxCode: $kept,
        group: static fn(int $id): ?ProductGroup => $groups[$id] ?? null,
        keptGroup: $keptGroup,
        liableToVat: $liable,
    );
}

/** The field errors of $draft (empty = valid). */
function errorsOf(ArticleDraft $draft, ?\Closure $accountProblem = null, string $kept = '', int $keptGroup = 0, bool $liable = true): array
{
    $v = validator($draft, $accountProblem, $kept, $keptGroup, $liable);
    $v->isValid();

    return $v->getFieldErrors();
}

// ── A. validator (offline) ───────────────────────────────────────────────

echo "A. Validator of one article save (offline)\n";
check('A1 a complete draft is valid (financial absent: the account is not checkable → accepted)', errorsOf(draft()) === []);
check('A2 number required', isset(errorsOf(draft(['number' => '']))['number']));
check('A3 number without blank, at most 32', isset(errorsOf(draft(['number' => 'A 1']))['number']) && isset(errorsOf(draft(['number' => str_repeat('9', 33)]))['number']) && errorsOf(draft(['number' => 'WEIN-2024-75/0.75'])) === []);
check('A4 a taken number is refused on the field', str_contains(errorsOf(draft(['number' => 'TAKEN']))['number'] ?? '', 'schon vergeben'));
check('A5 name required, unit at most 16, unit may be empty', isset(errorsOf(draft(['name' => '']))['name']) && isset(errorsOf(draft(['unit' => str_repeat('x', 17)]))['unit']) && errorsOf(draft(['unit' => ''])) === []);
check('A6 price OPTIONAL (owner 2026-11-20: empty = no price row, ArticleValidator::price() null); «abc» and three decimals refused',
    errorsOf(draft(['price' => ''])) === [] && ArticleValidator::price(draft(['price' => '']), 'CHF') === null && isset(errorsOf(draft(['price' => 'abc']))['price']) && isset(errorsOf(draft(['price' => '1.234']))['price']));
check('A7 a negative price is refused with the reason (a return is a negative QUANTITY)', str_contains(errorsOf(draft(['price' => '-5']))['price'] ?? '', 'negativer Menge'));
check('A8 «1\'234.50», «12,5», «0» are prices; normalizePrice gives the decimal', errorsOf(draft(['price' => "1'234.50"])) === [] && ArticleValidator::normalizePrice('12,5') === '12.5' && ArticleValidator::normalizePrice("1'234.50") === '1234.50' && errorsOf(draft(['price' => '0'])) === []);
check('A9 price mode net / gross only', isset(errorsOf(draft(['priceMode' => 'brutto']))['price_mode']) && errorsOf(draft(['priceMode' => 'gross'])) === []);
check('A10 «gültig ab» required with a price (not without one) and a real date', isset(errorsOf(draft(['validFrom' => '']))['valid_from']) && errorsOf(draft(['validFrom' => '', 'price' => ''])) === [] && isset(errorsOf(draft(['validFrom' => '2026-02-30']))['valid_from']) && ArticleValidator::parseDate('2026-02-28') instanceof \DateTimeImmutable);
check('A11 tax code required; an unknown code refused', isset(errorsOf(draft(['taxCode' => '']))['tax_code']) && str_contains(errorsOf(draft(['taxCode' => 'XX']))['tax_code'] ?? '', 'gibt es nicht'));
check('A11b NOT liable to VAT (owner 2026-11-20): an empty tax code is accepted; a given one is still judged',
    errorsOf(draft(['taxCode' => '']), liable: false) === [] && str_contains(errorsOf(draft(['taxCode' => 'XX']), liable: false)['tax_code'] ?? '', 'gibt es nicht'));
check('A12 an INACTIVE tax code: refused as a new reference, kept by the article that carries it (ADR-043 decision 19)',
    str_contains(errorsOf(draft(['taxCode' => 'OLD']))['tax_code'] ?? '', 'inaktiv') && errorsOf(draft(['taxCode' => 'OLD']), null, 'OLD') === []);
check('A13 revenue account required and digits only', isset(errorsOf(draft(['revenueAccount' => '']))['revenue_account']) && isset(errorsOf(draft(['revenueAccount' => '34a0']))['revenue_account']) && isset(errorsOf(draft(['revenueAccount' => '12345678901']))['revenue_account']));
$refusal = static fn(string $n): ?string => $n === '3800' ? 'Konto 3800 ist im Kontenplan nicht «auf Belegen wählbar»' : null;
check('A14 the soft account check: its refusal lands on the field; «not checkable» (null) refuses nothing',
    str_contains(errorsOf(draft(['revenueAccount' => '3800']), $refusal)['revenue_account'] ?? '', 'auf Belegen wählbar') && errorsOf(draft(), $refusal) === []);
$fromBody = ArticleDraft::fromArray(['number' => ' 1001 ', 'name' => 'Beratung', 'tax_code' => ' un ', 'price' => '150', 'price_mode' => 'net', 'valid_from' => '2026-10-14', 'revenue_account' => '3400', 'stock_relevant' => '1', 'evil' => ['x']]);
check('A15 the draft from a form body: trimmed, code upper-cased, the switch read, a missing key is empty / off',
    $fromBody->number === '1001' && $fromBody->taxCode === 'UN' && $fromBody->stockRelevant === true && $fromBody->unit === ''
    && ArticleDraft::fromArray([])->stockRelevant === false && ArticleDraft::fromArray(['number' => ['array']])->number === '');
check('A16 the validator never mutates the draft (a readonly DTO — nothing managed is touched before validation)', (new \ReflectionClass(ArticleDraft::class))->getProperty('number')->isReadOnly());
check('A17 the product group is mandatory (A1) — 0 refused with the reason', str_contains(errorsOf(draft(['productGroup' => 0]))['product_group'] ?? '', 'genau einer'));
check('A18 an unknown group is refused', isset(errorsOf(draft(['productGroup' => 9]))['product_group']));
check('A19 an INACTIVE group: refused as a new placement, kept by the article that hangs there',
    str_contains(errorsOf(draft(['productGroup' => 2]))['product_group'] ?? '', 'inaktiv') && errorsOf(draft(['productGroup' => 2]), null, '', 2) === []);
check('A20 the draft from a form body reads the group; no number is 0',
    ArticleDraft::fromArray(['product_group' => '7'])->productGroup === 7 && ArticleDraft::fromArray(['product_group' => 'x'])->productGroup === 0 && ArticleDraft::fromArray([])->productGroup === 0);
$filled = draft(['taxCode' => '', 'revenueAccount' => ''])->withDefaults('UN', '3200');
$kept   = draft(['taxCode' => 'OLD', 'revenueAccount' => '3400'])->withDefaults('UN', '3200');
check('A21 the group defaults fill only EMPTY fields — a typed value wins; the rest of the draft stays',
    $filled->taxCode === 'UN' && $filled->revenueAccount === '3200' && $kept->taxCode === 'OLD' && $kept->revenueAccount === '3400'
    && $filled->number === '1001' && $filled->productGroup === 1 && $filled->price === '150.00');

// The product description (owner 2026-10-18): optional, multi-line, length-limited; THE line text.
check('A22 the description is optional and at most DESCRIPTION_LENGTH characters',
    errorsOf(draft()) === [] && errorsOf(draft(['description' => str_repeat('x', AbstractProduct::DESCRIPTION_LENGTH)])) === []
    && isset(errorsOf(draft(['description' => str_repeat('x', AbstractProduct::DESCRIPTION_LENGTH + 1)]))['description']));
$described = ArticleDraft::fromArray(['description' => "  Zeile eins\r\nZeile zwei\rZeile drei \n "]);
check('A23 the draft from a form body keeps the description\'s inner line breaks (normalized to \\n), trims its ends; group defaults keep it',
    $described->description === "Zeile eins\nZeile zwei\nZeile drei" && ArticleDraft::fromArray([])->description === ''
    && draft(['description' => "a\nb", 'taxCode' => ''])->withDefaults('UN', '3200')->description === "a\nb");
$lineProduct = new \Z77\Module\Article\Entities\Product('harness', new \DateTimeImmutable());
$lineProduct->describe('Beratung', 'UN', '3400', false);
$lineVariant = new \Z77\Module\Article\Entities\Variant($lineProduct);
$lineLabeled = new \Z77\Module\Article\Entities\Variant($lineProduct, '75 cl');
$plain       = $lineVariant->lineText();
$lineProduct->describe('Beratung', 'UN', '3400', false, "  Analyse und Konzept\r\nvor Ort \n");
check('A24 lineText(): the name alone without a description; else name, "\n", the description (CRLF normalized, ends trimmed); a label follows the name',
    $plain === 'Beratung' && $lineVariant->lineText() === "Beratung\nAnalyse und Konzept\nvor Ort"
    && $lineLabeled->displayName() === 'Beratung 75 cl' && $lineLabeled->lineText() === "Beratung 75 cl\nAnalyse und Konzept\nvor Ort");

// The cost price «Einstandswert» (P7b stage 2, plan §4.4, owner Q12 / board answer 10): optional,
// one value per variant, a non-negative amount with two decimals at most.
check('A25 the cost price is optional; «30», «1\'250.50», «12,5», «0» are amounts; empty → no money',
    errorsOf(draft(['costPrice' => ''])) === [] && errorsOf(draft(['costPrice' => '30'])) === [] && errorsOf(draft(['costPrice' => "1'250.50"])) === []
    && errorsOf(draft(['costPrice' => '12,5'])) === [] && errorsOf(draft(['costPrice' => '0'])) === []
    && ArticleValidator::costPrice(draft(['costPrice' => '']), 'CHF') === null
    && ArticleValidator::costPrice(draft(['costPrice' => "1'250.50"]), 'CHF')?->toDecimal() === '1250.50');
check('A26 a negative cost price and a non-amount are refused on the field `cost_price`, each with its reason',
    str_contains(errorsOf(draft(['costPrice' => '-5']))['cost_price'] ?? '', 'nicht negativ')
    && str_contains(errorsOf(draft(['costPrice' => 'abc']))['cost_price'] ?? '', 'kein Betrag')
    && isset(errorsOf(draft(['costPrice' => '1.234']))['cost_price']));
$costBody = ArticleDraft::fromArray(['cost_price' => ' 30.00 ']);
check('A27 the draft reads `cost_price` from a form body (trimmed, missing = empty), keeps it through the group defaults and maps it back',
    $costBody->costPrice === '30.00' && ArticleDraft::fromArray([])->costPrice === ''
    && draft(['costPrice' => '30', 'taxCode' => ''])->withDefaults('UN', '3200')->costPrice === '30'
    && ($costBody->mapToArray()['cost_price'] ?? null) === '30.00');
check('A28 the variant carries the cost price as money, nullable (column `cost_price`, MoneyType)',
    (static function () use ($lineProduct): bool {
        $p = new \ReflectionProperty(\Z77\Module\Article\Entities\AbstractVariant::class, 'costPrice');
        $v = new \Z77\Module\Article\Entities\Variant($lineProduct);
        $before = $v->getCostPrice();
        $v->setCostPrice(\Z77\Shared\Money\Money::fromDecimal('30.00', 'CHF'));
        $set = $v->getCostPrice()?->toDecimal();
        $v->setCostPrice(null);
        return $p->getType()?->allowsNull() === true && $before === null && $set === '30.00' && $v->getCostPrice() === null;
    })());

// ── G. the product-group tree (offline) ───────────────────────────────────

echo "G. Product-group tree (offline)\n";
$allg   = group(1, 'Allgemein', null, 0);
$dienst = group(2, 'Dienstleistungen', null, 1, true, 'UN', '3400');
$hosting  = group(4, 'Hosting', $dienst, 1);
$beratung = group(3, 'Beratung', $dienst, 0, true, '', '3410');
$intern = group(5, 'Intern', $beratung, 0, false);
$tree   = new ProductGroupTree([$hosting, $intern, $allg, $beratung, $dienst]);
$flat   = static fn(array $rows): array => array_map(static fn($r) => $r['group']->getName() . ':' . $r['depth'], $rows);
check('G1 rows: tree order (roots and siblings by sort key, each followed by its subtree) with the depth',
    $flat($tree->rows()) === ['Allgemein:0', 'Dienstleistungen:0', 'Beratung:1', 'Intern:2', 'Hosting:1']);
check('G2 path and depth', $tree->path(5) === 'Dienstleistungen › Beratung › Intern' && $tree->path(1) === 'Allgemein' && $tree->path(99) === '' && $tree->depth(5) === 2);
check('G3 the subtree of a group includes itself and every level below; a leaf is itself; unknown is empty',
    $tree->subtreeIds(2) === [2, 3, 5, 4] && $tree->subtreeIds(4) === [4] && $tree->subtreeIds(99) === []);
check('G4 defaults: each field from the NEAREST group that sets one — own first, independently per field',
    $tree->defaultsFor(5) === ['taxCode' => 'UN', 'revenueAccount' => '3410']
    && $tree->defaultsFor(4) === ['taxCode' => 'UN', 'revenueAccount' => '3400']
    && $tree->defaultsFor(1) === ['taxCode' => '', 'revenueAccount' => '']);
check('G5 the cycle question: a group itself and everything below it are «within»; a sibling is not',
    $tree->isWithin(2, 2) && $tree->isWithin(5, 2) && !$tree->isWithin(4, 3) && !$tree->isWithin(2, 3));
check('G6 the picker: active groups only, a kept inactive one offered, the own subtree left out',
    $flat($tree->selectable()) === ['Allgemein:0', 'Dienstleistungen:0', 'Beratung:1', 'Hosting:1']
    && in_array('Intern:2', $flat($tree->selectable(keep: 5)), true)
    && $flat($tree->selectable(without: 3)) === ['Allgemein:0', 'Dienstleistungen:0', 'Hosting:1']);
check('G7 child count; ids', $tree->childCount(2) === 2 && $tree->childCount(4) === 0 && count($tree->ids()) === 5 && (new ProductGroupTree([]))->isEmpty());

$gErrors = static function (ProductGroupDraft $d, ?ProductGroup $existing = null, ?\Closure $problem = null) use ($tree): array {
    $codes = ['UN' => taxCode('UN', true), 'OLD' => taxCode('OLD', false)];
    $v     = new ProductGroupValidator($d, $tree, $existing, static fn(string $c): ?TaxCode => $codes[$c] ?? null, $problem);
    $v->isValid();

    return $v->getFieldErrors();
};
check('G8 a complete new group is valid; the name is required and at most 80',
    $gErrors(new ProductGroupDraft('Software', 2)) === [] && isset($gErrors(new ProductGroupDraft('', 2))['name']) && isset($gErrors(new ProductGroupDraft(str_repeat('x', 81), 2))['name']));
check('G9 a name is unique among its SIBLINGS only (case-insensitive); the same name elsewhere and the group\'s own name are fine',
    str_contains($gErrors(new ProductGroupDraft('beratung', 2))['name'] ?? '', 'auf dieser Ebene') && $gErrors(new ProductGroupDraft('Beratung', 1)) === []
    && $gErrors(new ProductGroupDraft('Beratung', 2), $beratung) === []);
check('G10 the parent: unknown refused; the group itself or one below it refused (a cycle); another branch is fine (a move)',
    isset($gErrors(new ProductGroupDraft('X', 99))['parent_id'])
    && str_contains($gErrors(new ProductGroupDraft('Dienstleistungen', 5, 'UN', '3400'), $dienst)['parent_id'] ?? '', 'unter sich selbst')
    && isset($gErrors(new ProductGroupDraft('Dienstleistungen', 2, 'UN', '3400'), $dienst)['parent_id'])
    && $gErrors(new ProductGroupDraft('Beratung', 1, '', '3410'), $beratung) === []);
check('G11 default tax code: optional; unknown refused; an INACTIVE one refused, kept by the group that carries it',
    isset($gErrors(new ProductGroupDraft('X', 0, 'XX'))['default_tax_code']) && str_contains($gErrors(new ProductGroupDraft('X', 0, 'OLD'))['default_tax_code'] ?? '', 'inaktiv')
    && $gErrors(new ProductGroupDraft('Alt', 0, 'OLD'), group(9, 'Alt', null, 0, true, 'OLD')) === []);
$gProblem = static fn(string $n): ?string => $n === '1000' ? 'Konto 1000 ist kein Ertragskonto' : null;
check('G12 default revenue account: optional; digits only; the soft check\'s refusal lands on the field',
    isset($gErrors(new ProductGroupDraft('X', 0, '', '34a'))['default_revenue_account'])
    && str_contains($gErrors(new ProductGroupDraft('X', 0, '', '1000'), null, $gProblem)['default_revenue_account'] ?? '', 'Ertragskonto')
    && $gErrors(new ProductGroupDraft('X', 0, '', ''), null, $gProblem) === []);
$gBody = ProductGroupDraft::fromArray(['name' => ' Wein ', 'parent_id' => '2', 'default_tax_code' => ' un ', 'default_revenue_account' => ' 3200 ', 'evil' => ['x']]);
check('G13 the group draft from a form body: trimmed, code upper-cased, a parent that is no number is a root',
    $gBody->name === 'Wein' && $gBody->parentId === 2 && $gBody->defaultTaxCode === 'UN' && $gBody->defaultRevenueAccount === '3200'
    && ProductGroupDraft::fromArray(['parent_id' => '-1'])->parentId === 0 && ProductGroupDraft::fromArray([])->name === '');
check('G14 ProductGroup is a TreeNode of the shared TreeService; its parent moves only through moveUnder() (a relation, not an id)',
    $intern instanceof \Z77\Shared\Tree\TreeNode && $intern->getParentId() === 3
    && throws(fn() => $intern->setParentId(2), \LogicException::class) && caught(fn() => $intern->setParentId(3), \Throwable::class) === null);

// ── P. the group picker in the toolbar (offline) ──────────────────────────

echo "P. Group picker in the toolbar (offline)\n";
require_once $root . '/packages/kernel/core/src/autoload/prod/php/Helper.php';
// Renders a template the way TemplateRenderer::partial() does (prefixed locals, EXTR_SKIP), with
// `Z77\Shared` resolved to the kernel's templates and everything else to module-article's.
$tplRenderer = new class($root) {
    public function __construct(private string $root) {}
    public function partial(string $path, array $context = [], ?string $ns = null): string
    {
        $dir = match ($ns) {
            'Z77\\Shared'          => $this->root . '/packages/kernel/shared/res/view/templates/',
            'Z77\\Module\\Vat'      => $this->root . '/packages/module-vat/res/view/templates/',
            'Z77\\Module\\Mandator' => $this->root . '/packages/module-mandator/res/view/templates/',
            default                => $this->root . '/packages/module-article/res/view/templates/',
        };
        return (function (string $z77TplPath, array $z77TplContext) { extract($z77TplContext, EXTR_SKIP); ob_start(); require $z77TplPath; return ob_get_clean(); })->call($this, $dir . $path . '.tpl.php', $context);
    }
};
$pDefinition = \Z77\Module\Article\Ui\ArticleListing::definition($tree->ids());
$pState      = $pDefinition->read(['group' => '3', 'f_name' => 'Sup', 'page' => '2']);
$pCounts     = $tree->totals([1 => 4, 3 => 2, 5 => 1, 4 => 3]);
check('P1 totals: what a group holds INCLUDING its sub-groups; a group without articles is 0',
    $pCounts[1] === 4 && $pCounts[2] === 6 && $pCounts[3] === 3 && $pCounts[4] === 3 && $pCounts[5] === 1 && count($pCounts) === 5);
check('P1a totals: an empty tree has none, a group without any direct count is 0', (new ProductGroupTree([]))->totals([]) === [] && $tree->totals([])[2] === 0);
$pickerHtml = $tplRenderer->partial('Backend/ArticleController/groupPicker', [
    'tree' => $tree, 'state' => $pState, 'group' => 3, 'counts' => $pCounts, 'actionBase' => '/backend/order/article',
]);
preg_match('#<script type="application/json" data-tree-picker-data>(.*?)</script>#s', $pickerHtml, $pm);
$island = json_decode($pm[1] ?? 'null', true);
check('P2 the field: label «Warengruppe», the chosen group\'s path shortened (the parent muted, then the name), the full path as title, «×» clears to the list without the group',
    str_contains($pickerHtml, 'data-tree-picker') && str_contains($pickerHtml, '<span class="be-tree-picker__label">Warengruppe</span>')
    && str_contains($pickerHtml, '<span class="be-tree-picker__up">Dienstleistungen › </span>Beratung</span>')
    && str_contains($pickerHtml, 'title="Dienstleistungen › Beratung"')
    && preg_match('#<a class="be-tree-picker__clear" href="/backend/order/article/list\?f_name=Sup"#', $pickerHtml) === 1);
$deep = $tplRenderer->partial('Backend/ArticleController/groupPicker', ['tree' => $tree, 'state' => $pState, 'group' => 5, 'counts' => $pCounts]);
$none = $tplRenderer->partial('Backend/ArticleController/groupPicker', ['tree' => $tree, 'state' => $pDefinition->read([]), 'group' => null, 'counts' => $pCounts]);
check('P3 a deeper group: «root › … › name»; no group: «Alle Warengruppen» and no «×»',
    str_contains($deep, '<span class="be-tree-picker__up">Dienstleistungen › … › </span>Intern</span>')
    && str_contains($none, '<span class="be-tree-picker__value">Alle Warengruppen</span>') && !str_contains($none, 'be-tree-picker__clear'));
check('P4 without the script: a <details> whose panel lists «Alle Warengruppen» and every group as a link with ?group=<id> (the rest of the state kept, the page back to 1; a region link — inert outside a region, also in a window before the script enhances it), indented by depth, the chosen one aria-current, an inactive one marked',
    str_contains($pickerHtml, '<details class="be-tree-picker__details">') && str_contains($pickerHtml, 'data-tree-picker-fallback')
    && substr_count($pickerHtml, 'class="be-tree-picker__link"') === 6
    && str_contains($pickerHtml, 'href="/backend/order/article/list?f_name=Sup&amp;group=5" data-fetch-region-link style="--be-tree-picker-depth: 2"')
    && preg_match('#href="/backend/order/article/list\?f_name=Sup&amp;group=3" data-fetch-region-link style="--be-tree-picker-depth: 1" aria-current="true"#', $pickerHtml) === 1
    && str_contains($pickerHtml, '<span class="be-tree-picker__note">(inaktiv)</span>') && !str_contains($pickerHtml, 'page=2'));
$islandNodes = array_column($island['nodes'] ?? [], null, 'id');
check('P5 the data island: the value, «all» (link without the group, the count of all), every node in tree order with parent, name, count incl. sub-groups, its link, the note',
    is_array($island) && $island['value'] === 3 && $island['all']['href'] === '/backend/order/article/list?f_name=Sup' && $island['all']['count'] === 10
    && array_column($island['nodes'], 'id') === [1, 2, 3, 5, 4]
    && $islandNodes[3] === ['id' => 3, 'parent' => 2, 'name' => 'Beratung', 'count' => 3, 'href' => '/backend/order/article/list?f_name=Sup&group=3']
    && $islandNodes[1]['parent'] === null && $islandNodes[5]['note'] === 'inaktiv' && $island['text']['search'] === 'Gruppe suchen …');
$evil = new ProductGroupTree([group(1, '</script><img src=x onerror=alert(1)>')]);
$evilHtml = $tplRenderer->partial('Backend/ArticleController/groupPicker', ['tree' => $evil, 'state' => \Z77\Module\Article\Ui\ArticleListing::definition($evil->ids())->read([]), 'group' => 1, 'counts' => []]);
check('P6 names travel escaped: no </script> breakout from the island, no markup in the field or the links; no inline handler (Rule 7)',
    substr_count($evilHtml, '</script>') === 1 && !str_contains($evilHtml, '<img') && str_contains($evilHtml, '</script>')
    && !preg_match('/\son[a-z]+\s*=\s*["\']/i', $pickerHtml . $evilHtml));
check('P7 an empty tree renders nothing', trim($tplRenderer->partial('Backend/ArticleController/groupPicker', ['tree' => new ProductGroupTree([]), 'state' => $pState, 'group' => null])) === '');
$traitSource = (string) file_get_contents($root . '/packages/module-article/src/Ui/ArticleControllerTrait.php');
check('P8 the list puts the picker in the TOOLBAR (hc2), not at the top of the rail (owner 2026-10-18); the old rail template is gone',
    str_contains($traitSource, "addPartials('groupPicker', 'Backend/ArticleController', self::ARTICLE_NS, 'hc2')")
    && !str_contains($traitSource, "'railSelect')") && !is_file($root . '/packages/module-article/res/view/templates/Backend/ArticleController/groupSelect.tpl.php'));
$pStatus = $tplRenderer->partial('Backend/ArticleController/toolbar', ['state' => $pState, 'actionBase' => '/backend/order/article']);
$pSearch = static fn(array $query): string => \Z77\Module\Article\Ui\ArticleListing::search($pDefinition->read($query), $tree)->active;
check('P9 the filter «Aktive ▾» beside it (table rule 6, owner 2026-12-20): `active` rests on «Aktive», «Inaktive» and «Alle» are links that keep the group and the search; it reaches the repository; a partial of its own (hc2), so it stands on an empty tree too; the group counts follow it',
    $pSearch([]) === 'active' && $pSearch(['active' => 'inactive']) === 'inactive' && $pSearch(['active' => 'all', 'group' => '3']) === 'all' && $pSearch(['active' => 'x']) === 'active'
    && str_contains($pStatus, '<span class="be-tree-picker__label">Status</span>') && str_contains($pStatus, 'f_name=Sup&amp;group=3&amp;active=inactive"') && str_contains($pStatus, 'f_name=Sup&amp;group=3&amp;active=all"') && !str_contains($pStatus, 'type="search"')
    && str_contains($traitSource, "addPartials('toolbar', 'Backend/ArticleController', self::ARTICLE_NS, 'hc2')") && str_contains($traitSource, "productCounts(\$state->extra('active'))"));

// ── F. the group FIELDS of the two windows (offline, owner 2026-12-18) ──────

echo "F. «Warengruppe» and «Übergeordnete Gruppe» as the searchable tree field (offline, owner 2026-12-18)\n";
// A tree with an inactive leaf (Intern) and an inactive group ABOVE an active one (Alt › Workshop).
$fAllg     = group(1, 'Allgemein', null, 0);
$fDienst   = group(2, 'Dienstleistungen', null, 1);
$fBeratung = group(3, 'Beratung', $fDienst, 0);
$fHosting  = group(4, 'Hosting', $fDienst, 1);
$fIntern   = group(5, 'Intern', $fBeratung, 0, false);
$fAlt      = group(6, 'Alt', $fBeratung, 1, false);
$fWorkshop = group(7, 'Workshop', $fAlt, 0);
$fTree     = new ProductGroupTree([$fWorkshop, $fHosting, $fAlt, $fIntern, $fAllg, $fBeratung, $fDienst]);
$fIds      = static fn(array $rows): array => array_map(static fn(array $r): int => (int) $r['group']->getId(), $rows);
$fPick     = static fn(array $nodes): array => array_values(array_map(static fn(array $n): int => $n['id'], array_filter($nodes, static fn(array $n): bool => ($n['pick'] ?? true) !== false)));
check('F1 selectableNodes(): the choosable nodes are EXACTLY selectable() in tree order; an inactive group above an active one stays in the path (pick: false, «inaktiv»), an inactive leaf is left out',
    $fTree->selectableNodes() === [
        ['id' => 1, 'parent' => null, 'name' => 'Allgemein'], ['id' => 2, 'parent' => null, 'name' => 'Dienstleistungen'], ['id' => 3, 'parent' => 2, 'name' => 'Beratung'],
        ['id' => 6, 'parent' => 3, 'name' => 'Alt', 'note' => 'inaktiv', 'pick' => false], ['id' => 7, 'parent' => 6, 'name' => 'Workshop'], ['id' => 4, 'parent' => 2, 'name' => 'Hosting'],
    ] && $fPick($fTree->selectableNodes()) === $fIds($fTree->selectable()));
check('F2 the kept group (an article that hangs in an inactive group) is choosable with «inaktiv»; the same set as selectable(keep:)',
    in_array(['id' => 5, 'parent' => 3, 'name' => 'Intern', 'note' => 'inaktiv'], $fTree->selectableNodes(keep: 5), true)
    && $fPick($fTree->selectableNodes(keep: 5)) === $fIds($fTree->selectable(keep: 5)) && $fPick($fTree->selectableNodes(keep: 6)) === $fIds($fTree->selectable(keep: 6)));
check('F3 the parent field leaves out the group itself and its whole subtree (a cycle) — also as a path; a kept inactive parent is choosable',
    array_column($fTree->selectableNodes(keep: 2, without: 3), 'id') === [1, 2, 4] && $fPick($fTree->selectableNodes(keep: 2, without: 3)) === $fIds($fTree->selectable(keep: 2, without: 3))
    && array_column($fTree->selectableNodes(without: 2), 'id') === [1]
    && array_column($fTree->selectableNodes(keep: 3, without: 6), 'id') === [1, 2, 3, 4]
    && $fPick($fTree->selectableNodes(keep: 6, without: 7)) === [1, 2, 3, 6, 4] && $fIds($fTree->selectable(keep: 6, without: 7)) === [1, 2, 3, 6, 4]);

$fSelect = static function (string $html, string $name): array {
    preg_match('#<select class="be-tree-picker__select" name="' . $name . '"[^>]*>(.*?)</select>#s', $html, $m);
    preg_match_all('#<option value="([^"]*)"( selected)?>([^<]*)</option>#', $m[1] ?? '', $o, PREG_SET_ORDER);
    return array_map(static fn(array $x): array => ['value' => $x[1], 'selected' => $x[2] !== '', 'text' => html_entity_decode($x[3], ENT_QUOTES, 'UTF-8')], $o);
};
$fIsland = static function (string $html, string $id): ?array {
    return preg_match('#id="' . $id . '"[^>]*>.*?<script type="application/json" data-tree-picker-data>(.*?)</script>#s', $html, $m) ? json_decode($m[1], true) : null;
};
$fArticleValidator = static function (ArticleDraft $d, int $kept = 0) use ($fTree): ArticleValidator {
    $v = new ArticleValidator($d, numberTaken: static fn(string $n): bool => false, taxCode: static fn(string $c): ?TaxCode => $c === 'UN' ? taxCode('UN', true) : null,
        group: static fn(int $id): ?ProductGroup => $fTree->find($id), keptGroup: $kept);
    $v->isValid();
    return $v;
};
$fArticle = static fn(ArticleDraft $d, array $nodes, int $kept = 0): string => $tplRenderer->partial('Backend/ArticleController/edit', [
    'product' => null, 'variant' => null, 'draft' => $d, 'version' => 0, 'validator' => $fArticleValidator($d, $kept), 'codes' => [], 'groups' => $nodes,
    'accounts' => [], 'ledger' => false, 'liableToVat' => false, 'history' => [], 'fmt' => static fn($m) => (string) $m, 'entityCsrf' => '',
    'csrfToken' => 'tok', 'window' => true, 'origin' => 'page', 'actionBase' => '/backend/order/article',
]);
$fNew  = $fArticle(draft(['productGroup' => 0]), $fTree->selectableNodes());
$fOpts = $fSelect($fNew, 'product_group');
check('F4 the article window: «Warengruppe» is the shared tree picker as a form field — its <label for> on the select, no bare select any more',
    str_contains($fNew, '<label for="article-product_group">Warengruppe</label>')
    && str_contains($fNew, '<div class="be-tree-picker be-tree-picker--field" id="article-product_group-picker" data-tree-picker data-tree-picker-field>')
    && str_contains($fNew, '<details class="be-tree-picker__details" hidden>')
    && str_contains($fNew, '<select class="be-tree-picker__select" name="product_group" id="article-product_group" aria-label="Warengruppe" aria-invalid="true" data-tree-picker-select>')
    && !str_contains($fNew, '<select id="article-product_group"'));
check('F5 …the options: «– wählen –» = 0 first (chosen for a new article), then EXACTLY the groups of before (selectable(), tree order), each named by its path',
    ($fOpts[0] ?? null) === ['value' => '0', 'selected' => true, 'text' => '– wählen –']
    && array_map('intval', array_slice(array_column($fOpts, 'value'), 1)) === $fIds($fTree->selectable())
    && array_column($fOpts, 'text') === ['– wählen –', 'Allgemein', 'Dienstleistungen', 'Dienstleistungen › Beratung', 'Dienstleistungen › Beratung › Alt › Workshop', 'Dienstleistungen › Hosting']);
$fData = $fIsland($fNew, 'article-product_group-picker');
check('F6 …required: no «×», «– wählen –» is no choice in the popover (all: value 0, pick false — the server refuses 0); the island carries the nodes, no link',
    !str_contains($fNew, 'data-tree-picker-clear')
    && ($fData['all'] ?? null) === ['label' => '– wählen –', 'value' => '0', 'pick' => false] && $fData['value'] === null
    && $fData['nodes'] === $fTree->selectableNodes() && !str_contains((string) json_encode($fData), '"href"')
    && ($fData['text']['allIn'] ?? '') === 'In «%s»' && ($fData['text']['search'] ?? '') === 'Gruppe suchen …');
check('F7 …an error: the select aria-invalid (the field draws the border), the message under it, «1 Fehler» points at the select',
    str_contains($fNew, 'Eine Warengruppe wählen. Jeder Artikel hängt in genau einer.') && str_contains($fNew, '<label class="z77-form-actions__errors" for="article-product_group">1 Fehler</label>'));
$fKept = $fArticle(draft(['productGroup' => 5]), $fTree->selectableNodes(keep: 5), 5);
$fKeptOpts = array_values(array_filter($fSelect($fKept, 'product_group'), static fn(array $o): bool => $o['selected']));
check('F8 an article in an inactive group keeps it: chosen, «(inaktiv)», the field shows the shortened path; no error',
    $fKeptOpts === [['value' => '5', 'selected' => true, 'text' => 'Dienstleistungen › Beratung › Intern (inaktiv)']]
    && str_contains($fKept, '<span class="be-tree-picker__value"><span class="be-tree-picker__up">Dienstleistungen › … › </span>Intern</span>')
    && str_contains($fKept, 'title="Dienstleistungen › Beratung › Intern"') && !str_contains($fKept, 'aria-invalid="true" data-tree-picker-select'));

$fGroup = static fn(ProductGroup $g, int $parent, array $nodes, ?ProductGroupValidator $v = null): string => $tplRenderer->partial('Backend/ProductGroupController/edit', [
    'group' => $g, 'draft' => new ProductGroupDraft($g->getName(), $parent), 'version' => 1, 'validator' => $v ?? new ProductGroupValidator(new ProductGroupDraft($g->getName(), $parent)),
    'parents' => $nodes, 'inherited' => ['taxCode' => '', 'revenueAccount' => ''], 'path' => $fTree->path((int) $g->getId()), 'codes' => [], 'accounts' => [],
    'entityCsrf' => 'x', 'csrfToken' => 'tok', 'window' => true, 'origin' => 'page', 'actionBase' => '/backend/order/product-group',
]);
$fGHtml = $fGroup($fBeratung, 2, $fTree->selectableNodes(keep: 2, without: 3));
$fGOpts = $fSelect($fGHtml, 'parent_id');
$fGData = $fIsland($fGHtml, 'group-parent_id-picker');
check('F9 the group window: «Übergeordnete Gruppe» is the same field — label for the select, «– keine (oberste Ebene) –» = 0 first, then EXACTLY the parents of before (the own subtree left out), the current parent chosen',
    str_contains($fGHtml, '<label for="group-parent_id">Übergeordnete Gruppe</label>')
    && str_contains($fGHtml, '<select class="be-tree-picker__select" name="parent_id" id="group-parent_id" aria-label="Übergeordnete Gruppe" data-tree-picker-select>')
    && ($fGOpts[0] ?? null) === ['value' => '0', 'selected' => false, 'text' => '– keine (oberste Ebene) –']
    && array_map('intval', array_slice(array_column($fGOpts, 'value'), 1)) === $fIds($fTree->selectable(keep: 2, without: 3))
    && array_column(array_filter($fGOpts, static fn(array $o): bool => $o['selected']), 'value') === ['2']
    && !in_array('3', array_column($fGOpts, 'value'), true) && !in_array('7', array_column($fGOpts, 'value'), true));
check('F10 …«none» is a choice there (all: value 0, no pick:false), «×» puts the group on the top level; no node of its own subtree in the island',
    ($fGData['all'] ?? null) === ['label' => '– keine (oberste Ebene) –', 'value' => '0'] && $fGData['value'] === 2
    && preg_match('#<button type="button" class="be-tree-picker__clear" data-tree-picker-clear title="Auf die oberste Ebene" [^>]*hidden>×</button>#', $fGHtml) === 1
    && array_column($fGData['nodes'], 'id') === [1, 2, 4] && ($fGData['text']['allIn'] ?? '') === 'Unter «%s»');
$fRoot = $fGroup($fAllg, 0, $fTree->selectableNodes(without: 1));
check('F11 a root group: «– keine (oberste Ebene) –» chosen, the field shows it, no «×» shown',
    ($fSelect($fRoot, 'parent_id')[0] ?? null) === ['value' => '0', 'selected' => true, 'text' => '– keine (oberste Ebene) –']
    && str_contains($fRoot, '<span class="be-tree-picker__value">– keine (oberste Ebene) –</span>'));
$fEvilTree = new ProductGroupTree([group(1, '</script><img src=x onerror=alert(1)>'), group(2, 'A & «B»', null, 1)]);
$fEvil = $fArticle(draft(['productGroup' => 1]), $fEvilTree->selectableNodes());
check('F12 names travel escaped — in the options, the field and the island (no </script> breakout, no markup from data, no inline handler)',
    !str_contains($fEvil, '<img') && str_contains($fEvil, '&lt;/script&gt;&lt;img src=x onerror=alert(1)&gt;</option>')
    && str_contains($fEvil, '>A &amp; «B»</option>') && preg_match('#data-tree-picker-data>[^<]*\\\\u003C/script\\\\u003E\\\\u003Cimg#', $fEvil) === 1
    && !preg_match('/\son[a-z]+\s*=\s*["\']/i', $fNew . $fGHtml));
// The server, unchanged: what the field posts is the option's value, judged by the same validators.
$fArticleErr = static fn(string $posted, int $kept = 0): ?string => $fArticleValidator(draft(['productGroup' => ArticleDraft::fromArray(['product_group' => $posted])->productGroup]), $kept)->getFieldErrors()['product_group'] ?? null;
check('F13 the article: every offered option value is accepted as posted; 0 («– wählen –»), an inactive group (Intern, Alt — not offered) and an unknown id are refused with the messages of before; the kept one is accepted',
    array_filter(array_slice(array_column($fOpts, 'value'), 1), static fn(string $v): bool => $fArticleErr($v) !== null) === []
    && str_contains((string) $fArticleErr('0'), 'genau einer') && str_contains((string) $fArticleErr('5'), 'inaktiv') && str_contains((string) $fArticleErr('6'), 'inaktiv')
    && str_contains((string) $fArticleErr('99'), 'gibt es nicht mehr') && $fArticleErr('5', 5) === null);
$fParentErr = static function (string $posted) use ($fTree, $fBeratung): ?string {
    $v = new ProductGroupValidator(ProductGroupDraft::fromArray(['name' => 'Beratung', 'parent_id' => $posted]), $fTree, $fBeratung);
    $v->isValid();
    return $v->getFieldErrors()['parent_id'] ?? null;
};
check('F14 the parent: every offered option value and 0 are accepted as posted; the group itself and its subtree (3, 5, 6, 7 — not offered) are refused as a cycle, an unknown id as gone',
    array_filter(array_column($fGOpts, 'value'), static fn(string $v): bool => $fParentErr($v) !== null) === []
    && array_filter(['3', '5', '6', '7'], static fn(string $v): bool => !str_contains((string) $fParentErr($v), 'unter sich selbst')) === []
    && str_contains((string) $fParentErr('99'), 'gibt es nicht mehr'));
$fHelpA = (string) file_get_contents($root . '/packages/module-article/res/view/templates/Backend/ArticleController/edit.help.tpl.php');
$fHelpG = (string) file_get_contents($root . '/packages/module-article/res/view/templates/Backend/ProductGroupController/edit.help.tpl.php');
check('F15 the old indented options are gone (one field for both windows, Rule 9); the help of both fields names the search',
    !is_file($root . '/packages/module-article/res/view/templates/partials/productGroupOptions.tpl.php')
    && str_contains($fHelpA, 'ein Suchfeld findet eine Gruppe auf allen Ebenen') && str_contains($fHelpG, 'ein Suchfeld findet eine Gruppe auf allen Ebenen'));

// ── Q. the article picker (offline) ──────────────────────────────────────

echo "Q. Article picker (offline)\n";
\Z77\Core\DI::getInstance()->set('CsrfService', fn() => new class { public function getToken(): string { return 'tok-w'; } }, true);
check('Q1 the address state: the quick search trimmed and cut, a group only of the tree, the target a plain id (never a selector), a context value short and plain, the url without empty values',
    ListPicker::quickText('  sd 32  ') === 'sd 32' && mb_strlen(ListPicker::quickText(str_repeat('ä', 150))) === ListPicker::QUICK_LENGTH && ListPicker::quickText(['x']) === ''
    && ($qGroupOf = static fn(mixed $id): ?int => \Z77\Module\Article\Ui\ArticleListing::groupOf(ArticlePicker::definition($tree->ids())->read(['group' => $id])))('3') === 3
    && $qGroupOf('99') === null && $qGroupOf('3 ') === null && $qGroupOf(null) === null
    && ArticlePicker::target('order-row-n2-article') === 'order-row-n2-article' && ArticlePicker::target('#x') === '' && ArticlePicker::target('a b') === '' && ArticlePicker::target('x"><img') === '' && ArticlePicker::target('1a') === ''
    && ArticlePicker::contextValue('2026-10-19') === '2026-10-19' && ArticlePicker::contextValue('gross') === 'gross' && ArticlePicker::contextValue('<b>') === '' && ArticlePicker::contextValue(null) === ''
    && ArticlePicker::url('/p/article-pick', ['q' => '', 'group' => null, 'target' => 'r-1', 'price_mode' => 'net']) === '/p/article-pick?target=r-1&price_mode=net'
    && ArticlePicker::url('/p/article-pick', ['q' => '']) === '/p/article-pick');
$qDef  = ArticlePicker::definition($tree->ids(), 'Preis brutto');
$qFind = static fn(array $query, string $text = '', bool $stockOnly = false) => ArticlePicker::search($qDef->read($query), $text, $tree, $stockOnly);
$qSearch = $qFind(['f_number' => 'sd', 'f_name' => 'card', 'group' => '2', 'sort' => 'name', 'dir' => 'desc'], 'klasse 10');
check('Q2 the search: the column searches AND the quick search together (owner 2026-12-19), choosable only, the group WITH its sub-groups, the sort of the list; nothing asked = every choosable one by number',
    $qSearch->number === 'sd' && $qSearch->name === 'card' && $qSearch->text === 'klasse 10' && $qSearch->activeOnly && $qSearch->groupIds === $tree->subtreeIds(2)
    && $qSearch->sort === 'name' && $qSearch->descending
    && ($qAll = $qFind([]))->groupIds === null && $qAll->text === null && $qAll->number === null && $qAll->name === null && $qAll->activeOnly && $qAll->sort === 'number' && !$qAll->descending);
$qProduct = new \Z77\Module\Article\Entities\Product('test', new \DateTimeImmutable());
$qProduct->describe('SD-Card <32 GB>', 'UN', '3200', true, "Klasse 10\nzweite Zeile");
$qVariant = new \Z77\Module\Article\Entities\Variant($qProduct);
(new \ReflectionProperty(\Z77\Module\Article\Entities\AbstractVariant::class, 'id'))->setValue($qVariant, 7);
$qVariant->identify('SD-32', 'Stk');
$qOther = new \Z77\Module\Article\Entities\Variant($qProduct);
(new \ReflectionProperty(\Z77\Module\Article\Entities\AbstractVariant::class, 'id'))->setValue($qOther, 8);
$qOther->identify('SD-64', 'Stk');
$qKeep = ['_origin' => 'window:4', 'target' => 'order-row-2-article', 'order_date' => '2026-10-19', 'price_mode' => 'gross'];
// The read as the pick action does it: a request double, a count, the rows — no database.
$qRead = static function (array $query, int $total, array $rows) use ($qDef, $tree): array {
    $asked   = null;
    $request = new class($query) {
        public function __construct(private array $query) {}
        public function getGetParameter(string $key): mixed { return $this->query[$key] ?? null; }
    };
    $picker = ListPicker::read($qDef, $request, static fn($state, string $text) => ArticlePicker::search($state, $text, $tree),
        static fn(): int => $total, static function ($search, int $offset, int $limit) use ($rows, &$asked): array { $asked = [$search->text, $offset, $limit]; return $rows; }, quick: true);

    return [$picker, $asked];
};
$qView = static fn(ListPicker $picker, ?int $group, array $prices = [], bool $window = true, array $keep = []): string => $tplRenderer->partial('Backend/ArticlePicker/pick', [
    'window' => $window, 'tree' => $tree, 'group' => $group, 'definition' => $qDef, 'picker' => $picker, 'prices' => $prices, 'pickUrl' => '/p/article-pick', 'keep' => $keep,
]);
[$qPicker, $qAsked] = $qRead(['q' => 'sd', 'f_name' => 'card', 'group' => '3', 'sort' => 'name', 'page' => '2'], 60, [$qVariant, $qOther]);
$qHtml = $qView($qPicker, 3, [7 => '24.90', 8 => ''], true, $qKeep);
check('Q3 the window: mask article-pick, the pick list, no action row (no «Schliessen» — the × of the window closes, ADR-049 addendum 2026-12-08); ONE fetch region with the group picker (the shared partial) and the quick search (autofocus, data-pick-search), a field of the LIST\'S form — its links and forms carry _origin, target, the context and the state',
    str_contains($qHtml, 'data-window="article-pick"') && str_contains($qHtml, 'data-pick-list') && !str_contains($qHtml, 'Schliessen') && !str_contains($qHtml, 'z77-form-actions')
    && substr_count($qHtml, 'data-fetch-region="' . $qDef->region() . '"') === 1 && $qDef->region() === 'article-pick-list' && str_contains($qHtml, 'id="article-pick-group"')
    && preg_match('#<input class="be-input be-input--sm" type="search" id="article-pick-q" name="q" form="article-pick" value="sd"[^>]*autofocus data-pick-search>#s', $qHtml) === 1
    && substr_count($qHtml, 'name="target" value="order-row-2-article"') === 2 && str_contains($qHtml, '<input type="hidden" name="group" value="3">')
    && str_contains($qHtml, 'href="/p/article-pick?_origin=window%3A4&amp;target=order-row-2-article&amp;order_date=2026-10-19&amp;price_mode=gross&amp;q=sd&amp;f_name=card&amp;group=5&amp;sort=name"')
    && str_contains($qHtml, 'class="be-tree-picker__clear" href="/p/article-pick?_origin=window%3A4&amp;target=order-row-2-article&amp;order_date=2026-10-19&amp;price_mode=gross&amp;q=sd&amp;f_name=card&amp;sort=name" data-fetch-region-link'));
check('Q4 the rows: ONE trigger per row — the leading icon «Übernehmen», a submit of the choice form with the number (the first active), named for a screen reader; Nr. and Bezeichnung (the first description line muted) are the search labels of their columns, Einheit and the source\'s price («–» without one) plain; escaped, no inline handler (Rule 7)',
    str_contains($qHtml, '<button type="submit" form="article-pick-choose" name="article" value="SD-32" class="be-icon-btn" title="Übernehmen" aria-label="«SD-Card &lt;32 GB&gt;» übernehmen" data-pick-item data-pick-active>')
    && substr_count($qHtml, 'name="article" value="') === 2 && substr_count($qHtml, 'data-pick-item') === 2 && substr_count($qHtml, 'data-pick-active') === 1
    && substr_count($qHtml, 'form="article-pick-choose"') === 2
    && preg_match_all('#<label class="be-list__cell[^"]*" for="' . $qDef->inputId('f_number') . '"[^>]*>SD-(32|64)</label>#', $qHtml) === 2
    && preg_match_all('#<label class="be-list__cell[^"]*" for="' . $qDef->inputId('f_name') . '"[^>]*>SD-Card &lt;32 GB&gt; <span class="be-list__cell--muted">Klasse 10</span></label>#', $qHtml) === 2
    && !str_contains($qHtml, 'zweite Zeile') && str_contains($qHtml, 'Preis brutto') && str_contains($qHtml, '>24.90</span>') && str_contains($qHtml, 'title="Kein Preis an diesem Datum">–')
    && str_contains($qHtml, '<form method="post" action="/p/article-pick" id="article-pick-choose">') && str_contains($qHtml, 'name="_origin" value="window:4"') && str_contains($qHtml, 'name="csrf_token" value="tok-w"')
    && !preg_match('/\son[a-z]+\s*=\s*["\']/i', $qHtml) && !str_contains($qHtml, '<32') && !str_contains($qHtml, 'be-pick__item') && !str_contains($qHtml, 'find--shown'));
check('Q4a every match is reachable (until 2026-12-19 the list stopped at 50): the database is asked for the page (25), the count is the whole, the pager walks inside the window with the state; Nr. and Bezeichnung sort, Einheit and the price do not; «Zurücksetzen» clears searches, quick search and sort — and keeps the group',
    $qAsked === ['sd', 25, 25] && $qPicker->paging->total === 60 && str_contains($qHtml, '<span class="be-list__section-badge" title="Artikel">60</span>') && !str_contains($qHtml, 'Die ersten')
    && preg_match('#<a data-fetch-region-link [^>]*href="/p/article-pick\?_origin=window%3A4&amp;target=order-row-2-article&amp;order_date=2026-10-19&amp;price_mode=gross&amp;q=sd&amp;f_name=card&amp;group=3&amp;sort=name&amp;page=3"#', $qHtml) === 1
    && preg_match_all('/ data-sort(="(asc|desc)")?>/', $qHtml) === 2
    && str_contains($qHtml, 'href="/p/article-pick?_origin=window%3A4&amp;target=order-row-2-article&amp;order_date=2026-10-19&amp;price_mode=gross&amp;group=3"')
    && str_contains($qView($qRead(['q' => 'sd'], 2, [$qVariant, $qOther])[0], null), '>Zurücksetzen</a>') && !str_contains($qView($qRead([], 2, [$qVariant, $qOther])[0], null), '>Zurücksetzen</a>'));
$qPage = $qView($qRead([], 0, [])[0], null, [], false);
check('Q5 without the script a page: no window attributes, no Schliessen; an empty result says so — and «gefunden» once something was searched',
    !str_contains($qPage, 'data-window=') && !str_contains($qPage, 'Schliessen') && str_contains($qPage, 'Noch kein aktiver Artikel.')
    && str_contains($qView($qRead(['q' => 'x'], 0, [])[0], null), 'Kein Artikel gefunden.') && str_contains($qView($qRead(['f_number' => 'x'], 0, [])[0], null), 'Kein Artikel gefunden.'));
$qTrait = (string) file_get_contents($root . '/packages/module-article/src/Ui/ArticlePickerTrait.php');
check('Q6 the picker knows no source (article does not name order — K13 rule): the price and the answer are the mounting trait\'s; the choice is judged again and closes this window first',
    !str_contains($qTrait, 'Z77\\Module\\Order') && str_contains($qTrait, 'abstract protected function articlePickPrices(') && str_contains($qTrait, 'abstract protected function articlePickedCommands(')
    && str_contains($qTrait, 'ArticlePicker::isChoosable($variant)') && str_contains($qTrait, "->addCommand('close-modal')")
    && str_contains($qTrait, "addPartials('pick', 'Backend/ArticlePicker', ArticlePicker::NS)"));
check('Q7 choosable: an active variant of an active product only',
    ArticlePicker::isChoosable($qVariant) && !ArticlePicker::isChoosable(null)
    && (function () use ($qProduct, $qVariant) { $qVariant->setActive(false); $a = ArticlePicker::isChoosable($qVariant); $qVariant->setActive(true); $qProduct->setActive(false); $b = ArticlePicker::isChoosable($qVariant); $qProduct->setActive(true); return !$a && !$b; })());
check('Q8 «+ Artikel» keeps the window (owner 2026-10-20): close-modal only for a pick FOR A FIELD; without a target the window stays, no message (the list grows, owner 2026-10-21); the window is a chooser — a click outside closes it (data-window-dismiss)',
    preg_match('#if \(\$target !== \'\'\) \{\s*\$response->addCommand\(\'close-modal\'\);#', $qTrait) === 1
    && !str_contains($qTrait, 'hinzugefügt')
    && substr_count($qTrait, "addCommand('close-modal')") === 1 && str_contains($qHtml, 'data-window-dismiss'));

// ── K. the stock seam (offline) ──────────────────────────────────────────

echo "K. Stock seam (offline)\n";
check('K1 quantities: three places, the sign kept (an inflow / a return), «-0» is zero',
    StockLineTarget::quantity('2') === '2.000' && StockLineTarget::quantity('-1.5') === '-1.500' && StockLineTarget::quantity('-0') === '0.000' && StockLineTarget::quantity('007.25') === '7.250');
check('K2 quantities: four places, text, a float-looking exponent are refused',
    throws(fn() => StockLineTarget::quantity('1.2345'), \InvalidArgumentException::class) && throws(fn() => StockLineTarget::quantity('abc'), \InvalidArgumentException::class) && throws(fn() => StockLineTarget::quantity('1e3'), \InvalidArgumentException::class));
$line = new StockLineTarget('17', 5, '3', '0');
check('K3 a line target: reference, variant, reserved / consumed normalised; default zero', $line->lineRef === '17' && $line->variantId === 5 && $line->reserved === '3.000' && $line->consumed === StockLineTarget::ZERO);
check('K4 a line target needs a reference and a variant id ≥ 1', throws(fn() => new StockLineTarget(' ', 5), \InvalidArgumentException::class) && throws(fn() => new StockLineTarget('1', 0), \InvalidArgumentException::class));
$request = new StockRequest('order', '42', 'status:scheduled>delivered', 'harness', [$line, new StockLineTarget('18', 6, '0', '-2')]);
check('K5 a request carries origin, trigger, actor and the COMPLETE state', $request->sourceType === 'order' && $request->sourceRef === '42' && count($request->lines) === 2 && $request->confirmation === null);
check('K6 an empty state is valid — «this document holds nothing» (every line deleted)', count((new StockRequest('order', '42', 'lines', 'harness', []))->lines) === 0);
check('K7 a line listed twice is refused — a request carries each line\'s ONE target', throws(fn() => new StockRequest('order', '42', 'lines', 'harness', [$line, new StockLineTarget('17', 9, '1')]), \InvalidArgumentException::class));
check('K8 origin, trigger and actor are required; only targets in the list',
    throws(fn() => new StockRequest('', '42', 'lines', 'harness', []), \InvalidArgumentException::class)
    && throws(fn() => new StockRequest('order', '42', ' ', 'harness', []), \InvalidArgumentException::class)
    && throws(fn() => new StockRequest('order', '42', 'lines', '', []), \InvalidArgumentException::class)
    && throws(fn() => new StockRequest('order', '42', 'lines', 'harness', ['17']), \InvalidArgumentException::class));
check('K9 a reversal confirmation needs a reason and a yes', (new StockConfirmation(' Fehlklick «geliefert» '))->reason === 'Fehlklick «geliefert»'
    && throws(fn() => new StockConfirmation(''), \InvalidArgumentException::class) && throws(fn() => new StockConfirmation('Grund', false), \InvalidArgumentException::class));
$pending = new PendingStockLedger();
$result  = $pending->bringTo($request);
$again   = $pending->bringTo(new StockRequest('order', '42', 'status:delivered>done-no-stock', 'harness', [new StockLineTarget('17', 5)]));
check('K10 the pending ledger (a harness double since P7b) books nothing and never refuses', $pending instanceof StockLedger && $result instanceof StockResult && !$result->hasMovements() && $result->movements === 0 && !$again->hasMovements());
check('K11 StockLedgers::default() is the JOURNAL ledger since P7b stage 1 (always on, owner Q5)', StockLedgers::default(new UnifiedEntityManager(new DataSourceResolver(['file' => 'File'])), 'harness') instanceof JournalStockLedger);
check('K12 a movement count is never negative', throws(fn() => StockResult::booked(-1), \InvalidArgumentException::class) && StockResult::booked(2)->hasMovements());

/** The code of every PHP file under $dir without its comments — what a grep for a NAME must look at. */
$codeOf = static function (string $dir): array {
    $out = [];
    $it  = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (!str_ends_with($file->getFilename(), '.php')) {
            continue;
        }
        $code = '';
        foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= is_array($token) ? $token[1] : $token;
        }
        $out[str_replace('\\', '/', $file->getPathname())] = $code;
    }

    return $out;
};
$articleCode = $codeOf($root . '/packages/module-article');
$named       = static fn(array $code, string $needle): array => array_keys(array_filter($code, static fn(string $c) => str_contains($c, $needle)));
check('K13 article never names module-order or OrderStatus in code (one way only, plan §3)', $named($articleCode, 'Module\\Order') === [] && $named($articleCode, 'OrderStatus') === [] && count($articleCode) > 20);
check('K14 the stock seam names no financial class — stock never posts (ADR-043 decision 18)', $named($codeOf($root . '/packages/module-article/src/Stock'), 'Financial') === []);
check('K15 no superglobal in module-article (HTTP input only through Request, Rule 4)', array_filter($articleCode, static fn(string $c) => preg_match('/\$_(GET|POST|SERVER|REQUEST|COOKIE)\b/', $c) === 1) === []);
check('K16 the entities follow ADR-039 addendum (b): Product and Variant are EMPTY subclasses of their mapped superclass',
    (new \ReflectionClass(\Z77\Module\Article\Entities\Product::class))->getParentClass()->getName() === \Z77\Module\Article\Entities\AbstractProduct::class
    && (new \ReflectionClass(\Z77\Module\Article\Entities\Variant::class))->getParentClass()->getName() === \Z77\Module\Article\Entities\AbstractVariant::class
    && array_filter((new \ReflectionClass(\Z77\Module\Article\Entities\Product::class))->getMethods(), static fn($m) => $m->getDeclaringClass()->getName() === \Z77\Module\Article\Entities\Product::class) === []
    && array_filter((new \ReflectionClass(\Z77\Module\Article\Entities\Variant::class))->getProperties(), static fn($p) => $p->getDeclaringClass()->getName() === \Z77\Module\Article\Entities\Variant::class) === []);

// ── K (continued). the difference booking, P7b stage 1 (offline) ─────────
// `StockDifference` against an in-memory journal: every row of p7b-stock-plan.md §5.2, the reversal
// rule (§2 P5, read at build: a reason only where CONSUMED stock comes back), Q3 (no flag), Q4 (a
// negative reservation counts as zero), the thousandths at the DECIMAL(12,3) limits.

echo "K. … the difference booking of the journal ledger (offline, P7b stage 1)\n";
/** An in-memory journal of ONE source: key → [line, variant, place, reserved, consumed] (thousandths). */
$kJournal = new class {
    public array $keys = [];
    public function held(): array
    {
        return array_values(array_map(static fn(array $k): array => ['line_ref' => $k[0], 'variant_id' => $k[1], 'place_code' => $k[2], 'reserved' => $k[3], 'consumed' => $k[4]], $this->keys));
    }
    /** @param list<StockDelta> $deltas */
    public function apply(array $deltas): void
    {
        foreach ($deltas as $d) {
            $key = $d->lineRef . '|' . $d->variantId . '|' . $d->place;
            $this->keys[$key] ??= [$d->lineRef, $d->variantId, $d->place, 0, 0];
            $this->keys[$key][3] += $d->reservedDelta;
            $this->keys[$key][4] -= $d->quantityDelta;
        }
    }
    /** Σ quantity_delta of a variant (the stock on hand) and Σ reserved_delta, in thousandths. */
    public function figures(int $variant): array
    {
        $onHand = 0;
        $reserved = 0;
        foreach ($this->keys as $k) {
            if ($k[1] === $variant) {
                $onHand -= $k[4];
                $reserved += $k[3];
            }
        }
        return [$onHand, $reserved];
    }
};
/** The targets of the PHASE (owner S1 — the harness's own copy of module-order's rule; article knows no order). */
$kTarget = static fn(string $ref, int $variant, string $qty, string $phase): StockLineTarget => new StockLineTarget($ref, $variant,
    $phase === 'confirmed' ? $qty : '0', in_array($phase, ['delivered', 'closed'], true) ? $qty : '0');
$kBook = static function (array $lines, ?StockConfirmation $confirmation = null, string $ref = '7') use ($kJournal): array {
    $deltas = StockDifference::of(new StockRequest('order', $ref, 'harness', 'harness', $lines, $confirmation), $kJournal->held());
    $kJournal->apply($deltas);
    return $deltas;
};
$kShape = static fn(array $deltas): array => array_map(static fn(StockDelta $d): array => [$d->lineRef, $d->variantId, $d->place, $d->quantityDelta, $d->reservedDelta, $d->bringsBack], $deltas);
$kLines = static fn(string $phase, string $q1 = '2', string $q2 = '1') => [$kTarget('11', 5, $q1, $phase), $kTarget('12', 6, $q2, $phase)];

check('K17 Eröffnet: a new order books NOTHING (no row)', $kBook($kLines('new')) === [] && $kJournal->keys === []);
check('K18 Eröffnet → Termin: per article line ONE row, reserved + quantity, stock untouched, the place `main`',
    $kShape($kBook($kLines('confirmed'))) === [['11', 5, StockPlace::MAIN, 0, 2000, false], ['12', 6, StockPlace::MAIN, 0, 1000, false]]);
check('K19 the same request again books nothing — idempotent by construction (decision 12)', $kBook($kLines('confirmed')) === []);
check('K20 quantity changed in Termin: the reservation ± the difference', $kShape($kBook($kLines('confirmed', '3.5'))) === [['11', 5, 'main', 0, 1500, false]]
    && $kShape($kBook($kLines('confirmed', '2'))) === [['11', 5, 'main', 0, -1500, false]]);
check('K21 Termin → Geliefert: ONE row per line — the reservation released, the stock − quantity',
    $kShape($kBook($kLines('delivered'))) === [['11', 5, 'main', -2000, -2000, false], ['12', 6, 'main', -1000, -1000, false]] && $kJournal->figures(5) === [-2000, 0]);
check('K22 Geliefert → Abgeschlossen: nothing (the same target); the posting of the invoice sends no call at all', $kBook($kLines('closed')) === []);
check('K23 quantity RAISED in Geliefert: stock − the difference, no reason', $kShape($kBook($kLines('delivered', '3'))) === [['11', 5, 'main', -1000, 0, false]]);
$kBack = caught(fn() => $kBook($kLines('delivered', '1')), StockReasonRequiredException::class);
check('K24 quantity LOWERED in Geliefert: refused without a confirmation, naming the line; nothing applied', $kBack?->lineRefs === ['11'] && $kJournal->figures(5) === [-3000, 0]);
check('K25 … with a confirmation: stock + the difference, the row marked as bringing stock back (it carries the reason)',
    $kShape($kBook($kLines('delivered', '1'), new StockConfirmation('Zu viel geliefert'))) === [['11', 5, 'main', 2000, 0, true]]);
$kBack = caught(fn() => $kBook($kLines('confirmed', '1')), StockReasonRequiredException::class);
check('K26 BACK Geliefert → Termin: a reason for every line that held consumed stock', $kBack?->lineRefs === ['11', '12']);
check('K27 … with the confirmation: stock + quantity AND the reservation set again — one row per line',
    $kShape($kBook($kLines('confirmed', '1'), new StockConfirmation('Fehlklick'))) === [['11', 5, 'main', 1000, 1000, true], ['12', 6, 'main', 1000, 1000, true]]
    && $kJournal->figures(5) === [0, 1000] && $kJournal->figures(6) === [0, 1000]);
check('K28 back Termin → Eröffnet: the reservation released, no reason', $kShape($kBook($kLines('new', '1'))) === [['11', 5, 'main', 0, -1000, false], ['12', 6, 'main', 0, -1000, false]]);
$kJournal->keys = [];
$kBook($kLines('new'));
check('K29 Eröffnet → Geliefert directly: stock − quantity, no reservation in between', $kShape($kBook($kLines('delivered'))) === [['11', 5, 'main', -2000, 0, false], ['12', 6, 'main', -1000, 0, false]]);
check('K30 any phase → Abgelegt (or «Löschen …»: an EMPTY state, every key the journal holds to zero): from Geliefert a reason is required',
    caught(fn() => $kBook([]), StockReasonRequiredException::class)?->lineRefs === ['11', '12']
    && $kShape($kBook($kLines('cancelled'), new StockConfirmation('Storno'))) === [['11', 5, 'main', 2000, 0, true], ['12', 6, 'main', 1000, 0, true]]
    && $kJournal->figures(5) === [0, 0]);
$kJournal->keys = [];
$kBook($kLines('confirmed'));
check('K31 Termin → Abgeschlossen directly («Fakturieren» of a service order, «Erledigt»): the reservation released, stock − quantity',
    $kShape($kBook($kLines('closed'))) === [['11', 5, 'main', -2000, -2000, false], ['12', 6, 'main', -1000, -1000, false]]);
$kBack = caught(fn() => $kBook([$kTarget('11', 9, '2', 'closed'), $kTarget('12', 6, '1', 'closed')]), StockReasonRequiredException::class);
check('K32 the ARTICLE of a consuming line changed: keyed by line AND variant — the old (line, variant) back to zero needs a reason …', $kBack?->lineRefs === ['11']);
check('K33 … with it: the new variant consumed, the old one brought back; Termin: the same without a reason',
    $kShape($kBook([$kTarget('11', 9, '2', 'closed'), $kTarget('12', 6, '1', 'closed')], new StockConfirmation('Falscher Artikel'))) === [['11', 9, 'main', -2000, 0, false], ['11', 5, 'main', 2000, 0, true]]
    && (function () use ($kJournal, $kBook, $kTarget, $kShape): bool {
        $kJournal->keys = [];
        $kBook([$kTarget('11', 5, '2', 'confirmed')]);
        return $kShape($kBook([$kTarget('11', 9, '2', 'confirmed')])) === [['11', 9, 'main', 0, 2000, false], ['11', 5, 'main', 0, -2000, false]];
    })());
$kJournal->keys = [];
check('K34 Q4: a RETURN (negative quantity) in Termin reserves NOTHING — a negative reservation counts as zero', $kBook([$kTarget('21', 5, '-2', 'confirmed')]) === []);
check('K35 the return reaches Geliefert: an INFLOW, stock + quantity — no «Grund der Rückbuchung» (nothing consumed comes back; reading of P5 at build)',
    $kShape($kBook([$kTarget('21', 5, '-2', 'delivered')])) === [['21', 5, 'main', 2000, 0, false]] && $kJournal->figures(5) === [2000, 0]);
check('K36 P5: a return made bigger (−2 → −3) and a return edited down (−3 → −1) need no reason; the stock follows',
    $kShape($kBook([$kTarget('21', 5, '-3', 'delivered')])) === [['21', 5, 'main', 1000, 0, false]]
    && $kShape($kBook([$kTarget('21', 5, '-1', 'delivered')])) === [['21', 5, 'main', -2000, 0, false]] && $kJournal->figures(5) === [1000, 0]);
check('K37 a line edited from a delivery (2) to a return (−1) brings consumed stock back — a reason', (function () use ($kJournal, $kBook, $kTarget): bool {
    $kJournal->keys = [];
    $kBook([$kTarget('31', 5, '2', 'delivered')]);
    return caught(fn() => $kBook([$kTarget('31', 5, '-1', 'delivered')]), StockReasonRequiredException::class)?->lineRefs === ['31'];
})());
check('K38 thousandths: «999999999.999» / «-999999999.999» / «0.001» / a SQL sum «-12.000» ↔ int, round trip; junk refused',
    Thousandths::of('999999999.999') === Thousandths::MAX && Thousandths::of('-999999999.999') === -Thousandths::MAX && Thousandths::of('0.001') === 1
    && Thousandths::of('-12.000') === -12000 && Thousandths::of('2') === 2000 && Thousandths::format(-1) === '-0.001' && Thousandths::format(0) === '0.000'
    && Thousandths::format(Thousandths::MAX) === '999999999.999' && Thousandths::format(-1500) === '-1.500'
    && throws(fn() => Thousandths::of('1.0001'), \InvalidArgumentException::class) && throws(fn() => Thousandths::of('1e3'), \InvalidArgumentException::class)
    && Thousandths::fits(Thousandths::MAX) && !Thousandths::fits(Thousandths::MAX + 1) && !Thousandths::fits(-Thousandths::MAX - 1));
$kJournal->keys = [];
check('K39 at the limit: a target of ±999999999.999 books exactly; a movement BEYOND DECIMAL(12,3) (−max → +max) is refused before anything is written',
    $kShape($kBook([new StockLineTarget('41', 5, '0', '-999999999.999')])) === [['41', 5, 'main', Thousandths::MAX, 0, false]]
    && throws(fn() => $kBook([new StockLineTarget('41', 5, '0', '999999999.999')], new StockConfirmation('x')), \RangeException::class)
    && $kJournal->figures(5) === [Thousandths::MAX, 0]);
// Since stage 2 the journal's repository also carries the SCREEN queries (Lager › Bestand / Bewegungen),
// which show only the articles that «führen Bestand» — the flag decides what is shown (Q3). The write
// path (the difference, the writer, the ledger and the repository's `heldBy()`) and the figures never read it.
$k40Code  = $codeOf($root . '/packages/module-article/src/Stock');
$k40Repo  = $root . '/packages/module-article/src/Stock/Repositories/StockMovementRepository.php';
$k40Parts = [];
foreach (preg_split('/\bfunction\s+/', $k40Code[$k40Repo] ?? '') as $k40Part) {
    $k40Parts[(string) strtok($k40Part, '(')] = $k40Part;
}
$k40Flag  = static fn(string $c): bool => str_contains($c, 'tockRelevant') || str_contains($c, 'stock_relevant');
check('K40 Q3: the difference never reads «führt Bestand» — no stock-relevance name in the stock code (every article line is journalled); only the repository\'s screen queries (stage 2) filter by it',
    array_keys(array_filter(array_diff_key($k40Code, [$k40Repo => true, $root . '/packages/module-article/src/Stock/Repositories/StocktakeRepository.php' => true]), $k40Flag)) === []   // stage 5: WHICH articles a stocktake lists
    && isset($k40Parts['heldBy'], $k40Parts['sumsOf'], $k40Parts['onHandAt'], $k40Parts['stockListQuery'], $k40Parts['movementWhere'])
    && !$k40Flag($k40Parts['heldBy']) && !$k40Flag($k40Parts['sumsOf']) && !$k40Flag($k40Parts['onHandAt'])
    && $k40Flag($k40Parts['stockListQuery']) && $k40Flag($k40Parts['movementWhere']));

// ── N. the one write path and the selection (offline, P7b stage 1) ───────

echo "N. Stock journal — one write path, no lock, the journal ledger selected (offline, P7b stage 1)\n";
$nAll = $codeOf($root . '/packages');
$nNew = array_keys(array_filter($nAll, static fn(string $c) => preg_match('/new\s+(?:\\\\?Z77\\\\Module\\\\Article\\\\Stock\\\\Entities\\\\)?StockMovement\s*\(/', $c) === 1));
check('N1 a StockMovement is created ONLY in MovementWriter (§2 P4 — one write path, ADR-040)',
    $nNew === [$root . '/packages/module-article/src/Stock/MovementWriter.php']);
$nStock = $codeOf($root . '/packages/module-article/src/Stock');
check('N2 the stock code names no order (`Module\\Order`, `OrderStatus`, `OrderPhase`) and no financial class',
    $named($nStock, 'Module\\Order') === [] && $named($nStock, 'OrderStatus') === [] && $named($nStock, 'OrderPhase') === [] && $named($nStock, 'Financial') === []);
$nLocks = array_keys(array_filter($nStock, static fn(string $c) => preg_match('/FOR\s+UPDATE|LOCK\s+IN\s+SHARE|PESSIMISTIC|lockIds/i', $c) === 1));
check('N3 no stock lock: the only locking read in the stock code is the stocktake\'s own ROW (stage 5, §6.3) — none on the journal, none on an article (journal only, negative stock allowed — addendum 2026-12-18 points 1, 2)',
    $nLocks === [$root . '/packages/module-article/src/Stock/Repositories/StocktakeRepository.php']
    && preg_match_all('/FOR\s+UPDATE/i', $nStock[$nLocks[0]]) === 1 && str_contains($nStock[$nLocks[0]], "FROM stocktake WHERE id = ? FOR UPDATE"));
check('N4 StockLedgers::default() returns the JournalStockLedger; it implements the seam', StockLedgers::default(new UnifiedEntityManager(new DataSourceResolver(['file' => 'File'])), 'harness') instanceof JournalStockLedger
    && (new \ReflectionClass(JournalStockLedger::class))->implementsInterface(StockLedger::class));
$nMovement = new \ReflectionClass(\Z77\Module\Article\Stock\Entities\StockMovement::class);
check('N5 the movement is INSERT ONLY: no setter, no version column; announced in the module config (ADR-039 decision 5)',
    array_filter($nMovement->getMethods(\ReflectionMethod::IS_PUBLIC), static fn($m) => str_starts_with($m->getName(), 'set')) === []
    && !str_contains((string) file_get_contents($nMovement->getFileName()), 'ORM\\Version')
    && in_array(\Z77\Module\Article\Stock\Entities\StockMovement::class, (require $root . '/packages/module-article/src/App/Config/articleConfig.inc.php')['doctrineEntities'], true));

// ── W. the column chooser «Spalten» (offline, list-columns-bauplan C2) ───

echo "W. The column chooser «Spalten» on the article list (offline, list-columns C2)\n";
// The signed-in user's stored choices: `$GLOBALS['z77WColumns']` (list id → hidden ids) — DI::set() never replaces, so the double reads it per call.
\Z77\Core\DI::getInstance()->set('CurrentUserService', fn() => new class {
    public function getPreferences(): \Z77\Shared\ValueObjects\UserPreferences { return new \Z77\Shared\ValueObjects\UserPreferences(['list_columns' => $GLOBALS['z77WColumns'] ?? []]); }
}, true);
$wApply = static function (\Z77\Shared\Listing\ListDefinition $d, ?array $hidden): \Z77\Shared\Listing\ListDefinition {
    $GLOBALS['z77WColumns'] = $hidden === null ? [] : [$d->id => $hidden];
    return \Z77\Shared\Listing\ColumnChoice::apply($d);
};
$wDeclared = \Z77\Module\Article\Ui\ArticleListing::definition($tree->ids())->declared();
check('W1 the ids: «Nr.» and «Bezeichnung» fixed; the switch «Aktiv» the FIRST cell (table rule 5b, owner 2026-12-08) and no column of the chooser (no id, not fixed); Warengruppe (`group_path` — never `group`, the filter\'s key), Einheit, Preis, MWST, Konto, Bestand choosable — and Reserviert, Verfügbar, Einstandswert (P7b stage 2), off by default; hiding «Warengruppe» keeps the group filter in the address',
    array_values(array_map(static fn($c) => $c->id, array_filter($wDeclared, static fn($c) => $c->isChoosable()))) === ['group_path', 'unit', 'price', 'f_tax', 'f_account', 'stock', 'reserved', 'available', 'cost_price']
    && array_values(array_map(static fn($c) => $c->id, array_filter($wDeclared, static fn($c) => $c->offByDefault))) === ['reserved', 'available', 'cost_price']
    && array_values(array_map(static fn($c) => $c->label, array_filter($wDeclared, static fn($c) => $c->fixed))) === ['Nr.', 'Bezeichnung']
    && $wDeclared[0]->label === 'Aktiv' && $wDeclared[0]->id === null && !$wDeclared[0]->fixed && $wDeclared[1]->isSlot()
    && \Z77\Shared\Listing\ColumnChoice::returnPath('/backend/order/article/list?group=3&f_account=3200', ['group_path', 'f_account']) === '/backend/order/article/list?group=3');
$wProduct = new \Z77\Module\Article\Entities\Product('test', new \DateTimeImmutable());
$wProduct->describe('Weinglas', 'UN', '3200', true, '');
(new \ReflectionProperty(AbstractProduct::class, 'id'))->setValue($wProduct, 31);
$wVariant = new \Z77\Module\Article\Entities\Variant($wProduct);
(new \ReflectionProperty(\Z77\Module\Article\Entities\AbstractVariant::class, 'id'))->setValue($wVariant, 41);
$wVariant->identify('WG-1', 'Stk');
$wDef   = $wApply(\Z77\Module\Article\Ui\ArticleListing::definition($tree->ids()), ['group_path', 'price', 'f_account', 'f_number']);
$wState = $wDef->read(['group' => '3', 'f_account' => '3200', 'f_name' => 'Wein']);
$wRow   = ['variant' => $wVariant, 'price' => null, 'path' => 'Pfad-W2'];
$wHtml  = $tplRenderer->partial('Backend/ArticleController/listAction', [
    'products' => [$wProduct], 'rows' => [31 => $wRow], 'definition' => $wDef, 'state' => $wState, 'paging' => $wState->paging(1),
    'tree' => $tree, 'group' => 3, 'actionBase' => '/backend/order/article',
]);
$wAlone = $tplRenderer->partial('Backend/ArticleController/_row', ['product' => $wProduct] + $wRow + ['definition' => $wDef, 'actionBase' => '/backend/order/article']);
check('W2 a hidden set (Warengruppe, Preis, Konto; a fixed «Nr.» ignored): head and row carry the same seven cells (Aktiv · state icon · Nr. · Bezeichnung · Einheit · MWST · Bestand — the switch LEFT of the state icon, table rule 5b) — the row a save or the switch answers with alone (`_row`, FETCH-ROW-001) too; the search of the hidden «Konto» ends, the group filter and the name search stay; «Spalten (5 von 11)» before «Zurücksetzen» (the switch is not counted), two ticked and disabled; the chooser returns to the list with its group',
    $wDef->isChosen() && $wDef->shows('f_number') && !$wDef->shows('group_path') && count($wDef->columns()) === 7
    && preg_match_all('/class="be-list__col[ "]/', $wHtml) === 7 && preg_match_all('/class="be-list__cell[ "]/', $wHtml) === 7 && preg_match_all('/class="be-list__cell[ "]/', $wAlone) === 7
    && !str_contains($wHtml, 'Pfad-W2') && !str_contains($wHtml, 'id="article-find-f_account"') && $wState->value('f_account') === '' && $wState->parsed('f_name') === 'Wein' && $wState->extra('group') === '3'
    && preg_match('/<div class="be-list__row[^"]*">\s*<span class="be-list__cell be-list__cell--switch">/', $wAlone) === 1 && strpos($wAlone, 'data-fetch-toggle=') < strpos($wAlone, 'be-list__state') && !str_contains($wAlone, 'be-list__cell--actions')
    && str_contains($wHtml, '>Spalten (5 von 11) <span') && substr_count($wHtml, ' checked disabled>') === 2 && !str_contains($wHtml, '>Aktiv</span></label>') && str_contains($wHtml, 'name="list" value="article-find"')
    && str_contains($wHtml, 'name="return" value="/backend/order/article/list?f_name=Wein&amp;group=3"')
    && strpos($wHtml, 'popovertarget="article-find-columns"') < strpos($wHtml, 'be-list__section-title'));
$wNone = $tplRenderer->partial('Backend/ArticleController/listAction', [
    'products' => [$wProduct], 'rows' => [31 => $wRow], 'definition' => $wApply(\Z77\Module\Article\Ui\ArticleListing::definition($tree->ids()), null), 'state' => $wState, 'paging' => $wState->paging(1),
    'tree' => $tree, 'group' => 3, 'actionBase' => '/backend/order/article',
]);
$wEmpty = static function (array $query, ?int $group) use ($tplRenderer, $tree): string {
    $definition = \Z77\Module\Article\Ui\ArticleListing::definition($tree->ids());
    $state      = $definition->read($query);

    return $tplRenderer->partial('Backend/ArticleController/listAction', ['products' => [], 'rows' => [], 'definition' => $definition, 'state' => $state, 'paging' => $state->paging(0), 'tree' => $tree, 'group' => $group, 'actionBase' => '/backend/order/article']);
};
check('W2a the table states its filter (LIST-INACTIVE-STRIKE-001) and the empty line says what was asked: nothing found · nothing in this selection · an empty group only under «Alle» · no article yet',
    str_contains($wNone, 'data-active-filter="active"') && str_contains($wEmpty(['active' => 'all'], null), 'data-active-filter="all"')
    && str_contains($wEmpty(['f_name' => 'x'], null), '>Kein Artikel gefunden.<') && str_contains($wEmpty(['active' => 'inactive'], null), '>Kein Artikel in dieser Auswahl.<') && str_contains($wEmpty(['group' => '3'], 3), '>Kein Artikel in dieser Auswahl.<')
    && str_contains($wEmpty(['group' => '3', 'active' => 'all'], 3), '>In dieser Warengruppe hängt noch kein Artikel.<') && str_contains($wEmpty([], null), '>Noch kein Artikel erfasst.<'));
$wTrait = (string) file_get_contents($root . '/packages/module-article/src/Ui/ArticleControllerTrait.php');
$wHelp  = (string) file_get_contents($root . '/packages/module-article/res/view/templates/Backend/ArticleController/list.help.tpl.php');
check('W3 without a choice the ten default columns and «Spalten (8 von 11)» — the three stock columns off by default (P7b stage 2) tell that there is more; the trait builds the list AND the row answer through `ColumnChoice::apply()`; the help names «Spalten» and what stays fixed',
    preg_match_all('/class="be-list__col[ "]/', $wNone) === 10 && preg_match_all('/class="be-list__cell[ "]/', $wNone) === 10 && str_contains($wNone, '>Spalten (8 von 11) <span class="be-caret" aria-hidden="true">') && str_contains($wNone, 'Pfad-W2')
    && str_contains($wTrait, '$definition = ColumnChoice::apply(ArticleListing::definition($tree->ids()));') && str_contains($wTrait, "'definition' => ColumnChoice::apply(ArticleListing::definition()),")
    && str_contains($wHelp, '<strong>Spalten</strong>') && str_contains($wHelp, '<strong>Nr.</strong> und <strong>Bezeichnung</strong> bleiben immer, ebenso Schalter und Stift am Zeilenanfang'));

// The stock figures in the article list (P7b stage 2, board «Lager · 4» B5).
$wFigure  = new \Z77\Module\Article\Stock\StockFigure(41, -3000, 6000);
$wVariant->setCostPrice(\Z77\Shared\Money\Money::fromDecimal('30.00', 'CHF'));
$wStock   = \Z77\Module\Article\Ui\ArticleListing::definition($tree->ids())->withHidden(['group_path', 'unit', 'price', 'f_tax', 'f_account'], ['reserved', 'available', 'cost_price']);
$wFigRow  = $tplRenderer->partial('Backend/ArticleController/_row', ['product' => $wProduct, 'figure' => $wFigure] + $wRow + ['definition' => $wStock, 'actionBase' => '/backend/order/article']);
$wService = new \Z77\Module\Article\Entities\Product('test', new \DateTimeImmutable());
$wService->describe('Beratung', 'UN', '3400', false, '');
(new \ReflectionProperty(AbstractProduct::class, 'id'))->setValue($wService, 32);
$wSvcVar  = new \Z77\Module\Article\Entities\Variant($wService);
$wSvcRow  = $tplRenderer->partial('Backend/ArticleController/_row', ['product' => $wService, 'variant' => $wSvcVar, 'price' => null, 'path' => '', 'figure' => new \Z77\Module\Article\Stock\StockFigure(0, 5000, 0), 'definition' => $wStock, 'actionBase' => '/backend/order/article']);
check('W4 «Bestand» is the stock on hand, right-aligned — negative red with the minus sign («−3»); the chosen «Reserviert» / «Verfügbar» (−9, red) / «Einstandswert» (30.00); an article WITHOUT «führt Bestand» shows a muted «–» in every figure (never a number, even if the journal holds one — Q3)',
    preg_match_all('/class="be-list__cell[ "]/', $wFigRow) === 8
    && str_contains($wFigRow, '<span class="be-list__cell be-list__cell--num be-list__cell--negative" data-priority="2">−3</span>')
    && str_contains($wFigRow, '<span class="be-list__cell be-list__cell--num" data-priority="2">6</span>')
    && str_contains($wFigRow, '<span class="be-list__cell be-list__cell--num be-list__cell--negative" data-priority="2">−9</span>')
    && str_contains($wFigRow, '>30.00</span>') && !str_contains($wFigRow, '>ja<')
    && substr_count($wSvcRow, 'title="Führt keinen Bestand">–</span>') === 3 && !str_contains($wSvcRow, '>5</span>') && !str_contains($wSvcRow, '>nein<'));
check('W5 the trait reads the figures of a page in ONE call for the stock-keeping articles (StockFigures::of), hands them to the list and to the row answer',
    str_contains($wTrait, '$figures  = (new StockFigures($this->em()))->of($stocked);') && str_contains($wTrait, "'figure'     => \$row['figure'],")
    && str_contains((string) file_get_contents($root . '/packages/module-article/res/view/templates/Backend/ArticleController/listAction.tpl.php'), "'figure'     => \$rows[\$product->getId()]['figure'] ?? null,")
    && str_contains($wHelp, 'negativ in Rot') && !str_contains($wHelp, 'noch nicht verfügbar'));
unset($GLOBALS['z77WColumns']);

// ── S. the stock screens (offline, P7b stage 2) ──────────────────────────

echo "S. Stock screens — Lager › Bestand and Bewegungen, the figures, the article window's section «Lager» (offline, P7b stage 2)\n";
$qf = \Z77\Module\Article\Stock\QuantityFormat::class;
check('S1 a quantity: whole without decimals, else without trailing zeros (owner 2026-12-19); «\'» groups thousands; the minus sign «−»; a change carries «+»',
    $qf::of(24000) === '24' && $qf::of(14250) === '14.25' && $qf::of(750) === '0.75' && $qf::of(125) === '0.125' && $qf::of(1005) === '1.005' && $qf::of(1200000) === "1'200" && $qf::of(-3000) === '−3'
    && $qf::of(-1234567) === "−1'234.567" && $qf::of(0) === '0' && $qf::signed(24000) === '+24' && $qf::signed(-6000) === '−6' && $qf::signed(0) === '0');
$sFig = new \Z77\Module\Article\Stock\StockFigure(7, 24000, 6000);
check('S2 the figures: available = on hand − reserved; none() is zero',
    $sFig->available() === 18000 && \Z77\Module\Article\Stock\StockFigure::none(7)->available() === 0 && (new \Z77\Module\Article\Stock\StockFigure(7, -3000, 2000))->available() === -5000);
$sKind = \Z77\Module\Article\Stock\StockKind::class;
check('S3 the kinds in words (plan §4.1, owner Q6 — goods receipt is a kind); an unknown kind shows as stored; a source movement is «Beleg» until its source answers',
    $sKind::label('receipt') === 'Wareneingang' && $sKind::label('stocktake') === 'Inventur' && $sKind::label('opening') === 'Anfangsbestand' && $sKind::label('xyz') === 'xyz'
    && array_keys($sKind::LABELS) === ['receipt', 'correction', 'shrinkage', 'breakage', 'opening', 'stocktake'] && $sKind::SOURCE_FALLBACK === 'Beleg');
$sDef  = \Z77\Module\Article\Ui\StockListing::definition($tree->ids());
$sCols = array_map(static fn(\Z77\Shared\Listing\Column $c): string => $c->id ?? ($c->ariaLabel ?? $c->label), $sDef->declared());
check('S4 Lager › Bestand: id «stock»; ⋮ · Nr. · Bezeichnung (fixed) · Warengruppe · Einheit · Bestand · Reserviert · Verfügbar (numbers, sortable, the larger first) · Einstandswert · Wert (off by default); filters group, «Bestand» (Alle / negativ), «Status» (Aktive first); sorted by number',
    $sDef->id === 'stock' && $sCols === ['Aktionen', 'f_number', 'f_name', 'group_path', 'unit', 'on_hand', 'reserved', 'available', 'cost_price', 'value']
    && array_values(array_map(static fn($c) => $c->id, array_filter($sDef->declared(), static fn($c) => $c->offByDefault))) === ['cost_price', 'value']
    && $sDef->read([])->extra('stock') === 'all' && $sDef->read([])->extra('active') === 'active' && $sDef->read(['stock' => 'x'])->extra('stock') === 'all'
    && $sDef->read([])->sort === 'number');
$sSearch = \Z77\Module\Article\Ui\StockListing::search($sDef->read(['group' => '2', 'stock' => 'negative', 'active' => 'all', 'f_number' => ' W-1 ', 'sort' => 'available', 'dir' => 'desc']), $tree);
$sPlain  = \Z77\Module\Article\Ui\StockListing::search($sDef->read([]), $tree);
check('S5 what Bestand asks: the group WITH its sub-groups, «negativ», the status, the text trimmed, the sort by a figure; only a sort or filter by a figure needs the figures of every article',
    $sSearch->groupIds === $tree->subtreeIds(2) && $sSearch->negativeOnly && $sSearch->active === 'all' && $sSearch->number === 'W-1' && $sSearch->sort === 'available'
    && $sSearch->needsAllFigures() && !$sPlain->needsAllFigures() && $sPlain->groupIds === null
    && throws(fn() => new \Z77\Module\Article\Stock\Repositories\StockListSearch(sort: 'price'), \InvalidArgumentException::class));
$sLinks = ['order' => new class implements \Z77\Module\Article\Stock\StockSourceLink {
    public function sourceType(): string { return 'order'; }
    public function kindLabel(): string { return 'Auftrag'; }
    public function documents(UnifiedEntityManager $em, array $refs): array { return []; }
    public function steps(UnifiedEntityManager $em, array $triggers): array { return []; }
}];
$sKinds = \Z77\Module\Article\Ui\StockMovementListing::kindOptions($sLinks);
$sMDef  = \Z77\Module\Article\Ui\StockMovementListing::definition($tree->ids(), $sKinds);
$sMCols = array_map(static fn(\Z77\Shared\Listing\Column $c): string => $c->id ?? ($c->ariaLabel ?? $c->label), $sMDef->declared());
$sMS    = \Z77\Module\Article\Ui\StockMovementListing::search($sMDef->read(['kind' => 'source:order', 'f_time' => '12.2026', 'f_name' => 'Barolo']), $tree);
$sMR    = \Z77\Module\Article\Ui\StockMovementListing::search($sMDef->read(['kind' => 'receipt']), $tree);
check('S6 Lager › Bewegungen: id «stock-movement»; lock · Zeitpunkt · Art.-Nr. · Bezeichnung (fixed) · Art · Menge · Reserviert · Beleg · Grund · Von; «Art» = Alle, each source by its word («Auftrag»), then the kinds; a source choice asks by source type, a kind by kind; «Zeitpunkt» takes a period (a month); newest first',
    $sMDef->id === 'stock-movement' && $sMCols === ['Beleg öffnen', 'f_time', 'f_number', 'f_name', 'kind_label', 'quantity', 'reserved', 'document', 'reason', 'actor']
    && $sKinds === ['all' => 'Alle', 'source:order' => 'Auftrag'] + $sKind::LABELS
    && $sMS->sourceType === 'order' && $sMS->kind === null && $sMS->period === ['2026-12-01', '2026-12-31'] && $sMS->name === 'Barolo' && $sMS->descending
    && $sMR->kind === 'receipt' && $sMR->sourceType === null && $sMDef->read(['kind' => 'nope'])->extra('kind') === 'all');
$sRowN  = new \Z77\Module\Article\Stock\StockListRow(41, 31, 'W-1011', 'Petite Arvine 2023', 'Fl.', 3, true, new \Z77\Module\Article\Stock\StockFigure(41, -3000, 0), \Z77\Shared\Money\Money::fromDecimal('20.00', 'CHF'));
$sRowP  = new \Z77\Module\Article\Stock\StockListRow(42, 32, 'K-3001', 'Bergkäse', 'kg', 3, false, new \Z77\Module\Article\Stock\StockFigure(42, 14250, 2000), null);
$sAll   = $sDef->withHidden([], ['cost_price', 'value']);
$sHtmlN = $tplRenderer->partial('Backend/StockController/_row', ['row' => $sRowN, 'path' => 'Wein › Weisswein', 'definition' => $sAll, 'actionBase' => '/backend/order/stock']);
$sHtmlP = $tplRenderer->partial('Backend/StockController/_row', ['row' => $sRowP, 'path' => 'Käse', 'definition' => $sAll, 'actionBase' => '/backend/order/stock']);
check('S7 a Bestand row: ⋮ opens the row\'s menu; a NEGATIVE stock and available red with «−»; a reservation of zero an empty cell; Wert = Bestand × Einstandswert (red when negative); without a cost price «–»; an inactive article struck through',
    str_contains($sHtmlN, 'data-menu-open="/backend/order/stock/actions?id=41"') && preg_match_all('/class="be-list__cell[ "]/', $sHtmlN) === 10
    && substr_count($sHtmlN, 'be-list__cell--negative">−3</span>') === 2 && str_contains($sHtmlN, 'data-priority="2"></span>')
    && str_contains($sHtmlN, '>20.00</span>') && str_contains($sHtmlN, 'be-list__cell--negative">−60.00</span>')
    && str_contains($sHtmlP, '>14.25</span>') && str_contains($sHtmlP, '>2</span>') && str_contains($sHtmlP, '>12.25</span>') && substr_count($sHtmlP, 'title="Kein Einstandswert erfasst">–</span>') === 2
    && str_contains($sHtmlP, 'be-list__row--inactive') && !str_contains($sHtmlP, 'be-list__cell--negative'));
$sMenu = $tplRenderer->partial('Backend/StockController/actions', ['variant' => $wVariant, 'movementsHref' => '/backend/order/stock-movement/list?f_number=W-1011', 'articleHref' => '/backend/order/article/edit?id=31',
    'receiptHref' => '/backend/order/stock-document/add?kind=receipt&article=W-1011', 'correctionHref' => '/backend/order/stock-document/add?kind=correction&article=W-1011']);
check('S8 the ⋮ menu: «Bewegungen» (the movements searched by the number), «Artikel öffnen» (the article window), «Wareneingang …» and «Korrektur …» (stage 3: the window «Lagerbewegung» for this article) — every window back into the stock list region; nothing of a later stage',
    substr_count($sMenu, 'role="menuitem"') === 4 && substr_count($sMenu, 'data-origin="region:stock-list"') === 3
    && str_contains($sMenu, 'data-window-open="/backend/order/stock-document/add?kind=receipt&amp;article=W-1011"') && str_contains($sMenu, '</svg> Wareneingang …</a>')
    && str_contains($sMenu, 'data-window-open="/backend/order/stock-document/add?kind=correction&amp;article=W-1011"') && str_contains($sMenu, '</svg> Korrektur …</a>') && str_contains($sMenu, 'href="/backend/order/stock-movement/list?f_number=W-1011"')
    && str_contains($sMenu, 'data-window-open="/backend/order/article/edit?id=31" data-origin="region:stock-list"') && !str_contains($sMenu, 'Inventur') && !str_contains($sMenu, 'Stichtag'));
$sMove  = new \Z77\Module\Article\Stock\StockMovementRow(9, new \DateTimeImmutable('2026-12-18 14:05'), 41, 'W-1011', 'Petite Arvine 2023', 'Fl.', $sKind::SOURCE, 'order', '17', 'status:termin>geliefert', null, 'peter', -6000, -6000);
$sBack  = new \Z77\Module\Article\Stock\StockMovementRow(10, new \DateTimeImmutable('2026-12-18 15:00'), 41, 'W-1011', 'Petite Arvine 2023', 'Fl.', $sKind::SOURCE, 'order', '17', 'lines', 'Falsch geliefert', 'peter', 2000, 0);
$sWords = ['kind' => 'Auftrag', 'document' => 'Auftrag 1042', 'href' => '/backend/order/order/edit?id=17', 'step' => 'Termin → Geliefert'];
$sMAll  = $sMDef->withHidden([]);
$sMHtml = $tplRenderer->partial('Backend/StockMovementController/_row', ['row' => $sMove, 'words' => $sWords, 'definition' => $sMAll]);
$sMBack = $tplRenderer->partial('Backend/StockMovementController/_row', ['row' => $sBack, 'words' => ['href' => null, 'step' => 'Positionen geändert'] + $sWords, 'definition' => $sMAll]);
check('S9 a movement row: the lock opens the order window (back into the movement region); Zeitpunkt d.m.Y H:i; the changes signed and NOT red; Beleg «Auftrag 1042»; the step muted in «Grund»; a reversal shows «Rückbuchung: <reason>»; nothing to open = an empty cell; a zero change an empty cell',
    str_contains($sMHtml, 'href="/backend/order/order/edit?id=17" data-window-open="/backend/order/order/edit?id=17" data-origin="region:stock-movement-list"') && str_contains($sMHtml, '#icon-lock')
    && str_contains($sMHtml, '>18.12.2026 14:05</label>') && substr_count($sMHtml, '>−6</span>') === 2 && !str_contains($sMHtml, 'negative')
    && str_contains($sMHtml, '>Auftrag 1042</span>') && str_contains($sMHtml, 'be-list__cell--muted" data-priority="3" title="Termin → Geliefert">Termin → Geliefert</span>')
    && str_contains($sMBack, '>Rückbuchung: Falsch geliefert</span>') && str_contains($sMBack, '>+2</span>') && !str_contains($sMBack, 'be-list__state') && str_contains($sMBack, '<span class="be-list__cell be-list__cell--num" data-priority="2"></span>'));
$sOrderCfg = (string) file_get_contents($root . '/packages/module-order/src/App/Config/orderConfig.inc.php');
$sLinkSrc  = (string) file_get_contents($root . '/packages/module-order/src/Stock/OrderStockSourceLink.php');
$sNav      = json_decode((string) file_get_contents($root . '/packages/module-article/data/framework/routing/navigation.d/module-article.json'), true);
$sNavBy    = array_column($sNav, null, 'key');
check('S10 the source link: module-order declares `stockSourceLinks` (article names no order — K13); the menu group «Lager» under Auftragswesen with Bestand, Bewegungen (owner Q9) and Inventur (stage 5)',
    str_contains($sOrderCfg, "'stockSourceLinks' => [\\Z77\\Module\\Order\\Stock\\OrderStockSourceLink::class],") && str_contains($sLinkSrc, 'implements StockSourceLink')
    && \Z77\Module\Article\Stock\StockSourceLinks::CONFIG_KEY === 'stockSourceLinks'
    && ($sNavBy['lager']['parent_key'] ?? '') === 'auftraege' && ($sNavBy['lager']['name'] ?? '') === 'Lager'
    && ($sNavBy['lager-bestand']['controller'] ?? '') === 'stock' && ($sNavBy['lager-bestand']['parent_key'] ?? '') === 'lager'
    && ($sNavBy['lager-bewegungen']['controller'] ?? '') === 'stock-movement' && ($sNavBy['lager-bewegungen']['parent_key'] ?? '') === 'lager'
    && ($sNavBy['lager-inventur']['controller'] ?? '') === 'stocktake' && ($sNavBy['lager-inventur']['parent_key'] ?? '') === 'lager' && ($sNavBy['lager-inventur']['name'] ?? '') === 'Inventur');

$sGoTrait = (string) file_get_contents($root . '/packages/module-article/src/Ui/StockGoLiveTrait.php');
$sGoList  = (string) file_get_contents($root . '/packages/module-article/res/view/templates/Backend/StockController/listAction.tpl.php');
$sGoRes   = $tplRenderer->partial('Backend/StockController/goLiveResult', ['result' => ['taken' => 1200, 'left' => 800, 'noun' => 'Aufträge',
    'failures' => array_map(static fn(int $i): array => ['label' => 'Auftrag ' . $i, 'url' => '', 'reason' => 'gesperrt'], range(1, 23))], 'window' => true, 'origin' => 'region:stock-list', 'csrfToken' => 'tok', 'actionBase' => '/backend/order/stock']);
check('S10a «Lager in Betrieb nehmen» (stage 4): module-order declares `stockSources`; the step stands above the list\'s header; the POST carries #[Csrf]; a run that ran out of time shows «1\'200 Aufträge übernommen, 800 noch offen» and «Weiter», at most 20 failures by name',
    str_contains($sOrderCfg, "'stockSources' => [\\Z77\\Module\\Order\\Stock\\OrderStockSource::class],") && \Z77\Module\Article\Stock\StockSources::CONFIG_KEY === 'stockSources'
    && strpos($sGoList, 'Backend/StockController/_goLiveStep') < strpos($sGoList, 'be-list__section-header') && preg_match('/#\[Csrf\]\s+protected function goLiveAction/', $sGoTrait) === 1
    && str_contains($sGoRes, "1&apos;200 Aufträge übernommen, 800 noch offen.") && str_contains($sGoRes, '>Weiter</button>') && str_contains($sGoRes, '<li>Auftrag 20: gesperrt</li>') && !str_contains($sGoRes, 'Auftrag 21') && str_contains($sGoRes, '… und 3 weitere'),
    $sGoRes);

$sWin = static fn(array $extra, ArticleDraft $d) => $tplRenderer->partial('Backend/ArticleController/edit', [
    'product' => $wProduct, 'variant' => $wVariant, 'draft' => $d, 'version' => 3, 'validator' => $fArticleValidator($d), 'codes' => [], 'groups' => $fTree->selectableNodes(),
    'accounts' => [], 'ledger' => false, 'liableToVat' => false, 'history' => [], 'fmt' => static fn($m) => (string) $m, 'entityCsrf' => 'x',
    'csrfToken' => 'tok', 'window' => true, 'origin' => 'page', 'actionBase' => '/backend/order/article',
] + $extra);
$sWinStock = $sWin(['figure' => new \Z77\Module\Article\Stock\StockFigure(41, 24000, 30000), 'movementsHref' => '/backend/order/stock-movement/list?f_number=WG-1'], draft(['costPrice' => '30.00', 'stockRelevant' => true]));
$sWinNone  = $sWin(['figure' => null, 'movementsHref' => ''], draft(['costPrice' => '', 'stockRelevant' => false]));
$sWinBad   = $sWin([], draft(['costPrice' => '-1']));
check('S11 the article window: the section «Lager» holds «Führt Bestand» (moved out of the tax row) and «Einstandswert» (placeholder «z. B. 30.00»); with «führt Bestand» the figures below in the unit, a negative one red; «Bewegungen» quiet behind the separator, waiting while the form is dirty',
    str_contains($sWinStock, '<div class="be-form__section">Lager</div>') && strpos($sWinStock, '>Lager</div>') < strpos($sWinStock, 'id="article-stock_relevant"')
    && strpos($sWinStock, 'id="article-stock_relevant"') < strpos($sWinStock, 'id="article-cost_price"')
    && str_contains($sWinStock, 'name="cost_price" value="30.00" inputmode="decimal" placeholder="z. B. 30.00"')
    && str_contains($sWinStock, 'Bestand:</span> 24 Stk</div>') && str_contains($sWinStock, 'Reserviert:</span> 30 Stk</div>')
    && str_contains($sWinStock, 'Verfügbar:</span> <span class="be-list__cell--negative">−6 Stk</span>')
    && preg_match('#<span class="z77-form-actions__sep" aria-hidden="true"></span><a class="be-btn be-btn--quiet" href="/backend/order/stock-movement/list\?f_number=WG-1"[^>]* data-dirty-locks="article-form"[^>]*>Bewegungen</a>#', $sWinStock) === 1
    && strpos($sWinStock, 'Löschen …') < strpos($sWinStock, '>Bewegungen</a>'));
check('S12 without «führt Bestand» (and for a new article): the section with switch and «Einstandswert», no figures, no «Bewegungen»; a refused cost price shows its error on the field',
    str_contains($sWinNone, '>Lager</div>') && str_contains($sWinNone, 'id="article-cost_price"') && !str_contains($sWinNone, 'be-list__facts') && !str_contains($sWinNone, '>Bewegungen</a>')
    && !str_contains($fNew, 'be-list__facts') && str_contains($fNew, 'id="article-cost_price"')
    && str_contains($sWinBad, 'aria-invalid="true">') && str_contains($sWinBad, 'nicht negativ') && str_contains($sWinBad, 'data-z77-field-error')
    && str_contains((string) file_get_contents($root . '/packages/module-article/res/view/templates/Backend/ArticleController/edit.help.tpl.php'), '<section data-help-field="cost_price">'));

// ── S6xx. «Bestand per Stichtag» (offline, P7b stage 6) ───────────────────

echo "S. … «Bestand per Stichtag»: the list, the CSV, the PDF, the window (offline, P7b stage 6)\n";
$xFig  = static fn(int $id, int $onHand) => new \Z77\Module\Article\Stock\StockFigure($id, $onHand, 0);
$xChf  = static fn(string $d) => \Z77\Shared\Money\Money::fromDecimal($d, 'CHF');
$xRow  = static fn(int $id, string $number, string $name, string $unit, int $onHand, ?\Z77\Shared\Money\Money $cost) => new \Z77\Module\Article\Stock\StockListRow($id, $id, $number, $name, $unit, 3, true, $xFig($id, $onHand), $cost);
$xList = static fn(array $rows, string $path = '') => new \Z77\Module\Article\Stock\StockAtList(new \DateTimeImmutable('2026-12-31'), new \DateTimeImmutable('2027-01-04 09:12'), $path, 'CHF', $rows);
$xAll  = $xList([
    $xRow(1, 'K-3001', 'Bergkäse; "alt"', 'kg', 14250, $xChf('24.00')),
    $xRow(2, '=1+1', '+Wein', '@Fl.', -3000, $xChf('20.00')),
    $xRow(3, 'W-9', 'Ohne Wert', 'Fl.', 1000, null),
    $xRow(4, 'W-10', 'Leer', 'Fl.', 0, null),
]);
check('S601 the list: the title, the note on every output (a working list, not the year-end list; the quantities of the day, TODAY\'s cost price), Wert = Bestand × Einstandswert, a negative one subtracts; an article with stock but without a cost price is counted and named, not in the total — one with stock 0 is not missing',
    $xAll->title() === 'Bestand per 31.12.2026' && $xAll->note() === 'Arbeitsliste, nicht die Jahresendliste. Mengen per 31.12.2026, gerechnet mit dem Einstandswert von heute (04.01.2027).'
    && $xAll->total()->toDecimal() === '282.00' && $xAll->withoutCostPrice() === 1 && $xAll->missingNote() === '1 Artikel mit Bestand ohne Einstandswert, nicht im Total'
    && $xList([])->total()->toDecimal() === '0.00' && $xList([])->missingNote() === '' && $xAll->fileName('csv') === 'bestand-per-2026-12-31.csv');
$xCsv   = \Z77\Module\Article\Stock\StockAtCsv::of($xAll);
$xLines = explode("\r\n", $xCsv);
check('S602 the CSV: BOM, «;», CRLF; title, note and product group above the head; plain numbers; a cell with «;» or «"» quoted; no cost price = empty cells; the total and the missing articles below',
    str_starts_with($xCsv, "\xEF\xBB\xBFBestand per 31.12.2026\r\nArbeitsliste, nicht die Jahresendliste. ") && $xLines[2] === 'Warengruppe: alle' && $xLines[3] === ''
    && $xLines[4] === 'Art.-Nr.;Bezeichnung;Einheit;Bestand;Einstandswert CHF;Wert CHF' && $xLines[5] === 'K-3001;"Bergkäse; ""alt""";kg;14.25;24.00;342.00'
    && $xLines[7] === 'W-9;Ohne Wert;Fl.;1;;' && $xLines[8] === 'W-10;Leer;Fl.;0;;' && $xLines[9] === ';Total Warenwert;;;;282.00' && $xLines[10] === ';1 Artikel mit Bestand ohne Einstandswert, nicht im Total' && $xLines[11] === '' && count($xLines) === 12);
$xText = static fn(string $v): string => \Z77\Module\Article\Stock\StockAtCsv::text($v);
check('S603 a typed cell never starts a formula: `=`, `+`, `-`, `@` — also after blanks, control characters or in full width — gets a leading apostrophe; a line break becomes a blank; other text stays; the numbers the class writes itself stay numbers (−3 → «-3»)',
    $xLines[6] === "'=1+1;'+Wein;'@Fl.;-3;20.00;-60.00"
    && array_map($xText, ['=A1', ' +1', "\t=A1", "\r\n@x", '-2', "\u{00A0}=A1", "\u{FF1D}A1", "\u{FF20}x"]) === ["'=A1", "'+1", "'=A1", "'@x", "'-2", "'\u{00A0}=A1", "'\u{FF1D}A1", "'\u{FF20}x"]
    && $xText("Wein\nRot") === 'Wein Rot' && $xText('W-1=2') === 'W-1=2' && $xText('') === '' && str_contains(\Z77\Module\Article\Stock\StockAtCsv::of($xList([], '=Wein')), 'Warengruppe: =Wein'));
if ($vendor) {
    // The PDF partial asks the FileFinder for its template — here the package's own file (B wires the real one).
    \Z77\Core\DI::getInstance()->set('FileFinder', fn() => new class($root) {
        public function __construct(private string $root) {}
        public function getFirstTplMatch(string $fileName, string $nameSpace): string { return $this->root . '/packages/kernel/shared/res/view/templates/' . $fileName; }
    }, true);
    $xPdf   = \Z77\Module\Article\Pdf\StockAtPdf::render($xAll, 'Muster AG')->withoutCompression()->output();
    $xEmpty = \Z77\Module\Article\Pdf\StockAtPdf::render($xList([]), '')->withoutCompression()->output();
    check('S604 the PDF draws through the shared report layout: title, the note, the figures of a line, the total and the missing articles are on the page; an empty list says so',
        str_starts_with($xPdf, '%PDF-') && str_contains($xPdf, 'Bestand per 31.12.2026') && str_contains($xPdf, 'Arbeitsliste, nicht die Jahresendliste.') && str_contains($xPdf, 'Einstandswert von heute')
        && str_contains($xPdf, '(14.25)') && str_contains($xPdf, '(342.00)') && str_contains($xPdf, 'Total Warenwert CHF') && str_contains($xPdf, '(282.00)') && str_contains($xPdf, '1 Artikel mit Bestand ohne Einstandswert')
        && str_contains($xEmpty, 'Kein Artikel gefunden.'));
}
$xPdfSrc = (string) file_get_contents($root . '/packages/module-article/src/Pdf/StockAtPdf.php');
$xTrait  = (string) file_get_contents($root . '/packages/module-article/src/Ui/StockControllerTrait.php');
check('S605 the PDF carries the note above the table and the missing articles below it; both files are downloads, nothing is stored; the day is checked on the server (a real day, not in the future)',
    str_contains($xPdfSrc, '$list->note()') && str_contains($xPdfSrc, '$list->missingNote()') && substr_count($xTrait, 'inline: false') === 2
    && str_contains($xTrait, "'Ein Datum wählen.'") && str_contains($xTrait, "'Der Stichtag liegt in der Zukunft. Höchstens heute.'") && str_contains($xTrait, "'Diese Warengruppe gibt es nicht mehr.'"));
$xWin = static fn(array $extra = []) => $tplRenderer->partial('Backend/StockController/atDate', $extra + [
    'window' => true, 'date' => '2026-12-19', 'today' => '2026-12-19', 'group' => 2, 'groups' => $tree->selectableNodes(), 'errors' => [], 'actionBase' => '/backend/order/stock']);
$xHtml = $xWin();
$xBad  = $xWin(['window' => false, 'errors' => ['date' => 'Ein Datum wählen.']]);
$xBar  = $tplRenderer->partial('Backend/StockController/toolbar', ['tree' => $tree, 'state' => $sDef->read([]), 'group' => 2, 'counts' => [], 'actionBase' => '/backend/order/stock']);
$xHelp = (string) file_get_contents($root . '/packages/module-article/res/view/templates/Backend/StockController/atDate.help.tpl.php');
check('S606 the window (board B7): a GET form of its own — «PDF» primary, «CSV» beside it, nothing pending after a download; Stichtag at most today; the product group preset; an error at its field; the tool in the toolbar opens it with the list\'s group; the help says what the list is not',
    str_contains($xHtml, 'data-window="stock-at-date" data-window-title="Bestand per Stichtag"') && preg_match('#<form method="get" action="/backend/order/stock/at-date"[^>]* data-no-pending>#', $xHtml) === 1
    && preg_match('#<button type="submit"[^>]*name="format"[^>]*value="pdf"[^>]*>PDF</button>#', $xHtml) === 1 && str_contains($xHtml, 'name="format" value="csv">CSV</button>')
    && str_contains($xHtml, 'name="date" value="2026-12-19" max="2026-12-19" required') && str_contains($xHtml, 'name="group"') && !str_contains($xHtml, 'data-window-form')
    && str_contains($xBad, 'data-z77-field-error>Ein Datum wählen.</small>') && str_contains($xBad, '>Zur Liste</a>')
    && str_contains($xBar, 'data-window-open="/backend/order/stock/at-date?group=2">Bestand per Stichtag …</a>')
    && str_contains($xHelp, 'Das ist eine Arbeitsliste, nicht die Jahresendliste.') && str_contains($xHelp, '<section data-help-field="date">') && str_contains($xHelp, '<section data-help-field="group">'));

// ── M. manual movements: the window, the document, its counter document (offline, P7b stage 3) ─

echo "M. Manual movements — the window «Lagerbewegung», the stock document, «Stornieren …» (offline, P7b stage 3)\n";
$mForm     = static fn(string $kind, array $post) => (new \Z77\Module\Article\Ui\StockDocumentForm($kind))->fromPost($post);
$mArticles = ['WG-1' => $wVariant, 'SD-64' => $qOther];
$mService  = new \Z77\Module\Article\Entities\Product('test', new \DateTimeImmutable());
$mService->describe('Beratung', 'UN', '3200', false, '');
$mServiceV = new \Z77\Module\Article\Entities\Variant($mService);
(new \ReflectionProperty(\Z77\Module\Article\Entities\AbstractVariant::class, 'id'))->setValue($mServiceV, 99);
$mServiceV->identify('B-1', 'Std');
$mLines = static fn(?\Z77\Module\Article\Stock\StockDocumentDraft $d): ?array => $d === null ? null : array_map(static fn($l) => [$l->variantId, $l->quantity], $d->lines);
$mRows  = [['article' => 'WG-1', 'quantity' => "1'200,5"], ['article' => '', 'quantity' => ''], ['article' => 'SD-64', 'quantity' => '.75']];
$mReceipt = $mForm('receipt', ['note' => ' LS 8812 ', 'rows' => $mRows])->toDraft($mArticles, 'peter');
check('M1 the window\'s form: receipt and opening ADD, shrinkage and breakage SUBTRACT, typed without a sign; «\'», comma and «.75» read; an empty row is no line; note trimmed, the actor handed in',
    $mLines($mReceipt) === [[41, 1200500], [8, 750]] && $mReceipt->note === 'LS 8812' && $mReceipt->actor === 'peter' && $mReceipt->kind === 'receipt'
    && $mLines($mForm('opening', ['note' => 'x', 'rows' => $mRows])->toDraft($mArticles, 'p')) === [[41, 1200500], [8, 750]]
    && $mLines($mForm('shrinkage', ['note' => 'x', 'rows' => $mRows])->toDraft($mArticles, 'p')) === [[41, -1200500], [8, -750]]
    && $mLines($mForm('breakage', ['note' => 'x', 'rows' => $mRows])->toDraft($mArticles, 'p')) === [[41, -1200500], [8, -750]]);
check('M2 the correction takes a sign («−1», «-1», «+3»); every other kind refuses the minus at the field',
    $mLines($mForm('correction', ['note' => 'x', 'rows' => [['article' => 'WG-1', 'quantity' => '−1'], ['article' => 'WG-1', 'quantity' => '-1'], ['article' => 'WG-1', 'quantity' => '+3']]])->toDraft($mArticles, 'p')) === [[41, -1000], [41, -1000], [41, 3000]]
    && array_filter(['receipt', 'opening', 'shrinkage', 'breakage'], static function (string $kind) use ($mForm, $mArticles): bool {
        $form = $mForm($kind, ['note' => 'x', 'rows' => [['article' => 'WG-1', 'quantity' => '-1']]]);
        return $form->toDraft($mArticles, 'p') !== null || $form->rowError(0, 'quantity') !== 'Menge ohne Minuszeichen eingeben.';
    }) === []);
$mBad = $mForm('receipt', ['note' => '', 'rows' => [['article' => 'W-1099', 'quantity' => '6'], ['article' => 'WG-1', 'quantity' => '0'], ['article' => 'B-1', 'quantity' => '1'], ['article' => '', 'quantity' => '1.2345'], ['article' => 'WG-1', 'quantity' => '']]]);
check('M3 refusals stand AT THE FIELD (board 3d): the note, an unknown article, quantity 0, an article without «führt Bestand», no article, four decimals, no quantity; the error link names the first field',
    $mBad->toDraft($mArticles + ['B-1' => $mServiceV], 'p') === null && $mBad->error('note') === 'Bitte angeben, woher die Ware kommt.' && $mBad->rowError(0, 'article') === 'Artikel W-1099 gibt es nicht.'
    && $mBad->rowError(1, 'quantity') === 'Menge darf nicht 0 sein.' && $mBad->rowError(2, 'article') === 'Artikel B-1 führt keinen Bestand.' && $mBad->rowError(3, 'article') === 'Artikel fehlt.'
    && str_starts_with($mBad->rowError(3, 'quantity'), 'Menge als Zahl') && $mBad->rowError(4, 'quantity') === 'Menge fehlt.'
    && $mBad->invalidIds() === ['stock-note', 'stock-row-0-article', 'stock-row-1-quantity', 'stock-row-2-article', 'stock-row-3-article', 'stock-row-3-quantity', 'stock-row-4-quantity']);
$mNone = $mForm('correction', ['note' => 'x', 'rows' => [['article' => '', 'quantity' => '']]]);
$mOps  = $mForm('receipt', ['rows' => [['article' => 'a', 'quantity' => '1'], ['article' => 'b', 'quantity' => '2']]]);
check('M4 no line at all is refused on the first row; «+ Artikel» and × work without the script; an unknown kind is no window; «Neu» = stock ± typed, empty without a number',
    $mNone->toDraft($mArticles, 'p') === null && $mNone->rowError(0, 'article') === 'Mindestens einen Artikel erfassen.'
    && $mOps->applyOp('remove:0') && $mOps->applyOp('add-article') && $mOps->rows() === [['article' => 'b', 'quantity' => '2'], ['article' => '', 'quantity' => '']] && !$mOps->applyOp('save')
    && throws(static fn() => new \Z77\Module\Article\Ui\StockDocumentForm('stocktake'), \InvalidArgumentException::class)
    && $mForm('shrinkage', [])->after(['quantity' => '0.750'], 14250) === '13.5' && $mForm('correction', [])->after(['quantity' => '−5'], 3000) === '−2' && $mForm('receipt', [])->after(['quantity' => 'x'], 3000) === '');
$mWindow = static fn(\Z77\Module\Article\Ui\StockDocumentForm $form, array $more = []) => $tplRenderer->partial('Backend/StockDocumentController/edit', $more + [
    'form' => $form, 'formKey' => '0123456789abcdef', 'articles' => $mArticles, 'onHand' => ['WG-1' => 48000, 'SD-64' => -2000], 'preset' => null, 'dirtyBase' => '',
    'window' => true, 'origin' => 'region:stock-list', 'actionBase' => '/backend/order/stock-document', 'csrfToken' => 'tok']);
$mHtml = $mWindow($mForm('receipt', ['note' => '<LS>', 'rows' => [['article' => 'WG-1', 'quantity' => '36'], ['article' => 'SD-64', 'quantity' => '1']]]));
check('M5 the window (board 3a): title from the kind, «Buchen» green and first, no «Schliessen» and no field «Art»; Notiz; the rows with article + magnifier, name, unit, stock, quantity, «Neu» — shown values are <output>s, never sent; a negative «Neu» red; its own form key; escaped',
    str_contains($mHtml, 'data-window="stock-document-receipt" data-window-title="Wareneingang erfassen" data-window-width="46rem"') && str_contains($mHtml, 'class="be-btn be-btn--confirm" name="op" value="save" data-dirty-submit="">Buchen</button>')
    && !str_contains($mHtml, 'Schliessen') && !str_contains($mHtml, '<select') && str_contains($mHtml, 'name="note" value="&lt;LS&gt;"') && str_contains($mHtml, 'name="form_key" value="0123456789abcdef"')
    && str_contains($mHtml, 'data-fill-url="/backend/order/stock-document/line"') && str_contains($mHtml, 'data-window-open="/backend/order/stock-document/article-pick?target=stock-row-0-article"')
    && str_contains($mHtml, 'data-balance-base>48</output>') && str_contains($mHtml, '>84</output>') && preg_match('/be-list__cell--negative" data-balance-result[^>]*>−1<\/output>/', $mHtml) === 1
    && substr_count($mHtml, '<output') === 12 && preg_match('/<output[^>]* name=/', $mHtml) === 0 && str_contains($mHtml, 'name="rows[__i__][article]"') && str_contains($mHtml, 'data-rows-enter="article"'));
$mBadHtml = $mWindow($mBad);
$mPreset  = $mWindow((new \Z77\Module\Article\Ui\StockDocumentForm('correction'))->startBlank('WG-1'), ['preset' => $wVariant]);
$mPage    = $mWindow($mForm('receipt', []), ['window' => false]);
check('M6 the refused window shows what was typed, each error in its place and «7 Fehler»; opened for one article (⋮) it carries that article as its record, the row filled; as a page no window attributes and a way back',
    str_contains($mBadHtml, '>7 Fehler</label>') && str_contains($mBadHtml, '>Artikel W-1099 gibt es nicht.</small>') && str_contains($mBadHtml, 'value="W-1099"') && str_contains($mBadHtml, '>Bitte angeben, woher die Ware kommt.</small>')
    && str_contains($mPreset, 'data-window="stock-document-correction" data-window-entity="stock-correction:41"') && str_contains($mPreset, 'name="rows[0][article]" value="WG-1"') && str_contains($mPreset, 'data-fill-key="name">Weinglas</output>')
    && !str_contains($mPage, 'data-window=') && str_contains($mPage, 'href="/backend/order/stock-movement/list"'));
$mAct = $tplRenderer->partial('Backend/StockDocumentController/act', ['definition' => $sMDef]);
check('M7 the action cell of both stock lists: the picker «+ Lagerbewegung ▾» (ACTION-PICKER-001: a click only opens the menu), the menu with the five kinds in the board\'s order (no «Übernahmedifferenz», no «Inventur»), each a window back into the list\'s region',
    preg_match_all('/class="be-shell-add__item"[^>]*data-window-open="[^"]*add\?kind=([a-z]+)"/', $mAct, $mKinds) === 5 && $mKinds[1] === ['receipt', 'correction', 'shrinkage', 'breakage', 'opening']
    && substr_count($mAct, 'data-origin="region:stock-movement-list"') === 5 && str_contains($mAct, 'be-btn__label">Lagerbewegung</span>') && str_contains($mAct, 'class="be-shell-add" data-panel-root') && !str_contains($mAct, 'be-shell-add--split') && str_contains($mAct, 'data-panel-trigger') && str_contains($mAct, '</svg> Anfangsbestand</a>') && !str_contains($mAct, 'Inventur') && !str_contains($mAct, 'differenz'));
$mDocument = new \Z77\Module\Article\Stock\Entities\StockDocument('receipt', 'LS 8812', 'peter', new \DateTimeImmutable('2026-12-19 10:15'));
(new \ReflectionProperty(\Z77\Module\Article\Stock\Entities\StockDocument::class, 'id'))->setValue($mDocument, 57);
$mCounter  = new \Z77\Module\Article\Stock\Entities\StockDocument('correction', 'Storno Lagerbeleg 57: retour', 'peter', new \DateTimeImmutable('2026-12-19 11:00'), $mDocument);
(new \ReflectionProperty(\Z77\Module\Article\Stock\Entities\StockDocument::class, 'id'))->setValue($mCounter, 58);
$mMovement = new \Z77\Module\Article\Stock\Entities\StockMovement($wVariant, 'main', 24000, 0, 'receipt', 'stock-document', '57', '1', 'record', 'LS 8812', 'peter', new \DateTimeImmutable(), new \DateTimeImmutable());
$mView     = static fn(?object $reversal) => $tplRenderer->partial('Backend/StockDocumentController/view', ['document' => $mDocument, 'movements' => [$mMovement], 'reversal' => $reversal, 'window' => true, 'origin' => 'region:stock-movement-list', 'actionBase' => '/backend/order/stock-document']);
$mAsk      = $tplRenderer->partial('Backend/StockDocumentController/reverse', ['document' => $mDocument, 'lines' => 3, 'reason' => '', 'error' => 'Bitte einen Grund angeben.', 'maxLength' => 231, 'entityCsrf' => 'ec', 'window' => true, 'origin' => 'region:stock-movement-list', 'actionBase' => '/backend/order/stock-document', 'csrfToken' => 'tok']);
check('M8 the document (board 3e): «Lagerbeleg 57 — Wareneingang», read only (no field), note, booked when · by whom, signed lines, «Stornieren …» in the same window; with a counter document it names it and offers no button',
    str_contains($mView(null), 'data-window-entity="stock-document:57" data-window-title="Lagerbeleg 57 · Wareneingang"') && !str_contains($mView(null), '<input') && str_contains($mView(null), '</span> LS 8812</div>')
    && str_contains($mView(null), '</span> 19.12.2026 10:15 · peter</div>') && str_contains($mView(null), '>+24</span>') && str_contains($mView(null), 'href="/backend/order/stock-document/reverse?id=57" data-window-link>Stornieren …</a>')
    && !str_contains($mView($mCounter), 'Stornieren …') && str_contains($mView($mCounter), 'Storniert:</span> mit Lagerbeleg 58'));
check('M9 the question (board 3f): what is booked, «Grund» with its error, «Stornieren» red, no «Abbrechen» (it has a field — the × closes)',
    str_contains($mAsk, 'Bucht den Gegenbeleg: alle 3 Zeilen mit umgekehrter Menge. Lässt sich nicht rückgängig machen.') && str_contains($mAsk, 'be-btn--danger">Stornieren</button>') && str_contains($mAsk, '>Bitte einen Grund angeben.</small>')
    && !str_contains($mAsk, 'Abbrechen') && str_contains($mAsk, 'name="entity_csrf" value="ec"'));
$mDocCode = array_keys(array_filter($nAll, static fn(string $c) => preg_match('/new\s+StockDocument\s*\(/', $c) === 1));
$mClass   = new \ReflectionClass(\Z77\Module\Article\Stock\Entities\StockDocument::class);
check('M10 a StockDocument is created ONLY in StockBook, has no setter (never updated, §2 P7), and is announced; the picker asks for articles that keep stock only when its source wants that',
    $mDocCode === [$root . '/packages/module-article/src/Stock/StockBook.php'] && array_filter($mClass->getMethods(\ReflectionMethod::IS_PUBLIC), static fn($m) => str_starts_with($m->getName(), 'set')) === []
    && in_array($mClass->getName(), (require $root . '/packages/module-article/src/App/Config/articleConfig.inc.php')['doctrineEntities'], true)
    && !$qFind([])->stockOnly && $qFind([], '', true)->stockOnly);
$mBlocked = static fn(bool $window) => $tplRenderer->partial('Backend/StockDocumentController/blocked', ['kind' => 'shrinkage', 'sentence' => 'Schwund ist <gesperrt>.', 'window' => $window, 'origin' => 'page', 'actionBase' => '/backend/order/stock-document']);
check('M11 the locked window (owner 2026-12-19): every kind but the goods receipt waits for the go-live step; title and the sentence, escaped — no form, no button, no record (after the step it loads anew); as a page the way to Bestand; the help says it',
    array_values(array_filter(\Z77\Module\Article\Stock\StockKind::MANUAL, \Z77\Module\Article\Stock\StockKind::waitsForGoLive(...))) === ['correction', 'shrinkage', 'breakage', 'opening']
    && str_contains($mBlocked(true), 'data-window="stock-document-shrinkage" data-window-title="Schwund erfassen"') && str_contains($mBlocked(true), 'role="status">Schwund ist &lt;gesperrt&gt;.</div>')
    && preg_match('/<form|<button|<a |data-window-entity/', $mBlocked(true)) === 0 && !str_contains($mBlocked(false), 'data-window=') && str_contains($mBlocked(false), 'href="/backend/order/stock/list"')
    && str_contains((string) file_get_contents($root . '/packages/module-article/res/view/templates/Backend/StockDocumentController/edit.help.tpl.php'), 'geht nur der Wareneingang')
    && !str_contains((string) file_get_contents($root . '/packages/module-article/res/view/templates/Backend/StockController/list.help.tpl.php'), 'nach ihrer nächsten Änderung'));

// ── I. Lager › Inventur — the screens (offline, P7b stage 5) ─────────────

echo "I. Stocktake screens — Lager › Inventur, the opening window, the count window, the closing (offline, P7b stage 5)\n";
$iNs    = 'Backend/StocktakeController/';
$iBase  = '/backend/order/stocktake';
$iList  = \Z77\Module\Article\Ui\StocktakeListing::class;
$iIds   = static fn(\Z77\Shared\Listing\ListDefinition $d): array => array_map(static fn(\Z77\Shared\Listing\Column $c): string => $c->id ?? ($c->ariaLabel ?? $c->label), $d->declared());
$iAnyGroup = new ProductGroup();
$iTake  = static function (int $id, string $label = '', ?string $settled = null, ?int $replaced = null, string $time = '2026-11-30 18:00') use ($iAnyGroup): \Z77\Module\Article\Stock\Entities\Stocktake {
    $s = new \Z77\Module\Article\Stock\Entities\Stocktake(new \DateTimeImmutable($time), $label !== '' ? $iAnyGroup : null, $label, 'anna', new \DateTimeImmutable('2026-12-01 08:00'));
    (new \ReflectionProperty($s, 'id'))->setValue($s, $id);
    if ($settled !== null) { $s->settle($settled, 's.huber', new \DateTimeImmutable('2026-12-02 08:40')); }
    if ($replaced !== null) { $s->replaceBy($replaced); }
    return $s;
};
$iChf   = static fn(string $d) => \Z77\Shared\Money\Money::fromDecimal($d, 'CHF');
$iRowOf = static fn(int $v, string $no, string $name, int $soll, ?int $counted, ?string $cost) => new \Z77\Module\Article\Stock\StocktakeRow($v, $no, $name, 'Fl.', $soll, $counted, $cost !== null ? $iChf($cost) : null);
$iSheet = new \Z77\Module\Article\Stock\StocktakeSheet([$iRowOf(1, 'W-1001', 'Barolo <b>', 24000, 23000, '30.00'), $iRowOf(2, 'W-1011', 'Petite Arvine', -3000, 0, '18.00'), $iRowOf(3, 'W-1020', 'Merlot', 18000, null, '15.90'), $iRowOf(4, 'W-1030', 'Schaumwein', 30000, 32000, null)], 'CHF');
check('I1 the list: id «stocktake», two views — Offen (first, the plain address) and Abgeschlossen with Wert and Status more; newest first; «Nr.», «Zeitpunkt», «Umfang» and «Von» searchable, the first three fixed; what it asks for',
    $iList::VIEWS === ['open' => 'Offen', 'settled' => 'Abgeschlossen'] && $iIds($iList::definition()) === ['Öffnen', 'f_number', 'f_time', 'f_scope', 'counted', 'differences', 'f_actor']
    && $iIds($iList::definition('settled')) === ['Öffnen', 'f_number', 'f_time', 'f_scope', 'counted', 'differences', 'value', 'state', 'f_actor']
    && $iList::viewOf('nope') === 'open' && ($iQ = $iList::search($iList::definition('settled')->read(['view' => 'settled', 'f_time' => '11.2026', 'f_scope' => ' wein '])))->open === false
    && $iQ->period === ['2026-11-01', '2026-11-30'] && $iQ->scope === 'wein' && $iQ->sort === 'number' && $iQ->descending);
$iRow = static fn($take, string $view, int $counted, int $diff, ?string $value) => $tplRenderer->partial($iNs . '_row', ['row' => new \Z77\Module\Article\Stock\StocktakeListRow($take, 8, $counted, $diff, $value !== null ? $iChf($value) : null), 'view' => $view, 'definition' => $iList::definition($view), 'actionBase' => $iBase]);
$iOpenRow = $iRow($iTake(4, 'Wein'), 'open', 6, 4, null);
$iDoneRow = $iRow($iTake(3, '', 'booked'), 'settled', 8, 1, '488.25');
$iOldRow  = $iRow($iTake(2, '', 'booked', 3), 'settled', 8, 1, '17930.10');
$iDiscRow = $iRow($iTake(1, '', 'discarded'), 'settled', 0, 0, '100.00');
check('I2 a row: the PENCIL opens the open one (who opened it), the LOCK a closed one (who closed it); «6 von 8»; status «abgeschlossen», «ersetzt durch Inventur 3», «verworfen» — a discarded one has no differences and no value; never «gebucht»',
    str_contains($iOpenRow, '#icon-edit') && str_contains($iOpenRow, 'data-window-open="/backend/order/stocktake/edit?id=4"') && str_contains($iOpenRow, '>6 von 8</span>') && str_contains($iOpenRow, 'Wein (mit Untergruppen)') && str_contains($iOpenRow, '>anna</label>') && !str_contains($iOpenRow, 'badge')
    && str_contains($iDoneRow, '#icon-lock') && str_contains($iDoneRow, 'badge--success">abgeschlossen</span>') && str_contains($iDoneRow, '>488.25</span>') && str_contains($iDoneRow, '>s.huber</label>') && str_contains($iDoneRow, 'Alle Lagerartikel')
    && str_contains($iOldRow, 'badge--info">ersetzt durch Inventur 3</span>') && str_contains($iDiscRow, 'badge--cancelled">verworfen</span>') && !str_contains($iDiscRow, '100.00') && str_contains($iDiscRow, 'data-priority="2"></span>')
    && !str_contains($iOpenRow . $iDoneRow . $iOldRow . $iDiscRow, 'gebucht'));
$iFinding = \Z77\Persistence\Doctrine\OpenWork\Finding::warning('Auftrag 1040 …', 'sales-order:15', ['number' => '1040', 'party' => 'Muster & Co', 'date' => '17.12.2026', 'articles' => 'Merlot · 12', 'href' => '/backend/order/order/edit?id=15']);
$iPlain   = \Z77\Persistence\Doctrine\OpenWork\Finding::warning('Etwas anderes hält Ware.', 'x:1');
$iCommon  = ['csrfToken' => 'tok', 'entityCsrf' => 'ent', 'window' => true, 'actionBase' => $iBase];
$iAdd     = static fn(array $c): string => $tplRenderer->partial($iNs . 'add', $c + $iCommon + ['blocked' => '', 'error' => '', 'errors' => [], 'countTime' => '2026-12-31T18:00', 'group' => 0, 'groups' => $fTree->selectableNodes(), 'findings' => []]);
$iAddHtml = $iAdd(['findings' => [$iFinding, $iPlain]]);
$iAddOpen = $iAdd(['blocked' => 'Inventur 4 ist noch offen. Erst abschliessen oder verwerfen.']);
check('I3 «Inventur eröffnen»: the count time OUTSIDE the region that follows the scope, the scope «Alle Warengruppen» (the words of every group filter, owner 2026-12-19) or a group; the orders in Termin as a table, each number opens its order (a warning — «Eröffnen» stays); a finding without facts shows its sentence; escaped',
    strpos($iAddHtml, 'name="count_time"') < strpos($iAddHtml, 'data-fetch-region="stocktake-scope"') && str_contains($iAddHtml, 'data-fetch-region-follow') && str_contains($iAddHtml, 'value="2026-12-31T18:00"')
    && str_contains($iAddHtml, 'name="group"') && str_contains($iAddHtml, '<option value="0" selected>Alle Warengruppen</option>') && !str_contains($iAddHtml, 'Alle Lagerartikel') && str_contains($iAddHtml, '<strong>2 Aufträge in Termin</strong> halten Artikel dieser Inventur.')
    && str_contains($iAddHtml, 'data-window-open="/backend/order/order/edit?id=15"') && str_contains($iAddHtml, 'Muster &amp; Co') && str_contains($iAddHtml, '>Etwas anderes hält Ware.</span>') && str_contains($iAddHtml, '>Eröffnen</button>'));
check('I4 while one is open (or «Lager in Betrieb nehmen» is not done) the window only says so — no form, no button', str_contains($iAddOpen, 'be-modal__alert--error">Inventur 4 ist noch offen. Erst abschliessen oder verwerfen.</div>') && !str_contains($iAddOpen, '<form') && !str_contains($iAddOpen, '<button'));
$iEdit = static function ($take, $sheet, array $c = [], array $query = []) use ($tplRenderer, $iNs, $iCommon, $iList): string {
    $state  = $iList::sheet()->read($query);
    $paging = $state->paging($sheet->total());
    return $tplRenderer->partial($iNs . 'edit', $c + $iCommon + ['stocktake' => $take, 'sheet' => $sheet, 'rows' => array_slice($sheet->rows, $paging->offset(), $paging->pageSize), 'paging' => $paging, 'definition' => $state->definition,
        'state' => $state, 'typed' => [], 'errors' => [], 'error' => '', 'version' => 3, 'dirtyBase' => '', 'findings' => []]);
};
$iWin = $iEdit($iTake(4, 'Wein'), $iSheet, ['findings' => [$iFinding]]);
check('I5 the count window: one field per article with what was counted, empty = not counted; Soll (negative red), difference signed, «–» while not counted; value and the total of ALL articles, «1 Artikel ohne Einstandswert»; the orders in Termin; names escaped',
    substr_count($iWin, ' name="counted[') === 4 && str_contains($iWin, 'name="counted[1]" value="23"') && str_contains($iWin, 'name="counted[3]" value=""') && str_contains($iWin, 'name="counted[2]" value="0"')
    && str_contains($iWin, 'be-list__cell--negative">−3</span>') && str_contains($iWin, '>−1</span>') && str_contains($iWin, '>+3</span>') && str_contains($iWin, '>+2</span>')
    && str_contains($iWin, '>690.00</span>') && str_contains($iWin, '>976.20</span>') && str_contains($iWin, '1 Artikel ohne Einstandswert') && str_contains($iWin, '</span> 3 von 4</div>')
    && str_contains($iWin, '<strong>1 Auftrag in Termin:</strong> <a href="/backend/order/order/edit?id=15"') && str_contains($iWin, 'Barolo &lt;b&gt;') && !str_contains($iWin, 'Barolo <b>'));
check('I6 its action row: Speichern · «Drucken ▾» (Zählliste, Inventurliste (bewertet)) · «Inventur abschliessen …» · «Verwerfen …» — never «buchen»; search, pager, prints, closing and discarding wait while quantities are typed but not saved',
    str_contains($iWin, 'data-dirty-submit') && str_contains($iWin, 'doc=count') && str_contains($iWin, '>Zählliste</a>') && str_contains($iWin, '>Inventurliste (bewertet)</a>')
    && preg_match('#confirm-close\?id=4" data-window-link data-dirty-locks="stocktake-form"[^>]*>Inventur abschliessen …</a>#', $iWin) === 1 && preg_match('#confirm-discard\?id=4" data-window-link data-dirty-locks="stocktake-form"[^>]*>Verwerfen …</a>#', $iWin) === 1
    && stripos($iWin, 'buchen') === false && substr_count($iWin, 'data-dirty-locks="stocktake-form"') >= 8);
$iBad = $iEdit($iTake(4, 'Wein'), $iSheet, ['typed' => [1 => '23 "Fl'], 'errors' => [1 => 'Eine Zahl ab 0 …']]);
check('I7 a refused entry: what was typed stays (escaped), the field is marked and tied to its message, the action row counts the errors',
    str_contains($iBad, 'value="23 &quot;Fl"') && str_contains($iBad, 'aria-invalid="true" aria-describedby="stocktake-counted-1-error"') && str_contains($iBad, 'id="stocktake-counted-1-error" data-z77-field-error>Eine Zahl ab 0 …</small>') && str_contains($iBad, '1 Fehler'));
$iShut = $iEdit($iTake(4, 'Wein', 'booked'), $iSheet);
$iOld  = $iEdit($iTake(4, 'Wein', 'booked', 5), $iSheet);
$iGone = $iEdit($iTake(4, 'Wein', 'discarded'), $iSheet);
check('I8 the closed list: nothing to type, no form, the uncounted article marked «nicht gezählt» with the value of its Soll, who closed it and when, only the valued print; a replaced one leads to its successor and says it no longer holds; a discarded one says so',
    !str_contains($iShut, '<form method="post"') && !str_contains($iShut, 'name="counted[') && substr_count($iShut, '>nicht gezählt</span>') === 1 && str_contains($iShut, '>286.20</span>') && str_contains($iShut, 'Abgeschlossen:</span> 02.12.2026 08:40 · s.huber')
    && !str_contains($iShut, 'doc=count') && str_contains($iShut, 'doc=valued') && !str_contains($iShut, 'abschliessen …') && !str_contains($iShut, 'Ersetzt')
    && str_contains($iOld, 'edit?id=5" data-window-link>Inventur 5</a></strong>. Diese Liste gilt nicht mehr.') && str_contains($iGone, 'Verworfen. Der Bestand ist unverändert.'));
$iMany = [];
for ($iN = 1; $iN <= 2000; $iN++) { $iMany[] = $iRowOf($iN, sprintf('A-%04d', $iN), 'Artikel ' . $iN, 10000, null, '1.00'); }
$iBig = $iEdit($iTake(6), new \Z77\Module\Article\Stock\StocktakeSheet($iMany, 'CHF'), [], ['page' => '3']);
check('I9 2 000 articles are PAGED by 100: the page posts 100 quantities (PHP drops what exceeds `max_input_vars`, 1000 by default, without a word), the form comes back to its page, the total says it is of all',
    substr_count($iBig, ' name="counted[') === 100 && str_contains($iBig, 'name="counted[201]"') && !str_contains($iBig, 'name="counted[200]"') && preg_match('#action="/backend/order/stocktake/edit\?id=6&amp;[^"]*page=3#', $iBig) === 1
    && str_contains($iBig, 'Total Warenwert (alle 2000 Artikel)') && str_contains($iBig, 'Seite 3 von 20') && strlen($iBig) < 300000, (string) strlen($iBig));
$iAsk   = static fn(string $tpl, $take, string $error = '', bool $blocked = false): string => $tplRenderer->partial($iNs . $tpl, ['stocktake' => $take, 'sheet' => $iSheet, 'error' => $error, 'blocked' => $blocked] + $iCommon);
$iClose = $iAsk('confirmClose', $iTake(4, 'Wein'));
$iEarly = $iAsk('confirmClose', $iTake(4, 'Wein', null, null, '2099-12-31 18:00'), 'zu früh');
$iShutQ = $iAsk('confirmClose', $iTake(4, 'Wein'), 'gesperrt', true);
$iDrop  = $iAsk('confirmDiscard', $iTake(4, 'Wein'));
check('I10 the questions: closing says how many are counted and differ, what happens to the rest and that it is final, the button «Abschliessen»; before the count time, or while it is blocked («Lager in Betrieb nehmen»), no button; discarding «Verwerfen»; both carry the version and the token',
    str_contains($iClose, '3 von 4 Artikeln gezählt, 3 mit Differenz. Der Bestand wird um die Differenzen berichtigt, per 30.11.2026 18:00. Nicht gezählte Artikel bleiben unverändert und stehen mit dem Soll in der Liste. Danach lässt sich diese Inventur nicht mehr ändern.')
    && str_contains($iClose, '>Abschliessen</button>') && str_contains($iClose, 'name="version" value="1"') && str_contains($iClose, 'name="entity_csrf" value="ent"') && stripos($iClose, 'buch') === false
    && !str_contains($iEarly, 'Abschliessen</button>') && str_contains($iEarly, 'zu früh') && !str_contains($iShutQ, 'Abschliessen</button>') && str_contains($iShutQ, 'gesperrt') && str_contains($iDrop, '>Verwerfen</button>') && str_contains($iDrop, 'Der Bestand bleibt, wie er ist.'));
$iTrait = (string) file_get_contents($root . '/packages/module-article/src/Ui/StocktakeControllerTrait.php');
$iHost  = (string) file_get_contents($root . '/packages/module-backend/src/Ui/Controllers/Order/StocktakeController.php');
check('I11 the trait: every write guarded by `#[Csrf]` and the entity token, all of them through StocktakeService; the host controller only mounts it; the helps are attached and explain the fields; no financial class behind the stocktake',
    preg_match_all('/#\[Csrf\]\s+protected function (add|edit|confirmClose|confirmDiscard)Action/', $iTrait) === 4 && substr_count($iTrait, '$this->stocktakeTokenOk($post, $id)') === 2
    && str_contains($iHost, 'use StocktakeControllerTrait;') && str_contains($iTrait, "'Hilfe: Inventur', toolbar: true") && !str_contains($iTrait, 'Financial')
    && str_contains((string) file_get_contents($root . '/packages/module-article/res/view/templates/Backend/StocktakeController/add.help.tpl.php'), '<section data-help-field="count_time">'));

// ── T. the product-group tree searches like a list (offline, owner 2026-12-09) ─

echo "T. Warengruppen: the hierarchy searches like a list — «Name» through the column search, «Aktive ▾», the shared TreeSearch (offline, owner 2026-12-09)\n";
$tL    = \Z77\Module\Article\Ui\ProductGroupListing::class;
$tDef  = $tL::definition();
$tCols = array_map(static fn(\Z77\Shared\Listing\Column $c): string => $c->key ?? ($c->ariaLabel ?? $c->label), $tDef->columns());
check('T1 the definition: id «product-group» (its region IS ProductGroupLayout::REGION, its input product-group-f_name), the head «Aktiv» · ⋮ · «Name» · «Vorgabe» · «Artikel» (no trailing slot), «Name» the one search column (fixed — no «Spalten»), the extra «active» starting on «Aktive»',
    $tDef->id === 'product-group' && $tDef->region() === \Z77\Module\Article\Ui\ProductGroupLayout::REGION && $tDef->inputId('f_name') === 'product-group-f_name'
    && $tCols === ['Aktiv', 'Aktionen', 'f_name', 'Vorgabe', 'Artikel'] && $tDef->searchKeys() === ['f_name'] && $tDef->column('f_name')->fixed
    && $tDef->extras() === ['active' => ['active', 'all', 'inactive']] && $tDef->read([])->extra('active') === 'active' && $tDef->read(['active' => 'x'])->extra('active') === 'active');
$tShown = static function (array $query) use ($tL, $tDef, $tree): array {
    $search = $tL::search($tree, $tDef->read($query));

    return [array_values(array_filter(array_map(static fn(array $r): int => (int) $r['group']->getId(), $tree->rows()), $search->shows(...))), $search->total(), $search->isSearching()];
};
check('T2 the tree under the filter and the search (TreeSearch): «Aktive» hides the inactive «Intern», «Alle» shows it, «Inaktive» shows it with its PATH; «Name» by word parts, case-insensitive — a hit with its path, a hit group with its (kept) sub-groups; nothing found = nothing shown',
    $tShown([]) === [[1, 2, 3, 4], 4, false]
    && $tShown(['active' => 'all']) === [[1, 2, 3, 5, 4], 5, false]
    && $tShown(['active' => 'inactive']) === [[2, 3, 5], 1, false]
    && $tShown(['f_name' => 'BERA']) === [[2, 3], 1, true]
    && $tShown(['f_name' => 'dienst', 'active' => 'all']) === [[2, 3, 5, 4], 4, true]
    && $tShown(['f_name' => 'nirgends']) === [[], 0, true]);
$tState = $tDef->read(['active' => 'all', 'f_name' => 'intern']);
$tHtml  = $tplRenderer->partial('Backend/ProductGroupController/listAction', ['tree' => $tree, 'state' => $tState, 'search' => $tL::search($tree, $tState), 'counts' => [5 => 2], 'actionBase' => '/backend/order/product-group', 'articleList' => '/backend/order/article/list']);
$tRest  = $tplRenderer->partial('Backend/ProductGroupController/listAction', ['tree' => $tree, 'counts' => [], 'actionBase' => '/backend/order/product-group', 'articleList' => '/backend/order/article/list']);
$tRow   = $tplRenderer->partial('Backend/ProductGroupController/_row', ['group' => $intern, 'depth' => 2, 'children' => 0, 'products' => 2, 'within' => 2, 'actionBase' => '/backend/order/product-group', 'articleList' => '/backend/order/article/list']);
check('T3 the screen: the tree table (be-list__table--tree, no hub tree) with the head through listHead WITHOUT sort links and the GET form «product-group»; searching: only the hit and its path, «1 Treffer», «Zurücksetzen», the table states its filter, the region reloads from its own address WITH filter and search; at rest: «Aktive», every active group, the headings always open',
    str_contains($tHtml, 'class="be-list__table be-list__table--tree"') && !str_contains($tHtml, 'be-tree--hub') && !str_contains($tHtml, 'be-list__sort')
    && str_contains($tHtml, '<form id="product-group" method="get" action="/backend/order/product-group/list" role="search" data-fetch-region-form>')
    && str_contains($tHtml, 'id="product-group-f_name" popovertarget="product-group-f_name-pop"') && str_contains($tHtml, '>1 Treffer</span>') && str_contains($tHtml, '>Zurücksetzen</a>')
    && str_contains($tHtml, 'data-active-filter="all"') && str_contains($tHtml, 'data-fetch-region-src="/backend/order/product-group/list?f_name=intern&amp;active=all"')
    && substr_count($tHtml, 'data-entity="product-group:') === 3 && !str_contains($tHtml, 'data-entity="product-group:4"') && !str_contains($tHtml, 'data-entity="product-group:1"')
    && str_contains($tRest, 'data-active-filter="active"') && substr_count($tRest, 'data-entity="product-group:') === 4 && !str_contains($tRest, 'data-entity="product-group:5"')
    && str_contains($tRest, 'be-list__item be-list__item--open') && !str_contains($tRest, 'be-list__disclosure') && str_contains($tRest, 'data-fetch-region-src="/backend/order/product-group/list"'));
check('T4 a row: the switch «Aktiv» first, then ⋮ (the row\'s context menu, owner 2026-12-09), the name as a label of the search «Name» indented by depth, «Vorgabe», the article count (inactive ones too) linking to the article list under «Alle» — no trailing icon («+ Untergruppe» is in the menu); an inactive group muted and struck through (be-list__row--inactive), no badge «inaktiv»',
    preg_match('/<div class="be-list__row be-list__row--inactive" data-entity="product-group:5">\s*<span class="be-list__cell be-list__cell--switch">/', $tRow) === 1
    && strpos($tRow, 'data-fetch-toggle="/backend/order/product-group/toggle-active?id=5"') < strpos($tRow, 'data-menu-open="/backend/order/product-group/actions?id=5"')
    && str_contains($tRow, 'aria-haspopup="menu" aria-expanded="false" data-menu-open="/backend/order/product-group/actions?id=5">⋮</button>')
    && str_contains($tRow, '<label class="be-list__cell be-list__cell--name be-list__cell--depth" style="--node-depth:2" for="product-group-f_name" data-field="name">Intern</label>')
    && str_contains($tRow, 'href="/backend/order/article/list?active=all&amp;group=5" title="Artikel dieser Warengruppe zeigen">2</a>')
    && !str_contains($tRow, 'data-window-open') && !str_contains($tRow, 'be-icon-btn') && !str_contains($tRow, '/add?parent=') && !str_contains($tRow, 'inaktiv</span>'));
$tMenu = $tplRenderer->partial('Backend/ProductGroupController/actions', ['group' => $beratung, 'actionBase' => '/backend/order/product-group']);
$tGSrc = (string) file_get_contents($root . '/packages/module-article/src/Ui/ProductGroupControllerTrait.php');
check('T4b the ⋮ menu (owner 2026-12-09, the contact groups\' shape): two items — «Bearbeiten» (edit?id=) and «Untergruppe anlegen» (add?parent=) — each opening the group WINDOW with the tree region as its origin; no header, no action row; the trait\'s `actions` renders it',
    str_contains($tMenu, '<div class="be-menu" role="menu" aria-label="Aktionen: «Beratung»">') && substr_count($tMenu, 'role="menuitem"') === 2
    && str_contains($tMenu, 'href="/backend/order/product-group/edit?id=3" data-window-open="/backend/order/product-group/edit?id=3" data-origin="region:product-group-list"')
    && str_contains($tMenu, 'href="/backend/order/product-group/add?parent=3" data-window-open="/backend/order/product-group/add?parent=3" data-origin="region:product-group-list"')
    && strpos($tMenu, '> Bearbeiten</a>') < strpos($tMenu, '> Untergruppe anlegen</a>') && !str_contains($tMenu, 'be-modal__') && !str_contains($tMenu, 'modalActions')
    && str_contains($tGSrc, 'protected function actionsAction(): HtmlResponse|FetchResponse') && str_contains($tGSrc, "addPartials('actions', 'Backend/ProductGroupController', self::GROUP_NS);"));
$tTrait   = (string) file_get_contents($root . '/packages/module-article/src/Ui/ProductGroupControllerTrait.php');
$tToolbar = $tplRenderer->partial('Backend/ProductGroupController/toolbar', ['tree' => $tree, 'state' => $tDef->read([]), 'actionBase' => '/backend/order/product-group']);
$tHelp    = (string) file_get_contents($root . '/packages/module-article/res/view/templates/Backend/ProductGroupController/list.help.tpl.php');
check('T5 the trait reads the state from the request, hands the TreeSearch to the template and adds the toolbar (hc2, not on an empty tree); the switch answers with the ROW (`_row`, replaceRow — a group switched off under «Aktive» stays in view); the toolbar is the filter «Status» (listFilter) and no search field; the help describes the column search and the filter',
    str_contains($tTrait, '$state   = ProductGroupListing::definition()->readRequest($request);') && str_contains($tTrait, "'search'      => ProductGroupListing::search(\$tree, \$state),")
    && str_contains($tTrait, "addPartials('toolbar', 'Backend/ProductGroupController', self::GROUP_NS, 'hc2');")
    && str_contains($tTrait, "->replaceRow('product-group', (int) \$group->getId(), \$this->groupRowHtml((int) \$group->getId()));")
    && str_contains($tTrait, "partial('Backend/ProductGroupController/_row', [")
    && str_contains($tToolbar, 'id="product-group-active-filter"') && str_contains($tToolbar, '<span class="be-tree-picker__label">Status</span>') && !str_contains($tToolbar, 'type="search"')
    && $tplRenderer->partial('Backend/ProductGroupController/toolbar', ['tree' => new ProductGroupTree([]), 'state' => $tDef->read([])]) === ''
    && str_contains($tHelp, '<h4>Suchen pro Feld</h4>') && str_contains($tHelp, 'Ein Suchfeld gibt es nicht') && str_contains($tHelp, '<strong>Aktive / Alle / Inaktive</strong>')
    && str_contains($tHelp, '<strong>Untergruppe anlegen</strong>') && !str_contains($tHelp, 'Ordner-Symbol'));

// ── B. database ──────────────────────────────────────────────────────────

$credentials = [
    'host'     => getenv('Z77_TEST_DB_HOST') ?: 'localhost',
    'user'     => getenv('Z77_TEST_DB_USER') ?: 'z77test',
    'password' => getenv('Z77_TEST_DB_PASSWORD') ?: '',
];
if ($credentials['password'] === '') {
    $file = rtrim((string) (getenv('USERPROFILE') ?: getenv('HOME')), '/\\') . '/.z77/mariadb.txt';
    foreach (is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $credLine) {
        if (str_starts_with($credLine, $credentials['user'] . '=')) {
            $credentials['password'] = substr($credLine, strlen($credentials['user']) + 1);
        }
    }
}
if (!$vendor || $credentials['password'] === '' || !class_exists(\Doctrine\DBAL\DriverManager::class)) {
    echo "B. Database — SKIPPED (" . (!$vendor ? 'no vendor/' : 'no z77test password: %USERPROFILE%\\.z77\\mariadb.txt or Z77_TEST_DB_PASSWORD') . ")\n";
    echo "\n{$pass} passed, {$fail} failed (B skipped)\n";
    exit($fail === 0 ? 0 : 1);
}

echo "B. Database (throwaway schema)\n";

$dbName = 'z77test_' . bin2hex(random_bytes(4));
$admin  = \Doctrine\DBAL\DriverManager::getConnection([
    'driver' => 'pdo_mysql', 'host' => $credentials['host'],
    'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$admin->executeStatement("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

$base = str_replace('\\', '/', sys_get_temp_dir()) . '/z77-module-article-' . getmypid();
define('ABS_BASE_PATH', $base);
define('DEBUG', false);

$write = function (string $rel, string $content) use ($base): void {
    $path = $base . '/' . $rel;
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, $content);
};
$rm = function (string $dir) use (&$rm): void {
    foreach (glob($dir . '/{,.}*', GLOB_BRACE) ?: [] as $f) {
        if (basename($f) === '.' || basename($f) === '..') { continue; }
        is_dir($f) ? $rm($f) : @unlink($f);
    }
    @rmdir($dir);
};
register_shutdown_function(static function () use ($admin, $dbName, $rm, $base): void {
    try { $admin->executeStatement("DROP DATABASE IF EXISTS `{$dbName}`"); } catch (\Throwable) {}
    $rm($base);
});

// The REAL packages are the modules' source paths. module-financial is NOT registered: the account
// check is soft then (`LedgerAccountCheck` answers «not checkable»), the way a project without
// bookkeeping runs — the refusal itself is section A14 and the live check (article.md).
$packages = [
    'Vat'      => $root . '/packages/module-vat',
    'Mandator' => $root . '/packages/module-mandator',
    'Article'  => $root . '/packages/module-article',
];
$namespaces = '';
foreach ($packages as $name => $path) {
    $namespaces .= "'Z77\\\\Module\\\\{$name}\\\\' => ['sourcePaths' => ['{$path}']],\n";
}
$write('config/vendor/fileFinder.inc.php', "<?php return ['resourceDir' => ['sourceDir' => 'src', 'tplDir' => 'res/view/templates'], 'namespaces' => [\n{$namespaces}]];");
$write('config/vendor/moduleManager.inc.php', "<?php return ['modulePrefix' => 'Module', 'frameworkPrefix' => 'Z77', 'defaultModule' => 'vat', 'modules' => ['vat' => [], 'mandator' => [], 'article' => []]];");
$write('config/systemConfig.inc.php', "<?php return ['canonicalBaseUrl' => '', 'baseCurrency' => 'CHF'];");
$write('config/i18n.inc.php', "<?php return ['defaultLanguage' => 'de', 'languages' => ['de']];");
$write('config/client/database.inc.php', '<?php return ' . var_export([
    'host' => $credentials['host'], 'port' => null, 'name' => $dbName,
    'user' => $credentials['user'], 'password' => $credentials['password'],
], true) . ';');
@mkdir($base . '/data/framework/vat', 0777, true);
foreach (['tax_codes', 'tax_rates'] as $name) {
    copy($packages['Vat'] . '/data/framework/vat/' . $name . '.default.json', $base . '/data/framework/vat/' . $name . '.json');
}

\Z77\Core\DI::getInstance(true)
    ->set('CacheManager', \Z77\Core\Libraries\CacheManager::class, true)
    ->set('FileFinder', fn($c) => new \Z77\Core\Libraries\FileFinder($c->get('CacheManager')), true)
    ->set('ConfigManager', fn($c) => new \Z77\Core\Libraries\ConfigManager($c->get('FileFinder'), $c->get('CacheManager')), true)
    ->set('ModuleManager', fn($c) => new \Z77\Core\Services\ModuleManager($c->get('ConfigManager')), true)
    ->set('I18n', fn($c) => new \Z77\Core\Services\I18n($c->get('ConfigManager')), true)
    ->set('DataSourceResolver', fn() => new DataSourceResolver(['file' => 'File', 'doctrine' => 'Doctrine']), true)
    ->set('UnifiedEntityManager', fn($c) => new UnifiedEntityManager($c->get('DataSourceResolver')), true);
\Z77\Core\DI::getCacheManager()->setCacheDir($base . '/var/cache');
$em = \Z77\Core\DI::getUnifiedEntityManager();

$db = \Doctrine\DBAL\DriverManager::getConnection(['driver' => 'pdo_mysql', 'dbname' => $dbName] + [
    'host' => $credentials['host'], 'user' => $credentials['user'], 'password' => $credentials['password'],
]);
$tables = fn() => array_map('strtolower', $db->createSchemaManager()->listTableNames());
$count  = fn(string $table) => (int) $db->fetchOne("SELECT COUNT(*) FROM {$table}");

/** Runs one z77-db command in-process on a fresh application; returns [exit code, output]. */
$run = static function (array $input): array {
    $app = \Z77\Persistence\Doctrine\Console\MigrationsApplication::create(
        \Z77\Persistence\Doctrine\Bootstrap::buildEntityManager(),
        \Z77\Persistence\Doctrine\Console\MigrationDirectories::collect(\Z77\Core\DI::getModuleManager(), \Z77\Core\DI::getFileFinder()),
        \Z77\Core\DI::getCacheManager()->generatedPhp(),
        \Z77\Persistence\Doctrine\Console\MigrationDirectories::missing(\Z77\Core\DI::getModuleManager(), \Z77\Core\DI::getFileFinder())
    );
    $app->setAutoExit(false);
    $out  = new \Symfony\Component\Console\Output\BufferedOutput();
    $code = $app->run(new \Symfony\Component\Console\Input\ArrayInput($input + ['--no-interaction' => true]), $out);

    return [$code, $out->fetch()];
};

$config = \Z77\Core\DI::getModuleManager()->getModuleConfig('article');
check('B1 the module config announces ProductGroup, Product, Variant, Price, the journal StockMovement (P7b stage 1), the manual StockDocument (stage 3) and the stocktake with its lines (stage 5) — and nothing else', $config?->get('doctrineEntities') === [
    ProductGroup::class, \Z77\Module\Article\Entities\Product::class, \Z77\Module\Article\Entities\Variant::class, \Z77\Module\Article\Entities\Price::class,
    \Z77\Module\Article\Stock\Entities\StockMovement::class,
    \Z77\Module\Article\Stock\Entities\StockDocument::class,
    \Z77\Module\Article\Stock\Entities\Stocktake::class, \Z77\Module\Article\Stock\Entities\StocktakeLine::class,
]);
[$code, $out] = $run(['command' => 'migrate']);
check('B2 migrate exits 0' . ($code !== 0 ? " — got {$code}: " . trim($out) : ''), $code === 0);
check('B3 the eight tables exist (the journal `stock_movement` since P7b stage 1, `stock_document` since stage 3, the stocktake since stage 5)', array_diff(['article_product_group', 'article_product', 'article_variant', 'article_price', 'stock_movement', 'stock_document', 'stocktake', 'stocktake_line'], $tables()) === []);
$allgemein = (int) $db->fetchOne("SELECT id FROM article_product_group WHERE parent_id IS NULL AND name = 'Allgemein'");
check('B3a the data step created the root group «Allgemein» into the empty tree — and only it', $allgemein > 0 && $count('article_product_group') === 1);
$migrations = glob($packages['Article'] . '/res/migrations/Version*.php');
[$code, $out] = $run(['command' => 'diff', '--namespace' => 'Z77\\Module\\Article\\Migrations']);
check('B4 diff after migrate reports NO change — mapping and migration agree' . (str_contains($out, 'No changes detected') ? '' : ' — ' . trim($out)),
    $code !== 0 && str_contains($out, 'No changes detected') && glob($packages['Article'] . '/res/migrations/Version*.php') === $migrations);

$service = new \Z77\Module\Article\Services\ArticleService($em, 'harness');
/** @var \Z77\Module\Article\Repositories\VariantRepository $variants */
$variants = $em->getRepository(\Z77\Module\Article\Entities\Variant::class);
/** @var \Z77\Module\Article\Repositories\PriceRepository $prices */
$prices = $em->getRepository(\Z77\Module\Article\Entities\Price::class);
$day    = static fn(string $iso) => new \DateTimeImmutable($iso);

$draft   = static fn(array $changes = []): ArticleDraft => draft($changes + ['productGroup' => $allgemein]);
$product = $service->create($draft(['validFrom' => '2026-10-01']));
$variant = $variants->defaultOf($product);
check('B5 create: product in its group + DEFAULT variant (empty label) + one price row', $product->getId() !== null && $variant !== null && $variant->isDefault()
    && (int) $db->fetchOne('SELECT product_group_id FROM article_product WHERE id = ?', [$product->getId()]) === $allgemein
    && $variant->getNumber() === '1001' && $variant->getUnit() === 'h' && $count('article_price') === 1 && $product->getCreatedBy() === 'harness' && $product->getVersion() === 1);
check('B6 the soft account check: without module-financial registered the account is stored unverified', $product->getRevenueAccount() === '3400');
check('B6a a new article without a description stores \'\' (the column of Version20261018120000)', $db->fetchOne('SELECT description FROM article_product WHERE id = ?', [$product->getId()]) === '');
$product = $service->update((int) $product->getId(), $product->getVersion(), $draft(['validFrom' => '2026-10-01', 'description' => "Analyse\nKonzept"]));
check('B6b the description is saved multi-line; the variant\'s line text is name + description', $db->fetchOne('SELECT description FROM article_product WHERE id = ?', [$product->getId()]) === "Analyse\nKonzept"
    && $variants->defaultOf($product)?->lineText() === "Beratung\nAnalyse\nKonzept");
// The cost price «Einstandswert» (P7b stage 2, migration Version20261218170000): on the DEFAULT variant,
// one value — a new one replaces it, an emptied field removes it; the price history is not touched.
$bCost   = static fn(): mixed => $db->fetchOne('SELECT cost_price FROM article_variant WHERE id = ?', [$variant->getId()]);
$bBefore = $bCost();
$product = $service->update((int) $product->getId(), $product->getVersion(), $draft(['validFrom' => '2026-10-01', 'description' => "Analyse\nKonzept", 'costPrice' => "1'250.5"]));
$bSet    = $bCost();
$product = $service->update((int) $product->getId(), $product->getVersion(), $draft(['validFrom' => '2026-10-01', 'description' => "Analyse\nKonzept", 'costPrice' => '30']));
$bNew    = $bCost();
$bRead   = $em->getRepository(\Z77\Module\Article\Entities\Variant::class)->find((int) $variant->getId())?->getCostPrice()?->toDecimal();
$product = $service->update((int) $product->getId(), $product->getVersion(), $draft(['validFrom' => '2026-10-01', 'description' => "Analyse\nKonzept", 'costPrice' => '']));
$bCostBad = caught(fn() => $service->update((int) $product->getId(), $product->getVersion(), $draft(['validFrom' => '2026-10-01', 'costPrice' => '-1'])), \Z77\Module\Article\Services\InvalidArticleException::class);
check('B6c the cost price is stored on the default variant (DECIMAL(15,2), NULL without one): «1\'250.5» → 1250.50, «30» replaces it (read back as money), an emptied field removes it, a negative one is refused on the field; no price row is written',
    $bBefore === null && $bSet === '1250.50' && $bNew === '30.00' && $bRead === '30.00' && $bCost() === null
    && isset($bCostBad?->validator->getFieldErrors()['cost_price']) && $count('article_price') === 1);

$v = $product->getVersion();
$product = $service->update((int) $product->getId(), $v, $draft(['price' => '150.00', 'validFrom' => '2026-10-20']));
check('B7 an unchanged price on a later day writes NO row (A4)', $count('article_price') === 1 && $product->getVersion() > $v);
$product = $service->update((int) $product->getId(), $product->getVersion(), $draft(['price' => '160', 'validFrom' => '2026-11-01']));
check('B8 a changed price writes a NEW row from its day', $count('article_price') === 2);
$product = $service->update((int) $product->getId(), $product->getVersion(), $draft(['price' => '165', 'validFrom' => '2026-11-01', 'priceMode' => 'gross']));
check('B9 a second change on the SAME day replaces that day\'s row', $count('article_price') === 2
    && $prices->onDay($variant, $day('2026-11-01'))?->getAmount()->toDecimal() === '165.00' && $prices->onDay($variant, $day('2026-11-01'))?->priceMode()->value === 'gross');
check('B10 the price valid at a day: before the first row none, the old one until the change, the new one from it',
    $prices->validAt($variant, $day('2026-09-30')) === null
    && $prices->validAt($variant, $day('2026-10-31'))?->getAmount()->toDecimal() === '150.00'
    && $prices->validAt($variant, $day('2026-11-01'))?->getAmount()->toDecimal() === '165.00'
    && count($prices->historyOf($variant)) === 2);
check('B11 a STALE version is refused, nothing written', throws(fn() => $service->update((int) $product->getId(), 1, $draft(['name' => 'Neu'])), \Z77\Module\Article\Services\ArticleConflictException::class)
    && $db->fetchOne('SELECT name FROM article_product WHERE id = ?', [$product->getId()]) === 'Beratung');
$taken = caught(fn() => $service->create($draft(['name' => 'Doppelt'])), \Z77\Module\Article\Services\InvalidArticleException::class);
check('B12 a taken number is refused on the field — no second product', $taken !== null && isset($taken->validator->getFieldErrors()['number']) && $count('article_product') === 1);
$refused = caught(fn() => $service->update((int) $product->getId(), $product->getVersion(), $draft(['taxCode' => 'XX'])), \Z77\Module\Article\Services\InvalidArticleException::class);
check('B13 an unknown tax code (module-vat) is refused before anything is touched', $refused !== null && isset($refused->validator->getFieldErrors()['tax_code'])
    && $db->fetchOne('SELECT tax_code FROM article_product WHERE id = ?', [$product->getId()]) === 'UN');

$product = $service->setActive((int) $product->getId(), false);
check('B14 deactivate: product AND variant inactive', (int) $db->fetchOne('SELECT active FROM article_product WHERE id = ?', [$product->getId()]) === 0
    && (int) $db->fetchOne('SELECT active FROM article_variant WHERE product_id = ?', [$product->getId()]) === 0);

// A row elsewhere references the variant — the shape of module-order's line (a foreign key on article_variant).
$db->executeStatement('CREATE TABLE harness_line (id INT AUTO_INCREMENT NOT NULL, variant_id INT NOT NULL, PRIMARY KEY (id), CONSTRAINT fk_harness_line_variant FOREIGN KEY (variant_id) REFERENCES article_variant (id)) ENGINE = InnoDB');
$db->insert('harness_line', ['variant_id' => $variant->getId()]);
$product = $em->getRepository(\Z77\Module\Article\Entities\Product::class)->find((int) $product->getId());
check('B15 a REFERENCED article is not deleted — the database refuses, the service says «deactivate»',
    throws(fn() => $service->delete((int) $product->getId(), $product->getVersion()), \Z77\Module\Article\Services\ArticleInUseException::class)
    && $count('article_product') === 1 && $count('article_price') === 2);
$db->executeStatement('DROP TABLE harness_line');   // gone before B26: `diff` would GENERATE a migration for an unmapped table
$product = $em->getRepository(\Z77\Module\Article\Entities\Product::class)->find((int) $product->getId());
$service->delete((int) $product->getId(), $product->getVersion());
check('B16 an unreferenced article is deleted with its variant and price history', $count('article_product') === 0 && $count('article_variant') === 0 && $count('article_price') === 0);

// The product-group tree (A1): service, defaults, move, delete, the list filter.
$groups  = new \Z77\Module\Article\Services\ProductGroupService($em);
$dienst  = $groups->create(new ProductGroupDraft('Dienstleistungen', 0, 'UN', '3400'));
$beratung = $groups->create(new ProductGroupDraft('Beratung', (int) $dienst->getId()));
$hosting = $groups->create(new ProductGroupDraft('Hosting', (int) $dienst->getId(), '', '3410'));
check('B17 groups are created at the end of their siblings (TreeService::nextSortKey)', $dienst->getSortKey() === 1 && $beratung->getSortKey() === 0 && $hosting->getSortKey() === 1);
check('B18 a duplicate sibling name is refused', throws(fn() => $groups->create(new ProductGroupDraft('beratung', (int) $dienst->getId())), \Z77\Module\Article\Services\InvalidProductGroupException::class));
$host = $service->create($draft(['number' => 'H-1', 'name' => 'Webhosting', 'taxCode' => '', 'revenueAccount' => '', 'productGroup' => (int) $hosting->getId()]));
check('B19 a NEW article with empty tax code / account takes the group defaults, inherited per field (UN from Dienstleistungen, 3410 from Hosting)',
    $host->getTaxCode() === 'UN' && $host->getRevenueAccount() === '3410');
$groups->update((int) $hosting->getId(), $hosting->getVersion(), new ProductGroupDraft('Hosting', (int) $dienst->getId(), '', '3420'));
check('B20 a changed group default leaves the existing article untouched', $db->fetchOne('SELECT revenue_account FROM article_product WHERE id = ?', [$host->getId()]) === '3410');
check('B21 a move into the own subtree is refused (cycle)', throws(fn() => $groups->update((int) $dienst->getId(), $dienst->getVersion(), new ProductGroupDraft('Dienstleistungen', (int) $hosting->getId(), 'UN', '3400')), \Z77\Module\Article\Services\InvalidProductGroupException::class));
$hosting = $em->getRepository(ProductGroup::class)->find((int) $hosting->getId());
$groups->update((int) $hosting->getId(), $hosting->getVersion(), new ProductGroupDraft('Hosting', $allgemein, '', '3420'));
/** @var \Z77\Module\Article\Repositories\ProductRepository $productsRepo */
$productsRepo = $em->getRepository(\Z77\Module\Article\Entities\Product::class);
$treeNow = $em->getRepository(ProductGroup::class)->tree();
check('B22 a MOVE takes the articles along (placement by id); the group starts at the end of its new siblings',
    (int) $db->fetchOne('SELECT product_group_id FROM article_product WHERE id = ?', [$host->getId()]) === (int) $hosting->getId()
    && $treeNow->path((int) $hosting->getId()) === 'Allgemein › Hosting' && (int) $db->fetchOne('SELECT sort_key FROM article_product_group WHERE id = ?', [$hosting->getId()]) === 0);
check('B23 the list filter: a group shows its articles INCLUDING sub-groups',
    $productsRepo->countSearch(new \Z77\Module\Article\Repositories\ArticleSearch(groupIds: $treeNow->subtreeIds($allgemein))) === 1
    && $productsRepo->countSearch(new \Z77\Module\Article\Repositories\ArticleSearch(groupIds: $treeNow->subtreeIds((int) $dienst->getId()))) === 0
    && $productsRepo->countSearch(new \Z77\Module\Article\Repositories\ArticleSearch(groupIds: [])) === 0);
$inUse = caught(fn() => $groups->delete((int) $hosting->getId(), $em->getRepository(ProductGroup::class)->find((int) $hosting->getId())->getVersion()), \Z77\Module\Article\Services\ProductGroupInUseException::class);
$withChildren = caught(fn() => $groups->delete((int) $dienst->getId(), $em->getRepository(ProductGroup::class)->find((int) $dienst->getId())->getVersion()), \Z77\Module\Article\Services\ProductGroupInUseException::class);
check('B24 delete refused while a group carries an article or a sub-group — and it names what', $inUse?->products === 1 && $withChildren?->children === 1 && $count('article_product_group') === 4);
$groups->delete((int) $beratung->getId(), $em->getRepository(ProductGroup::class)->find((int) $beratung->getId())->getVersion());
check('B25 an EMPTY group is deleted', $count('article_product_group') === 3);
[$code, $out] = $run(['command' => 'diff', '--namespace' => 'Z77\\Module\\Article\\Migrations']);
check('B26 diff after the group writes still reports NO change', $code !== 0 && str_contains($out, 'No changes detected'));
$pickIn = static fn(string $text) => $productsRepo->countSearch(new \Z77\Module\Article\Repositories\ArticleSearch(groupIds: $treeNow->subtreeIds($allgemein), text: $text, activeOnly: true));
$service->update((int) $host->getId(), $em->getRepository(\Z77\Module\Article\Entities\Product::class)->find((int) $host->getId())->getVersion(), $draft(['number' => 'H-1', 'name' => 'Webhosting', 'description' => "Paket S\n10 GB", 'taxCode' => 'UN', 'revenueAccount' => '3410', 'productGroup' => (int) $hosting->getId()]));
$pickAll = $pickIn('web h-1') === 1 && $pickIn('WEBHOST') === 1 && $pickIn('h-1') === 1 && $pickIn('paket 10') === 1 && $pickIn('web nix') === 0 && $pickIn('100%') === 0;
$pickBy  = static fn(array $query, string $text, int $offset = 0): array => array_map(static fn($p) => $p->getName(), $productsRepo->search(ArticlePicker::search(ArticlePicker::definition($treeNow->ids())->read($query), $text, $treeNow), $offset, 25));
$pickOne = $pickBy(['f_number' => 'h-', 'f_name' => 'web'], 'paket 10') === ['Webhosting'] && $pickBy(['f_name' => 'web'], 'nix') === [] && $pickBy(['f_name' => 'nix'], 'web') === [];
$pickAbo  = $service->create($draft(['number' => 'Z-9', 'name' => 'Abo', 'taxCode' => 'UN', 'revenueAccount' => '3410', 'productGroup' => (int) $hosting->getId()]));
$pickSort = $pickBy(['sort' => 'name', 'dir' => 'asc'], '') === ['Abo', 'Webhosting'] && $pickBy(['sort' => 'name', 'dir' => 'desc'], '') === ['Webhosting', 'Abo']
    && $pickBy([], '') === ['Webhosting', 'Abo'] && $pickBy(['sort' => 'name', 'dir' => 'asc'], '', 1) === ['Webhosting'];
$service->delete((int) $pickAbo->getId(), $pickAbo->getVersion());
check('B27a the picker\'s list in the database (owner 2026-12-19): a column search and the quick search narrow TOGETHER, it sorts by number and by name both ways, a later page continues the order', $pickOne && $pickSort);
$service->setActive((int) $host->getId(), false);
check('B27 the picker\'s search: every word in the number, the name or the description (case-insensitive, LIKE characters literal); an inactive article is not offered',
    $pickAll && $pickIn('web') === 0
    && $productsRepo->countSearch(new \Z77\Module\Article\Repositories\ArticleSearch(groupIds: $treeNow->subtreeIds($allgemein), text: 'web')) === 1);
$byActive = static fn(string $active): int => $productsRepo->countSearch(new \Z77\Module\Article\Repositories\ArticleSearch(groupIds: [(int) $hosting->getId()], active: $active));
$groupsOf = static fn(string $active): int => $em->getRepository(ProductGroup::class)->productCounts($active)[(int) $hosting->getId()] ?? 0;
check('B27b the list\'s filter «Aktive ▾» (owner 2026-12-20): the switched-off article is out under «Aktive», in under «Inaktive» and «Alle»; the group counts follow the same filter, without one they count every article',
    [$byActive('active'), $byActive('inactive'), $byActive('all')] === [0, 1, 1] && [$groupsOf('active'), $groupsOf('inactive'), $groupsOf('all')] === [0, 1, 1] && $em->getRepository(ProductGroup::class)->productCounts()[(int) $hosting->getId()] === 1);

// The two windows' group FIELDS over the stored tree (owner 2026-12-18): what the field posts is saved.
$treeNow = $em->getRepository(ProductGroup::class)->tree();
$hosting = $em->getRepository(ProductGroup::class)->find((int) $hosting->getId());
$bWindow = $tplRenderer->partial('Backend/ProductGroupController/edit', [
    'group' => $hosting, 'draft' => new ProductGroupDraft('Hosting', $allgemein, '', '3420'), 'version' => $hosting->getVersion(),
    'validator' => new ProductGroupValidator(new ProductGroupDraft('Hosting', $allgemein)), 'parents' => $treeNow->selectableNodes(keep: $allgemein, without: (int) $hosting->getId()),
    'inherited' => ['taxCode' => '', 'revenueAccount' => ''], 'path' => $treeNow->path((int) $hosting->getId()), 'codes' => [], 'accounts' => [],
    'entityCsrf' => 'x', 'csrfToken' => 'tok', 'window' => true, 'origin' => 'page', 'actionBase' => '/backend/order/product-group',
]);
preg_match_all('#<option value="(\d+)"[^>]*>([^<]*)</option>#', (string) (preg_match('#name="parent_id"[^>]*>(.*?)</select>#s', $bWindow, $bm) ? $bm[1] : ''), $bOpts);
$bTo = (string) ($bOpts[1][array_search('Dienstleistungen', $bOpts[2], true)] ?? '');
$groups->update((int) $hosting->getId(), $hosting->getVersion(), ProductGroupDraft::fromArray(['name' => 'Hosting', 'parent_id' => $bTo, 'default_revenue_account' => '3420']));
check('B28 the group window over the stored tree offers the parents of before (0 first, the group itself not); the posted option «Dienstleistungen» moves the group',
    array_map('intval', $bOpts[1]) === array_merge([0], array_map(static fn(array $r): int => (int) $r['group']->getId(), $treeNow->selectable(keep: $allgemein, without: (int) $hosting->getId())))
    && !in_array((string) $hosting->getId(), $bOpts[1], true) && $bTo === (string) $dienst->getId()
    && $em->getRepository(ProductGroup::class)->tree()->path((int) $hosting->getId()) === 'Dienstleistungen › Hosting');
$bBody = static fn(string $group): array => ['number' => 'F-1', 'name' => 'Feldtest', 'unit' => 'Stk', 'price' => '', 'price_mode' => 'net', 'valid_from' => '2026-12-18',
    'tax_code' => 'UN', 'revenue_account' => '3400', 'product_group' => $group];
$bRefused = caught(fn() => $service->create(ArticleDraft::fromArray($bBody('0'))), \Z77\Module\Article\Services\InvalidArticleException::class);
$bSaved   = $service->create(ArticleDraft::fromArray($bBody((string) $hosting->getId())));
check('B29 the article: «– wählen –» (0) posted is refused as before; a posted group option places the new article there',
    str_contains($bRefused?->validator->getFieldErrors()['product_group'] ?? '', 'genau einer')
    && (int) $db->fetchOne('SELECT product_group_id FROM article_product WHERE id = ?', [$bSaved->getId()]) === (int) $hosting->getId());

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
