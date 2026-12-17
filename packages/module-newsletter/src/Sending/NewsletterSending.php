<?php

namespace Z77\Module\Newsletter\Sending;

use Z77\Core\DI;
use Z77\Module\Mailing\Entities\OutboxMail;
use Z77\Module\Mailing\Outbox\InvalidOutboxMailException;
use Z77\Module\Mailing\Outbox\OutboxDraft;
use Z77\Module\Mailing\Outbox\OutboxService;
use Z77\Module\Mailing\Outbox\OutboxSettings;
use Z77\Module\Mailing\Repositories\OutboxMailRepository;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Entities\NewsletterRecipient;
use Z77\Module\Newsletter\Entities\NewsletterSuppression;
use Z77\Module\Newsletter\Jobs\NewsletterJob;
use Z77\Module\Newsletter\Mail\Exclusions;
use Z77\Module\Newsletter\Mail\NewsletterRenderer;
use Z77\Module\Newsletter\Mail\RecipientNotSendable;
use Z77\Module\Newsletter\Marketing\MarketingRecords;
use Z77\Module\Newsletter\NewsletterEvent;
use Z77\Module\Newsletter\NewsletterListeners;
use Z77\Module\Newsletter\NewsletterView;
use Z77\Module\Newsletter\RecipientView;
use Z77\Module\Newsletter\Repositories\NewsletterRecipientRepository;
use Z77\Module\Newsletter\Repositories\NewsletterRepository;
use Z77\Module\Newsletter\Repositories\NewsletterSuppressionRepository;
use Z77\Module\Newsletter\Unsubscribe\QueuedMails;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Jobs\JobQueue;
use Z77\Shared\Mail\Message;
use Z77\Shared\Mail\SenderIdentity;

/**
 * SENDING a newsletter (ADR-062 decisions 4, 6, 7, 12, 13 and the addendum; bauplan stage 3) — the
 * operator's operations and the job's pass, on the outbox of module-mailing. Nothing here sends a
 * mail: the outbox job does, in its throttled batches.
 *
 * THE FREEZE (send click «Jetzt», or the job at a scheduled send's due time):
 *
 * ```text
 * the list as the send takes it (LiveList: source, dedupe, the gate — Exclusions)
 *   → blocking list problems (ChecksParameters, a throwing source, nobody included) refuse
 *   → ONE unit of work: the claim (send_started_at, the redirect stamp, «Senden als») + a row per candidate
 *     (an excluded one with its reason, state `excluded`; test rows untouched — never counted)
 *   → commit → every `recipients-frozen` listener (addendum 1) → THEN `sending`
 * ```
 *
 * A process that dies between the commit and `sending` leaves a claimed newsletter; the job
 * finishes it (listeners, `sending`) once the claim is {@see FREEZE_GRACE} seconds old.
 *
 * THE JOB'S PASS per `sending` newsletter ({@see step()}):
 *
 *   1. SETTLE the queued recipients from their outbox rows (`deliveriesOf()`): sent → sent, failed →
 *      failed (the outbox's last error), cancelled → failed «Versand abgebrochen» (by
 *      {@see close()}: «Newsletter abgeschlossen», F-16); queued / sending = WAITING.
 *   2. CHUNK PACING (main session 2026-12-05, in line with «outbox priority = later», bauplan §5):
 *      the next chunk is queued only while FEWER than `OutboxSettings::batchSize` of THIS
 *      newsletter's mails wait in the outbox, and only up to that many — so a newsletter never has
 *      more than one outbox batch waiting, and a mail another caller queues meanwhile (an invoice)
 *      waits at most about one batch per running newsletter instead of behind the whole list. The
 *      setting is READ (one place, Rule 2), never copied.
 *   3. QUEUE the chunk: a recipient whose outbox source `deliveriesOf()` already knows is only
 *      marked (idempotent — the recipient row and the outbox row are two transactions; a crash
 *      between them is healed here); the gate is asked again (decision 4, ADR-063 decisions 10–12:
 *      whatever the freeze allowed, an address that is undeliverable, has no marketing record or — for
 *      advertising — no yes NOW gets nothing, its row becomes `excluded` with the reason); each
 *      mail is rendered (a throw → «nicht versendbar: …») and pre-checked with
 *      `OutboxService::problems()` — a refused recipient is marked with the reason and the send
 *      goes on, so `queueBatch()` (all-or-nothing) gets only drafts it accepts. `List-Unsubscribe`
 *      on marketing, the redirect stamp, the newsletter's sender identity.
 *   4. Every included recipient queued or refused → `queued` event (again after «Versand
 *      fortsetzen» or a re-send — the event names no «once»); every recipient settled → `sent`
 *      (the `sent` event ONCE — `sent_at` was empty; a send that ends again after a re-send stays
 *      quiet); mails waiting → the outbox job kept queued. An event lost to a crash between the
 *      commit and the announcement is not repeated (at most once).
 *
 * Outbox source of a recipient: `newsletter:<id>/<recipientId>` for the first attempt; a re-send
 * («Erneut senden», «Versand fortsetzen») is a NEW outbox row with `…/<recipientId>/<n>` (n = 2, 3,
 * …) — the same recipient row, the same tokens, and the idempotence rule above stays exact.
 *
 * EVENTS are announced after the commit of what they report; `NewsletterListeners::announce()`
 * logs a throwing listener and goes on — a listener never rolls anything back or stops the job.
 *
 * @internal the service behind `Newsletters::close()`, the job and the screens of stage 5
 */
