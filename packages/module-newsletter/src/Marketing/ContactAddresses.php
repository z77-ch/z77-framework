<?php

namespace Z77\Module\Newsletter\Marketing;

use Z77\Core\DI;
use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Contact\Entities\ContactAddress;
use Z77\Module\Contact\Entities\ContactGroup;
use Z77\Module\Contact\Repositories\ContactAddressRepository;
use Z77\Module\Contact\Repositories\ContactGroupRepository;
use Z77\Module\Contact\Repositories\ContactRepository;
use Z77\Module\Contact\Roles\ContactRoleInterface;
use Z77\Module\Contact\Roles\ContactRoles;
use Z77\Module\Contact\Roles\ListsContacts;
use Z77\Module\Contact\Services\ContactGroupTree;
use Z77\Module\Newsletter\Entities\NewsletterSubscriber;
use Z77\Module\Newsletter\Source\OptionalSource;
use Z77\Module\Newsletter\Ui\Subscribers\SubscriberImport;
use Z77\Shared\Mail\LetterSalutation;

/**
 * The built-in address provider `contacts` (ADR-063 decision 7): the MARKETING ADDRESS of every
 * ACTIVE contact of module-contact, in contact-id order — so of two contacts with one address the
 * lowest id names the record. A contact without an e-mail address, or with one the outbox would not
 * take, is left out. Optional ({@see OptionalSource}): skipped while module-contact is not
 * installed and registered; this file loads without it. {@see of()} is the ONE reading of a contact for
 * the newsletter: 2 queries for any number of contacts, no entity hydrated.
 *
 * It also knows the contacts behind the two FILTERS of the list «Marketing-Datensätze»
 * ({@see \Z77\Module\Newsletter\Source\SubscriberSource}, owner Q1; newsletter-sources-bauplan stage 3,
 * contact-groups-bauplan.md §7) — {@see filterFields()}, {@see filterProblems()}, {@see emailsOf()}:
 *
 *   - **Rolle** (`role`): the holders of ONE role another module registers under `contactRoles` whose class
 *     implements `ListsContacts` («Debitor», «Kreditor»); a role without that interface is not offered;
 *   - **Gruppe** (`group`): ONE contact group, labelled with its path in tree order («Kunden › Schweiz ›
 *     Deutsch»), its sub-groups included; drawn as the shared tree picker (`nodes`, 2026-12-20). Offered whenever module-contact has groups — ALSO with an empty
 *     tree: `BlockSchemaValidator::normalize()` keeps only the schema's keys, so a field that vanished with the
 *     last group would silently turn a draft for «Kunden» into one for everyone;
 *   - both: the contact is a holder AND a member. A stored role or group that no longer exists is REFUSED,
 *     never widened to «Alle».
 *
 * Roles and tree are read once per instance.
 */
final class ContactAddresses implements AddressProvider, OptionalSource
{
    public const KEY = 'contacts';

    /** The address types read, in the order of the chain (codes of module-contact's seed). */
    private const NEWSLETTER = 'newsletter';
    private const MAIN       = 'main';

    /** The filters' parameter keys, and the value «Alle» of both — a role registered as `all` is shadowed by it. */
    public const ROLE  = 'role';
    public const GROUP = 'group';
    public const ALL   = 'all';

    /** The refusal of a stored group that was deleted (or never was one). */
    public const GROUP_GONE = 'Die gewählte Gruppe gibt es nicht mehr — bitte eine andere wählen.';

    /** @var array<string, ListsContacts&ContactRoleInterface>|null role key => role, built on first use */
    private ?array $roles = null;

