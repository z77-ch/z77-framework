<?php

namespace Z77\Module\Creditor\Repositories;

use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\Query;
use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Contact\Entities\ContactKind;
use Z77\Module\Contact\Repositories\ContactSearch;
use Z77\Module\Creditor\Entities\CreditorProfile;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see CreditorProfile}. Doctrine-only seams (ADR-039 decision 8): the
 * list search in SQL (thousands of contacts), the search of the window «Kreditor wählen», the row
 * lock of the optimistic write, the ids of the active creditors (the role as a list).
 */
class CreditorProfileRepository extends DoctrineRepository
{
    /** The profile of one contact, or null — the unique index makes this a single row. */
    public function findByContact(Contact|int $contact): ?CreditorProfile
    {
        $id = $contact instanceof Contact ? $contact->getId() : $contact;
        if ($id === null || $id <= 0) {
            return null;
        }

        return $this->findOneBy(['contact' => $id]);
    }

    /** The profile carrying this UID (canonical form), or null. */
    public function findByUid(string $uid): ?CreditorProfile
    {
        return $uid === '' ? null : $this->findOneBy(['uid' => $uid]);
    }

    /**
     * The contacts with an ACTIVE creditor profile, ascending — the role «Kreditor» as a list
     * (`CreditorContactRole::contactIds()`, contact.md `ListsContacts`). ONE query. Doctrine-only (SQL).
     *
     * @return list<int>
     */
    public function activeContactIds(): array
    {
        return array_map('intval', $this->connection()->fetchFirstColumn(
            'SELECT contact_id FROM creditor_profile WHERE active = 1 ORDER BY contact_id'
        ));
    }

    /**
     * One page of the creditor list: the profiles matching every criterion of $search, contact
     * fetch-joined, in the SQL order. Doctrine-only (SQL + DQL).
     *
     * @return list<CreditorProfile>
     */
    public function search(CreditorSearch $search, int $offset, int $limit): array
    {
        [$where, $params, $types] = $this->searchWhere($search);
        $dir   = $search->descending ? 'DESC' : 'ASC';
        $order = "IF(c.kind = '" . ContactKind::Organisation->value . "', c.company, c.last_name) {$dir}, c.last_name {$dir}, c.first_name {$dir}, p.id";
        $ids   = array_map('intval', $this->connection()->fetchFirstColumn(
            "SELECT p.id FROM creditor_profile p JOIN contact c ON c.id = p.contact_id{$where} ORDER BY {$order} LIMIT ? OFFSET ?",
            array_merge($params, [max(1, $limit), max(0, $offset)]),
            array_merge($types, [ParameterType::INTEGER, ParameterType::INTEGER])
        ));
        if ($ids === []) {
            return [];
        }
        $byId = [];
        foreach ($this->em()->createQueryBuilder()->select('p', 'c')->from(CreditorProfile::class, 'p')->join('p.contact', 'c')
                     ->where('p.id IN (:ids)')->setParameter('ids', $ids)->getQuery()->getResult() as $profile) {
            $byId[(int) $profile->getId()] = $profile;
        }

        return array_values(array_filter(array_map(static fn(int $id) => $byId[$id] ?? null, $ids)));
    }

