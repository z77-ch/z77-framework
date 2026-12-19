<?php

namespace Z77\Module\Newsletter\SignUp;

use Z77\Core\DI;
use Z77\Module\Mailing\Outbox\InvalidOutboxMailException;
use Z77\Module\Mailing\Outbox\OutboxDraft;
use Z77\Module\Mailing\Outbox\OutboxService;
use Z77\Module\Newsletter\Marketing\MarketingRecords;
use Z77\Module\Newsletter\Marketing\UndeliverableVeto;
use Z77\Module\Newsletter\SignUp\Entities\SignUpMail;
use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest as SignUpRequestRow;
use Z77\Module\Newsletter\SignUp\Repositories\SignUpMailRepository;
use Z77\Module\Newsletter\SignUp\Repositories\SignUpRequestRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Mail\MailDoor;
use Z77\Shared\Mail\Message;

/**
 * The request service of the public sign-up (ADR-064; build plan `newsletter-sign-up-bauplan.md` stage 3).
 *
 *   - {@see request()} — the one call a sign-up form makes (sign-up contract v1, plan §4): stores a REQUEST
 *     and decides about the confirmation mail. It returns nothing the visitor could be told (decision 9):
 *     a known address, an undeliverable one, one over the cap and a test door without a redirect all take
 *     the same path and end the same way;
 *   - {@see resolve()} — the request a confirmation link names (the confirmation pages);
 *   - {@see confirm()} — the person's click on that page (stage 4): records it, then runs the hand-over;
 *   - {@see resend()} — the operator queues the mail once more (owner Q6), counted against the cap;
 *   - {@see release()} — the operator confirms a request whose click is missing, with a typed origin (stage 5);
 *   - {@see repeat()} / {@see discard()} — what he can do with a request whose hand-over failed (stage 5).
 *
 * Click, release and repeat each claim the row, then run the same {@see handOver()}. WHO may do the operator's
 * steps is the config's role per controller action (plan S11), checked before they are called.
 * Every {@see request()} also sweeps up to {@see SWEEP} overdue requests (decision 19, stage 7).
 *
 * The mail goes through the outbox (decision 6, owner Q10) with the actor `signup` and the source
 * `signup:<request id>/<n>`, from the installation's default sender, without `List-Unsubscribe` (it is no
 * advertising). It carries fixed text from {@see SignUpTexts} and the link — no payload value and no typed
 * name (decision 5). Its retry on Service › Postausgang is checked by {@see SignUpRetryVeto}.
 *
 * Called inside a guest request: no session, no current user is read. A hand-over key that is not
 * registered is a programming error and throws (decision 15); everything about the address is decided
 * silently and recorded on the request's `mail_note`.
 */
final class SignUpRequests
{
    /** The outbox actor and the prefix of the outbox source (`signup:<id>/<n>`). */
    public const ACTOR = 'signup';

    /**
     * The confirmation page and its POST — the reserved routes of `newsletterConfig` (the harness fences the
     * two in step): the mail's link and the page's addresses from one place.
     */
    public const PAGE = '/bestaetigung/{token}';
    public const POST = '/bestaetigung/bestaetigen/{token}';

    /** {@see confirm()}: this call recorded the click; how the hand-over ended is on the request. */
    public const CONFIRMED = 'confirmed';
    /** {@see confirm()}: the request was confirmed before — nothing written. */
    public const ALREADY   = 'already';
    /** {@see confirm()}: the link's validity is over — nothing written. */
    public const EXPIRED   = 'expired';
    /** {@see confirm()}: no such link — nothing written. */
    public const INVALID   = 'invalid';

    /**
     * An identical submit gets the mail of its open request again at the earliest this many seconds after the
     * last one — whatever the hand-over's cap allows: a double click is one mail for a shop's higher cap too.
     */
    public const MAIL_AGAIN_SECONDS = 86400;

    /** Overdue requests one new request deletes — the job `signup-retention` takes the rest. */
    public const SWEEP = 100;

