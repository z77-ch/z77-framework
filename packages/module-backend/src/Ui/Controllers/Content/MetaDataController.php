<?php
namespace Z77\Module\Backend\Ui\Controllers\Content;

use Z77\Core\DI,
    Z77\Core\Http\RequestMode,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Libraries\Seo\PagePreview,
    Z77\Core\Services\LayoutManager,
    Z77\Module\Backend\Ui\Controllers\BackendAbstractController,
    Z77\Persistence\Cleaning\BodyCleaner,
    Z77\Shared\Attributes\Csrf,
    Z77\Shared\Attributes\Fetch,
    Z77\Shared\Attributes\HttpMethod,
    Z77\Shared\Entities\MetaData,
    Z77\Shared\Entities\Navigation,
    Z77\Shared\Libraries\Convention\Naming,
    Z77\Shared\Repositories\MetaDataRepository,
    Z77\Shared\Repositories\NavigationRepository,
    Z77\Shared\Validators\MetaDataValidator
;

/**
 * Backend editor for per-page SEO {@see MetaData}. The list is "by navigation
 * point": every routable navigation entry is shown with the status of its
 * metadata (present / missing) for the active editing language. Identity is
 * (navigation_id, language) — immutable on edit (like {@see ContentController}'s
 * (slug, language)); the int `id` keys edit/delete + entity CSRF.
 *
 * URL: /backend/content/meta-data/{action}.
 *
 * Multi-language follows the shared editing-language mode (CONTENT-LANG-001, see
 * docs/topics/content.md): the list is scoped to the session-sticky editing
 * language ({@see BackendAbstractController::contentEditLanguage()}), `?language=`
 * is only the switch trigger, and a new record inherits the mode language. The
 * `?env=` filter (public environment) is orthogonal and preserved across switches.
 */
class MetaDataController extends BackendAbstractController
{
    /** The media field's script and its namespace (module-dms), loaded only where a store for the pictures is declared. */
    private const MEDIA_FIELD_JS = 'documents/media-field';
    private const MEDIA_FIELD_NS = 'Z77\\Module\\Dms';

    private function repo(): MetaDataRepository
    {
        return $this->em()->getRepository(MetaData::class);
    }

    private function navRepo(): NavigationRepository
    {
        return $this->em()->getRepository(Navigation::class);
    }

    protected function listAction(): HtmlResponse
    {
        // Editing-language mode (CONTENT-LANG-001) — shared with ContentController:
        // `?language=` only switches, the active language is session-sticky. The
        // per-page metadata status below is read for this one language.
        $switch = (string)DI::getRequest()->getGetParameter('language');
        if ($switch !== '') {
            $this->setContentEditLanguage($switch);
        }
        $lang = $this->contentEditLanguage();
        // SEO metadata only applies to PUBLIC view areas (modules whose config
        // carries `'public' => true`). The admin backend is a view area but not
        // public → excluded. A view area's name === its module key (invariant); a page
        // is listed under the view area whose layout it wears ({@see viewAreaOf()}) —
        // normally its own module's. View areas + their labels are config now
        // (ModuleManager, ADR-022), not NavigationGroup rows.
        $mm         = DI::getModuleManager();
        $publicKeys = $mm->getPublicViewAreaKeys();

        // Optional ?env filter: restrict to one public environment (the filter bar
        // links here). Unknown / empty → all public environments.
        $envFilter = (string)DI::getRequest()->getGetParameter('env');
        if ($envFilter !== '' && !in_array($envFilter, $publicKeys, true)) {
            $envFilter = '';
        }

        // Routable navigation entries only — a metadata record describes a page,
        // not a container/opener (empty canonical URL) or a UI-only ref.
        $pages = array_filter(
            $this->navRepo()->findAll(),
            fn(Navigation $n) => $n->getRef() === null && $n->getCanonicalUrl() !== ''
        );

        $areaOf = [];   // navigation id => view area the page is listed under
        foreach ($pages as $page) {
            $areaOf[$page->getId()] = $this->viewAreaOf($page);
        }

        // One section per public view area (config order), each carrying its pages
        // (sorted by name) + metadata status. The filter bar lists every public view
        // area (independent of the active filter).
        $environments = [];
        $groups       = [];
        foreach ($publicKeys as $name) {
            $environments[] = ['key' => $name, 'label' => $mm->getViewAreaLabel($name)];

            if ($envFilter !== '' && $name !== $envFilter) continue;     // active filter

            $envPages = array_values(array_filter($pages, fn(Navigation $n) => $areaOf[$n->getId()] === $name));
            usort($envPages, fn(Navigation $a, Navigation $b) => strcasecmp($a->getName(), $b->getName()));

            $rows = [];
            foreach ($envPages as $page) {
                $meta   = $this->repo()->findByNavigationAndLanguage($page->getId(), $lang);
                $rows[] = [
                    'page'   => $page,
                    'meta'   => $meta,
                    'status' => $this->metaStatus($meta),
                ];
            }
            $groups[] = ['key' => $name, 'label' => $mm->getViewAreaLabel($name), 'rows' => $rows];
        }

        // The list's help (HELP-003): «Hilfe» at the right end of the toolbar — a page request only.
        if (DI::getRequest()->getMode() !== RequestMode::Fetch) {
            $this->help->attach('Content/MetaDataController/list.help', self::NAMESPACE, [], 'Hilfe: Metadaten', toolbar: true);
        }
        $response = $this->html([
            'groups'        => $groups,
            'environments'  => $environments,
            'envFilter'     => $envFilter,
            'editLanguage'  => $lang,
            'editLanguages' => DI::getI18n()->getLanguages(),
        ]);
        return $response;
    }

