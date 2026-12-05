<?php

namespace Z77\Module\Newsletter\Sending;

use Z77\Core\DI;
use Z77\Module\Mailing\Outbox\OutboxSettings;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Jobs\NewsletterJob;
use Z77\Module\Newsletter\Mail\CheckResult;
use Z77\Module\Newsletter\Mail\DraftMails;
use Z77\Module\Newsletter\Mail\MailSetup;
use Z77\Module\Newsletter\NewsletterView;
use Z77\Shared\Jobs\JobRunner;
use Z77\Shared\Jobs\JobSchedules;
use Z77\Shared\Mail\MailDoor;
use Z77\Shared\Mail\Message;

/**
 * The PRE-SEND CHECK (ADR-062 decision 5) — what the «Senden» dialog shows (stage 5) and what
 * {@see NewsletterSending::send()} asks again on the server before it freezes or schedules (the
 * dialog's answer is never trusted). One result ({@see CheckResult}):
 *
 *   - BLOCKING, as far as code can tell: the content (`ContentCheck`: unknown placeholder naming
 *     the block, empty subject, no block, empty `CANONICAL_BASE_URL`, unknown source, …); the list
 *     (the source's `ChecksParameters` problems, a source that throws, no recipient); mail not
 *     configured / empty `fromAddress` ({@see MailSetup}); a non-production door without
 *     `redirectAllTo`; the automatic sending not running — the runner's heartbeat older than
 *     {@see HEARTBEAT_STALE} seconds or missing, or the job `newsletter` switched off; a newsletter
 *     that is no draft or a template;
 *   - WARNINGS: a placeholder empty for n recipients (counted over the list as the freeze takes it);
 *   - the COUNTS (included, excluded), the pace in words (`OutboxSettings::rateText()`, the duration
 *     line) and the REDIRECT stamp the click would carry (`redirectTo`, decision 12 — the door is
 *     asked HERE, at the click, never by the job).
 *
 * @internal
 */
final class SendCheck
{
    /**
     * The heartbeat age (seconds) from which «the automatic sending is not running» — the
     * newsletter's status card threshold (decision 7: 3 minutes while work waits). The job runs
     * every minute, so three missed passes.
     */
    public const HEARTBEAT_STALE = 180;

    /**
     * @param \Closure(): (array{at: string}|null) $lastPass   the runner's heartbeat (`JobRunner::lastPass()`)
     * @param \Closure(): bool                     $jobEnabled whether the `newsletter` schedule is on
     * @param \Closure(): \DateTimeImmutable|null  $clock
     */
    public function __construct(
        private DraftMails $drafts,
        private MailSetup $setup,
        private MailDoor $door,
        private OutboxSettings $settings,
        private \Closure $lastPass,
        private \Closure $jobEnabled,
        private ?\Closure $clock = null,
    ) {
    }

    public static function create(?DraftMails $drafts = null): self
    {
        $em = DI::getUnifiedEntityManager();

        return new self(
            $drafts ?? DraftMails::create(),
            MailSetup::fromConfig(),
            MailDoor::current(),
            OutboxSettings::fromModules(DI::getModuleManager()),
            static fn(): ?array => JobRunner::lastPass(ABS_BASE_PATH),
            // No record yet = never seeded (the runner has not seen the module): it will be, and on.
            static fn(): bool => (new JobSchedules($em))->findByJobKey(NewsletterJob::KEY)?->isEnabled() ?? true,
        );
    }

    public function drafts(): DraftMails
    {
        return $this->drafts;
    }

    public function check(Newsletter $newsletter): CheckResult
    {
        $base     = $this->drafts->check($newsletter);
        $problems = [];
        if ($newsletter->isTemplate()) {
            $problems[] = 'Eine Vorlage wird nicht gesendet — zuerst «Neu aus Vorlage».';
        } elseif ($newsletter->getState() !== NewsletterView::STATE_DRAFT) {
            $problems[] = 'Der Newsletter ist kein Entwurf mehr — er ist schon geplant oder gesendet.';
        }
        [$redirectTo, $doorProblems] = $this->redirect();
        array_push($problems, ...$base->problems, ...$this->setup->problems(), ...$doorProblems, ...$this->runnerProblems());

        return new CheckResult(
            array_values(array_unique($problems)),
            $base->warnings,
            $base->recipients,
            $base->excluded,
            $this->settings->rateText(),
            $redirectTo,
        );
    }

    /**
     * The redirect stamp of a click on THIS door (decision 12): '' on production; `redirectAllTo`
     * on a non-production door — refused there without a valid one.
     *
     * @return array{0: string, 1: list<string>} [redirectTo, blocking problems]
     */
    public function redirect(): array
    {
        if ($this->door->isProduction()) {
            return ['', []];
        }
        $to = $this->door->redirectAllTo();
        if ($to === '') {
            return ['', ['Auf dieser Tür (Testbetrieb) ist kein Versand möglich: mail.redirectAllTo ist nicht gesetzt.']];
        }
        try {
            (new Message())->to($to);
        } catch (\InvalidArgumentException) {
            return ['', ["Auf dieser Tür (Testbetrieb) ist kein Versand möglich: mail.redirectAllTo «{$to}» ist keine gültige Adresse."]];
        }

        return [$to, []];
    }

    /**
     * The automatic sending: the job switched off, the heartbeat missing or old. Public since stage 5
     * — the status card of a scheduled / sending newsletter and the dashboard entry ask it alone.
     *
     * @return list<string>
     */
    public function runnerProblems(): array
    {
        if (!($this->jobEnabled)()) {
            return ['Der automatische Versand ist ausgeschaltet (Aufgabe «Newsletter-Versand»). Bitte die Betreuung der Installation benachrichtigen.'];
        }
        $pass = ($this->lastPass)();
        $at   = $pass === null ? false : strtotime((string) ($pass['at'] ?? ''));
        if ($at === false) {
            return ['Der automatische Versand läuft nicht — er ist auf dieser Installation noch nie gelaufen. Bitte die Betreuung der Installation benachrichtigen.'];
        }
        $now = ($this->clock !== null ? ($this->clock)() : new \DateTimeImmutable())->getTimestamp();
        if ($now - $at > self::HEARTBEAT_STALE) {
            return ['Der automatische Versand läuft nicht (letzter Durchgang ' . date('d.m.Y H:i', $at) . '). Bitte die Betreuung der Installation benachrichtigen.'];
        }

        return [];
    }
}
