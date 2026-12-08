<?php
namespace Z77\Module\Backend\Ui\Controllers\Contact;

use Z77\Module\Backend\Ui\Controllers\BackendAbstractController,
    Z77\Module\Contact\Ui\ContactGroupControllerTrait;

/**
 * Backend mount of the contact-group fragment (contact-groups-bauplan.md §6.2, ADR-018 pattern):
 * logic and templates live in `module-contact` ({@see ContactGroupControllerTrait}); this host
 * mounts them under the backend route + auth + shell (group `contact`, ADMIN). Layout pinned via
 * `Ui/Config/Contact/contactGroupControllerConfig.inc.php`.
 *
 * URL: /backend/contact/contact-group/list (Stammdaten › Kontakte › Kontaktgruppen).
 */
class ContactGroupController extends BackendAbstractController
{
    use ContactGroupControllerTrait;
}
