<?php
namespace Z77\Module\Debtor\Ui;

use Doctrine\DBAL\Exception as DBALException,
    Z77\Core\DI,
    Z77\Core\Http\Response\BytesResponse,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Http\Response\RedirectResponse,
    Z77\Module\Debtor\Accounting\AccountingRefusedException,
    Z77\Module\Debtor\Entities\DunningNotice,
    Z77\Module\Debtor\Mail\DocumentMailer,
    Z77\Module\Debtor\Mail\DunningMails,
    Z77\Module\Debtor\Pdf\DunningPdf,
    Z77\Module\Debtor\Repositories\DunnedInvoice,
    Z77\Module\Debtor\Repositories\DunnedSearch,
    Z77\Module\Debtor\Services\DebtorCurrency,
    Z77\Module\Debtor\Services\DebtorException,
    Z77\Module\Debtor\Services\DunningService,
    Z77\Module\Debtor\Services\LockConflict,
    Z77\Shared\Attributes\Csrf,
    Z77\Shared\Listing\ColumnChoice,
    Z77\Shared\Listing\ListDefinition,
    Z77\Shared\Money\AmountFormat,
    Z77\Shared\Money\Money
;

/**
 * «Mahnungen» — the dunning screen (P4 part 3, plan §6.5; rebuilt on three tabs 2026-12-09 — the
 * owner's decisions F1–F11, debtor.md), mounted by a thin host controller in the backend (ADR-018
 * pattern): `use DunningControllerTrait` + a one-line layout config delegating to
 * {@see DunningLayout::config()}. In the navigation under «Auftragswesen» (ADR-050), URL group
 * `finance`.
 *
 *   - `list` — three TABS (`?view=`, {@see DunningListing}), the toolbar fragment carries them with
 *     their counts, then the tab's tools, the help at its end:
 *       - «Fällig» (the default, F8): the due list as of the Stichtag (`as_of`, today by default — a
 *         GET form in the toolbar), each row pre-ticked; «Mahnlauf starten» in the selection bar
 *         above it (green — it posts). Sort and «Spalten», no column search (F10);
 *       - «Gemahnt»: one row per dunned invoice with its latest notice and something open on it or
 *         its fees (F5), the open amount TODAY (F9), «Versand» from the outbox, «nächste Stufe» as
 *         text (F11 «letzte Stufe»); the row ⋮ = the notice's actions; the selection + «Per E-Mail
 *         senden …» (F3, a secondary button — it posts nothing itself); filters «Mahnlauf»,
 *         «Versand», «Stufe»;
 *       - «Erledigt» (the last tab, read only): nothing open on the invoice and its fees; how it was
 *         settled (F6) and when; filters «Zeitraum» (F7) and «Wie»;
 *   - `run` — the POST (`#[Csrf]`): `DunningService::run()` — the notices and the fee documents in
 *     one unit of work; answered with «Gemahnt» filtered on the new run (F4), a refusal back on
 *     «Fällig»; the flash either way;
 *   - `notice-pdf` — one notice as PDF, inline (`?id=`);
 *   - `notice-actions` — a «Gemahnt» row's ⋮ (MENU-001): «Rechnung öffnen», «Mahnung als PDF
 *     öffnen», «Per E-Mail senden …» / «Erneut senden …», «Gebühren-Beleg n öffnen»;
 *   - `confirm-notice-mail` / `notice-mail` — ONE notice by e-mail (owner 2026-11-13): the shared
 *     confirmation page (`Backend/DocumentMail/confirm`) and its POST (`#[Csrf]`);
 *   - `confirm-notices-mail` / `notices-mail` — the TICKED notices of «Gemahnt» by e-mail (F3): a
 *     confirmation page naming what is sent, skipped and already covered, and its POST (`#[Csrf]`)
 *     — every id judged again on the server (Rule 7): still the latest notice of an invoice with
 *     something open, not covered by a mail already, an address on the invoice.
 *
 * Page forms (Rule 7); the row ⋮ needs core.js (MENU-001) — without the script the notice PDF stays
 * reachable from the invoice's mask («Mahnungen»). Every write goes through {@see DunningService};
 * a mail through the outbox.
 */
