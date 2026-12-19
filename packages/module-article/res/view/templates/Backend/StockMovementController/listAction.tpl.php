<?php
/**
 * Auftragswesen › Lager › Bewegungen (P7b stage 2, board «Lager · 2» B2) — the stock journal as a
 * STANDARD LIST (listing.md), read only, newest first: the head and the search form are the kernel's
 * partials over {@see \Z77\Module\Article\Ui\StockMovementListing}, the rows `_row`. The whole list is
 * a FETCH REGION (`stock-movement-list`). A list without view tabs keeps its title «Bewegungen».
 * No CSS and no JavaScript of its own.
 *
 * @var list<\Z77\Module\Article\Stock\StockMovementRow> $rows
 * @var array<int, array{kind: string, document: string, href: ?string, step: string}> $words  movement id → the source's words
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Article\Ui\StockLayout::MOVEMENTS_BASE;
$listUrl    = $actionBase . '/list';
$link       = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <h2 class="be-list__section-title">Bewegungen</h2>
            <span class="be-list__section-badge" title="Bewegungen"><?= $paging->total ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>" data-entity-list="stock-movement">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($rows as $row): ?>
                <?= $this->partial('Backend/StockMovementController/_row', [
                    'row'        => $row,
                    'words'      => $words[$row->id] ?? ['kind' => $row->kind, 'document' => '', 'href' => null, 'step' => ''],
                    'definition' => $definition,
                ], 'Z77\\Module\\Article') ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($rows === []): ?>
        <p class="be-list__empty"><?= $state->isActive() || $state->extra('kind') !== 'all' || $state->extra('group') !== '' ? 'Keine Bewegung gefunden.' : 'Noch keine Lagerbewegung.' ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Bewegungen',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
