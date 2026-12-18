<?php
/**
 * One movement of Lager › Bewegungen (board «Lager · 2» B2) — read only, the movement is never changed:
 *
 *   - the LOCK opens the document behind the movement in its window (`data-window-open`, read as the
 *     source decides — the order window for an order, board answer 3); none to open = an empty cell;
 *   - Zeitpunkt, Art.-Nr. and Bezeichnung are `<label for>` of their column search;
 *   - Menge = the change of the stock on hand, Reserviert = the change of the reservation, both with
 *     their sign (a zero is an EMPTY cell — board); a negative change is NOT red (red marks a negative
 *     STOCK, owner Q2 — a delivery is an ordinary outflow);
 *   - Grund: the reason where the movement has one (a reversal: «Rückbuchung: …»), else the step
 *     that booked it, muted («Termin → Geliefert»);
 *   - every cell of a CHOOSABLE column is wrapped in `$definition->shows('…')`.
 *
 * @var \Z77\Module\Article\Stock\StockMovementRow $row
 * @var array{kind: string, document: string, href: ?string, step: string} $words
 * @var \Z77\Shared\Listing\ListDefinition $definition
 */
use Z77\Module\Article\Stock\QuantityFormat;
use Z77\Module\Article\Stock\StockKind;
use Z77\Module\Article\Ui\StockMovementListing;

$open   = $words['href'] ?? null;
$title  = trim(($words['document'] ?? '') !== '' ? $words['document'] . ' öffnen' : 'Beleg öffnen');
$reason = $row->reason !== null && $row->reason !== ''
    ? ($row->kind === StockKind::SOURCE ? 'Rückbuchung: ' . $row->reason : $row->reason)
    : null;
?>
                <div class="be-list__item" data-entity="stock-movement:<?= (int) $row->id ?>">
                    <div class="be-list__row">
                        <?php if ($open !== null): ?>
                        <a class="be-list__cell be-list__state be-list__state--closed" href="<?= e($open) ?>" data-window-open="<?= e($open) ?>" data-origin="region:<?= e(StockMovementListing::ID) ?>-list" aria-label="<?= e($title) ?>" title="<?= e($title) ?>"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-lock"/></svg></a>
                        <?php else: ?>
                        <span class="be-list__cell"></span>
                        <?php endif; ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_time')) ?>"><?= e($row->effectiveAt->format('d.m.Y H:i')) ?></label>
                        <label class="be-list__cell be-list__cell--mono" for="<?= e($definition->inputId('f_number')) ?>"><?= e($row->number) ?></label>
                        <label class="be-list__cell be-list__cell--name" for="<?= e($definition->inputId('f_name')) ?>" title="<?= e($row->name) ?>"><?= e($row->name) ?></label>
                        <?php if ($definition->shows('kind_label')): ?>
                        <span class="be-list__cell" data-priority="2"><?= e($words['kind'] ?? $row->kind) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('quantity')): ?>
                        <span class="be-list__cell be-list__cell--num"><?= $row->quantityDelta !== 0 ? e(QuantityFormat::signed($row->quantityDelta)) : '' ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('reserved')): ?>
                        <span class="be-list__cell be-list__cell--num" data-priority="2"><?= $row->reservedDelta !== 0 ? e(QuantityFormat::signed($row->reservedDelta)) : '' ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('document')): ?>
                        <span class="be-list__cell"><?= e($words['document'] ?? '') ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('reason')): ?>
                        <?php if ($reason !== null): ?>
                        <span class="be-list__cell" data-priority="3" title="<?= e($reason) ?>"><?= e($reason) ?></span>
                        <?php else: ?>
                        <span class="be-list__cell be-list__cell--muted" data-priority="3" title="<?= e($words['step'] ?? '') ?>"><?= e($words['step'] ?? '') ?></span>
                        <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($definition->shows('actor')): ?>
                        <span class="be-list__cell" data-priority="3"><?= e($row->actor) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
