<?php
namespace Z77\Module\Backend\Ui\Controllers\Content;

use Z77\Core\DI,
    Z77\Core\Exception\NotFoundException,
    Z77\Core\Http\RequestMode,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Services\TemplateRenderer,
    Z77\Module\Backend\Ui\Content\ContentEntry,
    Z77\Module\Backend\Ui\Content\ContentListing,
    Z77\Module\Backend\Ui\Controllers\BackendAbstractController,
    Z77\Persistence\Cleaning\BodyCleaner,
    Z77\Persistence\Concurrency\EntityStateHash,
    Z77\Shared\Attributes\Fetch,
    Z77\Shared\Attributes\HttpMethod,
    Z77\Shared\Content\BlockRegistry,
    Z77\Shared\Content\ContentExtensions,
    Z77\Shared\Content\ContentPreview,
    Z77\Shared\Content\ContentView,
    Z77\Shared\Entities\Content,
    Z77\Shared\Listing\ColumnChoice,
    Z77\Shared\Listing\ListDefinition,
    Z77\Shared\Repositories\ContentRepository,
    Z77\Shared\Services\ContentGroupService,
    Z77\Shared\Services\ContentVariantService,
    Z77\Shared\Validators\ContentValidator
;

/**
 * Backend editor for {@see Content} documents (slug-addressed, document storage).
 * Identity is (slug, language, variant) — there is no int id, so edit/delete/CSRF
 * key on "<slug>.<language>" for the live copy and "<slug>.<language>.<variant>"
 * for a variant (ADR-044 addendum; every request carries `variant`, '' = live).
 * Variants are created from a live row, previewed on the website with ?preview=
 * and published per set through {@see ContentVariantService}. Every live write
 * (save, add, active switch, publish, restore) goes through that service, which
 * keeps the previous live copy as a version `v-…` and stamps changedBy/changedAt
 * (ADR-045); a version is not edited, only restored or (ADMIN) deleted.
 * Access (backendConfig): EDITOR for all actions, ADMIN for confirmDelete/remove.
 * slotAction is the page editor (ADR-045 §4): one slot, in an iframe on the website.
 * Metadata (title, active) + the visual block editor built
 * from each BlockRenderer::schema(). A slug with a blueprint (ADR-044) is edited
 * in blueprint mode: fixed slots, no block add/remove/reorder, enforced on save.
 * Saves are guarded by an optimistic lock (entity_hash).
 * The list is a standard list since 2026-12-09 ({@see ContentListing}, board «Inhalte»
 * variant B): one row per content in the editing language with its group, version count
 * and open variants; the versions open in a window (versionsAction), the variant actions
 * are in the row's ⋮.
 * URL: /backend/content/content/{action}.
 */
class ContentController extends BackendAbstractController
{
    private function repo(): ContentRepository
    {
        return $this->em()->getRepository(Content::class);
    }

    private function csrfKey(Content $content): string
    {
        $key = $content->getSlug() . '.' . $content->getLanguage();

        return $content->isLive() ? $key : $key . '.' . $content->getVariant();
    }

    /** Username stamped on a live write (ADR-045). */
    private function username(): string
    {
        return DI::getAuthService()->getCurrentUser()->getUserName();
    }

    /** May the current user delete (a document, variant, version)? Same rule as the access config. */
    private function canDelete(): bool
    {
        $auth = DI::getAuthService();

        return $auth->canReach($auth->getCurrentUser(), 'backend', 'content', 'content', 'confirm-delete');
    }

    /** The document named by the GET parameters slug, language, variant ('' = live). */
    private function fromQuery(): ?Content
    {
        $slug    = (string)DI::getRequest()->getGetParameter('slug');
        $lang    = (string)DI::getRequest()->getGetParameter('language');
        $variant = ContentPreview::normalize((string)DI::getRequest()->getGetParameter('variant'));

        return ($slug !== '' && $lang !== '') ? $this->repo()->findBySlug($slug, $lang, $variant) : null;
    }

