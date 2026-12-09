<?php
/**
 * Add / edit a contact — ONE form, ONE body, two columns of blocks (ui-patterns K2, owner
 * 2026-12-08; backend-screen.md §4 «A dialog is as large as its content needs»): left the
 * contact's own fields (`_contactFields`) and, on «add», the OPTIONAL first address
 * (`_addressFields` — leave it empty for a contact without an address, fill any field and the
 * whole block is validated); right `_roles` (the roles other modules contribute, «Debitor» …,
 * owner 2026-10-12 — nothing without a registered role), the COLLAPSED «Gruppen» (`_groupFields`,
 * ui-patterns K4 — its head line the ticked groups' paths; nothing while no group exists) and the
 * newsletter consent (`_contactFields` with `newsletter`, the switch — owner 2026-12-06 /
 * 2026-12-08). Everything, the roles and the groups included, is taken with «Speichern» (Q1) —
 * closing with the × (or Esc) changes nothing; no «Schliessen» button (ADR-049 addendum 2026-12-08).
 *
 * «dirty forms» (core.js, owner 2026-12-08 D3 — the shared popup's first user): the form renders
 * `data-dirty="clean"` on «add» and «edit» alike (DIRTY-NEW-001), «Speichern» is its
 * `data-dirty-submit` (quiet until something changed), and × / Esc ask «Ungespeicherte Änderungen
 * verwerfen?» only after a real change. `_dirty_base` carries the load's hash through a POST that
 * re-renders WITHOUT saving (field errors, a role «off» still to confirm — the trait echoes the
 * posted value); a re-render after a save starts clean. The address window over the dialog saves
 * on its own and swaps only the cards (no named field): the dialog's state stays as it was. A
 * role link (`_roles`, still `data-fetch-get` until K6) would REPLACE this dialog, so it waits
 * while the form is dirty (`data-dirty-locks`).
 *
 * The body is the ground (`be-modal__body--blocks`), the blocks are its cards (ADR-051); the
 * grid declares its column measures in `--be-form-blocks`, so the dialog is as wide as they need
 * and never wider than the browser (`_modal.scss`); below 900px the columns stack. On «edit»
 * the contact's addresses follow the contact data as CARDS (`_addressCards`, ui-patterns K3 — an
 * exception to the table rule, contact.md); each card's «Bearbeiten» and «+ Adresse» open the
 * address editor as a window ABOVE this dialog, a save there replaces the cards in place. On
 * «edit» the action row carries «Löschen …» (owner 2026-12-09): its question (`confirmDelete`)
 * REPLACES this dialog in the shared popup (`data-fetch-get`, like the role link), so it waits
 * while the form is dirty (`data-dirty-locks`); a contact with documents is refused there with the
 * reasons, and is deactivated on the list row instead. The variables come from
 * `Ui\ContactForm::vars()`, the trait's `roleVars()` and, on «edit», `addressCards`. No hint
 * text (U4): the explanations are the field sections of `list.help`.
 *
 * @var array{contactId: int|null, roles: list<array<string, mixed>>} $roleVars
 * @var array{tree: \Z77\Module\Contact\Services\ContactGroupTree, checked: list<int>}|null $groupVars  null = no group exists
 * @var array{contactId: int, links: list<\Z77\Module\Contact\Entities\ContactAddress>, addressTypes: \Z77\Module\Contact\Services\AddressTypes}|null $addressCards  «edit» only
 * @var \Z77\Module\Contact\Entities\Contact $entry
 * @var string $entityCsrf
 * @var \Z77\Persistence\Validation\EntityValidator $validator
 * @var array<string,string> $kindLabels
 * @var list<string> $languages
 * @var \Z77\Module\Contact\Entities\Address $address
 * @var string $typeCode
 * @var string $linkTitle
 * @var list<\Z77\Module\Contact\Entities\AddressType> $types
 * @var \Z77\Module\Contact\Validators\ContactAddressValidator|null $linkValidator
 * @var \Z77\Module\Contact\Validators\AddressValidator|null $addressValidator
 * @var string $actionBase
 * @var string $dirtyBase  the posted `_dirty_base` echoed back after a re-render without a save, else ''
 */
