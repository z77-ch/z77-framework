<?php
/**
 * One article row of the standard list — the single place that renders it, for the list and for
 * the in-place answer of a switch or a save (FETCH-ROW-001): the node carries
 * `data-entity="article:<id>"`, the address `FetchResponse::rowTarget()` builds.
 *
 *   - «Aktiv»: the inline switch (`data-fetch-toggle`) — product and variants together — in the
 *     LEFT-aligned leading cell `be-list__cell--switch`, left of the state icon (table rule 5b,
 *     owner 2026-12-08: «der switch gehört links neben das bearbeiten icon»);
 *   - the state icon opens the article WINDOW (ADR-047, `data-window-open`; the origin is the
 *     list region it stands in), the href stays for a ctrl-click;
 *   - every searchable cell is a `<label for>` of its column's search field;
 *   - Warengruppe: the path of the article's ONE group («Dienstleistungen › Beratung»); the
 *     filter by group is the tree picker in the toolbar;
 *   - Preis: the price valid today from the history (A4) — a gross price says «brutto»; a price
 *     that only starts later shows its day («ab …»); none (a price set on the order line — owner
 *     2026-11-20) shows a muted «–», as the article picker does;
 *   - Bestand (P7b stage 2, board «Lager · 4»): the stock on hand of the default variant,
 *     right-aligned, a NEGATIVE figure red (`be-list__cell--negative`, owner Q2); a muted «–» for an
 *     article without «führt Bestand». «Reserviert», «Verfügbar» (a reservation of zero is an empty
 *     cell, as in Lager › Bestand) and «Einstandswert» are choosable columns, off by default;
 *   - every cell of a CHOOSABLE column is wrapped in `$definition->shows('…')` — the user's column
 *     choice («Spalten», table rule 7): the list and the row answer both hand the chosen definition
 *     (`ColumnChoice::apply()`); «Nr.» and «Bezeichnung» are fixed, the switch is a leading cell.
 *
 * @var \Z77\Module\Article\Entities\Product $product
 * @var \Z77\Module\Article\Entities\Variant|null $variant  the default variant
 * @var \Z77\Module\Article\Entities\Price|null $price      the price shown
 * @var string $path                                         the group path
 * @var \Z77\Module\Article\Stock\StockFigure|null $figure   the stock figures — null without «führt Bestand»
 * @var \Z77\Shared\Listing\ListDefinition $definition
 * @var string $actionBase
 */
use Z77\Module\Article\Stock\QuantityFormat;
use Z77\Module\Vat\Calculation\PriceMode;
use Z77\Shared\Money\AmountFormat;

$actionBase = $actionBase ?? \Z77\Module\Article\Ui\ArticleLayout::BASE;
$id         = (int) $product->getId();
$url        = $actionBase . '/edit?id=' . $id;
$active     = $product->isActive();
$later      = $price !== null && $price->getValidFrom() > new \DateTimeImmutable('today');
$state      = $active ? 'Artikel öffnen — bearbeitbar' : 'Artikel öffnen — inaktiv, wird für neue Positionen nicht angeboten';
$figure     = $product->isStockRelevant() ? ($figure ?? null) : null;
$num        = static fn(int $value): string => 'be-list__cell be-list__cell--num' . ($value < 0 ? ' be-list__cell--negative' : '');
$noStock    = '<span class="be-list__cell--muted" title="Führt keinen Bestand">–</span>';
$cost       = $variant?->getCostPrice();
?>
                <div class="be-list__item" data-entity="article:<?= $id ?>">
                    <div class="be-list__row<?= $active ? '' : ' be-list__row--inactive' ?>">
                        <span class="be-list__cell be-list__cell--switch">
                            <label class="be-switch be-switch--sm" title="<?= $active ? 'Aktiv — wird für neue Positionen angeboten' : 'Inaktiv — bestehende Positionen behalten ihn' ?>">
                                <input type="checkbox" class="be-switch__input" aria-label="<?= e('Aktiv: ' . $product->getName()) ?>"
                                       data-fetch-toggle="<?= e($actionBase) ?>/toggle-active?id=<?= $id ?>"<?= $active ? ' checked' : '' ?>>
                                <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                            </label>
                        </span>
                        <a class="be-list__cell be-list__state be-list__state--<?= $active ? 'editable' : 'closed' ?>" href="<?= e($url) ?>" data-window-open="<?= e($url) ?>" aria-label="<?= e($state) ?>" title="<?= e($state) ?>"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-edit"/></svg></a>
                        <label class="be-list__cell be-list__cell--mono" for="<?= e($definition->inputId('f_number')) ?>"><?= e($variant?->getNumber() ?? '') ?></label>
                        <label class="be-list__cell be-list__cell--name" for="<?= e($definition->inputId('f_name')) ?>"><?= e($product->getName()) ?></label>
                        <?php if ($definition->shows('group_path')): ?>
                        <span class="be-list__cell be-list__cell--muted" data-priority="3" title="<?= e($path ?? '') ?>"><?= e($path ?? '') ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('unit')): ?>
                        <span class="be-list__cell" data-priority="2"><?= e($variant?->getUnit() ?? '') ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('price')): ?>
                        <span class="be-list__cell be-list__cell--num"><?php if ($price !== null): ?><?= e(AmountFormat::of($price->getAmount())) ?><?= $price->priceMode() === PriceMode::Gross ? ' <small class="be-list__cell--muted">brutto</small>' : '' ?><?= $later ? ' <small class="be-list__cell--muted">ab ' . e($price->getValidFrom()->format('d.m.Y')) . '</small>' : '' ?><?php else: ?><span class="be-list__cell--muted" title="Kein Preis — wird im Auftrag gesetzt">–</span><?php endif; ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_tax')): ?>
                        <label class="be-list__cell be-list__cell--mono" for="<?= e($definition->inputId('f_tax')) ?>" data-priority="3"><?= e($product->getTaxCode()) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_account')): ?>
                        <label class="be-list__cell be-list__cell--mono" for="<?= e($definition->inputId('f_account')) ?>" data-priority="3"><?= e($product->getRevenueAccount()) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('stock')): ?>
                        <span class="<?= $num($figure?->onHand ?? 0) ?>" data-priority="2"><?= $figure !== null ? e(QuantityFormat::of($figure->onHand)) : $noStock ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('reserved')): ?>
                        <span class="<?= $num($figure?->reserved ?? 0) ?>" data-priority="2"><?= $figure !== null ? ($figure->reserved !== 0 ? e(QuantityFormat::of($figure->reserved)) : '') : $noStock ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('available')): ?>
                        <span class="<?= $num($figure?->available() ?? 0) ?>" data-priority="2"><?= $figure !== null ? e(QuantityFormat::of($figure->available())) : $noStock ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('cost_price')): ?>
                        <span class="be-list__cell be-list__cell--num" data-priority="3"><?= $cost !== null ? e(AmountFormat::of($cost)) : '<span class="be-list__cell--muted" title="Kein Einstandswert erfasst">–</span>' ?></span>
                        <?php endif; ?>
                    </div>
                </div>
