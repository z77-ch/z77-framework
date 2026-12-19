<?php
namespace Z77\Module\Article\App;

use Z77\Core\Config\AuthRole;
use Z77\Module\Article\Entities\Price;
use Z77\Module\Article\Entities\Product;
use Z77\Module\Article\Entities\ProductGroup;
use Z77\Module\Article\Entities\Variant;
use Z77\Module\Article\Stock\Entities\StockDocument;
use Z77\Module\Article\Stock\Entities\StockMovement;
use Z77\Module\Article\Stock\Entities\Stocktake;
use Z77\Module\Article\Stock\Entities\StocktakeLine;

/**
 * Article module (ADR-040, plan §4b, P7 slim — `p7-order-plan.md` §4.1 / §8.1): the article
 * master an order line resolves to, and the stock SEAM (`Stock\StockLedger`) every order write
 * reaches stock through. P6 SLIM: product + hidden default variant (A3 in the schema, flat in the
 * UI), the price with «gültig ab» history (A4), the article number on the variant (A2), tax code
 * and revenue account on the article (owner 2026-10-14), the flag «führt Bestand», and the
 * PRODUCT-GROUP TREE (A1, owner 2026-10-14: one tree of free depth, exactly one placement per
 * product, defaults for new articles). No variant options, no shop categories, no images.
 * P7b stage 1 (2026-12-18): the stock JOURNAL (`Stock\Entities\StockMovement`, table
 * `stock_movement`) behind the seam — `StockLedgers::default()` returns the journal ledger.
 * Stage 3 (2026-12-19): the manual stock documents (`Stock\Entities\StockDocument`, table
 * `stock_document`), written by `Stock\StockBook`. Stage 5 (2026-12-19): the stocktake
 * (`Stock\Entities\Stocktake` / `StocktakeLine`), written by `Stock\StocktakeService`.
 *
 * This module has NO routes and no view area of its own: its backend screens are fragments
 * ({@see \Z77\Module\Article\Ui\ArticleControllerTrait}, {@see \Z77\Module\Article\Ui\ProductGroupControllerTrait})
 * mounted by host controllers in module-backend under `/backend/order/article/…` and
 * `/backend/order/product-group/…` (ADR-018 pattern).
 *
 * Storage (ADR-039 decision 5 — announced here, nothing scans a directory): `ProductGroup`,
 * `Product`, `Variant`, `Price`, `StockMovement`, `StockDocument`, `Stocktake` and `StocktakeLine` are Doctrine; the migrations live in `res/migrations`. `Product` and `Variant` are
 * EXTENDABLE master data (ADR-039 addendum 2026-10-08 (b)): a project overrides only the empty
 * class under `override/z77/module/article/src/Entities/` and migrates its own columns in
 * `override/z77/project/res/migrations/` — the FQCN stays the one announced here.
 *
 * ⚠️ Today a project override of this file REPLACES it (first source match) — it must carry the
 * FULL config. Known framework-wide gap, BOOT-CONFIG-001 (`docs/topics/bootstrap.md`).
 */
return [
    'viewArea'   => false,
    'moduleRole' => AuthRole::ADMIN,

    'doctrineEntities' => [
        ProductGroup::class,
        Product::class,
        Variant::class,
        Price::class,
        StockMovement::class,
        StockDocument::class,
        Stocktake::class,
        StocktakeLine::class,
    ],

    // First-setup steps 60 «Artikel erfassen» and 61 «Artikel ohne MWST-Code» (project checks —
    // module-backend's ProjectHealthDashboard shows the next open ones in setup order; slot table:
    // docs/03-development/project-health-bauplan.md).
    'projectChecks' => [
        \Z77\Module\Article\ProjectHealth\ArticleCheck::class,
        \Z77\Module\Article\ProjectHealth\ArticleTaxCodeCheck::class,
    ],

    // Nothing here renders a page; the host's cache policy applies to the mount.
    'cache' => [
        'enabled' => false,
    ],
];