final class NewsletterSending
{
    /** Seconds after which a claimed freeze that never reached `sending` counts as interrupted. */
    public const FREEZE_GRACE = 600;

    public const ABORTED       = 'Versand abgebrochen — nicht gesendet.';
    public const CLOSED        = 'Newsletter abgeschlossen — nicht gesendet.';
    public const OUTBOX_FAILED = 'Zustellung fehlgeschlagen';
    public const OUTBOX_GONE   = 'Zustellung unbekannt — der Eintrag im Postausgang fehlt.';

    /** A re-send or «Adresse sperren» of a row the retention job anonymised (decision 15). */
    public const ANONYMIZED    = 'Der Empfänger ist anonymisiert (Versand älter als 12 Monate) — keine Adresse mehr vorhanden.';

    /** The actor of what the job does on its own (a scheduled freeze uses the scheduler's name). */
    public const SYSTEM = 'system';

    private const SOURCE_PREFIX = 'newsletter:';

    private const LANGUAGE = '/^[a-z]{2}(-[A-Z]{2})?$/';

    public function __construct(
        private UnifiedEntityManager $em,
        private SendCheck $check,
        private OutboxService $outbox,
        private OutboxSettings $settings,
        private NewsletterListeners $listeners,
        private Exclusions $exclusions,
        private ?JobQueue $jobs = null,
        private ?MarketingRecords $records = null,
    ) {
    }

    public static function create(?SendCheck $check = null): self
    {
        $em      = DI::getUnifiedEntityManager();
        $modules = DI::getModuleManager();

        return new self(
            $em,
            $check ?? SendCheck::create(),
            new OutboxService($em, null, null, new JobQueue($em)),
            OutboxSettings::fromModules($modules),
            NewsletterListeners::fromModules($modules),
            new Exclusions($em),
        );
    }

    public function check(): SendCheck
    {
        return $this->check;
    }

    // ── the operator's operations ────────────────────────────────────────

    /**
     * «Senden»: the pre-send check again (never trust the dialog), then — `$at` in the future — the
     * newsletter is `scheduled` (the redirect stamped now, the freeze at its due time), else it is
     * frozen and `sending` at once.
     *
     * «Senden als» (NEWSLETTER-SENDER-001, owner 2026-12-07): `$sender` is the identity the dialog
     * resolved for the CURRENT user (`SenderIdentities::choose()` — the screen refuses without one,
     * mail.md «sender identities»); it is stored with the transition that wins (schedule / the
     * freeze's claim) and signs every mail of the send — the From address stays the account's.
     * Null keeps the identity stored on the newsletter (internal callers; the screen always passes one).
     *
     * @return int the frozen recipients (included + excluded); 0 for a scheduled send
     * @throws SendRefused blocking errors, or the newsletter is no draft (any more)
     */
    public function send(Newsletter $newsletter, string $actor, ?\DateTimeImmutable $at = null, ?\DateTimeImmutable $now = null, ?SenderIdentity $sender = null, ?int $senderUserId = null): int
    {
        $now ??= new \DateTimeImmutable();
        $id    = $this->idOf($newsletter);
        $check = $this->check->check($this->newsletters()->fresh($id) ?? $newsletter);
        if ($check->blocks()) {
            throw new SendRefused($check->problems);
        }
        if ($at !== null && $at > $now) {
            if (!$this->newsletters()->schedule($id, $at, $check->redirectTo, $actor, $now, $sender, $senderUserId)) {
                throw new SendRefused(['Der Newsletter ist kein Entwurf mehr — er ist schon geplant oder gesendet.']);
            }

            return 0;
        }

        return $this->freeze($id, NewsletterView::STATE_DRAFT, $check->redirectTo, $actor, $now, $sender, $senderUserId);
    }

