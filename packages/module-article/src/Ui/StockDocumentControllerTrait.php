<?php
namespace Z77\Module\Article\Ui;

use Z77\Core\DI,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Http\Response\RedirectResponse,
    Z77\Core\Http\WindowOrigin,
    Z77\Module\Article\Entities\Variant,
    Z77\Module\Article\Repositories\VariantRepository,
    Z77\Module\Article\Stock\Entities\StockDocument,
    Z77\Module\Article\Stock\InvalidStockDocumentException,
    Z77\Module\Article\Stock\QuantityFormat,
    Z77\Module\Article\Stock\Repositories\StockDocumentRepository,
    Z77\Module\Article\Stock\StockBook,
    Z77\Module\Article\Stock\StockDocumentReversedException,
    Z77\Module\Article\Stock\StockFigures,
    Z77\Module\Article\Stock\StockGoLive,
    Z77\Module\Article\Stock\StockKind,
    Z77\Module\Article\Stock\StockSources,
    Z77\Shared\Attributes\Csrf,
    Z77\Shared\Listing\ListDefinition,
    Z77\Shared\Listing\ListPicker
;

/**
 * The window «Lagerbewegung» (P7b stage 3, p7b-stock-plan.md §8 B3, board «Lager · 3») — goods
 * receipt, correction, shrinkage, breakage, opening balance; and the stock document it leaves.
 * Mounted like the two stock lists ({@see StockControllerTrait}); URL `/backend/order/stock-document/…`.
 * There is no list here: the documents are read in Lager › Bewegungen.
 *
 *   - `add?kind=…[&article=<number>]` — the window, ONE for five titles: the kind comes from the
 *     button that opened it, never from a field. A save books at once ({@see StockBook::record()}),
 *     closes the window and reloads the list it was opened from. While «Lager in Betrieb nehmen» is
 *     pending it takes a goods receipt only ({@see StockKind::waitsForGoLive()}, owner 2026-12-19) —
 *     the window's rule: {@see StockBook::record()} stays open for a project's import, and so does
 *     «Stornieren …» of every document (it repeats figures already booked, it takes none from a count);
 *   - `line?value=<number>` — what a row shows for its article (core.js «fill»): name, unit, stock;
 *   - `view?id=` — the document, read only (the lock of a movement); «Stornieren …» leads to
 *   - `reverse?id=` — the question with its reason; it books the COUNTER DOCUMENT. A document is
 *     never edited or deleted (§2 P7);
 *   - `article-pick` — the searching picker ({@see ArticlePickerTrait}), only articles that keep
 *     stock, with «Bestand» where an order shows the price.
 *
 * A form sent twice books once: every form carries a key of its own, and a key that has booked is
 * remembered in the session (§6.2). The using class MUST provide (via its host base): `html()`,
 * `fetch()`, `fetchError()`, `redirect()`, `em()`, `$layoutManager`, `$messageService`, `$help`.
 */
trait StockDocumentControllerTrait
{
    use ArticlePickerTrait;

    private const DOCUMENT_NS = 'Z77\\Module\\Article';

    /** Session: the keys of the forms that have booked, the newest last. */
    private const DOCUMENT_KEYS_SESSION = 'article.stockDocumentKeys';
    private const DOCUMENT_KEYS_KEPT    = 30;

    /** URL root of THIS mount. */
    protected function documentBase(): string
    {
        return StockLayout::DOCUMENT_BASE;
    }

    // ── the window ───────────────────────────────────────────────────────

    #[Csrf]
    protected function addAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request = DI::getRequest();
        $kind    = (string) $request->getGetParameter('kind');
        if (!StockKind::isManual($kind)) {
            return $this->documentRefuse('Diese Art von Lagerbewegung gibt es nicht.');
        }
        if (StockKind::waitsForGoLive($kind) && $this->documentGoLivePending()) {
            return $this->documentBlocked($kind);
        }
        $form = new StockDocumentForm($kind);
        if (!$request->isPost()) {
            return $this->documentWindow($form->startBlank(ListPicker::quickText($request->getGetParameter('article'))), bin2hex(random_bytes(8)));
        }

