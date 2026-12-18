<?php

namespace Z77\Module\Contact\Sections;

use Z77\Module\Contact\Entities\Contact;

/**
 * A SECTION another module adds to the contact dialog (ADR-063 decision 20): facts that module holds
 * about the contact, read-only, with an optional link into the module's own window. module-contact
 * names no module (Rule 9): the classes are declared under the config key `contactSections` and
 * collected by {@see ContactSections} — the pattern of `contactUsage`.
 *
 * ```php
 * // the contributing module's config: <module>Config.inc.php
 * 'contactSections' => [OwnContactSection::class],
 * ```
 *
 * Instantiated without arguments — a section reaches its services through DI. Asked only for a contact
 * that EXISTS, always with the STORED one (never a draft of typed values). What belongs to the
 * contact's own form — a switch, a field — is a role ({@see \Z77\Module\Contact\Roles\ContactRoleInterface}),
 * not a section. One that throws does not keep the contact from opening: its block says so.
 */
interface ContactSection
{
    /** The German title of the block: «Marketing». */
    public function label(): string;

    /** What the block shows for this contact. */
    public function state(Contact $contact): ContactSectionState;
}
