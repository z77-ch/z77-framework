<?php
namespace Z77\Module\Creditor\Ui;

use Z77\Core\DI,
    Z77\Core\Http\Response\FetchResponse,
    Z77\Core\Http\Response\HtmlResponse,
    Z77\Core\Http\Response\RedirectResponse,
    Z77\Core\Http\WindowOrigin,
    Z77\Module\Contact\Entities\Contact,
    Z77\Module\Contact\Entities\ContactAddress,
    Z77\Module\Contact\Repositories\ContactAddressRepository,
    Z77\Module\Contact\Repositories\ContactSearch,
    Z77\Module\Creditor\Entities\CreditorIban,
    Z77\Module\Creditor\Entities\CreditorProfile,
    Z77\Module\Creditor\Repositories\CreditorPickSearch,
    Z77\Module\Creditor\Repositories\CreditorProfileRepository,
    Z77\Module\Creditor\Services\CreditorProfileService,
    Z77\Module\Creditor\Services\InvalidCreditorProfileException,
    Z77\Shared\Attributes\Csrf,
    Z77\Shared\Listing\ListDefinition,
    Z77\Shared\Listing\ListPicker,
    Z77\Shared\Listing\ListState
;

/**
 * «Kreditor wählen» ({@see CreditorPicker}, owner 2026-12-20) — used by
 * {@see CreditorJournalControllerTrait}, so the action lives at the journal's URL root
 * (`creditor-pick`).
 *
 *   - GET — the selection window over the creditors and the contacts that are none yet. Every link
 *     and form carry `_origin` (the window that opened it), `for` (its field), `current` (the creditor
 *     whose defaults its fields may hold) and `back`;
 *   - POST `contact=<id>` — the choice, judged again ({@see CreditorPicker::isChoosable()}). For the
 *     invoice window a contact without the role is asked for first (`Backend/CreditorPicker/open`,
 *     its POST carries `confirm=1`) and opened through `CreditorProfileService::open()`, the one path; for
 *     «Kreditor übernehmen …» the contact is taken as it is — `adoptCreditor()` opens it. Then
 *     {@see creditorChosenAnswer()}; without the script a redirect to `back` with the choice.
 *
 * Choosing saves nothing of the invoice: its window's own save does, and the service judges again.
 */
trait CreditorPickerTrait
{
    /** The URL root of the mount — `creditor-pick` lives there. */
    abstract protected function creditorJournalBase(): string;

    #[Csrf]
    protected function creditorPickAction(): HtmlResponse|FetchResponse|RedirectResponse
    {
        $request = DI::getRequest();
        $fetch   = ListDefinition::isFetch($request);
        $text    = static function (string $key) use ($request): string {
            $value = $request->isPost() ? ($request->getPostParameters()[$key] ?? null) : $request->getGetParameter($key);

            return is_string($value) ? $value : '';
        };
        $for     = $text('for') === CreditorPicker::FOR_ADOPT ? CreditorPicker::FOR_ADOPT : CreditorPicker::FOR_INVOICE;
        $current = ctype_digit($text('current')) ? $text('current') : '';
        $back    = $this->creditorPickBack($text('back'));
        $origin  = WindowOrigin::of($request);
        $keep    = array_filter(
            ['_origin' => $origin === WindowOrigin::PAGE ? '' : $origin, 'for' => $for, 'current' => $current, 'back' => $back],
            static fn(string $value): bool => $value !== ''
        );

        if ($request->isPost()) {
            $id      = ctype_digit($text('contact')) ? (int) $text('contact') : 0;
            $contact = $id > 0 ? $this->em()->getRepository(Contact::class)->find($id) : null;
            $profile = $contact !== null ? $this->creditorPickProfiles()->findByContact($contact) : null;
            if ($contact === null || !CreditorPicker::isChoosable($contact, $profile)) {
                return $this->creditorPickRefuse('Diesen Kreditor gibt es nicht mehr, oder er ist inaktiv — bitte neu suchen.', $back);
            }
            if ($for === CreditorPicker::FOR_INVOICE && $profile === null) {
                if ($text('confirm') !== '1') {
                    return $this->creditorPickPage('open', ['contact' => $contact, 'keep' => $keep]);
                }
                try {
                    $profile = (new CreditorProfileService($this->em()))->open($contact);
                    $flash   = '«' . $contact->displayName() . '» ist jetzt Kreditor.';
                    $fetch ? $this->messageService->pushFlash('success', $flash) : $this->messageService->pushFlashAfterRedirect('success', $flash);
                } catch (InvalidCreditorProfileException $e) {
                    $profile = $this->creditorPickProfiles()->findByContact($contact);   // opened in between — what was wanted
                    if ($profile === null || !$profile->isActive()) {
                        return $this->creditorPickRefuse($e->sentence(), $back);
                    }
                }
            }
            $value = (string) ($for === CreditorPicker::FOR_INVOICE ? $profile?->getId() : $contact->getId());
            if (!$fetch) {
                return $this->redirect($back . (str_contains($back, '?') ? '&' : '?') . ($for === CreditorPicker::FOR_INVOICE ? 'creditor=' : 'contact=') . $value, 303);
            }

            return $this->creditorChosenAnswer($for, $value, $current, $back, $origin)->addCommand('close-modal');
        }

        $profiles = $this->creditorPickProfiles();
        $picker   = ListPicker::read(
            CreditorPicker::definition(),
            $request,
            static fn(ListState $state): CreditorPickSearch => CreditorPicker::search($state),
            $profiles->countChoosable(...),
            $profiles->searchChoosable(...),
        );

        return $this->creditorPickPage('pick', [
            'definition' => CreditorPicker::definition(),
            'picker'     => $picker,
            'cities'     => $this->creditorPickCities(array_map(static fn(array $row): Contact => $row['contact'], $picker->rows)),
            'ibans'      => $this->em()->getRepository(CreditorIban::class)->forProfiles(array_map(static fn(array $row): int => (int) $row['profile']?->getId(), $picker->rows)),
            'keep'       => $keep,
            'back'       => $back,
        ]);
    }

