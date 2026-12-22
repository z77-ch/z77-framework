<?php
namespace Z77\Module\Article\Ui;

use Z77\Core\DI,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Module\Article\Entities\ProductGroup,
    Z77\Module\Article\Repositories\ProductGroupRepository,
    Z77\Module\Article\Stock\Entities\StockDocument,
    Z77\Module\Article\Stock\Entities\StockMovement,
    Z77\Module\Article\Stock\Repositories\StockMovementRepository,
    Z77\Module\Article\Stock\StockKind,
    Z77\Module\Article\Stock\StockMovementRow,
    Z77\Module\Article\Stock\StockSourceLink,
    Z77\Module\Article\Stock\StockSourceLinks,
    Z77\Module\Article\Stock\StocktakeService,
    Z77\Shared\Listing\ColumnChoice,
    Z77\Shared\Listing\ListDefinition
;

/**
 * Auftragswesen › Lager › Bewegungen (P7b stage 2, p7b-stock-plan.md §8 B2, board «Lager · 2» — owner
 * 2026-12-18) — the stock JOURNAL, read only, newest first. Mounted like Lager › Bestand
 * ({@see StockControllerTrait}); URL `/backend/order/stock-movement/…`, layout
 * {@see StockLayout::movements()}.
 *
 *   - `list` — a STANDARD LIST ({@see StockMovementListing}) of the movements of the articles that
 *     keep stock; a fetch region. The words of a SOURCE's movement — «Art» («Auftrag»), «Beleg»
 *     («Auftrag 1042») with the lock that opens its window, and the step in «Grund» («Termin →
 *     Geliefert») — come from the source's {@see StockSourceLink} (registry `stockSourceLinks`,
 *     module-order registers it — board answer 3); article never names the source. «Grund» shows
 *     the reversal reason («Rückbuchung: …») where a movement has one, else the step, muted.
 *     The toolbar (hc2): the filters «Art» and «Warengruppe», then the help.
 *
 * The action cell (hc1) is the picker «+ Lagerbewegung ▾», the same as on Bestand (board answer 4, stage 3). A
 * manual movement's document is the stock's own: «Lagerbeleg 57», its lock opens it
 * ({@see StockDocumentControllerTrait}). Reads only; no JavaScript of its own. The using class MUST provide (via its host base): `html()`, `em()`,
 * `$layoutManager`, `$help`.
 */
trait StockMovementControllerTrait
{
    private const MOVEMENT_NS = 'Z77\\Module\\Article';

    /** URL root of THIS mount. */
    protected function movementListBase(): string
    {
        return StockLayout::MOVEMENTS_BASE;
    }

    protected function listAction(): HtmlResponse
    {
        $request    = DI::getRequest();
        $fetch      = ListDefinition::isFetch($request);
        /** @var ProductGroupRepository $groups */
        $groups     = $this->em()->getRepository(ProductGroup::class);
        $tree       = $groups->tree();
        $links      = StockSourceLinks::fromModules(DI::getModuleManager());
        $kinds      = StockMovementListing::kindOptions($links);
        $definition = ColumnChoice::apply(StockMovementListing::definition($tree->ids(), $kinds));
        $state      = $definition->readRequest($request);
        $search     = StockMovementListing::search($state, $tree);
        /** @var StockMovementRepository $journal */
        $journal    = $this->em()->getRepository(StockMovement::class);
        $total      = $journal->countMovements($search);
        $paging     = $state->paging($total);
        $rows       = $total === 0 ? [] : $journal->movements($search, $paging->offset(), $paging->pageSize);
        if (!$fetch) {
            $this->help->attach('Backend/StockMovementController/list.help', self::MOVEMENT_NS, [], 'Hilfe: Bewegungen', toolbar: true);
        }

        $response = $this->html([
            'rows'       => $rows,
            'words'      => $this->movementWords($rows, $links),
            'definition' => $definition,
            'state'      => $state,
            'paging'     => $paging,
            // The toolbar's filters (the page only).
            'kinds'      => $kinds,
            'tree'       => $tree,
            'group'      => StockMovementListing::groupOf($state),
            'actionBase' => $this->movementListBase(),
        ]);
        if (!$fetch) {
            $this->layoutManager->addPartials('toolbar', 'Backend/StockMovementController', self::MOVEMENT_NS, 'hc2');
            $this->layoutManager->addPartials('act', 'Backend/StockDocumentController', self::MOVEMENT_NS, 'hc1');
        }

        return $response;
    }

    /**
     * Per row what its source-dependent cells say: «Art», «Beleg» (text + the window that opens it)
     * and the step. One question per source type for the page — never one per row.
     *
     * @param list<StockMovementRow> $rows
     * @param array<string, StockSourceLink> $links
     * @return array<int, array{kind: string, document: string, href: ?string, step: string}> movement id → words
     */
    private function movementWords(array $rows, array $links): array
    {
        $byType = [];
        foreach ($rows as $row) {
            if ($row->kind === StockKind::SOURCE) {
                $byType[$row->sourceType]['refs'][$row->sourceRef]    = true;
                $byType[$row->sourceType]['triggers'][$row->trigger] = true;
            }
        }
        $documents = [];
        $steps     = [];
        foreach ($byType as $type => $asked) {
            $link = $links[$type] ?? null;
            if ($link === null) {
                continue;
            }
            $documents[$type] = $link->documents($this->em(), array_map('strval', array_keys($asked['refs'])));
            $steps[$type]     = $link->steps($this->em(), array_map('strval', array_keys($asked['triggers'])));
        }

        $words = [];
        foreach ($rows as $row) {
            if ($row->kind === StocktakeService::SOURCE) {
                // A stocktake (stage 5): the lock opens its list; `effective_at` is its count time.
                $words[$row->id] = ['kind' => StockKind::label($row->kind), 'document' => 'Inventur ' . $row->sourceRef,
                    'href' => StockLayout::STOCKTAKE_BASE . '/edit?id=' . (int) $row->sourceRef, 'step' => 'Zählung ' . $row->effectiveAt->format('d.m.Y H:i')];
                continue;
            }
            if ($row->kind !== StockKind::SOURCE) {
                // A manual movement: its document is the stock's own.
                $manual          = $row->sourceType === StockDocument::SOURCE_TYPE;
                $words[$row->id] = [
                    'kind'     => StockKind::label($row->kind),
                    'document' => $manual ? 'Lagerbeleg ' . $row->sourceRef : '',
                    'href'     => $manual ? StockLayout::DOCUMENT_BASE . '/view?id=' . rawurlencode($row->sourceRef) : null,
                    'step'     => '',
                ];
                continue;
            }
            $document = $documents[$row->sourceType][$row->sourceRef] ?? null;
            $words[$row->id] = [
                'kind'     => isset($links[$row->sourceType]) ? $links[$row->sourceType]->kindLabel() : StockKind::SOURCE_FALLBACK,
                'document' => $document['label'] ?? ($row->sourceType . ' ' . $row->sourceRef),
                'href'     => $document['href'] ?? null,
                'step'     => $steps[$row->sourceType][$row->trigger] ?? $row->trigger,
            ];
        }

        return $words;
    }
}
