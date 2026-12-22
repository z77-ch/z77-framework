<?php
namespace Z77\Module\Debtor\Ui;

use Z77\Core\DI,
    Z77\Core\Services\TemplateRenderer,
    Z77\Core\Http\WindowOrigin,
    Z77\Core\Http\Response\BytesResponse,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Http\Response\RedirectResponse,
    Z77\Module\Contact\Entities\Contact,
    Z77\Module\Contact\Services\AddressTypes,
    Z77\Module\Contact\Services\ContactService,
    Z77\Module\Contact\Ui\ContactForm,
    Z77\Module\Debtor\Entities\DebtorProfile,
    Z77\Module\Debtor\Entities\Invoice,
    Z77\Module\Debtor\Entities\InvoiceKind,
    Z77\Module\Debtor\Entities\LineType,
    Z77\Module\Debtor\Entities\Payment,
    Z77\Module\Debtor\Entities\PaymentTarget,
    Z77\Module\Debtor\Entities\PaymentTerms,
    Z77\Module\Debtor\Invoicing\Correction,
    Z77\Module\Debtor\Mail\InvoiceMails,
    Z77\Module\Debtor\Pdf\InvoiceArchive,
    Z77\Module\Debtor\Pdf\InvoiceArchiveException,
    Z77\Module\Debtor\Pdf\InvoicePdf,
    Z77\Module\Debtor\Repositories\InvoiceRepository,
    Z77\Module\Debtor\Repositories\InvoiceSearch,
    Z77\Module\Debtor\Services\DebtorCurrency,
    Z77\Module\Debtor\Services\DebtorException,
    Z77\Module\Debtor\Services\DunningService,
    Z77\Module\Debtor\Services\InvoiceConflictException,
    Z77\Module\Debtor\Services\InvoiceRefusedException,
    Z77\Module\Debtor\Services\InvoicingService,
    Z77\Module\Debtor\Services\LockConflict,
    Z77\Module\Debtor\Services\PaymentService,
    Z77\Module\Debtor\Services\SubjectLabelDefaults,
    Z77\Shared\Listing\ColumnChoice,
    Z77\Shared\Listing\ListDefinition,
    Z77\Module\Mandator\Services\LedgerAccountCheck,
    Z77\Module\Debtor\Accounting\AccountingGateways,
    Z77\Module\Debtor\Accounting\AccountingUnavailableException,
    Z77\Module\Vat\Entities\TaxCategory,
    Z77\Module\Vat\Entities\TaxCode,
    Z77\Module\Vat\Services\VatRates,
    Z77\Shared\Attributes\Csrf,
    Z77\Shared\Money\AmountFormat,
    Z77\Shared\Money\Money
;

/**
 * The document screens of the receivables side (P3 part 3, plan §6.2) —
 * mounted by a thin host controller in the backend (ADR-018 pattern, the
 * journal model). Host side: `use InvoiceControllerTrait` + a one-line layout
 * config delegating to {@see InvoiceLayout::config()}. In the navigation the
 * screen lives in the area «Auftragswesen» (ADR-050, owner 2026-09-30: order
 * processing is apart from the books); the URL group stays `finance`, like
 * the other debtor screens.
 *
 * What the screens can do, and deliberately cannot:
 *
 *   - `list` — the documents per VIEW (`?view=`): drafts in `invoicing` (no
 *     number yet — «Entwurf»), booked («Verbucht») invoices, credit notes;
 *     searchable per column in the database, sortable, paged
 *     ({@see InvoiceListing}, a standard list — listing.md: a fetch region,
 *     a state icon per row that opens the document as a window, ADR-047).
 *     In the `invoicing` view every row carries a checkbox with its
 *     `{id}:{version}` — «FAKTURIEREN …» (the booking print, «Buchungsdruck»
 *     until 2026-10-23 — ADR-054, owner decision O10; the routes keep their
 *     names `confirm-finalize` / `finalize` / `booking-result`: bookmarks,
 *     module-order's links and the harness name them, the user never reads
 *     them) (selection bar; in the mask of a draft for that one) →
 *     `confirm-finalize` lists the selection → `finalize` POSTs the pairs:
 *     `InvoicingService::issue()` draws the numbers, stamps and archives the
 *     PDFs and posts NOTHING (the Faktura-Journal posts later),
 *     the answer is a redirect to the result list `booking-result`; a document
 *     re-issued in between is refused by its version (DEBTOR-FINAL-001), a
 *     repeated submit lands on the same result list;
 *   - `booking-result?ids=` — the RESULT LIST of «Fakturieren» (step 3 of the mail
 *     plan, owner 2026-10-22; also module-order's): per document the PDF,
 *     `pdf-all` (one file), `zip`, `confirm-mail` + `mail` (one outbox mail
 *     per document with an address, ONE batch — `Mail\InvoiceMails`);
 *   - `pdf` — a draft's PREVIEW (watermarked, no number, no payment part,
 *     no side effect), an issued document's ARCHIVED PDF (`Pdf\InvoiceArchive`,
 *     the file «Fakturieren» stored — never re-rendered);
 *   - `edit` — THE mask of a document, entry and display in one (owner
 *     2026-10-21, the order window's model — the read view `detail` is gone):
 *     a DRAFT is the editor ({@see InvoiceForm}) with the draft's actions in
 *     the action row («Vorschau», «Entwurf löschen …», «Fakturieren …»);
 *     a FINAL document is the same template with
 *     `InvoicingService::editRefusal()` on top, the whole form in a disabled
 *     fieldset, no «Speichern», and the final actions («PDF», «Zahlung
 *     erfassen …» while open, «Gutschrift erstellen …»). Under the positions
 *     the facts block (`_facts`): the ledger reference linked to the journal
 *     entry (a window, when the bookkeeping is here), payments, open amount,
 *     dunning history, credit notes, the payment part and whether its QR-bill
 *     is printable (`Invoicing\QrBill`) — from the SNAPSHOT for a final document;
 *   - `detail` — a 303 to `edit` (bookmarks, external links);
 *   - `add` / `edit` — the draft editor: a new invoice
 *     → `invoice()`; a document in `invoicing` → `reinvoice()` with the
 *     VERSION the form was rendered from (hidden field). Active tax codes and
 *     active accounts only (the shared pickers of module-vat and
 *     module-mandator), the code a document already carries stays;
 *   - `credit-note` (`?of=`) — the credit note against a FINAL invoice,
 *     service dates and lines prefilled from it.
 *
 *   - `confirm-discard` / `discard` (`?id=`) — «Entwurf löschen …» of a DRAFT
 *     (owner 2026-10-13): the confirmation with the entity token, then
 *     `InvoicingService::discard()` — the draft is deleted, it had no number.
 *
 * NOT here: no delete, cancel
 * or edit of a final document anywhere (plan §1: the correction is a credit
 * note).
 *
 * Windows (ADR-047, addendum 2026-10-10): fetched, the mask (add / edit /
 * credit note), the payment form and the payment-delete confirmation are
 * WINDOW contents — the root declares mask + entity, the form carries
 * `_origin` back, the links inside stay in the window (`data-window-link`).
 * A save answers {@see invoiceWindowSaved()}: the document's mask into the
 * same window + `refresh-region` of the list it was opened from. Without the
 * script each of them is the page it always was (plain form, `#[Csrf]`,
 * redirect to the mask) — the fallback.
 *
 * No JavaScript of its own (Rule 7): plain forms (`#[Csrf]`, the
 * `csrf_token` field), «+ Zeile» and × are submits without the script. The using class MUST
 * provide (via its host base): `html()`, `redirect()`, `fetch()`, `em()`,
 * `$layoutManager`, `$messageService`, `$help`.
 */
trait InvoiceControllerTrait
{
    use CustomerPickerTrait;

    private const INVOICE_NS = 'Z77\\Module\\Debtor';

    /**
     * View → German tab label. The workflow reads «In Fakturierung» (a draft, preview only) →
     * «Fakturieren …» → «Fakturiert» (numbered, with the customer, in the Faktura-Journal) →
     * «Journal verbuchen» → «Verbucht» (ADR-054, owner 2026-10-23 — «Fakturiert» is back: issuing
     * and posting are two steps again).
     */
    private const INVOICE_VIEWS = [
        InvoiceSearch::VIEW_INVOICING => 'In Fakturierung',
        InvoiceSearch::VIEW_ISSUED    => 'Fakturiert',
        InvoiceSearch::VIEW_FINAL     => 'Verbucht',
        InvoiceSearch::VIEW_CREDIT    => 'Gutschriften',
        // The void documents (ADR-054 rule 4, step 4): kept with number, snapshot and PDF, hidden from the other tabs.
        InvoiceSearch::VIEW_REPLACED  => 'Ersetzt',
        InvoiceSearch::VIEW_DELETED   => 'Gelöscht',
    ];

    /** The state icon of a row — German title per state (the UI word for `final` is «verbucht», owner 2026-10-10). */
    private const INVOICE_STATE_LABELS = [
        'invoicing' => 'in Fakturierung: Entwurf ohne Nummer, Vorschau möglich, nichts verbucht',
        'issued'    => 'fakturiert: mit Nummer gedruckt, im Faktura-Journal, noch nicht verbucht',
        'final'     => 'verbucht: mit Nummer gedruckt, unveränderlich; Korrektur mit Gutschrift',
        'replaced'  => 'ersetzt: durch eine Rechnung mit neuer Nummer, nichts verbucht',
        'deleted'   => 'gelöscht: mit Nummer aufbewahrt, nichts verbucht',
    ];

    /** How many documents one «Fakturieren» takes — a batch screen's size, not a limit of the writer. */
    private const INVOICE_BATCH_MAX = 200;

    private const INVOICE_CONFLICT_MESSAGE = 'Das Dokument wurde inzwischen geändert. Bitte neu laden und erneut prüfen.';

    /** URL root of THIS mount — every link and form is built from it. */
    protected function invoiceListBase(): string
    {
        return '/backend/finance/invoice';
    }

    private function invoices(): InvoiceRepository
    {
        return $this->em()->getRepository(Invoice::class);
    }

    /** The one write path (ADR-040 decision 3); the session actor. A harness host overrides it with a named actor. */
    private function invoicingService(): InvoicingService
    {
        return new InvoicingService($this->em());
    }

    private function invoiceIsFetch(): bool
    {
        return ListDefinition::isFetch(DI::getRequest());
    }

    /**
     * The answer to a save inside a window (ADR-047, the journal's recipe): the document's
     * mask (`edit` — since 2026-10-21 the one screen of a document) into the window the save
     * came from, and — when the window was opened from a fetch region (the document list
     * `invoice-find-list`, the open-item list `debtor-find-list`) — that region reloads,
     * because a row in it changed. Other origins get the window only. The flash is pushed
     * BEFORE `fetch()`, which takes it along.
     */
    private function invoiceWindowSaved(int $id, string $origin, string $flash): FetchResponse
    {
        $this->messageService->pushFlash('success', $flash);
        $response = $this->fetch()->setStatus('success')
            ->addCommand('open-window', ['url' => $this->invoiceMaskUrl($id), 'replace' => true]);
        if (str_starts_with($origin, 'region:')) {
            $response->addCommand('refresh-region', ['name' => substr($origin, strlen('region:'))]);
        }

        return $response;
    }

    /**
     * A full page other than the list: the layout pins the body to
     * `listAction`, so the section is swapped for the page's own template.
     *
     * @param array<string, mixed> $context
     */
    private function invoicePage(string $template, array $context): HtmlResponse
    {
        $context += ['actionBase' => $this->invoiceListBase(), 'fmt' => static fn(?Money $m) => AmountFormat::of($m)];
        $response = $this->html($context);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials($template, 'Backend/InvoiceController', self::INVOICE_NS);

        return $response;
    }

    private function invoiceNotFound(): RedirectResponse
    {
        $this->messageService->pushFlashAfterRedirect('error', 'Dokument nicht gefunden');

        return $this->redirect($this->invoiceListBase() . '/list', 303);
    }

    /** The one screen of a document (owner 2026-10-21): every redirect and window answer lands here. */
    private function invoiceMaskUrl(int $id): string
    {
        return $this->invoiceListBase() . '/edit?id=' . $id;
    }

