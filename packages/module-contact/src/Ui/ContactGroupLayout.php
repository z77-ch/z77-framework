<?php
namespace Z77\Module\Contact\Ui;

/**
 * Layout config for a host that mounts the contact-group fragment (ADR-018, the
 * {@see AddressTypeLayout} shape): the host's `Ui/Config/{Group}/contactGroupControllerConfig.inc.php`
 * delegates here (one line) and pins the page body to the fragment's `listAction` template in
 * `module-contact`. {@see BASE} is the URL root of the backend mount, {@see REGION} the fetch region
 * of the tree that every write reloads (contact-groups-bauplan.md §6.2).
 */
final class ContactGroupLayout
{
    /** Namespace that owns the fragment's templates. */
    public const NS = 'Z77\\Module\\Contact';

    /** URL root of the backend mount (Stammdaten › Kontakte › Kontaktgruppen). */
    public const BASE = '/backend/contact/contact-group';

    /** The fetch region of the tree — reloaded after every write (a new or moved group changes more than its row). */
    public const REGION = 'contact-group-list';

    /** @return array<string, mixed> */
    public static function config(): array
    {
        return [
            'levelElements' => [
                'body' => [
                    'main' => [[
                        'nameSpace' => self::NS,
                        'path'      => 'Backend/ContactGroupController',
                        'name'      => 'listAction',
                    ]],
                ],
            ],
        ];
    }
}
