<?php
namespace Z77\Module\Newsletter\Ui\Subscribers;

use Z77\Core\DI,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Http\Response\RedirectResponse,
    Z77\Core\Http\WindowOrigin,
    Z77\Module\Newsletter\Entities\NewsletterSubscriber,
    Z77\Module\Newsletter\Entities\NewsletterSuppression,
    Z77\Module\Newsletter\Repositories\NewsletterSubscriberRepository,
    Z77\Module\Newsletter\Repositories\NewsletterSuppressionRepository,
    Z77\Shared\Attributes\Csrf,
    Z77\Shared\Listing\ColumnChoice,
    Z77\Shared\Listing\ListDefinition,
    Z77\Shared\Upload\UploadPolicy
;

/**
 * Newsletter › Abonnenten (ADR-062 S5, stage 5; board `NewsletterAbonnenten`, owner 2026-12-04) —
 * the installation's own subscriber list and the suppression list. Mounted by a thin host
 * controller in the backend (ADR-018): `use SubscribersControllerTrait` + a one-line layout config
 * delegating to {@see SubscribersLayout::config()}; URL `/backend/newsletter/newsletter-subscribers/…`.
 *
 *   - `list` — the ACTIVE subscribers as a STANDARD LIST ({@see SubscriberListing}): the state icon
 *     opens the subscriber WINDOW, the ⋮ its context menu (Öffnen · Abmelden … · Löschen …); status
 *     in words («aktiv», «unzustellbar»), the consent (source · time) in every row;
 *   - `blocked` — the tab «Sperrliste» ({@see SuppressionListing}): who gets no newsletter, why,
 *     since when, from where; the ⋮ only on «unzustellbar» (Von der Sperrliste nehmen …);
 *   - toolbar: the tabs «Abonnenten» · «Sperrliste», then the help («KI-Assistent») — HELP-003;
 *   - action cell: the split picker «+ Abonnent | ▾» — the main part opens the subscriber window,
 *     the menu «Abonnent» and «Adressen einfügen / CSV importieren …»;
 *   - `add` / `edit` — the subscriber WINDOW (ADR-047, action row first — ADR-049);
 *   - `import` — the import WINDOW: tabs «Einfügen» · «CSV-Datei», consent source, «Prüfen» →
 *     the preview (new · already · blocked · invalid), «n Abonnenten übernehmen» ({@see SubscriberImport});
 *   - `confirm-unsubscribe` / `confirm-delete` / `confirm-release` — the confirmations as windows:
 *     GET the question, POST (`#[Csrf]` + the entity token) the step ({@see SubscriberList}).
 *
 * Every save answers by closing the window and reloading the list region it was opened from
 * (WindowOrigin); without the script the forms are pages that redirect to the list. No JavaScript
 * of its own (Rule 7); the server checks every posted value. The using class MUST provide (via its
 * host base): `html()`, `fetch()`, `fetchError()`, `redirect()`, `em()`, `$layoutManager`,
 * `$messageService`, `$help`. Role: the screen's `controllerRole` EDITOR (ADR-062 decision 9),
 * declared in the backend config.
 */
trait SubscribersControllerTrait
{
    /** URL root of THIS mount — every link of the fragment is built from it. */
    protected function subscribersBase(): string
    {
        return SubscribersLayout::BASE;
    }

    private function subscriberList(): SubscriberList
    {
        return SubscriberList::create();
    }

    private function subscriberRepository(): NewsletterSubscriberRepository
    {
        return $this->em()->getRepository(NewsletterSubscriber::class);
    }

    private function suppressionRepository(): NewsletterSuppressionRepository
    {
        return $this->em()->getRepository(NewsletterSuppression::class);
    }

    // ── the two lists ────────────────────────────────────────────────────

