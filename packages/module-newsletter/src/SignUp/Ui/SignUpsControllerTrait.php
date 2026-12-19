<?php

namespace Z77\Module\Newsletter\SignUp\Ui;

use Z77\Core\DI;
use Z77\Core\Http\Response\FetchResponse;
use Z77\Core\Http\Response\HtmlResponse;
use Z77\Core\Http\Response\RedirectResponse;
use Z77\Core\Http\WindowOrigin;
use Z77\Module\Mailing\Entities\OutboxMail;
use Z77\Module\Newsletter\SignUp\Entities\SignUpMail;
use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest;
use Z77\Module\Newsletter\SignUp\Repositories\SignUpRequestRepository;
use Z77\Module\Newsletter\SignUp\SignUpHandOver;
use Z77\Module\Newsletter\SignUp\SignUpHandOvers;
use Z77\Module\Newsletter\SignUp\SignUpRefused;
use Z77\Module\Newsletter\SignUp\SignUpRequests;
use Z77\Module\Newsletter\SignUp\SignUpStatus;
use Z77\Shared\Attributes\Csrf;
use Z77\Shared\Listing\ColumnChoice;
use Z77\Shared\Listing\ListDefinition;

/**
 * Newsletter › Anmeldungen (ADR-064 decision 12, build plan stage 5; board `AnmeldungListe`, owner 2026-12-18)
 * — the public sign-ups and what the operator can do with one whose click is missing or whose sign-up failed.
 * Mounted by a thin host controller in the backend (ADR-018): `use SignUpsControllerTrait` + a one-line layout
 * config delegating to {@see SignUpsLayout::config()}; URL `/backend/newsletter/newsletter-sign-ups/…`.
 *
 *   - `list` / `done` — the tabs «Offen» and «Erledigt» as standard lists ({@see SignUpListing}); the four
 *     statuses are {@see SignUpStatus}, the words {@see SignUpWords};
 *   - toolbar: the tabs, the filter «Status ▾» («Offen» only), the filter «Anmeldung für ▾» where more than one
 *     thing can be signed up for, then the help. The action cell is EMPTY: a sign-up comes from a form only;
 *   - `actions` — the ⋮ of an open request: {@see signUpActions()}, the same set the window offers;
 *   - `detail` — the read-only WINDOW (ADR-047): the facts, what was typed, «Verlauf»;
 *   - `release` — «Freigeben …» with the mandatory origin; `resend` — «Mail erneut senden …»; `repeat` —
 *     «Nochmals versuchen …»; `discard` — «Verwerfen …»: GET the window, POST (`#[Csrf]` + the entity token)
 *     the step ({@see SignUpRequests}).
 *
 * WHO may do what is the backend config's role per action of the host (plan S11): an item whose action the
 * user's role does not reach is not shown, and `AccessGuard` refuses the address itself. No JavaScript of its
 * own (Rule 7). The using class MUST provide (via its host base): `html()`, `fetch()`, `fetchError()`,
 * `redirect()`, `em()`, `$layoutManager`, `$messageService`, `$help`.
 */
trait SignUpsControllerTrait
{
    private const SIGN_UP_GONE    = 'Diese Anmeldung gibt es nicht mehr — die Liste neu laden.';
    private const SIGN_UP_CHANGED = 'Die Anmeldung wurde inzwischen geändert — bitte neu laden.';
    private const SIGN_UP_TOKEN   = 'signUpRequest';

    /** URL root of THIS mount — every link of the fragment is built from it. */
    protected function signUpsBase(): string
    {
        return SignUpsLayout::BASE;
    }

    private function signUpRepository(): SignUpRequestRepository
    {
        return $this->em()->getRepository(SignUpRequest::class);
    }

    /** The installation's service — a harness hands in its own. */
    protected function signUpRequests(): SignUpRequests
    {
        return SignUpRequests::create();
    }

