<?php
namespace Z77\Module\Newsletter\Ui;

use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\NewsletterView;
use Z77\Module\Newsletter\Sending\NewsletterSending;
use Z77\Module\Newsletter\Sending\RecipientStatus;

/**
 * The STATUS CARD of the tab «Versand» (board «Newsletter · 2», section 2) as data — one sentence,
 * at most a bar, the lines under it; the same place in every state. Words, never «Job», «Queue» or
 * «Outbox» (backend-screen.md). Pure: what it shows comes in, nothing is read here — the trait
 * hands in the recipients' statuses, the outbox's pace and the installation's problems; the
 * harness builds every state without a database.
 *
 *   Entwurf · Vorlage · Geplant (overdue: why) · Wird versendet: x von n · noch etwa N Minuten ·
 *   Versand abgebrochen — x von n versendet · Versendet am … — a zugestellt, f fehlgeschlagen ·
 *   Testversand — alle n Mails gingen an … · Abgeschlossen am …
 *
 * «Wird vorbereitet» (the freeze) is not a state of its own here: the operator's «Senden» freezes in
 * the same click, a scheduled send freezes in one pass of the job — the card says «Geplant» until
 * the rows exist, then «Wird versendet».
 *
 * @internal
 */
final class SendStatus
{
    /** A newsletter's state in one word — the list's column «Status» ({@see listWord()}) and the selection window's. */
    public const STATE_WORDS = [
        NewsletterView::STATE_DRAFT     => 'Entwurf',
        NewsletterView::STATE_SCHEDULED => 'Geplant',
        NewsletterView::STATE_SENDING   => 'Wird versendet',
        NewsletterView::STATE_SENT      => 'Versendet',
        NewsletterView::STATE_CLOSED    => 'Abgeschlossen',
    ];

    /**
     * @param list<string> $lines    further lines under the sentence (links, the test door)
     * @param list<string> $problems why nothing moves (the automatic sending, mail not configured, an overdue list)
     * @param array{value: int, max: int}|null $progress
     */
    private function __construct(
        public readonly string $state,
        public readonly string $label,
        public readonly string $tone,
        public readonly string $sentence,
        public readonly array $lines,
        public readonly array $problems,
        public readonly ?array $progress,
        public readonly bool $live,
        public readonly int $total,
        public readonly int $delivered,
        public readonly int $failed,
        public readonly int $aborted,
        public readonly int $waiting,
    ) {
    }

