<?php
namespace Z77\Module\Contact\Ui;

use Z77\Core\DI,
    Z77\Shared\Attributes\Csrf,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Services\TemplateRenderer,
    Z77\Module\Contact\Columns\ContactColumns,
    Z77\Module\Contact\Entities\Address,
    Z77\Module\Contact\Entities\Contact,
    Z77\Module\Contact\Entities\ContactAddress,
    Z77\Module\Contact\Entities\ContactGroup,
    Z77\Module\Contact\Repositories\ContactAddressRepository,
    Z77\Module\Contact\Repositories\ContactGroupRepository,
    Z77\Module\Contact\Repositories\ContactRepository,
    Z77\Module\Contact\Roles\ContactRoleInterface,
    Z77\Module\Contact\Roles\ContactRoleRefusedException,
    Z77\Module\Contact\Roles\ContactRoleState,
    Z77\Module\Contact\Roles\ContactRoles,
    Z77\Module\Contact\Roles\ListsContacts,
    Z77\Module\Contact\Sections\ContactSections,
    Z77\Module\Contact\Services\AddressTypes,
    Z77\Module\Contact\Services\ContactGroupService,
    Z77\Module\Contact\Services\ContactGroupTree,
    Z77\Module\Contact\Services\ContactInUseException,
    Z77\Module\Contact\Services\ContactService,
    Z77\Module\Contact\Services\InvalidAddressException,
    Z77\Module\Contact\Services\InvalidContactException,
    Z77\Module\Contact\Usage\ContactUsages,
    Z77\Module\Contact\Validators\ContactValidator,
    Z77\Shared\Attributes\Fetch,
    Z77\Shared\Attributes\HttpMethod,
    Z77\Shared\Listing\ColumnChoice,
    Z77\Shared\Listing\ListDefinition
;

/**
 * The contact surface (plan §4a) — mounted by a thin host controller in the
 * backend (dms Drive / member accounts / tax-code pattern, ADR-018): the
 * host provides route + auth + shell, all logic and templates live here in
 * module-contact. Host side: `use ContactControllerTrait` + a one-line
 * layout config delegating to {@see ContactLayout::config()}.
 *
 * What the screen can do, and deliberately cannot:
 *
 *   - list contacts as a standard list ({@see ContactListing}, ui-patterns K1): «Aktiv»
 *     switch · the pencil (the row's one action — it opens the contact dialog, ui-patterns K3) ·
 *     Name · Ort · E-Mail · Telefon, searched per column, sorted by name, 50 per page; the
 *     toolbar filters «Aktive ▾», «Rolle ▾» and «Gruppe ▾» (links, no JavaScript of its own; a
 *     group includes its sub-groups — ui-patterns K4);
 *   - add a contact, optionally with its first address in the same step;
 *     edit the contact's own fields;
 *   - activate / deactivate a contact (inline switch);
 *   - DELETE a contact that no document references («Löschen …» in the dialog's action row, owner
 *     2026-12-09): the question replaces the dialog in the shared popup and names the contact; with
 *     documents it names the reasons the modules give ({@see ContactUsages}) and offers no delete —
 *     the contact stays and is deactivated. The server asks again ({@see ContactService::delete()});
 *   - show the contact's typed addresses as CARDS in the contact dialog and add / edit /
 *     remove one in the address WINDOW above it (ui-patterns K3, owner 2026-12-08 — the cards
 *     are an exception to the table rule, contact.md). A new address may only use an ACTIVE
 *     type; an existing one keeps a deactivated type but is never switched to one;
 *   - switch the ROLES other modules contribute («Debitor» …, owner decision
 *     2026-10-12) in the contact dialog — fields like every other, taken with
 *     «Speichern» (ui-patterns K2, owner 2026-12-08 Q1): a role whose «off»
 *     destroys something (`offConfirm`) is asked at the save and switched off
 *     only with the tick `roles_confirm[<key>]` (nothing is saved until then);
 *     the changed roles are applied AFTER the contact is saved, in registration
 *     order, each in its own unit of work — a refused role leaves the saved
 *     contact and says why on its line. This trait knows no role: it renders
 *     what {@see ContactRoles} answers and calls the role's switch;
 *   - tick the contact's GROUPS in the dialog's collapsed section «Gruppen» (contact-groups-bauplan
 *     §6.3, ui-patterns K4) — fields of the same form, taken with «Speichern» and written AFTER the
 *     contact through {@see ContactGroupService::setGroups()} (a group is no field of the contact,
 *     contact.md); nothing is rendered while no group exists;
 *   - show the SECTIONS other modules add to the dialog of an existing contact («Marketing» …,
 *     ADR-063 decision 20) — read-only, each with an optional link into that module's window above
 *     the dialog. This trait knows no section: it renders what {@see ContactSections} answers.
 *
 * Every write goes through {@see ContactService}, which runs the validators
 * and holds the rules; the trait only maps the request and renders. A
 * MANAGED entity is never mutated here before validation (ADR-039
 * decision 9): a change to an existing contact or address is handed to the
 * service as cleaned VALUES, and a refused change comes back as the
 * exception's draft for re-rendering the form.
 *
 * No JavaScript of its own: every action runs through the shared `core.js`
 * wiring (`data-fetch-get` modals, the address window's `data-window-open`,
 * `data-fetch-post` forms, the list row's `data-fetch-toggle` switch). The using class MUST provide (via its host base): `html()`,
 * `fetch()`, `fetchError()`, `em()`, `$layoutManager`, `$messageService`, `$help`.
 */
trait ContactControllerTrait
{
    private const CONTACT_NS = 'Z77\\Module\\Contact';

    /** URL root of THIS mount — every row button and modal form is built from it. */
    protected function contactListBase(): string
    {
        return '/backend/contact/contact';
    }

