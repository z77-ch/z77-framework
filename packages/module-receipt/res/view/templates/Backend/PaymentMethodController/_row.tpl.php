<?php
/**
 * One payment-method row of the standard list — the single place that renders it, for the list and
 * for the in-place answer of the switch (FETCH-ROW-001): the node carries
 * `data-entity="paymentMethod:<id>"`.
 *
 *   - «Aktiv»: the inline switch (`data-fetch-toggle`) in the LEFT-aligned leading cell
 *     `be-list__cell--switch`, left of the state icon (table rule 5b, owner 2026-12-08: «der switch gehört links neben das bearbeiten icon»); there is no
 *     delete (receipts keep the code);
 *   - the state icon opens the WINDOW (ADR-047; the origin is the list region);
 *   - Name, Code, Haben (number and name), Reihenfolge, Verwendet (receipts and other records carrying it, `PaymentMethodUsage`).
 *
 * @var \Z77\Module\Receipt\Entities\PaymentMethod $row
 * @var int $usage
 * @var \Z77\Module\Receipt\Ui\ReceiptChoices $choices
 * @var string $actionBase
 */
use Z77\Module\Receipt\Ui\MasterDataListing;

$actionBase = $actionBase ?? \Z77\Module\Receipt\Ui\ReceiptLayout::PAYMENT_METHOD_BASE;
$id         = (int) $row->getId();
$url        = $actionBase . '/edit?id=' . $id;
$active     = $row->isActive();
$state      = $active ? $row->getLabel() . ' öffnen — auf dem Handy wählbar' : $row->getLabel() . ' öffnen — inaktiv, nicht mehr wählbar';
$region     = MasterDataListing::paymentMethods()->region();
?>
                <div class="be-list__item" data-entity="paymentMethod:<?= $id ?>">
                    <div class="be-list__row<?= $active ? '' : ' be-list__row--inactive' ?>">
                        <span class="be-list__cell be-list__cell--switch">
                            <label class="be-switch be-switch--sm" title="<?= $active ? 'Aktiv — auf dem Handy unter «Bezahlt mit»' : 'Inaktiv — Belege damit behalten sie' ?>">
                                <input type="checkbox" class="be-switch__input" aria-label="<?= e('Aktiv: ' . $row->getLabel()) ?>"
                                       data-fetch-toggle="<?= e($actionBase) ?>/toggle-active?id=<?= $id ?>"<?= $active ? ' checked' : '' ?>>
                                <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                            </label>
                        </span>
                        <a class="be-list__cell be-list__state be-list__state--<?= $active ? 'editable' : 'closed' ?>" href="<?= e($url) ?>" data-window-open="<?= e($url) ?>" data-origin="region:<?= e($region) ?>" aria-label="<?= e($state) ?>" title="<?= e($state) ?>"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-edit"/></svg></a>
                        <strong class="be-list__cell be-list__cell--name"><?= e($row->getLabel()) ?><?= $active ? '' : ' <small class="be-list__cell--muted">· inaktiv</small>' ?></strong>
                        <span class="be-list__cell be-list__cell--mono be-list__cell--muted" data-priority="3"><?= e($row->getCode()) ?></span>
                        <span class="be-list__cell"><span class="be-list__cell--mono"><?= e($row->getCreditAccount()) ?></span> <span class="be-list__cell--muted"><?= e($choices->accountName($row->getCreditAccount())) ?></span></span>
                        <span class="be-list__cell be-list__cell--num" data-priority="2"><?= $row->getPosition() ?></span>
                        <span class="be-list__cell be-list__cell--num" data-priority="2"><?= (int) $usage ?></span>
                    </div>
                </div>
