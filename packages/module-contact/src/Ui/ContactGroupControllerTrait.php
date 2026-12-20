<?php
namespace Z77\Module\Contact\Ui;

use Z77\Core\DI,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Module\Contact\Entities\ContactGroup,
    Z77\Module\Contact\Repositories\ContactGroupRepository,
    Z77\Module\Contact\Services\ContactException,
    Z77\Module\Contact\Services\ContactGroupDraft,
    Z77\Module\Contact\Services\ContactGroupInUseException,
    Z77\Module\Contact\Services\ContactGroupService,
    Z77\Module\Contact\Services\ContactGroupTree,
    Z77\Module\Contact\Services\InvalidContactGroupException,
    Z77\Module\Contact\Validators\ContactGroupValidator,
    Z77\Shared\Attributes\Csrf,
    Z77\Shared\Attributes\Fetch,
    Z77\Shared\Attributes\HttpMethod,
    Z77\Shared\Listing\ListDefinition
;

/**
 * Stammdaten › Kontakte › Kontaktgruppen (contact-groups-bauplan.md §6.2, owner 2026-12-07;
 * ui-patterns-bauplan K4) — the contact-group TREE of free depth. Mounted by a thin host
 * controller in the backend (ADR-018): `use ContactGroupControllerTrait` + a one-line layout config
 * delegating to {@see ContactGroupLayout::config()}; URL `/backend/contact/contact-group/…`.
 *
 *   - `list` — a HIERARCHY that searches like a list (backend-screen.md §4, the addendum of
 *     2026-12-09; the chart of accounts' pattern): the tree table of the standard list
 *     (`.be-list__table--tree`, every group always open, one step of indent per level) with the
 *     head (⋮) · «Name» · «Kürzel» · «Kontakte»; NO search field — «Name» and «Kürzel» search per
 *     field through the standard list's column-search popup (a click on a group's name or Kürzel
 *     opens it), the hits with their path ({@see ContactGroupListing::search()} over the shared
 *     `TreeSearch`). A row: ⋮ · the name (the heading's weight with sub-groups) · the Kürzel ·
 *     the DISTINCT contacts incl. sub-groups ({@see ContactGroupRepository::memberTotals()}; a link
 *     to the contact list filtered by the group; nothing at 0). No switch (a group has no
 *     `active`, plan D3), no trailing icon. The tree is a fetch region
 *     ({@see ContactGroupLayout::REGION}) every write reloads from its own address (the search
 *     stays). Action cell «+ Kontaktgruppe» (host `list.act`);
 *   - `actions` — the row's ⋮ as a CONTEXT MENU (backend-screen.md §4, table rule 5c — three
 *     actions): «Bearbeiten», «Untergruppe anlegen», «Löschen …»;
 *   - `add` (`?parent=<id>` starts under that group) / `edit` — the group DIALOG (a modal like the
 *     address types, plan D10): «Name», «Kürzel» (optional, at most 8 characters, unique — the
 *     contact list's «Gruppen» shows it, owner 2026-12-09), «Übergeordnete Gruppe» (the shared tree
 *     picker without the group's own subtree — another choice MOVES the group with its sub-groups and members);
 *   - `confirm-delete` / `delete` — the question naming the path and the number of contacts that
 *     lose the group (owner Q1: deleted after the confirmation, the contacts stay); a group with
 *     sub-groups is refused («zuerst … verschieben oder löschen»), the dialog offers no delete.
 *
 * Every write goes through {@see ContactGroupService}; nothing managed is mutated here. A save
 * answers `close-modal` + `refresh-region`. No JavaScript of its own (Rule 7). The using class
 * MUST provide (via its host base): `html()`, `fetch()`, `fetchError()`, `em()`,
 * `$layoutManager`, `$messageService`, `$help`.
 */
trait ContactGroupControllerTrait
{
    private const CONTACT_GROUP_NS = 'Z77\\Module\\Contact';

    /** Entity-token context of a group's edit and delete (contact.md). */
    private const CONTACT_GROUP_TOKEN = 'contactGroup';

    /** The refusal of a group with sub-groups — the question and the service say the same. */
    private const CONTACT_GROUP_HAS_CHILDREN = 'Die Gruppe hat Untergruppen und kann nicht gelöscht werden — zuerst die Untergruppen verschieben oder löschen.';

    /** URL root of THIS mount — the rows, the menu and the dialogs build every URL from it. */
    protected function contactGroupListBase(): string
    {
        return ContactGroupLayout::BASE;
    }

    /** Where the contact list of THIS installation lives — the count on a row links there. */
    protected function contactGroupContactListUrl(): string
    {
        return '/backend/contact/contact/list';
    }