    private function contacts(): ContactRepository
    {
        return $this->em()->getRepository(Contact::class);
    }

    private function contactAddresses(): ContactAddressRepository
    {
        return $this->em()->getRepository(ContactAddress::class);
    }

    private function contactService(): ContactService
    {
        return new ContactService($this->em());
    }

    private function addressTypes(): AddressTypes
    {
        return AddressTypes::from($this->em());
    }

    private function contactGroups(): ContactGroupRepository
    {
        return $this->em()->getRepository(ContactGroup::class);
    }

    /** The roles other modules contribute — empty when no installed module registers one. */
    private function contactRoles(): ContactRoles
    {
        return ContactRoles::fromModules(DI::getModuleManager());
    }

    /** What other modules say about deleting a contact («Hat Rechnungen» …) — empty when no installed module registers one. */
    private function contactUsages(): ContactUsages
    {
        return ContactUsages::fromModules(DI::getModuleManager());
    }

    /**
     * The sections other modules add to the dialog — empty when no installed module registers one. A broken
     * registration is said and the contact opens without sections: they are facts beside the contact,
     * never a condition for editing it.
     */
    private function contactSections(): ContactSections
    {
        try {
            return ContactSections::fromModules(DI::getModuleManager());
        } catch (\Throwable $e) {
            error_log('ContactSections: not read — ' . $e->getMessage());
            $this->messageService->pushFlash('error', 'Weitere Abschnitte des Kontakts können nicht angezeigt werden.');

            return new ContactSections();
        }
    }

    /** The list columns other modules contribute («Kd-Nr.» …) — empty when no installed module registers one. */
    private function contactColumns(): ContactColumns
    {
        return ContactColumns::fromModules(DI::getModuleManager());
    }

    // ── list ─────────────────────────────────────────────────────────────

    /**
     * The contact list as a standard list ({@see ContactListing}, ui-patterns K1): the columns
     * searched and sorted in the database, 50 per page, a fetch region; the filters «Aktive ▾»,
     * «Rolle ▾» and «Gruppe ▾» in the toolbar (links over the list's extras `active` / `role` /
     * `group`). The role filter is resolved here into ids — the role answers them
     * ({@see ListsContacts::contactIds()}), this module names none; the group filter into the
     * chosen group's subtree ({@see ContactListing::groupIds()}). «Gruppe ▾» only while a group
     * exists. The definition is the user's chosen one («Spalten», table rule 7,
     * `ColumnChoice::apply()`, list-columns-bauplan C4) — for the request, the search and the rows.
     * The two columns off by default (owner 2026-12-09) — the contributed ones ({@see ContactColumns})
     * and «Gruppen» — are read for the page only while shown ({@see contactRowCells()}).
     */
    protected function listAction(): HtmlResponse
    {
        $request    = DI::getRequest();
        $fetch      = ListDefinition::isFetch($request);
        $roles      = $this->listingRoles();
        $columns    = $this->contactColumns();
        $definition = ColumnChoice::apply(ContactListing::definition(array_keys($roles), $columns));
        $state      = $definition->readRequest($request);
        [$only, $except] = self::roleFilterIds($state->extra('role'), $roles);
        $tree       = $this->contactGroups()->tree();
        $search     = ContactListing::search($state, $only, $except, ContactListing::groupIds($state, $tree), $columns);
        $total      = $this->contacts()->countBySearch($search);
        $paging     = $state->paging($total);
        $contacts   = $total === 0 ? [] : $this->contacts()->findBySearch($search, $paging->offset(), $paging->pageSize);
        if (!$fetch) {
            // The screen's help (HELP-003): «Hilfe» at the right end of the toolbar — the page only; a
            // fetch of the region carries none. The dialogs are modal: their «?» / F1 open this one.
            $this->help->attach('Backend/ContactController/list.help', self::CONTACT_NS, [], 'Hilfe: Kontakte', toolbar: true);
        }

        $response = $this->html([
            'contacts'       => $contacts,
            'linksByContact' => $this->contactAddresses()->findForContacts($contacts),
            'cells'          => $this->contactRowCells($contacts, $definition, $columns, $tree),
            'definition'     => $definition,
            'state'          => $state,
            'paging'         => $paging,
            'roleOptions'    => ContactListing::roleOptions(array_map(static fn(ContactRoleInterface $r): string => $r->label(), $roles)),
            'groupOptions'   => ContactListing::groupOptions($tree),
            'groupParents'   => ContactListing::groupParents($tree),
            'actionBase'     => $this->contactListBase(),
        ]);
        // The filters «Aktive ▾» / «Rolle ▾» / «Gruppe ▾» stand in the toolbar (table rule 6); the
        // template reads `state`, `roleOptions`, `groupOptions` and `groupParents`. A FETCH of the region (sort, search, page) wants the
        // list alone (listing.md) — same hook as the address types.
        if (!$fetch) {
            $this->layoutManager->addPartials('toolbar', 'Backend/ContactController', self::CONTACT_NS, 'hc2');
        }

        return $response;
    }

    /**
     * The registered roles that can list their holders — the options of «Rolle ▾», in
     * registration order. A role without {@see ListsContacts} is not offered there.
     *
     * @return array<string, ContactRoleInterface&ListsContacts> key → role
     */
    private function listingRoles(): array
    {
        return array_filter($this->contactRoles()->all(), static fn(ContactRoleInterface $role): bool => $role instanceof ListsContacts);
    }