    /** Flash + redirect to the document's mask — the page answer to a refusal or a save. */
    private function invoiceToMask(int $id, string $type, string $message): RedirectResponse
    {
        $this->messageService->pushFlashAfterRedirect($type, $message);

        return $this->redirect($this->invoiceMaskUrl($id), 303);
    }

    // ── list ─────────────────────────────────────────────────────────────

    protected function listAction(): HtmlResponse
    {
        $request = DI::getRequest();
        // The invoicing view leads with the selection checkbox — the view is read once ahead of the definition.
        $selectable = !in_array($request->getGetParameter('view'), [InvoiceSearch::VIEW_ISSUED, InvoiceSearch::VIEW_FINAL, InvoiceSearch::VIEW_CREDIT, InvoiceSearch::VIEW_REPLACED, InvoiceSearch::VIEW_DELETED], true);
        // «Verbucht»: the booked documents say when, how much and through which payment target they were paid (owner 2026-11-19).
        $payments   = $request->getGetParameter('view') === InvoiceSearch::VIEW_FINAL;
        // The user's column choice («Spalten», table rule 7) — ONE for every view tab (Q4): the request
        // works with the chosen definition, a hidden column's head, cells, search and sort are gone together.
        $definition = ColumnChoice::apply(InvoiceListing::definition(DebtorCurrency::base(), $selectable, $payments));
        $state      = $definition->readRequest($request);
        $search     = InvoiceListing::search($state);
        $total      = $this->invoices()->countSearch($search);
        $paging     = $state->paging($total);
        $documents  = $total === 0 ? [] : $this->invoices()->search($search, $paging->offset(), $paging->pageSize);
        // The list's help (HELP-003): «Hilfe» at the right end of the toolbar — the page only; a
        // FETCH of the region carries none (it would land inside the region).
        if (!$this->invoiceIsFetch()) {
            $this->help->attach('Backend/InvoiceController/list.help', self::INVOICE_NS, [], 'Hilfe: Rechnungen', toolbar: true);
        }

        $pageIds  = $payments ? array_map(static fn(Invoice $d): int => (int) $d->getId(), $documents) : [];
        $response = $this->html([
            'documents'  => $documents,
            // Per page, one read each: the payment state (`PaymentStates`, the port order asks too) and the payment facts.
            'payments'      => $payments,
            'paymentStates' => $pageIds === [] ? [] : (new \Z77\Module\Debtor\Services\PaymentStates($this->em()))->of($pageIds),
            'paymentFacts'  => $pageIds === [] ? [] : $this->invoices()->paymentFactsOf($pageIds),
            'definition' => $definition,
            'state'      => $state,
            'paging'     => $paging,
            'views'     => self::INVOICE_VIEWS,
            'states'    => self::INVOICE_STATE_LABELS,
            'fmt'       => static fn(?Money $m) => AmountFormat::of($m),
            'actionBase' => $this->invoiceListBase(),
        ]);
        // The fragment owns its header slots (financial.md, «fragment slots»), ADR-033 rev.
        // 2026-10-08: «+ Rechnung» is the entry's most frequent action → action cell (hc1); the
        // view tabs → toolbar (hc2). «Fakturieren …» is bound to the row selection and stands
        // in the list's selection bar. A FETCH (sort, page, search — core.js «fetch regions»)
        // wants the list alone.
        if (!$this->invoiceIsFetch()) {
            $this->layoutManager->addPartials('act', 'Backend/InvoiceController', self::INVOICE_NS, 'hc1');
            $this->layoutManager->addPartials('toolbar', 'Backend/InvoiceController', self::INVOICE_NS, 'hc2');
        }

        return $response;
    }

    // ── detail ───────────────────────────────────────────────────────────

    /**
     * The former read view (P3 part 3 … 2026-10-21). The document has ONE screen now — the
     * mask of {@see editAction()}, which shows a final document read-only (owner 2026-10-21).
     * The route stays as a redirect for bookmarks, external links and the links other modules
     * still carry (module-order's «Belege»); a browser fetch follows it into the window.
     */
    protected function detailAction(): RedirectResponse
    {
        return $this->redirect($this->invoiceMaskUrl((int) DI::getRequest()->getGetParameter('id')), 303);
    }

    /**
     * The document as PDF, inline. A DRAFT renders as a PREVIEW (owner 2026-10-10): watermarked
     * «Vorschau», without a number and without the payment part — any number of times, without a
     * side effect; it changes with a re-issue. An ISSUED document is its ARCHIVED file (ADR-054
     * decision 25, owner 2026-10-23 — `InvoiceArchive::pdf()`, the file «Fakturieren» stored,
     * SHA-256 checked, never re-rendered); a missing or altered file goes back to the mask with
     * the German sentence (logged). A document posted before the journal renders from its
     * snapshot as it always did.
     */
    protected function pdfAction(): BytesResponse|RedirectResponse
    {
        $id       = (int) DI::getRequest()->getGetParameter('id');
        $document = $id ? $this->invoices()->withLines($id) : null;
        if ($document === null) {
            return $this->invoiceNotFound();
        }
        // `&revision=n` — an EARLIER archived version (ADR-054 decision 11: every revision stays as a file).
        $revision = (int) DI::getRequest()->getGetParameter('revision');
        $earlier  = $revision > 0 && $revision !== $document->getRevision();
        try {
            $bytes = $earlier ? $this->invoiceArchive()->pdfOfRevision($document, $revision) : $this->invoiceArchive()->pdf($document);
        } catch (InvoiceArchiveException $e) {
            return $this->invoiceToMask($id, 'error', $e->getMessage());
        }
        if ($bytes === null) {
            return $this->invoiceToMask($id, 'error', 'Version ' . $revision . ' von ' . $document->documentName() . ' ist nicht archiviert.');
        }
        $name = InvoicePdf::fileName($document);

        return $this->bytes($bytes, $earlier ? substr($name, 0, -4) . '-version-' . $revision . '.pdf' : $name, 'application/pdf');
    }

    /** The PDF archive of issued versions (ADR-054 decision 25). */
    private function invoiceArchive(): InvoiceArchive
    {
        return new InvoiceArchive($this->em());
    }

    // ── payment (P4 part 1) ──────────────────────────────────────────────

    /** The one write path for settlements; the session actor. A harness host overrides it with a named actor. */
    private function paymentService(): PaymentService
    {
        return new PaymentService($this->em());
    }

    /** The dunning history the mask's facts block shows; the session actor. A harness host overrides it with a named actor. */
    private function invoiceDunningService(): DunningService
    {
        return new DunningService($this->em());
    }

    /**
     * «Zahlung erfassen» (`?id=`) and «Zahlung ändern» (`?id=&payment=`) on
     * a FINAL invoice: a page form for the value date, the money and the
     * ledger account it went to, Skonto, Gebühren, Verlust («Rest als Verlust»), a
     * note. The POST goes to `PaymentService::record()` or — with the
     * entity token and the VERSION the form was rendered from —
     * `update()`: posted or amended at once, all or nothing — and back to
     * the document's mask (fetched: a window — the mask replaces it and the
     * list it came from reloads, {@see invoiceWindowSaved()}). A document
     * that is not settleable, or a payment that is not the document's, goes
     * back to the mask with the refusal.
     */
    #[Csrf]
    protected function paymentAction(): HtmlResponse|RedirectResponse|FetchResponse
    {
        $request  = DI::getRequest();
        $document = $this->settleableDocument();
        if (!$document instanceof Invoice) {
            return $document;
        }
        $payment = $this->paymentOf($document);
        if ($payment === false) {
            return $this->invoiceNotFound();
        }
        $form = new PaymentForm($document->getCurrency());
        $open = $this->invoicingService()->openAmount($document);
        if ($payment !== null) {
            $open = $open->add($payment->allocated());
        }
        if (!$request->isPost()) {
            $payment === null
                ? $form->startBlank(new \DateTimeImmutable('today'), $this->invoiceDefaultAccount($document))
                : $form->startFrom($payment);

            return $this->invoicePaymentPage($form, $document, $payment, $open);
        }
        $post = $request->getPostParameters();
        if ($payment !== null && !DI::getCsrfService()->validateEntityToken(trim((string) ($post['entity_csrf'] ?? '')), 'payment', (int) $payment->getId())) {
            return $this->invoiceToMask((int) $document->getId(), 'error', self::INVOICE_CONFLICT_MESSAGE);
        }
        $form->fromPost($post);
        $draft = $form->toDraft((int) $document->getId(), $open, $document->getPayment()->getTargetCode());
        if ($draft !== null) {
            try {
                if ($payment === null) {
                    $recorded = $this->paymentService()->record($draft);
                    $text     = 'Zahlung erfasst und verbucht: ' . AmountFormat::of($recorded->allocated()) . ' auf ' . $document->documentName();
                } else {
                    $recorded = $this->paymentService()->update((int) $payment->getId(), (int) ($post['version'] ?? 0), $draft);
                    $text     = 'Zahlung geändert und umgebucht: ' . AmountFormat::of($recorded->allocated()) . ' auf ' . $document->documentName();
                }
                if ($this->invoiceIsFetch()) {
                    return $this->invoiceWindowSaved((int) $document->getId(), WindowOrigin::of($request), $text);
                }

                return $this->invoiceToMask((int) $document->getId(), 'success', $text);
            } catch (DebtorException | \Z77\Module\Debtor\Accounting\AccountingRefusedException $e) {
                $form->addGeneralError($e->getMessage());
            } catch (\Doctrine\DBAL\Exception $e) {
                // A deadlock or lock wait (review 2026-10-13 H4): nothing was written — say so, never a 500.
                if (!LockConflict::is($e)) {
                    throw $e;
                }
                $form->addGeneralError(LockConflict::MESSAGE);
            }
        }

        return $this->invoicePaymentPage($form, $document, $payment, $open);
    }

    /**
     * «Zahlung löschen …» (`?id=&payment=`): the confirmation naming the postings that go —
     * fetched, the content of the payment window it is linked from (`data-window-link`), so
     * the delete answers into that window; else a page.
     */
    protected function confirmPaymentDeleteAction(): HtmlResponse|RedirectResponse
    {
        $document = $this->settleableDocument();
        if (!$document instanceof Invoice) {
            return $document;
        }
        $payment = $this->paymentOf($document);
        if ($payment === null || $payment === false) {
            return $this->invoiceNotFound();
        }

        return $this->invoicePage('confirmPaymentDelete', [
            'window'     => $this->invoiceIsFetch(),
            'origin'     => WindowOrigin::of(DI::getRequest()),
            'document'   => $document,
            'payment'    => $payment,
            'entityCsrf' => DI::getCsrfService()->generateEntityToken('payment', (int) $payment->getId()),
        ]);
    }

    /**
     * The delete itself (POST, `#[Csrf]`, entity token + version): `PaymentService::delete()`,
     * then back to the document's mask — fetched (from the window), the mask replaces the
     * window and the list it came from reloads; a refusal is the error flash, the window stays.
     */
    #[Csrf]
    protected function paymentDeleteAction(): RedirectResponse|FetchResponse
    {
        $request  = DI::getRequest();
        $document = $this->settleableDocument();
        if (!$document instanceof Invoice) {
            return $document;
        }
        $payment = $this->paymentOf($document);
        if ($payment === null || $payment === false) {
            return $this->invoiceNotFound();
        }
        $post = $request->getPostParameters();
        if (!$request->isPost() || !DI::getCsrfService()->validateEntityToken(trim((string) ($post['entity_csrf'] ?? '')), 'payment', (int) $payment->getId())) {
            return $this->invoiceToMask((int) $document->getId(), 'error', self::INVOICE_CONFLICT_MESSAGE);
        }
        try {
            $amount = $payment->allocated();
            $this->paymentService()->delete((int) $payment->getId(), (int) ($post['version'] ?? 0));
            $text = 'Zahlung gelöscht, Buchungen entfernt: ' . AmountFormat::of($amount) . ' wieder offen auf ' . $document->documentName();
            if ($this->invoiceIsFetch()) {
                return $this->invoiceWindowSaved((int) $document->getId(), WindowOrigin::of($request), $text);
            }
            $this->messageService->pushFlashAfterRedirect('success', $text);
        } catch (DebtorException | \Z77\Module\Debtor\Accounting\AccountingRefusedException | \Doctrine\DBAL\Exception $e) {
            // A lock conflict (deadlock, lock wait — review 2026-10-13 H4) is answered like a refusal; any other DBAL failure is rethrown.
            if ($e instanceof \Doctrine\DBAL\Exception && !LockConflict::is($e)) {
                throw $e;
            }
            $message = $e instanceof \Doctrine\DBAL\Exception ? LockConflict::MESSAGE : $e->getMessage();
            if ($this->invoiceIsFetch()) {
                $this->messageService->pushFlash('error', $message);

                return $this->fetch()->setStatus('error');
            }
            $this->messageService->pushFlashAfterRedirect('error', $message);
        }

        return $this->redirect($this->invoiceMaskUrl((int) $document->getId()), 303);
    }

