<?php

namespace Z77\Module\Receipt\Repositories;

use Z77\Persistence\Doctrine\Repository\DoctrineRepository;
use Z77\Persistence\Doctrine\Repository\PostedJournalPages;

/**
 * Convention repository for {@see \Z77\Module\Receipt\Entities\ReceiptJournalPosting} — the protocols of
 * «Journal verbuchen»: the tab «Verbuchte Journale» of the Belegjournal, searched, sorted and paged.
 * Doctrine-only.
 */
class ReceiptJournalPostingRepository extends DoctrineRepository
{
    use PostedJournalPages;

    protected function countField(): string
    {
        return 'receiptCount';
    }
}