    /**
     * The role filter as ids for {@see \Z77\Module\Contact\Repositories\ContactSearch}: a role key → only its holders; «ohne Rolle»
     * → none of the holders of ANY listing role; '' (all) → not narrowed. One query per role asked.
     *
     * @param array<string, ContactRoleInterface&ListsContacts> $roles
     * @return array{0: list<int>|null, 1: list<int>} [onlyIds, exceptIds]
     */
    private static function roleFilterIds(string $value, array $roles): array
    {
        if ($value === ContactListing::NO_ROLE) {
            $holders = [];
            foreach ($roles as $role) {
                array_push($holders, ...$role->contactIds());
            }

            return [null, array_values(array_unique($holders))];
        }
        if (isset($roles[$value])) {
            return [$roles[$value]->contactIds(), []];
        }

        return [null, []];
    }

    // ── contact: add ─────────────────────────────────────────────────────

    /**
     * «Kontakt anlegen»: the contact's fields plus an OPTIONAL first address
     * (type + address block). Nothing here is managed before the service
     * persists it, so the new entity is built straight from the body; a
     * refusal renders it back with the errors.
     *
     * The groups ticked and the roles switched on are applied AFTER the contact is saved — the
     * groups through {@see ContactGroupService::setGroups()}, then the roles ({@see applyRoles()}).
     * When a role refuses, the contact stays saved: the dialog comes back as «bearbeiten» of the new
     * contact, the refusal on the role's line, and the new row is inserted under the list's head all
     * the same.
     *
     * `#[Csrf]`: the global check covers Fetch POSTs only, and this body arrives the same without the
     * fetch header (security.md, page-mode POST). core.js sends the token as a header, so the form works.
     */
    #[Csrf]
    protected function addAction(): HtmlResponse|FetchResponse
    {
        $form   = new ContactForm(addressRequired: false);
        $posted = [];
        $groups = null;

        if (DI::getRequest()->isPost()) {
            $body   = DI::getRequest()->getJsonBody();
            $posted = self::postedRoles($body, array_keys($this->contactRoles()->all()));
            $groups = self::chosenGroups($body);
            $form->fromPost($body);
            if ($form->save($this->contactService())) {
                $contact = $form->contact;
                $this->messageService->pushFlash('success', 'Kontakt «' . $contact->displayName() . '» angelegt');
                // The contact first, then its groups, then the roles — each its own unit of work.
                if ($groups !== null) {
                    $this->contactGroupService()->setGroups($contact, $groups);
                }
                $refused = $this->applyRoles($contact, self::rolePlan($posted, $this->newRoleStates(), [])['changes']);
                if ($refused !== []) {
                    return $this->renderContactForm($contact, $this->editFields($contact), $this->roleVars($contact, refused: $refused))
                        ->addCommand('insert-html', ['target' => FetchResponse::listTarget('contact') . ' > .be-list__head', 'html' => $this->contactRowHtml($contact), 'position' => 'after'])
                        ->addCommand('remove-element', ['target' => '[data-fetch-region="' . ContactListing::definition()->region() . '"] .be-list__empty']);
                }

                // The new row goes on top, under the list's head: the list may be filtered or
                // paged by a state the POST does not carry, so its sorted place is not known
                // here — the next load sorts it.
                return $this->fetch()
                    ->setStatus('success')
                    ->setData(['id' => $contact->getId()])
                    ->insertRow('contact', $this->contactRowHtml($contact), 'after', '', FetchResponse::listTarget('contact') . ' > .be-list__head')
                    ->addCommand('remove-element', ['target' => '[data-fetch-region="' . ContactListing::definition()->region() . '"] .be-list__empty'])
                    ->addCommand('close-modal');
            }
            // validation failed — fall through to re-render the form with errors
        }

        // A POST that saved nothing carries the load's hash on (`_dirty_base`, «dirty forms»).
        $dirtyBase = DI::getRequest()->isPost() ? self::postedDirtyBase(DI::getRequest()->getJsonBody()) : '';

        return $this->renderContactForm($form->contact, $form->vars($this->addressTypes()), $this->roleVars(null, $posted), $groups, $dirtyBase);
    }

    // ── contact: edit ────────────────────────────────────────────────────

    /**
     * «Kontakt bearbeiten»: the managed contact is NOT mutated here — the
     * cleaned values go to `ContactService::update()`, which validates a
     * detached draft first (ADR-039 decision 9). On refusal the draft (the
     * submitted values) is what the form shows again.
     *
     * The roles are fields of this form (ui-patterns K2, owner 2026-12-08 Q1), in this order:
     *   1. the draft of the posted values is checked first — the contact's validator — and the roles
     *      planned ({@see rolePlan()}); an «off» whose state names `offConfirm` without its tick
     *      `roles_confirm[<key>]`, or any field error → NOTHING is saved, the dialog comes back with
     *      the posted values, the question and the errors;
     *   2. the contact is saved, then its groups when the section was posted
     *      ({@see ContactGroupService::setGroups()} — the ticks replace the set);
     *   3. the changed roles are applied one by one ({@see applyRoles()}); a refusal — and, until
     *      ui-patterns K6, an «off» of a state that is not `switchable` (a role with documents) —
     *      leaves the saved contact: the dialog comes back with the sentence on that role's line,
     *      the list row is refilled. Without a refusal: the row, `close-modal`.
     */
    protected function editAction(): HtmlResponse|FetchResponse
    {
        $id      = (int) DI::getRequest()->getGetParameter('id');
        $contact = $id ? $this->contacts()->find($id) : null;
        if ($contact === null) {
            return $this->fetchError('Kontakt nicht gefunden');
        }

        if (!DI::getRequest()->isPost()) {
            return $this->renderContactForm($contact, $this->editFields($contact), $this->roleVars($contact));
        }

        $body = DI::getRequest()->getJsonBody();
        $csrf = trim((string) ($body['entity_csrf'] ?? ''));
        if (!DI::getCsrfService()->validateEntityToken($csrf, 'contact', $contact->getId())) {
            return $this->fetchError('Invalid token');
        }

        $values    = ContactForm::contactValues($body);
        $groups    = self::chosenGroups($body);
        $roles     = $this->contactRoles()->all();
        $posted    = self::postedRoles($body, array_keys($roles));
        $confirmed = self::confirmedRoles($body);
        $plan      = self::rolePlan($posted, array_map(static fn(ContactRoleInterface $role) => $role->state($contact), $roles), $confirmed);

        // (1) The draft of the posted values — the same as update() validates (ADR-039 decision 9).
        $draft     = ContactService::draftOf($contact, $values);
        $validator = new ContactValidator($draft);
        $valid     = $validator->isValid();
        if (!$valid || $plan['unconfirmed'] !== []) {
            return $this->renderContactForm($draft, $this->editFields($draft, $validator), $this->roleVars($contact, $posted, $plan['refused'], $plan['confirm'], $confirmed), $groups, self::postedDirtyBase($body));
        }

        // (2) The contact.
        try {
            $this->contactService()->update($contact, $values);
        } catch (InvalidContactException $e) {
            return $this->renderContactForm($e->draft, $this->editFields($e->draft, $e->validator), $this->roleVars($contact, $posted, $plan['refused'], $plan['confirm'], $confirmed), $groups, self::postedDirtyBase($body));
        }
        if ($groups !== null) {
            $this->contactGroupService()->setGroups($contact, $groups);
        }
        $this->messageService->pushFlash('success', 'Kontakt «' . $contact->displayName() . '» gespeichert');

        // (3) The roles, after the contact — each its own unit of work of the role's module.
        $refused = $plan['refused'] + $this->applyRoles($contact, $plan['changes']);
        if ($refused === []) {
            return $this->contactRowAnswer($contact)->addCommand('close-modal');
        }

        return $this->renderContactForm($contact, $this->editFields($contact), $this->roleVars($contact, refused: $refused))
            ->addCommand('replace-html', ['target' => FetchResponse::rowTarget('contact', (int) $contact->getId()), 'html' => $this->contactRowHtml($contact)]);
    }

