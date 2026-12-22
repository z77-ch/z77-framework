<?php
/**
 * One row of Lager › Bestand (board «Lager · 1» B1): the node carries `data-entity="stock:<variant id>"`.
 *
 *   - ⋮ — the row's CONTEXT MENU (`data-menu-open` → `actions`; several row actions, table rule 5c,
 *     board answer 1): «Bewegungen», «Artikel öffnen», «Wareneingang …», «Korrektur …»;
 *   - Nr. and Bezeichnung are `<label for>` of their column search;
 *   - Bestand · Reserviert · Verfügbar right-aligned (numbers, LIST-ALIGN-001), a NEGATIVE figure red
 *     (`be-list__cell--negative`, owner Q2); a reservation of zero is an EMPTY cell (board);
 *   - Einstandswert / Wert (choosable, off by default): «–» muted without a cost price;
 *   - an inactive article muted and struck through (`be-list__row--inactive`, under «Alle»);
 *   - every cell of a CHOOSABLE column is wrapped in `$definition->shows('…')`.
 *
 * @var \Z77\Module\Article\Stock\StockListRow $row
 * @var string $path
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var string $actionBase
 */
use Z77\Module\Article\Stock\QuantityFormat;
use Z77\Shared\Money\AmountFormat;

$actionBase = $actionBase ?? \Z77\Module\Article\Ui\StockLayout::BASE;
$figure     = $row->figure;
$num        = static fn(int $value): string => 'be-list__cell be-list__cell--num' . ($value < 0 ? ' be-list__cell--negative' : '');
$value      = $row->value();
?>
                <div class="be-list__item" data-entity="stock:<?= (int) $row->variantId ?>">
                    <div class="be-list__row<?= $row->active ? '' : ' be-list__row--inactive' ?>">
                        <span class="be-list__cell"><button type="button" class="be-tree__menu" title="Aktionen" aria-label="<?= e('Aktionen: «' . $row->number . ' ' . $row->name . '»') ?>" aria-haspopup="menu" aria-expanded="false" data-menu-open="<?= e($actionBase) ?>/actions?id=<?= (int) $row->variantId ?>">⋮</button></span>
                        <label class="be-list__cell be-list__cell--mono" for="<?= e($definition->inputId('f_number')) ?>"><?= e($row->number) ?></label>
                        <label class="be-list__cell be-list__cell--name" for="<?= e($definition->inputId('f_name')) ?>"><?= e($row->name) ?></label>
                        <?php if ($definition->shows('group_path')): ?>
                        <span class="be-list__cell be-list__cell--muted" data-priority="3" title="<?= e($path) ?>"><?= e($path) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('unit')): ?>
                        <span class="be-list__cell" data-priority="2"><?= e($row->unit) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('on_hand')): ?>
                        <span class="<?= $num($figure->onHand) ?>"><?= e(QuantityFormat::of($figure->onHand)) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('reserved')): ?>
                        <span class="<?= $num($figure->reserved) ?>" data-priority="2"><?= $figure->reserved !== 0 ? e(QuantityFormat::of($figure->reserved)) : '' ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('available')): ?>
                        <span class="<?= $num($figure->available()) ?>"><?= e(QuantityFormat::of($figure->available())) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('cost_price')): ?>
                        <span class="be-list__cell be-list__cell--num"><?= $row->costPrice !== null ? e(AmountFormat::of($row->costPrice)) : '<span class="be-list__cell--muted" title="Kein Einstandswert erfasst">–</span>' ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('value')): ?>
                        <span class="<?= $value !== null ? $num($value->isNegative() ? -1 : 0) : 'be-list__cell be-list__cell--num' ?>"><?= $value !== null ? e(AmountFormat::of($value)) : '<span class="be-list__cell--muted" title="Kein Einstandswert erfasst">–</span>' ?></span>
                        <?php endif; ?>
                    </div>
                </div>