trait DunningControllerTrait
{
    /** Template namespace of this fragment. */
    private const DUNNING_NS = 'Z77\Module\Debtor';

    /** URL root of THIS mount — every link and form is built from it. */
    protected function dunningListBase(): string
    {
        return '/backend/finance/dunning';
    }

    /** The one write path; the session actor. A harness host overrides it with a named actor. */
    private function dunningService(): DunningService
    {
        return new DunningService($this->em());
    }

    protected function listAction(): HtmlResponse
    {
        $request = DI::getRequest();
        $view    = DunningListing::viewOf($request->getGetParameter('view'));
        $fetch   = ListDefinition::isFetch($request);
        $today   = new \DateTimeImmutable('today');
        $service = $this->dunningService();
        $context = [
            'view'        => $view,
            'views'       => DunningListing::VIEWS,
            'due'         => [],
            'asOf'        => $today,
            'notice'      => null,
            'rows'        => [],
            'paging'      => null,
            'deliveries'  => [],
            'outlook'     => [],
            'levels'      => [],
            'runOptions'  => [],
            'stageOptions' => [],
            'mailable'    => false,
            'region'      => DunningListing::dunnedDefinition(DebtorCurrency::base())->region(),
            'actionBase'  => $this->dunningListBase(),
            'invoiceBase' => '/backend/finance/invoice',
            'fmt'         => static fn(?Money $m) => AmountFormat::of($m),
        ];
        $levels = [];
        foreach ($service->allLevels() as $level) {
            $levels[$level->getCode()] = $level->getLabel();
        }
        $context['levels'] = $levels;

        if ($view === DunningListing::VIEW_DUE) {
            // «Fällig» (F10): computed in PHP, sorted in PHP, every row on one page — each is pre-ticked for the run.
            $definition = ColumnChoice::apply(DunningListing::dueDefinition());
            $state      = $definition->readRequest($request);
            $asOf       = self::dunningDay($state->extra('as_of'));
            try {
                $context['due'] = DunningListing::sortDue($service->dueList($asOf), $state);
            } catch (DebtorException $e) {
                $context['notice'] = $e->getMessage();
            }
            $context['asOf'] = $asOf;
        } elseif ($view === DunningListing::VIEW_DUNNED) {
            $definition = ColumnChoice::apply(DunningListing::dunnedDefinition(DebtorCurrency::base()));
            $state      = $definition->readRequest($request);
            $mails      = $this->dunningMails();
            $mailable   = $mails->mailer()->available();
            // «Versand» (F3): the outbox is module-mailing's — asked for the latest notices, never joined.
            $covered = null;
            if ($state->extra('sent') !== '' && $mailable) {
                $covered = array_keys(array_filter(
                    $mails->deliveries($service->latestNoticeIds(DunnedSearch::TAB_DUNNED)),
                    static fn(array $rows) => DocumentMailer::isCovered($rows)
                ));
            }
            $search = DunningListing::dunnedSearch($state, $covered);
            $total  = $service->countDunned($search);
            $paging = $state->paging($total);
            $rows   = $total === 0 ? [] : $service->dunned($search, $paging->offset(), $paging->pageSize);
            $runOptions = ['' => 'Alle'];
            $runs       = $service->recentRuns(30, $state->extra('run') !== '' ? (int) $state->extra('run') : null);
            $dates      = array_count_values(array_map(static fn(array $r) => $r['date']->format('Y-m-d'), $runs));
            foreach ($runs as $id => $run) {
                // Two runs on one day (a correction) are told apart by the time they were started.
                $runOptions[(string) $id] = $run['date']->format('d.m.Y') . ($dates[$run['date']->format('Y-m-d')] > 1 ? ' (' . $run['at']->format('H:i') . ')' : '');
            }
            $context = array_merge($context, [
                'rows'         => $rows,
                'paging'       => $paging,
                'deliveries'   => $mails->deliveries(array_map(static fn(DunnedInvoice $d) => $d->noticeId, $rows)),
                'outlook'      => $service->outlook($rows, $today),
                'runOptions'   => $runOptions,
                'stageOptions' => ['' => 'Alle'] + $levels,
                'mailable'     => $mailable,
            ]);
        } else {
            $definition = ColumnChoice::apply(DunningListing::settledDefinition());
            $state      = $definition->readRequest($request);
            $search     = DunningListing::settledSearch($state, $today);
            $total      = $service->countDunned($search);
            $paging     = $state->paging($total);
            $context['rows']   = $total === 0 ? [] : $service->dunned($search, $paging->offset(), $paging->pageSize);
            $context['paging'] = $paging;
        }
        $context['definition'] = $definition;
        $context['state']      = $state;

        if (!$fetch) {
            // The tab counts (F8): «Fällig» as the list shows it (as of today on another tab), «Gemahnt»
            // unfiltered, none on «Erledigt». The toolbar only — a fetch of the region carries none.
            $context['counts'] = [
                DunningListing::VIEW_DUE    => $view === DunningListing::VIEW_DUE ? ($context['notice'] === null ? count($context['due']) : null) : $this->dunningDueCount($service, $today),
                DunningListing::VIEW_DUNNED => $service->countDunned(new DunnedSearch(DunnedSearch::TAB_DUNNED)),
            ];
            // The list's help (HELP-003): «Hilfe» at the right end of the toolbar — the page only.
            $this->help->attach(...self::dunningListHelp(), toolbar: true);
        }
        $response = $this->html($context);
        // The toolbar fragment (backend-screen.md §0): the tabs, then the tab's tools. The action cell
        // stays EMPTY — the run hangs on the selection (the board). A FETCH wants the list alone.
        if (!$fetch) {
            $this->layoutManager->addPartials('toolbar', 'Backend/DunningController', self::DUNNING_NS, 'hc2');
        }

        return $response;
    }

