<?php
/**
 * «Kreditor anlegen?» (`Ui\CreditorPickerTrait::creditorPickAction()`, owner 2026-12-20): the contact
 * taken in «Kreditor wählen» is no creditor yet — asked briefly, then it gets the role through
 * `CreditorProfileService::open()` and stands in the invoice window. The role stays also when the
 * invoice is not saved afterwards; the window says so. «Zurück» leads to the list, × chooses nobody.
 *
 * @var \Z77\Module\Contact\Entities\Contact $contact
 * @var array<string, string> $keep  `_origin`, `for`, `current`, `back`
 * @var string $pickUrl
 * @var bool   $window
 * @var string $csrfToken provided by html()
 */
$winAttr = !empty($window) ? ' data-window="creditor-open" data-window-title="Kreditor anlegen" data-window-width="36rem"' : '';
?>
<div class="be-list"<?= $winAttr ?>>
    <form method="post" action="<?= e($pickUrl) ?>" class="be-list__section" id="creditor-open" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
        <?php foreach ($keep as $name => $value): ?>
        <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
        <?php endforeach; ?>
        <input type="hidden" name="contact" value="<?= (int) $contact->getId() ?>">
        <input type="hidden" name="confirm" value="1">

        <?= $this->partial('partials/modalActions', [
            'submit'     => 'Als Kreditor anlegen',
            'cancel'     => 'Zurück',
            'cancelHref' => $pickUrl . '?' . http_build_query($keep),
        ], 'Z77\\Shared') ?>

        <div class="be-list__section-header">
            <h2 class="be-list__section-title">«<?= e($contact->displayName()) ?>» ist noch kein Kreditor — als Kreditor anlegen?</h2>
        </div>
        <p class="be-form__hint">Der Kontakt bekommt die Rolle «Kreditor» sofort, auch wenn du die Rechnung danach nicht speicherst.</p>
    </form>
</div>