    /**
     * The view area a page is listed under: the module whose layout it wears — its own, unless its
     * controller's layout config names another (LAYOUT-MODULE-001, ADR-022 addendum 2026-12-19).
     * A named module that is not installed is no view area: the page answers 404 and is not listed.
     */
    private function viewAreaOf(Navigation $page): string
    {
        $class = Naming::toControllerClassName(
            DI::getModuleManager()->getNamespacePrefix($page->getModule()),
            $page->getGroup(),
            $page->getController()
        );

        return LayoutManager::layoutModuleOf(
            $page->getModule(),
            Naming::toControllerGroupSegment($class),
            Naming::toClassBaseName($class)
        );
    }

    /**
     * Per-row action hub (the list row's ⋮). Present → edit + delete (by meta id);
     * absent → create (by navigation_id). Language comes from the session mode (the
     * list is scoped to it). Mirrors the DMS drive actions hub.
     */
    protected function actionsAction(): HtmlResponse|FetchResponse
    {
        $navId = (int)DI::getRequest()->getGetParameter('navigation_id');
        $page  = $navId ? $this->navRepo()->find($navId) : null;
        if ($page === null) {
            return $this->fetchError('Seite nicht gefunden');
        }

        $response = $this->html([
            'page' => $page,
            'meta' => $this->repo()->findByNavigationAndLanguage($navId, $this->contentEditLanguage()),
        ]);
        $this->layoutManager->addPartials('actions', 'Content/MetaDataController', self::NAMESPACE);
        return $response;
    }

    // `#[Csrf]`: the global check covers Fetch POSTs only, and the same body arrives as a page POST
    // without the fetch header (security.md, page-mode POST). core.js sends the token as a header.
    #[Csrf]
    protected function addAction(): HtmlResponse|FetchResponse
    {
        $navigationId = (int)DI::getRequest()->getGetParameter('navigation_id');

        // A new record inherits the active editing language (the mode is the single
        // source — see ContentController). To author another language, switch mode.
        $meta = new MetaData();
        if ($navigationId > 0) {
            $meta->setNavigationId($navigationId);
        }
        $meta->setLanguage($this->contentEditLanguage());

        return $this->edit($meta, true);
    }

    protected function editAction(): HtmlResponse|FetchResponse
    {
        $id   = (int)DI::getRequest()->getGetParameter('id');
        $meta = $id ? $this->repo()->find($id) : null;

        if ($meta === null) {
            return $this->fetchError('Metadaten nicht gefunden');
        }

        return $this->edit($meta, false);
    }

