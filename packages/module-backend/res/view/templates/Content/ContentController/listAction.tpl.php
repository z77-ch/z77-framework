<?php
/**
 * Webseiten › Inhalte — a STANDARD LIST (listing.md, backend-screen.md §4 «The table rule»; owner
 * 2026-12-09: board «Inhalte», variant B without the column «Sprachen»): the head and the search
 * form are the kernel's partials over {@see \Z77\Module\Backend\Ui\Content\ContentListing}, the
 * rows are `_row` — the same partial the switch answers with in place (FETCH-ROW-001). One row per
 * content in the editing language; its variants and versions are no rows of their own (the
 * window «Versionen», the row's ⋮). The whole list is a FETCH REGION (`content-find-list`): sort,
 * search and page reload only this part; a save, a create or «Variante anlegen» refreshes it.
 *
 * The toolbar (`list.hc2`) holds the language tabs and the filter «Status»; the table states the
 * filter (`data-active-filter`, LIST-INACTIVE-STRIKE-001): under «Alle» an inactive row is muted
 * and its title struck through. The list keeps its title «Inhalte»: the language tabs are no view
 * tabs (LIST-TAB-TITLE-001). «Spalten» (`partials/listColumns`, table rule 7) at the header's left;
 * `$definition` is the user's chosen one (`ColumnChoice::apply()`). No CSS and no JavaScript of its own.
 *
 * @var list<\Z77\Module\Backend\Ui\Content\ContentEntry> $entries  the page, filtered and sorted
 * @var array<string, string> $groups  the configured groups, key → label
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 */
use Z77\Module\Backend\Ui\Content\ContentListing;

$listUrl = ContentListing::LIST_URL;
$link    = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
$filter  = $state->extra('active');
$empty   = match (true) {
    $state->isActive()     => 'Kein Inhalt gefunden.',
    $filter === 'inactive' => 'Kein inaktiver Inhalt.',
    $filter === 'active'   => 'Kein aktiver Inhalt in dieser Sprache.',
    default                => 'Noch keine Inhalte in dieser Sprache.',
};
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <h2 class="be-list__section-title">Inhalte</h2>
            <span class="be-list__section-badge" title="Inhalte"><?= $paging->total ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>" data-entity-list="content" data-active-filter="<?= e($filter) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($entries as $entry): ?>
                <?= $this->partial('Content/ContentController/_row', [
                    'entry'      => $entry,
                    'groups'     => $groups,
                    'definition' => $definition,
                ], 'Z77\\Module\\Backend') ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($entries === []): ?>
        <p class="be-list__empty"><?= e($empty) ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Inhalte',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