    /**
     * «Planung aufheben»: `scheduled → draft` (the redirect stamp cleared — the next click decides
     * again). Refused once the job has begun the freeze.
     *
     * @throws SendRefused
     */
    public function unschedule(Newsletter $newsletter, string $actor, ?\DateTimeImmutable $now = null): void
    {
        if (!$this->newsletters()->unschedule($this->idOf($newsletter), $actor, $now ?? new \DateTimeImmutable())) {
            throw new SendRefused(['Nur ein geplanter Newsletter, dessen Versand noch nicht begonnen hat, kann zurück in den Entwurf.']);
        }
    }

    /**
     * «Versand abbrechen»: the recipients not yet queued are not queued, the mails still waiting in
     * the outbox are cancelled (a mail being sent at this moment cannot be called back), each with
     * «Versand abgebrochen». The send then ends as `sent` with those recipients failed; «Versand
     * fortsetzen» takes them up again.
     *
     * @return int recipients stopped
     * @throws SendRefused the newsletter is not sending
     */
    public function abort(Newsletter $newsletter, string $actor, ?\DateTimeImmutable $now = null): int
    {
        $now ??= new \DateTimeImmutable();
        $id    = $this->idOf($newsletter);
        if ($this->newsletters()->fresh($id)?->getState() !== NewsletterView::STATE_SENDING) {
            throw new SendRefused(['Nur ein laufender Versand kann abgebrochen werden.']);
        }
        $stopped = $this->recipients()->refusePending($id, self::ABORTED);
        $stopped += $this->outbox->cancelWaiting($this->waitingSources($id));
        $this->settle($id);
        $this->finishIfDone($id, $now);

        return $stopped;
    }

    /**
     * «Versand fortsetzen»: every recipient «Versand abbrechen» stopped is queued again — the SAME
     * content (a corrected text would be a second send, decision 6), a new outbox row each.
     *
     * @return int recipients taken up again
     * @throws SendRefused closed, or never sent
     */
    public function resume(Newsletter $newsletter, string $actor, ?\DateTimeImmutable $now = null): int
    {
        $now ??= new \DateTimeImmutable();
        $id    = $this->idOf($newsletter);
        $this->refuseUnlessSent($id);
        $count = 0;
        foreach ($this->recipients()->rowsIn($id, [RecipientView::STATE_FAILED]) as $row) {
            if ($row['reason'] === self::ABORTED && $this->recipients()->requeue($row['view']->id, self::nextSource($id, $row['view']->id, $row['outboxSource']))) {
                $count++;
            }
        }
        if ($count > 0) {
            $this->newsletters()->reopen($id, $actor, $now);
            $this->ensureJobQueued($actor);
        }

        return $count;
    }

    /**
     * «Erneut senden» of a failed recipient — also to a CORRECTED address (the row's e-mail is
     * replaced). A new outbox row; the recipient id, and so its link and unsubscribe tokens, stay.
     * A corrected address the gate does not let through — it usually has no marketing record yet — is
     * refused here, with the reason; the old one is asked when the job renders it.
     *
     * @throws SendRefused closed / not sent / the recipient is not failed / anonymised / the address is
     *                     taken or does not get this newsletter
     * @throws \InvalidArgumentException not an e-mail address
     */
    public function resend(Newsletter $newsletter, int $recipientId, string $actor, ?string $correctedAddress = null, ?\DateTimeImmutable $now = null): RecipientView
    {
        $now ??= new \DateTimeImmutable();
        $id    = $this->idOf($newsletter);
        $this->refuseUnlessSent($id);
        $row = $this->recipients()->rowOf($id, $recipientId);
        if ($row === null || $row['view']->state !== RecipientView::STATE_FAILED) {
            throw new SendRefused(['Nur ein fehlgeschlagener Empfänger kann erneut gesendet werden.']);
        }
        if ($row['anonymized']) {
            throw new SendRefused([self::ANONYMIZED]);
        }
        $address = null;
        if ($correctedAddress !== null && trim($correctedAddress) !== '' && mb_strtolower(trim($correctedAddress)) !== mb_strtolower($row['view']->email)) {
            $address = trim($correctedAddress);
            try {
                (new Message())->to($address);
            } catch (\InvalidArgumentException) {
                throw new \InvalidArgumentException("Keine gültige E-Mail-Adresse: «{$address}».");
            }
            if ($this->recipients()->keyTaken($id, $address, $row['view']->reference, $recipientId)) {
                throw new SendRefused(["«{$address}» ist in diesem Newsletter schon Empfänger."]);
            }
            $this->records()->reconcile($now);
            $kind   = ($this->newsletters()->fresh($id) ?? $newsletter)->getKind();
            $reason = $this->exclusions->refusals([$address], $kind)[mb_strtolower($address)] ?? null;
            if ($reason !== null) {
                throw new SendRefused(["«{$address}» bekommt diesen Newsletter nicht: {$reason}."]);
            }
        }
        if (!$this->recipients()->requeue($recipientId, self::nextSource($id, $recipientId, $row['outboxSource']), $address)) {
            throw new SendRefused(['Der Empfänger hat sich inzwischen geändert — bitte neu laden.']);
        }
        $this->newsletters()->reopen($id, $actor, $now);
        $this->ensureJobQueued($actor);

        return $this->recipients()->rowOf($id, $recipientId)['view'];
    }

