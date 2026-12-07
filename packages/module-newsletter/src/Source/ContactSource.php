<?php

namespace Z77\Module\Newsletter\Source;

use Z77\Core\DI;
use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Contact\Entities\ContactAddress;
use Z77\Module\Contact\Repositories\ContactAddressRepository;
use Z77\Module\Contact\Repositories\ContactRepository;
use Z77\Module\Contact\Roles\ContactRoleInterface;
use Z77\Module\Contact\Roles\ContactRoles;
use Z77\Module\Contact\Roles\ListsContacts;
use Z77\Shared\Mail\LetterSalutation;

/**
 * The built-in source `contacts` («Kontakte», newsletter-sources-bauplan.md stage 3): every ACTIVE
 * contact of module-contact — optional ({@see OptionalSource}: skipped when module-contact is not
 * installed and registered; this file loads without it).
 *
 *   - **Rolle** (the one parameter): «Alle Kontakte», or the holders of ONE role another module
 *     registers under `contactRoles` whose class implements `ListsContacts` («Debitor»,
 *     «Kreditor»). A role without that interface is not offered. Inactive contacts never.
 *   - **Address**, the first that has an e-mail: a link of type `newsletter` → a link of type
 *     `main` (each the first in link order that has one) → `contact.email` (mail.md / contact.md).
 *     None → the contact stays in the list, excluded «keine E-Mail-Adresse».
 *   - **Basis** per contact, independent of the role filter: a newsletter consent recorded on the
 *     contact → `opt_in`; else holding any role whose `provesCustomer()` is true → `customer`
 *     (owner Q2: an active debtor OR creditor profile); else `none`.
 *   - **Values:** `{name}` = the chosen address's first name + name, else the person's first + last
 *     name, else the company; `{vorname}` = the address's first name, else the contact's;
 *     `{briefanrede}` = `LetterSalutation::resolve()` with the chosen address's fields — with
 *     `contact.email` as the fallback the first main address's, else the greeting alone. Language =
 *     the contact's. Reference `contact:<id>`.
 *   - **One mail per address (R5):** contacts sharing one e-mail address (a company and its contact
 *     person) are ONE candidate — the strongest basis (`opt_in` > `customer` > `none`), then the
 *     lowest contact id. The others are left out, not listed.
 *
 * `kind()` = marketing: a new draft starts as «Werbung mit Einwilligung», the safe side (§8).
 * Cost: 2 queries + at most 1 per listing role (only a role that proves a customer or is the
 * filter is asked), for any number of contacts — scalar rows, no entity hydrated.
 */
final class ContactSource implements RecipientSource, OptionalSource
{
    public const KEY = 'contacts';

    /** The parameter «Rolle» and its value «Alle Kontakte» — a role registered as `all` is shadowed by it. */
    public const ROLE = 'role';
    public const ALL  = 'all';

    /** The source's own reason for a contact without any e-mail address. */
    public const NO_EMAIL = 'keine E-Mail-Adresse';

    /** The address types read, in the order of the chain (codes of module-contact's seed). */
    private const NEWSLETTER = 'newsletter';
    private const MAIN       = 'main';

    /** R5: which candidate wins an address shared by several contacts. */
    private const RANK = [RecipientCandidate::BASIS_NONE => 0, RecipientCandidate::BASIS_CUSTOMER => 1, RecipientCandidate::BASIS_OPT_IN => 2];

    /** @var array<string, ListsContacts&ContactRoleInterface>|null role key => role, built on first use */
    private ?array $roles = null;

    public static function available(): bool
    {
        return interface_exists(ListsContacts::class) && DI::getModuleManager()->getModuleConfig('contact') !== null;
    }

    public function label(): string
    {
        return 'Kontakte';
    }

    public function kind(): string
    {
        return self::MARKETING;
    }

    public function parameters(): array
    {
        $options = [self::ALL => 'Alle Kontakte'];
        foreach ($this->roles() as $key => $role) {
            $options[$key] = $role->label();
        }

        return [
            ['key' => self::ROLE, 'kind' => 'select', 'label' => 'Rolle', 'options' => $options, 'default' => self::ALL, 'required' => true],
        ];
    }

    public function placeholders(): array
    {
        return [
            'vorname'     => 'Vorname (der Newsletter- oder Hauptadresse, sonst des Kontakts)',
            'briefanrede' => 'Briefanrede der Adresse, sonst «Guten Tag» mit Anrede und Name',
        ];
    }

