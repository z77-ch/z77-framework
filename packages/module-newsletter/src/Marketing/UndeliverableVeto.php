<?php

namespace Z77\Module\Newsletter\Marketing;

use Z77\Core\DI;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Repositories\NewsletterSuppressionRepository;
use Z77\Module\Newsletter\SignUp\MailVeto;
use Z77\Persistence\Resolver\UnifiedEntityManager;

/**
 * The sign-up's mail veto over the newsletter's suppression list (ADR-064 decision 11, build plan S7): an
 * address the installation marked `undeliverable` («Adresse sperren», a bounce) gets no confirmation mail —
 * whatever the hand-over. A «no» to advertising (`unsubscribed`) is no veto: the person may sign up again,
 * effective only with the click (owner 2026-12-17).
 */
final class UndeliverableVeto implements MailVeto
{
    public function __construct(private UnifiedEntityManager $em)
    {
    }

    public static function create(): self
    {
        return new self(DI::getUnifiedEntityManager());
    }

    public function isUndeliverable(string $email): bool
    {
        return $this->suppressions()->isUndeliverable(mb_strtolower(trim($email)));
    }

    private function suppressions(): NewsletterSuppressionRepository
    {
        return $this->em->getRepository(NewsletterSuppression::class);
    }
}