    public const TEMPLATE = 'emails/signUpConfirmation';
    public const TEMPLATE_NAMESPACE = 'Z77\\Module\\Newsletter';

    /** The keys of {@see SignUpTexts} the mail renders, in the template's order. */
    private const MAIL_TEXTS = ['greeting' => 'mailGreeting', 'lead' => 'mailLead', 'button' => 'mailButton',
        'fallback' => 'mailFallback', 'validity' => 'mailValidity', 'ignore' => 'mailIgnore'];

    private const GONE             = 'Diese Anmeldung gibt es nicht mehr.';
    private const CONFIRMED_BEFORE = 'Diese Anmeldung ist schon bestätigt.';

    /**
     * Why the operator's resend queued no mail — by the mail note it would have left (German, for the operator).
     * The cap's sentence names the time: {@see resendSentence()}.
     */
    private const RESEND_REFUSALS = [
        SignUpRequestRow::MAIL_NOTE_UNDELIVERABLE => 'Keine Mail gesendet: Die Adresse ist als unzustellbar gesperrt.',
        SignUpRequestRow::MAIL_NOTE_DOOR          => 'Keine Mail gesendet: Auf dieser Installation (Testbetrieb) ist keine Umleitungsadresse gesetzt (mail.redirectAllTo).',
        SignUpRequestRow::MAIL_NOTE_OUTBOX        => 'Keine Mail gesendet: Der Postausgang hat die Mail nicht angenommen.',
    ];

    /**
     * @param string $baseUrl      `CANONICAL_BASE_URL` — the link's origin; '' = no link can be built, no mail
     * @param string $mailLanguage the language the mail's frame renders in (its closing note) — the
     *                             installation's default, the language the texts are written in
     * @param MarketingRecords|null $records the instance every hand-over gets, with the writers' lock around it
     *                             (plan §2.1); null = the installation's, built when the first hand-over runs
     */
    public function __construct(
        private UnifiedEntityManager $em,
        private SignUpHandOvers $handOvers,
        private SignUpTexts $texts,
        private OutboxService $outbox,
        private MailVeto $veto,
        private MailDoor $door,
        private string $baseUrl,
        private string $mailLanguage = 'de',
        private ?MarketingRecords $records = null,
    ) {
        $this->baseUrl = rtrim(trim($baseUrl), '/');
    }

    /**
     * The installation's service: the registry and the texts of every module, the outbox and the mail
     * door of this process, the suppression list's veto (plan S7 — the newsletter's part, handed in here).
     */
    public static function create(): self
    {
        $modules = DI::getModuleManager();
        $em      = DI::getUnifiedEntityManager();
        $door    = MailDoor::current();

        return new self(
            $em,
            SignUpHandOvers::fromModules($modules),
            SignUpTexts::fromModules($modules),
            new OutboxService($em, null, null, null, $door),
            UndeliverableVeto::create(),
            $door,
            defined('CANONICAL_BASE_URL') ? (string) CANONICAL_BASE_URL : '',
            DI::getI18n()->getDefaultLanguage(),
        );
    }