    /** How many invoices are due as of $today — the count of the tab «Fällig»; null when the due list refuses (no levels). */
    private function dunningDueCount(DunningService $service, \DateTimeImmutable $today): ?int
    {
        try {
            return count($service->dueList($today));
        } catch (DebtorException) {
            return null;
        }
    }

    /**
     * «Mahnlauf starten»: `as_of` + `doc[]` (invoice ids) → the run. Done → the tab «Gemahnt» filtered on
     * the new run (F4, owner 2026-12-09), the flash kept; refused → back on «Fällig» as of the day.
     */
    #[Csrf]
    protected function runAction(): RedirectResponse
    {
        $request = DI::getRequest();
        if (!$request->isPost()) {
            return $this->redirect($this->dunningListBase() . '/list', 303);
        }
        $post = $request->getPostParameters();
        $asOf = self::dunningDay((string) ($post['as_of'] ?? ''));
        $ids  = array_values(array_filter(array_map('intval', (array) ($post['doc'] ?? []))));
        try {
            $run   = $this->dunningService()->run($asOf, $ids);
            $fees  = count(array_filter($run->getNotices(), static fn($n) => $n->getFeeInvoice() !== null));
            $this->messageService->pushFlashAfterRedirect('success', 'Mahnlauf vom ' . $run->getRunDate()->format('d.m.Y') . ': ' . count($run->getNotices()) . ' Mahnungen erstellt, ' . $fees . ' Gebühren verbucht.');

            return $this->redirect($this->dunningListBase() . '/list?' . http_build_query(['view' => DunningListing::VIEW_DUNNED, 'run' => (int) $run->getId()]), 303);
        } catch (DebtorException | AccountingRefusedException $e) {
            $this->messageService->pushFlashAfterRedirect('error', 'Kein Mahnlauf: ' . $e->getMessage());
        } catch (DBALException $e) {
            // A deadlock or lock wait timeout: nothing was written — say so instead of a 500 (review 2026-10-13 H4).
            if (!LockConflict::is($e)) {
                throw $e;
            }
            $this->messageService->pushFlashAfterRedirect('error', 'Kein Mahnlauf: ' . LockConflict::MESSAGE);
        }

        return $this->redirect($this->dunningListBase() . '/list?as_of=' . $asOf->format('Y-m-d'), 303);
    }

