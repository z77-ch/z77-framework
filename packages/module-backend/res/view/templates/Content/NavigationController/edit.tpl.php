<?php
/** @var \Z77\Shared\Entities\Navigation $entry */
/** @var \Z77\Shared\Entities\Navigation|null $parent */
/** @var ?string $lockedSlot */
/** @var array<string, string> $navSlots slug => label (config, ADR-022) */
/** @var list<array<string, mixed>> $refNodes the whole menu as tree-picker nodes, the ref targets choosable (NavigationController::refNodes()) */
/** @var string $entityCsrf */
/** @var string $entityHash stored-state hash (optimistic locking) — '' for new entities */
/** @var \Z77\Persistence\Validation\EntityValidator $validator */

// Labels only (backend-screen.md §5, hint sweep 2026-12-08): the sections are explained in
// `edit.help`; «Framework-Key» stays as a state line (a value, not an input).
$isNew    = $entry->getId() === null;
$hasParent = $isNew && isset($parent) && $parent !== null;
$currentRef = $entry->getRef();

$fieldError = function (string $name) use ($validator): string {
    return $validator->hasFieldError($name)
        ? '<small class="be-form__field-error" data-z77-field-error>' . e($validator->getFieldError($name)) . '</small>'
        : '';
};
?>
<form data-fetch-post data-check-url="/backend/content/navigation/check-field">
    <?php if (!$isNew): ?>
    <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
    <input type="hidden" name="entity_hash" value="<?= e($entityHash) ?>">
    <?php endif; ?>
    <?php if ($hasParent): ?>
    <input type="hidden" name="parent_id" value="<?= e($parent->getId()) ?>">
    <?php endif; ?>
    <div class="be-modal__header">
        <h2 class="be-modal__title">
            <?php if ($hasParent): ?>
                Neues Kind in «<?= e($parent->getName()) ?>»
            <?php else: ?>
                <?= $isNew ? 'Neuer Eintrag' : 'Eintrag bearbeiten' ?>
            <?php endif; ?>
        </h2>
    </div>
    <?= $this->partial('partials/modalActions', ['submit' => 'Speichern'], 'Z77\\Shared') ?>
    <div class="be-modal__body">
        <?php if ($validator->hasErrors()): ?>
        <div class="be-modal__alert be-modal__alert--error">
            <?php if ($validator->getErrors()): ?>
                <?php foreach ($validator->getErrors() as $error): ?>
                <div><?= e($error) ?></div>
                <?php endforeach; ?>
            <?php else: ?>
                Bitte überprüfe die markierten Eingaben.
            <?php endif; ?>
            <?php if ($validator->hasStateConflict()): ?>
            <button type="button" class="be-btn be-btn--ghost be-btn--sm" style="margin-top:.5rem"
                    data-fetch-get="/backend/content/navigation/edit?id=<?= e($entry->getId()) ?>">Neu laden</button>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="be-modal__switches">
            <label class="be-switch">
                <input type="checkbox" class="be-switch__input" name="active" value="1"<?= $entry->isActive() ? ' checked' : '' ?>>
                <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                <span class="be-switch__label">Aktiv</span>
            </label>
        </div>
        <div class="be-form__section">Allgemein</div>
        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <label>Name</label>
                <input type="text" name="name" value="<?= e($entry->getName()) ?>" required autocomplete="off"
                       aria-invalid="<?= $validator->hasFieldError('name') ? 'true' : 'false' ?>">
                <?= raw($fieldError('name')) ?>
            </div>
        </div>
        <?php if ($entry->getKey() !== null): ?>
        <p style="color:var(--be-muted,#94a3b8);margin:-.25rem 0 .5rem">
            Framework-Key: <code><?= e($entry->getKey()) ?></code>
        </p>
        <?php endif; ?>
        <div class="be-form__section">Verweis</div>
        <div class="be-form__field" data-z77-field-wrapper>
            <?php // The shared tree picker as a FORM FIELD: a search over the whole menu with the path;
                  // without the script a plain select. Posts `ref` = the target's id, as before. ?>
            <?= $this->partial('partials/treePicker', [
                'id'       => 'navigation-ref',
                'name'     => 'ref',
                'label'    => 'Verweis',
                'allLabel' => '— kein Verweis',
                'nodes'    => $refNodes,
                'value'    => $currentRef,
                'labels'   => [
                    'search' => 'Eintrag suchen …',
                    'top'    => 'Alle Bereiche',
                    'allIn'  => 'Verweis auf «%s»',
                    'open'   => 'Unterpunkte öffnen',
                    'none'   => 'Kein Eintrag gefunden.',
                    'level'  => '%d Einträge',
                    'clear'  => 'Verweis entfernen',
                ],
            ], 'Z77\\Shared') ?>
            <?= raw($fieldError('ref')) ?>
        </div>
        <div data-section="routing">
            <div class="be-form__section">Routing</div>
            <div class="be-form__grid">
                <div class="be-form__field" data-z77-field-wrapper>
                    <label>Modul</label>
                    <input type="text" name="module" value="<?= e($entry->getModule()) ?>" autocomplete="off"
                           aria-invalid="<?= $validator->hasFieldError('module') ? 'true' : 'false' ?>">
                    <?= raw($fieldError('module')) ?>
                </div>
                <div class="be-form__field" data-z77-field-wrapper>
                    <label>Group</label>
                    <input type="text" name="group" value="<?= e($entry->getGroup()) ?>" autocomplete="off"
                           aria-invalid="<?= $validator->hasFieldError('group') ? 'true' : 'false' ?>">
                    <?= raw($fieldError('group')) ?>
                </div>
                <div class="be-form__field" data-z77-field-wrapper>
                    <label>Controller</label>
                    <input type="text" name="controller" value="<?= e($entry->getController()) ?>" autocomplete="off"
                           aria-invalid="<?= $validator->hasFieldError('controller') ? 'true' : 'false' ?>">
                    <?= raw($fieldError('controller')) ?>
                </div>
                <div class="be-form__field" data-z77-field-wrapper>
                    <label>Action</label>
                    <input type="text" name="action" value="<?= e($entry->getAction()) ?>" autocomplete="off"
                           aria-invalid="<?= $validator->hasFieldError('action') ? 'true' : 'false' ?>">
                    <?= raw($fieldError('action')) ?>
                </div>
            </div>
        </div>
        <div class="be-form__section">UI-Parameter</div>
        <div class="be-form__field" data-z77-field-wrapper>
            <label>Parameter</label>
            <input type="text" name="param" value="<?= e($entry->getParam()) ?>" autocomplete="off" placeholder="z.B. key=front">
        </div>
        <?php if ($hasParent): ?>
        <input type="hidden" name="slot" value="">
        <?php elseif ($isNew && $lockedSlot !== null): ?>
        <input type="hidden" name="slot" value="<?= e($lockedSlot) ?>">
        <?php else: ?>
        <div class="be-form__section">Slot</div>
        <div class="be-form__field" data-z77-field-wrapper>
            <div class="be-form__tag-grid">
                <label class="be-choice">
                    <input type="radio" class="be-choice__input" name="slot" value=""<?= $entry->getSlot() === '' ? ' checked' : '' ?>>
                    <span class="be-choice__label"><em>— keiner (Kind eines anderen Eintrags)</em></span>
                </label>
                <?php foreach ($navSlots as $slug => $label): ?>
                <label class="be-choice">
                    <input type="radio" class="be-choice__input" name="slot" value="<?= e($slug) ?>"<?= $entry->getSlot() === $slug ? ' checked' : '' ?>>
                    <span class="be-choice__label"><?= e($label) ?> <small style="color:var(--be-muted,#94a3b8)"><?= e($slug) ?></small></span>
                </label>
                <?php endforeach; ?>
            </div>
            <?= raw($fieldError('slot')) ?>
        </div>
        <?php endif; ?>
    </div>
</form>
