<?php

namespace Z77\Module\Newsletter\Mail;

use Z77\Core\DI;
use Z77\Module\Newsletter\Block\MailRenderContext;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Entities\NewsletterRecipient;
use Z77\Module\Newsletter\Marketing\MarketingRecords;
use Z77\Module\Newsletter\RecipientView;
use Z77\Module\Newsletter\Repositories\NewsletterRecipientRepository;
use Z77\Module\Newsletter\Source\RecipientCandidate;
use Z77\Module\Newsletter\Source\RecipientSources;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Mail\InlineImages;
use Z77\Shared\Mail\Mailer;
use Z77\Shared\Mail\Message;
use Z77\Shared\Mail\SenderIdentity;

/**
 * What the newsletter window does with a DRAFT before it is sent (bauplan stage 2): the content
 * check, the preview and the test mail. All three go through the ONE render pipeline
 * ({@see NewsletterRenderer}), so what the preview shows is what the job will queue.
 *
 * PREVIEW (ADR-062 addendum 8): rendered for a TRANSIENT recipient built from a candidate of the
 * live list (the first included one by default, «Vorschau als …»): the candidate's e-mail, name,
 * language, reference and values, id 0, the draft's id — no row is written. Its links carry the
 * inert preview token. Only in the preview the logo slot is filled, as a `data:` URI (the kernel's
 * `InlineImages` answers the image, as it does at send time); everything else is the queued body
 * byte for byte.
 *
 * TEST MAIL (decision 8; main session 2026-12-05): sent AT ONCE through the kernel `Mailer` — not
 * the outbox — to an editable address, the subject prefixed «[Test] ». It writes a TEST ROW
 * (`NewsletterRecipient::forTest()`, state `test`): the chosen candidate's snapshot, the test address
 * only as the delivery target. The mail's tokens are `test` tokens derived from that real row id, so
 * stage 4's `resolveToken()` resolves them like any other row, with `isTest` — a test link never
 * changes anything. The row is never queued and never counted; a second test mail to the same
 * address reuses it. With an empty live list the test address itself is the candidate. It is signed
 * like the send (NEWSLETTER-SENDER-001): the From DISPLAY NAME and Reply-To of the identity the
 * dialog resolved for the current user («Senden als»); the From address stays the account's.
 *
 * What became of it is kept on the test row (NEWSLETTER-TEST-RESULT-001): «not known» is written with
 * the row before the mail goes out, the result after — so a request that dies in between never reads
 * as sent. A failure is logged too, e-mail addresses blanked ({@see logFailure()}).
 *
 * «Mail configured» is checked BEFORE the test row is written (bauplan stage 3, {@see mailProblems()}):
 * an installation that cannot send leaves no row behind and says why.
 *
 * The live list is the SEND's ({@see LiveList}: deduplicated, through the gate — stage 3), so the preview, the test mail and the warnings count what
 * the freeze will take.
 *
 * No `List-Unsubscribe` difference: a marketing test mail carries the header like the real one (with
 * its test token), so the test shows what the receiver's client will show.
 *
 * @internal the window's service (stage 5 calls it), not part of the project contract
 */
final class DraftMails
{
    public const TEST_PREFIX = '[Test] ';

    /** The list problem of an empty list — blocking for the send; the window's live list says it quietly (F-22). */
    public const EMPTY_LIST = 'Die Empfängerliste ist leer.';

    /** The chosen recipient of the preview or the test mail left the list — another person is never taken instead. */
    public const RECIPIENT_GONE = 'Der gewählte Empfänger steht nicht mehr in der Liste — bitte unter «Mail anzeigen für» einen anderen wählen.';

    private LiveList $liveList;

    public function __construct(
        private NewsletterRenderer $renderer,
        private UnifiedEntityManager $em,
        private ?Mailer $mailer = null,
        private ?InlineImages $inlineImages = null,
        ?Exclusions $exclusions = null,
        private ?MailSetup $setup = null,
        ?MarketingRecords $records = null,
    ) {
        $this->liveList = new LiveList($renderer->environment()->sources, $exclusions, $records);
    }

