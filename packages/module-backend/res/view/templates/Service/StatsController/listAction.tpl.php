<?php
/**
 * «Statistik» — the monthly report in the backend (StatsController::listAction,
 * docs/topics/stats.md). Above the report: the month switch, the link of the month
 * (the one the client would get, minted fresh, valid ten days) and where the monthly mail
 * stands; «Bericht … senden» is the toolbar (`list.hc2.tpl.php`). The report below is the same template the link
 * page renders (`_report`). State lines only above the report (backend-screen.md §5, hint sweep
 * 2026-12-08): link renewal, where recipients and schedule are set, the recommended schedule and
 * when the numbers appear are in `list.help`. `$formKey` is no longer shown here.
 *
 * @var string       $title
 * @var list<string> $months     months with an aggregate, newest first
 * @var ?string      $month      the month on screen
 * @var ?array       $report     StatsReport::build(), null without data
 * @var ?string      $error      why the report could not be built
 * @var ?array       $link       ['url' => …, 'expiresAt' => …] or null
 * @var ?string      $linkError  why there is no link
 * @var ?\Z77\Shared\Entities\JobSchedule $schedule the mail job's schedule, if any
 * @var string       $mailJob    job key of the monthly mail
 * @var string       $formKey    mail settings key (Service → E-Mail)
 * @var ?array       $recipients ['to' => list, 'cc' => list, 'error'?] as a send resolves them
 */
use Z77\Shared\Stats\StatsReport;
?>
<div class="be-list">

    <section class="be-list__section">
        <div class="be-list__section-header">
            <h2 class="be-list__section-title"><?= e($title) ?></h2>
        </div>

        <?php if ($months === []): ?>
            <p class="be-list__empty">Noch keine Monatszahlen.</p>
        <?php else: ?>
            <div class="be-list__bar">
                <?php foreach ($months as $m): ?>
                    <a class="be-btn be-btn--sm<?= $m === $month ? ' be-btn--primary' : '' ?>"
                       href="/backend/service/stats/list?month=<?= e($m) ?>"><?= e(StatsReport::monthLabel($m)) ?></a>
                <?php endforeach; ?>
            </div>

            <div class="be-list__facts">
                <div>
                    <strong>Link für die Kundschaft</strong>
                    <?php if ($link !== null): ?>
                        <div class="be-list__copy">
                            <input type="text" class="be-input be-input--sm be-list__copy-input" readonly value="<?= e($link['url']) ?>" aria-label="Link für die Kundschaft" data-select-on-focus>
                            <a class="be-btn be-btn--sm" href="<?= e($link['url']) ?>" target="_blank" rel="noopener">Öffnen</a>
                        </div>
                        <div class="be-list__note">
                            Öffnet <?= e(StatsReport::monthLabel((string) $month)) ?> ohne Anmeldung, gültig bis
                            <?= e(date('j.n.Y', (int) $link['expiresAt'])) ?>.
                        </div>
                    <?php else: ?>
                        <div class="be-list__note"><?= e((string) $linkError) ?></div>
                    <?php endif; ?>
                </div>

                <div>
                    <strong>Monatsmail</strong>
                    <div class="be-list__note">
                        <?php if (!empty($recipients['error'])): ?>
                            ⚠️ Empfänger nicht lesbar: <?= e((string) $recipients['error']) ?><br>
                        <?php elseif (($recipients['to'] ?? []) === []): ?>
                            ⚠️ Kein Empfänger eingetragen — eine Mail würde nicht versendet.<br>
                        <?php else: ?>
                            Geht an <strong><?= e(implode(', ', $recipients['to'])) ?></strong><?php if ($recipients['cc'] !== []): ?>, Kopie <?= e(implode(', ', $recipients['cc'])) ?><?php endif; ?>.<br>
                        <?php endif; ?>
                        Automatisch: Job <code><?= e($mailJob) ?></code>
                        <?php if ($schedule === null): ?>
                            ohne Zeitplan.
                        <?php else: ?>
                            <code><?= e($schedule->getExpression()) ?></code>, <?= $schedule->isEnabled() ? 'eingeschaltet' : 'ausgeschaltet' ?>.
                        <?php endif; ?>
                    </div>
                    <?php /* «Bericht … senden» stands in the toolbar (`list.hc2.tpl.php`) — a screen
                             action in the fixed row, not in the page body (ADR-049 rev. 2026-10-10). */ ?>
                </div>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($error !== null): ?>
        <div class="be-modal__alert be-modal__alert--error">⚠️ <?= e($error) ?></div>
    <?php elseif ($report !== null): ?>
        <div class="z77-report-frame">
            <?= $this->partial('Service/StatsController/_report', ['report' => $report], 'Z77\\Module\\Backend') ?>
        </div>
    <?php endif; ?>

</div>
