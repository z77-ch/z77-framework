<?php
/**
 * Stammdaten › Auftragswesen › Artikel (plan §9.5) — a STANDARD LIST (listing.md): the head and the
 * search form are the kernel's partials over {@see \Z77\Module\Article\Ui\ArticleListing}, the
 * rows are `_row` — the same partial the switch answers with in place (FETCH-ROW-001). The whole
 * list is a FETCH REGION (`article-find-list`): sort / page / search reload only this part, and
 * a save in the article window reloads it (`refresh-region`). «Spalten» (`partials/listColumns`, table
 * rule 7, list-columns-bauplan C2) at the header's left; `$definition` is the user's chosen one
 * (`ColumnChoice::apply()`), handed to `_row`. The filters «Warengruppe» and «Aktive ▾» are the
 * toolbar's (`groupPicker`, `toolbar`); the table states the second (`data-active-filter`,
 * LIST-INACTIVE-STRIKE-001): under «Alle» an inactive article is struck through. One switched off
 * under «Aktive» stays in view until the next load. No CSS and no JavaScript of its own.
 *
 * @var list<\Z77\Module\Article\Entities\Product> $products
 * @var array<int, array{variant: ?\Z77\Module\Article\Entities\Variant, price: ?\Z77\Module\Article\Entities\Price, path: string, figure: ?\Z77\Module\Article\Stock\StockFigure}> $rows
 * @var \Z77\Module\Article\Services\ProductGroupTree $tree
 * @var int|null $group  the group the list is filtered by (the toolbar's tree picker), null = all
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Article\Ui\ArticleLayout::BASE;
$listUrl    = $actionBase . '/list';
$link       = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
$filter     = $state->extra('active');
$empty      = match (true) {
    $state->isActive()                                           => 'Kein Artikel gefunden.',
    $filter === 'inactive', $group !== null && $filter !== 'all' => 'Kein Artikel in dieser Auswahl.',
    $group !== null                                              => 'In dieser Warengruppe hängt noch kein Artikel.',
    default                                                      => 'Noch kein Artikel erfasst.',
};
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <h2 class="be-list__section-title">Artikel<?php if ($group !== null): ?> <small class="be-list__cell--muted">· <?= e($tree->path($group)) ?><?= $tree->childCount($group) > 0 ? " mit Untergruppen" : "" ?></small><?php endif; ?></h2>
            <span class="be-list__section-badge" title="Artikel"><?= $paging->total ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>" data-entity-list="article" data-active-filter="<?= e($filter) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($products as $product): ?>
                <?= $this->partial('Backend/ArticleController/_row', [
                    'product'    => $product,
                    'variant'    => $rows[$product->getId()]['variant'] ?? null,
                    'price'      => $rows[$product->getId()]['price'] ?? null,
                    'path'       => $rows[$product->getId()]['path'] ?? '',
                    'figure'     => $rows[$product->getId()]['figure'] ?? null,
                    'definition' => $definition,
                    'actionBase' => $actionBase,
                ], 'Z77\\Module\\Article') ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($products === []): ?>
        <p class="be-list__empty"><?= e($empty) ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Artikel',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