    protected function listAction(): HtmlResponse
    {
        // `?language=` is only the switch trigger; the active editing language is
        // session-sticky (see docs/topics/content.md). The list is then scoped to
        // that one language so de/fr documents never mix in the same view.
        $switch = (string)DI::getRequest()->getGetParameter('language');
        if ($switch !== '') {
            $this->setContentEditLanguage($switch);
        }
        $language = $this->contentEditLanguage();

        // A standard list (owner 2026-12-09, board «Inhalte» variant B without «Sprachen»): one row
        // per content in the editing language — variants and versions are no rows of their own.
        $request    = DI::getRequest();
        $definition = ColumnChoice::apply(ContentListing::definition());
        $state      = $definition->readRequest($request);
        $groups     = $this->contentGroups();
        $rows       = ContentListing::apply(
            ContentListing::entries($this->repo()->findAll(), $language, ContentGroupService::create()->all()),
            $state,
            $groups
        );
        $paging     = $state->paging(count($rows));
        $isFetch    = ListDefinition::isFetch($request);

        // The list's help (HELP-003): «Hilfe» at the right end of the toolbar — a page request only.
        if (!$isFetch) {
            $this->help->attach('Content/ContentController/list.help', self::NAMESPACE, [], 'Hilfe: Inhalte', toolbar: true);
        }
        $response = $this->html([
            'entries'       => array_slice($rows, $paging->offset(), $paging->pageSize),
            'groups'        => $groups,
            'definition'    => $definition,
            'state'         => $state,
            'paging'        => $paging,
            'editLanguage'  => $language,
            'editLanguages' => DI::getI18n()->getLanguages(),
        ]);
        if (!$isFetch) {
            // content/editor styles the modal block editor; modal CSS must be present
            // on the full page that opens it (a fetch-loaded modal cannot pull its own
            // stylesheet). List and button styles live in base.css (always loaded).
            $this->layoutManager->addCss('content/editor', self::NAMESPACE);
        }
        // Header band (act = «+ Inhalt», ADR-033 rev. 2026-10-08; hc2 = language tabs + the filter
        // «Status») is auto-loaded by convention from list.act.tpl.php / list.hc2.tpl.php — see
        // BackendAbstractController::loadHeaderSlots(); a fetch of the region takes `main` only.
        return $response;
    }

    /**
     * The groups of the list (`backendConfig['contentGroups']`, key → label, owner 2026-12-09 F7) —
     * one place, a project replaces the list in its copy of the config.
     *
     * @return array<string, string>
     */
    private function contentGroups(): array
    {
        $config = DI::getModuleManager()->getModuleConfig('backend');

        return ContentListing::groups((array) ($config?->get('contentGroups', []) ?? []));
    }

    /** The row of one content in one language — null when no document of it exists. */
    private function entry(string $slug, string $language): ?ContentEntry
    {
        if ($slug === '' || $language === '') {
            return null;
        }

        return ContentListing::entries(
            $this->repo()->findBy(['slug' => $slug, 'language' => $language]),
            $language,
            [$slug => ContentGroupService::create()->of($slug)]
        )[0] ?? null;
    }

    /** One list row as HTML — the `_row` partial the list renders, for `replaceRow` (the switch). */
    private function rowHtml(ContentEntry $entry): string
    {
        return (new TemplateRenderer(self::NAMESPACE))->partial('Content/ContentController/_row', [
            'entry'      => $entry,
            'groups'     => $this->contentGroups(),
            'definition' => ColumnChoice::apply(ContentListing::definition()),
        ]);
    }

    /**
     * The list reloads its region — after a save, a create, «Variante anlegen» or a delete: the
     * row's place depends on its title and group, and a row's counts on its variants and versions.
     */
    private function refreshList(FetchResponse $response): FetchResponse
    {
        return $response->addCommand('refresh-region', ['name' => ContentListing::definition()->region()]);
    }

    protected function addAction(): HtmlResponse|FetchResponse
    {
        // A new document inherits the active editing language (the mode is the
        // single source — no per-document language picker, so content cannot be
        // entered under the wrong language). Switch the mode to add another.
        // Always the live copy; variants come from «Variante anlegen».
        $content = new Content();
        $content->setLanguage($this->contentEditLanguage());
        $content->setVariant('');

        return $this->edit($content, true);
    }

    protected function editAction(): HtmlResponse|FetchResponse
    {
        $content = $this->fromQuery();
        if ($content === null) {
            return $this->fetchError('Inhalt nicht gefunden');
        }
        // A version is history: it is restored, not changed.
        if ($content->isVersion()) {
            return $this->fetchError('Eine Version wird nicht bearbeitet — erst wiederherstellen.');
        }

        return $this->edit($content, false);
    }

