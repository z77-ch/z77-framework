<?php

namespace Z77\Module\Mailing\Outbox;

use Z77\Core\DI;
use Z77\Module\Mailing\Attachments\AttachmentProviders;
use Z77\Module\Mailing\Entities\OutboxMail;
use Z77\Module\Mailing\Repositories\OutboxMailRepository;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Jobs\JobQueue;
use Z77\Shared\Mail\EmailMessage;
use Z77\Shared\Mail\EmailService;
use Z77\Shared\Mail\MailDoor;
use Z77\Shared\Mail\Message;

/**
 * The outbox's write side (owner 2026-10-22) — the ONE way an e-mail gets into
 * `mail_outbox`. It NEVER sends: sending is the `mail-outbox` job's
 * ({@see \Z77\Module\Mailing\Jobs\MailOutboxJob}), in throttled batches, under
 * the job lock. A request that queues 500 mails returns in milliseconds.
 *
 *   - {@see queueBatch()} — validates EVERY draft first (nothing is written
 *     when one is refused, {@see InvalidOutboxMailException} names each),
 *     renders the templates, writes all rows in ONE transaction under one
 *     batch id, then makes sure the job is queued;
 *   - {@see queue()} — one draft, a batch of one;
 *   - {@see retry()} / {@see cancel()} — the operator's two corrections, each
 *     a conditional transition ({@see OutboxMailRepository}); a retry first asks
 *     the {@see RetryVeto} of the mail's source prefix (MAILING-RETRY-VETO-001);
 *   - {@see cancelWaiting()} — the waiting mails of given sources, for a
 *     caller that withdraws what it queued (a closed newsletter);
 *   - {@see counts()} and {@see isJobQueued()} for the screen.
 *
 * Validation reuses the kernel `Message` rules (address syntax, no CR/LF in a
 * header) by feeding the values through a throwaway `Message` — the same
 * checks the job's real `Message` will apply, asked before anything is stored.
 *
 * The REDIRECT (ADR-062 decision 12) is decided here, at queue time, and
 * stamped on the row: a draft with `withRedirect()` goes to that address; any
 * other draft asks the {@see MailDoor} — on a non-production door (staging
 * host, DEBUG) it goes to `redirectAllTo` of the mail config, and without that
 * key it is refused. A redirected row keeps the address it was meant for in
 * `intended_recipient` and its subject says so (`[Test → <original>] `). A
 * draft has no Cc / Bcc, so the test inbox is the ONLY envelope recipient; a
 * Reply-To or sender identity stays (it receives nothing unless someone
 * answers). In-request mail (a login code, sent at once, never queued) does
 * not pass here and is not redirected.
 */
final class OutboxService
{
    /** The job's key in the module config `jobs` — enqueued here, executed by the runner only. */
    public const JOB_KEY = 'mail-outbox';

    private const LANGUAGE_PATTERN = '/^[a-z]{2}(-[A-Z]{2})?$/';

    /** Attachments per mail — a document mail carries one or two; a list longer than this is a bug upstream. */
    public const MAX_ATTACHMENTS = 20;

    public function __construct(
        private UnifiedEntityManager $em,
        private ?AttachmentProviders $providers = null,
        private ?EmailService $emailService = null,
        private ?JobQueue $jobs = null,
        private ?MailDoor $door = null,
        private ?RetryVetoes $retryVetoes = null,
    ) {
    }

    /** @throws InvalidOutboxMailException */
    public function queue(OutboxDraft $draft, string $actor): OutboxMail
    {
        return $this->queueBatch([$draft], $actor)[0];
    }

