<?php
/**
 * The block «Rollen» of the contact dialog (owner decision 2026-10-12): one switch per role
 * another module contributes ({@see \Z77\Module\Contact\Roles\ContactRoles}, config key
 * `contactRoles`) — «Debitor» from module-debtor, «Kreditor» from module-creditor. This template
 * knows no role: label, summary, question and link are what the role answers
 * ({@see \Z77\Module\Contact\Roles\ContactRoleState}). Nothing renders when no installed module
 * registers a role.
 *
 * The switches are FIELDS of the contact form, taken with «Speichern» like every other field —
 * on «add» and «edit» alike (ui-patterns K2, owner 2026-12-08 Q1): a hidden `roles[<key>]=0`
 * before the switch `roles[<key>]=1`. One line per role: switch · name · the role's `summary`
 * muted — ONLY for a role that is on (stored), its facts; no «what you will get» sentence
 * (View 4 / View 7) — · the role's link (`linkUrl`, still `data-fetch-get` until ui-patterns K6,
 * which makes it a window above the dialog). The switch is NEVER locked (Q1): what the role
 * refuses is said at the save, under its line (`error`). The LINK waits while the contact form
 * (`formId`) holds unsaved changes (`data-dirty-locks`, core.js «dirty forms», owner 2026-12-08
 * D3): its answer replaces the dialog in the shared popup and would drop them without a question.
 *
 * An «off» whose state names `offConfirm` is asked at the save (the trait's `rolePlan()`):
 * nothing is saved, the dialog comes back with the question and the tick
 * `roles_confirm[<key>]` «Ja, <Rolle> entfernen»; with the tick the next «Speichern» switches
 * it off.
 *
 * @var int|null $contactId  null = «Kontakt anlegen»
 * @var list<array{key: string, label: string, state: \Z77\Module\Contact\Roles\ContactRoleState, on: bool, error: string, ask: bool, confirmed: bool}> $roles
 * @var string $actionBase  URL root of THIS mount (the role links carry their own URL)
 * @var string $formId  the id of the contact form the links wait for ('' = none)
 */
$isNew  = $contactId === null;
$formId = (string) ($formId ?? '');
$locks  = $formId === '' ? '' : ' data-dirty-locks="' . e($formId) . '" data-dirty-locks-title="' . e('Erst speichern — der Dialog würde ersetzt, die Änderungen gingen verloren') . '"';
if ($roles === []) {
    return;
}
?>
<div class="be-form__block">
    <div class="be-form__block-head"><h3 class="be-list__section-title">Rollen</h3></div>
    <?php foreach ($roles as $role): ?>
    <?php $state = $role['state']; ?>
    <div class="be-form__field" data-z77-field-wrapper>
        <div class="be-form__line">
            <input type="hidden" name="roles[<?= e($role['key']) ?>]" value="0">
            <label class="be-switch">
                <input type="checkbox" class="be-switch__input" name="roles[<?= e($role['key']) ?>]" value="1"<?= $role['on'] ? ' checked' : '' ?>>
                <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                <span class="be-switch__label"><?= e($role['label']) ?></span>
            </label>
            <?php if (!$isNew && $state->on && $state->summary !== ''): ?>
            <small class="be-form__fact"><?= e($state->summary) ?></small>
            <?php endif; ?>
            <?php if (!$isNew && $state->linkUrl !== ''): ?>
            <button type="button" class="be-btn be-btn--ghost be-btn--sm" data-fetch-get="<?= e($state->linkUrl) ?>"<?= $locks ?>><?= e($state->linkLabel !== '' ? $state->linkLabel : $role['label'] . ' bearbeiten …') ?></button>
            <?php endif; ?>
        </div>
        <?php if ($role['error'] !== ''): ?>
        <small class="be-form__field-error" data-z77-field-error><?= e($role['error']) ?></small>
        <?php endif; ?>
        <?php if ($role['ask'] && $state->offConfirm !== ''): ?>
        <div class="be-modal__alert be-modal__alert--error" role="alert" data-role-confirm="<?= e($role['key']) ?>">
            <div><?= e($state->offConfirm) ?></div>
            <label class="be-choice">
                <input type="checkbox" class="be-choice__input" name="roles_confirm[<?= e($role['key']) ?>]" value="1" data-help-key="roles"<?= $role['confirmed'] ? ' checked' : '' ?>>
                <span class="be-choice__label">Ja, <?= e($role['label']) ?> entfernen</span>
            </label>
        </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