    /** The document of `?id=` when it can be settled — else the redirect to send. */
    private function settleableDocument(): Invoice|RedirectResponse
    {
        $id       = (int) DI::getRequest()->getGetParameter('id');
        $document = $id ? $this->invoices()->withLines($id) : null;
        if ($document === null) {
            return $this->invoiceNotFound();
        }
        if (!$document->isPosted() || $document->isCreditNote()) {
            return $this->invoiceToMask((int) $document->getId(), 'error', $document->isCreditNote() ? 'Eine Gutschrift wird nicht bezahlt, sie reduziert eine Rechnung.' : ($document->isInJournal()
                ? $document->documentName() . ' steht im Faktura-Journal und ist noch nicht verbucht. Zahlungen erst nach «Journal verbuchen».'
                : $document->documentName() . ' ist noch in Fakturierung. Erst «Fakturieren …», dann das Faktura-Journal verbuchen.'));
        }

        return $document;
    }

    /** The payment of `?payment=` on $document: null without the parameter, false when unknown or another document's. */
    private function paymentOf(Invoice $document): Payment|null|false
    {
        $paymentId = (int) DI::getRequest()->getGetParameter('payment');
        if ($paymentId <= 0) {
            return null;
        }
        $payment = $this->paymentService()->find($paymentId);
        if ($payment === null || $payment->getAllocations() === [] || $payment->getAllocations()[0]->getInvoice()->getId() !== $document->getId()) {
            return false;
        }

        return $payment;
    }

    /** The account a new payment proposes: the document's payment target's, else the first active target's. */
    private function invoiceDefaultAccount(Invoice $document): string
    {
        $code = $document->getPayment()->getTargetCode() !== '' ? $document->getPayment()->getTargetCode() : $this->invoiceDefaultTarget();
        $target = $code !== '' ? $this->em()->getRepository(PaymentTarget::class)->findByCode($code) : null;

        return $target !== null ? trim($target->getAccountNumber()) : '';
    }

    private function invoicePaymentPage(PaymentForm $form, Invoice $document, ?Payment $payment, Money $open): HtmlResponse
    {
        // The form's help (ADR-048): in the window's title bar, as a page in the top bar; a section per field.
        $this->help->attach('Backend/InvoiceController/payment.help', self::INVOICE_NS, [], 'Hilfe: Zahlung');

        return $this->invoicePage('payment', [
            'window'      => $this->invoiceIsFetch(),
            'windowWidth' => '52rem',
            'origin'      => WindowOrigin::of(DI::getRequest()),
            'form'       => $form,
            'document'   => $document,
            'payment'    => $payment,
            'openAmount' => $open,
            'accounts'   => $this->invoicePaymentAccounts($form),
            'entityCsrf' => $payment === null ? '' : DI::getCsrfService()->generateEntityToken('payment', (int) $payment->getId()),
        ]);
    }

    /**
     * The accounts the payment window's datalist offers: every postable account WITHOUT the VAT
     * accounts the bookkeeping keeps to itself on the payment's day (the form's date, else today) —
     * from «Abrechnung ab» on they carry only the tax lines computed from the tax codes (ADR-042
     * addendum 2 of 2026-11-25, point 7). Asked through the port (`AccountingGateway::lockedVatAccounts()`),
     * debtor names no financial class. An offer only: the posting is judged by the bookkeeping.
     *
     * @return list<array{number: string, label: string}>
     */
    private function invoicePaymentAccounts(PaymentForm $form): array
    {
        $accounts = (new LedgerAccountCheck($this->em()))->postableAccounts();
        $date     = \DateTimeImmutable::createFromFormat('!Y-m-d', $form->value('date'));
        try {
            // A read only — nothing is stamped, so no actor is named (the session's is not needed here).
            $locked = AccountingGateways::fromConfig($this->em(), '')
                ->lockedVatAccounts($date !== false ? $date : new \DateTimeImmutable('today'));
        } catch (AccountingUnavailableException | \UnexpectedValueException) {
            return $accounts;   // no usable bookkeeping: the posting itself says so
        }
        $locked = array_fill_keys($locked, true);

        return array_values(array_filter($accounts, static fn(array $row): bool => !isset($locked[$row['number']])));
    }

    // ── add / edit / credit note ─────────────────────────────────────────

    /**
     * A new invoice: `?contact=` preselects the party (the link from the debtor list).
     * Fetched (the action cell's «+ Rechnung», `data-window-open`): a window; the save
     * answers {@see invoiceWindowSaved()} — the new document's mask in the same window.
     */
    #[Csrf]
    protected function addAction(): HtmlResponse|RedirectResponse|FetchResponse
    {
        $request = DI::getRequest();
        // With or without VAT: the mandator's flag (owner 2026-10-21) — the service's one rule, asked here to show it.
        $form    = new InvoiceForm(DebtorCurrency::base(), withVat: $this->invoicingService()->chargesVat());
        if (!$request->isPost()) {
            $contact = (int) $request->getGetParameter('contact');
            // The debtor carries the price mode (owner 2026-10-18) — a preset debtor's starts the invoice.
            $profile = $contact > 0 ? $this->em()->getRepository(DebtorProfile::class)->findByContact($contact) : null;
            $form->startBlank(new \DateTimeImmutable('today'), $contact > 0 ? $contact : null, $this->invoiceDefaultTarget(), $this->invoiceNewDebtorTerms($contact),
                $profile?->priceMode()->value ?? 'net',
                // The «Betreffname» (owner 2026-10-21): the debtor's, else the mandator's, else none.
                (new SubjectLabelDefaults($this->em()))->defaultFor($contact > 0 ? $contact : null));

            return $this->invoiceFormPage($form, null);
        }
        $post = $request->getPostParameters();
        $form->fromPost($post);
        if ($form->applyOp((string) ($post['op'] ?? ''))) {   // «+ Zeile» / × without the script
            return $this->invoiceFormPage($form, null);
        }
        $draft = $form->toDraft(VatRates::from($this->em()));
        // No document for a contact without a debtor profile (owner 2026-10-18): the picker asks
        // «Debitor anlegen» first; the re-check is InvoicingService's own (`no-debtor-profile`,
        // since 2026-10-19 the only one — it binds an import too), never opened silently.
        if ($draft !== null) {
            try {
                $document = $this->invoicingService()->invoice($draft);
                $text     = $document->documentName() . ' erstellt (in Fakturierung, noch ohne Nummer, nichts verbucht)';
                if ($this->invoiceIsFetch()) {
                    return $this->invoiceWindowSaved((int) $document->getId(), WindowOrigin::of($request), $text);
                }

                return $this->invoiceToMask((int) $document->getId(), 'success', $text);
            } catch (DebtorException $e) {
                $form->addGeneralError($e->getMessage());
            }
        }

        return $this->invoiceFormPage($form, null);
    }

    /**
     * THE mask of a document (`?id=`; owner 2026-10-21 — the list opens it directly, the read
     * view is gone): a DRAFT (`invoicing`, no number yet) is the editor, saved again with the
     * VERSION the form was rendered from; a FINAL document is the same mask read-only —
     * `InvoicingService::editRefusal()` on top, the form in a disabled fieldset, no «Speichern»
     * — and a POST on it is refused with that sentence, back to the mask (the server decides,
     * Rule 7). Fetched (the list's state icon, `data-window-open`; a link inside the window,
     * `data-window-link`): the window's content; the save answers {@see invoiceWindowSaved()}.
     */
    #[Csrf]
    protected function editAction(): HtmlResponse|RedirectResponse|FetchResponse
    {
        $request  = DI::getRequest();
        $id       = (int) $request->getGetParameter('id');
        $document = $id ? $this->invoices()->withLines($id) : null;
        if ($document === null) {
            return $this->invoiceNotFound();
        }
        $form    = $this->invoiceFormOf($document);
        $refusal = $this->invoicingService()->editRefusal($document);
        // An ISSUED document of the mask (ADR-054 decision 12, step 4): its save is a correction — a revision
        // or a replacement, named BEFORE it is written; an invoice may change its customer (owner decision O4).
        $issued  = $refusal === null && $document->isInJournal();
        if (!$request->isPost()) {
            $form->startFrom($document);
            if ($issued && !$document->isCreditNote()) {
                $form->withContact((int) $request->getGetParameter('contact'));   // the customer picker's page fallback
            }

            return $this->invoiceFormPage($form, $document, $document->getVersion());
        }
        if ($refusal !== null) {
            // A stale form posted after «Fakturieren», or a hand-made request: nothing is written.
            return $this->invoiceToMask($id, 'error', $refusal);
        }
        $post = $request->getPostParameters();
        if (!DI::getCsrfService()->validateEntityToken(trim((string) ($post['entity_csrf'] ?? '')), 'invoice', $id)) {
            return $this->invoiceToMask($id, 'error', 'Ungültiges Formular-Token. Bitte erneut versuchen.');
        }
        $version = (int) ($post['version'] ?? 0);   // what THIS form was rendered from, not what is stored now
        $form->fromPost($post, $document, partyFixed: !$issued);
        if ($form->applyOp((string) ($post['op'] ?? ''))) {   // «+ Zeile» / × without the script
            return $this->invoiceFormPage($form, $document, $version);
        }
        $draft = $form->toDraft(VatRates::from($this->em()));
        if ($draft !== null && $issued) {
            return $this->invoiceCorrect($document, $version, $draft, $form, $post);
        }
        if ($draft !== null) {
            try {
                $reissued = $this->invoicingService()->reinvoice($id, $version, $draft);
                $text     = $reissued->documentName() . ' gespeichert (noch ohne Nummer, nichts verbucht)';
                if ($this->invoiceIsFetch()) {
                    return $this->invoiceWindowSaved($id, WindowOrigin::of($request), $text);
                }

                return $this->invoiceToMask($id, 'success', $text);
            } catch (InvoiceConflictException) {
                return $this->invoiceToMask($id, 'error', self::INVOICE_CONFLICT_MESSAGE);
            } catch (DebtorException $e) {
                $form->addGeneralError($e->getMessage());
                // A refused unit of work may have replaced the EntityManager — the document is re-read, display only.
                $document = $this->invoices()->withLines($id) ?? $document;
            }
        }

        return $this->invoiceFormPage($form, $document, $version);
    }