    /** @return array<string, string> hand-over key => title, as registered */
    private function signUpTitles(): array
    {
        return array_map(static fn(SignUpHandOver $handOver): string => $handOver->title(), SignUpHandOvers::fromModules(DI::getModuleManager())->all());
    }

    // ── the two lists ────────────────────────────────────────────────────

    /** Tab «Offen» — with the user's chosen columns («Spalten», `ColumnChoice::apply()`). */
    protected function listAction(): HtmlResponse
    {
        $titles = $this->signUpTitles();

        return $this->signUpsPage(ColumnChoice::apply(SignUpListing::openDefinition($titles)), $titles, false);
    }

    /** Tab «Erledigt» — read only, its own choice of columns. */
    protected function doneAction(): HtmlResponse
    {
        $titles = $this->signUpTitles();

        return $this->signUpsPage(ColumnChoice::apply(SignUpListing::doneDefinition($titles)), $titles, true);
    }

    /** @param array<string, string> $titles */
    private function signUpsPage(ListDefinition $definition, array $titles, bool $done): HtmlResponse
    {
        $request    = DI::getRequest();
        $now        = new \DateTimeImmutable();
        $state      = $definition->readRequest($request);
        $search     = SignUpListing::search($state, $done);
        $repository = $this->signUpRepository();
        $total      = $repository->countSearch($search, $now);
        $paging     = $state->paging($total);
        $rows       = $total === 0 ? [] : $repository->search($search, $now, $paging->offset(), $paging->pageSize);
        $page       = !ListDefinition::isFetch($request);

        if ($page) {   // BEFORE html(), for the page only (HELP-003)
            $this->help->attach(SignUpsLayout::TPL . '/list.help', SignUpsLayout::NS, [], 'Hilfe: Anmeldungen', toolbar: true);
        }
        $response = $this->html([
            'rows'       => array_map(static fn(array $row): array => $row + ['status' => SignUpStatus::of($row['request'], $now)], $rows),
            'titles'     => $titles,
            'definition' => $definition,
            'state'      => $state,
            'paging'     => $paging,
            'signUpTab'  => $done ? 'done' : 'list',
            'listRegion' => $definition->region(),
            'actionBase' => $this->signUpsBase(),
        ]);
        if ($done) {
            // Its own page body (the layout pins `main` to the open ones): replaced in both modes, so a
            // region load answers this list, not the pinned one.
            $this->layoutManager->removeSection('main');
            $this->layoutManager->addPartials('done', SignUpsLayout::TPL, SignUpsLayout::NS);
        }
        if ($page) {
            $this->layoutManager->addPartials('toolbar', SignUpsLayout::TPL, SignUpsLayout::NS, 'hc2');
        }

        return $response;
    }

    // ── what can be done with a request ──────────────────────────────────

    /** An open request's ⋮ — only the `.be-menu` items. */
    protected function actionsAction(): HtmlResponse|FetchResponse
    {
        $row = $this->signUpRepository()->fresh($this->signUpId());
        if ($row === null) {
            return $this->fetchError(self::SIGN_UP_GONE);
        }
        $response = $this->html([
            'signUp'     => $row,
            'actions'    => $this->signUpActions($row),
            'region'     => SignUpListing::openDefinition([])->region(),
            'actionBase' => $this->signUpsBase(),
        ]);
        // Appended, not swapped: as a PAGE the kernel answers 303 to the list (MODAL-PAGE-001).
        $this->layoutManager->addPartials('actions', SignUpsLayout::TPL, SignUpsLayout::NS);

        return $response;
    }

