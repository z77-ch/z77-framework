<?php
/**
 * One template row of the standard list — the single place that renders it, for the list and for
 * the in-place answer of the switch (FETCH-ROW-001): the node carries
 * `data-entity="receiptTemplate:<id>"`, the address `FetchResponse::rowTarget()` builds.
 *
 *   - «Aktiv»: the inline switch (`data-fetch-toggle`) in the LEFT-aligned leading cell
 *     `be-list__cell--switch`, left of the state icon (table rule 5b, owner 2026-12-08: «der switch gehört links neben das bearbeiten icon»); there is no
 *     delete (receipts keep the code);
 *   - every cell of a CHOOSABLE column is wrapped in `$definition->shows('…')` — the user's column
 *     choice («Spalten», table rule 7): the list and the switch's row answer both hand the chosen
 *     definition (`ColumnChoice::apply()`); «Name» is fixed, the switch is a leading cell;
 *   - the state icon opens the template WINDOW (ADR-047; the origin is the list region);
 *   - Symbol (the name of its key, `ReceiptTemplate::ICONS`), Name, Code, Soll (number and name; a
 *     «nur Steuer» template: the input account of its code, «automatisch»), MWST («ohne» = without
 *     VAT, a deliberate choice; «VM · nur Steuer»), Reihenfolge, Belege (receipts carrying it).
 *
 * @var \Z77\Module\Receipt\Entities\ReceiptTemplate $row
 * @var int $usage
 * @var \Z77\Module\Receipt\Ui\ReceiptChoices $choices
 * @var \Z77\Shared\Listing\ListDefinition $definition  the chosen definition (`ColumnChoice::apply()`)
 * @var string $actionBase
 */
use Z77\Module\Receipt\Entities\ReceiptTemplate;

$actionBase = $actionBase ?? \Z77\Module\Receipt\Ui\ReceiptLayout::TEMPLATE_BASE;
$id         = (int) $row->getId();
$url        = $actionBase . '/edit?id=' . $id;
$active     = $row->isActive();
$state      = $active ? $row->getLabel() . ' öffnen — auf dem Handy sichtbar' : $row->getLabel() . ' öffnen — inaktiv, nicht mehr auf dem Handy';
$region     = $definition->region();
$icon       = $row->getIcon();
$taxOnly    = $row->isTaxOnly() && !$row->isWithoutVat();   // «nur Steuer»: Soll = the input account of the code, «automatisch»
?>
                <div class="be-list__item" data-entity="receiptTemplate:<?= $id ?>">
                    <div class="be-list__row<?= $active ? '' : ' be-list__row--inactive' ?>">
                        <span class="be-list__cell be-list__cell--switch">
                            <label class="be-switch be-switch--sm" title="<?= $active ? 'Aktiv — eine Kachel auf dem Handy' : 'Inaktiv — Belege damit behalten sie' ?>">
                                <input type="checkbox" class="be-switch__input" aria-label="<?= e('Aktiv: ' . $row->getLabel()) ?>"
                                       data-fetch-toggle="<?= e($actionBase) ?>/toggle-active?id=<?= $id ?>"<?= $active ? ' checked' : '' ?>>
                                <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                            </label>
                        </span>
                        <a class="be-list__cell be-list__state be-list__state--<?= $active ? 'editable' : 'closed' ?>" href="<?= e($url) ?>" data-window-open="<?= e($url) ?>" data-origin="region:<?= e($region) ?>" aria-label="<?= e($state) ?>" title="<?= e($state) ?>"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-edit"/></svg></a>
                        <?php if ($definition->shows('symbol')): ?>
                        <span class="be-list__cell be-list__cell--muted" data-priority="3"><?= e($icon === '' ? 'Standard' : (ReceiptTemplate::ICONS[$icon] ?? $icon)) ?></span>
                        <?php endif; ?>
                        <strong class="be-list__cell be-list__cell--name"><?= e($row->getLabel()) ?><?= $active ? '' : ' <small class="be-list__cell--muted">· inaktiv</small>' ?></strong>
                        <?php if ($definition->shows('code')): ?>
                        <span class="be-list__cell be-list__cell--mono be-list__cell--muted" data-priority="3"><?= e($row->getCode()) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('debit')): ?>
                        <?php if ($taxOnly): ?>
                        <span class="be-list__cell"><span class="be-list__cell--mono"><?= e((string) $choices->taxOnlyAccount($row->getTaxCode())) ?></span> <span class="be-list__cell--muted">automatisch</span></span>
                        <?php else: ?>
                        <span class="be-list__cell"><span class="be-list__cell--mono"><?= e($row->getDebitAccount()) ?></span> <span class="be-list__cell--muted"><?= e($choices->accountName($row->getDebitAccount())) ?></span></span>
                        <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($definition->shows('vat')): ?>
                        <span class="be-list__cell be-list__cell--mono" data-priority="2"><?= $row->isWithoutVat() ? '<span class="be-list__cell--muted">ohne</span>' : e($row->getTaxCode() . ($taxOnly ? ' · nur Steuer' : '')) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('position')): ?>
                        <span class="be-list__cell be-list__cell--mono" data-priority="2"><?= $row->getPosition() ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('receipts')): ?>
                        <span class="be-list__cell be-list__cell--num" data-priority="2"><?= (int) $usage ?></span>
                        <?php endif; ?>
                    </div>
                </div>