    /**
     * «Adresse sperren» (S3): the address goes onto the suppression list as `undeliverable` (every
     * kind); an address that only unsubscribed is widened. `$origin` as the entity documents it:
     * `backend` for the operator's step, `newsletter:<id>` from a failed recipient of a send.
     * After the write, the address's mails still waiting in the outbox — every kind, as
     * `undeliverable` keeps every mail away — are withdrawn ({@see QueuedMails},
     * NEWSLETTER-UNSUB-CANCEL-001).
     */
    public function blockAddress(string $email, string $origin = 'backend', ?\DateTimeImmutable $now = null): NewsletterSuppression
    {
        $email = trim($email);
        try {
            (new Message())->to($email);
        } catch (\InvalidArgumentException) {
            throw new \InvalidArgumentException("Keine gültige E-Mail-Adresse: «{$email}».");
        }
        /** @var NewsletterSuppressionRepository $suppressions */
        $suppressions = $this->em->getRepository(NewsletterSuppression::class);
        $queued = new QueuedMails($this->em, $this->outbox);
        // Behind the writers' lock: a yes of the person deletes an `unsubscribed` row — between the read
        // and the write here, the block would go to a row that is gone.
        $row = (new MarketingRecords($this->em, $queued))->exclusively(function () use ($suppressions, $email, $origin, $now): NewsletterSuppression {
            $row = $suppressions->ofEmail($email);
            if ($row === null) {
                $row = new NewsletterSuppression($email, NewsletterSuppression::REASON_UNDELIVERABLE, $origin, $now ?? new \DateTimeImmutable());
            } else {
                $row->widenToUndeliverable($origin);
            }
            $this->em->persist($row);
            $this->em->flush();

            return $row;
        });
        $queued->withdraw($email, null, QueuedMails::BLOCKED);

        return $row;
    }

    /**
     * Idempotent close (ADR-062: owner) — the recipient links end (`isOpen` false), the mails still
     * waiting are cancelled, the recipients not yet queued are not queued, the `closed` event once.
     * A scheduled newsletter closed before its time is never sent.
     *
     * @throws \OutOfBoundsException no such newsletter
     * @throws \LogicException       a draft (nothing was sent that could be closed)
     */
    public function close(int $newsletterId, string $actor, ?\DateTimeImmutable $now = null): void
    {
        $now ??= new \DateTimeImmutable();
        $newsletter = $this->newsletters()->fresh($newsletterId) ?? throw new \OutOfBoundsException("No newsletter {$newsletterId}.");
        if ($newsletter->getClosedAt() !== null) {
            return;
        }
        if ($newsletter->getState() === NewsletterView::STATE_DRAFT) {
            throw new \LogicException("Newsletter {$newsletterId} is a draft — only a scheduled or sent newsletter can be closed.");
        }
        if (!$this->newsletters()->close($newsletterId, $actor, $now)) {
            if ($this->newsletters()->fresh($newsletterId)?->getClosedAt() !== null) {
                return;   // another process closed it a moment ago — idempotent
            }
            throw new \LogicException("Newsletter {$newsletterId} could not be closed (state changed meanwhile).");
        }
        $this->recipients()->refusePending($newsletterId, self::CLOSED);
        $this->outbox->cancelWaiting($this->waitingSources($newsletterId));
        // The mails close() just cancelled end «abgeschlossen», not «abgebrochen» (F-16): only
        // «Versand fortsetzen» takes up the latter, and a closed newsletter is not resumed.
        $this->settle($newsletterId, self::CLOSED);
        $this->announce(NewsletterEvent::CLOSED, $newsletterId);
    }

