<?php

namespace Z77\Module\Contact\Usage;

use Z77\Module\Contact\Entities\Contact;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The port by which a module tells whether a contact may be DELETED and what of its own goes with
 * it (owner decision 2026-12-09, contact.md CONTACT-ERASURE-001 part 1): a contact that nothing
 * documentary references is deleted; one with documents stays (deactivate it). module-contact names
 * no module (Rule 9): the classes are declared under the config key `contactUsage` and collected by
 * {@see ContactUsages} — the pattern of financial's `RequiredAccounts`.
 *
 * ```php
 * // the owning module's config: <module>Config.inc.php
 * 'contactUsage' => [OwnContactUsage::class],
 * ```
 *
 * Instantiated without arguments; the EntityManager is handed in.
 *
 *   - {@see blockers()} — the DOCUMENTS of the module that reference the contact (an invoice, an
 *     order, a creditor invoice — any state, a draft included), as the German reason the refusal
 *     names: «Hat Rechnungen». [] = nothing documentary. Master data, role profiles without
 *     documents and copies a module keeps of its own (a newsletter's frozen recipient row) are NOT
 *     blockers. Lock-free reads; MUST NOT write.
 *   - {@see release()} — called INSIDE the contact's deletion unit of work, after every provider
 *     answered no blocker: remove or unlink the module's OWN rows that point at the contact (an
 *     empty role profile with its children, a reference string) so the contact row can go. Writes
 *     through the EntityManager handed in (a nested `run()` joins the open unit of work). When it
 *     finds a document after all (a race), it MUST throw
 *     {@see \Z77\Module\Contact\Services\ContactInUseException} with its reason — the whole
 *     deletion rolls back.
 */
interface ContactUsageInterface
{
    /** @return list<string> the German reasons the refusal names («Hat Rechnungen»); [] when no document references the contact */
    public function blockers(UnifiedEntityManager $em, int $contactId): array;

    /** Removes or unlinks the module's own non-document rows of $contact — inside the deletion's unit of work. */
    public function release(UnifiedEntityManager $em, Contact $contact): void;
}