    /**
     * The field variables of the dialog for an existing contact (or its draft): `_contactFields`
     * with the validator given — or a fresh one without errors — plus `ContactForm::vars()`.
     *
     * @return array<string, mixed>
     */
    private function editFields(Contact $shown, ?ContactValidator $validator = null): array
    {
        return ['entry' => $shown, 'validator' => $validator ?? new ContactValidator($shown), 'languages' => ContactForm::languages($shown->getLanguage())]
            + (new ContactForm(addressRequired: false))->vars($this->addressTypes());
    }

    /**
     * The contact dialog: one form, one body, two columns of blocks (ui-patterns K2) —
     * `_contactFields` and, on «edit», the address cards (`_addressCards`, ui-patterns K3), on
     * «add» the optional `_addressFields` left; `_roles` (the roles other modules contribute,
     * nothing when none is registered), the collapsed «Gruppen» (`_groupFields`, ui-patterns K4 —
     * nothing while no group exists) and, on «edit», the sections of other modules (`_sections` —
     * of the STORED contact, also when a draft is shown) right. The field variables come
     * from {@see ContactForm::vars()}, the role variables from {@see roleVars()}, the cards from
     * {@see addressCardVars()} — read by the id, so a re-rendered draft shows the stored addresses —,
     * the groups from {@see groupVars()}.
     *
     * @param array<string, mixed> $fields
     * @param array{contactId: int|null, roles: list<array<string, mixed>>} $roleVars
     * @param list<int>|null $groupIds the ticks to show (posted, after a refusal); null = the stored ones
     * @param string $dirtyBase the posted `_dirty_base` ({@see postedDirtyBase()}) when NOTHING was saved —
     *                          the re-rendered form still compares with its load; '' after a GET or a save
     */
    private function renderContactForm(Contact $shown, array $fields, array $roleVars, ?array $groupIds = null, string $dirtyBase = ''): HtmlResponse
    {
        $isNew    = $shown->getId() === null;
        $response = $this->html($fields + [
            'entityCsrf'   => $isNew ? '' : DI::getCsrfService()->generateEntityToken('contact', $shown->getId()),
            'actionBase'   => $this->contactListBase(),
            'roleVars'     => $roleVars,
            'groupVars'    => $this->groupVars($shown->getId(), $groupIds),
            'addressCards' => $isNew ? null : $this->addressCardVars((int) $shown->getId()),
            'sectionsHtml' => $isNew ? '' : $this->sectionsHtml((int) $shown->getId()),
            'dirtyBase'    => $dirtyBase,
        ]);
        $this->layoutManager->addPartials('edit', 'Backend/ContactController', self::CONTACT_NS);

        return $response;
    }

    /**
     * The hash of the dialog's LOADED state that a POST brought along (`_dirty_base`, core.js
     * «dirty forms»), echoed into a re-render that saved nothing — so the form still asks before
     * dropping what was entered. Only a well-formed hash (8 hex); anything else → '' (the form
     * takes its base anew). UX only: nothing is decided by it (Rule 7).
     */
    private static function postedDirtyBase(array $body): string
    {
        $posted = $body['_dirty_base'] ?? '';

        return is_string($posted) && preg_match('/^[0-9a-f]{8}$/', $posted) === 1 ? $posted : '';
    }

    // ── contact: groups ──────────────────────────────────────────────────

    private function contactGroupService(): ContactGroupService
    {
        return new ContactGroupService($this->em());
    }

