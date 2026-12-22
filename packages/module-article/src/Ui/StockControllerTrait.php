<?php
namespace Z77\Module\Article\Ui;

use Z77\Core\DI,
    Z77\Core\Http\Response\BytesResponse,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Module\Article\Entities\ProductGroup,
    Z77\Module\Article\Entities\Variant,
    Z77\Module\Article\Pdf\StockAtPdf,
    Z77\Module\Article\Repositories\ProductGroupRepository,
    Z77\Module\Article\Repositories\VariantRepository,
    Z77\Module\Article\Services\ArticleService,
    Z77\Module\Article\Stock\Entities\StockMovement,
    Z77\Module\Article\Stock\Repositories\StockMovementRepository,
    Z77\Module\Article\Stock\StockAtCsv,
    Z77\Module\Article\Stock\StockAtList,
    Z77\Module\Article\Stock\StockKind,
    Z77\Module\Mandator\Services\CurrentMandator,
    Z77\Module\Mandator\Services\MandatorUnavailableException,
    Z77\Shared\Listing\ColumnChoice,
    Z77\Shared\Listing\ListDefinition
;

/**
 * Auftragswesen › Lager › Bestand (P7b stage 2, p7b-stock-plan.md §8 B1, board «Lager · 1» — owner
 * 2026-12-18) — the stock figures of every article that keeps stock. Mounted by a thin host
 * controller in the backend (ADR-018 pattern, as the article list): `use StockControllerTrait` + a
 * one-line layout config delegating to {@see StockLayout::config()}; URL `/backend/order/stock/…`.
 *
 *   - `list` — a STANDARD LIST ({@see StockListing}): one row per variant of an article with «führt
 *     Bestand» (the flag decides what is SHOWN — ADR-043 addendum 2026-12-18 point 3), Bestand ·
 *     Reserviert · Verfügbar as sums of the journal (P1), a negative figure red (owner Q2). The list
 *     is a fetch region. The toolbar (hc2): the filters «Warengruppe» (the module's shared tree
 *     picker), «Bestand» (Alle · negativ) and «Status» (Aktive · Alle · Inaktive), then the help;
 *   - `actions` — the row's ⋮ context menu (several row actions, table rule 5c; board answer 1):
 *     «Bewegungen» (Lager › Bewegungen searched by the article number), «Artikel öffnen» (the
 *     article WINDOW of Stammdaten › Artikel), «Wareneingang …» and «Korrektur …» (the window
 *     «Lagerbewegung» for this article, {@see StockDocumentControllerTrait});
 *   - `confirm-go-live` / `go-live` — the announced step «Lager in Betrieb nehmen» above the list while
 *     open documents are missing in the journal (P7b stage 4, {@see StockGoLiveTrait});
 *   - `at-date` — «Bestand per Stichtag …» (stage 6, board «Lager · 1» B7), a tool in the toolbar:
 *     the window asks for the day and the product group, «PDF» / «CSV» answer the file.
 *
 * The action cell (hc1) is the picker «+ Lagerbewegung ▾» (ACTION-PICKER-001, 2026-12-22).
 *
 * The two lists book nothing; what books is `go-live` and the window «Lagerbewegung». No JavaScript of its
 * own (Rule 7). The using class MUST provide (via its host base): `html()`, `fetch()`, `fetchError()`,
 * `redirect()`, `bytes()`, `em()`, `$layoutManager`, `$messageService`, `$help`.
 */
trait StockControllerTrait
{
    use StockGoLiveTrait;

    private const STOCK_NS = 'Z77\\Module\\Article';

    /** URL root of THIS mount. */
    protected function stockListBase(): string
    {
        return StockLayout::BASE;
    }

    private function stockJournal(): StockMovementRepository
    {
        return $this->em()->getRepository(StockMovement::class);
    }

    private function stockGroups(): ProductGroupRepository
    {
        return $this->em()->getRepository(ProductGroup::class);
    }

    // ── list ─────────────────────────────────────────────────────────────

    protected function listAction(): HtmlResponse
    {
        $request    = DI::getRequest();
        $fetch      = ListDefinition::isFetch($request);
        $tree       = $this->stockGroups()->tree();
        // The user's column choice («Spalten», table rule 7): «Einstandswert» and «Wert» start hidden.
        $definition = ColumnChoice::apply(StockListing::definition($tree->ids()));
        $state      = $definition->readRequest($request);
        $search     = StockListing::search($state, $tree);
        $total      = $this->stockJournal()->countStockList($search);
        $paging     = $state->paging($total);
        $rows       = $total === 0 ? [] : $this->stockJournal()->stockList($search, $paging->offset(), $paging->pageSize, ArticleService::currency());
        if (!$fetch) {
            $this->help->attach('Backend/StockController/list.help', self::STOCK_NS, [], 'Hilfe: Bestand', toolbar: true);
        }

        $response = $this->html([
            'rows'       => $rows,
            'paths'      => array_combine(array_map(static fn($r) => $r->variantId, $rows), array_map(static fn($r) => $tree->path($r->groupId), $rows)) ?: [],
            'definition' => $definition,
            'state'      => $state,
            'paging'     => $paging,
            'tree'       => $tree,
            'group'      => StockListing::groupOf($state),
            'actionBase' => $this->stockListBase(),
            'goLive'     => $this->stockGoLive()->pending(),   // «Lager in Betrieb nehmen» until nothing is missing (stage 4)
        ]);
        // The filters in the TOOLBAR (hc2, backend-screen.md §0); a fetch of the region wants the list alone.
        if (!$fetch) {
            $this->layoutManager->addPartials('toolbar', 'Backend/StockController', self::STOCK_NS, 'hc2');
            $this->layoutManager->addPartials('act', 'Backend/StockDocumentController', self::STOCK_NS, 'hc1');
        }

        return $response;
    }

