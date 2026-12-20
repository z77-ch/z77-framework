<?php

namespace Z77\Module\Creditor\Repositories;

use Z77\Persistence\Doctrine\Repository\DoctrineRepository;
use Z77\Persistence\Doctrine\Repository\PostedJournalPages;

/**
 * Convention repository for {@see \Z77\Module\Creditor\Entities\CreditorJournalPosting} — the protocols of the
 * tab «Verbuchte Journale» of the Kreditorenjournal, searched, sorted and paged. Doctrine-only.
 */
class CreditorJournalPostingRepository extends DoctrineRepository
{
    use PostedJournalPages;

    protected function countField(): string
    {
        return 'invoiceCount';
    }
}
