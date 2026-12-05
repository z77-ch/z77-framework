<?php
/**
 * The Sperrliste row's ⋮ context menu (MENU-001; board `NewsletterAbonnenten`): only for an
 * «unzustellbar» address — «Von der Sperrliste nehmen …» opens its confirmation window. An
 * «abgemeldet» address has no ⋮ (only the recipient takes an unsubscribe back); asked anyway, the
 * menu says so in a note.
 *
 * @var \Z77\Module\Newsletter\Entities\NewsletterSuppression $suppression
 * @var string $region  the list region the window answers to
 * @var string $actionBase
 */
$id      = (string) $suppression->getId();
$release = $actionBase . '/confirm-release?id=' . $id;
?>
<div class="be-menu" role="menu" aria-label="Aktionen — «<?= e($suppression->getEmail()) ?>»">
    <?php if ($suppression->getReason() === \Z77\Module\Newsletter\Entities\NewsletterSuppression::REASON_UNDELIVERABLE): ?>
    <a class="be-menu__item" role="menuitem" href="<?= e($release) ?>" data-window-open="<?= e($release) ?>" data-origin="region:<?= e($region) ?>"><svg class="be-icon" width="15" height="15" aria-hidden="true"><use href="#icon-check"/></svg> Von der Sperrliste nehmen …</a>
    <?php else: ?>
    <p class="be-menu__note">Abgemeldet — nur der Empfänger selbst nimmt das zurück.</p>
    <?php endif; ?>
</div>
