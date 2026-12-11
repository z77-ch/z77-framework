<?php
namespace Z77\Module\Contact\Ui;

use Z77\Core\DI,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Services\TemplateRenderer,
    Z77\Module\Contact\Entities\AddressType,
    Z77\Module\Contact\Entities\ContactAddress,
    Z77\Module\Contact\Repositories\AddressTypeRepository,
    Z77\Module\Contact\Repositories\ContactAddressRepository,
    Z77\Module\Contact\Services\AddressTypeMasterData,
    Z77\Module\Contact\Validators\AddressTypeValidator,
    Z77\Persistence\Cleaning\BodyCleaner,
    Z77\Shared\Attributes\Csrf,
    Z77\Shared\Attributes\Fetch,
    Z77\Shared\Attributes\HttpMethod,
    Z77\Shared\Listing\ListDefinition
;

/**
 * The address-type surface (plan §4a, «managed data») — mounted by a thin
 * host controller in the backend (ADR-018 pattern), like the contact screen.
 * Host side: `use AddressTypeControllerTrait` + a one-line layout config
 * delegating to {@see AddressTypeLayout::config()}.
 *
 * What the screen can do, and deliberately cannot:
 *
 *   - list the types as a standard list ({@see AddressTypeListing}, ui-patterns K7): «Aktiv»
 *     switch · pencil · Bezeichnung · how many addresses carry the type; the filter «Aktive ▾»;
 *   - add a type by its label — the CODE is made from the label on the server
 *     ({@see AddressTypeMasterData::assignCode()}, owner 2026-12-08, Q5) and is immutable once
 *     created (`contact_address` rows reference it, ADR-043 decision 19); edit the label only;
 *   - activate / deactivate (inline switch). There is NO delete.
 *
 * No JavaScript of its own. The using class MUST provide (via its host
 * base): `html()`, `fetch()`, `fetchError()`, `em()`, `$layoutManager`,
 * `$messageService`, `$help`.
 */
trait AddressTypeControllerTrait
{
    private const ADDRESS_TYPE_NS = 'Z77\\Module\\Contact';

    /** URL root of THIS mount — every row button and modal form is built from it. */
    protected function addressTypeListBase(): string
    {
        return '/backend/contact/address-type';
    }

    private function addressTypeRepo(): AddressTypeRepository
    {
        return $this->em()->getRepository(AddressType::class);
    }

    private function addressTypeLinks(): ContactAddressRepository
    {
        return $this->em()->getRepository(ContactAddress::class);
    }

    private function addressTypeMasterData(): AddressTypeMasterData
    {
        return new AddressTypeMasterData($this->em());
    }

    // ── list ─────────────────────────────────────────────────────────────

    protected function listAction(): HtmlResponse
    {
        $request    = DI::getRequest();
        $definition = AddressTypeListing::definition();
        $state      = $definition->readRequest($request);
        $rows       = AddressTypeListing::apply($this->addressTypeRepo()->allInOrder(), $state);
        $paging     = $state->paging(count($rows));
        $page       = array_slice($rows, $paging->offset(), $paging->pageSize);
        $usage      = [];
        foreach ($page as $type) {
            $usage[$type->getCode()] = $this->addressTypeLinks()->countByTypeCode($type->getCode());
        }

        $isFetch = ListDefinition::isFetch($request);
        if (!$isFetch) {
            // The list's help (HELP-003): «Hilfe» at the right end of the toolbar — the page only; a
            // fetch of the region carries none. The dialog is modal: its «?» / F1 open this one.
            $this->help->attach('Backend/AddressTypeController/list.help', self::ADDRESS_TYPE_NS, [], 'Hilfe: Adresstypen', toolbar: true);
        }
        $response = $this->html([
            'types'      => $page,
            'usage'      => $usage,
            'definition' => $definition,
            'state'      => $state,
            'paging'     => $paging,
            'actionBase' => $this->addressTypeListBase(),
        ]);
        // The filter «Aktive ▾» stands in the toolbar (table rule 6). A FETCH of the region (sort,
        // search, page) wants the list alone (listing.md).
        if (!$isFetch) {
            $this->layoutManager->addPartials('toolbar', 'Backend/AddressTypeController', self::ADDRESS_TYPE_NS, 'hc2');
        }

        return $response;
    }

    // ── add / edit ───────────────────────────────────────────────────────

    // `#[Csrf]`: the global check covers Fetch POSTs only, and the same body arrives as a page POST
    // without the fetch header (security.md, page-mode POST). core.js sends the token as a header.
    #[Csrf]
    protected function addAction(): HtmlResponse|FetchResponse
    {
        return $this->editType(new AddressType());
    }

