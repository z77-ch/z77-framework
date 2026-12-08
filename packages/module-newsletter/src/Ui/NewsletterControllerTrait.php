<?php
namespace Z77\Module\Newsletter\Ui;

use Z77\Core\DI,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Http\Response\NoContentResponse,
    Z77\Core\Http\Response\RedirectResponse,
    Z77\Core\Http\WindowOrigin,
    Z77\Core\Services\TemplateRenderer,
    Z77\Module\Mailing\Outbox\OutboxSettings,
    Z77\Module\Newsletter\Block\Builtin\BuiltinBlock,
    Z77\Module\Newsletter\Editing\NewsletterDrafts,
    Z77\Module\Newsletter\Entities\Newsletter,
    Z77\Module\Newsletter\Entities\NewsletterRecipient,
    Z77\Module\Newsletter\Mail\DraftMails,
    Z77\Module\Newsletter\Mail\Exclusions,
    Z77\Module\Newsletter\Mail\LiveList,
    Z77\Module\Newsletter\NewsletterLinks,
    Z77\Module\Newsletter\NewsletterView,
    Z77\Module\Newsletter\RecipientView,
    Z77\Module\Newsletter\Repositories\NewsletterRecipientRepository,
    Z77\Module\Newsletter\Repositories\NewsletterRepository,
    Z77\Module\Newsletter\Repositories\NewsletterSearch,
    Z77\Module\Newsletter\Sending\NewsletterSending,
    Z77\Module\Newsletter\Sending\RecipientStatus,
    Z77\Module\Newsletter\Sending\SendRefused,
    Z77\Module\Newsletter\Source\RecipientCandidate,
    Z77\Module\Newsletter\Source\RecipientSource,
    Z77\Shared\Attributes\Csrf,
    Z77\Shared\Attributes\Fetch,
    Z77\Shared\Attributes\HttpMethod,
    Z77\Shared\Content\BlockSchemaValidator,
    Z77\Shared\Content\ContentExtensions,
    Z77\Shared\Content\DocumentReferences,
    Z77\Shared\Listing\ListDefinition,
    Z77\Shared\Mail\SenderIdentities
;

/**
 * Newsletter › Newsletter — the newsletter screens (ADR-062, bauplan stage 5; the owner's boards
 * «Newsletter · 1» and «Newsletter · 2», 2026-12-04). Everything a newsletter goes through before
 * and after its send, on ONE list and in ONE window:
 *
 *   - `list` — a STANDARD LIST ({@see NewsletterListing::definition()}): the tabs Entwürfe ·
 *     Geplant / Versand · Gesendet · Vorlagen in the toolbar; the action cell is the split button
 *     «+ Wie letzter Newsletter | ▾» (Leer, Aus Vorlage …, Aus Newsletter …); the status in words;
 *   - `actions?id=` — the row's ⋮ (MENU-001): Öffnen, Kopieren, Als Vorlage speichern, Löschen …
 *     by state; a newsletter being sent has none;
 *   - `create` / `choose` / `copy` / `template` — new drafts (empty, «wie letzter», from a template
 *     or a newsletter), «Als Vorlage speichern»;
 *   - `edit?id=` — the newsletter WINDOW (ADR-047): the action row (ADR-049) by state, three radio
 *     tabs — «Inhalt» (block editor, placeholder chips, the preview for a chosen recipient),
 *     «Empfänger» (source, Art, the parameters, the live list with the «Senden» switch), «Versand» (the
 *     status card, the recipients with their state). GET renders, POST saves content + recipients;
 *   - `recipients` / `delivery` / `status` — the window's two lists as fetch regions and the card's
 *     live listener; `recipients` with the form's `source` / `basis` / `p[…]` is the tab «Empfänger» for
 *     values NOT saved (F-22: the fields, the count and the list follow the form — a GET that
 *     writes nothing);
 *   - the dialogs, each a window over the newsletter window: `test` (Testmail), `send` (the one
 *     confirmation, the check made again at opening), `confirm?op=` (abort / close / delete),
 *     `resend-to`, `links-until`; and the small POSTs `exclude`, `unschedule`, `resume`, `resend`,
 *     `block`.
 *
 * The services decide; this trait only asks and answers: `Editing\NewsletterDrafts` writes a draft,
 * `Sending\NewsletterSending` sends and corrects, `Mail\DraftMails` previews and tests,
 * `Sending\SendCheck` checks (again on the server at the click — the dialog is never trusted).
 *
 * Mounted by a thin host in the backend (ADR-018, `Newsletter/NewsletterController`). The using
 * class MUST provide (via its host base): `html()`, `fetch()`, `redirect()`, `fetchError()`,
 * `noContent()`, `em()`, `$layoutManager`, `$messageService`, `$help`. Role: EDITOR (ADR-062
 * decision 9) — the backend's ACL deviation for the host.
 */
trait NewsletterControllerTrait
{
    private ?NewsletterSending $newsletterSendingService = null;

    private ?NewsletterDrafts $newsletterDraftsService = null;

    /** URL root of THIS mount — every link of the fragment is built from it. */
    protected function newsletterBase(): string
    {
        return NewsletterLayout::BASE;
    }

    // ── seams (a harness host replaces them) ─────────────────────────────

    protected function newsletterDrafts(): NewsletterDrafts
    {
        return $this->newsletterDraftsService ??= NewsletterDrafts::create($this->newsletterDocuments());
    }

    /** One sending service per request — its check and its drafts are the window's too. */
    protected function newsletterSending(): NewsletterSending
    {
        return $this->newsletterSendingService ??= NewsletterSending::create();
    }

    /** Preview, test mail, the live list — the sending service's own, so the check and the window agree. */
    protected function newsletterMails(): DraftMails
    {
        return $this->newsletterSending()->check()->drafts();
    }

    /** The asset store behind a `document` field (module-dms), null without one. */
    protected function newsletterDocuments(): ?DocumentReferences
    {
        return ContentExtensions::assemble()->documents();
    }

    protected function newsletterOutbox(): OutboxSettings
    {
        return OutboxSettings::fromModules(DI::getModuleManager());
    }

    protected function newsletterNow(): \DateTimeImmutable
    {
        return new \DateTimeImmutable();
    }

    /**
     * «Senden als» — the logged-in user's sender identities (mail.md «sender identities»); the send
     * and the test dialog offer them, the POST is re-checked with `choose()`. A harness host hands in a user.
     */
    protected function newsletterSenders(): SenderIdentities
    {
        return SenderIdentities::ofCurrentUser();
    }

    /** The test mail's address, prefilled: the user's own sender address, '' without one. */
    protected function newsletterTestAddress(): string
    {
        return $this->newsletterSenders()->default()?->email ?? '';
    }

    /** The links of the status card «läuft nicht» — for whoever may open Service › Jobs / Postausgang. */
    protected function newsletterAdminLinks(): array
    {
        $auth = DI::getAuthService();
        $user = $auth->getCurrentUser();
        $out  = [];
        if ($auth->canReach($user, 'backend', 'service', 'job', 'list')) {
            $out['Service › Jobs'] = '/backend/service/job/list';
        }
        if ($auth->canReach($user, 'backend', 'service', 'outbox', 'list')) {
            $out['Postausgang'] = '/backend/service/outbox/list';
        }

        return $out;
    }

    protected function newsletterActor(): string
    {
        $name = trim(DI::getAuthService()->getCurrentUser()->getUserName());

        return $name !== '' ? $name : 'backend';
    }

    // ── list ─────────────────────────────────────────────────────────────

