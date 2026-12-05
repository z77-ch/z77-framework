<?php
/**
 * The subscriber row's ⋮ context menu (core.js «context menu», MENU-001; board
 * `NewsletterAbonnenten`): «Öffnen» opens the subscriber window, «Abmelden …» and «Löschen …» their
 * confirmation windows (danger — the confirmation follows). Only the items: no header, no close.
 *
 * @var \Z77\Module\Newsletter\Entities\NewsletterSubscriber $subscriber
 * @var string $region  the list region the windows answer to
 * @var string $actionBase
 */
$ic     = fn(string $name) => '<svg class="be-icon" width="15" height="15" aria-hidden="true"><use href="#' . $name . '"/></svg>';
$id     = (string) $subscriber->getId();
$origin = 'region:' . $region;
$open   = $actionBase . '/edit?id=' . $id;
$leave  = $actionBase . '/confirm-unsubscribe?id=' . $id;
$drop   = $actionBase . '/confirm-delete?id=' . $id;
?>
<div class="be-menu" role="menu" aria-label="Aktionen — «<?= e($subscriber->getEmail()) ?>»">
    <a class="be-menu__item" role="menuitem" href="<?= e($open) ?>" data-window-open="<?= e($open) ?>" data-origin="<?= e($origin) ?>"><?= raw($ic('icon-edit')) ?> Öffnen</a>
    <a class="be-menu__item be-menu__item--danger" role="menuitem" href="<?= e($leave) ?>" data-window-open="<?= e($leave) ?>" data-origin="<?= e($origin) ?>"><?= raw($ic('icon-x')) ?> Abmelden …</a>
    <a class="be-menu__item be-menu__item--danger" role="menuitem" href="<?= e($drop) ?>" data-window-open="<?= e($drop) ?>" data-origin="<?= e($origin) ?>"><?= raw($ic('icon-trash')) ?> Löschen …</a>
</div>
