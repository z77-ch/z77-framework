<?php

namespace Z77\Module\Newsletter\Dashboard;

use Z77\Core\DI;
use Z77\Module\Newsletter\Entities\Newsletter;
use Z77\Module\Newsletter\Repositories\NewsletterRepository;
use Z77\Module\Newsletter\Sending\NewsletterSending;
use Z77\Module\Newsletter\Sending\SendCheck;
use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest;
use Z77\Module\Newsletter\SignUp\SignUpStatus;
use Z77\Module\Newsletter\SignUp\Ui\SignUpsLayout;
use Z77\Shared\Auth\AuthUser;
use Z77\Shared\Dashboard\DashboardContributor;
use Z77\Shared\Dashboard\DashboardEntry;
use Z77\Shared\Dashboard\Severity;

/**
 * newsletter's entries on the backend dashboard (ADR-052, bauplan stage 5), registered under
 * `dashboard` in `newsletterConfig` — the first two → Newsletter › Newsletter (the board shows them only to
 * whoever may open it, EDITOR):
 *   - «Newsletter-Versand läuft nicht» (urgent, tab «Geplant / Versand»): a send is running or a
 *     planned one is due, and the automatic sending is off or its heartbeat is old
 *     (`SendCheck::runnerProblems()`) — nothing moves until someone acts;
 *   - «Newsletter mit fehlgeschlagenen Empfängern» (todo, tab «Gesendet»): sends of the last
 *     {@see FAILED_DAYS} days, not closed, with a recipient that failed for another reason than
 *     the operator's own «Versand abbrechen» / «Abschliessen» — «erneut senden» or «Adresse sperren».
 *   - «Anmeldungen mit Fehler» (todo, → Newsletter › Anmeldungen with the filter «Fehler», ADMIN): every public
 *     sign-up that was confirmed but not created (ADR-064 decision 18, owner 2026-12-18).
 * One count per entry; nothing when nothing is to be done.
 */
final class NewsletterDashboard implements DashboardContributor
{
    public const TARGET = ['backend', 'newsletter', 'newsletter', 'list'];

    /** Newsletter › Anmeldungen, the tab «Offen». */
    public const SIGN_UPS = [...SignUpsLayout::ROUTE, 'list'];

    /** How far back a failed recipient is still work for the dashboard. */
    public const FAILED_DAYS = 14;

    /** @param (\Closure(): list<string>)|null $runnerProblems a harness's answer; null = `SendCheck::create()` */
    public function __construct(private ?\Closure $runnerProblems = null)
    {
    }

    public function entries(AuthUser $user): iterable
    {
        /** @var NewsletterRepository $newsletters */
        $newsletters = DI::getUnifiedEntityManager()->getRepository(Newsletter::class);
        $now         = new \DateTimeImmutable();
        $entries     = [];

        $moving = $newsletters->countMoving($now);
        if ($moving > 0 && $this->runnerProblems() !== []) {
            $entries[] = DashboardEntry::pending(Severity::Urgent, 'Newsletter-Versand läuft nicht', self::TARGET, ['view' => 'sending'], $moving);
        }
        $failed = $newsletters->countWithFailures($now->modify('-' . self::FAILED_DAYS . ' days'), [NewsletterSending::ABORTED, NewsletterSending::CLOSED]);
        if ($failed > 0) {
            $entries[] = DashboardEntry::pending(Severity::Todo, 'Newsletter mit fehlgeschlagenen Empfängern', self::TARGET, ['view' => 'sent'], $failed);
        }

        $errors = DI::getUnifiedEntityManager()->getRepository(SignUpRequest::class)->countErrors($now);
        if ($errors > 0) {
            $entries[] = DashboardEntry::pending(Severity::Todo, 'Anmeldungen mit Fehler', self::SIGN_UPS, ['status' => SignUpStatus::ERROR], $errors);
        }

        return $entries;
    }

    /** @return list<string> */
    private function runnerProblems(): array
    {
        return $this->runnerProblems !== null ? ($this->runnerProblems)() : SendCheck::create()->runnerProblems();
    }
}
