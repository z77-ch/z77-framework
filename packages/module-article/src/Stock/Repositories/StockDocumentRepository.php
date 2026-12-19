<?php

namespace Z77\Module\Article\Stock\Repositories;

use Z77\Module\Article\Stock\Entities\StockDocument;
use Z77\Module\Article\Stock\Entities\StockMovement;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Reads of the manual stock documents (`stock_document`, p7b-stock-plan.md §4.1). A document's
 * lines are its movements; both queries are Doctrine-only (DQL), like every report.
 */
class StockDocumentRepository extends DoctrineRepository
{
    /**
     * The lines of one document in the order they were booked, the articles loaded with them.
     *
     * @return list<StockMovement>
     */
    public function movementsOf(int $documentId): array
    {
        return $this->em()->createQueryBuilder()
            ->select('m', 'v', 'p')
            ->from(StockMovement::class, 'm')
            ->join('m.variant', 'v')
            ->join('v.product', 'p')
            ->where('m.sourceType = :type')
            ->andWhere('m.sourceRef = :ref')
            ->orderBy('m.id', 'ASC')
            ->setParameter('type', StockDocument::SOURCE_TYPE)
            ->setParameter('ref', (string) $documentId)
            ->getQuery()
            ->getResult();
    }

    /** The counter document of $documentId; null = it stands. */
    public function reversalOf(int $documentId): ?StockDocument
    {
        return $this->em()->createQueryBuilder()
            ->select('d')
            ->from(StockDocument::class, 'd')
            ->where('d.reverses = :id')
            ->setParameter('id', $documentId)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