    private function edit(Content $content, bool $isNew): HtmlResponse|FetchResponse
    {
        $registry     = BlockRegistry::assemble();
        $knownTypes   = $registry->types();
        $schemas      = $registry->schemas();
        $extensions   = ContentExtensions::assemble();
        $origKey      = $this->csrfKey($content); // identity captured before hydration
        $origSlug     = $content->getSlug();
        $origLang     = $content->getLanguage();
        $origVariant  = $content->getVariant();
        $origChangedBy = $content->getChangedBy();
        $origChangedAt = $content->getChangedAt();
        // The group is the CONTENT's, kept once per slug for every language (owner 2026-12-09,
        // ContentGroup) — not a field of this document, so no version, restore or publish carries
        // it. Only the live copy's dialog offers it: a variant shares its content's group.
        $groupService = ContentGroupService::create();
        $groups       = $content->isLive() ? $this->contentGroups() : [];
        $group        = $isNew ? '' : $groupService->of($origSlug);
        $storedBlocks = $content->getBlocks();     // orphans are always taken from here
        $rawBlocks    = '';
        $validator    = null;
        // The hash of the state the form was rendered from. GET: the loaded
        // document; after a failed POST the SUBMITTED hash is re-issued unchanged
        // (pattern NavigationController) — a conflict stays a conflict until reload.
        $entityHash   = '';

        if (DI::getRequest()->isPost()) {
            $body      = DI::getRequest()->getJsonBody();
            $rawBlocks = is_string($body['blocks'] ?? null) ? $body['blocks'] : '';

            if (!$isNew) {
                $csrf = trim($body['entity_csrf'] ?? '');
                if (!DI::getCsrfService()->validateEntityToken($csrf, 'content', $origKey)) {
                    return $this->fetchError('Invalid token');
                }
            }

            // Built BEFORE mapFromArray: the lock compares the submitted hash with the
            // STORED state, which $content still carries at this point.
            $validator = new ContentValidator($content, $knownTypes, $this->repo(), $isNew, $rawBlocks, $schemas);
            if (!$isNew) {
                $entityHash = trim($body['entity_hash'] ?? '');
                $validator->guardStoredState($entityHash);
            }

            $content->mapFromArray(BodyCleaner::cleanFor(Content::class, $body));

            // slug + language + variant are the identity — immutable on edit
            // (renaming would orphan the old file). BodyCleaner passes `variant`
            // through like any other field, so all three are forced back from the
            // loaded record: a crafted body can neither rename a document nor move
            // it into another set.
            // changedBy/changedAt pass BodyCleaner too; they are the server's
            // (ADR-045) — back to the stored values, a live save stamps anew.
            $content->setChangedBy($origChangedBy);
            $content->setChangedAt($origChangedAt);
            // The group is a choice from the configured list (owner 2026-12-09, F7): checked by the
            // validator; without a configured list (or in a variant) the dialog shows no field —
            // the stored one stays.
            if ($groups !== []) {
                $group = is_string($body['group'] ?? null) ? trim($body['group']) : $group;
                $validator->useGroups(array_keys($groups), $group);
            }
            if (!$isNew) {
                $content->setSlug($origSlug);
                $content->setLanguage($origLang);
                $content->setVariant($origVariant);
            } else {
                // A new document's language is the editing mode, not the (read-only)
                // form field — a crafted body cannot place it under another language.
                // And it is the live copy, whatever the body says.
                $content->setLanguage($this->contentEditLanguage());
                $content->setVariant('');
            }

            // Blueprint document: save exactly its slots, whatever the body says.
            $blueprint = $extensions->blueprint($content->getSlug());
            if ($blueprint !== null) {
                $content->setBlocks($blueprint->enforce($content->getBlocks(), $storedBlocks, $schemas));
            }
            $validator->useBlueprint($blueprint);
            // A CHANGED document reference must name a document the store lets stand there
            // (media-picker P2b) — the picker is the convenience, this is the gate.
            $validator->useDocuments($extensions->documents(), $storedBlocks);
        }

        $validator ??= new ContentValidator($content, $knownTypes, $this->repo(), $isNew, $rawBlocks, $schemas);
        $blueprint   = $extensions->blueprint($content->getSlug());

        if (DI::getRequest()->isPost() && $validator->isValid()) {
            if ($content->isLive()) {
                // Archives the stored live copy as a version, stamps this one.
                ContentVariantService::create()->saveLive($content, $this->username());
            } else {
                // A variant save: no version, no stamp (ADR-045).
                $this->em()->persist($content);
                $this->em()->flush();
            }
            // The content's group, for every language at once — after the document, so a refused
            // save writes neither. A NEW document may be a new language of an existing content:
            // its «ohne Gruppe» (the dialog cannot know the slug in advance) leaves that group as is.
            if ($groups !== [] && (!$isNew || $group !== '')) {
                $groupService->set($content->getSlug(), $group);
            }

            $flash = $isNew
                ? 'Inhalt «' . $content->getSlug() . '» angelegt'
                : 'Inhalt «' . $content->getSlug() . '» gespeichert';

            $this->messageService->pushFlash('success', $flash);
            if (!$content->isLive()) {
                // A variant save: the list shows no variant's title or blocks — nothing to refresh.
                return $this->fetch()->setStatus('success')->addCommand('close-modal');
            }
            // A new content or a live save: the list reloads its region (2026-12-09) — the row's
            // place follows its title and group, a live save adds a version to the row's count.
            return $this->refreshList($this->fetch()->setStatus('success')->addCommand('close-modal'));
        }

        $entityCsrf = !$isNew ? DI::getCsrfService()->generateEntityToken('content', $origKey) : '';
        if (!$isNew && !DI::getRequest()->isPost()) {
            $entityHash = EntityStateHash::of($content);
        }

        $this->help->attach('Content/ContentController/edit.help', self::NAMESPACE, [], 'Hilfe: Inhalt');
        $response = $this->html([
            'content'    => $content,
            'isNew'      => $isNew,
            'knownTypes' => $knownTypes,
            'schemas'    => $schemas,
            'blueprint'  => $blueprint,
            'actions'    => $extensions->actions(),
            'entityCsrf' => $entityCsrf,
            'entityHash' => $entityHash,
            'validator'  => $validator,
            'rawBlocks'  => $rawBlocks,
            'documents'  => $extensions->documents(),
            'groups'     => $groups,
            'group'      => $group,
        ]);
        $this->layoutManager->addPartials('edit', 'Content/ContentController', self::NAMESPACE);
        $response->addCommand('load-script', [
            'src'   => $this->layoutManager->resolveJsPath('content/editor', self::NAMESPACE),
            'init'  => 'content-editor',
            'scope' => '[data-z77-popup-body]',
        ]);
        $this->loadMediaField($response, $extensions);
        return $response;
    }