    /**
     * @param list<RecipientStatus> $statuses       the frozen recipients (empty before the freeze)
     * @param list<string>          $runnerProblems `SendCheck::runnerProblems()` — asked only while something should move
     * @param list<string>          $mailProblems   `MailSetup::problems()`
     * @param list<string>          $listProblems   an overdue scheduled send: why its list is refused at its due time
     * @param string                $linkLabel      the label of the recipient link the newsletter carries, '' = none
     * @param int|null              $expected       a scheduled send: how many its list gives NOW (computed again at
     *                                              its time); null = not known, the sentence names no number
     */
    public static function of(
        Newsletter $newsletter,
        array $statuses,
        int $batchSize,
        int $pauseSeconds,
        array $runnerProblems,
        array $mailProblems,
        string $linkLabel,
        \DateTimeImmutable $now,
        array $listProblems = [],
        ?int $expected = null,
    ): self {
        $total = $delivered = $failed = $aborted = $waiting = 0;
        foreach ($statuses as $status) {
            $rank = NewsletterListing::stateRank($status);
            if ($rank === 3) {
                continue;
            }
            $total++;
            match ($rank) {
                0       => $failed++,
                2       => $delivered++,
                default => $waiting++,
            };
            if ($status->recipient->state === 'failed' && $status->reason === NewsletterSending::ABORTED) {
                $aborted++;
            }
        }
        if ($newsletter->getState() === NewsletterView::STATE_SCHEDULED) {
            $total = $expected ?? 0;   // no rows before the freeze: what the list gives now
        }
        $at    = static fn(?\DateTimeImmutable $d): string => $d === null ? '' : $d->format('d.m. H:i');
        $day   = static fn(?\DateTimeImmutable $d): string => $d === null ? '' : self::timeWord($d);
        $tally = $delivered . ' zugestellt' . ($failed > 0 ? ', ' . $failed . ' fehlgeschlagen' : '');
        $lines = [];
        $make  = static fn(string $state, string $label, string $tone, string $sentence, array $lines = [], array $problems = [], ?array $progress = null, bool $live = false): self
            => new self($state, $label, $tone, $sentence, $lines, $problems, $progress, $live, $total, $delivered, $failed, $aborted, $waiting);

        if ($newsletter->isTemplate()) {
            return $make('template', 'Vorlage', 'muted', 'Eine Vorlage wird nicht gesendet — «Neuer Newsletter aus Vorlage» macht einen Entwurf daraus.');
        }
        $linksLine = '';
        if ($linkLabel !== '') {
            $linksLine = $newsletter->getLinksUntil() !== null
                ? 'Links zur ' . $linkLabel . ' gültig bis ' . $day($newsletter->getLinksUntil())
                : 'Links zur ' . $linkLabel . ' gültig bis zum Abschliessen';
        }
        if ($newsletter->isTestSend()) {
            $lines[] = 'Testbetrieb: alle Mails gehen an ' . $newsletter->getRedirectTo();
        }

        switch ($newsletter->getState()) {
            case NewsletterView::STATE_DRAFT:
                return $make('draft', 'Entwurf', 'muted', 'Noch nicht gesendet. «Senden …» prüft alles und zeigt, an wen die Mail geht.');

            case NewsletterView::STATE_SCHEDULED:
                $due = $newsletter->getScheduledAt() !== null && $newsletter->getScheduledAt() <= $now;
                if (!$due) {
                    return $make('scheduled', 'Geplant', 'info', 'Geplant für ' . $day($newsletter->getScheduledAt()) . ($expected !== null ? ', an ' . $expected . ' Empfänger' : ''), $lines);
                }
                $problems = array_values(array_unique([...$runnerProblems, ...$listProblems]));

                return $make('scheduled', 'Geplant', 'warn', 'Geplant für ' . $day($newsletter->getScheduledAt()) . ' — '
                    . ($problems === [] ? 'der Versand beginnt in den nächsten Minuten.' : 'überfällig: der Versand konnte nicht beginnen.'), $lines, $problems);

            case NewsletterView::STATE_SENDING:
                $done     = $delivered + $failed;
                $minutes  = $waiting === 0 ? 0 : max(1, (int) ceil(ceil($waiting / max(1, $batchSize)) * $pauseSeconds / 60));
                $sentence = 'Wird versendet: ' . $done . ' von ' . $total . ($waiting > 0 ? ' · noch etwa ' . $minutes . ($minutes === 1 ? ' Minute' : ' Minuten') : '');
                if ($linksLine !== '') {
                    $lines[] = $linksLine;
                }
                $problems = array_values(array_unique([...$mailProblems, ...$runnerProblems]));

                return $make('sending', 'Wird versendet', $problems === [] ? 'info' : 'danger', $sentence, $lines, $problems, ['value' => $done, 'max' => max(1, $total)], true);

            case NewsletterView::STATE_SENT:
                if ($linksLine !== '') {
                    $lines[] = $linksLine;
                }
                if ($aborted > 0) {
                    return $make('aborted', 'Abgebrochen', 'warn', 'Versand abgebrochen — ' . $delivered . ' von ' . $total . ' versendet', $lines);
                }
                if ($newsletter->isTestSend()) {
                    array_shift($lines);   // the sentence says it

                    return $make('sent', 'Testversand', 'muted', 'Testversand — alle ' . $total . ' Mails gingen an ' . $newsletter->getRedirectTo(),
                        ['Versendet am ' . $at($newsletter->getSentAt()) . ' — ' . $tally, ...$lines]);
                }

                return $make('sent', 'Versendet', $failed > 0 ? 'warn' : 'good', 'Versendet am ' . $at($newsletter->getSentAt()) . ' — ' . $tally, $lines);

            default:   // closed
                if ($linkLabel !== '') {
                    $lines[] = 'Die Links führen nicht mehr zur ' . $linkLabel . '.';
                }

                return $make('closed', 'Abgeschlossen', 'muted', 'Abgeschlossen am ' . $at($newsletter->getClosedAt()) . ($total > 0 ? ' — ' . $tally : ' — nie gesendet'), $lines);
        }
    }

    /** A stamp of what the card shows — the live listener asks again only when it differs. */
    public function stamp(): string
    {
        return substr(hash('sha256', implode('|', [$this->state, $this->delivered, $this->failed, $this->waiting, $this->aborted, implode(';', $this->problems)])), 0, 12);
    }

    /** The newsletter's state in words for the list's Status column — with the count where it says something. */
    public static function listWord(Newsletter $newsletter, array $counts, \DateTimeImmutable $now): string
    {
        $included = array_sum($counts) - ($counts['excluded'] ?? 0);
        $done     = ($counts['sent'] ?? 0) + ($counts['failed'] ?? 0);
        if ($newsletter->isTemplate()) {
            return 'Vorlage';
        }

        return self::STATE_WORDS[$newsletter->getState()] . match ($newsletter->getState()) {
            NewsletterView::STATE_SCHEDULED => $newsletter->getScheduledAt() !== null && $newsletter->getScheduledAt() <= $now ? ' (überfällig)' : '',
            NewsletterView::STATE_SENDING   => ' ' . $done . ' / ' . $included,
            NewsletterView::STATE_SENT      => ' ' . ($counts['sent'] ?? 0),
            default                         => '',
        };
    }

    /**
     * The time of the send for the list's column «Versand»: planned → when it is due, sending → when
     * it began, sent → when it was done; null for a draft and a template.
     */
    public static function sendTime(Newsletter $newsletter): ?\DateTimeImmutable
    {
        return $newsletter->isTemplate() ? null : match ($newsletter->getState()) {
            NewsletterView::STATE_DRAFT     => null,
            NewsletterView::STATE_SCHEDULED => $newsletter->getScheduledAt(),
            default                         => $newsletter->getSentAt() ?? $newsletter->getSendStartedAt(),
        };
    }

    /** «Mi 16.12. 10:50» — a send's time as the card and the list write it. */
    public static function timeWord(\DateTimeImmutable $at): string
    {
        return self::weekday($at) . ' ' . $at->format('d.m. H:i');
    }

    private static function weekday(\DateTimeImmutable $d): string
    {
        return ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'][(int) $d->format('w')];
    }
}