    protected function listAction(): HtmlResponse
    {
        $request    = DI::getRequest();
        $drafts     = $this->newsletterDrafts();
        $labels     = $drafts->sourceLabels();
        $definition = NewsletterListing::definition();
        $state      = $definition->readRequest($request);
        $search     = NewsletterListing::search($state, $labels);
        $repository = $this->newsletterRepository();
        $total      = $repository->countSearch($search);
        $paging     = $state->paging($total);
        $rows       = $total === 0 ? [] : $repository->search($search, $paging->offset(), $paging->pageSize);
        $counts     = [];
        foreach ($rows as $newsletter) {
            if ($newsletter->getState() !== NewsletterView::STATE_DRAFT) {
                $counts[(int) $newsletter->getId()] = $this->newsletterRecipients()->countByState((int) $newsletter->getId());
            }
        }

        if (!ListDefinition::isFetch($request)) {
            // The list's help closes its toolbar (HELP-003) — for the page, not for a region load.
            $this->help->attach(NewsletterLayout::TPL . '/list.help', NewsletterLayout::NS, [], 'Hilfe: Newsletter', toolbar: true);
            // The window's block editor brings no stylesheet of its own: the page it opens over has it.
            $this->layoutManager->addCss('content/editor', 'Z77\\Module\\Backend');
        }
        $response = $this->html([
            'newsletters'  => $rows,
            'counts'       => $counts,
            'sourceLabels' => $labels,
            'definition'   => $definition,
            'state'        => $state,
            'paging'       => $paging,
            'views'        => NewsletterListing::VIEWS,
            'now'          => $this->newsletterNow(),
            'actionBase'   => $this->newsletterBase(),
        ]);
        // The fragment owns its header slots: «+ Wie letzter Newsletter | ▾» is the entry's most
        // frequent action → the action cell (hc1); the tabs → the toolbar (hc2). A FETCH of the
        // region (sort, page, search) wants the list alone.
        if (!ListDefinition::isFetch($request)) {
            $this->layoutManager->addPartials('act', NewsletterLayout::TPL, NewsletterLayout::NS, 'hc1');
            $this->layoutManager->addPartials('toolbar', NewsletterLayout::TPL, NewsletterLayout::NS, 'hc2');
        }

        return $response;
    }

    /** The row's ⋮ — only the `.be-menu` items its state allows (a newsletter being sent has none). */
    protected function actionsAction(): HtmlResponse|FetchResponse
    {
        $newsletter = $this->newsletterOfRequest();
        if ($newsletter === null) {
            return $this->fetchError('Newsletter nicht gefunden');
        }
        $response = $this->html([
            'newsletter' => $newsletter,
            'actionBase' => $this->newsletterBase(),
        ]);
        // Appended, not swapped: opened as a PAGE the kernel answers 303 to the list (MODAL-PAGE-001).
        $this->layoutManager->addPartials('actions', NewsletterLayout::TPL, NewsletterLayout::NS);

        return $response;
    }

    // ── new drafts ───────────────────────────────────────────────────────

    /**
     * The action cell: `from=last` («+ Wie letzter Newsletter», the default), `empty` («Leer»),
     * `copy` with `copy=<id>` (the chooser's «Übernehmen» — a template or a newsletter, title new).
     * The new draft opens as a window over the list.
     */
    #[Fetch, HttpMethod('POST')]
    protected function createAction(): FetchResponse
    {
        $post   = DI::getRequest()->getPostParameters();
        $drafts = $this->newsletterDrafts();
        $actor  = $this->newsletterActor();
        $now    = $this->newsletterNow();
        try {
            $draft = match ((string) ($post['from'] ?? 'last')) {
                'empty' => $drafts->blank($actor, $now),
                'copy'  => $drafts->copy((int) ($post['copy'] ?? 0), $actor, freshTitle: true, now: $now),
                default => $drafts->likeLast($actor, $now),
            };
        } catch (\OutOfBoundsException) {
            return $this->fetchError('Newsletter nicht gefunden');
        } catch (\LogicException $e) {
            return $this->fetchError($e->getMessage());
        }
        $this->messageService->pushFlash('success', 'Neuer Entwurf «' . $draft->getTitle() . '»');
        $response = $this->fetch()->setStatus('success');
        if (str_starts_with(WindowOrigin::of(DI::getRequest()), 'window:')) {
            $response->addCommand('close-window');   // the chooser
        }
        $response->addCommand('open-window', ['url' => $this->newsletterBase() . '/edit?id=' . $draft->getId()]);
        $response->addCommand('refresh-region', ['name' => NewsletterListing::definition()->region()]);

        return $response;
    }

    /** «Aus Vorlage …» / «Aus Newsletter …»: the chooser window — the newest 50, «Übernehmen» per row. */
    protected function chooseAction(): HtmlResponse
    {
        $kind  = DI::getRequest()->getGetParameter('kind') === 'newsletter' ? 'newsletter' : 'template';
        $rows  = $this->newsletterRepository()->search(new NewsletterSearch($kind === 'template' ? 'templates' : 'sent'), 0, NewsletterListing::LIMIT);
        if ($kind === 'newsletter') {
            // Every newsletter that went out, then the drafts — what one copies most is the last send.
            $rows = array_merge($rows, $this->newsletterRepository()->search(new NewsletterSearch('drafts'), 0, NewsletterListing::LIMIT));
        }

        return $this->newsletterPage('choose', [
            'kind'         => $kind,
            'rows'         => array_slice($rows, 0, NewsletterListing::LIMIT),
            'sourceLabels' => $this->newsletterDrafts()->sourceLabels(),
            'window'       => ListDefinition::isFetch(DI::getRequest()),
            'origin'       => WindowOrigin::of(DI::getRequest()),
        ]);
    }

    /** «Kopieren» (a new draft «… (Kopie)»), with `fresh=1` «Neuer Newsletter aus Vorlage» (title new). */
    #[Fetch, HttpMethod('POST')]
    protected function copyAction(): FetchResponse
    {
        $id = $this->newsletterPostedId();
        try {
            $draft = $this->newsletterDrafts()->copy($id, $this->newsletterActor(), freshTitle: !empty(DI::getRequest()->getPostParameters()['fresh']), now: $this->newsletterNow());
        } catch (\OutOfBoundsException) {
            return $this->fetchError('Newsletter nicht gefunden');
        }
        $this->messageService->pushFlash('success', 'Neuer Entwurf «' . $draft->getTitle() . '»');

        return $this->fetch()->setStatus('success')
            ->addCommand('open-window', ['url' => $this->newsletterBase() . '/edit?id=' . $draft->getId()])
            ->addCommand('refresh-region', ['name' => NewsletterListing::definition()->region()]);
    }

    /** «Als Vorlage speichern» — a template copied from the newsletter; the newsletter stays as it is. */
    #[Fetch, HttpMethod('POST')]
    protected function templateAction(): FetchResponse
    {
        try {
            $template = $this->newsletterDrafts()->saveAsTemplate($this->newsletterPostedId(), $this->newsletterActor(), $this->newsletterNow());
        } catch (\OutOfBoundsException) {
            return $this->fetchError('Newsletter nicht gefunden');
        }
        $this->messageService->pushFlash('success', 'Als Vorlage gespeichert: «' . $template->getTitle() . '» (Reiter «Vorlagen»)');

        return $this->fetch()->setStatus('success')
            ->addCommand('refresh-region', ['name' => NewsletterListing::definition()->region()]);
    }

    // ── the window ───────────────────────────────────────────────────────

    /**
     * The newsletter window. GET renders it (`tab` 1–3 chooses the open tab, `pv` the preview's
     * recipient); POST saves the content and the recipients of a DRAFT in one click — both checked,
     * nothing stored when one is refused; the stamp of the state the window was rendered from
     * guards against a second window's save. Fetched, a save answers with the saved window (same
     * tab) and the list region reloads.
     */
    #[Csrf]
    protected function editAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request    = DI::getRequest();
        $newsletter = $this->newsletterOfRequest();
        if ($newsletter === null) {
            return $this->newsletterRefuse('Newsletter nicht gefunden');
        }
        if (!$request->isPost()) {
            return $this->newsletterWindow($newsletter);
        }

