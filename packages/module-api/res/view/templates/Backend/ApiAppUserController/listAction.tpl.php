<?php
/**
 * Stammdaten › System › App-Benutzer (board «App-Benutzer», approved 2026-11-12). A STANDARD LIST
 * (listing.md): head and search form are the kernel's partials over
 * {@see \Z77\Module\Api\Ui\ApiAppUserListing}, the rows are `_row`; no CSS and no JavaScript of its
 * own:
 *
 *   - every row starts with its state icon, which opens the app user as a WINDOW (ADR-047), then
 *     the ⋮ that opens its CONTEXT MENU (MENU-001);
 *   - Verknüpfte Person and App-E-Mail are `<label for>` of their column's search field;
 *   - the whole list is a FETCH REGION: tabs, sort, page, search and a window's save reload only
 *     this part;
 *   - «Spalten» (`partials/listColumns`, table rule 7, list-columns-bauplan C4) at the header's
 *     left: `$definition` is the user's chosen one (`ColumnChoice::apply()`), handed to `_row`.
 *
 * @var list<array<string, mixed>> $rows  one `_row` context per app user
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Api\Ui\ApiAppUserLayout::BASE;
$listUrl    = $actionBase . '/list';
$link       = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
$view       = $state->extra('view');
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <?php /* No section title: the active view tab names the list (owner 2026-11-27, LIST-TAB-TITLE-001). */ ?>
    <div class="be-list__section" role="region" aria-label="<?= e($view === 'all' ? 'Alle App-Benutzer' : 'Aktive App-Benutzer') ?>">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <span class="be-list__section-badge" title="App-Benutzer"><?= $paging->total ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($rows as $row): ?>
                <?= $this->partial('Backend/ApiAppUserController/_row', $row + ['definition' => $definition, 'actionBase' => $actionBase], 'Z77\\Module\\Api') ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($rows === []): ?>
        <p class="be-list__empty"><?= $state->isActive() ? 'Kein App-Benutzer gefunden.' : ($view === 'all'
            ? 'Noch kein App-Benutzer — «+ App-Benutzer» legt den ersten an.'
            : 'Kein aktiver App-Benutzer — «+ App-Benutzer» legt einen an.') ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'App-Benutzer',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