    /** How many profiles match $search — the list's pager and badge. SQL. */
    public function countSearch(CreditorSearch $search): int
    {
        [$where, $params, $types] = $this->searchWhere($search);

        return (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM creditor_profile p JOIN contact c ON c.id = p.contact_id{$where}", $params, $types);
    }

    /**
     * One page of the window «Kreditor wählen» (owner 2026-12-20): the ACTIVE creditors and the
     * active contacts that are no creditor yet, each with its profile or null — the rule of
     * {@see \Z77\Module\Creditor\Ui\CreditorPicker::isChoosable()}, change both together. Searched and
     * sorted in the database; who has no town, UID or IBAN stands last either way, the name decides
     * within one value. Doctrine-only (SQL).
     *
     * @return list<array{contact: Contact, profile: ?CreditorProfile}>
     */
    public function searchChoosable(CreditorPickSearch $search, int $offset, int $limit): array
    {
        [$where, $params, $types] = $this->choosableWhere($search);
        $dir   = $search->descending ? 'DESC' : 'ASC';
        $name  = static fn(string $dir): string => "IF(c.kind = '" . ContactKind::Organisation->value . "', c.company, c.last_name) {$dir}, c.last_name {$dir}, c.first_name {$dir}, c.id";
        $order = match ($search->sort) {
            'city'  => "COALESCE(sa.city, '') = '', sa.city {$dir}, sa.zip {$dir}, " . $name('ASC'),
            'uid'   => "p.uid IS NULL, p.uid {$dir}, " . $name('ASC'),
            'iban'  => "si.iban IS NULL, si.iban {$dir}, " . $name('ASC'),
            default => $name($dir),
        };
        // Sorted by what the row SHOWS: the main address, else the first (`CreditorPicker::cities()`);
        // the first IBAN in the order they were added.
        $join = match ($search->sort) {
            'city'  => " LEFT JOIN contact_address sl ON sl.id = (SELECT l.id FROM contact_address l WHERE l.contact_id = c.id"
                . " ORDER BY l.type_code = '" . ContactSearch::MAIN_TYPE . "' DESC, l.id LIMIT 1) LEFT JOIN address sa ON sa.id = sl.address_id",
            'iban'  => ' LEFT JOIN creditor_iban si ON si.id = (SELECT MIN(f.id) FROM creditor_iban f WHERE f.creditor_profile_id = p.id)',
            default => '',
        };
        $ids = array_map('intval', $this->connection()->fetchFirstColumn(
            "SELECT c.id FROM contact c LEFT JOIN creditor_profile p ON p.contact_id = c.id{$join}{$where} ORDER BY {$order} LIMIT ? OFFSET ?",
            array_merge($params, [max(1, $limit), max(0, $offset)]),
            array_merge($types, [ParameterType::INTEGER, ParameterType::INTEGER])
        ));
        if ($ids === []) {
            return [];
        }
        $contacts = [];
        foreach ($this->em()->getRepository(Contact::class)->findBy(['id' => $ids]) as $contact) {
            $contacts[(int) $contact->getId()] = $contact;
        }
        $profiles = [];
        foreach ($this->findBy(['contact' => $ids]) as $profile) {
            $profiles[(int) $profile->getContact()?->getId()] = $profile;
        }
        $rows = [];
        foreach ($ids as $id) {   // the SQL order — findBy() answers in the database's
            if (isset($contacts[$id])) {
                $rows[] = ['contact' => $contacts[$id], 'profile' => $profiles[$id] ?? null];
            }
        }

        return $rows;
    }

    /** How many contacts match $search — the pager and the count of «Kreditor wählen». Doctrine-only (SQL). */
    public function countChoosable(CreditorPickSearch $search): int
    {
        [$where, $params, $types] = $this->choosableWhere($search);

        return (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM contact c LEFT JOIN creditor_profile p ON p.contact_id = c.id{$where}", $params, $types);
    }

    /**
     * Locks the profile row until the caller's commit and answers its version, or null when it is
     * gone. Inside an open unit of work only. Doctrine-only (SQL).
     *
     * @throws \LogicException outside an open unit of work
     */
    public function lockVersion(int $id): ?int
    {
        if (!$this->connection()->isTransactionActive()) {
            throw new \LogicException('lockVersion() needs an open unit of work — the row lock holds until commit');
        }
        $version = $this->connection()->fetchOne('SELECT version FROM creditor_profile WHERE id = ? FOR UPDATE', [$id], [ParameterType::INTEGER]);

        return $version === false ? null : (int) $version;
    }

    /** The profile REFRESHED from the database (`HINT_REFRESH`) — call it after {@see lockVersion()}. */
    public function refreshed(int $id): ?CreditorProfile
    {
        return $this->em()->createQueryBuilder()
            ->select('p')
            ->from(CreditorProfile::class, 'p')
            ->where('p.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
    }

    /**
     * The WHERE of {@see search()} / {@see countSearch()}: the criteria AND-ed, one bound value each;
     * `LIKE … ESCAPE '!'` with the wildcards escaped (holds under `NO_BACKSLASH_ESCAPES`, the
     * contact.md rule).
     *
     * @return array{0: string, 1: list<mixed>, 2: list<ParameterType>}
     */
    private function searchWhere(CreditorSearch $search): array
    {
        $where  = [];
        $params = [];
        $types  = [];
        if ($search->name !== null && trim($search->name) !== '') {
            $where[] = "(c.company LIKE ? ESCAPE '!' OR c.last_name LIKE ? ESCAPE '!' OR c.first_name LIKE ? ESCAPE '!'"
                . " OR CONCAT(c.first_name, ' ', c.last_name) LIKE ? ESCAPE '!')";
            array_push($params, ...array_fill(0, 4, self::like(trim($search->name))));
            array_push($types, ...array_fill(0, 4, ParameterType::STRING));
        }
        self::identityWhere($search->uid, $search->iban, $where, $params, $types);
        if ($search->active !== 'all') {
            $where[] = 'p.active = ' . ($search->active === 'active' ? '1' : '0');
        }

        return [$where === [] ? '' : ' WHERE ' . implode(' AND ', $where), $params, $types];
    }

    /**
     * The WHERE of {@see searchChoosable()} / {@see countChoosable()}: who may be chosen, then the
     * criteria AND-ed — as {@see searchWhere()}.
     *
     * @return array{0: string, 1: list<mixed>, 2: list<ParameterType>}
     */
    private function choosableWhere(CreditorPickSearch $search): array
    {
        $where  = ['(p.active = 1 OR (p.id IS NULL AND c.active = 1))'];
        $params = [];
        $types  = [];
        if ($search->name !== null) {
            $where[] = "(c.company LIKE ? ESCAPE '!' OR c.last_name LIKE ? ESCAPE '!' OR c.first_name LIKE ? ESCAPE '!'"
                . " OR CONCAT(c.first_name, ' ', c.last_name) LIKE ? ESCAPE '!' OR CONCAT(c.last_name, ' ', c.first_name) LIKE ? ESCAPE '!')";
            array_push($params, ...array_fill(0, 5, self::like($search->name)));
            array_push($types, ...array_fill(0, 5, ParameterType::STRING));
        }
        if ($search->city !== null) {
            $where[]  = "EXISTS (SELECT 1 FROM contact_address ca JOIN address a ON a.id = ca.address_id WHERE ca.contact_id = c.id AND CONCAT(a.zip, ' ', a.city) LIKE ? ESCAPE '!')";
            $params[] = self::like($search->city);
            $types[]  = ParameterType::STRING;
        }
        self::identityWhere($search->uid, $search->iban, $where, $params, $types);

        return [' WHERE ' . implode(' AND ', $where), $params, $types];
    }

    /**
     * The criteria UID and IBAN of both searches: part of the UID as typed, part of one of the IBANs
     * with the spaces ignored.
     *
     * @param list<string> $where
     * @param list<mixed> $params
     * @param list<ParameterType> $types
     */
    private static function identityWhere(?string $uid, ?string $iban, array &$where, array &$params, array &$types): void
    {
        if ($uid !== null && trim($uid) !== '') {
            $where[]  = "p.uid LIKE ? ESCAPE '!'";
            $params[] = self::like(mb_strtoupper(trim($uid)));
            $types[]  = ParameterType::STRING;
        }
        $iban = $iban === null ? '' : (string) preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($iban));
        if ($iban !== '') {
            $where[]  = "EXISTS (SELECT 1 FROM creditor_iban i WHERE i.creditor_profile_id = p.id AND i.iban LIKE ? ESCAPE '!')";
            $params[] = self::like($iban);
            $types[]  = ParameterType::STRING;
        }
    }

    /** $value as a LIKE pattern «contains», its wildcards escaped with `!`. */
    private static function like(string $value): string
    {
        return '%' . strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }
}
