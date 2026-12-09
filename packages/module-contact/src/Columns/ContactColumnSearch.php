<?php

namespace Z77\Module\Contact\Columns;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;

/**
 * What a list asks the database for about its CONTRIBUTED contact columns ({@see ContactColumns}):
 * the searched values (id → parsed value) and the sort, when the list is sorted by one. Built by
 * {@see ContactColumns::search()}; carried by the list's own search object (`ContactSearch`,
 * module-order's `OrderSearch`) to its repository, which adds {@see where()} to its WHERE and
 * {@see orderBy()} in front of its ORDER BY — over the SQL that names the contact's id in its query.
 * Plain data plus the SQL the columns give; every value bound.
 */
final class ContactColumnSearch
{
    /**
     * @param array<string, ContactColumnInterface> $columns id → column (every registered one)
     * @param array<string, mixed>                  $values  id → the parsed search value
     * @param string|null                           $sort    the id the list is sorted by, null = none of these
     */
    public function __construct(
        private readonly array $columns = [],
        public readonly array $values = [],
        public readonly ?string $sort = null,
    ) {
        foreach (array_keys($values) as $id) {
            if (!isset($columns[$id])) {
                throw new \InvalidArgumentException("No contact column '{$id}' to search");
            }
        }
        if ($sort !== null && !isset($columns[$sort])) {
            throw new \InvalidArgumentException("No contact column '{$sort}' to sort by");
        }
    }

    /** Whether $sort is the sort key of a contributed column — the list's search object accepts it then. */
    public function sorts(string $sort): bool
    {
        return isset($this->columns[$sort]);
    }

    /**
     * The conditions of the searched columns over $contactId (the SQL naming the contact's id, `c.id`),
     * to be AND-ed with the list's own.
     *
     * @return array{0: list<string>, 1: list<mixed>, 2: list<ParameterType|ArrayParameterType>}
     */
    public function where(string $contactId): array
    {
        $where = $params = $types = [];
        foreach ($this->values as $id => $value) {
            [$sql, $p, $t] = $this->columns[$id]->condition($this->columns[$id]->expression($contactId), $value);
            $where[] = '(' . $sql . ')';
            array_push($params, ...$p);
            array_push($types, ...$t);
        }

        return [$where, $params, $types];
    }

    /**
     * The ORDER BY of the sorted column over $contactId — the contacts without a value LAST in either
     * direction — or null when the list is not sorted by a contributed column. $descending picks the
     * direction; the caller appends its own tie-breakers.
     */
    public function orderBy(string $contactId, bool $descending): ?string
    {
        if ($this->sort === null) {
            return null;
        }
        $expression = $this->columns[$this->sort]->expression($contactId);

        return "{$expression} IS NULL, {$expression} " . ($descending ? 'DESC' : 'ASC');
    }
}
