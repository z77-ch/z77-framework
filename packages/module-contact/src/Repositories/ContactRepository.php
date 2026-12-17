<?php

namespace Z77\Module\Contact\Repositories;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Z77\Module\Contact\Columns\ContactColumnInterface;
use Z77\Module\Contact\Entities\Contact;
use Z77\Module\Contact\Entities\ContactKind;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see Contact} (`…\Entities\Contact` →
 * `…\Repositories\ContactRepository`), extending the Doctrine base
 * (ADR-039 decision 6).
 *
 * The list screen's search is SQL on the driver's DBAL connection — a
 * documented Doctrine-only deviation from `RepositoryInterface` (decision 8):
 * `findBy()` cannot express LIKE, ORDER BY and LIMIT, and a contact table
 * grows past what hydrating everything would bear. The SQL selects ids only;
 * the entities come through `findBy(['id' => …])`, so hydration and the
 * Identity Map stay Doctrine's.
 */
class ContactRepository extends DoctrineRepository
{
    /** The LIKE escape character — explicit, so the query is safe under `NO_BACKSLASH_ESCAPES` as well. */
    private const LIKE_ESCAPE = '!';

    /**
     * Contacts whose company, name or e-mail contains $query (any order of
     * first and last name), sorted by the name the list shows (the company
     * of an organisation, the last name of a person) — or everything, sorted
     * the same way, when $query is empty. At most $limit rows. Doctrine-only
     * (decision 8). No index serves this ORDER BY (an expression) — the
     * limit keeps it cheap.
     *
     * @return list<Contact>
     */
    public function search(string $query, int $limit): array
    {
        [$where, $params] = $this->whereFor($query);
        $organisation = ContactKind::Organisation->value;
        $ids = $this->connection()->fetchFirstColumn(
            "SELECT id FROM contact {$where} ORDER BY IF(kind = '{$organisation}', company, last_name), last_name, first_name, id LIMIT " . max(1, $limit),
            $params
        );
        if ($ids === []) {
            return [];
        }

        $byId = [];
        foreach ($this->findBy(['id' => $ids]) as $contact) {
            $byId[$contact->getId()] = $contact;
        }

        // Back into the SQL order — findBy() returns rows in the database's order.
        return array_values(array_filter(array_map(static fn($id) => $byId[(int) $id] ?? null, $ids)));
    }

    /**
     * The contacts carrying exactly the name $name — the company, or the person's name in either
     * order — compared case-insensitively, $name trimmed with its runs of whitespace collapsed (the duplicate check
     * before a new contact is created, e.g. creditor's «Kreditor übernehmen …»). Not a «similar»
     * match: «Digitec  Galaxus AG» finds «digitec galaxus ag», never «Digitec AG». Active ones
     * only unless $activeOnly is false; ordered by id (the oldest first). Doctrine-only (decision 8).
     *
     * @return list<Contact>
     */
    public function findSameName(string $name, bool $activeOnly = true): array
    {
        $name = self::sameNameKey($name);
        if ($name === '') {
            return [];
        }
        $active = $activeOnly ? ' AND active = 1' : '';
        $ids    = $this->connection()->fetchFirstColumn(
            "SELECT id FROM contact WHERE (LOWER(TRIM(company)) = ? OR LOWER(TRIM(CONCAT(first_name, ' ', last_name))) = ? OR LOWER(TRIM(CONCAT(last_name, ' ', first_name))) = ?){$active} ORDER BY id LIMIT 20",
            [$name, $name, $name]
        );
        if ($ids === []) {
            return [];
        }
        // Compared again with the PHP key: a `_ci` collation would also equate «Müller» and «Muller».
        $found = array_filter($this->findBy(['id' => array_map('intval', $ids)]), static fn(Contact $c): bool => in_array($name, [
            self::sameNameKey($c->getCompany()), self::sameNameKey($c->getFirstName() . ' ' . $c->getLastName()), self::sameNameKey($c->getLastName() . ' ' . $c->getFirstName()),
        ], true));
        usort($found, static fn(Contact $a, Contact $b): int => $a->getId() <=> $b->getId());

        return array_values($found);
    }

    /** The name as {@see findSameName()} compares it: trimmed, inner whitespace collapsed, lower case. */
    public static function sameNameKey(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }

    /**
     * Every ACTIVE contact as a scalar row, for a mailing (newsletter-sources-bauplan.md stage 2):
     * `id` (int), `kind`, `company`, `first_name`, `last_name`, `language`, `email`,
     * the deprecated `newsletter_consent_source` ('' = none) and `newsletter_consent_at` (`Y-m-d H:i:s`
     * or null; {@see Contact}), ordered by id. ONE query, no entity hydrated — a mailing reads thousands of
     * contacts and needs none of them managed. Doctrine-only (decision 8).
     *
     * @return list<array{id: int, kind: string, company: string, first_name: string, last_name: string, language: string, email: string, newsletter_consent_source: string, newsletter_consent_at: ?string}>
     */
    public function activeMailRows(): array
    {
        return array_map(static fn(array $row): array => ['id' => (int) $row['id']] + $row, $this->connection()->fetchAllAssociative(
            'SELECT id, kind, company, first_name, last_name, language, email, newsletter_consent_source, newsletter_consent_at'
            . ' FROM contact WHERE active = 1 ORDER BY id'
        ));
    }

