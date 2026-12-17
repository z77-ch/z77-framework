<?php
/**
 * Newsletter › Marketing-Datensätze — the toolbar (hc2): the two tabs «Marketing-Datensätze» ·
 * «Sperrliste» as page links (`.be-viewtabs`, the active one `is-active`), then — on the first — the
 * filter «Werbung ▾» (backend-screen.md §4 table rule 6: `Z77\Shared` `partials/listFilter` over the list
 * extra `answer`); the help («KI-Assistent») closes the toolbar, written by the shell (HELP-003). Part of
 * the fragment: added by the trait on a page load, never on a region load.
 *
 * @var string $subscriberTab  `list` | `blocked` — the action of the page
 * @var \Z77\Shared\Listing\ListState $state  the state of the shown list
 * @var string $actionBase
 */
use Z77\Module\Newsletter\Ui\Subscribers\SubscriberListing;

$actionBase = $actionBase ?? \Z77\Module\Newsletter\Ui\Subscribers\SubscribersLayout::BASE;
$current    = ($subscriberTab ?? 'list') === 'blocked' ? 'blocked' : 'list';
$tabs       = ['list' => 'Marketing-Datensätze', 'blocked' => 'Sperrliste'];
?>
<nav class="be-viewtabs" aria-label="Marketing-Datensätze">
    <?php foreach ($tabs as $key => $label): ?>
    <a class="be-viewtabs__tab<?= $key === $current ? ' is-active' : '' ?>" href="<?= e($actionBase . '/' . $key) ?>"<?= $key === $current ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
<?php if ($current === 'list' && isset($state)): ?>
<?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'answer', 'label' => 'Werbung', 'options' => SubscriberListing::ANSWER_FILTER, 'action' => $actionBase . '/list'], 'Z77\\Shared') ?>
<?php endif; ?>