    /**
     * The page editor (ADR-045 §4): ONE blueprint slot of one document, opened
     * from a «Bearbeiten» button on the website in an iframe.
     *
     * GET  (page mode) — a bare backend page (html-bare-skeleton: backend CSS,
     *      no topbar/menu) with the blueprint editor for that slot only.
     * POST (fetch)     — merges the posted slot into the STORED blocks
     *      (Blueprint::enforceSlot(): every other slot and every orphan from the
     *      store, whatever the body carries), then the same validator,
     *      optimistic lock and save rule as the backend editor. Success answers
     *      with the command `post-message` {type: 'z77:content-saved'}: core.js
     *      hands it to the parent window (same origin), whose content-edit.js
     *      reloads the page. A failed save re-renders the form in place.
     *
     * Query: slug, language, variant (the document the page SHOWED, '' = live),
     * slot, preview (the page's ?preview= key, optional). Where a save goes:
     *   - variant given            → that variant (no version, no stamp);
     *   - live + preview key       → the preview set: the set's copy of the
     *                                document if it has one by now, otherwise a
     *                                new variant = the stored live copy + this slot;
     *   - live, no preview         → live, through saveLive() (version rule).
     * Versions (a `v-…` variant or preview key) are refused: history is restored,
     * not edited. Access: EDITOR, like the rest of the editor (backendConfig).
     */
    protected function slotAction(): HtmlResponse|FetchResponse
    {
        $request = DI::getRequest();
        $slug    = (string)$request->getGetParameter('slug');
        $lang    = (string)$request->getGetParameter('language');
        $variant = ContentPreview::normalize((string)$request->getGetParameter('variant'));
        $slotKey = (string)$request->getGetParameter('slot');
        $preview = ContentPreview::normalize((string)$request->getGetParameter('preview'));

        $extensions = ContentExtensions::assemble();
        $blueprint  = $slug !== '' ? $extensions->blueprint($slug) : null;
        $slot       = $blueprint?->slot($slotKey);
        if ($slot === null) {
            return $this->slotError('Dieser Abschnitt ist nicht bearbeitbar.');
        }
        if (ContentPreview::isVersionKey($variant) || ContentPreview::isVersionKey($preview)) {
            return $this->slotError('Eine Version wird nicht bearbeitet — erst wiederherstellen.');
        }

        // The document the form edits. A live copy shown in a preview goes into
        // the set: if the set holds this document by now (an earlier save from
        // the same page), that copy is edited instead of creating a second one.
        $content = null;
        if ($variant !== '') {
            $content = $lang !== '' ? $this->repo()->findBySlug($slug, $lang, $variant) : null;
        } elseif ($preview !== '') {
            $content = $lang !== '' ? $this->repo()->findBySlug($slug, $lang, $preview) : null;
        }
        $intoSet = $content === null && $variant === '' && $preview !== '';
        $content ??= $lang !== '' ? $this->repo()->findBySlug($slug, $lang) : null;
        if ($content === null) {
            return $this->slotError('Inhalt nicht gefunden');
        }

        $registry   = BlockRegistry::assemble();
        $schemas    = $registry->schemas();
        $origKey    = $this->csrfKey($content);
        $validator  = null;
        $entityHash = '';
        $rawBlocks  = '';
        $slotUrl    = ContentView::slotEditorUrl($slug, $lang, $variant, $slotKey, $preview);

        if ($request->isPost()) {
            $body      = $request->getJsonBody();
            $rawBlocks = is_string($body['blocks'] ?? null) ? $body['blocks'] : '';

            $csrf = trim($body['entity_csrf'] ?? '');
            if (!DI::getCsrfService()->validateEntityToken($csrf, 'content', $origKey)) {
                return $this->fetchError('Invalid token');
            }

            // Lock against the STORED state the form was rendered from (the
            // live copy when the save creates the set's copy).
            $validator  = new ContentValidator($content, $registry->types(), $this->repo(), false, $rawBlocks, $schemas);
            $entityHash = trim($body['entity_hash'] ?? '');
            $validator->guardStoredState($entityHash);

            // Only the blocks change — never title, active, identity or stamps.
            $storedBlocks = $content->getBlocks();
            $posted = json_decode($rawBlocks, true);
            $content->setBlocks($blueprint->enforceSlot(
                $slotKey,
                is_array($posted) ? $posted : [],
                $content->getBlocks(),
                $schemas
            ));
            $validator->useBlueprint($blueprint);
            $validator->useDocuments($extensions->documents(), $storedBlocks);

            if ($validator->isValid()) {
                $service = ContentVariantService::create();
                if ($intoSet) {
                    // $content is the loaded live copy with the edited blocks in
                    // memory; the live FILE is not written — the copy goes into the set.
                    try {
                        $service->createVariant($content, $preview);
                    } catch (\DomainException $e) {
                        return $this->fetchError($e->getMessage());
                    }
                } elseif ($content->isLive()) {
                    $service->saveLive($content, $this->username());
                } else {
                    $this->em()->persist($content);
                    $this->em()->flush();
                }

                return $this->fetch()
                    ->setStatus('success')
                    ->addCommand('post-message', ['message' => [
                        'type' => 'z77:content-saved',
                        'slug' => $slug,
                        'slot' => $slotKey,
                    ]]);
            }
        }

        $validator ??= new ContentValidator($content, $registry->types(), $this->repo(), false, $rawBlocks, $schemas);
        if (!$request->isPost()) {
            $entityHash = EntityStateHash::of($content);
        }

        // The editor partial goes into `main` BEFORE html(): initialize() adds
        // the action template only when `main` is empty — this action has none,
        // the form is the backend editor's own edit.tpl.php in slot mode.
        $this->layoutManager->addPartials('edit', 'Content/ContentController', self::NAMESPACE);
        $response = $this->html([
            'content'    => $content,
            'isNew'      => false,
            'knownTypes' => $registry->types(),
            'schemas'    => $schemas,
            'blueprint'  => $blueprint,
            'actions'    => $extensions->actions(),
            'entityCsrf' => DI::getCsrfService()->generateEntityToken('content', $origKey),
            'entityHash' => $entityHash,
            'validator'  => $validator,
            'rawBlocks'  => $rawBlocks,
            'slot'       => $slot,
            'slotUrl'    => $slotUrl,
            'slotTarget' => $intoSet ? $preview : '',
            'documents'  => $extensions->documents(),
        ]);

        if ($request->getMode() === RequestMode::Fetch) {
            // A failed save: the form is re-rendered into [data-z77-popup-body],
            // which on the bare page is the page body itself (html-bare-skeleton).
            $response->addCommand('load-script', [
                'src'   => $this->layoutManager->resolveJsPath('content/editor', self::NAMESPACE),
                'init'  => 'content-editor',
                'scope' => '[data-z77-popup-body]',
            ]);
            $this->loadMediaField($response, $extensions);
            return $response;
        }

        // Full page inside the iframe: no shell chrome, no shell scripts. The
        // module layoutConfig registered them for every backend page; they are
        // taken off here, explicitly, for this one page.
        $this->layoutManager->setSkeletonTemplate('html-bare-skeleton', self::NAMESPACE);
        foreach (['shellTopbar', 'subnav', 'noindexBanner', 'systemBanner'] as $section) {
            $this->layoutManager->removeSection($section);
        }
        $this->layoutManager->removeJs(['panel-toggle', 'split', 'appearance', 'system/cache', 'shell']);
        $this->layoutManager->addCss('content/editor', self::NAMESPACE);
        $this->layoutManager->addJs('content/editor', self::NAMESPACE);
        $this->layoutManager->addJs('content/slot', self::NAMESPACE);
        if ($extensions->documents() !== null) {
            // The media field of `document` fields (module-dms, media-picker P2b).
            $this->layoutManager->addJs(self::MEDIA_FIELD_JS, self::MEDIA_FIELD_NS);
        }

        return $response;
    }