        $post = $request->getPostParameters();
        $tab  = in_array((string) ($post['_tab'] ?? ''), ['1', '2', '3'], true) ? (int) $post['_tab'] : 1;
        if ($newsletter->getState() !== NewsletterView::STATE_DRAFT) {
            return $this->newsletterRefuse('Der Newsletter ist nicht mehr im Entwurf — der Inhalt ist eingefroren.');
        }
        if ((string) ($post['stamp'] ?? '') !== self::newsletterStamp($newsletter)) {
            return $this->newsletterRefuse('Der Newsletter wurde inzwischen geändert (anderes Fenster?) — bitte neu öffnen.');
        }
        $blocks = json_decode((string) ($post['blocks'] ?? '[]'), true);
        $form   = [
            'title'     => mb_substr(trim((string) ($post['title'] ?? '')), 0, Newsletter::TITLE_LENGTH),
            'subject'   => mb_substr(trim((string) ($post['subject'] ?? '')), 0, Newsletter::SUBJECT_LENGTH),
            'preheader' => mb_substr(trim((string) ($post['preheader'] ?? '')), 0, Newsletter::PREHEADER_LENGTH),
            'blocks'    => is_array($blocks) ? $blocks : [],
            'source'    => (string) ($post['source'] ?? $newsletter->getSourceKey()),
            'params'    => self::newsletterPostedParameters($post['p'] ?? null),
            // The source the parameter fields were rendered for (they follow the select, F-22).
            'paramsOf'  => (string) ($post['_psource'] ?? $newsletter->getSourceKey()),
            // The Art (select «Art», stage 1 of newsletter-sources-bauplan): null = not posted.
            'basis'     => isset($post['basis']) && is_string($post['basis']) ? $post['basis'] : null,
        ];
        $drafts = $this->newsletterDrafts();
        $actor  = $this->newsletterActor();
        $now    = $this->newsletterNow();
        // The content first: a refused content stores nothing — the recipients neither, the window
        // shows both as typed.
        $errors = $drafts->saveContent($newsletter, $form['title'], $form['subject'], $form['preheader'], $blocks, $actor, $now);
        if ($errors === []) {
            $sourceChanged = $form['source'] !== $newsletter->getSourceKey();
            $errors        = $drafts->saveRecipients($newsletter, $form['source'], $form['params'], $actor, $now, $form['paramsOf'], $form['basis']);
            if ($sourceChanged && $form['paramsOf'] !== $form['source'] && $errors !== []) {
                // The fields were the OLD source's (no script): the new one starts with ITS defaults
                // (saved), its fields appear on the tab. Fields of the new source come back with their errors.
                $errors = [];
                $tab    = 2;
            }
        }
        if ($errors !== []) {
            $fresh = $drafts->find((int) $newsletter->getId()) ?? $newsletter;

            return $this->newsletterWindow($fresh, $form, $errors, $tab);
        }