    protected function editAction(): HtmlResponse|FetchResponse
    {
        $id   = (int) DI::getRequest()->getGetParameter('id');
        $type = $id ? $this->addressTypeRepo()->find($id) : null;
        if ($type === null) {
            return $this->fetchError('Adresstyp nicht gefunden');
        }

        return $this->editType($type);
    }

    private function editType(AddressType $type): HtmlResponse|FetchResponse
    {
        $isNew     = $type->getId() === null;
        $validator = null;

        if (DI::getRequest()->isPost()) {
            $body = DI::getRequest()->getJsonBody();

            if (!$isNew) {
                $csrf = trim((string) ($body['entity_csrf'] ?? ''));
                if (!DI::getCsrfService()->validateEntityToken($csrf, 'addressType', $type->getId())) {
                    return $this->fetchError('Invalid token');
                }
            }

            $originalActive = $type->isActive();
            // The form has no code (K7): it is never taken from a request — a new type gets it made
            // from its label below, a stored one keeps its own (the write service refuses a change).
            unset($body['code']);
            $type->mapFromArray(BodyCleaner::cleanFor(AddressType::class, $body));
            // `active` has its own switch on the list; the form never touches it.
            $type->setActive($isNew ? true : $originalActive);
            // Before the validator, so it checks the code that will be stored.
            $this->addressTypeMasterData()->assignCode($type);

            $validator = new AddressTypeValidator($type, $this->addressTypeRepo());
            if ($validator->isValid()) {
                $this->addressTypeMasterData()->save($type);

                if (!$isNew) {
                    $this->messageService->pushFlash('success', 'Adresstyp «' . $type->getLabel() . '» gespeichert');

                    return $this->addressTypeRowAnswer($type)->addCommand('close-modal');
                }

                $this->messageService->pushFlash('success', 'Adresstyp «' . $type->getLabel() . '» angelegt');

                // The new row goes where the default view puts it (active types, label A–Z): before
                // the type that follows it there, else at the end of the list.
                $next = AddressTypeListing::nextAfter($type, $this->addressTypeRepo()->allInOrder());

                return $this->fetch()
                    ->setStatus('success')
                    ->setData(['id' => $type->getId()])
                    ->insertRow('addressType', $this->addressTypeRowHtml($type), $next === null ? 'append' : 'before', '',
                        $next === null ? null : FetchResponse::rowTarget('addressType', (int) $next->getId()))
                    ->addCommand('remove-element', ['target' => '[data-fetch-region="' . AddressTypeListing::definition()->region() . '"] .be-list__empty'])
                    ->addCommand('close-modal');
            }
            // validation failed — fall through to re-render the form with errors
        }

        $response = $this->html([
            'entry'      => $type,
            'entityCsrf' => $isNew ? '' : DI::getCsrfService()->generateEntityToken('addressType', $type->getId()),
            'validator'  => $validator ?? new AddressTypeValidator($type),
            'actionBase' => $this->addressTypeListBase(),
        ]);
        $this->layoutManager->addPartials('edit', 'Backend/AddressTypeController', self::ADDRESS_TYPE_NS);

        return $response;
    }

    // ── active switch ────────────────────────────────────────────────────

    /** Inline switch on the list row (`data-fetch-toggle`, session CSRF via header). */
    #[Fetch, HttpMethod('POST')]
    protected function toggleActiveAction(): FetchResponse
    {
        $id   = (int) DI::getRequest()->getGetParameter('id');
        $type = $id ? $this->addressTypeRepo()->find($id) : null;
        if ($type === null) {
            return $this->fetchError('Adresstyp nicht gefunden');
        }

        $body = DI::getRequest()->getJsonBody();
        $this->addressTypeMasterData()->setActive($type, (bool) ($body['value'] ?? !$type->isActive()));

        return $this->addressTypeRowAnswer($type);
    }

    // ── in-place answer ──────────────────────────────────────────────────

    /**
     * A save that changed one type row answers with that row, not with `reload` (ADR-047
     * addendum 2026-10-10): `_row` — the partial the list renders — replaces the row in place.
     * Push the flash BEFORE calling: `fetch()` takes the in-place flash buffer when it is built.
     */
    private function addressTypeRowAnswer(AddressType $type): FetchResponse
    {
        return $this->fetch()
            ->setStatus('success')
            ->setData(['id' => $type->getId()])
            ->replaceRow('addressType', (int) $type->getId(), $this->addressTypeRowHtml($type));
    }

    /** The type's list row, rendered by the list's own partial. */
    private function addressTypeRowHtml(AddressType $type): string
    {
        return (new TemplateRenderer(self::ADDRESS_TYPE_NS))->partial('Backend/AddressTypeController/_row', [
            'type'       => $type,
            'count'      => $this->addressTypeLinks()->countByTypeCode($type->getCode()),
            'definition' => AddressTypeListing::definition(),
            'actionBase' => $this->addressTypeListBase(),
        ]);
    }
}
