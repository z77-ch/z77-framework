<?php
namespace Z77\Module\Backend\Ui\Controllers\Content;

use Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\RequestMode,
    Z77\Core\DI,
    Z77\Module\Backend\Ui\Controllers\AbstractTreeEntityController,
    Z77\Persistence\Cleaning\BodyCleaner,
    Z77\Persistence\Concurrency\EntityStateHash,
    Z77\Persistence\Interface\RepositoryInterface,
    Z77\Shared\Attributes\Csrf,
    Z77\Shared\Attributes\Fetch,
    Z77\Shared\Attributes\HttpMethod,
    Z77\Shared\Entities\MetaData,
    Z77\Shared\Entities\Navigation,
    Z77\Shared\Entities\NavigationAlias,
    Z77\Shared\Repositories\MetaDataRepository,
    Z77\Shared\Repositories\NavigationAliasRepository,
    Z77\Shared\Repositories\NavigationRepository,
    Z77\Shared\Validators\NavigationValidator,
    Z77\Shared\Tree\TreeNode,
    Z77\Shared\Tree\TreeService
;

/**
 * Manages the navigation ELEMENT (the {@see Navigation} tree). Render-slots + view
 * areas are config (ModuleManager `navSlots`, ADR-022), not an editable entity — the
 * list view groups the tree by the config slots.
 *
 * The generic tree move lives in {@see AbstractTreeEntityController}; this class
 * supplies only the navigation-specific {@see applyMovePolicy()}.
 */
class NavigationController extends AbstractTreeEntityController
{
    /** Refusal of a delete while the entry still has children (NAV-DELETE-001). */
    public const HAS_CHILDREN = 'Zuerst die Unterpunkte entfernen oder verschieben';

    /** Refusal of a delete while ref entries still point at the entry (NAV-DELETE-001). */
    public const HAS_REFS = 'Zuerst die Verweise auf diesen Eintrag entfernen';

    private function repo(): NavigationRepository
    {
        return $this->em()->getRepository(Navigation::class);
    }

    private ?TreeService $navTreeSvc = null;

    /** Tree algorithms for the navigation forest (roots grouped by render-slot slug). */
    private function navTree(): TreeService
    {
        return $this->navTreeSvc ??= new TreeService(fn(Navigation $n) => $n->getSlot());
    }

    // ── AbstractTreeEntityController hooks (the move endpoint lives in the base) ──
    protected function treeRepo(): RepositoryInterface { return $this->repo(); }
    protected function treeService(): TreeService { return $this->navTree(); }

    protected function listAction(): HtmlResponse
    {
        $entries = $this->repo()->findAll();

        $mm      = DI::getModuleManager();
        $navTree = $this->navTree();
        // Each slot's tree-roots → nested display view-models (nodeTree), so the list
        // template is a pure renderer: no service calls, no ref resolution, no url/route
        // composition in the view (the same node model feeds the edit-fetch update).
        $entriesForSlot = fn(string $slot): array => array_map(
            fn(Navigation $e) => $this->nodeTree($e, $entries),
            $navTree->sort(array_filter($entries, fn(Navigation $e) => $e->getSlot() === $slot))
        );

        // Hierarchical grouping mirrors the config: view area (module) → render-slot
        // → tree-roots carrying that slot slug. Structure is config (ADR-022), not data.
        $areas    = [];
        $allSlugs = [];
        foreach ($mm->getViewAreaKeys() as $envKey) {
            $slots = [];
            $total = 0;
            foreach ($mm->getNavSlots($envKey) as $slug => $label) {
                $slotEntries = $entriesForSlot($slug);
                $total      += count($slotEntries);
                $slots[]     = ['slug' => $slug, 'label' => $label, 'entries' => $slotEntries];
                $allSlugs[]  = $slug;
            }
            $areas[] = ['key' => $envKey, 'label' => $mm->getViewAreaLabel($envKey), 'slots' => $slots, 'total' => $total];
        }

        // Display-roots not shown under any render-slot: tree-roots (parentId null)
        // whose slot is NOT a registered render-slot — true orphans (empty slot) AND
        // strays carrying an unknown/removed slug (legacy data). Surfaced so they stay
        // editable/deletable; children render nested under their parent.
        $ungrouped = array_map(
            fn(Navigation $e) => $this->nodeTree($e, $entries),
            $navTree->sort(array_filter(
                $entries,
                fn(Navigation $e) => $e->getParentId() === null && !in_array($e->getSlot(), $allSlugs, true)
            ))
        );

        // The list's help (HELP-003): «Hilfe» at the right end of the toolbar — a page request only.
        if (DI::getRequest()->getMode() !== RequestMode::Fetch) {
            $this->help->attach('Content/NavigationController/list.help', self::NAMESPACE, [], 'Hilfe: Navigation', toolbar: true);
        }
        $response = $this->html([
            'areas'     => $areas,
            'ungrouped' => $ungrouped,
        ]);

        $this->layoutManager->addJs('navigation/list', self::NAMESPACE);

        return $response;
    }

