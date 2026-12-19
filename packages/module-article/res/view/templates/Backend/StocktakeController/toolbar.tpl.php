<?php
/**
 * Lager › Inventur — the toolbar (hc2): the view tabs (`.be-viewtabs`) «Offen» · «Abgeschlossen»; the
 * second has more columns, so it stands last (backend-screen.md §3). The help closes the row on its
 * own (HELP-003). Added by `listAction()` for the page only.
 *
 * @var string $view
 * @var string $actionBase
 */
use Z77\Module\Article\Ui\StocktakeListing;

if (!isset($view)) { return; }
$listUrl = ($actionBase ?? \Z77\Module\Article\Ui\StockLayout::STOCKTAKE_BASE) . '/list';
?>
<nav class="be-viewtabs" aria-label="Inventur">
    <?php foreach (StocktakeListing::VIEWS as $key => $label): ?>
    <a class="be-viewtabs__tab<?= $key === $view ? ' is-active' : '' ?>" href="<?= e($listUrl . ($key === StocktakeListing::VIEW_OPEN ? '' : '?view=' . $key)) ?>"<?= $key === $view ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>