    /** The media field's script (module-dms) — loaded where the editor shows `document` fields. */
    private const MEDIA_FIELD_JS = 'documents/media-field';
    private const MEDIA_FIELD_NS = 'Z77\\Module\\Dms';

    /**
     * A fetched editor (the popup, the slot form re-rendered after a failed save) loads the
     * media field's script with the form — only when an asset store answers for `document`
     * fields (ContentExtensions::documents(), declared by module-dms).
     */
    private function loadMediaField(HtmlResponse $response, ContentExtensions $extensions): void
    {
        if ($extensions->documents() === null) {
            return;
        }
        $response->addCommand('load-script', [
            'src'   => $this->layoutManager->resolveJsPath(self::MEDIA_FIELD_JS, self::MEDIA_FIELD_NS),
            'init'  => 'dms-media-field',
            'scope' => '[data-z77-popup-body]',
        ]);
    }

    /** An error of the slot editor: a flash on a fetch, a 404 on the page. */
    private function slotError(string $text): FetchResponse
    {
        if (DI::getRequest()->getMode() !== RequestMode::Fetch) {
            throw new NotFoundException($text);
        }
        return $this->fetchError($text);
    }

    protected function confirmDeleteAction(): HtmlResponse|FetchResponse
    {
        $content = $this->fromQuery();
        if ($content === null) {
            return $this->fetchError('Inhalt nicht gefunden');
        }

        $entityCsrf = DI::getCsrfService()->generateEntityToken('content', $this->csrfKey($content));

        $response = $this->html(['content' => $content, 'entityCsrf' => $entityCsrf]);
        $this->layoutManager->addPartials('confirmDelete', 'Content/ContentController', self::NAMESPACE);
        return $response;
    }