    /**
     * The save of an ISSUED document's mask (ADR-054 decisions 8, 12; step 4): «Speichern» first asks the
     * server what the change IS (`InvoicingService::classify()`) and answers the same mask with the band
     * naming it — «neue Version mit gleicher Nummer» or «Ersatz mit neuer Nummer», the reasons — and one
     * button «… bestätigen» (`op=confirm`, `expect=<kind>`; the posted fields travel along: the form IS the
     * confirmation). The confirmation saves through `revise()`, which classifies AGAIN and refuses a kind
     * other than the one confirmed (`correction-changed` → the band anew, Rule 7). A change that changes
     * nothing writes nothing. A replacement answers the SUCCESSOR's mask (in the same window).
     *
     * @param array<string, mixed> $post
     */
    private function invoiceCorrect(Invoice $document, int $version, \Z77\Module\Debtor\Invoicing\InvoiceDraft $draft, InvoiceForm $form, array $post): HtmlResponse|RedirectResponse|FetchResponse
    {
        $id     = (int) $document->getId();
        $expect = in_array($post['expect'] ?? null, [Correction::REVISION, Correction::REPLACEMENT], true) ? (string) $post['expect'] : null;
        try {
            if (($post['op'] ?? '') !== 'confirm' || $expect === null) {
                $correction = $this->invoicingService()->classify($document, $draft);
                if ($correction->isNone()) {
                    return $this->invoiceCorrectionAnswer($id, 'info', 'Keine Änderung, nichts gespeichert. ' . $document->documentName() . ' bleibt, wie sie fakturiert wurde.');
                }

                return $this->invoiceFormPage($form, $document, $version, $correction);
            }
            $standing = $this->invoicingService()->revise($id, $version, $draft, $expect);
        } catch (InvoiceConflictException) {
            return $this->invoiceToMask($id, 'error', self::INVOICE_CONFLICT_MESSAGE);
        } catch (InvoiceRefusedException $e) {
            $form->addGeneralError($e->getMessage());
            $document   = $this->invoices()->withLines($id) ?? $document;
            $correction = null;
            if ($e->reason === InvoiceRefusedException::CORRECTION_CHANGED) {
                try {
                    $correction = $this->invoicingService()->classify($document, $draft);
                } catch (DebtorException) {
                    $correction = null;
                }
            }

            return $this->invoiceFormPage($form, $document, $version, $correction);
        } catch (DebtorException $e) {
            $form->addGeneralError($e->getMessage());

            return $this->invoiceFormPage($form, $this->invoices()->withLines($id) ?? $document, $version);
        } catch (\Doctrine\DBAL\Exception $e) {
            if (!LockConflict::is($e)) {
                throw $e;
            }
            $form->addGeneralError(LockConflict::MESSAGE);

            return $this->invoiceFormPage($form, $this->invoices()->withLines($id) ?? $document, $version);
        } catch (\RuntimeException $e) {
            // The archive could not write the new version's PDF (InvoiceArchive): everything rolled back.
            error_log('debtor correction: ' . get_class($e) . ': ' . $e->getMessage());
            $form->addGeneralError('Nichts gespeichert: das PDF-Archiv konnte nicht geschrieben werden (data/archive/debtor). Die Ursache steht im Fehlerprotokoll.');

            return $this->invoiceFormPage($form, $this->invoices()->withLines($id) ?? $document, $version);
        }
        $text = (int) $standing->getId() !== $id
            ? $standing->documentName() . ' ersetzt ' . $document->documentName() . ': neue Nummer, im Faktura-Journal, noch nicht verbucht. ' . $document->documentName() . ' steht unter «Ersetzt».'
            : $standing->documentName() . ' gespeichert: Version ' . $standing->getRevision() . ' (ID ' . $standing->getDocumentStamp() . '), die frühere Version bleibt archiviert. Im Faktura-Journal, noch nicht verbucht.';

        return $this->invoiceCorrectionAnswer((int) $standing->getId(), 'success', $text);
    }

    /** The answer after a correction: the standing document's mask — in the window (the list reloads) or as a page. */
    private function invoiceCorrectionAnswer(int $id, string $type, string $text): RedirectResponse|FetchResponse
    {
        if (!$this->invoiceIsFetch()) {
            return $this->invoiceToMask($id, $type, $text);
        }
        if ($type === 'success') {
            return $this->invoiceWindowSaved($id, WindowOrigin::of(DI::getRequest()), $text);
        }
        $this->messageService->pushFlash($type, $text);

        return $this->fetch()->setStatus('success')->addCommand('open-window', ['url' => $this->invoiceMaskUrl($id), 'replace' => true]);
    }

    // ── delete an issued document (ADR-054 decision 14, Q7; step 6) ──────

    /**
     * «Rechnung löschen …» (`?id=`) of an ISSUED manual document (in the Faktura-Journal, not posted):
     * GET the last look — party, number, amount — with a MANDATORY reason; POST (`#[Csrf]`, the entity
     * token and the VERSION shown) `InvoicingService::delete()`. The document is kept as «gelöscht» with
     * its number (the gap documentation, ADR-054 legal note 6). A draft is discarded instead, a posted one
     * corrected by a credit note, a sourced one deleted through its source (the order) — each answered
     * with the refusal on the mask. Fetched, the content of the document window it is linked from.
     */
    #[Csrf]
    protected function confirmDeleteAction(): HtmlResponse|RedirectResponse|FetchResponse
    {
        $request  = DI::getRequest();
        $id       = (int) $request->getGetParameter('id');
        $document = $id ? $this->invoices()->withLines($id) : null;
        if ($document === null) {
            return $this->invoiceNotFound();
        }
        $refusal = !$document->isInJournal()
            ? ($document->isDraft()
                ? $document->documentName() . ' ist ein Entwurf: «Entwurf löschen …».'
                : $document->documentName() . ' ist ' . $document->state()->label() . ' und wird nicht gelöscht' . ($document->isPosted() ? '. Eine Korrektur ist eine Gutschrift.' : '.'))
            : $this->invoicingService()->editRefusal($document);
        if ($refusal !== null) {
            return $this->invoiceToMask($id, 'error', $refusal);
        }
        $error  = '';
        $reason = '';
        if ($request->isPost()) {
            $post   = $request->getPostParameters();
            $reason = trim((string) ($post['reason'] ?? ''));
            if (!DI::getCsrfService()->validateEntityToken(trim((string) ($post['entity_csrf'] ?? '')), 'invoice', $id)) {
                return $this->invoiceToMask($id, 'error', self::INVOICE_CONFLICT_MESSAGE);
            }
            try {
                $deleted = $this->invoicingService()->delete($id, (int) ($post['version'] ?? 0), $reason);
                $text    = $deleted->documentName() . ' gelöscht. Sie bleibt mit ihrer Nummer und dem Grund unter «Gelöscht», nichts war verbucht.';
                if ($this->invoiceIsFetch()) {
                    return $this->invoiceWindowSaved($id, WindowOrigin::of($request), $text);
                }

                return $this->invoiceToMask($id, 'success', $text);
            } catch (InvoiceConflictException) {
                return $this->invoiceToMask($id, 'error', self::INVOICE_CONFLICT_MESSAGE);
            } catch (DebtorException $e) {
                $error = $e->getMessage();
            } catch (\Doctrine\DBAL\Exception $e) {
                if (!LockConflict::is($e)) {
                    throw $e;
                }
                $error = LockConflict::MESSAGE;
            }
            $document = $this->invoices()->withLines($id) ?? $document;
        }

        return $this->invoicePage('confirmDelete', [
            'window'     => $this->invoiceIsFetch(),
            'origin'     => WindowOrigin::of($request),
            'document'   => $document,
            'reason'     => $reason,
            'error'      => $error,
            'entityCsrf' => DI::getCsrfService()->generateEntityToken('invoice', $id),
        ]);
    }

    // ── discard a draft ──────────────────────────────────────────────────

    /**
     * «Entwurf löschen …» (`?id=`, owner 2026-10-13, review H3): the last look before a DRAFT
     * is deleted — party, date, amount; the entity token (`invoice:<id>`, fetch.md confirm-delete
     * pattern) and the VERSION shown travel with the one button. Fetched, the content of the
     * document window it is linked from (`data-window-link`); else a page. A booked document goes
     * back to its mask with the refusal — it is corrected by a credit note, never deleted.
     */
    protected function confirmDiscardAction(): HtmlResponse|RedirectResponse
    {
        $id       = (int) DI::getRequest()->getGetParameter('id');
        $document = $id ? $this->invoices()->withLines($id) : null;
        if ($document === null) {
            return $this->invoiceNotFound();
        }
        if (!$document->isDraft()) {
            return $this->invoiceToMask($id, 'error', $document->isInJournal()
                ? $document->documentName() . ' ist fakturiert (im Faktura-Journal) und hat ihre Nummer, sie wird nicht gelöscht.'
                : $document->documentName() . ' ist verbucht und bleibt. Eine Korrektur ist eine Gutschrift.');
        }

        return $this->invoicePage('confirmDiscard', [
            'window'     => $this->invoiceIsFetch(),
            'origin'     => WindowOrigin::of(DI::getRequest()),
            'document'   => $document,
            'entityCsrf' => DI::getCsrfService()->generateEntityToken('invoice', $id),
        ]);
    }

    /**
     * The delete itself (POST, `#[Csrf]`, entity token + version): `InvoicingService::discard()`.
     * Fetched (from the window): the window closes and the list it was opened from reloads; a
     * refusal or a conflict is the error flash and the window stays. As a page: back to the
     * list «In Fakturierung» (or to the document's mask on a refusal).
     */
    #[Csrf]
    protected function discardAction(): RedirectResponse|FetchResponse
    {
        $request = DI::getRequest();
        $id      = (int) $request->getGetParameter('id');
        $post    = $request->getPostParameters();
        $fetch   = $this->invoiceIsFetch();
        $refuse  = function (string $message) use ($fetch, $id): RedirectResponse|FetchResponse {
            if ($fetch) {
                $this->messageService->pushFlash('error', $message);

                return $this->fetch()->setStatus('error');
            }
            return $this->invoiceToMask($id, 'error', $message);
        };
        if ($id <= 0 || !$request->isPost() || !DI::getCsrfService()->validateEntityToken(trim((string) ($post['entity_csrf'] ?? '')), 'invoice', $id)) {
            return $refuse(self::INVOICE_CONFLICT_MESSAGE);
        }
        try {
            $name = $this->invoicingService()->discard($id, (int) ($post['version'] ?? 0));
        } catch (InvoiceConflictException) {
            return $refuse(self::INVOICE_CONFLICT_MESSAGE);
        } catch (DebtorException $e) {
            return $refuse($e->getMessage());
        } catch (\Doctrine\DBAL\Exception $e) {
            if (!LockConflict::is($e)) {
                throw $e;
            }

            return $refuse(LockConflict::MESSAGE);
        }
        $text = $name . ' gelöscht. Er hatte keine Nummer, nichts war verbucht';
        if ($fetch) {
            $this->messageService->pushFlash('success', $text);
            $response = $this->fetch()->setStatus('success')->addCommand('close-window');
            $origin   = WindowOrigin::of($request);
            if (str_starts_with($origin, 'region:')) {
                $response->addCommand('refresh-region', ['name' => substr($origin, strlen('region:'))]);
            }

            return $response;
        }
        $this->messageService->pushFlashAfterRedirect('success', $text);

        return $this->redirect($this->invoiceListBase() . '/list', 303);
    }

    /**
     * «Gutschrift erstellen» (`?of=`): against a FINAL invoice only (plan §6.2). Fetched
     * (from the invoice's window): the window's content; the save answers with the
     * NEW credit note's mask in that window ({@see invoiceWindowSaved()}).
     */
    #[Csrf]
    protected function creditNoteAction(): HtmlResponse|RedirectResponse|FetchResponse
    {
        $request = DI::getRequest();
        $ofId    = (int) $request->getGetParameter('of');
        $invoice = $ofId ? $this->invoices()->withLines($ofId) : null;
        if ($invoice === null || $invoice->isCreditNote()) {
            return $this->invoiceNotFound();
        }
        if (!$invoice->isPosted()) {
            return $this->invoiceToMask($ofId, 'error', InvoicingService::creditNoteRefusal($invoice));
        }
        // A credit note follows its invoice: with VAT exactly when the invoice carries it (chargesVat()).
        $form = new InvoiceForm(DebtorCurrency::base(), InvoiceKind::CreditNote, $invoice, $this->invoicingService()->chargesVat(InvoiceKind::CreditNote, $invoice));
        if (!$request->isPost()) {
            return $this->invoiceFormPage($form->startCreditNote(new \DateTimeImmutable('today')), null);
        }
        $post = $request->getPostParameters();
        $form->fromPost($post);
        if ($form->applyOp((string) ($post['op'] ?? ''))) {   // «+ Zeile» / × without the script
            return $this->invoiceFormPage($form, null);
        }
        $draft = $form->toDraft(VatRates::from($this->em()));
        if ($draft !== null) {
            try {
                $note = $this->invoicingService()->invoice($draft);
                $text = $note->documentName() . ' zu ' . $invoice->documentName() . ' erstellt (in Fakturierung, noch ohne Nummer, nichts verbucht)';
                if ($this->invoiceIsFetch()) {
                    return $this->invoiceWindowSaved((int) $note->getId(), WindowOrigin::of($request), $text);
                }

                return $this->invoiceToMask((int) $note->getId(), 'success', $text);
            } catch (DebtorException $e) {
                $form->addGeneralError($e->getMessage());
            }
        }

        return $this->invoiceFormPage($form, null);
    }

