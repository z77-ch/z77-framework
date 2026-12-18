<?php
namespace Z77\Module\Newsletter\Ui\Subscribers;

use Z77\Core\DI,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Http\Response\RedirectResponse,
    Z77\Core\Http\WindowOrigin,
    Z77\Module\Contact\Sections\ContactSections,
    Z77\Module\Newsletter\Entities\NewsletterSubscriber,
    Z77\Module\Newsletter\Entities\NewsletterSubscriberInterest,
    Z77\Module\Newsletter\Entities\NewsletterSuppression,
    Z77\Module\Newsletter\Marketing\ContactAddresses,
    Z77\Module\Newsletter\Marketing\MarketingRecords,
    Z77\Module\Newsletter\Repositories\NewsletterSubscriberRepository,
    Z77\Module\Newsletter\Repositories\NewsletterSuppressionRepository,
    Z77\Shared\Attributes\Csrf,
    Z77\Shared\Listing\ColumnChoice,
    Z77\Shared\Listing\ListDefinition,
    Z77\Shared\Upload\UploadPolicy
;

/**
 * Newsletter › Marketing-Datensätze (ADR-062 S5, ADR-063, marketing-record-bauplan stage 5; board
 * `MarketingDatensaetze`, owner 2026-12-17) — every address the installation knows with its answer to
 * advertising, and the suppression list. Mounted by a thin host controller in the backend (ADR-018):
 * `use SubscribersControllerTrait` + a one-line layout config delegating to
 * {@see SubscribersLayout::config()}; URL `/backend/newsletter/newsletter-subscribers/…`.
 *
 *   - `list` — every marketing record as a STANDARD LIST ({@see SubscriberListing}), after the
 *     reconciliation with the address providers: the ⋮ opens the row's menu, which offers what the
 *     answer allows; the answer with its origin (in words) and time;
 *   - `blocked` — the tab «Sperrliste» ({@see SuppressionListing}): who gets no newsletter, why,
 *     since when, from where; the ⋮ only on «unzustellbar» (Von der Sperrliste nehmen …);
 *   - toolbar: the tabs «Marketing-Datensätze» · «Sperrliste», the filter «Werbung ▾» of the first, then
 *     the help («KI-Assistent») — HELP-003;
 *   - action cell: the split picker «+ Datensatz | ▾» — the main part opens the record window,
 *     the menu «Marketing-Datensatz» and «Adressen einfügen / CSV importieren …»;
 *   - `add` / `edit` — the record WINDOW (ADR-047, action row first — ADR-049);
 *   - `consent` — «Einwilligung erfassen …», the yes of a record never asked: origin and time;
 *   - `import` — the import WINDOW: tabs «Einfügen» · «CSV-Datei», the origin, «Prüfen» → the preview,
 *     «n Adressen übernehmen» ({@see SubscriberImport});
 *   - `confirm-unsubscribe` / `confirm-delete` / `confirm-release` — the confirmations as windows:
 *     GET the question, POST (`#[Csrf]` + the entity token) the step ({@see SubscriberList}).
 *
 * Every step answers by closing its window, showing the window it was opened from anew (a deletion
 * closes it) and reloading the list (WindowOrigin); without the script the forms are pages that redirect
 * to the list. The record window also opens over the contact dialog ({@see subscribersContact()}); a step
 * there shows the dialog's section «Marketing» anew. No JavaScript of its own (Rule 7); the server checks every posted value and what the
 * record's answer allows. The using class MUST provide (via its
 * host base): `html()`, `fetch()`, `fetchError()`, `redirect()`, `em()`, `$layoutManager`,
 * `$messageService`, `$help`. Role: the screen's `controllerRole` EDITOR (ADR-062 decision 9),
 * declared in the backend config.
 */
trait SubscribersControllerTrait
{
    private const SUBSCRIBER_GONE    = 'Diesen Marketing-Datensatz gibt es nicht mehr — die Liste neu laden.';
    private const SUBSCRIBER_CHANGED = 'Der Marketing-Datensatz wurde inzwischen geändert — bitte neu laden.';

    /** URL root of THIS mount — every link of the fragment is built from it. */
    protected function subscribersBase(): string
    {
        return SubscribersLayout::BASE;
    }

    /**
     * The contact over whose dialog the window stands — `contact=` in the link of
     * {@see \Z77\Module\Newsletter\Marketing\ContactMarketingSection}, 0 = none. Every address of the window
     * carries it on ({@see subscribersContactQuery()}): a question opened from the window answers to the
     * window, and would not know the contact.
     */
    private function subscribersContact(): int
    {
        $id = DI::getRequest()->getGetParameter('contact');

        return is_string($id) && preg_match('/^[1-9]\d{0,9}$/', $id) === 1 ? (int) $id : 0;
    }