    /**
     * The ⋮ context menu (owner 2026-12-09, board «Inhalte» 5a). Two callers:
     *
     *   - a LIST row (`variant` empty): the content in its language — «Bearbeiten», «Versionen (n) …»
     *     (the window), «Variante anlegen», per open variant «Variante … bearbeiten», «Vorschau der
     *     Variante öffnen», «Satz … veröffentlichen …» and (ADMIN) «Variante … löschen …»; «Löschen …»
     *     (ADMIN) — what the variant rows of the list offered until 2026-12-09 moved in here;
     *   - a VERSION row of the window «Versionen» (`variant` = the version key): «Vorschau öffnen»,
     *     «Wiederherstellen …», «Löschen …» (ADMIN) — as the version rows of the list offered.
     */
    protected function actionsAction(): HtmlResponse|FetchResponse
    {
        $request = DI::getRequest();
        $variant = ContentPreview::normalize((string) $request->getGetParameter('variant'));

        if ($variant !== '') {
            $version = $this->fromQuery();
            if ($version === null || !$version->isVersion()) {
                return $this->fetchError('Version nicht gefunden');
            }
            $response = $this->html([
                'version'    => $version,
                'previewUrl' => $this->previewUrl($version),
                'canDelete'  => $this->canDelete(),
            ]);
        } else {
            $entry = $this->entry((string) $request->getGetParameter('slug'), (string) $request->getGetParameter('language'));
            if ($entry === null) {
                return $this->fetchError('Inhalt nicht gefunden');
            }
            $previews = [];
            foreach ($entry->variants as $open) {
                $previews[$open->getVariant()] = $this->previewUrl($open);
            }
            $response = $this->html([
                'row'       => $entry,
                'previews'  => $previews,
                'canDelete' => $this->canDelete(),
            ]);
        }
        $this->layoutManager->addPartials('actions', 'Content/ContentController', self::NAMESPACE);

        return $response;
    }

    /**
     * The website start page in the document's language, with the variant's (or version's) key.
     * A backend request has no ?preview= of its own, so localizedUrl() adds none; the key is
     * added here, explicitly.
     */
    private function previewUrl(Content $content): string
    {
        return ContentPreview::carry(localizedUrl('/', $content->getLanguage()), $content->getVariant());
    }

    /**
     * The window «Versionen» of one content (owner 2026-12-09, board «Inhalte» 5b, F2): a centred
     * window (ADR-047), × closes, no action row (nothing to save); the state line names the live
     * copy's last save; below a standard list of the versions ({@see ContentListing::versionsDefinition()})
     * — ⋮ per version with the version actions of before (preview, restore, delete for ADMIN).
     * Opened from the list row's ⋮ «Versionen (n) …»; without the script the same markup is a page.
     */
    protected function versionsAction(): HtmlResponse|FetchResponse
    {
        $request = DI::getRequest();
        // Through apply() like every definition of this controller (listing.md E9) — the window's
        // list offers no «Spalten» (a list inside a window), so no stored choice ever applies.
        $definition = ColumnChoice::apply(ContentListing::versionsDefinition());
        $state      = $definition->readRequest($request);
        $entry      = $this->entry($state->extra('slug'), $state->extra('language'));
        if ($entry === null) {
            return $this->fetchError('Inhalt nicht gefunden');
        }
        $rows   = ContentListing::applyVersions($entry->versions, $state);
        $paging = $state->paging(count($rows));

        $this->help->attach('Content/ContentController/list.help', self::NAMESPACE, [], 'Hilfe: Versionen');
        $response = $this->html([
            'entry'      => $entry,
            'versions'   => array_slice($rows, $paging->offset(), $paging->pageSize),
            'definition' => $definition,
            'state'      => $state,
            'paging'     => $paging,
            'window'     => ListDefinition::isFetch($request),
        ]);
        $this->layoutManager->addPartials('versions', 'Content/ContentController', self::NAMESPACE);

        return $response;
    }

