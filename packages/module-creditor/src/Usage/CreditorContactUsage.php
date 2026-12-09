<?php

namespace Z77\Module\Creditor\Usage;

use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Contact\Services\ContactInUseException;
use Z77\Module\Contact\Usage\ContactUsageInterface;
use Z77\Module\Creditor\Entities\CreditorProfile;
use Z77\Module\Creditor\Repositories\CreditorProfileRepository;
use Z77\Module\Creditor\Services\CreditorProfileService;
use Z77\Module\Creditor\Services\CreditorRefusedException;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * Creditor's answer when a contact is to be DELETED (module-contact's `contactUsage`, owner decision
 * 2026-12-09): a contact whose creditor profile is named by an invoice of the creditor journal — any
 * state — stays («Hat Kreditorenrechnungen»). Without one, the profile goes with it, with its IBANs
 * and what it learned, through {@see CreditorProfileService::delete()} (the role «Kreditor» off:
 * the profile row locked, the invoices counted again). Registered in `creditorConfig` →
 * `contactUsage`.
 */
final class CreditorContactUsage implements ContactUsageInterface
{
    public const REASON = 'Hat Kreditorenrechnungen';

    public function blockers(UnifiedEntityManager $em, int $contactId): array
    {
        $profile = $this->profiles($em)->findByContact($contactId);
        if ($profile === null) {
            return [];
        }

        return (new CreditorProfileService($em))->invoiceCount((int) $profile->getId()) > 0 ? [self::REASON] : [];
    }

    public function release(UnifiedEntityManager $em, Contact $contact): void
    {
        $profile = $this->profiles($em)->findByContact($contact);
        if ($profile === null) {
            return;
        }
        try {
            (new CreditorProfileService($em))->delete($profile);
        } catch (CreditorRefusedException $e) {
            if ($e->reason !== CreditorRefusedException::IN_USE) {
                throw $e;
            }
            throw new ContactInUseException($contact->displayName(), [self::REASON], $e);
        }
    }

    private function profiles(UnifiedEntityManager $em): CreditorProfileRepository
    {
        return $em->getRepository(CreditorProfile::class);
    }
}
