<?php

namespace Z77\Module\Newsletter\Jobs;

use Z77\Module\Newsletter\Sending\NewsletterSending;
use Z77\Shared\Jobs\Job;
use Z77\Shared\Jobs\JobContext;
use Z77\Shared\Jobs\JobResult;

/**
 * The job `newsletter` («Newsletter-Versand», ADR-062 decision 7) — registered in
 * `newsletterConfig` → `jobs` with `defaultSchedule: every:1m`. It deletes nothing (jobs.md: a job
 * that deletes ships without a schedule), so it ships ON, like `creditor-intake` and
 * `debtor-bank-link`; a healthy pass prints nothing (the runner's silent pass).
 *
 * One pass, in this order:
 *
 *   1. the scheduled sends whose time has come are FROZEN and start (the `recipients-frozen`
 *      listeners before any render — addendum 1); a freeze a dead process left is finished;
 *   2. every `sending` newsletter gets ONE step of {@see NewsletterSending::step()}: settle the
 *      queued recipients from the outbox, queue the next chunk while fewer than
 *      `OutboxSettings::batchSize` of its mails wait (chunk pacing), mark refused recipients,
 *      `queued` / `sent` events, keep the outbox job queued. Two newsletters sending at once each
 *      get their step — one does not wait for the other to finish;
 *   3. the sends whose recipient links end (`links_until` passed) are closed.
 *
 * `JobContext::hasTimeLeft()` is asked before each render; what does not fit stays pending for the
 * next pass. The state lives in the tables, not in the cursor: every pass can start from scratch,
 * and the result is always `done` — the schedule brings the next pass in a minute. A newsletter
 * whose step throws is logged and the others go on; the pass then reports `failed` (that prints —
 * a real error, not a refused recipient).
 */
final class NewsletterJob implements Job
{
    /** The job key — written as a literal in the module config too (the deploy check reads keys only). */
    public const KEY = 'newsletter';

    /** All optional: the runner constructs the job without arguments (ADR-031); a harness hands in its own. */
    public function __construct(
        private ?NewsletterSending $sending = null,
        private ?\Closure $clock = null,
    ) {
    }

    public function run(JobContext $context): JobResult
    {
        $sending = $this->sending ?? NewsletterSending::create();
        $now     = $this->clock !== null ? ($this->clock)() : new \DateTimeImmutable();
        $log     = static function (string $line) use ($context): void { $context->log($line); };
        $errors  = [];

        $started = $sending->startDue($now, $log);

        $queued = 0;
        foreach ($sending->sendingIds() as $id) {
            if (!$context->hasTimeLeft()) {
                break;
            }
            try {
                $step    = $sending->step($id, $now, static fn(): bool => $context->hasTimeLeft());
                $queued += $step['queued'];
                if ($step['refused'] > 0) {
                    $log("newsletter {$id}: {$step['refused']} recipient(s) refused");
                }
            } catch (\Throwable $e) {
                $errors[] = "newsletter {$id}: " . $e->getMessage();
                error_log('NewsletterJob: ' . end($errors));
            }
        }

        try {
            $closed = $sending->closeDue($now);
        } catch (\Throwable $e) {
            $closed   = 0;
            $errors[] = 'close: ' . $e->getMessage();
        }

        $note = sprintf('%d started, %d queued, %d closed', $started, $queued, $closed);
        if ($errors !== []) {
            return JobResult::failed($note . ' — ' . implode('; ', $errors));
        }

        return JobResult::done($note);
    }
}