    /**
     * A valid submit of a sign-up form. Behind the lock of the address (plan S6) and in ONE unit of work:
     * an identical submit whose request is still open → no second request, at most its mail again
     * ({@see mailAgain()}, decision 2); else a new `pending` request
     * whose link is valid for the hand-over's `linkHours()`, then the mail — not to an address the
     * installation marked undeliverable (decision 11), not over the hand-over's cap (decision 14), not when
     * the outbox refuses it (a test door without `mail.redirectAllTo`); the reason is the request's
     * `mail_note`, for the operator. The caller learns nothing: the form answers every submit the same (decision 9).
     *
     * @param string               $email    as typed — trimmed and lower-cased here
     * @param string               $language the language of the submit ('' = none known)
     * @param array<string, mixed> $payload  the validated field values of the form (JSON-encodable)
     * @throws \InvalidArgumentException the hand-over key is not registered (decision 15 — a programming error)
     */
    public function request(string $handOverKey, string $email, string $language, array $payload): void
    {
        $handOver = $this->handOvers->get($handOverKey)
            ?? throw new \InvalidArgumentException("There is no sign-up hand-over '{$handOverKey}' (signUpHandOvers).");
        $email    = mb_strtolower(trim($email));
        $hash     = self::payloadHash($handOverKey, $email, $payload);
        $requests = $this->requests();
        $locked   = $requests->lockAddress($email);
        try {
            $this->em->getTransaction(SignUpRequestRow::class)->run(function () use ($handOver, $handOverKey, $email, $language, $payload, $hash, $requests): void {
                $now = self::now();
                $open = $requests->openIdentical($hash, $now);
                if ($open !== null) {
                    $this->mailAgain($open, $handOver, $now);

                    return;
                }
                $row = new SignUpRequestRow(
                    $handOverKey, $email, $language, $payload, $hash, RequestTokens::newSecret(),
                    $now, $now->modify('+' . $handOver->linkHours() . ' hours')
                );
                $this->em->persist($row);
                $this->em->flush();

                $note = $this->refusalNote($row, $handOver, $now) ?? $this->queueMail($row, $handOver, $now, self::ACTOR);
                if ($note !== '') {
                    $requests->noteMail((int) $row->getId(), $note, $now);
                }
            });
        } finally {
            if ($locked) {
                $requests->unlockAddress($email);
            }
        }
        $this->sweepOverdue();
    }

    /**
     * The identical submit of a request that is still open (decision 2, addendum 2026-12-19): the person tries
     * again because she has no mail — she gets it again, when the last one is {@see MAIL_AGAIN_SECONDS} old (or
     * none ever went) and neither the veto nor the hand-over's cap holds it back. The link is the SAME one (it is
     * derived from the request), valid for `linkHours()` from now: one door, open as long as the newest mail
     * says. Without a mail nothing is written — neither the end of the link nor the mail note. Queued by
     * {@see ACTOR}: the form asked for it, no operator. Inside the caller's unit of work and address lock.
     */
    private function mailAgain(int $id, SignUpHandOver $handOver, \DateTimeImmutable $now): void
    {
        $requests = $this->requests();
        if (!$requests->lockOpen($id, $now)) {
            return;   // clicked or released this very moment
        }
        $row   = $requests->fresh($id) ?? throw new \LogicException("Sign-up request {$id} is locked but not there.");
        $times = $this->mails()->timesOf($id);
        if ($times !== [] && max($times) > $now->modify('-' . self::MAIL_AGAIN_SECONDS . ' seconds')) {
            return;
        }
        if ($this->refusalNote($row, $handOver, $now) !== null) {
            return;
        }
        $until = max($row->getExpiresAt(), $now->modify('+' . $handOver->linkHours() . ' hours'));   // never shorter than a mail before said
        if ($this->queueMail($row, $handOver, $now, self::ACTOR, $until) === '') {
            $requests->renewLink($id, $until, $now);
        }
    }

    /**
     * The sweep of every new request (decision 19): the table stays clean while the job `signup-retention` is
     * off. After the request's own unit and lock, in statements of its own; it never spoils the submit — the
     * request is stored and its mail queued, so a failure is logged and left to the next one. Inside a
     * caller's open unit of work it does nothing: it would hold its locks until the caller commits.
     */
    private function sweepOverdue(): void
    {
        if ($this->em->getTransaction(SignUpRequestRow::class)->isOpen()) {
            return;
        }
        try {
            $this->requests()->deleteOverdue(self::now(), self::SWEEP);
        } catch (\Throwable $e) {
            error_log('SignUpRequests: the sweep of overdue sign-up requests failed — ' . $e->getMessage());
        }
    }

