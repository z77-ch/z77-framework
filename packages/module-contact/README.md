# z77/module-contact

Contacts for the z77 business modules: one **contact** — person or organisation — with **any
number of typed addresses** (main, invoice, delivery, …). There is no separate «order customer» or
«debtor customer»: every module references the contact by id, takes the address it needs by its
type, and stores a snapshot of it on its document — a later change here never alters an issued
document. This module knows no other module; others contribute **roles** to a contact (e.g.
module-debtor's «Debitor», module-creditor's «Kreditor») through a registry.

Developed in the [z77-ch/z77-framework](https://github.com/z77-ch/z77-framework) monorepo
(`packages/module-contact`); published on Packagist since 2.0.0:
`composer require z77/module-contact`. MIT licence.

## What it does

- **Entities** (Doctrine, tables `contact`, `address`, `contact_address`): `Contact` (kind,
  company, first / last name, language, e-mail, phone, active; the two newsletter consent columns are
  deprecated until 3.0 — the answer stands on the marketing record of `z77/module-newsletter`), `Address` (salutation, title,
  first name, name, address row, street, house number, zip, city, country, e-mail, phone,
  «Briefanrede» — the greeting of a mail to this address), `ContactAddress` (the typed link with
  an optional title; two links may share one address row).
- **Address types** (`Entities\AddressType`, file master data
  `data/framework/contact/address_types.json`, seeded once: Hauptadresse `main`,
  Rechnungsadresse `invoice`, Lieferadresse `delivery`, Regionaladresse `regional`, Newsletter
  `newsletter`), referenced by code, deactivated and never deleted (ADR-043 decision 19).
- **Write side** (`Services\ContactService`): `save()` a new contact with its addresses in one
  flush, `update()` / `setActive()`, `addAddress()`, `saveAddress()`, `removeAddress()`. Every
  write is validated BEFORE a managed entity is touched (ADR-039 decision 9), so an import or a
  shop checkout is bound to the same rules as the backend. `delete()` removes a contact that no
  document references (with its addresses, group memberships and the other modules' own rows, in
  one unit of work); a contact with documents is refused and deactivated instead.
- **Contact-usage registry** (`Usage\ContactUsages`): a module that references contacts registers
  `contactUsage` → classes implementing `Usage\ContactUsageInterface` — `blockers()` (its
  documents, as German reasons) and `release()` (its own non-document rows, inside the delete).
- **Contact-section registry** (`Sections\ContactSections`): a module that has facts about a contact registers
  `contactSections` → classes implementing `Sections\ContactSection` — `label()` and `state()` (a title, badges,
  lines, the address of the module's own window). The contact dialog shows them read-only, in the look of its address
  cards; the module's window calls `ContactSections::refresh()` in its answer to show the new state. A section that throws never
  keeps the contact from opening.
- **Validation** (`Validators\*`): the name part the kind requires (organisation → company,
  person → last name), ISO language and country, zip four digits for CH, deliverable e-mail.
- **Building blocks for other modules**: `Ui\ContactForm` and the partials `_contactFields`,
  `_addressFields`, `_address` (the «new contact» form another module embeds — e.g. debtor's
  «+ Kontakt»), and the **contact-role registry** (`Roles\ContactRoles`, config key
  `contactRoles` → a class implementing `Roles\ContactRoleInterface`; optionally
  `Roles\ListsContacts` — the role's holders in one query).
- **Read API for a mailing**: `ContactRepository::activeMailRows()`,
  `ContactAddressRepository::mailRowsByType()` — scalar rows, one query each.
- **Contact groups** (tables `contact_group`, `contact_group_member`; since 2026-12-07): a free
  tree of groups the operator defines («Kunden › Schweiz › Deutsch»); a contact is in none, one
  or several. `Services\ContactGroupService` is the one write path (`create()`, `update()` —
  rename and move —, `delete()` — refused with sub-groups, removes the memberships —,
  `setGroups()` for a contact); `ContactGroupRepository::tree()` / `memberTotals()` (distinct
  contacts incl. sub-groups) / `groupIdsOf()` / `contactIdsIn()` (the distinct contacts of a set of
  groups — the newsletter's filter «Gruppe» passes a subtree). Screens: Stammdaten › Kontakte ›
  Kontaktgruppen, «Gruppen» in the contact dialog, the group filter of the contact list.

```php
$service = new ContactService(DI::getUnifiedEntityManager());

$contact = new Contact(['kind' => 'organisation', 'company' => 'Muster AG', 'language' => 'de', 'email' => 'info@example.ch']);
$contact->addAddress(new ContactAddress($contact, 'main',    new Address(['name' => 'Muster AG', 'street' => 'Bahnhofstrasse', 'house_no' => '1', 'zip' => '8001', 'city' => 'Zürich', 'country' => 'CH'])));
$contact->addAddress(new ContactAddress($contact, 'invoice', new Address(['name' => 'Muster AG', 'address_row' => 'Buchhaltung', 'street' => 'Postfach', 'zip' => '8021', 'city' => 'Zürich', 'country' => 'CH', 'email' => 'buchhaltung@example.ch'])));
$service->save($contact);   // one flush: contact, two addresses, two typed links

$service->update($contact, ['phone' => '+41 44 123 45 67']);   // validated on a draft, then applied
AddressTypes::from($em)->labelOf('invoice');                   // «Rechnungsadresse»
```

## Requirements

PHP 8.4, `z77/kernel`, `z77/persistence-doctrine`.

## Enabling it in a project

1. Require the package (`composer require z77/module-contact`); `composer install` / `update` adds the navigation entries of
   `data/framework/routing/navigation.d/module-contact.json` and the installer seeds
   `address_types.json` once (an existing installation does not receive a later seed change —
   add a new type in the backend).
2. Register the namespace in the project's `composer.json` `autoload.psr-4`:
   `"Z77\\Module\\Contact\\": ["override/z77/module/contact/src/"]`
   — an unregistered package is installed but not a module, and `z77-db` does not see its
   migrations ([Switch the modules on](https://github.com/z77-ch/z77-framework/blob/main/docs/01-handbook/business-suite-setup.md#2-switch-the-modules-on)).
3. Apply the migrations (`res/migrations`, namespace `Z77\Module\Contact\Migrations`):
   `php vendor/bin/z77-db migrate`.
4. Optional: the list size `contactListLimit` (default 200) in the project's copy of
   `contactConfig.inc.php`.

## Backend screens

Mounted by `z77/module-backend` (`src/Ui/Controllers/Contact/`); the forms are modal dialogs, the
help sits in the toolbar of each list:

| Menu | URL | What |
|---|---|---|
| Kontakte | `/backend/contact/contact/list` | search, «+ Kontakt», the active switch, ⋮ → edit, add / edit / remove an address; the roles other modules register |
| Stammdaten › Kontakte › Adresstypen | `/backend/contact/address-type/list` | the address types: label, active switch, usage count |

## Not built yet

- Paging the contact list (it shows the first `contactListLimit` matches and says how many match).
- Importing a later address-type seed into an existing installation (ADR-032 import for
  `AddressType`).
- A delete of an address type — deliberately never: it is deactivated. Anonymising a contact
  WITH documents (CONTACT-ERASURE-001 part 2) — built when a deletion request arrives.

## Documentation

- Topic: [`docs/topics/contact.md`](https://github.com/z77-ch/z77-framework/blob/main/docs/topics/contact.md) — model, rules, known issues,
  pending.
- Decisions: ADR-039 (Doctrine driver), ADR-040 (business module cut), ADR-043 decision 19 (file
  master data referenced by code).
- Harness: `tests/module-contact.php` (runs against a throwaway MariaDB schema).

## License

MIT — see [`LICENSE`](LICENSE). Author: Peter Ruepp, [z77.ch](https://z77.ch).