    /** One notice as PDF, inline — rendered on request, never stored. */
    protected function noticePdfAction(): BytesResponse|RedirectResponse
    {
        $id     = (int) DI::getRequest()->getGetParameter('id');
        $notice = $id > 0 ? $this->dunningService()->notice($id) : null;
        if ($notice === null) {
            return $this->dunningNoticeMissing();
        }
        $level = $this->dunningService()->levelOf($notice);

        return $this->bytes(DunningPdf::of($notice, $level, $this->em())->output(), DunningPdf::fileName($notice, $level), 'application/pdf');
    }

    // ── the notice by e-mail (owner 2026-11-13) ─────────────────────────

    /**
     * A «Gemahnt» row's ⋮ (the board 5a): «Rechnung öffnen» (the window, a save reloads the list),
     * «Mahnung als PDF öffnen», «Per E-Mail senden …» (or «Erneut senden …» once one waits or went
     * out), «Gebühren-Beleg n öffnen» when the notice carries a fee.
     */
    protected function noticeActionsAction(): HtmlResponse|FetchResponse
    {
        $notice = $this->dunningNoticeOfRequest(DI::getRequest()->getGetParameter('id'));
        if ($notice === null) {
            return $this->fetchError('Mahnung nicht gefunden');
        }
        $mails    = $this->dunningMails();
        $response = $this->html([
            'notice'      => $notice,
            'actionBase'  => $this->dunningListBase(),
            'invoiceBase' => '/backend/finance/invoice',
            'region'      => DunningListing::dunnedDefinition(DebtorCurrency::base())->region(),
            'mailable'    => $mails->mailer()->available(),
            'again'      => DocumentMailer::isCovered($mails->deliveries([(int) $notice->getId()])[(int) $notice->getId()] ?? []),
        ]);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials('noticeActions', 'Backend/DunningController', self::DUNNING_NS);

        return $response;
    }

    /**
     * The dunning list's help (ADR-048) as the list attaches it — and the mail confirmations, which
     * have none of their own, inherit it (HELP-INHERIT-001).
     *
     * @return array{path: string, nameSpace: string, context: array, title: string}
     */
    private static function dunningListHelp(): array
    {
        return ['path' => 'Backend/DunningController/list.help', 'nameSpace' => self::DUNNING_NS, 'context' => [], 'title' => 'Hilfe: Mahnungen'];
    }

    /**
     * «Per E-Mail senden …» of one notice — the shared confirmation PAGE: the billing e-mail ON the
     * invoice, the subject of the kind `dunning` in the invoice's language, «Senden als», what went out
     * before (sending again is allowed). No address → «keine E-Mail-Adresse», no button.
     */
    protected function confirmNoticeMailAction(): HtmlResponse|RedirectResponse
    {
        $notice = $this->dunningNoticeOfRequest(DI::getRequest()->getGetParameter('id'));
        if ($notice === null) {
            return $this->dunningNoticeMissing();
        }
        $mails    = $this->dunningMails();
        $senders  = $this->dunningMailSenders();
        $reason   = DunningMails::skipReason($notice);
        $id       = (int) $notice->getId();
        // No help of its own (HELP-INHERIT-001): the dunning list's, which explains the mail; the page keeps its warnings.
        $this->help->inherit(...self::dunningListHelp());
        $response = $this->html([
            'documentName' => $this->dunningNoticeName($notice),
            'mail'         => $reason === null ? $mails->compose($notice, $senders->default()) : null,
            'reason'       => $reason,
            'addressNote'  => 'Die Adresse ist die Rechnungsadresse auf ' . $notice->getInvoice()->documentName() . '; ein fakturierter Beleg ändert sie nicht mehr.',
            'before'       => $mails->deliveries([$id])[$id] ?? [],
            'senders'      => $senders->viewModel(),
            'mailable'     => $mails->mailer()->available(),
            'mailReady'    => DocumentMailer::mailReady(),
            'action'       => $this->dunningListBase() . '/notice-mail',
            'hidden'       => ['id' => (string) $id],
            'cancelHref'   => $this->dunningListBase() . '/list?view=' . DunningListing::VIEW_DUNNED,
            'window'       => false,
        ]);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials('confirm', 'Backend/DocumentMail', self::DUNNING_NS);

        return $response;
    }

