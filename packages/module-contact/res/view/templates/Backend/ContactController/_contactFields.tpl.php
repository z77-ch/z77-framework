<?php
/**
 * The contact's own fields — kind, company, first / last name, language, e-mail, phone. One
 * place for them (Rule 9): the contact dialog (`edit`) and any NEW-contact form of another
 * screen render this partial with the variables of `Ui\ContactForm::vars()` (e.g. debtor's
 * «+ Kontakt» in the invoice window, together with `_addressFields`). Posts the field names
 * the contact itself has (`kind`, `company`, …); the caller owns form tag and action row.
 *
 * `newsletter` (opt-in, default false): adds the newsletter consent — where and when the
 * contact agreed to receive newsletters (owner 2026-12-06) — as a SWITCH «Einwilligung»
 * (ui-patterns K2, owner 2026-12-08): a `.be-reveal` toggle drawn as `.be-switch--for`, a
 * submitted form field (`Ui\ContactForm::CONSENT_SWITCH`, a hidden `0` before it), the server
 * renders it `checked`; «Einwilligung (woher)» / «am» stand in its panel and show only while it
 * is on — no JavaScript (css-backend.md «Reveal»). Off empties both at the save, on without a
 * source is refused on «woher» (`ContactForm`). The contact dialog passes it — in its right
 * column, with `withFields` false (default true: the contact's own fields), under its own block
 * title; a quick «+ Kontakt» of another screen does not. Labels only, also for «Firma», «Name»
 * and «Sprache» (ui-patterns U4) — the explanations are the field sections of contact's
 * `list.help` (backend-screen.md §5: no hint text on the screen).
 *
 * @var \Z77\Module\Contact\Entities\Contact $entry
 * @var \Z77\Persistence\Validation\EntityValidator $validator
 * @var array<string,string> $kindLabels
 * @var list<string> $languages
 * @var bool $newsletter
 * @var bool $withFields
 */
$fieldError = function (string $name) use ($validator): string {
    return $validator->hasFieldError($name)
        ? '<small class="be-form__field-error" data-z77-field-error>' . e($validator->getFieldError($name)) . '</small>'
        : '';
};
?>
<?php if ($withFields ?? true): ?>
<div class="be-form__grid">
    <div class="be-form__field" data-z77-field-wrapper>
        <label>Art</label>
        <select name="kind" required aria-invalid="<?= $validator->hasFieldError('kind') ? 'true' : 'false' ?>">
            <?php foreach ($kindLabels as $value => $label): ?>
            <option value="<?= e($value) ?>"<?= $entry->getKind() === $value ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <?= raw($fieldError('kind')) ?>
    </div>
    <div class="be-form__field" data-z77-field-wrapper>
        <label>Firma</label>
        <input type="text" name="company" value="<?= e($entry->getCompany()) ?>" maxlength="120" autocomplete="off"
               aria-invalid="<?= $validator->hasFieldError('company') ? 'true' : 'false' ?>">
        <?= raw($fieldError('company')) ?>
    </div>
</div>
<div class="be-form__grid">
    <div class="be-form__field" data-z77-field-wrapper>
        <label>Vorname</label>
        <input type="text" name="first_name" value="<?= e($entry->getFirstName()) ?>" maxlength="70" autocomplete="off"
               aria-invalid="<?= $validator->hasFieldError('first_name') ? 'true' : 'false' ?>">
        <?= raw($fieldError('first_name')) ?>
    </div>
    <div class="be-form__field" data-z77-field-wrapper>
        <label>Name</label>
        <input type="text" name="last_name" value="<?= e($entry->getLastName()) ?>" maxlength="70" autocomplete="off"
               aria-invalid="<?= $validator->hasFieldError('last_name') ? 'true' : 'false' ?>">
        <?= raw($fieldError('last_name')) ?>
    </div>
</div>
<div class="be-form__grid">
    <div class="be-form__field" data-z77-field-wrapper>
        <label>Sprache</label>
        <select name="language" required aria-invalid="<?= $validator->hasFieldError('language') ? 'true' : 'false' ?>">
            <?php foreach ($languages as $language): ?>
            <option value="<?= e($language) ?>"<?= $entry->getLanguage() === $language ? ' selected' : '' ?>><?= e(mb_strtoupper($language)) ?></option>
            <?php endforeach; ?>
        </select>
        <?= raw($fieldError('language')) ?>
    </div>
    <div class="be-form__field" data-z77-field-wrapper>
        <label>E-Mail</label>
        <input type="email" name="email" value="<?= e($entry->getEmail()) ?>" maxlength="190" autocomplete="off"
               aria-invalid="<?= $validator->hasFieldError('email') ? 'true' : 'false' ?>">
        <?= raw($fieldError('email')) ?>
    </div>
</div>
<div class="be-form__grid">
    <div class="be-form__field" data-z77-field-wrapper>
        <label>Telefon</label>
        <input type="text" name="phone" value="<?= e($entry->getPhone()) ?>" maxlength="40" autocomplete="off"
               aria-invalid="<?= $validator->hasFieldError('phone') ? 'true' : 'false' ?>">
        <?= raw($fieldError('phone')) ?>
    </div>
</div>
<?php endif; ?>
<?php if (!empty($newsletter)): ?>
<?php // On when a source is stored — or after a refused save with the switch on and «woher» empty (its error). ?>
<?php $consentOn = $entry->getNewsletterConsentSource() !== '' || $validator->hasFieldError('newsletter_consent_source'); ?>
<div class="be-reveal">
    <input type="hidden" name="<?= e(\Z77\Module\Contact\Ui\ContactForm::CONSENT_SWITCH) ?>" value="0">
    <input class="be-reveal__toggle" type="checkbox" id="contact-newsletter-consent" name="<?= e(\Z77\Module\Contact\Ui\ContactForm::CONSENT_SWITCH) ?>" value="1"<?= $consentOn ? ' checked' : '' ?>>
    <div class="be-form__field">
        <label class="be-switch be-switch--for" for="contact-newsletter-consent">
            <span class="be-switch__track"><span class="be-switch__thumb"></span></span>
            <span class="be-switch__label">Einwilligung</span>
        </label>
    </div>
    <div class="be-reveal__panel">
        <div class="be-form__grid">
            <div class="be-form__field" data-z77-field-wrapper>
                <label>Einwilligung (woher)</label>
                <input type="text" name="newsletter_consent_source" value="<?= e($entry->getNewsletterConsentSource()) ?>" maxlength="<?= \Z77\Module\Contact\Entities\Contact::CONSENT_SOURCE_LENGTH ?>" autocomplete="off"
                       aria-invalid="<?= $validator->hasFieldError('newsletter_consent_source') ? 'true' : 'false' ?>">
                <?= raw($fieldError('newsletter_consent_source')) ?>
            </div>
            <div class="be-form__field" data-z77-field-wrapper>
                <label>Einwilligung am</label>
                <input type="datetime-local" name="newsletter_consent_at" value="<?= e($entry->getNewsletterConsentAt()?->format('Y-m-d\TH:i') ?? '') ?>"
                       aria-invalid="<?= $validator->hasFieldError('newsletter_consent_at') ? 'true' : 'false' ?>">
                <?= raw($fieldError('newsletter_consent_at')) ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
