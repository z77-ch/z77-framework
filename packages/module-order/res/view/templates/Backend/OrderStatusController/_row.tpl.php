<?php
/**
 * One order-status row of the standard list — the single place that renders it, for the list and
 * for the in-place answer of the switch (FETCH-ROW-001): the node carries
 * `data-entity="orderStatus:<id>"`, the address `FetchResponse::rowTarget()` builds.
 *
 *   - «Aktiv»: the inline switch (`data-fetch-toggle`) in the LEFT-aligned leading cell
 *     `be-list__cell--switch`, left of the state icon (table rule 5b, owner 2026-12-08); there is
 *     no delete (orders reference the code);
 *   - the state icon opens the status WINDOW (ADR-047, `data-window-open`; the origin is the list
 *     region it stands in);
 *   - «Phase»: the fixed phase it belongs to (ADR-043 addendum 2026-10-15), «Reihenfolge» within it,
 *     «Wird gesetzt durch»: the action that sets it (neuer Auftrag, Auftragsbestätigung, Lieferschein,
 *     Buchungsdruck) when it is its phase's default;
 *   - every cell of a CHOOSABLE column is wrapped in `$definition->shows('…')` — the user's column
 *     choice («Spalten», table rule 7): the list and the switch's row answer both hand the chosen
 *     definition (`ColumnChoice::apply()`); «Bezeichnung» is fixed, the switch is a leading cell.
 *
 * @var \Z77\Module\Order\Entities\OrderStatus $row
 * @var \Z77\Shared\Listing\ListDefinition $definition  the user's chosen definition
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Order\Ui\OrderStatusLayout::BASE;
$id         = (int) $row->getId();
$url        = $actionBase . '/edit?id=' . $id;
$active     = $row->isActive();
$state      = $active ? 'Status öffnen — bearbeitbar' : 'Status öffnen — inaktiv, wird nicht mehr vergeben';
$region     = $definition->region();
?>
                <div class="be-list__item" data-entity="orderStatus:<?= $id ?>">
                    <div class="be-list__row<?= $active ? '' : ' be-list__row--inactive' ?>">
                        <span class="be-list__cell be-list__cell--switch">
                            <label class="be-switch be-switch--sm" title="<?= $active ? 'Aktiv — wird als Status angeboten' : 'Inaktiv — Aufträge darin behalten ihn' ?>">
                                <input type="checkbox" class="be-switch__input" aria-label="<?= e('Aktiv: ' . $row->getLabel()) ?>"
                                       data-fetch-toggle="<?= e($actionBase) ?>/toggle-active?id=<?= $id ?>"<?= $active ? ' checked' : '' ?>>
                                <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                            </label>
                        </span>
                        <a class="be-list__cell be-list__state be-list__state--<?= $active ? 'editable' : 'closed' ?>" href="<?= e($url) ?>" data-window-open="<?= e($url) ?>" data-origin="region:<?= e($region) ?>" aria-label="<?= e($state) ?>" title="<?= e($state) ?>"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-edit"/></svg></a>
                        <?php if ($definition->shows('code')): ?>
                        <span class="be-list__cell be-list__cell--mono"><?= e($row->getCode()) ?></span>
                        <?php endif; ?>
                        <span class="be-list__cell be-list__cell--name"><?= e($row->getLabel()) ?></span>
                        <?php if ($definition->shows('phase')): ?>
                        <span class="be-list__cell"><?= e($row->getPhase()->label()) ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('position')): ?>
                        <span class="be-list__cell be-list__cell--mono" data-priority="2"><?= $row->getPosition() ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('set_by')): ?>
                        <span class="be-list__cell" data-priority="2"><?= e(implode(', ', array_filter([$row->isStart() ? 'neuer Auftrag' : '', $row->isPhaseDefault() ? (string) $row->getPhase()->action() : '', $row->isSetOnPosting() ? 'Journal verbuchen' : '']))) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
