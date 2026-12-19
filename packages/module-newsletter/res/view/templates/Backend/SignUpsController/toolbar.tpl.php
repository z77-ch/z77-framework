<?php
/**
 * Newsletter › Anmeldungen — the toolbar (hc2): the tabs «Offen» · «Erledigt» as page links (`.be-viewtabs`),
 * then the filters (backend-screen.md §4 table rule 6, `partials/listFilter`): «Status ▾» on «Offen» only,
 * «Anmeldung für ▾» on both where more than one thing can be signed up for (owner 2026-12-18); the help
 * («KI-Assistent») closes the toolbar, written by the shell (HELP-003). Added by the trait on a page load.
 *
 * @var string $signUpTab  `list` | `done` — the action of the page
 * @var array<string, string> $titles  hand-over key => title
 * @var \Z77\Shared\Listing\ListState $state  the state of the shown list
 * @var string $actionBase
 */
use Z77\Module\Newsletter\SignUp\Ui\SignUpListing;

$actionBase = $actionBase ?? \Z77\Module\Newsletter\SignUp\Ui\SignUpsLayout::BASE;
$current    = ($signUpTab ?? 'list') === 'done' ? 'done' : 'list';
$tabs       = ['list' => 'Offen', 'done' => 'Erledigt'];
?>
<nav class="be-viewtabs" aria-label="Anmeldungen">
    <?php foreach ($tabs as $key => $label): ?>
    <a class="be-viewtabs__tab<?= $key === $current ? ' is-active' : '' ?>" href="<?= e($actionBase . '/' . $key) ?>"<?= $key === $current ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($current === 'list'): ?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'status', 'label' => 'Status', 'options' => SignUpListing::STATUS_FILTER, 'action' => $actionBase . '/list'], 'Z77\\Shared') ?>
<?php endif; ?>
<?php if (count($titles) > 1): ?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'for', 'label' => 'Anmeldung für', 'options' => SignUpListing::subjectFilter($titles), 'action' => $actionBase . '/' . $current], 'Z77\\Shared') ?>
<?php endif; ?>