    /**
     * The request a confirmation link names — as the database has it now, expired or not.
     *
     * @return SignUpRequestRow|null null: malformed, unknown, deleted, or a token this request's secret did not sign
     */
    public function resolve(string $token): ?SignUpRequestRow
    {
        $id = RequestTokens::requestId($token);
        if ($id === null) {
            return null;
        }
        $row = $this->requests()->fresh($id);

        return $row !== null && (new RequestTokens($row->getSecret()))->matches($token) ? $row : null;
    }

    /**
     * The person's CLICK (ADR-064 decisions 3, 7 and 18; build plan §2.1) — the POST of the confirmation page,
     * with the token as its only authority. Three units of work, in this order:
     *
     *   1. the click: `pending` → `confirmed`, only while the link is valid, committed on its own — of two
     *      POSTs at once one owns the request, and nothing after it can lose the click;
     *   2. + 3. the hand-over and its end: {@see handOver()}.
     *
     * A call that finds the request confirmed before writes nothing (owner Q12); while the other POST's
     * hand-over is still running it waits for it, so that a double click reads the result and not the
     * moment in between.
     *
     * MUST NOT be called inside an open unit of work — the click would not be committed before the hand-over.
     *
     * @return string {@see CONFIRMED} | {@see ALREADY} | {@see EXPIRED} | {@see INVALID}
     * @throws \Throwable only when the click itself could not be stored; a failing hand-over never throws here
     */
    public function confirm(string $token): string
    {
        $row = $this->resolve($token);
        if ($row === null) {
            return self::INVALID;
        }
        $id = (int) $row->getId();
        if ($this->requests()->claimClick($id, self::ACTOR, self::now())) {
            $this->handOver($id);

            return self::CONFIRMED;
        }
        $current = $this->requests()->fresh($id);
        if ($current === null) {
            return self::INVALID;
        }
        if ($current->getState() === SignUpRequestRow::STATE_PENDING) {
            return self::EXPIRED;
        }
        if ($current->getState() === SignUpRequestRow::STATE_CONFIRMED) {
            $this->records()->exclusively(static fn(): bool => true);   // the running hand-over holds this lock
        }

        return self::ALREADY;
    }

    /** The registered hand-over of a request; null = not registered any more. */
    public function handOverOf(SignUpRequestRow $request): ?SignUpHandOver
    {
        return $this->handOvers->get($request->getHandOverKey());
    }

    /**
     * «Mail erneut senden …» (owner Q6): the same link once more — only while the request is `pending` and
     * its link valid, and counted against the hand-over's cap like every confirmation mail; the undeliverable
     * veto holds as for a submit. Behind the address's lock and in one unit of work; a refusal writes nothing.
     * The outbox row names $actor as the one who queued it.
     *
     * @throws SignUpRefused the reason, German, for the operator
     */
    public function resend(int $id, string $actor): void
    {
        $row      = $this->requests()->fresh($id) ?? throw new SignUpRefused(self::GONE);
        $handOver = $this->registered($row);
        $requests = $this->requests();
        $locked   = $requests->lockAddress($row->getEmail());
        try {
            $this->em->getTransaction(SignUpRequestRow::class)->run(function () use ($id, $row, $handOver, $requests, $actor): void {
                $now = self::now();
                if (!$requests->claimResend($id, $now)) {
                    throw new SignUpRefused(self::notOpenSentence($requests->fresh($id)));
                }
                $note = $this->refusalNote($row, $handOver, $now) ?? $this->queueMail($row, $handOver, $now, $actor);
                if ($note !== '') {
                    throw new SignUpRefused($this->resendSentence($row, $handOver, $note, $now));
                }
            });
        } finally {
            if ($locked) {
                $requests->unlockAddress($row->getEmail());
            }
        }
    }

    /**
     * Why {@see resend()} would refuse this request now — the window says it before it asks (board 4e). The
     * step checks again; what only the outbox can tell is known then.
     *
     * @return string|null the sentence; null = a mail may go
     */
    public function resendRefusal(SignUpRequestRow $row): ?string
    {
        $now = self::now();
        if ($row->getState() !== SignUpRequestRow::STATE_PENDING || $row->getExpiresAt() <= $now) {
            return self::notOpenSentence($row);
        }
        $handOver = $this->handOverOf($row);
        if ($handOver === null) {
            return self::unregisteredSentence($row);
        }
        $note = $this->refusalNote($row, $handOver, $now);

        return $note === null ? null : $this->resendSentence($row, $handOver, $note, $now);
    }