    /**
     * The ticked groups of a posted dialog: `groups[<id>]` — a hidden `0` before each checkbox `1`,
     * so a plain form posts every group of the section; core.js posts the checkbox's boolean. null
     * when the section was not posted (no group existed when the dialog was rendered) — the
     * memberships then stay as they are; [] = every tick removed.
     *
     * @return list<int>|null
     */
    private static function chosenGroups(array $body): ?array
    {
        $posted = $body['groups'] ?? null;
        if (!is_array($posted)) {
            return null;
        }
        $ids = [];
        foreach ($posted as $id => $value) {
            if (ctype_digit((string) $id) && (int) $id > 0 && ContactForm::checked($value)) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    /**
     * The variables of `_groupFields`: the tree and the ticks shown — the posted ones after a
     * refusal, else the contact's stored groups (`groupIdsOf()`, none on «add»). null while no group
     * exists: the dialog then renders no section (contact-groups-bauplan §6.3).
     *
     * @param list<int>|null $groupIds
     * @return array{tree: ContactGroupTree, checked: list<int>}|null
     */
    private function groupVars(?int $contactId, ?array $groupIds): ?array
    {
        $tree = $this->contactGroups()->tree();
        if ($tree->isEmpty()) {
            return null;
        }

        return ['tree' => $tree, 'checked' => $groupIds ?? ($contactId === null ? [] : $this->contactGroups()->groupIdsOf($contactId))];
    }

    // ── contact: active switch ───────────────────────────────────────────

    /** Inline switch on the list row (`data-fetch-toggle`, session CSRF via header). */
    #[Fetch, HttpMethod('POST')]
    protected function toggleActiveAction(): FetchResponse
    {
        $id      = (int) DI::getRequest()->getGetParameter('id');
        $contact = $id ? $this->contacts()->find($id) : null;
        if ($contact === null) {
            return $this->fetchError('Kontakt nicht gefunden');
        }

        $body = DI::getRequest()->getJsonBody();
        try {
            $this->contactService()->setActive($contact, (bool) ($body['value'] ?? !$contact->isActive()));
        } catch (InvalidContactException) {
            return $this->fetchError('Kontakt ist unvollständig — zuerst bearbeiten.');
        }

        return $this->contactRowAnswer($contact);
    }

    // ── contact: roles of other modules ──────────────────────────────────

    /**
     * The role switches of a posted dialog: `roles[<key>]` — a hidden `0` before each switch `1`,
     * so a plain form posts every role; core.js posts the switch's boolean. Only the keys of
     * registered roles that were posted — an absent key leaves its role as it is.
     *
     * @param list<string> $keys the registered role keys
     * @return array<string, bool> key → wanted
     */
    private static function postedRoles(array $body, array $keys): array
    {
        $posted = $body['roles'] ?? [];
        if (!is_array($posted)) {
            return [];
        }
        $wanted = [];
        foreach ($keys as $key) {
            if (array_key_exists($key, $posted)) {
                $wanted[$key] = ContactForm::checked($posted[$key]);
            }
        }

        return $wanted;
    }

    /**
     * The ticks «Ja, <Rolle> entfernen» (`roles_confirm[<key>]`) of a posted dialog.
     *
     * @return array<string, bool> key → true for each ticked role
     */
    private static function confirmedRoles(array $body): array
    {
        $ticks = $body['roles_confirm'] ?? [];

        return is_array($ticks) ? array_map(static fn(): bool => true, array_filter($ticks, [ContactForm::class, 'checked'])) : [];
    }

    /**
     * What a save does with the roles — pure, nothing is written. Per role whose posted value
     * differs from its stored state (`on`):
     *   - ON → a change;
     *   - OFF of a state that is not `switchable` → refused with its `reason` at once, WITHOUT the
     *     question — it would promise a delete that cannot happen (interim until ui-patterns K6,
     *     which makes that «off» a deactivation);
     *   - OFF of a state naming `offConfirm` → asked: `confirm` lists it; without its tick it is
     *     also `unconfirmed` and the save stops before anything is written; with the tick a change;
     *   - any other OFF → a change.
     *
     * @param array<string, bool> $posted key → wanted ({@see postedRoles()})
     * @param array<string, \Z77\Module\Contact\Roles\ContactRoleState> $states key → stored state
     * @param array<string, bool> $confirmed ({@see confirmedRoles()})
     * @return array{changes: array<string, bool>, refused: array<string, string>, confirm: list<string>, unconfirmed: list<string>}
     */
    private static function rolePlan(array $posted, array $states, array $confirmed): array
    {
        $plan = ['changes' => [], 'refused' => [], 'confirm' => [], 'unconfirmed' => []];
        foreach ($states as $key => $state) {
            if (!array_key_exists($key, $posted) || $posted[$key] === $state->on) {
                continue;
            }
            if ($posted[$key]) {
                $plan['changes'][$key] = true;
            } elseif (!$state->switchable) {
                $plan['refused'][$key] = $state->reason !== '' ? $state->reason : 'Diese Rolle lässt sich jetzt nicht ausschalten.';
            } elseif ($state->offConfirm !== '') {
                $plan['confirm'][] = $key;
                if (empty($confirmed[$key])) {
                    $plan['unconfirmed'][] = $key;
                } else {
                    $plan['changes'][$key] = false;
                }
            } else {
                $plan['changes'][$key] = false;
            }
        }

        return $plan;
    }

    /** The «Kontakt anlegen» states of every registered role, as off — the user's choice decides. */
    private function newRoleStates(): array
    {
        return array_map(static fn(): ContactRoleState => new ContactRoleState(false), $this->contactRoles()->all());
    }

    /**
     * Applies the changed roles to the contact just saved — in registration order, each through
     * the role's own write path, each its own unit of work. A refusal does not undo the contact:
     * it is saved, and the role's sentence comes back for its line in the dialog.
     *
     * @param array<string, bool> $changes key → on / off ({@see rolePlan()})
     * @return array<string, string> key → the refusal sentence, [] = every change done
     */
    private function applyRoles(Contact $contact, array $changes): array
    {
        $refused = [];
        foreach ($this->contactRoles()->all() as $key => $role) {
            if (!array_key_exists($key, $changes)) {
                continue;
            }
            try {
                if ($changes[$key]) {
                    $role->switchOn($contact);
                } else {
                    $role->switchOff($contact);
                }
                $this->messageService->pushFlash('success', '«' . $contact->displayName() . '» ' . ($changes[$key] ? 'ist jetzt ' : 'ist nicht mehr ') . $role->label());
            } catch (ContactRoleRefusedException $e) {
                $refused[$key] = $e->getMessage();
            }
        }

        return $refused;
    }

    /**
     * The variables of `_roles`: one entry per registered role with its label, the state the
     * role answers (for an existing contact {@see \Z77\Module\Contact\Roles\ContactRoleInterface::state()},
     * on «add» `stateForNew()`), whether its switch shows ON (the posted value, else the stored
     * state), its refusal, and whether the «off» question is shown with its tick.
     *
     * @param array<string, bool>   $posted    key → the posted value (a re-rendered dialog)
     * @param array<string, string> $refused   key → the refusal sentence for the role's line
     * @param list<string>          $confirm   keys whose «off» question is shown
     * @param array<string, bool>   $confirmed keys whose tick was posted
     * @return array{contactId: int|null, roles: list<array{key: string, label: string, state: ContactRoleState, on: bool, error: string, ask: bool, confirmed: bool}>}
     */
    private function roleVars(?Contact $contact, array $posted = [], array $refused = [], array $confirm = [], array $confirmed = []): array
    {
        $roles = [];
        foreach ($this->contactRoles()->all() as $key => $role) {
            $state   = $contact === null ? $role->stateForNew() : $role->state($contact);
            $roles[] = [
                'key'       => $key,
                'label'     => $role->label(),
                'state'     => $state,
                'on'        => $posted[$key] ?? ($contact !== null && $state->on),
                'error'     => $refused[$key] ?? '',
                'ask'       => in_array($key, $confirm, true),
                'confirmed' => !empty($confirmed[$key]),
            ];
        }

        return ['contactId' => $contact?->getId(), 'roles' => $roles];
    }

    // ── address: add ─────────────────────────────────────────────────────

    /**
     * «+ Adresse» of the contact dialog for the contact in `?id=` — GET renders the address
     * WINDOW above the dialog (ui-patterns K3), POST builds the link (NOT attached to the managed
     * contact) and hands it to the service, which attaches it only when valid. Saved: the cards
     * and the list row in place, the window closes ({@see addressesAnswer()}).
     */
    protected function addAddressAction(): HtmlResponse|FetchResponse
    {
        $id      = (int) DI::getRequest()->getGetParameter('id');
        $contact = $id ? $this->contacts()->find($id) : null;
        if ($contact === null) {
            return $this->fetchError('Kontakt nicht gefunden');
        }

        $address          = new Address();
        $typeCode         = 'main';
        $linkTitle        = '';
        $linkValidator    = null;
        $addressValidator = null;

        if (DI::getRequest()->isPost()) {
            $body = DI::getRequest()->getJsonBody();

            $csrf = trim((string) ($body['entity_csrf'] ?? ''));
            if (!DI::getCsrfService()->validateEntityToken($csrf, 'contactAddressAdd', $contact->getId())) {
                return $this->fetchError('Invalid token');
            }

            $linkValues = ContactForm::linkValues($body);
            $typeCode   = (string) ($linkValues['type_code'] ?? '');
            $linkTitle  = (string) ($linkValues['title'] ?? '');
            $address->mapFromArray(ContactForm::addressValues($body));
            $link = new ContactAddress($contact, $typeCode, $address, $linkTitle);

            try {
                $this->contactService()->addAddress($link);
                $this->messageService->pushFlash('success', 'Adresse «' . $address->oneLine() . '» zu «' . $contact->displayName() . '» hinzugefügt');

                return $this->addressesAnswer($contact);
            } catch (InvalidAddressException $e) {
                $linkValidator    = $e->linkValidator;
                $addressValidator = $e->addressValidator;
            }
            // fall through: re-render with errors
        }

        return $this->renderAddressForm($contact, null, $address, $typeCode, $linkTitle, $this->addressTypes()->active(),
            DI::getCsrfService()->generateEntityToken('contactAddressAdd', $contact->getId()), $linkValidator, $addressValidator);
    }

    // ── address: edit ────────────────────────────────────────────────────

    /**
     * «Bearbeiten» on an address card (`?id=` is the link id) — the address WINDOW above the
     * contact dialog (ui-patterns K3). The managed link and address are NOT mutated here — the
     * cleaned values go to `ContactService::saveAddress()`, which validates a draft first; on
     * refusal the draft is what the window shows. The select offers active types plus the link's
     * current one (a deactivated type may be kept, never chosen). Saved: {@see addressesAnswer()}.
     */
    protected function editAddressAction(): HtmlResponse|FetchResponse
    {
        $id   = (int) DI::getRequest()->getGetParameter('id');
        $link = $id ? $this->contactAddresses()->find($id) : null;
        if ($link === null) {
            return $this->fetchError('Adresse nicht gefunden');
        }

        $shown            = $link;
        $linkValidator    = null;
        $addressValidator = null;

        if (DI::getRequest()->isPost()) {
            $body = DI::getRequest()->getJsonBody();

            $csrf = trim((string) ($body['entity_csrf'] ?? ''));
            if (!DI::getCsrfService()->validateEntityToken($csrf, 'contactAddress', $link->getId())) {
                return $this->fetchError('Invalid token');
            }

            try {
                $this->contactService()->saveAddress($link, ContactForm::linkValues($body), ContactForm::addressValues($body));
                $this->messageService->pushFlash('success', 'Adresse «' . $link->getAddress()->oneLine() . '» gespeichert');

                return $this->addressesAnswer($link->getContact());
            } catch (InvalidAddressException $e) {
                $linkValidator    = $e->linkValidator;
                $addressValidator = $e->addressValidator;
                $shown            = $e->link;   // the draft: the submitted values
            }
        }

        // Active types, plus the link's own when it is deactivated (history keeps it).
        $types   = $this->addressTypes()->active();
        $current = $this->addressTypes()->all()[$link->getTypeCode()] ?? null;
        if ($current !== null && !$current->isActive()) {
            $types[] = $current;
        }

        return $this->renderAddressForm($link->getContact(), $link, $shown->getAddress(), $shown->getTypeCode(), $shown->getTitle(), $types,
            DI::getCsrfService()->generateEntityToken('contactAddress', $link->getId()), $linkValidator, $addressValidator);
    }

    /**
     * The address window. It carries its OWN help (`editAddress.help` — the `address_*` field
     * sections of `_addressFieldsHelp`): a window never falls back to the page's help, so F1 in
     * «PLZ» would find nothing. Attached BEFORE html() — the answer renders it.
     *
     * @param list<\Z77\Module\Contact\Entities\AddressType> $types
     */
    private function renderAddressForm(Contact $contact, ?ContactAddress $link, Address $address, string $typeCode, string $linkTitle, array $types, string $entityCsrf, $linkValidator, $addressValidator): HtmlResponse
    {
        $this->help->attach('Backend/ContactController/editAddress.help', self::CONTACT_NS, [], 'Hilfe: Adresse');
        $response = $this->html([
            'contact'          => $contact,
            'link'             => $link,
            'address'          => $address,
            'typeCode'         => $typeCode,
            'linkTitle'        => $linkTitle,
            'types'            => $types,
            'entityCsrf'       => $entityCsrf,
            'linkValidator'    => $linkValidator,
            'addressValidator' => $addressValidator,
            'actionBase'       => $this->contactListBase(),
        ]);
        $this->layoutManager->addPartials('editAddress', 'Backend/ContactController', self::CONTACT_NS);

        return $response;
    }

    // ── address: remove ──────────────────────────────────────────────────

    /**
     * «Entfernen …» in the address window's action row — the question, loaded into the SAME
     * window (`data-window-link`); its warning (documents keep their copy) stays on the screen.
     */
    protected function confirmRemoveAddressAction(): HtmlResponse|FetchResponse
    {
        $id   = (int) DI::getRequest()->getGetParameter('id');
        $link = $id ? $this->contactAddresses()->find($id) : null;
        if ($link === null) {
            return $this->fetchError('Adresse nicht gefunden');
        }

        $response = $this->html([
            'entry'        => $link,
            'entityCsrf'   => DI::getCsrfService()->generateEntityToken('contactAddress', $id),
            'addressTypes' => $this->addressTypes(),
            'actionBase'   => $this->contactListBase(),
        ]);
        $this->layoutManager->addPartials('confirmRemoveAddress', 'Backend/ContactController', self::CONTACT_NS);

        return $response;
    }

    #[Fetch, HttpMethod('POST')]
    protected function removeAddressAction(): FetchResponse
    {
        $body = DI::getRequest()->getJsonBody();
        $id   = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            return $this->fetchError('Missing id');
        }
        if (!DI::getCsrfService()->validateEntityToken(trim((string) ($body['entity_csrf'] ?? '')), 'contactAddress', $id)) {
            return $this->fetchError('Invalid token');
        }

        $link = $this->contactAddresses()->find($id);
        if ($link === null) {
            return $this->fetchError('Adresse nicht gefunden');
        }

        $line    = $link->getAddress()->oneLine();
        $contact = $link->getContact();
        $this->contactService()->removeAddress($link);

        $this->messageService->pushFlash('success', 'Adresse «' . $line . '» entfernt');

        return $this->addressesAnswer($contact);
    }

    // ── contact: delete ──────────────────────────────────────────────────

    /**
     * «Löschen …» of the contact dialog (owner 2026-12-09) — the question REPLACES the dialog in the
     * shared popup (`data-fetch-get`, the role link's way; it waits while the dialog holds unsaved
     * changes). A question without a field, its answers at the end (ADR-049). When documents
     * reference the contact it is the refusal only — the reasons the modules name, no action row,
     * the × closes (the contact group's shape, ADR-049 addendum 2026-12-08); {@see deleteAction()}
     * refuses the same on the server.
     */
    protected function confirmDeleteAction(): HtmlResponse|FetchResponse
    {
        $id      = (int) DI::getRequest()->getGetParameter('id');
        $contact = $id ? $this->contacts()->find($id) : null;
        if ($contact === null) {
            return $this->fetchError('Kontakt nicht gefunden');
        }

        $reasons  = $this->contactUsages()->blockers($this->em(), $id);
        $response = $this->html([
            'entry'      => $contact,
            'refusal'    => $reasons === [] ? '' : ContactInUseException::refusal($contact->displayName(), $reasons),
            'entityCsrf' => DI::getCsrfService()->generateEntityToken('contact', $id),
            'actionBase' => $this->contactListBase(),
        ]);
        $this->layoutManager->addPartials('confirmDelete', 'Backend/ContactController', self::CONTACT_NS);

        return $response;
    }

    /**
     * Deletes a contact no document references, with what it owns, in ONE unit of work
     * ({@see ContactService::delete()} — the modules are asked again there). Answer: the list row
     * removed, the popup closed; a refusal answers its sentence.
     */
    #[Fetch, HttpMethod('POST')]
    protected function deleteAction(): FetchResponse
    {
        $body = DI::getRequest()->getJsonBody();
        $id   = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            return $this->fetchError('Missing id');
        }
        if (!DI::getCsrfService()->validateEntityToken(trim((string) ($body['entity_csrf'] ?? '')), 'contact', $id)) {
            return $this->fetchError('Invalid token');
        }

        $contact = $this->contacts()->find($id);
        if ($contact === null) {
            return $this->fetchError('Kontakt nicht gefunden');
        }
        $name = $contact->displayName();
        try {
            $this->contactService()->delete($contact, $this->contactUsages());
        } catch (ContactInUseException $e) {
            return $this->fetchError($e->sentence());
        }
        $this->messageService->pushFlash('success', 'Kontakt «' . $name . '» gelöscht');

        return $this->fetch()
            ->setStatus('success')
            ->setData(['id' => $id])
            ->removeRow('contact', $id)
            ->addCommand('close-modal');
    }

