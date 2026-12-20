<?php
namespace Z77\Module\Debtor\Ui;

use Z77\Core\Services\TemplateRenderer;
use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Contact\Entities\ContactAddress;
use Z77\Module\Contact\Repositories\ContactAddressRepository;
use Z77\Module\Debtor\Entities\DebtorProfile;
use Z77\Module\Debtor\Repositories\CustomerSearch;
use Z77\Module\Debtor\Repositories\DebtorProfileRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * The customer of a NEW document — a building block (Rule 9) the invoice editor and the order
 * window share (owner 2026-10-15: «bei x tausend Kontakten öffnet die Kontaktauswahl ein
 * Fenster zum Suchen, oder den Knopf zum Neuanlegen, wenn er ihn nicht findet»). Replaces the
 * select of every debtor and contact (`_debtorSelect`, retired).
 *
 *   - THE FIELD (`Backend/CustomerPicker/_field`): the chosen customer as text, its id in the
 *     hidden `contact`, and «Kunde wählen …» — one element `#invoice-contact` that a choice
 *     replaces in the editor window (`replace-html`, scoped to the origin);
 *   - THE PICKER (`CustomerPickerTrait::customerPickAction()`, `Backend/CustomerPicker/pick`): a
 *     window over the editor with the shared selection list (`partials/listPicker`, listing.md «The
 *     picker») — Name · Ort · Kd-Nr. · E-Mail, all searched and sorted in the database
 *     ({@see DebtorProfileRepository::searchCustomers()}), paged, a fetch region inside the window;
 *     a customer is taken ONLY with the row's icon «Übernehmen» (owner 2026-12-19 — a click into the
 *     list searches); «+ Neuer Kontakt» loads the host's new-contact form into the same window.
 *
 * Choosable = an active contact that is an active debtor or no debtor yet (D9) — but a contact
 * without a debtor profile becomes the customer only after «Debitor anlegen» (owner 2026-10-18,
 * {@see CustomerPickerTrait::customerDebtorAction()}); the save re-checks it (the services: `OrderService`, `InvoicingService` — `DebtorProfileService::notDebtor()`).
 */
final class CustomerPicker
{
    public const ID = 'customer-pick-find';

    public const PAGE_SIZE = 25;

    public const NS = 'Z77\\Module\\Debtor';

    public static function definition(): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::slot('Übernehmen'),
            Column::search('f_name', 'Name', 'minmax(12rem, 2fr)', 'name', Parsers::text()),
            Column::search('f_city', 'Ort', 'minmax(7rem, 1fr)', 'city', Parsers::text(), priority: '2'),
            Column::search('f_number', 'Kd-Nr.', '7rem', 'number', Parsers::integer(9), numeric: true, inputMode: 'numeric'),
            Column::search('f_email', 'E-Mail', 'minmax(8rem, 1fr)', 'email', Parsers::text(), priority: '3'),
        ], 'name', self::PAGE_SIZE);
    }

    public static function search(ListState $state): CustomerSearch
    {
        return new CustomerSearch(
            $state->parsed('f_name'),
            $state->parsed('f_city'),
            $state->parsed('f_number'),
            $state->parsed('f_email'),
            $state->sort,
            $state->descending,
        );
    }

    /**
     * Whether $contact may be chosen for a NEW document — the rule of the list's WHERE,
     * asked again for the id a form sends back (never trust the row that was shown).
     */
    public static function isChoosable(Contact $contact, ?DebtorProfile $profile): bool
    {
        return $contact->isActive() && ($profile === null || $profile->isActive());
    }

    /**
     * Zip and town shown per contact of a page — here and in the debtor master data
     * ({@see DebtorProfileListing}): debtor's address rule (the `invoice` link, else `main`, else
     * the first), the links of the whole page in ONE query. The SORT by «Ort» takes the same
     * address in SQL ({@see DebtorProfileRepository::searchCustomers()}) — change both together.
     *
     * @param list<Contact> $contacts
     * @return array<int, string> contact id → zip and town
     */
    public static function cities(UnifiedEntityManager $em, array $contacts): array
    {
        /** @var ContactAddressRepository $links */
        $links  = $em->getRepository(ContactAddress::class);
        $cities = [];
        foreach ($links->findForContacts($contacts) as $contactId => $list) {
            $pick = null;
            foreach (['invoice', 'main'] as $type) {
                foreach ($list as $link) {
                    if ($pick === null && $link->getTypeCode() === $type) {
                        $pick = $link;
                    }
                }
            }
            $pick ??= $list[0] ?? null;
            if ($pick !== null) {
                $cities[(int) $contactId] = trim($pick->getAddress()->getZip() . ' ' . $pick->getAddress()->getCity());
            }
        }

        return $cities;
    }

    /** One line about a customer: name and its debtor state — the field and the list say the same. */
    public static function label(Contact $contact, ?DebtorProfile $profile): string
    {
        return $contact->displayName() . ' · ' . ($profile !== null ? 'Kd-Nr. ' . $profile->getCustomerNumber() : 'noch kein Debitor');
    }

    /**
     * The field as HTML — the editor renders it, a choice and «+ Kontakt» answer it.
     *
     * @param string $pickUrl  the host's `customer-pick` URL
     * @param string $back        where the picker returns without the script (the editor's own URL)
     * @param bool   $showNumber  false: no «Kd-Nr. …» line under the name — for a host that shows
     *                            the number elsewhere (the order window: in the block title); «noch kein
     *                            Debitor» (an older document) stays, it is a state, not the number
     */
    public static function fieldHtml(UnifiedEntityManager $em, string $contactId, string $pickUrl, string $back, bool $invalid = false, bool $showNumber = true): string
    {
        $contact = ctype_digit($contactId) && (int) $contactId > 0 ? $em->getRepository(Contact::class)->find((int) $contactId) : null;
        /** @var DebtorProfileRepository $profiles */
        $profiles = $em->getRepository(DebtorProfile::class);
        $profile  = $contact !== null ? $profiles->findByContact($contact) : null;

        return (new TemplateRenderer(self::NS))->partial('Backend/CustomerPicker/_field', [
            'contact' => $contact,
            'label'   => $contact !== null ? self::label($contact, $profile) : '',
            'name'    => $contact !== null ? $contact->displayName() : '',
            'note'    => $contact === null ? '' : ($profile === null ? 'noch kein Debitor' : ($showNumber ? 'Kd-Nr. ' . $profile->getCustomerNumber() : '')),
            'pickUrl' => $pickUrl,
            'back'    => $back,
            'invalid' => $invalid,
        ]);
    }
}
