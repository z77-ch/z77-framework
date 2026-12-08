<?php
/**
 * One address-type row of the standard list — the single place that renders it: the list loops
 * over it, and a save or the switch answers with it (`FetchResponse::replaceRow()` /
 * `insertRow()`, ADR-047 addendum 2026-10-10), so list and answer cannot drift. The node carries
 * `data-entity="addressType:<id>"`, the address `FetchResponse::rowTarget()` builds.
 *
 * The leading cells after the table rule (backend-screen.md §4, ui-patterns K7):
 *
 *   - «Aktiv»: the inline switch (`data-fetch-toggle`) in a LEFT-aligned leading cell
 *     (`be-list__cell--switch`, K1) — a deactivated type is no longer offered for a new address;
 *     there is no delete;
 *   - the pencil — the row's one action: opens the edit dialog (`data-fetch-get`, a modal);
 *   - «Bezeichnung» is a `<label for>` of its column's search, named `be-list__cell--name` (an
 *     inactive row strikes it through under «Alle», LIST-INACTIVE-STRIKE-001); «Adressen» the number of contact
 *     addresses carrying the type. The code is not shown (made from the label, never changes).
 *
 * @var \Z77\Module\Contact\Entities\AddressType $type
 * @var int $count  how many contact addresses carry the type
 * @var \Z77\Shared\Listing\ListDefinition|null $definition
 * @var string $actionBase  URL root of THIS mount
 */
$actionBase = $actionBase ?? '/backend/contact/address-type';
$definition = $definition ?? \Z77\Module\Contact\Ui\AddressTypeListing::definition();
$id         = (int) $type->getId();
$active     = $type->isActive();
?>
                <div class="be-list__item" data-entity="addressType:<?= $id ?>">
                    <div class="be-list__row<?= $active ? '' : ' be-list__row--inactive' ?>">
                        <span class="be-list__cell be-list__cell--switch">
                            <label class="be-switch be-switch--sm">
                                <input type="checkbox" class="be-switch__input" aria-label="<?= e('Aktiv: ' . $type->getLabel()) ?>"
                                       data-fetch-toggle="<?= e($actionBase) ?>/toggle-active?id=<?= $id ?>"<?= $active ? ' checked' : '' ?>>
                                <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                            </label>
                        </span>
                        <button type="button" class="be-list__cell be-list__state be-list__state--editable"
                                data-fetch-get="<?= e($actionBase) ?>/edit?id=<?= $id ?>"
                                aria-label="<?= e('Adresstyp «' . $type->getLabel() . '» bearbeiten') ?>" title="Bearbeiten"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-edit"/></svg></button>
                        <label class="be-list__cell be-list__cell--name" for="<?= e($definition->inputId('f_label')) ?>"><?= e($type->getLabel()) ?></label>
                        <span class="be-list__cell be-list__cell--num"><?= $count ?></span>
                    </div>
                </div>