    #[Fetch, HttpMethod('POST')]
    protected function removeAction(): FetchResponse
    {
        $body    = DI::getRequest()->getJsonBody();
        $slug    = (string)($body['slug'] ?? '');
        $lang    = (string)($body['language'] ?? '');
        $variant = ContentPreview::normalize((string)($body['variant'] ?? ''));

        if ($slug === '' || $lang === '') {
            return $this->fetchError('Missing slug/language');
        }

        $content = $this->repo()->findBySlug($slug, $lang, $variant);
        if ($content === null) {
            return $this->fetchError('Inhalt nicht gefunden');
        }

        // Checked against the key of the record found — the key confirmDeleteAction
        // bound the token to (slug.lang, or slug.lang.variant for a variant).
        $csrf = trim($body['entity_csrf'] ?? '');
        if (!DI::getCsrfService()->validateEntityToken($csrf, 'content', $this->csrfKey($content))) {
            return $this->fetchError('Invalid token');
        }

        $this->em()->remove($content);
        // The last document of the content (any language, variant or version) is gone: its group
        // goes with it — a new content under the same slug starts without one.
        if ($this->repo()->findBy(['slug' => $content->getSlug()]) === []) {
            ContentGroupService::create()->forget($content->getSlug());
        }

        // A version leaves the window «Versionen» (its row there is `content:<slug.lang.v-…>`); the
        // list reloads its region in every case — the row's version count, its variant, or the row
        // itself (a live copy's variants and versions are files of their own and stay; a content
        // left with only those keeps its row, without a switch).
        $what = $content->isLive() ? 'Inhalt' : ($content->isVersion() ? 'Version von' : 'Variante ' . $content->getVariant() . ' von');
        $this->messageService->pushFlash('success', $what . ' «' . $content->getSlug() . '» gelöscht');
        $response = $this->fetch()->setStatus('success');
        if ($content->isVersion()) {
            $response->removeRow('content', $this->csrfKey($content));
        }

        return $this->refreshList($response->addCommand('close-modal'));
    }

    /**
     * Inline active toggle from the list view (global CSRF, no entity token —
     * non-destructive). On a live copy it is a live write like any save, so it
     * leaves a version (ADR-045: every live save); a version itself is not switched.
     * The switch posts its new state (`value`); a state it already has writes nothing.
     * The live row answers in place with its own partial (FETCH-ROW-001): muted and struck
     * through under «Alle», still in view under «Aktive» until the next load — its version
     * count grows by the one this write kept.
     */
    #[Fetch, HttpMethod('POST')]
    protected function toggleActiveAction(): FetchResponse
    {
        $content = $this->fromQuery();
        if ($content === null) {
            return $this->fetchError('Inhalt nicht gefunden');
        }
        if ($content->isVersion()) {
            return $this->fetchError('Eine Version wird nicht geändert — erst wiederherstellen.');
        }

        $body   = DI::getRequest()->getJsonBody();
        $active = array_key_exists('value', $body) ? (bool) $body['value'] : !$content->isActive();
        if ($active !== $content->isActive()) {
            $content->setActive($active);
            if ($content->isLive()) {
                ContentVariantService::create()->saveLive($content, $this->username());
            } else {
                $this->em()->persist($content);
                $this->em()->flush();
            }
        }

        $response = $this->fetch()->setStatus('success');
        $entry    = $content->isLive() ? $this->entry($content->getSlug(), $content->getLanguage()) : null;

        return $entry !== null ? $response->replaceRow('content', $entry->id(), $this->rowHtml($entry)) : $response;
    }

    /**
     * «Variante anlegen» (live rows only): copies the live document into an
     * existing set or a new one. GET renders the modal, POST creates the copy.
     */
    protected function createVariantAction(): HtmlResponse|FetchResponse
    {
        $content = $this->fromQuery();
        if ($content === null || !$content->isLive()) {
            return $this->fetchError('Inhalt nicht gefunden');
        }

        // The sets this document can join: every existing set that does not hold it yet.
        $sets = array_values(array_filter(
            $this->repo()->variantKeys(),
            fn(string $key) => $this->repo()->findBySlug($content->getSlug(), $content->getLanguage(), $key) === null
        ));

        if (DI::getRequest()->isPost()) {
            $body = DI::getRequest()->getJsonBody();

            $csrf = trim($body['entity_csrf'] ?? '');
            if (!DI::getCsrfService()->validateEntityToken($csrf, 'content', $this->csrfKey($content))) {
                return $this->fetchError('Invalid token');
            }

            // '' = «Neuer Satz» (name + random tail). Otherwise it must be one of
            // the offered sets — a crafted key cannot skip the random tail.
            $set = (string)($body['set'] ?? '');
            if ($set === '') {
                $key = ContentPreview::newKey((string)($body['name'] ?? ''));
            } elseif (in_array($set, $sets, true)) {
                $key = $set;
            } else {
                return $this->fetchError('Satz nicht verfügbar');
            }

            try {
                $variant = ContentVariantService::create()->createVariant($content, $key);
            } catch (\DomainException $e) {
                return $this->fetchError($e->getMessage());
            }

            // The row's «Variante» names the new key (and its ⋮ offers it): the list reloads its region.
            $this->messageService->pushFlash(
                'success',
                'Variante «' . $variant->getVariant() . '» von «' . $content->getSlug() . '» angelegt'
            );
            return $this->refreshList($this->fetch()->setStatus('success')->addCommand('close-modal'));
        }

        $this->help->attach('Content/ContentController/createVariant.help', self::NAMESPACE, [], 'Hilfe: Variante');
        $response = $this->html([
            'content'    => $content,
            'sets'       => $sets,
            'entityCsrf' => DI::getCsrfService()->generateEntityToken('content', $this->csrfKey($content)),
        ]);
        $this->layoutManager->addPartials('createVariant', 'Content/ContentController', self::NAMESPACE);
        return $response;
    }