    /**
     * All drafts or none, one batch id, one transaction; then the job is queued
     * (unless it already waits or runs). The returned rows are `queued`, due now.
     *
     * @param list<OutboxDraft> $drafts
     * @return list<OutboxMail>
     * @throws InvalidOutboxMailException at least one draft is refused — nothing written
     */
    public function queueBatch(array $drafts, string $actor): array
    {
        if ($drafts === []) {
            return [];
        }
        $errors = [];
        foreach (array_values($drafts) as $index => $draft) {
            if (!$draft instanceof OutboxDraft) {
                throw new \InvalidArgumentException('queueBatch() takes OutboxDraft objects, got ' . get_debug_type($draft) . '.');
            }
            if (($problems = $this->problems($draft)) !== []) {
                $errors[$index] = $problems;
            }
        }
        if ($errors !== []) {
            throw new InvalidOutboxMailException($errors);
        }

        // Rendered BEFORE the transaction: a missing template is a programmer
        // error and throws, and nothing is half-written.
        $rows    = [];
        $batchId = bin2hex(random_bytes(16));
        $now     = new \DateTimeImmutable();
        $actor   = mb_substr(trim($actor) !== '' ? trim($actor) : 'system', 0, OutboxMail::ACTOR_LENGTH);
        foreach (array_values($drafts) as $draft) {
            $to       = trim($draft->to);
            $redirect = $this->redirectOf($draft);
            $rows[] = new OutboxMail(
                $redirect !== '' ? $redirect : $to,
                trim($draft->toName),
                $redirect !== '' ? self::testSubject($to, trim($draft->subject)) : trim($draft->subject),
                $this->htmlOf($draft),
                $draft->text,
                trim($draft->replyTo),
                $draft->hasTemplate() ? $draft->templateNameSpace . ':' . $draft->template : '',
                $draft->language,
                $draft->attachments,
                trim($draft->source),
                $batchId,
                $actor,
                $now,
                $draft->sender !== null ? $draft->senderUserId : null,
                $draft->sender?->name ?? '',
                $draft->sender?->email ?? '',
                $draft->listUnsubscribe,
                $redirect !== '' ? $to : '',
            );
        }

        $this->em->getTransaction(OutboxMail::class)->run(function () use ($rows): void {
            foreach ($rows as $row) {
                $this->em->persist($row);
            }
        });
        $this->ensureJobQueued($actor);

        return $rows;
    }

    /**
     * «Erneut senden» of a failed mail: back to `queued`, due now, a full new
     * round of attempts; the job is queued when it is not waiting already.
     * The module that queued it may object first ({@see RetryVetoes}) — the
     * newsletter refuses an address that is now on its suppression list.
     *
     * @throws OutboxStateException the mail is not (or no longer) failed, or its module objects
     */
    public function retry(int $id, string $actor): OutboxMail
    {
        $mail = $this->mails()->fresh($id);
        if ($mail !== null && $mail->getState() === OutboxMail::STATE_FAILED
            && ($refusal = $this->retryVetoes()->refusal($mail)) !== null) {
            throw new OutboxStateException($refusal);
        }
        if (!$this->mails()->requeue($id, new \DateTimeImmutable())) {
            throw new OutboxStateException('Nur eine fehlgeschlagene E-Mail kann erneut gesendet werden — der Zustand hat sich inzwischen geändert.');
        }
        $this->ensureJobQueued($actor);

        return $this->mails()->fresh($id) ?? throw new OutboxStateException('E-Mail nicht gefunden.');
    }

    /**
     * «Abbrechen» of a waiting mail. A mail the job has already claimed
     * (`sending`) cannot be called back — the refusal says so.
     *
     * @throws OutboxStateException the mail is not (or no longer) queued
     */
    public function cancel(int $id): OutboxMail
    {
        if (!$this->mails()->cancel($id)) {
            throw new OutboxStateException('Nur eine wartende E-Mail kann abgebrochen werden — sie wird gerade gesendet oder ist schon erledigt.');
        }

        return $this->mails()->fresh($id) ?? throw new OutboxStateException('E-Mail nicht gefunden.');
    }

    /**
     * Cancels the WAITING (`queued`) mails of exactly these sources (ADR-062 decision 12) — a
     * newsletter that is closed withdraws what it has not sent yet. A mail the job has already
     * claimed (`sending`) or finished stays as it is (history). One conditional UPDATE, in the
     * caller's unit of work when there is one. An empty list cancels nothing.
     *
     * @param list<string> $sources exact `source` values, e.g. `newsletter:5/12`
     * @return int how many mails were cancelled
     */
    public function cancelWaiting(array $sources): int
    {
        return $this->mails()->cancelQueuedOf($sources);
    }

    /** @return array<string, int> state => rows, every state present */
    public function counts(): array
    {
        return $this->mails()->countByState();
    }

    /** Whether the job has an open entry (queued or running) — a waiting mail without one is never sent. */
    public function isJobQueued(): bool
    {
        return $this->jobs()->hasOpenEntry(self::JOB_KEY);
    }

    /**
     * Queues the job unless it already waits or runs. Called after every write
     * that adds work, and by the screen's «Versand starten» when mails wait
     * without a job (an entry removed by hand, a job that failed three times).
     *
     * @return bool whether an entry was added
     */
    public function ensureJobQueued(string $actor): bool
    {
        $jobs = $this->jobs();
        if ($jobs->hasOpenEntry(self::JOB_KEY)) {
            return false;
        }
        $jobs->enqueue(self::JOB_KEY, [], $actor !== '' ? $actor : 'system');

        return true;
    }

