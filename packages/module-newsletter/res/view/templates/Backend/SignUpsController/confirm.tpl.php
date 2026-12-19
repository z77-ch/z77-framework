<?php
/**
 * The questions of Newsletter › Anmeldungen as WINDOWS (ADR-047; board `AnmeldungListe` 4d–4g): «Mail erneut
 * senden …», «Nochmals versuchen …», «Verwerfen …». A question and its answer, no input field — the one shape
 * whose action row may stand at the BOTTOM (ADR-049, `end`). Green where something is written, red with its
 * warning for the one step that cannot be undone. A refusal («An «…» ging … schon eine Bestätigungsmail») stands
 * alone, without an action row: there is nothing to answer. POST `#[Csrf]` + the entity token to the same URL.
 *
 * @var \Z77\Module\Newsletter\SignUp\Entities\SignUpRequest $signUp
 * @var string $title  what was signed up for
 * @var string $kind   `resend` | `repeat` | `discard`
 * @var string|null $refusal
 * @var string $entityCsrf
 * @var string $csrfToken
 * @var bool   $window
 * @var string $origin
 * @var string $actionBase
 */
$actionBase = $actionBase ?? \Z77\Module\Newsletter\SignUp\Ui\SignUpsLayout::BASE;
$window     = !empty($window);
$email      = $signUp->getEmail();
[$heading, $question, $submit, $look] = match ($kind) {
    'resend'  => ['Mail erneut senden', "Die Bestätigungsmail an «{$email}» nochmals senden?", 'Senden', 'confirm'],
    'repeat'  => ['Nochmals versuchen', "Die Anmeldung «{$title}» von «{$email}» nochmals versuchen?", 'Nochmals versuchen', 'confirm'],
    'discard' => ['Anmeldung verwerfen', "Die Anmeldung von «{$email}» verwerfen? Sie wird gelöscht; das lässt sich nicht rückgängig machen.", 'Verwerfen', 'danger'],
};
$winAttr = $window
    ? ' data-window="newsletter-sign-up-' . e($kind) . '" data-window-entity="signUpRequest:' . $signUp->getId() . '" data-window-title="' . e($heading) . '" data-window-width="32rem"'
    : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($actionBase . '/' . $kind . '?id=' . $signUp->getId()) ?>" class="be-list__section" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
        <?php if (!$window): ?>
        <div class="be-list__section-header"><h2 class="be-list__section-title"><?= e($heading) ?></h2></div>
        <?php endif; ?>
        <?php if ($refusal !== null): ?>
        <div class="be-modal__alert be-modal__alert--error"><?= e($refusal) ?></div>
        <?php else: ?>
        <p><?= e($question) ?></p>
        <?php endif; ?>
        <?= $this->partial('partials/modalActions', [
            'submit'     => $refusal !== null ? '' : $submit,
            'kind'       => $look,
            'cancelHref' => $window ? '' : $actionBase . '/list',
            'end'        => true,
        ], 'Z77\\Shared') ?>
    </form>
</div>