    /**
     * The POST (`#[Csrf]`): the notice re-read, the identity re-checked against the CURRENT user
     * (Rule 7), no address → refused with the reason; then ONE outbox mail (`DunningMails::queue()`,
     * source `dunning:<id>`, attachment `dunning-pdf:<id>`). Back to «Gemahnt» with the flash.
     */
    #[Csrf]
    protected function noticeMailAction(): RedirectResponse
    {
        $request = DI::getRequest();
        $post    = $request->isPost() ? $request->getPostParameters() : [];
        $notice  = $this->dunningNoticeOfRequest($post['id'] ?? null);
        if ($notice === null) {
            return $this->dunningNoticeMissing();
        }
        $list    = $this->dunningListBase() . '/list?view=' . DunningListing::VIEW_DUNNED;
        $name    = $this->dunningNoticeName($notice);
        $senders = $this->dunningMailSenders();
        $sender  = $senders->choose($post[\Z77\Shared\Mail\SenderIdentities::FIELD] ?? null);
        if ($sender === null) {
            $this->messageService->pushFlashAfterRedirect('error', 'Nichts wurde eingereiht: ' . ($senders->isEmpty() ? \Z77\Shared\Mail\SenderIdentities::MISSING : 'Der gewählte Absender gehört nicht zu deinem User.'));

            return $this->redirect($list, 303);
        }
        if (($reason = DunningMails::skipReason($notice)) !== null) {
            $this->messageService->pushFlashAfterRedirect('error', $name . ': ' . $reason . '. Keine E-Mail eingereiht.');

            return $this->redirect($list, 303);
        }
        $mails = $this->dunningMails();
        $id    = (int) $notice->getId();
        $again = DocumentMailer::isCovered($mails->deliveries([$id])[$id] ?? []);
        try {
            $mails->queue($notice, $this->dunningMailActor(), $sender, $senders->userId());
        } catch (\InvalidArgumentException | \RuntimeException $e) {   // a draft the outbox refused, no outbox
            $this->messageService->pushFlashAfterRedirect('error', 'Nichts wurde eingereiht: ' . $e->getMessage());

            return $this->redirect($list, 303);
        }
        $this->messageService->pushFlashAfterRedirect('success', $mails->mailer()->queuedMessage($name, $again));

        return $this->redirect($list, 303);
    }

    // ── the ticked notices of «Gemahnt» by e-mail (F3, owner 2026-12-09) ──────────────────

    /**
     * «Per E-Mail senden …» for the notices ticked in «Gemahnt» (`notice[]`, a GET of the selection
     * form) — a confirmation PAGE like the booking print's «Alle per E-Mail senden …»: how many get a
     * mail (to the billing e-mail ON the invoice, the subject in its language), which are skipped
     * (no address), which a mail covers already (waits or went out — sent again only through the
     * row's «Erneut senden …»), and the ticked ids that are no longer the latest notice of an open
     * invoice. «Senden als»; one button posts the ids.
     */
    protected function confirmNoticesMailAction(): HtmlResponse|RedirectResponse
    {
        $request = DI::getRequest();
        $back    = self::dunningBack($request->getGetParameter('back'));
        $asked   = self::dunningNoticeIdsOf($request->getGetParameter('notice'));
        if ($asked === []) {
            $this->messageService->pushFlashAfterRedirect('error', 'Keine Mahnung ausgewählt. In «Gemahnt» ankreuzen.');

            return $this->redirect($this->dunningListBase() . '/list?' . $back, 303);
        }
        $mails   = $this->dunningMails();
        $senders = $this->dunningMailSenders();
        [$send, $skip, $done, $stale] = $this->dunningMailPlan($asked, $mails);
        // No help of its own (HELP-INHERIT-001): the dunning list's «Per E-Mail senden …».
        $this->help->inherit(...self::dunningListHelp());
        $response = $this->html([
            'send'       => array_map(fn(DunningNotice $n) => ['notice' => $n, 'name' => $this->dunningNoticeName($n), 'mail' => $mails->compose($n, $senders->default())], $send),
            'skip'       => array_map(fn(DunningNotice $n) => $this->dunningNoticeName($n) . ' (' . DunningMails::skipReason($n) . ')', $skip),
            'done'       => array_map(fn(DunningNotice $n) => $this->dunningNoticeName($n), $done),
            'stale'      => $stale,
            'ids'        => implode(',', array_map(static fn(DunningNotice $n) => (int) $n->getId(), $send)),
            'back'       => $back,
            'mailable'   => $mails->mailer()->available(),
            'mailReady'  => DocumentMailer::mailReady(),
            'senders'    => $senders->viewModel(),
            'actionBase' => $this->dunningListBase(),
        ]);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials('confirmNoticesMail', 'Backend/DunningController', self::DUNNING_NS);

        return $response;
    }

