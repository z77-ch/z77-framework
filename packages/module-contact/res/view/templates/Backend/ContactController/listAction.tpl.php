<?php
/**
 * Kontakte (plan §4a) — a STANDARD LIST (listing.md, backend-screen.md §4 «The table rule»,
 * ui-patterns K1): the head and the search form are the kernel's partials over
 * {@see \Z77\Module\Contact\Ui\ContactListing}, the rows are `_row` — the same partial a save or
 * the switch answers with in place (FETCH-ROW-001). The whole list is a FETCH REGION
 * (`contact-find-list`): sort, search and page reload only this part. The filters «Aktive ▾» and
 * «Rolle ▾» are the toolbar's (`toolbar`); «Zurücksetzen» drops search and sort, the filters stay.
 *
 * The table states its active-state filter (`data-active-filter`, LIST-INACTIVE-STRIKE-001): under
 * «Alle» an inactive row is muted and its name struck through, under «Inaktive» nothing is — the
 * CSS keys on it (`_list.scss`).
 *
 * «Spalten» (`partials/listColumns`, table rule 7, list-columns-bauplan C4) at the header's left;
 * `$definition` is the user's chosen one (`ColumnChoice::apply()`), handed to `_row` with the
 * page's `cells` of the two columns off by default — the contributed ones and «Gruppen» (owner
 * 2026-12-09, `ContactControllerTrait::contactRowCells()`).
 *
 * There is no delete: a contact is deactivated with its switch (documents reference it by id).
 * No CSS and no JavaScript of its own.
 *
 * @var list<\Z77\Module\Contact\Entities\Contact> $contacts  the page, filtered and sorted
 * @var array<int, list<\Z77\Module\Contact\Entities\ContactAddress>> $linksByContact  contact id → links
 * @var array{columns: array<string, \Z77\Module\Contact\Columns\ContactColumnInterface>, values: array<int, array<string, string>>, groups: array<int, array{0: string, 1: string}>} $cells
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var \Z77\Shared\Listing\ListState $state
 * @var \Z77\Shared\Paging\Paging $paging
 * @var string $actionBase  URL root of THIS mount
 */
$actionBase = $actionBase ?? '/backend/contact/contact';
$cells      = $cells ?? ['columns' => [], 'values' => [], 'groups' => []];
$listUrl    = $actionBase . '/list';
$link       = static fn(array $changes = []): string => $listUrl . '?' . $state->query($changes);
$filter     = $state->extra('active');
$empty      = match (true) {
    $state->isActive()                                    => 'Kein Kontakt gefunden.',
    $state->extra('role') !== '' || $filter === 'inactive' => 'Kein Kontakt in dieser Auswahl.',
    default                                               => 'Noch kein Kontakt.',
};
?>
<div class="be-list" data-fetch-region="<?= e($definition->region()) ?>">
    <div class="be-list__section">
        <div class="be-list__section-header">
            <?= $this->partial('partials/listColumns', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <?= $this->partial('partials/listReset', ['state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
            <h2 class="be-list__section-title">Kontakte</h2>
            <span class="be-list__section-badge" title="Kontakte"><?= $paging->total ?></span>
        </div>

        <?= $this->partial('partials/listFind', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>

        <div class="be-list__frame">
            <div class="be-list__table be-list__table--drop" style="<?= e($definition->style()) ?>" data-entity-list="contact" data-active-filter="<?= e($filter) ?>">
                <?= $this->partial('partials/listHead', ['definition' => $definition, 'state' => $state, 'action' => $listUrl], 'Z77\\Shared') ?>
                <?php foreach ($contacts as $contact): ?>
                <?= $this->partial('Backend/ContactController/_row', [
                    'contact'    => $contact,
                    'links'      => $linksByContact[$contact->getId()] ?? [],
                    'columns'    => $cells['columns'],
                    'values'     => $cells['values'][$contact->getId()] ?? [],
                    'groupCell'  => $cells['groups'][$contact->getId()] ?? ['', ''],
                    'definition' => $definition,
                    'actionBase' => $actionBase,
                ], 'Z77\\Module\\Contact') ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($contacts === []): ?>
        <p class="be-list__empty"><?= e($empty) ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/pager', [
            'paging'      => $paging,
            'pageLink'    => static fn(int $p): string => $link(['page' => $p]),
            'unit'        => 'Kontakte',
            'regionLinks' => true,
        ], 'Z77\\Shared') ?>
    </div>
</div>