    public static function create(): self
    {
        $em = DI::getUnifiedEntityManager();

        return new self(NewsletterRenderer::create(), $em, exclusions: new Exclusions($em), records: MarketingRecords::create());
    }

    public function liveList(): LiveList
    {
        return $this->liveList;
    }

    public function renderer(): NewsletterRenderer
    {
        return $this->renderer;
    }

    /**
     * The live list of the draft (the source asked now).
     *
     * @return list<RecipientCandidate>
     * @throws \Throwable the source is unknown or fails
     */
    public function candidates(Newsletter $newsletter): array
    {
        return $this->liveList->candidates($newsletter);
    }

    /**
     * The content and list part of the send dialog's check: blocking problems and warnings of the
     * content, the source's own parameter problems (`ChecksParameters`, addendum 2), the live list's
     * failure («Empfängerliste konnte nicht berechnet werden: …») and an empty list; the counts of
     * the list as the freeze would take it. The installation's part (mail, door, the job) is
     * `Sending\SendCheck`'s.
     */
    public function check(Newsletter $newsletter): CheckResult
    {
        [$candidates, $listProblems] = $this->listCheck($newsletter);
        $content = (new ContentCheck($this->renderer->environment()))->check($newsletter, $candidates, $this->renderer->knownNames($newsletter));
        $included = LiveList::included($candidates);

        return new CheckResult(array_values(array_unique([...$content->problems, ...$listProblems])), $content->warnings, $included, count($candidates) - $included);
    }

    /**
     * The list part alone — what the freeze of a scheduled send asks again at its due time: the
     * source's absence, its parameter problems, its failure, an empty list.
     *
     * @return array{0: list<RecipientCandidate>, 1: list<string>} [the live list, blocking problems]
     */
    public function listCheck(Newsletter $newsletter): array
    {
        if (!$this->renderer->environment()->sources->has($newsletter->getSourceKey())) {
            // A problem here too: a scheduled send of a source that is gone would else freeze an empty list.
            return [[], [RecipientSources::unknown($newsletter->getSourceKey())]];
        }
        $problems = $this->liveList->problems($newsletter);
        if ($problems !== []) {
            return [[], $problems];   // parameters the source refuses: its list would be wrong anyway
        }
        try {
            $candidates = $this->candidates($newsletter);
        } catch (\Throwable $e) {
            return [[], [LiveList::failure($e)]];
        }

        return [$candidates, LiveList::included($candidates) === 0 ? [self::EMPTY_LIST] : []];
    }

    /**
     * Why no mail can go out now (`MailSetup`) — checked before a test mail writes its row, shown in
     * the test mail dialog and the send dialog. With an injected `Mailer` (a harness) its
     * `isConfigured()` answers.
     *
     * @return list<string>
     */
    public function mailProblems(): array
    {
        if ($this->setup !== null) {
            return $this->setup->problems();
        }
        if ($this->mailer !== null) {
            return $this->mailer->isConfigured() ? [] : [MailSetup::NOT_CONFIGURED];
        }

        return MailSetup::fromConfig()->problems();
    }

    /**
     * The transient preview recipient (ADR-062 addendum 8): the candidate $key names
     * ({@see LiveList::keyOf()}), or the first included one; null = the list is empty.
     *
     * @throws \OutOfRangeException $key is not in the list
     */
    public function previewRecipient(Newsletter $newsletter, ?string $key = null): ?RecipientView
    {
        $candidate = $this->candidate($this->candidates($newsletter), $key);

        return $candidate === null ? null : self::transient($newsletter, $candidate);
    }

