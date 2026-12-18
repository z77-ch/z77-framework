<?php

namespace Z77\Module\Newsletter\Marketing;

use Z77\Core\DI;
use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Contact\Sections\ContactSection;
use Z77\Module\Contact\Sections\ContactSectionState;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Repositories\NewsletterSubscriberRepository;
use Z77\Module\Newsletter\Ui\Subscribers\SubscriberListing;
use Z77\Module\Newsletter\Ui\Subscribers\SubscribersLayout;

/**
 * The section «Marketing» of the contact dialog (ADR-063 decisions 19 and 20, marketing-record-bauplan
 * stage 7; board `MarketingKontakt`, owner 2026-12-17): the marketing record of the contact's marketing
 * address — the address, the answer with its origin and time in the words of Newsletter ›
 * Marketing-Datensätze, and «Bearbeiten» into the record's window. Read-only: the answer belongs to the
 * person, not to the contact.
 *
 *   - it reconciles before it shows, so a contact created a moment ago has its record. A provider that
 *     throws does not hide the record: the last state is shown and said to be one;
 *   - no e-mail → «Keine E-Mail-Adresse.»; an address without a record (an inactive contact that never
 *     answered: the unanswered record goes with it) → «Kein Marketing-Datensatz.»;
 *   - several contacts share one record: «Gilt auch für: …» names the other ACTIVE ones;
 *   - a changed address shows the record of the NEW address; that a yes stayed at the old one is said in
 *     the help only (owner Q7, B4);
 *   - the link is offered to a user whose role may open the window; the server of the window decides.
 *
 * Registered in `newsletterConfig` → `contactSections`; read only where module-contact is installed.
 */
final class ContactMarketingSection implements ContactSection
{
    private const NO_EMAIL   = 'Keine E-Mail-Adresse.';
    private const NO_RECORD  = 'Kein Marketing-Datensatz.';
    private const LAST_STATE = 'Abgleich mit den Kontakten fehlgeschlagen — letzter Stand.';
    private const NOT_READ   = 'Abgleich mit den Kontakten fehlgeschlagen.';

    /** How many other contacts «Gilt auch für» names. */
    private const NAMED = 5;

    public function label(): string
    {
        return 'Marketing';
    }

    public function state(Contact $contact): ContactSectionState
    {
        $current = true;
        try {
            MarketingRecords::create()->reconcile();
        } catch (\Throwable $e) {
            error_log('ContactMarketingSection: not reconciled — ' . $e::class . ': ' . $e->getMessage());
            $current = false;
        }
        ['email' => $email, 'others' => $others] = ContactAddresses::shared($contact);
        if ($email === '') {
            return new ContactSectionState([self::NO_EMAIL]);
        }
        /** @var NewsletterSubscriberRepository $records */
        $records = DI::getUnifiedEntityManager()->getRepository(NewsletterSubscriber::class);
        $record  = $records->recordOf($email);
        if ($record === null) {
            return new ContactSectionState([$current ? self::NO_RECORD : self::NOT_READ]);
        }

        $badges = [SubscriberListing::ANSWER_LABELS[$record['answer']] => substr(SubscriberListing::ANSWER_BADGES[$record['answer']], strlen('badge--'))];
        if ($record['undeliverable']) {
            $badges['unzustellbar'] = 'danger';
        }

        return new ContactSectionState(
            rows: array_values(array_filter([
                implode(' · ', array_filter([$record['origin'], (string) $record['at']?->format('d.m.Y H:i')])),
                self::alsoFor($others),
                $current ? '' : self::LAST_STATE,
            ])),
            title: $record['email'],
            badges: $badges,
            windowUrl: self::mayOpen() ? SubscribersLayout::BASE . '/edit?id=' . $record['id'] . '&contact=' . (int) $contact->getId() : '',
            windowLabel: 'Marketing-Datensatz «' . $record['email'] . '» bearbeiten',
        );
    }

    /** @param list<int> $ids the other contacts with the address */
    private static function alsoFor(array $ids): string
    {
        if ($ids === []) {
            return '';
        }
        $contacts = DI::getUnifiedEntityManager()->getRepository(Contact::class);
        $names    = [];
        foreach (array_slice($ids, 0, self::NAMED) as $id) {
            $names[] = (string) $contacts->find($id)?->displayName();
        }
        $more = count($ids) - count($names);

        return 'Gilt auch für: ' . implode(', ', array_filter($names)) . ($more > 0 ? " und {$more} weitere" : '');
    }

    private static function mayOpen(): bool
    {
        $auth = DI::getAuthService();

        return $auth->canReach($auth->getCurrentUser(), 'backend', 'newsletter', 'newsletter-subscribers', 'edit');
    }
}
