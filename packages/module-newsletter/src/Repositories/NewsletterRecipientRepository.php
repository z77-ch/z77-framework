<?php

namespace Z77\Module\Newsletter\Repositories;

use Z77\Module\Newsletter\Entities\NewsletterRecipient;
use Z77\Module\Newsletter\RecipientView;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see NewsletterRecipient}. Its deviation: the TEST rows of the test
 * mail (state `test`) are never part of a newsletter's recipient list — {@see ofNewsletter()} and
 * {@see countOf()} skip them, so nothing that counts, freezes, queues or lists recipients sees a
 * test row; only {@see testRow()} finds one. Doctrine-only.
 */
class NewsletterRecipientRepository extends DoctrineRepository
{
    /** @return list<NewsletterRecipient> the recipient rows of a newsletter, test rows left out, in id order */
    public function ofNewsletter(int $newsletterId): array
    {
        return array_values(array_filter(
            $this->findBy(['newsletterId' => $newsletterId]),
            static fn(NewsletterRecipient $row): bool => !$row->isTest(),
        ));
    }

    /** The number of recipient rows of a newsletter, test rows left out. */
    public function countOf(int $newsletterId): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM newsletter_recipient WHERE newsletter_id = ? AND state <> ?',
            [$newsletterId, RecipientView::STATE_TEST]
        );
    }

    /** The test row a test mail to $testTo for this candidate (e-mail + reference) wrote before, or null. */
    public function testRow(int $newsletterId, string $email, string $reference, string $testTo): ?NewsletterRecipient
    {
        $row = $this->findOneBy(['newsletterId' => $newsletterId, 'email' => trim($email), 'reference' => $reference, 'testTo' => trim($testTo)]);

        return $row instanceof NewsletterRecipient && $row->isTest() ? $row : null;
    }
}