    private function edit(MetaData $meta, bool $isNew): HtmlResponse|FetchResponse
    {
        $rawLd         = '';
        $store         = PagePreview::store();
        $storedImageId = $meta->getImageId();
        $storedAlt     = $meta->getImageAlt();

        if (DI::getRequest()->isPost()) {
            $body  = DI::getRequest()->getJsonBody();
            $rawLd = is_string($body['application_ld'] ?? null) ? $body['application_ld'] : '';

            if (!$isNew) {
                $csrf = trim($body['entity_csrf'] ?? '');
                if (!DI::getCsrfService()->validateEntityToken($csrf, 'metadata', $meta->getId())) {
                    return $this->fetchError('Invalid token');
                }
            }

            // identity captured before hydration (navigation_id + language are
            // immutable on edit — changing them would orphan / duplicate a record)
            $origNavId = $meta->getNavigationId();
            $origLang  = $meta->getLanguage();

            $meta->mapFromArray(BodyCleaner::cleanFor(MetaData::class, $body));

            if (!$isNew) {
                $meta->setNavigationId($origNavId);
                $meta->setLanguage($origLang);
            } else {
                // language follows the editing mode, never the (read-only) form field
                $meta->setLanguage($this->contentEditLanguage());
            }
            if ($store === null) {
                // The window has no picture field: nobody could judge an id sent anyway.
                $meta->setImageId($storedImageId);
                $meta->setImageAlt($storedAlt);
            }
        }

        $validator = new MetaDataValidator($meta, $this->repo(), $this->navRepo(), $isNew, $rawLd, $store, $storedImageId);

        if (DI::getRequest()->isPost() && $validator->isValid()) {
            $this->em()->persist($meta);
            $this->em()->flush();

            $page = $this->navRepo()->find($meta->getNavigationId());
            $name = $page?->getName() ?? ('#' . $meta->getNavigationId());

            // The list has one row per PAGE (present or missing) — a create, an edit and a
            // delete all change that one row's status only: answered in place.
            $this->messageService->pushFlash(
                'success',
                $isNew
                    ? 'Metadaten für «' . $name . '» angelegt'
                    : 'Metadaten für «' . $name . '» gespeichert'
            );
            return $this->pageRowUpdate($meta->getNavigationId(), $meta)
                ->addCommand('close-modal');
        }

        $entityCsrf = !$isNew ? DI::getCsrfService()->generateEntityToken('metadata', $meta->getId()) : '';

        // The page this metadata belongs to — for the form header / locked identity.
        $page = $meta->getNavigationId() ? $this->navRepo()->find($meta->getNavigationId()) : null;

        $this->help->attach('Content/MetaDataController/edit.help', self::NAMESPACE, ['withImage' => $store !== null], 'Hilfe: Metadaten');
        $response = $this->html([
            'meta'       => $meta,
            'page'       => $page,
            'isNew'      => $isNew,
            'entityCsrf' => $entityCsrf,
            'validator'  => $validator,
            'rawLd'      => $rawLd,
            'withImage'  => $store !== null,
        ]);
        $this->layoutManager->addPartials('edit', 'Content/MetaDataController', self::NAMESPACE);
        if ($store !== null) {
            $response->addCommand('load-script', [
                'src'   => $this->layoutManager->resolveJsPath(self::MEDIA_FIELD_JS, self::MEDIA_FIELD_NS),
                'init'  => 'dms-media-field',
                'scope' => '[data-z77-popup-body]',
            ]);
        }
        return $response;
    }

    protected function confirmDeleteAction(): HtmlResponse|FetchResponse
    {
        $id   = (int)DI::getRequest()->getGetParameter('id');
        $meta = $id ? $this->repo()->find($id) : null;

        if ($meta === null) {
            return $this->fetchError('Metadaten nicht gefunden');
        }

        $page       = $this->navRepo()->find($meta->getNavigationId());
        $entityCsrf = DI::getCsrfService()->generateEntityToken('metadata', $id);

        $response = $this->html(['meta' => $meta, 'page' => $page, 'entityCsrf' => $entityCsrf]);
        $this->layoutManager->addPartials('confirmDelete', 'Content/MetaDataController', self::NAMESPACE);
        return $response;
    }

    #[Fetch, HttpMethod('POST')]
    protected function removeAction(): FetchResponse
    {
        $body = DI::getRequest()->getJsonBody();
        $id   = !empty($body['id']) ? (int)$body['id'] : null;

        if (!$id) {
            return $this->fetchError('Missing id');
        }

        $csrf = trim($body['entity_csrf'] ?? '');
        if (!DI::getCsrfService()->validateEntityToken($csrf, 'metadata', $id)) {
            return $this->fetchError('Invalid token');
        }

        $meta = $this->repo()->find($id);
        if ($meta === null) {
            return $this->fetchError('Metadaten nicht gefunden');
        }

        $this->em()->remove($meta);
        $this->em()->flush();

        $page = $this->navRepo()->find($meta->getNavigationId());
        $this->messageService->pushFlash('success', 'Metadaten für «' . ($page?->getName() ?? '#' . $meta->getNavigationId()) . '» gelöscht');
        return $this->pageRowUpdate($meta->getNavigationId(), null)
            ->addCommand('close-modal');
    }

    /**
     * The status cell of a page row — SINGLE source for the list render and the
     * in-place answer of a save / delete ({@see pageRowUpdate}).
     */
    private function metaStatus(?MetaData $meta): string
    {
        return $meta !== null
            ? '✓ vorhanden' . ($meta->getTitle() !== '' ? ' · ' . $meta->getTitle() : '')
            : '✗ fehlt';
    }

    /**
     * In-place answer for one page row (ADR-047 addendum 2026-10-10): the row is keyed by
     * its navigation entry (`data-entity="navigation:<id>"`, the list's identity — one row
     * per page), so its ⋮ link stays valid whether the metadata exists or not; only the
     * status cell and the «missing» look change.
     */
    private function pageRowUpdate(?int $navigationId, ?MetaData $meta): FetchResponse
    {
        $target = FetchResponse::rowTarget('navigation', (int)$navigationId);

        return $this->fetch()
            ->setStatus('success')
            ->setData(['status' => $this->metaStatus($meta)])
            ->addCommand('update-fields', ['target' => $target, 'fields' => ['status' => 'text']])
            ->addCommand('set-class', [
                'target' => $target,
                'class'  => 'be-tree__node--inactive',
                'on'     => $meta === null,
            ]);
    }
}
