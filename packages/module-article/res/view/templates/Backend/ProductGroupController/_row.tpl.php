<?php
/**
 * One product-group row of the tree table (`.be-list__row`, LIST-TREE-001; the chart of accounts'
 * pattern, owner 2026-12-09 — backend-screen.md §4 «hierarchies search like a list»). The ROW
 * carries `data-entity="product-group:<id>"` (not its item: a group's item holds its sub-groups).
 *
 *   - «Aktiv»: the switch, at once (`data-fetch-toggle`) — an inactive group is not offered when an
 *     article is placed; what hangs there stays. An inactive row is muted and its name struck
 *     through (LIST-INACTIVE-STRIKE-001, the table states its filter), no word «inaktiv»;
 *   - ⋮ opens the row's CONTEXT MENU (`data-menu-open` → `actions`: «Bearbeiten», «Untergruppe
 *     anlegen» — each opens the group WINDOW; table rule 5c, owner 2026-12-09: the shape of the
 *     contact groups' row menu);
 *   - «Name» — indented one step per level (`be-list__cell--depth`); a group with sub-groups carries
 *     the heading's weight (`--group --l1`). A `<label for>` of the column search: a click opens the
 *     search «Name»;
 *   - «Vorgabe» — the defaults it gives NEW articles (its own; an inherited one is not repeated);
 *   - «Artikel» — the articles of the group, sub-groups included, inactive ones too: a link to the
 *     article list filtered by this group under «Alle», so the list shows as many as the count says
 *     (the contact groups' rule). No trailing icon (every row icon at the START, backend-screen.md §4 —
 *     «+ Untergruppe» moved into the ⋮ menu, owner 2026-12-09).
 *
 * @var \Z77\Module\Article\Entities\ProductGroup $group
 * @var int $depth     0 = a root
 * @var int $children  direct sub-groups
 * @var int $products  articles hanging directly here
 * @var int $within    articles here and below
 * @var \Z77\Shared\Listing\ListDefinition $definition  optional — default `ProductGroupListing::definition()`
 * @var string $actionBase
 * @var string $articleList
 */
use Z77\Module\Article\Ui\ProductGroupListing;

$id         = (int) $group->getId();
$definition = $definition ?? ProductGroupListing::definition();
$active     = $group->isActive();
$defaults   = array_filter([
    $group->getDefaultTaxCode() !== '' ? 'MWST ' . $group->getDefaultTaxCode() : '',
    $group->getDefaultRevenueAccount() !== '' ? 'Konto ' . $group->getDefaultRevenueAccount() : '',
]);
$weight     = $children > 0 ? ' be-list__row--group be-list__row--l1' : '';
?>
                    <div class="be-list__row<?= $weight ?><?= $active ? '' : ' be-list__row--inactive' ?>" data-entity="product-group:<?= $id ?>">
                        <span class="be-list__cell be-list__cell--switch">
                            <label class="be-switch be-switch--sm" title="<?= $active ? 'Aktiv — wird beim Einordnen eines Artikels angeboten' : 'Inaktiv — Artikel, die darin hängen, bleiben darin' ?>">
                                <input type="checkbox" class="be-switch__input" aria-label="<?= e('Aktiv: Warengruppe ' . $group->getName()) ?>"
                                       data-fetch-toggle="<?= e($actionBase) ?>/toggle-active?id=<?= $id ?>"<?= $active ? ' checked' : '' ?>>
                                <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                            </label>
                        </span>
                        <span class="be-list__cell"><button type="button" class="be-tree__menu" title="Aktionen" aria-label="Aktionen — «<?= e($group->getName()) ?>»" aria-haspopup="menu" aria-expanded="false" data-menu-open="<?= e($actionBase) ?>/actions?id=<?= $id ?>">⋮</button></span>
                        <label class="be-list__cell be-list__cell--name be-list__cell--depth" style="--node-depth:<?= (int) $depth ?>" for="<?= e($definition->inputId('f_name')) ?>" data-field="name"><?= e($group->getName()) ?></label>
                        <span class="be-list__cell be-list__cell--muted" title="Vorgaben für neue Artikel" data-field="defaults"><?= e(implode(', ', $defaults)) ?></span>
                        <span class="be-list__cell be-list__cell--num" data-field="articles"><a href="<?= e($articleList . '?active=all&group=' . $id) ?>" title="<?= $products === $within ? 'Artikel dieser Warengruppe zeigen' : $products . ' direkt hier, ' . $within . ' mit Untergruppen — zeigen' ?>"><?= (int) $within ?></a></span>
                    </div>