    /** A recipient that is no row: id 0, the draft's id, the candidate's snapshot. */
    public static function transient(Newsletter $newsletter, RecipientCandidate $candidate): RecipientView
    {
        return new RecipientView(
            id: 0,
            newsletterId: (int) $newsletter->getId(),
            email: $candidate->email,
            name: $candidate->name,
            language: $candidate->language,
            reference: $candidate->reference,
            values: $candidate->values,
            excludedReason: $candidate->excludedReason,
            state: RecipientView::STATE_PENDING,
        );
    }

    /**
     * The preview: the queued body of $recipient (a transient one or a frozen row), the logo slot
     * filled as a `data:` URI.
     *
     * @throws RecipientNotSendable
     */
    public function preview(Newsletter $newsletter, RecipientView $recipient): RenderedMail
    {
        $mail = $this->renderer->render($newsletter, $recipient);

        return new RenderedMail($mail->subject, $this->withInlineData($mail->html), $mail->text, $mail->listUnsubscribe);
    }

    /**
     * Sends a test mail AT ONCE and returns its test row.
     *
     * @param string|null         $key    the live-list candidate it renders for ({@see LiveList::keyOf()}, null = the first included one)
     * @param SenderIdentity|null $sender «Senden als» of the current user (`SenderIdentities::choose()` —
     *                                    the dialog refuses without one); null = the account's own name
     * @throws \InvalidArgumentException not an e-mail address; the draft is not stored yet; its stored
     *                                   subject is empty or it has no block (`ContentCheck::NO_SUBJECT` /
     *                                   `NO_CONTENT`, nothing written)
     * @throws \OutOfRangeException      $key is not in the list ({@see RECIPIENT_GONE}) — nothing sent, nothing written
     * @throws RecipientNotSendable      the mail cannot be rendered (the reason in the message)
     * @throws \RuntimeException         mail is not configured (checked before the test row is written) / the transport failed
     */
    public function sendTest(Newsletter $newsletter, string $address, ?string $key = null, ?\DateTimeImmutable $now = null, ?SenderIdentity $sender = null): RecipientView
    {
        $address = trim($address);
        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException("Keine gültige E-Mail-Adresse: «{$address}».");
        }
        if ($newsletter->getId() === null) {
            throw new \InvalidArgumentException('Den Newsletter zuerst speichern — eine Testmail braucht ihn gespeichert.');
        }
        // The STORED state is what goes out: no subject or no block is refused before a row is
        // written, with the send check's sentences (owner 2026-12-08 — a test mail of an unsaved
        // window showed the empty saved state; the window locks «Testmail …» while it is dirty,
        // this is the server's net behind it, Rule 7).
        $missing = array_values(array_filter([
            trim($newsletter->getSubject()) === '' ? ContentCheck::NO_SUBJECT : '',
            $newsletter->getBlocks() === [] ? ContentCheck::NO_CONTENT : '',
        ]));
        if ($missing !== []) {
            throw new \InvalidArgumentException(implode(' ', $missing));
        }
        if (($mailProblems = $this->mailProblems()) !== []) {
            throw new \RuntimeException(implode(' ', $mailProblems));
        }

        $row = null;
        try {
            $row    = $this->writeTestRow($newsletter, $address, $key, $now ?? new \DateTimeImmutable());
            $mailer = $this->mailer ?? Mailer::create();
            $mailer->send($this->testMessage($newsletter, $row, $address, $sender));
        } catch (\Throwable $e) {
            $this->logFailure($newsletter, 'was not sent', $e);
            if ($row !== null) {
                $this->keepResult($newsletter, $row, NewsletterRecipient::TEST_FAILED, trim($e->getMessage()) !== '' ? mb_scrub($e->getMessage(), 'UTF-8') : $e::class);
            }
            throw $e;
        }
        $this->keepResult($newsletter, $row, $mailer->writesToDisk() ? NewsletterRecipient::TEST_FILE : NewsletterRecipient::TEST_SENT);

