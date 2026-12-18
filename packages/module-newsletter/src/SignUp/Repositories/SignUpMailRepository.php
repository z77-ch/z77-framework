<?php

namespace Z77\Module\Newsletter\SignUp\Repositories;

use Z77\Module\Newsletter\SignUp\Entities\SignUpMail;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see SignUpMail}. Its deviation — the count of confirmation mails per
 * target address and hand-over in a window (the cap, ADR-064 decision 14) — is written with the
 * request service (build plan `newsletter-sign-up-bauplan.md` stage 3). Doctrine-only.
 */
class SignUpMailRepository extends DoctrineRepository
{
}
