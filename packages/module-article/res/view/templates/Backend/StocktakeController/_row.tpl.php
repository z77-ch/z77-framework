<?php
/**
 * One stocktake of Lager › Inventur (board «Lager · 3» B4): the leading icon opens its window — the
 * PENCIL while it is open (it is being counted), the LOCK afterwards (read only). Nr., Zeitpunkt,
 * Umfang and Von are `<label for>` of their column search.
 *
 *   - Gezählt «6 von 8»; Differenzen = how many counted articles differ — EMPTY for a discarded one
 *     (nothing was booked), as its Wert «–»;
 *   - Status: «abgeschlossen», «ersetzt durch Inventur n» (a later one with the same count time
 *     corrected it — board answer 7) or «verworfen».
 *
 * @var \Z77\Module\Article\Stock\StocktakeListRow $row
 * @var string $view
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var string $actionBase
 */
use Z77\Module\Article\Ui\StocktakeListing;
use Z77\Shared\Money\AmountFormat;

$actionBase = $actionBase ?? \Z77\Module\Article\Ui\StockLayout::STOCKTAKE_BASE;
$stocktake  = $row->stocktake;
$id         = (int) $stocktake->getId();
$edit       = $actionBase . '/edit?id=' . $id;
$open       = $stocktake->isOpen();
$title      = 'Inventur ' . $id . ($open ? ' zählen' : ' öffnen');
$discarded  = $stocktake->isDiscarded();
$replacedBy = $stocktake->getReplacedById();
?>
                <div class="be-list__item" data-entity="stocktake:<?= $id ?>">
                    <div class="be-list__row">
                        <a class="be-list__cell be-list__state be-list__state--<?= $open ? 'editable' : 'closed' ?>" href="<?= e($edit) ?>" data-window-open="<?= e($edit) ?>" aria-label="<?= e($title) ?>" title="<?= e($title) ?>"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-<?= $open ? 'edit' : 'lock' ?>"/></svg></a>
                        <label class="be-list__cell be-list__cell--mono" for="<?= e($definition->inputId('f_number')) ?>"><?= $id ?></label>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_time')) ?>"><?= e($stocktake->getCountTime()->format('d.m.Y H:i')) ?></label>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_scope')) ?>" title="<?= e($stocktake->scopeText()) ?>"><?= e($stocktake->scopeText()) ?></label>
                        <?php if ($definition->shows('counted')): ?>
                        <span class="be-list__cell be-list__cell--num"><?= $row->counted ?> von <?= $row->total ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('differences')): ?>
                        <span class="be-list__cell be-list__cell--num" data-priority="2"><?= $discarded ? '' : $row->differences ?></span>
                        <?php endif; ?>
                        <?php if ($view === StocktakeListing::VIEW_SETTLED): ?>
                        <?php if ($definition->shows('value')): ?>
                        <span class="be-list__cell be-list__cell--num<?= !$discarded && $row->value?->isNegative() ? ' be-list__cell--negative' : '' ?>"><?= !$discarded && $row->value !== null ? e(AmountFormat::of($row->value)) : '<span class="be-list__cell--muted">–</span>' ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('state')): ?>
                        <span class="be-list__cell"><?php if ($discarded): ?><span class="badge badge--cancelled">verworfen</span><?php elseif ($replacedBy !== null): ?><span class="badge badge--info">ersetzt durch Inventur <?= (int) $replacedBy ?></span><?php else: ?><span class="badge badge--success">abgeschlossen</span><?php endif; ?></span>
                        <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_actor')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_actor')) ?>" data-priority="3"><?= e($stocktake->getActor()) ?></label>
                        <?php endif; ?>
                    </div>
                </div>
