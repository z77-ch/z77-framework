<?php

namespace Z77\Module\Contact\Repositories;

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
     * `newsletter_consent_source` ('' = no consent) and `newsletter_consent_at` (`Y-m-d H:i:s`
     * or null), ordered by id. ONE query, no entity hydrated — a mailing reads thousands of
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
