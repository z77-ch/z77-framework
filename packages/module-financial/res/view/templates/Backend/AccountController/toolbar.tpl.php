<?php
/**
 * Kontenplan — the toolbar (hc2, the module fragment convention of backend-screen.md §0; board
 * «Kontenplan», owner 2026-12-09): the TABS first — «Alle» (the default, the chart opens on it) and
 * one per class with its short label («1 Aktiven» … «9 Abschluss», `AccountLayout::classTab()`),
 * the class's full name as the tab's tooltip —, then the tools: the filter «Aktive ▾» (the shared
 * `partials/listFilter` over the extra `active`, table rule 6), «Alle öffnen» / «Alle schliessen»
 * as icon buttons with their name as tooltip (the extra `open`; ten tabs and the tools only fit a
 * 1440px row with icons). No search field: searching is per field in the tree's head. The help
 * closes the row on its own (HELP-003).
 *
 * Every control is a LINK built with `ListState::query()` — the address carries the tab, the
 * filter and the open state, the search travels along; the server renders what they give. On a
 * phone the row wraps: the tabs first (they scroll sideways), the tools on a second line, «?» at
 * its end (`.be-toolbar--wrap`, owner 2026-12-09). Added by `listAction()` for the page only, and
 * not on an empty chart (board 4g).
 *
 * @var \Z77\Module\Financial\Ui\AccountTree $tree
 * @var \Z77\Module\Financial\Entities\Account|null $class  the open tab's class, null = «Alle»
 * @var \Z77\Shared\Listing\ListState $state
 * @var string $actionBase
 */
use Z77\Module\Financial\Ui\AccountLayout;
use Z77\Module\Financial\Ui\AccountListing;

if (!isset($state, $tree) || $tree->isEmpty()) { return; }
$listUrl = ($actionBase ?? '/backend/finance/account') . '/list';
// The reload-only view state (`opened`, `reveal`) stays out of the toolbar's links.
$link    = static fn(array $changes): string => rtrim($listUrl . '?' . $state->query($changes + AccountListing::VIEW_ONLY), '?');
$current = $class?->getNumber() ?? '';
?>
<div class="be-toolbar be-toolbar--wrap">
    <nav class="be-viewtabs" aria-label="Kontenklassen">
        <a class="be-viewtabs__tab<?= $current === '' ? ' is-active' : '' ?>" href="<?= e($link(['class' => ''])) ?>"<?= $current === '' ? ' aria-current="page"' : '' ?>>Alle</a>
        <?php foreach ($tree->classes() as $tab): ?>
        <?php $number = $tab->getNumber(); ?>
        <a class="be-viewtabs__tab<?= $number === $current ? ' is-active' : '' ?>" href="<?= e($link(['class' => $number])) ?>" title="<?= e($number . ' ' . $tab->getName()) ?>"<?= $number === $current ? ' aria-current="page"' : '' ?>><?= e(AccountLayout::classTab($tab)) ?></a>
        <?php endforeach; ?>
    </nav>
    <?= $this->partial('partials/listFilter', ['state' => $state, 'key' => 'active', 'label' => 'Status', 'options' => AccountListing::ACTIVE_FILTER, 'action' => $listUrl], 'Z77\\Shared') ?>
    <a class="be-icon-btn" href="<?= e($link(['open' => AccountListing::OPEN_ALL])) ?>" title="Alle öffnen" aria-label="Alle öffnen"><svg class="be-icon" width="16" height="16" aria-hidden="true"><use href="#icon-chevron-down"/></svg></a>
    <a class="be-icon-btn" href="<?= e($link(['open' => ''])) ?>" title="Alle schliessen" aria-label="Alle schliessen"><svg class="be-icon" width="16" height="16" aria-hidden="true"><use href="#icon-chevron-right"/></svg></a>
</div>
