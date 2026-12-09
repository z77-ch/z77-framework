<?php
/**
 * Auftragswesen › Mahnungen — the toolbar (hc2, the module fragment of backend-screen.md §0; owner
 * 2026-12-09, F1 / F8; the board): the TABS first — «Fällig · Gemahnt · Erledigt», drawn as the
 * order list's (`.be-viewtabs`), «Fällig» and «Gemahnt» with their count as a plain number
 * (`.be-viewtabs__count`), «Erledigt» without —, then the active tab's TOOLS:
 *
 *   - «Fällig»: the Stichtag — a GET form with the day and the quiet «Anzeigen» (no script: another
 *     day is a new page); the form is no box of its own (`.be-toolbar`, its controls stand in the
 *     slot's row);
 *   - «Gemahnt»: the filters «Mahnlauf», «Versand» (only with the outbox), «Stufe» — the shared
 *     `partials/listFilter` (table rule 6, at most three single selects);
 *   - «Erledigt»: the filters «Zeitraum» (starts on «letzte 90 Tage», F7) and «Wie».
 *
 * The help «?» closes the row on its own (HELP-003). The action cell stays EMPTY — the run hangs on
 * the selection. Added by `listAction()` for the page only.
 *
 * @var string $view
 * @var array<string, string> $views
 * @var array<string, int|null> $counts  view → count (null = none to show)
 * @var \Z77\Shared\Listing\ListState $state
 * @var \DateTimeImmutable $asOf
 * @var array<string, string> $runOptions
 * @var array<string, string> $stageOptions
 * @var bool $mailable
 * @var string $actionBase
 */
use Z77\Module\Debtor\Ui\DunningListing;

if (!isset($state)) { return; }
$actionBase = $actionBase ?? '/backend/finance/dunning';
$listUrl    = $actionBase . '/list';
$view       = $view ?? DunningListing::VIEW_DUE;
$counts     = $counts ?? [];
?>
<nav class="be-viewtabs" aria-label="Mahnungen">
    <?php foreach (DunningListing::VIEWS as $key => $label): ?>
    <a class="be-viewtabs__tab<?= $key === $view ? ' is-active' : '' ?>" href="<?= e($listUrl . ($key === DunningListing::VIEW_DUE ? '' : '?view=' . $key)) ?>"<?= $key === $view ? ' aria-current="page"' : '' ?>><?= e($label) ?><?php if (isset($counts[$key])): ?><span class="be-viewtabs__count"><?= (int) $counts[$key] ?></span><?php endif; ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($view === DunningListing::VIEW_DUE): ?>
<form class="be-toolbar" method="get" action="<?= e($listUrl) ?>">
    <label for="dunning-as-of">Stichtag</label>
    <input class="be-input be-input--sm" type="date" id="dunning-as-of" name="as_of" value="<?= e(($asOf ?? new \DateTimeImmutable('today'))->format('Y-m-d')) ?>" data-help-key="as_of">
    <button type="submit" class="be-btn be-btn--ghost be-btn--sm">Anzeigen</button>
</form>
<?php elseif ($view === DunningListing::VIEW_DUNNED): ?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'run', 'label' => 'Mahnlauf', 'options' => $runOptions ?? ['' => 'Alle'], 'action' => $listUrl], 'Z77\\Shared') ?>
<?php if (!empty($mailable)): ?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'sent', 'label' => 'Versand', 'options' => DunningListing::SENT_FILTER, 'action' => $listUrl], 'Z77\\Shared') ?>
<?php endif; ?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'stage', 'label' => 'Stufe', 'options' => $stageOptions ?? ['' => 'Alle'], 'action' => $listUrl], 'Z77\\Shared') ?>
<?php else: ?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'period', 'label' => 'Zeitraum', 'options' => DunningListing::PERIOD_FILTER, 'action' => $listUrl], 'Z77\\Shared') ?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'how', 'label' => 'Wie', 'options' => DunningListing::HOW_FILTER, 'action' => $listUrl], 'Z77\\Shared') ?>
<?php endif; ?>