    // ── in-place answer ──────────────────────────────────────────────────

    /**
     * A save that changed one contact row answers with that row, not with `reload` (ADR-047
     * addendum 2026-10-10): `_row` — the partial the list renders — replaces the row in place.
     * Push the flash BEFORE calling: `fetch()` takes the in-place flash buffer when it is built.
     */
    private function contactRowAnswer(Contact $contact): FetchResponse
    {
        return $this->fetch()
            ->setStatus('success')
            ->setData(['id' => $contact->getId()])
            ->replaceRow('contact', (int) $contact->getId(), $this->contactRowHtml($contact));
    }

    /**
     * The contact's list row, rendered by the list's own partial — with the user's chosen columns
     * («Spalten», `ColumnChoice::apply()`, the contributed columns declared as in the list), or the
     * row would carry more cells than the head.
     */
    private function contactRowHtml(Contact $contact): string
    {
        $columns    = $this->contactColumns();
        $definition = ColumnChoice::apply(ContactListing::definition([], $columns));
        $cells      = $this->contactRowCells([$contact], $definition, $columns, null);

        return (new TemplateRenderer(self::CONTACT_NS))->partial('Backend/ContactController/_row', [
            'contact'    => $contact,
            'links'      => $this->contactAddresses()->findByContact($contact),
            'columns'    => $cells['columns'],
            'values'     => $cells['values'][(int) $contact->getId()] ?? [],
            'groupCell'  => $cells['groups'][(int) $contact->getId()] ?? ['', ''],
            'definition' => $definition,
            'actionBase' => $this->contactListBase(),
        ]);
    }