    /** Tab «Abonnenten» — with the user's chosen columns («Spalten», `ColumnChoice::apply()`). */
    protected function listAction(): HtmlResponse
    {
        $request    = DI::getRequest();
        $definition = ColumnChoice::apply(SubscriberListing::definition());
        $state      = $definition->readRequest($request);
        $search     = SubscriberListing::search($state);
        $repository = $this->subscriberRepository();
        $total      = $repository->countSearch($search);
        $paging     = $state->paging($total);

        $this->subscribersPageHelp($request);
        $response = $this->html([
            'rows'          => $total === 0 ? [] : $repository->search($search, $paging->offset(), $paging->pageSize),
            'definition'    => $definition,
            'state'         => $state,
            'paging'        => $paging,
            'subscriberTab' => 'list',
            'listRegion'    => $definition->region(),
            'actionBase'    => $this->subscribersBase(),
        ]);
        $this->subscribersPageSlots($request);

        return $response;
    }

    /** Tab «Sperrliste» — with the user's chosen columns («Spalten», its own choice). */
    protected function blockedAction(): HtmlResponse
    {
        $request    = DI::getRequest();
        $definition = ColumnChoice::apply(SuppressionListing::definition());
        $state      = $definition->readRequest($request);
        $search     = SuppressionListing::search($state);
        $repository = $this->suppressionRepository();
        $total      = $repository->countSearch($search);
        $paging     = $state->paging($total);
        $rows       = $total === 0 ? [] : $repository->search($search, $paging->offset(), $paging->pageSize);

        $this->subscribersPageHelp($request);
        $response = $this->html([
            'rows'          => $rows,
            'origins'       => $this->subscriberList()->originLines($rows),
            'definition'    => $definition,
            'state'         => $state,
            'paging'        => $paging,
            'subscriberTab' => 'blocked',
            'listRegion'    => $definition->region(),
            'actionBase'    => $this->subscribersBase(),
        ]);
        // Its own page body (the layout pins `main` to the subscriber list): replaced in both
        // modes, so a region load answers this list, not the pinned one.
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials('blocked', SubscribersLayout::TPL, SubscribersLayout::NS);
        $this->subscribersPageSlots($request);

        return $response;
    }

    /** The help of the page — attached BEFORE html(), for the page only (HELP-003). */
    private function subscribersPageHelp(object $request): void
    {
        if (!ListDefinition::isFetch($request)) {
            $this->help->attach(SubscribersLayout::TPL . '/list.help', SubscribersLayout::NS, [], 'Hilfe: Abonnenten', toolbar: true);
        }
    }

    /** The fragment's header slots: action cell and toolbar — the page only, a region load wants the list alone. */
    private function subscribersPageSlots(object $request): void
    {
        if (!ListDefinition::isFetch($request)) {
            $this->layoutManager->addPartials('act', SubscribersLayout::TPL, SubscribersLayout::NS, 'hc1');
            $this->layoutManager->addPartials('toolbar', SubscribersLayout::TPL, SubscribersLayout::NS, 'hc2');
        }
    }

    // ── row menus ────────────────────────────────────────────────────────

    /** The subscriber row's ⋮ — only the `.be-menu` items. */
    protected function actionsAction(): HtmlResponse|FetchResponse
    {
        $id         = (int) DI::getRequest()->getGetParameter('id');
        $subscriber = $id > 0 ? $this->subscriberRepository()->find($id) : null;
        if (!$subscriber instanceof NewsletterSubscriber || !$subscriber->isActive()) {
            return $this->fetchError('Diesen Abonnenten gibt es nicht mehr — die Liste neu laden.');
        }
        $response = $this->html([
            'subscriber' => $subscriber,
            'region'     => SubscriberListing::definition()->region(),
            'actionBase' => $this->subscribersBase(),
        ]);
        // Appended, not swapped: as a PAGE the kernel answers 303 to the list (MODAL-PAGE-001).
        $this->layoutManager->addPartials('actions', SubscribersLayout::TPL, SubscribersLayout::NS);

        return $response;
    }