    /**
     * One page of the contact list (ui-patterns K1, the standard list): the contacts matching
     * $search, sorted by the shown name (the company of an organisation, the last name of a
     * person; ties by last name, first name, id) — or by a contributed column (owner 2026-12-09,
     * contacts without its value last, ties by the name ascending) — from $offset, at most $limit.
     * Doctrine-only (decision 8): SQL selecting ids, the entities through `findBy()`.
     *
     * @return list<Contact>
     */
    public function findBySearch(ContactSearch $search, int $offset, int $limit): array
    {
        [$where, $params, $types] = $this->searchWhere($search);
        if ($where === null) {
            return [];
        }
        $dir    = $search->descending ? 'DESC' : 'ASC';
        $org    = ContactKind::Organisation->value;
        $byName = "IF(c.kind = '{$org}', c.company, c.last_name) {$dir}, c.last_name {$dir}, c.first_name {$dir}";
        $column = $search->columns?->orderBy('c.id', $search->descending);
        $order  = $column !== null ? "{$column}, IF(c.kind = '{$org}', c.company, c.last_name), c.last_name, c.first_name" : $byName;
        $ids   = array_map('intval', $this->connection()->fetchFirstColumn(
            "SELECT c.id FROM contact c{$where} ORDER BY {$order}, c.id LIMIT ? OFFSET ?",
            array_merge($params, [max(1, $limit), max(0, $offset)]),
            array_merge($types, [ParameterType::INTEGER, ParameterType::INTEGER])
        ));
        if ($ids === []) {
            return [];
        }
        $byId = [];
        foreach ($this->findBy(['id' => $ids]) as $contact) {
            $byId[(int) $contact->getId()] = $contact;
        }

        // Back into the SQL order — findBy() returns rows in the database's order.
        return array_values(array_filter(array_map(static fn(int $id) => $byId[$id] ?? null, $ids)));
    }

