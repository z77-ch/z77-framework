<?php
/**
 * Add / edit a contact group — a MODAL dialog like the address types (contact-groups-bauplan.md
 * D10; the help is the list's — its «?» / F1 open it above the dialog). «Name», «Kürzel» (owner
 * 2026-12-09: optional, at most `ContactGroup::CODE_LENGTH` characters, unique — the contact list's
 * «Gruppen» shows it) and «Übergeordnete Gruppe»: the shared tree picker as a form field (2026-12-20) — a search
 * over the tree with the path, «— keine (oberste Ebene)» = 0, the edited group's own subtree left out; another choice MOVES the group with its
 * sub-groups and members (to the end of its new siblings). No hint text — the explanations are
 * the field sections of `list.help`. The title names the group by its PATH (plan D8).
 *
 * @var \Z77\Module\Contact\Entities\ContactGroup|null $group  null = «anlegen»
 * @var \Z77\Module\Contact\Services\ContactGroupDraft $draft  the values shown (posted after a refusal)
 * @var \Z77\Module\Contact\Validators\ContactGroupValidator $validator
 * @var list<array{id: int, parent: int|null, name: string}> $parents  tree-picker nodes
 * @var string $path
 * @var string $entityCsrf
 * @var string $actionBase
 */
use Z77\Module\Contact\Entities\ContactGroup;

$isNew      = $group === null;
$actionBase = $actionBase ?? \Z77\Module\Contact\Ui\ContactGroupLayout::BASE;
$fieldError = static fn(string $name): string => $validator->hasFieldError($name)
    ? '<small class="be-form__field-error" data-z77-field-error>' . e($validator->getFieldError($name)) . '</small>'
    : '';
?>
<form data-fetch-post="<?= e($actionBase) ?>/<?= $isNew ? 'add' : 'edit?id=' . (int) $group->getId() ?>">
    <?php if (!$isNew): ?>
    <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
    <?php endif; ?>
    <div class="be-modal__header">
        <h2 class="be-modal__title"><?= $isNew ? 'Kontaktgruppe anlegen' : 'Kontaktgruppe «' . e($path) . '» bearbeiten' ?></h2>
    </div>
    <?= $this->partial('partials/modalActions', ['submit' => 'Speichern'], 'Z77\\Shared') ?>
    <div class="be-modal__body">
        <?php if ($validator->hasErrors()): ?>
        <div class="be-modal__alert be-modal__alert--error">
            <?php foreach ($validator->getErrors() as $error): ?>
            <div><?= e($error) ?></div>
            <?php endforeach; ?>
            Bitte überprüfe die markierten Eingaben.
        </div>
        <?php endif; ?>
        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="contact-group-name">Name</label>
                <input type="text" id="contact-group-name" name="name" value="<?= e($draft->name) ?>" maxlength="<?= ContactGroup::NAME_LENGTH ?>" required autocomplete="off"
                       placeholder="z.B. Kunden" aria-invalid="<?= $validator->hasFieldError('name') ? 'true' : 'false' ?>">
                <?= raw($fieldError('name')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="contact-group-code">Kürzel</label>
                <input type="text" id="contact-group-code" name="code" value="<?= e($draft->code ?? '') ?>" maxlength="<?= ContactGroup::CODE_LENGTH ?>" autocomplete="off"
                       placeholder="z.B. VIP" aria-invalid="<?= $validator->hasFieldError('code') ? 'true' : 'false' ?>">
                <?= raw($fieldError('code')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="contact-group-parent">Übergeordnete Gruppe</label>
                <?= $this->partial('partials/treePicker', [
                    'id'         => 'contact-group-parent-picker',
                    'name'       => 'parent_id',
                    'selectId'   => 'contact-group-parent',
                    'label'      => 'Übergeordnete Gruppe',
                    'allLabel'   => '— keine (oberste Ebene)',
                    'emptyValue' => '0',
                    'invalid'    => $validator->hasFieldError('parent_id'),
                    'nodes'      => $parents,
                    'value'      => $draft->parentId > 0 ? $draft->parentId : null,
                    'labels'     => [
                        'search' => 'Gruppe suchen …',
                        'top'    => 'Alle Kontaktgruppen',
                        'allIn'  => 'Unter «%s»',
                        'none'   => 'Keine Gruppe gefunden.',
                        'level'  => '%d Gruppen',
                        'clear'  => 'Auf die oberste Ebene',
                    ],
                ], 'Z77\\Shared') ?>
                <?= raw($fieldError('parent_id')) ?>
            </div>
        </div>
    </div>
</form>
