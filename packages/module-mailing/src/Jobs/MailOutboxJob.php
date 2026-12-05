<?php

namespace Z77\Module\Mailing\Jobs;

use Z77\Core\DI;
use Z77\Module\Mailing\Attachments\AttachmentProviders;
use Z77\Module\Mailing\Entities\OutboxMail;
use Z77\Module\Mailing\Outbox\OutboxSender;
use Z77\Module\Mailing\Outbox\OutboxSettings;
use Z77\Module\Mailing\Repositories\OutboxMailRepository;
use Z77\Shared\Jobs\Job;
use Z77\Shared\Jobs\JobContext;
use Z77\Shared\Jobs\JobResult;
use Z77\Shared\Mail\Mailer;

/**
 * The job that watches the e-mail dispatch (owner 2026-10-22: «wir brauchen
 * einen Job, der den E-Mail-Versand überwacht») — job key `mail-outbox`,
 * registered in `mailingConfig` → `jobs`, queued by `OutboxService` whenever
 * mails are added (no schedule, see below).
 *
 * THE THROTTLE IS A SLIDING WINDOW over what was actually SENT
 * (MAILING-THROTTLE-001, owner 2026-12-05 «gleitendes Fenster»): at most
 * `batchSize` mails in ANY `pauseSeconds` window — independent of job entries,
 * slices and callers. A slice first counts the mails sent within the last
 * `pauseSeconds` (`OutboxMailRepository::sentSince()`, state `sent`, `sent_at`)
 * and sends at most `batchSize` minus that many due mails (the ROOM). Before
 * 2026-12-05 the pause only held while mails kept waiting: a slice that emptied
 * the outbox returned `done`, the next `queueBatch()` queued a fresh entry
 * without delay, and a caller queueing in portions (the newsletter's chunk
 * pacing) got one batch per runner pass instead of per `pauseSeconds`.
 *
 * After the slice:
 *
 *   - nothing left waiting                → `done` (the queue entry finishes) —
 *     safe now: a fresh entry finds the window as the last slice left it;
 *   - mails still waiting                 → `again(cursor, notBefore)`, never
 *     `done`. `notBefore` is the longest of
 *       · the window: full → until the send that frees a place leaves it
 *         (its `sent_at` + `pauseSeconds` + 1 — `sent_at` is stored in whole
 *         seconds and rounds up; at least 1 s); room left → 0;
 *       · the earliest retry when no mail is due (`next_attempt_at`, at most
 *         {@see MAX_IDLE_WAIT} so a mail queued meanwhile is not held back);
 *       · `pauseSeconds` when the server refused a mail of this slice for now
 *         (a retry) — a failing account is not asked faster than before;
 *   - the mail config does not allow sending → `again(notBefore: 900)` and the
 *     mails stay untouched: an unconfigured installation must not burn their
 *     attempts (the screen says why nothing goes out).
 *
 * A fresh entry that finds the window full sends nothing and re-schedules the
 * same way — no double send, no failure, no output. A lone mail with room in
 * the window goes out at once. `pauseSeconds` 0 means no window: up to
 * `batchSize` per slice, as before.
 *
 * Before the batch, a mail still `sending` is set `failed` with «Versand
 * unterbrochen»: the runner holds this job's lock, so no live slice owns it —
 * the process that claimed it died, and whether the mail left is unknown. A
 * second unasked delivery is worse than a question to the operator.
 *
 * `JobContext::hasTimeLeft()` is asked before each mail; a slice that runs out
 * of budget hands back with the rest waiting. The cursor only carries running
 * totals for the job screen's note — any slice can run from scratch (the state
 * lives in `mail_outbox`, not in the cursor).
 *
 * Why no `defaultSchedule`: every pass that executes a slice prints a line,
 * and cron mails output — an «every 5 minutes» safety net would mail the
 * operator all day for nothing. The job is queued exactly when there is work
 * (`OutboxService::ensureJobQueued()`); the screen offers «Versand starten»
 * when mails wait and no entry exists.
 */
final class MailOutboxJob implements Job
{
    /** The longest wait while only retries are pending — a mail queued meanwhile goes out within this. */
    public const MAX_IDLE_WAIT = 300;

    /** The wait while sending is not configured. */
    public const UNCONFIGURED_WAIT = 900;

    public const INTERRUPTED = 'Versand unterbrochen — ob die E-Mail hinausging, ist unbekannt. Bitte prüfen und bei Bedarf erneut senden.';

    /** All optional: the runner constructs the job without arguments (ADR-031); a test hands in doubles. */
    public function __construct(
        private ?OutboxSender $sender = null,
        private ?OutboxMailRepository $mails = null,
        private ?OutboxSettings $settings = null,
        private ?\Closure $clock = null,
    ) {
    }

