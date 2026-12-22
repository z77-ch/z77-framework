<?php
/**
 * One contact row of the debtor master data — the single place that renders it, for the list and for
 * the in-place answer of a save or a switch (ADR-047 addendum 2026-10-10, FETCH-ROW-001). The row is
 * the CONTACT's (the list shows contacts, with or without a profile), so it carries
 * `data-entity="debtorContact:<contact id>"`. A standard-list row since 2026-12-20 (listing.md).
 *
 *   - «Aktiv»: the inline switch (`data-fetch-toggle`) in the leading cell (table rule 5b) — the
 *     DEBTOR's switch; there is no delete here;
 *   - the pencil — the row's one action (table rule 5c): it opens the profile dialog (a modal, as at
 *     the contacts: closing returns to the exact place, a save refills only the row);
 *   - a contact WITHOUT a profile keeps both cells empty and says «kein Debitor»: a debtor is made in
 *     the contact editor (role «Debitor», owner 2026-10-12) or by «Debitor anlegen» of a document;
 *   - Name (with the language), Kd-Nr., Ort, E-Mail and Zahlungskonditionen are `<label for>` of their
 *     column's search; Mahnsperre and Status are badges;
 *   - muted and struck through (`be-list__row--inactive`) is what the filter «Inaktive» shows: the
 *     debtor or the contact is switched off. «Status» names the contact first — the debtor's own state
 *     stands at the switch;
 *   - every cell of a CHOOSABLE column is wrapped in `$definition->shows('…')` (table rule 7): the
 *     list and the row answer both hand the chosen definition (`ColumnChoice::apply()`).
 *
 * @var \Z77\Module\Contact\Entities\Contact $contact
 * @var \Z77\Module\Debtor\Entities\DebtorProfile|null $profile
 * @var string $city  zip and town, '' without an address
 * @var array<string,\Z77\Module\Debtor\Entities\PaymentTerms> $termsByCode
 * @var \Z77\Shared\Listing\ListDefinition $definition  the chosen one — the row never builds its own
 * @var string $actionBase  URL root of THIS mount
 */
$actionBase = $actionBase ?? \Z77\Module\Debtor\Ui\DebtorProfileLayout::BASE;
$contactId  = (int) $contact->getId();
$name       = $contact->displayName();
$active     = $contact->isActive() && ($profile === null || $profile->isActive());
$terms      = $profile === null ? null : ($termsByCode[$profile->getPaymentTermsCode()] ?? null);
?>
                <div class="be-list__item" data-contact-id="<?= $contactId ?>" data-entity="debtorContact:<?= $contactId ?>">
                    <div class="be-list__row<?= $active ? '' : ' be-list__row--inactive' ?>">
                        <?php if ($profile !== null): ?>
                        <span class="be-list__cell be-list__cell--switch">
                            <label class="be-switch be-switch--sm" title="<?= $profile->isActive() ? 'Aktiv — wird für neue Rechnungen angeboten' : 'Inaktiv — nur noch für bestehende Belege' ?>">
                                <input type="checkbox" class="be-switch__input" aria-label="<?= e('Aktiv: ' . $name) ?>"
                                       data-fetch-toggle="<?= e($actionBase) ?>/toggle-active?id=<?= (int) $profile->getId() ?>"<?= $profile->isActive() ? ' checked' : '' ?>>
                                <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                            </label>
                        </span>
                        <button type="button" class="be-list__cell be-list__state be-list__state--editable"
                                data-fetch-get="<?= e($actionBase) ?>/edit?id=<?= (int) $profile->getId() ?>"
                                aria-label="<?= e('Debitor «' . $name . '» bearbeiten') ?>" title="Debitor bearbeiten"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-edit"/></svg></button>
                        <?php else: ?>
                        <span class="be-list__cell"></span>
                        <span class="be-list__cell"></span>
                        <?php endif; ?>
                        <label class="be-list__cell be-list__cell--name" for="<?= e($definition->inputId('f_name')) ?>" data-field="name"><?= e($name) ?> <small class="be-list__cell--muted" title="Sprache der Belege">· <?= e(mb_strtoupper($contact->getLanguage())) ?></small></label>
                        <?php if ($definition->shows('f_number')): ?>
                        <label class="be-list__cell be-list__cell--mono" for="<?= e($definition->inputId('f_number')) ?>" data-field="customer-number"><?= $profile !== null ? e((string) $profile->getCustomerNumber()) : '' ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_city')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_city')) ?>" data-priority="2" data-field="place"><?= e($city ?? '') ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_email')): ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_email')) ?>" data-priority="3" data-field="email"><?= e($contact->getEmail()) ?></label>
                        <?php endif; ?>
                        <?php if ($definition->shows('f_terms')): ?>
                        <?php if ($profile === null): ?>
                        <label class="be-list__cell be-list__cell--muted" for="<?= e($definition->inputId('f_terms')) ?>" data-priority="3" data-field="terms" title="Als Debitor festlegen: Kontakte › Bearbeiten › Rollen">kein Debitor</label>
                        <?php else: ?>
                        <label class="be-list__cell" for="<?= e($definition->inputId('f_terms')) ?>" data-priority="3" data-field="terms"><?= e($terms?->getLabel() ?? $profile->getPaymentTermsCode()) ?></label>
                        <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($definition->shows('dunning_block')): ?>
                        <span class="be-list__cell" data-priority="3" data-field="dunning-block"><?php if ($profile !== null && $profile->hasDunningBlock()): ?><span class="badge badge--warning" title="Kein Mahnlauf erfasst diesen Debitor">gesperrt</span><?php endif; ?></span>
                        <?php endif; ?>
                        <?php if ($definition->shows('state')): ?>
                        <span class="be-list__cell" data-priority="3" data-field="state"><?php if (!$contact->isActive()): ?><span class="badge badge--muted">Kontakt inaktiv</span><?php elseif (!$active): ?><span class="badge badge--muted">inaktiv</span><?php endif; ?></span>
                        <?php endif; ?>
                    </div>
                </div>