    /**
     * «Freigeben …» (owner Q6 b, decision 12): the operator confirms a request whose click is missing — also one
     * whose link has expired (decision 8) — where the hand-over allows it, with the origin he typed. Like the
     * click: the release is committed on its own, then {@see handOver()} runs and tells the hand-over that the
     * OPERATOR confirmed. The hand-over may refuse (a recorded «no», an undeliverable address); the request then
     * ends `handed_over` with `refused` and the reason, as every refusal does (decision 18).
     *
     * MUST NOT be called inside an open unit of work.
     *
     * @param string $origin where the release comes from («Telefon vom 18.12.») — mandatory
     * @param string $actor  the signed-in operator
     * @return SignUpRequestRow the request as the hand-over left it: done, refused or failed
     * @throws SignUpRefused nothing written: gone, confirmed before, no release for this hand-over, no origin
     */
    public function release(int $id, string $origin, string $actor): SignUpRequestRow
    {
        $row     = $this->requests()->fresh($id) ?? throw new SignUpRefused(self::GONE);
        $refusal = $this->releaseRefusal($row);
        if ($refusal !== null) {
            throw new SignUpRefused($refusal);
        }
        $origin = trim(mb_scrub($origin, 'UTF-8'));
        if ($origin === '') {
            throw new SignUpRefused('Bitte angeben, woher die Freigabe kommt.', SignUpRefused::FIELD_ORIGIN);
        }
        if (mb_strlen($origin) > SignUpRequestRow::ORIGIN_LENGTH) {
            throw new SignUpRefused('Bitte kürzer fassen: höchstens ' . SignUpRequestRow::ORIGIN_LENGTH . ' Zeichen.', SignUpRefused::FIELD_ORIGIN);
        }
        if (!$this->requests()->claimRelease($id, $origin, mb_substr($actor, 0, SignUpRequestRow::ACTOR_LENGTH), self::now())) {
            throw new SignUpRefused($this->requests()->fresh($id) === null ? self::GONE : self::CONFIRMED_BEFORE);
        }

        return $this->outcome($id);
    }

    /** Why this request cannot be released — null = it can ({@see release()} checks the same, then the origin). */
    public function releaseRefusal(SignUpRequestRow $row): ?string
    {
        if ($row->getState() !== SignUpRequestRow::STATE_PENDING) {
            return self::CONFIRMED_BEFORE;
        }
        $handOver = $this->handOverOf($row);
        if ($handOver === null) {
            return self::unregisteredSentence($row);
        }

        return $handOver->allowsRelease() ? null : 'Eine Anmeldung für «' . $handOver->title() . '» lässt sich hier nicht freigeben — nur die Person selbst kann sie bestätigen.';
    }

    /**
     * «Nochmals versuchen …»: runs the hand-over of a request with the status {@see SignUpStatus::ERROR} once more.
     * Who confirmed, when and from where stays what it was. MUST NOT be called inside an open unit of work.
     *
     * @return SignUpRequestRow the request as the hand-over left it: done, refused or failed again
     * @throws SignUpRefused nothing written: gone, done, not confirmed, or another attempt is under way
     */
    public function repeat(int $id): SignUpRequestRow
    {
        if (!$this->requests()->claimRepeat($id, self::now())) {
            throw new SignUpRefused($this->noErrorSentence($id));
        }

        return $this->outcome($id);
    }

    /**
     * «Verwerfen …»: deletes a request with the status {@see SignUpStatus::ERROR} and its mail rows, in one unit
     * of work. What a failed run of the hand-over wrote was rolled back with it.
     *
     * @throws SignUpRefused nothing written: gone, done, not confirmed, or another attempt is under way
     */
    public function discard(int $id): void
    {
        $this->em->getTransaction(SignUpRequestRow::class)->run(function () use ($id): void {
            if (!$this->requests()->discard($id, self::now())) {
                throw new SignUpRefused($this->noErrorSentence($id));
            }
            $this->mails()->removeOf($id);
        });
    }