    // ── the row's context menu ───────────────────────────────────────────

    /** The ⋮ of a row (core.js «context menu»): only `.be-menu` items. */
    protected function actionsAction(): HtmlResponse|FetchResponse
    {
        $id = (int) DI::getRequest()->getGetParameter('id');
        /** @var VariantRepository $variants */
        $variants = $this->em()->getRepository(Variant::class);
        $variant  = $id > 0 ? $variants->find($id) : null;
        if ($variant === null) {
            return $this->fetchError('Artikel nicht gefunden');
        }

        $response = $this->html([
            'variant'        => $variant,
            'movementsHref'  => StockLayout::MOVEMENTS_BASE . '/list?f_number=' . rawurlencode($variant->getNumber()),
            'articleHref'    => ArticleLayout::BASE . '/edit?id=' . (int) $variant->getProduct()->getId(),
            'receiptHref'    => StockLayout::DOCUMENT_BASE . '/add?kind=' . StockKind::RECEIPT . '&article=' . rawurlencode($variant->getNumber()),
            'correctionHref' => StockLayout::DOCUMENT_BASE . '/add?kind=' . StockKind::CORRECTION . '&article=' . rawurlencode($variant->getNumber()),
        ]);
        $this->layoutManager->addPartials('actions', 'Backend/StockController', self::STOCK_NS);

        return $response;
    }

    // ── «Bestand per Stichtag …» ─────────────────────────────────────────

    /**
     * The stock at the end of a day (P7b stage 6, board «Lager · 1» B7, board answers 2 and 8): GET
     * without `format` the window (the day, today by default, and the product group the list is
     * filtered by); `format=pdf|csv` the file as a download — computed on every call with TODAY's cost
     * price ({@see StockAtList}), nothing stored, nothing booked. A day that is none, one in the
     * future or an unknown group answers the form again with the error at its field.
     */
    protected function atDateAction(): HtmlResponse|BytesResponse
    {
        $request = DI::getRequest();
        $text    = static fn(string $key): string => is_string($v = $request->getGetParameter($key)) ? trim($v) : '';
        $format  = in_array($text('format'), ['pdf', 'csv'], true) ? $text('format') : '';
        $now     = new \DateTimeImmutable();
        $tree    = $this->stockGroups()->tree();
        $dayText = $text('date') !== '' || $format !== '' ? $text('date') : $now->format('Y-m-d');
        $group   = (int) $text('group');   // '' and 0 = all
        $errors  = [];

        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $dayText);
        if ($day === false || $day->format('Y-m-d') !== $dayText) {
            $errors['date'] = 'Ein Datum wählen.';
        } elseif ($dayText > $now->format('Y-m-d')) {
            $errors['date'] = 'Der Stichtag liegt in der Zukunft. Höchstens heute.';
        }
        if ($group !== 0 && $tree->find($group) === null) {
            $errors['group'] = 'Diese Warengruppe gibt es nicht mehr.';
            $group = 0;
        }

        if ($format !== '' && $errors === []) {
            $list = StockAtList::read($this->em(), $day, $group !== 0 ? $tree->subtreeIds($group) : null, $group !== 0 ? $tree->path($group) : '', ArticleService::currency(), $now);

            return $format === 'pdf'
                ? $this->bytes(StockAtPdf::render($list, $this->stockIssuer())->output(), $list->fileName('pdf'), 'application/pdf', inline: false)
                : $this->bytes(StockAtCsv::of($list), $list->fileName('csv'), 'text/csv; charset=utf-8', inline: false);
        }

        $this->help->attach('Backend/StockController/atDate.help', self::STOCK_NS, [], 'Hilfe: Bestand per Stichtag');
        $response = $this->html([
            'window'     => ListDefinition::isFetch($request),
            'date'       => $dayText,
            'today'      => $now->format('Y-m-d'),
            'group'      => $group,
            'groups'     => $tree->selectableNodes(keep: $group !== 0 ? $group : null),
            'errors'     => $format !== '' ? $errors : [],
            'actionBase' => $this->stockListBase(),
        ]);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials('atDate', 'Backend/StockController', self::STOCK_NS);

        return $response;
    }

    /** The company name in the PDF's head, '' without a mandator. */
    private function stockIssuer(): string
    {
        try {
            return (new CurrentMandator($this->em()))->find()?->getName() ?? '';
        } catch (MandatorUnavailableException) {
            return '';
        }
    }
}