    /** The contact-group tree, read on first use. */
    private ?ContactGroupTree $tree = null;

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
                : new MarketingAddress($address->email, $address->name, $address->firstName, $address->language, '', $address->consentSource, $address->consentAt);
        }
    }

    // ── the filters of the list «Marketing-Datensätze» ───────────────────

    /** @return list<array<string, mixed>> the parameter fields «Rolle» and «Gruppe», each at rest on «Alle» */
    public function filterFields(): array
    {
        $roles = [self::ALL => 'Alle'];
        foreach ($this->roles() as $key => $role) {
            $roles[$key] = $role->label();
        }
        $fields = [
            ['key' => self::ROLE, 'kind' => 'select', 'label' => 'Rolle', 'options' => $roles, 'default' => self::ALL, 'required' => true],
        ];
        if (self::groupsSupported()) {
            $groups = [self::ALL => 'Alle'];
            $nodes  = [];
            $tree   = $this->tree();
            foreach ($tree->rows() as $row) {
                $id          = (int) $row['group']->getId();
                $groups[$id] = $tree->path($id);
                $nodes[]     = ['id' => $id, 'parent' => $row['group']->getParentId(), 'name' => $row['group']->getName()];
            }
            $fields[] = ['key' => self::GROUP, 'kind' => 'select', 'label' => 'Gruppe', 'options' => $groups, 'nodes' => $nodes, 'default' => self::ALL, 'required' => true];
        }

        return $fields;
    }

    /**
     * Why the stored filters cannot be read.
     *
     * @param array<string, mixed> $parameters
     * @return list<string> German; [] = they can
     */
    public function filterProblems(array $parameters): array
    {
        $role     = (string) ($parameters[self::ROLE] ?? self::ALL);
        $group    = (string) ($parameters[self::GROUP] ?? self::ALL);
        $problems = [];
        if ($role !== self::ALL && !isset($this->roles()[$role])) {
            $problems[] = "Die Rolle «{$role}» gibt es nicht (mehr) — bitte eine andere wählen.";
        }
        if ($group !== self::ALL && $this->groupId($group) === null) {
            $problems[] = self::GROUP_GONE;
        }

        return $problems;
    }

    /**
     * The marketing addresses of the ACTIVE contacts the filters name — an address that several contacts share
     * counts as soon as one of them is named.
     *
     * @param array<string, mixed> $parameters
     * @return array<string, true>|null lower-cased e-mail => true; null = no filter set
     * @throws \RuntimeException {@see filterProblems()}
     */
    public function emailsOf(array $parameters): ?array
    {
        $role  = (string) ($parameters[self::ROLE] ?? self::ALL);
        $group = (string) ($parameters[self::GROUP] ?? self::ALL);
        if ($role === self::ALL && $group === self::ALL) {
            return null;
        }
        if (($problems = $this->filterProblems($parameters)) !== []) {
            throw new \RuntimeException(implode(' ', $problems));
        }
        $wanted = [];   // each filter set: contact id => true
        if ($role !== self::ALL) {
            $wanted[] = array_fill_keys($this->roles()[$role]->contactIds(), true);
        }
        if ($group !== self::ALL) {
            /** @var ContactGroupRepository $groups */
            $groups   = DI::getUnifiedEntityManager()->getRepository(ContactGroup::class);
            $wanted[] = array_fill_keys($groups->contactIdsIn($this->tree()->subtreeIds((int) $this->groupId($group))), true);
        }
        /** @var ContactRepository $contacts */
        $contacts = DI::getUnifiedEntityManager()->getRepository(Contact::class);
        $links    = self::links();
        $emails   = [];
        foreach ($contacts->activeMailRows() as $contact) {
            foreach ($wanted as $ids) {
                if (!isset($ids[$contact['id']])) {
                    continue 2;
                }
            }
            $email = mb_strtolower(self::of($contact, $links[$contact['id']] ?? [])->email);
            if ($email !== '') {
                $emails[$email] = true;
            }
        }

        return $emails;
    }

    /**
     * Whether module-contact has contact groups AND the read asked here (a composer `suggest` — an older
     * module-contact has neither; this file loads without them).
     */
    private static function groupsSupported(): bool
    {
        return class_exists(ContactGroup::class) && method_exists(ContactGroupRepository::class, 'contactIdsIn');
    }

    /** The group a stored value names, or null: not a group id, no groups support, deleted. */
    private function groupId(string $value): ?int
    {
        if (!self::groupsSupported() || preg_match('/^[1-9][0-9]*$/', $value) !== 1) {
            return null;
        }

        return $this->tree()->find((int) $value) !== null ? (int) $value : null;
    }

    private function tree(): ContactGroupTree
    {
        if ($this->tree === null) {
            /** @var ContactGroupRepository $groups */
            $groups     = DI::getUnifiedEntityManager()->getRepository(ContactGroup::class);
            $this->tree = $groups->tree();
        }

        return $this->tree;
    }

    /** @return array<string, ListsContacts&ContactRoleInterface> the registered roles that can list their holders, in registration order */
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

    // ── one contact ──────────────────────────────────────────────────────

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
     * the contact's language. With it the consent once recorded on the contact (deprecated,
     * {@see MarketingAddress}).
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
            email: self::emailOf($contact, $links),
            name: $name,
            firstName: $firstName !== '' ? $firstName : trim((string) $contact['first_name']),
            language: $language,
            letterSalutation: $letter === self::greeting($language) ? '' : $letter,
            consentSource: trim((string) ($contact['newsletter_consent_source'] ?? '')),
            consentAt: ($contact['newsletter_consent_at'] ?? null) !== null ? new \DateTimeImmutable((string) $contact['newsletter_consent_at']) : null,
        );
    }

    /**
     * The marketing address of ONE contact, active or not, and who shares it — for the contact dialog
     * ({@see ContactMarketingSection}). 2 queries, like {@see addresses()}.
     *
     * @return array{email: string, others: list<int>} the address lower-cased, '' = none; the ids of the other
     *                                                 ACTIVE contacts whose marketing address it is, too
     */
    public static function shared(Contact $contact): array
    {
        $links  = self::links();
        $own    = (int) $contact->getId();
        $email  = mb_strtolower(self::emailOf(['email' => $contact->getEmail()], $links[$own] ?? []));
        $others = [];
        if ($email !== '') {
            /** @var ContactRepository $contacts */
            $contacts = DI::getUnifiedEntityManager()->getRepository(Contact::class);
            foreach ($contacts->activeMailRows() as $row) {
                if ($row['id'] !== $own && mb_strtolower(self::emailOf($row, $links[$row['id']] ?? [])) === $email) {
                    $others[] = $row['id'];
                }
            }
        }

        return ['email' => $email, 'others' => $others];
    }

    /**
     * The chain alone, the rule of {@see of()}.
     *
     * @param array<string, mixed>       $contact
     * @param list<array<string, mixed>> $links
     */
    private static function emailOf(array $contact, array $links): string
    {
        $chosen = self::firstWithEmail($links, self::NEWSLETTER) ?? self::firstWithEmail($links, self::MAIN);

        return trim((string) ($chosen ?? $contact)['email']);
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
