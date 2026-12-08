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
 *   - ⋮ — the row has SEVERAL actions until K3 (edit, add an address, the addresses): it opens the
 *     «Aktionen» dialog as before (LIST-ACTIONS-HUB-001; K3 makes the pencil the one action);
 *   - the data cells are `<label for>` of their column's search: Name (the company of an
 *     organisation with its contact person muted, a person with the company muted — named by
 *     `be-list__cell--name`, the cell an inactive row strikes through under «Alle»), Ort (zip and
 *     town of the first main address), E-Mail, Telefon.
 *
 * @var \Z77\Module\Contact\Entities\Contact $contact
 * @var list<\Z77\Module\Contact\Entities\ContactAddress> $links  in creation order
 * @var \Z77\Shared\Listing\ListDefinition|null $definition
 * @var string $actionBase  URL root of THIS mount
 */
use Z77\Module\Contact\Ui\ContactListing;

$actionBase      = $actionBase ?? '/backend/contact/contact';
$definition      = $definition ?? ContactListing::definition();
$id              = (int) $contact->getId();
$active          = $contact->isActive();
[$name, $beside] = ContactListing::nameParts($contact);
$place           = ContactListing::place($links ?? []);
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
                        <span class="be-list__cell"><button type="button" class="be-tree__menu" title="Aktionen" aria-label="<?= e('Aktionen — ' . $contact->displayName()) ?>"
                                data-fetch-get="<?= e($actionBase) ?>/actions?id=<?= $id ?>">⋮</button></span>
                        <label class="be-list__cell be-list__cell--name" for="<?= e($definition->inputId('f_name')) ?>" data-field="name"><?= e($name) ?><?php if ($beside !== ''): ?> <span class="be-list__cell--muted"><?= e($beside) ?></span><?php endif; ?></label>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_city')) ?>" data-field="place"><?= e($place) ?></label>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_email')) ?>" data-priority="2" data-field="email"><?= e($contact->getEmail()) ?></label>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_phone')) ?>" data-priority="3" data-field="phone"><?= e($contact->getPhone()) ?></label>
                    </div>
                </div>