    /**
     * «+ Neuer Kontakt» of the customer picker (until 2026-10-19 also «+ Kontakt» beside the editor's customer; owner 2026-10-10, DEBTOR-CONTACT-001): a NEW contact
     * with its first address, without leaving the half-filled draft. The editor's link opens
     * it as a window of its own (`data-window-open`; origin = the editor's window). Fields and
     * save are module-contact's building block ({@see ContactForm}: the partials
     * `_contactFields` + `_addressFields`, `ContactService::save()` — no contact rule lives
     * here), the address REQUIRED (a document needs one). The save answers with two commands:
     * `replace-html` of the customer field IN THE EDITOR (`#invoice-contact`, scoped to the
     * origin — {@see CustomerPickerTrait::customerChosenAnswer()}, the picker's own answer) with the
     * new contact chosen — and `close-modal` for this window (the picker too, when it was opened there);
     * nothing else of the draft is touched. Since 2026-10-18 (owner: no document for a contact
     * without a debtor profile) the save answers «Debitor anlegen» in this window first
     * ({@see CustomerPickerTrait::customerDebtorPage()}) — only the created debtor fills the
     * editor. Without the script: the same dialog as a page, then a new invoice with the
     * contact preselected.
     */
    #[Csrf]
    protected function newContactAction(): HtmlResponse|RedirectResponse|FetchResponse
    {
        $request = DI::getRequest();
        $form    = new ContactForm(addressRequired: true);
        if ($request->isPost()) {
            $form->fromPost($request->getPostParameters());
            if ($form->save(new ContactService($this->em()))) {
                // The new contact becomes the customer only as a DEBTOR (owner 2026-10-18): «Debitor anlegen» follows.
                $contact = $form->contact;
                $text    = 'Kontakt «' . $contact->displayName() . '» erfasst. Jetzt als Debitor anlegen';
                if (!$this->invoiceIsFetch()) {
                    $this->messageService->pushFlashAfterRedirect('success', $text);

                    return $this->redirect($this->invoiceListBase() . '/customer-debtor?' . http_build_query(['contact' => $contact->getId(), 'back' => $this->invoiceListBase() . '/add']), 303);
                }
                $this->messageService->pushFlash('success', $text);

                return $this->customerDebtorPage($contact, WindowOrigin::of($request), $this->invoiceListBase() . '/add');
            }
        }

        return $this->invoicePage('newContact', [
            'window' => $this->invoiceIsFetch(),
            'origin' => WindowOrigin::of($request),
            'failed' => $form->hasErrors(),
        ] + $form->vars(AddressTypes::from($this->em())));
    }

    /** The picker lives at the editor's root ({@see CustomerPickerTrait}). */
    protected function customerPickBase(): string
    {
        return $this->invoiceListBase();
    }

    /** The head's ids: `#invoice-customer-title`, `#invoice-terms`, `#invoice-debtor-edit` (the shared head, {@see CustomerPickerTrait}). */
    protected function customerHeadPrefix(): string
    {
        return 'invoice';
    }

    /** After a choice the card «Rechnung» shows THAT customer's invoice address (owner 2026-10-19). */
    protected function customerChosenCommands(FetchResponse $response, Contact $contact, string $origin): void
    {
        $response->addCommand('replace-html', ['target' => '#invoice-bill-address', 'html' => $this->invoiceBillAddress((string) $contact->getId()), 'origin' => $origin]);
    }

    /**
     * The card «Rechnung» (`_billAddress`): the address the save takes — `InvoicingService::
     * invoiceAddressOf()`, the contact's invoice / main / first address AS IT IS NOW (a draft has
     * no address choice of its own; every save takes it again). Read-only. A FINAL document
     * shows its SNAPSHOT instead (the address it was issued with — a booked document is never
     * resolved again; the contact may have been renamed since).
     */
    private function invoiceBillAddress(string $contactId, ?Invoice $final = null): string
    {
        if ($final !== null && !$final->isDraft()) {
            return (new TemplateRenderer(self::INVOICE_NS))->partial('Backend/InvoiceController/_billAddress', ['chosen' => true, 'lines' => $final->getAddress()->lines(), 'contact' => $final->getAddress()->contactLine()]);
        }
        $contact = ctype_digit($contactId) && (int) $contactId > 0 ? $this->em()->getRepository(Contact::class)->find((int) $contactId) : null;
        $address = $contact !== null ? $this->invoicingService()->invoiceAddressOf($contact) : null;

        return (new TemplateRenderer(self::INVOICE_NS))->partial('Backend/InvoiceController/_billAddress', [
            'chosen'  => $contact !== null,
            'lines'   => $address?->lines() ?? [],
            'contact' => $address?->contactLine() ?? '',
        ]);
    }

    /**
     * The form of an existing document, empty — the edit mask fills it ({@see InvoiceForm::startFrom()}).
     * A fee is never a draft (the dunning run books it at once): its mask shows what it carries, with VAT
     * when it took the dunned invoice's code (DEBTOR-FEE-VAT-001), a reference the fee itself does not hold.
     */
    private function invoiceFormOf(Invoice $document): InvoiceForm
    {
        $kind = $document->kind();

        return new InvoiceForm(DebtorCurrency::base(), $kind, $document->getCreditNoteOf(), $kind === InvoiceKind::Fee ? $document->carriesVat() : $this->invoicingService()->chargesVat($kind, $document->getCreditNoteOf()));
    }

    /**
     * The document window's help (ADR-048) as the mask attaches it — and its «Per E-Mail …»
     * confirmation, which has none of its own, inherits it (HELP-INHERIT-001).
     *
     * @return array{path: string, nameSpace: string, context: array, title: string}
     */
    private static function invoiceFormHelp(InvoiceForm $form, ?Invoice $document, ?string $refusal): array
    {
        return [
            'path'      => 'Backend/InvoiceController/form.help',
            'nameSpace' => self::INVOICE_NS,
            'context'   => ['form' => $form, 'document' => $document, 'editRefusal' => $refusal],
            'title'     => 'Hilfe: ' . ($form->kind === InvoiceKind::CreditNote ? 'Gutschrift' : 'Rechnung'),
        ];
    }

    /**
     * The booking result list's help (ADR-048) — and its «Alle per E-Mail senden …» / «Erneut
     * senden …» confirmation, which has none of its own, inherits it (HELP-INHERIT-001).
     *
     * @return array{path: string, nameSpace: string, context: array, title: string}
     */
    private static function invoiceResultHelp(): array
    {
        return ['path' => 'Backend/InvoiceController/bookingResult.help', 'nameSpace' => self::INVOICE_NS, 'context' => [], 'title' => 'Hilfe: Fakturiert'];
    }

    /**
     * The mask: the form with its pickers — the customer field (a new
     * invoice, {@see CustomerPicker}), the active payment terms and targets (+ the ones the document
     * carries), the tax codes (active + kept, module-vat's shared list) and
     * the postable accounts (module-mandator's shared datalist). An EXISTING
     * document adds its refusal (null = editable) and the facts block's data
     * (`_facts`: the bill «Fakturieren» will print, payments, open amount,
     * dunning history, credit notes). The help (ADR-048) carries the rules the
     * form does not spell out.
     */
    private function invoiceFormPage(InvoiceForm $form, ?Invoice $document, ?int $version = null, ?Correction $correction = null): HtmlResponse
    {
        $targets = array_values(array_filter($this->em()->getRepository(PaymentTarget::class)->allInOrder(), fn(PaymentTarget $t) => $t->isActive() || $t->getCode() === $form->header('target')));
        $refusal = $document !== null ? $this->invoicingService()->editRefusal($document) : null;
        $this->help->attach(...self::invoiceFormHelp($form, $document, $refusal));
        $isInvoice = $document !== null && !$document->isCreditNote();
        $facts     = $document === null ? [] : [
            // What «Fakturieren» WILL print (owner 2026-10-13, review H5) — for a draft the payment part taken again.
            'bill'        => $this->invoicingService()->bookingBill($document),
            'creditNotes' => $isInvoice ? $this->invoices()->creditNotesOf($document) : [],
            'openAmount'  => $isInvoice && $document->isPosted() ? $this->invoicingService()->openAmount($document) : null,
            'allocations' => $isInvoice && $document->isPosted() ? $this->paymentService()->allocationsOf($document) : [],
            'notices'     => $isInvoice && $document->isPosted() ? $this->invoiceDunningService()->noticesOf($document) : [],
            'ledgerKnown' => (new LedgerAccountCheck($this->em()))->available(),
            // «per E-Mail an … gesendet am …» (step 3 of the mail plan): the outbox rows of `invoice:<id>`, read-only.
            'deliveries'  => !$document->isDraft() ? ($this->invoiceMails()->deliveries([(int) $document->getId()])[(int) $document->getId()] ?? []) : [],
            'states'      => self::INVOICE_STATE_LABELS,
            // The Faktura-Journal's corrections (ADR-054, step 4): the archived versions, whom it replaced.
            'revisions'   => !$document->isDraft() ? $this->invoiceArchive()->revisionsOf($document) : [],
            'predecessor' => !$document->isDraft() ? $this->invoices()->predecessorOf($document) : null,
        ];
        // An issued INVOICE of the mask may change its customer (owner decision O4 — that is a replacement).
        $customerChange = $document !== null && $refusal === null && $document->isInJournal() && !$document->isCreditNote();

        return $this->invoicePage('form', $facts + [
            'window'      => $this->invoiceIsFetch(),
            // The order window's width (owner 2026-10-19: the editor takes its head) — wide enough for
            // the nine-column line row, the window must not scroll sideways.
            'windowWidth' => '78rem',
            'origin'      => WindowOrigin::of(DI::getRequest()),
            'form'       => $form,
            'document'   => $document,
            // null = editable; a final document's sentence — the mask is read-only then (owner 2026-10-21).
            'editRefusal' => $refusal,
            // A draft / an issued document with a tax code dated into a SETTLED VAT period: «Fakturieren» and
            // «Journal verbuchen» refuse it — the band says so before (ADR-042 addendum 2026-11-24, point 3).
            'dateWarning' => $document !== null ? $this->invoicingService()->dateWarning($document) : null,
            'version'    => $version,
            'entityCsrf' => $document === null ? '' : DI::getCsrfService()->generateEntityToken('invoice', (int) $document->getId()),
            // The hash of the state the window was LOADED with, handed back through a POST that
            // re-renders without saving («+ Zeile» or × without the script, errors) — core.js «dirty forms».
            'dirtyBase'  => preg_match('/^[0-9a-f]{8}$/', (string) (DI::getRequest()->getPostParameters()['_dirty_base'] ?? '')) === 1 ? (string) DI::getRequest()->getPostParameters()['_dirty_base'] : '',
            // The customer of a NEW invoice: the field with «Kunde wählen …» (CustomerPicker, owner 2026-10-15) — a contact
            // without a profile is made a debtor first («Debitor anlegen», owner 2026-10-18). The number is in the title.
            'customerField' => ($document === null && $form->creditNoteOf === null) || $customerChange
                ? CustomerPicker::fieldHtml($this->em(), $form->header('contact'), $this->invoiceListBase() . '/customer-pick', $this->invoiceListBase() . ($document === null ? '/add' : '/edit?id=' . $document->getId()), $form->error('contact') !== '', showNumber: false)
                : '',
            'customerChange' => $customerChange,
            // The band of an issued document's save (step 4): what the change IS, with its confirmation — null otherwise.
            'correction'     => $correction,
            'correctionWord' => $correction !== null ? InvoicingService::correctionWord($correction) : '',
            // The head shared with the order window (CustomerPickerTrait, owner 2026-10-19): the block title
            // «Kunde 20417» + phone, the terms select («wie beim Debitor — …»), «Debitor anpassen».
            'customerTitle' => $this->customerTitleHtml($form->header('contact')),
            'termsSelect'   => $this->customerTermsHtml($form->header('terms'), $form->header('contact'), $form->error('terms') !== ''),
            'debtorEdit'    => $this->customerDebtorEditHtml($form->header('contact')),
            // A final document: the snapshot's address, not the contact's of today (the snapshot rule).
            'billAddress'   => $this->invoiceBillAddress($form->header('contact'), $document),
            // «Betreffname» before «Betreff» (owner 2026-10-21): the labels in use + the defaults; a NEW
            // invoice's field follows a customer choice while untouched (data-prefill, CustomerPickerTrait).
            'subjectLabels'      => (new SubjectLabelDefaults($this->em()))->suggestions(),
            'subjectLabelPrefill' => $document === null && $form->creditNoteOf === null,
            'targets'    => $targets,
            'taxCodes'   => $taxCodes = $this->invoiceTaxCodes($form),
            // Each code's RATE on the service date (else the invoice date) as `data-rate` and its history for
            // core.js «dated rates» — «Preise» converts the typed prices with them (core.js «price mode», owner 2026-10-19).
            'taxRates'     => VatRates::from($this->em())->shownRates($taxCodes, $this->invoiceRateDate($form)),
            'rateSchedule' => VatRates::from($this->em())->schedule($taxCodes),
            'accounts'   => $this->invoiceLineAccounts($form),
        ]);
    }

