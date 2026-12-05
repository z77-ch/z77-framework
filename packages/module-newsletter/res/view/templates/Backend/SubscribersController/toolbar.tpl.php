<?php
/**
 * Newsletter › Abonnenten — the toolbar (hc2): the two tabs «Abonnenten» · «Sperrliste» as page
 * links (`.be-viewtabs`, the active one `is-active`), nothing else; the help («KI-Assistent») closes
 * the toolbar, written by the shell (HELP-003). Part of the fragment: added by the trait on a page
 * load, never on a region load.
 *
 * @var string $subscriberTab  `list` | `blocked` — the action of the page
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Newsletter\Ui\Subscribers\SubscribersLayout::BASE;
$current    = ($subscriberTab ?? 'list') === 'blocked' ? 'blocked' : 'list';
$tabs       = ['list' => 'Abonnenten', 'blocked' => 'Sperrliste'];
?>
<nav class="be-viewtabs" aria-label="Abonnenten">
    <?php foreach ($tabs as $key => $label): ?>
    <a class="be-viewtabs__tab<?= $key === $current ? ' is-active' : '' ?>" href="<?= e($actionBase . '/' . $key) ?>"<?= $key === $current ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
