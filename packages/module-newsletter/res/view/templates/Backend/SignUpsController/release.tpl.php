<?php
/**
 * «Freigeben …» — the WINDOW (ADR-047; board `AnmeldungListe` 4a–4c) where the operator confirms a sign-up
 * whose click is missing: one field, «Herkunft», mandatory. The action row first (ADR-049). A refusal over a «nein»
 * or an undeliverable address stands as the red line above, the typed origin stays in its field; the release is
 * recorded then, so the form is clean and «Freigeben» rests. Explanations are in the help (`release.help`).
 *
 * @var \Z77\Module\Newsletter\SignUp\Entities\SignUpRequest $signUp
 * @var string $title  what was signed up for
 * @var array{release_origin: string} $form
 * @var array<string, string> $errors  `origin` → the field's sentence; '' = the whole form
 * @var string $entityCsrf
 * @var string $csrfToken
 * @var bool   $window
 * @var string $origin     where the window was opened from (WindowOrigin)
 * @var string $dirtyBase
 * @var string $actionBase
 */
use Z77\Module\Newsletter\SignUp\Entities\SignUpRequest;
use Z77\Module\Newsletter\SignUp\SignUpRefused;

$actionBase = $actionBase ?? \Z77\Module\Newsletter\SignUp\Ui\SignUpsLayout::BASE;
$window     = !empty($window);
$heading    = 'Anmeldung freigeben';
$fieldId    = 'newsletter-sign-up-release-origin';
$invalid    = $errors[SignUpRefused::FIELD_ORIGIN] ?? '';
$winAttr    = $window
    ? ' data-window="newsletter-sign-up-release" data-window-entity="signUpRequest:' . $signUp->getId() . '" data-window-title="' . e($heading) . '" data-window-width="32rem"'
    : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($actionBase . '/release?id=' . $signUp->getId()) ?>" class="be-list__section" autocomplete="off" novalidate data-dirty="clean">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <input type="hidden" name="_dirty_base" value="<?= e($dirtyBase ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">

        <?= $this->partial('partials/modalActions', [
            'submit'      => 'Freigeben',
            'submitAttrs' => ['data-dirty-submit' => ''],
            'cancelHref'  => $window ? '' : $actionBase . '/list',
            'errors'      => ['count' => $invalid !== '' ? 1 : 0, 'target' => $fieldId],
        ], 'Z77\\Shared') ?>

        <?php if (!$window): ?>
        <div class="be-list__section-header"><h2 class="be-list__section-title"><?= e($heading) ?></h2></div>
        <?php endif; ?>

        <?php if (isset($errors[''])): ?>
        <div class="be-modal__alert be-modal__alert--error"><?= e($errors['']) ?></div>
        <?php endif; ?>

        <div class="be-list__facts">
            <div><span class="be-list__cell--muted">E-Mail:</span> <?= e($signUp->getEmail()) ?></div>
            <div><span class="be-list__cell--muted">Anmeldung für:</span> <?= e($title) ?></div>
        </div>
        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <label for="<?= e($fieldId) ?>">Herkunft</label>
                <input type="text" id="<?= e($fieldId) ?>" name="release_origin" value="<?= e($form['release_origin']) ?>" maxlength="<?= SignUpRequest::ORIGIN_LENGTH ?>" required placeholder="z. B. Telefon vom 18.12." aria-invalid="<?= $invalid !== '' ? 'true' : 'false' ?>">
                <?php if ($invalid !== ''): ?>
                <small class="be-form__field-error" data-z77-field-error><?= e($invalid) ?></small>
                <?php endif; ?>
            </div>
        </div>
    </form>
</div>