    private function contactGroupRepo(): ContactGroupRepository
    {
        return $this->em()->getRepository(ContactGroup::class);
    }

    private function contactGroupService(): ContactGroupService
    {
        return new ContactGroupService($this->em());
    }

    // ── list ─────────────────────────────────────────────────────────────

    protected function listAction(): HtmlResponse
    {
        $request = DI::getRequest();
        $fetch   = ListDefinition::isFetch($request);
        $tree    = $this->contactGroupRepo()->tree();
        // The column search «Name» / «Kürzel» out of the address (or the region's reload, which
        // carries the page's state) — the hierarchy searches like a list (owner 2026-12-09).
        $state   = ContactGroupListing::definition()->readRequest($request);
        if (!$fetch) {
            // The tree's help (HELP-003): «Hilfe» at the right end of the toolbar — the page only; a
            // fetch of the region carries none. The dialogs are modal: their «?» / F1 open this one.
            $this->help->attach('Backend/ContactGroupController/list.help', self::CONTACT_GROUP_NS, [], 'Hilfe: Kontaktgruppen', toolbar: true);
        }

        return $this->html([
            'tree'        => $tree,
            'state'       => $state,
            'search'      => ContactGroupListing::search($tree, $state),
            'totals'      => $this->contactGroupRepo()->memberTotals($tree),
            'actionBase'  => $this->contactGroupListBase(),
            'contactList' => $this->contactGroupContactListUrl(),
        ]);
    }

    // ── the row's context menu ───────────────────────────────────────────

    /** ⋮ of a tree row — the context menu (`data-menu-open`, core.js «context menu»): three items. */
    protected function actionsAction(): HtmlResponse|FetchResponse
    {
        $id    = (int) DI::getRequest()->getGetParameter('id');
        $group = $id ? $this->contactGroupRepo()->tree()->find($id) : null;
        if ($group === null) {
            return $this->fetchError('Kontaktgruppe nicht gefunden');
        }

        $response = $this->html(['group' => $group, 'actionBase' => $this->contactGroupListBase()]);
        $this->layoutManager->addPartials('actions', 'Backend/ContactGroupController', self::CONTACT_GROUP_NS);

        return $response;
    }

    // ── add / edit (modal dialog) ────────────────────────────────────────

    /**
     * «+ Kontaktgruppe» (a root) and «Untergruppe anlegen» (`?parent=<id>`). `#[Csrf]`: the global
     * check covers Fetch POSTs only, and this body arrives the same without the fetch header
     * (security.md, page-mode POST) — core.js sends the token as a header.
     */
    #[Csrf]
    protected function addAction(): HtmlResponse|FetchResponse
    {
        return $this->contactGroupDialog(null);
    }

    protected function editAction(): HtmlResponse|FetchResponse
    {
        $id    = (int) DI::getRequest()->getGetParameter('id');
        $group = $id ? $this->contactGroupRepo()->tree()->find($id) : null;
        if ($group === null) {
            return $this->fetchError('Kontaktgruppe nicht gefunden');
        }

        return $this->contactGroupDialog($group);
    }

    /**
     * The group dialog: GET renders it, POST hands the draft to the service. Saved → `close-modal`
     * and the tree region reloaded (a new or moved group changes the order and the indent of more
     * than its own row); refused → the dialog again with the posted values and the field errors.
     */
    private function contactGroupDialog(?ContactGroup $group): HtmlResponse|FetchResponse
    {
        $request = DI::getRequest();
        $tree    = $this->contactGroupRepo()->tree();
        $parent  = (int) $request->getGetParameter('parent');
        $draft   = $group !== null
            ? new ContactGroupDraft($group->getName(), (int) $group->getParentId(), $group->getCode())
            : new ContactGroupDraft(parentId: $tree->find($parent) !== null ? $parent : 0);
        $validator = new ContactGroupValidator($draft, $tree, $group);

        if ($request->isPost()) {
            $body = $request->getJsonBody();
            if ($group !== null && !DI::getCsrfService()->validateEntityToken(trim((string) ($body['entity_csrf'] ?? '')), self::CONTACT_GROUP_TOKEN, $group->getId())) {
                return $this->fetchError('Invalid token');
            }
            $draft = ContactGroupDraft::fromArray($body);
            try {
                $saved = $group === null
                    ? $this->contactGroupService()->create($draft)
                    : $this->contactGroupService()->update((int) $group->getId(), $draft);
                $this->messageService->pushFlash('success', 'Kontaktgruppe «' . $saved->getName() . '» ' . ($group === null ? 'angelegt' : 'gespeichert'));

                return $this->contactGroupSaved();
            } catch (InvalidContactGroupException $e) {
                $validator = $e->validator;
                $draft     = $e->draft;
            } catch (ContactException) {
                return $this->fetchError('Die Kontaktgruppe gibt es nicht mehr — bitte neu laden.');
            }
        }

        $response = $this->html([
            'group'      => $group,
            'draft'      => $draft,
            'validator'  => $validator,
            'parents'    => self::contactGroupParents($tree, $group),
            'path'       => $group !== null ? $tree->path((int) $group->getId()) : '',
            'entityCsrf' => $group !== null ? DI::getCsrfService()->generateEntityToken(self::CONTACT_GROUP_TOKEN, $group->getId()) : '',
            'actionBase' => $this->contactGroupListBase(),
        ]);
        $this->layoutManager->addPartials('edit', 'Backend/ContactGroupController', self::CONTACT_GROUP_NS);

        return $response;
    }

