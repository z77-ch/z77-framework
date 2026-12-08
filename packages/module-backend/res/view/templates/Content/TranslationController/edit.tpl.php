<?php
/** @var string $kind 'ui' | 'slug' */
/** @var bool $isNew */
/** @var string $formKey */
/** @var array<string, string> $formValues */
/** @var list<string> $languages */
/** @var string $defaultLang */
/** @var list<string> $errors */
/** @var string $entityCsrf */

$isSlug   = $kind === 'slug';
$keyName  = $isSlug ? 'canonical' : 'key';
$keyLabel = $isSlug ? 'Kanonischer Slug' : 'Schlüssel';
$keyHint  = $isSlug ? 'home' : 'nav.home';
$title    = ($isNew ? 'Neuer ' : '') . ($isSlug ? 'Routen-Slug' : 'UI-Text') . (!$isNew ? ' bearbeiten' : '');
// Labels only (backend-screen.md §5, hint sweep 2026-12-08): the standard language as master /
// fallback and what an empty language means are in `edit.help` (section `value`).
?>
<form data-fetch-post>
    <?php if (!$isNew): ?>
    <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
    <?php endif; ?>
    <div class="be-modal__header">
        <h2 class="be-modal__title"><?= e($title) ?></h2>
    </div>
    <?= $this->partial('partials/modalActions', ['submit' => 'Speichern'], 'Z77\\Shared') ?>
    <div class="be-modal__body">
        <?php if (!empty($errors)): ?>
        <div class="be-modal__alert be-modal__alert--error">
            <ul class="be-modal__alert-list">
                <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <div class="be-form__grid be-form__grid--single">
            <div class="be-form__field">
                <label><?= e($keyLabel) ?></label>
                <input type="text" name="<?= e($keyName) ?>" value="<?= e($formKey) ?>" required autocomplete="off"
                       placeholder="<?= e($keyHint) ?>">
            </div>

            <?php foreach ($languages as $lang): ?>
            <div class="be-form__field">
                <label>
                    <?= e($lang) ?>
                </label>
                <input type="text" name="value[<?= e($lang) ?>]" value="<?= e($formValues[$lang] ?? '') ?>" autocomplete="off">
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</form>