    /**
     * Every reason this draft cannot be queued, German, empty when it can.
     *
     * @return list<string>
     */
    public function problems(OutboxDraft $draft): array
    {
        $problems = [];
        $probe    = new Message();
        $to       = trim($draft->to);
        try {
            $probe->to($to);
            if (strlen($to) > OutboxMail::EMAIL_LENGTH) {
                $problems[] = 'Empfängeradresse ist zu lang.';
            }
        } catch (\InvalidArgumentException) {
            $problems[] = $to === '' ? 'Empfängeradresse fehlt.' : "Ungültige Empfängeradresse «{$to}».";
        }
        if (preg_match('/[\r\n]/', $draft->toName) === 1) {
            $problems[] = 'Empfängername darf keinen Zeilenumbruch enthalten.';
        } elseif (mb_strlen(trim($draft->toName)) > OutboxMail::NAME_LENGTH) {
            $problems[] = 'Empfängername ist zu lang.';
        }

        $subject = trim($draft->subject);
        try {
            $probe->subject($draft->subject);
            if ($subject === '') {
                $problems[] = 'Betreff fehlt.';
            } elseif (mb_strlen($subject) > OutboxMail::SUBJECT_LENGTH) {
                $problems[] = 'Betreff ist zu lang.';
            }
        } catch (\InvalidArgumentException) {
            $problems[] = 'Betreff darf keinen Zeilenumbruch enthalten.';
        }

        $redirect = trim($draft->redirect);
        if ($redirect !== '') {
            // A stamp decided earlier (the newsletter's send click) — the door is not asked.
            if (!self::isAddress($redirect)) {
                $problems[] = "Ungültige Umleitungsadresse «{$redirect}».";
            }
        } elseif (!$this->door()->isProduction()) {
            $redirectAllTo = $this->door()->redirectAllTo();
            if ($redirectAllTo === '') {
                $problems[] = 'Auf dieser Tür (Testbetrieb) ist kein Versand möglich: mail.redirectAllTo ist nicht gesetzt.';
            } elseif (!self::isAddress($redirectAllTo)) {
                $problems[] = "Auf dieser Tür (Testbetrieb) ist kein Versand möglich: mail.redirectAllTo «{$redirectAllTo}» ist keine gültige Adresse.";
            }
        }

        if ($draft->listUnsubscribe !== '') {
            foreach ($this->listUnsubscribeProblems($draft->listUnsubscribe) as $problem) {
                $problems[] = $problem;
            }
        }

        if (trim($draft->replyTo) !== '') {
            try {
                $probe->replyTo($draft->replyTo);
            } catch (\InvalidArgumentException) {
                $problems[] = 'Ungültige Antwortadresse (Reply-To) «' . trim($draft->replyTo) . '».';
            }
        }

        if ($draft->sender !== null) {
            // The person's identity (owner 2026-10-23): the user form's rule, then the header
            // rules of the Message the job will build — and it replaces Reply-To, never both.
            foreach ($draft->sender->problems() as $problem) {
                $problems[] = 'Absender: ' . $problem;
            }
            if ($draft->sender->problems() === []) {
                try {
                    (new Message())->fromName($draft->sender->name)->replyTo($draft->sender->email, $draft->sender->name);
                } catch (\InvalidArgumentException) {
                    $problems[] = 'Absender: ungültig.';
                }
            }
            if (trim($draft->replyTo) !== '') {
                $problems[] = 'Absender und Antwortadresse (Reply-To) schliessen sich aus — die Antwortadresse ist die des Absenders.';
            }
            if ($draft->senderUserId !== null && $draft->senderUserId <= 0) {
                $problems[] = 'Absender: ungültige Benutzer-Id.';
            }
        }

        if ($draft->hasTemplate()) {
            if ($draft->templateNameSpace === '') {
                $problems[] = 'Vorlage ohne Namensraum.';
            }
        } elseif (trim($draft->html) === '' && trim($draft->text) === '') {
            $problems[] = 'Die E-Mail hat keinen Inhalt.';
        }
        if (strlen($draft->html) > OutboxMail::HTML_LENGTH) {
            $problems[] = 'HTML-Inhalt ist zu gross.';
        }
        if (strlen($draft->text) > OutboxMail::TEXT_LENGTH) {
            $problems[] = 'Text-Inhalt ist zu gross.';
        }
        if ($draft->language !== '' && preg_match(self::LANGUAGE_PATTERN, $draft->language) !== 1) {
            $problems[] = "Ungültige Sprache «{$draft->language}».";
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $draft->source) === 1 || mb_strlen(trim($draft->source)) > OutboxMail::SOURCE_LENGTH) {
            $problems[] = 'Ungültige Quellenangabe.';
        }