    /** Runs the hand-over of a request just claimed and reads what became of it. */
    private function outcome(int $id): SignUpRequestRow
    {
        $this->handOver($id);

        return $this->requests()->fresh($id) ?? throw new SignUpRefused(self::GONE);
    }

    /** @throws SignUpRefused the hand-over of the request is not registered any more */
    private function registered(SignUpRequestRow $row): SignUpHandOver
    {
        return $this->handOverOf($row) ?? throw new SignUpRefused(self::unregisteredSentence($row));
    }

    private static function unregisteredSentence(SignUpRequestRow $row): string
    {
        return "Diese Anmeldung lässt sich nicht mehr bestätigen: «{$row->getHandOverKey()}» ist nicht mehr eingerichtet.";
    }

    /** Why no mail goes to a request that does not wait for its click. */
    private static function notOpenSentence(?SignUpRequestRow $current): string
    {
        return match (true) {
            $current === null                                        => self::GONE,
            $current->getState() !== SignUpRequestRow::STATE_PENDING => 'Diese Anmeldung ist schon bestätigt — eine Bestätigungsmail braucht es nicht mehr.',
            default                                                  => 'Der Link dieser Anmeldung ist abgelaufen — eine neue Mail würde denselben, abgelaufenen Link enthalten.',
        };
    }

    /** Why a request can be neither repeated nor discarded. */
    private function noErrorSentence(int $id): string
    {
        $current = $this->requests()->fresh($id);

        return match ($current?->getState()) {
            null                                => self::GONE,
            SignUpRequestRow::STATE_HANDED_OVER => 'Diese Anmeldung ist schon erledigt.',
            SignUpRequestRow::STATE_PENDING     => 'Diese Anmeldung ist noch nicht bestätigt.',
            default                             => 'Diese Anmeldung wird gerade angelegt — bitte in ein paar Minuten nochmals nachsehen.',
        };
    }

    /** The operator's sentence for a mail note; for the cap with the time from which a mail may go again (board 4e). */
    private function resendSentence(SignUpRequestRow $row, SignUpHandOver $handOver, string $note, \DateTimeImmutable $now): string
    {
        $reached = $note === SignUpRequestRow::MAIL_NOTE_CAP
            ? $this->mails()->reachedCap($row->getEmail(), $row->getHandOverKey(), $handOver->mailCap(), $now)
            : null;
        if ($reached === null) {
            return self::RESEND_REFUSALS[$note] ?? self::RESEND_REFUSALS[SignUpRequestRow::MAIL_NOTE_OUTBOX];
        }
        $window = match (true) {
            $reached['seconds'] === 3600     => 'in der letzten Stunde',
            $reached['seconds'] % 3600 === 0 => 'in den letzten ' . intdiv($reached['seconds'], 3600) . ' Stunden',
            default                          => 'in den letzten ' . (int) ceil($reached['seconds'] / 60) . ' Minuten',
        };

        return "An «{$row->getEmail()}» " . ($reached['mails'] === 1 ? "ging {$window} schon eine Bestätigungsmail" : "gingen {$window} schon {$reached['mails']} Bestätigungsmails")
            . '. Wieder möglich ab ' . $reached['free']->format('d.m.Y H:i') . '.';
    }