        $post = $request->getPostParameters();
        $key  = preg_match('/^[0-9a-f]{16}$/', (string) ($post['form_key'] ?? '')) === 1 ? (string) $post['form_key'] : bin2hex(random_bytes(8));
        $form->fromPost($post);
        if ($form->applyOp(is_string($post['op'] ?? null) ? $post['op'] : '')) {
            return $this->documentWindow($form, $key);
        }
        if ($this->documentKeyUsed($key)) {
            return $this->documentRefuse('Diese Lagerbewegung ist schon gebucht — nichts wurde nochmals gebucht.');
        }
        $draft = $form->toDraft($this->documentArticles($form->numbers()), $this->documentActor());
        if ($draft !== null) {
            try {
                $document = (new StockBook($this->em()))->record($draft);
                $this->rememberDocumentKey($key);

                return $this->documentBooked('Lagerbeleg ' . $document->getId() . ' gebucht — ' . StockKind::label($kind));
            } catch (InvalidStockDocumentException $e) {
                $form->applyErrors($e);
            }
        }

        return $this->documentWindow($form, $key);
    }

    /** Whether documents from before the journal are still missing in it ({@see StockGoLiveTrait}). */
    private function documentGoLivePending(): bool
    {
        return (new StockGoLive($this->em(), StockSources::fromModules(DI::getModuleManager())))->pending() !== [];
    }

    /** Opened: the window with the sentence. Sent: the message, and the window keeps what was typed. */
    private function documentBlocked(string $kind): HtmlResponse|FetchResponse|RedirectResponse
    {
        $sentence = StockKind::label($kind) . ' ist gesperrt, bis unter Lager › Bestand der Schritt «Lager in Betrieb nehmen» erledigt ist.';
        if (DI::getRequest()->isPost()) {
            return $this->documentRefuse($sentence);
        }
        $this->help->attach('Backend/StockDocumentController/edit.help', self::DOCUMENT_NS, ['kind' => $kind], 'Hilfe: Lagerbewegung');

        return $this->documentPage('blocked', ['kind' => $kind, 'sentence' => $sentence]);
    }

    private function documentWindow(StockDocumentForm $form, string $key): HtmlResponse
    {
        $request  = DI::getRequest();
        $articles = $this->documentArticles($form->numbers());
        $figures  = (new StockFigures($this->em()))->of(array_map(static fn(Variant $v): int => (int) $v->getId(), array_values($articles)));
        $preset   = !$request->isPost() ? ($articles[$form->rows()[0]['article'] ?? ''] ?? null) : null;
        $base     = (string) ($request->getPostParameters()['_dirty_base'] ?? '');
        $this->help->attach('Backend/StockDocumentController/edit.help', self::DOCUMENT_NS, ['kind' => $form->kind], 'Hilfe: Lagerbewegung');

        return $this->documentPage('edit', [
            'form'      => $form,
            'formKey'   => $key,
            'articles'  => $articles,
            'onHand'    => array_map(static fn(Variant $v): int => $figures[(int) $v->getId()]->onHand, $articles),
            // Opened for ONE article (⋮ in Bestand): a window of its own per article and kind.
            'preset'    => $preset,
            'dirtyBase' => preg_match('/^[0-9a-f]{8}$/', $base) === 1 ? $base : '',
        ]);
    }

    /** The cells of a row that its article decides. An unknown number empties them — never the old article's values. */
    protected function lineAction(): FetchResponse|RedirectResponse
    {
        $number  = trim((string) DI::getRequest()->getGetParameter('value'));
        $fill    = ['name' => '', 'unit' => '', 'on_hand' => ''];
        $variant = $number !== '' ? $this->documentVariants()->findByNumber($number) : null;
        if ($variant !== null && $variant->getProduct()->isStockRelevant()) {
            $fill = [
                'name'    => $variant->displayName(),
                'unit'    => $variant->getUnit(),
                'on_hand' => QuantityFormat::of((new StockFigures($this->em()))->ofVariant((int) $variant->getId())->onHand),
            ];
        } elseif ($number !== '') {
            $this->messageService->pushFlash('error', 'Artikel ' . $number . ($variant === null ? ' gibt es nicht.' : ' führt keinen Bestand.'));
        }

        return $this->fetch()->setStatus('success')->setData(['fill' => $fill]);
    }

    // ── the document ─────────────────────────────────────────────────────

    protected function viewAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $document = $this->documentOfRequest();
        if ($document === null) {
            return $this->documentRefuse('Lagerbeleg nicht gefunden');
        }
        $id = (int) $document->getId();
        $this->help->attach('Backend/StockDocumentController/view.help', self::DOCUMENT_NS, [], 'Hilfe: Lagerbeleg');

        return $this->documentPage('view', [
            'document'  => $document,
            'movements' => $this->documents()->movementsOf($id),
            'reversal'  => $this->documents()->reversalOf($id),
        ]);
    }

    #[Csrf]
    protected function reverseAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request  = DI::getRequest();
        $document = $this->documentOfRequest();
        if ($document === null) {
            return $this->documentRefuse('Lagerbeleg nicht gefunden');
        }
        $id       = (int) $document->getId();
        $reversed = static fn(): string => "Lagerbeleg {$id} ist schon storniert — nichts wurde gebucht.";
        if ($this->documents()->reversalOf($id) !== null) {
            return $this->documentRefuse($reversed());
        }
        $reason = '';
        $error  = '';
        if ($request->isPost()) {
            $post   = $request->getPostParameters();
            $reason = is_string($post['reason'] ?? null) ? trim($post['reason']) : '';
            if (!DI::getCsrfService()->validateEntityToken(trim((string) ($post['entity_csrf'] ?? '')), 'stock-document', $id)) {
                return $this->documentRefuse('Die Sitzung ist abgelaufen — Lagerbeleg neu öffnen und nochmals versuchen.');
            }
            try {
                $counter = (new StockBook($this->em()))->reverse($id, $reason, $this->documentActor());

                return $this->documentBooked("Lagerbeleg {$id} storniert — Gegenbeleg " . $counter->getId() . ' gebucht');
            } catch (InvalidStockDocumentException $e) {
                $error = $e->errors['note'] ?? implode(' ', array_merge($e->errors, $e->lineErrors));
            } catch (StockDocumentReversedException) {
                return $this->documentRefuse($reversed());
            }
        }

        $this->help->attach('Backend/StockDocumentController/view.help', self::DOCUMENT_NS, [], 'Hilfe: Lagerbeleg');

        return $this->documentPage('reverse', [
            'document'   => $document,
            'lines'      => count($this->documents()->movementsOf($id)),
            'reason'     => $reason,
            'error'      => $error,
            'maxLength'  => StockBook::reversalReasonLength($id),
            'entityCsrf' => DI::getCsrfService()->generateEntityToken('stock-document', $id),
        ]);
    }

    // ── «Artikel wählen …» ({@see ArticlePickerTrait}) ───────────────────

    protected function articlePickBase(): string
    {
        return $this->documentBase();
    }

    /** The stock of a row depends on nothing but the article. */
    protected function articlePickContextKeys(): array
    {
        return [];
    }

    protected function articlePickStockOnly(): bool
    {
        return true;
    }

    /** No price here (no cost price in a goods receipt, owner) — the column shows the stock. */
    protected function articlePickPrices(array $variants, array $context): array
    {
        $figures = (new StockFigures($this->em()))->of(array_map(static fn(Variant $v): int => (int) $v->getId(), $variants));

        return ['label' => 'Bestand', 'prices' => array_map(static fn($figure): string => QuantityFormat::of($figure->onHand), $figures)];
    }

    protected function articlePickedCommands(FetchResponse $response, Variant $variant, string $origin, string $target): void
    {
        if (preg_match('/^stock-row-([A-Za-z0-9]+)-article$/', $target, $m) === 1) {
            $response->addCommand('set-value', ['target' => '#' . $target, 'value' => $variant->getNumber(), 'origin' => $origin]);
            $response->addCommand('focus', ['target' => '#stock-row-' . $m[1] . '-quantity', 'origin' => $origin]);

            return;
        }
        $response->addCommand('add-row', [
            'target' => '[data-rows="stock-rows"]',
            'kind'   => 'article',
            'values' => ['[data-fill-url]' => $variant->getNumber()],
            'origin' => $origin,
        ]);
    }

    // ── helpers ──────────────────────────────────────────────────────────

    /** @param array<string, mixed> $context */
    private function documentPage(string $template, array $context): HtmlResponse
    {
        $request  = DI::getRequest();
        $response = $this->html($context + [
            'window'     => ListDefinition::isFetch($request),
            'origin'     => WindowOrigin::of($request),
            'actionBase' => $this->documentBase(),
        ]);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials($template, 'Backend/StockDocumentController', self::DOCUMENT_NS);

        return $response;
    }

    /** Booked: the window closes and the list it was opened from reloads; as a page Lager › Bewegungen. */
    private function documentBooked(string $text): FetchResponse|RedirectResponse
    {
        $request = DI::getRequest();
        if (!ListDefinition::isFetch($request)) {
            $this->messageService->pushFlashAfterRedirect('success', $text);

            return $this->redirect(StockLayout::MOVEMENTS_BASE . '/list', 303);
        }
        $this->messageService->pushFlash('success', $text);
        $response = $this->fetch()->setStatus('success')->addCommand('close-window');
        $origin   = WindowOrigin::of($request);
        if (str_starts_with($origin, 'region:')) {
            $response->addCommand('refresh-region', ['name' => substr($origin, strlen('region:'))]);
        }

        return $response;
    }

    private function documentRefuse(string $message): FetchResponse|RedirectResponse
    {
        if (ListDefinition::isFetch(DI::getRequest())) {
            return $this->fetchError($message);
        }
        $this->messageService->pushFlashAfterRedirect('error', $message);

        return $this->redirect(StockLayout::MOVEMENTS_BASE . '/list', 303);
    }

    /**
     * The articles behind typed numbers — keyed by the number AS TYPED; an unknown one is left out.
     *
     * @param list<string> $numbers
     * @return array<string, Variant>
     */
    private function documentArticles(array $numbers): array
    {
        $articles = [];
        foreach ($numbers as $number) {
            $variant = $this->documentVariants()->findByNumber($number);
            if ($variant !== null) {
                $articles[$number] = $variant;
            }
        }

        return $articles;
    }

    private function documentOfRequest(): ?StockDocument
    {
        $id = (int) DI::getRequest()->getGetParameter('id');

        return $id > 0 ? $this->documents()->find($id) : null;
    }

    private function documents(): StockDocumentRepository
    {
        return $this->em()->getRepository(StockDocument::class);
    }

    private function documentVariants(): VariantRepository
    {
        return $this->em()->getRepository(Variant::class);
    }

    private function documentActor(): string
    {
        return DI::getAuthService()->getCurrentUser()->getUserName();
    }

    private function documentKeyUsed(string $key): bool
    {
        return in_array($key, (array) DI::getSessionManager()->get(self::DOCUMENT_KEYS_SESSION, []), true);
    }

    private function rememberDocumentKey(string $key): void
    {
        $session = DI::getSessionManager();
        $keys    = [...array_values((array) $session->get(self::DOCUMENT_KEYS_SESSION, [])), $key];
        $session->set(self::DOCUMENT_KEYS_SESSION, array_slice($keys, -self::DOCUMENT_KEYS_KEPT));
    }
}
