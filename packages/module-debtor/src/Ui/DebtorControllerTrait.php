<?php
namespace Z77\Module\Debtor\Ui;

use Z77\Core\DI,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Module\Debtor\Entities\Invoice,
    Z77\Module\Debtor\Repositories\InvoiceRepository,
    Z77\Module\Debtor\Repositories\OpenItemSearch,
    Z77\Module\Debtor\Services\DebtorCurrency,
    Z77\Shared\Listing\ColumnChoice,
    Z77\Shared\Listing\ListDefinition,
    Z77\Shared\Money\AmountFormat,
    Z77\Shared\Money\Money
;

/**
 * Debitoren — the OPEN-ITEM list (2026-10-07, owner: «analysiere das wdv-630
 * Debitoren-Anzeige … jetzt sind Stammdaten mit Einträgen vermischt, man
 * sieht keinen Betrag und Verfall»). Built after wdv-630's
 * `order/DebtorController::listAction`: one row per FINAL payable document
 * (invoice, fee) with what was invoiced, what settled it, what is open, the
 * invoice date, the due date and the customer number, the open total in the
 * header. The debtor MASTER DATA (profile, payment terms, dunning block,
 * account settings) lives on its own screen under Stammdaten › Auftragswesen ›
 * Debitoren ({@see DebtorProfileControllerTrait}).
 *
 * A STANDARD LIST (listing.md, {@see OpenItemListing}): the columns sort and
 * search in the database, 50 per page, the list a fetch region. Mounted by a
 * thin host controller in the backend (ADR-018 pattern). Host side: `use
 * DebtorControllerTrait` + a one-line layout config delegating to
 * {@see DebtorLayout::config()}.
 *
 * Three views (open — the default —, overdue, and LAST the settled ones «Bezahlt»; owner
 * 2026-12-08, table rule 6: settled never mixed with open — the former «Alle» is gone, an old
 * `?view=all` lands on «Offen») in the toolbar. The row
 * action leads the row (table rule 5c, owner 2026-12-08): an open document's
 * ⋮ (`actions`) offers «Beleg öffnen» and «Zahlung erfassen …», a settled
 * one's lock opens the document's mask — both as a window (ADR-047; read-only,
 * the row is final). The list itself writes nothing. No JavaScript of its own.
 * The using class MUST provide (via its host base): `html()`, `em()`,
 * `fetchError()`, `$layoutManager`.
 */
trait DebtorControllerTrait
{
    private const OPEN_ITEM_NS = 'Z77\\Module\\Debtor';

    /** The tabs in their order — «Bezahlt» LAST (table rule 6). */
    private const OPEN_ITEM_VIEWS = ['open' => 'Offen', 'overdue' => 'Überfällig', 'paid' => 'Bezahlt'];

    /** URL root of THIS mount — the list's own links are built from it. */
    protected function debtorListBase(): string
    {
        return '/backend/finance/debtor';
    }

    /** URL root of the document screen the rows open (the mask `edit`, payment). */
    protected function debtorDocumentBase(): string
    {
        return '/backend/finance/invoice';
    }

    protected function listAction(): HtmlResponse
    {
        $request    = DI::getRequest();
        $currency   = DebtorCurrency::base();
        // The tab «Bezahlt» has its own column set and default sort (owner 2026-12-09: no «offen»,
        // «Bezahlt am» newest first) — read from the raw request, the definition depends on it.
        $settled    = $request->getGetParameter('view') === OpenItemSearch::VIEW_PAID;
        // The user's column choice («Spalten», table rule 7) — ONE for every tab (Q4): the request
        // works with the chosen definition — a hidden column's head, cells, search and sort are gone together.
        $definition = ColumnChoice::apply(OpenItemListing::definition($currency, $settled));
        $state      = $definition->readRequest($request);
        $today      = new \DateTimeImmutable('today');
        $search     = OpenItemListing::search($state, $today);
        /** @var InvoiceRepository $invoices */
        $invoices = $this->em()->getRepository(Invoice::class);
        $totals   = $invoices->openItemTotals($search);
        $paging   = $state->paging($totals['count']);
        // The list's help (HELP-003): «Hilfe» at the right end of the toolbar — the page only; a
        // FETCH of the region carries none (it would land inside the region).
        if (!ListDefinition::isFetch($request)) {
            $this->help->attach('Backend/DebtorController/list.help', self::OPEN_ITEM_NS, [], 'Hilfe: Debitoren', toolbar: true);
        }

        $response = $this->html([
            'items'        => $totals['count'] === 0 ? [] : $invoices->openItems($search, $paging->offset(), $paging->pageSize),
            'definition'   => $definition,
            'state'        => $state,
            'paging'       => $paging,
            'today'        => $today,
            'openTotal'    => Money::fromDecimal($totals['open'], $currency),
            'overdueTotal' => Money::fromDecimal($totals['overdue'], $currency),
            'openCount'    => $totals['openCount'],
            'overdueCount' => $totals['overdueCount'],
            'views'        => self::OPEN_ITEM_VIEWS,
            'fmt'          => static fn(?Money $m) => AmountFormat::of($m),
            'actionBase'   => $this->debtorListBase(),
            'documentBase' => $this->debtorDocumentBase(),
        ]);
        // The fragment owns its header slot (financial.md, «fragment slots»): the view tabs act
        // on the list in the work area (ADR-033 rev. 2026-09-28). The action cell stays EMPTY —
        // the list writes nothing (ADR-033 rev. 2026-10-08, css-backend.md target table). A FETCH
        // (sort, page, search — core.js «fetch regions») wants the list alone.
        if (!ListDefinition::isFetch($request)) {
            $this->layoutManager->addPartials('toolbar', 'Backend/DebtorController', self::OPEN_ITEM_NS, 'hc2');
        }

        return $response;
    }

    /**
     * An open row's ⋮ (core.js «context menu», MENU-001): «Beleg öffnen» and, while something is
     * open, «Zahlung erfassen …» — each opens its window with the origin of the list region, so a
     * save reloads the list (ADR-047). Read fresh: a row paid meanwhile offers only «Beleg öffnen».
     * Only a FINAL payable document (invoice, fee) answers — `settlementFiguresOf()` leaves out a
     * draft, a credit note and an unknown id.
     */
    protected function actionsAction(): HtmlResponse|FetchResponse
    {
        $id = (int) DI::getRequest()->getGetParameter('id');
        /** @var InvoiceRepository $invoices */
        $invoices = $this->em()->getRepository(Invoice::class);
        $figures  = $invoices->settlementFiguresOf([$id])[$id] ?? null;
        $document = $figures === null ? null : $invoices->find($id);
        if (!$document instanceof Invoice) {
            return $this->fetchError('Beleg nicht gefunden');
        }
        $open = Money::fromDecimal($figures['gross'], $figures['currency'])
            ->subtract(Money::fromDecimal($figures['credited'], $figures['currency']))
            ->subtract(Money::fromDecimal($figures['allocated'], $figures['currency']));
        $response = $this->html([
            'document'     => $document,
            'payable'      => $open->isPositive(),
            'region'       => OpenItemListing::definition(DebtorCurrency::base())->region(),
            'documentBase' => $this->debtorDocumentBase(),
        ]);
        // Appended, not swapped: opened as a PAGE (no fetch header) the kernel answers 303 to the
        // list (MODAL-PAGE-001) — a menu is no page of its own.
        $this->layoutManager->addPartials('actions', 'Backend/DebtorController', self::OPEN_ITEM_NS);

        return $response;
    }
}