    /** The end of the recipient links (`links_until`, the job closes then); null = until close(). */
    public function setLinksUntil(Newsletter $newsletter, ?\DateTimeImmutable $until, string $actor, ?\DateTimeImmutable $now = null): void
    {
        $id = $this->idOf($newsletter);
        if ($this->newsletters()->fresh($id)?->getClosedAt() !== null) {
            throw new SendRefused(['Der Newsletter ist abgeschlossen.']);
        }
        $this->newsletters()->setLinksUntil($id, $until, $actor, $now ?? new \DateTimeImmutable());
    }

    /**
     * Every recipient of a send with its delivery as the outbox has it now (one `deliveriesOf()`).
     *
     * @return list<RecipientStatus> in id order, test rows left out
     */
    public function statuses(Newsletter $newsletter): array
    {
        $id   = $this->idOf($newsletter);
        $rows = $this->recipients()->rowsIn($id, [RecipientView::STATE_EXCLUDED, RecipientView::STATE_PENDING, RecipientView::STATE_QUEUED, RecipientView::STATE_SENT, RecipientView::STATE_FAILED]);
        $sources = array_values(array_filter(array_map(static fn(array $r): string => $r['outboxSource'], $rows)));
        $deliveries = $this->outboxMails()->deliveriesOf($sources);
        $out = [];
        foreach ($rows as $row) {
            $delivery = $row['outboxSource'] !== '' ? self::last($deliveries[$row['outboxSource']] ?? []) : null;
            $out[] = new RecipientStatus(
                $row['view'],
                $row['reason'],
                $delivery['state'] ?? null,
                $delivery['sent_at'] ?? null,
                $delivery['id'] ?? null,
            );
        }

        return $out;
    }

    // ── the job's pass ───────────────────────────────────────────────────

    /**
     * Starts the scheduled sends whose time has come (the freeze, decision 4) and finishes freezes
     * a dead process left. A send the list refuses at its due time (`ChecksParameters`, a throwing
     * source, nobody left) stays `scheduled` and is tried again next pass — the status card shows
     * it overdue; the operator takes it back with «Planung aufheben».
     *
     * @param \Closure(string): void $log
     * @return int sends started
     */
    public function startDue(\DateTimeImmutable $now, \Closure $log): int
    {
        $started = 0;
        foreach ($this->newsletters()->dueScheduledIds($now) as $id) {
            $newsletter = $this->newsletters()->fresh($id);
            try {
                $this->freeze($id, NewsletterView::STATE_SCHEDULED, $newsletter?->getRedirectTo() ?? '', $newsletter?->getUpdatedBy() ?? self::SYSTEM, $now);
                $started++;
            } catch (SendRefused $e) {
                $log("newsletter {$id}: scheduled send not started — " . $e->getMessage());
            }
        }
        foreach ($this->newsletters()->interruptedFreezeIds($now->modify('-' . self::FREEZE_GRACE . ' seconds')) as $id) {
            $log("newsletter {$id}: an interrupted freeze finished");
            $this->finishFreeze($id, $now);
            $started++;
        }

        return $started;
    }

    /** @return list<int> the newsletters `sending` now, oldest first — each gets its step */
    public function sendingIds(): array
    {
        return $this->newsletters()->idsInState(NewsletterView::STATE_SENDING);
    }

    /**
     * One pass over ONE sending newsletter: settle, pace, queue, events (see the class doc).
     *
     * @param \Closure(): bool $hasTimeLeft asked before each render
     * @return array{queued: int, refused: int, waiting: int, sent: bool}
     */
    public function step(int $newsletterId, \DateTimeImmutable $now, \Closure $hasTimeLeft): array
    {
        $result     = ['queued' => 0, 'refused' => 0, 'waiting' => 0, 'sent' => false];
        $newsletter = $this->newsletters()->fresh($newsletterId);
        if ($newsletter === null || $newsletter->getState() !== NewsletterView::STATE_SENDING) {
            return $result;
        }
        $pendingBefore = $this->recipients()->countByState($newsletterId)[RecipientView::STATE_PENDING];
        $waiting       = $this->settle($newsletterId);
        $room          = $this->settings->batchSize - $waiting;
        if ($pendingBefore > 0 && $room > 0) {
            [$queued, $refused] = $this->queueChunk($newsletter, $room, $hasTimeLeft);
            $result['queued']   = $queued;
            $result['refused']  = $refused;
            $waiting           += $queued;
        }
        $result['waiting'] = $waiting;

        $counts = $this->recipients()->countByState($newsletterId);
        if ($pendingBefore > 0 && $counts[RecipientView::STATE_PENDING] === 0) {
            $this->announce(NewsletterEvent::QUEUED, $newsletterId);
        }
        if ($counts[RecipientView::STATE_PENDING] === 0 && $counts[RecipientView::STATE_QUEUED] === 0) {
            $result['sent'] = $this->finishIfDone($newsletterId, $now);
        } elseif ($waiting > 0) {
            // Decision 7: keep the outbox job queued — an entry removed by hand or failed three times
            // would leave the newsletter's mails waiting for ever.
            $this->outbox->ensureJobQueued($newsletter->getUpdatedBy());
        }

        return $result;
    }