    /**
     * Display view-model for one navigation node: name + the composed url/route cells
     * + ref resolution, pre-escaped where it becomes HTML (`urlDisplay`). SINGLE source
     * for both the list-tree render AND the edit-fetch in-place node update — the two
     * MUST show the same thing (that duplication is exactly what this removes).
     *
     * @return array{id:?int, name:string, urlDisplay:string, route:string, isRef:bool, active:bool}
     */
    private function nodeDisplay(Navigation $node): array
    {
        $e     = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $refId = $node->getRef();

        if ($refId !== null) {
            $target = $this->repo()->find($refId);
            if ($target !== null) {
                $urlDisplay = '<span class="be-tree__ref-label">Verweis →</span> #'
                    . $e($target->getId()) . ' · ' . $e($target->getName())
                    . '<span class="be-tree__canonical"> (' . $e($target->getUrl()) . ')</span>';
            } else {
                $urlDisplay = '<span class="be-tree__ref-label">Verweis → #'
                    . $e($refId) . ' (Ziel fehlt)</span>';
            }
            $route = '';
        } else {
            $urlDisplay = $e($node->getUrl());
            $route      = $node->getModule() . '/' . $node->getGroup() . '/' . $node->getController() . '/' . $node->getAction();
        }

        return [
            'id'         => $node->getId(),
            'name'       => $node->getName(),
            'urlDisplay' => $urlDisplay,
            'route'      => $route,
            'isRef'      => $refId !== null,
            'active'     => $node->isActive(),
        ];
    }

    /**
     * Recursively maps a navigation subtree to nested display arrays (children sorted
     * like the tree). Adds `hasChildren` + `children` on top of {@see nodeDisplay}.
     *
     * @param Navigation[] $all  the full entry set (children are filtered from it)
     * @return array<string, mixed>
     */
    private function nodeTree(Navigation $node, array $all): array
    {
        $children = array_map(
            fn(Navigation $c) => $this->nodeTree($c, $all),
            $this->navTree()->children($all, $node->getId())
        );
        return $this->nodeDisplay($node) + [
            'hasChildren' => $children !== [],
            'children'    => $children,
        ];
    }

    // `#[Csrf]`: the global check covers Fetch POSTs only, and the same body arrives as a page POST
    // without the fetch header (security.md, page-mode POST). core.js sends the token as a header.
    #[Csrf]
    protected function addAction(): HtmlResponse|FetchResponse
    {
        $parentId   = (int)DI::getRequest()->getGetParameter('parent');
        $parent     = $parentId > 0 ? $this->repo()->find($parentId) : null;
        $presetSlot = (string)DI::getRequest()->getGetParameter('slot');

        // Sibling-add from a tree-root carries ?slot (no Navigation parent) so the new
        // root lands in the same render-slot. The slot is known from the clicked node —
        // lock it (hidden field) instead of a selector.
        $nav        = new Navigation();
        $lockedSlot = null;
        if ($parent === null && $presetSlot !== '') {
            $nav->setSlot($presetSlot);
            $lockedSlot = $presetSlot;
        }
        return $this->edit($nav, $parent, $lockedSlot);
    }

    protected function editAction(): HtmlResponse|FetchResponse
    {
        $id  = (int)DI::getRequest()->getGetParameter('id');
        $nav = $id ? $this->repo()->find($id) : null;

        if ($nav === null) {
            return $this->fetchError('Entry not found');
        }

        return $this->edit($nav);
    }

