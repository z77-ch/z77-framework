<?php

namespace Z77\Module\Newsletter\Source;

use Z77\Core\DI;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Marketing\ContactAddresses;
use Z77\Module\Newsletter\Repositories\NewsletterSubscriberRepository;

/**
 * The ONE built-in source, «Marketing-Datensätze» (ADR-063 decision 13): every marketing record,
 * whatever it answered — {@see \Z77\Module\Newsletter\Mail\Exclusions} then leaves out, with the reason,
 * whom the newsletter's Art does not reach. The key stays `subscribers` so that stored newsletters keep
 * resolving. A new draft starts as «Werbung mit Einwilligung».
 *
 * Name, language and «Briefanrede» are the RECORD's, never the contact's. Reference '' — one record per
 * address. Placeholders beside the framework's `{name}`: `{briefanrede}` (the record's, else the greeting of
 * its language, «Guten Tag» — never empty) and `{vorname}` (may be empty: the send dialog warns).
 *
 * While module-contact is installed the list has two filters, «Rolle» and «Gruppe» (owner Q1), both at rest on
 * «Alle»: a record whose address is the marketing address of an ACTIVE contact they name
 * ({@see ContactAddresses::emailsOf()}). Without a filter a record counts whether a contact has its address
 * or not — a yes outlives its contact (owner Q6).
 */
final class SubscriberSource implements RecipientSource, ChecksParameters
{
    public const KEY = 'subscribers';

    private ?ContactAddresses $contacts = null;

    public function label(): string
    {
        return 'Marketing-Datensätze';
    }

    public function kind(): string
    {
        return self::MARKETING;
    }

    public function parameters(): array
    {
        return $this->contacts()?->filterFields() ?? [];
    }

    /** A stored role or group that does not exist any more blocks — it never widens the list to everyone. */
    public function problems(array $parameters, ?int $newsletterId): array
    {
        return $this->contacts()?->filterProblems($parameters) ?? [];
    }

    public function placeholders(): array
    {
        return [
            'vorname'     => 'Vorname im Marketing-Datensatz',
            'briefanrede' => 'Briefanrede im Marketing-Datensatz, sonst «Guten Tag»',
        ];
    }

    /**
     * @return iterable<RecipientCandidate>
     * @throws \RuntimeException the chosen role or group does not exist any more
     */
    public function recipients(array $parameters): iterable
    {
        $named = $this->contacts()?->emailsOf($parameters);
        /** @var NewsletterSubscriberRepository $records */
        $records = DI::getUnifiedEntityManager()->getRepository(NewsletterSubscriber::class);
        $default = DI::getI18n()->getDefaultLanguage();
        foreach ($records->allRows() as $row) {
            if ($named !== null && !isset($named[mb_strtolower($row['email'])])) {
                continue;
            }
            yield new RecipientCandidate(
                email: $row['email'],
                name: $row['name'],
                language: $row['language'],
                values: [
                    'vorname'     => $row['firstName'],
                    'briefanrede' => $row['letterSalutation'] !== '' ? $row['letterSalutation'] : ContactAddresses::greeting($row['language'] ?: $default),
                ],
            );
        }
    }

    /** The contacts behind the filters; null while module-contact is not installed and registered. */
    private function contacts(): ?ContactAddresses
    {
        return ContactAddresses::available() ? $this->contacts ??= new ContactAddresses() : null;
    }
}