    /**
     * The codes the line select offers: the OUTPUT codes only — normal, reduced, special rate,
     * zero-rated and exempt. An input code, a reverse-charge code and an input-tax correction
     * (VE / VK / VN — `selectable()` leaves those out already) belong to an expense, never on a
     * document to a customer (owner 2026-11-25). A code the document already carries stays offered
     * (the reference rule of `selectable()`), so an old document still shows what it was written with.
     *
     * @return list<TaxCode>
     */
    private function invoiceTaxCodes(InvoiceForm $form): array
    {
        $kept = array_fill_keys(array_map(static fn(string $c) => TaxCode::normalizeCode($c), $form->keptCodes()), true);

        return array_values(array_filter(
            $this->em()->getRepository(TaxCode::class)->selectable($form->keptCodes()),
            static fn(TaxCode $code): bool => isset($kept[$code->getCode()])
                || in_array($code->category(), [TaxCategory::Standard, TaxCategory::Reduced, TaxCategory::Special, TaxCategory::Zero, TaxCategory::Exempt], true)
        ));
    }

    /** The day the rows' VAT rates are shown for: the service date, else the invoice date, else today (ADR-041 decision 4). */
    private function invoiceRateDate(InvoiceForm $form): \DateTimeImmutable
    {
        return InvoiceForm::parseDate($form->header('service_from'))
            ?? InvoiceForm::parseDate($form->header('invoice_date'))
            ?? new \DateTimeImmutable('today');
    }

    /**
     * The accounts the line datalist offers. An invoice line: the revenue accounts
     * flagged «auf Belegen wählbar» (owner 2026-10-10 / 2026-10-12) — the service
     * refuses any other. A credit note mirrors its invoice (owner 2026-10-13), the
     * service checks its lines for the type only: the same list PLUS the revenue
     * accounts the corrected invoice's lines carry (not its rounding line), though
     * switched off since — in chart order. Not every revenue account: the flag
     * still steers the choice.
     *
     * @return list<array{number: string, label: string}>
     */
    private function invoiceLineAccounts(InvoiceForm $form): array
    {
        $check    = new LedgerAccountCheck($this->em());
        $accounts = $check->documentAccounts();
        if ($form->creditNoteOf === null) {
            return $accounts;
        }
        $offered  = array_fill_keys(array_column($accounts, 'number'), true);
        $mirrored = [];
        foreach ($form->creditNoteOf->getLines() as $line) {
            $number = $line->type() === LineType::Rounding ? null : $line->getRevenueAccount();
            if ($number !== null && !isset($offered[$number]) && $check->hasType($number, LedgerAccountCheck::TYPE_REVENUE) === true) {
                $mirrored[$number] = true;
            }
        }
        if ($mirrored === []) {
            return $accounts;
        }

        return array_values(array_filter($check->postableAccounts(), static fn(array $row): bool => isset($offered[$row['number']]) || isset($mirrored[$row['number']])));
    }

    /** The target a new invoice starts with: the first ACTIVE one in list order — a preselection the user sees and may change, never an implicit default of the service. */
    private function invoiceDefaultTarget(): string
    {
        foreach ($this->em()->getRepository(PaymentTarget::class)->allInOrder() as $target) {
            if ($target->isActive()) {
                return $target->getCode();
            }
        }

        return '';
    }

    /**
     * The terms preselected for `?contact=` when that contact is NOT a debtor yet: the default
     * terms (owner 2026-10-12) — what the profile opened with the draft gets as well. '' = «wie
     * beim Debitor»: the contact is a debtor (its profile's terms apply), none is named, or no
     * active default is marked (then terms must be chosen, the service says so).
     */
    private function invoiceNewDebtorTerms(int $contactId): string
    {
        if ($contactId < 1 || $this->em()->getRepository(DebtorProfile::class)->findByContact($contactId) !== null) {
            return '';
        }

        return $this->em()->getRepository(PaymentTerms::class)->defaultForNewDebtor()?->getCode() ?? '';
    }

    // ── «Fakturieren» (the routes keep `confirm-finalize` / `finalize`) ──────

    /**
     * «Fakturieren …» (ADR-054, owner decision O10 of 2026-10-23 — «Buchungsdruck …» since
     * 2026-10-10, before that day «Verbuchen …», until then «Definitiv stellen …»; the routes
     * keep `confirm-finalize` / `finalize`): the selection
     * of the list or the one draft of its mask (`doc[]` = `{id}:{version}`, the version each
     * row SHOWED) listed for a last look — party, date, amount; no number yet — with one
     * button that posts the same pairs ({@see finalizeAction()}, the result list after it).
     */
    protected function confirmFinalizeAction(): HtmlResponse|RedirectResponse
    {
        $pairs = self::invoicePairs(DI::getRequest()->getGetParameter('doc'));
        if ($pairs === []) {
            $this->messageService->pushFlashAfterRedirect('error', 'Keine Rechnung ausgewählt. In der Liste «In Fakturierung» ankreuzen.');

            return $this->redirect($this->invoiceListBase() . '/list', 303);
        }
        $documents = [];
        $stale     = [];
        foreach ($pairs as $pair) {
            $document = $this->invoices()->find($pair['id']);
            if ($document === null || !$document->isDraft() || $document->getVersion() !== $pair['version']) {
                $stale[] = $pair['id'];
                continue;
            }
            $documents[] = $document;
        }

        return $this->invoicePage('confirmFinalize', [
            'documents' => $documents,
            'pairs'     => $pairs,
            'stale'     => $stale,
            'total'     => array_reduce($documents, fn(?Money $sum, Invoice $d) => $sum === null ? $d->getGrossTotal() : $sum->add($d->getGrossTotal()), null),
        ]);
    }

    /**
     * «Fakturieren» — the POST of the confirmation (`#[Csrf]`; owner 2026-10-10: «a printed invoice
     * with a number IS a document»): the pairs to `InvoicingService::issue()` — the numbers drawn,
     * the stamps set and the PDFs archived in ONE unit of work, all or nothing; NOTHING is posted
     * (ADR-054: the documents enter the Faktura-Journal) — and the answer is a 303 to the RESULT LIST of exactly these documents
     * ({@see bookingResultAction()}, step 3 of the mail plan, owner 2026-10-22: the PDF per document, all as
     * one PDF, ZIP, by e-mail). Until that day the answer was the combined PDF in a new tab.
     *
     * IDEMPOTENT for a repeated submit (a double click, a reload): when every document of the
     * selection is ISSUED at exactly the version it showed + 1 — the version this issue left — the
     * same result list is answered and nothing is issued again. Anything else stale (edited since,
     * discarded, issued by another batch) and every refusal — the service's, or
     * the database's (a deadlock, a lock timeout: a DBAL exception, review 2026-10-13) — answers a
     * German message PAGE; nothing was issued.
     */
    #[Csrf]
    protected function finalizeAction(): HtmlResponse|RedirectResponse
    {
        $request = DI::getRequest();
        $pairs   = $request->isPost() ? self::invoicePairs($request->getPostParameters()['doc'] ?? null) : [];
        if ($pairs === []) {
            return $this->redirect($this->invoiceListBase() . '/list', 303);
        }
        $booked = $this->invoiceBookedBy($pairs);
        if ($booked !== null) {
            return $this->redirect($this->invoiceResultUrl($booked), 303);   // the same selection again: the same result list, nothing issued again
        }
        try {
            $done = $this->invoicingService()->issue($pairs);
        } catch (InvoiceConflictException) {
            return $this->invoiceBookingRefused('Ein Entwurf der Auswahl wurde inzwischen bearbeitet oder gelöscht. Nichts wurde fakturiert. Liste neu laden und die Auswahl prüfen.', $pairs);
        } catch (DebtorException $e) {
            return $this->invoiceBookingRefused('Nichts wurde fakturiert: ' . $e->getMessage(), $pairs);
        } catch (\Doctrine\DBAL\Exception $e) {
            // The database refused the unit of work (a deadlock against a payment, a lock wait timeout, a unique
            // index at commit): everything rolled back. Answered as the refusal page in the new tab, never a 500
            // (review 2026-10-13); the cause goes to the log, the user may simply try again.
            error_log('debtor issue («Fakturieren»): ' . get_class($e) . ': ' . $e->getMessage());

            return $this->invoiceBookingRefused(LockConflict::is($e)
                ? 'Nichts wurde fakturiert: ' . LockConflict::MESSAGE
                : 'Nichts wurde fakturiert: die Datenbank hat das Fakturieren abgelehnt. Liste neu laden und nochmals versuchen; bleibt es dabei, steht die Ursache im Fehlerprotokoll.', $pairs);
        } catch (\RuntimeException $e) {
            // The archive could not write a PDF (InvoiceArchive): everything rolled back, nothing issued.
            error_log('debtor issue («Fakturieren»): ' . get_class($e) . ': ' . $e->getMessage());

            return $this->invoiceBookingRefused('Nichts wurde fakturiert: das PDF-Archiv konnte nicht geschrieben werden (data/archive/debtor). Die Ursache steht im Fehlerprotokoll.', $pairs);
        }
        $names = implode(', ', array_map(fn(Invoice $d) => $d->documentName(), $done));
        $this->messageService->pushFlashAfterRedirect('success', (count($done) === 1 ? $names . ' fakturiert' : count($done) . ' Dokumente fakturiert: ' . $names) . ', im Faktura-Journal, noch nicht verbucht');

        return $this->redirect($this->invoiceResultUrl(array_map(fn(Invoice $d) => (int) $d->getId(), $done)), 303);
    }

    // ── the result of «Fakturieren» (step 3 of the mail plan, owner 2026-10-22) ──
    //
    // After a successful «Fakturieren» — of drafts here, of orders in module-order — the browser
    // lands on ONE result list of exactly the documents just issued: number, customer, total, the
    // billing e-mail of the document's snapshot; per row the PDF; for all of them «Alle als ein PDF»,
    // «Alle als ZIP» and «Alle per E-Mail senden …». The run is carried by the URL (`?ids=` — the
    // document ids, comma-separated), never by the session: the page can be reloaded, bookmarked
    // and sent on; closed, the list «Fakturiert» (or the Faktura-Journal) is the way back. Every action
    // re-reads the ids and shows only ISSUED documents (issued or posted — a draft id, a gone id is
    // left out; the PDFs are the archived files) — the URL selects, the server
    // decides (Rule 7). `back` (optional) is a local backend path the caller came from (module-order
    // passes its «Fakturiert» list); anything else is dropped.