    /** The Sperrliste row's ⋮ — «Von der Sperrliste nehmen …» for an undeliverable address. */
    protected function blockedActionsAction(): HtmlResponse|FetchResponse
    {
        $id  = (int) DI::getRequest()->getGetParameter('id');
        $row = $id > 0 ? $this->suppressionRepository()->find($id) : null;
        if (!$row instanceof NewsletterSuppression) {
            return $this->fetchError('Diese Adresse steht nicht mehr auf der Sperrliste — die Liste neu laden.');
        }
        $response = $this->html([
            'suppression' => $row,
            'region'      => SuppressionListing::definition()->region(),
            'actionBase'  => $this->subscribersBase(),
        ]);
        $this->layoutManager->addPartials('blockedActions', SubscribersLayout::TPL, SubscribersLayout::NS);

        return $response;
    }

    // ── the subscriber window ────────────────────────────────────────────

    #[Csrf]
    protected function addAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        return $this->subscriberWindow(null);
    }

    #[Csrf]
    protected function editAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $id         = (int) DI::getRequest()->getGetParameter('id');
        $subscriber = $id > 0 ? $this->subscriberRepository()->find($id) : null;
        if (!$subscriber instanceof NewsletterSubscriber || !$subscriber->isActive()) {
            return $this->subscribersRefuse('Diesen Abonnenten gibt es nicht mehr — die Liste neu laden.');
        }

        return $this->subscriberWindow($subscriber);
    }

    /**
     * GET renders the window, POST saves through {@see SubscriberList}: a new one with address,
     * name, language and consent; an existing one name and language. A refusal re-renders the
     * window with the sentence under its field and what was typed.
     */
    private function subscriberWindow(?NewsletterSubscriber $subscriber): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request = DI::getRequest();
        $list    = $this->subscriberList();
        $now     = new \DateTimeImmutable();
        $errors  = [];
        $form    = [
            'email'          => $subscriber?->getEmail() ?? '',
            'name'           => $subscriber?->getName() ?? '',
            'letter_salutation' => $subscriber?->getLetterSalutation() ?? '',
            'language'       => ($subscriber?->getLanguage() ?: $list->defaultLanguage),
            'consent_source' => $subscriber?->getConsentSource() ?? '',
            'consent_at'     => ($subscriber?->getConsentAt() ?? $now)->format('Y-m-d\TH:i'),
        ];

        if ($request->isPost()) {
            $post = $request->getPostParameters();
            // An existing subscriber: name, Briefanrede and language only — address and consent are the record.
            foreach ($subscriber === null ? array_keys($form) : ['name', 'letter_salutation', 'language'] as $key) {
                $form[$key] = trim((string) ($post[$key] ?? ''));
            }
            if ($subscriber !== null && !DI::getCsrfService()->validateEntityToken(trim((string) ($post['entity_csrf'] ?? '')), 'newsletterSubscriber', (int) $subscriber->getId())) {
                return $this->subscribersRefuse('Der Abonnent wurde inzwischen geändert — bitte neu laden.');
            }
            try {
                if ($subscriber === null) {
                    $consentAt = $form['consent_at'] === '' ? null : self::subscriberMinute($form['consent_at']);
                    if ($consentAt === false) {
                        throw new SubscriberRefused('Bitte Datum und Zeit angeben (z.B. 04.12.2026 10:20).', 'consent_at');
                    }
                    $added = $list->add($form['email'], $form['name'], $form['language'], $form['consent_source'], $consentAt, $this->subscribersActor(), $now, $form['letter_salutation']);

                    return $this->subscribersDone('Abonnent «' . $added->getEmail() . '» angelegt.');
                }
                $list->change((int) $subscriber->getId(), $form['name'], $form['language'], $now, $form['letter_salutation']);

                return $this->subscribersDone('Abonnent «' . $subscriber->getEmail() . '» gespeichert.');
            } catch (SubscriberRefused $e) {
                $errors[$e->field] = $e->getMessage();
            }
        }

        $suppression = $subscriber === null ? null : $this->suppressionRepository()->ofEmail($subscriber->getEmail());
        $this->help->attach(SubscribersLayout::TPL . '/edit.help', SubscribersLayout::NS, [], 'Hilfe: Abonnent');
        $response = $this->html([
            'subscriber'  => $subscriber,
            'suppression' => $suppression,
            'form'        => $form,
            'errors'      => $errors,
            'languages'   => $list->languages,
            'entityCsrf'  => $subscriber === null ? '' : DI::getCsrfService()->generateEntityToken('newsletterSubscriber', (int) $subscriber->getId()),
            'window'      => ListDefinition::isFetch($request),
            'origin'      => WindowOrigin::of($request),
            'actionBase'  => $this->subscribersBase(),
        ]);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials('edit', SubscribersLayout::TPL, SubscribersLayout::NS);

        return $response;
    }

    // ── the import window ────────────────────────────────────────────────

    /**
     * «Adressen einfügen / CSV importieren …» (`?mode=paste|csv`). POST `op=check` reads and
     * classifies (nothing written), `op=apply` writes the new ones — only when the check gives the
     * preview the button named ({@see SubscriberImport::apply()}); otherwise the new preview.
     */
    #[Csrf]
    protected function importAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request   = DI::getRequest();
        $mode      = $request->getGetParameter('mode') === 'csv' ? 'csv' : 'paste';
        $list      = $this->subscriberList();
        $import    = SubscriberImport::create();
        $policy    = $this->subscriberImportPolicy();
        $errors    = [];
        $notice    = '';
        $preview   = null;
        $form      = ['text' => '', 'language' => $list->defaultLanguage, 'consent_source' => '', 'csv_rows' => '', 'csv_name' => ''];

        if ($request->isPost()) {
            $post = $request->getPostParameters();
            foreach (array_keys($form) as $key) {
                $form[$key] = is_string($post[$key] ?? null) ? (string) $post[$key] : '';
            }
            $form['consent_source'] = trim($form['consent_source']);
            try {
                $rows = $this->subscriberImportRows($mode, $form, $list->languages, $policy);
                if (($post['op'] ?? '') === 'apply') {
                    try {
                        $written = $import->apply($rows, $form['consent_source'], (string) ($post['fingerprint'] ?? ''), $this->subscribersActor(), new \DateTimeImmutable());

                        return $this->subscribersDone($written === 0
                            ? 'Nichts übernommen — alle Adressen sind schon Abonnenten oder gesperrt.'
                            : ($written === 1 ? '1 Abonnent übernommen.' : ImportPreview::number($written) . ' Abonnenten übernommen.'));
                    } catch (ImportChanged $e) {
                        $preview = $e->preview;
                        $notice  = 'Die Adressen haben sich seit der Prüfung geändert — neu geprüft, nichts übernommen.';
                    }
                } else {
                    $preview = $import->check($rows);
                }
            } catch (SubscriberRefused $e) {
                $errors[$e->field] = $e->getMessage();
                if ($e->field === 'consent_source' && isset($rows)) {
                    $preview = $import->check($rows);
                }
            }
        }

        $this->help->attach(SubscribersLayout::TPL . '/import.help', SubscribersLayout::NS, [], 'Hilfe: Adressen importieren');
        $response = $this->html([
            'mode'         => $mode,
            'form'         => $form,
            'preview'      => $preview,
            'notice'       => $notice,
            'errors'       => $errors,
            'languages'    => $list->languages,
            'uploadPolicy' => $policy,
            'window'       => ListDefinition::isFetch($request),
            'origin'       => WindowOrigin::of($request),
            'actionBase'   => $this->subscribersBase(),
        ]);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials('import', SubscribersLayout::TPL, SubscribersLayout::NS);

        return $response;
    }

    /**
     * The rows of the import as posted: the pasted text, or — CSV — a newly chosen file (read,
     * then carried by the form as `csv_rows`), else the rows the form carries from before.
     *
     * @param array<string, string> $form by reference: `csv_rows` / `csv_name` follow a new file
     * @param list<string> $languages
     * @return list<array{line: int, email: string, name: string, language: string, langNote: string, letter: string}>
     * @throws SubscriberRefused
     */
    private function subscriberImportRows(string $mode, array &$form, array $languages, UploadPolicy $policy): array
    {
        if ($mode === 'paste') {
            if (trim($form['text']) === '') {
                throw new SubscriberRefused('Bitte die Adressen einfügen — eine pro Zeile.', 'text');
            }

            return SubscriberImport::readPaste($form['text'], $form['language'], $languages);
        }
        $file = DI::getRequest()->getUploadedFile('file');
        if ($file !== null && $file->error !== UPLOAD_ERR_NO_FILE) {
            $refusal = $policy->check($file);
            if ($refusal !== null) {
                throw new SubscriberRefused('Die Datei ist ' . $refusal . '.', 'file');
            }
            $rows             = SubscriberImport::readCsv((string) $file->bytes(), $languages);
            $form['csv_rows'] = SubscriberImport::encodeRows($rows);
            $form['csv_name'] = mb_substr(basename(str_replace('\\', '/', $file->originalName)), 0, 120);

            return $rows;
        }
        if ($form['csv_rows'] !== '') {
            return SubscriberImport::decodeRows($form['csv_rows'], $languages);
        }
        throw new SubscriberRefused('Bitte eine CSV-Datei wählen.', 'file');
    }

    /** The CSV file of the import — one file that travels with its form (`partials/uploadField`). */
    private function subscriberImportPolicy(): UploadPolicy
    {
        return new UploadPolicy(
            endpoint:   $this->subscribersBase() . '/import?mode=csv',
            field:      'file',
            multiple:   false,
            accept:     ['.csv', '.txt'],
            maxBytes:   SubscriberImport::MAX_BYTES,
            onConflict: UploadPolicy::CONFLICT_ERROR,
            shape:      'field',
            label:      'CSV-Datei hierher ziehen oder',
            hint:       'Spalten E-Mail, Name, Sprache, Briefanrede — erkannt an der Kopfzeile',
        );
    }

    // ── confirmations ────────────────────────────────────────────────────

    /** «Abmelden …» (⋮ of a subscriber). */
    #[Csrf]
    protected function confirmUnsubscribeAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        return $this->subscriberConfirm('unsubscribe');
    }

    /** «Löschen …» (⋮ of a subscriber). */
    #[Csrf]
    protected function confirmDeleteAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        return $this->subscriberConfirm('delete');
    }

    /** «Von der Sperrliste nehmen …» (⋮ of an undeliverable address on the Sperrliste). */
    #[Csrf]
    protected function confirmReleaseAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request = DI::getRequest();
        $id      = (int) $request->getGetParameter('id');
        $row     = $id > 0 ? $this->suppressionRepository()->find($id) : null;
        if (!$row instanceof NewsletterSuppression || $row->getReason() !== NewsletterSuppression::REASON_UNDELIVERABLE) {
            return $this->subscribersRefuse('Diese Adresse steht nicht (mehr) als unzustellbar auf der Sperrliste — die Liste neu laden.');
        }
        if ($request->isPost()) {
            $post = $request->getPostParameters();
            if (!DI::getCsrfService()->validateEntityToken(trim((string) ($post['entity_csrf'] ?? '')), 'newsletterSuppression', $id)) {
                return $this->subscribersRefuse('Die Sperrliste wurde inzwischen geändert — bitte neu laden.');
            }
            try {
                $released = $this->subscriberList()->release($id);
            } catch (SubscriberRefused $e) {
                return $this->subscribersRefuse($e->getMessage());
            }

            return $this->subscribersDone('«' . $released->getEmail() . '» ist nicht mehr als unzustellbar gesperrt.', 'blocked');
        }

        return $this->subscriberConfirmWindow([
            'kind'       => 'release',
            'mask'       => 'newsletter-suppression-release',
            'entity'     => 'newsletterSuppression:' . $id,
            'title'      => 'Von der Sperrliste nehmen',
            'email'      => $row->getEmail(),
            'submit'     => 'Von der Sperrliste nehmen',
            'danger'     => false,
            'action'     => $this->subscribersBase() . '/confirm-release?id=' . $id,
            'entityCsrf' => DI::getCsrfService()->generateEntityToken('newsletterSuppression', $id),
        ]);
    }

    private function subscriberConfirm(string $kind): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request    = DI::getRequest();
        $id         = (int) $request->getGetParameter('id');
        $subscriber = $id > 0 ? $this->subscriberRepository()->find($id) : null;
        if (!$subscriber instanceof NewsletterSubscriber || !$subscriber->isActive()) {
            return $this->subscribersRefuse('Diesen Abonnenten gibt es nicht mehr — die Liste neu laden.');
        }
        $email = $subscriber->getEmail();
        if ($request->isPost()) {
            $post = $request->getPostParameters();
            if (!DI::getCsrfService()->validateEntityToken(trim((string) ($post['entity_csrf'] ?? '')), 'newsletterSubscriber', $id)) {
                return $this->subscribersRefuse('Der Abonnent wurde inzwischen geändert — bitte neu laden.');
            }
            try {
                if ($kind === 'unsubscribe') {
                    $this->subscriberList()->unsubscribe($id, new \DateTimeImmutable());

                    return $this->subscribersDone('«' . $email . '» ist abgemeldet und steht auf der Sperrliste.');
                }
                $this->subscriberList()->delete($id);

                return $this->subscribersDone('Abonnent «' . $email . '» gelöscht.');
            } catch (SubscriberRefused $e) {
                return $this->subscribersRefuse($e->getMessage());
            }
        }

        return $this->subscriberConfirmWindow([
            'kind'       => $kind,
            'mask'       => 'newsletter-subscriber-' . $kind,
            'entity'     => 'newsletterSubscriber:' . $id,
            'title'      => $kind === 'unsubscribe' ? 'Abonnent abmelden' : 'Abonnent löschen',
            'email'      => $email,
            'submit'     => $kind === 'unsubscribe' ? 'Abmelden' : 'Löschen',
            'danger'     => true,
            'action'     => $this->subscribersBase() . '/confirm-' . $kind . '?id=' . $id,
            'entityCsrf' => DI::getCsrfService()->generateEntityToken('newsletterSubscriber', $id),
        ]);
    }

    /** @param array<string, mixed> $confirm */
    private function subscriberConfirmWindow(array $confirm): HtmlResponse
    {
        $request  = DI::getRequest();
        $response = $this->html([
            'confirm'    => $confirm,
            'window'     => ListDefinition::isFetch($request),
            'origin'     => WindowOrigin::of($request),
            'actionBase' => $this->subscribersBase(),
        ]);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials('confirm', SubscribersLayout::TPL, SubscribersLayout::NS);

        return $response;
    }

    // ── answers ──────────────────────────────────────────────────────────

    /**
     * Close the window and reload the list region it came from; without the script: flash + the
     * list (`$tab` = the action of the list to return to).
     */
    private function subscribersDone(string $flash, string $tab = 'list'): FetchResponse|RedirectResponse
    {
        $request = DI::getRequest();
        if (!ListDefinition::isFetch($request)) {
            $this->messageService->pushFlashAfterRedirect('success', $flash);

            return $this->redirect($this->subscribersBase() . '/' . $tab, 303);
        }
        $this->messageService->pushFlash('success', $flash);
        $response = $this->fetch()->setStatus('success')->addCommand('close-window');
        $origin   = WindowOrigin::of($request);
        if (str_starts_with($origin, 'region:')) {
            $response->addCommand('refresh-region', ['name' => substr($origin, strlen('region:'))]);
        }

        return $response;
    }

    private function subscribersRefuse(string $message): FetchResponse|RedirectResponse
    {
        if (ListDefinition::isFetch(DI::getRequest())) {
            return $this->fetchError($message);
        }
        $this->messageService->pushFlashAfterRedirect('error', $message);

        return $this->redirect($this->subscribersBase() . '/list', 303);
    }

    private function subscribersActor(): string
    {
        $name = trim((string) DI::getAuthService()->getCurrentUser()?->getUserName());

        return $name !== '' ? $name : 'backend';
    }

    /** `2026-12-04T10:20` (a `datetime-local` value) → the minute; false = not that shape. */
    private static function subscriberMinute(string $value): \DateTimeImmutable|false
    {
        $at = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', substr($value, 0, 16));

        return $at !== false && $at->format('Y-m-d\TH:i') === substr($value, 0, 16) ? $at : false;
    }
}
