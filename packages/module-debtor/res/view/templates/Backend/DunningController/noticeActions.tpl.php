<?php
/**
 * A «Gemahnt» row's ⋮ (core.js «context menu», MENU-001; owner 2026-11-13, rebuilt with the tabs
 * 2026-12-09 — the board 5a): «Rechnung öffnen» (the invoice WINDOW, ADR-047; the menu stands
 * outside the list region, so the window names it as its origin — a save reloads the list), «Mahnung
 * als PDF öffnen» (a new tab), with module-mailing «Per E-Mail senden …» — «Erneut senden …» once a
 * mail of the notice waits or went out —, and «Gebühren-Beleg n öffnen» when the notice carries a
 * fee. The invoice number in the row is no link any more.
 *
 * @var \Z77\Module\Debtor\Entities\DunningNotice $notice
 * @var string $actionBase
 * @var string $invoiceBase
 * @var string $region  the «Gemahnt» list region
 * @var bool   $mailable
 * @var bool   $again
 */
$id          = (int) $notice->getId();
$invoiceBase = $invoiceBase ?? '/backend/finance/invoice';
$invoiceUrl  = $invoiceBase . '/edit?id=' . (int) $notice->getInvoice()->getId();
$fee         = $notice->getFeeInvoice();
$origin      = ($region ?? '') !== '' ? ' data-origin="region:' . e($region) . '"' : '';
$ic          = fn(string $name) => '<svg class="be-icon" width="15" height="15" aria-hidden="true"><use href="#' . $name . '"/></svg>';
?>
<div class="be-menu" role="menu" aria-label="Aktionen — Mahnung zu «<?= e($notice->getInvoice()->documentName()) ?>»">
    <a class="be-menu__item" role="menuitem" href="<?= e($invoiceUrl) ?>" data-window-open="<?= e($invoiceUrl) ?>"<?= raw($origin) ?>><?= raw($ic('icon-lock')) ?> Rechnung öffnen</a>
    <a class="be-menu__item" role="menuitem" href="<?= e($actionBase . '/notice-pdf?id=' . $id) ?>" target="_blank" rel="noopener"><?= raw($ic('icon-file-text')) ?> Mahnung als PDF öffnen</a>
    <?php if ($mailable): ?>
    <a class="be-menu__item" role="menuitem" href="<?= e($actionBase . '/confirm-notice-mail?id=' . $id) ?>"><?= raw($ic('icon-mail')) ?> <?= $again ? 'Erneut senden …' : 'Per E-Mail senden …' ?></a>
    <?php endif; ?>
    <?php if ($fee !== null): $feeUrl = $invoiceBase . '/edit?id=' . (int) $fee->getId(); ?>
    <a class="be-menu__item" role="menuitem" href="<?= e($feeUrl) ?>" data-window-open="<?= e($feeUrl) ?>"<?= raw($origin) ?>><?= raw($ic('icon-lock')) ?> Gebühren-Beleg <?= e((string) $fee->getNumber()) ?> öffnen</a>
    <?php endif; ?>
</div>
