<?php
/**
 * One contact-group row of the tree (`.be-tree__node`, the hub-tree anatomy with the ONE lead slot
 * ⋮ — `be-tree--lead-menu`, contact-groups-bauplan.md §6.2). ONE line, no second line, no trailing
 * icon (backend-screen.md §4 — the review of 2026-12-07 removed the Warengruppen row's v1 tools):
 *
 *   - ⋮ opens the row's CONTEXT MENU (`data-menu-open` → `actions`: «Bearbeiten», «Untergruppe
 *     anlegen», «Löschen …» — table rule 5c);
 *   - the name — a group with sub-groups in bold;
 *   - «12 Kontakte» muted: the DISTINCT contacts of the group and its sub-groups
 *     (`memberTotals()`), a link to the contact list filtered by the group («Alle», so the number
 *     and the list agree — inactive members count too); nothing at 0.
 *
 * @var \Z77\Module\Contact\Entities\ContactGroup $group
 * @var int    $depth        0 = a root
 * @var bool   $hasChildren
 * @var int    $members      contacts here and below, each once
 * @var string $actionBase
 * @var string $contactList  the contact list URL
 */
$id      = (int) $group->getId();
$members = (int) ($members ?? 0);
$filter  = ($contactList ?? '/backend/contact/contact/list') . '?' . http_build_query(['active' => 'all', 'group' => $id]);
?>
            <div class="be-tree__node" style="--node-depth:<?= (int) $depth ?>" data-entity="contactGroup:<?= $id ?>">
                <div class="be-tree__row">
                    <button type="button" class="be-tree__menu" title="Aktionen" aria-label="Aktionen — «<?= e($group->getName()) ?>»" aria-haspopup="menu" aria-expanded="false"
                            data-menu-open="<?= e($actionBase) ?>/actions?id=<?= $id ?>">⋮</button>
                    <span class="be-tree__name"><?= !empty($hasChildren) ? '<strong>' . e($group->getName()) . '</strong>' : e($group->getName()) ?></span>
                    <span class="be-tree__route be-tree__tools">
                        <?php if ($members > 0): ?>
                        <a class="be-tree__meta" href="<?= e($filter) ?>"><?= $members === 1 ? '1 Kontakt' : $members . ' Kontakte' ?></a>
                        <?php endif; ?>
                    </span>
                </div>
            </div>