    /**
     * Closes the sends whose recipient links end now (`links_until` passed).
     *
     * @return int closed
     */
    public function closeDue(\DateTimeImmutable $now): int
    {
        $closed = 0;
        foreach ($this->newsletters()->dueToCloseIds($now) as $id) {
            $this->close($id, self::SYSTEM, $now);
            $closed++;
        }

        return $closed;
    }

    // ── internals ────────────────────────────────────────────────────────

    /**
     * The freeze (see the class doc). $fromState `draft` (send now) or `scheduled` (due time).
     *
     * @return int frozen rows
     * @throws SendRefused list problems, or the claim was lost (another click, the job, a «Planung aufheben»)
     */
    private function freeze(int $id, string $fromState, string $redirectTo, string $actor, \DateTimeImmutable $now, ?SenderIdentity $sender = null, ?int $senderUserId = null): int
    {
        $newsletter = $this->newsletters()->fresh($id) ?? throw new \OutOfBoundsException("No newsletter {$id}.");
        [$candidates, $problems] = $this->check->drafts()->listCheck($newsletter);
        if ($problems !== []) {
            throw new SendRefused($problems);
        }
        $this->em->getTransaction(NewsletterRecipient::class)->run(function () use ($id, $fromState, $redirectTo, $actor, $now, $candidates, $sender, $senderUserId): void {
            if (!$this->newsletters()->claimFreeze($id, $fromState, $redirectTo, $actor, $now, $sender, $senderUserId)) {
                throw new SendRefused(['Der Versand dieses Newsletters hat schon begonnen, oder er ist nicht mehr ' . ($fromState === NewsletterView::STATE_DRAFT ? 'ein Entwurf.' : 'geplant.')]);
            }
            foreach ($candidates as $candidate) {
                $this->em->persist(new NewsletterRecipient($id, $candidate, $now));
            }
        });
        $this->finishFreeze($id, $now);

        return count($candidates);
    }

    /** After the frozen rows are committed: the `recipients-frozen` listeners, THEN `sending` (addendum 1). */
    private function finishFreeze(int $id, \DateTimeImmutable $now): void
    {
        $this->announce(NewsletterEvent::RECIPIENTS_FROZEN, $id);
        $this->newsletters()->startSending($id, $now);
    }

    /**
     * Step 1 of the pass: the queued recipients settled from their outbox rows.
     *
     * @param string $cancelled the reason of a recipient whose outbox row was cancelled — {@see ABORTED}
     *                          («Versand abbrechen», the job), {@see CLOSED} from {@see close()}
     * @return int mails of this newsletter still waiting in the outbox (queued or being sent)
     */
    private function settle(int $id, string $cancelled = self::ABORTED): int
    {
        $rows = $this->recipients()->rowsIn($id, [RecipientView::STATE_QUEUED]);
        if ($rows === []) {
            return 0;
        }
        $deliveries = $this->outboxMails()->deliveriesOf(array_map(static fn(array $r): string => $r['outboxSource'], $rows));
        $waiting    = 0;
        foreach ($rows as $row) {
            $delivery = self::last($deliveries[$row['outboxSource']] ?? []);
            $state    = $delivery['state'] ?? null;
            match ($state) {
                OutboxMail::STATE_QUEUED, OutboxMail::STATE_SENDING => $waiting++,
                OutboxMail::STATE_SENT      => $this->recipients()->settle($row['view']->id, RecipientView::STATE_SENT, ''),
                OutboxMail::STATE_CANCELLED => $this->recipients()->settle($row['view']->id, RecipientView::STATE_FAILED, $cancelled),
                OutboxMail::STATE_FAILED    => $this->recipients()->settle($row['view']->id, RecipientView::STATE_FAILED, $this->failure((int) $delivery['id'])),
                default                     => $this->recipients()->settle($row['view']->id, RecipientView::STATE_FAILED, self::OUTBOX_GONE),
            };
        }

        return $waiting;
    }

