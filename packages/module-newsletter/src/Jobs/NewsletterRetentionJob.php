<?php

namespace Z77\Module\Newsletter\Jobs;

use Z77\Core\DI;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Entities\NewsletterRecipient;
use Z77\Module\Newsletter\Repositories\NewsletterRecipientRepository;
use Z77\Module\Newsletter\Repositories\NewsletterRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Jobs\Job;
use Z77\Shared\Jobs\JobContext;
use Z77\Shared\Jobs\JobResult;

/**
 * The job `newsletter-retention` («Newsletter-Empfänger anonymisieren», ADR-062 decision 15) —
 * registered in `newsletterConfig` → `jobs` WITHOUT a `defaultSchedule`: it removes personal data
 * from the installation's records, so the operator switches it on (jobs.md, delete-vs-schedule rule).
 *
 * A send keeps its counts, not its people: {@see RETENTION_MONTHS} after a newsletter's send ENDED
 * (`sent_at`, else `closed_at` for one closed before it was ever `sent`), every recipient row of it —
 * test rows included — is anonymised ({@see NewsletterRecipientRepository::anonymize()}: the e-mail a
 * filler `anonymized-<id>@invalid`, name, reference, values, reason and `test_to` emptied, state and
 * `excluded_reason` kept). Its tokens then resolve to nothing (the unsubscribe page answers «Link
 * ungültig»), and a re-send refuses it. A newsletter `sending` is never touched, nor a `pending` row.
 *
 * NOT touched: the suppression list (its own lifecycle — an unsubscribe is final), the subscriber
 * list, the manual exclusions of a draft, and the outbox rows with the rendered mails (module-mailing,
 * MAILING-RETENTION-001).
 *
 * Batches of {@see BATCH} rows; `JobContext::hasTimeLeft()` asked before each. The state lives in the
 * table (`anonymized_at`), not in a cursor: a pass that runs out of time returns `again()` and the next
 * pass goes on where the rows say; a second run over the same data changes nothing. A healthy pass
 * prints nothing (the runner's silent pass).
 */
final class NewsletterRetentionJob implements Job
{
    /** The job key — written as a literal in the module config too (the deploy check reads keys only). */
    public const KEY = 'newsletter-retention';

    /** ADR-062 decision 15: recipient rows are kept 12 months after the send. */
    public const RETENTION_MONTHS = 12;

    /** Rows per UPDATE. */
    public const BATCH = 500;

    /** All optional: the runner constructs the job without arguments (ADR-031); a harness hands in its own. */
    public function __construct(
        private ?UnifiedEntityManager $em = null,
        private ?\Closure $clock = null,
    ) {
    }

    public function run(JobContext $context): JobResult
    {
        $em          = $this->em ?? DI::getUnifiedEntityManager();
        $now         = $this->clock !== null ? ($this->clock)() : new \DateTimeImmutable();
        $endedBefore = $now->modify('-' . self::RETENTION_MONTHS . ' months');
        /** @var NewsletterRepository $newsletters */
        $newsletters = $em->getRepository(Newsletter::class);
        /** @var NewsletterRecipientRepository $recipients */
        $recipients  = $em->getRepository(NewsletterRecipient::class);

        $rows  = 0;
        $count = 0;
        foreach ($newsletters->retentionDueIds($endedBefore) as $id) {
            do {
                if (!$context->hasTimeLeft()) {
                    return JobResult::again(null, 0, self::note($rows, $count, $endedBefore) . ' — more next pass');
                }
                $changed = $recipients->anonymize($id, $endedBefore, $now, self::BATCH);
                $rows   += $changed;
            } while ($changed === self::BATCH);
            $count++;
        }

        return JobResult::done(self::note($rows, $count, $endedBefore));
    }

    private static function note(int $rows, int $newsletters, \DateTimeImmutable $endedBefore): string
    {
        return sprintf('%d recipient row(s) of %d newsletter(s) anonymised (send ended before %s)', $rows, $newsletters, $endedBefore->format('Y-m-d H:i'));
    }
}