    /**
     * What the status allows (board: wartet → release, resend; nicht bestätigt → release; Fehler → repeat,
     * discard; erledigt → nothing), the hand-over allows (a release) and the user's role reaches.
     *
     * @return list<string> action segments of this screen, in the order shown
     */
    private function signUpActions(SignUpRequest $row): array
    {
        $now     = new \DateTimeImmutable();
        $actions = match (true) {
            $row->getState() === SignUpRequest::STATE_PENDING         => $row->getExpiresAt() > $now ? ['release', 'resend'] : ['release'],
            SignUpStatus::of($row, $now) === SignUpStatus::ERROR      => ['repeat', 'discard'],
            default                                                   => [],   // erledigt, or being carried out this moment
        };
        if (in_array('release', $actions, true) && $this->signUpRequests()->releaseRefusal($row) !== null) {
            $actions = array_values(array_diff($actions, ['release']));
        }
        $auth = DI::getAuthService();

        return array_values(array_filter($actions, static fn(string $action): bool => $auth->canReach($auth->getCurrentUser(), ...[...SignUpsLayout::ROUTE, $action])));
    }

    // ── the window ───────────────────────────────────────────────────────

    /** «Öffnen» (⋮, the lock): the request, read only — the visitor typed it, nobody changes it. */
    protected function detailAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $row = $this->signUpRepository()->fresh($this->signUpId());
        if ($row === null) {
            return $this->signUpsRefuse(self::SIGN_UP_GONE);
        }
        $status = SignUpStatus::of($row, new \DateTimeImmutable());
        $this->help->attach(SignUpsLayout::TPL . '/detail.help', SignUpsLayout::NS, [], 'Hilfe: Anmeldung');

