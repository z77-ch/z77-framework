<?php
/**
 * One contact row of the standard list — the single place that renders it: the list loops over
 * it, and a save answers with it (`FetchResponse::replaceRow()` / `insertRow()`, ADR-047 addendum
 * 2026-10-10), so list and answer cannot drift. The node carries `data-entity="contact:<id>"`,
 * the address `FetchResponse::rowTarget()` builds.
 *
 * The leading cells after the table rule (backend-screen.md §4, ui-patterns K1):
 *
 *   - «Aktiv»: the inline switch (`data-fetch-toggle`) in a LEFT-aligned leading cell — a
 *     deactivated contact is no longer offered for new documents; there is no delete;
 *   - the pencil — the row's ONE action (table rule 5c, ui-patterns K3): it opens the contact
 *     dialog, which holds everything (the addresses as cards); a modal dialog, not a window — the
 *     contact's topic doc says so (contact.md, owner 2026-12-08: closing returns to the exact
 *     place, a save refills only the row). The «Aktionen» dialog behind ⋮ is gone;
 *   - the data cells are `<label for>` of their column's search: Name (the company of an
 *     organisation with its contact person muted, a person with the company muted — named by
 *     `be-list__cell--name`, the cell an inactive row strikes through under «Alle»), Ort (zip and
 *     town of the first main address), E-Mail, Telefon;
 *   - every cell of a CHOOSABLE column (Ort, E-Mail, Telefon, Gruppen) is wrapped in `$definition->shows('…')`
 *     — the user's column choice («Spalten», table rule 7, list-columns-bauplan C4): the list and
 *     the row answer (`contactRowHtml()`) both hand the chosen definition (`ColumnChoice::apply()`);
 *     «Name» is fixed, the switch and the pencil are leading cells;
 *   - two columns off by default (owner 2026-12-09): after «Name» the columns other modules
 *     contribute («Kundennr.») — the shared partial `partials/contactColumnCells` over `columns`
 *     (the SHOWN ones) and `values`; last «Gruppen» — the contact's direct groups by «Kürzel»
 *     («VIP · CH-DE»), the full paths as the title (`groupCell`, `ContactListing::groupCell()`).
 *
 * @var \Z77\Module\Contact\Entities\Contact $contact
 * @var list<\Z77\Module\Contact\Entities\ContactAddress> $links  in creation order
 * @var \Z77\Shared\Listing\ListDefinition $definition  the chosen one — the row never builds its own
 * @var array<string, \Z77\Module\Contact\Columns\ContactColumnInterface> $columns  the contributed columns shown
 * @var array<string, string> $values  column id → this contact's text
 * @var array{0: string, 1: string} $groupCell  «Gruppen»: [text, title]
 * @var string $actionBase  URL root of THIS mount
 */
use Z77\Module\Contact\Ui\ContactListing;

$actionBase      = $actionBase ?? '/backend/contact/contact';
$id              = (int) $contact->getId();
$active          = $contact->isActive();
[$name, $beside] = ContactListing::nameParts($contact);
$place           = ContactListing::place($links ?? []);
[$groupText, $groupTitle] = $groupCell ?? ['', ''];
?>
                <div class="be-list__item" data-entity="contact:<?= $id ?>">
                    <div class="be-list__row<?= $active ? '' : ' be-list__row--inactive' ?>">
                        <span class="be-list__cell be-list__cell--switch">
                            <label class="be-switch be-switch--sm">
                                <input type="checkbox" class="be-switch__input" aria-label="<?= e('Aktiv: ' . $contact->displayName()) ?>"
                                       data-fetch-toggle="<?= e($actionBase) ?>/toggle-active?id=<?= $id ?>"<?= $active ? ' checked' : '' ?>>
                                <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                            </label>
                        </span>
                        <button type="button" class="be-list__cell be-list__state be-list__state--editable"
                                data-fetch-get="<?= e($actionBase) ?>/edit?id=<?= $id ?>"
                                aria-label="<?= e('Kontakt «' . $contact->displayName() . '» bearbeiten') ?>" title="Bearbeiten"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-edit"/></svg></button>
                        <label class="be-list__cell be-list__cell--name" for="<?= e($definition->inputId('f_name')) ?>" data-field="name"><?= e($name) ?><?php if ($beside !== ''): ?> <span class="be-list__cell--muted"><?= e($beside) ?></span><?php endif; ?></label>
                        <?= $this->partial('partials/contactColumnCells', ['definition' => $definition, 'columns' => $columns ?? [], 'values' => $values ?? []], 'Z77\\Module\\Contact') ?>
                        <?php if ($definition->shows('f_city')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_city')) ?>" data-field="place"><?= e($place) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_email')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_email')) ?>" data-priority="2" data-field="email"><?= e($contact->getEmail()) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_phone')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_phone')) ?>" data-priority="3" data-field="phone"><?= e($contact->getPhone()) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows(ContactListing::GROUPS)): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId(ContactListing::GROUPS)) ?>" data-priority="3" data-field="groups"<?= $groupTitle !== '' ? ' title="' . e($groupTitle) . '"' : '' ?>><?= e($groupText) ?></label>
                        <?php endif; ?>
                    </div>
                </div>