    private function edit(Navigation $nav, ?Navigation $parent = null, ?string $lockedSlot = null): HtmlResponse|FetchResponse
    {
        $isNew      = $nav->getId() === null;
        $navSlots   = DI::getModuleManager()->getAllNavSlots();   // slug => label
        $knownSlots = array_keys($navSlots);
        $validator  = new NavigationValidator($nav, $this->repo(), $knownSlots);

        // Optimistic locking: the form carries the hash of the state it was
        // rendered from. On GET that is the freshly loaded entity; after a
        // failed POST the SUBMITTED hash is re-issued unchanged — the form
        // content is still based on that state, so a conflict stays a conflict
        // until the user reloads.
        $entityHash = '';

        if (DI::getRequest()->isPost()) {
            $body = DI::getRequest()->getJsonBody();

            if (!$isNew) {
                $csrf = trim($body['entity_csrf'] ?? '');
                if (!DI::getCsrfService()->validateEntityToken($csrf, 'navigation', $nav->getId())) {
                    return $this->fetchError('Invalid token');
                }

                $entityHash = trim($body['entity_hash'] ?? '');
                $validator->guardStoredState($entityHash);   // before mapFromArray — $nav still carries the stored state
            }

            $postedParentId = $isNew ? (int)($body['parent_id'] ?? 0) : 0;
            $postedParent   = $postedParentId > 0 ? $this->repo()->find($postedParentId) : null;

            $originalParentId = $nav->getParentId();
            $originalSortKey  = $nav->getSortKey();
            $originalKey      = $nav->getKey();

            $nav->mapFromArray(BodyCleaner::cleanFor(Navigation::class, $body));

            // parentId/sortKey/key are server-controlled — never trust the body.
            // New child: parent comes from the validated ?parent target. Existing
            // entry: preserve the stored values (reparent/reorder go via moveAction).
            // key (ADR-032): a code constant / import-adopted identity — a crafted
            // body must not set or clear it; new backend entries never carry one.
            $nav->setParentId($isNew ? $postedParent?->getId() : $originalParentId);
            $nav->setKey($isNew ? null : $originalKey);
            if (!$isNew) {
                $nav->setSortKey($originalSortKey);
            }

            if ($validator->isValid()) {
                if ($isNew) {
                    $nav->setSortKey($this->navTree()->nextSortKey($this->repo()->findAll(), $nav));
                }
                $this->em()->persist($nav);
                $this->em()->flush();

                if ($isNew) {
                    // Still `reload` (ADR-047 addendum: judged, not forgotten): a new node's
                    // place depends on the whole tree (area → slot group → parent → sort key,
                    // rendered recursively, a parent gains the has-children look), and
                    // list.js's drag-and-drop works on the tree it set up at load.
                    // See docs/topics/content.md CONTENT-ACTIONS-002.
                    $this->messageService->pushFlashAfterRedirect('success', 'Eintrag «' . $nav->getName() . '» angelegt');
                    return $this->fetch()
                        ->setStatus('success')
                        ->setData(['id' => $nav->getId()])
                        ->addCommand('close-modal')
                        ->addCommand('reload');
                }

                // Same node display model as the list tree (nodeDisplay) — the in-place
                // update must render the url/route cells identically to a full reload.
                $display = $this->nodeDisplay($nav);
                $target  = FetchResponse::rowTarget('navigation', $nav->getId());

                $this->messageService->pushFlash('success', 'Eintrag «' . $nav->getName() . '» gespeichert');
                return $this->fetch()
                    ->setStatus('success')
                    ->setData(array_merge($nav->mapToArray(), [
                        'url_display' => $display['urlDisplay'],
                        'route'       => $display['route'],
                    ]))
                    ->addCommand('update-fields', [
                        'target' => $target,
                        'fields' => ['name' => 'text', 'url_display' => 'html', 'route' => 'text'],
                    ])
                    ->addCommand('set-class', [
                        'target' => $target,
                        'class'  => 'be-tree__node--inactive',
                        'on'     => !$nav->isActive(),
                    ])
                    ->addCommand('close-modal')
                    ->addCommand('scroll-to',   ['target' => $target]);
            }
            // validation failed — fall through to form re-render
        }

        $entityCsrf = !$isNew ? DI::getCsrfService()->generateEntityToken('navigation', $nav->getId()) : '';
        if (!$isNew && !DI::getRequest()->isPost()) {
            $entityHash = EntityStateHash::of($nav);
        }

        $allEntries  = $this->repo()->findAll();
        $refTargets  = array_values(array_filter(
            $allEntries,
            fn(Navigation $e) => $e->getId() !== $nav->getId()
                && $e->getRef() === null
                && $e->getCanonicalUrl() !== ''
        ));

        $this->help->attach('Content/NavigationController/edit.help', self::NAMESPACE, [], 'Hilfe: Menüeintrag');
        $response = $this->html([
            'entry'       => $nav,
            'parent'      => $parent,
            'lockedSlot'  => $lockedSlot,
            'entityCsrf'  => $entityCsrf,
            'entityHash'  => $entityHash,
            'navSlots'    => $navSlots,
            'refNodes'    => $this->refNodes($allEntries, $refTargets),
            'validator'   => $validator,
        ]);
        $this->layoutManager->addPartials('edit', 'Content/NavigationController', self::NAMESPACE);
        $response->addCommand('load-script', [
            'src'   => $this->layoutManager->resolveJsPath('navigation/edit', self::NAMESPACE),
            'init'  => 'navigation-edit',
            'scope' => '[data-z77-popup-body]',
        ]);
        return $response;
    }

