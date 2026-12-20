<?php
namespace Z77\Module\Article\Ui;

use Z77\Core\DI,
    Z77\Core\Http\Response\BytesResponse,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Http\Response\RedirectResponse,
    Z77\Module\Article\Entities\ProductGroup,
    Z77\Module\Article\Pdf\StocktakePdf,
    Z77\Module\Article\Repositories\ProductGroupRepository,
    Z77\Module\Article\Services\ArticleService,
    Z77\Module\Article\Stock\Entities\Stocktake,
    Z77\Module\Article\Stock\InvalidStocktakeException,
    Z77\Module\Article\Stock\Repositories\StocktakeRepository,
    Z77\Module\Article\Stock\StockGoLive,
    Z77\Module\Article\Stock\StockSources,
    Z77\Module\Article\Stock\StocktakeConflictException,
    Z77\Module\Article\Stock\StocktakeListRow,
    Z77\Module\Article\Stock\StocktakeOpenWork,
    Z77\Module\Article\Stock\StocktakeReader,
    Z77\Module\Article\Stock\StocktakeRefusedException,
    Z77\Module\Article\Stock\StocktakeService,
    Z77\Module\Mandator\Services\CurrentMandator,
    Z77\Module\Mandator\Services\MandatorUnavailableException,
    Z77\Shared\Attributes\Csrf,
    Z77\Shared\Listing\ColumnChoice,
    Z77\Shared\Listing\ListDefinition
;

/**
 * Auftragswesen › Lager › Inventur (P7b stage 5, p7b-stock-plan.md §6.3 / §8 B4, board «Lager · 3» —
 * owner 2026-12-18). Mounted like Lager › Bestand ({@see StockControllerTrait}); URL
 * `/backend/order/stocktake/…`, layout {@see StockLayout::stocktakes()}.
 *
 *   - `list` — the stocktakes, a STANDARD LIST ({@see StocktakeListing::definition()}) with the view
 *     tabs «Offen» · «Abgeschlossen»; «+ Inventur» in the action cell;
 *   - `add` — the window «Inventur eröffnen»: the count time and the scope, under them the orders in
 *     Termin that hold goods of that scope (a warning, {@see StocktakeOpenWork}) and, when they meet a
 *     closed stocktake, which ones it corrects; both follow the two fields through the fetch region's
 *     «follow», core.js. While one is open, or «Lager in Betrieb nehmen» is not done, it only says so;
 *   - `edit` — the stocktake's window: open = the COUNT WINDOW (Soll, Gezählt, Differenz, value; one
 *     page at a time is typed and saved, {@see StocktakeService::enter()}), closed or discarded = the
 *     same list read only, from its frozen lines;
 *   - `confirm-close` / `confirm-discard` — the question, loaded into the same window, and its POST
 *     (closing waits for «Lager in Betrieb nehmen» as opening does, {@see stocktakeGoLivePending()});
 *   - `pdf` — `?doc=count` the count list (no Soll), `?doc=valued` the valued list ({@see StocktakePdf}).
 *
 * Every write goes through {@see StocktakeService} with the logged-in user as actor and the version
 * the window was rendered from. No JavaScript of its own (Rule 7). The using class MUST provide (via
 * its host base): `html()`, `fetch()`, `fetchError()`, `redirect()`, `bytes()`, `em()`,
 * `$layoutManager`, `$messageService`, `$help`.
 */
trait StocktakeControllerTrait
{
    private const STOCKTAKE_NS = 'Z77\\Module\\Article';

    private const STOCKTAKE_CONFLICT_MESSAGE = 'Die Inventur wurde inzwischen geändert — nichts gespeichert. Bitte das Fenster neu öffnen und nochmals erfassen.';

    private const STOCKTAKE_LOCK_MESSAGE = 'Jemand anderes hat gleichzeitig an dieser Inventur gearbeitet — nichts gespeichert. Bitte nochmals versuchen.';

    /** URL root of THIS mount. */
    protected function stocktakeListBase(): string
    {
        return StockLayout::STOCKTAKE_BASE;
    }

    private function stocktakes(): StocktakeRepository
    {
        return $this->em()->getRepository(Stocktake::class);
    }

    private function stocktakeGroups(): ProductGroupRepository
    {
        return $this->em()->getRepository(ProductGroup::class);
    }