    /**
     * Steps 3: up to $room pending recipients into the outbox.
     *
     * @return array{0: int, 1: int} [queued, refused]
     */
    private function queueChunk(Newsletter $newsletter, int $room, \Closure $hasTimeLeft): array
    {
        $id      = (int) $newsletter->getId();
        $rows    = $this->recipients()->rowsIn($id, [RecipientView::STATE_PENDING], $room);
        $sources = [];
        foreach ($rows as $row) {
            $sources[$row['view']->id] = $row['outboxSource'] !== '' ? $row['outboxSource'] : self::firstSource($id, $row['view']->id);
        }
        // Idempotent (decision 7): a source the outbox already knows was queued by a pass that died
        // before it marked the row — mark it now, never queue it twice.
        $known   = $this->outboxMails()->deliveriesOf(array_values($sources));
        $queued  = 0;
        $refused = 0;
        $render  = [];
        foreach ($rows as $row) {
            $rid = $row['view']->id;
            if (isset($known[$sources[$rid]])) {
                $queued += $this->recipients()->markQueued($rid, $sources[$rid]) ? 1 : 0;
            } else {
                $render[] = $row['view'];
            }
        }

        // The gate asked again per recipient: an answer since the freeze counts, and so does a row that a
        // release before ADR-063 froze — hence the records first (a consent of a contact is carried over).
        if ($render !== []) {
            $this->records()->reconcile();
        }
        $suppressed = $this->exclusions->refusals(array_map(static fn(RecipientView $r): string => $r->email, $render), $newsletter->getKind());
        $renderer   = $this->check->drafts()->renderer();
        $drafts     = [];
        $owners     = [];
        foreach ($render as $recipient) {
            if (isset($suppressed[mb_strtolower(trim($recipient->email))])) {
                $this->recipients()->markExcluded($recipient->id, $suppressed[mb_strtolower(trim($recipient->email))]);
                continue;
            }
            if (!$hasTimeLeft()) {
                break;   // the rest stays pending for the next pass
            }
            try {
                $draft = $this->draft($newsletter, $recipient, $renderer, $sources[$recipient->id]);
            } catch (RecipientNotSendable $e) {
                $refused += $this->recipients()->markRefused($recipient->id, $e->getMessage()) ? 1 : 0;
                continue;
            }
            if (($problems = $this->outbox->problems($draft)) !== []) {
                $refused += $this->recipients()->markRefused($recipient->id, RecipientNotSendable::PREFIX . implode(' ', $problems)) ? 1 : 0;
                continue;
            }
            $drafts[] = $draft;
            $owners[] = $recipient->id;
        }

        // queueBatch() stays all-or-nothing; the pre-check above makes a refusal here a rare race
        // (a door or a provider changed) — the refused ones are marked and the rest queued again.
        while ($drafts !== []) {
            try {
                $this->outbox->queueBatch($drafts, $newsletter->getUpdatedBy());
                break;
            } catch (InvalidOutboxMailException $e) {
                foreach ($e->errors as $index => $messages) {
                    $refused += $this->recipients()->markRefused($owners[$index], RecipientNotSendable::PREFIX . implode(' ', $messages)) ? 1 : 0;
                    unset($drafts[$index], $owners[$index]);
                }
                $drafts = array_values($drafts);
                $owners = array_values($owners);
            }
        }
        foreach ($owners as $rid) {
            if ($this->recipients()->markQueued($rid, $sources[$rid])) {
                $queued++;
            } else {
                // «Versand abbrechen» / close() stopped the row while it was rendered: take it back.
                $this->outbox->cancelWaiting([$sources[$rid]]);
            }
        }

        return [$queued, $refused];
    }

    /** One recipient's outbox draft. @throws RecipientNotSendable */
    private function draft(Newsletter $newsletter, RecipientView $recipient, NewsletterRenderer $renderer, string $source): OutboxDraft
    {
        $mail  = $renderer->render($newsletter, $recipient);
        $draft = OutboxDraft::html($recipient->email, $mail->subject, $mail->html, $recipient->name)
            ->withText($mail->text)
            ->withSource($source);
        if ($mail->listUnsubscribe !== '') {
            $draft = $draft->withListUnsubscribe($mail->listUnsubscribe);
        }
        if (preg_match(self::LANGUAGE, $recipient->language) === 1) {
            $draft = $draft->withLanguage($recipient->language);
        }
        if ($newsletter->getRedirectTo() !== '') {
            $draft = $draft->withRedirect($newsletter->getRedirectTo());   // the stamp of the click (decision 12)
        }
        if ($newsletter->getSenderEmail() !== '') {
            // The identity stored at the click — a re-send and «Versand fortsetzen» keep it (NEWSLETTER-SENDER-001).
            $draft = $draft->withSender(new SenderIdentity($newsletter->getSenderName(), $newsletter->getSenderEmail()), $newsletter->getSenderUserId());
        }

        return $draft;
    }