    /**
     * The nodes of the «Verweis» field (the shared tree picker as a form field, `Z77\Shared`
     * `partials/treePicker` with `name`): the WHOLE menu in tree order, so an entry is found by
     * its name and shown with its path — view area › render slot (only where the area has more
     * than one) › entries, as the list groups them. Choosable are exactly `$refTargets` (the same
     * rule as before; the server validates the posted id as before); everything else on the way
     * — an area, a slot, a menu without an address, the entry itself — only groups
     * (`pick: false`). Ref entries are left out: they are no target and never have children.
     * Every choosable node carries its address as the note, as the old option did.
     *
     * @param Navigation[] $all
     * @param Navigation[] $refTargets
     * @return list<array{id: int|string, parent: int|string|null, name: string, note?: string, pick?: bool}>
     */
    private function refNodes(array $all, array $refTargets): array
    {
        $mm      = DI::getModuleManager();
        $tree    = $this->navTree();
        $targets = [];
        foreach ($refTargets as $target) {
            $targets[$target->getId()] = true;
        }
        $entries = array_values(array_filter($all, static fn(Navigation $e) => $e->getRef() === null));
        $nodes   = [];
        $seen    = [];
        $walk    = function (Navigation $entry, int|string $parent, int $depth) use (&$walk, &$nodes, &$seen, $entries, $targets, $tree): void {
            $id = (int) $entry->getId();
            if (isset($seen[$id])) {
                return;
            }
            $seen[$id] = true;
            $nodes[]   = isset($targets[$id])
                ? ['id' => $id, 'parent' => $parent, 'name' => $entry->getName(), 'note' => $entry->getUrl()]
                : ['id' => $id, 'parent' => $parent, 'name' => $entry->getName(), 'pick' => false];
            if ($depth < 20) {   // a guard against a hand-edited parent cycle, as the subnav's
                foreach ($tree->children($entries, $id) as $child) {
                    $walk($child, $id, $depth + 1);
                }
            }
        };
        $roots = static fn(callable $in): array => $tree->sort(array_filter(
            $entries,
            static fn(Navigation $e) => $e->getParentId() === null && $in($e->getSlot())
        ));

        $known = [];
        foreach ($mm->getViewAreaKeys() as $area) {
            $slots = [];
            foreach ($mm->getNavSlots($area) as $slug => $label) {
                $known[] = $slug;
                $top     = $roots(static fn(string $slot) => $slot === $slug);
                if ($top !== []) {
                    $slots[] = ['slug' => $slug, 'label' => $label, 'roots' => $top];
                }
            }
            if ($slots === []) {
                continue;
            }
            $areaId  = 'area:' . $area;
            $nodes[] = ['id' => $areaId, 'parent' => null, 'name' => $mm->getViewAreaLabel($area), 'pick' => false];
            foreach ($slots as $slot) {
                $under = $areaId;
                if (count($slots) > 1) {
                    $under   = 'slot:' . $slot['slug'];
                    $nodes[] = ['id' => $under, 'parent' => $areaId, 'name' => $slot['label'], 'pick' => false];
                }
                foreach ($slot['roots'] as $root) {
                    $walk($root, $under, 0);
                }
            }
        }
        // Roots under no registered slot (strays, legacy data) — the list shows them too — and any
        // target the walk did not reach (a parent that is gone): every target stays choosable.
        $stray = $roots(static fn(string $slot) => !in_array($slot, $known, true));
        foreach ($refTargets as $target) {
            if (!isset($seen[$target->getId()]) && $target->getParentId() !== null) {
                $stray[] = $target;
            }
        }
        if ($stray !== []) {
            $nodes[] = ['id' => 'area:-', 'parent' => null, 'name' => 'Ohne Bereich', 'pick' => false];
            foreach ($stray as $root) {
                $walk($root, 'area:-', 0);
            }
        }
        return $nodes;
    }