        return $row->view();
    }

    /** Transport `file`: a test mail is written to disk and nothing leaves the machine — the dialog must not say «gesendet». */
    public function writesToDisk(): bool
    {
        return ($this->mailer ?? Mailer::create())->writesToDisk();
    }

    /** The test row of this test mail, written — a new one, or the one of the last test mail to the same address. */
    private function writeTestRow(Newsletter $newsletter, string $address, ?string $key, \DateTimeImmutable $now): NewsletterRecipient
    {
        $candidate = $this->candidate($this->candidates($newsletter), $key) ?? new RecipientCandidate($address);

        /** @var NewsletterRecipientRepository $rows */
        $rows = $this->em->getRepository(NewsletterRecipient::class);
        $row  = $rows->testRow((int) $newsletter->getId(), $candidate->email, $candidate->reference, $address);
        if ($row === null) {
            $row = NewsletterRecipient::forTest((int) $newsletter->getId(), $candidate, $address, $now);
        } else {
            $row->refreshTest($candidate);
        }
        $row->startTest($now);
        $this->em->persist($row);
        $this->em->flush();

        return $row;
    }

    /** @throws RecipientNotSendable */
    private function testMessage(Newsletter $newsletter, NewsletterRecipient $row, string $address, ?SenderIdentity $sender): Message
    {
        $mail    = $this->renderer->render($newsletter, $row->view(), MailRenderContext::PURPOSE_TEST);
        $message = (new Message())
            ->to($address)
            ->subject(self::TEST_PREFIX . $mail->subject)
            ->html($mail->html)
            ->text($mail->text);
        if ($mail->listUnsubscribe !== '') {
            $message->listUnsubscribe($mail->listUnsubscribe);
        }
        if ($sender !== null) {
            // Not the newsletter's stored identity: the one who sends the test signs it (a copy's
            // stored snapshot may be another user's — only the send stores one, for its mails).
            $message->fromName($sender->name)->replyTo($sender->email, $sender->name);
        }

        return $message;
    }

    /** The result onto the test row. Failing to write it must not turn a sent mail into an error (nor hide the real one): logged, the row stays «not known». */
    private function keepResult(Newsletter $newsletter, NewsletterRecipient $row, string $result, string $reason = ''): void
    {
        try {
            $row->endTest($result, $reason);
            $this->em->flush();
        } catch (\Throwable $e) {
            $this->logFailure($newsletter, 'has a result that could not be stored', $e);
        }
    }

    /** One line, without e-mail addresses — a mail server's answer quotes the recipient's. */
    private function logFailure(Newsletter $newsletter, string $what, \Throwable $e): void
    {
        $message = (string) preg_replace(['/[^\s<>«»"\'(),;:]+@[^\s<>«»"\'(),;:]+/u', '/\s+/u'], ['<address>', ' '], mb_scrub($e->getMessage(), 'UTF-8'));
        error_log("DraftMails: the test mail of newsletter {$newsletter->getId()} {$what} — " . $e::class . ': ' . $message);
    }

    /** @param list<RecipientCandidate> $candidates */
    private function candidate(array $candidates, ?string $key): ?RecipientCandidate
    {
        if ($key === null) {
            return LiveList::first($candidates);
        }

        return LiveList::byKey($candidates, $key) ?? throw new \OutOfRangeException(self::RECIPIENT_GONE);
    }

    /** The inline slots (the logo) filled as `data:` URIs — by the kernel's own resolution, at preview time. */
    private function withInlineData(string $html): string
    {
        if (!InlineImages::hasSlots($html)) {
            return $html;
        }
        $message = (new Message())->html($html);
        ($this->inlineImages ?? InlineImages::fromModules(DI::getModuleManager()))->embedInto($message);
        $filled = (string) $message->getHtmlBody();
        foreach ($message->getEmbedded() as $part) {
            $filled = str_replace(
                'src="cid:' . htmlspecialchars((string) $part->contentId, ENT_QUOTES, 'UTF-8') . '"',
                'src="data:' . $part->mimeType . ';base64,' . base64_encode($part->bytes) . '"',
                $filled,
            );
        }

        return $filled;
    }
}
