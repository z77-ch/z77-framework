<?php
/**
 * The announced step «Lager in Betrieb nehmen» at the top of Lager › Bestand (P7b stage 4, board
 * «Lager · 1»; backend-screen.md §4 «A pending step must be visible»): how many documents the stock
 * journal does not hold yet, and the green button that opens the confirmation WINDOW (without the
 * script a page). Nothing missing = nothing drawn.
 *
 * @var list<\Z77\Module\Article\Stock\StockPendingGroup> $groups
 * @var string $region  the list region the window reloads
 * @var string $actionBase
 */
if ($groups === []) { return; }
$url = $actionBase . '/confirm-go-live';
?>
<div class="be-list__bar" role="status" data-stock-go-live>
    <span><strong>Lager noch nicht in Betrieb</strong> · <?= e(\Z77\Module\Article\Stock\StockPendingGroup::line($groups)) ?></span>
    <a class="be-btn be-btn--confirm" href="<?= e($url) ?>" data-window-open="<?= e($url) ?>" data-origin="region:<?= e($region) ?>">Lager in Betrieb nehmen …</a>
</div>