    protected function confirmDeleteAction(): HtmlResponse
    {
        $id  = (int)DI::getRequest()->getGetParameter('id');
        $nav = $id ? $this->repo()->find($id) : null;

        $entityCsrf = $nav ? DI::getCsrfService()->generateEntityToken('navigation', $id) : '';

        $response = $this->html([
            'entry'      => $nav,
            'entityCsrf' => $entityCsrf,
            'childCount' => $nav ? $this->childCount($nav) : 0,
            'refCount'   => $nav ? count($this->refsTo($nav)) : 0,
            'refusal'    => self::HAS_CHILDREN,
            'refRefusal' => self::HAS_REFS,
            'aliases'    => $nav ? $this->aliasRepo()->findByNavigationId($id) : [],
            'metaCount'  => $nav ? count($this->metaRepo()->findByNavigationId($id)) : 0,
        ]);
        $this->layoutManager->addPartials('confirmDelete', 'Content/NavigationController', self::NAMESPACE);
        return $response;
    }

    /**
     * Per-row action hub (the list row's ⋮). Renders a modal that launches the
     * row's specific modals (add-sibling / edit / delete). The active toggle stays
     * inline in the row. Mirrors the DMS drive actions hub.
     */
    protected function actionsAction(): HtmlResponse|FetchResponse
    {
        $id  = (int)DI::getRequest()->getGetParameter('id');
        $nav = $id ? $this->repo()->find($id) : null;
        if ($nav === null) {
            return $this->fetchError('Entry not found');
        }

        // Sibling-add target — same rule as the list row: a child reuses its parent,
        // a tree-root reuses its render-slot slug.
        $siblingUrl = $nav->getParentId() !== null
            ? '/backend/content/navigation/add?parent=' . $nav->getParentId()
            : '/backend/content/navigation/add?slot=' . rawurlencode($nav->getSlot());

        $response = $this->html(['entry' => $nav, 'siblingUrl' => $siblingUrl]);
        $this->layoutManager->addPartials('actions', 'Content/NavigationController', self::NAMESPACE);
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

        $entityCsrf = trim($body['entity_csrf'] ?? '');
        if (!DI::getCsrfService()->validateEntityToken($entityCsrf, 'navigation', $id)) {
            return $this->fetchError('Invalid token');
        }

        $nav = $this->repo()->find($id);
        if ($nav === null) {
            return $this->fetchError('Entry not found');
        }
        // Children own the link (parentId): removing the parent would orphan them —
        // invisible in every slot, unreachable in the editor. Refused, not cascaded.
        if ($this->childCount($nav) > 0) {
            return $this->fetchError(self::HAS_CHILDREN);
        }
        // A ref entry is a menu entry of its own pointing here — the owner's, not a
        // dependent record: refused like children, not cascaded.
        if ($this->refsTo($nav) !== []) {
            return $this->fetchError(self::HAS_REFS);
        }

        // Aliases and metadata are keyed to this entry alone (navigationId) — they go with
        // it. Each remove writes under its file's exclusive lock; the File driver has no
        // transaction, so the entry goes LAST: an interrupted delete leaves the entry
        // standing (retry possible), never a record pointing at a deleted id.
        foreach ($this->aliasRepo()->findByNavigationId($id) as $alias) {
            $this->em()->remove($alias);
        }
        foreach ($this->metaRepo()->findByNavigationId($id) as $meta) {
            $this->em()->remove($meta);
        }
        $this->em()->remove($nav);
        $this->em()->flush();

        $this->messageService->pushFlash('success', 'Eintrag «' . $nav->getName() . '» gelöscht');
        return $this->fetch()
            ->setStatus('success')
            ->removeRow('navigation', $id)
            ->addCommand('close-modal');
    }

    private function aliasRepo(): NavigationAliasRepository
    {
        return $this->em()->getRepository(NavigationAlias::class);
    }