    /**
     * The POST (`#[Csrf]`): the ids judged AGAIN (Rule 7 — {@see dunningMailPlan()}: still the latest
     * notice of an invoice with something open, not covered by a mail, an address on the invoice), the
     * identity re-checked against the CURRENT user; then one outbox mail per notice in ONE batch
     * (`DunningMails::queueAll()`). Back to «Gemahnt» as it was, with a flash naming what was left out.
     */
    #[Csrf]
    protected function noticesMailAction(): RedirectResponse
    {
        $request = DI::getRequest();
        $post    = $request->isPost() ? $request->getPostParameters() : [];
        $list    = $this->dunningListBase() . '/list?' . self::dunningBack($post['back'] ?? null);
        $asked   = self::dunningNoticeIdsOf(explode(',', is_string($post['ids'] ?? null) ? $post['ids'] : ''));
        if ($asked === []) {
            $this->messageService->pushFlashAfterRedirect('error', 'Nichts wurde eingereiht: keine Mahnung ausgewählt.');

            return $this->redirect($list, 303);
        }
        $senders = $this->dunningMailSenders();
        $sender  = $senders->choose($post[\Z77\Shared\Mail\SenderIdentities::FIELD] ?? null);
        if ($sender === null) {
            $this->messageService->pushFlashAfterRedirect('error', 'Nichts wurde eingereiht: ' . ($senders->isEmpty() ? \Z77\Shared\Mail\SenderIdentities::MISSING : 'Der gewählte Absender gehört nicht zu deinem User.'));

            return $this->redirect($list, 303);
        }
        $mails = $this->dunningMails();
        [$send, $skip, $done, $stale] = $this->dunningMailPlan($asked, $mails);
        $queued = [];
        if ($send !== []) {
            try {
                $queued = $mails->queueAll($send, $this->dunningMailActor(), $sender, $senders->userId())['queued'];
            } catch (\InvalidArgumentException | \RuntimeException $e) {   // a draft the outbox refused, no outbox
                $this->messageService->pushFlashAfterRedirect('error', 'Nichts wurde eingereiht: ' . $e->getMessage());

                return $this->redirect($list, 303);
            }
        }
        $count   = count($queued);
        $rate    = $mails->mailer()->rate();
        $message = $count === 0 ? 'Keine E-Mail eingereiht.' : ($count === 1 ? '1 E-Mail' : $count . ' E-Mails') . ' im Postausgang' . ($rate !== '' ? ', Versand ' . $rate : '') . '.';
        if ($skip !== []) {
            $message .= ' Ohne E-Mail-Adresse übersprungen: ' . implode(', ', array_map(fn(DunningNotice $n) => $this->dunningNoticeName($n), $skip)) . '.';
        }
        if ($done !== []) {
            $message .= ' Bereits versendet oder im Postausgang: ' . implode(', ', array_map(fn(DunningNotice $n) => $this->dunningNoticeName($n), $done)) . '.';
        }
        if ($stale > 0) {
            $message .= ' ' . ($stale === 1 ? '1 Mahnung ist' : $stale . ' Mahnungen sind') . ' nicht mehr offen gemahnt, ausgelassen.';
        }
        $this->messageService->pushFlashAfterRedirect($count === 0 ? 'error' : 'success', $message);

        return $this->redirect($list, 303);
    }

