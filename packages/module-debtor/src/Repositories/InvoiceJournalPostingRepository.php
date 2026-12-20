<?php

namespace Z77\Module\Debtor\Repositories;

use Z77\Persistence\Doctrine\Repository\DoctrineRepository;
use Z77\Persistence\Doctrine\Repository\PostedJournalPages;

/**
 * Convention repository for {@see \Z77\Module\Debtor\Entities\InvoiceJournalPosting} — the protocols of
 * «Journal verbuchen» (ADR-054 decision 6): the tab «Verbuchte Journale» of the Faktura-Journal,
 * searched, sorted and paged. Doctrine-only.
 */
class InvoiceJournalPostingRepository extends DoctrineRepository
{
    use PostedJournalPages;

    protected function countField(): string
    {
        return 'documentCount';
    }
}
