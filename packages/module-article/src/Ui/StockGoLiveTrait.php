<?php
namespace Z77\Module\Article\Ui;

use Z77\Core\DI,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Http\Response\RedirectResponse,
    Z77\Core\Http\WindowOrigin,
    Z77\Module\Article\Stock\StockGoLive,
    Z77\Module\Article\Stock\StockPendingGroup,
    Z77\Module\Article\Stock\StockResyncResult,
    Z77\Module\Article\Stock\StockSourceLinks,
    Z77\Module\Article\Stock\StockSources,
    Z77\Shared\Attributes\Csrf,
    Z77\Shared\Listing\ListDefinition
;

/**
 * The step «Lager in Betrieb nehmen» of Lager › Bestand (P7b stage 4, p7b-stock-plan.md §6.5 point
 * 1, §8 B1, §11; board «Lager · 1») — part of {@see StockControllerTrait}:
 *
 *   - the bar above the list (`_goLiveStep`) while open documents are missing in the journal
 *     ({@see StockGoLive::pending()}); nothing is recorded, so it disappears by itself;
 *   - `confirm-go-live` — the last look as a WINDOW (ADR-047, the model of «Journal verbuchen»): how
 *     many documents are reserved, how many taken from the stock, one green button. A window and
 *     not a modal dialog because the result may link documents, which open as windows;
 *   - `go-live` — the POST (`#[Csrf]`): one run of {@see StockGoLive::run()}. Everything taken → the
 *     flash, the window closes, the list reloads. Else the window shows the RESULT: how many are in, the
 *     documents that failed with the reason and a link that opens them, how many are left because
 *     the run's time was up, and the button again — a repeat takes what is still missing.
 *
 * Reached by whoever reaches the screen (module role ADMIN). No JavaScript of its own (Rule 7).
 */
trait StockGoLiveTrait
{
    private function stockGoLive(): StockGoLive
    {
        return new StockGoLive($this->em(), StockSources::fromModules(DI::getModuleManager()));
    }

    /** The last look — and, without the script, the page the bar's link opens. */
    protected function confirmGoLiveAction(): HtmlResponse
    {
        return $this->stockGoLivePage('confirmGoLive', ['groups' => $this->stockGoLive()->pending()]);
    }

    #[Csrf]
    protected function goLiveAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request = DI::getRequest();
        if (!$request->isPost()) {
            return $this->redirect($this->stockListBase() . '/list', 303);
        }
        $results = $this->stockGoLive()->run(DI::getAuthService()->getCurrentUser()->getUserName());
        $taken   = array_sum(array_map(static fn(StockResyncResult $r): int => $r->taken, $results));
        $origin  = WindowOrigin::of($request);
        $region  = str_starts_with($origin, 'region:') ? substr($origin, strlen('region:')) : null;
        if (array_filter($results, static fn(StockResyncResult $r): bool => !$r->isComplete()) !== []) {
            $response = $this->stockGoLivePage('goLiveResult', ['result' => $this->stockGoLiveResult($results)]);
            if ($region !== null) {
                $response->addCommand('refresh-region', ['name' => $region]);   // what was taken already shows in the list behind
            }

            return $response;
        }

        $flash = 'Lager in Betrieb genommen' . ($taken > 0 ? ' — ' . StockPendingGroup::number($taken) . ' ' . $this->stockGoLiveNoun($results) . ' übernommen.' : '.');
        if (!ListDefinition::isFetch($request)) {
            $this->messageService->pushFlashAfterRedirect('success', $flash);

            return $this->redirect($this->stockListBase() . '/list', 303);
        }
        $this->messageService->pushFlash('success', $flash);
        $response = $this->fetch()->setStatus('success')->addCommand('close-window');
        if ($region !== null) {
            $response->addCommand('refresh-region', ['name' => $region]);
        }

        return $response;
    }

    /**
     * The run for the result window: the figures over every source, each failure with the words and the
     * window address of its document ({@see StockSourceLinks}).
     *
     * @param array<string, StockResyncResult> $results
     * @return array{taken: int, left: int, noun: string, failures: list<array{label: string, url: string, reason: string}>}
     */
    private function stockGoLiveResult(array $results): array
    {
        $links    = StockSourceLinks::fromModules(DI::getModuleManager());
        $failures = [];
        foreach ($results as $type => $result) {
            $documents = $result->failures !== [] && isset($links[$type]) ? $links[$type]->documents($this->em(), array_column($result->failures, 'ref')) : [];
            foreach ($result->failures as $failure) {
                $failures[] = [
                    'label'  => $documents[$failure['ref']]['label'] ?? 'Beleg ' . $failure['ref'],
                    'url'    => $documents[$failure['ref']]['href'] ?? '',
                    'reason' => $failure['message'],
                ];
            }
        }

        return [
            'taken'    => array_sum(array_map(static fn(StockResyncResult $r): int => $r->taken, $results)),
            'left'     => array_sum(array_map(static fn(StockResyncResult $r): int => $r->left, $results)),
            'noun'     => $this->stockGoLiveNoun($results),
            'failures' => $failures,
        ];
    }

    /** @param array<string, mixed> $context */
    private function stockGoLivePage(string $template, array $context): HtmlResponse
    {
        $request = DI::getRequest();
        // The list's help explains the step: in the window's title bar, as a page in the top bar.
        $this->help->attach('Backend/StockController/list.help', self::STOCK_NS, [], 'Hilfe: Bestand');
        $response = $this->html($context + [
            'window'     => ListDefinition::isFetch($request),
            'origin'     => WindowOrigin::of($request),
            'actionBase' => $this->stockListBase(),
        ]);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials($template, 'Backend/StockController', self::STOCK_NS);

        return $response;
    }

    /** @param array<string, StockResyncResult> $results the word for what the run took — one source: its own word */
    private function stockGoLiveNoun(array $results): string
    {
        $taken   = array_sum(array_map(static fn(StockResyncResult $r): int => $r->taken, $results));
        $sources = StockSources::fromModules(DI::getModuleManager());
        $type    = array_key_first($results);

        return count($results) === 1 && isset($sources[$type]) ? $sources[$type]->noun($taken) : ($taken === 1 ? 'Beleg' : 'Belege');
    }
}