        if (count($draft->attachments) > self::MAX_ATTACHMENTS) {
            $problems[] = 'Zu viele Anhänge (höchstens ' . self::MAX_ATTACHMENTS . ').';
        } else {
            foreach ($draft->attachments as $reference) {
                $refusal = is_string($reference) ? $this->providers()->refusal($reference) : 'Anhang: keine gültige Referenz.';
                if ($refusal !== null) {
                    $problems[] = $refusal;
                }
            }
        }

        return $problems;
    }

    /**
     * The address $draft goes to INSTEAD of its recipient, '' when it goes to the recipient: its
     * own redirect stamp, else — on a non-production door — `redirectAllTo` (checked by problems()).
     */
    private function redirectOf(OutboxDraft $draft): string
    {
        if (trim($draft->redirect) !== '') {
            return trim($draft->redirect);
        }

        return $this->door()->isProduction() ? '' : $this->door()->redirectAllTo();
    }

    /** «[Test → anna@example.ch] Herbstangebot», cut to the column. */
    private static function testSubject(string $intended, string $subject): string
    {
        return mb_substr('[Test → ' . $intended . '] ' . $subject, 0, OutboxMail::SUBJECT_LENGTH);
    }

    /**
     * The `List-Unsubscribe` URL: what `Message` accepts (absolute https, no unsafe character),
     * the column's length, and the installation's canonical host — a mailbox provider POSTs to it
     * without asking the reader, so it must never point anywhere else.
     *
     * @return list<string>
     */
    private function listUnsubscribeProblems(string $url): array
    {
        try {
            (new Message())->listUnsubscribe($url);
        } catch (\InvalidArgumentException) {
            return ['Ungültiger Abmeldelink (List-Unsubscribe): nur eine absolute https-Adresse ohne Leer- und Steuerzeichen.'];
        }
        if (strlen($url) > OutboxMail::LIST_UNSUBSCRIBE_LENGTH) {
            return ['Abmeldelink (List-Unsubscribe) ist zu lang.'];
        }
        $canonical = $this->door()->canonicalHost();
        if ($canonical === '') {
            return ['Abmeldelink (List-Unsubscribe) nicht möglich: Die Installation hat keine canonicalBaseUrl (config/client/systemConfig.inc.php).'];
        }
        $port = parse_url($url, PHP_URL_PORT);
        $host = strtolower((string) parse_url($url, PHP_URL_HOST)) . (is_int($port) ? ':' . $port : '');
        if ($host !== $canonical) {
            return ["Der Abmeldelink (List-Unsubscribe) muss auf «{$canonical}» zeigen, nicht auf «{$host}»."];
        }

        return [];
    }

    private static function isAddress(string $address): bool
    {
        try {
            (new Message())->to($address);
        } catch (\InvalidArgumentException) {
            return false;
        }

        return strlen($address) <= OutboxMail::EMAIL_LENGTH;
    }

    private function htmlOf(OutboxDraft $draft): string
    {
        if (!$draft->hasTemplate()) {
            return $draft->html;
        }

        return (string) $this->emailService()->renderBody(
            (new EmailMessage())->subject(trim($draft->subject))->template($draft->template, $draft->templateNameSpace, $draft->context)
        );
    }

    private function mails(): OutboxMailRepository
    {
        return $this->em->getRepository(OutboxMail::class);
    }

    private function providers(): AttachmentProviders
    {
        return $this->providers ??= AttachmentProviders::fromModules(DI::getModuleManager());
    }

    private function retryVetoes(): RetryVetoes
    {
        return $this->retryVetoes ??= RetryVetoes::fromModules(DI::getModuleManager());
    }

    private function emailService(): EmailService
    {
        return $this->emailService ??= DI::getEmailService();
    }

    private function jobs(): JobQueue
    {
        return $this->jobs ??= new JobQueue($this->em);
    }

    private function door(): MailDoor
    {
        return $this->door ??= MailDoor::current();
    }
}
