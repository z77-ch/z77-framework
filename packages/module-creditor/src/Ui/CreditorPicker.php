<?php
namespace Z77\Module\Creditor\Ui;

use Z77\Core\Services\TemplateRenderer;
use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Creditor\Entities\CreditorProfile;
use Z77\Module\Creditor\Repositories\CreditorPickSearch;
use Z77\Module\Creditor\Repositories\CreditorProfileRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Listing\Column;
use Z77\Shared\Listing\ListDefinition;
use Z77\Shared\Listing\ListState;
use Z77\Shared\Listing\Parsers;

/**
 * «Kreditor wählen» (owner 2026-12-20) — ONE window to choose a creditor, like debtor's «Kunde
 * wählen» (listing.md «The picker»). It replaces the `<select>` of the creditor invoice window (cut at
 * 1000 without a word) and the search with its 20 hits in «Kreditor übernehmen …».
 *
 *   - THE WINDOW ({@see CreditorPickerTrait::creditorPickAction()}, `Backend/CreditorPicker/pick`):
 *     the shared selection list over the active creditors and the active contacts that are no
 *     creditor yet («neu») — Name · Ort · UID · IBAN, searched, sorted and paged in the database
 *     ({@see CreditorProfileRepository::searchChoosable()});
 *   - THE FIELD: each form keeps its own input with the value — the invoice window `creditor` (a
 *     profile id), «Kreditor übernehmen …» `contact_id` — beside the TEXT of the choice
 *     (`Backend/CreditorPicker/_chosen`, {@see chosenHtml()}): the name, «Kreditor wechseln» /
 *     «wählen …». A choice writes the input (`set-value`) and replaces the text; nothing is saved.
 *
 * The input is a text field with the attribute `hidden`, not `type="hidden"`: core.js «live
 * listener» counts only such a field as changed, so an invoice window that waits for the recognition
 * does not reload itself over a creditor just chosen.
 */
final class CreditorPicker
{
    public const ID = 'creditor-pick-find';

    public const PAGE_SIZE = 25;

    public const NS = 'Z77\\Module\\Creditor';

    /** The window was opened by the creditor invoice window; its field holds a creditor profile. */
    public const FOR_INVOICE = 'invoice';
    /** … by «Kreditor übernehmen …»; its field holds a contact, the adoption makes it a creditor. */
    public const FOR_ADOPT = 'adopt';

    /** The id of the form's own input per opener; `{id}-chosen` is the text beside it, `{id}-name` the name in it. */
    public const FIELDS = [self::FOR_INVOICE => 'ci-creditor', self::FOR_ADOPT => 'ca-contact'];

    public static function definition(): ListDefinition
    {
        return new ListDefinition(self::ID, [
            Column::slot('Übernehmen'),
            Column::search('f_name', 'Name', 'minmax(12rem, 2fr)', 'name', Parsers::text()),
            Column::search('f_city', 'Ort', 'minmax(7rem, 1fr)', 'city', Parsers::text(), priority: '2'),
            // UID stays on a narrow screen: it carries the mark «neu».
            Column::search('f_uid', 'UID', '10.75rem', 'uid', Parsers::text()),
            Column::search('f_iban', 'IBAN', 'minmax(17rem, 1fr)', 'iban', Parsers::text(), priority: '3'),
        ], 'name', self::PAGE_SIZE);
    }

    public static function search(ListState $state): CreditorPickSearch
    {
        return new CreditorPickSearch(
            $state->parsed('f_name'),
            $state->parsed('f_city'),
            $state->parsed('f_uid'),
            $state->parsed('f_iban'),
            $state->sort,
            $state->descending,
        );
    }

    /**
     * Whether $contact may be chosen — the rule of the list's WHERE, asked again for every id a form
     * sends back: an active creditor, or an active contact that is none yet.
     */
    public static function isChoosable(Contact $contact, ?CreditorProfile $profile): bool
    {
        return $profile !== null ? $profile->isActive() : $contact->isActive();
    }

    /**
     * The text beside the input as HTML — the form renders it, a choice answers it.
     *
     * @param string $for     {@see FOR_INVOICE} | {@see FOR_ADOPT}
     * @param string $value   what the form's input holds: a creditor profile id / a contact id, '' = none
     * @param string $pickUrl the mount's `creditor-pick` URL
     * @param string $back    where the window returns without the script (the form's own URL)
     * @param string $before  the creditor profile whose defaults may stand in the invoice window's
     *                        fields: a new choice replaces those, never what was typed
     *                        (`creditor-fill`); '' = none
     */
    public static function chosenHtml(UnifiedEntityManager $em, string $for, string $value, string $pickUrl, string $back, string $before = '', bool $missing = false, bool $invalid = false, bool $editable = true): string
    {
        /** @var CreditorProfileRepository $profiles */
        $profiles = $em->getRepository(CreditorProfile::class);
        $id       = ctype_digit($value) ? (int) $value : 0;
        if ($for === self::FOR_INVOICE) {
            $profile = $id > 0 ? $profiles->find($id) : null;
            $contact = $profile?->getContact();
        } else {
            $contact = $id > 0 ? $em->getRepository(Contact::class)->find($id) : null;
            $profile = $contact !== null ? $profiles->findByContact($contact) : null;
        }
        $note = match (true) {
            $contact === null                             => '',
            $profile === null                             => 'noch kein Kreditor',
            !$profile->isActive() || !$contact->isActive() => 'inaktiv',
            default                                       => '',
        };

        return (new TemplateRenderer(self::NS))->partial('Backend/CreditorPicker/_chosen', [
            'for'      => $for,
            'id'       => self::FIELDS[$for],
            'name'     => $contact?->displayName() ?? '',
            'note'     => $note,
            // The creditor whose defaults the fields may hold: the chosen one, after «entfernen» still the last one.
            'before'   => $before,
            'current'  => $for === self::FOR_INVOICE && $profile !== null ? (string) $profile->getId() : $before,
            'pickUrl'  => $pickUrl,
            'back'     => $back,
            'missing'  => $missing,
            'invalid'  => $invalid,
            'editable' => $editable,
        ]);
    }
}
