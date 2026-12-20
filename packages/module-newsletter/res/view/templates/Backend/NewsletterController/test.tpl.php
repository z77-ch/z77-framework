<?php
/**
 * «Testmail …» (board «Newsletter · 2», section 3) — a window over the newsletter window (mask
 * `newsletter-test`). The mail goes out AT ONCE in the same click, with the data of the recipient
 * chosen in the preview; its links are test links (they change nothing). The dialog stays open with
 * the answer — «Testmail gesendet an … · 10:44» or the reason it was not sent; opened anew it names the
 * last test mail and what became of it (NEWSLETTER-TEST-RESULT-001). The saved version is
 * sent, signed with «Senden als» like the send (NEWSLETTER-SENDER-001, the shared
 * `partials/senderIdentityField`): no identity → the hint and no button.
 *
 * @var \Z77\Module\Newsletter\Entities\Newsletter $newsletter
 * @var string   $address
 * @var string|null $pv  the preview's recipient by its key
 * @var string   $sent
 * @var string   $error
 * @var string   $last  «Letzte Testmail: …», '' = none, or this click has its own answer
 * @var list<string> $mailProblems
 * @var array{identities: array<int, string>, selected: int, missing: string, editUrl: string, field: string} $senders
 * @var bool   $window
 * @var string $origin
 * @var string $csrfToken
 * @var string $actionBase
 */
$window  = !empty($window);
$id      = (int) $newsletter->getId();
$senders = $senders ?? ['identities' => []];
$canSend = $mailProblems === [] && $senders['identities'] !== [];
$winAttr = $window ? ' data-window="newsletter-test" data-window-entity="newsletter-test:' . $id . '" data-window-title="Testmail senden" data-window-width="34rem"' : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($actionBase . '/test?id=' . $id) ?>" class="be-list__section" autocomplete="off" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <?php if ($window): ?><input type="hidden" name="_origin" value="<?= e($origin ?? 'page') ?>"><?php endif; ?>
        <?php if ($pv !== null): ?><input type="hidden" name="pv" value="<?= e($pv) ?>"><?php endif; ?>
        <?= $this->partial('partials/modalActions', [
            'submit'     => $canSend ? 'Testmail senden' : '',
            'cancel'     => $window ? '' : 'Zurück',
            'cancelHref' => $window ? '' : $actionBase . '/edit?id=' . $id,
        ], 'Z77\\Shared') ?>
        <?php if (!$window): ?><h2 class="be-list__section-title">Testmail senden</h2><?php endif; ?>
        <?php foreach ($mailProblems as $problem): ?>
        <div class="be-modal__alert be-modal__alert--error" role="status"><?= e($problem) ?></div>
        <?php endforeach; ?>
        <?php if ($sent !== ''): ?>
        <div class="be-modal__alert" role="status" data-nl-test-sent><?= e($sent) ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
        <div class="be-modal__alert be-modal__alert--error" role="alert" data-nl-test-error><?= e($error) ?></div>
        <?php endif; ?>
        <div class="be-form__field" data-z77-field-wrapper>
            <label for="nl-test-<?= $id ?>-to">an</label>
            <input type="email" id="nl-test-<?= $id ?>-to" name="to" value="<?= e($address) ?>" maxlength="254" required autofocus>
        </div>
        <?= $this->partial('partials/senderIdentityField', $senders, 'Z77\\Shared') ?>
        <?php if (($last ?? '') !== ''): ?>
        <p class="be-form__hint" data-nl-test-last><?= e($last) ?></p>
        <?php endif; ?>
    </form>
</div>