        return $this->newsletterSaved((int) $newsletter->getId(), 'Newsletter «' . $form['title'] . '» gespeichert', $tab);
    }

    /**
     * The tab «Empfänger» alone (its fetch region `newsletter-live-list`): the source, the Art, the
     * source's parameter fields, the live list — search, sort, page, «Aktualisieren». With the
     * form's `source`, `_psource`, `basis` and `p[…]` in the query (the region follows its fields,
     * F-22) it shows what THOSE values give, without saving them: a GET that writes nothing (Rule 7
     * — «Speichern» checks again). Without them, the stored state. Fetched, the answer also
     * replaces the tab's count (`replace-html` of `[data-nl-tabcount]` — core.js runs a region
     * answer's commands): the tab says what the list says (owner 2026-12-08).
     */
    protected function recipientsAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request    = DI::getRequest();
        $newsletter = $this->newsletterOfRequest();
        if ($newsletter === null) {
            return $this->newsletterRefuse('Newsletter nicht gefunden');
        }
        $source  = $request->getGetParameter('source');
        $values  = $request->getGetParameter('p');
        $of      = $request->getGetParameter('_psource');
        $basis   = $request->getGetParameter('basis');
        $context = is_string($source)
            ? $this->newsletterRecipientsContext($newsletter, $source, self::newsletterPostedParameters($values), is_string($of) ? $of : null, is_string($basis) ? $basis : null)
            : $this->newsletterRecipientsContext($newsletter);

        $response = $this->newsletterPage('_recipients', $this->newsletterRecipientsView($newsletter, $context));
        if ($context['live'] !== null && ListDefinition::isFetch($request)) {
            $response->addCommand('replace-html', [
                'target' => '[data-nl-tabcount="' . (int) $newsletter->getId() . '"]',
                'html'   => $this->newsletterTabCount($newsletter, $context['live']),
            ]);
        }

        return $response;
    }

    /** The recipients of a send alone (its fetch region). */
    protected function deliveryAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $newsletter = $this->newsletterOfRequest();
        if ($newsletter === null) {
            return $this->newsletterRefuse('Newsletter nicht gefunden');
        }

        return $this->newsletterPage('_delivery', $this->newsletterDeliveryContext($newsletter, $this->newsletterSending()->statuses($newsletter)));
    }

    /**
     * The live listener of the status card while a send runs: nothing new (the stamp) → 204; the
     * send still running → the card again (`replace-html`); the state moved on → the window again.
     */
    protected function statusAction(): FetchResponse|NoContentResponse
    {
        $newsletter = $this->newsletterOfRequest();
        if ($newsletter === null) {
            return $this->fetch()->setStatus('success')->addCommand('stop-live', []);
        }
        $status = $this->newsletterStatus($newsletter, $this->newsletterSending()->statuses($newsletter));
        if ($status->stamp() === (string) DI::getRequest()->getGetParameter('stamp')) {
            return $this->noContent();
        }
        if ($status->state !== 'sending') {
            return $this->fetch()->setStatus('success')->addCommand('refresh-window');
        }

        return $this->fetch()->setStatus('success')->addCommand('replace-html', [
            'target' => '[data-nl-status="' . (int) $newsletter->getId() . '"]',
            'html'   => (new TemplateRenderer(NewsletterLayout::NS))->partial(NewsletterLayout::TPL . '/_status', [
                'newsletter' => $newsletter,
                'status'     => $status,
                'adminLinks' => $this->newsletterAdminLinks(),
                'actionBase' => $this->newsletterBase(),
            ]),
        ]);
    }

    /**
     * The «Senden» switch of a live-list row (`data-fetch-toggle`, `{value}`): on = the candidate
     * gets the mail, off = excluded by hand (kept by e-mail + reference). The count line follows.
     */
    #[Fetch, HttpMethod('POST')]
    protected function excludeAction(): FetchResponse
    {
        $request    = DI::getRequest();
        $newsletter = $this->newsletterOfRequest();
        if ($newsletter === null) {
            return $this->fetchError('Newsletter nicht gefunden');
        }
        $email = trim((string) $request->getGetParameter('e'));
        if ($email === '') {
            return $this->fetchError('Empfänger fehlt');
        }
        $body = $request->getJsonBody();
        try {
            $this->newsletterDrafts()->setExcluded($newsletter, $email, (string) $request->getGetParameter('r'), empty($body['value']), $this->newsletterActor(), $this->newsletterNow());
        } catch (\LogicException $e) {
            return $this->fetchError($e->getMessage());
        }
        $context = $this->newsletterRecipientsContext($newsletter)['live'];
        if ($context === null) {
            return $this->fetchError('Eine Vorlage hat keine Empfängerliste.');
        }
        $response = $this->fetch()->setStatus('success');
        $response->addCommand('replace-html', [
            'target' => '[data-nl-count="' . (int) $newsletter->getId() . '"]',
            'html'   => (new TemplateRenderer(NewsletterLayout::NS))->partial(NewsletterLayout::TPL . '/_count', $context),
        ]);
        $response->addCommand('replace-html', [
            'target' => '[data-nl-tabcount="' . (int) $newsletter->getId() . '"]',
            'html'   => $this->newsletterTabCount($newsletter, $context),
        ]);

        return $response;
    }

    // ── the dialogs ──────────────────────────────────────────────────────

    /**
     * «Testmail …»: sent AT ONCE in the same click, rendered for the recipient chosen in the
     * preview (`pv`), every link a test link, signed with «Senden als» like the send (the picker,
     * the current user's identity re-checked; none → no button, the POST refused). The dialog stays
     * open with the answer — another address, another try.
     */
    #[Csrf]
    protected function testAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request    = DI::getRequest();
        $newsletter = $this->newsletterOfRequest();
        if ($newsletter === null) {
            return $this->newsletterRefuse('Newsletter nicht gefunden');
        }
        $mails   = $this->newsletterMails();
        $senders = $this->newsletterSenders();
        $pv      = self::newsletterIndex($request->isPost() ? ($request->getPostParameters()['pv'] ?? null) : $request->getGetParameter('pv'));
        $address = $this->newsletterTestAddress();
        $sent    = '';
        $error   = '';
        if ($request->isPost()) {
            $post    = $request->getPostParameters();
            $address = trim((string) ($post['to'] ?? ''));
            $sender  = $senders->choose($post[SenderIdentities::FIELD] ?? null);
            if ($sender === null) {
                $error = 'Nicht gesendet: ' . self::newsletterSenderRefusal($senders);
            } else {
                try {
                    $mails->sendTest($newsletter, $address, $pv, $this->newsletterNow(), $sender);
                    $sent = 'Testmail gesendet an ' . $address . ' · ' . $this->newsletterNow()->format('H:i');
                } catch (\Throwable $e) {
                    $error = 'Nicht gesendet: ' . $e->getMessage();
                }
            }
        }

        return $this->newsletterPage('test', [
            'newsletter'   => $newsletter,
            'address'      => $address,
            'pv'           => $pv,
            'sent'         => $sent,
            'error'        => $error,
            'senders'      => $senders->viewModel(),
            'mailProblems' => $request->isPost() ? [] : $mails->mailProblems(),
            'window'       => ListDefinition::isFetch($request),
            'origin'       => WindowOrigin::of($request),
        ]);
    }

    /**
     * «Senden …» — THE confirmation. At opening the list is computed again and everything is
     * checked (`SendCheck`): blocking errors, warnings, the count, the duration. The click checks
     * AGAIN on the server (`NewsletterSending::send()` — the dialog is never trusted). «Jetzt»
     * freezes and sends; a date in the future plans.
     *
     * «Senden als» (NEWSLETTER-SENDER-001, owner 2026-12-07 — the debtor documents' picker): the
     * current user's identities, the first preselected; the POSTED index is resolved again with
     * `SenderIdentities::choose()` and stored with the send; a user without one gets no button and
     * his POST is refused. The From address stays the account's.
     */
    #[Csrf]
    protected function sendAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request    = DI::getRequest();
        $newsletter = $this->newsletterOfRequest();
        if ($newsletter === null) {
            return $this->newsletterRefuse('Newsletter nicht gefunden');
        }
        $sending = $this->newsletterSending();
        $senders = $this->newsletterSenders();
        $errors  = [];
        $at      = '';
        if ($request->isPost()) {
            $post   = $request->getPostParameters();
            $when   = (string) ($post['when'] ?? 'now');
            $at     = trim((string) ($post['at'] ?? ''));
            $time   = null;
            $sender = $senders->choose($post[SenderIdentities::FIELD] ?? null);
            if ($sender === null) {
                $errors[] = self::newsletterSenderRefusal($senders);
            }
            if ($when === 'at') {
                $time = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $at) ?: null;
                if ($time === null) {
                    $errors[] = 'Datum und Zeit für die Planung fehlen.';
                } elseif ($time <= $this->newsletterNow()) {
                    $errors[] = 'Die geplante Zeit liegt in der Vergangenheit — «Jetzt senden» oder eine spätere Zeit wählen.';
                }
            }
            if ($errors === []) {
                try {
                    $count = $sending->send($newsletter, $this->newsletterActor(), $time, $this->newsletterNow(), $sender, $senders->userId());
                    $flash = $time !== null
                        ? 'Newsletter «' . $newsletter->getTitle() . '» geplant für ' . $time->format('d.m.Y H:i')
                        : 'Newsletter «' . $newsletter->getTitle() . '» wird versendet — ' . $count . ' Empfänger';

                    return $this->newsletterChildDone($flash, (int) $newsletter->getId());
                } catch (SendRefused $e) {
                    $errors = $e->problems;
                }
            }
            $newsletter = $this->newsletterDrafts()->find((int) $newsletter->getId()) ?? $newsletter;
        }
        $check    = $sending->check()->check($newsletter);
        $settings = $this->newsletterOutbox();

        return $this->newsletterPage('send', [
            'newsletter'   => $newsletter,
            'check'        => $check,
            'errors'       => $errors,
            'at'           => $at,
            'minutes'      => self::newsletterMinutes($check->recipients, $settings),
            'sourceLabel'  => $this->newsletterDrafts()->sourceLabels()[$newsletter->getSourceKey()] ?? $newsletter->getSourceKey(),
            'parameters'   => $this->newsletterParameterSummary($newsletter),
            'basisLabel'   => NewsletterListing::BASIS_LABELS[$newsletter->getBasis()],
            'senders'      => $senders->viewModel(),
            'window'       => ListDefinition::isFetch($request),
            'origin'       => WindowOrigin::of($request),
        ]);
    }

    /**
     * The danger confirmations — pure questions, the buttons at the end (ADR-049 allows that for a
     * confirm without a field): `op=abort` «Versand abbrechen?», `op=close` «Newsletter
     * abschliessen?», `op=delete` «… löschen?» (a draft or a template).
     */
    #[Csrf]
    protected function confirmAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request    = DI::getRequest();
        $newsletter = $this->newsletterOfRequest();
        if ($newsletter === null) {
            return $this->newsletterRefuse('Newsletter nicht gefunden');
        }
        $op    = (string) ($request->isPost() ? ($request->getPostParameters()['op'] ?? '') : $request->getGetParameter('op'));
        $op    = in_array($op, ['abort', 'close', 'delete'], true) ? $op : 'delete';
        $error = '';
        if ($request->isPost()) {
            $actor = $this->newsletterActor();
            $now   = $this->newsletterNow();
            try {
                switch ($op) {
                    case 'abort':
                        $stopped = $this->newsletterSending()->abort($newsletter, $actor, $now);

                        return $this->newsletterChildDone('Versand abgebrochen — ' . $stopped . ' Empfänger nicht gesendet. «Versand fortsetzen» schickt sie später.', (int) $newsletter->getId());
                    case 'close':
                        $this->newsletterSending()->close((int) $newsletter->getId(), $actor, $now);

                        return $this->newsletterChildDone('Newsletter «' . $newsletter->getTitle() . '» abgeschlossen', (int) $newsletter->getId());
                    default:
                        $title = $newsletter->getTitle();
                        $this->newsletterDrafts()->delete($newsletter);
                        $this->messageService->pushFlash('success', ($newsletter->isTemplate() ? 'Vorlage' : 'Entwurf') . ' «' . $title . '» gelöscht');

                        // The deleted newsletter's own window goes too (opened from its action row or the list).
                        return $this->fetch()->setStatus('success')
                            ->addCommand('close-window')
                            ->addCommand('refresh-region', ['name' => NewsletterListing::definition()->region()]);
                }
            } catch (SendRefused $e) {
                $error = implode(' ', $e->problems);
            } catch (\LogicException $e) {
                $error = $e->getMessage();
            }
        }
        $counts = $this->newsletterRecipients()->countByState((int) $newsletter->getId());

        return $this->newsletterPage('confirm', [
            'newsletter' => $newsletter,
            'op'         => $op,
            'error'      => $error,
            'counts'     => $counts,
            'linkLabel'  => $this->newsletterLinkLabel($newsletter),
            'window'     => ListDefinition::isFetch($request),
            'origin'     => WindowOrigin::of($request),
        ]);
    }

    /** «An andere Adresse senden …» of a failed recipient: the field «an», the same mail, the same link. */
    #[Csrf]
    protected function resendToAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request    = DI::getRequest();
        $newsletter = $this->newsletterOfRequest();
        if ($newsletter === null) {
            return $this->newsletterRefuse('Newsletter nicht gefunden');
        }
        $recipientId = (int) ($request->isPost() ? ($request->getPostParameters()['r'] ?? 0) : $request->getGetParameter('r'));
        $row         = $this->newsletterRecipients()->rowOf((int) $newsletter->getId(), $recipientId);
        if ($row === null) {
            return $this->newsletterRefuse('Empfänger nicht gefunden');
        }
        $address = $row['view']->email;
        $error   = '';
        if ($request->isPost()) {
            $address = trim((string) ($request->getPostParameters()['to'] ?? ''));
            try {
                $view = $this->newsletterSending()->resend($newsletter, $recipientId, $this->newsletterActor(), $address, $this->newsletterNow());

                return $this->newsletterChildDone('Wird erneut gesendet an ' . $view->email, (int) $newsletter->getId());
            } catch (SendRefused $e) {
                $error = implode(' ', $e->problems);
            } catch (\InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }

        return $this->newsletterPage('resendTo', [
            'newsletter' => $newsletter,
            'recipient'  => $row['view'],
            'reason'     => $row['reason'],
            'address'    => $address,
            'error'      => $error,
            'window'     => ListDefinition::isFetch($request),
            'origin'     => WindowOrigin::of($request),
        ]);
    }

    /** «Links gültig bis …»: the end of the recipient links (the job closes then); empty = until «Abschliessen». */
    #[Csrf]
    protected function linksUntilAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request    = DI::getRequest();
        $newsletter = $this->newsletterOfRequest();
        if ($newsletter === null) {
            return $this->newsletterRefuse('Newsletter nicht gefunden');
        }
        $value = $newsletter->getLinksUntil()?->format('Y-m-d\TH:i') ?? '';
        $error = '';
        if ($request->isPost()) {
            $value = trim((string) ($request->getPostParameters()['until'] ?? ''));
            $until = $value === '' ? null : (\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value) ?: false);
            if ($until === false) {
                $error = 'Kein gültiges Datum mit Zeit.';
            } elseif ($until !== null && $until <= $this->newsletterNow()) {
                $error = 'Die Zeit liegt in der Vergangenheit — «Abschliessen …» beendet die Links sofort.';
            } else {
                try {
                    $this->newsletterSending()->setLinksUntil($newsletter, $until, $this->newsletterActor(), $this->newsletterNow());

                    return $this->newsletterChildDone($until === null ? 'Links gültig bis zum Abschliessen' : 'Links gültig bis ' . $until->format('d.m.Y H:i'), (int) $newsletter->getId());
                } catch (SendRefused $e) {
                    $error = implode(' ', $e->problems);
                }
            }
        }

        return $this->newsletterPage('linksUntil', [
            'newsletter' => $newsletter,
            'value'      => $value,
            'error'      => $error,
            'linkLabel'  => $this->newsletterLinkLabel($newsletter),
            'window'     => ListDefinition::isFetch($request),
            'origin'     => WindowOrigin::of($request),
        ]);
    }

    // ── the small POSTs of the window ────────────────────────────────────

    /** «Planung aufheben»: back into the draft. */
    #[Fetch, HttpMethod('POST')]
    protected function unscheduleAction(): FetchResponse
    {
        $newsletter = $this->newsletterOfRequest(posted: true);
        if ($newsletter === null) {
            return $this->fetchError('Newsletter nicht gefunden');
        }
        try {
            $this->newsletterSending()->unschedule($newsletter, $this->newsletterActor(), $this->newsletterNow());
        } catch (SendRefused $e) {
            return $this->fetchError(implode(' ', $e->problems));
        }

        return $this->newsletterHere('Planung aufgehoben — der Newsletter ist wieder ein Entwurf');
    }

    /** «Versand fortsetzen»: the recipients «Versand abbrechen» stopped, the same content. */
    #[Fetch, HttpMethod('POST')]
    protected function resumeAction(): FetchResponse
    {
        $newsletter = $this->newsletterOfRequest(posted: true);
        if ($newsletter === null) {
            return $this->fetchError('Newsletter nicht gefunden');
        }
        try {
            $count = $this->newsletterSending()->resume($newsletter, $this->newsletterActor(), $this->newsletterNow());
        } catch (SendRefused $e) {
            return $this->fetchError(implode(' ', $e->problems));
        }

        return $this->newsletterHere($count > 0 ? 'Versand fortgesetzt — ' . $count . ' Empfänger' : 'Nichts fortzusetzen');
    }

    /**
     * «Erneut senden» of one failed recipient (`r=<id>`), or every failed one (`r=failed` — «n
     * fehlgeschlagene erneut senden»; the ones «Versand abbrechen» stopped are «fortsetzen»'s).
     */
    #[Fetch, HttpMethod('POST')]
    protected function resendAction(): FetchResponse
    {
        $newsletter = $this->newsletterOfRequest(posted: true);
        if ($newsletter === null) {
            return $this->fetchError('Newsletter nicht gefunden');
        }
        $which   = (string) (DI::getRequest()->getPostParameters()['r'] ?? '');
        $sending = $this->newsletterSending();
        $ids     = $which === 'failed'
            ? array_map(static fn(RecipientStatus $s): int => $s->recipient->id, self::newsletterFailed($sending->statuses($newsletter)))
            : [(int) $which];
        $count   = 0;
        try {
            foreach ($ids as $id) {
                $sending->resend($newsletter, $id, $this->newsletterActor(), null, $this->newsletterNow());
                $count++;
            }
        } catch (SendRefused $e) {
            if ($count === 0) {
                return $this->fetchError(implode(' ', $e->problems));
            }
        }

        return $this->newsletterHere($count === 1 ? 'Wird erneut gesendet' : $count . ' Empfänger werden erneut gesendet');
    }

    /** «Adresse sperren» of a failed recipient: onto the Sperrliste (unzustellbar, every kind). */
    #[Fetch, HttpMethod('POST')]
    protected function blockAction(): FetchResponse
    {
        $newsletter = $this->newsletterOfRequest(posted: true);
        if ($newsletter === null) {
            return $this->fetchError('Newsletter nicht gefunden');
        }
        $row = $this->newsletterRecipients()->rowOf((int) $newsletter->getId(), (int) (DI::getRequest()->getPostParameters()['r'] ?? 0));
        if ($row === null) {
            return $this->fetchError('Empfänger nicht gefunden');
        }
        if ($row['anonymized']) {
            return $this->fetchError(NewsletterSending::ANONYMIZED);   // its address is a filler (decision 15)
        }
        try {
            $this->newsletterSending()->blockAddress($row['view']->email, 'newsletter:' . $newsletter->getId(), $this->newsletterNow());
        } catch (\InvalidArgumentException $e) {
            return $this->fetchError($e->getMessage());
        }

        return $this->newsletterHere('Adresse gesperrt: ' . $row['view']->email . ' (Sperrliste, unzustellbar)');
    }

    /** The ⋮ of a failed recipient on the tab «Versand». */
    protected function recipientActionsAction(): HtmlResponse|FetchResponse
    {
        $newsletter = $this->newsletterOfRequest();
        $row        = $newsletter === null ? null : $this->newsletterRecipients()->rowOf((int) $newsletter->getId(), (int) DI::getRequest()->getGetParameter('r'));
        if ($newsletter === null || $row === null) {
            return $this->fetchError('Empfänger nicht gefunden');
        }
        $response = $this->html([
            'newsletter' => $newsletter,
            'recipient'  => $row['view'],
            'actionBase' => $this->newsletterBase(),
        ]);
        $this->layoutManager->addPartials('recipientActions', NewsletterLayout::TPL, NewsletterLayout::NS);

        return $response;
    }

    // ── the window's parts ───────────────────────────────────────────────

    /**
     * Renders the window. `$form` / `$errors`: a refused save — what was typed and why.
     *
     * @param array<string, mixed>|null $form
     * @param list<string>              $errors
     */
    private function newsletterWindow(Newsletter $newsletter, ?array $form = null, array $errors = [], ?int $tab = null): HtmlResponse
    {
        $request  = DI::getRequest();
        $drafts   = $this->newsletterDrafts();
        $mails    = $this->newsletterMails();
        $isDraft  = $newsletter->getState() === NewsletterView::STATE_DRAFT;
        $statuses = $isDraft ? [] : $this->newsletterSending()->statuses($newsletter);
        $tab    ??= in_array((string) $request->getGetParameter('tab'), ['1', '2', '3'], true)
            ? (int) $request->getGetParameter('tab')
            : ($isDraft ? 1 : 3);
        // The tab «Empfänger» for what the form holds — a refused save shows what was typed.
        $recipients = $this->newsletterRecipientsContext($newsletter, $form['source'] ?? null, $form['params'] ?? null, $form['paramsOf'] ?? null, $form['basis'] ?? null);
        $live       = $recipients['live'];

        // The preview: the real mail for one recipient — a candidate of the live list (draft), a
        // frozen recipient (sent); a transient copy either way, so every link in it is inert.
        $pv         = self::newsletterIndex($request->getGetParameter('pv'));
        $choices    = [];
        $previewFor = null;
        if ($live !== null) {
            // The preview renders the STORED newsletter: its recipients, not those of unsaved fields.
            $candidates = $recipients['changed'] ? $mails->listCheck($newsletter)[0] : $live['candidates'];
            foreach (array_slice($candidates, 0, 200, true) as $index => $candidate) {
                if ($candidate->excludedReason === null) {
                    $choices[$index] = self::newsletterWho($candidate->name, $candidate->email);
                }
            }
            $index      = $pv !== null && isset($candidates[$pv]) ? $pv : (array_key_first($choices) ?? null);
            $previewFor = $index !== null ? $candidates[$index] : null;
            $pv         = $index;
        } else {
            foreach ($statuses as $status) {
                if ($status->recipient->state !== RecipientView::STATE_EXCLUDED) {
                    $previewFor = new RecipientCandidate($status->recipient->email, $status->recipient->name, $status->recipient->language, $status->recipient->reference, $status->recipient->values);
                    break;
                }
            }
        }
        $preview = null;
        $previewError = '';
        if ($previewFor !== null) {
            try {
                $preview = $mails->preview($newsletter, DraftMails::transient($newsletter, $previewFor));
            } catch (\Throwable $e) {
                $previewError = $e->getMessage();
            }
        } elseif ($isDraft && !$newsletter->isTemplate()) {
            $previewError = 'Keine Vorschau: die Empfängerliste ist leer.';
        }

        $status   = $this->newsletterStatus($newsletter, $statuses);
        $types    = [];
        foreach ($drafts->blockLabels() as $type => $label) {
            // A project's own block says so («aus dem Projekt», board «Newsletter · 1»).
            $types[$type] = $label . ($drafts->blocks()->get($type) instanceof BuiltinBlock ? '' : ' · aus dem Projekt');
        }
        $this->help->attach(NewsletterLayout::TPL . '/edit.help', NewsletterLayout::NS, [], 'Hilfe: Newsletter');

        $response = $this->newsletterPage('edit', [
            'newsletter'    => $newsletter,
            'form'          => $form ?? [
                'title'     => $newsletter->getTitle(),
                'subject'   => $newsletter->getSubject(),
                'preheader' => $newsletter->getPreheader(),
                'blocks'    => $newsletter->getBlocks(),
                'source'    => $recipients['sourceKey'],
                'params'    => $recipients['values'],
            ],
            'errors'        => $errors,
            // The hash of the state the window was LOADED with, handed back through a refused save —
            // core.js «dirty forms» compares with it, so what was typed still asks (the order's way).
            'dirtyBase'     => preg_match('/^[0-9a-f]{8}$/', (string) ($request->getPostParameters()['_dirty_base'] ?? '')) === 1 ? (string) $request->getPostParameters()['_dirty_base'] : '',
            'tab'           => $tab,
            'stamp'         => self::newsletterStamp($newsletter),
            'editable'      => $isDraft,
            'schemas'       => $drafts->schemas(),
            'types'         => $types,
            'documents'     => $this->newsletterDocuments(),
            'placeholders'  => $mails->renderer()->knownNames($newsletter),
            'sourceLabels'  => $drafts->sourceLabels(),
            'source'        => $recipients['source'],
            'recipients'    => $this->newsletterRecipientsView($newsletter, $recipients),
            'live'          => $live,
            'statuses'      => $statuses,
            'delivery'      => $isDraft ? null : $this->newsletterDeliveryContext($newsletter, $statuses),
            'status'        => $status,
            'adminLinks'    => $status->problems !== [] ? $this->newsletterAdminLinks() : [],
            'hasLinks'      => $this->newsletterLinkLabel($newsletter) !== '',
            'choices'       => $choices,
            'pv'            => $pv,
            'preview'       => $preview,
            'previewError'  => $previewError,
            'previewTo'     => $previewFor !== null ? self::newsletterWho($previewFor->name, $previewFor->email) : '',
            'window'        => ListDefinition::isFetch($request),
            'windowWidth'   => '78rem',
            'origin'        => WindowOrigin::of($request),
        ]);
        if ($isDraft && ListDefinition::isFetch($request)) {
            // The block editor's script (module-backend) and the photo field's (module-dms), into THIS window.
            $scope = '[data-window-entity="newsletter:' . (int) $newsletter->getId() . '"]';
            $response->addCommand('load-script', [
                'src'   => $this->layoutManager->resolveJsPath('content/editor', 'Z77\\Module\\Backend'),
                'init'  => 'content-editor',
                'scope' => $scope,
            ]);
            if ($this->newsletterDocuments() !== null) {
                $response->addCommand('load-script', [
                    'src'   => $this->layoutManager->resolveJsPath('documents/media-field', 'Z77\\Module\\Dms'),
                    'init'  => 'dms-media-field',
                    'scope' => $scope,
                ]);
            }
        }

        return $response;
    }

    /**
     * The tab «Empfänger» for the values the FORM holds (F-22, owner 2026-12-05) — `$sourceKey` /
     * `$values` / `$basis` null = the stored ones. NOTHING is written: an unsaved combination is
     * computed on a DETACHED copy of the newsletter (`clone` — the entity manager does not know it,
     * no flush writes it). The schema is checked first (`BlockSchemaValidator`, the save's check),
     * then the source's own `ChecksParameters::problems()` (`DraftMails::listCheck()`): a refusal
     * stands in place of the list and the source is not asked for recipients. `$valuesOf` is the
     * source the posted fields were rendered for (`_psource`): fields of another source give the
     * chosen one its stored values (the stored source) or its defaults — the Art as well
     * (`NewsletterDrafts::basisFor()`, the save's rule). A scheduled or sent newsletter always shows
     * its stored state; a template has fields but no list.
     *
     * @param array<string, mixed>|null $values the parameter fields as posted (`p[…]`)
     * @param string|null               $basis  the select «Art» as posted
     * @return array{source: ?RecipientSource, sourceKey: string, basis: string, values: array<string, mixed>, changed: bool, live: ?array<string, mixed>}
     */
    private function newsletterRecipientsContext(Newsletter $newsletter, ?string $sourceKey = null, ?array $values = null, ?string $valuesOf = null, ?string $basis = null): array
    {
        $isDraft = $newsletter->getState() === NewsletterView::STATE_DRAFT;
        if (!$isDraft) {
            $sourceKey = $values = $valuesOf = $basis = null;
        }
        $drafts  = $this->newsletterDrafts();
        $stored  = $newsletter->getSourceKey();
        $key     = $sourceKey ?? $stored;
        $source  = $drafts->sources()->has($key) ? $drafts->sources()->get($key) : null;
        $current = $source !== null && $key === $stored ? LiveList::parameters($source, $newsletter) : [];
        $fitting = ($valuesOf ?? $key) === $key;
        if ($values !== null && !$fitting) {
            $values = $key === $stored ? null : [];   // the fields were another source's
        }
        $badBasis = $basis !== null && !in_array($basis, NewsletterView::BASES, true);
        $shown    = NewsletterDrafts::basisFor($newsletter, $key, $source?->kind() ?? RecipientSource::MARKETING, $fitting, $badBasis ? null : $basis);
        $refusal    = [];
        $normalized = $current;
        if ($source === null) {
            $refusal = ["Die Empfängerquelle «{$key}» gibt es nicht."];
        } elseif ($values !== null) {
            $refusal    = (new BlockSchemaValidator())->errors($values, $source->parameters(), 'Empfänger');
            $normalized = BlockSchemaValidator::normalize($source->parameters(), $values);
        }
        if ($badBasis) {
            $refusal[] = NewsletterDrafts::unknownBasis((string) $basis);
        }
        $changed = $key !== $stored || $normalized != $current || $shown !== $newsletter->getBasis();

        $live = null;
        if ($isDraft && !$newsletter->isTemplate()) {
            $probe = null;
            if ($changed && $refusal === []) {
                $probe = clone $newsletter;   // detached — the stored newsletter stays as it is
                if ($key !== $stored) {
                    $probe->changeSource($key, $shown, 'preview', $this->newsletterNow());
                } else {
                    $probe->setBasis($shown, 'preview', $this->newsletterNow());
                }
                $probe->setSourceParameters($normalized, 'preview', $this->newsletterNow());
            }
            // The list's own links (search, sort, page, «Aktualisieren») carry the form's values.
            $keep = $sourceKey !== null ? ['source' => $key, '_psource' => $key] + self::newsletterFlat($values ?? $current, 'p') + ['basis' => $shown] : [];
            $live = $this->newsletterLiveContext($newsletter, $probe, $refusal, $changed, $keep);
        }

        return [
            'source'    => $source,
            'sourceKey' => $key,
            'basis'     => $shown,
            'values'    => $values ?? $current,
            'changed'   => $changed,
            'live'      => $live,
        ];
    }

    /**
     * What `_recipients` renders: the context of {@see newsletterRecipientsContext()} and the window's marks.
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function newsletterRecipientsView(Newsletter $newsletter, array $context): array
    {
        return $context + [
            'newsletter'   => $newsletter,
            'formId'       => 'nl-form-' . (int) $newsletter->getId(),
            'editable'     => $newsletter->getState() === NewsletterView::STATE_DRAFT,
            'sourceLabels' => $this->newsletterDrafts()->sourceLabels(),
            'basisLabels'  => NewsletterListing::BASIS_LABELS,
            'region'       => NewsletterListing::liveDefinition()->region(),
            'actionBase'   => $this->newsletterBase(),
        ];
    }

    /**
     * The live list's context: the candidates the source gives now (manual exclusions and the
     * Sperrliste applied), the refusal in place of the list, the page shown. `$probe`: the detached
     * copy with unsaved values (F-22), else the stored newsletter is asked. An empty list of a
     * readable combination is no refusal (the list says so quietly — the send dialog blocks it).
     *
     * @param list<string>          $refusal the schema's errors or an unknown source — the source is not asked
     * @param array<string, string> $keep    more query keys the list's links carry (the form's values)
     * @return array<string, mixed>
     */
    private function newsletterLiveContext(Newsletter $newsletter, ?Newsletter $probe = null, array $refusal = [], bool $changed = false, array $keep = []): array
    {
        $asked = $probe ?? $newsletter;
        if ($refusal !== []) {
            [$candidates, $problems] = [[], $refusal];
        } else {
            [$candidates, $problems] = $this->newsletterMails()->listCheck($asked);
            $problems = array_values(array_diff($problems, [DraftMails::EMPTY_LIST]));
        }
        $placeholders = [];
        $drafts       = $this->newsletterDrafts();
        if ($drafts->sources()->has($asked->getSourceKey())) {
            $placeholders = $drafts->sources()->get($asked->getSourceKey())->placeholders();
        }
        $definition = NewsletterListing::liveDefinition($placeholders);
        $state      = $definition->readRequest(DI::getRequest());
        $rows       = NewsletterListing::filterCandidates($candidates, $state);
        $paging     = $state->paging(count($rows));
        $reasons    = [];
        foreach ($candidates as $candidate) {
            if ($candidate->excludedReason !== null) {
                $reasons[$candidate->excludedReason] = ($reasons[$candidate->excludedReason] ?? 0) + 1;
            }
        }

        return [
            'newsletter'   => $newsletter,
            'candidates'   => $candidates,
            'problems'     => $problems,
            'included'     => LiveList::included($candidates),
            'reasons'      => $reasons,
            'placeholders' => array_keys($placeholders),
            'definition'   => $definition,
            'state'        => $state,
            'paging'       => $paging,
            'rows'         => array_slice($rows, $paging->offset(), $paging->pageSize),
            'manual'       => Exclusions::MANUAL,
            'changed'      => $changed,
            'keep'         => $keep,
            'at'           => $this->newsletterNow(),
            'actionBase'   => $this->newsletterBase(),
        ];
    }

    /**
     * @param list<RecipientStatus> $statuses
     * @return array<string, mixed>
     */
    private function newsletterDeliveryContext(Newsletter $newsletter, array $statuses): array
    {
        $definition = NewsletterListing::sentDefinition();
        $state      = $definition->readRequest(DI::getRequest());
        $rows       = NewsletterListing::filterStatuses($statuses, $state);
        $paging     = $state->paging(count($rows));

        return [
            'newsletter' => $newsletter,
            'definition' => $definition,
            'state'      => $state,
            'paging'     => $paging,
            'rows'       => array_slice($rows, $paging->offset(), $paging->pageSize),
            'failed'     => count(self::newsletterFailed($statuses)),
            'closed'     => $newsletter->getClosedAt() !== null,
            'actionBase' => $this->newsletterBase(),
        ];
    }

    /**
     * The tab count «Empfänger n» (`_tabcount`) for a live list's context — the count line's number,
     * none when the list is refused.
     *
     * @param array<string, mixed> $live
     */
    private function newsletterTabCount(Newsletter $newsletter, array $live): string
    {
        return trim((new TemplateRenderer(NewsletterLayout::NS))->partial(NewsletterLayout::TPL . '/_tabcount', [
            'newsletter' => $newsletter,
            'count'      => $live['problems'] === [] ? (int) $live['included'] : null,
        ]));
    }

    /** @param list<RecipientStatus> $statuses */
    private function newsletterStatus(Newsletter $newsletter, array $statuses): SendStatus
    {
        $settings  = $this->newsletterOutbox();
        $moving    = in_array($newsletter->getState(), [NewsletterView::STATE_SCHEDULED, NewsletterView::STATE_SENDING], true) && !$newsletter->isTemplate();
        $now       = $this->newsletterNow();
        $overdue   = $newsletter->getState() === NewsletterView::STATE_SCHEDULED && $newsletter->getScheduledAt() !== null && $newsletter->getScheduledAt() <= $now;

        return SendStatus::of(
            $newsletter,
            $statuses,
            $settings->batchSize,
            $settings->pauseSeconds,
            $moving ? $this->newsletterSending()->check()->runnerProblems() : [],
            $newsletter->getState() === NewsletterView::STATE_SENDING ? $this->newsletterMails()->mailProblems() : [],
            $this->newsletterLinkLabel($newsletter),
            $now,
            $overdue ? $this->newsletterMails()->listCheck($newsletter)[1] : [],
        );
    }

    /**
     * The label of the first RECIPIENT LINK the newsletter carries («Bestellseite»), '' = none: a
     * block field `link` naming a declared `newsletterLinks` entry — the built-in Button / Bild set
     * it, a project block that offers the same field too. Only then is there anything to «Abschliessen».
     */
    private function newsletterLinkLabel(Newsletter $newsletter): string
    {
        $links = NewsletterLinks::fromModules(DI::getModuleManager());
        $found  = '';
        $blocks = $newsletter->getBlocks();
        array_walk_recursive($blocks, static function ($value, $key) use ($links, &$found): void {
            if ($found === '' && $key === 'link' && is_string($value) && $value !== '' && $links->has($value)) {
                $found = $links->label($value);
            }
        });

        return $found;
    }

    /** «Lieferlauf Do 17.12.2026 · alle Routen» — the stored parameters in words for the send dialog. */
    private function newsletterParameterSummary(Newsletter $newsletter): string
    {
        $drafts = $this->newsletterDrafts();
        if (!$drafts->sources()->has($newsletter->getSourceKey())) {
            return '';
        }
        $source = $drafts->sources()->get($newsletter->getSourceKey());
        $values = LiveList::parameters($source, $newsletter);
        $parts  = [];
        foreach ($source->parameters() as $field) {
            $key = (string) ($field['key'] ?? '');
            $raw = $values[$key] ?? null;
            if ($key === '' || $raw === null || $raw === '' || $raw === []) {
                continue;
            }
            $options = is_array($field['options'] ?? null) ? $field['options'] : [];
            $show    = static fn($v): string => is_scalar($v) ? (string) ($options[(string) $v] ?? $v) : '';
            $parts[] = (string) ($field['label'] ?? $key) . ': ' . (is_array($raw) ? implode(', ', array_map($show, $raw)) : (is_bool($raw) ? ($raw ? 'ja' : 'nein') : $show($raw)));
        }

        return implode(' · ', $parts);
    }

    // ── answers ──────────────────────────────────────────────────────────

    /**
     * A window, dialog or menu content: the layout pins the body to `listAction`, so the section
     * is swapped for the content's own template.
     *
     * @param array<string, mixed> $context
     */
    private function newsletterPage(string $template, array $context): HtmlResponse
    {
        $context += ['actionBase' => $this->newsletterBase()];
        $response = $this->html($context);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials($template, NewsletterLayout::TPL, NewsletterLayout::NS);

        return $response;
    }

    /** A refusal: in a window the error flash (the window stays), as a page flash + the list. */
    private function newsletterRefuse(string $message): FetchResponse|RedirectResponse
    {
        if (ListDefinition::isFetch(DI::getRequest())) {
            return $this->fetchError($message);
        }
        $this->messageService->pushFlashAfterRedirect('error', $message);

        return $this->redirect($this->newsletterBase() . '/list', 303);
    }

    /** A save of the window: the saved window again (same tab), the list it was opened from reloads. */
    private function newsletterSaved(int $id, string $flash, int $tab): FetchResponse|RedirectResponse
    {
        $url = $this->newsletterBase() . '/edit?id=' . $id . ($tab !== 1 ? '&tab=' . $tab : '');
        if (!ListDefinition::isFetch(DI::getRequest())) {
            $this->messageService->pushFlashAfterRedirect('success', $flash);

            return $this->redirect($url, 303);
        }
        $this->messageService->pushFlash('success', $flash);
        $response = $this->fetch()->setStatus('success')->addCommand('open-window', ['url' => $url, 'replace' => true]);
        $origin   = WindowOrigin::of(DI::getRequest());
        if (str_starts_with($origin, 'region:')) {
            $response->addCommand('refresh-region', ['name' => substr($origin, strlen('region:'))]);
        }

        return $response;
    }

    /**
     * A dialog over the newsletter window is done: it closes, the window it was opened from shows
     * the new state, the list behind reloads. Without the script: flash + the window as a page.
     */
    private function newsletterChildDone(string $flash, int $id): FetchResponse|RedirectResponse
    {
        if (!ListDefinition::isFetch(DI::getRequest())) {
            $this->messageService->pushFlashAfterRedirect('success', $flash);

            return $this->redirect($this->newsletterBase() . '/edit?id=' . $id, 303);
        }
        $this->messageService->pushFlash('success', $flash);
        $response = $this->fetch()->setStatus('success')->addCommand('close-window');
        $origin   = WindowOrigin::of(DI::getRequest());
        if (str_starts_with($origin, 'window:')) {
            $response->addCommand('refresh-window', ['window' => substr($origin, strlen('window:'))]);
        }
        $response->addCommand('refresh-region', ['name' => NewsletterListing::definition()->region()]);

        return $response;
    }

    /** A POST of the window itself (action row, ⋮ of a recipient): the window again, the list behind too. */
    private function newsletterHere(string $flash): FetchResponse
    {
        $this->messageService->pushFlash('success', $flash);

        return $this->fetch()->setStatus('success')
            ->addCommand('refresh-window')
            ->addCommand('refresh-region', ['name' => NewsletterListing::definition()->region()]);
    }

    // ── helpers ──────────────────────────────────────────────────────────

    private function newsletterOfRequest(bool $posted = false): ?Newsletter
    {
        $request = DI::getRequest();
        $id      = $posted ? $this->newsletterPostedId() : (int) ($request->isPost() ? ($request->getPostParameters()['id'] ?? $request->getGetParameter('id')) : $request->getGetParameter('id'));

        return $id > 0 ? $this->newsletterDrafts()->find($id) : null;
    }

    private function newsletterPostedId(): int
    {
        $request = DI::getRequest();

        return (int) ($request->getPostParameters()['id'] ?? $request->getGetParameter('id') ?? 0);
    }

    private function newsletterRepository(): NewsletterRepository
    {
        return $this->em()->getRepository(Newsletter::class);
    }

    private function newsletterRecipients(): NewsletterRecipientRepository
    {
        return $this->em()->getRepository(NewsletterRecipient::class);
    }

    /** The state a window was rendered from — a save from an older window is refused. */
    private static function newsletterStamp(Newsletter $newsletter): string
    {
        return $newsletter->getUpdatedAt()->format('Y-m-d H:i:s.u') . '/' . $newsletter->getState();
    }

    /**
     * The failed recipients «erneut senden» takes — not those «Versand abbrechen» stopped
     * («fortsetzen»'s) or «Abschliessen» ended.
     *
     * @param list<RecipientStatus> $statuses
     * @return list<RecipientStatus>
     */
    private static function newsletterFailed(array $statuses): array
    {
        return array_values(array_filter($statuses, static fn(RecipientStatus $s): bool =>
            $s->canResend() && !in_array($s->reason, [NewsletterSending::ABORTED, NewsletterSending::CLOSED], true)));
    }

    /**
     * The parameter fields as posted (`p[…]`): a multiselect posts a hidden '' first, so that an
     * empty choice is sent at all — that '' is no choice and is dropped from every list.
     *
     * @return array<string, mixed>
     */
    private static function newsletterPostedParameters(mixed $values): array
    {
        if (!is_array($values)) {
            return [];
        }
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = array_values(array_filter($value, static fn($v): bool => $v !== ''));
            }
        }

        return $values;
    }

    /**
     * Nested values as flat query keys — `['tage' => ['mo']]` under `p` → `['p[tage][0]' => 'mo']`:
     * a hidden field and `http_build_query()` carry them alike, PHP reads them back as arrays.
     *
     * @return array<string, string>
     */
    private static function newsletterFlat(array $values, string $prefix): array
    {
        $out = [];
        foreach ($values as $key => $value) {
            $name = $prefix . '[' . $key . ']';
            if (is_array($value)) {
                $out += self::newsletterFlat($value, $name);
            } else {
                $out[$name] = is_bool($value) ? ($value ? '1' : '0') : (is_scalar($value) ? (string) $value : '');
            }
        }

        return $out;
    }

    /** Why a send or test POST is refused without a valid «Senden als» — the debtor documents' sentences. */
    private static function newsletterSenderRefusal(SenderIdentities $senders): string
    {
        return $senders->isEmpty() ? SenderIdentities::MISSING : 'Der gewählte Absender gehört nicht zu deinem User.';
    }

    private static function newsletterIndex(mixed $value): ?int
    {
        return is_string($value) && ctype_digit($value) ? (int) $value : (is_int($value) ? $value : null);
    }

    private static function newsletterWho(string $name, string $email): string
    {
        return $name !== '' ? $name . ' <' . $email . '>' : $email;
    }

    /** «Dauer etwa N Minuten» of the send dialog — the outbox's pace over the recipients. */
    private static function newsletterMinutes(int $recipients, OutboxSettings $settings): int
    {
        return $recipients === 0 ? 0 : max(1, (int) ceil(ceil($recipients / max(1, $settings->batchSize)) * $settings->pauseSeconds / 60));
    }
}