    /** The one write path, acting as the logged-in user (the screen is ADMIN — someone is logged in). */
    private function stocktakeService(): StocktakeService
    {
        return new StocktakeService($this->em(), DI::getAuthService()->getCurrentUser()->getUserName());
    }

    /**
     * Whether documents from before the journal are still missing in it ({@see StockGoLiveTrait}). Then
     * nothing is opened or closed (owner 2026-12-19): the step deducts goods the count no longer saw.
     */
    private function stocktakeGoLivePending(): bool
    {
        return (new StockGoLive($this->em(), StockSources::fromModules(DI::getModuleManager())))->pending() !== [];
    }

    private static function stocktakeGoLiveMessage(string $what): string
    {
        return $what . ' ist gesperrt, bis unter Lager › Bestand der Schritt «Lager in Betrieb nehmen» erledigt ist.';
    }

    // ── list ─────────────────────────────────────────────────────────────

    protected function listAction(): HtmlResponse
    {
        $request    = DI::getRequest();
        $fetch      = ListDefinition::isFetch($request);
        $view       = StocktakeListing::viewOf($request->getGetParameter('view'));
        $definition = ColumnChoice::apply(StocktakeListing::definition($view));
        $state      = $definition->readRequest($request);
        $search     = StocktakeListing::search($state);
        $total      = $this->stocktakes()->count($search);
        $paging     = $state->paging($total);
        $rows       = $total === 0 ? [] : $this->stocktakes()->page($search, $paging->offset(), $paging->pageSize, ArticleService::currency());
        if ($view === StocktakeListing::VIEW_OPEN) {
            // An open one has no frozen figures yet — they are its live list's.
            $reader = new StocktakeReader($this->em());
            $rows   = array_map(static function (StocktakeListRow $row) use ($reader): StocktakeListRow {
                $sheet = $reader->sheet($row->stocktake);

                return new StocktakeListRow($row->stocktake, $sheet->total(), $sheet->counted, $sheet->differences, $sheet->value);
            }, $rows);
        }
        if (!$fetch) {
            $this->help->attach('Backend/StocktakeController/list.help', self::STOCKTAKE_NS, [], 'Hilfe: Inventur', toolbar: true);
        }

        $response = $this->html([
            'rows'       => $rows,
            'view'       => $view,
            'definition' => $definition,
            'state'      => $state,
            'paging'     => $paging,
            'actionBase' => $this->stocktakeListBase(),
        ]);
        if (!$fetch) {
            $this->layoutManager->addPartials('act', 'Backend/StocktakeController', self::STOCKTAKE_NS, 'hc1');
            $this->layoutManager->addPartials('toolbar', 'Backend/StocktakeController', self::STOCKTAKE_NS, 'hc2');
        }

        return $response;
    }

    // ── open one ─────────────────────────────────────────────────────────

    #[Csrf]
    protected function addAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request = DI::getRequest();
        $now     = new \DateTimeImmutable();
        // Proposed is the NEXT full minute: the field knows no seconds, and the running minute would leave out
        // what was booked in it a moment ago — counted on the shelf, missing in the Soll, so added twice.
        $typed   = $now->modify('+1 minute')->format('Y-m-d\TH:i');
        $group   = max(0, (int) $request->getGetParameter('group'));
        $errors  = [];
        $error   = '';
        $asked   = $request->getGetParameter('count_time');
        if (is_string($asked) && self::stocktakeTime($asked) !== null) {
            $typed = $asked;   // the region follows the field: the window's hints for the chosen moment
        }
        $waits = $this->stocktakes()->findOpen() === null && $this->stocktakeGoLivePending();
        if ($request->isPost() && !$waits) {
            $post  = $request->getPostParameters();
            $typed = is_string($post['count_time'] ?? null) ? trim($post['count_time']) : '';
            $group = max(0, (int) (is_string($post['group'] ?? null) ? $post['group'] : 0));
            $time  = self::stocktakeTime($typed);
            if ($time === null) {
                $errors['count_time'] = 'Datum und Uhrzeit angeben, zu der gezählt wird.';
            } else {
                try {
                    $saved = $this->stocktakeService()->open($time, $group);

                    return $this->stocktakeSaved((int) $saved->getId(), 'Inventur ' . $saved->getId() . ' eröffnet');
                } catch (InvalidStocktakeException $e) {
                    $errors = $e->errors;
                } catch (StocktakeRefusedException $e) {
                    $error = $e->getMessage();
                } catch (\Doctrine\DBAL\Exception $e) {
                    $error = self::stocktakeLockMessage($e);
                }
            }
        }