    /** The result list of the documents `?ids=` — a PAGE (no window: it is where «Fakturieren» lands). */
    protected function bookingResultAction(): HtmlResponse|RedirectResponse
    {
        $request   = DI::getRequest();
        $documents = $this->invoiceResultDocuments($request->getGetParameter('ids'));
        if ($documents === []) {
            $this->messageService->pushFlashAfterRedirect('error', 'Keine fakturierten Dokumente gefunden. Die Liste «Fakturiert» zeigt die im Faktura-Journal, «Verbucht» die übrigen.');

            return $this->redirect($this->invoiceListBase() . '/list?view=issued', 303);
        }
        $ids        = array_map(static fn(Invoice $d) => (int) $d->getId(), $documents);
        $mails      = $this->invoiceMails();
        $deliveries = $mails->deliveries($ids);
        // The page's help (ADR-048): «Hilfe» in the top bar — the buttons, the band, the next step.
        $this->help->attach(...self::invoiceResultHelp());

        return $this->invoicePage('bookingResult', [
            'documents'  => $documents,
            'ids'        => implode(',', $ids),
            'back'       => self::invoiceBack($request->getGetParameter('back')),
            'mailable'   => $mails->available(),
            'deliveries' => $deliveries,
            // The band and the button (owner 2026-10-23): what is still unsent, what waits, what
            // went out, the newest batch's outbox link and the pace.
            'status'     => $mails->available() ? $mails->runStatus($documents, $deliveries) : null,
            'total'      => self::invoiceRunTotal($documents),
        ]);
    }

    /**
     * The row ⋮ of the result list (owner 2026-10-23: two row actions are a menu, backend-screen.md):
     * «PDF öffnen» and — once the document's mail is covered — «Erneut senden …». `?id=` is one of
     * `?ids=`; the server re-reads both (Rule 7).
     */
    protected function resultActionsAction(): HtmlResponse|FetchResponse
    {
        $request   = DI::getRequest();
        $id        = (int) $request->getGetParameter('id');
        $documents = array_values(array_filter(
            $this->invoiceResultDocuments($request->getGetParameter('ids')),
            static fn(Invoice $d) => (int) $d->getId() === $id,
        ));
        if ($documents === []) {
            return $this->fetchError('Dokument nicht gefunden');
        }
        $mails = $this->invoiceMails();
        $sent  = $mails->available() ? ($mails->deliveries([$id])[$id] ?? []) : [];
        $back  = self::invoiceBack($request->getGetParameter('back'));

        $response = $this->html([
            'document'   => $documents[0],
            'actionBase' => $this->invoiceListBase(),
            'query'      => http_build_query(['ids' => $request->getGetParameter('ids')] + ($back !== '' ? ['back' => $back] : [])),
            'resendable' => $mails->available() && InvoiceMails::skipReason($documents[0]) === null && InvoiceMails::isCovered($sent, $documents[0]),
        ]);
        $this->layoutManager->addPartials('resultActions', 'Backend/InvoiceController', self::INVOICE_NS);

        return $response;
    }

    /**
     * «Alle als ein PDF» — the documents of `?ids=` as ONE file, in number order (the former
     * booking-print answer; the owner prints too): their ARCHIVED files joined page for page
     * (`InvoiceArchive::combined()`), nothing re-rendered. A missing archive file answers the
     * result list with the German sentence.
     */
    protected function pdfAllAction(): BytesResponse|RedirectResponse
    {
        $request   = DI::getRequest();
        $documents = $this->invoiceResultDocuments($request->getGetParameter('ids'));
        if ($documents === []) {
            return $this->invoiceNotFound();
        }
        try {
            return $this->invoiceBookingPdf(array_map(static fn(Invoice $d) => (int) $d->getId(), $documents));
        } catch (InvoiceArchiveException $e) {
            $this->messageService->pushFlashAfterRedirect('error', $e->getMessage());

            return $this->redirect($this->invoiceResultUrl(array_map(static fn(Invoice $d) => (int) $d->getId(), $documents), self::invoiceBack($request->getGetParameter('back'))), 303);
        }
    }

    /**
     * «Alle als ZIP» — one ZIP of exactly the documents of `?ids=`, each its own PDF named by its
     * number (`rechnung-26100012.pdf`) — the ARCHIVED file (`InvoiceArchive::pdf()`). Built in a
     * temp file that is removed before the answer leaves (ZipArchive needs a path); the bytes go
     * out through the response helper. A missing archive file answers the result list with the
     * German sentence.
     */
    protected function zipAction(): BytesResponse|RedirectResponse
    {
        $request   = DI::getRequest();
        $documents = $this->invoiceResultDocuments($request->getGetParameter('ids'));
        if ($documents === []) {
            return $this->invoiceNotFound();
        }
        $archive = $this->invoiceArchive();
        $tmp     = tempnam(sys_get_temp_dir(), 'z77zip');
        try {
            $zip = new \ZipArchive();
            if ($tmp === false || $zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Could not create the ZIP of the issued documents.');
            }
            foreach ($documents as $document) {
                $full = $this->invoices()->withLines((int) $document->getId()) ?? $document;
                $zip->addFromString(InvoicePdf::fileName($full), $archive->pdf($full));
            }
            $zip->close();
            $bytes = (string) file_get_contents($tmp);
        } catch (InvoiceArchiveException $e) {
            $this->messageService->pushFlashAfterRedirect('error', $e->getMessage());

            return $this->redirect($this->invoiceResultUrl(array_map(static fn(Invoice $d) => (int) $d->getId(), $documents), self::invoiceBack($request->getGetParameter('back'))), 303);
        } finally {
            if ($tmp !== false && is_file($tmp)) {
                @unlink($tmp);
            }
        }

        return $this->bytes($bytes, self::invoiceZipName($documents), 'application/zip', false);
    }

    /**
     * «Alle per E-Mail senden …» — the confirmation: how many get a mail (to whom, with which
     * subject), which are SKIPPED and why (no address on the document — skipped, not failed), and
     * which are COVERED — a mail waits or went out (owner 2026-10-23, `InvoiceMails::isCovered()`):
     * left out, listed; «Senden als» = the user's sender identities (owner 2026-10-23 — none: the
     * hint, no button). One button posts the ids and the chosen identity's index to
     * {@see mailAction()}.
     *
     * `&resend=<id>` — «Erneut senden …» of ONE row (owner 2026-10-23): the same page for that
     * document alone, covered or not — the deliberate second mail. The id must be a document of
     * the run.
     */
    protected function confirmMailAction(): HtmlResponse|RedirectResponse
    {
        $request   = DI::getRequest();
        $documents = $this->invoiceResultDocuments($request->getGetParameter('ids'));
        if ($documents === []) {
            return $this->invoiceNotFound();
        }
        $resend = self::invoiceResendOf($request->getGetParameter('resend'), $documents);
        if ($resend === false) {
            return $this->invoiceNotFound();
        }
        $ids        = array_map(static fn(Invoice $d) => (int) $d->getId(), $documents);
        $mails      = $this->invoiceMails();
        $senders    = $this->invoiceMailSenders();
        $deliveries = $mails->deliveries($ids);
        // No help of its own (HELP-INHERIT-001): the result list's «Alle per E-Mail senden …».
        $this->help->inherit(...self::invoiceResultHelp());
        $send       = [];
        $skip       = [];
        $done       = [];
        foreach ($resend !== null ? [$resend] : $documents as $document) {
            $reason = InvoiceMails::skipReason($document);
            if ($reason !== null || !$mails->available()) {
                $skip[] = ['document' => $document, 'reason' => $reason ?? ''];
                continue;
            }
            if ($resend === null && InvoiceMails::isCovered($deliveries[(int) $document->getId()] ?? [], $document)) {
                $done[] = $document;
                continue;
            }
            // The preview shows the subject as the DEFAULT identity would sign it.
            $send[] = ['document' => $document, 'mail' => $mails->compose($document, $senders->default())];
        }

        return $this->invoicePage('confirmMail', [
            'send'       => $send,
            'skip'       => $skip,
            'done'       => $done,
            'resend'     => $resend !== null ? (int) $resend->getId() : 0,
            'ids'        => implode(',', $ids),
            'back'       => self::invoiceBack($request->getGetParameter('back')),
            'mailable'   => $mails->available(),
            'mailReady'  => \Z77\Shared\Mail\Mailer::create()->isConfigured(),
            'deliveries' => $deliveries,
            // «Senden als» (owner 2026-10-23): the logged-in user's sender identities; none →
            // the hint and no send button (the POST refuses as well).
            'senders'    => $senders->viewModel(),
        ]);
    }

    /**
     * The POST of «Alle per E-Mail senden» (`#[Csrf]`): one outbox mail per document of `ids` that
     * has an address and is not COVERED (a mail waits or went out — owner 2026-10-23; the rule is
     * re-applied here from the outbox, not taken from the page) — ONE outbox batch, the PDF
     * attached by reference and rendered at send time (`Mail\InvoiceMails::queue()`).
     * `resend=<id>` («Erneut senden …» of one row) queues that document alone, covered or not.
     * Answers the result list again (303) with a flash «n E-Mails im Postausgang — Versand 10 pro
     * Minute» (the pace from the outbox setting); the list then shows the band with «Postausgang
     * ansehen» (this batch). Nothing is sent in the request — the `mail-outbox` job sends in
     * batches.
     */
    #[Csrf]
    protected function mailAction(): RedirectResponse
    {
        $request = DI::getRequest();
        $post    = $request->isPost() ? $request->getPostParameters() : [];
        $back    = self::invoiceBack($post['back'] ?? null);
        $docs    = $this->invoiceResultDocuments($post['ids'] ?? null);
        if ($docs === []) {
            return $this->invoiceNotFound();
        }
        $ids    = array_map(static fn(Invoice $d) => (int) $d->getId(), $docs);
        $url    = $this->invoiceResultUrl($ids, $back);
        $resend = self::invoiceResendOf($post['resend'] ?? null, $docs);
        if ($resend === false) {
            return $this->invoiceNotFound();
        }
        // The identity is re-checked HERE (Rule 7): an index of the CURRENT user's identities only;
        // a user without one cannot send (owner 2026-10-23).
        $senders = $this->invoiceMailSenders();
        $sender  = $senders->choose($post[\Z77\Shared\Mail\SenderIdentities::FIELD] ?? null);
        if ($sender === null) {
            $this->messageService->pushFlashAfterRedirect('error', 'Nichts wurde eingereiht: ' . ($senders->isEmpty() ? \Z77\Shared\Mail\SenderIdentities::MISSING : 'Der gewählte Absender gehört nicht zu deinem User.'));

            return $this->redirect($url, 303);
        }
        $mails = $this->invoiceMails();
        $done  = [];
        if ($resend !== null) {
            $docs = [$resend];
        } else {
            $deliveries = $mails->deliveries($ids);
            $done       = array_values(array_filter($docs, static fn(Invoice $d) => InvoiceMails::isCovered($deliveries[(int) $d->getId()] ?? [], $d)));
            $docs       = array_values(array_filter($docs, static fn(Invoice $d) => !in_array($d, $done, true)));
            // Nothing mailable left (the rest has no address) — say «covered», not «no address».
            if ($done !== [] && array_filter($docs, static fn(Invoice $d) => InvoiceMails::skipReason($d) === null) === []) {
                $this->messageService->pushFlashAfterRedirect('info', 'Nichts eingereiht: Alle Dokumente mit E-Mail-Adresse sind bereits versendet oder im Postausgang. Einen Beleg nochmals senden: «Erneut senden …» in seiner Zeile.');

                return $this->redirect($url, 303);
            }
        }
        try {
            $result = $mails->queue($docs, $this->invoiceMailActor(), $sender, $senders->userId());
        } catch (\InvalidArgumentException | \RuntimeException $e) {   // a draft the outbox refused (InvalidOutboxMailException), no outbox
            $this->messageService->pushFlashAfterRedirect('error', 'Nichts wurde eingereiht: ' . $e->getMessage());

            return $this->redirect($url, 303);
        }
        $queued  = count($result['queued']);
        $skipped = array_map(static fn(Invoice $d) => $d->documentName(), $result['skipped']);
        $rate    = $mails->rate();
        $message = $queued === 0
            ? 'Keine E-Mail eingereiht: Kein Dokument hat eine E-Mail-Adresse.'
            : ($queued === 1 ? '1 E-Mail' : $queued . ' E-Mails') . ' im Postausgang' . ($resend !== null ? ' (erneut: ' . $resend->documentName() . ')' : '')
              . ($rate !== '' ? ', Versand ' . $rate : '') . '.';
        if ($skipped !== []) {
            $message .= ' Ohne E-Mail-Adresse übersprungen: ' . implode(', ', $skipped) . '.';
        }
        if ($done !== []) {
            $message .= ' Bereits versendet oder im Postausgang: ' . implode(', ', array_map(static fn(Invoice $d) => $d->documentName(), $done)) . '.';
        }
        $this->messageService->pushFlashAfterRedirect($queued === 0 ? 'info' : 'success', $message);

        return $this->redirect($url, 303);
    }