        return $this->signUpWindow('detail', [
            'signUp'  => $row,
            'title'   => $this->signUpTitle($row),
            'status'  => $status,
            'actions' => $this->signUpActions($row),
            'history' => SignUpWords::history($row, $this->signUpMails($row), $status),
        ]);
    }

    /**
     * Each confirmation mail of the request with who queued it — from the outbox row of its source, which the
     * outbox may have cleaned up meanwhile ('' then).
     *
     * @return list<array{at: \DateTimeImmutable, by: string}>
     */
    private function signUpMails(SignUpRequest $row): array
    {
        $times  = $this->em()->getRepository(SignUpMail::class)->timesOf((int) $row->getId());
        $source = static fn(int $i): string => SignUpRequests::ACTOR . ':' . $row->getId() . '/' . ($i + 1);
        $by     = [];
        foreach ($times === [] ? [] : $this->em()->getRepository(OutboxMail::class)->findBy(['source' => array_map($source, array_keys($times))]) as $mail) {
            $by[$mail->getSource()] = $mail->getCreatedBy();
        }

        return array_map(static fn(int $i, \DateTimeImmutable $at): array => ['at' => $at, 'by' => $by[$source($i)] ?? ''], array_keys($times), $times);
    }

    // ── the steps ────────────────────────────────────────────────────────

    /**
     * «Freigeben …»: the origin, then the sign-up runs at once. A refusal of the hand-over («Hat am … nein
     * gesagt …») stands in the window with the origin still in its field, while the list behind already shows the
     * request as done — the release is recorded, the field counts as saved.
     */
    #[Csrf]
    protected function releaseAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request = DI::getRequest();
        $row     = $this->signUpRepository()->fresh($this->signUpId());
        if ($row === null) {
            return $this->signUpsRefuse(self::SIGN_UP_GONE);
        }
        $service   = $this->signUpRequests();
        $origin    = '';
        $errors    = [];
        $dirtyBase = '';
        $recorded  = false;
        if (!$request->isPost()) {
            $refusal = $service->releaseRefusal($row);
            if ($refusal !== null) {
                return $this->signUpsRefuse($refusal);
            }
        } else {
            $post = $request->getPostParameters();
            if (!$this->signUpTokenValid($post, $row)) {
                return $this->signUpsRefuse(self::SIGN_UP_CHANGED);
            }
            $origin    = is_string($post['release_origin'] ?? null) ? trim($post['release_origin']) : '';
            $posted    = $post['_dirty_base'] ?? '';
            $dirtyBase = is_string($posted) && preg_match('/^[0-9a-f]{8}$/', $posted) === 1 ? $posted : '';
            try {
                $row = $service->release((int) $row->getId(), $origin, $this->signUpsActor());
            } catch (SignUpRefused $e) {
                $errors[$e->field] = $e->getMessage();
            }
            if ($errors === []) {
                if (!SignUpWords::refused($row)) {
                    return $this->signUpsOutcome($row, 'Anmeldung von «' . $row->getEmail() . '» freigegeben.');
                }
                [$errors, $recorded, $dirtyBase] = [['' => $row->getResultText()], true, ''];
            }
        }

        $this->help->attach(SignUpsLayout::TPL . '/release.help', SignUpsLayout::NS, [], 'Hilfe: Anmeldung freigeben');
        $response = $this->signUpWindow('release', [
            'signUp'     => $row,
            'title'      => $this->signUpTitle($row),
            'form'       => ['release_origin' => $origin],
            'errors'     => $errors,
            'dirtyBase'  => $dirtyBase,
            'entityCsrf' => DI::getCsrfService()->generateEntityToken(self::SIGN_UP_TOKEN, (int) $row->getId()),
        ]);
        if ($recorded && ListDefinition::isFetch($request)) {
            $this->signUpsReload($response);
        }

        return $response;
    }

    /** «Mail erneut senden …»: the same link once more; a refusal (cap, undeliverable) is said before it asks. */
    #[Csrf]
    protected function resendAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        return $this->signUpConfirm('resend', function (SignUpRequests $service, SignUpRequest $row): FetchResponse|RedirectResponse {
            $service->resend((int) $row->getId(), $this->signUpsActor());

            return $this->signUpsDone('Bestätigungsmail an «' . $row->getEmail() . '» liegt im Postausgang.');
        });
    }

    /** «Nochmals versuchen …»: the sign-up of a confirmed request once more. */
    #[Csrf]
    protected function repeatAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        return $this->signUpConfirm('repeat', fn(SignUpRequests $service, SignUpRequest $row): FetchResponse|RedirectResponse
            => $this->signUpsOutcome($service->repeat((int) $row->getId()), 'Anmeldung von «' . $row->getEmail() . '» angelegt.'));
    }

    /** «Verwerfen …»: deletes a failed request — the window it was open in closes with it. */
    #[Csrf]
    protected function discardAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        return $this->signUpConfirm('discard', function (SignUpRequests $service, SignUpRequest $row): FetchResponse|RedirectResponse {
            $email = $row->getEmail();
            $service->discard((int) $row->getId());

            return $this->signUpsDone('Anmeldung von «' . $email . '» verworfen.', closesOrigin: true);
        });
    }

    /**
     * A question and its step: GET the window, POST the step; a refusal stands in the window, without an
     * action row (board 4e).
     *
     * @param \Closure(SignUpRequests, SignUpRequest): (FetchResponse|RedirectResponse) $step throws {@see SignUpRefused}
     */
    private function signUpConfirm(string $kind, \Closure $step): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request = DI::getRequest();
        $row     = $this->signUpRepository()->fresh($this->signUpId());
        if ($row === null) {
            return $this->signUpsRefuse(self::SIGN_UP_GONE);
        }
        $service = $this->signUpRequests();
        $refusal = null;
        if ($request->isPost()) {
            if (!$this->signUpTokenValid($request->getPostParameters(), $row)) {
                return $this->signUpsRefuse(self::SIGN_UP_CHANGED);
            }
            try {
                return $step($service, $row);
            } catch (SignUpRefused $e) {
                $refusal = $e->getMessage();
            }
        } elseif ($kind === 'resend') {
            $refusal = $service->resendRefusal($row);
        } elseif (SignUpStatus::of($row, new \DateTimeImmutable()) !== SignUpStatus::ERROR) {
            return $this->signUpsRefuse(self::SIGN_UP_CHANGED);
        }

        return $this->signUpWindow('confirm', [
            'signUp'     => $row,
            'title'      => $this->signUpTitle($row),
            'kind'       => $kind,
            'refusal'    => $refusal,
            'entityCsrf' => DI::getCsrfService()->generateEntityToken(self::SIGN_UP_TOKEN, (int) $row->getId()),
        ]);
    }

    // ── answers ──────────────────────────────────────────────────────────

    /** @param array<string, mixed> $context */
    private function signUpWindow(string $template, array $context): HtmlResponse
    {
        $request  = DI::getRequest();
        $response = $this->html($context + [
            'window'     => ListDefinition::isFetch($request),
            'origin'     => WindowOrigin::of($request),
            'actionBase' => $this->signUpsBase(),
        ]);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials($template, SignUpsLayout::TPL, SignUpsLayout::NS);

        return $response;
    }

    /** How a run of the sign-up ended — after a release or a repeat: done, refused with its reason, or failed (again). */
    private function signUpsOutcome(SignUpRequest $row, string $success): FetchResponse|RedirectResponse
    {
        return match (true) {
            $row->getState() !== SignUpRequest::STATE_HANDED_OVER => $this->signUpsDone('Die Anmeldung von «' . $row->getEmail() . '» konnte nicht angelegt werden. Der Grund steht in der Anmeldung.', 'error'),
            SignUpWords::refused($row)                            => $this->signUpsDone('Die Anmeldung von «' . $row->getEmail() . '» wurde abgelehnt: ' . $row->getResultText(), 'error'),
            default                                               => $this->signUpsDone($success),
        };
    }

    /**
     * Close the window and reload the list; a window it was opened from shows the new state, or closes
     * ($closesOrigin — the request is gone). Without the script: flash + the list.
     */
    private function signUpsDone(string $flash, string $type = 'success', bool $closesOrigin = false): FetchResponse|RedirectResponse
    {
        if (!ListDefinition::isFetch(DI::getRequest())) {
            $this->messageService->pushFlashAfterRedirect($type, $flash);

            return $this->redirect($this->signUpsBase() . '/list', 303);
        }
        $this->messageService->pushFlash($type, $flash);
        $response = $this->fetch()->setStatus('success');
        $response->addCommand('close-window');
        $this->signUpsReload($response, $closesOrigin);

        return $response;
    }

    /** The window the step was opened from and the list on the page — whichever tab it shows — follow. */
    private function signUpsReload(FetchResponse|HtmlResponse $response, bool $closesOrigin = false): void
    {
        $origin = WindowOrigin::of(DI::getRequest());
        if (str_starts_with($origin, 'window:')) {
            $response->addCommand($closesOrigin ? 'close-window' : 'refresh-window', ['window' => substr($origin, strlen('window:'))]);
        }
        $response->addCommand('refresh-region', ['name' => SignUpListing::openDefinition([])->region()]);
    }

    private function signUpsRefuse(string $message): FetchResponse|RedirectResponse
    {
        if (ListDefinition::isFetch(DI::getRequest())) {
            return $this->fetchError($message);
        }
        $this->messageService->pushFlashAfterRedirect('error', $message);

        return $this->redirect($this->signUpsBase() . '/list', 303);
    }

    private function signUpId(): int
    {
        $id = DI::getRequest()->getGetParameter('id');

        return is_string($id) || is_int($id) ? (int) $id : 0;
    }

    /** What was signed up for; the key itself when the hand-over is not registered any more. */
    private function signUpTitle(SignUpRequest $row): string
    {
        return $this->signUpTitles()[$row->getHandOverKey()] ?? $row->getHandOverKey();
    }

    /** @param array<string, mixed> $post */
    private function signUpTokenValid(array $post, SignUpRequest $row): bool
    {
        $token = $post['entity_csrf'] ?? '';

        return is_string($token) && DI::getCsrfService()->validateEntityToken(trim($token), self::SIGN_UP_TOKEN, (int) $row->getId());
    }

    private function signUpsActor(): string
    {
        $name = trim((string) DI::getAuthService()->getCurrentUser()?->getUserName());

        return $name !== '' ? $name : 'backend';
    }
}