        $open     = $this->stocktakes()->findOpen();
        $tree     = $this->stocktakeGroups()->tree();
        $findings = [];
        $corrects = [];
        $blocked  = match (true) {
            $open !== null => StocktakeService::openMessage($open),
            $waits         => self::stocktakeGoLiveMessage('Inventur'),
            default        => '',
        };
        if ($open === null) {
            $this->help->attach('Backend/StocktakeController/add.help', self::STOCKTAKE_NS, [], 'Hilfe: Inventur eröffnen');
        }
        if ($blocked === '') {
            $group    = $tree->find($group) !== null ? $group : 0;
            $time     = self::stocktakeTime($typed) ?? $now;
            $corrects = $this->stocktakeService()->corrects($time, $group > 0 ? $tree->find($group) : null);
            $findings = StocktakeOpenWork::of((new StocktakeReader($this->em()))->preview($group > 0 ? $tree->find($group) : null, $time), $time);
        }

        return $this->stocktakePage('add', [
            'blocked'   => $blocked,
            'error'     => $error,
            'errors'    => $errors,
            'countTime' => $typed,
            'group'     => $group,
            'groups'    => $tree->selectableNodes(keep: $group > 0 ? $group : null),
            'corrects'  => $corrects,
            'findings'  => $findings,
        ]);
    }

    /** A `datetime-local` value («2026-12-31T18:00») → the moment, null = none. */
    private static function stocktakeTime(string $typed): ?\DateTimeImmutable
    {
        $value = substr($typed, 0, 16);
        $time  = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);

        return $time !== false && $time->format('Y-m-d\TH:i') === $value && (int) $time->format('Y') >= 1970 ? $time : null;
    }

    // ── the stocktake's window ───────────────────────────────────────────

    /**
     * GET renders the list (one page of it), POST saves the quantities of that page. The address
     * carries the page and the column searches, also as the form's target — so the save comes back to
     * the page it was typed on.
     */
    #[Csrf]
    protected function editAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request   = DI::getRequest();
        $stocktake = $this->stocktakeAsked();
        if ($stocktake === null) {
            return $this->stocktakeRefuse('Inventur nicht gefunden');
        }
        $id      = (int) $stocktake->getId();
        $state   = StocktakeListing::sheet()->readRequest($request);
        $version = $stocktake->getVersion();
        $typed   = $errors = [];
        $error   = $base = '';
        if ($request->isPost()) {
            $post = $request->getPostParameters();
            if (!$this->stocktakeTokenOk($post, $id)) {
                return $this->stocktakeRefuse(self::STOCKTAKE_CONFLICT_MESSAGE);
            }
            $version = (int) ($post['version'] ?? 0);
            $base    = is_string($post['_dirty_base'] ?? null) && preg_match('/^[0-9a-f]{8}$/', $post['_dirty_base']) === 1 ? $post['_dirty_base'] : '';
            foreach (is_array($post['counted'] ?? null) ? $post['counted'] : [] as $variantId => $text) {
                if (is_int($variantId) && is_string($text)) {
                    $typed[$variantId] = mb_substr(trim($text), 0, 20);
                }
            }
            try {
                $this->stocktakeService()->enter($id, $version, $typed);

                return $this->stocktakeSaved($id, 'Inventur ' . $id . ' gespeichert', $state->query(['page' => $state->page]));
            } catch (StocktakeConflictException) {
                return $this->stocktakeRefuse(self::STOCKTAKE_CONFLICT_MESSAGE);
            } catch (InvalidStocktakeException $e) {
                $errors = $e->errors;
            } catch (\Doctrine\DBAL\Exception $e) {
                $error = self::stocktakeLockMessage($e);
            }
            // A rolled-back unit of work replaced the EntityManager — re-read for the display.
            $stocktake = $this->stocktakes()->find($id) ?? $stocktake;
        }

        $sheet  = (new StocktakeReader($this->em()))->sheet($stocktake);
        $found  = $sheet->matching(StocktakeListing::text($state->parsed('f_number')), StocktakeListing::text($state->parsed('f_name')));
        $paging = $state->paging(count($found));
        $rows   = array_slice($found, $paging->offset(), $paging->pageSize);
        $shown  = [];
        foreach ($rows as $row) {
            $shown[$row->variantId] = true;
        }
        // An error of an article that left the list meanwhile has no row — it stands above the list.
        $error = $error !== '' ? $error : implode(' ', array_unique(array_diff_key($errors, $shown)));
        $this->help->attach('Backend/StocktakeController/edit.help', self::STOCKTAKE_NS, ['open' => $stocktake->isOpen()], 'Hilfe: Inventur');

        return $this->stocktakePage('edit', [
            'stocktake'  => $stocktake,
            'sheet'      => $sheet,
            'rows'       => $rows,
            'paging'     => $paging,
            'definition' => $state->definition,
            'state'      => $state,
            'typed'      => $typed,
            'errors'     => array_intersect_key($errors, $shown),
            'error'      => $error,
            'version'    => $version,
            'dirtyBase'  => $base,
            'corrects'   => $stocktake->isOpen() ? $this->stocktakeService()->correctedBy($stocktake) : [],
            'findings'   => $stocktake->isOpen() ? StocktakeOpenWork::of($sheet, $stocktake->getCountTime()) : [],
            'entityCsrf' => DI::getCsrfService()->generateEntityToken('stocktake', $id),
        ]);
    }

    // ── close / discard ──────────────────────────────────────────────────

    /** «Inventur abschliessen …» — the question (GET) and the closing (POST). */
    #[Csrf]
    protected function confirmCloseAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        return $this->stocktakeConfirm('confirmClose', function (int $id, int $version): string {
            if ($this->stocktakeGoLivePending()) {
                throw new StocktakeRefusedException(self::stocktakeGoLiveMessage('Abschliessen'));
            }
            $this->stocktakeService()->book($id, $version);

            return 'Inventur ' . $id . ' abgeschlossen';
        });
    }

    /** «Verwerfen …» — the question (GET) and the discarding (POST). */
    #[Csrf]
    protected function confirmDiscardAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        return $this->stocktakeConfirm('confirmDiscard', function (int $id, int $version): string {
            $this->stocktakeService()->discard($id, $version);

            return 'Inventur ' . $id . ' verworfen';
        });
    }

    /** @param callable(int, int): string $settle closes or discards (id, version), answers the flash */
    private function stocktakeConfirm(string $template, callable $settle): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request   = DI::getRequest();
        $stocktake = $this->stocktakeAsked();
        if ($stocktake === null) {
            return $this->stocktakeRefuse('Inventur nicht gefunden');
        }
        $id    = (int) $stocktake->getId();
        $error = '';
        if (!$stocktake->isOpen()) {
            return $this->stocktakeRefuse('Inventur ' . $id . ' ist nicht mehr offen.');
        }
        if ($request->isPost()) {
            $post = $request->getPostParameters();
            if (!$this->stocktakeTokenOk($post, $id)) {
                return $this->stocktakeRefuse(self::STOCKTAKE_CONFLICT_MESSAGE);
            }
            try {
                return $this->stocktakeSaved($id, $settle($id, (int) ($post['version'] ?? 0)));
            } catch (StocktakeConflictException) {
                return $this->stocktakeRefuse(self::STOCKTAKE_CONFLICT_MESSAGE);
            } catch (StocktakeRefusedException $e) {
                $error = $e->getMessage();
            } catch (\Doctrine\DBAL\Exception $e) {
                $error = self::stocktakeLockMessage($e);
            }
            $stocktake = $this->stocktakes()->find($id) ?? $stocktake;
        }
        $sheet   = (new StocktakeReader($this->em()))->sheet($stocktake);
        $blocked = '';
        if ($template === 'confirmClose') {
            $blocked = $this->stocktakeGoLivePending() ? self::stocktakeGoLiveMessage('Abschliessen') : (string) $this->stocktakeService()->closingBlocked($stocktake, $sheet);
        }

        return $this->stocktakePage($template, [
            'stocktake'  => $stocktake,
            'sheet'      => $sheet,
            'error'      => $error !== '' ? $error : $blocked,
            'blocked'    => $blocked !== '',
            'entityCsrf' => DI::getCsrfService()->generateEntityToken('stocktake', $id),
        ]);
    }

    // ── prints ───────────────────────────────────────────────────────────

    /** `?id=…&doc=count|valued` — inline. The count list only while the stocktake is open. */
    protected function pdfAction(): BytesResponse|RedirectResponse
    {
        $stocktake = $this->stocktakeAsked();
        $doc       = DI::getRequest()->getGetParameter('doc');
        if ($stocktake === null || !in_array($doc, ['count', 'valued'], true) || ($doc === 'count' && !$stocktake->isOpen())) {
            return $this->redirect($this->stocktakeListBase() . '/list');
        }
        try {
            $issuer = (new CurrentMandator($this->em()))->find()?->getName() ?? '';
        } catch (MandatorUnavailableException) {
            $issuer = '';
        }
        $sheet     = (new StocktakeReader($this->em()))->sheet($stocktake);
        $printedAt = (new \DateTimeImmutable())->format('d.m.Y H:i');
        $pdf       = $doc === 'count'
            ? StocktakePdf::countSheet($stocktake, $sheet, $issuer, $printedAt)
            : StocktakePdf::valuedList($stocktake, $sheet, $issuer, $printedAt);

        return $this->bytes($pdf->output(), StocktakePdf::fileName($doc === 'count' ? 'Zählliste' : 'Inventurliste', $stocktake), 'application/pdf');
    }

    // ── answers ──────────────────────────────────────────────────────────

    private function stocktakeAsked(): ?Stocktake
    {
        $id = (int) DI::getRequest()->getGetParameter('id');

        return $id > 0 ? $this->stocktakes()->find($id) : null;
    }

    /** @param array<string, mixed> $post */
    private function stocktakeTokenOk(array $post, int $id): bool
    {
        return DI::getCsrfService()->validateEntityToken(is_string($post['entity_csrf'] ?? null) ? trim($post['entity_csrf']) : '', 'stocktake', $id);
    }

    /**
     * A full page or a window's content other than the list (the article window's model).
     *
     * @param array<string, mixed> $context
     */
    private function stocktakePage(string $template, array $context): HtmlResponse
    {
        $response = $this->html($context + [
            'window'     => ListDefinition::isFetch(DI::getRequest()),
            'actionBase' => $this->stocktakeListBase(),
        ]);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials($template, 'Backend/StocktakeController', self::STOCKTAKE_NS);

        return $response;
    }

    /**
     * The answer to every write (ADR-047): the stocktake as it stands now in the window the write came
     * from, and the list behind it reloads. Without the script: flash and the stocktake as a page.
     */
    private function stocktakeSaved(int $id, string $flash, string $query = ''): FetchResponse|RedirectResponse
    {
        $url = $this->stocktakeListBase() . '/edit?id=' . $id . ($query !== '' ? '&' . $query : '');
        if (!ListDefinition::isFetch(DI::getRequest())) {
            $this->messageService->pushFlashAfterRedirect('success', $flash);

            return $this->redirect($url, 303);
        }
        $this->messageService->pushFlash('success', $flash);

        return $this->fetch()->setStatus('success')
            ->addCommand('open-window', ['url' => $url, 'replace' => true])
            ->addCommand('refresh-region', ['name' => StocktakeListing::definition()->region()]);
    }

    private function stocktakeRefuse(string $message): FetchResponse|RedirectResponse
    {
        if (ListDefinition::isFetch(DI::getRequest())) {
            return $this->fetchError($message);
        }
        $this->messageService->pushFlashAfterRedirect('error', $message);

        return $this->redirect($this->stocktakeListBase() . '/list', 303);
    }

    /**
     * A lock conflict (deadlock, lock wait timeout) in words — nothing was written; any other database
     * failure is thrown on. Searched along `getPrevious()` (DOCTRINE-TX-005).
     */
    private static function stocktakeLockMessage(\Doctrine\DBAL\Exception $e): string
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof \Doctrine\DBAL\Exception\RetryableException) {
                return self::STOCKTAKE_LOCK_MESSAGE;
            }
        }
        throw $e;
    }
}