    /**
     * The choice, in the window $origin: the text replaced FIRST (it names the creditor chosen before,
     * `creditor_before`), then the input written — its `change` asks `creditor-fill` in the invoice
     * window. $value '' = «entfernen»; that request comes from the invoice window ITSELF, whose id only
     * the browser knows — $origin is then '' and $within the selector of its content.
     */
    protected function creditorChosenAnswer(string $for, string $value, string $before, string $back, string $origin, string $within = ''): FetchResponse
    {
        $id     = CreditorPicker::FIELDS[$for];
        $target = trim($within . ' #' . $id);

        return $this->fetch()->setStatus('success')
            ->addCommand('replace-html', [
                'target' => $target . '-chosen',
                'html'   => CreditorPicker::chosenHtml($this->em(), $for, $value, $this->creditorJournalBase() . '/creditor-pick', $back, $before),
                'origin' => $origin,
            ])
            ->addCommand('set-value', ['target' => $target, 'value' => $value, 'origin' => $origin]);
    }

    /** A view of the window (`pick`, `open`) as its content, or as a page without the script. */
    private function creditorPickPage(string $template, array $context): HtmlResponse
    {
        $response = $this->html($context + [
            'window'  => ListDefinition::isFetch(DI::getRequest()),
            'pickUrl' => $this->creditorJournalBase() . '/creditor-pick',
        ]);
        $this->layoutManager->removeSection('main');
        $this->layoutManager->addPartials($template, 'Backend/CreditorPicker', CreditorPicker::NS);

        return $response;
    }

    private function creditorPickRefuse(string $message, string $back): FetchResponse|RedirectResponse
    {
        if (ListDefinition::isFetch(DI::getRequest())) {
            return $this->fetchError($message);
        }
        $this->messageService->pushFlashAfterRedirect('error', $message);

        return $this->redirect($back, 303);
    }

    /** Where the window returns without the script: the invoice or its adoption, else the list — never a foreign target. */
    private function creditorPickBack(string $back): string
    {
        $base = $this->creditorJournalBase();

        return preg_match('#^' . preg_quote($base, '#') . '/(edit|adopt)\?id=\d{1,10}$#D', $back) === 1 ? $back : $base . '/list';
    }

    private function creditorPickProfiles(): CreditorProfileRepository
    {
        return $this->em()->getRepository(CreditorProfile::class);
    }

    /**
     * «PLZ Ort» per contact of a page: the main address, else the first — the SORT by «Ort» takes the
     * same one ({@see CreditorProfileRepository::searchChoosable()}), change both together.
     *
     * @param list<Contact> $contacts
     * @return array<int, string>
     */
    private function creditorPickCities(array $contacts): array
    {
        /** @var ContactAddressRepository $links */
        $links  = $this->em()->getRepository(ContactAddress::class);
        $cities = [];
        foreach ($links->findForContacts($contacts) as $contactId => $list) {
            $main = array_values(array_filter($list, static fn(ContactAddress $link): bool => $link->getTypeCode() === ContactSearch::MAIN_TYPE));
            $link = $main[0] ?? $list[0];
            $cities[(int) $contactId] = trim($link->getAddress()->getZip() . ' ' . $link->getAddress()->getCity());
        }

        return $cities;
    }
}