    /**
     * The choice of «Übergeordnete Gruppe» as the nodes of the shared tree picker (a form field):
     * every group in tree order, WITHOUT the edited group's own subtree (a group cannot hang under
     * itself — the validator refuses it too).
     *
     * @return list<array{id: int, parent: int|null, name: string}>
     */
    private static function contactGroupParents(ContactGroupTree $tree, ?ContactGroup $group): array
    {
        $without = $group !== null ? $tree->subtreeIds((int) $group->getId()) : [];
        $nodes   = [];
        foreach ($tree->rows() as $row) {
            $id = (int) $row['group']->getId();
            if (!in_array($id, $without, true)) {
                $nodes[] = ['id' => $id, 'parent' => $row['group']->getParentId(), 'name' => $row['group']->getName()];
            }
        }

        return $nodes;
    }

    // ── delete ───────────────────────────────────────────────────────────

    /**
     * «Löschen …» — the question: the group by its PATH (plan D8) and, when it has members, how many
     * contacts lose it (owner Q1 — `memberTotals()`: a deletable group has no sub-groups, so its
     * total IS its direct count). A group with sub-groups: the refusal sentence, no delete.
     */
    protected function confirmDeleteAction(): HtmlResponse|FetchResponse
    {
        $id    = (int) DI::getRequest()->getGetParameter('id');
        $tree  = $this->contactGroupRepo()->tree();
        $group = $tree->find($id);
        if ($group === null) {
            return $this->fetchError('Kontaktgruppe nicht gefunden');
        }

        $response = $this->html([
            'group'      => $group,
            'path'       => $tree->path($id),
            'children'   => count($tree->subtreeIds($id)) - 1,
            'members'    => $this->contactGroupRepo()->memberTotals($tree)[$id] ?? 0,
            'entityCsrf' => DI::getCsrfService()->generateEntityToken(self::CONTACT_GROUP_TOKEN, $id),
            'actionBase' => $this->contactGroupListBase(),
        ]);
        $this->layoutManager->addPartials('confirmDelete', 'Backend/ContactGroupController', self::CONTACT_GROUP_NS);

        return $response;
    }

    /** Deletes a group without sub-groups, with its memberships (owner Q1); the contacts stay. */
    #[Fetch, HttpMethod('POST')]
    protected function deleteAction(): FetchResponse
    {
        $body = DI::getRequest()->getJsonBody();
        $id   = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            return $this->fetchError('Missing id');
        }
        if (!DI::getCsrfService()->validateEntityToken(trim((string) ($body['entity_csrf'] ?? '')), self::CONTACT_GROUP_TOKEN, $id)) {
            return $this->fetchError('Invalid token');
        }
        $tree = $this->contactGroupRepo()->tree();
        $path = $tree->path($id);
        try {
            $this->contactGroupService()->delete($id);
        } catch (ContactGroupInUseException) {
            return $this->fetchError(self::CONTACT_GROUP_HAS_CHILDREN);
        }
        $this->messageService->pushFlash('success', $path === '' ? 'Kontaktgruppe gelöscht' : 'Kontaktgruppe «' . $path . '» gelöscht');

        return $this->contactGroupSaved();
    }

    // ── answer ───────────────────────────────────────────────────────────

    /**
     * A write answers: close the dialog, reload the tree region (order, indent and the counts of
     * the parents change with one group). Push the flash BEFORE calling — `fetch()` takes the
     * in-place flash buffer when it is built.
     */
    private function contactGroupSaved(): FetchResponse
    {
        return $this->fetch()
            ->setStatus('success')
            ->addCommand('close-modal')
            ->addCommand('refresh-region', ['name' => ContactGroupLayout::REGION]);
    }
}