    private function subscribersContactQuery(): string
    {
        $id = $this->subscribersContact();

        return $id > 0 ? '&contact=' . $id : '';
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

    /** Tab «Marketing-Datensätze» — with the user's chosen columns («Spalten», `ColumnChoice::apply()`). */
    protected function listAction(): HtmlResponse
    {
        $request    = DI::getRequest();
        $records    = MarketingRecords::create();
        $this->subscribersReconcile($records);
        $lists      = $records->lists();
        $definition = ColumnChoice::apply(SubscriberListing::definition($lists));
        $state      = $definition->readRequest($request);
        $search     = SubscriberListing::search($state);
        $repository = $this->subscriberRepository();
        $total      = $repository->countSearch($search);
        $paging     = $state->paging($total);
        $rows       = $total === 0 ? [] : $repository->search($search, $paging->offset(), $paging->pageSize);

        $this->subscribersPageHelp($request);
        $response = $this->html([
            'rows'          => $rows,
            'interests'     => $lists->interests() !== [] && $definition->shows('interests') ? $this->em()->getRepository(NewsletterSubscriberInterest::class)->ofMany(array_column($rows, 'id')) : [],
            'lists'         => $lists,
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

    /**
     * The list is what the providers list NOW (a contact created a moment ago, the record of a contact
     * that was just deleted). A provider that throws leaves the list as it was and says so: the records
     * must stay reachable.
     */
    private function subscribersReconcile(MarketingRecords $records): void
    {
        try {
            $records->reconcile();
        } catch (\Throwable $e) {
            $this->messageService->pushFlash('error', 'Die Datensätze konnten nicht mit den Kontakten abgeglichen werden — die Liste zeigt den letzten Stand: ' . $e->getMessage());
        }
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
        // Its own page body (the layout pins `main` to the records): replaced in both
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
            $this->help->attach(SubscribersLayout::TPL . '/list.help', SubscribersLayout::NS, [], 'Hilfe: Marketing-Datensätze', toolbar: true);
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

    /** A record's ⋮ — only the `.be-menu` items. */
    protected function actionsAction(): HtmlResponse|FetchResponse
    {
        $record = $this->subscriberRepository()->record((int) DI::getRequest()->getGetParameter('id'));
        if ($record === null) {
            return $this->fetchError(self::SUBSCRIBER_GONE);
        }
        $response = $this->html([
            'record'     => $record,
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

    // ── the record window ────────────────────────────────────────────────

    #[Csrf]
    protected function addAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        return $this->subscriberWindow(null);
    }

    #[Csrf]
    protected function editAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $subscriber = $this->subscriberRepository()->ofId((int) DI::getRequest()->getGetParameter('id'));

        return $subscriber === null ? $this->subscribersRefuse(self::SUBSCRIBER_GONE) : $this->subscriberWindow($subscriber);
    }

    /**
     * GET renders the window, POST saves through {@see SubscriberList}: a new one with address and yes,
     * the person and the project's fields; an existing one the person and the project's fields. A refusal
     * re-renders the window with the sentence under its field and what was typed.
     */
    private function subscriberWindow(?NewsletterSubscriber $subscriber): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request = DI::getRequest();
        $list    = $this->subscriberList();
        $now     = new \DateTimeImmutable();
        $id      = (int) $subscriber?->getId();
        $errors  = [];
        $stored  = $subscriber === null ? ['periodicity' => '', 'dates' => [], 'interests' => []] : $list->records->fields($id);
        $form    = [
            'email'             => $subscriber?->getEmail() ?? '',
            'first_name'        => $subscriber?->getFirstName() ?? '',
            'name'              => $subscriber?->getNameAfterFirst() ?? '',
            'letter_salutation' => $subscriber?->getLetterSalutation() ?? '',
            'language'          => ($subscriber?->getLanguage() ?: $list->defaultLanguage),
            'consent_source'    => '',
            'consent_at'        => $now->format('Y-m-d\TH:i'),
        ];
        $fields  = [
            'periodicity' => $stored['periodicity'],
            'dates'       => array_map(static fn(\DateTimeImmutable $day): string => $day->format('Y-m-d'), $stored['dates']),
            'interests'   => $stored['interests'],
        ];
        $dirtyBase = '';

        if ($request->isPost()) {
            $post = $request->getPostParameters();
            // An existing record: the person and the project's fields — address and answer are the record.
            foreach ($subscriber === null ? array_keys($form) : ['first_name', 'name', 'letter_salutation', 'language'] as $key) {
                $form[$key] = is_string($post[$key] ?? null) ? trim($post[$key]) : '';
            }
            $strings = static fn(mixed $values): array => is_array($values) ? array_filter($values, is_string(...)) : [];
            $fields  = [
                'periodicity' => is_string($post['periodicity'] ?? null) ? $post['periodicity'] : $fields['periodicity'],
                'dates'       => $strings($post['dates'] ?? null) + $fields['dates'],
                'interests'   => array_values($strings($post['interests'] ?? null)),
            ];
            $dirtyBase = self::subscriberDirtyBase($post);
            if ($subscriber !== null && !DI::getCsrfService()->validateEntityToken(trim((string) ($post['entity_csrf'] ?? '')), 'newsletterSubscriber', $id)) {
                return $this->subscribersRefuse(self::SUBSCRIBER_CHANGED);
            }
            try {
                if ($subscriber === null) {
                    $added = $list->add($form['email'], $form['name'], $form['language'], $form['consent_source'], self::subscriberConsentAt($form['consent_at']), $this->subscribersActor(), $now, $form['letter_salutation'], $form['first_name'], $fields);

                    return $this->subscribersDone('Einwilligung von «' . $added->getEmail() . '» erfasst.');
                }
                $list->change($id, $form['name'], $form['language'], $now, $form['letter_salutation'], $form['first_name'], $fields);

                return $this->subscribersDone('Marketing-Datensatz «' . $subscriber->getEmail() . '» gespeichert.');
            } catch (SubscriberRefused $e) {
                $errors[$e->field] = $e->getMessage();
            }
        }

        $this->help->attach(SubscribersLayout::TPL . '/edit.help', SubscribersLayout::NS, [], 'Hilfe: Marketing-Datensatz');
        $response = $this->html([
            'record'     => $subscriber === null ? null : $this->subscriberRepository()->record($id),
            'form'       => $form,
            'fields'     => $fields,
            'stored'     => $stored,
            'lists'      => $list->records->lists(),
            'contact'    => $this->subscribersContactQuery(),
            'errors'     => $errors,
            'languages'  => $list->languages,
            'entityCsrf' => $subscriber === null ? '' : DI::getCsrfService()->generateEntityToken('newsletterSubscriber', $id),
            'window'     => ListDefinition::isFetch($request),
            'origin'     => WindowOrigin::of($request),
            'dirtyBase'  => $dirtyBase,
            'actionBase' => $this->subscribersBase(),
        ]);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials('edit', SubscribersLayout::TPL, SubscribersLayout::NS);

        return $response;
    }

    /** «Einwilligung erfassen …» (⋮ and window of a record never asked): origin and time of the yes. */
    #[Csrf]
    protected function consentAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request = DI::getRequest();
        $id      = (int) $request->getGetParameter('id');
        $record  = $this->subscriberRepository()->record($id);
        if ($record === null) {
            return $this->subscribersRefuse(self::SUBSCRIBER_GONE);
        }
        $list    = $this->subscriberList();
        $refusal = $list->refusalFor($record['email']);
        if ($refusal !== null) {
            return $this->subscribersRefuse('«' . $record['email'] . '»: ' . $refusal);
        }
        $now       = new \DateTimeImmutable();
        $form      = ['consent_source' => '', 'consent_at' => $now->format('Y-m-d\TH:i')];
        $errors    = [];
        $dirtyBase = '';
        if ($request->isPost()) {
            $post = $request->getPostParameters();
            foreach (array_keys($form) as $key) {
                $form[$key] = is_string($post[$key] ?? null) ? trim($post[$key]) : '';
            }
            $dirtyBase = self::subscriberDirtyBase($post);
            if (!DI::getCsrfService()->validateEntityToken(trim((string) ($post['entity_csrf'] ?? '')), 'newsletterSubscriber', $id)) {
                return $this->subscribersRefuse(self::SUBSCRIBER_CHANGED);
            }
            try {
                $list->consent($id, $form['consent_source'], self::subscriberConsentAt($form['consent_at']), $this->subscribersActor(), $now);

                return $this->subscribersDone('Einwilligung von «' . $record['email'] . '» erfasst.');
            } catch (SubscriberRefused $e) {
                $errors[$e->field] = $e->getMessage();
            }
        }

        $this->help->attach(SubscribersLayout::TPL . '/consent.help', SubscribersLayout::NS, [], 'Hilfe: Einwilligung erfassen');
        $response = $this->html([
            'record'     => $record,
            'contact'    => $this->subscribersContactQuery(),
            'form'       => $form,
            'errors'     => $errors,
            'entityCsrf' => DI::getCsrfService()->generateEntityToken('newsletterSubscriber', $id),
            'window'     => ListDefinition::isFetch($request),
            'origin'     => WindowOrigin::of($request),
            'dirtyBase'  => $dirtyBase,
            'actionBase' => $this->subscribersBase(),
        ]);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials('consent', SubscribersLayout::TPL, SubscribersLayout::NS);

        return $response;
    }

    /**
     * The time of a consent as typed — null = not given (the service takes now).
     *
     * @throws SubscriberRefused not a date and time
     */
    private static function subscriberConsentAt(string $value): ?\DateTimeImmutable
    {
        $at = $value === '' ? null : self::subscriberMinute($value);

        return $at === false ? throw new SubscriberRefused('Bitte Datum und Zeit angeben (z. B. 04.12.2026 10:20).', 'consent_at') : $at;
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
                            ? 'Nichts übernommen — alle Adressen haben schon ja gesagt oder sind gesperrt.'
                            : ($written === 1 ? '1 Adresse übernommen.' : ImportPreview::number($written) . ' Adressen übernommen.'));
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

    /** «Abmelden …» (⋮ and window of a record that did not say no). */
    #[Csrf]
    protected function confirmUnsubscribeAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        return $this->subscriberConfirm('unsubscribe');
    }

    /** «Löschen …» (⋮ and window of a record that answered). */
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
        $request = DI::getRequest();
        $id      = (int) $request->getGetParameter('id');
        $record  = $this->subscriberRepository()->record($id);
        if ($record === null) {
            return $this->subscribersRefuse(self::SUBSCRIBER_GONE);
        }
        $email = $record['email'];
        $list  = $this->subscriberList();
        if ($request->isPost()) {
            $post = $request->getPostParameters();
            if (!DI::getCsrfService()->validateEntityToken(trim((string) ($post['entity_csrf'] ?? '')), 'newsletterSubscriber', $id)) {
                return $this->subscribersRefuse(self::SUBSCRIBER_CHANGED);
            }
            try {
                if ($kind === 'unsubscribe') {
                    $list->unsubscribe($id, new \DateTimeImmutable());

                    return $this->subscribersDone('«' . $email . '» ist von Werbung abgemeldet.');
                }
                $list->delete($id);

                return $this->subscribersDone('Marketing-Datensatz «' . $email . '» gelöscht.', closesOrigin: true);
            } catch (SubscriberRefused $e) {
                return $this->subscribersRefuse($e->getMessage());
            }
        }

        return $this->subscriberConfirmWindow([
            'kind'       => $kind,
            'mask'       => 'newsletter-subscriber-' . $kind,
            'entity'     => 'newsletterSubscriber:' . $id,
            'title'      => $kind === 'unsubscribe' ? 'Von Werbung abmelden' : 'Marketing-Datensatz löschen',
            'email'      => $email,
            'answer'     => $record['answer'],
            'after'      => $kind === 'delete' ? $list->answerAfterDelete($email) : null,
            'submit'     => $kind === 'unsubscribe' ? 'Abmelden' : 'Löschen',
            'danger'     => true,
            'action'     => $this->subscribersBase() . '/confirm-' . $kind . '?id=' . $id . $this->subscribersContactQuery(),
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
     * Close the window and reload the list; a window it was opened from shows the new state, or closes
     * ($closesOrigin — the record it shows is gone); over the contact dialog its section «Marketing» shows
     * the new state, what is typed there stays. Without the script: flash + the list (`$tab` = the
     * action of the list to return to).
     */
    private function subscribersDone(string $flash, string $tab = 'list', bool $closesOrigin = false): FetchResponse|RedirectResponse
    {
        $request = DI::getRequest();
        if (!ListDefinition::isFetch($request)) {
            $this->messageService->pushFlashAfterRedirect('success', $flash);

            return $this->redirect($this->subscribersBase() . '/' . $tab, 303);
        }
        $this->messageService->pushFlash('success', $flash);
        $response = $this->fetch()->setStatus('success');
        $contact  = $this->subscribersContact();
        if ($contact > 0 && class_exists(ContactSections::class) && ContactAddresses::available()) {
            ContactSections::refresh($response, $contact);
        }
        $response->addCommand('close-window');
        $origin   = WindowOrigin::of($request);
        if (str_starts_with($origin, 'window:')) {
            $response->addCommand($closesOrigin ? 'close-window' : 'refresh-window', ['window' => substr($origin, strlen('window:'))]);
        }
        $response->addCommand('refresh-region', ['name' => str_starts_with($origin, 'region:')
            ? substr($origin, strlen('region:'))
            : ($tab === 'blocked' ? SuppressionListing::definition()->region() : SubscriberListing::definition()->region())]);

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

    /** The hash of the LOADED form a refused POST brings along, echoed into the re-render (core.js «dirty forms»); UX only. */
    private static function subscriberDirtyBase(array $post): string
    {
        $posted = $post['_dirty_base'] ?? '';

        return is_string($posted) && preg_match('/^[0-9a-f]{8}$/', $posted) === 1 ? $posted : '';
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
