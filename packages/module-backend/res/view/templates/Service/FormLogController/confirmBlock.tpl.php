<?php
/**
 * Confirm blocking a country. The reason field arrives PREFILLED with the
 * tally from the log — that is the point of blocking from this page: the
 * record keeps the evidence, not just the verdict. The prefilled sentence
 * names its counting window, so the number cannot be mistaken for a total. The caution about
 * VPNs and travellers and what the reason is for are in `list.help` (section `reason`,
 * backend-screen.md §5, hint sweep 2026-12-08).
 *
 * @var string $code
 * @var string $reason
 * @var string $entityCsrf
 * @var string $actionBase
 */
?>
<form data-fetch-post="<?= e($actionBase) ?>/block">
    <input type="hidden" name="code"        value="<?= e($code) ?>">
    <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
    <div class="be-modal__header">
        <h2 class="be-modal__title">Land «<?= e($code) ?>» sperren</h2>
    </div>
    <?= $this->partial('partials/modalActions', ['submit' => 'Land sperren', 'kind' => 'danger'], 'Z77\\Shared') ?>
    <div class="be-modal__body">
        <p>Übermittlungen aus <strong><?= e($code) ?></strong> werden ab sofort
           abgewiesen — auf jedem Formular mit eingeschaltetem Geo-Guard, andere
           Formulare sind nicht betroffen. Wessen Herkunft der Datenbestand nicht
           kennt, kommt weiterhin durch.</p>
        <div class="be-form__field" data-z77-field-wrapper>
            <label for="formlog-block-reason">Grund</label>
            <textarea id="formlog-block-reason" name="reason" rows="2" required><?= e($reason) ?></textarea>
        </div>
    </div>
</form>
