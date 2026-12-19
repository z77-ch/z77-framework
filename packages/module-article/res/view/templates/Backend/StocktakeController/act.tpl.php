<?php
/**
 * Lager › Inventur — the action cell (hc1): «+ Inventur», the create action of the entry
 * (backend-screen.md §2). Opens the window «Inventur eröffnen» (ADR-047); while one is open the
 * window says so (at most one, owner Q7). The href stays for a browser without the script.
 *
 * Part of the fragment: added by `listAction()` (financial.md, «fragment slots»).
 *
 * @var string $actionBase
 */
$add = ($actionBase ?? \Z77\Module\Article\Ui\StockLayout::STOCKTAKE_BASE) . '/add';
?>
<a class="be-btn be-btn--primary" href="<?= e($add) ?>" data-window-open="<?= e($add) ?>" data-origin="region:<?= e(\Z77\Module\Article\Ui\StocktakeListing::ID) ?>-list">
    <svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-plus"/></svg>
    <span class="be-btn__label">Inventur</span>
</a>
