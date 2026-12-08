<?php
/**
 * The context menu of a contact-group row (⋮, core.js «context menu», backend-screen.md §4 table
 * rule 5c — three actions). Opened from the row's `data-menu-open`; each item opens its MODAL
 * dialog by `data-fetch-get` (core-wired when the menu opens). Only the items — no header, no
 * action row.
 *
 * @var \Z77\Module\Contact\Entities\ContactGroup $group
 * @var string $actionBase
 */
$id = (int) $group->getId();
$ic = static fn(string $name): string => '<svg class="be-icon" width="15" height="15" aria-hidden="true"><use href="#' . $name . '"/></svg>';
?>
<div class="be-menu" role="menu" aria-label="Aktionen — «<?= e($group->getName()) ?>»">
    <button type="button" class="be-menu__item" role="menuitem" data-fetch-get="<?= e($actionBase) ?>/edit?id=<?= $id ?>"><?= raw($ic('icon-edit')) ?> Bearbeiten</button>
    <button type="button" class="be-menu__item" role="menuitem" data-fetch-get="<?= e($actionBase) ?>/add?parent=<?= $id ?>"><?= raw($ic('icon-folder-plus')) ?> Untergruppe anlegen</button>
    <button type="button" class="be-menu__item be-menu__item--danger" role="menuitem" data-fetch-get="<?= e($actionBase) ?>/confirm-delete?id=<?= $id ?>"><?= raw($ic('icon-trash')) ?> Löschen …</button>
</div>
