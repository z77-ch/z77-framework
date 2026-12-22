<?php
/**
 * An open row's ⋮ of the open-item list (core.js «context menu», MENU-001; table rule 5c, owner
 * 2026-12-08): «Beleg öffnen» — the document's mask, read-only (it is final) — and, while
 * something is open, «Zahlung erfassen …» — the document screen's payment form. Both open a
 * WINDOW (ADR-047) with the origin of the list region (the menu stands outside it), so a save
 * reloads the list.
 *
 * @var \Z77\Module\Debtor\Entities\Invoice $document
 * @var bool   $payable
 * @var string $region
 * @var string $documentBase
 */
$id      = (int) $document->getId();
$open    = $documentBase . '/edit?id=' . $id;
$payment = $documentBase . '/payment?id=' . $id;
$ic      = fn(string $name) => '<svg class="be-icon" width="15" height="15" aria-hidden="true"><use href="#' . $name . '"/></svg>';
?>
<div class="be-menu" role="menu" aria-label="Aktionen: «<?= e($document->documentName()) ?>»">
    <a class="be-menu__item" role="menuitem" href="<?= e($open) ?>" data-window-open="<?= e($open) ?>" data-origin="region:<?= e($region) ?>"><?= raw($ic('icon-lock')) ?> Beleg öffnen</a>
    <?php if ($payable): ?>
    <a class="be-menu__item" role="menuitem" href="<?= e($payment) ?>" data-window-open="<?= e($payment) ?>" data-origin="region:<?= e($region) ?>"><?= raw($ic('icon-plus')) ?> Zahlung erfassen …</a>
    <?php endif; ?>
</div>
