<?php
/**
 * Newsletter — the toolbar (hc2): the four tabs (`.be-viewtabs`, no counts), then — attached by the
 * trait — the help («✦ KI-Assistent»). No button, no search field (board «Newsletter · 1»).
 *
 * @var \Z77\Shared\Listing\ListState $state
 * @var array<string, string> $views   view => label
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Newsletter\Ui\NewsletterLayout::BASE;
$current    = $state->extra('view');
?>
<nav class="be-viewtabs" aria-label="Newsletter">
    <?php foreach ($views as $key => $label): ?>
    <a class="be-viewtabs__tab<?= $key === $current ? ' is-active' : '' ?>" href="<?= e($actionBase . '/list' . ($key === 'drafts' ? '' : '?view=' . $key)) ?>"<?= $key === $current ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