    /**
     * «Per E-Mail …» of ONE issued document, from its window (owner 2026-11-13: the window offers
     * «PDF», «Per E-Mail …», «Gutschrift erstellen …»; a document is sent again HERE, one at a time —
     * a run is never mailed again). The shared confirmation `Backend/DocumentMail/confirm`: the
     * address ON the document, subject and language, «Senden als», what went out before — the button
     * then reads «Erneut senden». Fetched, the content of the document's window; else a page.
     */
    protected function confirmDocumentMailAction(): HtmlResponse|RedirectResponse
    {
        $request  = DI::getRequest();
        $document = $this->invoiceResultDocuments($request->getGetParameter('id'))[0] ?? null;
        if ($document === null) {
            return $this->invoiceNotFound();
        }
        $mails   = $this->invoiceMails();
        $senders = $this->invoiceMailSenders();
        $id      = (int) $document->getId();
        $reason  = InvoiceMails::skipReason($document);
        $before  = $mails->available() ? ($mails->deliveries([$id])[$id] ?? []) : [];
        $window  = $this->invoiceIsFetch();
        // No help of its own (HELP-INHERIT-001): the document window's, whose «Per E-Mail …» explains the mail.
        $this->help->inherit(...self::invoiceFormHelp($this->invoiceFormOf($document)->startFrom($document), $document, $this->invoicingService()->editRefusal($document)));

        $response = $this->html([
            'documentName' => $document->documentName(),
            'mail'         => $reason === null ? $mails->compose($document, $senders->default()) : null,
            'reason'       => $reason,
            'addressNote'  => 'Die Adresse ist die Rechnungsadresse auf dem Beleg; ein fakturierter Beleg ändert sie nicht mehr.',
            'before'       => $before,
            // «Erneut» per VERSION (ADR-054 decision 21): a mail of an earlier revision does not count.
            'again'        => InvoiceMails::isCovered($before, $document),
            'senders'      => $senders->viewModel(),
            'mailable'     => $mails->available(),
            'mailReady'    => \Z77\Module\Debtor\Mail\DocumentMailer::mailReady(),
            'action'       => $this->invoiceListBase() . '/document-mail',
            'hidden'       => ['id' => (string) $id],
            'cancelHref'   => $this->invoiceMaskUrl($id),
            'window'       => $window,
            'windowMask'   => 'invoice-mail',
            'windowEntity' => 'invoice:' . $id,
            'origin'       => WindowOrigin::of($request),
        ]);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials('confirm', 'Backend/DocumentMail', self::INVOICE_NS);

        return $response;
    }

    /**
     * The POST of «Per E-Mail …» (`#[Csrf]`): the document re-read (issued), the identity re-checked
     * against the CURRENT user (Rule 7), no address → refused with the reason; then ONE outbox mail
     * (`InvoiceMails::queue()` — covered or not, the deliberate second mail). Back to the document's
     * mask with the flash.
     */
    #[Csrf]
    protected function documentMailAction(): RedirectResponse|FetchResponse
    {
        $request  = DI::getRequest();
        $post     = $request->isPost() ? $request->getPostParameters() : [];
        $document = $this->invoiceResultDocuments($post['id'] ?? null)[0] ?? null;
        if ($document === null) {
            return $this->invoiceNotFound();
        }
        $id      = (int) $document->getId();
        $senders = $this->invoiceMailSenders();
        $sender  = $senders->choose($post[\Z77\Shared\Mail\SenderIdentities::FIELD] ?? null);
        if ($sender === null) {
            return $this->invoiceToMask($id, 'error', 'Nichts wurde eingereiht: ' . ($senders->isEmpty() ? \Z77\Shared\Mail\SenderIdentities::MISSING : 'Der gewählte Absender gehört nicht zu deinem User.'));
        }
        if (($reason = InvoiceMails::skipReason($document)) !== null) {
            return $this->invoiceToMask($id, 'error', $document->documentName() . ': ' . $reason . '. Keine E-Mail eingereiht.');
        }
        $mails = $this->invoiceMails();
        $again = InvoiceMails::isCovered($mails->deliveries([$id])[$id] ?? [], $document);
        try {
            $mails->queue([$document], $this->invoiceMailActor(), $sender, $senders->userId());
        } catch (\InvalidArgumentException | \RuntimeException $e) {   // a draft the outbox refused, no outbox
            return $this->invoiceToMask($id, 'error', 'Nichts wurde eingereiht: ' . $e->getMessage());
        }
        $rate = $mails->rate();
        $text = $document->documentName() . ': E-Mail im Postausgang' . ($again ? ' (erneut)' : '') . ($rate !== '' ? ', Versand ' . $rate : '') . '.';
        if ($this->invoiceIsFetch()) {
            return $this->invoiceWindowSaved($id, WindowOrigin::of($request), $text);
        }

        return $this->invoiceToMask($id, 'success', $text);
    }

    /**
     * The document a `resend` value names — null when none is given, false when it is not one of
     * the run's $documents (a forged or stale id: refused, Rule 7).
     *
     * @param list<Invoice> $documents
     */
    private static function invoiceResendOf(mixed $value, array $documents): Invoice|null|false
    {
        if ($value === null || $value === '') {
            return null;
        }
        foreach ($documents as $document) {
            if (is_scalar($value) && (string) $document->getId() === trim((string) $value)) {
                return $document;
            }
        }

        return false;
    }

    /** The mail side of the result list; a harness host replaces it. */
    private function invoiceMails(): InvoiceMails
    {
        return new InvoiceMails($this->em());
    }

    /** The logged-in user's sender identities («Senden als»); a harness host hands in a user. */
    private function invoiceMailSenders(): \Z77\Shared\Mail\SenderIdentities
    {
        return \Z77\Shared\Mail\SenderIdentities::ofCurrentUser();
    }

    /** Who queued the mails (the outbox row's `created_by`); a harness host names one. */
    private function invoiceMailActor(): string
    {
        return \Z77\Module\Debtor\Services\Actor::current();
    }

    /**
     * The result list's URL for $ids — what «Fakturieren» redirects to.
     *
     * @param list<int> $ids
     */
    private function invoiceResultUrl(array $ids, string $back = ''): string
    {
        return $this->invoiceListBase() . '/booking-result?' . http_build_query(['ids' => implode(',', $ids)] + ($back !== '' ? ['back' => $back] : []));
    }

    /**
     * The ISSUED documents (issued or posted) of an `ids` value (`12,13` or a list), in number order, at most
     * {@see INVOICE_BATCH_MAX}; a draft, an unknown id, junk is left out.
     *
     * @return list<Invoice>
     */
    private function invoiceResultDocuments(mixed $value): array
    {
        $parts = is_array($value) ? $value : explode(',', is_string($value) ? $value : '');
        $ids   = [];
        foreach ($parts as $part) {
            if (is_scalar($part) && preg_match('/^\s*([1-9]\d{0,9})\s*$/', (string) $part, $m) === 1) {
                $ids[(int) $m[1]] = (int) $m[1];
            }
        }
        $documents = [];
        foreach (array_slice(array_values($ids), 0, self::INVOICE_BATCH_MAX) as $id) {
            $document = $this->invoices()->find($id);
            if ($document !== null && $document->isIssued()) {
                $documents[] = $document;
            }
        }
        usort($documents, static fn(Invoice $a, Invoice $b) => $a->getNumber() <=> $b->getNumber());

        return $documents;
    }

    /**
     * The run's net amount: invoices and fees count, credit notes reduce.
     *
     * @param list<Invoice> $documents
     */
    private static function invoiceRunTotal(array $documents): ?Money
    {
        $total = null;
        foreach ($documents as $document) {
            $signed = $document->kind()->isPayable() ? $document->getGrossTotal() : $document->getGrossTotal()->negate();
            $total  = $total === null ? $signed : $total->add($signed);
        }

        return $total;
    }

    /** A local backend path to return to, else '' — never an outside URL (an open redirect). */
    private static function invoiceBack(mixed $value): string
    {
        return is_string($value) && preg_match('#^/backend/[a-z0-9/_-]+(\?[a-z0-9=&_-]*)?$#', $value) === 1 ? $value : '';
    }

    /**
     * «belege-26100012-bis-26100014.zip» (one document: «rechnung-26100012.zip») — kebab-case,
     * the file names of the layer (conventions).
     *
     * @param list<Invoice> $documents in number order
     */
    private static function invoiceZipName(array $documents): string
    {
        if (count($documents) === 1) {
            return substr(InvoicePdf::fileName($documents[0]), 0, -4) . '.zip';
        }

        return 'belege-' . $documents[0]->getNumber() . '-bis-' . $documents[count($documents) - 1]->getNumber() . '.zip';
    }

    /**
     * The ids of $pairs when EVERY one of them is issued at the version it showed + 1 — what
     * «Fakturieren» of exactly this selection left behind (one flush: the number, the payment
     * part, the stamp and the state in one UPDATE) — else null. The repeated submit's test.
     *
     * @param list<array{id: int, version: int}> $pairs
     * @return list<int>|null
     */
    private function invoiceBookedBy(array $pairs): ?array
    {
        $ids = [];
        foreach ($pairs as $pair) {
            $document = $this->invoices()->find($pair['id']);
            if ($document === null || !$document->isIssued() || $document->getVersion() !== $pair['version'] + 1) {
                return null;
            }
            $ids[] = $pair['id'];
        }

        return $ids;
    }

    /**
     * The PDF of the ISSUED documents $ids, in number order — ONE file of their archived PDFs
     * joined page for page (`InvoiceArchive::combined()`), named «rechnung-26100012.pdf» or
     * «dokumente-…-bis-….pdf».
     *
     * @param list<int> $ids
     * @throws InvoiceArchiveException
     */
    private function invoiceBookingPdf(array $ids): BytesResponse
    {
        $documents = array_values(array_filter(array_map(fn(int $id) => $this->invoices()->withLines($id), $ids)));
        usort($documents, static fn(Invoice $a, Invoice $b) => $a->getNumber() <=> $b->getNumber());

        return $this->bytes($this->invoiceArchive()->combined($documents), InvoicePdf::combinedFileName($documents), 'application/pdf');
    }

    /**
     * The refusal of «Fakturieren» — a PAGE: what happened (nothing was issued), the documents of
     * the selection that ARE issued by now (another batch, a stale double submit), and the way back
     * to the lists.
     *
     * @param list<array{id: int, version: int}> $pairs
     */
    private function invoiceBookingRefused(string $message, array $pairs): HtmlResponse
    {
        return $this->invoicePage('bookingRefused', [
            'message' => $message,
            'already' => $this->invoiceAlreadyFinal($pairs),
        ]);
    }

    /**
     * The names of the documents of $pairs that are ISSUED now — what a refused
     * «Fakturieren» reports (issued by another batch, or a stale repeat).
     *
     * @param list<array{id: int, version: int}> $pairs
     * @return list<string>
     */
    private function invoiceAlreadyFinal(array $pairs): array
    {
        $names = [];
        foreach ($pairs as $pair) {
            $document = $this->invoices()->find($pair['id']);
            if ($document !== null && $document->isIssued()) {
                $names[] = $document->documentName();
            }
        }

        return $names;
    }

    /**
     * `{id}:{version}` strings → the pairs `finalize()` takes, at most
     * {@see INVOICE_BATCH_MAX}; anything else is dropped (the value only
     * selects documents, the service re-checks every one of them under a lock).
     *
     * @return list<array{id: int, version: int}>
     */
    private static function invoicePairs(mixed $values): array
    {
        $pairs = [];
        foreach (is_array($values) ? $values : [] as $value) {
            if (is_string($value) && preg_match('/^(\d{1,9}):(\d{1,9})$/', $value, $m)) {
                $pairs[(int) $m[1]] = ['id' => (int) $m[1], 'version' => (int) $m[2]];
            }
        }

        return array_slice(array_values($pairs), 0, self::INVOICE_BATCH_MAX);
    }
}