    /**
     * The server's judgement of ticked notice ids (Rule 7): only the LATEST notice of an invoice that
     * is still in «Gemahnt» counts (`DunningService::openNotices()` — an older notice, a settled
     * invoice, an unknown id are `stale`); of those, a notice whose mail waits or went out is `done`
     * (sent again only one at a time, «Erneut senden …»), one without a deliverable address `skip`.
     *
     * @param list<int> $ids
     * @return array{0: list<DunningNotice>, 1: list<DunningNotice>, 2: list<DunningNotice>, 3: int} send, skip, done, stale
     */
    private function dunningMailPlan(array $ids, DunningMails $mails): array
    {
        $open       = $this->dunningService()->openNotices($ids);
        $deliveries = $mails->deliveries(array_map(static fn(DunningNotice $n) => (int) $n->getId(), $open));
        $send = $skip = $done = [];
        foreach ($open as $notice) {
            if (DocumentMailer::isCovered($deliveries[(int) $notice->getId()] ?? [])) {
                $done[] = $notice;
            } elseif (DunningMails::skipReason($notice) !== null) {
                $skip[] = $notice;
            } else {
                $send[] = $notice;
            }
        }

        return [$send, $skip, $done, count($ids) - count($open)];
    }

    /** @return list<int> the positive ids of a request value (`notice[]` or the posted list), at most 500 */
    private static function dunningNoticeIdsOf(mixed $value): array
    {
        $ids = [];
        foreach (is_array($value) ? $value : [] as $raw) {
            if (is_scalar($raw) && preg_match('/^\s*([1-9]\d{0,9})\s*$/', (string) $raw, $m) === 1) {
                $ids[] = (int) $m[1];
            }
        }

        return array_slice(array_values(array_unique($ids)), 0, 500);
    }

    /**
     * The query of «Gemahnt» to return to — only the keys that list carries (its filters, its column
     * search, sort and page), each a short scalar; the tab always. Never a path, never another key.
     */
    private static function dunningBack(mixed $value): string
    {
        $query = [];
        if (is_string($value) && strlen($value) <= 1000) {
            parse_str($value, $query);
        }
        $keep = ['view' => DunningListing::VIEW_DUNNED];
        foreach ($query as $key => $val) {
            if (is_string($key) && preg_match('/^(run|sent|stage|sort|dir|page|f_[a-z_]{1,30})$/', $key) === 1 && is_string($val) && strlen($val) <= 80) {
                $keep[$key] = $val;
            }
        }

        return http_build_query($keep);
    }

    /** The notice a request value names, or null. */
    private function dunningNoticeOfRequest(mixed $value): ?DunningNotice
    {
        $id = is_scalar($value) && preg_match('/^\s*([1-9]\d{0,9})\s*$/', (string) $value, $m) === 1 ? (int) $m[1] : 0;

        return $id > 0 ? $this->dunningService()->notice($id) : null;
    }

    private function dunningNoticeMissing(): RedirectResponse
    {
        $this->messageService->pushFlashAfterRedirect('error', 'Mahnung nicht gefunden');

        return $this->redirect($this->dunningListBase() . '/list?view=' . DunningListing::VIEW_DUNNED, 303);
    }

    /** «Zahlungserinnerung zu Rechnung 26100012» — the level's label (its code when the ladder lost it) and the invoice. */
    private function dunningNoticeName(DunningNotice $notice): string
    {
        return ($this->dunningService()->levelOf($notice)?->getLabel() ?? $notice->getLevelCode()) . ' zu ' . $notice->getInvoice()->documentName();
    }

    /** The mail side of the notice; a harness host replaces it. */
    private function dunningMails(): DunningMails
    {
        return new DunningMails($this->em());
    }

    /** The logged-in user's sender identities («Senden als»); a harness host hands in a user. */
    private function dunningMailSenders(): \Z77\Shared\Mail\SenderIdentities
    {
        return \Z77\Shared\Mail\SenderIdentities::ofCurrentUser();
    }

    /** Who queued the mail (the outbox row's `created_by`); a harness host names one. */
    private function dunningMailActor(): string
    {
        return \Z77\Module\Debtor\Services\Actor::current();
    }

    /** `Y-m-d` from the request, today when absent or unreadable. */
    private static function dunningDay(string $raw): \DateTimeImmutable
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($raw));

        return $day !== false && $day->format('Y-m-d') === trim($raw) ? $day : new \DateTimeImmutable('today');
    }
}