    /**
     * The values of the contributed columns $columns (id → column, `Columns\ContactColumns`) for the
     * contacts $contactIds — the cells of one page: ONE query selecting every column's SQL expression
     * (no N+1). contact id → column id → text ('' where the contact has none); [] without a column
     * or a contact. Doctrine-only (SQL).
     *
     * @param array<string, ContactColumnInterface> $columns
     * @param list<int>                              $contactIds
     * @return array<int, array<string, string>>
     */
    public function columnValues(array $columns, array $contactIds): array
    {
        if ($columns === [] || $contactIds === []) {
            return [];
        }
        $select = $names = [];
        foreach (array_values(array_keys($columns)) as $i => $id) {
            $select[]        = $columns[$id]->expression('c.id') . " AS v{$i}";
            $names["v{$i}"] = $id;
        }
        $values = [];
        foreach ($this->connection()->fetchAllAssociative(
            'SELECT c.id, ' . implode(', ', $select) . ' FROM contact c WHERE c.id IN (?)',
            [array_values(array_map('intval', $contactIds))],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            foreach ($names as $alias => $id) {
                $values[(int) $row['id']][$id] = $row[$alias] === null ? '' : (string) $row[$alias];
            }
        }

        return $values;
    }

    /** How many contacts match $search — the list's pager and badge. Doctrine-only (SQL). */
    public function countBySearch(ContactSearch $search): int
    {
        [$where, $params, $types] = $this->searchWhere($search);

        return $where === null ? 0 : (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM contact c{$where}", $params, $types);
    }

    /**
     * The WHERE of {@see findBySearch()} / {@see countBySearch()}: the criteria AND-ed, one bound
     * value each; `LIKE … ESCAPE '!'` with the wildcards escaped (holds under
     * `NO_BACKSLASH_ESCAPES`, the contact.md rule). «Ort» matches the town or the zip of a MAIN
     * address — a contact may hold several, any one counts. The group filter keeps a member of ANY
     * of the given groups (EXISTS — a contact in two of them is still one row). A role or group
     * filter that names nothing at all (`onlyIds === []`, `groupIds === []`) answers null: nothing
     * matches, no query is needed.
     *
     * @return array{0: string|null, 1: list<mixed>, 2: list<ParameterType|ArrayParameterType>}
     */
    private function searchWhere(ContactSearch $search): array
    {
        if ($search->onlyIds === [] || $search->groupIds === []) {
            return [null, [], []];
        }
        $where  = [];
        $params = [];
        $types  = [];
        $like   = static fn(string $value): string => '%' . strtr($value, [self::LIKE_ESCAPE => self::LIKE_ESCAPE . self::LIKE_ESCAPE, '%' => self::LIKE_ESCAPE . '%', '_' => self::LIKE_ESCAPE . '_']) . '%';
        $match  = "LIKE ? ESCAPE '" . self::LIKE_ESCAPE . "'";
        $text   = static fn(?string $value): string => trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        if (($name = $text($search->name)) !== '') {
            $where[] = "(c.company {$match} OR c.last_name {$match} OR c.first_name {$match}"
                . " OR CONCAT(c.first_name, ' ', c.last_name) {$match} OR CONCAT(c.last_name, ' ', c.first_name) {$match})";
            array_push($params, ...array_fill(0, 5, $like($name)));
            array_push($types, ...array_fill(0, 5, ParameterType::STRING));
        }
        if (($city = $text($search->city)) !== '') {
            $where[] = "EXISTS (SELECT 1 FROM contact_address l JOIN address a ON a.id = l.address_id"
                . " WHERE l.contact_id = c.id AND l.type_code = ? AND (a.city {$match} OR a.zip {$match} OR CONCAT(a.zip, ' ', a.city) {$match}))";
            array_push($params, ContactSearch::MAIN_TYPE, ...array_fill(0, 3, $like($city)));
            array_push($types, ParameterType::STRING, ...array_fill(0, 3, ParameterType::STRING));
        }
        if (($email = $text($search->email)) !== '') {
            $where[]  = "c.email {$match}";
            $params[] = $like($email);
            $types[]  = ParameterType::STRING;
        }
        if (($phone = $text($search->phone)) !== '') {
            $where[]  = "c.phone {$match}";
            $params[] = $like($phone);
            $types[]  = ParameterType::STRING;
        }
        if ($search->active !== 'all') {
            $where[]  = 'c.active = ?';
            $params[] = $search->active === 'active' ? 1 : 0;
            $types[]  = ParameterType::INTEGER;
        }
        if ($search->onlyIds !== null) {
            $where[]  = 'c.id IN (?)';
            $params[] = array_values(array_map('intval', $search->onlyIds));
            $types[]  = ArrayParameterType::INTEGER;
        }
        if ($search->exceptIds !== []) {
            $where[]  = 'c.id NOT IN (?)';
            $params[] = array_values(array_map('intval', $search->exceptIds));
            $types[]  = ArrayParameterType::INTEGER;
        }
        if ($search->groupIds !== null) {
            $where[]  = 'EXISTS (SELECT 1 FROM contact_group_member m WHERE m.contact_id = c.id AND m.contact_group_id IN (?))';
            $params[] = array_values(array_map('intval', $search->groupIds));
            $types[]  = ArrayParameterType::INTEGER;
        }
        // The column «Gruppen»: a group the contact is DIRECTLY in, by its «Kürzel» — or, without one, its name (what the cell shows).
        if (($groups = $text($search->groups)) !== '') {
            $where[]  = "EXISTS (SELECT 1 FROM contact_group_member gm JOIN contact_group g ON g.id = gm.contact_group_id WHERE gm.contact_id = c.id AND COALESCE(g.code, g.name) {$match})";
            $params[] = $like($groups);
            $types[]  = ParameterType::STRING;
        }
        // The columns other modules contribute (Columns\ContactColumns) — their SQL over the contact's id.
        if ($search->columns !== null) {
            [$columnWhere, $columnParams, $columnTypes] = $search->columns->where('c.id');
            array_push($where, ...$columnWhere);
            array_push($params, ...$columnParams);
            array_push($types, ...$columnTypes);
        }

        return [$where === [] ? '' : ' WHERE ' . implode(' AND ', $where), $params, $types];
    }

    /** How many contacts match $query (all, when empty) — for «n of m» on the list. Doctrine-only. */
    public function countMatching(string $query): int
    {
        [$where, $params] = $this->whereFor($query);

        return (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM contact {$where}", $params);
    }

    /** @return array{0: string, 1: list<string>} WHERE clause (or '') and its parameters */
    private function whereFor(string $query): array
    {
        $query = trim(preg_replace('/\s+/u', ' ', $query) ?? '');
        if ($query === '') {
            return ['', []];
        }
        // `!`, `%` and `_` in the query are literal characters, not wildcards.
        $escaped = str_replace([self::LIKE_ESCAPE, '%', '_'], [self::LIKE_ESCAPE . self::LIKE_ESCAPE, self::LIKE_ESCAPE . '%', self::LIKE_ESCAPE . '_'], $query);
        $like    = '%' . $escaped . '%';
        $match   = "LIKE ? ESCAPE '" . self::LIKE_ESCAPE . "'";

        return [
            "WHERE company {$match} OR last_name {$match} OR first_name {$match} OR email {$match} "
            . "OR CONCAT(first_name, ' ', last_name) {$match} OR CONCAT(last_name, ' ', first_name) {$match}",
            [$like, $like, $like, $like, $like, $like],
        ];
    }
}
