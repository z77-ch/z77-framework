<?php

namespace Z77\Module\Newsletter\Usage;

use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Contact\Usage\ContactUsageInterface;
use Z77\Module\Newsletter\Entities\NewsletterExclusion;
use Z77\Module\Newsletter\Entities\NewsletterRecipient;
use Z77\Module\Newsletter\Repositories\NewsletterExclusionRepository;
use Z77\Module\Newsletter\Repositories\NewsletterRecipientRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The newsletter's answer when a contact is to be DELETED (module-contact's `contactUsage`, owner
 * decision 2026-12-09): a send NEVER blocks — the frozen recipient rows keep their own copy of
 * e-mail, name, language and values and only lose the link (`contact:<id>`, written by the source «Kontakte»
 * until ADR-063 or by a project's source → `deleted:<row id>`,
 * {@see NewsletterRecipientRepository::unlinkReference()}); a draft's manual exclusions of the
 * contact go ({@see NewsletterExclusionRepository::removeByReference()}). The suppression list is
 * keyed by the e-mail and NOT touched: an unsubscribed or blocked address stays blocked — the
 * person's own wish. Registered in `newsletterConfig` → `contactUsage`; read only where
 * module-contact is installed (newsletter only SUGGESTS it).
 */
final class NewsletterContactUsage implements ContactUsageInterface
{
    private const REFERENCE = 'contact:';

    public function blockers(UnifiedEntityManager $em, int $contactId): array
    {
        return [];
    }

    public function release(UnifiedEntityManager $em, Contact $contact): void
    {
        $reference = self::REFERENCE . (int) $contact->getId();
        /** @var NewsletterRecipientRepository $recipients */
        $recipients = $em->getRepository(NewsletterRecipient::class);
        /** @var NewsletterExclusionRepository $exclusions */
        $exclusions = $em->getRepository(NewsletterExclusion::class);
        $recipients->unlinkReference($reference);
        $exclusions->removeByReference($reference);
    }
}
