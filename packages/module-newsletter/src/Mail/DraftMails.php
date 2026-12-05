<?php

namespace Z77\Module\Newsletter\Mail;

use Z77\Core\DI;
use Z77\Module\Newsletter\Block\MailRenderContext;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Entities\NewsletterRecipient;
use Z77\Module\Newsletter\RecipientView;
use Z77\Module\Newsletter\Repositories\NewsletterRecipientRepository;
use Z77\Module\Newsletter\Source\RecipientCandidate;
use Z77\Persistence\Resolver\UnifiedEntityManager;
use Z77\Shared\Mail\InlineImages;
use Z77\Shared\Mail\Mailer;
use Z77\Shared\Mail\Message;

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
 * address reuses it. With an empty live list the test address itself is the candidate.
 *
 * No `List-Unsubscribe` difference: a marketing test mail carries the header like the real one (with
 * its test token), so the test shows what the receiver's client will show.
 *
 * @internal the window's service (stage 5 calls it), not part of the project contract
 */
final class DraftMails
{
    public const TEST_PREFIX = '[Test] ';

    private LiveList $liveList;

    public function __construct(
        private NewsletterRenderer $renderer,
        private UnifiedEntityManager $em,
        private ?Mailer $mailer = null,
        private ?InlineImages $inlineImages = null,
    ) {
        $this->liveList = new LiveList($renderer->environment()->sources);
    }

    public static function create(): self
    {
        return new self(NewsletterRenderer::create(), DI::getUnifiedEntityManager());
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
     * The send dialog's check: blocking problems and warnings of the content, the live list's own
     * failure («Empfängerliste konnte nicht berechnet werden: …») and an empty list included.
     */
    public function check(Newsletter $newsletter): CheckResult
    {
        $listProblems = [];
        $candidates   = [];
        if ($this->renderer->environment()->sources->has($newsletter->getSourceKey())) {
            try {
                $candidates = $this->candidates($newsletter);
                if (LiveList::first($candidates)?->excludedReason !== null || $candidates === []) {
                    $listProblems[] = 'Die Empfängerliste ist leer.';
                }
            } catch (\Throwable $e) {
                $listProblems[] = 'Empfängerliste konnte nicht berechnet werden: ' . $e->getMessage();
            }
        }
        $content = (new ContentCheck($this->renderer->environment()))->check($newsletter, $candidates, $this->renderer->knownNames($newsletter));

        return new CheckResult([...$content->problems, ...$listProblems], $content->warnings);
    }

    /**
     * The transient preview recipient (ADR-062 addendum 8): candidate $index of the live list, or the
     * first included one; null = the list is empty.
     *
     * @throws \OutOfRangeException $index is not in the list
     */
    public function previewRecipient(Newsletter $newsletter, ?int $index = null): ?RecipientView
    {
        $candidate = $this->candidate($this->candidates($newsletter), $index);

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
     * @param int|null $index the live-list candidate it renders for (null = the first included one)
     * @throws \InvalidArgumentException not an e-mail address; the draft is not stored yet
     * @throws \OutOfRangeException      $index is not in the list
     * @throws RecipientNotSendable      the mail cannot be rendered (the reason in the message)
     * @throws \RuntimeException         mail is not configured / the transport failed
     */
    public function sendTest(Newsletter $newsletter, string $address, ?int $index = null, ?\DateTimeImmutable $now = null): RecipientView
    {
        $address = trim($address);
        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException("Keine gültige E-Mail-Adresse: «{$address}».");
        }
        if ($newsletter->getId() === null) {
            throw new \InvalidArgumentException('Den Newsletter zuerst speichern — eine Testmail braucht ihn gespeichert.');
        }
        $candidate = $this->candidate($this->candidates($newsletter), $index) ?? new RecipientCandidate($address);

        /** @var NewsletterRecipientRepository $rows */
        $rows = $this->em->getRepository(NewsletterRecipient::class);
        $row  = $rows->testRow((int) $newsletter->getId(), $candidate->email, $candidate->reference, $address);
        if ($row === null) {
            $row = NewsletterRecipient::forTest((int) $newsletter->getId(), $candidate, $address, $now ?? new \DateTimeImmutable());
        } else {
            $row->refreshTest($candidate);
        }
        $this->em->persist($row);
        $this->em->flush();

        $mail    = $this->renderer->render($newsletter, $row->view(), MailRenderContext::PURPOSE_TEST);
        $message = (new Message())
            ->to($address)
            ->subject(self::TEST_PREFIX . $mail->subject)
            ->html($mail->html)
            ->text($mail->text);
        if ($mail->listUnsubscribe !== '') {
            $message->listUnsubscribe($mail->listUnsubscribe);
        }
        if ($newsletter->getSenderName() !== '') {
            $message->fromName($newsletter->getSenderName());
        }
        if ($newsletter->getSenderEmail() !== '') {
            $message->replyTo($newsletter->getSenderEmail(), $newsletter->getSenderName());
        }
        ($this->mailer ?? Mailer::create())->send($message);

        return $row->view();
    }

    /** @param list<RecipientCandidate> $candidates */
    private function candidate(array $candidates, ?int $index): ?RecipientCandidate
    {
        if ($index === null) {
            return LiveList::first($candidates);
        }

        return $candidates[$index] ?? throw new \OutOfRangeException("The live list has no candidate {$index}.");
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
