<?php
/**
 * One contact-group row of the tree table (`.be-list__row`, LIST-TREE-001; the chart of accounts'
 * pattern, owner 2026-12-09 — backend-screen.md §4 «hierarchies search like a list»). The ROW
 * carries `data-entity="contactGroup:<id>"` (not its item: a group's item holds its sub-groups).
 * ONE line, no trailing icon:
 *
 *   - ⋮ — the one leading cell (table rule 5c, three actions): the row's CONTEXT MENU
 *     (`data-menu-open` → `actions`: «Bearbeiten», «Untergruppe anlegen», «Löschen …»). No switch:
 *     a group has no `active` (plan D3);
 *   - «Name» — indented one step per level (`be-list__cell--depth`); a group with sub-groups
 *     carries the heading's weight (`--group --l1`). A `<label for>` of the column search: a click
 *     opens the search «Name»;
 *   - «Kürzel» — the same for the search «Kürzel» (empty without one);
 *   - «Kontakte» — the DISTINCT contacts of the group and its sub-groups (`memberTotals()`), a link
 *     to the contact list filtered by the group («Alle», so the number and the list agree —
 *     inactive members count too); nothing at 0.
 *
 * @var \Z77\Module\Contact\Entities\ContactGroup $group
 * @var int    $depth        0 = a root
 * @var bool   $hasChildren
 * @var int    $members      contacts here and below, each once
 * @var \Z77\Shared\Listing\ListDefinition $definition  optional — default `ContactGroupListing::definition()`
 * @var string $actionBase
 * @var string $contactList  the contact list URL
 */
use Z77\Module\Contact\Ui\ContactGroupListing;

$id         = (int) $group->getId();
$members    = (int) ($members ?? 0);
$definition = $definition ?? ContactGroupListing::definition();
$filter     = ($contactList ?? '/backend/contact/contact/list') . '?' . http_build_query(['active' => 'all', 'group' => $id]);
$weight     = !empty($hasChildren) ? ' be-list__row--group be-list__row--l1' : '';
?>
                    <div class="be-list__row<?= $weight ?>" data-entity="contactGroup:<?= $id ?>">
                        <span class="be-list__cell"><button type="button" class="be-tree__menu" title="Aktionen" aria-label="Aktionen — «<?= e($group->getName()) ?>»" aria-haspopup="menu" aria-expanded="false" data-menu-open="<?= e($actionBase) ?>/actions?id=<?= $id ?>">⋮</button></span>
                        <label class="be-list__cell be-list__cell--name be-list__cell--depth" style="--node-depth:<?= (int) $depth ?>" for="<?= e($definition->inputId('f_name')) ?>" data-field="name"><?= e($group->getName()) ?></label>
                        <label class="be-list__cell be-list__cell--mono" for="<?= e($definition->inputId('f_code')) ?>" data-field="code"><?= e((string) $group->getCode()) ?></label>
                        <span class="be-list__cell be-list__cell--num" data-field="members"><?php if ($members > 0): ?><a href="<?= e($filter) ?>" title="<?= $members === 1 ? '1 Kontakt' : $members . ' Kontakte' ?> dieser Gruppe zeigen"><?= $members ?></a><?php endif; ?></span>
                    </div>
