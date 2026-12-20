<?php

namespace Z77\Persistence\Doctrine\Repository;

use Doctrine\ORM\QueryBuilder;
use Z77\Shared\Listing\PostedJournalSearch;

/**
 * The pages of the tab «Verbuchte Journale» ({@see PostedJournalSearch}) — for the repository of a
 * posting protocol: an entity with `postedAt`, `postedBy`, `grossTotal`, its own document count and,
 * where the journal keeps it, `firstNumber` / `lastNumber`. Used by debtor's, creditor's and
 * receipt's `…JournalPostingRepository` on a {@see DoctrineRepository}. Doctrine-only (DQL).
 */
trait PostedJournalPages
{
    /** The entity's field with the number of documents the posting took («receiptCount»). */
    abstract protected function countField(): string;

    /**
     * One page of protocols in the asked order; the id decides within one value, in the same direction.
     *
     * @return list<object>
     */
    public function page(PostedJournalSearch $search, int $offset, int $limit): array
    {
        $dir    = $search->descending ? 'DESC' : 'ASC';
        $fields = match ($search->sort) {
            'by'      => ['postedBy', 'postedAt'],
            'count'   => [$this->countField()],
            'numbers' => ['firstNumber', 'lastNumber'],
            'total'   => ['grossTotal'],
            default   => ['postedAt'],
        };
        $query = $this->matching($search)->select('p');
        foreach ([...$fields, 'id'] as $field) {
            $query->addOrderBy('p.' . $field, $dir);
        }

        return array_values($query->setFirstResult(max(0, $offset))->setMaxResults(max(1, $limit))->getQuery()->getResult());
    }

    /** How many protocols match $search — the pager and the badge. */
    public function countMatching(PostedJournalSearch $search): int
    {
        return (int) $this->matching($search)->select('COUNT(p.id)')->getQuery()->getSingleScalarResult();
    }

    /** The criteria AND-ed, one bound value each; the day range compares the timestamp half-open. */
    private function matching(PostedJournalSearch $search): QueryBuilder
    {
        $query = $this->em()->createQueryBuilder()->from($this->class, 'p');
        if ($search->from !== null) {
            $query->andWhere('p.postedAt >= :from')->setParameter('from', $search->from . ' 00:00:00');
        }
        if ($search->to !== null) {
            $query->andWhere('p.postedAt < :to')->setParameter('to', (new \DateTimeImmutable($search->to))->modify('+1 day')->format('Y-m-d') . ' 00:00:00');
        }
        if ($search->by !== null && trim($search->by) !== '') {
            $query->andWhere("p.postedBy LIKE :by ESCAPE '!'")->setParameter('by', '%' . strtr(trim($search->by), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%');
        }
        if ($search->count !== null) {
            $query->andWhere('p.' . $this->countField() . ' = :count')->setParameter('count', $search->count);
        }
        if ($search->number !== null) {
            $query->andWhere(':number BETWEEN p.firstNumber AND p.lastNumber')->setParameter('number', $search->number);
        }
        if ($search->total !== null) {
            $query->andWhere('p.grossTotal = :total')->setParameter('total', $search->total);
        }

        return $query;
    }
}
