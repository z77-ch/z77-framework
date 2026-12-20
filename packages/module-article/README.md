# z77/module-article

The article master of the z77 business modules and the **one stock seam**: what an order line
names (number, text, unit, price, tax code, revenue account), organised in a product-group tree,
with a price history, and its stock. An order line takes its values from the article as a snapshot; the article
knows no order.

Developed in the [z77-ch/z77-framework](https://github.com/z77-ch/z77-framework) monorepo
(`packages/module-article`); published on Packagist since 2.0.0:
`composer require z77/module-article`. MIT licence.

## What it does

- **Article** (`Entities\Product` / `Entities\Variant`, extendable: the fields live in
  `AbstractProduct` / `AbstractVariant`, the entities are empty — a project overrides the empty
  class under `override/`, ADR-039 addendum 2026-10-08): a product (name, description, product
  group, tax code by code, revenue account by number, «führt Bestand») with one hidden default
  variant (the article number — typed, unique — and the unit). One flat mask edits both.
- **Price history** (`Entities\Price`): one price field with «gültig ab»; a new day writes a new
  row, the same day replaces it. An order line proposes the price valid at its order date
  (`PriceRepository::validAt()`). The price is optional: without one the order line sets it.
  The tax code is optional while the mandator is not liable to VAT (`CurrentMandator::liableToVat()`).
- **Product-group tree** (`Entities\ProductGroup`, `Services\ProductGroupTree`): one tree of free
  depth, exactly one group per article (any level), optional default tax code and revenue account
  inherited by NEW articles.
- **Write paths**: `Services\ArticleService` (create / update with version / deactivate / delete
  an unreferenced article), `Services\ProductGroupService` (create, rename, move, deactivate,
  delete an empty group). The revenue account is checked softly against the chart when
  `z77/module-financial` is installed.
- **Article picker** (`Ui\ArticlePickerTrait`): a searching window a source mounts to let a line
  choose its article (module-order's order window is the first).
- **Stock management**: a movement journal behind the one stock seam
  (`Stock\StockLedger::bringTo(StockRequest)` — a source sends the COMPLETE target state of a document,
  the ledger books the difference), manual movements, stocktake, valued lists — «Stock» below.

## Requirements

PHP 8.4 and `z77/kernel`, `z77/persistence-doctrine`, `z77/module-vat`, `z77/module-mandator`.
Suggested: `z77/module-financial` (the revenue-account check; without it the number is stored
unverified). The navigation entries hang under module-debtor's group «Auftragswesen»; without
debtor they wait (ADR-050).

## Enabling it in a project

1. Require the package (`composer require z77/module-article`); `composer install` / `update` adds the navigation entries of
   `data/framework/routing/navigation.d/module-article.json`.
2. Register the namespace in the project's `composer.json` `autoload.psr-4` — this module plus those of its requires (vat, mandator):
   `"Z77\\Module\\Article\\": ["override/z77/module/article/src/"]`
   — an unregistered package is installed but not a module, and `z77-db` does not see its
   migrations ([Switch the modules on](https://github.com/z77-ch/z77-framework/blob/main/docs/01-handbook/business-suite-setup.md#2-switch-the-modules-on)).
3. Apply the migrations (`res/migrations`, namespace `Z77\Module\Article\Migrations`):
   `php vendor/bin/z77-db migrate`. A data step creates the root group «Allgemein» in an empty
   tree and places every existing article there.
4. To add fields to the article: override the empty `Product` / `Variant` under
   `override/z77/module/article/src/Entities/` and migrate the columns in the project.

## Backend screens

Mounted by `z77/module-backend` (`src/Ui/Controllers/Order/ArticleController.php`,
`ProductGroupController.php`, `StockController.php`, `StockDocumentController.php`,
`StockMovementController.php`, `StocktakeController.php`):

| Menu | URL | What |
|---|---|---|
| Stammdaten › Auftragswesen › Warengruppen | `/backend/order/product-group/list` | the tree; each group opens as a window (name, parent = move, defaults for new articles) |
| Stammdaten › Auftragswesen › Artikel | `/backend/order/article/list` | the standard list with the product-group filter in the toolbar; each article opens as a window with its price history |
| Auftragswesen › Lager › Bestand | `/backend/order/stock/list` | on hand, reserved, available per article; «+ Wareneingang ▾» opens the window «Lagerbewegung» |
| Auftragswesen › Lager › Bewegungen | `/backend/order/stock-movement/list` | the stock journal, newest first; the lock opens the document of a movement |
| Auftragswesen › Lager › Inventur | `/backend/order/stocktake/list` | the stocktakes, open and closed; «+ Inventur» opens one, its window counts, prints and closes it |

The screens and windows carry German help (`res/view/templates/Backend/*/*.help.tpl.php`).

## Stock («Lager»)

The stock is a **journal** (`stock_movement`, insert only): on hand, reserved and available are sums of
it, there is no balance column. Documents reach it through the seam `Stock\StockLedger::bringTo()`
(module-order: the phase Termin reserves, Geliefert and Abgeschlossen consume); manual movements
through `Stock\StockBook`; counts through `Stock\StocktakeService`. It is always on — no setting.
«Führt Bestand» on the article decides only what is SHOWN and counted, never what is booked. Negative
stock is allowed, nothing is refused for lack of stock, and nothing is posted to the accounts.

The screens: **Bestand** (with «Bestand per Stichtag …» as PDF or CSV — a working list with today's cost
prices), **Bewegungen** (the journal), **Inventur** (open a stocktake for a count time over all stock
articles or one product group, print the count list, enter the quantities, close it: the stock is
corrected by the differences at the count time and the valued list is frozen. A closed one never
changes; it is corrected by a new one with the same count time). A booked stock document is never
edited or deleted either — «Stornieren …» books the counter document.

### Go-live: the order matters

1. Apply the migrations right with the update — without the tables no order can be saved.
2. **«Lager in Betrieb nehmen …»** (Lager › Bestand), right away: brings the orders in Termin and
   Geliefert from before the journal into it. The bar shows only while something is missing. Orders
   closed before the update are not taken over: their goods are gone from the shelf already.
3. **Then** the opening stocktake, or an opening balance — one of the two, never both: an opening
   balance ADDS to the stock, a count sets it. The screens refuse both until step 2 is done.

### Opening balances of a legacy system

The framework ships no stock import. A project writes the quantities through `StockBook::record()` with
the kind `opening` — never by SQL:

```php
use Z77\Core\DI;
use Z77\Module\Article\Entities\Variant;
use Z77\Module\Article\Stock\{StockBook, StockDocumentDraft, StockDocumentLine, StockKind, Thousandths};

// $legacy: article number => quantity as a decimal string, e.g. ['W-10' => '48', 'K-10' => '10.5']
$em       = DI::getUnifiedEntityManager();
$variants = $em->getRepository(Variant::class);
$lines    = [];
foreach ($legacy as $number => $quantity) {
    $thousandths = Thousandths::of($quantity);        // at most three decimals, «.» as the point
    if ($thousandths === 0) {
        continue;                                     // a line of 0 is refused
    }
    $variant = $variants->findByNumber((string) $number)
        ?? throw new \RuntimeException("Article {$number} does not exist");
    $lines[] = new StockDocumentLine((int) $variant->getId(), $thousandths);
}

$document = (new StockBook($em))->record(
    new StockDocumentDraft(StockKind::OPENING, 'Takeover from the legacy system', 'import', $lines)
);
echo 'Lagerbeleg ', $document->getId(), "\n";
```

- One call = one document in one unit of work: everything or nothing. A refused draft throws
  `InvalidStockDocumentException` (`errors`, `lineErrors` by line index).
- **Running it twice books twice.** The import itself has to know that it ran; a wrong document is taken
  back with `(new StockBook($em))->reverse($id, 'reason', 'import')`, once.
- The service does not check step 2 of the go-live (the screens do). The figure must be the stock
  BEFORE the goods of the orders this installation already holds in Geliefert, because the step deducts them;
  a figure counted after those deliveries is entered only once the step is done.
- A difference found later («Übernahmedifferenz») is another `opening` document with a note, plus or
  minus. Reservations are never imported — they follow from the open orders.

### A source of your own

A module or project whose documents hold stock sends the COMPLETE target state of a document on every
write, inside its own unit of work, through `StockLedgers::default($em, $actor)->bringTo()`. The ledger
books the difference. Bringing consumed stock back throws `StockReasonRequiredException` until the
request carries a `StockConfirmation` with a reason.

Documents that existed before the journal come in with «Lager in Betrieb nehmen» — through a
`StockSource`:

```php
namespace App\Stock;

use Z77\Module\Article\Stock\{StockGoLive, StockLedgers, StockLineTarget, StockRequest, StockResyncResult, StockSource, StockSourceDocument};
use Z77\Module\Article\Stock\Entities\StockMovement;
use Z77\Persistence\Resolver\UnifiedEntityManager;

final class RentalStockSource implements StockSource
{
    public function sourceType(): string { return 'rental'; }

    public function noun(int $count): string { return $count === 1 ? 'Miete' : 'Mieten'; }

    /** Every rental that holds stock NOW; the group is the word of the bar: «2 Mieten in Reserviert». */
    public function documents(UnifiedEntityManager $em): array
    {
        return array_map(static fn(Rental $r): StockSourceDocument
            => new StockSourceDocument((string) $r->id, $r->isOut ? 'Ausgegeben' : 'Reserviert', self::targets($r)), Rental::open($em));
    }

    public function resync(UnifiedEntityManager $em, string $actor, array $refs, \Closure $goOn): StockResyncResult
    {
        $taken = $movements = $left = 0;
        $failures = [];
        foreach ($refs as $i => $ref) {
            if (!$goOn()) {                                     // the time of this run is up
                $left = count($refs) - $i;
                break;
            }
            try {                                               // each document in its OWN unit of work
                $movements += $em->getTransaction(StockMovement::class)->run(static function () use ($em, $actor, $ref): int {
                    $rental = Rental::lock($em, (int) $ref);    // the document's row lock, then its state
                    return StockLedgers::default($em, $actor)
                        ->bringTo(new StockRequest('rental', $ref, StockGoLive::TRIGGER, $actor, self::targets($rental)))->movements;
                });
                $taken++;
            } catch (\Throwable $e) {
                $failures[] = ['ref' => $ref, 'message' => 'Miete ' . $ref . ' konnte nicht übernommen werden.'];
            }
        }

        return new StockResyncResult($taken, $movements, $failures, $left);
    }

    /** One target per line: line reference, variant, reserved, consumed. @return list<StockLineTarget> */
    private static function targets(Rental $r): array
    {
        return [new StockLineTarget('1', $r->variantId, $r->isOut ? '0' : $r->quantity, $r->isOut ? $r->quantity : '0')];
    }
}
```

`Rental` stands for the project's own class. Register the source without copying a module config — one
file per registry, returning a list of classes:
`override/z77/module/article/src/App/Config/stockSourcesConfig.inc.php` with
`<?php return [\App\Stock\RentalStockSource::class];`. A module of your own writes the key `stockSources`
into its config. Two more registries, the same way, both optional:

- `stockSourceLinks` (`StockSourceLink`) — the words and the window of your movements in Lager › Bewegungen;
  without it they read «Beleg» and have no lock.
- `openWorkChecks`, scope `stocktake` (`OpenWorkCheckInterface`, parameters `countTime` and
  `variantIds`) — the open documents the stocktake warns about; its file returns
  `['stocktake' => [MyCheck::class]]`.

A project that overrides `articleConfig.inc.php` as a whole must list all entities of the package
config in `doctrineEntities`, since the stock also `StockMovement`, `StockDocument`, `Stocktake` and
`StocktakeLine`.

## Not built

- **Stock**: several storage places (the journal carries the place, always `main`), partial delivery,
  a cost price per goods receipt or an average price, posting the stock value.
- Variants with options (vintage, size), shop categories (an article in several categories),
  per-customer prices, article numbers from a number range, reordering sibling groups.

## Documentation

- Topic: [`docs/topics/article.md`](https://github.com/z77-ch/z77-framework/blob/main/docs/topics/article.md) — model, the stock-seam contract,
  rules, known issues, pending.
- Decisions: ADR-039 (Doctrine driver, extendable entities), ADR-040, ADR-043 (stock movements);
  plans `docs/03-development/p7-order-plan.md`, `docs/03-development/p7b-stock-plan.md`.
- Harness: `tests/module-article.php` (offline sections; section B needs the `z77test` database);
  `tests/module-article-stock.php` (the stock: journal, figures, manual movements, go-live, stocktake;
  most sections need the database).

## License

MIT — see [`LICENSE`](LICENSE). Author: Peter Ruepp, [z77.ch](https://z77.ch).