    /**
     * What the rows of $contacts need for the two columns off by default (owner 2026-12-09), read
     * only while $definition shows them — ONE query each for the page: the contributed columns
     * (`columns` id → column, `values` contact id → id → text, `ContactRepository::columnValues()`)
     * and «Gruppen» (`groups` contact id → [text, title], {@see ContactListing::groupCell()}; the
     * tree is read here when the caller has none).
     *
     * @param list<Contact> $contacts
     * @return array{columns: array<string, \Z77\Module\Contact\Columns\ContactColumnInterface>, values: array<int, array<string, string>>, groups: array<int, array{0: string, 1: string}>}
     */
    private function contactRowCells(array $contacts, ListDefinition $definition, ContactColumns $columns, ?ContactGroupTree $tree): array
    {
        $ids    = array_map(static fn(Contact $c): int => (int) $c->getId(), $contacts);
        $shown  = $columns->shown($definition);
        $groups = [];
        if ($ids !== [] && $definition->shows(ContactListing::GROUPS)) {
            $tree ??= $this->contactGroups()->tree();
            foreach ($this->contactGroups()->groupIdsByContact($ids) as $contactId => $groupIds) {
                $groups[$contactId] = ContactListing::groupCell($groupIds, $tree);
            }
        }

        return ['columns' => $shown, 'values' => $this->contacts()->columnValues($shown, $ids), 'groups' => $groups];
    }

