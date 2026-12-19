<?php
/**
 * Auftragswesen › Lager › Inventur (P7b stage 5, board «Lager · 3» B4) — a STANDARD LIST (listing.md)
 * over {@see \Z77\Module\Article\Ui\StocktakeListing}, its view tabs in the toolbar; a list with tabs
 * has no title. The whole list is a FETCH REGION (`stocktake-list`): sort / page / search and every
 * save of a window reload only this part. No CSS and no JavaScript of its own.
 *
 * @var list<\Z77\Module\Article\Stock\StocktakeListRow> $rows
 * @var string $view
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $actionBase
 */
use Z77\Module\Article\Ui\StocktakeListing;

$actionBase = $actionBase ?? \Z77\Module\Article\Ui\StockLayout::STOCKTAKE_BASE;
$listUrl    = $actionBase . '/list';
$link       = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section" role="region" aria-label="<?= e(StocktakeListing::VIEWS[$view]) ?>">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <span class="be-list__section-badge" title="Inventuren"><?= $paging->total ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>" data-entity-list="stocktake">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($rows as $row): ?>
                <?= $this->partial('Backend/StocktakeController/_row', [
                    'row'        => $row,
                    'view'       => $view,
                    'definition' => $definition,
                    'actionBase' => $actionBase,
                ], 'Z77\\Module\\Article') ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($rows === []): ?>
        <p class="be-list__empty"><?= $state->isActive() ? 'Keine Inventur gefunden.' : ($view === StocktakeListing::VIEW_OPEN ? 'Keine Inventur offen.' : 'Noch keine Inventur abgeschlossen.') ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Inventuren',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
