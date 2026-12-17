<?php

namespace Z77\Module\Newsletter\Marketing;

use Z77\Core\DI;
use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Contact\Entities\ContactAddress;
use Z77\Module\Contact\Repositories\ContactAddressRepository;
use Z77\Module\Contact\Repositories\ContactRepository;
use Z77\Module\Contact\Roles\ListsContacts;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Source\OptionalSource;
use Z77\Module\Newsletter\Ui\Subscribers\SubscriberImport;
use Z77\Shared\Mail\LetterSalutation;

/**
 * The built-in address provider `contacts` (ADR-063 decision 7): the MARKETING ADDRESS of every
 * ACTIVE contact of module-contact, in contact-id order — so of two contacts with one address the
 * lowest id names the record. A contact without an e-mail address, or with one the outbox would not
 * take, is left out. Optional like the source «Kontakte»: skipped while module-contact is not
 * installed and registered; this file loads without it.
 *
 * {@see of()} is the ONE reading of a contact for the newsletter — the source «Kontakte»
 * ({@see \Z77\Module\Newsletter\Source\ContactSource}) uses it too. 2 queries for any number of
 * contacts, no entity hydrated.
 */
final class ContactAddresses implements AddressProvider, OptionalSource
{
    public const KEY = 'contacts';

    /** The address types read, in the order of the chain (codes of module-contact's seed). */
    private const NEWSLETTER = 'newsletter';
    private const MAIN       = 'main';

    public static function available(): bool
    {
        return interface_exists(ListsContacts::class) && DI::getModuleManager()->getModuleConfig('contact') !== null;
    }

    /** @return iterable<MarketingAddress> */
    public function addresses(): iterable
    {
        $links = self::links();
        /** @var ContactRepository $contacts */
        $contacts = DI::getUnifiedEntityManager()->getRepository(Contact::class);
        foreach ($contacts->activeMailRows() as $contact) {
            $address = self::of($contact, $links[$contact['id']] ?? []);
            if (!SubscriberImport::isEmail($address->email)) {
                continue;
            }
            // A composed greeting longer than the column: the language's greeting, not a cut name.
            yield mb_strlen($address->letterSalutation) <= NewsletterSubscriber::LETTER_LENGTH ? $address
                : new MarketingAddress($address->email, $address->name, $address->firstName, $address->language);
        }
    }

    /** @return array<int, list<array<string, mixed>>> contact id => its links of the chain's two types, in link order */
    public static function links(): array
    {
        /** @var ContactAddressRepository $addresses */
        $addresses = DI::getUnifiedEntityManager()->getRepository(ContactAddress::class);

        return $addresses->mailRowsByType([self::NEWSLETTER, self::MAIN]);
    }

    /**
     * One contact's marketing address: the first link of type `newsletter` with an e-mail → the first
     * of type `main` with one → `contact.email`; '' = the contact has none. Name = the chosen
     * address's first name + name, else the person's, else the company; first name = the address's,
     * else the contact's; Briefanrede = `LetterSalutation::resolve()` with the chosen address's
     * fields — with `contact.email` the first main address's —, '' when that is only the greeting of
     * the contact's language.
     *
     * @param array<string, mixed>       $contact a row of `ContactRepository::activeMailRows()`
     * @param list<array<string, mixed>> $links   its rows of {@see links()}
     */
    public static function of(array $contact, array $links): MarketingAddress
    {
        $chosen = self::firstWithEmail($links, self::NEWSLETTER) ?? self::firstWithEmail($links, self::MAIN);
        // The address that greets: the chosen one; with contact.email the first main address, if any.
        $greets = $chosen;
        if ($chosen === null) {
            foreach ($links as $link) {
                if ($link['type_code'] === self::MAIN) {
                    $greets = $link;
                    break;
                }
            }
        }
        $language = (string) $contact['language'];
        $name     = $chosen !== null ? self::join((string) $chosen['first_name'], (string) $chosen['name']) : '';
        if ($name === '') {
            $name = self::join((string) $contact['first_name'], (string) $contact['last_name']);
        }
        if ($name === '') {
            $name = trim((string) $contact['company']);
        }
        $firstName = $chosen !== null ? trim((string) $chosen['first_name']) : '';
        $letter    = $greets !== null
            ? LetterSalutation::resolve((string) $greets['letter_salutation'], (string) $greets['salutation'], (string) $greets['title'], (string) $greets['name'], $language)
            : '';

        return new MarketingAddress(
            email: $chosen !== null ? trim((string) $chosen['email']) : trim((string) $contact['email']),
            name: $name,
            firstName: $firstName !== '' ? $firstName : trim((string) $contact['first_name']),
            language: $language,
            letterSalutation: $letter === self::greeting($language) ? '' : $letter,
        );
    }

    /** The greeting of a language alone («Guten Tag») — what an empty Briefanrede stands for. */
    public static function greeting(string $language): string
    {
        return LetterSalutation::resolve('', '', '', '', $language);
    }

    /** @param list<array<string, mixed>> $links @return array<string, mixed>|null the first link of $type with an e-mail */
    private static function firstWithEmail(array $links, string $type): ?array
    {
        foreach ($links as $link) {
            if ($link['type_code'] === $type && trim((string) $link['email']) !== '') {
                return $link;
            }
        }

        return null;
    }

    private static function join(string $first, string $last): string
    {
        return trim(trim($first) . ' ' . trim($last));
    }
}
