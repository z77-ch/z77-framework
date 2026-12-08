<?php
/**
 * «Variante anlegen»: copies a live document into a variant set (ADR-044 addendum).
 * Posts back to the URL it was loaded from (create-variant?slug=…&language=…). Labels only
 * (backend-screen.md §5): what a variant and a set are, and the name rules, are in `createVariant.help`.
 *
 * @var \Z77\Shared\Entities\Content $content  the live copy
 * @var array<int,string> $sets  existing sets that do not contain this document yet
 * @var string $entityCsrf
 */
?>
<form data-fetch-post>
    <input type="hidden" name="entity_csrf" value="<?= e($entityCsrf) ?>">
    <div class="be-modal__header">
        <h2 class="be-modal__title">Variante anlegen — «<?= e($content->getTitle() !== '' ? $content->getTitle() : $content->getSlug()) ?>»</h2>
        <span class="be-lang-tag" title="Sprache"><?= e(strtoupper($content->getLanguage())) ?></span>
    </div>
    <?= $this->partial('partials/modalActions', ['submit' => 'Anlegen'], 'Z77\\Shared') ?>
    <div class="be-modal__body">
        <div class="be-form__grid" style="grid-template-columns:1fr">
            <div class="be-form__field" data-z77-field-wrapper>
                <label>Satz</label>
                <select name="set">
                    <option value="" selected>Neuer Satz</option>
                    <?php foreach ($sets as $key): ?>
                    <option value="<?= e($key) ?>"><?= e($key) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="be-form__field" data-z77-field-wrapper>
                <label>Name des neuen Satzes</label>
                <input type="text" name="name" value="" autocomplete="off" placeholder="z.B. herbst">
            </div>
        </div>
    </div>
</form>