    /**
     * @return iterable<RecipientCandidate>
     * @throws \RuntimeException the chosen role is not registered (any more)
     */
    public function recipients(array $parameters): iterable
    {
        $roleKey = (string) ($parameters[self::ROLE] ?? self::ALL);
        $roles   = $this->roles();
        if ($roleKey !== self::ALL && !isset($roles[$roleKey])) {
            throw new \RuntimeException("Die Rolle «{$roleKey}» gibt es nicht (mehr) — bitte eine andere wählen.");
        }

        $customers = [];     // contact id => true: holds a role that proves a customer relationship
        $holders   = null;   // contact id => true: holds the chosen role; null = every contact
        foreach ($roles as $key => $role) {
            $proves = $role->provesCustomer();
            if (!$proves && $key !== $roleKey) {
                continue;   // asked for nothing: no query
            }
            $ids = array_fill_keys($role->contactIds(), true);
            if ($proves) {
                $customers += $ids;
            }
            if ($key === $roleKey) {
                $holders = $ids;
            }
        }

        $em = DI::getUnifiedEntityManager();
        /** @var ContactRepository $contacts */
        $contacts = $em->getRepository(Contact::class);
        /** @var ContactAddressRepository $addresses */
        $addresses = $em->getRepository(ContactAddress::class);
        $links     = $addresses->mailRowsByType([self::NEWSLETTER, self::MAIN]);

        $byId    = [];   // contact id => candidate, the order of the list
        $byEmail = [];   // lower-cased e-mail => contact id of the candidate kept (R5)
        foreach ($contacts->activeMailRows() as $contact) {
            $id = $contact['id'];
            if ($holders !== null && !isset($holders[$id])) {
                continue;
            }
            $basis = trim((string) $contact['newsletter_consent_source']) !== '' ? RecipientCandidate::BASIS_OPT_IN
                : (isset($customers[$id]) ? RecipientCandidate::BASIS_CUSTOMER : RecipientCandidate::BASIS_NONE);
            $candidate = $this->candidate($contact, $links[$id] ?? [], $basis);
            if ($candidate->email === '') {
                $byId[$id] = $candidate;
                continue;
            }
            $key  = mb_strtolower($candidate->email);
            $kept = $byEmail[$key] ?? null;
            if ($kept !== null) {
                if (self::RANK[$basis] <= self::RANK[(string) $byId[$kept]->basis]) {
                    continue;   // the kept one is as strong (and has the lower id) — R5
                }
                unset($byId[$kept]);
            }
            $byId[$id]     = $candidate;
            $byEmail[$key] = $id;
        }
        ksort($byId);

        yield from array_values($byId);
    }

    /**
     * One contact as a candidate: the address chain, the name, the two placeholders.
     *
     * @param array<string, mixed>       $contact a row of `ContactRepository::activeMailRows()`
     * @param list<array<string, mixed>> $links   its `newsletter` / `main` links in link order
     */
    private function candidate(array $contact, array $links, string $basis): RecipientCandidate
    {
        $chosen = self::firstWithEmail($links, self::NEWSLETTER) ?? self::firstWithEmail($links, self::MAIN);
        $email  = $chosen !== null ? trim((string) $chosen['email']) : trim((string) $contact['email']);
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

        return new RecipientCandidate(
            email: $email,
            name: $name,
            language: $language,
            reference: 'contact:' . $contact['id'],
            values: [
                'vorname'     => $firstName !== '' ? $firstName : trim((string) $contact['first_name']),
                'briefanrede' => $greets !== null
                    ? LetterSalutation::resolve((string) $greets['letter_salutation'], (string) $greets['salutation'], (string) $greets['title'], (string) $greets['name'], $language)
                    : LetterSalutation::resolve('', '', '', '', $language),
            ],
            excludedReason: $email === '' ? self::NO_EMAIL : null,
            basis: $basis,
        );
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

    /**
     * The registered roles that can list their holders, in registration order.
     *
     * @return array<string, ListsContacts&ContactRoleInterface>
     */
    private function roles(): array
    {
        if ($this->roles === null) {
            $this->roles = [];
            foreach (ContactRoles::fromModules(DI::getModuleManager())->all() as $key => $role) {
                if ($role instanceof ListsContacts && $key !== self::ALL) {
                    $this->roles[$key] = $role;
                }
            }
        }

        return $this->roles;
    }
}