    /** «Satz veröffentlichen»: confirm modal listing every document of the set, all languages. */
    protected function confirmPublishAction(): HtmlResponse|FetchResponse
    {
        $key       = ContentPreview::normalize((string)DI::getRequest()->getGetParameter('variant'));
        $documents = $this->repo()->findByVariant($key);
        if ($documents === []) {
            return $this->fetchError('Satz nicht gefunden');
        }
        usort($documents, fn(Content $a, Content $b) =>
            [$a->getSlug(), $a->getLanguage()] <=> [$b->getSlug(), $b->getLanguage()]);

        $response = $this->html([
            'setKey'     => $key,
            'documents'  => $documents,
            'entityCsrf' => DI::getCsrfService()->generateEntityToken('content-set', $key),
        ]);
        $this->layoutManager->addPartials('confirmPublish', 'Content/ContentController', self::NAMESPACE);
        return $response;
    }

    /**
     * Publishes a set — destructive (the live copies are replaced), so the entity
     * token is bound to the set key. The previous live copies become versions
     * `v-…` (one key per run); see ContentVariantService::publish().
     */
    #[Fetch, HttpMethod('POST')]
    protected function publishAction(): FetchResponse
    {
        $body = DI::getRequest()->getJsonBody();
        $key  = ContentPreview::normalize((string)($body['variant'] ?? ''));
        if ($key === '') {
            return $this->fetchError('Missing variant');
        }

        $csrf = trim($body['entity_csrf'] ?? '');
        if (!DI::getCsrfService()->validateEntityToken($csrf, 'content-set', $key)) {
            return $this->fetchError('Invalid token');
        }

        try {
            $report = ContentVariantService::create()->publish($key, $this->username());
        } catch (\DomainException $e) {
            return $this->fetchError($e->getMessage());
        }

        $count = count($report['published']);
        $text  = 'Satz «' . $key . '» veröffentlicht (' . $count . ' Dokument' . ($count === 1 ? '' : 'e') . ')';
        if ($report['archive'] !== '') {
            $text .= ' — bisherige Fassungen als Version «' . $report['archive'] . '» gesichert';
        }
        // Still `reload`: the list changes shape — the set's rows leave, live rows change,
        // a version row appears per replaced live copy (in every language of the set).
        $this->messageService->pushFlashAfterRedirect('success', $text);

        return $this->fetch()
            ->setStatus('success')
            ->addCommand('close-modal')
            ->addCommand('reload');
    }

    /** «Wiederherstellen» (version rows only): confirm modal. */
    protected function confirmRestoreAction(): HtmlResponse|FetchResponse
    {
        $version = $this->fromQuery();
        if ($version === null || !$version->isVersion()) {
            return $this->fetchError('Version nicht gefunden');
        }

        $response = $this->html([
            'version'    => $version,
            'live'       => $this->repo()->findBySlug($version->getSlug(), $version->getLanguage()),
            'entityCsrf' => DI::getCsrfService()->generateEntityToken('content', $this->csrfKey($version)),
        ]);
        $this->layoutManager->addPartials('confirmRestore', 'Content/ContentController', self::NAMESPACE);
        return $response;
    }

    /**
     * Makes a version the live copy again (EDITOR, like any live save). The
     * current live copy becomes a version first; see ContentVariantService::restore().
     */
    #[Fetch, HttpMethod('POST')]
    protected function restoreAction(): FetchResponse
    {
        $body    = DI::getRequest()->getJsonBody();
        $slug    = (string)($body['slug'] ?? '');
        $lang    = (string)($body['language'] ?? '');
        $variant = ContentPreview::normalize((string)($body['variant'] ?? ''));

        $version = ($slug !== '' && $lang !== '') ? $this->repo()->findBySlug($slug, $lang, $variant) : null;
        if ($version === null || !$version->isVersion()) {
            return $this->fetchError('Version nicht gefunden');
        }

        $csrf = trim($body['entity_csrf'] ?? '');
        if (!DI::getCsrfService()->validateEntityToken($csrf, 'content', $this->csrfKey($version))) {
            return $this->fetchError('Invalid token');
        }

        try {
            $archive = ContentVariantService::create()->restore($version, $this->username());
        } catch (\DomainException $e) {
            return $this->fetchError($e->getMessage());
        }

        $text = 'Version von «' . $version->getSlug() . '» wiederhergestellt';
        if ($archive !== '') {
            $text .= ' — bisherige Fassung als Version «' . $archive . '» gesichert';
        }
        // Still `reload`: the live row changes AND the previous live copy appears as a new
        // version row at the head of the slug's versions — two rows, one of them new.
        $this->messageService->pushFlashAfterRedirect('success', $text);

        return $this->fetch()
            ->setStatus('success')
            ->addCommand('close-modal')
            ->addCommand('reload');
    }
}