    /** `sending → sent` when every recipient is settled; the `sent` event once. */
    private function finishIfDone(int $id, \DateTimeImmutable $now): bool
    {
        $counts = $this->recipients()->countByState($id);
        if ($counts[RecipientView::STATE_PENDING] > 0 || $counts[RecipientView::STATE_QUEUED] > 0) {
            return false;
        }
        $outcome = $this->newsletters()->markSent($id, $now);
        if ($outcome === 'first') {
            $this->announce(NewsletterEvent::SENT, $id);
        }

        return $outcome !== '';
    }

    /** @return list<string> the outbox sources of the recipients still queued */
    private function waitingSources(int $id): array
    {
        return array_values(array_filter(array_map(
            static fn(array $r): string => $r['outboxSource'],
            $this->recipients()->rowsIn($id, [RecipientView::STATE_QUEUED])
        )));
    }

    /** The outbox's last error of a failed mail, as the recipient's reason. */
    private function failure(int $outboxId): string
    {
        $error = trim((string) $this->outboxMails()->fresh($outboxId)?->getLastError());

        return $error !== '' ? self::OUTBOX_FAILED . ': ' . $error : self::OUTBOX_FAILED . '.';
    }

    private function refuseUnlessSent(int $id): void
    {
        $state = $this->newsletters()->fresh($id)?->getState();
        if ($state === NewsletterView::STATE_CLOSED) {
            throw new SendRefused(['Der Newsletter ist abgeschlossen — es wird nichts mehr gesendet.']);
        }
        if ($state !== NewsletterView::STATE_SENDING && $state !== NewsletterView::STATE_SENT) {
            throw new SendRefused(['Der Newsletter wurde noch nicht gesendet.']);
        }
    }

    private function announce(string $event, int $id): void
    {
        $newsletter = $this->newsletters()->fresh($id);
        if ($newsletter !== null) {
            $this->listeners->announce(new NewsletterEvent($event, $newsletter->view()));
        }
    }

    private function ensureJobQueued(string $actor): void
    {
        // The job runs every minute on its schedule; an entry now spares the wait for the next slot.
        $jobs = $this->jobs ??= new JobQueue($this->em);
        if (!$jobs->hasOpenEntry(NewsletterJob::KEY)) {
            $jobs->enqueue(NewsletterJob::KEY, [],$actor !== '' ? $actor : self::SYSTEM);
        }
    }

    /** `newsletter:<id>/<recipientId>` — the first attempt. */
    public static function firstSource(int $newsletterId, int $recipientId): string
    {
        return self::SOURCE_PREFIX . $newsletterId . '/' . $recipientId;
    }

    /** The source of the next attempt after $current: `…/<recipientId>/2`, `/3`, … */
    public static function nextSource(int $newsletterId, int $recipientId, string $current): string
    {
        $first   = self::firstSource($newsletterId, $recipientId);
        $attempt = preg_match('~^' . preg_quote($first, '~') . '/(\d+)$~', $current, $m) === 1 ? (int) $m[1] : 1;

        return $first . '/' . ($attempt + 1);
    }

    /** @param list<array<string, mixed>> $deliveries @return array<string, mixed>|null */
    private static function last(array $deliveries): ?array
    {
        return $deliveries === [] ? null : $deliveries[array_key_last($deliveries)];
    }

    private function records(): MarketingRecords
    {
        return $this->records ??= new MarketingRecords($this->em, new QueuedMails($this->em, $this->outbox));
    }

    private function idOf(Newsletter $newsletter): int
    {
        return $newsletter->getId() ?? throw new \InvalidArgumentException('The newsletter is not stored yet.');
    }

    private function newsletters(): NewsletterRepository
    {
        return $this->em->getRepository(Newsletter::class);
    }

    private function recipients(): NewsletterRecipientRepository
    {
        return $this->em->getRepository(NewsletterRecipient::class);
    }

    private function outboxMails(): OutboxMailRepository
    {
        return $this->em->getRepository(OutboxMail::class);
    }
}
