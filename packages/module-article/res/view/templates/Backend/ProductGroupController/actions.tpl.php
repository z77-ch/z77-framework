<?php
/**
 * The context menu of a product-group row (⋮, core.js «context menu», backend-screen.md §4 table
 * rule 5c — two actions; owner 2026-12-09: the shape of the contact groups' row menu, the trailing
 * «+ Untergruppe» icon went into it). Opened from the row's `data-menu-open`; each item opens the
 * group WINDOW (`data-window-open`, ADR-047 — the href stays for a ctrl-click and a browser without
 * the script); the window's save reloads the tree region. Only the items — no header, no action row.
 *
 * @var \Z77\Module\Article\Entities\ProductGroup $group
 * @var string $actionBase
 */
use Z77\Module\Article\Ui\ProductGroupLayout;

$id       = (int) $group->getId();
$edit     = $actionBase . '/edit?id=' . $id;
$addChild = $actionBase . '/add?parent=' . $id;
$origin   = 'region:' . ProductGroupLayout::REGION;
$ic       = static fn(string $name): string => '<svg class="be-icon" width="15" height="15" aria-hidden="true"><use href="#' . $name . '"/></svg>';
?>
<div class="be-menu" role="menu" aria-label="Aktionen für «<?= e($group->getName()) ?>»">
    <a class="be-menu__item" role="menuitem" href="<?= e($edit) ?>" data-window-open="<?= e($edit) ?>" data-origin="<?= e($origin) ?>"><?= raw($ic('icon-edit')) ?> Bearbeiten</a>
    <a class="be-menu__item" role="menuitem" href="<?= e($addChild) ?>" data-window-open="<?= e($addChild) ?>" data-origin="<?= e($origin) ?>"><?= raw($ic('icon-folder-plus')) ?> Untergruppe anlegen</a>
</div>
