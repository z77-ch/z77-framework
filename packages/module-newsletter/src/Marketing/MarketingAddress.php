<?php

namespace Z77\Module\Newsletter\Marketing;

/**
 * One e-mail address an {@see AddressProvider} lists, with what its marketing record starts with
 * (ADR-063 decision 5). Copied ONCE, when the record is created; afterwards the record is its own
 * data. Longer values are cut to the record's columns.
 */
final readonly class MarketingAddress
{
    /**
     * @param string $email            any case — the record stores it lower-cased
     * @param string $name             the full name ({name})
     * @param string $firstName        the first name alone ({vorname})
     * @param string $language         '' = the installation's default
     * @param string $letterSalutation the «Briefanrede» ({briefanrede}); '' = the greeting of the language alone
     * @param string $consentSource    for {@see ContactAddresses} only: where a consent recorded on the CONTACT
     *                                 (until marketing-record-bauplan.md stage 6) came from; '' = none. A record
     *                                 that was never asked takes it over, {@see MarketingRecords::reconcile()}.
     *                                 Goes with the contact's columns in 3.0 (Q10)
     * @param \DateTimeImmutable|null $consentAt its time; without one nothing is taken over
     */
    public function __construct(
        public string $email,
        public string $name = '',
        public string $firstName = '',
        public string $language = '',
        public string $letterSalutation = '',
        public string $consentSource = '',
        public ?\DateTimeImmutable $consentAt = null,
    ) {
    }
}
