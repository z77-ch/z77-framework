<?php
/** @var \Z77\Shared\Entities\NavigationAlias $alias */
/** @var list<array<string, mixed>> $navNodes the whole menu as tree-picker nodes, the alias targets choosable (Ui\Content\NavigationNodes) */
/** @var string $entityCsrf */
/** @var \Z77\Persistence\Validation\EntityValidator $validator */

// Labels only (backend-screen.md §5, hint sweep 2026-12-08): path form, «Canonical» and «Nimmt
// einen Rest an» are explained in `edit.help`.
$isNew = $alias->getId() === null;

$fieldError = function (string $name) use ($validator): string {
    return $validator->hasFieldError($name)
        ? '<small class="be-form__field-error" data-z77-field-error>' . e($validator->getFieldError($name)) . '</small>'
        : '';
};
?>
<form data-fetch-post>
    <?php if (!$isNew): ?>
    <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
    <?php endif; ?>
    <div class="be-modal__header">
        <h2 class="be-modal__title"><?= $isNew ? 'Neuer URL-Alias' : 'Alias bearbeiten' ?></h2>
    </div>
    <?= $this->partial('partials/modalActions', ['submit' => 'Speichern'], 'Z77\\Shared') ?>
    <div class="be-modal__body">
        <?php if ($validator->hasErrors()): ?>
        <div class="be-modal__alert be-modal__alert--error">
            Bitte überprüfe die markierten Eingaben.
        </div>
        <?php endif; ?>

        <div class="be-modal__switches">
            <label class="be-switch">
                <input type="checkbox" class="be-switch__input" name="active" value="1"<?= $alias->isActive() ? ' checked' : '' ?>>
                <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                <span class="be-switch__label">Aktiv</span>
            </label>
        </div>

        <div class="be-form__grid" style="grid-template-columns:1fr">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="alias-navigation_id">Navigations-Ziel</label>
                <?php // The shared tree picker as a FORM FIELD (as «Verweis» of a navigation entry): a search over the
                      // whole menu with the path; without the script a plain select. Posts `navigation_id`, as before. ?>
                <?= $this->partial('partials/treePicker', [
                    'id'       => 'alias-navigation_id-picker',
                    'name'     => 'navigation_id',
                    'selectId' => 'alias-navigation_id',
                    'label'    => 'Navigations-Ziel',
                    'allLabel' => '— wählen —',
                    'required' => true,
                    'invalid'  => $validator->hasFieldError('navigation_id'),
                    'nodes'    => $navNodes,
                    'value'    => $alias->getNavigationId(),
                    'labels'   => [
                        'search' => 'Eintrag suchen …',
                        'top'    => 'Alle Bereiche',
                        'allIn'  => 'Ziel: «%s»',
                        'open'   => 'Unterpunkte öffnen',
                        'none'   => 'Kein Eintrag gefunden.',
                        'level'  => '%d Einträge',
                    ],
                ], 'Z77\\Shared') ?>
                <?= raw($fieldError('navigation_id')) ?>
            </div>

            <div class="be-form__field" data-z77-field-wrapper>
                <label>Pfad</label>
                <input type="text" name="path" value="<?= e($alias->getPath()) ?>" required autocomplete="off"
                       placeholder="z.B. /home"
                       aria-invalid="<?= $validator->hasFieldError('path') ? 'true' : 'false' ?>">
                <?= raw($fieldError('path')) ?>
            </div>

            <div class="be-form__field" data-z77-field-wrapper>
                <label class="be-switch">
                    <input type="checkbox" class="be-switch__input" name="is_canonical" value="1"<?= $alias->isCanonical() ? ' checked' : '' ?>>
                    <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                    <span class="be-switch__label">Canonical</span>
                </label>
                <?= raw($fieldError('is_canonical')) ?>
            </div>

            <div class="be-form__field" data-z77-field-wrapper>
                <label class="be-switch">
                    <input type="checkbox" class="be-switch__input" name="accepts_slugs" value="1"<?= $alias->acceptsSlugs() ? ' checked' : '' ?>>
                    <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
                    <span class="be-switch__label">Nimmt einen Rest an</span>
                </label>
                <?= raw($fieldError('accepts_slugs')) ?>
            </div>

        </div>
    </div>
</form>
