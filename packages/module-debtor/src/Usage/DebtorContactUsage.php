<?php

namespace Z77\Module\Debtor\Usage;

use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Contact\Services\ContactInUseException;
use Z77\Module\Contact\Usage\ContactUsageInterface;
use Z77\Module\Debtor\Entities\DebtorProfile;
use Z77\Module\Debtor\Entities\Invoice;
use Z77\Module\Debtor\Repositories\DebtorProfileRepository;
use Z77\Module\Debtor\Repositories\InvoiceRepository;
use Z77\Module\Debtor\Services\DebtorProfileInUseException;
use Z77\Module\Debtor\Services\DebtorProfileService;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * Debtor's answer when a contact is to be DELETED (module-contact's `contactUsage`, owner decision
 * 2026-12-09): a contact with a document — an invoice or a credit note, any state, a draft included;
 * payments and dunning notices hang on documents — stays («Hat Rechnungen»). Without one, its debtor
 * profile goes with it through {@see DebtorProfileService::delete()} (the role «Debitor» off: the
 * profile row locked, the documents counted again under the lock; the customer number is not given
 * back). Registered in `debtorConfig` → `contactUsage`.
 */
final class DebtorContactUsage implements ContactUsageInterface
{
    public const REASON = 'Hat Rechnungen';

    public function blockers(UnifiedEntityManager $em, int $contactId): array
    {
        /** @var InvoiceRepository $invoices */
        $invoices = $em->getRepository(Invoice::class);

        return $invoices->countForContact($contactId) > 0 ? [self::REASON] : [];
    }

    public function release(UnifiedEntityManager $em, Contact $contact): void
    {
        /** @var DebtorProfileRepository $profiles */
        $profiles = $em->getRepository(DebtorProfile::class);
        $profile  = $profiles->findByContact($contact);
        if ($profile === null) {
            return;
        }
        try {
            (new DebtorProfileService($em))->delete($profile);
        } catch (DebtorProfileInUseException $e) {
            throw new ContactInUseException($contact->displayName(), [self::REASON], $e);
        }
    }
}