    public function run(JobContext $context): JobResult
    {
        $settings = $this->settings ?? OutboxSettings::fromModules(DI::getModuleManager());
        $mails    = $this->mails ?? DI::getUnifiedEntityManager()->getRepository(OutboxMail::class);
        $sender   = $this->sender ?? new OutboxSender($mails, AttachmentProviders::fromModules(DI::getModuleManager()), Mailer::create(), $settings, $this->clock);
        $totals   = ($context->getCursor() ?? []) + ['sent' => 0, 'retry' => 0, 'failed' => 0];

        $interrupted = $mails->failInterrupted(self::INTERRUPTED);
        $totals['failed'] += $interrupted;

        if (!$sender->isConfigured()) {
            $waiting = $mails->countWaiting();
            if ($waiting === 0) {
                return JobResult::done('nothing to send');
            }
            $context->log("mail is not configured — {$waiting} mail(s) wait");

            return JobResult::again($totals, self::UNCONFIGURED_WAIT, "mail not configured (config/client/mail.inc.php) — {$waiting} waiting");
        }

        $now   = $this->now();
        $room  = $settings->batchSize - $this->sentInWindow($mails, $settings, $now);
        $slice = [OutboxSender::SENT => 0, OutboxSender::RETRY => 0, OutboxSender::FAILED => 0];
        foreach ($room > 0 ? $mails->dueIds($now, $room) : [] as $id) {
            if (!$context->hasTimeLeft()) {
                break;
            }
            $outcome = $sender->send($id, $now);
            if (isset($slice[$outcome])) {
                $slice[$outcome]++;
            }
        }
        $totals['sent']   += $slice[OutboxSender::SENT];
        $totals['retry']  += $slice[OutboxSender::RETRY];
        $totals['failed'] += $slice[OutboxSender::FAILED];

        $note = sprintf(
            '%d sent, %d to retry, %d failed%s%s',
            $slice[OutboxSender::SENT],
            $slice[OutboxSender::RETRY],
            $slice[OutboxSender::FAILED] + $interrupted,
            $interrupted > 0 ? " ({$interrupted} interrupted)" : '',
            $room <= 0 ? " (window full: {$settings->batchSize} in {$settings->pauseSeconds} s)" : ''
        );

        $waiting = $mails->countWaiting();
        if ($waiting === 0) {
            return JobResult::done($note . sprintf(' — outbox empty (total %d sent, %d failed)', $totals['sent'], $totals['failed']));
        }

        return JobResult::again($totals, $this->wait($mails, $settings, $slice[OutboxSender::RETRY] > 0), $note . " — {$waiting} waiting");
    }

    /**
     * The pause before the next slice — the longest of: the sliding window
     * (full → until a place frees, at least 1 s), the earliest retry when no
     * mail is due (at most {@see MAX_IDLE_WAIT}), and `pauseSeconds` after a
     * slice the server answered with «try later» (`$refused`). 0 = the next
     * runner pass (the window has room and a mail is due).
     */
    private function wait(OutboxMailRepository $mails, OutboxSettings $settings, bool $refused): int
    {
        $now   = $this->now();
        $next  = $mails->nextAttemptAt();
        $until = $next === null ? $settings->pauseSeconds : max(0, $next->getTimestamp() - $now->getTimestamp());

        return max(
            $this->windowWait($mails, $settings, $now),
            $refused ? $settings->pauseSeconds : 0,
            min($until, self::MAX_IDLE_WAIT),
        );
    }

    /**
     * How many mails were sent within the window ending at `$now` — 0 when
     * `pauseSeconds` is 0 (no window). `sent_at` holds whole seconds, so the
     * window reaches back to `$now` − `pauseSeconds` INCLUSIVE: a mail stored
     * at 14:00:00 may have left at 14:00:00.9 and still counts at 14:01:00.
     */
    private function sentInWindow(OutboxMailRepository $mails, OutboxSettings $settings, \DateTimeImmutable $now): int
    {
        return $settings->pauseSeconds === 0 ? 0 : count($mails->sentSince($this->windowStart($settings, $now)));
    }

    /**
     * Seconds until the window has a free place — 0 when it has one now. With
     * n sends in the window and n ≥ `batchSize`, the (n − batchSize + 1)-th
     * oldest must leave: at its `sent_at` + `pauseSeconds` + 1.
     */
    private function windowWait(OutboxMailRepository $mails, OutboxSettings $settings, \DateTimeImmutable $now): int
    {
        if ($settings->pauseSeconds === 0) {
            return 0;
        }
        $sent = $mails->sentSince($this->windowStart($settings, $now));
        $over = count($sent) - $settings->batchSize;
        if ($over < 0) {
            return 0;
        }

        return max(1, $sent[$over]->getTimestamp() + $settings->pauseSeconds + 1 - $now->getTimestamp());
    }

    private function windowStart(OutboxSettings $settings, \DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->modify('-' . $settings->pauseSeconds . ' seconds');
    }

    private function now(): \DateTimeImmutable
    {
        return $this->clock !== null ? ($this->clock)() : new \DateTimeImmutable();
    }
}