    /**
     * Runs the hand-over of a request its caller has CLAIMED: `confirmed`, with `attempts` raised by that
     * claim — the person's click, the operator's release or repeat. Who confirmed, the origin and the time
     * are read from the row. Units 2 and 3 of build plan §2.1:
     *
     *   2. behind the marketing records' writers' lock, taken BEFORE the transaction: what the hand-over
     *      writes, the result on the request and the emptied payload — all or nothing. The hand-over gets the
     *      same {@see MarketingRecords} instance, so its calls wait for no second lock;
     *   3. on any exception — also a hand-over that is not registered any more — a fresh unit: `failed` with
     *      the error for the operator; the click and the payload stay.
     *
     * Never throws because of the hand-over. A request left `confirmed` (the process died, unit 3 failed too)
     * is one the operator repeats. Both ends name the run's `attempts`: a run that was overtaken by a repeat
     * writes nothing.
     */
    private function handOver(int $id): void
    {
        $attempt = 0;
        try {
            $row = $this->requests()->fresh($id);
            if ($row === null || $row->getState() !== SignUpRequestRow::STATE_CONFIRMED) {
                return;
            }
            $attempt = $row->getAttempts();
            $records = $this->records();
            $records->exclusively(fn() => $this->em->getTransaction(SignUpRequestRow::class)->run(function () use ($id, $attempt, $row, $records): void {
                $handOver = $this->handOverOf($row)
                    ?? throw new \RuntimeException("«{$row->getHandOverKey()}» ist nicht mehr eingerichtet.");
                $result = $handOver->handOver(self::contractRequest($row), $records);
                if (!$this->requests()->finish($id, $attempt, $result->result, $result->text, self::now())) {
                    throw new \RuntimeException("Run {$attempt} was overtaken by another one — its writes are rolled back.");
                }
            }));
        } catch (\Throwable $e) {
            error_log("SignUpRequests: the hand-over of sign-up request {$id} failed — " . $e::class . ': ' . $e->getMessage());
            try {
                $error = trim($e->getMessage()) !== '' ? $e->getMessage() : $e::class;
                $this->em->getTransaction(SignUpRequestRow::class)->run(fn(): bool => $this->requests()->fail($id, $attempt, $error, self::now()));
            } catch (\Throwable $second) {
                error_log("SignUpRequests: sign-up request {$id} stays «confirmed», its failure could not be stored — " . $second::class . ': ' . $second->getMessage());
            }
        }
    }

    /** The confirmed row as the hand-over sees it: the origin is the request's own for a click, the typed one of a release. */
    private static function contractRequest(SignUpRequestRow $row): SignUpRequest
    {
        $id = (int) $row->getId();

        return new SignUpRequest(
            $id,
            $row->getEmail(),
            $row->getLanguage(),
            $row->getPayload(),
            $row->getConfirmedBy(),
            $row->getConfirmedBy() === SignUpRequest::PERSON ? self::ACTOR . ':' . $id : $row->getReleaseOrigin(),
            $row->getConfirmedAt() ?? throw new \LogicException("Sign-up request {$id} is confirmed without a time."),
            $row->getActor(),
        );
    }

    private function records(): MarketingRecords
    {
        return $this->records ??= MarketingRecords::create();
    }

