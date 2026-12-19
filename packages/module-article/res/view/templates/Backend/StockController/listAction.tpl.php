<?php
/**
 * Auftragswesen › Lager › Bestand (P7b stage 2, board «Lager · 1» B1) — a STANDARD LIST (listing.md):
 * the head and the search form are the kernel's partials over {@see \Z77\Module\Article\Ui\StockListing},
 * the rows are `_row`. The whole list is a FETCH REGION (`stock-list`): sort / page / search reload
 * only this part. «Spalten» at the header's left («Einstandswert» and «Wert» start hidden); a list
 * without view tabs keeps its title «Bestand». No CSS and no JavaScript of its own; a negative figure
 * wears the cell class `be-list__cell--negative` (red, owner Q2).
 *
 * @var list<\Z77\Module\Article\Stock\StockListRow> $rows
 * @var array<int, string> $paths  variant id → the path of its product group
 * @var \Z77\Module\Article\Services\ProductGroupTree $tree
 * @var int|null $group
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $actionBase
 * @var list<\Z77\Module\Article\Stock\StockPendingGroup> $goLive  the step «Lager in Betrieb nehmen» — empty = done (stage 4)
 */
$actionBase = $actionBase ?? \Z77\Module\Article\Ui\StockLayout::BASE;
$listUrl    = $actionBase . '/list';
$link       = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section">
        <?= $this->partial('Backend/StockController/_goLiveStep', ['groups' => $goLive ?? [], 'region' => $definition->region(), 'actionBase' => $actionBase], 'Z77\\Module\\Article') ?>
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <h2 class="be-list__section-title">Bestand<?php if ($group !== null): ?> <small class="be-list__cell--muted">· <?= e($tree->path($group)) ?><?= $tree->childCount($group) > 0 ? ' mit Untergruppen' : '' ?></small><?php endif; ?></h2>
            <span class="be-list__section-badge" title="Artikel"><?= $paging->total ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>" data-entity-list="stock" data-active-filter="<?= e($state->extra('active')) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($rows as $row): ?>
                <?= $this->partial('Backend/StockController/_row', [
                    'row'        => $row,
                    'path'       => $paths[$row->variantId] ?? '',
                    'definition' => $definition,
                    'actionBase' => $actionBase,
                ], 'Z77\\Module\\Article') ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($rows === []): ?>
        <p class="be-list__empty"><?= $state->isActive() || $state->extra('stock') !== 'all' || $state->extra('active') !== 'active' ? 'Kein Artikel gefunden.' : 'Noch kein Artikel mit «Führt Bestand».' ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Artikel',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
