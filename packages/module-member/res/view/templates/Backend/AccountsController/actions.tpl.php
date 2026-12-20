<?php
/**
 * An account row's ⋮ context menu (core.js «context menu», MENU-001 — only the items: no header, no
 * «Schliessen») — answered by `listAction()` for `?menu=<id>`. Each item opens its question in the
 * shared popup; the actions check the state again.
 *
 * @var \Z77\Module\Member\Entities\MemberAccount $account
 * @var string $actionBase  URL root of THIS mount — see memberListBase()
 */
use Z77\Module\Member\Ui\MemberAccountListing;
?>
<div class="be-menu" role="menu" aria-label="Aktionen — «<?= e($account->getEmail()) ?>»">
    <?php foreach (MemberAccountListing::actions($account) as $action): ?>
    <button type="button" class="be-menu__item<?= $action['danger'] ? ' be-menu__item--danger' : '' ?>" role="menuitem" title="<?= e($action['title']) ?>"
            data-fetch-get="<?= e($actionBase) ?>/<?= e($action['path']) ?>?id=<?= e(rawurlencode((string) $account->getId())) ?>"><svg class="be-icon" width="15" height="15" aria-hidden="true"><use href="#<?= e($action['icon']) ?>"/></svg> <?= e($action['label']) ?></button>
    <?php endforeach; ?>
</div>
