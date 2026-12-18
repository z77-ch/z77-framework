<?php
/**
 * The sections other modules add to the contact dialog ({@see \Z77\Module\Contact\Sections\ContactSections},
 * config key `contactSections`; board `MarketingKontakt`, owner 2026-12-17) — one block per section in the
 * right column. This template knows no module: title, badges, lines and the window's address are what the
 * section answers. Read-only, no field of the contact form.
 *
 * The look is the address card's (`_addressCards`): the title as the card's head with «Bearbeiten» on
 * the right, the badges, the lines small below. «Bearbeiten» opens the module's own window ABOVE the dialog
 * (`data-window-open`, WIN-002), so what is typed in the contact stays. A state without a title has no
 * card: its lines stand in the block as plain sentences.
 *
 * ONE node `data-entity="contactSections:<contact id>"`: a save in the address window
 * (`addressesAnswer()`) and in a section's window (`ContactSections::refresh()`) replaces it in
 * place. Nothing is rendered without a section and on «Kontakt anlegen».
 *
 * @var int $contactId
 * @var list<array{label: string, state: \Z77\Module\Contact\Sections\ContactSectionState}> $sections
 */
use Z77\Module\Contact\Sections\ContactSections;

if ($sections === []) {
    return;
}
?>
<div class="be-form__column" data-entity="<?= e(ContactSections::ENTITY) ?>:<?= (int) $contactId ?>">
    <?php foreach ($sections as $section): ?>
    <?php $state = $section['state']; ?>
    <div class="be-form__block">
        <?php if ($section['label'] !== ''): ?>
        <div class="be-form__block-head"><h3 class="be-list__section-title"><?= e($section['label']) ?></h3></div>
        <?php endif; ?>
        <?php if ($state->title === ''): ?>
        <?php foreach ($state->rows as $row): ?>
        <p class="be-form__fact"><?= e($row) ?></p>
        <?php endforeach; ?>
        <?php else: ?>
        <div class="be-form__card">
            <div class="be-form__card-head">
                <span class="be-form__card-label"><?= raw(str_replace('@', '@<wbr>', e($state->title))) ?></span>
                <?php if ($state->windowUrl !== ''): ?>
                <button type="button" class="be-form__card-action" data-window-open="<?= e($state->windowUrl) ?>"
                        aria-label="<?= e($state->windowLabel !== '' ? $state->windowLabel : $section['label'] . ' bearbeiten') ?>">Bearbeiten</button>
                <?php endif; ?>
            </div>
            <?php if ($state->badges !== []): ?>
            <div><?php $first = true; foreach ($state->badges as $text => $kind): ?><?= $first ? '' : '&nbsp; ' ?><span class="badge badge--<?= e($kind) ?>"><?= e((string) $text) ?></span><?php $first = false; endforeach; ?></div>
            <?php endif; ?>
            <?php foreach ($state->rows as $row): ?>
            <div class="be-form__fact"><?= e($row) ?></div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
