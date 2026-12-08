<?php
/**
 * Stammdaten › Kontakte › Adresstypen (plan §4a, managed data) — a STANDARD LIST (listing.md,
 * backend-screen.md §4 «The table rule», ui-patterns K7): the head and the search form are the
 * kernel's partials over {@see \Z77\Module\Contact\Ui\AddressTypeListing}, the rows are `_row` —
 * the same partial a save or the switch answers with in place (FETCH-ROW-001). The whole list is a
 * FETCH REGION (`address-type-find-list`): sort and search reload only this part. The filter
 * «Aktive ▾» is the toolbar's (`toolbar`). The table states it (`data-active-filter`,
 * LIST-INACTIVE-STRIKE-001): under «Alle» an inactive row is muted and its name struck through,
 * under «Inaktive» nothing is. No CSS and no JavaScript of its own.
 *
 * There is no delete: `contact_address` rows reference the code (ADR-043 decision 19) — a type is
 * deactivated with its switch. The code itself is out of sight (made from the label on «add»).
 *
 * @var list<\Z77\Module\Contact\Entities\AddressType> $types  the page, filtered and sorted
 * @var array<string,int> $usage  code → number of contact addresses carrying it
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $actionBase  URL root of THIS mount
 */
$actionBase = $actionBase ?? '/backend/contact/address-type';
$listUrl    = $actionBase . '/list';
$link       = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
$filter     = $state->extra('active');
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\Shared') ?>
            <h2 class="be-list__section-title">Adresstypen</h2>
            <span class="be-list__section-badge" title="Adresstypen"><?= $paging->total ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>" data-entity-list="addressType" data-active-filter="<?= e($filter) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($types as $type): ?>
                <?= $this->partial('Backend/AddressTypeController/_row', [
                    'type'       => $type,
                    'count'      => $usage[$type->getCode()] ?? 0,
                    'definition' => $definition,
                    'actionBase' => $actionBase,
                ], 'Z77\\Module\\Contact') ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($types === []): ?>
        <p class="be-list__empty"><?= $state->isActive() ? 'Kein Adresstyp gefunden.' : ($filter === 'inactive' ? 'Kein inaktiver Adresstyp.' : 'Noch kein Adresstyp.') ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Adresstypen',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