    /**
     * The hash an identical submit is found by (decision 2): SHA-256 hex of the hand-over key, the address
     * (trimmed, lower-cased) and the CANONICAL payload — its keys sorted at every level (a list keeps its
     * order), JSON with unicode and slashes unescaped. Two submits that differ only in the order of their
     * fields are identical; `"1"` and `1` are not.
     *
     * @param array<string, mixed> $payload
     */
    public static function payloadHash(string $handOverKey, string $email, array $payload): string
    {
        return hash('sha256', $handOverKey . "\n" . mb_strtolower(trim($email)) . "\n"
            . json_encode(self::canonical($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /**
     * The reason no mail may go, before the outbox is asked: the address is undeliverable (decision 11) or
     * the hand-over's cap is reached in any of its windows (decision 14). null = a mail may go.
     */
    private function refusalNote(SignUpRequestRow $row, SignUpHandOver $handOver, \DateTimeImmutable $now): ?string
    {
        if ($this->veto->isUndeliverable($row->getEmail())) {
            return SignUpRequestRow::MAIL_NOTE_UNDELIVERABLE;
        }
        if ($this->mails()->capReached($row->getEmail(), $row->getHandOverKey(), $handOver->mailCap(), $now)) {
            return SignUpRequestRow::MAIL_NOTE_CAP;
        }

        return null;
    }

    /**
     * Queues the confirmation mail and counts it ({@see SignUpMail}); '' when queued, else the mail note.
     * The outbox joins the caller's unit of work; a draft it refuses writes nothing.
     *
     * @param string                  $actor the outbox row's «queued by»: `signup` for a submit, the operator for a resend
     * @param \DateTimeImmutable|null $until the end of the link the mail names; null = the row's
     */
    private function queueMail(SignUpRequestRow $row, SignUpHandOver $handOver, \DateTimeImmutable $now, string $actor, ?\DateTimeImmutable $until = null): string
    {
        $id = (int) $row->getId();
        if ($this->baseUrl === '') {
            error_log("SignUpRequests: no confirmation mail for sign-up request {$id} — CANONICAL_BASE_URL is empty, the link would point nowhere.");

            return SignUpRequestRow::MAIL_NOTE_OUTBOX;
        }
        $draft = $this->draft($row, $handOver, $until ?? $row->getExpiresAt())->withSource(self::ACTOR . ':' . $id . '/' . ($this->mails()->countOf($id) + 1));
        try {
            $this->outbox->queue($draft, $actor);
        } catch (InvalidOutboxMailException $e) {
            if ($this->isClosedDoor()) {
                return SignUpRequestRow::MAIL_NOTE_DOOR;
            }
            error_log("SignUpRequests: the outbox refused the confirmation mail of sign-up request {$id} — " . $e->getMessage());

            return SignUpRequestRow::MAIL_NOTE_OUTBOX;
        }
        $this->em->persist(new SignUpMail($id, $row->getEmail(), $row->getHandOverKey(), $now));
        $this->em->flush();

        return '';
    }

    /**
     * The mail: subject and body from {@see SignUpTexts} with the hand-over's title and the link's end, the
     * link — nothing the visitor typed, no `List-Unsubscribe`, no sender identity (the installation's).
     */
    private function draft(SignUpRequestRow $row, SignUpHandOver $handOver, \DateTimeImmutable $until): OutboxDraft
    {
        $values = [
            SignUpTexts::TITLE => $handOver->title(),
            SignUpTexts::UNTIL => $until->format('d.m.Y, H:i') . ' Uhr',
        ];
        $token = (new RequestTokens($row->getSecret()))->token((int) $row->getId());
        $texts = [];
        foreach (self::MAIL_TEXTS as $name => $key) {
            $texts[$name] = $this->texts->text($key, $values);
        }

        return OutboxDraft::template(
            $row->getEmail(),
            $this->texts->text('mailSubject', $values),
            self::TEMPLATE,
            self::TEMPLATE_NAMESPACE,
            [
                'title' => $handOver->title(),
                'url'   => $this->baseUrl . str_replace('{token}', rawurlencode($token), self::PAGE),
                'until' => $values[SignUpTexts::UNTIL],
                'texts' => $texts,
            ]
        )->withLanguage($this->mailLanguage);
    }

    /** A non-production door without a usable `mail.redirectAllTo` — the outbox refuses every draft there. */
    private function isClosedDoor(): bool
    {
        if ($this->door->isProduction()) {
            return false;
        }
        try {
            (new Message())->to($this->door->redirectAllTo());
        } catch (\InvalidArgumentException) {
            return true;
        }

        return false;
    }

    /** @param array<mixed> $value */
    private static function canonical(array $value): array
    {
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(static fn(mixed $v): mixed => is_array($v) ? self::canonical($v) : $v, $value);
    }

    private static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(date('Y-m-d H:i:s'));   // whole seconds, as the DATETIME columns hold them
    }

    private function requests(): SignUpRequestRepository
    {
        return $this->em->getRepository(SignUpRequestRow::class);
    }

    private function mails(): SignUpMailRepository
    {
        return $this->em->getRepository(SignUpMail::class);
    }
}
