<?php

namespace Z77\Module\Newsletter\SignUp\Jobs;

use Z77\Core\DI;
use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest;
use Z77\Module\Newsletter\SignUp\Repositories\SignUpRequestRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Jobs\Job;
use Z77\Shared\Jobs\JobContext;
use Z77\Shared\Jobs\JobResult;

/**
 * The job `signup-retention` («Anmeldungen aufräumen», ADR-064 decision 19; build plan
 * `newsletter-sign-up-bauplan.md` stage 7) — registered in `newsletterConfig` → `jobs` WITHOUT a
 * `defaultSchedule`: it deletes, so the operator switches it on (jobs.md, delete-vs-schedule rule).
 *
 *   - a request nobody confirmed (`pending`): deleted {@see PENDING_DAYS} days after the submit, never while
 *     its link is valid (the same sign-up sent again renews it);
 *   - a request handed over (done or refused): the row — the proof of the confirmation — deleted
 *     {@see PROOF_MONTHS} months after the confirmation.
 *
 * Their rows in `signup_mail` go with them. NEVER deleted here: `failed` and an interrupted `confirmed` —
 * the person said yes and the operator still has to act on it (repeat or discard). The rule itself is
 * {@see SignUpRequestRepository::deleteOverdue()}; every new request sweeps with the same one
 * ({@see \Z77\Module\Newsletter\SignUp\SignUpRequests::request()}), so the table stays clean while
 * the job is off.
 *
 * NOT touched: the rendered confirmation mails in the outbox (module-mailing, MAILING-RETENTION-001), the
 * marketing records, the suppression list.
 *
 * Batches of {@see BATCH}; `JobContext::hasTimeLeft()` asked before each. No cursor: a deleted row is not
 * found again, so a pass that runs out of time returns `again()` and the next one goes on.
 */
final class SignUpRetentionJob implements Job
{
    /** The job key — written as a literal in the module config too (the deploy check reads keys only). */
    public const KEY = 'signup-retention';

    /** Owner Q3 (a): a request nobody confirmed is kept 30 days after the submit — and as long as its link is valid. */
    public const PENDING_DAYS = 30;

    /** Owner Q3 (b): the proof of a confirmation is kept 12 months (the lawyer may ask for longer). */
    public const PROOF_MONTHS = 12;

    /** Requests per DELETE. */
    public const BATCH = 500;

    /** All optional: the runner constructs the job without arguments (ADR-031); a harness hands in its own. */
    public function __construct(
        private ?UnifiedEntityManager $em = null,
        private ?\Closure $clock = null,
    ) {
    }

    public function run(JobContext $context): JobResult
    {
        $now = $this->clock !== null ? ($this->clock)() : new \DateTimeImmutable();
        /** @var SignUpRequestRepository $requests */
        $requests = ($this->em ?? DI::getUnifiedEntityManager())->getRepository(SignUpRequest::class);

        $count = 0;
        do {
            if (!$context->hasTimeLeft()) {
                return JobResult::again(null, 0, self::note($count) . ' — more next pass');
            }
            $deleted = $requests->deleteOverdue($now, self::BATCH);
            $count  += $deleted;
        } while ($deleted === self::BATCH);

        return JobResult::done(self::note($count));
    }

    private static function note(int $count): string
    {
        return sprintf('%d sign-up request(s) deleted (not confirmed for %d days, or confirmed %d months ago)', $count, self::PENDING_DAYS, self::PROOF_MONTHS);
    }
}
