<?php
/**
 * «An andere Adresse senden …» of a failed recipient — a window over the newsletter window (mask
 * `newsletter-resend`): the field «an», prefilled with the address that failed. The same mail, the
 * same link (the recipient keeps its id); the row's address is replaced.
 *
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var \Z77\Module\Newsletter\RecipientView $recipient
 * @var string $reason
 * @var string $address
 * @var string $error
 * @var bool   $window
 * @var string $origin
 * @var string $csrfToken
 * @var string $actionBase
 */
$window  = !empty($window);
$id      = (int) $newsletter->getId();
$winAttr = $window ? ' data-window="newsletter-resend" data-window-entity="newsletter-recipient:' . (int) $recipient->id . '" data-window-title="An andere Adresse senden" data-window-width="34rem"' : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($actionBase . '/resend-to?id=' . $id) ?>" class="be-list__section" autocomplete="off" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <input type="hidden" name="r" value="<?= (int) $recipient->id ?>">
        <?= $this->partial('partials/modalActions', [
            'submit'     => 'Senden',
            'cancel'     => $window ? 'Schliessen' : 'Zurück',
            'cancelHref' => $window ? '' : $actionBase . '/edit?id=' . $id . '&tab=3',
        ], 'Z77\\Shared') ?>
        <?php if ($error !== ''): ?>
        <div class="be-modal__alert be-modal__alert--error" role="alert"><?= e($error) ?></div>
        <?php endif; ?>
        <p class="be-form__hint"><?= e($recipient->name !== '' ? $recipient->name . ' — ' : '') ?>fehlgeschlagen<?= $reason !== '' ? ': ' . e($reason) : '' ?></p>
        <div class="be-form__field" data-z77-field-wrapper>
            <label for="nl-resend-<?= (int) $recipient->id ?>-to">an</label>
            <input type="email" id="nl-resend-<?= (int) $recipient->id ?>-to" name="to" value="<?= e($address) ?>" maxlength="254" required autofocus>
        </div>
    </form>
</div>