$isNew      = $entry->getId() === null;
$actionBase = $actionBase ?? '/backend/contact/contact';
$tplNs      = 'Z77\\Module\\Contact';
$fieldVars  = [
    'entry'      => $entry,
    'validator'  => $validator,
    'kindLabels' => $kindLabels,
    'languages'  => $languages,
];

$addressErrors = ($linkValidator !== null && $linkValidator->hasErrors()) || ($addressValidator !== null && $addressValidator->hasErrors());
// «Löschen …» (owner 2026-12-09): the question replaces this dialog, so it waits while the form is dirty.
$delete = $isNew ? '' : '<button type="button" class="be-btn be-btn--danger" data-fetch-get="' . e($actionBase . '/confirm-delete?id=' . (int) $entry->getId()) . '"'
    . ' data-dirty-locks="contact-form" data-dirty-locks-title="' . e('Erst speichern oder schliessen — die Frage ersetzt den Dialog, die Änderungen gingen verloren') . '" data-help-key="delete">Löschen …</button>';
?>
<form id="contact-form" data-fetch-post="<?= e($actionBase) ?>/<?= $isNew ? 'add' : 'edit?id=' . e((string) $entry->getId()) ?>" data-dirty="clean">
    <input type="hidden" name="_dirty_base" value="<?= e($dirtyBase ?? '') ?>">
    <?php if (!$isNew): ?>
    <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
    <?php endif; ?>
    <div class="be-modal__header">
        <h2 class="be-modal__title"><?= $isNew ? 'Kontakt anlegen' : 'Kontakt «' . e($entry->displayName()) . '» bearbeiten' ?></h2>
    </div>
    <?= $this->partial('partials/modalActions', ['submit' => 'Speichern', 'submitAttrs' => ['data-dirty-submit' => ''], 'extra' => $delete],'Z77\\Shared') ?>
    <div class="be-modal__body be-modal__body--blocks">
        <?php if ($validator->hasErrors() || $addressErrors): ?>
        <div class="be-modal__alert be-modal__alert--error">
            <?php foreach ($validator->getErrors() as $error): ?>
            <div><?= e($error) ?></div>
            <?php endforeach; ?>
            Bitte überprüfe die markierten Eingaben.
        </div>
        <?php endif; ?>
        <?php // The column measures (rule (a)): the contact's two-field rows left, the role lines right. ?>
        <div class="be-form__blocks" style="--be-form-blocks: minmax(0, 36rem) minmax(0, 28rem)">
            <div class="be-form__column">
                <div class="be-form__block">
                    <div class="be-form__block-head"><h3 class="be-list__section-title">Kontakt</h3></div>
                    <?= raw($this->partial('Backend/ContactController/_contactFields', $fieldVars, $tplNs)) ?>
                </div>
                <?php if (!$isNew && !empty($addressCards)): ?>
                <?= raw($this->partial('Backend/ContactController/_addressCards', $addressCards + ['actionBase' => $actionBase], $tplNs)) ?>
                <?php endif; ?>
                <?php if ($isNew): ?>
                <div class="be-form__block">
                    <div class="be-form__block-head"><h3 class="be-list__section-title">Erste Adresse</h3></div>
                    <?= raw($this->partial('Backend/ContactController/_addressFields', [
                        'address'          => $address,
                        'typeCode'         => $typeCode,
                        'linkTitle'        => $linkTitle,
                        'types'            => $types,
                        'linkValidator'    => $linkValidator,
                        'addressValidator' => $addressValidator,
                        'required'         => false,
                    ], $tplNs)) ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="be-form__column">
                <?= raw($this->partial('Backend/ContactController/_roles', ($roleVars ?? ['contactId' => null, 'roles' => []]) + ['actionBase' => $actionBase, 'formId' => 'contact-form'], $tplNs)) ?>
                <?php if (!empty($groupVars)): ?>
                <?= raw($this->partial('Backend/ContactController/_groupFields', $groupVars, $tplNs)) ?>
                <?php endif; ?>
                <div class="be-form__block">
                    <div class="be-form__block-head"><h3 class="be-list__section-title">Newsletter</h3></div>
                    <?= raw($this->partial('Backend/ContactController/_contactFields', $fieldVars + ['withFields' => false, 'newsletter' => true], $tplNs)) ?>
                </div>
            </div>
        </div>
    </div>
</form>