    private function metaRepo(): MetaDataRepository
    {
        return $this->em()->getRepository(MetaData::class);
    }

    /**
     * Ref entries pointing at the entry — it cannot be deleted while any exist (NAV-DELETE-001).
     *
     * @return Navigation[]
     */
    private function refsTo(Navigation $nav): array
    {
        return array_values(array_filter(
            $this->repo()->findAll(),
            fn(Navigation $n): bool => $n->getRef() === $nav->getId()
        ));
    }

    /** Number of direct children — an entry with children cannot be deleted (NAV-DELETE-001). */
    private function childCount(Navigation $nav): int
    {
        return count($this->navTree()->children($this->repo()->findAll(), $nav->getId()));
    }

    /** Inline active toggle from the list view (global CSRF, no entity token — non-destructive). */
    #[Fetch, HttpMethod('POST')]
    protected function toggleActiveAction(): FetchResponse
    {
        $id  = (int)DI::getRequest()->getGetParameter('id');
        $nav = $id ? $this->repo()->find($id) : null;
        if ($nav === null) {
            return $this->fetchError('Entry not found');
        }

        $nav->setActive(!$nav->isActive());
        $this->em()->persist($nav);
        $this->em()->flush();

        return $this->fetch()
            ->setStatus('success')
            ->addCommand('set-class', [
                'target' => '[data-nav-id="' . $id . '"]',
                'class'  => 'be-tree__node--inactive',
                'on'     => !$nav->isActive(),
            ]);
    }

    #[Fetch, HttpMethod('POST')]
    protected function checkFieldAction(): FetchResponse
    {
        $body  = DI::getRequest()->getJsonBody();
        $field = (string)($body['field'] ?? '');
        if ($field === '') {
            return $this->fetch();
        }

        $cleaned = BodyCleaner::cleanFor(Navigation::class, [$field => $body['value'] ?? '']);

        $entity = new Navigation();
        $entity->mapFromArray($cleaned);

        $validator = new NavigationValidator($entity);
        $validator->isValid([$field]);

        $response = $this->fetch();
        if ($validator->hasFieldError($field)) {
            $response
                ->setStatus('error')
                ->setField($field, false, $validator->getFieldError($field));
        }
        return $response;
    }

    /**
     * Navigation move policy (the splice/renumber mechanics live in
     * {@see AbstractTreeEntityController::moveAction}). Rules:
     *  - ref entries cannot be parents;
     *  - cross-slot moves are rejected — a tree-root keeps its slot, a child
     *    carries none (XOR-constraint); walk to the tree-root slot on both
     *    sides and compare;
     *  - on reparent the moved node loses its slot; dropped to top-level it
     *    inherits its former tree-root's slot (a top-level node MUST have one).
     *
     * @param array<int, TreeNode> $index
     */
    protected function applyMovePolicy(TreeNode $node, ?TreeNode $newParent, array $index): ?string
    {
        /** @var Navigation $node */
        if ($newParent !== null && $newParent->getRef() !== null) {
            return 'Verweis-Einträge können keine Kinder aufnehmen.';
        }

        $tree        = $this->navTree();
        $oldParentId = $node->getParentId();

        // slot scope: walk to the tree-root slot on both sides; reject cross-slot.
        $entrySlot      = $oldParentId === null ? $node->getSlot() : '';
        $targetRootSlot = $newParent === null ? $entrySlot : $tree->rootOf($index, $newParent)->getSlot();
        $sourceRootSlot = $oldParentId === null ? $entrySlot : $tree->rootOf($index, $index[$oldParentId] ?? $node)->getSlot();

        if ($sourceRootSlot !== '' && $targetRootSlot !== '' && $sourceRootSlot !== $targetRootSlot) {
            return 'Cross-Slot-Move ist nicht erlaubt (' . $sourceRootSlot . ' → ' . $targetRootSlot . ').';
        }

        if ($newParent !== null) {
            $node->setParentId($newParent->getId());
            $node->setSlot(''); // a child never carries a slot (XOR-constraint)
        } else {
            $node->setParentId(null);
            if ($node->getSlot() === '') {
                if ($sourceRootSlot === '') {
                    return 'Top-Level-Eintrag braucht einen Slot.';
                }
                $node->setSlot($sourceRootSlot); // inherit from former tree-root
            }
        }

        return null;
    }
}
