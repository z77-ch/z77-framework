<?php

namespace Z77\Module\Newsletter\SignUp\Repositories;

use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest;
use Z77\Persistence\Doctrine\Repository\DoctrineRepository;

/**
 * Convention repository for {@see SignUpRequest}. Its deviations — the conditional statements on the
 * DBAL connection where two requests can meet (the click `pending` → `confirmed`, the release, the
 * result, a repeat that claims the row, emptying the payload) and the identical-submit look-up — are
 * written with the stages that need them (build plan `newsletter-sign-up-bauplan.md` stages 3–5).
 * Stage 1 ships the class so that the convention resolves it from the start. Doctrine-only.
 */
class SignUpRequestRepository extends DoctrineRepository
{
}