    /**
     * The answer of a save in the address window (add, edit, remove — ui-patterns K3): the cards
     * of the contact dialog beneath replaced in place (`_addressCards`, one node
     * `data-entity="contactAddresses:<id>"`), the sections of other modules (one may show a fact of an
     * address), the contact's list row with them (its «Ort» follows the main address), then `close-window` — never `close-modal`: the dialog stays open with
     * whatever was typed into it. Push the flash BEFORE calling (as {@see contactRowAnswer()}).
     */
    private function addressesAnswer(Contact $contact): FetchResponse
    {
        $id       = (int) $contact->getId();
        $sections = $this->sectionsHtml($id);   // before the answer: it may push a flash
        $response = $this->contactRowAnswer($contact)
            ->replaceRow('contactAddresses', $id, $this->addressCardsHtml($id));
        if ($sections !== '') {
            $response->replaceRow(ContactSections::ENTITY, $id, $sections);
        }

        return $response->addCommand('close-window');
    }

    /**
     * The variables of `_addressCards` for the contact with $contactId — its links in creation
     * order, read from the managed contact (a re-rendered dialog shows a detached draft).
     *
     * @return array{contactId: int, links: list<ContactAddress>, addressTypes: AddressTypes}
     */
    private function addressCardVars(int $contactId): array
    {
        $contact = $this->contacts()->find($contactId);

        return [
            'contactId'    => $contactId,
            'links'        => $contact === null ? [] : $this->contactAddresses()->findByContact($contact),
            'addressTypes' => $this->addressTypes(),
        ];
    }

    /** The sections of other modules for the STORED contact with $contactId, '' = none ({@see ContactSections::html()}). */
    private function sectionsHtml(int $contactId): string
    {
        $contact = $this->contacts()->find($contactId);

        return $contact === null ? '' : $this->contactSections()->html($contact);
    }

    /** The block «Adressen» of the contact dialog, rendered by its own partial. */
    private function addressCardsHtml(int $contactId): string
    {
        return (new TemplateRenderer(self::CONTACT_NS))->partial('Backend/ContactController/_addressCards',
            $this->addressCardVars($contactId) + ['actionBase' => $this->contactListBase()]);
    }
}
