<?php
/**
 * The block «Adressen» of the contact dialog (ui-patterns K3, owner 2026-12-08) — one CARD per
 * typed address, an exception to the table rule (backend-screen.md §4, contact.md `## rules`):
 * a contact holds one to three addresses, and they are read as a letter address. Model: the
 * order window's address cards (`.be-form__card`).
 *
 * Each card: the type (and the link's «Bezeichnung») as its head with «Bearbeiten» on the right,
 * the address as letter lines (`Address::lines()`), e-mail · phone small below. «+ Adresse» in
 * the block's head. Both open the address editor as a WINDOW above the dialog
 * (`data-window-open`, ADR-047 / WIN-002) — a second `data-fetch-get` would replace the dialog in
 * the shared popup and lose its typed fields.
 *
 * The block is ONE node `data-entity="contactAddresses:<contact id>"`: a save in the address
 * window answers with this partial (`FetchResponse::replaceRow()`), the block is replaced in place
 * — no fetch region, no GET action of its own. Only on «edit» (on «add» the dialog asks for the
 * optional first address instead).
 *
 * @var int $contactId
 * @var list<\Z77\Module\Contact\Entities\ContactAddress> $links  in creation order
 * @var \Z77\Module\Contact\Services\AddressTypes $addressTypes
 * @var string $actionBase  URL root of THIS mount
 */
$actionBase = $actionBase ?? '/backend/contact/contact';
?>
<div class="be-form__block" data-entity="contactAddresses:<?= (int) $contactId ?>">
    <div class="be-form__block-head">
        <h3 class="be-list__section-title">Adressen</h3>
        <button type="button" class="be-btn be-btn--ghost be-btn--sm" data-window-open="<?= e($actionBase) ?>/add-address?id=<?= (int) $contactId ?>"><svg class="be-icon" width="14" height="14" aria-hidden="true"><use href="#icon-plus"/></svg> Adresse</button>
    </div>
    <?php if ($links === []): ?>
    <p class="be-form__fact">Noch keine Adresse.</p>
    <?php endif; ?>
    <?php foreach ($links as $link): ?>
    <?php $address = $link->getAddress(); $title = $link->getTitle(); $contactLine = $address->contactLine(); ?>
    <div class="be-form__card">
        <div class="be-form__card-head">
            <span class="be-form__card-label"><?= e($addressTypes->labelOf($link->getTypeCode())) ?><?= $title !== '' ? ' · ' . e($title) : '' ?></span>
            <button type="button" class="be-form__card-action" data-window-open="<?= e($actionBase) ?>/edit-address?id=<?= (int) $link->getId() ?>"
                    aria-label="<?= e('Adresse «' . $addressTypes->labelOf($link->getTypeCode()) . ($title !== '' ? ' · ' . $title : '') . '» bearbeiten') ?>">Bearbeiten</button>
        </div>
        <div class="be-form__address"><?php foreach ($address->lines() as $line): ?><div><?= e($line) ?></div><?php endforeach; ?></div>
        <?php if ($contactLine !== ''): ?><div class="be-form__fact"><?= e($contactLine) ?></div><?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
